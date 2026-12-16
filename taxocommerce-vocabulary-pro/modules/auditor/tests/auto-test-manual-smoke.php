<?php
/**
 * Auditor Auto Test and Manual offline smoke. It runs the existing native parity
 * fixtures first, then checks admin contracts without WordPress or the filesystem.
 * Kept in tests/; excluded from all installed plugin packages.
 */
require __DIR__ . '/smoke.php';

define( 'DAY_IN_SECONDS', 86400 );
$GLOBALS['tca_hooks'] = array();
$GLOBALS['tca_options'] = array();
$GLOBALS['tca_written'] = 0;

function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['tca_filters'][$hook][] = $callback; return true; }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
    $GLOBALS['tca_hooks'][ $hook ][] = $callback;
}
function has_action( $hook ) { return ! empty( $GLOBALS['tca_hooks'][ $hook ] ); }
function do_action( $hook, ...$args ) {
    foreach ( $GLOBALS['tca_hooks'][ $hook ] ?? array() as $callback ) {
        call_user_func_array( $callback, $args );
    }
}
function wp_unslash( $value ) { return $value; }
function get_edit_post_link( $id, $context = '' ) { return '/wp-admin/post.php?post=' . absint( $id ) . '&action=edit'; }
function get_plugins() { return $GLOBALS['tca_plugins'] ?? array(); }
function is_plugin_active( $file ) { return ! empty( $GLOBALS['tca_active_plugins'][$file] ); }
function register_deactivation_hook( $file, $callback ) {}
function current_user_can( $permission ) { return 'manage_options' === $permission && ( $GLOBALS['tca_admin'] ?? true ); }
function post_type_exists( $type ) { return 'product' === $type; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function get_option( $name, $default = false ) { return $GLOBALS['tca_options'][ $name ] ?? $default; }
function update_option( $name, $value ) {
    ++$GLOBALS['tca_written'];
    return false;
}
function current_time( $format, $gmt = false ) { return '2026-10-31 22:30:00'; }
function get_transient( $name ) { return false; }
function wp_next_scheduled( $hook, $args = array() ) { return false; }
function get_current_user_id() { return 1; }
function admin_url( $path ) { return '/wp-admin/' . $path; }
function wp_nonce_url( $url, $action ) { return $url . '&_wpnonce=' . rawurlencode( $action ); }
// Autotest's new read-only sub-tabs use standard WordPress URL helpers.
function remove_query_arg( $key, $url = '/wp-admin/admin.php?page=taxocommerce-auditor' ) {
    return $url;
}
function add_query_arg( $key, $value = null, $url = '' ) {
    if ( is_array( $key ) ) {
        return ( $value ?: '/wp-admin/admin.php' ) . '?' . http_build_query( $key );
    }
    return ( $url ?: '/wp-admin/admin.php?page=taxocommerce-auditor' ) . '&' . rawurlencode( $key ) . '=' . rawurlencode( (string) $value );
}
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $message, $domain = '' ) { return $message; }
function wp_nonce_field( $action, $name = '_wpnonce' ) {
    echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="test">';
}
function submit_button( $label, $type = 'primary', $name = 'submit', $wrap = true ) {
    echo '<button type="submit">' . esc_html( $label ) . '</button>';
}
function wp_die( $message ) { throw new \RuntimeException( (string) $message ); }

require dirname( __DIR__ ) . '/taxocommerce-auditor.php';
\TaxoCommerce\Auditor\Plugin::boot();

use TaxoCommerce\Auditor\Auto_Test;
use TaxoCommerce\Auditor\Manual;
use TaxoCommerce\Auditor\Plugin;

verify( preg_match( '/^\\d+\\.\\d+\\.\\d+$/', Plugin::VERSION ) === 1, 'Plugin reports a valid semantic version' );
verify( false !== strpos( file_get_contents( dirname( __DIR__ ) . '/taxocommerce-auditor.php' ), 'Version: ' . Plugin::VERSION ), 'Version constant matches installed plugin header' );
verify( has_action( 'admin_post_' . Auto_Test::ACTION ), 'Auto Test action registered' );
verify( has_action( \TaxoCommerce\Auditor\Runner::HOOK ), 'Existing cron hook remains registered' );
verify( has_action( 'wp_ajax_taxocommerce_auditor_watch' ), 'Browser recovery AJAX hook registered' );
verify( count( Auto_Test::cases() ) === 16, '16 functional checks' );

