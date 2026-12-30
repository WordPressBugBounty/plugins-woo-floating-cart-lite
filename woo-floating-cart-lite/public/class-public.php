<?php
/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-specific stylesheet and JavaScript.
 *
 * @package    XT_Woo_Floating_Cart
 * @subpackage XT_Woo_Floating_Cart/public
 * @author     XplodedThemes
 */

// If this file is called directly, abort.
if (!defined('WPINC')) {
    die;
}

class XT_Woo_Floating_Cart_Public
{

    /**
     * Core class reference.
     *
     * @since    1.0.0
     * @access   protected
     * @var      XT_Woo_Floating_Cart $core
     */
    protected $core;

    /**
     * Var that holds the menu class object.
     *
     * @since    1.0.0
     * @access   public
     * @var      XT_Woo_Floating_Cart_Theme_Fixes $theme_fixes Theme Fixes
     */
    public $theme_fixes;

    /**
     * Initialize the class and set its properties.
     *
     * @param XT_Woo_Floating_Cart $core Plugin core class
     *
     * @since    1.0.0
     */
    public function __construct($core)
    {

        $this->core = $core;

        $ajax_class = class_exists( 'XT_Woo_Floating_Cart_Ajax_Pro' ) ? 'XT_Woo_Floating_Cart_Ajax_Pro' : 'XT_Woo_Floating_Cart_Ajax';
        new $ajax_class( $this->core );
        $this->theme_fixes = new XT_Woo_Floating_Cart_Theme_Fixes($this->core);

        add_action('wp_enqueue_scripts', array($this, 'enqueue_styles'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));

        add_filter('rocket_cache_wc_empty_cart', '__return_false');
        add_filter('woocommerce_cart_item_price', array($this, 'change_cart_price_display'), 30, 3);
        add_action('xt_woofc_cart_body_header', array($this, 'render_wc_notices'), 99);
        add_action('xt_woofc_cart_body_header', array($this, 'after_wc_notices'), 99);
        add_filter('body_class', array($this, 'body_class') );
        add_action('wp_footer', array($this, 'render'));

    }

    public function enabled()
    {

        if ($this->should_not_load() || $this->is_cart_page() || is_checkout()) {
            return false;
        }

        // WooCommerce loads no cart when the address looks like a REST request (contains "wp-json/"),
        // even when WordPress answers it with a normal page, such as a "not found" page.
        if (empty(WC()->cart)) {
            return false;
        }

        // The settings preview keeps a hidden cart on the page, so this setting can change in place.
        if ($this->hidden_on_this_page()) {
            return (bool) apply_filters('xt_woofc_keep_hidden_cart', false);
        }

        return true;
    }

    /**
     * Is the current page one of the "Hide cart on these pages" pages.
     *
     * @return bool
     */
    public function hidden_on_this_page()
    {

        $exclude_pages = array_filter(array_map('absint', (array) $this->core->customizer()->get_option('hidden_on_pages', array())));
        if (empty($exclude_pages)) {
            return false;
        }

        if (is_page($exclude_pages)) {
            return true;
        }

        // The WooCommerce shop and the blog's posts page are archives, not pages, so is_page() misses them.
        // Product search results are the shop archive too; like category pages, they keep the cart.
        if (function_exists('is_shop') && is_shop() && !is_search() && in_array((int) wc_get_page_id('shop'), $exclude_pages, true)) {
            return true;
        }

        if (is_home() && in_array((int) get_option('page_for_posts'), $exclude_pages, true)) {
            return true;
        }

        return (bool) apply_filters('xt_woofc_hidden_on_this_page', false, $exclude_pages);
    }

    function body_class( $classes ) {

        // The cart background (cart_body_bg_color became bg_color in 2.6.0); empty follows the default white.
        $body_color              = $this->core->customizer()->get_option('bg_color', '' );
        $body_color              = ! empty( $body_color ) ? $body_color : '#ffffff';
        $body_is_light           = xtfw_hex_is_light($body_color);

        $classes[] = 'xt_woofc-'.($body_is_light ? 'is-light' : 'is-dark');

        return $classes;
    }

    public function is_cart_page()
    {

        $cart_page_id = wc_get_page_id('cart');

        return is_page($cart_page_id);
    }

