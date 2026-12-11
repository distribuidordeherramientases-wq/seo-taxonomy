<?php
/** Independent CLI regression: retired supervisor and real plugin code scanner. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
function absint( $value ) { return abs( (int) $value ); }
function tcd_independent_expect( $ok, $message ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-autotest-code.php';
$files = array(
    'includes/class-tcd-academy.php' => array( 'add_action(self::CRON_HOOK', 'watchdog_running_process', 'admin_fallback_tick', 'TaxoCommerce_Dependiente_Load::begin()' ),
    'includes/class-tcd-continuous-training.php' => array( 'add_action( self::HOOK', 'wp_ajax_tcd_m12_step', 'next_batch_at', 'self::acquire()', 'self::commit()' ),
    'includes/interpreter/class-tcd-linguist.php' => array( 'tcd_original_linguista_worker', 'process_manager_slice', 'process_monitor_payload', 'schedule_worker', 'self::adapt_speed' ),
);
foreach ( $files as $file => $required ) {
    $source = file_get_contents( $root . '/' . $file );
    foreach ( array( 'seo_process_supervisor_', 'tcd_original_linguista_unused_', 'manager_nudge_unavailable', 'function supervisor_manager_targets', 'function manager_target_callback' ) as $old ) {
        tcd_independent_expect( false === strpos( $source, $old ), $file . ': retired reference ' . $old );
    }
    foreach ( $required as $needle ) {
        tcd_independent_expect( false !== strpos( $source, $needle ), $file . ': retained ' . $needle );
    }
}

$entry = file_get_contents( $root . '/taxocommerce-dependiente.php' );
$cpu = file_get_contents( $root . '/includes/class-tcd-cpu.php' );
$admin = file_get_contents( $root . '/includes/class-tcd-admin.php' );
$interpreter = file_get_contents( $root . '/includes/interpreter/class-tcd-interpreter-legacy.php' );
$log = file_get_contents( $root . '/includes/class-tcd-learning-log.php' );
tcd_independent_expect( false === strpos( $entry, 'class-tcd-cpu.php' ) && ! preg_match( '/\\b(?:class|function)\\s+/', $cpu ), 'old host CPU module is inert and not loaded' );
tcd_independent_expect( false !== strpos( $entry, 'includes/class-tcd-load.php' ), 'active adaptive load controller loaded' );
tcd_independent_expect( false === strpos( $admin, 'function render_interpreter(' ) && false !== strpos( $admin, 'M11 · Intérprete original y M12 · Actualización' ), 'only integrated current M11/M12 view remains' );
tcd_independent_expect( false === strpos( $interpreter, 'function render_tab(' ) && false !== strpos( $interpreter, 'function interpret(' ), 'retire only the old interpreter view' );
tcd_independent_expect( false === strpos( $log, 'function relative_path(' ) && false !== strpos( $entry, 'TaxoCommerce_Dependiente_Learning_Log::boot()' ), 'learning log retained' );
$pattern = '/\\b(?:TCD_CPU|render_interpreter)\\b|TaxoCommerce_Dependiente_Original_Interprete\\s*::\\s*render_tab\\b|TaxoCommerce_Dependiente_Learning_Log\\s*::\\s*relative_path\\b/';
foreach ( glob( dirname( $root ) . '/taxocommerce-*', GLOB_ONLYDIR ) ?: array( $root ) as $module ) {
    $filter = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator( $module, FilesystemIterator::SKIP_DOTS ),
        static function ( $item ) {
            return ! $item->isLink() && ( ! $item->isDir() || ! in_array( $item->getFilename(), array( 'tests', 'vendor', 'node_modules', '.git', '.github', 'languages' ), true ) );
        }
    );
    foreach ( new RecursiveIteratorIterator( $filter ) as $item ) {
        if ( ! $item->isFile() || ! in_array( strtolower( $item->getExtension() ), array( 'php', 'inc', 'js' ), true ) ) { continue; }
        $contents = file_get_contents( $item->getPathname() );
        tcd_independent_expect( false !== $contents && ! preg_match( $pattern, $contents ), 'retired code reference in ' . $item->getPathname() );
    }
}
echo "PASS: seven retired methods, integrated M11/M12, adaptive load and family reference scan.\n";
$counts = array( 'php' => array(), 'wordpress' => array(), 'security' => array() );
$scanned = 0;
foreach ( TaxoCommerce_Dependiente_Autotest_Code::files() as $file ) {
    if ( 0 === strpos( $file, 'tests/' ) ) { continue; }
    $result = TaxoCommerce_Dependiente_Autotest_Code::analyze( $file );
    foreach ( $counts as $group => $unused ) {
        $status = $result[ $group ]['status'];
        $counts[ $group ][ $status ] = ( $counts[ $group ][ $status ] ?? 0 ) + 1;
        tcd_independent_expect( 'fail' !== $status, $file . ': ' . $group );
    }
    ++$scanned;
}
tcd_independent_expect( $scanned > 0, 'Code Check inspected production files' );
echo 'PASS: Independent worker contracts; Code Check scanned ' . $scanned . ' PHP files: ' . json_encode( $counts ) . PHP_EOL;
