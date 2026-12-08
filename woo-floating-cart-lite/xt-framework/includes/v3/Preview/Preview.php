<?php
/**
 * Live preview drafts.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Preview;

use XTFW\Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The admin app posts unsaved values to `/preview`; they are kept per user in a transient
 * (15 minutes) with a random token. The preview frame loads the storefront with
 * `xtfw_preview=<plugin>&xtfw_token=<token>`: when the token belongs to the current user and
 * plugin, the draft overlays the saved values for that request only, caching is turned off and
 * the preview runtime (build/preview/index.js, handle xtfw-preview) is loaded.
 */
class Preview {

	/**
	 * Seed of random orders in preview frames (repeatable random queries and shuffles).
	 */
	const RANDOM_SEED = 42;

	const TTL = 900;

	const QUERY_PLUGIN = 'xtfw_preview';

	const QUERY_TOKEN = 'xtfw_token';

	/**
	 * Part refresh request: comma-separated part ids (contract §5, `xtfw:refresh`).
	 */
	const QUERY_PART = 'xtfw_preview_part';

	/**
	 * Part ids requested in this request (part refresh).
	 *
	 * @var string[]
	 */
	protected $part_ids = array();

	/**
	 * Plugins with an active (verified) preview in this request.
	 *
	 * @var array<string,bool>
	 */
	protected static $active = array();

	/**
	 * Store.
	 *
	 * @var Store
	 */
	protected $store;

	/**
	 * URL resolver.
	 *
	 * @var Url_Resolver
	 */
	protected $resolver;

	/**
	 * Constructor.
	 *
	 * @param Store             $store    Store.
	 * @param Url_Resolver|null $resolver URL resolver.
	 */
	public function __construct( Store $store, $resolver = null ) {
		$this->store    = $store;
		$this->resolver = $resolver instanceof Url_Resolver ? $resolver : new Url_Resolver( $store );
	}

	/**
	 * Is a verified preview running in this request.
	 *
	 * @param string|null $slug Plugin slug, or null for any plugin.
	 * @return bool
	 */
	public static function is_active( $slug = null ) {
		return null === $slug ? ! empty( self::$active ) : ! empty( self::$active[ $slug ] );
	}

	/**
	 * Forget active previews (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$active = array();
	}

	/**
	 * Plugin slug.
	 *
	 * @return string
	 */
	protected function slug() {
		return $this->store->schema()->plugin()->slug();
	}

	/**
	 * Transient key for a user's draft.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	public function transient_key( $user_id ) {
		return 'xtfw_preview_' . md5( $this->slug() . '|' . (int) $user_id );
	}

	/**
	 * Store a draft for the current user.
	 *
	 * Invalid, locked and unknown values are dropped (the preview shows what saving would keep).
	 *
	 * @param array       $values Values by id.
	 * @param string|null $ref    Preview reference to open (default: the schema's preview url).
	 * @return array{token:string,url:string,ignored:array,errors:array}
	 */
	public function create_draft( array $values, $ref = null ) {

		$result = $this->store->validator()->validate( $values, $this->store->values() );

		// Keep the user's current token while their draft lives, so the frame URL stays the same and
		// a `refresh` field can update one part in place (the stored draft changes, the URL doesn't).
		$current = get_transient( $this->transient_key( get_current_user_id() ) );
		$token   = is_array( $current ) && ! empty( $current['token'] ) && is_string( $current['token'] )
			? $current['token']
			: wp_generate_password( 32, false, false );

		set_transient(
			$this->transient_key( get_current_user_id() ),
			array(
				'token'  => $token,
				'values' => $result['values'],
			),
			self::TTL
		);

		return array(
			'token'   => $token,
			'url'     => $this->frame_url( $token, $ref ),
			'ignored' => $result['ignored'],
			'errors'  => $result['errors'],
		);
	}

	/**
	 * Frame URL for a token.
	 *
	 * @param string      $token Token.
	 * @param string|null $ref   Preview reference.
	 * @return string
	 */
	public function frame_url( $token, $ref = null ) {

		$preview = $this->store->schema()->preview();
		$ref     = null !== $ref && '' !== $ref ? (string) $ref : $preview['url'];
		$url     = $this->resolver->resolve( $ref );

		if ( '' === $url ) {
			$url = home_url( '/' );
		}

		return add_query_arg(
			array(
				self::QUERY_PLUGIN => $this->slug(),
				self::QUERY_TOKEN  => rawurlencode( $token ),
			),
			$url
		);
	}

