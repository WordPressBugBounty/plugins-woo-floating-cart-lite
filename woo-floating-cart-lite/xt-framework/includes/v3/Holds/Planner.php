<?php
/**
 * Which pool and which unit numbers each need of a request gets.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Holds;

use XTFW\Holds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Arithmetic only: no database, no clock. Timed uses it under the lock; a calendar may use the static
 * parts on what Timed::usage() gave.
 *
 * A claim here is an array with `starts_utc`, `ends_utc`, `units`, `unit_nos` (int[]), and for clashes()
 * also `hold_id`, `capacity` and `block_kind`.
 */
class Planner {

	/**
	 * Units of a claim that takes everything there is, whatever the capacity is or becomes.
	 */
	const WHOLE = 1000000;

	/**
	 * Most pools tried for one request. A request of real size needs a handful.
	 */
	const STEPS = 3000;

	/**
	 * Pool rows by id.
	 *
	 * @var array[]
	 */
	protected $rows;

	/**
	 * Claims by pool id; grows with what is picked.
	 *
	 * @var array[]
	 */
	protected $claims;

	/**
	 * The plugin's chooser.
	 *
	 * @var callable|null
	 */
	protected $choose;

	/**
	 * Needs in the order in which they are filled.
	 *
	 * @var array[]
	 */
	protected $needs = array();

	/**
	 * Picks so far: index of the need => `pool_id`, `unit_nos`, `need`, `line`.
	 *
	 * @var array[]
	 */
	protected $picks = array();

	/**
	 * Pools of the needs that belong together.
	 *
	 * @var int[]
	 */
	protected $same = array();

	/**
	 * Tries left.
	 *
	 * @var int
	 */
	protected $steps = self::STEPS;

	/**
	 * Constructor.
	 *
	 * @param array[]       $rows   Pool id => row with `capacity`.
	 * @param array[]       $claims Pool id => claims that count.
	 * @param callable|null $choose Chooser, see Timed.
	 */
	public function __construct( array $rows, array $claims, $choose = null ) {
		$this->rows   = $rows;
		$this->claims = $claims;
		$this->choose = is_callable( $choose ) ? $choose : null;
	}

	/**
	 * Fill every need.
	 *
	 * @param array[] $needs Needs: `line`, `need`, `any`, `units` (all pieces), `starts_utc`, `ends_utc`, `named`, `unit_nos`, `prefer`, `capacity`, `same`, `now` (pools it has).
	 * @param bool    $force Take the place also when it is not free.
	 * @return array `picks` (index of the need => `pool_id`, `unit_nos`) and `short` (index => pool id => units free) when it does not fit.
	 */
	public function fit( array $needs, $force = false ) {

		$short  = array();
		$groups = array();

		foreach ( $needs as $i => $need ) {

			$free = array();

			foreach ( $need['any'] as $pool ) {
				if ( $this->offer( $need, $pool ) ) {
					$free[] = $pool;
				}
			}

			if ( ! $free ) {
				$short[ $i ] = $this->left( $need );
			}

			if ( '' !== $need['same'] ) {
				$groups[ $need['same'] ] = isset( $groups[ $need['same'] ] ) ? array_values( array_intersect( $groups[ $need['same'] ], $free ) ) : $free;
			}

			$needs[ $i ]['index'] = $i;
			$needs[ $i ]['open']  = $free;
		}

		if ( $short && ! $force ) {
			return array( 'short' => $short );
		}

		foreach ( $needs as $i => $need ) {
			if ( '' !== $need['same'] && ( $groups[ $need['same'] ] || ! $force ) ) {
				$needs[ $i ]['open'] = $groups[ $need['same'] ];
			}
		}

		// The least free to choose first; numbers asked for by name before any number.
		$this->needs = array_values( $needs );
		usort(
			$this->needs,
			function ( $a, $b ) {
				return array( count( $a['open'] ), $a['unit_nos'] ? 0 : 1, $a['index'] ) <=> array( count( $b['open'] ), $b['unit_nos'] ? 0 : 1, $b['index'] );
			}
		);

		if ( ! $this->fill( 0 ) ) {

			if ( ! $force ) {
				// Each fits alone, not all together.
				foreach ( $needs as $i => $need ) {
					$short[ $i ] = $this->left( $need );
				}
				return array( 'short' => $short );
			}

			$this->push();
		}

		ksort( $this->picks );

		return array( 'picks' => $this->picks );
	}

