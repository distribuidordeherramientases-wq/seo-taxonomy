=== TaxoCommerce Social ===
Contributors: davidperezmartorell
Tags: social-media, scheduling, pinterest, publishing, calendar
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.30
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage authorized social connections, publication templates and a content calendar.

== Description ==

Choose the administration language in Users > Profile. Bundled catalogues cover Spanish, English, French, German and Dutch, including regional variants; official WordPress language packs take priority. This release covers calendar, delivery notices, diagnostic controls, the complete user manual and its index. The technical manual body and historical diagnostic text remain in Spanish.

Version 0.1.26 prevents mass publication after a delayed WP-Cron run. Social permits one remote publication attempt per provider per WordPress calendar day, including manual sends; failures and uncertain responses consume that day's turn. Jobs from earlier days are not replayed automatically. Existing agenda dates and content are retained for deliberate replanning; independent campaign scheduling is not changed.

Version 0.1.25 adds visible green published, red failed and blue scheduled status badges beside social publication entries. Unconfirmed responses remain separate. Reports and read-only Autocheck show counts and failure percentages by network; the percentage excludes unconfirmed and future schedules. Calendar reads existing history without sending new posts or retrying overdue jobs.


From version 0.1.24, Social > Reports shows a read-only delivery status for each configured provider: last attempt, last confirmed publication, overdue schedules and overdue WP-Cron events. The CSV history includes attempted-at timestamps, and provider errors remain inspectable. No overdue publications are automatically resent.


TaxoCommerce Social supports optional Facebook, Instagram, LinkedIn, Pinterest and X connections, manual publication planning, CSV-based scheduling and queue/history views.

= Key Features =

* Administration areas: Connections, Templates, Calendar, Auto Test and Manual.
* Auto Test: read-only local and delivery health checks, including overdue WP-Cron events, pending attempts, and per-network publishing confirmations. No remote publishing or network probes; two recent results per administrator are stored for 30 days.
* Two distinct, indexed in-plugin manuals: step-by-step user guide and detailed technical reference for future developers, including architecture, hooks, data models, security and CI.
* Restores CSV import/export controls in Calendar: template, content, agenda and history exports; upload validation and explicit import confirmation. Existing manual publishing controls remain unchanged.
* Existing social settings and publication/schedule tables are reused on migrating sites.
* Dedicated local calendar; offer/campaign planning belongs to TaxoCommerce Campaigns.
* No social account is connected or published to by default. Administrators must authorize a provider and perform the action.

The plugin interacts with selected social network services when an administrator connects an account or starts publishing. External platforms operate under their own access tokens, API quotas and terms; configure only accounts you are authorized to manage.

== Installation ==

1. Install and activate TaxoCommerce Social.
2. Open Social > Connections and authorize only the desired providers.
3. Configure a publication template and inspect your social platform permissions.
4. Test a single scheduled publication before enabling automated operation.

== Privacy ==

Social publishing sends authorized content and associated account data to the selected external social network. Store tokens securely, review provider policies and avoid including personal information in generated posts without permission. Disconnect accounts when the integration is not required.

== Changelog ==

