=== TaxoCommerce Snippets ===
Contributors: davidperezmartorell
Tags: snippets, shortcode, html, reusable-content
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create reusable, safely filtered HTML snippets and insert them anywhere using a WordPress shortcode.

== Description ==

TaxoCommerce Snippets is an independent WordPress plugin. Each fragment has a name, HTML content, active switch, publication state and native creation/modification timestamps. It uses standard WordPress post administration and deletion.

**Important:** Version 0.1.0 accepts safe HTML only. It deliberately does not evaluate arbitrary PHP, CSS or JavaScript stored in the database. WordPress filters markup with wp_kses_post.

No TaxoCommerce Core, Templates, WooCommerce or other plugin is required. If another plugin supports ordinary WordPress shortcodes, such as a header editor, it can reuse the snippet shortcode.

== Installation ==

1. Upload the taxocommerce-snippets directory to /wp-content/plugins/.
2. Activate TaxoCommerce Snippets in the WordPress Plugins screen.
3. Go to TaxoCommerce Snippets > Add New.
4. Save HTML, activate the snippet and publish it.

== Frequently Asked Questions ==

= How do I share a snippet? =
Use [taxocommerce_snippet id="123"] and replace 123 with the ID shown in your admin.

= Does it execute PHP? =
No. For security and WordPress.org compatibility this version only displays sanitized HTML.

= How do I hide a snippet without deleting it? =
Uncheck Active, save, or change its publication status to Draft.

= Does deactivation delete content? =
No. Deactivation retains the posts. Uninstall deletes only the plugin's snippet posts and metadata.

== Changelog ==

= 0.1.0 =
* Initial standalone release: HTML snippet creation, editing, saving, activation, deletion through WordPress, creation/modification dates and shareable shortcode.
* User and technical manuals, read-only Autocheck and regression tests.
