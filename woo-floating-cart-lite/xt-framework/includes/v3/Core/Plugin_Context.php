<?php
/**
 * Plugin context: the identity of one XT plugin as the v3 services see it.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Small value object built from an XTFW_Framework instance (or by hand in tests), so v3 services
 * never depend on the 2.x core class directly.
 */
class Plugin_Context {

	/**
	 * Plugin slug, e.g. xt-wishlist.
	 *
	 * @var string
	 */
	protected $slug;

	/**
	 * Plugin prefix used in hooks and options, e.g. xt_wishlist.
	 *
	 * @var string
	 */
	protected $prefix;

	/**
	 * Plugin name.
	 *
	 * @var string
	 */
	protected $name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Admin page (menu) slug.
	 *
	 * @var string
	 */
	protected $menu_slug;

	/**
	 * Parent admin menu slug ('' for a top-level page).
	 *
	 * @var string
	 */
	protected $parent_slug;

	/**
	 * WordPress.org (free market) build.
	 *
	 * @var bool
	 */
	protected $wporg;

	/**
	 * Depends on WooCommerce.
	 *
	 * @var bool
	 */
	protected $woocommerce;

	/**
	 * Plugin main file.
	 *
	 * @var string
	 */
	protected $file;

	/**
	 * Text domain.
	 *
	 * @var string
	 */
	protected $text_domain;

	/**
	 * The XTFW_Framework instance, when there is one.
	 *
	 * @var object|null
	 */
	protected $core;

	/**
	 * Constructor.
	 *
	 * @param array $args slug, prefix, name, version, menu_slug, parent_slug, wporg, woocommerce, file, text_domain, core.
	 */
	public function __construct( array $args ) {

		$args = array_merge(
			array(
				'slug'        => '',
				'prefix'      => '',
				'name'        => '',
				'version'     => '0',
				'menu_slug'   => '',
				'parent_slug' => 'xt-plugins',
				'wporg'       => false,
				'woocommerce' => true,
				'file'        => '',
				'text_domain' => '',
				'core'        => null,
			),
			$args
		);

		$this->slug        = (string) $args['slug'];
		$this->prefix      = (string) $args['prefix'];
		$this->name        = (string) $args['name'];
		$this->version     = (string) $args['version'];
		$this->menu_slug   = '' !== $args['menu_slug'] ? (string) $args['menu_slug'] : $this->slug;
		$this->parent_slug = (string) $args['parent_slug'];
		$this->wporg       = (bool) $args['wporg'];
		$this->woocommerce = (bool) $args['woocommerce'];
		$this->file        = (string) $args['file'];
		$this->text_domain = '' !== $args['text_domain'] ? (string) $args['text_domain'] : $this->slug;
		$this->core        = $args['core'];
	}

	/**
	 * Build the context from an XTFW_Framework instance.
	 *
	 * @param object $core XTFW_Framework instance.
	 * @return self
	 */
	public static function from_core( $core ) {

		$plugin      = $core->plugin();
		$woocommerce = true;

		if ( method_exists( $core, 'plugin_dependencies' ) && $core->plugin_dependencies() ) {
			$woocommerce = (bool) $core->plugin_dependencies()->depends_on( 'WooCommerce' );
		}

		return new self(
			array(
				'slug'        => $core->plugin_slug(),
				'prefix'      => $core->plugin_prefix(),
				'name'        => $core->plugin_name(),
				'version'     => $core->plugin_version(),
				'menu_slug'   => $core->plugin_slug(),
				'parent_slug' => ! empty( $plugin->top_menu ) ? '' : $core->framework_slug(),
				'wporg'       => self::wporg_flag( $core, $plugin ),
				'woocommerce' => $woocommerce,
				'file'        => $core->plugin_file(),
				// A WordPress.org package's text domain is its WordPress.org slug, set in the plugin's configuration.
				'text_domain' => ! empty( $plugin->text_domain ) ? $plugin->text_domain : ( ! empty( $plugin->slug ) ? $plugin->slug : '' ),
				'core'        => $core,
			)
		);
	}

	/**
	 * Whether this copy is a WordPress.org build (Pro items shown only as mentions, design 6.6).
	 *
	 * A plugin says so with the plugin array key `'wporg' => bool` (a Pro build passes false, e.g.
	 * `! is_dir( __DIR__ . '/includes/pro' )` inverted). Without the key, a plugin without a licensing
	 * service counts as a WordPress.org build, as before. Filter: `xtfw_plugin_is_wporg( $is, $slug )`.
	 *
	 * @param object $core   Plugin core.
	 * @param object $plugin Plugin declaration.
	 * @return bool
	 */
	public static function wporg_flag( $core, $plugin ) {
		$is = isset( $plugin->wporg ) && null !== $plugin->wporg ? (bool) $plugin->wporg : (bool) $core->is_free();
		return (bool) apply_filters( 'xtfw_plugin_is_wporg', $is, $core->plugin_slug() );
	}

	/**
	 * Slug.
	 *
	 * @return string
	 */
	public function slug() {
		return $this->slug;
	}

	/**
	 * Prefix.
	 *
	 * @return string
	 */
	public function prefix() {
		return $this->prefix;
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name() {
		return $this->name;
	}

	/**
	 * Version.
	 *
	 * @return string
	 */
	public function version() {
		return $this->version;
	}

	/**
	 * Admin page slug.
	 *
	 * @return string
	 */
	public function menu_slug() {
		return $this->menu_slug;
	}

	/**
	 * Parent menu slug.
	 *
	 * @return string
	 */
	public function parent_slug() {
		return $this->parent_slug;
	}

	/**
	 * WordPress.org build.
	 *
	 * @return bool
	 */
	public function is_wporg() {
		return $this->wporg;
	}

	/**
	 * Depends on WooCommerce.
	 *
	 * @return bool
	 */
	public function needs_woocommerce() {
		return $this->woocommerce;
	}

	/**
	 * Main plugin file.
	 *
	 * @return string
	 */
	public function file() {
		return $this->file;
	}

	/**
	 * Text domain.
	 *
	 * @return string
	 */
	public function text_domain() {
		return $this->text_domain;
	}

	/**
	 * The XTFW_Framework instance.
	 *
	 * @return object|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Capability needed to read and change the settings.
	 *
	 * Defaults to manage_woocommerce for WooCommerce plugins (shop managers included) and
	 * manage_options otherwise, the same rule the 2.x plugin tabs use.
	 *
	 * @return string
	 */
	public function capability() {

		$capability = $this->woocommerce ? 'manage_woocommerce' : 'manage_options';

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
		return (string) apply_filters( $this->prefix . '_settings_capability', $capability );
	}
}
