<?php
/**
 * Live preview audit for one plugin, or every Framework 3 plugin loaded on the site.
 *
 * Usage: wp eval-file xt-framework/includes/v3/Preview/audit-run.php [<slug>|all] [verbose]
 *
 * Prints each problem (XTFW\Preview\Audit::check()) and the field count per preview mode; exits 1
 * on any problem so a plugin's test script can run it.
 *
 * @package XTFW_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( '\XTFW\Core\Framework' ) ) {
	fwrite( STDERR, "Run with wp eval-file on a site with a Framework 3 plugin active.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 2 );
}

$xtfw_args    = isset( $args ) ? (array) $args : array();
$xtfw_verbose = (bool) array_intersect( array( 'verbose', '--verbose' ), $xtfw_args );
$xtfw_slug    = isset( $xtfw_args[0] ) && ! in_array( $xtfw_args[0], array( 'verbose', '--verbose' ), true ) ? $xtfw_args[0] : 'all';
$xtfw_all     = \XTFW\Core\Framework::services();
$xtfw_list    = 'all' === $xtfw_slug ? $xtfw_all : array_intersect_key( $xtfw_all, array( $xtfw_slug => true ) );
$xtfw_failed  = 0;

if ( ! $xtfw_list ) {
	fwrite( STDERR, "No Framework 3 plugin \"{$xtfw_slug}\" on this site.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
	exit( 2 );
}

foreach ( $xtfw_list as $xtfw_s => $xtfw_services ) {
	$xtfw_schema = $xtfw_services->schema();
	$xtfw_css    = \XTFW\Preview\Audit::plugin_css( dirname( $xtfw_services->plugin()->file() ) );
	// Customizer plugins: the rules their 2.x outputs print with the properties (Customizer_Vars).
	$xtfw_core = $xtfw_services->plugin()->core();
	if ( $xtfw_core && method_exists( $xtfw_core, 'customizer' ) && $xtfw_core->customizer() && method_exists( $xtfw_core->customizer(), 'fields' ) ) {
		$xtfw_css .= \XTFW\Settings\Customizer_Vars::consumers( (array) $xtfw_core->customizer()->fields() );
	}
	$xtfw_problems = array_merge( $xtfw_schema->errors(), \XTFW\Preview\Audit::check( $xtfw_schema, $xtfw_css ) );
	$xtfw_modes    = \XTFW\Preview\Audit::modes( $xtfw_schema );
	$xtfw_counts   = array();
	foreach ( $xtfw_modes as $xtfw_m => $xtfw_n ) {
		$xtfw_counts[] = $xtfw_m . ' ' . $xtfw_n;
	}
	echo esc_html( $xtfw_s . ': ' . ( $xtfw_problems ? count( $xtfw_problems ) . ' problem(s)' : 'ok' ) . ' (' . implode( ', ', $xtfw_counts ) . ')' ) . "\n";
	foreach ( $xtfw_verbose ? $xtfw_problems : array_slice( $xtfw_problems, 0, 20 ) as $xtfw_p ) {
		echo '  - ' . esc_html( $xtfw_p ) . "\n";
	}
	$xtfw_failed += $xtfw_problems ? 1 : 0;
}

if ( $xtfw_failed ) {
	exit( 1 );
}
