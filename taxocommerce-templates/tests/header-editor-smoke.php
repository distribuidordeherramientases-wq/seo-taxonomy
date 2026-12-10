<?php
/**
 * Draft header schema regression; run: php tests/header-editor-smoke.php
 */
define( 'ABSPATH', __DIR__ );
function __( $text, $domain = '' ) { return $text; }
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
expect_header( ! $style_model['types']['text']['properties']['text_color'], 'style controls default off for shared Text type' );
$style_model = TCT_Style_Model::normalize( array(
    'parts' => array(
        'header' => array( 'text_color' => true, 'unknown_property' => true ),
        'footer' => array( 'text_color' => false ),
    ),
) );
expect_header( $style_model['types']['text']['properties']['text_color'], 'legacy per-area color control is upgraded to shared Text type' );
expect_header( ! isset( $style_model['types']['text']['properties']['unknown_property'] ), 'unknown style controls never enter model' );
$styled = TCT_Header_Editor::normalize( array(
    'blocks' => array(
        array( 'id' => 'styled', 'type' => 'title', 'text' => 'Título', 'style' => array( 'text_color' => '#123abc' ), 'enabled' => true ),
        array( 'id' => 'unsafe-style', 'type' => 'text', 'style' => array( 'text_color' => 'url(javascript:evil)', 'css' => 'position:fixed' ), 'enabled' => true ),
    ),
) );
expect_header( $styled['blocks'][0]['style']['text_color'] === '#123abc', 'valid block color survives draft normalization' );
expect_header( $styled['blocks'][1]['style'] === array(), 'unsafe and unknown CSS cannot be stored' );
expect_header( ! empty( TCT_Header_Editor::normalize( array( 'blocks' => array( array( 'id' => 'old', 'type' => 'title' ) ) ) )['blocks'] ), 'legacy drafts remain valid' );

$model = TCT_Style_Model::defaults();
expect_header( 3 === $model['version'], 'multi-type style model schema version' );
expect_header( ! $model['types']['text']['properties']['text_color'], 'new installations do not silently change text styling' );
$legacy_model = TCT_Style_Model::normalize( array(
    'parts' => array( 'header' => array( 'text_color' => true ), 'footer' => array( 'text_color' => false ) ),
) );
expect_header( $legacy_model['types']['text']['properties']['text_color'], 'v1 Header text color migrates to the shared Text model' );
expect_header( ! $legacy_model['types']['text']['properties']['font_size'], 'new controls remain off on migration' );
expect_header( TCT_Style_Model::type_for_block( 'title' ) === 'text', 'title uses shared text model' );
expect_header( TCT_Style_Model::type_for_block( 'tagline' ) === 'text', 'subtitle uses shared text model' );
expect_header( TCT_Style_Model::type_for_block( 'button' ) === 'button', 'buttons have their own editable style model' );
$styled = TCT_Header_Editor::normalize( array(
    'blocks' => array(
        array( 'id' => 'title-unique', 'type' => 'title', 'enabled' => true, 'style' => array( 'font_size' => 32, 'text_color' => '#123abc', 'font_family' => 'Georgia' ) ),
        array( 'id' => 'subtitle-unique', 'type' => 'tagline', 'enabled' => true, 'style' => array( 'font_size' => 18, 'text_color' => '#abcdef' ) ),
        array( 'id' => 'attack', 'type' => 'text', 'enabled' => true, 'style' => array( 'font_family' => 'url(javascript:evil)', 'font_size' => 9000, 'background_color' => 'expression(x)', 'css' => 'position:fixed' ) ),
    ),
) );
expect_header( $styled['blocks'][0]['style']['font_size'] === 32, 'title retains per-ID size' );
expect_header( $styled['blocks'][1]['style']['font_size'] === 18, 'subtitle retains independent size' );
expect_header( $styled['blocks'][0]['style']['text_color'] === '#123abc' && $styled['blocks'][1]['style']['text_color'] === '#abcdef', 'distinct IDs retain distinct colors' );
expect_header( $styled['blocks'][2]['style'] === array(), 'arbitrary and unsafe CSS are rejected' );
$css = TCT_Style_Model::css_declarations( $styled['blocks'][0]['style'] );
expect_header( false !== strpos( $css, '--tct-block-size:32px' ), 'size is rendered as bounded CSS variable' );
expect_header( false !== strpos( $css, '--tct-block-family:Georgia, serif' ), 'font family is an allowlisted CSS value' );
expect_header( null === TCT_Style_Model::sanitize_value( 'font_size', -10 ), 'negative sizes rejected' );
expect_header( null === TCT_Style_Model::sanitize_value( 'text_color', 'red;background:url(javascript:evil)' ), 'CSS injection rejected' );


