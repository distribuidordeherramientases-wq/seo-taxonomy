<?php
/**
 * Draft header schema regression; run: php tests/header-editor-smoke.php
 */
define( 'ABSPATH', __DIR__ );
function sanitize_key( $text ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $text ) ); }
function sanitize_text_field( $text ) { return strip_tags( $text ); }
function sanitize_textarea_field( $text ) { return strip_tags( $text ); }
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

$two_rows = TCT_Header_Editor::normalize( array(
    'columns' => array( 25, 50, 25 ),
    'second_row' => true,
    'second_columns' => array( 100 ),
    'separator_enabled' => true,
    'separator_color' => '#aabbcc',
    'blocks' => array( array( 'id' => 'menu-two', 'type' => 'menu', 'row' => 1, 'column' => 0, 'enabled' => true ) ),
) );
expect_header( $two_rows['second_row'] === true, 'second row enabled' );
expect_header( $two_rows['second_columns'] === array( 100 ), 'full width second row' );
expect_header( $two_rows['separator_color'] === '#aabbcc', 'divider color is stored' );
expect_header( $two_rows['blocks'][0]['row'] === 1, 'menu placed in second row' );
$legacy = TCT_Header_Editor::normalize( array(
    'columns' => array( 25, 50, 25 ),
    'blocks' => array( array( 'id' => 'legacy-menu', 'type' => 'menu', 'column' => 2, 'enabled' => true ) ),
) );
expect_header( $legacy['blocks'][0]['row'] === 0, 'legacy draft stays in first row' );
$invalid = TCT_Header_Editor::normalize( array(
    'second_row' => true,
    'second_columns' => array( 5, 95 ),
    'separator_enabled' => true,
    'separator_color' => 'javascript:alert(1)',
    'blocks' => array( array( 'id' => 'test', 'type' => 'menu', 'row' => 1, 'column' => 9, 'enabled' => true ) ),
) );
expect_header( $invalid['second_columns'] === array( 100 ), 'invalid width is rejected' );
expect_header( $invalid['separator_color'] === '#ffffff', 'invalid color is rejected' );
expect_header( $invalid['blocks'][0]['column'] === 0, 'second row column bounded' );
$enhanced = TCT_Header_Editor::normalize( array(
    'palette' => 'white',
    'blocks' => array(
        array( 'id' => 'flag-button', 'type' => 'button', 'row' => 0, 'column' => 1,
            'text' => 'España', 'url' => 'https://example.org/', 'image_id' => 45,
            'button_style' => 'image_text', 'icon' => 'flag_es', 'enabled' => true ),
        array( 'id' => 'contact-phone', 'type' => 'phone', 'text' => '+34 900 000 000', 'enabled' => true ),
        array( 'id' => 'contact-email', 'type' => 'email', 'text' => 'info@example.org', 'enabled' => true ),
        array( 'id' => 'custom-text', 'type' => 'text', 'text' => "Atención al cliente\nLunes a viernes", 'enabled' => true ),
    ),
) );
expect_header( $enhanced['palette'] === 'white', 'white palette saved' );
expect_header( count( $enhanced['blocks'] ) === 4, 'text and contact blocks kept' );
expect_header( $enhanced['blocks'][0]['button_style'] === 'image_text', 'button image style saved' );
expect_header( $enhanced['blocks'][0]['image_id'] === 45, 'button media attachment retained' );
expect_header( $enhanced['blocks'][0]['icon'] === 'flag_es', 'flag preset retained' );
expect_header( $enhanced['blocks'][1]['text'] === '+34 900 000 000', 'phone text retained' );
expect_header( strpos( $enhanced['blocks'][3]['text'], "\n" ) !== false, 'multiline free text retained' );
$unsafe = TCT_Header_Editor::normalize( array( 'blocks' => array(
    array( 'id' => 'x', 'type' => 'button', 'button_style' => 'javascript', 'icon' => '<script>', 'enabled' => true ),
) ) );
expect_header( $unsafe['blocks'][0]['button_style'] === 'text', 'invalid button style rejected' );
expect_header( $unsafe['blocks'][0]['icon'] === 'phone', 'invalid icon preset rejected' );
$embedded = TCT_Header_Editor::normalize( array(
    'blocks' => array(
        array( 'id' => 'external-search', 'type' => 'shortcode', 'text' => '[taxocommerce_dependiente_moderno]', 'enabled' => true ),
        array( 'id' => 'external-feature', 'type' => 'shortcode', 'text' => '[example_feature mode="compact"]', 'enabled' => true ),
    ),
) );
expect_header( count( $embedded['blocks'] ) === 2, 'existing shortcode blocks are retained' );
expect_header( $embedded['blocks'][0]['text'] === '[taxocommerce_dependiente_moderno]', 'Dependiente shortcode survives save' );
expect_header( $embedded['blocks'][1]['text'] === '[example_feature mode="compact"]', 'shortcode attributes survive save' );
$style_model = TCT_Style_Model::defaults();
expect_header( ! $style_model['parts']['header']['text_color'] && ! $style_model['parts']['footer']['text_color'], 'style controls default to off for both areas' );
$style_model = TCT_Style_Model::normalize( array(
    'parts' => array(
        'header' => array( 'text_color' => true, 'unknown_property' => true ),
        'footer' => array( 'text_color' => false ),
    ),
) );
expect_header( $style_model['parts']['header']['text_color'] && ! $style_model['parts']['footer']['text_color'], 'style controls can be enabled independently' );
expect_header( ! isset( $style_model['parts']['header']['unknown_property'] ), 'unknown style controls never enter model' );
$styled = TCT_Header_Editor::normalize( array(
    'blocks' => array(
        array( 'id' => 'styled', 'type' => 'title', 'text' => 'Título', 'style' => array( 'text_color' => '#123abc' ), 'enabled' => true ),
        array( 'id' => 'unsafe-style', 'type' => 'text', 'style' => array( 'text_color' => 'url(javascript:evil)', 'css' => 'position:fixed' ), 'enabled' => true ),
    ),
) );
expect_header( $styled['blocks'][0]['style']['text_color'] === '#123abc', 'valid block color survives draft normalization' );
expect_header( $styled['blocks'][1]['style'] === array(), 'unsafe and unknown CSS cannot be stored' );
expect_header( ! empty( TCT_Header_Editor::normalize( array( 'blocks' => array( array( 'id' => 'old', 'type' => 'title' ) ) ) )['blocks'] ), 'legacy drafts remain valid' );
echo "Header block editor schema: OK\n";
