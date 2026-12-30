<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'XTFW_Dependencies_Check' ) ) {

	/**
	 * Class that takes care plugin dependencies notices
	 *
	 * @since      1.0.0
	 * @package    XTFW_Framework
	 * @subpackage XTFW_Framework/includes
	 * @author     XplodedThemes
	 */
	class XTFW_Dependencies_Check {

		/**
		 * Core class reference.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      XTFW_Framework $core Core Class
		 */
		private $core;

		protected $passed = false;
		protected $dependencies = array();

		/**
		 * Construct.
		 *
		 * @since    1.0.0
		 * @access   public
		 * @var      XTFW_Framework $core Core Class
		 */
		public function __construct( $core ) {

			$this->core = $core;

			if ( empty( $core->plugin()->dependencies() ) ) {
				// Nothing to depend on (e.g. a plugin that needs only WordPress): nothing can fail.
				$this->passed = true;
				return;
			}

			$this->dependencies = $core->plugin()->dependencies();
			$this->passed       = $this->check_dependencies();
		}

		/**
		 * Check if required plugin dependencies are loaded, if not, show error notice
		 *
		 * @since    1.0.0
		 */
		private function check_dependencies() {

			$failed = 0;
			foreach ( $this->dependencies as $key => $item ) {

				if (
					( ! empty( $item->function ) && ! function_exists( $item->function ) ) ||
					( ! empty( $item->class ) && ! class_exists( $item->class ) ) ||
					( ! empty( $item->constant ) && ! defined( $item->constant ) )
				) {

					$failed ++;
					$this->dependencies[ $key ]->failed = true;
				}

			}

			if ( ! empty( $failed ) ) {

				// The plugin starts on plugins_loaded; its translations may only be asked for from init on.
				if ( did_action( 'init' ) ) {
					$this->render_dependencies_notices();
				} else {
					add_action( 'init', array( $this, 'render_dependencies_notices' ), 1 );
				}

				return false;
			}

			return true;
		}

		/**
		 * Render error notice if required plugin dependencies are not loaded
		 *
		 * @since    1.0.0
		 */
		public function render_dependencies_notices() {

			if ( ! is_admin() || wp_doing_ajax() ) {
				return;
			}

			// The plugin's own page says it itself, with the button.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only which screen this is.
			$page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
			if ( \XTFW\Admin\Isolation::is_xt_page( $page, array( (string) $this->core->plugin_slug() ) ) ) {
				return;
			}

			foreach ( \XTFW\Admin\Requirement::missing( $this->core ) as $item ) {

				$message = sprintf(
					/* translators: 1: opening strong tag, 2: this plugin's name, 3: closing strong tag, 4: required plugin. */
					esc_html__( '%1$s%2$s%3$s plugin requires %4$s to be installed and active.', 'xt-framework' ),
					'<strong>',
					esc_html( $this->core->plugin_name() ),
					'</strong>',
					'<strong>' . esc_html( $item['name'] ) . '</strong>'
				);

				if ( $item['can'] && current_user_can( is_network_admin() ? 'manage_network_plugins' : 'manage_options' ) ) {
					// The plugin's page installs or activates it in place and opens the plugin after.
					$message .= ' <a href="' . esc_url( \XTFW\Admin\Requirement::url( $this->core ) ) . '">' . esc_html( $item['label'] ) . '</a>';
				}

				// Checked on every request: no redirect parameter.
				$this->core->plugin_notices()->add_warning_message( $message, array(), false );
			}
		}

		/**
		 * Check if the plugin depends on a specific plugin
		 *
		 * @return    string $plugin_name
		 * @since     1.0.0
		 */
		public function depends_on( $plugin_name ) {

			$key = array_search( $plugin_name, array_column( $this->dependencies, 'name' ) );

			return ( $key !== false );
		}

		/**
		 * Check if the plugin has passed required dependencies and is ready to be initialised.
		 *
		 * @return    bool
		 * @since     1.0.0
		 */
		public function passed() {

			return $this->passed;
		}

	}

	// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
	if ( ! class_exists( 'XT_Framework_Dependencies_Check', false ) ) {
		class_alias( 'XTFW_Dependencies_Check', 'XT_Framework_Dependencies_Check' );
	}
	// xtfw-legacy-alias:end
}