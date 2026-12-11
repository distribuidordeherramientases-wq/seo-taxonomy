<?php
/**
 * Runtime regression for the retired diagnostic schedules and passive readers.
 * Isolated fixtures: no WordPress installation, network, real SQL or mail.
 *
 * @package TaxoCommerceSystemCheck
 */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
define( 'SEO_SYSTEM_DIAGNOSTICS_RECIPIENT', 'admin@example.test' );
$GLOBALS['tcs_policy_options'] = array( 'taxocommerce_system_check_reporting_settings' => array( 'enabled' => 1, 'send_after_update' => 1, 'send_after_every_run' => 1 ) );
$GLOBALS['tcs_policy_hooks'] = array();
$GLOBALS['tcs_policy_cleared'] = array();
$GLOBALS['tcs_policy_writes'] = 0;
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['tcs_policy_hooks'][$hook][] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { add_action( $hook, $callback, $priority, $args ); }
function has_action( $hook, $callback = false ) { return ! empty( $GLOBALS['tcs_policy_hooks'][$hook] ) && ( false === $callback || in_array( $callback, $GLOBALS['tcs_policy_hooks'][$hook], true ) ); }
function get_option( $key, $default = false ) { return $GLOBALS['tcs_policy_options'][$key] ?? $default; }
function get_transient( $key ) { return false; }
function is_multisite() { return ! empty( $GLOBALS['tcs_policy_multisite'] ); }
function get_site_option( $key, $default = false ) { return $GLOBALS['tcs_policy_network'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = false ) { ++$GLOBALS['tcs_policy_writes']; $GLOBALS['tcs_policy_options'][$key] = $value; return true; }
function wp_get_scheduled_event( $hook, $args = array() ) {
    $id = serialize( array( $hook, $args ) );
    return isset( $GLOBALS['tcs_legacy_events'][ $id ] ) ? (object) array( 'hook' => $hook, 'args' => $args ) : false;
}
function wp_clear_scheduled_hook( $hook, $args = array(), $wp_error = false ) {
    $GLOBALS['tcs_policy_cleared'][] = array( $hook, $args );
    if ( ! isset( $GLOBALS['tcs_legacy_events'] ) ) { return 1; }
    $id = serialize( array( $hook, $args ) );
    if ( 'seo_ie_batch_cleanup_old_files_daily' === $hook ) { return false; }
    $count = $GLOBALS['tcs_legacy_events'][ $id ] ?? 0;
    unset( $GLOBALS['tcs_legacy_events'][ $id ] );
    return $count;
}
function wp_normalize_path( $path ) { return $path; }
function is_wp_error( $value ) { return false; }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_dir_url( $file ) { return 'https://example.test/plugins/system-check/'; }
function register_deactivation_hook( $file, $callback ) {}
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function __( $message, $domain = '' ) { return $message; }
function wp_schedule_event() { throw new RuntimeException( 'Unexpected periodic scheduling' ); }
function wp_schedule_single_event() { throw new RuntimeException( 'Unexpected single event' ); }
function wp_remote_get() { throw new RuntimeException( 'Unexpected HTTP request' ); }
function wp_safe_remote_get() { throw new RuntimeException( 'Unexpected HTTP request' ); }
function wp_mail() { throw new RuntimeException( 'Unexpected email' ); }
function tcs_policy_assert( $ok, $message ) { if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); } }
$base = dirname( __DIR__ );
require $base . '/taxocommerce-system-check.php';
define( 'SEO_SYSTEM_FILE', TAXOCOMMERCE_SYSTEM_CHECK_FILE );
require $base . '/includes/system-check/seo-system-server-status.php';
require $base . '/includes/system-check/seo-core-validation-semantic.php';
require $base . '/includes/system-check/seo-system-diagnostics-reporting.php';
require $base . '/includes/system-check/seo-core-validation-services.php';
require $base . '/includes/system-check/seo-core-validation-visual.php';
require $base . '/includes/class-taxocommerce-system-check-url-audit.php';
require $base . '/includes/class-taxocommerce-system-check-log-rotation.php';
TaxoCommerce_System_Check_URL_Audit::register_hooks();
TaxoCommerce_System_Check_Log_Rotation::boot();
$retired = array( 'seo_core_service_health_after_release', 'seo_system_diagnostics_scheduled_report', 'seo_system_diagnostics_after_update_report', TaxoCommerce_System_Check_URL_Audit::RESUME_HOOK );
foreach ( array_merge( $retired, array( 'seo_core_system_test_completed' ) ) as $hook ) {
    tcs_policy_assert( ! has_action( $hook ), 'No automatic callback: ' . $hook );
}
foreach ( array( TaxoCommerce_System_Check_URL_Audit::HOOK, 'admin_post_' . TaxoCommerce_System_Check_URL_Audit::ACTION, TaxoCommerce_System_Check_Log_Rotation::HOOK, 'admin_post_seo_core_visual_run', 'admin_post_seo_system_diagnostics_refresh_report', 'admin_post_seo_system_diagnostics_download_json' ) as $hook ) {
    tcs_policy_assert( has_action( $hook ), 'Manual or explicitly optional callback retained: ' . $hook );
}
add_action( $retired[0], 'another_plugin_callback' );
taxocommerce_system_check_retire_automatic_checks();
tcs_policy_assert( ! in_array( array( $retired[0], array() ), $GLOBALS['tcs_policy_cleared'], true ), 'Migration preserves a callback owned by another plugin' );
unset( $GLOBALS['tcs_policy_hooks'][$retired[0]] );
taxocommerce_system_check_retire_automatic_checks();
foreach ( $GLOBALS['tcs_policy_cleared'] as $entry ) {
    tcs_policy_assert( in_array( $entry[0], $retired, true ) && array() === $entry[1], 'Only exact obsolete schedules cleared' );
}
foreach ( $retired as $hook ) {
    tcs_policy_assert( in_array( array( $hook, array() ), $GLOBALS['tcs_policy_cleared'], true ), 'Old schedule cleared: ' . $hook );
}
$before = count( $GLOBALS['tcs_policy_cleared'] );
$writes = $GLOBALS['tcs_policy_writes'];
taxocommerce_system_check_retire_automatic_checks();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ) && $writes === $GLOBALS['tcs_policy_writes'], 'Migration is idempotent' );
tcs_policy_assert( array() === seo_server_status_get_current_snapshot(), 'No implicit current snapshot' );
$empty = seo_server_status_get_reporting_snapshot();
tcs_policy_assert( 0 === $empty['generated_at'] && null === $empty['health']['score'] && array() === $empty['checks'], 'Missing snapshot is not a new check or an evaluated score' );
tcs_policy_assert( array() === seo_core_system_test_get_semantic_snapshot(), 'No implicit semantic check' );
tcs_policy_assert( array() === seo_system_diagnostics_collect_sitemap_snapshot(), 'No implicit sitemap HTTP requests' );
tcs_policy_assert( false === seo_system_diagnostics_generate_and_send()['sent'], 'Historical enabled setting cannot authorize automatic email' );
tcs_policy_assert( false === seo_system_diagnostics_send_current_report()['sent'], 'Explicit mail requires consent' );
$GLOBALS['tcs_policy_options']['seo_server_status_v2_snapshot'] = array( 'schema_version' => 4, 'generated_at' => 123, 'checks' => array( array( 'status' => 'warning' ) ) );
$GLOBALS['tcs_policy_options']['seo_core_system_test_semantic_snapshot'] = array( 'schema_version' => 2, 'score' => 75 );
$GLOBALS['tcs_policy_options']['taxocommerce_system_check_sitemap_snapshot_v1'] = array( 'measured_at' => 123, 'samples' => array( array( 'http_code' => 200 ) ) );
tcs_policy_assert( 123 === seo_server_status_get_reporting_snapshot()['generated_at'], 'Saved server report retained' );
tcs_policy_assert( 75 === seo_core_system_test_get_semantic_snapshot()['score'], 'Saved semantic report retained' );
tcs_policy_assert( 200 === seo_system_diagnostics_collect_sitemap_snapshot()[0]['http_code'], 'Saved external results retained' );
tcs_policy_assert( $writes === $GLOBALS['tcs_policy_writes'], 'Passive reads do not write' );
// The orphan migration is a single, bounded attempt on the real Cron path.
$key = 'taxocommerce_system_check_legacy_cron_migration_1';
$known = array(
    array( 'seo_comentarista_source_healthcheck', array() ),
    array( 'seo_editorial_opportunities_sync_v1', array() ),
    array( 'seo_editorial_opportunities_sync_v1', array( 'snapshot_update' ) ),
    array( 'seo_solucionador_auto_refresh_step', array() ),
    array( 'seo_comparador_auto_refresh', array() ),
    array( 'seo_ie_batch_cleanup_old_files_daily', array() ),
    array( 'seo_process_supervisor_backup_watchdog', array() ),
);
$protected = array(
    array( 'seo_comparador_auto_refresh', array() ),
    array( 'seo_ie_batch_cleanup_old_files_daily', array() ),
    array( 'seo_editorial_opportunities_sync_v1', array( 'unknown_argument' ) ),
    array( 'seo_ingeniero_editorial_refresh', array() ),
    array( 'seo_ingeniero_external_radar_tick', array() ),
    array( 'seo_google_trends_cron_sync_v2', array() ),
    array( 'tcsup_stock_watchdog', array() ),
    array( 'tcdist_process_watchdog', array() ),
    array( 'wp_update_plugins', array() ),
    array( 'action_scheduler_run_queue', array() ),
    array( TaxoCommerce_System_Check_Log_Rotation::HOOK, array() ),
);
$GLOBALS['tcs_legacy_events'] = array();
foreach ( array_merge( $known, $protected ) as $event ) {
    $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] = 2;
}
add_action( 'seo_comparador_auto_refresh', 'active_owner_callback' );
$before = count( $GLOBALS['tcs_policy_cleared'] );
$writes = $GLOBALS['tcs_policy_writes'];
taxocommerce_system_check_retire_legacy_cron();
taxocommerce_system_check_retire_scrappers_cron();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ) && $writes === $GLOBALS['tcs_policy_writes'], 'No orphan retirement on normal page requests' );
define( 'DOING_CRON', true );
taxocommerce_system_check_retire_legacy_cron();
foreach ( $protected as $event ) {
    tcs_policy_assert( isset( $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] ), 'Protected event retained: ' . $event[0] );
}
$expected = array_values( array_filter( $known, static function ( $event ) { return 'seo_comparador_auto_refresh' !== $event[0]; } ) );
tcs_policy_assert( $expected === array_slice( $GLOBALS['tcs_policy_cleared'], $before ), 'Only exact, present, unowned events are cleared' );
foreach ( $expected as $event ) {
    if ( 'seo_ie_batch_cleanup_old_files_daily' !== $event[0] ) {
        tcs_policy_assert( ! isset( $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] ), 'Obsolete event removed: ' . $event[0] );
    }
}
$report = $GLOBALS['tcs_policy_options'][ $key ];
tcs_policy_assert( 10 === count( $report['results'] ) && $writes + 1 === $GLOBALS['tcs_policy_writes'], 'Bounded migration evidence saved once' );
$statuses = array_column( $report['results'], 'status' );
tcs_policy_assert( 5 === count( array_keys( $statuses, 'removed', true ) ) && 1 === count( array_keys( $statuses, 'preserved', true ) ) && 1 === count( array_keys( $statuses, 'failed', true ) ), 'Report distinguishes verified removal, active callback and failed cancellation' );
$before = count( $GLOBALS['tcs_policy_cleared'] );
$writes = $GLOBALS['tcs_policy_writes'];
taxocommerce_system_check_retire_legacy_cron();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ) && $writes === $GLOBALS['tcs_policy_writes'], 'Orphan migration does not repeat even after a failure' );
// The second migration is independent of the completed original migration.
$scrappers_key = 'taxocommerce_system_check_scrappers_cron_migration_1';
$scrappers = array(
    array( 'seo_ojeador_market_tick', array() ),
    array( 'seo_ingeniero_worker_tick', array() ),
    array( 'seo_ingeniero_editorial_refresh', array() ),
    array( 'seo_ingeniero_editorial_refresh_step', array() ),
    array( 'seo_ingeniero_external_radar_tick', array() ),
);
$other_args = array( 'seo_ingeniero_editorial_refresh', array( 'unverified_argument' ) );
$trends = array( 'seo_google_trends_cron_sync_v2', array() );
foreach ( array_merge( $scrappers, array( $other_args, $trends ) ) as $event ) {
    $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] = 2;
}
$before = count( $GLOBALS['tcs_policy_cleared'] );
$GLOBALS['tcs_policy_options']['active_plugins'] = array( 'taxocommerce-scrappers/taxocommerce-scrappers.php' );
taxocommerce_system_check_retire_scrappers_cron();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ), 'An active Scrappers owner protects all exact hooks even before callbacks register' );
tcs_policy_assert( array_fill( 0, 5, 'preserved' ) === array_column( $GLOBALS['tcs_policy_options'][ $scrappers_key ]['results'], 'status' ), 'Active-owner evidence recorded' );
// Independently simulate a site with a network-active owner.
unset( $GLOBALS['tcs_policy_options'][ $scrappers_key ] );
$GLOBALS['tcs_policy_options']['active_plugins'] = array();
$GLOBALS['tcs_policy_multisite'] = true;
$GLOBALS['tcs_policy_network']['active_sitewide_plugins'] = array( 'seo-taxonomy/seo-taxonomy.php' => time() );
taxocommerce_system_check_retire_scrappers_cron();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ), 'Network-active legacy owner protected' );
// No research engine is active. One exact hook still has an independent owner.
unset( $GLOBALS['tcs_policy_options'][ $scrappers_key ] );
$GLOBALS['tcs_policy_multisite'] = false;
add_action( 'seo_ingeniero_worker_tick', 'other_active_callback' );
taxocommerce_system_check_retire_scrappers_cron();
$expected = array_values( array_filter( $scrappers, static function ( $event ) { return 'seo_ingeniero_worker_tick' !== $event[0]; } ) );
tcs_policy_assert( $expected === array_slice( $GLOBALS['tcs_policy_cleared'], $before ), 'Only the four unowned exact Scrappers pairs removed' );
foreach ( $expected as $event ) {
    tcs_policy_assert( ! isset( $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] ), 'Scrappers orphan removed: ' . $event[0] );
}
foreach ( array( $scrappers[1], $other_args, $trends, array( 'tcsup_stock_watchdog', array() ), array( TaxoCommerce_System_Check_Log_Rotation::HOOK, array() ) ) as $event ) {
    tcs_policy_assert( isset( $GLOBALS['tcs_legacy_events'][ serialize( $event ) ] ), 'Unrelated, active or unknown-argument event protected: ' . $event[0] );
}
$before = count( $GLOBALS['tcs_policy_cleared'] );
$writes = $GLOBALS['tcs_policy_writes'];
taxocommerce_system_check_retire_scrappers_cron();
tcs_policy_assert( $before === count( $GLOBALS['tcs_policy_cleared'] ) && $writes === $GLOBALS['tcs_policy_writes'], 'Scrappers migration is one-time and does not repeat' );
echo "PASS: manual diagnostic policy, passive snapshots and exact orphan Cron retirement, including disabled Scrappers.\n";
