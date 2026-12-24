<?php
/**
 * Storage-compatible array option (Xirki / Customizer plugins).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings\Storage;

use XTFW\Settings\Option_Lock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin's existing 2.x array option (for example `xt_woofc`) in place:
 * unknown keys are kept, untouched values are never rewritten and the option's autoload flag
 * stays as it is.
 */
class Compat_Array implements Adapter {

	/**
	 * Option name.
	 *
	 * @var string
	 */
	protected $option;

	/**
	 * Constructor.
	 *
	 * @param string $option Option name.
	 */
	public function __construct( $option ) {
		$this->option = (string) $option;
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
	 * The whole stored array (read fresh: Xirki and 2.x code write the same option).
	 *
	 * @return array
	 */
	public function raw() {
		// Without the preview and preset overlays 2.x readers get (XTFW\Settings\Legacy_Reads).
		$option = $this->option;
		$value  = \XTFW\Settings\Legacy_Reads::raw(
			function () use ( $option ) {
				return get_option( $option, array() );
			}
		);
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Stored values for the keys.
	 *
	 * @param string[] $keys Storage keys.
	 * @return array
	 */
	public function read( array $keys ) {
		return array_intersect_key( $this->raw(), array_flip( $keys ) );
	}

	/**
	 * Write: only the given keys change; every other key keeps its exact stored value and position.
	 *
	 * @param array    $set   Values by key.
	 * @param string[] $remove Keys to remove (known fields being reset).
	 * @return void
	 */
	public function write( array $set, array $remove = array() ) {

		Option_Lock::run(
			$this->option,
			function () use ( $set, $remove ) {

				$values = $this->raw();

				foreach ( $remove as $key ) {
					unset( $values[ $key ] );
				}

				foreach ( $set as $key => $value ) {
					$values[ $key ] = $value;
				}

				// No autoload argument: an existing option keeps its autoload flag (2.x saves it autoloaded).
				update_option( $this->option, $values );
			}
		);
	}

	/**
	 * Has anything been stored.
	 *
	 * @return bool
	 */
	public function exists() {
		return false !== get_option( $this->option, false );
	}

	/**
	 * Type.
	 *
	 * @return string
	 */
	public function type() {
		return 'array';
	}
}
