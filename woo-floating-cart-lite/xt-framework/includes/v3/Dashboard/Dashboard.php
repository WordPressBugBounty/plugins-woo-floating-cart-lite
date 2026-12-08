<?php
/**
 * XT dashboard data.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

use XTFW\Announcements\Announcements;
use XTFW\Core\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Framework-level REST for the XT dashboard: every XT plugin on the site (2.x and v3), the framework
 * copy that runs, licences, updates, status checks and notices, plus "Export all XT settings".
 *
 * Routes (namespace `xtfw/v1`, capability `manage_options` or `manage_woocommerce`):
 * `GET /dashboard`, `POST /dashboard/export`, `GET /notices`, `POST /notices/{id}/dismiss`, `POST /notices/{id}/snooze`.
 */
class Dashboard {

	const DISMISSED_META = 'xtfw_dismissed_notices';

	/**
	 * Plugin instances (XTFW_Framework objects or stand-ins), null = XTFW_Framework::instances().
	 *
	 * @var array|null
	 */
	protected $instances;

	/**
	 * Constructor.
	 *
	 * @param array|null $instances Instances (tests).
	 */
	public function __construct( $instances = null ) {
		$this->instances = $instances;
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes() {

		$permission = array( $this, 'permission' );

		register_rest_route(
			'xtfw/v1',
			'/dashboard',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_dashboard' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/dashboard/overview',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_overview' ),
				'permission_callback' => $permission,
				'args'                => array(
					'days' => array(
						'type'    => 'integer',
						'enum'    => Overview::PERIODS,
						'default' => 30,
					),
				),
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/dashboard/export',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'export' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/notices',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'get_notices' ),
				'permission_callback' => $permission,
			)
		);

