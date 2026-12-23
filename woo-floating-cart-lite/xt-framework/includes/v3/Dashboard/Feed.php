<?php
/**
 * The XT plugin list from xplodedthemes.com, so a new XT plugin appears on Browse plugins without
 * a plugin release.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

use XTFW\Announcements\Announcements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads `GET https://xplodedthemes.com/wp-json/xt/v1/plugins` (the site's plugin pages) into a site
 * option. WordPress.org guideline 7: the request is made only
 * - from a background job, once a day, on sites whose owner opted in to usage sharing (the same
 *   consent as the announcements feed, Announcements::remote_allowed()), or
 * - when the owner presses "Check for new plugins" on Browse plugins (POST /catalog/refresh).
 * Everyone else sees the list bundled in Catalog::plugins(). The request carries no site or user data.
 */
class Feed {

	const URL   = 'https://xplodedthemes.com/wp-json/xt/v1/plugins';
	const CACHE = 'xtfw_plugins_feed';
	const HOOK  = 'xtfw_plugins_feed_fetch';
	const RETRY = 21600; // Six hours between background reads while xplodedthemes.com can't be read.

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( self::HOOK, array( __CLASS__, 'fetch' ) );
	}

	/**
	 * May the background job read the feed (an XT plugin on this site has usage sharing on).
	 *
	 * @return bool
	 */
	public static function allowed() {

		$instances = class_exists( 'XTFW_Framework', false ) ? (array) \XTFW_Framework::instances() : array();

		return (bool) apply_filters( 'xtfw_plugins_feed_allowed', Announcements::remote_allowed( array(), $instances ) );
	}

	/**
	 * The last list read, `{ time, plugins: slug => row, bundle, tried? }`; no plugins when never read.
	 * When allowed and older than a day, a background job reads it again (never during a page load), at most every six hours while reads fail.
	 *
	 * @return array
	 */
	public static function get() {

		$cache = get_site_option( self::CACHE );
		$cache = is_array( $cache ) ? $cache : array();
		$fresh = isset( $cache['time'] ) && ( time() - (int) $cache['time'] ) < DAY_IN_SECONDS;

		$wait = isset( $cache['tried'] ) && ( time() - (int) $cache['tried'] ) < self::RETRY;

		if ( ! $fresh && ! $wait && self::allowed() && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::HOOK );
		}

		return $cache;
	}

	/**
	 * Plugin rows of the last list read, slug => row.
	 *
	 * @return array[]
	 */
	public static function plugins() {
		$cache = self::get();
		return isset( $cache['plugins'] ) && is_array( $cache['plugins'] ) ? $cache['plugins'] : array();
	}

	/**
	 * Read the feed now. A failed read keeps the last list and its time, and notes when it was tried.
	 *
	 * @return bool True when a list was read.
	 */
	public static function fetch() {

		$response = wp_remote_get(
			(string) apply_filters( 'xtfw_plugins_feed_url', self::URL ),
			array(
				'timeout'    => 5,
				'user-agent' => 'XT Framework/' . ( defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '3' ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return self::failed();
		}

		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$list = self::parse( $body );

		if ( null === $list ) {
			return self::failed();
		}

		$list['time'] = time();
		update_site_option( self::CACHE, $list );

		return true;
	}

	/**
	 * Note a failed read, so the background job waits before the next one.
	 *
	 * @return bool False.
	 */
	protected static function failed() {

		$cache          = get_site_option( self::CACHE );
		$cache          = is_array( $cache ) ? $cache : array();
		$cache['tried'] = time();
		update_site_option( self::CACHE, $cache );

		return false;
	}

	/**
	 * A feed body as `{ plugins: slug => row, bundle }`, null when it isn't one.
	 *
	 * @param mixed $body Decoded JSON.
	 * @return array|null
	 */
	public static function parse( $body ) {

		if ( ! is_array( $body ) || ! isset( $body['plugins'] ) || ! is_array( $body['plugins'] ) ) {
			return null;
		}

		$plugins = array();
		foreach ( $body['plugins'] as $row ) {
			$row = self::clean( $row );
			if ( $row ) {
				$plugins[ $row['slug'] ] = $row;
			}
		}

		if ( ! $plugins ) {
			return null;
		}

		$bundle = isset( $body['bundles']['allAccess'] ) ? self::our_url( $body['bundles']['allAccess'] ) : '';

		return array(
			'plugins' => $plugins,
			'bundle'  => $bundle,
		);
	}

	/**
	 * One feed row, cleaned: text only, links only to xplodedthemes.com (or WordPress.org for icons).
	 * Null when it has no slug, name or page.
	 *
	 * @param mixed $row Row.
	 * @return array|null
	 */
	public static function clean( $row ) {

		if ( ! is_array( $row ) ) {
			return null;
		}

		$text = function ( $key, $max ) use ( $row ) {
			$value = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? trim( wp_strip_all_tags( html_entity_decode( (string) $row[ $key ], ENT_QUOTES, 'UTF-8' ) ) ) : '';
			return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
		};

		$slug = isset( $row['slug'] ) && is_scalar( $row['slug'] ) ? sanitize_key( (string) $row['slug'] ) : '';
		$name = $text( 'name', 80 );
		$url  = isset( $row['url'] ) ? self::our_url( $row['url'] ) : '';

		if ( '' === $slug || '' === $name || '' === $url ) {
			return null;
		}

		$icon = isset( $row['icon'] ) ? self::our_url( $row['icon'], true ) : '';

		return array(
			'name'     => $name,
			'pitch'    => $text( 'pitch', 240 ),
			'url'      => $url,
			'category' => isset( $row['category'] ) && Catalog::WP === $row['category'] ? Catalog::WP : 'woocommerce',
			'wporg'    => isset( $row['wporg'] ) && is_scalar( $row['wporg'] ) ? sanitize_key( (string) $row['wporg'] ) : '',
			'pro'      => ! empty( $row['pro'] ),
			// Only what the site says is in All Access: the banner never promises more.
			'bundle'   => ! empty( $row['bundle'] ),
			'icon'     => $icon,
			'slug'     => $slug,
		);
	}

	/**
	 * An https link on xplodedthemes.com ('' otherwise). Icons may also come from WordPress.org.
	 *
	 * @param mixed $url  URL.
	 * @param bool  $icon Allow WordPress.org image hosts.
	 * @return string
	 */
	public static function our_url( $url, $icon = false ) {

		if ( ! is_string( $url ) || '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$host  = isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
		$hosts = array( 'xplodedthemes.com', 'www.xplodedthemes.com' );
		if ( $icon ) {
			$hosts[] = 'ps.w.org';
		}

		/**
		 * Hosts the plugin list may link to (a local copy of the site adds its own while testing).
		 *
		 * @param string[] $hosts Hosts.
		 */
		$hosts = (array) apply_filters( 'xtfw_plugins_feed_hosts', $hosts );

		if ( ! isset( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || ! in_array( $host, $hosts, true ) ) {
			return '';
		}

		return esc_url_raw( $url );
	}
}