	/**
	 * Preview frames: a random query order becomes a seeded one (same set and order on every load).
	 *
	 * @param \WP_Query $query Query.
	 * @return void
	 */
	public static function seed_random_order( $query ) {
		$orderby = $query->get( 'orderby' );
		if ( is_string( $orderby ) && 'rand' === strtolower( $orderby ) ) {
			$query->set( 'orderby', 'RAND(' . self::RANDOM_SEED . ')' );
		}
	}

	/**
	 * Verify the request's token and overlay the draft. Call on the front end once per request.
	 *
	 * @return bool True when the preview is active.
	 */
	public function maybe_activate() {

		// A front-end AJAX request (a modal body a plugin loads after the page) sees the draft only when its
		// action is listed in the schema's `preview.ajax`; it gets the values, not the preview runtime.
		$ajax = self::ajax_action();

		if ( '' !== $ajax ) {
			$preview = $this->store->schema()->preview();
			if ( empty( $preview['ajax'] ) || ! in_array( $ajax, (array) $preview['ajax'], true ) ) {
				return false;
			}
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The preview token (bound to the logged-in user, 15 minutes) is the check.
		if ( ( '' === $ajax && ! self::is_frontend_page_request() ) || empty( $_GET[ self::QUERY_PLUGIN ] ) || empty( $_GET[ self::QUERY_TOKEN ] ) ) {
			return false;
		}

		$plugin = sanitize_key( wp_unslash( $_GET[ self::QUERY_PLUGIN ] ) );
		$token  = sanitize_text_field( wp_unslash( $_GET[ self::QUERY_TOKEN ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $plugin !== $this->slug() ) {
			return false;
		}

		$user_id = get_current_user_id();

		if ( ! $user_id || ! current_user_can( $this->store->schema()->plugin()->capability() ) ) {
			return false;
		}

		$draft = get_transient( $this->transient_key( $user_id ) );

		if ( ! is_array( $draft ) || empty( $draft['token'] ) || ! hash_equals( (string) $draft['token'], $token ) ) {
			return false;
		}

		$this->store->set_draft( isset( $draft['values'] ) && is_array( $draft['values'] ) ? $draft['values'] : array() );

		// Existing plugins read their 2.x options directly: give those reads the draft too.
		\XTFW\Settings\Legacy_Reads::overlay_draft( $this->store );

		self::$active[ $plugin ] = true;

		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard constant read by page cache plugins.
		}

		if ( ! headers_sent() ) {
			nocache_headers();
		}

		if ( '' !== $ajax ) {
			return true;
		}

		add_filter( 'show_admin_bar', '__return_false' );
		// Random picks repeat on every load (related products, random queries, PHP shuffles), so a
		// reload shows only what the change changed, not a new random set.
		add_filter( 'woocommerce_product_related_posts_shuffle', '__return_false' );
		add_action( 'pre_get_posts', array( __CLASS__, 'seed_random_order' ) );
		mt_srand( self::RANDOM_SEED ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Preview frames only: repeatable shuffles.
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );

		$this->part_ids = self::requested_parts();

		if ( $this->part_ids ) {
			// Late, so redirects and template choices run first; the page itself is never shown.
			add_action( 'template_redirect', array( $this, 'send_parts' ), 999 );
		}

		return true;
	}

	/**
	 * Part ids asked for with `xtfw_preview_part` (at most 10).
	 *
	 * @return string[]
	 */
	public static function requested_parts() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only read after the preview token was verified.
		$raw = isset( $_GET[ self::QUERY_PART ] ) && is_string( $_GET[ self::QUERY_PART ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_PART ] ) ) : '';
		$ids = array_values( array_unique( array_filter( array_map( 'sanitize_key', explode( ',', $raw ) ) ) ) );
		return array_slice( $ids, 0, 10 );
	}

