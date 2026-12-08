<?php
/**
 * One-click unsubscribe and the suppression list.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signed unsubscribe links: `?xtfw_unsub=<token>`, where the token carries the plugin, the email id
 * and a hash of the address (never the address itself) plus an HMAC with `wp_salt( 'auth' )`.
 * Opening the link shows a confirmation page; a POST (the confirmation button, or a mail client's
 * RFC 8058 `List-Unsubscribe=One-Click`) unsubscribes at once. Unsubscribed addresses are kept as
 * hashes in the option `xtfw_unsubscribed_{plugin}` and skipped by every email of that plugin.
 */
class Unsubscribe {

	const QUERY = 'xtfw_unsub';

	/**
	 * Hash of an address as stored in the suppression list.
	 *
	 * @param string $address Email address.
	 * @return string
	 */
	public static function address_hash( $address ) {
		return hash( 'sha256', strtolower( trim( (string) $address ) ) );
	}

	/**
	 * URL-safe base64.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	protected static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Token encoding.
	}

	/**
	 * Decode URL-safe base64.
	 *
	 * @param string $data Data.
	 * @return string|false
	 */
	protected static function unb64( $data ) {
		return base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Token decoding.
	}

	/**
	 * Signing key.
	 *
	 * @return string
	 */
	protected static function secret() {
		return (string) wp_salt( 'auth' );
	}

	/**
	 * Sign a token.
	 *
	 * @param string      $plugin   Plugin slug.
	 * @param string      $email_id Email id.
	 * @param string      $address  Email address.
	 * @param string|null $secret   Key (default: wp_salt( 'auth' )).
	 * @return string
	 */
	public static function token( $plugin, $email_id, $address, $secret = null ) {

		$payload = self::b64( $plugin . '|' . $email_id . '|' . self::address_hash( $address ) );
		$secret  = null === $secret ? self::secret() : (string) $secret;

		return $payload . '.' . self::b64( hash_hmac( 'sha256', $payload, $secret, true ) );
	}

	/**
	 * Verify a token.
	 *
	 * @param mixed       $token  Token.
	 * @param string|null $secret Key.
	 * @return array{plugin:string,email:string,hash:string}|false
	 */
	public static function verify( $token, $secret = null ) {

		if ( ! is_string( $token ) || strlen( $token ) > 512 || 1 !== substr_count( $token, '.' ) ) {
			return false;
		}

		list( $payload, $signature ) = explode( '.', $token );

		$secret   = null === $secret ? self::secret() : (string) $secret;
		$expected = self::b64( hash_hmac( 'sha256', $payload, $secret, true ) );

		if ( ! hash_equals( $expected, $signature ) ) {
			return false;
		}

		$data = self::unb64( $payload );

		if ( false === $data || 2 !== substr_count( $data, '|' ) ) {
			return false;
		}

		list( $plugin, $email, $hash ) = explode( '|', $data );

		if ( ! preg_match( '/^[a-f0-9]{64}$/', $hash ) || '' === $plugin ) {
			return false;
		}

		return array(
			'plugin' => $plugin,
			'email'  => $email,
			'hash'   => $hash,
		);
	}

	/**
	 * Unsubscribe URL of a recipient.
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $email_id Email id.
	 * @param string $address  Address.
	 * @return string
	 */
	public static function url( $plugin, $email_id, $address ) {
		return add_query_arg( array( self::QUERY => self::token( $plugin, $email_id, $address ) ), home_url( '/' ) );
	}

	/**
	 * Suppression option of a plugin.
	 *
	 * @param string $plugin Plugin slug.
	 * @return string
	 */
	public static function option( $plugin ) {
		return 'xtfw_unsubscribed_' . sanitize_key( $plugin );
	}

	/**
	 * Suppressed hashes: hash => time.
	 *
	 * @param string $plugin Plugin slug.
	 * @return array
	 */
	public static function suppressed( $plugin ) {
		$list = get_option( self::option( $plugin ), array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Has an address unsubscribed from a plugin's emails.
	 *
	 * @param string $plugin  Plugin slug.
	 * @param string $address Address.
	 * @return bool
	 */
	public static function is_suppressed( $plugin, $address ) {
		$list = self::suppressed( $plugin );
		return isset( $list[ self::address_hash( $address ) ] );
	}

	/**
	 * Add a hash to the suppression list.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $hash   Address hash.
	 * @return void
	 */
	public static function suppress( $plugin, $hash ) {

		$list = self::suppressed( $plugin );

		if ( isset( $list[ $hash ] ) ) {
			return;
		}

		$list[ $hash ] = time();
		update_option( self::option( $plugin ), $list, false );

		/**
		 * An address unsubscribed from a plugin's emails.
		 *
		 * @param string $plugin Plugin slug.
		 * @param string $hash   sha256 of the lower-cased address.
		 */
		do_action( 'xtfw_email_unsubscribed', $plugin, $hash );
	}

	/**
	 * Handle `?xtfw_unsub=` (init). GET shows a confirmation page, POST unsubscribes.
	 *
	 * @return void
	 */
	public static function handle_request() {

		// phpcs:disable WordPress.Security.NonceVerification -- The signed token is the authorisation (one-click links from mail clients carry no nonce).
		if ( ! isset( $_GET[ self::QUERY ] ) ) {
			return;
		}

		$token = sanitize_text_field( wp_unslash( $_GET[ self::QUERY ] ) );
		$data  = self::verify( $token );
		$title = __( 'Unsubscribe', 'xt-framework' );

		nocache_headers();

		if ( ! $data ) {
			wp_die( esc_html__( 'This unsubscribe link is not valid.', 'xt-framework' ), esc_html( $title ), array( 'response' => 400 ) );
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		// phpcs:enable WordPress.Security.NonceVerification

		if ( 'POST' === $method ) {
			self::suppress( $data['plugin'], $data['hash'] );
			wp_die( esc_html__( 'You are unsubscribed. You will not get these emails any more.', 'xt-framework' ), esc_html( $title ), array( 'response' => 200 ) );
		}

		$html = '<p>' . esc_html__( 'Stop getting these emails from this store?', 'xt-framework' ) . '</p>'
			. '<form method="post" action="' . esc_url( self::url_for_token( $token ) ) . '">'
			. '<input type="hidden" name="List-Unsubscribe" value="One-Click">'
			. '<p><button type="submit" class="button">' . esc_html__( 'Unsubscribe', 'xt-framework' ) . '</button></p></form>';

		wp_die( $html, esc_html( $title ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts above.
	}

	/**
	 * URL carrying a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	protected static function url_for_token( $token ) {
		return add_query_arg( array( self::QUERY => rawurlencode( $token ) ), home_url( '/' ) );
	}
}
