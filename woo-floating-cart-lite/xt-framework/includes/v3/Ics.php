<?php
/**
 * Calendar files (.ics, RFC 5545).
 *
 * @package XTFW_Framework
 */

namespace XTFW;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes and reads iCalendar files: "Add to calendar", feeds, invitations, imports.
 *
 *     $ics    = Ics::write( array( $event, … ), array( 'name' => 'Our calendar' ) );
 *     $answer = Ics::parse( $text );          // $answer['events'] has the same keys
 *
 * An event has these keys, all optional but `uid` and `start`: `uid`, `start`, `end` (local `Y-m-d H:i:s`; for all-day
 * events the end is the first day after it), `tz` ('' or `UTC` = the times are UTC), `all_day`, `summary`, `description` (text),
 * `html` (the description as HTML, for Outlook), `location`, `url`, `status` (CONFIRMED, TENTATIVE, CANCELLED),
 * `sequence`, `stamp`, `created`, `modified` (UTC), `rrule`, `rdates`, `exdates` (local), `recurrence_id` (local start
 * of the date this one replaces), `organizer` (`name`, `email`), `attendees` (each `name`, `email`, `status`, `rsvp`),
 * `categories`, `geo` (`[ lat, lng ]`), `image` (URL), `alarms` (minutes before), `free` (does not block time).
 */
class Ics {

	const MIME = 'text/calendar; charset=utf-8';

	/**
	 * Zones tried first when a file only describes its zone by offsets.
	 */
	const COMMON_ZONES = array( 'Europe/London', 'Europe/Paris', 'Europe/Athens', 'America/New_York', 'America/Chicago', 'America/Denver', 'America/Phoenix', 'America/Los_Angeles', 'America/Anchorage', 'America/Halifax', 'America/St_Johns', 'America/Sao_Paulo', 'Asia/Dubai', 'Asia/Kolkata', 'Asia/Shanghai', 'Asia/Tokyo', 'Australia/Sydney', 'Australia/Brisbane', 'Australia/Adelaide', 'Pacific/Auckland' );

	/* ---------------------------------------------------------------- writing */

	/**
	 * Write a calendar.
	 *
	 * @param array[] $events   Events.
	 * @param array   $calendar `name`, `description`, `url`, `method` (PUBLISH, REQUEST, CANCEL), `product` (who made it),
	 *                          `refresh` (how often a subscriber should look again, minutes).
	 * @return string With CRLF line ends.
	 */
	public static function write( array $events, array $calendar = array() ) {

		$product = isset( $calendar['product'] ) ? (string) $calendar['product'] : 'XplodedThemes';
		$lines   = array( 'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//' . self::escape( $product ) . '//EN', 'CALSCALE:GREGORIAN' );

		if ( ! empty( $calendar['method'] ) ) {
			$lines[] = 'METHOD:' . preg_replace( '/[^A-Z]/', '', strtoupper( $calendar['method'] ) );
		}

		if ( ! empty( $calendar['name'] ) ) {
			$lines[] = 'NAME:' . self::escape( $calendar['name'] );
			$lines[] = 'X-WR-CALNAME:' . self::escape( $calendar['name'] );
		}

		if ( ! empty( $calendar['description'] ) ) {
			$lines[] = 'DESCRIPTION:' . self::escape( $calendar['description'] );
			$lines[] = 'X-WR-CALDESC:' . self::escape( $calendar['description'] );
		}

		if ( ! empty( $calendar['url'] ) ) {
			$lines[] = 'URL:' . self::uri( $calendar['url'] );
		}

		if ( ! empty( $calendar['refresh'] ) ) {
			$lines[] = 'REFRESH-INTERVAL;VALUE=DURATION:PT' . (int) $calendar['refresh'] . 'M';
			$lines[] = 'X-PUBLISHED-TTL:PT' . (int) $calendar['refresh'] . 'M';
		}

		$zones = array();
		$body  = array();

		foreach ( $events as $event ) {

			$tz = isset( $event['tz'] ) ? (string) $event['tz'] : '';

			if ( empty( $event['uid'] ) || empty( $event['start'] ) || ( '' !== $tz && ! Repeats::zone( $tz ) ) ) {
				continue;
			}

			$body = array_merge( $body, self::event( $event ) );

			if ( empty( $event['all_day'] ) && ! self::is_utc( $tz ) && ! self::is_offset( $tz ) ) {

				$from = (int) substr( $event['start'], 0, 4 );
				$to   = (int) substr( isset( $event['end'] ) ? $event['end'] : $event['start'], 0, 4 );

				if ( ! empty( $event['rrule'] ) ) {
					$rule = Repeats::parse( $event['rrule'] );
					$to   = is_wp_error( $rule ) || null === $rule['until'] ? $to + 15 : (int) gmdate( 'Y', $rule['until'] );
				}

				foreach ( isset( $event['rdates'] ) ? (array) $event['rdates'] : array() as $rdate ) {
					$to = max( $to, (int) substr( $rdate, 0, 4 ) );
				}

				$zones[ $tz ] = isset( $zones[ $tz ] ) ? array( min( $from, $zones[ $tz ][0] ), max( $to, $zones[ $tz ][1] ) ) : array( $from, $to );
			}
		}

		foreach ( $zones as $tz => $years ) {
			$lines = array_merge( $lines, self::timezone( $tz, $years[0], $years[1] ) );
		}

		return self::fold( array_merge( $lines, $body, array( 'END:VCALENDAR' ) ) );
	}

