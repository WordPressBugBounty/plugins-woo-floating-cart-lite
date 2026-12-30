<?php
/**
 * Field type registry.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each type has a sanitizer, a JSON Schema fragment and a default value. Unknown types are
 * read-only: they are shown by the app but never written.
 *
 * A plugin adds a type with the `xtfw_field_types` filter:
 *
 *     add_filter( 'xtfw_field_types', function ( $types ) {
 *         $types['my-type'] = array(
 *             'schema'   => array( 'type' => 'string' ),   // or a callable( $field ) returning the fragment
 *             'sanitize' => 'my_sanitize_callback',         // callable( $value, $field )
 *             'default'  => '',
 *         );
 *         return $types;
 *     } );
 */
class Field_Types {

	/**
	 * Prefix of an icon value that points at an uploaded SVG (`custom:<attachment id>`).
	 */
	const CUSTOM_ICON = 'custom:';

	/**
	 * Registered types.
	 *
	 * @var array<string,array>
	 */
	protected $types = array();

	/**
	 * Built-in types, before the `xtfw_field_types` filter.
	 *
	 * @var array<string,array>
	 */
	protected $builtin = array();

	/**
	 * Number of `xtfw_field_types` callbacks the registry was built with.
	 *
	 * @var int
	 */
	protected $signature = -1;

	/**
	 * The filter is running (a callback that asks the registry gets what is there so far).
	 *
	 * @var bool
	 */
	protected $applying = false;

	/**
	 * Constructor: built-in types, then the filter.
	 */
	public function __construct() {

		$string  = array(
			'schema'   => array( $this, 'schema_string' ),
			'sanitize' => array( $this, 'sanitize_text' ),
			'default'  => '',
		);
		$choices = array(
			'schema'   => array( $this, 'schema_choice' ),
			'sanitize' => array( $this, 'sanitize_choice' ),
			'default'  => '',
		);
		$number  = array(
			'schema'   => array( $this, 'schema_number' ),
			'sanitize' => array( $this, 'sanitize_number' ),
			'default'  => 0,
		);
		$none    = array(
			'schema'   => array(),
			'sanitize' => null,
			'default'  => null,
			'writable' => false,
		);

		// Text a merchant types for shoppers is translatable by default (WPML, Polylang); a field's own
		// `translatable` key always wins. Colours, numbers, choices, ids, URLs, code and secrets are not.
		$types = array(
			'text'         => array_merge( $string, array( 'translatable' => true ) ),
			'textarea'     => array_merge(
				$string,
				array(
					'sanitize'     => array( $this, 'sanitize_textarea' ),
					'translatable' => true,
				)
			),
			'code'         => array_merge( $string, array( 'sanitize' => array( $this, 'sanitize_code' ) ) ),
			'email'        => array_merge(
				$string,
				array(
					'schema'   => array( $this, 'schema_email' ),
					'sanitize' => array( $this, 'sanitize_email' ),
				)
			),
			'url'          => array_merge(
				$string,
				array(
					'schema'   => array( $this, 'schema_url' ),
					'sanitize' => array( $this, 'sanitize_url' ),
				)
			),
			// Local date and time, `YYYY-MM-DDTHH:MM` (the site's time zone), or '' (3.0.0.36).
			'datetime'     => array_merge( $string, array( 'sanitize' => array( $this, 'sanitize_datetime' ) ) ),
			'number'       => $number,
			'range'        => $number,
			// The left part's share of a box, in % (the split control): a number within 10–90 unless the
			// field narrows it; `labels` (left, right) and `presets` only shape the control (3.0.0.42).
			'split'        => array(
				'schema'   => array( $this, 'schema_split' ),
				'sanitize' => array( $this, 'sanitize_split' ),
				'default'  => 50,
			),
			'toggle'       => array(
				'schema'   => array( 'type' => 'boolean' ),
				'sanitize' => array( $this, 'sanitize_bool' ),
				'default'  => false,
			),
			'select'       => $choices,
			'radio'        => $choices,
			'choice-cards' => $choices,
			'icon'         => array_merge(
				$choices,
				array(
					'schema'   => array( $this, 'schema_icon' ),
					'sanitize' => array( $this, 'sanitize_icon' ),
					'validate' => array( $this, 'validate_icon' ),
				)
			),
			'media'        => array(
				'schema'   => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'sanitize' => array( $this, 'sanitize_id' ),
				'validate' => array( $this, 'validate_media' ),
				'default'  => 0,
			),
			'product'      => array(
				'schema'   => array( $this, 'schema_object_id' ),
				'sanitize' => array( $this, 'sanitize_id' ),
				'default'  => 0,
			),
			'term'         => array(
				'schema'   => array( $this, 'schema_object_id' ),
				'sanitize' => array( $this, 'sanitize_id' ),
				'default'  => 0,
			),
			'color'        => array(
				'schema'   => array( $this, 'schema_color' ),
				'sanitize' => array( $this, 'sanitize_color' ),
				'default'  => '',
			),
			'page'         => array(
				'schema'   => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'sanitize' => array( $this, 'sanitize_id' ),
				'default'  => 0,
			),
			'collection'   => array(
				'schema'   => array( $this, 'schema_collection' ),
				'sanitize' => array( $this, 'sanitize_collection' ),
				'validate' => array( $this, 'validate_collection' ),
				'default'  => array(),
			),
			// 2.x Customizer shapes (storage-compatible plugins): a Xirki typography object, a set of
			// CSS lengths (padding, margin), and an ordered subset of options (Xirki sortable).
			'typography'   => array(
				'schema'   => array( $this, 'schema_typography' ),
				'sanitize' => array( $this, 'sanitize_typography' ),
				'default'  => array(),
			),
			'dimensions'   => array(
				'schema'   => array( $this, 'schema_dimensions' ),
				'sanitize' => array( $this, 'sanitize_dimensions' ),
				'default'  => array(),
			),
			'sortable'     => array(
				'schema'   => array( $this, 'schema_sortable' ),
				'sanitize' => array( $this, 'sanitize_sortable' ),
				'default'  => array(),
			),
			'rules'        => array(
				'schema'   => array( 'XTFW\\Rules\\Matcher', 'json_schema' ),
				'sanitize' => array( $this, 'sanitize_rules' ),
				'default'  => array(
					'match'      => 'all',
					'conditions' => array(),
				),
			),
			// Write-only (API keys): kept apart from the other settings, never sent back (Secrets).
			'secret'       => array(
				'schema'   => array( $this, 'schema_secret' ),
				'sanitize' => array( $this, 'sanitize_secret' ),
				'default'  => '',
				'secret'   => true,
			),
			'html'         => array_merge( $none, array( 'translatable' => true ) ),
			'notice'       => $none,
			// A read-only shortcode, hook or code line with a copy button (3.0.0.36).
			'snippet'      => $none,
		);

		$this->builtin = $types;
		$this->apply();
	}

