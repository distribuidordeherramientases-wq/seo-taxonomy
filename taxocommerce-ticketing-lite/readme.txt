=== TaxoCommerce Ticketing Lite ===
Contributors: davidperezmartorell
Tags: tickets, support, helpdesk, contact, customer-service
Requires at least: 6.7
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Receive and manage support tickets with a simple public form and private replies.

== Description ==

A free, independent support inbox for WordPress, based on the basic workflow of TaxoCommerce Ticketing. No WooCommerce, Core, account, license or external service is required.

* Fixed public form via [taxocommerce_ticket_form_lite] on a published WordPress page.
* Administrator inbox with status filtering, paginated tickets and conversations, replies and status changes.
* Private follow-up link delivered by WordPress email; customers can read and reply on a separate minimal page. No attachment handling.
* Native WordPress email notifications and anti-spam checks.
* User manual, functional Autocheck with temporary test records and JSON report.
* No technical manual, runtime code check, advanced form settings, logs, priorities, assignments or internal tickets.

The plugin stores names, email addresses and ticket messages in its own tables. It never reads or changes the full edition's records. Deactivation retains records. The administrator must manage retention, access, backups and privacy obligations. Private follow-up links are bearer secrets; use HTTPS and exclude the public form page and private endpoints from caches. WordPress mail acceptance does not prove delivery. No mail is sent by Autocheck.

== Installation ==

1. Install and activate TaxoCommerce Ticketing Lite from WordPress.
2. Publish a page containing [taxocommerce_ticket_form_lite].
3. Open Tickets Lite in the main WordPress menu and read the user manual.
4. Run Autocheck and submit a test request using a mailbox you control. Confirm the private email link, reply and status flow.

== Frequently Asked Questions ==

= Does Lite require Pro or TaxoCommerce Core? =
No. Lite is complete for basic customer support and uses its own storage and menu. Pro is a separate optional plugin.

= Can I receive attachments? =
Lite handles text tickets and replies. The complete edition provides private attachments and configurable forms.

= Are emails received by the plugin? =
No. Customers submit requests using the form and reply using the emailed private link. Configure outgoing mail for notifications.

== Changelog ==

= 0.1.1 =
* Document the targeted Plugin Check naming exception for the established DONOTCACHEPAGE cache-plugin interoperability constant. Add regression tests for cache exclusion on published pages containing the Lite form and ensure unrelated pages are unaffected. Preserve nonce protection, private conversations, ticket data and all existing functions. Issue #3168.

= 0.1.0 =
* Initial independent edition: basic public form, private replies, ticket inbox, functional check, user manual, corporate header and history. Issue #3066.
