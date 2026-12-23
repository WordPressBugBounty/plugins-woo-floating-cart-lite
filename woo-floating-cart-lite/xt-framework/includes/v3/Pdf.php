<?php
/**
 * PDF documents.
 *
 * @package XTFW_Framework
 */

namespace XTFW;

use XTFW\Pdf\Font;
use XTFW\Pdf\Image;
use XTFW\Pdf\Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A small PDF writer: pages, text that can be selected and searched, pictures, lines, QR codes.
 *
 *     $pdf = new Pdf( array( 'size' => 'A4', 'title' => $title ) );
 *     $pdf->page();
 *     $y = $pdf->box( 15, 15, 120, $title, array( 'size' => 18, 'bold' => true ) );
 *     $pdf->qr( $code, 150, 15, 45 );
 *     $bytes = $pdf->output();
 *
 * Everything is in millimetres from the top left corner of the page; type sizes are in points.
 * The bundled font (DejaVu Sans) has Latin, Greek, Cyrillic, Armenian, Georgian, Hebrew and Arabic
 * letters. For Chinese, Japanese, Korean and others give a TrueType font: `fonts.fallback`, or the
 * filter `xtfw_pdf_fonts`. Only the letters used go into the file.
 */
class Pdf {

	/**
	 * Points in a millimetre.
	 */
	const MM = 2.834645669;

	/**
	 * Page sizes, in millimetres.
	 */
	const SIZES = array(
		'A3'     => array( 297, 420 ),
		'A4'     => array( 210, 297 ),
		'A5'     => array( 148, 210 ),
		'A6'     => array( 105, 148 ),
		'Letter' => array( 215.9, 279.4 ),
		'Legal'  => array( 215.9, 355.6 ),
	);

	/**
	 * Settings.
	 *
	 * @var array
	 */
	protected $args;

	/**
	 * Pages: `w`, `h` (mm), `body`, `links`.
	 *
	 * @var array[]
	 */
	protected $pages = array();

	/**
	 * Page being drawn on.
	 *
	 * @var int
	 */
	protected $at = -1;

	/**
	 * Where write() and row() go on, in mm.
	 *
	 * @var float
	 */
	protected $y = 0;

	/**
	 * Fonts opened: path => Font, or false when refused.
	 *
	 * @var array
	 */
	protected $fonts = array();

	/**
	 * Paths by use: `regular`, `bold`, `fallback`.
	 *
	 * @var array
	 */
	protected $paths = array();

	/**
	 * Pictures by hash.
	 *
	 * @var array[]
	 */
	protected $images = array();

	/**
	 * Turn in force: [a, b, c, d, e, f] in points, or null.
	 *
	 * @var array|null
	 */
	protected $matrix = null;

	/**
	 * Characters no font has.
	 *
	 * @var array<string,bool>
	 */
	protected $missing = array();

	/**
	 * What went wrong without stopping the document.
	 *
	 * @var string[]
	 */
	protected $errors = array();

	/**
	 * Start a document.
	 *
	 * @param array $args {
	 *     Settings, all optional.
	 *
	 *     @type string|array $size        A3, A4 (default), A5, A6, Letter, Legal, or [width, height] in mm.
	 *     @type string       $orientation 'portrait' (default) or 'landscape', for the named sizes.
	 *     @type float|array  $margin      For write() and row(): one number, or [top, right, bottom, left]. Default 15.
	 *     @type string       $title       Title.
	 *     @type string       $author      Author.
	 *     @type string       $subject     Subject.
	 *     @type string       $lang        Language, like `fr-CA`.
	 *     @type bool|null    $rtl         Direction of paragraphs. Default null: each by its first letter.
	 *     @type array        $fonts       `regular`, `bold` (.ttf paths) and `fallback` (list of paths, for letters the first do not have).
	 *     @type float        $font_size   Default size in points, 10.
	 *     @type string       $color       Default colour, #000000.
	 *     @type int          $date        Time of creation; default now.
	 * }
	 */
	public function __construct( array $args = array() ) {

		$this->args = array_merge(
			array(
				'size'        => 'A4',
				'orientation' => 'portrait',
				'margin'      => 15,
				'title'       => '',
				'author'      => '',
				'subject'     => '',
				'lang'        => '',
				'rtl'         => null,
				'fonts'       => array(),
				'font_size'   => 10,
				'color'       => '#000000',
				'date'        => time(),
			),
			$args
		);

		$margin = $this->args['margin'];

		$this->args['margin'] = is_array( $margin ) ? array_map( 'floatval', array_pad( array_values( $margin ), 4, 0 ) ) : array_fill( 0, 4, (float) $margin );

		/**
		 * Fonts of PDF documents.
		 *
		 * @param array $fonts `regular`, `bold`: paths of .ttf files, '' = the bundled font; `fallback`: list of paths of
		 *                     .ttf or .ttc files, tried in order for letters the first do not have (Chinese, Thai…).
		 * @param array $args  Settings of the document.
		 */
		$fonts = apply_filters(
			'xtfw_pdf_fonts',
			array_merge(
				array(
					'regular'  => '',
					'bold'     => '',
					'fallback' => array(),
				),
				(array) $this->args['fonts']
			),
			$this->args
		);
		$fonts = is_array( $fonts ) ? $fonts : array();
		$own   = __DIR__ . '/Pdf/fonts/';

		$this->paths = array(
			'regular'  => array_filter( array( isset( $fonts['regular'] ) ? (string) $fonts['regular'] : '', $own . 'DejaVuSans.ttf' ) ),
			'bold'     => array_filter( array( isset( $fonts['bold'] ) ? (string) $fonts['bold'] : '', $own . 'DejaVuSans-Bold.ttf' ) ),
			'fallback' => array_filter( array_map( 'strval', isset( $fonts['fallback'] ) ? (array) $fonts['fallback'] : array() ) ),
		);

		// A regular font without its bold: bold is drawn thicker, not in another typeface.
		if ( ! empty( $fonts['regular'] ) && empty( $fonts['bold'] ) ) {
			$this->paths['bold'] = $this->paths['regular'];
		}
	}

	// Pages.

