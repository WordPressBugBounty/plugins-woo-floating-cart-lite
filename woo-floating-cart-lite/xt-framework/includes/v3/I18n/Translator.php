<?php
/**
 * Translatable settings: WPML String Translation and Polylang.
 *
 * @package XTFW_Framework
 */

namespace XTFW\I18n;

use XTFW\Core\Services;
use XTFW\Settings\Responsive;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One per plugin. Registers the stored values of translatable fields (schema `translatable`; text,
 * textarea and html by default) and the plugin's WooCommerce email subject, heading and additional
 * content with WPML String Translation (`wpml_register_single_string`) and Polylang (`pll_register_string`
 * and the `pll_get_strings` list), and translates them when the Store reads them on the front end.
 *
 * - Strings: context (WPML domain) `{slug}-settings`, Polylang group = the plugin name. Names: `{field}`,
 *   `{field}.{device}` (tablet/phone of a responsive field), `{field}[{row _id or index}][{sub-field}]`,
 *   `email.{id}.subject|heading|additional_content`.
 * - Only stored values are registered and translated: defaults come from the schema's `__()` calls, so the
 *   .mo files already translate them. Preview drafts are never translated.
 * - Translated only where shoppers read settings (should_translate()): front-end pages, front-end AJAX,
 *   REST routes other than the framework's own `xtfw/v1` (the admin app), and email sends (forced on in
 *   Email::trigger()). The admin, the settings REST routes, imports, exports, history and WP-CLI read
 *   and save the original strings; what is stored never changes.
 * - Registered after a save (`xtfw_settings_values_saved`), after a WooCommerce email settings save, and
 *   once on an admin request after the plugin or framework version changes or a translation plugin is
 *   switched on (signature in `{base}_xtfw_meta`, key `i18n`). Never on storefront requests.
 * - Nothing happens when neither plugin is active (no hooks run, nothing is written). Schema
 *   `i18n => array( 'mode' => 'config' )` hands everything to a shipped wpml-config.xml instead.
 */
class Translator {

	/**
	 * Translatable WooCommerce email settings (key => multiline).
	 */
	const EMAIL_KEYS = array(
		'subject'            => false,
		'heading'            => false,
		'additional_content' => true,
	);

	/**
	 * Forced translation states (push()/pop()), innermost last.
	 *
	 * @var bool[]
	 */
	protected static $forced = array();

	/**
	 * Detected providers, cached once plugins are loaded.
	 *
	 * @var string[]|null
	 */
	protected static $providers;

	/**
	 * Services.
	 *
	 * @var Services
	 */
	protected $services;

	/**
	 * Strings registered in this request (name => value), so a save registers each once.
	 *
	 * @var array
	 */
	protected $registered = array();

	/**
	 * Constructor.
	 *
	 * @param Services $services Plugin services.
	 */
	public function __construct( Services $services ) {
		$this->services = $services;
	}

	// ----- Providers and context. -----

	/**
	 * Active translation plugins: `polylang` (pll__ exists; it also answers WPML's API, so it is used
	 * alone), else `wpml` (String Translation's register action or translate filter is hooked).
	 * Filter `xtfw_i18n_providers`.
	 *
	 * @return string[]
	 */
	public static function providers() {

		if ( null !== self::$providers ) {
			return self::$providers;
		}

		$found = array();

		if ( function_exists( 'pll__' ) ) {
			$found[] = 'polylang';
		} elseif ( defined( 'ICL_SITEPRESS_VERSION' ) || has_action( 'wpml_register_single_string' ) || has_filter( 'wpml_translate_single_string' ) ) {
			$found[] = 'wpml';
		}

		/**
		 * Translation plugins the framework talks to.
		 *
		 * @param string[] $found `polylang`, `wpml`.
		 */
		$found = array_values( array_intersect( (array) apply_filters( 'xtfw_i18n_providers', $found ), array( 'polylang', 'wpml' ) ) );

		// Plugins finish loading before plugins_loaded: cache from then on.
		if ( function_exists( 'did_action' ) && did_action( 'plugins_loaded' ) ) {
			self::$providers = $found;
		}

		return $found;
	}

	/**
	 * Is a translation plugin active.
	 *
	 * @return bool
	 */
	public static function is_active() {
		return (bool) self::providers();
	}

