<?php
/**
 * Token bridge between plugin design tokens and theme.json presets.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Blocks;

use XTFW\Settings\Css;
use XTFW\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps a plugin's design tokens to the theme's presets (docs/framework-3.md 7.3), so plugins follow
 * the store's style and fall back to the XT plugin skin where the theme has no matching preset:
 *
 *     Tokens::css( array( '--xt-wishlist-color' => 'primary', '--xt-wishlist-radius' => 'radius' ) );
 *     // :root{--xt-wishlist-color:var(--wp--preset--color--primary,var(--wp--preset--color--contrast,#263646));
 *     //        --xt-wishlist-radius:var(--wp--custom--radius--md,6px)}
 *
 * A token value is one of:
 * - a skin key (`primary`, `text`, `border`, `badge`, `success`, `surface`, `radius`,
 *   `control-height`, `transition`): the theme references of that key, then the skin value;
 * - `preset:<type>|<slug>`: `var(--wp--preset--<type>--<slug>, <fallback>)`, where the fallback is
 *   the colour of that slug in the theme palette (Schema::theme_palette()), else the rest of the
 *   skin chain the preset belongs to, else none;
 * - `custom:<path>`: `var(--wp--custom--<path>)` (Vitrine's custom tokens, for example `custom:radius--md`);
 * - a list of the above, tried in order (`array( 'preset:color|accent', 'badge' )`);
 * - anything else is used as is (`#fff`, `12px`).
 */
class Tokens {

	/**
	 * The XT plugin skin (DESIGN.md): theme references tried in order, then the skin value.
	 * `color|slug` is a theme.json preset, `custom|path` a theme.json custom value.
	 */
	const SKIN = array(
		'primary'        => array( array( 'color|primary', 'color|contrast' ), '#263646' ),
		'text'           => array( array( 'color|muted', 'color|contrast' ), '#5b6672' ),
		'border'         => array( array( 'color|border' ), '#eaeaea' ),
		'badge'          => array( array( 'color|sale' ), '#c4352a' ),
		'success'        => array( array( 'color|success' ), '#4b9b12' ),
		'surface'        => array( array( 'color|base' ), '#ffffff' ),
		'radius'         => array( array( 'custom|radius--md' ), '6px' ),
		'control-height' => array( array( 'custom|control-height' ), '44px' ),
		'transition'     => array( array( 'custom|transition' ), '0.2s cubic-bezier(0.16, 1, 0.3, 1)' ),
	);

	/**
	 * Theme palette (slug => colour), read once per request.
	 *
	 * @var array<string,string>|null
	 */
	protected static $palette;

	/**
	 * The skin, filterable (`xtfw_tokens_skin`).
	 *
	 * @return array<string,array{0:string[],1:string}>
	 */
	public static function skin() {
		return function_exists( 'apply_filters' ) ? (array) apply_filters( 'xtfw_tokens_skin', self::SKIN ) : self::SKIN;
	}

	/**
	 * The theme palette by slug, in the same order and with the same origins as the admin swatches.
	 *
	 * @return array<string,string>
	 */
	public static function palette() {

		if ( null === self::$palette ) {
			self::$palette = array();
			foreach ( Schema::theme_palette() as $entry ) {
				self::$palette[ $entry['slug'] ] = $entry['color'];
			}
		}

		return self::$palette;
	}

	/**
	 * Forget the cached palette (tests, theme switches within a request).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$palette = null;
	}

	/**
	 * Custom properties for a set of plugin tokens.
	 *
	 * @param array  $tokens   Property name (with or without the leading `--`) => token value.
	 * @param string $selector Selector the properties are set on.
	 * @return string CSS, empty when there is nothing to print.
	 */
	public static function css( array $tokens, $selector = ':root' ) {

		$declarations = array();

		foreach ( $tokens as $name => $spec ) {

			$name  = '--' . ltrim( (string) $name, '-' );
			$value = self::value( $spec );

			if ( null === $value || ! preg_match( '/^--[A-Za-z0-9_-]+$/', $name ) ) {
				continue;
			}

			$declarations[] = $name . ':' . $value;
		}

		if ( ! $declarations ) {
			return '';
		}

		return str_replace( array( '{', '}', '<', '>' ), '', (string) $selector ) . '{' . implode( ';', $declarations ) . '}';
	}

	/**
	 * CSS value of one token.
	 *
	 * @param mixed $spec Token value (see the class description).
	 * @return string|null
	 */
	public static function value( $spec ) {

		$list     = is_array( $spec ) ? array_values( $spec ) : array( $spec );
		$fallback = null;

		for ( $i = count( $list ) - 1; $i >= 0; $i-- ) {
			$fallback = self::reference( $list[ $i ], $fallback );
		}

		return $fallback;
	}

