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
