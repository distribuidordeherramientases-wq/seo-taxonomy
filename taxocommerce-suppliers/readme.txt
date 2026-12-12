=== TaxoCommerce Suppliers ===
Contributors: davidperez
Tags: woocommerce, suppliers, csv, inventory, prices
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.53
License: GPLv2 or later

Supplier catalogue management and a private directory with manual supplier records, even without imported products.

== Description ==

TaxoCommerce Suppliers owns the supplier intake and intermediate supplier catalogue workflow.

= Key Features =

* Bulk selling-price updates: explicit multi-supplier scope, persistent preview and confirmation, adaptive scheduled batches, progress, pause/resume/stop, CSV results and bounded run history. The read-only price export and individual price edits are separate controls.

* Prices CSV: download all matching filtered references, supplier costs and actual stored WooCommerce regular, sale and effective prices, with currency and tax-entry basis. Private persistent bounded export; the existing inventory CSV is unchanged. No recalculation or product changes.

* Price control: preview and explicitly confirm price-only updates for a selected supplier and applied filters, including other pages. Bounded browser-driven batches, no supplier-cost or stock changes, direct-sale products only; store tax-entry basis and current/proposed prices are displayed. Existing default margin settings remain separate.

* Separate affiliate market contexts (for example ES-AF) from original supplier country codes. Explicit acceptance creates external, hidden WooCommerce drafts in the configured default category without direct-sale prices or stock; conflicts require review. Existing ordinary acceptance is preserved. No affiliate product is published automatically.

* **Supplier withdrawal protection:** Discarding a clearly linked supplier record removes a WooCommerce product from sale only when it has no other accepted supplier source. Existing rejected sources also prevent purchases and catalog visibility for positively identified products. Existing orders, own stock quantities and prices remain untouched; accepting a supplier record never republishes automatically. Legacy SKU-only matches are flagged for manual identity review, not automatically removed.


