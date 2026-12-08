<?php
/**
 * Evaluator of show_if conditions.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates `show_if` conditions exactly like the admin app does (packages/admin), so a field the
 * app hides is also hidden (and not required) on the server.
 *
 * Shapes: `array( field, op, value )`, `array( 'all' => array( cond, ... ) )`, `array( 'any' => array( cond, ... ) )`,
 * or a plain list of conditions (treated as `all`). Ops: `=`, `!=`, `in`, `not_in`, `truthy`, `falsy`.
 *
 * Semantics (shared with TypeScript):
 * - The value of a responsive field is its desktop value.
 * - `=` / `!=` compare JSON values strictly (`1` and `'1'` differ, `true` and `'1'` differ); arrays compare by content.
 * - `in` / `not_in` take a list; a non-list value is treated as a one-item list. Membership uses `=`.
 * - Truthiness follows JavaScript except that an empty array (or empty object) is falsy:
 *   falsy = null, false, 0, 0.0, '' and empty arrays. `'0'` is truthy.
 * - A condition on an unknown field reads null. An unknown op is false. An empty `all` is true, an empty `any` is false.
 */
class Conditions {

	/**
	 * Evaluate a condition against values.
	 *
	 * @param mixed $condition show_if declaration (empty means always shown).
	 * @param array $values    Current values by field id.
	 * @return bool
	 */
	public static function evaluate( $condition, array $values ) {

		if ( empty( $condition ) || ! is_array( $condition ) ) {
			return true;
		}

		if ( isset( $condition['all'] ) && is_array( $condition['all'] ) ) {
			foreach ( $condition['all'] as $child ) {
				if ( ! self::evaluate_child( $child, $values ) ) {
					return false;
				}
			}
			return true;
		}

		if ( isset( $condition['any'] ) && is_array( $condition['any'] ) ) {
			foreach ( $condition['any'] as $child ) {
				if ( self::evaluate_child( $child, $values ) ) {
					return true;
				}
			}
			return false;
		}

		if ( self::is_leaf( $condition ) ) {
			return self::leaf( $condition, $values );
		}

		// A list of conditions: all must hold.
		foreach ( $condition as $child ) {
			if ( ! self::evaluate_child( $child, $values ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate a nested condition (an empty child is true).
	 *
	 * @param mixed $child  Condition.
	 * @param array $values Values.
	 * @return bool
	 */
	protected static function evaluate_child( $child, array $values ) {

		if ( ! is_array( $child ) || array() === $child ) {
			return true;
		}

		return self::evaluate( $child, $values );
	}

	/**
	 * Is this a `[field, op, value?]` triple.
	 *
	 * @param array $condition Condition.
	 * @return bool
	 */
	protected static function is_leaf( array $condition ) {
		return isset( $condition[0], $condition[1] ) && is_string( $condition[0] ) && is_string( $condition[1] );
	}

	/**
	 * Evaluate one triple.
	 *
	 * @param array $condition `[field, op, value]`.
	 * @param array $values    Values.
	 * @return bool
	 */
	protected static function leaf( array $condition, array $values ) {

		$field    = $condition[0];
		$operator = $condition[1];
		$expected = array_key_exists( 2, $condition ) ? $condition[2] : null;
		$actual   = array_key_exists( $field, $values ) ? $values[ $field ] : null;

		if ( self::is_responsive_value( $actual ) ) {
			$actual = $actual['desktop'];
		}

		switch ( $operator ) {
			case '=':
			case '==':
				return self::equals( $actual, $expected );
			case '!=':
				return ! self::equals( $actual, $expected );
			case 'in':
				return self::in( $actual, $expected );
			case 'not_in':
				return ! self::in( $actual, $expected );
			case 'truthy':
				return self::truthy( $actual );
			case 'falsy':
				return ! self::truthy( $actual );
		}

		return false;
	}

	/**
	 * Is this a {desktop, tablet, phone} value.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_responsive_value( $value ) {
		return is_array( $value ) && array_key_exists( 'desktop', $value ) && ! array_diff( array_keys( $value ), array( 'desktop', 'tablet', 'phone' ) );
	}

	/**
	 * Strict JSON equality.
	 *
	 * @param mixed $a Value.
	 * @param mixed $b Value.
	 * @param bool  $ordered Maps must also list their keys in the same order (a field's `ordered`: an
	 *                       ordered map such as `name => row`, where a pure reorder is a change).
	 * @return bool
	 */
	public static function equals( $a, $b, $ordered = false ) {

		if ( is_float( $a ) || is_float( $b ) ) {
			// JSON has one number type: 2 and 2.0 are equal.
			return ( is_int( $a ) || is_float( $a ) ) && ( is_int( $b ) || is_float( $b ) ) && (float) $a === (float) $b;
		}

		if ( is_array( $a ) && is_array( $b ) ) {
			if ( count( $a ) !== count( $b ) ) {
				return false;
			}
			if ( $ordered && array_keys( $a ) !== array_keys( $b ) ) {
				return false;
			}
			foreach ( $a as $key => $item ) {
				if ( ! array_key_exists( $key, $b ) || ! self::equals( $item, $b[ $key ], $ordered ) ) {
					return false;
				}
			}
			return true;
		}

		return $a === $b;
	}

	/**
	 * Membership.
	 *
	 * @param mixed $actual   Value.
	 * @param mixed $expected List.
	 * @return bool
	 */
	protected static function in( $actual, $expected ) {

		$list = is_array( $expected ) ? $expected : array( $expected );

		foreach ( $list as $item ) {
			if ( self::equals( $actual, $item ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Truthiness (JavaScript rules, empty arrays falsy).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function truthy( $value ) {

		if ( null === $value || false === $value || '' === $value || 0 === $value || 0.0 === $value ) {
			return false;
		}

		if ( is_array( $value ) ) {
			return array() !== $value;
		}

		return true;
	}
}
