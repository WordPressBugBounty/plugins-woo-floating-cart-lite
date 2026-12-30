<?php
/**
 * Versioned database table.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Db;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for framework and plugin tables: a subclass gives its name, CREATE TABLE SQL and a
 * version; install() runs dbDelta when the stored version differs (option
 * `xtfw_table_{name}_version`, per site on multisite), drop() removes the table on uninstall.
 *
 * The version is stored only once the table is really there with every column of its SQL. When the
 * database refused it, nothing is stored and it is tried again after RETRY seconds; a table that went
 * missing later is noticed in wp-admin within a day and made again.
 */
abstract class Table {

	/**
	 * Network option listing each site's XT tables (multisite): `blog id => [ full table names ]`, so
	 * deleting a site drops them even though that site's plugins aren't loaded then.
	 */
	const REGISTRY = 'xtfw_tables';

	/**
	 * Seconds before a table the database refused is tried again.
	 */
	const RETRY = 300;

	/**
	 * Database (wpdb or a stand-in with prefix, query(), get_charset_collate()).
	 *
	 * @var object|null
	 */
	protected $db;

	/**
	 * Constructor.
	 *
	 * @param object|null $db Database (default: global $wpdb).
	 */
	public function __construct( $db = null ) {
		$this->db = $db;
	}

	/**
	 * Name without the site prefix, e.g. `xtfw_events`.
	 *
	 * @return string
	 */
	abstract public function name();

	/**
	 * CREATE TABLE statement in dbDelta format (two spaces after PRIMARY KEY, one key per line).
	 *
	 * @return string
	 */
	abstract public function schema();

	/**
	 * Schema version; bump it to run dbDelta again.
	 *
	 * @return string
	 */
	abstract public function version();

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
	 * Full table name with the site prefix.
	 *
	 * @return string
	 */
	public function table_name() {
		return $this->db()->prefix . $this->name();
	}

	/**
	 * Charset and collation clause.
	 *
	 * @return string
	 */
	protected function charset_collate() {
		$db = $this->db();
		return method_exists( $db, 'get_charset_collate' ) ? (string) $db->get_charset_collate() : '';
	}

	/**
	 * Option holding the installed version.
	 *
	 * @return string
	 */
	public function version_option() {
		return 'xtfw_table_' . $this->name() . '_version';
	}

	/**
	 * Installed version ('' when not installed).
	 *
	 * @return string
	 */
	public function installed_version() {
		return (string) get_option( $this->version_option(), '' );
	}

	/**
	 * Transient set while a refused table waits for its next try; holds the database's message.
	 *
	 * @return string
	 */
	protected function retry_key() {
		return 'xtfw_table_' . $this->name() . '_retry';
	}

	/**
	 * The database's message when the last try to create or upgrade the table failed ('' = no failure).
	 *
	 * @return string
	 */
	public function last_failure() {
		return (string) get_transient( $this->retry_key() );
	}

	/**
	 * Never created, and the last try failed: skip queries on it. Costs nothing on a healthy site,
	 * where the version is stored.
	 *
	 * @return bool
	 */
	public function unavailable() {
		return '' === $this->installed_version() && '' !== $this->last_failure();
	}

	/**
	 * Column names in the CREATE TABLE statement (one column or key per line, like dbDelta).
	 *
	 * @return string[]
	 */
	protected function declared_columns() {

		if ( ! preg_match( '/\((.*)\)/s', $this->schema(), $body ) ) {
			return array();
		}

		$columns = array();

		foreach ( explode( "\n", $body[1] ) as $line ) {
			$word = strtolower( trim( (string) strtok( trim( $line ), " \t(" ), '`,' ) );
			if ( '' !== $word && ! in_array( $word, array( 'primary', 'key', 'unique', 'index', 'fulltext', 'spatial', 'constraint', 'foreign', 'check' ), true ) ) {
				$columns[] = $word;
			}
		}

		return $columns;
	}

