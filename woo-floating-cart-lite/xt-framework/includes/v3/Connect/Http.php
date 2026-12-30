<?php
/**
 * Calls to other services.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One call to a service whose address we know, and one meaning for every "no":
 *
 * - `try_later`: no answer, "wait" (429) or a fault of its own (5xx). Data: `again` true, `wait` seconds it asks for,
 *   `unknown` true when it may have done the work all the same.
 * - `connect_again`: the permission or the key ended; only a person can solve it.
 * - `changed`: the entry is not as it was when we last saw it (412).
 * - `gone`: the thing is not there any more (404, 410).
 * - `refused`: this one thing was refused; the connection is fine. Data: `code`, `body`.
 *
 * For addresses that people type (feeds, their own calendar server) use Safe_Fetch.
 */
final class Http {

	/**
	 * Call.
	 *
	 * @param string $service Service, for the filter and the words ("google").
	 * @param string $method  GET, POST and so on.
	 * @param string $url     Address, https.
	 * @param array  $args    `headers`, `body` (an array goes as JSON, or as a form with `form`), `form` (bool), `time` (seconds, default 15), `head` (names of headers wanted back), `agent`.
	 * @return array|\WP_Error `code`, `body` (decoded), `text`, `head`. Answers of 400 and more are given too, but 429 and 5xx are `try_later`.
	 */
	public static function call( $service, $method, $url, array $args = array() ) {

		/**
		 * Filters the address of a call to another service: another region of it, or a stand-in while testing.
		 *
		 * @param string $url     Address.
		 * @param string $service Service.
		 */
		$url     = (string) apply_filters( 'xtfw_connect_address', $url, (string) $service );
		$headers = ( isset( $args['headers'] ) ? $args['headers'] : array() ) + array( 'Accept' => 'application/json' );
		$body    = isset( $args['body'] ) ? $args['body'] : null;
		if ( is_array( $body ) && empty( $args['form'] ) ) {
			$headers += array( 'Content-Type' => 'application/json; charset=utf-8' );
			$body     = (string) wp_json_encode( $body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$answer = wp_remote_request(
			$url,
			array(
				'method'      => $method,
				'timeout'     => isset( $args['time'] ) ? min( 60, max( 3, (int) $args['time'] ) ) : 15,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => $body,
				'user-agent'  => isset( $args['agent'] ) ? (string) $args['agent'] : 'XT-Plugins',
			)
		);
		if ( is_wp_error( $answer ) ) {
			return self::later( $answer->get_error_message(), 0, true );
		}
		$code = (int) wp_remote_retrieve_response_code( $answer );
		$text = (string) wp_remote_retrieve_body( $answer );
		$json = json_decode( $text, true );
		if ( 429 === $code || $code >= 500 || 0 === $code ) {
			/* translators: %s: number of an error. */
			return self::later( sprintf( 429 === $code ? __( 'The service is busy and asks us to wait (error %s).', 'xt-framework' ) : __( 'The service has a problem right now (error %s).', 'xt-framework' ), $code ), self::wait( wp_remote_retrieve_header( $answer, 'retry-after' ) ), 429 !== $code );
		}
		$head = array();
		foreach ( isset( $args['head'] ) ? (array) $args['head'] : array() as $name ) {
			$value         = wp_remote_retrieve_header( $answer, $name );
			$head[ $name ] = is_array( $value ) ? (string) reset( $value ) : (string) $value;
		}
		return array(
			'code' => $code,
			'body' => is_array( $json ) ? $json : array(),
			'text' => $text,
			'head' => $head,
		);
	}

	/**
	 * Turn an answer of 400 and more into an error.
	 *
	 * @param array|\WP_Error $answer Answer of call().
	 * @param string          $title  Name of the service, for the words.
	 * @return array|\WP_Error
	 */
	public static function judge( $answer, $title ) {
		if ( is_wp_error( $answer ) || $answer['code'] < 400 ) {
			return $answer;
		}
		$text = self::words( $answer['body'] );
		/* translators: 1: name of a service, 2: its answer. */
		$text = sprintf( __( '%1$s says: %2$s', 'xt-framework' ), $title, mb_substr( wp_strip_all_tags( '' !== $text ? $text : (string) $answer['code'] ), 0, 300 ) );
		$kind = array(
			401 => 'connect_again',
			403 => 'connect_again',
			404 => 'gone',
			410 => 'gone',
			412 => 'changed',
		);
		return new \WP_Error(
			isset( $kind[ $answer['code'] ] ) ? $kind[ $answer['code'] ] : 'refused',
			$text,
			array(
				'status' => 400,
				'code'   => $answer['code'],
				'body'   => $answer['body'],
			)
		);
	}

	/**
	 * Try again later.
	 *
	 * @param string $why     Words.
	 * @param int    $wait    Seconds the service asks for.
	 * @param bool   $unknown It may have done the work.
	 * @return \WP_Error
	 */
	public static function later( $why, $wait = 0, $unknown = false ) {
		return new \WP_Error(
			'try_later',
			$why,
			array(
				'again'   => true,
				'wait'    => (int) $wait,
				'unknown' => (bool) $unknown,
				'status'  => 502,
			)
		);
	}

	/**
	 * Seconds of a Retry-After header: a number, or a date. A day at most.
	 *
	 * @param mixed $value Header.
	 * @return int
	 */
	public static function wait( $value ) {
		$value = is_array( $value ) ? reset( $value ) : $value;
		$wait  = is_numeric( $value ) ? (int) $value : ( $value ? strtotime( (string) $value ) - time() : 0 );
		return (int) min( DAY_IN_SECONDS, max( 0, $wait ) );
	}

	/**
	 * The sentence in an answer: services put it in one of a few places.
	 *
	 * @param mixed $body Decoded answer.
	 * @param int   $deep How deep we are.
	 * @return string
	 */
	public static function words( $body, $deep = 0 ) {
		if ( ! is_array( $body ) || $deep > 5 ) {
			return '';
		}
		foreach ( array( 'error_description', 'message', 'detail', 'description', 'reason', 'error', 'code' ) as $key ) {
			if ( isset( $body[ $key ] ) && is_string( $body[ $key ] ) && '' !== trim( $body[ $key ] ) ) {
				return trim( $body[ $key ] );
			}
		}
		foreach ( $body as $part ) {
			$text = self::words( $part, $deep + 1 );
			if ( '' !== $text ) {
				return $text;
			}
		}
		return '';
	}
}
