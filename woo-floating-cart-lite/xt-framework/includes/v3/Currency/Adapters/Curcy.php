<?php
/**
 * CURCY: Multi Currency for WooCommerce (VillaTheme), free and premium.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CURCY's settings object (`WOOMULTI_CURRENCY_Data::get_ins()`, free: `WOOMULTI_CURRENCY_F_Data`):
 * `get_current_currency()`, `get_default_currency()`, `get_list_currencies()` (`{ code: { rate, decimals } }`),
 * and its function `wmc_get_price( $amount, $currency )` for base amounts.
 */
class Curcy extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'curcy';
	}

	/**
	 * CURCY's data object.
	 *
	 * @return object|null
	 */
	protected function data() {

		foreach ( array( 'WOOMULTI_CURRENCY_Data', 'WOOMULTI_CURRENCY_F_Data' ) as $class ) {
			if ( class_exists( $class ) && method_exists( $class, 'get_ins' ) ) {
				$data = call_user_func( array( $class, 'get_ins' ) );
				if ( is_object( $data ) ) {
					return $data;
				}
			}
		}

		return null;
	}

	/**
	 * Active: loaded and enabled.
	 *
	 * @return bool
	 */
	public function is_active() {
		$data = $this->data();
		return $data && ( ! method_exists( $data, 'get_enable' ) || $data->get_enable() );
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		$data = $this->data();
		return $data && method_exists( $data, 'get_current_currency' ) ? self::code( $data->get_current_currency() ) : null;
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		$data = $this->data();
		return $data && method_exists( $data, 'get_default_currency' ) ? self::code( $data->get_default_currency() ) : null;
	}

	/**
	 * One currency's settings.
	 *
	 * @param string $currency Currency.
	 * @return array
	 */
	protected function currency( $currency ) {
		$data = $this->data();
		$list = $data && method_exists( $data, 'get_list_currencies' ) ? $data->get_list_currencies() : array();
		return is_array( $list ) && isset( $list[ $currency ] ) && is_array( $list[ $currency ] ) ? $list[ $currency ] : array();
	}

	/**
	 * Rate.
	 *
	 * @param string $currency Currency.
	 * @return float|null
	 */
	public function rate( $currency ) {
		$item = $this->currency( $currency );
		return isset( $item['rate'] ) ? self::number( $item['rate'] ) : null;
	}

	/**
	 * Decimals.
	 *
	 * @param string $currency Currency.
	 * @return int|null
	 */
	public function decimals( $currency ) {
		$item = $this->currency( $currency );
		return isset( $item['decimals'] ) && is_numeric( $item['decimals'] ) ? (int) $item['decimals'] : null;
	}

	/**
	 * Convert a base amount (`wmc_get_price`).
	 *
	 * @param float  $amount Amount.
	 * @param string $to     Currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Adapter signature.
		return function_exists( 'wmc_get_price' ) ? self::amount( wmc_get_price( $amount, $to ) ) : null;
	}
}
