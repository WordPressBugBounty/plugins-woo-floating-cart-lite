<?php
/**
 * Account, licence, What's new and affiliate programme in the admin app (3.0.0.36).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

use XTFW\Core\Services;
use XTFW\Rest\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The plugin's account pages as routes of its admin app (`#/account`, `#/whats-new`, `#/affiliate`),
 * backed by REST routes under `/xtfw/v1/{slug}/…` that call the licensing SDK (Freemius) on the
 * server. The old account, change log, affiliate and contact pages redirect to the routes; the
 * pricing, checkout and connect screens stay with the SDK, under a slim XT bar instead of the 2.x tabs.
 */
class Account {

	/**
	 * Services.
	 *
	 * @var Services
	 */
	protected $services;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( Services $services ) {
		$this->services = $services;
	}

	/**
	 * Add hooks (admin requests and REST).
	 *
	 * @return void
	 */
	public function hooks() {
		// admin_menu, not admin_init: WordPress refuses a page it does not know (menu.php) before admin_init runs.
		add_action( 'admin_menu', array( $this, 'redirect_legacy' ), PHP_INT_MAX );
		add_action( 'network_admin_menu', array( $this, 'redirect_legacy' ), PHP_INT_MAX );
		// After the SDK adds its own items (WP_FS__LOWEST_PRIORITY).
		add_action( 'admin_menu', array( $this, 'hide_menu_items' ), PHP_INT_MAX );
		add_filter( 'plugin_action_links_' . plugin_basename( $this->services->plugin()->file() ), array( $this, 'action_links' ), 200 );
	}

	// Plugin, SDK and URLs.

	/**
	 * The XTFW_Framework instance.
	 *
	 * @return object|null
	 */
	protected function core() {
		return $this->services->plugin()->core();
	}

	/**
	 * The licensing SDK instance (Freemius), or null (WordPress.org builds, the sample, tests).
	 *
	 * @return object|null
	 */
	public function fs() {

		$core = $this->core();

		if ( ! is_object( $core ) || ! method_exists( $core, 'is_freemius' ) || ! $core->is_freemius() ) {
			return null;
		}

		$fs = $core->access_manager();

		return is_object( $fs ) && method_exists( $fs, 'is_registered' ) ? $fs : null;
	}

	/**
	 * The plugin's 2.x migrations object (holds the "changelog viewed" flag), loading its class on
	 * requests where the 2.x admin did not (REST).
	 *
	 * @return object|null
	 */
	protected function migrations() {

		$core = $this->core();

		if ( ! is_object( $core ) || ! method_exists( $core, 'plugin_migrations' ) ) {
			return null;
		}

		if ( ! class_exists( 'XTFW_Migration', false ) && defined( 'XTFW_DIR_INCLUDES' ) && is_readable( XTFW_DIR_INCLUDES . '/class-migration.php' ) ) {
			require_once XTFW_DIR_INCLUDES . '/class-migration.php';
		}

		if ( ! class_exists( 'XTFW_Migration', false ) ) {
			return null;
		}

		$migrations = $core->plugin_migrations();

		return is_object( $migrations ) ? $migrations : null;
	}

