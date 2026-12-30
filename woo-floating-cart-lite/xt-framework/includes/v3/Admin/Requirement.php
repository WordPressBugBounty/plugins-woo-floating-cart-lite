<?php
/**
 * The page of a plugin that can't start: what is missing, and the button that puts it right.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A plugin whose requirement is missing (WooCommerce, mostly) or that waits for a newer framework loads
 * nothing, so its settings page does not exist. The licensing service still sends the user there right
 * after activation, and so do its links on the Plugins screen and old bookmarks: WordPress answered
 * "The requested page does not exist." This registers the same address with a screen that names what is
 * missing and installs or activates it in place. Once the requirement is there the plugin starts, this
 * is not loaded, and the address is the plugin's own again: the opt-in or welcome step shows then.
 *
 * @since 3.0.0.67
 */
class Requirement {

	/** Query argument of the way back to the plugin after its requirement was switched on. */
	const READY = 'xtfw_ready';

	/**
	 * Plugin core.
	 *
	 * @var \XTFW_Framework
	 */
	private $core;

	/**
	 * Constructor.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 */
	public function __construct( $core ) {
		$this->core = $core;
	}

	/**
	 * Take the plugin's address while it can't start.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 * @return void
	 */
	public static function register( $core ) {

		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}

		$page = new self( $core );

