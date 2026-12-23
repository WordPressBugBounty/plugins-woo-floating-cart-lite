<?php
/**
 * Text order and Arabic letter forms for PDF.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns a paragraph into clusters: what to draw, what it stands for, the marks on it and its
 * direction level (Unicode Bidirectional Algorithm, implicit levels and bracket pairs; explicit
 * embedding characters are dropped). Arabic, Persian and Urdu letters get their joined forms.
 */
class Text {

	/**
	 * Arabic letters: isolated, final, initial and medial form (0 = the letter has none).
	 */
	const FORMS = array(
		0x621 => array( 0xFE80, 0, 0, 0 ),
		0x622 => array( 0xFE81, 0xFE82, 0, 0 ),
		0x623 => array( 0xFE83, 0xFE84, 0, 0 ),
		0x624 => array( 0xFE85, 0xFE86, 0, 0 ),
		0x625 => array( 0xFE87, 0xFE88, 0, 0 ),
		0x626 => array( 0xFE89, 0xFE8A, 0xFE8B, 0xFE8C ),
		0x627 => array( 0xFE8D, 0xFE8E, 0, 0 ),
		0x628 => array( 0xFE8F, 0xFE90, 0xFE91, 0xFE92 ),
		0x629 => array( 0xFE93, 0xFE94, 0, 0 ),
		0x62A => array( 0xFE95, 0xFE96, 0xFE97, 0xFE98 ),
		0x62B => array( 0xFE99, 0xFE9A, 0xFE9B, 0xFE9C ),
		0x62C => array( 0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0 ),
		0x62D => array( 0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4 ),
		0x62E => array( 0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8 ),
		0x62F => array( 0xFEA9, 0xFEAA, 0, 0 ),
		0x630 => array( 0xFEAB, 0xFEAC, 0, 0 ),
		0x631 => array( 0xFEAD, 0xFEAE, 0, 0 ),
		0x632 => array( 0xFEAF, 0xFEB0, 0, 0 ),
		0x633 => array( 0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4 ),
		0x634 => array( 0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8 ),
		0x635 => array( 0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC ),
		0x636 => array( 0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0 ),
		0x637 => array( 0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4 ),
		0x638 => array( 0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8 ),
		0x639 => array( 0xFEC9, 0xFECA, 0xFECB, 0xFECC ),
		0x63A => array( 0xFECD, 0xFECE, 0xFECF, 0xFED0 ),
		0x641 => array( 0xFED1, 0xFED2, 0xFED3, 0xFED4 ),
		0x642 => array( 0xFED5, 0xFED6, 0xFED7, 0xFED8 ),
		0x643 => array( 0xFED9, 0xFEDA, 0xFEDB, 0xFEDC ),
		0x644 => array( 0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0 ),
		0x645 => array( 0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4 ),
		0x646 => array( 0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8 ),
		0x647 => array( 0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC ),
		0x648 => array( 0xFEED, 0xFEEE, 0, 0 ),
		0x649 => array( 0xFEEF, 0xFEF0, 0xFBE8, 0xFBE9 ),
		0x64A => array( 0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4 ),
		0x671 => array( 0xFB50, 0xFB51, 0, 0 ),
		0x677 => array( 0xFBDD, 0, 0, 0 ),
		0x679 => array( 0xFB66, 0xFB67, 0xFB68, 0xFB69 ),
		0x67A => array( 0xFB5E, 0xFB5F, 0xFB60, 0xFB61 ),
		0x67B => array( 0xFB52, 0xFB53, 0xFB54, 0xFB55 ),
		0x67E => array( 0xFB56, 0xFB57, 0xFB58, 0xFB59 ),
		0x67F => array( 0xFB62, 0xFB63, 0xFB64, 0xFB65 ),
		0x680 => array( 0xFB5A, 0xFB5B, 0xFB5C, 0xFB5D ),
		0x683 => array( 0xFB76, 0xFB77, 0xFB78, 0xFB79 ),
		0x684 => array( 0xFB72, 0xFB73, 0xFB74, 0xFB75 ),
		0x686 => array( 0xFB7A, 0xFB7B, 0xFB7C, 0xFB7D ),
		0x687 => array( 0xFB7E, 0xFB7F, 0xFB80, 0xFB81 ),
		0x688 => array( 0xFB88, 0xFB89, 0, 0 ),
		0x68C => array( 0xFB84, 0xFB85, 0, 0 ),
		0x68D => array( 0xFB82, 0xFB83, 0, 0 ),
		0x68E => array( 0xFB86, 0xFB87, 0, 0 ),
		0x691 => array( 0xFB8C, 0xFB8D, 0, 0 ),
		0x698 => array( 0xFB8A, 0xFB8B, 0, 0 ),
		0x6A4 => array( 0xFB6A, 0xFB6B, 0xFB6C, 0xFB6D ),
		0x6A6 => array( 0xFB6E, 0xFB6F, 0xFB70, 0xFB71 ),
		0x6A9 => array( 0xFB8E, 0xFB8F, 0xFB90, 0xFB91 ),
		0x6AD => array( 0xFBD3, 0xFBD4, 0xFBD5, 0xFBD6 ),
		0x6AF => array( 0xFB92, 0xFB93, 0xFB94, 0xFB95 ),
		0x6B1 => array( 0xFB9A, 0xFB9B, 0xFB9C, 0xFB9D ),
		0x6B3 => array( 0xFB96, 0xFB97, 0xFB98, 0xFB99 ),
		0x6BA => array( 0xFB9E, 0xFB9F, 0, 0 ),
		0x6BB => array( 0xFBA0, 0xFBA1, 0xFBA2, 0xFBA3 ),
		0x6BE => array( 0xFBAA, 0xFBAB, 0xFBAC, 0xFBAD ),
		0x6C0 => array( 0xFBA4, 0xFBA5, 0, 0 ),
		0x6C1 => array( 0xFBA6, 0xFBA7, 0xFBA8, 0xFBA9 ),
		0x6C5 => array( 0xFBE0, 0xFBE1, 0, 0 ),
		0x6C6 => array( 0xFBD9, 0xFBDA, 0, 0 ),
		0x6C7 => array( 0xFBD7, 0xFBD8, 0, 0 ),
		0x6C8 => array( 0xFBDB, 0xFBDC, 0, 0 ),
		0x6C9 => array( 0xFBE2, 0xFBE3, 0, 0 ),
		0x6CB => array( 0xFBDE, 0xFBDF, 0, 0 ),
		0x6CC => array( 0xFBFC, 0xFBFD, 0xFBFE, 0xFBFF ),
		0x6D0 => array( 0xFBE4, 0xFBE5, 0xFBE6, 0xFBE7 ),
		0x6D2 => array( 0xFBAE, 0xFBAF, 0, 0 ),
		0x6D3 => array( 0xFBB0, 0xFBB1, 0, 0 ),
	);

