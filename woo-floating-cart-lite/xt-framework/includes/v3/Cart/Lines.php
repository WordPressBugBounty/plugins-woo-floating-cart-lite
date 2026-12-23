<?php
/**
 * Several products in one add to cart.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Cart;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * All of them, or none. A form that posts `xtfw_lines` instead of `add-to-cart`:
 *
 *     <form class="cart grouped_form" method="post">
 *         <div data-xtfw-line="adult"> …
 *             <input type="hidden" name="xtfw_lines[adult][product_id]" value="12">
 *             <input type="number" class="qty" name="xtfw_lines[adult][quantity]" value="0" min="0">
 *         </div>
 *         <button type="submit" class="single_add_to_cart_button button">…</button>
 *     </form>
 *
 * With the add-to-cart module it is sent without a page load and a refusal is written in the row it is
 * about; without JavaScript the page is posted and the reasons are WooCommerce notices. A line may also have
 * `variation_id` and `variation[attribute_…]`; its other fields reach plugins as `input`, unchecked.
 *
 * Runs on wp_loaded at the same priority as WooCommerce's own form handler, and only when the request
 * has `xtfw_lines`.
 */
class Lines {

	/**
	 * Most lines in one request.
	 */
	const MOST = 50;

	/**
	 * Result of this request.
	 *
	 * @var array|null
	 */
	protected static $result = null;

