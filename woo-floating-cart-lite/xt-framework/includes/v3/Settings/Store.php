<?php
/**
 * Settings store.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

use XTFW\Access\Gate;
use XTFW\Settings\Storage\Adapter;
use XTFW\Settings\Storage\Compat_Array;
use XTFW\Settings\Storage\Native;
use XTFW\Settings\Storage\Per_Field;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One Store per plugin: reads and writes the plugin's settings through its storage adapter.
 *
 * - get() returns the saved value, else the default; a Pro field returns its default while the
 *   site is not licensed (the saved value is kept for when the licence returns).
 * - Responsive fields hold `{ desktop, tablet, phone }`; get( $id ) returns desktop, get( $id, $device ) one device.
 * - `preset:<type>|<slug>` references resolve to `var(--wp--preset--<type>--<slug>)` in the css context.
 * - The filter `{prefix}_option_{id}` runs last.
 * - A preview draft overlays the saved values for the current request only.
 * - Secret fields (type `secret`) live apart in Secrets: get() returns the real value (wp-config.php
 *   constant first) for server use; values(), stored(), export and history never include them.
 */
class Store {

	/**
	 * Schema, or a callable that returns it (loaded on first use).
	 *
	 * @var Schema|callable
	 */
	protected $schema;

	/**
	 * Gate.
	 *
	 * @var Gate
	 */
	protected $gate;

	/**
	 * Storage adapter.
	 *
	 * @var Adapter|null
	 */
	protected $adapter;

	/**
	 * History.
	 *
	 * @var History|null
	 */
	protected $history;

	/**
	 * Callable returning module states (id => bool), or null.
	 *
	 * @var callable|null
	 */
	protected $modules;

	/**
	 * Decoded stored values, cached for the request.
	 *
	 * @var array|null
	 */
	protected $stored;

	/**
	 * Preview draft (values by id), or null.
	 *
	 * @var array|null
	 */
	protected $draft;

	/**
	 * Ignored items of the last save().
	 *
	 * @var array
	 */
	protected $last_ignored = array();

	/**
	 * Why the last write did not happen.
	 *
	 * @var \WP_Error|null
	 */
	protected $failed;

	/**
	 * Secret values.
	 *
	 * @var Secrets|null
	 */
	protected $secrets;

	/**
	 * Translates a stored value of a translatable field: fn( array $field, $value ) → value
	 * (XTFW\I18n\Translator::translate_field()), or null.
	 *
	 * @var callable|null
	 */
	protected $translator;

	/**
	 * Depth of untranslated() calls: reads inside a write compare and keep the original strings.
	 *
	 * @var int
	 */
	protected $untranslated = 0;

	/**
	 * Constructor.
	 *
	 * @param Schema|callable $schema  Schema, or a loader.
	 * @param Gate            $gate    Gate.
	 * @param Adapter|null    $adapter Storage adapter (built from the schema when null).
	 * @param History|null    $history History (built from the schema when null; pass false to disable).
	 * @param callable|null   $modules Returns module states.
	 */
	public function __construct( $schema, Gate $gate, $adapter = null, $history = null, $modules = null ) {
		$this->schema  = $schema;
		$this->gate    = $gate;
		$this->adapter = $adapter instanceof Adapter ? $adapter : null;
		$this->history = $history;
		$this->modules = is_callable( $modules ) ? $modules : null;
	}

	// ----- Services. -----

	/**
	 * Set the translator of translatable fields (Services wires XTFW\I18n\Translator).
	 *
	 * @param callable|null $translator fn( array $field, $value ) → value.
	 * @return void
	 */
	public function set_translator( $translator ) {
		$this->translator = is_callable( $translator ) ? $translator : null;
	}

	/**
	 * Run a callback with translation off: every read inside returns the stored originals.
	 *
	 * @param callable $callback Callback.
	 * @return mixed
	 */
	public function untranslated( callable $callback ) {

		++$this->untranslated;

		try {
			return $callback();
		} finally {
			--$this->untranslated;
		}
	}

	/**
	 * Schema.
	 *
	 * @return Schema
	 */
	public function schema() {

		// A loader is asked every time: it caches, and may reload once translations are available.
		return $this->schema instanceof Schema ? $this->schema : call_user_func( $this->schema );
	}

	/**
	 * Gate.
	 *
	 * @return Gate
	 */
	public function gate() {
		return $this->gate;
	}