	/**
	 * Lines of an event.
	 *
	 * @param array $event Event.
	 * @return string[]
	 */
	protected static function event( array $event ) {

		$tz    = isset( $event['tz'] ) ? (string) $event['tz'] : '';
		$day   = ! empty( $event['all_day'] );
		$stamp = isset( $event['stamp'] ) ? $event['stamp'] : ( isset( $event['modified'] ) ? $event['modified'] : gmdate( 'Y-m-d H:i:s' ) );
		$out   = array(
			'BEGIN:VEVENT',
			'UID:' . self::escape( $event['uid'] ),
			'DTSTAMP:' . self::utc( $stamp ),
			self::when( 'DTSTART', array( $event['start'] ), $tz, $day ),
		);

		if ( ! empty( $event['end'] ) ) {

			$end = $event['end'];

			// An all-day event lasts one day at least.
			if ( $day && substr( $end, 0, 10 ) <= substr( $event['start'], 0, 10 ) ) {
				$end = gmdate( 'Y-m-d', strtotime( substr( $event['start'], 0, 10 ) . ' UTC' ) + 86400 );
			}

			$out[] = self::when( 'DTEND', array( $end ), $tz, $day );
		}

		if ( ! empty( $event['recurrence_id'] ) ) {
			$out[] = self::when( 'RECURRENCE-ID', array( $event['recurrence_id'] ), $tz, $day );
		}

		foreach ( ! empty( $event['rrule'] ) ? (array) $event['rrule'] : array() as $rule ) {

			$rule = Repeats::parse( $rule );

			if ( is_wp_error( $rule ) ) {
				continue;
			}

			// The end is a day for all-day events, and UTC for all others.
			if ( null !== $rule['until'] ) {
				if ( $day ) {
					$rule['until_day'] = true;
					$rule['until_utc'] = false;
				} elseif ( ! $rule['until_utc'] ) {
					$rule['until']     = strtotime( Repeats::to_utc( gmdate( 'Y-m-d H:i:s', $rule['until'] ), '' === $tz ? 'UTC' : $tz ) . ' UTC' );
					$rule['until_day'] = false;
					$rule['until_utc'] = true;
				}
			}

			$out[] = 'RRULE:' . Repeats::build( $rule );
		}

		foreach ( array(
			'rdates'  => 'RDATE',
			'exdates' => 'EXDATE',
		) as $key => $name ) {
			if ( ! empty( $event[ $key ] ) ) {
				$out[] = self::when( $name, (array) $event[ $key ], $tz, $day );
			}
		}

		foreach ( array(
			'summary'     => 'SUMMARY',
			'description' => 'DESCRIPTION',
			'location'    => 'LOCATION',
		) as $key => $name ) {
			if ( isset( $event[ $key ] ) && '' !== (string) $event[ $key ] ) {
				$out[] = $name . ':' . self::escape( $event[ $key ] );
			}
		}

		if ( ! empty( $event['html'] ) ) {
			$out[] = 'X-ALT-DESC;FMTTYPE=text/html:' . self::escape( $event['html'] );
		}

		if ( ! empty( $event['url'] ) ) {
			$out[] = 'URL:' . self::uri( $event['url'] );
		}

		if ( ! empty( $event['image'] ) ) {
			$out[] = 'IMAGE;VALUE=URI;DISPLAY=BADGE:' . self::uri( $event['image'] );
		}

		if ( ! empty( $event['geo'] ) && 2 === count( (array) $event['geo'] ) ) {
			$geo   = array_values( $event['geo'] );
			$out[] = 'GEO:' . self::decimal( $geo[0] ) . ';' . self::decimal( $geo[1] );
		}

		if ( ! empty( $event['categories'] ) ) {
			$out[] = 'CATEGORIES:' . implode( ',', array_map( array( __CLASS__, 'escape' ), (array) $event['categories'] ) );
		}

		if ( ! empty( $event['status'] ) && in_array( strtoupper( $event['status'] ), array( 'CONFIRMED', 'TENTATIVE', 'CANCELLED' ), true ) ) {
			$out[] = 'STATUS:' . strtoupper( $event['status'] );
		}

		$out[] = 'SEQUENCE:' . ( isset( $event['sequence'] ) ? max( 0, (int) $event['sequence'] ) : 0 );
		$out[] = 'TRANSP:' . ( empty( $event['free'] ) ? 'OPAQUE' : 'TRANSPARENT' );

		foreach ( array(
			'created'  => 'CREATED',
			'modified' => 'LAST-MODIFIED',
		) as $key => $name ) {
			if ( ! empty( $event[ $key ] ) ) {
				$out[] = $name . ':' . self::utc( $event[ $key ] );
			}
		}

		if ( ! empty( $event['organizer']['email'] ) ) {
			$out[] = 'ORGANIZER' . self::person( $event['organizer'] );
		}

		foreach ( isset( $event['attendees'] ) ? (array) $event['attendees'] : array() as $person ) {
			if ( ! empty( $person['email'] ) ) {
				$out[] = 'ATTENDEE;ROLE=REQ-PARTICIPANT'
					. ';PARTSTAT=' . ( isset( $person['status'] ) && in_array( strtoupper( $person['status'] ), array( 'ACCEPTED', 'DECLINED', 'TENTATIVE' ), true ) ? strtoupper( $person['status'] ) : 'NEEDS-ACTION' )
					. ( empty( $person['rsvp'] ) ? '' : ';RSVP=TRUE' )
					. self::person( $person );
			}
		}

		foreach ( isset( $event['alarms'] ) ? (array) $event['alarms'] : array() as $minutes ) {
			$out[] = 'BEGIN:VALARM';
			$out[] = 'ACTION:DISPLAY';
			$out[] = 'DESCRIPTION:' . self::escape( isset( $event['summary'] ) ? $event['summary'] : '' );
			$out[] = 'TRIGGER:-PT' . max( 0, (int) $minutes ) . 'M';
			$out[] = 'END:VALARM';
		}

		$out[] = 'END:VEVENT';

		return $out;
	}

