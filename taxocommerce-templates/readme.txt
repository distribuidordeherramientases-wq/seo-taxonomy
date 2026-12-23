=== TaxoCommerce Templates ===
Contributors: davidperezmartorell
Tags: templates, roles, pages, woocommerce
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.4.75
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Register WordPress and WooCommerce request templates, maintain SEO role assignments and audit existing PHP template associations.

== Description ==

The affiliate route accepts explicit external-product template assignments independently of the direct-sale route. Existing unassigned affiliate requests retain their previous rendering. Saved desktop and mobile layouts can be copied between designs and markets without changing routing or activation. Shared product and category contexts reduce duplicate code while preserving the existing market and device presentations.

The routing screen is the single inventory, including WooCommerce fragments and the affiliate route even before assignment. Open existing designs or create independent drafts directly from a route. The Designer retains the FRONT composer and PHP library. Visual module drafts do not replace public PHP rendering automatically. For affiliate designs using template-affiliate.php, administrators may explicitly publish the order and visibility of the supported product body blocks for the selected market and device. The product hero, navigation, footer and legal disclosures remain intact. Disable or restore a publication without deleting the draft. Existing international pilot views currently support description and technical specifications. Open Edit body from any saved template design to prepare an independent country/device body layout using the shared row/column and style editor. Drafts remain separate from publication. Built-in FRONT, WooCommerce product-category and product designs using the corresponding integrated PHP files support explicit body publication, rollback and disable. Other body families retain their existing renderers and draft-only editor. The original commercial FRONT PHP remains available as fallback only when no applicable body is published. With an active published FRONT, the router selects the independent fixed PHP shell before legacy PHP, including for a posts homepage. Each explicit publication writes two JSON files in the WordPress uploads directory under taxocommerce-templates/published-front/<design hash>/<market>/, with immutable SHA-256 names and an atomic database pointer. The editor shows the publication source: json, database_legacy (0.4.68 snapshot) or database_recovery (file missing or invalid; current valid database snapshot used). Republish to create or repair the device files. Draft saves do not change them. The independent shell preserves published header and footer, native WordPress hooks and site structured data; unpublished header/footer use neutral site identification. With a posts homepage, title/excerpt use site name/description. Optional empty blocks stay empty. A device-aware page cache is required if the site caches public responses.

TaxoCommerce Templates is a standalone request-template routing and management plugin for WordPress and WooCommerce. It supports three areas:

External products associated with the optional TaxoCommerce Suppliers catalogue display the supplier's stored tax-inclusive price without a merchant margin, and their template-generated structured offer uses the same price and currency. No WooCommerce product data is changed; supplier pricing is read only when rendering a product. Non-supplier products retain their native WooCommerce prices.

= Atomic Style Manager (0.4.55) =

Templates > Styles defines editable properties and optional global defaults for the following atomic style types: Text (including links and menus), Buttons (including cart/account links), Images (including the site logo), Forms (native search and the wrapper of shortcode integrations), and Spacers. Each type may enable only the properties that its administrators need, with strict bounded colors, numeric ranges and predefined select choices. The heading tag H1/H2/H3/P/SPAN is an optional semantic HTML element choice on title, tagline and free-text blocks only; it is never inherited globally. Multiple headings in a header can adversely affect page semantics, so editors must choose appropriate tags.

Each Header or Footer block retains a stable individual ID, regardless of type or market/device variant. A visible gear button on every block opens a shared mobile-friendly style dialog. Only the enabled controls for that specific type are editable; when no property is enabled, the dialog links to the Styles master settings. Each property can keep the original theme value, inherit its explicit general default, or use an individual override. Cancel leaves the draft unchanged; Accept validates the values and writes the current market's normalized draft JSON via authenticated AJAX with nonce, capability checks, size limits and optimistic draft revision. Accept never publishes the header or footer; use the existing Publish action separately.

A single per-installation JSON style model is stored outside the plugin at wp-content/uploads/taxocommerce-templates/styles/style-model.json (or the configured uploads directory). Style values for individual IDs are contained in the existing WordPress Header/Footer draft and publication JSON structures. This preserves published snapshots, per-market/device isolation and rollback. Updating the plugin does not overwrite styles, change public layouts or install dependencies. Legacy v1/v2 settings are upgraded on read, with previous individual values preserved. Shortcode styling is scoped to its surrounding element; the shortcode plugin retains ownership of its own form markup.

