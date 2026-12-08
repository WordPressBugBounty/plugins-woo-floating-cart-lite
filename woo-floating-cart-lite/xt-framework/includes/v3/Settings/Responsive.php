<?php
/**
 * Responsive values.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A responsive field stores `{ desktop, tablet, phone }`; a missing device inherits the next larger one.
 */
class Responsive {

	const DEVICES = array( 'desktop', 'tablet', 'phone' );

	/**
	 * Breakpoints (max-width, px) used by the CSS compiler and the admin app.
	 */
	const BREAKPOINTS = array(
		'tablet' => 1024,
		'phone'  => 600,
	);

	/**
	 * Is the device name valid.
	 *
	 * @param mixed $device Device.
	 * @return bool
	 */
	public static function is_device( $device ) {
		return in_array( $device, self::DEVICES, true );
	}

	/**
	 * Is this a device map (has at least one device key and nothing else).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_map( $value ) {

		if ( ! is_array( $value ) || array() === $value ) {
			return false;
		}

		return ! array_diff( array_keys( $value ), self::DEVICES );
	}

	/**
	 * Fill every device, inheriting from the next larger one.
	 *
	 * A scalar (or non-map) value applies to all devices. When desktop itself is missing, it takes
	 * $fallback's desktop (the default).
	 *
	 * @param mixed      $value    Value or partial device map.
	 * @param array|null $fallback Complete device map used for missing desktop.
	 * @return array{desktop:mixed,tablet:mixed,phone:mixed}
	 */
	public static function expand( $value, $fallback = null ) {

		if ( ! self::is_map( $value ) ) {
			return array(
				'desktop' => $value,
				'tablet'  => $value,
				'phone'   => $value,
			);
		}

		$out = array();

		if ( array_key_exists( 'desktop', $value ) ) {
			$out['desktop'] = $value['desktop'];
		} else {
			$out['desktop'] = is_array( $fallback ) && array_key_exists( 'desktop', $fallback ) ? $fallback['desktop'] : null;
		}

		$out['tablet'] = array_key_exists( 'tablet', $value ) ? $value['tablet'] : $out['desktop'];
		$out['phone']  = array_key_exists( 'phone', $value ) ? $value['phone'] : $out['tablet'];

		return $out;
	}

	/**
	 * Remove devices equal to the device they inherit from (smallest stored form).
	 *
	 * @param array $value Complete device map.
	 * @return array
	 */
	public static function compact( array $value ) {

		$value = self::expand( $value );
		$out   = array( 'desktop' => $value['desktop'] );

		if ( ! Conditions::equals( $value['tablet'], $value['desktop'] ) ) {
			$out['tablet'] = $value['tablet'];
		}

		if ( ! Conditions::equals( $value['phone'], $value['tablet'] ) ) {
			$out['phone'] = $value['phone'];
		}

		return $out;
	}
}
