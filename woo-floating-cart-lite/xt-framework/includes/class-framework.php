<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * XT Framework Core class.
 *
 * This class will be extended by XT Plugins and handles all common things between plugins
 *
 * @since      1.0.0
 * @package    XTFW_Framework
 * @subpackage XTFW_Framework/includes
 * @author     XplodedThemes
 *
 * Constructor requires plugin params array:
 *
 * array(
 *   'version'       => 'x.x.x',
 *   'name'          => 'Plugin Name',
 *   'menu_name'     => 'Plugin Menu Name',
 *   'url'           => 'https://xplodedthemes.com/products/plugin-slug',
 *   'icon'          => 'dashicons-icon',
 *   'slug'          => 'slug',
 *   'prefix'        => 'prefix',
 *   'short_prefix'  => 'short_prefix',
 *   'market'        => 'market',
 *   'markets'       => array(
 *      'freemius' => array(
 *          'id' => 0,
 *          'key' => 'public_key',
 *          'url' => 'https://xplodedthemes.com/products/plugin-slug',
 *          'premium_slug'  => 'premium-slug',
 *          'freemium_slug' => 'freemium-slug',
 *      ),
 *      'envato' => array(
 *          'id' => 0,
 *          'url' => 'https://codecanyon.net/item/plugin-slug'
 *      )
 *   ),
 *   'dependencies' => array(
 *      array(
 *          'class' => 'WooCommerce',
 *          'name'  => 'WooCommerce',
 *          'url'   => 'https://en-ca.wordpress.org/plugins/woocommerce/'
 *      ),
 *      ...
 *   ),
 *   'conflicts' => array(
 *      array(
 *          'name'  => 'Plugin Name',
 *          'path' => 'plugin-path/plugin-file.php',
 *      ),
 *      ...
 *   ),
 *   'wc_hpos'      => false // true by default, only applies if plugin depends on WooCommerce
 *   'wc_cart_checkout_blocks' => true // Cart and Checkout blocks compatibility; nothing is declared by default
 *   'top_menu'     => false
 *   'file'         => __FILE__
 * );
 */
// If this file is called directly, abort.
if ( !defined( 'WPINC' ) ) {
    die;
}
/**
 * Static packaging scope used by non-Freemius distributions.
 *
 * Freemius strips the marker method and every guarded call from the generated
 * WordPress.org package. Full source and non-Freemius premium builds retain it
 * so their local access manager continues to initialize normally.
 */
final class XTFW_Package_Scope {
}

// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
if ( !class_exists( 'XT_Framework_Package_Scope', false ) ) {
    class_alias( 'XTFW_Package_Scope', 'XT_Framework_Package_Scope' );
}
// xtfw-legacy-alias:end
abstract class XTFW_Framework {
    /**
     * Var that holds an array of all instances instances loaded
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Framework[] $instances
     */
    private static $_instances = array();

    /**
     * Var that holds the plugin object.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Plugin $plugin
     */
    protected $plugin;

    /**
     * Dependencies Check instance to check if the plugin has passed required dependencies and is ready to be initialised.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Dependencies_Check dependencies_check
     */
    protected $dependencies_check;

    /**
     * Var that holds the framework slug.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string $framework_slug
     */
    protected $framework_slug = 'xt-plugins';

    /**
     * Var that holds the framework name.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string $framework_name
     */
    protected $framework_name = 'XT Plugins Framework';

    /**
     * Var that holds the framework menu name.
     *
     * @since    1.0.0
     * @access   protected
     * @var      string $framework_menu_name
     */
    protected $framework_menu_name = 'XT Plugins';

    /**
     * Framework Notices Instance
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Notices $framework_notices
     */
    protected $framework_notices;

    /**
     * The framework tabs instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Framework_Tabs $framework_tabs
     */
    protected $framework_tabs;

    /**
     * The access manager that's responsible for access management.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Access_Manager|Freemius $access_manager
     */
    protected $access_manager;

    /**
     * Base hooks responsible plugin activation, deactivation and uninstall hooks
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Base_Hooks $plugin_base_hooks
     */
    protected $plugin_base_hooks;

    /**
     * Admin Notices Instance
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Notices $plugin_notices
     */
    protected $plugin_notices;

    /**
     * Frontend Notices Instance
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Notices $plugin_frontend_notices
     */
    protected $plugin_frontend_notices;

    /**
     * Admin Messages Instance
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Admin_Messages $admin_messages
     */
    protected $admin_messages;

    /**
     * The system status instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_System_Status $system_status
     */
    protected $system_status;

    /**
     * The plugin locale instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_i18n $plugin_locale
     */
    protected $plugin_locale;

    /**
     * The plugin migrations instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Migration $plugin_migrations
     */
    protected $plugin_migrations;

    /**
     * The plugin revie notice instance.
     *
     * @since    2.0.3
     * @access   protected
     * @var      XTFW_Review_Notice $plugin_review_notice
     */
    protected $plugin_review_notice;

    /**
     * The plugin modules.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Modules $modules
     */
    protected $modules;

    /**
     * The plugin customizer instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Customizer $customizer
     */
    protected $customizer;

    /**
     * The settings instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Settings $settings
     */
    protected $settings;

    /**
     * The admin tabs instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Plugin_Tabs $plugin_tabs
     */
    protected $plugin_tabs;

    /**
     * Is network activated
     *
     * @since    1.0.0
     * @access   protected
     * @var      bool $is_network_active
     */
    protected $is_network_active = null;

    /**
     * The Ajax instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Ajax $ajax
     */
    protected $ajax;

    /**
     * The WC Ajax instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_WC_Ajax $wc_ajax
     */
    protected $wc_ajax;

    /**
     * The Cache instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Cache $cache
     */
    protected $cache;

    /**
     * The Transient instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XTFW_Transient $transient
     */
    protected $transient;

    /**
     * Var that holds the public class instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      Object $frontend
     */
    protected $frontend;

    /**
     * Var that holds the admin class instance.
     *
     * @since    1.0.0
     * @access   protected
     * @var      Object $backend
     */
    protected $backend;

    /**
     * Framework 3 services (settings schema, store, modules, admin app), when the plugin declares a schema.
     *
     * @since    3.0.0
     * @access   protected
     * @var      \XTFW\Core\Services|null $v3
     */
    protected $v3;

    /**
     * Framework 3 declaration from the plugin array: schema source and required framework version.
     *
     * @since    3.0.0
     * @access   protected
     * @var      array $v3_declaration
     */
    protected $v3_declaration = array(
        'schema'             => null,
        'requires_framework' => '',
    );

    /**
     * Free/Pro gate (Framework 3).
     *
     * @since    3.0.0
     * @access   protected
     * @var      \XTFW\Access\Gate|null $gate
     */
    protected $gate;

    /**
     * Define the core functionality of the plugin.
     *
     * Set the plugin name and the plugin version that can be used throughout the plugin.
     * Load the dependencies, define the locale, and set the hooks for the admin area and
     * the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function __construct( $params ) {
        if ( self::instance_exists( $params['slug'] ) ) {
            return self::get_instance( $params['slug'] );
        }
        $this->init_plugin( $params );
        add_action( 'plugins_loaded', array($this, 'bootstrap') );
        add_action( 'plugins_loaded', function () {
            if ( $this->plugins_loaded() ) {
                return;
            }
            do_action( 'xtfw_plugins_loaded' );
        }, 999 );
        add_action( 'init', array($this, 'init') );
        return $this;
    }

    // --------- INIT METHODS ------------- //
    /**
     * Initialize plugin instance from params
     *
     * @param $params
     * @since    1.0.0
     * @access   private
     */
    private function init_plugin( $params ) {
        if ( empty( $this->plugin ) ) {
            if ( is_array( $params ) ) {
                $this->v3_declaration = array(
                    'schema'             => ( isset( $params['schema'] ) ? $params['schema'] : null ),
                    'requires_framework' => ( isset( $params['requires_framework'] ) ? (string) $params['requires_framework'] : '' ),
                );
            }
            $this->plugin = new XTFW_Plugin($params);
            // Register the plugin globally
            self::register_instance( $this->plugin->slug, $this );
            $this->init_base_hooks();
        }
    }

