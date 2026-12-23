<?php
/**
 * The XT dashboard's other pages: System status, Browse plugins, Support and the framework's
 * What's new, as routes of the dashboard app (3.0.0.36).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

use XTFW\Admin\Account;
use XTFW\Core\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST routes behind `?page=xt-plugins#/system-status`, `#/plugins`, `#/support` and `#/changelog`,
 * redirects from the 2.x pages (`xt-plugins-system-status`, `xt-plugins-plugins`, `xt-plugins-support`,
 * `&tab=…`), their submenu items pointed at the routes, and the PHP info page for support.
 */
class Hub {

	/**
	 * Old page suffixes and tabs => routes.
	 */
	const ROUTES = array(
		'system-status' => 'system-status',
		'plugins'       => 'plugins',
		'support'       => 'support',
		'changelog'     => 'changelog',
	);

	/**
	 * WordPress.org slugs whose plugin folder / XT slug differ.
	 */
	const WPORG_ALIASES = array(
		'woo-floating-cart-lite'                 => 'xt-woo-floating-cart',
		'xplodedthemes-catalog-mode-woocommerce' => 'xt-woo-catalog-mode',
		'xt-woo-quick-view-lite'                 => 'xt-woo-quick-view',
	);

	/**
	 * A plugin name without the "XT" prefix and "for WooCommerce" suffix.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function clean_name( $name ) {
		$name = trim( (string) preg_replace( array( '/^XT\s+/i', '/\s+for\s+WooCommerce$/i', '/^WooCommerce\s+/i' ), '', trim( wp_strip_all_tags( (string) $name ) ) ) );
		return '' !== $name ? $name : (string) $name;
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// admin_menu, not admin_init: WordPress refuses a page it does not know (menu.php) before admin_init runs.
		add_action( 'admin_menu', array( $this, 'redirect_legacy' ), PHP_INT_MAX );
		add_action( 'network_admin_menu', array( $this, 'redirect_legacy' ), PHP_INT_MAX );
		add_action( 'admin_menu', array( $this, 'point_menu' ), 1000 );
		add_action( 'admin_post_xtfw_phpinfo', array( $this, 'phpinfo' ) );
		Feed::hooks();
	}

	/**
	 * Is the dashboard app on this site (at least one Framework 3 plugin, not the network admin).
	 *
	 * @return bool
	 */
	protected static function active() {
		return (bool) Framework::services() && ! is_network_admin();
	}

	/**
	 * The dashboard URL with a route.
	 *
	 * @param string $route Route.
	 * @return string
	 */
	public static function url( $route = '' ) {
		$url = add_query_arg( 'page', Page::slug(), admin_url( 'admin.php' ) );
		return '' !== $route ? $url . '#/' . $route : $url;
	}