	/**
	 * Call an SDK method, also a private one (the SDK keeps its account actions private to its own
	 * account page; the REST routes run them the same way, with the same capability).
	 *
	 * @param object $target Object.
	 * @param string $method Method.
	 * @param array  $args   Arguments.
	 * @param mixed  $fallback Returned when the method is missing or throws.
	 * @return mixed
	 */
	public static function call( $target, $method, array $args = array(), $fallback = null ) {

		if ( ! is_object( $target ) || ! method_exists( $target, $method ) ) {
			return $fallback;
		}

		try {
			$ref = new \ReflectionMethod( $target, $method );
			if ( PHP_VERSION_ID < 80100 && ! $ref->isPublic() ) { // Not needed since PHP 8.1, deprecated in 8.5.
				$ref->setAccessible( true );
			}
			return $ref->invokeArgs( $target, $args );
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	/**
	 * The app page URL with a route.
	 *
	 * @param string $route Route ('' for the page).
	 * @return string
	 */
	public function route_url( $route = '' ) {
		$url = add_query_arg( 'page', $this->services->plugin()->menu_slug(), admin_url( 'admin.php' ) );
		return '' !== $route ? $url . '#/' . $route : $url;
	}

	/**
	 * XplodedThemes support page (never an email address, never the SDK contact form).
	 *
	 * @param string $content utm_content.
	 * @return string
	 */
	public function support_url( $content = 'plugin-header' ) {
		return add_query_arg(
			array(
				'utm_source'   => 'XplodedThemes',
				'utm_medium'   => 'Plugin',
				'utm_campaign' => $this->services->plugin()->slug(),
				'utm_content'  => $content,
			),
			'https://xplodedthemes.com/support/'
		);
	}

	/**
	 * The customer's own account on xplodedthemes.com (My Account): subscriptions, invoices and
	 * licences are managed there, the licensing portal is embedded in it.
	 *
	 * @param string $content utm_content.
	 * @return string
	 */
	public function my_account_url( $content = 'account' ) {
		return add_query_arg(
			array(
				'utm_source'   => 'XplodedThemes',
				'utm_medium'   => 'Plugin',
				'utm_campaign' => $this->services->plugin()->slug(),
				'utm_content'  => $content,
			),
			'https://xplodedthemes.com/my-account/'
		);
	}

	/**
	 * Old admin page slugs (`page=`) => app route.
	 *
	 * @return array<string,string>
	 */
	public function legacy_pages() {

		$slug = $this->services->plugin()->slug();
		$out  = array();

		foreach ( array( 'account', '_account', 'network-account' ) as $page ) {
			$out[ $slug . '-' . $page ] = 'account';
		}
		foreach ( array( 'changelog', '_changelog' ) as $page ) {
			$out[ $slug . '-' . $page ] = 'whats-new';
		}
		foreach ( array( 'affiliation', '_affiliation' ) as $page ) {
			$out[ $slug . '-' . $page ] = 'affiliate';
		}
		foreach ( array( 'contact', '_contact' ) as $page ) {
			$out[ $slug . '-' . $page ] = 'support';
		}

		return $out;
	}

	/**
	 * Send the old account, change log, affiliate and contact pages to the app routes (support to
	 * xplodedthemes.com/support/). SDK actions (`fs_action`, forms, the network admin) stay with the SDK.
	 *
	 * @return void
	 */
	public function redirect_legacy() {

		// phpcs:disable WordPress.Security.NonceVerification -- Read-only routing; nothing changes here.
		if ( wp_doing_ajax() || is_network_admin() || empty( $_GET['page'] ) || ! is_scalar( $_GET['page'] ) || 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET' ) ) {
			return;
		}

		$page  = sanitize_key( wp_unslash( $_GET['page'] ) );
		$pages = $this->legacy_pages();

		if ( ! isset( $pages[ $page ] ) ) {
			return;
		}

		// Anything beyond the page (an SDK action, a licence hand-off after checkout) is the SDK's.
		$extra = array_diff( array_keys( $_GET ), array( 'page', 'tab' ) );
		// phpcs:enable WordPress.Security.NonceVerification
		if ( ! empty( $extra ) ) {
			return;
		}

		if ( ! current_user_can( $this->services->plugin()->capability() ) ) {
			return;
		}

		$route = $pages[ $page ];
		$url   = 'support' === $route ? $this->support_url( 'admin-support-tab' ) : $this->route_url( $route );

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The support page is on xplodedthemes.com.
		wp_redirect( $url );
		exit;
	}

	/**
	 * Hide the SDK's own submenu items (Account, Contact us, Support forum, Affiliation, Pricing,
	 * Add-ons) under the plugin and XT menus: the app header links them.
	 *
	 * @return void
	 */
	public function hide_menu_items() {

		global $submenu;

		if ( ! is_array( $submenu ) ) {
			return;
		}

		$slug = $this->services->plugin()->slug();
		$hide = array( 'account', 'contact', 'wp-support-forum', 'affiliation', 'pricing', 'addons', 'changelog', '_account', '_contact', '_affiliation', '_pricing', '_optin', 'home' );

		foreach ( $submenu as $parent => $items ) {
			foreach ( (array) $items as $i => $item ) {
				$page = isset( $item[2] ) ? (string) $item[2] : '';
				foreach ( $hide as $suffix ) {
					if ( $page === $slug . '-' . $suffix ) {
						unset( $submenu[ $parent ][ $i ] );
					}
				}
			}
		}
	}

	/**
	 * Plugin action links on the Plugins screen: the SDK's Account / Upgrade / Opt in / Support
	 * links point to the app routes and xplodedthemes.com/support/.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {

		$slug = preg_quote( $this->services->plugin()->slug(), '/' );

		foreach ( (array) $links as $key => $link ) {
			if ( ! is_string( $link ) ) {
				continue;
			}
			if ( preg_match( '/page=' . $slug . '-_?(account|network-account)\b/', $link ) ) {
				$links[ $key ] = preg_replace( '/href="[^"]*"/', 'href="' . esc_url( $this->route_url( 'account' ) ) . '"', $link );
			} elseif ( preg_match( '/page=' . $slug . '-_?(contact)\b/', $link ) ) {
				$links[ $key ] = preg_replace( '/href="[^"]*"/', 'href="' . esc_url( $this->support_url( 'plugins-action-link' ) ) . '" target="_blank" rel="noopener noreferrer"', $link );
			} elseif ( preg_match( '/page=' . $slug . '-_?(changelog)\b/', $link ) ) {
				$links[ $key ] = preg_replace( '/href="[^"]*"/', 'href="' . esc_url( $this->route_url( 'whats-new' ) ) . '"', $link );
			}
		}

		return $links;
	}

	/**
	 * What the app needs before it loads (window.xtfwAdmin.account): header badges and links.
	 *
	 * @return array
	 */
	public function bootstrap() {

		$fs   = $this->fs();
		$core = $this->core();

		$migrations = $this->migrations();
		$unread     = $migrations ? (bool) self::call( $migrations, 'has_unviewed_changelog', array(), false ) : false;
		$pricing    = $fs && self::call( $fs, 'is_pricing_page_visible', array(), false ) ? (string) self::call( $fs, 'get_upgrade_url', array(), '' ) : '';

		return array(
			'licensing'  => null !== $fs,
			'registered' => $fs ? (bool) self::call( $fs, 'is_registered', array(), false ) : false,
			'unread'     => $unread,
			'affiliate'  => $fs ? (bool) self::call( $fs, 'has_affiliate_program', array(), false ) : false,
			'supportUrl' => $this->support_url(),
			'pricingUrl' => $pricing,
			'bundleUrl'  => \XTFW\Settings\Schema::bundle_nudge_url( $pricing, $this->services->plugin()->slug() . '/header', $this->services->plugin() ),
		);
	}

	// REST.

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {

		$base       = '/' . $this->services->plugin()->slug();
		$permission = array( $this, 'permission' );

		$routes = array(
			'/account'          => array(
				array( 'GET', 'get_account' ),
			),
			'/account/billing'  => array(
				array( 'GET', 'get_billing' ),
			),
			'/account/reveal'   => array(
				array(
					'POST',
					'reveal',
					array(
						'what' => array(
							'type'     => 'string',
							'enum'     => array( 'secret', 'licence' ),
							'required' => true,
						),
					),
				),
			),
			'/account/(?P<action>sync|activate|deactivate|beta|whitelabel)' => array(
				array(
					'POST',
					'account_action',
					array(
						'key' => array( 'type' => 'string' ),
						'on'  => array( 'type' => 'boolean' ),
					),
				),
			),
			'/changelog'        => array(
				array( 'GET', 'get_changelog' ),
			),
			'/changelog/viewed' => array(
				array( 'POST', 'changelog_viewed' ),
			),
			'/affiliate'        => array(
				array( 'GET', 'get_affiliate' ),
				array(
					'POST',
					'apply_affiliate',
					array(
						'name'                         => array( 'type' => 'string' ),
						'email'                        => array( 'type' => 'string' ),
						'paypal_email'                 => array( 'type' => 'string' ),
						'domain'                       => array( 'type' => 'string' ),
						'additional_domains'           => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'promotion_methods'            => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => array( 'social_media', 'mobile_apps' ),
							),
						),
						'stats_description'            => array( 'type' => 'string' ),
						'promotion_method_description' => array( 'type' => 'string' ),
					),
				),
			),
		);

		foreach ( $routes as $route => $endpoints ) {
			$args = array();
			foreach ( $endpoints as $endpoint ) {
				$args[] = array(
					'methods'             => $endpoint[0],
					'callback'            => array( $this, $endpoint[1] ),
					'permission_callback' => $permission,
					'args'                => isset( $endpoint[2] ) ? $endpoint[2] : array(),
				);
			}
			register_rest_route( Controller::NAMESPACE_V1, $base . $route, $args );
		}
	}

