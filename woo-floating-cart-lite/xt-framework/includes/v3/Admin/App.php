<?php
/**
 * Admin app page.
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
 * Puts the React admin app on the plugin's existing admin page (same slug under the XplodedThemes
 * menu, so every link keeps working), loads its assets only there, and sends a new install to the
 * setup wizard once after activation.
 */
class App {

	const ROOT_ID = 'xtfw-admin';

	const HANDLE = 'xtfw-admin';

	/**
	 * The extension registry script (`window.xtfw.admin`, docs/framework-3-api.md §11).
	 */
	const API_HANDLE = 'xtfw-admin-api';

	/**
	 * Text domain of the app's strings.
	 */
	const DOMAIN = 'xt-framework';

	/**
	 * Services.
	 *
	 * @var Services
	 */
	protected $services;

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	protected $hook_suffix = '';

	/**
	 * Output buffer level while the admin notices are held (0: not holding).
	 *
	 * @var int
	 */
	protected $notices_level = 0;

	/**
	 * Constructor.
	 *
	 * @param Services $services Services.
	 */
	public function __construct( Services $services ) {
		$this->services = $services;
	}

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// After the 2.x plugin tabs (priority 10) registered the page, so its callback can be replaced.
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 1000 );
		add_action( 'admin_init', array( $this, 'maybe_redirect_to_wizard' ) );
		// Fires after the screen is set and before any notice prints.
		add_action( 'in_admin_header', array( $this, 'hold_notices' ) );
	}

	/**
	 * On the app screen, notices from WordPress and other plugins (2.x XT plugins included) print into
	 * a hidden holder the app moves under its header (its notice area), instead of above the app,
	 * where they pushed it down. Review requests from XT plugins are dropped there by the app.
	 *
	 * @return void
	 */
	public function hold_notices() {

		if ( ! $this->is_app_screen( isset( $GLOBALS['hook_suffix'] ) ? (string) $GLOBALS['hook_suffix'] : '' ) ) {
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
	 * Page slug.
	 *
	 * @return string
	 */
	public function page_slug() {
		return $this->services->plugin()->menu_slug();
	}

	/**
	 * Admin URL of the page.
	 *
	 * @param array $args Extra query args.
	 * @return string
	 */
	public function page_url( array $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => $this->page_slug() ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Register the page, or take over the page the 2.x tabs registered with the same slug.
	 *
	 * @return void
	 */
	public function menu() {

		$plugin = $this->services->plugin();
		$parent = $plugin->parent_slug();
		$slug   = $this->page_slug();
		$hook   = get_plugin_page_hookname( $slug, $parent );

		if ( has_action( $hook ) ) {
			// Same page, new screen: drop the legacy tabs renderer for this page only.
			remove_all_actions( $hook );
			add_action( $hook, array( $this, 'render' ) );
			$this->hook_suffix = $hook;
			return;
		}

		if ( '' === $parent ) {
			$this->hook_suffix = (string) add_menu_page( $plugin->name(), $plugin->name(), $plugin->capability(), $slug, array( $this, 'render' ), 'dashicons-admin-generic' );
		} else {
			$this->hook_suffix = (string) add_submenu_page( $parent, $plugin->name(), $plugin->name(), $plugin->capability(), $slug, array( $this, 'render' ) );
		}
	}

	/**
	 * Is the current screen the app page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return bool
	 */
	public function is_app_screen( $hook_suffix ) {
		return '' !== $this->hook_suffix && $hook_suffix === $this->hook_suffix;
	}

	/**
	 * Render the mount point.
	 *
	 * @return void
	 */
	public function render() {

		if ( ! current_user_can( $this->services->plugin()->capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'xt-framework' ) );
		}

		// The shell is drawn on the server: the real header (mark, name, Free/Pro) and a skeleton of
		// the settings screen, which the app replaces in place when it mounts, so nothing jumps.
		printf(
			'<div class="wrap xtfw-admin-wrap"><div id="%1$s" class="xtfw" data-plugin="%2$s">%3$s<noscript>%4$s</noscript></div></div>',
			esc_attr( self::ROOT_ID ),
			esc_attr( $this->services->plugin()->slug() ),
			self::shell_html( $this->short_name(), $this->services->gate()->is_pro() ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in shell_html().
			esc_html__( 'The settings screen needs JavaScript.', 'xt-framework' )
		);

		if ( ! file_exists( $this->build_dir() . '/index.js' ) ) {
			printf(
				'<div class="notice notice-warning inline"><p>%s</p></div>',
				esc_html__( 'The settings app is not built yet. Run npm run build in the framework folder.', 'xt-framework' )
			);
		}
	}

	/**
	 * The plugin's name in the app's header: the schema's `admin.short_name`, else its name.
	 *
	 * @return string
	 */
	protected function short_name() {
		$admin = $this->services->schema()->admin();
		return isset( $admin['short_name'] ) ? $admin['short_name'] : $this->services->plugin()->name();
	}

	/**
	 * The loading shell: the header as the app draws it and a skeleton of the settings screen
	 * (the section list beside the preview). Same markup as the app's `Skeleton` (components/Skeleton.tsx).
	 *
	 * @param string $name   Plugin name.
	 * @param bool   $is_pro Licensed.
	 * @return string
	 */
	public static function shell_html( $name, $is_pro ) {

		$mark = '<svg class="xt-mark" viewBox="0 0 100 100" aria-hidden="true" focusable="false"><path transform="translate(0 6.72)" d="M38.3 33.1 39.3 32.6 44.1 23.2 36.6 10.0 69.7 10.1 88.6 42.9 77.9 61.9 83.5 71.7 100.0 43.7 75.2 0.0 24.8 0.0 22.4 5.4Z M24.8 86.6 75.1 86.6 78.0 81.9 55.9 43.7 66.6 24.7 61.0 14.8 34.5 60.2 33.8 62.6 39.2 71.7 50.3 53.5 63.3 76.9 30.3 76.4 11.4 43.6 22.1 25.0 16.5 14.8 0.0 43.1Z"/></svg>';
		$tier = $is_pro ? '<span class="tier is-pro">' . esc_html__( 'Pro', 'xt-framework' ) . '</span>' : '<span class="tier">' . esc_html__( 'Free', 'xt-framework' ) . '</span>';
		$tabs = '';
		foreach ( array( 64, 62, 58, 46 ) as $w ) {
			$tabs .= '<i class="xt-sk xt-sk-tab" style="width:' . (int) $w . 'px"></i>';
		}
		$rows = '';
		foreach ( array( array( 46, 78 ), array( 58, 66 ), array( 40, 72 ), array( 52, 60 ), array( 44, 70 ), array( 56, 64 ) ) as $row ) {
			$rows .= '<div class="xt-sk-hrow"><i class="xt-sk xt-sk-ico"></i><span><i class="xt-sk xt-sk-line" style="width:' . (int) $row[0] . '%"></i><i class="xt-sk xt-sk-line xt-sk-small" style="width:' . (int) $row[1] . '%"></i></span></div>';
		}

		return '<div class="xtfw-shell" aria-busy="true">'
			. '<div class="xt-head is-shell"><div class="xt-head-start"><div class="xt-brand">' . $mark . '<b>' . esc_html( $name ) . '</b></div>' . $tier . '</div>'
			. '<nav class="xt-sk-nav" aria-hidden="true">' . $tabs . '</nav><div class="xt-head-end"></div></div>'
			. '<div class="layout sn xt-sk-layout" role="status"><span class="screen-reader-text">' . esc_html__( 'Loading settings…', 'xt-framework' ) . '</span>'
			. '<div class="sn-col" aria-hidden="true"><div class="sn-top"><i class="xt-sk xt-sk-search"></i></div><div class="xt-sk-list">' . $rows . '</div></div>'
			. '<div class="xt-sk-preview" aria-hidden="true"><i class="xt-sk xt-sk-frame"></i></div>'
			. '</div></div>';
	}

	/**
	 * Build folder of the admin app.
	 *
	 * @return string
	 */
	protected function build_dir() {
		return XTFW_DIR . '/build/admin';
	}

	/**
	 * Bootstrap data for window.xtfwAdmin.
	 *
	 * @return array
	 */
	public function bootstrap_data() {

		$plugin = $this->services->plugin();
		$wizard = $this->services->wizard_state();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag set by the activation redirect.
		$start_wizard = isset( $_GET['xtfw_wizard'] ) && '1' === sanitize_key( wp_unslash( $_GET['xtfw_wizard'] ) );

		return array(
			'plugin'      => $plugin->slug(),
			'name'        => $this->short_name(),
			'isPro'       => $this->services->gate()->is_pro(),
			'restBase'    => Controller::rest_base( $this->services ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'schemaUrl'   => Controller::rest_base( $this->services ) . '/schema',
			'adminUrl'    => $this->page_url(),
			'assetsUrl'   => xtfw_dir_url( XTFW_DIR . '/build' ),
			'homeUrl'     => home_url( '/' ),
			'wizard'      => $wizard,
			'startWizard' => $start_wizard,
			// Header links and badges of the account routes (Account, What's new, Affiliate, Support).
			'account'     => $this->services->account()->bootstrap(),
			'hubUrl'      => add_query_arg( 'page', \XTFW\Dashboard\Page::slug(), admin_url( 'admin.php' ) ),
		);
	}

	/**
	 * Enqueue the app on its own screen only.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {

		if ( ! $this->is_app_screen( $hook_suffix ) ) {
			return;
		}

		if ( ! self::enqueue_bundle( $this->bootstrap_data() ) ) {
			return;
		}

		// The app's page class from the first paint, so the server-drawn shell sits where the app will.
		add_filter(
			'admin_body_class',
			static function ( $classes ) {
				return $classes . ' xtfw-admin-page';
			}
		);

		$slug = $this->services->plugin()->slug();

		/**
		 * The plugin's app screen is loading: enqueue the plugin's admin extension here (field types,
		 * routes, panels, preview adapters), e.g. with `XTFW\Admin\App::enqueue_extension()`.
		 *
		 * @param \XTFW\Core\Services $services The plugin's services.
		 */
		do_action( 'xtfw_admin_enqueue_' . $slug, $this->services );
	}

	/**
	 * Enqueue a plugin's admin extension bundle on its app screen (call from `xtfw_admin_enqueue_{slug}`).
	 *
	 * Reads the wp-scripts `.asset.php` next to the bundle (dependencies, version), adds the
	 * `xtfw-admin-api` and `xtfw-admin` dependencies (so `window.xtfw.admin` and its `components` are
	 * there when the bundle runs) and sets its script translations.
	 *
	 * @param string $plugin_slug    Plugin slug (default text domain).
	 * @param string $handle         Script handle.
	 * @param string $src            Script URL.
	 * @param string $asset_file     Absolute path of the bundle's .asset.php ('' for none).
	 * @param string $domain         Text domain (default: the plugin slug).
	 * @param string $languages_path Folder of the plugin's JSON translations ('' = WP_LANG_DIR/plugins).
	 * @return bool
	 */
	public static function enqueue_extension( $plugin_slug, $handle, $src, $asset_file = '', $domain = '', $languages_path = '' ) {

		$asset = ( '' !== (string) $asset_file && file_exists( $asset_file ) ) ? include $asset_file : array();
		$asset = is_array( $asset ) ? $asset : array();
		$deps  = isset( $asset['dependencies'] ) ? (array) $asset['dependencies'] : array();
		$deps  = array_values( array_unique( array_merge( $deps, array( self::API_HANDLE, self::HANDLE ) ) ) );
		$ver   = isset( $asset['version'] ) ? $asset['version'] : false;

		// While debugging, the bundle's own modification time joins the version: an opcode cache can
		// serve the previous .asset.php for a moment after a rebuild, which would load the old bundle.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && '' !== (string) $asset_file ) {
			$file = dirname( (string) $asset_file ) . '/' . basename( (string) wp_parse_url( (string) $src, PHP_URL_PATH ) );
			if ( is_readable( $file ) ) {
				$ver = ( false === $ver ? '' : $ver . '-' ) . filemtime( $file );
			}
		}

		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return false;
		}

		wp_enqueue_script( $handle, $src, $deps, $ver, true );

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( $handle, '' !== (string) $domain ? (string) $domain : (string) $plugin_slug, '' !== (string) $languages_path ? (string) $languages_path : null );
		}

		self::enqueue_extension_style( $handle, $src, $asset_file, isset( $asset['version'] ) ? (string) $asset['version'] : '' );

		return true;
	}

	/**
	 * The stylesheet a wp-scripts build extracts next to an extension bundle (`style-{entry}.css`,
	 * or `{entry}.css`), with its RTL twin, versioned by the asset hash and the file's time, so a
	 * rebuilt CSS is never served from cache (3.0.0.36). Skipped when the plugin already enqueues
	 * that file itself.
	 *
	 * @param string $handle     Script handle (the style gets `{handle}-style`).
	 * @param string $src        Script URL.
	 * @param string $asset_file Path of the `.asset.php` (locates the build folder).
	 * @param string $version    Asset version.
	 * @return string The style handle, or '' when there is no stylesheet.
	 */
	public static function enqueue_extension_style( $handle, $src, $asset_file, $version = '' ) {

		if ( '' === (string) $asset_file ) {
			return '';
		}

		$dir   = dirname( (string) $asset_file );
		$path  = (string) wp_parse_url( (string) $src, PHP_URL_PATH );
		$entry = preg_replace( '/\.js$/', '', basename( $path ) );
		$base  = substr( (string) $src, 0, (int) strrpos( (string) strtok( (string) $src, '?' ), '/' ) + 1 );
		$file  = '';

		foreach ( array( 'style-' . $entry . '.css', $entry . '.css' ) as $name ) {
			if ( is_readable( $dir . '/' . $name ) ) {
				$file = $name;
				break;
			}
		}

		if ( '' === $file ) {
			return '';
		}

		$url = $base . $file;

		// The plugin enqueues it already (hand-patched before 3.0.0.36): don't load it twice.
		foreach ( wp_styles()->registered as $registered ) {
			if ( is_string( $registered->src ) && '' !== $registered->src && strtok( $registered->src, '?' ) === $url && wp_style_is( $registered->handle, 'enqueued' ) ) {
				return $registered->handle;
			}
		}

		$style = $handle . '-style';
		$ver   = trim( $version . '-' . filemtime( $dir . '/' . $file ), '-' );

		wp_enqueue_style( $style, $url, wp_style_is( self::HANDLE, 'registered' ) ? array( self::HANDLE ) : array(), $ver );

		if ( is_readable( $dir . '/' . preg_replace( '/\.css$/', '-rtl.css', $file ) ) ) {
			wp_style_add_data( $style, 'rtl', 'replace' );
		}

		// A plugin may still enqueue the same file itself, later: keep one copy (theirs) at print time.
		self::$extension_styles[ $style ] = $url;
		if ( ! has_action( 'admin_print_styles', array( __CLASS__, 'dedupe_extension_styles' ) ) ) {
			add_action( 'admin_print_styles', array( __CLASS__, 'dedupe_extension_styles' ), 1 );
		}

		return $style;
	}

	/**
	 * Extension stylesheets enqueued by enqueue_extension_style(): handle => URL (no query).
	 *
	 * @var array<string,string>
	 */
	protected static $extension_styles = array();

	/**
	 * Drop our copy of an extension stylesheet that the plugin also enqueued under its own handle.
	 *
	 * @return void
	 */
	public static function dedupe_extension_styles() {

		$styles = wp_styles();

		foreach ( self::$extension_styles as $ours => $url ) {
			foreach ( $styles->queue as $queued ) {
				if ( $queued === $ours || ! isset( $styles->registered[ $queued ] ) ) {
					continue;
				}
				$src = $styles->registered[ $queued ]->src;
				if ( is_string( $src ) && strtok( $src, '?' ) === $url ) {
					wp_dequeue_style( $ours );
					break;
				}
			}
		}
	}

	/**
	 * Enqueue the admin app bundle with a `window.xtfwAdmin` bootstrap (also used by the XT dashboard).
	 *
	 * @param array $bootstrap Bootstrap data.
	 * @return bool False when the app is not built.
	 */
	public static function enqueue_bundle( array $bootstrap ) {

		$dir = XTFW_DIR . '/build/admin';

		if ( ! file_exists( $dir . '/index.js' ) ) {
			return false;
		}

		$asset = file_exists( $dir . '/index.asset.php' ) ? include $dir . '/index.asset.php' : array();
		$asset = array_merge(
			array(
				'dependencies' => array( 'wp-element', 'wp-api-fetch', 'wp-components', 'wp-i18n' ),
				'version'      => XTFW_VERSION,
			),
			is_array( $asset ) ? $asset : array()
		);

		$url = xtfw_dir_url( $dir );

		self::register_api_script();
		self::map_translation_paths();

		$deps = (array) $asset['dependencies'];
		if ( wp_script_is( self::API_HANDLE, 'registered' ) ) {
			$deps[] = self::API_HANDLE;
		}

		wp_enqueue_script( self::HANDLE, $url . '/index.js', $deps, $asset['version'], true );
		wp_add_inline_script( self::HANDLE, 'window.xtfwAdmin = ' . wp_json_encode( $bootstrap ) . ';', 'before' );

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( self::HANDLE, self::DOMAIN, XTFW_DIR . '/languages' );

			$chunks = self::chunk_translations( $dir, $url, $asset['version'] );
			if ( $chunks ) {
				wp_add_inline_script(
					self::HANDLE,
					'window.xtfwAdminI18n = ' . wp_json_encode(
						array(
							'domain' => self::DOMAIN,
							'chunks' => (object) $chunks,
						)
					) . ';',
					'before'
				);
			}
		}

		foreach ( array( 'style-index.css', 'index.css' ) as $css ) {
			if ( file_exists( $dir . '/' . $css ) ) {
				wp_enqueue_style( self::HANDLE, $url . '/' . $css, array( 'wp-components' ), $asset['version'] );
				break;
			}
		}

		wp_enqueue_media();

		self::hide_dev_overlays( self::HANDLE . '-dev-overlays' );

		return true;
	}

	/**
	 * Hide badges that local dev servers inject into every page (Laravel Herd's
	 * "Edit with Herd" pill, `#herd-ai-host`), so they never sit on top of the
	 * settings app or its live preview. Front end and other admin pages keep them.
	 *
	 * @param string $handle Style handle to attach the rule to.
	 *
	 * @return void
	 */
	public static function hide_dev_overlays( $handle ) {

		if ( wp_style_is( $handle, 'enqueued' ) ) {
			return;
		}

		wp_register_style( $handle, false, array(), XTFW_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, '#herd-ai-host{display:none!important}' );

		// Herd now pins its host with an inline `display:block!important`, which no stylesheet can beat:
		// remove the host whenever it is (re)added.
		wp_register_script( $handle, false, array(), XTFW_VERSION, false );
		wp_enqueue_script( $handle );
		wp_add_inline_script(
			$handle,
			'(function(){function k(){var e=document.getElementById("herd-ai-host");if(e){e.remove();}}k();new MutationObserver(k).observe(document.documentElement,{childList:true,subtree:true});}());'
		);
	}

	/**
	 * Register `xtfw-admin-api` (the extension registry) when it is built.
	 *
	 * @return void
	 */
	public static function register_api_script() {

		if ( wp_script_is( self::API_HANDLE, 'registered' ) ) {
			return;
		}

		$dir = XTFW_DIR . '/build/admin-api';

		if ( ! file_exists( $dir . '/index.js' ) ) {
			return;
		}

		$asset = file_exists( $dir . '/index.asset.php' ) ? include $dir . '/index.asset.php' : array();
		$asset = is_array( $asset ) ? $asset : array();

		wp_register_script(
			self::API_HANDLE,
			xtfw_dir_url( $dir ) . '/index.js',
			isset( $asset['dependencies'] ) ? (array) $asset['dependencies'] : array(),
			isset( $asset['version'] ) ? $asset['version'] : XTFW_VERSION,
			true
		);
	}

	/**
	 * Lazy chunks of the admin app: chunk name => file name (every build/admin/*.js but index.js).
	 *
	 * @param string $dir Build folder.
	 * @return array<string,string>
	 */
	public static function chunk_files( $dir ) {
		$out = array();
		foreach ( (array) glob( $dir . '/*.js' ) as $file ) {
			$name = basename( (string) $file, '.js' );
			if ( 'index' !== $name && preg_match( '/^[A-Za-z0-9_.-]+$/', $name ) ) {
				$out[ $name ] = basename( (string) $file );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * JSON translations of each lazy chunk for the current locale.
	 *
	 * WordPress only loads translations for registered handles, so each chunk gets a handle of its
	 * own (registered, never enqueued: webpack loads the file) and `load_script_textdomain()` finds
	 * the file `wp i18n make-json` wrote for it: `xt-framework-<locale>-<md5( 'build/admin/<chunk>.js' )>.json`
	 * in the framework's languages folder, else WP_LANG_DIR/plugins.
	 *
	 * @param string $dir     Build folder.
	 * @param string $url     Build folder URL.
	 * @param string $version Asset version.
	 * @return array<string,mixed> Chunk name => decoded JSON.
	 */
	public static function chunk_translations( $dir, $url, $version ) {

		$out = array();

		foreach ( self::chunk_files( $dir ) as $name => $file ) {
			$handle = self::HANDLE . '-chunk-' . sanitize_key( $name );
			if ( ! wp_script_is( $handle, 'registered' ) ) {
				wp_register_script( $handle, $url . '/' . $file, array(), $version, true );
			}
			$json = load_script_textdomain( $handle, self::DOMAIN, XTFW_DIR . '/languages' );
			$data = is_string( $json ) ? json_decode( $json, true ) : null;
			if ( is_array( $data ) ) {
				$out[ $name ] = $data;
			}
		}

		return $out;
	}

	/**
	 * Translation file names use the script's path inside the framework (`build/admin/index.js`, as
	 * `wp i18n make-json` writes them), also when the framework runs from a plugin's subfolder
	 * (`<plugin>/xt-framework/build/…`), where WordPress would hash `xt-framework/build/…`.
	 *
	 * @return void
	 */
	public static function map_translation_paths() {
		if ( ! has_filter( 'load_script_textdomain_relative_path', array( __CLASS__, 'relative_path' ) ) ) {
			add_filter( 'load_script_textdomain_relative_path', array( __CLASS__, 'relative_path' ), 10, 2 );
		}
	}

	/**
	 * Filter `load_script_textdomain_relative_path`: framework build files → `build/<…>`.
	 *
	 * @param string|false $relative Path WordPress computed.
	 * @param string       $src      Script URL.
	 * @return string|false
	 */
	public static function relative_path( $relative, $src ) {

		$base = xtfw_dir_url( XTFW_DIR . '/build' );
		$path = (string) wp_parse_url( (string) $src, PHP_URL_PATH );
		$root = (string) wp_parse_url( (string) $base, PHP_URL_PATH );

		if ( '' === $root || '' === $path || 0 !== strpos( $path, rtrim( $root, '/' ) . '/' ) ) {
			return $relative;
		}

		return 'build/' . ltrim( substr( $path, strlen( rtrim( $root, '/' ) ) ), '/' );
	}

	/**
	 * Once, right after the first activation of a new install, open the setup wizard.
	 *
	 * Only when: the schema declares wizard steps, this plugin was the one just activated, this site
	 * had no settings, history or module switches when the plugin first ran (in the last 10 minutes), the wizard was never shown, the request is the plugins screen WordPress opens after
	 * a single activation, and the user can edit the settings.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_wizard() {

		global $pagenow;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only check of the screen WordPress shows after activation.
		if ( wp_doing_ajax() || 'plugins.php' !== $pagenow || ! isset( $_GET['activate'] ) || isset( $_GET['activate-multi'] ) || is_network_admin() ) {
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( ! current_user_can( $this->services->plugin()->capability() ) ) {
			return;
		}

		$wizard = $this->services->schema()->wizard();

		if ( empty( $wizard['steps'] ) ) {
			return;
		}

		$meta = $this->services->meta();

		// Only the plugin that just ran for the first time (not another XT plugin installed earlier).
		$fresh = ! empty( $meta['installed'] ) && time() - (int) $meta['installed'] < 10 * MINUTE_IN_SECONDS;

		if ( empty( $meta['new_install'] ) || ! $fresh || 'new' !== $this->services->wizard_state()['status'] ) {
			return;
		}

		// This plugin is the one just activated (recorded by xtfw_record_activation()), not another one.
		$activated = get_option( 'xtfw_last_activated', array() );
		$file      = $this->services->plugin()->file();

		if ( ! is_array( $activated ) || empty( $activated['plugin'] ) || '' === $file || plugin_basename( $file ) !== $activated['plugin']
			|| time() - (int) $activated['time'] > 10 * MINUTE_IN_SECONDS ) {
			return;
		}

		delete_option( 'xtfw_last_activated' );

		$this->services->update_meta(
			array(
				'wizard' => array(
					'status' => 'pending',
					'step'   => '',
				),
			)
		);

		wp_safe_redirect( $this->page_url( array( 'xtfw_wizard' => '1' ) ) );
		exit;
	}
}
