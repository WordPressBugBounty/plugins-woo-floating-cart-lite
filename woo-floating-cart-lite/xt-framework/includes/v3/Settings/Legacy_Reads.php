<?php
/**
 * Storage-compatible plugins: what their 2.x code reads.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Existing plugins on the schema keep reading their 2.x options directly (Xirki's CSS output,
 * `customizer()->get_option()`, `get_option( 'xt_woopr_*' )`). Two things must reach those reads:
 *
 * - a live preview draft: while a verified preview request runs, the option reads return the
 *   draft's values in the stored shape, so the whole 2.x storefront previews unsaved changes;
 * - theme colours: a `preset:color|<slug>` the app stored reads as `var(--wp--preset--color--<slug>)`,
 *   so 2.x CSS output follows the theme (opt in per option with resolve_presets()).
 *
 * The Store's own reads bypass both (raw()), so the app always sees what is stored.
 */
class Legacy_Reads {

	/**
	 * Depth of Store reads in progress.
	 *
	 * @var int
	 */
	protected static $bypass = 0;

	/**
	 * Options whose preset references are resolved.
	 *
	 * @var array<string,bool>
	 */
	protected static $presets = array();

	/**
	 * Run a read of the stored options without the overlays.
	 *
	 * @param callable $read Read.
	 * @return mixed
	 */
	public static function raw( callable $read ) {

		++self::$bypass;

		try {
			return call_user_func( $read );
		} finally {
			--self::$bypass;
		}
	}

	/**
	 * Is a Store read in progress.
	 *
	 * @return bool
	 */
	public static function bypassed() {
		return self::$bypass > 0;
	}

	/**
	 * Overlay a preview draft on the 2.x option reads for this request.
	 *
	 * @param Store $store Store with an active draft.
	 * @return bool Whether an overlay was added.
	 */
	public static function overlay_draft( Store $store ) {

		if ( ! $store->is_compat() || ! $store->has_draft() ) {
			return false;
		}

		$encoded = $store->encoded_draft();

		if ( ! $encoded ) {
			return false;
		}

		$adapter = $store->adapter();

		if ( 'array' === $adapter->type() && method_exists( $adapter, 'option' ) ) {

			$name    = $adapter->option();
			$overlay = function ( $value ) use ( $encoded ) {
				if ( self::bypassed() ) {
					return $value;
				}
				return array_merge( is_array( $value ) ? $value : array(), $encoded );
			};

			add_filter( 'option_' . $name, $overlay, 5 );
			// A site that never saved the option still previews the draft. `option_` filters don't run on
			// a default, so theme colours are resolved here as resolve_presets() does for a stored value.
			add_filter(
				'default_option_' . $name,
				function ( $value ) use ( $overlay, $name ) {
					$value = $overlay( $value );
					return ! self::bypassed() && is_array( $value ) && isset( self::$presets[ $name ] ) ? self::resolve( $value ) : $value;
				},
				5
			);

			return true;
		}

		if ( 'per-field' === $adapter->type() && method_exists( $adapter, 'prefix' ) ) {

			foreach ( $encoded as $key => $item ) {
				add_filter(
					'pre_option_' . $adapter->prefix() . $key,
					function ( $pre ) use ( $item ) {
						if ( self::bypassed() ) {
							return $pre;
						}
						// `pre_option_` returns before any `option_` filter: theme colours are resolved here.
						if ( is_string( $item ) && 0 === strpos( $item, 'preset:' ) ) {
							return Store::resolve_presets( $item );
						}
						return is_array( $item ) ? self::resolve( $item ) : $item;
					},
					5
				);
			}

			return true;
		}

		return false;
	}

	/**
	 * Resolve `preset:<type>|<slug>` values of a 2.x array option for its 2.x readers (front end and
	 * Customizer). Call once from the plugin's bootstrap, e.g. `Legacy_Reads::resolve_presets( 'xt_wooqv' )`.
	 *
	 * @param string $option Option name.
	 * @return void
	 */
	public static function resolve_presets( $option ) {

		$option = (string) $option;

		if ( '' === $option || isset( self::$presets[ $option ] ) ) {
			return;
		}

		self::$presets[ $option ] = true;

		add_filter(
			'option_' . $option,
			function ( $value ) {
				return self::bypassed() || ! is_array( $value ) ? $value : self::resolve( $value );
			},
			20
		);
	}

	/**
	 * Resolve preset references in a stored array (one level of nesting: typography colours).
	 *
	 * @param array $values Stored values.
	 * @return array
	 */
	public static function resolve( array $values ) {

		foreach ( $values as $key => $value ) {
			if ( is_string( $value ) && 0 === strpos( $value, 'preset:' ) ) {
				$values[ $key ] = Store::resolve_presets( $value );
			} elseif ( is_array( $value ) ) {
				foreach ( $value as $sub => $item ) {
					if ( is_string( $item ) && 0 === strpos( $item, 'preset:' ) ) {
						$values[ $key ][ $sub ] = Store::resolve_presets( $item );
					}
				}
			}
		}

		return $values;
	}

	/**
	 * Forget registrations (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$bypass  = 0;
		self::$presets = array();
	}
}