    public function should_not_load()
    {

        $should_not_load = false;

        // skip if Divi or Elementor builder
        if (!empty($_GET['et_fb']) || !empty($_GET['elementor-preview'])) {
            $should_not_load = true;
        }

        // skip if within and admin iframe
        if(defined('IFRAME_REQUEST')) {
            $should_not_load = true;
        }

        return apply_filters('xt_woofc_should_not_load', $should_not_load);
    }


    /**
     * Register the stylesheets for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    /**
     * The cart's stylesheet. Pro uses its own build, which adds the Pro parts.
     *
     * @return string
     */
    protected function stylesheet_file()
    {
        return 'frontend.css';
    }

    public function enqueue_styles()
    {

        if (!$this->enabled()) {
            return;
        }

        wp_enqueue_style('xt-icons');

        wp_register_style(
            $this->core->plugin_slug(),
            $this->core->plugin_url('public/assets/css', $this->stylesheet_file()),
            array(),
            $this->core->plugin_version(),
            'all'
        );
        wp_enqueue_style($this->core->plugin_slug());

        $theme_css = $this->theme_colours_css();

        if ( '' !== $theme_css ) {
            wp_add_inline_style( $this->core->plugin_slug(), $theme_css );
        }
    }

    /**
     * The cart's colours follow the active theme's palette (theme.json / Global Styles) wherever the
     * store has not set its own: these defaults print right after the plugin's stylesheet, and the
     * colours saved in the plugin's settings (Xirki CSS, printed later) still win. A classic theme
     * without a palette keeps the plugin's own defaults.
     *
     * Filter `xt_woofc_theme_colours` ( array $vars, array $slugs ) to change or add mappings.
     *
     * @since 2.9.0
     * @return string CSS ('' when the theme has no palette).
     */
    public function theme_colours_css() {

        if ( ! function_exists( 'wp_get_global_settings' ) ) {
            return '';
        }

        $palette = wp_get_global_settings( array( 'color', 'palette' ) );
        $slugs   = array();

        foreach ( array( 'theme', 'custom' ) as $origin ) {
            foreach ( ( is_array( $palette ) && ! empty( $palette[ $origin ] ) ) ? (array) $palette[ $origin ] : array() as $colour ) {
                if ( ! empty( $colour['slug'] ) ) {
                    $slugs[ sanitize_key( $colour['slug'] ) ] = true;
                }
            }
        }

        $pick = function ( $candidates ) use ( $slugs ) {
            foreach ( $candidates as $slug ) {
                if ( isset( $slugs[ $slug ] ) ) {
                    return 'var(--wp--preset--color--' . $slug . ')';
                }
            }
            return '';
        };

        $ink    = $pick( array( 'contrast', 'foreground', 'text', 'dark' ) );
        $ground = $pick( array( 'base', 'background', 'light' ) );

        if ( '' === $ink || '' === $ground ) {
            return '';
        }

        $muted   = $pick( array( 'muted', 'contrast-2', 'secondary-text', 'foreground-muted' ) );
        $border  = $pick( array( 'border', 'contrast-3', 'base-3' ) );
        $surface = $pick( array( 'surface', 'base-2', 'subtle' ) );
        $success = $pick( array( 'success', 'positive' ) );
        $error   = $pick( array( 'error', 'sale', 'danger', 'negative' ) );

        $muted   = $muted ? $muted : 'color-mix(in srgb, ' . $ink . ' 72%, ' . $ground . ')';
        $border  = $border ? $border : 'color-mix(in srgb, ' . $ink . ' 16%, ' . $ground . ')';
        $surface = $surface ? $surface : 'color-mix(in srgb, ' . $ink . ' 6%, ' . $ground . ')';

        $vars = array(
            // Ink actions on the theme's ground, the theme's secondary text and hairlines.
            '--xt-woofc-primary-color'                => $ink,
            '--xt-woofc-accent-color'                 => $ink,
            '--xt-woofc-color'                        => $muted,
            '--xt-woofc-bg-color'                     => $ground,
            '--xt-woofc-border-color'                 => $border,
            '--xt-woofc-surface-color'                => $surface,
            '--xt-woofc-header-color'                 => $muted,
            // Counts are ink, never sale red.
            '--xt-woofc-badge-bg-color'               => $ink,
            '--xt-woofc-counter-color'                => $ground,
            '--xt-woofc-menu-badge-color'             => $ground,
            '--xt-woofc-shortcode-badge-color'        => $ground,
            '--xt-woofc-checkout-btn-color'           => $ground,
            // Coupon actions are secondary (outline) buttons; the saving is the theme's success colour.
            '--xt-woofc-coupon-button-bg-color'       => 'transparent',
            '--xt-woofc-coupon-button-text-color'     => $ink,
            '--xt-woofc-coupon-button-border-color'   => $ink,
            '--xt-woofc-coupon-button-hover-bg-color' => $surface,
            '--xt-woofc-spinner-overlay-color'        => 'color-mix(in srgb, ' . $ground . ' 60%, transparent)',
        );

        if ( $success ) {
            $vars['--xt-woofc-success-color']              = $success;
            $vars['--xt-woofc-coupon-savings-text-color'] = $success;
        } else {
            $vars['--xt-woofc-coupon-savings-text-color'] = $ink;
        }

        if ( $error ) {
            $vars['--xt-woofc-error-color'] = $error;
        }

        // The theme's control radius (button border radius in Global Styles), when it sets one.
        if ( function_exists( 'wp_get_global_styles' ) ) {
            $radius = wp_get_global_styles( array( 'elements', 'button', 'border', 'radius' ) );
            if ( is_string( $radius ) && '' !== $radius ) {
                if ( 0 === strpos( $radius, 'var:' ) ) {
                    $radius = 'var(--wp--' . str_replace( '|', '--', substr( $radius, 4 ) ) . ')';
                }
                if ( preg_match( '/^[a-z0-9.%()\s,+*\/-]+$/i', $radius ) ) {
                    $vars['--xt-woofc-control-radius'] = $radius;
                }
            }
        }

        /**
         * Theme colour defaults of the cart.
         *
         * @since 2.9.0
         * @param array $vars  CSS custom property => value.
         * @param array $slugs Palette slugs of the theme (and Global Styles).
         */
        $vars = (array) apply_filters( 'xt_woofc_theme_colours', $vars, array_keys( $slugs ) );

        $css = '';
        foreach ( $vars as $name => $value ) {
            if ( is_string( $name ) && 0 === strpos( $name, '--xt-woofc-' ) && is_string( $value ) && '' !== $value && false === strpbrk( $value, ';{}<>' ) ) {
                $css .= $name . ':' . $value . ';';
            }
        }

        return '' !== $css ? ':root{' . $css . '}' : '';
    }

