<?php
/**
 * Reads the HTML of a notice into the parts a notification card shows (3.0.0.50).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Notices;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHP's DOM classes.

/**
 * Notices arrive as HTML: Freemius' messages, 2.x messages, what a plugin printed itself. A card wants
 * one line of text and its buttons apart.
 */
class Markup {

	/** Inline tags a card's text keeps. */
	const INLINE = array(
		'a'      => array(
			'href'   => true,
			'target' => true,
			'rel'    => true,
			'class'  => true,
			'id'     => true,
			'title'  => true,
			'data-*' => true,
		),
		'strong' => array(),
		'b'      => array(),
		'em'     => array(),
		'i'      => array(),
		'code'   => array(),
		'span'   => array( 'class' => true ),
	);

	/**
	 * One line of safe inline HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	public static function inline( $html ) {
		$html = preg_replace( '#<(script|style)\b.*?</\1>#is', '', (string) $html );
		$html = preg_replace( '#<br\s*/?>|</(?:p|div|li|ul|ol|h[1-6]|label)>#i', ' ', $html );
		$html = wp_kses( $html, self::INLINE );
		return trim( preg_replace( '/(?:\s|&nbsp;|\x{00A0})+/u', ' ', $html ) );
	}

	/**
	 * Take the buttons out of a message: `<a class="button">`, and `<a><button></a>` as Freemius writes it.
	 *
	 * @param string $html Message.
	 * @return array{text:string,actions:array[]} `text` is inline HTML; `actions` have `label`, `url`, `primary`, `target`, `attrs`.
	 */
	public static function split( $html ) {

		$html    = (string) $html;
		$actions = array();
		$root    = false === stripos( $html, 'button' ) ? null : self::root( $html );

		if ( $root ) {
			foreach ( iterator_to_array( $root->getElementsByTagName( 'a' ) ) as $link ) {

				$classes = ' ' . $link->getAttribute( 'class' ) . ' ';
				$inner   = $link->getElementsByTagName( 'button' );

				if ( ! $inner->length && ! preg_match( '/ button(?:-[a-z]+)? /', $classes ) ) {
					continue;
				}

				$classes .= $inner->length ? $inner->item( 0 )->getAttribute( 'class' ) . ' ' : '';
				$attrs    = array();

				// What a script finds the button by stays on it.
				foreach ( iterator_to_array( $link->attributes ) as $attr ) {
					if ( 'id' === $attr->name || 0 === strpos( $attr->name, 'data-' ) ) {
						$attrs[ $attr->name ] = $attr->value;
					}
				}
				$own = trim( preg_replace( '/ (?:button(?:-[a-z]+)?)(?= )/', '', $classes ) );
				if ( '' !== $own ) {
					$attrs['class'] = $own;
				}

				$actions[] = array(
					'label'   => self::label( $link->textContent ),
					'url'     => $link->getAttribute( 'href' ),
					'primary' => false !== strpos( $classes, 'button-primary' ),
					'target'  => $link->getAttribute( 'target' ),
					'attrs'   => $attrs,
				);
				$link->parentNode->removeChild( $link );
			}
			if ( $actions ) {
				$html = self::inner( $root );
			}
		}

		return array(
			'text'    => self::inline( $html ),
			'actions' => $actions,
		);
	}

	/**
	 * What a plugin printed on `admin_notices`, one entry per notice; null when it is anything else
	 * than notices (it is then printed untouched).
	 *
	 * @param string $html Printed HTML.
	 * @return array[]|null Each `{ tone, text, actions, rich }`; `rich` is the notice's own markup when it has working parts.
	 */
	public static function notices( $html ) {

		$root = self::root( $html );

		if ( ! $root ) {
			return null;
		}

		$out = array();

		foreach ( iterator_to_array( $root->childNodes ) as $node ) {

			if ( XML_ELEMENT_NODE !== $node->nodeType ) {
				if ( '' !== trim( $node->textContent ) && XML_COMMENT_NODE !== $node->nodeType ) {
					return null;
				}
				continue;
			}

			$classes = ' ' . $node->getAttribute( 'class' ) . ' ';

			if ( 'div' !== strtolower( $node->nodeName ) || ! preg_match( '/ (?:notice|updated|error) /', $classes ) ) {
				return null;
			}

			$tone = 'info';
			foreach ( array(
				'error'   => '/ (?:error|notice-error) /',
				'warning' => '/ notice-warning /',
				'success' => '/ (?:updated|notice-success) /',
			) as $name => $pattern ) {
				if ( preg_match( $pattern, $classes ) ) {
					$tone = $name;
					break;
				}
			}

			$xpath = new \DOMXPath( $node->ownerDocument );
			$rich  = $xpath->query( './/form|.//input|.//select|.//textarea|.//script|.//*[@data-action or @data-nonce or @onclick]', $node )->length > 0;

			if ( $rich ) {
				// WordPress moves every .notice under the page title, except the inline ones.
				$node->setAttribute( 'class', trim( $classes ) . ' inline' );
				$first = $node->getElementsByTagName( 'p' )->item( 0 );
				$out[] = array(
					'tone'    => $tone,
					'text'    => esc_html( trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $first ? $first->textContent : $node->textContent ) ) ),
					'actions' => array(),
					'rich'    => $node->ownerDocument->saveHTML( $node ),
				);
				continue;
			}

			$out[] = array_merge(
				array(
					'tone' => $tone,
					'rich' => '',
				),
				self::split( self::inner( $node ) )
			);
		}

		return $out;
	}

	/**
	 * A button's words without the arrows and dots Freemius ends them with.
	 *
	 * @param string $text Label.
	 * @return string
	 */
	private static function label( $text ) {
		return trim( preg_replace( '/[\s\x{00A0}.\x{2026}\x{2190}-\x{21FF}\x{2794}-\x{27BF}]+$/u', '', trim( $text ) ) );
	}

	/**
	 * Parse a fragment; null without the DOM extension.
	 *
	 * @param string $html HTML.
	 * @return \DOMElement|null
	 */
	private static function root( $html ) {

		if ( ! class_exists( '\DOMDocument' ) || '' === trim( (string) $html ) ) {
			return null;
		}

		$doc    = new \DOMDocument();
		$before = libxml_use_internal_errors( true );
		$ok     = $doc->loadHTML( '<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div>' . $html . '</div></body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $before );

		$body = $ok ? $doc->getElementsByTagName( 'body' )->item( 0 ) : null;

		// A stray closing tag ends the wrapper early: then this isn't markup to rearrange.
		return $body && 1 === $body->childNodes->length && $body->firstChild instanceof \DOMElement ? $body->firstChild : null;
	}

	/**
	 * Inner HTML.
	 *
	 * @param \DOMElement $node Node.
	 * @return string
	 */
	private static function inner( $node ) {
		$html = '';
		foreach ( $node->childNodes as $child ) {
			$html .= $node->ownerDocument->saveHTML( $child );
		}
		return $html;
	}
}
