<?php
/**
 * XT dashboard overview: what the XT plugins did for the store.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

use XTFW\Core\Framework;
use XTFW\Events\Days_Table;
use XTFW\Events\Events_Table;
use XTFW\Events\Query;
use XTFW\Events\Rollup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Headline metrics of every active XT plugin over a period (7, 30 or 90 days), read from each
 * plugin's Insights events: one metric per plugin (count, previous period, one point per day) plus
 * an optional detail line, and the plugin's Insights link.
 *
 * Only events that an unlocked report of the plugin shows are used, so a Free install never sees a
 * number that only Pro Insights show. Plugins with the Insights module switched off are skipped.
 * Metrics come from the built-in map below (XT plugins) or, for other plugins, from their `summary`
 * totals report; filter `xtfw_dashboard_metrics` changes the map.
 */
class Overview {

	const PERIODS = array( 7, 30, 90 );

	/**
	 * Built-in metrics of the XT plugins: slug => candidates, first with data wins.
	 * Candidate: `{ events: string[], label, measure?: 'count'|'value', detail?: { events, label (%s = number), tone? } }`.
	 *
	 * @return array
	 */
	public static function definitions() {

		$added = function ( $events ) {
			return array(
				'events' => (array) $events,
				/* translators: %s: number of products added to the cart. */
				'label'  => __( '%s added to cart', 'xt-framework' ),
			);
		};

		$defs = array(
			'xt-wishlist'                  => array(
				array(
					'events' => array( 'save' ),
					'label'  => __( 'Wishlist saves', 'xt-framework' ),
					'detail' => $added( 'cart' ),
				),
				array(
					'events' => array( 'cart' ),
					'label'  => __( 'Added to cart from wishlists', 'xt-framework' ),
				),
			),
			'xt-woo-quick-view'            => array(
				array(
					'events' => array( 'open' ),
					'label'  => __( 'Quick Views opened', 'xt-framework' ),
					'detail' => $added( 'cart' ),
				),
			),
			'xt-live-search'               => array(
				array(
					'events' => array( 'search' ),
					'label'  => __( 'Searches', 'xt-framework' ),
					'detail' => array(
						'events' => array( 'zero' ),
						/* translators: %s: number of searches without results. */
						'label'  => _n_noop( '%s search found nothing', '%s searches found nothing', 'xt-framework' ),
						'tone'   => 'warn',
					),
				),
			),
			'xt-compare'                   => array(
				array(
					'events' => array( 'view' ),
					'label'  => __( 'Comparisons opened', 'xt-framework' ),
					'detail' => $added( 'cart' ),
				),
				array(
					'events' => array( 'add' ),
					'label'  => __( 'Products added to comparisons', 'xt-framework' ),
				),
			),
			'xt-product-filters'           => array(
				array(
					'events' => array( 'filter' ),
					'label'  => __( 'Filters applied', 'xt-framework' ),
					'detail' => array(
						'events' => array( 'zero' ),
						/* translators: %s: number of filter combinations without results. */
						'label'  => __( '%s led to no products', 'xt-framework' ),
						'tone'   => 'warn',
					),
				),
			),
			'xt-product-boosters'          => array(
				array(
					'events' => array( 'sticky_cart', 'fbt_cart', 'buynow_cart' ),
					'label'  => __( 'Added to cart by boosters', 'xt-framework' ),
				),
				array(
					'events' => array( 'fbt_view' ),
					'label'  => __( 'Bundle offers seen', 'xt-framework' ),
				),
				array(
					'events' => array( 'sizeguide_open' ),
					'label'  => __( 'Size guides opened', 'xt-framework' ),
				),
			),
			'xt-lookbook'                  => array(
				array(
					'events' => array( 'open' ),
					'label'  => __( 'Look hotspots opened', 'xt-framework' ),
					'detail' => $added( 'cart' ),
				),
				array(
					'events' => array( 'view' ),
					'label'  => __( 'Looks seen', 'xt-framework' ),
				),
			),
			'xt-mega-menu'                 => array(
				array(
					'events' => array( 'click' ),
					'label'  => __( 'Menu clicks', 'xt-framework' ),
					'detail' => array(
						'events' => array( 'open' ),
						/* translators: %s: number of menu panels opened. */
						'label'  => _n_noop( '%s panel opened', '%s panels opened', 'xt-framework' ),
					),
				),
				array(
					'events' => array( 'open' ),
					'label'  => __( 'Menu panels opened', 'xt-framework' ),
				),
			),
			'xt-woo-ajax-add-to-cart'      => array(
				array(
					'events' => array( 'shop', 'single' ),
					'label'  => __( 'Added to cart without a reload', 'xt-framework' ),
				),
			),
			'xt-woo-floating-cart'         => array(
				array(
					'events' => array( 'quantity', 'remove', 'coupon' ),
					'label'  => __( 'Cart edits in the floating cart', 'xt-framework' ),
					'detail' => array(
						'events' => array( 'coupon' ),
						/* translators: %s: number of coupons applied. */
						'label'  => _n_noop( '%s coupon applied', '%s coupons applied', 'xt-framework' ),
					),
				),
			),
			'xt-woo-variation-swatches'    => array(
				array(
					'events' => array( 'cart' ),
					'label'  => __( 'Added to cart from swatches', 'xt-framework' ),
				),
			),
			'xt-woo-variations-as-singles' => array(
				array(
					'events' => array( 'cart' ),
					'label'  => __( 'Variations added from shop cards', 'xt-framework' ),
				),
			),
			'xt-woo-catalog-mode'          => array(
				array(
					'events' => array( 'catalog_view' ),
					'label'  => __( 'Catalog-only product views', 'xt-framework' ),
					'detail' => array(
						'events' => array( 'inquiry' ),
						/* translators: %s: number of product inquiries. */
						'label'  => _n_noop( '%s inquiry', '%s inquiries', 'xt-framework' ),
					),
				),
			),
			'xt-woo-points-rewards'        => array(
				array(
					'events'  => array( 'earn' ),
					'measure' => 'value',
					'label'   => __( 'Points earned', 'xt-framework' ),
					'detail'  => array(
						'events'  => array( 'redeem' ),
						'measure' => 'value',
						/* translators: %s: number of points redeemed. */
						'label'   => __( '%s redeemed', 'xt-framework' ),
					),
				),
			),
			// Starter imports are not something the store's shoppers did.
			'xt-starter-sites'             => array(),
		);

		/**
		 * Headline metrics on the XT dashboard, by plugin slug.
		 *
		 * @param array $defs slug => candidates.
		 */
		return (array) apply_filters( 'xtfw_dashboard_metrics', $defs );
	}

