<?php
/**
 * Personal data: WordPress exporters, erasers and privacy policy text.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Privacy;

use XTFW\Core\Framework;
use XTFW\Core\Services;
use XTFW\Currency\Prices;
use XTFW\Db\Table;
use XTFW\Emails\Unsubscribe;
use XTFW\Events\Events_Table;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers with Tools → Export / Erase Personal Data (`wp_privacy_personal_data_exporters`,
 * `wp_privacy_personal_data_erasers`) and Settings → Privacy (`wp_add_privacy_policy_content`):
 *
 * - The framework's own data, for every Framework 3 plugin: rows of the events table with the person's
 *   user id (`xtfw-events`; erased by clearing the user id, so reports keep their counts) and email
 *   unsubscribe records (`xtfw-email-preferences`; one-way hashes, kept by default so the address is not
 *   emailed again, filter `xtfw_privacy_erase_unsubscribes`). A plugin's `events` / `unsubscribes`
 *   declaration changes the erase mode for its own rows.
 * - Each plugin's schema `privacy.data` declarations (Schema::normalize_privacy()): `table`, `user_meta`,
 *   `post_meta` and `callback`, one exporter and eraser each (`xtfw-{slug}-{id}`, named "{Plugin}: {label}"),
 *   paged by WordPress (exporters: 100 items a page; erasers: 500 rows a pass until done).
 * - Policy text: the schema's `privacy.policy` (text or callable) per plugin, plus one framework section
 *   when a plugin records events, tracks emails or sends emails with unsubscribe links.
 */
class Privacy {

	/**
	 * Items per exporter page.
	 */
	const PAGE = 100;

	/**
	 * Rows per eraser pass.
	 */
	const ERASE_BATCH = 500;

	/**
	 * Shared instance.
	 *
	 * @var self|null
	 */
	protected static $instance;

	/**
	 * Database (wpdb or a stand-in).
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Services by slug, or a callable returning them (default: Framework::services()).
	 *
	 * @var callable|null
	 */
	protected $services;

	/**
	 * Constructor.
	 *
	 * @param object|null   $db       Database (default: global $wpdb).
	 * @param callable|null $services Returns Services by slug.
	 */
	public function __construct( $db = null, $services = null ) {
		$this->db       = $db;
		$this->services = is_callable( $services ) ? $services : null;
	}