	/**
	 * Permission: the plugin's capability; licence changes also need `manage_options` (the SDK's own rule).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public function permission( $request = null ) {

		if ( ! current_user_can( $this->services->plugin()->capability() ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to see this account.', 'xt-framework' ), array( 'status' => rest_authorization_required_code() ) );
		}

		$write = is_object( $request ) && method_exists( $request, 'get_method' ) && 'GET' !== $request->get_method();
		$route = is_object( $request ) && method_exists( $request, 'get_route' ) ? (string) $request->get_route() : '';

		if ( $write && false !== strpos( $route, '/account' ) && ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Only an administrator can change the licence.', 'xt-framework' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Mask a key: first 4 and last 4 characters.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function mask( $key ) {
		$key = (string) $key;
		$len = strlen( $key );
		if ( $len <= 8 ) {
			return str_repeat( '•', max( 0, $len ) );
		}
		return substr( $key, 0, 4 ) . str_repeat( '•', min( 16, $len - 8 ) ) . substr( $key, -4 );
	}

	/**
	 * Date from the SDK (`Y-m-d H:i:s`, UTC) as `Y-m-d`, '' for none.
	 *
	 * @param mixed $date Date.
	 * @return string
	 */
	protected static function day( $date ) {
		if ( empty( $date ) || ! is_string( $date ) ) {
			return '';
		}
		$time = strtotime( $date . ' UTC' );
		return false === $time ? '' : gmdate( 'Y-m-d', $time );
	}

