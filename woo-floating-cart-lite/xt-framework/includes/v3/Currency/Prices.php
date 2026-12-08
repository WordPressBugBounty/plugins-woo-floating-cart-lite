<?php
/**
 * Prices in the visitor's currency, and price snapshots.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Currency;

use XTFW\Currency\Adapters\Aelia;
use XTFW\Currency\Adapters\Curcy;
use XTFW\Currency\Adapters\Price_Based_On_Country;
use XTFW\Currency\Adapters\Wcml;
use XTFW\Currency\Adapters\Woo_Multi_Currency;
use XTFW\Currency\Adapters\Woo_Payments;
use XTFW\Currency\Adapters\Woocs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Framework-wide (one instance): converts amounts stored in the store's base currency into the visitor's
 * currency through the active currency switcher, formats them with `wc_price()`, and stores and reads
 * price snapshots (`{ amount, currency, base_amount?, at }`) that keep the currency they were taken in.
 *
 * Switchers (first active adapter wins, `xtfw_currency_adapters` adds others): WPML WooCommerce Multilingual
 * (wcml), WooCommerce Multi-Currency (woomc), Aelia Currency Switcher (aelia), CURCY (curcy), Price Based on
 * Country (pbc), WooPayments multi-currency (woopayments), FOX / WOOCS (woocs). Without one, amounts are
 * shown as they are in the base currency (`wc_price()`).
 *
 *     xtfw_price( 19.5 );                                  // base amount → visitor's currency, HTML
 *     $snap = xtfw_price_snapshot( $product );             // what the visitor saw, with its currency
 *     xtfw_price_from_snapshot( $snap );                   // converted when a rate is known, else as taken
 */
class Prices {

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	protected static $instance;

	/**
	 * Adapters (null: the defaults plus the filter, read on first use).
	 *
	 * @var Adapter[]|null
	 */
	protected $adapters;

	/**
	 * The active adapter, false while unresolved.
	 *
	 * @var Adapter|null|false
	 */
	protected $adapter = false;

	/**
	 * Constructor.
	 *
	 * @param Adapter[]|null $adapters Adapters to try in order (default: every built-in one and the filter).
	 */
	public function __construct( $adapters = null ) {
		$this->adapters = is_array( $adapters ) ? array_values( array_filter( $adapters, array( __CLASS__, 'is_adapter' ) ) ) : null;
	}

	/**
	 * Shared instance.
	 *
	 * @return self
	 */
	public static function instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Replace the shared instance (tests), or forget it with null.
	 *
	 * @param self|null $instance Instance.
	 * @return void
	 */
	public static function set_instance( $instance ) {
		self::$instance = $instance instanceof self ? $instance : null;
	}

	/**
	 * Is the value an adapter.
	 *
	 * @param mixed $adapter Value.
	 * @return bool
	 */
	public static function is_adapter( $adapter ) {
		return $adapter instanceof Adapter;
	}

	// ----- Switcher. -----

	/**
	 * Adapters in the order they are tried.
	 *
	 * @return Adapter[]
	 */
	public function adapters() {

		if ( null === $this->adapters ) {

			$defaults = array( new Wcml(), new Woo_Multi_Currency(), new Aelia(), new Curcy(), new Price_Based_On_Country(), new Woo_Payments(), new Woocs() );

			/**
			 * Currency switcher adapters, tried in order; the first active one is used.
			 *
			 * @param Adapter[] $adapters Adapters (XTFW\Currency\Adapter instances).
			 */
			$adapters       = apply_filters( 'xtfw_currency_adapters', $defaults );
			$this->adapters = array_values( array_filter( is_array( $adapters ) ? $adapters : $defaults, array( __CLASS__, 'is_adapter' ) ) );
		}

		return $this->adapters;
	}

	/**
	 * The active switcher's adapter, or null. Resolved once per request after plugins are loaded.
	 *
	 * @return Adapter|null
	 */
	public function adapter() {

		if ( false !== $this->adapter ) {
			return $this->adapter;
		}

		$found = null;

		foreach ( $this->adapters() as $adapter ) {
			if ( $adapter->is_active() ) {
				$found = $adapter;
				break;
			}
		}

		if ( ! function_exists( 'did_action' ) || did_action( 'plugins_loaded' ) ) {
			$this->adapter = $found;
		}

		return $found;
	}

	/**
	 * Forget the resolved adapter (another switcher was loaded, tests).
	 *
	 * @return void
	 */
	public function refresh() {
		$this->adapter = false;
	}

	// ----- Currencies and conversion. -----

