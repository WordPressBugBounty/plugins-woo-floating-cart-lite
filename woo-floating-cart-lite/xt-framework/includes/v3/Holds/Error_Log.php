<?php
/**
 * Keeps the PHP log quiet about a deadlock that is tried again.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Holds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stands in for WordPress' own list of database errors (`$EZSQL_ERROR`) while a try runs.
 *
 * WordPress adds every error to that list just before it writes it in the log, and nothing else tells one
 * error from another in time: `suppress_errors()` around the work would hide them all. Here only a
 * deadlock or lock timeout of this connection is held back. When the try is not repeated after all, it
 * is written then. A database class that does not use the list logs as it always did.
 */
class Error_Log extends \ArrayObject {

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	protected $db;

	/**
	 * The list this one stands in for.
	 *
	 * @var array|\ArrayAccess
	 */
	protected $before;

	/**
	 * Errors kept out of the log.
	 *
	 * @var array[]
	 */
	protected $held = array();

	/**
	 * Is wpdb silenced by this class right now.
	 *
	 * @var bool
	 */
	protected $silenced = false;

	/**
	 * Start.
	 *
	 * @param object $db wpdb or alike.
	 * @return self|null Null when the database has no such log.
	 */
	public static function watch( $db ) {

		if ( ! property_exists( $db, 'suppress_errors' ) || ! method_exists( $db, 'print_error' ) ) {
			return null;
		}

		$log         = new self();
		$log->db     = $db;
		$log->before = isset( $GLOBALS['EZSQL_ERROR'] ) ? $GLOBALS['EZSQL_ERROR'] : array();

		$GLOBALS['EZSQL_ERROR'] = $log; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Put back in close().

		return $log;
	}

	/**
	 * An error, about to be logged by wpdb.
	 *
	 * @param mixed $key   Key.
	 * @param mixed $value `query` and `error_str`.
	 * @return void
	 */
	#[\ReturnTypeWillChange]
	public function offsetSet( $key, $value ) {

		parent::offsetSet( $key, $value );
		$this->speak();

		// Silent already: somebody else's choice, nothing to hold back. Another connection's error: not ours.
		if ( $this->db->suppress_errors
			|| ! isset( $value['query'], $value['error_str'] )
			|| $value['query'] !== $this->db->last_query
			|| $value['error_str'] !== $this->db->last_error
			|| ! Transaction::must_retry( $this->db ) ) {
			return;
		}

		$this->held[]   = $value;
		$this->silenced = true;
		$this->db->suppress_errors( true );
	}

	/**
	 * Stop, and put everything back.
	 *
	 * @param bool $repeated The try is done again: what was held back stays out of the log.
	 * @return void
	 */
	public function close( $repeated ) {

		$this->speak();

		$GLOBALS['EZSQL_ERROR'] = $this->before; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress' own list again.
		foreach ( $this as $error ) {
			$GLOBALS['EZSQL_ERROR'][] = $error; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- As wpdb does.
		}

		if ( $repeated || ! $this->held ) {
			return;
		}

		$list  = $GLOBALS['EZSQL_ERROR'];
		$query = $this->db->last_query;

		foreach ( $this->held as $error ) {
			$this->db->last_query = $error['query'];
			$this->db->print_error( $error['error_str'] );
		}

		$this->db->last_query   = $query;
		$GLOBALS['EZSQL_ERROR'] = $list; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- print_error() listed them a second time.
	}

	/**
	 * Let wpdb log again.
	 *
	 * @return void
	 */
	protected function speak() {
		if ( $this->silenced ) {
			$this->silenced = false;
			$this->db->suppress_errors( false );
		}
	}
}