	/**
	 * The account as the app shows it.
	 *
	 * @return array
	 */
	public function account() {

		$plugin = $this->services->plugin();
		$core   = $this->core();
		$fs     = $this->fs();
		$gate   = $this->services->gate();

		$out = array(
			'plugin'      => array(
				'name'      => $plugin->name(),
				'version'   => $plugin->version(),
				'tier'      => $gate->is_pro() ? 'pro' : 'free',
				'proCode'   => false,
				'hasPro'    => is_object( $core ) && method_exists( $core, 'has_premium_version' ) ? (bool) $core->has_premium_version() : false,
				'wporg'     => $plugin->is_wporg(),
				'framework' => defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '',
				'sdk'       => defined( 'WP_FS__SDK_VERSION' ) ? WP_FS__SDK_VERSION : '',
				'pluginId'  => '',
				'publicKey' => '',
				'network'   => is_object( $core ) && method_exists( $core, 'is_network_active' ) ? (bool) $core->is_network_active() : false,
				'multisite' => is_multisite(),
				'bundle'    => function_exists( 'xtfw_bundle_active' ) ? (bool) xtfw_bundle_active( $plugin->slug() ) : false,
			),
			'licensing'   => null !== $fs,
			'state'       => 'none',
			'user'        => null,
			'site'        => null,
			'plan'        => null,
			'licence'     => null,
			'beta'        => null,
			'whitelabel'  => null,
			'canActivate' => false,
			'affiliate'   => false,
			'urls'        => array(
				'support'   => $this->support_url( 'account' ),
				'upgrade'   => $gate->upgrade_url( 'account' ),
				'bundle'    => \XTFW\Settings\Schema::bundle_nudge_url( $gate->upgrade_url( 'account' ), $plugin->slug() . '/account', $plugin ),
				'trial'     => $gate->trial_url(),
				'connect'   => '',
				'dashboard' => $this->my_account_url( 'account-billing' ),
			),
		);

		if ( ! $fs ) {
			return $out;
		}

		$registered = (bool) self::call( $fs, 'is_registered', array(), false );
		$pending    = (bool) self::call( $fs, 'is_pending_activation', array(), false );
		$skipped    = ! $registered && (bool) self::call( $fs, 'is_anonymous', array(), false );
		$premium    = (bool) self::call( $fs, 'is_premium', array(), false );
		$white      = $registered && (bool) self::call( $fs, 'is_whitelabeled', array(), false );

		$out['state']               = $registered ? 'registered' : ( $pending ? 'pending' : ( $skipped ? 'skipped' : 'none' ) );
		$out['plugin']['proCode']   = $premium;
		$out['plugin']['pluginId']  = (string) self::call( $fs, 'get_id', array(), '' );
		$out['plugin']['publicKey'] = (string) self::call( $fs, 'get_public_key', array(), '' );
		$out['affiliate']           = (bool) self::call( $fs, 'has_affiliate_program', array(), false );
		$out['urls']['connect']     = $registered ? '' : (string) self::call( $fs, 'get_reconnect_url', array(), (string) self::call( $fs, 'get_activation_url', array(), '' ) );
		$out['urls']['upgrade']     = self::call( $fs, 'is_pricing_page_visible', array(), true ) ? $out['urls']['upgrade'] : '';

		// Pro code without a licence (or Free with a key) can take one here.
		// Only plugins with a Pro version take a key (some XT plugins are Free only).
		$out['canActivate'] = ( $out['plugin']['hasPro'] || $premium ) && ( ! $gate->is_pro() || ! is_object( self::call( $fs, '_get_license' ) ) );

		if ( ! $registered ) {
			return $out;
		}

		$user = self::call( $fs, 'get_user' );
		$site = self::call( $fs, 'get_site' );
		$plan = self::call( $fs, 'get_plan' );
		$lic  = self::call( $fs, '_get_license' );

		if ( is_object( $user ) ) {
			$name        = trim( ( isset( $user->first ) ? $user->first : '' ) . ' ' . ( isset( $user->last ) ? $user->last : '' ) );
			$out['user'] = array(
				'id'    => isset( $user->id ) ? (string) $user->id : '',
				'name'  => $white ? '' : $name,
				'email' => $white ? '' : ( isset( $user->email ) ? (string) $user->email : '' ),
			);
		}

		if ( is_object( $site ) ) {
			$out['site'] = array(
				'id'        => isset( $site->id ) ? (string) $site->id : '',
				'publicKey' => isset( $site->public_key ) ? (string) $site->public_key : '',
				'secretKey' => isset( $site->secret_key ) && '' !== (string) $site->secret_key ? self::mask( $site->secret_key ) : '',
			);
			$out['beta'] = $premium ? array( 'on' => ! empty( $site->is_beta ) ) : null;
		}

		if ( is_object( $plan ) ) {
			$out['plan'] = array(
				'name'  => isset( $plan->name ) ? (string) $plan->name : '',
				'title' => isset( $plan->title ) ? (string) $plan->title : '',
				'free'  => (bool) self::call( $plan, 'is_free', array(), false ),
				'trial' => (bool) self::call( $fs, 'is_trial', array(), false ),
			);
		}

		if ( is_object( $lic ) ) {
			$expired  = (bool) self::call( $lic, 'is_expired', array(), false );
			$lifetime = (bool) self::call( $lic, 'is_lifetime', array(), false );
			$quota    = isset( $lic->quota ) ? $lic->quota : null;

			$out['licence']    = array(
				'id'        => isset( $lic->id ) ? (string) $lic->id : '',
				'state'     => $expired ? 'expired' : ( self::call( $lic, 'is_active', array(), true ) ? 'active' : 'inactive' ),
				'expires'   => $lifetime ? '' : self::day( isset( $lic->expiration ) ? $lic->expiration : '' ),
				'lifetime'  => $lifetime,
				'cancelled' => ! empty( $lic->is_cancelled ),
				'sites'     => array(
					'used'  => (int) self::call( $lic, 'total_activations', array(), 0 ),
					'quota' => null === $quota ? null : (int) $quota,
				),
				'key'       => $white || empty( $lic->secret_key ) ? '' : self::mask( $lic->secret_key ),
			);
			$out['whitelabel'] = array( 'on' => ! empty( $lic->is_whitelabeled ) );
		}

		return $out;
	}

