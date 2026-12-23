<?php
/**
 * Framework-level services: shared by every Framework 3 plugin on the site.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Core;

use XTFW\Dashboard\Dashboard;
use XTFW\Dashboard\Page;
use XTFW\Emails\Mailer;
use XTFW\Emails\Tracking;
use XTFW\Emails\Unsubscribe;
use XTFW\Events\Attribution;
use XTFW\Events\Days_Table;
use XTFW\Events\Events_Table;
use XTFW\Events\Recorder;
use XTFW\Events\Rollup;
use XTFW\Health\Site_Health;
use XTFW\I18n\Translator;
use XTFW\Jobs\Scheduler;
use XTFW\Privacy\Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the list of loaded v3 plugins (each Services registers itself in boot()) and adds the
 * hooks that are not per plugin: the events ingest route and tables, the daily rollup, the email
 * job and unsubscribe links, checkout attribution, the XT dashboard and WP-CLI. Booted once by the
 * running framework copy (includes/functions-v3.php); every hook does nothing until a plugin
 * declares what it needs.
 */
class Framework {

	const ROLLUP_HOOK = 'xtfw_events_rollup';

	/**
	 * Services by plugin slug.
	 *
	 * @var array<string,Services>
	 */
	protected static $services = array();

	/**
	 * Hooks added.
	 *
	 * @var bool
	 */
	protected static $booted = false;

	/**
	 * Register a plugin's services.
	 *
	 * @param Services $services Services.
	 * @return void
	 */
	public static function register( Services $services ) {
		self::$services[ $services->plugin()->slug() ] = $services;
	}

	/**
	 * Services of one plugin, or every plugin's.
	 *
	 * @param string|null $slug Plugin slug.
	 * @return Services|Services[]|null
	 */
	public static function services( $slug = null ) {

		if ( null === $slug ) {
			return self::$services;
		}

		return isset( self::$services[ $slug ] ) ? self::$services[ $slug ] : null;
	}

	/**
	 * Forget everything (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$services = array();
		self::$booted   = false;
		Recorder::set_instance( null );
		Tracking::set_instance( null );
		Privacy::set_instance( null );
		\XTFW\Currency\Prices::set_instance( null );
		Translator::reset();
	}

	/**
	 * Declared events of a plugin (Recorder resolver).
	 *
	 * @param string $slug Plugin slug.
	 * @return array|null id => definition; null for a plugin that is not loaded.
	 */
	public static function declared_events( $slug ) {
		$services = self::services( (string) $slug );
		return $services ? $services->schema()->events() : null;
	}

	/**
	 * Plugins that record events: declared events, or an email with tracking on in the schema.
	 *
	 * @return Services[]
	 */
	public static function with_events() {
		return array_filter(
			self::$services,
			function ( $services ) {
				if ( $services->schema()->events() ) {
					return true;
				}
				foreach ( $services->schema()->emails() as $email ) {
					if ( ! empty( $email['tracking'] ) ) {
						return true;
					}
				}
				return false;
			}
		);
	}

	/**
	 * Emails with open/click tracking on (schema and the `xtfw_email_tracking` filter): slug => { emails, days }.
	 *
	 * @return array
	 */
	public static function tracked_emails() {

		$out = array();

		foreach ( self::$services as $slug => $services ) {
			$emails = array();
			foreach ( $services->schema()->emails() as $id => $email ) {
				if ( Tracking::enabled( $slug, $id, $email ) ) {
					$emails[] = (string) $id;
				}
			}
			if ( $emails ) {
				$out[ $slug ] = array(
					'emails' => $emails,
					'days'   => $services->schema()->analytics()['attribution_days'],
				);
			}
		}

		return $out;
	}

	/**
	 * Retention days by plugin (rollup job).
	 *
	 * @return array<string,int>
	 */
	public static function retention() {

		$out = array();

		foreach ( self::with_events() as $slug => $services ) {
			$out[ $slug ] = $services->schema()->analytics()['retention_days'];
		}

		return $out;
	}

	/**
	 * Plugins with attribution reports: slug => { events, days }.
	 *
	 * @return array
	 */
	public static function attribution_plugins() {

		$out = array();

		foreach ( self::with_events() as $slug => $services ) {
			$events = array();
			foreach ( $services->schema()->reports() as $report ) {
				if ( 'attribution' === $report['type'] ) {
					$events[] = $report['event'];
				}
			}
			if ( $events ) {
				$out[ $slug ] = array(
					'events' => array_values( array_unique( $events ) ),
					'days'   => $services->schema()->analytics()['attribution_days'],
				);
			}
		}

		return $out;
	}

