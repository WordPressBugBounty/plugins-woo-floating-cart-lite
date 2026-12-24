<?php
/**
 * `wp xt` commands.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Cli;

use XTFW\Core\Framework;
use XTFW\Core\Services;
use XTFW\Dashboard\Dashboard;
use XTFW\Events\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP-CLI commands over the same services as the REST routes.
 *
 * Commands:
 *
 *     wp xt list [--format=<format>]
 *     wp xt events rollup
 *     wp xt <slug> settings get [<id>] [--format=<format>]
 *     wp xt <slug> settings set <id> <value>
 *     wp xt <slug> settings export [--file=<file>]
 *     wp xt <slug> settings import <file> [--dry-run] [--keep-locked]
 *     wp xt <slug> settings reset [--section=<section>] [--field=<ids>] [--yes]
 *     wp xt <slug> settings history [--format=<format>]
 *     wp xt <slug> settings restore <id> [--dry-run]
 *     wp xt <slug> modules list|enable <id>|disable <id>
 *     wp xt <slug> reports <id> [--from=<date>] [--to=<date>] [--format=table|csv|json]
 *     wp xt <slug> wpml-config [--existing=<file>]
 *     wp xt <slug> strings [--register] [--format=<format>]
 */
class Commands {

	/**
	 * Namespaces already added.
	 *
	 * @var array
	 */
	protected static $namespaces = array();

	/**
	 * Register every command (plugins_loaded, WP-CLI only).
	 *
	 * @return void
	 */
	public static function register() {

		if ( ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'xt', Command_Namespace::class, array( 'shortdesc' => 'Manage XplodedThemes plugins: settings, modules, reports and events.' ) );
		self::$namespaces['xt'] = true;

		\WP_CLI::add_command(
			'xt list',
			array( __CLASS__, 'list_plugins' ),
			array(
				'shortdesc' => 'List the XT plugins, their framework copy, licence and updates.',
				'synopsis'  => array( self::format_arg( array( 'table', 'json', 'csv', 'yaml' ) ) ),
			)
		);

		\WP_CLI::add_command( 'xt events', Command_Namespace::class, array( 'shortdesc' => 'Events and analytics.' ) );
		\WP_CLI::add_command(
			'xt events rollup',
			array( __CLASS__, 'rollup' ),
			array( 'shortdesc' => 'Aggregate raw events into daily rollups now and apply retention.' )
		);

		foreach ( array_keys( Framework::services() ) as $slug ) {
			self::register_plugin( $slug );
		}

		Registry::register_all();
	}

	/**
	 * `xt <slug>` namespace.
	 *
	 * @param string $slug Plugin slug.
	 * @return void
	 */
	public static function ensure_namespace( $slug ) {

		if ( isset( self::$namespaces[ 'xt ' . $slug ] ) ) {
			return;
		}

		self::$namespaces[ 'xt ' . $slug ] = true;

		$services = Framework::services( $slug );
		$name     = $services ? $services->plugin()->name() : $slug;

		\WP_CLI::add_command( 'xt ' . $slug, Command_Namespace::class, array( 'shortdesc' => $name . ': settings, modules and reports.' ) );
	}

	/**
	 * `--format` argument.
	 *
	 * @param string[] $options Formats.
	 * @param string   $fallback Default.
	 * @return array
	 */
	protected static function format_arg( array $options, $fallback = 'table' ) {
		return array(
			'type'     => 'assoc',
			'name'     => 'format',
			'optional' => true,
			'default'  => $fallback,
			'options'  => $options,
		);
	}

	/**
	 * Positional argument.
	 *
	 * @param string $name     Name.
	 * @param bool   $optional Optional.
	 * @return array
	 */
	protected static function positional( $name, $optional = false ) {
		return array(
			'type'     => 'positional',
			'name'     => $name,
			'optional' => $optional,
		);
	}

	/**
	 * Optional `--flag` or `--key=<value>`.
	 *
	 * @param string $name Name.
	 * @param string $type flag|assoc.
	 * @return array
	 */
	protected static function option( $name, $type = 'assoc' ) {
		return array(
			'type'     => $type,
			'name'     => $name,
			'optional' => true,
		);
	}

