<?php
/**
 * Shared swatch component (3.0.0.45).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One swatch look for every XT plugin, with no plugin depending on another.
 *
 * Usage:
 *
 *     echo '<fieldset class="' . esc_attr( Swatch::group_class( $profile ) ) . '">';
 *     echo '<label class="xtfw-swatch-option"><input class="xtfw-swatch-input" type="radio" …>';
 *     echo Swatch::render( 'color', array( 'color' => '#c8a24a', 'name' => 'Gold foil' ) );
 *     echo '</label></fieldset>';
 *
 * The look comes from `--xtfw-swatch-*` tokens on :root (swatches.css holds the defaults). The
 * plugin that leads publishes its settings through the `xtfw_swatch_profile` filter (XT Variation
 * Swatches when active); every other plugin reads Swatch::profile( $own ) and follows it when a
 * leader answered, else uses its own settings. Only framework code is ever called.
 */
class Swatch {

	const STYLE = 'xtfw-swatches';

	/**
	 * Shapes → radius.
	 *
	 * @var array<string,string>
	 */
	const SHAPES = array(
		'circle'  => '50%',
		'round'   => '50%',
		'rounded' => '8px',
		'square'  => '0',
	);

	/**
	 * Profile defaults.
	 *
	 * @var array<string,mixed>
	 */
	const DEFAULTS = array(
		'source'          => '',      // Plugin slug that leads ('' = nobody, the caller's own settings).
		'settings_url'    => '',      // Where the leader's swatch settings live (for "Following …").
		'shape'           => 'circle',
		'size'            => 36,      // px.
		'border_width'    => 1,       // px.
		'border_color'    => '',      // '' = skin default.
		'ring_color'      => '',      // '' = skin default (theme contrast colour).
		'ring_width'      => 2,       // px.
		'ring_gap'        => 2,       // px.
		'label_min_width' => 44,     // px.
		'label_height'    => 40,      // px.
		'label_bg'        => '',
		'label_fg'        => '',
		'tooltip'         => true,
		'tooltip_type'    => 'text',  // text | image.
		'disabled'        => 'blur',  // blur | hide | cross.
		'caption'         => false,   // Show the chosen option's name under the row.
		'swap_animation'  => 'fade',  // fade | none (shared gallery, xtfw.gallery).
		'swap_duration'   => 280,     // ms.
	);

	/**
	 * The effective swatch profile.
	 *
	 * The `xtfw_swatch_profile` filter is answered by the plugin that leads (it sets `source`). When
	 * it answered, its profile wins and `following` is true; otherwise `$own` (the caller's own
	 * settings) fills the profile. Unknown keys are dropped, values are clamped.
	 *
	 * @param array $own The caller's own settings, same keys as DEFAULTS.
	 * @return array Profile, plus `following` (bool).
	 */
	public static function profile( array $own = array() ) {
		/**
		 * The leading swatch profile. Return an array with `source` set to lead.
		 *
		 * @param array $profile Empty when nobody leads.
		 */
		$lead = apply_filters( 'xtfw_swatch_profile', array() );
		$lead = is_array( $lead ) ? $lead : array();

		$following = ! empty( $lead['source'] );
		$profile   = self::normalize( $following ? $lead : $own );

		if ( ! $following ) {
			$profile['source'] = '';
		}
		$profile['following'] = $following;

		return $profile;
	}

	/**
	 * Clamp a profile to known keys and safe values.
	 *
	 * @param array $profile Raw.
	 * @return array Clean.
	 */
	public static function normalize( array $profile ) {

		$out = self::DEFAULTS;

		foreach ( $profile as $key => $value ) {
			if ( array_key_exists( $key, $out ) ) {
				$out[ $key ] = $value;
			}
		}

		$out['source']       = sanitize_key( (string) $out['source'] );
		$out['settings_url'] = esc_url_raw( (string) $out['settings_url'] );
		$out['shape']        = isset( self::SHAPES[ $out['shape'] ] ) ? $out['shape'] : 'circle';

		foreach ( array(
			'size'            => array( 16, 120 ),
			'border_width'    => array( 0, 8 ),
			'ring_width'      => array( 0, 8 ),
			'ring_gap'        => array( 0, 12 ),
			'label_min_width' => array( 16, 240 ),
			'label_height'    => array( 16, 120 ),
			'swap_duration'   => array( 0, 2000 ),
		) as $key => $range ) {
			$out[ $key ] = max( $range[0], min( $range[1], (int) $out[ $key ] ) );
		}

		foreach ( array( 'border_color', 'ring_color', 'label_bg', 'label_fg' ) as $key ) {
			$out[ $key ] = self::color( $out[ $key ] );
		}

		$out['tooltip']        = (bool) $out['tooltip'];
		$out['caption']        = (bool) $out['caption'];
		$out['tooltip_type']   = in_array( $out['tooltip_type'], array( 'text', 'image' ), true ) ? $out['tooltip_type'] : 'text';
		$out['disabled']       = in_array( $out['disabled'], array( 'blur', 'hide', 'cross' ), true ) ? $out['disabled'] : 'blur';
		$out['swap_animation'] = 'none' === $out['swap_animation'] ? 'none' : 'fade';

		return $out;
	}