	/**
	 * Start a page.
	 *
	 * @param string|array|null $size        Size, when it differs from the document's.
	 * @param string|null       $orientation Orientation, when it differs.
	 * @return int Index of the page, from 0.
	 */
	public function page( $size = null, $orientation = null ) {

		$size        = null === $size ? $this->args['size'] : $size;
		$orientation = null === $orientation ? $this->args['orientation'] : $orientation;

		if ( is_array( $size ) ) {
			list( $w, $h ) = array_map( 'floatval', array_pad( array_values( $size ), 2, 0 ) );
		} else {
			$names         = array_change_key_case( self::SIZES );
			$name          = strtolower( (string) $size );
			list( $w, $h ) = isset( $names[ $name ] ) ? $names[ $name ] : self::SIZES['A4'];
			if ( 'landscape' === $orientation ) {
				list( $w, $h ) = array( $h, $w );
			}
		}

		$this->pages[] = array(
			'w'     => min( 5000, max( 5, $w ) ),
			'h'     => min( 5000, max( 5, $h ) ),
			'body'  => '',
			'links' => array(),
		);
		$this->at      = count( $this->pages ) - 1;
		$this->y       = $this->args['margin'][0];

		return $this->at;
	}

	/**
	 * Draw on a page already made, for example to write "2 of 3" once the number is known.
	 *
	 * @param int $index Page, from 0.
	 * @return bool
	 */
	public function select_page( $index ) {

		if ( ! isset( $this->pages[ $index ] ) ) {
			return false;
		}

		$this->at = (int) $index;

		return true;
	}

	/**
	 * Number of pages.
	 *
	 * @return int
	 */
	public function pages() {
		return count( $this->pages );
	}

	/**
	 * Width of the page, in mm.
	 *
	 * @return float
	 */
	public function width() {
		$this->need_page();
		return $this->pages[ $this->at ]['w'];
	}

	/**
	 * Height of the page, in mm.
	 *
	 * @return float
	 */
	public function height() {
		$this->need_page();
		return $this->pages[ $this->at ]['h'];
	}

	/**
	 * Where write() and row() go on.
	 *
	 * @param float|null $y New place, in mm from the top.
	 * @return float
	 */
	public function y( $y = null ) {

		if ( null !== $y ) {
			$this->y = (float) $y;
		}

		return $this->y;
	}

	// Text.

	/**
	 * One line of text at a point, never broken.
	 *
	 * @param float  $x      Left edge (`align` left), middle (center) or right edge (right), in mm.
	 * @param float  $y      Top of the line, in mm.
	 * @param string $string Text.
	 * @param array  $args   As box(), without `lines`.
	 * @return float Its width, in mm.
	 */
	public function text( $x, $y, $string, array $args = array() ) {

		$args  = $this->style( $args );
		$line  = $this->line_of( preg_replace( '/\s*[\r\n]+\s*/', ' ', (string) $string ), $args );
		$width = $line['width'];
		$align = $args['align'];

		if ( 'center' === $align ) {
			$x -= $width / 2;
		} elseif ( 'right' === $align || ( 'end' === $align && ! $line['rtl'] ) ) {
			$x -= $width;
		}

		$this->draw_line( $line, $x, $y, $args );

		return $width;
	}

	/**
	 * Text broken into lines within a width.
	 *
	 * @param float  $x      Left edge, in mm.
	 * @param float  $y      Top, in mm.
	 * @param float  $w      Width, in mm.
	 * @param string $string Text; \n starts a new line.
	 * @param array  $args   {
	 *     Style, all optional.
	 *
	 *     @type float     $size  Points.
	 *     @type bool      $bold  Bold.
	 *     @type string    $color `#rrggbb`.
	 *     @type string    $align 'start' (default: left, or right for text from right to left), 'end', 'left', 'center', 'right'.
	 *     @type float     $line  Line height, times the size. Default 1.35.
	 *     @type int       $lines At most this many lines; the last one then ends with "…". 0 = all.
	 *     @type bool|null $rtl   Direction; null = by the first letter.
	 *     @type string    $link  Address the text leads to.
	 * }
	 * @return float The place under the last line, in mm.
	 */
	public function box( $x, $y, $w, $string, array $args = array() ) {

		$args = $this->style( $args );

		foreach ( $this->break_lines( $string, $w, $args ) as $line ) {
			$this->draw_line( $line, $this->aligned( $line, $x, $w, $args ), $y, $args );
			$y += $this->line_height( $args );
		}

		return $y;
	}

	/**
	 * Width a text would take on one line, in mm.
	 *
	 * @param string $string Text.
	 * @param array  $args   As box().
	 * @return float
	 */
	public function text_width( $string, array $args = array() ) {
		return $this->line_of( (string) $string, $this->style( $args ) )['width'];
	}

	/**
	 * Height box() would take, in mm.
	 *
	 * @param float  $w      Width, in mm.
	 * @param string $string Text.
	 * @param array  $args   As box().
	 * @return float
	 */
	public function text_height( $w, $string, array $args = array() ) {

		$args = $this->style( $args );

		return count( $this->break_lines( $string, $w, $args ) ) * $this->line_height( $args );
	}

	/**
	 * Text between the margins, going on to new pages by itself.
	 *
	 * @param string $string Text.
	 * @param array  $args   As box(), and `after`: space under it, in mm (default 0).
	 * @return float Where it goes on.
	 */
	public function write( $string, array $args = array() ) {

		$this->need_page();

		$args = $this->style( $args );
		$x    = $this->args['margin'][3];
		$w    = $this->width() - $x - $this->args['margin'][1];
		$tall = $this->line_height( $args );

		foreach ( $this->break_lines( $string, $w, $args ) as $line ) {
			$this->room( $tall );
			$this->draw_line( $line, $this->aligned( $line, $x, $w, $args ), $this->y, $args );
			$this->y += $tall;
		}

		$this->y += isset( $args['after'] ) ? (float) $args['after'] : 0;

		return $this->y;
	}

