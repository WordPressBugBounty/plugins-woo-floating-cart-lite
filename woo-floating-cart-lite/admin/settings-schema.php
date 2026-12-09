<?php
/**
 * XT Floating Cart settings schema (XT Framework 3).
 *
 * Storage-compatible: every setting stays where 2.x keeps it, in the `xt_woofc` Customizer array,
 * under the same key and in the same shape (framework-3.md 10.2). Field ids are the 2.x Customizer
 * ids (admin/settings-schema-fields.php), so nothing is migrated, the Customizer keeps working on
 * the same values and a downgrade shows the same settings. Ids are public: only add, never rename
 * or remove.
 *
 * Pro: the Pro settings live in includes/pro/settings-schema.php, which Freemius leaves out of the free
 * build; Pro builds merge them here (Schema::merge_pro). The free build only lists Pro features by name.
 *
 * @package XT_Woo_Floating_Cart
 */

defined( 'ABSPATH' ) || exit;

$xt_woofc_schema = array(
	// Names only: the free build lists what Pro adds. The Pro settings are in includes/pro/settings-schema.php.
	'pro_features'  => array(
		__( 'Fly to cart animation', 'woo-floating-cart' ),
		__( 'Morph or slide animation and modal mode', 'woo-floating-cart' ),
		__( 'Cart width, height and auto height', 'woo-floating-cart' ),
		__( 'Product photos, titles, attributes and quantity layout', 'woo-floating-cart' ),
		__( 'Clear and restore the whole cart', 'woo-floating-cart' ),
		__( 'Free shipping bar', 'woo-floating-cart' ),
		__( 'Header message', 'woo-floating-cart' ),
		__( 'Coupon form and coupon list', 'woo-floating-cart' ),
		__( 'Cart totals and total savings', 'woo-floating-cart' ),
		__( 'Checkout in the cart', 'woo-floating-cart' ),
		__( 'Express payment buttons', 'woo-floating-cart' ),
		__( 'Suggested products', 'woo-floating-cart' ),
		__( 'Cart menu item', 'woo-floating-cart' ),
		__( 'Cart shortcode', 'woo-floating-cart' ),
		__( 'Custom fonts', 'woo-floating-cart' ),
		__( 'Custom icons', 'woo-floating-cart' ),
		__( 'Coupons applied per day report', 'woo-floating-cart' ),
	),

	'version'   => 1,
	'storage'   => array(
		'type'   => 'array',
		'option' => 'xt_woofc',
	),

	'groups'    => array(
		array(
			'id'    => 'cart',
			'title' => __( 'The cart', 'woo-floating-cart' ),
		),
		array(
			'id'    => 'entry',
			'title' => __( 'Ways to open it', 'woo-floating-cart' ),
		),
		array(
			'id'    => 'behaviour',
			'title' => __( 'Behaviour', 'woo-floating-cart' ),
		),
	),

	// Section ids are the 2.x Customizer section ids.
	'sections'  => array(
		array(
			'id'          => 'cart',
			'group'       => 'cart',
			'icon'        => 'bag',
			'part'        => 'cart',
			'visual'      => true,
			'title'       => __( 'Cart panel', 'woo-floating-cart' ),
			'description' => __( 'Where the cart opens, its size, layout and animation.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'colors',
			'group'       => 'cart',
			'icon'        => 'badge',
			'part'        => 'cart',
			'visual'      => true,
			'title'       => __( 'Colours', 'woo-floating-cart' ),
			'description' => __( 'The main colours of the cart and its buttons.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'header',
			'group'       => 'cart',
			'icon'        => 'up',
			'part'        => 'header',
			'visual'      => true,
			'title'       => __( 'Cart header', 'woo-floating-cart' ),
			'description' => __( 'The colours of the cart header and its title.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'footer',
			'group'       => 'cart',
			'icon'        => 'down',
			'part'        => 'footer',
			'visual'      => true,
			'title'       => __( 'Cart footer', 'woo-floating-cart' ),
			'description' => __( 'The checkout button at the bottom of the cart.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'notices',
			'group'       => 'cart',
			'icon'        => 'info',
			'part'        => 'header',
			'visual'      => true,
			'title'       => __( 'Notices', 'woo-floating-cart' ),
			'description' => __( 'WooCommerce error, success and info messages shown in the cart.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'trigger',
			'group'       => 'entry',
			'icon'        => 'bag',
			'part'        => 'trigger',
			'visual'      => true,
			'title'       => __( 'Floating cart button', 'woo-floating-cart' ),
			'description' => __( 'The button with the item count that opens the cart.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'menu-item',
			'group'       => 'entry',
			'icon'        => 'menu',
			'part'        => 'menu',
			'visual'      => true,
			'title'       => __( 'Cart in a menu', 'woo-floating-cart' ),
			'description' => __( 'A cart item added to your navigation menus.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'visibility',
			'group'       => 'entry',
			'icon'        => 'eye',
			'part'        => 'trigger',
			'visual'      => true,
			'title'       => __( 'Where it shows', 'woo-floating-cart' ),
			'description' => __( 'Screens, pages and stacking order of the floating cart.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'general',
			'group'       => 'behaviour',
			'icon'        => 'refresh',
			'part'        => 'cart',
			'visual'      => true,
			'title'       => __( 'General', 'woo-floating-cart' ),
			'description' => __( 'Loading, fly to cart animation and what happens after adding a product.', 'woo-floating-cart' ),
		),
		array(
			'id'          => 'api',
			'group'       => 'behaviour',
			'icon'        => 'code',
			'visual'      => false,
			'why'         => __( 'For developers: functions to open and control the cart from your own code.', 'woo-floating-cart' ),
			'title'       => __( 'JavaScript API', 'woo-floating-cart' ),
			'description' => __( 'Open, close and refresh the cart from your own scripts.', 'woo-floating-cart' ),
		),
	),

	'fields'    => xt_woofc_schema_snippets( require __DIR__ . '/settings-schema-fields.php' ),

	// The cart itself is always on; Insights can be switched off.
	'modules'   => array(
		array(
			'id'          => 'core',
			'title'       => __( 'Floating Cart', 'woo-floating-cart' ),
			'description' => __( 'The floating cart button and panel on every page of your store.', 'woo-floating-cart' ),
			'default'     => true,
			'locked'      => true,
			'group'       => 'core',
			'section'     => 'cart',
		),
		array(
			'id'          => 'insights',
			'title'       => __( 'Insights', 'woo-floating-cart' ),
			'description' => __( 'Anonymous counts of quantity changes, removed products and coupons applied in the cart, with the most removed products.', 'woo-floating-cart' ),
			'default'     => true,
			'group'       => 'features',
			'cost'        => __( 'No extra files on your store', 'woo-floating-cart' ),
		),
	),

	'preview'   => array(
		'url'    => 'shop',
		// The cart's content is refreshed with these AJAX actions: they see the unsaved values too.
		'ajax'   => array( 'xt_woofc_update', 'xt_woofc_remove', 'xt_woofc_restore', 'xt_woofc_clear', 'xt_woofc_clear_restore', 'xt_woofc_apply_coupon', 'xt_woofc_remove_coupon', 'xt_woofc_update_shipping_method', 'get_refreshed_fragments' ),
		'parts'  => array(
			array(
				'id'       => 'cart',
				'title'    => __( 'Cart panel', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-wrapper',
				'section'  => 'cart',
			),
			array(
				// Root classes and data attributes (position, animation, behaviour the script reads when it
				// runs): only the attributes are taken, so the cart, its listeners and its open state stay.
				'id'       => 'root',
				'title'    => __( 'Cart layout and behaviour', 'woo-floating-cart' ),
				'selector' => '#xt_woofc',
				'swap'     => 'attributes',
				'keep'     => 'xt_woofc-cart-open xt_woofc-cart-opened xt_woofc-cart-close xt_woofc-cart-closed xt_woofc-narrow-cart xt-framework-notice-narrow',
			),
			array(
				// The script settings (wp_localize_script): the fresh copy runs again.
				'id'       => 'config',
				'title'    => __( 'Cart script settings', 'woo-floating-cart' ),
				'selector' => '#xt-woo-floating-cart-js-extra',
			),
			array(
				'id'       => 'spinner',
				'title'    => __( 'Loading spinner', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-spinner-wrap',
			),
			array(
				'id'       => 'trigger',
				'title'    => __( 'Floating cart button', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-trigger',
				'section'  => 'trigger',
			),
			array(
				'id'       => 'header',
				'title'    => __( 'Cart header', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-header',
				'section'  => 'header',
				// The cart binds its header buttons on this element: keep it, take its content.
				'swap'     => 'children',
			),
			array(
				// Coupon form, header message and free shipping bar above the products.
				'id'       => 'body-header',
				'title'    => __( 'Above the products', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-body-header',
				'section'  => 'header',
				'swap'     => 'children',
			),
			array(
				// The checkout's thank-you message (an empty stand-in in the preview while the checkout is off).
				'id'       => 'checkout-message',
				'title'    => __( 'Order received message', 'woo-floating-cart' ),
				'selector' => '#xt_woofc #xt_woofc-checkout-thankyou',
			),
			array(
				'id'       => 'footer',
				'title'    => __( 'Cart footer', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-footer',
				'section'  => 'footer',
			),
			array(
				'id'       => 'shipping-bar',
				'title'    => __( 'Free shipping bar', 'woo-floating-cart' ),
				'selector' => '#xt_woofc .xt_woofc-shipping-bar',
				'section'  => 'header',
				'refresh'  => 'xtWoofcPreview.refresh',
			),
			array(
				'id'       => 'menu',
				'title'    => __( 'Cart in a menu', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu',
				'section'  => 'menu-item',
			),
			array(
				// One screen's menu item (its alignment class; class swaps only).
				'id'       => 'menu-desktop',
				'title'    => __( 'Menu cart (desktop)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu.xt_woofc-menu-desktop',
				'section'  => 'menu-item',
			),
			array(
				'id'       => 'menu-tablet',
				'title'    => __( 'Menu cart (tablet)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu.xt_woofc-menu-tablet',
				'section'  => 'menu-item',
			),
			array(
				'id'       => 'menu-mobile',
				'title'    => __( 'Menu cart (mobile)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu.xt_woofc-menu-mobile',
				'section'  => 'menu-item',
			),
			array(
				// Counter of one screen's menu item (class swaps only).
				'id'       => 'menu-count-desktop',
				'title'    => __( 'Menu cart counter (desktop)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu-desktop .xt_woofc-menu-count',
				'section'  => 'menu-item',
			),
			array(
				'id'       => 'menu-count-tablet',
				'title'    => __( 'Menu cart counter (tablet)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu-tablet .xt_woofc-menu-count',
				'section'  => 'menu-item',
			),
			array(
				'id'       => 'menu-count-mobile',
				'title'    => __( 'Menu cart counter (mobile)', 'woo-floating-cart' ),
				'selector' => '.xt_woofc-menu-mobile .xt_woofc-menu-count',
				'section'  => 'menu-item',
			),
			array(
				// The 2.x Customizer CSS that is not a custom property yet (typography, images, display
				// switches): swapped in place from the server, no reload.
				'id'       => 'styles',
				'title'    => __( 'Styles', 'woo-floating-cart' ),
				'selector' => '#xirki-inline-styles-inline-css',
			),
		),
		'states' => array(
			array(
				'id'    => 'default',
				'title' => __( 'Shop', 'woo-floating-cart' ),
				'url'   => 'shop',
			),
			array(
				'id'     => 'open',
				'title'  => __( 'Cart open', 'woo-floating-cart' ),
				'url'    => 'shop',
				'action' => 'xtWoofcPreview.open',
			),
			array(
				// The cart open while it loads: spinner and loading overlay.
				'id'     => 'loading',
				'title'  => __( 'Cart loading', 'woo-floating-cart' ),
				'url'    => 'shop',
				'action' => 'xtWoofcPreview.loading',
			),
			array(
				// The cart open with a sample success, info and error message, and an error in its header.
				'id'     => 'notices',
				'title'  => __( 'Cart messages', 'woo-floating-cart' ),
				'url'    => 'shop',
				'action' => 'xtWoofcPreview.notices',
			),
		),
	),

	'events'    => array(
		array(
			'id'     => 'quantity',
			'label'  => __( 'Quantity changed in the cart', 'woo-floating-cart' ),
			'object' => 'product',
		),
		array(
			'id'     => 'remove',
			'label'  => __( 'Product removed from the cart', 'woo-floating-cart' ),
			'object' => 'product',
			'ga4'    => 'remove_from_cart',
		),
		array(
			'id'     => 'coupon',
			'label'  => __( 'Coupon applied in the cart', 'woo-floating-cart' ),
			'object' => 'none',
		),
	),

	'reports'   => array(
		array(
			'id'     => 'summary',
			'title'  => __( 'Summary', 'woo-floating-cart' ),
			'type'   => 'totals',
			'events' => array( 'quantity', 'remove', 'coupon' ),
		),
		array(
			'id'    => 'changes',
			'title' => __( 'Quantity changes per day', 'woo-floating-cart' ),
			'type'  => 'series',
			'event' => 'quantity',
		),
		array(
			'id'    => 'most_removed',
			'title' => __( 'Most removed products', 'woo-floating-cart' ),
			'type'  => 'top',
			'event' => 'remove',
			'limit' => 20,
		),
	),

	'analytics' => array(
		'retention_days' => 365,
	),

	'privacy'   => array(
		'data' => array(
			array(
				'type'  => 'events',
				'erase' => 'anonymize',
			),
		),
	),

	// New installs only (sites updating from 2.x never see it).
	'wizard'    => array(
		'steps' => array(
			array(
				'id'     => 'position',
				'title'  => __( 'Where should the cart open?', 'woo-floating-cart' ),
				'fields' => array( 'position' ),
			),
		),
	),
);

// Pro builds add their settings from includes/pro/, which the free build does not contain.
if ( is_readable( dirname( __DIR__ ) . '/includes/pro/settings-schema.php' ) && is_callable( array( '\XTFW\Settings\Schema', 'merge_pro' ) ) ) {
	$xt_woofc_schema = \XTFW\Settings\Schema::merge_pro( $xt_woofc_schema, include dirname( __DIR__ ) . '/includes/pro/settings-schema.php' );
}

// Pro rewords the descriptions of base sections it adds settings to (section_descriptions: id => text).
if ( ! empty( $xt_woofc_schema['section_descriptions'] ) && is_array( $xt_woofc_schema['section_descriptions'] ) ) {
	foreach ( $xt_woofc_schema['sections'] as $xt_woofc_i => $xt_woofc_section ) {
		if ( isset( $xt_woofc_section['id'], $xt_woofc_schema['section_descriptions'][ $xt_woofc_section['id'] ] ) ) {
			$xt_woofc_schema['sections'][ $xt_woofc_i ]['description'] = $xt_woofc_schema['section_descriptions'][ $xt_woofc_section['id'] ];
		}
	}
}
unset( $xt_woofc_schema['section_descriptions'] );

// Groups, essentials and option descriptions of the settings app (frameworks without
// Schema::with_navigation() skip it and show each section as one list).
if ( is_callable( array( '\XTFW\Settings\Schema', 'with_navigation' ) ) ) {
	$xt_woofc_nav = require __DIR__ . '/settings-schema-nav.php';
	if ( is_readable( dirname( __DIR__ ) . '/includes/pro/settings-schema-nav.php' ) ) {
		$xt_woofc_nav_pro = require dirname( __DIR__ ) . '/includes/pro/settings-schema-nav.php';
		$xt_woofc_nav     = array(
			'sections' => array_merge( $xt_woofc_nav['sections'], $xt_woofc_nav_pro['sections'] ),
			'options'  => array_merge( $xt_woofc_nav['options'], $xt_woofc_nav_pro['options'] ),
		);
	}
	$xt_woofc_schema = \XTFW\Settings\Schema::with_navigation( $xt_woofc_schema, $xt_woofc_nav );
}

return $xt_woofc_schema;
