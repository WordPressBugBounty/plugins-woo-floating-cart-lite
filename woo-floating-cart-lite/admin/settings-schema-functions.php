<?php
/**
 * Helpers the settings schema calls (XT Framework 3). Loaded before the schema.
 *
 * @package XT_Woo_Floating_Cart
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'xt_woofc_schema_icons' ) ) {

	/**
	 * Icon options of a 2.x icon set: the icon font class is the stored value, and the settings app
	 * draws it with the framework's icon font (loaded on the settings screen).
	 *
	 * @param string $set Set id (cart, close, trash, arrow).
	 * @return array value => { label, class }
	 */
	function xt_woofc_schema_icons( $set ) {

		static $sets = null;

		if ( null === $sets ) {
			$sets = require __DIR__ . '/schema-icons.php';
		}

		$options = array();

		foreach ( isset( $sets[ $set ] ) ? $sets[ $set ] : array() as $class ) {
			$options[ $class ] = array(
				'label' => ucfirst( trim( str_replace( array( 'xt_woofcicon-', 'xt_icon-', '-' ), array( '', '', ' ' ), $class ) ) ),
				'class' => $class,
			);
		}

		return $options;
	}
}

if ( ! function_exists( 'xt_woofc_schema_asset_url' ) ) {

	/**
	 * URL of a file of the plugin (the 2.x defaults of the image settings are plugin files).
	 *
	 * @param string $path Path inside the plugin.
	 * @return string
	 */
	function xt_woofc_schema_asset_url( $path ) {

		if ( function_exists( 'xt_woo_floating_cart' ) ) {
			return xt_woo_floating_cart()->plugin_url( dirname( $path ), basename( $path ) );
		}

		return plugins_url( $path, dirname( __DIR__ ) . '/xt-woo-floating-cart.php' );
	}
}

if ( ! function_exists( 'xt_woofc_schema_pages' ) ) {

	/**
	 * Pages (lazy: only when the app, a save or an import needs the list), as the 2.x field lists them.
	 *
	 * @return array
	 */
	function xt_woofc_schema_pages() {

		if ( class_exists( 'XT_Framework_Customizer_Options' ) ) {
			return (array) XT_Framework_Customizer_Options::get_page_options();
		}

		$pages = array();
		foreach ( get_pages() as $page ) {
			$pages[ $page->ID ] = $page->post_title;
		}

		return $pages;
	}
}

if ( ! function_exists( 'xt_woofc_schema_menus' ) ) {

	/**
	 * Classic menus plus Site Editor navigation menus (lazy), as the 2.x Cart Menu Item fields list them.
	 *
	 * @return array
	 */
	function xt_woofc_schema_menus() {

		$choices = class_exists( 'XT_Framework_Customizer_Options' ) ? (array) XT_Framework_Customizer_Options::get_menu_options() : array();

		if ( post_type_exists( 'wp_navigation' ) && class_exists( 'XT_Woo_Floating_Cart_Menu' ) && method_exists( 'XT_Woo_Floating_Cart_Menu', 'block_navigation_key' ) ) {

			$navigations = get_posts(
				array(
					'post_type'      => 'wp_navigation',
					'post_status'    => 'publish',
					'posts_per_page' => 50,
					'orderby'        => 'title',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);

			foreach ( $navigations as $navigation ) {
				$choices[ XT_Woo_Floating_Cart_Menu::block_navigation_key( $navigation->ID ) ] = sprintf(
					/* translators: %s: navigation menu name */
					esc_html__( '%s (Site Editor navigation)', 'woo-floating-cart' ),
					$navigation->post_title ? $navigation->post_title : '#' . $navigation->ID
				);
			}
		}

		return $choices;
	}
}

if ( ! function_exists( 'xt_woofc_schema_html' ) ) {

	/**
	 * Read-only notes of the settings app (the 2.x Customizer's "custom" controls). Headings have no text.
	 *
	 * @param string $id Field id.
	 * @return string HTML.
	 */
	function xt_woofc_schema_html( $id ) {

		switch ( $id ) {

			case 'cart_shortcode_output':
				return '<p>' . esc_html__( 'Place the cart trigger anywhere with this shortcode:', 'woo-floating-cart' ) . '</p><code>[xt_woofc_shortcode]</code>';

			case 'api_description':
				return esc_html__( 'These JS functions can be used to programmatically control the cart. They can be tested within your browser console.', 'woo-floating-cart' );
		}

		$functions = array(
			'api_toggle_cart'      => 'xt_woofc_toggle_cart()',
			'api_open_cart'        => 'xt_woofc_open_cart()',
			'api_close_cart'       => 'xt_woofc_close_cart()',
			'api_refresh_cart'     => 'xt_woofc_refresh_cart()',
			'api_is_cart_open'     => 'xt_woofc_is_cart_open()',
			'api_is_cart_empty'    => 'xt_woofc_is_cart_empty()',
			'api_scroll_to_top'    => 'xt_woofc_scroll_to_top()',
			'api_scroll_to_bottom' => 'xt_woofc_scroll_to_bottom()',
		);

		return isset( $functions[ $id ] ) ? '<code>' . esc_html( $functions[ $id ] ) . '</code>' : '';
	}
}

if ( ! function_exists( 'xt_woofc_schema_snippets' ) ) {

	/**
	 * Notes that show a shortcode, a hook or a JS API call become the framework's read-only `snippet` rows
	 * (a copyable code line, the lead sentence as help and the docs link as an action).
	 *
	 * @param array $fields Schema fields.
	 * @return array
	 */
	function xt_woofc_schema_snippets( array $fields ) {

		foreach ( $fields as $i => $field ) {

			if ( ! isset( $field['type'], $field['content'] ) || 'html' !== $field['type'] || ! preg_match( '#<code>(.*?)</code>#s', (string) $field['content'], $code ) ) {
				continue;
			}

			$lead = preg_match( '#<p>(.*?)</p>#s', $field['content'], $m ) ? $m[1] : '';
			$docs = preg_match( '#href="([^"]+)"#', $field['content'], $m ) ? $m[1] : '';

			unset( $fields[ $i ]['content'] );
			$fields[ $i ]['type'] = 'snippet';
			$fields[ $i ]['code'] = html_entity_decode( wp_strip_all_tags( $code[1] ), ENT_QUOTES );
			if ( '' !== $lead ) {
				$fields[ $i ]['help'] = html_entity_decode( wp_strip_all_tags( $lead ), ENT_QUOTES );
			}
			if ( '' !== $docs ) {
				$fields[ $i ]['docs'] = esc_url_raw( html_entity_decode( $docs ) );
			}
		}

		return $fields;
	}
}