	/**
	 * Shared instance.
	 *
	 * @return self
	 */
	public static function instance() {

		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Replace the shared instance (tests), or forget it with null.
	 *
	 * @param self|null $instance Instance.
	 * @return void
	 */
	public static function set_instance( $instance ) {
		self::$instance = $instance instanceof self ? $instance : null;
	}

	/**
	 * Add the hooks (Framework::boot()). The callbacks only run on the privacy screens and their requests.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'filter_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'filter_erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'add_policy_content' ), 20 );
	}

	/**
	 * `wp_privacy_personal_data_exporters`.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public static function filter_exporters( $exporters ) {
		return self::instance()->exporters( is_array( $exporters ) ? $exporters : array() );
	}

	/**
	 * `wp_privacy_personal_data_erasers`.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public static function filter_erasers( $erasers ) {
		return self::instance()->erasers( is_array( $erasers ) ? $erasers : array() );
	}

	/**
	 * `admin_init`: privacy policy texts.
	 *
	 * @return void
	 */
	public static function add_policy_content() {
		self::instance()->policy();
	}

	// ----- Sources. -----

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
	 * Loaded Framework 3 plugins.
	 *
	 * @return array<string,Services>
	 */
	protected function all_services() {
		$services = $this->services ? call_user_func( $this->services ) : Framework::services();
		return is_array( $services ) ? $services : array();
	}

	/**
	 * Plugin data declarations: `{ slug: { id: declaration } }`.
	 *
	 * @param string|null $type Only this type.
	 * @return array
	 */
	protected function declarations( $type = null ) {

		$out = array();

		foreach ( $this->all_services() as $slug => $services ) {
			foreach ( $services->schema()->privacy()['data'] as $id => $item ) {
				if ( null === $type || $type === $item['type'] ) {
					$out[ $slug ][ $id ] = $item;
				}
			}
		}

		return $out;
	}

	/**
	 * The account of an address.
	 *
	 * @param string $email Address.
	 * @return \WP_User|null
	 */
	protected static function user( $email ) {
		$user = is_string( $email ) && '' !== $email ? get_user_by( 'email', $email ) : false;
		return $user && ! empty( $user->ID ) ? $user : null;
	}

	/**
	 * Display name of a plugin.
	 *
	 * @param string $slug Plugin slug.
	 * @return string
	 */
	protected function plugin_name( $slug ) {
		$services = $this->all_services();
		return isset( $services[ $slug ] ) ? $services[ $slug ]->plugin()->name() : (string) $slug;
	}

	// ----- Registration. -----

	/**
	 * Add the exporters.
	 *
	 * @param array $exporters Exporters.
	 * @return array
	 */
	public function exporters( array $exporters ) {

		if ( ! $this->all_services() ) {
			return $exporters;
		}

		$exporters['xtfw-events'] = array(
			'exporter_friendly_name' => __( 'XT plugins: activity', 'xt-framework' ),
			'callback'               => array( $this, 'export_events' ),
		);

		$exporters['xtfw-email-preferences'] = array(
			'exporter_friendly_name' => __( 'XT plugins: email preferences', 'xt-framework' ),
			'callback'               => array( $this, 'export_unsubscribes' ),
		);

		foreach ( $this->declarations() as $slug => $items ) {
			foreach ( $items as $id => $item ) {
				if ( in_array( $item['type'], array( 'events', 'unsubscribes' ), true ) || ( 'callback' === $item['type'] && ! $item['exporter'] ) ) {
					continue;
				}
				$exporters[ 'xtfw-' . $slug . '-' . $id ] = array(
					'exporter_friendly_name' => $this->plugin_name( $slug ) . ': ' . $item['label'],
					'callback'               => function ( $email, $page = 1 ) use ( $slug, $item ) {
						return $this->export( $slug, $item, $email, $page );
					},
				);
			}
		}

		return $exporters;
	}

	/**
	 * Add the erasers.
	 *
	 * @param array $erasers Erasers.
	 * @return array
	 */
	public function erasers( array $erasers ) {

		if ( ! $this->all_services() ) {
			return $erasers;
		}

		$erasers['xtfw-events'] = array(
			'eraser_friendly_name' => __( 'XT plugins: activity', 'xt-framework' ),
			'callback'             => array( $this, 'erase_events' ),
		);

		$erasers['xtfw-email-preferences'] = array(
			'eraser_friendly_name' => __( 'XT plugins: email preferences', 'xt-framework' ),
			'callback'             => array( $this, 'erase_unsubscribes' ),
		);

		foreach ( $this->declarations() as $slug => $items ) {
			foreach ( $items as $id => $item ) {
				if ( in_array( $item['type'], array( 'events', 'unsubscribes' ), true ) || ( 'callback' === $item['type'] && ! $item['eraser'] ) ) {
					continue;
				}
				$erasers[ 'xtfw-' . $slug . '-' . $id ] = array(
					'eraser_friendly_name' => $this->plugin_name( $slug ) . ': ' . $item['label'],
					'callback'             => function ( $email, $page = 1 ) use ( $slug, $item ) {
						return $this->erase( $slug, $item, $email, $page );
					},
				);
			}
		}

		return $erasers;
	}

	// ----- Shapes. -----

	/**
	 * Exporter result.
	 *
	 * @param array $data Items.
	 * @param bool  $done Done.
	 * @return array{data:array,done:bool}
	 */
	protected static function exported( array $data, $done ) {
		return array(
			'data' => array_values( $data ),
			'done' => (bool) $done,
		);
	}

	/**
	 * Eraser result.
	 *
	 * @param bool     $removed  Something was removed or anonymized.
	 * @param bool     $retained Something was kept.
	 * @param string[] $messages Messages.
	 * @param bool     $done     Done.
	 * @return array{items_removed:bool,items_retained:bool,messages:string[],done:bool}
	 */
	protected static function erased( $removed, $retained, array $messages, $done ) {
		return array(
			'items_removed'  => (bool) $removed,
			'items_retained' => (bool) $retained,
			'messages'       => array_values( array_map( 'strval', $messages ) ),
			'done'           => (bool) $done,
		);
	}

	/**
	 * A value as export text: price snapshots formatted, lists and objects as JSON.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function printable( $value ) {

		if ( is_array( $value ) && null !== Prices::normalize_snapshot( $value ) ) {
			$snapshot = Prices::normalize_snapshot( $value );
			$text     = Prices::instance()->format( $snapshot['amount'], $snapshot['currency'], array( 'format' => 'text' ) );
			return $snapshot['at'] ? $text . ' (' . gmdate( 'Y-m-d H:i', $snapshot['at'] ) . ' UTC)' : $text;
		}

		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}

		if ( is_scalar( $value ) || null === $value ) {
			return (string) $value;
		}

		return (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	// ----- Events (framework). -----

	/**
	 * Is the events table there.
	 *
	 * @return bool
	 */
	protected function has_events_table() {
		return '' !== (string) get_option( ( new Events_Table() )->version_option(), '' );
	}

	/**
	 * Events table name.
	 *
	 * @return string
	 */
	protected function events_table() {
		return ( new Events_Table( $this->db() ) )->table_name();
	}

	/**
	 * Export the person's rows of the events table (by account; the table holds no addresses).
	 *
	 * @param string $email Address.
	 * @param int    $page  Page (1-based).
	 * @return array
	 */
	public function export_events( $email, $page = 1 ) {

		$user = self::user( $email );

		if ( ! $user || ! $this->has_events_table() ) {
			return self::exported( array(), true );
		}

		$page = max( 1, (int) $page );
		$db   = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from code; personal data export.
		$rows = $db->get_results( $db->prepare( 'SELECT id, plugin, event, object_id, value, created FROM `' . $this->events_table() . '` WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', array( (int) $user->ID, self::PAGE, ( $page - 1 ) * self::PAGE ) ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();
		$all  = $this->all_services();
		$data = array();

		foreach ( $rows as $row ) {

			$slug   = (string) $row['plugin'];
			$event  = (string) $row['event'];
			$label  = $event;
			$events = isset( $all[ $slug ] ) ? $all[ $slug ]->schema()->events() : array();

			if ( isset( $events[ $event ]['label'] ) ) {
				$label = (string) $events[ $event ]['label'];
			}

			$item = array(
				array(
					'name'  => __( 'Plugin', 'xt-framework' ),
					'value' => $this->plugin_name( $slug ),
				),
				array(
					'name'  => __( 'Activity', 'xt-framework' ),
					'value' => $label,
				),
			);

			if ( (int) $row['object_id'] > 0 ) {
				$title  = function_exists( 'get_the_title' ) ? (string) get_the_title( (int) $row['object_id'] ) : '';
				$item[] = array(
					'name'  => __( 'Item', 'xt-framework' ),
					'value' => '' !== $title ? $title . ' (#' . (int) $row['object_id'] . ')' : '#' . (int) $row['object_id'],
				);
			}

			if ( 0.0 !== (float) $row['value'] ) {
				$item[] = array(
					'name'  => __( 'Value', 'xt-framework' ),
					'value' => (string) (float) $row['value'],
				);
			}

			$item[] = array(
				'name'  => __( 'Date (UTC)', 'xt-framework' ),
				'value' => (string) $row['created'],
			);

			$data[] = array(
				'group_id'          => 'xtfw-activity',
				'group_label'       => __( 'Activity in XT plugins', 'xt-framework' ),
				'group_description' => __( 'What you did with XT plugin features while signed in (for example saving a product), used for store reports.', 'xt-framework' ),
				'item_id'           => 'xtfw-event-' . (int) $row['id'],
				'data'              => $item,
			);
		}

		return self::exported( $data, count( $rows ) < self::PAGE );
	}

	/**
	 * Erase mode of a plugin's events / unsubscribes (its declaration, else the default).
	 *
	 * @param string $slug    Plugin slug.
	 * @param string $type    events|unsubscribes.
	 * @param string $fallback Default mode.
	 * @return string
	 */
	protected function mode( $slug, $type, $fallback ) {

		$declared = $this->declarations( $type );

		return isset( $declared[ $slug ] ) ? (string) current( $declared[ $slug ] )['erase'] : $fallback;
	}

	/**
	 * Erase the person's events: per plugin, anonymize (user id cleared, the default), delete or retain.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function erase_events( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Eraser signature.

		$user = self::user( $email );

		if ( ! $user || ! $this->has_events_table() ) {
			return self::erased( false, false, array(), true );
		}

		$db    = $this->db();
		$table = $this->events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from code.
		$plugins = $db->get_results( $db->prepare( 'SELECT plugin, COUNT(*) AS n FROM `' . $table . '` WHERE user_id = %d GROUP BY plugin', array( (int) $user->ID ) ), ARRAY_A );

		$removed  = false;
		$retained = false;
		$messages = array();

		foreach ( is_array( $plugins ) ? $plugins : array() as $row ) {

			$slug = (string) $row['plugin'];
			$mode = $this->mode( $slug, 'events', 'anonymize' );

			if ( 'retain' === $mode ) {
				$retained = true;
				/* translators: %s: plugin name. */
				$messages[] = sprintf( __( '%s keeps its activity records of this account.', 'xt-framework' ), $this->plugin_name( $slug ) );
				continue;
			}

			if ( 'delete' === $mode ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from code.
				$done = $db->query( $db->prepare( 'DELETE FROM `' . $table . '` WHERE user_id = %d AND plugin = %s', array( (int) $user->ID, $slug ) ) );
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from code.
				$done = $db->query( $db->prepare( 'UPDATE `' . $table . '` SET user_id = 0 WHERE user_id = %d AND plugin = %s', array( (int) $user->ID, $slug ) ) );
			}

			$removed = $removed || false !== $done;
		}

		return self::erased( $removed, $retained, $messages, true );
	}