	/**
	 * Storage adapter for the schema's storage declaration.
	 *
	 * @return Adapter
	 */
	public function adapter() {

		if ( null === $this->adapter ) {
			$storage = $this->schema()->storage();
			if ( 'array' === $storage['type'] ) {
				$this->adapter = new Compat_Array( $storage['option'] );
			} elseif ( 'per-field' === $storage['type'] ) {
				// The 2.x Settings API saves every option with its field's autoload flag (default on).
				$autoload = array();
				foreach ( $this->schema()->writable_fields() as $field ) {
					$flag = isset( $field['autoload'] ) ? (bool) $field['autoload'] : true;
					foreach ( $this->storage_keys( $field ) as $key ) {
						$autoload[ $key ] = $flag;
					}
				}
				$this->adapter = new Per_Field( $storage['prefix'], $autoload );
			} else {
				$this->adapter = new Native( $storage['option'] );
			}
		}

		return $this->adapter;
	}

	/**
	 * History (null when disabled).
	 *
	 * @return History|null
	 */
	public function history() {

		if ( null === $this->history ) {
			$this->history = new History( $this->schema()->option_base() );
		}

		return $this->history instanceof History ? $this->history : null;
	}

	/**
	 * Secret values (type `secret`), stored in `{option base}_xtfw_secrets`.
	 *
	 * @return Secrets
	 */
	public function secrets() {

		if ( null === $this->secrets ) {
			$this->secrets = new Secrets( $this->schema()->option_base() );
		}

		return $this->secrets;
	}

	/**
	 * Module states, or null when unknown (all on).
	 *
	 * @return array|null
	 */
	public function module_states() {
		return $this->modules ? (array) call_user_func( $this->modules ) : null;
	}

	/**
	 * A validator for the current licence and modules.
	 *
	 * @param array|null $modules Module states to validate against (default: the current ones).
	 * @param bool|null  $is_pro  Licence state to validate against (default: the current one).
	 * @return Validator
	 */
	public function validator( $modules = null, $is_pro = null ) {
		return new Validator( $this->schema(), null === $is_pro ? $this->gate->is_pro() : (bool) $is_pro, is_array( $modules ) ? $modules : $this->module_states() );
	}

	/**
	 * Is storage-compatible mode (2.x option layout).
	 *
	 * @return bool
	 */
	public function is_compat() {
		return 'native' !== ( null !== $this->adapter ? $this->adapter->type() : $this->schema()->storage()['type'] );
	}

	// ----- Storage keys and stored values. -----

	/**
	 * Storage keys of a field: device => key for responsive fields in storage-compatible mode
	 * (Customizer convention: `id`, `id_tablet`, `id_mobile`, overridable with `storage_keys`), else array( id ).
	 *
	 * @param array $field Field.
	 * @return array<string,string>
	 */
	public function storage_keys( array $field ) {

		if ( $field['responsive'] && $this->is_compat() ) {
			$keys = array(
				'desktop' => $field['id'],
				'tablet'  => $field['id'] . '_tablet',
				'phone'   => $field['id'] . '_mobile',
			);
			if ( is_array( $field['storage_keys'] ) ) {
				$keys = array_merge( $keys, array_intersect_key( $field['storage_keys'], $keys ) );
			}
			return $keys;
		}

		return array( 'value' => $field['id'] );
	}

	/**
	 * Every storage key of the writable fields.
	 *
	 * @return string[]
	 */
	protected function all_keys() {

		$keys = array();

		foreach ( $this->schema()->writable_fields() as $field ) {
			$keys = array_merge( $keys, array_values( $this->storage_keys( $field ) ) );
		}

		return $keys;
	}

	/**
	 * Decoded stored values of the writable fields (fields that are not stored are left out;
	 * responsive fields hold the stored devices only).
	 *
	 * @return array<string,mixed>
	 */
	public function stored() {

		if ( null !== $this->stored ) {
			return $this->stored;
		}

		$raw    = $this->adapter()->read( $this->all_keys() );
		$compat = $this->is_compat();
		$out    = array();

		// XTFW_Settings::get_option() strips slashes from what the 2.x Settings API stored; read the same.
		if ( 'per-field' === $this->adapter()->type() ) {
			$raw = stripslashes_deep( $raw );
		}

		foreach ( $this->schema()->writable_fields() as $id => $field ) {

			$keys = $this->storage_keys( $field );

			if ( $field['responsive'] && $compat ) {
				$map = array();
				foreach ( $keys as $device => $key ) {
					if ( array_key_exists( $key, $raw ) ) {
						$map[ $device ] = self::decode_compat( $field, $raw[ $key ] );
					}
				}
				if ( $map ) {
					$out[ $id ] = $map;
				}
				continue;
			}

			if ( array_key_exists( $id, $raw ) ) {
				$out[ $id ] = $compat ? self::decode_compat( $field, $raw[ $id ] ) : $raw[ $id ];
			}
		}

		$this->stored = $out;

		return $out;
	}