	/**
	 * Is the table in the database with every column of its CREATE TABLE statement.
	 *
	 * @return bool
	 */
	public function is_complete() {

		$db     = $this->db();
		$before = $db->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Checks the table right after dbDelta(), and once a day in wp-admin.
		$found = $db->get_col( $db->prepare( 'DESCRIBE %i', $this->table_name() ) );
		$db->suppress_errors( $before );

		return is_array( $found ) && $found && ! array_diff( $this->declared_columns(), array_map( 'strtolower', $found ) );
	}

	/**
	 * Is it time to look whether an installed table is still there (wp-admin, cron and WP-CLI, once a day).
	 *
	 * @return bool
	 */
	protected function check_due() {

		if ( ! is_admin() && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}

		$key = 'xtfw_table_' . $this->name() . '_seen';

		if ( get_transient( $key ) ) {
			return false;
		}

		set_transient( $key, 1, DAY_IN_SECONDS );

		return true;
	}

	/**
	 * Does the table need dbDelta: its stored version differs, or it is marked installed but isn't there.
	 *
	 * @return bool
	 */
	public function needs_install() {

		if ( $this->installed_version() !== (string) $this->version() ) {
			return true;
		}

		if ( $this->check_due() && ! $this->is_complete() ) {
			delete_option( $this->version_option() );
			return true;
		}

		return false;
	}

	/**
	 * Create or upgrade the table when it needs it. The version is stored only when the table is
	 * complete afterwards; otherwise the next try comes after RETRY seconds.
	 *
	 * @return bool True when the table was created or upgraded.
	 */
	public function install() {

		if ( ! $this->needs_install() ) {
			$this->remember();
			return false;
		}

		if ( '' !== $this->last_failure() ) {
			return false;
		}

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$db = $this->db();

		// A refusal is reported by the plugin's status check and Site Health, not printed on the page.
		$before = $db->suppress_errors( true );
		dbDelta( $this->schema() );
		$error = (string) $db->last_error;
		$db->suppress_errors( $before );

		if ( ! $this->is_complete() ) {
			set_transient( $this->retry_key(), '' !== $error ? $error : 'unknown', self::RETRY );
			return false;
		}

		delete_transient( $this->retry_key() );
		update_option( $this->version_option(), (string) $this->version(), true );

		$this->remember();

		return true;
	}

	/**
	 * Record this site's table in the network registry (multisite; written only when missing).
	 *
	 * @return void
	 */
	protected function remember() {

		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() ) {
			return;
		}

		$blog = (int) get_current_blog_id();
		$name = $this->table_name();
		$all  = get_site_option( self::REGISTRY, array() );
		$all  = is_array( $all ) ? $all : array();

		if ( isset( $all[ $blog ] ) && in_array( $name, (array) $all[ $blog ], true ) ) {
			return;
		}

		$all[ $blog ]   = isset( $all[ $blog ] ) ? (array) $all[ $blog ] : array();
		$all[ $blog ][] = $name;

