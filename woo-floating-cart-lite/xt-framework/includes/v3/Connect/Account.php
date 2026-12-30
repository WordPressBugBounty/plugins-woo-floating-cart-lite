<?php
/**
 * Somebody's permission at Google, Microsoft or Zoom.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives a working access key, whichever way the shop connected:
 *
 * - `route` `own`: the shop's own app (`client`, `secret`, for Zoom `account`),
 * - `route` `relay`: one click through our sign-in server.
 *
 * The plugin keeps the data (locked with Box) and hands over `$change`: it runs a work on the data as stored now, while
 * nobody else does, and stores what comes back. So two processes never renew the same key at once.
 */
final class Account {

	const SIGN_IN = array(
		'google'    => 'https://accounts.google.com/o/oauth2/v2/auth',
		'microsoft' => 'https://login.microsoftonline.com/%s/oauth2/v2.0/authorize',
	);

	const TOKENS = array(
		'google'    => 'https://oauth2.googleapis.com/token',
		'microsoft' => 'https://login.microsoftonline.com/%s/oauth2/v2.0/token',
		'zoom'      => 'https://zoom.us/oauth/token',
	);

	const TITLES = array(
		'google'    => 'Google',
		'microsoft' => 'Microsoft',
		'zoom'      => 'Zoom',
	);

	/**
	 * Provider.
	 *
	 * @var string
	 */
	private $provider;

	/**
	 * Data.
	 *
	 * @var array
	 */
	private $data;

	/**
	 * Changes the stored data: `callable( callable $work( array $now ): array|\WP_Error ): array|\WP_Error`.
	 *
	 * @var callable
	 */
	private $change;

	/**
	 * The relay, for that route.
	 *
	 * @var Relay|null
	 */
	private $relay;

	/**
	 * Constructor.
	 *
	 * @param string     $provider `google`, `microsoft` or `zoom`.
	 * @param array      $data     `route`, `client`, `secret`, `tenant`, `account`, `access`, `until`, `refresh`, `scope`.
	 * @param callable   $change   See above.
	 * @param Relay|null $relay    For route `relay`.
	 */
	public function __construct( $provider, array $data, callable $change, $relay = null ) {
		$this->provider = (string) $provider;
		$this->data     = $data;
		$this->change   = $change;
		$this->relay    = $relay;
	}

	/**
	 * Data as last known.
	 *
	 * @param string $key Key.
	 * @return mixed
	 */
	public function get( $key ) {
		return isset( $this->data[ $key ] ) ? $this->data[ $key ] : '';
	}