		register_rest_route(
			'xtfw/v1',
			'/notices/(?P<id>[A-Za-z0-9_.:-]+)/dismiss',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'dismiss' ),
				'permission_callback' => $permission,
			)
		);

		Announcements::register_routes( $permission );

		// System status, Browse plugins and the framework's What's new (dashboard routes, 3.0.0.36).
		( new Hub() )->register_routes( $permission );
	}

	/**
	 * Permission.
	 *
	 * @return bool|\WP_Error
	 */
	public function permission() {

		if ( current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce capability.
			return true;
		}

		return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to see the XT dashboard.', 'xt-framework' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * XT plugin instances.
	 *
	 * @return array
	 */
	public function instances() {

		if ( null !== $this->instances ) {
			return $this->instances;
		}

		if ( ! class_exists( 'XTFW_Framework', false ) ) {
			return array();
		}

		return array_filter( (array) \XTFW_Framework::instances(), 'is_object' );
	}

	/**
	 * Call a method of a duck-typed object, guarded.
	 *
	 * @param object $target   Object.
	 * @param string $method   Method.
	 * @param mixed  $fallback Fallback.
	 * @param array  $args     Arguments.
	 * @return mixed
	 */
	protected static function call( $target, $method, $fallback = null, array $args = array() ) {

		if ( ! is_object( $target ) || ! method_exists( $target, $method ) ) {
			return $fallback;
		}

		try {
			return call_user_func_array( array( $target, $method ), $args );
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	/**
	 * The framework copy in use: `{ version, path, plugin }` (path relative to the plugins folder;
	 * plugin = basename of the plugin that bundles it).
	 *
	 * @return array
	 */
	public static function framework_info() {

		global $xtfw_active_plugins;

		$dir    = defined( 'XTFW_DIR' ) ? wp_normalize_path( XTFW_DIR ) : '';
		$root   = '' !== $dir ? trailingslashit( wp_normalize_path( dirname( $dir, 2 ) ) ) : ''; // <plugins>/<plugin>/xt-framework
		$path   = '' !== $root && 0 === strpos( $dir, $root ) ? substr( $dir, strlen( $root ) ) : $dir;
		$plugin = '';

		if ( is_object( $xtfw_active_plugins ) && isset( $xtfw_active_plugins->plugins ) && is_array( $xtfw_active_plugins->plugins ) && isset( $xtfw_active_plugins->plugins[ $path ] ) ) {
			$plugin = (string) $xtfw_active_plugins->plugins[ $path ]->plugin_path;
		} elseif ( is_object( $xtfw_active_plugins ) && isset( $xtfw_active_plugins->newest->plugin_path ) ) {
			$plugin = (string) $xtfw_active_plugins->newest->plugin_path;
		}

		return array(
			'version' => defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '',
			'path'    => $path,
			'plugin'  => $plugin,
		);
	}

	/**
	 * Licence of a plugin from its access manager (Freemius), guarded against missing methods.
	 *
	 * @param object $instance XTFW_Framework instance.
	 * @return array{state:string,expires:string|null}
	 */
	public static function licence( $instance ) {

		$manager = self::call( $instance, 'access_manager' );
		$free    = array(
			'state'   => 'free',
			'expires' => null,
		);

		if ( ! is_object( $manager ) ) {
			return $free;
		}

		$license = self::call( $manager, '_get_license' );
		$expires = is_object( $license ) && ! empty( $license->expiration ) ? (string) $license->expiration : null;

		// Before "active": an expired licence can still run Pro code, but updates and support stopped,
		// so the dashboard must not show it as active (with a past date) in green.
		if ( is_object( $license ) && ( self::call( $license, 'is_expired', false ) || ( $expires && strtotime( $expires ) < time() ) ) ) {
			return array(
				'state'   => 'expired',
				'expires' => $expires,
			);
		}

		if ( self::call( $manager, 'can_use_premium_code', false ) ) {
			return array(
				'state'   => 'active',
				'expires' => $expires,
			);
		}

		if ( self::call( $manager, 'is_premium', false ) ) {
			return array(
				'state'   => 'none',
				'expires' => null,
			);
		}

		return $free;
	}

	/**
	 * One plugin row.
	 *
	 * @param object $instance XTFW_Framework instance.
	 * @param object $updates  update_plugins site transient.
	 * @return array
	 */
	public static function plugin_row( $instance, $updates = null ) {

		$file     = (string) self::call( $instance, 'plugin_file', '' );
		$basename = '' !== $file && function_exists( 'plugin_basename' ) ? plugin_basename( $file ) : '';
		$update   = null;

		if ( is_object( $updates ) && isset( $updates->response ) && is_array( $updates->response ) && isset( $updates->response[ $basename ] ) ) {
			$info   = $updates->response[ $basename ];
			$update = array( 'version' => is_object( $info ) && isset( $info->new_version ) ? (string) $info->new_version : '' );
		}

		$v3      = (bool) self::call( $instance, 'v3' );
		$gate    = self::call( $instance, 'gate' );
		$licence = self::licence( $instance );
		$manager = self::call( $instance, 'access_manager' );
		$slug    = (string) self::call( $instance, 'plugin_slug', '' );
		$url     = (string) self::call( $instance, 'plugin_admin_url', admin_url( 'admin.php?page=' . $slug ) );
		$reports = $v3 ? self::has_reports( $slug ) : false;

		return array(
			'slug'              => $slug,
			'basename'          => $basename,
			'name'              => (string) self::call( $instance, 'plugin_name', $slug ),
			'version'           => (string) self::call( $instance, 'plugin_version', '' ),
			'framework_version' => (string) self::call( $instance, 'plugin_framework_version', '' ),
			'v3'                => $v3,
			'tier'              => is_object( $gate ) && self::call( $gate, 'is_pro', false ) ? 'pro' : 'free',
			'licence'           => $licence,
			'update'            => $update,
			'paused'            => false === self::call( $instance, 'framework_requirement_met', true ),
			// A v3 plugin page may open on another route (schema `admin.home`): Settings and Get started go to Settings.
			'settingsUrl'       => $v3 && '' !== $url && false === strpos( $url, '#' ) ? $url . '#/settings' : $url,
			// Framework 3 plugins show the account in their app (`#/account`, 3.0.0.36).
			'accountUrl'        => $v3 && '' !== $url && false === strpos( $url, '#' ) ? $url . '#/account' : ( is_object( $manager ) ? (string) self::call( $manager, 'get_account_url', '' ) : '' ),
			'checklist'         => $v3 ? self::checklist( $slug ) : null,
			'icon'              => (string) self::call( $instance, 'plugin_icon_url', '' ),
			'insightsUrl'       => $reports && '' !== $url && false === strpos( $url, '#' ) ? $url . '#/insights' : '',
			// Server-side only (readme for What's new); removed from the REST payload.
			'file'              => $file,
		);
	}

	/**
	 * Does a v3 plugin declare reports (an Insights screen).
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	public static function has_reports( $slug ) {

		$services = '' !== $slug ? Framework::services( $slug ) : null;

		if ( ! $services ) {
			return false;
		}

		try {
			return (bool) $services->schema()->reports();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * "Get started" summary of a v3 plugin for the current user: `{ done, total, dismissed }`,
	 * null when the plugin declares no checklist.
	 *
	 * @param string $slug Plugin slug.
	 * @return array{done:int,total:int,dismissed:bool}|null
	 */
	public static function checklist( $slug ) {

		$services = '' !== $slug ? Framework::services( $slug ) : null;

		if ( ! $services ) {
			return null;
		}

		try {
			return $services->checklist()->summary();
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Built-in notices for the rows: paused plugins, updates, expired licences.
	 *
	 * @param array[] $rows Plugin rows.
	 * @param int     $now  Time (tests).
	 * @return array[]
	 */
	public static function row_notices( array $rows, $now = 0 ) {

		$out = array();
		$now = $now ? (int) $now : time();

		foreach ( $rows as $row ) {

			if ( $row['paused'] ) {
				$out[] = array(
					'id'          => 'paused-' . $row['slug'],
					'plugin'      => $row['slug'],
					'level'       => 'error',
					/* translators: %s: plugin name. */
					'message'     => sprintf( __( '%s needs a newer XT Framework: update your other XT plugins.', 'xt-framework' ), $row['name'] ),
					'dismissible' => false,
				);
			}

			if ( $row['update'] && '' !== $row['update']['version'] ) {
				$out[] = array(
					'id'          => 'update-' . $row['slug'] . '-' . $row['update']['version'],
					'plugin'      => $row['slug'],
					'level'       => 'info',
					'kind'        => 'update',
					/* translators: 1: plugin name, 2: version. */
					'message'     => sprintf( __( '%1$s %2$s is available.', 'xt-framework' ), $row['name'], $row['update']['version'] ),
					'dismissible' => true,
					'action'      => array(
						'label' => __( 'Update now', 'xt-framework' ),
						'url'   => function_exists( 'is_multisite' ) && is_multisite() ? network_admin_url( 'update-core.php' ) : admin_url( 'update-core.php' ),
					),
				);
			}

			if ( 'pro' === $row['tier'] && 'none' === $row['licence']['state'] ) {
				$out[] = array(
					'id'          => 'nolicence-' . $row['slug'],
					'plugin'      => $row['slug'],
					'level'       => 'warning',
					'kind'        => 'licence',
					/* translators: %s: plugin name. */
					'message'     => sprintf( __( '%s Pro has no licence yet: activate it to get updates and support.', 'xt-framework' ), $row['name'] ),
					'dismissible' => true,
					'action'      => '' !== $row['accountUrl'] ? array(
						'label' => __( 'Activate licence', 'xt-framework' ),
						'url'   => $row['accountUrl'],
					) : null,
				);
			}

			if ( 'active' === $row['licence']['state'] && ! empty( $row['licence']['expires'] ) ) {
				$left = (int) floor( ( strtotime( (string) $row['licence']['expires'] ) - $now ) / DAY_IN_SECONDS );
				if ( $left >= 0 && $left <= 30 ) {
					$out[] = array(
						'id'          => 'expiring-' . $row['slug'] . '-' . substr( (string) $row['licence']['expires'], 0, 10 ),
						'plugin'      => $row['slug'],
						'level'       => 'warning',
						'kind'        => 'licence',
						'message'     => sprintf(
							/* translators: 1: plugin name, 2: number of days. */
							_n( 'Your %1$s licence ends in %2$d day.', 'Your %1$s licence ends in %2$d days.', $left, 'xt-framework' ),
							$row['name'],
							$left
						),
						'dismissible' => true,
						'action'      => '' !== $row['accountUrl'] ? array(
							'label' => __( 'Renew licence', 'xt-framework' ),
							'url'   => $row['accountUrl'],
						) : null,
					);
				}
			}

			$list = $row['checklist'];
			if ( is_array( $list ) && empty( $list['dismissed'] ) && (int) $list['total'] > 0 && (int) $list['done'] < (int) $list['total'] && '' !== $row['settingsUrl'] ) {
				$out[] = array(
					'id'          => 'setup-' . $row['slug'],
					'plugin'      => $row['slug'],
					'level'       => 'info',
					'kind'        => 'setup',
					'message'     => sprintf(
						/* translators: 1: plugin name, 2: steps done, 3: steps in all. */
						__( 'Finish setting up %1$s: %2$d of %3$d steps done.', 'xt-framework' ),
						$row['name'],
						(int) $list['done'],
						(int) $list['total']
					),
					'dismissible' => true,
					'action'      => array(
						'label' => __( 'Continue setup', 'xt-framework' ),
						'url'   => $row['settingsUrl'],
					),
				);
			}

			if ( 'expired' === $row['licence']['state'] ) {
				$out[] = array(
					'id'          => 'licence-' . $row['slug'],
					'plugin'      => $row['slug'],
					'level'       => 'warning',
					'kind'        => 'licence',
					/* translators: %s: plugin name. */
					'message'     => sprintf( __( 'Your %s licence has expired: renew it to keep updates and support.', 'xt-framework' ), $row['name'] ),
					'dismissible' => true,
					'action'      => '' !== $row['accountUrl'] ? array(
						'label' => __( 'Renew licence', 'xt-framework' ),
						'url'   => $row['accountUrl'],
					) : null,
				);
			}
		}

		return $out;
	}

	/**
	 * Dismissed notice ids of the current user: id => time.
	 *
	 * @return array
	 */
	public static function dismissed() {
		$list = get_user_meta( get_current_user_id(), self::DISMISSED_META, true );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Notices for the current user (without dismissed ones).
	 *
	 * @param array[] $rows Plugin rows.
	 * @return array[]
	 */
	public static function notices( array $rows ) {

		/**
		 * Notices on the XT dashboard.
		 *
		 * @param array[] $notices `{ id, plugin, level: info|warning|error|success, message, dismissible }`.
		 * @param array[] $rows    Plugin rows.
		 */
		$notices   = (array) apply_filters( 'xtfw_dashboard_notices', array_merge( self::row_notices( $rows ), self::zero_notices( $rows ) ), $rows );
		$dismissed = self::dismissed();
		$out       = array();

		foreach ( $notices as $notice ) {
			if ( ! is_array( $notice ) || empty( $notice['id'] ) ) {
				continue;
			}
			$notice = array_merge(
				array(
					'plugin'      => '',
					'level'       => 'info',
					'message'     => '',
					'dismissible' => true,
				),
				$notice
			);
			if ( $notice['dismissible'] && isset( $dismissed[ $notice['id'] ] ) ) {
				continue;
			}
			$out[] = $notice;
		}

		return $out;
	}

	/**
	 * Status checks of every v3 plugin, each with its plugin slug.
	 *
	 * @return array[]
	 */
	public static function status() {

		$out = array();

		foreach ( Framework::services() as $slug => $services ) {
			foreach ( $services->status()->checks() as $check ) {
				$out[] = array_merge( $check, array( 'plugin' => $slug ) );
			}
		}

		return $out;
	}

	/**
	 * Plugin rows of every instance.
	 *
	 * @return array[]
	 */
	public function rows() {

		$updates = function_exists( 'get_site_transient' ) ? get_site_transient( 'update_plugins' ) : null;
		$rows    = array();

		foreach ( $this->instances() as $instance ) {
			$rows[] = self::plugin_row( $instance, $updates );
		}

		return $rows;
	}

	/**
	 * The dashboard payload.
	 *
	 * @return array
	 */
	public function payload() {

		$rows   = $this->rows();
		$bundle = function_exists( 'xtfw_bundle_active' ) && xtfw_bundle_active( 'dashboard' );

		return array(
			'framework'       => self::framework_info(),
			'plugins'         => array_map(
				function ( $row ) {
					unset( $row['file'] );
					return $row;
				},
				$rows
			),
			'status'          => self::status(),
			'notices'         => self::notices( $rows ),
			'recommendations' => Catalog::recommendations( $rows, self::dismissed(), $bundle, function_exists( 'xtfw_bundle_url' ) ? xtfw_bundle_url( 'dashboard' ) : 'https://xplodedthemes.com/pricing/' ),
			'news'            => Catalog::whats_new_for( $rows ),
			'announcements'   => Announcements::for_dashboard( $rows, $this->instances() ),
		);
	}

	/**
	 * "Found nothing" notices: searches (Live Search) and filter combinations (Product Filters)
	 * without results in the last 30 days, when the plugin's unlocked Insights show them.
	 *
	 * @param array[] $rows Plugin rows.
	 * @return array[]
	 */
	public static function zero_notices( array $rows ) {

		$texts = array(
			/* translators: %d: number of searches. */
			'xt-live-search'     => array( _n_noop( '%d search found nothing in the last 30 days. See what shoppers looked for, then add those words to products.', '%d searches found nothing in the last 30 days. See what shoppers looked for, then add those words to products.', 'xt-framework' ), __( 'See searches', 'xt-framework' ) ),
			/* translators: %d: number of filter combinations. */
			'xt-product-filters' => array( _n_noop( '%d filter combination led to no products in the last 30 days.', '%d filter combinations led to no products in the last 30 days.', 'xt-framework' ), __( 'See filters', 'xt-framework' ) ),
		);
		$ranges = Overview::ranges( 30 );
		$week   = gmdate( 'o-W' );
		$out    = array();

		foreach ( $rows as $row ) {
			$slug     = (string) $row['slug'];
			$services = isset( $texts[ $slug ] ) ? Framework::services( $slug ) : null;
			if ( ! $services || '' === ( $row['insightsUrl'] ?? '' ) ) {
				continue;
			}
			try {
				$reports = $services->reports();
				$visible = Overview::visible_events(
					$services->schema()->reports(),
					function ( $report ) use ( $reports ) {
						return $reports->is_locked( $report );
					}
				);
				if ( ! in_array( 'zero', $visible, true ) ) {
					continue;
				}
				$count = (int) Overview::sum( Overview::rows( $slug, array( 'zero' ), $ranges['from'], $ranges['to'] ), array( 'zero' ), 'count', $ranges['from'], $ranges['to'] )['total'];
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( $count < 1 ) {
				continue;
			}
			$out[] = array(
				// Dismissed for the week: a new week with new misses asks again.
				'id'          => 'zero-' . $slug . '-' . $week,
				'plugin'      => $slug,
				'level'       => 'info',
				'kind'        => 'zero',
				'message'     => sprintf( translate_nooped_plural( $texts[ $slug ][0], $count, 'xt-framework' ), $count ),
				'dismissible' => true,
				'action'      => array(
					'label' => $texts[ $slug ][1],
					'url'   => $row['insightsUrl'],
				),
			);
		}

		return $out;
	}

	/**
	 * GET /dashboard/overview?days=7|30|90.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_overview( $request ) {

		// Each plugin's reports only for users who may open that plugin's settings.
		$rows = array_values(
			array_filter(
				$this->rows(),
				function ( $row ) {
					return self::user_can_manage( isset( $row['slug'] ) ? (string) $row['slug'] : '' );
				}
			)
		);

		return rest_ensure_response( Overview::build( $rows, Overview::period( $request->get_param( 'days' ) ) ) );
	}

	/**
	 * May the current user read and change this plugin's settings: the plugin's own settings
	 * capability for Framework 3 plugins, manage_options for the others.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	public static function user_can_manage( $slug ) {

		$services = '' !== (string) $slug ? Framework::services( (string) $slug ) : null;
		$cap      = $services ? $services->plugin()->capability() : 'manage_options';

		return current_user_can( $cap ); // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- The plugin's settings capability.
	}

	/**
	 * GET /dashboard.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_dashboard() {
		return rest_ensure_response( $this->payload() );
	}

	/**
	 * GET /notices.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_notices() {
		return rest_ensure_response( array( 'notices' => self::notices( $this->rows() ) ) );
	}

	/**
	 * POST /notices/{id}/dismiss.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function dismiss( $request ) {

		$id   = (string) $request->get_param( 'id' );
		$list = self::dismissed();

		$list[ $id ] = time();

		// Keep the newest 200.
		arsort( $list );
		$list = array_slice( $list, 0, 200, true );

		update_user_meta( get_current_user_id(), self::DISMISSED_META, $list );

		return rest_ensure_response(
			array(
				'id'        => $id,
				'dismissed' => true,
			)
		);
	}

	/**
	 * Options a 2.x plugin keeps (read-only dump for support): `{prefix}` and `{prefix}_*`, without
	 * licence data and transients.
	 *
	 * @param string $prefix Plugin prefix.
	 * @return array name => value
	 */
	public static function legacy_options( $prefix ) {

		global $wpdb;

		if ( '' === (string) $prefix || ! is_object( $wpdb ) ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off support export.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s OR option_name LIKE %s", $prefix, $wpdb->esc_like( $prefix . '_' ) . '%' ) );
		$out   = array();

		foreach ( (array) $names as $name ) {
			if ( preg_match( '/licen[cs]e|_transient|fs_|secret|token|api_key|password/i', $name ) ) {
				continue;
			}
			$out[ $name ] = get_option( $name );
		}

		ksort( $out );

		return $out;
	}

	/**
	 * POST /dashboard/export: every v3 plugin's settings export, and the 2.x plugins' options (read-only, for support).
	 *
	 * @return \WP_REST_Response
	 */
	public function export() {

		$plugins = array();
		$legacy  = array();

		foreach ( $this->instances() as $instance ) {

			$slug     = (string) self::call( $instance, 'plugin_slug', '' );
			$services = Framework::services( $slug );

			// Only the plugins whose settings this user may manage.
			if ( ! self::user_can_manage( $slug ) ) {
				continue;
			}

			if ( $services ) {
				$plugins[ $slug ] = $services->transfer()->export();
			} else {
				$legacy[ $slug ] = array(
					'version' => (string) self::call( $instance, 'plugin_version', '' ),
					'options' => (object) array_merge(
						self::legacy_options( (string) self::call( $instance, 'plugin_prefix', '' ) ),
						self::legacy_options( (string) self::call( $instance, 'plugin_short_prefix', '' ) )
					),
				);
			}
		}

		return rest_ensure_response(
			array(
				'type'      => 'xtfw-export-all',
				'exported'  => gmdate( 'c' ),
				'site'      => home_url( '/' ),
				'framework' => self::framework_info(),
				'plugins'   => (object) $plugins,
				'legacy'    => (object) $legacy,
			)
		);
	}
}
