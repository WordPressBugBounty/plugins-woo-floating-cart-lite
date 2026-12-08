<?php
/**
 * Price Based on Country for WooCommerce.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Price Based on Country's pricing zone of the visitor (`wcpbc_the_zone()`): its `get_currency()`,
 * `get_exchange_rate()` and `get_exchange_rate_price( $amount )`. Only the visitor's zone currency is
 * known; outside a zone the visitor sees the base currency.
 */
class Price_Based_On_Country extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'pbc';
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return function_exists( 'wcpbc_the_zone' );
	}

	/**
	 * The visitor's pricing zone.
	 *
	 * @return object|null
	 */
	protected function zone() {
		$zone = $this->is_active() ? wcpbc_the_zone() : null;
		return is_object( $zone ) && method_exists( $zone, 'get_currency' ) ? $zone : null;
	}

	/**
	 * Visitor's currency (null outside a zone: the base).
	 *
	 * @return string|null
	 */
	public function current() {
		$zone = $this->zone();
		return $zone ? self::code( $zone->get_currency() ) : null;
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		return function_exists( 'wcpbc_get_base_currency' ) ? self::code( wcpbc_get_base_currency() ) : null;
	}

	/**
	 * Rate of the zone's currency.
	 *
	 * @param string $currency Currency.
	 * @return float|null
	 */
	public function rate( $currency ) {
		$zone = $this->zone();
		return $zone && self::code( $zone->get_currency() ) === $currency && method_exists( $zone, 'get_exchange_rate' ) ? self::number( $zone->get_exchange_rate() ) : null;
	}

	/**
	 * Convert a base amount into the zone's currency.
	 *
	 * @param float  $amount Amount.
	 * @param string $to     Currency.
	 * @param string $base   Base currency.
	 * @return float|null
	 */
	public function convert( $amount, $to, $base ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Adapter signature.
		$zone = $this->zone();
		return $zone && self::code( $zone->get_currency() ) === $to && method_exists( $zone, 'get_exchange_rate_price' ) ? self::amount( $zone->get_exchange_rate_price( $amount ) ) : null;
	}
}
