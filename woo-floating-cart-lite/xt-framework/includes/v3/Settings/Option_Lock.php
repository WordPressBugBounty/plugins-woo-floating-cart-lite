<?php
/**
 * One change at a time to an option that holds many values.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings, secrets and module switches are arrays in one option each: a save reads the array,
 * changes a few keys and writes the array. WordPress keeps the first read of an option for the whole
 * request, so of two requests at the same moment the second would write the first one's change away.
 *
 * With run() a caller takes a named database lock (per site and option), forgets what this request
 * read before, reads, changes and writes, and gives the lock back.
 *
 * On a host where named locks do not exist or are refused, the save goes on without one: the fresh
 * read alone still makes the moment in which a change can get lost much shorter.
 */
class Option_Lock {

	/**
	 * Seconds to wait for somebody else.
	 */
	const WAIT = 5;

	/**
	 * Locks this request holds.
	 *
	 * @var array<string,bool>
	 */
	protected static $held = array();

	/**
	 * Read, change and write an option while nobody else does.
	 *
	 * @param string   $option Option name.
	 * @param callable $work   Reads the option (get_option() gives what is stored now), changes and writes it.
	 * @param int      $wait   Seconds to wait for the lock.
	 * @return mixed What $work returns.
	 * @throws Busy When somebody else keeps the lock. Nothing was written.
	 */
	public static function run( $option, callable $work, $wait = self::WAIT ) {

		$name = self::name( $option );

		// A hook of the write saves the same option again: the lock is ours already.
		if ( isset( self::$held[ $name ] ) ) {
			return call_user_func( $work );
		}

		$got = self::ask( $name, (int) $wait );

		if ( '0' === $got ) {
			throw new Busy( 'xtfw_busy' );
		}

		self::$held[ $name ] = true;

		try {
			self::forget( $option );
			return call_user_func( $work );
		} finally {
			unset( self::$held[ $name ] );
			if ( '1' === $got ) {
				self::ask( $name );
			}
		}
	}

	/**
	 * Name of the lock: per database, site and option, within MySQL's 64 characters.
	 *
	 * @param string $option Option name.
	 * @return string
	 */
	public static function name( $option ) {

		global $wpdb;

		$table = isset( $wpdb ) && is_object( $wpdb ) && isset( $wpdb->options ) ? $wpdb->options : '';

		return 'xtfw_' . md5( ( defined( 'DB_NAME' ) ? DB_NAME : '' ) . '|' . $table . '|' . $option );
	}

	/**
	 * Make the next get_option() read the database.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	protected static function forget( $option ) {

		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}
	}

	/**
	 * Ask the database, without a line in the log when it does not know named locks.
	 *
	 * @param string   $name Lock.
	 * @param int|null $wait Seconds to wait for it; null lets it go.
	 * @return string|null Null when there was no answer.
	 */
	protected static function ask( $name, $wait = null ) {

		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
			return null;
		}

		$was = $wpdb->suppress_errors( true );

		try {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery -- A lock, no data.
			$answer = null === $wait
				? $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', array( $name ) ) )
				: $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', array( $name, $wait ) ) );
			// phpcs:enable WordPress.DB.DirectDatabaseQuery
		} finally {
			$wpdb->suppress_errors( $was );
		}

		return null === $answer || false === $answer ? null : (string) $answer;
	}
}
