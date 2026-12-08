<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Configuration should be loaded first.
require_once dirname( __FILE__ ) . '/config.php';

require_once XTFW_DIR_INCLUDES . '/functions-wp.php';
require_once XTFW_DIR_INCLUDES . '/functions-wp-filters.php';
require_once XTFW_DIR_INCLUDES . '/functions-formatting.php';
require_once XTFW_DIR_INCLUDES . '/functions-helpers.php';
require_once XTFW_DIR_INCLUDES . '/functions-metabox.php';

// Customizer, settings and admin-tabs classes load on first use (by their XTFW_ or XT_Framework_ name).
require_once XTFW_DIR_INCLUDES . '/legacy/autoload.php';

// Framework 3: PSR-4 autoloader for XTFW\ (nothing loads until a plugin declares a schema) and template helpers.
require_once XTFW_DIR_INCLUDES . '/v3/autoload.php';
require_once XTFW_DIR_INCLUDES . '/functions-v3.php';
require_once XTFW_DIR_INCLUDES . '/functions-bundle.php';

require_once XTFW_DIR_INCLUDES . '/class-framework.php';

// Freemius checkout purchase tracking. WordPress.org packages don't include this file.
if ( file_exists( XTFW_DIR_INCLUDES . '/class-checkout-tracking.php' ) ) {
	require_once XTFW_DIR_INCLUDES . '/class-checkout-tracking.php';
}
require_once XTFW_DIR_INCLUDES . '/class-cache.php';
require_once XTFW_DIR_INCLUDES . '/class-transient.php';
require_once XTFW_DIR_INCLUDES . '/class-plugin.php';
require_once XTFW_DIR_INCLUDES . '/class-conflicts-check.php';
require_once XTFW_DIR_INCLUDES . '/class-dependencies-check.php';
require_once XTFW_DIR_INCLUDES . '/class-loader.php';
require_once XTFW_DIR_INCLUDES . '/class-base-hooks.php';
require_once XTFW_DIR_INCLUDES . '/class-i18n.php';
require_once XTFW_DIR_INCLUDES . '/class-ajax.php';
require_once XTFW_DIR_INCLUDES . '/class-wc-ajax.php';
require_once XTFW_DIR_INCLUDES . '/class-woocommerce.php';
require_once XTFW_DIR_MODULES . '/class-modules.php';
require_once XTFW_DIR_MODULES . '/class-module.php';
require_once XTFW_DIR_NOTICES . '/class-notices.php';

if ( is_admin() ) {
	require_once XTFW_DIR_INCLUDES . '/class-migration.php';
	require_once XTFW_DIR_INCLUDES . '/class-recommended-plugins.php';
	require_once XTFW_DIR_INCLUDES . '/class-admin-messages.php';
	require_once XTFW_DIR_INCLUDES . '/class-system-status.php';
    require_once XTFW_DIR_INCLUDES . '/class-review-notice.php';
}