<?php
/**
 * XT dashboard admin page.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

use XTFW\Admin\App;
use XTFW\Core\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * When at least one Framework 3 plugin is active, the XplodedThemes top-level page (the framework
 * slug, `xt-plugins`) shows the admin app's dashboard route and gets a "Dashboard" submenu item;
 * its legacy tabs (`&tab=…`) and the other framework pages keep their 2.x screens. With only 2.x
 * plugins nothing changes.
 */
class Page {

	/**
	 * Hook suffix of the top-level page.
	 *
	 * @var string
	 */
	protected $hook_suffix = '';

	/**
	 * Output buffer level while notices are held (0 = not holding).
	 *
	 * @var int
	 */
	protected $notices_level = 0;

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_menu', array( $this, 'menu' ), 999 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 1000 );
		// Fires after the screen is set and before any notice prints.
		add_action( 'in_admin_header', array( $this, 'hold_notices' ) );
	}

	/**
	 * Hold the notices printed on the dashboard so the app shows them under its header, like the
	 * plugin settings apps do (App::hold_notices, components/WpNotices.tsx).
	 *
	 * @return void
	 */
	public function hold_notices() {

		$hook_suffix = isset( $GLOBALS['hook_suffix'] ) ? (string) $GLOBALS['hook_suffix'] : '';
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix || self::is_legacy_tab() ) {
			return;
		}
		foreach ( array( 'network_admin_notices', 'user_admin_notices', 'admin_notices' ) as $hook ) {
			add_action( $hook, array( $this, 'notices_start' ), PHP_INT_MIN );
		}
		add_action( 'all_admin_notices', array( $this, 'notices_end' ), PHP_INT_MAX );
	}

	/**
	 * Start holding the notices.
	 *
	 * @return void
	 */
	public function notices_start() {

		if ( 0 === $this->notices_level ) {
			ob_start();
			$this->notices_level = ob_get_level();
		}
	}

	/**
	 * Print the held notices into the hidden holder (left alone if a notice changed the buffers).
	 *
	 * @return void
	 */
	public function notices_end() {

		if ( 0 === $this->notices_level || ob_get_level() !== $this->notices_level ) {
			return;
		}
		$this->notices_level = 0;
		$html                = (string) ob_get_clean();
		if ( '' === trim( $html ) ) {
			return;
		}
		// Already-escaped markup from the notice callbacks, printed as WordPress would have printed it.
		echo '<div id="xtfw-wp-notices" hidden>' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Framework menu slug.
	 *
	 * @return string
	 */
	public static function slug() {

		if ( class_exists( 'XTFW_Framework', false ) ) {
			foreach ( (array) \XTFW_Framework::instances() as $instance ) {
				if ( is_object( $instance ) && method_exists( $instance, 'framework_slug' ) ) {
					return (string) $instance->framework_slug();
				}
			}
		}

		return 'xt-plugins';
	}

	/**
	 * Is the request on a legacy tab of the page.
	 *
	 * @return bool
	 */
	protected static function is_legacy_tab() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		return isset( $_GET['tab'] ) && '' !== $_GET['tab'] && 'dashboard' !== $_GET['tab'];
	}

	/**
	 * Capability of the page (same rule as the framework tabs).
	 *
	 * @return string
	 */
	protected static function capability() {
		return class_exists( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options';
	}

	/**
	 * Take over the top-level page.
	 *
	 * @return void
	 */
	public function menu() {

		if ( ! Framework::services() || is_network_admin() ) {
			return;
		}

		$slug = self::slug();
		$hook = get_plugin_page_hookname( $slug, '' );

		if ( ! has_action( $hook ) ) {
			return; // The 2.x tabs did not register the page (no framework menu on this site).
		}

		remove_all_actions( $hook );
		add_action( $hook, array( $this, 'render' ) );
		$this->hook_suffix = $hook;

		// The 2.x tabs remove the page's own submenu entry; the dashboard brings it back, first.
		add_submenu_page( $slug, __( 'XT Dashboard', 'xt-framework' ), __( 'Dashboard', 'xt-framework' ), self::capability(), $slug, '', 0 );
	}

	/**
	 * Render the app root (or the legacy tab).
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'xt-framework' ) );
		}

		if ( self::is_legacy_tab() ) {
			foreach ( (array) \XTFW_Framework::instances() as $instance ) {
				if ( is_object( $instance ) && method_exists( $instance, 'framework_tabs' ) ) {
					$instance->framework_tabs()->tabs_admin_page();
					return;
				}
			}
		}

		printf(
			'<div class="wrap xtfw-admin-wrap"><div id="%1$s" data-route="dashboard"><noscript>%2$s</noscript></div></div>',
			esc_attr( App::ROOT_ID ),
			esc_html__( 'The XT dashboard needs JavaScript.', 'xt-framework' )
		);
	}

	/**
	 * Bootstrap data for window.xtfwAdmin in dashboard mode.
	 *
	 * @return array
	 */
	public static function bootstrap_data() {
		return array(
			'mode'         => 'dashboard',
			'plugin'       => '',
			'restBase'     => untrailingslashit( rest_url( 'xtfw/v1' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			'dashboardUrl' => rest_url( 'xtfw/v1/dashboard' ),
			'adminUrl'     => add_query_arg( 'page', self::slug(), admin_url( 'admin.php' ) ),
			'assetsUrl'    => xtfw_dir_url( XTFW_DIR . '/build' ),
			'homeUrl'      => home_url( '/' ),
			// The framework's own pages are routes of this app (3.0.0.36).
			'changelogUrl' => '#/changelog',
			'supportUrl'   => 'https://xplodedthemes.com/support/?utm_source=XplodedThemes&utm_medium=Plugin&utm_campaign=xt-dashboard&utm_content=dashboard-header',
			'docsUrl'      => 'https://docs.xplodedthemes.com/?utm_source=XplodedThemes&utm_medium=Plugin&utm_campaign=xt-dashboard&utm_content=support-page',
			'bundleUrl'    => function_exists( 'xtfw_bundle_url' ) ? xtfw_bundle_url( 'xt-dashboard' ) : 'https://xplodedthemes.com/pricing/',
		);
	}

	/**
	 * Enqueue the app on the dashboard.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {

		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix || self::is_legacy_tab() ) {
			return;
		}

		App::enqueue_bundle( self::bootstrap_data() );
	}
}
