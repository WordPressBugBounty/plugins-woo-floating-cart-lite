<?php
/**
 * 2.x Customizer outputs that read a custom property, so the live preview sets one variable.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage-compatible Customizer plugins (Quick View, Variation Swatches) print their colours as
 * selector rules from Xirki `output` (`.x { color: #f00 }`). For a schema field declaring
 * `'css' => array( 'customizer' => true )` this rewrites each of its outputs to read the field's
 * custom property and adds one output that prints the property:
 *
 *     :root { --xt-wooqv-trigger-bg-color: #f00 }
 *     .xt_wooqv-trigger { background-color: var(--xt-wooqv-trigger-bg-color) !important }
 *
 * Same selectors, media queries, order and computed values as before; Xirki still prints nothing
 * for an empty value (so "empty follows the theme" holds). The preview bridge then only sets the
 * property. Outputs the property cannot carry (a `function` such as a body class, a
 * `sanitize_callback`, a `choice` of an array value) are left as they are; such a field declares
 * `settle` so the preview also re-renders its part.
 *
 * Not applied in the old Customizer's own preview (its `auto` transport reads the outputs).
 */
class Customizer_Vars {

	/**
	 * Rewrite the Xirki fields (the `{prefix}_customizer_fields` filter).
	 *
	 * A `pattern_replace` token naming such a field (another field's rule that prints this colour, e.g. a
	 * shadow built from blur, spread and colour) reads the property too, but only while the colour is
	 * stored: Xirki fills those tokens from the stored option without the default, so an unstored colour
	 * keeps printing as it did.
	 *
	 * @param array         $fields Xirki field definitions.
	 * @param Schema        $schema Schema.
	 * @param callable|null $stored Stored raw value of a field id (default: read the schema's storage).
	 * @return array
	 */
	public static function rewrite( array $fields, Schema $schema, $stored = null ) {

		$vars = self::vars( $schema );

		if ( ! $vars ) {
			return $fields;
		}

		if ( ! is_callable( $stored ) ) {
			$stored = self::stored_reader( $schema );
		}

		foreach ( $fields as $i => $field ) {

			if ( empty( $field['output'] ) || ! is_array( $field['output'] ) ) {
				continue;
			}

			$id = isset( $field['id'] ) ? (string) $field['id'] : '';

			if ( isset( $vars[ $id ] ) ) {
				$field['output'] = self::rewrite_outputs( $field['output'], $vars[ $id ] );
			}

			foreach ( $field['output'] as $k => $output ) {
				if ( ! is_array( $output ) || empty( $output['pattern_replace'] ) || ! is_array( $output['pattern_replace'] ) || ! isset( $output['value_pattern'] ) || ! is_string( $output['value_pattern'] ) ) {
					continue;
				}
				foreach ( $output['pattern_replace'] as $token => $ref ) {
					if ( ! isset( $vars[ $ref ] ) || '' === (string) $token ) {
						continue;
					}
					$value = call_user_func( $stored, $ref );
					if ( null === $value || '' === $value || is_array( $value ) ) {
						continue;
					}
					$output['value_pattern'] = str_replace( (string) $token, 'var(' . $vars[ $ref ]['var'] . ')', $output['value_pattern'] );
					unset( $output['pattern_replace'][ $token ] );
				}
				if ( ! $output['pattern_replace'] ) {
					unset( $output['pattern_replace'] );
				}
				$field['output'][ $k ] = $output;
			}

			$fields[ $i ] = $field;
		}

		return $fields;
	}

	/**
	 * Reads a field's stored raw value from the schema's storage (null when not stored).
	 *
	 * @param Schema $schema Schema.
	 * @return callable
	 */
	protected static function stored_reader( Schema $schema ) {

		$storage = $schema->storage();

		return function ( $id ) use ( $storage ) {
			if ( ! function_exists( 'get_option' ) ) {
				return null;
			}
			if ( 'per-field' === $storage['type'] ) {
				$value = get_option( $storage['prefix'] . $id, null );
				return false === $value ? null : $value;
			}
			$all = get_option( $storage['option'] );
			return is_array( $all ) && isset( $all[ $id ] ) ? $all[ $id ] : null;
		};
	}

	/**
	 * The outputs of one field, reading `$css['var']`.
	 *
	 * @param array $outputs Xirki outputs.
	 * @param array $css     Normalized `css` declaration.
	 * @return array
	 */
	public static function rewrite_outputs( array $outputs, array $css ) {

		$var       = $css['var'];
		$rewritten = 0;

		foreach ( $outputs as $k => $output ) {
			if ( ! self::can_carry( $output ) ) {
				continue;
			}
			$pattern = isset( $output['value_pattern'] ) && is_string( $output['value_pattern'] ) && '' !== $output['value_pattern'] ? $output['value_pattern'] : '$';
			if ( false === strpos( $pattern, '$' ) ) {
				continue;
			}
			$outputs[ $k ]['value_pattern'] = str_replace( '$', 'var(' . $var . ')', $pattern );
			++$rewritten;
		}

		if ( $rewritten ) {
			$root = array(
				'element'  => $css['selector'],
				'property' => $var,
			);
			if ( '' !== $css['pattern'] ) {
				$root['value_pattern'] = $css['pattern'];
			}
			array_unshift( $outputs, $root );
		}

		return $outputs;
	}

	/**
	 * Whether an output prints `property: value` with the raw value in its pattern.
	 *
	 * @param mixed $output Xirki output.
	 * @return bool
	 */
	public static function can_carry( $output ) {

		if ( ! is_array( $output ) || empty( $output['element'] ) || empty( $output['property'] ) ) {
			return false;
		}

		foreach ( array( 'function', 'sanitize_callback', 'js_callback', 'choice' ) as $key ) {
			if ( isset( $output[ $key ] ) ) {
				return false;
			}
		}

		return 0 !== strpos( (string) $output['property'], '--' );
	}

	/**
	 * CSS text of the rules the outputs print with the property (for the audit): `element{property:value}`.
	 *
	 * @param array $fields Xirki field definitions (rewritten).
	 * @return string
	 */
	public static function consumers( array $fields ) {

		$css = '';

		foreach ( $fields as $field ) {
			if ( empty( $field['output'] ) || ! is_array( $field['output'] ) ) {
				continue;
			}
			foreach ( $field['output'] as $output ) {
				if ( ! is_array( $output ) || empty( $output['value_pattern'] ) || ! is_string( $output['value_pattern'] ) || false === strpos( $output['value_pattern'], 'var(--' ) ) {
					continue;
				}
				$element = is_array( $output['element'] ) ? implode( ',', $output['element'] ) : (string) $output['element'];
				$css    .= $element . '{' . $output['property'] . ':' . $output['value_pattern'] . "}\n";
			}
		}

		return $css;
	}

	/**
	 * Fields declaring `css.customizer`, by id.
	 *
	 * @param Schema $schema Schema.
	 * @return array<string,array>
	 */
	protected static function vars( Schema $schema ) {

		$out = array();

		foreach ( $schema->css_fields() as $id => $field ) {
			if ( ! empty( $field['css']['customizer'] ) && empty( $field['responsive'] ) ) {
				$out[ $id ] = $field['css'];
			}
		}

		return $out;
	}
}
