<?php
/**
 * Framework 3 template helpers.
 *
 * @package XTFW_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'xtfw_v3_instance' ) ) {
	/**
	 * The XT plugin instance with a given prefix (or slug).
	 *
	 * @param string $prefix Plugin prefix (xt_wishlist) or slug (xt-wishlist).
	 * @return XTFW_Framework|null
	 */
	function xtfw_v3_instance( $prefix ) {

		if ( ! class_exists( 'XTFW_Framework', false ) ) {
			return null;
		}

		foreach ( XTFW_Framework::instances() as $instance ) {
			if ( $instance->plugin_prefix() === $prefix || $instance->plugin_slug() === $prefix ) {
				return $instance;
			}
		}

		return null;
	}
}

if ( ! function_exists( 'xtfw_option' ) ) {
	/**
	 * Read a Framework 3 setting.
	 *
	 * @param string      $prefix Plugin prefix, for example xt_wishlist.
	 * @param string      $id     Field id.
	 * @param string|null $device desktop|tablet|phone for responsive fields (null = desktop).
	 * @return mixed Null when the plugin has no schema.
	 */
	function xtfw_option( $prefix, $id, $device = null ) {

		$instance = xtfw_v3_instance( $prefix );
		$store    = $instance && method_exists( $instance, 'options' ) ? $instance->options() : null;

		return $store ? $store->get( $id, $device ) : null;
	}
}

if ( ! function_exists( 'xtfw_is_pro' ) ) {
	/**
	 * Is Pro active for a plugin.
	 *
	 * @param string $prefix Plugin prefix, for example xt_wishlist.
	 * @return bool
	 */
	function xtfw_is_pro( $prefix ) {

		$instance = xtfw_v3_instance( $prefix );

		return $instance && method_exists( $instance, 'gate' ) ? $instance->gate()->is_pro() : false;
	}
}

if ( ! function_exists( 'xtfw_settings_css' ) ) {
	/**
	 * A Framework 3 plugin's compiled settings CSS (the custom properties from its `css` fields, with the
	 * tablet and phone media queries), e.g. to load the same values in the block editor canvas:
	 * `add_action( 'enqueue_block_assets', fn() => wp_add_inline_style( 'my-block-editor', xtfw_settings_css( 'xt_mega_menu' ) ) );`
	 *
	 * @param string $prefix Plugin prefix (or slug).
	 * @return string CSS, empty when the plugin has no css fields or isn't loaded.
	 */
	function xtfw_settings_css( $prefix ) {
		$core = function_exists( 'xtfw_v3_instance' ) ? xtfw_v3_instance( $prefix ) : null;
		if ( ! $core || ! method_exists( $core, 'v3' ) || ! $core->v3() ) {
			return '';
		}
		$css = $core->v3()->css();
		return $css ? (string) $css->css() : '';
	}
}

if ( ! function_exists( 'xtfw_product_requires_options' ) ) {
	/**
	 * Does a product need choices on its own page (or in XT Quick View) before it can go to the cart?
	 * One answer for every XT feature that adds to the cart away from the product page (shop add to
	 * cart, Wishlist's "Add all to cart", Compare, Lookbook hotspots, Bought Together, Buy Now): when
	 * true, open Quick View (when active) or link to the product instead of adding. Plugins that ask for
	 * choices (XT Product Add-ons) answer through the `xtfw_product_requires_options` filter (`xt_product_requires_options` in 3.0.0.44).
	 *
	 * @param WC_Product|int $product Product or product id.
	 * @return bool
	 */
	function xtfw_product_requires_options( $product ) {

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}

		if ( ! is_object( $product ) ) {
			return false;
		}

		/**
		 * Filters whether a product needs choices before it can be added to the cart.
		 *
		 * @param bool       $requires Default false.
		 * @param WC_Product $product  Product.
		 */
		$requires = (bool) apply_filters( 'xtfw_product_requires_options', false, $product );

		// xtfw-legacy-alias:start -- The filter's name in 3.0.0.44, for a plugin still answering on it.
		$requires = (bool) apply_filters( 'xt_product_requires_options', $requires, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Old name, kept for compatibility.
		// xtfw-legacy-alias:end.

		return $requires;
	}
}

