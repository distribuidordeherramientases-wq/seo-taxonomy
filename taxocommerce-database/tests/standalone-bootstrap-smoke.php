<?php
/**
 * Offline regression: both Database headers are loaded at once.
 * No database connections or WordPress writes.
 */
if ( PHP_SAPI !== 'cli' ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ );
$GLOBALS['tcdb_header_actions'] = array();
$GLOBALS['tcdb_header_filters'] = array();
$GLOBALS['tcdb_header_styles'] = array();
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['tcdb_header_actions'][ $hook ][] = $callback; }
function add_filter( $hook, $callback ) { $GLOBALS['tcdb_header_filters'][ $hook ][] = $callback; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return $value; }
function __( $text, $domain = '' ) { return $text; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_url_raw( $value, $protocols = array() ) { return $value; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function determine_locale() { return 'es_ES'; }
function wp_register_style( $handle, $src, $deps, $version ) { $GLOBALS['tcdb_header_styles'][ $handle ] = true; }
function wp_enqueue_style( $handle ) {}
function wp_add_inline_style( $handle, $css ) {}
function get_file_data( $path, $fields, $context = '' ) {
    $source = file_get_contents( $path );
    $data = array();
    foreach ( $fields as $key => $field ) {
        $data[ $key ] = preg_match( '/^\s*\*\s*' . preg_quote( $field, '/' ) . ':\s*(.+)$/m', $source, $match ) ? trim( $match[1] ) : '';
    }
    return $data;
}
function tcdb_header_assert( $passed, $message ) {
    if ( ! $passed ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$root = dirname( __DIR__, 2 );
require $root . '/taxocommerce-database/includes/admin-branding.php';
require $root . '/taxocommerce-database-lite/includes/admin-branding.php';
foreach ( array(
    'taxocommerce-database' => 'TaxoCommerce Database',
    'taxocommerce-database-lite' => 'TaxoCommerce Database Lite',
    'taxocommerce-database-unrelated' => '',
    'taxocommerce-core' => '',
    'plugins' => '',
) as $page => $expected ) {
    $_GET['page'] = $page;
    $GLOBALS['tcdb_header_styles'] = array();
    ob_start();
    foreach ( $GLOBALS['tcdb_header_actions']['admin_notices'] as $callback ) {
        $callback();
    }
    $html = ob_get_clean();
    $count = '' === $expected ? 0 : 1;
    tcdb_header_assert( $count === substr_count( $html, '<header class="tc-family-hero">' ), 'Exactly the owning header: ' . $page );
    tcdb_header_assert( $count === substr_count( $html, '<details class="tc-family-history">' ), 'Only the owning history: ' . $page );
    if ( $count ) {
        tcdb_header_assert( false !== strpos( $html, '<h1>' . $expected . '</h1>' ), 'Correct edition title: ' . $page );
        $metadata = get_file_data( $root . '/' . $page . '/' . $page . '.php', array( 'version' => 'Version' ) );
        tcdb_header_assert( false !== strpos( $html, 'Versión ' . $metadata['version'] ), 'Correct edition version: ' . $page );
    }
    foreach ( $GLOBALS['tcdb_header_actions']['admin_enqueue_scripts'] as $callback ) {
        $callback();
    }
    tcdb_header_assert( $count === count( $GLOBALS['tcdb_header_styles'] ), 'Only the owning styles: ' . $page );
    $class = 'wp-admin';
    foreach ( $GLOBALS['tcdb_header_filters']['admin_body_class'] as $callback ) {
        $class = $callback( $class );
    }
    tcdb_header_assert( $count === substr_count( $class, 'tc-family-screen' ), 'Only the owning body class: ' . $page );
}
echo "PASS: Database and Database Lite have isolated headers, histories, versions and styles.\n";