$style_schema = TCT_Style_Model::schema();
expect_header( count( $style_schema ) === 5, 'Text, Button, Image, Form and Spacer models exist' );
foreach ( array(
    'links' => 'text', 'menu' => 'text', 'button' => 'button',
    'cart' => 'button', 'account' => 'button', 'logo' => 'image',
    'image' => 'image', 'search' => 'form', 'shortcode' => 'form', 'spacer' => 'spacer',
) as $block => $expected_type ) {
    expect_header( TCT_Style_Model::type_for_block( $block ) === $expected_type, $block . ' maps to correct style type' );
}
expect_header( isset( $style_schema['text']['properties']['text_tag'] ), 'heading tag is a per-instance text field' );
expect_header( ! isset( $model['globals']['text_tag'] ), 'semantic H1/H2 never inherits globally' );
$upgrade_v2 = TCT_Style_Model::normalize( array(
    'version' => 2,
    'types' => array( 'text' => array( 'properties' => array( 'font_size' => true, 'text_color' => false ) ) ),
    'globals' => array( 'font_size' => 21, 'text_color' => '#123abc' ),
) );
expect_header( 21 === $upgrade_v2['globals']['font_size'], 'v2 font general value kept' );
expect_header( '#123abc' === $upgrade_v2['globals']['text_color'], 'v2 global color retained' );
expect_header( $upgrade_v2['types']['text']['properties']['font_size'] && ! $upgrade_v2['types']['text']['properties']['text_color'], 'v2 enabled controls retained' );
expect_header( $upgrade_v2['types']['image']['properties']['image_width'], 'new Image controls ready to use' );

$multi = TCT_Header_Editor::normalize( array( 'blocks' => array(
    array( 'id' => 'button-one', 'type' => 'button', 'style' => array(
        'background_color' => '#123456', 'border_radius' => 8, 'padding_x' => 14,
        'hover_background_color' => '#abcdef', 'css' => 'position:fixed',
    ) ),
    array( 'id' => 'image-one', 'type' => 'image', 'style' => array(
        'image_width' => 320, 'image_height' => 140, 'object_fit' => 'contain', 'opacity' => 0.7,
    ) ),
    array( 'id' => 'form-one', 'type' => 'search', 'style' => array(
        'input_background' => '#ffffff', 'input_border_color' => '#123abc', 'padding_y' => 8,
    ) ),
    array( 'id' => 'spacer-one', 'type' => 'spacer', 'style' => array(
        'spacer_width' => 42, 'spacer_height' => 12,
    ) ),
    array( 'id' => 'semantic-one', 'type' => 'title', 'style' => array(
        'text_tag' => 'h1', 'font_style' => 'italic',
    ) ),
    array( 'id' => 'semantic-two', 'type' => 'tagline', 'style' => array(
        'text_tag' => 'h2', 'font_style' => 'normal',
    ) ),
    array( 'id' => 'not-semantic', 'type' => 'phone', 'style' => array(
        'text_tag' => 'h1', 'text_color' => '#112233',
    ) ),
    array( 'id' => 'attack', 'type' => 'button', 'style' => array(
        'border_radius' => 99999, 'text_color' => 'javascript:alert(1)',
        'image_width' => 400, 'text_tag' => '<script>', 'extra' => 'position:fixed',
    ) ),
) ) );
expect_header( count( $multi['blocks'] ) === 8, 'multiple styled IDs normalized independently' );
expect_header( 8 === $multi['blocks'][0]['style']['border_radius'], 'button radius kept' );
expect_header( 320 === $multi['blocks'][1]['style']['image_width'], 'image width kept' );
expect_header( 0.7 === $multi['blocks'][1]['style']['opacity'], 'image opacity bounded' );
expect_header( '#ffffff' === $multi['blocks'][2]['style']['input_background'], 'form field styling kept' );
expect_header( 42 === $multi['blocks'][3]['style']['spacer_width'], 'spacer width retained' );
expect_header( 'h1' === $multi['blocks'][4]['style']['text_tag'], 'H1 per title saved' );
expect_header( 'h2' === $multi['blocks'][5]['style']['text_tag'], 'H2 per subtitle saved' );
expect_header( ! isset( $multi['blocks'][6]['style']['text_tag'] ), 'phone cannot become a heading' );
expect_header( array() === $multi['blocks'][7]['style'], 'unsafe CSS and off-type values rejected' );
expect_header( false !== strpos( TCT_Style_Model::css_declarations( $multi['blocks'][0]['style'], 'button' ), '--tct-block-radius:8px' ), 'button renders scoped CSS variables' );
expect_header( false !== strpos( TCT_Style_Model::css_declarations( $multi['blocks'][1]['style'], 'image' ), '--tct-block-image-width:320px' ), 'image renders bounded CSS variables' );
expect_header( null === TCT_Style_Model::sanitize_value( 'object_fit', 'url(javascript:1)' ), 'unsafe CSS function rejected' );
expect_header( null === TCT_Style_Model::sanitize_value( 'image_width', 30000 ), 'oversized image rejected' );