$report = Auto_Test::run_suite();
verify( $report['totals']['pass'] === 15, 'All 15 safe checks pass with healthy fixtures' );
verify( $report['totals']['fail'] === 0 && $report['totals']['skip'] === 1, 'Destructive actions skipped, not passed' );
verify( count( $report['rows'] ) === 16, 'Every check emits one result' );
verify( $report['version'] === Plugin::VERSION && $report['ms'] >= 0, 'Timestamp/version/time reported' );
verify( $GLOBALS['tca_written'] === 0, 'No WordPress option mutated by suite' );

ob_start();
Auto_Test::render();
$auto = ob_get_clean();
verify( strpos( $auto, 'Ejecutar Autocheck' ) !== false, 'Auto Test renders run button' );
verify( strpos( $auto, 'taxocommerce_auditor_auto_nonce' ) !== false, 'Run form nonce present' );

ob_start();
Manual::render();
$manual = ob_get_clean();
foreach ( array(
    'Manual de usuario', 'Manual técnico', 'auditoría completa',
    'Productos', 'FAQs', 'JSON Lines', 'WP-Cron', 'manage_options', 'Auto Test',
) as $word ) {
    verify( strpos( $manual, $word ) !== false, 'Manual covers ' . $word );
}

$admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-admin.php' );
$navigation = file_get_contents( dirname( __DIR__, 3 ) . '/includes/class-tcv-pro-admin.php' );
verify( false !== strpos( $navigation, "'audit', 'auto-test'" ) && false !== strpos( $admin, 'TCV_Pro_Admin::navigation' ), 'Auto Test tab is in the shared navigation' );
verify( false !== strpos( $navigation, "'audit', 'manual'" ), 'Manual remains available in the shared navigation' );
verify( strpos( $admin, 'self::render_scope_controls( $selected )' ) !== false, 'Five legacy scope controls unchanged' );
verify( strpos( $admin, "'categories' === \$scope" ) !== false, 'Category-only report view still available' );

// The five scopes share one UI. They never require a manual next-batch click.
$controls = explode( 'public static function render()', explode( 'private static function render_scope_controls(', $admin )[1] )[0];
verify( false === strpos( $admin, 'taxocommerce_auditor_render_local_plan' ), 'No obsolete bulk enrichment launcher in the prioritized plan' );
verify( false !== strpos( $controls, 'taxocommerce_auditor_render_product_improvement' ), 'Bulk improvement remains available in product controls' );
verify( false !== strpos( $controls, 'taxocommerce_auditor_unified_product_controls' ) && strpos( $controls, 'if ( $unified )' ) < strpos( $controls, 'taxocommerce-auditor-workload' ), 'Unified products panel replaces duplicate product speed and start forms' );
verify( 1 === \TaxoCommerce\Auditor\Runner::sanitize_filters( 'products', array( 'rows'=>1 ) )['rows'] && 37 === \TaxoCommerce\Auditor\Runner::sanitize_filters( 'products', array( 'rows'=>37 ) )['rows'], 'Both modes accept the same bounded product sample sizes' );
verify( 25 === \TaxoCommerce\Auditor\Runner::sanitize_filters( 'products', array( 'rows'=>251 ) )['rows'], 'Oversized filtered audits remain bounded' );
$GLOBALS['tca_admin'] = false;
verify( false === \TaxoCommerce\Auditor\Runner::start_product_audit( false, array( 'mode'=>'full' ), 3 ), 'Shared read-only start requires administrator permission' );
$GLOBALS['tca_admin'] = true;
$GLOBALS['tca_options']['taxocommerce_auditor_state_products'] = array( 'status'=>'paused' );
verify( false === \TaxoCommerce\Auditor\Runner::start_product_audit( false, array( 'mode'=>'full' ), 3 ), 'Shared form cannot replace a paused audit' );
unset( $GLOBALS['tca_options']['taxocommerce_auditor_state_products'] );
verify( false !== strpos( $admin, 'taxocommerce_auditor_render_plan_action' ), 'Individual prioritized actions remain available' );
verify( false !== strpos( $admin, 'taxocommerce_auditor_report_views' ) && false !== strpos( $admin, 'taxocommerce_auditor_render_report_view' ), 'Authorized AI report extension contract remains unchanged' );
verify( false === strpos( $controls, "self::action_form( \$scope, 'step'" ), 'No manual next-batch button in any audit scope' );
verify( false !== strpos( $controls, "self::action_form( \$scope, 'pause'" ), 'Pause remains available to running scopes' );
verify( false !== strpos( $controls, "self::action_form( \$scope, 'resume'" ), 'Resume remains available to paused scopes' );
verify( false !== strpos( $controls, "if ( ! in_array( \$status, array( 'queued', 'running', 'paused', 'stopping' ), true ) )" ), 'A running, paused or stopping audit cannot offer another start button' );
verify( false !== strpos( $admin, 'self::enqueue_monitor();' ), 'The footer AJAX worker is enqueued by the admin hook' );
$render_boot = explode( 'private static function edit_url(', explode( 'public static function render()', $admin )[1] )[0];
verify( false !== strpos( $render_boot, 'self::enqueue_monitor();' ), 'Audit render re-enqueues the worker for custom Core menu hooks' );
verify( false !== strpos( $admin, 'private static $monitor_enqueued = false' ), 'The worker cannot be duplicated by two enqueue entry points' );

