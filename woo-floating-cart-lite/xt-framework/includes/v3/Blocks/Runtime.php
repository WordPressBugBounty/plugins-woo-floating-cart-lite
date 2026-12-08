<?php
/**
 * The shared front-end runtime (script module `@xtfw/runtime`).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and enqueues `@xtfw/runtime` (build/runtime/index.js, a script module using the
 * Interactivity API `xtfw` store) only when a plugin asks for it with `xtfw_enqueue_runtime()`.
 * Nothing loads on pages where no plugin does.
 *
 * The initial `xtfw` state (nonce, nonce and cart URLs, i18n strings) is added with
 * `wp_interactivity_state()` the first time the runtime is enqueued in a request.
 *
 * Only build/runtime/index.js loads with the page; build/runtime/more.js (toasts, live regions,
 * flyTo, nonce refresh, cart count, tracking) is imported by URL (`state.more`) on the first tap,
 * click or key press, or by the first call that needs it.
 *
 * Nothing of its stylesheet loads at first paint: build/runtime/toast.css (handle `xtfw-runtime`,
 * registered but not enqueued) is fetched by the runtime with the first toast, from `state.css`.
 * `.xtfw-sr` is printed inline for markup that uses it.
 */
class Runtime {

	const MODULE_ID = '@xtfw/runtime';

	const STYLE_HANDLE = 'xtfw-runtime';

	/**
	 * Handle (no file) that carries the inline `.xtfw-sr` rule.
	 */
	const CRITICAL_HANDLE = 'xtfw-runtime-critical';

	/**
	 * Stylesheet file in the build directory.
	 */
	const STYLE_FILE = 'toast.css';

	const STORE = 'xtfw';

	/**
	 * Inline (first-paint) part of the runtime CSS; the rest loads without blocking.
	 */
	const CRITICAL_CSS = '.xtfw-sr{border:0;clip-path:inset(50%);height:1px;margin:-1px;overflow:hidden;padding:0;position:absolute;white-space:nowrap;width:1px}';

	/**
	 * Enqueued in this request.
	 *
	 * @var bool
	 */
	protected static $enqueued = false;

	/**
	 * URL of the toast stylesheet (with its version), once registered.
	 *
	 * @var string
	 */
	protected static $css_url = '';

	/**
	 * Lazy part of the runtime (toasts, flyTo, nonce, cart, tracking): index.js imports it by URL.
	 */
	const LAZY_FILE = 'more.js';

	/**
	 * URL of the lazy part (with its version), once registered.
	 *
	 * @var string
	 */
	protected static $more_url = '';

	/**
	 * Build directory.
	 *
	 * @return string
	 */
	public static function dir() {
		return XTFW_DIR . '/build/runtime';
	}

	/**
	 * Script modules are available (WordPress 6.5+) and the runtime is built.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_register_script_module' ) && file_exists( self::dir() . '/index.js' );
	}

	/**
	 * Register the module and its stylesheet (no output).
	 *
	 * @return bool False when the runtime cannot load here.
	 */
	public static function register() {

		if ( ! self::available() ) {
			return false;
		}

		$dir   = self::dir();
		$asset = file_exists( $dir . '/index.asset.php' ) ? include $dir . '/index.asset.php' : array();
		$asset = array_merge(
			array(
				'dependencies' => array( '@wordpress/interactivity' ),
				'version'      => defined( 'XTFW_VERSION' ) ? XTFW_VERSION : false,
			),
			is_array( $asset ) ? $asset : array()
		);
		$url   = xtfw_dir_url( $dir );

		wp_register_script_module( self::MODULE_ID, $url . '/index.js', $asset['dependencies'], $asset['version'] );

		// Not a registered module: index.js imports it by URL on the first interaction or call that needs it,
		// so nothing of it is in the import map or preloaded.
		if ( file_exists( $dir . '/' . self::LAZY_FILE ) ) {
			$more_asset     = file_exists( $dir . '/more.asset.php' ) ? include $dir . '/more.asset.php' : array();
			$more_version   = is_array( $more_asset ) && ! empty( $more_asset['version'] ) ? $more_asset['version'] : $asset['version'];
			self::$more_url = $url . '/' . self::LAZY_FILE . ( $more_version ? '?ver=' . rawurlencode( (string) $more_version ) : '' );
		}

		if ( file_exists( $dir . '/' . self::STYLE_FILE ) ) {
			wp_register_style( self::STYLE_HANDLE, $url . '/' . self::STYLE_FILE, array(), $asset['version'] );
			self::$css_url = $url . '/' . self::STYLE_FILE . ( $asset['version'] ? '?ver=' . rawurlencode( (string) $asset['version'] ) : '' );
			// When a plugin enqueues the handle itself, it still does not block render.
			\XTFW\Assets\Styles::defer( self::STYLE_HANDLE );
		}

		return true;
	}

