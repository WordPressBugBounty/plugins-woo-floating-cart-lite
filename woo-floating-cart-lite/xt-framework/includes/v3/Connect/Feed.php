<?php
/**
 * Calendar files as busy time.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

use XTFW\Ics;
use XTFW\Repeats;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the .ics address of Airbnb, Booking.com, Vrbo and any calendar, and says when it is busy: repeats written out,
 * moved and cancelled dates in their place, "free" left out.
 */
final class Feed {

	/**
	 * Most entries of one feed.
	 */
	const MOST = 20000;

	/**
	 * Fetch and read a feed.
	 *
	 * @param string $url  Address.
	 * @param int    $from Unix time.
	 * @param int    $to   Unix time.
	 * @param array  $args `etag`, `modified` (of the last time), `tz` (of times without a zone).
	 * @return array|\WP_Error `busy` (as Calendar::read()), `etag`, `modified`, `same` (bool: nothing changed, `busy` is empty), `name`.
	 */
	public static function fetch( $url, $from, $to, array $args = array() ) {
		$headers = array( 'Accept' => 'text/calendar, */*;q=0.5' );
		if ( ! empty( $args['etag'] ) ) {
			$headers['If-None-Match'] = $args['etag'];
		}
		if ( ! empty( $args['modified'] ) ) {
			$headers['If-Modified-Since'] = $args['modified'];
		}
		$answer = Safe_Fetch::call( 'GET', $url, array( 'headers' => $headers ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( 304 === $answer['code'] ) {
			return array(
				'busy'     => array(),
				'same'     => true,
				'etag'     => isset( $args['etag'] ) ? $args['etag'] : '',
				'modified' => isset( $args['modified'] ) ? $args['modified'] : '',
				'name'     => '',
			);
		}
		if ( 200 !== $answer['code'] ) {
			/* translators: %s: number of an error. */
			return new \WP_Error( in_array( $answer['code'], array( 401, 403, 404, 410 ), true ) ? 'gone' : 'refused', sprintf( __( 'The other site no longer has a calendar at this address (error %s). Copy the calendar address there again and paste it here.', 'xt-framework' ), $answer['code'] ), array( 'status' => 400 ) );
		}
		$busy = self::busy( $answer['text'], $from, $to, isset( $args['tz'] ) ? (string) $args['tz'] : '' );
		if ( is_wp_error( $busy ) ) {
			return $busy;
		}
		return $busy + array(
			'same'     => false,
			'etag'     => isset( $answer['head']['etag'] ) ? $answer['head']['etag'] : '',
			'modified' => isset( $answer['head']['last-modified'] ) ? $answer['head']['last-modified'] : '',
		);
	}

	/**
	 * Busy time in a calendar file.
	 *
	 * @param string $text File.
	 * @param int    $from Unix time.
	 * @param int    $to   Unix time.
	 * @param string $tz   Zone of times without one.
	 * @return array|\WP_Error `busy`, `name`.
	 */
	public static function busy( $text, $from, $to, $tz = '' ) {
		// Half a file reads as "free from here on": only a whole one counts.
		if ( ! preg_match( '/END:VCALENDAR\s*$/i', (string) $text ) ) {
			return preg_match( '/^\s*(?:\xEF\xBB\xBF)?BEGIN:VCALENDAR/i', (string) $text )
				? Http::later( __( 'Only part of the calendar arrived. This often solves itself.', 'xt-framework' ) )
				: new \WP_Error( 'xtfw_ics', __( 'There is no calendar at this address. Copy the address that ends in .ics from the other site.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		$file = Ics::parse(
			$text,
			array(
				'tz'    => $tz,
				'limit' => self::MOST,
			)
		);
		if ( is_wp_error( $file ) ) {
			return $file;
		}
		if ( $file['cut'] ) {
			return new \WP_Error( 'too_big', __( 'This calendar has too many entries.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		$instead = array();
		foreach ( $file['events'] as $event ) {
			if ( '' !== $event['recurrence_id'] ) {
				$instead[ $event['uid'] ][] = $event['recurrence_id'];
			}
		}
		$out = array();
		foreach ( $file['events'] as $n => $event ) {
			if ( 'CANCELLED' === $event['status'] || $event['free'] ) {
				continue;
			}
			$uid = '' !== $event['uid'] ? $event['uid'] : md5( $event['start_utc'] . $event['end_utc'] . $n );
			if ( '' !== $event['recurrence_id'] || ( ! $event['rrule'] && ! $event['rdates'] ) ) {
				$dates = array(
					array(
						'key'         => $event['recurrence_id'],
						'start_utc'   => $event['start_utc'],
						'end_utc'     => $event['end_utc'],
						'start_local' => $event['start'],
						'end_local'   => $event['end'],
					),
				);
			} else {
				$long   = $event['all_day'] ? max( 1, (int) round( ( strtotime( $event['end'] ) - strtotime( $event['start'] ) ) / DAY_IN_SECONDS ) ) : max( 1, (int) round( ( strtotime( $event['end_utc'] ) - strtotime( $event['start_utc'] ) ) / 60 ) );
				$repeat = Repeats::create(
					array(
						'start'      => $event['start'],
						'tz'         => $event['tz'],
						'duration'   => $long,
						'all_day'    => $event['all_day'],
						'rrule'      => $event['rrule'],
						'rdates'     => $event['rdates'],
						'exdates'    => array_merge( $event['exdates'], isset( $instead[ $uid ] ) ? $instead[ $uid ] : array() ),
						'with_start' => true,
					)
				);
				if ( is_wp_error( $repeat ) ) {
					// A repeat we cannot read is no reason to call the time free.
					/* translators: %s: name of an entry in a calendar. */
					return new \WP_Error( 'xtfw_ics', sprintf( __( 'We cannot read the repeat of “%s” in this calendar.', 'xt-framework' ), sanitize_text_field( $event['summary'] ) ), array( 'status' => 400 ) );
				}
				$dates = $repeat->between( gmdate( 'Y-m-d H:i:s', $from ), gmdate( 'Y-m-d H:i:s', $to ), 3000 );
			}
			foreach ( $dates as $date ) {
				$start = (int) strtotime( $date['start_utc'] . ' UTC' );
				$end   = (int) strtotime( $date['end_utc'] . ' UTC' );
				if ( $end <= $from || $start >= $to || $end <= $start ) {
					continue;
				}
				$out[] = array(
					'uid'     => $uid . ( '' !== (string) $date['key'] && ( $event['rrule'] || '' !== $event['recurrence_id'] || $event['rdates'] ) ? '/' . preg_replace( '/\D/', '', $date['key'] ) : '' ),
					'start'   => $start,
					'end'     => $end,
					'title'   => $event['summary'],
					'all_day' => $event['all_day'],
					'first'   => $event['all_day'] ? substr( $date['start_local'], 0, 10 ) : '',
					'last'    => $event['all_day'] ? substr( $date['end_local'], 0, 10 ) : '',
				);
				if ( count( $out ) > self::MOST ) {
					return new \WP_Error( 'too_big', __( 'This calendar has too many entries.', 'xt-framework' ), array( 'status' => 400 ) );
				}
			}
		}
		return array(
			'busy' => $out,
			'name' => $file['calendar']['name'],
		);
	}
}
