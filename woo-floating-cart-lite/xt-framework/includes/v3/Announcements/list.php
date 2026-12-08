<?php
/**
 * Announcements bundled with the framework (the list every site gets; no server is contacted).
 *
 * The newest framework copy on a site is the one that runs, so updating any XT plugin brings the
 * latest list. Pro sites and Free sites that opted in also read the same shape from xplodedthemes.com
 * (Announcements::remote()), so a late change still reaches them without a release.
 *
 * Each item:
 *
 *   id        string   Stable id. Change it to show an announcement again to people who dismissed it.
 *   title     string   One short line.
 *   text      string   One or two sentences. Plain text.
 *   icon      string   'xt' (the XT mark) or an XT plugin slug (its icon when installed, the mark if not).
 *   plugins   string[] Optional: XT plugin slugs the dashboard card lists as chips (missing ones only).
 *   where     string[] 'dashboard' (the XT dashboard card) and/or 'notice' (one admin notice on the
 *                      WordPress Dashboard and Plugins screens).
 *   priority  int      Higher first. One notice shows at a time across all XT plugins.
 *   from, to  string   Optional dates (Y-m-d, site time). Shown from the start of `from` to the end of `to`.
 *   audience  array    Optional, every key must match:
 *                        tier        'free' (no XT Pro installed) | 'pro' (any XT Pro installed) | 'any'
 *                        missing     string[] XT plugin slugs; shown while at least `min_missing` are not installed
 *                        min_missing int (default 1)
 *                        has         string[] XT plugin slugs; shown only when at least one is installed
 *                        woocommerce bool  WooCommerce must be active (true) or not (false)
 *   ctas      array[]  Up to two buttons, the first is the main one:
 *                        label  string
 *                        url    https link to xplodedthemes.com (gets utm tags, opens in a new tab) or another https site
 *                        admin  path inside wp-admin, e.g. 'admin.php?page=xt-plugins'
 *                        dashboard true: the XT dashboard
 *                        install   XT plugin slug on WordPress.org: WordPress's own plugin details screen
 *                        action 'snooze' (ask again in 7 days) | 'dismiss'
 *                      A link button also marks the announcement as seen, so it doesn't come back.
 *
 * Wording rules: XT plugins start Free, with more in Pro (never "free plugins"); no email addresses.
 *
 * @package XTFW_Framework
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	array(
		'id'       => 'new-plugins-2026',
		'title'    => __( 'XplodedThemes now has 15 plugins for your store', 'xt-framework' ),
		'text'     => __( 'Eight new ones joined: Wishlist, Compare, Live Search, Product Filters, Product Boosters, Lookbook, Mega Menu and Starter Sites. Each starts Free, with more in Pro.', 'xt-framework' ),
		'icon'     => 'xt',
		'plugins'  => array( 'xt-wishlist', 'xt-compare', 'xt-live-search', 'xt-product-filters', 'xt-product-boosters', 'xt-lookbook', 'xt-mega-menu', 'xt-starter-sites' ),
		'where'    => array( 'dashboard', 'notice' ),
		'priority' => 10,
		'audience' => array(
			'missing'     => array( 'xt-wishlist', 'xt-compare', 'xt-live-search', 'xt-product-filters', 'xt-product-boosters', 'xt-lookbook', 'xt-mega-menu' ),
			'min_missing' => 3,
		),
		'ctas'     => array(
			array(
				'label' => __( 'See the new plugins', 'xt-framework' ),
				'url'   => 'https://xplodedthemes.com/products/',
			),
			array(
				'label'  => __( 'Remind me later', 'xt-framework' ),
				'action' => 'snooze',
			),
		),
	),
);
