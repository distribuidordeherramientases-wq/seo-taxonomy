=== TaxoCommerce Assistant ===
Contributors: davidperezmartorell
Tags: woocommerce, product-search, catalog, search, assistant
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 0.3.82
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

An auditable catalog assistant for WooCommerce, with independent learning, semantic interpretation and customer-facing product search.

== Description ==

The administration translations cover learning progress, diagnostics, backups, knowledge import and permission notices in ES/EN/FR/DE/NL. Version 0.3.47 completes all 368 currently extracted gettext keys, including the built-in user and technical manuals. The assistant's generated text and learning logic remain unchanged.


TaxoCommerce Assistant builds searchable product knowledge from the site's WooCommerce catalog and available editorial content.

= Key Features =

* L1-L10: bounded, auditable learning steps with source snapshots and quality checks. L2 verifies textual recovery against complete native product fields without copying the entire catalogue. Run any lesson individually; M11 can also be started independently. L4 and L9 learn and verify source-backed technical specifications.
* M11: semantic interpretation and relevance evaluation; uncertain matches can ask for clarification.
* M12: automatic incremental maintenance and a manual continuous-training control. Re-examine changed products, product categories, pages, posts and available semantic sources with independent progress and audit records.
* Search shortcode: [taxocommerce_dependiente_moderno].
* Storefront cards include image, WooCommerce pricing, availability, direct product links and category references; ambiguous queries ask category-backed questions before products are recommended.
* The public layout places the store's configured Dependiente featured image beside search, with the query trace and result filters stacked in the left column and storefront results using the full right column; actual product category information plus related navigation follows at full width.
* Editorial links require matching published article titles; optional cluster/hub, FAQ, VEVOR or Amazon sections must be supplied by an installed integration through the taxocommerce_dependiente_related_sections filter with actual validated URLs. Missing sources produce no empty or invented cards.
* The customer query trace remains visible and the optional feedback rating appears after recommended cards.
* Independent administration of learning progress, quality reports, knowledge transfers and local backups.
* Built-in User Guide with user and technical manuals, with no learning or settings writes.
* Uses its own tables for snapshots, learning, semantic rules and feedback.
* Keeps the legacy public shortcode untouched when the former plugin is active in production.

Learning does not edit the source products. The plugin runs local background tasks and needs WordPress cron to process queued learning.

== Installation ==

1. Install and activate WooCommerce.
2. Install and activate TaxoCommerce Assistant from its standalone ZIP.
3. Open its administration page to inspect learning progress. On a genuinely new installation with published local WooCommerce products, the plugin schedules its bounded L1-L10 training automatically. With no published products it stays idle; Start remains available at any time.
4. Add [taxocommerce_dependiente_moderno] to a page to test the new storefront search.
5. Confirm relevance and resource usage before replacing an existing storefront search.

TaxoCommerce Core is optional for central menu integration.

== Privacy ==

Product and editorial information is processed in the WordPress database. The assistant can store search queries, clicks and clarifications as feedback events to improve aggregate relevance. According to its current data contract, these records exclude visitor IP addresses, names and email addresses. Site administrators should disclose this processing in their privacy notice, evaluate their lawful basis and data retention, and test the frontend before enabling it for visitors.

The plugin does not need an external AI inference service for its default local catalog learning workflow.

== Frequently Asked Questions ==

= Does it replace my existing public search automatically? =

No. Use [taxocommerce_dependiente_moderno] explicitly. Existing shortcodes remain under the original plugin during the migration.

= Does learning modify WooCommerce product descriptions or prices? =

No. Learning builds and evaluates separate knowledge records.

= Does it require TaxoCommerce Core? =

No. Core provides optional grouped administration.

== Clean installation and local learning ==

A new installation creates the Assistant's learning/lexicon/evidence schemas empty; it does NOT insert example tools, synonyms or knowledge from the developer's store. Only technical configuration, lesson definitions and generic language processing rules are bundled. On a first installation only, if the site's WooCommerce catalogue contains at least one published product, the plugin schedules its bounded L1-L10 learning through WordPress cron; training is not run synchronously during activation. If there are no published products, it stays idle until the administrator starts learning. Reactivation or updates never restart training automatically. After catalog learning, the Interpreter/Linguist builds evidence-backed lexical relationships from local products and taxonomy. Plugin upgrades do not erase existing learning. No sample dataset is installed automatically.