// All five scopes must have independent speeds and preserve existing batches.
$scopes = array_keys( \TaxoCommerce\Auditor\Runner::scopes() );
$workload = '\\TaxoCommerce\\Auditor\\Workload';
foreach ( $scopes as $scope ) {
    verify( 3 === $workload::speed( $scope ), 'Every scope defaults to normal speed' );
}
$size_previous = 0;
$delay_previous = PHP_INT_MAX;
$client_previous = PHP_INT_MAX;
foreach ( array( 1, 2, 3, 4, 5 ) as $speed ) {
    $GLOBALS['tca_options'][ $workload::OPTION ] = array( 'products' => $speed );
    $size = $workload::batch_size( 'products' );
    $delay = $workload::delay_seconds( 'products' );
    $client = $workload::client_delay_ms( 'products' );
    verify( $size > $size_previous && $size <= \TaxoCommerce\Auditor\Runner::BATCH_SIZE, 'Increasing speed raises bounded batch size' );
    verify( $delay < $delay_previous && $delay >= 12, 'Increasing speed lowers optional cron spacing' );
    verify( $client < $client_previous && $client >= 300, 'Increasing speed shortens independent browser chaining delay' );
    verify( $workload::budget_seconds( 'products' ) >= 1, 'Request budget remains bounded' );
    verify( 3 === $workload::speed( 'pages' ), 'Changing products never changes pages' );
    $size_previous = $size;
    $delay_previous = $delay;
    $client_previous = $client;
}
verify( ! $workload::set_speed( 'products', array( 5 ) ), 'Array input rejected' );
verify( ! $workload::set_speed( 'products', '6' ), 'Speed outside range rejected' );
verify( ! $workload::set_speed( 'unknown', '3' ), 'Unknown scope rejected' );
verify( $workload::set_speed( 'products', '2' ), 'Valid speed saved through the protected entry point' );
// The read-only test stub counts writes but does not persist them.
$GLOBALS['tca_options'][ $workload::OPTION ] = array( 'products' => 2 );
verify( 3 === $workload::speed( 'pages' ), 'Independent scope keeps its saved speed' );
verify( 12 === $workload::effective_batch_size( 'products' ), 'Legacy audit starts conservatively under a 90-record speed ceiling' );
verify( 4 === $workload::effective_batch_size( 'products', array( 'adaptive_batch_size' => 4 ) ), 'Adaptive cap persists without resetting the cursor' );
verify( 90 === $workload::effective_batch_size( 'products', array( 'adaptive_batch_size' => 500 ) ), 'Adaptive cap never exceeds level-two speed' );
verify( 1 === $workload::effective_batch_size( 'products', array( 'adaptive_batch_size' => 0 ) ), 'Adaptive cap never becomes zero' );
verify( 7 === $workload::adjusted_batch_size( 'products', 5, 200, 25, 5 ), 'Fast PHP batch grows within selected maximum' );
verify( 6 === $workload::adjusted_batch_size( 'products', 10, 3000, 35, 10 ), 'Slow batch reduces work when budget is reached' );
verify( 6 === $workload::adjusted_batch_size( 'products', 10, 200, 85, 10 ), 'Memory pressure reduces work despite fast response' );
verify( 7 === $workload::adjusted_batch_size( 'products', 7, 200, 20, 0 ), 'No-progress batch cannot accelerate' );
verify( 6 === $workload::adjusted_batch_size( 'products', 10, 200, 25, 10, 2800 ), 'Heavy PHP CPU reduces load even when wall time is low' );
verify( 13 === $workload::adjusted_batch_size( 'products', 10, 200, 25, 10, 100 ), 'Low PHP CPU permits gradual acceleration' );
verify( null === $workload::process_cpu_ms() || is_int( $workload::process_cpu_ms() ), 'Optional CPU measurement is typed and non-destructive' );
$GLOBALS['tca_options'][ $workload::OPTION ] = array( 'products' => 5 );
verify( 500 === $workload::batch_size( 'products' ), 'Level five supports up to 500 objects' );
verify( 63 === $workload::effective_batch_size( 'products' ), 'Level five begins with a memory-safe 63-object query' );
$GLOBALS['tca_options'][ $workload::OPTION ] = array( 'products' => 2 );
verify( 3 === $workload::speed( 'pages' ), 'Adaptive calculations do not affect other scopes' );
$runner_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-runner.php' );
verify( strpos( $runner_source, '$processed_batch' ) !== false, 'Category offset tracks only processed objects under time budgets' );
verify( strpos( $runner_source, '$requested_batch' ) !== false, 'Completion compares the batch limit captured before fetching' );
verify( false !== strpos( $runner_source, "Workload::effective_batch_size( \$scope, \$state )" ), 'Runner applies per-scope adaptive batch cap' );
verify( false !== strpos( $runner_source, "Workload::adjusted_batch_size(" ), 'Runner adjusts the next batch after the previous one' );
verify( false !== strpos( $runner_source, "Workload::memory_pressure_percent()" ), 'Runner uses PHP memory pressure as a safety signal' );
verify( false !== strpos( $runner_source, "Workload::process_cpu_ms()" ), 'Runner measures PHP CPU time for each batch' );
verify( false !== strpos( $runner_source, "'last_batch_duration_ms'" ), 'Runner stores real batch duration for progress' );
verify( strpos( $admin, "wp_nonce_field( 'taxocommerce_auditor_action_' . \$scope )" ) !== false, 'Workload uses existing scope-specific nonce' );
verify( strpos( $admin, 'Workload::set_speed( $scope, $raw_speed )' ) !== false, 'Workload update routes through validated controls' );

