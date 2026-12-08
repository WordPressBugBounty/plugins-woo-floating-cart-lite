<?php
/**
 * WP-CLI namespace for `wp xt`.
 *
 * @package XTFW_Framework
 */

namespace XTFW\Cli;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Loaded only under WP-CLI (the parent class is WP-CLI's). The docblock is the `wp help xt` text.

/**
 * Manage XplodedThemes plugins: settings, modules, reports and events.
 */
class Command_Namespace extends \WP_CLI\Dispatcher\CommandNamespace {
}
