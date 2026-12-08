<?php
/**
 * Lazy loading of the 2.x customizer, settings and admin-tabs classes.
 *
 * Those classes used to be required on every request by require.php. They now load the first time
 * they are used, by their current or their pre-2.5.19 name (XT_Framework_*), so static calls such as
 * XT_Framework_Customizer_Helpers::repeater_fields_string_to_array() keep working. Each file declares
 * its legacy alias at its end, so autoloading either name declares both. Files did not move: plugins
 * build paths from XTFW_DIR_CUSTOMIZER, XTFW_DIR_SETTINGS and XTFW_DIR_ADMIN_TABS.
 *
 * @package XTFW_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'xtfw_legacy_class_map' ) ) {

	/**
	 * Legacy class name (lower case) => file.
	 *
	 * @return array<string,string>
	 */
	function xtfw_legacy_class_map() {

		static $map = null;

		if ( null === $map ) {

			$files = array(
				XTFW_DIR_CUSTOMIZER . '/class-customizer.php' => array( 'XTFW_Customizer', 'XT_Framework_Customizer' ),
				XTFW_DIR_CUSTOMIZER . '/class-customizer-helpers.php' => array( 'XTFW_Customizer_Helpers', 'XT_Framework_Customizer_Helpers' ),
				XTFW_DIR_CUSTOMIZER . '/class-customizer-options.php' => array( 'XTFW_Customizer_Options', 'XT_Framework_Customizer_Options' ),
				XTFW_DIR_CUSTOMIZER . '/class-customizer-controls.php' => array( 'XTFW_Customizer_Controls', 'XT_Framework_Customizer_Controls' ),
				XTFW_DIR_SETTINGS . '/class-settings.php' => array( 'XTFW_Settings', 'XT_Framework_Settings' ),
				XTFW_DIR_ADMIN_TABS . '/class-admin-tabs.php' => array( 'XTFW_Admin_Tabs', 'XT_Framework_Admin_Tabs' ),
				XTFW_DIR_ADMIN_TABS . '/class-framework-tabs.php' => array( 'XTFW_Framework_Tabs', 'XT_Framework_Framework_Tabs' ),
				XTFW_DIR_ADMIN_TABS . '/class-plugin-tabs.php' => array( 'XTFW_Plugin_Tabs', 'XT_Framework_Plugin_Tabs' ),
			);

			$map = array();

			foreach ( $files as $file => $classes ) {
				foreach ( $classes as $class_name ) {
					$map[ strtolower( $class_name ) ] = $file;
				}
			}
		}

		return $map;
	}
}

if ( ! function_exists( 'xtfw_legacy_autoload' ) ) {

	/**
	 * Load a legacy class file.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	function xtfw_legacy_autoload( $class_name ) {

		static $loading = array();

		$key = strtolower( $class_name );
		$map = xtfw_legacy_class_map();

		// The class files check class_exists() with autoloading on; don't re-enter for the same class.
		if ( ! isset( $map[ $key ] ) || isset( $loading[ $key ] ) ) {
			return;
		}

		$loading[ $key ] = true;

		require_once $map[ $key ];

		unset( $loading[ $key ] );
	}

	spl_autoload_register( 'xtfw_legacy_autoload' );
}
