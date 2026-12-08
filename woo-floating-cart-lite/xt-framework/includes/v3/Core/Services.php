<?php
/**
 * Framework 3 services of one plugin.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Core;

use XTFW\Access\Gate;
use XTFW\Admin\App;
use XTFW\Admin\Product_Panel;
use XTFW\Admin\Checklist;
use XTFW\Admin\Status;
use XTFW\Emails\Emails;
use XTFW\Events\Reports;
use XTFW\I18n\Translator;
use XTFW\I18n\Wpml_Config;
use XTFW\Modules\Registry;
use XTFW\Preview\Preview;
use XTFW\Preview\Url_Resolver;
use XTFW\Rest\Controller;
use XTFW\Settings\Css;
use XTFW\Settings\Field_Types;
use XTFW\Settings\Schema;
use XTFW\Settings\Store;
use XTFW\Settings\Transfer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and wires the v3 services of a plugin that declares a schema. Services are created on
 * first use and boot() only adds hooks, but the schema is read on every request at `init`
 * (module boot and install tracking need it), and front-end requests also read it for the CSS.
 */
class Services {

	/**
	 * Plugin.
	 *
	 * @var Plugin_Context
	 */
	protected $plugin;

	/**
	 * Schema source: array, file path or callable returning either.
	 *
	 * @var mixed
	 */
	protected $source;

	/**
	 * Schema.
	 *
	 * @var Schema|null
	 */
	protected $schema;

	/**
	 * The schema was read before translations could load (labels untranslated); read it again later.
	 *
	 * @var bool
	 */
	protected $schema_early = false;

	/**
	 * Gate.
	 *
	 * @var Gate
	 */
	protected $gate;

	/**
	 * Store.
	 *
	 * @var Store|null
	 */
	protected $store;

	/**
	 * Modules.
	 *
	 * @var Registry|null
	 */
	protected $modules;

	/**
	 * Preview.
	 *
	 * @var Preview|null
	 */
	protected $preview;

	/**
	 * Admin app.
	 *
	 * @var App|null
	 */
	protected $app;

	/**
	 * Account pages (lazy).
	 *
	 * @var \XTFW\Admin\Account|null
	 */
	protected $account;

	/**
	 * Emails.
	 *
	 * @var Emails|null
	 */
	protected $emails;

	/**
	 * Product edit panel.
	 *
	 * @var Product_Panel|null
	 */
	protected $product_panel;

	/**
	 * Translatable settings (WPML, Polylang).
	 *
	 * @var Translator|null
	 */
	protected $i18n;

	/**
	 * Field types (shared by every plugin).
	 *
	 * @var Field_Types|null
	 */
	protected static $types;

	/**
	 * Constructor.
	 *
	 * @param Plugin_Context $plugin Plugin.
	 * @param mixed          $source Schema source.
	 * @param Gate|null      $gate   Gate (built from the plugin's access manager when null).
	 */
	public function __construct( Plugin_Context $plugin, $source, $gate = null ) {

		$this->plugin = $plugin;
		$this->source = $source;

		if ( ! $gate instanceof Gate ) {
			$core = $plugin->core();
			$gate = new Gate(
				function () use ( $core ) {
					return $core && method_exists( $core, 'access_manager' ) ? $core->access_manager() : null;
				},
				$plugin->prefix(),
				$plugin->is_wporg()
			);
		}

		$this->gate = $gate;
	}

	/**
	 * Plugin.
	 *
	 * @return Plugin_Context
	 */
	public function plugin() {
		return $this->plugin;
	}

	/**
	 * Shared field types.
	 *
	 * @return Field_Types
	 */
	public static function types() {

		if ( null === self::$types ) {
			self::$types = new Field_Types();
		}

		return self::$types;
	}