	// ----- Unsubscribes (framework). -----

	/**
	 * Plugins with an unsubscribe record of the address: `{ slug: time }`.
	 *
	 * @param string $email Address.
	 * @return array<string,int>
	 */
	protected function unsubscribes( $email ) {

		$out  = array();
		$hash = Unsubscribe::address_hash( $email );

		foreach ( array_keys( $this->all_services() ) as $slug ) {
			$list = Unsubscribe::suppressed( $slug );
			if ( isset( $list[ $hash ] ) ) {
				$out[ $slug ] = (int) $list[ $hash ];
			}
		}

		return $out;
	}

	/**
	 * Export unsubscribe records (stored as a hash of the address, so found by address only).
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function export_unsubscribes( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Exporter signature.

		$data = array();

		foreach ( $this->unsubscribes( (string) $email ) as $slug => $time ) {
			$data[] = array(
				'group_id'          => 'xtfw-email-preferences',
				'group_label'       => __( 'Email preferences', 'xt-framework' ),
				'group_description' => __( 'Emails from XT plugins you asked not to receive.', 'xt-framework' ),
				'item_id'           => 'xtfw-unsubscribe-' . $slug,
				'data'              => array(
					array(
						'name'  => __( 'Plugin', 'xt-framework' ),
						'value' => $this->plugin_name( $slug ),
					),
					array(
						'name'  => __( 'Unsubscribed (UTC)', 'xt-framework' ),
						'value' => $time ? gmdate( 'Y-m-d H:i', $time ) : '',
					),
				),
			);
		}

		return self::exported( $data, true );
	}

	/**
	 * Erase unsubscribe records: kept by default (so the address is not emailed again), removed when the
	 * plugin declares `unsubscribes` with `erase => delete` or the filter says so.
	 *
	 * @param string $email Address.
	 * @param int    $page  Page.
	 * @return array
	 */
	public function erase_unsubscribes( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Eraser signature.

		$removed  = false;
		$retained = false;
		$messages = array();
		$hash     = Unsubscribe::address_hash( (string) $email );

		foreach ( array_keys( $this->unsubscribes( (string) $email ) ) as $slug ) {

			/**
			 * Remove an unsubscribe record when personal data is erased. Kept by default: without it the
			 * address could be emailed again.
			 *
			 * @param bool   $erase  Remove it.
			 * @param string $plugin Plugin slug.
			 */
			$erase = (bool) apply_filters( 'xtfw_privacy_erase_unsubscribes', 'delete' === $this->mode( $slug, 'unsubscribes', 'retain' ), $slug );

			if ( ! $erase ) {
				$retained = true;
				/* translators: %s: plugin name. */
				$messages[] = sprintf( __( '%s keeps a one-way hash of this address so it is not emailed again after unsubscribing.', 'xt-framework' ), $this->plugin_name( $slug ) );
				continue;
			}

			$list = Unsubscribe::suppressed( $slug );
			unset( $list[ $hash ] );

			if ( $list ) {
				update_option( Unsubscribe::option( $slug ), $list, false );
			} else {
				delete_option( Unsubscribe::option( $slug ) );
			}

			$removed = true;
		}

		return self::erased( $removed, $retained, $messages, true );
	}

