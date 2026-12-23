<?php
/**
 * Markup of the storefront sheet (3.0.0.49).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prints the `<dialog>` that includes/modules/sheet opens, and loads its script and style.
 *
 * For example:
 *
 *     echo Sheet::html(
 *         array(
 *             'id'    => 'shop-filters',
 *             'title' => __( 'Filters', 'my-plugin' ),
 *             'body'  => $escaped_html,
 *         )
 *     );
 *     echo '<button type="button" data-xtfw-sheet-open="shop-filters" aria-haspopup="dialog">…</button>';
 */
class Sheet {

	/**
	 * Markup of one sheet.
	 *
	 * @since 3.0.0.49
	 * @param array $args {
	 *     Sheet.
	 *
	 *     @type string $id     Required. Id of the element.
	 *     @type string $title  Required. Heading, also the name screen readers say.
	 *     @type string $body   HTML, already escaped by the caller.
	 *     @type string $foot   HTML that stays in reach under the body, already escaped. '' = none.
	 *     @type string $kind   On larger screens: 'side' (default), 'modal' (in the middle) or
	 *                          'inline' (part of the page there, a sheet on phones only).
	 *     @type bool   $keep   True: a click outside does not close it (a half-filled form).
	 *     @type string $class  Extra classes.
	 *     @type int    $level  Heading level, 2 by default.
	 * }
	 * @return string HTML, '' without an id.
	 */
	public static function html( array $args ) {

		$args = array_merge(
			array(
				'id'    => '',
				'title' => '',
				'body'  => '',
				'foot'  => '',
				'kind'  => 'side',
				'keep'  => false,
				'class' => '',
				'level' => 2,
			),
			$args
		);

		$id = (string) $args['id'];

		if ( '' === $id ) {
			return '';
		}

		Assets::enqueue_sheet();

		$class = 'xtfw-sheet';
		if ( in_array( $args['kind'], array( 'modal', 'inline' ), true ) ) {
			$class .= ' xtfw-sheet--' . $args['kind'];
		}
		if ( '' !== (string) $args['class'] ) {
			$class .= ' ' . $args['class'];
		}

		$tag   = 'h' . max( 1, min( 6, (int) $args['level'] ) );
		$html  = '<dialog class="' . esc_attr( $class ) . '" id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $id ) . '-title"' . ( $args['keep'] ? ' data-xtfw-sheet-keep' : '' ) . '>';
		$html .= '<div class="xtfw-sheet__head"><' . $tag . ' class="xtfw-sheet__title" id="' . esc_attr( $id ) . '-title">' . esc_html( $args['title'] ) . '</' . $tag . '>';
		$html .= '<button type="button" class="xtfw-sheet__close" data-xtfw-sheet-close aria-label="' . esc_attr__( 'Close', 'xt-framework' ) . '">';
		$html .= '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6 6 18"/></svg></button></div>';
		$html .= '<div class="xtfw-sheet__body">' . $args['body'] . '</div>';

		if ( '' !== (string) $args['foot'] ) {
			$html .= '<div class="xtfw-sheet__foot">' . $args['foot'] . '</div>';
		}

		return $html . '</dialog>';
	}
}
