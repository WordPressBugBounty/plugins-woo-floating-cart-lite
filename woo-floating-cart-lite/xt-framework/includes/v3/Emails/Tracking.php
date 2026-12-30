<?php
/**
 * Email open and click tracking, and order attribution to emails.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Emails;

use XTFW\Core\Framework;
use XTFW\Events\Days_Table;
use XTFW\Events\Events_Table;
use XTFW\Events\Query;
use XTFW\Events\Recorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Opt-in per email (schema `emails[].tracking`, default false) and switchable for the whole site
 * with the filter `xtfw_email_tracking`. When on, every send of the email:
 *
 * - gets a send id (random, < 2^53) and records `email_sent.<email>` (object_id = the product of
 *   the send, ref_id = the send id);
 * - carries a 1×1 GIF `?xtfw_open=<token>` that records `email_open.<email>` once per send;
 * - has its links (not unsubscribe, mailto:, tel:, anchors or relative links) rewritten to
 *   `?xtfw_click=<token>`, which records `email_click.<email>` once per send and link (object_id =
 *   the link number, value = 1 for the first link clicked in that send, so SUM(value) counts the
 *   sends with a click even in the daily rollups) and redirects (302) to the URL inside the signed
 *   token, and nowhere else. A click also records the open when the pixel was blocked.
 *
 * The click sets the shopper's `xtfw_sid` cookie, so an order placed within the plugin's
 * `attribution_days` records `email_order.<email>` (object_id = order id, ref_id = send id,
 * value = order total) for the email clicked last, once per order and plugin (order meta
 * `_xtfw_email_attribution`). Tokens are signed with an HMAC-SHA256 keyed from `wp_salt( 'auth' )`
 * (a different key than unsubscribe links); tokens older than a year still redirect but record
 * nothing. Test sends from the admin are never tracked. Email events skip the WP Consent API (the
 * site owner opts in per email and mentions it in the privacy policy) but honour
 * `xtfw_events_should_record`.
 */
class Tracking {

	const OPEN = 'xtfw_open';

	const CLICK = 'xtfw_click';

	const META = '_xtfw_email_attribution';

	/**
	 * Recording window of a token (seconds).
	 */
	const TTL = 31536000;

	/**
	 * Longest token accepted.
	 */
	const MAX_TOKEN = 4096;

	/**
	 * Transparent 1×1 GIF.
	 */
	const GIF = 'R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	protected static $instance;

	/**
	 * Recorder.
	 *
	 * @var Recorder
	 */
	protected $recorder;

	/**
	 * Database.
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param Recorder    $recorder Recorder.
	 * @param object|null $db       Database (default: global $wpdb).
	 */
	public function __construct( Recorder $recorder, $db = null ) {
		$this->recorder = $recorder;
		$this->db       = $db;
	}

