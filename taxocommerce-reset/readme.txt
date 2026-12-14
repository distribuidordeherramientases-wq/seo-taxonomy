=== TaxoCommerce Reset ===
Contributors: davidperezmartorell
Tags: reset, staging, media, database, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Selective data reset for explicitly authorised WordPress test sites.

== Description ==

Read-only inventory of WordPress content and local database tables. Select content, WooCommerce orders, customer-only accounts, taxonomies, Media and auxiliary data tables. Preserves WordPress configuration, administrators, installed plugins, themes and table definitions. Explicit backup and target confirmation required. No deletion on activation. No multisite destructive support.

== Installation ==

Install and activate, then open Tools > TaxoCommerce Reset. Configure the WordPress environment as staging or explicitly authorise the test home URL in wp-config.php. Backup before reset. Do not use on production.

== Changelog ==

= 0.2.0 =
* Explicit fast test-site reset: transactional bulk SQL for complete content groups, larger file and auxiliary batches, protected configuration and safe mode switching.

= 0.1.1 =
* Avoid early translation loading; allow the original administrator to recover an already-running reset without losing the approved selection.

= 0.1.0 =
* Initial independent plugin: inventory, selective reset, bounded server jobs, manuals and read-only checks.
