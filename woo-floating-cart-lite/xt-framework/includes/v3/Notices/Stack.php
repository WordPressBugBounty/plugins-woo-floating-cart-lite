<?php
/**
 * One notification stack for every XT plugin on the site (3.0.0.50).
 *
 * @package XTFW_Framework
 */

namespace XTFW\Notices;

use XTFW\Admin\Isolation;
use XTFW\Announcements\Announcements;
use XTFW\Dashboard\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Everything XT plugins say on `admin_notices` ends up in one card that opens into a list:
 *
 * - the licensing SDK's notices of each XT plugin (its `show_admin_notice` filter hands over the message),
 * - the framework's own (`XTFW_Notices`: `$core->plugin_notices()->add_…_message()`, the review request,
 *   requirements, system status) and XplodedThemes news (`Announcements`),
 * - what an XT plugin still prints itself on `admin_notices`: known by the folder its callback lives in.
 *
 * Nothing else is ever touched: a notice gets in only through a plugin instance or a file of ours.
 * Only the newest framework copy on the site runs, so there is one stack however many plugins there are.
 *
 * A **problem** (licence or payment, a missing requirement, any warning) comes first and is hidden for
 * SNOOZE_DAYS, never for good, while it is still open. Everything else stays dismissed.
 */
class Stack {

	const ACTION      = 'xtfw_notice_stack';
	const HANDLE      = 'xtfw-notice-stack';
	const SNOOZE_DAYS = 7;
	const AFFILIATE   = 'xtfw_stack_affiliate';

	/** How many dismissed ids are kept per user (hundreds of plugins fit). */
	const KEEP = 1000;

	/** Order of the cards. */
	const PROBLEM = 0;
	const RESULT  = 10;
	const SETUP   = 20;
	const INFO    = 30;
	const TRIAL   = 40;
	const NEWS    = 50;
	const PARTNER = 60;

	/** Licensing notices that are an open problem whatever their type. */
	const FS_PROBLEMS = array( 'license_expired', 'no_addon_license', 'api_blocked' );

	/** Licensing notices that wait for the owner to do something. */
	const FS_SETUP = array( 'activation_pending', 'premium_activated', 'plan_upgraded', 'trial_started', 'plan_changed' );

	/** Hooks WordPress prints notices on. */
	const HOOKS = array( 'network_admin_notices', 'user_admin_notices', 'admin_notices', 'all_admin_notices' );

	/**
	 * Items by key.
	 *
	 * @var array[]
	 */
	protected static $items = array();

	/**
	 * Are we between the page header and the end of its notices.
	 *
	 * @var bool
	 */
	protected static $open = false;

	/**
	 * Plugins that have an affiliate notice.
	 *
	 * @var bool
	 */
	protected static $affiliate = false;

	/**
	 * Our plugins on this request (see plugins()).
	 *
	 * @var array[]|null
	 */
	protected static $plugins = null;

