<?php
/**
 * QR codes and barcodes.
 *
 * @package XTFW_Framework
 */

namespace XTFW;

use XTFW\Codes\Code128;
use XTFW\Codes\Qr;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * QR codes and Code 128 barcodes as SVG, PNG or plain modules. Made on this server, with no
 * library, no image extension and no outside service.
 *
 * For example:
 *
 *     echo Codes::qr_svg( $url, array( 'label' => __( 'Your code', 'my-plugin' ) ) );
 *     $png = Codes::qr_png( $code, array( 'scale' => 8 ) );   // for an email
 *     $pdf->qr( $code, 20, 20, 40 );                          // XTFW\Pdf, vector
 */
class Codes {

	/**
	 * QR modules.
	 *
	 * @param string $text Text, up to 2,953 bytes.
	 * @param array  $args `ecc` (L, M, Q or H; default M: raised by itself when the size allows, unless `boost` is false),
	 *                     `min_version`, `max_version`, `mask`.
	 * @return array|null `version`, `ecc`, `mask`, `size`, `rows` (strings of 0 and 1, no margin); null when the text is empty or too long.
	 */
	public static function qr( $text, array $args = array() ) {
		return '' === (string) $text ? null : Qr::encode( $text, $args );
	}

	/**
	 * QR code as an SVG element.
	 *
	 * @param string $text Text.
	 * @param array  $args As qr(), and `margin` (modules, default 4: the standard asks for it), `size` (CSS width and height
	 *                     in px; default none, so the stylesheet decides), `dark` (#000000), `light` (#ffffff, '' = none),
	 *                     `label` (text for screen readers; '' hides the code from them), `class`.
	 * @return string '' when it cannot be made.
	 */
	public static function qr_svg( $text, array $args = array() ) {

		$code = self::qr( $text, $args );

		if ( ! $code ) {
			return '';
		}

		$margin = isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 4;
		$path   = '';

		foreach ( $code['rows'] as $y => $row ) {
			preg_match_all( '/1+/', $row, $runs, PREG_OFFSET_CAPTURE );
			foreach ( $runs[0] as $run ) {
				$n     = strlen( $run[0] );
				$path .= 'M' . ( $run[1] + $margin ) . ' ' . ( $y + $margin ) . "h{$n}v1h-{$n}z";
			}
		}

		$side = $code['size'] + 2 * $margin;

		return self::svg( $path, $side, $side, $args, isset( $args['size'] ) ? array( $args['size'], $args['size'] ) : array() );
	}

	/**
	 * QR code as PNG bytes.
	 *
	 * @param string $text Text.
	 * @param array  $args As qr(), and `scale` (pixels per module, default 6), `margin` (default 4), `dark`, `light` (`#rrggbb`).
	 * @return string '' when it cannot be made.
	 */
	public static function qr_png( $text, array $args = array() ) {

		$code = self::qr( $text, $args );

		if ( ! $code ) {
			return '';
		}

		$margin = isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 4;
		$empty  = str_repeat( '0', $code['size'] + 2 * $margin );
		$rows   = array();

		foreach ( $code['rows'] as $row ) {
			$rows[] = str_repeat( '0', $margin ) . $row . str_repeat( '0', $margin );
		}

		$pad  = $margin ? array_fill( 0, $margin, $empty ) : array();
		$rows = array_merge( $pad, $rows, $pad );

		return self::png( $rows, isset( $args['scale'] ) ? (int) $args['scale'] : 6, 0, $args );
	}

	/**
	 * Code 128 bars.
	 *
	 * @param string $text ASCII text.
	 * @return array|null `widths` (bar, space, bar, …), `modules`, `values`; null when it cannot be made.
	 */
	public static function code128( $text ) {
		return Code128::encode( $text );
	}

	/**
	 * Code 128 barcode as an SVG element.
	 *
	 * @param string $text ASCII text.
	 * @param array  $args `height` (modules, default 50), `margin` (modules, default 10), `size` (CSS width in px), `dark`, `light`, `label`, `class`.
	 * @return string '' when it cannot be made.
	 */
	public static function code128_svg( $text, array $args = array() ) {

		$code = self::code128( $text );

		if ( ! $code ) {
			return '';
		}

		$margin = isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 10;
		$height = isset( $args['height'] ) ? max( 1, (int) $args['height'] ) : 50;
		$width  = $code['modules'] + 2 * $margin;
		$path   = '';
		$x      = $margin;

		foreach ( $code['widths'] as $i => $w ) {
			if ( 0 === $i % 2 ) {
				$path .= "M{$x} 0h{$w}v{$height}h-{$w}z";
			}
			$x += $w;
		}

		return self::svg( $path, $width, $height, $args, isset( $args['size'] ) ? array( $args['size'], $args['size'] * $height / $width ) : array() );
	}

