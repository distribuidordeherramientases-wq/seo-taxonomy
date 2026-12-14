<?php
/**
 * Regression for System Check's standalone boot and single family banner.
 *
 * Run: php taxocommerce-system-check/tests/standalone-bootstrap-smoke.php
 * Static structural preflight: runtime UAT still requires WordPress.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
$base = dirname( __DIR__ );
$entry = file_get_contents( $base . '/taxocommerce-system-check.php' );
$branding = file_get_contents( $base . '/includes/admin-branding.php' );
if ( false === $entry || false === $branding ) {
    fwrite( STDERR, "Cannot read System Check sources.\n" );
    exit( 1 );
}
$checks = array(
    'The engine must not depend on the legacy plugin folder existing' =>
        false === strpos( $entry, '$legacy_installed' )
        && false === strpos( $entry, "WP_PLUGIN_DIR . '/seo-taxonomy/seo-taxonomy.php'" ),
    'An active legacy runtime, not an installed folder, owns seo_* functions' =>
        false !== strpos( $entry, "function_exists( 'seo_server_status' )" ),
    'The standalone bundled engine loads when no legacy runtime is active' =>
        false !== strpos( $entry, 'if ( ! $legacy_active ) {' )
        && false !== strpos( $entry, "'seo-system-server-status.php'" )
        && false !== strpos( $entry, 'require_once $path;' ),
    'When legacy SEO is active but omits Server Status, load only its missing server module' =>
        false !== strpos( $entry, "if ( \$legacy_active && ! function_exists( 'seo_server_status' ) ) {" )
        && false !== strpos( $entry, 'require_once $server_module;' )
        && false !== strpos( $entry, 'seo-system-server-status.php' ),
    'The family banner is rendered exactly once by shared branding' =>
        1 === substr_count( $branding, '<header class="tc-family-hero">' )
        && false === strpos( $entry, 'tcc-page-header__eyebrow' )
        && false === strpos( $entry, '<header class="tcc-page-header">' ),
    'System diagnostics and existing tabs remain reachable' =>
        false !== strpos( $entry, 'taxocommerce_system_check_server_screen();' )
        && false !== strpos( $entry, 'taxocommerce_system_check_render_tabs( $tab );' )
        && false !== strpos( $entry, "seo_server_status();" ),
    'Plugin version and readme are aligned' =>
        preg_match( '/\\* Version: ([0-9]+\\.[0-9]+\\.[0-9]+)/', $entry, $header_version )
        && preg_match( "/define\\( 'TAXOCOMMERCE_SYSTEM_CHECK_VERSION', '([0-9]+\\.[0-9]+\\.[0-9]+)' \\);/", $entry, $constant_version )
        && preg_match( '/Stable tag: ([0-9]+\\.[0-9]+\\.[0-9]+)/', file_get_contents( $base . '/readme.txt' ), $stable_version )
        && $header_version[1] === $constant_version[1]
        && $header_version[1] === $stable_version[1],
);
foreach ( $checks as $name => $ok ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $name . "\n" );
        exit( 1 );
    }
    echo 'PASS: ' . $name . "\n";
}
echo "System Check standalone/bootstrap regression passed.\n";

// Exercise checkout preflight in an isolated PHP process.
$checkout_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/checkout-preflight-smoke.php' ), $checkout_status );
if ( 0 !== $checkout_status ) exit( $checkout_status );

$rehearsal_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/checkout-rehearsal-smoke.php' ), $rehearsal_status );
if ( 0 !== $rehearsal_status ) exit( $rehearsal_status );

$coherence_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/coherence-auto-smoke.php' ), $coherence_status );
if ( 0 !== $coherence_status ) exit( $coherence_status );

$coherence_recovery_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/coherence-recovery-smoke.php' ), $coherence_recovery_status );
if ( 0 !== $coherence_recovery_status ) exit( $coherence_recovery_status );

$coherence_browser_status = 1;
passthru( 'node ' . escapeshellarg( __DIR__ . '/coherence-recovery-browser-smoke.js' ), $coherence_browser_status );
if ( 0 !== $coherence_browser_status ) exit( $coherence_browser_status );

$storage_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/storage-cleanup-smoke.php' ), $storage_status );
if ( 0 !== $storage_status ) exit( $storage_status );

$inventory_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/storage-inventory-smoke.php' ), $inventory_status );
if ( 0 !== $inventory_status ) exit( $inventory_status );
passthru( 'node --check ' . escapeshellarg( $base . '/assets/storage-inventory.js' ), $inventory_status );
if ( 0 !== $inventory_status ) exit( $inventory_status );
passthru( 'node ' . escapeshellarg( __DIR__ . '/storage-inventory-browser-smoke.js' ), $inventory_status );
if ( 0 !== $inventory_status ) exit( $inventory_status );

$rotation_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/log-rotation-smoke.php' ), $rotation_status );
if ( 0 !== $rotation_status ) exit( $rotation_status );

$unused_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/unused-code-smoke.php' ), $unused_status );
if ( 0 !== $unused_status ) exit( $unused_status );

$unused_i18n_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/unused-code-i18n-smoke.php' ), $unused_i18n_status );
if ( 0 !== $unused_i18n_status ) exit( $unused_i18n_status );

// Exercise the plugin's own functionality and code-check engines as well.
foreach ( array( 'manual-policy-smoke.php', 'auto-test-guide-smoke.php', 'code-check-smoke.php' ) as $tcs_test ) {
    $tcs_status = 1;
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $tcs_test ), $tcs_status );
    if ( 0 !== $tcs_status ) {
        exit( $tcs_status );
    }
}

foreach ( array( 'semantic-index-smoke.php', 'mysql-snapshot-smoke.php' ) as $tcs_test ) {
    $tcs_status = 1;
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $tcs_test ), $tcs_status );
    if ( 0 !== $tcs_status ) exit( $tcs_status );
}