	/**
	 * Is the stack on. False prints each notice as its own WordPress notice.
	 *
	 * @return bool
	 */
	public static function on() {
		/**
		 * Show XT plugins' notices in one stack.
		 *
		 * @since 3.0.0.50
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'xtfw_notice_stack', true );
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function hooks() {

		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'start' ), PHP_INT_MAX );
		add_action( 'all_admin_notices', array( __CLASS__, 'render' ), PHP_INT_MAX - 10 ); // Before App::notices_end().
		add_action( 'admin_init', array( __CLASS__, 'trials' ), 5 ); // Before the SDK adds its promotions.
	}

	/* ------------------------------------------------------------- collecting */

	/**
	 * Should a notice go in the stack now instead of being printed.
	 *
	 * @return bool
	 */
	public static function collecting() {

		if ( ! self::$open ) {
			return false;
		}

		foreach ( self::HOOKS as $hook ) {
			if ( doing_action( $hook ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The page header was printed; notices come next.
	 *
	 * @return void
	 */
	public static function start() {

		if ( ! self::on() ) {
			return;
		}

		self::$open = true;

		foreach ( self::plugins() as $slug => $plugin ) {
			if ( $plugin['fs'] ) {
				$plugin['fs']->add_filter(
					'show_admin_notice',
					function ( $show, $message = null ) use ( $slug ) {
						return true === $show && is_array( $message ) && self::collecting() && self::add_licensing( $slug, $message ) ? false : $show;
					},
					20, // After Quiet.
					2
				);
			}
		}

		self::capture_printed();
	}

	/**
	 * XT plugins loaded on this request, and WPIDE, which is ours but doesn't use this framework.
	 *
	 * @return array[] slug => `{ name, icon, dir, fs, core }`.
	 */
	public static function plugins() {

		if ( null !== self::$plugins ) {
			return self::$plugins;
		}

		$out = array();

		foreach ( class_exists( 'XTFW_Framework', false ) ? \XTFW_Framework::loaded_instances() : array() as $core ) {
			if ( ! is_object( $core ) || ! method_exists( $core, 'plugin' ) ) {
				continue;
			}
			$fs = $core->is_freemius() ? $core->access_manager() : null;

			$out[ $core->plugin_slug() ] = array(
				'name' => (string) $core->plugin_menu_name(),
				'icon' => (string) $core->plugin_icon_url(),
				'dir'  => dirname( (string) $core->plugin()->file ),
				'fs'   => is_object( $fs ) && method_exists( $fs, 'add_filter' ) ? $fs : null,
				'core' => $core,
			);
		}

		if ( isset( $GLOBALS['wpide_fs'] ) && is_object( $GLOBALS['wpide_fs'] ) && defined( 'WPIDE\Constants\DIR' ) ) {
			$url          = defined( 'WPIDE\Constants\ASSETS_URL' ) ? constant( 'WPIDE\Constants\ASSETS_URL' ) : '';
			$out['wpide'] = array(
				'name' => 'WPIDE',
				'icon' => $url ? $url . 'img/icon.png' : self::mark(),
				'dir'  => (string) constant( 'WPIDE\Constants\DIR' ),
				'fs'   => $GLOBALS['wpide_fs'],
				'core' => null,
			);
		}

		self::$plugins = $out;

		return $out;
	}

	/**
	 * Add one notification.
	 *
	 * @param array $item {
	 *     Item. Text and note are safe inline HTML; the rest is escaped when printed.
	 *
	 *     @type string  $src     framework|review|fs|news|printed|affiliate: how it is dismissed.
	 *     @type string  $plugin  Plugin slug, or ''.
	 *     @type string  $id      Id for dismissing it.
	 *     @type string  $name    Leading name.
	 *     @type string  $icon    Icon URL.
	 *     @type string  $tone    error|warning|success|info.
	 *     @type string  $text    Message.
	 *     @type int     $rank    One of the order constants.
	 *     @type bool    $problem Open problem: hidden for a week, not for good.
	 *     @type bool    $once    A result of what was just done: gone on the next page anyway.
	 *     @type bool    $promo   Not shown on XT's own screens.
	 *     @type array[] $actions `label`, `url`, `primary`, `target`, `attrs`, `action`.
	 *     @type array   $row     Attributes the actions share.
	 *     @type string  $note    Small print, shown when opened.
	 *     @type string  $rich    A printed notice's own markup, shown when opened.
	 * }
	 * @return void
	 */
	public static function add( array $item ) {

		$item = array_merge(
			array(
				'src'     => 'framework',
				'plugin'  => '',
				'id'      => '',
				'name'    => '',
				'icon'    => '',
				'tone'    => 'info',
				'text'    => '',
				'rank'    => self::INFO,
				'problem' => false,
				'once'    => false,
				'promo'   => false,
				'actions' => array(),
				'row'     => array(),
				'note'    => '',
				'rich'    => '',
			),
			$item
		);

		if ( $item['problem'] ) {
			$item['rank'] = self::PROBLEM;
		}

		$item['key'] = self::key( $item );

		if ( ! $item['once'] && self::is_hidden( $item ) ) {
			return;
		}

		self::$items[ $item['key'] ] = $item;
	}

	/**
	 * What the browser sends back to dismiss a card.
	 *
	 * @param array $item Item.
	 * @return string
	 */
	protected static function key( array $item ) {
		return implode( '|', array( $item['once'] ? 'once' : $item['src'], $item['plugin'], $item['id'], $item['problem'] ? 1 : 0 ) );
	}

	/**
	 * Id in the user's dismissed (or snoozed) list.
	 *
	 * @param string $src    Source.
	 * @param string $plugin Plugin slug.
	 * @param string $id     Id.
	 * @return string
	 */
	protected static function stored_id( $src, $plugin, $id ) {
		if ( 'affiliate' === $src ) {
			return self::AFFILIATE;
		}
		if ( 'framework' === $src || 'news' === $src ) {
			return $id; // The ids these always had, so earlier dismissals count.
		}
		return 'xtfw_stack_' . $src . '_' . $plugin . '_' . $id;
	}

	/**
	 * Did this user dismiss it, or put it off.
	 *
	 * @param array $item Item.
	 * @return bool
	 */
	protected static function is_hidden( array $item ) {

		$id = self::stored_id( $item['src'], $item['plugin'], $item['id'] );

		if ( $item['problem'] ) {
			$until = Announcements::snoozed();
			return isset( $until[ $id ] ) && (int) $until[ $id ] > time();
		}

		$dismissed = Dashboard::dismissed();

		// Only promotions come back under the same id for no new reason.
		return isset( $dismissed[ $id ] ) && ( 'fs' !== $item['src'] || $item['promo'] );
	}

	/**
	 * A licensing notice of one of our plugins.
	 *
	 * @param string $slug    Plugin slug.
	 * @param array  $message The SDK's message: `message`, `title`, `type`, `sticky`, `id`, `dismissible`.
	 * @return bool Taken.
	 */
	public static function add_licensing( $slug, array $message ) {

		$plugins = self::plugins();
		$plugin  = $plugins[ $slug ];
		$id      = isset( $message['id'] ) ? (string) $message['id'] : '';
		$html    = isset( $message['message'] ) ? (string) $message['message'] : '';

		if ( '' === $html || '' === $id ) {
			return false;
		}

		// Network level leftovers of a plugin that is no longer network active: nothing there acts on them.
		if ( is_network_admin() && $plugin['core'] && ! $plugin['core']->is_network_active() ) {
			return true;
		}

		$split = Markup::split( self::network_links( $slug, $html ) );

		if ( 'affiliate_program' === $id ) {
			if ( ! self::$affiliate ) {
				self::$affiliate = true;
				self::add(
					array(
						'src'     => 'affiliate',
						'id'      => 'affiliate',
						'name'    => __( 'Earn with XplodedThemes', 'xt-framework' ),
						'icon'    => self::mark(),
						'text'    => esc_html__( 'Recommend our plugins and earn a commission.', 'xt-framework' ),
						'rank'    => self::PARTNER,
						'promo'   => true,
						'actions' => self::relabel( $split['actions'], __( 'Learn more', 'xt-framework' ) ),
					)
				);
			}
			return true;
		}

		$type    = isset( $message['type'] ) ? (string) $message['type'] : '';
		$sticky  = ! empty( $message['sticky'] );
		$tones   = array(
			'error'     => 'error',
			'warn'      => 'warning',
			'promotion' => 'info',
			'success'   => 'success',
		);
		$tone    = isset( $tones[ $type ] ) ? $tones[ $type ] : 'info';
		$problem = in_array( $id, self::FS_PROBLEMS, true ) || 0 === strpos( $id, 'no_addon_license' ) || ( $sticky && ( 'error' === $tone || 'warning' === $tone || ( isset( $message['dismissible'] ) && false === $message['dismissible'] ) ) );
		$rank    = $sticky ? self::INFO : ( 'error' === $tone ? self::PROBLEM : self::RESULT );
		$text    = $split['text'];
		$title   = isset( $message['title'] ) ? trim( wp_strip_all_tags( (string) $message['title'] ) ) : '';

		if ( 'trial_promotion' === $id ) {
			$rank = self::TRIAL;
			$days = preg_match( '/\b(\d{1,3})\b/', str_replace( $plugin['name'], '', wp_strip_all_tags( $text ) ), $m ) ? (int) $m[1] : 0;
			$text = $days
				/* translators: %d: number of days. */
				? esc_html( sprintf( _n( 'Try every Pro feature free for %d day.', 'Try every Pro feature free for %d days.', $days, 'xt-framework' ), $days ) )
				: esc_html__( 'Try every Pro feature free.', 'xt-framework' );
			$split['actions'] = self::relabel( $split['actions'], __( 'Start free trial', 'xt-framework' ) );
		} elseif ( in_array( $id, self::FS_SETUP, true ) ) {
			$rank = self::SETUP;
		} elseif ( '' !== $title ) {
			$text = '<strong>' . esc_html( $title ) . '</strong> ' . $text;
		}

		// "Renew your license" as a link in the sentence only: it is the thing to do, so it is the button.
		if ( $sticky && ! $split['actions'] && 1 === preg_match_all( '#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', $text, $links, PREG_SET_ORDER ) ) {
			$split['actions'][] = array(
				'label'   => ucfirst( trim( wp_strip_all_tags( $links[0][2] ) ) ),
				'url'     => html_entity_decode( $links[0][1], ENT_QUOTES, 'UTF-8' ),
				'primary' => true,
			);
			$text               = str_replace( $links[0][0], $links[0][2], $text );
		}

		self::add(
			array(
				'src'     => 'fs',
				'plugin'  => $slug,
				'id'      => $id,
				'name'    => $plugin['name'],
				'icon'    => $plugin['icon'],
				'tone'    => $problem && 'error' !== $tone ? 'warning' : $tone,
				'text'    => $text,
				'rank'    => $rank,
				'problem' => $problem,
				'once'    => ! $sticky,
				'promo'   => 'promotion' === $type,
				'actions' => $split['actions'],
			)
		);

		return true;
	}

	/**
	 * Network admin: XT plugins have no pages there, so a licensing link to one goes to the same page
	 * on the main site, unless it is registered in the network admin.
	 *
	 * @param string $slug Plugin slug.
	 * @param string $html Message.
	 * @return string
	 */
	protected static function network_links( $slug, $html ) {

		if ( ! is_network_admin() ) {
			return $html;
		}

		global $_registered_pages;

		foreach ( array_keys( (array) $_registered_pages ) as $hook ) {
			if ( preg_match( '/_page_' . preg_quote( $slug, '/' ) . '$/', $hook ) ) {
				return $html;
			}
		}

		return str_replace( network_admin_url( 'admin.php' ), get_admin_url( get_main_site_id(), 'admin.php' ), $html );
	}

	/**
	 * Give a licensing button our words.
	 *
	 * @param array[] $actions Actions.
	 * @param string  $label   Label of the first.
	 * @return array[]
	 */
	protected static function relabel( array $actions, $label ) {
		if ( isset( $actions[0] ) ) {
			$actions[0]['label'] = $label;
		}
		return $actions;
	}

	/**
	 * A trial offer this user dismissed isn't made to them again (the SDK repeats it every 30 days).
	 *
	 * @return void
	 */
	public static function trials() {

		if ( wp_doing_ajax() ) {
			return;
		}

		$dismissed = Dashboard::dismissed();

		foreach ( $dismissed ? self::plugins() : array() as $slug => $plugin ) {
			if ( $plugin['fs'] && isset( $dismissed[ self::stored_id( 'fs', $slug, 'trial_promotion' ) ] ) ) {
				$plugin['fs']->add_filter( 'show_trial', '__return_false' );
			}
		}
	}

	/* ---------------------------------------------------------------- printed */

	/**
	 * Notices an XT plugin prints itself: its callback is run into the stack. Known by the file the
	 * callback lives in; the framework and the licensing SDK inside the plugin have their own way in.
	 *
	 * @return void
	 */
	protected static function capture_printed() {

		global $wp_filter;

		$dirs = array();
		foreach ( self::plugins() as $slug => $plugin ) {
			$dir = '' !== $plugin['dir'] ? realpath( $plugin['dir'] ) : false;
			if ( $dir ) {
				$dirs[ trailingslashit( wp_normalize_path( $dir ) ) ] = $slug;
			}
		}

		foreach ( self::HOOKS as $hook ) {
			if ( ! isset( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $index => $callback ) {
					$slug = self::owner( self::callback_file( $callback['function'] ), $dirs );
					if ( '' === $slug ) {
						continue;
					}
					$name = self::callback_name( $callback['function'] );
					$run  = $callback['function'];

					// Same place and index, so the plugin can still remove its own callback.
					$wp_filter[ $hook ]->callbacks[ $priority ][ $index ]['function'] = function ( ...$args ) use ( $run, $slug, $name ) {
						ob_start();
						call_user_func_array( $run, $args );
						$html = (string) ob_get_clean();
						if ( '' !== trim( $html ) && ! self::add_printed( $slug, $name, $html ) ) {
							echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by the plugin itself, as it would have been.
						}
					};
				}
			}
		}
	}

	/**
	 * Add what a plugin printed.
	 *
	 * @param string $slug Plugin slug.
	 * @param string $name Callback name, a stable part of the id.
	 * @param string $html Printed HTML.
	 * @return bool False when it isn't made of notices.
	 */
	public static function add_printed( $slug, $name, $html ) {

		$notices = self::collecting() ? Markup::notices( $html ) : null;

		if ( ! $notices ) {
			return false;
		}

		$plugins = self::plugins();
		$plugin  = $plugins[ $slug ];

		foreach ( $notices as $n ) {
			$problem = 'error' === $n['tone'] || 'warning' === $n['tone'];
			$once    = 'success' === $n['tone'];
			// Numbers left out: "for 3 weeks" and "for 4 weeks" are the same notice.
			$words = preg_replace( '/\d+/', '', wp_strip_all_tags( $n['text'] ) );
			self::add(
				array(
					'src'     => 'printed',
					'plugin'  => $slug,
					'id'      => substr( md5( $name . $words ), 0, 12 ),
					'name'    => $plugin['name'],
					'icon'    => $plugin['icon'],
					'tone'    => $n['tone'],
					'text'    => $n['text'],
					'rank'    => $once ? self::RESULT : self::INFO,
					'problem' => $problem,
					'once'    => $once,
					'actions' => $n['actions'],
					'rich'    => $n['rich'],
				)
			);
		}

		return true;
	}

	/**
	 * The XT plugin a file belongs to.
	 *
	 * @param string $file File of the callback.
	 * @param array  $dirs Folder => slug.
	 * @return string Slug, or ''.
	 */
	protected static function owner( $file, array $dirs ) {

		$file = wp_normalize_path( (string) $file );

		foreach ( $dirs as $dir => $slug ) {
			if ( 0 !== strpos( $file, $dir ) ) {
				continue;
			}
			$inside = substr( $file, strlen( $dir ) );
			// The old update checker is the one part of the framework that prints its own notice.
			return preg_match( '#(?:^|/)(?:xt-framework|freemius|vendor)/#', $inside ) && false === strpos( $inside, '/plugin-update-checker/' ) ? '' : $slug;
		}

		return '';
	}

	/**
	 * File a callback is written in.
	 *
	 * @param mixed $callback Callable.
	 * @return string
	 */
	protected static function callback_file( $callback ) {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$ref = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
				$ref = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) ) {
				$ref = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return '';
			}
			$file = (string) $ref->getFileName();
			$real = '' !== $file ? realpath( $file ) : false;
			return $real ? $real : $file;
		} catch ( \ReflectionException $e ) {
			return '';
		}
	}

	/**
	 * Name of a callback, the same on every request.
	 *
	 * @param mixed $callback Callable.
	 * @return string
	 */
	protected static function callback_name( $callback ) {
		if ( is_array( $callback ) ) {
			return ( is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0] ) . '::' . $callback[1];
		}
		return is_string( $callback ) ? $callback : 'closure';
	}

	/* --------------------------------------------------------------- printing */

	/**
	 * The items to show here, in order.
	 *
	 * @return array[]
	 */
	public static function items() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
		$page  = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$items = array_values( self::$items );

		// XT's own screens carry no promotions.
		if ( Isolation::is_xt_page( $page, Isolation::slugs() ) ) {
			$items = array_values(
				array_filter(
					$items,
					function ( $item ) {
						return ! $item['promo'];
					}
				)
			);
		}

		$order = array_keys( $items );
		usort(
			$order,
			function ( $a, $b ) use ( $items ) {
				return $items[ $a ]['rank'] === $items[ $b ]['rank'] ? $a - $b : $items[ $a ]['rank'] - $items[ $b ]['rank'];
			}
		);

		return array_map(
			function ( $i ) use ( $items ) {
				return $items[ $i ];
			},
			$order
		);
	}

