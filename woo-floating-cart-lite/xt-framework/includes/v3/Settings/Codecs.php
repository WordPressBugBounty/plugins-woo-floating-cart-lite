<?php
/**
 * Codecs between 2.x stored shapes and v3 values.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Storage-compatible mode keeps every saved value exactly as Xirki and the 2.x Settings API store
 * it. decode() turns a stored value into the value the app edits; encode() turns an edited value
 * back into the stored shape, reusing the previous stored value's layout (key order, string
 * format) so that encode( decode( $raw ), $raw ) === $raw, byte for byte.
 *
 * The Store only encodes fields whose value changed; untouched stored values are never rewritten.
 */
class Codecs {

	/**
	 * Decode a stored value.
	 *
	 * @param string $codec Codec id ('' = none).
	 * @param mixed  $raw   Stored value.
	 * @param array  $field Field (the `keyed-map` codec reads its `key`).
	 * @return mixed
	 */
	public static function decode( $codec, $raw, array $field = array() ) {

		switch ( $codec ) {
			case 'keyed-map':
				return self::decode_keyed_map( $raw, self::map_key( $field ) );

			case 'yes-no':
				return 'yes' === $raw || '1' === $raw || 1 === $raw || true === $raw;

			case 'one-zero':
				// Xirki switches and Yes/No button sets store '1' / '0' (older saves: 1, true, 'on').
				return '1' === $raw || 1 === $raw || true === $raw || 'on' === $raw || 'yes' === $raw || 'true' === $raw;

			case 'xirki-repeater':
				return self::decode_repeater( $raw );

			case 'xirki-typography':
			case 'xirki-dimensions':
				if ( is_string( $raw ) ) {
					$decoded = json_decode( $raw, true );
					return is_array( $decoded ) ? $decoded : array();
				}
				return is_array( $raw ) ? $raw : array();

			case 'xirki-color-alpha':
				return is_string( $raw ) ? $raw : '';
		}

		return $raw;
	}

	/**
	 * Encode a value into the stored shape.
	 *
	 * @param string $codec    Codec id ('' = none).
	 * @param mixed  $value    Value from the app.
	 * @param mixed  $previous Previously stored value (shape template), or null.
	 * @param array  $field    Field (the `keyed-map` codec reads its `key`).
	 * @return mixed
	 */
	public static function encode( $codec, $value, $previous = null, array $field = array() ) {

		switch ( $codec ) {
			case 'keyed-map':
				return self::encode_keyed_map( $value, $previous, self::map_key( $field ) );

			case 'yes-no':
				return $value ? 'yes' : 'no';

			case 'one-zero':
				return $value ? '1' : '0';

			case 'xirki-repeater':
				return self::encode_repeater( $value, $previous );

			case 'xirki-typography':
			case 'xirki-dimensions':
				$template = $previous;
				if ( is_string( $template ) ) {
					$template = json_decode( $template, true );
				}
				$merged = self::merge_ordered( is_array( $template ) ? $template : array(), is_array( $value ) ? $value : array() );
				return is_string( $previous ) ? wp_json_encode( $merged ) : $merged;

			case 'xirki-color-alpha':
				return is_string( $value ) ? $value : '';
		}

		return $value;
	}

	/**
	 * Merge a new object into a template, keeping the template's key order; new keys go last.
	 *
	 * @param array $template Previous stored object.
	 * @param array $value    New object.
	 * @return array
	 */
	protected static function merge_ordered( array $template, array $value ) {

		$out = array();

		foreach ( $template as $key => $old ) {
			if ( array_key_exists( $key, $value ) ) {
				$out[ $key ] = $value[ $key ];
			}
		}

		foreach ( $value as $key => $new ) {
			if ( ! array_key_exists( $key, $out ) ) {
				$out[ $key ] = $new;
			}
		}

		return $out;
	}

	/**
	 * Is this the compact repeater string ("key:value,key:value") the XT plugins store.
	 *
	 * @param mixed $raw Stored value.
	 * @return bool
	 */
	protected static function is_pair_string( $raw ) {
		return is_string( $raw ) && '' !== $raw && 'string' !== $raw && null === json_decode( $raw ) && false !== strpos( $raw, ':' );
	}

	/**
	 * Repeater: array of rows, a JSON (optionally URL-encoded) string, or the "key:value,…" string
	 * read by XTFW_Customizer_Helpers::repeater_fields_string_to_array().
	 *
	 * Unlike that helper (which drops empty values), decoding keeps every pair so the string can be
	 * rebuilt exactly.
	 *
	 * @param mixed $raw Stored value.
	 * @return array Rows.
	 */
	protected static function decode_repeater( $raw ) {

		if ( is_array( $raw ) ) {
			return $raw;
		}

		if ( ! is_string( $raw ) || '' === $raw || 'string' === $raw ) {
			return array();
		}

		$json = json_decode( $raw, true );
		if ( ! is_array( $json ) ) {
			$json = json_decode( rawurldecode( $raw ), true );
		}
		if ( is_array( $json ) ) {
			return $json;
		}

		$rows = array();
		foreach ( explode( ',', $raw ) as $pair ) {
			$parts  = explode( ':', $pair, 2 );
			$rows[] = array( $parts[0] => isset( $parts[1] ) ? $parts[1] : '' );
		}

		return $rows;
	}