	/**
	 * A row of a table between the margins. A row that does not fit goes to the next page whole.
	 *
	 * @param array   $cells  Texts, or arrays with `text` and the style keys of box().
	 * @param float[] $widths Widths: shares of the space between the margins.
	 * @param array   $args   As box(), and `pad` (mm, default 1.5), `fill` (colour), `border` (colour of the line under the row), `rtl` (first cell on the right).
	 * @return bool Whether a new page was started for it (print the heading again).
	 */
	public function row( array $cells, array $widths, array $args = array() ) {

		$this->need_page();

		$args  = array_merge(
			array(
				'pad'    => 1.5,
				'fill'   => '',
				'border' => '#d4d4d8',
			),
			$args
		);
		$left  = $this->args['margin'][3];
		$total = $this->width() - $left - $this->args['margin'][1];
		$sum   = array_sum( $widths );
		$pad   = (float) $args['pad'];
		$rtl   = isset( $args['rtl'] ) ? $args['rtl'] : $this->args['rtl'];
		$base  = array_diff_key( $args, array_flip( array( 'pad', 'fill', 'border' ) ) );
		$tall  = 0;
		$ready = array();

		foreach ( array_values( $cells ) as $i => $cell ) {
			$cell    = is_array( $cell ) ? $cell : array( 'text' => $cell );
			$w       = $sum > 0 && isset( $widths[ $i ] ) ? $total * $widths[ $i ] / $sum : 0;
			$style   = array_merge( $base, array_diff_key( $cell, array( 'text' => 1 ) ) );
			$text    = isset( $cell['text'] ) ? (string) $cell['text'] : '';
			$tall    = max( $tall, $this->text_height( max( 1, $w - 2 * $pad ), $text, $style ) );
			$ready[] = array( $w, $text, $style );
		}

		$tall += 2 * $pad;
		$new   = $this->room( $tall );
		$x     = $rtl ? $left + $total : $left;

		if ( $args['fill'] ) {
			$this->rect( $left, $this->y, $total, $tall, array( 'fill' => $args['fill'] ) );
		}

		foreach ( $ready as $cell ) {
			$x -= $rtl ? $cell[0] : 0;
			$this->box( $x + $pad, $this->y + $pad, max( 1, $cell[0] - 2 * $pad ), $cell[1], $cell[2] );
			$x += $rtl ? 0 : $cell[0];
		}

		$this->y += $tall;

		if ( $args['border'] ) {
			$this->line( $left, $this->y, $left + $total, $this->y, array( 'color' => $args['border'] ) );
		}

		return $new;
	}

	/**
	 * Make sure there is room under the last write() or row(), or start a page.
	 *
	 * @param float $tall Height needed, in mm.
	 * @return bool Whether a page was started.
	 */
	public function room( $tall ) {

		$this->need_page();

		$top    = $this->args['margin'][0];
		$bottom = $this->height() - $this->args['margin'][2];

		if ( $this->y + $tall <= $bottom + 0.01 || $this->y <= $top ) {
			return false;
		}

		$this->page( array( $this->width(), $this->height() ) );

		return true;
	}

	// Shapes, pictures, codes.

	/**
	 * A rectangle.
	 *
	 * @param float $x    Left, in mm.
	 * @param float $y    Top, in mm.
	 * @param float $w    Width, in mm.
	 * @param float $h    Height, in mm.
	 * @param array $args `fill` (colour), `color` (colour of the line), `width` (of the line, mm, default 0.2), `radius` (mm).
	 */
	public function rect( $x, $y, $w, $h, array $args = array() ) {

		$this->need_page();

		$fill = ! empty( $args['fill'] ) ? self::color( $args['fill'] ) . ' rg ' : '';
		$line = ! empty( $args['color'] ) ? self::color( $args['color'] ) . ' RG ' . self::n( ( isset( $args['width'] ) ? $args['width'] : 0.2 ) * self::MM ) . ' w ' : '';

		if ( '' === $fill . $line ) {
			return;
		}

		$this->add( 'q ' . $fill . $line . $this->path( $x, $y, $w, $h, isset( $args['radius'] ) ? (float) $args['radius'] : 0 ) . ( $fill ? ( $line ? ' B' : ' f' ) : ' S' ) . ' Q' );
	}

	/**
	 * A straight line.
	 *
	 * @param float $x1   From, in mm.
	 * @param float $y1   From, in mm.
	 * @param float $x2   To, in mm.
	 * @param float $y2   To, in mm.
	 * @param array $args `color`, `width` (mm, default 0.2), `dash` (mm, or [dash, gap]).
	 */
	public function line( $x1, $y1, $x2, $y2, array $args = array() ) {

		$this->need_page();

		$dash = '';

		if ( ! empty( $args['dash'] ) ) {
			$dash = '[' . implode( ' ', array_map( array( __CLASS__, 'points' ), (array) $args['dash'] ) ) . '] 0 d ';
		}

		$this->add( 'q ' . self::color( isset( $args['color'] ) ? $args['color'] : '#000000' ) . ' RG ' . self::points( isset( $args['width'] ) ? $args['width'] : 0.2 ) . ' w ' . $dash . $this->point( $x1, $y1 ) . ' m ' . $this->point( $x2, $y2 ) . ' l S Q' );
	}

	/**
	 * A picture.
	 *
	 * JPEG and PNG work on every server; WebP, GIF and others need PHP's GD.
	 *
	 * @param string     $source Path of a file, or its bytes. Never an address.
	 * @param float      $x      Left, in mm.
	 * @param float      $y      Top, in mm.
	 * @param float      $w      Width, in mm.
	 * @param float|null $h      Height, in mm; null = from the proportions of the picture.
	 * @param array      $args   `fit`: 'contain' (default), 'cover' (cut to fill) or 'fill' (stretched); `radius` (mm); `link`.
	 * @return float Its height in mm; 0 when it cannot be read (see errors()).
	 */
	public function image( $source, $x, $y, $w, $h = null, array $args = array() ) {

		$this->need_page();

		$image = Image::read( (string) $source );

		if ( is_wp_error( $image ) ) {
			$this->errors[] = $image->get_error_message();
			return 0;
		}

		$key  = $image['hash'];
		$rate = $image['h'] / $image['w'];
		$h    = null === $h ? $w * $rate : (float) $h;
		$fit  = isset( $args['fit'] ) ? $args['fit'] : 'contain';
		$to   = array( $x, $y, $w, $h );

		if ( 'fill' !== $fit && $w > 0 ) {
			$wide = ( 'cover' === $fit ) === ( $h / $w > $rate );
			$iw   = $wide ? $h / $rate : $w;
			$ih   = $wide ? $h : $w * $rate;
			$to   = array( $x + ( $w - $iw ) / 2, $y + ( $h - $ih ) / 2, $iw, $ih );
		}

		$this->images[ $key ] = $image;

		$radius = isset( $args['radius'] ) ? (float) $args['radius'] : 0;
		$clip   = 'cover' === $fit || $radius > 0 ? $this->path( $x, $y, $w, $h, $radius ) . ' W n ' : '';
		$spot   = $this->point( $to[0], $to[1] + $to[3] );

		$this->add( 'q ' . $clip . self::points( $to[2] ) . ' 0 0 ' . self::points( $to[3] ) . ' ' . $spot . ' cm /I' . ( array_search( $key, array_keys( $this->images ), true ) + 1 ) . ' Do Q' );

		if ( ! empty( $args['link'] ) ) {
			$this->link( $x, $y, $w, $h, $args['link'] );
		}

		return $h;
	}

