<?php
/**
 * Event recorder.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes events to `{prefix}xtfw_events`.
 *
 *     XTFW\Events\Recorder::record( 'xt-wishlist', 'save', array( 'object_id' => 42 ) );
 *
 * Only events the plugin declares in its schema are recorded (plus the framework's own `order.*`,
 * `order_item.*`, `email_*` events from PHP). Nothing is recorded without consent: the WP Consent
 * API (`wp_has_consent( 'statistics' )`) when it is installed, then the `xtfw_events_should_record`
 * filter. The session is a daily-rotated hash of the random first-party cookie `xtfw_sid`, which is
 * only set when an event is recorded; no IP address or user agent is stored.
 */
class Recorder {

	const COOKIE = 'xtfw_sid';

	/**
	 * Events per ingest request.
	 */
	const MAX_BATCH = 20;

	/**
	 * Events per session per minute through the REST ingest.
	 */
	const RATE_LIMIT = 60;

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	protected static $instance;

	/**
	 * Declared events of a plugin: callable( $slug ) returning `array( id => definition )`, or null for an unknown plugin.
	 *
	 * @var callable
	 */
	protected $definitions;

	/**
	 * Database (wpdb).
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Raw table.
	 *
	 * @var Events_Table
	 */
	protected $table;

	/**
	 * Cookie value set in this request (so later events in the same request share it).
	 *
	 * @var string
	 */
	protected $sid = '';

	/**
	 * Constructor.
	 *
	 * @param callable    $definitions Declared events resolver.
	 * @param object|null $db          Database (default: global $wpdb).
	 */
	public function __construct( callable $definitions, $db = null ) {
		$this->definitions = $definitions;
		$this->db          = $db;
		$this->table       = new Events_Table( $db );
	}

	/**
	 * Shared instance (resolves plugins through XTFW\Core\Framework).
	 *
	 * @return self
	 */
	public static function instance() {

		if ( null === self::$instance ) {
			self::$instance = new self( array( '\XTFW\Core\Framework', 'declared_events' ) );
		}

		return self::$instance;
	}

	/**
	 * Replace the shared instance (tests).
	 *
	 * @param self|null $instance Instance.
	 * @return void
	 */
	public static function set_instance( $instance ) {
		self::$instance = $instance;
	}

	/**
	 * Record an event.
	 *
	 * @param string $plugin Plugin slug.
	 * @param string $event  Event id.
	 * @param array  $data   object_id, ref_id, value (user_id defaults to the current user).
	 * @return bool Recorded.
	 */
	public static function record( $plugin, $event, array $data = array() ) {
		return true === self::instance()->add( $plugin, $event, $data );
	}

	/**
	 * Framework-internal event ids (recorded from PHP only).
	 *
	 * @param string $event Event.
	 * @return bool
	 */
	public static function is_internal( $event ) {
		return (bool) preg_match( '/^(order|order_item)\.[a-z0-9_-]+$|^email_(open|click)$|^email_(sent|open|click|order)\.[a-z0-9_]{1,40}$/', (string) $event );
	}

	/**
	 * Is the event declared by the plugin.
	 *
	 * @param string $plugin Plugin.
	 * @param string $event  Event.
	 * @return array|null The definition, or null.
	 */
	public function definition( $plugin, $event ) {

		$events = call_user_func( $this->definitions, (string) $plugin );

		if ( ! is_array( $events ) || ! is_string( $event ) || ! isset( $events[ $event ] ) ) {
			return null;
		}

		return $events[ $event ];
	}

	/**
	 * Consent and the filter.
	 *
	 * @param string $plugin Plugin.
	 * @param string $event  Event.
	 * @param array  $data   Data.
	 * @return bool
	 */
	public function should_record( $plugin, $event, array $data = array() ) {

		$record = true;

		// Email events (opt-in per email, see XTFW\Emails\Tracking) are not browsing statistics.
		if ( function_exists( 'wp_has_consent' ) && 0 !== strpos( (string) $event, 'email_' ) ) {
			$record = (bool) wp_has_consent( 'statistics' );
		}

		/**
		 * Record this event? False skips it (for example without analytics consent).
		 *
		 * @param bool   $record Record it.
		 * @param string $plugin Plugin slug.
		 * @param string $event  Event id.
		 * @param array  $data   Event data.
		 */
		return (bool) apply_filters( 'xtfw_events_should_record', $record, $plugin, $event, $data );
	}