	/**
	 * Schema, read on first use.
	 *
	 * Read before `after_setup_theme`, translation calls in the schema would load text domains too
	 * early (WordPress 6.7 notice), so they run against empty translations and the schema is read
	 * again once translations can load.
	 *
	 * @return Schema
	 */
	public function schema() {

		$can_translate = ! function_exists( 'did_action' ) || did_action( 'after_setup_theme' ) || doing_action( 'after_setup_theme' );

		if ( null !== $this->schema && ( ! $this->schema_early || ! $can_translate ) ) {
			return $this->schema;
		}

		$source = $this->source;

		if ( is_callable( $source ) && ! is_string( $source ) ) {
			$source = call_user_func( $source );
		}

		if ( $can_translate ) {
			$data = Schema::read( $source );
		} else {
			$data = $this->without_translations(
				function () use ( $source ) {
					return Schema::read( $source );
				}
			);
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
		$data = apply_filters( $this->plugin->prefix() . '_settings_schema', $data );

		$this->schema       = new Schema( is_array( $data ) ? $data : array(), $this->plugin, self::types() );
		$this->schema_early = ! $can_translate;

		// The schema JSON resolves its "Get started" items (done, dismissed) through the checklist service.
		$this->schema->set_checklist_state(
			function ( array $items ) {
				return $this->checklist()->state( $items );
			}
		);

		if ( $this->schema->errors() && defined( 'WP_DEBUG' ) && WP_DEBUG && function_exists( '_doing_it_wrong' ) && $can_translate ) {
			_doing_it_wrong(
				esc_html( $this->plugin->prefix() . '_settings_schema' ),
				esc_html( implode( '; ', $this->schema->errors() ) ),
				'3.0.0'
			);
		}

		return $this->schema;
	}

	/**
	 * Run a callback with empty translations for the plugin's and the framework's text domains.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	protected function without_translations( callable $callback ) {

		global $l10n;

		if ( ! is_array( $l10n ) ) {
			$l10n = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Same global WordPress initialises lazily.
		}

		$added = array();

		if ( class_exists( 'NOOP_Translations' ) ) {
			foreach ( array_unique( array( $this->plugin->text_domain(), 'xt-framework' ) ) as $domain ) {
				if ( ! isset( $l10n[ $domain ] ) ) {
					$l10n[ $domain ] = new \NOOP_Translations(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Removed again below.
					$added[]         = $domain;
				}
			}
		}

		try {
			return $callback();
		} finally {
			foreach ( $added as $domain ) {
				if ( isset( $l10n[ $domain ] ) && $l10n[ $domain ] instanceof \NOOP_Translations ) {
					unset( $l10n[ $domain ] );
				}
			}
		}
	}

	/**
	 * Gate.
	 *
	 * @return Gate
	 */
	public function gate() {
		return $this->gate;
	}

	/**
	 * Store.
	 *
	 * @return Store
	 */
	public function store() {

		if ( null === $this->store ) {
			$this->store = new Store(
				array( $this, 'schema' ),
				$this->gate,
				null,
				null,
				function () {
					return $this->modules()->states();
				}
			);
			$this->store->set_translator( array( $this->i18n(), 'translate_field' ) );
		}

		return $this->store;
	}

	/**
	 * Translatable settings: WPML / Polylang registration and front-end translation of stored text.
	 *
	 * @return Translator
	 */
	public function i18n() {

		if ( null === $this->i18n ) {
			$this->i18n = new Translator( $this );
		}

		return $this->i18n;
	}

	/**
	 * The wpml-config.xml for the plugin's translatable settings, emails and product panel fields.
	 *
	 * @return Wpml_Config
	 */
	public function wpml_config() {
		return new Wpml_Config( $this );
	}

	/**
	 * Modules.
	 *
	 * @return Registry
	 */
	public function modules() {

		if ( null === $this->modules ) {
			$this->modules = new Registry( array( $this, 'schema' ), $this->gate );
		}

		return $this->modules;
	}

	/**
	 * Preview.
	 *
	 * @return Preview
	 */
	public function preview() {

		if ( null === $this->preview ) {
			$this->preview = new Preview( $this->store(), $this->resolver() );
		}

		return $this->preview;
	}

	/**
	 * URL resolver.
	 *
	 * @return Url_Resolver
	 */
	public function resolver() {
		return new Url_Resolver( $this->store() );
	}

	/**
	 * Transfer.
	 *
	 * @return Transfer
	 */
	public function transfer() {
		return new Transfer( $this->store(), $this->modules() );
	}

	/**
	 * Status checks.
	 *
	 * @return Status
	 */
	public function status() {
		return new Status( $this->store() );
	}

	/**
	 * CSS compiler.
	 *
	 * @return Css
	 */
	public function css() {
		return new Css( $this->store() );
	}

	/**
	 * Reports of the plugin's declared events.
	 *
	 * @return Reports
	 */
	public function reports() {
		return new Reports( $this->schema(), $this->gate );
	}

	/**
	 * Emails service (previews, test sends, WooCommerce registration).
	 *
	 * @return Emails
	 */
	public function emails() {

		if ( null === $this->emails ) {
			$this->emails = new Emails( $this );
		}

		return $this->emails;
	}

	/**
	 * "Get started" checklist (done state, per-user dismissal, its REST route).
	 *
	 * @return Checklist
	 */
	public function checklist() {
		return new Checklist( $this );
	}

	/**
	 * Account, licence, What's new and affiliate programme (routes of the admin app, 3.0.0.36).
	 *
	 * @return \XTFW\Admin\Account
	 */
	public function account() {

		if ( null === $this->account ) {
			$this->account = new \XTFW\Admin\Account( $this );
		}

		return $this->account;
	}

	/**
	 * Product edit panel (schema `product_panel`): per-product values, insights and actions.
	 *
	 *     $services->product_panel()->get( $product_id, 'hide_heart' );
	 *
	 * @return Product_Panel
	 */
	public function product_panel() {

		if ( null === $this->product_panel ) {
			$this->product_panel = new Product_Panel( $this );
		}

		return $this->product_panel;
	}

	/**
	 * Meta option (autoloaded, small): install time, wizard state, last seen plugin version.
	 *
	 * @return string
	 */
	public function meta_option() {
		return $this->schema()->option_base() . '_xtfw_meta';
	}

	/**
	 * Read meta.
	 *
	 * @return array
	 */
	public function meta() {
		$meta = get_option( $this->meta_option(), array() );
		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Update meta keys.
	 *
	 * @param array $changes Keys to set.
	 * @return array New meta.
	 */
	public function update_meta( array $changes ) {
		$meta = array_merge( $this->meta(), $changes );
		update_option( $this->meta_option(), $meta, true );
		return $meta;
	}

	/**
	 * Wizard state.
	 *
	 * @return array{status:string,step:string}
	 */
	public function wizard_state() {

		$meta   = $this->meta();
		$wizard = isset( $meta['wizard'] ) && is_array( $meta['wizard'] ) ? $meta['wizard'] : array();

		return array(
			'status' => isset( $wizard['status'] ) ? (string) $wizard['status'] : 'new',
			'step'   => isset( $wizard['step'] ) ? (string) $wizard['step'] : '',
		);
	}

	/**
	 * Add the hooks. Called from XTFW_Framework::load_plugin() (plugins_loaded).
	 *
	 * @return void
	 */
	public function boot() {

		Framework::register( $this );

		// Emails only exist with WooCommerce; the filter reads the schema when WooCommerce asks.
		if ( class_exists( 'WooCommerce' ) ) {
			$this->emails()->hooks();
		}

		add_action( 'rest_api_init', array( $this, 'register_rest' ) );
		// Priority 0: before WordPress's own init:1 callbacks (widgets_init, block registration helpers), so
		// modules booted here can still hook widgets_init, init:1+ and everything after.
		add_action( 'init', array( $this, 'on_init' ), 0 );
		add_action( 'xtfw_settings_saved', array( $this, 'after_settings_saved' ), 5, 3 );

		// WPML / Polylang: registration after saves and version changes (admin only); nothing without either.
		$this->i18n()->hooks();

		// SVG uploads for icon fields with `allow_custom` (async-upload.php and REST media; once for all plugins).
		\XTFW\Settings\Svg::hooks();

		// Customizer plugins: outputs of `css.customizer` fields read their custom property (live preview).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- The plugin's own 2.x hook.
		add_filter( $this->plugin->prefix() . '_customizer_fields', array( $this, 'customizer_vars' ), 999 );

		if ( is_admin() ) {
			// A flush scheduled by a save that could not run it (see schedule_rewrite_flush()).
			add_action( 'admin_init', array( $this, 'maybe_flush_rewrite_rules' ) );

			$this->app = new App( $this );
			$this->app->hooks();
			$this->account()->hooks();

			// The callbacks read the schema only on product screens and admin-post (nothing without a `product_panel`).
			$this->product_panel()->hooks();

			// The block editor canvas (an iframe) gets the same custom properties as the front end,
			// so blocks styled by settings look in the editor as they do on the site.
			add_action( 'enqueue_block_assets', array( $this, 'enqueue_css' ), 5 );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only; Preview verifies the token.
			if ( wp_doing_ajax() && isset( $_GET[ Preview::QUERY_PLUGIN ] ) ) {
				// An admin-ajax request of a preview frame (only actions listed in the schema's `preview.ajax`).
				add_action( 'after_setup_theme', array( $this, 'activate_preview' ), 100 );
			}
		} else {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_css' ), 5 );

			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks whether the preview parameter is present; Preview verifies the token.
			if ( isset( $_GET[ Preview::QUERY_PLUGIN ] ) ) {
				// Before init, so plugins reading settings on init already see the draft.
				add_action( 'after_setup_theme', array( $this, 'activate_preview' ), 100 );
			}
		}
	}

	/**
	 * Init: boot modules, record install and plugin updates.
	 *
	 * @return void
	 */
	public function on_init() {

		$this->modules()->boot( $this->plugin->core() );
		$this->track_install();
	}

	/**
	 * Record the first run (new install or existing settings) and snapshot the settings when the
	 * plugin version changes.
	 *
	 * @return void
	 */
	public function track_install() {

		$meta    = $this->meta();
		$version = $this->plugin->version();

		if ( empty( $meta['installed'] ) ) {
			$this->update_meta(
				array(
					'installed'   => time(),
					'new_install' => $this->is_new_install(),
					'version'     => $version,
				)
			);
			return;
		}

		if ( isset( $meta['version'] ) && $meta['version'] !== $version ) {
			$history = $this->store()->history();
			if ( $history && $this->store()->stored() ) {
				$history->record( 'update', $this->store()->stored(), 0 );
			}
			$this->update_meta( array( 'version' => $version ) );
		}
	}

	/**
	 * A new install: no settings, no history and no module switches stored for this plugin yet.
	 *
	 * @return bool
	 */
	public function is_new_install() {

		$schema = $this->schema();

		if ( $this->store()->adapter()->exists() ) {
			return false;
		}

		foreach ( array( $schema->option_base() . '_xtfw_history', $schema->modules_option() ) as $option ) {
			if ( false !== get_option( $option, false ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * What 2.x did after saving, for storage-compatible plugins, so the storefront output stays the same.
	 *
	 * Settings API layout (per-field), as XTFW_Settings::save_settings(): drop the cached settings CSS
	 * (`settings_css_output` transient), drop XTFW_Settings::get_option()'s cached values and flush
	 * rewrite rules (endpoints may depend on settings). Customizer layout (array): nothing to do;
	 * Xirki computes its CSS on every request and the XT plugins add no customize_save_after work.
	 *
	 * @param string   $plugin  Plugin slug.
	 * @param string[] $changed Changed field ids.
	 * @param string   $source  Source.
	 * @return void
	 */
	public function after_settings_saved( $plugin, $changed = array(), $source = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.

		if ( $plugin !== $this->plugin->slug() ) {
			return;
		}

		$schema = $this->schema();

		if ( 'per-field' !== $schema->storage()['type'] ) {
			return;
		}

		$core = $this->plugin->core();

		if ( $core && method_exists( $core, 'transient' ) && $core->transient() ) {
			$core->transient()->delete( 'settings_css_output' );
		}

		if ( $core && method_exists( $core, 'cache' ) && $core->cache() ) {
			$prefix = $schema->storage()['prefix'];
			foreach ( (array) $changed as $id ) {
				$field = $schema->field( $id );
				if ( ! $field ) {
					continue;
				}
				foreach ( $this->store()->storage_keys( $field ) as $key ) {
					// XTFW_Settings::get_option() caches by md5 of the name it was called with (with or without prefix).
					foreach ( array( $key, $prefix . $key ) as $name ) {
						$core->cache()->delete( md5( $name ) );
						$core->cache()->delete( md5( $name . '_options' ) );
					}
				}
			}
		}

		$this->schedule_rewrite_flush();
	}

	/**
	 * Option flag asking for a rewrite rules flush.
	 *
	 * @return string
	 */
	protected function rewrite_flag_option() {
		return $this->schema()->option_base() . '_xtfw_flush_rewrite';
	}

	/**
	 * Flush rewrite rules at the end of this request (or the next admin request), once.
	 *
	 * @return void
	 */
	public function schedule_rewrite_flush() {
		update_option( $this->rewrite_flag_option(), 1, false );
		add_action( 'shutdown', array( $this, 'maybe_flush_rewrite_rules' ) );
	}

	/**
	 * Run a scheduled rewrite rules flush (shutdown of a request that loaded WordPress fully, or admin_init).
	 *
	 * @return void
	 */
	public function maybe_flush_rewrite_rules() {

		if ( ! did_action( 'wp_loaded' ) && ! doing_action( 'admin_init' ) ) {
			return;
		}

		// Only plugins in per-field (Settings API) mode ever set the flag.
		if ( 'per-field' !== $this->schema()->storage()['type'] || ! get_option( $this->rewrite_flag_option(), false ) ) {
			return;
		}

		delete_option( $this->rewrite_flag_option() );
		flush_rewrite_rules();
	}

	/**
	 * Register REST routes.
	 *
	 * @return void
	 */
	public function register_rest() {
		( new Controller( $this ) )->register_routes();
		$this->checklist()->register_routes();
		$this->account()->register_routes();
		$this->product_panel()->register_routes();
	}

	/**
	 * 2.x Customizer outputs that read the fields' custom properties (Customizer_Vars).
	 *
	 * @param mixed $fields Xirki field definitions.
	 * @return mixed
	 */
	public function customizer_vars( $fields ) {

		if ( ! is_array( $fields ) || ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) ) {
			return $fields;
		}

		return \XTFW\Settings\Customizer_Vars::rewrite( $fields, $this->schema() );
	}

	/**
	 * Front-end CSS variables.
	 *
	 * @return void
	 */
	public function enqueue_css() {
		$this->css()->enqueue();
	}

	/**
	 * Verify and start a preview.
	 *
	 * @return void
	 */
	public function activate_preview() {
		$this->preview()->maybe_activate();
	}
}
