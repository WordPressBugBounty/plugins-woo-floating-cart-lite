<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'XTFW_Recommended_Plugins' ) ) {

    /**
     * Class that takes care of adding XplodedThemes plugins within wordpress popular plugins sections.
     *
     * @package    XTFW_Framework
     * @subpackage XTFW_Framework/includes
     * @author     XplodedThemes
     */

    class XTFW_Recommended_Plugins {

        public static $_instance;

        /**
         * Core class reference.
         *
         * @since    1.0.0
         * @access   protected
         * @var      XTFW_Framework   $core    Core Class
         */
        protected $core;

        /**
         * @var string the page slug
         */
        protected $slug = 'plugins';

        /**
         * @var string wp plugin install page custom tab slug
         */
        protected $tab = 'xt_plugins';

        /**
         * Author name to base plugin search on
         *
         * @since    1.0.0
         * @access   protected
         * @var      string $author
         */
        protected $author = 'XplodedThemes';

        /**
         * Construct.
         *
         * @since    1.0.0
         * @access   public
         * @var      XTFW_Framework $core Core Class
         */
        public function __construct( $core ) {

            $this->core = $core;

            // Nothing here contacts WordPress.org by itself: the XT Plugins tab of Plugins > Add New lists
            // our plugins only when the user opens it (WordPress runs that query, like its other tabs), and
            // the menu count comes from the XT dashboard's Browse plugins screen, once the user opened it.
            add_filter('xtfw_admin_tabs', array( $this, 'add_plugins_tab'), 10, 1 );
            add_filter('install_plugins_tabs', array( $this, 'add_native_plugins_tab'), 10, 1);
            add_filter('install_plugins_table_api_args_'.$this->tab, array( $this, 'native_plugins_args'), 10, 1);
            add_action('install_plugins_'.$this->tab,  array( $this, 'browse_plugins') );
            add_action('network_install_plugins_'.$this->tab,  array( $this, 'browse_plugins') );
        }

        public function is_plugin_install_page() {

            $screen = get_current_screen();

            return (!empty($screen) && ($screen->id === 'plugin-install' || $screen->id === 'plugin-install-network'));

        }

        public function is_plugin_install_page_xt_tabs($_tab = false) {

            $isPluginInstallPage = $this->is_plugin_install_page();

            // phpcs:disable WordPress.Security.NonceVerification -- Read-only: which plugin-install tab is open.
            $tab = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
            if ( '' === $tab ) {
                $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
            }
            // phpcs:enable WordPress.Security.NonceVerification

            if($_tab) {

                return $isPluginInstallPage && ($tab === $_tab);
            }

            return $isPluginInstallPage && in_array($tab, array('recommended', 'popular', 'search'));
        }

        public function add_plugins_tab($tabs) {

            // The menu item (with its count badge); the page is the XT dashboard's Browse plugins route (3.0.0.36).
            $tabs[] = array(
                'id'        => $this->slug,
                'title'     => esc_html__( 'Browse Plugins', 'xt-framework' ),
                'badges'    => array($this, 'get_badges'),
                'show_menu' => true,
                'order'     => 20,
                'redirect'  => admin_url( 'admin.php?page=' . $this->core->framework_slug() . '#/plugins' ),
            );

            return $tabs;
        }


        public function add_native_plugins_tab($tabs) {

            $tabs[$this->tab] = esc_html__( 'XT Plugins', 'xt-framework' );

            return $tabs;
        }

        public function native_plugins_args($args) {

            return array(
                'page'     => $this->get_pagenum(),
                'per_page' => 36,
                'author'   => $this->author,
                // Send the locale to the API so it can provide context-sensitive results.
                'locale'   => get_user_locale(),
            );
        }

        public function get_badges() {

            // The count the XT dashboard's Browse plugins screen saved when the user last opened it; no
            // request is made for a badge.
            $total = get_site_transient( 'xtfw_hub_available' );

            if ( false === $total || (int) $total < 1 ) {
                return array();
            }

            return array(
                array(
                    'content' => (int) $total,
                    'hide_global' => true
                )
            );
        }

        /**
         * Gets the current plugin page number.
         *
         * @return int
         */
        public function get_pagenum() {

            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
            $pagenum = isset( $_REQUEST['paged'] ) ? absint( $_REQUEST['paged'] ) : 0;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            return max( 1, $pagenum );
        }

        public function get_plugins_table() {

            return $this->core->cache()->result('plugins_table', function() {

                if(is_multisite() && is_admin()) {

                    add_filter('self_admin_url', function($url, $path, $scheme ) {

                        if(strpos($url, 'plugin-install.php') !== false) {
                            $url = network_admin_url($path, $scheme);
                        }

                        return $url;

                    }, 10, 3);
                }

                $wp_list_table = _get_list_table('WP_Plugin_Install_List_Table');
                $wp_list_table->prepare_items();

                return $wp_list_table;

            });

        }

        public function browse_plugins() {

            $table = $this->get_plugins_table();

            if(!empty($table)) {

                echo '<form id="plugin-filter" method="post">';
                $table->display();
                echo '</form>';
            }
        }

        /**
         * Main XTFW_Recommended_Plugins Instance
         *
         * Ensures only one instance of XTFW_Recommended_Plugins is loaded or can be loaded.
         *
         * @var XTFW_Framework   $core    Core Class
         *
         * @return XTFW_Recommended_Plugins instance
         * @since 1.0.0
         * @static
         */
        public static function instance($core) {
            if ( empty( self::$_instance ) ) {
                self::$_instance = new self($core);
            }

            return self::$_instance;
        } // End instance()

    }

    // xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
    if ( ! class_exists( 'XT_Framework_Recommended_Plugins', false ) ) {
    	class_alias( 'XTFW_Recommended_Plugins', 'XT_Framework_Recommended_Plugins' );
    }
    // xtfw-legacy-alias:end
}