	/**
	 * Validate, check consent and insert one event.
	 *
	 * @param string $plugin   Plugin slug.
	 * @param string $event    Event id.
	 * @param array  $data     object_id, ref_id, value, user_id, session (session only from PHP).
	 * @param bool   $internal Allow framework-internal events.
	 * @return true|string True, or the reason it was not recorded: unknown|consent|db.
	 */
	public function add( $plugin, $event, array $data = array(), $internal = true ) {

		$plugin = (string) $plugin;
		$event  = (string) $event;
		$def    = $this->definition( $plugin, $event );

		if ( ! $def && ! ( $internal && self::is_internal( $event ) && is_array( call_user_func( $this->definitions, $plugin ) ) ) ) {
			return 'unknown';
		}

		if ( ! $this->should_record( $plugin, $event, $data ) ) {
			return 'consent';
		}

		if ( $this->table->unavailable() ) {
			return 'db';
		}

		$row = $this->row( $plugin, $event, $data, $def );

		$db = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert into the framework's own table.
		$ok = $db->insert( $this->table->table_name(), $row, array( '%s', '%s', '%d', '%d', '%f', '%s', '%d', '%s' ) );

		return false === $ok ? 'db' : true;
	}

	/**
	 * Build the row.
	 *
	 * @param string     $plugin Plugin.
	 * @param string     $event  Event.
	 * @param array      $data   Data.
	 * @param array|null $def    Definition.
	 * @return array
	 */
	public function row( $plugin, $event, array $data, $def ) {

		$value = isset( $data['value'] ) && is_numeric( $data['value'] ) ? (float) $data['value'] : 0.0;

		if ( ! is_finite( $value ) ) {
			$value = 0.0;
		}

		$value = max( -99999999999999.0, min( 99999999999999.0, $value ) );

		$object = isset( $data['object_id'] ) ? absint( $data['object_id'] ) : 0;

		if ( is_array( $def ) && isset( $def['object'] ) && 'none' === $def['object'] ) {
			$object = 0;
		}

		if ( isset( $data['session'] ) && is_string( $data['session'] ) && preg_match( '/^[a-f0-9]{32}$/', $data['session'] ) ) {
			$session = $data['session'];
		} elseif ( array_key_exists( 'session', $data ) && '' === $data['session'] ) {
			$session = '';
		} else {
			$session = $this->session();
		}

		return array(
			'plugin'    => substr( $plugin, 0, 64 ),
			'event'     => substr( $event, 0, 64 ),
			'object_id' => $object,
			'ref_id'    => isset( $data['ref_id'] ) ? absint( $data['ref_id'] ) : 0,
			'value'     => round( $value, 4 ),
			'session'   => $session,
			'user_id'   => isset( $data['user_id'] ) ? absint( $data['user_id'] ) : (int) get_current_user_id(),
			'created'   => gmdate( 'Y-m-d H:i:s', isset( $data['time'] ) ? (int) $data['time'] : time() ),
		);
	}

	/**
	 * Database.
	 *
	 * @return object
	 */
	protected function db() {

		if ( null === $this->db ) {
			global $wpdb;
			$this->db = $wpdb;
		}

		return $this->db;
	}

	// ----- Session. -----

	/**
	 * Hash of a cookie value for one UTC day.
	 *
	 * @param string $sid Cookie value.
	 * @param string $day Day (Y-m-d).
	 * @return string 32 hex characters.
	 */
	public static function hash( $sid, $day ) {
		return hash_hmac( 'md5', $sid . '|' . $day, wp_salt( 'auth' ) );
	}

	/**
	 * Hashes of a cookie value for today and the previous days (attribution lookups).
	 *
	 * @param string $sid  Cookie value.
	 * @param int    $days Days, today included.
	 * @param int    $now  Time.
	 * @return string[]
	 */
	public static function hashes( $sid, $days, $now = 0 ) {

		$now   = $now ? (int) $now : time();
		$out   = array();
		$count = max( 1, (int) $days );

		for ( $i = 0; $i < $count; $i++ ) {
			$out[] = self::hash( $sid, gmdate( 'Y-m-d', $now - $i * 86400 ) );
		}

		return $out;
	}

	/**
	 * The visitor's cookie value ('' when there is none).
	 *
	 * @return string
	 */
	public function sid() {

		if ( '' !== $this->sid ) {
			return $this->sid;
		}

		$sid = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';

		return preg_match( '/^[a-f0-9]{32}$/', $sid ) ? $sid : '';
	}

