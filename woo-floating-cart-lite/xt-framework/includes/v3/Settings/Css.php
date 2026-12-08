<?php
/**
 * CSS custom properties from settings.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

use XTFW\Blocks\Tokens;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compiles fields with a `css` declaration into CSS custom properties, with one media query per
 * breakpoint for responsive fields (tablet max-width 1024px, phone max-width 600px), and prints them
 * as an inline style on the front end (handle `xtfw-{slug}-vars`).
 *
 * `preset:<type>|<slug>` values resolve through XTFW\Blocks\Tokens to
 * `var(--wp--preset--<type>--<slug>, <fallback>)`: the palette colour of that slug, else the XT
 * skin (so a theme without the preset still gets a sensible colour).
 *
 * Native storage caches the compiled CSS in `{option base}_xtfw_css` (keyed by schema, plugin and
 * framework versions, licence, active theme and a hash of the stored option; dropped whenever
 * settings are written). Storage-compatible plugins, preview drafts and filtered CSS fields compile
 * per request (see cacheable()).
 */
class Css {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Style handle.
	 *
	 * @return string
	 */
	public function handle() {
		return 'xtfw-' . $this->store->schema()->plugin()->slug() . '-vars';
	}

	/**
	 * Variables for every device: device => var => value.
	 *
	 * @return array<string,array<string,array{selector:string,value:string}>>
	 */
	public function variables() {

		$out = array(
			'desktop' => array(),
			'tablet'  => array(),
			'phone'   => array(),
		);

		foreach ( $this->store->schema()->css_fields() as $id => $field ) {

			$css = $field['css'];

			// Preset references become theme presets with a fallback (palette colour or XT skin).
			if ( $field['responsive'] ) {
				$values = Responsive::expand( Tokens::resolve_presets( $this->store->get( $id, 'all' ) ) );
			} else {
				// A tablet or mobile variant field (`x_tablet`, `x_mobile`) writes its own device: before, every
				// variant landed in the desktop rule and the last one (mobile) won on every screen.
				$values = array( self::device_of_screen( isset( $field['screen'] ) ? $field['screen'] : '' ) => Tokens::resolve_presets( $this->store->get( $id ) ) );
			}

			$previous = null;

			foreach ( $values as $device => $value ) {

				$formatted = self::format( $value, $css['unit'], isset( $css['pattern'] ) ? $css['pattern'] : '' );

				if ( null === $formatted ) {
					continue;
				}

				// A device equal to the larger one inherits it through the cascade.
				if ( 'desktop' !== $device && $formatted === $previous ) {
					continue;
				}

				$previous = $formatted;

				$out[ $device ][ $css['var'] ] = array(
					'selector' => $css['selector'],
					'value'    => $formatted,
				);
			}
		}

		return $out;
	}

	/**
	 * The device a field's `screen` writes: mobile → phone, tablet → tablet, anything else desktop.
	 *
	 * @param string $screen Field screen.
	 *
	 * @return string
	 */
	public static function device_of_screen( $screen ) {
		$screen = strtolower( (string) $screen );
		if ( 'mobile' === $screen || 'phone' === $screen ) {
			return 'phone';
		}
		return 'tablet' === $screen ? 'tablet' : 'desktop';
	}

