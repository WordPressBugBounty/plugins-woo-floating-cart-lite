<?php
/**
 * Google Calendar.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Two ways, by what the person allowed:
 *
 * - SMALL: sees only when somebody is busy, and writes to a calendar of its own. The least we can ask.
 * - WIDE: sees the list of calendars and the entries, and writes to a calendar of choice.
 *
 * @link https://developers.google.com/workspace/calendar/api/v3/reference
 */
final class Google_Calendar implements Calendar {

	const API = 'https://www.googleapis.com/calendar/v3';

	const SMALL = array( 'https://www.googleapis.com/auth/calendar.freebusy', 'https://www.googleapis.com/auth/calendar.app.created' );
	const WIDE  = array( 'https://www.googleapis.com/auth/calendar.events', 'https://www.googleapis.com/auth/calendar.calendarlist.readonly' );

	/**
	 * Account.
	 *
	 * @var Account
	 */
	private $account;

	/**
	 * Zone of all-day entries when the service names none.
	 *
	 * @var string
	 */
	private $tz;

	/**
	 * Calendar we made (SMALL).
	 *
	 * @var string
	 */
	private $own;

	/**
	 * Constructor.
	 *
	 * @param Account $account Account.
	 * @param string  $tz      Zone.
	 * @param string  $own     Id of the calendar that make() gave.
	 */
	public function __construct( Account $account, $tz = 'UTC', $own = '' ) {
		$this->account = $account;
		$this->tz      = $tz;
		$this->own     = (string) $own;
	}