* Supplier management with manually created and imported supplier names, including providers with zero catalogue products, private business/contact/address/lead-time records and free-form notes.
* Bulk CSV import/export of private supplier contact profiles for imported and manually created suppliers, including providers with zero products, with CPU-batched processing and error reporting. Unknown CSV supplier names are not created automatically; deleting a private profile never removes catalogue products.
* CSV supplier imports with an optional default market country for files without a country column, market-safe identity matching and country propagation to WooCommerce. Explicit manual product-source registration remains available.
* User-initiated read-only URL observations using public structured product data.
* Opt-in persistent supplier availability checks for accepted inventory, with five adaptive speed ceilings, 60–120 second ordinary block rests, minimum spacing between requests, pause/resume, provider backoff and optional repetition 24 hours after a completed cycle. Uses WordPress HTTP API to request existing supplier URLs with an identifiable user agent, Action Scheduler or WP-Cron. Only exact structured availability evidence updates the intermediate inventory; ambiguous results preserve the prior values. Direct availability checks use no additional external service or AI.
* Optional WooCommerce stock synchronization within the persistent availability worker: select a supplier and explicitly enable WooCommerce stock updates. Start with one inventory ID; leave it blank for the accepted catalogue of that supplier. Only HTTP 200 with exact identity and confirmed availability is eligible. Linked, published simple products with status-only stock can be marked available or unavailable; local quantity-managed stock, external/variable products, unknown alternative suppliers and uncertain links are not changed. The latest result is stored in availability diagnostics and JSON, with cycle counters. Existing jobs retain their checkpoints; new direct checks and updates share the same filters and worker. Indexed checks use the same local selection but remain provisional and explicit. This stock-only operation changes neither prices nor numeric WooCommerce quantities.
* Read-only link checks use the same persistent worker and safe identity adapter; they also cover non-accepted rows and report observed prices without changing commercial fields. One direct job at a time; the last 30 completed cycle summaries and 100 recent events remain available in diagnostics.
* Optional multi-source indexed availability (Google, Bing and Google Shopping via SerpApi; Google via ScraperAPI), up to five matching references per explicit administrator action, read-only provisional evidence. This diagnostic mode never changes prices or stock and is always manually initiated.
* Optional automatic supplier catalogue plans under Synchronization: configured provider, public domain, optional inventory market, local appointment, frequency, speed, explicit price basis and WooCommerce stock permission. Run now queues behind other active or paused jobs. A legacy repeating job must be stopped before the queue can advance. Direct stock observations can also update verified supplier prices, with same currency, a configured tax basis, known VAT where necessary and price-history snapshots. The same worker can perform limited Google/Bing discovery, verify new candidate product pages directly and insert only pending unlinked rows. No selling price changes, no automatic publication or removal. Current/last progress, stock, price and discovery counters and completed-cycle history are displayed together in Synchronization, with a global JSON report and a separate filtered availability diagnostic. CSV Import is manual only. No plans are enabled by default. Supplier management stores a scan domain/URL and preferred discovery method; new plans prefill these values without changing saved plans or active scans. Legacy private-profile CSVs remain supported.
* Reusable CSV mapping templates.
* Generic canonical CSV import format and price-only update format; no provider templates preinstalled.
* Compatibility with existing regional CSV feed parsing without preloading third-party supplier presets.
* Intermediate inventory with pending, review, accepted, and discarded decisions, including a direct link to the supplier product when available.
* Persistent server-side read-only CSV export of filtered supplier inventory, optionally limited to linked rows, with five batch sizes, cancellation, recovery and authenticated download. Runs through WooCommerce Action Scheduler or WP-Cron; requires working scheduled tasks. Private file retained for 48 hours of inactivity, up to 512 MiB.
* WooCommerce product linking/creation on acceptance.
* Accept checked rows or all applied-filter matches with confirmed count, unattended server batches, progress and stop controls. New products use the usual draft workflow; existing products can be linked or updated. Five adaptive load levels; requires a working Action Scheduler or WP-Cron runner, not an open browser. Up to 100,000 matches per job, with no silent truncation.
* Supplier price correction and optional WooCommerce price updates.
* Append-only supplier and selling-price snapshots, with a read-only history viewer for each inventory row.
* External supplier image references stored without downloading to Media.
* Purchasing view that matches active WooCommerce sales to accepted supplier sources.
* Compatibility with the existing seo_proveedores_productos and seo_supplier_images tables.
* Public service taxocommerce_suppliers_get_sources() for purchasing and other family plugins.
* Full end-user Manual and technical developer reference with separate headings, indexed sections, operating tables, contracts and regression checklist in the Manual tab.
* Read-only, manually triggered Autotest of services, administration hooks, WooCommerce, settings and schema.

Explicitly excluded:
* Unstructured website extraction or bypassing supplier access controls.
* GitHub Actions runners.
* Cloud Run jobs.
* Automatic application of supplier prices to WooCommerce products, or unverified availability from HTTP errors, indexed searches or ambiguous identities.

== External services ==