	// ----- Plugin declarations. -----

	/**
	 * Run one declaration's exporter.
	 *
	 * @param string $slug  Plugin slug.
	 * @param array  $item  Declaration.
	 * @param string $email Address.
	 * @param int    $page  Page (1-based).
	 * @return array
	 */
	public function export( $slug, array $item, $email, $page = 1 ) {

		$page = max( 1, (int) $page );
		$user = self::user( $email );

		switch ( $item['type'] ) {
			case 'table':
				return $this->export_table( $slug, $item, (string) $email, $user, $page );
			case 'user_meta':
				return $this->export_user_meta( $slug, $item, $user );
			case 'post_meta':
				return $this->export_post_meta( $slug, $item, (string) $email, $user, $page );
			case 'callback':
				$result = $item['exporter'] ? call_user_func( $item['exporter'], (string) $email, $page, $user ) : null;
				return self::exported( isset( $result['data'] ) && is_array( $result['data'] ) ? $result['data'] : array(), ! isset( $result['done'] ) || $result['done'] );
		}

		return self::exported( array(), true );
	}

	/**
	 * Run one declaration's eraser.
	 *
	 * @param string $slug  Plugin slug.
	 * @param array  $item  Declaration.
	 * @param string $email Address.
	 * @param int    $page  Pass (1-based).
	 * @return array
	 */
	public function erase( $slug, array $item, $email, $page = 1 ) {

		$user = self::user( $email );

		switch ( $item['type'] ) {
			case 'table':
				return $this->erase_table( $slug, $item, (string) $email, $user );
			case 'user_meta':
				return $this->erase_user_meta( $slug, $item, $user );
			case 'post_meta':
				return $this->erase_post_meta( $slug, $item, (string) $email, $user );
			case 'callback':
				$result = $item['eraser'] ? call_user_func( $item['eraser'], (string) $email, max( 1, (int) $page ), $user ) : null;
				$result = is_array( $result ) ? $result : array();
				return self::erased( ! empty( $result['items_removed'] ), ! empty( $result['items_retained'] ), isset( $result['messages'] ) ? (array) $result['messages'] : array(), ! isset( $result['done'] ) || $result['done'] );
		}

		return self::erased( false, false, array(), true );
	}

