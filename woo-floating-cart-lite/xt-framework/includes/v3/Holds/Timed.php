<?php
/**
 * Holds by time: people, rooms and things, each claim with its own time range.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Holds;

use XTFW\Busy;
use XTFW\Holds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The engine of Holds for bookings. A line (one booking) has needs; each need takes units of one pool, or
 * of one of several pools, in its own time range, and the claim row remembers which pool and which unit
 * numbers. Taking, moving, selling, taking again and giving back work on a whole token at once.
 *
 *     $engine = new Timed( $wpdb, array( 'pools' => …, 'holds' => …, 'hold_pools' => … ), array( 'slug' => 'my-plugin' ) );
 *     $taken  = $engine->take( array(
 *         'expires' => 900,
 *         'lines'   => array( array( 'needs' => array(
 *             array( 'need' => 'staff', 'any' => array( 12, 15 ), 'starts_utc' => …, 'ends_utc' => … ),
 *             array( 'need' => 'room', 'any' => array( 3 ), 'starts_utc' => …, 'ends_utc' => … ),
 *         ) ) ),
 *     ) );
 *
 * One rule makes it safe: **whoever reads or changes the claims of a pool in order to decide something has the
 * row of that pool locked**, in every method here, in ascending id order, before the first read. So what it
 * reads afterwards is the latest there is. Inside a transaction somebody else opened, the picture may be
 * older than the lock: there every read is a locking read, which always shows the latest.
 * A lock that is not obtained in time gives `busy` and nothing is written.
 *
 * Tables as in Holds, except: the claims (`hold_pools`) also have `seq`, `starts_utc`, `ends_utc`, `unit_nos`
 * (text, 190), `need` (40) and `capacity` (NULL), PRIMARY(hold_id, pool_id, seq), KEY(pool_id, ends_utc, starts_utc);
 * the holds have `block_kind`, `block_key` and `note`. `sold` and `held` of a pool stay 0: a time decides, not a counter.
 */
class Timed extends Holds {

	/**
	 * Units of a claim that takes everything there is.
	 */
	const WHOLE = Planner::WHOLE;

	/**
	 * Working inside somebody else's transaction.
	 *
	 * @var bool
	 */
	protected $nested = false;

	/**
	 * Transactions of this object that are open.
	 *
	 * @var int
	 */
	protected $depth = 0;

	/**
	 * Constructor.
	 *
	 * @param object $db      The database, `$wpdb`.
	 * @param array  $tables  Full table names: `pools`, `holds`, `hold_pools`.
	 * @param array  $options {
	 *     Those of Holds, and these.
	 *
	 *     @type int      $lock_wait Seconds one lock may be waited for (default 2; 0 = as long as the database allows).
	 *     @type int      $patience  Seconds after which no new try starts (default 4).
	 *     @type string   $slug      This plugin's slug, for Busy.
	 *     @type callable $shared    Gets pool ids; returns pool id => name or names of Busy (`user:12`) for the pools other
	 *                               plugins may use too. They are locked and asked for there as well.
	 * }
	 */
	public function __construct( $db, array $tables, array $options = array() ) {
		parent::__construct(
			$db,
			$tables,
			array_merge(
				array(
					'attempts'  => 8,
					'lock_wait' => 2,
					'patience'  => 4,
					'slug'      => '',
					'shared'    => null,
				),
				$options
			)
		);
	}

	/* ---------------------------------------------------------------- taking */