		// After every other menu, the licensing service's own included.
		add_action( 'admin_menu', array( $page, 'menu' ), PHP_INT_MAX );
		add_action( 'network_admin_menu', array( $page, 'menu' ), PHP_INT_MAX );
	}

	/**
	 * Coming back from switching WooCommerce on here: open the plugin, not WooCommerce's setup (it stays
	 * on WooCommerce → Home).
	 *
	 * @return void
	 */
	public static function returning() {

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which page opens.
		if ( is_admin() && isset( $_GET[ self::READY ] ) ) {
			add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );
		}
	}

	/**
	 * The page's address.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 * @return string
	 */
	public static function url( $core ) {

		$path = 'admin.php?page=' . rawurlencode( (string) $core->plugin_slug() );

		return is_network_admin() ? network_admin_url( $path ) : admin_url( $path );
	}

	/**
	 * Register the page, and the plugin's sub page that was asked for (`<slug>-account`…): without the
	 * plugin's own code those are missing or half there.
	 *
	 * @return void
	 */
	public function menu() {

		$slug = (string) $this->core->plugin_slug();
		$this->take( $slug );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
		$asked = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

		if ( $asked !== $slug && Isolation::is_xt_page( $asked, array( $slug ) ) ) {
			$this->take( $asked );
		}
	}

	/**
	 * Hook of an admin page that is registered already, under any menu.
	 *
	 * @param string $page Page slug.
	 * @return string Hook name, '' when nobody registered it.
	 */
	private static function registered( $page ) {

		$pages = isset( $GLOBALS['_registered_pages'] ) ? (array) $GLOBALS['_registered_pages'] : array();
		$end   = '_page_' . $page;

		foreach ( array_keys( $pages ) as $hook ) {
			if ( substr( $hook, -strlen( $end ) ) === $end ) {
				return (string) $hook;
			}
		}

		return '';
	}

	/**
	 * Show this screen at a page slug.
	 *
	 * @param string $page Page slug.
	 * @return void
	 */
	private function take( $page ) {

		$title = (string) $this->core->plugin_menu_name();
		$hook  = self::registered( $page );

		if ( '' !== $hook ) {
			// The licensing service made it, for its opt-in for example. That step comes once the plugin can start.
			remove_all_actions( $hook );
			add_action( $hook, array( $this, 'render' ) );
		} else {
			// No menu entry: the notice and the links lead here.
			$hook = add_submenu_page( '', $title, $title, is_network_admin() ? 'manage_network_plugins' : 'manage_options', $page, array( $this, 'render' ) );
		}

		if ( ! $hook ) {
			return;
		}

		add_action(
			'load-' . $hook,
			function () use ( $title ) {
				// A page without a menu has no title of its own.
				$GLOBALS['title'] = $title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
				add_action( 'admin_footer', 'wp_print_request_filesystem_credentials_modal' );
			}
		);
	}

	/**
	 * What is missing and what this user can do about it.
	 *
	 * @param \XTFW_Framework $core Plugin core.
	 * @return array[] Each: `name`, `slug`, `file`, `state` (install, activate, active, other), `can`, `label`, `url`.
	 */
	public static function missing( $core ) {

		$rows = array();

		foreach ( (array) $core->plugin()->dependencies() as $item ) {

			if ( empty( $item->failed ) ) {
				continue;
			}

			$name = (string) $item->name;
			$slug = ! empty( $item->slug ) ? sanitize_key( $item->slug ) : '';
			$row  = array(
				'name'  => $name,
				'slug'  => $slug,
				'file'  => '',
				'state' => 'other',
				'can'   => false,
				'label' => '',
				'url'   => '',
			);

			if ( ! empty( $item->url ) ) {
				$row['can'] = true;
				$row['url'] = (string) $item->url;
				/* translators: %s: name of the required plugin. */
				$row['label'] = sprintf( __( 'Get %s', 'xt-framework' ), $name );
			} elseif ( '' !== $slug ) {
				$row = self::plugin_row( $row );
			} elseif ( 0 === strpos( $name, 'WordPress' ) && current_user_can( 'update_core' ) ) {
				$row['can']   = true;
				$row['url']   = self_admin_url( 'update-core.php' );
				$row['label'] = __( 'Update WordPress', 'xt-framework' );
			}

			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * State and action of a required plugin from WordPress.org.
	 *
	 * @param array $row Row of missing().
	 * @return array
	 */
	private static function plugin_row( array $row ) {

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$files = array_keys( (array) get_plugins( '/' . $row['slug'] ) );

		if ( ! $files ) {
			$row['state'] = 'install';
			$row['can']   = current_user_can( 'install_plugins' );
			$row['url']   = self_admin_url( 'plugin-install.php?tab=search&type=term&s=' . rawurlencode( $row['name'] ) );
			/* translators: %s: name of the required plugin. */
			$row['label'] = sprintf( __( 'Install and activate %s', 'xt-framework' ), $row['name'] );
			return $row;
		}

		$row['file'] = $row['slug'] . '/' . ( in_array( $row['slug'] . '.php', $files, true ) ? $row['slug'] . '.php' : $files[0] );

		if ( is_plugin_active( $row['file'] ) ) {
			// Switched on and still not running: too old a PHP for it, or damaged files.
			$row['state'] = 'active';
			$row['can']   = current_user_can( 'activate_plugins' );
			$row['url']   = self_admin_url( 'plugins.php' );
			$row['label'] = __( 'Open the Plugins screen', 'xt-framework' );
			return $row;
		}

		$row['state'] = 'activate';
		$row['can']   = current_user_can( 'activate_plugin', $row['file'] );
		$row['url']   = wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $row['file'] ) ), 'activate-plugin_' . $row['file'] );
		/* translators: %s: name of the required plugin. */
		$row['label'] = sprintf( __( 'Activate %s', 'xt-framework' ), $row['name'] );

		return $row;
	}

	/**
	 * Styles and the in-place install.
	 *
	 * @return void
	 */
	public function enqueue() {

		$assets = xtfw_dir_url( XTFW_DIR . '/assets' );

		wp_enqueue_style( 'xtfw-pro-soon', $assets . '/css/pro-soon.css', array(), XTFW_VERSION );
		wp_add_inline_style( 'xtfw-pro-soon', Pro_Soon::font_face() );
		wp_enqueue_script( 'xtfw-requirement', $assets . '/js/requirement.js', array( 'updates', 'wp-a11y' ), XTFW_VERSION, true );
		wp_localize_script(
			'xtfw-requirement',
			'xtfwRequirement',
			array(
				'done'       => add_query_arg( self::READY, '1', self::url( $this->core ) ),
				/* translators: %s: name of the plugin being installed. */
				'installing' => __( 'Installing %s…', 'xt-framework' ),
				/* translators: %s: name of the plugin being activated. */
				'activating' => __( 'Activating %s…', 'xt-framework' ),
				/* translators: %s: plugin name. */
				'opening'    => sprintf( __( 'Opening %s…', 'xt-framework' ), $this->core->plugin_menu_name() ),
				'failed'     => __( 'That did not work. Try again, or do it on the Plugins screen.', 'xt-framework' ),
			)
		);
	}

	/**
	 * The screen.
	 *
	 * @return void
	 */
	public function render() {

		$name = (string) $this->core->plugin_menu_name();
		$icon = (string) $this->core->plugin_icon_url();
		$rows = self::missing( $this->core );
		$row  = $rows ? $rows[0] : null;

		if ( $row ) {
			/* translators: 1: plugin name, 2: name of the required plugin. */
			$title = sprintf( __( '%1$s needs %2$s', 'xt-framework' ), $name, $row['name'] );
			$text  = $this->text( $name, $row );
		} else {
			/* translators: %s: plugin name. */
			$title = sprintf( __( '%s is waiting for an update', 'xt-framework' ), $name );
			/* translators: %s: plugin name. */
			$text = sprintf( __( 'Another XT plugin on this site is too old to run beside %s. Update your XT plugins and this page opens the settings.', 'xt-framework' ), $name );
			$row  = array(
				'state' => 'other',
				'can'   => current_user_can( 'update_plugins' ),
				'url'   => self_admin_url( 'plugins.php' ),
				'label' => __( 'Open the Plugins screen', 'xt-framework' ),
			);
		}

		// WordPress's Ajax activation is for one site: in the network admin the link does it for the network.
		$in_place = in_array( $row['state'], array( 'install', 'activate' ), true ) && ! is_network_admin() && ( 'activate' === $row['state'] || current_user_can( 'activate_plugins' ) );
		?>
		<div class="wrap xtfw-prosoon xtfw-requirement">
			<section class="xps-card" aria-labelledby="xps-title">
				<div class="xps-head">
					<?php if ( '' !== $icon ) : ?>
						<span class="xps-icon" aria-hidden="true"><img src="<?php echo esc_url( $icon ); ?>" alt="" width="56" height="56"></span>
					<?php endif; ?>
					<div>
						<h1 id="xps-title"><?php echo esc_html( $title ); ?></h1>
						<p class="xps-lede"><?php echo esc_html( $text ); ?></p>
						<?php if ( $row['can'] ) : ?>
							<div class="xps-acts">
								<a class="xps-btn is-primary" href="<?php echo esc_url( $row['url'] ); ?>"
									<?php if ( $in_place ) : ?>
										data-xtfw-requirement="<?php echo esc_attr( $row['state'] ); ?>" data-slug="<?php echo esc_attr( $row['slug'] ); ?>" data-name="<?php echo esc_attr( $row['name'] ); ?>" data-file="<?php echo esc_attr( $row['file'] ); ?>"
									<?php endif; ?>
								><?php echo esc_html( $row['label'] ); ?></a>
							</div>
						<?php else : ?>
							<p class="xps-lede"><strong><?php esc_html_e( 'Your account can’t do this. Ask an administrator of the site.', 'xt-framework' ); ?></strong></p>
						<?php endif; ?>
						<p class="xps-status" role="alert" hidden></p>
					</div>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * The line under the title.
	 *
	 * @param string $name Plugin name.
	 * @param array  $row  Row of missing().
	 * @return string
	 */
	private function text( $name, array $row ) {

		switch ( $row['state'] ) {
			case 'install':
				/* translators: 1: plugin name, 2: name of the required plugin. */
				return sprintf( __( '%1$s is switched on, but it works with %2$s, which is not installed on this site. Install it here (it is free) and your %1$s settings open next.', 'xt-framework' ), $name, $row['name'] );
			case 'activate':
				/* translators: 1: plugin name, 2: name of the required plugin. */
				return sprintf( __( '%1$s is switched on, but it works with %2$s, which is installed and not active. Activate it here and your %1$s settings open next.', 'xt-framework' ), $name, $row['name'] );
			case 'active':
				/* translators: 1: plugin name, 2: name of the required plugin. */
				return sprintf( __( '%2$s is active but did not start, so %1$s can’t either. The Plugins screen usually says why.', 'xt-framework' ), $name, $row['name'] );
		}

		/* translators: 1: plugin name, 2: name of what is required. */
		return sprintf( __( '%1$s is switched on and starts as soon as this site has %2$s.', 'xt-framework' ), $name, $row['name'] );
	}
}