	/**
	 * Is something listening for the strings: Polylang's `pll_register_string()`, or WPML String
	 * Translation's `wpml_register_single_string` action. WPML core alone (no String Translation)
	 * counts as a provider but receives nothing, so XT texts can't be translated there yet.
	 *
	 * @return bool
	 */
	public static function receiving() {

		$providers = self::providers();

		if ( in_array( 'polylang', $providers, true ) ) {
			return function_exists( 'pll_register_string' );
		}

		return in_array( 'wpml', $providers, true ) && (bool) has_action( 'wpml_register_single_string' );
	}

	/**
	 * Forget the detected providers and forced states (tests, or after switching a plugin on).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$providers = null;
		self::$forced    = array();
	}

	/**
	 * Force translation on or off until pop() (emails force it on while they render).
	 *
	 * @param bool $on Translate.
	 * @return void
	 */
	public static function push( $on ) {
		self::$forced[] = (bool) $on;
	}

	/**
	 * End the innermost push().
	 *
	 * @return void
	 */
	public static function pop() {
		array_pop( self::$forced );
	}

	/**
	 * Should settings read now be translated: forced state, else the request type. Filter
	 * `xtfw_translate_settings( $on )`.
	 *
	 * @return bool
	 */
	public static function should_translate() {

		if ( self::$forced ) {
			return (bool) end( self::$forced );
		}

		$on = true;

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			$on = false;
		} elseif ( is_admin() && ( ! wp_doing_ajax() || self::admin_referer() ) ) {
			// Admin screens and AJAX sent from them. AJAX from the storefront (cart fragments) is front end.
			$on = false;
		} elseif ( self::is_framework_rest() ) {
			$on = false;
		}

