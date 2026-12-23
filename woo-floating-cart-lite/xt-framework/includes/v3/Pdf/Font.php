<?php
/**
 * A TrueType font inside a PDF.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Pdf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Fonts of several megabytes are read piece by piece, which WP_Filesystem cannot do.

/**
 * Reads a TrueType font (.ttf, or one font of a .ttc) piece by piece and writes the subset a document used.
 *
 * OpenType fonts with PostScript outlines (most .otf files) are not supported.
 */
class Font {

	/**
	 * File handle.
	 *
	 * @var resource
	 */
	protected $file;

	/**
	 * Tables: tag => [offset, length].
	 *
	 * @var array
	 */
	protected $tables = array();

	/**
	 * Units per em.
	 *
	 * @var int
	 */
	protected $units = 1000;

	/**
	 * Heights, in thousandths of the size.
	 *
	 * @var int
	 */
	public $ascent = 800;

	/**
	 * Depth under the baseline, negative.
	 *
	 * @var int
	 */
	public $descent = -200;

	/**
	 * Height of capitals.
	 *
	 * @var int
	 */
	public $capital = 700;

	/**
	 * Box around every glyph.
	 *
	 * @var int[]
	 */
	public $box = array( 0, 0, 1000, 1000 );

	/**
	 * PostScript name.
	 *
	 * @var string
	 */
	public $name = 'Font';

	/**
	 * Number of glyphs.
	 *
	 * @var int
	 */
	protected $glyphs = 0;

	/**
	 * Number of widths in hmtx.
	 *
	 * @var int
	 */
	protected $widths = 0;

	/**
	 * Whether loca is in 32 bits.
	 *
	 * @var bool
	 */
	protected $long = false;

	/**
	 * Character table and its format.
	 *
	 * @var array [format, bytes]
	 */
	protected $cmap = array( 0, '' );

	/**
	 * Looked-up characters.
	 *
	 * @var array<int,int>
	 */
	protected $found = array();

	/**
	 * Looked-up widths.
	 *
	 * @var array<int,int>
	 */
	protected $known = array();

	/**
	 * Characters used: "glyph:text" => id in the document.
	 *
	 * @var array<string,int>
	 */
	protected $used = array();

	/**
	 * Glyph and text per id. 0 is the box for what is missing.
	 *
	 * @var array[]
	 */
	protected $ids = array( array( 0, '' ) );

