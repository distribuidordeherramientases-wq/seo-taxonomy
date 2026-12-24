<?php
/**
 * Static regression for audited cancellation of unissued WooCommerce drafts.
 * Run: php tests/cancel-draft-smoke.php
 */
$root = dirname( __DIR__ );
$corrections = file_get_contents( $root . '/includes/class-tca-corrections.php' );
$navigation = file_get_contents( $root . '/includes/class-tca-review-navigation.php' );
$statuses = file_get_contents( $root . '/includes/class-tca-status-colors.php' );
$main = file_get_contents( $root . '/taxocommerce-accounting.php' );
$checks = array(
    'eligibility is restricted to WooCommerce sale drafts' => strpos( $corrections, "'woocommerce' !== (string) \$entry->source" ) !== false && strpos( $corrections, "'sale' !== (string) \$entry->kind" ) !== false && strpos( $corrections, "'draft' !== (string) \$entry->status" ) !== false,
    'source order must be cancelled' => strpos( $corrections, "'cancelled' !== (string) \$order->get_status()" ) !== false,
    'issued invoice blocks cancellation' => strpos( $corrections, 'TCA_Issued_Invoice::for_order( $order_id )' ) !== false,
    'linked payments block cancellation' => strpos( $corrections, 'TCA_Settlements::sum( absint( $entry->id ) ) <= 0.001' ) !== false,
    'audit snapshots are stored' => strpos( $corrections, "'before_data' => wp_json_encode( \$before )" ) !== false && strpos( $corrections, "'after_data' => wp_json_encode( \$after )" ) !== false,
    'cancellation requires capability and nonce' => strpos( $corrections, "check_admin_referer( 'tca_cancel_draft_' . \$id )" ) !== false && strpos( $corrections, 'if ( ! tca_capable() )' ) !== false,
    'cancelled records are not pending' => strpos( $navigation, "'cancelled' === (string) \$entry->status" ) !== false && strpos( $navigation, "'pending' => false" ) !== false,
    'cancelled records do not affect status aggregates' => strpos( $statuses, "'cancelled' !== \$state" ) !== false,
    'action does not delete WooCommerce orders' => strpos( $corrections, 'wc_delete_order(' ) === false && strpos( $corrections, 'wp_delete_post(' ) === false,
    'version updated' => strpos( $main, "define( 'TCA_VERSION', '0.1.39' )" ) !== false,
);
foreach ( $checks as $name => $passed ) {
    echo ( $passed ? 'PASS' : 'FAIL' ) . ': ' . $name . PHP_EOL;
}
if ( in_array( false, $checks, true ) ) {
    exit( 1 );
}