    /**
     * Bootstrap plugin
     *
     * @since    1.0.0
     * @access   public
     */
    public function bootstrap() {
        $this->init_plugin_notices();
        $this->init_conflicts_check();
        $this->init_dependencies_check();
        if ( !$this->plugin_dependencies()->passed() ) {
            // Nothing of the plugin loads: its address says what is missing instead of "page does not exist".
            \XTFW\Admin\Requirement::register( $this );
        } else {
            \XTFW\Admin\Requirement::returning();
            if ( $this->plugin_dependencies()->depends_on( 'WooCommerce' ) ) {
                add_action( 'before_woocommerce_init', array($this, 'wc_declare_compatibility') );
            }
            $this->load_framework();
            if ( !$this->framework_requirement_met() ) {
                // An older framework copy is running: this plugin needs a newer one, so it stays idle.
                add_action( 'admin_notices', array(__CLASS__, 'framework_requirement_notice') );
                add_action( 'network_admin_notices', array(__CLASS__, 'framework_requirement_notice') );
                \XTFW\Admin\Requirement::register( $this );
                return;
            }
            $this->load_plugin();
        }
    }

    /**
     * Is the running framework new enough for this plugin ('requires_framework' in the plugin array).
     *
     * @since    3.0.0
     * @return   bool
     */
    public function framework_requirement_met() {
        $required = $this->v3_declaration['requires_framework'];
        return '' === $required || version_compare( XTFW_VERSION, $required, '>=' );
    }

