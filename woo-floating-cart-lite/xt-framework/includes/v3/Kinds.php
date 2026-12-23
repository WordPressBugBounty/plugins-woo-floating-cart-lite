<?php
/**
 * Item kinds: things beside products that XT plugins can show and save.
 *
 * @package XTFW_Framework
 */

namespace XTFW;

use XTFW\Kinds\Kind;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The registry. A plugin adds its kind on the filter `xtfw_item_kinds`; a plugin that shows or saves
 * items asks here only after its own product check said no:
 *
 *     $item = wc_get_product( $id );
 *     if ( ! $item || ! $item->is_visible() ) {
 *         $kind = XTFW\Kinds::of( $id );          // null: nobody knows it, or this visitor may not see it
 *         $card = $kind ? $kind->view( $id ) : null;
 *     }
 *
 * Items are WordPress posts, so their ids never clash with those of products. With no kind registered
 * every answer is null and no query is made.
 */
class Kinds {

	/**
	 * Kinds by id, once asked for.
	 *
	 * @var Kind[]|null
	 */
	protected static $kinds = null;

	/**
	 * Every kind.
	 *
	 * @return Kind[] By id.
	 */
	public static function all() {

		// Not remembered before init: a plugin loaded later may still add its kind.
		if ( null !== self::$kinds ) {
			return self::$kinds;
		}

		/**
		 * Item kinds.
		 *
		 * @param array $kinds id => name of a class that extends XTFW\Kinds\Kind, or an object of one.
		 */
		$given = apply_filters( 'xtfw_item_kinds', array() );
		$kinds = array();

		foreach ( is_array( $given ) ? $given : array() as $id => $kind ) {

			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9_-]{1,40}$/', $id ) || 'product' === $id ) {
				continue;
			}

			if ( is_string( $kind ) && is_subclass_of( $kind, Kind::class ) ) {
				$kind = new $kind();
			}

			if ( $kind instanceof Kind ) {
				$kinds[ $id ] = $kind;
				$kind->set_id( $id );
			}
		}

		if ( did_action( 'init' ) ) {
			self::$kinds = $kinds;
		}

		return $kinds;
	}

	/**
	 * A kind by its id.
	 *
	 * @param string $id Kind.
	 * @return Kind|null
	 */
	public static function get( $id ) {

		$kinds = self::all();

		return is_string( $id ) && isset( $kinds[ $id ] ) ? $kinds[ $id ] : null;
	}

	/**
	 * The kind of an item that exists and that the visitor may see.
	 *
	 * @param int      $item_id Item.
	 * @param int|null $user_id Visitor; null = the current one, 0 = someone not logged in (mail, feeds, caches).
	 * @return Kind|null
	 */
	public static function of( $item_id, $user_id = null ) {

		$kind = self::known( $item_id );

		return $kind && $kind->visible( (int) $item_id, null === $user_id ? get_current_user_id() : (int) $user_id ) ? $kind : null;
	}

	/**
	 * The kind of an item that exists, whoever may see it. For the admin and for clearing up; use of() to show it.
	 *
	 * @param int $item_id Item.
	 * @return Kind|null
	 */
	public static function known( $item_id ) {

		$item_id = is_numeric( $item_id ) ? (int) $item_id : 0;

		if ( $item_id <= 0 ) {
			return null;
		}

		foreach ( self::all() as $kind ) {
			if ( $kind->exists( $item_id ) ) {
				return $kind;
			}
		}

		return null;
	}

	/**
	 * What to show of an item: Kind::view() of its kind.
	 *
	 * @param int      $item_id Item.
	 * @param int|null $user_id As of().
	 * @return array|null
	 */
	public static function view( $item_id, $user_id = null ) {

		$kind = self::of( $item_id, $user_id );

		return $kind ? $kind->view( (int) $item_id ) : null;
	}

	/**
	 * Post types of every kind, for pickers and indexes.
	 *
	 * @return array<string,string> Post type => kind id.
	 */
	public static function post_types() {

		$out = array();

		foreach ( self::all() as $id => $kind ) {
			foreach ( $kind->post_types() as $type ) {
				$out += array( $type => $id );
			}
		}

		return $out;
	}

	/**
	 * Forget the kinds (tests).
	 */
	public static function reset() {
		self::$kinds = null;
	}
}
