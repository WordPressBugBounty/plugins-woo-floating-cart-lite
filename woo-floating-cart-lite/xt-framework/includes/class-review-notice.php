<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'XTFW_Review_Notice' ) ) {

    /**
     * Class that takes care of adding plugin review notice after X days
     *
     * @package    XTFW_Framework
     * @subpackage XTFW_Framework/includes
     * @author     XplodedThemes
     */

    class XTFW_Review_Notice {

        /**
         * Core class reference.
         *
         * @since    1.0.0
         * @access   protected
         * @var      XTFW_Framework   $core    Core Class
         */
        protected $core;

        /**
         * Review url
         *
         * @since    1.0.0
         * @access   public
         * @var      string $review_url
         */
        public $review_url = '';

        /**
         * Interval in days between reminder notice
         *
         * @since    1.0.0
         * @access   public
         * @var      int $days_interval
         */
        public $days_interval = 7;

        /**
         * Max days before stopping the reminder notice
         *
         * @since    1.0.0
         * @access   public
         * @var      int $max_days
         */
        public $max_days = 120;

        /**
         * Check if a notice is currently active
         *
         * @since    1.0.0
         * @access   public
         * @var      bool $active_notice
         */
        public static $active_notice = false;

        /**
         * Construct.
         *
         * @since    1.0.0
         * @access   public
         * @var      XTFW_Framework $core Core Class
         */
        public function __construct( $core ) {

            $this->core = $core;

            $market_product   = $this->core->plugin()->market_product();
            $wporg_slug       = ! empty( $market_product->wporg_slug ) ? $market_product->wporg_slug : $market_product->freemium_slug;
            $this->review_url = 'https://wordpress.org/support/plugin/' . $wporg_slug . '/reviews/#new-post';

            // Add Ajax Events
            add_filter($this->core->plugin_prefix('ajax_add_events'), array($this, 'ajax_add_events'), 1);

            // The click handler, attached once for all plugins. The `xtfw_admin_inline_scripts` filter it
            // used to join was removed in 2.5.19, which left the notice's buttons doing nothing.
            if(!did_action('xtfw_review_scripts_appended')) {
                add_action('admin_enqueue_scripts', array($this, 'enqueue_inline_script'), 20);
                do_action('xtfw_review_scripts_appended');
            }

            if(!$this->enabled()) {
                return;
            }

            self::$active_notice = true;

            // Init Review Notice
            add_action( 'init', array( $this, 'add_review_notice' ) );
        }

        public function enabled() {

            // A quiet plugin asks on its own pages only, and leaves the turn to the others elsewhere.
            if ( class_exists( '\\XTFW\\Admin\\Quiet' ) && \XTFW\Admin\Quiet::hides( $this->core ) ) {
                return false;
            }

            $min_days_trigger = $this->get_min_days_trigger();
            $days_passed = $this->get_days_passed();

            return $min_days_trigger !== -1 && $days_passed >= $min_days_trigger && !self::$active_notice;
        }

        public function ajax_add_events($ajax_events) {

            $ajax_events[] = array(
                'function' => $this->core->plugin_short_prefix('plugin_rate_action'),
                'callback' => array($this, 'ajax_plugin_rate_action')
            );

            return $ajax_events;
        }

        public function get_min_days_trigger() {

            $option_key = $this->core->plugin_short_prefix('review_notice_min_days');
            return intval(get_option($option_key, $this->days_interval));
        }

        public function set_min_days_trigger($value) {

            $option_key = $this->core->plugin_short_prefix('review_notice_min_days');
            return update_option($option_key, $value);
        }

        public function get_days_passed() {

            $install_timestamp = $this->core->plugin_migrations()->installed_time;
            $current_time = time();

            $date_diff = $current_time - $install_timestamp;

            return intval(round($date_diff / (60 * 60 * 24)));
        }

        public function get_readable_days_passed() {

            $install_timestamp = $this->core->plugin_migrations()->installed_time;
            $current_time = time();

            return human_time_diff($install_timestamp, $current_time);
        }

        public function ajax_plugin_rate_action() {

            if ( ! $this->can_answer() ) {
                wp_send_json_error( array( 'message' => esc_html__( 'You are not allowed to dismiss this notice.', 'xt-framework' ) ), 403 );
            }

            check_ajax_referer( $this->core->plugin_short_prefix( 'wp_rate_action_nonce' ), '_nonce' );

            $rate_action = isset( $_POST['rate_action'] ) && is_scalar( $_POST['rate_action'] ) ? sanitize_key( wp_unslash( $_POST['rate_action'] ) ) : '';

            if ( ! in_array( $rate_action, array( 'not-enough', 'done-rating' ), true ) ) {
                wp_send_json_error( array( 'message' => esc_html__( 'Invalid review action.', 'xt-framework' ) ), 400 );
            }

            $this->answer($rate_action);

            wp_send_json_success();
        }

        /**
         * May the current user answer the review request.
         *
         * @since 3.0.0.50
         * @return bool
         */
        public function can_answer() {
            return current_user_can( $this->core->plugin_dependencies()->depends_on( 'WooCommerce' ) ? 'manage_woocommerce' : 'manage_options' );
        }

        /**
         * Store the answer, and let the other XT plugins wait their turn.
         *
         * @since 3.0.0.50
         * @param string $rate_action done-rating|not-enough.
         */
        public function answer( $rate_action ) {

            $this->rate_plugin($rate_action);

            // Apply the "Nope, maybe later" action to the rest of the active XT plugins as well.
            foreach (XTFW_Framework::instances() as $instance) {

                if($instance->plugin_slug() === $this->core->plugin_slug()) {
                    continue;
                }

                $reviewNotice = $instance->plugin_review_notice();
                if (!empty($reviewNotice)) {
                    $reviewNotice->rate_plugin('not-enough', 1);
                }
            }
        }

        public function rate_plugin($rate_action, $days_interval = null) {

            $min_days_trigger = $this->get_min_days_trigger();
            $days_passed = $this->get_days_passed();
            $days_interval = !empty($days_interval) ? $days_interval : $this->days_interval;

            if ( -1 === $min_days_trigger ) {
                return;
            }

            if ('done-rating' === $rate_action) {

                $min_days_trigger = -1;

            } else {

                if($min_days_trigger > $this->max_days) {
                    $min_days_trigger = -1;
                }else {
                    $min_days_trigger = $days_passed + $days_interval;
                }
            }

            $this->set_min_days_trigger($min_days_trigger);
        }

        public function add_review_notice() {

            $current_user = wp_get_current_user();
            $first_name = ucfirst(strtolower(!empty($current_user->user_firstname) ? $current_user->user_firstname : $current_user->display_name));

            $time_passed = $this->get_readable_days_passed();
            $action = $this->core->ajax()->get_ajax_action('plugin_rate_action');

            $message = array(
                'id'            => 'review-' . $this->core->plugin_slug(),
                'label'         => '', // The sentence names the plugin.
                'text'          => sprintf(
                    /* translators: 1: user's first name, 2: plugin name, 3: time since installation. */
                    esc_html__( 'Hey %1$s, you have been using %2$s for %3$s. Would you leave it a quick review on WordPress.org? It helps other store owners find it.', 'xt-framework' ),
                    esc_html( $first_name ),
                    '<strong>' . esc_html( $this->core->plugin_menu_name() ) . '</strong>',
                    esc_html( $time_passed )
                ),
                // The click handler reads the Ajax action and nonce from the actions row.
                'actions_attrs' => array(
                    'data-action' => $action,
                    'data-nonce'  => wp_create_nonce( $this->core->plugin_short_prefix('wp_rate_action_nonce') ),
                ),
                'actions'       => array(
                    array(
                        'label'   => __( 'Leave a review', 'xt-framework' ),
                        'url'     => $this->review_url,
                        'target'  => '_blank',
                        'primary' => true,
                        'attrs'   => array( 'data-rate-action' => 'done-rating' ),
                    ),
                    array(
                        'label' => __( 'Maybe later', 'xt-framework' ),
                        'url'   => '#',
                        'attrs' => array( 'data-rate-action' => 'not-enough' ),
                    ),
                    array(
                        'label' => __( 'I already did', 'xt-framework' ),
                        'url'   => '#',
                        'link'  => true,
                        'attrs' => array( 'data-rate-action' => 'done-rating' ),
                    ),
                    array(
                        'label'  => __( 'I need help first', 'xt-framework' ),
                        'url'    => 'https://xplodedthemes.com/support/',
                        'link'   => true,
                        'target' => '_blank',
                    ),
                ),
                'note'          => esc_html__( 'Georges, XplodedThemes', 'xt-framework' ),
                // Closing it is "Maybe later".
                'dismissible'   => true,
                'dismiss_label' => __( 'Maybe later', 'xt-framework' ),
                'dismiss_attrs' => array( 'data-rate-action' => 'not-enough' ),
            );

            $this->core->plugin_notices()->add_info_message($message, array('xtfw-wp-rate-notice'), false); // Queued on every request: no redirect parameter.
        }

        /**
         * Print the click handler with the framework's admin inline script, only while a review
         * notice is queued.
         */
        public function enqueue_inline_script() {

            if ( ! self::$active_notice ) {
                return;
            }

            if ( ! wp_script_is( 'xtfw-inline', 'registered' ) ) {
                wp_register_script( 'xtfw-inline', false, array( 'jquery' ), defined( 'XTFW_VERSION' ) ? XTFW_VERSION : false, false );
            }

            wp_add_inline_script( 'xtfw-inline', $this->append_inline_script( '' ) );
            wp_enqueue_script( 'xtfw-inline' );
        }

        public function append_inline_script($scripts) {

            // Delegated: the notice may be moved (Framework 3 admin apps) or printed after this runs.
            // A rate link that opens a page (the review link) keeps its default and still dismisses.
            $scripts .= '
                (function( $ ) {
                    $(document).on("click", ".xtfw-wp-rate-notice [data-rate-action]", function(evt) {

                        var link = $(this);
                        var container = link.closest(".xtfw-wp-rate-notice");
                        var data = container.find("[data-action]");

                        if ("_blank" !== link.attr("target")) {
                            evt.preventDefault();
                        }
                        evt.stopImmediatePropagation(); // The generic dismiss handler would only hide it.

                        container.slideUp(function() {
                            $(this).remove();
                        });

                        $.post(window.ajaxurl, {
                            action: data.attr("data-action"),
                            rate_action: link.attr("data-rate-action"),
                            _nonce: data.attr("data-nonce")
                        }).fail(function(error) {
                            window.console && console.log(error);
                        });
                    });
                })( jQuery );
            ';

            return $scripts;
        }

    }

    // xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
    if ( ! class_exists( 'XT_Framework_Review_Notice', false ) ) {
    	class_alias( 'XTFW_Review_Notice', 'XT_Framework_Review_Notice' );
    }
    // xtfw-legacy-alias:end
}
