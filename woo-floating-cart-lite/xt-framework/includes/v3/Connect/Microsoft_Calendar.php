<?php
/**
 * Outlook and Microsoft 365 calendars.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Through Microsoft Graph. A Teams link comes with the entry where the account has it.
 *
 * @link https://learn.microsoft.com/en-us/graph/api/resources/event
 */
final class Microsoft_Calendar implements Calendar {

	const API = 'https://graph.microsoft.com/v1.0';

	const SCOPES = array( 'offline_access', 'https://graph.microsoft.com/Calendars.ReadWrite' );

	/**
	 * Property that carries our mark.
	 */
	const MARK = 'String {5b0e1c52-6f0f-4c39-9d3a-7a52c1d4b8e6} Name xtMark';

	/**
	 * Account.
	 *
	 * @var Account
	 */
	private $account;

	/**
	 * Zone of all-day entries.
	 *
	 * @var string
	 */
	private $tz;

	/**
	 * Constructor.
	 *
	 * @param Account $account Account.
	 * @param string  $tz      Zone.
	 */
	public function __construct( Account $account, $tz = 'UTC' ) {
		$this->account = $account;
		$this->tz      = $tz;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array[]|\WP_Error
	 */
	public function calendars() {
		$rows = $this->all( '/me/calendars?$top=100&$select=id,name,canEdit,isDefaultCalendar' );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$out = array();
		foreach ( $rows as $one ) {
			$out[] = array(
				'id'    => (string) $one['id'],
				'title' => isset( $one['name'] ) ? (string) $one['name'] : '',
				'write' => ! empty( $one['canEdit'] ),
				'main'  => ! empty( $one['isDefaultCalendar'] ),
			);
		}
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
		foreach ( array_unique( $ids ) as $id ) {
			$ask  = array(
				'startDateTime' => gmdate( 'Y-m-d\TH:i:s\Z', $from ),
				'endDateTime'   => gmdate( 'Y-m-d\TH:i:s\Z', $to ),
				'$top'          => 500,
				'$select'       => 'id,subject,start,end,isAllDay,showAs,isCancelled,responseStatus',
				'$expand'       => "singleValueExtendedProperties(\$filter=id eq '" . self::MARK . "')",
			);
			$rows = $this->all( '/me/calendars/' . rawurlencode( $id ) . '/calendarView?' . http_build_query( $ask, '', '&', PHP_QUERY_RFC3986 ) );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $one ) {
				if ( ! empty( $one['isCancelled'] ) || ! isset( $one['start']['dateTime'], $one['end']['dateTime'] ) ) {
					continue;
				}
				$day   = ! empty( $one['isAllDay'] );
				$first = substr( $one['start']['dateTime'], 0, 10 );
				$last  = substr( $one['end']['dateTime'], 0, 10 );
				// An all-day entry is a date, whatever zone we ask for.
				$start = $day ? Google_Calendar::midnight( $first, $this->tz ) : (int) strtotime( substr( $one['start']['dateTime'], 0, 19 ) . ' UTC' );
				$end   = $day ? Google_Calendar::midnight( $last, $this->tz ) : (int) strtotime( substr( $one['end']['dateTime'], 0, 19 ) . ' UTC' );
				$mark  = isset( $one['singleValueExtendedProperties'][0]['value'] ) ? (string) $one['singleValueExtendedProperties'][0]['value'] : '';
				if ( '' !== $mark ) {
					$out['ours'][] = array(
						'id'       => (string) $one['id'],
						'calendar' => $id,
						'mark'     => $mark,
						'start'    => $start,
						'end'      => $end,
						'etag'     => isset( $one['@odata.etag'] ) ? (string) $one['@odata.etag'] : '',
					);
				}
				$said = isset( $one['responseStatus']['response'] ) ? $one['responseStatus']['response'] : '';
				if ( 'declined' === $said || ( isset( $one['showAs'] ) && in_array( $one['showAs'], array( 'free', 'workingElsewhere' ), true ) ) ) {
					continue;
				}
				$out['busy'][] = array(
					'uid'     => (string) $one['id'],
					'start'   => $start,
					'end'     => $end,
					'title'   => isset( $one['subject'] ) ? (string) $one['subject'] : '',
					'all_day' => $day,
					'first'   => $day ? $first : '',
					'last'    => $day ? $last : '',
					'mark'    => $mark,
				);
			}
		}
		return $out;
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
			'subject'                       => (string) $event['title'],
			'start'                         => self::when( $event['start'] ),
			'end'                           => self::when( $event['end'] ),
			'location'                      => array( 'displayName' => isset( $event['place'] ) ? (string) $event['place'] : '' ),
			'showAs'                        => 'busy',
			'singleValueExtendedProperties' => array(
				array(
					'id'    => self::MARK,
					'value' => (string) $event['mark'],
				),
			),
		);
		$text = array(
			'body' => array(
				'contentType' => 'text',
				'content'     => isset( $event['text'] ) ? (string) $event['text'] : '',
			),
		);
		if ( empty( $known['id'] ) ) {
			$body += $text + array( 'transactionId' => hash( 'sha1', $event['mark'] . '|' . ( isset( $event['round'] ) ? (int) $event['round'] : 0 ) ) );
			if ( ! empty( $event['meet'] ) ) {
				// Without a provider the account's own default is used: Teams for business, or what the account has.
				$body['isOnlineMeeting'] = true;
			}
			$answer = $this->api( 'POST', '/me/calendars/' . rawurlencode( $calendar ) . '/events', $body );
			return is_wp_error( $answer ) ? $answer : self::entry( $answer['body'] );
		}
		$path = '/me/events/' . rawurlencode( $known['id'] );
		$now  = $this->api( 'GET', $path . '?$select=id,isOnlineMeeting,onlineMeeting,webLink' );
		if ( is_wp_error( $now ) ) {
			return $now;
		}
		$has = self::entry( $now['body'] );
		if ( empty( $known['force'] ) && ! empty( $known['etag'] ) && $known['etag'] !== $has['etag'] ) {
			return new \WP_Error( 'changed', __( 'Somebody changed this entry in Outlook.', 'xt-framework' ), array( 'status' => 409 ) );
		}
		if ( '' === $has['join'] ) {
			// The text of an entry with a call holds the call itself: changing it would take the call away.
			$body += $text;
			if ( ! empty( $event['meet'] ) ) {
				$body['isOnlineMeeting'] = true;
			}
		}
		$answer = $this->api( 'PATCH', $path, $body );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$new = self::entry( $answer['body'] );
		return array( 'join' => '' !== $new['join'] ? $new['join'] : $has['join'] ) + $new;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $calendar Calendar.
	 * @param string $id       Entry.
	 * @return true|\WP_Error
	 */
	public function drop( $calendar, $id ) {
		$answer = $this->api( 'DELETE', '/me/events/' . rawurlencode( $id ) );
		return is_wp_error( $answer ) && 'gone' !== $answer->get_error_code() ? $answer : true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $title Title.
	 * @param string $tz    Zone.
	 * @return string|\WP_Error
	 */
	public function make( $title, $tz ) {
		$answer = $this->api( 'POST', '/me/calendars', array( 'name' => $title ) ); // The zone is the account's.
		return is_wp_error( $answer ) ? $answer : (string) $answer['body']['id'];
	}

	/**
	 * What we keep of an entry.
	 *
	 * @param array $one Entry.
	 * @return array
	 */
	private static function entry( array $one ) {
		return array(
			'id'      => isset( $one['id'] ) ? (string) $one['id'] : '',
			'etag'    => isset( $one['@odata.etag'] ) ? (string) $one['@odata.etag'] : '',
			'url'     => isset( $one['webLink'] ) ? (string) $one['webLink'] : '',
			'join'    => isset( $one['onlineMeeting']['joinUrl'] ) ? (string) $one['onlineMeeting']['joinUrl'] : '',
			'pending' => false,
			'failed'  => false,
		);
	}

	/**
	 * Every page of a list.
	 *
	 * @param string $path Path.
	 * @return array[]|\WP_Error
	 */
	private function all( $path ) {
		$out  = array();
		$next = self::API . $path;
		for ( $page = 0; $page < 40; $page++ ) {
			$answer = $this->api( 'GET', $next );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			$out  = array_merge( $out, isset( $answer['body']['value'] ) ? (array) $answer['body']['value'] : array() );
			$next = isset( $answer['body']['@odata.nextLink'] ) ? (string) $answer['body']['@odata.nextLink'] : '';
			if ( '' === $next ) {
				return $out;
			}
			if ( 0 !== strpos( $next, 'https://graph.microsoft.com/' ) ) {
				break;
			}
		}
		return new \WP_Error( 'refused', __( 'This calendar has too many entries.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * Call.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path or address.
	 * @param array|null $body   Body.
	 * @return array|\WP_Error
	 */
	private function api( $method, $path, $body = null ) {
		$url = 0 === strpos( $path, 'https://' ) ? $path : self::API . $path;
		foreach ( array( false, true ) as $again ) {
			$key = $this->account->key( $again );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$answer = Http::call(
				'microsoft',
				$method,
				$url,
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $key,
						'Prefer'        => 'outlook.timezone="UTC"',
					),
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
		return Http::judge( $answer, 'Microsoft' );
	}

	/**
	 * A moment as Graph wants it.
	 *
	 * @param int $time Unix time.
	 * @return array
	 */
	private static function when( $time ) {
		return array(
			'dateTime' => gmdate( 'Y-m-d\TH:i:s', (int) $time ),
			'timeZone' => 'UTC',
		);
	}
}