	/**
	 * Fill the needs from one on; goes back on a choice that leaves a later one without a place.
	 *
	 * @param int $at Position in the list.
	 * @return bool
	 */
	protected function fill( $at ) {

		if ( ! isset( $this->needs[ $at ] ) ) {
			return true;
		}

		$need  = $this->needs[ $at ];
		$group = $need['same'];
		$free  = array();

		foreach ( '' !== $group && isset( $this->same[ $group ] ) ? array( $this->same[ $group ] ) : $need['open'] as $pool ) {
			$offer = $this->offer( $need, $pool );
			if ( $offer ) {
				$free[ $pool ] = $offer;
			}
		}

		$first = '' !== $group && ! isset( $this->same[ $group ] );

		while ( $free && $this->steps-- > 0 ) {

			$pool = $this->pick( $free, $need );

			$this->put( $need, $pool, self::numbers( $need, $free[ $pool ]['unit_nos'] ) );

			if ( $first ) {
				$this->same[ $group ] = $pool;
			}

			if ( $this->fill( $at + 1 ) ) {
				return true;
			}

			array_pop( $this->claims[ $pool ] );
			unset( $this->picks[ $need['index'] ], $free[ $pool ] );

			if ( $first ) {
				unset( $this->same[ $group ] );
			}
		}

		return false;
	}

	/**
	 * Fill every need, free or not: the free ones first, else the pool it has now or the first.
	 *
	 * @return void
	 */
	protected function push() {

		$this->picks = array();
		$this->same  = array();

		foreach ( $this->needs as $need ) {

			$group = $need['same'];
			$free  = array();

			foreach ( '' !== $group && isset( $this->same[ $group ] ) ? array( $this->same[ $group ] ) : $need['any'] as $pool ) {
				$offer = $this->offer( $need, $pool );
				if ( $offer ) {
					$free[ $pool ] = $offer;
				}
			}

			if ( $free ) {
				$pool = $this->pick( $free, $need );
				$nos  = self::numbers( $need, $free[ $pool ]['unit_nos'] );
			} else {
				$has  = array_values( array_intersect( $need['now'], $need['any'] ) );
				$pool = '' !== $group && isset( $this->same[ $group ] ) ? $this->same[ $group ] : ( $has ? $has[0] : $need['any'][0] );
				$nos  = array();

				if ( $need['named'] ) {
					$capacity = $this->capacity( $need, $pool );
					$open     = self::free_numbers( isset( $this->claims[ $pool ] ) ? $this->claims[ $pool ] : array(), $capacity, $need['starts_utc'], $need['ends_utc'] );
					$nos      = $need['unit_nos'] ? $need['unit_nos'] : self::numbers( $need, array_values( array_unique( array_merge( $open, $capacity ? range( 1, $capacity ) : array() ) ) ) );
				}
			}

			$this->put( $need, $pool, $nos );

			if ( '' !== $group ) {
				$this->same[ $group ] = $pool;
			}
		}
	}

	/**
	 * Remember a pick, and count it for the needs that follow.
	 *
	 * @param array $need     Need.
	 * @param int   $pool     Pool.
	 * @param int[] $unit_nos Numbers.
	 * @return void
	 */
	protected function put( array $need, $pool, array $unit_nos ) {

		$this->claims[ $pool ][] = array(
			'starts_utc' => $need['starts_utc'],
			'ends_utc'   => $need['ends_utc'],
			'units'      => $need['units'],
			'unit_nos'   => $unit_nos,
		);

		$this->picks[ $need['index'] ] = array(
			'line'     => $need['line'],
			'need'     => $need['need'],
			'pool_id'  => $pool,
			'unit_nos' => $unit_nos,
		);
	}

