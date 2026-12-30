<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * XT Framework
 *
 * @package    XTFW_Framework
 * @subpackage XTFW_Framework/includes
 * @author     XplodedThemes
 *
 * Text Domain: xt-framework
 * Domain Path: /languages/
 * License:     GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 */

/**
 * XT Plugin Framework Version.
 *
 * @var string
 */
$this_fw_version = '3.0.0.67'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Read by other framework copies (first 450 bytes of this file); keep name and position.

/**
 * Special logic to make sure that every XT plugin framework
 * will ALWAYS be loaded with the newest version from the active plugins.
 *
 * @since 1.0.0
 */

global $xtfw_active_plugins;

require_once dirname( __FILE__ ) . '/includes/functions-bootstrap.php';

// Require FW essentials (each function is guarded, so an older copy may already have defined them).
require_once dirname( __FILE__ ) . '/includes/functions-essential.php';

if ( ! function_exists( 'xtfw_find_caller_plugin_file' ) ) {
    // Require FW loader functions.
    require_once dirname( __FILE__ ) . '/includes/functions-loader.php';
}

/*
 * Copies up to 2.5.17 name their class XT_Framework. When one of them loaded first, the XTFW_ constants are its
 * own and this copy can't load beside it: its plugin moves to the front of the list and it runs from the next request.
 */
$xtfw_is_loaded = class_exists( 'XTFW_Framework' ) || class_exists( 'XT_Framework' );

$xtfw_file_path      = xtfw_normalize_path( __FILE__ );
$xtfw_root_path = dirname( $xtfw_file_path );

$xtfw_this_fw_relative_path = plugin_basename( $xtfw_root_path );

if ( ! isset( $xtfw_active_plugins ) ) {
    // Load all active XT Framework powered plugins.
    $xtfw_active_plugins = get_option( 'xtfw_active_plugins', new stdClass() );

    if(!is_object($xtfw_active_plugins)) {
        $xtfw_active_plugins = new stdClass();
        update_option( 'xtfw_active_plugins', $xtfw_active_plugins);
    }

    if ( ! isset( $xtfw_active_plugins->plugins ) ) {
        $xtfw_active_plugins->plugins = array();
    }
}

if ( empty( $xtfw_active_plugins->abspath ) ) {
    /**
     * Store the WP install absolute path reference to identify environment change
     * while replicating the storage.
     */
    $xtfw_active_plugins->abspath = ABSPATH;
} else {
    if ( ABSPATH !== $xtfw_active_plugins->abspath ) {
        /**
         * WordPress path has changed, cleanup the FW references cache.
         * This resolves issues triggered when spinning a staging environments
         * while replicating the database.
         */
        $xtfw_active_plugins->abspath = ABSPATH;
        $xtfw_active_plugins->plugins = array();
        unset( $xtfw_active_plugins->newest );
    } else {
        /**
         * Make sure FW references are still valid. This resolves
         * issues when users hard delete modules via FTP.
         */
        $xtfw_has_changes = false;
        foreach ( $xtfw_active_plugins->plugins as $xtfw_fw_path => $xtfw_fw_data ) {
            if ( ! file_exists( WP_PLUGIN_DIR . '/' . $xtfw_fw_path ) ) {
                unset( $xtfw_active_plugins->plugins[ $xtfw_fw_path ] );
                $xtfw_has_changes = true;
            }
        }

        if ( $xtfw_has_changes ) {
            if ( empty( $xtfw_active_plugins->plugins ) ) {
                unset( $xtfw_active_plugins->newest );
            }

            update_option( 'xtfw_active_plugins', $xtfw_active_plugins );
        }
    }
}


// Update current FW info based on the FW path.
if ( ! isset( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] ) ||
    $this_fw_version != $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->version
) {

    $xtfw_plugin_path = plugin_basename( xtfw_find_direct_caller_plugin_file( $xtfw_file_path ) );

    $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] = (object) array(
        'version'     => $this_fw_version,
        'timestamp'   => time(),
        'plugin_path' => $xtfw_plugin_path,
    );

    /*
     * Save it now. The branches below save only when this copy becomes the newest, so after an update
     * (or for a copy that never becomes the newest) the stale entry sent every request back here, and
     * the lookup above rereads every plugin's header (WooCommerce makes it drop WordPress' plugin
     * cache): tens of milliseconds per XT plugin on every request.
     */
    if ( false !== strpos( (string) $xtfw_plugin_path, '/' ) ) {
        update_option( 'xtfw_active_plugins', $xtfw_active_plugins );
    }
}