	/**
	 * Format a value for a custom property.
	 *
	 * Mirrored by the preview bridge (packages/preview/src/vars.ts `format()`): change both together.
	 *
	 * @param mixed  $value   Value.
	 * @param string $unit    Unit appended to numbers.
	 * @param string $pattern Template with `$` for the value (`$px`, `calc($ * 0.8)`); replaces the unit.
	 * @return string|null Null when the value has no CSS form (empty, arrays, objects).
	 */
	public static function format( $value, $unit = '', $pattern = '' ) {

		if ( '' !== (string) $pattern && false !== strpos( (string) $pattern, '$' ) ) {
			$inner = self::format( $value );
			return null === $inner ? null : str_replace( '$', $inner, (string) $pattern );
		}

		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		$unit = preg_match( '/^[a-z%]{0,4}$/i', (string) $unit ) ? (string) $unit : '';

		if ( is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) ) {
			return $value . $unit;
		}

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );

		if ( '' === $value ) {
			return null;
		}

		if ( is_numeric( $value ) ) {
			return $value . $unit;
		}

		// Whitelist: colours, lengths, keywords and a few functions. Anything else (quotes, comments,
		// url(), escapes, ; { } < >) is not printed at all rather than cleaned.
		if ( ! preg_match( '/^[A-Za-z0-9#%.,()\s+\-_]+$/', $value ) ) {
			return null;
		}

		if ( preg_match_all( '/([A-Za-z-]+)\s*\(/', $value, $functions ) ) {
			$allowed = array( 'var', 'calc', 'rgb', 'rgba', 'hsl', 'hsla', 'clamp', 'min', 'max', 'color-mix' );
			foreach ( $functions[1] as $function ) {
				if ( ! in_array( strtolower( $function ), $allowed, true ) ) {
					return null;
				}
			}
		}

		return $value;
	}

	/**
	 * Compile the CSS.
	 *
	 * @return string
	 */
	public function compile() {

		$variables = $this->variables();
		$css       = self::blocks( $variables['desktop'] );

		foreach ( array( 'tablet', 'phone' ) as $device ) {
			$block = self::blocks( $variables[ $device ] );
			if ( '' !== $block ) {
				$css .= '@media (max-width: ' . Responsive::BREAKPOINTS[ $device ] . 'px){' . $block . '}';
			}
		}

		return $css;
	}

	/**
	 * Rules grouped by selector.
	 *
	 * @param array $variables var => { selector, value }.
	 * @return string
	 */
	protected static function blocks( array $variables ) {

		$selectors = array();

		foreach ( $variables as $var => $item ) {
			$selectors[ $item['selector'] ][] = $var . ':' . $item['value'];
		}

		$css = '';

		foreach ( $selectors as $selector => $declarations ) {
			$css .= str_replace( array( '{', '}', '<', '>' ), '', $selector ) . '{' . implode( ';', $declarations ) . '}';
		}

		return $css;
	}

	/**
	 * Compiled CSS, from the cache unless a preview draft is active.
	 *
	 * @return string
	 */
	public function css() {

		if ( ! $this->cacheable() ) {
			return $this->compile();
		}

		$schema = $this->store->schema();
		$option = $schema->option_base() . '_xtfw_css';
		$theme  = function_exists( 'get_stylesheet' ) ? get_stylesheet() : '';
		$stored = get_option( $schema->storage()['option'], array() );
		$key    = md5( wp_json_encode( array( $schema->version(), $schema->plugin()->version(), $this->store->gate()->is_pro(), defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '', $theme, md5( serialize( $stored ) ) ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Hash of the stored option only.
		$cache  = get_option( $option, array() );

		if ( is_array( $cache ) && isset( $cache['key'], $cache['css'] ) && $cache['key'] === $key ) {
			return (string) $cache['css'];
		}

		$css = $this->compile();

		update_option(
			$option,
			array(
				'key' => $key,
				'css' => $css,
			),
			true
		);

		return $css;
	}

	/**
	 * Can the compiled CSS be cached: native storage only (the cache key hashes the stored option),
	 * no preview draft, and no `{prefix}_option_{id}` filter on a CSS field (filters may change per request).
	 * Storage-compatible plugins compile every request, like their 2.x CSS (design doc 9.3).
	 *
	 * @return bool
	 */
	public function cacheable() {

		if ( $this->store->has_draft() || $this->store->is_compat() ) {
			return false;
		}

		$prefix = $this->store->schema()->plugin()->prefix();

		foreach ( array_keys( $this->store->schema()->css_fields() ) as $id ) {
			if ( has_filter( $prefix . '_option_' . $id ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Print the variables on the front end (wp_enqueue_scripts).
	 *
	 * @return void
	 */
	public function enqueue() {

		// Storage-compatible plugins print the same custom properties from their 2.x CSS (Xirki
		// `output`, settings CSS): the declarations only drive the live preview and the audit.
		if ( ! $this->store->schema()->css_fields() || $this->store->is_compat() ) {
			return;
		}

		$css = $this->css();

		if ( '' === $css ) {
			return;
		}

		$handle = $this->handle();

		wp_register_style( $handle, false, array(), defined( 'XTFW_VERSION' ) ? XTFW_VERSION : false );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, $css );
	}
}
