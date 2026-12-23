<?php
/**
 * Announcements: news from XplodedThemes in the XT dashboard and, sparingly, one admin notice.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Announcements;

use XTFW\Admin\Quiet;
use XTFW\Dashboard\Dashboard;
use XTFW\Dashboard\Page;
use XTFW\Notices\Stack;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list ships with the framework (list.php), so a Free site never contacts our server (WordPress.org
 * guideline 7). Pro sites, and Free sites whose owner opted in to usage sharing, also read the live list
 * from xplodedthemes.com once a day, from a background job, sending nothing but the request itself.
 *
 * Who sees what is decided on the site: administrators only, by date, by the XT plugins installed
 * (`missing`, `has`), Free or Pro, WooCommerce. One notice at a time on the WordPress Dashboard and
 * Plugins screens; dismissed (or followed) means gone for that user; "Remind me later" waits 7 days.
 */
class Announcements {

	const FEED_URL     = 'https://xplodedthemes.com/wp-json/xt/v1/announcements';
	const FEED_CACHE   = 'xtfw_announcements_feed';
	const FEED_HOOK    = 'xtfw_announcements_fetch';
	const SNOOZED_META = 'xtfw_snoozed_notices';
	const SNOOZE_DAYS  = 7;
	const PREFIX       = 'ann-';

