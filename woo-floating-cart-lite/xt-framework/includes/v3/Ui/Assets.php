<?php
/**
 * Storefront modules shared by XT plugins (3.0.0.45): product form contract and gallery swap.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Ui;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the shared storefront scripts. Nothing loads until a plugin asks for it:
 *
 * - `xtfw-product-form` (`xtfw.productForm`: validate, total, state; see product-form.js);
 * - `xtfw-product-gallery` (`xtfw.gallery`: show, restore; see product-gallery.js);
 * - `xtfw-sheet` (3.0.0.49, script and style; `xtfw.sheet`: open, close; see sheet.js and Sheet::html());
 * - `xtfw-chips` (3.0.0.49, script and style; `xtfw.chips`: values, set; see chips.js).
 *
 * All are tiny, dependency-free, footer and deferred.
 */
class Assets {

	const FORM    = 'xtfw-product-form';
	const GALLERY = 'xtfw-product-gallery';
	const SHEET   = 'xtfw-sheet';
	const CHIPS   = 'xtfw-chips';

	/**
	 * URL of a file under includes/modules/.
	 *
	 * @param string $path Relative path.
	 * @return string URL.
	 */
	public static function url( $path ) {

		$dir = defined( 'XTFW_DIR_MODULES' ) ? XTFW_DIR_MODULES : XTFW_DIR . '/includes/modules';

		return xtfw_dir_url( $dir ) . '/' . ltrim( $path, '/' );
	}

	/**
	 * Script file name with the min suffix.
	 *
	 * @param string $name Base path without .js.
	 * @return string Path.
	 */
	protected static function js( $name ) {
		$suffix = defined( 'XTFW_SCRIPT_SUFFIX' ) ? XTFW_SCRIPT_SUFFIX : '';
		return $name . $suffix . '.js';
	}

	/**
	 * Register both scripts (safe to call more than once).
	 *
	 * @return void
	 */
	public static function register() {

		$args = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);

		if ( ! wp_script_is( self::FORM, 'registered' ) ) {
			wp_register_script( self::FORM, self::url( self::js( 'product-form/product-form' ) ), array(), XTFW_VERSION, $args );
		}

		if ( ! wp_script_is( self::GALLERY, 'registered' ) ) {
			wp_register_script( self::GALLERY, self::url( self::js( 'product-gallery/product-gallery' ) ), array(), XTFW_VERSION, $args );
		}
	}

	/**
	 * Load the product form contract.
	 *
	 * @return void
	 */
	public static function enqueue_form() {
		self::register();
		wp_enqueue_script( self::FORM );
	}

	/**
	 * Load the gallery swap, with the animation of the effective swatch profile, so variation and
	 * add-on picks swap the same way.
	 *
	 * @param array|null $profile Swatch profile; null = Swatch::profile().
	 * @return void
	 */
	public static function enqueue_gallery( $profile = null ) {

		self::register();

		$profile = is_array( $profile ) ? Swatch::normalize( $profile ) : Swatch::profile();

		static $configured = false;
		if ( ! $configured ) {
			$configured = true;
			wp_add_inline_script(
				self::GALLERY,
				'window.XTFW_GALLERY=' . wp_json_encode(
					array(
						'animation' => $profile['swap_animation'],
						'duration'  => $profile['swap_duration'],
					)
				) . ';',
				'before'
			);
		}

		wp_enqueue_script( self::GALLERY );
	}

	/**
	 * Load the storefront sheet: a bottom sheet on phones, a side panel or a window on larger screens.
	 *
	 * @since 3.0.0.49
	 * @return void
	 */
	public static function enqueue_sheet() {
		self::enqueue_part( self::SHEET, 'sheet/sheet' );
	}

	/**
	 * Load the filter chips.
	 *
	 * @since 3.0.0.49
	 * @return void
	 */
	public static function enqueue_chips() {
		self::enqueue_part( self::CHIPS, 'chips/chips' );
	}

	/**
	 * Load a script and the style of the same name.
	 *
	 * @param string $handle Handle of both.
	 * @param string $file   Path under includes/modules, without the extension.
	 * @return void
	 */
	protected static function enqueue_part( $handle, $file ) {

		if ( ! wp_script_is( $handle, 'registered' ) ) {

			$css = $file . ( defined( 'XTFW_SCRIPT_SUFFIX' ) ? XTFW_SCRIPT_SUFFIX : '' ) . '.css';
			$dir = defined( 'XTFW_DIR_MODULES' ) ? XTFW_DIR_MODULES : XTFW_DIR . '/includes/modules';

			wp_register_script(
				$handle,
				self::url( self::js( $file ) ),
				array(),
				XTFW_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			wp_register_style( $handle, self::url( $css ), array(), XTFW_VERSION );
			// Small enough for WordPress to print in the page instead of asking for a file.
			wp_style_add_data( $handle, 'path', $dir . '/' . $css );
		}

		wp_enqueue_script( $handle );
		wp_enqueue_style( $handle );
	}
}