	/**
	 * Full name of a declared table.
	 *
	 * @param array $item Declaration.
	 * @return string
	 */
	protected function table_name( array $item ) {

		$table = (string) $item['table'];

		if ( is_subclass_of( $table, Table::class ) ) {
			$object = new $table( $this->db() );
			return $object->table_name();
		}

		return $this->db()->prefix . $table;
	}

	/**
	 * WHERE clause and arguments matching the person in a declared table, or null.
	 *
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @return array{0:string,1:array}|null
	 */
	protected static function table_where( array $item, $email, $user ) {

		$parts = array();
		$args  = array();

		if ( '' !== $item['user_column'] && $user ) {
			$parts[] = '`' . $item['user_column'] . '` = %d';
			$args[]  = (int) $user->ID;
		}

		if ( '' !== $item['email_column'] && '' !== $email ) {
			$parts[] = '`' . $item['email_column'] . '` = %s';
			$args[]  = $email;
		}

		return $parts ? array( '(' . implode( ' OR ', $parts ) . ')', $args ) : null;
	}

	/**
	 * Group of a plugin declaration.
	 *
	 * @param string $slug Plugin slug.
	 * @param array  $item Declaration.
	 * @return array{group_id:string,group_label:string}
	 */
	protected function group( $slug, array $item ) {
		return array(
			'group_id'    => 'xtfw-' . $slug . '-' . $item['id'],
			'group_label' => $this->plugin_name( $slug ) . ': ' . $item['label'],
		);
	}

