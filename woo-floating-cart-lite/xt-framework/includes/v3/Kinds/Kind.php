<?php
/**
 * One kind of item.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Kinds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend it and register the class on `xtfw_item_kinds`. Only label(), post_types() and button() have
 * to be written; the rest answers from the post and can be replaced.
 *
 * Callers check visible() before anything else is shown (XTFW\Kinds::of() does), and escape what they
 * print; the methods that return HTML say so.
 */
abstract class Kind {

	const AVAILABLE = 'available';
	const FEW       = 'few';
	const FULL      = 'full';
	const WAITLIST  = 'waitlist';
	const SOON      = 'soon';
	const ENDED     = 'ended';
	const CANCELLED = 'cancelled';
	const NONE      = 'none';

	/**
	 * Id it is registered under.
	 *
	 * @var string
	 */
	protected $id = '';

	/**
	 * Name of the kind.
	 *
	 * @param int $count 1 for the singular, else the plural.
	 * @return string
	 */
	abstract public function label( $count = 1 );

	/**
	 * Post types of its items.
	 *
	 * @return string[]
	 */
	abstract public function post_types();

	/**
	 * The main button.
	 *
	 * @param int $item_id Item.
	 * @return array|null `label`, `url`; optional `attrs` (name => value: how the plugin's own script opens
	 *                    its sheet instead), `needs_choice` (default true: it cannot be added in one click).
	 *                    Null: no button.
	 */
	abstract public function button( $item_id );

	/**
	 * Id it is registered under.
	 *
	 * @return string
	 */
	final public function id() {
		return $this->id;
	}

	/**
	 * Set by the registry.
	 *
	 * @param string $id Id.
	 */
	final public function set_id( $id ) {
		$this->id = (string) $id;
	}

	/**
	 * Is it an item of this kind.
	 *
	 * @param int $item_id Item.
	 * @return bool
	 */
	public function exists( $item_id ) {
		return in_array( get_post_type( $item_id ), $this->post_types(), true );
	}

	/**
	 * May a visitor see it. Default: published without a password, or the visitor may read it.
	 *
	 * @param int $item_id Item.
	 * @param int $user_id Visitor, 0 = not logged in.
	 * @return bool
	 */
	public function visible( $item_id, $user_id ) {

		$post = get_post( $item_id );

		if ( ! $post ) {
			return false;
		}

		if ( 'publish' === $post->post_status ) {
			return '' === (string) $post->post_password;
		}

		return 'private' === $post->post_status && $user_id > 0 && user_can( $user_id, 'read_post', $item_id );
	}

	/**
	 * Title, plain text.
	 *
	 * @param int $item_id Item.
	 * @return string
	 */
	public function title( $item_id ) {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $item_id ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Address of its page.
	 *
	 * @param int $item_id Item.
	 * @return string
	 */
	public function url( $item_id ) {
		return (string) get_permalink( $item_id );
	}

	/**
	 * Picture.
	 *
	 * @param int $item_id Item.
	 * @return int Attachment; 0 = none.
	 */
	public function image_id( $item_id ) {
		return (int) get_post_thumbnail_id( $item_id );
	}

	/**
	 * Price as a customer reads it, plain text: "From $25", "Free". '' = no price, or it may not be shown.
	 *
	 * @param int $item_id Item.
	 * @return string
	 */
	public function price( $item_id ) {
		return '';
	}

	/**
	 * Can it be had now.
	 *
	 * @param int $item_id Item.
	 * @return array `status` (one of the constants), `text` (plain; '' = nothing to say), `buyable` (bool).
	 */
	public function availability( $item_id ) {
		return array(
			'status'  => self::NONE,
			'text'    => '',
			'buyable' => false,
		);
	}

	/**
	 * Short facts, the most important first: cards show two, a comparison all.
	 *
	 * @param int $item_id Item.
	 * @return array[] Each `key` (the same for the same fact on every item), `label`, `text` (plain); optional `iso` (a date, for `<time>`) and `icon`.
	 */
	public function facts( $item_id ) {
		return array();
	}

	/**
	 * What a quick view shows, as safe HTML. '' = the caller shows a simple card, or a link to the page.
	 *
	 * Load the scripts and styles it needs here with wp_enqueue_*; the caller sends them along.
	 *
	 * @param int   $item_id Item.
	 * @param array $args    `context` (who asks, for example `quick-view`).
	 * @return string
	 */
	public function quick_view( $item_id, array $args = array() ) {
		return '';
	}

	/**
	 * Unix time at which what was said here stops being true (a price ends, a date passes), for caches and indexes.
	 *
	 * @param int $item_id Item.
	 * @return int 0 = not known.
	 */
	public function fresh_until( $item_id ) {
		return 0;
	}

	/**
	 * Everything a card needs.
	 *
	 * @param int $item_id Item.
	 * @return array `kind`, `id`, `title`, `url`, `image_id`, `price`, `availability`, `button`, `facts`.
	 */
	public function view( $item_id ) {
		return array(
			'kind'         => $this->id,
			'id'           => (int) $item_id,
			'title'        => $this->title( $item_id ),
			'url'          => $this->url( $item_id ),
			'image_id'     => $this->image_id( $item_id ),
			'price'        => $this->price( $item_id ),
			'availability' => $this->availability( $item_id ),
			'button'       => $this->button( $item_id ),
			'facts'        => $this->facts( $item_id ),
		);
	}
}
