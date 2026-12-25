<?php
/**
 * Plugin Name: TaxoCommerce Accounting
 * Description: Independent WooCommerce fiscal register, purchase expenses, monthly VAT summaries and safe data exports.
 * Version: 0.1.47
 * Release Date: 2026-12-25
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: TaxoCommerce
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-accounting
 * Domain Path: /languages
 */
defined( 'ABSPATH' ) || exit;

define( 'TCA_VERSION', '0.1.47' );
define( 'TCA_DB_VERSION', '10' );
define( 'TCA_OPTION', 'tca_settings_v1' );
// Prefer official WordPress language packs; load bundled MO only as a fallback.
add_action( 'init', static function () {
    $domain = 'taxocommerce-accounting';
    if ( is_textdomain_loaded( $domain ) ) return;
    $locale = sanitize_file_name( determine_locale() );
    $official = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
    if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) return;
    $fallbacks = array( 'es' => 'es_ES', 'en' => 'en_US', 'fr' => 'fr_FR', 'de' => 'de_DE', 'nl' => 'nl_NL' );
    $language = substr( strtolower( $locale ), 0, 2 );
    $filename = $domain . '-' . ( isset( $fallbacks[ $language ] ) ? $fallbacks[ $language ] : $locale ) . '.mo';
    $catalog = plugin_dir_path( __FILE__ ) . 'languages/' . $filename;
    if ( is_readable( $catalog ) ) load_textdomain( $domain, $catalog );
}, 5 );

require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-document-amounts.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-provider-invoices.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-issued-invoice.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-corrections.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-hacienda.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-treasury.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-settlements.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-expense-csv.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-depreciation.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-review-navigation.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-status-colors.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-advisor-pack.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/class-tca-advisor-mail.php';
require_once plugin_dir_path( __FILE__ ) . 'includes/admin-guides.php';

/** Own data; no dependency on any TaxoCommerce module. */
function tca_table() {
    global $wpdb;
    return $wpdb->prefix . 'taxocommerce_accounting_entries';
}
function tca_settings() {
    $today = current_time( 'Y-m-d' );
    $defaults = array(
        'start_date' => substr( $today, 0, 7 ) . '-01',
        'auto_sync_sales' => 0,
        'auto_receipts_account_id' => 0,
        'auto_receipts_since' => $today,
        'country'    => function_exists( 'wc_get_base_location' ) ? (string) ( wc_get_base_location()['country'] ?? 'ES' ) : 'ES',
        'currency'   => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR',
        'territory'  => 'aeat',
        'manager_email' => '',
        'manager_enabled' => 0,
        'manager_send_day' => 1,
    );
    return wp_parse_args( (array) get_option( TCA_OPTION, array() ), $defaults );
}
function tca_install() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $table = esc_sql( tca_table() );
    $sql = "CREATE TABLE {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        source varchar(24) NOT NULL DEFAULT 'manual',
        source_id bigint(20) unsigned NOT NULL DEFAULT 0,
        kind varchar(24) NOT NULL DEFAULT 'expense',
        expense_type varchar(24) NOT NULL DEFAULT 'current',
        service_date date NULL,
        useful_life_years smallint(5) unsigned NOT NULL DEFAULT 0,
        fiscal_date date NOT NULL,
        document_no varchar(100) NOT NULL DEFAULT '',
        party varchar(191) NOT NULL DEFAULT '',
        tax_id varchar(48) NOT NULL DEFAULT '',
        concept text NULL,
        amount_base decimal(18,2) NOT NULL DEFAULT 0.00,
        amount_tax decimal(18,2) NOT NULL DEFAULT 0.00,
        amount_total decimal(18,2) NOT NULL DEFAULT 0.00,
        deductible_pct decimal(5,2) NOT NULL DEFAULT 0.00,
        currency varchar(8) NOT NULL DEFAULT 'EUR',
        treatment varchar(24) NOT NULL DEFAULT 'review',
        status varchar(24) NOT NULL DEFAULT 'draft',
        notes text NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY source_identity (source,source_id),
        KEY fiscal_period (fiscal_date,kind),
        KEY expense_schedule (kind,expense_type,service_date),
        KEY state (status)
    ) {$wpdb->get_charset_collate()};";
    dbDelta( $sql );
    TCA_Provider_Invoices::install_schema();
    TCA_Corrections::install_schema();
    TCA_Treasury::install_schema();
    TCA_Settlements::install_schema();
    update_option( 'tca_db_version', TCA_DB_VERSION, false );
    if ( false === get_option( TCA_OPTION, false ) ) {
        add_option( TCA_OPTION, tca_settings(), '', false );
    }
}
register_activation_hook( __FILE__, 'tca_install' );
add_action( 'admin_init', static function () {
    if ( current_user_can( 'manage_woocommerce' ) && get_option( 'tca_db_version' ) !== TCA_DB_VERSION ) {
        tca_install();
    }
} );
function tca_capable() {
    return current_user_can( 'manage_woocommerce' );
}
function tca_admin_url( $tab = 'summary', $args = array() ) {
    return add_query_arg( array_merge( array( 'page' => 'taxocommerce-accounting', 'tab' => $tab ), $args ), admin_url( 'admin.php' ) );
}
function tca_menu() {
    $parent = function_exists( 'taxocommerce_core' ) || defined( 'TAXOCOMMERCE_CORE_VERSION' ) ? 'taxocommerce-core' : '';
    if ( $parent ) {
        add_submenu_page( $parent, __( 'Accounting', 'taxocommerce-accounting' ), __( 'Accounting', 'taxocommerce-accounting' ), 'manage_woocommerce', 'taxocommerce-accounting', 'tca_admin' );
    } else {
        add_menu_page( __( 'Accounting', 'taxocommerce-accounting' ), __( 'Accounting', 'taxocommerce-accounting' ), 'manage_woocommerce', 'taxocommerce-accounting', 'tca_admin', 'dashicons-calculator', 56 );
    }
}
add_action( 'admin_menu', 'tca_menu', 70 );
/**
 * Enqueue visual navigation styles only on the Accounting administration page.
 *
 * @param string $hook_suffix Current WordPress admin hook.
 * @return void
 */
function tca_enqueue_admin_styles( $hook_suffix ) {
    $suffix = '_page_taxocommerce-accounting';
    if ( $suffix !== substr( (string) $hook_suffix, -strlen( $suffix ) ) ) {
        return;
    }
    wp_enqueue_style(
        'taxocommerce-accounting-admin',
        plugin_dir_url( __FILE__ ) . 'assets/admin.css',
        array(),
        TCA_VERSION
    );
    wp_enqueue_script(
        'taxocommerce-accounting-purchase-preview',
        plugin_dir_url( __FILE__ ) . 'assets/purchase-preview.js',
        array(),
        TCA_VERSION,
        true
    );
}
add_action( 'admin_enqueue_scripts', 'tca_enqueue_admin_styles' );

add_action( 'taxocommerce_core_register_modules', static function ( $core ) {
    if ( is_object( $core ) && method_exists( $core, 'register_module' ) ) {
        $core->register_module( 'accounting', array(
            'name' => 'TaxoCommerce Accounting', 'version' => TCA_VERSION,
            'status' => 'active', 'description' => 'Fiscal records and bookkeeping exports.',
            'admin_url' => tca_admin_url(),
        ) );
    }
} );
add_filter( 'taxocommerce_core_family_extensions', static function ( $extensions ) {
    $extensions['accounting'] = array(
        'id' => 'accounting', 'name' => 'TaxoCommerce Accounting',
        'plugin_file' => 'taxocommerce-accounting/taxocommerce-accounting.php',
        'org_slug' => 'taxocommerce-accounting', 'search_term' => 'TaxoCommerce Accounting',
        'wordpress_org' => false, 'admin_url' => tca_admin_url(),
        'description' => 'Fiscal records and bookkeeping exports.',
    );
    return $extensions;
} );

/** Database writes are always scoped to the plugin's own table. */
function tca_insert( $data ) {
    global $wpdb;
    $data = wp_parse_args( $data, array(
        'source' => 'manual', 'source_id' => 0, 'kind' => 'expense',
        'expense_type' => 'current', 'service_date' => null, 'useful_life_years' => 0,
        'fiscal_date' => current_time( 'Y-m-d' ), 'document_no' => '',
        'party' => '', 'tax_id' => '', 'concept' => '',
        'amount_base' => 0, 'amount_tax' => 0, 'amount_total' => 0,
        'deductible_pct' => 0, 'currency' => 'EUR', 'treatment' => 'review',
        'status' => 'draft', 'notes' => '',
        'created_at' => current_time( 'mysql' ), 'updated_at' => current_time( 'mysql' ),
    ) );
    // Manual entries must have distinct source identities; unlike Woo orders they
    // have no external document ID. Never share the UNIQUE (source,source_id) key.
    if ( 'manual' === $data['source'] && ! absint( $data['source_id'] ) ) {
        $data['source_id'] = absint( hexdec( substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 ) ) );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Write to the plugin's own ledger table.
    $saved = $wpdb->insert( tca_table(), $data );
    return $saved ? (int) $wpdb->insert_id : 0;
}
function tca_find_source( $source, $source_id ) {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read latest ledger state; subsequent writes depend on it.
    return $wpdb->get_row( $wpdb->prepare(
        'SELECT * FROM %i WHERE source = %s AND source_id = %d LIMIT 1',
        tca_table(), $source, absint( $source_id )
    ) );
}
function tca_valid_date( $date ) {
    $date = (string) $date;
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) return false;
    $parts = explode( '-', $date );
    return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] );
}
function tca_decimal( $value ) {
    if ( ! is_scalar( $value ) ) return null;
    $value = trim( (string) $value );
    if ( ! preg_match( '/^-?\d{1,13}(?:\.\d{1,2})?$/', $value ) ) return null;
    return round( (float) $value, 2 );
}

/**
 * Build an unapproved sale from WooCommerce and, when installed, the immutable
 * issued-invoice snapshot. No inferred rate or price adjustments.
 */
function tca_sale_entry_from_order( $order, $settings ) {
    $date = $order->get_date_created();
    $currency = (string) $order->get_currency();
    $tax = round( (float) $order->get_total_tax(), 2 );
    $total = round( (float) $order->get_total(), 2 );
    $country = (string) $order->get_billing_country();
    $tax_id = '';
    $regime = (string) $order->get_meta( '_seo_facturas_tax_regime' );
    $vat_validated = (string) $order->get_meta( '_seo_facturas_vat_validated' );
    $operation = TCA_Advisor_Pack::sale_operation( $country, (string) $order->get_billing_postcode(), $regime, $vat_validated );
    $treatment = $currency === $settings['currency'] && $country === $settings['country'] ? 'domestic' : 'review';
    $treatment = TCA_Advisor_Pack::ledger_treatment( $operation, $treatment );
    if ( 'EU_B2B' === $operation ) {
        $tax_id = (string) $order->get_meta( '_billing_vat' );
    }
    // If the merchant issued an immutable invoice, its stored fiscal totals
    // are authoritative for a new draft. Never silently change old records.
    $invoice = TCA_Issued_Invoice::amounts_for_order( $order->get_id() );
    // A properly identified rectification may change the final invoice total
    // without changing the historical WooCommerce order and its old payment.
    $rectified = is_array( $invoice ) && isset( $invoice['rectification_original_total'] );
    $invoice_mismatch = is_array( $invoice ) && (
        abs( (float) ( $rectified ? $invoice['rectification_original_total'] : $invoice['amount_total'] ) - $total ) > 0.02 ||
        ( ! $rectified && abs( (float) $invoice['amount_tax'] - $tax ) > 0.02 ) ||
        $invoice['currency'] !== $currency
    );
    $sale_base = $invoice ? $invoice['amount_base'] : round( $total - $tax, 2 );
    $sale_tax = $invoice ? $invoice['amount_tax'] : $tax;
    $sale_total = $invoice ? $invoice['amount_total'] : $total;
    if ( $invoice_mismatch ) {
        $treatment = 'review';
    }
    $sales_note = $invoice_mismatch
        ? __( 'Issued invoice totals differ from the WooCommerce order. Review the original invoice and order before approving this draft.', 'taxocommerce-accounting' )
        : __( 'Unverified order: reconcile the issued invoice, taxes and possible refunds before approval.', 'taxocommerce-accounting' );

    return array(

        'source' => 'woocommerce', 'source_id' => $order->get_id(),
        'kind' => 'sale', 'fiscal_date' => $date->date( 'Y-m-d' ),
        'document_no' => $invoice ? $invoice['document_no'] : TCA_Issued_Invoice::for_order( $order->get_id() ),
        'party' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
        'tax_id' => $tax_id, 'concept' => sprintf( 'WooCommerce #%d', $order->get_id() ),
        'amount_base' => $sale_base,
        'amount_tax' => $sale_tax, 'amount_total' => $sale_total,
        'deductible_pct' => 0, 'currency' => $currency,
        'treatment' => $treatment, 'status' => 'draft',
        'notes' => $sales_note . ' operation:' . $operation,

    );
}