	/**
	 * What a pool has for a need, or null when it does not fit.
	 *
	 * @param array $need Need.
	 * @param int   $pool Pool.
	 * @return array|null `free` (null = no limit), `unit_nos` (numbers it may get), `row`.
	 */
	protected function offer( array $need, $pool ) {

		if ( ! isset( $this->rows[ $pool ] ) ) {
			return null;
		}

		$capacity = $this->capacity( $need, $pool );
		$claims   = isset( $this->claims[ $pool ] ) ? $this->claims[ $pool ] : array();
		$free     = self::free( $claims, $capacity, $need['starts_utc'], $need['ends_utc'] );
		$numbers  = array();

		if ( null !== $free && $free < $need['units'] ) {
			return null;
		}

		if ( $need['named'] ) {

			$numbers = self::free_numbers( $claims, $capacity, $need['starts_utc'], $need['ends_utc'] );

			if ( count( $numbers ) < $need['units'] || array_diff( $need['unit_nos'], $numbers ) ) {
				return null;
			}
		}

		return array(
			'free'     => $free,
			'unit_nos' => $numbers,
			'row'      => $this->rows[ $pool ],
		);
	}

	/**
	 * Units free in every pool of a need, for the answer "full".
	 *
	 * @param array $need Need.
	 * @return array Pool id => units (null = no limit).
	 */
	protected function left( array $need ) {

		$left = array();

		foreach ( $need['any'] as $pool ) {
			$left[ $pool ] = isset( $this->rows[ $pool ] )
				? self::free( isset( $this->claims[ $pool ] ) ? $this->claims[ $pool ] : array(), $this->capacity( $need, $pool ), $need['starts_utc'], $need['ends_utc'] )
				: 0;
		}

		return $left;
	}

	/**
	 * Units there are for a need.
	 *
	 * @param array $need Need.
	 * @param int   $pool Pool.
	 * @return int|null
	 */
	protected function capacity( array $need, $pool ) {
		$own = isset( $this->rows[ $pool ]['capacity'] ) ? (int) $this->rows[ $pool ]['capacity'] : null;
		return null !== $need['capacity'] ? $need['capacity'] : $own;
	}

	/**
	 * One of the pools that fit: the plugin's choice, else the one it has now, else the first.
	 *
	 * @param array[] $free Pool id => offer, never empty.
	 * @param array   $need Need.
	 * @return int
	 */
	protected function pick( array $free, array $need ) {

		if ( $this->choose && count( $free ) > 1 ) {
			$pool = call_user_func( $this->choose, $free, $need, $this->picks );
			if ( is_numeric( $pool ) && isset( $free[ (int) $pool ] ) ) {
				return (int) $pool;
			}
		}

		foreach ( $need['now'] as $pool ) {
			if ( isset( $free[ $pool ] ) ) {
				return $pool;
			}
		}

		return (int) key( $free );
	}

	/**
	 * The numbers a need gets: those asked for, else those it had, else the lowest.
	 *
	 * @param array $need Need.
	 * @param int[] $free Free numbers.
	 * @return int[]
	 */
	protected static function numbers( array $need, array $free ) {

		if ( ! $need['named'] ) {
			return array();
		}

		$first = array_values( array_intersect( array_merge( $need['unit_nos'], $need['prefer'] ), $free ) );
		$out   = array_slice( array_values( array_unique( array_merge( $first, $free ) ) ), 0, $need['units'] );
		sort( $out );

		return $out;
	}

	/* ---------------------------------------------------------------- counting */

	/**
	 * Claims that touch a range. Back to back is not an overlap.
	 *
	 * @param array[] $claims Claims.
	 * @param string  $from   Start.
	 * @param string  $to     End.
	 * @return array[]
	 */
	protected static function touching( array $claims, $from, $to ) {

		$out = array();

		foreach ( $claims as $claim ) {
			if ( $claim['starts_utc'] < $to && $claim['ends_utc'] > $from ) {
				$out[] = $claim;
			}
		}

		return $out;
	}

