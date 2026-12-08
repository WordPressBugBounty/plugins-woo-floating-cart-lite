<?php
/**
 * WP-CLI argument handling (pure functions).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Cli;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Parsing and formatting shared by the `wp xt` commands, kept free of WP-CLI so it can be tested.
 */
class Args {

	const FORMATS = array( 'table', 'json', 'csv', 'yaml' );

	/**
	 * A value typed on the command line: JSON when it parses (`true`, `12`, `"x"`, `{"a":1}`,
	 * `[1,2]`, `null`), else the string as typed.
	 *
	 * @param string $raw Raw value.
	 * @return mixed
	 */
	public static function parse_value( $raw ) {

		$raw = (string) $raw;

		if ( 'null' === trim( $raw ) ) {
			return null;
		}

		$decoded = json_decode( $raw, true );

		return null === $decoded || JSON_ERROR_NONE !== json_last_error() ? $raw : $decoded;
	}

	/**
	 * A command-line value typed for its field: choice and text fields keep the string as typed, so an
	 * option key like "2" stays "2" (JSON parsing would turn it into a number and fail validation).
	 * Multiple-choice fields take a JSON list or a comma-separated list of strings. Everything else
	 * goes through parse_value().
	 *
	 * @param array|null $field Field definition (null when unknown).
	 * @param string     $raw   Raw value.
	 * @return mixed
	 */
	public static function value_for_field( $field, $raw ) {

		$strings = array( 'text', 'textarea', 'code', 'email', 'url', 'select', 'radio', 'choice-cards', 'icon', 'color' );

		// A secret keeps the text as typed; `{"clear":true}` removes it.
		if ( is_array( $field ) && ! empty( $field['secret'] ) ) {
			$clear = json_decode( (string) $raw, true );
			return is_array( $clear ) && array_key_exists( 'clear', $clear ) ? $clear : (string) $raw;
		}

		if ( ! is_array( $field ) || empty( $field['type'] ) || ! in_array( $field['type'], $strings, true ) ) {
			return self::parse_value( $raw );
		}

		$raw = (string) $raw;

		// Per-device values given as a JSON object keep each device value as a string.
		if ( ! empty( $field['responsive'] ) && '{' === substr( ltrim( $raw ), 0, 1 ) ) {
			$devices = json_decode( $raw, true );
			if ( is_array( $devices ) ) {
				return array_map(
					function ( $value ) {
						return is_scalar( $value ) ? (string) $value : $value;
					},
					$devices
				);
			}
		}

		if ( ! empty( $field['multiple'] ) ) {
			$list = json_decode( $raw, true );
			$list = is_array( $list ) ? $list : explode( ',', $raw );
			return array_values( array_map( 'strval', array_map( 'trim', $list ) ) );
		}

		return $raw;
	}

	/**
	 * A flag: present, `--flag=true|1|yes`; `--no-flag` and `--flag=false|0|no` are false.
	 *
	 * @param array  $assoc   Associative args.
	 * @param string $name    Flag.
	 * @param bool   $fallback Default.
	 * @return bool
	 */
	public static function flag( array $assoc, $name, $fallback = false ) {

		if ( ! array_key_exists( $name, $assoc ) ) {
			return (bool) $fallback;
		}

		$value = $assoc[ $name ];

		if ( is_bool( $value ) ) {
			return $value;
		}

		return ! in_array( strtolower( (string) $value ), array( '', '0', 'false', 'no', 'off' ), true );
	}

	/**
	 * Output format.
	 *
	 * @param array    $assoc   Associative args.
	 * @param string[] $allowed Allowed formats.
	 * @param string   $fallback Default.
	 * @return string|\WP_Error
	 */
	public static function format( array $assoc, array $allowed = self::FORMATS, $fallback = 'table' ) {

		$format = isset( $assoc['format'] ) ? strtolower( (string) $assoc['format'] ) : $fallback;

		if ( ! in_array( $format, $allowed, true ) ) {
			/* translators: 1: format, 2: allowed formats. */
			return new \WP_Error( 'xtfw_cli_format', sprintf( __( 'Unknown format "%1$s". Use one of: %2$s.', 'xt-framework' ), $format, implode( ', ', $allowed ) ) );
		}

		return $format;
	}