// Cron recovery must respect per-scope speed, preserve cursor and never run paused scopes.
$runner = '\\TaxoCommerce\\Auditor\\Runner';
$now = time();
$GLOBALS['tca_options']['taxocommerce_auditor_state_products'] = array(
    'status' => 'running', 'processed' => 200, 'total' => 28426,
    'cursor' => 200, 'started_timestamp' => $now - 300,
    'last_batch_timestamp' => $now - 120,
);
$GLOBALS['tca_options']['taxocommerce_auditor_state_categories'] = array(
    'status' => 'queued', 'processed' => 0, 'total' => 450,
    'cursor' => 0, 'started_timestamp' => $now - 300,
);
verify( $runner::browser_batch_due( 'products' ), 'Stalled product audit can be rescued' );
verify( $runner::browser_batch_due( 'categories' ), 'Stalled category audit can be rescued independently' );
$progress = $runner::progress( 'products' );
verify( 200 === $progress['processed'] && 28426 === $progress['total'], 'Progress preserves the live 200/28426 state' );
verify( 0 === $runner::progress( 'categories' )['processed'], 'Category scope starts at its own cursor' );
verify( 60 === $progress['speed_delay_seconds'], 'Optional WP-Cron keeps the configured product speed' );
verify( 3500 === $progress['client_delay_ms'], 'Chained AJAX uses its own level-two delay, independently of WP-Cron' );
verify( 3000 === $progress['batch_budget_ms'], 'Browser receives the selected server-side budget' );
verify( 12 === $progress['effective_batch_size'], 'Progress exposes the conservative level-two adaptive cap' );
verify( 0 === $progress['batch_duration_ms'], 'Existing audit without telemetry remains compatible' );
verify( null === $progress['batch_cpu_ms'], 'Existing audit has no fictional CPU reading' );
verify( 0 === $progress['next_event_timestamp'], 'Missing WP-Cron event is diagnosed without a fatal error' );
verify( false === $runner::browser_batch_due( 'unknown' ), 'Unknown scope cannot execute work' );
$GLOBALS['tca_options']['taxocommerce_auditor_state_products']['last_batch_timestamp'] = $now;
verify( ! $runner::browser_batch_due( 'products' ), 'Browser cannot bypass the minimum inter-batch delay' );
$GLOBALS['tca_options']['taxocommerce_auditor_state_products']['status'] = 'paused';
verify( ! $runner::browser_batch_due( 'products' ), 'Pausing prevents browser-triggered work' );
verify( false !== strpos( $runner_source, 'add_option( $worker_option' ), 'Cron and browser share an atomic worker lock' );
verify( false !== strpos( $runner_source, 'delete_option( $worker_option )' ), 'Worker lock is released on exit' );
verify( false !== strpos( $admin, "check_ajax_referer( 'taxocommerce_auditor_watch', 'nonce' )" ), 'Browser recovery verifies nonce' );
$watch_handler = explode( 'public static function handle_action()', explode( 'public static function handle_watch()', $admin )[1] )[0];
verify( false !== strpos( $watch_handler, 'Runner::run_batch( $scope );' ), 'Every authenticated browser request executes one bounded batch' );
verify( false === strpos( $watch_handler, 'browser_batch_due' ), 'Browser worker never waits for WP-Cron due timestamp' );
verify( false !== strpos( $watch_handler, 'batch_processed' ), 'Chaining receives actual batch progress' );
verify( false !== strpos( $watch_handler, "wp_create_nonce( 'taxocommerce_auditor_watch' )" ), 'Long scans renew authenticated AJAX nonce' );
verify( false !== strpos( $admin, "self::guard();" ), 'Browser recovery checks administrator capabilities' );
$browser = file_get_contents( dirname( __DIR__ ) . '/assets/admin-watch.js' );
verify( false !== strpos( $browser, 'nextDelay = Math.min(60000,' ), 'Failed AJAX requests back off' );
verify( false !== strpos( $browser, 'schedule(nextDelay)' ), 'Next browser batch follows the response' );
verify( false !== strpos( $browser, 'data.client_delay_ms' ), 'Browser speed, not WP-Cron delay, governs the next batch' );
verify( false !== strpos( $browser, 'data.batch_duration_ms' ), 'Adaptive browser pacing reads real PHP batch duration' );
verify( false !== strpos( $browser, 'data.memory_pressure_percent' ), 'Adaptive browser pacing reads the PHP memory signal' );
verify( false !== strpos( $browser, 'data.batch_cpu_ms' ), 'Browser pacing reads measured PHP CPU time' );
verify( false === strpos( $admin, "'disabled' => __( 'WP-Cron" ), 'Auditor panel does not localize Cron warnings' );
verify( false === strpos( $browser, 'data.cron_disabled' ) && false === strpos( $browser, 'data.cron_overdue' ), 'UI never warns about irrelevant cron status' );
verify( false === strpos( $browser, 'data.speed_delay_seconds' ), 'Browser never waits for WP-Cron interval' );
verify( false !== strpos( $browser, "data.status === 'completed'" ), 'Completed audits automatically refresh the report' );
$code_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-taxocommerce-autotest-code.php' );
$code_assets = explode( 'public static function speeds()', explode( 'public static function assets(', $code_source )[1] )[0];
verify( false === strpos( $code_assets, '$_GET' ), 'Code Check assets do not inspect GET without nonce' );

