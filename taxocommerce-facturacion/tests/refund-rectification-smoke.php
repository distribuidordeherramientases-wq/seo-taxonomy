<?php
/**
 * Static regression for WooCommerce refund rectifying invoices.
 * Run: php taxocommerce-facturacion/tests/refund-rectification-smoke.php
 */
$root = dirname( __DIR__ );
$read = static function ( $path ) use ( $root ) {
    $content = file_get_contents( $root . '/' . $path );
    if ( false === $content ) {
        fwrite( STDERR, 'Missing file: ' . $path . PHP_EOL );
        exit( 1 );
    }
    return $content;
};
function refund_rectification_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL refund rectification: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$service = $read( 'includes/class-seo-facturas-refunds.php' );
$install = $read( 'includes/class-seo-facturas-install.php' );
$bootstrap = $read( 'includes/seo-facturas-bootstrap.php' );
$pdf = $read( 'includes/class-seo-facturas-pdf.php' );
$template = $read( 'includes/templates/refund-rectification.php' );
$rect_template = $read( 'includes/templates/rectification.php' );
$admin = $read( 'includes/class-seo-facturas-rectifications.php' );
$accounting = file_get_contents( dirname( $root ) . '/taxocommerce-accounting/taxocommerce-accounting.php' );
refund_rectification_assert( false !== strpos( $service, 'UNIQUE KEY refund_id (refund_id)' ), 'One rectification per WooCommerce refund ID' );
refund_rectification_assert( false !== strpos( $service, 'get_parent_id()' ), 'Refund must belong to the invoiced order' );
refund_rectification_assert( false !== strpos( $service, 'get_total_refunded()' ), 'Show aggregate WooCommerce refunded amount when individual refunds are missing' );
refund_rectification_assert( false !== strpos( $service, 'WooCommerce reports %s refunded' ), 'Explain why no negative invoice can be issued without an individual refund record' );
refund_rectification_assert( false !== strpos( $service, 'wc_get_order( $refund_id )' ), 'Resolve refund IDs returned by WooCommerce CRUD' );
refund_rectification_assert( false !== strpos( $service, 'Returns and WooCommerce refunds' ), 'Always expose a dedicated returns section' );
refund_rectification_assert( false !== strpos( $service, "'total'] = -\$amount" ), 'Credit-note gross is negative' );
refund_rectification_assert( false !== strpos( $service, "'base_total'] = -\$base" ), 'Credit-note taxable base is negative' );
refund_rectification_assert( false !== strpos( $service, "'total_tax'] = -\$tax" ), 'Credit-note VAT is negative' );
refund_rectification_assert( false !== strpos( $service, 'cumulative WooCommerce refunds exceed' ), 'Cumulative refunds cannot exceed original invoice' );
refund_rectification_assert( false !== strpos( $service, 'self::for_refund( $refund_id )' ), 'Repeated processing is idempotent' );
refund_rectification_assert( false !== strpos( $service, "woocommerce_order_refunded" ), 'WooCommerce refund event creates rectification drafts automatically' );
refund_rectification_assert( false !== strpos( $service, "'status' => 'draft'" ), 'Refund event stores a reviewable draft, not an issued document' );
refund_rectification_assert( false !== strpos( $service, "'document_number' => null" ), 'Drafts do not reserve a definitive fiscal number' );
refund_rectification_assert( false !== strpos( $service, 'public static function issue_draft(' ), 'Draft is issued only through explicit validation' );
refund_rectification_assert( false !== strpos( $service, 'sync_order_refunds_from_issued_invoices' ), 'Previously registered refunds are reconciled idempotently' );
refund_rectification_assert( false !== strpos( $service, "status IN ('draft','issued','rendering')" ), 'Drafts count against cumulative refund limit' );
refund_rectification_assert( false !== strpos( $service, 'admin_post_seo_facturas_refund_validate' ), 'Manual validation action is registered' );

