<?php

defined( 'ABSPATH' ) || exit;
/* @var $customizer XT_Framework_Customizer */

// Pro fields: includes/pro/ is only in Pro builds.
if ( is_readable( $this->core->plugin_path( 'includes/pro/customizer-fields', 'typography.php' ) ) ) {
	require $this->core->plugin_path( 'includes/pro/customizer-fields', 'typography.php' );
}