	/**
	 * Export rows of a declared table.
	 *
	 * @param string        $slug  Plugin slug.
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @param int           $page  Page.
	 * @return array
	 */
	protected function export_table( $slug, array $item, $email, $user, $page ) {

		$where = self::table_where( $item, $email, $user );

		if ( null === $where ) {
			return self::exported( array(), true );
		}

		$db   = $this->db();
		$args = array_merge( $where[1], array( self::PAGE, ( $page - 1 ) * self::PAGE ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names checked by the schema.
		$rows  = $db->get_results( $db->prepare( 'SELECT * FROM `' . $this->table_name( $item ) . '` WHERE ' . $where[0] . ' ORDER BY `' . $item['id_column'] . '` ASC LIMIT %d OFFSET %d', $args ), ARRAY_A );
		$rows  = is_array( $rows ) ? $rows : array();
		$group = $this->group( $slug, $item );
		$data  = array();

		foreach ( $rows as $n => $row ) {
			$fields = array();
			$labels = $item['columns'] ? $item['columns'] : array_combine( array_keys( $row ), array_keys( $row ) );
			foreach ( $labels as $column => $label ) {
				if ( array_key_exists( $column, $row ) ) {
					$value    = $row[ $column ];
					$decoded  = is_string( $value ) && '' !== $value && ( '{' === $value[0] || '[' === $value[0] ) ? json_decode( $value, true ) : null;
					$fields[] = array(
						'name'  => (string) $label,
						'value' => self::printable( is_array( $decoded ) ? $decoded : $value ),
					);
				}
			}
			$data[] = array_merge(
				$group,
				array(
					'item_id' => $group['group_id'] . '-' . ( isset( $row[ $item['id_column'] ] ) ? $row[ $item['id_column'] ] : ( ( $page - 1 ) * self::PAGE + $n ) ),
					'data'    => $fields,
				)
			);
		}

		return self::exported( $data, count( $rows ) < self::PAGE );
	}

	/**
	 * Erase rows of a declared table: delete (in passes of ERASE_BATCH), anonymize or retain.
	 *
	 * @param string        $slug  Plugin slug.
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @return array
	 */
	protected function erase_table( $slug, array $item, $email, $user ) {

		$where = self::table_where( $item, $email, $user );

		if ( null === $where ) {
			return self::erased( false, false, array(), true );
		}

		$db    = $this->db();
		$table = $this->table_name( $item );

		if ( 'retain' === $item['erase'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Checked names.
			$count = (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM `' . $table . '` WHERE ' . $where[0], $where[1] ) );
			/* translators: 1: plugin and data label. */
			return self::erased( false, $count > 0, $count > 0 ? array( sprintf( __( '%s is kept.', 'xt-framework' ), $this->plugin_name( $slug ) . ': ' . $item['label'] ) ) : array(), true );
		}

		if ( 'anonymize' === $item['erase'] ) {

			$set  = array();
			$args = array();

			foreach ( $item['anonymize'] as $column => $value ) {
				$set[]  = '`' . $column . '` = %s';
				$args[] = null === $value ? '' : (string) $value;
			}
			if ( '' !== $item['user_column'] && ! isset( $item['anonymize'][ $item['user_column'] ] ) ) {
				$set[]  = '`' . $item['user_column'] . '` = %d';
				$args[] = 0;
			}
			if ( '' !== $item['email_column'] && ! isset( $item['anonymize'][ $item['email_column'] ] ) ) {
				$set[]  = '`' . $item['email_column'] . '` = %s';
				$args[] = function_exists( 'wp_privacy_anonymize_data' ) ? wp_privacy_anonymize_data( 'email', $email ) : 'deleted@site.invalid';
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Checked names.
			$changed = $db->query( $db->prepare( 'UPDATE `' . $table . '` SET ' . implode( ', ', $set ) . ' WHERE ' . $where[0], array_merge( $args, $where[1] ) ) );

			return self::erased( is_numeric( $changed ) && $changed > 0, false, array(), true );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Checked names.
		$deleted = $db->query( $db->prepare( 'DELETE FROM `' . $table . '` WHERE ' . $where[0] . ' LIMIT %d', array_merge( $where[1], array( self::ERASE_BATCH ) ) ) );
		$deleted = is_numeric( $deleted ) ? (int) $deleted : 0;

		return self::erased( $deleted > 0, false, array(), $deleted < self::ERASE_BATCH );
	}

	/**
	 * Export declared user meta.
	 *
	 * @param string        $slug Plugin slug.
	 * @param array         $item Declaration.
	 * @param \WP_User|null $user Account.
	 * @return array
	 */
	protected function export_user_meta( $slug, array $item, $user ) {

		if ( ! $user ) {
			return self::exported( array(), true );
		}

		$group = $this->group( $slug, $item );
		$data  = array();

		foreach ( $item['keys'] as $key ) {
			foreach ( (array) get_user_meta( (int) $user->ID, $key, false ) as $n => $value ) {
				$data[] = array_merge(
					$group,
					array(
						'item_id' => $group['group_id'] . '-' . $key . '-' . $n,
						'data'    => self::meta_fields( $item, $key, $value ),
					)
				);
			}
		}

		return self::exported( $data, true );
	}

	/**
	 * Name/value pairs of one meta value: a map (such as `{ product_id: snapshot }`) is one row per entry.
	 *
	 * @param array  $item  Declaration.
	 * @param string $key   Meta key.
	 * @param mixed  $value Value.
	 * @return array[]
	 */
	protected static function meta_fields( array $item, $key, $value ) {

		$value = function_exists( 'maybe_unserialize' ) ? maybe_unserialize( $value ) : $value;

		if ( is_array( $value ) && $value && null === Prices::normalize_snapshot( $value ) ) {
			$out = array();
			foreach ( $value as $sub => $sub_value ) {
				$out[] = array(
					'name'  => $item['label'] . ' (' . $sub . ')',
					'value' => self::printable( $sub_value ),
				);
			}
			return $out;
		}

		return array(
			array(
				'name'  => count( $item['keys'] ) > 1 ? $item['label'] . ' (' . $key . ')' : $item['label'],
				'value' => self::printable( $value ),
			),
		);
	}

	/**
	 * Erase declared user meta.
	 *
	 * @param string        $slug Plugin slug.
	 * @param array         $item Declaration.
	 * @param \WP_User|null $user Account.
	 * @return array
	 */
	protected function erase_user_meta( $slug, array $item, $user ) {

		if ( ! $user ) {
			return self::erased( false, false, array(), true );
		}

		$removed  = false;
		$retained = false;

		foreach ( $item['keys'] as $key ) {
			$values = get_user_meta( (int) $user->ID, $key, false );
			if ( ! $values ) {
				continue;
			}
			if ( 'retain' === $item['erase'] ) {
				$retained = true;
				continue;
			}
			$removed = delete_user_meta( (int) $user->ID, $key ) || $removed;
		}

		/* translators: %s: plugin and data label. */
		return self::erased( $removed, $retained, $retained ? array( sprintf( __( '%s is kept.', 'xt-framework' ), $this->plugin_name( $slug ) . ': ' . $item['label'] ) ) : array(), true );
	}

	/**
	 * SQL matching the person's declared post meta.
	 *
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @return array{0:string,1:array}|null FROM … WHERE … and its arguments.
	 */
	protected function post_meta_sql( array $item, $email, $user ) {

		$db   = $this->db();
		$args = $item['keys'];
		$sql  = 'FROM `' . $db->postmeta . '` pm INNER JOIN `' . $db->posts . '` p ON p.ID = pm.post_id WHERE pm.meta_key IN (' . implode( ', ', array_fill( 0, count( $item['keys'] ), '%s' ) ) . ')';

		if ( 'value' === $item['match'] ) {
			$values = array( (string) $email );
			if ( $user ) {
				$values[] = (string) $user->ID;
			}
			$sql .= ' AND pm.meta_value IN (' . implode( ', ', array_fill( 0, count( $values ), '%s' ) ) . ')';
			$args = array_merge( $args, $values );
		} elseif ( $user ) {
			$sql   .= ' AND p.post_author = %d';
			$args[] = (int) $user->ID;
		} else {
			return null;
		}

		if ( $item['post_type'] ) {
			$sql .= ' AND p.post_type IN (' . implode( ', ', array_fill( 0, count( $item['post_type'] ), '%s' ) ) . ')';
			$args = array_merge( $args, $item['post_type'] );
		}

		return array( $sql, $args );
	}

	/**
	 * Export declared post meta (one item per post).
	 *
	 * @param string        $slug  Plugin slug.
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @param int           $page  Page.
	 * @return array
	 */
	protected function export_post_meta( $slug, array $item, $email, $user, $page ) {

		$query = $this->post_meta_sql( $item, $email, $user );

		if ( null === $query ) {
			return self::exported( array(), true );
		}

		$db = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from checked names.
		$rows  = $db->get_results( $db->prepare( 'SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value, p.post_title ' . $query[0] . ' ORDER BY pm.meta_id ASC LIMIT %d OFFSET %d', array_merge( $query[1], array( self::PAGE, ( $page - 1 ) * self::PAGE ) ) ), ARRAY_A );
		$rows  = is_array( $rows ) ? $rows : array();
		$group = $this->group( $slug, $item );
		$data  = array();

		foreach ( $rows as $row ) {
			$data[] = array_merge(
				$group,
				array(
					'item_id' => $group['group_id'] . '-' . (int) $row['meta_id'],
					'data'    => array_merge(
						array(
							array(
								'name'  => __( 'Item', 'xt-framework' ),
								'value' => '' !== (string) $row['post_title'] ? $row['post_title'] . ' (#' . (int) $row['post_id'] . ')' : '#' . (int) $row['post_id'],
							),
						),
						self::meta_fields( $item, (string) $row['meta_key'], $row['meta_value'] )
					),
				)
			);
		}

		return self::exported( $data, count( $rows ) < self::PAGE );
	}

	/**
	 * Erase declared post meta (delete_post_meta(), in passes of ERASE_BATCH), or retain it.
	 *
	 * @param string        $slug  Plugin slug.
	 * @param array         $item  Declaration.
	 * @param string        $email Address.
	 * @param \WP_User|null $user  Account.
	 * @return array
	 */
	protected function erase_post_meta( $slug, array $item, $email, $user ) {

		$query = $this->post_meta_sql( $item, $email, $user );

		if ( null === $query ) {
			return self::erased( false, false, array(), true );
		}

		$db = $this->db();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Built from checked names.
		$rows = $db->get_results( $db->prepare( 'SELECT pm.post_id, pm.meta_key, pm.meta_value ' . $query[0] . ' ORDER BY pm.meta_id ASC LIMIT %d', array_merge( $query[1], array( self::ERASE_BATCH ) ) ), ARRAY_A );
		$rows = is_array( $rows ) ? $rows : array();

		if ( 'retain' === $item['erase'] ) {
			/* translators: %s: plugin and data label. */
			return self::erased( false, (bool) $rows, $rows ? array( sprintf( __( '%s is kept.', 'xt-framework' ), $this->plugin_name( $slug ) . ': ' . $item['label'] ) ) : array(), true );
		}

		$removed = false;

		foreach ( $rows as $row ) {
			// A value match removes only that value; an author match removes the key.
			$removed = ( 'value' === $item['match'] ? delete_post_meta( (int) $row['post_id'], (string) $row['meta_key'], $row['meta_value'] ) : delete_post_meta( (int) $row['post_id'], (string) $row['meta_key'] ) ) || $removed;
		}

		return self::erased( $removed, false, array(), count( $rows ) < self::ERASE_BATCH );
	}

	// ----- Policy text. -----

	/**
	 * Add the policy texts (admin_init, Settings → Privacy → Policy guide).
	 *
	 * @return string[] Texts added, by name.
	 */
	public function policy() {

		$added = array();

		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return $added;
		}

		foreach ( $this->all_services() as $services ) {

			$policy = $services->schema()->privacy()['policy'];
			$text   = is_callable( $policy ) && ! is_string( $policy ) ? call_user_func( $policy, $services ) : $policy;

			if ( is_string( $text ) && '' !== trim( $text ) ) {
				$name           = $services->plugin()->name();
				$added[ $name ] = wp_kses_post( false === strpos( $text, '<p' ) && function_exists( 'wpautop' ) ? wpautop( $text ) : $text );
				wp_add_privacy_policy_content( $name, $added[ $name ] );
			}
		}

		$framework = $this->framework_policy();

		if ( '' !== $framework ) {
			$name           = __( 'XT plugins', 'xt-framework' );
			$added[ $name ] = $framework;
			wp_add_privacy_policy_content( $name, $framework );
		}

		return $added;
	}

	/**
	 * Suggested text for what the framework itself stores, only for what the site's XT plugins use.
	 *
	 * @return string HTML, '' when nothing applies.
	 */
	public function framework_policy() {

		$events    = false;
		$tracking  = false;
		$emails    = false;
		$retention = 0;

		foreach ( $this->all_services() as $services ) {
			$schema = $services->schema();
			if ( $schema->events() ) {
				$events    = true;
				$retention = max( $retention, (int) $schema->analytics()['retention_days'] );
			}
			foreach ( $schema->emails() as $email ) {
				$emails   = true;
				$tracking = $tracking || ! empty( $email['tracking'] );
			}
		}

		$paragraphs = array();

		if ( $events ) {
			/* translators: %d: days. */
			$paragraphs[] = sprintf( __( 'Some features of this store (for example wishlists) count how shoppers use them, to show the store owner which products are popular. This uses a first-party cookie, xtfw_sid, holding a random identifier for up to one year. No IP address or browser details are stored. When you are signed in, the activity is linked to your account. Detailed activity is kept for %d days, after which only daily totals remain. You can ask for this data to be exported or erased.', 'xt-framework' ), max( 1, $retention ) );
		}

		if ( $tracking ) {
			$paragraphs[] = __( 'Some emails from this store contain a small image and links that record when the email is opened or a link is clicked, to measure which emails are useful. The record does not contain your email address.', 'xt-framework' );
		}

		if ( $emails ) {
			$paragraphs[] = __( 'When you unsubscribe from an email, a one-way hash of your email address is kept so that you are not emailed again. The address itself is not stored.', 'xt-framework' );
		}

		if ( ! $paragraphs ) {
			return '';
		}

		return '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>';
	}
}
