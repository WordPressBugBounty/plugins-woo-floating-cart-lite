<?php
/**
 * Seasonal sales as announcements (the same calendar as xplodedthemes.com's promo bar).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Announcements;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The yearly XT sales, built in: each one is an announcement for the XT dashboard while it runs (no
 * admin notice, so a sale never interrupts anyone). Coupon codes are the same every year, so a copy of
 * the framework from an earlier year still shows a working code; keep each coupon valid every year in
 * the store (see the site's promo calendar, XT\Classes\PromoNotice, which must stay in step with this).
 *
 * Ids are `sale-<coupon>-<year>`: the site's live list uses the same ids, so its wording wins where a
 * site reads it.
 */
class Sales {

	/**
	 * The calendar for a year: `{ key, name, discount, coupon, start, end }` (Y-m-d, both days included).
	 *
	 * @param int $year Year.
	 * @return array[]
	 */
	public static function calendar( $year ) {

		$year = (int) $year;
		$day  = function ( $rule ) {
			return gmdate( 'Y-m-d', strtotime( $rule ) );
		};

		return array(
			array(
				'name'     => __( 'Valentine’s Day Sale', 'xt-framework' ),
				'discount' => '15%',
				'coupon'   => 'VALENTINE',
				'start'    => $year . '-02-14',
				'end'      => $year . '-02-14',
			),
			array(
				'name'     => __( 'Mother’s Day Sale', 'xt-framework' ),
				'discount' => '15%',
				'coupon'   => 'MOTHERS',
				'start'    => $day( 'second sunday of may ' . $year ),
				'end'      => $day( 'second sunday of may ' . $year ),
			),
			array(
				'name'     => __( 'Father’s Day Sale', 'xt-framework' ),
				'discount' => '15%',
				'coupon'   => 'FATHERS',
				'start'    => $day( 'third sunday of june ' . $year ),
				'end'      => $day( 'third sunday of june ' . $year ),
			),
			array(
				'name'     => __( 'Halloween Sale', 'xt-framework' ),
				'discount' => '15%',
				'coupon'   => 'HALLOWEEN',
				'start'    => $year . '-10-28',
				'end'      => $year . '-10-31',
			),
			array(
				'name'     => __( 'Black Friday + Cyber Monday Sale', 'xt-framework' ),
				'discount' => '40%',
				'coupon'   => 'BFCM',
				'start'    => $year . '-11-24',
				'end'      => $year . '-12-01',
			),
			array(
				'name'     => __( 'Christmas Sale', 'xt-framework' ),
				'discount' => '25%',
				'coupon'   => 'XMAS',
				'start'    => $year . '-12-24',
				'end'      => $year . '-12-27',
			),
		);
	}

	/**
	 * Announcements for this year's and next year's sales (dates decide which one shows).
	 *
	 * @param int $now Time.
	 * @return array[]
	 */
	public static function items( $now ) {

		$year = (int) gmdate( 'Y', (int) $now );
		$out  = array();

		foreach ( array( $year, $year + 1 ) as $y ) {
			foreach ( self::calendar( $y ) as $sale ) {
				$out[] = array(
					'id'       => 'sale-' . strtolower( $sale['coupon'] ) . '-' . $y,
					'title'    => sprintf(
						/* translators: 1: sale name, 2: discount, e.g. 40%. */
						__( '%1$s: %2$s off XT plugins', 'xt-framework' ),
						$sale['name'],
						$sale['discount']
					),
					'text'     => sprintf(
						/* translators: 1: coupon code, 2: last day of the sale. */
						__( 'Use the code %1$s at checkout for any XT Pro plugin or bundle, until %2$s.', 'xt-framework' ),
						$sale['coupon'],
						function_exists( 'date_i18n' ) ? date_i18n( 'F j', strtotime( $sale['end'] . ' 12:00:00' ) ) : $sale['end']
					),
					'icon'     => 'xt',
					'where'    => array( 'dashboard' ),
					'priority' => 20,
					'from'     => $sale['start'],
					'to'       => $sale['end'],
					'ctas'     => array(
						array(
							'label' => __( 'See the plugins', 'xt-framework' ),
							'url'   => 'https://xplodedthemes.com/products/',
						),
					),
				);
			}
		}

		return $out;
	}
}
