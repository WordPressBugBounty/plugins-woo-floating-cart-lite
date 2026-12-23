<?php
/**
 * A picture inside a PDF.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads a picture into what a PDF needs. JPEG and most PNG files go in as they are.
 */
class Image {

	/**
	 * Most pixels of a picture that has to be unpacked.
	 */
	const MOST = 16000000;

	/**
	 * Read a picture.
	 *
	 * @param string $source Path of a file, or its bytes.
	 * @return array|\WP_Error `w`, `h`, `bits`, `space`, `palette`, `data`, `extra`, `mask`, `hash`.
	 */
	public static function read( $source ) {

		$bytes = $source;

		if ( strlen( $source ) < 4096 && false === strpos( $source, "\0" ) ) {
			if ( false !== strpos( $source, '://' ) || ! is_file( $source ) || ! is_readable( $source ) ) {
				return self::error( __( 'The picture cannot be read.', 'xt-framework' ) );
			}
			$bytes = (string) file_get_contents( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file on this server.
		}

		$kind = substr( $bytes, 0, 8 );

		if ( "\xFF\xD8\xFF" === substr( $kind, 0, 3 ) ) {
			$out = self::jpeg( $bytes );
		} elseif ( "\x89PNG\r\n\x1a\n" === $kind ) {
			$out = self::png( $bytes );
		} else {
			$out = self::convert( $bytes );
		}

		if ( is_array( $out ) ) {
			$out['hash'] = md5( $bytes );
		}

		return $out;
	}

	/**
	 * JPEG: as it is.
	 *
	 * @param string $bytes File.
	 * @return array|\WP_Error
	 */
	protected static function jpeg( $bytes ) {

		$at  = 2;
		$end = strlen( $bytes ) - 9;

		while ( $at < $end ) {

			if ( "\xFF" !== $bytes[ $at ] ) {
				break;
			}

			$mark = ord( $bytes[ $at + 1 ] );

			if ( 0xFF === $mark ) {
				++$at;
				continue;
			}

			if ( $mark >= 0xC0 && $mark <= 0xCF && ! in_array( $mark, array( 0xC4, 0xC8, 0xCC ), true ) ) {

				$bits   = ord( $bytes[ $at + 4 ] );
				$size   = unpack( 'nh/nw/Cn', substr( $bytes, $at + 5, 5 ) );
				$spaces = array(
					1 => 'DeviceGray',
					3 => 'DeviceRGB',
					4 => 'DeviceCMYK',
				);

				if ( 8 !== $bits || ! $size['w'] || ! $size['h'] || ! isset( $spaces[ $size['n'] ] ) ) {
					break;
				}

				return self::result(
					$size['w'],
					$size['h'],
					8,
					$spaces[ $size['n'] ],
					$bytes,
					' /Filter /DCTDecode' . ( 4 === $size['n'] ? ' /Decode [1 0 1 0 1 0 1 0]' : '' )
				);
			}

			$at += 2 + ( ord( $bytes[ $at + 2 ] ) << 8 | ord( $bytes[ $at + 3 ] ) );
		}

		return self::error( __( 'The picture is damaged.', 'xt-framework' ) );
	}

	/**
	 * PNG: as it is, transparency apart.
	 *
	 * @param string $bytes File.
	 * @return array|\WP_Error
	 */
	protected static function png( $bytes ) {

		$at      = 8;
		$end     = strlen( $bytes );
		$head    = array();
		$data    = '';
		$palette = '';
		$clear   = false;

		while ( $at + 12 <= $end ) {

			$part = unpack( 'Nn/a4type', substr( $bytes, $at, 8 ) );
			$body = substr( $bytes, $at + 8, $part['n'] );

			if ( 'IHDR' === $part['type'] && 13 === strlen( $body ) ) {
				$head = unpack( 'Nw/Nh/Cbits/Ccolour/Cpack/Cfilter/Clace', $body );
			} elseif ( 'PLTE' === $part['type'] ) {
				$palette = $body;
			} elseif ( 'tRNS' === $part['type'] ) {
				$clear = true;
			} elseif ( 'IDAT' === $part['type'] ) {
				$data .= $body;
			} elseif ( 'IEND' === $part['type'] ) {
				break;
			}

			$at += 12 + $part['n'];
		}

		if ( ! $head || ! $head['w'] || ! $head['h'] || '' === $data || ( 3 === $head['colour'] && '' === $palette ) ) {
			return self::error( __( 'The picture is damaged.', 'xt-framework' ) );
		}

		$alpha = $head['colour'] >= 4;

		if ( $clear || $head['lace'] || $head['bits'] > 8 ) {
			return self::convert( $bytes );
		}

		$colours = array(
			0 => 1,
			2 => 3,
			3 => 1,
			4 => 1,
			6 => 3,
		);
		$n       = isset( $colours[ $head['colour'] ] ) ? $colours[ $head['colour'] ] : 1;
		$space   = 3 === $n ? 'DeviceRGB' : 'DeviceGray';
		$extra   = ' /Filter /FlateDecode /DecodeParms << /Predictor 15 /Colors ' . $n . ' /BitsPerComponent ' . $head['bits'] . ' /Columns ' . $head['w'] . ' >>';
		$mask    = '';

		if ( $alpha ) {

			$row = 1 + $head['w'] * ( $n + 1 );
			$raw = $head['w'] * $head['h'] > self::MOST ? false : @gzuncompress( $data, $row * $head['h'] + 1024 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A damaged file is answered below.

			if ( ! is_string( $raw ) || strlen( $raw ) < $row * $head['h'] ) {
				return self::error( __( 'The picture is damaged or too large.', 'xt-framework' ) );
			}

			// The filters of PNG work byte by byte per channel, so the channels can be taken apart packed.
			$colour = '';
			$mask   = '';

			for ( $y = 0; $y < $head['h']; $y++ ) {
				$line    = substr( $raw, $y * $row + 1, $row - 1 );
				$filter  = $raw[ $y * $row ];
				$colour .= $filter . preg_replace( '/(.{' . $n . '})./s', '$1', $line );
				$mask   .= $filter . preg_replace( '/.{' . $n . '}(.)/s', '$1', $line );
			}

			$data = gzcompress( $colour );
			$mask = gzcompress( $mask );
		}

		return array_merge(
			self::result( $head['w'], $head['h'], $head['bits'], $space, $data, $extra ),
			array(
				'palette' => 3 === $head['colour'] ? substr( $palette, 0, 3 * (int) ( strlen( $palette ) / 3 ) ) : '',
				'mask'    => $mask,
			)
		);
	}

	/**
	 * Any other kind, through GD, as a PNG.
	 *
	 * @param string $bytes File.
	 * @return array|\WP_Error
	 */
	protected static function convert( $bytes ) {

		$size = function_exists( 'imagecreatefromstring' ) && function_exists( 'getimagesizefromstring' ) ? @getimagesizefromstring( $bytes ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Answered below.

		if ( ! $size || $size[0] * $size[1] > self::MOST ) {
			return self::error( __( 'This kind of picture cannot be used here. Use a JPEG or PNG file.', 'xt-framework' ) );
		}

		$image = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Answered below.

		if ( ! $image ) {
			return self::error( __( 'The picture is damaged.', 'xt-framework' ) );
		}

		imagepalettetotruecolor( $image );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imageinterlace( $image, false );
		ob_start();
		imagepng( $image, null, 6 );

		$png = (string) ob_get_clean();

		// GD writes 8 bits, not interlaced; anything else would come back here for ever.
		if ( strlen( $png ) < 30 || 8 !== ord( $png[24] ) || "\0" !== $png[28] ) {
			return self::error( __( 'The picture is damaged.', 'xt-framework' ) );
		}

		return self::png( $png );
	}

	/**
	 * What was read.
	 *
	 * @param int    $w     Width.
	 * @param int    $h     Height.
	 * @param int    $bits  Bits per channel.
	 * @param string $space Colour space.
	 * @param string $data  Packed data.
	 * @param string $extra Rest of its dictionary.
	 * @return array
	 */
	protected static function result( $w, $h, $bits, $space, $data, $extra ) {
		return array(
			'w'       => $w,
			'h'       => $h,
			'bits'    => $bits,
			'space'   => $space,
			'palette' => '',
			'data'    => $data,
			'extra'   => $extra,
			'mask'    => '',
		);
	}

	/**
	 * Why not.
	 *
	 * @param string $message Message.
	 * @return \WP_Error
	 */
	protected static function error( $message ) {
		return new \WP_Error( 'xtfw_pdf_image', $message );
	}
}
