<?php
/**
 * Block registration for Framework 3 plugins.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Blocks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers every block of a built blocks folder:
 *
 *     XTFW\Blocks\Registry::register_dir( __DIR__ . '/build/blocks' );
 *
 * Each `<dir>/<block>/block.json` (and `<dir>/block.json` itself) is registered with
 * register_block_type(). When the folder has a `blocks-manifest.php` (wp-scripts
 * `--blocks-manifest`) and WordPress 6.8+ is running, the blocks are registered from the manifest
 * in one call, without reading each block.json.
 *
 * Called before `init`, registration waits for `init`; called later, it runs at once.
 */
class Registry {

	/**
	 * Register the blocks of a folder.
	 *
	 * @param string $dir Blocks folder.
	 * @return string[] Names of the registered blocks (empty when registration waits for init).
	 */
	public static function register_dir( $dir ) {

		$dir = rtrim( (string) $dir, '/\\' );

		if ( ! did_action( 'init' ) && ! doing_action( 'init' ) ) {
			add_action(
				'init',
				function () use ( $dir ) {
					Registry::register_dir( $dir );
				}
			);
			return array();
		}

		if ( ! is_dir( $dir ) ) {
			return array();
		}

		$manifest = $dir . '/blocks-manifest.php';

		if ( file_exists( $manifest ) && function_exists( 'wp_register_block_types_from_metadata_collection' ) ) {
			wp_register_block_types_from_metadata_collection( $dir, $manifest );
			$data = include $manifest;
			return self::names( is_array( $data ) ? $data : array() );
		}

		$names = array();

		foreach ( self::block_dirs( $dir ) as $block_dir ) {
			$type = register_block_type( $block_dir );
			if ( $type && is_object( $type ) && isset( $type->name ) ) {
				$names[] = $type->name;
			}
		}

		return $names;
	}

	/**
	 * Folders that hold a block.json (the folder itself and its direct subfolders), sorted.
	 *
	 * @param string $dir Blocks folder.
	 * @return string[]
	 */
	public static function block_dirs( $dir ) {

		$dir   = rtrim( (string) $dir, '/\\' );
		$files = glob( $dir . '/*/block.json' );
		$files = is_array( $files ) ? $files : array();

		if ( file_exists( $dir . '/block.json' ) ) {
			array_unshift( $files, $dir . '/block.json' );
		}

		$dirs = array_map( 'dirname', $files );
		sort( $dirs );

		return array_values( array_unique( $dirs ) );
	}

	/**
	 * Block names from a manifest (folder => block.json data).
	 *
	 * @param array $manifest Manifest.
	 * @return string[]
	 */
	protected static function names( array $manifest ) {

		$names = array();

		foreach ( $manifest as $metadata ) {
			if ( is_array( $metadata ) && ! empty( $metadata['name'] ) ) {
				$names[] = (string) $metadata['name'];
			}
		}

		return $names;
	}
}