	/**
	 * Capability of the pages.
	 *
	 * @return bool
	 */
	protected static function allowed() {
		return current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ); // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
	}

	/**
	 * Route of the current request's old page, '' for none.
	 *
	 * @return string
	 */
	public static function legacy_route() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$base = Page::slug();

		if ( $page === $base && isset( self::ROUTES[ $tab ] ) ) {
			return self::ROUTES[ $tab ];
		}

		if ( 0 === strpos( $page, $base . '-' ) ) {
			$suffix = substr( $page, strlen( $base ) + 1 );
			return isset( self::ROUTES[ $suffix ] ) ? self::ROUTES[ $suffix ] : '';
		}

		return '';
	}

	/**
	 * Old pages → dashboard routes.
	 *
	 * @return void
	 */
	public function redirect_legacy() {

		if ( wp_doing_ajax() || ! self::active() || ! self::allowed() ) {
			return;
		}

		$route = self::legacy_route();

		if ( '' === $route ) {
			return;
		}

		wp_safe_redirect( self::url( $route ) );
		exit;
	}

	/**
	 * The old submenu items (System Status, Browse Plugins, Get Support) open the routes directly.
	 *
	 * @return void
	 */
	public function point_menu() {

		global $submenu;

		$base = Page::slug();

		if ( ! self::active() || empty( $submenu[ $base ] ) || ! is_array( $submenu[ $base ] ) ) {
			return;
		}

		foreach ( $submenu[ $base ] as $i => $item ) {
			$page = isset( $item[2] ) ? (string) $item[2] : '';
			if ( 0 !== strpos( $page, $base . '-' ) ) {
				continue;
			}
			$suffix = substr( $page, strlen( $base ) + 1 );
			if ( isset( self::ROUTES[ $suffix ] ) ) {
				$submenu[ $base ][ $i ][2] = 'admin.php?page=' . $base . '#/' . self::ROUTES[ $suffix ]; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Points the item at the route.
			}
			// Browse Plugins counts the XT plugins this site does not have yet, like the route's tab.
			$available = get_site_transient( 'xtfw_hub_available' );
			if ( 'plugins' === $suffix && false !== $available && isset( $item[0] ) ) {
				$title                     = (string) $item[0];
				$title                     = 0 === (int) $available
					? (string) preg_replace( '/<span[^>]*>\s*<span[^>]*>\s*\d+\s*<\/span>\s*<\/span>|<span[^>]*>\s*\d+\s*<\/span>/', '', $title )
					: (string) preg_replace( '/>\s*\d+\s*</', '>' . (int) $available . '<', $title, 1 );
				$submenu[ $base ][ $i ][0] = $title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same count as the route.
			}
		}
	}

	/**
	 * Full PHP info for support (admin-post, nonce), the old System Status "Show Full PHP Info".
	 *
	 * @return void
	 */
	public function phpinfo() {

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to view system information.', 'xt-framework' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( 'xtfw_view_php_info' );

		nocache_headers();
		phpinfo( INFO_GENERAL | INFO_CONFIGURATION | INFO_MODULES | INFO_ENVIRONMENT | INFO_VARIABLES ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_phpinfo -- Admin-only, nonce-checked support page.
		exit;
	}

	/**
	 * Register the routes.
	 *
	 * @param callable $permission Permission callback.
	 * @return void
	 */
	public function register_routes( $permission ) {

		register_rest_route(
			'xtfw/v1',
			'/system-status',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'get_status' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'refresh_status' ),
					'permission_callback' => $permission,
				),
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/catalog',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_catalog' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/catalog/refresh',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'refresh_catalog' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/catalog/(?P<action>install|activate|deactivate|update)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'catalog_action' ),
				'permission_callback' => $permission,
				'args'                => array(
					'slug' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/framework-changelog',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_changelog' ),
				'permission_callback' => $permission,
			)
		);
	}

	/**
	 * A 2.x framework instance (System Status lives there).
	 *
	 * @return object|null
	 */
	protected static function core() {

		if ( ! class_exists( 'XTFW_Framework', false ) ) {
			return null;
		}

		foreach ( (array) \XTFW_Framework::instances() as $instance ) {
			if ( is_object( $instance ) ) {
				return $instance;
			}
		}

		return null;
	}

	/**
	 * The report.
	 *
	 * @param bool $refresh Re-run the checks.
	 * @return \WP_REST_Response|\WP_Error
	 */
	protected function status( $refresh ) {

		$core = self::core();

		// The 2.x System Status class only loads on admin screens (require.php), not on REST requests.
		if ( ! class_exists( 'XTFW_System_Status', false ) && defined( 'XTFW_DIR_INCLUDES' ) && is_readable( XTFW_DIR_INCLUDES . '/class-system-status.php' ) ) {
			require_once XTFW_DIR_INCLUDES . '/class-system-status.php';
		}

		if ( ! $core || ! class_exists( 'XTFW_System_Status', false ) ) {
			return new \WP_Error( 'xtfw_status', __( 'The system status is not available.', 'xt-framework' ), array( 'status' => 500 ) );
		}

		$report = \XTFW_System_Status::instance( $core )->report( $refresh );

		if ( ! current_user_can( 'manage_options' ) ) {
			$report['links']['phpinfo'] = '';
		}

		return rest_ensure_response( $report );
	}

	/**
	 * GET /system-status.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_status() {
		return $this->status( false );
	}

	/**
	 * POST /system-status: run the checks again.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function refresh_status() {
		return $this->status( true );
	}

	/**
	 * GET /framework-changelog: the framework's own readme changelog.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_changelog() {

		$file = defined( 'XTFW_DIR' ) ? XTFW_DIR . '/readme.txt' : '';
		$text = '' !== $file && is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local readme.

		return rest_ensure_response(
			array(
				'version' => defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '',
				'entries' => Account::parse_changelog( $text, 30 ),
				'unread'  => false,
			)
		);
	}

	/**
	 * XT plugins on WordPress.org (cached 12 hours; empty when the directory is unreachable).
	 *
	 * @return array slug => info
	 */
	protected static function wporg() {

		$key   = 'xtfw_hub_wporg';
		$cache = get_site_transient( $key );

		if ( is_array( $cache ) ) {
			return $cache;
		}

		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}

		$result = plugins_api(
			'query_plugins',
			array(
				'author'   => 'xplodedthemes',
				'per_page' => 60,
				'fields'   => array(
					'icons'             => true,
					'short_description' => true,
					'active_installs'   => true,
					'rating'            => true,
					'num_ratings'       => true,
					'sections'          => false,
					'description'       => false,
					'tags'              => false,
				),
			)
		);

		$out = array();

		if ( ! is_wp_error( $result ) && ! empty( $result->plugins ) ) {
			foreach ( (array) $result->plugins as $plugin ) {
				$plugin = (array) $plugin;
				if ( empty( $plugin['slug'] ) ) {
					continue;
				}
				$icons                  = isset( $plugin['icons'] ) ? (array) $plugin['icons'] : array();
				$out[ $plugin['slug'] ] = array(
					'name'     => wp_strip_all_tags( html_entity_decode( (string) $plugin['name'] ) ),
					'pitch'    => wp_strip_all_tags( html_entity_decode( (string) ( isset( $plugin['short_description'] ) ? $plugin['short_description'] : '' ) ) ),
					'icon'     => isset( $icons['svg'] ) ? $icons['svg'] : ( isset( $icons['2x'] ) ? $icons['2x'] : ( isset( $icons['1x'] ) ? $icons['1x'] : '' ) ),
					'rating'   => isset( $plugin['rating'] ) ? (int) $plugin['rating'] : 0,
					'ratings'  => isset( $plugin['num_ratings'] ) ? (int) $plugin['num_ratings'] : 0,
					'installs' => isset( $plugin['active_installs'] ) ? (int) $plugin['active_installs'] : 0,
					'version'  => isset( $plugin['version'] ) ? (string) $plugin['version'] : '',
				);
			}
			set_site_transient( $key, $out, 12 * HOUR_IN_SECONDS );
		} else {
			set_site_transient( $key, $out, HOUR_IN_SECONDS );
		}

		return $out;
	}

	/**
	 * Installed plugin file for a slug (the folder, or its `-pro` variant), '' for none.
	 *
	 * @param string $slug    Slug.
	 * @param array  $plugins get_plugins().
	 * @return string
	 */
	protected static function installed_file( $slug, array $plugins ) {

		foreach ( array( $slug . '-pro', $slug ) as $folder ) {
			foreach ( $plugins as $file => $data ) {
				if ( 0 === strpos( $file, $folder . '/' ) ) {
					return $file;
				}
			}
		}

		return '';
	}

	/**
	 * GET /catalog: every XT plugin with what this site can do with it.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_catalog() {
		return rest_ensure_response( $this->catalog() );
	}

	/**
	 * The catalogue as the Browse plugins route shows it.
	 *
	 * @param array $known slug => 'active'|'installed': a state this request just set (an
	 *                     `active_plugins` filter, such as a demo plugin switcher, can still report the old one).
	 * @return array
	 */
	public function catalog( array $known = array() ) {

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = get_plugins();
		$updates = get_site_transient( 'update_plugins' );
		$wporg   = self::wporg();
		$ours    = Catalog::plugins();
		$rows    = array();

		// XT instances by slug (licence, settings link).
		$instances = array();
		if ( class_exists( 'XTFW_Framework', false ) ) {
			foreach ( (array) \XTFW_Framework::instances() as $instance ) {
				if ( is_object( $instance ) && method_exists( $instance, 'plugin_slug' ) ) {
					$instances[ $instance->plugin_slug() ] = $instance;
				}
			}
		}

		// WordPress.org entries by XT slug (the catalogue knows the WordPress.org slug of newer listings,
		// such as `xt-wishlist-for-woocommerce` for `xt-wishlist`).
		$aliases = self::WPORG_ALIASES;
		foreach ( $ours as $ours_slug => $ours_row ) {
			if ( ! empty( $ours_row['wporg'] ) ) {
				$aliases[ (string) $ours_row['wporg'] ] = (string) $ours_slug;
			}
		}
		$org_by = array();
		foreach ( $wporg as $org_slug => $org_row ) {
			$key            = Catalog::slug_from_wporg( $org_slug, $aliases );
			$org_row['org'] = (string) $org_slug;
			$org_by[ $key ] = $org_row;
		}
		// Installed XT plugins the catalogue does not list yet (the sample plugin aside) show too.
		$extra = array_filter(
			array_keys( $instances ),
			function ( $slug ) {
				return false === strpos( (string) $slug, 'sample' );
			}
		);
		$slugs = array_diff( array_unique( array_merge( array_keys( $ours ), array_keys( $org_by ), $extra ) ), Catalog::HIDDEN );

		foreach ( $slugs as $slug ) {

			$base = (string) $slug;

			if ( isset( $rows[ $base ] ) ) {
				continue;
			}

			$ours_row = isset( $ours[ $base ] ) ? $ours[ $base ] : array();
			$org      = isset( $org_by[ $base ] ) ? $org_by[ $base ] : array();
			$org_slug = isset( $org['org'] ) ? $org['org'] : '';
			$file     = self::installed_file( $base, $plugins );
			if ( '' === $file && '' !== $org_slug ) {
				$file = self::installed_file( $org_slug, $plugins );
			}
			$active   = '' !== $file && ( isset( $known[ $base ] ) ? 'active' === $known[ $base ] : is_plugin_active( $file ) );
			$network  = '' !== $file && is_multisite() && is_plugin_active_for_network( $file );
			$instance = isset( $instances[ $base ] ) ? $instances[ $base ] : null;
			$update   = '' !== $file && is_object( $updates ) && isset( $updates->response[ $file ] ) ? (string) $updates->response[ $file ]->new_version : '';
			$licence  = $instance ? Dashboard::licence( $instance ) : array( 'state' => 'free' );
			$tier     = '' !== $file && false !== strpos( $file, '-pro/' ) ? 'pro' : ( 'active' === $licence['state'] ? 'pro' : 'free' );

			// What this user can do here; the app runs each action in place (POST /catalog/{action}).
			// Every catalogue plugin, on the framework or not, gets the actions its install state allows.
			$actions = array();
			if ( '' === $file ) {
				// Only from WordPress.org (guideline: a plugin from the directory never installs code from
				// our server). A plugin that isn't listed there, and every Pro version, is a link to its page.
				if ( current_user_can( 'install_plugins' ) && '' !== $org_slug ) {
					$actions['install'] = true;
				}
			} elseif ( ! $active && current_user_can( 'activate_plugin', $file ) ) {
				$actions['activate'] = true;
			} elseif ( $active && ! $network && current_user_can( 'deactivate_plugin', $file ) ) {
				$actions['deactivate'] = true;
			} elseif ( $network && current_user_can( 'manage_network_plugins' ) ) {
				// Network active: only the network admin can turn it off, for every site.
				$actions['network'] = network_admin_url( 'plugins.php?plugin_status=active' );
			}
			if ( '' !== $update && current_user_can( 'update_plugins' ) ) {
				$actions['update'] = true;
			}
			if ( $active && $instance && method_exists( $instance, 'plugin_admin_url' ) ) {
				$actions['settings'] = (string) $instance->plugin_admin_url();
			} elseif ( $active && isset( Catalog::ADMIN_PAGES[ $base ] ) ) {
				$actions['open'] = add_query_arg( 'page', Catalog::ADMIN_PAGES[ $base ], admin_url( 'admin.php' ) );
			} elseif ( $active && 0 === strpos( $base, 'xt-' ) ) {
				$actions['settings'] = add_query_arg( 'page', $base, admin_url( 'admin.php' ) );
			}

			$url = isset( $ours_row['url'] ) ? (string) $ours_row['url'] : ( '' !== $org_slug ? 'https://wordpress.org/plugins/' . $org_slug . '/' : 'https://xplodedthemes.com/products/' );
			// Product info: the plugin's page on xplodedthemes.com (features, Free and Pro, pricing), on every card.
			if ( isset( $ours_row['url'] ) ) {
				$actions['info'] = add_query_arg(
					array(
						'utm_source'   => 'XplodedThemes',
						'utm_medium'   => 'Plugin',
						'utm_campaign' => 'xt-dashboard',
						'utm_content'  => 'browse-plugins',
					),
					$url
				);
			}

			$name = isset( $ours_row['name'] ) ? (string) $ours_row['name'] : ( isset( $org['name'] ) ? self::clean_name( $org['name'] ) : $base );
			if ( '' !== $file && isset( $plugins[ $file ]['Name'] ) ) {
				$name = self::clean_name( (string) $plugins[ $file ]['Name'] );
			}

			$rows[ $base ] = array(
				'slug'     => $base,
				'name'     => $name,
				'pitch'    => isset( $ours_row['pitch'] ) ? (string) $ours_row['pitch'] : ( isset( $org['pitch'] ) ? $org['pitch'] : '' ),
				'icon'     => $instance && method_exists( $instance, 'plugin_icon_url' ) ? (string) $instance->plugin_icon_url() : ( ! empty( $ours_row['icon'] ) ? (string) $ours_row['icon'] : ( isset( $org['icon'] ) ? (string) $org['icon'] : '' ) ),
				'rating'   => isset( $org['rating'] ) ? $org['rating'] : 0,
				'ratings'  => isset( $org['ratings'] ) ? $org['ratings'] : 0,
				'installs' => isset( $org['installs'] ) ? $org['installs'] : 0,
				'wporg'    => ! empty( $org ),
				'url'      => $url,
				'state'    => '' === $file ? 'available' : ( $active ? 'active' : 'installed' ),
				'network'  => $network,
				'category' => isset( $ours_row['category'] ) ? (string) $ours_row['category'] : Catalog::category( $base, $name ),
				'tier'     => $tier,
				'pro'      => isset( $ours_row['pro'] ) ? (bool) $ours_row['pro'] : true,
				'bundle'   => ! empty( $ours_row['bundle'] ),
				'version'  => '' !== $file && isset( $plugins[ $file ]['Version'] ) ? (string) $plugins[ $file ]['Version'] : '',
				'update'   => $update,
				'file'     => $file,
				'org'      => $org_slug,
				'actions'  => $actions,
			);
		}

		$rows = array_values( $rows );
		usort(
			$rows,
			function ( $a, $b ) {
				$order = array(
					'available' => 0,
					'installed' => 1,
					'active'    => 2,
				);
				return array( $order[ $a['state'] ], -$a['installs'], $a['name'] ) <=> array( $order[ $b['state'] ], -$b['installs'], $b['name'] );
			}
		);

		$available = count(
			array_filter(
				$rows,
				function ( $r ) {
					return 'available' === $r['state'];
				}
			)
		);
		set_site_transient( 'xtfw_hub_available', $available, DAY_IN_SECONDS );

		$feed = Feed::get();

		return array(
			'plugins'    => $rows,
			'available'  => $available,
			'bundlesUrl' => function_exists( 'xtfw_bundles_url' ) ? xtfw_bundles_url( 'browse-plugins' ) : 'https://xplodedthemes.com/bundles/',
			'bundleUrl'  => function_exists( 'xtfw_all_access_url' ) ? xtfw_all_access_url( 'browse-plugins' ) : 'https://xplodedthemes.com/bundles/all-access/',
			// A bundle licence already unlocks every Pro plugin: no bundle banner then.
			'bundle'     => function_exists( 'xtfw_bundle_active' ) && xtfw_bundle_active( 'browse-plugins' ),
			// When the list was last read from xplodedthemes.com (0: never, the bundled list only).
			'listTime'   => isset( $feed['time'] ) ? (int) $feed['time'] : 0,
		);
	}

	/**
	 * POST /catalog/refresh: the owner asked to check xplodedthemes.com for new XT plugins (their click
	 * is the consent, WordPress.org guideline 7). Returns the catalogue, or an error when the site
	 * could not be reached (the last list stays).
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function refresh_catalog() {

		if ( ! Feed::fetch() ) {
			return new \WP_Error( 'xtfw_catalog', __( 'xplodedthemes.com could not be reached. The list stays as it was; try again in a moment.', 'xt-framework' ), array( 'status' => 502 ) );
		}

		return rest_ensure_response( $this->catalog() );
	}

	/**
	 * POST /catalog/{install|activate|deactivate|update} `{ slug }`: run it in place (WordPress's own
	 * upgrader and plugin functions, the same capability checks as the Plugins screen) and return the
	 * catalogue with the plugin's new state. No page loads, so no admin-page nonce can go stale.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function catalog_action( $request ) {

		$action = (string) $request['action'];
		$slug   = sanitize_key( (string) $request['slug'] );
		$data   = $this->catalog();
		$row    = null;

		foreach ( $data['plugins'] as $item ) {
			if ( $item['slug'] === $slug ) {
				$row = $item;
				break;
			}
		}

		$file    = $row ? (string) $row['file'] : '';
		$allowed = false;
		if ( $row ) {
			switch ( $action ) {
				case 'install':
					$allowed = '' === $file && '' !== $row['org'] && ! empty( $row['actions']['install'] );
					break;
				case 'update':
					$allowed = ! empty( $row['actions']['update'] );
					break;
				case 'activate':
					// Capability and file, not the listed state: an `active_plugins` filter may misreport it.
					$allowed = '' !== $file && current_user_can( 'activate_plugin', $file );
					break;
				case 'deactivate':
					$allowed = '' !== $file && current_user_can( 'deactivate_plugin', $file ) && ! is_plugin_active_for_network( $file );
					break;
			}
		}

		if ( ! $allowed ) {
			return new \WP_Error( 'xtfw_catalog', __( 'That action is not available for this plugin.', 'xt-framework' ), array( 'status' => 403 ) );
		}

		// The admin-only APIs this action calls below (REST requests don't load them).
		if ( ! function_exists( 'activate_plugin' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! function_exists( 'request_filesystem_credentials' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'plugins_api' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		}
		if ( ! class_exists( 'Plugin_Upgrader', false ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		$error = '';

		// Activation hooks and upgrader skins may print; nothing of it belongs in the JSON answer.
		ob_start();

		switch ( $action ) {

			case 'install':
				$api = plugins_api(
					'plugin_information',
					array(
						'slug'   => $row['org'],
						'fields' => array( 'sections' => false ),
					)
				);
				if ( is_wp_error( $api ) ) {
					$error = $api->get_error_message();
					break;
				}
				$package  = $api->download_link;
				$skin     = new \WP_Ajax_Upgrader_Skin();
				$upgrader = new \Plugin_Upgrader( $skin );
				$result   = $upgrader->install( $package );
				$error    = self::upgrader_error( $result, $skin );
				break;

			case 'update':
				$skin     = new \WP_Ajax_Upgrader_Skin();
				$upgrader = new \Plugin_Upgrader( $skin );
				$result   = $upgrader->bulk_upgrade( array( $file ) );
				$error    = self::upgrader_error( is_array( $result ) && isset( $result[ $file ] ) ? $result[ $file ] : $result, $skin );
				if ( '' === $error && ( ! is_array( $result ) || empty( $result[ $file ] ) ) ) {
					$error = __( 'The update could not be installed.', 'xt-framework' );
				}
				wp_clean_plugins_cache();
				break;

			case 'activate':
				$result = activate_plugin( $file, '', false, false );
				if ( is_wp_error( $result ) ) {
					$error = $result->get_error_message();
				}
				break;

			case 'deactivate':
				deactivate_plugins( $file, false, false );
				break;
		}

		ob_end_clean();

		if ( '' !== $error ) {
			return new \WP_Error( 'xtfw_catalog', wp_strip_all_tags( $error ), array( 'status' => 400 ) );
		}

		// Fresh state: the plugin list and update data changed under this request.
		wp_cache_delete( 'plugins', 'plugins' );
		if ( 'update' === $action ) {
			delete_site_transient( 'xtfw_hub_wporg' );
		}

		$known = array();
		if ( 'activate' === $action ) {
			$known[ $slug ] = 'active';
		} elseif ( 'deactivate' === $action ) {
			$known[ $slug ] = 'installed';
		}

		return rest_ensure_response( $this->catalog( $known ) );
	}

	/**
	 * The upgrader's error, '' when it worked.
	 *
	 * @param mixed                  $result Upgrader result.
	 * @param \WP_Ajax_Upgrader_Skin $skin   Skin.
	 * @return string
	 */
	protected static function upgrader_error( $result, $skin ) {

		if ( is_wp_error( $result ) ) {
			return $result->get_error_message();
		}
		if ( $skin->get_errors()->has_errors() ) {
			return $skin->get_error_messages();
		}
		if ( false === $result || null === $result ) {
			global $wp_filesystem;
			if ( $wp_filesystem instanceof \WP_Filesystem_Base && is_wp_error( $wp_filesystem->errors ) && $wp_filesystem->errors->has_errors() ) {
				return $wp_filesystem->errors->get_error_message();
			}
			return __( 'WordPress could not write the plugin files. Check the file permissions or the FTP details on the Plugins screen.', 'xt-framework' );
		}

		return '';
	}
}
