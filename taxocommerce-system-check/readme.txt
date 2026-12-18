=== TaxoCommerce System Check ===
Contributors: davidperezmartorell
Tags: diagnostics, security, performance, maintenance, monitoring
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.71
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent WordPress, PHP and server diagnostics with administrator-controlled checks and reports.

== Description ==

TaxoCommerce System Check helps administrators investigate their WordPress installation without requiring any other TaxoCommerce plugin.

= Key Features =

* Inspect WordPress, PHP, hosting and server configuration from the administration area.
* Monitor bounded live PHP execution observations (family AJAX/admin-post, Action Scheduler and Cron), separately from persisted job states and merely scheduled tasks. Identify responsible plugin from registered callbacks, or mark inference/unknown. Stop supported Suppliers Stock and Images background jobs through their own APIs, while preserving all existing cancellation protections. In-flight PHP requests cannot be killed, and uninstrumented third-party jobs are not represented as fully covered.
* Run System Check's own functionality and code checks, review findings and export JSON reports.
* System > Unused code: manually audit functions and methods of the active TaxoCommerce family, searching PHP reference locations across WordPress core, active plugins, MU-plugins and the active/parent themes. Inactive plugins are excluded, with their count reported separately. Start a new scan after upgrading from an all-installed snapshot; downloaded historical JSON remains unchanged. Five browser-driven speeds, pause/resume, paginated review candidates, explicit coverage and JSON. No automatic deletion or scheduling; no proof of dead code.
* Storage > read-only folder inventory: logical sizes, file/directory/symlink counts and estimated inodes for uploads, images (including thumbnails), plugins, themes and other wp-content directories. Manual browser-driven batches, five speeds, pause/resume, partial coverage and two-level folder totals. Excludes database and other hosting-account usage; no deletion or automatic scanning.
* Review storage use and explicitly delete only listed, known disposable JSON/JSONL and rotated diagnostic logs older than 30 days. The bounded analysis distinguishes protected files; multisite remains read-only. No automatic JSON cleanup. Optional debug-log rotation in Storage is off by default; configure the maximum size and retained copies, then run manually or hourly via WP-Cron. A verified private archive directory on the same filesystem is required. No changes to debug settings or shared logs.
* Run optional, bounded HTTP URL audits only when explicitly started by an administrator.
* Run a one-click sample of anonymous public navigation against configured language and native menus; optional market metadata enriches the sample. Advanced administrator-defined rules remain available. No other TaxoCommerce plugin is required.
* When other TaxoCommerce plugins are active and registered by TaxoCommerce Core, run their available individual checks or use "Check all plugins" to process them sequentially, with progress and individual logs.

Checks are administrator-initiated and generally read-only. Periodic diagnostics, post-update checks and automatic email or visual dispatch are not scheduled. Interrupted HTTP scans require manual resumption; the explicitly enabled log rotation remains optional. A job cancellation or another explicitly selected administrative action may change its corresponding queue state. System Check does not silently execute the checks of other plugins or alter WooCommerce products.

= External availability (optional) =

The System > Availability and performance tab reads saved samples only. Configure a trusted external collector using the existing signed REST endpoint. This repository includes an optional manually dispatched GitHub Actions workflow with explicit enable variables and encrypted pending samples retained outside the hosting. No periodic collection is scheduled. Chart coverage uses nominal five-minute buckets, not an uptime guarantee. Configure a trusted HTTPS webhook for notifications and recovery if desired. Keep the HMAC secret private; rotating it or changing the target requires an explicit reset of the selected external queue. No third-party requests are initiated by WordPress when this tab is opened.

== Installation ==

1. Upload the standalone `taxocommerce-system-check` ZIP through Plugins > Add New > Upload Plugin, or install it from the WordPress plugin directory when available.
2. Activate the plugin, then open System Check in WordPress administration.
3. Run the system diagnostics or System Check's own Autocheck to inspect the local installation.
4. If TaxoCommerce Core is also installed, use Plugin Validation for the active family modules that Core registers.

== Compatibility and optional integrations ==

* Standalone: System, PHP and WordPress diagnostics, local functionality/code checks, HTTP URL audits and available WP-Cron/Action Scheduler process information. No TaxoCommerce Core installation is required.
* Optional TaxoCommerce Core: provides the active family-module inventory used to launch available checks in those plugins. Each plugin's own functionality and code checks remain its responsibility.
* Optional WooCommerce and Action Scheduler: their specific data or jobs are shown only when available. They are not required for the independent WordPress/server checks.

The built-in code review is not the official WordPress Plugin Check. The family-wide run is driven by the administrator's browser; a closed or inactive tab does not keep running an independent PHP background worker.

== Privacy ==

System diagnostics may include configuration, URLs and error details; treat exported JSON and logs as potentially sensitive. No diagnostic report is automatically sent to the developer. Optional notifications require an administrator-selected destination. An HTTP URL audit sends requests to the URLs selected by the administrator and must respect hosting limits.

== Frequently Asked Questions ==

= Does it require TaxoCommerce Core? =

