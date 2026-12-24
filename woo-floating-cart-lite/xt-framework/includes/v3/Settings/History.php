<?php
/**
 * Settings history.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Snapshots of the settings, written before every save, import, reset, restore and plugin
 * update, kept in `{option base}_xtfw_history` (not autoloaded, last 10).
 *
 * Each item holds the stored values as they were just before that operation, so restoring an item
 * undoes that operation (and everything after it). Restoring is itself recorded, so it can be undone.
 */
class History {

	const LIMIT = 10;

	/**
	 * Option name.
	 *
	 * @var string
	 */
	protected $option;

	/**
	 * Constructor.
	 *
	 * @param string $option_base Option base (the settings option, or the per-field prefix without its trailing underscore).
	 */
	public function __construct( $option_base ) {
		$this->option = $option_base . '_xtfw_history';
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
	 * Stored snapshots, newest first.
	 *
	 * @return array[]
	 */
	protected function load() {
		$items = get_option( $this->option, array() );
		return is_array( $items ) ? array_values( array_filter( $items, 'is_array' ) ) : array();
	}

	/**
	 * Record a snapshot.
	 *
	 * @param string $source  save|import|reset|update|restore (or a plugin-defined source).
	 * @param array  $values  Stored values before the operation.
	 * @param int    $changes Number of fields the operation changes.
	 * @return string Snapshot id.
	 * @throws Busy When somebody else keeps saving; nothing was recorded.
	 */
	public function record( $source, array $values, $changes ) {

		$id = gmdate( 'YmdHis' ) . '-' . substr( md5( uniqid( '', true ) ), 0, 6 );

		Option_Lock::run(
			$this->option,
			function () use ( $id, $source, $values, $changes ) {

				$items = $this->load();

				array_unshift(
					$items,
					array(
						'id'      => $id,
						'time'    => time(),
						'user'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
						'source'  => sanitize_key( $source ),
						'changes' => (int) $changes,
						'values'  => $values,
					)
				);

				$items = array_slice( $items, 0, self::LIMIT );

				if ( false === get_option( $this->option, false ) ) {
					add_option( $this->option, $items, '', false );
				} else {
					update_option( $this->option, $items, false );
				}
			}
		);

		return $id;
	}

	/**
	 * Items for the Tools screen (without values).
	 *
	 * @return array[] { id, time, user, source, changes }
	 */
	public function items() {

		$out = array();

		foreach ( $this->load() as $item ) {

			$user = isset( $item['user'] ) ? (int) $item['user'] : 0;
			$name = '';

			if ( $user && function_exists( 'get_userdata' ) ) {
				$data = get_userdata( $user );
				$name = $data ? $data->display_name : '';
			}

			$out[] = array(
				'id'      => (string) $item['id'],
				'time'    => (int) $item['time'],
				'user'    => $name,
				'userId'  => $user,
				'source'  => (string) $item['source'],
				'changes' => (int) $item['changes'],
			);
		}

		return $out;
	}

	/**
	 * One snapshot with its values.
	 *
	 * @param string $id Snapshot id.
	 * @return array|null
	 */
	public function get( $id ) {

		foreach ( $this->load() as $item ) {
			if ( isset( $item['id'] ) && (string) $item['id'] === (string) $id ) {
				return $item;
			}
		}

		return null;
	}

	/**
	 * Remove every snapshot.
	 *
	 * @return void
	 */
	public function clear() {
		delete_option( $this->option );
	}
}