/*
 * The one-time refresh after a newer copy takes over is only safe on a normal page load. A CLI command,
 * cron run, AJAX call or non-GET request (REST, form posts) would be cut off by it, so those just carry on;
 * the newer copy runs from the next request.
 */
$xtfw_can_refresh = ! ( defined( 'WP_CLI' ) && WP_CLI )
    && ! ( defined( 'DOING_CRON' ) && DOING_CRON )
    && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX )
    && isset( $_SERVER['REQUEST_METHOD'] ) && in_array( strtoupper( (string) $_SERVER['REQUEST_METHOD'] ), array( 'GET', 'HEAD' ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Compared against a fixed list only.

$xtfw_is_current_fw_newest = isset( $xtfw_active_plugins->newest ) && ( $xtfw_this_fw_relative_path == $xtfw_active_plugins->newest->fw_path );

/*
 * The newest version wins, full (Pro) copy or not. A copy is "full" when it carries the licence manager
 * (includes/license/assets and the rest of that folder, left out of free builds); between copies of the SAME version a full copy
 * is preferred, so Pro plugins keep their premium-only framework methods whenever they can.
 *
 * Copies before 3.0.0.45 elect "full" copies only (is_dir( includes/license )); free builds therefore
 * keep an empty includes/license/ (index.php only) so those copies don't take the newest record back.
 */
$xtfw_is_current_full_fw = is_dir( xtfw_normalize_path( WP_PLUGIN_DIR . '/' . $xtfw_this_fw_relative_path . '/includes/license/assets' ));
$xtfw_is_newest_full_fw = isset( $xtfw_active_plugins->newest ) && is_dir( xtfw_normalize_path( WP_PLUGIN_DIR . '/' . $xtfw_active_plugins->newest->fw_path . '/includes/license/assets' ));

if ( ! isset( $xtfw_active_plugins->newest ) ) {

    /**
     * This will be executed only once, for the first time a XTFW_Framework powered plugin is activated.
     */
    xtfw_update_fw_newest_version( $xtfw_this_fw_relative_path, $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->plugin_path );

    $xtfw_is_current_fw_newest = true;

} else if ( version_compare( $xtfw_active_plugins->newest->version, $this_fw_version, '<' ) ||
    ( $xtfw_is_current_full_fw && ! $xtfw_is_newest_full_fw && version_compare( $xtfw_active_plugins->newest->version, $this_fw_version, '==' ) && $xtfw_this_fw_relative_path !== $xtfw_active_plugins->newest->fw_path ) ) {

    /**
     * Current FW is newer than the newest stored FW (full or free build).
     * OR it is the same version and full, while the newest one stored is not.
     */
    xtfw_update_fw_newest_version( $xtfw_this_fw_relative_path, $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->plugin_path );

    if ( $xtfw_is_loaded ) {
        // Older FW version was already loaded.

        if ( ! $xtfw_active_plugins->newest->in_activation ) {
            // Re-order plugins to load this plugin first.
            xtfw_newest_fw_plugin_first();
        }

        /**
         * Refresh page only if no fw is network activated to avoid infinite loop issue since
         * Multi-site network activated plugin are always loaded prior to site plugins so if
         * there's a plugin activated in the network mode that has an older version of the SDK
         * of another plugin which is site activated that has new FW version, the functions-essential.php
         * will be loaded from the older FW. Same thing about MU plugins (loaded even before network activated plugins).
         */

        if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
            require_once( ABSPATH . '/wp-admin/includes/plugin.php' );
        }

        $xtfw_network_activated_plugins = 0;
        foreach($xtfw_active_plugins->plugins as $xtfw_plugin) {

            if(is_plugin_active_for_network($xtfw_plugin->plugin_path)) {
                $xtfw_network_activated_plugins++;
            }
        }

        if(empty($xtfw_network_activated_plugins)) {
            // Copies up to 2.5.17 can take the record back on every request: no refresh beside them here, it could repeat.
            if ( $xtfw_can_refresh && class_exists( 'XTFW_Framework' ) ) {
                xtfw_redirect( xtfw_get_refresh_url() );
            }
        }
    }

} else {

    if ( ! function_exists( 'get_plugins' ) ) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }

    $xtfw_newest_fw_starter_path = ! empty( $xtfw_active_plugins->newest->fw_path )
        ? xtfw_normalize_path( WP_PLUGIN_DIR . '/' . $xtfw_active_plugins->newest->fw_path . '/start.php' )
        : '';

    $xtfw_is_newest_fw_path_valid = ! empty( $xtfw_newest_fw_starter_path ) && file_exists( $xtfw_newest_fw_starter_path );

    if ( ! $xtfw_is_newest_fw_path_valid && ! $xtfw_is_current_fw_newest ) {
        // Plugin with newest FW is no longer active, or FW was moved to a different location.
        unset( $xtfw_active_plugins->plugins[ $xtfw_active_plugins->newest->fw_path ] );
    }

    /*
     * Only fall back when the plugin that holds the newest copy is really gone (inactive and not being
     * activated). 2.x tested `! in_activation` alone, so once activation finished every request fell back
     * instead of reordering, and a newer copy whose plugin loads later than an older one never took over.
     */
    $xtfw_is_newest_plugin_active = ! empty( $xtfw_active_plugins->newest->plugin_path ) && is_plugin_active( $xtfw_active_plugins->newest->plugin_path );

    if ( ! ( $xtfw_is_newest_plugin_active || $xtfw_active_plugins->newest->in_activation ) ||
        ! $xtfw_is_newest_fw_path_valid ||
        // Is newest FW downgraded.
        ( $xtfw_this_fw_relative_path == $xtfw_active_plugins->newest->fw_path &&
            version_compare( $xtfw_active_plugins->newest->version, $this_fw_version, '>' ) )
    ) {
        /**
         * Plugin with newest FW is no longer active.
         * OR
         * The newest FW was in the current plugin. BUT, seems like the version of
         * the FW was downgraded to a lower FW.
         */
        // Find the active plugin with the newest FW version and update the newest reference.
        xtfw_fallback_to_newest_active_fw();
    } else {
        if ( $xtfw_this_fw_relative_path == $xtfw_active_plugins->newest->fw_path &&
            ( $xtfw_active_plugins->newest->in_activation ||
                ( $xtfw_is_loaded && ( ! defined( 'XTFW_VERSION' ) || version_compare( XTFW_VERSION, $this_fw_version, '<' ) ) )
            )

        ) {
            if ( $xtfw_active_plugins->newest->in_activation ) {
                // Plugin no more in activation.
                $xtfw_active_plugins->newest->in_activation = false;
                update_option( 'xtfw_active_plugins', $xtfw_active_plugins );
            }

            /*
             * Reorder plugins to load the plugin with the newest copy first, then refresh once so it runs.
             * At most one reorder-and-refresh per newest copy every 5 minutes: if the plugin list is
             * filtered on read or the write doesn't stick, the reorder reports success every time, and
             * without this guard every page load would redirect forever.
             */
            // Kept in its own option: older copies rewrite xtfw_active_plugins->newest on every request.
            // Up to 3 takeovers per 5 minutes: a normal (re)activation always takes over at once, a loop stops.
            $xtfw_takeovers = get_option( 'xtfw_takeover_at', array() );
            $xtfw_takeovers = is_array( $xtfw_takeovers ) ? array_filter( $xtfw_takeovers, function ( $t ) { return time() - (int) $t < 300; } ) : array();
            if ( count( $xtfw_takeovers ) < 3 && xtfw_newest_fw_plugin_first() ) {
                $xtfw_takeovers[] = time();
                update_option( 'xtfw_takeover_at', array_values( $xtfw_takeovers ), true );

                // Refresh page after re-order to make sure activated plugin loads newest FW.
                if ( $xtfw_is_loaded && $xtfw_can_refresh ) {
                    xtfw_redirect( xtfw_get_refresh_url() );
                }
            }
        }
    }
}