	/**
	 * A value for a table cell.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function cell( $value ) {

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( null === $value ) {
			return 'null';
		}

		if ( is_scalar( $value ) ) {
			return (string) $value;
		}

		return (string) wp_json_encode( $value );
	}

	/**
	 * Rows of `settings get`: id, value, default, changed.
	 *
	 * @param array    $values   Values by id.
	 * @param array    $defaults Defaults by id.
	 * @param string[] $changed  Changed ids.
	 * @param bool     $raw      Keep values as they are (json/yaml output).
	 * @return array[]
	 */
	public static function settings_rows( array $values, array $defaults, array $changed, $raw = false ) {

		$rows = array();

		foreach ( $values as $id => $value ) {
			$default = array_key_exists( $id, $defaults ) ? $defaults[ $id ] : null;
			$rows[]  = array(
				'id'      => (string) $id,
				'value'   => $raw ? $value : self::cell( $value ),
				'default' => $raw ? $default : self::cell( $default ),
				'changed' => in_array( $id, $changed, true ) ? 'yes' : 'no',
			);
		}

		return $rows;
	}

	/**
	 * Rows of `wp xt list` from the dashboard payload.
	 *
	 * @param array $payload Dashboard payload (framework, plugins).
	 * @return array[]
	 */
	public static function list_rows( array $payload ) {

		$running = isset( $payload['framework']['plugin'] ) ? (string) $payload['framework']['plugin'] : '';
		$rows    = array();

		foreach ( $payload['plugins'] as $plugin ) {
			$rows[] = array(
				'slug'      => $plugin['slug'],
				'name'      => $plugin['name'],
				'version'   => $plugin['version'],
				'framework' => $plugin['framework_version'],
				'v3'        => $plugin['v3'] ? 'yes' : 'no',
				'tier'      => $plugin['tier'],
				'licence'   => $plugin['licence']['state'],
				'update'    => $plugin['update'] ? $plugin['update']['version'] : '',
				'runs_fw'   => '' !== $running && isset( $plugin['basename'] ) && $plugin['basename'] === $running ? 'yes' : 'no',
			);
		}

		return $rows;
	}

	/**
	 * Read a JSON file.
	 *
	 * @param string $path Path, or `-` for STDIN.
	 * @return array|\WP_Error
	 */
	public static function read_json( $path ) {

		if ( '-' === $path ) {
			$contents = stream_get_contents( STDIN ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- CLI input.
		} elseif ( is_readable( $path ) ) {
			$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		} else {
			/* translators: %s: file path. */
			return new \WP_Error( 'xtfw_cli_file', sprintf( __( 'Cannot read %s.', 'xt-framework' ), $path ) );
		}

		$data = json_decode( (string) $contents, true );

		if ( ! is_array( $data ) ) {
			/* translators: %s: file path. */
			return new \WP_Error( 'xtfw_cli_json', sprintf( __( '%s is not a JSON object.', 'xt-framework' ), $path ) );
		}

		return $data;
	}

	/**
	 * Field ids `settings reset` resets.
	 *
	 * @param \XTFW\Settings\Schema $schema Schema.
	 * @param array                 $assoc  Associative args (section, field).
	 * @return string[]|\WP_Error
	 */
	public static function reset_ids( $schema, array $assoc ) {

		if ( isset( $assoc['section'] ) ) {
			if ( ! is_string( $assoc['section'] ) || ! $schema->section( $assoc['section'] ) ) {
				return new \WP_Error( 'xtfw_unknown_section', __( 'Unknown section.', 'xt-framework' ) );
			}
			return $schema->section_field_ids( $assoc['section'] );
		}

		if ( isset( $assoc['field'] ) ) {
			$ids = array_filter( array_map( 'trim', explode( ',', (string) $assoc['field'] ) ) );
			foreach ( $ids as $id ) {
				if ( ! $schema->has_field( $id ) ) {
					/* translators: %s: field id. */
					return new \WP_Error( 'xtfw_unknown_field', sprintf( __( 'Unknown setting "%s".', 'xt-framework' ), $id ) );
				}
			}
			return array_values( $ids );
		}

		return array_keys( $schema->writable_fields() );
	}
}
