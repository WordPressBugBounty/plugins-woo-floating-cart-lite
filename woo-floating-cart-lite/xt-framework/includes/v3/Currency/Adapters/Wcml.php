<?php
/**
 * WPML WooCommerce Multilingual & Multicurrency.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WCML multi-currency: the visitor's currency from `$woocommerce_wpml->multi_currency->get_client_currency()`,
 * conversion of base amounts with WCML's documented filter `wcml_raw_price_amount` (its rates and rounding),
 * rates and decimals from `get_exchange_rates()` / the `currency_options` settings.
 */
class Wcml extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'wcml';
	}

	/**
	 * WCML's multi-currency object.
	 *
	 * @return object|null
	 */
	protected function multi_currency() {
		$wcml = isset( $GLOBALS['woocommerce_wpml'] ) ? $GLOBALS['woocommerce_wpml'] : null;
		return is_object( $wcml ) && isset( $wcml->multi_currency ) && is_object( $wcml->multi_currency ) ? $wcml->multi_currency : null;
	}

	/**
	 * WCML settings.
	 *
	 * @return array
	 */
	protected function settings() {
		$wcml = isset( $GLOBALS['woocommerce_wpml'] ) ? $GLOBALS['woocommerce_wpml'] : null;
		return is_object( $wcml ) && isset( $wcml->settings ) && is_array( $wcml->settings ) ? $wcml->settings : array();
	}

	/**
	 * Active: WCML loaded with multi-currency switched on.
	 *
	 * @return bool
	 */
	public function is_active() {

		if ( null === $this->multi_currency() ) {
			return false;
		}

		return function_exists( 'wcml_is_multi_currency_on' ) ? (bool) wcml_is_multi_currency_on() : true;
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		$mc = $this->multi_currency();
		return $mc && method_exists( $mc, 'get_client_currency' ) ? self::code( $mc->get_client_currency() ) : null;
	}

	/**
	 * Rate.
	 *
	 * @param string $currency Currency.
	 * @return float|null
	 */
	public function rate( $currency ) {

		$mc = $this->multi_currency();

		if ( $mc && method_exists( $mc, 'get_exchange_rates' ) ) {
			$rates = $mc->get_exchange_rates();
			if ( is_array( $rates ) && isset( $rates[ $currency ] ) ) {
				return self::number( $rates[ $currency ] );
			}
		}

		$options = $this->currency_options( $currency );

		return isset( $options['rate'] ) ? self::number( $options['rate'] ) : null;
	}

	/**
	 * Convert a base amount (`wcml_raw_price_amount`).
	 *
	 * @param float  $amount Amount.
	 * @param string $to     Currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Adapter signature.

		if ( ! has_filter( 'wcml_raw_price_amount' ) ) {
			return null;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WCML's API.
		return self::amount( apply_filters( 'wcml_raw_price_amount', $amount, $to ) );
	}

	/**
	 * Decimals.
	 *
	 * @param string $currency Currency.
	 * @return int|null
	 */
	public function decimals( $currency ) {
		$options = $this->currency_options( $currency );
		return isset( $options['num_decimals'] ) && is_numeric( $options['num_decimals'] ) ? (int) $options['num_decimals'] : null;
	}

	/**
	 * WCML's options of one currency.
	 *
	 * @param string $currency Currency.
	 * @return array
	 */
	protected function currency_options( $currency ) {
		$settings = $this->settings();
		return isset( $settings['currency_options'][ $currency ] ) && is_array( $settings['currency_options'][ $currency ] ) ? $settings['currency_options'][ $currency ] : array();
	}
}
