<?php
/**
 * Places and holds.
 *
 * @package XTFW_Framework
 */

namespace XTFW;

use XTFW\Holds\Transaction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps places for a buyer while they pay, and never gives one place twice.
 *
 * The plugin owns the tables and passes their names; this class is the only code that writes
 * `sold` and `held`. Two sorts of pool work side by side:
 *
 * - **counted** (seats of a show): `capacity - sold - held` is what is left;
 * - **by time** (a room, a person, three bikes): a line with `starts_utc` and `ends_utc` needs its
 *   units free during that whole range; other times do not matter.
 *
 * Use a pool for one sort only.
 *
 *     $holds = new Holds( $wpdb, array( 'pools' => …, 'holds' => …, 'hold_pools' => … ) );
 *     $taken = $holds->take( array(
 *         'expires' => 900,
 *         'lines'   => array( array( 'qty' => 2, 'pools' => array( 12 => 1, 3 => 1 ), 'data' => array( 'product_id' => 5 ) ) ),
 *     ) );
 *     // later: extend(), attach_order(), sell(), release(), release_part(), retake(); and expire() in a job.
 *
 * Every change runs in one transaction: pools locked in ascending id order, each counter moved by a
 * guarded UPDATE whose affected rows are checked, all or nothing, tried again after a deadlock.
 * What the clock decides (has this hold ended?) is asked after the rows are locked, on every try: a time
 * read before a wait could keep a hold alive whose place somebody else has by then.
 * Inside a transaction somebody else opened it uses a savepoint, so it never commits their work.
 *
 * Columns needed (more are fine; `data` fills them):
 *
 * - pools: `id`, `capacity` (NULL = no limit), `sold`, `held`, and `version` (unless `versioned` is false);
 * - holds: `id` (auto), `token` (43), `qty`, `starts_utc`, `ends_utc`, `status`, `expires_utc`, `extended`,
 *   `order_source`, `order_id`, `order_item_id`, `created_utc`. Keys: token, (status, expires_utc), (order_source, order_id);
 * - hold_pools: `hold_id`, `pool_id`, `units_each`, `qty`. PRIMARY(hold_id, pool_id), KEY(pool_id).
 *
 * All InnoDB. Times are UTC, `Y-m-d H:i:s`.
 */
class Holds {

	const HELD     = 'held';
	const OFFER    = 'offer';
	const SOLD     = 'sold';
	const RELEASED = 'released';
	const EXPIRED  = 'expired';

	/**
	 * Database (wpdb or alike).
	 *
	 * @var object
	 */
	protected $db;

	/**
	 * Table names.
	 *
	 * @var array
	 */
	protected $tables;

	/**
	 * Options.
	 *
	 * @var array
	 */
	protected $options;

	/**
	 * Constructor.
	 *
	 * @param object $db      The database, `$wpdb`.
	 * @param array  $tables  Full table names: `pools`, `holds`, `hold_pools`.
	 * @param array  $options {
	 *     Optional.
	 *
	 *     @type callable $clock       Returns the UTC time as a timestamp (default: the database's clock).
	 *     @type int      $attempts    Tries after a deadlock or lock timeout (default 3 retries).
	 *     @type int      $max_extends How often a hold may be extended by its owner (default 2).
	 *     @type bool     $versioned   The pools table has a `version` column to count up (default true).
	 * }
	 */
	public function __construct( $db, array $tables, array $options = array() ) {

		$this->db      = $db;
		$this->tables  = $tables;
		$this->options = array_merge(
			array(
				'clock'       => null,
				'attempts'    => 3,
				'max_extends' => 2,
				'versioned'   => true,
			),
			$options
		);
	}

	/* ---------------------------------------------------------------- taking */

	/**
	 * Take places for one or more lines: all of them, or none.
	 *
	 * @param array $request {
	 *     What to take.
	 *
	 *     @type array[]    $lines   Lines. Each: `qty` (int), `pools` (pool id => units per piece), and
	 *                               optionally `starts_utc` + `ends_utc` (by time, buffers included),
	 *                               `data` (more columns of the hold row).
	 *     @type int|string $expires Seconds from now, or a UTC time (default 900 seconds).
	 *     @type string     $token   Add to an existing token (default: a new one).
	 *     @type string     $status  `held` (default) or `offer`.
	 *     @type array      $data    More columns for every hold row (visitor, user, email hash).
	 *     @type callable   $within  Called inside the transaction with the new hold rows, after the places are
	 *                               taken. Return a WP_Error to undo everything (a seat claimed by someone else).
	 * }
	 * @return array|\WP_Error `token`, `expires_utc`, `holds` (rows, one per line, same order). Errors: `full` (409; data
	 *                         `lines`: line index => pieces still free, `pools`: pool id => units still free), `busy` (503, try again),
	 *                         `invalid` (400), `failed` (500), or the error `within` returned.
	 */
	public function take( array $request ) {

		$lines = $this->lines( isset( $request['lines'] ) ? $request['lines'] : array() );

		if ( is_wp_error( $lines ) ) {
			return $lines;
		}

		$token  = isset( $request['token'] ) && '' !== (string) $request['token'] ? (string) $request['token'] : self::token();
		$status = isset( $request['status'] ) && self::OFFER === $request['status'] ? self::OFFER : self::HELD;
		$until  = '';
		$common = isset( $request['data'] ) ? (array) $request['data'] : array();
		$within = isset( $request['within'] ) ? $request['within'] : null;

		$result = $this->take_or_expire(
			$lines,
			function () use ( $request, $lines, $token, $status, &$until, $common, $within ) {

				$claimed = $this->claim( $lines );

				if ( is_wp_error( $claimed ) ) {
					return $claimed;
				}

				$now   = $this->now();
				$until = $this->moment( isset( $request['expires'] ) ? $request['expires'] : 900, $now );
				$rows  = array();

				foreach ( $lines as $line ) {

					$row = array_merge(
						$common,
						$line['data'],
						array(
							'token'       => $token,
							'qty'         => $line['qty'],
							'starts_utc'  => $line['starts_utc'],
							'ends_utc'    => $line['ends_utc'],
							'status'      => $status,
							'expires_utc' => $until,
							'extended'    => 0,
							'created_utc' => self::format( $now ),
						)
					);

					if ( false === $this->db->insert( $this->tables['holds'], $row ) ) {
						return $this->failed();
					}

					$row['id'] = (int) $this->db->insert_id;

					foreach ( $line['pools'] as $pool => $units ) {
						if ( false === $this->db->insert(
							$this->tables['hold_pools'],
							array(
								'hold_id'    => $row['id'],
								'pool_id'    => $pool,
								'units_each' => $units,
								'qty'        => $line['qty'],
							)
						) ) {
							return $this->failed();
						}
					}

					$rows[] = $row;
				}

				return $this->inside( $within, $rows, $rows );
			}
		);

		return is_wp_error( $result ) ? $result : array(
			'token'       => $token,
			'expires_utc' => $until,
			'holds'       => $result,
		);
	}

