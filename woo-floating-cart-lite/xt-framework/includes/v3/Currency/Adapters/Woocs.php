<?php
/**
 * FOX (WOOCS) currency switcher.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency\Adapters;

use XTFW\Currency\Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * FOX / WOOCS: the global `$WOOCS` object (`current_currency`, `default_currency`, `get_currencies()`
 * with `{ code: { rate, decimals } }`).
 */
class Woocs extends Adapter {

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id() {
		return 'woocs';
	}

	/**
	 * The WOOCS object.
	 *
	 * @return object|null
	 */
	protected function woocs() {
		$woocs = isset( $GLOBALS['WOOCS'] ) ? $GLOBALS['WOOCS'] : null;
		return is_object( $woocs ) && isset( $woocs->current_currency ) ? $woocs : null;
	}

	/**
	 * Active.
	 *
	 * @return bool
	 */
	public function is_active() {
		return null !== $this->woocs();
	}

	/**
	 * Visitor's currency.
	 *
	 * @return string|null
	 */
	public function current() {
		$woocs = $this->woocs();
		return $woocs ? self::code( $woocs->current_currency ) : null;
	}

	/**
	 * Base currency.
	 *
	 * @return string|null
	 */
	public function base() {
		$woocs = $this->woocs();
		return $woocs && isset( $woocs->default_currency ) ? self::code( $woocs->default_currency ) : null;
	}

	/**
	 * One currency's settings.
	 *
	 * @param string $currency Currency.
	 * @return array
	 */
	protected function currency( $currency ) {
		$woocs = $this->woocs();
		$list  = $woocs && method_exists( $woocs, 'get_currencies' ) ? $woocs->get_currencies() : array();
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
	 * Without "multiple currencies" (FOX's default), product getters, the cart and the Store API keep
	 * the base currency's amounts; FOX converts them only when they are printed.
	 *
	 * @return string|null
	 */
	public function catalog_currency() {
		$woocs = $this->woocs();
		return $woocs && empty( $woocs->is_multiple_allowed ) ? $this->base() : null;
	}

	/**
	 * Format an amount that is already in `$currency`. Without "multiple currencies" (FOX's default),
	 * FOX converts every wc_price() amount through `raw_woocommerce_price`, and its
	 * `woocommerce_currency_symbol` filter always answers the visitor's symbol; both would turn an
	 * already converted amount into a doubly converted one, or a base amount into the visitor's symbol.
	 * For the call, `woocs_block_price_hook` (FOX's own switch) stops the conversion, and FOX's current
	 * currency is the amount's (symbol, position, decimals and separators follow), when FOX knows it.
	 *
	 * @param string   $currency Currency the amount is in.
	 * @param callable $format   Calls wc_price().
	 * @return string
	 */
	public function format_scope( $currency, $format ) {

		$woocs = $this->woocs();

		if ( ! $woocs ) {
			return parent::format_scope( $currency, $format );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- FOX's own request switch, set and restored here.
		$had_block = array_key_exists( 'woocs_block_price_hook', $_REQUEST );
		$old_block = $had_block ? $_REQUEST['woocs_block_price_hook'] : null;
		$old_code  = $woocs->current_currency;
		$known     = array();

		if ( method_exists( $woocs, 'get_currencies' ) ) {
			$known = (array) $woocs->get_currencies();
		}

		$_REQUEST['woocs_block_price_hook'] = 1;

		if ( $currency && isset( $known[ $currency ] ) ) {
			$woocs->current_currency = $currency;
		}

		try {
			return (string) call_user_func( $format );
		} finally {
			$woocs->current_currency = $old_code;
			if ( $had_block ) {
				$_REQUEST['woocs_block_price_hook'] = $old_block;
			} else {
				unset( $_REQUEST['woocs_block_price_hook'] );
			}
		}
		// phpcs:enable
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
}