// The global JSON is read only when a published block explicitly opts in.
$GLOBALS['tct_test_style_uploads'] = sys_get_temp_dir() . '/tct-style-smoke-' . getmypid();
function wp_upload_dir( $time = null, $create = true ) {
    return array( 'basedir' => $GLOBALS['tct_test_style_uploads'], 'error' => false );
}
$directory = $GLOBALS['tct_test_style_uploads'] . '/taxocommerce-templates/styles';
expect_header( mkdir( $directory, 0700, true ), 'isolated uploads directory for style test' );
$globals = TCT_Style_Model::defaults();
$globals['types']['text']['properties']['font_size'] = true;
$globals['globals']['font_size'] = 22;
$file = $directory . '/style-model.json';
expect_header( false !== file_put_contents( $file, json_encode( $globals ) ), 'test JSON created' );
$inherited_css = TCT_Style_Model::css_declarations( array( 'inherit' => array( 'font_size' ) ) );
expect_header( false !== strpos( $inherited_css, '--tct-block-size:22px' ), 'explicit per-property inheritance resolves configured general value' );
$overridden_css = TCT_Style_Model::css_declarations( array( 'inherit' => array( 'font_size' ), 'font_size' => 30 ) );
expect_header( false !== strpos( $overridden_css, '--tct-block-size:30px' ), 'ID override wins over inherited global' );
expect_header( false === strpos( TCT_Style_Model::css_declarations( array() ), '--tct-block-size' ), 'global defaults do not alter unmodified blocks' );
unlink( $file );
rmdir( $directory );
rmdir( dirname( $directory ) );
rmdir( $GLOBALS['tct_test_style_uploads'] );
echo "Header block editor schema: OK\n";

foreach ( TCT_Header_Editor::COMPLEMENT_TYPES as $kind ) {
    $part = 'complement_' . $kind;
    expect_header( TCT_Header_Editor::valid_part( $part ), 'recognized complement type' );
    expect_header( $part === TCT_Header_Editor::action_part( 'tct_' . $part . '_save', 'save' ), 'strict complement save action' );
    $draft = TCT_Header_Editor::normalize( TCT_Header_Editor::defaults( $part ), $part );
    expect_header( 'collection' === $draft['blocks'][0]['type'], 'independent default collection' );
    $draft['blocks'][0]['collection_limit'] = 999;
    $draft['blocks'][0]['collection_columns'] = 999;
    $draft['blocks'][0]['collection_scope'] = 'unsafe';
    $safe = TCT_Header_Editor::normalize( $draft, $part );
    expect_header( 24 === $safe['blocks'][0]['collection_limit'] && 4 === $safe['blocks'][0]['collection_columns'], 'bounded catalogue request' );
    expect_header( 'all' === $safe['blocks'][0]['collection_scope'], 'unknown scope normalized' );
    expect_header( ! TCT_Header_Editor::normalize( $draft, 'header' )['blocks'], 'collection cannot silently enter the header schema' );
}
expect_header( ! TCT_Header_Editor::valid_part( 'complement_unknown' ), 'unknown complement rejected' );
$preferences = TCT_Header_Editor::defaults( 'complement_preferences' );
$preferences['preferences_approved'] = 'true';
expect_header( false === TCT_Header_Editor::normalize( $preferences, 'complement_preferences' )['preferences_approved'], 'approval requires a real boolean' );
$preferences['preferences_approved'] = true;
expect_header( true === TCT_Header_Editor::normalize( $preferences, 'complement_preferences' )['preferences_approved'], 'explicit approval preserved' );
echo "Complement schema and privacy defaults: OK\n";