	/**
	 * Declared parts by id.
	 *
	 * @return array<string,array>
	 */
	protected function parts_by_id() {
		$out = array();
		foreach ( $this->store->schema()->preview()['parts'] as $part ) {
			$out[ (string) $part['id'] ] = $part;
		}
		return $out;
	}

	/**
	 * Render the requested parts that declare a `render` callable; list the others for extraction.
	 *
	 * The callable gets `( $part, $store )` and returns the part's HTML (a string with one or more
	 * elements, or a list of strings), or echoes it. Unknown ids answer null.
	 *
	 * @param string[] $ids Part ids.
	 * @return array{parts:array<string,string[]|null>,extract:array<string,string>}
	 */
	public function render_parts( array $ids ) {

		$parts   = $this->parts_by_id();
		$out     = array();
		$extract = array();

		foreach ( $ids as $id ) {
			if ( ! isset( $parts[ $id ] ) ) {
				$out[ $id ] = null;
				continue;
			}
			$part = $parts[ $id ];
			if ( isset( $part['render'] ) && is_callable( $part['render'] ) ) {
				$view = $part;
				unset( $view['render'] );
				ob_start();
				try {
					$html = call_user_func( $part['render'], $view, $this->store );
				} catch ( \Throwable $e ) {
					$html = null;
				}
				$echoed = (string) ob_get_clean();
				if ( null === $html || '' === $html ) {
					$html = $echoed;
				}
				$out[ $id ] = array_values( array_filter( array_map( 'strval', (array) $html ), 'strlen' ) );
			} elseif ( '' !== (string) $part['selector'] ) {
				$extract[ $id ] = (string) $part['selector'];
			} else {
				$out[ $id ] = null;
			}
		}

		return array(
			'parts'   => $out,
			'extract' => $extract,
		);
	}

	/**
	 * Fragments of the page for the parts without a render callable (null when not extractable).
	 *
	 * @param array<string,string> $extract Part id => selector.
	 * @param string               $html    Page HTML.
	 * @return array<string,string[]|null>
	 */
	public function extract_parts( array $extract, $html ) {
		$out = array();
		foreach ( $extract as $id => $selector ) {
			$out[ $id ] = Fragments::extract( $html, $selector );
		}
		return $out;
	}

	/**
	 * The part refresh response `{ parts: { id: [html, …] | null } }` (template_redirect).
	 *
	 * Parts with a `render` callable answer at once; otherwise the page renders as usual (with the
	 * draft) into a buffer and only the part's elements are sent.
	 *
	 * @return void
	 */
	public function send_parts() {

		$result = $this->render_parts( $this->part_ids );

		if ( ! headers_sent() ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'X-Robots-Tag: noindex' );
		}

		if ( ! $result['extract'] ) {
			echo wp_json_encode( array( 'parts' => (object) $result['parts'] ) );
			exit;
		}

		// The page renders into this buffer; it is closed explicitly on shutdown (before WordPress
		// flushes the remaining buffers), so it never stays open past this request's page output.
		$level = ob_get_level();

		ob_start(
			function ( $html ) use ( $result ) {
				return (string) wp_json_encode( array( 'parts' => (object) ( $result['parts'] + $this->extract_parts( $result['extract'], $html ) ) ) );
			}
		);