No. Core is optional and enables the active-family plugin inventory for combined checks; System Check's own diagnostics work without it.

= Does "Check all plugins" run checks on every WordPress plugin? =

No. It runs the available checks of the active TaxoCommerce modules registered by Core, not arbitrary third-party plugins.

= Does System Check run an official Plugin Check inside WordPress? =

No. Its local source checks and reports are separate from the official Plugin Check used in the development and release pipeline.

== Changelog ==

= 0.2.71 =
* Procesos consulta el estado real de los escaneos de Images, incluidos los huérfanos, y solicita la parada por identificador de ejecución. Conserva compatibilidad con versiones anteriores.

= 0.2.70 =
* Stop storage inventory and self Code Check from Processes; generation-bound server-side stop markers prevent a late checkpoint from restarting them. No OS process termination. Issue #3692.

= 0.2.69 =
* Show a single visible Media size (images including thumbnails) above the existing storage inventory, using its saved image-byte total and updating from the same batches. Display an unmeasured dash, not a false zero; clarify the existing analysis button. No new scanner, data changes, automatic tasks or changes to cleanup. Issue #3639.

= 0.2.68 =
* Add a separate, read-only on-demand storage inventory: measure logical bytes, files, directories and symbolic links in configured WordPress uploads, plugins, MU-plugins, themes and other wp-content folders without double-counting nested roots. Show image files including thumbnails, other uploads, inclusive two-level folder breakdowns and estimated inode counts; disclose hardlinks, omissions, scope and limits. Browser-driven bounded batches with five speeds, explicit pause/resume, private expiring per-user/site state and stale-cursor protection. Multisite scans only current-site uploads. Preserve the existing cleanup and log rotation unchanged; no filesystem writes or deletion, no scheduled scans. Issue #3623.

