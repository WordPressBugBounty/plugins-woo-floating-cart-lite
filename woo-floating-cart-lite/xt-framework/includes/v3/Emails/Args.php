<?php
/**
 * Arguments of an email.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns the ids an email was queued with into objects, and both into `{key}` placeholders. Shared by
 * the marketing emails (Email) and the service mail (Service).
 */
class Args {

	/**
	 * Load related objects for ids in the arguments.
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function hydrate( array $args ) {

		if ( isset( $args['product_id'] ) && ! isset( $args['product'] ) && function_exists( 'wc_get_product' ) ) {
			$args['product'] = wc_get_product( (int) $args['product_id'] );
		}

		if ( isset( $args['order_id'] ) && ! isset( $args['order'] ) && function_exists( 'wc_get_order' ) ) {
			$args['order'] = wc_get_order( (int) $args['order_id'] );
		}

		if ( isset( $args['user_id'] ) && ! isset( $args['user'] ) ) {
			$args['user'] = get_userdata( (int) $args['user_id'] );
		}

		return $args;
	}

	/**
	 * `{key}` placeholders from the arguments (scalars, and objects with a name).
	 *
	 * @param array $args Arguments.
	 * @return array
	 */
	public static function placeholders( array $args ) {

		$out = array();

		foreach ( $args as $key => $value ) {
			if ( is_scalar( $value ) ) {
				$out[ '{' . $key . '}' ] = (string) $value;
			} elseif ( is_object( $value ) && method_exists( $value, 'get_name' ) ) {
				$out[ '{' . $key . '}' ] = wp_strip_all_tags( (string) $value->get_name() );
			} elseif ( is_object( $value ) && isset( $value->display_name ) ) {
				$out[ '{' . $key . '}' ] = (string) $value->display_name;
			}
		}

		return $out;
	}
}