	/**
	 * The `:root` token block for a profile (only what differs from the stylesheet's defaults).
	 *
	 * @param array $profile Profile (normalized or raw).
	 * @return string CSS, '' when everything is default.
	 */
	public static function tokens_css( array $profile ) {

		$p    = self::normalize( $profile );
		$d    = self::DEFAULTS;
		$vars = array();

		if ( 'circle' !== $p['shape'] ) {
			$vars['--xtfw-swatch-radius'] = self::SHAPES[ $p['shape'] ];
		}
		$px = array(
			'size'            => '--xtfw-swatch-size',
			'border_width'    => '--xtfw-swatch-border',
			'ring_width'      => '--xtfw-swatch-ring-w',
			'ring_gap'        => '--xtfw-swatch-ring-gap',
			'label_min_width' => '--xtfw-swatch-label-minw',
			'label_height'    => '--xtfw-swatch-label-h',
		);
		foreach ( $px as $key => $var ) {
			if ( $p[ $key ] !== $d[ $key ] ) {
				$vars[ $var ] = $p[ $key ] . 'px';
			}
		}
		$colors = array(
			'border_color' => '--xtfw-swatch-border-c',
			'ring_color'   => '--xtfw-swatch-ring',
			'label_bg'     => '--xtfw-swatch-label-bg',
			'label_fg'     => '--xtfw-swatch-label-fg',
		);
		foreach ( $colors as $key => $var ) {
			if ( '' !== $p[ $key ] ) {
				$vars[ $var ] = $p[ $key ];
			}
		}

		if ( empty( $vars ) ) {
			return '';
		}

		$css = '';
		foreach ( $vars as $var => $value ) {
			$css .= $var . ':' . $value . ';';
		}

		return ':root{' . $css . '}';
	}

	/**
	 * Classes for the element that holds a row of swatches (fieldset or list).
	 *
	 * @param array $profile Profile.
	 * @return string Classes.
	 */
	public static function group_class( array $profile = array() ) {

		$p       = self::normalize( $profile );
		$classes = array( 'xtfw-swatches', 'xtfw-swatches--disabled-' . $p['disabled'] );

		if ( $p['tooltip'] ) {
			$classes[] = 'xtfw-swatches--tips';
		}
		if ( $p['caption'] ) {
			$classes[] = 'xtfw-swatches--caption';
		}

		return implode( ' ', $classes );
	}