	/**
	 * Apply the `xtfw_field_types` filter to the built-in types.
	 *
	 * The registry is shared and built on first use, which can be before a later plugin adds its
	 * types (one plugin reads its settings on `plugins_loaded` before the next one has loaded):
	 * refresh() applies the filter again when callbacks were added since.
	 */
	protected function apply() {

		$this->signature = self::filter_signature();
		$this->applying  = true;

		$types = $this->filtered( $this->builtin );

		$this->applying = false;
		$this->types    = array();

		foreach ( (array) $types as $id => $type ) {
			$this->types[ (string) $id ] = array_merge(
				array(
					'schema'       => array(),
					'sanitize'     => null,
					'validate'     => null,
					'default'      => null,
					'writable'     => true,
					'secret'       => false,
					'translatable' => null, // null: off, unless the type declares `strings`.
				),
				(array) $type
			);
		}
	}

	/**
	 * Is the type known.
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public function has( $type ) {
		if ( ! isset( $this->types[ $type ] ) ) {
			$this->refresh();
		}
		return isset( $this->types[ $type ] );
	}

	/**
	 * The built-in types through the filter.
	 *
	 * @param array $types Built-in types.
	 * @return array
	 */
	protected function filtered( array $types ) {

		/**
		 * Register field types.
		 *
		 * @param array       $types Types: id => { schema, sanitize, default, writable?, translatable? }.
		 * @param Field_Types $this  Registry.
		 */
		return (array) apply_filters( 'xtfw_field_types', $types, $this );
	}

	/**
	 * Apply the filter again when `xtfw_field_types` callbacks were added or removed since the last build.
	 */
	public function refresh() {
		if ( ! $this->applying && self::filter_signature() !== $this->signature ) {
			$this->apply();
		}
	}

	/**
	 * How many callbacks `xtfw_field_types` has.
	 *
	 * @return int
	 */
	protected static function filter_signature() {

		global $wp_filter;

		if ( empty( $wp_filter['xtfw_field_types'] ) || ! is_object( $wp_filter['xtfw_field_types'] ) ) {
			return 0;
		}

		$count = 0;
		foreach ( (array) $wp_filter['xtfw_field_types']->callbacks as $callbacks ) {
			$count += count( (array) $callbacks );
		}

		return $count;
	}

	/**
	 * A type's definition (as registered, with the defaults filled in), or null for an unknown type.
	 *
	 * @param string $type Type id.
	 * @return array|null
	 */
	public function definition( $type ) {
		return $this->has( $type ) ? $this->types[ $type ] : null;
	}

	/**
	 * Type ids.
	 *
	 * @return string[]
	 */
	public function ids() {
		$this->refresh();
		return array_keys( $this->types );
	}

	/**
	 * Can a field of this type be written (known type with a value).
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public function is_writable( $type ) {
		return $this->has( $type ) && ! empty( $this->types[ $type ]['writable'] );
	}

	/**
	 * Is the type write-only (its values live in Secrets and are never sent to the admin).
	 *
	 * @param string $type Type id.
	 * @return bool
	 */
	public function is_secret( $type ) {
		return $this->has( $type ) && ! empty( $this->types[ $type ]['secret'] );
	}