= Reusable complements (0.4.57) =

Use Complements to prepare separate responsive designs for visitor preferences, categories, related categories, clusters, primary/secondary hubs, Amazon and VEVOR. Reuse the Header/Footer editor, styles, publication and JSON/HTML audit. Insert a published design explicitly with [taxocommerce_complement type="hub_secondary"]. No existing template body is replaced automatically. Visitor interests stay in the browser, require an approved purpose and valid optional consent, and are not saved as individual records in WordPress. Affiliate fragments are initially ES/US only, with contextual Amazon affiliate links and market-filtered VEVOR data. Existing category affiliate blocks are unchanged by default.

= Key Features =

* Request types: WordPress front page, posts, pages, archives, taxonomies, search, 404, custom post types and registered public taxonomies, as well as classic WooCommerce shop/cart/checkout/account/order pages and selected native WooCommerce PHP template hooks.
* Editorial roles: retain cluster, primary and secondary hub, landing and mail-template assignments using compatible `seo_nodes`, `seo_templates` and `seo_mail_templates` records. Mobile and desktop variants belong to one primary assignment.
* Template library: inspect built-in source code read-only; create, duplicate, download and edit custom PHP templates; upload PHP files subject to syntax checking and a 1 MiB limit; back up custom files before replacement.
* Header designer: keep desktop/mobile drafts per market, explicitly publish a separate snapshot, restore the previous publication or return to the original header. Preview and export readable JSON/HTML for external review using the same public renderer.
* Footer designer: build a responsive footer from the same blocks, including dynamic copyright and registered WordPress shortcodes, with independent drafts/publications and full JSON/HTML export. GeneratePress, Storefront and block footer template parts are supported, plus [taxocommerce_footer] for explicit theme integration.

= Publishing a header and exporting an audit =

Open the header designer, select a market and review both desktop and mobile layouts. Save Draft keeps your work without changing the active header. Publish Header applies the current validated composition to this installation while Templates policies are enabled; updating the plugin never publishes a draft automatically. Restore Previous Header and Disable Published Header preserve the saved draft. A first publication can be reverted to the original theme/template header.

The audit panel below the editor updates automatically and offers Copy/Download JSON and HTML. JSON contains the normalized composition and local media/menu identifiers; HTML contains the current rendered output and a link to the plugin stylesheet. These exports describe the draft, are not executable PHP, and can be imported into the matching component as an editable draft. A separate published JSON download is available when a publication exists. No external audit service receives data automatically. The complete JSON is available under Edit body and includes both devices of the shared market header/footer plus the body of this design. Complete import explicitly replaces those three drafts only. Existing published snapshots and routing are unchanged. Media/menu IDs and inherited global style values remain installation-local and must be reviewed after cross-site imports.

Automatic header integration covers Templates page shells, GeneratePress, Storefront and header template parts in block themes. Storefront retains its masthead, wrappers, skip links and third-party callbacks; only native header content is replaced while a publication is active. Other classic themes can place `[taxocommerce_header]` in their header region through an explicit theme integration; inserting it into page content does not remove the theme header. Menu, search, contact and account links use native APIs; cart/product search require WooCommerce. Page-cache integrations may use `taxocommerce_templates_header_publication_changed` to purge affected pages after explicit publication.

Custom templates are stored in a separate WordPress content library rather than the plugin folder. Built-in source files are never overwritten from the editor.

**Important:** PHP source upload and execution are advanced trusted-administrator features that may not meet the security and policy requirements for new plugins distributed through the public WordPress.org directory. This version is a private migration and staging-validation build, **not an approved public-directory release**. Do not submit it to WordPress.org until the executable PHP editing feature has been removed, split off or explicitly accepted by the directory reviewers.

== Installation ==

1. Install and activate on a test WordPress installation; TaxoCommerce Core is not required.
2. Inspect all request types and imported associations in the audit area.
3. Leave the new template routing engine disabled until existing templates and dependencies are validated in STAGING.
4. Verify that the old routing engine is not active for the same request during migration.
5. Enable only individual tested request assignments. A syntactically valid PHP file may still cause runtime failures.

