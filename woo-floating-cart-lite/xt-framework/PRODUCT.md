# Product

<!-- impeccable:product-schema 1 -->

Scope: XT Framework, the shared framework bundled inside every XplodedThemes plugin, and the admin screens it renders inside WordPress. Facts come from the owner's brief (2026-11-09), `docs/framework-3.md`, the plugin specs in `demos.xplodedthemes.dev/docs/plugin-specs/` and the brand's `xplodedthemes.dev/PRODUCT.md`. Items marked *(inferred)* were not confirmed in an interview; the owner asked to be consulted only on the admin UI direction.

## Platform

web

## Users

- **WooCommerce store owners** configuring an XT plugin in their own wp-admin, usually right after installing the free version from WordPress.org or after a Pro purchase. They want the storefront feature working and looking right without code, and they judge it by what changes on their store.
- **Agencies and freelancers** setting up XT plugins across client stores. They repeat the same configuration, export and import settings, and need the admin to be fast, searchable and predictable across every XT plugin.

## Product Purpose

Give every XT plugin the same modern admin and front-end foundation: one settings schema per plugin that drives storage, validation, defaults, the admin app and the front end; a setup wizard; live preview of the real store; modules; Free/Pro gating with an inline upgrade path; analytics, emails and background jobs. Success: a merchant gets from activation to a correctly configured feature on their storefront in about a minute, finds any setting by search, and understands what Pro adds without being nagged.

## Positioning

- **One framework under every XT plugin.** A store that adds a second or fifth XT plugin gets the same admin, the same controls, the same preview and the same upgrade moments, not a new learning curve. Competitors (YITH, WPC, TI) split options across 4–12 tab pages with dated, inconsistent UI.
- **Native first, XT in the details.** The admin feels like WordPress itself (`@wordpress/components`, DataViews/DataForm) with a recognisable XT finish.
- **Free that works, Pro that is shown honestly.** Free tiers are generous; Pro is visible in place, never a banner.

## Operating Context

- Lives in wp-admin under the XplodedThemes menu, beside WooCommerce screens, on desktop mostly, sometimes a laptop or tablet. Light WordPress admin chrome around it (the admin colour scheme is the user's own) *(inferred: most merchants keep the default scheme)*.
- Plugins: 7 live (Floating Cart, Quick View, Variation Swatches, Points & Rewards, Variations As Singles, Ajax Add To Cart, Catalog Mode) and 8 planned (Wishlist, Compare, Product Filters, Live Search, Product Boosters, Mega Menu, Lookbook, Starter Sites). Settings volume ranges from a dozen fields to several hundred (Floating Cart has about 576).
- The free theme Vitrine is the traffic driver; its theme.json tokens should flow into plugin output.
- Freemius handles licences, checkout, trials and account pages; the admin links into them.

## Capabilities and Constraints

- Only the newest framework copy among active XT plugins runs; every 2.x API must keep working.
- WordPress 6.6+, PHP 7.4+, WooCommerce 9+ for Framework 3 plugins.
- Admin built with React, `@wordpress/components`, DataViews/DataForm, TypeScript and `@wordpress/scripts`; WordPress packages are not bundled.
- WCAG 2.2 AA, keyboard complete, RTL, respects the admin colour scheme's focus conventions and reduced motion.
- Production is on hold until the owner says everything is complete.

## Brand Commitments

- XT brand per `xplodedthemes.dev/DESIGN.md` ("The Exploded Assembly"): XT blue `#1b95e0` as light and accent, action blue `#1373b7` for fills behind white text, ink and graphite tiers, Mona Sans, pill controls, trace orange only for feature traces. The plugin skin (white surfaces, `#263646`, badge `#e94b35`, success `#4b9b12`, 6px radius) is how plugins render on stores.
- Customer-facing wording: Free, Pro, licences, your account; the buy action is "Purchase"; never name the billing provider or a competitor.
- Logo mark and full logo stay as they are.

## Evidence on Hand

- Real plugin names, feature lists and Free/Pro splits in the plugin specs; real setting names in the 7 live plugins.
- No usage statistics, install counts or customer quotes for the new plugins; mocks must not invent them.

## Product Principles

1. The store is the subject: every setting is shown by its effect on the storefront.
2. One way to do each thing across every XT plugin.
3. Plain language first, hooks and internals behind an Advanced disclosure.
4. Pro is visible where it applies, explained in one line, bought in one step, and never in the way.
5. Zero-config start: a fresh install already works.

## Accessibility & Inclusion

WCAG 2.2 AA in admin and on the storefront: visible focus, 44px touch targets in front-end UI, live-region announcements, reduced motion respected.
