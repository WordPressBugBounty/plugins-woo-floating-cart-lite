<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'XTFW_Migration' ) ) {

	/**
	 * Class that takes care of migrations.
	 *
	 * @package    XTFW_Framework
	 * @subpackage XTFW_Framework/includes
	 * @author     XplodedThemes
	 */
	class XTFW_Migration {

		/**
		 * Core class reference.
		 *
		 * @since    1.0.0
		 * @access   private
		 * @var      XTFW_Framework    core    Core Class
		 */
		private $core;

		public $version_key;
        public $installed_time_key;
        public $changelog_viewed_key;

        public $new_version;
		public $old_version;
        public $installed_time;
        public $changelog_viewed;

        public $migrations = array();

		public function __construct( $core ) {

			$this->core = $core;

			$this->version_key = $this->get_version_key();
            $this->installed_time_key = $this->get_installed_time_key();
            $this->changelog_viewed_key = $this->get_changelog_viewed_key();
            $this->new_version = $this->core->plugin_version();

            $this->changelog_viewed = (bool)get_option( $this->changelog_viewed_key );

            $this->old_version = get_option( $this->version_key );
            $this->installed_time = intval(get_option( $this->installed_time_key ));

            if(empty($this->installed_time)) {
                $this->installed_time = time();
                update_option( $this->installed_time_key, $this->installed_time );
            }

			add_action( 'init', array( $this, 'upgrade' ), 10 );
		}

		function get_version_key() {

			return $this->core->plugin_slug( 'version' );
		}

        function get_installed_time_key() {

            return $this->core->plugin_slug( 'installed_time' );
        }

        function get_changelog_viewed_key() {

            return $this->core->plugin_slug( 'changelog_viewed' );
        }

		function get_migrations() {

			$files      = glob( $this->core->plugin_path( 'admin/migrations', 'migration-*.php' ) );
			$migrations = array();

			foreach ( $files as $file ) {

				preg_match( '/migration\-(.+?)\.php/', $file, $matches );
				$migrations[] = $matches[1];
			}

			// Files come sorted as text, where 1.10.0 is before 1.9.0.
			usort( $migrations, 'version_compare' );

			return $migrations;
		}

		function upgrade() {

			if ( $this->new_version !== $this->old_version ) {

				$migrations = $this->get_migrations();

				foreach ( $migrations as $migration ) {

					// As versions, not as text: 2.10.0 is newer than 2.6.0. No stored version (a new install) is older than all.
					if ( version_compare( (string) $this->old_version, $migration, '<' ) ) {

						$this->migrate( $migration );
					}
				}
				// End Migrations

				update_option( $this->version_key, $this->new_version );

				$this->after_upgrade();
			}

		}

		function migrate( $version ) {

			$path = $this->core->plugin_path( 'admin/migrations', 'migration-' . $version . '.php' );

			if ( file_exists( $path ) ) {

				require_once $path;
			}

		}

		function after_upgrade() {

            $this->set_changelog_viewed(false);

			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefixed with the plugin's own prefix.
			do_action( $this->core->plugin_prefix( 'migration_complete' ), $this->core );
		}

        function has_unviewed_changelog() {

            return !$this->changelog_viewed;
        }

        function set_changelog_viewed($viewed = true) {

            $this->changelog_viewed = $viewed;
            update_option( $this->changelog_viewed_key, intval($viewed));
        }

	}

	// xtfw-legacy-alias:start -- Keeps the pre-2.5.19 class name working for plugins bundling an older copy.
	if ( ! class_exists( 'XT_Framework_Migration', false ) ) {
		class_alias( 'XTFW_Migration', 'XT_Framework_Migration' );
	}
	// xtfw-legacy-alias:end
}