if ( ! function_exists( 'xtfw_product_choose_label' ) ) {
	/**
	 * The words on a button that leads to a product's choices instead of adding it to the cart (see
	 * xtfw_product_requires_options()): "Choose options", or what the plugin that asks for the choices says,
	 * e.g. "Choose dates" or "Ask for a date". Plain text: escape it where it is printed.
	 *
	 * @param WC_Product|int $product Product, variation or id.
	 * @param string         $context Where the button is: `loop`, `wishlist`, `compare`, `quick_view`, `lookbook`, `search`, `cart`… ('' = not said).
	 * @return string Never empty.
	 */
	function xtfw_product_choose_label( $product, $context = '' ) {

		$default = __( 'Choose options', 'xt-framework' );

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}

		if ( ! is_object( $product ) ) {
			return $default;
		}

		/**
		 * Filters the words on a button that leads to a product's choices.
		 *
		 * @param string     $label   Default "Choose options".
		 * @param WC_Product $product Product or variation.
		 * @param string     $context Where the button is ('' = not said).
		 */
		$label = apply_filters( 'xtfw_product_choose_label', $default, $product, (string) $context );
		$label = is_scalar( $label ) ? trim( wp_strip_all_tags( (string) $label ) ) : '';

		return '' !== $label ? $label : $default;
	}
}

if ( ! function_exists( 'xtfw_product_facts' ) ) {
	/**
	 * Short facts of a product for cards, search results and compare tables ("per night", "45 minutes",
	 * "Next free: tomorrow"), told by the plugin that knows them. Nobody has to know which plugin that is.
	 *
	 * A fact that changes by the minute is an empty slot: `value` is '' and `attrs` names it. The plugin
	 * that made it fills every slot on the page itself, in one request, so cached pages stay right. Print the
	 * facts with xtfw_product_facts_html(), or your own way: every text is plain and must be escaped.
	 *
	 * @param WC_Product|int $product Product, variation or id.
	 * @param string         $context Where they are shown: `loop`, `search`, `compare`, `wishlist`, `quick_view`… ('' = not said).
	 * @return array<int,array{id:string,label:string,value:string,attrs:array<string,string>}> Empty when there are none.
	 */
	function xtfw_product_facts( $product, $context = '' ) {

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}

		if ( ! is_object( $product ) ) {
			return array();
		}

		/**
		 * Filters the short facts of a product.
		 *
		 * @param array      $facts   Facts: `id` (needed), `label`, `value` (plain texts), `attrs` (`data-*` => value, for a slot filled in the browser).
		 * @param WC_Product $product Product or variation.
		 * @param string     $context Where they are shown ('' = not said).
		 */
		$facts = apply_filters( 'xtfw_product_facts', array(), $product, (string) $context );
		$clean = array();

		foreach ( is_array( $facts ) ? $facts : array() as $fact ) {
			$id = is_array( $fact ) && isset( $fact['id'] ) && is_scalar( $fact['id'] ) ? sanitize_key( (string) $fact['id'] ) : '';
			if ( '' === $id || isset( $clean[ $id ] ) ) {
				continue;
			}
			$row = array(
				'id'    => $id,
				'label' => '',
				'value' => '',
				'attrs' => array(),
			);
			foreach ( array( 'label', 'value' ) as $key ) {
				if ( isset( $fact[ $key ] ) && is_scalar( $fact[ $key ] ) ) {
					$row[ $key ] = trim( wp_strip_all_tags( (string) $fact[ $key ] ) );
				}
			}
			foreach ( isset( $fact['attrs'] ) && is_array( $fact['attrs'] ) ? $fact['attrs'] : array() as $name => $value ) {
				if ( is_string( $name ) && preg_match( '/^data-[a-z0-9-]+$/', $name ) && is_scalar( $value ) ) {
					$row['attrs'][ $name ] = (string) $value;
				}
			}
			if ( '' !== $row['value'] || $row['attrs'] ) {
				$clean[ $id ] = $row;
			}
		}

		return array_values( $clean );
	}
}

