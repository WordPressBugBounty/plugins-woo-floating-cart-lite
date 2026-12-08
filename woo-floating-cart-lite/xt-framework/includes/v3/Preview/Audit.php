<?php
/**
 * Live preview audit: every setting says how the preview shows it.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Preview;

use XTFW\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The live preview contract (docs/framework-3-api.md §5.4), checked against a plugin's schema and
 * its compiled CSS:
 *
 * - an appearance field (colour) declares one custom property (`css`);
 * - a `css` field's property is consumed by the plugin's CSS (`var(--name`);
 * - every other field on a visual section has a preview mode (`refresh` with a part, or `reload`,
 *   or `attr`), and a `refresh` part exists.
 *
 * Run per plugin with `wp eval-file xt-framework/includes/v3/Preview/audit-run.php <slug>` (the plugins' tests do),
 * or call check() from a test.
 */
class Audit {

	/**
	 * Field types that are appearance and must preview through a custom property.
	 */
	const APPEARANCE_TYPES = array( 'color' );

	/**
	 * Problems found, one sentence each.
	 *
	 * @param Schema $schema Schema.
	 * @param string $css    The plugin's compiled CSS (every stylesheet it ships, concatenated).
	 * @return string[]
	 */
	public static function check( Schema $schema, $css ) {

		$problems = array();
		$sections = $schema->sections();
		$preview  = $schema->preview();
		$parts    = array();

		foreach ( $preview['parts'] as $part ) {
			$parts[ $part['id'] ] = $part;
		}

		foreach ( $schema->fields() as $id => $field ) {

			if ( empty( $field['writable'] ) ) {
				continue;
			}

			$section = isset( $sections[ $field['section'] ] ) ? $sections[ $field['section'] ] : array();

			// Only sections shown on the storefront (`visual`) have a preview.
			if ( empty( $section['visual'] ) ) {
				continue;
			}

			$mode = isset( $field['preview']['mode'] ) ? (string) $field['preview']['mode'] : '';

			if ( ! empty( $field['css'] ) ) {
				$var = $field['css']['var'];
				if ( ! preg_match( '/var\(\s*' . preg_quote( $var, '/' ) . '\s*[,)]/', (string) $css ) ) {
					$problems[] = sprintf( '%s: %s is not used by the plugin CSS', $id, $var );
				}
				// Rules printed only while the value is set (Customizer outputs) need a part to re-render.
				$css_part = isset( $field['css']['part'] ) ? (string) $field['css']['part'] : '';
				if ( ! empty( $field['css']['customizer'] ) && '' === $css_part ) {
					$problems[] = sprintf( '%s: customizer css names no part to re-render when the value turns set or empty', $id );
				} elseif ( '' !== $css_part && ( ! isset( $parts[ $css_part ] ) || ( '' === (string) $parts[ $css_part ]['selector'] && empty( $parts[ $css_part ]['refresh'] ) ) ) ) {
					$problems[] = sprintf( '%s: css part "%s" cannot re-render', $id, $css_part );
				}
				continue;
			}

			if ( in_array( $field['type'], self::APPEARANCE_TYPES, true ) && empty( $field['preview']['css_exempt'] ) ) {
				$problems[] = sprintf( '%s: appearance field without a css var', $id );
				continue;
			}

			if ( '' === $mode ) {
				$problems[] = sprintf( '%s: no css var and no preview mode', $id );
				continue;
			}

			if ( 'refresh' === $mode ) {
				$part = isset( $field['preview']['part'] ) ? (string) $field['preview']['part'] : '';
				if ( '' === $part || ! isset( $parts[ $part ] ) ) {
					$problems[] = sprintf( '%s: refresh names no known part', $id );
				} elseif ( '' === (string) $parts[ $part ]['selector'] && empty( $parts[ $part ]['refresh'] ) ) {
					$problems[] = sprintf( '%s: part "%s" has neither a selector nor a refresh action', $id, $part );
				}
				// `also`: more parts refreshed with it.
				foreach ( isset( $field['preview']['also'] ) ? (array) $field['preview']['also'] : array() as $also ) {
					if ( ! isset( $parts[ (string) $also ] ) || ( '' === (string) $parts[ (string) $also ]['selector'] && empty( $parts[ (string) $also ]['refresh'] ) ) ) {
						$problems[] = sprintf( '%s: also names part "%s" that cannot re-render', $id, $also );
					}
				}
			}
		}

		return $problems;
	}

	/**
	 * Counts by preview mode (for reports): css, attr, refresh, reload, none.
	 *
	 * @param Schema $schema Schema.
	 * @return array<string,int>
	 */
	public static function modes( Schema $schema ) {

		$out = array(
			'css'     => 0,
			'attr'    => 0,
			'refresh' => 0,
			'reload'  => 0,
			'none'    => 0,
		);

		foreach ( $schema->fields() as $field ) {
			if ( empty( $field['writable'] ) ) {
				continue;
			}
			$mode = ! empty( $field['css'] ) ? 'css' : ( isset( $field['preview']['mode'] ) ? (string) $field['preview']['mode'] : 'none' );
			++$out[ isset( $out[ $mode ] ) ? $mode : 'none' ];
		}

		return $out;
	}

	/**
	 * The compiled CSS a plugin ships: every .css under its folder, plus built scripts (`build/`),
	 * except the framework copy, dependencies, tests and release folders.
	 *
	 * @param string $dir Plugin folder.
	 * @return string
	 */
	public static function plugin_css( $dir ) {

		$css = '';
		$dir = rtrim( (string) $dir, '/' );

		if ( ! is_dir( $dir ) ) {
			return $css;
		}

		$it = new \RecursiveIteratorIterator(
			new \RecursiveCallbackFilterIterator(
				new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ),
				function ( $file ) {
					return ! in_array( $file->getFilename(), array( 'xt-framework', 'node_modules', 'vendor', 'tests', 'deploy', '.git' ), true );
				}
			)
		);

		foreach ( $it as $file ) {
			$ext = strtolower( $file->getExtension() );
			// Built scripts too: styles a bundle injects itself (a shadow root's stylesheet).
			if ( 'css' === $ext || ( 'js' === $ext && false !== strpos( $file->getPathname(), '/build/' ) ) ) {
				$css .= (string) file_get_contents( $file->getPathname() ) . "\n"; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin files.
			}
		}

		return $css;
	}
}