	/**
	 * Session hash for today, setting the cookie first when the visitor has none (web requests only).
	 *
	 * @return string '' on the command line and in cron.
	 */
	public function session() {

		$sid = $this->sid();

		if ( '' === $sid ) {

			if ( ( defined( 'WP_CLI' ) && WP_CLI ) || wp_doing_cron() || headers_sent() ) {
				return '';
			}

			$sid = bin2hex( random_bytes( 16 ) );

			setcookie(
				self::COOKIE,
				$sid,
				array(
					'expires'  => time() + YEAR_IN_SECONDS,
					'path'     => defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ? COOKIE_DOMAIN : '',
					'secure'   => is_ssl(),
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);

			$_COOKIE[ self::COOKIE ] = $sid;
			$this->sid               = $sid;
		}

		return self::hash( $sid, gmdate( 'Y-m-d' ) );
	}

	// ----- REST ingest. -----

	/**
	 * Check and record a batch from the front end: at most MAX_BATCH events, each declared by its
	 * plugin, RATE_LIMIT per session per minute.
	 *
	 * @param mixed    $events  List of `{ plugin, event, object_id?, ref_id?, value? }`.
	 * @param int|null $user_id User the events belong to (null: the current user).
	 * @return array{recorded:int,rejected:array}
	 */
	public function ingest( $events, $user_id = null ) {

		$recorded = 0;
		$rejected = array();

		if ( ! is_array( $events ) ) {
			return array(
				'recorded' => 0,
				'rejected' => array(
					array(
						'index'  => 0,
						'reason' => 'invalid',
					),
				),
			);
		}

		$events = array_values( $events );
		$budget = null;

		foreach ( $events as $index => $item ) {

			if ( $index >= self::MAX_BATCH ) {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'too_many',
				);
				continue;
			}

			if ( ! is_array( $item ) || empty( $item['plugin'] ) || empty( $item['event'] ) || ! is_string( $item['plugin'] ) || ! is_string( $item['event'] ) ) {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'invalid',
				);
				continue;
			}

			if ( ! $this->definition( $item['plugin'], $item['event'] ) ) {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'unknown',
				);
				continue;
			}

			if ( ! $this->should_record( $item['plugin'], $item['event'], $item ) ) {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'consent',
				);
				continue;
			}

			if ( null === $budget ) {
				$budget = $this->rate_budget();
			}

			if ( $budget <= 0 ) {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'rate_limited',
				);
				continue;
			}

			$data = array_intersect_key( $item, array_flip( array( 'object_id', 'ref_id', 'value' ) ) );

			if ( null !== $user_id ) {
				$data['user_id'] = (int) $user_id;
			}

			if ( true === $this->add( $item['plugin'], $item['event'], $data, false ) ) {
				++$recorded;
				--$budget;
				$this->spend( 1 );
			} else {
				$rejected[] = array(
					'index'  => $index,
					'reason' => 'db',
				);
			}
		}

		return array(
			'recorded' => $recorded,
			'rejected' => $rejected,
		);
	}

	/**
	 * Rate limit transient of the current session.
	 *
	 * @return string
	 */
	protected function rate_key() {
		return 'xtfw_evrl_' . $this->session();
	}

	/**
	 * Events the session may still send this minute.
	 *
	 * @return int
	 */
	public function rate_budget() {

		$state = get_transient( $this->rate_key() );

		if ( ! is_array( $state ) || ! isset( $state['start'], $state['count'] ) || time() - (int) $state['start'] >= MINUTE_IN_SECONDS ) {
			return self::RATE_LIMIT;
		}

		return max( 0, self::RATE_LIMIT - (int) $state['count'] );
	}

	/**
	 * Count events against the session's budget.
	 *
	 * @param int $count Events.
	 * @return void
	 */
	protected function spend( $count ) {

		$key   = $this->rate_key();
		$state = get_transient( $key );

		if ( ! is_array( $state ) || ! isset( $state['start'], $state['count'] ) || time() - (int) $state['start'] >= MINUTE_IN_SECONDS ) {
			$state = array(
				'start' => time(),
				'count' => 0,
			);
		}

		$state['count'] += (int) $count;

		set_transient( $key, $state, MINUTE_IN_SECONDS );
	}
}