	/**
	 * Code 128 barcode as PNG bytes.
	 *
	 * @param string $text ASCII text.
	 * @param array  $args `scale` (pixels per module, default 2), `height` (pixels, default 80), `margin` (modules, default 10), `dark`, `light`.
	 * @return string '' when it cannot be made.
	 */
	public static function code128_png( $text, array $args = array() ) {

		$code = self::code128( $text );

		if ( ! $code ) {
			return '';
		}

		$margin = str_repeat( '0', isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 10 );
		$row    = '';

		foreach ( $code['widths'] as $i => $w ) {
			$row .= str_repeat( 0 === $i % 2 ? '1' : '0', $w );
		}

		return self::png( array( $margin . $row . $margin ), isset( $args['scale'] ) ? (int) $args['scale'] : 2, isset( $args['height'] ) ? (int) $args['height'] : 80, $args );
	}

	/**
	 * An SVG element around a path.
	 *
	 * @param string $path   Path data.
	 * @param int    $width  Width in modules.
	 * @param int    $height Height in modules.
	 * @param array  $args   Options.
	 * @param array  $size   CSS size, or empty.
	 * @return string
	 */
	protected static function svg( $path, $width, $height, array $args, array $size ) {

		$dark  = self::colour( isset( $args['dark'] ) ? $args['dark'] : '', '#000000' );
		$light = isset( $args['light'] ) && '' === $args['light'] ? '' : self::colour( isset( $args['light'] ) ? $args['light'] : '', '#ffffff' );
		$label = isset( $args['label'] ) ? (string) $args['label'] : '';

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '"'
			. ( $size ? ' width="' . round( $size[0], 2 ) . '" height="' . round( $size[1], 2 ) . '"' : '' )
			. ( ! empty( $args['class'] ) ? ' class="' . esc_attr( $args['class'] ) . '"' : '' )
			. ( '' === $label ? ' aria-hidden="true"' : ' role="img" aria-label="' . esc_attr( $label ) . '"' )
			. ' shape-rendering="crispEdges">'
			. ( '' === $light ? '' : '<path fill="' . $light . '" d="M0 0h' . $width . 'v' . $height . 'H0z"/>' )
			. '<path fill="' . $dark . '" d="' . $path . '"/></svg>';
	}

	/**
	 * A two-colour PNG from rows of modules.
	 *
	 * @param string[] $rows   Rows of 0 and 1.
	 * @param int      $scale  Pixels per module.
	 * @param int      $height Pixels per row; 0 = the scale.
	 * @param array    $args   `dark`, `light`.
	 * @return string
	 */
	protected static function png( array $rows, $scale, $height, array $args ) {

		$scale  = min( 64, max( 1, $scale ) );
		$height = $height > 0 ? min( 4000, $height ) : $scale;
		$width  = strlen( $rows[0] ) * $scale;
		$data   = '';

		foreach ( $rows as $row ) {

			$bits = str_replace( array( '0', '1' ), array( str_repeat( '0', $scale ), str_repeat( '1', $scale ) ), $row );
			$line = "\0";

			foreach ( str_split( $bits, 8 ) as $byte ) {
				$line .= chr( bindec( str_pad( $byte, 8, '0' ) ) );
			}

			$data .= str_repeat( $line, $height );
		}

		$chunk = function ( $type, $body ) {
			return pack( 'N', strlen( $body ) ) . $type . $body . pack( 'N', crc32( $type . $body ) );
		};
		$light = self::colour( isset( $args['light'] ) ? $args['light'] : '', '#ffffff' );
		$dark  = self::colour( isset( $args['dark'] ) ? $args['dark'] : '', '#000000' );

		return "\x89PNG\r\n\x1a\n"
			. $chunk( 'IHDR', pack( 'NNCCCCC', $width, count( $rows ) * $height, 1, 3, 0, 0, 0 ) )
			. $chunk( 'PLTE', pack( 'H*', substr( $light, 1 ) . substr( $dark, 1 ) ) )
			. $chunk( 'IDAT', gzcompress( $data, 9 ) )
			. $chunk( 'IEND', '' );
	}

	/**
	 * A `#rrggbb` colour.
	 *
	 * @param string $value    Colour.
	 * @param string $fallback Fallback.
	 * @return string
	 */
	protected static function colour( $value, $fallback ) {

		$value = (string) $value;

		if ( preg_match( '/^#([0-9a-f])([0-9a-f])([0-9a-f])$/i', $value, $m ) ) {
			return '#' . $m[1] . $m[1] . $m[2] . $m[2] . $m[3] . $m[3];
		}

		return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? $value : $fallback;
	}
}