	/**
	 * Is a field of this type translatable when it does not say (`translatable` key of the type: text,
	 * textarea and html yes; everything else no). A collection is translatable when one of its
	 * sub-fields is.
	 *
	 * @param array $field Field (a collection's `fields` already carry their resolved `translatable`).
	 * @return bool
	 */
	public function translatable_default( array $field ) {

		$type = isset( $field['type'] ) ? (string) $field['type'] : '';

		if ( 'collection' === $type ) {
			foreach ( isset( $field['fields'] ) ? (array) $field['fields'] : array() as $sub ) {
				if ( is_array( $sub ) && ! empty( $sub['translatable'] ) ) {
					return true;
				}
			}
			return false;
		}

		if ( ! $this->has( $type ) || $this->is_secret( $type ) ) {
			return false;
		}
		$flag = $this->types[ $type ]['translatable'];
		// A type that declares `strings` (text inside a structured value) is translatable unless it says otherwise.
		if ( null === $flag ) {
			return isset( $this->types[ $type ]['strings'] ) && is_callable( $this->types[ $type ]['strings'] );
		}
		return (bool) $flag;
	}

	/**
	 * Default value of a type, used when a field declares none.
	 *
	 * @param array $field Field.
	 * @return mixed
	 */
	public function type_default( array $field ) {

		if ( ! $this->has( $field['type'] ) ) {
			return null;
		}

		if ( ! empty( $field['multiple'] ) && in_array( $field['type'], array( 'select', 'page', 'product', 'term' ), true ) ) {
			return array();
		}

		if ( in_array( $field['type'], array( 'select', 'radio', 'choice-cards', 'icon' ), true ) && ! empty( $field['options'] ) ) {
			$first = reset( $field['options'] );
			return is_array( $first ) && isset( $first['value'] ) ? $first['value'] : '';
		}

		return $this->types[ $field['type'] ]['default'];
	}

	/**
	 * JSON Schema fragment for one value of the field (one device for responsive fields).
	 *
	 * @param array $field Normalized field.
	 * @return array
	 */
	public function item_schema( array $field ) {

		if ( ! $this->has( $field['type'] ) ) {
			return array();
		}

		$schema = $this->types[ $field['type'] ]['schema'];

		if ( is_callable( $schema ) ) {
			$schema = call_user_func( $schema, $field );
		}

		$schema = (array) $schema;

		if ( ! empty( $field['multiple'] ) && isset( $schema['type'] ) && 'array' !== $schema['type'] ) {
			$schema = array(
				'type'  => 'array',
				'items' => $schema,
			);
		}

		return $schema;
	}

	/**
	 * JSON Schema fragment for the field's stored value.
	 *
	 * @param array $field Normalized field.
	 * @return array
	 */
	public function json_schema( array $field ) {

		$item = $this->item_schema( $field );

		if ( empty( $field['responsive'] ) || array() === $item ) {
			return $item;
		}

		return array(
			'type'                 => 'object',
			'properties'           => array(
				'desktop' => $item,
				'tablet'  => $item,
				'phone'   => $item,
			),
			'additionalProperties' => false,
		);
	}

	/**
	 * Sanitize one value (one device for responsive fields).
	 *
	 * @param array $field Normalized field.
	 * @param mixed $value Value (already validated).
	 * @return mixed
	 */
	public function sanitize( array $field, $value ) {

		if ( ! empty( $field['sanitize'] ) && is_callable( $field['sanitize'] ) ) {
			// PHP's own functions reject extra arguments: they get the value only.
			if ( is_string( $field['sanitize'] ) && function_exists( $field['sanitize'] ) && ( new \ReflectionFunction( $field['sanitize'] ) )->isInternal() ) {
				return call_user_func( $field['sanitize'], $value );
			}
			return call_user_func( $field['sanitize'], $value, $field );
		}

		if ( ! $this->has( $field['type'] ) ) {
			return $value;
		}

		$callback = $this->types[ $field['type'] ]['sanitize'];

		if ( ! is_callable( $callback ) ) {
			return $value;
		}

		if ( ! empty( $field['multiple'] ) && 'collection' !== $field['type'] ) {
			$out = array();
			foreach ( (array) $value as $item ) {
				$out[] = call_user_func( $callback, $item, $field );
			}
			return $out;
		}

		return call_user_func( $callback, $value, $field );
	}

	// ----- JSON Schema fragments. -----

