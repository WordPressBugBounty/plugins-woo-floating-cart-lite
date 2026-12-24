<?php
/**
 * The Ajax functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the admin-specific stylesheet and JavaScript.
 *
 * @package    XT_Woo_Floating_Cart
 * @subpackage XT_Woo_Floating_Cart_Ajax/public
 * @author     XplodedThemes
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

class XT_Woo_Floating_Cart_Ajax {

    /**
     * Core class reference.
     *
     * @since    1.0.0
     * @access   private
     * @var      XT_Woo_Floating_Cart $core
     */
    protected $core;

	/**
	 * Var that holds the cart notice
	 *
	 * @since    1.0.0
	 * @access   public
	 * @var      string  $notice   Notice
	 */
	public $notice = '';

	/**
	 * Core class reference.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      XT_Woo_Floating_Cart    $core    Core Class
	 */
	public function __construct($core) {

		$this->core = $core;

        // Add WC Ajax Events
		add_filter($this->core->plugin_prefix('wc_ajax_add_events'), array( $this, 'ajax_add_events'), 1);

		// Set Fragments
		add_filter( 'woocommerce_add_to_cart_fragments', array( $this, 'cart_fragments'), 1);

		// Remove / Restore hooks
		add_filter( 'woocommerce_remove_cart_item', array( $this, 'remove_cart_item'), 10, 2 );
		add_filter( 'woocommerce_cart_item_restored', array(  $this, 'cart_item_restored'), 10, 2 );

		// Added to cart action
		add_action( 'woocommerce_add_to_cart', array( $this, 'added_to_cart'), 10, 0 );

		// The cart shows what was added, so WooCommerce's "View cart" link is not needed
		add_filter( 'xt_framework_add-to-cart_customizer_option', array( $this, 'hide_view_cart_link' ), 10, 2 );

	}

	/**
	 * Hide WooCommerce's "View cart" link wherever the floating cart is on the page: the cart opens,
	 * counts or animates on every add, so the link would only repeat it. Pages where the cart is off
	 * (cart, checkout, "Hide cart on these pages") keep the add-to-cart module's own setting.
	 *
	 * @param mixed  $value Saved value of the add-to-cart module setting.
	 * @param string $id    Setting id.
	 *
	 * @return mixed
	 */
	public function hide_view_cart_link( $value, $id ) {

		if ( 'hide_view_cart_button' !== $id || is_admin() || ! did_action( 'wp' ) ) {
			return $value;
		}

		$frontend = $this->core->frontend();

		return ( $frontend && $frontend->enabled() ) ? '1' : $value;
	}

	/**
	 * Add ajax events
	 */
	public function ajax_add_events($ajax_events) {

		$ajax_events[] = array(
			'function' => 'xt_woofc_update',
			'callback' => array($this, 'update_qty'),
			'nopriv' => true
		);

		$ajax_events[] = array(
			'function' => 'xt_woofc_remove',
			'callback' => array($this, 'remove_item'),
			'nopriv' => true
		);

		$ajax_events[] = array(
			'function' => 'xt_woofc_restore',
			'callback' => array($this, 'restore_item'),
			'nopriv' => true
		);

		$ajax_events[] = array(
			'function' => 'xt_woofc_refresh_nonce',
			'callback' => array($this, 'refresh_nonce'),
			'nopriv' => true
		);

		return $ajax_events;
	}

	/**
	 * Return a fresh cart-action nonce for cached pages and renewed sessions.
	 */
	public function refresh_nonce() {

		if ( WC()->session && method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}

		wp_send_json(
			array(
				'nonce' => wp_create_nonce( 'woocommerce_xt_woofc_cart_action' ),
			)
		);
	}

	public function set_notice( $notice, $type = 'success' ){
		$this->notice = '<span class="xt_woofc-notice xt_woofc-notice-'.esc_attr($type).'" data-type="'.esc_attr($type).'">'.$notice.'</span>';
	}

	public function get_notice(){

		if(empty($this->notice)) {
			return null;
		}

		$notice = $this->notice;

		$notice = apply_filters( 'xt_woofc_notice_html', $notice );

		$this->notice = '';

		return $notice;
	}

	public function cart_fragments( $fragments ) {

        /* @var $frontend XT_Woo_Floating_Cart_Public */
        $frontend = $this->core->frontend();

        $frontend->define_cart_constant();

		WC()->cart->calculate_totals();

		$type               = ! empty( $_POST['type'] ) ? sanitize_text_field( $_POST['type'] ) : null;
		$single_add_to_cart = ! empty( $_GET['wc-ajax'] ) && $_GET['wc-ajax'] === 'xt_atc_single';

        $add_to_cart_module = $this->core->modules()->get('add-to-cart');
        if($single_add_to_cart && $add_to_cart_module->customizer()->get_option_bool('single_refresh_fragments', true)) {
            return $fragments;
        }

        $show_notices = !in_array($type, array('totals', 'refresh'));

		if($show_notices){

			$notice = $this->get_notice();

			if(!empty($notice)) {
				$fragments['.xt_woofc-notice'] = $notice;
			}
		}

		$total = xt_woofc_checkout_total();
		$count = WC()->cart->get_cart_contents_count();
        $previous_count = WC()->session->get( 'xt_woofc_previous_count', 0);
        $update_count_class = $previous_count !== $count ? ' xt_woofc-update-count' : '';
        WC()->session->set( 'xt_woofc_previous_count', $count);

		$fragments['.xt_woofc-checkout span.amount'] = '<span class="amount">' . $total . '</span>';
		$fragments['.xt_woofc-count'] = '<ul class="xt_woofc-count'.$update_count_class.'"><li>' . $previous_count . '</li><li>' . $count . '</li></ul>';

		if(in_array($type, array('totals', 'update', 'remove', 'restore'))) {

			foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {

				$product = xt_woofc_item_product( $cart_item, $cart_item_key );

				if ( $product && $product->exists() && $cart_item['quantity'] > 0 && apply_filters( 'woocommerce_widget_cart_item_visible', true, $cart_item, $cart_item_key ) ) {

                    $bundled_product_item = xt_woofc_is_bundled_item($cart_item);
                    $composite_product_item = xt_woofc_is_composite_item($cart_item);

                    $vars = array(
                        'product'       => $product,
                        'cart_item'     => $cart_item,
						'cart_item_key' => $cart_item_key,
                        'is_bundle_item' => $bundled_product_item,
                        'is_composite_item'  => $composite_product_item
                    );

					$fragments[ 'li[data-key="' . $cart_item_key . '"] .xt_woofc-price' ]    = $this->core->get_template( 'parts/cart/list/product/price', $vars, true );
					$fragments[ 'li[data-key="' . $cart_item_key . '"] .xt_woofc-quantity' ] = $this->core->get_template( 'parts/cart/list/product/quantity', $vars, true );
				}
			}

		}else{

			$list = $this->core->get_template( 'parts/cart/list', array(), true );
			$fragments['.xt_woofc-list-wrap'] = $list;
		}

		$fragments = $this->extra_fragments( $fragments, $frontend );

        $fragments['.xt_woofc-wc-notices'] = xtfw_ob_get_clean(function() {
            $this->core->frontend()->render_wc_notices();
        });

		return $fragments;
	}

	/**
	 * Update item qty
	 */
	public function update_qty() {
		check_ajax_referer('woocommerce_xt_woofc_cart_action', 'security');

        $this->core->frontend()->define_cart_constant();

		$cart_item_key = ! empty( $_POST['cart_item_key'] ) ? sanitize_text_field( $_POST['cart_item_key'] ) : null;

		if (!empty( $cart_item_key ) ) {

            $cart_item = xt_woofc_get_cart_item($cart_item_key);

            $cart_item_qty = intval( $_POST['cart_item_qty'] );

            // Update cart validation
            $passed_validation = apply_filters( 'woocommerce_update_cart_validation', true, $cart_item_key, $cart_item, $cart_item_qty );

            $_product = xt_woofc_item_product( $cart_item, $cart_item_key );

            // is_sold_individually
            if ( !empty($_product) && $_product->is_sold_individually() && $cart_item_qty > 1 ) {
                $passed_validation = false;
            }

            if ( $passed_validation ) {
                WC()->cart->set_quantity( $cart_item_key, $cart_item_qty, false );
            }

		}

		WC_Ajax::get_refreshed_fragments();
	}

	/**
	 * Remove item
	 */
	public function remove_item() {
		check_ajax_referer('woocommerce_xt_woofc_cart_action', 'security');

        $this->core->frontend()->define_cart_constant();

		$cart_item_key = ! empty( $_POST['cart_item_key'] ) ? sanitize_text_field( $_POST['cart_item_key'] ) : null;

		if (!empty( $cart_item_key ) ) {

			WC()->cart->remove_cart_item( $cart_item_key );

			$this->set_notice( sprintf(
				/* translators: %s: Undo link. */
				esc_html__( 'Item Removed. %s', 'woo-floating-cart' ),
				'<a class="xt_woofc-undo" href="#">'.esc_html__( 'Undo', 'woo-floating-cart' ).'</a>'
			));
		}

		WC_Ajax::get_refreshed_fragments();
	}


	/**
	 * Restore last removed item
	 */
	public function restore_item() {
		check_ajax_referer('woocommerce_xt_woofc_cart_action', 'security');

        $this->core->frontend()->define_cart_constant();

		$cart_item_key = ! empty( $_POST['cart_item_key'] ) ? sanitize_text_field( $_POST['cart_item_key'] ) : null;

		if ( !empty( $cart_item_key ) ) {

			WC()->cart->restore_cart_item( $cart_item_key );

			$cart_contents = WC()->cart->get_cart_contents();
			$restored      = isset( $cart_contents[ $cart_item_key ] );

			/**
			 * Fires after "Undo" asked for a removed line. Whatever was kept for the line can be taken again here, or on
			 * "woocommerce_cart_item_restored", where taking the line out again refuses the undo.
			 *
			 * @param string $cart_item_key Cart item key.
			 * @param bool   $restored      The line is back in the cart.
			 */
			do_action( 'xt_woofc_item_restored', $cart_item_key, $restored );

			if ( $restored ) {
				$this->set_notice( esc_html__( 'Item restored successfully!', 'woo-floating-cart' ) );
			} else {
				/**
				 * Filters what the cart says when a removed line can't come back. Empty: say nothing, because the
				 * plugin that refused it says so itself.
				 *
				 * @param string $notice        Text.
				 * @param string $cart_item_key Cart item key.
				 */
				$notice = (string) apply_filters( 'xt_woofc_restore_refused', __( 'This item isn\'t available any more.', 'woo-floating-cart' ), $cart_item_key );
				if ( '' !== $notice ) {
					$this->set_notice( esc_html( $notice ), 'error' );
				}
			}
		}

		WC_Ajax::get_refreshed_fragments();
	}

	/**
	 * More fragments for the cart's own parts (Pro builds add theirs in XT_Woo_Floating_Cart_Ajax_Pro).
	 *
	 * @param array                       $fragments Fragments.
	 * @param XT_Woo_Floating_Cart_Public $frontend  Frontend.
	 * @return array
	 */
	protected function extra_fragments( $fragments, $frontend ) {
		return $fragments;
	}

	public function remove_cart_item( $cart_item_key, $cart ) {

		$position = array_search( $cart_item_key, array_keys( $cart->cart_contents ) );
		WC()->session->set( 'xt_woofc_removed_position', $position );
	}

	public function cart_item_restored( $cart_item_key, $cart ) {

        // Taken out again by the plugin that keeps its places.
        if ( empty( $cart->cart_contents[ $cart_item_key ] ) ) {
            return;
        }

        $restored_item = $cart->cart_contents[ $cart_item_key ];

        $bundled_product_item = xt_woofc_is_bundled_item($restored_item);

		if ( ! $bundled_product_item ) {

			$position      = WC()->session->get( 'xt_woofc_removed_position' );

			array_splice( $cart->cart_contents, $position, 0, array( $restored_item ) );

			$cart->cart_contents = $this->replace_array_key( $cart->cart_contents, "0", $cart_item_key );
		}

		WC()->session->__unset( 'xt_woofc_removed_position' );
	}

	public function added_to_cart(){

		$this->set_notice( esc_html__( 'Item added to cart.', 'woo-floating-cart' ) );
	}

	public function replace_array_key( $arr, $oldkey, $newkey ) {

		if ( array_key_exists( $oldkey, $arr ) ) {
			$keys                                   = array_keys( $arr );
			$keys[ array_search( $oldkey, $keys ) ] = $newkey;

			return array_combine( $keys, $arr );
		}

		return $arr;
	}

}
