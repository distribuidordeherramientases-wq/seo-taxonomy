=== TaxoCommerce Database Lite ===
Contributors: davidperezmartorell
Tags: database, cleanup, maintenance, sql, export
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Clean WordPress database residue and export content and taxonomy tables.

== Description ==

Database Lite is a standalone database maintenance tool. It does not require WooCommerce, TaxoCommerce Core, a license, an account or an external service.

* 17 read-only indicators, including optional WooCommerce and Action Scheduler tables.
* Ten explicitly confirmed cleanup actions: revisions, old auto-drafts, public content in Trash (excluding media and orders), spam and trashed comments, expired transients, and orphan post, comment, term and user metadata.
* Download SQL schema and data for posts, postmeta, terms, term_taxonomy and term_relationships, individually or together.
* Integrated user manual and read-only functionality check with JSON report.
* No background operations, external data transfer, usage quotas or purchase requirements.

Cleanup is permanent. Make a complete hosting backup before performing deletions. Each request processes up to 100 candidates to reduce server load; repeat without a total limit. Auto-drafts must be older than seven days. Optional missing tables are reported as not applicable. Global user metadata in multisite requires network administrator permission.

The SQL export is a content/taxonomy export, not a complete backup or a consistent snapshot during concurrent writes. Keep exports private, verify the final EXPORT COMPLETE marker, and use an isolated database if importing manually. The plugin does not restore databases.

== Installation ==

1. Install the plugin with the native WordPress plugin installer.
2. Activate TaxoCommerce Database Lite.
3. Open Database Lite in the main WordPress menu.
4. Run the functionality check and read the user manual before performing cleanup.

== Frequently Asked Questions ==

= Does Lite require WooCommerce or Core? =

No. Optional indicators are available when the corresponding tables exist.

= Is there a total cleanup or export limit? =

No. Cleanup uses bounded requests for reliability, and the five content/taxonomy tables can be exported in full.

= Is this a full backup tool? =

No. Use your hosting backup service for the entire database and files.

= Can I use Pro instead? =

Yes. The separate optional Database Pro edition contains additional advanced maintenance, SEO data checks and table exploration tools. Lite does not require Pro and contains no locked premium execution paths.

== Changelog ==

= 0.1.1 =
* Document the narrowly scoped Plugin Check false positives for fixed internal SQL templates with prepared arguments; verify all metric and cleanup predicates, allowed identifiers and rejection of unknown keys. No change to queries, database writes, permissions, data or cleanup behavior. Issue #3168.

= 0.1.0 =
* Initial independent Lite release: 17 indicators, ten cleanup actions, five-table SQL export, user manual, functional Autocheck and corporate header. Issue #3050.