	/**
	 * Alef after lam: isolated and final ligature.
	 */
	const LAM_ALEF = array(
		0x622 => array( 0xFEF5, 0xFEF6 ),
		0x623 => array( 0xFEF7, 0xFEF8 ),
		0x625 => array( 0xFEF9, 0xFEFA ),
		0x627 => array( 0xFEFB, 0xFEFC ),
	);

	/**
	 * Characters drawn as their mirror image from right to left.
	 */
	const MIRROR = array(
		0x28   => 0x29,
		0x29   => 0x28,
		0x3C   => 0x3E,
		0x3E   => 0x3C,
		0x5B   => 0x5D,
		0x5D   => 0x5B,
		0x7B   => 0x7D,
		0x7D   => 0x7B,
		0xAB   => 0xBB,
		0xBB   => 0xAB,
		0x2039 => 0x203A,
		0x203A => 0x2039,
		0x2264 => 0x2265,
		0x2265 => 0x2264,
	);

	/**
	 * Code points of a UTF-8 string. Bytes that are not UTF-8 are left out.
	 *
	 * @param string $text Text.
	 * @return int[]
	 */
	public static function points( $text ) {

		$text = (string) $text;

		if ( ! preg_match( '//u', $text ) ) {
			$text = function_exists( 'mb_convert_encoding' ) ? mb_convert_encoding( $text, 'UTF-8', 'UTF-8' ) : preg_replace( '/[\x80-\xff]/', '', $text );
		}

		if ( class_exists( 'Normalizer' ) && preg_match( '/\p{M}/u', $text ) ) {
			$text = \Normalizer::normalize( $text, \Normalizer::FORM_C );
		}

		$out = array();

		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {

			$a = ord( $char[0] );

			if ( $a < 0x80 ) {
				$out[] = $a;
			} elseif ( $a < 0xE0 ) {
				$out[] = ( $a & 0x1F ) << 6 | ( ord( $char[1] ) & 0x3F );
			} elseif ( $a < 0xF0 ) {
				$out[] = ( $a & 0x0F ) << 12 | ( ord( $char[1] ) & 0x3F ) << 6 | ( ord( $char[2] ) & 0x3F );
			} else {
				$out[] = ( $a & 0x07 ) << 18 | ( ord( $char[1] ) & 0x3F ) << 12 | ( ord( $char[2] ) & 0x3F ) << 6 | ( ord( $char[3] ) & 0x3F );
			}
		}

		return $out;
	}