== Security ==

The PHP template editor requires administrator permissions and WordPress permission to edit PHP/plugin code. Validate every uploaded file and keep hosting backups. Library files are stored outside the plugin directory under `wp-content/taxocommerce-templates-library`; review web-server execution restrictions and filesystem permissions carefully. Never permit untrusted users to upload or edit executable PHP.

AJAX/JSON endpoints and WooCommerce action callbacks are not themselves request templates; this module must not insert HTML into JSON responses. Block-based `wp_template` content should be edited with the native WordPress Site Editor.

== Migration and Compatibility ==

The plugin preserves existing role/request records and copies compatible historic template resources without directly loading the old monolith's PHP files. It does not reassign page IDs or automatically alter existing `seo_nodes` relations. Pilot-specific international VEVOR template routes remain with their existing owner until explicitly migrated.

The association-audit panel compares old and new file locations, roles without templates, missing desktop/mobile variants and mail templates, and exports a CSV inventory. A file inventory or PHP lint pass does not establish visual or functional equivalence.

== Developer Notes ==

Use `tct_request_definitions` to extend named request definitions and `tct_request_candidates` to customise frontend request resolution precedence. Request types not using `template_include` or the native WooCommerce template hooks need their own dedicated integration.

== Manuals ==

Open the Manual tab in Templates to read two integrated guides without executing diagnostics or changing settings:

* User manual: safe policy activation, route assignment, filters, countries, desktop/mobile drafts, trusted PHP library, existing SEO roles, migration audit and voluntary Autocheck.
* Technical manual: class/file map, tables and options, hooks and routing precedence, security, WordPress/WooCommerce fallbacks, plugin integration, QA, maintenance and troubleshooting.

Both guides are read-only, administrator-only, and ship inside the standalone plugin. Editing PHP remains a trusted-administrator capability and is not made safer by reading a manual.

== Changelog ==

= 0.4.75 =
* Generate PHP templates for each published visual design and market, with independent desktop/mobile PHP layouts. WordPress routes through the generated template while retaining the shared renderer and legacy JSON publication compatibility. #3771.

= 0.4.74 =
* Fix PHP editor assignment for TaxoCommerce structural routes and custom page roles. Open the bundled source and persist the edited copy as the active request template. Add route-resolution regression coverage. #3771.


= 0.4.73 =
* Generalize explicit visual body publication to page-level routes supported by the body editor. Published layouts are selected by design, market and device; original PHP remains the fallback. Add archive post cards and post date/author blocks. #3771.


= 0.4.72 =
* Delete inactive template designs with confirmation from Routing and the design editor. Shared PHP files, classic mappings and historical physical JSON remain unchanged. #3755.

= 0.4.71 =
* Publish the visual product body with independent desktop/mobile JSON, native WooCommerce blocks, optional supplier images and technical attributes, and explicit shortcodes. The published stock alert uses the current site name and admin email (filter taxocommerce_templates_stock_alert_recipient); legacy PHP is unchanged. Unpublished products and higher-priority affiliate/pilot routes retain their previous rendering. #3722.

= 0.4.70 =
* Añade el elemento visual Filtros de productos a categorías WooCommerce, con publicación explícita y estado compartido con resultados, ordenación y paginación. Mantiene FRONT y categorías sin publicación. #3703.

= 0.4.69 =
* Published FRONT is routed directly to a fixed independent renderer, bypassing legacy commercial and library PHP overrides. Each explicit publication writes two persistent, checksummed JSON device files per design and market outside the plugin, then atomically switches the database publication pointer. Existing 0.4.68 snapshots remain usable, and missing or corrupt files recover the last valid database publication, never the commercial body. Preserve independently published header/footer, support a posts homepage and empty optional blocks, expose the source in the editor and test the route-to-document flow. Issue #3694.

= 0.4.68 =
* Exchange validated JSON per component or complete template; explicit reversible FRONT body publication using native WordPress and WooCommerce content with legacy fallback. Issue #3681.

= 0.4.67 =
* Independent body editor pilot per design, country and device, with shared row/column and style controls, semantic block presets and draft-only structural preview. Issue #3603.

