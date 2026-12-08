<?php
/**
 * Targeting rules.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Evaluates the value of a `rules` field.
 *
 * A value looks like this:
 *
 *     array( 'match' => 'all'|'any', 'conditions' => array( array( 'type' => 'category', 'op' => 'in', 'value' => array( 12 ) ) ) )
 *
 * Against `array( 'product' => WC_Product|null, 'user' => WP_User|null, 'now' => timestamp, 'device' => desktop|tablet|phone|null )`.
 * Empty rules match everything. A condition that cannot be evaluated (unknown type, an op the type
 * does not take, a product condition without a product) is false: rules fail closed.
 */
class Matcher {

	/**
	 * Ops each type accepts.
	 */
	const TYPES = array(
		'product'   => array( 'in', 'not_in' ),
		'category'  => array( 'in', 'not_in' ),
		'tag'       => array( 'in', 'not_in' ),
		'attribute' => array( 'in', 'not_in' ),
		'stock'     => array( 'in', 'not_in', 'is' ),
		'price'     => array( 'between', 'not_in' ),
		'on_sale'   => array( 'is' ),
		'user_role' => array( 'in', 'not_in' ),
		'logged_in' => array( 'is' ),
		'device'    => array( 'in', 'not_in', 'is' ),
		'date'      => array( 'between', 'not_in' ),
	);

	const OPS = array( 'in', 'not_in', 'between', 'is' );

	/**
	 * Unknown types already logged in this request.
	 *
	 * @var array
	 */
	protected static $logged = array();

	/**
	 * Condition types and their ops (filter `xtfw_rules_types`).
	 *
	 * @return array<string,string[]>
	 */
	public static function types() {
		/**
		 * Rule condition types: type => accepted ops. Add a type's evaluation with `xtfw_rules_match_{type}`.
		 *
		 * @param array $types Types.
		 */
		return (array) apply_filters( 'xtfw_rules_types', self::TYPES );
	}

	/**
	 * Do the rules match the context.
	 *
	 * @param mixed $rules   Rules value.
	 * @param array $context product, user, now, device.
	 * @return bool
	 */
	public static function matches( $rules, array $context = array() ) {

		if ( ! is_array( $rules ) ) {
			return true;
		}

		$conditions = isset( $rules['conditions'] ) && is_array( $rules['conditions'] ) ? array_values( $rules['conditions'] ) : array();

		if ( ! $conditions ) {
			return true;
		}

		$any = isset( $rules['match'] ) && 'any' === $rules['match'];

		foreach ( $conditions as $condition ) {

			$result = is_array( $condition ) && self::condition( $condition, $context );

			if ( $any && $result ) {
				return true;
			}

			if ( ! $any && ! $result ) {
				return false;
			}
		}

		return ! $any;
	}