	/**
	 * Units free during a whole range.
	 *
	 * @param array[]  $claims   Claims of the pool.
	 * @param int|null $capacity Units there are; null = no limit.
	 * @param string   $from     Start.
	 * @param string   $to       End.
	 * @return int|null Null = no limit.
	 */
	public static function free( array $claims, $capacity, $from, $to ) {

		$list = array();

		foreach ( self::touching( $claims, $from, $to ) as $claim ) {
			$list[] = array( $claim['starts_utc'], $claim['ends_utc'], (int) $claim['units'] );
		}

		$used = Holds::peak( $list, $from, $to );

		if ( null === $capacity ) {
			return $used >= self::WHOLE ? 0 : null;
		}

		return max( 0, (int) $capacity - $used );
	}

	/**
	 * Unit numbers that nobody has at any moment of a range.
	 *
	 * @param array[]  $claims   Claims of the pool.
	 * @param int|null $capacity Units there are.
	 * @param string   $from     Start.
	 * @param string   $to       End.
	 * @return int[]
	 */
	public static function free_numbers( array $claims, $capacity, $from, $to ) {

		$used = array();

		foreach ( self::touching( $claims, $from, $to ) as $claim ) {
			if ( $claim['units'] >= self::WHOLE ) {
				return array();
			}
			$used = array_merge( $used, $claim['unit_nos'] );
		}

		return $capacity ? array_values( array_diff( range( 1, (int) $capacity ), $used ) ) : array();
	}

	/**
	 * Moments with more in use than there is, or one number in use twice, where a customer is concerned.
	 *
	 * @param array[]  $claims   Claims of the pool.
	 * @param int|null $capacity Units there are.
	 * @param string   $from     Start.
	 * @param string   $to       End.
	 * @return array[] Each `starts_utc`, `ends_utc`, `units`, `capacity`, `holds`.
	 */
	public static function clashes( array $claims, $capacity, $from, $to ) {

		$claims = self::touching( $claims, $from, $to );
		$times  = array();
		$out    = array();

		foreach ( $claims as $claim ) {
			$times[] = max( $from, $claim['starts_utc'] );
			$times[] = min( $to, $claim['ends_utc'] );
		}

		$times = array_values( array_unique( $times ) );
		sort( $times );

		for ( $i = 0, $last = count( $times ) - 1; $i < $last; $i++ ) {

			$units  = 0;
			$holds  = array();
			$seen   = array();
			$twice  = false;
			$limits = array();

			foreach ( self::touching( $claims, $times[ $i ], $times[ $i + 1 ] ) as $claim ) {

				$units  += (int) $claim['units'];
				$holds[] = (int) $claim['hold_id'];
				$twice   = $twice || array_intersect( $seen, $claim['unit_nos'] );
				$seen    = array_merge( $seen, $claim['unit_nos'] );

				if ( empty( $claim['block_kind'] ) ) {
					$limits[] = isset( $claim['capacity'] ) ? (int) $claim['capacity'] : ( null === $capacity ? self::WHOLE - 1 : (int) $capacity );
				}
			}

			// Only blocks: nobody to disappoint.
			if ( ! $limits || ( $units <= max( $limits ) && ! $twice ) ) {
				continue;
			}

			$holds = array_values( array_unique( $holds ) );
			$end   = count( $out ) - 1;

			if ( $end >= 0 && $out[ $end ]['ends_utc'] === $times[ $i ] && $out[ $end ]['holds'] === $holds ) {
				$out[ $end ]['ends_utc'] = $times[ $i + 1 ];
				continue;
			}

			$out[] = array(
				'starts_utc' => $times[ $i ],
				'ends_utc'   => $times[ $i + 1 ],
				'units'      => $units,
				'capacity'   => max( $limits ),
				'holds'      => $holds,
			);
		}

		return $out;
	}
}
