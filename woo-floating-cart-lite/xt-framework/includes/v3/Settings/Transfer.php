<?php
/**
 * Settings export and import.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

use XTFW\Modules\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Export the settings of a plugin to JSON and import them back, with a dry run that lists every
 * change and every value that cannot be applied (unknown, read-only, needs Pro, module off, invalid).
 *
 * Starter Sites use the same service from PHP: `XTFW\Settings\Transfer::for_plugin( 'xt-wishlist' )->import( $data, true )`.
 *
 * Secret fields (type `secret`) are never exported, and an import file cannot set one (ignored with reason `secret`).
 */
class Transfer {

	/**
	 * Store.
	 *
	 * @var Store
	 */
	protected $store;

	/**
	 * Modules registry.
	 *
	 * @var Registry|null
	 */
	protected $modules;

	/**
	 * Constructor.
	 *
	 * @param Store         $store   Store.
	 * @param Registry|null $modules Modules.
	 */
	public function __construct( Store $store, $modules = null ) {
		$this->store   = $store;
		$this->modules = $modules instanceof Registry ? $modules : null;
	}

	/**
	 * Transfer service of a loaded plugin, by slug.
	 *
	 * @param string $slug Plugin slug.
	 * @return self|null
	 */
	public static function for_plugin( $slug ) {

		if ( ! class_exists( 'XTFW_Framework' ) || ! method_exists( 'XTFW_Framework', 'get_instance' ) ) {
			return null;
		}

		$core = \XTFW_Framework::get_instance( $slug );

		if ( ! $core || ! method_exists( $core, 'options' ) || ! $core->options() ) {
			return null;
		}

		return new self( $core->options(), $core->modules_v3() );
	}

	/**
	 * Export.
	 *
	 * @return array{plugin:string,version:string,schema_version:int,exported:string,settings:array,modules:array}
	 */
	public function export() {

		$schema   = $this->store->schema();
		$settings = array();
		$stored   = $this->store->stored();

		foreach ( $this->store->changed() as $id ) {
			$settings[ $id ] = $stored[ $id ];
		}

		return array(
			'plugin'         => $schema->plugin()->slug(),
			'version'        => $schema->plugin()->version(),
			'schema_version' => $schema->version(),
			'exported'       => gmdate( 'c' ),
			'settings'       => (object) $settings,
			'modules'        => (object) ( $this->modules ? $this->modules->saved() : array() ),
		);
	}

	/**
	 * Changes between the current values and target values.
	 *
	 * @param array $target   Values by id.
	 * @param bool  $complete Target responsive maps are stored values (completed like the store reads them) rather than patches.
	 * @return array[] { id, label, section, from, to }
	 */
	public function diff( array $target, $complete = false ) {

		$schema  = $this->store->schema();
		$changes = array();

		foreach ( $target as $id => $to ) {

			$field = $schema->field( $id );

			if ( ! $field ) {
				continue;
			}

			$from = $this->store->value( $id );

			if ( $field['responsive'] ) {
				if ( $complete ) {
					$to = $this->store->complete_responsive( $field, $to );
				} else {
					$to = Responsive::is_map( $to ) ? array_merge( $from, $to ) : Responsive::expand( $to );
				}
			}

			if ( Conditions::equals( $from, $to ) ) {
				continue;
			}

			$changes[] = array(
				'id'      => (string) $id,
				'label'   => (string) $field['label'],
				'section' => (string) $field['section'],
				'from'    => $from,
				'to'      => $to,
			);
		}

		return $changes;
	}

