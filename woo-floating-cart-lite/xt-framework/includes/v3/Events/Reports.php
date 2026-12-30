<?php
/**
 * Reports of one plugin.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

use XTFW\Access\Gate;
use XTFW\Emails\Tracking;
use XTFW\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs the reports a plugin declares (`reports[]`): `top`, `series`, `totals`, `attribution`, `funnel`.
 * Pro reports need the licence (`xtfw_locked`, 403). Days are UTC dates.
 */
class Reports {

	/**
	 * Schema.
	 *
	 * @var Schema
	 */
	protected $schema;

	/**
	 * Gate.
	 *
	 * @var Gate
	 */
	protected $gate;

	/**
	 * Database.
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param Schema      $schema Schema.
	 * @param Gate        $gate   Gate.
	 * @param object|null $db     Database.
	 */
	public function __construct( Schema $schema, Gate $gate, $db = null ) {
		$this->schema = $schema;
		$this->gate   = $gate;
		$this->db     = $db;
	}

	/**
	 * Database.
	 *
	 * @return object
	 */
	protected function db() {

		if ( null === $this->db ) {
			global $wpdb;
			$this->db = $wpdb;
		}

		return $this->db;
	}

	/**
	 * Query builder.
	 *
	 * @return Query
	 */
	public function query() {
		return new Query( ( new Events_Table( $this->db() ) )->table_name(), ( new Days_Table( $this->db() ) )->table_name() );
	}