	/**
	 * Register one plugin's commands.
	 *
	 * @param string $slug Plugin slug.
	 * @return void
	 */
	public static function register_plugin( $slug ) {

		self::ensure_namespace( $slug );

		$base = 'xt ' . $slug;
		$bind = function ( $method ) use ( $slug ) {
			return function ( $args, $assoc ) use ( $slug, $method ) {
				call_user_func( array( __CLASS__, $method ), $slug, $args, $assoc );
			};
		};

		\WP_CLI::add_command( $base . ' settings', Command_Namespace::class, array( 'shortdesc' => 'Read, change, export, import, reset and restore settings.' ) );

		$commands = array(
			'settings get'     => array( 'settings_get', 'Show settings (all, or one by id).', array( self::positional( 'id', true ), self::format_arg( array( 'table', 'json', 'csv', 'yaml' ) ) ) ),
			'settings set'     => array( 'settings_set', 'Change one setting (the value is JSON when it parses, else text).', array( self::positional( 'id' ), self::positional( 'value' ) ) ),
			'settings export'  => array( 'settings_export', 'Export the settings as JSON (to STDOUT; redirect to save it).', array() ),
			'settings import'  => array( 'settings_import', 'Import a settings export (- for STDIN). --dry-run lists the changes only; --keep-locked stores Pro values for when the licence is active.', array( self::positional( 'file' ), self::option( 'dry-run', 'flag' ), self::option( 'keep-locked', 'flag' ) ) ),
			'settings reset'   => array( 'settings_reset', 'Reset every setting, one section (--section) or some fields (--field=a,b).', array( self::option( 'section' ), self::option( 'field' ), self::option( 'yes', 'flag' ) ) ),
			'settings history' => array( 'settings_history', 'List the settings snapshots.', array( self::format_arg( array( 'table', 'json', 'csv', 'yaml' ) ) ) ),
			'settings restore' => array( 'settings_restore', 'Restore a snapshot (undo the operation it was taken before).', array( self::positional( 'id' ), self::option( 'dry-run', 'flag' ) ) ),
			'modules'          => array( 'modules', 'List modules, or enable / disable one: modules list|enable <id>|disable <id>.', array( self::positional( 'action' ), self::positional( 'id', true ), self::format_arg( array( 'table', 'json', 'csv', 'yaml' ) ) ) ),
			'reports'          => array( 'reports', 'Run a report (--from / --to as YYYY-MM-DD, default the last 30 days).', array( self::positional( 'id' ), self::option( 'from' ), self::option( 'to' ), self::format_arg( array( 'table', 'csv', 'json' ) ) ) ),
			'wpml-config'      => array( 'wpml_config', 'Print wpml-config.xml for the translatable settings, emails and product panel fields (--existing keeps the hand-kept sections of a current file; redirect the output to save it).', array( self::option( 'existing' ) ) ),
			'strings'          => array( 'strings', 'List the stored translatable strings (WPML / Polylang names); --register registers them now.', array( self::option( 'register', 'flag' ), self::format_arg( array( 'table', 'json', 'csv', 'yaml' ) ) ) ),
		);

		foreach ( $commands as $name => $command ) {
			\WP_CLI::add_command(
				$base . ' ' . $name,
				$bind( $command[0] ),
				array(
					'shortdesc' => $command[1],
					'synopsis'  => $command[2],
				)
			);
		}
	}

	/**
	 * Services of a plugin, or exit with an error.
	 *
	 * @param string $slug Plugin slug.
	 * @return Services
	 */
	protected static function services( $slug ) {

		$services = Framework::services( $slug );

		if ( ! $services ) {
			\WP_CLI::error( sprintf( 'No Framework 3 plugin "%s" is loaded.', $slug ) );
		}

		return $services;
	}