	/**
	 * A date property: a day, UTC, or local with its zone.
	 *
	 * @param string   $name  Property.
	 * @param string[] $times Local times.
	 * @param string   $tz    Zone.
	 * @param bool     $day   All-day.
	 * @return string
	 */
	protected static function when( $name, array $times, $tz, $day ) {

		$out = array();

		// An offset such as +02:00 has no name to give: write UTC.
		$to_utc = ! $day && ! self::is_utc( $tz ) && self::is_offset( $tz );
		$utc    = $to_utc || self::is_utc( $tz );

		foreach ( $times as $time ) {
			if ( $day ) {
				$out[] = str_replace( '-', '', substr( $time, 0, 10 ) );
			} else {
				$out[] = self::compact( $to_utc ? Repeats::to_utc( $time, $tz ) : $time ) . ( $utc ? 'Z' : '' );
			}
		}

		return $name . ( $day ? ';VALUE=DATE' : ( $utc ? '' : ';TZID=' . $tz ) ) . ':' . implode( ',', $out );
	}

	/**
	 * Parameters and value of a person.
	 *
	 * @param array $person `name`, `email`.
	 * @return string
	 */
	protected static function person( array $person ) {

		$name  = isset( $person['name'] ) ? trim( (string) $person['name'] ) : '';
		$email = preg_replace( '/[^\x21-\x7e]|[<>",;:]/', '', (string) $person['email'] );

		return ( '' === $name ? '' : ';CN="' . strtr(
			$name,
			array(
				'^'    => '^^',
				'"'    => "^'",
				"\r\n" => '^n',
				"\n"   => '^n',
			)
		) . '"' ) . ':mailto:' . $email;
	}

