<?php
/**
 * WooCommerce Multi-Currency (the extension sold on WooCommerce.com).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Multi-Currency's public API class `\WOOMC\API`: `active_currency()`, `default_currency()` and
 * `convert( $value, $to, $from )`. Each call is guarded, so a version without one of them falls back.
 */
class Woo_Multi_Currency extends Adapter {

	const API = '\\WOOMC\\API';

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'woomc';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return class_exists( self::API );
	}

	/**
	 * Call an API method when it exists.
	 *
	 * @param string $method Method.
	 * @param array  $args   Arguments.
	 * @return mixed|null
	 */
	protected function call( $method, array $args = array() ) {
		return $this->is_active() && method_exists( self::API, $method ) ? call_user_func_array( array( self::API, $method ), $args ) : null;
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		return self::code( $this->call( 'active_currency' ) );
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		return self::code( $this->call( 'default_currency' ) );
	}

	/**
	 * Convert a base amount.
	 *
	 * @param float  $amount Amount.
	 * @param string $to     Currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) {
		return $this->convert_between( $amount, $base, $to );
	}

	/**
	 * Convert between two currencies.
	 *
	 * @param float  $amount Amount.
	 * @param string $from   Currency of the amount.
	 * @param string $to     Target currency.
	 * @return float|null
	 */
	public function convert_between( $amount, $from, $to ) {
		return self::amount( $this->call( 'convert', array( $amount, $to, $from ) ) );
	}

	/**
	 * Rate.
	 *
	 * @param string $currency Currency.
	 * @return float|null
	 */
	public function rate( $currency ) {
		$base = $this->base();
		$one  = $base ? $this->convert_between( 1000, $base, $currency ) : null;
		return null === $one ? null : self::number( $one / 1000 );
	}
}