	/**
	 * Open a font.
	 *
	 * @param string $path  File.
	 * @param int    $index Which font of a .ttc.
	 * @return Font|\WP_Error
	 */
	public static function open( $path, $index = 0 ) {

		$path = (string) $path;

		if ( '' === $path || false !== strpos( $path, '://' ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return new \WP_Error( 'xtfw_pdf_font', __( 'The font file cannot be read.', 'xt-framework' ), $path );
		}

		$font = new self();
		$why  = $font->read( $path, (int) $index );

		return '' === $why ? $font : new \WP_Error( 'xtfw_pdf_font', $why, $path );
	}

	/**
	 * Close the file.
	 */
	public function __destruct() {

		if ( is_resource( $this->file ) ) {
			fclose( $this->file );
		}
	}

	/**
	 * Read the font's own tables.
	 *
	 * @param string $path  File.
	 * @param int    $index Font in a collection.
	 * @return string Why not, or ''.
	 */
	protected function read( $path, $index ) {

		$broken     = __( 'The font file is not a complete TrueType font.', 'xt-framework' );
		$this->file = fopen( $path, 'rb' );
		$start      = 0;
		$kind       = $this->bytes( 0, 4 );

		if ( 'ttcf' === $kind ) {
			$start = self::u32( $this->bytes( 12 + 4 * max( 0, $index ), 4 ), 0 );
			$kind  = $this->bytes( $start, 4 );
		}

		if ( 'OTTO' === $kind ) {
			return __( 'This font has PostScript outlines (.otf). Use a TrueType font (.ttf).', 'xt-framework' );
		}

		if ( "\x00\x01\x00\x00" !== $kind && 'true' !== $kind ) {
			return $broken;
		}

		$count = self::u16( $this->bytes( $start + 4, 2 ), 0 );
		$list  = $this->bytes( $start + 12, 16 * $count );

		$count = min( $count, (int) ( strlen( $list ) / 16 ) );

		for ( $i = 0; $i < $count; $i++ ) {
			$this->tables[ substr( $list, 16 * $i, 4 ) ] = array( self::u32( $list, 16 * $i + 8 ), self::u32( $list, 16 * $i + 12 ) );
		}

		foreach ( array( 'head', 'hhea', 'hmtx', 'maxp', 'loca', 'glyf', 'cmap' ) as $tag ) {
			if ( empty( $this->tables[ $tag ][1] ) ) {
				return $broken;
			}
		}

		$head = $this->table( 'head' );
		$hhea = $this->table( 'hhea' );

		if ( strlen( $head ) < 54 || strlen( $hhea ) < 36 ) {
			return $broken;
		}

		$this->units   = max( 1, self::u16( $head, 18 ) );
		$this->long    = 1 === self::u16( $head, 50 );
		$this->glyphs  = self::u16( $this->bytes( $this->tables['maxp'][0] + 4, 2 ), 0 );
		$this->widths  = max( 1, self::u16( $hhea, 34 ) );
		$this->ascent  = $this->scale( self::s16( $hhea, 4 ) );
		$this->descent = $this->scale( self::s16( $hhea, 6 ) );
		$this->capital = $this->ascent;
		$this->box     = array( $this->scale( self::s16( $head, 36 ) ), $this->scale( self::s16( $head, 38 ) ), $this->scale( self::s16( $head, 40 ) ), $this->scale( self::s16( $head, 42 ) ) );

		$os2 = isset( $this->tables['OS/2'] ) ? $this->table( 'OS/2' ) : '';

		if ( strlen( $os2 ) >= 10 && 2 === ( self::u16( $os2, 8 ) & 0x0F ) ) {
			return __( 'The maker of this font does not allow it to be put in documents.', 'xt-framework' );
		}

		if ( strlen( $os2 ) >= 90 && self::u16( $os2, 0 ) >= 2 && self::s16( $os2, 88 ) > 0 ) {
			$this->capital = $this->scale( self::s16( $os2, 88 ) );
		}

		$this->name = $this->read_name();

		return $this->read_cmap() ? '' : $broken;
	}

	/**
	 * PostScript name, or one made from the file.
	 *
	 * @return string
	 */
	protected function read_name() {

		$table = isset( $this->tables['name'] ) ? $this->table( 'name' ) : '';

		if ( strlen( $table ) > 6 ) {

			$count = min( self::u16( $table, 2 ), (int) ( ( strlen( $table ) - 6 ) / 12 ) );
			$texts = self::u16( $table, 4 );

			for ( $i = 0; $i < $count; $i++ ) {
				$at = 6 + 12 * $i;
				if ( 6 === self::u16( $table, $at + 6 ) ) {
					$name = preg_replace( '/[^A-Za-z0-9-]/', '', substr( $table, $texts + self::u16( $table, $at + 10 ), self::u16( $table, $at + 8 ) ) );
					if ( '' !== $name ) {
						return substr( $name, 0, 60 );
					}
				}
			}
		}

		return 'Font' . $this->glyphs;
	}

	/**
	 * Pick the character table.
	 *
	 * @return bool
	 */
	protected function read_cmap() {

		$at    = $this->tables['cmap'][0];
		$count = self::u16( $this->bytes( $at + 2, 2 ), 0 );
		$list  = $this->bytes( $at + 4, 8 * $count );
		$count = min( $count, (int) ( strlen( $list ) / 8 ) );
		$best  = 0;

		for ( $i = 0; $i < $count; $i++ ) {

			$platform = self::u16( $list, 8 * $i );
			$encoding = self::u16( $list, 8 * $i + 2 );
			$offset   = $at + self::u32( $list, 8 * $i + 4 );

			if ( ( 3 !== $platform || ( 1 !== $encoding && 10 !== $encoding ) ) && 0 !== $platform ) {
				continue;
			}

			$format = self::u16( $this->bytes( $offset, 2 ), 0 );

			if ( 12 === $format && $best < 12 ) {
				$this->cmap = array( 12, $this->bytes( $offset, min( 8000000, self::u32( $this->bytes( $offset + 4, 4 ), 0 ) ) ) );
				$best       = 12;
			} elseif ( 4 === $format && $best < 4 ) {
				$this->cmap = array( 4, $this->bytes( $offset, self::u16( $this->bytes( $offset + 2, 2 ), 0 ) ) );
				$best       = 4;
			}
		}

		return $best > 0;
	}

	/**
	 * Glyph of a character.
	 *
	 * @param int $cp Code point.
	 * @return int 0 = the font does not have it.
	 */
	public function glyph( $cp ) {

		if ( ! isset( $this->found[ $cp ] ) ) {
			$glyph              = 12 === $this->cmap[0] ? $this->glyph_12( $cp ) : $this->glyph_4( $cp );
			$this->found[ $cp ] = $glyph < $this->glyphs ? $glyph : 0;
		}

		return $this->found[ $cp ];
	}

	/**
	 * Look up in format 12.
	 *
	 * @param int $cp Code point.
	 * @return int
	 */
	protected function glyph_12( $cp ) {

		$map  = $this->cmap[1];
		$low  = 0;
		$high = min( self::u32( $map, 12 ), (int) ( ( strlen( $map ) - 16 ) / 12 ) ) - 1;

		while ( $low <= $high ) {
			$mid = ( $low + $high ) >> 1;
			$at  = 16 + 12 * $mid;
			if ( $cp < self::u32( $map, $at ) ) {
				$high = $mid - 1;
			} elseif ( $cp > self::u32( $map, $at + 4 ) ) {
				$low = $mid + 1;
			} else {
				return self::u32( $map, $at + 8 ) + $cp - self::u32( $map, $at );
			}
		}

		return 0;
	}

	/**
	 * Look up in format 4.
	 *
	 * @param int $cp Code point.
	 * @return int
	 */
	protected function glyph_4( $cp ) {

		if ( $cp > 0xFFFF ) {
			return 0;
		}

		$map  = $this->cmap[1];
		$two  = self::u16( $map, 6 );
		$low  = 0;
		$high = $two / 2 - 1;

		while ( $low < $high ) {
			$mid = ( $low + $high ) >> 1;
			if ( self::u16( $map, 14 + 2 * $mid ) < $cp ) {
				$low = $mid + 1;
			} else {
				$high = $mid;
			}
		}

		$first = self::u16( $map, 16 + $two + 2 * $low );

		if ( $cp < $first || $cp > self::u16( $map, 14 + 2 * $low ) ) {
			return 0;
		}

		$delta = self::u16( $map, 16 + 2 * $two + 2 * $low );
		$place = 16 + 3 * $two + 2 * $low;
		$range = self::u16( $map, $place );

		if ( 0 === $range ) {
			return ( $cp + $delta ) & 0xFFFF;
		}

		$glyph = self::u16( $map, $place + $range + 2 * ( $cp - $first ) );

		return $glyph ? ( $glyph + $delta ) & 0xFFFF : 0;
	}

	/**
	 * Width of a glyph, in thousandths of the size.
	 *
	 * @param int $glyph Glyph.
	 * @return int
	 */
	public function width( $glyph ) {

		if ( ! isset( $this->known[ $glyph ] ) ) {
			$this->known[ $glyph ] = $this->scale( self::u16( $this->bytes( $this->tables['hmtx'][0] + 4 * min( $glyph, $this->widths - 1 ), 2 ), 0 ) );
		}

		return $this->known[ $glyph ];
	}

	/**
	 * Box of a glyph, in thousandths of the size.
	 *
	 * @param int $glyph Glyph.
	 * @return int[]|null Left, bottom, right, top; null for an empty glyph.
	 */
	public function bounds( $glyph ) {

		$data = $this->outline( $glyph, 10 );

		if ( strlen( $data ) < 10 ) {
			return null;
		}

		return array( $this->scale( self::s16( $data, 2 ) ), $this->scale( self::s16( $data, 4 ) ), $this->scale( self::s16( $data, 6 ) ), $this->scale( self::s16( $data, 8 ) ) );
	}

	/**
	 * Note a glyph as used.
	 *
	 * @param int    $glyph Glyph.
	 * @param string $text  The text it stands for.
	 * @return string Its id in the document, four hexadecimal digits.
	 */
	public function mark( $glyph, $text ) {

		if ( 0 === $glyph ) {
			return '0000';
		}

		$key = $glyph . ':' . $text;

		if ( ! isset( $this->used[ $key ] ) ) {
			$this->used[ $key ] = count( $this->ids );
			$this->ids[]        = array( $glyph, $text );
		}

		return sprintf( '%04X', $this->used[ $key ] );
	}

	/**
	 * The /W array: widths of the ids used.
	 *
	 * @return string
	 */
	public function pdf_widths() {

		$out = array();

		foreach ( $this->ids as $one ) {
			$out[] = $this->width( $one[0] );
		}

		return '[0 [' . implode( ' ', $out ) . ']]';
	}

	/**
	 * The /ToUnicode map: which text each id stands for.
	 *
	 * @return string
	 */
	public function pdf_unicode() {

		$lines = array();

		foreach ( $this->ids as $id => $one ) {
			if ( '' !== $one[1] ) {
				$lines[] = sprintf( '<%04X> <%s>', $id, self::utf16( $one[1] ) );
			}
		}

		$out = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";

		foreach ( array_chunk( $lines, 100 ) as $part ) {
			$out .= count( $part ) . " beginbfchar\n" . implode( "\n", $part ) . "\nendbfchar\n";
		}

		return $out . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend";
	}

	/**
	 * Text as UTF-16, in hexadecimal.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function utf16( $text ) {

		$out = '';

		foreach ( Text::points( $text ) as $cp ) {
			$out .= $cp < 0x10000 ? sprintf( '%04X', $cp ) : sprintf( '%04X%04X', 0xD800 | ( $cp - 0x10000 ) >> 10, 0xDC00 | ( $cp - 0x10000 ) & 0x3FF );
		}

		return $out;
	}

	/**
	 * The font with only the glyphs used; glyph n is id n.
	 *
	 * @return string
	 */
	public function subset() {

		$list = array_column( $this->ids, 0 );
		$new  = array();
		$glyf = '';
		$loca = array( 0 );
		$hmtx = '';

		foreach ( $list as $id => $glyph ) {
			$new += array( $glyph => $id );
		}

		// Parts of composite glyphs are added at the end while the list is walked.
		for ( $id = 0; $id < count( $list ); $id++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall,Squiz.PHP.DisallowSizeFunctionsInLoops -- The list grows.

			$data = $this->outline( $list[ $id ] );

			if ( strlen( $data ) >= 10 && self::s16( $data, 0 ) < 0 ) {

				$at  = 10;
				$end = strlen( $data ) - 4;

				do {
					$flags = self::u16( $data, $at );
					$part  = self::u16( $data, $at + 2 );

					if ( ! isset( $new[ $part ] ) ) {
						$new[ $part ] = count( $list );
						$list[]       = $part;
					}

					$data = substr_replace( $data, pack( 'n', $new[ $part ] ), $at + 2, 2 );
					$at  += 4 + ( $flags & 0x01 ? 4 : 2 );

					if ( $flags & 0x08 ) {
						$at += 2;
					} elseif ( $flags & 0x40 ) {
						$at += 4;
					} elseif ( $flags & 0x80 ) {
						$at += 8;
					}
				} while ( ( $flags & 0x20 ) && $at <= $end );
			}

			$glyf  .= $data . str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
			$loca[] = strlen( $glyf );
			$glyph  = $list[ $id ];
			$hmtx  .= $this->bytes( $this->tables['hmtx'][0] + 4 * min( $glyph, $this->widths - 1 ), 2 );
			$hmtx  .= $glyph < $this->widths ? $this->bytes( $this->tables['hmtx'][0] + 4 * $glyph + 2, 2 ) : str_pad( $this->bytes( $this->tables['hmtx'][0] + 4 * $this->widths + 2 * ( $glyph - $this->widths ), 2 ), 2, "\0" );
		}

		$count  = pack( 'n', count( $list ) );
		$tables = array(
			'glyf' => $glyf,
			'head' => substr_replace( substr_replace( $this->table( 'head' ), "\0\0\0\0", 8, 4 ), "\0\1", 50, 2 ),
			'hhea' => substr_replace( $this->table( 'hhea' ), $count, 34, 2 ),
			'hmtx' => $hmtx,
			'loca' => pack( 'N*', ...$loca ),
			'maxp' => substr_replace( $this->table( 'maxp' ), $count, 4, 2 ),
		);

		foreach ( array( 'cvt ', 'fpgm', 'prep' ) as $tag ) {
			if ( ! empty( $this->tables[ $tag ][1] ) ) {
				$tables[ $tag ] = $this->table( $tag );
			}
		}

		ksort( $tables );

		$n     = count( $tables );
		$power = (int) floor( log( $n, 2 ) );
		$head  = "\0\1\0\0" . pack( 'n4', $n, 16 << $power, $power, 16 * $n - ( 16 << $power ) );
		$body  = '';
		$place = 0;

		foreach ( $tables as $tag => $data ) {
			if ( 'head' === $tag ) {
				$place = 12 + 16 * $n + strlen( $body );
			}
			$head .= $tag . pack( 'N3', self::sum( $data ), 12 + 16 * $n + strlen( $body ), strlen( $data ) );
			$body .= $data . str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
		}

		return substr_replace( $head . $body, pack( 'N', ( 0xB1B0AFBA - self::sum( $head . $body ) ) & 0xFFFFFFFF ), $place + 8, 4 );
	}

	/**
	 * Checksum of a table.
	 *
	 * @param string $data Bytes.
	 * @return int
	 */
	protected static function sum( $data ) {

		$sum = 0;

		foreach ( str_split( $data . str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 ), 65536 ) as $part ) {
			$sum = ( $sum + array_sum( unpack( 'N*', $part ) ) ) & 0xFFFFFFFF;
		}

		return $sum;
	}