	/**
	 * Common string keywords.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_string( array $field ) {

		$schema = array( 'type' => 'string' );

		if ( isset( $field['max_length'] ) ) {
			$schema['maxLength'] = (int) $field['max_length'];
		}

		if ( ! empty( $field['required'] ) ) {
			$schema['minLength'] = 1;
		}

		if ( ! empty( $field['pattern'] ) ) {
			$schema['pattern'] = (string) $field['pattern'];
		}

		if ( ! empty( $field['format'] ) ) {
			$formats = array(
				'url'        => 'uri',
				'email'      => 'email',
				'hex'        => 'hex-color',
				'css-length' => null,
			);
			if ( 'css-length' === $field['format'] ) {
				$schema['pattern'] = '^(0|-?[0-9]*\.?[0-9]+(px|em|rem|%|vw|vh|ch|ex|pt)|auto|var\(--[A-Za-z0-9_-]+\))?$';
			} elseif ( ! empty( $formats[ $field['format'] ] ) ) {
				$schema['format'] = $formats[ $field['format'] ];
			}
		}

		return $schema;
	}

	/**
	 * Secret: a string up to Secrets::MAX_LENGTH characters (or the field's max_length), with the field's pattern.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_secret( array $field ) {

		$schema = $this->schema_string( array_merge( $field, array( 'required' => false ) ) );

		$schema['maxLength'] = isset( $schema['maxLength'] ) && $schema['maxLength'] > 0 ? min( $schema['maxLength'], Secrets::MAX_LENGTH ) : Secrets::MAX_LENGTH;

		return $schema;
	}

	/**
	 * Email.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_email( array $field ) {

		$schema = $this->schema_string( $field );

		if ( empty( $field['required'] ) ) {
			// An optional email may be empty.
			$schema['pattern'] = '^$|^[^@\s]+@[^@\s]+$';
		} else {
			$schema['format'] = 'email';
		}

		return $schema;
	}

	/**
	 * Local date and time: `YYYY-MM-DDTHH:MM` (seconds dropped), or '' when it isn't a real date.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_datetime( $value ) {

		if ( ! is_scalar( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::\d{2})?$/', trim( (string) $value ), $m ) ) {
			return '';
		}

		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 ) {
			return '';
		}

		return sprintf( '%s-%s-%sT%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5] );
	}

	/**
	 * URL.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_url( array $field ) {

		$schema = $this->schema_string( $field );

		if ( empty( $field['required'] ) ) {
			$schema['pattern'] = '^$|^(https?:)?//|^/';
		} else {
			$schema['format'] = 'uri';
		}

		return $schema;
	}

	/**
	 * Number and range.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_number( array $field ) {

		$schema = array( 'type' => 'number' );

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) ) {
			$schema['minimum'] = $field['min'] + 0;
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) ) {
			$schema['maximum'] = $field['max'] + 0;
		}

		// Whole steps are enforced; fractional steps are left to the control (float rounding).
		if ( isset( $field['step'] ) && is_numeric( $field['step'] ) && (float) (int) $field['step'] === (float) $field['step'] && (int) $field['step'] > 0 ) {
			$schema['multipleOf'] = (int) $field['step'];
		}

		return $schema;
	}

	/**
	 * Split field with its bounds (10–90 % unless the field sets them, never outside 0–100).
	 *
	 * @param array $field Field.
	 * @return array
	 */
	protected static function split_field( array $field ) {
		$min          = isset( $field['min'] ) && is_numeric( $field['min'] ) ? max( 0, $field['min'] + 0 ) : 10;
		$max          = isset( $field['max'] ) && is_numeric( $field['max'] ) ? min( 100, $field['max'] + 0 ) : 90;
		$field['min'] = min( $min, $max );
		$field['max'] = max( $min, $max );
		return $field;
	}

	/**
	 * Split (a share in %).
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_split( array $field ) {
		return $this->schema_number( self::split_field( $field ) );
	}

	/**
	 * Split value: a number clamped to the field's bounds.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return int|float
	 */
	public function sanitize_split( $value, array $field = array() ) {
		return $this->sanitize_number( $value, self::split_field( $field ) );
	}

	/**
	 * Enumerations (select, radio, choice cards, icon).
	 *
	 * @param array $field Normalized field (options as [{value,label,tier}]).
	 * @return array
	 */
	public function schema_choice( array $field ) {

		$values = array();

		foreach ( Schema::options_of( $field ) as $option ) {
			$values[] = (string) $option['value'];
		}

		$schema = array( 'type' => 'string' );

		if ( $values ) {
			$schema['enum'] = $values;
		}

		return $schema;
	}

	/**
	 * Icons: an option value, or with `allow_custom` also `custom:<attachment id>` (an uploaded SVG).
	 *
	 * @param array $field Normalized field.
	 * @return array
	 */
	public function schema_icon( array $field ) {

		$schema = $this->schema_choice( $field );

		if ( empty( $field['allow_custom'] ) ) {
			return $schema;
		}

		$alternatives = array( self::CUSTOM_ICON . '[1-9][0-9]{0,18}' );
		$values       = isset( $schema['enum'] ) ? $schema['enum'] : array();

		// A field that starts empty (an upload-only icon) keeps accepting '': nothing chosen or uploaded yet.
		if ( isset( $field['default'] ) && '' === $field['default'] && ! in_array( '', $values, true ) ) {
			$values[] = '';
		}

		foreach ( $values as $value ) {
			$alternatives[] = preg_replace( '/[.\\\\+*?\[^\]$(){}|-]/', '\\\\$0', $value );
		}

		return array(
			'type'    => 'string',
			'pattern' => '^(' . implode( '|', $alternatives ) . ')$',
		);
	}

	/**
	 * Product and term ids: 0 means none for a single value; a list holds real ids.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_object_id( array $field ) {

		return array(
			'type'    => 'integer',
			'minimum' => empty( $field['multiple'] ) ? 0 : 1,
		);
	}

	/**
	 * Colours: #hex, rgb(a)/hsl(a), a CSS variable or a theme.json preset reference.
	 *
	 * @param array $field Field (unused: every colour field accepts the same values).
	 * @return array
	 */
	public function schema_color( array $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same signature as every schema callback.

		return array(
			'type'    => 'string',
			'pattern' => '^$|^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$|^(rgb|rgba|hsl|hsla)\([0-9.,%\s/]+\)$|^var\(--[A-Za-z0-9_-]+\)$|^preset:color\|[A-Za-z0-9_-]+$|^transparent$|^currentColor$',
		);
	}

