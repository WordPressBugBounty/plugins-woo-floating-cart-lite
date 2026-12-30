<?php
/**
 * Keys of other services, locked before they are stored.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Connect;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Locks a text with the site's own salts (wp-config.php), so a copy of the database alone does not open it. When the
 * salts change the text cannot be opened any more: open() gives null, and the owner connects again.
 */
final class Box {

	const START = 'xtb1:';

	/**
	 * Lock.
	 *
	 * @param string|array $what    Text, or an array (kept as JSON).
	 * @param string       $purpose What it is for: a text locked for one thing does not open for another.
	 * @return string
	 */
	public static function lock( $what, $purpose ) {
		$text  = is_array( $what ) ? (string) wp_json_encode( $what ) : (string) $what;
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::START . base64_encode( $nonce . sodium_crypto_secretbox( $text, $nonce, self::key( $purpose ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Bytes in a text column.
	}

	/**
	 * Open.
	 *
	 * @param string $box     Of lock().
	 * @param string $purpose Same purpose.
	 * @return string|null Null when it is not ours, was changed, or the salts changed.
	 */
	public static function open( $box, $purpose ) {
		$box = (string) $box;
		if ( 0 !== strpos( $box, self::START ) ) {
			return null;
		}
		$bytes = base64_decode( substr( $box, strlen( self::START ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- As above.
		if ( false === $bytes || strlen( $bytes ) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES ) {
			return null;
		}
		$text = sodium_crypto_secretbox_open( substr( $bytes, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $bytes, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key( $purpose ) );
		return false === $text ? null : $text;
	}

	/**
	 * Open an array.
	 *
	 * @param string $box     Of lock().
	 * @param string $purpose Same purpose.
	 * @return array|null
	 */
	public static function open_array( $box, $purpose ) {
		$text = self::open( $box, $purpose );
		$data = null === $text ? null : json_decode( $text, true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Key for a purpose.
	 *
	 * @param string $purpose Purpose.
	 * @return string 32 bytes.
	 */
	private static function key( $purpose ) {
		return hash_hmac( 'sha256', 'xtfw-box|' . $purpose, wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true );
	}
}
