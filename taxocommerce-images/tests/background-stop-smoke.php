<?php
/** Isolated regression for durable, generation-bound cancellation and System Check. */
define( 'ABSPATH', __DIR__ . '/' );
function __( $message, $domain = '' ) { return $message; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function taxonomy_exists( $scope ) { return 'product_cat' === $scope; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function add_option( $key, $value, $unused = '', $autoload = false ) {
	if ( isset( $GLOBALS['options'][ $key ] ) ) { return false; }
	$GLOBALS['options'][ $key ] = $value;
	return true;
}
function wp_cache_delete( $key, $group = '' ) {}
function current_user_can( $cap ) { return ! empty( $GLOBALS['allowed'] ); }
class TaxoCommerce_Images_Load {
	public static function last_sample( $mode ) { return array(); }
}
require __DIR__ . '/../includes/class-taxocommerce-images-assignment.php';
require __DIR__ . '/../includes/class-taxocommerce-images-background.php';
require __DIR__ . '/../includes/class-taxocommerce-images-maintenance.php';
require __DIR__ . '/../includes/class-taxocommerce-images-audit.php';
require __DIR__ . '/../../taxocommerce-system-check/includes/class-taxocommerce-system-check-active-jobs.php';
function verify( $condition, $message ) {
	if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
	echo 'PASS: ' . $message . PHP_EOL;
}
$run = 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';
$other = 'bbbbbbbb-bbbb-4bbb-bbbb-bbbbbbbbbbbb';
$worker = 'cccccccc-cccc-4ccc-cccc-cccccccccccc';
$mode = 'assignment_page';
$report_key = 'taxocommerce_images_assignment_state_page';
$worker_key = 'taxocommerce_images_bg_' . $mode;
$report = array( 'run' => $run, 'status' => 'running', 'seen' => 3, 'total' => 65, 'assigned' => 1 );
$GLOBALS['options'] = array( $report_key => $report, $worker_key => array( 'run' => $worker, 'scan_run' => $other, 'status' => 'complete' ) );
$GLOBALS['allowed'] = true;
$job = TaxoCommerce_Images_Background::process_state( $mode );
verify( ! empty( $job['orphaned'] ) && $job['run'] === $run && 'running' === $job['status'] && 3 === $job['processed'], 'Visible active orphan even with older completed worker' );
verify( ! TaxoCommerce_Images_Background::stop( $mode, $other ), 'Reject stale stop identity' );
verify( TaxoCommerce_System_Check_Active_Jobs::process_stop( false, 'images:' . $mode . ':' . $run ), 'System Check stops actual orphan' );
verify( 'stopped' === TaxoCommerce_Images_Assignment::assignment_state( 'page' )['status'], 'Scanner itself is stopped' );
$GLOBALS['options'][ $report_key ] = array_merge( $report, array( 'seen' => 4, 'assigned' => 2 ) );
$GLOBALS['options'][ $worker_key ] = array( 'run' => $worker, 'scan_run' => $run, 'status' => 'running' );
verify( 'stopped' === TaxoCommerce_Images_Background::state( $mode )['status'], 'Late worker checkpoint cannot resurrect run' );
verify( 'stopped' === TaxoCommerce_Images_Background::process_state( $mode )['status'] && 2 === TaxoCommerce_Images_Background::process_state( $mode )['changed'], 'Late scan checkpoint preserves completed assignments and stopped state' );
$GLOBALS['options'][ $report_key ] = array_merge( $report, array( 'run' => $other ) );
verify( 'running' === TaxoCommerce_Images_Background::process_state( $mode )['status'], 'Explicit new generation unaffected' );
$GLOBALS['allowed'] = false;
verify( ! TaxoCommerce_System_Check_Active_Jobs::process_stop( false, 'images:' . $mode . ':' . $other ), 'System Check rejects unauthorized administrator action' );
$GLOBALS['allowed'] = true;
$GLOBALS['options']['taxocommerce_images_cleanup_report_v2'] = array( 'run' => $run, 'status' => 'running', 'scanned' => 2 );
verify( TaxoCommerce_Images_Background::stop( 'cleanup', $run ), 'Cleanup orphan can be stopped' );
verify( 'stopped' === TaxoCommerce_Images_Maintenance::state( 'cleanup' )['status'], 'Cleanup scanner sees marker' );
$GLOBALS['options'][ TaxoCommerce_Images_Audit::STATE_OPTION ] = array( 'status' => 'running', 'started_at' => '2026-12-16 18:31:14' );
$audit = TaxoCommerce_Images_Background::process_state( 'audit' );
verify( 36 === strlen( $audit['run'] ) && $audit['orphaned'], 'Legacy audit receives stable identity' );
verify( TaxoCommerce_Images_Background::stop( 'audit', $audit['run'] ), 'Legacy audit can stop' );
verify( 'stopped' === ( new TaxoCommerce_Images_Audit() )->state()['status'], 'Audit sees marker' );
$GLOBALS['options']['taxocommerce_images_bg_webp'] = array( 'run' => $run, 'status' => 'running' );
verify( TaxoCommerce_Images_Background::stop( 'webp', $run ), 'Mutation job can stop' );
$GLOBALS['options']['taxocommerce_images_bg_webp']['status'] = 'running';
verify( 'stopped' === TaxoCommerce_Images_Background::state( 'webp' )['status'], 'Mutation checkpoint cannot resurrect run' );
verify( ! TaxoCommerce_Images_Background::is_stopped( 'labels', $run ), 'Cancellation is isolated by mode' );