	/**
	 * Collections: an array of row objects with their own field list (`fields`).
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_collection( array $field ) {

		$properties = array();

		foreach ( $this->sub_fields( $field ) as $sub ) {
			$sub_schema = $this->item_schema( $sub );
			// No schema (a custom type not registered in this request): not checked, like a top-level
			// field. An empty property would make WordPress's REST validator warn ("type" is required).
			if ( array() !== $sub_schema ) {
				$properties[ $sub['id'] ] = $sub_schema;
			}
		}

		if ( $properties && empty( $field['codec'] ) ) {
			$properties['_id'] = array(
				'type'    => 'string',
				'pattern' => '^[A-Za-z0-9_-]{1,40}$',
			);
		}

		$schema = array(
			'type'  => 'array',
			'items' => array(
				'type'       => 'object',
				'properties' => $properties,
			),
		);

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) ) {
			$schema['maxItems'] = (int) $field['max'];
		}

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) && (int) $field['min'] > 0 ) {
			$schema['minItems'] = (int) $field['min'];
		}

		return $schema;
	}

	/**
	 * Normalized sub-fields of a collection.
	 *
	 * @param array $field Collection field.
	 * @return array[]
	 */
	public function sub_fields( array $field ) {

		$out = array();

		foreach ( isset( $field['fields'] ) ? (array) $field['fields'] : array() as $key => $sub ) {

			if ( ! is_array( $sub ) ) {
				continue;
			}

			if ( ! isset( $sub['id'] ) ) {
				$sub['id'] = (string) $key;
			}

			$sub = array_merge(
				array(
					'type'     => 'text',
					'options'  => array(),
					'multiple' => false,
				),
				$sub
			);

			$sub = Schema::with_lazy_options( $sub );

			$out[] = $sub;
		}

		return $out;
	}

	// ----- Sanitizers. -----

	/**
	 * Single-line text.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field (storage_mode set by the Validator).
	 * @return string
	 */
	public function sanitize_text( $value, array $field = array() ) {

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		// Xirki stores text and textarea through sanitize_textarea_field (line breaks kept).
		if ( isset( $field['storage_mode'] ) && 'array' === $field['storage_mode'] ) {
			return sanitize_textarea_field( (string) $value );
		}

		return sanitize_text_field( (string) $value );
	}

	/**
	 * Secret: kept as typed except surrounding whitespace and control characters (keys may hold
	 * `%`, `<` or other characters that the text sanitizers would change).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_secret( $value ) {

		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return '';
		}

		return trim( (string) preg_replace( '/[\x00-\x1F\x7F]/', '', (string) $value ) );
	}

	/**
	 * Markup the 2.x Settings API keeps in textareas (wp_kses_post), else null.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return string|null
	 */
	protected function sanitize_legacy_markup( $value, array $field ) {

		if ( isset( $field['storage_mode'] ) && 'per-field' === $field['storage_mode'] ) {
			return wp_kses_post( trim( (string) $value ) );
		}

		return null;
	}

	/**
	 * Multi-line text.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field (storage_mode set by the Validator).
	 * @return string
	 */
	public function sanitize_textarea( $value, array $field = array() ) {

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$legacy = $this->sanitize_legacy_markup( $value, $field );

		return null !== $legacy ? $legacy : sanitize_textarea_field( (string) $value );
	}

	/**
	 * CSS code: no markup.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field (storage_mode set by the Validator).
	 * @return string
	 */
	public function sanitize_code( $value, array $field = array() ) {

		if ( ! is_scalar( $value ) ) {
			return '';
		}

		$legacy = $this->sanitize_legacy_markup( $value, $field );

		return null !== $legacy ? $legacy : trim( wp_strip_all_tags( (string) $value ) );
	}