	/**
	 * VTIMEZONE of a zone for a span of years.
	 *
	 * @param string $tz   Zone name.
	 * @param int    $from First year.
	 * @param int    $to   Last year.
	 * @return string[]
	 */
	public static function timezone( $tz, $from, $to ) {

		$zone  = new \DateTimeZone( $tz );
		$begin = gmmktime( 0, 0, 0, 1, 1, (int) $from - 1 );
		$until = gmmktime( 0, 0, 0, 12, 31, (int) $to + 1 );
		$moves = $zone->getTransitions( $begin, $until );
		$out   = array( 'BEGIN:VTIMEZONE', 'TZID:' . $tz, 'X-LIC-LOCATION:' . $tz );

		$first = $moves ? array_shift( $moves ) : array(
			'offset' => $zone->getOffset( new \DateTimeImmutable( '@' . $begin ) ),
			'abbr'   => $tz,
			'isdst'  => false,
		);

		$write = function ( $dst, $start, $before, $after, $name, $rule ) use ( &$out ) {
			$type  = $dst ? 'DAYLIGHT' : 'STANDARD';
			$out[] = 'BEGIN:' . $type;
			$out[] = 'DTSTART:' . gmdate( 'Ymd\THis', $start );
			$out[] = 'TZOFFSETFROM:' . self::offset( $before );
			$out[] = 'TZOFFSETTO:' . self::offset( $after );
			$out[] = 'TZNAME:' . self::escape( $name );
			if ( '' !== $rule ) {
				$out[] = $rule;
			}
			$out[] = 'END:' . $type;
		};

		$write( $first['isdst'], $begin + $first['offset'], $first['offset'], $first['offset'], $first['abbr'], '' );

		$groups = array();
		$offset = $first['offset'];

		foreach ( $moves as $move ) {
			$groups[ $offset . '|' . $move['offset'] . '|' . $move['abbr'] . '|' . (int) $move['isdst'] ][] = $move['ts'] + $offset;
			$offset = $move['offset'];
		}

		foreach ( $groups as $key => $times ) {

			list( $before, $after, $name, $dst ) = explode( '|', $key );

			$rule = self::yearly( $times, $until );

			if ( '' === $rule && count( $times ) > 1 ) {
				$rule = 'RDATE:' . implode(
					',',
					array_map(
						function ( $at ) {
							return gmdate( 'Ymd\THis', $at );
						},
						array_slice( $times, 1 )
					)
				);
			}

			$write( (bool) $dst, $times[0], (int) $before, (int) $after, $name, $rule );
		}

		$out[] = 'END:VTIMEZONE';

		return $out;
	}

	/**
	 * A yearly rule that gives exactly these clock changes, when there is one.
	 *
	 * @param int[] $times Local times of the changes.
	 * @param int   $until End of the span they were read for.
	 * @return string `RRULE:…`, or ''.
	 */
	protected static function yearly( array $times, $until ) {

		// It must still go on at the end of the span.
		if ( count( $times ) < 3 || (int) gmdate( 'Y', end( $times ) ) < (int) gmdate( 'Y', $until ) ) {
			return '';
		}

		$nth  = true;
		$last = true;
		$week = (int) ceil( gmdate( 'j', $times[0] ) / 7 );

		foreach ( $times as $i => $at ) {

			if ( gmdate( 'n D His', $at ) !== gmdate( 'n D His', $times[0] ) || (int) gmdate( 'Y', $at ) !== (int) gmdate( 'Y', $times[0] ) + $i ) {
				return '';
			}

			$nth  = $nth && (int) ceil( gmdate( 'j', $at ) / 7 ) === $week;
			$last = $last && (int) gmdate( 'j', $at ) + 7 > (int) gmdate( 't', $at );
		}

		if ( ! $nth && ! $last ) {
			return '';
		}

		return 'RRULE:FREQ=YEARLY;BYMONTH=' . gmdate( 'n', $times[0] ) . ';BYDAY=' . ( $last ? -1 : $week ) . strtoupper( substr( gmdate( 'D', $times[0] ), 0, 2 ) );
	}

	/**
	 * Offset as `+0100`.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	protected static function offset( $seconds ) {

		$abs = abs( $seconds );

		return ( $seconds < 0 ? '-' : '+' ) . gmdate( $abs % 60 ? 'His' : 'Hi', $abs );
	}

	/**
	 * Is a zone UTC.
	 *
	 * @param string $tz Zone.
	 * @return bool
	 */
	protected static function is_utc( $tz ) {
		return in_array( strtoupper( $tz ), array( '', 'UTC', 'Z', 'GMT', 'ETC/UTC', '+00:00' ), true );
	}

	/**
	 * Is a zone an offset without a name.
	 *
	 * @param string $tz Zone.
	 * @return bool
	 */
	protected static function is_offset( $tz ) {
		return 1 === preg_match( '/^[+-]\d/', $tz );
	}

	/**
	 * `Y-m-d H:i:s` as `YmdTHis`.
	 *
	 * @param string $time Time.
	 * @return string
	 */
	protected static function compact( $time ) {
		return gmdate( 'Ymd\THis', (int) strtotime( $time . ' UTC' ) );
	}

	/**
	 * A UTC time.
	 *
	 * @param string $time Time.
	 * @return string
	 */
	protected static function utc( $time ) {
		return self::compact( $time ) . 'Z';
	}

	/**
	 * A decimal number with a point, whatever the locale.
	 *
	 * @param mixed $value Number.
	 * @return string
	 */
	protected static function decimal( $value ) {
		return rtrim( rtrim( number_format( (float) $value, 6, '.', '' ), '0' ), '.' );
	}

