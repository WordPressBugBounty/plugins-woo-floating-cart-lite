<?php
/**
 * Aelia Currency Switcher.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Aelia's documented filters: `wc_aelia_cs_selected_currency`, `wc_aelia_cs_base_currency` and
 * `wc_aelia_cs_convert( $amount, $from, $to )` (any pair of enabled currencies).
 */
class Aelia extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'aelia';
	}

	/**
	 * Active: the convert filter is hooked.
	 *
	 * @return bool
	 */
	public function is_active() {
		return (bool) has_filter( 'wc_aelia_cs_convert' );
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Aelia's API.
		return self::code( apply_filters( 'wc_aelia_cs_selected_currency', null ) );
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Aelia's API.
		return self::code( apply_filters( 'wc_aelia_cs_base_currency', null ) );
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
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Aelia's API.
		return $this->is_active() ? self::amount( apply_filters( 'wc_aelia_cs_convert', $amount, $from, $to ) ) : null;
	}

	/**
	 * Rate (converting 1000 keeps the precision Aelia rounds away on small amounts).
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