= 0.2.65 =
* Second cleanup 1/5 (#3493): physically remove 12 unreferenced legacy views and helpers (421 function-definition lines) from core validation and diagnostics reporting. Retain the historical validation entry point for compatibility, active validation and manual diagnostics, JSON/PDF exports, recommendation groups, text matching, PHP inventory, translations, scheduling and stored data. Add isolated bootstrap and family-wide source-reference regression; no new runtime work.

= 0.2.64 =
* Limit manual unused-code reports to active TaxoCommerce definitions and active plugin reference roots; keep WordPress, MU-plugins and active/parent themes. Record the excluded inactive plugin count and explicit schema 2 scope; start a new analysis after upgrading instead of resuming an old all-installed snapshot. Static references are not execution measurements, and inactive consumers require separate review before code removal. Reuse the exact one-time WP-Cron migration to retire five historical empty-argument Scrappers hooks only when neither its owner nor a registered callback is active. Preserve Google Trends, all unrelated jobs, Action Scheduler, research data and optional log rotation. No new scheduled job or automatic diagnostic. Issue #3485.

= 0.2.63 =
* Cleanup 4/6 (#3391): retire exact orphaned legacy WP-Cron hook/argument pairs only once per site, on the actual Cron bootstrap after callbacks are registered. Verify scheduled events, preserve registered callbacks and all unrelated arguments/jobs, record removal/absence/failure, and never retry indefinitely. No new schedule, no Action Scheduler or stored business-data changes. Preserve active standalone workers and log rotation.

= 0.2.62 =
* Cleanup 2/6 (#3426): build the semantic category variant index once per diagnostic, preserve matching scores, tokens and tie order, and avoid repeated exhaustive category normalization per product. Store the latest explicitly collected SQL audit without autoload, retain existing history, and render the benchmark and export from the saved audit. Basic database metadata remains readable. Add equivalence, operation-count and passive SQL regression tests.

= 0.2.61 =
* Cleanup 1/6 (#3426): remove obsolete post-release scheduling, periodic reports, automatic email/visual dispatch and the permanent HTTP watchdog. Clear only exact retired schedules owned by this plugin; preserve manual HTTP batches, manual resume, saved reports, signed external ingestion and optional debug-log rotation. No implicit full server, semantic or sitemap check when reading missing snapshots. Report panels no longer build live exports on opening. External collector workflow is manual. Add regression tests for the policy, Autocheck functionality and code check, and localize the changed controls in five languages.

= 0.2.60 =
* Complete 30 missing gettext keys for the Unused code tab, descriptions, controls, progress, report and guide in ES/EN/FR/DE/NL (150 translations); rebuild the five MO files and preserve all previous entries. Add a catalog regression. No audit engine, saved state, JSON identifiers or scheduling changes. Issue #3434.
* Plugin Check compatibility: retain the verified same-device atomic log rename (no copy/delete fallback), correct its specific PHPCS exception and align the tested WordPress version with the 7.2 preflight activation.

= 0.2.59 =
* Remove unnecessary gettext and deferred callback from optional technical Core registration. Keep diagnostic engines, administrative translations and Coherence recovery intact. Issue #3433.

= 0.2.58 =
* Recover manual Coherence checks after connection loss or page reload: retain the administrator's checkpoint, persist pause/resume/stop and protective HTTP pauses, retry idempotent steps with bounded backoff and request timeout, display last activity, and never auto-start when opening the tab. Preserve completed results, reject stale tokens and prevent duplicate or replacement runs. No new cron or changes to sample rules. Issue #3431.

= 0.2.57 =
* Add System > Unused code (#3400): manually index PHP functions and methods of installed TaxoCommerce plugins, including inactive editions, using WordPress plugin discovery and the existing token parser. Search reference locations across all installed plugins, MU-plugins, WordPress core and active/parent themes; separate direct calls, callbacks, ambiguous names, existence guards, recursion, tests, inactive consumers and observed runtime callbacks. Five browser-driven speeds, pause/resume, paginated results, coverage/omissions and administrator/site-scoped expiring JSON. Bounded source reads, no code execution, deletions, cron or mandatory Core dependency. Candidates are not proof of dead code; dynamic calls and unscanned consumers require review.

= 0.2.56 =
* Optional WordPress debug-log rotation in Storage, disabled by default. Configurable 5–50 MiB threshold, 0–10 retained copies, hourly WP-Cron or explicit manual check. Private same-device archives, no copying/truncation, exact file containment and reference checks, serialized operations and verified archive removal. No changes to PHP/WordPress debug settings, third-party logs or JSON cleanup; multisite read-only. Report rotated and removed bytes separately. Disable schedule on deactivation. Refs #3360.

= 0.2.55 =
* Add explicit, bounded storage inventory and reviewed cleanup of unreferenced Auditor JSONL reports, completed import JSON diagnostics and rotated WordPress logs older than 30 days. Protect active reports, original CSVs, feeds, learning data, current logs and unknown files. Administrator-only POST, nonces, expiring per-user/site manifest, path and identity revalidation, multisite read-only, real deletion results and independent fixture tests. No automatic cleanup. Issue #3346.

= 0.2.54 =
* Add 36 purchase simulator gettext keys in each of ES, EN, FR, DE and NL (180 translations): shipping estimates, tax and stock checks, payment and funnel measurement limitations, access messages and diagnostics. Preserve the 743 existing keys, rebuild the five MO files and extend the catalog regression. No checkout, order, stock, tax, payment, tracking, diagnostic logic or data changes. Issue #3221.

= 0.2.53 =
* Add 53 Code Check gettext keys per locale (265 translations in ES, EN, FR, DE and NL), including findings, remedies, severity sections and diagnostic summaries. Preserve all 690 existing entries, rebuild five native MO catalogs and verify POT/PO/MO agreement. No diagnostic logic, settings or data changes. Issue #3212.
* Document the specific bounded taxonomy sample (maximum 12 category roots and 20 IDs per query, no found-row count) at the flagged line for Plugin Check. Preserve its query and exclusion behavior. Refs #3212.

= 0.2.52 =
* Add one-click automatic coherence sampling by configured market and public content type, native menu evidence, coverage gaps and external product exclusion. Preserve manual mode and fix nonce verification structure (#3176).

= 0.2.51 =
* Add administrator-defined coherence checks of sampled public HTML, language, menus and market selectors; bounded same-site requests, temporary JSON and explicit limitations (#3173).

= 0.2.50 =
* Complete the integrated user and technical documentation for the optional external HTTP monitor (0.2.49, issue #3096): read-only views, coverage, signed ingestion, bounded history, recovery, actual crawler-access limits and verification. Documentation only; no monitor activation, diagnostic or route change. Refs #3155.

= 0.2.49 =
* Expose stored external availability and latency charts, incident observations and coverage without triggering diagnostics; restore signed ingestion, bounded daily history and read-only functional monitor check. Optional GitHub Actions collector with encrypted pending records, backoff and alerts; requires explicit administrator configuration.

= 0.2.48 =
* Adaptive checkout diagnostics: select actual WooCommerce countries/states, resolve unambiguous region names, distinguish virtual/downloadable products and logistics requirements, retain both independent reports, and identify the installation. No commercial actions. (#3086)

= 0.2.47 =
* Rehearse a one-product basket with a configured test destination, stock, local taxes, native simple shipping quotes and partial payment settings. All browser, order and analytics actions remain unexecuted. (#3067)

= 0.2.46 =
* Add the first non-invasive purchase simulator diagnostic: configured pages, selected product readiness, checkout and shipping settings, explicit unexecuted real funnel steps, and JSON evidence. No orders, cart, remote requests or analytics events. (#3047)

= 0.2.43 =
* Add an administrator-triggered sequential "Check all plugins" action for active TaxoCommerce modules registered by Core; retain individual logs, reports and JSON exports.

= 0.2.42 =
* Improve per-plugin results, progress, errors, execution logs, cooperative Stop/Resume and visibility of browser-driven checks in Processes.

= 0.2.41 =
* Add per-plugin diagnostics and detailed native functionality/code results with independent reports.

For the complete version history, see the bundled `CHANGELOG.md` and `changelog.txt`.