    /**
     * Register the JavaScript for the public-facing side of the site.
     *
     * @since    1.0.0
     */
    public function enqueue_scripts()
    {

        if ($this->core->customizer()->get_option_bool('active_cart_body_lock_scroll', false)) {
            // Footer: only used once the cart opens.
            wp_enqueue_script('xt-body-scroll-lock', $this->core->plugin_url('public') . 'assets/vendors/bodyScrollLock' . XTFW_SCRIPT_SUFFIX . '.js', array(), $this->core->plugin_version(), true);
        }

        if (!$this->is_cart_page()) {
            wp_dequeue_script('wc-cart');
        }

        // MAIN SCRIPT
        wp_register_script(
            $this->core->plugin_slug(),
            $this->core->plugin_url('public/assets/js', 'frontend' . XTFW_SCRIPT_SUFFIX . '.js'),
            array(
                'jquery',
                'xt-jquery-ajaxqueue'
            ),
            $this->core->plugin_version(),
            true
        );

        wp_localize_script($this->core->plugin_slug(), 'XT_WOOFC', apply_filters('xt_woofc_script_vars', $this->get_script_vars()));


        if (!$this->enabled()) {
            return;
        }

        wp_enqueue_script($this->core->plugin_slug());
    }

    /**
     * @return array
     */
    public function get_script_vars()
    {

        return array(
            'home_url' => home_url(),
            'is_customize_preview' => is_customize_preview(),
            'wc_ajax_url' => $this->core->wc_ajax()->get_ajax_url(),
            // Without a session yet, the key of a guest would be refused as soon as the first product starts one: the script asks for it then.
            'nonce' => is_user_logged_in() || ( WC()->session && method_exists( WC()->session, 'has_session' ) && WC()->session->has_session() ) ? wp_create_nonce('woocommerce_xt_woofc_cart_action') : '',
            'layouts' => $this->core->customizer()->breakpointsJson(),
            'body_lock_scroll' => $this->core->customizer()->get_option_bool('active_cart_body_lock_scroll', false),
            'theme_cart_opens_cart' => $this->core->customizer()->get_option_bool('theme_cart_opens_cart', true),
            'theme_cart_selectors' => $this->theme_cart_selectors(),
            'lang' => array(
                'loading' => esc_html__('Loading', 'woo-floating-cart'),
                'min_qty_required' => esc_html__('Min quantity required', 'woo-floating-cart'),
                'max_stock_reached' => esc_html__('Stock limit reached', 'woo-floating-cart'),
                'request_failed' => esc_html__('Your cart could not be updated. Please refresh the page and try again.', 'woo-floating-cart'),
                'title' => esc_html__('Cart', 'woo-floating-cart'),
                'checkout' => xt_woofc_checkout_label(),
                'wait' => xt_woofc_checkout_processing_label()
            )
        );
    }