/**
 * Receive an optional invoice-issued event via a standard WordPress action.
 * Never modify validated entries or any order, invoice, or customer.
 */
function tca_on_billing_invoice_issued( $order_id, $document ) {
    if ( ! is_object( $document ) || 'issued' !== (string) ( $document->status ?? '' ) ||
        'invoice' !== (string) ( $document->document_type ?? '' ) ||
        absint( $order_id ) !== absint( $document->order_id ?? 0 ) ||
        ! function_exists( 'wc_get_order' ) ) {
        return;
    }
    $order = wc_get_order( absint( $order_id ) );
    if ( ! $order instanceof WC_Order || ! $order->is_paid() ) {
        return;
    }
    $date = $order->get_date_created();
    $settings = tca_settings();
    if ( ! $date || $date->date( 'Y-m-d' ) < $settings['start_date'] ||
        ! TCA_Issued_Invoice::amounts_for_order( $order_id ) ) {
        return;
    }
    $data = tca_sale_entry_from_order( $order, $settings );
    $existing = tca_find_source( 'woocommerce', $order_id );
    if ( ! $existing ) {
        tca_insert( $data );
        return;
    }

    // Reconcile only pristine, unapproved imported drafts. A corrected draft,
    // approved record or historical entry remains untouched.
    $untouched = 'draft' === (string) $existing->status &&
        (string) $existing->created_at === (string) $existing->updated_at &&
        0 === strpos( (string) $existing->notes, 'Unverified order:' );
    if ( ! $untouched ) {
        return;
    }
    global $wpdb;
    $updated = array_intersect_key( $data, array_flip( array(
        'document_no', 'amount_base', 'amount_tax', 'amount_total', 'treatment', 'notes',
    ) ) );
    $updated['updated_at'] = current_time( 'mysql' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reconcile only our own unchanged draft ledger row.
    $wpdb->update( tca_table(), $updated, array(
        'id' => absint( $existing->id ),
        'status' => 'draft',
        'updated_at' => $existing->updated_at,
    ) );
}
add_action( 'taxocommerce_billing_invoice_issued', 'tca_on_billing_invoice_issued', 10, 2 );

/**
 * Optionally reconcile an immutable rectifying invoice issued by any billing
 * module implementing the documented WordPress filter. No compulsory link to
 * Billing, no WooCommerce edits and no new bank/cash movement.
 *
 * An unchanged original accounting entry is moved back to draft with the
 * rectified figures. A manually modified or overpaid entry is NEVER replaced.
 * Earlier receipt links keep their same entry ID and monetary amounts.
 */
function tca_on_billing_rectification_issued( $order_id, $document ) {
    global $wpdb;
    if ( ! is_object( $document ) || 'issued' !== (string) ( $document->status ?? '' ) ||
        absint( $order_id ) !== absint( $document->order_id ?? 0 ) ||
        empty( $document->document_number ) || empty( $document->snapshot ) ) {
        return;
    }
    $snapshot = json_decode( (string) $document->snapshot, true );
    $rect = is_array( $snapshot ) ? (array) ( $snapshot['rectification'] ?? array() ) : array();
    if ( 'substitution' !== (string) ( $rect['method'] ?? '' ) ||
        ! isset( $rect['old_base'], $rect['old_tax'], $rect['old_total'], $rect['original_number'] ) ||
        ! is_numeric( $rect['old_base'] ) || ! is_numeric( $rect['old_tax'] ) ||
        ! is_numeric( $rect['old_total'] ) ||
        abs( (float) $rect['old_base'] + (float) $rect['old_tax'] - (float) $rect['old_total'] ) > 0.02 ) {
        return;
    }
    $invoice = TCA_Issued_Invoice::amounts_for_order( $order_id );
    if ( ! $invoice || ! isset( $invoice['rectification_original_total'] ) ||
        (string) $invoice['document_no'] !== (string) $document->document_number ||
        abs( (float) $invoice['rectification_original_total'] - (float) $rect['old_total'] ) > 0.02 ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own accounting entry must be locked together with its settlements.
    $wpdb->query( 'START TRANSACTION' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prevent concurrent fiscal or settlement modifications.
    $entry = $wpdb->get_row( $wpdb->prepare(
        'SELECT * FROM %i WHERE source = %s AND source_id = %d FOR UPDATE',
        tca_table(), 'woocommerce', absint( $order_id )
    ) );
    $matches_original = $entry &&
        abs( (float) $entry->amount_base - (float) $rect['old_base'] ) <= 0.02 &&
        abs( (float) $entry->amount_tax - (float) $rect['old_tax'] ) <= 0.02 &&
        abs( (float) $entry->amount_total - (float) $rect['old_total'] ) <= 0.02;
    // A manually corrected draft can already match the newly issued RECT.
    // In that case only its document reference and audit note need reconciling.
    // Never trust edited figures that differ from both original and RECT.
    $matches_corrected_draft = $entry && 'draft' === (string) $entry->status &&
        abs( (float) $entry->amount_base - (float) $invoice['amount_base'] ) <= 0.02 &&
        abs( (float) $entry->amount_tax - (float) $invoice['amount_tax'] ) <= 0.02 &&
        abs( (float) $entry->amount_total - (float) $invoice['amount_total'] ) <= 0.02;
    if ( ! $entry || 'sale' !== (string) $entry->kind ||
        ! in_array( (string) $entry->status, array( 'draft', 'validated' ), true ) ||
        (string) $entry->document_no !== (string) $rect['original_number'] ||
        (string) $entry->currency !== (string) $invoice['currency'] ||
        ( ! $matches_original && ! $matches_corrected_draft ) ||
        TCA_Settlements::sum( (int) $entry->id ) > (float) $invoice['amount_total'] + 0.001 ) {
        // Existing manual corrections or overpayments require human review.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- No changes committed on mismatch.
        $wpdb->query( 'ROLLBACK' );
        return;
    }
    $note = sprintf(
        /* translators: %s: issued rectifying invoice number. */
        __( 'Totals updated from rectifying invoice %s; review the VAT classification and approve the draft again.', 'taxocommerce-accounting' ),
        (string) $document->document_number
    );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Single source of fiscal figures, previous receipts unaffected.
    $ok = $wpdb->update( tca_table(), array(
        'document_no' => (string) $invoice['document_no'],
        'amount_base' => (float) $invoice['amount_base'],
        'amount_tax' => (float) $invoice['amount_tax'],
        'amount_total' => (float) $invoice['amount_total'],
        'status' => 'draft',
        'notes' => substr( trim( (string) $entry->notes . "\n" . $note ), 0, 5000 ),
        'updated_at' => current_time( 'mysql' ),
    ), array( 'id' => (int) $entry->id, 'updated_at' => (string) $entry->updated_at ),
        array( '%s', '%f', '%f', '%f', '%s', '%s', '%s' ), array( '%d', '%s' ) );
    if ( 1 === $ok ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic fiscal reconciliation.
        $wpdb->query( 'COMMIT' );
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reject partial accounting reconciliation.
        $wpdb->query( 'ROLLBACK' );
    }
}
add_action( 'taxocommerce_billing_rectification_issued', 'tca_on_billing_rectification_issued', 10, 2 );

/**
 * Link a Billing return rectification to the existing WooCommerce refund draft.
 * The imported refund remains a single accounting entry; no second refund or
 * Treasury movement is created. The operator validates it and settles cash out.
 */
function tca_on_billing_refund_rectification_issued( $order_id, $document ) {
    global $wpdb;
    if ( ! is_object( $document ) || 'issued' !== (string) ( $document->status ?? '' ) ||
        absint( $order_id ) !== absint( $document->order_id ?? 0 ) ||
        empty( $document->document_number ) || empty( $document->snapshot ) ) {
        return;
    }
    $snapshot = json_decode( (string) $document->snapshot, true );
    $rect = is_array( $snapshot ) ? (array) ( $snapshot['rectification'] ?? array() ) : array();
    $totals = is_array( $snapshot ) ? (array) ( $snapshot['totals'] ?? array() ) : array();
    $refund_id = absint( $rect['refund_id'] ?? 0 );
    if ( 'refund' !== (string) ( $rect['method'] ?? '' ) || ! $refund_id ||
        ! isset( $totals['base_total'], $totals['total_tax'], $totals['total'] ) ||
        ! is_numeric( $totals['base_total'] ) || ! is_numeric( $totals['total_tax'] ) ||
        ! is_numeric( $totals['total'] ) || (float) $totals['total'] >= 0 ||
        abs( (float) $totals['base_total'] + (float) $totals['total_tax'] - (float) $totals['total'] ) > 0.02 ) {
        return;
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock the pre-existing WooCommerce refund draft.
    $wpdb->query( 'START TRANSACTION' );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Resolve exactly the refund imported by its immutable WooCommerce refund ID.
    $entry = $wpdb->get_row( $wpdb->prepare(
        'SELECT * FROM %i WHERE source = %s AND source_id = %d FOR UPDATE',
        tca_table(), 'wc_refund', $refund_id
    ) );
    $matches = $entry && 'refund' === (string) $entry->kind &&
        abs( (float) $entry->amount_base - (float) $totals['base_total'] ) <= 0.02 &&
        abs( (float) $entry->amount_tax - (float) $totals['total_tax'] ) <= 0.02 &&
        abs( (float) $entry->amount_total - (float) $totals['total'] ) <= 0.02 &&
        ( '' === (string) $entry->document_no || (string) $entry->document_no === (string) $document->document_number );
    if ( ! $matches || 'draft' !== (string) $entry->status ) {
        // Keep validated or manually changed accounting entries untouched.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- No changes on mismatch.
        $wpdb->query( 'ROLLBACK' );
        return;
    }
    $note = sprintf(
        /* translators: 1: rectifying invoice number, 2: original order ID. */
        __( 'Linked to customer-return rectifying invoice %1$s for WooCommerce order #%2$d. Review the refund and record the actual cash/bank refund separately in Treasury.', 'taxocommerce-accounting' ),
        (string) $document->document_number,
        absint( $order_id )
    );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Link the existing refund row only; no movement is posted.
    $updated = $wpdb->update( tca_table(), array(
        'document_no' => (string) $document->document_number,
        'notes' => substr( trim( (string) $entry->notes . "\n" . $note ), 0, 5000 ),
        'updated_at' => current_time( 'mysql' ),
    ), array( 'id' => (int) $entry->id, 'status' => 'draft', 'updated_at' => (string) $entry->updated_at ),
        array( '%s', '%s', '%s' ), array( '%d', '%s', '%s' ) );
    if ( 1 === $updated ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit the fiscal-document reference only.
        $wpdb->query( 'COMMIT' );
    } else {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back if the ledger changed concurrently.
        $wpdb->query( 'ROLLBACK' );
    }
}
add_action( 'taxocommerce_billing_refund_rectification_issued', 'tca_on_billing_refund_rectification_issued', 10, 2 );



/**
 * Register the issued total-cancellation credit note as a separate negative
 * fiscal draft. The original sale remains untouched; no settlement is posted.
 */
function tca_on_billing_cancellation_rectification_issued( $order_id, $document ) {
    if ( ! is_object( $document ) || 'issued' !== (string) ( $document->status ?? '' ) ||
        absint( $order_id ) !== absint( $document->order_id ?? 0 ) ||
        empty( $document->id ) || empty( $document->document_number ) || empty( $document->snapshot ) ) {
        return;
    }
    $snapshot = json_decode( (string) $document->snapshot, true );
    $rect = is_array( $snapshot ) ? (array) ( $snapshot['rectification'] ?? array() ) : array();
    $totals = is_array( $snapshot ) ? (array) ( $snapshot['totals'] ?? array() ) : array();
    if ( 'cancellation' !== (string) ( $rect['method'] ?? '' ) ||
        empty( $rect['original_number'] ) ||
        ! isset( $totals['base_total'], $totals['total_tax'], $totals['total'] ) ||
        ! is_numeric( $totals['base_total'] ) || ! is_numeric( $totals['total_tax'] ) || ! is_numeric( $totals['total'] ) ||
        (float) $totals['base_total'] >= 0 || (float) $totals['total_tax'] > 0 || (float) $totals['total'] >= 0 ||
        abs( (float) $totals['base_total'] + (float) $totals['total_tax'] - (float) $totals['total'] ) > 0.02 ) {
        return;
    }
    // Idempotent identity for the Billing cancellation document.
    if ( tca_find_source( 'billing_void', absint( $document->id ) ) ) {
        return;
    }
    $original = tca_find_source( 'woocommerce', absint( $order_id ) );
    if ( ! $original || 'sale' !== (string) $original->kind ||
        ! in_array( (string) $original->status, array( 'draft', 'validated' ), true ) ||
        (string) $original->document_no !== (string) $rect['original_number'] ||
        abs( (float) $original->amount_base - abs( (float) $totals['base_total'] ) ) > 0.02 ||
        abs( (float) $original->amount_tax - abs( (float) $totals['total_tax'] ) ) > 0.02 ||
        abs( (float) $original->amount_total - abs( (float) $totals['total'] ) ) > 0.02 ||
        TCA_Settlements::sum( (int) $original->id ) > 0.001 ) {
        return;
    }
    // A previously validated, unpaid sale must leave fiscal totals while
    // the cancellation credit note is awaiting review. Reopen it with audit.
    if ( 'validated' === (string) $original->status ) {
        if ( ! class_exists( 'TCA_Corrections' ) || ! TCA_Corrections::save(
            $original,
            array(
                'status' => 'draft',
                'notes' => substr( trim( (string) $original->notes . "\n" . sprintf(
                    'Reopened for total cancellation rectification %1$s; validate together with the negative document.',
                    (string) $document->document_number
                ) ), 0, 5000 ),
                'updated_at' => current_time( 'mysql' ),
            ),
            sprintf( 'Reopened after issuing total cancellation rectification %s.', (string) $document->document_number )
        ) ) {
            return;
        }
        $original = tca_find_source( 'woocommerce', absint( $order_id ) );
        if ( ! $original || 'draft' !== (string) $original->status ) {
            return;
        }
    }
    $date = substr( (string) $document->issued_at, 0, 10 );
    if ( ! tca_valid_date( $date ) ) {
        $date = current_time( 'Y-m-d' );
    }
    tca_insert( array(
        'source' => 'billing_void', 'source_id' => absint( $document->id ),
        'kind' => 'refund', 'fiscal_date' => $date,
        'document_no' => (string) $document->document_number,
        'party' => (string) $original->party, 'tax_id' => (string) $original->tax_id,
        'concept' => sprintf( 'Anulación total de %s / pedido WooCommerce #%d', (string) $rect['original_number'], absint( $order_id ) ),
        'amount_base' => (float) $totals['base_total'],
        'amount_tax' => (float) $totals['total_tax'],
        'amount_total' => (float) $totals['total'],
        'deductible_pct' => 0, 'currency' => (string) $original->currency,
        'treatment' => (string) $original->treatment, 'status' => 'draft',
        'notes' => sprintf( 'Rectificativa negativa %1$s vinculada a factura original %2$s y pedido #%3$d. Revisar y validar junto con la venta original para compensación neta cero. No existe cobro ni movimiento de tesorería.', (string) $document->document_number, (string) $rect['original_number'], absint( $order_id ) ),
    ) );
}
add_action( 'taxocommerce_billing_cancellation_rectification_issued', 'tca_on_billing_cancellation_rectification_issued', 10, 2 );

/**
 * Synchronise a bounded page of paid orders. All new records are DRAFT.
 * Never change orders, invoices, previously validated entries or reimbursements.
 */
function tca_sync_sales( $page = 1 ) {
    if ( ! function_exists( 'wc_get_orders' ) ) return new WP_Error( 'tca_wc_missing', __( 'WooCommerce is unavailable.', 'taxocommerce-accounting' ) );
    $settings = tca_settings();
    $paid_statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
    // Fully refunded orders are no longer in WooCommerce's paid statuses.
    // Include them so the original sale and each refund are both imported.
    $statuses = array_values( array_unique( array_merge( $paid_statuses, array( 'refunded' ) ) ) );
    $query = array(
        'type' => 'shop_order', 'limit' => 25, 'page' => max( 1, absint( $page ) ),
        'paginate' => true, 'orderby' => 'date', 'order' => 'ASC',
        'status' => $statuses, 'date_created' => '>=' . strtotime( $settings['start_date'] . ' 00:00:00' ),
    );
    $result = wc_get_orders( $query );
    if ( ! is_object( $result ) || ! isset( $result->orders ) ) return new WP_Error( 'tca_wc_query', __( 'Cannot read orders.', 'taxocommerce-accounting' ) );
    $created = 0;
    $skipped = 0;
    foreach ( $result->orders as $order ) {
        if ( ! $order instanceof WC_Order ) continue;
        $date = $order->get_date_created();
        if ( ! $date || $date->date( 'Y-m-d' ) < $settings['start_date'] ) continue;
        $already_imported = tca_find_source( 'woocommerce', $order->get_id() );
        if ( $already_imported ) {
            ++$skipped;
        } elseif ( tca_insert( tca_sale_entry_from_order( $order, $settings ) ) ) {
            ++$created;
        }
        // An actual WooCommerce payment date, an issued invoice and an explicit
        // bank choice are required before money is posted. Retry is idempotent.
        $entry = tca_find_source( 'woocommerce', $order->get_id() );
        if ( $entry ) {
            TCA_Settlements::maybe_auto_receipt( $order, $entry, $settings );
        }
        // A refund may be issued after the original sale was imported.
        // Never skip refund discovery simply because the order already exists.
        foreach ( $order->get_refunds() as $refund ) {
            if ( ! $refund instanceof WC_Order_Refund ) continue;
            $refund_entry = tca_find_source( 'wc_refund', $refund->get_id() );
            if ( ! $refund_entry ) {
                $refund_date = $refund->get_date_created();
                $amount = round( abs( (float) $refund->get_amount() ), 2 );
                // WooCommerce refunds may lack a tax split: always require manual review.
                $ref_tax = round( abs( (float) $refund->get_total_tax() ), 2 );
                if ( $amount > 0 ) {
                    tca_insert( array(
                        'source' => 'wc_refund', 'source_id' => $refund->get_id(),
                        'kind' => 'refund', 'fiscal_date' => $refund_date ? $refund_date->date( 'Y-m-d' ) : $date->date( 'Y-m-d' ),
                        'party' => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
                        'concept' => sprintf( 'Refund #%d / order #%d', $refund->get_id(), $order->get_id() ),
                        'amount_base' => -round( $amount - $ref_tax, 2 ),
                        'amount_tax' => -$ref_tax, 'amount_total' => -$amount,
                        'currency' => $currency, 'treatment' => 'review', 'status' => 'draft',
                        'notes' => __( 'Refund requires credit-note and VAT verification.', 'taxocommerce-accounting' ),
                    ) );
                    $refund_entry = tca_find_source( 'wc_refund', $refund->get_id() );
                }
            }
            // Billing may have issued the credit note before this refund was
            // imported. Link it now, but keep the entry in draft for review.
            if ( $refund_entry && class_exists( 'SEO_Facturas_Refunds', false ) ) {
                $credit_note = SEO_Facturas_Refunds::for_refund( $refund->get_id() );
                if ( $credit_note ) {
                    tca_on_billing_refund_rectification_issued( $order->get_id(), $credit_note );
                }
            }
        }
    }
    return array( 'created' => $created, 'skipped' => $skipped, 'page' => absint( $page ), 'pages' => absint( $result->max_num_pages ) );
}
/**
 * Optional low-load background import into this plugin's own draft ledger.
 * It never changes orders, invoices, or validated accounting entries.
 */
function tca_schedule_sales_sync() {
    $enabled = ! empty( tca_settings()['auto_sync_sales'] );
    $next = wp_next_scheduled( 'tca_sales_auto_sync' );
    if ( $enabled && ! $next ) {
        wp_schedule_event( time() + 300, 'hourly', 'tca_sales_auto_sync' );
    } elseif ( ! $enabled && $next ) {
        wp_clear_scheduled_hook( 'tca_sales_auto_sync' );
    }
}
add_action( 'init', 'tca_schedule_sales_sync' );

function tca_background_sales_sync() {
    if ( empty( tca_settings()['auto_sync_sales'] ) ) {
        return;
    }
    $state = (array) get_option( 'tca_sales_sync_state', array() );
    $page = max( 1, absint( isset( $state['next_page'] ) ? $state['next_page'] : 1 ) );
    $created = 0;
    $scanned = 0;
    $total_pages = 0;
    for ( $batch = 0; $batch < 3; $batch++ ) {
        $result = tca_sync_sales( $page );
        if ( is_wp_error( $result ) ) {
            $state['last_error'] = $result->get_error_message();
            $state['last_checked'] = current_time( 'mysql' );
            $state['next_page'] = $page;
            update_option( 'tca_sales_sync_state', $state, false );
            return;
        }
        $created += (int) $result['created'];
        $scanned += (int) $result['created'] + (int) $result['skipped'];
        $total_pages = (int) $result['pages'];
        if ( $page >= $total_pages ) {
            $page = 1;
            $state['last_full_cycle'] = current_time( 'mysql' );
            break;
        }
        ++$page;
    }
    $state['last_checked'] = current_time( 'mysql' );
    $state['last_error'] = '';
    $state['next_page'] = $page;
    $state['last_created'] = $created;
    $state['last_scanned'] = $scanned;
    $state['total_pages'] = $total_pages;
    update_option( 'tca_sales_sync_state', $state, false );
}
add_action( 'tca_sales_auto_sync', 'tca_background_sales_sync' );
register_deactivation_hook( __FILE__, static function () {
    wp_clear_scheduled_hook( 'tca_sales_auto_sync' );
} );

function tca_input( $key ) {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Caller verifies the nonce before invoking this accessor.
    return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
}
/**
 * Imported ordinary domestic sales with positive value and no VAT require
 * explicit fiscal review. Zero VAT may be legal for other treatments.
 *
 * @param object $entry Ledger row.
 * @return bool
 */
/**
 * Compare the current ledger amounts with an immutable issued invoice.
 * Existing entries are never overwritten by this read-only check.
 *
 * @param object $entry Accounting ledger entry.
 * @return bool Whether a verified invoice disagrees with its ledger entry.
 */
function tca_sale_invoice_mismatch( $entry ) {
    if ( 'woocommerce' !== $entry->source || 'sale' !== $entry->kind ) {
        return false;
    }
    $invoice = TCA_Issued_Invoice::amounts_for_order( $entry->source_id );
    if ( ! $invoice ) {
        return false;
    }
    return abs( (float) $entry->amount_base - $invoice['amount_base'] ) > 0.02 ||
        abs( (float) $entry->amount_tax - $invoice['amount_tax'] ) > 0.02 ||
        abs( (float) $entry->amount_total - $invoice['amount_total'] ) > 0.02 ||
        (string) $entry->currency !== $invoice['currency'];
}

function tca_needs_zero_vat_confirmation( $entry ) {
    return 'woocommerce' === $entry->source
        && 'sale' === $entry->kind
        && (float) $entry->amount_base > 0.0
        && abs( (float) $entry->amount_tax ) < 0.005;
}

function tca_redirect( $tab, $message, $args = array() ) {
    wp_safe_redirect( tca_admin_url( $tab, array_merge( $args, array( 'notice' => $message ) ) ) );
    exit;
}
function tca_handle() {
    if ( ! tca_capable() ) wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-accounting' ) );
    check_admin_referer( 'tca_action' );
    $operation = sanitize_key( tca_input( 'operation' ) );
    if ( 'settings' === $operation ) {
        $date = tca_input( 'start_date' );
        if ( ! tca_valid_date( $date ) ) tca_redirect( 'settings', 'invalid' );
        $old = tca_settings();
        $old['start_date'] = $date;
        $old['auto_sync_sales'] = '1' === tca_input( 'auto_sync_sales' ) ? 1 : 0;
        $account_id = absint( tca_input( 'auto_receipts_account_id' ) );
        $allowed = 0;
        foreach ( TCA_Settlements::accounts() as $account ) {
            if ( (int) $account->id === $account_id && 'bank' === $account->kind ) {
                $allowed = $account_id;
                break;
            }
        }
        $old['auto_receipts_account_id'] = $allowed;
        $paid_since = tca_input( 'auto_receipts_since' );
        $old['auto_receipts_since'] = tca_valid_date( $paid_since ) ? $paid_since : current_time( 'Y-m-d' );
        $territory = sanitize_key( tca_input( 'territory' ) );
        $old['territory'] = isset( TCA_Advisor_Pack::profiles()[ $territory ] ) ? $territory : 'aeat';
        $old['manager_enabled'] = '1' === tca_input( 'manager_enabled' ) ? 1 : 0;
        $email = sanitize_email( tca_input( 'manager_email' ) );
        $old['manager_email'] = is_email( $email ) ? $email : '';
        $day = absint( tca_input( 'manager_send_day' ) );
        $old['manager_send_day'] = ( $day >= 1 && $day <= 28 ) ? $day : 1;
        if ( $old['manager_enabled'] && '' === $old['manager_email'] ) {
            $old['manager_enabled'] = 0;
        }
        update_option( TCA_OPTION, $old, false );
        tca_redirect( 'settings', 'saved' );
    }
    if ( 'sync' === $operation ) {
        $page = max( 1, absint( tca_input( 'sync_page' ) ) );
        $res = tca_sync_sales( $page );
        if ( is_wp_error( $res ) ) tca_redirect( 'sales', 'error' );
        tca_redirect( 'sales', 'synced', array( 'sync_page' => $page, 'sync_pages' => $res['pages'] ) );
    }
    if ( 'save' === $operation ) {
        $kind = sanitize_key( tca_input( 'kind' ) );
        if ( ! in_array( $kind, array( 'purchase', 'expense', 'asset', 'intra' ), true ) ) tca_redirect( 'received', 'invalid' );
        $date = tca_input( 'fiscal_date' );
        $base = tca_decimal( tca_input( 'amount_base' ) );
        $tax = tca_decimal( tca_input( 'amount_tax' ) );
        $pct = tca_decimal( tca_input( 'deductible_pct' ) );
        if ( ! tca_valid_date( $date ) || ! TCA_Document_Amounts::valid( $kind, $base, $tax ) || null === $pct || $pct < 0 || $pct > 100 ) tca_redirect( 'received', 'invalid' );
        $expense_type = 'asset' === $kind ? 'fixed_asset' : 'current';
        $service_date = 'fixed_asset' === $expense_type ? tca_input( 'service_date' ) : '';
        $years = 'fixed_asset' === $expense_type ? tca_input( 'useful_life_years' ) : '0';
        if ( 'asset' === $kind && ! TCA_Depreciation::valid( $expense_type, $service_date, $years, $date ) ) {
            tca_redirect( 'assets', 'invalid' );
        }
        $document = tca_input( 'document_no' );
        $party = tca_input( 'party' );
        if ( '' === $document || '' === $party ) tca_redirect( 'received', 'invalid' );
        $entry = array(
            'kind' => $kind, 'fiscal_date' => $date, 'document_no' => $document,
            'expense_type' => $expense_type,
            'service_date' => 'fixed_asset' === $expense_type ? $service_date : null,
            'useful_life_years' => 'fixed_asset' === $expense_type ? (int) $years : 0,
            'party' => $party, 'tax_id' => tca_input( 'tax_id' ),
            'concept' => sanitize_textarea_field( tca_input( 'concept' ) ),
            'amount_base' => $base, 'amount_tax' => $tax,
            'amount_total' => round( $base + $tax, 2 ),
            'deductible_pct' => $pct,
            'currency' => tca_settings()['currency'], 'treatment' => sanitize_key( tca_input( 'treatment' ) ),
            'notes' => sanitize_textarea_field( tca_input( 'notes' ) ),
        );
        if ( ! in_array( $entry['treatment'], array( 'domestic', 'review', 'intra', 'exempt', 'reverse' ), true ) ) $entry['treatment'] = 'review';
        $saved_id = tca_insert( $entry );
        if ( ! $saved_id ) tca_redirect( 'received', 'error' );
        $payment = TCA_Settlements::confirmed_from_form( $saved_id );
        tca_redirect( 'asset' === $kind ? 'assets' : ( 'expense' === $kind ? 'expenses' : 'received' ), is_wp_error( $payment ) ? 'saved_payment_failed' : 'saved' );
    }
    if ( 'validate' === $operation ) {
        global $wpdb;
        $id = absint( tca_input( 'entry_id' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Ledger approval must inspect the latest stored record.
        $entry = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', tca_table(), $id ) );
        if ( ! $entry || ! in_array( (string) $entry->status, array( 'draft', 'pending' ), true ) ) tca_redirect( 'summary', 'invalid' );
        $docs = TCA_Provider_Invoices::documents_for_rows( array( $entry ) );
        $blockers = TCA_Advisor_Pack::expense_blockers( $entry, ! empty( $docs[ (int) $entry->id ] ) );
        if ( $blockers ) tca_redirect( 'expenses', 'invalid' );
        // Imported orders and refunds require the original/credit-note reference.
        $doc = tca_input( 'document_no' );
        // Prefer the immutable issued invoice linked to this exact WooCommerce order.
        // Never trust or accept a different number sent by the browser.
        if ( 'woocommerce' === $entry->source && 'sale' === $entry->kind ) {
            $issued = TCA_Issued_Invoice::for_order( $entry->source_id );
            if ( '' !== $issued ) {
                $doc = $issued;
            }
        }
        if ( in_array( $entry->source, array( 'woocommerce', 'wc_refund' ), true ) && '' === $doc ) tca_redirect( 'sales', 'invalid' );
        $treatment = sanitize_key( tca_input( 'treatment' ) );
        if ( ! in_array( $treatment, array( 'domestic', 'intra', 'reverse', 'exempt' ), true ) ) tca_redirect( 'summary', 'review' );
        if ( tca_sale_invoice_mismatch( $entry ) ) {
            tca_redirect( 'sales', 'invoice_mismatch' );
        }
        if ( 'domestic' === $treatment && tca_needs_zero_vat_confirmation( $entry ) && '1' !== tca_input( 'zero_vat_reviewed' ) ) {
            tca_redirect( 'sales', 'review_zero_vat' );
        }
        $data = array( 'status' => 'validated', 'treatment' => $treatment, 'updated_at' => current_time( 'mysql' ) );
        if ( '' !== $doc ) $data['document_no'] = $doc;
        if ( in_array( $entry->kind, array( 'purchase', 'expense', 'asset', 'intra' ), true ) ) {
            $deductible = tca_decimal( tca_input( 'deductible_pct' ) );
            if ( null === $deductible || $deductible < 0 || $deductible > 100 ) tca_redirect( 'received', 'invalid' );
            $data['deductible_pct'] = $deductible;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Immutable post-approval fiscal record, own ledger.
        $updated = $wpdb->update( tca_table(), $data, array( 'id' => $id, 'status' => (string) $entry->status ) );
        if ( 1 !== $updated ) tca_redirect( 'summary', 'error' );
        $payment = TCA_Settlements::confirmed_from_form( $id );
        tca_redirect( 'summary', is_wp_error( $payment ) ? 'validated_payment_failed' : 'validated' );
    }
    tca_redirect( 'summary', 'invalid' );
}
add_action( 'admin_post_tca_action', 'tca_handle' );

function tca_rows( $year, $limit = 400 ) {
    global $wpdb;
    $start = sprintf( '%04d-01-01', $year );
    $end = sprintf( '%04d-12-31', $year );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fiscal report reads bounded current rows.
    return (array) $wpdb->get_results( $wpdb->prepare(
        'SELECT * FROM %i WHERE fiscal_date BETWEEN %s AND %s ORDER BY fiscal_date DESC, id DESC LIMIT %d',
        tca_table(), $start, $end, absint( $limit )
    ) );
}
function tca_summary( $rows ) {
    $totals = array();
    foreach ( $rows as $entry ) {
        $month = substr( $entry->fiscal_date, 0, 7 );
        if ( ! isset( $totals[ $month ] ) ) $totals[ $month ] = array( 'sales' => 0, 'purchase' => 0, 'tax_out' => 0, 'tax_in' => 0, 'pending' => 0 );
        if ( TCA_Review_Navigation::pending( $entry ) ) {
            ++$totals[ $month ]['pending'];
        }
        if ( 'validated' !== $entry->status || 'domestic' !== $entry->treatment ) {
            continue;
        }
        if ( in_array( $entry->kind, array( 'sale', 'refund' ), true ) ) {
            $totals[ $month ]['sales'] += (float) $entry->amount_total;
            $totals[ $month ]['tax_out'] += (float) $entry->amount_tax;
        } elseif ( in_array( $entry->kind, array( 'purchase', 'expense', 'asset' ), true ) ) {
            $totals[ $month ]['purchase'] += (float) $entry->amount_total;
            $totals[ $month ]['tax_in'] += (float) $entry->amount_tax * (float) $entry->deductible_pct / 100;
        } else {
            ++$totals[ $month ]['pending'];
        }
    }
    ksort( $totals );
    return $totals;
}
function tca_csv_guard( $value ) {
    $value = (string) $value;
    if ( preg_match( '/^[=\+\-@\t\r]/', ltrim( $value ) ) ) return "'" . $value;
    return $value;
}
function tca_export() {
    if ( ! tca_capable() ) wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-accounting' ) );
    check_admin_referer( 'tca_export' );
    $year = isset( $_GET['year'] ) ? absint( $_GET['year'] ) : (int) current_time( 'Y' );
    if ( $year < 2000 || $year > 2100 ) wp_die( esc_html__( 'Invalid year.', 'taxocommerce-accounting' ) );
    $type = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
    $rows = tca_rows( $year, 20000 );
    if ( 'json' === $type ) {
        $data = array(
            'plugin' => 'taxocommerce-accounting',
            'version' => TCA_VERSION,
            'year' => $year,
            'entries' => $rows,
            'financial_summary' => TCA_Treasury::financial_overview( $year ),
            'notice' => 'Internal fiscal ledger export; not an official tax submission.',
        );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="accounting-' . $year . '.json"' );
        echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download, not HTML.
        exit;
    }
    nocache_headers();
    header( 'Content-Type: text/csv; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="accounting-' . $year . '.csv"' );
    $out = fopen( 'php://output', 'w' );
    if ( false === $out ) exit;
    $fields = array( 'id', 'source', 'source_id', 'kind', 'expense_type', 'service_date', 'useful_life_years', 'fiscal_date', 'document_no', 'party', 'tax_id', 'concept', 'amount_base', 'amount_tax', 'amount_total', 'deductible_pct', 'currency', 'treatment', 'status', 'notes' );
    fputcsv( $out, $fields );
    foreach ( $rows as $row ) {
        $values = array();
        foreach ( $fields as $field ) {
            // Preserve signed numbers for correct refunds and bookkeeping math.
            if ( in_array( $field, array( 'id', 'source_id', 'amount_base', 'amount_tax', 'amount_total', 'deductible_pct' ), true ) ) {
                $values[] = (string) $row->$field;
            } else {
                $values[] = tca_csv_guard( $row->$field );
            }
        }
        fputcsv( $out, $values );
    }
    // php://output is closed by PHP at the end of this request.
    exit;
}
add_action( 'admin_post_tca_export', 'tca_export' );

function tca_money( $value ) {
    return number_format_i18n( (float) $value, 2 ) . ' €';
}
function tca_form_open( $operation ) {
    echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
    echo '<input type="hidden" name="action" value="tca_action"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '">';
    wp_nonce_field( 'tca_action' );
}
/**
 * All dynamic UI labels use static gettext literals, so WordPress can
 * discover their translations and Plugin Check can validate their usage.
 */
function tca_label( $label ) {
    $labels = array(
        'Date' => __( 'Date', 'taxocommerce-accounting' ),
        'Document' => __( 'Document', 'taxocommerce-accounting' ),
        'Party' => __( 'Party', 'taxocommerce-accounting' ),
        'Concept' => __( 'Concept', 'taxocommerce-accounting' ),
        'Base' => __( 'Base', 'taxocommerce-accounting' ),
        'VAT' => __( 'VAT', 'taxocommerce-accounting' ),
        'Total' => __( 'Total', 'taxocommerce-accounting' ),
        'Status' => __( 'Status', 'taxocommerce-accounting' ),
        'Action' => __( 'Action', 'taxocommerce-accounting' ),
        'Invoice number' => __( 'Invoice number', 'taxocommerce-accounting' ),
        'Supplier' => __( 'Supplier', 'taxocommerce-accounting' ),
        'Tax identification' => __( 'Tax identification', 'taxocommerce-accounting' ),
        'Taxable base' => __( 'Taxable base', 'taxocommerce-accounting' ),
        'Input VAT amount' => __( 'Input VAT amount', 'taxocommerce-accounting' ),
        'Deductible VAT percentage (review first)' => __( 'Deductible VAT percentage (review first)', 'taxocommerce-accounting' ),
        'Notes / document reference' => __( 'Notes / document reference', 'taxocommerce-accounting' ),
        'Expense type' => __( 'Expense type', 'taxocommerce-accounting' ),
        'Requires review' => __( 'Requires review', 'taxocommerce-accounting' ),
        'Domestic VAT (verify)' => __( 'Domestic VAT (verify)', 'taxocommerce-accounting' ),
        'Intra-EU' => __( 'Intra-EU', 'taxocommerce-accounting' ),
        'Reverse charge' => __( 'Reverse charge', 'taxocommerce-accounting' ),
        'Exempt' => __( 'Exempt', 'taxocommerce-accounting' ),
        'Summary' => __( 'Summary', 'taxocommerce-accounting' ),
        'Sales' => __( 'Sales', 'taxocommerce-accounting' ),
        'Received invoices' => __( 'Received invoices', 'taxocommerce-accounting' ),
        'Expenses' => __( 'Expenses', 'taxocommerce-accounting' ),
        'Assets' => __( 'Assets', 'taxocommerce-accounting' ),
        'Tax returns' => __( 'Tax returns', 'taxocommerce-accounting' ),
        'Hacienda' => __( 'Hacienda', 'taxocommerce-accounting' ),
        'Treasury' => __( 'Treasury', 'taxocommerce-accounting' ),
        'Exports' => __( 'Exports', 'taxocommerce-accounting' ),
        'Settings' => __( 'Settings', 'taxocommerce-accounting' ),
        'Autocheck' => __( 'Autocheck', 'taxocommerce-accounting' ),
        'Manual' => __( 'Manual', 'taxocommerce-accounting' ),
        'Month' => __( 'Month', 'taxocommerce-accounting' ),
        'Purchases / expenses' => __( 'Purchases / expenses', 'taxocommerce-accounting' ),
        'Output VAT' => __( 'Output VAT', 'taxocommerce-accounting' ),
        'Deductible input VAT' => __( 'Deductible input VAT', 'taxocommerce-accounting' ),
        'Difference' => __( 'Difference', 'taxocommerce-accounting' ),
        'Pending review' => __( 'Pending review', 'taxocommerce-accounting' ),
        'Incidents' => __( 'Incidents', 'taxocommerce-accounting' ),
    );
    return isset( $labels[ $label ] ) ? $labels[ $label ] : (string) $label;
}
function tca_table_rows( $rows, $kind = '', $paid_by_id = array() ) {
    $documents = TCA_Provider_Invoices::documents_for_rows( $rows );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only focus; existing forms have nonces.
    $focused = isset( $_GET['focus_entry'] ) ? absint( $_GET['focus_entry'] ) : 0;
    if ( $focused ) {
        $first_row = reset( $rows );
        $focus_year = $first_row ? absint( substr( (string) $first_row->fiscal_date, 0, 4 ) ) : absint( current_time( 'Y' ) );
        echo '<p>' . esc_html__( 'Showing the selected accounting record.', 'taxocommerce-accounting' ) . ' <a href="' .
            esc_url( tca_admin_url( TCA_Corrections::tab_for( (string) ( $kind ?: 'sale' ) ), array( 'year' => $focus_year ) ) ) . '">' .
            esc_html__( 'Show all records', 'taxocommerce-accounting' ) . '</a></p>';
    }
    echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr>';
    foreach ( array( 'Date', 'Document', 'Party', 'Concept', 'Base', 'VAT', 'Total', 'Status', 'Action' ) as $label ) {
        echo '<th>' . esc_html( tca_label( $label ) ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    $count = 0;
    foreach ( $rows as $row ) {
        if ( $kind && ! ( $kind === $row->kind || ( 'asset' === $kind && 'expense' === $row->kind && 'fixed_asset' === (string) ( $row->expense_type ?? '' ) ) ) ) continue;
        if ( 'expense' === $kind && 'fixed_asset' === (string) ( $row->expense_type ?? '' ) ) continue;
        if ( $focused && $focused !== (int) $row->id ) continue;
        ++$count;
        $invoice_number = 'draft' === $row->status && 'woocommerce' === $row->source && 'sale' === $row->kind
            ? TCA_Issued_Invoice::for_order( $row->source_id ) : '';
        $shown_document = '' !== $invoice_number ? $invoice_number : $row->document_no;
        $review_state = TCA_Review_Navigation::inspect( $row );
        $paid = $paid_by_id[ (int) $row->id ] ?? 0.0;
        $traffic_status = TCA_Status_Colors::entry( $row, $paid, $review_state );
        echo '<tr class="tca-state-' . esc_attr( $traffic_status ) .
            '" id="tca-entry-' . esc_attr( (string) absint( $row->id ) ) . '"><td>' . esc_html( $row->fiscal_date ) . '</td><td>' . esc_html( $shown_document ) . '</td><td>' . esc_html( $row->party ) . '</td><td>' . esc_html( $row->concept ) . '</td>';
        if ( 'expense' === $row->kind ) {
            echo '<td>' . esc_html( tca_money( $row->amount_base ) ) . '<p class="description">' .
                esc_html( 'fixed_asset' === (string) ( $row->expense_type ?? 'current' )
                    ? __( 'Fixed asset', 'taxocommerce-accounting' ) : __( 'Current expense', 'taxocommerce-accounting' ) ) . '</p></td><td>';
        } else {
            echo '<td>' . esc_html( tca_money( $row->amount_base ) ) . '</td><td>';
        }
        echo esc_html( tca_money( $row->amount_tax ) ) . '</td><td>' . esc_html( tca_money( $row->amount_total ) ) . '</td>';
        $display_status = 'cancelled' === (string) $row->status ? __( 'Cancelled', 'taxocommerce-accounting' ) : (string) $row->status;
        echo '<td>' . esc_html( $display_status . ' / ' . $row->treatment );
        echo '<p><span class="tca-status-label tca-state-' . esc_attr( $traffic_status ) . '">' .
            esc_html( TCA_Status_Colors::label( $traffic_status ) ) . '</span></p>';
        if ( TCA_Status_Colors::payment_outstanding( $row, $paid ) &&
            ! $review_state['pending'] && ! $review_state['incident'] ) {
            echo '<p><a href="' . esc_url( tca_admin_url( 'treasury', array( 'year' => absint( substr( (string) $row->fiscal_date, 0, 4 ) ) ) ) ) . '">' .
                esc_html__( 'Payment not linked. Check Treasury before recording another payment.', 'taxocommerce-accounting' ) . '</a></p>';
        }
        if ( (float) $paid > abs( (float) $row->amount_total ) + 0.02 ) {
            echo '<p class="description">' .
                esc_html__( 'Linked payments exceed the recorded amount. Review the settlement.', 'taxocommerce-accounting' ) .
                '</p>';
        }
        if ( $review_state['error'] ) {
            echo '<p class="description" style="color:#b32d2e">' . esc_html__( 'Issued invoice and accounting totals disagree. Check the original invoice and the order; validation is blocked until reconciled.', 'taxocommerce-accounting' ) . '</p>';
        }
        if ( 'validated' === $row->status && 'domestic' === $row->treatment && tca_needs_zero_vat_confirmation( $row ) ) {
            echo '<p class="description" style="color:#b32d2e">' . esc_html__( 'Validated sale has zero VAT. Check its original invoice and applicable tax regime.', 'taxocommerce-accounting' ) . '</p>';
        }
        if ( $review_state['pending'] || $review_state['incident'] ) {
            echo '<p><a href="' . esc_url( TCA_Review_Navigation::entry_url( $row, $review_state ) ) . '">' .
                esc_html( $review_state['message'] ) . '</a></p>';
        }
        echo '</td><td>';
        if ( 'draft' === $row->status ) {
            tca_form_open( 'validate' );
            echo '<input type="hidden" name="entry_id" value="' . esc_attr( $row->id ) . '">';
            if ( '' !== $invoice_number ) {
                echo '<span><strong>' . esc_html( $invoice_number ) . '</strong> ' . esc_html__( '(automatically linked to this WooCommerce order)', 'taxocommerce-accounting' ) . '</span>';
                echo '<input type="hidden" name="document_no" value="' . esc_attr( $invoice_number ) . '">';
            } elseif ( in_array( $row->source, array( 'woocommerce', 'wc_refund' ), true ) ) {
                echo '<input name="document_no" aria-label="' . esc_attr__( 'Issued invoice number', 'taxocommerce-accounting' ) . '" placeholder="' . esc_attr__( 'Invoice number', 'taxocommerce-accounting' ) . '" required>';
            }
            echo '<label>' . esc_html__( 'VAT treatment', 'taxocommerce-accounting' ) . ' <select name="treatment" required>';
            foreach ( array( 'review' => 'Requires review', 'domestic' => 'Domestic VAT (verify)', 'intra' => 'Intra-EU', 'reverse' => 'Reverse charge', 'exempt' => 'Exempt' ) as $key => $label ) {
                echo '<option value="' . esc_attr( $key ) . '" ' . selected( $row->treatment, $key, false ) . '>' . esc_html( tca_label( $label ) ) . '</option>';
            }
            echo '</select></label>';
            if ( tca_needs_zero_vat_confirmation( $row ) ) {
                echo '<p class="description">' . esc_html__( 'WooCommerce imported this sale with zero VAT. Check its invoice and the correct fiscal treatment before approving.', 'taxocommerce-accounting' ) . '</p>';
                echo '<label><input type="checkbox" name="zero_vat_reviewed" value="1"> ' . esc_html__( 'I have checked the zero VAT amount and confirm its domestic tax treatment.', 'taxocommerce-accounting' ) . '</label>';
            }
            if ( in_array( $row->kind, array( 'purchase', 'expense', 'asset', 'intra' ), true ) ) {
                echo '<label>' . esc_html__( 'Deductible VAT percentage (review first)', 'taxocommerce-accounting' ) . ' <input type="number" min="0" max="100" step="0.01" name="deductible_pct" value="' . esc_attr( $row->deductible_pct ) . '" required></label>';
                echo '<p class="description">' . esc_html__( 'Deductible percentage of the VAT amount, NOT the invoice VAT rate. 0% means no deduction; 100% only when fully deductible.', 'taxocommerce-accounting' ) . '</p>';
            }
            TCA_Settlements::render_confirmation_fields( $row, $row->fiscal_date, $row->kind );
            submit_button( __( 'Validate', 'taxocommerce-accounting' ), 'secondary small', 'submit', false );
            echo '</form>';
        } else {
            echo esc_html( '—' );
        }
        TCA_Corrections::render_row_action( $row );
        TCA_Provider_Invoices::render_row_controls( $row, $documents );
        TCA_Settlements::render( $row, $paid );
        echo '</td></tr>';
    }
    if ( ! $count ) echo '<tr><td colspan="9">' . esc_html__( 'No entries in this section.', 'taxocommerce-accounting' ) . '</td></tr>';
    echo '</tbody></table></div>';
}
function tca_new_invoice_form( $kind ) {
    tca_form_open( 'save' );
    echo '<h3>' . esc_html__( 'Add received invoice / expense', 'taxocommerce-accounting' ) . '</h3><table class="form-table">';
    $fields = array(
        'fiscal_date' => array( 'Date', 'date', current_time( 'Y-m-d' ) ),
        'document_no' => array( 'Invoice number', 'text', '' ),
        'party' => array( 'Supplier', 'text', '' ),
        'tax_id' => array( 'Tax identification', 'text', '' ),
        'concept' => array( 'Concept', 'text', '' ),
        'amount_base' => array( 'Taxable base', 'number', '' ),
        'amount_tax' => array( 'Input VAT amount', 'number', '' ),
        'deductible_pct' => array( 'Deductible VAT percentage (review first)', 'number', '' ),
        'notes' => array( 'Notes / document reference', 'text', '' ),
    );
    echo '<input type="hidden" name="kind" value="' . esc_attr( $kind ) . '">';
    foreach ( $fields as $id => $spec ) {
        echo '<tr><th><label for="tca-' . esc_attr( $id ) . '">' . esc_html( tca_label( $spec[0] ) ) . '</label></th><td>';
        echo '<input class="regular-text" id="tca-' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" type="' . esc_attr( $spec[1] ) . '" value="' . esc_attr( $spec[2] ) . '"';
        if ( 'number' === $spec[1] ) {
            echo ' step="0.01"';
            if ( 'deductible_pct' === $id ) {
                echo ' min="0" max="100"';
            } elseif ( ! TCA_Document_Amounts::allows_credit( $kind ) ) {
                echo ' min="0"';
            }
        }
        if ( in_array( $id, array( 'fiscal_date', 'document_no', 'party', 'amount_base', 'amount_tax', 'deductible_pct' ), true ) ) echo ' required';
        echo '>';
        if ( 'amount_base' === $id && TCA_Document_Amounts::allows_credit( $kind ) ) {
            echo '<p class="description">' . esc_html__( 'Enter negative amounts for a supplier credit note. Use a positive amount when recording the actual refund.', 'taxocommerce-accounting' ) . '</p>';
        }
        if ( 'deductible_pct' === $id ) {
            echo '<p class="description">' . esc_html__( 'Enter the percentage of VAT legally deductible, NOT the VAT rate: 0% if not deductible, 100% only if fully deductible, or another applicable percentage. You must choose a value.', 'taxocommerce-accounting' ) . '</p>';
        }
        echo '</td></tr>';
    }
    if ( 'asset' === $kind ) {
        echo '<tr class="tca-asset-fields"><th><label for="tca-service-date">' . esc_html__( 'Date put into service', 'taxocommerce-accounting' ) . '</label></th><td>';
        echo '<input type="date" id="tca-service-date" name="service_date" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '"></td></tr>';
        echo '<tr class="tca-asset-fields"><th><label for="tca-useful-life">' . esc_html__( 'Useful life (years)', 'taxocommerce-accounting' ) . '</label></th><td>';
        echo '<input type="number" min="1" max="50" step="1" id="tca-useful-life" name="useful_life_years" value="5">';
        echo '<p class="description">' . esc_html__( 'Annual straight-line allocation starts when the asset is ready for use. The first and last years are prorated by days. Confirm the applicable accounting and tax rules separately.', 'taxocommerce-accounting' ) . '</p></td></tr>';
    }
    echo '<tr><th scope="row">' . esc_html__( 'Invoice amount checks', 'taxocommerce-accounting' ) . '</th><td>';
    echo '<p>' . esc_html__( 'Total of supplier invoice (base + VAT):', 'taxocommerce-accounting' ) . ' <strong id="tca-purchase-total" data-currency="' . esc_attr( tca_settings()['currency'] ) . '">—</strong></p>';
    echo '<p>' . esc_html__( 'Potential deductible VAT (VAT × deductible percentage):', 'taxocommerce-accounting' ) . ' <strong id="tca-purchase-deductible">—</strong></p>';
    echo '<p class="description">' . esc_html__( 'Compare these amounts with the supplier invoice. This preview is not a tax deduction decision.', 'taxocommerce-accounting' ) . '</p>';
    echo '</td></tr>';
    echo '<tr><th><label for="tca-treatment">' . esc_html__( 'VAT treatment', 'taxocommerce-accounting' ) . '</label></th><td><select id="tca-treatment" name="treatment">';
    foreach ( array( 'review' => 'Requires review', 'domestic' => 'Domestic VAT (verify)', 'intra' => 'Intra-EU', 'reverse' => 'Reverse charge', 'exempt' => 'Exempt' ) as $key => $label ) {
        echo '<option value="' . esc_attr( $key ) . '">' . esc_html( tca_label( $label ) ) . '</option>';
    }
    echo '</select></td></tr></table>';
    TCA_Settlements::render_confirmation_fields( null, current_time( 'Y-m-d' ), $kind );
    submit_button( __( 'Save draft', 'taxocommerce-accounting' ) );
    echo '</form>';
}
function tca_autocheck( $rows ) {
    global $wpdb;
    $settings = tca_settings();
    $tests = array(
        'woocommerce' => function_exists( 'wc_get_orders' ) ? 'pass' : 'fail',
        'schema' => get_option( 'tca_db_version' ) === TCA_DB_VERSION ? 'pass' : 'fail',
        'start_date' => tca_valid_date( $settings['start_date'] ) ? 'pass' : 'fail',
        'ledger_read' => empty( $wpdb->last_error ) ? 'pass' : 'fail',
        'entries_pending' => count( array_filter( $rows, static function ( $row ) { return 'draft' === $row->status; } ) ) ? 'fail' : 'pass',
        'treatment_review' => count( array_filter( $rows, static function ( $row ) { return 'cancelled' !== $row->status && 'review' === $row->treatment; } ) ) ? 'fail' : 'pass',
        'unverified_invoices' => count( array_filter( $rows, static function ( $row ) { return 'cancelled' !== $row->status && 'sale' === $row->kind && '' === $row->document_no; } ) ) ? 'fail' : 'pass',
    );
    $rows = array();
    $totals = array( 'pass' => 0, 'fail' => 0, 'skip' => 0 );
    foreach ( $tests as $name => $status ) {
        $rows[] = array( 'id' => $name, 'status' => $status, 'message' => $status === 'pass' ? 'OK' : 'Requires review' );
        ++$totals[ $status ];
    }
    return array( 'version' => TCA_VERSION, 'executed_at' => gmdate( 'c' ),
        'date' => current_time( 'mysql' ), 'rows' => $rows, 'totals' => $totals,
        'pass' => $totals['pass'], 'fail' => $totals['fail'] );
}
function tca_autocheck_download() {
    if ( ! tca_capable() ) wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-accounting' ) );
    check_admin_referer( 'tca_autocheck_download' );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately above.
    $year = isset( $_GET['year'] ) ? absint( $_GET['year'] ) : (int) current_time( 'Y' );
    if ( $year < 2000 || $year > 2100 ) wp_die( esc_html__( 'Invalid year.', 'taxocommerce-accounting' ) );
    $report = tca_autocheck( tca_rows( $year ) );
    nocache_headers();
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Disposition: attachment; filename="accounting-autocheck-' . $year . '.json"' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response (not HTML).
    echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
    exit;
}
add_action( 'admin_post_tca_autocheck_download', 'tca_autocheck_download' );

/**
 * Backfill issued total-cancellation rectifications from Billing.
 *
 * The issuance action handles live events; this bounded read-only scan also
 * imports documents issued before Accounting was loaded or while its listener
 * was unavailable. The ledger identity (billing_void, cancellation ID) makes
 * repeated page loads idempotent. No WooCommerce or Treasury data is changed.
 *
 * @param int $year Fiscal year currently being viewed.
 * @return int Number of issued Billing documents inspected.
 */
function tca_sync_billing_cancellation_rectifications( $year ) {
    global $wpdb;
    $year = absint( $year );
    if ( $year < 2000 || $year > 2100 ||
        ! class_exists( 'SEO_Facturas_Cancellations' ) ||
        ! method_exists( 'SEO_Facturas_Cancellations', 'table_name' ) ||
        ! function_exists( 'tca_on_billing_cancellation_rectification_issued' ) ) {
        return 0;
    }
    $table = SEO_Facturas_Cancellations::table_name();
    // Billing is optional; do not query a table that has not been installed.
    $existing_table = $wpdb->get_var( $wpdb->prepare(
        'SHOW TABLES LIKE %s',
        $wpdb->esc_like( $table )
    ) );
    if ( (string) $existing_table !== (string) $table ) {
        return 0;
    }
    $start = sprintf( '%04d-01-01 00:00:00', $year );
    $end = sprintf( '%04d-01-01 00:00:00', $year + 1 );
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only import from the optional Billing document register.
    $documents = (array) $wpdb->get_results( $wpdb->prepare(
        'SELECT * FROM %i WHERE status = %s AND issued_at >= %s AND issued_at < %s ORDER BY id ASC LIMIT %d',
        $table, 'issued', $start, $end, 500
    ) );
    foreach ( $documents as $document ) {
        tca_on_billing_cancellation_rectification_issued(
            absint( $document->order_id ?? 0 ),
            $document
        );
    }
    return count( $documents );
}

function tca_admin() {
    if ( ! tca_capable() ) wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-accounting' ) );
    $tabs = array(
        'summary' => 'Summary', 'sales' => 'Sales', 'received' => 'Received invoices',
        'expenses' => 'Expenses', 'assets' => 'Assets', 'intra' => 'Intra-EU',
        'hacienda' => 'Hacienda', 'treasury' => 'Treasury', 'exports' => 'Exports', 'settings' => 'Settings',
        'autocheck' => 'Autocheck', 'manual' => 'User manual', 'technical' => 'Technical manual',
    );
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab/year filters.
    $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'summary';
    // The former Tax returns URL remains functional after the UI consolidation.
    if ( 'models' === $tab ) $tab = 'hacienda';
    if ( ! isset( $tabs[ $tab ] ) ) $tab = 'summary';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only year selector.
    $year = isset( $_GET['year'] ) ? absint( $_GET['year'] ) : (int) current_time( 'Y' );
    if ( $year < 2000 || $year > 2100 ) $year = (int) current_time( 'Y' );
    // Reconcile issued Billing cancellation documents before reading the ledger so
    // missed issuance hooks are backfilled in Sales, Summary and fiscal reports.
    tca_sync_billing_cancellation_rectifications( $year );
    $rows = tca_rows( $year );
    $summary = tca_summary( $rows );
    $paid_by_id = TCA_Status_Colors::paid_by_entry_for_year( $year );
    $tab_statuses = TCA_Status_Colors::tabs( $rows, $paid_by_id, count( $rows ) >= 400 );
    $tab_statuses['treasury'] = TCA_Status_Colors::treasury_for_year(
        $year, $rows, $paid_by_id, count( $rows ) >= 400
    );
    echo '<div class="wrap tca-accounting-admin">';
    echo '<header class="tca-family-hero"><span class="tca-family-emblem dashicons dashicons-calculator" aria-hidden="true"></span>';
    echo '<div class="tca-family-summary"><p class="tca-family-eyebrow">TaxoCommerce</p><h1>' . esc_html__( 'TaxoCommerce Accounting', 'taxocommerce-accounting' ) . '</h1>';
    echo '<p>' . esc_html__( 'Fiscal register, VAT review, supplier invoices and export. No tax return is filed automatically.', 'taxocommerce-accounting' ) . '</p></div>';
    $history_file = plugin_dir_path( __FILE__ ) . 'CHANGELOG.md';
    echo '<div class="tca-family-history">';
    if ( is_readable( $history_file ) ) {
        $history = file_get_contents( $history_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a bundled local changelog only.
        if ( is_string( $history ) && '' !== trim( $history ) ) {
            echo '<details><summary>' . esc_html__( 'Version history and improvements', 'taxocommerce-accounting' ) . '</summary><pre>' . esc_html( $history ) . '</pre></details>';
        }
    }
    echo '</div><div class="tca-family-meta"><strong>' . esc_html__( 'Version', 'taxocommerce-accounting' ) . ' ' . esc_html( TCA_VERSION ) . '</strong>';
    echo '<span>' . esc_html__( 'Last updated', 'taxocommerce-accounting' ) . ': 2026-12-24</span></div></header>';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice key.
    $notice = isset( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
    if ( $notice ) {
        $invoice_notices = array(
            'invoice_uploaded'        => __( 'Original PDF or image securely archived with this accounting entry.', 'taxocommerce-accounting' ),
            'invoice_invalid_upload' => __( 'Select a valid original PDF, JPG, PNG or WEBP document smaller than 10 MB.', 'taxocommerce-accounting' ),
            'invoice_storage'        => __( 'Could not store the encrypted supplier invoice. No accounting data was changed.', 'taxocommerce-accounting' ),
            'tca_invoice_storage'    => __( 'Could not store the encrypted supplier invoice. No accounting data was changed.', 'taxocommerce-accounting' ),
            'tca_invoice_crypto'     => __( 'Secure invoice encryption is unavailable.', 'taxocommerce-accounting' ),
            'invoice_not_found'      => __( 'The purchase record was not found.', 'taxocommerce-accounting' ),
            'correction_saved'      => __( 'Correction saved. This entry is now a draft and must be validated again.', 'taxocommerce-accounting' ),
            'correction_invalid'    => __( 'Could not correct the entry. Check all fields and the mandatory reason.', 'taxocommerce-accounting' ),
            'correction_unchanged'  => __( 'No data changed; nothing was recorded.', 'taxocommerce-accounting' ),
            'correction_failed'     => __( 'The correction failed. The previous ledger entry was retained.', 'taxocommerce-accounting' ),
            'draft_cancelled'       => __( 'The unissued WooCommerce draft was cancelled and its audit history was saved.', 'taxocommerce-accounting' ),
            'cancel_not_allowed'    => __( 'This draft cannot be cancelled: confirm the order is cancelled, no invoice has been issued and no payment is linked.', 'taxocommerce-accounting' ),
            'cancel_failed'         => __( 'Could not cancel this draft. The original accounting record was retained.', 'taxocommerce-accounting' ),
            'review_zero_vat'      => __( 'This WooCommerce sale has zero VAT. Check its issued invoice and confirm the domestic VAT treatment before validating it.', 'taxocommerce-accounting' ),
            'invoice_mismatch'     => __( 'Accounting totals do not match the immutable issued invoice. Validation was blocked; reconcile the original document and WooCommerce order.', 'taxocommerce-accounting' ),
            'settlement_saved'     => __( 'Actual payment/receipt recorded in Treasury.', 'taxocommerce-accounting' ),
        'bulk_settlement_result' => __( 'Historical payment reconciliation processed; review the posted, skipped and error counts shown.', 'taxocommerce-accounting' ),
        'saved_payment_failed' => __( 'Invoice draft saved, but the selected payment could not be recorded. Register it from the invoice row after checking account, date and amount.', 'taxocommerce-accounting' ),
        'validated_payment_failed' => __( 'Invoice validated, but the selected payment could not be recorded. Register it from the invoice row.', 'taxocommerce-accounting' ),
        'settlement_invalid'   => __( 'Payment amount, date or account is invalid or exceeds the outstanding balance.', 'taxocommerce-accounting' ),
        'settlement_failed'    => __( 'Payment could not be recorded; no money was moved.', 'taxocommerce-accounting' ),
        'treasury_saved'       => __( 'Treasury record saved.', 'taxocommerce-accounting' ),
            'treasury_error'       => __( 'Could not save the treasury record.', 'taxocommerce-accounting' ),
            'treasury_invalid'     => __( 'Check the treasury values and dates.', 'taxocommerce-accounting' ),
            'expense_csv_done'    => __( 'Expense CSV processed. Verify the new drafts in Expenses.', 'taxocommerce-accounting' ),
            'expense_csv_upload'  => __( 'Select a valid CSV file smaller than 2 MB.', 'taxocommerce-accounting' ),
            'expense_csv_headers' => __( 'Invalid CSV headers. Download and use the exact template.', 'taxocommerce-accounting' ),
            'expense_csv_limit'   => __( 'CSV contains too many rows; maximum 500.', 'taxocommerce-accounting' ),
            'expense_csv_invalid' => __( 'CSV contains invalid expense data; nothing was imported.', 'taxocommerce-accounting' ),
            'expense_csv_empty'   => __( 'CSV contains no expense documents.', 'taxocommerce-accounting' ),
            'expense_csv_error'   => __( 'Could not save the CSV batch; please retry.', 'taxocommerce-accounting' ),
            'purchase_csv_done'    => __( 'Supplier purchase CSV processed. Check the drafts in Received invoices.', 'taxocommerce-accounting' ),
            'purchase_csv_upload'  => __( 'Select a valid supplier purchase CSV smaller than 2 MB.', 'taxocommerce-accounting' ),
            'purchase_csv_headers' => __( 'Invalid purchase CSV headers; use the downloaded template.', 'taxocommerce-accounting' ),
            'purchase_csv_limit'   => __( 'Purchase CSV contains more than 500 rows.', 'taxocommerce-accounting' ),
            'purchase_csv_invalid' => __( 'Invalid supplier purchase data; no rows imported.', 'taxocommerce-accounting' ),
            'purchase_csv_empty'   => __( 'Supplier purchase CSV contains no documents.', 'taxocommerce-accounting' ),
            'purchase_csv_error'   => __( 'Could not save the supplier purchase batch; please retry.', 'taxocommerce-accounting' ),
        );
        echo '<div class="notice notice-info"><p>' . esc_html( isset( $invoice_notices[ $notice ] ) ? $invoice_notices[ $notice ] : $notice ) . '</p></div>';
    }
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Accounting sections', 'taxocommerce-accounting' ) . '">';
    foreach ( $tabs as $key => $label ) {
        $state = $tab_statuses[ $key ] ?? 'neutral';
        echo '<a class="nav-tab ' . ( $tab === $key ? 'nav-tab-active ' : '' ) .
            'tca-state-' . esc_attr( $state ) . '" title="' .
            esc_attr( TCA_Status_Colors::label( $state ) ) .
            '" href="' . esc_url( tca_admin_url( $key, array( 'year' => $year ) ) ) . '">' .
            esc_html( tca_label( $label ) ) . '</a>';
    }
    echo '</nav><p class="tca-status-legend">' .
        '<span class="tca-status-label tca-state-closed">' .
        esc_html__( 'Green: validated and reconciled (payment or fiscal compensation)', 'taxocommerce-accounting' ) . '</span> ' .
        '<span class="tca-status-label tca-state-pending">' .
        esc_html__( 'Amber: pending validation, payment link or repayment', 'taxocommerce-accounting' ) . '</span> ' .
        '<span class="tca-status-label tca-state-error">' .
        esc_html__( 'Red: detected inconsistency', 'taxocommerce-accounting' ) . '</span>' .
        '</p><div style="margin-top:18px">';
    echo '<p><strong>' . esc_html__( 'Financial year:', 'taxocommerce-accounting' ) . '</strong> ' . esc_html( $year ) . ' &nbsp; ';
    echo '<a href="' . esc_url( tca_admin_url( $tab, array( 'year' => $year - 1 ) ) ) . '">←</a> &nbsp; <a href="' . esc_url( tca_admin_url( $tab, array( 'year' => $year + 1 ) ) ) . '">→</a></p>';

    if ( 'summary' === $tab ) {
        $zero_vat_sales = array_filter( $rows, static function ( $row ) {
            return 'validated' === $row->status && 'domestic' === $row->treatment &&
                tca_needs_zero_vat_confirmation( $row );
        } );
        if ( $zero_vat_sales ) {
            $sale_link = 1 === count( $zero_vat_sales )
                ? TCA_Review_Navigation::entry_url( reset( $zero_vat_sales ) )
                : tca_admin_url( 'sales', array( 'year' => $year ) );
            echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf(
                /* translators: %d: Number of validated domestic sales with zero VAT. */
                __( '%d validated domestic WooCommerce sales have positive values but zero VAT. Review the original invoice and the tax treatment; these entries still contribute zero output VAT to this summary.', 'taxocommerce-accounting' ),
                count( $zero_vat_sales )
            ) ) . ' <a href="' . esc_url( $sale_link ) . '">' . esc_html__( 'Review sales', 'taxocommerce-accounting' ) . '</a></p></div>';
        }
        $months = range( 1, 12 );
        $incidents = TCA_Review_Navigation::incidents_by_month( $rows );
        $monthly_states = array();
        foreach ( $rows as $entry ) {
            $month_key = substr( (string) $entry->fiscal_date, 0, 7 );
            $monthly_states[ $month_key ][] = TCA_Status_Colors::entry(
                $entry, $paid_by_id[ (int) $entry->id ] ?? 0.0
            );
        }
        echo '<h2>' . esc_html__( 'Monthly fiscal summary (validated domestic entries only)', 'taxocommerce-accounting' ) . '</h2><table class="widefat striped"><thead><tr>';
        foreach ( array( 'Month', 'Sales', 'Purchases / expenses', 'Output VAT', 'Deductible input VAT', 'Difference', 'Pending review', 'Incidents' ) as $heading ) echo '<th>' . esc_html( tca_label( $heading ) ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( $months as $m ) {
            $key = sprintf( '%04d-%02d', $year, $m );
            $v = $summary[ $key ] ?? array( 'sales'=>0,'purchase'=>0,'tax_out'=>0,'tax_in'=>0,'pending'=>0 );
            $pending_rows = array();
            foreach ( $rows as $entry ) {
                if ( $key === substr( (string) $entry->fiscal_date, 0, 7 ) && TCA_Review_Navigation::pending( $entry ) ) {
                    $pending_rows[] = array( 'entry' => $entry, 'state' => TCA_Review_Navigation::inspect( $entry ) );
                }
            }
            $incident_rows = $incidents[ $key ] ?? array();
            $month_state = TCA_Status_Colors::aggregate( $monthly_states[ $key ] ?? array() );
            echo '<tr class="tca-state-' . esc_attr( $month_state ) . '"><td>' . esc_html( $key ) . '</td><td>' . esc_html( tca_money( $v['sales'] ) ) . '</td><td>' . esc_html( tca_money( $v['purchase'] ) ) . '</td><td>' . esc_html( tca_money( $v['tax_out'] ) ) . '</td><td>' . esc_html( tca_money( $v['tax_in'] ) ) . '</td><td>' . esc_html( tca_money( $v['tax_out'] - $v['tax_in'] ) ) . '</td><td>';
            if ( $pending_rows ) {
                echo '<a href="' . esc_url( TCA_Review_Navigation::summary_url( $key, 'pending', $pending_rows ) ) . '">' . esc_html( (string) count( $pending_rows ) ) . '</a>';
            } else {
                echo '0';
            }
            echo '</td><td>';
            if ( $incident_rows ) {
                echo '<a href="' . esc_url( TCA_Review_Navigation::summary_url( $key, 'incident', $incident_rows ) ) . '">' . esc_html( (string) count( $incident_rows ) ) . '</a>';
            } else {
                echo '0';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        TCA_Treasury::render_financial_overview( $year );
        TCA_Review_Navigation::render_queue( $rows, $year );
        if ( count( $rows ) >= 400 ) echo '<p class="notice notice-warning">' . esc_html__( 'Year contains over 400 entries; use the exports for full reporting. This dashboard is limited.', 'taxocommerce-accounting' ) . '</p>';
    } elseif ( 'hacienda' === $tab ) {
        TCA_Hacienda::render( $year );
    } elseif ( 'treasury' === $tab ) {
        TCA_Treasury::render( $year );
    } elseif ( 'sales' === $tab ) {
        echo '<h2>' . esc_html__( 'WooCommerce sales / refunds', 'taxocommerce-accounting' ) . '</h2>';
        echo '<p>' . esc_html__( 'Imports only paid-status orders dated after the configured start. All imported records remain drafts until invoice and VAT verification; repeated imports do not duplicate them.', 'taxocommerce-accounting' ) . '</p>';
        tca_form_open( 'sync' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination key.
        $page = isset( $_GET['sync_page'] ) ? max( 1, absint( $_GET['sync_page'] ) ) : 1;
        echo '<input type="hidden" name="sync_page" value="' . esc_attr( (string) $page ) . '">';
        /* translators: %d: the WooCommerce sales-import batch page number. */
        submit_button( sprintf( __( 'Import page %d (up to 25 orders)', 'taxocommerce-accounting' ), $page ), 'primary', 'submit', false );
        echo '</form>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only next-page link.
        $max = isset( $_GET['sync_pages'] ) ? absint( $_GET['sync_pages'] ) : 0;
        if ( $max > $page ) echo '<p><a href="' . esc_url( tca_admin_url( 'sales', array( 'sync_page' => $page + 1, 'sync_pages' => $max ) ) ) . '">' . esc_html__( 'Next import page', 'taxocommerce-accounting' ) . '</a></p>';
        TCA_Corrections::render_editor( 'sales' );
        tca_table_rows( array_filter( $rows, static function ( $row ) { return in_array( $row->kind, array( 'sale', 'refund' ), true ); } ), '', $paid_by_id );
    } elseif ( in_array( $tab, array( 'received', 'expenses', 'assets', 'intra' ), true ) ) {
        $kind = array( 'received' => 'purchase', 'expenses' => 'expense', 'assets' => 'asset', 'intra' => 'intra' )[ $tab ];
        TCA_Corrections::render_editor( $tab );
        if ( in_array( $kind, array( 'purchase', 'expense' ), true ) ) {
            TCA_Expense_CSV::render( $year, $kind );
        }
        tca_new_invoice_form( $kind );
        tca_table_rows( $rows, $kind, $paid_by_id );
        if ( 'assets' === $tab ) {
            TCA_Depreciation::render( $year );
        }
    } elseif ( 'exports' === $tab ) {
        echo '<h2>' . esc_html__( 'Internal exports', 'taxocommerce-accounting' ) . '</h2>';
        echo '<p>' . esc_html__( 'CSV and JSON are internal fiscal registers, not official AEAT files. Each export has a 20,000-row upper bound.', 'taxocommerce-accounting' ) . '</p>';
        foreach ( array( 'csv' => 'CSV', 'json' => 'JSON' ) as $format => $label ) {
            $url = wp_nonce_url( add_query_arg( array( 'action' => 'tca_export', 'year' => $year, 'format' => $format ), admin_url( 'admin-post.php' ) ), 'tca_export' );
            echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">' . esc_html( $label ) . ' ' . esc_html( $year ) . '</a></p>';
        }
    } elseif ( 'settings' === $tab ) {
        $settings = tca_settings();
        echo '<h2>' . esc_html__( 'Fiscal ledger settings', 'taxocommerce-accounting' ) . '</h2>';
        tca_form_open( 'settings' );
        echo '<p><label>' . esc_html__( 'First real commercial date:', 'taxocommerce-accounting' ) . ' <input type="date" name="start_date" value="' . esc_attr( $settings['start_date'] ) . '" required></label></p>';
        echo '<p>' . esc_html__( 'Base country:', 'taxocommerce-accounting' ) . ' ' . esc_html( $settings['country'] ) . ' &nbsp; ' . esc_html__( 'Currency:', 'taxocommerce-accounting' ) . ' ' . esc_html( $settings['currency'] ) . '</p>';
        echo '<p>' . esc_html__( 'Changing this date does not erase previously imported records.', 'taxocommerce-accounting' ) . '</p>';
        echo '<p><label><input type="checkbox" name="auto_sync_sales" value="1" ' . checked( 1, (int) $settings['auto_sync_sales'], false ) . '> ' . esc_html__( 'Import new paid WooCommerce orders automatically in small background batches', 'taxocommerce-accounting' ) . '</label></p>';
        echo '<p class="description">' . esc_html__( 'Uses WordPress WP-Cron while the website receives visits. Imported sales and refunds remain drafts until invoice numbers, dates and tax treatment are verified. Does not import supplier bills or mark taxes as ready.', 'taxocommerce-accounting' ) . '</p>';
        echo '<h3>' . esc_html__( 'Bank receipts from paid WooCommerce orders', 'taxocommerce-accounting' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Optional. Only WooCommerce orders with an actual payment date, an issued invoice number and matching totals are recorded. No tax validation or payment is inferred from an unpaid order. Existing unrelated bank movements must be reconciled first.', 'taxocommerce-accounting' ) . '</p>';
        echo '<p><label>' . esc_html__( 'Bank for confirmed WooCommerce payments', 'taxocommerce-accounting' ) . ' <select name="auto_receipts_account_id">';
        echo '<option value="0">' . esc_html__( 'Do not record payments automatically', 'taxocommerce-accounting' ) . '</option>';
        foreach ( TCA_Settlements::accounts() as $account ) {
            if ( 'bank' === $account->kind ) {
                echo '<option value="' . esc_attr( (string) $account->id ) . '" ' .
                    selected( (int) $settings['auto_receipts_account_id'], (int) $account->id, false ) . '>' .
                    esc_html( $account->name ) . '</option>';
            }
        }
        echo '</select></label></p>';
        echo '<p><label>' . esc_html__( 'Only payments received since', 'taxocommerce-accounting' ) .
            ' <input type="date" name="auto_receipts_since" value="' . esc_attr( $settings['auto_receipts_since'] ) . '" required></label></p>';
        echo '<h3>' . esc_html__( 'Tax administration and advisor', 'taxocommerce-accounting' ) . '</h3>';
        echo '<p><label>' . esc_html__( 'Administration', 'taxocommerce-accounting' ) . ' <select name="territory">';
        foreach ( TCA_Advisor_Pack::profiles() as $key => $profile ) {
            echo '<option value="' . esc_attr( $key ) . '" ' . selected( (string) $settings['territory'], $key, false ) . '>' . esc_html( $profile['authority'] . ' (' . $profile['tax_name'] . ')' ) . '</option>';
        }
        echo '</select></label></p>';
        echo '<p class="description">' . esc_html( TCA_Advisor_Pack::NOTICE ) . '</p>';
        echo '<p><label><input type="checkbox" name="manager_enabled" value="1" ' . checked( 1, (int) $settings['manager_enabled'], false ) . '> ' . esc_html__( 'Email a quarterly working pack to the advisor', 'taxocommerce-accounting' ) . '</label></p>';
        echo '<p><label>' . esc_html__( 'Advisor email', 'taxocommerce-accounting' ) . ' <input type="email" name="manager_email" value="' . esc_attr( (string) $settings['manager_email'] ) . '"></label></p>';
        echo '<p><label>' . esc_html__( 'Send on this day of April, July, October and January', 'taxocommerce-accounting' ) . ' <input type="number" min="1" max="28" name="manager_send_day" value="' . esc_attr( (string) $settings['manager_send_day'] ) . '"></label></p>';
        echo '<p class="description">' . esc_html__( 'When an eligible WooCommerce order is synchronised, post its confirmed receipt once to this bank. Earlier payments remain available for manual reconciliation in Treasury. Fees and bank net deposits may need separate entries.', 'taxocommerce-accounting' ) . '</p>';
        submit_button( __( 'Save settings', 'taxocommerce-accounting' ) );
        echo '</form>';
    } elseif ( 'autocheck' === $tab ) {
        $report = tca_autocheck( $rows );
        echo '<h2>' . esc_html__( 'Read-only functional Autocheck', 'taxocommerce-accounting' ) . '</h2>';
        echo '<p>' . esc_html__( 'Fecha de ejecución:', 'taxocommerce-accounting' ) . ' ' . esc_html( $report['date'] ) . '</p>';
        echo '<p>' . esc_html( $report['pass'] ) . ' PASS / ' . esc_html( $report['fail'] ) . ' FAIL</p><table class="widefat striped">';
        foreach ( $report['rows'] as $check ) {
            echo '<tr><td>' . esc_html( $check['id'] ) . '</td><td>' . esc_html( strtoupper( $check['status'] ) );
            if ( 'fail' === $check['status'] ) {
                $target = '';
                if ( 'entries_pending' === $check['id'] || 'treatment_review' === $check['id'] ) {
                    $target = tca_admin_url( 'summary', array( 'year' => $year ) );
                } elseif ( 'unverified_invoices' === $check['id'] ) {
                    $target = tca_admin_url( 'sales', array( 'year' => $year ) );
                }
                if ( $target ) {
                    echo ' <a href="' . esc_url( $target ) . '">' . esc_html__( 'Review', 'taxocommerce-accounting' ) . '</a>';
                }
            }
            echo '</td></tr>';
        }
        echo '</table><p>' . esc_html__( 'Failure of draft/review checks means fiscal data needs validation, not that the plugin runtime has failed.', 'taxocommerce-accounting' ) . '</p>';
        $autocheck_url = wp_nonce_url( add_query_arg( array( 'action' => 'tca_autocheck_download', 'year' => $year ), admin_url( 'admin-post.php' ) ), 'tca_autocheck_download' );
        echo '<p><a class="button button-secondary" href="' . esc_url( $autocheck_url ) . '">' . esc_html__( 'Download Autocheck JSON', 'taxocommerce-accounting' ) . '</a></p>';
    } elseif ( 'manual' === $tab ) {
        tca_render_user_manual();
    } elseif ( 'technical' === $tab ) {
        tca_render_technical_manual();
    }
    echo '</div></div>';
}
