<?php
/**
 * "Connect" with one click, through our sign-in server.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Speaks with the XT sign-in relay: it holds the app that Google, Microsoft and Zoom approved, passes the sign-in along and
 * keeps nothing. Every call is signed with this site's own key. Pro only, and only after somebody pressed "Connect".
 */
final class Relay {

	const ORIGIN = 'https://connect.xplodedthemes.com';

	/**
	 * The site's key pair (Ed25519), base64.
	 *
	 * @var string
	 */
	private $pair;

	/**
	 * This site.
	 *
	 * @var string
	 */
	private $site;

	/**
	 * Constructor.
	 *
	 * @param string $pair Of new_pair(), kept by the plugin in a locked place.
	 * @param string $site Address of the site (default site_url()).
	 */
	public function __construct( $pair, $site = '' ) {
		$this->pair = (string) $pair;
		$this->site = untrailingslashit( '' !== $site ? $site : site_url() );
	}

	/**
	 * A key pair for this site: made once.
	 *
	 * @return string
	 */
	public static function new_pair() {
		return base64_encode( sodium_crypto_sign_keypair() ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Bytes as text.
	}

	/**
	 * Address of the relay.
	 *
	 * @return string
	 */
	public static function origin() {
		/**
		 * Filters the address of the sign-in server ('' = none: only own keys are offered).
		 *
		 * @param string $origin Origin, without a slash at the end.
		 */
		return untrailingslashit( (string) apply_filters( 'xtfw_connect_relay', self::ORIGIN ) );
	}

	/**
	 * Start a sign-in.
	 *
	 * @param string   $provider `google`, `microsoft` or `zoom`.
	 * @param string[] $features What for.
	 * @param string   $nonce    Random, bound to the person who pressed the button; comes back as `xtc_state`.
	 * @param string   $secret   Random, stays on the server until redeem().
	 * @return string|\WP_Error Address to send the browser to.
	 */
	public function start( $provider, array $features, $nonce, $secret ) {
		$answer = $this->call(
			'/v1/start',
			array(
				'provider'  => $provider,
				'features'  => array_values( $features ),
				'nonce'     => $nonce,
				'challenge' => self::text( hash( 'sha256', $secret, true ) ),
			)
		);
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		$url = isset( $answer['url'] ) ? (string) $answer['url'] : '';
		return 0 === strpos( $url, self::origin() . '/' ) ? $url : new \WP_Error( 'refused', __( 'The sign-in server gave an answer we don’t understand. Please try again.', 'xt-framework' ), array( 'status' => 502 ) );
	}

	/**
	 * Fetch the keys after the sign-in.
	 *
	 * @param string $code   `xtc_code`.
	 * @param string $secret The secret of start().
	 * @return array|\WP_Error Keys as Account keeps them.
	 */
	public function redeem( $code, $secret ) {
		return $this->keys(
			$this->call(
				'/v1/redeem',
				array(
					'code'   => $code,
					'secret' => $secret,
				)
			)
		);
	}

	/**
	 * A new access key.
	 *
	 * @param string $provider Provider.
	 * @param string $refresh  Sealed refresh key.
	 * @return array|\WP_Error
	 */
	public function refresh( $provider, $refresh ) {
		return $this->keys(
			$this->call(
				'/v1/refresh',
				array(
					'provider' => $provider,
					'refresh'  => $refresh,
				)
			)
		);
	}

	/**
	 * End the permission at the provider. Google ends it for every shop that person connected.
	 *
	 * @param string $provider Provider.
	 * @param string $refresh  Sealed refresh key.
	 * @return bool|\WP_Error False when the provider has no such call.
	 */
	public function revoke( $provider, $refresh ) {
		$answer = $this->call(
			'/v1/revoke',
			array(
				'provider' => $provider,
				'refresh'  => $refresh,
			)
		);
		return is_wp_error( $answer ) ? $answer : ! empty( $answer['revoked'] );
	}

	/**
	 * Keys out of an answer.
	 *
	 * @param array|\WP_Error $answer Answer.
	 * @return array|\WP_Error
	 */
	private function keys( $answer ) {
		if ( is_wp_error( $answer ) ) {
			return $answer;
		}
		if ( empty( $answer['access_token'] ) || empty( $answer['refresh'] ) ) {
			return Http::later( __( 'The sign-in server gave no key.', 'xt-framework' ) );
		}
		$out = array(
			'access'  => (string) $answer['access_token'],
			'until'   => time() + ( isset( $answer['expires_in'] ) ? (int) $answer['expires_in'] : 3600 ),
			'refresh' => (string) $answer['refresh'],
		);
		foreach ( array( 'scope', 'features', 'provider' ) as $key ) {
			if ( isset( $answer[ $key ] ) ) {
				$out[ $key ] = $answer[ $key ];
			}
		}
		return $out;
	}

	/**
	 * A signed call.
	 *
	 * @param string $path Path.
	 * @param array  $body Body; the site is added.
	 * @return array|\WP_Error
	 */
	private function call( $path, array $body ) {
		$origin = self::origin();
		$pair   = base64_decode( $this->pair, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Bytes as text.
		if ( '' === $origin || false === $pair || SODIUM_CRYPTO_SIGN_KEYPAIRBYTES !== strlen( $pair ) ) {
			return new \WP_Error( 'provider_off', __( 'Connecting with one click is not available. Use your own keys.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		$text   = (string) wp_json_encode( array( 'site' => $this->site ) + $body, JSON_UNESCAPED_SLASHES );
		$time   = (string) time();
		$nonce  = self::text( random_bytes( 24 ) );
		$signed = sodium_crypto_sign_detached( implode( "\n", array( 'XTC1', $origin, 'POST', $path, $time, $nonce, self::text( hash( 'sha256', $text, true ) ) ) ), sodium_crypto_sign_secretkey( $pair ) );
		$answer = Http::call(
			'relay',
			'POST',
			$origin . $path,
			array(
				'headers' => array(
					'Content-Type'    => 'application/json',
					'X-XTC-Key'       => self::text( sodium_crypto_sign_publickey( $pair ) ),
					'X-XTC-Timestamp' => $time,
					'X-XTC-Nonce'     => $nonce,
					'X-XTC-Signature' => self::text( $signed ),
				),
				'body'    => $text,
			)
		);
		if ( is_wp_error( $answer ) || $answer['code'] < 400 ) {
			return is_wp_error( $answer ) ? $answer : $answer['body'];
		}
		$why = isset( $answer['body']['error'] ) && is_string( $answer['body']['error'] ) ? $answer['body']['error'] : '';
		if ( in_array( $why, array( 'already_used', 'bad_signature' ), true ) ) {
			return Http::later( __( 'The sign-in server asks us to try again.', 'xt-framework' ) );
		}
		if ( 'clock_skew' === $why ) {
			return Http::later( __( 'The clock of your server is wrong. Ask your host to correct it.', 'xt-framework' ), HOUR_IN_SECONDS );
		}
		if ( in_array( $why, array( 'provider_off', 'feature_off' ), true ) ) {
			return new \WP_Error( 'provider_off', __( 'Connecting with one click is not available for this service yet. Use your own keys.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		if ( 'site_moved' === $why ) {
			return new \WP_Error( 'site_moved', __( 'This site has another address than when it was connected (a copy, or a move). Connect again here if this is the real shop.', 'xt-framework' ), array( 'status' => 400 ) );
		}
		return new \WP_Error( in_array( $why, array( 'reconnect', 'wrong_site', 'bad_grant' ), true ) ? 'connect_again' : 'refused', __( 'The permission ended. Connect again.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * Bytes as base64url.
	 *
	 * @param string $bytes Bytes.
	 * @return string
	 */
	public static function text( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Base64url.
	}
}