	/**
	 * Take what one or more lines need: all of it, or nothing.
	 *
	 * @param array $request {
	 *     What to take.
	 *
	 *     @type array[]    $lines   Lines. Each: `needs`, and optionally `qty` (pieces, default 1), `starts_utc` + `ends_utc` (of the
	 *                               booking; default from the first to the last need) and `data` (more columns of the hold row).
	 *                               A need: `any` (pool ids), `starts_utc`, `ends_utc`, and optionally `need` (id), `units` per piece (1),
	 *                               `named` (give unit numbers), `unit_nos` (exactly these), `capacity` (units there are
	 *                               then, when not the pool's own), `same` (needs with the same label get the same pool).
	 *     @type int|string $expires Seconds from now, or a UTC time (default 900 seconds).
	 *     @type string     $token   Add to an existing token (default: a new one).
	 *     @type string     $status  `held` (default), `offer` or `sold`.
	 *     @type array      $order   With `sold`: `source`, `id`, `item_id`.
	 *     @type array      $data    More columns for every hold row.
	 *     @type callable   $choose  Picks a pool under the lock: gets the free ones (pool id => `free`, `unit_nos`, `row`), the need, and the picks so far.
	 *     @type bool       $force   Take it also when it is full (an import, the shop's own decision); see `clash` in the answer.
	 *     @type callable   $within  Called inside the transaction with the new rows. A WP_Error undoes everything.
	 * }
	 * @return array|\WP_Error `token`, `expires_utc`, `holds` (rows with `claims`, one per line, same order), `clash`. Errors as in Holds; `full` has
	 *                         `needs` (list of `line`, `need`, `pools`: pool id => units free) and `lines` (index => pieces that fit).
	 */
	public function take( array $request ) {

		$lines = $this->lines( isset( $request['lines'] ) ? $request['lines'] : array() );

		if ( is_wp_error( $lines ) ) {
			return $lines;
		}

		$token  = isset( $request['token'] ) && '' !== (string) $request['token'] ? (string) $request['token'] : self::token();
		$status = isset( $request['status'] ) && in_array( $request['status'], array( self::OFFER, self::SOLD ), true ) ? $request['status'] : self::HELD;
		$pools  = self::pools_of( $lines );
		$names  = $this->names( $pools );
		$within = isset( $request['within'] ) ? $request['within'] : null;

		return $this->transaction(
			function () use ( $request, $lines, $token, $status, $pools, $names, $within ) {

				$rows = $this->lock( $pools, $names );

				// Before any other query: that would wipe out why.
				if ( null === $rows ) {
					return $this->failed();
				}

				$now   = $this->now();
				$picks = $this->plan( $lines, $rows, $names, $now, $request );

				if ( is_wp_error( $picks ) ) {
					return $picks;
				}

				$until = self::SOLD === $status ? self::format( $now ) : $this->moment( isset( $request['expires'] ) ? $request['expires'] : 900, $now );
				$holds = array();

				foreach ( $lines as $i => $line ) {

					$row = array_merge(
						isset( $request['data'] ) ? (array) $request['data'] : array(),
						$line['data'],
						self::SOLD === $status ? self::order_columns( isset( $request['order'] ) ? (array) $request['order'] : array() ) : array(),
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

					$row = $this->add( $row, $line, $picks[ $i ] );

					if ( ! $row ) {
						return $this->failed();
					}

					$holds[] = $row;
				}

				return $this->finish(
					$holds,
					self::claimed_pools( $holds ),
					! empty( $request['force'] ),
					$within,
					array(
						'token'       => $token,
						'expires_utc' => $until,
						'holds'       => $holds,
						'clash'       => array(),
					)
				);
			}
		);
	}

	/**
	 * Would these lines fit right now. Nothing is taken or locked: only take() decides.
	 *
	 * @param array[] $lines Lines as in take().
	 * @param array   $args  `except` (token, hold id or ids not to count), `choose`.
	 * @return array|\WP_Error `lines`: index => list of `need`, `pool_id`, `unit_nos`; or `full`.
	 */
	public function check( array $lines, array $args = array() ) {

		$lines = $this->lines( $lines );

		if ( is_wp_error( $lines ) ) {
			return $lines;
		}

		$pools = self::pools_of( $lines );
		$rows  = $this->read( "SELECT * FROM {$this->tables['pools']} WHERE id IN (" . implode( ',', $pools ) . ')' );
		$own   = isset( $args['except'] ) ? $this->members( $args['except'] ) : array( 'holds' => array() );

		if ( null === $rows || null === $own ) {
			return $this->error( 'failed', 500 );
		}

		$picks = $this->plan( $lines, array_column( $rows, null, 'id' ), $this->names( $pools ), $this->now(), $args, $own['holds'] );

		if ( is_wp_error( $picks ) ) {
			return 'failed' === $picks->get_error_code() ? $this->error( 'failed', 500 ) : $picks;
		}

		return array( 'lines' => $picks );
	}

	/**
	 * Take the places of ended holds once more (a payment that came late, a line put back in the cart): all of them, or
	 * nothing. The same rows come back to life. Holds of the token that never ended stay as they are, or are sold with the rest.
	 *
	 * A token means every hold that was not given back; when all were (an order that was cancelled), it means those.
	 *
	 * @param string|int|int[] $which Token, hold id, or hold ids.
	 * @param array            $args  `expires` (default 900), `sell` (true: sold at once), `order` and `items` as in sell(), `within`, `choose`, `force`,
	 *                                `lines` (hold id => line: choose anew), `strict` (the same unit numbers or nothing; default: others will do).
	 * @return array|\WP_Error Rows with `claims`; one row for a hold id. `gone` when there is nothing to take again, `full` when a place is taken.
	 */
	public function retake( $which, array $args = array() ) {

		$given = $this->given_lines( $args );

		if ( is_wp_error( $given ) ) {
			return $given;
		}

		$single = self::is_id( $which );
		$result = $this->on(
			$which,
			self::pools_of( $given ),
			function ( array $holds, array $rows, array $names ) use ( $which, $args, $given ) {

				$now   = $this->now();
				$sell  = ! empty( $args['sell'] );
				$order = isset( $args['order'] ) ? (array) $args['order'] : array();
				$holds = array_filter( $holds, array( $this, 'is_booking' ) );

				if ( ! self::is_ids( $which ) ) {
					$kept  = array_filter(
						$holds,
						function ( $hold ) {
							return self::RELEASED !== $hold['status'];
						}
					);
					$holds = $kept ? $kept : $holds;
				}

				$lines = array();

				foreach ( $holds as $id => $hold ) {

					if ( self::SOLD === $hold['status'] ) {
						if ( ! self::same_order( $hold, $order ) ) {
							return $this->gone();
						}
					} elseif ( ! $this->live( $hold, $now ) ) {

						$lines[ $id ] = isset( $given[ $id ] ) ? $given[ $id ] : self::line_of( $hold, ! empty( $args['strict'] ) );

						if ( ! $lines[ $id ]['needs'] ) {
							return $this->gone();
						}
					}
				}

				if ( ! $holds || ( ! $lines && ! $sell ) ) {
					return $this->gone();
				}

				$picks = $lines ? $this->plan( $lines, $rows, $names, $now, $args, array_keys( $lines ) ) : array();

				if ( is_wp_error( $picks ) ) {
					return $picks;
				}

				$until = $this->moment( isset( $args['expires'] ) ? $args['expires'] : 900, $now );

				foreach ( $holds as $id => $hold ) {

					if ( self::SOLD === $hold['status'] ) {
						continue;
					}

					$set = $sell
						? array( 'status' => self::SOLD ) + self::order_columns( $order, isset( $args['items'][ $id ] ) ? $args['items'][ $id ] : null )
						: array(
							'status'      => self::OFFER === $hold['status'] ? self::OFFER : self::HELD,
							'expires_utc' => max( $until, isset( $lines[ $id ] ) ? '' : $hold['expires_utc'] ),
						);

					$hold = $this->change( $hold, $set, isset( $lines[ $id ] ) ? $lines[ $id ] : null, isset( $lines[ $id ] ) ? $picks[ $id ] : array() );

					if ( ! $hold ) {
						return $this->failed();
					}

					$holds[ $id ] = $hold;
				}

				$holds = array_values( $holds );

				return $this->finish( $holds, self::claimed_pools( $holds ), false, isset( $args['within'] ) ? $args['within'] : null, $holds );
			}
		);

		return $single && ! is_wp_error( $result ) ? $result[0] : $result;
	}

	/**
	 * Move live or sold holds to another time or pool in one step: the new place is taken and the old one given back
	 * together, or nothing changes. What the holds have now is not counted against them, so a small shift works
	 * in a full diary, and two bookings can change places.
	 *
	 * @param array[] $to   Hold id => new line, as in take().
	 * @param array   $args `within`, `choose`, `force` (then ask clashes()).
	 * @return array[]|\WP_Error Rows with `claims` and `old_claims`, in the order given. `gone` when one of them is not live.
	 */
	public function move_holds( array $to, array $args = array() ) {

		$lines = $this->lines( $to );

		if ( is_wp_error( $lines ) ) {
			return $lines;
		}

		return $this->on(
			array_keys( $lines ),
			self::pools_of( $lines ),
			function ( array $holds, array $rows, array $names ) use ( $lines, $args ) {

				$now = $this->now();

				foreach ( $lines as $id => $line ) {

					if ( ! isset( $holds[ $id ] ) || ! $this->is_booking( $holds[ $id ] ) || ! $this->live( $holds[ $id ], $now ) ) {
						return $this->gone();
					}

					foreach ( $line['needs'] as $i => $need ) {
						foreach ( $holds[ $id ]['claims'] as $claim ) {
							if ( $claim['need'] === $need['need'] ) {
								$lines[ $id ]['needs'][ $i ]['now'][]  = $claim['pool_id'];
								$lines[ $id ]['needs'][ $i ]['prefer'] = array_merge( $lines[ $id ]['needs'][ $i ]['prefer'], $claim['unit_nos'] );
							}
						}
					}
				}

				$picks = $this->plan( $lines, $rows, $names, $now, $args, array_keys( $lines ) );

				if ( is_wp_error( $picks ) ) {
					return $picks;
				}

				$moved   = array();
				$touched = self::claimed_pools( $holds );

				foreach ( $lines as $id => $line ) {

					$old  = $holds[ $id ]['claims'];
					$hold = $this->change( $holds[ $id ], $line['data'], $line, $picks[ $id ] );

					if ( ! $hold ) {
						return $this->failed();
					}

					$hold['old_claims'] = $old;
					$moved[]            = $hold;
				}

				return $this->finish( $moved, array_merge( $touched, self::claimed_pools( $moved ) ), false, isset( $args['within'] ) ? $args['within'] : null, $moved );
			}
		);
	}

	/* ---------------------------------------------------------------- the life of a hold */

	/**
	 * More time for live holds.
	 *
	 * @param string|int|int[] $which   Token, hold id, or hold ids.
	 * @param int|string       $expires Seconds from now, or a UTC time. Never shortens.
	 * @param bool             $count   Count towards `max_extends`.
	 * @return string|\WP_Error New end (UTC). `gone` when none is live, `limit` when it was extended often enough.
	 */
	public function extend( $which, $expires = 900, $count = true ) {

		return $this->on(
			$which,
			array(),
			function ( array $holds ) use ( $expires, $count ) {

				$now  = $this->now();
				$end  = '';
				$live = array();

				foreach ( $holds as $id => $hold ) {

					if ( self::SOLD === $hold['status'] || ! $this->live( $hold, $now ) ) {
						continue;
					}

					if ( $count && (int) $hold['extended'] >= $this->options['max_extends'] ) {
						return $this->error( 'limit', 409 );
					}

					$live[] = $id;
					$end    = max( $end, $hold['expires_utc'] );
				}

				if ( ! $live ) {
					return $this->gone();
				}

				$end = max( $end, $this->moment( $expires, $now ) );

				foreach ( $live as $id ) {
					if ( false === $this->run( "UPDATE {$this->tables['holds']} SET expires_utc = %s, extended = extended + %d WHERE id = %d", $end, $count ? 1 : 0, $id ) ) {
						return $this->failed();
					}
				}

				return $end;
			}
		);
	}

	/**
	 * Tie live holds to an order.
	 *
	 * @param string|int|int[] $which    Token, hold id, or hold ids.
	 * @param string           $source   Order source.
	 * @param int              $order_id Order.
	 * @param array            $args     `expires` (never shortens), `items` (hold id => order item id).
	 * @return int|\WP_Error How many were tied; `gone` when none is live.
	 */
	public function attach_order( $which, $source, $order_id, array $args = array() ) {

		return $this->on(
			$which,
			array(),
			function ( array $holds ) use ( $source, $order_id, $args ) {

				$now   = $this->now();
				$until = isset( $args['expires'] ) ? $this->moment( $args['expires'], $now ) : '';
				$tied  = 0;
				$order = array(
					'source' => (string) $source,
					'id'     => (int) $order_id,
				);

				foreach ( $holds as $id => $hold ) {

					if ( self::SOLD === $hold['status'] || ! $this->live( $hold, $now ) ) {
						continue;
					}

					$set = array( 'expires_utc' => max( $hold['expires_utc'], $until ) ) + self::order_columns( $order, isset( $args['items'][ $id ] ) ? $args['items'][ $id ] : null );

					if ( ! $this->change( $hold, $set ) ) {
						return $this->failed();
					}

					++$tied;
				}

				return $tied ? $tied : $this->gone();
			}
		);
	}

	/**
	 * Turn holds into a sale: all of them, or none. Repeats are safe.
	 *
	 * @param string|int|int[] $which Token (what was given back before is left out), hold id, or hold ids.
	 * @param array            $order `source`, `id`, `item_id`.
	 * @param array            $args  `items` (hold id => order item id), `within`.
	 * @return true|\WP_Error `gone` when one of them ended: then nothing is sold, see retake().
	 */
	public function sell( $which, array $order = array(), array $args = array() ) {

		return $this->on(
			$which,
			array(),
			function ( array $holds ) use ( $which, $order, $args ) {

				$now   = $this->now();
				$found = 0;
				$sold  = array();

				if ( self::is_ids( $which ) && count( $holds ) < count( self::ids( $which ) ) ) {
					return $this->gone();
				}

				foreach ( $holds as $id => $hold ) {

					if ( self::RELEASED === $hold['status'] && ! self::is_ids( $which ) ) {
						continue;
					}

					++$found;

					if ( self::SOLD === $hold['status'] && $this->is_booking( $hold ) && self::same_order( $hold, $order ) ) {
						continue;
					}

					if ( self::SOLD === $hold['status'] || ! $this->live( $hold, $now ) ) {
						return $this->gone();
					}

					$sold[] = array( $hold, array( 'status' => self::SOLD ) + self::order_columns( $order, isset( $args['items'][ $id ] ) ? $args['items'][ $id ] : null ) );
				}

				if ( ! $found ) {
					return $this->gone();
				}

				if ( ! $sold ) {
					return true;
				}

				foreach ( $sold as $i => $one ) {
					$sold[ $i ] = $this->change( $one[0], $one[1] );
					if ( ! $sold[ $i ] ) {
						return $this->failed();
					}
				}

				return $this->finish( $sold, self::claimed_pools( $sold ), false, isset( $args['within'] ) ? $args['within'] : null, true );
			}
		);
	}

	/**
	 * Give places back. A token gives back what is held or offered; hold ids also what is sold.
	 *
	 * @param string|int|int[] $which Token, hold id, or hold ids.
	 * @param array            $args  `within` (gets the rows with their `claims`).
	 * @return int|\WP_Error Holds released (0 = nothing was held).
	 */
	public function release( $which, array $args = array() ) {
		return $this->end( $which, self::RELEASED, isset( $args['within'] ) ? $args['within'] : null );
	}

	/**
	 * Give back some pieces of a hold, held or sold.
	 *
	 * @param int   $hold_id Hold.
	 * @param int   $qty     Pieces.
	 * @param array $args    `within`.
	 * @return int|\WP_Error Pieces left (0: it is now released). `gone` when it is not live or has fewer pieces.
	 */
	public function release_part( $hold_id, $qty, array $args = array() ) {

		$qty = (int) $qty;

		if ( $qty < 1 ) {
			return $this->error( 'invalid', 400 );
		}

		$within = isset( $args['within'] ) ? $args['within'] : null;

		return $this->on(
			(int) $hold_id,
			array(),
			function ( array $holds ) use ( $qty, $within ) {

				$hold = reset( $holds );

				if ( ! $hold || ! in_array( $hold['status'], array( self::HELD, self::OFFER, self::SOLD ), true ) || (int) $hold['qty'] < $qty ) {
					return $this->gone();
				}

				$left  = (int) $hold['qty'] - $qty;
				$pools = self::claimed_pools( array( $hold ) );

				if ( ! $left ) {
					$hold = $this->change( $hold, array( 'status' => self::RELEASED ) );
					return $hold ? $this->finish( array( $hold ), $pools, false, $within, 0 ) : $this->failed();
				}

				foreach ( $hold['claims'] as $i => $claim ) {

					$hold['claims'][ $i ]['qty']      = $left;
					$hold['claims'][ $i ]['units']    = $claim['units_each'] * $left;
					$hold['claims'][ $i ]['unit_nos'] = array_slice( $claim['unit_nos'], 0, $claim['units_each'] * $left );

					if ( false === $this->run( "UPDATE {$this->tables['hold_pools']} SET qty = %d, unit_nos = %s WHERE hold_id = %d AND pool_id = %d AND seq = %d", $left, self::pack( $hold['claims'][ $i ]['unit_nos'] ), $hold['id'], $claim['pool_id'], $claim['seq'] ) ) {
						return $this->failed();
					}
				}

				$hold = $this->change( $hold, array( 'qty' => $left ) );

				return $hold ? $this->finish( array( $hold ), $pools, false, $within, $left ) : $this->failed();
			}
		);
	}

	/**
	 * End one hold if its time is over.
	 *
	 * @param int $hold_id Hold.
	 * @return array|null|\WP_Error Its row, or null when it is not over.
	 */
	protected function expire_hold( $hold_id ) {

		return $this->on(
			(int) $hold_id,
			array(),
			function ( array $holds ) {

				$hold = reset( $holds );

				if ( ! $hold || ! in_array( $hold['status'], array( self::HELD, self::OFFER ), true ) || $this->live( $hold, $this->now() ) ) {
					return null;
				}

				$hold = $this->change( $hold, array( 'status' => self::EXPIRED ) );

				return $hold ? $this->finish( array( $hold ), self::claimed_pools( array( $hold ) ), false, null, $hold ) : $this->failed();
			}
		);
	}

	/* ---------------------------------------------------------------- blocks */

	/**
	 * Close a pool, or some of its units, for a time: a repair, a busy time from an outside calendar. It always
	 * succeeds, also over bookings, and counts from then on.
	 *
	 * @param int    $pool_id Pool.
	 * @param string $from    UTC.
	 * @param string $to      UTC.
	 * @param array  $args    `units` (0 or left out: everything), `unit_nos`, `kind` (default `repair`), `key` (the same kind, key and pool: replaced), `note`,
	 *                        `data` (more columns), `within`.
	 * @return array|\WP_Error `hold` (row with `claims`) and `clash` as in clashes(): the bookings that are in the way.
	 */
	public function block( $pool_id, $from, $to, array $args = array() ) {

		$numbers = isset( $args['unit_nos'] ) ? self::numbers( $args['unit_nos'] ) : array();
		$units   = $numbers ? count( $numbers ) : ( empty( $args['units'] ) ? self::WHOLE : (int) $args['units'] );
		$kind    = isset( $args['kind'] ) && '' !== (string) $args['kind'] ? substr( (string) $args['kind'], 0, 12 ) : 'repair';
		$key     = self::key( isset( $args['key'] ) ? $args['key'] : '' );
		$lines   = $this->lines(
			array(
				array(
					'needs' => array(
						array(
							'need'       => $kind,
							'any'        => array( $pool_id ),
							'units'      => $units,
							'unit_nos'   => $numbers,
							'starts_utc' => $from,
							'ends_utc'   => $to,
						),
					),
				),
			)
		);

		if ( is_wp_error( $lines ) ) {
			return $this->error( 'invalid', 400 );
		}

		$pick = array(
			array(
				'need'     => $kind,
				'pool_id'  => (int) $pool_id,
				'unit_nos' => $numbers,
			),
		);

		return $this->on(
			array(
				'kind' => $kind,
				'key'  => $key,
				'pool' => (int) $pool_id,
			),
			array( (int) $pool_id ),
			function ( array $holds, array $rows ) use ( $args, $lines, $pick, $kind, $key, $pool_id, $from, $to ) {

				if ( ! $rows ) {
					return $this->gone();
				}

				$now = self::format( $this->now() );
				$set = array_merge(
					isset( $args['data'] ) ? (array) $args['data'] : array(),
					array(
						'block_kind' => $kind,
						'block_key'  => $key,
						// A title from an outside calendar must never be the reason that its time stays free.
						'note'       => isset( $args['note'] ) ? self::text( $args['note'] ) : '',
					)
				);

				$hold = '' === $key ? null : array_shift( $holds );

				if ( $hold ) {

					$claim = $hold['claims'] ? $hold['claims'][0] : null;
					$same  = $claim && $claim['starts_utc'] === $from && $claim['ends_utc'] === $to && $claim['units'] === $lines[0]['needs'][0]['units'] && $claim['unit_nos'] === $pick[0]['unit_nos'];
					$hold  = $this->change( $hold, $set, $same ? null : $lines[0], $same ? array() : $pick );

				} else {

					$same = false;
					$hold = $this->add(
						array_merge(
							$set,
							array(
								'token'       => self::token(),
								'qty'         => 1,
								'starts_utc'  => $from,
								'ends_utc'    => $to,
								'status'      => self::SOLD,
								'expires_utc' => $now,
								'extended'    => 0,
								'created_utc' => $now,
							)
						),
						$lines[0],
						$pick
					);
				}

				if ( ! $hold ) {
					return $this->failed();
				}

				$clash = $this->find_clashes( array( (int) $pool_id ), $from, $to );

				if ( null === $clash ) {
					return $this->failed();
				}

				// A calendar that is read every few minutes says the same most of the time: no new version then.
				return $this->finish(
					array( $hold ),
					$same ? array() : array( (int) $pool_id ),
					false,
					isset( $args['within'] ) ? $args['within'] : null,
					array(
						'hold'  => $hold,
						'clash' => $clash,
					)
				);
			}
		);
	}

	/**
	 * Take blocks away.
	 *
	 * @param string $kind Kind.
	 * @param string $key  Key.
	 * @param array  $args `pool_id` (only there), `within`.
	 * @return int|\WP_Error Blocks removed.
	 */
	public function unblock( $kind, $key, array $args = array() ) {

		return $this->end(
			array(
				'kind' => substr( (string) $kind, 0, 12 ),
				'key'  => self::key( $key ),
				'pool' => isset( $args['pool_id'] ) ? (int) $args['pool_id'] : 0,
			),
			self::RELEASED,
			isset( $args['within'] ) ? $args['within'] : null
		);
	}

	/* ---------------------------------------------------------------- reading */

	/**
	 * What is taken in pools during a time, for a calendar. Holds that ran out are left out.
	 *
	 * @param int[]  $pool_ids Pools.
	 * @param string $from     UTC.
	 * @param string $to       UTC.
	 * @param array  $args     `except`: token, hold id or ids to leave out.
	 * @return array[] Pool id => list of `hold_id`, `starts_utc`, `ends_utc`, `units`, `unit_nos`, `need`, `capacity`, `status`, `expires_utc`, `block_kind`, `block_key`.
	 */
	public function usage( array $pool_ids, $from, $to, array $args = array() ) {

		$own  = isset( $args['except'] ) ? $this->members( $args['except'] ) : null;
		$used = $this->claimed( self::ids( $pool_ids ), $from, $to, $this->now(), $own ? $own['holds'] : array() );

		return $used ? $used : array_fill_keys( self::ids( $pool_ids ), array() );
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

		$row  = $this->read( "SELECT capacity FROM {$this->tables['pools']} WHERE id = %d", $pool_id );
		$used = $this->claimed( array( (int) $pool_id ), $starts_utc, $ends_utc, $this->now() );

		return $row && null !== $used ? self::free( $used[ (int) $pool_id ], $row[0]['capacity'], $starts_utc, $ends_utc ) : 0;
	}

	/**
	 * Units free at this moment.
	 *
	 * @param int[] $pool_ids Pools.
	 * @return array Pool id => units (null = no limit). A pool that does not exist is left out.
	 */
	public function available( array $pool_ids ) {

		$ids = self::ids( $pool_ids );
		$out = array();

		if ( ! $ids ) {
			return $out;
		}

		$now  = $this->now();
		$from = self::format( $now );
		$to   = self::format( $now + 1 );
		$used = $this->claimed( $ids, $from, $to, $now );

		foreach ( (array) $this->read( "SELECT id, capacity FROM {$this->tables['pools']} WHERE id IN (" . implode( ',', $ids ) . ')' ) as $row ) {
			$out[ (int) $row['id'] ] = null === $used ? 0 : self::free( $used[ (int) $row['id'] ], $row['capacity'], $from, $to );
		}

		return $out;
	}

	/**
	 * What is taken in one pool: `[ starts_utc, ends_utc, units ]`. See usage() for more.
	 *
	 * @param int    $pool_id    Pool.
	 * @param string $starts_utc Start.
	 * @param string $ends_utc   End.
	 * @return array[]
	 */
	public function busy( $pool_id, $starts_utc, $ends_utc ) {

		$out = array();

		foreach ( $this->usage( array( $pool_id ), $starts_utc, $ends_utc )[ (int) $pool_id ] as $claim ) {
			$out[] = array( $claim['starts_utc'], $claim['ends_utc'], $claim['units'] );
		}

		return $out;
	}

	/**
	 * Moments with more in use than there is, or one unit number in use twice: after a block over bookings, a forced
	 * import, or fewer units than before.
	 *
	 * @param int[]  $pool_ids Pools.
	 * @param string $from     UTC.
	 * @param string $to       UTC.
	 * @return array[] Each `pool_id`, `starts_utc`, `ends_utc`, `units`, `capacity`, `holds` (hold ids, blocks too).
	 */
	public function clashes( array $pool_ids, $from, $to ) {
		return (array) $this->find_clashes( self::ids( $pool_ids ), $from, $to );
	}

	/**
	 * As clashes(), but says when the database failed: inside a transaction nothing may be written after that.
	 *
	 * @param int[]  $ids  Pools.
	 * @param string $from UTC.
	 * @param string $to   UTC.
	 * @return array[]|null
	 */
	protected function find_clashes( array $ids, $from, $to ) {

		if ( ! $ids ) {
			return array();
		}

		$out  = array();
		$used = $this->claimed( $ids, $from, $to, $this->now() );
		$rows = null === $used ? null : $this->read( "SELECT id, capacity FROM {$this->tables['pools']} WHERE id IN (" . implode( ',', $ids ) . ') ORDER BY id' . $this->latest() );

		if ( null === $rows ) {
			return null;
		}

		foreach ( $rows as $row ) {
			foreach ( Planner::clashes( $used[ (int) $row['id'] ], $row['capacity'], $from, $to ) as $clash ) {
				$out[] = array( 'pool_id' => (int) $row['id'] ) + $clash;
			}
		}

		return $out;
	}

	/**
	 * Claims of holds, whatever their state.
	 *
	 * @param int[] $hold_ids Holds.
	 * @return array[] Hold id => claims.
	 */
	public function claims( array $hold_ids ) {

		$ids = self::ids( $hold_ids );
		$out = array_fill_keys( $ids, array() );

		if ( $ids ) {
			foreach ( (array) $this->read( "SELECT * FROM {$this->tables['hold_pools']} WHERE hold_id IN (" . implode( ',', $ids ) . ') ORDER BY hold_id, seq, pool_id' . $this->latest() ) as $row ) {
				$out[ (int) $row['hold_id'] ][] = self::claim_row( $row );
			}
		}

		return $out;
	}

	/**
	 * Units free during a whole range, worked out from usage(): one read for a whole month of times.
	 *
	 * @param array[]  $claims   Claims of one pool.
	 * @param int|null $capacity Units there are.
	 * @param string   $from     UTC.
	 * @param string   $to       UTC.
	 * @return int|null Null = no limit.
	 */
	public static function free( array $claims, $capacity, $from, $to ) {
		return Planner::free( $claims, null === $capacity ? null : (int) $capacity, $from, $to );
	}

	/**
	 * Unit numbers free during a whole range, worked out from usage().
	 *
	 * @param array[]  $claims   Claims of one pool.
	 * @param int|null $capacity Units there are.
	 * @param string   $from     UTC.
	 * @param string   $to       UTC.
	 * @return int[]
	 */
	public static function free_numbers( array $claims, $capacity, $from, $to ) {
		return Planner::free_numbers( $claims, $capacity, $from, $to );
	}

	/* ---------------------------------------------------------------- repair */

	/**
	 * Put the counters of pools back to 0: here a time decides, and a number left there by hand means nothing.
	 *
	 * @param int[] $pool_ids Pools; empty = all.
	 * @return array|\WP_Error Pool id => `array( 'sold' => [ was, 0 ], 'held' => [ was, 0 ] )`.
	 */
	public function recount( array $pool_ids ) {

		$ids   = self::ids( $pool_ids );
		$fixed = array();

		foreach ( (array) $this->read( "SELECT id, sold, held FROM {$this->tables['pools']} WHERE (sold <> 0 OR held <> 0)" . ( $ids ? ' AND id IN (' . implode( ',', $ids ) . ')' : '' ) . ' ORDER BY id' ) as $row ) {

			if ( false === $this->run( "UPDATE {$this->tables['pools']} SET sold = 0, held = 0 WHERE id = %d", $row['id'] ) ) {
				return $this->error( 'failed', 500 );
			}

			$fixed[ (int) $row['id'] ] = array(
				'sold' => array( (int) $row['sold'], 0 ),
				'held' => array( (int) $row['held'], 0 ),
			);
		}

		return $fixed;
	}

	/**
	 * Look for what a database failure or a change by hand left behind, and mend what can be mended without a decision.
	 *
	 * @param int[] $pool_ids Pools; empty = all.
	 * @return array|\WP_Error `orphans` (claims without a hold, removed), `empty` (live or sold holds without a claim: they keep
	 *                         nothing, so the shop must look), `counters` as in recount(), `clashes` from now on.
	 */
	public function repair( array $pool_ids = array() ) {

		$ids     = self::ids( $pool_ids );
		$only    = $ids ? ' AND c.pool_id IN (' . implode( ',', $ids ) . ')' : '';
		$orphans = $this->read( "SELECT c.hold_id, c.pool_id, c.seq FROM {$this->tables['hold_pools']} c LEFT JOIN {$this->tables['holds']} h ON h.id = c.hold_id WHERE h.id IS NULL{$only} ORDER BY c.hold_id" );
		$empty   = $this->read( "SELECT h.id FROM {$this->tables['holds']} h LEFT JOIN {$this->tables['hold_pools']} c ON c.hold_id = h.id WHERE c.hold_id IS NULL AND h.status IN ('held','offer','sold') ORDER BY h.id" );

		if ( null === $orphans || null === $empty ) {
			return $this->error( 'failed', 500 );
		}

		foreach ( $orphans as $row ) {
			if ( false === $this->run( "DELETE FROM {$this->tables['hold_pools']} WHERE hold_id = %d AND pool_id = %d AND seq = %d", $row['hold_id'], $row['pool_id'], $row['seq'] ) ) {
				return $this->error( 'failed', 500 );
			}
		}

		$counters = $this->recount( $ids );

		if ( is_wp_error( $counters ) ) {
			return $counters;
		}

		if ( ! $ids ) {
			$ids = array_map( 'intval', array_column( (array) $this->read( "SELECT id FROM {$this->tables['pools']}" ), 'id' ) );
		}

		return array(
			'orphans'  => count( $orphans ),
			'empty'    => array_map( 'intval', array_column( $empty, 'id' ) ),
			'counters' => $counters,
			'clashes'  => $this->clashes( $ids, self::format( $this->now() ), '9999-12-31 23:59:59' ),
		);
	}

	/* ---------------------------------------------------------------- inside: locks */

	/**
	 * Work on holds with every pool they use locked.
	 *
	 * The pools must be known before they can be locked, so they are looked up first and compared again under the
	 * lock: a hold that somebody moved meanwhile gives a new start with the pools it has now.
	 *
	 * @param mixed    $which Token, hold id, hold ids, or `kind`, `key`, `pool` of blocks.
	 * @param int[]    $more  Pools to lock as well.
	 * @param callable $work  Gets the hold rows (by id, with `claims`), the pool rows (by id) and the shared names.
	 * @return mixed|\WP_Error
	 */
	protected function on( $which, array $more, $work ) {

		$found = $this->members( $which );

		for ( $try = 0; $found && $try < 5; $try++ ) {

			$pools = self::ids( array_merge( $more, $found['pools'] ) );
			$names = $this->names( $pools );
			$again = false;

			$result = $this->transaction(
				function () use ( $which, $work, $pools, $names, &$found, &$again ) {

					$again = false;
					$rows  = $this->lock( $pools, $names );
					$now   = null === $rows ? null : $this->members( $which );

					if ( null === $now ) {
						return $this->failed();
					}

					if ( array_diff( $now['pools'], $pools ) ) {
						$found = $now;
						$again = true;
						return $this->gone();
					}

					$holds = $this->hold_rows( $now['holds'] );

					return null === $holds ? $this->failed() : call_user_func( $work, $holds, $rows, $names );
				}
			);

			if ( ! $again ) {
				return $result;
			}
		}

		return $found ? $this->error( 'busy', 503 ) : $this->error( 'failed', 500 );
	}

	/**
	 * Inside a transaction, first of all: lock the names shared with other plugins, then the pools in ascending id order.
	 *
	 * @param int[]   $pools Pools, ascending.
	 * @param array[] $names Pool id => names.
	 * @return array[]|null Pool rows by id (one that does not exist is left out). Null when a lock was not obtained.
	 */
	protected function lock( array $pools, array $names ) {

		if ( $names && ! Busy::lock( array_merge( ...array_values( $names ) ), $this->db ) ) {
			return null;
		}

		$rows = array();

		foreach ( $pools as $pool ) {

			$row = $this->read( "SELECT * FROM {$this->tables['pools']} WHERE id = %d FOR UPDATE", $pool );

			if ( null === $row ) {
				return null;
			}

			if ( $row ) {
				$rows[ $pool ] = $row[0];
			}
		}

		return $rows;
	}

	/**
	 * Names under which other plugins know pools.
	 *
	 * @param int[] $pools Pools.
	 * @return array[] Pool id => names.
	 */
	protected function names( array $pools ) {

		$out = array();

		if ( ! $pools || ! is_callable( $this->options['shared'] ) ) {
			return $out;
		}

		foreach ( (array) call_user_func( $this->options['shared'], $pools ) as $pool => $names ) {
			$names = array_values( array_filter( array_map( 'strval', (array) $names ), 'strlen' ) );
			if ( $names ) {
				$out[ (int) $pool ] = $names;
			}
		}

		return $out;
	}

	/**
	 * Ending of a read that must show what is committed now. Under our own transaction the first read comes
	 * after the locks, so its picture is the latest and a plain read is enough; it also leaves no locks between
	 * rows, on which others would wait. In somebody else's transaction the picture may be older.
	 *
	 * @return string
	 */
	protected function latest() {
		return $this->nested && $this->depth ? ' LOCK IN SHARE MODE' : '';
	}

	/**
	 * One transaction with retries and a short wait for locks.
	 *
	 * @param callable $work Work.
	 * @return mixed|\WP_Error
	 */
	protected function transaction( $work ) {

		$was  = $this->nested;
		$wait = $this->depth ? 0 : (int) $this->options['lock_wait'];

		if ( $wait > 0 ) {
			$this->quietly( 'SET @xtfw_lock_wait = @@SESSION.innodb_lock_wait_timeout' );
			$this->quietly( 'SET SESSION innodb_lock_wait_timeout = ' . $wait );
		}

		++$this->depth;

		try {

			$result = Transaction::run(
				$this->db,
				function ( $nested ) use ( $work ) {
					$this->nested = $nested;
					return call_user_func( $work );
				},
				$this->options['attempts'],
				microtime( true ) + (float) $this->options['patience']
			);

		} finally {

			--$this->depth;
			$this->nested = $was;

			if ( $wait > 0 ) {
				$this->quietly( 'SET SESSION innodb_lock_wait_timeout = @xtfw_lock_wait' );
			}
		}

		if ( ! is_wp_error( $result ) ) {
			return $result;
		}

		if ( 'busy' === $result->get_error_code() ) {
			return $this->error( 'busy', 503 );
		}

		if ( 'failed' !== $result->get_error_code() ) {
			return $result;
		}

		return $this->error( 'failed', 500, array( 'reason' => $result->get_error_message() ) );
	}

	/**
	 * The plugin's own step. A deadlock in it, in whatever way it tells, starts everything again.
	 *
	 * @param callable|null $within Step.
	 * @param array[]       $rows   Hold rows.
	 * @param mixed         $result Result when it agrees.
	 * @return mixed|\WP_Error
	 * @throws \Throwable What the step threw, when it is not a lock.
	 */
	protected function inside( $within, array $rows, $result ) {

		if ( ! is_callable( $within ) ) {
			return $result;
		}

		try {
			$answer = call_user_func( $within, $rows, $this->db );
		} catch ( \Throwable $e ) {

			if ( Transaction::must_retry( $this->db ) || ( is_callable( array( $e, 'is_busy' ) ) && $e->is_busy() ) || in_array( (int) $e->getCode(), array( 1020, 1205, 1213 ), true ) ) {
				return $this->once_more( $e->getMessage() );
			}

			throw $e;
		}

		if ( ! is_wp_error( $answer ) ) {
			return $result;
		}

		return preg_match( '/(^|_)busy$/', (string) $answer->get_error_code() ) ? $this->once_more( $answer->get_error_message() ) : $answer;
	}

	/**
	 * The answer that makes the transaction start again; `busy` when it is somebody else's, or it was tried often enough.
	 *
	 * @param string $why Reason.
	 * @return \WP_Error
	 */
	protected function once_more( $why ) {
		return new \WP_Error( 'failed', $why, array( 'retry' => true ) );
	}

	/* ---------------------------------------------------------------- inside: reading */

	/**
	 * Rows, or null when the database failed.
	 *
	 * @param string $sql       SQL with placeholders.
	 * @param mixed  ...$values Values.
	 * @return array[]|null
	 */
	protected function read( $sql, ...$values ) {
		$rows = $this->db->get_results( $values ? $this->db->prepare( $sql, $values ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared here; table names from the plugin, lists cast to int.
		return is_array( $rows ) && '' === (string) $this->db->last_error ? $rows : null;
	}

	/**
	 * Ids of the holds meant, and of the pools they use.
	 *
	 * @param mixed $which As in on().
	 * @return array[]|null `holds`, `pools`; null when the database failed.
	 */
	protected function members( $which ) {

		if ( is_array( $which ) && isset( $which['kind'] ) ) {

			if ( '' === $which['key'] ) {
				return array(
					'holds' => array(),
					'pools' => array(),
				);
			}

			$where  = "h.block_kind = %s AND h.block_key = %s AND h.status = 'sold'" . ( $which['pool'] ? ' AND c.pool_id = %d' : '' );
			$values = array_slice( array( $which['kind'], $which['key'], $which['pool'] ), 0, $which['pool'] ? 3 : 2 );

		} elseif ( self::is_ids( $which ) ) {
			$where  = 'h.id IN (' . implode( ',', array_merge( array( 0 ), self::ids( $which ) ) ) . ')';
			$values = array();
		} else {
			$where  = 'h.token = %s';
			$values = array( (string) $which );
		}

		$rows = $this->read( "SELECT h.id, c.pool_id FROM {$this->tables['holds']} h LEFT JOIN {$this->tables['hold_pools']} c ON c.hold_id = h.id WHERE {$where} ORDER BY h.id" . $this->latest(), ...$values );

		return null === $rows ? null : array(
			'holds' => self::ids( array_column( $rows, 'id' ) ),
			'pools' => self::ids( array_column( $rows, 'pool_id' ) ),
		);
	}

	/**
	 * Hold rows, locked, with their claims.
	 *
	 * @param int[] $ids Holds, ascending.
	 * @return array[]|null By id.
	 */
	protected function hold_rows( array $ids ) {

		$out = array();

		// One by one, by their key: a list could make the database look at (and lock) the whole of a small table.
		foreach ( $ids as $id ) {

			$row = $this->read( "SELECT * FROM {$this->tables['holds']} WHERE id = %d FOR UPDATE", $id );

			if ( null === $row ) {
				return null;
			}

			if ( $row ) {
				$out[ $id ] = $row[0];
			}
		}

		foreach ( $this->claims( array_keys( $out ) ) as $id => $claims ) {
			$out[ $id ]['claims'] = $claims;
		}

		return '' === (string) $this->db->last_error ? $out : null;
	}

	/**
	 * Claims that count in a time range.
	 *
	 * @param int[]  $pools  Pools.
	 * @param string $from   UTC.
	 * @param string $to     UTC.
	 * @param int    $now    Now: holds that ran out by then are free.
	 * @param int[]  $except Holds not to count.
	 * @return array[]|null Pool id => claims; null when the database failed.
	 */
	protected function claimed( array $pools, $from, $to, $now, array $except = array() ) {

		$out = array_fill_keys( $pools, array() );

		if ( ! $pools ) {
			return $out;
		}

		$rows = $this->read(
			"SELECT c.*, h.status, h.expires_utc, h.block_kind, h.block_key FROM {$this->tables['hold_pools']} c INNER JOIN {$this->tables['holds']} h ON h.id = c.hold_id WHERE c.pool_id IN (" . implode( ',', $pools ) . ") AND c.ends_utc > %s AND c.starts_utc < %s AND (h.status = 'sold' OR (h.status IN ('held','offer') AND h.expires_utc > %s))"
				. ( $except ? ' AND c.hold_id NOT IN (' . implode( ',', array_map( 'intval', $except ) ) . ')' : '' ) . ' ORDER BY c.starts_utc, c.hold_id' . $this->latest(),
			$from,
			$to,
			self::format( $now )
		);

		if ( null === $rows ) {
			return null;
		}

		foreach ( $rows as $row ) {
			$claim = self::claim_row( $row );
			unset( $claim['units_each'], $claim['qty'], $claim['seq'] );
			$out[ $claim['pool_id'] ][] = $claim;
		}

		return $out;
	}

	/**
	 * Under the lock: which pool and numbers every need gets.
	 *
	 * @param array[] $lines  Clean lines.
	 * @param array[] $rows   Pool rows by id.
	 * @param array[] $names  Shared names by pool.
	 * @param int     $now    Now.
	 * @param array   $args   `choose`, `force`.
	 * @param int[]   $except Holds not to count.
	 * @return array[]|\WP_Error Line => list of `need`, `pool_id`, `unit_nos`.
	 */
	protected function plan( array $lines, array $rows, array $names, $now, array $args, array $except = array() ) {

		$needs = array();

		foreach ( $lines as $i => $line ) {
			foreach ( $line['needs'] as $need ) {
				$needs[] = array_merge(
					$need,
					array(
						'line'  => $i,
						'units' => $need['units'] * $line['qty'],
					)
				);
			}
		}

		$from   = min( array_column( $needs, 'starts_utc' ) );
		$to     = max( array_column( $needs, 'ends_utc' ) );
		$claims = $this->claimed( self::pools_of( $lines ), $from, $to, $now, $except );

		if ( null === $claims ) {
			return $this->failed();
		}

		foreach ( $names as $pool => $list ) {
			foreach ( $list as $name ) {
				foreach ( Busy::times( $name, $from, $to, $this->options['slug'] ) as $time ) {
					$claims[ $pool ][] = array(
						'starts_utc' => $time['start_utc'],
						'ends_utc'   => $time['end_utc'],
						'units'      => self::WHOLE,
						'unit_nos'   => array(),
					);
				}
			}
		}

		$planner = new Planner( $rows, $claims, isset( $args['choose'] ) ? $args['choose'] : null );
		$fit     = $planner->fit( $needs, ! empty( $args['force'] ) );

		if ( isset( $fit['short'] ) ) {
			return $this->does_not_fit( $needs, $fit['short'], $lines );
		}

		$picks = array_fill_keys( array_keys( $lines ), array() );

		foreach ( $fit['picks'] as $pick ) {

			// A pool that does not exist can't be forced either.
			if ( ! isset( $rows[ $pick['pool_id'] ] ) ) {
				return $this->error( 'invalid', 400 );
			}

			$line = $pick['line'];
			unset( $pick['line'] );
			$picks[ $line ][] = $pick;
		}

		return $picks;
	}

	/**
	 * The answer for a request that does not fit.
	 *
	 * @param array[] $needs Needs.
	 * @param array[] $short Index of the need => pool id => units free.
	 * @param array[] $lines Lines.
	 * @return \WP_Error
	 */
	protected function does_not_fit( array $needs, array $short, array $lines ) {

		$list = array();
		$fits = array();

		foreach ( $short as $i => $pools ) {

			$line   = $needs[ $i ]['line'];
			$each   = max( 1, (int) ( $needs[ $i ]['units'] / $lines[ $line ]['qty'] ) );
			$pieces = 0;

			foreach ( $pools as $free ) {
				$pieces = max( $pieces, null === $free ? $lines[ $line ]['qty'] : (int) floor( $free / $each ) );
			}

			$list[]        = array(
				'line'  => $line,
				'need'  => $needs[ $i ]['need'],
				'pools' => $pools,
			);
			$fits[ $line ] = isset( $fits[ $line ] ) ? min( $fits[ $line ], $pieces ) : $pieces;
		}

		return $this->error(
			'full',
			409,
			array(
				'needs' => $list,
				'lines' => $fits,
			)
		);
	}

	/* ---------------------------------------------------------------- inside: writing */

	/**
	 * Write a new hold with its claims.
	 *
	 * @param array   $row   Hold row.
	 * @param array   $line  Line.
	 * @param array[] $picks Picks of its needs.
	 * @return array|null The row with `id` and `claims`; null when the database failed.
	 */
	protected function add( array $row, array $line, array $picks ) {

		if ( false === $this->db->insert( $this->tables['holds'], $row ) ) {
			return null;
		}

		$row['id']     = (int) $this->db->insert_id;
		$row['claims'] = $this->write_claims( $row['id'], $line, $picks );

		return null === $row['claims'] ? null : $row;
	}

	/**
	 * Change a hold, and with a line also what it has.
	 *
	 * @param array      $hold  Row with `claims`.
	 * @param array      $set   Columns.
	 * @param array|null $line  New line; its old claims go.
	 * @param array[]    $picks Picks of its needs.
	 * @return array|null The row as it is now; null when the database failed.
	 */
	protected function change( array $hold, array $set, $line = null, array $picks = array() ) {

		if ( $line ) {
			$set['qty']        = $line['qty'];
			$set['starts_utc'] = $line['starts_utc'];
			$set['ends_utc']   = $line['ends_utc'];
		}

		if ( $set && false === $this->db->update( $this->tables['holds'], $set, array( 'id' => (int) $hold['id'] ) ) ) {
			return null;
		}

		if ( $line ) {

			foreach ( $hold['claims'] as $claim ) {
				if ( false === $this->run( "DELETE FROM {$this->tables['hold_pools']} WHERE hold_id = %d AND pool_id = %d AND seq = %d", $hold['id'], $claim['pool_id'], $claim['seq'] ) ) {
					return null;
				}
			}

			$hold['claims'] = $this->write_claims( (int) $hold['id'], $line, $picks );

			if ( null === $hold['claims'] ) {
				return null;
			}
		}

		return array_merge( $hold, $set );
	}

	/**
	 * Write the claims of a hold.
	 *
	 * @param int     $hold_id Hold.
	 * @param array   $line    Line.
	 * @param array[] $picks   Picks, in the order of the needs.
	 * @return array[]|null Claims.
	 */
	protected function write_claims( $hold_id, array $line, array $picks ) {

		$out = array();

		foreach ( array_values( $line['needs'] ) as $seq => $need ) {

			$row = array(
				'hold_id'    => $hold_id,
				'pool_id'    => $picks[ $seq ]['pool_id'],
				'seq'        => $seq,
				'units_each' => $need['units'],
				'qty'        => $line['qty'],
				'starts_utc' => $need['starts_utc'],
				'ends_utc'   => $need['ends_utc'],
				'unit_nos'   => self::pack( $picks[ $seq ]['unit_nos'] ),
				'need'       => $need['need'],
				'capacity'   => $need['capacity'],
			);

			if ( strlen( $row['unit_nos'] ) > 190 || false === $this->db->insert( $this->tables['hold_pools'], $row ) ) {
				return null;
			}

			$out[] = self::claim_row( $row );
		}

		return $out;
	}

	/**
	 * Last of all: tell that the pools changed, look for clashes, and let the plugin do its own step.
	 *
	 * @param array[]       $holds  Rows with claims.
	 * @param int[]         $pools  Pools that changed.
	 * @param bool          $clash  Fill `clash` of the result.
	 * @param callable|null $within The plugin's step.
	 * @param mixed         $result Result.
	 * @return mixed|\WP_Error
	 */
	protected function finish( array $holds, array $pools, $clash, $within, $result ) {

		$pools = self::ids( $pools );

		if ( $pools && $this->options['versioned'] && false === $this->db->query( "UPDATE {$this->tables['pools']} SET version = version + 1 WHERE id IN (" . implode( ',', $pools ) . ')' ) ) {
			return $this->failed();
		}

		if ( $clash ) {

			$claims = array_merge( ...array_column( $holds, 'claims' ) );

			$result['clash'] = $this->find_clashes( $pools, min( array_column( $claims, 'starts_utc' ) ), max( array_column( $claims, 'ends_utc' ) ) );

			if ( null === $result['clash'] ) {
				return $this->failed();
			}
		}

		return $this->inside( $within, $holds, $result );
	}

	/**
	 * End holds and give their places back.
	 *
	 * @param mixed         $which  As in on().
	 * @param string        $status New state.
	 * @param callable|null $within The plugin's step.
	 * @return int|\WP_Error How many.
	 */
	protected function end( $which, $status, $within ) {

		return $this->on(
			$which,
			array(),
			function ( array $holds ) use ( $which, $status, $within ) {

				$ended = array();

				foreach ( $holds as $hold ) {

					if ( ! in_array( $hold['status'], is_string( $which ) && ! self::is_ids( $which ) ? array( self::HELD, self::OFFER ) : array( self::HELD, self::OFFER, self::SOLD ), true ) ) {
						continue;
					}

					// The step gets the rows as they were, so it knows what was held and what was sold.
					if ( ! $this->change( $hold, array( 'status' => $status ) ) ) {
						return $this->failed();
					}

					$ended[] = $hold;
				}

				return $ended ? $this->finish( $ended, self::claimed_pools( $ended ), false, $within, count( $ended ) ) : 0;
			}
		);
	}

	/* ---------------------------------------------------------------- inside: small things */

	/**
	 * Clean lines. Keys are kept.
	 *
	 * @param mixed $lines Lines.
	 * @return array[]|\WP_Error
	 */
	protected function lines( $lines ) {

		$out = array();

		foreach ( is_array( $lines ) ? $lines : array() as $key => $line ) {

			$qty   = isset( $line['qty'] ) ? (int) $line['qty'] : 1;
			$needs = array();

			foreach ( isset( $line['needs'] ) && is_array( $line['needs'] ) ? $line['needs'] : array() as $need ) {

				$any     = array();
				$numbers = isset( $need['unit_nos'] ) ? self::numbers( $need['unit_nos'] ) : array();
				$units   = isset( $need['units'] ) ? (int) $need['units'] : 1;
				$id      = isset( $need['need'] ) ? (string) $need['need'] : '';

				// The order counts: without a chooser the first free one is taken.
				foreach ( isset( $need['any'] ) ? (array) $need['any'] : array() as $pool ) {
					if ( (int) $pool > 0 ) {
						$any[ (int) $pool ] = (int) $pool;
					}
				}

				if ( ! $any || $units < 1 || $qty < 1 || strlen( $id ) > 40 || ! self::is_range( $need ) || ( $numbers && count( $numbers ) !== $units * $qty ) ) {
					return $this->error( 'invalid', 400 );
				}

				$needs[] = array(
					'need'       => $id,
					'any'        => array_values( $any ),
					'units'      => $units,
					'starts_utc' => $need['starts_utc'],
					'ends_utc'   => $need['ends_utc'],
					'named'      => $numbers || ! empty( $need['named'] ),
					'unit_nos'   => $numbers,
					'prefer'     => isset( $need['prefer'] ) ? self::numbers( $need['prefer'] ) : array(),
					'capacity'   => isset( $need['capacity'] ) ? max( 0, (int) $need['capacity'] ) : null,
					'same'       => isset( $need['same'] ) ? (string) $need['same'] : '',
					'now'        => array(),
				);
			}

			if ( ! $needs ) {
				return $this->error( 'invalid', 400 );
			}

			$own = isset( $line['starts_utc'], $line['ends_utc'] );

			if ( $own && ! self::is_range( $line ) ) {
				return $this->error( 'invalid', 400 );
			}

			$out[ $key ] = array(
				'qty'        => $qty,
				'needs'      => $needs,
				'starts_utc' => $own ? $line['starts_utc'] : min( array_column( $needs, 'starts_utc' ) ),
				'ends_utc'   => $own ? $line['ends_utc'] : max( array_column( $needs, 'ends_utc' ) ),
				'data'       => isset( $line['data'] ) ? (array) $line['data'] : array(),
			);
		}

		return $out ? $out : $this->error( 'invalid', 400 );
	}

	/**
	 * Lines given to retake(), by hold id.
	 *
	 * @param array $args Arguments.
	 * @return array[]|\WP_Error
	 */
	protected function given_lines( array $args ) {
		return empty( $args['lines'] ) ? array() : $this->lines( $args['lines'] );
	}

	/**
	 * The line a hold had.
	 *
	 * @param array $hold   Row with claims.
	 * @param bool  $strict The same unit numbers.
	 * @return array
	 */
	protected static function line_of( array $hold, $strict ) {

		$needs = array();

		foreach ( $hold['claims'] as $claim ) {
			$needs[] = array(
				'need'       => $claim['need'],
				'any'        => array( $claim['pool_id'] ),
				'units'      => $claim['units_each'],
				'starts_utc' => $claim['starts_utc'],
				'ends_utc'   => $claim['ends_utc'],
				'named'      => (bool) $claim['unit_nos'],
				'unit_nos'   => $strict ? $claim['unit_nos'] : array(),
				'prefer'     => $claim['unit_nos'],
				'capacity'   => $claim['capacity'],
				'same'       => '',
				'now'        => array(),
			);
		}

		return array(
			'qty'        => (int) $hold['qty'],
			'needs'      => (int) $hold['qty'] > 0 ? $needs : array(),
			'starts_utc' => $hold['starts_utc'],
			'ends_utc'   => $hold['ends_utc'],
			'data'       => array(),
		);
	}

	/**
	 * Does a hold keep its places: sold, or held and not over.
	 *
	 * @param array $hold Row.
	 * @param int   $now  Now.
	 * @return bool
	 */
	protected function live( array $hold, $now ) {
		return self::SOLD === $hold['status'] || ( in_array( $hold['status'], array( self::HELD, self::OFFER ), true ) && $hold['expires_utc'] > self::format( $now ) );
	}

	/**
	 * Is it a booking, not a block.
	 *
	 * @param array $hold Row.
	 * @return bool
	 */
	protected function is_booking( array $hold ) {
		return empty( $hold['block_kind'] );
	}

	/**
	 * Is a hold tied to this order (always, when no order is named).
	 *
	 * @param array $hold  Row.
	 * @param array $order `source`, `id`.
	 * @return bool
	 */
	protected static function same_order( array $hold, array $order ) {
		return ! isset( $order['id'] ) || ( (int) $hold['order_id'] === (int) $order['id'] && ( ! isset( $order['source'] ) || $hold['order_source'] === (string) $order['source'] ) );
	}

	/**
	 * Columns for an order.
	 *
	 * @param array    $order `source`, `id`, `item_id`.
	 * @param int|null $item  Order item of this hold.
	 * @return array
	 */
	protected static function order_columns( array $order, $item = null ) {

		$set = array();

		foreach ( array( 'source', 'id', 'item_id' ) as $key ) {
			if ( isset( $order[ $key ] ) ) {
				$set[ 'order_' . $key ] = 'source' === $key ? (string) $order[ $key ] : (int) $order[ $key ];
			}
		}

		if ( null !== $item ) {
			$set['order_item_id'] = (int) $item;
		}

		return $set;
	}

	/**
	 * A claim row with real types.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	protected static function claim_row( array $row ) {

		foreach ( array( 'hold_id', 'pool_id', 'seq', 'units_each', 'qty' ) as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['units']    = $row['units_each'] * $row['qty'];
		$row['unit_nos'] = self::unpack( (string) $row['unit_nos'] );
		$row['capacity'] = isset( $row['capacity'] ) ? (int) $row['capacity'] : null;

		return $row;
	}

	/**
	 * Every pool the lines could take.
	 *
	 * @param array[] $lines Lines.
	 * @return int[] Ascending.
	 */
	protected static function pools_of( array $lines ) {

		$out = array();

		foreach ( $lines as $line ) {
			foreach ( $line['needs'] as $need ) {
				$out = array_merge( $out, $need['any'] );
			}
		}

		return self::ids( $out );
	}

	/**
	 * Pools that rows have claims in.
	 *
	 * @param array[] $holds Rows with claims.
	 * @return int[]
	 */
	protected static function claimed_pools( array $holds ) {

		$out = array();

		foreach ( $holds as $hold ) {
			$out = array_merge( $out, array_column( $hold['claims'], 'pool_id' ) );
		}

		return self::ids( $out );
	}

	/**
	 * Ids: whole numbers above 0, each once, ascending.
	 *
	 * @param mixed $ids Ids.
	 * @return int[]
	 */
	protected static function ids( $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', (array) $ids ) ) ) );
		sort( $ids );
		return $ids;
	}

	/**
	 * Unit numbers: above 0, each once, ascending.
	 *
	 * @param mixed $numbers Numbers.
	 * @return int[]
	 */
	protected static function numbers( $numbers ) {
		return array_values(
			array_filter(
				self::ids( $numbers ),
				function ( $number ) {
					return $number > 0;
				}
			)
		);
	}

	/**
	 * Key of a block as it is stored in `block_key`. The database sees no difference between `Ab` and `aB`, but the ids of
	 * some calendars do: such a key, and one that is too long for its column, gets a short form.
	 *
	 * @param mixed $key Key, such as the UID of a calendar event.
	 * @return string
	 */
	public static function key( $key ) {
		$key = (string) $key;
		return preg_match( '/^[!-@\[-~]{0,190}$/D', $key ) ? $key : 'md5:' . md5( $key );
	}

	/**
	 * Text that fits its column and that the database accepts.
	 *
	 * @param mixed $text Text.
	 * @return string
	 */
	protected static function text( $text ) {

		$text = (string) $text;

		if ( ! preg_match( '//u', $text ) ) {
			$text = (string) preg_replace( '/[^\x20-\x7e]+/', '?', $text );
		}

		return mb_substr( $text, 0, 190 );
	}

	/**
	 * Is it a hold id, not a token.
	 *
	 * @param mixed $which Value.
	 * @return bool
	 */
	protected static function is_id( $which ) {
		return is_int( $which ) || ( is_string( $which ) && ctype_digit( $which ) && strlen( $which ) < 20 );
	}

	/**
	 * Is it a hold id or a list of them, not a token.
	 *
	 * @param mixed $which Value.
	 * @return bool
	 */
	protected static function is_ids( $which ) {
		return is_array( $which ) || self::is_id( $which );
	}

	/**
	 * Does it have a start and a later end, written as MySQL does, so that times compare as text.
	 *
	 * @param array $range `starts_utc`, `ends_utc`.
	 * @return bool
	 */
	protected static function is_range( array $range ) {

		foreach ( array( 'starts_utc', 'ends_utc' ) as $key ) {
			if ( ! isset( $range[ $key ] ) || ! is_string( $range[ $key ] ) || ! preg_match( '/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $range[ $key ] ) ) {
				return false;
			}
		}

		return $range['starts_utc'] < $range['ends_utc'];
	}

	/**
	 * Unit numbers as text: `1-3,7`.
	 *
	 * @param int[] $numbers Ascending.
	 * @return string
	 */
	public static function pack( array $numbers ) {

		$out = array();

		foreach ( $numbers as $number ) {

			$last = count( $out ) - 1;

			if ( $last >= 0 && $out[ $last ][1] === $number - 1 ) {
				$out[ $last ][1] = $number;
			} else {
				$out[] = array( $number, $number );
			}
		}

		return implode(
			',',
			array_map(
				function ( $run ) {
					return $run[0] === $run[1] ? (string) $run[0] : $run[0] . '-' . $run[1];
				},
				$out
			)
		);
	}

	/**
	 * Unit numbers from text.
	 *
	 * @param string $text Text of pack().
	 * @return int[]
	 */
	public static function unpack( $text ) {

		$out = array();

		foreach ( array_filter( explode( ',', $text ), 'strlen' ) as $run ) {
			$ends = array_map( 'intval', explode( '-', $run ) );
			$out  = array_merge( $out, range( $ends[0], isset( $ends[1] ) ? $ends[1] : $ends[0] ) );
		}

		return $out;
	}

	/**
	 * A query that may fail, without a line in the error log.
	 *
	 * @param string $sql SQL.
	 * @return void
	 */
	protected function quietly( $sql ) {

		$can = method_exists( $this->db, 'suppress_errors' );
		$was = $can ? $this->db->suppress_errors( true ) : false;

		$this->db->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Written in this class.

		if ( $can ) {
			$this->db->suppress_errors( $was );
		}
	}
}
