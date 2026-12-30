<?php
/**
 * Apple and other CalDAV calendars.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

use XTFW\Ics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * For iCloud (caldav.icloud.com with an app password), Nextcloud, Fastmail, Synology and any server that follows RFC 4791.
 * Nobody has to approve an app. The address is typed by people, so every call goes through Safe_Fetch.
 *
 * @link https://www.rfc-editor.org/rfc/rfc4791
 */
final class Caldav_Calendar implements Calendar {

	const DAV = 'DAV:';
	const CAL = 'urn:ietf:params:xml:ns:caldav';

	/**
	 * Address the person gave.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Authorization header.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Zone of times without one.
	 *
	 * @var string
	 */
	private $tz;

	/**
	 * Constructor.
	 *
	 * @param string $url      Address: of the server, the account or a calendar.
	 * @param string $user     Name.
	 * @param string $password App password.
	 * @param string $tz       Zone.
	 */
	public function __construct( $url, $user, $password, $tz = 'UTC' ) {
		$this->url = Safe_Fetch::tidy( $url );
		$this->key = 'Basic ' . base64_encode( $user . ':' . $password ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How HTTP sends a name and a key.
		$this->tz  = $tz;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array[]|\WP_Error
	 */
	public function calendars() {
		$ask   = '<d:propfind xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><d:resourcetype/><d:displayname/><d:current-user-principal/><c:calendar-home-set/><c:supported-calendar-component-set/><d:current-user-privilege-set/></d:prop></d:propfind>';
		$tries = array( $this->url );
		if ( in_array( (string) wp_parse_url( $this->url, PHP_URL_PATH ), array( '', '/' ), true ) ) {
			$tries[] = Safe_Fetch::absolute( '/.well-known/caldav', $this->url );
		}
		$last = null;
		foreach ( $tries as $url ) {
			$home = '';
			// Address, then the person, then where their calendars are.
			for ( $step = 0; $step < 3 && '' === $home; $step++ ) {
				$last = $this->ask( 'PROPFIND', $url, $ask, 0 );
				if ( is_wp_error( $last ) ) {
					break;
				}
				$one = reset( $last['rows'] );
				if ( ! $one ) {
					break;
				}
				if ( $one['calendar'] ) {
					return array( $this->row( $one ) );
				}
				$home = $one['home'];
				if ( '' === $home && ( '' === $one['principal'] || $one['principal'] === $url ) ) {
					break;
				}
				$url = '' === $home ? $one['principal'] : $url;
			}
			if ( '' !== $home ) {
				$last = $this->ask( 'PROPFIND', $home, $ask, 1 );
				if ( is_wp_error( $last ) ) {
					return $last;
				}
				$out = array();
				foreach ( $last['rows'] as $one ) {
					if ( $one['calendar'] && $one['events'] ) {
						$out[] = $this->row( $one );
					}
				}
				return $out;
			}
			if ( is_wp_error( $last ) && 'gone' !== $last->get_error_code() ) {
				return $last;
			}
		}
		return new \WP_Error( 'refused', __( 'We found no calendars at this address. Check it, and use an app password if the service has them.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * A calendar for the list.
	 *
	 * @param array $one Answer.
	 * @return array
	 */
	private function row( array $one ) {
		return array(
			'id'    => $one['url'],
			'title' => '' !== $one['name'] ? $one['name'] : __( 'Calendar', 'xt-framework' ),
			'write' => $one['write'],
			'main'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $ids  Addresses of calendars.
	 * @param int      $from Unix time.
	 * @param int      $to   Unix time.
	 * @return array|\WP_Error
	 */
	public function read( array $ids, $from, $to ) {
		$out  = array(
			'busy' => array(),
			'ours' => array(),
		);
		$when = '<c:time-range start="' . gmdate( 'Ymd\THis\Z', $from ) . '" end="' . gmdate( 'Ymd\THis\Z', $to ) . '"/>';
		$ask  = '<c:calendar-query xmlns:d="DAV:" xmlns:c="urn:ietf:params:xml:ns:caldav"><d:prop><d:getetag/><c:calendar-data/></d:prop><c:filter><c:comp-filter name="VCALENDAR"><c:comp-filter name="VEVENT">' . $when . '</c:comp-filter></c:comp-filter></c:filter></c:calendar-query>';
		foreach ( array_unique( $ids ) as $id ) {
			$answer = $this->ask( 'REPORT', $id, $ask, 1 );
			if ( is_wp_error( $answer ) ) {
				return $answer;
			}
			foreach ( $answer['rows'] as $one ) {
				if ( '' === $one['data'] ) {
					continue;
				}
				$mark = preg_match( '/^X-XT-MARK:(.+)$/mi', str_replace( array( "\r\n ", "\n " ), '', $one['data'] ), $m ) ? trim( $m[1] ) : '';
				$read = Feed::busy( trim( $one['data'] ), $from, $to, $this->tz );
				if ( is_wp_error( $read ) ) {
					return $read;
				}
				foreach ( $read['busy'] as $time ) {
					$out['busy'][] = array( 'mark' => $mark ) + $time;
				}
				if ( '' !== $mark ) {
					$first         = $read['busy'] ? $read['busy'][0] : array(
						'start' => 0,
						'end'   => 0,
					);
					$out['ours'][] = array(
						'id'       => $one['url'],
						'calendar' => $id,
						'mark'     => $mark,
						'start'    => $first['start'],
						'end'      => $first['end'],
						'etag'     => $one['etag'],
					);
				}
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
		$uid  = hash( 'sha1', $event['mark'] . '|' . ( isset( $event['round'] ) ? (int) $event['round'] : 0 ) );
		$url  = ! empty( $known['id'] ) ? (string) $known['id'] : trailingslashit( $calendar ) . 'xt-' . $uid . '.ics';
		$zone = \XTFW\Repeats::zone( $event['tz'] );
		$tz   = $zone && preg_match( '#^[A-Za-z_]+/#', $zone->getName() ) ? $zone->getName() : 'UTC';
		$text = Ics::write(
			array(
				array(
					'uid'         => 'xt-' . $uid,
					'start'       => \XTFW\Repeats::to_local( gmdate( 'Y-m-d H:i:s', $event['start'] ), $tz ),
					'end'         => \XTFW\Repeats::to_local( gmdate( 'Y-m-d H:i:s', $event['end'] ), $tz ),
					'tz'          => $tz,
					'summary'     => (string) $event['title'],
					'description' => isset( $event['text'] ) ? (string) $event['text'] : '',
					'location'    => isset( $event['place'] ) ? (string) $event['place'] : '',
					'status'      => 'CONFIRMED',
					'sequence'    => isset( $event['sequence'] ) ? (int) $event['sequence'] : 0,
				),
			)
		);
		$text = preg_replace( '/^BEGIN:VEVENT\r\n/m', "BEGIN:VEVENT\r\nX-XT-MARK:" . preg_replace( '/[^A-Za-z0-9._:-]/', '', $event['mark'] ) . "\r\n", $text );
		$head = array( 'Content-Type' => 'text/calendar; charset=utf-8' );
		if ( empty( $known['id'] ) ) {
			$head['If-None-Match'] = '*';
		} elseif ( empty( $known['force'] ) && ! empty( $known['etag'] ) ) {
			$head['If-Match'] = $known['etag'];
		}
		$answer = $this->call( 'PUT', $url, $text, $head );
		if ( ! is_wp_error( $answer ) && 412 === $answer['code'] && empty( $known['id'] ) ) {
			// It is there from a time whose answer got lost.
			unset( $head['If-None-Match'] );
			$answer = $this->call( 'PUT', $url, $text, $head );
		}
		$answer = $this->judge( $answer );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$etag = isset( $answer['head']['etag'] ) ? $answer['head']['etag'] : '';
		if ( '' === $etag ) {
			// A server that changes what it stores gives no tag (RFC 4791 5.3.4): ask.
			$now  = $this->ask( 'PROPFIND', $url, '<d:propfind xmlns:d="DAV:"><d:prop><d:getetag/></d:prop></d:propfind>', 0 );
			$one  = is_wp_error( $now ) ? null : reset( $now['rows'] );
			$etag = $one ? $one['etag'] : '';
		}
		return array(
			'id'      => $url,
			'etag'    => $etag,
			'url'     => '',
			'join'    => '',
			'pending' => false,
			'failed'  => false,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $calendar Calendar.
	 * @param string $id       Entry.
	 * @return true|\WP_Error
	 */
	public function drop( $calendar, $id ) {
		$answer = $this->judge( $this->call( 'DELETE', $id, '', array() ) );
		return is_wp_error( $answer ) && 'gone' !== $answer->get_error_code() ? $answer : true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $title Title.
	 * @param string $tz    Zone.
	 * @return \WP_Error The person picks one of their calendars.
	 */
	public function make( $title, $tz ) {
		return new \WP_Error( 'refused', __( 'Make a calendar in your calendar app first, then choose it here.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * Ask in XML.
	 *
	 * @param string $method PROPFIND or REPORT.
	 * @param string $url    Address.
	 * @param string $xml    Question.
	 * @param int    $depth  0 or 1.
	 * @return array|\WP_Error `rows`: each `url`, `etag`, `data`, `name`, `calendar`, `events`, `write`, `principal`, `home`.
	 */
	private function ask( $method, $url, $xml, $depth ) {
		$answer = $this->judge(
			$this->call(
				$method,
				$url,
				'<?xml version="1.0" encoding="utf-8"?>' . $xml,
				array(
					'Content-Type' => 'application/xml; charset=utf-8',
					'Depth'        => (string) $depth,
				)
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$rows = self::rows( $answer['text'], $answer['url'] );
		return null === $rows ? new \WP_Error( 'refused', __( 'This is not a calendar server.', 'xt-framework' ), array( 'status' => 400 ) ) : array( 'rows' => $rows );
	}

	/**
	 * Read a multistatus answer.
	 *
	 * @param string $text Text.
	 * @param string $base Address it came from.
	 * @return array[]|null Null when it is no such answer.
	 */
	public static function rows( $text, $base ) {
		// No document types: nothing outside the text may be read, and none belongs here.
		if ( false !== stripos( $text, '<!DOCTYPE' ) || ! class_exists( '\DOMDocument' ) ) {
			return null;
		}
		$old  = libxml_use_internal_errors( true );
		$dom  = new \DOMDocument();
		$fine = $dom->loadXML( $text, LIBXML_NONET | LIBXML_NOBLANKS );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		if ( ! $fine || ! $dom->documentElement || 'multistatus' !== $dom->documentElement->localName ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Names of the DOM.
			return null;
		}
		$path = new \DOMXPath( $dom );
		$path->registerNamespace( 'd', self::DAV );
		$path->registerNamespace( 'c', self::CAL );
		$out = array();
		foreach ( $path->query( '/d:multistatus/d:response' ) as $one ) {
			$say   = static function ( $what ) use ( $path, $one ) {
				return trim( (string) $path->evaluate( 'string(' . $what . ')', $one ) );
			};
			$prop  = "d:propstat[contains(d:status,' 200')]/d:prop/";
			$href  = $say( 'd:href' );
			$named = $path->query( $prop . 'c:supported-calendar-component-set/c:comp', $one );
			$kinds = array();
			foreach ( $named as $comp ) {
				$kinds[] = strtoupper( $comp->getAttribute( 'name' ) );
			}
			$rights = $path->query( $prop . 'd:current-user-privilege-set', $one )->length;
			$home   = $say( $prop . 'c:calendar-home-set/d:href' );
			$who    = $say( $prop . 'd:current-user-principal/d:href' );
			$out[]  = array(
				'url'       => Safe_Fetch::absolute( $href, $base ),
				'etag'      => $say( $prop . 'd:getetag' ),
				'data'      => $say( $prop . 'c:calendar-data' ),
				'name'      => $say( $prop . 'd:displayname' ),
				'calendar'  => $path->query( $prop . 'd:resourcetype/c:calendar', $one )->length > 0,
				'events'    => ! $kinds || in_array( 'VEVENT', $kinds, true ),
				'write'     => ! $rights || $path->query( $prop . 'd:current-user-privilege-set/d:privilege/*[self::d:all or self::d:write or self::d:write-content or self::d:bind]', $one )->length > 0,
				'principal' => '' === $who ? '' : Safe_Fetch::absolute( $who, $base ),
				'home'      => '' === $home ? '' : Safe_Fetch::absolute( $home, $base ),
			);
		}
		return $out;
	}

	/**
	 * Call.
	 *
	 * @param string   $method Method.
	 * @param string   $url    Address.
	 * @param string   $body   Body.
	 * @param string[] $head   Headers.
	 * @return array|\WP_Error
	 */
	private function call( $method, $url, $body, array $head ) {
		// The name and password only go to the server they are for (iCloud spreads people over many of its own).
		$home = self::site( (string) wp_parse_url( $this->url, PHP_URL_HOST ) );
		$goes = self::site( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( $home !== $goes ) {
			return new \WP_Error( 'refused', __( 'This calendar is on another server than the account.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return Safe_Fetch::call(
			$method,
			$url,
			array(
				'headers' => array( 'Authorization' => $this->key ) + $head,
				'body'    => '' === $body ? null : $body,
				'https'   => true,
				'max'     => 10 * 1024 * 1024,
				'keep'    => static function ( $from, $to ) {
					return self::site( $from ) === self::site( $to );
				},
			)
		);
	}

	/**
	 * Hosts that belong together: only iCloud's.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private static function site( $host ) {
		$host = strtolower( $host );
		return preg_match( '/(^|\.)icloud\.com$/', $host ) ? 'icloud.com' : $host;
	}

	/**
	 * An answer of 400 and more as an error.
	 *
	 * @param array|\WP_Error $answer Answer.
	 * @return array|\WP_Error
	 */
	private function judge( $answer ) {
		if ( is_wp_error( $answer ) || $answer['code'] < 400 ) {
			return $answer;
		}
		if ( in_array( $answer['code'], array( 401, 403 ), true ) ) {
			return new \WP_Error( 401 === $answer['code'] ? 'connect_again' : 'refused', 401 === $answer['code'] ? __( 'The calendar server does not accept this name and password. Apple and some others want an app password.', 'xt-framework' ) : __( 'The calendar server does not allow this.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return Http::judge( $answer + array( 'body' => array() ), __( 'The calendar server', 'xt-framework' ) );
	}
}