	/**
	 * A URL without characters that end a line.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected static function uri( $url ) {
		return preg_replace( '/[\x00-\x20\x7f]/', '', (string) $url );
	}

	/**
	 * Escape text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function escape( $text ) {

		$text = strtr(
			(string) $text,
			array(
				'\\'   => '\\\\',
				';'    => '\;',
				','    => '\\,',
				"\r\n" => '\\n',
				"\n"   => '\\n',
				"\r"   => '\\n',
			)
		);

		return preg_replace( '/[\x00-\x08\x0b-\x1f\x7f]/', '', $text );
	}

	/**
	 * Join lines, folded at 75 bytes and never inside a character.
	 *
	 * @param string[] $lines Lines.
	 * @return string
	 */
	protected static function fold( array $lines ) {

		$out = '';

		foreach ( $lines as $line ) {

			$room = 75;

			while ( isset( $line[ $room ] ) ) {

				$cut = $room;

				while ( $cut > 1 && 0x80 === ( ord( $line[ $cut ] ) & 0xC0 ) ) {
					--$cut;
				}

				$out .= substr( $line, 0, $cut ) . "\r\n ";
				$line = substr( $line, $cut );
				$room = 74;
			}

			$out .= $line . "\r\n";
		}

		return $out;
	}

	/* ---------------------------------------------------------------- reading */

