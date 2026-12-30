<?php
/**
 * Order attribution.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * At checkout (classic and Store API), credits an order line to a plugin when the shopper (same
 * `xtfw_sid` cookie, or same customer account) recorded one of the plugin's attribution events on
 * that product or variation in the last `attribution_days`. Writes the order meta `_xtfw_attribution`
 * (`{ plugin: { event: [product_ids] } }`, through the order object so it works with HPOS) and
 * records `order.{event}` (value = attributed line totals, ref_id = order id) and one
 * `order_item.{event}` per attributed product (object_id = product, value = line total).
 */
class Attribution {

	const META = '_xtfw_attribution';

	/**
	 * Plugins to attribute: callable returning `array( slug => array( 'events' => [ ids ], 'days' => n ) )`.
	 *
	 * @var callable
	 */
	protected $plugins;

	/**
	 * Recorder.
	 *
	 * @var Recorder
	 */
	protected $recorder;

	/**
	 * Database.
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param callable    $plugins  Plugins resolver.
	 * @param Recorder    $recorder Recorder.
	 * @param object|null $db       Database.
	 */
	public function __construct( callable $plugins, Recorder $recorder, $db = null ) {
		$this->plugins  = $plugins;
		$this->recorder = $recorder;
		$this->db       = $db;
	}

	/**
	 * Add the checkout hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_checkout' ), 20, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'handle_order' ), 20, 1 );
	}

	/**
	 * Classic checkout.
	 *
	 * @param int        $order_id Order id.
	 * @param array      $posted   Posted data.
	 * @param mixed|null $order    Order.
	 * @return void
	 */
	public function classic_checkout( $order_id, $posted = array(), $order = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInExtendedClassAfterLastUsed, Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Hook signature.

		if ( ! is_object( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( is_object( $order ) ) {
			$this->handle_order( $order );
		}
	}

	/**
	 * Order lines: product id, variation id, line total.
	 *
	 * @param object $order WC_Order.
	 * @return array[]
	 */
	public static function lines( $order ) {

		$out = array();

		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( ! is_object( $item ) || ! method_exists( $item, 'get_product_id' ) ) {
				continue;
			}
			$out[] = array(
				'product_id'   => (int) $item->get_product_id(),
				'variation_id' => (int) $item->get_variation_id(),
				'total'        => (float) $item->get_total(),
			);
		}

		return $out;
	}

	/**
	 * Match a shopper's events against order lines.
	 *
	 * @param array[] $events Rows `{ plugin, event, object_id }`.
	 * @param array[] $lines  Rows `{ product_id, variation_id, total }`.
	 * @param array   $wanted plugin => [ events ].
	 * @return array{meta:array,totals:array,items:array} meta: plugin => event => [product ids];
	 *               totals: plugin => event => total; items: plugin => event => { product_id: total }.
	 */
	public static function match( array $events, array $lines, array $wanted ) {

		$seen = array();

		foreach ( $events as $row ) {
			$plugin = (string) $row['plugin'];
			$event  = (string) $row['event'];
			if ( isset( $wanted[ $plugin ] ) && in_array( $event, $wanted[ $plugin ], true ) ) {
				$seen[ $plugin ][ $event ][ (int) $row['object_id'] ] = true;
			}
		}

		$meta   = array();
		$totals = array();
		$items  = array();

		foreach ( $seen as $plugin => $by_event ) {
			foreach ( $by_event as $event => $objects ) {
				foreach ( $lines as $line ) {

					$hit = isset( $objects[ $line['product_id'] ] ) || ( $line['variation_id'] > 0 && isset( $objects[ $line['variation_id'] ] ) );

					if ( ! $hit ) {
						continue;
					}

					$product = (int) $line['product_id'];

					if ( ! isset( $items[ $plugin ][ $event ][ $product ] ) ) {
						$items[ $plugin ][ $event ][ $product ] = 0.0;
						$meta[ $plugin ][ $event ][]            = $product;
					}

					$items[ $plugin ][ $event ][ $product ] += (float) $line['total'];

					if ( ! isset( $totals[ $plugin ][ $event ] ) ) {
						$totals[ $plugin ][ $event ] = 0.0;
					}
					$totals[ $plugin ][ $event ] += (float) $line['total'];
				}
			}
		}

		return array(
			'meta'   => $meta,
			'totals' => $totals,
			'items'  => $items,
		);
	}

	/**
	 * Attribute an order (once).
	 *
	 * @param object $order WC_Order.
	 * @return array The meta written (empty when nothing was attributed).
	 */
	public function handle_order( $order ) {

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) || $order->get_meta( self::META ) ) {
			return array();
		}

		$plugins = (array) call_user_func( $this->plugins );
		$wanted  = array();
		$days    = 1;

		foreach ( $plugins as $slug => $plugin ) {
			$events = array();
			foreach ( (array) $plugin['events'] as $event ) {
				if ( $this->recorder->should_record( $slug, 'order.' . $event ) ) {
					$events[] = (string) $event;
				}
			}
			if ( $events ) {
				$wanted[ $slug ] = array_values( array_unique( $events ) );
				$days            = max( $days, (int) $plugin['days'] );
			}
		}

		if ( ! $wanted || Events_Table::storage_unavailable( $this->db() ) ) {
			return array();
		}

		$sid      = $this->recorder->sid();
		$sessions = '' !== $sid ? Recorder::hashes( $sid, $days ) : array();
		$user_id  = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		$since    = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		$db    = $this->db();
		$query = new Query( ( new Events_Table( $db ) )->table_name(), ( new Days_Table( $db ) )->table_name() );
		$sql   = $query->shopper_events( $wanted, $sessions, $user_id, $since );

		if ( ! $sql ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
		$rows   = $db->get_results( $db->prepare( $sql[0], $sql[1] ), ARRAY_A );
		$result = self::match( is_array( $rows ) ? $rows : array(), self::lines( $order ), $wanted );

		if ( ! $result['meta'] ) {
			return array();
		}

		$order->update_meta_data( self::META, $result['meta'] );
		$order->save_meta_data();

		$order_id = (int) $order->get_id();

		foreach ( $result['totals'] as $plugin => $by_event ) {
			foreach ( $by_event as $event => $total ) {
				$base = array(
					'ref_id'  => $order_id,
					'user_id' => $user_id,
				);
				$this->recorder->add( $plugin, 'order.' . $event, array_merge( $base, array( 'value' => $total ) ) );
				foreach ( $result['items'][ $plugin ][ $event ] as $product => $line_total ) {
					$this->recorder->add(
						$plugin,
						'order_item.' . $event,
						array_merge(
							$base,
							array(
								'object_id' => $product,
								'value'     => $line_total,
							)
						)
					);
				}
			}
		}

		return $result['meta'];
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
}
