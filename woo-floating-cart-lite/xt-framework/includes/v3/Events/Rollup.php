<?php
/**
 * Daily rollup and retention.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The `xtfw_events_rollup` job: aggregates every whole UTC day not rolled up yet (up to yesterday)
 * into `xtfw_event_days`, records the last rolled-up day in the option `xtfw_events_rolled`, then
 * deletes each plugin's raw rows older than its `retention_days`.
 */
class Rollup {

	const OPTION = 'xtfw_events_rolled';

	/**
	 * Days rolled up per run at most (a site that was idle for years catches up over several runs).
	 */
	const MAX_DAYS = 400;

	/**
	 * Database.
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Retention by plugin: callable returning `array( slug => days )`.
	 *
	 * @var callable
	 */
	protected $retention;

	/**
	 * Constructor.
	 *
	 * @param callable    $retention Retention resolver.
	 * @param object|null $db        Database.
	 */
	public function __construct( callable $retention, $db = null ) {
		$this->retention = $retention;
		$this->db        = $db;
	}

	/**
	 * Database.
	 *
	 * @return object
	 */
	protected function db() {

		if ( null === $this->db ) {
			global $wpdb;
			$this->db = $wpdb;
		}

		return $this->db;
	}

	/**
	 * Query builder.
	 *
	 * @return Query
	 */
	public function query() {
		return new Query( ( new Events_Table( $this->db() ) )->table_name(), ( new Days_Table( $this->db() ) )->table_name() );
	}

	/**
	 * Last rolled-up day ('' before the first rollup).
	 *
	 * @return string
	 */
	public static function rolled_until() {
		$day = get_option( self::OPTION, '' );
		return Query::is_day( $day ) ? $day : '';
	}

	/**
	 * Days the next run aggregates.
	 *
	 * @param string $rolled Last rolled-up day ('' = none).
	 * @param string $first  First day with raw rows ('' = none).
	 * @param int    $now    Time.
	 * @return string[]
	 */
	public static function pending_days( $rolled, $first, $now ) {

		$yesterday = gmdate( 'Y-m-d', (int) $now - 86400 );

		if ( '' !== $rolled ) {
			$from = Query::add_days( $rolled, 1 );
		} elseif ( '' !== $first ) {
			$from = $first;
		} else {
			return array();
		}

		if ( $from > $yesterday ) {
			return array();
		}

		return array_slice( Query::days_between( $from, $yesterday ), 0, self::MAX_DAYS );
	}

	/**
	 * Run the rollup and the retention cleanup.
	 *
	 * @param int $now Time (default: now).
	 * @return array{days:string[],deleted:int}
	 */
	public function run( $now = 0 ) {

		$now   = $now ? (int) $now : time();
		$db    = $this->db();
		$query = $this->query();

		if ( Events_Table::storage_unavailable( $db ) ) {
			return array(
				'days'    => array(),
				'deleted' => 0,
			);
		}

		$rolled = self::rolled_until();
		$first  = '';

		if ( '' === $rolled ) {
			list( $sql, $args ) = $query->first_raw_day();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
			$first = (string) $db->get_var( $db->prepare( $sql, $args ) );
			$first = Query::is_day( $first ) ? $first : '';
		}

		$days = self::pending_days( $rolled, $first, $now );
		$done = array();

		foreach ( $days as $day ) {
			list( $sql, $args ) = $query->rollup_day( $day );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
			if ( false === $db->query( $db->prepare( $sql, $args ) ) ) {
				break; // Not rolled up: this day and the next ones wait for the next run, and keep their raw rows.
			}
			$done[] = $day;
		}

		if ( $done ) {
			update_option( self::OPTION, end( $done ), false );
		} elseif ( ! $days && '' === $rolled && '' === $first ) {
			// Nothing recorded yet: start from yesterday so the next run has a fixed point.
			update_option( self::OPTION, gmdate( 'Y-m-d', $now - 86400 ), false );
		}

		$deleted = 0;
		$until   = self::rolled_until();

		foreach ( (array) call_user_func( $this->retention ) as $plugin => $retention ) {

			$retention = max( 1, (int) $retention );
			$before    = gmdate( 'Y-m-d', $now - $retention * 86400 );

			// Never delete raw rows of a day that is not rolled up yet.
			if ( '' === $until ) {
				continue;
			}
			$before = min( $before, Query::add_days( $until, 1 ) );

			list( $sql, $args ) = $query->retention( (string) $plugin, $before . ' 00:00:00' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
			$deleted += (int) $db->query( $db->prepare( $sql, $args ) );
		}

		return array(
			'days'    => $done,
			'deleted' => $deleted,
		);
	}
}