= 0.4.66 =
* Publish affiliate product body layouts by market/device with original rendering fallback, independent drafts and restoration. Issue #3559.

= 0.4.65 =
* Prefix the new affiliate market recovery variable without changing routing. Issue #3554.

= 0.4.64 =
* Direct affiliate routing and editing links, persistent PHP copies with preserved dependencies, no automatic activation. Issue #3554.

= 0.4.63 =
* Shared product, category, campaign and supplier stock contexts; retain market/device behavior and prepared SQL. Issue #3389.

= 0.4.58 =
* Remove the obsolete SEO content reconciliation tab and its write handler. Preserve existing descriptions, SEO relations and public template readers. Issue #3481.

* Complete user and developer style documentation, localize editor controls and palettes, and synchronize 735 messages in each of the five PO/MO catalogs and the POT. Add coverage regression checks.

= 0.4.57 =
* Reusable complement editor and scoped catalogue collections; optional local visitor preferences, no new visitor database. Issue #3474.

= 0.4.51 =
* Add an independent visual Footer tab with reusable blocks, public theme integrations, preview, publication/recovery and JSON/HTML audit. Issue #3415.


= 0.4.50 =
* Use one product pilot market decision in the main router and fallback dispatcher; explicit country takes precedence over category slugs and ambiguous legacy markets cannot select a foreign pilot. Reuse the international structural view for primary and secondary hubs, preserving same-market parent/child/category links, content, locale, menus and external image policy. Spanish variants, published headers, external shortcode blocks and existing designs remain available. Issue #3402.

= 0.4.49 =
* Add a generic header block for an existing registered WordPress shortcode. It supports a single shortcode with attributes, does not create snippets or execute arbitrary PHP, and gracefully hides missing plugins. The basic search block stays available. Issue #3394.


= 0.4.48 =
* Publish, restore and disable independent per-market header snapshots with an atomic revision check. Preserve drafts and the Templates policy switch. Issue #3387.
* Share the escaped server renderer across live headers, sandboxed previews and downloadable JSON/HTML audits. Add native menu/search/contact/WooCommerce links, local SVG icons/flags and responsive device variants.
* Add GeneratePress, Storefront and block-template integrations and preserve existing template shells, native skip links and third-party callbacks. Extend lifecycle, concurrency, security, responsive and browser tests and the deployment validation gate. Update both manuals and changelogs.

= 0.4.47 =
* Add image/icon buttons including flag and contact presets, free text, phone and email blocks, and an accessible white palette with automatic foreground contrast in header draft previews. Issue #3336.


= 0.4.46 =
* Allow removing header blocks directly in each row with a confirmation and an immediate draft preview update. Issue #3336.


= 0.4.45 =
* Add a configurable second header row with independent columns and movable blocks, plus an optional full-width horizontal divider with customizable color. Existing drafts remain compatible. Issue #3336.


= 0.4.44 =
* Move header blocks between columns by drag and drop, retaining keyboard-friendly column selector. Saved Media Library logo and image attachments appear in the preview after reload. Issue #3336.


= 0.4.43 =
* Add a dedicated header block editor for isolated per-market, per-device drafts with layout, media picker, color palettes and preview. Public headers remain unchanged. Issue #3336.


= 0.4.39 =
* Complete all 70 remaining gettext keys from the user and technical manuals (350 entries across ES, EN, FR, DE and NL). Preserve all 328 existing keys and four plural keys, rebuild the five MO files and extend the catalog regression. 398 keys per locale with no empty entries. No routing, design, public template, configuration or data changes. Issue #3239.

= 0.4.38 =
* Add 39 manual index, headings, table labels, short instructions and troubleshooting symptoms in each of ES, EN, FR, DE and NL (195 translations). Preserve all 289 existing keys and plural forms; rebuild native MO catalogs and extend the five-locale regression. Longer manual paragraphs remain pending. No routing, design, data or public template changes. Issue #3216.

= 0.4.37 =
* Add 88 administrative gettext strings in each of ES, EN, FR, DE and NL (440 translations), including code-check findings, Autocheck, headings and error messages. Preserve existing translations and plural forms, rebuild all five MO catalogs, and extend offline catalog regression. No routing, templates, public content or data changes. Refs #3198.