		add_action(
			'shutdown',
			function () use ( $level ) {
				while ( ob_get_level() > $level ) {
					ob_end_flush();
				}
			},
			0
		);
	}

	/**
	 * The front-end AJAX action of this request: the `wc-ajax` endpoint, or admin-ajax's `action`; '' otherwise.
	 *
	 * @return string
	 */
	public static function ajax_action() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Routing check only; the preview token is verified after.
		if ( isset( $_GET['wc-ajax'] ) && is_string( $_GET['wc-ajax'] ) ) {
			return sanitize_text_field( wp_unslash( $_GET['wc-ajax'] ) );
		}
		if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) {
			return sanitize_text_field( wp_unslash( $_REQUEST['action'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return '';
	}

	/**
	 * Is this a front-end page load (GET, not admin, AJAX, cron or REST): the only requests a draft may affect.
	 *
	 * @return bool
	 */
	public static function is_frontend_page_request() {

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'GET' !== $method || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		// REST_REQUEST is defined later than the preview starts: look at the request itself.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		if ( isset( $_GET['rest_route'] ) ) {
			return false;
		}

		$uri    = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$prefix = function_exists( 'rest_get_url_prefix' ) ? rest_get_url_prefix() : 'wp-json';

		return false === strpos( $uri, '/' . trim( $prefix, '/' ) . '/' );
	}

	/**
	 * Data for the preview runtime.
	 *
	 * @return array
	 */
	public function runtime_data() {

		$schema   = $this->store->schema();
		$preview  = $schema->preview();
		$css_vars = array();

		foreach ( $schema->css_fields() as $id => $field ) {
			$css_vars[ $id ] = array(
				'var'        => $field['css']['var'],
				'selector'   => $field['css']['selector'],
				'unit'       => $field['css']['unit'],
				'pattern'    => isset( $field['css']['pattern'] ) ? $field['css']['pattern'] : '',
				'responsive' => $field['responsive'],
				'device'     => \XTFW\Settings\Css::device_of_screen( isset( $field['screen'] ) ? $field['screen'] : '' ),
			);
		}

		// Preset references the bridge may meet, resolved with the same fallbacks as the server.
		$presets = array();
		if ( $css_vars ) {
			$refs = array();
			foreach ( array_keys( \XTFW\Blocks\Tokens::palette() ) as $slug ) {
				$refs[] = 'color|' . $slug;
			}
			foreach ( \XTFW\Blocks\Tokens::skin() as $item ) {
				$refs = array_merge( $refs, (array) $item[0] );
			}
			foreach ( array_unique( $refs ) as $ref ) {
				list( $type, $slug ) = array_pad( explode( '|', (string) $ref, 2 ), 2, '' );
				if ( '' !== $type && '' !== $slug ) {
					$presets[ $ref ] = \XTFW\Blocks\Tokens::preset( $type, $slug );
				}
			}
		}

		$states = array();
		foreach ( $preview['states'] as $state ) {
			$state['resolvedUrl'] = $this->resolver->resolve( $state['url'] );
			$states[]             = $state;
		}

		$parts = array();
		foreach ( $preview['parts'] as $part ) {
			$part['render'] = isset( $part['render'] ) && is_callable( $part['render'] ); // Never send the callable.
			$parts[]        = $part;
		}

		return array(
			'plugin'      => $schema->plugin()->slug(),
			'parts'       => $parts,
			'states'      => $states,
			'cssVars'     => (object) $css_vars,
			'breakpoints' => \XTFW\Settings\Responsive::BREAKPOINTS,
			'presets'     => (object) $presets,
			'adminOrigin' => self::origin( admin_url( '/' ) ),
		);
	}

	/**
	 * Scheme, host and port of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function origin( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) ) {
			return '';
		}
		return ( isset( $parts['scheme'] ) ? $parts['scheme'] : 'https' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * Enqueue the preview runtime when it is built.
	 *
	 * @return void
	 */
	public function enqueue() {

		if ( wp_script_is( 'xtfw-preview', 'enqueued' ) ) {
			return;
		}

		$dir  = XTFW_DIR . '/build/preview';
		$file = $dir . '/index.js';

		if ( ! file_exists( $file ) ) {
			return;
		}

		$asset = file_exists( $dir . '/index.asset.php' ) ? include $dir . '/index.asset.php' : array();
		$asset = array_merge(
			array(
				'dependencies' => array(),
				'version'      => XTFW_VERSION,
			),
			is_array( $asset ) ? $asset : array()
		);

		$url = xtfw_dir_url( $dir );

		wp_enqueue_script( 'xtfw-preview', $url . '/index.js', $asset['dependencies'], $asset['version'], true );
		wp_localize_script( 'xtfw-preview', 'XTFW_PREVIEW', $this->runtime_data() );

		if ( file_exists( $dir . '/style-index.css' ) ) {
			wp_enqueue_style( 'xtfw-preview', $url . '/style-index.css', array(), $asset['version'] );
		} elseif ( file_exists( $dir . '/index.css' ) ) {
			wp_enqueue_style( 'xtfw-preview', $url . '/index.css', array(), $asset['version'] );
		}

		\XTFW\Admin\App::hide_dev_overlays( 'xtfw-preview-dev-overlays' );
	}
}