	/**
	 * Evaluate one condition.
	 *
	 * @param array $condition type, op, value.
	 * @param array $context   Context.
	 * @return bool
	 */
	public static function condition( array $condition, array $context ) {

		$type  = isset( $condition['type'] ) ? (string) $condition['type'] : '';
		$op    = isset( $condition['op'] ) ? (string) $condition['op'] : '';
		$value = isset( $condition['value'] ) ? $condition['value'] : null;
		$types = self::types();

		if ( ! isset( $types[ $type ] ) ) {
			self::log_unknown( $type );
			return false;
		}

		if ( ! in_array( $op, (array) $types[ $type ], true ) ) {
			return false;
		}

		$product = isset( $context['product'] ) && is_object( $context['product'] ) ? $context['product'] : null;
		$user    = isset( $context['user'] ) && is_object( $context['user'] ) ? $context['user'] : null;
		$now     = isset( $context['now'] ) ? (int) $context['now'] : time();

		switch ( $type ) {

			case 'product':
				if ( ! $product ) {
					return false;
				}
				return self::in_list( $op, self::product_ids( $product ), self::ids( $value ) );

			case 'category':
			case 'tag':
				if ( ! $product ) {
					return false;
				}
				$taxonomy = 'category' === $type ? 'product_cat' : 'product_tag';
				return self::in_list( $op, self::term_ids( $product, $taxonomy, 'category' === $type ), self::ids( $value ) );

			case 'attribute':
				if ( ! $product || ! is_array( $value ) || empty( $value['taxonomy'] ) ) {
					return false;
				}
				return self::in_list( $op, self::attribute_terms( $product, (string) $value['taxonomy'] ), self::strings( isset( $value['terms'] ) ? $value['terms'] : array() ) );

			case 'stock':
				if ( ! $product || ! method_exists( $product, 'get_stock_status' ) ) {
					return false;
				}
				return self::in_list( 'is' === $op ? 'in' : $op, array( (string) $product->get_stock_status() ), self::strings( $value ) );

			case 'price':
				if ( ! $product || ! method_exists( $product, 'get_price' ) || '' === (string) $product->get_price() ) {
					return false;
				}
				$inside = self::between( (float) $product->get_price(), $value );
				return null === $inside ? false : ( 'between' === $op ? $inside : ! $inside );

			case 'on_sale':
				if ( ! $product || ! method_exists( $product, 'is_on_sale' ) ) {
					return false;
				}
				return (bool) $product->is_on_sale() === self::bool( $value );

			case 'user_role':
				$roles = $user && isset( $user->roles ) && $user->ID ? array_values( (array) $user->roles ) : array( 'guest' );
				return self::in_list( $op, $roles, self::strings( $value ) );

			case 'logged_in':
				$logged_in = $user ? (bool) $user->ID : ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() );
				return self::bool( $value ) === $logged_in;

			case 'device':
				return self::in_list( 'is' === $op ? 'in' : $op, array( self::device( $context ) ), self::strings( $value ) );

			case 'date':
				$inside = self::in_dates( $now, $value );
				return null === $inside ? false : ( 'between' === $op ? $inside : ! $inside );
		}