	/**
	 * Did the person allow entries to be read?
	 *
	 * @return bool
	 */
	public function wide() {
		$scope = ' ' . $this->account->get( 'scope' ) . ' ';
		return false !== strpos( $scope, '/auth/calendar.events ' ) || false !== strpos( $scope, '/auth/calendar ' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array[]|\WP_Error
	 */
	public function calendars() {
		if ( ! $this->wide() ) {
			return array(
				array(
					'id'    => 'primary',
					'title' => __( 'Main calendar', 'xt-framework' ),
					'write' => false,
					'main'  => true,
				),
			);
		}
		$out   = array();
		$page  = '';
		$pages = 0;
		do {
			$answer = $this->api( 'GET', '/users/me/calendarList?' . $this->query( array( 'maxResults' => 250 ) + ( '' === $page ? array() : array( 'pageToken' => $page ) ) ) );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			foreach ( $this->rows( $answer, 'items' ) as $one ) {
				$out[] = array(
					'id'    => (string) $one['id'],
					'title' => (string) ( ! empty( $one['summaryOverride'] ) ? $one['summaryOverride'] : ( isset( $one['summary'] ) ? $one['summary'] : $one['id'] ) ),
					'write' => isset( $one['accessRole'] ) && in_array( $one['accessRole'], array( 'owner', 'writer' ), true ),
					'main'  => ! empty( $one['primary'] ),
				);
			}
			$page = isset( $answer['body']['nextPageToken'] ) ? (string) $answer['body']['nextPageToken'] : '';
		} while ( '' !== $page && ++$pages < 20 );
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $ids  Calendars.
	 * @param int      $from Unix time.
	 * @param int      $to   Unix time.
	 * @return array|\WP_Error
	 */
	public function read( array $ids, $from, $to ) {
		$out = array(
			'busy' => array(),
			'ours' => array(),
		);
		if ( $this->wide() ) {
			foreach ( array_unique( $ids ) as $id ) {
				$done = $this->entries( $id, $from, $to, $out );
				if ( is_wp_error( $done ) ) {
					return $done;
				}
			}
			return $out;
		}
		$ids = array_values( array_diff( array_unique( $ids ), array( $this->own ) ) );
		foreach ( array_chunk( $ids, 50 ) as $some ) {
			// Google looks at a few months at a time.
			for ( $at = $from; $at < $to; $at += 60 * DAY_IN_SECONDS ) {
				$answer = $this->api(
					'POST',
					'/freeBusy',
					array(
						'timeMin' => gmdate( 'Y-m-d\TH:i:s\Z', $at ),
						'timeMax' => gmdate( 'Y-m-d\TH:i:s\Z', min( $to, $at + 60 * DAY_IN_SECONDS ) ),
						'items'   => array_map(
							static function ( $id ) {
								return array( 'id' => $id );
							},
							$some
						),
					)
				);
				if ( is_wp_error( $answer ) ) {
					return $answer;
				}
				foreach ( $some as $id ) {
					$one = isset( $answer['body']['calendars'][ $id ] ) ? $answer['body']['calendars'][ $id ] : ( 1 === count( $some ) ? reset( $answer['body']['calendars'] ) : null );
					if ( ! is_array( $one ) || ! empty( $one['errors'] ) || ! isset( $one['busy'] ) ) {
						$why = isset( $one['errors'][0]['reason'] ) ? (string) $one['errors'][0]['reason'] : '';
						return 'notFound' === $why ? new \WP_Error( 'gone', __( 'A calendar no longer exists, or is no longer shared with this account.', 'xt-framework' ), array( 'status' => 400 ) ) : Http::later( __( 'Google could not read a calendar.', 'xt-framework' ) );
					}
					foreach ( $one['busy'] as $time ) {
						$start         = (int) strtotime( $time['start'] );
						$end           = (int) strtotime( $time['end'] );
						$out['busy'][] = array(
							'uid'     => md5( $id . $start . '-' . $end ),
							'start'   => $start,
							'end'     => $end,
							'title'   => '',
							'all_day' => false,
						);
					}
				}
			}
		}
		if ( '' !== $this->own ) {
			$done = $this->entries( $this->own, $from, $to, $out );
			if ( is_wp_error( $done ) ) {
				return $done;
			}
		}
		return $out;
	}

	/**
	 * Entries of a calendar.
	 *
	 * @param string $id   Calendar.
	 * @param int    $from Unix time.
	 * @param int    $to   Unix time.
	 * @param array  $out  Answer of read(), added to.
	 * @return true|\WP_Error
	 */
	private function entries( $id, $from, $to, array &$out ) {
		$page  = '';
		$pages = 0;
		do {
			$answer = $this->api(
				'GET',
				'/calendars/' . rawurlencode( $id ) . '/events?' . $this->query(
					array(
						'timeMin'      => gmdate( 'Y-m-d\TH:i:s\Z', $from ),
						'timeMax'      => gmdate( 'Y-m-d\TH:i:s\Z', $to ),
						'singleEvents' => 'true',
						'maxResults'   => 2500,
						'fields'       => 'timeZone,nextPageToken,items(id,etag,status,summary,transparency,eventType,start,end,extendedProperties,attendees(self,responseStatus))',
					) + ( '' === $page ? array() : array( 'pageToken' => $page ) )
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$tz = ! empty( $answer['body']['timeZone'] ) ? (string) $answer['body']['timeZone'] : $this->tz;
			foreach ( $this->rows( $answer, 'items' ) as $one ) {
				if ( ( isset( $one['status'] ) && 'cancelled' === $one['status'] ) || ! isset( $one['start'], $one['end'] ) ) {
					continue;
				}
				$day   = isset( $one['start']['date'] );
				$start = $day ? self::midnight( $one['start']['date'], $tz ) : (int) strtotime( $one['start']['dateTime'] );
				$end   = $day ? self::midnight( $one['end']['date'], $tz ) : (int) strtotime( $one['end']['dateTime'] );
				$mark  = isset( $one['extendedProperties']['private']['xtMark'] ) ? (string) $one['extendedProperties']['private']['xtMark'] : '';
				if ( '' !== $mark ) {
					$out['ours'][] = array(
						'id'       => (string) $one['id'],
						'calendar' => $id,
						'mark'     => $mark,
						'start'    => $start,
						'end'      => $end,
						'etag'     => isset( $one['etag'] ) ? (string) $one['etag'] : '',
					);
				}
				if ( ( isset( $one['transparency'] ) && 'transparent' === $one['transparency'] ) || ( isset( $one['eventType'] ) && 'workingLocation' === $one['eventType'] ) || self::declined( $one ) ) {
					continue;
				}
				$out['busy'][] = array(
					'uid'     => (string) $one['id'],
					'start'   => $start,
					'end'     => $end,
					'title'   => isset( $one['summary'] ) ? (string) $one['summary'] : '',
					'all_day' => $day,
					'first'   => $day ? $one['start']['date'] : '',
					'last'    => $day ? $one['end']['date'] : '',
					'mark'    => $mark,
				);
			}
			$page = isset( $answer['body']['nextPageToken'] ) ? (string) $answer['body']['nextPageToken'] : '';
		} while ( '' !== $page && ++$pages < 20 );
		return '' === $page ? true : new \WP_Error( 'refused', __( 'This calendar has too many entries.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $calendar Calendar.
	 * @param array  $event    Entry.
	 * @param array  $known    Known.
	 * @return array|\WP_Error
	 */
	public function put( $calendar, array $event, array $known = array() ) {
		$body = array(
			'summary'            => (string) $event['title'],
			'description'        => isset( $event['text'] ) ? (string) $event['text'] : '',
			'location'           => isset( $event['place'] ) ? (string) $event['place'] : '',
			'status'             => 'confirmed',
			'start'              => self::when( $event['start'], $event['tz'] ),
			'end'                => self::when( $event['end'], $event['tz'] ),
			'extendedProperties' => array( 'private' => array( 'xtMark' => (string) $event['mark'] ) ),
		);
		$path = '/calendars/' . rawurlencode( $calendar ) . '/events';
		// Letters a to v and digits only: the same entry always gets the same id, so a lost answer never makes a second one.
		$id = ! empty( $known['id'] ) ? (string) $known['id'] : 'ev' . hash( 'sha1', $event['mark'] . '|' . ( isset( $event['round'] ) ? (int) $event['round'] : 0 ) );
		if ( ! empty( $event['meet'] ) && empty( $known['id'] ) ) {
			$body['conferenceData'] = self::call_request( $event );
		}
		if ( empty( $known['id'] ) ) {
			$answer = $this->api( 'POST', $path . '?conferenceDataVersion=1&sendUpdates=none', array( 'id' => $id ) + $body );
			if ( ! is_wp_error( $answer ) ) {
				return $this->entry( $answer );
			}
			$data = (array) $answer->get_error_data();
			if ( ! isset( $data['code'] ) || 409 !== $data['code'] ) {
				return $answer;
			}
			// It was made the last time, only the answer got lost. Or somebody deleted it: then this brings it back.
			unset( $body['conferenceData'] );
			$known['force'] = true;
		}
		if ( ! empty( $event['meet'] ) ) {
			$now = $this->api( 'GET', $path . '/' . rawurlencode( $id ) );
			if ( is_wp_error( $now ) ) {
				return $now;
			}
			if ( empty( $now['body']['conferenceData'] ) ) {
				$body['conferenceData'] = self::call_request( $event );
			}
		}
		$answer = $this->api( 'PATCH', $path . '/' . rawurlencode( $id ) . '?conferenceDataVersion=1&sendUpdates=none', $body, empty( $known['force'] ) && ! empty( $known['etag'] ) ? array( 'If-Match' => $known['etag'] ) : array() );
		return is_wp_error( $answer ) ? $answer : $this->entry( $answer );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $calendar Calendar.
	 * @param string $id       Entry.
	 * @return true|\WP_Error
	 */
	public function drop( $calendar, $id ) {
		$answer = $this->api( 'DELETE', '/calendars/' . rawurlencode( $calendar ) . '/events/' . rawurlencode( $id ) . '?sendUpdates=none' );
		return is_wp_error( $answer ) && 'gone' !== $answer->get_error_code() ? $answer : true;
	}

	/**
	 * An entry of ours as it is now: its video link comes a moment later.
	 *
	 * @param string $calendar Calendar.
	 * @param string $id       Entry.
	 * @return array|\WP_Error As put().
	 */
	public function get( $calendar, $id ) {
		$answer = $this->api( 'GET', '/calendars/' . rawurlencode( $calendar ) . '/events/' . rawurlencode( $id ) );
		return is_wp_error( $answer ) ? $answer : $this->entry( $answer );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $title Title.
	 * @param string $tz    Zone.
	 * @return string|\WP_Error
	 */
	public function make( $title, $tz ) {
		$answer = $this->api(
			'POST',
			'/calendars',
			array(
				'summary'  => $title,
				'timeZone' => $tz,
			)
		);
		return is_wp_error( $answer ) ? $answer : (string) $answer['body']['id'];
	}

	/**
	 * What we keep of an entry.
	 *
	 * @param array $answer Answer.
	 * @return array
	 */
	private function entry( array $answer ) {
		$one  = $answer['body'];
		$join = isset( $one['hangoutLink'] ) ? (string) $one['hangoutLink'] : '';
		foreach ( isset( $one['conferenceData']['entryPoints'] ) ? (array) $one['conferenceData']['entryPoints'] : array() as $point ) {
			if ( '' === $join && isset( $point['entryPointType'], $point['uri'] ) && 'video' === $point['entryPointType'] ) {
				$join = (string) $point['uri'];
			}
		}
		$state = isset( $one['conferenceData']['createRequest']['status']['statusCode'] ) ? $one['conferenceData']['createRequest']['status']['statusCode'] : '';
		return array(
			'id'      => isset( $one['id'] ) ? (string) $one['id'] : '',
			'etag'    => isset( $one['etag'] ) ? (string) $one['etag'] : '',
			'url'     => isset( $one['htmlLink'] ) ? (string) $one['htmlLink'] : '',
			'join'    => $join,
			'pending' => '' === $join && 'pending' === $state,
			'failed'  => '' === $join && 'failure' === $state,
		);
	}

	/**
	 * Call.
	 *
	 * @param string     $method  Method.
	 * @param string     $path    Path.
	 * @param array|null $body    Body.
	 * @param array      $headers Headers.
	 * @return array|\WP_Error
	 */
	private function api( $method, $path, $body = null, array $headers = array() ) {
		foreach ( array( false, true ) as $again ) {
			$key = $this->account->key( $again );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$answer = Http::call(
				'google',
				$method,
				self::API . $path,
				array(
					'headers' => array( 'Authorization' => 'Bearer ' . $key ) + $headers,
					'body'    => $body,
				)
			);
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			if ( 401 !== $answer['code'] ) {
				break;
			}
		}
		if ( 403 === $answer['code'] ) {
			// Google says "too fast" with a 403 as well.
			$why = isset( $answer['body']['error']['errors'][0]['reason'] ) ? $answer['body']['error']['errors'][0]['reason'] : '';
			if ( in_array( $why, array( 'rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded', 'calendarUsageLimitsExceeded' ), true ) ) {
				return Http::later( __( 'Google asks us to wait.', 'xt-framework' ), 60 );
			}
			if ( in_array( $why, array( 'forbidden', 'requiredAccessLevel', 'forbiddenForNonOrganizer' ), true ) ) {
				return new \WP_Error( 'refused', __( 'Google does not let this account change this calendar.', 'xt-framework' ), array( 'status' => 400 ) );
			}
		}
		return Http::judge( $answer, 'Google' );
	}

	/**
	 * Rows of an answer.
	 *
	 * @param array  $answer Answer.
	 * @param string $key    Key.
	 * @return array[]
	 */
	private function rows( array $answer, $key ) {
		return isset( $answer['body'][ $key ] ) && is_array( $answer['body'][ $key ] ) ? $answer['body'][ $key ] : array();
	}

	/**
	 * Query.
	 *
	 * @param array $args Arguments.
	 * @return string
	 */
	private function query( array $args ) {
		return http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Ask for a Meet link.
	 *
	 * @param array $event Entry.
	 * @return array
	 */
	private static function call_request( array $event ) {
		return array(
			'createRequest' => array(
				'requestId'             => hash( 'sha1', 'meet|' . $event['mark'] . '|' . ( isset( $event['round'] ) ? (int) $event['round'] : 0 ) ),
				'conferenceSolutionKey' => array( 'type' => 'hangoutsMeet' ),
			),
		);
	}

	/**
	 * A moment as Google wants it.
	 *
	 * @param int    $time Unix time.
	 * @param string $tz   Zone.
	 * @return array
	 */
	private static function when( $time, $tz ) {
		$zone = \XTFW\Repeats::zone( $tz );
		$at   = ( new \DateTimeImmutable( '@' . (int) $time ) )->setTimezone( $zone ? $zone : new \DateTimeZone( 'UTC' ) );
		$out  = array( 'dateTime' => $at->format( 'Y-m-d\TH:i:sP' ) );
		// A site can have an offset for a zone; Google wants a name.
		return $zone && preg_match( '#^[A-Za-z_]+(/|$)#', $zone->getName() ) ? $out + array( 'timeZone' => $zone->getName() ) : $out;
	}

	/**
	 * Start of a day.
	 *
	 * @param string $date Date.
	 * @param string $tz   Zone.
	 * @return int
	 */
	public static function midnight( $date, $tz ) {
		return (int) strtotime( \XTFW\Repeats::to_utc( substr( $date, 0, 10 ) . ' 00:00:00', $tz ) . ' UTC' );
	}

	/**
	 * Did the owner of the calendar say no to it?
	 *
	 * @param array $one Entry.
	 * @return bool
	 */
	private static function declined( array $one ) {
		foreach ( isset( $one['attendees'] ) ? (array) $one['attendees'] : array() as $who ) {
			if ( ! empty( $who['self'] ) ) {
				return isset( $who['responseStatus'] ) && 'declined' === $who['responseStatus'];
			}
		}
		return false;
	}
}
