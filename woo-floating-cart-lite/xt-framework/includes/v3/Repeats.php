<?php
/**
 * Repeat rules (RFC 5545 RRULE, RDATE, EXDATE).
 *
 * @package XTFW_Framework
 */

namespace XTFW;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Works out the dates of a repeating thing: a weekly class, opening hours, a repeat booking.
 *
 *     $repeat = Repeats::create( array(
 *         'start'    => '2026-03-02 19:00:00',              // local wall time of the first date
 *         'tz'       => 'Europe/Paris',
 *         'duration' => 90,                                  // minutes
 *         'rrule'    => 'FREQ=WEEKLY;BYDAY=MO,WE;COUNT=20',  // or array( …several rules… )
 *         'rdates'   => array( '2026-05-01 15:00:00' ),
 *         'exdates'  => array( '2026-04-06 19:00:00' ),
 *     ) );
 *     foreach ( $repeat->between( '2026-03-01 00:00:00', '2026-04-01 00:00:00' ) as $date ) { … }
 *
 * Rules are worked out in local time, then converted to UTC: a 19:00 class stays at 19:00 after a
 * clock change. A local time that does not exist moves forward by the gap; one that happens twice
 * is the first of the two. The `key` of a date is its local start as the rule gives it, before any
 * such move, so it never changes and identifies the date for ever.
 *
 * Supported: FREQ=DAILY|WEEKLY|MONTHLY|YEARLY, INTERVAL, COUNT, UNTIL, BYDAY (with ordinals),
 * BYMONTHDAY, BYMONTH, BYSETPOS, WKST. Anything else is refused with a WP_Error, never ignored.
 */
class Repeats {

	const DAYS = array( 'MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU' );

	/**
	 * No date after this year.
	 */
	const LAST_YEAR = 9999;

	/**
	 * A rule that gave nothing for this many years and periods has ended (30 February, …).
	 */
	const EMPTY_YEARS   = 100;
	const EMPTY_PERIODS = 1000;

	/**
	 * Local start: day number (days since 1970-01-01) and seconds in the day.
	 *
	 * @var int[]
	 */
	protected $start;

	/**
	 * Time zone.
	 *
	 * @var \DateTimeZone
	 */
	protected $tz;

	/**
	 * Length in seconds (timed dates) or days (all-day dates).
	 *
	 * @var int
	 */
	protected $length;

	/**
	 * All-day dates.
	 *
	 * @var bool
	 */
	protected $all_day;

	/**
	 * Parsed rules.
	 *
	 * @var array[]
	 */
	protected $rules = array();

	/**
	 * Added dates, as naive local seconds.
	 *
	 * @var int[]
	 */
	protected $rdates = array();

	/**
	 * Skipped dates, naive local seconds => true.
	 *
	 * @var array
	 */
	protected $exdates = array();

	/**
	 * Skipped whole days, day number => true.
	 *
	 * @var array
	 */
	protected $exdays = array();

	/**
	 * Build a repeat.
	 *
	 * @param array $args {
	 *     Arguments.
	 *
	 *     @type string          $start    First local start, `Y-m-d H:i:s` (or `Y-m-d`).
	 *     @type string          $tz       Time zone name or offset (default: the site's).
	 *     @type int             $duration Length in minutes; whole days for `all_day` (default 1).
	 *     @type bool            $all_day  All-day dates: start at 00:00, last `duration` days.
	 *     @type string|string[] $rrule    One or more RRULE values ('' = no rule: the start alone).
	 *     @type string[]        $rdates   Added local starts.
	 *     @type string[]        $exdates  Skipped local starts (`Y-m-d` skips the whole day).
	 *     @type bool            $with_start Always include the start, even when the rule does not match it.
	 * }
	 * @return Repeats|\WP_Error
	 */
	public static function create( array $args ) {

		$args = array_merge(
			array(
				'start'      => '',
				'tz'         => '',
				'duration'   => null,
				'all_day'    => false,
				'rrule'      => '',
				'rdates'     => array(),
				'exdates'    => array(),
				'with_start' => false,
			),
			$args
		);

		$start = self::parse_local( $args['start'] );

		if ( null === $start ) {
			return self::error( 'xtfw_repeat_start', __( 'The first date is not valid.', 'xt-framework' ) );
		}

		$tz = self::zone( $args['tz'] );

		if ( ! $tz ) {
			return self::error( 'xtfw_repeat_zone', __( 'Unknown time zone.', 'xt-framework' ) );
		}

		$self          = new self();
		$self->all_day = (bool) $args['all_day'];
		$self->tz      = $tz;
		$self->length  = $self->all_day
			? max( 1, (int) ( null === $args['duration'] ? 1 : $args['duration'] ) )
			: max( 0, (int) $args['duration'] ) * 60;

		if ( $self->all_day ) {
			$start -= self::mod( $start, 86400 );
		}

		$self->start = array( self::div( $start, 86400 ), self::mod( $start, 86400 ) );

		$rules = is_array( $args['rrule'] ) ? $args['rrule'] : array( $args['rrule'] );

		foreach ( $rules as $rule ) {

			if ( '' === trim( (string) $rule ) ) {
				continue;
			}

			$parsed = self::parse( $rule );

			if ( is_wp_error( $parsed ) ) {
				return $parsed;
			}

			$self->rules[] = $parsed;
		}

		if ( ! $self->rules || $args['with_start'] ) {
			$self->rdates[] = $start;
		}

		foreach ( (array) $args['rdates'] as $value ) {

			$at = self::parse_local( $value );

			if ( null === $at ) {
				return self::error( 'xtfw_repeat_date', __( 'An added date is not valid.', 'xt-framework' ) );
			}

			// A date without a time takes the time of the start.
			$self->rdates[] = $self->all_day || 10 >= strlen( trim( (string) $value ) ) ? self::div( $at, 86400 ) * 86400 + $self->start[1] : $at;
		}

		$self->rdates = array_values( array_unique( $self->rdates ) );
		sort( $self->rdates );

		foreach ( (array) $args['exdates'] as $value ) {

			$at = self::parse_local( $value );

			if ( null === $at ) {
				return self::error( 'xtfw_repeat_date', __( 'A skipped date is not valid.', 'xt-framework' ) );
			}

			if ( $self->all_day || 10 >= strlen( trim( (string) $value ) ) ) {
				$self->exdays[ self::div( $at, 86400 ) ] = true;
			} else {
				$self->exdates[ $at ] = true;
			}
		}

		return $self;
	}

