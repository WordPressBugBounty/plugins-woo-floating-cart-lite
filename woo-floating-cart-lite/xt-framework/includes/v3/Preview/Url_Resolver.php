<?php
/**
 * Preview URL references.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Preview;

use XTFW\Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves the preview references of a schema to absolute URLs on this site:
 * `shop`, `product` (the schema's `preview.product` callable, else the latest published product), `cart`, `home`, `wishlist` (the plugin's
 * `page_id` field, else its first `page` field, else the page with the slug `wishlist`),
 * `page:<id>`, a site-relative path, or an absolute URL on this site.
 */
class Url_Resolver {

	/**
	 * Store (for page fields), or null.
	 *
	 * @var Store|null
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param Store|null $store Store.
	 */
	public function __construct( $store = null ) {
		$this->store = $store instanceof Store ? $store : null;
	}

	/**
	 * Resolve a reference.
	 *
	 * @param string $ref Reference.
	 * @return string Absolute URL, or '' when it cannot be resolved.
	 */
	public function resolve( $ref ) {

		$ref = trim( (string) $ref );
		$url = '';

		if ( 0 === strpos( $ref, 'page:' ) ) {
			$id  = absint( substr( $ref, 5 ) );
			$url = $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
		} elseif ( preg_match( '#^https?://#i', $ref ) ) {
			$url = $this->same_site( $ref ) ? $ref : '';
		} elseif ( 0 === strpos( $ref, '/' ) && 0 !== strpos( $ref, '//' ) ) {
			$url = home_url( $ref );
		} else {
			switch ( $ref ) {
				case 'home':
				case '':
					$url = home_url( '/' );
					break;
				case 'shop':
					$url = $this->wc_page( 'shop' );
					break;
				case 'cart':
					$url = $this->wc_page( 'cart' );
					break;
				case 'checkout':
					$url = $this->wc_page( 'checkout' );
					break;
				case 'product':
					$url = $this->product();
					break;
				case 'wishlist':
					$url = $this->wishlist();
					break;
			}
		}

		/**
		 * Filter a resolved preview URL.
		 *
		 * @param string     $url   URL ('' when unresolved).
		 * @param string     $ref   Reference.
		 * @param Store|null $store Store.
		 */
		return (string) apply_filters( 'xtfw_preview_url', $url, $ref, $this->store );
	}

	/**
	 * Is the URL on this site.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public function same_site( $url ) {

		// Backslashes, credentials and control characters are parsed differently by browsers and PHP.
		if ( ! is_string( $url ) || preg_match( '/[\\\\\s\x00-\x1f]/', $url ) ) {
			return false;
		}

		$home = wp_parse_url( home_url( '/' ) );
		$test = wp_parse_url( $url );

		if ( ! is_array( $home ) || ! is_array( $test ) || isset( $test['user'] ) || isset( $test['pass'] ) ) {
			return false;
		}

		$origin = function ( array $parts ) {
			$scheme = isset( $parts['scheme'] ) ? strtolower( $parts['scheme'] ) : '';
			$port   = isset( $parts['port'] ) ? (int) $parts['port'] : ( 'https' === $scheme ? 443 : 80 );
			return $scheme . '://' . ( isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '' ) . ':' . $port;
		};

		return isset( $home['host'], $test['host'] ) && $origin( $home ) === $origin( $test );
	}

	/**
	 * WooCommerce page.
	 *
	 * @param string $page shop|cart|checkout.
	 * @return string
	 */
	protected function wc_page( $page ) {

		if ( ! function_exists( 'wc_get_page_id' ) ) {
			return '';
		}

		$id = (int) wc_get_page_id( $page );

		if ( $id > 0 && 'publish' === get_post_status( $id ) ) {
			return (string) get_permalink( $id );
		}

		if ( 'shop' === $page && function_exists( 'get_post_type_archive_link' ) ) {
			$link = get_post_type_archive_link( 'product' );
			return $link ? (string) $link : '';
		}

		return '';
	}

	/**
	 * The plugin's preview product (schema `preview.product`), else the latest published product
	 * shown in the shop.
	 *
	 * @return string
	 */
	protected function product() {

		$url = $this->declared_product();

		if ( '' !== $url ) {
			return $url;
		}

		$args = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'posts_per_page'   => 1,
			'fields'           => 'ids',
			'no_found_rows'    => true,
			'suppress_filters' => false,
		);
		$ids  = array();

		// One shoppers find in the shop: a product hidden from it (an event ticket) opens a page without
		// a price or a button, where most settings have nothing to show.
		if ( taxonomy_exists( 'product_visibility' ) ) {
			$ids = get_posts(
				$args + array(
					'tax_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- One row, in the settings app only.
						array(
							'taxonomy' => 'product_visibility',
							'field'    => 'name',
							'terms'    => array( 'exclude-from-catalog' ),
							'operator' => 'NOT IN',
						),
					),
				)
			);
		}

		if ( ! $ids ) {
			$ids = get_posts( $args );
		}

		return $ids ? (string) get_permalink( (int) $ids[0] ) : '';
	}

	/**
	 * Permalink of the product returned by the schema's `preview.product` callable (an id or a
	 * WC_Product), '' when there is none, it fails, or the product is not published.
	 *
	 * @return string
	 */
	protected function declared_product() {

		$preview  = $this->store ? $this->store->schema()->preview() : array();
		$callback = isset( $preview['product'] ) ? $preview['product'] : null;

		if ( null === $callback || ! is_callable( $callback ) ) {
			return '';
		}

		try {
			$product = call_user_func( $callback, $this->store );
		} catch ( \Throwable $e ) {
			return '';
		}

		if ( is_object( $product ) && method_exists( $product, 'get_id' ) ) {
			$product = $product->get_id();
		}

		$id = is_numeric( $product ) ? absint( $product ) : 0;

		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * The plugin's wishlist page.
	 *
	 * @return string
	 */
	protected function wishlist() {

		$id = 0;

		if ( $this->store ) {
			$schema = $this->store->schema();
			$field  = $schema->has_field( 'page_id' ) ? 'page_id' : '';
			if ( '' === $field ) {
				foreach ( $schema->fields() as $candidate ) {
					if ( 'page' === $candidate['type'] ) {
						$field = $candidate['id'];
						break;
					}
				}
			}
			if ( '' !== $field ) {
				$id = absint( $this->store->get( $field ) );
			}
		}

		if ( ! $id ) {
			$page = get_page_by_path( 'wishlist' );
			$id   = $page ? (int) $page->ID : 0;
		}

		return $id && 'publish' === get_post_status( $id ) ? (string) get_permalink( $id ) : '';
	}
}