    /**
     * One admin notice, whatever the number of plugins waiting for a newer framework.
     *
     * @since    3.0.0
     */
    public static function framework_requirement_notice() {
        static $shown = false;
        if ( $shown || !current_user_can( 'activate_plugins' ) ) {
            return;
        }
        $shown = true;
        $names = array();
        foreach ( self::instances() as $instance ) {
            if ( !$instance->framework_requirement_met() ) {
                $names[] = $instance->plugin_name();
            }
        }
        $text = sprintf( 
            /* translators: 1: plugin names, 2: running framework version. */
            __( 'Update your other XT plugins: %1$s needs a newer XT Framework than the one they load (%2$s), so it is paused until they are updated.', 'xt-framework' ),
            implode( ', ', $names ),
            XTFW_VERSION
         );
        if ( class_exists( '\\XTFW\\Notices\\Stack' ) && \XTFW\Notices\Stack::collecting() ) {
            \XTFW\Notices\Stack::add( array(
                'id'      => 'xtfw_framework_' . md5( $text ),
                'icon'    => \XTFW\Notices\Stack::mark(),
                'tone'    => 'warning',
                'text'    => esc_html( $text ),
                'problem' => true,
            ) );
            return;
        }
        printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $text ) );
    }

    public function init() {
    }

    /**
     * Check if framework already loaded
     *
     * @since    1.0.0
     * @access   public
     * @return   bool
     */
    public function framework_loaded() {
        return did_action( 'xtfw_loaded' );
    }

    /**
     * Check if all XT plugins have already loaded
     *
     * @since    1.0.0
     * @access   public
     * @return   bool
     */
    public function plugins_loaded() {
        return did_action( 'xtfw_plugins_loaded' );
    }

    /**
     * Load Framework
     *
     * @since    1.0.0
     * @access   public
     */
    public function load_framework() {
        if ( $this->framework_loaded() ) {
            return;
        }
        if ( is_admin() ) {
            add_action( 'admin_enqueue_scripts', array($this, 'enqueue_framework_assets'), 1 );
            add_action( 'admin_enqueue_scripts', array($this, 'register_common_assets'), 1 );
            // XT admin screens cut the link to a cross-origin opener (COOP same-origin-allow-popups).
            if ( class_exists( '\\XTFW\\Admin\\Isolation' ) ) {
                \XTFW\Admin\Isolation::register();
            }
            $this->init_framework_notices();
            $this->init_recommended_plugins();
            $this->init_system_status();
            $this->init_admin_messages();
            $this->init_framework_tabs();
        }
        do_action( 'xtfw_loaded' );
    }

    /**
     * Load Plugin
     *
     * @since    1.0.0
     * @access   public
     */
    public function load_plugin() {
        if ( !is_admin() ) {
            add_action( 'wp_enqueue_scripts', array($this, 'register_common_assets'), 1 );
        }
        $this->init_cache();
        $this->init_transient();
        $this->init_plugin_frontend_notices();
        $this->init_access_manager();
        $this->init_plugin_locale();
        $this->require_functions();
        $this->require_classes();
        $this->init_classes();
        $this->init_modules();
        $this->init_customizer();
        $this->init_settings();
        $this->init_ajax();
        $this->init_wc_ajax();
        if ( is_admin() ) {
            $this->init_plugin_tabs();
            $this->init_plugin_migrations();
            $this->init_plugin_review_notice();
        }
        $this->init_v3();
    }

    /**
     * Does the plugin declare a Framework 3 settings schema (plugin array key or filter).
     *
     * @since    3.0.0
     * @return   bool
     */
    public function has_schema() {
        return !empty( $this->v3_declaration['schema'] ) || has_filter( $this->plugin_prefix( 'settings_schema' ) );
    }

    /**
     * Start the Framework 3 services when the plugin declares a schema. Plugins without one load no v3 code.
     *
     * @since    3.0.0
     */
    public function init_v3() {
        if ( !empty( $this->v3 ) || !$this->has_schema() ) {
            return;
        }
        $this->v3 = new \XTFW\Core\Services(\XTFW\Core\Plugin_Context::from_core( $this ), $this->v3_declaration['schema'], $this->gate());
        $this->v3->boot();
    }

    /**
     * Framework 3 services.
     *
     * @since    3.0.0
     * @return   \XTFW\Core\Services|null
     */
    public function v3() {
        return $this->v3;
    }

    /**
     * Settings schema (Framework 3).
     *
     * @since    3.0.0
     * @return   \XTFW\Settings\Schema|null
     */
    public function schema() {
        return ( $this->v3 ? $this->v3->schema() : null );
    }

    /**
     * Settings store (Framework 3).
     *
     * @since    3.0.0
     * @return   \XTFW\Settings\Store|null
     */
    public function options() {
        return ( $this->v3 ? $this->v3->store() : null );
    }

    /**
     * Modules registry (Framework 3). Named to leave the 2.x modules() accessor (XTFW_Modules) unchanged.
     *
     * @since    3.0.0
     * @return   \XTFW\Modules\Registry|null
     */
    public function modules_v3() {
        return ( $this->v3 ? $this->v3->modules() : null );
    }

    /**
     * Free/Pro gate over the plugin's access manager (Free when it has none).
     *
     * @since    3.0.0
     * @return   \XTFW\Access\Gate
     */
    public function gate() {
        if ( empty( $this->gate ) ) {
            $this->gate = new \XTFW\Access\Gate(function () {
                return $this->access_manager();
            }, $this->plugin_prefix(), function () {
                return \XTFW\Core\Plugin_Context::wporg_flag( $this, $this->plugin() );
            });
        }
        return $this->gate;
    }

    /**
     * Enqueue framework assets
     *
     * @since    1.0.0
     * @access   private
     */
    public function enqueue_framework_assets() {
        // Registered on every admin screen, loaded on XT screens only. A heading, help tip or notice printed
        // on another screen (the product editor, the Plugins screen) asks for it itself.
        wp_register_style(
            'xtfw',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/admin.css',
            array(),
            XTFW_VERSION,
            'all'
        );
        if ( self::is_xt_screen() ) {
            wp_enqueue_style( 'xtfw' );
        }
    }

    /**
     * Is this one of XT's own admin screens (the XT Plugins menu, a plugin's settings and account pages).
     *
     * @since    3.0.0.61.1
     * @return   bool
     */
    public static function is_xt_screen() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
        $page = ( isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
        return '' !== $page && \XTFW\Admin\Isolation::is_xt_page( $page, \XTFW\Admin\Isolation::slugs() );
    }

    /**
     * Register common assets for on demand plugin use
     *
     * @since    1.0.0
     * @access   private
     */
    public function register_common_assets() {
        // Register common styles for on demand plugin use
        wp_register_style(
            'xt-icons',
            xtfw_dir_url( XTFW_DIR_CUSTOMIZER ) . '/controls/xt_icons/css/xt-icons.css',
            array(),
            XTFW_VERSION
        );
        wp_register_style(
            'xt-jquery-ui',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/jquery-ui/jquery-ui.css',
            array(),
            XTFW_VERSION
        );
        wp_register_style(
            'xt-jquery-tiptip',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/jquery.tiptip.css',
            array(),
            XTFW_VERSION
        );
        wp_register_style(
            'xt-jquery-select2',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/jquery.select2.css',
            array(),
            XTFW_VERSION
        );
        wp_register_style(
            'xt-follow',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/xt-follow.css',
            array(),
            XTFW_VERSION
        );
        // Register common scripts for on demand plugin use
        wp_register_script(
            'xt-jquery-ajaxqueue',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/jquery.ajaxqueue-min.js',
            array('jquery'),
            XTFW_VERSION,
            true
        );
        wp_register_script(
            'xt-jquery-touch',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/jquery.touch-min.js',
            array('jquery'),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-jquery-tiptip',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/jquery.tiptip-min.js',
            array('jquery'),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-jquery-inline-confirm',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/jquery.inline-confirm-min.js',
            array('jquery'),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-jquery-select2',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/jquery.select2-min.js',
            array('jquery'),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-color-picker',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/wp-color-picker-alpha-min.js',
            array('wp-color-picker'),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-sticky-sidebar',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/sticky-sidebar-min.js',
            array(),
            XTFW_VERSION,
            false
        );
        wp_register_script(
            'xt-follow',
            xtfw_dir_url( XTFW_DIR_ASSETS ) . '/js/xt-follow-min.js',
            array(),
            XTFW_VERSION,
            false
        );
        wp_register_style(
            'xtfw-inline',
            false,
            array(),
            XTFW_VERSION
        );
        wp_register_script(
            'xtfw-inline',
            false,
            array('jquery'),
            XTFW_VERSION,
            false
        );
        if ( !is_admin() ) {
            // Touch detection needs no jQuery: a dependency-free head script, so the storefront
            // no longer loads jQuery in the <head> just for this.
            if ( !wp_script_is( 'xtfw-head', 'registered' ) ) {
                wp_register_script(
                    'xtfw-head',
                    false,
                    array(),
                    XTFW_VERSION,
                    false
                );
                wp_add_inline_script( 'xtfw-head', '
                    window.XT = (typeof window.XT !== "undefined") ? window.XT : {};

                    XT.isTouchDevice = function () {
                        return ("ontouchstart" in document.documentElement);
                    };

                    document.documentElement.classList.add(XT.isTouchDevice() ? "xtfw-touchevents" : "xtfw-no-touchevents");
                ' );
            }
            wp_enqueue_script( 'xtfw-head' );
            wp_enqueue_style( 'xtfw-inline' );
            // xtfw-inline (which depends on jQuery) is only printed when something attached code to it.
            add_action( 'wp_head', array($this, 'maybe_enqueue_inline_script'), 8 );
            add_action( 'wp_footer', array($this, 'maybe_enqueue_inline_script'), 19 );
            return;
        }
        // As on the storefront: printed only when something attached code to them.
        wp_enqueue_style( 'xtfw-inline' );
        add_action( 'admin_print_scripts', array($this, 'maybe_enqueue_inline_script'), 8 );
        add_action( 'admin_print_footer_scripts', array($this, 'maybe_enqueue_inline_script'), 5 );
    }

    /**
     * Print xtfw-inline (and its jQuery dependency) only when code was attached to it,
     * checked just before WordPress prints the head scripts and again before the footer scripts.
     *
     * @since    2.6.0
     * @access   public
     */
    public function maybe_enqueue_inline_script() {
        $scripts = wp_scripts();
        if ( wp_script_is( 'xtfw-inline', 'enqueued' ) || !wp_script_is( 'xtfw-inline', 'registered' ) ) {
            return;
        }
        if ( $scripts->get_data( 'xtfw-inline', 'before' ) || $scripts->get_data( 'xtfw-inline', 'after' ) ) {
            wp_enqueue_script( 'xtfw-inline' );
        }
    }

    /**
     * Initialize Admin Notices
     *
     * @since    1.0.0
     * @access   public
     */
    public function init_framework_notices() {
        if ( empty( $this->framework_notices ) ) {
            $this->framework_notices = new XTFW_Notices($this->framework_slug(), $this->framework_menu_name());
            $this->framework_notices->set_context( array(
                'icon' => xtfw_dir_url( XTFW_DIR . '/assets/images' ) . '/xt-mark.svg',
            ) );
        }
    }

    /**
     * Initialize Admin Notices
     *
     * @since    1.0.0
     * @access   public
     */
    public function init_plugin_notices() {
        if ( empty( $this->plugin_notices ) ) {
            $this->plugin_notices = new XTFW_Notices($this->plugin_slug(), $this->plugin_name());
            $this->plugin_notices->set_core( $this );
        }
    }

    /**
     * Initialize Cache
     *
     * @since    1.0.0
     */
    public function init_cache() {
        if ( empty( $this->cache ) ) {
            $this->cache = new XTFW_Cache($this->plugin_short_prefix());
        }
    }

    /**
     * Initialize Transient
     *
     * @since    1.0.0
     */
    public function init_transient() {
        if ( empty( $this->transient ) ) {
            $this->transient = new XTFW_Transient($this->plugin_short_prefix());
        }
    }

    /**
     * Initialize Frontend Notices
     *
     * @since    1.0.0
     * @access   public
     */
    public function init_plugin_frontend_notices() {
        if ( empty( $this->plugin_frontend_notices ) ) {
            $is_plugin_for_woocommerce = $this->plugin_dependencies()->depends_on( 'WooCommerce' );
            $this->plugin_frontend_notices = new XTFW_Notices(
                $this->plugin_slug(),
                null,
                true,
                $is_plugin_for_woocommerce
            );
        }
    }

    /**
     * Check if conflict plugins are active, if yes, disabled them and show error notice
     *
     * @since    1.0.0
     */
    public function init_conflicts_check() {
        new XTFW_Conflicts_Check($this);
    }

    /**
     * Check if required plugin dependencies are loaded, if not, show error notice
     *
     * @since    1.0.0
     */
    public function init_dependencies_check() {
        if ( empty( $this->dependencies_check ) ) {
            $this->dependencies_check = new XTFW_Dependencies_Check($this);
        }
    }

    /**
     * Initialize the Access Manager
     *
     * @since    1.0.0
     * @access   protected
     */
    /**
     * Save the Freemius SDK entries of XT plugins that Freemius only holds in memory.
     *
     * Freemius lists every SDK copy in the `fs_active_plugins` option, but writes a copy's entry only
     * when that copy becomes the newest or is activated. When another plugin already holds the newest
     * SDK, an XT plugin's entry stays unsaved, and on every request Freemius looks the plugin up again
     * by rereading every plugin's header (WooCommerce makes it drop WordPress' plugin cache each time):
     * tens of milliseconds per XT plugin. Missing or stale entries are saved once; the newest-SDK record
     * is left to Freemius.
     *
     * @since    3.0.0
     */
    protected static function save_freemius_sdk_entries() {
        global $fs_active_plugins;
        if ( !is_object( $fs_active_plugins ) || empty( $fs_active_plugins->plugins ) || !is_array( $fs_active_plugins->plugins ) ) {
            return;
        }
        $stored = get_option( 'fs_active_plugins' );
        if ( !is_object( $stored ) || !isset( $stored->plugins ) || !is_array( $stored->plugins ) || empty( $stored->abspath ) || ABSPATH !== $stored->abspath ) {
            return;
        }
        $changed = false;
        foreach ( $fs_active_plugins->plugins as $sdk_path => $entry ) {
            if ( !is_object( $entry ) || empty( $entry->version ) || empty( $entry->plugin_path ) ) {
                continue;
            }
            if ( !isset( $stored->plugins[$sdk_path] ) || !is_object( $stored->plugins[$sdk_path] ) || $stored->plugins[$sdk_path]->version !== $entry->version ) {
                $stored->plugins[$sdk_path] = $entry;
                $changed = true;
            }
        }
        if ( $changed ) {
            update_option( 'fs_active_plugins', $stored );
        }
    }

    protected function init_access_manager() {
        if ( !empty( $this->access_manager ) || $this->is_free() ) {
            return;
        }
        if ( $this->is_freemius() ) {
            $this->access_manager = $this->freemius_access_manager();
            self::save_freemius_sdk_entries();
            // A plugin whose licensing service could not start (placeholder IDs, missing SDK) runs as a free plugin
            // instead of taking every XT plugin on the site down with a fatal error.
            if ( !is_object( $this->access_manager ) ) {
                $this->access_manager = null;
                $this->plugin()->market = 'wordpress';
                // every later is_freemius()/is_free() check now agrees
                return;
            }
            $this->access_manager->add_filter( 'hide_account_tabs', '__return_true' );
            $this->access_manager->add_filter(
                'is_submenu_visible',
                array($this, 'is_submenu_visible'),
                10,
                2
            );
            // Purchase tracking lives in its own file, which WordPress.org packages leave out.
            if ( class_exists( 'XTFW_Checkout_Tracking' ) ) {
                new XTFW_Checkout_Tracking($this, $this->access_manager);
            }
            $this->access_manager->add_filter( 'freemius_pricing_js_path', array($this, 'pricing_js_path') );
            // No paid plan on sale yet (new plugins): "Pro is on its way" instead of a blank pricing app.
            if ( class_exists( '\\XTFW\\Admin\\Pro_Soon' ) ) {
                \XTFW\Admin\Pro_Soon::attach( $this, $this->access_manager );
            }
            // 'quiet_notices' in the plugin array: Freemius' notices too stay on the plugin's own pages.
            if ( class_exists( '\\XTFW\\Admin\\Quiet' ) ) {
                \XTFW\Admin\Quiet::attach( $this, $this->access_manager );
            }
            $this->access_manager->add_filter( 'hide_freemius_powered_by', '__return_true' );
            $this->access_manager->add_filter( 'hide_billing_and_payments_info', '__return_true' );
            // A local icon, so the SDK never falls back to fetching one (WordPress.org has none for
            // new plugins, which left a broken image on the opt-in, account and pricing screens).
            $this->access_manager->add_filter( 'plugin_icon', array($this, 'freemius_icon_path') );
            //            $this->access_manager->add_filter('default_currency', function() {
            //                return 'auto';
            //            });
            // Translations must not load before init.
            $override_i18n = function () {
                $this->access_manager->override_i18n( array(
                    'contact-us' => esc_html__( "Support", 'xt-framework' ),
                ) );
            };
            if ( did_action( 'init' ) ) {
                $override_i18n();
            } else {
                add_action( 'init', $override_i18n, 0 );
            }
            // Signal that Freemius SDK was initiated.
            // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
            do_action( $this->plugin_short_prefix( 'fs_loaded' ) );
            // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        } else {
            $this->access_manager = new XTFW_Package_Scope();
        }
    }

    public function is_submenu_visible( $is_visible, $menu_id ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only menu routing.
        $page = ( !empty( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
        $is_admin_tab = !empty( $page ) && strpos( $page, $this->plugin_slug() ) !== false;
        if ( !$is_admin_tab ) {
            $is_visible = false;
        }
        if ( $menu_id === 'affiliation' ) {
            $is_visible = false;
        }
        return $is_visible;
    }

    /**
     * XT's pricing page bundle when the package ships it; WordPress.org packages leave it out (it
     * bundles its own React), so the Freemius SDK's default pricing page loads there instead.
     *
     * @param string $default_path The SDK's pricing script.
     * @return string
     */
    public function pricing_js_path( $default_path = '' ) {
        $path = XTFW_DIR . '/dist/pricing/freemius-pricing.js';
        return ( '' === $default_path || is_readable( $path ) ? $path : $default_path );
    }

    /**
     * Load Freemius License Manager
     *
     * @return Freemius
     * @since    1.0.0
     */
    protected abstract function freemius_access_manager();

    /**
     * Plugin base hooks to handle activation, deactivation and uninstall
     */
    public function init_base_hooks() {
        if ( empty( $this->plugin_base_hooks ) ) {
            $this->plugin_base_hooks = new XTFW_Base_Hooks($this);
        }
    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * Uses the XTFW_i18n class in order to set the domain and to register the hook
     * with WordPress.
     *
     * @since    1.0.0
     * @access   private
     */
    private function init_plugin_locale() {
        if ( empty( $this->plugin_locale ) ) {
            $this->plugin_locale = new XTFW_i18n($this->plugin_data( 'TextDomain' ), $this->plugin_file());
        }
    }

    /**
     * Initialize plugin customizer
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_customizer() {
        if ( empty( $this->customizer ) && has_filter( $this->plugin_prefix( 'customizer_fields' ) ) ) {
            $this->customizer = new XTFW_Customizer($this);
        }
    }

    /**
     * Initialize settings
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_settings() {
        if ( empty( $this->settings ) && has_filter( $this->plugin_prefix( 'setting_tabs' ) ) ) {
            $this->settings = new XTFW_Settings($this);
        }
    }

    /**
     * Initialize framework tabs
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_framework_tabs() {
        if ( $this->total_instances_within_framework() === 0 ) {
            return;
        }
        if ( empty( $this->framework_tabs ) ) {
            $this->framework_tabs = XTFW_Framework_Tabs::instance( $this );
        }
    }

    /**
     * Initialize plugin admin tabs
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_plugin_tabs() {
        $this->plugin_tabs = new XTFW_Plugin_Tabs($this);
    }

    /**
     * Initialize system status tabs
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_system_status() {
        if ( empty( $this->system_status ) ) {
            $this->system_status = XTFW_System_Status::instance( $this );
        }
    }

    /**
     * Initialize migrations
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_plugin_migrations() {
        if ( empty( $this->plugin_migrations ) ) {
            $this->plugin_migrations = new XTFW_Migration($this);
        }
    }

    /**
     * Initialize Recommended Plugins
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_recommended_plugins() {
        XTFW_Recommended_Plugins::instance( $this );
    }

    /**
     * Initialize Plugin Review Notice
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_plugin_review_notice() {
        if ( empty( $this->plugin_review_notice ) && !$this->plugin()->premium_only() && !empty( $this->plugin()->market_product()->freemium_slug ) ) {
            $this->plugin_review_notice = new XTFW_Review_Notice($this);
        }
    }

    /**
     * Initialize Admin Messages
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_admin_messages() {
        if ( empty( $this->admin_messages ) ) {
            $this->admin_messages = new XTFW_Admin_Messages($this);
        }
    }

    /**
     * Initialize plugin Ajax events
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_ajax() {
        if ( empty( $this->ajax ) && (has_filter( $this->plugin_prefix( 'ajax_add_events' ) ) || has_filter( $this->plugin_prefix( 'ajax_remove_events' ) )) ) {
            $this->ajax = new XTFW_Ajax($this);
        }
    }

    /**
     * Initialize plugin WC Ajax events
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_wc_ajax() {
        if ( empty( $this->wc_ajax ) && $this->plugin_dependencies()->depends_on( 'WooCommerce' ) && (has_filter( $this->plugin_prefix( 'wc_ajax_add_events' ) ) || has_filter( $this->plugin_prefix( 'wc_ajax_remove_events' ) )) && function_exists( 'wc' ) ) {
            $this->wc_ajax = new XTFW_WC_Ajax($this);
        }
    }

    /**
     * Load the required functions for this plugin.
     *
     * @param $path
     * @param array $exclude
     * @since    1.0.0
     * @access   private
     */
    protected function require_files( $path, $exclude = array() ) {
        $files = glob( $path );
        if ( empty( $files ) ) {
            return;
        }
        usort( $files, 'xtfw_sort_pro_files' );
        foreach ( $files as $filename ) {
            if ( !empty( $exclude ) && in_array( basename( $filename ), $exclude ) ) {
                continue;
            }
            require_once $filename;
        }
    }

    /**
     * Load the required functions for this plugin.
     *
     * @param string $base_path
     * @since    1.0.0
     * @access   private
     */
    protected function require_functions( $base_path = '' ) {
        /**
         * Require common functions responsible for defining all common actions
         * side of the site.
         */
        $this->require_files( $this->plugin_path( $base_path, 'functions-*.php' ) );
        /**
         * Require admin functions
         */
        $this->require_files( $this->plugin_path( $base_path . '/admin', 'functions-*.php' ) );
        /**
         * Require public functions
         */
        $this->require_files( $this->plugin_path( $base_path . '/public', 'functions-*.php' ) );
    }

    /**
     * Load the required classes for this plugin.
     *
     * @param string $base_path
     * @since    1.0.0
     * @access   private
     */
    protected function require_classes( $base_path = '' ) {
        /**
         * Require common classes responsible for defining all common actions
         * side of the site.
         */
        $this->require_files( $this->plugin_path( $base_path, 'class-*.php' ), array('class-core.php') );
        /**
         * Require widget classes responsible for defining all widgets.
         */
        $this->require_files( $this->plugin_path( $base_path . '/widgets', 'class-*.php' ) );
        /**
         * Require admin classes responsible for defining all admin actions.
         */
        $this->require_files( $this->plugin_path( $base_path . '/admin', 'class-*.php' ) );
        /**
         * Require public classes responsible for defining all public actions
         * side of the site.
         */
        $this->require_files( $this->plugin_path( $base_path . '/public', 'class-*.php' ) );
    }

    /**
     * Initialize plugin modules
     *
     * @since    1.0.0
     * @access   private
     */
    public function init_modules() {
        if ( empty( $this->modules ) && has_filter( $this->plugin_prefix( 'modules' ) ) ) {
            $this->modules = new XTFW_Modules($this);
        }
    }

    /**
     * Init main plugin classes
     *
     * @since    1.0.0
     * @access   protected
     */
    protected function init_classes() {
        $className = get_class( $this ) . '_Admin';
        $classNamePro = get_class( $this ) . '_Admin_Pro';
        if ( empty( $this->backend ) ) {
            if ( class_exists( $classNamePro ) ) {
                $this->backend = new $classNamePro($this);
            } else {
                if ( class_exists( $className ) ) {
                    $this->backend = new $className($this);
                }
            }
        }
        $className = get_class( $this ) . '_Public';
        $classNamePro = get_class( $this ) . '_Public_Pro';
        if ( empty( $this->frontend ) ) {
            if ( class_exists( $classNamePro ) ) {
                $this->frontend = new $classNamePro($this);
            } else {
                if ( class_exists( $className ) ) {
                    $this->frontend = new $className($this);
                }
            }
        }
    }

    // --------- GETTERS ------------- //
    /**
     * The name of the framework
     *
     * @return    string    The name of the framework.
     * @since     1.0.0
     */
    public function framework_name() {
        return $this->framework_name;
    }

    /**
     * The menu name of the framework
     *
     * @return    string    The menu name of the framework.
     * @since     1.0.0
     */
    public function framework_menu_name() {
        return $this->framework_menu_name;
    }

    /**
     * The slug of the framework used to uniquely identify it
     *
     * @return    string    The slug of the framework.
     * @since     1.0.0
     */
    public function framework_slug( $suffix = null ) {
        return $this->framework_slug . (( !empty( $suffix ) ? '-' . $suffix : '' ));
    }

    /**
     * Get framework icon
     *
     * @since    1.0.0
     * @access   private
     */
    public function framework_icon() {
        return xtfw_dir_url( XTFW_DIR_ADMIN_TABS_ASSETS ) . '/images/icon.svg';
    }

    /**
     * Get framework logo
     *
     * @since    1.0.0
     * @access   private
     */
    public function framework_logo() {
        return xtfw_dir_url( XTFW_DIR_ADMIN_TABS_ASSETS ) . '/images/logo.svg';
    }

    /**
     * The framework admin URL
     *
     * @param string $slug
     * @param array|null $params
     * @param bool $network
     *
     * @return    string    The framework admin url.
     * @since     1.0.0
     */
    public function framework_admin_url( $slug = '', $params = null, $network = false ) {
        $admin_url_function = ( $network ? 'network_admin_url' : 'admin_url' );
        $url = $admin_url_function( 'admin.php?page=' . $this->framework_slug( $slug ) );
        if ( !empty( $params ) ) {
            $url = add_query_arg( $params, $url );
        }
        return $url;
    }

    /**
     * The framework network admin URL
     *
     * @param string $slug
     * @param array|null $params
     *
     * @return    string    The framework network admin url.
     * @since     1.0.0
     */
    public function framework_network_admin_url( $slug = '', $params = null ) {
        return $this->framework_admin_url( $slug, $params, true );
    }

    /**
     * The framework self admin URL based on context
     *
     * @param string $slug
     * @param array|null $params
     *
     * @return    string    The framework context admin url.
     * @since     1.0.0
     */
    public function framework_self_admin_url( $slug = '', $params = null ) {
        return $this->framework_admin_url( $slug, $params, is_network_admin() );
    }

    /**
     * Check is current page is framework admin URL
     *
     * @param string $slug
     *
     * @return    bool
     * @since     1.0.0
     */
    public function framework_is_admin_url( $slug = '' ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
        $page = ( !empty( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
        return $page === $this->framework_slug( $slug );
    }

    /**
     * The plugin info
     *
     * @return    XTFW_Plugin    The plugin info.
     * @since     1.0.0
     */
    public function plugin() {
        return $this->plugin;
    }

    /**
     * The name of the plugin
     *
     * @return    string    The name of the plugin.
     * @since     1.0.0
     */
    public function plugin_name() {
        return $this->plugin()->name;
    }

    /**
     * The menu name of the plugin
     *
     * @return    string    The menu name of the plugin.
     * @since     1.0.0
     */
    public function plugin_menu_name() {
        return $this->plugin()->menu_name;
    }

    /**
     * The slug of the plugin used to uniquely identify it within the context of
     * WordPress and to define internationalization functionality.
     *
     * @param string $suffix
     *
     * @return    string    The slug of the plugin.
     * @since     1.0.0
     */
    public function plugin_slug( $suffix = null ) {
        return $this->plugin()->slug . (( !empty( $suffix ) ? '-' . $suffix : '' ));
    }

    /**
     * Generate plugin id based on plugin short prefix
     *
     * @return    string    id.
     * @since     1.0.0
     */
    public function plugin_id() {
        return $this->plugin()->short_prefix;
    }

    /**
     * Generate plugin prefix for hooks or ids based on plugin prefix
     *
     * @param string $suffix
     *
     * @return    string    prefix.
     * @since     1.0.0
     */
    public function plugin_prefix( $suffix = null ) {
        return $this->plugin()->prefix . (( !empty( $suffix ) ? '_' . $suffix : '' ));
    }

    /**
     * Generate plugin prefix for hooks or ids based on plugin short prefix
     *
     * @param string $suffix
     *
     * @return    string    prefix.
     * @since     1.0.0
     */
    public function plugin_short_prefix( $suffix = null ) {
        return $this->plugin()->short_prefix . (( !empty( $suffix ) ? '_' . $suffix : '' ));
    }

    /**
     * The icon file Freemius shows for this plugin: the plugin's own `assets/icon-256x256.png`,
     * else the 2.x `admin/assets/images/icon.png`, else the framework's own copy, else the XT mark.
     *
     * @return string Absolute path.
     */
    public function freemius_icon_path() {
        $dir = dirname( $this->plugin()->file );
        foreach ( array('/assets/icon-256x256.png', '/assets/images/icon.png', '/admin/assets/images/icon.png') as $icon ) {
            if ( is_readable( $dir . $icon ) ) {
                return $dir . $icon;
            }
        }
        // The icon the framework carries for every XT plugin (the XT dashboard shows the same).
        $shared = XTFW_DIR . '/assets/images/plugins/' . $this->plugin_slug() . '.webp';
        return ( is_readable( $shared ) ? $shared : XTFW_DIR . '/assets/images/xt-mark.svg' );
    }

    /**
     * URL of the plugin's icon for admin notices and chips: the same file Freemius shows
     * (`assets/icon-256x256.png`, else the 2.x `admin/assets/images/icon.png`, else the framework's
     * own copy, else the XT mark).
     *
     * @return string URL (not escaped).
     */
    public function plugin_icon_url() {
        $file = $this->plugin()->file;
        $dir = dirname( $file );
        foreach ( array('assets/icon-256x256.png', 'assets/images/icon.png', 'admin/assets/images/icon.png') as $icon ) {
            if ( is_readable( $dir . '/' . $icon ) ) {
                return plugin_dir_url( $file ) . $icon;
            }
        }
        $shared = '/plugins/' . $this->plugin_slug() . '.webp';
        return xtfw_dir_url( XTFW_DIR . '/assets/images' ) . (( is_readable( XTFW_DIR . '/assets/images' . $shared ) ? $shared : '/xt-mark.svg' ));
    }

    /**
     * The dashicon of the plugin
     *
     * @return    string    The name of the plugin.
     * @since     1.0.0
     */
    public function plugin_icon() {
        return $this->plugin()->icon;
    }

    /**
     * Retrieve the version number of the plugin.
     *
     * @return    string    The version number of the plugin.
     * @since     1.0.0
     */
    public function plugin_version() {
        return $this->plugin()->version;
    }

    /**
     * Retrieve the version number of the framework.
     *
     * @return    string    The version number of the framework.
     * @since     1.0.0
     */
    public function framework_version() {
        return XTFW_VERSION;
    }

    /**
     * Retrieve the version number of the current plugin framework.
     *
     * @return    string    The version number of the framework.
     * @since     1.0.0
     */
    public function plugin_framework_version() {
        $readme_file = $this->plugin_framework_path( '/', 'start.php' );
        $data = file_get_contents(
            $readme_file,
            false,
            null,
            0,
            450
        );
        preg_match( '/\\$this_fw_version.=.\'(.+?)\'\\;/', $data, $match );
        return ( !empty( $match[1] ) ? trim( $match[1] ) : '1.0.0' );
    }

    /**
     * Check if current plugin framework version is the latest compared to the active framework version.
     *
     * @return    string    The version number of the framework.
     * @since     1.0.0
     */
    public function plugin_is_latest_framework_version() {
        $fw_version = $this->framework_version();
        $plugin_fw_version = $this->plugin_framework_version();
        return version_compare( $plugin_fw_version, $fw_version, '>=' );
    }

    /**
     * The plugin file
     *
     * @return    string    The plugin file.
     * @since     1.0.0
     */
    public function plugin_file() {
        return $this->plugin()->file;
    }

    /**
     * The plugin directory
     *
     * @return    string    The plugin directory.
     * @since     1.0.0
     */
    public function plugin_dir() {
        return basename( dirname( $this->plugin_file() ) );
    }

    /**
     * The plugin path
     *
     * @param string $dir
     * @param string $file
     *
     * @return    string    The plugin path.
     * @since     1.0.0
     */
    public function plugin_path( $dir = null, $file = null ) {
        $path = plugin_dir_path( $this->plugin_file() );
        if ( !empty( $dir ) ) {
            $path .= $dir . "/";
        }
        if ( !empty( $file ) ) {
            $path .= $file;
        }
        return preg_replace( '/(\\/+)/', '/', $path );
    }

    /**
     * The plugin URL
     *
     * @param string $dir
     * @param string $file
     *
     * @return    string    The plugin url.
     * @since     1.0.0
     */
    public function plugin_url( $dir = null, $file = null ) {
        $url = plugin_dir_url( $this->plugin_file() );
        if ( !empty( $dir ) ) {
            $url .= $dir . "/";
        }
        if ( !empty( $file ) ) {
            $url .= $file;
        }
        return $url;
    }

    /**
     * The plugin admin URL
     *
     * @param string $slug
     * @param array|null $params
     * @param bool $network
     *
     * @return    string    The plugin admin url.
     * @since     1.0.0
     */
    public function plugin_admin_url( $slug = '', $params = null, $network = false ) {
        $admin_url_function = ( $network ? 'network_admin_url' : 'admin_url' );
        $url = $admin_url_function( 'admin.php?page=' . $this->plugin_slug( $slug ) );
        if ( !empty( $params ) ) {
            $url = add_query_arg( $params, $url );
        }
        return $url;
    }

    /**
     * The plugin network admin URL
     *
     * @param string $slug
     * @param array|null $params
     *
     * @return    string    The plugin network admin url.
     * @since     1.0.0
     */
    public function plugin_network_admin_url( $slug = '', $params = null ) {
        return $this->plugin_admin_url( $slug, $params, true );
    }

    /**
     * The plugin self admin URL based on context
     *
     * @param string $slug
     * @param array|null $params
     *
     * @return    string    The plugin context admin url.
     * @since     1.0.0
     */
    public function plugin_self_admin_url( $slug = '', $params = null ) {
        return $this->plugin_admin_url( $slug, $params, is_network_admin() );
    }

    /**
     * Check is current page is plugin admin URL
     *
     * @param string $slug
     * @param string $tab
     * @return    bool
     * @since     1.0.0
     */
    public function plugin_is_admin_url( $slug = '', $tab = '' ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin routing.
        $_page = ( !empty( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' );
        $_tab = ( !empty( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '' );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        return empty( $tab ) && $_page === $this->plugin_slug( $slug ) || $tab === $_tab && $_page === $this->plugin_slug( $slug );
    }

    /**
     * The plugin framework file
     *
     * @param bool $active_fw
     *
     * @return    string    The plugin framework file.
     * @since     1.0.0
     */
    public function plugin_framework_file( $active_fw = false ) {
        if ( $active_fw ) {
            return XTFW_FILE;
        }
        return $this->plugin_path( 'xt-framework/start.php' );
    }

    /**
     * The plugin framework directory
     *
     * @param bool $active_fw
     *
     * @return    string    The plugin framework directory.
     * @since     1.0.0
     */
    public function plugin_framework_dir( $active_fw = false ) {
        return dirname( $this->plugin_framework_file( $active_fw ) );
    }

    /**
     * The plugin framework path
     *
     * @param string $dir
     * @param string $file
     * @param bool $active_fw
     *
     * @return    string    The plugin framework path.
     * @since     1.0.0
     */
    public function plugin_framework_path( $dir = null, $file = null, $active_fw = false ) {
        $path = plugin_dir_path( $this->plugin_framework_file( $active_fw ) );
        if ( !empty( $dir ) ) {
            $path .= $dir . "/";
        }
        if ( !is_dir( $path ) ) {
            foreach ( self::instances() as $instance ) {
                if ( is_dir( $instance->plugin_framework_path( $dir ) ) ) {
                    return $instance->plugin_framework_path( $dir, $file );
                }
            }
        }
        if ( !empty( $file ) ) {
            $path .= $file;
        }
        return $path;
    }

    /**
     * The plugin framework URL
     *
     * @param string $dir
     * @param string $file
     * @param bool $active_fw
     *
     * @return    string    The plugin framework url.
     * @since     1.0.0
     */
    public function plugin_framework_url( $dir = null, $file = null, $active_fw = false ) {
        $url = plugin_dir_url( $this->plugin_framework_file( $active_fw ) );
        if ( !empty( $dir ) ) {
            $url .= $dir . "/";
        }
        if ( !empty( $file ) ) {
            $url .= $file;
        }
        return $url;
    }

    /**
     * Retrieve the plugin marketplace
     *
     * @return    string    The plugin marketplace.
     * @since     1.0.0
     */
    public function market() {
        return ( $this->plugin()->market ?: 'wordpress' );
    }

    /**
     * Check if current market
     *
     * @return    bool
     * @since     1.0.0
     */
    public function market_is( $market ) {
        return $this->market() === $market;
    }

    /**
     * Check if is a free plugin
     *
     * @return    bool
     * @since     1.0.0
     */
    public function is_free() {
        return $this->market_is( 'wordpress' );
    }

    /**
     * Check if plugin has premium version
     *
     * @return    bool
     * @since     1.0.0
     */
    public function has_premium_version() {
        return $this->access_manager() && !empty( $this->market_product()->premium_slug );
    }

    /**
     * Check if is a freemius plugin
     *
     * @return    bool
     * @since     1.0.0
     */
    public function is_freemius() {
        return $this->market_is( 'freemius' );
    }

    /**
     * Retrieve the plugin marketplace product
     *
     * @return    object    The plugin marketplace.
     * @since     1.0.0
     */
    public function market_product() {
        return $this->plugin()->market_product;
    }

    /**
     * Check if current market
     *
     * @return    bool
     * @since     1.0.0
     */
    public function market_product_is( $market, $product_id ) {
        return $this->market_is( $market ) && $this->market_product()->id === $product_id;
    }

    /**
     * The reference to the class that manages the modules
     *
     * @return    XTFW_Modules
     * @since     1.0.0
     */
    public function modules() {
        if ( empty( $this->modules ) ) {
            $this->init_modules();
        }
        return $this->modules;
    }

    /**
     * Check if has modules
     *
     * @return    bool
     * @since     1.0.0
     */
    public function has_modules( $nofilter = false ) {
        return !empty( $this->modules() ) && $this->modules()->count( $nofilter ) > 0;
    }

    /**
     * The reference to the class that manages the cache
     *
     * @return    XTFW_Cache
     * @since     1.0.0
     */
    public function cache() {
        if ( empty( $this->cache ) ) {
            $this->init_cache();
        }
        return $this->cache;
    }

    /**
     * The reference to the class that manages the cache
     *
     * @return    XTFW_Transient
     * @since     1.0.0
     */
    public function transient() {
        if ( empty( $this->transient ) ) {
            $this->init_transient();
        }
        return $this->transient;
    }

    /**
     * The reference to the class that manages the frontend side of the plugin.
     *
     * @return    Object    Frontend side of the plugin.
     * @since     1.0.0
     */
    public function frontend() {
        if ( empty( $this->frontend ) ) {
            $this->init_classes();
        }
        return $this->frontend;
    }

    /**
     * The reference to the class that manages the backend side of the plugin.
     *
     * @return    Object    Backend side of the plugin.
     * @since     1.0.0
     */
    public function backend() {
        if ( empty( $this->backend ) ) {
            $this->init_classes();
        }
        return $this->backend;
    }

    /**
     * Get Base Hooks Instance
     *
     * @return    XTFW_Base_Hooks
     * @since     1.0.0
     */
    public function plugin_base_hooks() {
        if ( empty( $this->plugin_base_hooks ) ) {
            $this->init_base_hooks();
        }
        return $this->plugin_base_hooks;
    }

    /**
     * Get Dependencies Check Instance
     *
     * @return    XTFW_Dependencies_Check
     * @since     1.0.0
     */
    public function plugin_dependencies() {
        if ( empty( $this->dependencies_check ) ) {
            $this->init_dependencies_check();
        }
        return $this->dependencies_check;
    }

    /**
     * Get License Manager Instance
     *
     * @return    XTFW_Access_Manager|Freemius
     * @since     1.0.0
     */
    public function access_manager() {
        if ( empty( $this->access_manager ) ) {
            $this->init_access_manager();
        }
        return $this->access_manager;
    }

    /**
     * Get Framework Notices Instance
     *
     * @return    XTFW_Notices
     * @since     1.0.0
     */
    public function framework_notices() {
        if ( empty( $this->framework_notices ) ) {
            $this->init_framework_notices();
        }
        return $this->framework_notices;
    }

    /**
     * Get Plugin Notices Instance
     *
     * @return    XTFW_Notices
     * @since     1.0.0
     */
    public function plugin_notices() {
        if ( empty( $this->plugin_notices ) ) {
            $this->init_plugin_notices();
        }
        return $this->plugin_notices;
    }

    /**
     * Get Plugin Frontend Notices Instance
     *
     * @return    XTFW_Notices
     * @since     1.0.0
     */
    public function plugin_frontend_notices() {
        if ( empty( $this->plugin_frontend_notices ) ) {
            $this->init_plugin_frontend_notices();
        }
        return $this->plugin_frontend_notices;
    }

    /**
     * Get Plugin Review Notice
     *
     * @return    XTFW_Review_Notice
     * @since     2.0.3
     */
    public function plugin_review_notice() {
        if ( empty( $this->plugin_review_notice ) ) {
            $this->init_plugin_review_notice();
        }
        return $this->plugin_review_notice;
    }

    /**
     * Get Admin Messages Instance
     *
     * @return    XTFW_Admin_Messages
     * @since     1.0.0
     */
    public function admin_messages() {
        if ( empty( $this->admin_messages ) ) {
            $this->init_admin_messages();
        }
        return $this->admin_messages;
    }

    /**
     * Get System Status Instance
     *
     * @return    XTFW_System_Status
     * @since     1.0.0
     */
    public function system_status() {
        if ( empty( $this->system_status ) ) {
            $this->init_system_status();
        }
        return $this->system_status;
    }

    /**
     * Get Plugin Migrations Instance
     *
     * @return    XTFW_Migration
     * @since     1.0.0
     */
    public function plugin_migrations() {
        if ( empty( $this->plugin_migrations ) ) {
            $this->init_plugin_migrations();
        }
        return $this->plugin_migrations;
    }

    /**
     * Get Plugin Locale Instance
     *
     * @return    XTFW_i18n
     * @since     1.0.0
     */
    public function plugin_locale() {
        if ( empty( $this->plugin_locale ) ) {
            $this->init_plugin_locale();
        }
        return $this->plugin_locale;
    }

    /**
     * Get Plugin Customizer Instance
     *
     * @return    XTFW_Customizer
     * @since     1.0.0
     */
    public function customizer() {
        if ( empty( $this->customizer ) ) {
            $this->init_customizer();
        }
        return $this->customizer;
    }

    /**
     * Get Plugin Settings Instance
     *
     * @return    XTFW_Plugin_Settings
     * @since     1.0.0
     */
    public function settings() {
        if ( empty( $this->settings ) ) {
            $this->init_settings();
        }
        return $this->settings;
    }

    /**
     * Get Framework Tabs Instance
     *
     * @return    XTFW_Framework_Tabs
     * @since     1.0.0
     */
    public function framework_tabs() {
        if ( empty( $this->framework_tabs ) ) {
            $this->init_framework_tabs();
        }
        return $this->framework_tabs;
    }

    /**
     * Get Plugin Tabs Instance
     *
     * @return    XTFW_plugin_tabs
     * @since     1.0.0
     */
    public function plugin_tabs() {
        if ( empty( $this->plugin_tabs ) ) {
            $this->init_plugin_tabs();
        }
        return $this->plugin_tabs;
    }

    /**
     * Get Plugin Ajax
     *
     * @return    XTFW_Ajax
     * @since     1.0.0
     */
    public function ajax() {
        if ( empty( $this->ajax ) ) {
            $this->init_ajax();
        }
        return $this->ajax;
    }

    /**
     * Get Plugin WC Ajax
     *
     * @return    XTFW_WC_Ajax
     * @since     1.0.0
     */
    public function wc_ajax() {
        if ( empty( $this->wc_ajax ) ) {
            $this->init_wc_ajax();
        }
        return $this->wc_ajax;
    }

    /**
     * Get Plugin Header Data
     *
     * @param string $id
     *
     * @return    array
     * @since     1.0.4
     */
    public function plugin_data( $id = null ) {
        $data = get_plugin_data( $this->plugin_file(), false, false );
        if ( !empty( $id ) ) {
            return ( !empty( $data[$id] ) ? $data[$id] : null );
        }
        return $data;
    }

    /**
     * Get Plugin Activate or Upgrade License Url
     *
     * @return    string
     * @since     1.1.1
     */
    public function plugin_upgrade_url() {
        if ( $this->is_freemius() ) {
            if ( $this->access_manager()->is_premium() && $this->access_manager()->is_registered() ) {
                return $this->access_manager()->get_account_url();
            } else {
                return $this->access_manager()->get_upgrade_url();
            }
        } else {
            return $this->access_manager()->get_account_url();
        }
    }

    /**
     * Check if doing ajax
     *
     * @return    bool
     * @since     1.0.0
     */
    public function doing_ajax() {
        return xtfw_doing_ajax();
    }

    /**
     * Check if is active theme
     *
     * @param mixed $theme
     *
     * @return    bool
     * @since     1.0.0
     */
    public function is_theme( $theme ) {
        $active_theme = $this->cache()->result( 'wp_get_theme', function () {
            return wp_get_theme( get_template() );
        } );
        if ( !empty( $active_theme ) ) {
            if ( is_array( $theme ) ) {
                return in_array( $active_theme->get( 'Name' ), $theme );
            } else {
                return $active_theme->get( 'Name' ) === $theme;
            }
        }
        return false;
    }

    /**
     * The plugin theme templates path
     *
     * @return    string    The plugin theme templates path.
     * @since     1.0.0
     */
    public function template_path() {
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
        return apply_filters( $this->plugin_prefix( 'template_path' ), $this->plugin_slug() . '/' );
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
    }

    /**
     * Get plugin template. Look within the plugin and active theme
     *
     * @param string $slug
     * @param array $vars
     * @param bool $return
     * @param bool $locateOnly
     *
     * @return    string    The template
     * @since     1.0.0
     */
    public function get_template(
        $slug,
        $vars = array(),
        $return = false,
        $locateOnly = false
    ) {
        $template = null;
        // Look in your theme
        if ( !XTFW_TEMPLATE_DEBUG_MODE ) {
            $template = $this->get_theme_template( $slug );
        }
        // Get default slug.php
        if ( empty( $template ) ) {
            $template = $this->get_plugin_template( $slug );
        }
        // Allow 3rd party plugins to filter template file from their plugin.
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
        $template = apply_filters( $this->plugin_prefix( 'template' ), $template, $slug );
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
        if ( $locateOnly ) {
            return $template;
        }
        if ( $template ) {
            // The template sees its variables (as wc_get_template() does) but none of them can replace
            // the file path: the path lives in a closure argument that extract() skips.
            $render = function ( $xtfw_template_file, $xtfw_template_vars ) {
                // phpcs:disable WordPress.PHP.DontExtract.extract_extract -- Template variables; EXTR_SKIP keeps the path.
                extract( (array) $xtfw_template_vars, EXTR_SKIP );
                // phpcs:enable WordPress.PHP.DontExtract.extract_extract
                require $xtfw_template_file;
            };
            if ( !$return ) {
                $render( $template, $vars );
                return '';
            } else {
                ob_start();
                $render( $template, $vars );
                return ob_get_clean();
            }
        }
    }

    /**
     * Get plugin template within active theme
     *
     * @param string $slug
     *
     * @return    string    The template
     * @since     1.0.0
     */
    public function get_theme_template( $slug ) {
        // Look in your theme
        $template_path = $this->template_path();
        $template = locate_template( array($template_path . "{$slug}.php") );
        // Try legacy slugs
        if ( empty( $template ) ) {
            $template_path = str_replace( "xt-", "", $template_path );
            $template = locate_template( array($template_path . "{$slug}.php") );
        }
        return $template;
    }

    /**
     * Get plugin template
     *
     * @param string $slug
     *
     * @return    string    The template
     * @since     1.0.0
     */
    public function get_plugin_template( $slug ) {
        $plugin_path = $this->plugin_path( 'public' );
        $template = null;
        // Get default slug.php
        if ( file_exists( $plugin_path . "templates/{$slug}.php" ) ) {
            $template = $plugin_path . "templates/{$slug}.php";
        }
        return $template;
    }

    /**
     * Premium-only methods called on a free framework copy.
     *
     * Free builds leave out every method whose name ends in "premium only". Since 3.0.0.45 the newest
     * framework copy runs even when it comes from a free build, so a Pro plugin can call one of those
     * methods on a copy that doesn't have it: it then does nothing (and returns null) instead of a
     * fatal error. Any other unknown method still fails as PHP would.
     *
     * @param string $name Method.
     * @param array  $args Arguments.
     * @return null
     * @throws BadMethodCallException Unknown method.
     */
    public function __call( $name, $args ) {
        $suffix = '__premium' . '_only';
        if ( substr( (string) $name, -strlen( $suffix ) ) === $suffix ) {
            return null;
        }
        throw new BadMethodCallException(sprintf( 'Call to undefined method %s::%s()', esc_html( get_class( $this ) ), esc_html( (string) $name ) ));
    }

    /**
     * Check whether the plugin is active for the entire network.
     *
     * Only plugins installed in the plugins/ folder can be active.
     *
     * Plugins in the mu-plugins/ folder can't be "activated," so this function will
     * return false for those plugins.
     *
     * @since 1.7.6
     *
     * @return bool True, if active for the network, otherwise false.
     */
    public function is_network_active() {
        if ( !isset( $this->is_network_active ) ) {
            $plugin = basename( $this->plugin_dir() ) . '/' . basename( $this->plugin_file() );
            $this->is_network_active = is_plugin_active_for_network( $plugin );
        }
        return $this->is_network_active;
    }

    /**
     * Check whether the plugin is active and registered for the entire network.
     *
     * Only plugins installed in the plugins/ folder can be active.
     *
     * Plugins in the mu-plugins/ folder can't be "activated," so this function will
     * return false for those plugins.
     *
     * @since 1.7.6
     *
     * @return bool True, if active for the network, otherwise false.
     */
    public function is_network_active_and_registered() {
        return $this->is_network_active() && $this->is_freemius() && $this->access_manager()->is_registered();
    }

    /**
     * Get external url with utm campaign / content
     *
     * @param string|null $utm_content
     * @param string|null $url
     *
     * @return string $link;
     * @since     1.0.0
     */
    public function get_xt_url( $utm_content = null, $url = null ) {
        $url = ( !empty( $url ) ? $url : 'https://xplodedthemes.com/' );
        if ( !empty( $utm_content ) ) {
            $plugin = $this->plugin_short_prefix();
            $url .= '?utm_source=XplodedThemes&utm_medium=Plugin&utm_campaign=' . $plugin . '&utm_content=' . $utm_content;
        }
        return $url;
    }

    /**
     * wc_declare_compatibility.
     *
     * @version 1.3.0
     * @since   1.3.0
     *
     * @see     https://github.com/woocommerce/woocommerce/wiki/High-Performance-Order-Storage-Upgrade-Recipe-Book#declaring-extension-incompatibility
     */
    function wc_declare_compatibility() {
        if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', $this->plugin_file(), $this->plugin()->wc_hpos() );
            // Plugins opt in (or out) once their support for the Cart and Checkout blocks is verified.
            $cart_checkout_blocks = ( method_exists( $this->plugin(), 'wc_cart_checkout_blocks' ) ? $this->plugin()->wc_cart_checkout_blocks() : null );
            if ( null !== $cart_checkout_blocks ) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', $this->plugin_file(), (bool) $cart_checkout_blocks );
            }
        }
    }

    /**
     * Get loaded instances array
     *
     * @return XTFW_Framework[]
     * @since 1.0.0
     * @static
     */
    public static function instances() {
        return ( !is_network_admin() ? self::$_instances : self::first_instance()->framework_tabs()->network_registered_plugins );
    }

    /**
     * Every XT plugin loaded on this request, also in the network admin (where instances() lists the
     * network registered plugins instead).
     *
     * @return array
     * @since 3.0.0.28
     * @static
     */
    public static function loaded_instances() {
        return (array) self::$_instances;
    }

    /**
     * Get total loaded instances
     *
     * @return integer
     * @since 1.0.0
     * @static
     */
    public static function total_instances() {
        return count( self::$_instances );
    }

    /**
     * Get total loaded instances that are loaded within the framework
     *
     * @return integer
     * @since 1.0.0
     * @static
     */
    public static function total_instances_within_framework() {
        $count = 0;
        foreach ( self::$_instances as $instance ) {
            if ( !$instance->plugin()->top_menu() && $instance->plugin_dependencies()->passed() ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Get total loaded instances that are loaded outside the framework
     *
     * @return integer
     * @since 1.0.0
     * @static
     */
    public static function total_instances_outside_framework() {
        $count = 0;
        foreach ( self::$_instances as $instance ) {
            if ( $instance->plugin()->top_menu() ) {
                $count++;
            }
        }
        return $count;
    }

    /**
     * Register plugin
     *
     * @param $slug
     * @param $instance XTFW_Framework
     *
     * @since 1.0.0
     * @static
     */
    public static function register_instance( $slug, &$instance ) {
        self::$_instances[$slug] = $instance;
    }

    /**
     * Check if instance exists
     *
     * @param $slug
     *
     * @return bool
     * @since 1.0.0
     * @static
     */
    public static function instance_exists( $slug ) {
        return !empty( self::$_instances[$slug] );
    }

    /**
     * Check if a premium instance exists of a freemium version
     *
     * @param $freemium_slug
     *
     * @return bool
     * @since 1.0.0
     * @static
     */
    public static function premium_instance_exists( $freemium_slug ) {
        return !empty( self::get_premium_instance( $freemium_slug ) );
    }

    /**
     * Get existing instance
     *
     * @param $slug
     *
     * @return XTFW_Framework
     * @since 1.0.0
     * @static
     */
    public static function get_instance( $slug ) {
        return ( self::instance_exists( $slug ) ? self::$_instances[$slug] : null );
    }

    /**
     * Get existing premium instance
     *
     * @param $freemium_slug
     *
     * @return XTFW_Framework
     * @since 1.0.0
     * @static
     */
    public static function get_premium_instance( $freemium_slug ) {
        foreach ( self::$_instances as $instance ) {
            if ( $instance->is_freemius() && $instance->market_product()->freemium_slug === $freemium_slug && $instance->access_manager()->is_premium() ) {
                return $instance;
            }
        }
        return null;
    }

    /**
     * Get first instance
     *
     * @return XTFW_Framework
     * @since 1.7.0
     * @static
     */
    public static function first_instance() {
        return current( self::$_instances );
    }

    /**
     * Cloning is forbidden.
     *
     * @since 1.0.0
     */
    public function __clone() {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core diagnostic API handles the translated message.
        _doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'xt-framework' ), $this->framework_version() );
    }

    // End __clone()
    /**
     * Unserializing instances of this class is forbidden.
     *
     * @since 1.0.0
     */
    public function __wakeup() {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core diagnostic API handles the translated message.
        _doing_it_wrong( __FUNCTION__, esc_html__( 'Cheatin&#8217; huh?', 'xt-framework' ), $this->framework_version() );
    }

    // End __wakeup()
}

// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
if ( !class_exists( 'XT_Framework', false ) ) {
    class_alias( 'XTFW_Framework', 'XT_Framework' );
}
// xtfw-legacy-alias:end