	/**
	 * One swatch (the drawn part). Put it right after a `.xtfw-swatch-input` radio or checkbox,
	 * both inside a `label.xtfw-swatch-option`; the input carries the state and the keyboard.
	 *
	 * Arguments (all optional):
	 * - name: option name, visible for label swatches, visually hidden otherwise; the tooltip text.
	 * - color, color2: CSS colours (color swatches; color2 draws a diagonal split).
	 * - image or image_id: image URL or attachment id (image swatches).
	 * - tooltip: tooltip text, default name; '' for none. tip_image: tooltip image URL.
	 * - selected, disabled, unavailable: state classes (is-*), when no native input drives them.
	 * - class: extra classes. attrs: extra data-* and aria-* attributes (name => value).
	 *
	 * @param string $type color | image | label.
	 * @param array  $args Arguments, listed above.
	 * @return string HTML.
	 */
	public static function render( $type, array $args = array() ) {

		$type = in_array( $type, array( 'color', 'image', 'label' ), true ) ? $type : 'label';
		$args = array_merge(
			array(
				'name'        => '',
				'color'       => '',
				'color2'      => '',
				'image'       => '',
				'image_id'    => 0,
				'tooltip'     => null,
				'tip_image'   => '',
				'selected'    => false,
				'disabled'    => false,
				'unavailable' => false,
				'class'       => '',
				'attrs'       => array(),
			),
			$args
		);

		$name    = (string) $args['name'];
		$classes = array( 'xtfw-swatch', 'xtfw-swatch--' . $type );
		$style   = array();

		if ( 'color' === $type ) {
			$color = self::color( $args['color'] );
			if ( '' !== $color ) {
				$style[] = '--xtfw-swatch-c:' . $color;
			}
			$color2 = self::color( $args['color2'] );
			if ( '' !== $color2 ) {
				$style[]   = '--xtfw-swatch-c2:' . $color2;
				$classes[] = 'has-c2';
			}
		}

		$image = (string) $args['image'];
		if ( '' === $image && $args['image_id'] && function_exists( 'wp_get_attachment_image_url' ) ) {
			$image = (string) wp_get_attachment_image_url( (int) $args['image_id'], 'thumbnail' );
		}
		if ( 'image' === $type && '' !== $image ) {
			$style[] = '--xtfw-swatch-img:url("' . esc_url( $image ) . '")';
		}

		$tooltip = null === $args['tooltip'] ? $name : (string) $args['tooltip'];
		$tip_img = '' !== (string) $args['tip_image'] ? (string) $args['tip_image'] : '';
		if ( '' !== $tip_img ) {
			$style[]   = '--xtfw-swatch-tip-img:url("' . esc_url( $tip_img ) . '")';
			$classes[] = 'has-tip-img';
		}

		foreach ( array( 'selected', 'disabled', 'unavailable' ) as $state ) {
			if ( ! empty( $args[ $state ] ) ) {
				$classes[] = 'is-' . $state;
			}
		}
		foreach ( preg_split( '/\s+/', (string) $args['class'] ) as $extra ) {
			$extra = sanitize_html_class( $extra );
			if ( '' !== $extra ) {
				$classes[] = $extra;
			}
		}

		$html = '<span class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '"';

		if ( $style ) {
			$html .= ' style="' . esc_attr( implode( ';', $style ) ) . '"';
		}
		if ( '' !== $tooltip && 'label' !== $type ) {
			$html .= ' data-xtfw-tip="' . esc_attr( $tooltip ) . '"';
		} elseif ( '' !== $tip_img ) {
			$html .= ' data-xtfw-tip="' . esc_attr( $tooltip ) . '"';
		}
		foreach ( (array) $args['attrs'] as $attr => $value ) {
			$attr = strtolower( (string) $attr );
			if ( preg_match( '/^(data|aria)-[a-z0-9_-]+$/', $attr ) ) {
				$html .= ' ' . $attr . '="' . esc_attr( (string) $value ) . '"';
			}
		}
		$html .= '>';

		if ( 'label' === $type ) {
			$html .= '<span class="xtfw-swatch__text">' . esc_html( $name ) . '</span>';
		} elseif ( '' !== $name ) {
			$html .= '<span class="xtfw-swatch__sr">' . esc_html( $name ) . '</span>';
		}

		return $html . '</span>';
	}

	/**
	 * Register and enqueue the swatch stylesheet, with the effective profile's tokens.
	 *
	 * @param array|null $profile Profile (Swatch::profile() result); null = profile().
	 * @return void
	 */
	public static function enqueue( $profile = null ) {

		self::register();
		wp_enqueue_style( self::STYLE );

		$profile = is_array( $profile ) ? $profile : self::profile();
		$tokens  = self::tokens_css( $profile );

		// Once per page: both a leader and a follower may call this.
		static $printed = array();
		if ( '' !== $tokens && empty( $printed[ $tokens ] ) ) {
			$printed[ $tokens ] = true;
			wp_add_inline_style( self::STYLE, $tokens );
		}
	}

	/**
	 * Register the stylesheet (handle `xtfw-swatches`).
	 *
	 * @return void
	 */
	public static function register() {

		if ( wp_style_is( self::STYLE, 'registered' ) ) {
			return;
		}

		$suffix = defined( 'XTFW_SCRIPT_SUFFIX' ) ? XTFW_SCRIPT_SUFFIX : '';

		wp_register_style(
			self::STYLE,
			Assets::url( 'swatches/swatches' . $suffix . '.css' ),
			array(),
			XTFW_VERSION
		);
	}

	/**
	 * A safe CSS colour: hex, rgb()/rgba()/hsl()/hsla(), var(--…) or a keyword; else ''.
	 *
	 * @param mixed $value Raw.
	 * @return string Colour.
	 */
	public static function color( $value ) {

		$value = trim( (string) $value );

		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $value ) ) {
			return strtolower( $value );
		}
		if ( preg_match( '/^(rgba?|hsla?)\(\s*[0-9.,%\s\/deg+-]+\)$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^var\(--[a-z0-9_-]+(,\s*#[0-9a-f]{3,8})?\)$/i', $value ) ) {
			return $value;
		}
		if ( preg_match( '/^[a-z]{3,20}$/i', $value ) ) {
			return strtolower( $value );
		}

		return '';
	}
}