= 0.1.30 =
* Second cleanup 4/5 (#3499): Remove nine unregistered legacy handlers, obsolete admin views and their exclusive status badge, and the no-op campaign time reservation. Keep the current calendar, CSV, provider connections, delivery diagnostics and stored history. Verify removed identifiers across family runtime sources and run functional regressions.

= 0.1.29 =
* Fix LinkedIn OAuth scopes for Community Management and display the specific authorization error. Reconnect LinkedIn after updating if the previous access token was invalid. Existing schedules, templates and other networks are preserved. Issue #3374.

= 0.1.28 =
* Localize the complete user manual and both index sections in five administrator languages using native gettext. Preserve chapter anchors, tables, template variables and CSV identifiers. Update outdated Autocheck count, CSV availability, cancellation and daily publishing limit guidance. Add rendering regression for all exact and regional locales. Technical manual body and historical diagnostic evidence remain pending in #3164. No functional publishing or data changes.

= 0.1.27 =
* Complete native administrative translations for calendar controls, delivery and daily publishing limits, Autocheck notices, Code Check and header. Respect administrator locale variants and official packs; translate the visible plugin description. Preserve all publishing, cron, campaign, account and calendar behavior. Existing literal manual paragraphs and saved Autocheck evidence require separate localization. Issue #3162.

= 0.1.23 =
* Adopt future orphaned WP-Cron events after the legacy plugin is deactivated without duplicating jobs; protect cancelled, paused, and rescheduled events from unintended publication. Data stays in existing tables/options.

= 0.1.22 =
* Compact calendar actions: edit date/time, pause or resume Social schedules, and delete the selected schedule without deleting the post; preserve optional Campaigns ownership.

= 0.1.21 =
* Calendar event-level Edit and Cancel controls with confirmation, strict original-date checks, and optional Campaigns integration.

= 0.1.20 =
* Accept explicit cancellation CSV files through the existing Calendar CSV import button and route safely to the cancellation preview; scheduling CSV remains unchanged.

= 0.1.19 =
* Add a separate exact-match CSV cancellation action with preview, confirmation and protection from cancelling rescheduled entries. No bulk replacement or republishing.

= 0.1.18 =
* Restore independent scheduling, bounded future-event recovery, safe WP-Cron error handling, Pinterest boards:write OAuth scope and five operational read-only Autocheck checks.


= 0.1.16 =
* Restore CSV import/export in the standalone Calendar tab, register secure administration actions, and retain the CSV validation/confirmation steps. Manual schedules and existing records are not modified by this update.


= 0.1.13 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.1.12 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.1.11 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.1.7 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.1.5 =
* Nombre uniforme «Autocheck» y exportación JSON autenticada de los resultados con detalle por prueba.

= 0.1.4 =
* Cabecera administrativa uniforme de TaxoCommerce con nombre, icono y versión visible.
* Compatible sin Core; se conservan los controles, pestañas y permisos existentes.


= 0.1.3 =
* Security and quality: prepared SQL identifiers in Social and Scheduler, verified read-only parameters, documented real-time DB operations and preserved provider connections.


= 0.1.2 =
* Expand the in-plugin Manual into two separately headed, indexed user and future-developer guides with practical procedures and source-grounded technical contracts.
* Clarify that historical CSV backend handlers exist without a visible standalone Calendar CSV screen.
* Keep providers, credentials, existing tabs, scheduler, database and read-only Auto Test unchanged.


= 0.1.1 =
* Add in-plugin Auto Test with 16 safe local checks, two reports per administrator and version-to-version comparison.
* Integrate user and technical manuals without changing existing provider connections, publication or scheduling behavior.
* Add PHP 7.4/8.4 regression test and exclude development tests and FTP state from installable ZIP.


= 0.1.0 =
* Extracted social connections, templates and calendar into a standalone plugin.
* Preserved existing settings and history without deleting them on deactivation.

== Historical origins (monolith; not standalone releases) ==
* [Complete legacy and release history](https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/main/taxocommerce-social) (changelog.txt / CHANGELOG.md).

* Legacy origin: social-network publishing, scheduling and commercial reporting were features of TaxoCommerce SEO before the independent Social plugin; those monolith versions are not Social standalone releases.
* The monolith 2.3.6 and 2.3.9 cycles documented social channels and marketing/reporting connections alongside commercial campaigns.
* Standalone 0.1.0 moved network integrations and scheduled publication into an independent module with its own bootstrap, navigation and Core registration.
* Staging and deployment work subsequently introduced a separate ZIP workflow and reconciled the canonical shared storage used by the former monolith and the new plugin.
* Marketing campaign planning and banners belong to Campaigns, while Social owns its authorised publishing actions; no external-network publication is implied merely by installing the module.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.