	/**
	 * The posted form (wp_loaded).
	 *
	 * @return void
	 */
	public static function handle() {

		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Same as WooCommerce's own add to cart: no nonce, so it works on cached pages; every field is checked in read().
		if ( empty( $_POST['xtfw_lines'] ) || ! is_array( $_POST['xtfw_lines'] ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which endpoint was asked.
		$ajax  = ! empty( $_GET['wc-ajax'] );
		$lines = self::read( wp_unslash( $_POST['xtfw_lines'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		wc_nocache_headers();

		self::$result = self::add( $lines );

		if ( $ajax ) {
			add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'fragments' ), 99 );
		}

		if ( ! self::$result['ok'] ) {
			if ( ! $ajax ) {
				foreach ( array_unique( array_filter( array_merge( array( self::$result['message'] ), array_values( self::$result['errors'] ) ) ) ) as $message ) {
					wc_add_notice( esc_html( $message ), 'error' );
				}
			}
			return;
		}

		wc_add_to_cart_message( self::$result['products'], true );

		if ( $ajax ) {
			foreach ( array_keys( self::$result['products'] ) as $product_id ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, for analytics.
				do_action( 'woocommerce_ajax_added_to_cart', $product_id );
			}
			return;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
		$url = apply_filters( 'woocommerce_add_to_cart_redirect', 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) ? wc_get_cart_url() : '', null );

		// Always somewhere, so that reloading the page does not add again.
		wp_safe_redirect( $url ? $url : ( wp_get_raw_referer() ? wp_get_raw_referer() : home_url( '/' ) ) );
		exit;
	}

	/**
	 * Lines from a request: known fields checked, the rest under `input`, those with quantity 0 left out.
	 *
	 * @param array $given Unslashed.
	 * @return array[] By key: `key`, `product_id`, `variation_id`, `quantity`, `variation`, `data`, `input`.
	 */
	public static function read( array $given ) {

		$out = array();

		foreach ( $given as $key => $line ) {

			$key = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $key );

			if ( ! is_array( $line ) || '' === $key || count( $out ) >= self::MOST ) {
				continue;
			}

			$number = function ( $name ) use ( $line ) {
				return isset( $line[ $name ] ) && is_scalar( $line[ $name ] ) ? $line[ $name ] : 0;
			};

			$quantity  = wc_stock_amount( $number( 'quantity' ) );
			$variation = array();

			if ( $quantity <= 0 || ! absint( $number( 'product_id' ) ) ) {
				continue;
			}

			foreach ( isset( $line['variation'] ) && is_array( $line['variation'] ) ? $line['variation'] : array() as $name => $value ) {
				if ( 0 === strpos( (string) $name, 'attribute_' ) && is_scalar( $value ) ) {
					$variation[ sanitize_title( $name ) ] = html_entity_decode( wc_clean( $value ), ENT_QUOTES, get_bloginfo( 'charset' ) );
				}
			}

			$out[ $key ] = array(
				'key'          => $key,
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook.
				'product_id'   => (int) apply_filters( 'woocommerce_add_to_cart_product_id', absint( $number( 'product_id' ) ) ),
				'variation_id' => absint( $number( 'variation_id' ) ),
				'quantity'     => $quantity,
				'variation'    => $variation,
				'data'         => array(),
				'input'        => array_diff_key( $line, array_flip( array( 'product_id', 'variation_id', 'quantity', 'variation', 'data' ) ) ),
			);
		}

		return $out;
	}

	/**
	 * Add lines: all, or none and the cart as it was.
	 *
	 * @param array[] $lines As read(); from PHP `data` may hold the cart item data of a line.
	 * @return array `ok`, `message` (about the whole), `errors` (line key => text), `keys` (line key => cart item key), `products` (product id => quantity).
	 */
	public static function add( array $lines ) {

		$errors = array();

		if ( ! $lines ) {
			return self::answer( __( 'Choose how many you want.', 'xt-framework' ) );
		}

		// Notices of the checks belong to the line they are about.
		$notices = wc_get_notices();

		foreach ( $lines as $key => $line ) {

			wc_clear_notices();

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own hook, as its form handler does.
			if ( ! apply_filters( 'woocommerce_add_to_cart_validation', true, $line['product_id'], $line['quantity'], $line['variation_id'], $line['variation'], $line['data'] ) ) {
				$errors[ $key ] = self::reason();
			}
		}

		if ( $errors ) {
			wc_set_notices( $notices );
			return self::answer( '', $errors );
		}

		/**
		 * Lines about to be added together, each already allowed by WooCommerce's own check.
		 *
		 * The place to check them as a whole and to take what they need in one go. Return them with `data`
		 * (cart item data, made by you: `input` is what the visitor sent), or a WP_Error whose data has
		 * `lines` (line key => reason) to refuse all. What you took must be given back on
		 * `xtfw_cart_lines_undone`.
		 *
		 * @param array[]|\WP_Error $lines Lines by key.
		 */
		$ready = apply_filters( 'xtfw_cart_lines', $lines );

		if ( is_wp_error( $ready ) || ! is_array( $ready ) || ! $ready ) {

			wc_set_notices( $notices );

			$data = is_wp_error( $ready ) ? $ready->get_error_data() : null;
			$why  = is_array( $data ) && isset( $data['lines'] ) && is_array( $data['lines'] ) ? array_map( 'strval', array_intersect_key( $data['lines'], $lines ) ) : array();

			return self::answer( $why ? '' : ( is_wp_error( $ready ) ? $ready->get_error_message() : '' ), $why );
		}

		$cart     = WC()->cart;
		$before   = $cart->get_cart_contents();
		$keys     = array();
		$products = array();

		foreach ( $ready as $key => $line ) {

			wc_clear_notices();

			try {
				$item = $cart->add_to_cart( $line['product_id'], $line['quantity'], $line['variation_id'], $line['variation'], isset( $line['data'] ) ? (array) $line['data'] : array() );
			} catch ( \Throwable $problem ) {
				$item = false;
			}

			if ( ! $item ) {

				$errors[ $key ] = self::reason();

				$cart->set_cart_contents( $before );
				$cart->calculate_totals();
				$cart->set_session();
				wc_set_notices( $notices );

				/**
				 * Lines that were let through could not be added after all: nothing is in the cart. Give back what was taken for them.
				 *
				 * @param array[] $ready Lines, as they left `xtfw_cart_lines`.
				 * @param array   $keys  Line key => cart item key, of those that had been added.
				 */
				do_action( 'xtfw_cart_lines_undone', $ready, $keys );

				return self::answer( '', $errors );
			}

			$keys[ $key ]                    = $item;
			$products[ $line['product_id'] ] = ( isset( $products[ $line['product_id'] ] ) ? $products[ $line['product_id'] ] : 0 ) + $line['quantity'];
		}

		wc_set_notices( $notices );

		/**
		 * Lines were added together.
		 *
		 * @param array[] $ready Lines.
		 * @param array   $keys  Line key => cart item key.
		 */
		do_action( 'xtfw_cart_lines_added', $ready, $keys );

		return array(
			'ok'       => true,
			'message'  => '',
			'errors'   => array(),
			'keys'     => $keys,
			'products' => $products,
		);
	}

	/**
	 * What came of the lines of this request.
	 *
	 * @return array|null As add(); null when the request had none.
	 */
	public static function result() {
		return self::$result;
	}

	/**
	 * Put the result beside the fragments, for the script.
	 *
	 * @param array $fragments Fragments.
	 * @return array
	 */
	public static function fragments( $fragments ) {

		if ( self::$result ) {
			$fragments['xtfw_lines'] = array(
				'ok'      => self::$result['ok'],
				'message' => self::$result['message'],
				'errors'  => (object) self::$result['errors'],
			);
		}

		return $fragments;
	}

	/**
	 * A refusal.
	 *
	 * @param string $message About the whole.
	 * @param array  $errors  About lines.
	 * @return array
	 */
	protected static function answer( $message, array $errors = array() ) {
		return array(
			'ok'       => false,
			'message'  => '' !== $message || $errors ? $message : __( 'This cannot be added to the cart now.', 'xt-framework' ),
			'errors'   => $errors,
			'keys'     => array(),
			'products' => array(),
		);
	}

	/**
	 * The reason just given in an error notice, as plain text.
	 *
	 * @return string
	 */
	protected static function reason() {

		$texts = array();

		foreach ( wc_get_notices( 'error' ) as $notice ) {

			$html = is_array( $notice ) && isset( $notice['notice'] ) ? $notice['notice'] : $notice;
			// The "View cart" button inside WooCommerce's own notices is not part of the reason.
			$html    = preg_replace( '#<a\b[^>]*\bbutton\b[^>]*>.*?</a>#is', '', (string) $html );
			$texts[] = trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		}

		$texts = array_filter( array_unique( $texts ) );

		return $texts ? implode( ' ', $texts ) : __( 'This cannot be added to the cart now.', 'xt-framework' );
	}
}