if ( ! function_exists( 'xtfw_product_facts_html' ) ) {
	/**
	 * The facts of xtfw_product_facts() as a small list, already escaped. A slot that is not filled yet is
	 * hidden, label included; whoever fills it takes `hidden` away from the `li`.
	 *
	 * @param WC_Product|int $product Product, variation or id.
	 * @param string         $context Where they are shown.
	 * @return string '' when there are none.
	 */
	function xtfw_product_facts_html( $product, $context = '' ) {

		$items = '';

		foreach ( xtfw_product_facts( $product, $context ) as $fact ) {
			$attrs = '';
			foreach ( $fact['attrs'] as $name => $value ) {
				$attrs .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
			$items .= '<li class="xtfw-fact xtfw-fact--' . esc_attr( $fact['id'] ) . '"' . ( '' === $fact['value'] ? ' hidden' : '' ) . '>'
				. ( '' !== $fact['label'] ? '<span class="xtfw-fact-label">' . esc_html( $fact['label'] ) . '</span> ' : '' )
				. '<span class="xtfw-fact-value"' . $attrs . '>' . esc_html( $fact['value'] ) . '</span></li>';
		}

		return '' !== $items ? '<ul class="xtfw-facts">' . $items . '</ul>' : '';
	}
}

if ( ! function_exists( 'xtfw_product_module_applies' ) ) {
	/**
	 * Does a feature make sense on this product? A delivery date, a stock message or a back-in-stock list says
	 * nothing useful on a product that is booked by date. Ask before showing the feature; a plugin that knows
	 * better answers through the filter.
	 *
	 * Ids in use: `delivery_date`, `stock_message`, `stock_bar`, `back_in_stock`, `quantity`, `sale_countdown`, `size_guide`,
	 * `sticky_bar`, `buy_now`, `bought_together`, `quick_view`, `compare`. A plugin adds its own the same way.
	 *
	 * @param string         $module  Feature.
	 * @param WC_Product|int $product Product, variation or id.
	 * @return bool Default true.
	 */
	function xtfw_product_module_applies( $module, $product ) {

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}

		if ( ! is_object( $product ) ) {
			return true;
		}

		/**
		 * Filters whether a feature makes sense on a product.
		 *
		 * @param bool       $applies Default true.
		 * @param string     $module  Feature, e.g. `delivery_date`.
		 * @param WC_Product $product Product or variation.
		 */
		return (bool) apply_filters( 'xtfw_product_module_applies', true, sanitize_key( (string) $module ), $product );
	}
}

if ( ! function_exists( 'xtfw_product_sold_out_action' ) ) {
	/**
	 * The label of what a shopper can do about a sold-out product (XT Waiting List's "Notify me"), '' when
	 * nobody handles it. The plugin that handles it answers the filter; every other plugin adapts.
	 *
	 * @param WC_Product|int $product Product, variation or id.
	 * @return string
	 */
	function xtfw_product_sold_out_action( $product ) {

		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}

		if ( ! is_object( $product ) ) {
			return '';
		}

		/**
		 * Filters the label of the action offered for a sold-out product.
		 *
		 * @param string     $label   Default ''.
		 * @param WC_Product $product Product or variation.
		 */
		$label = (string) apply_filters( 'xtfw_product_sold_out_action', '', $product );

		// xtfw-legacy-alias:start -- The filter's name in 3.0.0.45, for a plugin still answering on it.
		$label = (string) apply_filters( 'xt_product_sold_out_action', $label, $product ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Old name, kept for compatibility.
		// xtfw-legacy-alias:end.

		return trim( wp_strip_all_tags( $label ) );
	}
}

