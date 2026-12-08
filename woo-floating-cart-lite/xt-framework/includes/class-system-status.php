<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'XTFW_System_Status' ) ) {

    /**
     * XTFW_Framework System Status Panel
     *
     * Setting Page to Manage Plugins
     *
     * @class      XTFW_System_Status
     * @package    XTFW_Framework
     * @since      1.0
     * @author     XplodedThemes
     */
    class XTFW_System_Status {

        /**
         * Core class reference.
         *
         * @since    1.0.0
         * @access   private
         * @var      XTFW_Framework $core
         */
        private $core;

        /**
         * @var string the page slug
         */
        protected $slug = 'system-status';

        /**
         * @var array The settings require to add the submenu page "System Status"
         */
        protected $_settings = array();

        /**
         * @var array Theme info
         */
        protected $_theme = array();

        /**
         * @var array plugins requirements list
         */
        protected $_plugins_requirements = array();

        /**
         * @var array requirements labels
         */
        protected $_requirement_labels = array();

        /**
         * Single instance of the class
         *
         * @var \XTFW_System_Status
         * @since 1.0.0
         */
        protected static $_instance = null;

        /**
         * Constructor
         *
         * @param XTFW_Framework $core
         * @since  1.0.0
         * @author XplodedThemes
         */
        public function __construct( $core ) {

            $this->core = $core;

            add_filter( 'xtfw_admin_tabs', array( $this, 'add_system_status_tab'), 1, 1 );
            add_filter( 'xtfw_global_menu_badges', array( $this, 'global_menu_badges'), 1, 1 );
            add_action( 'upgrader_process_complete', array( $this, 'flush_cache'), 10, 2 );
            add_action( 'after_switch_theme', array( $this, 'flush_cache'), 10, 2 );

            add_action('xtfw_plugins_loaded', function() {

                $this->render_notices();

            }, 99);
        }

        /**
         * Requirement labels, translated on first use (never before init: no early textdomain load).
         *
         * @return array<string,string>
         */
        protected function requirement_labels() {

            if ( empty( $this->_requirement_labels ) ) {
                $this->_requirement_labels = array(
                    'min_wp_version'    => esc_html__( 'WordPress Version', 'xt-framework' ),
                    'min_wc_version'    => esc_html__( 'WooCommerce Version', 'xt-framework' ),
                    'wp_memory_limit'   => esc_html__( 'Available Memory', 'xt-framework' ),
                    'min_php_version'   => esc_html__( 'PHP Version', 'xt-framework' ),
                    'min_tls_version'   => esc_html__( 'TLS Version', 'xt-framework' ),
                    'wp_cron_enabled'   => esc_html__( 'WordPress Cron', 'xt-framework' ),
                    'simplexml_enabled' => esc_html__( 'SimpleXML', 'xt-framework' ),
                    'mbstring_enabled'  => esc_html__( 'MultiByte String', 'xt-framework' ),
                    'gd_enabled'        => esc_html__( 'GD Library', 'xt-framework' ),
                    'iconv_enabled'     => esc_html__( 'Iconv Module', 'xt-framework' ),
                    'opcache_enabled'   => esc_html__( 'OPCache Save Comments', 'xt-framework' ),
                    'url_fopen_enabled' => esc_html__( 'URL FOpen', 'xt-framework' ),
                );
            }

            return $this->_requirement_labels;
        }

        public function flush_cache($flushSystemInfo = true) {

            // "Run checks again" is POST /xtfw/v1/system-status (XTFW\Dashboard\Hub).
            if($flushSystemInfo) {
                delete_option('xtfw_system_info');
            }

            delete_transient( 'xtfw_system_info_templates' );
        }

        public function get_cached_template_overrides() {

            $cache_key = 'xtfw_system_info_templates';
            $template_overrides = wp_cache_get( $cache_key );

            if ( false === $template_overrides ) {

                $template_overrides = get_transient( $cache_key );

                wp_cache_set($cache_key, $template_overrides);
            }

            return $template_overrides;
        }

        public function get_badges() {

            $badges = array();

            $system_info  = get_option( 'xtfw_system_info' );

            if(!empty($system_info['errors'])) {
                $badges[] = array(
                    'title' => esc_html__( 'The system check has detected some compatibility issues on your installation.', 'xt-framework' ),
                    'content' => '!'
                );
            }

            $template_overrides = $this->get_cached_template_overrides();

            if(!empty($template_overrides['outdated'])) {
                $badges[] = array(
                    'title' => esc_html__( 'The system check has detected some outdated plugin templates', 'xt-framework' ),
                    'content' => $template_overrides['outdated']
                );
            }

            return $badges;
        }

        public function global_menu_badges($badges) {

            return array_merge($badges, $this->get_badges());
        }

        public function add_system_status_tab( $tabs ) {

            // The menu item (with its warning badge); the page is the XT dashboard's System status route (3.0.0.36).
            $tabs[] = array(
                'id'        => $this->slug,
                'title'     => esc_html__( 'System Status', 'xt-framework' ),
                'badges'    => array($this, 'get_badges'),
                'order'     => 0,
                'show_menu' => true,
                'redirect'  => admin_url( 'admin.php?page=' . $this->core->framework_slug() . '#/system-status' ),
            );

            return $tabs;
        }

        /**
         * Get latest version of a theme by slug.
         *
         * @param  object $theme WP_Theme object.
         * @return string Version number if found.
         */
        public function get_latest_theme_version( $theme ) {

            if ( ! function_exists( 'themes_api' ) ) {
                require_once ABSPATH . 'wp-admin/includes/theme.php';
            }

            $api = themes_api(
                'theme_information',
                array(
                    'slug'   => $theme->get_stylesheet(),
                    'fields' => array(
                        'sections' => false,
                        'tags'     => false,
                    ),
                )
            );

            $update_theme_version = 0;

            // Check .org for updates.
            if ( is_object( $api ) && ! is_wp_error( $api ) ) {
                $update_theme_version = $api->version;
            } elseif ( strstr( $theme->{'Author URI'}, 'woothemes' ) ) { // Check WooThemes Theme Version.
                $theme_dir          = substr( strtolower( str_replace( ' ', '', $theme->Name ) ), 0, 45 ); // @codingStandardsIgnoreLine.
                $theme_version_data = get_transient( $theme_dir . '_version_data' );

                if ( ! empty( $theme_version_data['version'] ) ) {
                    $update_theme_version = $theme_version_data['version'];
                }
            }

            return $update_theme_version;
        }

        /**
         * Scan the template files.
         *
         * @param  string $template_path Path to the template directory.
         * @return array
         */
        public function scan_template_files( $template_path ) {

            $result = array();

            if(!is_dir($template_path)) {
                return $result;
            }

            $files  = @scandir( $template_path ); // @codingStandardsIgnoreLine.

            if ( ! empty( $files ) ) {

                foreach ( $files as $key => $value ) {

                    if ( ! in_array( $value, array( '.', '..' ), true ) ) {

                        if ( is_dir( $template_path . DIRECTORY_SEPARATOR . $value ) ) {
                            $sub_files = $this->scan_template_files( $template_path . DIRECTORY_SEPARATOR . $value );
                            foreach ( $sub_files as $sub_file ) {
                                $result[] = $value . DIRECTORY_SEPARATOR . $sub_file;
                            }
                        } else {
                            $result[] = basename($value, ".php");
                        }
                    }
                }
            }
            return $result;
        }

        /**
         * Retrieve metadata from a file. Based on WP Core's get_file_data function.
         *
         * @since  2.1.1
         * @param  string $file Path to the file.
         * @return string
         */
        public function get_file_version( $file ) {

            // Avoid notices if file does not exist.
            if ( ! file_exists( $file ) ) {
                return '';
            }

            // We don't need to write to the file, so just open for reading.
            $fp = fopen( $file, 'r' ); // @codingStandardsIgnoreLine.

            // Pull only the first 8kiB of the file in.
            $file_data = fread( $fp, 8192 ); // @codingStandardsIgnoreLine.

            // PHP will close file handle, but we are good citizens.
            fclose( $fp ); // @codingStandardsIgnoreLine.

            // Make sure we catch CR-only line endings.
            $file_data = str_replace( "\r", "\n", $file_data );
            $version   = '';

            if ( preg_match( '/^[ \t\/*#@]*' . preg_quote( '@version', '/' ) . '(.*)$/mi', $file_data, $match ) && $match[1] ) {
                $version = trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
            }
            if ( empty($version) && preg_match( '/^[ \t\/*#@]*' . preg_quote( '@since', '/' ) . '(.*)$/mi', $file_data, $match ) && $match[1] ) {
                $version = trim( preg_replace( '/\s*(?:\*\/|\?>).*/', '', $match[1] ) );
            }

            return $version;
        }

        /**
         * Get info on the current active theme, info on parent theme (if present)
         * and a list of template overrides.
         *
         * @return array
         */
        public function get_theme_info() {

            $active_theme = wp_get_theme();

            // Get parent theme info if this theme is a child theme, otherwise
            // pass empty info in the response.
            if ( is_child_theme() ) {
                $parent_theme      = wp_get_theme( $active_theme->template );
                $parent_theme_info = array(
                    'parent_name'           => $parent_theme->name,
                    'parent_version'        => $parent_theme->version,
                    'parent_version_latest' => $this->get_latest_theme_version( $parent_theme ),
                    'parent_author_url'     => $parent_theme->{'Author URI'},
                );
            } else {
                $parent_theme_info = array(
                    'parent_name'           => '',
                    'parent_version'        => '',
                    'parent_version_latest' => '',
                    'parent_author_url'     => '',
                );
            }

            /**
             * Scan the theme directory for all XT plugins templates to see if our theme
             * overrides any of them.
             */

            $template_overrides = $this->get_cached_template_overrides();

            if( false === $template_overrides ) {

                $overrides = array();
                $outdated  = 0;
                $total_overrides = 0;

                foreach ( $this->core->instances() as $instance ) {

                    $plugin_name = $instance->plugin_name();

                    $plugin_template_path = $instance->plugin_path( 'public/templates' );
                    $scan_templates       = $this->scan_template_files( $plugin_template_path );

                    if ( ! empty( $scan_templates ) ) {
                        $overrides[ $plugin_name ] = array(
                            'outdated'  => 0,
                            'overrides' => array()
                        );

                        foreach ( $scan_templates as $template ) {

                            $located    = $instance->get_theme_template( $template );
                            $theme_file = file_exists( $located ) ? $located : false;

                            if ( ! empty( $theme_file ) ) {

                                $core_version  = $this->get_file_version( $plugin_template_path . $template . ".php" );
                                $theme_version = $this->get_file_version( $theme_file );

                                if ( $core_version && ( empty( $theme_version ) || version_compare( $theme_version, $core_version, '<' ) ) ) {
                                    $outdated ++;
                                    $overrides[ $plugin_name ]['outdated']++;
                                }
                                $overrides[ $plugin_name ]['overrides'][] = array(
                                    'plugin_name'  => $instance->plugin_name(),
                                    'plugin_slug'  => $instance->plugin_slug(),
                                    'file'         => str_replace( trailingslashit( get_theme_root() ), '', $theme_file ),
                                    'version'      => $theme_version,
                                    'core_version' => $core_version,
                                );

                                $total_overrides++;

                            }
                        }
                    }
                }

                $template_overrides = !empty($total_overrides) ? array(
                    'outdated' => $outdated,
                    'overrides' => $overrides
                ) : array();

                set_transient('xtfw_system_info_templates', $template_overrides, WEEK_IN_SECONDS);
            }

            $active_theme_info = array(
                'name'                    => $active_theme->name,
                'version'                 => $active_theme->version,
                'version_latest'          => $this->get_latest_theme_version( $active_theme ),
                'author_url'              => esc_url_raw( $active_theme->{'Author URI'} ),
                'is_child_theme'          => is_child_theme(),
                'has_woocommerce_support' => current_theme_supports( 'woocommerce'),
                'templates'               => $template_overrides
            );

            return array_merge( $active_theme_info, $parent_theme_info );

        }

        /**
         * Perform system status check
         *
         * @return void
         * @since  1.0.0
         * @author XplodedThemes
         */
        public function check_system_status() {

            global $wp_customize;

            if(!empty($wp_customize)) {
                return;
            }

            $this->_theme = $this->get_theme_info();

            if ( '' == get_option( 'xtfw_system_info' ) ) {

                $this->add_requirements( $this->core->framework_menu_name(), array(
                    'min_wp_version'  => '4.9',
                    'min_wc_version'  => '3.4',
                    'min_php_version' => '5.6.20'
                ) );
                $this->add_requirements( esc_html__( 'WooCommerce', 'xt-framework' ), array(
                    'wp_memory_limit' => '64M'
                ) );

                $system_info   = $this->get_system_info();
                $check_results = array();
                $errors        = false;

                foreach ( $system_info as $key => $value ) {
                    $check_results[ $key ] = array( 'value' => $value );

                    if ( isset( $this->_plugins_requirements[ $key ] ) ) {

                        foreach ( $this->_plugins_requirements[ $key ] as $plugin_name => $required_value ) {

                            switch ( $key ) {
                                case 'wp_cron_enabled'  :
                                case 'mbstring_enabled' :
                                case 'simplexml_enabled':
                                case 'gd_enabled':
                                case 'iconv_enabled':
                                case 'url_fopen_enabled':
                                case 'opcache_enabled'  :

                                    if ( ! $value ) {
                                        $check_results[ $key ]['errors'][ $plugin_name ] = $required_value;
                                        $errors                                          = true;
                                    }
                                    break;

                                case 'wp_memory_limit'  :
                                    $required_memory = $this->memory_size_to_num( $required_value );

                                    if ( $required_memory > $value ) {
                                        $check_results[ $key ]['errors'][ $plugin_name ] = $required_value;
                                        $errors                                          = true;
                                    }
                                    break;

                                default:
                                    if ( ! version_compare( $value, $required_value, '>=' ) && $value != 'n/a' ) {
                                        $check_results[ $key ]['errors'][ $plugin_name ] = $required_value;
                                        $errors                                          = true;
                                    }

                            }

                        }

                    }

                }

                update_option( 'xtfw_system_info', array(
                    'system_info' => $check_results,
                    'errors'      => $errors
                ) );

            }

        }

        /**
         * Handle plugin requirements
         *
         * @param $plugin_name  string
         * @param $requirements array
         *
         * @return void
         * @since  1.0.0
         *
         * @author XplodedThemes
         */
        public function add_requirements( $plugin_name, $requirements ) {

            $allowed_requirements = array( 'min_wp_version', 'min_wc_version', 'wp_memory_limit', 'min_php_version', 'min_tls_version', 'wp_cron_enabled', 'simplexml_enabled', 'mbstring_enabled', 'gd_enabled', 'iconv_enabled', 'opcache_enabled', 'url_fopen_enabled' );

            foreach ( $requirements as $requirement => $value ) {

                if ( in_array( $requirement, $allowed_requirements ) ) {
                    $this->_plugins_requirements[ $requirement ][ $plugin_name ] = $value;
                }
            }
        }

        /**
         * Show system notice
         *
         * @return  void
         * @since   1.0.0
         * @author  XplodedThemes
         */
        public function render_notices() {

            $system_info = get_option( 'xtfw_system_info', '' );
            if (!empty($system_info) && !empty($system_info['errors']) && ! $this->core->framework_is_admin_url() && ! $this->core->framework_is_admin_url( $this->slug ) ) {
                /* translators: 1: opening link tag, 2: closing link tag. */
                $message = sprintf( esc_html__( '{title:}: The system check has detected some compatibility issues on your installation. %1$sClick here%2$s to know more', 'xt-framework' ), '<a href="' . esc_url( $this->core->framework_admin_url( $this->slug ) ) . '"><strong>', '</strong></a>' );
                $this->core->framework_notices()->add_warning_message( $message, array(), false ); // Recomputed on every request: no redirect parameter.
            }

            $template_overrides = $this->get_cached_template_overrides();

            if(!empty($template_overrides) && $template_overrides['outdated'] > 0) {
                /* translators: 1: opening link tag, 2: number of templates, 3: closing link tag. */
                $message =  sprintf( _n( '{title:}: The system check has detected %1$s%2$s outdated plugin template%3$s ', '{title:}: The system check has detected %1$s%2$s outdated plugin templates%3$s', $template_overrides['outdated'], 'xt-framework' ), '<a href="' . esc_url( $this->core->framework_admin_url( $this->slug ).'#template-overrides' ) . '"><strong>', number_format_i18n( $template_overrides['outdated'] ), '</strong></a>' );
                $this->core->framework_notices()->add_warning_message( $message, array(), false ); // Recomputed on every request: no redirect parameter.
            }
        }

        /**
         * Get system information
         *
         * @return  array
         * @since   1.0.0
         * @author  XplodedThemes
         */
        public function get_system_info() {

            // Detect TLS 1.2+ support locally from the cURL build; no remote request is made.
            $tls = 'n/a';

            if ( function_exists( 'curl_version' ) && defined( 'CURL_SSLVERSION_TLSv1_2' ) ) {
                $curl = curl_version();

                if ( is_array( $curl ) && ! empty( $curl['ssl_version'] ) ) {
                    $tls = defined( 'CURL_SSLVERSION_TLSv1_3' ) ? '1.3' : '1.2';
                }
            }

            //Get PHP version
            $php_version = phpversion();

            // WP memory limit.
            $wp_memory_limit = $this->memory_size_to_num( WP_MEMORY_LIMIT );
            if ( function_exists( 'memory_get_usage' ) ) {
                $wp_memory_limit = max( $wp_memory_limit, $this->memory_size_to_num( @ini_get( 'memory_limit' ) ) );
            }

            return apply_filters( 'xtfw_system_additional_check', array(
                'min_wp_version'    => get_bloginfo( 'version' ),
                'min_wc_version'    => function_exists( 'WC' ) ? WC()->version : 'n/a',
                'wp_memory_limit'   => $wp_memory_limit,
                'min_php_version'   => $php_version,
                'min_tls_version'   => $tls,
                'wp_cron_enabled'   => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
                'mbstring_enabled'  => extension_loaded( 'mbstring' ),
                'simplexml_enabled' => extension_loaded( 'simplexml' ),
                'gd_enabled'        => extension_loaded( 'gd' ) && function_exists( 'gd_info' ),
                'iconv_enabled'     => extension_loaded( 'iconv' ),
                'opcache_enabled'   => ini_get( 'opcache.save_comments' ),
                'url_fopen_enabled' => ini_get( 'allow_url_fopen' ),
            ) );

        }

        /**
         * Convert site into number
         *
         * @param   $memory_size string
         *
         * @return  integer
         * @since   1.0.0
         *
         * @author  XplodedThemes
         */
        public function memory_size_to_num( $memory_size ) {
            $unit = strtoupper( substr( $memory_size, - 1 ) );
            $size = substr( $memory_size, 0, - 1 );

            $multiplier = array(
                'P' => 5,
                'T' => 4,
                'G' => 3,
                'M' => 2,
                'K' => 1,
            );

            if ( isset( $multiplier[ $unit ] ) ) {
                for ( $i = 1; $i <= $multiplier[ $unit ]; $i ++ ) {
                    $size *= 1024;
                }
            }

            return $size;
        }

        /**
         * The System Status as data, for the XT dashboard's System status route (Framework 3).
         *
         * Same content as show_information_panel(): general info, active XT plugins, shared modules,
         * the theme, template overrides and the requirement checks with what to do about each problem.
         *
         * @param bool $refresh Re-run the requirement checks first.
         * @return array
         */
        public function report( $refresh = false ) {

            if ( $refresh ) {
                delete_option( 'xtfw_system_info' );
                delete_transient( 'xtfw_system_info_templates' );
                wp_cache_delete( 'xtfw_system_info_templates' );
            }

            $this->check_system_status();

            if ( empty( $this->_theme ) ) {
                $this->_theme = $this->get_theme_info();
            }

            $info        = get_option( 'xtfw_system_info' );
            $recommended = 134217728;
            $server_ip   = 'n/a';

            if ( isset( $_SERVER['SERVER_ADDR'] ) && is_scalar( $_SERVER['SERVER_ADDR'] ) ) {
                $candidate = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
                if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
                    $server_ip = $candidate;
                }
            }

            $access = $this->core->access_manager();
            $sdk    = ( $access && method_exists( $access, 'get_sdk_version' ) ) ? $access->get_sdk_version() : ( defined( 'WP_FS__SDK_VERSION' ) ? WP_FS__SDK_VERSION : '' );

            $plugins = array();
            foreach ( $this->core->instances() as $instance ) {
                $tier = 'free';
                $am   = $instance->access_manager();
                if ( $am && method_exists( $am, 'is_premium' ) && $am->is_premium() ) {
                    $services = class_exists( '\\XTFW\\Core\\Framework' ) ? \XTFW\Core\Framework::services( $instance->plugin_slug() ) : null;
                    $tier     = ( $services && $services->gate()->is_pro() ) ? 'pro' : 'pro-inactive';
                }
                $plugins[] = array(
                    'name'      => $instance->plugin_name(),
                    'version'   => $instance->plugin_version(),
                    'framework' => $instance->plugin_framework_version(),
                    'latestFw'  => (bool) $instance->plugin_is_latest_framework_version(),
                    'path'      => plugin_basename( $instance->plugin_path() ),
                    'market'    => (string) $instance->market(),
                    'tier'      => $tier,
                    'url'       => $instance->plugin_self_admin_url(),
                );
            }

            $modules = array();
            if ( $this->core->has_modules() ) {
                foreach ( $this->core->modules()->all() as $module ) {
                    $modules[] = array(
                        'name'     => $module->menu_name(),
                        'path'     => plugin_basename( $module->path() ),
                        'sharedBy' => array_values( (array) $module->shared_by() ),
                        'url'      => $module->admin_url(),
                    );
                }
            }

            $templates = array();
            if ( ! empty( $this->_theme['templates']['overrides'] ) ) {
                foreach ( $this->_theme['templates']['overrides'] as $plugin_name => $data ) {
                    $files = array();
                    foreach ( $data['overrides'] as $override ) {
                        $files[] = array(
                            'file'     => $override['file'],
                            'version'  => (string) $override['version'],
                            'core'     => (string) $override['core_version'],
                            'outdated' => $override['core_version'] && ( empty( $override['version'] ) || version_compare( $override['version'], $override['core_version'], '<' ) ),
                        );
                    }
                    $templates[] = array(
                        'plugin'   => $plugin_name,
                        'outdated' => (int) $data['outdated'],
                        'files'    => $files,
                    );
                }
            }

            $checks = array();
            $items  = ( is_array( $info ) && ! empty( $info['system_info'] ) ) ? $info['system_info'] : array();
            foreach ( $items as $key => $item ) {
                $value  = $item['value'];
                $state  = isset( $item['errors'] ) ? 'error' : 'ok';
                $notes  = array();
                if ( false !== strpos( $key, '_enabled' ) ) {
                    $display = $value ? __( 'Enabled', 'xt-framework' ) : __( 'Disabled', 'xt-framework' );
                } elseif ( 'wp_memory_limit' === $key ) {
                    $display = size_format( $value );
                    if ( 'ok' === $state && $value < $recommended ) {
                        $state   = 'warn';
                        /* translators: %s: memory size. */
                        $notes[] = sprintf( __( 'For best results, set at least %s of memory. Ask your host to raise it.', 'xt-framework' ), size_format( $recommended ) );
                    }
                } else {
                    $display = 'n/a' === $value ? __( 'N/A', 'xt-framework' ) : (string) $value;
                    if ( 'min_tls_version' === $key && 'n/a' === $value && 'ok' === $state ) {
                        $state   = 'warn';
                        $notes[] = __( 'The TLS version could not be read. Updates and licence checks need TLS 1.2 or later.', 'xt-framework' );
                    }
                }
                if ( isset( $item['errors'] ) ) {
                    foreach ( $item['errors'] as $plugin => $requirement ) {
                        if ( false !== strpos( $key, '_enabled' ) ) {
                            /* translators: 1: plugin name, 2: requirement. */
                            $notes[] = sprintf( __( '%1$s needs %2$s enabled.', 'xt-framework' ), $plugin, $this->requirement_labels()[ $key ] );
                        } elseif ( 'wp_memory_limit' === $key ) {
                            /* translators: 1: plugin name, 2: memory size. */
                            $notes[] = sprintf( __( '%1$s needs at least %2$s of memory.', 'xt-framework' ), $plugin, size_format( $this->memory_size_to_num( $requirement ) ) );
                        } else {
                            /* translators: 1: plugin name, 2: version. */
                            $notes[] = sprintf( __( '%1$s needs at least version %2$s.', 'xt-framework' ), $plugin, $requirement );
                        }
                    }
                    if ( 'wp_cron_enabled' === $key ) {
                        $notes[] = __( 'Remove define( "DISABLE_WP_CRON", true ); from wp-config.php.', 'xt-framework' );
                    } elseif ( in_array( $key, array( 'min_wp_version', 'min_wc_version' ), true ) ) {
                        $notes[] = __( 'Update it for the latest features and security fixes.', 'xt-framework' );
                    } else {
                        $notes[] = __( 'Ask your hosting company to fix it.', 'xt-framework' );
                    }
                }
                $checks[] = array(
                    'id'    => $key,
                    'label' => isset( $this->requirement_labels()[ $key ] ) ? $this->requirement_labels()[ $key ] : $key,
                    'value' => $display,
                    'state' => $state,
                    'notes' => $notes,
                );
            }

            $theme = $this->_theme;

            return array(
                'general'   => array(
                    'siteUrl'   => get_site_url(),
                    'serverIp'  => $server_ip,
                    'path'      => plugin_basename( $this->core->plugin_framework_path( null, null, true ) ),
                    'framework' => $this->core->framework_version(),
                    'sdk'       => (string) $sdk,
                    'wordpress' => get_bloginfo( 'version' ),
                    'php'       => phpversion(),
                    'multisite' => is_multisite(),
                    'network'   => is_network_admin(),
                ),
                'plugins'   => $plugins,
                'modules'   => $modules,
                'theme'     => array(
                    'name'          => (string) $theme['name'],
                    'version'       => (string) $theme['version'],
                    'latest'        => (string) $theme['version_latest'],
                    'authorUrl'     => (string) $theme['author_url'],
                    'child'         => (bool) $theme['is_child_theme'],
                    'parent'        => $theme['is_child_theme'] ? array(
                        'name'    => (string) $theme['parent_name'],
                        'version' => (string) $theme['parent_version'],
                        'latest'  => (string) $theme['parent_version_latest'],
                    ) : null,
                    'woocommerce'   => (bool) $theme['has_woocommerce_support'],
                ),
                'templates' => $templates,
                'outdated'  => ! empty( $theme['templates']['outdated'] ) ? (int) $theme['templates']['outdated'] : 0,
                'checks'    => $checks,
                'errors'    => is_array( $info ) && ! empty( $info['errors'] ),
                'links'     => array(
                    'templates' => 'https://docs.xplodedthemes.com/article/127-template-structure',
                    'outdated'  => 'https://docs.xplodedthemes.com/article/128-fixing-outdated-plugin-templates',
                    'phpinfo'   => add_query_arg( '_wpnonce', wp_create_nonce( 'xtfw_view_php_info' ), admin_url( 'admin-post.php?action=xtfw_phpinfo' ) ),
                ),
            );
        }

        /**
         * Main plugin Instance
         *
         * @return XTFW_System_Status
         * @since  1.0.0
         * @author XplodedThemes
         */
        public static function instance( $core ) {
            if ( is_null( self::$_instance ) ) {
                self::$_instance = new self( $core );
            }

            return self::$_instance;
        }
    }

    // xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
    if ( ! class_exists( 'XT_Framework_System_Status', false ) ) {
    	class_alias( 'XTFW_System_Status', 'XT_Framework_System_Status' );
    }
    // xtfw-legacy-alias:end
}
