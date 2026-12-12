=== TaxoCommerce Vocabulary ===
Contributors: davidperezmartorell
Tags: woocommerce, taxonomy, attributes, classification, csv
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.3.33
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Canonical semantic vocabulary, product characteristics and assisted classification for WooCommerce.

== Description ==

TaxoCommerce Vocabulary helps site administrators maintain canonical labels, technical attributes and assignments to WooCommerce content.

= Key Features =

* Uses canonical existing vocabulary, role-mapping and technical attribute storage on migrating installations.
* Provides a resumable full-catalogue classifier with five CPU work levels, WP-Cron, pause/resume, progress export and suggestions from titles, descriptions, native product attributes, category patterns and optional supplier metadata. Automatic application of high-confidence canonical labels requires explicit administrator opt-in.
* Recovers controlled term aliases and technical unit extraction from the original classifier, with reviewable source evidence, without a monolith dependency.
* Supports CSV management of semantic and attribute masters and portable JSON import/export of assignments.
* Mandatory import simulation and MERGE/MIRROR modes make bulk updates reviewable.
* Numeric source IDs are audit-only: portable references are resolved against the target site's real objects.
* Integrated Auto Test: 16 read-only and explicitly skipped checks, two results per user for 30 days, and comparison between runs.
* In-plugin Manual: separate user and technical guides for screens, data model, security, and migration risks.

== Installation ==

1. Install and activate TaxoCommerce Vocabulary alongside WooCommerce.
2. Check existing masters and assignments before changing anything.
3. Export a backup before running an import.
4. Simulate JSON imports, review unresolved objects and then approve intentional changes.

== Changelog ==