= 0.4.36 =
* Document the contextual discovery modules introduced in 0.4.35 in the integrated user and technical manuals, including market scope, limits, maintenance and verification. Complete historic entries for 0.4.34 and 0.4.35 and link PR #3109 / issue #3151. Documentation only; no routing, catalog or template changes.

= 0.4.35 =
* Add bounded, optional public navigation blocks to cluster, hub, category and product templates; preserve existing relationships and URLs.


= 0.4.34 =
* Add a collapsed promotional-price transparency notice for Spanish stores; no price calculations changed.

= 0.4.30 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.4.29 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.4.28 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.4.25 =
* Country-scoped cookie-policy and consent-preferences links in the Spanish shared footer, VEVOR international footer and international cluster footer.
* Route the five country-specific WordPress policy pages to a matching legal page shell; show public policy links only after publication. Preserve the Insights consent manager and never modify the visitor's decision.


= 0.4.23 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.4.19 =
* For long native document titles, omit the redundant site name while retaining post/category names. Provide descriptive ALT text for informative homepage image links on desktop and mobile.

= 0.4.18 =
* Avoid duplicated SEO meta descriptions in TaxoCommerce public templates; preserve the first external SEO plugin description and provide a contextual fallback only if none is emitted. Keep a single canonical link.

= 0.4.16 =
* Fix English/Spanish admin localization and compiled gettext catalogs; preserve Core-style loading on init.

= 0.4.15 =
* Second partial Plugin Check remediation: prepared role and audit SQL identifiers, scalar guards for admin input. Remaining warnings and WordPress.org editor blocker still pending.

= 0.4.14 =
* Initial targeted review of Plugin Check warnings: prepare table identifiers in key SQL routes and audit queries, validate editor input types, and version the international cluster stylesheet.
* Further security, caching and performance warnings remain under issue #2189; this is not an approved WordPress.org release.


= 0.4.13 =
* Prepare SQL table identifiers with WordPress %i placeholders across 16 template and compatibility files, addressing 32 Plugin Check SQL errors without changing output or assignments. Add regression and PHP lint checks.
* WordPress.org release remains blocked pending the full review and separation of private executable-PHP editing.

= 0.4.12 =
* Fix 12 filesystem Plugin Check errors using WordPress filesystem APIs while preserving editing, imports, downloads and CSV exports. The executable PHP editor remains private-only and blocks WordPress.org publication.

= 0.4.11 =
* Add the integrated Manual tab with detailed User Manual and Technical Manual, anchored contents, troubleshooting and a read-only permissioned smoke test.
* Document existing behaviour only; no public template filters, stored route assignments or business operations changed.


= 0.4.10 =
* Nueva pestaña «Autocheck» independiente: comprueba clases, rutas, tablas y políticas sin cambiar plantillas; exporta JSON autenticado.

= 0.4.9 =
* Cabecera común de administración basada en TaxoCommerce Core, sin dependencia de Core.
* Se conservan pestañas, permisos y procesos existentes.


= 0.4.0 =
* Standalone request and WooCommerce template routing.
* Existing editorial role and assignment compatibility.
* Independent custom PHP template library, variants and audit reports.

== Historical origins (monolith; not standalone releases) ==
* Legacy origin: the WordPress/WooCommerce theme templates, content-role routing, cluster/hub page presentation and product/category layouts were developed within TaxoCommerce SEO; old monolith releases are not Templates versions.
* The monolith 2.3.x–2.4.0 line included frontend content integration, editorial roles, product/category information blocks, menu assignments and canonical content relationships.
* Standalone Templates evolved into an independent template library and editor with explicit assignment and compatibility checks for existing WordPress pages.
* International storefront work introduced country-specific presentation for Spain, United States, Germany, Netherlands and France, with separate menus and country metadata.
* Follow-up work aligned the United States template with the shared international layout and investigated header menu fallback where raw categories appeared instead of configured menus.
* WordPress.org preparation addressed translation strings and template/FAQ rendering, while private PHP editing remained a controlled administrator-only capability.
* Version 0.4.0 is the current standalone series; earlier monolith milestones must not be represented as fabricated 0.x Templates releases.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.