if ( ! function_exists( 'xtfw_kses_html' ) ) {
	/**
	 * Escape a plugin's storefront markup on the way out, after its filters and templates ran: post HTML
	 * plus form controls, dialogs, inline SVG icons and data/ARIA attributes. No scripts, style elements,
	 * event handlers or script URLs.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	function xtfw_kses_html( $html ) {

		static $allowed = null;

		$html = (string) $html;
		if ( '' === $html || false === strpos( $html, '<' ) ) {
			return wp_kses( $html, array() );
		}

		if ( null === $allowed ) {

			$global  = array_fill_keys( array( 'id', 'class', 'style', 'title', 'role', 'hidden', 'tabindex', 'lang', 'dir', 'inert', 'popover', 'part', 'slot', 'itemprop', 'itemscope', 'itemtype', 'translate', 'draggable', 'data-*', 'aria-*', 'aria-label', 'aria-labelledby', 'aria-describedby', 'aria-hidden', 'aria-live', 'aria-atomic', 'aria-expanded', 'aria-controls', 'aria-selected', 'aria-checked', 'aria-pressed', 'aria-current', 'aria-haspopup', 'aria-disabled', 'aria-modal', 'aria-busy', 'aria-invalid', 'aria-required', 'aria-valuemin', 'aria-valuemax', 'aria-valuenow', 'aria-valuetext', 'aria-orientation', 'aria-roledescription' ), true );
			$control = array_fill_keys( array( 'type', 'name', 'value', 'disabled', 'required', 'readonly', 'checked', 'selected', 'placeholder', 'autocomplete', 'inputmode', 'enterkeyhint', 'min', 'max', 'step', 'size', 'minlength', 'maxlength', 'pattern', 'for', 'form', 'multiple', 'accept', 'capture', 'list', 'rows', 'cols', 'label', 'spellcheck', 'popovertarget', 'popovertargetaction', 'commandfor', 'command' ), true );
			$shape   = array_fill_keys( array( 'xmlns', 'viewbox', 'width', 'height', 'fill', 'fill-rule', 'fill-opacity', 'clip-rule', 'clip-path', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-miterlimit', 'stroke-opacity', 'opacity', 'transform', 'd', 'cx', 'cy', 'r', 'rx', 'ry', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'points', 'pathlength', 'focusable', 'preserveaspectratio', 'vector-effect', 'offset', 'stop-color', 'stop-opacity', 'gradientunits', 'gradienttransform', 'mask', 'href', 'text-anchor', 'font-size', 'font-weight' ), true );

			$extra = array(
				'a'        => array( 'href', 'target', 'rel', 'download' ),
				'form'     => array( 'action', 'method', 'enctype', 'novalidate' ),
				'img'      => array( 'src', 'alt', 'width', 'height', 'srcset', 'sizes', 'loading', 'decoding', 'fetchpriority' ),
				'source'   => array( 'src', 'srcset', 'sizes', 'type', 'media' ),
				'picture'  => array(),
				'video'    => array( 'src', 'poster', 'width', 'height', 'controls', 'autoplay', 'loop', 'muted', 'playsinline', 'preload' ),
				'time'     => array( 'datetime' ),
				'progress' => array( 'value', 'max' ),
				'meter'    => array( 'value', 'min', 'max', 'low', 'high', 'optimum' ),
				'dialog'   => array( 'open' ),
				'details'  => array( 'open', 'name' ),
				'summary'  => array(),
				'template' => array(),
				'canvas'   => array( 'width', 'height' ),
				'bdi'      => array(),
				'wbr'      => array(),
				'output'   => array( 'for', 'name' ),
				'datalist' => array(),
				'td'       => array( 'colspan', 'rowspan', 'headers' ),
				'th'       => array( 'colspan', 'rowspan', 'scope', 'headers' ),
				'ol'       => array( 'start', 'reversed' ),
			);

			$allowed = wp_kses_allowed_html( 'post' );

			foreach ( $extra as $tag => $attributes ) {
				$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? (array) $allowed[ $tag ] : array(), array_fill_keys( $attributes, true ) );
			}
			foreach ( array( 'button', 'input', 'select', 'option', 'optgroup', 'label', 'textarea', 'fieldset', 'legend' ) as $tag ) {
				$allowed[ $tag ] = array_merge( isset( $allowed[ $tag ] ) ? (array) $allowed[ $tag ] : array(), $control );
			}
			foreach ( array( 'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line', 'polyline', 'polygon', 'defs', 'use', 'symbol', 'clippath', 'mask', 'lineargradient', 'radialgradient', 'stop', 'text', 'tspan' ) as $tag ) {
				$allowed[ $tag ] = $shape;
			}
			unset( $allowed['script'], $allowed['style'], $allowed['iframe'], $allowed['object'], $allowed['embed'] );

			foreach ( $allowed as $tag => $attributes ) {
				$allowed[ $tag ] = array_merge( is_array( $attributes ) ? $attributes : array(), $global );
			}
		}

		add_filter( 'safe_style_css', 'xtfw_kses_css_properties' );
		add_filter( 'safecss_filter_attr_allow_css', 'xtfw_kses_css_value', 10, 2 );

		$html = wp_kses( $html, $allowed, array( 'http', 'https', 'mailto', 'tel', 'sms', 'whatsapp' ) );

		remove_filter( 'safecss_filter_attr_allow_css', 'xtfw_kses_css_value', 10 );
		remove_filter( 'safe_style_css', 'xtfw_kses_css_properties' );

		return $html;
	}

	/**
	 * CSS properties storefront markup sets inline beside WordPress' own list.
	 *
	 * @param string[] $properties Allowed properties.
	 * @return string[]
	 */
	function xtfw_kses_css_properties( $properties ) {
		return array_merge( (array) $properties, array( 'display', 'visibility', 'opacity', 'transform', 'transform-origin', 'inset', 'inset-inline-start', 'inset-block-start', 'fill', 'stroke', 'stroke-dasharray', 'stroke-dashoffset', 'animation-delay', 'transition-delay', 'pointer-events', 'order', 'mask-image', '--*' ) );
	}

	/**
	 * Let inline declarations use colour, gradient and transform functions (WordPress only knows calc(),
	 * var() and the like); anything else with a bracket stays refused.
	 *
	 * @param bool   $allow Allowed so far.
	 * @param string $css   Declaration, its known functions already removed.
	 * @return bool
	 */
	function xtfw_kses_css_value( $allow, $css ) {

		if ( $allow ) {
			return $allow;
		}

		$css = (string) $css;
		do {
			$before = $css;
			$css    = preg_replace( '/\b(?:rgba?|hsla?|hwb|oklch|oklab|lab|lch|color-mix|(?:repeating-)?(?:linear|radial|conic)-gradient|translate(?:3d|[xyz])?|scale(?:3d|[xyz])?|rotate(?:3d|[xyz])?|skew[xy]?|cubic-bezier|env)\([^()\\\\&}=<>]*\)/i', '', $css );
		} while ( $before !== $css );

		return ! preg_match( '%[\\\\(&=}]|/\*%', $css );
	}
}

