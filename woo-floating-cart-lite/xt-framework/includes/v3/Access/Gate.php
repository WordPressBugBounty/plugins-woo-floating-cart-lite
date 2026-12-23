<?php
/**
 * Free/Pro gate over the plugin's licensing service.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Access;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wraps the plugin's access manager (Freemius, or the local licence manager). Safe without one:
 * a plugin with no licensing service is Free.
 */
class Gate {

	/**
	 * Access manager (Freemius instance, XTFW_Access_Manager, XTFW_Package_Scope) or null.
	 *
	 * @var object|callable|null
	 */
	protected $access_manager;

	/**
	 * Plugin prefix (passed to the filters).
	 *
	 * @var string
	 */
	protected $prefix;

	/**
	 * Per-request cache of is_pro().
	 *
	 * @var bool|null
	 */
	protected $is_pro;

	/**
	 * Free-only build (WordPress.org): the gate always answers Free, whatever the licence says.
	 *
	 * @var bool|callable
	 */
	protected $free_only;

	/**
	 * Constructor.
	 *
	 * @param object|callable|null $access_manager Access manager, or a callable returning it (resolved on first use).
	 * @param string               $prefix         Plugin prefix.
	 * @param bool|callable        $free_only      True (or a callable returning true) for a WordPress.org build: no
	 *                                             licence ever turns anything on in it, because the Pro version is a
	 *                                             separate plugin.
	 */
	public function __construct( $access_manager = null, $prefix = '', $free_only = false ) {
		$this->access_manager = $access_manager;
		$this->prefix         = (string) $prefix;
		$this->free_only      = $free_only;
	}

	/**
	 * The error for a Pro item used without the licence, or null in a free build. The messages live in
	 * the framework's Pro-only licence folder (Pro_Locks), which free and WordPress.org builds do not
	 * contain, and free builds hold no Pro item to lock anyway (Schema::merge_pro()).
	 *
	 * @param string $kind report|email|action.
	 * @return \WP_Error|null
	 */
	public static function lock_error( $kind ) {

		if ( ! class_exists( __NAMESPACE__ . '\\Pro_Locks', false ) ) {
			$files = array( dirname( __DIR__, 3 ) . '/includes/license/class-pro-locks.php' );
			// The running copy can come from a free build (newest version wins): use a Pro plugin's own copy.
			if ( class_exists( 'XTFW_Framework', false ) && is_callable( array( 'XTFW_Framework', 'instances' ) ) ) {
				foreach ( (array) \XTFW_Framework::instances() as $instance ) {
					if ( is_object( $instance ) && method_exists( $instance, 'plugin_framework_dir' ) ) {
						$files[] = $instance->plugin_framework_dir() . '/includes/license/class-pro-locks.php';
					}
				}
			}
			$found = '';
			foreach ( $files as $file ) {
				if ( is_readable( $file ) ) {
					$found = $file;
					break;
				}
			}
			if ( '' === $found ) {
				return null;
			}
			require_once $found;
		}

		return Pro_Locks::error( (string) $kind );
	}

	/**
	 * Is this a free-only (WordPress.org) build.
	 *
	 * @return bool
	 */
	public function is_free_only() {

		if ( is_callable( $this->free_only ) ) {
			$this->free_only = (bool) call_user_func( $this->free_only );
		}

		return (bool) $this->free_only;
	}

	/**
	 * The access manager, resolved lazily.
	 *
	 * @return object|null
	 */
	protected function manager() {

		if ( is_callable( $this->access_manager ) && ! is_object( $this->access_manager ) ) {
			$this->access_manager = call_user_func( $this->access_manager );
		} elseif ( $this->access_manager instanceof \Closure ) {
			$this->access_manager = call_user_func( $this->access_manager );
		}

		return is_object( $this->access_manager ) ? $this->access_manager : null;
	}

	/**
	 * Call a method on the access manager when it has it.
	 *
	 * @param string $method  Method name.
	 * @param array  $args    Arguments.
	 * @param mixed  $fallback Value when the manager or the method is missing, or it throws.
	 * @return mixed
	 */
	protected function call( $method, array $args = array(), $fallback = null ) {

		$manager = $this->manager();

		if ( ! $manager || ! method_exists( $manager, $method ) ) {
			return $fallback;
		}

		try {
			return call_user_func_array( array( $manager, $method ), $args );
		} catch ( \Throwable $e ) {
			return $fallback;
		}
	}

	/**
	 * Can the site use the premium code (licensed, or in a trial).
	 *
	 * @return bool
	 */
	public function is_pro() {

		if ( null === $this->is_pro ) {

			// A WordPress.org build has no Pro code and nothing to unlock: it is always Free.
			if ( $this->is_free_only() ) {
				$this->is_pro = false;
				return false;
			}

			$is_pro = (bool) $this->call( 'can_use_premium_code', array(), false );

			/**
			 * Filter the licence state of a plugin (tests, staging).
			 *
			 * @param bool   $is_pro Pro is active.
			 * @param string $prefix Plugin prefix.
			 */
			$this->is_pro = (bool) apply_filters( 'xtfw_gate_is_pro', $is_pro, $this->prefix );
		}

		return $this->is_pro;
	}

	/**
	 * Forget the cached licence state (after an activation, and in tests).
	 *
	 * @return void
	 */
	public function flush() {
		$this->is_pro = null;
	}

	/**
	 * The plugin tier for the admin app.
	 *
	 * @return string free|pro
	 */
	public function tier() {
		return $this->is_pro() ? 'pro' : 'free';
	}

	/**
	 * Can a feature be used. Every Pro feature needs the licence; the filter lets a plugin refine it.
	 *
	 * @param string $feature Feature id.
	 * @return bool
	 */
	public function can( $feature ) {
		return (bool) apply_filters( 'xtfw_gate_can', $this->is_pro(), $feature, $this->prefix );
	}

	/**
	 * Upgrade URL with the place it was opened from.
	 *
	 * @param string $context Where the link is shown (utm_content).
	 * @return string Empty when the plugin has no licensing service.
	 */
	public function upgrade_url( $context = '' ) {

		$url = (string) $this->call( 'get_upgrade_url', array(), '' );

		if ( '' !== $url && '' !== $context ) {
			$url = add_query_arg(
				array(
					'utm_source'  => 'wp-admin',
					'utm_medium'  => 'xtfw',
					'utm_content' => rawurlencode( $context ),
				),
				$url
			);
		}

		return $url;
	}

	/**
	 * Does the plugin offer a trial the site can still start.
	 *
	 * @return bool
	 */
	public function has_trial() {

		if ( $this->is_pro() ) {
			return false;
		}

		$has_plan = (bool) $this->call( 'has_trial_plan', array(), false );
		$utilized = (bool) $this->call( 'is_trial_utilized', array(), false );

		return $has_plan && ! $utilized;
	}

	/**
	 * Trial URL, or null when there is no trial to start.
	 *
	 * @return string|null
	 */
	public function trial_url() {

		if ( ! $this->has_trial() ) {
			return null;
		}

		$url = (string) $this->call( 'get_trial_url', array(), '' );

		return '' !== $url ? $url : null;
	}
}