	/**
	 * Decode a 2.x stored value: the field's codec, and numbers the Customizer saved as text ('30')
	 * read as numbers, so an unchanged value equals its default.
	 *
	 * @param array $field Field.
	 * @param mixed $raw   Stored value.
	 * @return mixed
	 */
	public static function decode_compat( array $field, $raw ) {

		$value = Codecs::decode( $field['codec'], $raw, $field );

		if ( '' === $field['codec'] && in_array( $field['type'], array( 'number', 'range', 'split' ), true ) && is_string( $value ) && is_numeric( trim( $value ) ) ) {
			$value = trim( $value ) + 0;
		}

		return $value;
	}

	/**
	 * Encode a value into the 2.x stored shape (a number stays text when the stored value was text).
	 *
	 * @param array $field    Field.
	 * @param mixed $value    Value.
	 * @param mixed $previous Previous stored value.
	 * @return mixed
	 */
	public static function encode_compat( array $field, $value, $previous ) {

		$out = Codecs::encode( $field['codec'], $value, $previous, $field );

		if ( '' === $field['codec'] && in_array( $field['type'], array( 'number', 'range', 'split' ), true ) && is_string( $previous ) && ( is_int( $out ) || is_float( $out ) ) ) {
			$out = (string) $out;
		}

		return $out;
	}

	/**
	 * Forget the cached stored values.
	 *
	 * @return void
	 */
	public function flush() {
		$this->stored = null;
	}

	// ----- Reading. -----

	/**
	 * Is the field a Pro field on an unlicensed site.
	 *
	 * @param string $id Field id.
	 * @return bool
	 */
	public function is_locked( $id ) {
		$field = $this->schema()->field( $id );
		return $field && 'pro' === $field['tier'] && ! $this->gate->is_pro();
	}

	/**
	 * Complete a stored responsive value.
	 *
	 * Native storage: a missing device inherits the next larger one. Storage-compatible mode: each
	 * device is its own 2.x field, so a missing device falls back to that device's default.
	 *
	 * @param array $field Field.
	 * @param mixed $value Stored value or partial map.
	 * @return array
	 */
	public function complete_responsive( array $field, $value ) {

		$default = Responsive::expand( $field['default'] );

		if ( $this->is_compat() && Responsive::is_map( $value ) ) {
			return array_merge( $default, array_intersect_key( $value, $default ) );
		}

		return Responsive::expand( $value, $default );
	}

	/**
	 * Effective value of a field without the filter: draft, else saved, else default; Pro fields
	 * fall back to the default while unlicensed. Responsive fields return the complete device map.
	 *
	 * @param string $id Field id.
	 * @return mixed
	 */
	public function value( $id ) {

		$field = $this->schema()->field( $id );

		// Secrets are never part of the values (get() reads them for server use).
		if ( ! $field || ! $field['writable'] || ! empty( $field['secret'] ) ) {
			return $field ? $field['default'] : null;
		}

		$from_store = false;

		if ( $this->is_locked( $id ) ) {
			$value = $field['default'];
		} elseif ( is_array( $this->draft ) && array_key_exists( $id, $this->draft ) ) {
			$value = $this->draft[ $id ];
		} else {
			$stored     = $this->stored();
			$from_store = array_key_exists( $id, $stored );
			$value      = $from_store ? $stored[ $id ] : $field['default'];
		}

		if ( $field['responsive'] ) {
			$value = $this->complete_responsive( $field, $value );
		}

		// Stored text the merchant typed reads in the shopper's language (WPML / Polylang) on the front
		// end; defaults are already translated by the schema's __() calls and drafts stay as typed.
		if ( $from_store && ! empty( $field['translatable'] ) && $this->translator && 0 === $this->untranslated ) {
			$value = call_user_func( $this->translator, $field, $value );
		}

		// A choice marked Pro reads as the default while unlicensed (per device for responsive fields), everywhere
		// including the storefront and for lazy option lists. The saved value is never touched, so it applies again
		// as soon as the licence is back. Licensed sites never get here, so they never resolve a lazy list on reads.
		$resolve = true;

		if ( ! $this->gate->is_pro() && Schema::uses_pro_option( $field, $value, $resolve ) ) {
			if ( $field['responsive'] ) {
				$default = Responsive::expand( $field['default'] );
				foreach ( $value as $device => $device_value ) {
					if ( Schema::uses_pro_option( array_merge( $field, array( 'responsive' => false ) ), $device_value, $resolve ) ) {
						$value[ $device ] = $default[ $device ];
					}
				}
			} else {
				$value = $field['default'];
			}
		}

		return $value;
	}