	/**
	 * A QR code, as shapes.
	 *
	 * @param string $text Text.
	 * @param float  $x    Left, in mm.
	 * @param float  $y    Top, in mm.
	 * @param float  $size Side, with its white margin, in mm.
	 * @param array  $args As Codes::qr(), and `margin` (modules, default 4), `dark`, `light` ('' = none).
	 * @return bool
	 */
	public function qr( $text, $x, $y, $size, array $args = array() ) {

		$this->need_page();

		$code = Codes::qr( $text, $args );

		if ( ! $code ) {
			return false;
		}

		$margin = isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 4;
		$unit   = $size / ( $code['size'] + 2 * $margin );
		$out    = '';

		if ( ! isset( $args['light'] ) || '' !== $args['light'] ) {
			$this->rect( $x, $y, $size, $size, array( 'fill' => isset( $args['light'] ) ? $args['light'] : '#ffffff' ) );
		}

		foreach ( $code['rows'] as $r => $row ) {
			preg_match_all( '/1+/', $row, $runs, PREG_OFFSET_CAPTURE );
			foreach ( $runs[0] as $run ) {
				$out .= $this->point( $x + ( $margin + $run[1] ) * $unit, $y + ( $margin + $r + 1 ) * $unit ) . ' ' . self::points( strlen( $run[0] ) * $unit ) . ' ' . self::points( $unit ) . " re\n";
			}
		}

		$this->add( 'q ' . self::color( isset( $args['dark'] ) ? $args['dark'] : '#000000' ) . " rg\n" . $out . 'f Q' );

		return true;
	}

	/**
	 * A Code 128 barcode, as shapes.
	 *
	 * @param string $text ASCII text.
	 * @param float  $x    Left, in mm.
	 * @param float  $y    Top, in mm.
	 * @param float  $w    Width with its white margins, in mm.
	 * @param float  $h    Height, in mm.
	 * @param array  $args `margin` (modules, default 10), `dark`.
	 * @return bool
	 */
	public function code128( $text, $x, $y, $w, $h, array $args = array() ) {

		$this->need_page();

		$code = Codes::code128( $text );

		if ( ! $code ) {
			return false;
		}

		$margin = isset( $args['margin'] ) ? max( 0, (int) $args['margin'] ) : 10;
		$unit   = $w / ( $code['modules'] + 2 * $margin );
		$at     = $x + $margin * $unit;
		$out    = '';

		foreach ( $code['widths'] as $i => $n ) {
			if ( 0 === $i % 2 ) {
				$out .= $this->point( $at, $y + $h ) . ' ' . self::points( $n * $unit ) . ' ' . self::points( $h ) . " re\n";
			}
			$at += $n * $unit;
		}

		$this->add( 'q ' . self::color( isset( $args['dark'] ) ? $args['dark'] : '#000000' ) . " rg\n" . $out . 'f Q' );

		return true;
	}

	/**
	 * Make a part of the page a link.
	 *
	 * @param float  $x   Left, in mm.
	 * @param float  $y   Top, in mm.
	 * @param float  $w   Width, in mm.
	 * @param float  $h   Height, in mm.
	 * @param string $url http, https, mailto or tel address.
	 */
	public function link( $x, $y, $w, $h, $url ) {

		$this->need_page();

		if ( ! preg_match( '#^(https?://|mailto:|tel:)[\x21-\x7e]+$#i', (string) $url ) ) {
			return;
		}

		$xs = array();
		$ys = array();

		foreach ( array( array( $x, $y ), array( $x + $w, $y ), array( $x, $y + $h ), array( $x + $w, $y + $h ) ) as $corner ) {
			$px = $corner[0] * self::MM;
			$py = ( $this->height() - $corner[1] ) * self::MM;
			if ( $this->matrix ) {
				$m               = $this->matrix;
				list( $px, $py ) = array( $m[0] * $px + $m[2] * $py + $m[4], $m[1] * $px + $m[3] * $py + $m[5] );
			}
			$xs[] = $px;
			$ys[] = $py;
		}

		$this->pages[ $this->at ]['links'][] = array( array( min( $xs ), min( $ys ), max( $xs ), max( $ys ) ), (string) $url );
	}

	/**
	 * Draw something turned.
	 *
	 * @param float    $degrees Clockwise.
	 * @param float    $x       Point it turns around, in mm.
	 * @param float    $y       Point it turns around, in mm.
	 * @param callable $draw    Gets this document. No new page inside.
	 */
	public function rotate( $degrees, $x, $y, $draw ) {

		$this->need_page();

		$a    = deg2rad( -$degrees );
		$cx   = $x * self::MM;
		$cy   = ( $this->height() - $y ) * self::MM;
		$m    = array( cos( $a ), sin( $a ), -sin( $a ), cos( $a ) );
		$m[4] = $cx - $m[0] * $cx - $m[2] * $cy;
		$m[5] = $cy - $m[1] * $cx - $m[3] * $cy;
		$was  = $this->matrix;

		$this->add( 'q ' . implode( ' ', array_map( array( __CLASS__, 'n' ), $m ) ) . ' cm' );

		if ( $was ) {
			$m = array(
				$was[0] * $m[0] + $was[2] * $m[1],
				$was[1] * $m[0] + $was[3] * $m[1],
				$was[0] * $m[2] + $was[2] * $m[3],
				$was[1] * $m[2] + $was[3] * $m[3],
				$was[0] * $m[4] + $was[2] * $m[5] + $was[4],
				$was[1] * $m[4] + $was[3] * $m[5] + $was[5],
			);
		}

		$this->matrix = $m;

		call_user_func( $draw, $this );

		$this->matrix = $was;
		$this->add( 'Q' );
	}