	/**
	 * A code point as UTF-8.
	 *
	 * @param int $cp Code point.
	 * @return string
	 */
	public static function chr( $cp ) {

		if ( $cp < 0x80 ) {
			return chr( $cp );
		}

		if ( $cp < 0x800 ) {
			return chr( 0xC0 | $cp >> 6 ) . chr( 0x80 | $cp & 0x3F );
		}

		if ( $cp < 0x10000 ) {
			return chr( 0xE0 | $cp >> 12 ) . chr( 0x80 | $cp >> 6 & 0x3F ) . chr( 0x80 | $cp & 0x3F );
		}

		return chr( 0xF0 | $cp >> 18 ) . chr( 0x80 | $cp >> 12 & 0x3F ) . chr( 0x80 | $cp >> 6 & 0x3F ) . chr( 0x80 | $cp & 0x3F );
	}

	/**
	 * Is a code point a mark that sits on the letter before it.
	 *
	 * @param int $cp Code point.
	 * @return bool
	 */
	public static function is_mark( $cp ) {

		if ( $cp < 0x300 ) {
			return false;
		}

		return $cp <= 0x36F
			|| ( $cp >= 0x591 && $cp <= 0x5C7 && ! in_array( $cp, array( 0x5BE, 0x5C0, 0x5C3, 0x5C6 ), true ) )
			|| ( $cp >= 0x610 && $cp <= 0x61A ) || ( $cp >= 0x64B && $cp <= 0x65F ) || 0x670 === $cp
			|| ( $cp >= 0x6D6 && $cp <= 0x6ED && ! in_array( $cp, array( 0x6DD, 0x6DE, 0x6E5, 0x6E6, 0x6E9 ), true ) )
			|| 0xFB1E === $cp
			|| ( $cp > 0x482 && 1 === preg_match( '/^\p{Mn}$/u', self::chr( $cp ) ) );
	}

	/**
	 * Bidirectional class.
	 *
	 * @param int $cp Code point.
	 * @return string
	 */
	protected static function bidi_class( $cp ) {

		if ( $cp < 0x80 ) {
			if ( $cp >= 0x30 && $cp <= 0x39 ) {
				return 'EN';
			}
			if ( ( $cp >= 0x41 && $cp <= 0x5A ) || ( $cp >= 0x61 && $cp <= 0x7A ) ) {
				return 'L';
			}
			if ( 0x20 === $cp || 0x09 === $cp ) {
				return 'WS';
			}
			if ( 0x2B === $cp || 0x2D === $cp ) {
				return 'ES';
			}
			if ( $cp >= 0x23 && $cp <= 0x25 ) {
				return 'ET';
			}
			return in_array( $cp, array( 0x2C, 0x2E, 0x2F, 0x3A ), true ) ? 'CS' : 'ON';
		}

		if ( self::is_mark( $cp ) ) {
			return 'NSM';
		}

		if ( 0xA0 === $cp || 0x202F === $cp || 0x60C === $cp ) {
			return 'CS';
		}

		if ( ( $cp >= 0xA2 && $cp <= 0xA5 ) || 0xB0 === $cp || 0xB1 === $cp || 0x66A === $cp || ( $cp >= 0x2030 && $cp <= 0x2034 ) || ( $cp >= 0x20A0 && $cp <= 0x20CF ) ) {
			return 'ET';
		}

		if ( ( $cp >= 0x6F0 && $cp <= 0x6F9 ) || 0xB2 === $cp || 0xB3 === $cp || 0xB9 === $cp || ( $cp >= 0x2070 && $cp <= 0x2079 ) || ( $cp >= 0x2080 && $cp <= 0x2089 ) ) {
			return 'EN';
		}

		if ( ( $cp >= 0x660 && $cp <= 0x669 ) || 0x66B === $cp || 0x66C === $cp || 0x6DD === $cp ) {
			return 'AN';
		}

		if ( 0x200F === $cp || ( $cp >= 0x590 && $cp <= 0x5FF ) || ( $cp >= 0x7C0 && $cp <= 0x85F ) || ( $cp >= 0xFB1D && $cp <= 0xFB4F ) || ( $cp >= 0x10800 && $cp <= 0x10FFF ) ) {
			return 0xFB29 === $cp ? 'ES' : 'R';
		}

		if ( ( $cp >= 0x608 && $cp <= 0x7BF && ! in_array( $cp, array( 0x60E, 0x60F, 0x6DE, 0x6E9 ), true ) ) || ( $cp >= 0x8A0 && $cp <= 0x8FF ) || ( $cp >= 0xFB50 && $cp <= 0xFDFF && 0xFD3E !== $cp && 0xFD3F !== $cp ) || ( $cp >= 0xFE70 && $cp <= 0xFEFE ) ) {
			return 'AL';
		}

		if ( ( $cp >= 0x2000 && $cp <= 0x200A ) || 0x3000 === $cp || 0x2028 === $cp ) {
			return 'WS';
		}

		if ( 0x200E === $cp || 0xAA === $cp || 0xB5 === $cp || 0xBA === $cp ) {
			return 'L';
		}

		return preg_match( '/^[\p{L}\p{Mc}\p{Nd}\p{Nl}]$/u', self::chr( $cp ) ) ? 'L' : 'ON';
	}

