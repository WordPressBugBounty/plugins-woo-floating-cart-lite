<?php
/**
 * SQL for events: rollups, retention, reports and attribution.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every events query lives here. Methods return `array( $sql, $args )` for `$wpdb->prepare()`, so
 * they can be tested without a database.
 *
 * Reports read the rollups for days up to the last rolled-up day (`$split`) and raw rows after it,
 * so a report is complete even before the daily job has run. Days are UTC dates (`Y-m-d`).
 */
class Query {

	/**
	 * Raw events table name.
	 *
	 * @var string
	 */
	protected $events;

	/**
	 * Rollups table name.
	 *
	 * @var string
	 */
	protected $days;

	/**
	 * Constructor.
	 *
	 * @param string $events Raw events table (with prefix).
	 * @param string $days   Rollups table (with prefix).
	 */
	public function __construct( $events, $days ) {
		$this->events = (string) $events;
		$this->days   = (string) $days;
	}

	/**
	 * Is a string a `Y-m-d` date.
	 *
	 * @param mixed $day Value.
	 * @return bool
	 */
	public static function is_day( $day ) {

		if ( ! is_string( $day ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $day, $m ) ) {
			return false;
		}

		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Add days to a `Y-m-d` date.
	 *
	 * @param string $day  Day.
	 * @param int    $days Days to add (negative to go back).
	 * @return string
	 */
	public static function add_days( $day, $days ) {
		return gmdate( 'Y-m-d', strtotime( $day . ' 00:00:00 UTC' ) + (int) $days * 86400 );
	}

	/**
	 * Days from `$from` to `$to` inclusive.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 * @return string[]
	 */
	public static function days_between( $from, $to ) {

		$out = array();
		$day = $from;

		for ( $i = 0; $day <= $to && $i < 3700; $i++ ) {
			$out[] = $day;
			$day   = self::add_days( $day, 1 );
		}

		return $out;
	}

	/**
	 * Split a report range into the part read from rollups and the part read from raw rows.
	 *
	 * @param string $from  First day.
	 * @param string $to    Last day.
	 * @param string $split Last rolled-up day ('' when nothing was rolled up yet).
	 * @return array{days:array|null,raw:array|null} days: [ first day, last day ]; raw: [ from datetime, before datetime ].
	 */
	public static function ranges( $from, $to, $split ) {

		$days = null;
		$raw  = null;

		if ( '' !== $split && $from <= $split ) {
			$days = array( $from, min( $to, $split ) );
		}

		$raw_from = '' !== $split ? max( $from, self::add_days( $split, 1 ) ) : $from;

		if ( $raw_from <= $to ) {
			$raw = array( $raw_from . ' 00:00:00', self::add_days( $to, 1 ) . ' 00:00:00' );
		}

		return array(
			'days' => $days,
			'raw'  => $raw,
		);
	}

	/**
	 * `IN ( %s, %s … )` placeholders.
	 *
	 * @param array  $values Values.
	 * @param string $format Placeholder.
	 * @return string
	 */
	protected static function placeholders( array $values, $format = '%s' ) {
		return implode( ', ', array_fill( 0, max( 1, count( $values ) ), $format ) );
	}

	/**
	 * Aggregate one UTC day of raw rows into the rollups (idempotent: re-running replaces the day).
	 *
	 * @param string $day Day.
	 * @return array{0:string,1:array}
	 */
	public function rollup_day( $day ) {

		$sql = "INSERT INTO {$this->days} (plugin, event, object_id, day, count, value)"
			. ' SELECT plugin, event, object_id, %s, COUNT(*), COALESCE(SUM(value), 0)'
			. " FROM {$this->events} WHERE created >= %s AND created < %s"
			. ' GROUP BY plugin, event, object_id'
			. ' ON DUPLICATE KEY UPDATE count = VALUES(count), value = VALUES(value)';

		return array( $sql, array( $day, $day . ' 00:00:00', self::add_days( $day, 1 ) . ' 00:00:00' ) );
	}

	/**
	 * First day with raw rows (for the first rollup).
	 *
	 * @return array{0:string,1:array}
	 */
	public function first_raw_day() {
		return array( "SELECT DATE(MIN(created)) FROM {$this->events} WHERE 1 = %d", array( 1 ) );
	}

	/**
	 * Delete a plugin's raw rows created before a time.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $before Datetime (UTC).
	 * @return array{0:string,1:array}
	 */
	public function retention( $plugin, $before ) {
		return array( "DELETE FROM {$this->events} WHERE plugin = %s AND created < %s", array( $plugin, $before ) );
	}

	/**
	 * Union of rollups and raw rows for a plugin's events, grouped by `$group` (`object_id`, `day` or `event`).
	 *
	 * @param string   $plugin Plugin.
	 * @param string[] $events Events.
	 * @param string   $group  object_id|day|event.
	 * @param array    $ranges From ranges().
	 * @param bool     $objects Only rows with an object.
	 * @return array{0:string,1:array}|null Null when both ranges are empty.
	 */
	protected function union( $plugin, array $events, $group, array $ranges, $objects = false ) {

		$parts  = array();
		$args   = array();
		$in     = self::placeholders( $events );
		$object = $objects ? ' AND object_id > 0' : '';

		if ( $ranges['days'] ) {
			$parts[] = "SELECT {$group} AS k, SUM(count) AS c, SUM(value) AS v FROM {$this->days}"
				. " WHERE plugin = %s AND event IN ({$in}) AND day >= %s AND day <= %s{$object} GROUP BY {$group}";
			$args    = array_merge( $args, array( $plugin ), $events, $ranges['days'] );
		}

		if ( $ranges['raw'] ) {
			$raw_group = 'day' === $group ? 'DATE(created)' : $group;
			$parts[]   = "SELECT {$raw_group} AS k, COUNT(*) AS c, COALESCE(SUM(value), 0) AS v FROM {$this->events}"
				. " WHERE plugin = %s AND event IN ({$in}) AND created >= %s AND created < %s{$object} GROUP BY {$raw_group}";
			$args      = array_merge( $args, array( $plugin ), $events, $ranges['raw'] );
		}

		if ( ! $parts ) {
			return null;
		}

		return array( '(' . implode( ') UNION ALL (', $parts ) . ')', $args );
	}

	/**
	 * Top objects of one event: `object_id, count, value`, most first.
	 *
	 * @param string $plugin Plugin.
	 * @param string $event  Event.
	 * @param string $from   First day.
	 * @param string $to     Last day.
	 * @param string $split  Last rolled-up day.
	 * @param int    $limit  Rows.
	 * @param string $order  count|value.
	 * @return array{0:string,1:array}|null
	 */
	public function top( $plugin, $event, $from, $to, $split, $limit = 10, $order = 'count' ) {

		$union = $this->union( $plugin, array( $event ), 'object_id', self::ranges( $from, $to, $split ), true );

		if ( ! $union ) {
			return null;
		}

		$by = 'value' === $order ? 'value DESC, count DESC' : 'count DESC, value DESC';

		return array(
			"SELECT k AS object_id, SUM(c) AS count, SUM(v) AS value FROM ({$union[0]}) t GROUP BY k ORDER BY {$by}, object_id ASC LIMIT %d",
			array_merge( $union[1], array( max( 1, (int) $limit ) ) ),
		);
	}

	/**
	 * One event per day: `day, count, value`.
	 *
	 * @param string $plugin Plugin.
	 * @param string $event  Event.
	 * @param string $from   First day.
	 * @param string $to     Last day.
	 * @param string $split  Last rolled-up day.
	 * @return array{0:string,1:array}|null
	 */
	public function series( $plugin, $event, $from, $to, $split ) {

		$union = $this->union( $plugin, array( $event ), 'day', self::ranges( $from, $to, $split ) );

		if ( ! $union ) {
			return null;
		}

		return array( "SELECT k AS day, SUM(c) AS count, SUM(v) AS value FROM ({$union[0]}) t GROUP BY k ORDER BY k ASC", $union[1] );
	}

	/**
	 * Count and value per event: `event, count, value`.
	 *
	 * @param string   $plugin Plugin.
	 * @param string[] $events Events.
	 * @param string   $from   First day.
	 * @param string   $to     Last day.
	 * @param string   $split  Last rolled-up day.
	 * @return array{0:string,1:array}|null
	 */
	public function totals( $plugin, array $events, $from, $to, $split ) {

		if ( ! $events ) {
			return null;
		}

		$union = $this->union( $plugin, $events, 'event', self::ranges( $from, $to, $split ) );

		if ( ! $union ) {
			return null;
		}

		return array( "SELECT k AS event, SUM(c) AS count, SUM(v) AS value FROM ({$union[0]}) t GROUP BY k", $union[1] );
	}

	/**
	 * Count and value per event and day: `event, day, count, value` (XT dashboard metrics).
	 *
	 * @param string   $plugin Plugin.
	 * @param string[] $events Events.
	 * @param string   $from   First day.
	 * @param string   $to     Last day.
	 * @param string   $split  Last rolled-up day.
	 * @return array{0:string,1:array}|null
	 */
	public function event_days( $plugin, array $events, $from, $to, $split ) {

		if ( ! $events ) {
			return null;
		}

		$events = array_values( $events );
		$ranges = self::ranges( $from, $to, $split );
		$in     = self::placeholders( $events );
		$parts  = array();
		$args   = array();

		if ( $ranges['days'] ) {
			$parts[] = "SELECT event AS e, day AS d, SUM(count) AS c, SUM(value) AS v FROM {$this->days}"
				. " WHERE plugin = %s AND event IN ({$in}) AND day >= %s AND day <= %s GROUP BY event, day";
			$args    = array_merge( $args, array( $plugin ), $events, $ranges['days'] );
		}

		if ( $ranges['raw'] ) {
			$parts[] = "SELECT event AS e, DATE(created) AS d, COUNT(*) AS c, COALESCE(SUM(value), 0) AS v FROM {$this->events}"
				. " WHERE plugin = %s AND event IN ({$in}) AND created >= %s AND created < %s GROUP BY event, DATE(created)";
			$args    = array_merge( $args, array( $plugin ), $events, $ranges['raw'] );
		}

		if ( ! $parts ) {
			return null;
		}

		return array(
			'SELECT e AS event, d AS day, SUM(c) AS count, SUM(v) AS value FROM ((' . implode( ') UNION ALL (', $parts ) . ')) t GROUP BY e, d ORDER BY d ASC',
			$args,
		);
	}

	/**
	 * Events of a shopper (session hashes and/or user id) since a time, for attribution.
	 *
	 * @param array    $wanted   plugin => [ events ].
	 * @param string[] $sessions Session hashes.
	 * @param int      $user_id  User id (0 = guest).
	 * @param string   $since    Datetime (UTC).
	 * @return array{0:string,1:array}|null
	 */
	public function shopper_events( array $wanted, array $sessions, $user_id, $since ) {

		$who  = array();
		$args = array();

		if ( $sessions ) {
			$who[] = 'session IN (' . self::placeholders( $sessions ) . ')';
			$args  = array_merge( $args, array_values( $sessions ) );
		}

		if ( $user_id > 0 ) {
			$who[]  = 'user_id = %d';
			$args[] = (int) $user_id;
		}

		$pairs = array();
		foreach ( $wanted as $plugin => $events ) {
			if ( ! $events ) {
				continue;
			}
			$pairs[] = '(plugin = %s AND event IN (' . self::placeholders( $events ) . '))';
			$args    = array_merge( $args, array( (string) $plugin ), array_values( $events ) );
		}

		if ( ! $who || ! $pairs ) {
			return null;
		}

		$args[] = $since;

		return array(
			"SELECT plugin, event, object_id FROM {$this->events} WHERE (" . implode( ' OR ', $who ) . ') AND (' . implode( ' OR ', $pairs ) . ') AND object_id > 0 AND created >= %s',
			$args,
		);
	}

	/**
	 * Events of one email send (idempotent opens and clicks): `event, object_id`.
	 *
	 * @param string   $plugin Plugin.
	 * @param string[] $events Events.
	 * @param int      $send   Send id (ref_id).
	 * @return array{0:string,1:array}
	 */
	public function send_events( $plugin, array $events, $send ) {
		return array(
			"SELECT event, object_id FROM {$this->events} WHERE plugin = %s AND ref_id = %d AND event IN (" . self::placeholders( $events ) . ')',
			array_merge( array( (string) $plugin, (int) $send ), array_values( $events ) ),
		);
	}

	/**
	 * Email clicks of a shopper since a time, newest first (email attribution): `plugin, event, ref_id, created`.
	 *
	 * @param array    $wanted   plugin => [ email ids ].
	 * @param string[] $sessions Session hashes.
	 * @param int      $user_id  User id (0 = guest).
	 * @param string   $since    Datetime (UTC).
	 * @return array{0:string,1:array}|null
	 */
	public function email_clicks( array $wanted, array $sessions, $user_id, $since ) {

		$events = array();

		foreach ( $wanted as $plugin => $emails ) {
			$events[ $plugin ] = array_map(
				function ( $email ) {
					return 'email_click.' . $email;
				},
				array_values( (array) $emails )
			);
		}

		$sql = $this->shopper_events( $events, $sessions, $user_id, $since );

		if ( ! $sql ) {
			return null;
		}

		$sql[0] = str_replace( 'SELECT plugin, event, object_id FROM', 'SELECT plugin, event, ref_id, created FROM', $sql[0] ) . ' ORDER BY created DESC, id DESC LIMIT 200';

		return $sql;
	}
}
