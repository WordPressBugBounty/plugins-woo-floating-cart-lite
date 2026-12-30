<?php
/**
 * Setup checks for the admin app.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

use XTFW\Events\Days_Table;
use XTFW\Events\Events_Table;
use XTFW\Preview\Url_Resolver;
use XTFW\Settings\Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks shown on the plugin's Status screen: WooCommerce, preview pages, theme type, page
 * caching and template overrides.
 */
class Status {

	/**
	 * Known page cache plugins (plugin file => name).
	 */
	const CACHE_PLUGINS = array(
		'wp-rocket/wp-rocket.php'                    => 'WP Rocket',
		'w3-total-cache/w3-total-cache.php'          => 'W3 Total Cache',
		'litespeed-cache/litespeed-cache.php'        => 'LiteSpeed Cache',
		'wp-super-cache/wp-cache.php'                => 'WP Super Cache',
		'wp-fastest-cache/wpFastestCache.php'        => 'WP Fastest Cache',
		'sg-cachepress/sg-cachepress.php'            => 'SiteGround Speed Optimizer',
		'breeze/breeze.php'                          => 'Breeze',
		'cache-enabler/cache-enabler.php'            => 'Cache Enabler',
		'wp-optimize/wp-optimize.php'                => 'WP-Optimize',
		'hummingbird-performance/wp-hummingbird.php' => 'Hummingbird',
		'nitropack/main.php'                         => 'NitroPack',
		'swift-performance-lite/performance.php'     => 'Swift Performance',
	);

	/**
	 * Store.
	 *
	 * @var Store
	 */
	protected $store;

	/**
	 * Constructor.
	 *
	 * @param Store $store Store.
	 */
	public function __construct( Store $store ) {
		$this->store = $store;
	}

	/**
	 * Run every check.
	 *
	 * @return array[] { id, label, status: ok|warn|error, detail, action? }
	 */
	public function checks() {

		$checks = array(
			$this->woocommerce(),
		);

		$checks = array_merge( $checks, $this->preview_pages() );

		$checks[] = $this->theme();
		$checks[] = $this->page_cache();
		$checks[] = $this->template_overrides();
		$checks[] = $this->events_tables();

		$checks = array_values( array_filter( $checks ) );

		/**
		 * Filter the status checks of a Framework 3 plugin.
		 *
		 * @param array  $checks Checks.
		 * @param string $plugin Plugin slug.
		 */
		return (array) apply_filters( 'xtfw_status_checks', $checks, $this->store->schema()->plugin()->slug() );
	}

	/**
	 * One check.
	 *
	 * @param string     $id     Id.
	 * @param string     $label  Label.
	 * @param string     $status ok|warn|error.
	 * @param string     $detail Detail.
	 * @param array|null $action { label, url }.
	 * @return array
	 */
	protected function check( $id, $label, $status, $detail, $action = null ) {

		$check = array(
			'id'     => $id,
			'label'  => $label,
			'status' => $status,
			'detail' => $detail,
		);

		if ( $action ) {
			$check['action'] = $action;
		}

		return $check;
	}

	/**
	 * WooCommerce active and its version.
	 *
	 * @return array|null
	 */
	protected function woocommerce() {

		$needed = $this->store->schema()->plugin()->needs_woocommerce();
		$label  = __( 'WooCommerce', 'xt-framework' );

		if ( defined( 'WC_VERSION' ) ) {
			$old = version_compare( WC_VERSION, '9.0', '<' );
			return $this->check(
				'woocommerce',
				$label,
				$old ? 'warn' : 'ok',
				$old
					/* translators: %s: WooCommerce version. */
					? sprintf( __( 'WooCommerce %s is active. Version 9.0 or newer is recommended.', 'xt-framework' ), WC_VERSION )
					/* translators: %s: WooCommerce version. */
					: sprintf( __( 'WooCommerce %s is active.', 'xt-framework' ), WC_VERSION ),
				$old ? array(
					'label' => __( 'Update plugins', 'xt-framework' ),
					'url'   => admin_url( 'update-core.php' ),
				) : null
			);
		}

		if ( ! $needed ) {
			return null;
		}

		return $this->check(
			'woocommerce',
			$label,
			'error',
			__( 'WooCommerce is not active. This plugin needs it.', 'xt-framework' ),
			array(
				'label' => __( 'Plugins', 'xt-framework' ),
				'url'   => admin_url( 'plugins.php' ),
			)
		);
	}

