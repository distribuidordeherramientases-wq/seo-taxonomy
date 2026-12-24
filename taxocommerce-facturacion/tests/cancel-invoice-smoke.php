<?php
/**
 * Static regression for audited cancellation of test/erroneous invoices.
 * Run: php taxocommerce-facturacion/tests/cancel-invoice-smoke.php
 */
function verify_cancel_invoice( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL invoice cancellation: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$root = dirname( __DIR__ );
$read = static function ( $file ) use ( $root ) {
    $content = file_get_contents( $root . '/' . $file );
    if ( false === $content ) {
        fwrite( STDERR, 'Cannot read ' . $file . PHP_EOL );
        exit( 1 );
    }
    return $content;
};
$admin = $read( 'includes/class-seo-facturas-admin.php' );
$documents = $read( 'includes/class-seo-facturas-documents.php' );
$schema = $read( 'includes/class-seo-facturas-install.php' );
$bootstrap = $read( 'includes/seo-facturas-bootstrap.php' );
$checks = array(
    array( $admin, "admin_post_seo_facturas_cancel", 'admin action is registered' ),
    array( $admin, 'function handle_cancel()', 'server-side cancellation handler exists' ),
    array( $admin, "check_admin_referer('seo_facturas_cancel_'", 'cancellation verifies a per-document nonce' ),
    array( $admin, 'self::require_order_capability()', 'cancellation requires an authorized administrator' ),
    array( $admin, 'confirm_test_or_error', 'operator must attest test/error document' ),
    array( $admin, 'cancellation_reason', 'reason is mandatory and stored' ),
    array( $admin, "'status' => 'cancelled'", 'document is marked cancelled, not deleted' ),
    array( $admin, "'cancelled_at' =>", 'cancellation timestamp is retained' ),
    array( $admin, "'cancelled_by' =>", 'administrator identity is retained' ),
    array( $admin, 'taxocommerce_billing_invoice_cancelled', 'optional cancellation event is emitted' ),
    array( $admin, 'Cancelar factura', 'admin interface exposes the cancel action' ),
    array( $admin, "'cancelled' === (string) $document->status", 'cancelled invoice cannot be resent' ),
    array( $documents, 'Este documento esta cancelado y no puede reemitirse', 'cancelled invoice cannot be reissued from its order' ),
    array( $documents, 'No se puede regenerar el PDF de un documento cancelado', 'cancelled invoice PDF cannot be regenerated' ),
    array( $schema, 'cancellation_reason text NULL', 'schema stores cancellation reason' ),
    array( $schema, 'cancelled_at datetime NULL', 'schema stores cancellation date' ),
    array( $schema, 'cancelled_by bigint(20) unsigned NULL', 'schema stores cancelling user' ),
    array( $bootstrap, "SEO_FACTURAS_DB_VERSION', '0.3.0'", 'schema upgrade version is bumped' ),
);
foreach ( $checks as $check ) {
    verify_cancel_invoice( false !== strpos( $check[0], $check[1] ), $check[2] );
}
verify_cancel_invoice( false === strpos( $admin, "wp_delete_post(" ), 'cancellation does not delete WooCommerce orders' );
verify_cancel_invoice( false === strpos( $admin, "delete( SEO_Facturas_Documents::table_name()" ), 'cancellation preserves the invoice row' );
echo "TaxoCommerce Billing invoice cancellation regression: PASS\n";