	/**
	 * Add the hooks (the notice hooks only fire in wp-admin; the REST routes are added by Dashboard::register_routes()).
	 *
	 * @return void
	 */
	public static function hooks() {
		add_action( self::FEED_HOOK, array( __CLASS__, 'fetch' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_notice' ) );
		add_action( 'network_admin_notices', array( __CLASS__, 'render_notice' ) );
	}

	/**
	 * Register REST routes: snooze (dismiss uses the dashboard's `POST /notices/{id}/dismiss`).
	 *
	 * @param callable $permission Permission callback.
	 * @return void
	 */
	public static function register_routes( $permission ) {
		register_rest_route(
			'xtfw/v1',
			'/notices/(?P<id>[A-Za-z0-9_.:-]+)/snooze',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_snooze' ),
				'permission_callback' => $permission,
			)
		);
	}

	/* ---------------------------------------------------------------- sources */

	/**
	 * The bundled list: list.php and the yearly sales (Sales).
	 *
	 * @return array[]
	 */
	public static function bundled() {
		$list = include __DIR__ . '/list.php';
		return array_merge( is_array( $list ) ? $list : array(), Sales::items( time() ) );
	}

	/**
	 * May this site read the live list: only when the owner explicitly opted in to usage sharing
	 * (the opt-in screen) for an XT plugin. Without that opt-in no XT plugin contacts our server,
	 * Free or Pro (WordPress.org guideline 7).
	 *
	 * @param array[] $rows      Dashboard rows (unused; kept for the signature).
	 * @param array   $instances XTFW_Framework instances (access managers).
	 * @return bool
	 */
	public static function remote_allowed( array $rows, array $instances ) {

		unset( $rows );

		foreach ( $instances as $instance ) {
			$manager = is_object( $instance ) && method_exists( $instance, 'access_manager' ) ? $instance->access_manager() : null;
			try {
				if ( is_object( $manager ) && method_exists( $manager, 'is_registered' ) && method_exists( $manager, 'is_tracking_allowed' )
					&& $manager->is_registered() && $manager->is_tracking_allowed() ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}

		return false;
	}

	/**
	 * The live list from the cache. When allowed and the cache is empty or old, a background job
	 * fetches it (never during a page load).
	 *
	 * @param bool $allowed remote_allowed().
	 * @return array[]
	 */
	public static function remote( $allowed ) {

		if ( ! $allowed ) {
			return array();
		}

		$cache = get_site_option( self::FEED_CACHE );
		$fresh = is_array( $cache ) && isset( $cache['time'] ) && ( time() - (int) $cache['time'] ) < DAY_IN_SECONDS;

		if ( ! $fresh && function_exists( 'wp_next_scheduled' ) && ! wp_next_scheduled( self::FEED_HOOK ) ) {
			wp_schedule_single_event( time() + 30, self::FEED_HOOK );
		}

		return is_array( $cache ) && isset( $cache['items'] ) && is_array( $cache['items'] ) ? $cache['items'] : array();
	}

	/**
	 * Background job: fetch the live list. Sends no site or user data (a plain GET with WordPress's
	 * default user agent stripped to "XT Framework/<version>"). Failures keep the old list for a day.
	 *
	 * @return void
	 */
	public static function fetch() {

		$old      = get_site_option( self::FEED_CACHE );
		$items    = is_array( $old ) && isset( $old['items'] ) ? (array) $old['items'] : array();
		$response = wp_remote_get(
			self::FEED_URL,
			array(
				'timeout'    => 5,
				'user-agent' => 'XT Framework/' . ( defined( 'XTFW_VERSION' ) ? XTFW_VERSION : '3' ),
			)
		);

		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( is_array( $body ) && isset( $body['items'] ) && is_array( $body['items'] ) ) {
				$items = array_values( array_filter( array_map( array( __CLASS__, 'clean' ), $body['items'] ) ) );
			}
		}

		update_site_option(
			self::FEED_CACHE,
			array(
				'time'  => time(),
				'items' => $items,
			)
		);
	}

	/**
	 * One item from the live list, cleaned: known keys only, plain text, safe links. Null when unusable.
	 *
	 * @param mixed $item Raw item.
	 * @return array|null
	 */
	public static function clean( $item ) {

		if ( ! is_array( $item ) || empty( $item['id'] ) || empty( $item['title'] ) ) {
			return null;
		}

		$text  = function ( $v ) {
			return trim( wp_strip_all_tags( (string) $v ) );
		};
		$slugs = function ( $v ) {
			return array_values( array_filter( array_map( 'sanitize_key', (array) $v ) ) );
		};
		$out   = array(
			'id'       => sanitize_key( (string) $item['id'] ),
			'title'    => $text( $item['title'] ),
			'text'     => $text( $item['text'] ?? '' ),
			'icon'     => sanitize_key( (string) ( $item['icon'] ?? 'xt' ) ),
			'plugins'  => $slugs( $item['plugins'] ?? array() ),
			'where'    => array_values( array_intersect( (array) ( $item['where'] ?? array( 'dashboard' ) ), array( 'dashboard', 'notice' ) ) ),
			'priority' => (int) ( $item['priority'] ?? 0 ),
			'ctas'     => array(),
		);

		foreach ( array( 'from', 'to' ) as $key ) {
			if ( isset( $item[ $key ] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $item[ $key ] ) ) {
				$out[ $key ] = (string) $item[ $key ];
			}
		}

		$aud             = isset( $item['audience'] ) && is_array( $item['audience'] ) ? $item['audience'] : array();
		$out['audience'] = array_filter(
			array(
				'tier'        => in_array( $aud['tier'] ?? '', array( 'free', 'pro' ), true ) ? $aud['tier'] : null,
				'missing'     => isset( $aud['missing'] ) ? $slugs( $aud['missing'] ) : null,
				'min_missing' => isset( $aud['min_missing'] ) ? max( 1, (int) $aud['min_missing'] ) : null,
				'has'         => isset( $aud['has'] ) ? $slugs( $aud['has'] ) : null,
				'woocommerce' => isset( $aud['woocommerce'] ) ? (bool) $aud['woocommerce'] : null,
			),
			function ( $v ) {
				return null !== $v;
			}
		);

		foreach ( array_slice( (array) ( $item['ctas'] ?? array() ), 0, 2 ) as $cta ) {
			if ( ! is_array( $cta ) || empty( $cta['label'] ) ) {
				continue;
			}
			$clean = array( 'label' => $text( $cta['label'] ) );
			if ( ! empty( $cta['url'] ) && 0 === strpos( (string) $cta['url'], 'https://' ) ) {
				$clean['url'] = esc_url_raw( (string) $cta['url'], array( 'https' ) );
			} elseif ( ! empty( $cta['admin'] ) && ! preg_match( '#^[a-z]+:|^//|\.\.#i', (string) $cta['admin'] ) ) {
				$clean['admin'] = ltrim( (string) $cta['admin'], '/' );
			} elseif ( ! empty( $cta['dashboard'] ) ) {
				$clean['dashboard'] = true;
			} elseif ( ! empty( $cta['install'] ) ) {
				$clean['install'] = sanitize_key( (string) $cta['install'] );
			} elseif ( in_array( $cta['action'] ?? '', array( 'snooze', 'dismiss' ), true ) ) {
				$clean['action'] = $cta['action'];
			} else {
				continue;
			}
			$out['ctas'][] = $clean;
		}

		return '' !== $out['id'] && '' !== $out['title'] && $out['where'] ? $out : null;
	}

	/* --------------------------------------------------------------- matching */

	/**
	 * Does an item apply to this site now (dates and audience; not dismissals).
	 *
	 * @param array $item Item.
	 * @param array $site `{ installed: string[], pro: bool, woocommerce: bool, now: int }`.
	 * @return bool
	 */
	public static function applies( array $item, array $site ) {

		$now   = (int) $site['now'];
		$local = function ( $date, $end ) {
			$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
			$time = \DateTime::createFromFormat( '!Y-m-d', (string) $date, $zone );
			return $time ? $time->getTimestamp() + ( $end ? DAY_IN_SECONDS : 0 ) : null;
		};

		if ( ! empty( $item['from'] ) && ( $from = $local( $item['from'], false ) ) && $now < $from ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			return false;
		}

		if ( ! empty( $item['to'] ) && ( $to = $local( $item['to'], true ) ) && $now >= $to ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.Found, Squiz.PHP.DisallowMultipleAssignments.FoundInControlStructure
			return false;
		}

		$aud       = isset( $item['audience'] ) && is_array( $item['audience'] ) ? $item['audience'] : array();
		$installed = (array) $site['installed'];

		if ( isset( $aud['tier'] ) && 'any' !== $aud['tier'] && ( 'pro' === $aud['tier'] ) !== (bool) $site['pro'] ) {
			return false;
		}

		if ( isset( $aud['woocommerce'] ) && (bool) $aud['woocommerce'] !== (bool) $site['woocommerce'] ) {
			return false;
		}

		if ( ! empty( $aud['has'] ) && ! array_intersect( (array) $aud['has'], $installed ) ) {
			return false;
		}

		if ( ! empty( $aud['missing'] ) ) {
			$missing = count( array_diff( (array) $aud['missing'], $installed ) );
			if ( $missing < max( 1, (int) ( $aud['min_missing'] ?? 1 ) ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Items for a place, for this site and user: applying, not dismissed or snoozed, highest priority first,
	 * each with its links resolved and `plugins` reduced to the missing ones.
	 *
	 * @param array[] $items     Items (bundled + live; live wins on the same id).
	 * @param string  $where     'dashboard' | 'notice'.
	 * @param array   $site      See applies().
	 * @param array   $dismissed id => time (ids with the PREFIX).
	 * @param array   $snoozed   id => until.
	 * @return array[]
	 */
	public static function select( array $items, $where, array $site, array $dismissed, array $snoozed ) {

		$by_id = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$by_id[ (string) $item['id'] ] = $item;
			}
		}

		$out = array();
		foreach ( $by_id as $id => $item ) {
			$key = self::PREFIX . $id;
			if ( ! in_array( $where, (array) ( $item['where'] ?? array( 'dashboard' ) ), true )
				|| isset( $dismissed[ $key ] )
				|| ( isset( $snoozed[ $key ] ) && (int) $snoozed[ $key ] > (int) $site['now'] )
				|| ! self::applies( $item, $site ) ) {
				continue;
			}
			$out[] = self::present( $item, $site );
		}

		usort(
			$out,
			function ( $a, $b ) {
				return $b['priority'] - $a['priority'];
			}
		);

		return $out;
	}

	/**
	 * An item ready for display: `{ id (with prefix), title, text, icon, plugins: [{ slug, name, url }], priority, ctas: [{ label, href?, external?, action? }] }`.
	 *
	 * @param array $item Item.
	 * @param array $site Site.
	 * @return array
	 */
	public static function present( array $item, array $site ) {

		$ctas = array();
		foreach ( array_slice( (array) ( $item['ctas'] ?? array() ), 0, 2 ) as $cta ) {
			if ( ! is_array( $cta ) || empty( $cta['label'] ) ) {
				continue;
			}
			if ( ! empty( $cta['action'] ) ) {
				$ctas[] = array(
					'label'  => (string) $cta['label'],
					'action' => 'snooze' === $cta['action'] ? 'snooze' : 'dismiss',
				);
				continue;
			}
			$href = self::href( $cta, (string) $item['id'] );
			if ( '' === $href ) {
				continue;
			}
			$ctas[] = array(
				'label'    => (string) $cta['label'],
				'href'     => $href,
				'external' => ! empty( $cta['url'] ),
			);
		}

		return array(
			'id'       => self::PREFIX . $item['id'],
			'title'    => (string) $item['title'],
			'text'     => (string) ( $item['text'] ?? '' ),
			'icon'     => (string) ( $item['icon'] ?? 'xt' ),
			'plugins'  => self::chips( array_values( array_diff( (array) ( $item['plugins'] ?? array() ), (array) $site['installed'] ) ), (string) $item['id'] ),
			'priority' => (int) ( $item['priority'] ?? 0 ),
			'ctas'     => $ctas,
		);
	}

	/**
	 * Plugin chips: `{ slug, name, url }` from the dashboard catalogue (url with utm tags; empty when unknown).
	 *
	 * @param string[] $slugs Plugin slugs.
	 * @param string   $id    Announcement id.
	 * @return array[]
	 */
	public static function chips( array $slugs, $id ) {

		$catalog = \XTFW\Dashboard\Catalog::plugins();
		$names   = array( 'xt-starter-sites' => __( 'Starter Sites', 'xt-framework' ) );
		$out     = array();

		foreach ( $slugs as $slug ) {
			$item  = $catalog[ $slug ] ?? null;
			$name  = $item ? (string) $item['name'] : ( $names[ $slug ] ?? ucwords( str_replace( array( 'xt-woo-', 'xt-', '-' ), array( '', '', ' ' ), $slug ) ) );
			$out[] = array(
				'slug' => (string) $slug,
				'name' => $name,
				'url'  => $item && ! empty( $item['url'] ) ? self::href( array( 'url' => (string) $item['url'] ), $id ) : '',
			);
		}

		return $out;
	}

	/**
	 * A CTA's link. xplodedthemes.com links get utm tags (counted on our site, nothing is sent from here).
	 *
	 * @param array  $cta CTA.
	 * @param string $id  Announcement id (utm_campaign).
	 * @return string
	 */
	public static function href( array $cta, $id ) {

		if ( ! empty( $cta['url'] ) ) {
			$url  = (string) $cta['url'];
			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			if ( 0 !== strpos( $url, 'https://' ) ) {
				return '';
			}
			if ( preg_match( '/(^|\.)xplodedthemes\.com$/', $host ) ) {
				$url = add_query_arg(
					array(
						'utm_source'   => 'xt-plugin',
						'utm_medium'   => 'announcement',
						'utm_campaign' => $id,
					),
					$url
				);
			}
			return $url;
		}

		if ( ! empty( $cta['admin'] ) ) {
			return self_admin_url( ltrim( (string) $cta['admin'], '/' ) );
		}

		if ( ! empty( $cta['dashboard'] ) ) {
			return admin_url( 'admin.php?page=' . Page::slug() );
		}

		if ( ! empty( $cta['install'] ) ) {
			return self_admin_url( 'plugin-install.php?tab=plugin-information&plugin=' . rawurlencode( (string) $cta['install'] ) );
		}

		return '';
	}

	/* ----------------------------------------------------------------- state */

	/**
	 * This site, for matching.
	 *
	 * @param array[] $rows Dashboard rows.
	 * @return array
	 */
	public static function site( array $rows ) {

		$installed = array();
		$pro       = false;

		foreach ( $rows as $row ) {
			$installed[] = (string) $row['slug'];
			$pro         = $pro || 'pro' === ( $row['tier'] ?? '' );
		}

		// XT plugins that run without the framework's instance list (e.g. a theme companion) still count.
		if ( function_exists( 'get_option' ) ) {
			foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
				$installed[] = strtok( (string) $file, '/' );
			}
		}

		return array(
			'installed'   => array_values( array_unique( array_filter( $installed ) ) ),
			'pro'         => $pro,
			'woocommerce' => class_exists( 'WooCommerce' ),
			'now'         => time(),
		);
	}

	/**
	 * Snoozed ids of the current user: id => until.
	 *
	 * @return array
	 */
	public static function snoozed() {
		$list = get_user_meta( get_current_user_id(), self::SNOOZED_META, true );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Every item (bundled, then the live list where allowed).
	 *
	 * @param array[] $rows      Dashboard rows.
	 * @param array   $instances Instances.
	 * @return array[]
	 */
	public static function items( array $rows, array $instances ) {

		/**
		 * Announcements before matching (bundled list plus the live list where allowed).
		 *
		 * @param array[] $items Items, see list.php.
		 */
		return (array) apply_filters( 'xtfw_announcements', array_merge( self::bundled(), self::remote( self::remote_allowed( $rows, $instances ) ) ) );
	}

	/**
	 * Announcements for the dashboard card.
	 *
	 * @param array[] $rows      Dashboard rows.
	 * @param array   $instances Instances.
	 * @return array[]
	 */
	public static function for_dashboard( array $rows, array $instances ) {
		return self::select( self::items( $rows, $instances ), 'dashboard', self::site( $rows ), Dashboard::dismissed(), self::snoozed() );
	}

	/**
	 * REST: POST /notices/{id}/snooze.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function rest_snooze( $request ) {

		$id = (string) $request->get_param( 'id' );

		return rest_ensure_response(
			array(
				'id'    => $id,
				'until' => self::snooze( array( $id ), self::SNOOZE_DAYS ),
			)
		);
	}

	/**
	 * Put notices off for the current user (also Notices\Stack's open problems).
	 *
	 * @since 3.0.0.50
	 * @param string[] $ids  Ids.
	 * @param int      $days Days.
	 * @return int Until when.
	 */
	public static function snooze( array $ids, $days ) {

		$now   = time();
		$until = $now + $days * DAY_IN_SECONDS;
		$list  = array_filter(
			array_fill_keys( $ids, $until ) + self::snoozed(),
			function ( $time ) use ( $now ) {
				return (int) $time > $now;
			}
		);

		update_user_meta( get_current_user_id(), self::SNOOZED_META, $list );

		return $until;
	}

	/* ---------------------------------------------------------------- notice */

	/**
	 * Is this screen one where the notice may show: the WordPress Dashboard or the Plugins screen.
	 *
	 * @return bool
	 */
	public static function notice_screen() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = is_object( $screen ) ? (string) $screen->id : '';
		return in_array( $id, array( 'dashboard', 'dashboard-network', 'plugins', 'plugins-network' ), true );
	}

	/**
	 * The notice to show on this screen (computed once per request), or null.
	 *
	 * @return array|null
	 */
	protected static function current_notice() {

		static $item = false;

		if ( false !== $item ) {
			return $item;
		}

		$item = null;

		if ( ! self::notice_screen() || ! current_user_can( 'manage_options' ) ) {
			return $item;
		}

		// Every XT plugin here asked for no notices outside its own pages: news stays on the XT dashboard.
		if ( Quiet::everyone() ) {
			return $item;
		}

		$dashboard = new Dashboard();
		$rows      = $dashboard->rows();
		$items     = self::select( self::items( $rows, $dashboard->instances() ), 'notice', self::site( $rows ), Dashboard::dismissed(), self::snoozed() );
		$item      = $items ? $items[0] : null;

		return $item;
	}

	/**
	 * Enqueue the notice's style and script when a notice will show (admin_enqueue_scripts).
	 *
	 * @return void
	 */
	public static function enqueue_notice() {
		if ( ! Stack::on() && self::current_notice() ) {
			self::notice_assets();
		}
	}

	/**
	 * Print the one notice (admin_notices), administrators only.
	 *
	 * @return void
	 */
	public static function render_notice() {

		$item = self::current_notice();

		if ( ! $item ) {
			return;
		}

		if ( Stack::collecting() ) {
			Stack::add( self::stack_item( $item ) );
			return;
		}

		if ( ! wp_script_is( 'xtfw-ann', 'enqueued' ) ) {
			self::notice_assets();
		}

		echo self::notice_html( $item ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in notice_html().
	}

	/**
	 * The notice as a card of the notification stack.
	 *
	 * @since 3.0.0.50
	 * @param array $a Presented item.
	 * @return array
	 */
	protected static function stack_item( array $a ) {

		$actions = array();

		foreach ( $a['ctas'] as $i => $cta ) {
			$actions[] = array(
				'label'   => $cta['label'],
				'url'     => isset( $cta['href'] ) ? $cta['href'] : '#',
				'target'  => ! empty( $cta['external'] ) ? '_blank' : '',
				'primary' => 0 === $i,
				'attrs'   => array( 'data-xtfw-do' => isset( $cta['action'] ) ? $cta['action'] : 'follow' ),
			);
		}

		return array(
			'src'     => 'news',
			'id'      => $a['id'],
			'name'    => $a['title'],
			'icon'    => Stack::mark(),
			'text'    => esc_html( $a['text'] ),
			'rank'    => Stack::NEWS,
			'promo'   => true,
			'actions' => $actions,
		);
	}

	/**
	 * The notice markup.
	 *
	 * @param array $a Presented item.
	 * @return string
	 */
	public static function notice_html( array $a ) {

		$html  = '<div class="notice notice-info is-dismissible xtfw-ann" data-id="' . esc_attr( $a['id'] ) . '" role="region" aria-label="' . esc_attr__( 'News from XplodedThemes', 'xt-framework' ) . '">';
		$html .= '<span class="xtfw-ann-mark" aria-hidden="true">' . self::mark_svg() . '</span>';
		$html .= '<div class="xtfw-ann-body">';
		$html .= '<p class="xtfw-ann-title"><strong>' . esc_html( $a['title'] ) . '</strong></p>';

		if ( '' !== $a['text'] ) {
			$html .= '<p class="xtfw-ann-text">' . esc_html( $a['text'] ) . '</p>';
		}

		if ( $a['ctas'] ) {
			$html .= '<p class="xtfw-ann-ctas">';
			foreach ( $a['ctas'] as $i => $cta ) {
				$class = 0 === $i ? 'button button-primary' : 'button-link';
				if ( isset( $cta['action'] ) ) {
					$html .= '<button type="button" class="' . esc_attr( $class ) . '" data-xtfw-ann="' . esc_attr( $cta['action'] ) . '">' . esc_html( $cta['label'] ) . '</button>';
					continue;
				}
				$html .= '<a class="' . esc_attr( $class ) . '" data-xtfw-ann="follow" href="' . esc_url( $cta['href'] ) . '"';
				if ( $cta['external'] ) {
					$html .= ' target="_blank" rel="noopener noreferrer">' . esc_html( $cta['label'] ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'xt-framework' ) . '</span>';
				} else {
					$html .= '>' . esc_html( $cta['label'] );
				}
				$html .= '</a>';
			}
			$html .= '</p>';
		}

		$html .= '</div>';
		// WordPress' own dismiss button (core skips notices that already have one).
		$html .= '<button type="button" class="notice-dismiss" data-xtfw-ann="dismiss"><span class="screen-reader-text">' . esc_html__( 'Dismiss this announcement', 'xt-framework' ) . '</span></button>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * The XT mark (inline, no request).
	 *
	 * @return string
	 */
	public static function mark_svg() {
		return '<svg viewBox="0 0 100 100" width="28" height="28" focusable="false"><path fill="currentColor" transform="translate(0 6.72)" d="M38.3 33.1 39.3 32.6 44.1 23.2 36.6 10.0 69.7 10.1 88.6 42.9 77.9 61.9 83.5 71.7 100.0 43.7 75.2 0.0 24.8 0.0 22.4 5.4Z M24.8 86.6 75.1 86.6 78.0 81.9 55.9 43.7 66.6 24.7 61.0 14.8 34.5 60.2 33.8 62.6 39.2 71.7 50.3 53.5 63.3 76.9 30.3 76.4 11.4 43.6 22.1 25.0 16.5 14.8 0.0 43.1Z"/></svg>';
	}

	/**
	 * Style and script for the notice, enqueued with the notice only (late enqueues print in the footer).
	 *
	 * @return void
	 */
	public static function notice_assets() {

		$data = array(
			'root'  => esc_url_raw( rest_url( 'xtfw/v1/notices/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		);

		$version = defined( 'XTFW_VERSION' ) ? XTFW_VERSION : false;

		wp_register_style( 'xtfw-ann', false, array(), $version );
		wp_enqueue_style( 'xtfw-ann' );
		wp_add_inline_style( 'xtfw-ann', self::notice_css() );

		wp_register_script( 'xtfw-ann', false, array(), $version, true );
		wp_enqueue_script( 'xtfw-ann' );
		wp_add_inline_script( 'xtfw-ann', '(' . self::notice_js() . ')(' . wp_json_encode( $data ) . ');' );
	}

	/**
	 * Notice CSS.
	 *
	 * @return string
	 */
	protected static function notice_css() {
		return <<<'CSS'
.xtfw-ann{display:flex;gap:12px;align-items:flex-start}
.xtfw-ann-mark{flex:none;color:#2271b1;line-height:0;margin:10px 0}
.xtfw-ann-body{min-width:0}
.xtfw-ann .xtfw-ann-title{margin-bottom:0}
.xtfw-ann .xtfw-ann-text{margin-top:2px;max-width:80ch}
.xtfw-ann .xtfw-ann-ctas{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center}
.xtfw-ann .xtfw-ann-ctas .button{margin:0}
.xtfw-ann.is-leaving{opacity:0;transition:opacity .2s}
@media (prefers-reduced-motion:reduce){.xtfw-ann.is-leaving{transition:none}}
CSS;
	}

	/**
	 * Notice script (a function taking `{ root, nonce }`).
	 *
	 * @return string
	 */
	protected static function notice_js() {
		return <<<'JS'
function(cfg){
	var send=function(id,what){
		try{fetch(cfg.root+encodeURIComponent(id)+'/'+what,{method:'POST',credentials:'same-origin',keepalive:true,headers:{'X-WP-Nonce':cfg.nonce}});}catch(e){}
	};
	document.addEventListener('click',function(e){
		var el=e.target.closest&&e.target.closest('.xtfw-ann [data-xtfw-ann]');
		if(!el){return;}
		var box=el.closest('.xtfw-ann'),id=box.getAttribute('data-id'),kind=el.getAttribute('data-xtfw-ann');
		send(id,kind==='snooze'?'snooze':'dismiss');
		if(kind==='follow'){
			if(el.target!=='_blank'){return;}
		}else{
			e.preventDefault();
		}
		var gone=function(){box.parentNode&&box.parentNode.removeChild(box);};
		if(window.matchMedia&&window.matchMedia('(prefers-reduced-motion: reduce)').matches){gone();}else{box.classList.add('is-leaving');setTimeout(gone,200);}
	});
}
JS;
	}
}