	/**
	 * The store's base currency: the switcher's when it has one, else WooCommerce's option (not
	 * get_woocommerce_currency(), which switchers change to the visitor's). Filter `xtfw_currency_base`.
	 *
	 * @return string
	 */
	public function base() {

		$adapter = $this->adapter();
		$base    = $adapter ? $adapter->base() : null;

		if ( null === $base ) {
			$base = Adapter::code( get_option( 'woocommerce_currency', '' ) );
		}

		if ( null === $base && function_exists( 'get_woocommerce_currency' ) ) {
			$base = Adapter::code( get_woocommerce_currency() );
		}

		/**
		 * Base currency.
		 *
		 * @param string $base Currency code.
		 */
		$filtered = Adapter::code( apply_filters( 'xtfw_currency_base', null === $base ? 'USD' : $base ) );

		return null === $filtered ? 'USD' : $filtered;
	}

	/**
	 * The visitor's currency (the base without a switcher). Filter `xtfw_currency_current`.
	 *
	 * @return string
	 */
	public function current() {

		$adapter = $this->adapter();
		$current = $adapter ? $adapter->current() : null;
		$base    = $this->base();

		/**
		 * The visitor's currency.
		 *
		 * @param string       $current Currency code.
		 * @param string       $base    Base currency.
		 * @param Adapter|null $adapter Active switcher adapter.
		 */
		$filtered = Adapter::code( apply_filters( 'xtfw_currency_current', null === $current ? $base : $current, $base, $adapter ) );

		return null === $filtered ? $base : $filtered;
	}

	/**
	 * The currency of WooCommerce's own amounts on this request (product getters, cart and Store API
	 * totals): the adapter's answer, else the visitor's. Filter `xtfw_currency_catalog`.
	 *
	 * @return string
	 */
	public function catalog_currency() {

		$adapter = $this->adapter();
		$catalog = $adapter ? $adapter->catalog_currency() : null;
		$current = $this->current();

		/**
		 * The currency WooCommerce's product getters and cart totals answer in.
		 *
		 * @param string       $catalog Currency code.
		 * @param string       $current The visitor's currency.
		 * @param Adapter|null $adapter Active switcher adapter.
		 */
		$filtered = Adapter::code( apply_filters( 'xtfw_currency_catalog', null === $catalog ? $current : $catalog, $current, $adapter ) );

		return null === $filtered ? $current : $filtered;
	}

	/**
	 * Units of a currency for one unit of the base currency (1 for the base). Filter `xtfw_currency_rate`.
	 *
	 * @param string $currency Currency code.
	 * @return float|null Null when unknown.
	 */
	public function rate( $currency ) {

		$currency = Adapter::code( $currency );
		$base     = $this->base();

		if ( null === $currency ) {
			return null;
		}

		$adapter = $this->adapter();
		$rate    = $currency === $base ? 1.0 : ( $adapter ? $adapter->rate( $currency ) : null );

		/**
		 * Exchange rate from the base currency.
		 *
		 * @param float|null $rate     Units of `$currency` per base unit, null when unknown.
		 * @param string     $currency Currency.
		 * @param string     $base     Base currency.
		 */
		return Adapter::number( apply_filters( 'xtfw_currency_rate', $rate, $currency, $base ) );
	}

	/**
	 * Convert an amount: base amounts through the switcher's own conversion (its rounding), other pairs
	 * through the switcher or the two rates. Filter `xtfw_currency_convert`.
	 *
	 * @param float       $amount Amount.
	 * @param string|null $to     Target currency (default: the visitor's).
	 * @param string|null $from   Currency of the amount (default: the base).
	 * @return float|null Null when no rate is known.
	 */
	public function convert( $amount, $to = null, $from = null ) {

		$amount = Adapter::amount( $amount );
		$base   = $this->base();
		$to     = null === $to ? $this->current() : Adapter::code( $to );
		$from   = null === $from ? $base : Adapter::code( $from );

		if ( null === $amount || null === $to || null === $from ) {
			return null;
		}

		if ( $to === $from ) {
			return $amount;
		}

		$adapter = $this->adapter();
		$result  = null;

		if ( $adapter && $from === $base ) {
			$result = $adapter->convert( $amount, $to, $base );
		}

		if ( null === $result && $adapter ) {
			$result = $adapter->convert_between( $amount, $from, $to );
		}

		if ( null === $result ) {
			$rate_from = $this->rate( $from );
			$rate_to   = $this->rate( $to );
			$result    = $rate_from && $rate_to ? $amount / $rate_from * $rate_to : null;
		}

		/**
		 * Converted amount.
		 *
		 * @param float|null $result Converted amount, null when unknown.
		 * @param float      $amount Amount.
		 * @param string     $to     Target currency.
		 * @param string     $from   Currency of the amount.
		 */
		return Adapter::amount( apply_filters( 'xtfw_currency_convert', $result, $amount, $to, $from ) );
	}