Optional indexed availability queries send the public product title, URL host/path and search market to SerpApi (https://serpapi.com/) and/or ScraperAPI (https://www.scraperapi.com/). Configure TCSUP_SERPAPI_KEY and/or TCSUP_SCRAPERAPI_KEY in wp-config.php, or reuse the optional site connection (SEO_OJEADOR_SERPAPI_KEY, SEO_OJEADOR_SCRAPERAPI_KEY or existing seo_ojeador_shopping_settings). A separate plugin is not required. No customer data, inventory IDs or supplier URL query strings are transmitted. Google Shopping uses at most two API requests, each other source one, all configured sources at most five per reference (up to 25 API requests per explicit run); API credits may be consumed. The shared synchronization filters are resolved locally before any paid request; the market country follows each inventory reference. These availability diagnostics are manual. Terms and privacy: https://serpapi.com/terms ; https://serpapi.com/privacy ; https://www.scraperapi.com/terms-of-service/ ; https://www.scraperapi.com/privacy-policy/. Search creation dates are not stock observation dates. Results are provisional and not persisted; no stock or price updates.

Separate optional automatic catalogue discovery uses the same SerpApi connection, with an explicit administrator-selected Google and/or Bing source. It sends only the configured public supplier domain, optional public search keywords and search market. One paid search per selected source per cycle (maximum two), with at most 20 candidate URLs verified directly; Google/Bing result counts do not guarantee catalogue completeness. Index results alone never write prices, stock or inventory. Scheduled runs require an enabled plan and functioning WordPress scheduling. The plugin does not contain supplier-specific credentials or preset active schedules. Terms and privacy: https://serpapi.com/terms ; https://serpapi.com/privacy .

== Installation ==

1. Install and activate WooCommerce.
2. Upload and activate TaxoCommerce Suppliers using WordPress Plugins.
3. Open TaxoCommerce Suppliers, then import a supplier CSV or inspect the Inventory tab.
4. The plugin installs its own supplier price history table automatically; history starts at the first captured observation.

== Changelog ==

= 0.2.50 =
* Second cleanup 5/5 (#3501): Remove unused private CSV template mapping method; retain the active template import, validation and mapping engine. Verify removed identifiers and run existing functional regressions.

= 0.2.49 =
* Conservative adaptive supplier pacing: start at level two or below, recover one level after 15 consecutive verified fast same-host responses at a completed block boundary, never exceed the configured ceiling. Ordinary blocks rest 60–120 seconds, retain 2–5 seconds between direct requests and smaller request blocks; slow responses reduce speed. Preserve memory-pressure rests, honor Retry-After and existing long cooldowns, strengthen 429 and access-denied cooldowns, and apply pacing to direct discovery verification too. Add current effective speed and rest to existing JSON diagnostics. No parallel requests, new schedules, provider-specific logic, commercial rule or indexed-source changes. Issue #3378.
* Add collapsed native speed/safety help beside both synchronization speed selectors, fold general schedule guidance, and document adaptive pacing in both manuals. One table is generated from the worker limits; all new text is translated in the five bundled languages, with render and catalogue parity regressions. No configuration or runtime changes in this follow-up.

= 0.2.48 =
* Select a default market country for CSV rows without a country; preserve explicit markets, prevent new countryless references, match by market and propagate known market to WooCommerce without conflicting overwrites. (#3398)

= 0.2.47 =
* Centralize supplier run-now actions, per-supplier schedules, current/last progress, price and discovery counters, and the shared completed-cycle history in Synchronization (#3384). CSV Import remains manual with a navigation link. Targeted stock-only and read-only checks retain their original filters, controls and permissions, distinct from full catalogue plans. Preserve saved plans, queues, checkpoints, schedules, JSON exports and commercial rules. Complete the supplier scan URL/method preference integration (#3361), translations and legacy supplier-profile CSV compatibility tests.

= 0.2.46 =
* Add opt-in automatic supplier catalogue updates (#3345) beneath manual CSV import: per-supplier civil-time schedules, one shared stock worker, run-now queue, 1–7 day intervals, direct confirmed availability and optional guarded intermediate supplier price updates with history (never selling prices). Optional Google/Bing discovery uses one SerpApi query per selected source and at most 20 unique HTTPS candidate paths per cycle; verify a single self-identifying Product and Offer directly before inserting a new unlinked pending row. No automatic publication, removals, indexed commercial writes or access-control bypass. Preserve old jobs, serialize manual CSV catalogue imports and automatic inserts, and expose per-supplier cycle summaries and authenticated JSON. No schedules are installed or enabled by default. This is a bounded discovery pilot, not a complete catalogue feed.

= 0.2.45 =
* Consolidate supplier synchronization (#3324): one persistent direct worker and JSON-LD adapter for read-only checks and explicit availability updates, with the same supplier/market/ID/SKU/product/hierarchy/category filters. Prices remain informational; no price or content writes. Indexed search remains explicit, provisional and bounded. Preserve old job tokens, checkpoints, schedules and safeguards. Show the operation mode, recent observations and the last 30 completed cycle summaries in the diagnostic JSON. Older link logs remain accessible until expiry. Independent per-provider recurring schedules remain a separate enhancement; the installation still runs a single active job.

= 0.2.44 =
* Add explicit optional WooCommerce availability propagation to the persistent worker for any selected supplier. Require HTTP 200, exact matched availability, current committed observation, explicit product identity and permissions. Preserve stock on HTTP errors or ambiguity, skip uncertain alternative sources, unsupported and quantity-managed products; update only the stock status of published simple status-only products using WooCommerce CRUD. Persist latest outcome per reference and cycle counters; old jobs remain inventory-only. No price, quantity, content or publication changes. Issue #3310.

= 0.2.43 =
* Use the existing Synchronization filters for indexed availability searches. Place source controls above the direct HTTP log, resolve at most five matching references locally before any paid search, derive each reference's market from its origin country, preserve explicit source selection and throttle, and display per-reference results. Direct link checks remain available independently. No price or inventory changes. Issue #3241.

= 0.2.42 =
* Expand indexed availability to public reference/title searches, Google Shopping seller details and optional independent ScraperAPI Google Search. One explicit combined check or individual source; bounded requests, per-source HTTP/results/exact matches and timestamps. Ignore only known attribution query parameters, retain variants and market. Never infer stock from missing offers, delivery or other sellers; conflicting signals remain provisional. No price extraction, inventory writes or background paid queries. Issue #3241.

= 0.2.41 =
* Optional single-reference indexed availability pilot in Synchronization via SerpApi Google/Bing. Explicit action may consume quota. Exact URL matching, isolated availability markers, conflicting/unknown results and separate search timestamp; no stock crawl date inferred. No prices, catalogue or WooCommerce writes, no automatic fallback or scheduled external requests. Existing direct synchronization unchanged. Issue #3241.

= 0.2.40 =
* Run filtered mass acceptance unattended on the server via WooCommerce Action Scheduler, with WP-Cron fallback and independent recovery watchdog. Migrate an already confirmed running 0.2.39 job using its existing token, selection and position; paused jobs stay paused. Browser only controls and reads progress. Five adjustable workload ceilings, adaptive batch size and backoff from PHP process CPU, elapsed time, memory and errors; display last and next batch. Preserve native acceptance, permissions, per-row checks and uncertain-write safeguards. Issue #3181.

= 0.2.39 =
* Separate acceptance of checked rows from explicit acceptance of all applied-filter matches. Show the total, snapshot confirmed row identities, and process native acceptance in sequential bounded browser batches with durable checkpoints, progress, pause/resume/stop and per-reference errors. Existing acceptance, supplier markets and other inventory operations remain unchanged. Preserve filters after selected actions. Five-language UI and manuals; no automatic production changes. Issue #3181.

= 0.2.38 =
* Affiliate market filtering, schema migration and safe external draft acceptance (#3167).

= 0.2.37 =
* Defer HTTP 202 responses and transient failures; expose bounded per-reference availability diagnostics and recent events with authenticated JSON download. No WooCommerce stock or price updates.

= 0.2.36 =
* Use a literal prepared SQL projection in the availability worker, preserving the existing fields, filters and behavior.

= 0.2.35 =
* Add opt-in persistent supplier availability checks, five speed ceilings, safe identity validation and guarded inventory-only updates. No automatic WooCommerce stock or price updates.

= 0.2.34 =
* Completed 74 administrative gettext keys per locale in five languages (370 entries), including Code Check, supplier synchronization, inventory states and supplier availability protection. Preserved all previous translations and functional behavior. Issue #3139.

= 0.2.33 =
* Continue inventory exports after navigating away. Persist checkpoints and private CSV; show progress, resume and download in Inventory.

= 0.2.32 =
* Export filtered supplier inventory in batches with optional linked-only scope and safe CSV cells. No product, price or stock changes.

= 0.2.31 =
* Add supplier dropdown and combined inventory, WooCommerce ID, SKU and optional hierarchy filters to URL observations.

= 0.2.30 =
* Add URL observation and explicit manual linking to the existing supplier catalogue. No automatic price or stock changes.

= 0.2.28 =
* Add supplier records manually before importing any catalogue products. Show imported and manual suppliers together with accurate product counts, and include both in private contact CSV import/export. Preserve catalogue, product, price and order data.

= 0.2.27 =
* Private supplier directory CSV import/export for every supplier in Inventory, with progress, five batch speeds, cancellation and validation of exact catalogue identities. A CSV import does not affect prices, stock, products or orders.

= 0.2.26 =
* Supplier management tab discovers actual providers from intermediate inventory, supports private contact/company/address/delivery/notes records, and separates profile deletion from inventory products. Adds an isolated DB table and five-language gettext entries.

= 0.2.24 =
* Link to the supplier's product page directly from Inventory, with safe external navigation and canonical URL fallback. Issue #2610.

= 0.2.23 =
* Global historical price inventory with supplier/product/date filters, previous price and change; batch CSV export/import with duplicate protection. Issue #2600.

= 0.2.21 =
* Sort retrospective price history by observed date, then ID, when importing older archived records. Issue #2596.

= 0.2.20 =
* Add an append-only price history table and read-only inventory price history view. Issue #2589.

= 0.2.17 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.2.16 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.2.15 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.2.11 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.2.9 =
* Full Spanish, English, French and German gettext translations for Suppliers administration and both manuals; no supplier presets are reintroduced.

= 0.2.8 =
* No preloaded supplier-specific templates. Only locally saved mappings appear in CSV Templates, while generic CSV import formats and existing regional feed compatibility remain available.


= 0.2.7 =
* Native WordPress gettext localization aligned with Core (POT, PO, MO and user locale). Administrative labels, manual, purchasing and CSV fields prepared for translations.


= 0.2.6 =
* Collapsible CSV Templates form: import declarative JSON, CSV or TXT mapping definitions or paste their contents, persist mappings as reusable named templates, and export user-created mappings as JSON.
* File contents are treated as data only; rejects unknown fields, duplicate definitions and files over 64 KiB. No supplier products are imported during template creation.


= 0.2.5 =
* Pestaña homogénea «Autocheck» y descarga JSON del último informe, por usuario y sitio, con control de permisos y nonce.

= 0.2.4 =
* Cabecera administrativa uniforme de TaxoCommerce con nombre, icono y versión visible.
* Compatible sin Core; se conservan los controles, pestañas y permisos existentes.


= 0.2.3 =
* Verify POST nonces in their mutation handlers and sanitize numeric prices, CSV column mappings and supplier image URLs.
* Prepare the supplier-image table identifier with %i and document live custom-table reads and writes at their exact SQL statements.
* Preserve stable public TCSUP_ classes and bounded WooCommerce metadata lookups; add security regression assertions.

= 0.2.2 =
* Expand the integrated Manual into complete, separately indexed user and developer guides with real controls, side effects, architecture, schemas, hooks and test procedures.
* Preserve all existing operations and read-only Autotest.

= 0.2.1 =
* Add in-plugin Manual (user and technical) and read-only Autotest tabs.
* Preserve the existing six administration tabs and extend smoke coverage.

= 0.2.0 =
* Move WooCommerce sale-to-supplier purchasing from Logistics into Suppliers.
* Add Purchasing dashboard with supplier source, cost, purchase URL, and missing-source detection.

= 0.1.0 =
* Initial independent Suppliers module.

== Historical origins (monolith; not standalone releases) ==
* [Complete legacy and release history](https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/main/taxocommerce-suppliers) (changelog.txt / CHANGELOG.md).

* Legacy origin: supplier catalogue recipes, CSV feeds, stock/availability imports and commercial supplier relations were maintained in TaxoCommerce SEO; legacy 2.2.x–2.4.1 are not Suppliers standalone versions.
* The monolith 2.2.0 cycle documented Supplier Import / Sync V2; 2.3.5–2.3.9 introduced successive supplier/inventory and catalogue import improvements.
* The original catalogue workflow used supplier data and an intermediate product inventory before WooCommerce publication, with availability and images kept attributable to their suppliers.
* Standalone Suppliers 0.1.0 established CSV-based supplier catalogue handling and integration with the family of modular plugins.
* Standalone 0.2.0 moved purchasing functions out of Logistics and into Suppliers, separating procurement from delivery and transport calculation.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.
