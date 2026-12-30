<?php
/**
 * Busy times shared between plugins.
 *
 * @package XTFW_Framework
 */

namespace XTFW;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One question for every plugin that gives people, rooms or things away by time: is this one busy
 * then, somewhere else? Each plugin answers for its own dates on the filter `xtfw_busy_times`, and asks
 * before it takes a time (and again inside its own transaction, just before it saves).
 *
 * For example:
 *
 *     if ( XTFW\Busy::times( 'user:12', $start_utc, $end_utc, 'my-plugin' ) ) { … refuse … }
 *
 * A resource has a name both sides can work out: `user:<id>` for a person with an account,
 * `post:<id>` for anything that is a post (a room, a teacher's page).
 *
 * Two plugins that ask at the same moment would both hear "free". So whoever gives a time away calls
 * `lock()` first in its transaction, then asks, then saves: the other one waits until that is done.
 */
class Busy {

	/**
	 * Times at which a resource is busy, sorted, those that overlap the window only.
	 *
	 * @param string $resource `user:<id>`, `post:<id>` or another name two plugins agreed on.
	 * @param string $from     UTC, `Y-m-d H:i:s`.
	 * @param string $to       UTC, `Y-m-d H:i:s`, after `$from`.
	 * @param string $asker    Slug of the plugin that asks: its own times are left out ('' = none).
	 * @return array[] Each `start_utc`, `end_utc`, `source` (plugin slug), `label` ('' = private), `ref`.
	 */
	public static function times( $resource, $from, $to, $asker = '' ) {

		if ( ! self::is_time( $from ) || ! self::is_time( $to ) || $from >= $to || '' === (string) $resource ) {
			return array();
		}

		/**
		 * Busy times of a person, a room or a thing.
		 *
		 * Add yours; do not change those of others. Answer from stored rows, without asking outside
		 * services: this runs while a customer waits.
		 *
		 * @param array[] $times    Each `start_utc`, `end_utc` (`Y-m-d H:i:s`; the end is free again), `source` (your slug), optional `label` (for staff) and `ref` (your own id).
		 * @param string  $resource `user:<id>`, `post:<id>`…
		 * @param string  $from     UTC.
		 * @param string  $to       UTC.
		 * @param string  $asker    Who asks; return early when it is you.
		 */
		$given = apply_filters( 'xtfw_busy_times', array(), (string) $resource, $from, $to, (string) $asker );
		$out   = array();

		foreach ( is_array( $given ) ? $given : array() as $time ) {

			if ( ! is_array( $time ) || empty( $time['source'] ) || ! isset( $time['start_utc'], $time['end_utc'] )
				|| ! self::is_time( $time['start_utc'] ) || ! self::is_time( $time['end_utc'] )
				|| ( '' !== (string) $asker && $time['source'] === $asker )
				|| $time['start_utc'] >= $to || $time['end_utc'] <= $from || $time['start_utc'] >= $time['end_utc'] ) {
				continue;
			}

			$out[] = array(
				'start_utc' => $time['start_utc'],
				'end_utc'   => $time['end_utc'],
				'source'    => (string) $time['source'],
				'label'     => isset( $time['label'] ) ? (string) $time['label'] : '',
				'ref'       => isset( $time['ref'] ) ? (string) $time['ref'] : '',
			);
		}

		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $a['start_utc'] . $a['end_utc'], $b['start_utc'] . $b['end_utc'] );
			}
		);

		return $out;
	}

	/**
	 * Keep people, rooms or things for this transaction: another plugin that locks the same one waits until
	 * this transaction ends. Call it inside a transaction, before the first read of it, then ask times().
	 *
	 * The locks are rows of the options table (at most 64 small ones, made when first needed), so they
	 * end with the transaction by themselves, also when it is somebody else's or the server stops.
	 *
	 * @param string[] $resources Names as in times().
	 * @param object   $db        Database (default `$wpdb`).
	 * @return bool False when the lock was not obtained: do not go on then. Ask Holds\Transaction::must_retry() whether to try again.
	 */
	public static function lock( array $resources, $db = null ) {

		$db    = $db ? $db : $GLOBALS['wpdb'];
		$table = isset( $db->options ) ? $db->options : $db->prefix . 'options';
		$rows  = array();

		foreach ( $resources as $resource ) {
			if ( '' !== (string) $resource ) {
				$rows[] = sprintf( 'xtfw_busy_lock_%02d', crc32( (string) $resource ) % 64 );
			}
		}

		// Always in the same order, so two that want the same ones do not wait for each other.
		$rows = array_unique( $rows );
		sort( $rows );

		// phpcs:disable WordPress.DB -- A locking read of one known row; the cache must not answer.
		foreach ( $rows as $row ) {

			$found = $db->get_col( $db->prepare( "SELECT option_id FROM {$table} WHERE option_name = %s FOR UPDATE", $row ) );

			if ( '' !== (string) $db->last_error ) {
				return false;
			}

			if ( ! $found && false === $db->query( $db->prepare( "INSERT INTO {$table} (option_name, option_value, autoload) VALUES (%s, '', 'no') ON DUPLICATE KEY UPDATE option_value = option_value", $row ) ) ) {
				return false;
			}
		}
		// phpcs:enable WordPress.DB

		return true;
	}

	/**
	 * Is it a time as MySQL writes it, so that times compare as text.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	protected static function is_time( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $value );
	}
}
