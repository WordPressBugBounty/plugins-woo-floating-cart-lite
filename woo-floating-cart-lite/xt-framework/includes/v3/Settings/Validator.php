<?php
/**
 * Settings validation and sanitizing.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates a patch of values against the compiled JSON Schema, then sanitizes each value by its
 * type. Unknown, read-only, locked (Pro without a licence) and module-off fields are ignored and
 * reported; invalid values produce a `{ id: message }` error map.
 */
class Validator {

	/**
	 * Schema.
	 *
	 * @var Schema
	 */
	protected $schema;

	/**
	 * Pro is active.
	 *
	 * @var bool
	 */
	protected $is_pro;

	/**
	 * Module states (id => bool); null when every module counts as on.
	 *
	 * @var array|null
	 */
	protected $modules;

	/**
	 * Storage type (native, array, per-field): storage-compatible modes sanitize text the way 2.x stored it.
	 *
	 * @var string
	 */
	protected $storage;

	/**
	 * Constructor.
	 *
	 * @param Schema      $schema  Schema.
	 * @param bool        $is_pro  Pro is active.
	 * @param array|null  $modules Module states.
	 * @param string|null $storage Storage type (default: the schema's).
	 */
	public function __construct( Schema $schema, $is_pro = false, $modules = null, $storage = null ) {
		$this->schema  = $schema;
		$this->is_pro  = (bool) $is_pro;
		$this->modules = is_array( $modules ) ? $modules : null;
		$this->storage = null !== $storage ? (string) $storage : $schema->storage()['type'];
	}

	/**
	 * Is the field shown by its show_if for these values.
	 *
	 * @param string $id     Field id.
	 * @param array  $values Values by id.
	 * @return bool
	 */
	public function is_visible( $id, array $values ) {

		$field = $this->schema->field( $id );

		return $field ? Conditions::evaluate( $field['show_if'], $values ) : false;
	}

	/**
	 * Why a field cannot be written, or '' when it can.
	 *
	 * Secret fields are only written by Store::save() (they never come through validate(), so
	 * import files, preview drafts and restores cannot carry one): `secret` unless `$allow_secret`.
	 *
	 * @param string $id           Field id.
	 * @param bool   $allow_secret Check a secret field like any other (Store::save()).
	 * @return string unknown|readonly|secret|locked|module|capability|''
	 */
	public function ignore_reason( $id, $allow_secret = false ) {

		$field = $this->schema->field( $id );

		if ( ! $field ) {
			return 'unknown';
		}

		if ( ! $field['writable'] ) {
			return 'readonly';
		}

		if ( ! empty( $field['secret'] ) && ! $allow_secret ) {
			return 'secret';
		}

		if ( 'pro' === $field['tier'] && ! $this->is_pro ) {
			return 'locked';
		}

		if ( null !== $this->modules && '' !== $field['module'] && empty( $this->modules[ $field['module'] ] ) ) {
			return 'module';
		}

		if ( ! $this->user_can_edit( $field ) ) {
			return 'capability';
		}

		return '';
	}