if ( ! function_exists( 'xtfw_brand_icon' ) ) {
	/**
	 * Logo of a social network or messenger as inline SVG (3.0.0.55), '' when the set has none. See
	 * XTFW\Ui\Brands: the only place these are drawn.
	 *
	 * @param string $id         bluesky | facebook | linkedin | pinterest | slack | telegram | whatsapp | x.
	 * @param string $class_name Class of the svg element.
	 * @return string SVG.
	 */
	function xtfw_brand_icon( $id, $class_name = '' ) {
		return \XTFW\Ui\Brands::svg( $id, $class_name );
	}
}

if ( ! function_exists( 'xtfw_swatch' ) ) {
	/**
	 * One shared swatch (3.0.0.45): `<span class="xtfw-swatch xtfw-swatch--{type}">`, drawn beside a
	 * native `.xtfw-swatch-input` inside a `label.xtfw-swatch-option`. See XTFW\Ui\Swatch::render().
	 *
	 * @param string $type color | image | label.
	 * @param array  $args Swatch arguments.
	 * @return string HTML.
	 */
	function xtfw_swatch( $type, array $args = array() ) {
		return \XTFW\Ui\Swatch::render( $type, $args );
	}
}

if ( ! function_exists( 'xtfw_swatch_profile' ) ) {
	/**
	 * The effective swatch profile (3.0.0.45): the leader's (filter `xtfw_swatch_profile`, answered by
	 * XT Variation Swatches when active; `following` true) or `$own`, normalized.
	 *
	 * @param array $own The caller's own swatch settings.
	 * @return array Profile.
	 */
	function xtfw_swatch_profile( array $own = array() ) {
		return \XTFW\Ui\Swatch::profile( $own );
	}
}

if ( ! function_exists( 'xtfw_enqueue_swatches' ) ) {
	/**
	 * Load the shared swatch stylesheet (`xtfw-swatches`) with the profile's `--xtfw-swatch-*` tokens.
	 *
	 * @param array|null $profile Profile from xtfw_swatch_profile(); null = the leader's or defaults.
	 * @return void
	 */
	function xtfw_enqueue_swatches( $profile = null ) {
		\XTFW\Ui\Swatch::enqueue( $profile );
	}
}

