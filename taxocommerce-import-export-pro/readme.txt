=== TaxoCommerce Import-Export Pro ===
Contributors: davidperez
Tags: import, export, csv, woocommerce, batch
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.1.12
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Independent CSV batch import and export for WordPress and WooCommerce.

== Description ==

TaxoCommerce Import-Export Pro includes its own native CSV engine derived from Lite. Lite, Core and the original Import-Export plugin are not required. Each direction has separate blocks for pages, products, WordPress categories, posts, product categories, post tags and product tags.

= Features =
* Product exports share an exact category filter and publication status. The detailed CSV adds `attributes_detail_json` (all local/global attributes and actual values, read-only analysis column); standard CSV retains the existing schema. Download the previous CSV before replacing either mode.
* Filter product and page CSV exports by publication status. For pages, scheduled and trashed records can also be exported explicitly; the default scope remains published, draft, pending and private. The selector stays visible during and after a job; once completed, download the result and directly archive and generate another filtered CSV. Other content blocks remain unchanged.
* One or multiple CSVs per fixed content block; explicit batch upload and selected-file summary, up to 20 per submission in natural filename order.
* Automatic field recognition within the chosen fixed content type, create/update by native identity, read-only preflight of the entire queue and explicit write confirmation.
* External/affiliate product CSV: explicit simple-to-external update with valid HTTPS external_url, optional button_text, native WooCommerce CRUD. Other type changes are not allowed; prices, categories, images and publication state remain unchanged unless mapped. Use update-only with sku (or slug).
* Public scalar custom fields, compatible WooCommerce attributes, virtual/downloadable products, optional existing taxonomy and image relationships.
* Resumable, bounded exports of the complete compatible schema of each content block, without field selection, with private output and authorized download.
* Five adaptive workload profiles, local PHP CPU/memory/time measurements, one site-wide worker lock, pause/resume and explicit recovery after an interrupted chunk.
* Browser-assisted execution and native WP-Cron continuation when the host supports it.
* Last five archived job summaries per administrator, direction and content type; per-file status and row errors.
* Own header, release history, functionality check, static code check with JSON report, user and technical manuals.

= Limits =
30 MB and 25,000 records per input file; 100 MB combined upload and export output. PHP and hosting limits may be lower. An owner-only private temporary directory is required; PHP uploads are copied as private data without Media upload filters. Maximum 1024 columns and 128 KiB of CSV header. Jobs are not transactional backups; changes already saved are not rolled back by archiving. Related terms and images must already exist in the destination. The first Pro edition does not migrate child variations, orders, customers, binary Media, protected/serialized metadata or legacy proprietary CSV schemas. The original plugin is preserved for its existing advanced workflows.

== Installation ==

1. Install and activate WooCommerce.
2. Download the independent Pro ZIP from its Core extension card when available, then use the native WordPress ZIP upload and activate it. Core is not required for manual installation.
3. Open Import-Export Pro under TaxoCommerce Core when Core is active, or from its own WordPress admin sidebar entry otherwise.
4. Use a small CSV and review preflight before confirming a large import.

== Frequently Asked Questions ==

= Does Pro require Lite or Core? =
No. Pro includes its own engine and isolated settings, jobs, actions and header. Core integration is optional: the active edition registers its own extension card and submenu when Core is present.

= Can I close my browser? =
WP-Cron may continue active jobs if the host invokes it and private temporary files remain available. Without working cron, keep the browser open or return to the job to continue.

= Does the CPU control set a server-wide CPU percentage? =
No. It adapts row batches and pacing to the PHP worker's CPU, memory and time.

= Does Code Check replace official Plugin Check? =
No. It performs bounded local static checks and reports findings. Official Plugin Check and real functional testing remain necessary.

== Changelog ==

= 0.1.12 (2026-12-22) =
* Allow repeated CSV identities to proceed only when they resolve to the same existing WooCommerce product; keep rejecting ambiguous duplicates and preserve create-or-update behavior. Issue #3768.

= 0.1.11 =
* Category filtering for both product export modes and complete attribute detail. Issue #3553.


= 0.1.9 =
* Register technical Core metadata without gettext; skip bundled translation preload on ordinary storefront requests. Preserve admin menus, CSV jobs and existing catalogs. Issue #3433.

= 0.1.8 =
* Add optional country_code to CSV import/export for pages, posts, products and both category types, using only the existing market metadata. Recognize pais_origen and country aliases, validate two-letter codes, preserve missing/blank cells, use native permissions and WooCommerce CRUD. Issue #3402.

= 0.1.7 =
* Add a publication-status filter to page CSV exports, including explicit scheduled and trash filters. Preserve the existing default scope, the product filter, permissions and native CSV schema. Keep the chosen page filter through resumed batches and history; allow direct replacement only after completion. Issue #3256.

= 0.1.6 =
* Keep the WooCommerce product status selector visible even when a previous export job exists. While active or paused, lock the selector and keep the original filter immutable. Once finished, enable direct creation of a new filtered CSV, with explicit archive of the previous result; preserve the old download until the replacement checkpoint is valid. Validate ownership, token, permissions and allowed status; preserve the selected scope in history. Existing import jobs, other export types, Lite and native CSV fields are unchanged. Issue #3178.

= 0.1.5 =
* Restore the product publication-status filter (all existing supported states, published, drafts, pending and private). Preserve all other export and import blocks, fields, permissions and native APIs. Persist the filter across resumable batches and keep pre-existing jobs compatible. Include translated labels and manual instructions, with regression tests. Issue #3178.

= 0.1.4 =
* Complete the 18 remaining user and technical manual gettext keys in five locales (90 additional entries). All 313 extracted keys are now translated per locale (1,565 entries). Remove the outdated hardcoded version from the architecture paragraph, preserving the technical requirements and instructions. Recompile five independent MO catalogs and verify full POT/PO/MO key coverage and translated manual headings. No change to CSV processing, job states, permissions, data, or the Lite/Pro feature separation.

= 0.1.3 =
* Add independent POT and five PO/MO catalogs (es_ES, en_US, fr_FR, de_DE, nl_NL), 295 of 313 extracted gettext keys per locale (1,475 entries). Reuse equivalent Lite and Ticketing translations at build time only; translate Pro batch controls, workload profiles, validation and errors, native field labels and code-check messages. Localize functionality check result labels and correct one misleading Lite reference in a Pro error. Preserve CSV keys, job states, limits, permissions and all six Pro tabs. Leave 18 manual strings for the next translation review. Test compiled catalog integrity and use dynamic release metadata in existing tests.

= 0.1.2 =
* Explicit batch import controls and selected-file summary. Optional Core catalogue and submenu integration without a required dependency.
* Distribution: verified local ZIP available through Core's package repository on authorized test sites.

= 0.1.1 =
* Export all compatible fields per block without selection; private multi-file CSV upload without Media filters and clearer per-file errors.

= 0.1.0 =
* Independent Pro edition with fixed content blocks, multi-file import, resumable export, workload control, history, code check and manuals.
