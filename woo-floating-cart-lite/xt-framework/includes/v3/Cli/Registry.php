<?php
/**
 * Plugin WP-CLI commands.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Cli;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a plugin add its own commands under `wp xt <slug>`:
 *
 *     XTFW\Cli\Registry::add( 'xt-wishlist', 'purge', function ( $args, $assoc_args ) { … }, array(
 *         'shortdesc' => 'Delete guest wishlists older than 30 days.',
 *         'synopsis'  => array( array( 'type' => 'flag', 'name' => 'dry-run', 'optional' => true ) ),
 *     ) );
 *
 * `$synopsis` is a WP-CLI synopsis (string or list) or the full WP-CLI command args array (with
 * `shortdesc`, `synopsis`, `longdesc`). Commands are registered only when WP-CLI runs.
 */
class Registry {

	/**
	 * Commands: [ slug, name, callable, args ].
	 *
	 * @var array[]
	 */
	protected static $commands = array();

	/**
	 * Commands already handed to WP-CLI.
	 *
	 * @var bool
	 */
	protected static $registered = false;

	/**
	 * Add a command.
	 *
	 * @param string       $slug     Plugin slug.
	 * @param string       $name     Command name (may contain spaces for sub-commands).
	 * @param callable     $callback callable( $args, $assoc_args ).
	 * @param string|array $synopsis Synopsis or WP-CLI args.
	 * @return void
	 */
	public static function add( $slug, $name, $callback, $synopsis = '' ) {

		$args = is_array( $synopsis ) && ( isset( $synopsis['synopsis'] ) || isset( $synopsis['shortdesc'] ) || isset( $synopsis['longdesc'] ) ) ? $synopsis : array( 'synopsis' => $synopsis );

		if ( ! isset( $args['synopsis'] ) || '' === $args['synopsis'] || array() === $args['synopsis'] ) {
			unset( $args['synopsis'] );
		}

		$command = array( (string) $slug, trim( (string) $name ), $callback, $args );

		self::$commands[] = $command;

		if ( self::$registered ) {
			self::register_one( $command );
		}
	}

	/**
	 * Added commands.
	 *
	 * @return array[]
	 */
	public static function commands() {
		return self::$commands;
	}

	/**
	 * Hand every added command to WP-CLI (after the `xt <slug>` namespaces exist).
	 *
	 * @return void
	 */
	public static function register_all() {

		self::$registered = true;

		foreach ( self::$commands as $command ) {
			self::register_one( $command );
		}
	}

	/**
	 * Register one command.
	 *
	 * @param array $command Command.
	 * @return void
	 */
	protected static function register_one( array $command ) {

		if ( ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		Commands::ensure_namespace( $command[0] );

		\WP_CLI::add_command( 'xt ' . $command[0] . ' ' . $command[1], $command[2], $command[3] );
	}

	/**
	 * Forget every command (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$commands   = array();
		self::$registered = false;
	}
}