	/**
	 * Read a setting.
	 *
	 * @param string      $id      Field id.
	 * @param string|null $device  desktop|tablet|phone for responsive fields (null = desktop), or 'all' for the device map.
	 * @param string      $context raw (default) or css (preset references resolved).
	 * @return mixed
	 */
	public function get( $id, $device = null, $context = 'raw' ) {

		$id    = (string) $id;
		$value = $this->schema()->is_secret( $id ) ? $this->secret( $id ) : $this->value( $id );

		if ( $this->schema()->is_responsive( $id ) && 'all' !== $device ) {
			$value = $value[ Responsive::is_device( $device ) ? $device : 'desktop' ];
		}

		if ( 'css' === $context ) {
			$value = self::resolve_presets( $value );
		}

		/**
		 * Filter a setting value.
		 *
		 * @param mixed       $value  Value.
		 * @param string|null $device Device.
		 * @param Store       $store  Store.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
		return apply_filters( $this->schema()->plugin()->prefix() . '_option_' . $id, $value, $device, $this );
	}

	/**
	 * Real value of a secret field, for server use only: the field's wp-config.php constant when it is
	 * defined, else the stored value; '' when none, and for a Pro secret while unlicensed. No filter.
	 *
	 * @param string $id Field id.
	 * @return string
	 */
	public function secret( $id ) {

		$field = $this->schema()->field( $id );

		if ( ! $field || empty( $field['secret'] ) || $this->is_locked( $id ) ) {
			return '';
		}

		return $this->secrets()->value( $field );
	}

	/**
	 * What the admin may know about each secret field: `{ id: { set, last4?, source? } }` (Secrets::state()).
	 *
	 * @return array<string,array>
	 */
	public function secret_states() {

		$out = array();

		foreach ( $this->schema()->secret_fields() as $id => $field ) {
			$out[ $id ] = $this->secrets()->state( $field );
		}

		return $out;
	}

	/**
	 * Whether each secret field has a value (`{ id: bool }`), e.g. for checklist conditions.
	 *
	 * @return array<string,bool>
	 */
	public function secret_flags() {

		$out = array();

		foreach ( array_keys( $this->schema()->secret_fields() ) as $id ) {
			$out[ $id ] = '' !== $this->secret( $id );
		}

		return $out;
	}

	/**
	 * Effective values of every writable field (responsive fields as device maps, no filter).
	 *
	 * @return array<string,mixed>
	 */
	public function values() {

		$out = array();

		foreach ( array_keys( $this->schema()->writable_fields() ) as $id ) {
			$out[ $id ] = $this->value( $id );
		}

		return $out;
	}

	/**
	 * Saved values that are paused because they need Pro and the site is not licensed (a Pro field, or a Pro
	 * choice of a free field). They stay in the database and apply again when the licence is back; meanwhile
	 * the effective value is the default. Keyed by field id.
	 *
	 * @return array<string,mixed>
	 */
	public function held() {

		if ( $this->gate->is_pro() ) {
			return array();
		}

		return $this->untranslated(
			function () {
				return $this->held_untranslated();
			}
		);
	}

	/**
	 * Held values with translation off (saved and effective values are both originals).
	 *
	 * @return array<string,mixed>
	 */
	protected function held_untranslated() {

		$stored = $this->stored();
		$out    = array();

		foreach ( $this->schema()->writable_fields() as $id => $field ) {
			if ( ! array_key_exists( $id, $stored ) ) {
				continue;
			}
			$saved = $field['responsive'] ? $this->complete_responsive( $field, $stored[ $id ] ) : $stored[ $id ];
			if ( $saved !== $this->value( $id ) ) {
				$out[ $id ] = $saved;
			}
		}

		return $out;
	}

	/**
	 * Defaults (responsive fields as complete device maps).
	 *
	 * @return array<string,mixed>
	 */
	public function defaults() {
		return $this->schema()->defaults();
	}

	/**
	 * Ids of fields whose saved value differs from the default.
	 *
	 * @return string[]
	 */
	public function changed() {

		$out    = array();
		$stored = $this->stored();

		foreach ( $this->schema()->writable_fields() as $id => $field ) {

			if ( ! array_key_exists( $id, $stored ) ) {
				continue;
			}

			$value = $field['responsive'] ? $this->complete_responsive( $field, $stored[ $id ] ) : $stored[ $id ];

			if ( ! Conditions::equals( $value, $field['default'] ) ) {
				$out[] = $id;
			}
		}

		return $out;
	}

	/**
	 * Resolve `preset:<type>|<slug>` references (also inside arrays) to CSS custom properties.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	public static function resolve_presets( $value ) {

		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'resolve_presets' ), $value );
		}

		if ( ! is_string( $value ) || 0 !== strpos( $value, 'preset:' ) ) {
			return $value;
		}

		if ( ! preg_match( '/^preset:([a-z][a-z0-9-]*)\|([A-Za-z0-9_-]+)$/', $value, $match ) ) {
			return $value;
		}

		return 'var(' . \XTFW\Blocks\Tokens::preset_property( $match[1], $match[2] ) . ')';
	}

	// ----- Preview draft. -----

	/**
	 * Overlay draft values for this request (validated and sanitized by the caller).
	 *
	 * @param array $values Values by id.
	 * @return void
	 */
	public function set_draft( array $values ) {
		$this->draft = $values;
	}

	/**
	 * The draft in the stored shape (storage-compatible mode): storage key => encoded value, for the
	 * 2.x readers of the option (Legacy_Reads). Pro values of an unlicensed site are left out.
	 *
	 * @return array
	 */
	public function encoded_draft() {

		if ( ! is_array( $this->draft ) || ! $this->is_compat() ) {
			return array();
		}

		$raw = $this->adapter()->read( $this->all_keys() );
		$out = array();

		foreach ( $this->draft as $id => $value ) {

			$field = $this->schema()->field( $id );

			if ( ! $field || ! $field['writable'] || ! empty( $field['secret'] ) || $this->is_locked( $id ) ) {
				continue;
			}

			$keys = $this->storage_keys( $field );

			if ( $field['responsive'] ) {
				$value = $this->complete_responsive( $field, $value );
				foreach ( $keys as $device => $key ) {
					$out[ $key ] = self::encode_compat( $field, $value[ $device ], array_key_exists( $key, $raw ) ? $raw[ $key ] : null );
				}
				continue;
			}

			$out[ $keys['value'] ] = self::encode_compat( $field, $value, array_key_exists( $id, $raw ) ? $raw[ $id ] : null );
		}

		return $out;
	}

	/**
	 * Is a draft active.
	 *
	 * @return bool
	 */
	public function has_draft() {
		return is_array( $this->draft );
	}

	/**
	 * Draft values.
	 *
	 * @return array
	 */
	public function draft() {
		return is_array( $this->draft ) ? $this->draft : array();
	}

	/**
	 * Drop the draft.
	 *
	 * @return void
	 */
	public function clear_draft() {
		$this->draft = null;
	}

	// ----- Writing. -----

	/**
	 * Validate, sanitize and save a patch (the sample plugin and other PHP callers use this).
	 *
	 * @param array  $values Values by id.
	 * @param string $source History source (save, import, reset, restore, install).
	 * @return array|\WP_Error Saved values by id (only the fields that changed), or the validation error.
	 */
	public function set( array $values, $source = 'save' ) {

		$result = $this->save( $values, $source );

		if ( $result['errors'] ) {
			return $this->failed ? $this->failed : self::invalid_error( $result['errors'] );
		}

		$out = array();
		foreach ( $result['saved'] as $id ) {
			$out[ $id ] = $this->value( $id );
		}

		return $out;
	}

	/**
	 * Validation error in the REST shape: `{ code: 'xtfw_invalid', data: { status: 400, fields } }`.
	 *
	 * @param array $errors Messages by field id.
	 * @return \WP_Error
	 */
	public static function invalid_error( array $errors ) {
		return new \WP_Error(
			'xtfw_invalid',
			__( 'Some settings are not valid.', 'xt-framework' ),
			array(
				'status' => 400,
				'fields' => $errors,
			)
		);
	}

	/**
	 * Validate, sanitize and save a patch; nothing is written when a value is invalid.
	 *
	 * @param array  $values Values by id.
	 * @param string $source History source.
	 * @return array{saved:string[],ignored:array,errors:array}
	 */
	public function save( array $values, $source = 'save' ) {
		return $this->untranslated(
			function () use ( $values, $source ) {
				return $this->save_untranslated( $values, $source );
			}
		);
	}

	/**
	 * Save with translation off (see save()).
	 *
	 * @param array  $values Values by id.
	 * @param string $source History source.
	 * @return array{saved:string[],ignored:array,errors:array}
	 */
	protected function save_untranslated( array $values, $source ) {

		$this->failed = null;

		$secrets = array();
		$schema  = $this->schema();

		foreach ( $values as $id => $value ) {
			if ( $schema->is_secret( (string) $id ) ) {
				$secrets[ (string) $id ] = $value;
				unset( $values[ $id ] );
			}
		}

		$result  = $this->validator()->validate( $values, $this->values() );
		$secret  = $this->validate_secrets( $secrets );
		$ignored = array_merge( $result['ignored'], $secret['ignored'] );
		$errors  = array_merge( $result['errors'], $secret['errors'] );

		$this->last_ignored = $ignored;

		if ( $errors ) {
			return array(
				'saved'   => array(),
				'ignored' => $ignored,
				'errors'  => $errors,
			);
		}

		$saved = $this->write( $result['values'], array(), $source );
		if ( ! $this->failed ) {
			$saved = array_merge( $saved, $this->write_secrets( $secret['ops'] ) );
		}

		return array(
			'saved'   => $saved,
			'ignored' => $ignored,
			'errors'  => $this->failed ? array( 'xtfw_busy' => $this->failed->get_error_message() ) : array(),
		);
	}

	/**
	 * Check submitted secret values (Secrets::parse_input()): a new value is sanitized and validated,
	 * `{ clear: true }` removes it, anything else leaves it as it is. A field whose wp-config.php
	 * constant is defined is ignored with reason `constant`. Messages never contain the value.
	 *
	 * @param array $input Submitted values by id.
	 * @return array{ops:array,ignored:array,errors:array} `ops`: id => new value, or null to remove it.
	 */
	protected function validate_secrets( array $input ) {

		$out = array(
			'ops'     => array(),
			'ignored' => array(),
			'errors'  => array(),
		);

		if ( ! $input ) {
			return $out;
		}

		$validator = $this->validator();
		$types     = $this->schema()->types();

		foreach ( $input as $id => $value ) {

			$field  = $this->schema()->field( $id );
			$reason = $validator->ignore_reason( $id, true );

			if ( '' === $reason && null !== Secrets::constant_value( $field ) ) {
				$reason = 'constant';
			}

			if ( '' !== $reason ) {
				$out['ignored'][] = array(
					'id'     => $id,
					'reason' => $reason,
				);
				continue;
			}

			$op = Secrets::parse_input( $value );

			if ( null === $op ) {
				continue;
			}

			if ( false === $op ) {
				/* translators: %s: field label. */
				$out['errors'][ $id ] = sprintf( __( '%s must be text.', 'xt-framework' ), $field['label'] );
				continue;
			}

			if ( 'clear' === $op[0] ) {
				if ( $field['required'] && Conditions::evaluate( $field['show_if'], $this->values() ) ) {
					/* translators: %s: field label. */
					$out['errors'][ $id ] = sprintf( __( '%s is required.', 'xt-framework' ), $field['label'] );
					continue;
				}
				$out['ops'][ $id ] = null;
				continue;
			}

			$clean = $types->sanitize( $field, $op[1] );

			if ( '' === $clean ) {
				continue;
			}

			$error = $types->validate( $field, $clean );

			if ( true === $error ) {
				$error = Json_Schema::validate( $clean, $types->item_schema( $field ), $id );
			}

			if ( true !== $error ) {
				$out['errors'][ $id ] = $error;
				continue;
			}

			$out['ops'][ $id ] = $clean;
		}

		return $out;
	}

	/**
	 * Store or remove secret values. No history snapshot (it would have to hold the value); fires
	 * `xtfw_secret_saved( $plugin, $id, $is_set )` per changed field, never with the value.
	 *
	 * @param array $ops id => new value, or null to remove it.
	 * @return string[] Ids that changed.
	 */
	protected function write_secrets( array $ops ) {

		$changed = array();

		foreach ( $ops as $id => $value ) {
			try {
				$put = $this->secrets()->put( $id, null === $value ? '' : $value );
			} catch ( Busy $busy ) {
				$this->failed = Busy::error();
				break;
			}
			if ( $put ) {
				$changed[] = (string) $id;
				/**
				 * A secret setting was stored or removed (the value is never passed).
				 *
				 * @param string $plugin Plugin slug.
				 * @param string $id     Field id.
				 * @param bool   $is_set The field now holds a value.
				 */
				do_action( 'xtfw_secret_saved', $this->schema()->plugin()->slug(), (string) $id, null !== $value );
			}
		}

		return $changed;
	}

	/**
	 * Ignored items of the last save().
	 *
	 * @return array
	 */
	public function last_ignored() {
		return $this->last_ignored;
	}

	/**
	 * Reset fields to their defaults.
	 *
	 * @param string[] $ids    Field ids (writable, not locked).
	 * @param string   $source History source.
	 * @return string[] Ids that changed.
	 */
	public function reset( array $ids, $source = 'reset' ) {

		$reset = array();

		foreach ( $ids as $id ) {
			$field = $this->schema()->field( $id );
			// Secrets are only removed by an explicit `{ clear: true }` (save()), never by a reset.
			if ( $field && $field['writable'] && empty( $field['secret'] ) && ! $this->is_locked( $id ) ) {
				$reset[] = $id;
			}
		}

		return $this->write( array(), $reset, $source );
	}

	/**
	 * Replace the stored values with a snapshot: listed fields get their value, other writable
	 * fields are reset. Locked fields are left as they are.
	 *
	 * @param array    $values Values by id (as stored in a history snapshot, already validated).
	 * @param string   $source History source.
	 * @param string[] $keep   Ids left as they are (values that could not be restored).
	 * @return string[] Ids that changed.
	 */
	public function replace( array $values, $source = 'restore', array $keep = array() ) {

		$set   = array();
		$reset = array();

		foreach ( $this->schema()->writable_fields() as $id => $field ) {

			if ( $this->is_locked( $id ) || in_array( $id, $keep, true ) ) {
				continue;
			}

			if ( array_key_exists( $id, $values ) ) {
				// Snapshot values are stored values: complete responsive maps the way the store reads them.
				$set[ $id ] = $field['responsive'] ? $this->complete_responsive( $field, $values[ $id ] ) : $values[ $id ];
			} else {
				$reset[] = $id;
			}
		}

		return $this->write( $set, $reset, $source );
	}

	/**
	 * Write sanitized values and resets.
	 *
	 * Only fields whose effective value changes are written. Storage-compatible mode writes the
	 * changed keys in place (every other key keeps its stored bytes); native storage keeps only
	 * values that differ from the defaults.
	 *
	 * Fires `{prefix}_settings_saving( $values )`, `{prefix}_settings_saved( $values )` and
	 * `xtfw_settings_saved( $plugin_slug, $changed )`, and records a history snapshot first.
	 *
	 * While unlicensed, a value that needs Pro (a Pro field, or a Pro choice; only the import with
	 * `keep_locked` passes these) is stored but held: it reads as the default until the licence is
	 * active, so it is compared with the stored value, is not reported as changed and fires no hooks.
	 *
	 * @param array    $values Sanitized values by id.
	 * @param string[] $reset  Ids to reset to the default.
	 * @param string   $source History source.
	 * @return string[] Ids that changed.
	 */
	public function write( array $values, array $reset = array(), $source = 'save' ) {
		return $this->untranslated(
			function () use ( $values, $reset, $source ) {
				return $this->write_untranslated( $values, $reset, $source );
			}
		);
	}

	/**
	 * Write with translation off: values are compared with, and stored over, the originals.
	 *
	 * @param array    $values Sanitized values by id.
	 * @param string[] $reset  Ids to reset to the default.
	 * @param string   $source History source.
	 * @return string[] Ids that changed.
	 */
	protected function write_untranslated( array $values, array $reset, $source ) {

		$this->failed = null;

		$schema  = $this->schema();
		$prefix  = $schema->plugin()->prefix();
		$compat  = $this->is_compat();
		$stored  = $this->stored();
		$set     = array();
		$unset   = array();
		$changed = array();
		$held    = array();
		$is_pro  = $this->gate->is_pro();

		// Read raw stored values once, as templates for codecs.
		$raw = $compat ? $this->adapter()->read( $this->all_keys() ) : array();

		foreach ( $reset as $id ) {
			if ( ! array_key_exists( $id, $values ) ) {
				$values[ $id ] = null;
			}
		}

		foreach ( $values as $id => $value ) {

			$field = $schema->field( $id );

			if ( ! $field || ! $field['writable'] || ! empty( $field['secret'] ) ) {
				continue;
			}

			$is_reset = null === $value && in_array( $id, $reset, true );
			$keys     = $this->storage_keys( $field );
			$is_held  = ! $is_reset && ! $is_pro && ( 'pro' === $field['tier'] || Schema::uses_pro_option( $field, $value ) );
			$current  = $this->value_without_draft( $id );

			if ( $is_held ) {
				// Compared with what is stored (the effective value is the default while unlicensed).
				$current = array_key_exists( $id, $stored ) ? $stored[ $id ] : $field['default'];
				if ( $field['responsive'] ) {
					$current = $this->complete_responsive( $field, $current );
				}
			}

			if ( $is_reset ) {
				if ( ! array_key_exists( $id, $stored ) ) {
					continue;
				}
				$new = $field['default'];
			} else {
				$new = $field['responsive'] ? $this->complete_responsive( $field, $this->merge_devices( $field, $current, $value ) ) : $value;
			}

			// An ordered map (`ordered_map`) changes when only its order does (a reorder must be saved).
			$value_changed = ! Conditions::equals( $new, $current, ! empty( $field['ordered_map'] ) );

			if ( $is_reset ) {
				// Removing the stored keys makes the field read its default (also for Xirki and the 2.x Settings API).
				$unset     = array_merge( $unset, array_values( $keys ) );
				$changed[] = $id;
				continue;
			}

			if ( ! $value_changed ) {
				continue;
			}

			if ( $is_held ) {
				$held[] = $id;
			} else {
				$changed[] = $id;
			}

			if ( ! $compat ) {
				if ( Conditions::equals( $new, $field['default'], ! empty( $field['ordered_map'] ) ) ) {
					$unset[] = $id;
				} else {
					$set[ $id ] = $field['responsive'] ? Responsive::compact( $new ) : $new;
				}
				continue;
			}

			if ( $field['responsive'] ) {
				// Each device is its own 2.x key: only the devices that change are written.
				foreach ( $keys as $device => $key ) {
					if ( ! Conditions::equals( $new[ $device ], $current[ $device ] ) ) {
						$set[ $key ] = self::encode_compat( $field, $new[ $device ], array_key_exists( $key, $raw ) ? $raw[ $key ] : null );
					}
				}
				continue;
			}

			$set[ $id ] = self::encode_compat( $field, $new, array_key_exists( $id, $raw ) ? $raw[ $id ] : null );
		}

		$changed = array_values( array_unique( $changed ) );

		if ( ! $changed && ! $held ) {
			return array();
		}

		$patch = array();
		foreach ( $changed as $id ) {
			$patch[ $id ] = array_key_exists( $id, $values ) && null !== $values[ $id ] ? $values[ $id ] : $schema->default_value( $id );
		}

		// 2.x hooks keep their 2.x signature: one call per settings tab (= schema section) with the tab id,
		// plus the per-tab hook, so plugins migrating to the schema keep their listeners unchanged.
		$sections = array();
		foreach ( $changed as $id ) {
			$field = $schema->field( $id );
			if ( $field && ! empty( $field['section'] ) ) {
				$sections[ $field['section'] ] = true;
			}
		}
		$sections = array_keys( $sections );
		foreach ( $sections as $section ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix (2.x hook names).
			do_action( $prefix . '_settings_saving', $section );
			do_action( $prefix . '_settings_' . $section . '_saving' );
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		}

		try {
			$this->adapter()->write( $set, array_values( array_unique( $unset ) ) );
		} catch ( Busy $busy ) {
			$this->flush();
			$this->failed = Busy::error();
			return array();
		}
		$this->flush();
		$this->record( $source, $stored, array_merge( $changed, $held ) );

		delete_option( $schema->option_base() . '_xtfw_css' );

		// Only held values were stored: nothing changes for the site, so no hooks.
		if ( ! $changed ) {
			return array();
		}

		foreach ( $sections as $section ) {
			// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix (2.x hook names).
			do_action( $prefix . '_settings_saved', $section );
			do_action( $prefix . '_settings_' . $section . '_saved' );
			// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		}

		/**
		 * Settings of a Framework 3 plugin were written, with the changed values.
		 *
		 * @param array  $patch  Changed values keyed by field id.
		 * @param string $source save|import|reset|restore|…
		 */
		do_action( 'xtfw_settings_values_saved', $schema->plugin()->slug(), $patch, $source );

		/**
		 * Settings of a Framework 3 plugin were written.
		 *
		 * @param string   $plugin  Plugin slug.
		 * @param string[] $changed Changed field ids.
		 * @param string   $source  save|import|reset|restore|…
		 */
		do_action( 'xtfw_settings_saved', $schema->plugin()->slug(), $changed, $source );

		$this->failed = null; // Of this write, not of one a hook made.

		return $changed;
	}

	/**
	 * Keep the values from before a write in the history. What somebody else changed since this request
	 * read the settings belongs to the "before" too: going back takes back this write only.
	 *
	 * @param string   $source History source.
	 * @param array    $before Stored values as this request read them.
	 * @param string[] $ids    Ids this write changed.
	 * @return void
	 */
	protected function record( $source, array $before, array $ids ) {

		$history = $this->history();
		if ( ! $history ) {
			return;
		}

		$now  = $this->stored();
		$mine = array_flip( $ids );

		foreach ( array_diff_key( $before, $now, $mine ) as $id => $gone ) {
			unset( $before[ $id ] );
		}
		$before = array_merge( $before, array_diff_key( $now, $mine ) );

		try {
			$history->record( $source, $before, count( $ids ) );
		} catch ( Busy $busy ) {
			unset( $busy ); // The settings are saved; only this step back is missing.
		}
	}

	/**
	 * Why the last write did not happen: somebody else kept saving. write(), reset() and replace()
	 * return "nothing changed" then.
	 *
	 * @return \WP_Error|null Null when it went well.
	 */
	public function failed() {
		return $this->failed;
	}

	/**
	 * Effective value ignoring a preview draft.
	 *
	 * @param string $id Field id.
	 * @return mixed
	 */
	protected function value_without_draft( $id ) {

		$draft       = $this->draft;
		$this->draft = null;
		$value       = $this->value( $id );
		$this->draft = $draft;

		return $value;
	}

	/**
	 * Apply a partial device map to the current complete map.
	 *
	 * @param array $field   Field.
	 * @param array $current Current complete map.
	 * @param mixed $value   New map (partial) or single value.
	 * @return array
	 */
	protected function merge_devices( array $field, array $current, $value ) {

		if ( ! Responsive::is_map( $value ) ) {
			return Responsive::expand( $value );
		}

		// A device the patch leaves out keeps its current value.
		return array_merge( $current, $value );
	}
}