	/**
	 * Direction of a paragraph: that of its first letter.
	 *
	 * @param int[] $points Code points.
	 * @return bool|null Right to left; null when it has no letter.
	 */
	public static function is_rtl( array $points ) {

		foreach ( $points as $cp ) {
			$class = self::bidi_class( $cp );
			if ( 'L' === $class ) {
				return false;
			}
			if ( 'R' === $class || 'AL' === $class ) {
				return true;
			}
		}

		return null;
	}

	/**
	 * Level of each code point (even = left to right).
	 *
	 * @param int[] $points Code points.
	 * @param int   $base   Level of the paragraph, 0 or 1.
	 * @return int[]
	 */
	public static function levels( array $points, $base ) {

		$plain = 0 === $base;
		$class = array();

		foreach ( $points as $cp ) {
			$class[] = $cp < 0x590 && $plain ? '' : self::bidi_class( $cp );
			$plain   = $plain && $cp < 0x590;
		}

		// Nothing from right to left: every level is 0.
		if ( $plain ) {
			return array_fill( 0, count( $points ), 0 );
		}

		$class  = array_map( array( __CLASS__, 'bidi_class' ), $points );
		$count  = count( $class );
		$edge   = $base ? 'R' : 'L';
		$origin = $class;

		// W1 to W3: marks follow their letter, numbers after an Arabic letter are Arabic, AL is R.
		$last   = $edge;
		$strong = $edge;

		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'NSM' === $class[ $i ] ) {
				$class[ $i ] = $last;
			}
			$last = $class[ $i ];
			if ( in_array( $class[ $i ], array( 'L', 'R', 'AL' ), true ) ) {
				$strong = $class[ $i ];
			} elseif ( 'EN' === $class[ $i ] && 'AL' === $strong ) {
				$class[ $i ] = 'AN';
			}
		}

		$class = array_map(
			function ( $c ) {
				return 'AL' === $c ? 'R' : $c;
			},
			$class
		);

		// W4: one separator between two numbers of a kind.
		for ( $i = 1; $i < $count - 1; $i++ ) {
			if ( $class[ $i - 1 ] === $class[ $i + 1 ] && ( ( 'CS' === $class[ $i ] && in_array( $class[ $i - 1 ], array( 'EN', 'AN' ), true ) ) || ( 'ES' === $class[ $i ] && 'EN' === $class[ $i - 1 ] ) ) ) {
				$class[ $i ] = $class[ $i - 1 ];
			}
		}

		// W5: signs beside a number belong to it. W6: other separators are neutral.
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'ET' === $class[ $i ] ) {
				$end = $i;
				while ( $end < $count && 'ET' === $class[ $end ] ) {
					++$end;
				}
				$to = ( $i > 0 && 'EN' === $class[ $i - 1 ] ) || ( $end < $count && 'EN' === $class[ $end ] ) ? 'EN' : 'ON';
				for ( ; $i < $end; $i++ ) {
					$class[ $i ] = $to;
				}
				--$i;
			} elseif ( 'ES' === $class[ $i ] || 'CS' === $class[ $i ] ) {
				$class[ $i ] = 'ON';
			}
		}

		// W7: numbers after a left-to-right letter are like it.
		$strong = $edge;
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'L' === $class[ $i ] || 'R' === $class[ $i ] ) {
				$strong = $class[ $i ];
			} elseif ( 'EN' === $class[ $i ] && 'L' === $strong ) {
				$class[ $i ] = 'L';
			}
		}

		$side = function ( $c ) {
			return 'L' === $c ? 'L' : ( in_array( $c, array( 'R', 'EN', 'AN' ), true ) ? 'R' : '' );
		};

		// N0: a pair of brackets takes the direction of what is inside, or before.
		$open  = array();
		$pairs = array();
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'ON' !== $class[ $i ] ) {
				continue;
			}
			if ( in_array( $points[ $i ], array( 0x28, 0x5B, 0x7B ), true ) ) {
				$open[] = $i;
			} elseif ( in_array( $points[ $i ], array( 0x29, 0x5D, 0x7D ), true ) ) {
				for ( $k = count( $open ) - 1; $k >= 0; $k-- ) {
					if ( self::MIRROR[ $points[ $open[ $k ] ] ] === $points[ $i ] ) {
						$pairs[ $open[ $k ] ] = $i;
						$open                 = array_slice( $open, 0, $k );
						break;
					}
				}
			}
		}
		ksort( $pairs );

		foreach ( $pairs as $from => $to ) {

			$inside = '';

			for ( $i = $from + 1; $i < $to; $i++ ) {
				$s = $side( $class[ $i ] );
				if ( $s === $edge ) {
					$inside = $edge;
					break;
				}
				$inside = $s ? $s : $inside;
			}

			if ( '' === $inside ) {
				continue;
			}

			if ( $inside !== $edge ) {
				$before = $edge;
				for ( $i = $from - 1; $i >= 0; $i-- ) {
					if ( $side( $class[ $i ] ) ) {
						$before = $side( $class[ $i ] );
						break;
					}
				}
				$inside = $before === $inside ? $inside : $edge;
			}

			foreach ( array( $from, $to ) as $at ) {
				$class[ $at ] = $inside;
				for ( $i = $at + 1; $i < $count && 'NSM' === $origin[ $i ]; $i++ ) {
					$class[ $i ] = $inside;
				}
			}
		}

		// N1, N2: neutrals between two of a direction take it, others that of the paragraph.
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'ON' !== $class[ $i ] && 'WS' !== $class[ $i ] ) {
				continue;
			}
			$end = $i;
			while ( $end < $count && ( 'ON' === $class[ $end ] || 'WS' === $class[ $end ] ) ) {
				++$end;
			}
			$before = $i > 0 ? $side( $class[ $i - 1 ] ) : $edge;
			$after  = $end < $count ? $side( $class[ $end ] ) : $edge;
			for ( ; $i < $end; $i++ ) {
				$class[ $i ] = $before === $after ? $before : $edge;
			}
			--$i;
		}

		// I1, I2.
		$out = array();
		foreach ( $class as $c ) {
			if ( 'L' === $c ) {
				$out[] = $base ? 2 : 0;
			} elseif ( 'R' === $c ) {
				$out[] = 1;
			} else {
				$out[] = 2;
			}
		}

		return $out;
	}

	/**
	 * Clusters of a paragraph, in reading order.
	 *
	 * @param string    $text Text without line breaks.
	 * @param bool|null $rtl  Direction of the paragraph; null = by its first letter.
	 * @return array `rtl` (bool) and `clusters`: each `c` (code point to draw), `u` (text it stands for), `m` (marks), `l` (level).
	 */
	public static function clusters( $text, $rtl = null ) {

		$points = array();

		foreach ( self::points( $text ) as $cp ) {
			// Embeddings, isolates, byte order mark, controls: not drawn, not followed.
			if ( ( $cp >= 0x202A && $cp <= 0x202E ) || ( $cp >= 0x2066 && $cp <= 0x2069 ) || 0xFEFF === $cp || ( $cp < 0x20 && 0x09 !== $cp ) || ( $cp >= 0x7F && $cp < 0xA0 ) ) {
				continue;
			}
			$points[] = 0x09 === $cp ? 0x20 : $cp;
		}

		if ( null === $rtl ) {
			$rtl = (bool) self::is_rtl( $points );
		}

		$levels = $points ? self::levels( $points, $rtl ? 1 : 0 ) : array();
		$out    = array();

		foreach ( $points as $i => $cp ) {

			$last = count( $out ) - 1;

			if ( $last >= 0 && self::is_mark( $cp ) ) {
				$out[ $last ]['m'][] = $cp;
				$out[ $last ]['u']  .= self::chr( $cp );
				continue;
			}

			$out[] = array(
				'c' => $cp,
				'u' => self::chr( $cp ),
				'm' => array(),
				'l' => $levels[ $i ],
			);
		}

		$out = self::shape( $out );

		foreach ( $out as $i => $cluster ) {
			if ( $cluster['l'] % 2 && isset( self::MIRROR[ $cluster['c'] ] ) ) {
				$out[ $i ]['c'] = self::MIRROR[ $cluster['c'] ];
			}
		}

		return array(
			'rtl'      => (bool) $rtl,
			'clusters' => $out,
		);
	}

	/**
	 * Joined Arabic forms, and lam with alef as one letter. Joiners and direction marks are used and dropped.
	 *
	 * @param array[] $clusters Clusters.
	 * @return array[]
	 */
	protected static function shape( array $clusters ) {

		$out   = array();
		$joins = false; // The letter before reaches forward.

		foreach ( $clusters as $i => $cluster ) {

			$cp = $cluster['c'];

			if ( 0x200D === $cp || 0x640 === $cp ) {
				$joins = true;
			} elseif ( ! isset( self::FORMS[ $cp ] ) ) {
				$joins = false;
			} else {

				$forms = self::FORMS[ $cp ];
				$last  = count( $out ) - 1;

				if ( isset( self::LAM_ALEF[ $cp ] ) && $last >= 0 && isset( $out[ $last ]['lam'] ) ) {
					$out[ $last ]['c']  = self::LAM_ALEF[ $cp ][ $out[ $last ]['lam'] ];
					$out[ $last ]['u'] .= $cluster['u'];
					$out[ $last ]['m']  = array_merge( $out[ $last ]['m'], $cluster['m'] );
					unset( $out[ $last ]['lam'] );
					$joins = false;
					continue;
				}

				$next  = isset( $clusters[ $i + 1 ] ) ? $clusters[ $i + 1 ]['c'] : 0;
				$reach = $forms[2] && ( 0x200D === $next || 0x640 === $next || ! empty( self::FORMS[ $next ][1] ) );
				$back  = $joins && $forms[1];
				$form  = $forms[ $back ? ( $reach && $forms[3] ? 3 : 1 ) : ( $reach ? 2 : 0 ) ];

				if ( 0x644 === $cp ) {
					$cluster['lam'] = $back ? 1 : 0;
				}

				$cluster['c'] = $form;
				$joins        = $reach;
			}

			// Zero-width joiners and marks of direction have done their work.
			if ( $cp >= 0x200B && $cp <= 0x200F ) {
				if ( $out ) {
					if ( 0x200B === $cp ) {
						$out[ count( $out ) - 1 ]['b'] = true;
					}
					$out[ count( $out ) - 1 ]['u'] .= $cluster['u'];
				}
				continue;
			}

			$out[] = $cluster;
		}

		return $out;
	}

	/**
	 * A Hebrew letter with a point, as one character.
	 *
	 * @param int $letter Letter, or one already joined.
	 * @param int $mark   Point.
	 * @return int 0 when there is none.
	 */
	public static function hebrew( $letter, $mark ) {

		if ( 0x5BC === $mark && $letter >= 0x5D0 && $letter <= 0x5EA && ! in_array( $letter, array( 0x5D7, 0x5DD, 0x5DF, 0x5E2, 0x5E5 ), true ) ) {
			return 0xFB30 + $letter - 0x5D0;
		}

		$pairs = array(
			0x5E9  => array(
				0x5C1 => 0xFB2A,
				0x5C2 => 0xFB2B,
			),
			0xFB49 => array(
				0x5C1 => 0xFB2C,
				0x5C2 => 0xFB2D,
			),
			0xFB2A => array( 0x5BC => 0xFB2C ),
			0xFB2B => array( 0x5BC => 0xFB2D ),
			0x5D5  => array( 0x5B9 => 0xFB4B ),
		);

		return isset( $pairs[ $letter ][ $mark ] ) ? $pairs[ $letter ][ $mark ] : 0;
	}

	/**
	 * May a line end before a cluster.
	 *
	 * After spaces, hyphens and dashes, and between Chinese, Japanese and Korean characters, except
	 * before closing and after opening punctuation.
	 *
	 * @param array[] $clusters Clusters.
	 * @param int     $i        Index, at least 1.
	 * @return bool
	 */
	public static function may_break( array $clusters, $i ) {

		$before = $clusters[ $i - 1 ]['c'];
		$cp     = $clusters[ $i ]['c'];

		if ( 0x20 === $cp ) {
			return false;
		}

		if ( 0x20 === $before || 0x3000 === $before || ! empty( $clusters[ $i - 1 ]['b'] ) ) {
			return true;
		}

		if ( 0x2D === $before || 0x2010 === $before || 0x2013 === $before || 0x2014 === $before ) {
			return $i > 1 && 0x20 !== $clusters[ $i - 2 ]['c'] && ! ( $cp >= 0x30 && $cp <= 0x39 );
		}

		if ( ! self::is_ideograph( $before ) && ! self::is_ideograph( $cp ) ) {
			return false;
		}

		$never_first = array( 0x21, 0x29, 0x2C, 0x2E, 0x3A, 0x3B, 0x3F, 0x5D, 0x7D, 0x2019, 0x201D, 0x2026, 0x3001, 0x3002, 0x3009, 0x300B, 0x300D, 0x300F, 0x3011, 0x3015, 0x3017, 0x30FC, 0x3041, 0x3043, 0x3045, 0x3047, 0x3049, 0x3063, 0x3083, 0x3085, 0x3087, 0x30A1, 0x30A3, 0x30A5, 0x30A7, 0x30A9, 0x30C3, 0x30E3, 0x30E5, 0x30E7, 0x30FB, 0xFF01, 0xFF09, 0xFF0C, 0xFF0E, 0xFF1A, 0xFF1B, 0xFF1F, 0xFF3D, 0xFF5D );
		$never_last  = array( 0x28, 0x5B, 0x7B, 0x2018, 0x201C, 0x3008, 0x300A, 0x300C, 0x300E, 0x3010, 0x3014, 0x3016, 0xFF08, 0xFF3B, 0xFF5B, 0x24, 0xA3, 0xA5, 0x20AC );

		return 0xA0 !== $before && 0xA0 !== $cp && ! in_array( $cp, $never_first, true ) && ! in_array( $before, $never_last, true );
	}

	/**
	 * Is a character one that lines break around.
	 *
	 * @param int $cp Code point.
	 * @return bool
	 */
	protected static function is_ideograph( $cp ) {
		return $cp >= 0x2E80 && ( $cp <= 0x9FFF || ( $cp >= 0xF900 && $cp <= 0xFAFF ) || ( $cp >= 0xFF00 && $cp <= 0xFFEF ) || ( $cp >= 0x20000 && $cp <= 0x3FFFF ) );
	}

	/**
	 * Clusters of a line in the order they are drawn, left to right.
	 *
	 * @param array[] $line Clusters in reading order.
	 * @param bool    $rtl  Direction of the paragraph.
	 * @return array[]
	 */
	public static function reorder( array $line, $rtl ) {

		$base = $rtl ? 1 : 0;

		// Spaces at the end belong to the paragraph.
		for ( $i = count( $line ) - 1; $i >= 0 && 0x20 === $line[ $i ]['c']; $i-- ) {
			$line[ $i ]['l'] = $base;
		}

		$most = $line ? max( array_column( $line, 'l' ) ) : 0;

		for ( $level = $most; $level > 0; $level-- ) {

			$out = array();
			$run = array();

			foreach ( $line as $cluster ) {
				if ( $cluster['l'] >= $level ) {
					array_unshift( $run, $cluster );
				} else {
					$out = array_merge( $out, $run, array( $cluster ) );
					$run = array();
				}
			}

			$line = array_merge( $out, $run );
		}

		return $line;
	}
}