	/**
	 * Address where a person agrees (own app).
	 *
	 * @param string   $redirect Address to come back to.
	 * @param string   $state    Random, bound to this person.
	 * @param string   $verifier Random, stays on the server (PKCE).
	 * @param string[] $scopes   Permissions.
	 * @return string
	 */
	public function sign_in( $redirect, $state, $verifier, array $scopes ) {
		$ask  = array(
			'client_id'             => $this->get( 'client' ),
			'redirect_uri'          => $redirect,
			'response_type'         => 'code',
			'scope'                 => implode( ' ', $scopes ),
			'state'                 => $state,
			'code_challenge'        => Relay::text( hash( 'sha256', $verifier, true ) ),
			'code_challenge_method' => 'S256',
		);
		$ask += 'google' === $this->provider ? array(
			'access_type' => 'offline',
			'prompt'      => 'consent select_account',
		) : array(
			'prompt'        => 'select_account',
			'response_mode' => 'query',
		);
		return sprintf( self::SIGN_IN[ $this->provider ], $this->tenant() ) . '?' . http_build_query( $ask, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Change the code of the sign-in for keys, and keep them.
	 *
	 * @param string $code     Code.
	 * @param string $redirect Same address.
	 * @param string $verifier Same secret.
	 * @return true|\WP_Error
	 */
	public function exchange( $code, $redirect, $verifier ) {
		$keys = $this->ask(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'redirect_uri'  => $redirect,
				'code_verifier' => $verifier,
			),
			$this->data
		);
		if ( ! is_wp_error( $keys ) && empty( $keys['refresh'] ) ) {
			$keys = new \WP_Error( 'connect_again', __( 'We got no lasting permission. Remove this app from the account, then connect again.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return is_wp_error( $keys ) ? $keys : $this->keep( $keys );
	}

	/**
	 * Keep keys that came another way (the relay's redeem()).
	 *
	 * @param array $keys Keys.
	 * @return true|\WP_Error
	 */
	public function keep( array $keys ) {
		return $this->stored(
			static function ( array $now ) use ( $keys ) {
				return $keys + $now;
			}
		);
	}

	/**
	 * A working access key.
	 *
	 * @param bool $other The service said no to the last one: get another.
	 * @return string|\WP_Error `connect_again`, `site_moved` or `try_later`.
	 */
	public function key( $other = false ) {
		$old = (string) $this->get( 'access' );
		if ( ! $other && '' !== $old && (int) $this->get( 'until' ) > time() + 90 ) {
			return $old;
		}
		$done = $this->stored(
			function ( array $now ) use ( $old, $other ) {
				$has = isset( $now['access'] ) ? (string) $now['access'] : '';
				// Somebody else renewed it while we waited.
				if ( '' !== $has && (int) $now['until'] > time() + 90 && ( ! $other || $has !== $old ) ) {
					return $now;
				}
				$keys = $this->renew( $now );
				return is_wp_error( $keys ) ? $keys : $keys + $now;
			}
		);
		return is_wp_error( $done ) ? $done : (string) $this->get( 'access' );
	}

	/**
	 * End the permission at the service. The plugin forgets the data itself.
	 *
	 * @return bool|\WP_Error False when the service has no such call.
	 */
	public function revoke() {
		if ( '' === (string) $this->get( 'refresh' ) ) {
			return false;
		}
		if ( 'relay' === $this->get( 'route' ) ) {
			return $this->relay ? $this->relay->revoke( $this->provider, $this->get( 'refresh' ) ) : false;
		}
		if ( 'google' !== $this->provider ) {
			return false;
		}
		$answer = Http::judge(
			Http::call(
				$this->provider,
				'POST',
				'https://oauth2.googleapis.com/revoke',
				array(
					'form' => true,
					'body' => array( 'token' => $this->get( 'refresh' ) ),
				)
			),
			'Google'
		);
		return is_wp_error( $answer ) ? $answer : true;
	}

	/**
	 * Get new keys.
	 *
	 * @param array $now Data as stored now.
	 * @return array|\WP_Error
	 */
	private function renew( array $now ) {
		$now += array(
			'route'   => 'own',
			'refresh' => '',
		);
		if ( 'zoom' === $this->provider && 'own' === $now['route'] ) {
			return $this->ask(
				array(
					'grant_type' => 'account_credentials',
					'account_id' => isset( $now['account'] ) ? $now['account'] : '',
				),
				$now
			);
		}
		if ( '' === $now['refresh'] ) {
			return new \WP_Error( 'connect_again', __( 'Not connected yet.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		if ( 'relay' === $now['route'] ) {
			return $this->relay ? $this->relay->refresh( $this->provider, $now['refresh'] ) : new \WP_Error( 'connect_again', __( 'Connect again.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return $this->ask(
			array(
				'grant_type'    => 'refresh_token',
				'refresh_token' => $now['refresh'],
			),
			$now
		);
	}

	/**
	 * Ask the service for keys with the shop's own app.
	 *
	 * @param array $body Fields.
	 * @param array $now  Data.
	 * @return array|\WP_Error
	 */
	private function ask( array $body, array $now ) {
		$client  = isset( $now['client'] ) ? (string) $now['client'] : '';
		$secret  = isset( $now['secret'] ) ? (string) $now['secret'] : '';
		$headers = array();
		if ( 'zoom' === $this->provider ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- How HTTP sends a name and a key.
			$headers['Authorization'] = 'Basic ' . base64_encode( $client . ':' . $secret );
		} else {
			$body += array(
				'client_id'     => $client,
				'client_secret' => $secret,
			);
		}
		$answer = Http::call(
			$this->provider,
			'POST',
			sprintf( self::TOKENS[ $this->provider ], $this->tenant() ),
			array(
				'form'    => true,
				'headers' => $headers,
				'body'    => $body,
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( $answer['code'] >= 400 || empty( $answer['body']['access_token'] ) ) {
			$error = Http::judge( array( 'code' => max( 400, $answer['code'] ) ) + $answer, self::TITLES[ $this->provider ] );
			return new \WP_Error( 'connect_again', $error->get_error_message(), $error->get_error_data() );
		}
		$out = array(
			'access' => (string) $answer['body']['access_token'],
			'until'  => time() + ( isset( $answer['body']['expires_in'] ) ? (int) $answer['body']['expires_in'] : 3600 ),
		);
		if ( ! empty( $answer['body']['refresh_token'] ) ) {
			$out['refresh'] = (string) $answer['body']['refresh_token'];
		}
		if ( ! empty( $answer['body']['scope'] ) ) {
			$out['scope'] = (string) $answer['body']['scope'];
		}
		return $out;
	}

	/**
	 * Change the data as stored.
	 *
	 * @param callable $work Work.
	 * @return true|\WP_Error
	 */
	private function stored( callable $work ) {
		$data = call_user_func( $this->change, $work );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$this->data = (array) $data;
		return true;
	}

	/**
	 * Tenant of a Microsoft app.
	 *
	 * @return string
	 */
	private function tenant() {
		$tenant = (string) $this->get( 'tenant' );
		return preg_match( '/^[A-Za-z0-9.-]{3,100}$/', $tenant ) ? $tenant : 'common';
	}
}