	/**
	 * Take the places of a hold that ended once more (a payment that came late, a line put back in
	 * the cart). The same row comes back to life, so its order link and seats stay.
	 *
	 * @param int   $hold_id Hold.
	 * @param array $args    `expires` (seconds or UTC time, default 900), `sell` (true: sold at once), `within` as in take().
	 * @return array|\WP_Error The hold row. Errors as take(); `gone` (410) when there is no such ended hold.
	 */
	public function retake( $hold_id, array $args = array() ) {

		$hold = $this->get( $hold_id );

		if ( ! $hold || ! in_array( $hold['status'], array( self::EXPIRED, self::RELEASED, self::HELD, self::OFFER ), true ) || (int) $hold['qty'] < 1 ) {
			return $this->gone();
		}

		if ( in_array( $hold['status'], array( self::HELD, self::OFFER ), true ) ) {

			if ( $hold['expires_utc'] > self::format( $this->now() ) ) {
				return $this->gone();
			}

			$this->expire_hold( (int) $hold_id );
		}

		$lines = array(
			array(
				'qty'        => (int) $hold['qty'],
				'pools'      => array(),
				'starts_utc' => $hold['starts_utc'],
				'ends_utc'   => $hold['ends_utc'],
				'data'       => array(),
			),
		);

		foreach ( $this->pool_rows( array( (int) $hold_id ) ) as $row ) {
			$lines[0]['pools'][ (int) $row['pool_id'] ] = (int) $row['units_each'];
		}

		ksort( $lines[0]['pools'] );

		$sell   = ! empty( $args['sell'] );
		$within = isset( $args['within'] ) ? $args['within'] : null;

		return $this->take_or_expire(
			$lines,
			function () use ( $hold_id, $hold, $lines, $sell, $args, $within ) {

				$claimed = $this->claim( $lines, $sell ? 'sold' : 'held' );

				if ( is_wp_error( $claimed ) ) {
					return $claimed;
				}

				$until = $this->moment( isset( $args['expires'] ) ? $args['expires'] : 900, $this->now() );

				$changed = $this->run(
					"UPDATE {$this->tables['holds']} SET status = %s, expires_utc = %s WHERE id = %d AND status IN ('expired','released') AND qty = %d",
					$sell ? self::SOLD : self::HELD,
					$until,
					$hold_id,
					$hold['qty']
				);

				if ( 1 !== $changed ) {
					return false === $changed ? $this->failed() : $this->gone();
				}

				$hold['status']      = $sell ? self::SOLD : self::HELD;
				$hold['expires_utc'] = $until;

				return $this->inside( $within, array( $hold ), $hold );
			}
		);
	}

	/**
	 * Run a take; when a counted pool is full, end the holds of these pools that ran out and try once more.
	 *
	 * @param array[]  $lines Lines.
	 * @param callable $work  Work.
	 * @return mixed|\WP_Error
	 */
	protected function take_or_expire( array $lines, $work ) {

		$result = $this->transaction( $work );

		if ( ! is_wp_error( $result ) || 'full' !== $result->get_error_code() ) {
			return $result;
		}

		$pools = array();

		foreach ( $lines as $line ) {
			$pools += $line['pools'];
		}

		if ( $this->expire( 200, array_keys( $pools ) ) ) {

			$result = $this->transaction( $work );

			if ( ! is_wp_error( $result ) || 'full' !== $result->get_error_code() ) {
				return $result;
			}
		}

		return $this->full( $lines );
	}