	/**
	 * Read a calendar file. Nothing in it is trusted: sanitize every text for where you use it.
	 *
	 * @param string $text File.
	 * @param array  $args `tz` (zone for times without one; default the calendar's, then the site's), `limit` (events, default 5000).
	 * @return array|\WP_Error `calendar` (`name`, `description`, `tz`, `method`), `events` (keys as in write(), and `start_utc`,
	 *                         `end_utc`, `recurrence_utc`), `skipped` (events without a start), `cut` (true when `limit` was reached).
	 */
	public static function parse( $text, array $args = array() ) {

		$text = (string) $text;
		$text = 0 === strncmp( $text, "\xEF\xBB\xBF", 3 ) ? substr( $text, 3 ) : $text;

		if ( ! preg_match( '/^\s*BEGIN:VCALENDAR/i', $text ) ) {
			return new \WP_Error( 'xtfw_ics', __( 'This is not a calendar file.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( ! preg_match( '//u', $text ) && function_exists( 'mb_convert_encoding' ) ) {
			$text = mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}

		// Unfold, then one property per line.
		$lines = preg_split( '/\r\n|\n|\r/', preg_replace( '/(?:\r\n|\n|\r)[ \t]/', '', $text ) );
		$limit = isset( $args['limit'] ) ? (int) $args['limit'] : 5000;
		$stack = array();
		$head  = array();
		$zones = array();
		$found = array();
		$cut   = false;

		foreach ( $lines as $line ) {

			$property = self::property( $line );

			if ( ! $property ) {
				continue;
			}

			list( $name, $params, $value ) = $property;

			if ( 'BEGIN' === $name ) {
				$stack[] = array(
					'type'  => strtoupper( trim( $value ) ),
					'props' => array(),
					'parts' => array(),
				);
				continue;
			}

			if ( 'END' === $name ) {

				$done = array_pop( $stack );

				if ( ! $done ) {
					continue;
				}

				if ( 'VEVENT' === $done['type'] ) {
					if ( count( $found ) >= $limit ) {
						$cut = true;
						break;
					}
					$found[] = $done;
				} elseif ( 'VTIMEZONE' === $done['type'] ) {
					$zones[ isset( $done['props']['TZID'] ) ? $done['props']['TZID'][0][1] : '' ] = $done;
				} elseif ( $stack ) {
					$stack[ count( $stack ) - 1 ]['parts'][] = $done;
				}
				continue;
			}

			if ( 1 === count( $stack ) ) {
				$head[ $name ] = $value;
			}

			if ( $stack ) {
				$stack[ count( $stack ) - 1 ]['props'][ $name ][] = array( $params, $value );
			}
		}

		$default = isset( $args['tz'] ) ? (string) $args['tz'] : '';

		if ( '' === $default && isset( $head['X-WR-TIMEZONE'] ) && Repeats::zone( trim( $head['X-WR-TIMEZONE'] ) ) ) {
			$default = trim( $head['X-WR-TIMEZONE'] );
		}

		if ( '' === $default ) {
			$default = Repeats::zone( '' )->getName();
		}

		$names   = array();
		$zone_of = function ( $id ) use ( &$names, $zones, $default ) {
			if ( ! isset( $names[ $id ] ) ) {
				$names[ $id ] = self::zone_name( $id, isset( $zones[ $id ] ) ? $zones[ $id ] : null, $default );
			}
			return $names[ $id ];
		};

		$events  = array();
		$skipped = 0;

		foreach ( $found as $raw ) {

			$event = self::read_event( $raw, $zone_of, $default );

			if ( $event ) {
				$events[] = $event;
			} else {
				++$skipped;
			}
		}

		return array(
			'calendar' => array(
				'name'        => self::unescape( isset( $head['X-WR-CALNAME'] ) ? $head['X-WR-CALNAME'] : ( isset( $head['NAME'] ) ? $head['NAME'] : '' ) ),
				'description' => self::unescape( isset( $head['X-WR-CALDESC'] ) ? $head['X-WR-CALDESC'] : ( isset( $head['DESCRIPTION'] ) ? $head['DESCRIPTION'] : '' ) ),
				'tz'          => $default,
				'method'      => isset( $head['METHOD'] ) ? strtoupper( trim( $head['METHOD'] ) ) : '',
			),
			'events'   => $events,
			'skipped'  => $skipped,
			'cut'      => $cut,
		);
	}

	/**
	 * Split a line into name, parameters and value.
	 *
	 * @param string $line Line.
	 * @return array|null
	 */
	protected static function property( $line ) {

		if ( ! preg_match( '/^([A-Za-z0-9-]+)((?:;[A-Za-z0-9-]+=(?:"[^"]*"|[^";:,]*)(?:,(?:"[^"]*"|[^";:,]*))*)*):(.*)$/s', $line, $m ) ) {
			return null;
		}

		$params = array();

		if ( '' !== $m[2] ) {
			preg_match_all( '/;([A-Za-z0-9-]+)=((?:"[^"]*"|[^";:])*)/', $m[2], $found, PREG_SET_ORDER );
			foreach ( $found as $one ) {
				$params[ strtoupper( $one[1] ) ] = strtr(
					trim( $one[2], '"' ),
					array(
						'^^' => '^',
						"^'" => '"',
						'^n' => "\n",
					)
				);
			}
		}

		return array( strtoupper( $m[1] ), $params, $m[3] );
	}

	/**
	 * An event from its properties.
	 *
	 * @param array    $raw     Component.
	 * @param callable $zone_of Zone name of a TZID.
	 * @param string   $floating Zone of times without one.
	 * @return array|null
	 */
	protected static function read_event( array $raw, $zone_of, $floating ) {

		$props = $raw['props'];
		$text  = function ( $name ) use ( $props ) {
			return isset( $props[ $name ] ) ? self::unescape( $props[ $name ][0][1] ) : '';
		};
		$start = isset( $props['DTSTART'] ) ? self::moment( $props['DTSTART'][0], $zone_of, $floating ) : null;

		if ( ! $start ) {
			return null;
		}

		$tz  = $start['tz'];
		$day = $start['day'];
		$end = isset( $props['DTEND'] ) ? self::moment( $props['DTEND'][0], $zone_of, $floating ) : null;

		if ( $end ) {
			// The end in the zone of the start.
			$end = $end['tz'] === $tz || $day ? $end['local'] : Repeats::to_local( $end['utc'], $tz );
		} elseif ( isset( $props['DURATION'] ) && preg_match( '/^\+?P(?:(\d+)W)?(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?(?:(\d+)S)?)?$/', trim( $props['DURATION'][0][1] ), $m ) ) {
			// Weeks and days are wall time, hours are real time.
			$m    = array_map( 'intval', array_pad( $m, 6, 0 ) );
			$end  = gmdate( 'Y-m-d H:i:s', strtotime( $start['local'] . ' UTC' ) + ( $m[1] * 7 + $m[2] ) * 86400 );
			$rest = $m[3] * 3600 + $m[4] * 60 + $m[5];
			$end  = $rest ? Repeats::to_local( gmdate( 'Y-m-d H:i:s', strtotime( Repeats::to_utc( $end, $tz ) . ' UTC' ) + $rest ), $tz ) : $end;
		} else {
			$end = $day ? gmdate( 'Y-m-d H:i:s', strtotime( $start['local'] . ' UTC' ) + 86400 ) : $start['local'];
		}

		$event = array(
			'uid'            => $text( 'UID' ),
			'start'          => $start['local'],
			'end'            => max( $end, $start['local'] ),
			'tz'             => $tz,
			'all_day'        => $day,
			'start_utc'      => $start['utc'],
			'end_utc'        => Repeats::to_utc( max( $end, $start['local'] ), $tz ),
			'summary'        => $text( 'SUMMARY' ),
			'description'    => $text( 'DESCRIPTION' ),
			'html'           => $text( 'X-ALT-DESC' ),
			'location'       => $text( 'LOCATION' ),
			'url'            => isset( $props['URL'] ) ? trim( $props['URL'][0][1] ) : '',
			'image'          => '',
			'status'         => strtoupper( $text( 'STATUS' ) ),
			'sequence'       => (int) $text( 'SEQUENCE' ),
			'free'           => 'TRANSPARENT' === strtoupper( $text( 'TRANSP' ) ),
			'rrule'          => isset( $props['RRULE'] ) ? trim( $props['RRULE'][0][1] ) : '',
			'rdates'         => array(),
			'exdates'        => array(),
			'recurrence_id'  => '',
			'recurrence_utc' => '',
			'categories'     => array(),
			'geo'            => array(),
			'organizer'      => array(),
			'attendees'      => array(),
			'alarms'         => array(),
			'stamp'          => '',
			'created'        => '',
			'modified'       => '',
		);

		// Several rules: keep them all.
		if ( isset( $props['RRULE'][1] ) ) {
			$event['rrule'] = array_map( 'trim', array_column( $props['RRULE'], 1 ) );
		}

		foreach ( array(
			'RDATE'  => 'rdates',
			'EXDATE' => 'exdates',
		) as $name => $key ) {
			foreach ( isset( $props[ $name ] ) ? $props[ $name ] : array() as $one ) {
				foreach ( explode( ',', $one[1] ) as $value ) {
					$at = self::moment( array( $one[0], explode( '/', $value )[0] ), $zone_of, $floating );
					if ( $at ) {
						$event[ $key ][] = $at['day'] && ! $day ? substr( $at['local'], 0, 10 ) : ( $at['tz'] === $tz || $day ? $at['local'] : Repeats::to_local( $at['utc'], $tz ) );
					}
				}
			}
		}

		if ( isset( $props['RECURRENCE-ID'] ) ) {
			$at = self::moment( $props['RECURRENCE-ID'][0], $zone_of, $floating );
			if ( $at ) {
				$event['recurrence_id']  = $at['tz'] === $tz || $day || $at['day'] ? $at['local'] : Repeats::to_local( $at['utc'], $tz );
				$event['recurrence_utc'] = $at['utc'];
			}
		}

		foreach ( array(
			'DTSTAMP'       => 'stamp',
			'CREATED'       => 'created',
			'LAST-MODIFIED' => 'modified',
		) as $name => $key ) {
			$at            = isset( $props[ $name ] ) ? self::moment( $props[ $name ][0], $zone_of, 'UTC' ) : null;
			$event[ $key ] = $at ? $at['utc'] : '';
		}

		foreach ( isset( $props['CATEGORIES'] ) ? $props['CATEGORIES'] : array() as $one ) {
			foreach ( preg_split( '/(?<!\\\\),/', $one[1] ) as $value ) {
				$event['categories'][] = self::unescape( trim( $value ) );
			}
		}

		if ( isset( $props['GEO'] ) && preg_match( '/^\s*(-?[\d.]+)\s*\\\\?[;,]\s*(-?[\d.]+)\s*$/', $props['GEO'][0][1], $m ) ) {
			$event['geo'] = array( (float) $m[1], (float) $m[2] );
		}

		if ( isset( $props['IMAGE'] ) ) {
			$event['image'] = trim( $props['IMAGE'][0][1] );
		} else {
			foreach ( isset( $props['ATTACH'] ) ? $props['ATTACH'] : array() as $one ) {
				if ( isset( $one[0]['FMTTYPE'] ) && 0 === stripos( $one[0]['FMTTYPE'], 'image/' ) && preg_match( '#^https?://#i', trim( $one[1] ) ) ) {
					$event['image'] = trim( $one[1] );
					break;
				}
			}
		}

		$person = function ( $one ) {
			return array(
				'name'   => isset( $one[0]['CN'] ) ? $one[0]['CN'] : '',
				'email'  => preg_replace( '/^mailto:/i', '', trim( $one[1] ) ),
				'status' => isset( $one[0]['PARTSTAT'] ) ? strtoupper( $one[0]['PARTSTAT'] ) : '',
			);
		};

		if ( isset( $props['ORGANIZER'] ) ) {
			$event['organizer'] = array_slice( $person( $props['ORGANIZER'][0] ), 0, 2 );
		}

		foreach ( isset( $props['ATTENDEE'] ) ? $props['ATTENDEE'] : array() as $one ) {
			$event['attendees'][] = $person( $one );
		}

		foreach ( $raw['parts'] as $part ) {
			if ( 'VALARM' === $part['type'] && isset( $part['props']['TRIGGER'] ) && preg_match( '/^-P(?:(\d+)D)?(?:T(?:(\d+)H)?(?:(\d+)M)?)?/', trim( $part['props']['TRIGGER'][0][1] ), $m ) ) {
				$m                 = array_map( 'intval', array_pad( $m, 4, 0 ) );
				$event['alarms'][] = $m[1] * 1440 + $m[2] * 60 + $m[3];
			}
		}

		return $event;
	}

	/**
	 * A date value.
	 *
	 * @param array    $property `[ params, value ]`.
	 * @param callable $zone_of  Zone name of a TZID.
	 * @param string   $floating Zone of times without one.
	 * @return array|null `local`, `utc`, `tz`, `day`.
	 */
	protected static function moment( array $property, $zone_of, $floating ) {

		if ( ! preg_match( '/^(\d{4})-?(\d\d)-?(\d\d)(?:T(\d\d):?(\d\d):?(\d\d)?(Z)?)?$/i', trim( $property[1] ), $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return null;
		}

		$day   = ! isset( $m[4] );
		$tz    = ! empty( $m[7] ) ? 'UTC' : ( isset( $property[0]['TZID'] ) && ! $day ? call_user_func( $zone_of, $property[0]['TZID'] ) : $floating );
		$local = "{$m[1]}-{$m[2]}-{$m[3]} " . ( $day ? '00:00:00' : "{$m[4]}:{$m[5]}:" . ( isset( $m[6] ) && '' !== $m[6] ? min( 59, (int) $m[6] ) : '00' ) );
		$local = gmdate( 'Y-m-d H:i:s', strtotime( $local . ' UTC' ) );

		return array(
			'local' => $local,
			'utc'   => Repeats::to_utc( $local, $tz ),
			'tz'    => $tz,
			'day'   => $day,
		);
	}

	/**
	 * A zone PHP knows, for a TZID: the name itself, the name inside it, a Windows name, or the zone
	 * whose clock changes are those the file describes.
	 *
	 * @param string     $id       TZID.
	 * @param array|null $zone     VTIMEZONE component.
	 * @param string     $fallback Zone when nothing fits.
	 * @return string
	 */
	protected static function zone_name( $id, $zone, $fallback ) {

		$tries = array( trim( $id ) );

		if ( preg_match( '#([A-Za-z_]+/[A-Za-z_+-]+(?:/[A-Za-z_]+)?)$#', $id, $m ) ) {
			$tries[] = $m[1];
			$tries[] = implode( '/', array_slice( explode( '/', $m[1] ), -2 ) );
		}

		if ( isset( $zone['props']['X-LIC-LOCATION'] ) ) {
			$tries[] = trim( $zone['props']['X-LIC-LOCATION'][0][1] );
		}

		if ( class_exists( 'IntlTimeZone' ) ) {
			$tries[] = (string) \IntlTimeZone::getIDForWindowsID( trim( $id ) );
		}

		foreach ( $tries as $name ) {
			// Only names with a clock behind them: "EST" and the like are fixed offsets, fine too.
			if ( '' !== $name && Repeats::zone( $name ) ) {
				return Repeats::zone( $name )->getName();
			}
		}

		$offsets = array();
		$months  = array();

		foreach ( $zone ? $zone['parts'] : array() as $part ) {
			if ( isset( $part['props']['TZOFFSETTO'] ) && preg_match( '/^([+-])(\d\d)(\d\d)/', trim( $part['props']['TZOFFSETTO'][0][1] ), $m ) ) {
				$offsets[ $part['type'] ] = ( '-' === $m[1] ? -1 : 1 ) * ( (int) $m[2] * 3600 + (int) $m[3] * 60 );
				if ( isset( $part['props']['RRULE'] ) && preg_match( '/BYMONTH=(\d+)/i', $part['props']['RRULE'][0][1], $m ) ) {
					$months[ $part['type'] ] = (int) $m[1];
				}
			}
		}

		if ( ! $offsets ) {
			return $fallback;
		}

		$year = (int) gmdate( 'Y' );

		foreach ( array_merge( self::COMMON_ZONES, \DateTimeZone::listIdentifiers() ) as $name ) {

			$real = array();

			foreach ( array_slice( (array) ( new \DateTimeZone( $name ) )->getTransitions( gmmktime( 0, 0, 0, 1, 1, $year ), gmmktime( 0, 0, 0, 12, 31, $year ) ), 0, 3 ) as $i => $move ) {
				$real[ $move['isdst'] ? 'DAYLIGHT' : 'STANDARD' ] = $move['offset'];
				if ( $i && isset( $months[ $move['isdst'] ? 'DAYLIGHT' : 'STANDARD' ] ) && (int) gmdate( 'n', $move['ts'] + $move['offset'] ) !== $months[ $move['isdst'] ? 'DAYLIGHT' : 'STANDARD' ] ) {
					continue 2;
				}
			}

			ksort( $real );
			ksort( $offsets );

			if ( $real === $offsets ) {
				return $name;
			}
		}

		$fixed = isset( $offsets['STANDARD'] ) ? $offsets['STANDARD'] : reset( $offsets );

		return ( $fixed < 0 ? '-' : '+' ) . gmdate( 'H:i', abs( $fixed ) );
	}

	/**
	 * Unescape text.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function unescape( $text ) {
		return strtr(
			(string) $text,
			array(
				'\\\\' => '\\',
				'\;'   => ';',
				'\\,'  => ',',
				'\\n'  => "\n",
				'\\N'  => "\n",
				'\\:'  => ':',
				'\\"'  => '"',
			)
		);
	}
}
