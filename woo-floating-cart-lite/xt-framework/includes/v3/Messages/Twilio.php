<?php
/**
 * Text messages and WhatsApp through somebody's own Twilio account.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Messages;

use XTFW\Connect\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The wire only: who may get a message, when, and whether it was sent before is the plugin's to know.
 *
 * Twilio has no key against sending twice: when send() answers `try_later` with `unknown`, ask sent_to() first.
 */
final class Twilio {

	const API = 'https://api.twilio.com/2010-04-01/Accounts/';

	/**
	 * Twilio's numbers for "this account or this sender cannot send": every message would fail.
	 */
	const ACCOUNT = array( 20003, 20005, 20008, 21212, 21603, 21606, 21608 );

	/**
	 * The person answered STOP to this sender.
	 */
	const STOPPED = 21610;

	/**
	 * Account.
	 *
	 * @var array
	 */
	private $account;

	/**
	 * Constructor.
	 *
	 * @param array $account `sid`, `token`, `sms` (number, messaging service `MG…` or a name), `whatsapp` (number), `country` (of numbers without a code).
	 */
	public function __construct( array $account ) {
		$this->account = array_map( 'trim', array_map( 'strval', $account ) ) + array(
			'sid'      => '',
			'token'    => '',
			'sms'      => '',
			'whatsapp' => '',
			'country'  => '',
		);
	}

	/**
	 * Can it send on a channel?
	 *
	 * @param string $channel `sms`, `whatsapp`, or '' for any.
	 * @return bool
	 */
	public function ready( $channel = '' ) {
		if ( '' === $this->account['sid'] || '' === $this->account['token'] ) {
			return false;
		}
		return '' !== $channel ? '' !== $this->sender( $channel ) : ( '' !== $this->sender( 'sms' ) || '' !== $this->sender( 'whatsapp' ) );
	}

	/**
	 * Who a message comes from.
	 *
	 * @param string $channel `sms` or `whatsapp`.
	 * @return string '' for none.
	 */
	public function sender( $channel ) {
		if ( 'whatsapp' === $channel ) {
			return Numbers::e164( $this->account['whatsapp'], $this->account['country'] );
		}
		$from = $this->account['sms'];
		if ( self::is_service( $from ) || preg_match( '/^(?=.*[A-Za-z])[A-Za-z0-9 ]{1,11}$/', $from ) ) {
			return $from;
		}
		return Numbers::e164( $from, $this->account['country'] );
	}

	/**
	 * Send.
	 *
	 * @param array $message `channel`, `to` (+316…), `text`; for WhatsApp `template` (ContentSid) and `vars` (number => value), or only `text` inside an open conversation; `callback` (https address for the state).
	 * @return array|\WP_Error `sid`, `status`. Data of an error: `twilio` (its number), `account` (bool: nothing can be sent), `stopped` (bool).
	 */
	public function send( array $message ) {
		$channel = isset( $message['channel'] ) && 'whatsapp' === $message['channel'] ? 'whatsapp' : 'sms';
		$from    = $this->sender( $channel );
		$start   = 'whatsapp' === $channel ? 'whatsapp:' : '';
		$body    = array( 'To' => $start . $message['to'] );
		if ( self::is_service( $from ) ) {
			$body['MessagingServiceSid'] = $from;
		} else {
			$body['From'] = $start . $from;
		}
		if ( 'whatsapp' === $channel && ! empty( $message['template'] ) ) {
			$body['ContentSid']       = $message['template'];
			$body['ContentVariables'] = (string) wp_json_encode( (object) self::clean( isset( $message['vars'] ) ? (array) $message['vars'] : array() ), JSON_UNESCAPED_UNICODE );
		} else {
			$body['Body'] = mb_substr( (string) $message['text'], 0, 1600 );
		}
		if ( ! empty( $message['callback'] ) && 0 === strpos( $message['callback'], 'https://' ) ) {
			$body['StatusCallback'] = $message['callback'];
		}
		$answer = $this->api( 'POST', '/Messages.json', $body );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return array(
			'sid'    => isset( $answer['sid'] ) ? (string) $answer['sid'] : '',
			'status' => isset( $answer['status'] ) ? (string) $answer['status'] : 'queued',
		);
	}