	/**
	 * The database refused an events table (nothing is shown while all is well).
	 *
	 * @return array|null
	 */
	protected function events_tables() {

		foreach ( array( new Events_Table(), new Days_Table() ) as $table ) {

			$error = $table->last_failure();

			if ( '' !== $error ) {
				return $this->check(
					'events_tables',
					__( 'Database tables', 'xt-framework' ),
					'error',
					/* translators: 1: table name, 2: the database's own error message. */
					sprintf( __( 'The database could not create or update the table %1$s, so activity is not counted. The plugin tries again every few minutes. Your host can check that the database user may create and alter tables. Message: %2$s', 'xt-framework' ), $table->table_name(), $error )
				);
			}
		}

		return null;
	}

	/**
	 * Every preview reference resolves to a page.
	 *
	 * @return array[]
	 */
	protected function preview_pages() {

		$resolver = new Url_Resolver( $this->store );
		$checks   = array();

		foreach ( $this->store->schema()->preview_refs() as $ref ) {

			$url = $resolver->resolve( $ref );

			$checks[] = $this->check(
				'preview_' . sanitize_key( str_replace( ':', '_', $ref ) ),
				/* translators: %s: page reference such as shop, cart or wishlist. */
				sprintf( __( 'Preview page: %s', 'xt-framework' ), $ref ),
				'' === $url ? 'warn' : 'ok',
				'' === $url
					? __( 'This page could not be found, so the live preview opens the home page instead.', 'xt-framework' )
					: $url
			);
		}

		return $checks;
	}

	/**
	 * Block or classic theme.
	 *
	 * @return array
	 */
	protected function theme() {

		$block = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		return $this->check(
			'theme',
			__( 'Theme', 'xt-framework' ),
			'ok',
			$block ? __( 'Block theme detected.', 'xt-framework' ) : __( 'Classic theme detected.', 'xt-framework' )
		);
	}

	/**
	 * Page cache plugins.
	 *
	 * @return array
	 */
	protected function page_cache() {

		$found  = array();
		$active = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( self::CACHE_PLUGINS as $file => $name ) {
			if ( in_array( $file, $active, true ) ) {
				$found[] = $name;
			}
		}

		if ( ! $found && defined( 'WP_CACHE' ) && WP_CACHE ) {
			$found[] = __( 'a page cache (WP_CACHE is on)', 'xt-framework' );
		}

		$label = __( 'Page cache', 'xt-framework' );

		if ( ! $found ) {
			return $this->check( 'page_cache', $label, 'ok', __( 'No page cache detected.', 'xt-framework' ) );
		}

		return $this->check(
			'page_cache',
			$label,
			'warn',
			sprintf(
				/* translators: %s: cache plugin names. */
				__( 'Detected %s. Clear the cache after saving so shoppers see the new settings.', 'xt-framework' ),
				implode( ', ', $found )
			)
		);
	}

	/**
	 * Theme template overrides of this plugin.
	 *
	 * @return array
	 */
	protected function template_overrides() {

		$core  = $this->store->schema()->plugin()->core();
		$path  = $core && method_exists( $core, 'template_path' ) ? trim( (string) $core->template_path(), '/' ) : $this->store->schema()->plugin()->slug();
		$label = __( 'Template overrides', 'xt-framework' );
		$found = array();

		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $dir ) {
			$base = trailingslashit( $dir ) . $path;
			if ( '' !== $path && is_dir( $base ) ) {
				$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $base, \FilesystemIterator::SKIP_DOTS ) );
				foreach ( $iterator as $file ) {
					if ( 'php' === strtolower( pathinfo( $file->getFilename(), PATHINFO_EXTENSION ) ) ) {
						$found[] = ltrim( str_replace( trailingslashit( $dir ), '', $file->getPathname() ), '/' );
					}
				}
			}
		}

		if ( ! $found ) {
			return $this->check( 'template_overrides', $label, 'ok', __( 'None.', 'xt-framework' ) );
		}

		return $this->check(
			'template_overrides',
			$label,
			'warn',
			sprintf(
				/* translators: %s: template file paths. */
				__( 'Your theme overrides: %s. Check them after updates.', 'xt-framework' ),
				implode( ', ', array_slice( $found, 0, 10 ) )
			)
		);
	}
}
