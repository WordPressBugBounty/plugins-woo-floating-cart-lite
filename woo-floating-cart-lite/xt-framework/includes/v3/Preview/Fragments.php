<?php
/**
 * Extract the HTML of a page's elements by CSS selector (preview part refresh).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Preview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live preview re-renders a part by loading the preview page again with the draft and keeping
 * only the elements that match the part's selector. PHP 8.4+ parses with the HTML5 parser and full
 * CSS selectors (`Dom\HTMLDocument::querySelectorAll`); older PHP converts a selector subset to XPath:
 * type, `*`, `#id`, `.class`, `[attr]`, `[attr=value]`, `[attr~=value]`, descendant and `>` combinators
 * and selector lists. Anything else returns null, and the frame reloads instead.
 */
class Fragments {

	/**
	 * Outer HTML of every element matching `$selector`, in document order.
	 *
	 * @param string $html     Page HTML.
	 * @param string $selector CSS selector.
	 * @return string[]|null Null when the selector or the page cannot be handled.
	 */
	public static function extract( $html, $selector ) {

		$html     = (string) $html;
		$selector = trim( (string) $selector );

		if ( '' === $html || '' === $selector ) {
			return null;
		}

		if ( class_exists( '\Dom\HTMLDocument' ) ) {
			return self::extract_html5( $html, $selector );
		}

		return self::extract_xpath( $html, $selector );
	}

	/**
	 * PHP 8.4+: HTML5 parser and native selectors.
	 *
	 * @param string $html     Page HTML.
	 * @param string $selector Selector.
	 * @return string[]|null
	 */
	protected static function extract_html5( $html, $selector ) {
		try {
			$class = '\Dom\HTMLDocument';
			$doc   = $class::createFromString( $html, LIBXML_NOERROR | LIBXML_COMPACT );
			$out   = array();
			foreach ( $doc->querySelectorAll( $selector ) as $node ) {
				$out[] = $doc->saveHtml( $node );
			}
			return $out;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Older PHP: libxml HTML parser and the selector subset as XPath.
	 *
	 * @param string $html     Page HTML.
	 * @param string $selector Selector.
	 * @return string[]|null
	 */
	protected static function extract_xpath( $html, $selector ) {

		$query = self::to_xpath( $selector );

		if ( null === $query || ! class_exists( '\DOMDocument' ) ) {
			return null;
		}

		$doc      = new \DOMDocument();
		$internal = libxml_use_internal_errors( true );
		$loaded   = $doc->loadHTML( '<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT );
		libxml_clear_errors();
		libxml_use_internal_errors( $internal );

		if ( ! $loaded ) {
			return null;
		}

		$nodes = ( new \DOMXPath( $doc ) )->query( $query );

		if ( false === $nodes ) {
			return null;
		}

		$out = array();
		foreach ( $nodes as $node ) {
			$out[] = (string) $doc->saveHTML( $node );
		}
		return $out;
	}

	/**
	 * CSS selector (supported subset) → XPath 1.0, or null.
	 *
	 * @param string $selector Selector.
	 * @return string|null
	 */
	public static function to_xpath( $selector ) {

		$paths = array();

		foreach ( explode( ',', (string) $selector ) as $single ) {
			$single = trim( $single );
			if ( '' === $single ) {
				return null;
			}

			// Compound selectors separated by whitespace (descendant) or ">" (child).
			// Spaces inside quoted attribute values are not combinators: hide them while splitting.
			$single = (string) preg_replace_callback(
				'/"[^"]*"|\'[^\']*\'/',
				function ( $q ) {
					return str_replace( ' ', "\x01", $q[0] );
				},
				$single
			);
			$tokens = preg_split( '/\s*(>)\s*|\s+/', $single, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
			$path   = '';
			$axis   = '//';

			foreach ( (array) $tokens as $token ) {
				if ( '>' === $token ) {
					if ( '' === $path || '/' === $axis ) {
						return null;
					}
					$axis = '/';
					continue;
				}
				$step = self::compound( str_replace( "\x01", ' ', $token ) );
				if ( null === $step ) {
					return null;
				}
				$path .= $axis . $step;
				$axis  = '//';
			}

			if ( '' === $path || '/' === $axis ) {
				return null;
			}

			$paths[] = $path;
		}

		return $paths ? implode( ' | ', $paths ) : null;
	}

	/**
	 * One compound selector (`div.a#b[c="d"]`) → an XPath step.
	 *
	 * @param string $compound Compound selector.
	 * @return string|null
	 */
	protected static function compound( $compound ) {

		if ( ! preg_match( '/^([a-zA-Z][a-zA-Z0-9-]*|\*)?((?:[.#][a-zA-Z0-9_-]+|\[[a-zA-Z_:][a-zA-Z0-9_:.-]*(?:[~]?=(?:"[^"]*"|\'[^\']*\'|[a-zA-Z0-9_-]+))?\])*)$/', $compound, $m ) || '' === $compound ) {
			return null;
		}

		$tag   = isset( $m[1] ) && '' !== $m[1] ? strtolower( $m[1] ) : '*';
		$preds = array();

		preg_match_all( '/([.#])([a-zA-Z0-9_-]+)|\[([a-zA-Z_:][a-zA-Z0-9_:.-]*)(?:([~]?=)(?:"([^"]*)"|\'([^\']*)\'|([a-zA-Z0-9_-]+)))?\]/', isset( $m[2] ) ? $m[2] : '', $parts, PREG_SET_ORDER );

		foreach ( $parts as $p ) {
			if ( '.' === $p[1] ) {
				$preds[] = 'contains(concat(" ",normalize-space(@class)," "),' . self::literal( ' ' . $p[2] . ' ' ) . ')';
			} elseif ( '#' === $p[1] ) {
				$preds[] = '@id=' . self::literal( $p[2] );
			} else {
				$attr = strtolower( $p[3] );
				$op   = isset( $p[4] ) ? $p[4] : '';
				$val  = '';
				foreach ( array( 5, 6, 7 ) as $i ) {
					if ( isset( $p[ $i ] ) && '' !== $p[ $i ] ) {
						$val = $p[ $i ];
					}
				}
				if ( '' === $op ) {
					$preds[] = '@' . $attr;
				} elseif ( '=' === $op ) {
					$preds[] = '@' . $attr . '=' . self::literal( $val );
				} else {
					$preds[] = 'contains(concat(" ",normalize-space(@' . $attr . ')," "),' . self::literal( ' ' . $val . ' ' ) . ')';
				}
			}
		}

		return $tag . ( $preds ? '[' . implode( ' and ', $preds ) . ']' : '' );
	}

	/**
	 * XPath string literal.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function literal( $value ) {
		if ( false === strpos( $value, '"' ) ) {
			return '"' . $value . '"';
		}
		if ( false === strpos( $value, "'" ) ) {
			return "'" . $value . "'";
		}
		return 'concat("' . str_replace( '"', '",\'"\',"', $value ) . '")';
	}
}
