<?php
/**
 * Storage-compatible per-field options (2.x Settings API plugins).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One option per field, named prefix + key (for example `xt_woopr_` + `enabled`), as the 2.x
 * Settings API stores them, with the field's autoload flag (on unless the field says `autoload => false`).
 */
class Per_Field implements Adapter {

	/**
	 * Option name prefix.
	 *
	 * @var string
	 */
	protected $prefix;

	/**
	 * Autoload flag per key, as the 2.x field declares it (default on).
	 *
	 * @var array<string,bool>
	 */
	protected $autoload;

	/**
	 * Constructor.
	 *
	 * @param string $prefix   Option name prefix.
	 * @param array  $autoload Autoload flag per key (missing keys autoload).
	 */
	public function __construct( $prefix, array $autoload = array() ) {
		$this->prefix   = (string) $prefix;
		$this->autoload = $autoload;
	}

	/**
	 * Option prefix.
	 *
	 * @return string
	 */
	public function prefix() {
		return $this->prefix;
	}

	/**
	 * Stored values for the keys.
	 *
	 * @param string[] $keys Storage keys.
	 * @return array
	 */
	public function read( array $keys ) {

		$prefix = $this->prefix;

		// Without the preview overlay 2.x readers get (XTFW\Settings\Legacy_Reads).
		return \XTFW\Settings\Legacy_Reads::raw(
			function () use ( $keys, $prefix ) {
				$out     = array();
				$missing = new \stdClass();

				foreach ( $keys as $key ) {
					$value = get_option( $prefix . $key, $missing );
					if ( $value !== $missing ) {
						$out[ $key ] = $value;
					}
				}

				return $out;
			}
		);
	}

	/**
	 * Write.
	 *
	 * @param array    $set   Values by key.
	 * @param string[] $remove Keys to remove.
	 * @return void
	 */
	public function write( array $set, array $remove = array() ) {

		foreach ( $remove as $key ) {
			delete_option( $this->prefix . $key );
		}

		// Like XTFW_Settings::save_fields_options(): every save passes the field's autoload flag.
		foreach ( $set as $key => $value ) {
			update_option( $this->prefix . $key, $value, ! isset( $this->autoload[ $key ] ) || $this->autoload[ $key ] );
		}
	}

	/**
	 * Has anything been stored (any option with the prefix).
	 *
	 * @return bool
	 */
	public function exists() {

		global $wpdb;

		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off existence check on the options table.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1", $wpdb->esc_like( $this->prefix ) . '%' ) );

		return ! empty( $found );
	}

	/**
	 * Type.
	 *
	 * @return string
	 */
	public function type() {
		return 'per-field';
	}
}
