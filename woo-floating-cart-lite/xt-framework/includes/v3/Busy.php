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
	 * Is it a time as MySQL writes it, so that times compare as text.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	protected static function is_time( $value ) {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $value );
	}
}