		/**
		 * Translate translatable settings in this request.
		 *
		 * @param bool $on Translate.
		 */
		return (bool) apply_filters( 'xtfw_translate_settings', $on );
	}

	/**
	 * Was the AJAX request sent from an admin screen.
	 *
	 * @return bool
	 */
	protected static function admin_referer() {
		$referer = function_exists( 'wp_get_referer' ) ? (string) wp_get_referer() : '';
		return '' !== $referer && false !== strpos( $referer, '/wp-admin/' );
	}

	/**
	 * Is this a request to the framework's own REST routes (`/xtfw/v1/…`, the admin app).
	 *
	 * @return bool
	 */
	protected static function is_framework_rest() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only compared with a fixed prefix.
		$route = isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ? wp_unslash( $_GET['rest_route'] ) : '';
		$uri   = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		if ( '' !== $route ) {
			return 0 === strpos( '/' . ltrim( $route, '/' ), '/xtfw/v1/' );
		}

		$prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';

		return false !== strpos( $uri, '/' . $prefix . '/xtfw/v1/' );
	}

	// ----- Plugin strings. -----

	/**
	 * Does the framework handle this plugin's translations (a provider is active and the schema's
	 * `i18n.mode` is `strings`).
	 *
	 * @return bool
	 */
	public function enabled() {
		return self::is_active() && 'strings' === $this->services->schema()->i18n()['mode'];
	}

	/**
	 * WPML domain of the plugin's strings.
	 *
	 * @return string
	 */
	public function context() {
		return $this->services->plugin()->slug() . '-settings';
	}

	/**
	 * Polylang group of the plugin's strings.
	 *
	 * @return string
	 */
	public function group() {
		return $this->services->plugin()->name();
	}

	/**
	 * Translate a field's stored value for the current language: strings of a translatable field, each
	 * device of a responsive one, translatable sub-fields of collection rows. Anything else unchanged.
	 *
	 * @param array $field Normalized field.
	 * @param mixed $value Stored value (responsive fields: the complete device map).
	 * @return mixed
	 */
	public function translate_field( array $field, $value ) {

		if ( empty( $field['translatable'] ) || ! $this->enabled() || ! self::should_translate() ) {
			return $value;
		}

		$out = $value;

		foreach ( $this->field_strings( $field, $value ) as $name => $string ) {
			$translated = $this->translate( $name, $string['value'] );
			if ( $translated !== $string['value'] ) {
				$out = self::set_path( $out, $string['path'], $translated );
			}
		}

		return $out;
	}

	/**
	 * Translate one registered string.
	 *
	 * @param string $name  String name.
	 * @param string $value Original.
	 * @return string
	 */
	public function translate( $name, $value ) {

		if ( '' === trim( (string) $value ) ) {
			return $value;
		}

		$providers = self::providers();

		if ( in_array( 'polylang', $providers, true ) && function_exists( 'pll__' ) ) {
			$translated = pll__( (string) $value );
		} elseif ( in_array( 'wpml', $providers, true ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's API.
			$translated = apply_filters( 'wpml_translate_single_string', (string) $value, $this->context(), (string) $name );
		} else {
			return $value;
		}

		return is_string( $translated ) && '' !== $translated ? $translated : $value;
	}

	/**
	 * Strings of a field value: `name => { value, path, multiline, label }` (path = keys inside the value).
	 *
	 * @param array $field Field.
	 * @param mixed $value Value.
	 * @return array<string,array>
	 */
	public function field_strings( array $field, $value ) {

		$out = array();

		if ( empty( $field['translatable'] ) || ! empty( $field['secret'] ) ) {
			return $out;
		}

		$id        = (string) $field['id'];
		$label     = isset( $field['label'] ) ? (string) $field['label'] : $id;
		$multiline = in_array( $field['type'], array( 'textarea', 'html' ), true );

		// Custom field types (xtfw_field_types) with text inside a structured value declare a `strings`
		// callable( $field, $value ) returning `name => { value, path, multiline?, label? }`, the same shape
		// as below. Names are prefixed with the field id unless they already start with it.
		$def = $this->services->schema()->types()->definition( (string) $field['type'] );
		if ( $def && isset( $def['strings'] ) && is_callable( $def['strings'] ) ) {
			return self::custom_strings( $id, $label, (array) call_user_func( $def['strings'], $field, $value ) );
		}

		if ( 'collection' === $field['type'] ) {

			$subs = array();
			foreach ( isset( $field['fields'] ) ? (array) $field['fields'] : array() as $key => $sub ) {
				if ( is_array( $sub ) && ! empty( $sub['translatable'] ) ) {
					$sub_id          = isset( $sub['id'] ) ? (string) $sub['id'] : (string) $key;
					$subs[ $sub_id ] = $sub;
				}
			}

			foreach ( is_array( $value ) ? $value : array() as $index => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$row_key = isset( $row['_id'] ) && is_string( $row['_id'] ) && '' !== $row['_id'] ? $row['_id'] : (string) $index;
				foreach ( $subs as $sub_id => $sub ) {
					if ( isset( $row[ $sub_id ] ) && is_string( $row[ $sub_id ] ) && '' !== trim( $row[ $sub_id ] ) ) {
						$out[ $id . '[' . $row_key . '][' . $sub_id . ']' ] = array(
							'value'     => $row[ $sub_id ],
							'path'      => array( $index, $sub_id ),
							'multiline' => isset( $sub['type'] ) && 'textarea' === $sub['type'],
							'label'     => $label . ': ' . ( isset( $sub['label'] ) ? (string) $sub['label'] : $sub_id ),
						);
					}
				}
			}

			return $out;
		}

		if ( ! empty( $field['responsive'] ) && Responsive::is_map( $value ) ) {
			foreach ( $value as $device => $device_value ) {
				if ( is_string( $device_value ) && '' !== trim( $device_value ) ) {
					$out[ 'desktop' === $device ? $id : $id . '.' . $device ] = array(
						'value'     => $device_value,
						'path'      => array( $device ),
						'multiline' => $multiline,
						'label'     => 'desktop' === $device ? $label : $label . ' (' . $device . ')',
					);
				}
			}
			return $out;
		}

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			$out[ $id ] = array(
				'value'     => $value,
				'path'      => array(),
				'multiline' => $multiline,
				'label'     => $label,
			);
		}

		return $out;
	}

	/**
	 * Every string of the plugin: stored values of translatable fields, plus the stored subject, heading
	 * and additional content of its WooCommerce emails. `name => { value, multiline, label }`.
	 *
	 * @param string[]|null $ids Only these fields (null: all; emails only when null).
	 * @return array<string,array>
	 */
	public function strings( $ids = null ) {

		$schema = $this->services->schema();
		$stored = $this->services->store()->stored();
		$out    = array();

		foreach ( $schema->translatable_fields() as $id => $field ) {
			if ( ( null !== $ids && ! in_array( $id, $ids, true ) ) || ! array_key_exists( $id, $stored ) ) {
				continue;
			}
			$value = $field['responsive'] ? $this->services->store()->complete_responsive( $field, $stored[ $id ] ) : $stored[ $id ];
			foreach ( $this->field_strings( $field, $value ) as $name => $string ) {
				unset( $string['path'] );
				$out[ $name ] = $string;
			}
		}

		if ( null === $ids ) {
			$out = array_merge( $out, $this->email_strings() );
		}

		return $out;
	}

	/**
	 * Stored WooCommerce settings of the plugin's emails (option `woocommerce_{wc id}_settings`).
	 *
	 * @param string|null $email_id Only this email.
	 * @return array<string,array>
	 */
	public function email_strings( $email_id = null ) {

		$out = array();

		foreach ( $this->services->schema()->emails() as $id => $email ) {

			if ( null !== $email_id && $email_id !== $id ) {
				continue;
			}

			$settings = get_option( self::email_option( $this->services->plugin()->slug(), $id ), array() );

			foreach ( self::EMAIL_KEYS as $key => $multiline ) {
				if ( is_array( $settings ) && isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== trim( $settings[ $key ] ) ) {
					$out[ 'email.' . $id . '.' . $key ] = array(
						'value'     => $settings[ $key ],
						'multiline' => $multiline,
						'label'     => (string) $email['title'] . ': ' . $key,
					);
				}
			}
		}

		return $out;
	}

	/**
	 * WooCommerce settings option of a declared email.
	 *
	 * @param string $slug     Plugin slug.
	 * @param string $email_id Email id.
	 * @return string
	 */
	public static function email_option( $slug, $email_id ) {
		// Same id as XTFW\Emails\Email::wc_id() (that class needs WooCommerce loaded, this one does not).
		return 'woocommerce_xtfw_' . str_replace( '-', '_', sanitize_key( $slug ) ) . '_' . $email_id . '_settings';
	}

	/**
	 * Translate a WooCommerce email setting (Email::get_option() while sending).
	 *
	 * @param string $email_id Email id.
	 * @param string $key      subject|heading|additional_content.
	 * @param mixed  $value    Stored value.
	 * @return mixed
	 */
	public function translate_email( $email_id, $key, $value ) {

		if ( ! isset( self::EMAIL_KEYS[ $key ] ) || ! is_string( $value ) || ! $this->enabled() || ! self::should_translate() ) {
			return $value;
		}

		return $this->translate( 'email.' . $email_id . '.' . $key, $value );
	}

	/**
	 * Register strings with the active provider. WPML keeps them (String Translation table, and an
	 * original that changed is marked for re-translation); Polylang lists registered strings per request,
	 * so it also asks pll_strings() through `pll_get_strings`.
	 *
	 * @param array|null $strings Strings (default: all of the plugin's).
	 * @return int Strings registered.
	 */
	public function register( $strings = null ) {

		if ( ! $this->enabled() ) {
			return 0;
		}

		$strings   = null === $strings ? $this->strings() : $strings;
		$providers = self::providers();
		$count     = 0;

		foreach ( $strings as $name => $string ) {

			if ( isset( $this->registered[ $name ] ) && $this->registered[ $name ] === $string['value'] ) {
				continue;
			}

			if ( in_array( 'polylang', $providers, true ) ) {
				if ( function_exists( 'pll_register_string' ) ) {
					pll_register_string( (string) $name, (string) $string['value'], $this->group(), ! empty( $string['multiline'] ) );
				}
			} elseif ( in_array( 'wpml', $providers, true ) ) {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's API.
				do_action( 'wpml_register_single_string', $this->context(), (string) $name, (string) $string['value'] );
			}

			$this->registered[ $name ] = $string['value'];
			++$count;
		}

		/**
		 * The plugin's translatable strings were registered.
		 *
		 * @param string $plugin  Plugin slug.
		 * @param array  $strings name => { value, multiline, label }.
		 */
		do_action( 'xtfw_i18n_registered', $this->services->plugin()->slug(), $strings );

		return $count;
	}

	/**
	 * Polylang's string list (`pll_get_strings`, built when its Strings translations screen asks).
	 *
	 * @param array $strings Strings: md5( string ) => { name, string, context, multiline }.
	 * @return array
	 */
	public function pll_strings( $strings ) {

		if ( ! $this->enabled() ) {
			return $strings;
		}

		$list = is_array( $strings ) ? $strings : array();

		foreach ( $this->strings() as $name => $string ) {
			$list[ md5( (string) $string['value'] ) ] = array(
				'name'      => (string) $name,
				'string'    => (string) $string['value'],
				'context'   => $this->group(),
				'multiline' => ! empty( $string['multiline'] ),
			);
		}

		return $list;
	}

	// ----- Hooks. -----

	/**
	 * Add the hooks (Services::boot()). Admin requests only: registration never runs on the storefront.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'xtfw_settings_values_saved', array( $this, 'on_saved' ), 10, 3 );
		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'admin_init' ), 20 );
		}
	}

	/**
	 * Admin: register everything once after a version change or a provider switch, follow WooCommerce
	 * email settings saves, and give Polylang the string list.
	 *
	 * @return void
	 */
	public function admin_init() {

		if ( ! $this->enabled() ) {
			return;
		}

		$this->maybe_register_all();

		foreach ( array_keys( $this->services->schema()->emails() ) as $id ) {
			$option = self::email_option( $this->services->plugin()->slug(), $id );
			$hook   = function () use ( $id ) {
				$this->register( $this->email_strings( $id ) );
			};
			add_action( 'add_option_' . $option, $hook );
			add_action( 'update_option_' . $option, $hook );
		}

		if ( in_array( 'polylang', self::providers(), true ) ) {
			add_filter( 'pll_get_strings', array( $this, 'pll_strings' ) );
		}
	}

	/**
	 * Signature of what the registered strings depend on: providers (and whether they listen), plugin
	 * and framework versions.
	 *
	 * @return string
	 */
	public function signature() {
		// "|unheard" while nothing listens (WPML without String Translation), so adding String
		// Translation later changes the signature and registers everything then.
		return md5( implode( '|', self::providers() ) . ( self::is_active() && ! self::receiving() ? '|unheard' : '' ) . '|' . $this->services->plugin()->version() . '|' . ( defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '' ) );
	}

	/**
	 * Register every string when the signature changed (meta key `i18n`).
	 *
	 * @return int Strings registered (0 when nothing changed).
	 */
	public function maybe_register_all() {

		if ( ! $this->enabled() ) {
			return 0;
		}

		$meta      = $this->services->meta();
		$signature = $this->signature();

		if ( isset( $meta['i18n'] ) && $meta['i18n'] === $signature ) {
			return 0;
		}

		$count = $this->register();
		$this->services->update_meta( array( 'i18n' => $signature ) );

		return $count;
	}

	/**
	 * After a settings write: register the new values of the changed translatable fields.
	 *
	 * @param string $plugin Plugin slug.
	 * @param array  $patch  Changed values by id.
	 * @param string $source Source.
	 * @return void
	 */
	public function on_saved( $plugin, $patch = array(), $source = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Hook signature.

		if ( $plugin !== $this->services->plugin()->slug() || ! is_array( $patch ) || ! $this->enabled() ) {
			return;
		}

		$ids = array_values( array_intersect( array_map( 'strval', array_keys( $patch ) ), array_keys( $this->services->schema()->translatable_fields() ) ) );

		if ( $ids ) {
			$this->register( $this->strings( $ids ) );
		}
	}

	// ----- Helpers. -----

	/**
	 * Normalize the strings a custom field type returns: string values only, scalar key paths, names under
	 * the field id.
	 *
	 * @param string $id      Field id.
	 * @param string $label   Field label.
	 * @param array  $strings name => { value, path, multiline?, label? }.
	 * @return array<string,array>
	 */
	protected static function custom_strings( $id, $label, array $strings ) {

		$out = array();

		foreach ( $strings as $name => $string ) {
			if ( ! is_array( $string ) || ! isset( $string['value'] ) || ! is_string( $string['value'] ) || '' === trim( $string['value'] ) ) {
				continue;
			}
			$path = isset( $string['path'] ) ? (array) $string['path'] : array();
			if ( array_filter(
				$path,
				function ( $key ) {
					return ! is_int( $key ) && ! is_string( $key );
				}
			) ) {
				continue;
			}
			$name         = (string) $name;
			$name         = 0 === strpos( $name, $id ) ? $name : $id . ( 0 === strpos( $name, '[' ) || 0 === strpos( $name, '.' ) ? '' : '.' ) . $name;
			$out[ $name ] = array(
				'value'     => $string['value'],
				'path'      => array_values( $path ),
				'multiline' => ! empty( $string['multiline'] ),
				'label'     => isset( $string['label'] ) && '' !== (string) $string['label'] ? (string) $string['label'] : $label,
			);
		}

		return $out;
	}

	/**
	 * Set a value at a key path inside an array (the value itself for an empty path).
	 *
	 * @param mixed $value Value.
	 * @param array $path  Keys.
	 * @param mixed $set   New value.
	 * @return mixed
	 */
	protected static function set_path( $value, array $path, $set ) {

		if ( ! $path ) {
			return $set;
		}

		$key = array_shift( $path );

		if ( ! is_array( $value ) ) {
			return $value;
		}

		$value[ $key ] = self::set_path( isset( $value[ $key ] ) ? $value[ $key ] : null, $path, $set );

		return $value;
	}
}
