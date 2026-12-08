<?php
/**
 * PSR-4 autoloader for the Framework 3 code (namespace XTFW\ mapped to includes/v3/).
 *
 * The framework ships its own loader instead of Composer's, so two plugins can never pull
 * conflicting vendor trees. Only the running (newest) framework copy registers it.
 *
 * @package XTFW_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'xtfw_v3_autoload' ) ) {

	/**
	 * Load an XTFW\ class from includes/v3/.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	function xtfw_v3_autoload( $class_name ) {

		if ( 0 !== strpos( $class_name, 'XTFW\\' ) ) {
			return;
		}

		$relative = substr( $class_name, 5 );

		// Class names are letters, digits and underscores; refuse anything else (no path tricks).
		if ( ! preg_match( '/^[A-Za-z0-9_\\\\]+$/', $relative ) ) {
			return;
		}

		$file = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	spl_autoload_register( 'xtfw_v3_autoload' );
}
