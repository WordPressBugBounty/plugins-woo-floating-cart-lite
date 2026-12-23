<?php
/**
 * XT dashboard: the XT catalogue (recommendations) and recent changelog entries.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Do more" (one or two honest suggestions, dismissible) and "What's new" (latest changelog lines of
 * the installed plugins). Public wording only: Free, Pro, bundle; never the billing provider.
 */
class Catalog {

	/**
	 * Every XT plugin: slug => { name, pitch, url, pairs: slugs it fits with, category, pro: sells
	 * a Pro plan, wporg: WordPress.org slug when known, bundle: part of XT All Access, icon }. The list bundled here, updated by the
	 * live list from xplodedthemes.com where the site owner allowed it (Feed).
	 *
	 * @return array
	 */
	public static function plugins() {

		$catalog = array(
			'xt-wishlist'                  => array(
				'name'  => __( 'Wishlist', 'xt-framework' ),
				'pitch' => __( 'Shoppers save products for later; price-drop and back-in-stock emails bring them back.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-wishlist/',
				'pairs' => array( 'xt-compare', 'xt-woo-quick-view', 'xt-product-boosters', 'xt-woo-points-rewards' ),
			),
			'xt-compare'                   => array(
				'name'  => __( 'Compare', 'xt-framework' ),
				'pitch' => __( 'A side-by-side table that helps shoppers choose between similar products.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-compare/',
				'pairs' => array( 'xt-wishlist', 'xt-product-filters', 'xt-woo-quick-view' ),
			),
			'xt-live-search'               => array(
				'name'  => __( 'Live Search', 'xt-framework' ),
				'pitch' => __( 'Instant product results as shoppers type, with a list of searches that found nothing.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-live-search/',
				'pairs' => array( 'xt-product-filters', 'xt-mega-menu' ),
			),
			'xt-product-filters'           => array(
				'name'  => __( 'Product Filters', 'xt-framework' ),
				'pitch' => __( 'Fast filters by category, attribute, price and stock, without page reloads.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-product-filters/',
				'pairs' => array( 'xt-live-search', 'xt-woo-variation-swatches', 'xt-compare' ),
			),
			'xt-woo-quick-view'            => array(
				'name'  => __( 'Quick View', 'xt-framework' ),
				'pitch' => __( 'Product details and Add to Cart in a modal, straight from the shop grid.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-quick-view/',
				'pairs' => array( 'xt-woo-variation-swatches', 'xt-lookbook', 'xt-wishlist' ),
			),
			'xt-woo-variation-swatches'    => array(
				'name'  => __( 'Variation Swatches', 'xt-framework' ),
				'pitch' => __( 'Colour, image and label swatches instead of dropdowns, on product pages and grids.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-variation-swatches/',
				'pairs' => array( 'xt-woo-quick-view', 'xt-woo-variations-as-singles', 'xt-product-filters' ),
			),
			'xt-woo-floating-cart'         => array(
				'name'  => __( 'Floating Cart', 'xt-framework' ),
				'pitch' => __( 'A cart that slides in on every page, so shoppers never leave the product they are on.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-floating-cart/',
				'pairs' => array( 'xt-product-boosters', 'xt-woo-quick-view' ),
			),
			'xt-product-boosters'          => array(
				'name'  => __( 'Product Boosters', 'xt-framework' ),
				'pitch' => __( 'Sticky add-to-cart bar, bought together offers, size guides and Buy Now on product pages.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-product-boosters/',
				'pairs' => array( 'xt-woo-floating-cart', 'xt-wishlist' ),
			),
			'xt-lookbook'                  => array(
				'name'  => __( 'Lookbook', 'xt-framework' ),
				'pitch' => __( 'Shoppable photos with hotspots that open the product, for collections and campaigns.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-lookbook/',
				'pairs' => array( 'xt-woo-quick-view', 'xt-mega-menu' ),
			),
			'xt-mega-menu'                 => array(
				'name'  => __( 'Mega Menu', 'xt-framework' ),
				'pitch' => __( 'Wide menu panels with categories, products and images, built for shop navigation.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-mega-menu/',
				'pairs' => array( 'xt-live-search', 'xt-lookbook' ),
			),
			'xt-starter-sites'             => array(
				'name'  => __( 'Starter Sites', 'xt-framework' ),
				'pitch' => __( 'Complete starter stores for the Vitrine theme: preview one, import all of it or only what you pick, and remove it cleanly.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/xt-starter-sites/',
				'pairs' => array(),
			),
			'xt-woo-points-rewards'        => array(
				'name'  => __( 'Points & Rewards', 'xt-framework' ),
				'pitch' => __( 'Customers earn points on orders and spend them as discounts.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-points-rewards/',
				'pairs' => array( 'xt-wishlist' ),
			),
			'xt-product-addons'            => array(
				'name'  => __( 'Product Add-ons', 'xt-framework' ),
				'pitch' => __( 'Text, swatches, uploads and dates on any product, each choice priced and carried to the order.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-product-addons/',
				'pairs' => array( 'xt-woo-variation-swatches', 'xt-product-boosters' ),
			),
			'xt-waiting-list'              => array(
				'name'  => __( 'Waiting List', 'xt-framework' ),
				'pitch' => __( 'A waiting list on every sold-out product, and an email the moment it is back in stock.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-waiting-list/',
				'pairs' => array( 'xt-wishlist', 'xt-product-boosters' ),
			),
			'xt-woo-catalog-mode'          => array(
				'name'  => __( 'Catalog Mode', 'xt-framework' ),
				'pitch' => __( 'Turn the store into a catalogue: Add to Cart and checkout step aside while every product stays on show.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-catalog-mode/',
				'pairs' => array(),
			),
			'xt-woo-variations-as-singles' => array(
				'name'  => __( 'Variations As Singles', 'xt-framework' ),
				'pitch' => __( 'Every colour or size shows in the shop as a product of its own, with its own photo, title and price.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-variations-as-singles/',
				'pairs' => array( 'xt-woo-variation-swatches', 'xt-product-filters' ),
			),
			'xt-woo-ajax-add-to-cart'      => array(
				'name'  => __( 'Ajax Add To Cart', 'xt-framework' ),
				'pitch' => __( 'Add to cart from the shop and product pages, and the cart updates in place without a reload.', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/woo-ajax-add-to-cart/',
				'pairs' => array( 'xt-woo-floating-cart' ),
				'pro'   => false,
			),
		);

		foreach ( $catalog as $slug => $item ) {
			$catalog[ $slug ]['category'] = self::category( $slug );
			$catalog[ $slug ]['pro']      = isset( $item['pro'] ) ? (bool) $item['pro'] : true;
			$catalog[ $slug ]['wporg']    = '';
			$catalog[ $slug ]['bundle']   = isset( $item['bundle'] ) ? (bool) $item['bundle'] : true;
			$catalog[ $slug ]['icon']     = self::icon( $slug );
		}

		// The live list from xplodedthemes.com (Feed): its links, category, Pro, All Access and
		// WordPress.org slug win; names, pitches and icons stay ours where this list has them. Plugins it adds
		// (released after this framework copy) join with what the site says about them.
		foreach ( array_diff_key( Feed::plugins(), array_flip( self::HIDDEN ) ) as $slug => $row ) {
			if ( isset( $catalog[ $slug ] ) ) {
				$catalog[ $slug ] = array_merge( $catalog[ $slug ], array_intersect_key( $row, array_flip( array( 'url', 'category', 'pro', 'wporg', 'bundle' ) ) ) );
				if ( '' === $catalog[ $slug ]['icon'] ) {
					$catalog[ $slug ]['icon'] = (string) $row['icon'];
				}
			} else {
				$catalog[ $slug ] = array_merge( $row, array( 'pairs' => array() ) );
				unset( $catalog[ $slug ]['slug'] );
			}
		}

		/**
		 * XT plugins the dashboard may suggest.
		 *
		 * @param array $catalog slug => { name, pitch, url, pairs, category, pro, wporg, bundle, icon }.
		 */
		return (array) apply_filters( 'xtfw_dashboard_catalog', $catalog );
	}

	/**
	 * A plugin's icon as xplodedthemes.com shows it, from the copy bundled with the framework
	 * (never loaded from our site). '' when this framework copy has none.
	 *
	 * @param string $slug XT slug.
	 * @return string URL.
	 */
	public static function icon( $slug ) {

		$dir  = dirname( __DIR__, 3 ) . '/assets/images/plugins';
		$file = preg_replace( '/[^a-z0-9-]/', '', (string) $slug ) . '.webp';

		return function_exists( 'xtfw_dir_url' ) && is_readable( $dir . '/' . $file ) ? xtfw_dir_url( $dir ) . '/' . $file : '';
	}

	/**
	 * The XT slug of a WordPress.org listing. The directory's slugs carry suffixes ours don't
	 * (`xt-compare-for-woocommerce` is `xt-compare`), and a listing can go live before this
	 * framework copy or the live list knows it, so the suffixes are dropped by rule.
	 *
	 * @param string $org_slug WordPress.org slug.
	 * @param array  $aliases  WordPress.org slug => XT slug, for the ones no rule covers.
	 * @return string
	 */
	public static function slug_from_wporg( $org_slug, array $aliases = array() ) {

		$org_slug = (string) $org_slug;

		return isset( $aliases[ $org_slug ] ) ? (string) $aliases[ $org_slug ] : (string) preg_replace( array( '/-(lite|pro)$/', '/-for-woocommerce$/' ), '', $org_slug );
	}

	/**
	 * The category id of plugins that work without WooCommerce (a lowercase id, not the name).
	 */
	const WP = 'wordpress'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- An id, not the brand name.

	/**
	 * Plugins that work without WooCommerce: the "WordPress" category (3.0.0.38). Everything else
	 * XT makes is a WooCommerce plugin. Shared with the main site's catalogue.
	 */
	const WORDPRESS_PLUGINS = array( 'wpide', 'xt-mega-menu', 'xt-starter-sites' );

	/**
	 * XT plugins Browse plugins never lists, whatever the live list or WordPress.org says (Georges,
	 * 2026-12-20): sold on their own pages, not part of XT All Access.
	 */
	const HIDDEN = array( 'wpide', 'slick-menu' );

	/**
	 * Admin page (`admin.php?page=`) of catalogue plugins that don't run on the XT framework, for
	 * their Open action.
	 */
	const ADMIN_PAGES = array( 'wpide' => 'wpide' );

	/**
	 * A plugin's category: 'woocommerce' or self::WP (no WooCommerce needed).
	 *
	 * @param string $slug XT slug (or WordPress.org slug for plugins outside the framework).
	 * @param string $name Name, for plugins the lists don't know.
	 * @return string
	 */
	public static function category( $slug, $name = '' ) {

		if ( in_array( (string) $slug, self::WORDPRESS_PLUGINS, true ) ) {
			return self::WP;
		}

		$known = array( 'xt-wishlist', 'xt-compare', 'xt-live-search', 'xt-product-filters', 'xt-lookbook', 'xt-product-boosters' );

		if ( in_array( (string) $slug, $known, true ) || 0 === strpos( (string) $slug, 'xt-woo-' ) || false !== stripos( (string) $slug . ' ' . $name, 'woo' ) ) {
			return 'woocommerce';
		}

		return '' === (string) $name ? 'woocommerce' : self::WP;
	}

	/**
	 * One or two suggestions: the catalogue plugin that fits most of what is installed, and the
	 * bundle when two or more Pro plugins are installed and no bundle is active.
	 *
	 * @param array[] $rows      Dashboard rows (slug, name, tier).
	 * @param array   $dismissed Dismissed ids (id => time).
	 * @param bool    $bundle    Bundle licence active.
	 * @param string  $bundle_url Bundle link.
	 * @return array[] `{ id, kind: plugin|bundle, title, text, url, label, fits?: string[] }`.
	 */
	public static function recommendations( array $rows, array $dismissed, $bundle, $bundle_url ) {

		$installed = array();
		$names     = array();
		$pro       = 0;

		foreach ( $rows as $row ) {
			$installed[]           = (string) $row['slug'];
			$names[ $row['slug'] ] = (string) $row['name'];
			if ( 'pro' === ( $row['tier'] ?? '' ) ) {
				++$pro;
			}
		}

		$out  = array();
		$best = null;

		foreach ( self::plugins() as $slug => $item ) {
			if ( in_array( $slug, $installed, true ) || isset( $dismissed[ 'rec-' . $slug ] ) ) {
				continue;
			}
			$fits = array_values( array_intersect( (array) ( $item['pairs'] ?? array() ), $installed ) );
			if ( ! $fits ) {
				continue;
			}
			if ( ! $best || count( $fits ) > count( $best['fits'] ) ) {
				$best = array(
					'slug' => $slug,
					'item' => $item,
					'fits' => $fits,
				);
			}
		}

		if ( $best ) {
			$fit_names = array_map(
				function ( $slug ) use ( $names ) {
					return self::short_name( $names[ $slug ] ?? $slug );
				},
				array_slice( $best['fits'], 0, 2 )
			);
			$out[]     = array(
				'id'    => 'rec-' . $best['slug'],
				'kind'  => 'plugin',
				'title' => $best['item']['name'],
				/* translators: 1: what the plugin does, 2: installed plugin names. */
				'text'  => sprintf( __( '%1$s Works with %2$s.', 'xt-framework' ), $best['item']['pitch'], implode( __( ' and ', 'xt-framework' ), $fit_names ) ),
				'url'   => $best['item']['url'],
				'label' => __( 'See what it does', 'xt-framework' ),
				'note'  => __( 'Free, with a Pro version', 'xt-framework' ),
				'slug'  => $best['slug'],
			);
		}

		if ( ! $bundle && $pro >= 2 && ! isset( $dismissed['rec-bundle'] ) ) {
			$out[] = array(
				'id'    => 'rec-bundle',
				'kind'  => 'bundle',
				'title' => __( 'One licence for every XT plugin', 'xt-framework' ),
				'text'  => sprintf(
					/* translators: %d: number of Pro plugins installed. */
					_n( 'You use %d XT plugin with a Pro version. An XT bundle licence covers it and every other XT plugin, including new ones; the bundles page shows the price next to buying them one by one.', 'You use %d XT plugins with a Pro version. An XT bundle licence covers them all, plus every other XT plugin and new ones; the bundles page shows the price next to buying them one by one.', $pro, 'xt-framework' ),
					$pro
				),
				'url'   => (string) $bundle_url,
				'label' => __( 'Compare bundles', 'xt-framework' ),
				'note'  => '',
			);
		}

		return array_slice( $out, 0, 2 );
	}

	/**
	 * Plugin name without " for WooCommerce".
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function short_name( $name ) {
		return trim( (string) preg_replace( '/\s+for\s+WooCommerce$/i', '', (string) $name ) );
	}

	/**
	 * Latest entry of a readme.txt changelog: `{ version, date, items: [{ tag, text }] }`, null when none.
	 * Reads `= 1.2.0 =` and `#### V.1.2.0 - 2026-11-20` headings, `*` and `-` items, `**new**:` tags.
	 *
	 * @param string $readme Readme text.
	 * @return array|null
	 */
	public static function latest_changes( $readme ) {

		$pos = stripos( (string) $readme, '== Changelog ==' );

		if ( false === $pos ) {
			return null;
		}

		$lines = preg_split( '/\R/', substr( $readme, $pos + 15 ) );
		$entry = null;

		foreach ( $lines as $line ) {
			$line = trim( $line );

			if ( preg_match( '/^==\s/', $line ) ) {
				break; // Next readme section.
			}

			if ( preg_match( '/^(?:=\s*v?\.?\s*([\d.]+)\s*(?:-\s*(.+?))?\s*=|#{2,4}\s*v\.?\s*([\d.]+)\s*(?:-\s*(.+))?)$/i', $line, $m ) ) {
				if ( $entry ) {
					break;
				}
				$entry = array(
					'version' => '' !== ( $m[1] ?? '' ) ? $m[1] : ( $m[3] ?? '' ),
					'date'    => trim( '' !== ( $m[2] ?? '' ) ? $m[2] : ( $m[4] ?? '' ) ),
					'items'   => array(),
				);
				continue;
			}

			if ( $entry && preg_match( '/^[*-]\s+(.+)$/', $line, $m ) ) {
				$text = $m[1];
				$tag  = '';
				if ( preg_match( '/^\*\*(\w+)\*\*:?\s*(.+)$/', $text, $t ) || preg_match( '/^(New|Fix|Update|Perf|Tweak):\s*(.+)$/i', $text, $t ) ) {
					$tag  = strtolower( $t[1] );
					$text = $t[2];
				}
				$text = trim( str_replace( array( '**', '`' ), '', $text ) );
				// One sentence is enough on the dashboard.
				if ( preg_match( '/^(.{20,}?[.!?])\s/u', $text . ' ', $s ) ) {
					$text = $s[1];
				}
				$entry['items'][] = array(
					'tag'  => $tag,
					'text' => rtrim( $text, '.' ),
				);
			}
		}

		return $entry && $entry['items'] ? $entry : null;
	}

	/**
	 * What's new across the installed plugins: one line per plugin (a "new" item first), newest
	 * releases first, at most `$limit`.
	 *
	 * @param array[] $entries slug => { name, icon, version, changes: latest_changes() }.
	 * @param int     $limit   Lines.
	 * @return array[] `{ plugin, name, icon, version, date, tag, text }`.
	 */
	public static function whats_new( array $entries, $limit = 5 ) {

		$out = array();

		foreach ( $entries as $slug => $entry ) {
			$changes = $entry['changes'] ?? null;
			if ( ! $changes ) {
				continue;
			}
			$pick = $changes['items'][0];
			foreach ( $changes['items'] as $item ) {
				if ( 'new' === $item['tag'] ) {
					$pick = $item;
					break;
				}
			}
			$date  = (string) $changes['date'];
			$out[] = array(
				'plugin'  => (string) $slug,
				'name'    => self::short_name( (string) $entry['name'] ),
				'icon'    => (string) ( $entry['icon'] ?? '' ),
				'version' => (string) $changes['version'],
				'date'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
				'tag'     => $pick['tag'],
				'text'    => function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $pick['text'], 0, 1 ) ) . mb_substr( $pick['text'], 1 ) : ucfirst( $pick['text'] ),
			);
		}

		// Unreleased (no date) and newest dates first; then by name.
		usort(
			$out,
			function ( $a, $b ) {
				$ad      = '' === $a['date'] ? '9999' : $a['date'];
				$bd      = '' === $b['date'] ? '9999' : $b['date'];
				$by_date = strcmp( $bd, $ad );
				return 0 !== $by_date ? $by_date : strcmp( $a['name'], $b['name'] );
			}
		);

		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	/**
	 * Read each plugin's readme.txt (cached per set of versions for 12 hours).
	 *
	 * @param array[] $rows Dashboard rows with `file`.
	 * @return array[] From whats_new().
	 */
	public static function whats_new_for( array $rows ) {

		$key    = 'xtfw_dash_news2_' . md5( wp_json_encode( wp_list_pluck( $rows, 'version', 'slug' ) ) . get_locale() );
		$cached = get_transient( $key );

		if ( is_array( $cached ) ) {
			return $cached;
		}

		$entries = array();

		foreach ( $rows as $row ) {
			$file = isset( $row['file'] ) ? (string) $row['file'] : '';
			if ( '' === $file ) {
				continue;
			}
			$readme = dirname( $file ) . '/readme.txt';
			if ( ! is_readable( $readme ) ) {
				continue;
			}
			$text = file_get_contents( $readme ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local plugin file.

			$entries[ $row['slug'] ] = array(
				'name'    => $row['name'],
				'icon'    => $row['icon'] ?? '',
				'changes' => self::latest_changes( (string) $text ),
			);
		}

		$out = self::whats_new( $entries );
		set_transient( $key, $out, 12 * HOUR_IN_SECONDS );

		return $out;
	}
}
