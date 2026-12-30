=== XT Framework ===

Plugin Name: XT Framework
Contributors: XplodedThemes
Author: XplodedThemes
Author URI: https://www.xplodedthemes.com
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

XT Framework is used as the core of all XT Plugins. It combines all the common functionalities of all plugins.

== Description ==

XT Framework is used as the core of all XT Plugins. It combines all the common functionalities of all plugins.
It takes care of basic plugin hooks, admin tabs, customizer fields, plugin settings, localization, admin & frontend notices, central system status, migrations, asset loading and much more.

== Changelog ==

#### V.3.0.0 (unreleased)
- **fix**: A plugin switched on without WooCommerce sent the user to its settings page, which did not exist ("The requested page does not exist."). That page now says what is missing and installs or activates WooCommerce in place, then opens the plugin. The notice on the other screens leads there too. The opt-in or welcome step comes once the plugin can start. The same page answers for a plugin that waits for a newer XT Framework. (3.0.0.67)
- **fix**: The store stopped with a fatal error when Floating Cart waited for a newer XT Framework and another XT plugin loaded the shared Add To Cart module: it read the options of Floating Cart, which has none then. (3.0.0.67)
- **fix**: Beside an XT plugin that was not updated since October 2026 (framework 2.5.17 or older) and loads first, the site stopped with a fatal error. Now that request goes on with the older copy, this one runs from the next request, and when the order of the plugins can't be changed a notice asks to update the other XT plugins. (3.0.0.66)
- **fix**: Settings that are changed while a save is on its way stay as you typed them, count as not saved and can be undone. The answer of the save put the older value back, and the bar said that all was saved. The same for an import, a reset, a restored version, a setup step and a licence change. (3.0.0.65)
- **update**: Has everything of 3.0.0.61.1, below: the parts for bookings (3.0.0.62 to 64) were made beside it. (3.0.0.65)
- **fix**: From right to left, a long name in Latin letters is cut at its end in the path of the settings, the choosers and the lists, not at its beginning. Nothing changes from left to right. (3.0.0.64)
- **fix**: The Save bar of the settings never covers the control you are in, on a computer or in the sheet on a phone. (3.0.0.63)
- **new**: A number setting can be left empty to mean "not set": `'allow_empty' => true`, or a default of `''`. Every other number still needs a value, and now says so in plain words. (3.0.0.63)
- **new**: `XTFW\Holds\Timed`: places by time for bookings, on top of `XTFW\Holds`. Every need of a booking has its own time range and may be met by any of several people or rooms, chosen under the lock, with named units; a whole cart or set is taken, extended, sold, moved, taken again or given back in one step; repairs and outside calendars always count; a lock that is not obtained in time gives a clear "busy". `XTFW\Busy::lock()` keeps a person or room for one plugin at a time. `XTFW\Holds` itself is unchanged. (3.0.0.62)
- **fix**: MariaDB 11.6 and later: "Record has changed since last read" is tried again like a deadlock when places are taken, instead of answering "Something went wrong". (3.0.0.62)
- **update**: The shared admin styles and scripts load on XT screens only, and on another screen just when an XT notice, heading or help tip is shown there. (3.0.0.61.1)
- **fix**: Without WooCommerce, the notice that asks for it is written once WordPress is ready for translations: no message in the PHP log of a WordPress.org package. (3.0.0.61.1)
- **fix**: A database table counts as installed only once it is really there with all its columns. When the database refuses it, the plugin says so in its status checks and in Site Health, tries again every few minutes and skips queries on it; a table that went missing is made again. The daily summary of activity keeps the days it could not store, and data moved to new names is marked as moved only when every step worked. (3.0.0.61.1)
- **fix**: Updates compare version numbers as versions: 2.10 is newer than 2.9, so an older migration never runs again after an x.10 release, and migrations run in version order. (3.0.0.61)
- **fix**: Switching a plugin off or deleting it also stops its repeating background jobs. They stayed on the schedule with nothing to run. The jobs of other XT plugins, and one-time jobs, are not touched. (3.0.0.60)
- **fix**: PHP 8.5: the Account screen no longer writes a deprecation notice to the PHP log. (3.0.0.60)
- **fix**: A place held for a buyer is never sold twice when its time ends in the very moment the payment comes in: whether the hold has ended is asked after its rows are locked, on every try, for a sale, more time, a new order and taking a place again. (3.0.0.59)
- **fix**: The settings preview opens a product shoppers find in the shop. It could open one hidden from it, such as an event ticket, where most settings had nothing to show. (3.0.0.58)
- **fix**: The spoken name of a choice button holds its visible words in the same order, for people who use voice control. (3.0.0.57)
- **fix**: The button of a choice setting says the line under its value too, so a screen reader hears what is on the button. (3.0.0.56)
- **new**: One set of social logos for every XT plugin (WhatsApp, Facebook, X, Telegram, LinkedIn, Bluesky, Pinterest, Slack), drawn in the plugin and never loaded from the networks: `xtfw_brand_icon( 'whatsapp' )`. A setting with several choices shows each choice's own drawing (`svg` on the option) in its chip and in the list instead of a letter, and menus of one choice show it too. (3.0.0.55)
- **fix**: Plugin Check: the message of an unknown method escapes its class name too, and the plugin list on the dashboard takes icons from xplodedthemes.com only (the list has no others). (3.0.0.54)
- **fix**: Two people (or two requests) who save different settings, keys or parts at the same moment no longer lose one of the two changes: each save reads the stored values again under a short database lock and changes only its own. When somebody else keeps saving, the app says "Not saved" and keeps what you typed. Hosts without named database locks save as before. (3.0.0.53)
- **new**: A plugin decides how its app's header reads: the order of the tabs, tabs left out of the row, a short plugin name, and a search of its own on its own pages. Nine more icons for settings sections (calendar, cart, map pin, home and others). Nothing changes for a plugin that asks for none of it. (3.0.0.52)
- **fix**: Settings app for screen readers: headings no longer skip a level, and the app's header is no longer announced as a second site header inside the page. It looks the same. (3.0.0.52)
- **fix**: Places kept while somebody pays (`XTFW\Holds`): a database deadlock that is tried again no longer leaves a "WordPress database error" line in the PHP log. The last try is still logged when it fails, and so is every other error. (3.0.0.52)
- **new**: One notification stack: the notices of every XT plugin in one card on the WordPress admin, headed "XT Plugins" with the count, instead of a pile of separate notices. It opens into a list where each notice can be dismissed without a reload; open problems come first and return after 7 days. Notices of WordPress and other companies are untouched. (3.0.0.50, 3.0.0.51)
- **new**: Shared parts for plugins that sell dates and places, each loaded only when used: `XTFW\Repeats` (repeating dates from RFC 5545 rules, right across clock changes, described in plain words), `XTFW\Holds` (places kept for a buyer while they pay, by number or by time range, never sold twice), `XTFW\Codes` (QR and Code 128 as SVG or PNG), `XTFW\Ics` (calendar files, written and read), `XTFW\Pdf` (documents with selectable text, embedded fonts, right to left and Arabic), `XTFW\Kinds` (items that are not products, for wishlists, search and quick view) and `XTFW\Busy` with the filter `xtfw_busy_times` (when a person or a place is taken, whichever plugin says so). (3.0.0.49)
- **new**: Service emails: an email with `'kind' => 'service'` (a ticket, a changed date) is sent whatever the person chose for marketing, works without WooCommerce, takes attachments, tries again when sending fails and reports each result. Marketing emails are unchanged. (3.0.0.49)
- **new**: Several products in one add to cart, all or none (`xtfw_lines`), with the reason beside the line that stopped it. Adding one product works as before. (3.0.0.49)
- **new**: Storefront sheet (from the bottom on phones, a side panel or a window on larger screens) and filter chips, in the theme's own colours, under 4 KB together (`XTFW\Ui\Sheet`, `XTFW\Ui\Assets::enqueue_chips()`). (3.0.0.49)
- **new**: `'quiet_notices'` in a plugin's configuration keeps the review request, news and other framework notices on that plugin's own pages. (3.0.0.49)
- **new**: XT dashboard → Browse plugins lists every XT plugin, each with a Product info link to its page on xplodedthemes.com; plugins on WordPress.org also have Install free. New plugins can appear without an update: the list is read from xplodedthemes.com once a day where usage sharing is on, or when you press "Check for new plugins", and no site data is sent. An All Access banner sits at the top, and a short All Access line beside Upgrade to Pro and on Compare Free and Pro. The Account licence card has a new look. (3.0.0.48)
- **fix**: WordPress.org packages: settings read before `init` no longer load translations too early. The plugin's configuration can name its `text_domain` (set by `build-wporg-zip.php` to the WordPress.org slug).
- **new**: `XTFW\Data\Renamer` moves a plugin's stored data from an old name prefix to a new one, once per site: options, widgets, meta (users, products, terms, comments, orders and their items), shortcodes in content, tables, WP-Cron events and Action Scheduler actions. `xtfw_kses_html()` escapes storefront markup on the way out. The filter `xt_product_requires_options` is now `xtfw_product_requires_options` (the old name still answers outside new WordPress.org packages). Used by the WordPress.org naming and escaping fixes of Wishlist, Product Filters, Product Boosters, Waiting List and Product Add-ons. (3.0.0.44.1) The sold-out action contract has a function too, `xtfw_product_sold_out_action( $product )`, and its filter is `xtfw_product_sold_out_action` (the old `xt_` name is still answered).
- **fix**: WordPress.org review fixes: the settings save drops submitted array keys of multiselects and cleans the keys of the raw value it hands to the sanitize filters (`xtfw_kses_deep()`), and the add-to-cart script data is `XTFW_ATC` (`XT_ATC` stays as an alias outside new WordPress.org packages). `build-wporg-zip.php` refuses a package whose settings schema forwards events to GA4, that loads Google Fonts without saying so in the readme, or that prints script data under an `XT_` name. (3.0.0.46; also released on its own as 3.0.0.43.1)
- **new**: Shared storefront modules for XT plugins working together without depending on each other, each loaded only when asked: swatches (`xtfw_swatch()`, `xtfw_swatch_profile()` with the `xtfw_swatch_profile` filter so a follower adopts the leader's look, `--xtfw-swatch-*` tokens, CSS-only tooltips, accessible native inputs), the product gallery swap (`xtfw.gallery.show/restore`, crossfade, one precedence stack, WooCommerce and Quick View adapters) and the product form contract (`xtfw.productForm.validate` with fixed-bar offsets, focus and pulse; `xtfw_product_total` and `xtfw_product_form_state` events). The add-to-cart module's required check now uses it. (3.0.0.45)
- **new**: One answer for "does this product need choices first?": `xtfw_product_requires_options( $product )` and the filter `xt_product_requires_options` (default false), for XT features that add to the cart away from the product page. The add-to-cart module's required check fires `xt_atc_validate` ( `[ form, trigger ]` ) on `document.body` after its own checks (a handler returning false stops the add, scrolled to the first `.xt_atc-error`) and also checks rows marked `[data-xt-required]`. Used by XT Product Add-ons. (3.0.0.44)
- **security**: The pricing page no longer accepts a cross-origin postMessage "forward" that could send the page to any URL, javascript: included (the issue Patchstack reported for WPIDE; receiver removed from dist/pricing/freemius-pricing.js). XT admin screens (the XT dashboard, each plugin's app, its pricing and account pages) now send `Cross-Origin-Opener-Policy: same-origin-allow-popups`, so a cross-origin window that opened them loses its handle on them; checkout popups keep working (`XTFW\Admin\Isolation`, filter `xtfw_isolated_admin_slugs`). (3.0.0.43)
- **fix**: WordPress.org review fixes: no request to WordPress.org without consent (the recommended-plugins badge only reads what the Hub already fetched; the plugin-search filters and the review-hiding script are gone), the Hub installs plugins from WordPress.org only, admin CSS (SDK bar, Pro strip) comes from enqueued files scoped to the framework's own screens, core admin includes load only when their function is missing, templates and emails `extract()` with `EXTR_SKIP` inside an isolated scope, the legacy settings save reads only its own fields, `xtfw_clean()` sanitizes array keys, product-panel JSON is decoded, whitelisted and validated, the customizer preview value is sanitized, the menu divider slug is `xtfw-admin-menu-divider`, the admin chunk global is `webpackChunkXtfw`, and legacy premium wording reads "Available in the Pro version", System Status translates its labels on first use (no early textdomain load on plugins_loaded), and the XT Dashboard asks WordPress.org for the plugin catalog only when Browse plugins is opened; the "Pro is on its way" check asks the licensing API only on the pricing screen. `build-wporg-zip.php` drops dev configs anywhere in the package, maps every compiled file to its source in the readme and a banner, and leaves out the `XT_Framework*` legacy class aliases (and fails on any xt_ class alias or constant) for new submissions. (3.0.0.42)
- **fix**: Free builds pass the deploy's free-package guard: System Status asks each plugin's Gate for its Pro state instead of calling the licence manager directly, and no shared file names the Pro-only licence folder. `build-wporg-zip.php --listed` keeps the xt_ prefix check for new WordPress.org submissions only; already listed plugins keep their public xt_woo_*() API. (3.0.0.41)
- **fix**: Free builds contain no Pro setting at all, not even locked (WordPress.org guideline 5). A plugin's Pro settings live in `includes/pro/settings-schema.php` (an `@fs_premium_only` path, so the Freemius free build and the WordPress.org package do not contain it) and the base schema merges them with `Schema::merge_pro()`, item by item in their designed order (`xtfw_after`). The free build lists only the names of what Pro adds (`pro_features`) on Compare Free and Pro. A free build drops any Pro item left in a base file. The "needs the Pro version" messages of reports, emails and product-panel actions live in `includes/license/class-pro-locks.php` (Pro builds only; `Gate::lock_error()`), so Freemius never has to rewrite the shared files. `bin/split-pro-schema.php` moves a schema's Pro items and checks the round trip. (3.0.0.40)
- **fix**: WordPress.org review (Compare, 2026-11-28). A WordPress.org build (`'wporg' => true`) is always Free: no licence turns anything on in it (`Gate` free-only), and it holds no Pro reports, Pro emails, Pro product-panel fields or actions, and lists no Pro choices; Pro settings stay names on Compare Free and Pro. The announcements feed is read only after the usage-sharing opt-in (a Pro install alone no longer counts). The notice's style and script are enqueued. Nonces, the session cookie, plugin-install tab and notice ids are sanitized; relative-date values keep only their two keys; Customizer responsive selectors are escaped. The XT dashboard's export and overview only include plugins whose settings the user may manage. The preview's parts buffer is closed explicitly on shutdown. `wp xt <slug> wpml-config` and `settings export` print instead of writing files (`--existing=<file>` replaces `--file`). Browse plugins no longer fails when WordPress.org can't be reached. The plugin icon is also found at assets/images/icon.png. build-wporg-zip.php ships the human-readable source (plugin `src/` without Pro, framework `packages/*/src`, build files) with a readme note, and moves directory assets out of the package. (3.0.0.39)
- **fix**: XT dashboard → Browse plugins: every catalogue plugin, on the framework or not (WP IDE), gets the in-place actions its state allows: Install (WordPress.org, or the free download for plugins not listed yet), Activate, Deactivate, Update, and Settings or Open for its page. Network-active plugins say so and link to the network admin. An All · WooCommerce · WordPress category filter (All by default) sits next to the install filter; both are kept in the URL. Action bars never wrap: what doesn't fit on one line folds into "…", least important first. Starter Sites joins the catalogue. (3.0.0.38)
- **fix**: XT admin app menus and lists (a card's or row's "…" Actions menu, the EntityPicker search list) open in a popover layer above the app, so the next card or row can no longer paint over them. They flip above their button when there's no room below, follow it on scroll and resize, and keep focus and keyboard behaviour (arrows, Escape, Tab). (3.0.0.37)
- **fix**: Multisite network admin: Freemius notices of XT plugins that are not network active (left over from an earlier network activation) are no longer shown; their opt-in links pointed to network admin pages that do not exist ("Sorry, you are not allowed to access this page"). For a network active XT plugin, links to a network admin page that is not registered go to the same page on the main site. New XTFW_Framework::loaded_instances().
- **fix**: Freemius notices of XT plugins (opt-in, trial, activation, license) are drawn like every other WordPress notice: WordPress' own notice box and tone border, the plugin icon at left, the plugin name on its own line with the message under it, and Dismiss top right without ever covering the text (only the × on phones). In XT admin apps they take the app's notice frame like other plugins' notices.
- **fix**: XT admin app pages: notices line up with the page content. A plugin screen that wraps itself in its own .page no longer gets a second frame inside the route's (double padding).
- **fix**: Block themes (Product Collection, Product Template): the product image wrapper (.xtfw-wc-product-image) now wraps the Product Image block itself, so image overlays (Points & Rewards badge, Quick View trigger) sit over the photo instead of landing empty under it, on top of the title. Works on every product list block, not only shop archives. New XTFW_Woocommerce::in_block_image().
- **update**: XT admin notices are plain WordPress notices (notice box, coloured left border, WordPress buttons and dismiss button) with the plugin's icon. Review request: "Leave a review" is the one primary button, "Maybe later" a button, "I already did" and "I need help first" text links. Dismissals are remembered per user (xtfw_dismissed_notices user meta).
- **fix**: "Deactivate" on the "already included" notice (Ajax Add To Cart) deactivates the plugin over Ajax and says so in the notice, with no reload.
- **new**: Framework 3 core (includes/v3, namespace XTFW\, own PSR-4 autoloader). A plugin that declares a settings schema ('schema' in its plugin array or the {prefix}_settings_schema filter) gets a settings store, REST routes (xtfw/v1), live preview drafts, modules, a Free/Pro gate, settings history, export/import and the React admin app page. Plugins without a schema load none of it.
- **new**: Storage-compatible mode: plugins moving to the schema keep their existing 2.x options (Customizer array or one option per field) byte for byte, through Xirki-compatible codecs.
- **new**: xtfw_option() and xtfw_is_pro() template helpers; $core->schema(), $core->options(), $core->gate() and $core->modules_v3().
- **new**: 'requires_framework' in the plugin array: when an older framework copy is running, the plugin stays paused and one notice asks to update the other XT plugins.
- **update**: The Customizer, Settings and admin-tabs classes now load on first use instead of on every request. Class names, aliases, files and paths are unchanged.
- **new**: xtfw_catalog_currency(): the currency WooCommerce's own amounts (product getters, cart and Store API totals) are in on this request; the base with FOX without "multiple currencies", otherwise the visitor's. Plugins convert such amounts from it.
- **fix**: FOX / WOOCS without "multiple currencies" (its default): XT prices were converted twice, and base-currency amounts showed the visitor's symbol. xtfw_price() and price snapshots now format through FOX without its second conversion, in the amount's own currency. New optional `Adapter::format_scope()` for switchers that hook wc_price().
- **fix**: With WPML but no WPML String Translation, XT texts were marked as registered although nothing received them, so switching String Translation on later registered nothing. The registration signature now records that nobody was listening, and `wp xt <slug> strings --register` says so instead of reporting success. New `Translator::receiving()`.
- **fix**: Shopper events are no longer lost (403) when the visitor signs in or out in another tab or the page is cached: the runtime sends a session-independent events token instead of the nonce.
- **fix**: 2.x notices only add `xtfw_notice=` to redirects when a message would otherwise be lost; notices shown on every request (review prompt, conflicts, missing dependencies, system status) no longer tag every admin redirect. New optional `$carry` argument on `add_*_message()` (default true).
- **fix**: A translation whose placeholders would crash sprintf on PHP 8 (e.g. a custom "Sconto 5%" for "Get %s off") falls back to the original text instead of stopping the page mid-render. Also in 2.x (support ticket #42525).
- **dev**: composer.json, PHPUnit (Brain Monkey) tests in tests/php and PHPCS configuration for the new code. Development only; nothing from vendor/ ships.

#### V.2.6.0 - 07.11.2026
- **new**: Cart bridge for block stores. When products are added or removed with WooCommerce blocks (Product Button, Add to Cart with Options, the Mini Cart), the cart fragments are refreshed and the classic added_to_cart and wc_fragments_refreshed events are fired, so the Floating Cart and other XT features update right away instead of after a page reload.
- **update**: The storefront no longer loads jQuery in the page head for the framework's touch detection, which is now a small script without dependencies. The add to cart module and the ajax queue helper load in the footer.
- **dev**: Plugins can declare Cart and Checkout blocks compatibility with the wc_cart_checkout_blocks parameter. Nothing is declared by default.

#### V.2.5.20 - 05.11.2026
- **fix**: Ajax add to cart no longer blocks single products whose required add-on field is conditionally hidden. Fields hidden with visibility:hidden, such as PPOM conditional fields, are now skipped by the required-field check instead of stopping the request without a message.

#### V.2.5.19 - 27.10.2026
- **update**: Framework classes now use the XTFW_ prefix (XT_Framework is now XTFW_Framework, XT_Framework_Settings is now XTFW_Settings, and so on). The old class names are registered as aliases, so plugins bundling an older framework copy keep working.
- **update**: Xirki's ariColor class is now Xirki_AriColor, and the wp_is_json_request() / wp_get_registered_image_subsizes() fallbacks are now xtfw_is_json_request() / xtfw_get_registered_image_subsizes().
- **update**: System Status no longer contacts How's My SSL or ipify: TLS support is read from the local cURL build and the server IP from the request. The xt_framework_system_* option and filters are renamed to xtfw_system_*.
- **security**: Generated settings, Xirki and CSS-variable styles are sanitized where they are added to the page, Freemius account and checkout templates are passed back to the SDK instead of being echoed by the framework, and attribute helpers escape each value as it is printed.
- **fix**: Two admin.css rules no longer apply outside XT screens (the Freemius promo tab and WooCommerce option groups).
- **dev**: Loader functions moved to includes/functions-loader.php and Freemius checkout purchase tracking to includes/class-checkout-tracking.php.
- **build**: WordPress.org packages use their own loader (src/wporg/start.php): each bundled copy registers itself and the newest one loads on plugins_loaded, without reordering active plugins. They also leave out the legacy loader files and checkout tracking, and the build fails if the package still contains any of them.

#### V.2.5.18 - 22.10.2026
- **security**: Output in metabox, settings and customizer fields is escaped where it is printed, and request values read for admin routing are unslashed and sanitized.
- **fix**: Redirects that stay inside the site's own admin now use wp_safe_redirect().
- **fix**: Numbered placeholders and translator comments for all translatable strings with placeholders.
- **fix**: Scripts state explicitly that they load in the header (no change in where they load).
- **fix**: The framework loader's global variables now use the xtfw_ prefix.
- **update**: The review request no longer asks for a 5-star rating.
- **build**: The WordPress.org package builder moves the unmodified Freemius SDK to vendor/freemius, where the WordPress.org upload scanner accepts it.
- **dev**: Clean WordPress.org Plugin Check report; the few intentional exceptions are documented next to the code.

#### V.2.5.17 - 21.10.2026
- **security**: Settings preview requests verify their nonce directly, and values passed to custom field sanitize filters are now run through wp_kses_post() first.
- **privacy**: The System Status IP and TLS lookups (api.ipify.org, howsmyssl.com) are now off by default and only run when enabled with the `xt_framework_system_status_check_ip` / `xt_framework_system_status_check_ssl` filters.
- **privacy**: Removed the Xirki telemetry module.
- **update**: Conflicting plugins are no longer deactivated automatically; an admin notice asks to deactivate them instead.
- **update**: The review link now opens the plugin's full WordPress.org reviews page, and supports a separate `wporg_slug`.
- **update**: Updated Select2 to 4.1.0, SelectWoo to 1.0.10 and wp-color-picker-alpha to 3.0.4; removed unused Select2 copies from Xirki.
- **fix**: Removed the global FS_METHOD definition from Xirki, the forced display_errors change and an unclosed output buffer in AJAX requests, and the generic `active_plugins` object-cache key.
- **fix**: Follow Us widget scripts are now enqueued instead of printed inline; replaced a deprecated get_terms() call and the hardcoded themes path in System Status; added missing text domains.
- **fix**: Added direct file access guards to Xirki control templates, replaced a private WordPress function in System Status, and deferred a Freemius menu label translation until init.
- **fix**: Adjusted the settings Select2 styles for the 4.1 markup so multi-selects look and behave as before.
- **build**: Added a WordPress.org package builder (text domain rewrite and development-file cleanup).

#### V.2.5.16 - 21.10.2026
- **fix**: Pricing page now shows "/ month" for monthly plans instead of "/ year", and no period for lifetime plans.
- **fix**: Corrected the "Normally" annual price, which showed the monthly price instead of 12 months of monthly billing.
- **update**: Savings badges are now shown inside the billing cycle switcher for both annual (vs. monthly) and lifetime (vs. 5 years of annual) plans.
- **update**: Improved the billing cycle switcher spacing and mobile layout.
- **security**: Pricing page requests are now limited to the site's own authenticated admin-ajax endpoint.

#### V.2.5.15 - 16.09.2026
- **fix**: Prevented the "Follow Us" widget from being injected twice inside XT plugin admin pages.
- **fix**: Restored the Browse Plugins grid layout on modern WordPress by applying the core plugin-install body class.
- **fix**: Kept the Browse Plugins grid at three columns on very large screens.
- **update**: Updated the bundled Freemius SDK to v2.13.4.

#### V.2.5.14 - 16.07.2026
- **fix**: Prevented first-request fatal errors and repeated upgrade redirects while switching to a newer embedded framework.

#### V.2.5.13 - 16.07.2026
- **build**: Preserved generated Freemius pricing and Xirki vendor assets during framework synchronization.

#### V.2.5.12 - 14.07.2026
- **update**: Updated the bundled Freemius SDK to the stable v2.13.4 release.

#### V.2.5.11 - 14.07.2026
- **security**: Hardened framework admin actions, redirects, remote requests, settings persistence, and dynamic output.
- **compliance**: Moved framework-generated inline scripts and styles to WordPress enqueue APIs.
- **fix**: Preserved trusted Freemius account and checkout templates so their forms and SDK scripts render correctly inside XT admin tabs.
- **support**: Improved PHP and modern WordPress compatibility in the bundled Xirki customizer layer.

#### V.2.5.10 - 27.03.2026
- **new**: Added a new `editor` settings field with `wp_editor()` support.
- **support**: Added settings sanitization and conditional handling for editor fields.
- **enhance**: Refined admin settings and tabs styling.

#### V.2.5.8 - 24.03.2026
- **update**: Freemius SDK update v2.13.0

#### V.2.5.6 - 08.09.2025
- **update**: Freemius SDK update v2.12.1

#### V.2.5.5 - 10.03.2025
- **fix**: Minor CSS fixed within the customizer panels

#### V.2.5.4 - 04.11.2024
- **security**: Removed SVG upload support for security reasons. To enable SVG uploads, please use a plugin like "Safe SVG" https://wordpress.org/plugins/safe-svg/

#### V.2.5.3 - 04.11.2024
- **update**: Freemius SDK update v2.9.0
- **support**: Fixed deprecated code causing "Creation of dynamic property" log errors in PHP 8.2

#### V.2.5.2 - 14.09.2024
- **update**: Freemius SDK update v2.8.0
- **fix**: Security fixes

#### V.2.5.1 - 29.07.2024
- **update**: Freemius SDK update v2.7.3

#### V.2.5.0 - 16.04.2024
- **update**: Freemius SDK update v2.7.0

#### V.2.4.1 - 01.02.2024
- **update**: Freemius SDK update v2.6.2

#### V.2.4.0 - 25.08.2023
- **update**: Added WooCommerce HPOS Support

#### V.2.3.0 - 24.07.2023
- **update**: Freemius SDK update v2.5.10

#### V.2.2.0 - 18.04.2023
- **update**: Freemius SDK update v2.5.6

#### V.2.1.9 - 08.03.2023
- **support**: Removed xt-observers-polyfill script, since the plugin does not support old browsers anymore.
- **update**: Freemius SDK update

#### V.2.1.8 - 30.01.2023
- **support**: Add To Cart module | Better theme support

#### V.2.1.7 - 17.01.2023
- **fix**: Minor CSS fix

#### V.2.1.6 - 23.12.2022
- **new**: Fixed issue with base plugin hooks (activate, deactivate, uninstall) not being fired.

#### V.2.1.5 - 22.12.2022
- **new**: Added new send mail function wrapped from WooCommerce mailer.
- **fix**: Fix total XT plugins count badge
- **fix**: Minor fixes
- **update**: Freemius SDK update
- **support**: Better PHP 8 Support

#### V.2.1.4 - 24.11.2022
- **update**: Freemius SDK update

#### V.2.1.3 - 17.10.2022
- **support**: Added support for **Disable Cart Fragments** plugin **https://github.com/littlebizzy/disable-cart-fragments**
- **new**: Flush cache after plugin update

#### V.2.1.2 - 28.09.2022
- **fix**: Minor fixes with frontend notices

#### V.2.1.1 - 03.09.2022
- **fix**: Minor fixes

#### V.2.1.0 - 01.08.2022
- **fix**: Fixed Deprecated Message: implode(): Passing glue string after array is deprecated.
- **update**: Freemius SDK update

#### V.2.0.9 - 03.06.2022
- **fix**: Fixed issue with grouped products forcing users to select all products. Allow adding 1 or more products to the cart instead.
- **fix**: When using the "Upsell Order Bump Offer for WooCommerce" plugin, skip Floating Cart single ajax add to cart action and let the plugin do its job instead.

#### V.2.0.8 - 19.05.2022
- **fix**: Recommended Plugins minor fixes

#### V.2.0.7 - 23.03.2022
- **fix**: Minor fixes

#### V.2.0.6 - 03.03.2022
- **fix**: Freemius Security Fix
- **update**: Updated Freemius SDK to 2.4.3

#### V.2.0.5 - 09.02.2021
- **fix**: Minor fixes
- **fix**: Deduplicate backend & frontend notices.

#### V.2.0.3 - 03.01.2021
- **css**: CSS Map fixes
- **enhancements**: Minor Enhancements

#### V.2.0.2 - 15.12.2021
- **update**: Minor updates
- **enhancements**: Speed Enhancement

#### V.2.0.1 - 08.12.2021
- **update**: Minor updates

#### V.2.0.0 - 27.11.2021
- **fix**: Fixed intermittent error: Undefined property: stdClass::$plugin
- **fix**: Minor fixes

#### V.1.9.9 - 24.11.2021
- **fix**: Minor fixes

#### V.1.9.8 - 16.11.2021
- **fix**: Fix error in backend

#### V.1.9.7 - 10.11.2021
- **fix**: Data Sanitization/Escaping

#### V.1.9.6 - 10.11.2021
- **update**: Updated Xirki Customizer Library to v3.1.9

#### V.1.9.5 - 09.11.2021
- **fix**: Add To Cart Module: Fixed javascript conflict with the "Disable cart page for WooCommerce" plugin

#### V.1.9.4 - 04.11.2021
- **new**: Setting Fields: Added 'before' and 'after' options that can be used to render anything before or after settings fields.
- **new**: Setting Fields: Added new heading field

#### V.1.9.3 - 16.09.2021
- **update**: Updated Xirki Customizer Library to v3.1.6

#### V.1.9.2 - 15.09.2021
- **fix**: Fixed fixes

#### V.1.9.1 - 10.08.2021
- **fix**: Fixed issue with single product ajax add to cart event not being tracked by some analytics plugins

#### V.1.9.0 - 04.08.2021
- **fix**: Minor customizer fixes

#### V.1.8.9 - 08.07.2021
- **fix**: Minor customizer fixes

#### V.1.8.8 - 06.07.2021
- **fix**: Fixed caching issue with System Status info.

#### V.1.8.7 - 02.07.2021
- **support**: Added support for future free XT plugins
- **fix**: Minor CSS fixes for admin notices

#### V.1.8.6 - 28.06.2021
- **support**: CodeCanyon version has been retired, and will no longer be maintained or updated. License migration required. More Info: https://xplodedthemes.com/codecanyon-license-migration/

#### V.1.8.5 - 10.06.2021
- **enhance**: Plugin dependency check, display local link to download plugin instead of an external link.

#### V.1.8.4 - 02.06.2021
- **fix**: Load the latest framework version if more than one XT plugin is enabled with different framework versions. However, only do so if the plugins are no network activated to avoid infinite loop issue.

#### V.1.8.3 - 01.06.2021
- **fix**: Fixed issue with CodeCanyon license validator not caching properly

#### V.1.8.2 - 12.05.2021
- **fix**: Fix conflict with CTX Feed plugin

#### V.1.8.1 - 10.05.2021
- **fix**: Minor fixes

#### V.1.8.0 - 17.04.2021
- **fix**: Color Library: Fixed issue with RGB color string Conversion to Array when providing an empty string.

#### V.1.7.9 - 02.04.2021
- **fix**: Fix undefined functions error

#### V.1.7.8 - 01.04.2021
- **fix**: Minor CSS Fixes
- **update**: Updated framework language pot file

#### V.1.7.7 - 30.03.2021
- **support**: Multisite - Network Level License Management with option to delegate management to sub site admins

#### V.1.7.6 - 23.03.2021
- **fix**: System Status - Minor Fixes
- **fix**: Recommended Plugins - Fixed errors when retrieving plugin details.

#### V.1.7.5 - 22.03.2021
- **fix**: System status returning incorrect php version.
- **new**: Admin Settings now supports previews
- **enhance**: Admin Settings now uses ajax for saving
- **enhance**: Admin Tabs - Better mobile support

#### V.1.7.4 - 04.03.2021
- **enhance**: Optimize admin tabs on mobile
- **fix**: Minor CSS Fixes

#### V.1.7.3 - 03.03.2021
- **fix**: Fix issue with system status tooltips
- **fix**: Fix issue with color pickers
- **fix**: Minor Fixes

#### V.1.7.0 - 02.03.2021
- **enhance**: Minor optimizations
- **update**: Updated customizer library
- **update**: Updated settings library

#### V.1.6.9 - 08.02.2021
- **enhance**: Code restructuring and optimizations

#### V.1.6.4 - 28.01.2021
- **enhance**: Minor enhancements

#### V.1.6.3 - 26.01.2021
- **fix**: Minor fixes

#### V.1.6.2 - 23.01.2021
- **fix**: Fixed issue with Woo Add To Cart, ajax add to cart option not disabling correctly.

#### V.1.6.1 - 22.01.2021
- **fix**: Prevent buy now buttons from adding to cart.
- **support**: Minor Fixes

#### V.1.6.0 - 21.01.2021
- **fix**: Prevent scrolling to top when clicking on radio buttons within the customizer.
- **support**: Minor CSS Fixes

#### V.1.5.9 - 19.01.2021
- **support**: Added better fallback support older browsers

#### V.1.5.8 - 18.01.2021
- **support**: Support more third party quick views / modals that contains add to cart buttons

#### V.1.5.7 - 14.01.2021
- **new**: Added option to force fragment refresh after single add to cart. Enable this only if you notice that after adding a product to the cart, the totals are not correct due to conflicts with your theme or other plugins.

#### V.1.5.6 - 06.01.2021
- **enhance**: Show option to cancel subscription on plugin deactivation

#### V.1.5.4 - 16.12.2020
- **fix**: Fix issue with single add to cart not adding anything only in customizer preview
- **support**: Added support for composite product in cart edit link.

#### V.1.5.3 - 15.12.2020
- **support**: Support WP 5.6

#### V.1.5.0 - 10.12.2020
- **fix**: Added pot language file for the XT Framework so it can be translated separately

#### V.1.4.9 - 09.12.2020
- **fix**: Minor CSS Fixes

#### V.1.4.8 - 07.12.2020
- **fix**: Fixed issue with single add to cart form validation

#### V.1.4.7 - 05.12.2020
- **fix**: Minor plugin notices fixes
- **fix**: Fixed issue with quantity validation before adding to cart.

#### V.1.4.6 - 27.11.2020
- **support**: Support WooCommerce Extra Product Options. Single ajax add to cart will support adding all fields including file uploads.
- **support**: Support FB Pixel add to cart event tracking on mobile.

#### V.1.4.4 - 16.11.2020
- **fix**: Fix issue with single add to cart notices not being cleared properly on page reload.

#### V.1.4.4 - 05.11.2020
- **fix**: Minor Fixes

#### V.1.4.0 - 04.11.2020
- **new**: Added customizer function to retrieve all registered image sizes.
- **fix**: Minor Fixes

#### V.1.3.9 - 02.11.2020
- **support**: Woo Add To Cart Module: Fire the native **adding_to_cart** and **added_to_cart** events on single pages so other cart plugins can also listen to them and perform actions.

#### V.1.3.8 - 30.10.2020
- **fix**: Fix issue with touch events on mobile
- **fix**: Minor CSS Fixes
- **update**: Jquery Touch Library

#### V.1.3.7 - 26.10.2020
- **fix**: Fix issue with the "Ajax add to cart" option not being applied correctly
- **new**: Added this changelog tab within XT Framework Panel

#### V.1.3.6 - 23.10.2020
- **new**: **Pro** Added new **Cart Header Message** option. Can be used to display promo messages.
- **new**: **Woo Add To Cart** : On single product pages, make the scroll up to **Added to cart notice** optional!
- **new**: **Woo Add To Cart** : Enable Disable Ajax add to cart on shop or single product pages
- **new**: **Woo Add To Cart** : Added Redirect options (to cart, to checkout, to custom page) after add to cart.
- **fix**: Some themes were not showing the "Added to cart" notice on single pages when Ajax add to cart is enabled.
- **update**: Moved the option **Force showing add to cart button on shop page** to the **Woo Add To Cart** since it will be shared with other plugins.
- **update**: Moved the option **Hide "View Cart" Link after add to cart** to the **Woo Add To Cart** since it will be shared with other plugins.

#### V.1.3.5 - 21.10.2020
- **new**: Added shared module **Woo Add To Cart**

#### V.1.3.4 - 14.10.2020
- **fix**: Minor fixes

#### V.1.3.3 - 07.10.2020
- **new**: XT Framework System Status will now show info about the active theme as well as XT Plugin templates that are overridden by the theme. Similar to woocommerce, it will now be easier to know which plugin templates are outdated.

#### V.1.3.2 - 14.08.2020
- **Update**: Update Kirki Framework to v3.1.5
- **fix**: Fixed issue with customizer fields being hidden on WP v5.5

#### V.1.3.1 - 16.07.2020
- **fix**: Minor fixes

#### V.1.3.0 - 03.04.2020
- **update**: XT Framework update v1.1.3, better media queries handling

#### V.1.1.1 - 18.02.2020
- **update**: XT Framework update
- **fix**: Bug fixes

#### V.1.1.0 - 09.01.2019
- **Initial**: Initial Version
- **enhance**: All XT Plugins will now appear under "XT Plugins" menu.
