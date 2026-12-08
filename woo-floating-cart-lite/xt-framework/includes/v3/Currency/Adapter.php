<?php
/**
 * Currency switcher adapter.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Talks to one currency switcher through its public functions, filters or classes. Every method may
 * return null for "this switcher cannot say"; XTFW\Currency\Prices then falls back to rates, and
 * finally to showing an amount in its own currency.
 *
 * Add one for another switcher with the `xtfw_currency_adapters` filter (instances, first active wins),
 * or answer the simpler filters `xtfw_currency_current`, `xtfw_currency_rate` and `xtfw_currency_convert`.
 */
abstract class Adapter {

	/**
	 * Short id (wcml, woomc, aelia, curcy, pbc, woopayments, woocs, …).
	 *
	 * @return string
	 */
	abstract public function id();

	/**
	 * Is the switcher installed and switching currencies.
	 *
	 * @return bool
	 */
	abstract public function is_active();

	/**
	 * The visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		return null;
	}

	/**
	 * The store's base currency, when the switcher has its own idea of it.
	 *
	 * @return string|null
	 */
	public function base() {
		return null;
	}

	/**
	 * Units of `$currency` for one unit of the base currency.
	 *
	 * @param string $currency Currency code.
	 * @return float|null
	 */
	public function rate( $currency ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Overridden.
		return null;
	}

	/**
	 * Convert a base-currency amount with the switcher's own rules (rounding, fees, charm pricing).
	 *
	 * @param float  $amount Amount in the base currency.
	 * @param string $to     Target currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Overridden.
		return null;
	}

	/**
	 * Convert between two currencies when the switcher can do it directly.
	 *
	 * @param float  $amount Amount.
	 * @param string $from   Its currency.
	 * @param string $to     Target currency.
	 * @return float|null
	 */
	public function convert_between( $amount, $from, $to ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Overridden.
		return null;
	}

	/**
	 * The currency WooCommerce's product getters and cart totals answer in, when it isn't the
	 * visitor's (a switcher that converts only at display time). Null: the visitor's.
	 *
	 * @return string|null
	 */
	public function catalog_currency() {
		return null;
	}

	/**
	 * Run the `wc_price()` call that formats an amount already in `$currency`. Switchers that hook
	 * `wc_price()` itself (converting every amount passed, or forcing the visitor's symbol) override
	 * this to step aside for the call, so the amount is formatted as given.
	 *
	 * @param string   $currency Currency the amount is in.
	 * @param callable $format   Calls wc_price() and returns its HTML.
	 * @return string
	 */
	public function format_scope( $currency, $format ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Overridden.
		return (string) call_user_func( $format );
	}

	/**
	 * Decimals the switcher shows for a currency.
	 *
	 * @param string $currency Currency code.
	 * @return int|null
	 */
	public function decimals( $currency ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Overridden.
		return null;
	}

	/**
	 * A currency code (three letters, upper case) or null.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function code( $value ) {

		if ( is_object( $value ) && method_exists( $value, 'get_code' ) ) {
			$value = $value->get_code();
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = strtoupper( trim( $value ) );

		return preg_match( '/^[A-Z]{3}$/', $value ) ? $value : null;
	}

	/**
	 * A positive finite number or null.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	public static function number( $value ) {

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return is_finite( $value ) && $value > 0 ? $value : null;
	}

	/**
	 * A finite number (zero and negative amounts allowed) or null.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	public static function amount( $value ) {

		if ( ! is_numeric( $value ) ) {
			return null;
		}

		$value = (float) $value;

		return is_finite( $value ) ? $value : null;
	}
}