== Changelog ==

= 0.3.79 =
 * L4 canonical Vocabulary evidence (#3675): optionally read active canonical product assignments with term, numeric value, range, units and original value, store and verify structured learned signals separately from native WooCommerce and textual evidence. Brand/model alone cannot pass L4. Distinguish absent provider, empty data and incomplete reads. Preserve L2/L9, ranking, thresholds and catalogue data. Re-run L4 individually to rebuild the snapshot.

= 0.3.76 =
* L2 native textual recovery (#3532): read full title, excerpt, product description, SKU, native tags, attributes, categories and brands before preview truncation. Keep the original WooCommerce catalogue as the lexical corpus, with compact source-field fingerprints and a single portable receipt per learned product revision, not duplicated descriptions. Retrieve original customer words independently of semantic rewriting, verify terms across native fields and preserve L4/L9 technical constraints. L2 samples up to three independent source-field probes per product; report receipt failures, changed sources, bounded candidate retrieval and source rank separately. M12 and individual product refresh use the same material. Only previous L2 reports are invalidated; no other lesson is reset or automatically launched. Native query pools and candidate checks are bounded; production-scale latency and coverage require validation on staging.

= 0.3.75 =
* Technical learning and individual lessons (#3525): freeze source-backed typed specifications from title, excerpt, complete product description, native attributes and labelled tags before the legacy preview truncation; normalize units and report contradictions. L4 stores and examines product feature signals rather than title identity, reports coverage and missing evidence; L9 reserves typed signals and evaluates family plus verified conditions without forcing the original SKU. Explicit exact technical requests exclude incompatible or unverified live candidates; broad requests retain prior ranking. Individual L1-L10 and M11 runs preserve the original course, use existing CPU limits and new snapshots, stop at the selected lesson and retain other lessons, active identical memory and audit history. M12 uses the same extractor; no automatic full reset or catalog writes. Re-run L4 and L9, and optionally L8/L10 for fresh regression reports.

= 0.3.74 =
* Portable knowledge export (#3511): replace the single long PHP download with authenticated cursor-based requests bounded by rows, encoded bytes and processing time; independent CPU priority 1–5 with adaptive delays, progress, pause/resume and same-page retry. Browser assembles compatible complete v1 JSON and smaller standalone import parts. Preserve all original fields and inactive rows, detect count changes and SQL failures, no public temporary files. Requires the export page to remain open; stop learning during export for consistency. Import and full backup formats are unchanged.

= 0.3.73 =
* Second cleanup 3/5 (#3497): physically remove seven unused methods (314 definition lines), including the obsolete unreferenced host-wide CPU controller, two replaced interpreter administration views and a redundant log path helper. Retain the inert old CPU file only to overwrite installed copies; active load regulation, original interpretation, integrated M11/M12, current log, course, API/FAQ contracts and data remain unchanged. Preserve historical build_interpreter and audit contracts pending independent compatibility review. Extend independent-worker and family reference regressions; align the old parity assertion with the current integrated UI.

= 0.3.72 =
* L9/M12 (#3487): correct the collision between queue status and internal exam verdict that corrupted M12 #22 status records and could exceed the varchar(20) column; validate canonical queue status and capture bounded database failure categories. Preserve the affected historical snapshot and start a fresh run when resuming an interrupted v1 exam. Improve family recognition with brand aliases, leading descriptors, and corroborated title/category phrases; use explicit title-backed technical tags, and record simplified exams separately from full exams. Retain tri-state grading and preserve public search, M11, catalog and source signatures.

= 0.3.71 =
* L9 evidence-backed exam (#3476): distinguish explicit model identity, family and verifiable requirements; classify each candidate as matches, does not match or unknown using native WooCommerce evidence. Retain complete ranges and avoid ambiguous source measurements. Report confirmed Top1/3/8, precision and coverage; M12 defers unverifiable units, preserving previous knowledge and original snapshots. Public search/ranking and historical M11 unchanged. Conservative first release: no inferred compatibility, cross-unit conversions or unsupported measurement roles.

= 0.3.70 =
* Cleanup 3/6 (#3391): retire the old central-supervisor registrations, callbacks, no-op compatibility branches and repeated manager-unavailable log warnings from Academy, M12 and Linguist. Keep native Cron, authenticated browser fallback, current worker locks, cooldowns, learning and checkpoints. Preserve the active Linguist worker and monitoring payload. Add independent-worker, functional Autocheck and Code Check regressions; update the administration guide in five languages.

= 0.3.69 =
* Add an administrator-only resource usage warning beside the learning priority control, translated into ES/EN/FR/DE/NL. Recommend priorities 1–2 and avoiding concurrent intensive jobs on shared hosting. No workload, scheduling or public storefront changes. Issue #3421.

= 0.3.63 =
* Integrate M12 with the optional process supervisor used by Academy and a native authenticated browser batch driver. All cron, supervisor and browser requests use the same connection-owned lock, snapshot identity, persisted next-eligible time, regulated batch and transaction checkpoint. Recover missing/overdue cron on ordinary visits; a failed cron schedule no longer prevents an eligible batch. The browser requests one batch at a time until completion, stop or error, with backoff; background operation still needs WordPress requests, cron or a supervisor. The browser renews its batch nonce after authenticated replies, allowing long sessions to continue; an expired login still requires authentication. No change to learning content, thresholds, previous snapshots or L1–L10. Issue #3281.

= 0.3.62 =
* Show live M12 progress from committed checkpoints. During detection show scanned records and completed source groups; during learning show exact resolved/total, successful, failed, deferred and pending units. Display last committed progress and scheduled execution (including overdue or missing schedule); refresh only the progress and quality tables through a read-only authenticated AJAX request while visible, with backoff on errors. Existing learning, scheduling, priority, data and diagnostics stay unchanged. Issue #3274.

= 0.3.54 =
* Recover dedicated Dependiente pages using the older taxocommerce_dependiente_productos shortcode when no other plugin handles it. They display the same independent full-width template, with query log and feedback, without changing page data. Existing shortcode handlers keep priority. Issue #3214.

= 0.3.53 =
* Recover a dedicated Dependiente page shell: minimal header and footer, full-width consultation, preserved left query log and right feedback/results, wp_head/wp_footer. Other shortcode embeds preserve their theme. Issue #3214.

= 0.3.52 =
* Rebuild L9 exam wording from frozen title and corroborated source facts: retain product identity, complete measurements, explicit constraints and model tokens; select relevant attributes and context instead of concatenating generic classifications. Preserve legacy snapshot signatures and existing grading scope, thresholds, memory and frontend. Mark older L9/L10 reports stale; no automatic restart or re-examination. Add report-derived regression fixtures and independent-catalog tests. Issue #3208.

= 0.3.51 =
* Restore classic public Dependiente layout: left query/interpretation log and compact portrait, right answer and explicit yes/no feedback, optional product results below the response. Hide duplicate featured-image header only on shortcode pages; mobile-friendly. No changes to the learning engine. Issue #3204.

= 0.3.50 =
* Add read-only per-source M12 diagnostics from already stored failed/deferred items, with exact failed exam queries, ranking evidence, thresholds, actionable source observations, and separate editor CSV and technical JSON exports. Paginate in the admin, stream exports with authenticated run scope, protect CSV formulas, and keep source observations distinct from proven causes. Preserve original audit JSON, all checkpoints, learning, thresholds, content, M11 and automatic maintenance. Issue #3182.
* Use uniquely prefixed internal PHP classes after strict Plugin Check identified the legacy three-letter class prefix. Preserve the two optional compatibility aliases used by System Check and Auditor; no changes to tables, options, cron hooks, source data or learning state.

= 0.3.49 =
* Add manual, resumable M12 continuous training of changed published products, product categories, pages, posts and available FAQ/Vocabulary/cross sources. Compare immutable course signatures and successful M12 units, traverse by ID, preserve original snapshots and M11, evaluate applicable L1–L10 phases per source, commit passing units transactionally and retain failures/deferred changes for another run. Add per-source progress, Top 1/3/8 audit JSON, backup/restore and restart guards, shared CPU regulation, translated controls and manuals. Restore L2 identity during existing automatic product refresh. Issue #3172.

= 0.3.48 =
* Completed 82 administrative gettext keys per locale in five languages (410 entries), covering Code Check, Autocheck actions, permissions and JSON messages. Preserve existing translations and functional behavior. Issue #3135.

= 0.3.47 =
* Complete the remaining 34 technical manual passages in ES/EN/FR/DE/NL (170 newly filled entries). All five catalogs now cover 368 of 368 extracted gettext keys (1,840 translated entries). Preserve technical identifiers, existing translations, learning data, generated text, permissions and search behavior. Rebuild and verify five independent PO/MO pairs; require complete POT/PO/MO coverage in the catalog regression.

= 0.3.46 =
* Translate 62 manual labels, section headings, table descriptions and introductory texts in ES/EN/FR/DE/NL (307 newly filled entries, including the English and French Content label). All five catalogs now cover 334 of 368 extracted gettext keys. Rebuild and verify PO/MO pairs, preserve previous translations, technical identifiers, generated content, learning data and search behavior. Leave 34 longer technical manual passages per locale for the next review.

= 0.3.39 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.3.38 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.3.37 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.3.36 =
* Additional translated administration controls and diagnostics ES/EN/FR/DE/NL with five rebuilt MO catalogs and regression smoke test; preserves official excerpt feature.


= 0.3.32 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.3.30 =
* M11: búsquedas lingüísticas indexadas, progreso persistente por expresión y recuperación controlada ante interrupciones repetidas; preserva L1-L10 y M12. Diagnósticos de duración e identificador del caso y prueba con 33.409 expresiones.

= 0.3.28 =
* Record and skip empty lesson snapshots without inventing learning outcomes or quality scores.
* Allow L1 hierarchy learning in product-free shops; later empty product/Vocabulary lessons do not stop the curriculum.
* Recover stalled WP-Cron from the authorized Academy admin page using a four-tick and two-second budget, while preserving owner locks.

= 0.3.27 =
* Prevent manual Start or Restart in an empty WooCommerce catalog without deleting any learning data.
* Explain and stop a newly started background training job with no products instead of leaving it marked as running.
* Refresh Academy progress during source-snapshot and learning phases, not only quality exams.
* Keep existing frozen snapshots and existing customer knowledge intact.


= 0.3.26 =
* After creating empty knowledge tables on a genuine first install, schedule bounded learning from published products of this site's WooCommerce catalogue; never read a shipped developer dataset.
* Leave empty shops idle. Never auto-start on upgrades/reactivation, when pre-existing knowledge exists or when schema reads fail.
* Preserve all existing manual learning controls, pause/stop, quality gates and scheduled worker; no synchronous full catalogue scan in plugin activation.
* Add isolated first-install discovery and scheduling smoke test.

= 0.3.25 =
* Stop installing the 17 hardcoded tool expressions into the customer lexicon. Fresh tables are empty, while existing learned data and evidence remain untouched.
* Retain catalog-driven learning, manual start, language grammar and schema upgrade behavior. Add isolated installation/upgrade regression smoke test and CI coverage.


= 0.3.24 =
* Unifica «Autocheck» y permite descargar JSON autenticado de los resultados de la última ejecución, sin modificar servicios ni contenidos.

= 0.3.23 =
* Cabecera administrativa unificada de TaxoCommerce con nombre, icono y versión.
* Estilos propios sin Core, funciones y permisos intactos.


= 0.3.22 =
* Allow administrators to set an independent Top-8 quality threshold for each L1-L10 lesson (0–100%), preserving previous defaults.
* Provide explicit, audited acceptance of an existing failed lesson once its actual result meets the new chosen threshold.
* Preserve exam scores, failed examples and source content while advancing without retraining completed lessons.


= 0.3.21 =
* Replace the dynamic L8/L10 UNION review query with a fixed, fully prepared SQL statement; preserve per-lesson sample caps and pagination.
* The packaged plugin passed strict Plugin Check with zero errors and zero warnings after this change.

= 0.3.20 =
* Document the safety of prepared L8/L10 review SQL and the atomic, owner-checked release of learning worker locks.
* Retain learning state and concurrency safety while addressing strict Plugin Check findings.

= 0.3.19 =
* Keep CI test scripts and hidden FTP state outside WordPress.org release packages.
* Validate learning priority input and safely quote internal learning table identifiers.


= 0.3.18 =
* Add a responsive User Guide tab with separate User Manual and Technical Manual inside Dependiente.
* Explain learning, quality recovery, Interpreter M11, M12, search and feedback, backups, plugin architecture and data contracts.
* Preserve all training controls, imports, exports, cron and frontend behavior.



* Auto Test reports functional readiness separately from educational outcomes and historical process errors. M11, learning and M12 remain green when endpoints, workers and state contracts are available, with diagnostic detail.
* A bounded search that returns no candidates is marked as inconclusive instead of reporting a broken search engine solely from its result set.
* No training, feedback, content or backup mutations are performed by Auto Test.


= 0.3.17 =
* Add 51 non-destructive Auto Test checks in ten groups, covering runtime, schema, learning sources, quality, interpreter, search, feedback, M12 and backup.

= 0.3.16 =
* Port the original Interpreter 1.2.0 runtime and full Linguist course into the independent Assistant while preserving legacy functionality and training state.

= 0.3.15 =
* Raised the adaptive maximum-speed learning ceiling from 79 to 600 items per chunk, starting from 47 and growing only when duration and memory allow it.
* Avoid reducing a fast worker simply because its own PHP process has high CPU utilisation: it is not the hosting account CPU.
* The manager can execute up to four bounded learning ticks per callback on maximum speed, subject to its runtime budget, stop flag and locks.
* The previous learning snapshots, results, cursor and quality gates remain unchanged.


= 0.3.14 =
* M11 validates 180 distributed L9 queries with the current family/product evaluator instead of 100 obsolete stored queries.
* Resume M11 regression in CPU-limited batches without restarting any of the ten lessons.
* Add M11 audit JSON, progress counters, failure evidence, revision and version tracking.


= 0.3.13 =
* Record evaluator revision, actual PHP plugin version and L9 query provenance in quality JSON reports.
* Flag old L9/L10 audit results as stale and allow repeat of only the current quality examination.
* Preserve existing L1-L9 snapshots and the 90% quality gate for L10.


= 0.3.12 =
* Rebuild L9 evaluation needs deterministically from sealed learned facts, instead of reusing historical legacy questions.
* Treat non-unique colour/material hints as family requests; retain exact-product requests for model/measure/capacity.
* Fix generic repair-token ranking bias; include per-result evidence and per-run query provenance in L9 audit.
* Re-evaluation does not clear L1-L8 memory or change source catalog content.


= 0.3.11 =
* Stabilise the L9 evaluation sample and expose the actual plugin version in diagnostics.

= 0.3.10 =
* Make L6 FAQ reading tolerant of optional columns in legacy and modern seo_faq tables.
* Diagnose empty, inactive, incompatible, or unreadable FAQ sources in the learning log without modifying FAQ content.
* Verify FAQ source compatibility with an executable regression for both database layouts.

= 0.3.9 =
* Make FAQ schema compatibility queries explicit and fully prepared.
* Remove dynamic SQL condition fragments from semantic and identity lookups.
* Harden streamed knowledge export output for WordPress Plugin Check.

= 0.3.8 =
* L6 reads both current and historical `seo_faq` schemas during migration.
* Falls back to `0 AS product_cat_id` when the legacy FAQ table has not yet been upgraded.
* Reports SQL read failures explicitly instead of misreporting them as an empty training source.

= 0.3.7 =
* Standalone auditable L1-L10 learning and M11/M12 semantic search.
* Knowledge transfer and local backup interfaces.
* Explicit shortcode for parallel testing.

= 0.3.6 =
* Extend structured learning audit reports and correction queues consistently across lessons L1–L10.

= 0.3.0 =
* Launch the independent learning architecture with L1–L10 snapshots, M11 Interpreter and M12 continuous update.

== Historical origins (monolith; not standalone releases) ==
* [Complete legacy and release history](https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/main/taxocommerce-dependiente) (changelog.txt / CHANGELOG.md).

* Legacy origin: the customer-facing Dependiente, Academia, semantic interpreter and learning engine ran in TaxoCommerce SEO before the independent Assistant plugin; the monolith 2.2.x–2.4.1 numbers are not Assistant versions.
* The 2.3.5–2.3.9 monolith cycles documented course progression, supervised product/category feedback, training diagnostics, semantic matching and customer-facing search.
* The monolith also contained the Intérprete/Lingüista learning material; migration into the standalone Assistant retained the lessons, evidence, data contracts, evaluation and compatibility with WooCommerce product search.
* Independent training supports L1–L10 snapshots, quality gates and audit exports; M11 interpreter evaluation and M12 continuous update were evolved as separately monitored functions.
* Specific later fixes addressed stale quality exams, L9 ranking bias, batch worker speed, runtime availability checks, and safe prepared SQL for WordPress.org, without discarding learned data.
* The administrator-configurable quality thresholds introduced in 0.3.22 allow an audited acceptance decision; they do not change the actual underlying scores or repair poor source data.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.