	/**
	 * Validate a date range; defaults to the last 30 days (today included).
	 *
	 * @param mixed $from From (Y-m-d) or empty.
	 * @param mixed $to   To (Y-m-d) or empty.
	 * @param int   $now  Time.
	 * @return array{0:string,1:string}|\WP_Error
	 */
	public static function range( $from, $to, $now = 0 ) {

		$now   = $now ? (int) $now : time();
		$today = gmdate( 'Y-m-d', $now );
		$to    = ( null === $to || '' === $to ) ? $today : $to;
		$from  = ( null === $from || '' === $from ) ? Query::add_days( is_string( $to ) && Query::is_day( $to ) ? $to : $today, -29 ) : $from;

		if ( ! Query::is_day( $from ) || ! Query::is_day( $to ) ) {
			return new \WP_Error( 'xtfw_bad_range', __( 'Dates must be YYYY-MM-DD.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( $from > $to ) {
			return new \WP_Error( 'xtfw_bad_range', __( 'The start date is after the end date.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		if ( count( Query::days_between( $from, $to ) ) > 3660 ) {
			return new \WP_Error( 'xtfw_bad_range', __( 'Choose a range of ten years or less.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		return array( $from, $to );
	}

	/**
	 * Is the report locked (Pro without the licence).
	 *
	 * @param array $report Report.
	 * @return bool
	 */
	public function is_locked( array $report ) {
		return 'pro' === $report['tier'] && ! $this->gate->is_pro();
	}

	/**
	 * Run a report.
	 *
	 * @param string $id   Report id.
	 * @param mixed  $from From.
	 * @param mixed  $to   To.
	 * @return array|\WP_Error `{ id, type, from, to, … }` plus the type's keys.
	 */
	public function run( $id, $from = null, $to = null ) {

		$report = $this->schema->report( (string) $id );

		if ( ! $report ) {
			return new \WP_Error( 'xtfw_unknown_report', __( 'Unknown report.', 'xt-framework' ), array( 'status' => 404 ) );
		}

		if ( $this->is_locked( $report ) ) {
			$locked = Gate::lock_error( 'report' );
			if ( $locked ) {
				return $locked;
			}
		}

		$range = self::range( $from, $to );

		if ( is_wp_error( $range ) ) {
			return $range;
		}

		list( $from, $to ) = $range;

		$plugin = $this->schema->plugin()->slug();
		$split  = Rollup::rolled_until();
		$query  = $this->query();
		$head   = array(
			'id'    => $report['id'],
			'title' => $report['title'],
			'type'  => $report['type'],
			'from'  => $from,
			'to'    => $to,
		);

		switch ( $report['type'] ) {

			case 'top':
				$rows        = $this->rows( $query->top( $plugin, $report['event'], $from, $to, $split, $report['limit'] ) );
				$object_type = $this->event_object( $report['event'] );
				return array_merge( $head, self::shape_top( $rows, array( $this, 'resolve' ), $object_type ) );

			case 'series':
				$rows = $this->rows( $query->series( $plugin, $report['event'], $from, $to, $split ) );
				return array_merge( $head, self::shape_series( $rows, $from, $to ) );

			case 'totals':
				$rows = $this->rows( $query->totals( $plugin, $report['events'], $from, $to, $split ) );
				return array_merge( $head, self::shape_totals( $rows, $report['events'] ) );

			case 'attribution':
				$orders = $this->rows( $query->totals( $plugin, array( 'order.' . $report['event'] ), $from, $to, $split ) );
				$items  = $this->rows( $query->top( $plugin, 'order_item.' . $report['event'], $from, $to, $split, $report['limit'], 'value' ) );
				return array_merge( $head, self::shape_attribution( $orders, $items, self::currency(), array( $this, 'resolve' ) ) );

			case 'funnel':
				$rows = $this->rows( $query->totals( $plugin, self::funnel_events( $report['email'] ), $from, $to, $split ) );
				return array_merge(
					$head,
					array(
						'email'    => $report['email'],
						'tracking' => Tracking::enabled( $plugin, $report['email'] ),
					),
					self::shape_funnel( $rows, $report['email'], self::currency() )
				);
		}

		return new \WP_Error( 'xtfw_unknown_report', __( 'Unknown report type.', 'xt-framework' ), array( 'status' => 400 ) );
	}

	/**
	 * Object type of a declared event.
	 *
	 * @param string $event Event.
	 * @return string
	 */
	protected function event_object( $event ) {
		$events = $this->schema->events();
		return isset( $events[ $event ] ) ? $events[ $event ]['object'] : 'none';
	}

	/**
	 * Run a prepared query.
	 *
	 * @param array|null $query `array( $sql, $args )` or null.
	 * @return array[]
	 */
	protected function rows( $query ) {

		if ( ! $query || Events_Table::storage_unavailable( $this->db() ) ) {
			return array();
		}

		$db = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
		$rows = $db->get_results( $db->prepare( $query[0], $query[1] ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Store currency.
	 *
	 * @return string
	 */
	public static function currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
	}

	// ----- Shapes. -----

	/**
	 * `top`: `{ rows: [{ object_id, title, url, thumb, count, value, extra: { price, stock } }] }`.
	 *
	 * @param array[]  $rows    object_id, count, value.
	 * @param callable $resolve callable( $object_type_type, $id ) returning { title, url, thumb, extra }.
	 * @param string   $object_type  Object type.
	 * @return array
	 */
	public static function shape_top( array $rows, $resolve, $object_type = 'product' ) {

		$out = array();

		foreach ( $rows as $row ) {
			$id    = (int) $row['object_id'];
			$info  = is_callable( $resolve ) ? (array) call_user_func( $resolve, $object_type, $id ) : array();
			$out[] = array_merge(
				array(
					'object_id' => $id,
					'title'     => '#' . $id,
					'url'       => '',
					'thumb'     => '',
					'extra'     => (object) array(),
				),
				$info,
				array(
					'object_id' => $id,
					'count'     => (int) $row['count'],
					'value'     => round( (float) $row['value'], 4 ),
				)
			);
		}

		return array( 'rows' => $out );
	}

	/**
	 * `series`: `{ points: [{ day, count, value }] }`, one point per day of the range (0 when empty).
	 *
	 * @param array[] $rows day, count, value.
	 * @param string  $from From.
	 * @param string  $to   To.
	 * @return array
	 */
	public static function shape_series( array $rows, $from, $to ) {

		$by_day = array();

		foreach ( $rows as $row ) {
			$by_day[ (string) $row['day'] ] = $row;
		}

		$points = array();

		foreach ( Query::days_between( $from, $to ) as $day ) {
			$points[] = array(
				'day'   => $day,
				'count' => isset( $by_day[ $day ] ) ? (int) $by_day[ $day ]['count'] : 0,
				'value' => isset( $by_day[ $day ] ) ? round( (float) $by_day[ $day ]['value'], 4 ) : 0,
			);
		}

		return array( 'points' => $points );
	}

	/**
	 * `totals`: `{ totals: { event: count } }` with every requested event (0 when none).
	 *
	 * @param array[]  $rows   event, count.
	 * @param string[] $events Events.
	 * @return array
	 */
	public static function shape_totals( array $rows, array $events ) {

		$totals = array_fill_keys( $events, 0 );

		foreach ( $rows as $row ) {
			if ( array_key_exists( $row['event'], $totals ) ) {
				$totals[ $row['event'] ] = (int) $row['count'];
			}
		}

		return array( 'totals' => (object) $totals );
	}

	/**
	 * `attribution`: `{ orders, revenue, currency, rows: [{ object_id, title, url, thumb, count, revenue }] }`.
	 *
	 * @param array[]  $orders   One row: count, value of `order.{event}`.
	 * @param array[]  $items    object_id, count, value of `order_item.{event}`.
	 * @param string   $currency Currency.
	 * @param callable $resolve  Object resolver.
	 * @return array
	 */
	public static function shape_attribution( array $orders, array $items, $currency, $resolve ) {

		$count   = 0;
		$revenue = 0.0;

		foreach ( $orders as $row ) {
			$count   += (int) $row['count'];
			$revenue += (float) $row['value'];
		}

		$rows = array();
		foreach ( self::shape_top( $items, $resolve, 'product' )['rows'] as $row ) {
			$row['revenue'] = $row['value'];
			unset( $row['value'], $row['extra'] );
			$rows[] = $row;
		}

		return array(
			'orders'   => $count,
			'revenue'  => round( $revenue, 2 ),
			'currency' => (string) $currency,
			'rows'     => $rows,
		);
	}

	/**
	 * Events behind a funnel: sent, opened, clicked, ordered.
	 *
	 * @param string $email Email id.
	 * @return string[] step => event.
	 */
	public static function funnel_events( $email ) {
		return array(
			'sent'    => 'email_sent.' . $email,
			'opened'  => 'email_open.' . $email,
			'clicked' => 'email_click.' . $email,
			'ordered' => 'email_order.' . $email,
		);
	}

	/**
	 * `funnel`: `{ steps: [{ id: sent|opened|clicked|ordered, count, rate }], clicks, revenue, currency }`.
	 *
	 * `opened` = sends opened (a click counts as an open), `clicked` = sends with at least one click
	 * (SUM of the click value, 1 on a send's first click), `clicks` = links clicked (each link once per
	 * send), `ordered` = orders attributed, `revenue` = their totals; `rate` = count / sent (0 when
	 * nothing was sent).
	 *
	 * @param array[] $rows     event, count, value (totals query).
	 * @param string  $email    Email id.
	 * @param string  $currency Currency.
	 * @return array
	 */
	public static function shape_funnel( array $rows, $email, $currency ) {

		$by = array();

		foreach ( $rows as $row ) {
			$by[ (string) $row['event'] ] = $row;
		}

		$events = self::funnel_events( $email );
		$count  = function ( $step ) use ( $by, $events ) {
			return isset( $by[ $events[ $step ] ] ) ? (int) $by[ $events[ $step ] ]['count'] : 0;
		};
		$value  = function ( $step ) use ( $by, $events ) {
			return isset( $by[ $events[ $step ] ] ) ? (float) $by[ $events[ $step ] ]['value'] : 0.0;
		};

		$counts = array(
			'sent'    => $count( 'sent' ),
			'opened'  => $count( 'opened' ),
			'clicked' => (int) round( $value( 'clicked' ) ),
			'ordered' => $count( 'ordered' ),
		);

		$steps = array();

		foreach ( $counts as $id => $number ) {
			$steps[] = array(
				'id'    => $id,
				'count' => $number,
				'rate'  => $counts['sent'] > 0 ? round( $number / $counts['sent'], 4 ) : 0,
			);
		}

		return array(
			'steps'    => $steps,
			'clicks'   => $count( 'clicked' ),
			'revenue'  => round( $value( 'ordered' ), 2 ),
			'currency' => (string) $currency,
		);
	}

	/**
	 * Title, link, thumbnail and extra data of an object.
	 *
	 * @param string $object_type Object type: product|order|user|term|none.
	 * @param int    $id     Id.
	 * @return array
	 */
	public function resolve( $object_type, $id ) {

		$id = (int) $id;

		if ( 'product' === $object_type && function_exists( 'wc_get_product' ) ) {

			$product = wc_get_product( $id );

			if ( ! $product ) {
				return array( 'title' => '#' . $id );
			}

			$image = $product->get_image_id();

			return array(
				'title' => wp_strip_all_tags( $product->get_name() ),
				'url'   => (string) $product->get_permalink(),
				'thumb' => $image ? (string) wp_get_attachment_image_url( $image, 'thumbnail' ) : ( function_exists( 'wc_placeholder_img_src' ) ? (string) wc_placeholder_img_src( 'thumbnail' ) : '' ),
				'extra' => array(
					'price'      => (string) $product->get_price(),
					// Shown in the admin as the shop shows it (currency, sale, variable ranges); CSV keeps the raw amount.
					'price_html' => '' === (string) $product->get_price() ? '' : (string) $product->get_price_html(),
					'stock'      => (string) $product->get_stock_status(),
				),
			);
		}

		if ( 'user' === $object_type ) {
			$user = get_userdata( $id );
			return $user ? array( 'title' => $user->display_name ) : array( 'title' => '#' . $id );
		}

		if ( 'term' === $object_type ) {
			$term = get_term( $id );
			return $term && ! is_wp_error( $term ) ? array(
				'title' => $term->name,
				'url'   => (string) get_term_link( $term ),
			) : array( 'title' => '#' . $id );
		}

		if ( in_array( $object_type, array( 'product', 'order' ), true ) || 'post' === $object_type ) {
			$title = get_the_title( $id );
			return array(
				'title' => '' !== (string) $title ? wp_strip_all_tags( $title ) : '#' . $id,
				'url'   => 'order' === $object_type ? '' : (string) get_permalink( $id ),
			);
		}

		return array( 'title' => '#' . $id );
	}

	// ----- CSV. -----

	/**
	 * Report data as CSV rows (header first).
	 *
	 * @param array $data Report data from run().
	 * @return array[]
	 */
	public static function csv_rows( array $data ) {

		switch ( isset( $data['type'] ) ? $data['type'] : '' ) {

			case 'top':
				$out = array( array( 'object_id', 'title', 'url', 'count', 'value', 'price', 'stock' ) );
				foreach ( $data['rows'] as $row ) {
					$extra = (array) $row['extra'];
					$out[] = array( $row['object_id'], $row['title'], $row['url'], $row['count'], $row['value'], isset( $extra['price'] ) ? $extra['price'] : '', isset( $extra['stock'] ) ? $extra['stock'] : '' );
				}
				return $out;

			case 'series':
				$out = array( array( 'day', 'count', 'value' ) );
				foreach ( $data['points'] as $point ) {
					$out[] = array( $point['day'], $point['count'], $point['value'] );
				}
				return $out;

			case 'totals':
				$out = array( array( 'event', 'count' ) );
				foreach ( (array) $data['totals'] as $event => $count ) {
					$out[] = array( $event, $count );
				}
				return $out;

			case 'attribution':
				$out = array( array( 'object_id', 'title', 'url', 'count', 'revenue', 'currency' ) );
				foreach ( $data['rows'] as $row ) {
					$out[] = array( $row['object_id'], $row['title'], $row['url'], $row['count'], $row['revenue'], $data['currency'] );
				}
				$out[] = array( '', 'orders', '', $data['orders'], $data['revenue'], $data['currency'] );
				return $out;

			case 'funnel':
				$out = array( array( 'step', 'count', 'rate', 'revenue', 'currency' ) );
				foreach ( $data['steps'] as $step ) {
					$ordered = 'ordered' === $step['id'];
					$out[]   = array( $step['id'], $step['count'], $step['rate'], $ordered ? $data['revenue'] : '', $ordered ? $data['currency'] : '' );
				}
				$out[] = array( 'clicks', $data['clicks'], '', '', '' );
				return $out;
		}

		return array();
	}

	/**
	 * Report data as a CSV string. Cells starting with = + - @ are prefixed with ' (spreadsheet formulas).
	 *
	 * @param array $data Report data.
	 * @return string
	 */
	public static function to_csv( array $data ) {

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- In-memory stream.

		foreach ( self::csv_rows( $data ) as $row ) {
			$row = array_map(
				function ( $cell ) {
					$cell = (string) $cell;
					return preg_match( '/^[=+\-@\t\r]/', $cell ) && ! is_numeric( $cell ) ? "'" . $cell : $cell;
				},
				$row
			);
			fputcsv( $handle, $row, ',', '"', '\\' );
		}

		rewind( $handle );
		$csv = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory stream.

		return $csv;
	}

	/**
	 * Export file name.
	 *
	 * @param array $data Report data.
	 * @return string
	 */
	public function filename( array $data ) {
		return sanitize_file_name( $this->schema->plugin()->slug() . '-' . $data['id'] . '-' . $data['from'] . '-' . $data['to'] . '.csv' );
	}
}
