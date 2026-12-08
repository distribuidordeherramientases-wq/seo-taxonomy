=== TaxoCommerce Snippets ===
Contributors: davidperezmartorell
Tags: snippets, shortcode, html, reusable-content
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create reusable HTML snippets with your own shortcode names and compose existing registered WordPress shortcodes.

== Description ==

TaxoCommerce Snippets is an independent WordPress plugin. Each fragment has a name, its own shortcode identifier such as [codigo_para_listar_cosas_], safely filtered HTML content, active switch, publication state and native creation/modification timestamps. It uses standard WordPress post administration and deletion.

**Important:** This plugin accepts safe HTML and allows composition with shortcodes registered by other plugins. It does not interpret arbitrary PHP or JavaScript. It deliberately does not evaluate arbitrary PHP, CSS or JavaScript stored in the database. WordPress filters markup with wp_kses_post.

No TaxoCommerce Core, Templates, WooCommerce or other plugin is required. If another plugin supports ordinary WordPress shortcodes, such as a header editor, it can reuse the snippet shortcode.

== Installation ==

1. Upload the taxocommerce-snippets directory to /wp-content/plugins/.
2. Activate TaxoCommerce Snippets in the WordPress Plugins screen.
3. With TaxoCommerce Core active, open TaxoCommerce Core > Snippets, then select the Add tab. Without Core, open the independent TaxoCommerce Snippets menu and select Add.
4. Save HTML, activate the snippet and publish it.

== Frequently Asked Questions ==

= Where is the administration menu? =
When TaxoCommerce Core is active, exactly one Snippets entry appears below TaxoCommerce Core. The Snippets screen has internal tabs for Fragments, Add, User Manual, Technical Manual and Autocheck. Manuals and Autocheck are no longer separate family menu entries. Without Core, Snippets keeps its native standalone WordPress menu. The native post editor, its data and all existing URLs are unchanged.


= How do I share a snippet? =
Assign an identifier such as codigo_para_listar_cosas_ and insert [codigo_para_listar_cosas_] into any WordPress editor or template that processes shortcodes. The original [taxocommerce_snippet id="123"] remains supported for existing pages.

= Can snippets use other plugin features? =
Yes. Place registered shortcodes from other plugins inside the snippet HTML. Recursive snippet calls are limited. Custom names cannot replace names already registered by WordPress or another plugin.

= Does it execute PHP? =
No. For security and WordPress.org compatibility this version only displays sanitized HTML.

= How do I hide a snippet without deleting it? =
Uncheck Active, save, or change its publication status to Draft.

= Does deactivation delete content? =
No. Deactivation retains the posts. Uninstall deletes only the plugin's snippet posts and metadata.

== Changelog ==

= 0.1.4 =
* Avoid gettext during Core module registration and omit private editor labels from public requests. Preserve snippet shortcodes, menus, editor and stored content. Issue #3433.

= 0.1.3 =
* Fix the TaxoCommerce family navigation: one Snippets menu entry, five internal tabs. Keep native WordPress post CRUD and original URLs. Issue #3423.


= 0.1.2 =
* Place the native Snippets editor, manuals and Autocheck under TaxoCommerce Core when it is active; retain a standalone menu otherwise. Optionally register in the Core family dashboard without adding a dependency. Issue #3413.


= 0.1.1 =
* Add administrator-defined shortcode names, duplicate and external-name protection, and composition with registered shortcodes. Preserve the old ID-based shortcode. Add recursion protection, messages and updated tests/manuals. Issue #3401.


= 0.1.0 =
* Initial standalone release: HTML snippet creation, editing, saving, activation, deletion through WordPress, creation/modification dates and shareable shortcode.
* User and technical manuals, read-only Autocheck and regression tests.
