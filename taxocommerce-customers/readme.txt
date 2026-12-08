=== TaxoCommerce Customers ===
Contributors: davidperezmartorell
Tags: woocommerce, crm, customers, contacts, csv
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A private, modular CRM for WooCommerce purchasers and manual contacts, with bulk CSV import/export.

== Description ==

TaxoCommerce Customers is independent of other TaxoCommerce extensions.
It reads paid orders through WooCommerce public APIs (HPOS compatible), including guests, and stores only minimal purchaser identities and CRM fields, not copies of WooCommerce orders. New paid orders update the CRM automatically; existing orders can be synchronized explicitly in small, resumable batches without WP-Cron.

= Key Features =

* Private directory: paid WooCommerce buyers and manually created contacts (email, phone or WhatsApp).
* Customer records: name, company, contact and address details, preferred channel, labels and private notes.
* New contacts do NOT become WooCommerce/WordPress accounts. No emails or WhatsApp messages are sent.
* Exact email is an optional link: a manual contact can become a purchaser while retaining its notes. Names/phones alone are never auto-merged.
* CSV import/export: 5 speeds and bounded chunks; export is assembled in a private temporary server file and streamed in a signed download, never held as one browser Blob.
* WooCommerce retains full ownership of orders, statuses, payments and accounting documents.
* Customer records require the manage_taxocommerce_customers capability. Administrators and shop managers receive it on activation; imports, exports, erasure and private notes use separate capabilities.
* Self-contained TaxoCommerce admin header, two manuals, code autocheck and ES/EN/FR/DE/NL translations.
* Data is never published on the site. No marketing consent is assumed or campaigns triggered.
* Optional product-interest form, disabled by default, using WooCommerce's classic single-product summary hook, optional custom template action or configurable CSS placement. Configure all products or out-of-stock only, title, button, privacy notice and optional separate marketing checkbox. The visitor confirms email ownership before a CRM contact is created or reused.

When TaxoCommerce Core is active, the plugin appears under its family menu; otherwise it has a standalone administrator menu. WooCommerce is optional for manual contacts, but required to discover purchaser orders.

== Installation ==

1. Activate the plugin; private customer, order-link and product-request tables are created using the local WordPress prefix.
2. Open TaxoCommerce > Customers, or Customers when Core is unavailable.
3. Open Customers to add contacts manually or synchronize existing paid WooCommerce orders. New paid orders are discovered automatically.
4. Export a backup CSV before bulk changes, then use the Import / Export tab. Blank CSV values overwrite CRM fields, but anonymized contacts cannot be restored by imports.
5. See User manual / Technical manual and run Autotest. Review your privacy/retention obligations.

= Product form =

Open Customers > Product form. Enter a store-specific privacy notice and title/button text, choose the scope, then enable and save. Use a controlled email account for the first test. The form requires email and explicit product information request; first name is optional. A separate optional marketing checkbox appears only if you configure its text. Only a confirmation email is sent through WordPress wp_mail(); no marketing or stock notifications are sent automatically. Confirmation links expire in 24 hours and require an explicit confirmation click. Unconfirmed records are purged in bounded hourly WP-Cron runs. The request stores product ID, normalized email, timestamps and the exact privacy/purpose/optional consent text. The confirmed contact appears in the existing CRM directory without creating an account; existing contacts are not overwritten. Delete a request to revoke its recorded consent; delete or anonymize a CRM record to remove its linked and pending requests, or use WordPress Tools > Export/Erase Personal Data. WooCommerce purchases are not deleted. Classic WooCommerce themes use the summary hook. Custom templates without this hook can use the optional CSS placement: enter a selector for the element immediately after purchase options; the form is inserted before it using JavaScript and stays hidden if no matching element exists. In out-of-stock mode, an optional selector can identify the theme's stock warning when WooCommerce still reports stock. The public action taxocommerce_product_after_purchase remains available for integrations. Existing forms in other plugins are not removed.

== Frequently Asked Questions ==

= Are guests included? =
Yes, paid guest orders with a valid billing email are linked by exact normalized email. Orders without an email cannot be reliably identified and are skipped.

= Does deleting a contact delete a WooCommerce user or order? =
No. WordPress privacy erasure anonymizes every personal CRM field, keeping only technical linkage and a keyed irreversible digest to prevent reimport from WooCommerce hooks. WooCommerce independently handles order retention. The CRM erase button clears only additional notes/preferences for linked customers; manual contacts without orders may be deleted. Deactivation retains data; to remove the CRM tables entirely, make a verified database backup and remove the tables manually after legal retention review.

= Can a manual contact log in to the shop? =
No. Adding a manual contact does not create a WordPress user account.

= Will an import send marketing messages? =
No. CSV import is purely administrative.

== Changelog ==

= 0.1.4 =
* Remove unnecessary gettext from technical Core registration while preserving all administrative translations and existing behavior. Issue #3433.

= 0.1.3 =
* Add an opt-in product-interest form with configurable title, placement, button, privacy notice and separate optional marketing consent. Confirm email ownership before adding/reusing a private CRM contact; store per-product request and consent snapshots, prevent duplicates, erase pending/confirmed records through CRM and WordPress privacy tools. No user accounts, order, stock or price changes. Native WooCommerce hook and optional configurable CSS placement in custom themes, without modifying or requiring Templates. Issue #3304.

= 0.1.2 =
* Avoid premature text-domain loading when TaxoCommerce Core registers its optional Customers module before the WordPress init hook. Preserves translated descriptions for later administrative requests. Issue #2750.


= 0.1.1 =
* CRM privacy erasure, granular role capabilities, manual resumable buyer sync and streamed private CSV exports.

= 0.1.0 =
* Initial independent customer directory, WooCommerce purchase sync, manual contacts and CSV management.