if ( ! function_exists( 'xtfw_enqueue_product_form' ) ) {
	/**
	 * Load `xtfw.productForm` (validate, total, state events) on this page (3.0.0.45).
	 *
	 * @return void
	 */
	function xtfw_enqueue_product_form() {
		\XTFW\Ui\Assets::enqueue_form();
	}
}

if ( ! function_exists( 'xtfw_enqueue_product_gallery' ) ) {
	/**
	 * Load `xtfw.gallery` (show, restore with crossfade and one precedence stack) on this page (3.0.0.45).
	 *
	 * @param array|null $profile Swatch profile for the animation; null = the effective one.
	 * @return void
	 */
	function xtfw_enqueue_product_gallery( $profile = null ) {
		\XTFW\Ui\Assets::enqueue_gallery( $profile );
	}
}

if ( ! function_exists( 'xtfw_price' ) ) {
	/**
	 * A stored base-currency amount (or a WC_Product's price) in the visitor's currency, formatted with
	 * wc_price(), through the active currency switcher (WCML, WooCommerce Multi-Currency, Aelia, CURCY,
	 * Price Based on Country, WooPayments, FOX). Without a switcher, wc_price() of the amount.
	 *
	 * @param float|object $amount Amount in the base currency (or `from`), or a WC_Product.
	 * @param array        $args   `from`, `to`, `convert` (bool), `format` html|text|amount, wc_price() arguments.
	 * @return string|float|null
	 */
	function xtfw_price( $amount, array $args = array() ) {
		return \XTFW\Currency\Prices::instance()->price( $amount, $args );
	}
}

if ( ! function_exists( 'xtfw_currency' ) ) {
	/**
	 * The visitor's currency code (the store's base currency without a switcher).
	 *
	 * @return string
	 */
	function xtfw_currency() {
		return \XTFW\Currency\Prices::instance()->current();
	}
}

if ( ! function_exists( 'xtfw_catalog_currency' ) ) {
	/**
	 * The currency WooCommerce's own amounts are in on this request: product price getters
	 * (`get_price()`, `wc_get_price_to_display()`) and cart totals (also the Store API's). Usually the
	 * visitor's (switchers filter the getters); the base currency when the switcher only converts at
	 * display time (FOX without "multiple currencies"). Convert such amounts with
	 * `xtfw_price( $amount, array( 'from' => xtfw_catalog_currency() ) )`.
	 *
	 * @return string
	 */
	function xtfw_catalog_currency() {
		$prices = \XTFW\Currency\Prices::instance();
		return method_exists( $prices, 'catalog_currency' ) ? $prices->catalog_currency() : $prices->current();
	}
}

if ( ! function_exists( 'xtfw_price_snapshot' ) ) {
	/**
	 * Snapshot a price as the visitor sees it, to store with saved items: `{ amount, currency, base_amount?, at }`.
	 *
	 * @param float|object $amount Amount in the base currency (or `currency`), or a WC_Product.
	 * @param array        $args   `currency` (of the amount), `convert` (default true), `at`.
	 * @return array
	 */
	function xtfw_price_snapshot( $amount, array $args = array() ) {
		return \XTFW\Currency\Prices::instance()->snapshot( $amount, $args );
	}
}

if ( ! function_exists( 'xtfw_price_from_snapshot' ) ) {
	/**
	 * Format a stored snapshot: converted to the visitor's currency when it differs and a rate is known,
	 * otherwise in the currency it was taken in.
	 *
	 * @param array|object|string $snapshot Snapshot (array, object or JSON).
	 * @param array               $args     `to`, `convert`, `format` html|text, wc_price() arguments.
	 * @return string '' for an invalid snapshot.
	 */
	function xtfw_price_from_snapshot( $snapshot, array $args = array() ) {
		return \XTFW\Currency\Prices::instance()->from_snapshot( $snapshot, $args );
	}
}