	/**
	 * Enqueue the runtime for this page. Call it from `wp_enqueue_scripts` (or any time before
	 * `wp_footer`) on the pages where the plugin renders something that uses it.
	 *
	 * @param array $state Extra `xtfw` state to merge (wp_interactivity_state).
	 * @return bool False when the runtime cannot load here.
	 */
	public static function enqueue( array $state = array() ) {

		if ( ! self::$enqueued ) {

			if ( ! self::register() ) {
				return false;
			}

			wp_enqueue_script_module( self::MODULE_ID );

			// The runtime's CSS styles what appears after an action (toasts), so the runtime loads it
			// with the first toast; the one rule markup may need at first paint (visually hidden
			// text) is printed inline.
			wp_register_style( self::CRITICAL_HANDLE, false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No file.
			wp_enqueue_style( self::CRITICAL_HANDLE );
			wp_add_inline_style( self::CRITICAL_HANDLE, self::CRITICAL_CSS );

			self::$enqueued = true;
			$initial        = self::initial_state();
			// `cart.count` is null until known, unless a plugin seeded it before the runtime was enqueued.
			$current = self::state( array() );
			if ( ! isset( $current['cart'] ) || ! is_array( $current['cart'] ) || ! array_key_exists( 'count', $current['cart'] ) ) {
				$initial['cart'] = array( 'count' => null );
			}
			self::state( $initial );
		}

		if ( $state ) {
			self::state( $state );
		}

		return true;
	}

	/**
	 * Whether a plugin enqueued the runtime in this request.
	 *
	 * @return bool
	 */
	public static function is_enqueued() {
		return self::$enqueued;
	}

	/**
	 * Merge state into the `xtfw` store (printed with the page, read by the runtime on load).
	 *
	 * @param array $state State.
	 * @return array The whole `xtfw` state.
	 */
	public static function state( array $state ) {
		return function_exists( 'wp_interactivity_state' ) ? wp_interactivity_state( self::STORE, $state ) : array();
	}

	/**
	 * Initial state: a nonce for this page, where to refresh it, the cart endpoint and labels.
	 *
	 * @return array
	 */
	public static function initial_state() {

		$state = array(
			'css'      => self::$css_url,
			'more'     => self::$more_url,
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'nonceUrl' => rest_url( \XTFW\Rest\Nonce::NAMESPACE_V1 . \XTFW\Rest\Nonce::ROUTE ),
			'cartUrl'  => class_exists( 'WooCommerce' ) ? rest_url( 'wc/store/v1/cart' ) : '',
			'i18n'     => array(
				'notifications' => __( 'Notifications', 'xt-framework' ),
				'dismiss'       => __( 'Dismiss', 'xt-framework' ),
				'undo'          => __( 'Undo', 'xt-framework' ),
			),
		);

		/**
		 * Filter the initial `xtfw` runtime state.
		 *
		 * @param array $state State.
		 */
		return apply_filters( 'xtfw_runtime_state', $state );
	}

	/**
	 * Forget the enqueued flag (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$enqueued = false;
		self::$css_url  = '';
	}
}
