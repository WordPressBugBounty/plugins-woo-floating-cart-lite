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