= 0.3.33 =
* Complete the 15 new approval strings in ES, EN, FR, DE and NL and regenerate the MO catalogs, preserving existing translations. Issue #3548.
* Classifier bulk approval (#3548): review all proposals from the exact latest filtered analysis (up to 100 products) and apply them in small authenticated requests with progress and applied/skipped/error counts. Revalidate product text fingerprint, permissions, current proposal payload and state; skip stale, conflicting and already applied proposals. Keep individual approval and existing guarded writer. No deletion of product text; relocation requires separate evidence and verification (#3549).

= 0.3.32 =
* Register static Core module metadata without gettext or deferred initialization. Keep administrative translations and existing behavior unchanged. Issue #3433.

= 0.3.31 =
* Shared product controls with explicit read-only audit or safe audit-and-improve actions; no duplicate filters or worker. Keep split JSON reports and independent Vocabulary operation.

= 0.3.30 =
* Combine product audit, conservative local improvements and post-change verification in the existing worker. Full or filtered scope, five speeds, two streamed JSON views of the same durable log (applied decisions for audit and unresolved decisions/findings for later review); block writes on serious findings or unavailable evidence. Also version the previously integrated strict automatic-evidence policy and update its regression assertions.

= 0.3.29 =
* Remove superseded Auditor plan renderer; keep the single dashboard launcher, standalone Vocabulary and JSON action logs.

= 0.3.28 =
* Product improvement launcher in Auditor: full published catalogue or bounded selection, local action selector, five speeds, opt-in safe application and JSON log. No previous audit or AI requests required.

= 0.3.27 =
* Local enrichment actions from Vocabulary and optionally Auditor: existing classifier, canonical linguistic relations, controlled unit review, bounded catalogue/filtered batches and complete per-product JSON log. No external API or token usage; safe application opt-in only.

= 0.3.26 =
* Complete 13 administrative gettext keys per locale (65 entries in ES, EN, FR, DE and NL): review and normalization of proposed terms, approval controls and explanatory messages. Preserve 206 existing keys, rebuild the five MO files and extend the catalog regression. 219 keys per locale with no empty entries. No classifier, assignment or data changes. Issue #3230.

= 0.3.25 =
* Completed 73 administrative gettext keys per locale in five languages, mainly Code Check diagnostics and controls; preserved all prior translations. No classifier, vocabulary or assignment changes. Issue #3108.

= 0.3.24 =
* Display product titles alongside IDs in the classifier's review table, with a bounded WordPress lookup; no changes to active jobs or assignments. Issue #2891.


= 0.3.23 =
* Full catalogue scanning by bounded WP-Cron batches, five CPU levels, pause/resume and progress; native WooCommerce attribute evidence, cautious existing-category learning and explicit review/approval of canonical proposals. Safe-label auto-assignment is opt-in only, with no overwrites. Issue #2886.

= 0.3.19 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.3.18 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.3.17 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.3.13 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.3.10 =
* Extend the existing simulated MERGE/MIRROR portable JSON flow to WordPress posts and pages, including SEO landings represented as pages. Resolve by portable slug/path rather than source IDs; keep current product/category import contracts.

= 0.3.9 =
* Restore independent semantic extraction from product content, tags, brand and SKU, including technical units and controlled aliases. Preserve reviewable proposals and JSON; no automatic product changes.


= 0.3.8 =
* Nombre uniforme «Autocheck» y exportación JSON autenticada de los resultados con detalle por prueba.

= 0.3.7 =
* Cabecera administrativa uniforme de TaxoCommerce con nombre, icono y versión visible.
* Compatible sin Core; controles, pestañas y permisos intactos.


= 0.3.6 =
* Validate uploaded portable JSON metadata and repeat nonce verification at input readers.
* Document bounded taxonomy queries and scoped read-only admin URL nonce exceptions.
* Document narrowly scoped PHPCS exceptions for live custom-table queries without cross-plugin cache invalidation; keep all real SQL identifier preparation checks enabled.

= 0.3.5 =
* Prepare canonical vocabulary SQL identifiers with WordPress %i placeholders across admin, classifier, CSV and portable JSON import/export.
* Validate uploaded CSV metadata and sanitize classifier filters before use.
* Keep existing manual, Auto Test, data model and CSV/JSON behaviour; exclude tests and FTP metadata from the release ZIP.


= 0.3.4 =
* Add Auto Test tab: runtime, hooks, WooCommerce, MySQL, canonical schema tables, bounded reads, classifier, portable interface and manual; destructive operations explicitly skipped.
* Keep two per-user self-test reports for 30 days with version, results and regression comparison.
* Add in-plugin user and technical manuals, preserving the five existing tabs and CSV/JSON behaviour.
* Add PHP 7.4/8.4 regression test and ensure development tests are excluded from release ZIP.


= 0.3.3 =
* Replace direct PHP filesystem access in CSV import/export with WordPress-compatible handling.
* Render import forms directly with escaped values instead of concatenating raw form markup.

= 0.3.2 =
* Portable semantic backups, object identity resolution and import simulation.
* MERGE/MIRROR assignment controls and fingerprinted exports.

= 0.3.0 =
* Canonical storage reuse, independent classifier and CSV master exchange.

== Historical origins (monolith; not standalone releases) ==
* [Complete legacy and release history](https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/main/taxocommerce-vocabulary) (changelog.txt / CHANGELOG.md).

* Legacy origin: the monolith 2.2.1–2.2.8 cycles implemented the Vocabulary bridge, canonical product tags, semantic label editing and mapping between terms and catalogue records.
* The old SEO relationships and vocabulary tables were an input to taxonomy, category mapping, catalogue search and Dependiente semantic interpretation.
* Monolith 2.3.x evolved semantic classification and evidence-based relationships; vocabulary data had to remain stable while the plugins were separated.
* Standalone Vocabulary 0.3.x centralised semantic labels and catalogue relation administration with controlled import/export and integrity checks.
* Later standalone fixes tightened CSV upload limits and SQL identifier preparation, and resolved WordPress.org Plugin Check issues without inventing or recreating the historical taxonomy data.
* Vocabulary, Core and Assistant retain separate responsibilities: semantic terms, shared family administration and learning/search respectively.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.