	/**
	 * GET /account.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_account() {
		return rest_ensure_response( $this->account() );
	}

	/**
	 * POST /account/reveal: the full site secret key or licence key (never in GET /account).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reveal( $request ) {

		$fs = $this->fs();

		if ( ! $fs || ! self::call( $fs, 'is_registered', array(), false ) ) {
			return new \WP_Error( 'xtfw_account', __( 'This site is not connected to an account.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( self::call( $fs, 'is_whitelabeled', array(), false ) ) {
			return new \WP_Error( 'xtfw_account', __( 'Sensitive information is hidden on this site.', 'xt-framework' ), array( 'status' => 403 ) );
		}

		if ( 'secret' === $request['what'] ) {
			$site = self::call( $fs, 'get_site' );
			$key  = is_object( $site ) && isset( $site->secret_key ) ? (string) $site->secret_key : '';
		} else {
			$lic = self::call( $fs, '_get_license' );
			$key = is_object( $lic ) && isset( $lic->secret_key ) ? (string) $lic->secret_key : '';
		}

		return rest_ensure_response( array( 'value' => $key ) );
	}

	/**
	 * POST /account/{action}: sync, activate ({ key }), deactivate, beta ({ on }), whitelabel ({ on }).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function account_action( $request ) {

		$fs = $this->fs();

		if ( ! $fs ) {
			return new \WP_Error( 'xtfw_account', __( 'This plugin has no licence to manage.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		$action = (string) $request['action'];
		$error  = '';

		switch ( $action ) {

			case 'activate':
				$key = trim( (string) $request['key'] );
				if ( '' === $key ) {
					return new \WP_Error( 'xtfw_account', __( 'Enter a licence key.', 'xt-framework' ), array( 'status' => 400 ) );
				}
				$result = self::call( $fs, 'activate_migrated_license', array( $key ) );
				if ( ! is_array( $result ) || empty( $result['success'] ) ) {
					$error = is_array( $result ) && ! empty( $result['error'] ) ? wp_strip_all_tags( is_string( $result['error'] ) ? $result['error'] : wp_json_encode( $result['error'] ) ) : __( 'The licence could not be activated.', 'xt-framework' );
				}
				break;

			case 'deactivate':
				if ( ! self::call( $fs, 'is_registered', array(), false ) || ! is_object( self::call( $fs, '_get_license' ) ) ) {
					$error = __( 'There is no licence on this site.', 'xt-framework' );
					break;
				}
				self::call( $fs, '_deactivate_license', array( false ) );
				break;

			case 'sync':
				if ( ! self::call( $fs, 'is_registered', array(), false ) ) {
					$error = __( 'This site is not connected to an account.', 'xt-framework' );
					break;
				}
				self::call( $fs, '_sync_license', array( false ) );
				break;

			case 'beta':
				$site = self::call( $fs, 'get_site' );
				if ( ! is_object( $site ) || ! self::call( $fs, 'is_premium', array(), false ) ) {
					$error = __( 'Beta versions are for Pro installs connected to an account.', 'xt-framework' );
					break;
				}
				$result = self::call(
					$fs,
					'api_site_call',
					array(
						'',
						'put',
						array(
							'is_beta' => (bool) $request['on'],
							'fields'  => 'is_beta',
						),
					)
				);
				if ( ! self::call( $fs, 'is_api_result_entity', array( $result ), false ) ) {
					$error = is_object( $result ) && isset( $result->error->message ) ? (string) $result->error->message : __( 'Beta updates could not be changed.', 'xt-framework' );
					break;
				}
				$site->is_beta = $result->is_beta;
				self::call( $fs, '_store_site' );
				break;

			case 'whitelabel':
				$lic  = self::call( $fs, '_get_license' );
				$site = self::call( $fs, 'get_site' );
				if ( ! is_object( $lic ) || ! is_object( $site ) ) {
					$error = __( 'There is no licence on this site.', 'xt-framework' );
					break;
				}
				$on  = (bool) $request['on'];
				$api = self::call( $fs, 'get_api_user_scope' );
				$res = is_object( $api ) ? $api->call( "/licenses/{$site->license_id}.json", 'put', array( 'is_whitelabeled' => $on ) ) : null;
				if ( ! self::call( $fs, 'is_api_result_entity', array( $res ), false ) ) {
					$error = is_object( $res ) && isset( $res->error->message ) ? (string) $res->error->message : __( 'The setting could not be changed.', 'xt-framework' );
					break;
				}
				$lic->is_whitelabeled = $res->is_whitelabeled;
				self::call( $fs, '_store_licenses' );
				self::call( $fs, '_sync_license' );
				break;
		}

		if ( '' !== $error ) {
			return new \WP_Error( 'xtfw_account', $error, array( 'status' => 400 ) );
		}

		// The SDK caches the licence per request; the next GET reads the stored state.
		return rest_ensure_response( $this->account() );
	}

	/**
	 * GET /account/billing: payments with invoice links (hidden when sensitive info is hidden).
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_billing() {

		$fs = $this->fs();

		if ( ! $fs || ! self::call( $fs, 'is_registered', array(), false ) || self::call( $fs, 'is_whitelabeled', array(), false ) ) {
			return rest_ensure_response( array( 'payments' => array() ) );
		}

		$payments = self::call( $fs, '_fetch_payments' );
		$out      = array();

		if ( is_array( $payments ) ) {
			foreach ( array_slice( $payments, 0, 24 ) as $payment ) {
				if ( ! is_object( $payment ) || empty( $payment->id ) ) {
					continue;
				}
				$out[] = array(
					'id'      => (string) $payment->id,
					'date'    => self::day( isset( $payment->created ) ? $payment->created : '' ),
					'amount'  => (string) self::call( $payment, 'formatted_gross', array(), isset( $payment->gross ) ? (string) $payment->gross : '' ),
					'refund'  => (bool) self::call( $payment, 'is_refund', array(), false ),
					'invoice' => (string) self::call( $fs, '_get_invoice_api_url', array( $payment->id ), '' ),
				);
			}
		}

		return rest_ensure_response( array( 'payments' => $out ) );
	}

	// What's new.

	/**
	 * Every changelog entry of a readme.txt: `[ { version, date, items: [ { tag, html } ] } ]`.
	 * Reads `= 1.2.0 =` and `#### V.1.2.0 - 2026-11-20` headings, `*` and `-` items, `**new**:` tags;
	 * the item text keeps `**bold**`, `` `code` `` and `[links](https://…)` as safe HTML.
	 *
	 * @param string $readme Readme text.
	 * @param int    $limit  Entries.
	 * @return array
	 */
	public static function parse_changelog( $readme, $limit = 40 ) {

		$pos = stripos( (string) $readme, '== Changelog ==' );

		if ( false === $pos ) {
			return array();
		}

		$text    = preg_replace( '/\[\/\/\]\: \# fs_.+?_only_(begin|end)/', '', substr( (string) $readme, $pos + 15 ) );
		$lines   = preg_split( '/\R/', (string) $text );
		$entries = array();
		$entry   = null;

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( preg_match( '/^==\s/', $line ) ) {
				break;
			}

			if ( preg_match( '/^(?:=\s*v?\.?\s*([\d.]+)\s*(?:-\s*(.+?))?\s*=|#{2,4}\s*v\.?\s*([\d.]+)\s*(?:-\s*(.+))?)$/i', $line, $m ) ) {
				if ( $entry ) {
					$entries[] = $entry;
					if ( count( $entries ) >= $limit ) {
						$entry = null;
						break;
					}
				}
				$entry = array(
					'version' => '' !== ( $m[1] ?? '' ) ? $m[1] : ( $m[3] ?? '' ),
					'date'    => trim( '' !== ( $m[2] ?? '' ) ? $m[2] : ( $m[4] ?? '' ) ),
					'items'   => array(),
				);
				continue;
			}

			if ( $entry && preg_match( '/^[*-]\s+(.+)$/', $line, $m ) ) {
				$item = $m[1];
				$tag  = '';
				if ( preg_match( '/^\*\*(\w+)\*\*:?\s*(.+)$/', $item, $t ) || preg_match( '/^(New|Fix|Update|Perf|Tweak|Security|Dev):\s*(.+)$/i', $item, $t ) ) {
					$tag  = strtolower( $t[1] );
					$item = $t[2];
				}
				$entry['items'][] = array(
					'tag'  => $tag,
					'html' => self::inline_markdown( $item ),
				);
			}
		}

