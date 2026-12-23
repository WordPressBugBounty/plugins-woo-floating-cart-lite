<?php
/**
 * Code 128 encoder (ISO/IEC 15417).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Codes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * ASCII text to bar and space widths, switching between code sets A, B and C for the shortest code.
 * Use it through XTFW\Codes.
 */
class Code128 {

	/**
	 * Widths (bar, space, bar, …) of the values 0 to 105 (106 is the stop).
	 */
	const PATTERNS = '212222222122222221121223121322131222122213122312132212221213221312231212112232122132122231113222123122123221223211221132221231213212223112312131311222321122321221312212322112322211212123212321232121111323131123131321112313132113132311211313231113231311112133112331132131113123113321133121313121211331231131213113213311213131311123311321331121312113312311332111314111221411431111111224111422121124121421141122141221112214112412122114122411142112142211241211221114413111241112134111111242121142121241114212124112124211411212421112421211212141214121412121111143111341131141114113114311411113411311113141114131311141411131211412211214211232';

	const STOP = '2331112';

	/**
	 * Encode.
	 *
	 * @param string $text ASCII text.
	 * @return array|null `widths` (bar, space, bar, …), `modules` (their sum), `values` (with start, check and stop);
	 *                    null when the text is empty or not ASCII.
	 */
	public static function encode( $text ) {

		$text = (string) $text;

		if ( '' === $text || preg_match( '/[^\x00-\x7F]/', $text ) ) {
			return null;
		}

		$values = self::values( $text );
		$sum    = $values[0];

		foreach ( $values as $i => $value ) {
			$sum += $i * $value;
		}

		$values[] = $sum % 103;
		$widths   = '';

		foreach ( $values as $value ) {
			$widths .= substr( self::PATTERNS, $value * 6, 6 );
		}

		$values[] = 106;
		$widths   = array_map( 'intval', str_split( $widths . self::STOP ) );

		return array(
			'widths'  => $widths,
			'modules' => array_sum( $widths ),
			'values'  => $values,
		);
	}

	/**
	 * Start value and data values: the shortest way through the three code sets.
	 *
	 * @param string $text Text.
	 * @return int[]
	 */
	protected static function values( $text ) {

		$length = strlen( $text );
		$switch = array(
			'A' => 101,
			'B' => 100,
			'C' => 99,
		);

		// From the end back: the fewest values needed from position i in set s, and the step to take.
		$cost = array(
			$length => array(
				'A' => 0,
				'B' => 0,
				'C' => 0,
			),
		);
		$step = array();

		for ( $i = $length - 1; $i >= 0; $i-- ) {

			$code = ord( $text[ $i ] );
			$here = array(
				'A' => $code < 96 ? 1 + $cost[ $i + 1 ]['A'] : PHP_INT_MAX,
				'B' => $code > 31 ? 1 + $cost[ $i + 1 ]['B'] : PHP_INT_MAX,
				'C' => $i + 1 < $length && ctype_digit( substr( $text, $i, 2 ) ) ? 1 + $cost[ $i + 2 ]['C'] : PHP_INT_MAX,
			);

			foreach ( array( 'B', 'A', 'C' ) as $set ) {

				$cost[ $i ][ $set ] = $here[ $set ];
				$step[ $i ][ $set ] = $set;

				foreach ( array( 'B', 'A', 'C' ) as $other ) {
					if ( PHP_INT_MAX !== $here[ $other ] && $here[ $other ] + 1 < $cost[ $i ][ $set ] ) {
						$cost[ $i ][ $set ] = $here[ $other ] + 1;
						$step[ $i ][ $set ] = $other;
					}
				}
			}
		}

		$set = 'B';

		foreach ( array( 'A', 'C' ) as $other ) {
			if ( $cost[0][ $other ] < $cost[0][ $set ] ) {
				$set = $other;
			}
		}

		$start = array(
			'A' => 103,
			'B' => 104,
			'C' => 105,
		);
		$out   = array( $start[ $set ] );
		$i     = 0;

		while ( $i < $length ) {

			if ( $step[ $i ][ $set ] !== $set ) {
				$set   = $step[ $i ][ $set ];
				$out[] = $switch[ $set ];
			}

			$code = ord( $text[ $i ] );

			if ( 'C' === $set ) {
				$out[] = (int) substr( $text, $i, 2 );
				$i    += 2;
			} else {
				$out[] = $code < 32 ? $code + 64 : $code - 32;
				++$i;
			}
		}

		return $out;
	}
}
