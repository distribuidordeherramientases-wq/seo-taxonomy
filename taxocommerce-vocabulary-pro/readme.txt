=== TaxoCommerce Vocabulary Pro ===
Contributors: davidperezmartorell
Tags: woocommerce, vocabulary, audit, classification, content
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.40
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Unified canonical product knowledge, content audit and local improvement.

== Description ==

* Portable JSON export: prefilter all WooCommerce categories or one selected category and its descendants. Selected product/category assignments are filtered; canonical masters and native posts/pages remain global when included. Scope controls, batched progress, cancellation and MERGE/MIRROR import are unchanged. Issue #3731.


* Product Auditor (#3695): one read-only Improve content launcher, full selected catalogue or one logical block with visible CPU budget and explicit cycle reset. Three complete JSON downloads for the same finished run (errors, exact local proposals, blockers); no per-rule reports on the product dashboard. Stream proposal evidence, preserve single explicit approval and all-pending AI model/import windows. Existing inference and scoring unchanged.

* Products (#3659): simplify the audit form with one read-only Audit button, search/category, order and block size; infer scope from filters on the server. Keep optional local improvement, safe application, inventory export, cycles and past improvement reports in advanced controls. Show the real audit scope, severity and quality; preserve detailed KPIs, history and JSON views. Download full diagnostic with exact run, filters and reviewed IDs; native correction model and import reuse the existing guarded preview/approval path for up to 50 audited products without an AI selection or external request. Stale run links are rejected; older AI workflow remains available. No new classifier rules or automatic catalogue writes.

Manual AI solutions (#3655): download a correction model for the same selected products, with complete original source, source and v5 audit digests, existing master identifiers and a fillable correction template. Upload only the solutions JSON, validate and preview selective add/replace/remove operations, then explicitly approve application. WooCommerce title/excerpt/description, existing category/tag associations and canonical attribute values (including ranges) and concepts are supported. No new master definitions, prices, stock, SKU, slug, automatic AI or diagnosis import required. Revalidate under the shared writer guard, use a per-product transaction and verify actual writes, preserve old/new changes in the existing enrichment log; stop on first failure and report progress. Keep existing diagnostic/API operations and history.

Semantic review v5: select published products by category, local quality or the last historical v5 correctness rating. The AI checks whether supplied information is consistent and plausible, and whether it fits the identified product type. The two independent ratings range from 0 to 100, or null when not assessable. Exact evidence references identify up to five material anomalies. Homogeneity is compatibility with the product type, never frequency or similarity. Clear incorrect findings constrain correctness to at most 80 (high), 90 (medium) or 95 (low); doubtful findings do not trigger this rule. The ratings remain independent. No external verification, automatic correction or new family profiles. Download the complete outstanding selection (1–50 products) before spending, with one full v5 request per product. The individual preview and download remain available by product ID. To use an external answer, fill response within each manual_response_envelope and import the objects individually in selection order. The current product, contract and evidence digest must match. Up to 20 private historical evaluations per product distinguish provider and manual origin. Earlier scores remain readable and are not compared as v5 scores.

Vocabulary Pro is a private integration candidate of TaxoCommerce Vocabulary
0.3.31 and TaxoCommerce Auditor 0.3.34. The original plugins remain independent
and unchanged. Only the integrated package OR the two originals may be active.

* Export a read-only canonical product inventory from Products, respecting scope, category (including descendants), search, order and single/continuous selection. A single block starts at the beginning of a fresh selection; continuous exports all selected products. Never advances or resets audit/improvement cycles. JSON includes ID/SKU, canonical attributes and semantic assignments, classification state, empty records and completeness counters. No audit, AI, writes or dependency on Import-Export Pro. Issue #3564.
* Existing canonical semantic groups, technical attributes, typed relations,
  proposal queue and portable import/export.
* Product audit and safe local improvement with shared selection and one bulk
  enrichment worker; confirmed and pending changes in separate JSON reports.
* Reuse the initial classifier evidence within the same product inspection.
  Read-only auditing never waits for the package's canonical write lock.
  Canonical writers use a non-blocking MySQL/MariaDB session advisory lock.
  The database must support GET_LOCK/RELEASE_LOCK; unsupported writes fail closed.
* Native read-only content audit of products, categories, posts, pages and FAQs.
* Classifier: two steps. Select all published products or filtered scope and speed to generate proposals. Once paused or finished, review an optional sample and approve all still-valid proposals of the chosen run in one action. Keep the screen open for approval; progress persists if interrupted. Scans use WP-Cron with an authenticated admin-screen fallback and adaptive batches. Existing report and individual approval remain available. No product texts are changed.
* Progressive Products selection: choose scope, block size, ordering and single or continuous mode. Both audit and improvement have their own durable cycle. Changing scope/order or explicitly restarting rebuilds the selection (at most 100,000 IDs). An exhausted cycle never silently repeats. Scores reflect the existing local quality index; they populate progressively on successful audits, not from historical sample reports.
* AI preparation: in Semantic AI review, check the local integration status, select a category/IDs and local-quality order, prepare the selection, preview/download the complete JSON for manual review and simulate the next product before sending. The editorial product preview also exports its full contract. The download includes blank response fields, not fabricated results. A real request still requires authorization and budget; no content is changed.
* Optional editorial AI proposals after approved classification: in Semantic AI review, select changed products or enter an ID; preview original data and budget, explicitly request a proposal, then compare the replacement fields with the original. Results are private product metadata, not content edits.
* No external requests or automatic AI calls. Existing optional integrations
  remain hook-based. New Analyst prioritisation is not part of this candidate.
* Preserve legacy table, option, route, report and hook identifiers.
* One package-wide translation domain with bundled ES/EN/FR/DE/NL catalogs.
  Translations load at init; existing WordPress language packs take precedence.

== Installation ==

This is a test candidate, not an automatic production upgrade.
1. Back up the database and existing audit reports.
2. Finish or cancel legacy classification/improvement runs. Pause or finish
   read-only audits and ensure all workers are idle. Legacy incomplete writing
   jobs are preserved but cannot resume under the new bulk engine.
3. Deactivate the two old plugins, without uninstalling or deleting their data.
4. Activate Vocabulary Pro for the current site. Network-wide activation is not supported.
5. Check masters, assignments, past reports, and a small read-only sample before
   approving any safe local improvements.
6. Rollback: pause jobs, deactivate Pro and activate the originals again.

== Changelog ==

= 0.1.40 =
* Classifier (#3752): one explicit authorization starts a persisted whole-run approval, continuing with WP-Cron and browser fallback. Five adjustable workload levels, adaptive CPU/time/memory limits, cooldown, bounded block recovery, run-bound approval progress and original user capability checks. Auditor's global local-proposal approval exposes the same speed selector.

= 0.1.39 =
* Classifier (#3749): explicit guarded resume of a cancelled or interrupted review using the same run and cursor; three bounded block retries with growing cooldown and reduced batches, separate block-error counts, and persistent low-rate browser recovery for transient transport errors. No automatic revival of cancelled jobs or changes to Auditor budgets.

= 0.1.38 =
* Product Auditor (#3741): expose the existing run-bound cancellation when the shared classifier or local improvement blocks the compact product launcher; display status and progress, preserve committed data and the previous audit report.

= 0.1.37 =
* Portable import: attribute CSV support and preview/application diagnostics. Issue #3738.

= 0.1.36 =
* Filter portable JSON product and category assignments by a selected WooCommerce category (including descendants); keep unrestricted exports and global master/content layers. Issue #3731.


= 0.1.35 =
* Classifier (#3726): discover reviewable concepts and structured technical fields independently of the canonical master; explicit approval creates missing definitions or controlled values, reuses compatible active records and preserves existing assignments. Source evidence, immutable report matching, and existing automatic Auditor restrictions remain intact.

= 0.1.34 =
* Classifier (#3719): expose a run-bound Stop control when an active audit/improvement blocks classification. Reuse cancellation, preserve committed progress and prevent stale worker snapshots from reviving a stopped run.

= 0.1.33 =
* Classifier (#3713): export the complete saved run with original labels and attributes, shared approval-policy eligibility and per-proposal exclusion reasons, plus persisted aggregate approval totals. Read-only bounded export; no changes to classification or approval decisions.

= 0.1.32 =
* Auditor (#3706): run-bound server-side stop, drain the active bounded batch, cancel further work, expose stopped status and a separate partial JSON without superseding the last complete report. Retain pause and adaptive CPU settings; stale browser polling cannot restart a stopped run.

= 0.1.31 =
* Product Auditor (#3695): one read-only Improve content launcher, full selected catalogue or one logical block with visible CPU budget and explicit cycle reset. Three complete JSON downloads for the same finished run (errors, exact local proposals, blockers); no per-rule reports on the product dashboard. Stream proposal evidence, preserve single explicit approval and all-pending AI model/import windows. Existing inference and scoring unchanged.

= 0.1.30 =
* Product Auditor (#3688): one global approval for every exact eligible local candidate in the current complete report, across all rules and beyond the previous 200-candidate window. One read-only proposal JSON export bound to the same fingerprint. No per-rule or row approval controls; retain diagnostic groups, pending external models, explicit confirmation, stale evidence and permissions checks, and existing per-product application/verification logs. Incomplete reports cannot authorize a subset. No changes to classifier or detection rules.


= 0.1.29 =
* Product Auditor (#3677): reject contextual false extractions (workpiece versus manufacturing material, size M versus torque unit/model code, standalone zero torque for identified drills) without changing the classifier. Expose existing suspect assignments for manual review, preserve valid unusual attributes/labels as informational, retain unresolved semantic gaps even with doubtful candidates. Exact base-unit numeric text normalization preserves original evidence and full ranges, checks conflicts/duplicates and requires the explicit approved candidate fingerprint; stale changes fail closed. No automatic AI or content changes.


= 0.1.28 =
* Dynamic audit groups (#3672): derive result blocks from actual saved rule codes and per-finding local/mixed/review/unavailable/informational disposition, accumulate complete counts during audits, and label legacy sample coverage. Stream exact group diagnostic and pending-only JSON; group-specific approval windows of up to 200 candidates bind report, group and offset to the existing writer guard. Pending-only external solution model contains current source snapshots, evidence and response template in windows of up to 50 products, with group/offset-bound preview and import. Preserve original audit during partial local approvals and expose applied/pending logs; stale changes fail closed. No new detection rules, automatic AI or writes without approval.

= 0.1.27 =
* Auditor approval (#3670): annotate individual local candidates using conservative existing evidence rules; separate review-only and unavailable evidence. Main Products report allows explicit selection of up to 200 displayed candidates or approval of that exact visible set. Bind selection to the persisted audit and each candidate fingerprint, enforce capability/nonce/confirmation, re-audit under the existing writer guard, and apply only unchanged approved candidates through the existing guarded worker with per-product logs and post-checks. Doubtful semantic candidates remain available for optional AI review; no automatic API calls or numerical conversion. Shared linguistic relations are explicitly identified; JSON retains all findings and sample coverage.

= 0.1.26 =
* Product audit (#3666): display processed products, findings, unavailable inspections, quality and severity, followed by proposals grouped by saved rule with exact whole-run counts and up to three independent evidence/recommendation examples. Preserve technical detail, full findings JSON and solution import; export the same proposal groups without re-auditing or writing data. Historical groups with unknown totals remain explicitly unknown.

= 0.1.25 =
* Portable JSON export (#3662): bounded cursor requests of up to 100 products, bulk semantic/attribute/tag reads, visible progress and cancellation, browser assembly with the existing schema v1 and SHA-256 section fingerprint. Detect missing/duplicate rows, failed requests and changed product counts or upper bound; no partial download. Keep CSV exports, all seven scopes and existing MERGE/MIRROR import unchanged. Live catalogue export is not a transactional snapshot; pause writers during backup. Regression fixtures cover 28,580 products.

= 0.1.24 =
* Products (#3659): simplify the audit form with one read-only Audit button, search/category, order and block size; infer scope from filters on the server. Keep optional local improvement, safe application, inventory export, cycles and past improvement reports in advanced controls. Show the real audit scope, severity and quality; preserve detailed KPIs, history and JSON views. Download full diagnostic with exact run, filters and reviewed IDs; native correction model and import reuse the existing guarded preview/approval path for up to 50 audited products without an AI selection or external request. Stale run links are rejected; older AI workflow remains available. No new classifier rules or automatic catalogue writes.

= 0.1.23 =
* Manual AI solutions (#3655): download a correction model for the same selected products, with complete original source, source and v5 audit digests, existing master identifiers and a fillable correction template. Upload only the solutions JSON, validate and preview selective add/replace/remove operations, then explicitly approve application. WooCommerce title/excerpt/description, existing category/tag associations and canonical attribute values (including ranges) and concepts are supported. No new master definitions, prices, stock, SKU, slug, automatic AI or diagnosis import required. Revalidate under the shared writer guard, use a per-product transaction and verify actual writes, preserve old/new changes in the existing enrichment log; stop on first failure and report progress. Keep existing diagnostic/API operations and history.

= 0.1.22 =
* Semantic AI manual export (#3652): download every outstanding product in the active selection (1–50) in one JSON, preserving the exact v5 individual requests and evidence digests. Display the block size and keep the individual preview/download identified by product ID. Reject a changed selection, inaccessible or unavailable product rather than silently exporting a partial block. No API calls, catalogue writes or cursor advancement. Individual response import, paid execution, histories and all audit reports remain unchanged.

= 0.1.21 =
* Unified product audit reports (#3648): the combined audit/improvement worker accumulates final per-product inspections from the existing durable log, with bounded report samples; use the verified post-change inspection, or the initial inspection only when no writes occurred. Publish the newest completed report for KPIs and all views while retaining the independent read-only report and history. Unavailable inspections are not clean results; distinguish informational findings and identify the run and its per-product scope (global duplicate checks remain exclusive to read-only audits). Full plan/findings JSON streams the same durable log, including completion status. Recover older completed runs up to 250 products without re-auditing. The plan can prefill up to 50 semantic candidates or the inspected block in existing v5 review, without calling AI or modifying products. No new tables, classifier rules or AI contract changes.

= 0.1.19 =
* Semantic review v5 consistency (#3607): clarify that homogeneity means semantic compatibility with the actual product type, not similarity or frequency; rare valid variants are not defects. For clear incorrect findings, reject contradictory correctness scores above 80 (high severity), 90 (medium) or 95 (low). The most restrictive ceiling applies, without forcing a homogeneity penalty or treating doubtful findings as proven errors. Keep v5 response fields, null ratings, earlier histories, manual/API validation, fingerprints and all existing local classification and audit features. No automatic product writes or new tables. Tests cover boundary scores, uncertainty, unusual valid variants and rejection on both response paths. Fresh exports are required after the prompt changes.

= 0.1.18 =
* Auditor Products: independent read-only peer comparison (#3596), using current canonical attributes and semantic assignments of published products in the same single direct category and same canonical type. At least ten other peers; flag missing attributes at >=90% coverage, rare attributes and semantic labels at <=5%, and explicitly report unavailable comparisons. Leave-one-out counts, request-local profile cache, no writes or automatic corrections. Findings and priorities use existing audit storage; legacy quality score unchanged. Statistical anomalies are not proof of error.
* Add separate authenticated JSON downloads for every report view. Plan and Findings stream the complete saved queue when available; Quality explicitly exports the retained sample, History the retained history, Context the saved context, AI the authorized local recommendations from its saved sample (no external API). Legacy full export preserved.
* Preserve semantic review v5 (#3601) and avoid exclusionary queries in its bounded peer sample: request at most four IDs, skip the target and retain at most three peers.

= 0.1.17 =
* Semantic review v5 (#3601): replace five weighted dimensions with two independent 0-100 ratings (correctness and fit with the product type); null means not assessable. Review anomalies in existing product data, including native tags, irrelevant attributes, implausible values and units, with exact evidence identifiers and review actions. Preserve read-only manual/API workflow, validation, cost controls, historic v3/v4 records and separate local Auditor and editorial review. Current correctness index is versioned independently. No new profiles, tables, automatic changes or dependencies.

= 0.1.16 =
* Semantic review v4 (#3588): deterministic five-check scoring rubric, strict provider/manual validation and row-level evidence identifiers. Local exact excerpt-prefix deduplication and content checks, a bounded three-product category sample for naming context (never factual evidence about the target), and original-language instructions. Import a response envelope via pasted JSON or a locally read file with a current product/contract/evidence digest; no API call or content changes. Retain up to 20 private historical evaluations per product, source and current-contract score index; order by the lowest historical AI score. Preserve the existing paid cache and separate editorial operation. Older results remain in their original records and are not rescored. No changes applied automatically.

= 0.1.15 =
* AI integration and free request preparation (#3574, #3581): show local availability and authorization per operation, including missing/inactive AI, WordPress opt-out, incomplete configuration and insufficient estimated budget. Export the exact operation instructions, input, response schema, parameters and a blank manual response template; no provider request or product changes. Semantic review includes bounded canonical attributes, category and local-quality sorting (explicit IDs override), selection scores, weighted rating criteria, and a fresh simulation before paid execution. Preserve editorial and semantic contracts separately; no manual response import, automatic requests or text writes.

= 0.1.14 =
* Classifier admin reliability (#3577): version the browser worker and stylesheet with the actual Vocabulary Pro release; enqueue the footer worker from the real screen as well as the admin hook, initialize even after DOM ready, retry transient transport/HTTP failures up to five times, and refresh next Cron event and last PHP batch with live progress. Existing job IDs, cursors, approvals, cooldown and classification rules unchanged.
* Use a common TaxoCommerce family header in Vocabulary, Auditor and semantic AI views: visible package version, release date and expandable changelog, no Core dependency. Existing routes and content retained.

= 0.1.13 =
* Classifier in two steps (#3572): propose labels/attributes for the selected catalogue, then approve all still-valid proposals of the explicitly chosen stopped run from one button. Optional sample review, individual approval, legacy report/export and up to 20 historical runs are retained. The complete approval uses the existing fingerprint-checked canonical writer and its applied state (used by the editorial AI queue), with a server-owned persistent cursor and bounded authenticated requests; closing the page stops browser requests, and a subsequent click continues the stored position. Failed applications can be retried explicitly; applied/stale/conflicting proposals are skipped. No product text changes.
* Recover transient WP-Cron could_not_set/duplicate_event errors for classifier scans without discarding existing progress. Retry on subsequent site requests, recheck concurrent scheduling, and let the open admin screen advance the same worker when eligible. Preserve the existing lock, duration, cooldown and memory limits. Classifier-only adaptive row ceilings 4/12/30/80/200 at speeds 1–5, gradual growth after an existing run. Display next scheduled event; previous terminal scheduling errors can be resumed once after upgrade. Auditor workload and AI remain unchanged.

= 0.1.12 =
* Export a read-only canonical product inventory from Products, respecting scope, category (including descendants), search, order and single/continuous selection. A single block starts at the beginning of a fresh selection; continuous exports all selected products. Never advances or resets audit/improvement cycles. JSON includes ID/SKU, canonical attributes and semantic assignments, classification state, empty records and completeness counters. No audit, AI, writes or dependency on Import-Export Pro. Issue #3564.

= 0.1.11 =
* Classifier catalogue or filtered traversal (#3568): remove the per-run row limit; prepare semantic and technical-attribute proposals for all published products or the selected search/category/coverage/priority. Unrestricted coverage includes products with complete semantic labels. Reuse the shared WP-Cron worker, five workload levels, adaptive batch size based on observed elapsed/PHP CPU time, memory protection, pause/resume/cancel and progress counters. Retain the report for every processed product in the existing run log; choose 10/25/50/100 products per review block, access the last 20 runs and approve only explicit, verified proposals through the existing guarded approval workflow. No automatic canonical assignments, product text edits or mandatory Auditor/AI dependency. Full scope uses the indexed ID cursor; filtered scope freezes up to 100,000 candidate IDs with explicit error above that safety ceiling. Preserve the legacy filtered request.

= 0.1.10 =
* Products: separate catalogue/filter scope, logical block (1–250) and single/continuous execution from the adaptive PHP workload. Order by last stored local audit quality, modification date, oldest audit, never audited or ID. Persist quality score and last successful audit date as private product metadata; no product content, commercial date or canonical assignments changed by read-only audits. Snapshot IDs once per audit/improvement cycle, persist its position, continue without repeated IDs, and require explicit restart for exhausted cycles. Preserve legacy entry points and current scoring rules. Unknown scores are last in quality ordering; oldest audit puts unknown first. Issue #3566.
* Rename the integrated Review proposals tab to Classifier; preserve the existing classifier route, filtered analysis and approval workflow. Reuse the existing translated Classifier label. Issue #3566.
* Keep the Classifier screen focused on proposals: remove its shortcut to product auditing, rename the analysis action to Classify products, and clarify the per-run maximum. Existing proposal generation and approval behavior remains unchanged. Issue #3566.

= 0.1.9 =
* Add an optional incremental editorial AI review for products with applied, still-current classifier assignments. Read complete original title/excerpt/description and canonical attributes/concepts, verify evidence against stored values, show the proposal and original, and save a per-product fingerprint to avoid paying twice for identical data. No automatic product text or classification writes. The existing diagnostic review and generic AI engine remain unchanged. Issue #3549.

= 0.1.8 =
* Complete the 15 new approval strings in ES, EN, FR, DE and NL and regenerate the MO catalogs, preserving existing translations. Issue #3548.
* Classifier bulk approval (#3548): review all proposals from the exact latest filtered analysis (up to 100 products) and apply them in small authenticated requests with progress and applied/skipped/error counts. Revalidate product text fingerprint, permissions, current proposal payload and state; skip stale, conflicting and already applied proposals. Keep individual approval and existing guarded writer. No deletion of product text; relocation requires separate evidence and verification (#3549).

= 0.1.7 =
* Second cleanup 5/5 (#3501): Remove three unused private helpers in bundled Auditor and Vocabulary: obsolete scope URL, decision-context wrapper and term scoring wrapper. Retain the active classifier and audit, and standalone plugin copies. Verify removed identifiers and run existing functional regressions.

= 0.1.6 =
* Remove unnecessary gettext from technical Core registration while preserving all administrative translations and existing behavior. Issue #3433.

= 0.1.3 =
* Escape database exception messages while preserving failed-import diagnostics.
* Verify that database error text cannot introduce HTML into exception output.

= 0.1.2 =
* Stop portable imports on SQL failures, including failed transaction start or commit.
* Report rollback failures and preserve the preview when applying an import fails.
* Test false database returns across MERGE/MIRROR writes and accept zero affected rows.

= 0.1.1 =
* Fix portable import locking and validate product filters at their input boundary.
* Unify translation domains and bundled catalogs; load translations at init.
* Add regressions for import/write guards and translation loading.

= 0.1.0 =
* Initial integrated package; preserve the canonical data and compatibility interfaces.

= Optional semantic AI review =

With TaxoCommerce AI installed and explicitly authorized, administrators may prepare up to 50 published product IDs and review them individually. Every review first identifies the product from declared WooCommerce data and then evaluates existing classifications and hypotheses. Input is compact and excludes customer/order data. Results are read-only and identical requests can reuse saved results. Each explicit request is billed and controlled by TaxoCommerce AI.

= Free simulation (0.1.5) =

On Vocabulary Pro > Semantic review with AI, prepare a small published-product selection, then choose Simulate review to see the JSON, four concrete questions, input size, approximate token usage, budget headroom and the precise budget reservation used by the AI integration. Simulation does not require the API key or authorization and never calls the provider. Sending is a separate manual action that requires explicit authorization. Paid evaluation is blocked for products without enough declared identifying information. Responses are limited to three material findings and short, evidence-based corrective recommendations. There is no automatic data write.

