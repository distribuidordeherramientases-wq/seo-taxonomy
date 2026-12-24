<?php
/**
 * Static regression for Accounting admin documentation.
 *
 * Run: php tests/admin-documentation-smoke.php
 */
$root = dirname( __DIR__ );
$main = file_get_contents( $root . '/taxocommerce-accounting.php' );
$guides = file_get_contents( $root . '/includes/admin-guides.php' );
$history = file_get_contents( $root . '/CHANGELOG.md' );
$readme = file_get_contents( $root . '/readme.txt' );
$checks = array(
    'stable version' => strpos( $readme, 'Stable tag: 0.1.39' ) !== false && strpos( $main, "define( 'TCA_VERSION', '0.1.39' )" ) !== false,
    'header and release history' => strpos( $main, 'tca-family-hero' ) !== false && strpos( $main, "'CHANGELOG.md'" ) !== false,
    'manual routing' => strpos( $main, "'technical' => 'Technical manual'" ) !== false && strpos( $main, 'tca_render_technical_manual();' ) !== false,
    'existing autocheck' => strpos( $main, "'autocheck' === " ) !== false && strpos( $main, 'tca_autocheck( $rows )' ) !== false,
    'documented controls' => strpos( $guides, 'tca_render_user_manual' ) !== false && strpos( $guides, 'tca_render_technical_manual' ) !== false && strpos( $guides, 'Treasury' ) !== false,
    'release history updated' => strpos( $history, '0.1.38' ) !== false,
    'no obsolete correction advice' => strpos( $main, 'corrections need a new adjustment record in a later version' ) === false,
);
foreach ( $checks as $name => $passed ) {
    echo ( $passed ? 'PASS' : 'FAIL' ) . ': ' . $name . PHP_EOL;
}
if ( in_array( false, $checks, true ) ) {
    exit( 1 );
}
