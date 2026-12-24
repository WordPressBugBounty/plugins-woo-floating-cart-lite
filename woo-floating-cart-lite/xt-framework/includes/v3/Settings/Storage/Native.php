<?php
/**
 * Native storage: one option per plugin, not autoloaded.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings\Storage;

use XTFW\Settings\Option_Lock;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One array option named by the schema, autoload off. The Store only writes values that differ
 * from the defaults, so a default changed in a later schema reaches existing sites.
 */
class Native implements Adapter {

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
	 * The whole stored array (WordPress caches options; the Store caches decoded values per request).
	 *
	 * @return array
	 */
	protected function all() {
		$value = get_option( $this->option, array() );
		return is_array( $value ) ? $value : array();
	}

	/**
	 * Stored values (all of them; native storage only holds known keys).
	 *
	 * @param string[] $keys Storage keys (unused: everything stored is returned).
	 * @return array
	 */
	public function read( array $keys ) {
		return $this->all();
	}

	/**
	 * Write: the array is read again under a lock, so a change somebody else made meanwhile stays.
	 *
	 * @param array    $set   Values by key.
	 * @param string[] $remove Keys to remove.
	 * @return void
	 */
	public function write( array $set, array $remove = array() ) {

		Option_Lock::run(
			$this->option,
			function () use ( $set, $remove ) {

				$values = $this->all();

				foreach ( $remove as $key ) {
					unset( $values[ $key ] );
				}

				foreach ( $set as $key => $value ) {
					$values[ $key ] = $value;
				}

				if ( false === get_option( $this->option, false ) ) {
					add_option( $this->option, $values, '', false );
				} else {
					update_option( $this->option, $values, false );
				}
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
		return 'native';
	}
}
