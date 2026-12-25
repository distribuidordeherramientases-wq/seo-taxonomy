=== TaxoCommerce Billing ===
Contributors: davidperezmartorell
Tags: woocommerce, invoices, proforma, quotes, pdf
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.33
License: MIT

WooCommerce invoices, proformas and quotations migrated from TaxoCommerce SEO.

== Description ==

TaxoCommerce Billing keeps the existing document workflow while moving it into an independent plugin.

= Key Features =

* Company and tax settings.
* Invoices and proforma invoices.
* Cart quotations for classic Cart and Cart Block.
* Order document registry and immutable snapshots.
* Rectifying invoices by substitution for VAT-only changes or corrected product-line taxable bases, with a separate numbered RECT series, mandatory reason, preserved original invoice, linked PDF and explicit customer email. Corrected VAT and gross are calculated from each line; existing WooCommerce orders and payments are NEVER modified. One rectification per original; mixed VAT classes/rates, charged shipping, fees, discounts, refunds and cross-quarter corrections require another workflow. A higher corrected total creates no automatic receipt; a lower corrected total may require a separate refund.
* Emits an optional WordPress action after successful invoice issuance for independent accounting consumers; no mandatory Accounting dependency.
* Document numbering and series.
* PDF generation using the same Dompdf 3.1.6 engine as the historical module.
* Email attachments and resending.
* WooCommerce order metabox and customer documents.
* Integrated user and technical Manual on the Billing settings screen.
* On-demand, read-only Autotest to check module availability, saved settings, document table, PDF loader and WooCommerce hooks without issuing documents or sending emails.

The plugin reuses the existing seo_facturas_* options and seo_factura_documents table.
It does not create a parallel document database and does not include a destructive uninstall routine.

== Installation ==

1. Install and activate WooCommerce and TaxoCommerce Billing.
2. Open TaxoCommerce > Billing when TaxoCommerce Core is active (otherwise use the Billing menu).
3. Review Datos empresa and fiscal settings, then enable the document system only after verifying company details and document series.
4. Configure invoices, proformas and cart quotations as required. Review the integrated Manual and run Autotest before using real customer orders.
5. Confirm PDF generation and permitted customer downloads in a staging environment before live billing.

== Changelog ==

= 0.1.33 =
* Substitution rectifications: reserve the RECT number and store the document in one transaction, so a failed or simultaneous issue leaves no numbering gap.
* All rectifications lock the RECT counter first, so simultaneous issues for different invoices wait for each other instead of one failing on MariaDB.

= 0.1.32 =
* Invoices and proformas: reserve the number and store the document in one transaction, so a failed or simultaneous issue leaves no numbering gap.

= 0.1.31 =
* Refund rectifications: reject refunds of an invoice that already has a total cancellation, and reserve the RECT number in the same transaction that issues the draft, so a failed or concurrent validation leaves no numbering gap. Issue #3782.

= 0.1.30 =
* Atomic total cancellation: lock the original invoice, recheck competing rectifications, and reserve/rollback the RECT sequence in the same transaction. Preserve products, shipping, fees and historical snapshot reconciliation. Issue #3788.

= 0.1.29 =
* Total cancellation includes original products, shipping, fees and explicit reconciliation for historical snapshots. Supports an existing full WooCommerce refund without creating another economic movement. Issue #3788.

= 0.1.24 =
* Complete three administrative gettext keys per locale (15 entries in ES, EN, FR, DE and NL): Autocheck and rectifying-invoice issue and delivery notices. Preserve 150 existing keys, rebuild the five MO files and extend the catalog regression. 153 keys per locale with no empty entries. No invoice behavior or data changes. Issue #3229.

= 0.1.23 =
* Add 82 administrative gettext keys per locale (410 translations in ES, EN, FR, DE and NL), covering Code Check, headers, official plugin link and Autocheck. Preserve all 68 existing entries, rebuild five native MO catalogs and add POT/PO/MO regression. No invoice, quotation, tax, PDF, settings or data changes. Issue #3218.

= 0.1.18 =
* Full IGIC and IPSI rate catalogs with WooCommerce tax classes. Issue #2762.


= 0.1.17 =
* Optional EU B2B VIES reverse charge and IGIC/IPSI tax labels for Canarias/Ceuta/Melilla. Issues #2761 #2762.

= 0.1.16 =
* Inclusive VAT restored for new invoices, proformas and cart quotes: one-time tax-rate repair when needed, form destination used for cart tax, and block emission when standard taxable lines have zero tax. Does not alter issued PDFs. Issue #2757.
* Align Stable tag with plugin Version 0.1.16 so Plugin Check packaging can pass.

= 0.1.12 =
* Local Description and Plugin URI replace REST excerpt requests and caches in the header. Issue #2494.


= 0.1.11 =
* Display the last verified official excerpt from the developer's Plugin URI during HTTP errors; avoid stale negative cache and show bundled author Description on first-install network failure. No dependency on customer content. Issue #2489.



= 0.1.10 =
* Three-zone responsive admin header, centered official developer information and own Markdown history; remove shop administrator URL configuration. Issue #2476.

= 0.1.6 =
* Added an optional, collapsed version history beneath the admin header title, reading only this plugin's bundled CHANGELOG.md. No new admin tab, Core dependency, data changes or external requests.


= 0.1.4 =
* Unifica «Autocheck» y permite descargar JSON autenticado de los resultados de la última ejecución, sin modificar servicios ni contenidos.

= 0.1.3 =
* Cabecera administrativa uniforme de TaxoCommerce con nombre, icono y versión visible.
* Compatible sin Core; controles, pestañas y permisos intactos.


= 0.1.2 =
* Billing administration now has a unique route, separate from the monolithic plugin, with eight visible tabs including Manual and Autotest.
* Preserved existing invoice, proforma and quotation functionality while removing duplicate legacy navigation from the independent screen.
* Added an isolated routing regression test covering coexistence with the legacy controller.

= 0.1.1 =
* Added in-plugin user and technical manuals for Billing administration and WooCommerce integrations.
* Added a read-only Autotest, restricted to administrators, without document generation, database modification or outgoing requests.
* Added isolated regression coverage; developer tests remain excluded from release ZIPs.

= 0.1.0 =
* Migrated the existing document module into an independent TaxoCommerce plugin.

== Historical origins (monolith; not standalone releases) ==
* [Complete legacy and release history](https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/main/taxocommerce-facturacion) (changelog.txt / CHANGELOG.md).

* Historical source: document generation, invoices and quotations were maintained in the TaxoCommerce SEO monolith before the standalone Billing module; this section is not a Billing release.
* The legacy implementation used seo_facturas_* options and the seo_factura_documents table; the standalone extraction retained those stores instead of resetting customer documents.
* Earlier checkout and tax corrections avoided adding VAT twice to retail prices already expressed with tax included.
* The original document enable/disable control was restored after an earlier regression; billing behavior depends on those explicit administrative settings.
* Standalone 0.1.0 was a one-to-one extraction of the legacy billing/document functions, keeping existing options and document data rather than redesigning accounting.

== Local plugin information ==

The developer information panel shows only bundled `Description` metadata and an outbound `Plugin URI` link. No external request is made.
