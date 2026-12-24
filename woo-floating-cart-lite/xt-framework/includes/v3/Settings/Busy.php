<?php
/**
 * Somebody else kept an option too long.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown by Option_Lock when the lock of an option stays taken. Nothing was written. The Store and
 * the module registry catch it, so callers never see it: they get an error to show instead.
 */
class Busy extends \RuntimeException {

	/**
	 * The error to show.
	 *
	 * @return \WP_Error
	 */
	public static function error() {
		return new \WP_Error( 'xtfw_busy', __( 'Somebody else is saving at this moment. Please try again.', 'xt-framework' ), array( 'status' => 409 ) );
	}
}
