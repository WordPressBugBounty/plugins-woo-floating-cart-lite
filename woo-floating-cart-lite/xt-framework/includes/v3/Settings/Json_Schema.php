<?php
/**
 * JSON Schema validation.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates with WordPress' rest_validate_value_from_schema() when it is loaded, otherwise with a
 * small subset of the same rules (type, enum, minimum, maximum, multipleOf, minLength, maxLength,
 * pattern, format, items, properties, additionalProperties, minItems, maxItems) so unit tests and early
 * callers behave the same.
 */
class Json_Schema {

	/**
	 * Validate a value.
	 *
	 * @param mixed  $value  Value.
	 * @param array  $schema Schema fragment.
	 * @param string $param  Parameter name for messages.
	 * @return true|string True, or the error message.
	 */
	public static function validate( $value, array $schema, $param = 'value' ) {

		if ( array() === $schema ) {
			return true;
		}

		if ( function_exists( 'rest_validate_value_from_schema' ) && class_exists( 'WP_Error' ) ) {
			$result = rest_validate_value_from_schema( $value, $schema, $param );
			if ( is_wp_error( $result ) ) {
				return $result->get_error_message();
			}
			return true;
		}

		return self::fallback( $value, $schema, $param );
	}

	/**
	 * Built-in subset.
	 *
	 * @param mixed  $value  Value.
	 * @param array  $schema Schema.
	 * @param string $param  Name.
	 * @return true|string
	 */
	protected static function fallback( $value, array $schema, $param ) {

		$type = isset( $schema['type'] ) ? $schema['type'] : null;

		if ( null !== $type && ! self::is_type( $value, $type ) ) {
			return sprintf( '%s is not of type %s.', $param, is_array( $type ) ? implode( ',', $type ) : $type );
		}

		if ( isset( $schema['enum'] ) && is_array( $schema['enum'] ) && ! in_array( $value, $schema['enum'], true ) ) {
			return sprintf( '%s is not one of %s.', $param, implode( ', ', $schema['enum'] ) );
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			if ( isset( $schema['minimum'] ) && $value < $schema['minimum'] ) {
				return sprintf( '%s must be greater than or equal to %s', $param, $schema['minimum'] );
			}
			if ( isset( $schema['maximum'] ) && $value > $schema['maximum'] ) {
				return sprintf( '%s must be less than or equal to %s', $param, $schema['maximum'] );
			}
			if ( isset( $schema['multipleOf'] ) && $schema['multipleOf'] > 0 ) {
				$ratio = $value / $schema['multipleOf'];
				if ( abs( $ratio - round( $ratio ) ) > 1e-9 ) {
					return sprintf( '%s must be a multiple of %s.', $param, $schema['multipleOf'] );
				}
			}
		}

		if ( is_string( $value ) ) {
			$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value );
			if ( isset( $schema['minLength'] ) && $length < $schema['minLength'] ) {
				return sprintf( '%s must be at least %d characters long.', $param, $schema['minLength'] );
			}
			if ( isset( $schema['maxLength'] ) && $length > $schema['maxLength'] ) {
				return sprintf( '%s must be at most %d characters long.', $param, $schema['maxLength'] );
			}
			if ( isset( $schema['pattern'] ) && ! preg_match( '#' . str_replace( '#', '\\#', $schema['pattern'] ) . '#u', $value ) ) {
				return sprintf( '%s does not match pattern %s.', $param, $schema['pattern'] );
			}
			if ( isset( $schema['format'] ) ) {
				$valid = true;
				if ( 'email' === $schema['format'] ) {
					$valid = (bool) filter_var( $value, FILTER_VALIDATE_EMAIL );
				} elseif ( 'uri' === $schema['format'] ) {
					$valid = (bool) filter_var( $value, FILTER_VALIDATE_URL );
				} elseif ( 'hex-color' === $schema['format'] ) {
					$valid = (bool) preg_match( '/^#([0-9a-fA-F]{3}){1,2}$/', $value );
				}
				if ( ! $valid ) {
					return sprintf( '%s is not a valid %s.', $param, $schema['format'] );
				}
			}
		}

		if ( is_array( $value ) ) {

			if ( isset( $schema['maxItems'] ) && count( $value ) > $schema['maxItems'] ) {
				return sprintf( '%s must contain at most %d items.', $param, $schema['maxItems'] );
			}

			if ( isset( $schema['minItems'] ) && count( $value ) < $schema['minItems'] ) {
				return sprintf( '%s must contain at least %d items.', $param, $schema['minItems'] );
			}

			if ( 'array' === $type && isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				foreach ( array_values( $value ) as $i => $item ) {
					$result = self::fallback( $item, $schema['items'], $param . '[' . $i . ']' );
					if ( true !== $result ) {
						return $result;
					}
				}
			}

			if ( 'object' === $type ) {
				$properties = isset( $schema['properties'] ) && is_array( $schema['properties'] ) ? $schema['properties'] : array();
				foreach ( $value as $key => $item ) {
					if ( isset( $properties[ $key ] ) ) {
						$result = self::fallback( $item, $properties[ $key ], $param . '[' . $key . ']' );
						if ( true !== $result ) {
							return $result;
						}
					} elseif ( isset( $schema['additionalProperties'] ) && false === $schema['additionalProperties'] ) {
						return sprintf( '%1$s is not a valid property of Object (%2$s).', $key, $param );
					}
				}
			}
		}

		return true;
	}

	/**
	 * JSON type check (same leniency as WordPress for numeric strings is not applied: values come from JSON).
	 *
	 * @param mixed        $value Value.
	 * @param string|array $type  Type(s).
	 * @return bool
	 */
	protected static function is_type( $value, $type ) {

		foreach ( (array) $type as $one ) {
			switch ( $one ) {
				case 'string':
					if ( is_string( $value ) ) {
						return true;
					}
					break;
				case 'integer':
					if ( is_int( $value ) || ( is_float( $value ) && floor( $value ) === $value ) ) {
						return true;
					}
					break;
				case 'number':
					if ( is_int( $value ) || is_float( $value ) ) {
						return true;
					}
					break;
				case 'boolean':
					if ( is_bool( $value ) ) {
						return true;
					}
					break;
				case 'array':
					if ( is_array( $value ) && ( array() === $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) ) ) {
						return true;
					}
					break;
				case 'object':
					if ( is_array( $value ) || is_object( $value ) ) {
						return true;
					}
					break;
				case 'null':
					if ( null === $value ) {
						return true;
					}
					break;
			}
		}

		return false;
	}
}