	/**
	 * Inside a transaction: lock the pools in ascending id order and take the units of every line.
	 *
	 * @param array[] $lines  Clean lines.
	 * @param string  $column Counter to raise: held or sold.
	 * @return true|\WP_Error
	 */
	protected function claim( array $lines, $column = 'held' ) {

		$pools = array();

		foreach ( $lines as $line ) {
			foreach ( $line['pools'] as $pool => $units ) {
				if ( null === $line['starts_utc'] ) {
					$pools[ $pool ]['count'] = ( isset( $pools[ $pool ]['count'] ) ? $pools[ $pool ]['count'] : 0 ) + $units * $line['qty'];
				} else {
					$pools[ $pool ]['ranges'][] = array( $line['starts_utc'], $line['ends_utc'], $units * $line['qty'] );
				}
			}
		}

		ksort( $pools );

		$version = $this->options['versioned'] ? ', version = version + 1' : '';
		$column  = 'sold' === $column ? 'sold' : 'held';
		$rows    = array();

		foreach ( $pools as $pool => $need ) {

			if ( isset( $need['count'] ) ) {

				$changed = $this->run(
					"UPDATE {$this->tables['pools']} SET {$column} = {$column} + %d{$version} WHERE id = %d AND (capacity IS NULL OR capacity >= sold + held + %d)",
					$need['count'],
					$pool,
					$need['count']
				);

				if ( 1 !== $changed ) {
					return false === $changed ? $this->failed() : $this->error( 'full', 409 );
				}
			}

			if ( isset( $need['ranges'] ) ) {

				$row = $this->db->get_row( $this->db->prepare( "SELECT capacity, sold, held FROM {$this->tables['pools']} WHERE id = %d FOR UPDATE", $pool ), ARRAY_A );

				if ( ! $row ) {
					return Transaction::must_retry( $this->db ) ? $this->failed() : $this->error( 'full', 409 );
				}

				$rows[ $pool ] = $row;
			}
		}

		// Every pool is locked now; read the ranges that overlap, by the time it is now.
		$now = $rows ? $this->now() : 0;

		foreach ( $rows as $pool => $row ) {

			if ( null === $row['capacity'] ) {
				continue;
			}

			$free = (int) $row['capacity'] - (int) $row['sold'] - (int) $row['held'];

			foreach ( $pools[ $pool ]['ranges'] as $i => $range ) {

				$others = $this->overlapping( $pool, $range[0], $range[1], $now, true );

				if ( null === $others ) {
					return $this->failed();
				}

				// The other lines of this request need the room too.
				foreach ( $pools[ $pool ]['ranges'] as $k => $other ) {
					if ( $k !== $i ) {
						$others[] = $other;
					}
				}

				if ( self::peak( $others, $range[0], $range[1] ) + $range[2] > $free ) {
					return $this->error( 'full', 409 );
				}
			}
		}

		return true;
	}

	/* ---------------------------------------------------------------- the life of a hold */

