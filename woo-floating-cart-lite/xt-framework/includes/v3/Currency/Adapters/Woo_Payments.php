<?php
/**
 * WooPayments multi-currency.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooPayments' customer multi-currency (`WC_Payments_Multi_Currency()`): `get_selected_currency()`,
 * `get_default_currency()`, `get_enabled_currencies()` (`{ code: Currency }` with `get_rate()`), and
 * `get_price( $amount, 'product' )` for the selected currency (its rounding and charm pricing).
 */
class Woo_Payments extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'woopayments';
	}

	/**
	 * Multi-currency object.
	 *
	 * @return object|null
	 */
	protected function multi_currency() {
		$mc = function_exists( 'WC_Payments_Multi_Currency' ) ? WC_Payments_Multi_Currency() : null;
		return is_object( $mc ) && method_exists( $mc, 'get_selected_currency' ) ? $mc : null;
	}

	/**
	 * Enabled currencies.
	 *
	 * @return array
	 */
	protected function enabled() {
		$mc   = $this->multi_currency();
		$list = $mc && method_exists( $mc, 'get_enabled_currencies' ) ? $mc->get_enabled_currencies() : array();
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Active: more than one currency enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		return count( $this->enabled() ) > 1;
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		$mc = $this->multi_currency();
		return $mc ? self::code( $mc->get_selected_currency() ) : null;
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		$mc = $this->multi_currency();
		return $mc && method_exists( $mc, 'get_default_currency' ) ? self::code( $mc->get_default_currency() ) : null;
	}

	/**
	 * Rate.
	 *
	 * @param string $currency Currency.
	 * @return float|null
	 */
	public function rate( $currency ) {
		$list = $this->enabled();
		return isset( $list[ $currency ] ) && is_object( $list[ $currency ] ) && method_exists( $list[ $currency ], 'get_rate' ) ? self::number( $list[ $currency ]->get_rate() ) : null;
	}

	/**
	 * Convert a base amount into the selected currency.
	 *
	 * @param float  $amount Amount.
	 * @param string $to     Currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Adapter signature.
		$mc = $this->multi_currency();
		return $mc && $this->current() === $to && method_exists( $mc, 'get_price' ) ? self::amount( $mc->get_price( $amount, 'product' ) ) : null;
	}
}