    /**
     * The theme's own cart buttons, for "Theme cart opens Floating Cart": WooCommerce's Mini-Cart block, the
     * classic header cart links of common themes, and any header link to the cart page. Always sent (the
     * setting itself is read on each click, so the settings preview turns it on and off in place).
     *
     * @return string CSS selector list.
     */
    public function theme_cart_selectors()
    {
        $selectors = array(
            '.wc-block-mini-cart__button',
            'a.cart-contents',
            '.header-cart-link',
            '.ast-site-header-cart a.cart-container',
            '.ast-site-header-cart .ast-cart-menu-wrap',
            'a.wcmenucart-contents',
        );

        $cart_url = function_exists('wc_get_cart_url') ? wc_get_cart_url() : '';

        if ('' !== $cart_url) {
            $href = '[href="' . addcslashes($cart_url, '"\\') . '"]';
            foreach (array('header', '.site-header', '#masthead', '[role="banner"]') as $header) {
                $selectors[] = $header . ' a' . $href;
            }
        }

        $selectors = (array) apply_filters('xt_woofc_theme_cart_selectors', $selectors);

        return implode(',', array_filter(array_map('trim', $selectors)));
    }

    public function change_cart_price_display($price, $values, $cart_item_key)
    {
        $slashed_price = $values['data']->get_price_html();
        $is_on_sale = $values['data']->is_on_sale();
        if ($is_on_sale) {
            $price = $slashed_price;
        }
        return $price;
    }

    public function get_product_image_data($product)
    {

        $image_id = $product->get_image_id();

        return wp_get_attachment_image_src($image_id, 'woocommerce_thumbnail', 0);
    }

    public function render_wc_notices() {

        $notices = force_balance_tags(xtfw_ob_get_clean(function() {
            do_action('woocommerce_check_cart_items');
            do_action('xt_woofc_set_notices');
            wc_print_notices();
        }));

        $this->core->frontend()->deduplicate_notices();
        ?>
        <div class="xt_woofc-wc-notices">
            <?php echo wp_kses_post( $notices ); ?>
        </div>
        <?php
    }

    public function after_wc_notices() {

        echo wp_kses_post( force_balance_tags(xtfw_ob_get_clean(function() {
            do_action('xt_woofc_after_notices');
        })) );
    }

    public function deduplicate_notices() {

        $all_notices  = WC()->session->get( 'wc_notices', array() );
        $notice_types = array( 'error' );

        $exists = [];
        $duplicates = 0;
        foreach ( $notice_types as $notice_type ) {
            if (wc_notice_count($notice_type) > 0) {

                foreach ($all_notices[$notice_type] as $key => $notice) {
                    $message = isset($notice['notice']) ? $notice['notice'] : $notice;
                    if(in_array($message, $exists)) {
                        unset($all_notices[$notice_type][$key]);
                        $duplicates++;
                    }else{
                        $exists[] = $message;
                    }
                }
            }
        }

        if($duplicates > 0) {
            WC()->session->set('wc_notices', $all_notices);
        }
    }

    public function define_cart_constant()
    {
        wc_maybe_define_constant('WOOCOMMERCE_CART', true);
    }

    public function render()
    {

        if (!$this->enabled()) {
            return false;
        }

        ?>
        <div id="xt_woofc" class="<?php echo esc_attr(xt_woofc_class()); ?>" <?php xt_woofc_attributes(); ?>>

            <?php
            // for some reason, woocommerce-product-addon plugin does not work when this is added.
            if(!function_exists('PPOM')): ?>
            <form class="cart xt_woofc-hide"></form>
            <?php endif; ?>

            <?php do_action('xt_woofc_before_cart'); ?>

            <?php $this->core->get_template('parts/cart'); ?>

            <?php do_action('xt_woofc_after_cart'); ?>

        </div>
        <?php
    }
}