	/**
	 * Messages that went to a number: was one whose answer got lost sent all the same?
	 *
	 * @param string $to      Number.
	 * @param string $channel Channel.
	 * @param int    $since   Unix time.
	 * @return array[]|\WP_Error `sid`, `body`, `status`, `at`.
	 */
	public function sent_to( $to, $channel, $since ) {
		$ask    = array(
			'To'        => ( 'whatsapp' === $channel ? 'whatsapp:' : '' ) . $to,
			'DateSent>' => gmdate( 'Y-m-d', $since - DAY_IN_SECONDS ),
			'PageSize'  => 50,
		);
		$answer = $this->api( 'GET', '/Messages.json?' . http_build_query( $ask, '', '&', PHP_QUERY_RFC3986 ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$out = array();
		foreach ( isset( $answer['messages'] ) && is_array( $answer['messages'] ) ? $answer['messages'] : array() as $one ) {
			$at = isset( $one['date_created'] ) ? (int) strtotime( (string) $one['date_created'] ) : 0;
			if ( $at >= $since && ( ! isset( $one['direction'] ) || 0 === strpos( (string) $one['direction'], 'outbound' ) ) ) {
				$out[] = array(
					'sid'    => (string) $one['sid'],
					'body'   => (string) $one['body'],
					'status' => (string) $one['status'],
					'at'     => $at,
				);
			}
		}
		return $out;
	}

	/**
	 * State of a template at Meta.
	 *
	 * @param string $template ContentSid (`HX…`).
	 * @return string|\WP_Error `approved`, `pending`, `received`, `rejected`, `paused`, `disabled`, `unsubmitted`.
	 */
	public function template( $template ) {
		$answer = Http::judge( Http::call( 'twilio', 'GET', 'https://content.twilio.com/v1/Content/' . rawurlencode( $template ) . '/ApprovalRequests', array( 'headers' => $this->key() ) ), 'Twilio' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return isset( $answer['body']['whatsapp']['status'] ) ? sanitize_key( $answer['body']['whatsapp']['status'] ) : 'unsubmitted';
	}

	/**
	 * Does the account work? Sends nothing.
	 *
	 * @return string|\WP_Error Name of the account.
	 */
	public function test() {
		$answer = $this->api( 'GET', '.json' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( isset( $answer['status'] ) && 'active' !== $answer['status'] ) {
			return new \WP_Error( 'connect_again', __( 'This Twilio account is not active.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return isset( $answer['friendly_name'] ) ? sanitize_text_field( $answer['friendly_name'] ) : 'Twilio';
	}

	/**
	 * Is a call really from Twilio? It signs the address and the fields with the auth token.
	 *
	 * @param string $url       Address as Twilio knows it.
	 * @param array  $fields    Posted fields, unslashed.
	 * @param string $signature Header `X-Twilio-Signature`.
	 * @return bool
	 *
	 * @link https://www.twilio.com/docs/usage/webhooks/webhooks-security
	 */
	public function signed( $url, array $fields, $signature ) {
		if ( '' === $this->account['token'] || '' === (string) $signature ) {
			return false;
		}
		return hash_equals( self::sign( $url, $fields, $this->account['token'] ), (string) $signature );
	}

	/**
	 * Signature of a call.
	 *
	 * @param string $url    Address.
	 * @param array  $fields Fields.
	 * @param string $token  Auth token.
	 * @return string
	 */
	public static function sign( $url, array $fields, $token ) {
		ksort( $fields, SORT_STRING );
		foreach ( $fields as $name => $value ) {
			$url .= $name . ( is_scalar( $value ) ? $value : '' );
		}
		return base64_encode( hash_hmac( 'sha1', $url, $token, true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How Twilio writes a signature.
	}

	/**
	 * What somebody answered: `stop`, `start`, or '' for anything else. The words Twilio itself listens to, and the same in
	 * the languages it does not know.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function answer( $text ) {
		$word = mb_strtoupper( trim( (string) $text, " \t\r\n.!\"'" ) );
		$stop = array( 'STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT', 'REVOKE', 'OPTOUT', 'ARRET', 'ARRÊT', 'ARRETER', 'BAJA', 'PARAR', 'ALTO', 'STOPP', 'ABMELDEN', 'AFMELDEN', 'FERMA' );
		if ( in_array( $word, $stop, true ) ) {
			return 'stop';
		}
		return in_array( $word, array( 'START', 'YES', 'UNSTOP' ), true ) ? 'start' : '';
	}

	/**
	 * Call the account.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path after the account.
	 * @param array|null $body   Fields.
	 * @return array|\WP_Error
	 */
	private function api( $method, $path, $body = null ) {
		$answer = Http::judge(
			Http::call(
				'twilio',
				$method,
				self::API . rawurlencode( $this->account['sid'] ) . $path,
				array(
					'headers' => $this->key(),
					'body'    => $body,
					'form'    => true,
				)
			),
			'Twilio'
		);
		if ( ! is_wp_error( $answer ) ) {
			return $answer['body'];
		}
		$data   = (array) $answer->get_error_data();
		$number = isset( $data['body']['code'] ) ? (int) $data['body']['code'] : 0;
		if ( isset( $data['code'] ) ) {
			// A 403 can be about one message ("not allowed to this country"), so its number decides.
			$account = 401 === $data['code'] || in_array( $number, self::ACCOUNT, true );
			return new \WP_Error(
				$account ? 'connect_again' : 'refused',
				$answer->get_error_message(),
				array(
					'twilio'  => $number,
					'account' => $account,
					'stopped' => self::STOPPED === $number,
				) + $data
			);
		}
		return $answer;
	}

	/**
	 * Name and key.
	 *
	 * @return string[]
	 */
	private function key() {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How HTTP sends a name and a key.
		return array( 'Authorization' => 'Basic ' . base64_encode( $this->account['sid'] . ':' . $this->account['token'] ) );
	}

	/**
	 * A messaging service?
	 *
	 * @param string $from Sender.
	 * @return bool
	 */
	private static function is_service( $from ) {
		return (bool) preg_match( '/^MG[0-9a-f]{32}$/i', $from );
	}

	/**
	 * Twilio refuses empty values, line ends and long runs of spaces in a template (error 21656).
	 *
	 * @param array $vars Values.
	 * @return array<string,string>
	 */
	private static function clean( array $vars ) {
		$out = array();
		foreach ( $vars as $n => $value ) {
			$value              = trim( (string) preg_replace( '/\s+/u', ' ', (string) $value ) );
			$out[ (string) $n ] = '' === $value ? '-' : $value;
		}
		return $out;
	}
}
