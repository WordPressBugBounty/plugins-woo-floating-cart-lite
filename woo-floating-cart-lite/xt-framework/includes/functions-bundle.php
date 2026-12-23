<?php
/**
 * XT bundle licence helpers (docs/framework-3-api.md §10.20).
 *
 * Some perks unlock with any active XT bundle licence instead of a plugin's own Pro plan, e.g.
 * XT Starter Sites' advanced features (there is no standalone Starter Sites Pro). Plugins ask
 * `xtfw_bundle_active( 'starter-sites' )` instead of checking licences themselves, so the check is
 * wired in one place.
 *
 * @package XTFW
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'xtfw_bundle_active' ) ) {
	/**
	 * Does this site have an active XT bundle licence?
	 *
	 * Returns false until the licensing service reports bundle licences (the Freemius bundle check is
	 * not wired yet). Sites and tests switch it with the `xtfw_bundle_active` filter; on a local or
	 * development environment (wp_get_environment_type()) the `XTFW_BUNDLE_TEST` constant does too.
	 *
	 * @param string $context What asks, e.g. the plugin slug or 'starter-sites/ai-rewrite'. Passed to the filter.
	 * @return bool
	 */
	function xtfw_bundle_active( $context = '' ) {

		$active = false;

		if ( defined( 'XTFW_BUNDLE_TEST' ) && XTFW_BUNDLE_TEST && function_exists( 'wp_get_environment_type' ) && in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			$active = true;
		}

		/**
		 * Filters whether the site has an active XT bundle licence.
		 *
		 * @param bool   $active  Active.
		 * @param string $context What asks (plugin slug or feature).
		 */
		return (bool) apply_filters( 'xtfw_bundle_active', $active, (string) $context );
	}
}

if ( ! function_exists( 'xtfw_bundle_url' ) ) {
	/**
	 * Where to buy the XT bundle, tagged with what sent the visitor there.
	 *
	 * @param string $context What links, e.g. 'starter-sites' or 'starter-sites/export' (utm_content).
	 * @return string URL (not escaped).
	 */
	function xtfw_bundle_url( $context = '' ) {

		$args = array(
			'utm_source'   => 'plugin',
			'utm_medium'   => 'bundle',
			'utm_campaign' => 'xt-bundle',
		);
		if ( '' !== (string) $context ) {
			$args['utm_content'] = sanitize_title( str_replace( '/', '-', (string) $context ) );
		}

		$url = add_query_arg( $args, 'https://xplodedthemes.com/pricing/' );

		/**
		 * Filters the XT bundle purchase link.
		 *
		 * @param string $url     URL.
		 * @param string $context What links.
		 */
		return (string) apply_filters( 'xtfw_bundle_url', $url, (string) $context );
	}
}

if ( ! function_exists( 'xtfw_all_access_url' ) ) {
	/**
	 * The XT All Access page (every XT plugin, and every new one), tagged with what sent the visitor there.
	 * Used by the bundle nudge next to a plugin's Upgrade to Pro button and the Browse plugins banner.
	 *
	 * @param string $context What links (utm_content).
	 * @return string URL (not escaped).
	 */
	function xtfw_all_access_url( $context = '' ) {

		$args = array(
			'utm_source'   => 'plugin',
			'utm_medium'   => 'bundle',
			'utm_campaign' => 'xt-all-access',
		);
		if ( '' !== (string) $context ) {
			// Our own context words (slug/place): lowercase letters, digits and dashes.
			$args['utm_content'] = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $context ) ), '-' );
		}

		/**
		 * Filters the XT All Access link.
		 *
		 * @param string $url     URL.
		 * @param string $context What links.
		 */
		return (string) apply_filters( 'xtfw_all_access_url', add_query_arg( $args, 'https://xplodedthemes.com/bundles/all-access/' ), (string) $context );
	}
}

if ( ! function_exists( 'xtfw_bundles_url' ) ) {
	/**
	 * Where a plugin's bundle nudge goes: the Bundles section of the plugin's own page on
	 * xplodedthemes.com (the bundles that include it, All Access first), or the Bundles page
	 * (all three bundles) when the plugin has no page of ours. Tagged with what sent the visitor.
	 *
	 * @param string $context     What links (utm_content).
	 * @param string $product_url The plugin's page on xplodedthemes.com ('' for none).
	 * @return string URL (not escaped).
	 */
	function xtfw_bundles_url( $context = '', $product_url = '' ) {

		$args = array(
			'utm_source'   => 'plugin',
			'utm_medium'   => 'bundle',
			'utm_campaign' => 'xt-bundles',
		);
		if ( '' !== (string) $context ) {
			$args['utm_content'] = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $context ) ), '-' );
		}

		$product_url = (string) $product_url;
		$host        = strtolower( (string) wp_parse_url( $product_url, PHP_URL_HOST ) );
		$path        = (string) wp_parse_url( $product_url, PHP_URL_PATH );
		$ours        = in_array( $host, array( 'xplodedthemes.com', 'www.xplodedthemes.com' ), true ) && 0 === strpos( $path, '/products/' );

		$url = $ours
			? add_query_arg( $args, 'https://xplodedthemes.com' . trailingslashit( $path ) ) . '#bundles'
			: add_query_arg( $args, 'https://xplodedthemes.com/bundles/' );

		/**
		 * Filters the XT bundles link.
		 *
		 * @param string $url         URL.
		 * @param string $context     What links.
		 * @param string $product_url The plugin's page.
		 */
		return (string) apply_filters( 'xtfw_bundles_url', $url, (string) $context, $product_url );
	}
}