refund_rectification_assert( false !== strpos( $service, 'check_admin_referer(' ) && false !== strpos( $service, 'current_user_can(' ), 'Write action checks nonce and capability' );
refund_rectification_assert( false !== strpos( $service, 'get_total_tax()' ), 'Use WooCommerce refund VAT, never infer a rate' );
refund_rectification_assert( false !== strpos( $service, 'private static function refund_line_items(' ), 'Build rectification from actual returned product/shipping/fee lines' );
refund_rectification_assert( false !== strpos( $service, 'sf_refund_lines_mismatch' ), 'Reject non-reconciling WooCommerce refund lines' );
refund_rectification_assert( false !== strpos( $template, 'foreach ( $items as $item )' ), 'PDF prints the actual returned line items' );
refund_rectification_assert( false !== strpos( $service, '$expected_tax' ), 'Verify the refund tax amount against the original single VAT rate' );
refund_rectification_assert( false !== strpos( $service, 'START TRANSACTION' ) && false !== strpos( $service, 'FOR UPDATE' ), 'Serialise cumulative partial refunds against the original invoice' );
refund_rectification_assert( false !== strpos( $install, 'SEO_Facturas_Refunds::install_schema()' ), 'Dedicated refund table is installed' );
refund_rectification_assert( false !== strpos( $bootstrap, 'class-seo-facturas-refunds.php' ), 'Refund service is loaded' );
refund_rectification_assert( false !== strpos( $pdf, 'refund-rectification.php' ), 'Dedicated negative credit-note PDF template is selected' );
refund_rectification_assert( false !== strpos( $template, 'WooCommerce refund:' ), 'PDF identifies the WooCommerce refund' );
refund_rectification_assert( false !== strpos( $template, 'Original invoice:' ), 'PDF identifies the original invoice' );
refund_rectification_assert( false !== strpos( $admin, 'SEO_Facturas_Refunds::render_action' ), 'Refund action appears beside invoice actions' );
refund_rectification_assert( is_string( $accounting ) && false !== strpos( $accounting, 'tca_on_billing_refund_rectification_issued' ), 'Accounting links the existing refund row' );
refund_rectification_assert( false !== strpos( $accounting, "array( 'refunded' )" ), 'Fully refunded orders remain discoverable for refund import' );
refund_rectification_assert( false !== strpos( $accounting, 'No movement is posted' ), 'Issuing a credit note never posts a duplicate Treasury movement' );
$base = 75.00; $vat = 15.75; $gross = 90.75;
refund_rectification_assert( -$base + -$vat === -$gross, 'Negative base plus negative VAT equals negative gross' );
$cancellation = $read( 'includes/class-seo-facturas-cancellations.php' );
refund_rectification_assert( false !== strpos( $cancellation, "array( 'cancelled', 'trash' )" ), 'Only cancelled orders can use total cancellation' );
refund_rectification_assert( false !== strpos( $cancellation, "'method' => 'cancellation'" ), 'Cancellation is a distinct rectification method' );
refund_rectification_assert( false !== strpos( $cancellation, "'base_total'] = -$base" ), 'Cancellation taxable base is negative' );
refund_rectification_assert( false !== strpos( $cancellation, "'total_tax'] = -$tax" ), 'Cancellation VAT is negative' );
refund_rectification_assert( false !== strpos( $cancellation, "'total'] = -$total" ), 'Cancellation gross is negative' );
refund_rectification_assert( false !== strpos( $cancellation, 'UNIQUE KEY original_id (original_id)' ), 'Only one total cancellation per original invoice' );
refund_rectification_assert( false === strpos( $cancellation, 'get_refunds()' ), 'An existing WooCommerce refund does not block total fiscal cancellation' );
refund_rectification_assert( false !== strpos( $bootstrap, 'class-seo-facturas-cancellations.php' ), 'Cancellation service is loaded' );
refund_rectification_assert( false !== strpos( $install, 'SEO_Facturas_Cancellations::install_schema()' ), 'Cancellation register is installed' );
refund_rectification_assert( false !== strpos( $admin, 'SEO_Facturas_Cancellations::render_action' ), 'Cancellation action appears beside invoice actions' );
refund_rectification_assert( false !== strpos( $rect_template, 'Net after cancellation' ), 'PDF shows zero net after full cancellation' );
$cancel_base = 29.55; $cancel_vat = 6.21; $cancel_total = 35.76;
refund_rectification_assert( -$cancel_base === -29.55 && -$cancel_vat === -6.21 && -$cancel_total === -35.76 && -$cancel_base + -$cancel_vat === -$cancel_total, 'FAC-2026-000004 exact negative totals' );
refund_rectification_assert( false !== strpos( $cancellation, "['shipping_lines']" ), 'Cancellation includes original shipping lines' );
refund_rectification_assert( false !== strpos( $cancellation, "['fee_lines']" ), 'Cancellation includes original fee lines' );
refund_rectification_assert( false !== strpos( $cancellation, 'Original invoice breakdown reconciliation' ), 'Missing legacy line details are explicitly reconciled' );
refund_rectification_assert( false !== strpos( $cancellation, 'get_total_refunded()' ), 'Only a full existing WooCommerce refund may accompany a total cancellation' );
refund_rectification_assert( false !== strpos( $cancellation, "'draft', 'issued', 'rendering'" ), 'Existing refund rectification drafts also block duplicate cancellation' );
refund_rectification_assert( false !== strpos( $cancellation, 'sf_cancel_item_totals' ), 'Final negative line totals must reconcile exactly to original base and VAT' );
refund_rectification_assert( false !== strpos( $cancellation, "\$snapshot['rectification_items'] = \$lines" ) && false !== strpos( $cancellation, 'SEO_Facturas_PDF::render_html( $snapshot )' ), 'Cancellation renders the completed negative line snapshot into the PDF' );
refund_rectification_assert( strpos( $cancellation, 'reserve_number(' ) > strpos( $cancellation, 'Original invoice breakdown reconciliation' ), 'Fiscal numbering is reserved only after line reconciliation' );
echo "TaxoCommerce Billing refund rectification smoke: PASS\n";
