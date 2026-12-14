<?php
define( 'ABSPATH', __DIR__ );
define( 'WP_CONTENT_DIR', __DIR__ );
function is_multisite() { return $GLOBALS['multi'] ?? false; }
function wp_get_environment_type() { return $GLOBALS['env'] ?? 'production'; }
function home_url() { return 'https://staging.example'; }
function untrailingslashit( $url ) { return rtrim( $url, '/' ); }
function check_tcr( $value, $message ) {
    if ( ! $value ) { fwrite( STDERR, $message . PHP_EOL ); exit( 1 ); }
}
require dirname( __DIR__ ) . '/includes/class-tcr-inventory.php';
require dirname( __DIR__ ) . '/includes/class-tcr-job.php';
check_tcr( ! TCR_Inventory::permitted(), 'Production blocked by default' );
$GLOBALS['env'] = 'staging';
check_tcr( TCR_Inventory::permitted(), 'Staging allowed' );
$GLOBALS['multi'] = true;
check_tcr( ! TCR_Inventory::permitted(), 'Multisite blocked' );
$core = array( 'wp_posts', 'wp_options', 'wp_users', 'wp_usermeta' );
foreach ( array( 'wp_posts', 'wp_options', 'wp_users', 'wp_usermeta', 'wp_wc_orders', 'wp_wc_orders_meta', 'wp_wc_order_stats', 'wp_actionscheduler_actions', 'other_seo_nodes', 'wp_seo_nodes;DROP' ) as $table ) {
    check_tcr( ! TCR_Inventory::table_allowed( $table, 'wp_', $core ), 'Protected: ' . $table );
}
check_tcr( TCR_Inventory::table_allowed( 'wp_seo_nodes', 'wp_', $core ), 'Dynamic auxiliary table' );
check_tcr( TCR_Inventory::table_allowed( 'wp_seo_relations', 'wp_', $core ), 'Dynamic relations table' );
check_tcr( TCR_Inventory::media_name( 'photo-100x100.webp' ), 'Media filename' );
check_tcr( ! TCR_Inventory::media_name( '.secret.jpg' ) && ! TCR_Inventory::media_name( 'index.php' ), 'Protected non-media' );
check_tcr( TCR_Job::limits( 1 )['delay'] > TCR_Job::limits( 5 )['delay'], 'CPU delay' );
check_tcr( TCR_Job::limits( 1 )['rows'] < TCR_Job::limits( 5 )['rows'], 'CPU batch bounds' );
foreach ( array( "running", "paused", "error" ) as $status ) { check_tcr( TCR_Job::can_resume( $status ), "Recoverable state " . $status ); }
foreach ( array( "", "stopped", "complete" ) as $status ) { check_tcr( ! TCR_Job::can_resume( $status ), "Terminal state " . $status ); }
echo "TaxoCommerce Reset standalone safety: PASS\n";