	/**
	 * XT's own screens move the notices into the app, so the stylesheet is in the head there. Everywhere
	 * else it is printed with the stack, and only then.
	 *
	 * @return void
	 */
	public static function enqueue() {

		$base = xtfw_dir_url( XTFW_DIR_NOTICES_ASSETS );

		wp_register_style( self::HANDLE, $base . '/css/notice-stack.css', array(), XTFW_VERSION );
		wp_register_script( self::HANDLE, $base . '/js/notice-stack' . XTFW_SCRIPT_SUFFIX . '.js', array( 'wp-a11y' ), XTFW_VERSION, true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
		$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( Isolation::is_xt_page( $page, Isolation::slugs() ) ) {
			wp_enqueue_style( self::HANDLE );
		}
	}

	/**
	 * Print the stack at the end of the notices.
	 *
	 * @return void
	 */
	public static function render() {

		if ( ! self::$open ) {
			return;
		}

		self::$open = false;
		$items      = self::items();

		if ( ! $items ) {
			return;
		}

		if ( ! wp_style_is( self::HANDLE, 'done' ) ) {
			wp_print_styles( self::HANDLE );
		}

		$total  = count( $items );
		$counts = array();
		for ( $i = 0; $i <= $total; $i++ ) {
			$counts[] = self::count_text( $i );
		}

		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script(
			self::HANDLE,
			'window.xtfwNoticeStack = ' . wp_json_encode(
				array(
					// The SDK keeps network and site notices apart and tells them by this argument.
					'url'     => add_query_arg( is_network_admin() ? '_fs_network_admin' : '_fs_blog_admin', 'true', admin_url( 'admin-ajax.php' ) ),
					'action'  => self::ACTION,
					'nonce'   => wp_create_nonce( self::ACTION ),
					'counts'  => $counts,
					'open'    => __( 'Show notifications', 'xt-framework' ),
					'error'   => __( 'That didn’t work. Please try again.', 'xt-framework' ),
					'cleared' => __( 'All clear.', 'xt-framework' ),
					'later'   => self::later_text(),
				)
			) . ';',
			'before'
		);

		echo self::html( $items ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in html().
	}

	/**
	 * "7 notices".
	 *
	 * @param int $n Count.
	 * @return string
	 */
	protected static function count_text( $n ) {
		/* translators: %s: number of notices. */
		return sprintf( _n( '%s notice', '%s notices', $n, 'xt-framework' ), number_format_i18n( $n ) );
	}

	/**
	 * "XT Plugins, 7 notices": whose notices these are (3.0.0.51). The script changes the number only.
	 *
	 * @param int $n Count.
	 * @return string HTML.
	 */
	protected static function heading( $n ) {
		return sprintf(
			/* translators: 1: "XT Plugins", 2: "7 notices". */
			esc_html__( '%1$s, %2$s', 'xt-framework' ),
			'<strong class="xtfw-stk-brand">XT Plugins</strong>', // The name of the admin menu, the same in every language.
			'<span class="xtfw-stk-count">' . esc_html( self::count_text( $n ) ) . '</span>'
		);
	}

	/**
	 * Said after Dismiss all when problems were among them.
	 *
	 * @return string
	 */
	protected static function later_text() {
		/* translators: %d: number of days. */
		return sprintf( _n( 'What still needs attention comes back in %d day.', 'What still needs attention comes back in %d days.', self::SNOOZE_DAYS, 'xt-framework' ), self::SNOOZE_DAYS );
	}

	/**
	 * The stack.
	 *
	 * @param array[] $items Items in order.
	 * @return string
	 */
	public static function html( array $items ) {

		$total = count( $items );
		$first = $items[0];
		$icons = array();
		$open  = false;

		foreach ( $items as $item ) {
			$icons[ $item['icon'] ] = $item['icon'];
			// The answer to what was just done is never left under the pile.
			$open = $open || $item['once'];
		}

		$single = 1 === $total;
		$open   = $open && ! $single;
		$class  = 'notice xtfw-n xtfw-stk' . ( $single ? ' is-single' : '' ) . ( 2 === $total ? ' is-pair' : '' ) . ( $open ? ' is-open' : '' );

		$out  = '<div class="' . $class . '" role="region" aria-label="' . esc_attr__( 'Notifications from your XplodedThemes plugins', 'xt-framework' ) . '">';
		$out .= '<button type="button" class="xtfw-stk-deck" aria-expanded="' . ( $open ? 'true' : 'false' ) . '" aria-controls="xtfw-stk-panel">';
		$out .= '<span class="xtfw-stk-face" data-tone="' . esc_attr( $first['problem'] ? 'problem' : $first['tone'] ) . '">';
		$out .= self::logo() . '<span class="xtfw-stk-who">' . self::heading( $total ) . '</span>';
		$out .= '<span class="xtfw-stk-line">' . self::line( $first, true ) . '</span>';
		$out .= '<span class="xtfw-stk-icons" aria-hidden="true">';
		foreach ( array_slice( $icons, 0, 3 ) as $icon ) {
			$out .= '<img src="' . esc_url( $icon ) . '" alt="" width="32" height="32" decoding="async">';
		}
		$out .= '</span>';
		$out .= self::icon( 'chevron' );
		$out .= '</span></button>';

		$out .= '<div class="xtfw-stk-panel" id="xtfw-stk-panel">';
		$out .= '<div class="xtfw-stk-head">' . self::logo() . '<h2 class="xtfw-stk-title" tabindex="-1">' . self::heading( $total ) . '</h2>';
		$out .= '<button type="button" class="xtfw-stk-all">' . esc_html__( 'Dismiss all', 'xt-framework' ) . '</button>';
		$out .= '<button type="button" class="xtfw-stk-close" aria-label="' . esc_attr__( 'Close the list', 'xt-framework' ) . '">' . self::icon( 'chevron' ) . '</button></div>';
		$out .= '<ul class="xtfw-stk-list" role="list">';
		foreach ( $items as $i => $item ) {
			$out .= self::card( $item, $i );
		}
		$out .= '</ul></div>';
		$out .= '<p class="xtfw-stk-status" role="status"></p>';
		$out .= '<noscript><style>.xtfw-stk .xtfw-stk-deck,.xtfw-stk .xtfw-stk-all,.xtfw-stk .xtfw-stk-close,.xtfw-stk .xtfw-stk-x{display:none}.xtfw-stk .xtfw-stk-panel{display:block}</style></noscript>';
		$out .= '</div>';

		return $out;
	}

	/**
	 * Name and message.
	 *
	 * @param array $item  Item.
	 * @param bool  $plain Without links (inside a button).
	 * @return string
	 */
	protected static function line( array $item, $plain = false ) {

		$text = $plain ? esc_html( trim( html_entity_decode( wp_strip_all_tags( $item['text'] ), ENT_QUOTES, 'UTF-8' ) ) ) : $item['text'];

		// The name leads, unless the message already says it.
		$words = html_entity_decode( wp_strip_all_tags( $item['text'] ), ENT_QUOTES, 'UTF-8' );
		$name  = '' !== $item['name'] && false === strpos( $words, $item['name'] ) ? '<strong class="xtfw-stk-name">' . esc_html( $item['name'] ) . '</strong> ' : '';

		return $name . '<span class="xtfw-stk-text">' . $text . '</span>';
	}

	/**
	 * One card.
	 *
	 * @param array $item Item.
	 * @param int   $i    Position.
	 * @return string
	 */
	protected static function card( array $item, $i ) {

		$actions = array_values( $item['actions'] );
		$lead    = null;
		foreach ( $actions as $k => $action ) {
			if ( ! empty( $action['primary'] ) || 1 === count( $actions ) ) {
				$lead = $action;
				unset( $actions[ $k ] );
				break;
			}
		}

		$more = '';
		if ( '' !== $item['rich'] ) {
			$more .= '<div class="xtfw-stk-rich">' . $item['rich'] . '</div>'; // The plugin's own notice, as it printed it.
		}
		if ( $actions ) {
			$more .= '<p class="xtfw-stk-acts">';
			foreach ( $actions as $action ) {
				$more .= self::action( $action, false );
			}
			$more .= '</p>';
		}
		if ( '' !== $item['note'] ) {
			$more .= '<p class="xtfw-stk-note">' . $item['note'] . '</p>';
		}

		$id  = 'xtfw-stk-more-' . $i;
		$row = '';
		foreach ( $item['row'] as $name => $value ) {
			$row .= ' ' . sanitize_key( $name ) . '="' . esc_attr( $value ) . '"';
		}

		$out  = '<li class="xtfw-stk-card' . ( $item['problem'] ? ' is-problem' : '' ) . '" data-tone="' . esc_attr( $item['tone'] ) . '" data-key="' . esc_attr( $item['key'] ) . '" data-slug="' . esc_attr( $item['plugin'] ) . '" tabindex="-1"' . $row . '>';
		$out .= '<span class="xtfw-stk-icon"><img src="' . esc_url( $item['icon'] ) . '" alt="" width="36" height="36" decoding="async">';
		if ( $item['problem'] || in_array( $item['tone'], array( 'error', 'success' ), true ) ) {
			$out .= '<span class="xtfw-stk-badge">' . self::icon( $item['problem'] || 'error' === $item['tone'] ? 'alert' : 'check' ) . '</span>';
		}
		$out .= '</span>';
		$out .= '<p class="xtfw-stk-line">' . ( $item['problem'] ? '<span class="screen-reader-text">' . esc_html__( 'Needs attention:', 'xt-framework' ) . ' </span>' : '' ) . self::line( $item ) . '</p>';
		// Shown by the script when the line is cut, or when there is more to say.
		$out .= '<button type="button" class="xtfw-stk-more" aria-expanded="false" aria-controls="' . $id . '" aria-label="' . esc_attr__( 'More', 'xt-framework' ) . '"' . ( '' === $more ? ' hidden' : ' data-more' ) . '>' . self::icon( 'chevron' ) . '</button>';
		$out .= $lead ? self::action( $lead, true ) : '';
		$out .= '<button type="button" class="xtfw-stk-x" aria-label="' . esc_attr(
			sprintf(
				$item['problem']
					/* translators: 1: plugin name, 2: number of days. */
					? _n( 'Hide for %2$d day: %1$s', 'Hide for %2$d days: %1$s', self::SNOOZE_DAYS, 'xt-framework' )
					/* translators: 1: plugin name. */
					: __( 'Dismiss: %1$s', 'xt-framework' ),
				'' !== $item['name'] ? $item['name'] : wp_trim_words( $item['text'], 8 ),
				self::SNOOZE_DAYS
			)
		) . '" title="' . esc_attr(
			$item['problem']
				/* translators: %d: number of days. */
				? sprintf( _n( 'Hide for %d day', 'Hide for %d days', self::SNOOZE_DAYS, 'xt-framework' ), self::SNOOZE_DAYS )
				: __( 'Dismiss', 'xt-framework' )
		) . '">' . self::icon( 'x' ) . '</button>';
		$out .= '<div class="xtfw-stk-extra" id="' . $id . '" hidden>' . $more . '</div>';
		$out .= '</li>';

		return $out;
	}

	/**
	 * A button or link of a card.
	 *
	 * @param array $action `label`, `url`, `target`, `attrs`.
	 * @param bool  $lead   The card's one visible button.
	 * @return string
	 */
	protected static function action( array $action, $lead ) {

		$attrs = isset( $action['attrs'] ) ? (array) $action['attrs'] : array();
		$class = trim( ( $lead ? 'xtfw-stk-go' : 'xtfw-stk-link' ) . ' ' . ( isset( $attrs['class'] ) ? $attrs['class'] : '' ) );
		$url   = isset( $action['url'] ) ? (string) $action['url'] : '#';
		$out   = '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '"';
		$blank = ! empty( $action['target'] ) && '_blank' === $action['target'];

		unset( $attrs['class'], $attrs['href'] );
		foreach ( $attrs as $name => $value ) {
			$out .= ' ' . preg_replace( '/[^a-z0-9_-]/i', '', $name ) . '="' . esc_attr( $value ) . '"';
		}

		return $out . ( '#' === $url ? ' role="button"' : '' ) . ( $blank ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $action['label'] )
			. ( $blank ? '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'xt-framework' ) . '</span>' : '' ) . '</a>';
	}

	/**
	 * Line icons, one weight.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	protected static function icon( $name ) {
		$paths = array(
			'chevron' => '<path d="m4 6 4 4 4-4"/>',
			'x'       => '<path d="m4.5 4.5 7 7m0-7-7 7"/>',
			'alert'   => '<path d="M8 4v4.6M8 11.6v.1"/>',
			'check'   => '<path d="m4.4 8.3 2.4 2.4 4.8-5"/>',
		);
		return '<svg class="xtfw-stk-i is-' . $name . '" viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * The XT mark, in the header.
	 *
	 * @return string
	 */
	protected static function logo() {
		return '<svg class="xtfw-stk-logo" viewBox="0 0 100 100" width="22" height="22" fill="currentColor" aria-hidden="true" focusable="false"><path transform="translate(0 6.72)" d="M38.3 33.1 39.3 32.6 44.1 23.2 36.6 10.0 69.7 10.1 88.6 42.9 77.9 61.9 83.5 71.7 100.0 43.7 75.2 0.0 24.8 0.0 22.4 5.4Z M24.8 86.6 75.1 86.6 78.0 81.9 55.9 43.7 66.6 24.7 61.0 14.8 34.5 60.2 33.8 62.6 39.2 71.7 50.3 53.5 63.3 76.9 30.3 76.4 11.4 43.6 22.1 25.0 16.5 14.8 0.0 43.1Z"/></svg>';
	}

	/**
	 * The XT mark's URL.
	 *
	 * @return string
	 */
	public static function mark() {
		return xtfw_dir_url( XTFW_DIR . '/assets/images' ) . '/xt-mark.svg';
	}

	/* ------------------------------------------------------------- dismissing */

	/**
	 * Ajax: dismiss cards (`keys[]`).
	 *
	 * @return void
	 */
	public static function ajax() {

		check_ajax_referer( self::ACTION, '_nonce' );

		if ( ! current_user_can( 'read' ) ) {
			wp_send_json_error( null, 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each key is split and cleaned in dismiss().
		$keys = isset( $_POST['keys'] ) ? array_filter( (array) wp_unslash( $_POST['keys'] ), 'is_scalar' ) : array();

		if ( ! $keys ) {
			wp_send_json_error( null, 400 );
		}

		self::dismiss( array_map( 'strval', $keys ), ! empty( $_POST['later'] ) );

		wp_send_json_success();
	}

	/**
	 * Dismiss cards for the current user.
	 *
	 * @param string[] $keys Keys (see key()).
	 * @param bool     $put_off Only put them off ("Remind me later").
	 * @return void
	 */
	public static function dismiss( array $keys, $put_off = false ) {

		$gone    = array();
		$later   = array();
		$plugins = null;

		foreach ( $keys as $key ) {

			$parts = explode( '|', $key );
			if ( 4 !== count( $parts ) ) {
				continue;
			}

			$src    = sanitize_key( $parts[0] );
			$plugin = sanitize_key( $parts[1] );
			$id     = preg_replace( '/[^A-Za-z0-9_.:-]/', '', $parts[2] );

			if ( '' === $id || ! in_array( $src, array( 'framework', 'review', 'fs', 'news', 'printed', 'affiliate' ), true ) ) {
				continue; // 'once' has nothing to remember.
			}

			$stored = self::stored_id( $src, $plugin, $id );

			if ( $put_off || '1' === $parts[3] || ( 'fs' === $src && in_array( $id, self::FS_PROBLEMS, true ) ) ) {
				$later[] = $stored;
				continue;
			}

			$gone[] = $stored;

			if ( 'fs' !== $src && 'affiliate' !== $src && 'review' !== $src ) {
				continue;
			}

			$plugins = null === $plugins ? self::plugins() : $plugins;

			if ( 'review' === $src ) {
				$review = isset( $plugins[ $plugin ] ) && $plugins[ $plugin ]['core'] ? $plugins[ $plugin ]['core']->plugin_review_notice() : null;
				if ( $review && $review->can_answer() ) {
					$review->answer( 'done-rating' );
				}
				continue;
			}

			if ( ! current_user_can( 'manage_options' ) ) {
				continue; // The SDK shows its notices to administrators only.
			}

			foreach ( 'affiliate' === $src ? $plugins : array_intersect_key( $plugins, array( $plugin => 1 ) ) as $row ) {
				if ( $row['fs'] && method_exists( $row['fs'], 'remove_sticky' ) ) {
					$row['fs']->remove_sticky( 'affiliate' === $src ? 'affiliate_program' : $id );
				}
			}
		}

		self::remember( $gone );

		if ( $later ) {
			Announcements::snooze( $later, self::SNOOZE_DAYS );
		}
	}

	/**
	 * Add ids to the user's dismissed list.
	 *
	 * @param string[] $ids Ids.
	 * @return void
	 */
	public static function remember( array $ids ) {

		if ( ! $ids ) {
			return;
		}

		$list = array_fill_keys( $ids, time() ) + Dashboard::dismissed();
		arsort( $list );
		update_user_meta( get_current_user_id(), Dashboard::DISMISSED_META, array_slice( $list, 0, self::KEEP, true ) );
	}
}
