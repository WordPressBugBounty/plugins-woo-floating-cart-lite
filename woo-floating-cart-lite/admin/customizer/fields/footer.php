<?php

defined( 'ABSPATH' ) || exit;
$fields[] = array(
	'id'        => 'cart_checkout_button_bg_color',
	'section'   => 'footer',
	'label'     => esc_html__( 'Cart Checkout Button Bg Color', 'woo-floating-cart' ),
	'type' => 'color',
	'choices' => array(
	    'alpha' => true,
	),
	'default'   => '',
	'transport' => 'auto',
	'output'    => array(
		array(
			'element' => ':root',
			'property' => '--xt-woofc-checkout-btn-bg-color'
		)
	)
);

$fields[] = array(
	'id'        => 'cart_checkout_button_bg_hover_color',
	'section'   => 'footer',
	'label'     => esc_html__( 'Cart Checkout Button Bg Hover Color', 'woo-floating-cart' ),
	'type' => 'color',
	'choices' => array(
	    'alpha' => true,
	),
	'default'   => '',
	'transport' => 'auto',
	'output'    => array(
		array(
			'element' => ':root',
			'property' => '--xt-woofc-checkout-btn-bg-hover-color'
		)
	)
);

$fields[] = array(
	'id'        => 'cart_checkout_button_text_color',
	'section'   => 'footer',
	'label'     => esc_html__( 'Cart Checkout Button Text Color', 'woo-floating-cart' ),
	'type'      => 'color',
	'default'   => '',
	'transport' => 'auto',
	'output'    => array(
		array(
			'element' => ':root',
			'property' => '--xt-woofc-checkout-btn-color'
		)
	)
);

$fields[] = array(
	'id'        => 'cart_checkout_button_text_hover_color',
	'section'   => 'footer',
	'label'     => esc_html__( 'Cart Checkout Button Text Hover Color', 'woo-floating-cart' ),
	'type'      => 'color',
	'default'   => '',
	'transport' => 'auto',
	'output'    => array(
		array(
			'element' => ':root',
			'property' => '--xt-woofc-checkout-btn-hover-color'
		)
	)
);


// Pro fields: includes/pro/ is only in Pro builds.
if ( is_readable( $this->core->plugin_path( 'includes/pro/customizer-fields', 'footer.php' ) ) ) {
	require $this->core->plugin_path( 'includes/pro/customizer-fields', 'footer.php' );
}
