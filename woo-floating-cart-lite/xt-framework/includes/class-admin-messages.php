<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !class_exists( 'XTFW_Admin_Messages' ) ) {
    /**
     * Class that takes care of rendering common message blocks
     *
     * @since      1.0.0
     * @package    XTFW_Framework
     * @subpackage XTFW_Framework/includes
     * @author     XplodedThemes
     */
    class XTFW_Admin_Messages {
        /**
         * Core class reference.
         *
         * @since    1.0.0
         * @access   private
         * @var      XTFW_Framework    core    Core Class
         */
        private $core;

        public function __construct( $core ) {
            $this->core = $core;
        }

        public function premium_required( $scope = 'this section', $classes = array(), $tag = 'p' ) {
            // The FW3 Pro strip (3.0.0.36): Pro pill, one sentence, Upgrade, and Activate for Pro code.
            $this->pro_strip( $scope, array_merge( array('xt-framework-premium-required'), (array) $classes ), $tag );
        }

        public function premium_required_table_row( $scope = 'this section', $classes = array(), $colspan = 2 ) {
            $classes = implode( ' ', array_merge( array('xt-framework-premium-required', 'xtfw-pro-row'), (array) $classes ) );
            echo '<tr class="' . esc_attr( $classes ) . '"><td colspan="' . esc_attr( (string) absint( $colspan ) ) . '">';
            $this->pro_strip( $scope, array(), 'div' );
            echo '</td></tr>';
        }

        public function premium_required_big( $scope = 'this section', $classes = array(), $tag = 'div' ) {
            $this->pro_strip( $scope, array_merge( array('xt-framework-premium-required-big', 'is-big'), (array) $classes ), $tag );
        }

        /**
         * Where "Activate" goes: the plugin's FW3 Account route, else the licensing SDK's activation link.
         *
         * @return string
         */
        protected function activate_url() {
            if ( method_exists( $this->core, 'v3' ) && $this->core->v3() ) {
                return admin_url( 'admin.php?page=' . $this->core->plugin_slug() ) . '#/account';
            }
            return (string) $this->core->access_manager()->get_account_url();
        }

        /**
         * The FW3 Pro strip, used for every "premium required" message.
         *
         * @param string $scope   What Pro adds ("points related settings below").
         * @param array  $classes Extra classes (plugins hide or show it with these, e.g. show_if_simple).
         * @param string $tag     Wrapper tag.
         * @return void
         */
        protected function pro_strip( $scope, array $classes, $tag ) {
            $tag = ( in_array( $tag, array(
                'p',
                'div',
                'span',
                'li',
                'section'
            ), true ) ? $tag : 'div' );
            $classes = implode( ' ', array_merge( array('xtfw-pro-strip'), $classes ) );
            $name = ( method_exists( $this->core, 'plugin_menu_name' ) ? $this->core->plugin_menu_name() : $this->core->plugin_name() );
            $upgrade = (string) $this->core->access_manager()->get_upgrade_url();
            self::pro_strip_style();
            echo '<' . esc_attr( $tag ) . ' class="' . esc_attr( $classes ) . '">';
            echo '<span class="xtfw-pro-pill">' . esc_html__( 'Pro', 'xt-framework' ) . '</span>';
            echo '<span class="xtfw-pro-text">';
            /* translators: 1: what the Pro version adds, 2: plugin name. */
            echo esc_html( sprintf( __( 'The Pro version of %2$s adds %1$s.', 'xt-framework' ), $scope, $name ) );
            echo '</span>';
            echo '<span class="xtfw-pro-acts">';
            if ( '' !== $upgrade ) {
                echo '<a class="xtfw-pro-btn" href="' . esc_url( $upgrade ) . '">' . esc_html__( 'Upgrade', 'xt-framework' ) . ' <span aria-hidden="true">&rarr;</span></a>';
            }
            echo '</span>';
            echo '</' . esc_attr( $tag ) . '>';
        }

        /**
         * The strip's stylesheet (assets/css/pro-strip.css), enqueued the first time a strip renders.
         * Strips render inside admin screens, so a late enqueue prints in the admin footer.
         *
         * @return void
         */
        protected static function pro_strip_style() {
            if ( !wp_style_is( 'xtfw-pro-strip', 'registered' ) ) {
                wp_register_style(
                    'xtfw-pro-strip',
                    xtfw_dir_url( XTFW_DIR_ASSETS ) . '/css/pro-strip.css',
                    array(),
                    XTFW_VERSION
                );
            }
            wp_enqueue_style( 'xtfw-pro-strip' );
            wp_enqueue_style( 'xtfw' );
        }

    }

    // xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
    if ( !class_exists( 'XT_Framework_Admin_Messages', false ) ) {
        class_alias( 'XTFW_Admin_Messages', 'XT_Framework_Admin_Messages' );
    }
    // xtfw-legacy-alias:end
}