		update_site_option( self::REGISTRY, $all );
	}

	/**
	 * Register the multisite cleanup.
	 *
	 * @return void
	 */
	public static function hooks() {
		add_filter( 'wpmu_drop_tables', array( __CLASS__, 'site_tables' ), 10, 2 );
		// Sites are usually deleted from the main site or WP-CLI, where no XT plugin (so no framework)
		// may be loaded; the next admin request anywhere on the network cleans up after them.
		add_action( 'admin_init', array( __CLASS__, 'sweep' ) );
	}

	/**
	 * Drop the XT tables of sites that no longer exist (multisite, at most every 12 hours): tables named
	 * `{base prefix}{site id}_xt*` and registry entries whose site id isn't a site any more. Existing sites
	 * (archived and spam ones too) and the main site are never touched.
	 *
	 * @param bool $force Skip the 12-hour throttle (tests, WP-CLI).
	 * @return string[] Dropped tables.
	 */
	public static function sweep( $force = false ) {

		global $wpdb;

		if ( ! function_exists( 'is_multisite' ) || ! is_multisite() || ! function_exists( 'get_site' ) || ! is_object( $wpdb ) || empty( $wpdb->base_prefix ) ) {
			return array();
		}

		if ( ! $force ) {
			if ( get_site_transient( 'xtfw_table_sweep' ) ) {
				return array();
			}
			set_site_transient( 'xtfw_table_sweep', 1, 12 * HOUR_IN_SECONDS );
		}

		$base    = (string) $wpdb->base_prefix;
		$main    = function_exists( 'get_main_site_id' ) ? (int) get_main_site_id() : 1;
		$all     = get_site_option( self::REGISTRY, array() );
		$all     = is_array( $all ) ? $all : array();
		$orphans = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing tables for the cleanup.
		$listed = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $base ) . '%' ) );

		foreach ( is_array( $listed ) ? $listed : array() as $name ) {
			if ( preg_match( '/^' . preg_quote( $base, '/' ) . '(\d+)_xt[a-z0-9]*_[A-Za-z0-9_]+$/', (string) $name, $m ) ) {
				$orphans[ (int) $m[1] ][] = (string) $name;
			}
		}

		foreach ( $all as $blog_id => $names ) {
			foreach ( (array) $names as $name ) {
				$orphans[ (int) $blog_id ][] = (string) $name;
			}
		}

		$dropped = array();

		foreach ( $orphans as $blog_id => $names ) {
			if ( $blog_id < 1 || $blog_id === $main || get_site( $blog_id ) ) {
				continue;
			}
			$prefix = $base . $blog_id . '_';
			foreach ( array_unique( $names ) as $name ) {
				if ( 0 === strpos( $name, $prefix ) && preg_match( '/^[A-Za-z0-9_]+$/', $name ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Drops a table of a site that no longer exists (name checked above).
					$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $name ) );
					$dropped[] = $name;
				}
			}
			unset( $all[ $blog_id ] );
		}

		if ( $dropped || count( $all ) !== count( (array) get_site_option( self::REGISTRY, array() ) ) ) {
			update_site_option( self::REGISTRY, $all );
		}

		return $dropped;
	}

	/**
	 * `wpmu_drop_tables`: add the deleted site's XT tables (recorded ones, plus any framework
	 * `{prefix}xtfw_*` table), only names with that site's own prefix, never for the main site.
	 *
	 * @param string[] $tables  Tables WordPress drops.
	 * @param int      $blog_id Site being deleted.
	 * @return string[]
	 */
	public static function site_tables( $tables, $blog_id ) {

		global $wpdb;

		$tables  = (array) $tables;
		$blog_id = (int) $blog_id;

		if ( $blog_id < 1 || ( function_exists( 'get_main_site_id' ) && get_main_site_id() === $blog_id ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_blog_prefix' ) ) {
			return $tables;
		}

		$prefix = (string) $wpdb->get_blog_prefix( $blog_id );
		$all    = get_site_option( self::REGISTRY, array() );
		$all    = is_array( $all ) ? $all : array();
		$found  = isset( $all[ $blog_id ] ) ? (array) $all[ $blog_id ] : array();

		// Framework tables created before the registry existed.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Listing tables while a site is deleted.
		$listed = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'xtfw_' ) . '%' ) );
		$found  = array_merge( $found, is_array( $listed ) ? $listed : array() );

		foreach ( $found as $name ) {
			$name = (string) $name;
			if ( 0 === strpos( $name, $prefix ) && preg_match( '/^[A-Za-z0-9_]+$/', $name ) && ! in_array( $name, $tables, true ) ) {
				$tables[] = $name;
			}
		}

		if ( isset( $all[ $blog_id ] ) ) {
			unset( $all[ $blog_id ] );
			update_site_option( self::REGISTRY, $all );
		}

		return $tables;
	}

	/**
	 * Drop the table and forget its version (uninstall).
	 *
	 * @return void
	 */
	public function drop() {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name from code.
		$this->db()->query( 'DROP TABLE IF EXISTS `' . $this->table_name() . '`' );
		delete_option( $this->version_option() );
		delete_transient( $this->retry_key() );
		delete_transient( 'xtfw_table_' . $this->name() . '_seen' );
	}
}
