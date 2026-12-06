<?php
/**
 * Draft header schema regression; run: php tests/header-editor-smoke.php
 */
define( 'ABSPATH', __DIR__ );
function sanitize_key( $text ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $text ) ); }
function sanitize_text_field( $text ) { return strip_tags( $text ); }
function esc_url_raw( $url ) { return filter_var( $url, FILTER_VALIDATE_URL ) ? $url : ''; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#[a-fA-F0-9]{6}$/', $color ) ? $color : null; }
require_once dirname( __DIR__ ) . '/includes/class-tct-header-editor.php';
function expect_header( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$defaults = TCT_Header_Editor::defaults();
expect_header( count( $defaults['columns'] ) === 3, 'three default columns' );
expect_header( array_sum( $defaults['columns'] ) === 100, 'valid default widths' );
$dirty = array(
    'palette' => 'bad-palette',
    'columns' => array( 5, 95 ),
    'blocks' => array(
        array( 'id' => 'x', 'type' => 'title', 'column' => 999, 'text' => '<script>alert(1)</script>Cabecera', 'enabled' => true ),
        array( 'id' => 'x', 'type' => 'cart', 'column' => 0 ),
        array( 'id' => 'bad', 'type' => 'php', 'column' => 0 ),
    ),
);
$clean = TCT_Header_Editor::normalize( $dirty );
expect_header( $clean['palette'] === 'blue', 'palette allowlist' );
expect_header( count( $clean['columns'] ) === 3, 'invalid widths rejected' );
expect_header( count( $clean['blocks'] ) === 1, 'unknown and duplicate blocks rejected' );
expect_header( $clean['blocks'][0]['column'] === 2, 'column bounds' );
expect_header( strpos( $clean['blocks'][0]['text'], '<script>' ) === false, 'text sanitized' );
$custom = TCT_Header_Editor::normalize( array(
    'columns' => array( 35, 65 ),
    'palette' => 'green',
    'blocks' => array( array( 'id' => 'search-2', 'type' => 'search', 'column' => 1, 'enabled' => true ) ),
) );
expect_header( $custom['columns'] === array( 35, 65 ), 'valid custom widths' );
expect_header( $custom['palette'] === 'green', 'custom palette' );
expect_header( TCT_Header_Editor::market( 'unknown' ) === 'ES', 'market isolation' );
$images = TCT_Header_Editor::normalize( array(
    'columns' => array( 40, 60 ),
    'blocks' => array(
        array( 'id' => 'logo-one', 'type' => 'logo', 'column' => 1, 'image_id' => 123, 'enabled' => true ),
        array( 'id' => 'image-one', 'type' => 'image', 'column' => 0, 'image_id' => 456, 'enabled' => true ),
    ),
) );
expect_header( $images['blocks'][0]['image_id'] === 123, 'logo attachment survives normalization' );
expect_header( $images['blocks'][0]['column'] === 1, 'relocated logo column survives normalization' );
expect_header( $images['blocks'][1]['image_id'] === 456, 'image attachment survives normalization' );
expect_header( $images['blocks'][1]['column'] === 0, 'relocated image column survives normalization' );

echo "Header block editor schema: OK\n";