	/**
	 * One reference, falling back to an already built value.
	 *
	 * @param mixed       $ref      Reference.
	 * @param string|null $fallback Fallback value.
	 * @return string|null
	 */
	protected static function reference( $ref, $fallback ) {

		if ( ! is_string( $ref ) ) {
			return is_int( $ref ) || is_float( $ref ) ? (string) $ref : $fallback;
		}

		$skin = self::skin();

		if ( isset( $skin[ $ref ] ) ) {
			return self::chain( $skin[ $ref ][0], $skin[ $ref ][1] );
		}

		if ( preg_match( '/^preset:([a-z][a-z0-9-]*)\|([A-Za-z0-9_-]+)$/', $ref, $match ) ) {
			return self::preset( $match[1], $match[2], $fallback );
		}

		if ( preg_match( '/^custom:([A-Za-z0-9_-]+)$/', $ref, $match ) ) {
			return self::wrap( '--wp--custom--' . $match[1], $fallback );
		}

		return Css::format( $ref );
	}

	/**
	 * A theme preset as a custom property with a fallback.
	 *
	 * @param string      $type     Preset type (color, font-size, spacing, …).
	 * @param string      $slug     Preset slug.
	 * @param string|null $fallback Explicit fallback; null picks the palette colour or the skin.
	 * @return string
	 */
	public static function preset( $type, $slug, $fallback = null ) {

		$slug = self::slug( $slug );

		if ( null === $fallback ) {
			$fallback = self::preset_fallback( $type, $slug );
		}

		return self::wrap( self::preset_property( $type, $slug ), $fallback );
	}

	/**
	 * Custom property name of a preset (`--wp--preset--color--primary`).
	 *
	 * @param string $type Preset type.
	 * @param string $slug Preset slug (camelCase and other separators become kebab-case, as in WordPress).
	 * @return string
	 */
	public static function preset_property( $type, $slug ) {
		return '--wp--preset--' . $type . '--' . self::slug( $slug );
	}

	/**
	 * Resolve `preset:<type>|<slug>` references (also inside arrays) to presets with fallbacks.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function resolve_presets( $value ) {

		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'resolve_presets' ), $value );
		}

		if ( is_string( $value ) && preg_match( '/^preset:([a-z][a-z0-9-]*)\|([A-Za-z0-9_-]+)$/', $value, $match ) ) {
			return self::preset( $match[1], $match[2] );
		}

		return $value;
	}

	/**
	 * Fallback of a preset: its palette colour, else the rest of the skin chain it belongs to.
	 *
	 * @param string $type Preset type.
	 * @param string $slug Slug.
	 * @return string|null
	 */
	protected static function preset_fallback( $type, $slug ) {

		$palette = self::palette();

		if ( 'color' === $type && isset( $palette[ $slug ] ) ) {
			return Css::format( $palette[ $slug ] );
		}

		foreach ( self::skin() as $item ) {
			$position = array_search( $type . '|' . $slug, $item[0], true );
			if ( false !== $position ) {
				return self::chain( array_slice( $item[0], $position + 1 ), $item[1] );
			}
		}

		return null;
	}

	/**
	 * Nested references ending in a literal.
	 *
	 * @param string[] $refs    `color|slug` or `custom|path` references.
	 * @param string   $literal Last fallback.
	 * @return string
	 */
	protected static function chain( array $refs, $literal ) {

		$value = Css::format( $literal );

		foreach ( array_reverse( $refs ) as $ref ) {
			list( $kind, $name ) = array_pad( explode( '|', (string) $ref, 2 ), 2, '' );
			if ( 'custom' === $kind ) {
				$value = self::wrap( '--wp--custom--' . $name, $value );
			} else {
				$palette = 'color' === $kind ? self::palette() : array();
				$value   = self::wrap( self::preset_property( $kind, $name ), isset( $palette[ $name ] ) ? Css::format( $palette[ $name ] ) : $value );
			}
		}

		return $value;
	}

	/**
	 * `var(name)` or `var(name,fallback)`.
	 *
	 * @param string      $property Custom property.
	 * @param string|null $fallback Fallback.
	 * @return string
	 */
	protected static function wrap( $property, $fallback ) {
		return 'var(' . $property . ( null === $fallback || '' === $fallback ? '' : ',' . $fallback ) . ')';
	}

	/**
	 * Preset slug as WordPress writes it in custom property names.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	protected static function slug( $slug ) {
		$slug = strtolower( trim( preg_replace( '/([a-z])([A-Z0-9])|[^A-Za-z0-9]+/', '$1-$2', (string) $slug ), '-' ) );
		return preg_replace( '/-+/', '-', $slug );
	}
}