	/**
	 * Exit on a WP_Error.
	 *
	 * @param mixed $result Result.
	 * @return mixed The result when it is not an error.
	 */
	protected static function check( $result ) {

		if ( is_wp_error( $result ) ) {
			$data    = $result->get_error_data();
			$message = $result->get_error_message();
			if ( is_array( $data ) && ! empty( $data['fields'] ) ) {
				foreach ( $data['fields'] as $id => $field_message ) {
					$message .= "\n  " . $id . ': ' . $field_message;
				}
			}
			\WP_CLI::error( $message );
		}

		return $result;
	}

	/**
	 * Print items.
	 *
	 * @param string  $format Format.
	 * @param array[] $items  Items.
	 * @param array   $fields Fields.
	 * @return void
	 */
	protected static function out( $format, array $items, array $fields ) {

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		\WP_CLI\Utils\format_items( $format, $items, $fields );
	}

	/**
	 * Print the ignored list of a write.
	 *
	 * @param array $ignored `[{ id, reason, detail? }]`.
	 * @return void
	 */
	protected static function warn_ignored( array $ignored ) {
		foreach ( $ignored as $item ) {
			if ( ! empty( $item['kept'] ) ) {
				\WP_CLI::log( sprintf( 'Kept %s (%s): stored, applies when the licence is active.', $item['id'], $item['reason'] ) );
				continue;
			}
			\WP_CLI::warning( sprintf( 'Ignored %s (%s)%s', $item['id'], $item['reason'], isset( $item['detail'] ) ? ': ' . $item['detail'] : '' ) );
		}
	}

	// ----- Commands. -----

	/**
	 * `wp xt list`.
	 *
	 * @param array $args  Args.
	 * @param array $assoc Assoc args.
	 * @return void
	 */
	public static function list_plugins( $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI signature.

		$format  = self::check( Args::format( $assoc ) );
		$payload = ( new Dashboard() )->payload();
		$fw      = $payload['framework'];

		if ( 'table' === $format ) {
			\WP_CLI::line( sprintf( 'XT Framework %s running from %s (%s)', $fw['version'], $fw['path'], '' !== $fw['plugin'] ? $fw['plugin'] : 'unknown plugin' ) );
		}

		self::out( $format, Args::list_rows( $payload ), array( 'slug', 'name', 'version', 'framework', 'v3', 'tier', 'licence', 'update', 'runs_fw' ) );
	}

	/**
	 * `wp xt events rollup`.
	 *
	 * @return void
	 */
	public static function rollup() {
		$result = Framework::run_rollup();
		\WP_CLI::success( sprintf( 'Rolled up %d day(s), deleted %d expired raw event(s).', count( $result['days'] ), $result['deleted'] ) );
	}