	/**
	 * Period in days (7, 30 or 90; anything else is 30).
	 *
	 * @param mixed $days Days.
	 * @return int
	 */
	public static function period( $days ) {
		$days = (int) $days;
		return in_array( $days, self::PERIODS, true ) ? $days : 30;
	}

	/**
	 * Day ranges of a period ending today (UTC): current `[from, to]` and the one before.
	 *
	 * @param int $days Days.
	 * @param int $now  Time.
	 * @return array{from:string,to:string,prev_from:string,prev_to:string}
	 */
	public static function ranges( $days, $now = 0 ) {

		$to   = gmdate( 'Y-m-d', $now ? (int) $now : time() );
		$from = Query::add_days( $to, 1 - $days );

		return array(
			'from'      => $from,
			'to'        => $to,
			'prev_from' => Query::add_days( $from, - $days ),
			'prev_to'   => Query::add_days( $from, -1 ),
		);
	}

	/**
	 * Events an unlocked report of the plugin shows.
	 *
	 * @param array[]  $reports Schema reports.
	 * @param callable $locked  callable( $report ): bool.
	 * @return string[]
	 */
	public static function visible_events( array $reports, $locked ) {

		$out = array();

		foreach ( $reports as $report ) {
			if ( call_user_func( $locked, $report ) ) {
				continue;
			}
			if ( in_array( $report['type'], array( 'totals' ), true ) ) {
				$out = array_merge( $out, (array) $report['events'] );
			} elseif ( in_array( $report['type'], array( 'top', 'series' ), true ) && ! empty( $report['event'] ) ) {
				$out[] = (string) $report['event'];
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Candidates of a plugin: the built-in map, else its `summary` events one by one (schema labels).
	 *
	 * @param string $slug    Plugin slug.
	 * @param array  $defs    From definitions().
	 * @param array  $events  Schema events (id => { label }).
	 * @param array  $visible Visible events.
	 * @return array[]
	 */
	public static function candidates( $slug, array $defs, array $events, array $visible ) {

		if ( isset( $defs[ $slug ] ) ) {
			$list = (array) $defs[ $slug ];
		} else {
			$list = array();
			foreach ( $visible as $event ) {
				$list[] = array(
					'events' => array( $event ),
					'label'  => isset( $events[ $event ]['label'] ) ? (string) $events[ $event ]['label'] : $event,
				);
			}
		}

		$out = array();

		foreach ( $list as $candidate ) {
			$keep = array_values( array_intersect( (array) ( $candidate['events'] ?? array() ), $visible ) );
			if ( ! $keep ) {
				continue;
			}
			$candidate['events'] = $keep;
			if ( isset( $candidate['detail'] ) ) {
				$detail = array_values( array_intersect( (array) ( $candidate['detail']['events'] ?? array() ), $visible ) );
				if ( $detail ) {
					$candidate['detail']['events'] = $detail;
				} else {
					unset( $candidate['detail'] );
				}
			}
			$out[] = $candidate;
		}

		return $out;
	}

	/**
	 * Sum event-day rows for some events: total of a range and one number per day of it.
	 *
	 * @param array[]  $rows    event, day, count, value.
	 * @param string[] $events  Events.
	 * @param string   $measure count|value.
	 * @param string   $from    First day.
	 * @param string   $to      Last day.
	 * @return array{total:float,series:float[]}
	 */
	public static function sum( array $rows, array $events, $measure, $from, $to ) {

		$by_day = array();

		foreach ( $rows as $row ) {
			$day = (string) $row['day'];
			if ( $day < $from || $day > $to || ! in_array( (string) $row['event'], $events, true ) ) {
				continue;
			}
			$by_day[ $day ] = ( $by_day[ $day ] ?? 0 ) + (float) ( 'value' === $measure ? $row['value'] : $row['count'] );
		}

		$series = array();

		foreach ( Query::days_between( $from, $to ) as $day ) {
			$series[] = round( $by_day[ $day ] ?? 0, 2 );
		}

		return array(
			'total'  => round( array_sum( $series ), 2 ),
			'series' => $series,
		);
	}

	/**
	 * The plugin's metric: the first candidate with data in the period (or the one before), null when none has.
	 *
	 * @param array[] $candidates From candidates().
	 * @param array[] $rows       event, day, count, value over both periods.
	 * @param array   $ranges     From ranges().
	 * @return array|null `{ label, measure, value, previous, series, detail: { label, value, tone }|null }`.
	 */
	public static function metric( array $candidates, array $rows, array $ranges ) {

		foreach ( $candidates as $candidate ) {

			$measure = isset( $candidate['measure'] ) && 'value' === $candidate['measure'] ? 'value' : 'count';
			$now     = self::sum( $rows, $candidate['events'], $measure, $ranges['from'], $ranges['to'] );
			$before  = self::sum( $rows, $candidate['events'], $measure, $ranges['prev_from'], $ranges['prev_to'] );

			if ( $now['total'] <= 0 && $before['total'] <= 0 ) {
				continue;
			}

			$detail = null;

			if ( ! empty( $candidate['detail'] ) ) {
				$d_measure = isset( $candidate['detail']['measure'] ) && 'value' === $candidate['detail']['measure'] ? 'value' : 'count';
				$d         = self::sum( $rows, $candidate['detail']['events'], $d_measure, $ranges['from'], $ranges['to'] );
				if ( $d['total'] > 0 ) {
					$label  = $candidate['detail']['label'];
					$detail = array(
						'label' => is_array( $label ) ? self::plural( $label, $d['total'] ) : (string) $label,
						'value' => $d['total'],
						'tone'  => isset( $candidate['detail']['tone'] ) ? (string) $candidate['detail']['tone'] : '',
					);
				}
			}

			return array(
				'label'    => (string) $candidate['label'],
				'measure'  => $measure,
				'value'    => $now['total'],
				'previous' => $before['total'],
				'series'   => $now['series'],
				'detail'   => $detail,
			);
		}

		return null;
	}

	/**
	 * A `_n_noop()` label for a number.
	 *
	 * @param array $noop  From _n_noop().
	 * @param float $count Number.
	 * @return string
	 */
	public static function plural( array $noop, $count ) {

		if ( function_exists( 'translate_nooped_plural' ) ) {
			return (string) translate_nooped_plural( $noop, (int) ceil( $count ), 'xt-framework' );
		}

		return (string) ( 1 === (int) ceil( $count ) ? $noop['singular'] : $noop['plural'] );
	}

	/**
	 * Event-day rows of one plugin's events over a range (rollups plus raw rows).
	 *
	 * @param string   $plugin Plugin slug.
	 * @param string[] $events Events.
	 * @param string   $from   First day.
	 * @param string   $to     Last day.
	 * @return array[]
	 */
	public static function rows( $plugin, array $events, $from, $to ) {

		global $wpdb;

		if ( ! $events || ! is_object( $wpdb ) || Events_Table::storage_unavailable( $wpdb ) ) {
			return array();
		}

		$query = new Query( ( new Events_Table( $wpdb ) )->table_name(), ( new Days_Table( $wpdb ) )->table_name() );
		$sql   = $query->event_days( $plugin, $events, $from, $to, Rollup::rolled_until() );

		if ( ! $sql ) {
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL template built by Query (own table names from $wpdb->prefix, values as placeholders), prepared here.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql[0], $sql[1] ), ARRAY_A );

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Metrics of every active v3 plugin with Insights data.
	 *
	 * @param array[] $plugins Dashboard rows (slug, name, icon, settingsUrl).
	 * @param int     $days    Period.
	 * @return array{period:array,metrics:array[]}
	 */
	public static function build( array $plugins, $days ) {

		$days   = self::period( $days );
		$ranges = self::ranges( $days );
		$defs   = self::definitions();
		$out    = array();

		foreach ( $plugins as $row ) {

			$slug     = (string) $row['slug'];
			$services = '' !== $slug ? Framework::services( $slug ) : null;

			if ( ! $services ) {
				continue;
			}

			try {
				$schema  = $services->schema();
				$modules = $services->modules();

				if ( $modules->has( 'insights' ) && ! $modules->is_on( 'insights' ) ) {
					continue;
				}

				$reports    = $services->reports();
				$visible    = self::visible_events(
					$schema->reports(),
					function ( $report ) use ( $reports ) {
						return $reports->is_locked( $report );
					}
				);
				$candidates = self::candidates( $slug, $defs, $schema->events(), $visible );

				if ( ! $candidates ) {
					continue;
				}

				$events = array();
				foreach ( $candidates as $candidate ) {
					$events = array_merge( $events, $candidate['events'], $candidate['detail']['events'] ?? array() );
				}

				$metric = self::metric( $candidates, self::rows( $slug, array_values( array_unique( $events ) ), $ranges['prev_from'], $ranges['to'] ), $ranges );
			} catch ( \Throwable $e ) {
				continue;
			}

			if ( ! $metric ) {
				continue;
			}

			$out[] = array_merge(
				array(
					'plugin'      => $slug,
					'name'        => Catalog::short_name( (string) $row['name'] ),
					'icon'        => (string) ( $row['icon'] ?? '' ),
					'insightsUrl' => self::insights_url( (string) ( $row['settingsUrl'] ?? '' ) ),
				),
				$metric
			);
		}

		// Counts first, most activity first; points (values) after them.
		usort(
			$out,
			function ( $a, $b ) {
				$by_measure = ( 'value' === $a['measure'] ) <=> ( 'value' === $b['measure'] );
				return 0 !== $by_measure ? $by_measure : $b['value'] <=> $a['value'];
			}
		);

		return array(
			'period'  => array(
				'days'      => $days,
				'from'      => $ranges['from'],
				'to'        => $ranges['to'],
				'prev_from' => $ranges['prev_from'],
				'prev_to'   => $ranges['prev_to'],
			),
			'metrics' => $out,
		);
	}

	/**
	 * Insights route of a plugin page from its Settings link.
	 *
	 * @param string $settings_url Settings URL (`…#/settings`).
	 * @return string
	 */
	public static function insights_url( $settings_url ) {

		if ( '' === $settings_url ) {
			return '';
		}

		$base = strpos( $settings_url, '#' ) !== false ? substr( $settings_url, 0, strpos( $settings_url, '#' ) ) : $settings_url;

		return $base . '#/insights';
	}
}
