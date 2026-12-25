=== TaxoCommerce Redirects Lite ===
Contributors: davidperezmartorell
Tags: redirect, redirection, seo, 301, 302
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent WordPress 301/302 redirect manager without visitor tracking or usage statistics.

== Description ==

Redirects Lite provides a standalone way to create and manage URL redirects on your own WordPress website. It does not require WooCommerce, TaxoCommerce Core, Redirects Pro, a license, an account or an external service.

= Key Features =

* Create, edit and delete permanent 301 and temporary 302 redirects for URL paths on the current site.
* Validate origins and destinations, prevent duplicate origins, self-redirects and cycles, and resolve chains towards their final target.
* Search and review rules in the WordPress administration menu, under Redirects Lite.
* Import existing redirect rules and export them as JSON; the export format is compatible with the rules array from Redirects Pro.
* Store rules in an independent WordPress database table.
* No visit counters, hit timestamps, traffic statistics, analytics services or tracking requests.
* Lite is not registered as a submenu of TaxoCommerce Core; the interface follows WordPress's administrator locale. Bundled catalogues cover Spanish, English, French, German and Dutch; official WordPress language packs take precedence.

= Redirect safety and data =

Only 301 and 302 status codes are accepted. Redirect origins and destinations must stay on the same website; paths used by WordPress administration and the site root cannot be redirect origins.

Lite and Pro have independent rule tables and separate administration pages. Installing Lite does not copy, delete or migrate Redirects Pro rules. To transfer rules between editions, export a JSON file in one edition and import it into the other after reviewing it.

If both editions are installed and Redirects Pro is enabled with a ready database table, Lite does not serve redirects. The administrator must decide which edition to use. Do not remove the old plugin or delete its data until you have verified your rules and tested redirects.

== Installation ==

1. Upload the taxocommerce-redirects-lite plugin folder through the WordPress plugin installer.
2. Activate TaxoCommerce Redirects Lite.
3. Open Redirects Lite in the main WordPress administration menu.
4. Create a 301 or 302 rule using an origin path and a destination path within your site.
5. Check the redirect in a browser before relying on it in production.

== Frequently Asked Questions ==

= Does Lite require TaxoCommerce Core or Redirects Pro? =

No. It works independently, including its menu, data storage and redirect engine.

= Does it collect redirect statistics? =

No. Redirects Lite neither records visitor hits nor displays usage reports.

= Can Lite import a Redirects Pro backup? =

Yes. It reads rules in the redirects array of the compatible JSON format. It validates each rule, skips conflicts and never changes an existing rule during the import.

= Can I use Lite and Pro on the same website? =

Both plugins are technically separate. When the Pro engine is enabled and its redirect table is ready, Lite does not process live redirects. Keep the two rule sets consistent when changing editions.

== Changelog ==

= 0.1.7 =
* Remove the unused Domain Path header while retaining bundled language catalogs loaded directly by the plugin. Validate upload metadata field by field and document the narrow PHPCS exception for the PHP upload superglobal. Add CLI regressions for malformed metadata. Issue #3791.

= 0.1.6 =
* Harden shared origin and destination validation for manual rules and JSON imports. Reject HTML, encoded markup, malformed paths and unsupported input types before storage; validate upload metadata and JSON structure. Issue #3791.


= 0.1.5 =
* Move the standalone CLI regression harness outside the installable plugin directory and run it from the repository quality workflow. This prevents test shims and temporary filesystem fixtures from being scanned as plugin runtime code. No redirect behavior, data or translations changed. Issue #3767.

= 0.1.4 =
* Resolve Plugin Check findings in the standalone regression harness: add direct-access protection, use fixed non-output exception messages, and document narrowly scoped PHPCS exceptions for CLI-only WordPress shims and fixture operations. Document the established plugin namespace. No changes to redirect behavior or data. Issue #3765.

= 0.1.3 =
* Update the standalone CLI smoke-test harness after Plugin Check review: escape exception messages and scope PHPCS exceptions to temporary fixture filesystem calls used only without a WordPress bootstrap. Include the shared TaxoCommerce administration header. No changes to redirect rules, storage or runtime redirect behavior. Issues #3760 and #3763.

= 0.1.2 =
* Bundle 47 gettext keys (235 translations) in ES, EN, FR, DE and NL, including administrative controls, validation notices, JSON import results and the plugin description. Load the WordPress request locale at init, prefer official language packs, and support regional fallback. Add offline gettext and locale regression. No redirect, rule, database or settings changes. Issue #3209.
* Validate administrator capability and nonce at the import upload boundary; document why rule writes do not use a cache. Standardize the Installation heading. Addresses the five Plugin Check warnings and readme observation without changing redirect rules or storage. Issue #3209.

= 0.1.1 =
* Fix PHP parsing error that prevented plugin activation when validating JSON upload. Issue #3201.

= 0.1.0 =
* Initial independent Redirects Lite package: 301/302 rule manager, import/export, safe rule validation and top-level WordPress menu without usage analytics. Includes WordPress.org metadata and release documentation. Issues #3189 and #3196.
