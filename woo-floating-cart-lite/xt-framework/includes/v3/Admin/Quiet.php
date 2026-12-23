<?php
/**
 * Quiet plugins: no framework notices outside the plugin's own admin pages (3.0.0.49).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A plugin asks for it in the plugin array:
 *
 *     'quiet_notices' => true,                        // Only on its settings and other `page=<slug>…` pages.
 *     'quiet_notices' => array( 'my_post_type' ),     // And on the screens of these post types.
 *
 * Kept off every other screen: the review request, the plugin's framework notices
 * (`plugin_notices()`), Freemius' notices for it, and XplodedThemes news when every XT plugin on the
 * site is quiet. A missing requirement ("requires WooCommerce") still shows everywhere: a plugin that
 * can't start has no page of its own to say it on.
 */
class Quiet {

	/**
	 * Did the plugin ask for it.
	 *
	 * @since 3.0.0.49
	 * @param object|null $core Plugin core (XTFW_Framework).
	 * @return bool
	 */
	public static function asked( $core ) {
		$plugin = self::plugin( $core );
		return $plugin && ! empty( $plugin->quiet_notices );
	}

	/**
	 * Is this request one of the plugin's own admin pages.
	 *
	 * @since 3.0.0.49
	 * @param object $core Plugin core.
	 * @return bool
	 */
	public static function on_own_page( $core ) {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( Isolation::is_xt_page( $page, array( (string) $core->plugin_slug() ) ) ) {
			return true;
		}

		$plugin = self::plugin( $core );
		$types  = $plugin && ! empty( $plugin->quiet_notices ) && ! is_scalar( $plugin->quiet_notices ) ? array_map( 'strval', (array) $plugin->quiet_notices ) : array();

		if ( ! $types ) {
			return false;
		}

		$type = isset( $_GET['post_type'] ) && is_scalar( $_GET['post_type'] ) ? sanitize_key( wp_unslash( $_GET['post_type'] ) ) : '';

		if ( '' === $type && isset( $_GET['post'] ) && is_scalar( $_GET['post'] ) ) {
			$type = (string) get_post_type( absint( $_GET['post'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return '' !== $type && in_array( $type, $types, true );
	}

	/**
	 * Should this plugin's framework notices stay off this screen.
	 *
	 * @since 3.0.0.49
	 * @param object|null $core Plugin core.
	 * @return bool
	 */
	public static function hides( $core ) {
		return self::asked( $core ) && ! self::on_own_page( $core );
	}

	/**
	 * Is every XT plugin on this site quiet: then the framework's own notices and news are too.
	 *
	 * @since 3.0.0.49
	 * @param array|null $cores Plugin cores; null = the loaded ones.
	 * @return bool
	 */
	public static function everyone( $cores = null ) {

		if ( null === $cores ) {
			$cores = class_exists( 'XTFW_Framework', false ) ? \XTFW_Framework::loaded_instances() : array();
		}

		foreach ( (array) $cores as $core ) {
			if ( ! self::asked( $core ) ) {
				return false;
			}
		}

		return ! empty( $cores );
	}

	/**
	 * Freemius' `show_admin_notice` filter for a quiet plugin.
	 *
	 * @since 3.0.0.49
	 * @param object $core    Plugin core.
	 * @param object $manager Freemius instance.
	 * @return void
	 */
	public static function attach( $core, $manager ) {

		if ( ! self::asked( $core ) ) {
			return;
		}

		$manager->add_filter(
			'show_admin_notice',
			function ( $show ) use ( $core ) {
				return self::hides( $core ) ? false : $show;
			}
		);
	}

	/**
	 * The plugin's declaration.
	 *
	 * @param object|null $core Plugin core.
	 * @return object|null
	 */
	protected static function plugin( $core ) {
		$plugin = is_object( $core ) && method_exists( $core, 'plugin' ) ? $core->plugin() : null;
		return is_object( $plugin ) ? $plugin : null;
	}
}