if ( ! function_exists( 'xtfw_price_snapshot_amount' ) ) {
	/**
	 * A snapshot's amount in a currency (default the visitor's), e.g. to compare with today's price.
	 *
	 * @param array|object|string $snapshot Snapshot.
	 * @param string|null         $currency Currency code.
	 * @return float|null Null when the snapshot is invalid or no rate is known.
	 */
	function xtfw_price_snapshot_amount( $snapshot, $currency = null ) {
		return \XTFW\Currency\Prices::instance()->snapshot_amount( $snapshot, $currency );
	}
}

if ( ! function_exists( 'xtfw_wpml_config' ) ) {
	/**
	 * The wpml-config.xml of a Framework 3 plugin's translatable settings, emails and product panel fields.
	 *
	 * @param string $prefix Plugin prefix or slug.
	 * @return string XML, '' when the plugin is not loaded.
	 */
	function xtfw_wpml_config( $prefix ) {
		$core = xtfw_v3_instance( $prefix );
		if ( ! $core || ! method_exists( $core, 'v3' ) || ! $core->v3() ) {
			return '';
		}
		return $core->v3()->wpml_config()->xml();
	}
}

if ( ! function_exists( 'xtfw_enqueue_runtime' ) ) {
	/**
	 * Load the shared front-end runtime (`@xtfw/runtime` script module: toast, announce, nonce,
	 * emit, cart, flyTo) on this page. Call it where the plugin renders something that uses it,
	 * from `wp_enqueue_scripts` or any time before `wp_footer`; it is never loaded otherwise.
	 *
	 * @param array $state Extra `xtfw` Interactivity state to merge (for example i18n strings).
	 * @return bool False when the runtime cannot load (WordPress without script modules, no build).
	 */
	function xtfw_enqueue_runtime( array $state = array() ) {
		return \XTFW\Blocks\Runtime::enqueue( $state );
	}
}

if ( ! function_exists( 'xtfw_defer_style' ) ) {
	/**
	 * Load an enqueued front-end stylesheet without blocking the first paint (same handle and URL;
	 * the `<link>` switches from media "print" to its media once loaded, with a `<noscript>` copy).
	 * Use it only for CSS the first paint does not need. Filter `xtfw_defer_style` turns it off.
	 *
	 * @param string $handle Style handle.
	 * @return bool Whether it is deferred.
	 */
	function xtfw_defer_style( $handle ) {
		return \XTFW\Assets\Styles::defer( $handle );
	}
}

if ( ! function_exists( 'xtfw_runtime_state' ) ) {
	/**
	 * Merge state into the runtime's `xtfw` Interactivity store (wp_interactivity_state).
	 *
	 * @param array $state State.
	 * @return array The whole `xtfw` state.
	 */
	function xtfw_runtime_state( array $state ) {
		return \XTFW\Blocks\Runtime::state( $state );
	}
}

if ( ! function_exists( 'xtfw_register_runtime_routes' ) ) {
	/**
	 * Register the runtime's REST routes (`GET /xtfw/v1/nonce`).
	 *
	 * @return void
	 */
	function xtfw_register_runtime_routes() {
		\XTFW\Rest\Nonce::register();
	}

	add_action( 'rest_api_init', 'xtfw_register_runtime_routes' );
}

if ( ! function_exists( 'xtfw_record_activation' ) ) {
	/**
	 * Remember which plugin was just activated (single-site, one at a time), so only that plugin's
	 * setup wizard opens after activation.
	 *
	 * @param string $plugin       Plugin basename.
	 * @param bool   $network_wide Network activation.
	 * @return void
	 */
	function xtfw_record_activation( $plugin, $network_wide = false ) {

		if ( $network_wide ) {
			return;
		}

		update_option(
			'xtfw_last_activated',
			array(
				'plugin' => (string) $plugin,
				'time'   => time(),
			),
			false
		);
	}

	add_action( 'activated_plugin', 'xtfw_record_activation', 10, 2 );
}

if ( ! function_exists( 'xtfw_boot_services' ) ) {
	/**
	 * Add the framework-level service hooks (events, emails, jobs, dashboard, WP-CLI). Each does
	 * nothing until a Framework 3 plugin declares what it needs.
	 *
	 * @return void
	 */
	function xtfw_boot_services() {
		\XTFW\Core\Framework::boot();
	}

	xtfw_boot_services();
}