	/**
	 * Add the framework-level hooks (once).
	 *
	 * @return void
	 */
	public static function boot() {

		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'init', array( __CLASS__, 'on_init' ), 20 );
		add_action( 'init', array( Unsubscribe::class, 'handle_request' ), 1 );
		add_action( 'init', array( Tracking::class, 'handle_request' ), 1 );
		add_action( self::ROLLUP_HOOK, array( __CLASS__, 'run_rollup' ) );
		add_action( Mailer::HOOK, array( Mailer::class, 'send_batch' ) );
		add_action( 'xtfw_service_mail', array( '\XTFW\Emails\Service', 'run' ) ); // Service::HOOK, loaded only when there is one to send.

		// Several products in one add to cart (XTFW\Cart\Lines): beside WooCommerce's own form handler, only when a form sent them.
		if ( ! empty( $_POST['xtfw_lines'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Read in Lines::handle().
			add_action( 'wp_loaded', array( '\XTFW\Cart\Lines', 'handle' ), 20 );
		}

		add_filter( 'cron_schedules', array( Scheduler::class, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- Adds 15 min, 30 min and 6 h schedules for jobs that ask for them.
		add_filter( 'xtfw_runtime_state', array( __CLASS__, 'runtime_state' ) );

		// Admin menu hooks are cheap and only act on admin screens.
		( new Page() )->hooks();
		( new \XTFW\Dashboard\Hub() )->hooks();

		// News from XplodedThemes: the XT dashboard card and one admin notice (Announcements\list.php).
		\XTFW\Announcements\Announcements::hooks();

		// Every XT plugin's admin notices in one stack.
		\XTFW\Notices\Stack::hooks();

		// Tools → Site Health: the callbacks only run on that screen (and its weekly scheduled check).
		( new Site_Health() )->hooks();

		// Tools → Export / Erase Personal Data and the privacy policy guide (framework data and plugin declarations).
		Privacy::hooks();

		// Multisite: a deleted site's XT tables are dropped with it (Db\Table registry).
		\XTFW\Db\Table::hooks();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			add_action( 'plugins_loaded', array( '\XTFW\Cli\Commands', 'register' ), 1000 );
		}
	}

	/**
	 * Init: create the events tables and the rollup job when a plugin declares events; attribution hooks.
	 *
	 * @return void
	 */
	public static function on_init() {

		if ( ! self::with_events() ) {
			return;
		}

		( new Events_Table() )->install();
		( new Days_Table() )->install();

		if ( is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			Scheduler::recurring( 'framework', self::ROLLUP_HOOK, DAY_IN_SECONDS );
		}

		if ( self::attribution_plugins() && class_exists( 'WooCommerce' ) ) {
			( new Attribution( array( __CLASS__, 'attribution_plugins' ), Recorder::instance() ) )->hooks();
		}

		if ( class_exists( 'WooCommerce' ) && self::tracked_emails() ) {
			Tracking::instance()->hooks();
		}
	}

	/**
	 * The rollup job.
	 *
	 * @return array{days:string[],deleted:int}
	 */
	public static function run_rollup() {
		return ( new Rollup( array( __CLASS__, 'retention' ) ) )->run();
	}

	/**
	 * Framework-level REST routes: events ingest, dashboard, notices.
	 *
	 * @return void
	 */
	public static function register_rest() {

		register_rest_route(
			'xtfw/v1',
			'/events',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_ingest' ),
				'permission_callback' => array( __CLASS__, 'ingest_permission' ),
			)
		);

		( new Dashboard() )->register_routes();
	}

	/**
	 * Ingest permission: public, but a valid `wp_rest` nonce is required (header `X-WP-Nonce`, or
	 * `_wpnonce` for sendBeacon, which cannot send headers).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool|\WP_Error
	 */
	public static function ingest_permission( $request ) {

		self::$token_user = null;

		$nonce = $request->get_header( 'X-WP-Nonce' );

		if ( ! $nonce ) {
			$nonce = $request->get_param( '_wpnonce' );
		}

		if ( is_string( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}

		// The page's events token (runtime state `events.token`): independent of the login session, so a
		// shopper who signs in or out in another tab, or a cached page, still delivers its events.
		$user = self::verify_events_token( $request->get_param( '_xtfwt' ) );

		if ( false !== $user ) {
			self::$token_user = $user;
			return true;
		}

		return new \WP_Error( 'rest_cookie_invalid_nonce', __( 'Cookie check failed.', 'xt-framework' ), array( 'status' => 403 ) );
	}

	/**
	 * Events token lifetime: a token is valid in its 12-hour bucket and the next one (12–24 hours).
	 */
	const TOKEN_BUCKET = 43200;

	/**
	 * User the current events request's token was issued for (null: none, or the nonce was used).
	 *
	 * @var int|null
	 */
	protected static $token_user = null;

	/**
	 * Events token for a page: `{user id}.{bucket}.{signature}`. It only allows posting declared events
	 * (rate limited, consent-checked like every ingest) attributed to that user, and can't be forged
	 * without the site's salt.
	 *
	 * @param int|null $user_id User the page is rendered for (default: current user).
	 * @param int|null $bucket  Time bucket (tests).
	 * @return string
	 */
	public static function events_token( $user_id = null, $bucket = null ) {

		$user_id = null === $user_id ? (int) get_current_user_id() : (int) $user_id;
		$bucket  = null === $bucket ? (int) floor( time() / self::TOKEN_BUCKET ) : (int) $bucket;

		return $user_id . '.' . $bucket . '.' . self::token_signature( $user_id, $bucket );
	}

	/**
	 * Check an events token.
	 *
	 * @param mixed $token Token.
	 * @return int|false The user id it was issued for, or false.
	 */
	public static function verify_events_token( $token ) {

		if ( ! is_string( $token ) || ! preg_match( '/^(\d{1,20})\.(\d{1,12})\.([a-f0-9]{32})$/', $token, $m ) ) {
			return false;
		}

		$bucket = (int) $m[2];
		$now    = (int) floor( time() / self::TOKEN_BUCKET );

		if ( $bucket !== $now && $bucket !== $now - 1 ) {
			return false;
		}

		return hash_equals( self::token_signature( (int) $m[1], $bucket ), $m[3] ) ? (int) $m[1] : false;
	}

	/**
	 * Token signature.
	 *
	 * @param int $user_id User.
	 * @param int $bucket  Time bucket.
	 * @return string
	 */
	protected static function token_signature( $user_id, $bucket ) {
		return substr( hash_hmac( 'sha256', 'xtfw-events|' . $user_id . '|' . $bucket . '|' . home_url(), wp_salt( 'nonce' ) ), 0, 32 );
	}

	/**
	 * POST /xtfw/v1/events `{ events: [{ plugin, event, object_id?, ref_id?, value? }] }`.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function rest_ingest( $request ) {

		$events = $request->get_param( 'events' );

		// sendBeacon posts text/plain: read the JSON body ourselves.
		if ( null === $events ) {
			$body   = json_decode( (string) $request->get_body(), true );
			$events = is_array( $body ) && isset( $body['events'] ) ? $body['events'] : null;
		}

		if ( ! is_array( $events ) ) {
			return new \WP_Error( 'xtfw_invalid', __( 'Send { events: [ … ] }.', 'xt-framework' ), array( 'status' => 400 ) );
		}

		// Events sent with the page's token belong to the user the page was rendered for.
		$result           = Recorder::instance()->ingest( $events, self::$token_user );
		self::$token_user = null;

		$response = rest_ensure_response( $result );

		if ( 0 === $result['recorded'] && $result['rejected'] && 'rate_limited' === $result['rejected'][0]['reason'] ) {
			$response->set_status( 429 );
		}

		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Front-end runtime state: where to send events, which plugins track what, GA4 names.
	 *
	 * @param array $state State.
	 * @return array
	 */
	public static function runtime_state( $state ) {

		$plugins = array();

		foreach ( self::with_events() as $slug => $services ) {
			if ( ! $services->schema()->events() ) {
				continue;
			}
			$ga4    = array();
			$events = array();
			foreach ( $services->schema()->events() as $id => $event ) {
				$events[] = $id;
				if ( $services->schema()->analytics()['ga4'] && '' !== $event['ga4'] ) {
					$ga4[ $id ] = $event['ga4'];
				}
			}
			$plugins[ $slug ] = array(
				'events' => $events,
				'ga4'    => (object) $ga4,
			);
		}

		if ( ! $plugins ) {
			return $state;
		}

		$state = is_array( $state ) ? $state : array();

		$state['events'] = array(
			'url'     => rest_url( 'xtfw/v1/events' ),
			'plugins' => $plugins,
			'token'   => self::events_token(),
		);

		return $state;
	}
}
