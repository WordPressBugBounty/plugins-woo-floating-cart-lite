<?php
/**
 * Modules registry.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Modules;

use XTFW\Access\Gate;
use XTFW\Settings\Busy;
use XTFW\Settings\Option_Lock;
use XTFW\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Module switches of a Framework 3 plugin. States live in `{option}_modules` (native storage) or
 * `{prefix}_modules` (storage-compatible mode) as an id => bool map.
 *
 * Locked (core) modules are always on. Pro modules are off while the site is not licensed (the
 * saved switch is kept). Only modules that are on boot: their `class` is created and
 * `xtfw_module_boot_{slug}_{id}` fires, so a module that is off adds no hooks, CSS or JS.
 */
class Registry {

	/**
	 * Schema, or a loader.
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
	 * Booted module ids.
	 *
	 * @var string[]
	 */
	protected $booted = array();

	/**
	 * Modules being resolved (guards circular depends).
	 *
	 * @var array<string,bool>
	 */
	protected $resolving = array();

	/**
	 * Constructor.
	 *
	 * @param Schema|callable $schema Schema, or a loader.
	 * @param Gate            $gate   Gate.
	 */
	public function __construct( $schema, Gate $gate ) {
		$this->schema = $schema;
		$this->gate   = $gate;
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
	 * Option name.
	 *
	 * @return string
	 */
	public function option() {
		return $this->schema()->modules_option();
	}

	/**
	 * Saved switches.
	 *
	 * @return array<string,bool>
	 */
	public function saved() {
		$saved = get_option( $this->option(), array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Is a module declared.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function has( $id ) {
		return null !== $this->schema()->module( $id );
	}

	/**
	 * Is a module on.
	 *
	 * @param string $id Module id.
	 * @return bool False for unknown modules.
	 */
	public function is_on( $id ) {

		$module = $this->schema()->module( $id );

		if ( ! $module ) {
			return false;
		}

		if ( $module['locked'] ) {
			return true;
		}

		if ( 'pro' === $module['tier'] && ! $this->gate->is_pro() ) {
			return false;
		}

		$saved = $this->saved();
		$on    = array_key_exists( $id, $saved ) ? (bool) $saved[ $id ] : $module['default'];

		// A module is off when a module it depends on is off.
		if ( $on && $module['depends'] && empty( $this->resolving[ $id ] ) ) {
			$this->resolving[ $id ] = true;
			foreach ( $module['depends'] as $dependency ) {
				if ( empty( $this->resolving[ $dependency ] ) && ! $this->is_on( $dependency ) ) {
					$on = false;
					break;
				}
			}
			unset( $this->resolving[ $id ] );
		}

		return $on;
	}

	/**
	 * States of every module.
	 *
	 * @return array<string,bool>
	 */
	public function states() {

		$out = array();

		foreach ( array_keys( $this->schema()->modules() ) as $id ) {
			$out[ $id ] = $this->is_on( $id );
		}

		return $out;
	}

	/**
	 * Change switches. Unknown, locked (core) and unlicensed Pro modules are ignored.
	 *
	 * With `$keep_locked` (settings import), an unlicensed Pro module's switch is stored anyway and
	 * listed as `{ reason: 'locked', kept: true }`: the module stays off (is_on()) until the licence
	 * is active, then the stored switch applies.
	 *
	 * @param array $switches    id => bool.
	 * @param bool  $keep_locked Store unlicensed Pro switches for later.
	 * @return array{states:array,ignored:array,error?:\WP_Error} `error` only when nothing was saved because somebody else kept saving.
	 */
	public function set( array $switches, $keep_locked = false ) {

		$changed = array();
		$ignored = array();

		foreach ( $switches as $id => $on ) {

			$module = $this->schema()->module( (string) $id );

			if ( ! $module ) {
				$ignored[] = array(
					'id'     => (string) $id,
					'reason' => 'unknown',
				);
				continue;
			}

			if ( $module['locked'] ) {
				$ignored[] = array(
					'id'     => (string) $id,
					'reason' => 'core',
				);
				continue;
			}

			if ( 'pro' === $module['tier'] && ! $this->gate->is_pro() ) {
				$item = array(
					'id'     => (string) $id,
					'reason' => 'locked',
				);
				if ( $keep_locked ) {
					$item['kept']            = true;
					$changed[ (string) $id ] = rest_sanitize_boolean( $on );
				}
				$ignored[] = $item;
				continue;
			}

			$changed[ (string) $id ] = rest_sanitize_boolean( $on );
		}

		try {
			Option_Lock::run(
				$this->option(),
				function () use ( $changed ) {
					update_option( $this->option(), array_replace( $this->saved(), $changed ), true );
				}
			);
		} catch ( Busy $busy ) {
			return array(
				'states'  => $this->states(),
				'ignored' => $ignored,
				'error'   => Busy::error(),
			);
		}

		/**
		 * Module switches of a Framework 3 plugin changed.
		 *
		 * @param string $plugin Plugin slug.
		 * @param array  $states id => bool.
		 */
		do_action( 'xtfw_modules_saved', $this->schema()->plugin()->slug(), $this->states() );

		return array(
			'states'  => $this->states(),
			'ignored' => $ignored,
		);
	}

	/**
	 * States as they would be with an active licence (Pro modules read their saved switch or default;
	 * dependencies are not followed). Used to check values kept for later by an import.
	 *
	 * @return array<string,bool>
	 */
	public function licensed_states() {

		$saved = $this->saved();
		$out   = array();

		foreach ( $this->schema()->modules() as $id => $module ) {
			$out[ $id ] = $module['locked'] ? true : ( array_key_exists( $id, $saved ) ? (bool) $saved[ $id ] : (bool) $module['default'] );
		}

		return $out;
	}

	/**
	 * Boot the modules that are on (once per request).
	 *
	 * @param object|null $core The plugin's XTFW_Framework instance, passed to module classes and the action.
	 * @return string[] Booted module ids.
	 */
	public function boot( $core = null ) {

		$slug = $this->schema()->plugin()->slug();

		foreach ( $this->schema()->modules() as $id => $module ) {

			if ( in_array( $id, $this->booted, true ) || ! $this->is_on( $id ) ) {
				continue;
			}

			$this->booted[] = $id;

			if ( '' !== $module['class'] && class_exists( $module['class'] ) ) {
				new $module['class']( $core, $this );
			}

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with xtfw_.
			do_action( 'xtfw_module_boot_' . $slug . '_' . $id, $core, $this );
		}

		return $this->booted;
	}

	/**
	 * Booted module ids.
	 *
	 * @return string[]
	 */
	public function booted() {
		return $this->booted;
	}
}
