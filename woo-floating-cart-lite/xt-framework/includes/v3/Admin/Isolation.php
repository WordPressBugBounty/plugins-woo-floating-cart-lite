<?php
/**
 * Cross-origin isolation of the XT admin screens.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * XT admin screens (the XT dashboard, each plugin's app, its Freemius pricing and account pages) send
 * `Cross-Origin-Opener-Policy: same-origin-allow-popups`. A cross-origin window that opened one of
 * them loses its handle on it, so another site can't keep a reference and post messages in (the
 * pricing app's postMessage receiver was the 2026-12 Patchstack report). Popups the screens open
 * themselves (checkout, PayPal) keep working. Same rule as WPIDE's adminPageIsolation().
 */
class Isolation {

	/** The header sent on XT admin screens. */
	const HEADER = 'Cross-Origin-Opener-Policy: same-origin-allow-popups';

	/**
	 * Hook once (the running framework copy calls this from load_framework()).
	 *
	 * @return void
	 */
	public static function register() {

		static $done = false;

		if ( $done ) {
			return;
		}

		$done = true;
		add_action( 'admin_init', array( __CLASS__, 'send' ) );
	}

	/**
	 * Send the header when the current admin page belongs to XT.
	 *
	 * @return void
	 */
	public static function send() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen check.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( '' === $page || headers_sent() ) {
			return;
		}

		if ( self::is_xt_page( $page, self::slugs() ) ) {
			header( self::HEADER );
		}
	}

	/**
	 * Is `$page` one of the slugs, or a sub page of one (`<slug>-pricing`, `<slug>-account`...).
	 *
	 * @param string   $page  The `page` query argument.
	 * @param string[] $slugs Menu slugs of the framework and the loaded XT plugins.
	 * @return bool
	 */
	public static function is_xt_page( $page, array $slugs ) {

		$page = (string) $page;

		if ( '' === $page ) {
			return false;
		}

		foreach ( $slugs as $slug ) {
			$slug = (string) $slug;
			if ( '' === $slug ) {
				continue;
			}
			if ( $page === $slug || 0 === strpos( $page, $slug . '-' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Menu slugs of the framework and every XT plugin loaded on this request.
	 *
	 * @return string[]
	 */
	public static function slugs() {

		$slugs = array( 'xt-plugins' );

		if ( class_exists( 'XTFW_Framework', false ) ) {
			foreach ( (array) \XTFW_Framework::loaded_instances() as $instance ) {
				if ( ! is_object( $instance ) ) {
					continue;
				}
				if ( method_exists( $instance, 'framework_slug' ) ) {
					$slugs[] = (string) $instance->framework_slug();
				}
				if ( method_exists( $instance, 'plugin_slug' ) ) {
					$slugs[] = (string) $instance->plugin_slug();
				}
			}
		}

		/**
		 * Filter the admin page slugs that send the Cross-Origin-Opener-Policy header.
		 *
		 * @param string[] $slugs Menu slugs; sub pages (`<slug>-*`) are included.
		 */
		return array_values( array_unique( array_filter( (array) apply_filters( 'xtfw_isolated_admin_slugs', $slugs ) ) ) );
	}
}