	/**
	 * Shared instance.
	 *
	 * @return self
	 */
	public static function instance() {

		if ( null === self::$instance ) {
			self::$instance = new self( Recorder::instance() );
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

	// ----- Settings. -----

	/**
	 * Is tracking on for an email: the declaration's `tracking`, then the `xtfw_email_tracking` filter.
	 *
	 * @param string     $plugin     Plugin slug.
	 * @param string     $email_id   Email id.
	 * @param array|null $definition Declaration (looked up when null).
	 * @return bool
	 */
	public static function enabled( $plugin, $email_id, $definition = null ) {

		if ( null === $definition ) {
			$services   = Framework::services( (string) $plugin );
			$definition = $services ? $services->schema()->email( (string) $email_id ) : null;
		}

		$on = is_array( $definition ) && ! empty( $definition['tracking'] );

		/**
		 * Email open/click tracking. Return false to turn it off for every XT email on the site.
		 *
		 * @param bool   $on       Tracking on (the email's `tracking` setting).
		 * @param string $plugin   Plugin slug.
		 * @param string $email_id Email id.
		 */
		return (bool) apply_filters( 'xtfw_email_tracking', $on, (string) $plugin, (string) $email_id );
	}

	/**
	 * A new send id (fits a bigint and a JavaScript number).
	 *
	 * @return int
	 */
	public static function new_send_id() {
		return random_int( 1, 9007199254740991 );
	}

	// ----- Tokens. -----

	/**
	 * URL-safe base64.
	 *
	 * @param string $data Data.
	 * @return string
	 */
	protected static function b64( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Token encoding.
	}

	/**
	 * Decode URL-safe base64.
	 *
	 * @param string $data Data.
	 * @return string|false
	 */
	protected static function unb64( $data ) {
		return base64_decode( strtr( $data, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Token decoding.
	}

	/**
	 * Signing key (not the unsubscribe key, so the two kinds of tokens cannot stand in for each other).
	 *
	 * @return string
	 */
	protected static function secret() {
		return hash_hmac( 'sha256', 'xtfw-email-tracking', (string) wp_salt( 'auth' ) );
	}

	/**
	 * Sign a token.
	 *
	 * @param array       $data   type (o|c), plugin, email, send, object, exp, and for clicks link and url.
	 * @param string|null $secret Key.
	 * @return string
	 */
	public static function token( array $data, $secret = null ) {

		$parts = array(
			'c' === $data['type'] ? 'c' : 'o',
			(string) $data['plugin'],
			(string) $data['email'],
			(string) (int) $data['send'],
			(string) (int) $data['object'],
			base_convert( (string) (int) $data['exp'], 10, 36 ),
		);

		if ( 'c' === $parts[0] ) {
			$parts[] = (string) (int) $data['link'];
			$parts[] = (string) $data['url'];
		}

		$payload = self::b64( implode( '|', $parts ) );
		$secret  = null === $secret ? self::secret() : (string) $secret;

		return $payload . '.' . self::b64( hash_hmac( 'sha256', $payload, $secret, true ) );
	}

	/**
	 * Verify a token.
	 *
	 * @param mixed       $token  Token.
	 * @param string      $type   o (open) or c (click).
	 * @param string|null $secret Key.
	 * @param int         $now    Time.
	 * @return array|false `{ type, plugin, email, send, object, exp, expired, link?, url? }`.
	 */
	public static function verify( $token, $type, $secret = null, $now = 0 ) {

		if ( ! is_string( $token ) || strlen( $token ) > self::MAX_TOKEN || 1 !== substr_count( $token, '.' ) ) {
			return false;
		}

		list( $payload, $signature ) = explode( '.', $token );

		$secret   = null === $secret ? self::secret() : (string) $secret;
		$expected = self::b64( hash_hmac( 'sha256', $payload, $secret, true ) );

		if ( ! hash_equals( $expected, $signature ) ) {
			return false;
		}

		$raw = self::unb64( $payload );

		if ( false === $raw ) {
			return false;
		}

		$parts = explode( '|', $raw, 8 );

		if ( count( $parts ) < 6 || $parts[0] !== $type ) {
			return false;
		}

		$data = array(
			'type'   => $parts[0],
			'plugin' => $parts[1],
			'email'  => $parts[2],
			'send'   => (int) $parts[3],
			'object' => (int) $parts[4],
			'exp'    => (int) base_convert( $parts[5], 36, 10 ),
		);

		if ( '' === $data['plugin'] || ! preg_match( '/^[a-z0-9_]{1,40}$/', $data['email'] ) || $data['send'] < 1 ) {
			return false;
		}

		if ( 'c' === $type ) {
			if ( 8 !== count( $parts ) || (int) $parts[6] < 1 ) {
				return false;
			}
			$data['link'] = (int) $parts[6];
			$data['url']  = $parts[7];
		}

		$data['expired'] = $data['exp'] < ( $now ? (int) $now : time() );

		return $data;
	}

	/**
	 * Open pixel URL of a send.
	 *
	 * @param array $send plugin, email, send, object.
	 * @return string
	 */
	public static function open_url( array $send ) {
		$token = self::token(
			array_merge(
				$send,
				array(
					'type' => 'o',
					'exp'  => time() + self::TTL,
				)
			)
		);
		return add_query_arg( array( self::OPEN => $token ), home_url( '/' ) );
	}

	/**
	 * Tracked URL of a link.
	 *
	 * @param array  $send plugin, email, send, object.
	 * @param int    $link Link number in the email (1-based).
	 * @param string $url  Original URL.
	 * @return string
	 */
	public static function click_url( array $send, $link, $url ) {
		$token = self::token(
			array_merge(
				$send,
				array(
					'type' => 'c',
					'exp'  => time() + self::TTL,
					'link' => (int) $link,
					'url'  => (string) $url,
				)
			)
		);
		return add_query_arg( array( self::CLICK => $token ), home_url( '/' ) );
	}

	// ----- Rewriting. -----

	/**
	 * Should a link be tracked: absolute http(s), not an unsubscribe link or one of `$skip`.
	 *
	 * @param string   $url  URL (decoded).
	 * @param string[] $skip URLs left alone.
	 * @return bool
	 */
	public static function trackable( $url, array $skip = array() ) {

		$url = trim( (string) $url );

		if ( ! preg_match( '#^https?://[^/\s]#i', $url ) ) {
			return false;
		}

		if ( false !== strpos( $url, Unsubscribe::QUERY . '=' ) || false !== strpos( $url, self::CLICK . '=' ) || false !== strpos( $url, self::OPEN . '=' ) ) {
			return false;
		}

		foreach ( $skip as $other ) {
			if ( '' !== (string) $other && trim( (string) $other ) === $url ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Rewrite the links of an HTML email to tracked URLs. The same URL gets the same link number.
	 *
	 * @param string   $html HTML.
	 * @param array    $send plugin, email, send, object.
	 * @param string[] $skip URLs left alone (the unsubscribe URL).
	 * @return string
	 */
	public static function rewrite_links( $html, array $send, array $skip = array() ) {

		$numbers = array();

		return (string) preg_replace_callback(
			'/(<a\b[^>]*?\shref\s*=\s*)(["\'])(.*?)\2/is',
			function ( $m ) use ( $send, $skip, &$numbers ) {

				$url = html_entity_decode( $m[3], ENT_QUOTES | ENT_HTML5, 'UTF-8' );

				if ( ! self::trackable( $url, $skip ) ) {
					return $m[0];
				}

				$url = trim( $url );

				if ( ! isset( $numbers[ $url ] ) ) {
					$numbers[ $url ] = count( $numbers ) + 1;
				}

				return $m[1] . '"' . esc_attr( self::click_url( $send, $numbers[ $url ], $url ) ) . '"';
			},
			(string) $html
		);
	}

	/**
	 * Add the open pixel (before `</body>`, else at the end).
	 *
	 * @param string $html HTML.
	 * @param array  $send plugin, email, send, object.
	 * @return string
	 */
	public static function add_pixel( $html, array $send ) {

		$img = '<img src="' . esc_attr( self::open_url( $send ) ) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;margin:0;padding:0;" />';
		$pos = strripos( (string) $html, '</body>' );

		return false === $pos ? $html . $img : substr( $html, 0, $pos ) . $img . substr( $html, $pos );
	}

	/**
	 * Links and pixel.
	 *
	 * @param string   $html HTML.
	 * @param array    $send plugin, email, send, object.
	 * @param string[] $skip URLs left alone.
	 * @return string
	 */
	public static function apply( $html, array $send, array $skip = array() ) {
		return self::add_pixel( self::rewrite_links( $html, $send, $skip ), $send );
	}

	/**
	 * A redirect target is http(s), has a host and no credentials, whitespace or control characters.
	 *
	 * @param mixed $url URL from a verified token.
	 * @return string The URL, or '' when it must not be followed.
	 */
	public static function safe_target( $url ) {

		if ( ! is_string( $url ) || '' === $url || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return '';
		}

		$parts = wp_parse_url( $url );

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}

		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		return $url;
	}

	// ----- Recording. -----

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

	/**
	 * Query builder.
	 *
	 * @return Query
	 */
	protected function query() {
		return new Query( ( new Events_Table( $this->db() ) )->table_name(), ( new Days_Table( $this->db() ) )->table_name() );
	}

	/**
	 * Events already recorded for a send: event => [ object ids ].
	 *
	 * @param string   $plugin Plugin.
	 * @param string[] $events Events.
	 * @param int      $send   Send id.
	 * @return array
	 */
	public function recorded( $plugin, array $events, $send ) {

		if ( Events_Table::storage_unavailable( $this->db() ) ) {
			return array();
		}

		$sql = $this->query()->send_events( $plugin, $events, $send );
		$db  = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
		$rows = $db->get_results( $db->prepare( $sql[0], $sql[1] ), ARRAY_A );
		$out  = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$out[ (string) $row['event'] ][] = (int) $row['object_id'];
		}

		return $out;
	}

	/**
	 * Record a send (after it went out).
	 *
	 * @param array $send plugin, email, send, object.
	 * @return bool
	 */
	public function record_sent( array $send ) {
		return true === $this->recorder->add(
			$send['plugin'],
			'email_sent.' . $send['email'],
			array(
				'object_id' => (int) $send['object'],
				'ref_id'    => (int) $send['send'],
				'session'   => '',
				'user_id'   => 0,
			)
		);
	}

	/**
	 * Record an open from a verified token (once per send).
	 *
	 * @param array $data Verified token data.
	 * @return bool Recorded now.
	 */
	public function record_open( array $data ) {

		if ( ! empty( $data['expired'] ) || ! self::enabled( $data['plugin'], $data['email'] ) ) {
			return false;
		}

		$event = 'email_open.' . $data['email'];
		$done  = $this->recorded( $data['plugin'], array( $event ), $data['send'] );

		if ( isset( $done[ $event ] ) ) {
			return false;
		}

		return true === $this->recorder->add(
			$data['plugin'],
			$event,
			array(
				'object_id' => (int) $data['object'],
				'ref_id'    => (int) $data['send'],
				'session'   => '',
				'user_id'   => 0,
			)
		);
	}

	/**
	 * Record a click from a verified token (once per send and link; also the open when it is missing).
	 *
	 * @param array $data Verified token data.
	 * @return bool Recorded now.
	 */
	public function record_click( array $data ) {

		if ( ! empty( $data['expired'] ) || ! self::enabled( $data['plugin'], $data['email'] ) ) {
			return false;
		}

		$click = 'email_click.' . $data['email'];
		$open  = 'email_open.' . $data['email'];
		$done  = $this->recorded( $data['plugin'], array( $click, $open ), $data['send'] );
		$links = isset( $done[ $click ] ) ? $done[ $click ] : array();

		if ( in_array( (int) $data['link'], $links, true ) ) {
			return false;
		}

		if ( ! isset( $done[ $open ] ) ) {
			$this->recorder->add(
				$data['plugin'],
				$open,
				array(
					'object_id' => (int) $data['object'],
					'ref_id'    => (int) $data['send'],
					'session'   => '',
					'user_id'   => 0,
				)
			);
		}

		// The default session sets the shopper's xtfw_sid cookie, so a later order is attributed.
		return true === $this->recorder->add(
			$data['plugin'],
			$click,
			array(
				'object_id' => (int) $data['link'],
				'ref_id'    => (int) $data['send'],
				'value'     => $links ? 0 : 1,
			)
		);
	}

	// ----- Requests. -----

	/**
	 * Handle `?xtfw_open=` and `?xtfw_click=` (init, priority 1).
	 *
	 * @return void
	 */
	public static function handle_request() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The signed token is the authorisation (links in emails carry no nonce).
		if ( isset( $_GET[ self::OPEN ] ) && is_string( $_GET[ self::OPEN ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET[ self::OPEN ] ) );
			self::instance()->open( $token );
			self::pixel();
		}

		if ( isset( $_GET[ self::CLICK ] ) && is_string( $_GET[ self::CLICK ] ) ) {
			$token = sanitize_text_field( wp_unslash( $_GET[ self::CLICK ] ) );
			$url   = self::instance()->click( $token );
			nocache_headers();
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Referrer-Policy: no-referrer' );
			// The target comes from the signed token only: an email link or the home page, never a parameter.
			wp_redirect( '' !== $url ? $url : home_url( '/' ), 302, 'XT' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Links in emails may point to other sites; the URL is signed (see click()).
			exit;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Verify an open token and record it.
	 *
	 * @param string $token Token.
	 * @return bool Recorded.
	 */
	public function open( $token ) {
		$data = self::verify( $token, 'o' );
		return $data ? $this->record_open( $data ) : false;
	}

	/**
	 * Verify a click token, record it and give the redirect target.
	 *
	 * @param string $token Token.
	 * @return string The URL signed into the token, or '' (go home) when the token is not valid.
	 */
	public function click( $token ) {

		$data = self::verify( $token, 'c' );

		if ( ! $data ) {
			return '';
		}

		$url = self::safe_target( $data['url'] );

		if ( '' !== $url ) {
			$this->record_click( $data );
		}

		return $url;
	}

	/**
	 * Send the transparent GIF and stop.
	 *
	 * @return void
	 */
	protected static function pixel() {

		$gif = base64_decode( self::GIF ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The pixel image.

		nocache_headers();
		header( 'Content-Type: image/gif' );
		header( 'Content-Length: ' . strlen( $gif ) );
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		header( 'Referrer-Policy: no-referrer' );
		echo $gif; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary image.
		exit;
	}

	// ----- Attribution. -----

	/**
	 * Checkout hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'classic_checkout' ), 21, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'attribute_order' ), 21, 1 );
	}

	/**
	 * Classic checkout.
	 *
	 * @param int        $order_id Order id.
	 * @param array      $posted   Posted data.
	 * @param mixed|null $order    Order.
	 * @return void
	 */
	public function classic_checkout( $order_id, $posted = array(), $order = null ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Hook signature.

		if ( ! is_object( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( is_object( $order ) ) {
			$this->attribute_order( $order );
		}
	}

	/**
	 * The latest click per plugin from click rows (newest first), within each plugin's window.
	 *
	 * @param array[] $rows    plugin, event, ref_id, created (newest first).
	 * @param array   $tracked plugin => { emails: [ids], days }.
	 * @param int     $now     Time.
	 * @return array plugin => { email, send }.
	 */
	public static function last_clicks( array $rows, array $tracked, $now = 0 ) {

		$now = $now ? (int) $now : time();
		$out = array();

		foreach ( $rows as $row ) {

			$plugin = (string) $row['plugin'];

			if ( isset( $out[ $plugin ] ) || ! isset( $tracked[ $plugin ] ) || 0 !== strpos( (string) $row['event'], 'email_click.' ) ) {
				continue;
			}

			$email = substr( (string) $row['event'], 12 );

			if ( ! in_array( $email, $tracked[ $plugin ]['emails'], true ) ) {
				continue;
			}

			if ( strtotime( $row['created'] . ' UTC' ) < $now - (int) $tracked[ $plugin ]['days'] * DAY_IN_SECONDS ) {
				continue;
			}

			$out[ $plugin ] = array(
				'email' => $email,
				'send'  => (int) $row['ref_id'],
			);
		}

		return $out;
	}

	/**
	 * Attribute an order to the email the shopper clicked last (per plugin, once).
	 *
	 * @param object $order WC_Order.
	 * @return array The meta written: plugin => { email, send }.
	 */
	public function attribute_order( $order ) {

		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) || $order->get_meta( self::META ) ) {
			return array();
		}

		$tracked = Framework::tracked_emails();

		if ( ! $tracked ) {
			return array();
		}

		$days     = max( array_map( 'intval', wp_list_pluck( $tracked, 'days' ) ) );
		$sid      = $this->recorder->sid();
		$sessions = '' !== $sid ? Recorder::hashes( $sid, $days ) : array();
		$user_id  = method_exists( $order, 'get_customer_id' ) ? (int) $order->get_customer_id() : 0;
		$wanted   = array();

		foreach ( $tracked as $plugin => $info ) {
			$wanted[ $plugin ] = $info['emails'];
		}

		if ( Events_Table::storage_unavailable( $this->db() ) ) {
			return array();
		}

		$sql = $this->query()->email_clicks( $wanted, $sessions, $user_id, gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) );

		if ( ! $sql ) {
			return array();
		}

		$db = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built by Query, prepared here.
		$rows = $db->get_results( $db->prepare( $sql[0], $sql[1] ), ARRAY_A );
		$last = self::last_clicks( is_array( $rows ) ? $rows : array(), $tracked );

		if ( ! $last ) {
			return array();
		}

		$order->update_meta_data( self::META, $last );
		$order->save_meta_data();

		$total = method_exists( $order, 'get_total' ) ? (float) $order->get_total() : 0.0;

		foreach ( $last as $plugin => $click ) {
			$this->recorder->add(
				$plugin,
				'email_order.' . $click['email'],
				array(
					'object_id' => (int) $order->get_id(),
					'ref_id'    => $click['send'],
					'value'     => $total,
					'user_id'   => $user_id,
				)
			);
		}

		return $last;
	}
}
