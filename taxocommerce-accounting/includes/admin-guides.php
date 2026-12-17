<?php
/**
 * Read-only user and technical documentation for Accounting.
 *
 * @package TaxoCommerceAccounting
 */
defined( 'ABSPATH' ) || exit;

/**
 * Render one documentation section with safe translated content.
 *
 * @param string $title Heading.
 * @param array  $steps Ordered explanatory paragraphs.
 * @return void
 */
function tca_guide_section( $title, $steps ) {
    echo '<section class="tca-guide-section"><h3>' . esc_html( $title ) . '</h3><ol>';
    foreach ( $steps as $step ) {
        echo '<li>' . esc_html( $step ) . '</li>';
    }
    echo '</ol></section>';
}

/**
 * User guide: no business writes, database mutations or remote requests.
 *
 * @return void
 */
function tca_render_user_manual() {
    echo '<h2>' . esc_html__( 'Accounting user manual', 'taxocommerce-accounting' ) . '</h2>';
    echo '<p>' . esc_html__( 'Accounting is an internal fiscal register. Its reports and estimated tax figures must be reviewed by a qualified professional; it never files official returns.', 'taxocommerce-accounting' ) . '</p>';
    tca_guide_section( __( 'Initial configuration', 'taxocommerce-accounting' ), array(
        __( 'Open Settings and select the first real commercial date. Earlier test orders are not imported as sales.', 'taxocommerce-accounting' ),
        __( 'Check the base country, currency, tax administration and optional advisor settings. Do not enable automatic sales import until your existing records have been reviewed.', 'taxocommerce-accounting' ),
        __( 'In Treasury, create the actual bank and cash accounts, verify opening balances and reconcile any previous movements before enabling automatic receipts.', 'taxocommerce-accounting' ),
    ) );
    tca_guide_section( __( 'Sales, supplier invoices and expenses', 'taxocommerce-accounting' ), array(
        __( 'Import paid WooCommerce sales in bounded pages from Sales. Imported records are drafts: check the issued invoice, dates, VAT and tax treatment before validation.', 'taxocommerce-accounting' ),
        __( 'Register supplier purchases in Received invoices, operating costs in Expenses and depreciable equipment in Assets. Use Intra-EU for operations requiring separate review.', 'taxocommerce-accounting' ),
        __( 'Use the dedicated CSV template when importing purchase or expense data. Imported invoices remain drafts; CSV import does not record payment.', 'taxocommerce-accounting' ),
        __( 'Attach original invoices to saved purchase or expense records. Encrypted originals are not public media files and are not included in CSV or JSON exports.', 'taxocommerce-accounting' ),
    ) );
    tca_guide_section( __( 'Validation, payments and corrections', 'taxocommerce-accounting' ), array(
        __( 'Confirm tax classification, taxable base, VAT, total and deductible percentage before validating a record. A draft is excluded from validated domestic VAT totals.', 'taxocommerce-accounting' ),
        __( 'Record a payment or receipt only after confirming the real movement, account, date and amount. Fiscal approval alone never moves money in Treasury.', 'taxocommerce-accounting' ),
        __( 'Use the audited correction form to return a validated record to draft with a required reason. Review and validate the corrected entry again; original issued invoices and WooCommerce orders are not rewritten.', 'taxocommerce-accounting' ),
    ) );
    tca_guide_section( __( 'Reports and data protection', 'taxocommerce-accounting' ), array(
        __( 'Review Summary and the colour-coded pending items; Hacienda provides indicative VAT books and preparatory information, not filed AEAT forms.', 'taxocommerce-accounting' ),
        __( 'Export CSV or JSON for internal accounting review, and optionally generate a quarterly working pack for your advisor.', 'taxocommerce-accounting' ),
        __( 'Run the read-only Autocheck. Back up the plugin database tables and encrypted invoice files together, preserving the WordPress authentication salts.', 'taxocommerce-accounting' ),
    ) );
}

/**
 * Technical guide: documentation of existing interfaces, not an API promise.
 *
 * @return void
 */
function tca_render_technical_manual() {
    echo '<h2>' . esc_html__( 'Accounting technical manual', 'taxocommerce-accounting' ) . '</h2>';
    echo '<p>' . esc_html__( 'This plugin requires WooCommerce but has no mandatory dependency on another TaxoCommerce module. Integrations with invoicing plugins are optional.', 'taxocommerce-accounting' ) . '</p>';
    tca_guide_section( __( 'Data ownership and installation', 'taxocommerce-accounting' ), array(
        __( 'Activation creates plugin-owned tables using the active WordPress database prefix; schema upgrades are versioned and must preserve existing fiscal records.', 'taxocommerce-accounting' ),
        __( 'The fiscal ledger uses source and source_id identity to avoid duplicate imports. The sales importer uses WooCommerce order APIs without changing orders.', 'taxocommerce-accounting' ),
        __( 'Supplier attachments are stored encrypted outside the public media library. Restore database rows, encrypted files and original WordPress authentication salts as one consistent backup.', 'taxocommerce-accounting' ),
    ) );
    tca_guide_section( __( 'Fiscal processing and reconciliation', 'taxocommerce-accounting' ), array(
        __( 'Validation and corrections are audited separately from immutable issued invoices. Corrections can return an approved ledger entry to draft; they do not edit WooCommerce orders or source PDFs.', 'taxocommerce-accounting' ),
        __( 'Treasury bank and cash movements are recorded only after explicit confirmation or an enabled, qualified paid-order receipt flow. Avoid duplicate historical reconciliation.', 'taxocommerce-accounting' ),
        __( 'Hacienda figures and CSV/JSON exports are preparatory reports. They do not submit declarations, certify VAT treatment or replace professional review.', 'taxocommerce-accounting' ),
    ) );
    tca_guide_section( __( 'Operations and troubleshooting', 'taxocommerce-accounting' ), array(
        __( 'Administrative access requires the WooCommerce management capability; write actions additionally use WordPress nonce and validation checks.', 'taxocommerce-accounting' ),
        __( 'Scheduled sales imports use WP-Cron and can be delayed on sites without reliable traffic or a configured scheduler.', 'taxocommerce-accounting' ),
        __( 'Use Autocheck to inspect draft and review status without changing records. Use the existing test suite before deploying upgrades and compare fiscal and bank balances after deployment.', 'taxocommerce-accounting' ),
    ) );
}
