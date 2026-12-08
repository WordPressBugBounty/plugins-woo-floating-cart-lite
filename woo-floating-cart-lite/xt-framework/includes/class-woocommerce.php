<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! class_exists( 'XTFW_Woocommerce' ) ) {

    class XTFW_Woocommerce {

        /**
         * Products whose block image (woocommerce/product-image) already carries the wrapper, by ID.
         *
         * @var array<int, bool>
         */
        protected static $block_wrapped = array();

        /**
         * True while the wrapper hooks run inside a block product image.
         *
         * @var bool
         */
        protected static $in_block_image = false;

        public static function wrap_product_images() {

            if(did_action('xtfw_wc_wrapped_product_images')) {
                return;
            }

            add_action('wp_enqueue_scripts', array(__CLASS__, 'enqueue_styles'));

            // Flatsome theme
            if(XTFW_Framework::first_instance()->is_theme('Flatsome')) {
                add_action('flatsome_woocommerce_shop_loop_images', array(__CLASS__, 'template_loop_before_product_thumbnail'), 9);
                add_action('flatsome_woocommerce_shop_loop_images', array(__CLASS__, 'template_loop_after_product_thumbnail'), 12);

            // Other themes
            }else {
                add_action('woocommerce_before_shop_loop_item_title', array(__CLASS__, 'template_loop_before_product_thumbnail'), 9);
                add_action('woocommerce_before_shop_loop_item_title', array(__CLASS__, 'template_loop_after_product_thumbnail'), 11);
            }

            // Block product lists (Product Collection, Product Template, Products): wrap the Product Image block.
            // Late, so plugins that edit the image block's own markup see it first.
            add_filter('render_block_woocommerce/product-image', array(__CLASS__, 'wrap_block_product_image'), 20, 3);

            do_action('xtfw_wc_wrapped_product_images');

        }

        /**
         * Whether the wrapper hooks are running inside a block product image (woocommerce/product-image).
         *
         * @return bool
         */
        public static function in_block_image() {
            return self::$in_block_image;
        }

        /**
         * Block themes have no loop thumbnail hook around the image: WooCommerce's compatibility layer
         * fires woocommerce_before_shop_loop_item_title before the title block, after the image. So the
         * Product Image block of a product list gets the wrapper itself, inside its own box (its margin,
         * border and radius stay on the outside), and the overlays sit over the photo like on classic themes.
         *
         * @param string        $block_content Rendered Product Image block.
         * @param array         $block         Parsed block.
         * @param WP_Block|null $instance      Block instance.
         * @return string
         */
        public static function wrap_block_product_image($block_content, $block, $instance = null) {

            if (empty($block_content) || strpos($block_content, 'xtfw-wc-product-image') !== false) {
                return $block_content;
            }

            $context = ($instance instanceof WP_Block) ? $instance->context : array();

            // Product lists only: a Product Image inside a Single Product block is not a loop card.
            if (empty($block['attrs']['isDescendentOfQueryLoop']) && !isset($context['queryId']) && !isset($context['query'])) {
                return $block_content;
            }

            $product_id = !empty($context['postId']) ? (int) $context['postId'] : get_the_ID();

            if (empty($product_id) || get_post_type($product_id) !== 'product') {
                return $block_content;
            }

            if (!preg_match('#^(\s*<div\b[^>]*>)(.*)(</div>\s*)$#s', $block_content, $parts)) {
                return $block_content;
            }

            // The hooks read the global post, as in a classic loop.
            $previous_post = isset($GLOBALS['post']) ? $GLOBALS['post'] : null;
            $GLOBALS['post'] = get_post($product_id); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored below.
            setup_postdata($GLOBALS['post']);

            self::$in_block_image = true;

            $classes = apply_filters('xtfw_wc_product_image_wrapper_classes', array('xtfw-wc-product-image'));
            $classes[] = 'xtfw-wc-product-image--block';
            $classes = implode(" ", array_unique($classes));

            ob_start();
            do_action('xtfw_wc_above_product_image');
            $above = ob_get_clean();

            ob_start();
            do_action('xtfw_wc_before_product_image');
            $before = ob_get_clean();

            ob_start();
            do_action('xtfw_wc_after_product_image');
            $after = ob_get_clean();

            ob_start();
            do_action('xtfw_wc_below_product_image');
            $below = ob_get_clean();

            self::$in_block_image = false;

            $GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restoring the loop's post.
            if ($previous_post) {
                setup_postdata($previous_post);
            }

            self::$block_wrapped[$product_id] = true;

            return $above
                . $parts[1]
                . '<div class="' . esc_attr($classes) . '">' . $before . $parts[2] . $after . '</div>'
                . $parts[3]
                . $below;
        }

        /**
         * In block templates the loop hook fires before the title, after the image: skip it there for
         * products whose image block is already wrapped, so no empty wrapper lands on the title.
         *
         * @return bool
         */
        protected static function is_block_template_echo() {
            return doing_filter('render_block') && !empty(self::$block_wrapped[(int) get_the_ID()]);
        }

        public static function template_loop_before_product_thumbnail() {

            if (self::is_block_template_echo()) {
                return;
            }

            $classes = apply_filters('xtfw_wc_product_image_wrapper_classes', array('xtfw-wc-product-image'));
            $classes = implode(" ", $classes);

            do_action('xtfw_wc_above_product_image');
            echo '<div class="'.esc_attr($classes).'">';
            do_action('xtfw_wc_before_product_image');

        }

        public static function template_loop_after_product_thumbnail() {

            if (self::is_block_template_echo()) {
                return;
            }

            do_action('xtfw_wc_after_product_image');
            echo '</div>';
            do_action('xtfw_wc_below_product_image');
        }

        public static function enqueue_styles() {

            wp_add_inline_style('xtfw-inline', '
            .xtfw-wc-product-image{
                position: relative;
            }
            .xtfw-wc-product-image--block{
                display: block;
                width: 100%;
                height: 100%;
            }
            ');
        }


        // @email - Email address of the receiver
        // @subject - Subject of the email
        // @heading - Heading to place inside the woocommerce template
        // @message - Body content (can be HTML)
        public static function send_email($email, $subject, $heading, $message) {

            if(!function_exists('WC')) {
                return new WP_Error( '422', __( "WooCommerce is not installed", "xt-framework" ) );
            }

            // Get woocommerce mailer from instance
            $mailer = WC()->mailer();

            // Wrap message using woocommerce html email template
            $wrapped_message = $mailer->wrap_message($heading, $message);

            // Create new WC_Email instance
            $wc_email = new WC_Email;

            // Style the wrapped message with woocommerce inline styles
            $html_message = $wc_email->style_inline($wrapped_message);

            // Send the email using wordpress mail function
            return $mailer->send( $email, $subject, $html_message, array('Content-Type: text/html; charset=UTF-8') );

        }

    }

    // xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
    if ( ! class_exists( 'XT_Framework_Woocommerce', false ) ) {
    	class_alias( 'XTFW_Woocommerce', 'XT_Framework_Woocommerce' );
    }
    // xtfw-legacy-alias:end
}