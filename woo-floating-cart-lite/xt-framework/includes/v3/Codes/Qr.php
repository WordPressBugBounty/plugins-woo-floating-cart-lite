<?php
/**
 * QR code encoder (ISO/IEC 18004, model 2).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Codes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text to a grid of dark and light modules: byte mode, versions 1 to 40, error correction L to H.
 * Written from the standard. Use it through XTFW\Codes.
 */
class Qr {

	const LEVELS = array(
		'L' => 0,
		'M' => 1,
		'Q' => 2,
		'H' => 3,
	);

	/**
	 * Level bits in the format information.
	 */
	const FORMAT = array( 1, 0, 3, 2 );

	/**
	 * Error correction codewords per block, per level, versions 1 to 40.
	 */
	const ECC = array(
		array( 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
		array( 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28 ),
		array( 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
		array( 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30 ),
	);

	/**
	 * Error correction blocks, per level, versions 1 to 40.
	 */
	const BLOCKS = array(
		array( 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25 ),
		array( 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49 ),
		array( 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68 ),
		array( 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81 ),
	);

	/**
	 * Powers and logarithms in GF(256), polynomial 0x11D.
	 *
	 * @var array|null
	 */
	protected static $field;

	/**
	 * Modules, rows of 0 and 1.
	 *
	 * @var int[][]
	 */
	protected $grid = array();

	/**
	 * Modules that carry no data.
	 *
	 * @var bool[][]
	 */
	protected $fixed = array();

	/**
	 * Side in modules.
	 *
	 * @var int
	 */
	protected $size;

	/**
	 * Encode.
	 *
	 * @param string $text Text (bytes; UTF-8 for anything beyond ASCII).
	 * @param array  $args `ecc` (L, M, Q, H; default M), `boost` (true: a higher level when it fits the same size),
	 *                     `min_version`, `max_version`, `mask` (0 to 7; default: the best one).
	 * @return array|null `version`, `ecc`, `mask`, `size`, `rows` (strings of 0 and 1); null when it does not fit.
	 */
	public static function encode( $text, array $args = array() ) {

		$text  = (string) $text;
		$level = isset( $args['ecc'], self::LEVELS[ $args['ecc'] ] ) ? self::LEVELS[ $args['ecc'] ] : 1;
		$max   = isset( $args['max_version'] ) ? min( 40, max( 1, (int) $args['max_version'] ) ) : 40;
		$bytes = strlen( $text );
		$fits  = function ( $version, $level ) use ( $bytes ) {
			return 4 + ( $version < 10 ? 8 : 16 ) + $bytes * 8 <= self::data_codewords( $version, $level ) * 8;
		};

		$version = isset( $args['min_version'] ) ? max( 1, (int) $args['min_version'] ) : 1;

		while ( $version <= $max && ! $fits( $version, $level ) ) {
			++$version;
		}

		if ( $version > $max ) {
			return null;
		}

		if ( ! isset( $args['boost'] ) || $args['boost'] ) {
			while ( $level < 3 && $fits( $version, $level + 1 ) ) {
				++$level;
			}
		}

		$self = new self();
		$mask = $self->draw( $version, $level, self::codewords( $text, $version, $level ), isset( $args['mask'] ) ? (int) $args['mask'] & 7 : -1 );

		return array(
			'version' => $version,
			'ecc'     => (string) array_search( $level, self::LEVELS, true ),
			'mask'    => $mask,
			'size'    => $self->size,
			'rows'    => array_map( 'implode', $self->grid ),
		);
	}

	/**
	 * Modules left for codewords in a version, in bits.
	 *
	 * @param int $version Version.
	 * @return int
	 */
	protected static function raw_modules( $version ) {

		$total = ( 16 * $version + 128 ) * $version + 64;

		if ( $version >= 2 ) {
			$align  = intdiv( $version, 7 ) + 2;
			$total -= ( 25 * $align - 10 ) * $align - 55;
			if ( $version >= 7 ) {
				$total -= 36;
			}
		}

		return $total;
	}

	/**
	 * Codewords for data.
	 *
	 * @param int $version Version.
	 * @param int $level   Level.
	 * @return int
	 */
	protected static function data_codewords( $version, $level ) {
		return intdiv( self::raw_modules( $version ), 8 ) - self::ECC[ $level ][ $version - 1 ] * self::BLOCKS[ $level ][ $version - 1 ];
	}

	/**
	 * Data and error correction codewords in the order they are placed.
	 *
	 * @param string $text    Text.
	 * @param int    $version Version.
	 * @param int    $level   Level.
	 * @return int[]
	 */
	protected static function codewords( $text, $version, $level ) {

		$room = self::data_codewords( $version, $level );
		$bits = '0100' . str_pad( decbin( strlen( $text ) ), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT );

		foreach ( str_split( $text ) as $char ) {
			$bits .= '' === $char ? '' : str_pad( decbin( ord( $char ) ), 8, '0', STR_PAD_LEFT );
		}

		$bits .= str_repeat( '0', min( 4, $room * 8 - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );

		for ( $pad = 0xEC, $n = count( $data ); $n < $room; $n++, $pad ^= 0xFD ) {
			$data[] = $pad;
		}

		$blocks  = self::BLOCKS[ $level ][ $version - 1 ];
		$ecc     = self::ECC[ $level ][ $version - 1 ];
		$all     = intdiv( self::raw_modules( $version ), 8 );
		$short   = $blocks - $all % $blocks;
		$length  = intdiv( $all, $blocks ) - $ecc;
		$divisor = self::divisor( $ecc );
		$parts   = array();
		$checks  = array();
		$from    = 0;

		for ( $i = 0; $i < $blocks; $i++ ) {
			$part     = array_slice( $data, $from, $length + ( $i < $short ? 0 : 1 ) );
			$from    += count( $part );
			$parts[]  = $part;
			$checks[] = self::remainder( $part, $divisor );
		}

		$out = array();

		for ( $i = 0; $i <= $length; $i++ ) {
			foreach ( $parts as $part ) {
				if ( isset( $part[ $i ] ) ) {
					$out[] = $part[ $i ];
				}
			}
		}

		for ( $i = 0; $i < $ecc; $i++ ) {
			foreach ( $checks as $check ) {
				$out[] = $check[ $i ];
			}
		}

		return $out;
	}

	/**
	 * Tables of GF(256).
	 *
	 * @return array `[ powers, logarithms ]`.
	 */
	protected static function field() {

		if ( ! self::$field ) {

			$exp = array();
			$log = array();
			$x   = 1;

			for ( $i = 0; $i < 255; $i++ ) {
				$exp[ $i ]       = $x;
				$exp[ $i + 255 ] = $x;
				$log[ $x ]       = $i;
				$x             <<= 1;
				$x              ^= $x > 255 ? 0x11D : 0;
			}

			self::$field = array( $exp, $log );
		}

		return self::$field;
	}

	/**
	 * Reed-Solomon generator polynomial (without its leading 1).
	 *
	 * @param int $degree Degree.
	 * @return int[]
	 */
	protected static function divisor( $degree ) {

		list( $exp, $log )  = self::field();
		$out                = array_fill( 0, $degree, 0 );
		$out[ $degree - 1 ] = 1;

		for ( $i = 0; $i < $degree; $i++ ) {
			for ( $k = 0; $k < $degree; $k++ ) {
				$out[ $k ] = ( $out[ $k ] ? $exp[ $log[ $out[ $k ] ] + $i ] : 0 ) ^ ( isset( $out[ $k + 1 ] ) ? $out[ $k + 1 ] : 0 );
			}
		}

		return $out;
	}

	/**
	 * Error correction codewords of a block.
	 *
	 * @param int[] $data    Data.
	 * @param int[] $divisor Generator.
	 * @return int[]
	 */
	protected static function remainder( array $data, array $divisor ) {

		list( $exp, $log ) = self::field();
		$out               = array_fill( 0, count( $divisor ), 0 );

		foreach ( $data as $byte ) {

			$factor = $byte ^ array_shift( $out );
			$out[]  = 0;

			if ( $factor ) {
				foreach ( $divisor as $i => $value ) {
					$out[ $i ] ^= $value ? $exp[ $log[ $value ] + $log[ $factor ] ] : 0;
				}
			}
		}

		return $out;
	}

	/**
	 * Draw everything.
	 *
	 * @param int   $version Version.
	 * @param int   $level   Level.
	 * @param int[] $words   Codewords.
	 * @param int   $mask    Mask, -1 = the best one.
	 * @return int The mask used.
	 */
	protected function draw( $version, $level, array $words, $mask ) {

		$this->size  = $version * 4 + 17;
		$this->grid  = array_fill( 0, $this->size, array_fill( 0, $this->size, 0 ) );
		$this->fixed = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
		$last        = $this->size - 1;

		// Timing.
		for ( $i = 0; $i < $this->size; $i++ ) {
			$this->set( 6, $i, 1 - $i % 2 );
			$this->set( $i, 6, 1 - $i % 2 );
		}

		// Finders with their separators.
		foreach ( array( array( 3, 3 ), array( $last - 3, 3 ), array( 3, $last - 3 ) ) as $center ) {
			for ( $dy = -4; $dy <= 4; $dy++ ) {
				for ( $dx = -4; $dx <= 4; $dx++ ) {
					$x = $center[0] + $dx;
					$y = $center[1] + $dy;
					if ( $x >= 0 && $x <= $last && $y >= 0 && $y <= $last ) {
						$ring = max( abs( $dx ), abs( $dy ) );
						$this->set( $x, $y, 2 !== $ring && 4 !== $ring ? 1 : 0 );
					}
				}
			}
		}

		// Alignment.
		$spots = self::alignment( $version );
		$count = count( $spots );

		foreach ( $spots as $i => $x ) {
			foreach ( $spots as $k => $y ) {
				if ( in_array( array( $i, $k ), array( array( 0, 0 ), array( 0, $count - 1 ), array( $count - 1, 0 ) ), true ) ) { // The finders are there.
					continue;
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$ring = max( abs( $dx ), abs( $dy ) );
						$this->set( $x + $dx, $y + $dy, 1 === $ring ? 0 : 1 );
					}
				}
			}
		}

		$this->format( $level, 0 );
		$this->version( $version );
		$this->place( $words );

		if ( $mask < 0 ) {

			$best = PHP_INT_MAX;

			for ( $try = 0; $try < 8; $try++ ) {

				$this->mask( $try );
				$this->format( $level, $try );
				$points = $this->penalty();

				if ( $points < $best ) {
					$best = $points;
					$mask = $try;
				}

				$this->mask( $try ); // Undone by doing it again.
			}
		}

		$this->mask( $mask );
		$this->format( $level, $mask );

		return $mask;
	}

	/**
	 * Set a module that carries no data.
	 *
	 * @param int $x    Column.
	 * @param int $y    Row.
	 * @param int $dark Dark.
	 * @return void
	 */
	protected function set( $x, $y, $dark ) {
		$this->grid[ $y ][ $x ]  = $dark;
		$this->fixed[ $y ][ $x ] = true;
	}

	/**
	 * Centres of the alignment patterns.
	 *
	 * @param int $version Version.
	 * @return int[]
	 */
	protected static function alignment( $version ) {

		if ( 1 === $version ) {
			return array();
		}

		$count = intdiv( $version, 7 ) + 2;
		$step  = intdiv( $version * 8 + $count * 3 + 5, $count * 4 - 4 ) * 2;
		$out   = array();

		for ( $i = 0, $at = $version * 4 + 10; $i < $count - 1; $i++, $at -= $step ) {
			array_unshift( $out, $at );
		}

		array_unshift( $out, 6 );

		return $out;
	}

	/**
	 * Format information, twice, and the dark module.
	 *
	 * @param int $level Level.
	 * @param int $mask  Mask.
	 * @return void
	 */
	protected function format( $level, $mask ) {

		$data = self::FORMAT[ $level ] << 3 | $mask;
		$rest = $data;

		for ( $i = 0; $i < 10; $i++ ) {
			$rest = ( $rest << 1 ) ^ ( ( $rest >> 9 ) * 0x537 );
		}

		$bits = ( $data << 10 | $rest ) ^ 0x5412;

		for ( $i = 0; $i < 15; $i++ ) {

			$bit = $bits >> $i & 1;

			// Around the top left finder.
			if ( $i < 6 ) {
				$this->set( 8, $i, $bit );
			} elseif ( $i < 8 ) {
				$this->set( 8, $i + 1, $bit );
			} elseif ( 8 === $i ) {
				$this->set( 7, 8, $bit );
			} else {
				$this->set( 14 - $i, 8, $bit );
			}

			// Beside the other two.
			if ( $i < 8 ) {
				$this->set( $this->size - 1 - $i, 8, $bit );
			} else {
				$this->set( 8, $this->size - 15 + $i, $bit );
			}
		}

		$this->set( 8, $this->size - 8, 1 );
	}

	/**
	 * Version information (7 and up), twice.
	 *
	 * @param int $version Version.
	 * @return void
	 */
	protected function version( $version ) {

		if ( $version < 7 ) {
			return;
		}

		$rest = $version;

		for ( $i = 0; $i < 12; $i++ ) {
			$rest = ( $rest << 1 ) ^ ( ( $rest >> 11 ) * 0x1F25 );
		}

		$bits = $version << 12 | $rest;

		for ( $i = 0; $i < 18; $i++ ) {
			$a = $this->size - 11 + $i % 3;
			$b = intdiv( $i, 3 );
			$this->set( $a, $b, $bits >> $i & 1 );
			$this->set( $b, $a, $bits >> $i & 1 );
		}
	}

	/**
	 * Place the codewords in the zigzag.
	 *
	 * @param int[] $words Codewords.
	 * @return void
	 */
	protected function place( array $words ) {

		$i     = 0;
		$total = count( $words ) * 8;

		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {

			if ( 6 === $right ) {
				$right = 5;
			}

			$up = 0 === ( ( $right + 1 ) & 2 );

			for ( $step = 0; $step < $this->size; $step++ ) {
				$y = $up ? $this->size - 1 - $step : $step;
				for ( $x = $right; $x > $right - 2; $x-- ) {
					if ( ! $this->fixed[ $y ][ $x ] && $i < $total ) {
						$this->grid[ $y ][ $x ] = $words[ $i >> 3 ] >> ( 7 - ( $i & 7 ) ) & 1;
						++$i;
					}
				}
			}
		}
	}

	/**
	 * Flip the data modules by a mask.
	 *
	 * @param int $mask Mask.
	 * @return void
	 */
	protected function mask( $mask ) {

		for ( $y = 0; $y < $this->size; $y++ ) {
			for ( $x = 0; $x < $this->size; $x++ ) {

				if ( $this->fixed[ $y ][ $x ] ) {
					continue;
				}

				switch ( $mask ) {
					case 0:
						$flip = ( $x + $y ) % 2;
						break;
					case 1:
						$flip = $y % 2;
						break;
					case 2:
						$flip = $x % 3;
						break;
					case 3:
						$flip = ( $x + $y ) % 3;
						break;
					case 4:
						$flip = ( intdiv( $x, 3 ) + intdiv( $y, 2 ) ) % 2;
						break;
					case 5:
						$flip = $x * $y % 2 + $x * $y % 3;
						break;
					case 6:
						$flip = ( $x * $y % 2 + $x * $y % 3 ) % 2;
						break;
					default:
						$flip = ( ( $x + $y ) % 2 + $x * $y % 3 ) % 2;
				}

				if ( 0 === $flip ) {
					$this->grid[ $y ][ $x ] ^= 1;
				}
			}
		}
	}

	/**
	 * How hard the grid is to read (lower is better).
	 *
	 * @return int
	 */
	protected function penalty() {

		$points = 0;
		$dark   = 0;
		$rows   = array_map( 'implode', $this->grid );
		$lines  = $rows;

		for ( $x = 0; $x < $this->size; $x++ ) {
			$lines[] = implode( '', array_column( $this->grid, $x ) );
		}

		foreach ( $lines as $line ) {

			// Runs of five or more.
			preg_match_all( '/0{5,}|1{5,}/', $line, $runs );
			foreach ( $runs[0] as $run ) {
				$points += strlen( $run ) - 2;
			}

			// Looks like a finder: 1011101 with four light modules on a side (the edge counts as light).
			$wide    = '0000' . $line . '0000';
			$points += 40 * ( preg_match_all( '/(?=10111010000)/', $wide ) + preg_match_all( '/(?=00001011101)/', $wide ) );
		}

		foreach ( $rows as $y => $row ) {

			$dark += substr_count( $row, '1' );

			if ( isset( $rows[ $y + 1 ] ) ) {
				$next = $rows[ $y + 1 ];
				for ( $x = 0; $x < $this->size - 1; $x++ ) {
					if ( $row[ $x ] === $row[ $x + 1 ] && $row[ $x ] === $next[ $x ] && $row[ $x ] === $next[ $x + 1 ] ) {
						$points += 3;
					}
				}
			}
		}

		$total = $this->size * $this->size;

		return $points + 10 * (int) floor( abs( $dark * 20 - $total * 10 ) / $total );
	}
}