	/**
	 * Field-level capability: a field's own `capability`, and for CSS code fields `edit_css`
	 * (plus `unfiltered_html` on multisite), on top of the plugin capability the route checks.
	 *
	 * @param array $field Field.
	 * @return bool
	 */
	protected function user_can_edit( array $field ) {

		if ( ! function_exists( 'current_user_can' ) ) {
			return true;
		}

		$caps = array();

		if ( ! empty( $field['capability'] ) && is_string( $field['capability'] ) ) {
			$caps[] = $field['capability'];
		}

		if ( 'code' === $field['type'] ) {
			$caps[] = 'edit_css';
			if ( function_exists( 'is_multisite' ) && is_multisite() ) {
				$caps[] = 'unfiltered_html';
			}
		}

		foreach ( $caps as $cap ) {
			if ( ! current_user_can( $cap ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The field as the sanitizers see it (carries the storage mode for 2.x-compatible text sanitizing).
	 *
	 * @param array $field Field.
	 * @return array
	 */
	protected function sanitize_field( array $field ) {
		$field['storage_mode'] = $this->storage;
		return $field;
	}

	/**
	 * Validate and sanitize a patch.
	 *
	 * @param array $input   Values by id (responsive values as device maps or a single value for every device).
	 * @param array $current Current values by id (used for show_if and to complete partial device maps).
	 * @return array{values:array,errors:array,ignored:array}
	 */
	public function validate( array $input, array $current = array() ) {

		$values  = array();
		$errors  = array();
		$ignored = array();
		$types   = $this->schema->types();

		// show_if reads the values as they will be after this patch.
		$merged = array_merge( $current, $input );

		foreach ( $input as $id => $value ) {

			$id     = (string) $id;
			$reason = $this->ignore_reason( $id );

			if ( '' !== $reason ) {
				$ignored[] = array(
					'id'     => $id,
					'reason' => $reason,
				);
				continue;
			}

			$field    = $this->schema->field( $id );
			$sanitize = $this->sanitize_field( $field );

			// A choice marked Pro cannot be picked without the licence.
			if ( ! $this->is_pro && Schema::uses_pro_option( $field, $value ) ) {
				$ignored[] = array(
					'id'     => $id,
					'reason' => 'locked',
				);
				continue;
			}

			if ( $field['responsive'] ) {

				if ( ! Responsive::is_map( $value ) ) {
					$value = array( 'desktop' => $value );
				}

				$item  = $types->item_schema( $field );
				$clean = array();

				foreach ( $value as $device => $device_value ) {

					$error = $this->check( $field, $device_value, $item, $id . '[' . $device . ']', $merged );

					if ( true !== $error ) {
						$errors[ $id ] = $error;
						continue 2;
					}

					$clean[ $device ] = $types->sanitize( $sanitize, $device_value );
				}

				$values[ $id ] = $clean;
				continue;
			}

			$error = $this->check( $field, $value, $types->item_schema( $field ), $id, $merged );

			if ( true !== $error ) {
				$errors[ $id ] = $error;
				continue;
			}

			$values[ $id ] = $types->sanitize( $sanitize, $value );
		}

		return array(
			'values'  => $values,
			'errors'  => $errors,
			'ignored' => $ignored,
		);
	}

	/**
	 * Check one value.
	 *
	 * @param array  $field  Field.
	 * @param mixed  $value  Value.
	 * @param array  $schema Item schema.
	 * @param string $param  Name for messages.
	 * @param array  $values Values for show_if.
	 * @return true|string
	 */
	protected function check( array $field, $value, array $schema, $param, array $values ) {

		$empty = null === $value || '' === $value || array() === $value;

		if ( $empty && ! $field['required'] ) {
			// Empty optional values skip format checks (an empty URL or colour means "not set").
			if ( null === $value ) {
				return true;
			}
			if ( isset( $schema['type'] ) && 'string' === $schema['type'] && '' === $value ) {
				return true;
			}
			if ( 'number' === $field['type'] && '' === $value ) {
				/* translators: %s: field label. */
				return ! empty( $field['allow_empty'] ) ? true : sprintf( __( '%s needs a number.', 'xt-framework' ), $field['label'] );
			}
		}

		if ( $empty && $field['required'] ) {
			// A hidden field is not required.
			if ( ! Conditions::evaluate( $field['show_if'], $values ) ) {
				return true;
			}
			/* translators: %s: field label. */
			return sprintf( __( '%s is required.', 'xt-framework' ), $field['label'] );
		}

		// INF and NAN are numbers to PHP but not to JSON.
		if ( is_float( $value ) && ! is_finite( $value ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s must be a finite number.', 'xt-framework' ), $field['label'] );
		}

		// The type's own check first (collections name the row and column), then the JSON Schema.
		$own = $this->schema->types()->validate( $field, $value );

		if ( true !== $own ) {
			return $own;
		}

		return Json_Schema::validate( $value, $schema, $param );
	}
}