	/**
	 * Decimals shown for a currency: the switcher's, WooCommerce's for the base, else null (wc_price() decides).
	 *
	 * @param string $currency Currency.
	 * @return int|null
	 */
	public function decimals( $currency ) {

		$adapter  = $this->adapter();
		$decimals = $adapter ? $adapter->decimals( $currency ) : null;

		if ( null === $decimals && $currency === $this->base() && function_exists( 'wc_get_price_decimals' ) ) {
			$decimals = (int) wc_get_price_decimals();
		}

		return null === $decimals ? null : max( 0, (int) $decimals );
	}

	// ----- Formatting. -----

	/**
	 * Format an amount in a currency.
	 *
	 * @param float  $amount   Amount.
	 * @param string $currency Currency code.
	 * @param array  $args     wc_price() arguments (decimals, ex_tax_label, …) and `format`: html (default) | text.
	 * @return string
	 */
	public function format( $amount, $currency, array $args = array() ) {

		$format = isset( $args['format'] ) ? $args['format'] : 'html';
		unset( $args['format'] );

		$decimals = $this->decimals( $currency );
		$args     = array_merge( array( 'currency' => $currency ), null === $decimals ? array() : array( 'decimals' => $decimals ), $args );

		if ( function_exists( 'wc_price' ) ) {
			$adapter = $this->adapter();
			$call    = function () use ( $amount, $args ) {
				return (string) wc_price( (float) $amount, $args );
			};
			$html    = $adapter ? $adapter->format_scope( $currency, $call ) : $call();
		} else {
			$html = number_format( (float) $amount, null === $decimals ? 2 : $decimals ) . ' ' . $currency;
		}

		return 'text' === $format ? trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) ) : $html;
	}

	/**
	 * A stored base-currency amount (or a product's price) in the visitor's currency.
	 *
	 * @param float|object $amount Amount, or a WC_Product (its unfiltered price).
	 * @param array        $args   `from` (currency of the amount, default base), `to` (default the visitor's),
	 *                             `convert` (default true), `format` html|text|amount, plus wc_price() arguments.
	 * @return string|float|null HTML or text; for `format => amount` the number (null when it cannot convert).
	 */
	public function price( $amount, array $args = array() ) {

		$args = array_merge(
			array(
				'from'    => null,
				'to'      => null,
				'convert' => true,
				'format'  => 'html',
			),
			$args
		);

		list( $amount, $from ) = $this->amount_of( $amount, $args['from'] );

		$to    = $args['convert'] ? ( null === $args['to'] ? $this->current() : Adapter::code( $args['to'] ) ) : $from;
		$value = null === $to ? null : $this->convert( $amount, $to, $from );

		if ( 'amount' === $args['format'] ) {
			return $value;
		}

		if ( null === $value ) {
			$value = $amount;
			$to    = $from;
		}

		$format = $args['format'];
		unset( $args['from'], $args['to'], $args['convert'], $args['format'] );

		return $this->format( $value, $to, array_merge( $args, array( 'format' => $format ) ) );
	}

	/**
	 * Amount and currency of a price argument: a number in `$currency` (default base), or a product's
	 * unfiltered (base) price.
	 *
	 * @param float|object $amount   Amount or product.
	 * @param string|null  $currency Currency of a number.
	 * @return array{0:float,1:string}
	 */
	protected function amount_of( $amount, $currency ) {

		if ( is_object( $amount ) && method_exists( $amount, 'get_price' ) ) {
			// 'edit' skips the `woocommerce_product_get_price` filters switchers convert with: the base price.
			return array( (float) $amount->get_price( 'edit' ), $this->base() );
		}

		$code = null === $currency ? null : Adapter::code( $currency );

		return array( (float) Adapter::amount( $amount ), null === $code ? $this->base() : $code );
	}

	// ----- Snapshots. -----

	/**
	 * Snapshot a price as the visitor sees it: `{ amount, currency, base_amount?, at }` (`base_amount` only
	 * when the currency is not the base). Store it with what you save (wishlist items, quotes, alerts) and
	 * show it with from_snapshot(). Filter `xtfw_price_snapshot`.
	 *
	 * @param float|object $amount Amount (in the base currency unless `currency` says), or a WC_Product.
	 * @param array        $args   `currency` (of the amount, default base), `convert` (into the visitor's
	 *                             currency, default true), `at` (timestamp, default now).
	 * @return array{amount:float,currency:string,base_amount?:float,at:int}
	 */
	public function snapshot( $amount, array $args = array() ) {

		$args = array_merge(
			array(
				'currency' => null,
				'convert'  => true,
				'at'       => null,
			),
			$args
		);

		list( $amount, $from ) = $this->amount_of( $amount, $args['currency'] );

		$base  = $this->base();
		$to    = $args['convert'] ? $this->current() : $from;
		$value = $to === $from ? $amount : $this->convert( $amount, $to, $from );

		if ( null === $value ) {
			$to    = $from;
			$value = $amount;
		}

		$snapshot = array(
			'amount'   => $this->round( $value, $to, $to !== $from ),
			'currency' => $to,
		);

		if ( $to !== $base ) {
			$base_amount = $from === $base ? $amount : $this->convert( $amount, $base, $from );
			if ( null !== $base_amount ) {
				$snapshot['base_amount'] = $this->round( $base_amount, $base, $from !== $base );
			}
		}

		$snapshot['at'] = null === $args['at'] ? time() : (int) $args['at'];

		/**
		 * A price snapshot.
		 *
		 * @param array $snapshot `{ amount, currency, base_amount?, at }`.
		 * @param float $amount   Amount given.
		 * @param string $from    Its currency.
		 */
		$filtered = self::normalize_snapshot( apply_filters( 'xtfw_price_snapshot', $snapshot, $amount, $from ) );

		return null === $filtered ? $snapshot : $filtered;
	}

	/**
	 * Round a converted amount to its currency's decimals (amounts that were not converted stay as given).
	 *
	 * @param float  $amount    Amount.
	 * @param string $currency  Currency.
	 * @param bool   $converted Was it converted.
	 * @return float
	 */
	protected function round( $amount, $currency, $converted ) {

		if ( ! $converted ) {
			return (float) $amount;
		}

		$decimals = $this->decimals( $currency );

		return round( (float) $amount, null === $decimals ? 4 : $decimals );
	}

	/**
	 * A valid snapshot (array or decoded JSON object) or null.
	 *
	 * @param mixed $snapshot Snapshot.
	 * @return array|null
	 */
	public static function normalize_snapshot( $snapshot ) {

		if ( is_string( $snapshot ) ) {
			$snapshot = json_decode( $snapshot, true );
		}

		if ( is_object( $snapshot ) ) {
			$snapshot = get_object_vars( $snapshot );
		}

		if ( ! is_array( $snapshot ) || ! isset( $snapshot['amount'], $snapshot['currency'] ) ) {
			return null;
		}

		$amount   = Adapter::amount( $snapshot['amount'] );
		$currency = Adapter::code( $snapshot['currency'] );

		if ( null === $amount || null === $currency ) {
			return null;
		}

		$out = array(
			'amount'   => $amount,
			'currency' => $currency,
		);

		if ( isset( $snapshot['base_amount'] ) && null !== Adapter::amount( $snapshot['base_amount'] ) ) {
			$out['base_amount'] = Adapter::amount( $snapshot['base_amount'] );
		}

		$out['at'] = isset( $snapshot['at'] ) && is_numeric( $snapshot['at'] ) ? (int) $snapshot['at'] : 0;

		return $out;
	}

	/**
	 * A snapshot's amount in a currency: as taken when the currency matches, `base_amount` for the base,
	 * else converted (from `base_amount` with the switcher's rules, or between the two rates).
	 *
	 * @param mixed       $snapshot Snapshot.
	 * @param string|null $currency Currency (default: the visitor's).
	 * @return float|null Null when the snapshot is invalid or no rate is known.
	 */
	public function snapshot_amount( $snapshot, $currency = null ) {

		$snapshot = self::normalize_snapshot( $snapshot );
		$to       = null === $currency ? $this->current() : Adapter::code( $currency );

		if ( null === $snapshot || null === $to ) {
			return null;
		}

		if ( $snapshot['currency'] === $to ) {
			return $snapshot['amount'];
		}

		$base = $this->base();

		if ( isset( $snapshot['base_amount'] ) ) {
			if ( $to === $base ) {
				return $snapshot['base_amount'];
			}
			$converted = $this->convert( $snapshot['base_amount'], $to, $base );
			if ( null !== $converted ) {
				return $converted;
			}
		}

		return $this->convert( $snapshot['amount'], $to, $snapshot['currency'] );
	}

	/**
	 * Show a snapshot: in the visitor's currency when it differs and a rate is known, otherwise in the
	 * currency it was taken in.
	 *
	 * @param mixed $snapshot Snapshot.
	 * @param array $args     `to` (default the visitor's), `convert` (default true), `format` html|text, wc_price() arguments.
	 * @return string '' for an invalid snapshot.
	 */
	public function from_snapshot( $snapshot, array $args = array() ) {

		$snapshot = self::normalize_snapshot( $snapshot );

		if ( null === $snapshot ) {
			return '';
		}

		$args = array_merge(
			array(
				'to'      => null,
				'convert' => true,
			),
			$args
		);

		$to    = null === $args['to'] ? $this->current() : Adapter::code( $args['to'] );
		$value = $args['convert'] && null !== $to ? $this->snapshot_amount( $snapshot, $to ) : null;

		unset( $args['to'], $args['convert'] );

		if ( null === $value ) {
			return $this->format( $snapshot['amount'], $snapshot['currency'], $args );
		}

		return $this->format( $value, $to, $args );
	}
}
