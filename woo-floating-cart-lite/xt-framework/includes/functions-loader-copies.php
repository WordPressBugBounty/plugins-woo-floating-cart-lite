<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * XT Framework loader: pick the newest copy among the plugins active for this request (3.0.0.45).
 *
 * Kept apart from functions-loader.php: older copies load that file as one group, so a function added
 * there would be missing whenever an older copy ran first.
 *
 * @package XTFW_Framework
 */

if ( ! function_exists( 'xtfw_newer_active_copy' ) ) {
    /**
     * The start.php of the newest framework copy bundled by a plugin active for this request, when
     * it is newer than $version.
     *
     * @param string $self    This copy's folder, relative to the plugins folder.
     * @param string $version This copy's version.
     * @return string Path, or '' when this copy is the newest.
     */
    function xtfw_newer_active_copy( $self, $version ) {
        global $xtfw_active_plugins;

        if ( empty( $xtfw_active_plugins->plugins ) || ! is_array( $xtfw_active_plugins->plugins ) ) {
            return '';
        }

        $active = (array) get_option( 'active_plugins', array() );
        if ( is_multisite() ) {
            $active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
        }
        $active = array_flip( array_filter( $active, 'is_string' ) );

        $best = '';
        foreach ( $xtfw_active_plugins->plugins as $fw_path => $data ) {
            if ( $fw_path === $self || ! is_object( $data ) || empty( $data->plugin_path ) || ! isset( $active[ $data->plugin_path ] ) ) {
                continue;
            }
            if ( empty( $data->version ) || ! version_compare( $data->version, $version, '>' ) ) {
                continue;
            }
            $start = xtfw_normalize_path( WP_PLUGIN_DIR . '/' . $fw_path . '/start.php' );
            if ( ! is_readable( $start ) || ! file_exists( dirname( $start ) . '/require.php' ) ) {
                continue;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file, first bytes only.
            $head = (string) file_get_contents( $start, false, null, 0, 450 );
            if ( ! preg_match( '/\$this_fw_version\s*=\s*\'([^\']+)\'/', $head, $m ) || ! version_compare( $m[1], $version, '>' ) ) {
                continue;
            }
            $best    = $start;
            $version = $m[1];
        }

        return $best;
    }
}

if ( ! function_exists( 'xtfw_old_copy_notice' ) ) {
    /**
     * An XT plugin with a copy up to 2.5.17 still loads before the newest one: the order can't be changed (it is
     * active for the whole network, for example). Nothing to say when the newest is first now and runs next time.
     */
    function xtfw_old_copy_notice() {
        global $xtfw_active_plugins;

        $plugin = isset( $xtfw_active_plugins->newest ) ? $xtfw_active_plugins->newest->plugin_path : '';
        $active = array_merge( array_keys( is_multisite() ? (array) get_site_option( 'active_sitewide_plugins', array() ) : array() ), (array) get_option( 'active_plugins', array() ) );
        if ( '' === $plugin || reset( $active ) === $plugin || ! current_user_can( 'activate_plugins' ) ) {
            return;
        }

        $data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
        /* translators: %s: plugin name. */
        printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( sprintf( __( '%s needs a newer XT Framework: update your other XT plugins.', 'xt-framework' ), $data['Name'] ) ) );
    }
}
