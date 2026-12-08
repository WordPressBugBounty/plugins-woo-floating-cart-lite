<?php
/**
 * Settings navigation of XT Floating Cart (XT Framework 3, docs/framework-3-api.md §10.25): the
 * groups of each section, the essential settings shown when a group opens (the rest sit under More
 * options) and one-line descriptions and icons for the options of menus. Pro sections and options
 * are in includes/pro/settings-schema-nav.php. Applied with Schema::with_navigation() after the Pro
 * settings are merged; ids of settings a build does not have are ignored.
 *
 * @package XT_Woo_Floating_Cart
 */

defined( 'ABSPATH' ) || exit;

return array(
	'sections' => array(
		'cart' => array(
			array(
				'id'        => 'position',
				'label'     => __( 'Position', 'woo-floating-cart' ),
				'fields'    => array( 'position', 'cart_hoffset', 'cart_voffset' ),
				'essential' => array( 'position', 'cart_hoffset', 'cart_voffset' ),
			),
			array(
				'id'        => 'size',
				'label'     => __( 'Size', 'woo-floating-cart' ),
				'fields'    => array( 'cart_autoheight_enabled', 'cart_dimensions_unit', 'cart_width', 'cart_height', 'cart_width_percent', 'cart_height_percent', 'border_radius_expanded' ),
				'essential' => array( 'cart_width', 'cart_height', 'cart_autoheight_enabled', 'border_radius_expanded' ),
			),
			array(
				'id'        => 'opening',
				'label'     => __( 'Opening', 'woo-floating-cart' ),
				'fields'    => array( 'animation_type', 'modal_mode', 'active_cart_body_overlay_color' ),
				'essential' => array( 'animation_type', 'modal_mode', 'active_cart_body_overlay_color' ),
			),
		),
		'colors' => array(
			array(
				'id'        => 'cart',
				'label'     => __( 'Cart', 'woo-floating-cart' ),
				'fields'    => array( 'bg_color', 'text_color', 'primary_color', 'accent_color', 'border_color' ),
				'essential' => array( 'primary_color', 'accent_color', 'bg_color', 'text_color' ),
			),
			array(
				'id'        => 'links-and-messages',
				'label'     => __( 'Links and messages', 'woo-floating-cart' ),
				'fields'    => array( 'link_color', 'link_hover_color', 'error_color', 'success_color' ),
				'essential' => array( 'link_color', 'error_color', 'success_color' ),
			),
		),
		'header' => array(
			array(
				'id'        => 'header-colours',
				'label'     => __( 'Header colours', 'woo-floating-cart' ),
				'fields'    => array( 'cart_header_bg_color', 'cart_header_bottom_border_color', 'cart_header_title_color', 'cart_header_color', 'cart_header_link_color', 'cart_header_link_hover_color', 'cart_header_error_color' ),
				'essential' => array( 'cart_header_bg_color', 'cart_header_title_color', 'cart_header_color' ),
			),
			array(
				'id'        => 'close-button',
				'label'     => __( 'Close button', 'woo-floating-cart' ),
				'fields'    => array( 'cart_header_close_enabled', 'cart_header_close_icon', 'cart_header_close_icon_color' ),
				'essential' => array( 'cart_header_close_enabled', 'cart_header_close_icon' ),
			),
			array(
				'id'        => 'clear-all-button',
				'label'     => __( 'Clear all button', 'woo-floating-cart' ),
				'fields'    => array( 'cart_header_clear_enabled', 'cart_header_clear_icon', 'cart_header_clear_icon_color', 'cart_header_clear_icon_hover_color' ),
				'essential' => array( 'cart_header_clear_enabled', 'cart_header_clear_icon' ),
			),
			array(
				'id'        => 'free-shipping-bar',
				'label'     => __( 'Free shipping bar', 'woo-floating-cart' ),
				'fields'    => array( 'cart_shipping_bar_enabled', 'cart_shipping_bar_free_text', 'cart_shipping_bar_remaining_text', 'cart_shipping_bar_bg_color', 'cart_header_shipping_bar_text_color', 'cart_shipping_bar_progress_inactive_color', 'cart_shipping_bar_progress_active_color', 'cart_shipping_bar_progress_completed_color' ),
				'essential' => array( 'cart_shipping_bar_enabled', 'cart_shipping_bar_remaining_text', 'cart_shipping_bar_free_text', 'cart_shipping_bar_progress_active_color' ),
			),
			array(
				'id'        => 'header-message',
				'label'     => __( 'Header message', 'woo-floating-cart' ),
				'fields'    => array( 'cart_header_msg_enabled', 'cart_header_msg', 'cart_header_message_bg_color', 'cart_header_message_text_color' ),
				'essential' => array( 'cart_header_msg_enabled', 'cart_header_msg', 'cart_header_message_bg_color' ),
			),
		),
		'footer' => array(
			array(
				'id'        => 'checkout-button',
				'label'     => __( 'Checkout button', 'woo-floating-cart' ),
				'fields'    => array( 'cart_checkout_link', 'cart_checkout_button_bg_color', 'cart_checkout_button_text_color', 'checkout_button_height', 'cart_checkout_button_bg_hover_color', 'cart_checkout_button_text_hover_color' ),
				'essential' => array( 'cart_checkout_link', 'cart_checkout_button_bg_color', 'cart_checkout_button_text_color', 'checkout_button_height' ),
			),
		),
		'notices' => array(
			array(
				'id'        => 'all-notices',
				'label'     => __( 'All notices', 'woo-floating-cart' ),
				'fields'    => array( 'override_woo_notices', 'woo_notice_font_size' ),
				'essential' => array( 'override_woo_notices', 'woo_notice_font_size' ),
			),
			array(
				'id'        => 'error-notice',
				'label'     => __( 'Error notice', 'woo-floating-cart' ),
				'fields'    => array( 'woo_error_color', 'woo_error_bg_color', 'woo_error_icon_color' ),
				'essential' => array( 'woo_error_color', 'woo_error_bg_color' ),
			),
			array(
				'id'        => 'success-notice',
				'label'     => __( 'Success notice', 'woo-floating-cart' ),
				'fields'    => array( 'woo_success_notice_hide', 'woo_success_color', 'woo_success_bg_color', 'woo_success_icon_color' ),
				'essential' => array( 'woo_success_notice_hide', 'woo_success_color', 'woo_success_bg_color' ),
			),
			array(
				'id'        => 'info-notice',
				'label'     => __( 'Info notice', 'woo-floating-cart' ),
				'fields'    => array( 'woo_info_notice_hide', 'woo_info_color', 'woo_info_bg_color', 'woo_info_icon_color' ),
				'essential' => array( 'woo_info_notice_hide', 'woo_info_color', 'woo_info_bg_color' ),
			),
		),
		'trigger' => array(
			array(
				'id'        => 'button',
				'label'     => __( 'Button', 'woo-floating-cart' ),
				'fields'    => array( 'trigger_size', 'border_radius', 'trigger_event_type', 'trigger_hover_delay', 'trigger_hidden', 'trigger_extra_selectors' ),
				'essential' => array( 'trigger_size', 'border_radius', 'trigger_event_type' ),
			),
			array(
				'id'        => 'icon',
				'label'     => __( 'Icon', 'woo-floating-cart' ),
				'fields'    => array( 'trigger_icon_type', 'cart_trigger_icon', 'cart_trigger_close_icon', 'cart_trigger_icon_image', 'cart_trigger_close_icon_image' ),
				'essential' => array( 'trigger_icon_type', 'cart_trigger_icon', 'cart_trigger_icon_image' ),
			),
			array(
				'id'        => 'counter',
				'label'     => __( 'Counter', 'woo-floating-cart' ),
				'fields'    => array( 'counter_position', 'counter_size', 'counter_bg_color', 'counter_text_color' ),
				'essential' => array( 'counter_position', 'counter_size', 'counter_bg_color' ),
			),
			array(
				'id'        => 'colours',
				'label'     => __( 'Colours', 'woo-floating-cart' ),
				'fields'    => array( 'cart_trigger_bg_color', 'cart_trigger_icon_color', 'cart_trigger_active_bg_color', 'cart_trigger_close_icon_color' ),
				'essential' => array( 'cart_trigger_bg_color', 'cart_trigger_icon_color', 'cart_trigger_active_bg_color' ),
			),
		),
		'menu-item' => array(
			array(
				'id'        => 'menu-item',
				'label'     => __( 'Menu item', 'woo-floating-cart' ),
				'fields'    => array( 'cart_menu_enabled', 'cart_menu_menus', 'cart_menu_position', 'cart_menu_click_action', 'theme_cart_opens_cart', 'cart_menu_hide_theme_menu_cart', 'cart_menu_display_empty', 'cart_menu_alignment' ),
				'essential' => array( 'cart_menu_enabled', 'cart_menu_menus', 'cart_menu_position', 'cart_menu_click_action' ),
			),
			array(
				'id'        => 'what-it-shows',
				'label'     => __( 'What it shows', 'woo-floating-cart' ),
				'fields'    => array( 'cart_menu_display', 'cart_menu_icon', 'cart_menu_icon_size', 'cart_menu_icon_only_on_empty', 'cart_menu_icon_color', 'cart_menu_text_color' ),
				'essential' => array( 'cart_menu_display', 'cart_menu_icon', 'cart_menu_icon_size' ),
			),
			array(
				'id'        => 'counter',
				'label'     => __( 'Counter', 'woo-floating-cart' ),
				'fields'    => array( 'cart_menu_counter_type', 'cart_menu_counter_badge_position', 'cart_menu_counter_badge_size', 'cart_menu_badge_bg_color', 'cart_menu_badge_text_color' ),
				'essential' => array( 'cart_menu_counter_type', 'cart_menu_counter_badge_position', 'cart_menu_badge_bg_color' ),
			),
		),
		'visibility' => array(
			array(
				'id'        => 'where-it-shows',
				'label'     => __( 'Where it shows', 'woo-floating-cart' ),
				'fields'    => array( 'visibility', 'hidden_on_pages', 'visible_on_empty', 'cart_zindex' ),
				'essential' => array( 'visibility', 'hidden_on_pages', 'visible_on_empty' ),
			),
		),
		'general' => array(
			array(
				'id'        => 'after-adding-a-product',
				'label'     => __( 'After adding a product', 'woo-floating-cart' ),
				'fields'    => array( 'open_cart_on_product_add', 'flytocart_animation', 'shake_trigger', 'flytocart_animation_duration' ),
				'essential' => array( 'open_cart_on_product_add', 'flytocart_animation', 'shake_trigger' ),
			),
			array(
				'id'        => 'loading',
				'label'     => __( 'Loading', 'woo-floating-cart' ),
				'fields'    => array( 'loading_spinner', 'loading_spinner_color', 'loading_overlay_color', 'loading_timeout', 'ajax_init' ),
				'essential' => array( 'loading_spinner', 'loading_spinner_color' ),
			),
			array(
				'id'        => 'while-the-cart-is-open',
				'label'     => __( 'While the cart is open', 'woo-floating-cart' ),
				'fields'    => array( 'active_cart_body_lock_scroll' ),
				'essential' => array( 'active_cart_body_lock_scroll' ),
			),
		),
		'api' => array(
			array(
				'id'        => 'functions',
				'label'     => __( 'Functions', 'woo-floating-cart' ),
				'fields'    => array( 'api_open_cart', 'api_close_cart', 'api_toggle_cart', 'api_refresh_cart', 'api_is_cart_open', 'api_is_cart_empty', 'api_scroll_to_top', 'api_scroll_to_bottom' ),
				'essential' => array( 'api_open_cart', 'api_close_cart', 'api_toggle_cart', 'api_refresh_cart' ),
			),
		),
	),
	'options'  => array(
		'visibility' => array(
			'descriptions' => array(
				'show-on-all' => __( 'Phones, tablets and desktops', 'woo-floating-cart' ),
				'show-on-mobile-only' => __( 'Phones only', 'woo-floating-cart' ),
				'show-on-tablet-mobile' => __( 'Tablets and phones', 'woo-floating-cart' ),
				'show-on-tablet-desktop' => __( 'Tablets and desktops', 'woo-floating-cart' ),
				'show-on-desktop-only' => __( 'Desktops only', 'woo-floating-cart' ),
			),
			'icons'        => array(
				'show-on-all' => 'layers',
				'show-on-mobile-only' => 'phone',
				'show-on-tablet-mobile' => 'tablet',
				'show-on-tablet-desktop' => 'desktop',
				'show-on-desktop-only' => 'desktop',
			),
		),
		'trigger_event_type' => array(
			'descriptions' => array(
				'pointerdown' => __( 'The cart opens on click or tap', 'woo-floating-cart' ),
				'mouseenter' => __( 'Also opens when the pointer rests on it', 'woo-floating-cart' ),
			),
			'icons'        => array(
				'pointerdown' => 'pointer',
				'mouseenter' => 'eye',
			),
		),
		'loading_spinner' => array(
			'descriptions' => array(
				'0' => __( 'Content swaps without an indicator', 'woo-floating-cart' ),
				'loading-text' => __( 'A plain “Loading…” line', 'woo-floating-cart' ),
			),
		),
	),
);
