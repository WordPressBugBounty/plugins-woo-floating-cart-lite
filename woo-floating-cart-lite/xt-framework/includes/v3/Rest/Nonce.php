<?php
/**
 * Public nonce refresh route for full-page-cached pages.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `GET /xtfw/v1/nonce` returns `{ nonce }`, a fresh `wp_rest` nonce for the requesting visitor,
 * with headers that keep page and proxy caches from storing it.
 *
 * WordPress resolves the visitor as usual: without a valid `X-WP-Nonce` header a cookie request is
 * anonymous, so a logged-out visitor (the full-page-cache case) gets their guest nonce, and a
 * logged-in visitor who sends their current nonce gets a fresh one for their account.
 */
class Nonce {

	const NAMESPACE_V1 = 'xtfw/v1';

	const ROUTE = '/nonce';

	/**
	 * Register the route (rest_api_init).
	 *
	 * @return void
	 */
	public static function register() {

		register_rest_route(
			self::NAMESPACE_V1,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'get' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Route callback.
	 *
	 * @return \WP_REST_Response
	 */
	public static function get() {

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Page-cache plugins' shared constant.
		}

		$response = new \WP_REST_Response( array( 'nonce' => wp_create_nonce( 'wp_rest' ) ), 200 );

		foreach ( wp_get_nocache_headers() as $name => $value ) {
			if ( $value ) {
				$response->header( $name, $value );
			}
		}

		$response->header( 'Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0, private' );

		return $response;
	}
}