	/**
	 * Outline of a glyph.
	 *
	 * @param int $glyph Glyph.
	 * @param int $limit Read at most this many bytes.
	 * @return string
	 */
	protected function outline( $glyph, $limit = 0 ) {

		if ( $glyph < 0 || $glyph >= $this->glyphs ) {
			return '';
		}

		$loca = $this->tables['loca'][0];

		if ( $this->long ) {
			$pair = $this->bytes( $loca + 4 * $glyph, 8 );
			$from = self::u32( $pair, 0 );
			$to   = self::u32( $pair, 4 );
		} else {
			$pair = $this->bytes( $loca + 2 * $glyph, 4 );
			$from = 2 * self::u16( $pair, 0 );
			$to   = 2 * self::u16( $pair, 2 );
		}

		if ( $to <= $from || $to > $this->tables['glyf'][1] ) {
			return '';
		}

		return $this->bytes( $this->tables['glyf'][0] + $from, $limit ? min( $limit, $to - $from ) : $to - $from );
	}

	/**
	 * A whole table.
	 *
	 * @param string $tag Table.
	 * @return string
	 */
	protected function table( $tag ) {
		return $this->bytes( $this->tables[ $tag ][0], $this->tables[ $tag ][1] );
	}

	/**
	 * Bytes of the file.
	 *
	 * @param int $at     Offset.
	 * @param int $length Length.
	 * @return string
	 */
	protected function bytes( $at, $length ) {

		if ( $length <= 0 || 0 !== fseek( $this->file, $at ) ) {
			return '';
		}

		return (string) stream_get_contents( $this->file, $length );
	}

	/**
	 * Font units to thousandths.
	 *
	 * @param int $value Units.
	 * @return int
	 */
	protected function scale( $value ) {
		return (int) round( $value * 1000 / $this->units );
	}

	/**
	 * Unsigned 16 bits; 0 past the end.
	 *
	 * @param string $data Bytes.
	 * @param int    $at   Offset.
	 * @return int
	 */
	protected static function u16( $data, $at ) {
		return isset( $data[ $at + 1 ] ) ? ord( $data[ $at ] ) << 8 | ord( $data[ $at + 1 ] ) : 0;
	}

	/**
	 * Signed 16 bits.
	 *
	 * @param string $data Bytes.
	 * @param int    $at   Offset.
	 * @return int
	 */
	protected static function s16( $data, $at ) {

		$value = self::u16( $data, $at );

		return $value >= 0x8000 ? $value - 0x10000 : $value;
	}

	/**
	 * Unsigned 32 bits.
	 *
	 * @param string $data Bytes.
	 * @param int    $at   Offset.
	 * @return int
	 */
	protected static function u32( $data, $at ) {
		return self::u16( $data, $at ) * 65536 + self::u16( $data, $at + 2 );
	}
}