	/**
	 * Import an export file.
	 *
	 * Options: `keep_locked` (default false). While unlicensed, values that need Pro (Pro fields, Pro
	 * choices, settings of a Pro module and Pro module switches) are normally dropped. With
	 * `keep_locked` they are validated as if licensed and stored, exactly like a value saved while
	 * licensed before the licence lapsed (api §10.16): they read as the default and Pro modules stay
	 * off until the licence is active, then they apply. They are still listed in `ignored` with reason
	 * `locked`, plus `kept: true`, and never in `changes` (nothing changes for the site yet).
	 *
	 * @param array $data    Export data.
	 * @param bool  $dry_run Only report.
	 * @param array $options Options: `keep_locked` (bool).
	 * @return array{changes:array,ignored:array,applied:bool}|\WP_Error
	 */
	public function import( array $data, $dry_run = true, array $options = array() ) {

		$schema = $this->store->schema();
		$keep   = ! empty( $options['keep_locked'] ) && ! $this->store->gate()->is_pro();

		if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			return new \WP_Error( 'xtfw_import_invalid', __( 'This file has no settings to import.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( ! empty( $data['plugin'] ) && $data['plugin'] !== $schema->plugin()->slug() ) {
			return new \WP_Error(
				'xtfw_import_plugin',
				/* translators: %s: plugin slug found in the file. */
				sprintf( __( 'This file holds settings for another plugin (%s).', 'xt-framework' ), sanitize_key( $data['plugin'] ) ),
				array( 'status' => 400 )
			);
		}

		/**
		 * Migrate imported settings from an older schema version.
		 *
		 * @param array $settings       Settings by id.
		 * @param int   $schema_version Version in the file.
		 * @param int   $current        Current schema version.
		 */
		$settings = (array) apply_filters(
			'xtfw_import_settings_' . $schema->plugin()->slug(),
			$data['settings'],
			isset( $data['schema_version'] ) ? (int) $data['schema_version'] : 1,
			$schema->version()
		);

		// Modules first: settings of a module the file turns on are validated as on.
		$modules  = array();
		$kept_mod = array();
		$ignored  = array();
		$changes  = array();
		$states   = $this->modules ? $this->modules->states() : null;
		$licensed = $this->modules ? $this->modules->licensed_states() : null;

		if ( $this->modules && isset( $data['modules'] ) && is_array( $data['modules'] ) ) {
			foreach ( $data['modules'] as $id => $on ) {
				$id     = (string) $id;
				$module = $schema->module( $id );
				if ( ! $module || $module['locked'] || ( 'pro' === $module['tier'] && ! $this->store->gate()->is_pro() ) ) {
					$item = array(
						'id'     => 'module:' . $id,
						'reason' => ! $module ? 'unknown' : ( $module['locked'] ? 'core' : 'locked' ),
					);
					if ( $keep && 'locked' === $item['reason'] ) {
						$kept_mod[ $id ] = (bool) $on;
						$licensed[ $id ] = (bool) $on;
						$item['kept']    = true;
					}
					$ignored[] = $item;
					continue;
				}
				$on             = (bool) $on;
				$modules[ $id ] = $on;
				if ( is_array( $licensed ) ) {
					$licensed[ $id ] = $on;
				}
				if ( $states[ $id ] !== $on ) {
					$changes[] = array(
						'id'      => 'module:' . $id,
						'label'   => (string) $module['title'],
						'section' => 'modules',
						'from'    => $states[ $id ],
						'to'      => $on,
					);
				}
				$states[ $id ] = $on;
			}
		}

		$result = $this->store->validator( $states )->validate( $settings, $this->store->values() );
		$kept   = $keep ? $this->keep_locked( $settings, $result, $licensed ) : array();

		$ignored = array_merge( $result['ignored'], $ignored );

		foreach ( $result['errors'] as $id => $message ) {
			$ignored[] = array(
				'id'     => (string) $id,
				'reason' => 'invalid',
				'detail' => $message,
			);
		}

		$changes = array_merge( $this->diff( $result['values'] ), $changes );

		$applied = false;

		if ( ! $dry_run ) {
			// One write, so one history snapshot (kept values are stored but held, see Store::write()).
			if ( $result['values'] || $kept ) {
				$this->store->write( array_merge( $result['values'], $kept ), array(), 'import' );
				if ( $this->store->failed() ) {
					return $this->store->failed();
				}
			}
			if ( $modules || $kept_mod ) {
				$set = $this->modules->set( array_merge( $modules, $kept_mod ), (bool) $kept_mod );
				if ( isset( $set['error'] ) ) {
					return $set['error'];
				}
			}
			$applied = true;
		}

		return array(
			'changes' => $changes,
			'ignored' => $ignored,
			'applied' => $applied,
		);
	}

	/**
	 * Values the main validation left out because they need Pro, checked again as if licensed (with
	 * the module switches as they will be when licensed). Valid ones are returned for storing and
	 * their `ignored` entries become `{ reason: 'locked', kept: true }`; invalid ones become `invalid`.
	 *
	 * @param array      $settings Imported settings by id.
	 * @param array      $result   Main validation result (its `ignored` and `errors` are updated).
	 * @param array|null $licensed Module states when licensed.
	 * @return array Kept values by id.
	 */
	protected function keep_locked( array $settings, array &$result, $licensed ) {

		$schema = $this->store->schema();
		$retry  = array();

		foreach ( $result['ignored'] as $item ) {
			if ( in_array( $item['reason'], array( 'locked', 'module' ), true ) && $schema->has_field( $item['id'] ) && array_key_exists( $item['id'], $settings ) ) {
				$retry[ $item['id'] ] = $settings[ $item['id'] ];
			}
		}

		if ( ! $retry ) {
			return array();
		}

		$check = $this->store->validator( $licensed, true )->validate( $retry, $this->store->values() );

		foreach ( $result['ignored'] as $index => $item ) {
			$id = $item['id'];
			if ( ! array_key_exists( $id, $retry ) ) {
				continue;
			}
			if ( array_key_exists( $id, $check['values'] ) ) {
				$result['ignored'][ $index ] = array(
					'id'     => $id,
					'reason' => 'locked',
					'kept'   => true,
				);
			} elseif ( isset( $check['errors'][ $id ] ) ) {
				unset( $result['ignored'][ $index ] );
				$result['errors'][ $id ] = $check['errors'][ $id ];
			}
		}

		$result['ignored'] = array_values( $result['ignored'] );

		return $check['values'];
	}

	/**
	 * Restore a history snapshot.
	 *
	 * @param string $id      Snapshot id.
	 * @param bool   $dry_run Only report.
	 * @return array{changes:array,ignored:array,applied:bool}|\WP_Error
	 */
	public function restore( $id, $dry_run = true ) {

		$history  = $this->store->history();
		$snapshot = $history ? $history->get( $id ) : null;

		if ( ! $snapshot ) {
			return new \WP_Error( 'xtfw_history_missing', __( 'This version of the settings no longer exists.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		$schema  = $this->store->schema();
		$values  = isset( $snapshot['values'] ) && is_array( $snapshot['values'] ) ? $snapshot['values'] : array();
		$ignored = array();

		// Snapshot values go through the same validation and sanitizing as a save (licence and
		// Pro choices included; modules do not matter for a restore). What fails is left as it is.
		$result = $this->store->validator( array_fill_keys( array_keys( $schema->modules() ), true ) )->validate( $values, $this->store->values() );
		$keep   = array();

		foreach ( $result['ignored'] as $item ) {
			$ignored[] = $item;
			if ( $schema->has_field( $item['id'] ) ) {
				$keep[] = $item['id'];
			}
		}

		foreach ( $result['errors'] as $field_id => $message ) {
			$ignored[] = array(
				'id'     => (string) $field_id,
				'reason' => 'invalid',
				'detail' => $message,
			);
			$keep[]    = (string) $field_id;
		}

		$target = array();
		foreach ( $schema->writable_fields() as $field_id => $field ) {
			if ( $this->store->is_locked( $field_id ) || in_array( $field_id, $keep, true ) ) {
				continue;
			}
			$target[ $field_id ] = array_key_exists( $field_id, $result['values'] ) ? $result['values'][ $field_id ] : $field['default'];
		}

		$changes = $this->diff( $target, true );
		$applied = false;

		if ( ! $dry_run ) {
			$this->store->replace( $result['values'], 'restore', $keep );
			if ( $this->store->failed() ) {
				return $this->store->failed();
			}
			$applied = true;
		}

		return array(
			'changes' => $changes,
			'ignored' => $ignored,
			'applied' => $applied,
		);
	}
}