	/**
	 * `settings get [<id>]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_get( $slug, $args, $assoc ) {

		$store  = self::services( $slug )->store();
		$format = self::check( Args::format( $assoc ) );

		if ( ! empty( $args[0] ) ) {
			if ( ! $store->schema()->has_field( $args[0] ) ) {
				\WP_CLI::error( sprintf( 'Unknown setting "%s".', $args[0] ) );
			}
			if ( $store->schema()->is_secret( $args[0] ) ) {
				// Never printed: only whether it is set (and its last four characters).
				$states = $store->secret_states();
				\WP_CLI::line( (string) wp_json_encode( isset( $states[ $args[0] ] ) ? $states[ $args[0] ] : array( 'set' => false ), JSON_UNESCAPED_SLASHES ) );
				return;
			}
			$value = $store->value( $args[0] );
			\WP_CLI::line( is_scalar( $value ) && 'json' !== $format ? Args::cell( $value ) : (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		$rows = Args::settings_rows( $store->values(), $store->defaults(), $store->changed(), in_array( $format, array( 'json', 'yaml' ), true ) );

		self::out( $format, $rows, array( 'id', 'value', 'default', 'changed' ) );
	}

	/**
	 * `settings set <id> <value>`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_set( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.

		$store  = self::services( $slug )->store();
		$field  = $store->schema()->field( $args[0] );
		$result = $store->save( array( $args[0] => Args::value_for_field( $field, $args[1] ) ), 'cli' );

		if ( $store->failed() ) {
			self::check( $store->failed() );
		}

		if ( $result['errors'] ) {
			self::check( \XTFW\Settings\Store::invalid_error( $result['errors'] ) );
		}

		self::warn_ignored( $result['ignored'] );

		if ( $result['ignored'] ) {
			\WP_CLI::halt( 1 );
		}

		\WP_CLI::success( $result['saved'] ? sprintf( 'Saved %s.', implode( ', ', $result['saved'] ) ) : 'No change.' );
	}

	/**
	 * `settings export`: prints the JSON.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_export( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found, Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.

		$json = (string) wp_json_encode( self::services( $slug )->transfer()->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		// Printed only (redirect the output to save it): the framework never writes files outside the uploads folder.
		\WP_CLI::line( $json );
	}

	/**
	 * Print an import or restore result.
	 *
	 * @param array $result `{ changes, ignored, applied }`.
	 * @param bool  $dry_run Dry run.
	 * @return void
	 */
	protected static function print_transfer( array $result, $dry_run ) {

		$rows = array();
		foreach ( $result['changes'] as $change ) {
			$rows[] = array(
				'id'   => $change['id'],
				'from' => Args::cell( $change['from'] ),
				'to'   => Args::cell( $change['to'] ),
			);
		}

		if ( $rows ) {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'from', 'to' ) );
		}

		self::warn_ignored( $result['ignored'] );

		if ( $dry_run ) {
			\WP_CLI::success( sprintf( 'Dry run: %d change(s), nothing written.', count( $rows ) ) );
		} else {
			\WP_CLI::success( sprintf( '%d change(s) applied.', count( $rows ) ) );
		}
	}

	/**
	 * `settings import <file> [--dry-run] [--keep-locked]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_import( $slug, $args, $assoc ) {

		$data    = self::check( Args::read_json( $args[0] ) );
		$dry_run = Args::flag( $assoc, 'dry-run' );
		$result  = self::check( self::services( $slug )->transfer()->import( $data, $dry_run, array( 'keep_locked' => Args::flag( $assoc, 'keep-locked' ) ) ) );

		self::print_transfer( $result, $dry_run );
	}

	/**
	 * `settings reset [--section=] [--field=] [--yes]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_reset( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI signature.

		$services = self::services( $slug );
		$ids      = self::check( Args::reset_ids( $services->schema(), $assoc ) );

		if ( ! isset( $assoc['section'] ) && ! isset( $assoc['field'] ) ) {
			\WP_CLI::confirm( sprintf( 'Reset every %s setting to its default?', $services->plugin()->name() ), $assoc );
		}

		$reset = $services->store()->reset( $ids, 'reset' );
		if ( $services->store()->failed() ) {
			self::check( $services->store()->failed() );
		}

		\WP_CLI::success( $reset ? sprintf( 'Reset %s.', implode( ', ', $reset ) ) : 'Nothing to reset.' );
	}

	/**
	 * `settings history`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_history( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI signature.

		$format  = self::check( Args::format( $assoc ) );
		$history = self::services( $slug )->store()->history();
		$items   = $history ? $history->items() : array();

		foreach ( $items as $i => $item ) {
			$items[ $i ]['time'] = gmdate( 'Y-m-d H:i:s', $item['time'] );
		}

		self::out( $format, $items, array( 'id', 'time', 'user', 'source', 'changes' ) );
	}

	/**
	 * `settings restore <id> [--dry-run]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function settings_restore( $slug, $args, $assoc ) {

		$dry_run = Args::flag( $assoc, 'dry-run' );
		$result  = self::check( self::services( $slug )->transfer()->restore( (string) $args[0], $dry_run ) );

		self::print_transfer( $result, $dry_run );
	}

	/**
	 * `modules list|enable <id>|disable <id>`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function modules( $slug, $args, $assoc ) {

		$services = self::services( $slug );
		$registry = $services->modules();
		$action   = $args[0];

		if ( 'list' === $action ) {
			$format = self::check( Args::format( $assoc ) );
			$states = $registry->states();
			$rows   = array();
			foreach ( $services->schema()->modules() as $id => $module ) {
				$rows[] = array(
					'id'    => $id,
					'title' => $module['title'],
					'tier'  => $module['tier'],
					'core'  => $module['locked'] ? 'yes' : 'no',
					'on'    => ! empty( $states[ $id ] ) ? 'yes' : 'no',
				);
			}
			self::out( $format, $rows, array( 'id', 'title', 'tier', 'core', 'on' ) );
			return;
		}

		if ( ! in_array( $action, array( 'enable', 'disable' ), true ) || empty( $args[1] ) ) {
			\WP_CLI::error( 'Use: modules list | modules enable <id> | modules disable <id>.' );
		}

		$result = $registry->set( array( $args[1] => 'enable' === $action ) );

		if ( isset( $result['error'] ) ) {
			self::check( $result['error'] );
		}

		if ( $result['ignored'] ) {
			self::warn_ignored( $result['ignored'] );
			\WP_CLI::halt( 1 );
		}

		\WP_CLI::success( sprintf( 'Module %s is %s.', $args[1], ! empty( $result['states'][ $args[1] ] ) ? 'on' : 'off' ) );
	}

	/**
	 * `reports <id> [--from] [--to] [--format]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function reports( $slug, $args, $assoc ) {

		$format = self::check( Args::format( $assoc, array( 'table', 'csv', 'json' ) ) );
		$data   = self::check( self::services( $slug )->reports()->run( $args[0], isset( $assoc['from'] ) ? $assoc['from'] : null, isset( $assoc['to'] ) ? $assoc['to'] : null ) );

		if ( 'json' === $format ) {
			\WP_CLI::line( (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
			return;
		}

		if ( 'csv' === $format ) {
			\WP_CLI::out( Reports::to_csv( $data ) );
			return;
		}

		$rows   = Reports::csv_rows( $data );
		$header = array_shift( $rows );
		$items  = array();

		foreach ( $rows as $row ) {
			$items[] = array_combine( $header, array_map( array( Args::class, 'cell' ), $row ) );
		}

		\WP_CLI::line( sprintf( '%s (%s to %s)', $data['title'], $data['from'], $data['to'] ) );
		\WP_CLI\Utils\format_items( 'table', $items, $header );
	}

	/**
	 * `wpml-config [--existing=<path>]`: prints the XML (it never writes files; redirect the output).
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function wpml_config( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.

		$existing = '';

		if ( ! empty( $assoc['existing'] ) ) {
			$path = (string) $assoc['existing'];
			if ( ! is_readable( $path ) ) {
				\WP_CLI::error( sprintf( 'Cannot read %s.', $path ) );
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file the user named.
			$existing = (string) file_get_contents( $path );
		}

		\WP_CLI::out( self::services( $slug )->wpml_config()->xml( $existing ) );
	}

	/**
	 * `strings [--register] [--format]`.
	 *
	 * @param string $slug  Plugin.
	 * @param array  $args  Args.
	 * @param array  $assoc Assoc args.
	 * @return void
	 */
	public static function strings( $slug, $args, $assoc ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- WP-CLI signature.

		$i18n    = self::services( $slug )->i18n();
		$format  = self::check( Args::format( $assoc ) );
		$strings = $i18n->strings();
		$items   = array();

		foreach ( $strings as $name => $string ) {
			$items[] = array(
				'name'  => $name,
				'value' => $string['value'],
				'label' => $string['label'],
			);
		}

		if ( ! empty( $assoc['register'] ) ) {
			if ( ! $i18n->enabled() ) {
				\WP_CLI::error( 'Neither WPML String Translation nor Polylang is active (or the schema uses i18n mode "config").' );
			}
			if ( ! \XTFW\I18n\Translator::receiving() ) {
				\WP_CLI::error( 'WPML is active without WPML String Translation, so nothing can receive these strings. Activate String Translation (they are then registered on the next wp-admin visit), or Polylang.' );
			}
			\WP_CLI::success( sprintf( 'Registered %d string(s) in "%s".', $i18n->register( $strings ), $i18n->context() ) );
			return;
		}

		self::out( $format, $items, array( 'name', 'value', 'label' ) );
	}
}
