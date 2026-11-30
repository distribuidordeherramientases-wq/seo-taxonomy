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


// Verify complete local gettext catalogues, including multiline PO strings.
$catalog_root = dirname( __DIR__ ) . '/languages/taxocommerce-database';
$read_catalog = static function ( $path ) {
    $content = file_get_contents( $path );
    tcdb_header_assert( is_string( $content ), 'Readable catalogue ' . $path );
    $quoted = '"(?:[^"\x5c]|\x5c.)*"';
    $field = '(' . $quoted . '(?:\n' . $quoted . ')*)';
    preg_match_all( '/^msgid ' . $field . '\nmsgstr ' . $field . '$/m', $content, $entries, PREG_SET_ORDER );
    $decode = static function ( $field ) {
        $decoded = '';
        foreach ( explode( "\n", $field ) as $part ) {
            $value = json_decode( $part, true );
            tcdb_header_assert( is_string( $value ), 'Valid quoted gettext field' );
            $decoded .= $value;
        }
        return $decoded;
    };
    $map = array();
    foreach ( $entries as $entry ) {
        $id = $decode( $entry[1] );
        tcdb_header_assert( ! array_key_exists( $id, $map ), 'Unique gettext key' );
        $map[$id] = $decode( $entry[2] );
    }
    tcdb_header_assert( 379 === count( $map ) && 379 === preg_match_all( '/^msgid /m', $content ), '379 catalogue entries including metadata' );
    return $map;
};
$pot = $read_catalog( $catalog_root . '.pot' );
foreach ( array( 'es_ES', 'en_US', 'fr_FR', 'de_DE', 'nl_NL' ) as $locale ) {
    $po = $read_catalog( $catalog_root . '-' . $locale . '.po' );
    tcdb_header_assert( ! array_diff_key( $pot, $po ) && ! array_diff_key( $po, $pot ), 'POT/PO key parity ' . $locale );
    $raw = file_get_contents( $catalog_root . '-' . $locale . '.mo' );
    tcdb_header_assert( is_string( $raw ) && strlen( $raw ) >= 28, 'Readable MO ' . $locale );
    $hdr = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', $raw );
    tcdb_header_assert( 0x950412de === $hdr['magic'] && 379 === $hdr['count'], 'Valid MO header ' . $locale );
    $compiled = array();
    for ( $i = 0; $i < $hdr['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $raw, $hdr['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $raw, $hdr['translation'] + 8 * $i );
        $compiled[ substr( $raw, $id['offset'], $id['length'] ) ] = substr( $raw, $value['offset'], $value['length'] );
    }
    tcdb_header_assert( count( $compiled ) === count( $po ), 'MO key count ' . $locale );
    foreach ( $po as $id => $value ) {
        tcdb_header_assert( '' !== $value && ( $compiled[$id] ?? null ) === $value, 'PO/MO parity ' . $locale . ': ' . $id );
    }
    foreach ( array( 'Code Check', 'Errors to fix', 'Recommended action:', 'Version history and improvements' ) as $label ) {
        tcdb_header_assert( ! empty( $po[$label] ), 'Administrative label ' . $locale . ': ' . $label );
    }
}
echo "Database five gettext catalogues: POT/PO/MO parity passed.\n";