	// Result.

	/**
	 * Characters that no font given has, so they are not in the document.
	 *
	 * @return string[]
	 */
	public function missing() {
		return array_map( 'strval', array_keys( $this->missing ) );
	}

	/**
	 * What could not be used: fonts and pictures.
	 *
	 * @return string[]
	 */
	public function errors() {
		return array_values( array_unique( $this->errors ) );
	}

	/**
	 * The document.
	 *
	 * @return string Bytes of the PDF.
	 */
	public function output() {

		$this->need_page();

		$objects = array( '', '', '' ); // 1 catalogue, 2 pages, 3 resources.
		$add     = function ( $body ) use ( &$objects ) {
			$objects[] = $body;
			return count( $objects );
		};
		$stream  = function ( $data, $head = '', $pack = true ) use ( $add ) {
			if ( $pack ) {
				$data  = gzcompress( $data, 9 );
				$head .= ' /Filter /FlateDecode';
			}
			return $add( '<< /Length ' . strlen( $data ) . $head . " >>\nstream\n" . $data . "\nendstream" );
		};

		$fonts = '';
		$n     = 0;

		foreach ( $this->fonts as $font ) {

			++$n;

			if ( ! $font ) {
				continue;
			}

			$name = $this->subset_name( $n ) . '+' . $font->name;
			$data = $font->subset();
			$file = $stream( $data, ' /Length1 ' . strlen( $data ) );
			$info = $add( '<< /Type /FontDescriptor /FontName /' . $name . ' /Flags 4 /FontBBox [' . implode( ' ', $font->box ) . '] /ItalicAngle 0 /Ascent ' . $font->ascent . ' /Descent ' . $font->descent . ' /CapHeight ' . $font->capital . ' /StemV 80 /FontFile2 ' . $file . ' 0 R >>' );
			$kid  = $add( '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /' . $name . ' /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor ' . $info . ' 0 R /DW 1000 /W ' . $font->pdf_widths() . ' /CIDToGIDMap /Identity >>' );
			$map  = $stream( $font->pdf_unicode() );

			$fonts .= '/F' . $n . ' ' . $add( '<< /Type /Font /Subtype /Type0 /BaseFont /' . $name . ' /Encoding /Identity-H /DescendantFonts [' . $kid . ' 0 R] /ToUnicode ' . $map . ' 0 R >>' ) . ' 0 R ';
		}

		$images = '';

		foreach ( array_values( $this->images ) as $i => $image ) {

			$head = ' /Type /XObject /Subtype /Image /Width ' . $image['w'] . ' /Height ' . $image['h'] . ' /BitsPerComponent ' . $image['bits'];
			$mask = '';

			if ( $image['mask'] ) {
				$mask = ' /SMask ' . $stream( $image['mask'], $head . ' /ColorSpace /DeviceGray /DecodeParms << /Predictor 15 /Colors 1 /BitsPerComponent 8 /Columns ' . $image['w'] . ' >> /Filter /FlateDecode', false ) . ' 0 R';
			}

			$space = '/' . $image['space'];

			if ( $image['palette'] ) {
				$space = '[/Indexed /DeviceRGB ' . ( strlen( $image['palette'] ) / 3 - 1 ) . ' <' . bin2hex( $image['palette'] ) . '>]';
			}

			$images .= '/I' . ( $i + 1 ) . ' ' . $stream( $image['data'], $head . ' /ColorSpace ' . $space . $image['extra'] . $mask, false ) . ' 0 R ';
		}

		$kids = array();

		foreach ( $this->pages as $page ) {

			$links = array();

			foreach ( $page['links'] as $link ) {
				$links[] = '<< /Type /Annot /Subtype /Link /Border [0 0 0] /Rect [' . implode( ' ', array_map( array( __CLASS__, 'n' ), $link[0] ) ) . '] /A << /S /URI /URI ' . self::literal( $link[1] ) . ' >> >>';
			}

			$body   = $stream( $page['body'] );
			$kids[] = $add( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::points( $page['w'] ) . ' ' . self::points( $page['h'] ) . '] /Resources 3 0 R /Contents ' . $body . ' 0 R' . ( $links ? ' /Annots [' . implode( ' ', $links ) . ']' : '' ) . ' >>' ) . ' 0 R';
		}

		$info = '<< /Producer (XT Framework) /CreationDate (D:' . gmdate( 'YmdHis', (int) $this->args['date'] ) . 'Z)';

		foreach ( array( 'title', 'author', 'subject' ) as $key ) {
			if ( '' !== (string) $this->args[ $key ] ) {
				$info .= ' /' . ucfirst( $key ) . ' <FEFF' . Font::utf16( (string) $this->args[ $key ] ) . '>';
			}
		}

		$info = $add( $info . ' >>' );
		$lang = preg_match( '/^[A-Za-z]{2,3}([-_][A-Za-z0-9]+)*$/', (string) $this->args['lang'] ) ? ' /Lang (' . str_replace( '_', '-', $this->args['lang'] ) . ')' : '';

		$objects[0] = '<< /Type /Catalog /Pages 2 0 R' . $lang . ' /ViewerPreferences << /DisplayDocTitle ' . ( '' !== (string) $this->args['title'] ? 'true' : 'false' ) . ( $this->args['rtl'] ? ' /Direction /R2L' : '' ) . ' >> >>';
		$objects[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		$objects[2] = '<< /Font << ' . $fonts . '>> /XObject << ' . $images . '>> >>';

		$out   = "%PDF-1.5\n%\xE2\xE3\xCF\xD3\n";
		$table = '';

		foreach ( $objects as $i => $body ) {
			$table .= sprintf( "%010d 00000 n \n", strlen( $out ) );
			$out   .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
		}

		$id = md5( $out );

		return $out . "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n" . $table . 'trailer << /Size ' . ( count( $objects ) + 1 ) . " /Root 1 0 R /Info $info 0 R /ID [<$id> <$id>] >>\nstartxref\n" . strlen( $out ) . "\n%%EOF\n";
	}

	// Inside.

	/**
	 * Start the first page when nothing did.
	 */
	protected function need_page() {
		if ( $this->at < 0 ) {
			$this->page();
		}
	}

	/**
	 * Add to the page.
	 *
	 * @param string $code Operators.
	 */
	protected function add( $code ) {
		$this->pages[ $this->at ]['body'] .= $code . "\n";
	}

	/**
	 * Style with its defaults.
	 *
	 * @param array $args Style.
	 * @return array
	 */
	protected function style( array $args ) {

		$args = array_merge(
			array(
				'size'  => $this->args['font_size'],
				'bold'  => false,
				'color' => $this->args['color'],
				'align' => 'start',
				'line'  => 1.35,
				'lines' => 0,
				'rtl'   => $this->args['rtl'],
				'link'  => '',
			),
			$args
		);

		$args['size'] = max( 1, (float) $args['size'] );

		return $args;
	}

	/**
	 * Height of a line, in mm.
	 *
	 * @param array $args Style.
	 * @return float
	 */
	protected function line_height( array $args ) {
		return $args['size'] * $args['line'] / self::MM;
	}

	/**
	 * Left edge of a line in a box.
	 *
	 * @param array $line Line.
	 * @param float $x    Left edge of the box.
	 * @param float $w    Width of the box.
	 * @param array $args Style.
	 * @return float
	 */
	protected function aligned( array $line, $x, $w, array $args ) {

		$align = $args['align'];

		if ( 'start' === $align || 'end' === $align ) {
			$align = ( 'start' === $align ) === $line['rtl'] ? 'right' : 'left';
		}

		if ( 'center' === $align ) {
			return $x + ( $w - $line['width'] ) / 2;
		}

		return 'right' === $align ? $x + $w - $line['width'] : $x;
	}

	/**
	 * A font file, opened once.
	 *
	 * @param string $path Path.
	 * @return Font|null
	 */
	protected function font( $path ) {

		if ( ! isset( $this->fonts[ $path ] ) ) {

			$font = Font::open( $path );

			if ( is_wp_error( $font ) ) {
				$this->errors[] = basename( $path ) . ': ' . $font->get_error_message();
				$font           = false;
			}

			$this->fonts[ $path ] = $font;
		}

		return $this->fonts[ $path ] ? $this->fonts[ $path ] : null;
	}

	/**
	 * Font and glyph of a character.
	 *
	 * @param int  $cp   Code point.
	 * @param bool $bold Bold.
	 * @return array|null `[path, glyph, thicken]`; null when no font has it.
	 */
	protected function find( $cp, $bold ) {

		foreach ( $this->paths[ $bold ? 'bold' : 'regular' ] as $path ) {
			$font  = $this->font( $path );
			$glyph = $font ? $font->glyph( $cp ) : 0;
			if ( $glyph ) {
				return array( $path, $glyph, $bold && in_array( $path, $this->paths['regular'], true ) );
			}
		}

		foreach ( $this->paths['fallback'] as $path ) {
			$font  = $this->font( $path );
			$glyph = $font ? $font->glyph( $cp ) : 0;
			if ( $glyph ) {
				return array( $path, $glyph, $bold );
			}
		}

		return null;
	}

	/**
	 * Clusters with their fonts, glyphs and widths.
	 *
	 * @param string $string Text of one paragraph.
	 * @param array  $args   Style.
	 * @return array `rtl`, `clusters`: as Text::clusters() with `f` (font), `g` (glyph), `t` (thicken), `w` (width in thousandths), `k` (marks).
	 */
	protected function measure( $string, array $args ) {

		$text = Text::clusters( $string, $args['rtl'] );
		$out  = array();

		foreach ( $text['clusters'] as $one ) {

			// Hebrew letters with their point as one glyph.
			foreach ( $one['m'] as $i => $mark ) {
				$joined = Text::hebrew( $one['c'], $mark );
				if ( $joined && $this->find( $joined, $args['bold'] ) ) {
					$one['c'] = $joined;
					unset( $one['m'][ $i ] );
				}
			}

			$at = $this->find( $one['c'], $args['bold'] );

			if ( ! $at && in_array( $one['c'], array( 0xA0, 0x202F, 0x2009, 0x3000 ), true ) ) {
				$at = $this->find( 0x20, $args['bold'] );
			}

			if ( ! $at ) {
				// The joined form of an Arabic letter may be missing where the plain letter is not.
				$this->missing[ $one['u'] ] = true;
				$points                     = Text::points( $one['u'] );
				$at                         = $points && $points[0] !== $one['c'] ? $this->find( $points[0], $args['bold'] ) : null;
				if ( ! $at ) {
					continue;
				}
			}

			$font     = $this->fonts[ $at[0] ];
			$one['f'] = $at[0];
			$one['g'] = $at[1];
			$one['t'] = $at[2];
			$one['w'] = $font->width( $at[1] );
			$one['k'] = $one['m'] ? $this->marks( $font, $at[1], $one['w'], $one['m'] ) : array();
			$out[]    = $one;
		}

		return array(
			'rtl'      => $text['rtl'],
			'clusters' => $out,
		);
	}

	/**
	 * Places of the marks on a letter, by the boxes of the glyphs.
	 *
	 * @param Font  $font  Font.
	 * @param int   $glyph Letter.
	 * @param int   $width Its width.
	 * @param int[] $marks Code points.
	 * @return array[] `[glyph, left, up, text]`, in thousandths from the letter's start.
	 */
	protected function marks( Font $font, $glyph, $width, array $marks ) {

		$box    = $font->bounds( $glyph );
		$box    = $box ? $box : array( 0, 0, $width, 0 );
		$top    = $box[3];
		$bottom = $box[1];
		$out    = array();

		foreach ( $marks as $mark ) {

			$id   = $font->glyph( $mark );
			$size = $id ? $font->bounds( $id ) : null;

			if ( ! $size ) {
				// Joiners of emoji and variation selectors draw nothing.
				if ( $mark < 0xFE00 || $mark > 0xFE0F ) {
					$this->missing[ Text::chr( $mark ) ] = true;
				}
				continue;
			}

			$left = ( $box[0] + $box[2] ) / 2 - ( $size[0] + $size[2] ) / 2;
			$up   = 0;

			if ( 0x5BC !== $mark ) { // Dagesh sits inside the letter.
				if ( $size[1] >= 300 ) {
					$up  = max( 0, $top + 40 - $size[1] );
					$top = $size[3] + $up;
				} elseif ( $size[3] <= 100 ) {
					$up     = min( 0, $bottom - 40 - $size[3] );
					$bottom = $size[1] + $up;
				}
			}

			$out[] = array( $id, (int) round( $left ), (int) round( $up ), Text::chr( $mark ) );
		}

		return $out;
	}

	/**
	 * A text as one line.
	 *
	 * @param string $string Text.
	 * @param array  $args   Style.
	 * @return array `clusters`, `rtl`, `width` (mm).
	 */
	protected function line_of( $string, array $args ) {

		$text = $this->measure( $string, $args );

		return $this->finish( $text['clusters'], $text['rtl'], $args );
	}

	/**
	 * A line from clusters: spaces at its end do not count.
	 *
	 * @param array[] $clusters Clusters.
	 * @param bool    $rtl      Direction.
	 * @param array   $args     Style.
	 * @return array
	 */
	protected function finish( array $clusters, $rtl, array $args ) {

		$end = count( $clusters );

		while ( $end && 0x20 === $clusters[ $end - 1 ]['c'] ) {
			--$end;
		}

		$clusters = array_slice( $clusters, 0, $end );

		return array(
			'clusters' => $clusters,
			'rtl'      => $rtl,
			'width'    => array_sum( array_column( $clusters, 'w' ) ) * $args['size'] / 1000 / self::MM,
		);
	}

	/**
	 * Break a text into lines.
	 *
	 * @param string $string Text.
	 * @param float  $w      Width, in mm.
	 * @param array  $args   Style.
	 * @return array[] Lines.
	 */
	protected function break_lines( $string, $w, array $args ) {

		$max   = (int) $args['lines'];
		$room  = $w * self::MM * 1000 / $args['size'] + 1; // One thousandth for rounding.
		$lines = array();
		$cut   = false;

		foreach ( preg_split( '/\r\n|\r|\n/', (string) $string ) as $paragraph ) {

			$text  = $this->measure( $paragraph, $args );
			$all   = $text['clusters'];
			$count = count( $all );
			$from  = 0;

			do {

				if ( $max && count( $lines ) >= $max ) {
					$cut = true;
					break 2;
				}

				$used = 0;
				$last = 0; // End of the last word that fits.
				$i    = $from;

				for ( ; $i < $count; $i++ ) {
					if ( $i > $from && Text::may_break( $all, $i ) ) {
						$last = $i;
					}
					if ( 0x20 !== $all[ $i ]['c'] && $used + $all[ $i ]['w'] > $room ) {
						break;
					}
					$used += $all[ $i ]['w'];
				}

				if ( $i >= $count ) {
					$last = $count;
				} elseif ( $last <= $from ) {
					$last = max( $from + 1, $i ); // A word longer than the line.
				}

				$lines[] = $this->finish( array_slice( $all, $from, $last - $from ), $text['rtl'], $args );
				$from    = $last;

			} while ( $from < $count );
		}

		if ( $cut && $lines ) {

			$end  = count( $lines ) - 1;
			$dots = $this->measure( '…', array_merge( $args, array( 'rtl' => $lines[ $end ]['rtl'] ) ) )['clusters'];
			$line = $lines[ $end ]['clusters'];

			while ( $line && array_sum( array_column( $line, 'w' ) ) + array_sum( array_column( $dots, 'w' ) ) > $room ) {
				array_pop( $line );
			}
			$line = $this->finish( $line, false, $args )['clusters'];

			$lines[ $end ] = $this->finish( array_merge( $line, $dots ), $lines[ $end ]['rtl'], $args );
		}

		return $lines;
	}

	/**
	 * Draw a line.
	 *
	 * @param array $line Line.
	 * @param float $x    Left, in mm.
	 * @param float $y    Top, in mm.
	 * @param array $args Style.
	 */
	protected function draw_line( array $line, $x, $y, array $args ) {

		$this->need_page();

		if ( ! $line['clusters'] ) {
			return;
		}

		// Letters from left to right, with the place of each.
		$at    = 0;
		$runs  = array();
		$order = array();

		foreach ( $line['clusters'] as $i => $one ) {
			$order[] = array_merge( $one, array( 'i' => $i ) );
		}

		foreach ( Text::reorder( $order, $line['rtl'] ) as $one ) {

			$last = count( $runs ) - 1;

			if ( $last < 0 || $runs[ $last ]['f'] !== $one['f'] || $runs[ $last ]['t'] !== $one['t'] || $runs[ $last ]['l'] !== $one['l'] ) {
				$runs[] = array(
					'f'   => $one['f'],
					't'   => $one['t'],
					'l'   => $one['l'],
					'x'   => $at,
					'i'   => $one['i'],
					'all' => array(),
				);
				++$last;
			}

			$runs[ $last ]['all'][] = $one;
			$runs[ $last ]['i']     = min( $runs[ $last ]['i'], $one['i'] );
			$at                    += $one['w'];
		}

		// Written in reading order, so that copied text is too.
		usort(
			$runs,
			function ( $a, $b ) {
				return $a['i'] - $b['i'];
			}
		);

		$main = null;

		foreach ( $this->paths[ $args['bold'] ? 'bold' : 'regular' ] as $path ) {
			if ( $this->font( $path ) ) {
				$main = $this->font( $path );
				break;
			}
		}

		$size  = $args['size'];
		$left  = $x * self::MM;
		$high  = $main ? $main->ascent - $main->descent : 1000;
		$above = $main ? $main->ascent : 800;
		$base  = ( $this->height() - $y ) * self::MM - ( $size * $args['line'] - $high * $size / 1000 ) / 2 - $above * $size / 1000;
		$keys  = array_flip( array_keys( $this->fonts ) );
		$out   = 'q ' . self::color( $args['color'] ) . ' rg';

		// A line with text from right to left carries its text in reading order beside the shapes.
		$rtl = array_filter(
			$runs,
			function ( $run ) {
				return $run['l'] > 0;
			}
		);

		if ( $rtl ) {
			$out .= ' /Span << /ActualText <FEFF' . Font::utf16( implode( '', array_column( $line['clusters'], 'u' ) ) ) . '> >> BDC';
		}

		foreach ( $runs as $run ) {

			$font = $this->fonts[ $run['f'] ];
			$from = $run['x'];
			$out .= ' BT /F' . ( $keys[ $run['f'] ] + 1 ) . ' ' . self::n( $size ) . ' Tf ';

			if ( $run['t'] ) {
				$out .= '2 Tr ' . self::n( $size * 0.03 ) . ' w ' . self::color( $args['color'] ) . ' RG ';
			}

			$place = function ( $along, $up = 0 ) use ( $left, $base, $size ) {
				return '1 0 0 1 ' . self::n( $left + $along * $size / 1000 ) . ' ' . self::n( $base + $up * $size / 1000 ) . ' Tm <';
			};
			$out  .= $place( $from );

			foreach ( $run['all'] as $one ) {

				$from += $one['w'];

				if ( ! $one['k'] ) {
					$out .= $font->mark( $one['g'], $one['u'] );
					continue;
				}

				// A letter, its marks, then the line goes on.
				$out .= $font->mark( $one['g'], str_replace( array_map( array( Text::class, 'chr' ), $one['m'] ), '', $one['u'] ) );

				foreach ( $one['k'] as $mark ) {
					$out .= '> Tj ' . $place( $from - $one['w'] + $mark[1], $mark[2] ) . $font->mark( $mark[0], $mark[3] );
				}

				$out .= '> Tj ' . $place( $from );
			}

			$out .= '> Tj' . ( $run['t'] ? ' 0 Tr' : '' ) . ' ET';
		}

		$out .= $rtl ? ' EMC' : '';

		$this->add( $out . ' Q' );

		if ( $args['link'] ) {
			$this->link( $x, $y, $line['width'], $this->line_height( $args ), $args['link'] );
		}
	}

	/**
	 * Path of a rectangle.
	 *
	 * @param float $x      Left.
	 * @param float $y      Top.
	 * @param float $w      Width.
	 * @param float $h      Height.
	 * @param float $radius Radius of its corners.
	 * @return string
	 */
	protected function path( $x, $y, $w, $h, $radius ) {

		$radius = min( $radius, $w / 2, $h / 2 );

		if ( $radius <= 0 ) {
			return $this->point( $x, $y + $h ) . ' ' . self::points( $w ) . ' ' . self::points( $h ) . ' re';
		}

		$c = $radius * 0.4477;
		$r = $x + $w;
		$b = $y + $h;
		$p = array( $this, 'point' );

		return $p( $x + $radius, $y ) . ' m ' . $p( $r - $radius, $y ) . ' l '
			. $p( $r - $c, $y ) . ' ' . $p( $r, $y + $c ) . ' ' . $p( $r, $y + $radius ) . ' c ' . $p( $r, $b - $radius ) . ' l '
			. $p( $r, $b - $c ) . ' ' . $p( $r - $c, $b ) . ' ' . $p( $r - $radius, $b ) . ' c ' . $p( $x + $radius, $b ) . ' l '
			. $p( $x + $c, $b ) . ' ' . $p( $x, $b - $c ) . ' ' . $p( $x, $b - $radius ) . ' c ' . $p( $x, $y + $radius ) . ' l '
			. $p( $x, $y + $c ) . ' ' . $p( $x + $c, $y ) . ' ' . $p( $x + $radius, $y ) . ' c h';
	}

	/**
	 * A point of the page.
	 *
	 * @param float $x Left, in mm.
	 * @param float $y Top, in mm.
	 * @return string
	 */
	protected function point( $x, $y ) {
		return self::points( $x ) . ' ' . self::points( $this->pages[ $this->at ]['h'] - $y );
	}

	/**
	 * Millimetres as points.
	 *
	 * @param float $mm Length.
	 * @return string
	 */
	protected static function points( $mm ) {
		return self::n( $mm * self::MM );
	}

	/**
	 * A number, whatever the locale of the server.
	 *
	 * @param float $value Number.
	 * @return string
	 */
	protected static function n( $value ) {

		$text = rtrim( rtrim( number_format( (float) $value, 4, '.', '' ), '0' ), '.' );

		return '-0' === $text ? '0' : $text;
	}

	/**
	 * A colour.
	 *
	 * @param string $value `#rrggbb` or `#rgb`; anything else is black.
	 * @return string
	 */
	protected static function color( $value ) {

		$value = ltrim( (string) $value, '#' );

		if ( preg_match( '/^[0-9a-f]{3}$/i', $value ) ) {
			$value = $value[0] . $value[0] . $value[1] . $value[1] . $value[2] . $value[2];
		}

		$parts = preg_match( '/^[0-9a-f]{6}$/i', $value ) ? array_map( 'hexdec', str_split( $value, 2 ) ) : array( 0, 0, 0 );

		return self::n( $parts[0] / 255 ) . ' ' . self::n( $parts[1] / 255 ) . ' ' . self::n( $parts[2] / 255 );
	}

	/**
	 * A text as a PDF string.
	 *
	 * @param string $text ASCII.
	 * @return string
	 */
	protected static function literal( $text ) {
		return '(' . str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), $text ) . ')';
	}

	/**
	 * Six capitals that mark a subset font.
	 *
	 * @param int $n Number of the font.
	 * @return string
	 */
	protected function subset_name( $n ) {

		$out = '';

		foreach ( str_split( substr( md5( $n . $this->args['title'] . $this->args['date'] ), 0, 12 ), 2 ) as $two ) {
			$out .= chr( 65 + hexdec( $two ) % 26 );
		}

		return $out;
	}
}
