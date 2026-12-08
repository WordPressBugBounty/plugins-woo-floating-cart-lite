<?php

defined( 'ABSPATH' ) || exit;
// Pro fields: includes/pro/ is only in Pro builds.
if ( is_readable( $this->core->plugin_path( 'includes/pro/customizer-fields', 'extras.php' ) ) ) {
	require $this->core->plugin_path( 'includes/pro/customizer-fields', 'extras.php' );
}