/*
 * Load order must not decide which copy runs. When this copy is the first to load, but an XT plugin active
 * for this request (the plugin list may be filtered per request) bundles a newer copy, load that one now,
 * in its place. Only copies recorded in xtfw_active_plugins are considered, and the version is read from
 * their start.php (the record can be stale right after an update). Older copies (< 3.0.0.45) that load
 * first can't do this: for them the reorder and one-time refresh above still apply.
 */
if ( ! $xtfw_is_loaded ) {
    require_once dirname( __FILE__ ) . '/includes/functions-loader-copies.php';

    $xtfw_newer_copy = xtfw_newer_active_copy( $xtfw_this_fw_relative_path, $this_fw_version );
    if ( '' !== $xtfw_newer_copy ) {
        require_once $xtfw_newer_copy;
    }
} elseif ( ! class_exists( 'XTFW_Framework' ) && is_admin() ) {
    require_once dirname( __FILE__ ) . '/includes/functions-loader-copies.php';
    add_action( 'all_admin_notices', 'xtfw_old_copy_notice' );
}

// If FW not already loaded, Load It.
if ( ! class_exists( 'XTFW_Framework' ) && ! class_exists( 'XT_Framework' ) ) {

    if ( ! defined( 'XTFW_VERSION' ) ) {
        define( 'XTFW_VERSION', $this_fw_version );
    }

    $xtfw_plugins_dir_path = xtfw_normalize_path( trailingslashit( WP_PLUGIN_DIR ) );

    if ( 0 === strpos( $xtfw_file_path, $xtfw_plugins_dir_path ) ) {
        // No symlinks
    } else {
        /**
         * This logic finds the FW symlink and set XTFW_DIR to use it.
         */
        $xtfw_fw_symlink = null;

        // Try to load FW's symlink from cache.
        if ( isset( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] ) &&
            is_object( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] ) &&
            ! empty( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->fw_symlink )
        ) {
            $xtfw_fw_symlink = $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->fw_symlink;
            if ( 0 === strpos( $xtfw_fw_symlink, $xtfw_plugins_dir_path ) ) {
                /**
                 * Make the symlink path relative.
                 */
                $xtfw_fw_symlink = substr( $xtfw_fw_symlink, strlen( $xtfw_plugins_dir_path ) );

                $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->fw_symlink = $xtfw_fw_symlink;
                update_option( 'xtfw_active_plugins', $xtfw_active_plugins );
            }

            $xtfw_realpath = realpath( $xtfw_plugins_dir_path . $xtfw_fw_symlink );
            if ( ! is_string( $xtfw_realpath ) || ! file_exists( $xtfw_realpath ) ) {
                $xtfw_fw_symlink = null;
            }
        }

        if ( empty( $xtfw_fw_symlink ) ) // Has symlinks, therefore, we need to configure XTFW_DIR based on the symlink.
        {
            $xtfw_partial_path_right = basename( $xtfw_file_path );
            $xtfw_partial_path_left  = dirname( $xtfw_file_path );
            $xtfw_realpath           = realpath( $xtfw_plugins_dir_path . $xtfw_partial_path_right );

            while ( '/' !== $xtfw_partial_path_left &&
                ( false === $xtfw_realpath || $xtfw_file_path !== xtfw_normalize_path( $xtfw_realpath ) )
            ) {
                $xtfw_partial_path_right     = trailingslashit( basename( $xtfw_partial_path_left ) ) . $xtfw_partial_path_right;
                $xtfw_partial_path_left_prev = $xtfw_partial_path_left;
                $xtfw_partial_path_left      = dirname( $xtfw_partial_path_left_prev );

                /**
                 * Avoid infinite loop if for example `$xtfw_partial_path_left_prev` is `C:/`, in this case,
                 * `dirname( 'C:/' )` will return `C:/`.
                 */
                if ( $xtfw_partial_path_left === $xtfw_partial_path_left_prev ) {
                    $xtfw_partial_path_left = '';
                    break;
                }

                $xtfw_realpath = realpath( $xtfw_plugins_dir_path . $xtfw_partial_path_right );
            }

            if ( ! empty( $xtfw_partial_path_left ) && '/' !== $xtfw_partial_path_left ) {
                $xtfw_fw_symlink = xtfw_normalize_path( dirname( $xtfw_partial_path_right ) );

                // Cache value.
                if ( isset( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] ) &&
                    is_object( $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ] )
                ) {
                    $xtfw_active_plugins->plugins[ $xtfw_this_fw_relative_path ]->fw_symlink = $xtfw_fw_symlink;
                    update_option( 'xtfw_active_plugins', $xtfw_active_plugins );
                }
            }
        }

        if ( ! empty( $xtfw_fw_symlink ) ) {
            // Set FW dir to the symlink path.
            define( 'XTFW_DIR', $xtfw_plugins_dir_path . $xtfw_fw_symlink );
        }
    }

    // Load FW files.
    require_once dirname( __FILE__ ) . '/require.php';

}
