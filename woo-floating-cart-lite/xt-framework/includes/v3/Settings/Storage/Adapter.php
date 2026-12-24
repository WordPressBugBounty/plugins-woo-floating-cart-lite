<?php
/**
 * Storage adapter contract.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes stored (raw, encoded) values by storage key. Keys are field ids, or for
 * responsive fields in storage-compatible mode the per-device keys (`width`, `width_tablet`, `width_mobile`).
 */
interface Adapter {

	/**
	 * Stored values for the given keys (keys that are not stored are left out).
	 *
	 * @param string[] $keys Storage keys.
	 * @return array<string,mixed>
	 */
	public function read( array $keys );

	/**
	 * Write values and remove keys.
	 *
	 * @param array<string,mixed> $set   Values by key.
	 * @param string[]            $remove Keys to remove.
	 * @return void
	 * @throws \XTFW\Settings\Busy When somebody else keeps saving; nothing was written (Native, Compat_Array).
	 */
	public function write( array $set, array $remove = array() );

	/**
	 * Has the plugin stored any settings yet.
	 *
	 * @return bool
	 */
	public function exists();

	/**
	 * Adapter type: native, array or per-field.
	 *
	 * @return string
	 */
	public function type();
}