	/* ---------------------------------------------------------------- reading dates */

	/**
	 * Dates that touch a window: they end after `$from` and start before `$to` (a date with no
	 * length counts when it starts at or after `$from`).
	 *
	 * @param string $from  UTC, `Y-m-d H:i:s`.
	 * @param string $to    UTC, `Y-m-d H:i:s`.
	 * @param int    $limit Most dates returned (0 = all).
	 * @return array[] See iterate().
	 */
	public function between( $from, $to, $limit = 0 ) {

		$out = array();

		foreach ( $this->iterate( $from, $to ) as $date ) {

			$out[] = $date;

			if ( $limit && count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The first dates.
	 *
	 * @param int $limit How many.
	 * @return array[] See iterate().
	 */
	public function first( $limit ) {

		$out = array();

		if ( $limit < 1 ) {
			return $out;
		}

		foreach ( $this->iterate() as $date ) {

			$out[] = $date;

			if ( count( $out ) >= $limit ) {
				break;
			}
		}

		return $out;
	}

	/**
	 * The first date that starts at or after a moment.
	 *
	 * @param string $after UTC, `Y-m-d H:i:s`.
	 * @return array|null
	 */
	public function next( $after ) {

		$after = (string) $after;

		foreach ( $this->iterate( $after ) as $date ) {
			if ( $date['start_utc'] >= $after ) {
				return $date;
			}
		}

		return null;
	}

	/**
	 * Does the repeat ever end by itself (every rule has COUNT or UNTIL).
	 *
	 * @return bool
	 */
	public function is_finite() {

		foreach ( $this->rules as $rule ) {
			if ( ! $rule['count'] && null === $rule['until'] ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Walk the dates in order. Without `$to` a never-ending rule goes on until the year 9999, so
	 * break out yourself; the walk always ends.
	 *
	 * Each date: `key` (local start by the rule, permanent), `start_local`, `end_local`, `start_utc`,
	 * `end_utc` (`Y-m-d H:i:s`), `tz`, `all_day`, `moved` (true when a clock change moved the start).
	 *
	 * @param string|null $from UTC: skip dates that ended by then.
	 * @param string|null $to   UTC: stop at dates that start then or later.
	 * @return \Generator
	 */
	public function iterate( $from = null, $to = null ) {

		$from_ts = null === $from ? null : self::parse_local( $from );
		$to_ts   = null === $to ? null : self::parse_local( $to );

		// A naive local start may differ from UTC by up to 15 hours, plus the length.
		$span  = $this->all_day ? $this->length * 86400 : $this->length;
		$low   = null === $from_ts ? null : $from_ts - $span - 2 * 86400;
		$high  = null === $to_ts ? null : $to_ts + 2 * 86400;
		$walks = array();

		if ( $this->rdates ) {
			$walks[] = $this->walk_list( $this->rdates );
		}

		foreach ( $this->rules as $rule ) {
			$walks[] = $this->walk_rule( $rule, $low, $high );
		}

		$last = null;

		while ( $walks ) {

			$best = null;

			foreach ( $walks as $i => $walk ) {
				if ( ! $walk->valid() ) {
					unset( $walks[ $i ] );
				} elseif ( null === $best || $walk->current() < $walks[ $best ]->current() ) {
					$best = $i;
				}
			}

			if ( null === $best ) {
				return;
			}

			$at = $walks[ $best ]->current();
			$walks[ $best ]->next();

			if ( $at === $last ) {
				continue;
			}

			$last = $at;

			if ( isset( $this->exdates[ $at ] ) || isset( $this->exdays[ self::div( $at, 86400 ) ] ) ) {
				continue;
			}

			if ( null !== $high && $at > $high ) {
				return;
			}

			$date    = $this->date( $at );
			$from_ok = null === $from || $date['end_utc'] > self::format( $from_ts ) || ( $date['start_utc'] === $date['end_utc'] && $date['start_utc'] >= self::format( $from_ts ) );

			if ( $from_ok && ( null === $to || $date['start_utc'] < self::format( $to_ts ) ) ) {
				yield $date;
			}
		}
	}

	/**
	 * One date from its naive local start.
	 *
	 * @param int $at Naive local seconds.
	 * @return array
	 */
	protected function date( $at ) {

		$start = self::local_seconds_to_utc( $at, $this->tz );
		$end   = $this->all_day
			? self::local_seconds_to_utc( $at + $this->length * 86400, $this->tz )
			: $start + $this->length;
		$local = $start + self::offset( $this->tz, $start );

		return array(
			'key'         => self::format( $at ),
			'start_local' => self::format( $local ),
			'end_local'   => self::format( $end + self::offset( $this->tz, $end ) ),
			'start_utc'   => self::format( $start ),
			'end_utc'     => self::format( $end ),
			'tz'          => $this->tz->getName(),
			'all_day'     => $this->all_day,
			'moved'       => $local !== $at,
		);
	}

	/**
	 * Walk a list.
	 *
	 * @param int[] $list Sorted naive local seconds.
	 * @return \Generator
	 */
	protected function walk_list( array $list ) {
		foreach ( $list as $at ) {
			yield $at;
		}
	}

	/**
	 * Walk one rule: naive local starts in order.
	 *
	 * @param array    $rule Parsed rule.
	 * @param int|null $low  Naive local seconds before which dates are not needed.
	 * @param int|null $high Naive local seconds after which the walk stops.
	 * @return \Generator
	 */
	protected function walk_rule( array $rule, $low, $high ) {

		list( $first_day, $seconds ) = $this->start;

		$until  = $rule['until'];
		$count  = 0;
		$n      = 0;
		$origin = $this->period_origin( $rule, $first_day );

		// Without COUNT the periods before the window need not be walked.
		if ( ! $rule['count'] && null !== $low && $low > $first_day * 86400 ) {
			$n = max( 0, $this->period_of( $rule, $origin, self::div( $low, 86400 ) ) - 1 );
		}

		$empty = 0;
		$since = null;

		while ( true ) {

			list( $year, $days ) = $this->expand( $rule, $origin, $n, $first_day );
			++$n;

			if ( $year > self::LAST_YEAR ) {
				return;
			}

			if ( null === $since ) {
				$since = $year;
			}

			if ( ! $days ) {

				++$empty;

				if ( $empty >= self::EMPTY_PERIODS && $year - $since >= self::EMPTY_YEARS ) {
					return;
				}

				// Nothing in this period: it may still lie past the window.
				if ( null !== $high && $year > (int) gmdate( 'Y', $high ) ) {
					return;
				}

				continue;
			}

			$empty = 0;
			$since = $year;

			foreach ( $days as $day ) {

				if ( $day < $first_day ) {
					continue;
				}

				$at = $day * 86400 + $seconds;

				if ( null !== $until ) {

					if ( $rule['until_utc'] ? self::local_seconds_to_utc( $at, $this->tz ) > $until : $at > $until ) {
						return;
					}
				}

				if ( null !== $high && $at > $high ) {
					return;
				}

				++$count;

				if ( null === $low || $at >= $low ) {
					yield $at;
				}

				if ( $rule['count'] && $count >= $rule['count'] ) {
					return;
				}
			}
		}
	}

	/**
	 * Where period 0 of a rule starts: a day number (daily, weekly), months since year 0 (monthly) or a year.
	 *
	 * @param array $rule      Rule.
	 * @param int   $first_day Day number of the start.
	 * @return int
	 */
	protected function period_origin( array $rule, $first_day ) {

		if ( 'DAILY' === $rule['freq'] ) {
			return $first_day;
		}

		if ( 'WEEKLY' === $rule['freq'] ) {
			return $first_day - self::mod( self::weekday( $first_day ) - $rule['wkst'], 7 );
		}

		list( $year, $month ) = self::from_day( $first_day );

		return 'MONTHLY' === $rule['freq'] ? $year * 12 + $month - 1 : $year;
	}

	/**
	 * Which period a day falls in.
	 *
	 * @param array $rule   Rule.
	 * @param int   $origin Period 0.
	 * @param int   $day    Day number.
	 * @return int
	 */
	protected function period_of( array $rule, $origin, $day ) {

		if ( 'DAILY' === $rule['freq'] ) {
			$n = $day - $origin;
		} elseif ( 'WEEKLY' === $rule['freq'] ) {
			$n = self::div( $day - $origin, 7 );
		} else {
			list( $year, $month ) = self::from_day( $day );
			$n                    = 'MONTHLY' === $rule['freq'] ? $year * 12 + $month - 1 - $origin : $year - $origin;
		}

		return self::div( $n, $rule['interval'] );
	}

	/**
	 * The days of one period.
	 *
	 * @param array $rule      Rule.
	 * @param int   $origin    Period 0.
	 * @param int   $n         Period.
	 * @param int   $first_day Day number of the start.
	 * @return array `[ year of the period, sorted day numbers ]`.
	 */
	protected function expand( array $rule, $origin, $n, $first_day ) {

		$step = $n * $rule['interval'];
		$days = array();

		switch ( $rule['freq'] ) {

			case 'DAILY':
				$day  = $origin + $step;
				$year = self::from_day( $day )[0];

				if ( $this->matches( $rule, $day ) ) {
					$days[] = $day;
				}
				break;

			case 'WEEKLY':
				$week = $origin + $step * 7;
				$year = self::from_day( $week )[0];

				for ( $day = $week; $day < $week + 7; $day++ ) {

					$on = $rule['byday'] ? true : self::weekday( $day ) === self::weekday( $first_day );

					if ( $on && $this->matches( $rule, $day ) ) {
						$days[] = $day;
					}
				}
				break;

			case 'MONTHLY':
				$month = $origin + $step;
				$year  = self::div( $month, 12 );
				$days  = $this->month_days( $rule, $year, self::mod( $month, 12 ) + 1, $first_day );
				break;

			default:
				$year = $origin + $step;
				$days = $this->year_days( $rule, $year, $first_day );
		}

		if ( $rule['bysetpos'] && $days ) {

			$size = count( $days );
			$keep = array();

			foreach ( $rule['bysetpos'] as $pos ) {
				$index = $pos > 0 ? $pos - 1 : $size + $pos;
				if ( isset( $days[ $index ] ) ) {
					$keep[ $days[ $index ] ] = $days[ $index ];
				}
			}

			sort( $keep );
			$days = $keep;
		}

		return array( $year, $days );
	}

	/**
	 * Days of a month for a rule (all BY parts but BYSETPOS).
	 *
	 * @param array $rule      Rule.
	 * @param int   $year      Year.
	 * @param int   $month     Month.
	 * @param int   $first_day Day number of the start.
	 * @return int[]
	 */
	protected function month_days( array $rule, $year, $month, $first_day ) {

		if ( $rule['bymonth'] && ! in_array( $month, $rule['bymonth'], true ) ) {
			return array();
		}

		$first  = self::to_day( $year, $month, 1 );
		$length = self::month_length( $year, $month );

		if ( $rule['bymonthday'] ) {
			$days = array();
			foreach ( $rule['bymonthday'] as $mday ) {
				$mday = $mday > 0 ? $mday : $length + 1 + $mday;
				if ( $mday >= 1 && $mday <= $length ) {
					$days[ $mday ] = $first + $mday - 1;
				}
			}
			sort( $days );
		} elseif ( $rule['byday'] ) {
			$days = range( $first, $first + $length - 1 );
		} else {
			$mday = self::from_day( $first_day )[2];
			return $mday <= $length ? array( $first + $mday - 1 ) : array();
		}

		return $rule['byday'] ? $this->on_weekdays( $rule['byday'], $days, $first, $length ) : $days;
	}

	/**
	 * Days of a year for a rule.
	 *
	 * @param array $rule      Rule.
	 * @param int   $year      Year.
	 * @param int   $first_day Day number of the start.
	 * @return int[]
	 */
	protected function year_days( array $rule, $year, $first_day ) {

		// "20MO" counts in the year, unless BYMONTH makes it count in each month.
		if ( $rule['byday'] && ! $rule['bymonth'] ) {

			$first  = self::to_day( $year, 1, 1 );
			$length = self::to_day( $year + 1, 1, 1 ) - $first;

			if ( $rule['bymonthday'] ) {
				$days  = array();
				$plain = array_merge( $rule, array( 'byday' => array() ) );
				for ( $month = 1; $month <= 12; $month++ ) {
					$days = array_merge( $days, $this->month_days( $plain, $year, $month, $first_day ) );
				}
			} else {
				$days = range( $first, $first + $length - 1 );
			}

			return $this->on_weekdays( $rule['byday'], $days, $first, $length );
		}

		$months = $rule['bymonth'];

		if ( ! $months ) {
			$months = $rule['bymonthday'] ? range( 1, 12 ) : array( self::from_day( $first_day )[1] );
		}

		$days = array();

		foreach ( $months as $month ) {
			$days = array_merge( $days, $this->month_days( $rule, $year, $month, $first_day ) );
		}

		return $days;
	}

	/**
	 * Keep the days that match BYDAY, ordinals counted from the start and the end of a period.
	 *
	 * @param array[] $byday  `[ ordinal, weekday ]` pairs.
	 * @param int[]   $days   Day numbers.
	 * @param int     $first  First day of the period.
	 * @param int     $length Days in the period.
	 * @return int[]
	 */
	protected function on_weekdays( array $byday, array $days, $first, $length ) {

		$out = array();

		foreach ( $days as $day ) {

			$weekday = self::weekday( $day );
			$nth     = self::div( $day - $first, 7 ) + 1;
			$back    = - ( self::div( $first + $length - 1 - $day, 7 ) + 1 );

			foreach ( $byday as $pair ) {
				if ( $pair[1] === $weekday && ( 0 === $pair[0] || $pair[0] === $nth || $pair[0] === $back ) ) {
					$out[] = $day;
					break;
				}
			}
		}

		return $out;
	}

	/**
	 * BYMONTH, BYMONTHDAY and BYDAY as limits of a single day (daily and weekly rules; an ordinal
	 * has no meaning there and is not looked at).
	 *
	 * @param array $rule Rule.
	 * @param int   $day  Day number.
	 * @return bool
	 */
	protected function matches( array $rule, $day ) {

		if ( $rule['byday'] && ! in_array( self::weekday( $day ), array_column( $rule['byday'], 1 ), true ) ) {
			return false;
		}

		if ( ! $rule['bymonth'] && ! $rule['bymonthday'] ) {
			return true;
		}

		list( $year, $month, $mday ) = self::from_day( $day );

		if ( $rule['bymonth'] && ! in_array( $month, $rule['bymonth'], true ) ) {
			return false;
		}

		return ! $rule['bymonthday']
			|| in_array( $mday, $rule['bymonthday'], true )
			|| in_array( $mday - self::month_length( $year, $month ) - 1, $rule['bymonthday'], true );
	}

	/* ---------------------------------------------------------------- the rule as text */

	/**
	 * Parse an RRULE value (with or without the `RRULE:` name).
	 *
	 * @param string $rule Rule.
	 * @return array|\WP_Error `freq`, `interval`, `count` (0 = none), `until` (seconds, or null),
	 *                         `until_utc`, `until_day`, `byday` ([ordinal, 0 = Monday] pairs), `bymonthday`, `bymonth`,
	 *                         `bysetpos`, `wkst` (0 = Monday).
	 */
	public static function parse( $rule ) {

		$rule = strtoupper( trim( preg_replace( '/^\s*RRULE\s*:/i', '', (string) $rule ) ) );
		$out  = array(
			'freq'       => '',
			'interval'   => 1,
			'count'      => 0,
			'until'      => null,
			'until_utc'  => false,
			'until_day'  => false,
			'byday'      => array(),
			'bymonthday' => array(),
			'bymonth'    => array(),
			'bysetpos'   => array(),
			'wkst'       => 0,
		);

		$seen = array();

		foreach ( array_filter( explode( ';', $rule ), 'strlen' ) as $part ) {

			$pair = explode( '=', $part, 2 );
			$name = trim( $pair[0] );
			$text = isset( $pair[1] ) ? trim( $pair[1] ) : '';

			if ( '' === $text || isset( $seen[ $name ] ) ) {
				return self::bad_rule( $part );
			}

			$seen[ $name ] = true;

			switch ( $name ) {

				case 'FREQ':
					if ( ! in_array( $text, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
						return self::bad_rule( $part );
					}
					$out['freq'] = $text;
					break;

				case 'INTERVAL':
				case 'COUNT':
					if ( ! preg_match( '/^[0-9]{1,6}$/', $text ) || (int) $text < 1 ) {
						return self::bad_rule( $part );
					}
					$out[ strtolower( $name ) ] = (int) $text;
					break;

				case 'UNTIL':
					$until = self::parse_local( $text );
					if ( null === $until ) {
						return self::bad_rule( $part );
					}
					$out['until_day'] = 8 === strlen( $text ) || 10 === strlen( $text );
					$out['until_utc'] = 'Z' === substr( $text, -1 );
					$out['until']     = $out['until_day'] ? $until + 86399 : $until;
					break;

				case 'BYDAY':
					foreach ( explode( ',', $text ) as $item ) {
						if ( ! preg_match( '/^([+-]?[0-9]{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', trim( $item ), $m ) || ( '' !== $m[1] && ( 0 === (int) $m[1] || abs( (int) $m[1] ) > 53 ) ) ) {
							return self::bad_rule( $part );
						}
						$out['byday'][] = array( (int) $m[1], (int) array_search( $m[2], self::DAYS, true ) );
					}
					break;

				case 'BYMONTHDAY':
				case 'BYMONTH':
				case 'BYSETPOS':
					$max  = array(
						'BYMONTHDAY' => 31,
						'BYMONTH'    => 12,
						'BYSETPOS'   => 366,
					);
					$list = array();
					foreach ( explode( ',', $text ) as $item ) {
						$item = trim( $item );
						if ( ! preg_match( '/^[+-]?[0-9]{1,3}$/', $item ) || 0 === (int) $item || abs( (int) $item ) > $max[ $name ] || ( 'BYMONTH' === $name && (int) $item < 0 ) ) {
							return self::bad_rule( $part );
						}
						$list[] = (int) $item;
					}
					$list = array_values( array_unique( $list ) );
					sort( $list );
					$out[ strtolower( $name ) ] = $list;
					break;

				case 'WKST':
					$day = array_search( $text, self::DAYS, true );
					if ( false === $day ) {
						return self::bad_rule( $part );
					}
					$out['wkst'] = (int) $day;
					break;

				default:
					return self::bad_rule( $part );
			}
		}

		if ( '' === $out['freq'] ) {
			return self::bad_rule( 'FREQ' );
		}

		if ( $out['count'] && null !== $out['until'] ) {
			return self::error( 'xtfw_repeat_rule', __( 'A repeat ends after a number of dates or on a day, not both.', 'xt-framework' ) );
		}

		if ( $out['bysetpos'] && ! $out['byday'] && ! $out['bymonthday'] && ! $out['bymonth'] ) {
			return self::bad_rule( 'BYSETPOS' );
		}

		return $out;
	}

	/**
	 * Write a parsed rule back as an RRULE value (without `RRULE:`).
	 *
	 * @param array $rule Rule as parse() returns it (missing keys take their default).
	 * @return string
	 */
	public static function build( array $rule ) {

		$parts = array( 'FREQ=' . $rule['freq'] );

		if ( ! empty( $rule['interval'] ) && 1 !== (int) $rule['interval'] ) {
			$parts[] = 'INTERVAL=' . (int) $rule['interval'];
		}

		if ( ! empty( $rule['count'] ) ) {
			$parts[] = 'COUNT=' . (int) $rule['count'];
		} elseif ( isset( $rule['until'] ) ) {
			$parts[] = 'UNTIL=' . gmdate( empty( $rule['until_day'] ) ? 'Ymd\THis' : 'Ymd', $rule['until'] ) . ( empty( $rule['until_utc'] ) ? '' : 'Z' );
		}

		foreach ( array( 'bymonth', 'bymonthday' ) as $key ) {
			if ( ! empty( $rule[ $key ] ) ) {
				$parts[] = strtoupper( $key ) . '=' . implode( ',', $rule[ $key ] );
			}
		}

		if ( ! empty( $rule['byday'] ) ) {
			$days = array();
			foreach ( $rule['byday'] as $pair ) {
				$days[] = ( $pair[0] ? $pair[0] : '' ) . self::DAYS[ $pair[1] ];
			}
			$parts[] = 'BYDAY=' . implode( ',', $days );
		}

		if ( ! empty( $rule['bysetpos'] ) ) {
			$parts[] = 'BYSETPOS=' . implode( ',', $rule['bysetpos'] );
		}

		if ( ! empty( $rule['wkst'] ) ) {
			$parts[] = 'WKST=' . self::DAYS[ $rule['wkst'] ];
		}

		return implode( ';', $parts );
	}

	/**
	 * The rule in plain words: "Every 2 weeks on Monday and Wednesday, 10 times".
	 *
	 * Weekdays, months and dates come out in the site's language (or the one switched to).
	 *
	 * @param string $rule  RRULE value.
	 * @param string $start Local start, `Y-m-d H:i:s`: names the day a rule leaves open ("on 14 March").
	 * @return string '' for a rule that is not valid.
	 */
	public static function describe( $rule, $start = '' ) {

		$rule = is_array( $rule ) ? $rule : self::parse( $rule );

		if ( is_wp_error( $rule ) ) {
			return '';
		}

		$at    = self::parse_local( $start );
		$first = null === $at ? null : self::from_day( self::div( $at, 86400 ) );
		$n     = $rule['interval'];
		$on    = '';

		$days     = array_values( array_unique( array_column( $rule['byday'], 1 ) ) );
		$ordinals = array_filter( array_column( $rule['byday'], 0 ) );
		$sorted   = $days;
		sort( $sorted );
		$weekdays = array( 0, 1, 2, 3, 4 ) === $sorted && ! $ordinals;

		// "Every day" said with seven weekdays, "every weekday" with five.
		$plain = ! $rule['bymonth'] && ! $rule['bymonthday'] && ! $rule['bysetpos'];

		if ( 'WEEKLY' === $rule['freq'] && 1 === $n && $plain && 7 === count( $days ) ) {
			$text = __( 'Every day', 'xt-framework' );
		} elseif ( in_array( $rule['freq'], array( 'DAILY', 'WEEKLY' ), true ) && 1 === $n && $plain && $weekdays ) {
			$text = __( 'Every weekday', 'xt-framework' );
		} else {

			switch ( $rule['freq'] ) {
				case 'DAILY':
					/* translators: %d: number of days. */
					$text = 1 === $n ? __( 'Every day', 'xt-framework' ) : sprintf( _n( 'Every %d day', 'Every %d days', $n, 'xt-framework' ), $n );
					break;
				case 'WEEKLY':
					/* translators: %d: number of weeks. */
					$text = 1 === $n ? __( 'Every week', 'xt-framework' ) : sprintf( _n( 'Every %d week', 'Every %d weeks', $n, 'xt-framework' ), $n );
					break;
				case 'MONTHLY':
					/* translators: %d: number of months. */
					$text = 1 === $n ? __( 'Every month', 'xt-framework' ) : sprintf( _n( 'Every %d month', 'Every %d months', $n, 'xt-framework' ), $n );
					break;
				default:
					/* translators: %d: number of years. */
					$text = 1 === $n ? __( 'Every year', 'xt-framework' ) : sprintf( _n( 'Every %d year', 'Every %d years', $n, 'xt-framework' ), $n );
			}

			if ( ! $rule['byday'] && ! $rule['bymonthday'] && $first ) {
				if ( 'WEEKLY' === $rule['freq'] ) {
					$days = array( self::weekday( self::div( $at, 86400 ) ) );
				} elseif ( 'MONTHLY' === $rule['freq'] || ( 'YEARLY' === $rule['freq'] && $rule['bymonth'] ) ) {
					$rule['bymonthday'] = array( $first[2] );
				} elseif ( 'YEARLY' === $rule['freq'] ) {
					$rule['bymonthday'] = array( $first[2] );
					$rule['bymonth']    = array( $first[1] );
				}
			}

			$parts = array();

			if ( $days ) {

				$names = $weekdays && $rule['bysetpos'] ? array( _x( 'weekday', 'Monday to Friday', 'xt-framework' ) ) : array_map( array( __CLASS__, 'day_name' ), $days );

				if ( $ordinals ) {
					$names = array();
					foreach ( $rule['byday'] as $pair ) {
						$names[] = $pair[0]
							/* translators: 1: "first", "last", …; 2: weekday. */
							? sprintf( _x( '%1$s %2$s', 'the first Monday', 'xt-framework' ), self::ordinal( $pair[0] ), self::day_name( $pair[1] ) )
							: self::day_name( $pair[1] );
					}
					/* translators: %s: list such as "first Monday and last Friday". */
					$parts[] = sprintf( __( 'on the %s', 'xt-framework' ), self::join( $names ) );
				} elseif ( $rule['bysetpos'] ) {
					$parts[] = sprintf(
						/* translators: 1: "first", "last", …; 2: weekdays, such as "Monday or Tuesday" or "weekday". */
						__( 'on the %1$s %2$s', 'xt-framework' ),
						self::join( array_map( array( __CLASS__, 'ordinal' ), $rule['bysetpos'] ) ),
						self::join( $names, true )
					);
				} else {
					/* translators: %s: list of weekdays. */
					$parts[] = sprintf( __( 'on %s', 'xt-framework' ), self::join( $names ) );
				}
			}

			if ( $rule['bymonthday'] ) {

				$names = array();

				foreach ( $rule['bymonthday'] as $mday ) {
					if ( $mday > 0 ) {
						/* translators: %d: day of the month. */
						$names[] = sprintf( _x( 'day %d', 'day of the month', 'xt-framework' ), $mday );
					} elseif ( -1 === $mday ) {
						$names[] = __( 'the last day', 'xt-framework' );
					} else {
						/* translators: %d: how many days before the last day of the month. */
						$names[] = sprintf( _n( '%d day before the last day', '%d days before the last day', -$mday - 1, 'xt-framework' ), -$mday - 1 );
					}
				}

				/* translators: %s: list such as "day 1 and day 15" or "the last day". */
				$parts[] = sprintf( __( 'on %s', 'xt-framework' ), self::join( $names, (bool) $rule['byday'] ) );
			}

			if ( $rule['bymonth'] ) {
				/* translators: %s: list of months. */
				$parts[] = sprintf( __( 'in %s', 'xt-framework' ), self::join( array_map( array( __CLASS__, 'month_name' ), $rule['bymonth'] ) ) );
			}

			$on = $parts ? ' ' . implode( ' ', $parts ) : '';
		}

		$text .= $on;

		if ( $rule['count'] ) {
			/* translators: 1: the repeat, such as "Every week on Monday"; 2: number of dates. */
			return sprintf( _n( '%1$s, %2$d time', '%1$s, %2$d times', $rule['count'], 'xt-framework' ), $text, $rule['count'] );
		}

		if ( null !== $rule['until'] ) {
			$date = wp_date( get_option( 'date_format', 'j F Y' ), $rule['until'], new \DateTimeZone( 'UTC' ) );
			/* translators: 1: the repeat, such as "Every week on Monday"; 2: date. */
			return sprintf( __( '%1$s, until %2$s', 'xt-framework' ), $text, $date );
		}

		return $text;
	}

	/**
	 * Weekday name.
	 *
	 * @param int $day 0 = Monday.
	 * @return string
	 */
	protected static function day_name( $day ) {
		// 1970-01-05 was a Monday.
		return (string) wp_date( 'l', ( 4 + (int) $day ) * 86400, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Month name.
	 *
	 * @param int $month 1 to 12.
	 * @return string
	 */
	protected static function month_name( $month ) {
		return (string) wp_date( 'F', self::to_day( 2001, $month, 1 ) * 86400, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * "first", "last", …
	 *
	 * @param int $n Position (negative from the end).
	 * @return string
	 */
	protected static function ordinal( $n ) {

		$words = array(
			1  => _x( 'first', 'position in a month', 'xt-framework' ),
			2  => _x( 'second', 'position in a month', 'xt-framework' ),
			3  => _x( 'third', 'position in a month', 'xt-framework' ),
			4  => _x( 'fourth', 'position in a month', 'xt-framework' ),
			5  => _x( 'fifth', 'position in a month', 'xt-framework' ),
			-1 => _x( 'last', 'position in a month', 'xt-framework' ),
			-2 => _x( 'second to last', 'position in a month', 'xt-framework' ),
			-3 => _x( 'third to last', 'position in a month', 'xt-framework' ),
		);

		if ( isset( $words[ $n ] ) ) {
			return $words[ $n ];
		}

		return $n > 0
			/* translators: %d: position, such as 20 in "number 20 Monday". */
			? sprintf( _x( 'number %d', 'position in a year', 'xt-framework' ), $n )
			/* translators: %d: position counted from the end. */
			: sprintf( _x( 'number %d from the end', 'position in a year', 'xt-framework' ), -$n );
	}

	/**
	 * Join names: "a, b and c".
	 *
	 * @param string[] $names Names.
	 * @param bool     $any   "or" instead of "and".
	 * @return string
	 */
	protected static function join( array $names, $any = false ) {

		$names = array_values( $names );
		$last  = array_pop( $names );

		if ( ! $names ) {
			return (string) $last;
		}

		$list = implode( _x( ', ', 'between the items of a list', 'xt-framework' ), $names );

		return $any
			/* translators: 1: one or more items; 2: the last item. */
			? sprintf( _x( '%1$s or %2$s', 'end of a list', 'xt-framework' ), $list, $last )
			/* translators: 1: one or more items; 2: the last item. */
			: sprintf( _x( '%1$s and %2$s', 'end of a list', 'xt-framework' ), $list, $last );
	}

	/* ---------------------------------------------------------------- time zones */

	/**
	 * A local wall time in UTC (`Y-m-d H:i:s` both). A time that does not exist moves forward by the
	 * gap; one that happens twice is the first.
	 *
	 * @param string $local Local time.
	 * @param string $tz    Time zone name or offset ('' = the site's).
	 * @return string '' when the time or the zone is not valid.
	 */
	public static function to_utc( $local, $tz = '' ) {

		$at   = self::parse_local( $local );
		$zone = self::zone( $tz );

		return null === $at || ! $zone ? '' : self::format( self::local_seconds_to_utc( $at, $zone ) );
	}

	/**
	 * A UTC time as local wall time (`Y-m-d H:i:s` both).
	 *
	 * @param string $utc UTC time.
	 * @param string $tz  Time zone name or offset ('' = the site's).
	 * @return string '' when the time or the zone is not valid.
	 */
	public static function to_local( $utc, $tz = '' ) {

		$at   = self::parse_local( $utc );
		$zone = self::zone( $tz );

		return null === $at || ! $zone ? '' : self::format( $at + self::offset( $zone, $at ) );
	}

	/**
	 * Time zone from a name.
	 *
	 * @param string|\DateTimeZone $tz Name, offset, or '' for the site's.
	 * @return \DateTimeZone|null
	 */
	public static function zone( $tz ) {

		if ( $tz instanceof \DateTimeZone ) {
			return $tz;
		}

		if ( '' === (string) $tz ) {
			return function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		}

		try {
			return new \DateTimeZone( (string) $tz );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Offset of a zone at a moment, in seconds.
	 *
	 * @param \DateTimeZone $tz Zone.
	 * @param int           $ts UTC seconds.
	 * @return int
	 */
	protected static function offset( \DateTimeZone $tz, $ts ) {
		return $tz->getOffset( new \DateTimeImmutable( '@' . $ts ) );
	}

	/**
	 * Naive local seconds to UTC seconds. Worked out here, not by DateTime, whose answer for the
	 * doubled hour depends on the PHP version.
	 *
	 * @param int           $at Naive local seconds.
	 * @param \DateTimeZone $tz Zone.
	 * @return int
	 */
	protected static function local_seconds_to_utc( $at, \DateTimeZone $tz ) {

		$before = self::offset( $tz, $at - 86400 );
		$after  = self::offset( $tz, $at + 86400 );

		if ( $before === $after ) {
			return $at - $before;
		}

		// The larger offset is the earlier moment.
		foreach ( array( max( $before, $after ), min( $before, $after ) ) as $offset ) {
			if ( self::offset( $tz, $at - $offset ) === $offset ) {
				return $at - $offset;
			}
		}

		// In the gap: the clock before the change, which reads as the time moved forward by the gap.
		return $at - $before;
	}

	/* ---------------------------------------------------------------- numbers */

	/**
	 * A wall time as seconds, no zone applied.
	 *
	 * @param mixed $value `Y-m-d`, `Y-m-d H:i`, `Y-m-d H:i:s`, `YmdTHis`, `Ymd`, with or without `Z`.
	 * @return int|null
	 */
	protected static function parse_local( $value ) {

		if ( ! preg_match( '/^\s*(\d{4})-?(\d\d)-?(\d\d)(?:[T ](\d\d):?(\d\d)(?::?(\d\d))?Z?)?\s*$/i', (string) $value, $m ) ) {
			return null;
		}

		$hour   = isset( $m[4] ) ? (int) $m[4] : 0;
		$minute = isset( $m[5] ) ? (int) $m[5] : 0;
		$second = isset( $m[6] ) ? (int) $m[6] : 0;

		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || $hour > 23 || $minute > 59 || $second > 59 ) {
			return null;
		}

		return self::to_day( (int) $m[1], (int) $m[2], (int) $m[3] ) * 86400 + $hour * 3600 + $minute * 60 + $second;
	}

	/**
	 * Seconds as `Y-m-d H:i:s`.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	protected static function format( $seconds ) {
		return gmdate( 'Y-m-d H:i:s', $seconds );
	}

	/**
	 * Whole division, rounded down.
	 *
	 * @param int $a Number.
	 * @param int $b Divisor.
	 * @return int
	 */
	protected static function div( $a, $b ) {
		return (int) ( ( $a - self::mod( $a, $b ) ) / $b );
	}

	/**
	 * Remainder, never negative.
	 *
	 * @param int $a Number.
	 * @param int $b Divisor.
	 * @return int
	 */
	protected static function mod( $a, $b ) {
		return ( ( $a % $b ) + $b ) % $b;
	}

	/**
	 * Weekday of a day number, 0 = Monday (1970-01-01 was a Thursday).
	 *
	 * @param int $day Day number.
	 * @return int
	 */
	protected static function weekday( $day ) {
		return self::mod( $day + 3, 7 );
	}

	/**
	 * Days in a month.
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @return int
	 */
	protected static function month_length( $year, $month ) {

		if ( 2 === $month ) {
			return ( 0 === $year % 4 && 0 !== $year % 100 ) || 0 === $year % 400 ? 29 : 28;
		}

		return in_array( $month, array( 4, 6, 9, 11 ), true ) ? 30 : 31;
	}

	/**
	 * Day number of a date (days since 1970-01-01, proleptic Gregorian).
	 *
	 * @param int $year  Year.
	 * @param int $month Month.
	 * @param int $day   Day.
	 * @return int
	 */
	protected static function to_day( $year, $month, $day ) {

		// Years counted from March, so the leap day is the last day of the year.
		$y = $month <= 2 ? $year - 1 : $year;
		$m = ( $month + 9 ) % 12;

		return $y * 365 + self::div( $y, 4 ) - self::div( $y, 100 ) + self::div( $y, 400 ) + self::div( $m * 306 + 5, 10 ) + $day - 1 - 719468;
	}

	/**
	 * Date of a day number.
	 *
	 * @param int $day Day number.
	 * @return int[] year, month, day.
	 */
	protected static function from_day( $day ) {

		$z   = $day + 719468;
		$era = self::div( $z, 146097 );
		$doe = $z - $era * 146097;
		$yoe = self::div( $doe - self::div( $doe, 1460 ) + self::div( $doe, 36524 ) - self::div( $doe, 146096 ), 365 );
		$doy = $doe - ( 365 * $yoe + self::div( $yoe, 4 ) - self::div( $yoe, 100 ) );
		$mp  = self::div( 5 * $doy + 2, 153 );
		$m   = $mp < 10 ? $mp + 3 : $mp - 9;

		return array( $yoe + $era * 400 + ( $m <= 2 ? 1 : 0 ), $m, $doy - self::div( 153 * $mp + 2, 5 ) + 1 );
	}

	/**
	 * Error for a rule part.
	 *
	 * @param string $part Part.
	 * @return \WP_Error
	 */
	protected static function bad_rule( $part ) {
		/* translators: %s: the part of the repeat rule that is not understood. */
		return self::error( 'xtfw_repeat_rule', sprintf( __( 'This repeat rule cannot be used: %s', 'xt-framework' ), sanitize_text_field( $part ) ) );
	}

	/**
	 * Error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	protected static function error( $code, $message ) {
		return new \WP_Error( $code, $message, array( 'status' => 400 ) );
	}
}