	/**
	 * More time for the live holds of a token.
	 *
	 * @param string     $token   Token.
	 * @param int|string $expires Seconds from now, or a UTC time. Never shortens.
	 * @param bool       $count   Count towards `max_extends` (false: the plugin's own reason, such as a payment under way).
	 * @return string|\WP_Error New end (UTC). `gone` when no live hold is left, `limit` (409) when it was extended often enough.
	 */
	public function extend( $token, $expires = 900, $count = true ) {

		return $this->transaction(
			function () use ( $token, $expires, $count ) {

				$rows = $this->locked( 'token = %s', array( (string) $token ), array( self::HELD, self::OFFER ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				$now  = $this->now();
				$end  = '';
				$live = array();

				foreach ( $rows as $row ) {
					if ( $row['expires_utc'] > self::format( $now ) ) {

						if ( $count && (int) $row['extended'] >= $this->options['max_extends'] ) {
							return $this->error( 'limit', 409 );
						}

						$live[] = (int) $row['id'];
						$end    = max( $end, $row['expires_utc'] );
					}
				}

				if ( ! $live ) {
					return $this->gone();
				}

				$end = max( $end, $this->moment( $expires, $now ) );

				$done = $this->run(
					"UPDATE {$this->tables['holds']} SET expires_utc = %s, extended = extended + %d WHERE id IN (" . implode( ',', $live ) . ')',
					$end,
					$count ? 1 : 0
				);

				return false === $done ? $this->failed() : $end;
			}
		);
	}

	/**
	 * Tie the live holds of a token to an order.
	 *
	 * @param string $token    Token.
	 * @param string $source   Order source (`woo`, `own`, …).
	 * @param int    $order_id Order.
	 * @param array  $args     `expires` (seconds or UTC time: keep unpaid places until then; never shortens), `items` (hold id => order item id).
	 * @return int|\WP_Error How many holds were tied; `gone` when none is live.
	 */
	public function attach_order( $token, $source, $order_id, array $args = array() ) {

		$items = isset( $args['items'] ) ? (array) $args['items'] : array();

		return $this->transaction(
			function () use ( $token, $source, $order_id, $args, $items ) {

				$rows = $this->locked( 'token = %s', array( (string) $token ), array( self::HELD, self::OFFER ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				$now   = $this->now();
				$until = isset( $args['expires'] ) ? $this->moment( $args['expires'], $now ) : '';
				$tied  = 0;

				foreach ( $rows as $row ) {

					if ( $row['expires_utc'] <= self::format( $now ) ) {
						continue;
					}

					$id   = (int) $row['id'];
					$done = $this->run(
						"UPDATE {$this->tables['holds']} SET order_source = %s, order_id = %d, order_item_id = %d, expires_utc = %s WHERE id = %d",
						(string) $source,
						$order_id,
						isset( $items[ $id ] ) ? $items[ $id ] : (int) $row['order_item_id'],
						max( $row['expires_utc'], $until ),
						$id
					);

					if ( false === $done ) {
						return $this->failed();
					}

					++$tied;
				}

				return $tied ? $tied : $this->gone();
			}
		);
	}

	/**
	 * Turn a hold into a sale. Repeats are safe: a hold already sold to the same order is true again.
	 *
	 * @param int   $hold_id Hold.
	 * @param array $order   `source`, `id`, `item_id` (optional; kept when left out).
	 * @param array $args    `within` as in take().
	 * @return true|\WP_Error `gone` when the hold ended: see retake().
	 */
	public function sell( $hold_id, array $order = array(), array $args = array() ) {

		$within = isset( $args['within'] ) ? $args['within'] : null;

		return $this->transaction(
			function () use ( $hold_id, $order, $within ) {

				$rows = $this->locked( 'id = %d', array( $hold_id ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				$hold = $rows ? $rows[0] : null;
				$same = $hold && ( ! isset( $order['id'] ) || ( (int) $hold['order_id'] === (int) $order['id'] && ( ! isset( $order['source'] ) || $hold['order_source'] === (string) $order['source'] ) ) );

				if ( $hold && self::SOLD === $hold['status'] && $same ) {
					return true;
				}

				if ( ! $hold || ! in_array( $hold['status'], array( self::HELD, self::OFFER ), true ) || $hold['expires_utc'] <= self::format( $this->now() ) ) {
					return $this->gone();
				}

				$set = array( 'status' => self::SOLD );

				foreach ( array( 'source', 'id', 'item_id' ) as $key ) {
					if ( isset( $order[ $key ] ) ) {
						$set[ 'order_' . $key ] = $order[ $key ];
					}
				}

				if ( false === $this->db->update( $this->tables['holds'], $set, array( 'id' => (int) $hold_id ) ) ) {
					return $this->failed();
				}

				if ( null === $hold['starts_utc'] ) {
					foreach ( $this->pool_rows( array( (int) $hold_id ) ) as $row ) {
						$units = (int) $row['units_each'] * (int) $row['qty'];
						if ( false === $this->move( (int) $row['pool_id'], -$units, $units ) ) {
							return $this->failed();
						}
					}
				}

				return $this->inside( $within, array( array_merge( $hold, $set ) ), true );
			}
		);
	}

	/**
	 * Give places back: every live hold of a token (string), or one hold (int). A sold hold is only
	 * given back by its id.
	 *
	 * @param string|int $which Token or hold id.
	 * @param array      $args  `within` as in take().
	 * @return int|\WP_Error Holds released (0 = nothing was held).
	 */
	public function release( $which, array $args = array() ) {

		$within = isset( $args['within'] ) ? $args['within'] : null;
		$by_id  = is_int( $which ) || ( ctype_digit( (string) $which ) && strlen( (string) $which ) < 20 );

		return $this->transaction(
			function () use ( $which, $by_id, $within ) {

				$rows = $by_id
					? $this->locked( 'id = %d', array( (int) $which ), array( self::HELD, self::OFFER, self::SOLD ) )
					: $this->locked( 'token = %s', array( (string) $which ), array( self::HELD, self::OFFER ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				$done = $this->let_go( $rows, self::RELEASED );

				return is_wp_error( $done ) ? $done : $this->inside( $within, $rows, count( $rows ) );
			}
		);
	}

	/**
	 * Give back some pieces of a hold, held or sold (one of three tickets refunded).
	 *
	 * @param int   $hold_id Hold.
	 * @param int   $qty     Pieces.
	 * @param array $args    `within` as in take().
	 * @return int|\WP_Error Pieces left in the hold (0: it is now released). `gone` when it is not live or has fewer pieces.
	 */
	public function release_part( $hold_id, $qty, array $args = array() ) {

		$qty    = (int) $qty;
		$within = isset( $args['within'] ) ? $args['within'] : null;

		if ( $qty < 1 ) {
			return $this->error( 'invalid', 400 );
		}

		return $this->transaction(
			function () use ( $hold_id, $qty, $within ) {

				$rows = $this->locked( 'id = %d', array( $hold_id ), array( self::HELD, self::OFFER, self::SOLD ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				if ( ! $rows || (int) $rows[0]['qty'] < $qty ) {
					return $this->gone();
				}

				$left = (int) $rows[0]['qty'] - $qty;

				if ( 0 === $left ) {
					$done = $this->let_go( $rows, self::RELEASED );
					return is_wp_error( $done ) ? $done : $this->inside( $within, $rows, 0 );
				}

				$sold = self::SOLD === $rows[0]['status'];

				foreach ( $this->pool_rows( array( (int) $hold_id ) ) as $row ) {
					$units = (int) $row['units_each'] * $qty;
					if ( null === $rows[0]['starts_utc'] && false === $this->move( (int) $row['pool_id'], $sold ? 0 : -$units, $sold ? -$units : 0 ) ) {
						return $this->failed();
					}
				}

				if (
					false === $this->run( "UPDATE {$this->tables['holds']} SET qty = %d WHERE id = %d", $left, $hold_id )
					|| false === $this->run( "UPDATE {$this->tables['hold_pools']} SET qty = %d WHERE hold_id = %d", $left, $hold_id )
				) {
					return $this->failed();
				}

				$rows[0]['qty'] = $left;

				return $this->inside( $within, $rows, $left );
			}
		);
	}

	/**
	 * End the holds whose time is over (run it from a job, every few minutes). Taking places also
	 * does this by itself when a pool looks full.
	 *
	 * @param int   $limit Most holds in one go.
	 * @param int[] $pools Only holds of these pools.
	 * @return array[] The hold rows that ended, for a waiting list or a log.
	 */
	public function expire( $limit = 200, array $pools = array() ) {

		$now   = self::format( $this->now() );
		$limit = max( 1, (int) $limit );
		$pools = array_filter( array_map( 'intval', $pools ) );
		$ended = array();

		$sql = $pools
			? "SELECT DISTINCT h.id FROM {$this->tables['holds']} h INNER JOIN {$this->tables['hold_pools']} hp ON hp.hold_id = h.id WHERE h.status IN ('held','offer') AND h.expires_utc <= %s AND hp.pool_id IN (" . implode( ',', $pools ) . ') ORDER BY h.id LIMIT %d'
			: "SELECT id FROM {$this->tables['holds']} WHERE status IN ('held','offer') AND expires_utc <= %s ORDER BY id LIMIT %d";

		foreach ( (array) $this->db->get_col( $this->db->prepare( $sql, $now, $limit ) ) as $id ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table names from the plugin, ids cast to int.

			$hold = $this->expire_hold( (int) $id );

			if ( is_array( $hold ) ) {
				$ended[] = $hold;
			}
		}

		return $ended;
	}

	/**
	 * End one hold if its time is over.
	 *
	 * @param int $hold_id Hold.
	 * @return array|null|\WP_Error Its row, or null when it is not over.
	 */
	protected function expire_hold( $hold_id ) {

		return $this->transaction(
			function () use ( $hold_id ) {

				$rows = $this->locked( 'id = %d', array( $hold_id ), array( self::HELD, self::OFFER ) );

				if ( null === $rows ) {
					return $this->failed();
				}

				if ( ! $rows || $rows[0]['expires_utc'] > self::format( $this->now() ) ) {
					return null;
				}

				$done = $this->let_go( $rows, self::EXPIRED );

				return is_wp_error( $done ) ? $done : array_merge( $rows[0], array( 'status' => self::EXPIRED ) );
			}
		);
	}

	/* ---------------------------------------------------------------- reading */

	/**
	 * A hold row.
	 *
	 * @param int $hold_id Hold.
	 * @return array|null
	 */
	public function get( $hold_id ) {
		$row = $this->db->get_row( $this->db->prepare( "SELECT * FROM {$this->tables['holds']} WHERE id = %d", $hold_id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * The holds of a token, oldest first.
	 *
	 * @param string $token Token.
	 * @return array[]
	 */
	public function by_token( $token ) {
		return (array) $this->db->get_results( $this->db->prepare( "SELECT * FROM {$this->tables['holds']} WHERE token = %s ORDER BY id", (string) $token ), ARRAY_A );
	}

	/**
	 * Units left in counted pools. Holds that ran out but were not ended yet count as free.
	 *
	 * @param int[] $pool_ids Pools.
	 * @return array Pool id => units (null = no limit). A pool that does not exist is left out.
	 */
	public function available( array $pool_ids ) {

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $pool_ids ) ) ) );

		if ( ! $ids ) {
			return array();
		}

		$in   = implode( ',', $ids );
		$over = array();
		$out  = array();

		// phpcs:disable WordPress.DB.PreparedSQL -- Table names from the plugin, ids cast to int.
		foreach ( (array) $this->db->get_results(
			$this->db->prepare(
				"SELECT hp.pool_id, SUM(hp.units_each * hp.qty) units FROM {$this->tables['hold_pools']} hp INNER JOIN {$this->tables['holds']} h ON h.id = hp.hold_id WHERE hp.pool_id IN ({$in}) AND h.starts_utc IS NULL AND h.status IN ('held','offer') AND h.expires_utc <= %s GROUP BY hp.pool_id",
				self::format( $this->now() )
			),
			ARRAY_A
		) as $row ) {
			$over[ (int) $row['pool_id'] ] = (int) $row['units'];
		}

		foreach ( (array) $this->db->get_results( "SELECT id, capacity, sold, held FROM {$this->tables['pools']} WHERE id IN ({$in})", ARRAY_A ) as $row ) {
			$id         = (int) $row['id'];
			$out[ $id ] = null === $row['capacity'] ? null : max( 0, (int) $row['capacity'] - (int) $row['sold'] - (int) $row['held'] + ( isset( $over[ $id ] ) ? $over[ $id ] : 0 ) );
		}
		// phpcs:enable WordPress.DB.PreparedSQL

		return $out;
	}

	/**
	 * Units free during a whole time range.
	 *
	 * @param int    $pool_id    Pool.
	 * @param string $starts_utc Start.
	 * @param string $ends_utc   End.
	 * @return int|null Null = no limit. A pool that does not exist has 0.
	 */
	public function available_between( $pool_id, $starts_utc, $ends_utc ) {

		$row = $this->db->get_row( $this->db->prepare( "SELECT capacity, sold, held FROM {$this->tables['pools']} WHERE id = %d", $pool_id ), ARRAY_A );

		if ( ! $row ) {
			return 0;
		}

		if ( null === $row['capacity'] ) {
			return null;
		}

		$used = self::peak( (array) $this->overlapping( $pool_id, $starts_utc, $ends_utc, $this->now(), false ), $starts_utc, $ends_utc );

		return max( 0, (int) $row['capacity'] - (int) $row['sold'] - (int) $row['held'] - $used );
	}

	/**
	 * What is taken in a pool during a time range: `[ starts_utc, ends_utc, units ]` per hold, for a calendar.
	 *
	 * @param int    $pool_id    Pool.
	 * @param string $starts_utc Start.
	 * @param string $ends_utc   End.
	 * @return array[]
	 */
	public function busy( $pool_id, $starts_utc, $ends_utc ) {
		return (array) $this->overlapping( $pool_id, $starts_utc, $ends_utc, $this->now(), false );
	}

	/**
	 * Work out `sold` and `held` again from the hold rows, for the health page. Counters only differ
	 * after a database failure or a change by hand.
	 *
	 * @param int[] $pool_ids Pools.
	 * @return array|\WP_Error Pool id => `array( 'sold' => [ was, is ], 'held' => [ was, is ] )` for the pools that were wrong.
	 */
	public function recount( array $pool_ids ) {

		$ids = array_values( array_unique( array_filter( array_map( 'intval', $pool_ids ) ) ) );
		sort( $ids );

		return $this->transaction(
			function () use ( $ids ) {

				$fixed = array();

				foreach ( $ids as $id ) {

					$pool = $this->db->get_row( $this->db->prepare( "SELECT sold, held FROM {$this->tables['pools']} WHERE id = %d FOR UPDATE", $id ), ARRAY_A );

					if ( ! $pool ) {
						if ( Transaction::must_retry( $this->db ) ) {
							return $this->failed();
						}
						continue;
					}

					$real = array(
						'sold' => 0,
						'held' => 0,
					);

					foreach ( (array) $this->db->get_results(
						$this->db->prepare(
							"SELECT h.status, SUM(hp.units_each * hp.qty) units FROM {$this->tables['hold_pools']} hp INNER JOIN {$this->tables['holds']} h ON h.id = hp.hold_id WHERE hp.pool_id = %d AND h.starts_utc IS NULL AND h.status IN ('held','offer','sold') GROUP BY h.status LOCK IN SHARE MODE",
							$id
						),
						ARRAY_A
					) as $row ) {
						$real[ self::SOLD === $row['status'] ? 'sold' : 'held' ] += (int) $row['units'];
					}

					if ( Transaction::must_retry( $this->db ) ) {
						return $this->failed();
					}

					if ( $real['sold'] !== (int) $pool['sold'] || $real['held'] !== (int) $pool['held'] ) {

						if ( false === $this->run( "UPDATE {$this->tables['pools']} SET sold = %d, held = %d WHERE id = %d", $real['sold'], $real['held'], $id ) ) {
							return $this->failed();
						}

						$fixed[ $id ] = array(
							'sold' => array( (int) $pool['sold'], $real['sold'] ),
							'held' => array( (int) $pool['held'], $real['held'] ),
						);
					}
				}

				return $fixed;
			}
		);
	}

	/**
	 * A new token: 256 random bits, 43 letters, digits, `-` and `_`.
	 *
	 * @return string
	 */
	public static function token() {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe random token.
	}

	/* ---------------------------------------------------------------- inside */

	/**
	 * Clean lines.
	 *
	 * @param mixed $lines Lines.
	 * @return array[]|\WP_Error
	 */
	protected function lines( $lines ) {

		$out = array();

		foreach ( (array) $lines as $line ) {

			$qty   = isset( $line['qty'] ) ? (int) $line['qty'] : 0;
			$from  = isset( $line['starts_utc'] ) ? (string) $line['starts_utc'] : '';
			$to    = isset( $line['ends_utc'] ) ? (string) $line['ends_utc'] : '';
			$pools = array();

			foreach ( isset( $line['pools'] ) ? (array) $line['pools'] : array() as $pool => $units ) {

				if ( (int) $pool < 1 || (int) $units < 1 ) {
					return $this->error( 'invalid', 400 );
				}

				$pools[ (int) $pool ] = (int) $units;
			}

			$time = '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/';

			if ( $qty < 1 || ( '' !== $from . $to && ( ! preg_match( $time, $from ) || ! preg_match( $time, $to ) || $from >= $to ) ) ) {
				return $this->error( 'invalid', 400 );
			}

			ksort( $pools );

			$out[] = array(
				'qty'        => $qty,
				'pools'      => $pools,
				'starts_utc' => '' === $from ? null : $from,
				'ends_utc'   => '' === $to ? null : $to,
				'data'       => isset( $line['data'] ) ? (array) $line['data'] : array(),
			);
		}

		return $out ? $out : $this->error( 'invalid', 400 );
	}

	/**
	 * Hold rows, locked, in ascending id order. Null when the database failed.
	 *
	 * @param string   $where  Condition with placeholders.
	 * @param array    $values Values.
	 * @param string[] $status Only these states.
	 * @return array[]|null
	 */
	protected function locked( $where, array $values, array $status = array() ) {

		$state = $status ? " AND status IN ('" . implode( "','", $status ) . "')" : '';
		$rows  = $this->db->get_results( $this->db->prepare( "SELECT * FROM {$this->tables['holds']} WHERE {$where}{$state} ORDER BY id FOR UPDATE", $values ), ARRAY_A ); // phpcs:ignore WordPress.DB -- Conditions written in this class.

		return ! is_array( $rows ) || Transaction::must_retry( $this->db ) ? null : $rows;
	}

	/**
	 * Pool rows of holds, in ascending pool order.
	 *
	 * @param int[] $hold_ids Holds.
	 * @return array[]
	 */
	protected function pool_rows( array $hold_ids ) {

		$sql  = "SELECT hold_id, pool_id, units_each, qty FROM {$this->tables['hold_pools']} WHERE hold_id IN (" . implode( ',', array_map( 'intval', $hold_ids ) ) . ') ORDER BY pool_id, hold_id';
		$rows = (array) $this->db->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Table name from the plugin, ids cast to int.

		// Nothing: inside an older transaction the rows may be newer than what it sees, a locking read shows them.
		return $rows ? $rows : (array) $this->db->get_results( $sql . ' LOCK IN SHARE MODE', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- As above.
	}

	/**
	 * Inside a transaction: end locked holds and give their units back.
	 *
	 * @param array[] $rows   Hold rows.
	 * @param string  $status New state.
	 * @return true|\WP_Error
	 */
	protected function let_go( array $rows, $status ) {

		if ( ! $rows ) {
			return true;
		}

		$states  = array_column( $rows, 'status', 'id' );
		$starts  = array_column( $rows, 'starts_utc', 'id' );
		$changes = array();

		foreach ( $this->pool_rows( array_keys( $states ) ) as $row ) {

			$id = $row['hold_id'];

			if ( null !== $starts[ $id ] ) {
				continue;
			}

			$key = self::SOLD === $states[ $id ] ? 'sold' : 'held';

			$changes[ (int) $row['pool_id'] ][ $key ] = ( isset( $changes[ (int) $row['pool_id'] ][ $key ] ) ? $changes[ (int) $row['pool_id'] ][ $key ] : 0 ) + (int) $row['units_each'] * (int) $row['qty'];
		}

		ksort( $changes );

		foreach ( $changes as $pool => $change ) {
			if ( false === $this->move( $pool, isset( $change['held'] ) ? -$change['held'] : 0, isset( $change['sold'] ) ? -$change['sold'] : 0 ) ) {
				return $this->failed();
			}
		}

		$done = $this->run( "UPDATE {$this->tables['holds']} SET status = %s WHERE id IN (" . implode( ',', array_map( 'intval', array_keys( $states ) ) ) . ')', $status );

		return false === $done ? $this->failed() : true;
	}

	/**
	 * Move the counters of a pool (never below zero).
	 *
	 * @param int $pool Pool.
	 * @param int $held Change of held.
	 * @param int $sold Change of sold.
	 * @return int|false
	 */
	protected function move( $pool, $held, $sold ) {

		$version = $this->options['versioned'] ? ', version = version + 1' : '';
		$set     = array();

		foreach ( array(
			'held' => (int) $held,
			'sold' => (int) $sold,
		) as $column => $change ) {
			if ( $change > 0 ) {
				$set[] = "{$column} = {$column} + {$change}";
			} elseif ( $change < 0 ) {
				$less  = -$change;
				$set[] = "{$column} = CASE WHEN {$column} >= {$less} THEN {$column} - {$less} ELSE 0 END";
			}
		}

		return $set ? $this->run( "UPDATE {$this->tables['pools']} SET " . implode( ', ', $set ) . "{$version} WHERE id = %d", $pool ) : 0;
	}

	/**
	 * Claims by time that touch a range: `[ start, end, units ]`.
	 *
	 * @param int    $pool   Pool.
	 * @param string $from   Start.
	 * @param string $to     End.
	 * @param int    $now    Now: holds that ran out by then are free.
	 * @param bool   $latest Read what is committed right now (inside a transaction), not a snapshot.
	 * @return array[]|null Null when the database failed.
	 */
	protected function overlapping( $pool, $from, $to, $now, $latest ) {

		$lock = $latest ? ' LOCK IN SHARE MODE' : '';
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT h.starts_utc, h.ends_utc, hp.units_each * hp.qty units FROM {$this->tables['hold_pools']} hp INNER JOIN {$this->tables['holds']} h ON h.id = hp.hold_id WHERE hp.pool_id = %d AND h.starts_utc < %s AND h.ends_utc > %s AND (h.status = 'sold' OR (h.status IN ('held','offer') AND h.expires_utc > %s)) ORDER BY h.starts_utc, h.id{$lock}", // phpcs:ignore WordPress.DB.PreparedSQL -- Table names from the plugin.
				$pool,
				$to,
				$from,
				self::format( $now )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) || ( $latest && Transaction::must_retry( $this->db ) ) ) {
			return null;
		}

		return array_map(
			function ( $row ) {
				return array( $row['starts_utc'], $row['ends_utc'], (int) $row['units'] );
			},
			$rows
		);
	}

	/**
	 * Most units in use at one moment within a range. Back to back is not an overlap.
	 *
	 * @param array[] $claims `[ start, end, units ]`.
	 * @param string  $from   Start.
	 * @param string  $to     End.
	 * @return int
	 */
	public static function peak( array $claims, $from, $to ) {

		$steps = array();

		foreach ( $claims as $claim ) {

			if ( $claim[0] >= $to || $claim[1] <= $from ) {
				continue;
			}

			$start           = max( $claim[0], $from );
			$steps[ $start ] = ( isset( $steps[ $start ] ) ? $steps[ $start ] : 0 ) + $claim[2];

			$steps[ $claim[1] ] = ( isset( $steps[ $claim[1] ] ) ? $steps[ $claim[1] ] : 0 ) - $claim[2];
		}

		ksort( $steps );

		$now  = 0;
		$most = 0;

		foreach ( $steps as $change ) {
			$now += $change;
			$most = max( $most, $now );
		}

		return $most;
	}

	/**
	 * The answer for a request that does not fit: how many pieces each line could still have.
	 *
	 * @param array[] $lines Lines.
	 * @return \WP_Error
	 */
	protected function full( array $lines ) {

		$ids = array();

		foreach ( $lines as $line ) {
			$ids = array_merge( $ids, array_keys( $line['pools'] ) );
		}

		$counted = $this->available( $ids );
		$left    = $counted;
		$short   = array();
		$pools   = array();

		foreach ( $lines as $i => $line ) {

			$fits = null;

			foreach ( $line['pools'] as $pool => $units ) {

				if ( null === $line['starts_utc'] ) {
					$free = array_key_exists( $pool, $left ) ? $left[ $pool ] : 0;
				} else {
					$free = $this->available_between( $pool, $line['starts_utc'], $line['ends_utc'] );
				}

				if ( null === $free ) {
					continue;
				}

				$can  = (int) floor( $free / $units );
				$fits = null === $fits ? $can : min( $fits, $can );

				if ( $can < $line['qty'] ) {
					$pools[ $pool ] = $free;
				}
			}

			if ( null !== $fits && $fits < $line['qty'] ) {
				$short[ $i ] = $fits;
				continue;
			}

			// The lines before leave less for the next ones.
			if ( null === $line['starts_utc'] ) {
				foreach ( $line['pools'] as $pool => $units ) {
					if ( isset( $left[ $pool ] ) ) {
						$left[ $pool ] -= $units * $line['qty'];
					}
				}
			}
		}

		return $this->error(
			'full',
			409,
			array(
				'lines' => $short,
				'pools' => $pools,
			)
		);
	}

	/**
	 * Run the plugin's own step inside the transaction.
	 *
	 * @param callable|null $within Step.
	 * @param array[]       $rows   Hold rows.
	 * @param mixed         $result Result when it agrees.
	 * @return mixed|\WP_Error
	 */
	protected function inside( $within, array $rows, $result ) {

		if ( ! is_callable( $within ) ) {
			return $result;
		}

		$answer = call_user_func( $within, $rows, $this->db );

		return is_wp_error( $answer ) ? $answer : $result;
	}

	/**
	 * Run a write.
	 *
	 * @param string $sql       SQL with placeholders.
	 * @param mixed  ...$values Values.
	 * @return int|false Affected rows.
	 */
	protected function run( $sql, ...$values ) {
		return $this->db->query( $this->db->prepare( $sql, $values ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared here.
	}

	/**
	 * One transaction with retries.
	 *
	 * @param callable $work Work.
	 * @return mixed|\WP_Error
	 */
	protected function transaction( $work ) {

		$result = Transaction::run( $this->db, $work, $this->options['attempts'] );

		if ( is_wp_error( $result ) && in_array( $result->get_error_code(), array( 'busy', 'failed' ), true ) ) {
			return 'busy' === $result->get_error_code() ? $this->error( 'busy', 503 ) : $this->error( 'failed', 500 );
		}

		return $result;
	}

	/**
	 * Now, as a UTC timestamp.
	 *
	 * @return int
	 */
	protected function now() {

		if ( is_callable( $this->options['clock'] ) ) {
			return (int) call_user_func( $this->options['clock'] );
		}

		return (int) strtotime( $this->db->get_var( 'SELECT UTC_TIMESTAMP()' ) . ' UTC' );
	}

	/**
	 * An end: seconds from now, or a UTC time.
	 *
	 * @param int|string $value Value.
	 * @param int        $now   Now.
	 * @return string
	 */
	protected function moment( $value, $now ) {
		return is_numeric( $value ) ? self::format( $now + (int) $value ) : (string) $value;
	}

	/**
	 * UTC time as text.
	 *
	 * @param int $ts Timestamp.
	 * @return string
	 */
	protected static function format( $ts ) {
		return gmdate( 'Y-m-d H:i:s', $ts );
	}

	/**
	 * The hold ended.
	 *
	 * @return \WP_Error
	 */
	protected function gone() {
		return $this->error( 'gone', 410 );
	}

	/**
	 * A database error inside the transaction.
	 *
	 * @return \WP_Error
	 */
	protected function failed() {
		return new \WP_Error( 'failed', (string) $this->db->last_error );
	}

	/**
	 * Error with a sentence a customer can read.
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @param array  $data   More data.
	 * @return \WP_Error
	 */
	protected function error( $code, $status, array $data = array() ) {

		$messages = array(
			'full'    => __( 'There are not enough places left.', 'xt-framework' ),
			'gone'    => __( 'These places are no longer held.', 'xt-framework' ),
			'limit'   => __( 'The time cannot be extended any more.', 'xt-framework' ),
			'busy'    => __( 'It is very busy right now. Please try again.', 'xt-framework' ),
			'invalid' => __( 'This request is not valid.', 'xt-framework' ),
			'failed'  => __( 'Something went wrong. Please try again.', 'xt-framework' ),
		);

		return new \WP_Error( $code, $messages[ $code ], array_merge( array( 'status' => $status ), $data ) );
	}
}