	/**
	 * Repeater back to the previous stored format.
	 *
	 * @param mixed $value    Rows.
	 * @param mixed $previous Previous stored value.
	 * @return mixed
	 */
	protected static function encode_repeater( $value, $previous ) {

		$rows = is_array( $value ) ? array_values( $value ) : array();

		// The settings app's row key (`_id`) is not part of the 2.x formats: a `key:value` string would
		// gain an `_id:…` pair, read back as a row without the plugin's own keys.
		foreach ( $rows as $i => $row ) {
			if ( is_array( $row ) ) {
				unset( $row['_id'] );
				$rows[ $i ] = $row;
			}
		}

		if ( self::is_pair_string( $previous ) ) {
			$pairs = array();
			foreach ( $rows as $row ) {
				foreach ( (array) $row as $key => $item ) {
					$pairs[] = $key . ':' . ( is_scalar( $item ) ? $item : '' );
				}
			}
			return implode( ',', $pairs );
		}

		if ( is_string( $previous ) && '' !== $previous ) {
			$json = json_decode( $previous, true );
			if ( is_array( $json ) ) {
				return wp_json_encode( $rows );
			}
			if ( is_array( json_decode( rawurldecode( $previous ), true ) ) ) {
				return rawurlencode( wp_json_encode( $rows ) );
			}
		}

		return $rows;
	}

	/**
	 * The sub-field that holds a keyed map's key (`key`, default `key`).
	 *
	 * @param array $field Field.
	 * @return string
	 */
	public static function map_key( array $field ) {
		return isset( $field['key'] ) && is_string( $field['key'] ) && '' !== $field['key'] ? $field['key'] : 'key';
	}

	/**
	 * A row id for a map key: `k_<key>` (letters, digits, `_`, `-`; long or unusual keys are hashed).
	 *
	 * @param string $key Key.
	 * @return string
	 */
	public static function map_row_id( $key ) {
		$clean = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $key );
		return ( '' !== $clean && strlen( $clean ) <= 38 && $clean === (string) $key ) ? 'k_' . $clean : 'k_' . substr( md5( (string) $key ), 0, 12 );
	}

	/**
	 * Keyed map (`name => row`, in order) to collection rows: the key goes into the key sub-field,
	 * `_id` is `k_<key>`. A list is returned as it is (already rows).
	 *
	 * @param mixed  $raw     Stored map.
	 * @param string $key_sub Key sub-field.
	 * @return array
	 */
	protected static function decode_keyed_map( $raw, $key_sub ) {

		if ( is_string( $raw ) && '' !== $raw ) {
			$json = json_decode( $raw, true );
			$raw  = is_array( $json ) ? $json : array();
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}
		if ( array() !== $raw && array_keys( $raw ) === range( 0, count( $raw ) - 1 ) && is_array( reset( $raw ) ) && array_key_exists( $key_sub, reset( $raw ) ) ) {
			return array_values( $raw );
		}

		$rows = array();
		foreach ( $raw as $key => $row ) {
			$row    = is_array( $row ) ? $row : array( 'value' => $row );
			$rows[] = array_merge(
				array(
					'_id'    => self::map_row_id( $key ),
					$key_sub => (string) $key,
				),
				array_diff_key( $row, array( '_id' => true ) )
			);
		}

		return $rows;
	}

	/**
	 * Rows back to the keyed map, in row order. Keys are made unique (`name_2`, `name_3`); keys a
	 * row lacks fall back to `item`; the previous stored row's keys that the collection does not
	 * edit are kept; the key sub-field stays inside the row only when the stored rows had it.
	 *
	 * @param mixed  $value    Rows.
	 * @param mixed  $previous Previous stored map.
	 * @param string $key_sub  Key sub-field.
	 * @return array
	 */
	protected static function encode_keyed_map( $value, $previous, $key_sub ) {

		$previous = is_string( $previous ) ? json_decode( $previous, true ) : $previous;
		$previous = is_array( $previous ) ? $previous : array();
		$inline   = false;
		foreach ( $previous as $old ) {
			if ( is_array( $old ) && array_key_exists( $key_sub, $old ) ) {
				$inline = true;
				break;
			}
		}

		$out = array();
		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$key  = isset( $row[ $key_sub ] ) && is_scalar( $row[ $key_sub ] ) ? trim( (string) $row[ $key_sub ] ) : '';
			$key  = '' !== $key ? $key : 'item';
			$base = $key;
			$n    = 2;
			while ( array_key_exists( $key, $out ) ) {
				$key = $base . '_' . $n;
				++$n;
			}

			unset( $row['_id'] );
			if ( ! $inline ) {
				unset( $row[ $key_sub ] );
			} else {
				$row[ $key_sub ] = $key;
			}

			$old         = isset( $previous[ $key ] ) && is_array( $previous[ $key ] ) ? $previous[ $key ] : array();
			$out[ $key ] = array_merge( $old, $row );
		}

		return $out;
	}
}
