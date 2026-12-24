<?php
/**
 * Isolated static regression smoke for Accounting.
 * No live WordPress, stores, external APIs or order writes.
 */
$source = file_get_contents( dirname( __DIR__ ) . '/taxocommerce-accounting.php' );
if ( false === $source ) { exit( 1 ); }
$contracts = array(
    'Plugin Name: TaxoCommerce Accounting',
    'function tca_install()',
    'function tca_sync_sales(',
    'function tca_summary(',
    'function tca_autocheck(',
    'function tca_export()',
    'check_admin_referer( ',
    'manage_woocommerce',
    'wc_get_orders( ',
    "'status' => 'draft'",
    'function tca_valid_date(',
    'get_date_created()',
    'get_refunds()',
);
foreach ( $contracts as $contract ) {
    if ( false === strpos( $source, $contract ) ) {
        fwrite( STDERR, 'Missing required accounting contract: ' . $contract . PHP_EOL );
        exit( 1 );
    }
}
foreach ( array( 'wp_remote_post(', 'wp_remote_get(', 'wp_delete_post(', 'wc_delete_order(', 'woocommerce_order_status_changed' ) as $unsafe ) {
    if ( false !== strpos( $source, $unsafe ) ) {
        fwrite( STDERR, 'Unexpected operation: ' . $unsafe . PHP_EOL );
        exit( 1 );
    }
}
$rectification_contracts = array(
    'function tca_on_billing_rectification_issued(',
    'function tca_on_billing_refund_rectification_issued(',
    "'taxocommerce_billing_refund_rectification_issued'",
    "array( 'refunded' )",
    "tca_on_billing_refund_rectification_issued( $order->get_id(), $credit_note )",
    "'taxocommerce_billing_rectification_issued'",
    'TCA_Settlements::sum( (int) $entry->id )',
    "'status' => 'draft'",
    "'amount_base' => (float) \$invoice['amount_base']",
);
foreach ( $rectification_contracts as $contract ) {
    if ( false === strpos( $source, $contract ) ) {
        fwrite( STDERR, 'Missing safe rectification contract: ' . $contract . PHP_EOL );
        exit( 1 );
    }
}
$issuer = file_get_contents( dirname( __DIR__ ) . '/includes/class-tca-issued-invoice.php' );
if ( false === $issuer || false === strpos( $issuer, "'rectification_original_total'" ) ) {
    fwrite( STDERR, 'Accounting does not validate original amount in rectification.' . PHP_EOL );
    exit( 1 );
}
echo "TaxoCommerce Accounting isolated smoke: PASS\n";
// Execute the signed-document regression and the affected offline modules.
foreach ( array( 'supplier-credit-smoke.php', 'settlements-smoke.php', 'expense-csv-smoke.php' ) as $test ) {
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $test ), $result );
    if ( 0 !== $result ) exit( $result );
}
passthru( 'node ' . escapeshellarg( __DIR__ . '/supplier-credit-preview-smoke.js' ), $result );
if ( 0 !== $result ) exit( $result );