		/**
		 * Evaluate a condition of a type added with `xtfw_rules_types`.
		 *
		 * @param bool   $result    Result (false: fail closed).
		 * @param array  $condition Condition.
		 * @param array  $context   Context.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- xtfw_ prefixed.
		return (bool) apply_filters( 'xtfw_rules_match_' . $type, false, $condition, $context );
	}

	/**
	 * Log an unknown type once per request (WP_DEBUG only).
	 *
	 * @param string $type Type.
	 * @return void
	 */
	protected static function log_unknown( $type ) {

		if ( isset( self::$logged[ $type ] ) ) {
			return;
		}

		self::$logged[ $type ] = true;

		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug-only notice for developers.
			error_log( sprintf( 'XT Framework rules: unknown condition type "%s" never matches.', $type ) );
		}
	}

	/**
	 * `in` / `not_in` between two lists (any shared item).
	 *
	 * @param string $op     in|not_in.
	 * @param array  $have   Values of the context.
	 * @param array  $wanted Values of the condition.
	 * @return bool
	 */
	protected static function in_list( $op, array $have, array $wanted ) {

		$have   = array_map( 'strval', $have );
		$wanted = array_map( 'strval', $wanted );
		$hit    = (bool) array_intersect( $have, $wanted );

		return 'not_in' === $op ? ! $hit : $hit;
	}

	/**
	 * Ids from a list, a single value or a comma-separated string.
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	protected static function ids( $value ) {
		return array_values( array_filter( array_map( 'intval', self::strings( $value ) ) ) );
	}

	/**
	 * Strings from a list, a single value or a comma-separated string.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	protected static function strings( $value ) {

		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		$out = array();

		foreach ( (array) $value as $item ) {
			if ( is_scalar( $item ) && '' !== trim( (string) $item ) ) {
				$out[] = trim( (string) $item );
			}
		}

		return $out;
	}

	/**
	 * Boolean of a condition value.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	protected static function bool( $value ) {
		if ( is_string( $value ) ) {
			return ! in_array( strtolower( $value ), array( '', '0', 'false', 'no', 'off' ), true );
		}
		return (bool) $value;
	}

	/**
	 * Product and parent ids.
	 *
	 * @param object $product Product.
	 * @return int[]
	 */
	protected static function product_ids( $product ) {

		$ids = array( (int) $product->get_id() );

		if ( method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ) {
			$ids[] = (int) $product->get_parent_id();
		}

		return $ids;
	}

	/**
	 * Term ids of a product (the parent's for a variation), with ancestors for hierarchical taxonomies.
	 *
	 * @param object $product   Product.
	 * @param string $taxonomy  Taxonomy.
	 * @param bool   $ancestors Add ancestors.
	 * @return int[]
	 */
	protected static function term_ids( $product, $taxonomy, $ancestors ) {

		$id = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();

		$terms = function_exists( 'wc_get_product_term_ids' ) ? (array) wc_get_product_term_ids( $id, $taxonomy ) : array();

		if ( $ancestors && function_exists( 'get_ancestors' ) ) {
			foreach ( $terms as $term ) {
				$terms = array_merge( $terms, (array) get_ancestors( (int) $term, $taxonomy, 'taxonomy' ) );
			}
		}

		return array_values( array_unique( array_map( 'intval', $terms ) ) );
	}

	/**
	 * Attribute values of a product for a taxonomy (`pa_color`): term ids and slugs; a variation adds its own value.
	 *
	 * @param object $product  Product.
	 * @param string $taxonomy Taxonomy.
	 * @return string[]
	 */
	protected static function attribute_terms( $product, $taxonomy ) {

		$id  = method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() ? (int) $product->get_parent_id() : (int) $product->get_id();
		$out = array();

		if ( function_exists( 'wc_get_product_terms' ) ) {
			foreach ( (array) wc_get_product_terms( $id, $taxonomy ) as $term ) {
				if ( is_object( $term ) ) {
					$out[] = (string) $term->term_id;
					$out[] = (string) $term->slug;
				}
			}
		}

		if ( method_exists( $product, 'get_parent_id' ) && $product->get_parent_id() && method_exists( $product, 'get_attributes' ) ) {
			$attributes = (array) $product->get_attributes();
			if ( isset( $attributes[ $taxonomy ] ) && is_scalar( $attributes[ $taxonomy ] ) && '' !== (string) $attributes[ $taxonomy ] ) {
				// A variation matches its own value only.
				$slug = (string) $attributes[ $taxonomy ];
				$out  = array( $slug );
				if ( function_exists( 'get_term_by' ) ) {
					$term = get_term_by( 'slug', $slug, $taxonomy );
					if ( $term ) {
						$out[] = (string) $term->term_id;
					}
				}
			}
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Is a number inside `{ min, max }` (either side optional, inclusive).
	 *
	 * @param float $number Number.
	 * @param mixed $range  Range.
	 * @return bool|null Null when the range is not usable.
	 */
	protected static function between( $number, $range ) {

		if ( ! is_array( $range ) ) {
			return null;
		}

		$min = isset( $range['min'] ) && is_numeric( $range['min'] ) ? (float) $range['min'] : null;
		$max = isset( $range['max'] ) && is_numeric( $range['max'] ) ? (float) $range['max'] : null;

		if ( null === $min && null === $max ) {
			return null;
		}

		return ( null === $min || $number >= $min ) && ( null === $max || $number <= $max );
	}

	/**
	 * Is a time inside `{ from, to }` (site timezone; a date without a time covers the whole day).
	 *
	 * @param int   $now   Time.
	 * @param mixed $range Range.
	 * @return bool|null
	 */
	protected static function in_dates( $now, $range ) {

		if ( ! is_array( $range ) ) {
			return null;
		}

		$from = isset( $range['from'] ) ? self::time( $range['from'], false ) : null;
		$to   = isset( $range['to'] ) ? self::time( $range['to'], true ) : null;

		if ( null === $from && null === $to ) {
			return null;
		}

		return ( null === $from || $now >= $from ) && ( null === $to || $now <= $to );
	}

	/**
	 * Parse a date (site timezone).
	 *
	 * @param mixed $value Y-m-d or Y-m-d H:i[:s].
	 * @param bool  $end   A bare date means the end of that day.
	 * @return int|null
	 */
	protected static function time( $value, $end ) {

		if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', trim( $value ) ) ) {
			return null;
		}

		$value = trim( $value );

		if ( 10 === strlen( $value ) ) {
			$value .= $end ? ' 23:59:59' : ' 00:00:00';
		}

		$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$date = date_create_immutable( $value, $zone );

		return $date ? $date->getTimestamp() : null;
	}

	/**
	 * Device of the request: the context hint, else phone when wp_is_mobile(), else desktop.
	 *
	 * @param array $context Context.
	 * @return string
	 */
	protected static function device( array $context ) {

		if ( isset( $context['device'] ) && in_array( $context['device'], array( 'desktop', 'tablet', 'phone' ), true ) ) {
			return $context['device'];
		}

		return function_exists( 'wp_is_mobile' ) && wp_is_mobile() ? 'phone' : 'desktop';
	}

	// ----- Field type. -----

	/**
	 * Sanitize a rules value: `{ match, conditions: [{ type, op, value }] }`.
	 *
	 * @param mixed $value Value.
	 * @return array
	 */
	public static function sanitize( $value ) {

		$value = is_array( $value ) ? $value : array();
		$out   = array(
			'match'      => isset( $value['match'] ) && 'any' === $value['match'] ? 'any' : 'all',
			'conditions' => array(),
		);
		$types = self::types();

		foreach ( isset( $value['conditions'] ) && is_array( $value['conditions'] ) ? $value['conditions'] : array() as $condition ) {

			if ( ! is_array( $condition ) || empty( $condition['type'] ) || ! is_string( $condition['type'] ) ) {
				continue;
			}

			$type = $condition['type'];

			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}

			$op = isset( $condition['op'] ) && in_array( $condition['op'], (array) $types[ $type ], true ) ? $condition['op'] : reset( $types[ $type ] );

			$out['conditions'][] = array(
				'type'  => $type,
				'op'    => $op,
				'value' => self::sanitize_value( $type, isset( $condition['value'] ) ? $condition['value'] : null ),
			);
		}

		return $out;
	}

	/**
	 * Sanitize a condition value by type.
	 *
	 * @param string $type  Type.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	public static function sanitize_value( $type, $value ) {

		switch ( $type ) {

			case 'product':
			case 'category':
			case 'tag':
				return self::ids( $value );

			case 'attribute':
				$value = is_array( $value ) ? $value : array();
				return array(
					'taxonomy' => isset( $value['taxonomy'] ) && is_string( $value['taxonomy'] ) ? sanitize_key( $value['taxonomy'] ) : '',
					'terms'    => array_map( 'sanitize_title', self::strings( isset( $value['terms'] ) ? $value['terms'] : array() ) ),
				);

			case 'stock':
				return array_values( array_intersect( self::strings( $value ), array( 'instock', 'outofstock', 'onbackorder' ) ) );

			case 'device':
				return array_values( array_intersect( self::strings( $value ), array( 'desktop', 'tablet', 'phone' ) ) );

			case 'user_role':
				return array_values( array_map( 'sanitize_key', self::strings( $value ) ) );

			case 'price':
				$value = is_array( $value ) ? $value : array();
				return array(
					'min' => isset( $value['min'] ) && is_numeric( $value['min'] ) ? $value['min'] + 0 : null,
					'max' => isset( $value['max'] ) && is_numeric( $value['max'] ) ? $value['max'] + 0 : null,
				);

			case 'date':
				$value = is_array( $value ) ? $value : array();
				return array(
					'from' => isset( $value['from'] ) && null !== self::time( $value['from'], false ) ? trim( $value['from'] ) : '',
					'to'   => isset( $value['to'] ) && null !== self::time( $value['to'], true ) ? trim( $value['to'] ) : '',
				);

			case 'on_sale':
			case 'logged_in':
				return self::bool( $value );
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : ( is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : null );
	}

	/**
	 * JSON Schema of a rules value.
	 *
	 * @return array
	 */
	public static function json_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'match'      => array(
					'type' => 'string',
					'enum' => array( 'all', 'any' ),
				),
				'conditions' => array(
					'type'  => 'array',
					'items' => array(
						'type'       => 'object',
						'properties' => array(
							'type' => array(
								'type' => 'string',
								'enum' => array_keys( self::types() ),
							),
							'op'   => array(
								'type' => 'string',
								'enum' => self::OPS,
							),
						),
					),
				),
			),
		);
	}
}