echo "Auditor Auto Test and Manual offline smoke passed.\n";


// Actual report route: absence and authorization must not expose the extension.
$report_fixture = array(
    'scope' => 'products', 'processed' => 1, 'scope_kpis' => array(),
    'findings_sample' => array( array(
        'entity_type' => 'product', 'entity_id' => 42, 'title' => 'Fixture product',
        'code' => 'product_missing_title', 'evidence' => 'Persisted evidence', 'priority' => 'P1',
    ) ),
);
$GLOBALS['tca_options']['taxocommerce_auditor_report_products'] = $report_fixture;
$GLOBALS['tca_options']['taxocommerce_auditor_report_categories'] = array( 'scope' => 'categories', 'processed' => 1, 'scope_kpis' => array() );
$render_report = new ReflectionMethod( 'TaxoCommerce\\Auditor\\Admin', 'render_report' );
$render_report->setAccessible( true );
$render_fixture = static function ( $scope, $view ) use ( $render_report ) {
    $_GET['auditor_view'] = $view;
    ob_start();
    try {
        $render_report->invoke( null, $scope );
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$before = $GLOBALS['tca_options'];
$writes = $GLOBALS['tca_written'];
$native = $render_fixture( 'products', 'ai' );
verify( false !== strpos( $native, 'view=summary' ) && false !== strpos( $native, 'taxocommerce_auditor_export_products_summary' ), 'native summary includes scoped nonce export' );
verify( false !== strpos( $render_fixture( 'products', 'quality' ), 'taxocommerce_auditor_export_products_quality' ), 'quality view has its own nonce export' );
verify( false === strpos( $native, 'auditor_view=ai' ) && false !== strpos( $native, 'Resumen del último análisis' ), 'Without AI, forged extension URL falls back to native summary' );
verify( false !== strpos( $render_fixture( 'categories', 'summary' ), 'Reequilibrio' ), 'Category report views remain native' );
add_filter( 'taxocommerce_auditor_report_views', static function ( $views, $scope ) {
    if ( 'products' === $scope ) {
        $views['example'] = 'Generic example';
        $views['summary'] = 'Invalid override';
        $views['Bad slug'] = 'Invalid slug';
    }
    return $views;
}, 10, 2 );
add_action( 'taxocommerce_auditor_render_report_view', static function ( $view, $scope, $report ) {
    if ( 'example' === $view && 'products' === $scope ) {
        echo esc_html( $report['findings_sample'][0]['evidence'] );
    }
}, 10, 3 );
$example = $render_fixture( 'products', 'example' );
verify( false !== strpos( $example, 'Generic example' ) && false !== strpos( $example, 'Persisted evidence' ), 'Generic registered extension receives the same stored report' );
verify( false === strpos( $example, 'Invalid override' ) && false === strpos( $example, 'Invalid slug' ), 'Extensions cannot replace native views or register malformed IDs' );
verify( false !== strpos( $render_fixture( 'products', array( 'ai' ) ), 'Resumen del último análisis' ), 'Malformed report view safely falls back' );
$GLOBALS['tca_admin'] = false;
try {
    $render_fixture( 'products', 'example' );
    verify( false, 'Non-admin must not render report extensions' );
} catch ( RuntimeException $error ) {
    verify( false !== strpos( $error->getMessage(), 'permisos' ), 'Non-admin blocked before report rendering' );
}
$GLOBALS['tca_admin'] = true;

// Cross-plugin regression in the repository; standalone packages need no AI files.
$ai_root = dirname( __DIR__, 2 ) . '/taxocommerce-ai';
if ( is_readable( $ai_root . '/includes/class-tcai-auditor-integration.php' ) ) {
    require_once $ai_root . '/includes/class-tcai-engine.php';
    require_once $ai_root . '/includes/class-tcai-auditor-integration.php';
    $owner = TCAI_Auditor_Integration::OWNER;
    $GLOBALS['tca_plugins'] = array( $owner => array( 'Name' => 'Auditor', 'Version' => Plugin::VERSION ) );
    $GLOBALS['tca_active_plugins'][$owner] = true;
    TCAI_Auditor_Integration::register();
    verify( false === strpos( $render_fixture( 'products', 'ai' ), 'auditor_view=ai' ), 'Active AI without Auditor authorization stays hidden' );
    $GLOBALS['tca_options'][TCAI_Engine::ENABLED] = array( $owner => true );
    $authorized = $render_fixture( 'products', 'ai' );
    verify( false !== strpos( $authorized, 'Recomendaciones IA' ) && false !== strpos( $authorized, 'Persisted evidence' ) && false !== strpos( $authorized, 'post=42' ), 'Authorized actual AI view preserves evidence and edit link' );
    verify( false === strpos( $render_fixture( 'categories', 'ai' ), 'auditor_view=ai' ), 'AI view never appears outside products' );
    $GLOBALS['tca_active_plugins'][$owner] = false;
    verify( false === strpos( $render_fixture( 'products', 'ai' ), 'auditor_view=ai' ), 'Inactive Auditor cannot expose AI view' );
    $GLOBALS['tca_active_plugins'][$owner] = true;
    unset( $GLOBALS['tca_options'][TCAI_Engine::ENABLED] );
    verify( false === strpos( $render_fixture( 'products', 'ai' ), 'auditor_view=ai' ), 'Revoking authorization immediately removes the direct route' );
}
verify( $before === $GLOBALS['tca_options'] && $writes === $GLOBALS['tca_written'], 'Reading reports and recommendations changes no persisted data' );
unset( $_GET['auditor_view'] );
echo "Auditor report extension regression passed.\n";

require __DIR__ . '/i18n-catalog-smoke.php';