		if ( $entry ) {
			$entries[] = $entry;
		}

		return array_values(
			array_filter(
				$entries,
				function ( $e ) {
					return ! empty( $e['items'] );
				}
			)
		);
	}

	/**
	 * `**bold**`, `` `code` `` and `[text](https://…)` to HTML; everything else escaped.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function inline_markdown( $text ) {

		$html = esc_html( (string) $text );
		$html = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $html );
		$html = preg_replace( '/\*\*(.+?)\*\*/', '<b>$1</b>', $html );
		$html = preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			function ( $m ) {
				return '<a href="' . esc_url( html_entity_decode( $m[2] ) ) . '" target="_blank" rel="noopener noreferrer">' . $m[1] . '</a>';
			},
			$html
		);

		return wp_kses(
			(string) $html,
			array(
				'b'    => array(),
				'code' => array(),
				'a'    => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
			)
		);
	}

	/**
	 * The plugin's readme.txt text ('' when missing).
	 *
	 * @return string
	 */
	protected function readme() {

		$file = $this->services->plugin()->file();
		$path = '' !== $file ? trailingslashit( dirname( $file ) ) . 'readme.txt' : '';

		if ( '' === $path || ! is_readable( $path ) ) {
			return '';
		}

		$data = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local readme.

		return is_string( $data ) ? $data : '';
	}

	/**
	 * GET /changelog.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_changelog() {

		$boot = $this->bootstrap();

		return rest_ensure_response(
			array(
				'version' => $this->services->plugin()->version(),
				'entries' => self::parse_changelog( $this->readme() ),
				'unread'  => $boot['unread'],
			)
		);
	}

	/**
	 * POST /changelog/viewed (opening the route, like opening the old Change Log tab).
	 *
	 * @return \WP_REST_Response
	 */
	public function changelog_viewed() {

		$migrations = $this->migrations();

		if ( $migrations ) {
			self::call( $migrations, 'set_changelog_viewed', array( true ) );
		}

		return rest_ensure_response( array( 'unread' => false ) );
	}

	// Affiliate programme.

	/**
	 * GET /affiliate: terms, the current application and its status.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_affiliate() {

		$fs = $this->fs();

		if ( ! $fs || ! self::call( $fs, 'has_affiliate_program', array(), false ) ) {
			return new \WP_Error( 'xtfw_affiliate', __( 'This plugin has no affiliate programme.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		if ( self::call( $fs, 'is_registered', array(), false ) ) {
			self::call( $fs, 'fetch_affiliate_and_terms' );
		} else {
			self::call( $fs, 'fetch_affiliate_terms' );
		}

		$terms     = self::call( $fs, 'get_affiliate_terms' );
		$affiliate = self::call( $fs, 'get_affiliate' );
		$data      = self::call( $fs, 'get_affiliate_application_data' );
		$user      = self::call( $fs, 'get_user' );
		$wp_user   = wp_get_current_user();

		$status = 'none';
		if ( is_object( $affiliate ) ) {
			if ( self::call( $affiliate, 'is_active', array(), false ) ) {
				$status = 'active';
			} elseif ( self::call( $affiliate, 'is_pending', array(), false ) ) {
				$status = 'pending';
			} elseif ( self::call( $affiliate, 'is_suspended', array(), false ) ) {
				$status = 'suspended';
			} elseif ( self::call( $affiliate, 'is_rejected', array(), false ) ) {
				$status = 'rejected';
			} elseif ( self::call( $affiliate, 'is_blocked', array(), false ) ) {
				$status = 'blocked';
			}
		} elseif ( is_array( $data ) && ! empty( $data['status'] ) ) {
			$status = sanitize_key( $data['status'] );
		}

		$id   = (string) self::call( $fs, 'get_id', array(), '' );
		$slug = $this->services->plugin()->slug();

		return rest_ensure_response(
			array(
				'status'      => $status,
				'terms'       => is_object( $terms ) ? array(
					'commission' => wp_strip_all_tags( (string) self::call( $terms, 'get_formatted_commission', array(), '' ) ),
					'cookieDays' => isset( $terms->cookie_days ) ? $terms->cookie_days : 30,
					'renewals'   => (bool) self::call( $terms, 'has_renewals_commission', array(), false ),
					'lifetime'   => (bool) self::call( $terms, 'has_lifetime_commission', array(), false ),
					'url'        => "https://freemius.com/plugin/{$id}/{$slug}/legal/affiliate-program/",
				) : null,
				'application' => array(
					'name'                         => is_object( $user ) ? trim( $user->first . ' ' . $user->last ) : trim( $wp_user->user_firstname . ' ' . $wp_user->user_lastname ),
					'email'                        => is_object( $user ) ? (string) $user->email : (string) $wp_user->user_email,
					'paypal_email'                 => is_object( $affiliate ) && isset( $affiliate->paypal_email ) ? (string) $affiliate->paypal_email : '',
					'domain'                       => is_object( $affiliate ) && ! empty( $affiliate->domain ) ? (string) $affiliate->domain : (string) wp_parse_url( home_url(), PHP_URL_HOST ),
					'additional_domains'           => is_array( $data ) && ! empty( $data['additional_domains'] ) ? array_values( (array) $data['additional_domains'] ) : array(),
					'promotion_methods'            => is_array( $data ) && ! empty( $data['promotion_methods'] ) ? array_values( array_filter( explode( ',', (string) $data['promotion_methods'] ) ) ) : array(),
					'stats_description'            => is_array( $data ) && isset( $data['stats_description'] ) ? (string) $data['stats_description'] : '',
					'promotion_method_description' => is_array( $data ) && isset( $data['promotion_method_description'] ) ? (string) $data['promotion_method_description'] : '',
				),
				'registered'  => (bool) self::call( $fs, 'is_registered', array(), false ),
				'loginUrl'    => 'https://users.freemius.com/login',
			)
		);
	}

	/**
	 * POST /affiliate: apply to the affiliate programme (the SDK's own request, run here).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply_affiliate( $request ) {

		$fs = $this->fs();

		if ( ! $fs || ! self::call( $fs, 'has_affiliate_program', array(), false ) ) {
			return new \WP_Error( 'xtfw_affiliate', __( 'This plugin has no affiliate programme.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		$affiliate = array(
			'name'                         => sanitize_text_field( (string) $request['name'] ),
			'paypal_email'                 => sanitize_email( (string) $request['paypal_email'] ),
			'domain'                       => sanitize_text_field( (string) $request['domain'] ),
			'stats_description'            => sanitize_textarea_field( (string) $request['stats_description'] ),
			'promotion_method_description' => sanitize_textarea_field( (string) $request['promotion_method_description'] ),
		);

		if ( '' === $affiliate['paypal_email'] || '' === $affiliate['domain'] || '' === $affiliate['promotion_method_description'] ) {
			return new \WP_Error( 'xtfw_affiliate', __( 'Fill in your PayPal email, your site and how you will promote us.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		$domains = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $request['additional_domains'] ) ) ) );
		if ( $domains ) {
			$affiliate['additional_domains'] = $domains;
		}
		$methods = array_values( array_intersect( (array) $request['promotion_methods'], array( 'social_media', 'mobile_apps' ) ) );
		if ( $methods ) {
			$affiliate['promotion_methods'] = implode( ',', $methods );
		}

		if ( ! self::call( $fs, 'is_registered', array(), false ) ) {
			$email = sanitize_email( (string) $request['email'] );
			if ( ! is_email( $email ) ) {
				return new \WP_Error( 'xtfw_affiliate', __( 'Enter a valid email address.', 'xt-framework' ), array( 'status' => 400 ) );
			}
			// Connect the site without usage tracking (the SDK does the same for affiliate applications).
			$next = self::call( $fs, 'opt_in', array( $email, false, false, false, false, false, true ) );
			if ( is_object( $next ) && isset( $next->error ) ) {
				return new \WP_Error( 'xtfw_affiliate', isset( $next->error->message ) ? (string) $next->error->message : __( 'The site could not be connected.', 'xt-framework' ), array( 'status' => 400 ) );
			}
			if ( self::call( $fs, 'is_pending_activation', array(), false ) ) {
				return new \WP_Error( 'xtfw_affiliate', __( 'Check your inbox and click the activation link, then send the application again.', 'xt-framework' ), array( 'status' => 400 ) );
			}
		}

		self::call( $fs, 'fetch_affiliate_terms' );
		$terms = self::call( $fs, 'get_affiliate_terms' );
		$api   = self::call( $fs, 'get_api_user_scope' );
		$pid   = self::call( $fs, 'get_plugin_id_for_affiliate_terms' );

		if ( ! is_object( $terms ) || ! is_object( $api ) || empty( $pid ) ) {
			return new \WP_Error( 'xtfw_affiliate', __( 'The affiliate programme could not be reached. Try again in a minute.', 'xt-framework' ), array( 'status' => 502 ) );
		}

		$result = $api->call( "/plugins/{$pid}/aff/{$terms->id}/affiliates.json", 'post', $affiliate );

		if ( self::call( $fs, 'is_api_error', array( $result ), false ) ) {
			return new \WP_Error( 'xtfw_affiliate', is_object( $result ) && isset( $result->error->message ) ? (string) $result->error->message : __( 'The application could not be sent.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		$storage = array(
			'status'                       => 'pending',
			'stats_description'            => $affiliate['stats_description'],
			'promotion_method_description' => $affiliate['promotion_method_description'],
		);
		foreach ( array( 'promotion_methods', 'domain', 'additional_domains' ) as $key ) {
			if ( ! empty( $affiliate[ $key ] ) ) {
				$storage[ $key ] = $affiliate[ $key ];
			}
		}
		$store = self::call( $fs, 'get_storage' );
		if ( ! is_object( $store ) ) {
			$prop = new \ReflectionProperty( $fs, '_storage' );
			if ( PHP_VERSION_ID < 80100 ) {
				$prop->setAccessible( true );
			}
			$store = $prop->getValue( $fs );
		}
		if ( is_object( $store ) ) {
			$store->affiliate_application_data = $storage;
		}
		$api->purge_cache( 'affiliate.json' );

		return $this->get_affiliate();
	}
}
