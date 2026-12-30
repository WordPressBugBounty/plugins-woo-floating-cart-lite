<?php
/**
 * Zoom meetings.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes, moves and removes meetings.
 *
 * @link https://developers.zoom.us/docs/api/meetings/
 */
final class Zoom {

	const API = 'https://api.zoom.us/v2';

	/**
	 * Account.
	 *
	 * @var Account
	 */
	private $account;

	/**
	 * Constructor.
	 *
	 * @param Account $account Account: `own` = a server-to-server app inside the shop's Zoom account.
	 */
	public function __construct( Account $account ) {
		$this->account = $account;
	}

	/**
	 * Make a meeting.
	 *
	 * @param array  $meeting `topic`, `agenda`, `start`, `end`, `tz`, `waiting_room` (bool), `mark` (finds it again when an answer got lost).
	 * @param string $user    Host: `me`, or an email address or id in the account.
	 * @return array|\WP_Error `id`, `join`, `start_url` (host only, a secret: do not keep), `password`.
	 */
	public function make( array $meeting, $user = 'me' ) {
		$answer = $this->api( 'POST', '/users/' . rawurlencode( $user ) . '/meetings', array( 'type' => 2 ) + self::body( $meeting ) );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		return array(
			'id'       => (string) $answer['body']['id'],
			'join'     => isset( $answer['body']['join_url'] ) ? (string) $answer['body']['join_url'] : '',
			'password' => isset( $answer['body']['password'] ) ? (string) $answer['body']['password'] : '',
		);
	}

	/**
	 * Find a coming meeting by its mark: Zoom has no key against making one twice.
	 *
	 * @param string $mark Mark.
	 * @param string $user Host.
	 * @return array|null|\WP_Error Like make(), or null.
	 */
	public function find( $mark, $user = 'me' ) {
		$answer = $this->api( 'GET', '/users/' . rawurlencode( $user ) . '/meetings?type=upcoming&page_size=300' );
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		foreach ( isset( $answer['body']['meetings'] ) ? (array) $answer['body']['meetings'] : array() as $one ) {
			if ( isset( $one['agenda'] ) && false !== strpos( (string) $one['agenda'], '[' . $mark . ']' ) ) {
				return array(
					'id'       => (string) $one['id'],
					'join'     => isset( $one['join_url'] ) ? (string) $one['join_url'] : '',
					'password' => '',
				);
			}
		}
		return null;
	}

	/**
	 * Move or rename a meeting.
	 *
	 * @param string $id      Meeting.
	 * @param array  $meeting As make().
	 * @return true|\WP_Error `gone` when somebody deleted it.
	 */
	public function change( $id, array $meeting ) {
		$answer = $this->api( 'PATCH', '/meetings/' . rawurlencode( $id ), self::body( $meeting ) );
		return is_wp_error( $answer ) ? $answer : true;
	}

	/**
	 * Remove a meeting.
	 *
	 * @param string $id Meeting.
	 * @return true|\WP_Error
	 */
	public function drop( $id ) {
		$answer = $this->api( 'DELETE', '/meetings/' . rawurlencode( $id ) );
		return is_wp_error( $answer ) && 'gone' !== $answer->get_error_code() ? $answer : true;
	}

	/**
	 * The address that starts a meeting as its host, fresh from Zoom. For staff only; never keep or mail it.
	 *
	 * @param string $id Meeting.
	 * @return string|\WP_Error
	 */
	public function start_url( $id ) {
		$answer = $this->api( 'GET', '/meetings/' . rawurlencode( $id ) );
		return is_wp_error( $answer ) ? $answer : ( isset( $answer['body']['start_url'] ) ? (string) $answer['body']['start_url'] : '' );
	}

	/**
	 * Does it work?
	 *
	 * @return true|\WP_Error
	 */
	public function test() {
		$key = $this->account->key();
		return is_wp_error( $key ) ? $key : true;
	}

	/**
	 * A meeting as Zoom wants it.
	 *
	 * @param array $meeting Meeting.
	 * @return array
	 */
	private static function body( array $meeting ) {
		$agenda = isset( $meeting['agenda'] ) ? (string) $meeting['agenda'] : '';
		return array(
			'topic'      => mb_substr( (string) $meeting['topic'], 0, 200 ),
			'agenda'     => trim( mb_substr( $agenda, 0, 1900 ) . ( empty( $meeting['mark'] ) ? '' : "\n[" . $meeting['mark'] . ']' ) ),
			'start_time' => gmdate( 'Y-m-d\TH:i:s\Z', (int) $meeting['start'] ),
			'duration'   => max( 1, (int) ceil( ( $meeting['end'] - $meeting['start'] ) / 60 ) ),
			'settings'   => array( 'waiting_room' => ! isset( $meeting['waiting_room'] ) || $meeting['waiting_room'] ),
		);
	}

	/**
	 * Call.
	 *
	 * @param string     $method Method.
	 * @param string     $path   Path.
	 * @param array|null $body   Body.
	 * @return array|\WP_Error
	 */
	private function api( $method, $path, $body = null ) {
		foreach ( array( false, true ) as $again ) {
			$key = $this->account->key( $again );
			if ( is_wp_error( $key ) ) {
				return $key;
			}
			$answer = Http::call(
				'zoom',
				$method,
				self::API . $path,
				array(
					'headers' => array( 'Authorization' => 'Bearer ' . $key ),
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
		return Http::judge( $answer, 'Zoom' );
	}
}