	/**
	 * Email.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_email( $value ) {
		return is_scalar( $value ) ? sanitize_email( (string) $value ) : '';
	}

	/**
	 * URL.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public function sanitize_url( $value ) {
		return is_scalar( $value ) ? esc_url_raw( (string) $value ) : '';
	}

	/**
	 * Number: int when the field steps in whole numbers and the value is whole, else float; clamped.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return int|float
	 */
	public function sanitize_number( $value, array $field = array() ) {

		// "Not set", for a number that may be left empty (Schema).
		if ( ! empty( $field['allow_empty'] ) && ( null === $value || '' === $value ) ) {
			return '';
		}

		$number = is_numeric( $value ) ? $value + 0 : 0;

		if ( is_float( $number ) && ! is_finite( $number ) ) {
			$number = 0;
		}

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) && $number < $field['min'] ) {
			$number = $field['min'] + 0;
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) && $number > $field['max'] ) {
			$number = $field['max'] + 0;
		}

		if ( is_float( $number ) && floor( $number ) === $number && abs( $number ) < PHP_INT_MAX ) {
			$step = isset( $field['step'] ) && is_numeric( $field['step'] ) ? (float) $field['step'] : 1.0;
			if ( floor( $step ) === $step ) {
				$number = (int) $number;
			}
		}

		return $number;
	}

	/**
	 * Boolean.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public function sanitize_bool( $value ) {

		if ( is_string( $value ) ) {
			$value = strtolower( $value );
			return ! in_array( $value, array( '', '0', 'false', 'no', 'off' ), true );
		}

		return (bool) $value;
	}

	/**
	 * Enumerations: a known option value, else the field default.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return string
	 */
	public function sanitize_choice( $value, array $field = array() ) {

		$value   = is_scalar( $value ) ? (string) $value : '';
		$options = Schema::options_of( $field );

		if ( ! $options ) {
			return sanitize_text_field( $value );
		}

		foreach ( $options as $option ) {
			if ( (string) $option['value'] === $value ) {
				return $value;
			}
		}

		$default = isset( $field['default'] ) && is_scalar( $field['default'] ) ? (string) $field['default'] : '';

		return $default;
	}

	/**
	 * A CSS length as the 2.x Customizer stores it ('' for none): 12px, 1.5em, -2px, 100%, 0, auto, normal.
	 */
	const CSS_LENGTH = '/^(|auto|normal|inherit|initial|-?[0-9]*\.?[0-9]+(px|em|rem|%|pt|vw|vh|ch|ex)?)$/';

	/**
	 * Typography object (Xirki): open object so keys the app does not edit are kept.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_typography( array $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same signature as every schema callback.
		return array(
			'type'       => 'object',
			'properties' => array(
				'font-family'    => array( 'type' => 'string' ),
				'variant'        => array( 'type' => 'string' ),
				'font-size'      => array( 'type' => 'string' ),
				'line-height'    => array( 'type' => 'string' ),
				'letter-spacing' => array( 'type' => 'string' ),
				'text-transform' => array( 'type' => 'string' ),
				'color'          => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Typography: known keys checked, others kept as plain text (subsets stay a list).
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	public function sanitize_typography( $value ) {

		$out = array();

		foreach ( is_array( $value ) ? $value : array() as $key => $item ) {

			$key = (string) $key;

			if ( ! preg_match( '/^[a-z][a-z0-9-]{0,40}$/', $key ) ) {
				continue;
			}

			if ( 'subsets' === $key ) {
				$out[ $key ] = array_values( array_map( 'sanitize_text_field', array_filter( (array) $item, 'is_scalar' ) ) );
				continue;
			}

			// Xirki stores unset parts as false or null: keep them as stored.
			if ( null === $item || false === $item ) {
				$out[ $key ] = $item;
				continue;
			}

			if ( ! is_scalar( $item ) ) {
				continue;
			}

			$item = trim( (string) $item );

			switch ( $key ) {
				case 'color':
					$out[ $key ] = self::clean_color( $item );
					break;
				case 'font-size':
				case 'line-height':
				case 'letter-spacing':
					$out[ $key ] = preg_match( self::CSS_LENGTH, $item ) ? $item : '';
					break;
				case 'variant':
					$out[ $key ] = preg_match( '/^(|regular|italic|[1-9]00(italic)?)$/', $item ) ? $item : '';
					break;
				case 'text-transform':
					$out[ $key ] = in_array( $item, array( '', 'none', 'capitalize', 'uppercase', 'lowercase', 'initial', 'inherit' ), true ) ? $item : '';
					break;
				default:
					$out[ $key ] = sanitize_text_field( $item );
			}
		}

		return $out;
	}

	/**
	 * Dimensions (Xirki): `{ padding-top: '10px', … }`.
	 *
	 * @param array $field Field.
	 * @return array
	 */
	public function schema_dimensions( array $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Same signature as every schema callback.
		return array(
			'type'                 => 'object',
			'additionalProperties' => array(
				'type'    => 'string',
				'pattern' => trim( self::CSS_LENGTH, '/' ),
			),
		);
	}

	/**
	 * Dimensions: CSS lengths by side; an invalid length becomes '' (the theme's value).
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	public function sanitize_dimensions( $value ) {

		$out = array();

		foreach ( is_array( $value ) ? $value : array() as $key => $item ) {
			if ( preg_match( '/^[a-z][a-z0-9-]{0,40}$/', (string) $key ) && is_scalar( $item ) ) {
				$item                 = trim( (string) $item );
				$out[ (string) $key ] = preg_match( self::CSS_LENGTH, $item ) ? $item : '';
			}
		}

		return $out;
	}

	/**
	 * Sortable: the chosen option values, in order.
	 *
	 * @param array $field Normalized field.
	 * @return array
	 */
	public function schema_sortable( array $field ) {

		$item = array( 'type' => 'string' );
		$enum = array();

		foreach ( Schema::options_of( $field ) as $option ) {
			$enum[] = (string) $option['value'];
		}

		if ( $enum ) {
			$item['enum'] = $enum;
		}

		return array(
			'type'        => 'array',
			'items'       => $item,
			'uniqueItems' => true,
		);
	}

	/**
	 * Sortable: known values only, each once, order kept.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return array
	 */
	public function sanitize_sortable( $value, array $field = array() ) {

		$known = array();
		foreach ( Schema::options_of( $field ) as $option ) {
			$known[ (string) $option['value'] ] = true;
		}

		$out = array();
		foreach ( is_array( $value ) ? $value : array() as $item ) {
			$item = is_scalar( $item ) ? (string) $item : '';
			if ( '' !== $item && ( ! $known || isset( $known[ $item ] ) ) && ! in_array( $item, $out, true ) ) {
				$out[] = $item;
			}
		}

		return $out;
	}

	/**
	 * Colour.
	 *
	 * @param mixed $value Value.
	 * @return string Sanitized colour, or '' when it is not one.
	 */
	public function sanitize_color( $value ) {
		return self::clean_color( $value );
	}

	/**
	 * Colour check shared with the Xirki codec.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_color( $value ) {

		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if ( '' === $value ) {
			return '';
		}

		$patterns = array(
			'/^#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/',
			'/^(rgb|rgba|hsl|hsla)\([0-9.,%\s\/]+\)$/',
			'/^var\(--[A-Za-z0-9_-]+\)$/',
			'/^preset:color\|[A-Za-z0-9_-]+$/',
			'/^(transparent|currentColor)$/',
		);

		foreach ( $patterns as $pattern ) {
			if ( preg_match( $pattern, $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Post or attachment id.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	public function sanitize_id( $value ) {
		return absint( $value );
	}

	/**
	 * Icon: a known option value, or `custom:<id>` when the field allows uploaded icons.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return string
	 */
	public function sanitize_icon( $value, array $field = array() ) {

		if ( ! empty( $field['allow_custom'] ) && is_string( $value ) && preg_match( '/^' . self::CUSTOM_ICON . '([0-9]+)$/', $value, $m ) && absint( $m[1] ) > 0 ) {
			return self::CUSTOM_ICON . absint( $m[1] );
		}

		return $this->sanitize_choice( $value, $field );
	}

	/**
	 * Icon: an uploaded icon needs `allow_custom` and an SVG attachment.
	 *
	 * @param mixed $value Value.
	 * @param array $field Field.
	 * @return true|string
	 */
	public function validate_icon( $value, array $field ) {

		if ( ! is_string( $value ) || 0 !== strpos( $value, self::CUSTOM_ICON ) ) {
			return true;
		}

		$label = isset( $field['label'] ) ? (string) $field['label'] : '';

		if ( empty( $field['allow_custom'] ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s does not accept uploaded icons.', 'xt-framework' ), $label );
		}

		$id = substr( $value, strlen( self::CUSTOM_ICON ) );

		if ( ! ctype_digit( $id ) || ! Svg::is_svg_attachment( (int) $id ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s: the uploaded icon is missing or is not an SVG file.', 'xt-framework' ), $label );
		}

		return true;
	}

	/**
	 * Media: an attachment of the library, of an `accept`ed type when the field lists types.
	 *
	 * @param mixed $value Attachment id (0 = none).
	 * @param array $field Field.
	 * @return true|string
	 */
	public function validate_media( $value, array $field ) {

		if ( ! is_numeric( $value ) || (int) $value <= 0 ) {
			// Empty, or a shape the JSON Schema reports.
			return true;
		}

		$id    = (int) $value;
		$label = isset( $field['label'] ) ? (string) $field['label'] : '';

		if ( 'attachment' !== get_post_type( $id ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s: that file is not in the media library.', 'xt-framework' ), $label );
		}

		$accept = isset( $field['accept'] ) ? array_filter( (array) $field['accept'], 'is_string' ) : array();

		if ( $accept && ! in_array( (string) get_post_mime_type( $id ), $accept, true ) ) {
			/* translators: 1: field label, 2: allowed file types. */
			return sprintf( __( '%1$s: choose a file of type %2$s.', 'xt-framework' ), $label, implode( ', ', $accept ) );
		}

		return true;
	}

	/**
	 * Collection rows: each row keeps only declared sub-fields, each sanitized by its type, plus a
	 * stable `_id` (kept when the row has a valid one, else derived from the field, position and
	 * content). Storage-compatible collections (a `codec`, e.g. Xirki repeaters) get no `_id`, so
	 * their stored shape stays the 2.x one.
	 *
	 * @param mixed $value Rows.
	 * @param array $field Collection field.
	 * @return array
	 */
	public function sanitize_collection( $value, array $field = array() ) {

		$rows = array();
		$subs = $this->sub_fields( $field );

		foreach ( is_array( $value ) ? array_values( $value ) : array() as $row ) {

			if ( ! is_array( $row ) ) {
				continue;
			}

			if ( ! $subs ) {
				$rows[] = array_map( array( $this, 'sanitize_text' ), array_filter( $row, 'is_scalar' ) );
				continue;
			}

			$clean = array();
			foreach ( $subs as $sub ) {
				if ( array_key_exists( $sub['id'], $row ) ) {
					$clean[ $sub['id'] ] = $this->sanitize( $sub, $row[ $sub['id'] ] );
				}
			}
			if ( isset( $row['_id'] ) ) {
				$clean['_id'] = $row['_id'];
			}
			$rows[] = $clean;
		}

		return $subs && empty( $field['codec'] ) ? self::with_row_ids( $rows, isset( $field['id'] ) ? (string) $field['id'] : '' ) : $rows;
	}

	/**
	 * Give every row a unique `_id` (first in the row): a valid existing id is kept unless an earlier
	 * row already uses it; a missing one is derived from the field id, the position and the content,
	 * so the same rows always get the same ids.
	 *
	 * @param array  $rows     Rows.
	 * @param string $field_id Field id.
	 * @return array
	 */
	public static function with_row_ids( array $rows, $field_id ) {

		$used = array();
		$out  = array();

		foreach ( array_values( $rows ) as $index => $row ) {

			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = isset( $row['_id'] ) && is_string( $row['_id'] ) && preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $row['_id'] ) ? $row['_id'] : '';
			unset( $row['_id'] );

			if ( '' === $id || isset( $used[ $id ] ) ) {
				$seed = $field_id . '|' . $index . '|' . wp_json_encode( $row );
				do {
					$id   = 'r' . substr( md5( $seed ), 0, 8 );
					$seed = $id;
				} while ( isset( $used[ $id ] ) );
			}

			$used[ $id ] = true;
			$out[]       = array_merge( array( '_id' => $id ), $row );
		}

		return $out;
	}

	/**
	 * Validate collection rows against their sub-fields: row count (`min`, `max`), each sub-field's
	 * JSON Schema and `required`.
	 *
	 * @param mixed $value Rows.
	 * @param array $field Collection field.
	 * @return true|string True, or the first problem.
	 */
	public function validate_collection( $value, array $field ) {

		if ( null === $value ) {
			return true;
		}

		$label = isset( $field['label'] ) ? (string) $field['label'] : ( isset( $field['id'] ) ? (string) $field['id'] : '' );

		if ( ! is_array( $value ) || ( array() !== $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
			/* translators: %s: field label. */
			return sprintf( __( '%s must be a list of rows.', 'xt-framework' ), $label );
		}

		if ( isset( $field['min'] ) && is_numeric( $field['min'] ) && count( $value ) < (int) $field['min'] ) {
			/* translators: 1: field label, 2: number of rows. */
			return sprintf( __( '%1$s needs at least %2$d rows.', 'xt-framework' ), $label, (int) $field['min'] );
		}

		if ( isset( $field['max'] ) && is_numeric( $field['max'] ) && count( $value ) > (int) $field['max'] ) {
			/* translators: 1: field label, 2: number of rows. */
			return sprintf( __( '%1$s can have at most %2$d rows.', 'xt-framework' ), $label, (int) $field['max'] );
		}

		$subs = $this->sub_fields( $field );

		foreach ( $value as $index => $row ) {

			/* translators: 1: field label, 2: row number. */
			$where = sprintf( __( '%1$s, row %2$d', 'xt-framework' ), $label, $index + 1 );

			if ( ! is_array( $row ) ) {
				/* translators: %s: field label and row. */
				return sprintf( __( '%s is not a row.', 'xt-framework' ), $where );
			}

			if ( isset( $row['_id'] ) && ( ! is_string( $row['_id'] ) || ! preg_match( '/^[A-Za-z0-9_-]{1,40}$/', $row['_id'] ) ) ) {
				/* translators: %s: field label and row. */
				return sprintf( __( '%s has an invalid id.', 'xt-framework' ), $where );
			}

			foreach ( $subs as $sub ) {

				$has   = array_key_exists( $sub['id'], $row );
				$item  = $has ? $row[ $sub['id'] ] : null;
				$empty = null === $item || '' === $item || array() === $item;
				$name  = isset( $sub['label'] ) ? (string) $sub['label'] : (string) $sub['id'];

				// A sub-field hidden for this row (its `show_if`, read against the row) is not required.
				$shown = empty( $sub['show_if'] ) || Conditions::evaluate( $sub['show_if'], $row );

				if ( $empty ) {
					if ( ! empty( $sub['required'] ) && $shown ) {
						/* translators: 1: field label and row, 2: column label. */
						return sprintf( __( '%1$s: %2$s is required.', 'xt-framework' ), $where, $name );
					}
					continue;
				}

				$result = Json_Schema::validate( $item, $this->item_schema( $sub ), $name );

				if ( true !== $result ) {
					return $where . ': ' . $result;
				}
			}
		}

		return true;
	}

	/**
	 * Run a type's own validation (collections), after the JSON Schema check.
	 *
	 * @param array $field Field.
	 * @param mixed $value Value (one device).
	 * @return true|string
	 */
	public function validate( array $field, $value ) {

		if ( ! $this->has( $field['type'] ) || ! is_callable( $this->types[ $field['type'] ]['validate'] ) ) {
			return true;
		}

		$result = call_user_func( $this->types[ $field['type'] ]['validate'], $value, $field );

		return true === $result ? true : (string) $result;
	}

	/**
	 * Rules (targeting) value.
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	public function sanitize_rules( $value ) {
		return \XTFW\Rules\Matcher::sanitize( $value );
	}
}
