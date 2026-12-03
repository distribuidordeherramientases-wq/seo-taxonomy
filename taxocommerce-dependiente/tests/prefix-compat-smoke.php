<?php
/** Verify real plugin bootstrap and the two optional legacy integration names. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
$GLOBALS['tcd_fixture_actions'] = array();
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
    $GLOBALS['tcd_fixture_actions'][ $hook ][] = $callback;
    return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { return add_action( $hook, $callback, $priority, $args ); }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function register_activation_hook( $file, $callback ) { return add_action( 'fixture_activation', $callback ); }
function register_deactivation_hook( $file, $callback ) { return add_action( 'fixture_deactivation', $callback ); }
require dirname( __DIR__ ) . '/taxocommerce-dependiente.php';
try {
    if ( ! is_a( 'TCD_Academy', TaxoCommerce_Dependiente_Academy::class, true ) || ! is_callable( array( 'TCD_Academy', 'state' ) ) ) {
        throw new RuntimeException( 'System Check compatibility alias lost' );
    }
    if ( ! is_a( 'TCD_Feedback', TaxoCommerce_Dependiente_Feedback::class, true ) || ! is_callable( array( 'TCD_Feedback', 'stats' ) ) ) {
        throw new RuntimeException( 'Auditor compatibility alias lost' );
    }
    if ( 'tcd_learning_tick' !== TCD_Academy::CRON_HOOK || 'tcd_learning_state' !== TCD_Academy::STATE
        || 'tcd_continuous_training_tick' !== TaxoCommerce_Dependiente_Continuous_Training::HOOK ) {
        throw new RuntimeException( 'Durable option or cron contract changed' );
    }
    TaxoCommerce_Dependiente_M12_Diagnostics::boot();
    if ( empty( $GLOBALS['tcd_fixture_actions']['admin_post_taxocommerce_dependiente_m12_diagnostics'] ) ) {
        throw new RuntimeException( 'M12 export route missing' );
    }
    echo "PASS: real Dependiente bootstrap, System Check/Auditor aliases, durable cron/state contracts and diagnostics route.\n";
} catch ( Throwable $error ) {
    fwrite( STDERR, 'FAIL Dependiente prefix compatibility: ' . $error->getMessage() . PHP_EOL ); exit( 1 );
}
