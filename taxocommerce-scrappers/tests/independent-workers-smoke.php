<?php
/** Standalone native scheduling regression; no network, providers or real database. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['tcs_options'] = array();
$GLOBALS['tcs_events'] = array();
$GLOBALS['tcs_hooks'] = array();
$GLOBALS['tcs_as_available'] = true;
$GLOBALS['tcs_actions'] = array();
$GLOBALS['tcs_transients'] = array();
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\\-]/', '', strtolower( $v ) ); }
function __( $message, $domain ) { return $message; }
function wp_parse_args( $v, $defaults ) { return array_merge( $defaults, $v ); }
function current_time( $type ) { return gmdate( 'Y-m-d H:i:s' ); }
function get_option( $k, $d = false ) { return $GLOBALS['tcs_options'][$k] ?? $d; }
function update_option( $k, $v, $autoload = false ) { $GLOBALS['tcs_options'][$k] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['tcs_options'][$k] ); return true; }
function get_transient( $k ) { return $GLOBALS['tcs_transients'][$k] ?? false; }
function set_transient( $k, $v, $ttl ) { $GLOBALS['tcs_transients'][$k] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['tcs_transients'][$k] ); }
function add_action( $h, $cb, $priority = 10, $args = 1 ) { $GLOBALS['tcs_hooks'][$h][] = $cb; }
function add_filter( $h, $cb, $priority = 10, $args = 1 ) { add_action( $h, $cb, $priority, $args ); }
function wp_next_scheduled( $h ) { return $GLOBALS['tcs_events'][$h] ?? false; }
function wp_schedule_single_event( $when, $h ) { $GLOBALS['tcs_events'][$h] = $when; return true; }
function wp_schedule_event( $when, $recurrence, $h ) { return wp_schedule_single_event( $when, $h ); }
function wp_clear_scheduled_hook( $h ) { unset( $GLOBALS['tcs_events'][$h] ); return 1; }
function as_next_scheduled_action( $h, $args, $group ) { return $GLOBALS['tcs_actions'][$h] ?? false; }
function as_schedule_single_action( $when, $h, $args, $group, $unique, $priority ) {
    if ( ! $GLOBALS['tcs_as_available'] ) return 0;
    if ( 'seo-ingeniero' !== $group || ! $unique ) throw new RuntimeException( 'Incorrect scheduler group or uniqueness' );
    $GLOBALS['tcs_actions'][$h] = $when; return 123;
}
function as_unschedule_all_actions( $h, $args, $group ) {
    if ( 'seo-ingeniero' !== $group ) throw new RuntimeException( 'Incorrect cleanup group' );
    unset( $GLOBALS['tcs_actions'][$h] );
}
function seo_process_supervisor_settings() { throw new RuntimeException( 'Obsolete supervisor consulted' ); }
function seo_process_supervisor_nudge() { throw new RuntimeException( 'Obsolete supervisor invoked' ); }
function seo_process_supervisor_schedule_backup() { throw new RuntimeException( 'Obsolete supervisor invoked' ); }
function seo_process_supervisor_managed_update() { throw new RuntimeException( 'Obsolete telemetry invoked' ); }
function wp_remote_get() { throw new RuntimeException( 'No network allowed' ); }
function wp_remote_post() { throw new RuntimeException( 'No network allowed' ); }
class SEO_Ingeniero_DB {
    public static $calls = 0;
    public static function maybe_install() { ++self::$calls; }
    public static function category_stats_map( $lesson ) { return array(); }
}
function tcs_workers_assert( $ok, $message ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
$root = dirname( __DIR__ );
require $root . '/includes/class-seo-managed-service-process.php';
require $root . '/includes/ingeniero/class-seo-ingeniero.php';
require $root . '/includes/ingeniero/class-seo-ingeniero-process.php';
require $root . '/includes/ojeador/class-ojeador-worker.php';
require $root . '/includes/ojeador/class-ojeador-process.php';
SEO_Ojeador_Worker::init();
SEO_Ojeador_Process::init();
foreach ( array( 'seo_process_supervisor_has_pending_work', 'seo_process_supervisor_manager_targets' ) as $hook ) {
    tcs_workers_assert( empty( $GLOBALS['tcs_hooks'][$hook] ), 'No obsolete supervisor registration' );
}
foreach ( array( 'seo_ingeniero_worker_tick', 'seo_ingeniero_editorial_refresh', 'seo_ingeniero_editorial_refresh_step', 'seo_ojeador_market_tick' ) as $hook ) {
    tcs_workers_assert( ! empty( $GLOBALS['tcs_hooks'][$hook] ), 'Native hook retained: ' . $hook );
}
tcs_workers_assert( false === SEO_Ingeniero::dispatch(), 'Idle worker does not schedule research' );
SEO_Ingeniero::save_state( array( 'enabled'=>1, 'status'=>'running', 'queue'=>array( 10, 11 ), 'cursor'=>1 ) );
tcs_workers_assert( SEO_Ingeniero::dispatch() && isset( $GLOBALS['tcs_actions']['seo_ingeniero_worker_tick'] ), 'Research dispatches through native Action Scheduler' );
tcs_workers_assert( SEO_Ingeniero::dispatch() && count( $GLOBALS['tcs_actions'] ) === 1, 'Native dispatch is idempotent' );
$GLOBALS['tcs_actions'] = array();
$GLOBALS['tcs_as_available'] = false;
tcs_workers_assert( SEO_Ingeniero::dispatch() && wp_next_scheduled( 'seo_ingeniero_worker_tick' ), 'WP-Cron fallback is independent' );
SEO_Ingeniero_Process::pause();
SEO_Ingeniero_Process::kick_editorial_refresh();
SEO_Ingeniero_Process::editorial_refresh();
tcs_workers_assert( 0 === SEO_Ingeniero_DB::$calls && ! wp_next_scheduled( SEO_Ingeniero_Process::EDITORIAL_REFRESH_STEP_HOOK ), 'Paused editorial never schedules or processes a batch' );
tcs_workers_assert( 1 === SEO_Ingeniero::state()['cursor'] && array( 10, 11 ) === SEO_Ingeniero::state()['queue'], 'Pause preserves research checkpoint' );
SEO_Ingeniero_Process::resume();
tcs_workers_assert( wp_next_scheduled( SEO_Ingeniero_Process::EDITORIAL_REFRESH_STEP_HOOK ), 'Resume schedules native editorial step' );
SEO_Ingeniero_Process::editorial_refresh();
$state = get_option( SEO_Ingeniero_Process::EDITORIAL_STATE_OPTION, array() );
tcs_workers_assert( ! empty( $state['complete'] ) && 1 === SEO_Ingeniero_DB::$calls && empty( $GLOBALS['tcs_transients'] ), 'Native editorial completes empty queue and releases lock' );
SEO_Ingeniero::stop();
tcs_workers_assert( ! wp_next_scheduled( 'seo_ingeniero_worker_tick' ) && 1 === SEO_Ingeniero::state()['cursor'], 'Stop clears only research schedule and preserves checkpoint' );
require $root . '/includes/class-taxocommerce-autotest-code.php';
$counts = array( 'php'=>array(), 'wordpress'=>array(), 'security'=>array() );
$scanned = 0;
foreach ( TaxoCommerce_Scrappers_Autotest_Code::files() as $file ) {
    if ( 0 === strpos( $file, 'tests/' ) ) continue;
    $result = TaxoCommerce_Scrappers_Autotest_Code::analyze( $file );
    foreach ( $counts as $group => $unused ) {
        $status = $result[$group]['status'];
        $counts[$group][$status] = ( $counts[$group][$status] ?? 0 ) + 1;
        tcs_workers_assert( 'fail' !== $status, $file . ': ' . $group );
    }
    ++$scanned;
}
tcs_workers_assert( $scanned > 0, 'Code Check inspected production PHP' );
echo 'PASS: native Scrappers scheduling/pause/stop; Code Check scanned ' . $scanned . ' PHP files: ' . json_encode( $counts ) . PHP_EOL;
