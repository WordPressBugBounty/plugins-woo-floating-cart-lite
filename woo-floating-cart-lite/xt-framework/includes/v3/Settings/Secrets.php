<?php
/**
 * Secret settings (API keys).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Values of `secret` fields, kept apart from the other settings in `{option base}_xtfw_secrets`
 * (one array option, never autoloaded).
 *
 * Keeping them out of the settings option means every path that copies the settings (export,
 * Export all, history snapshots, restore, the preview draft, the schema JSON, the 2.x support dump)
 * never sees them, and they are not loaded into the autoloaded options cache on every request.
 *
 * A field may name a wp-config.php constant (`'constant' => 'MY_PLUGIN_API_KEY'`): when it is
 * defined with a non-empty value it wins, and the field is read-only in the admin.
 *
 * The admin only ever receives a placeholder: `{ set: bool, last4?: string, source?: 'option'|'constant' }`.
 */
class Secrets {

	/**
	 * Values shorter than this never show their last four characters.
	 */
	const LAST4_MIN_LENGTH = 12;

	/**
	 * Longest accepted value.
	 */
	const MAX_LENGTH = 4096;

	/**
	 * Option name.
	 *
	 * @var string
	 */
	protected $option;

	/**
	 * Constructor.
	 *
	 * @param string $option_base Option base (Schema::option_base()).
	 */
	public function __construct( $option_base ) {
		$this->option = $option_base . '_xtfw_secrets';
	}

	/**
	 * Option name.
	 *
	 * @return string
	 */
	public function option() {
		return $this->option;
	}

	/**
	 * Every stored secret.
	 *
	 * @return array<string,string>
	 */
	protected function all() {
		$values = get_option( $this->option, array() );
		return is_array( $values ) ? $values : array();
	}

	/**
	 * Stored value of a field ('' when none).
	 *
	 * @param string $id Field id.
	 * @return string
	 */
	public function stored( $id ) {
		$all = $this->all();
		return isset( $all[ $id ] ) && is_string( $all[ $id ] ) ? $all[ $id ] : '';
	}

	/**
	 * Store a value ('' removes it).
	 *
	 * @param string $id    Field id.
	 * @param string $value Value.
	 * @return bool Whether the stored value changed.
	 * @throws Busy When somebody else keeps saving; nothing was written.
	 */
	public function put( $id, $value ) {

		$value = (string) $value;

		return Option_Lock::run(
			$this->option,
			function () use ( $id, $value ) {

				$all = $this->all();

				if ( ( isset( $all[ $id ] ) ? (string) $all[ $id ] : '' ) === $value ) {
					return false;
				}

				if ( '' === $value ) {
					unset( $all[ $id ] );
				} else {
					$all[ $id ] = $value;
				}

				if ( ! $all ) {
					delete_option( $this->option );
				} elseif ( false === get_option( $this->option, false ) ) {
					add_option( $this->option, $all, '', false );
				} else {
					update_option( $this->option, $all, false );
				}

				return true;
			}
		);
	}

	/**
	 * Value of the field's wp-config.php constant, or null when it names none or it is not defined (or empty).
	 *
	 * @param array $field Normalized field.
	 * @return string|null
	 */
	public static function constant_value( array $field ) {

		$name = isset( $field['constant'] ) ? (string) $field['constant'] : '';

		if ( '' === $name || ! defined( $name ) ) {
			return null;
		}

		$value = constant( $name );

		return is_scalar( $value ) && ! is_bool( $value ) && '' !== (string) $value ? (string) $value : null;
	}

	/**
	 * Real value for server use: the constant first, else the stored value.
	 *
	 * @param array $field Normalized field.
	 * @return string
	 */
	public function value( array $field ) {
		$constant = self::constant_value( $field );
		return null !== $constant ? $constant : $this->stored( $field['id'] );
	}

	/**
	 * Placeholder the admin gets instead of the value: `{ set, last4?, source? }`.
	 *
	 * @param array $field Normalized field.
	 * @return array{set:bool,last4?:string,source?:string}
	 */
	public function state( array $field ) {

		$constant = self::constant_value( $field );
		$value    = null !== $constant ? $constant : $this->stored( $field['id'] );

		if ( '' === $value ) {
			return array( 'set' => false );
		}

		$state = array( 'set' => true );

		if ( self::length( $value ) >= self::LAST4_MIN_LENGTH ) {
			$state['last4'] = self::tail( $value );
		}

		$state['source'] = null !== $constant ? 'constant' : 'option';

		return $state;
	}

	/**
	 * What a submitted value asks for.
	 *
	 * - a non-empty string, or `{ value: '…' }`: set it;
	 * - `{ clear: true }`: remove it;
	 * - '', null, the placeholder echoed back (`{ set, last4 }`) or `{ value: '' }`: no change, so saving
	 *   other fields (or re-posting what GET returned) never wipes the key.
	 *
	 * @param mixed $value Submitted value.
	 * @return array|null|false array( 'set', string ), array( 'clear' ), null for no change, false when malformed.
	 */
	public static function parse_input( $value ) {

		if ( null === $value || '' === $value ) {
			return null;
		}

		if ( $value instanceof \stdClass ) {
			$value = get_object_vars( $value );
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			$value = (string) $value;
		}

		if ( is_string( $value ) ) {
			return array( 'set', $value );
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		if ( array_key_exists( 'clear', $value ) ) {
			return true === $value['clear'] || 1 === $value['clear'] || '1' === $value['clear'] || 'true' === $value['clear'] ? array( 'clear' ) : null;
		}

		if ( array_key_exists( 'value', $value ) ) {
			return is_array( $value['value'] ) || is_bool( $value['value'] ) ? false : self::parse_input( $value['value'] );
		}

		// The placeholder from GET /settings sent back unchanged.
		if ( array_key_exists( 'set', $value ) ) {
			return null;
		}

		return false;
	}

	/**
	 * Length in characters.
	 *
	 * @param string $value Value.
	 * @return int
	 */
	protected static function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}

	/**
	 * Last four characters.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	protected static function tail( $value ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $value, -4, null, 'UTF-8' ) : substr( $value, -4 );
	}
}
