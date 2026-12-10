<?php
/**
 * Renderer regression checks; run: php tests/header-renderer-smoke.php
 */
define( 'ABSPATH', __DIR__ );
set_error_handler( static function ( $severity, $message, $file, $line ) {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );
function sanitize_key( $text ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $text ) ); }
function sanitize_text_field( $text ) { return trim( strip_tags( $text ) ); }
function sanitize_textarea_field( $text ) { return trim( strip_tags( $text ) ); }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_hex_color( $color ) { return preg_match( '/^#[a-fA-F0-9]{6}$/', $color ) ? $color : null; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return esc_html( $text ); }
function __( $text, $domain = '' ) { return $text; }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_attr__( $text, $domain = '' ) { return esc_attr( $text ); }
function esc_url_raw( $url ) {
    return preg_match( '~^(https?://|ftp://|mailto:|tel:|/)~i', $url ) ? $url : '';
}
function esc_url( $url, $protocols = array( 'http', 'https', 'ftp', 'mailto', 'tel' ) ) {
    $scheme = parse_url( html_entity_decode( $url ), PHP_URL_SCHEME );
    if ( $scheme && ! in_array( strtolower( $scheme ), $protocols, true ) ) { return ''; }
    return htmlspecialchars( html_entity_decode( $url ), ENT_QUOTES, 'UTF-8' );
}
function sanitize_email( $text ) { return filter_var( $text, FILTER_SANITIZE_EMAIL ); }
function is_email( $text ) { return filter_var( $text, FILTER_VALIDATE_EMAIL ); }
function get_bloginfo( $key ) { return 'name' === $key ? 'Tienda & Prueba' : 'Descripción <segura>'; }
function get_theme_mod( $key ) { return 45; }
function get_post_type( $id ) { return 45 === $id ? 'attachment' : 'post'; }
function wp_attachment_is_image( $id ) { return 45 === $id; }
function wp_get_attachment_image( $id, $size, $icon, $attributes ) {
    return '<img src="https://example.test/medios/' . absint( $id ) . '.png" width="300" height="100" alt="' . esc_attr( $attributes['alt'] ) . '" class="' . esc_attr( $attributes['class'] ) . '">';
}
function home_url( $path ) { return 'https://example.test' . $path; }
function wp_login_url() { return 'https://example.test/wp-login.php'; }
function get_search_query( $escaped = true ) { return '"><script>alert(1)</script>'; }
$GLOBALS['renderer_filters'] = array();
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['renderer_filters'][ $hook ][] = $callback; }
function remove_filter( $hook, $callback, $priority = 10 ) {
    $GLOBALS['renderer_filters'][ $hook ] = array_values( array_filter( $GLOBALS['renderer_filters'][ $hook ], static function ( $item ) use ( $callback ) { return $item !== $callback; } ) );
}
function apply_filters( $hook, $value, ...$args ) {
    foreach ( $GLOBALS['renderer_filters'][ $hook ] ?? array() as $callback ) { $value = $callback( $value, ...$args ); }
    return $value;
}
function wp_get_nav_menu_object( $id ) { return 7 === (int) $id ? (object) array( 'term_id' => 7, 'name' => 'Navegación' ) : false; }
function get_nav_menu_locations() { return array( 'primary' => 7 ); }
function wp_nav_menu( $args ) {
    $item_id = apply_filters( 'nav_menu_item_id', 'menu-item-12', (object) array( 'ID' => 12 ), (object) $args );
    return '<ul id="' . esc_attr( $args['menu_id'] ) . '" class="' . esc_attr( $args['menu_class'] ) . '"><li id="' . esc_attr( $item_id ) . '"><a href="https://example.test/catalogo/">Catálogo real</a></li></ul>';
}
require_once dirname( __DIR__ ) . '/includes/class-tct-header-editor.php';
require_once dirname( __DIR__ ) . '/includes/class-tct-header-renderer.php';

function expect_render( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
function render_block_fixture( $id, $type, $extra = array() ) {
    return array_merge( array( 'id' => $id, 'type' => $type, 'row' => 0, 'column' => 0, 'enabled' => true, 'text' => '', 'url' => '', 'image_id' => 0 ), $extra );
}
$blocks = array(
    render_block_fixture( 'logo', 'logo' ),
    render_block_fixture( 'title', 'title', array( 'text' => '<script>alert(1)</script>Tienda "de prueba"' ) ),
    render_block_fixture( 'tagline', 'tagline' ),
    render_block_fixture( 'free', 'text', array( 'text' => "Horario\nLunes a viernes" ) ),
    render_block_fixture( 'phone', 'phone', array( 'text' => '+34 (900) 123-456' ) ),
    render_block_fixture( 'email', 'email', array( 'text' => 'info@example.test' ) ),
    render_block_fixture( 'unsafe-button', 'button', array( 'button_style' => 'icon', 'icon' => 'whatsapp', 'text' => 'WhatsApp', 'url' => 'javascript:alert(1)' ) ),
    render_block_fixture( 'image-button', 'button', array( 'button_style' => 'image_text', 'image_id' => 45, 'text' => 'Información', 'url' => 'https://example.test/contacto/?x=1&y=2' ) ),
    render_block_fixture( 'unsafe-file', 'links', array( 'url' => 'ftp://example.test/private', 'text' => 'Sin enlace FTP' ) ),
    render_block_fixture( 'search', 'search' ),
    render_block_fixture( 'menu', 'menu', array( 'row' => 1, 'text' => '7' ) ),
    render_block_fixture( 'menu-default', 'menu', array( 'row' => 1 ) ),
    render_block_fixture( 'account', 'account' ),
    render_block_fixture( 'cart', 'cart' ),
    render_block_fixture( 'bad-image', 'image', array( 'image_id' => 88 ) ),
    render_block_fixture( 'disabled', 'text', array( 'text' => 'Contenido desactivado', 'enabled' => false ) ),
    render_block_fixture( 'spacer', 'spacer' ),
);
$desktop = array( 'palette' => 'white', 'columns' => array( 35, 65 ), 'second_row' => true, 'second_columns' => array( 100 ), 'separator_enabled' => true, 'separator_color' => '#aabbcc', 'blocks' => $blocks );
$mobile = $desktop;
$mobile['columns'] = array( 100 );
$pair = array( 'desktop' => $desktop, 'mobile' => $mobile );
$before = serialize( $pair );
$html = TCT_Header_Renderer::render_pair( $pair, 'ES' );
expect_render( serialize( $pair ) === $before, 'renderer never mutates the composition' );
expect_render( false !== strpos( $html, '<header class="tct-site-header" data-market="ES">' ), 'one semantic header with the selected market' );
$embedded = TCT_Header_Renderer::render_pair( $pair, 'ES', 'div' );
expect_render( 0 === strpos( $embedded, '<div class="tct-site-header"' ) && false === strpos( $embedded, '<header' ) && '</div>' === substr( $embedded, -6 ), 'theme-owned masthead receives a div without a nested header landmark' );
expect_render( $html === TCT_Header_Renderer::render_pair( $pair, 'ES', 'script onclick="alert(1)"' ), 'wrapper is a strict safe enum, never an arbitrary element or attribute' );
expect_render( 1 === substr_count( $html, 'class="tct-header-layout tct-header-layout--desktop"' ) && 1 === substr_count( $html, 'class="tct-header-layout tct-header-layout--mobile"' ), 'both cache-safe device variants exist once' );
expect_render( false !== strpos( $html, '--tct-header-fg:#000000' ), 'white background has black foreground' );
expect_render( false !== strpos( $html, 'border-color:#aabbcc' ) && false !== strpos( $html, '--tct-header-column:35' ), 'row widths and divider are retained' );
expect_render( false === strpos( $html, '<script' ) && false === strpos( $html, 'javascript:' ) && false === strpos( $html, 'ftp://' ), 'script markup and unsupported URL schemes do not reach HTML' );
expect_render( false !== strpos( $html, 'href="tel:+34900123456"' ), 'formatted phone becomes a valid tel link' );
expect_render( false !== strpos( $html, 'href="mailto:info@example.test"' ), 'email becomes a valid mailto link' );
expect_render( false !== strpos( $html, "Horario\nLunes a viernes" ), 'multiline text remains available to pre-line styling' );
expect_render( false !== strpos( $html, 'Catálogo real' ) && false === strpos( $html, 'Inicio · Productos · Contacto' ), 'selected and assigned native menus are rendered, not preview placeholders' );
expect_render( false !== strpos( $html, 'https://example.test/medios/45.png' ) && false === strpos( $html, '/medios/88.png' ), 'only image attachments can render as images' );
expect_render( false === strpos( $html, 'Contenido desactivado' ), 'disabled blocks remain hidden' );
expect_render( false !== strpos( $html, 'href="https://example.test/wp-login.php"' ), 'account link falls back to WordPress without WooCommerce' );
expect_render( false === strpos( $html, 'tct-header-cart' ) && false === strpos( $html, 'name="post_type"' ), 'no fabricated cart or product search without WooCommerce' );
expect_render( false !== strpos( $html, 'aria-label="WhatsApp"' ) && false !== strpos( $html, '<svg class="tct-header-icon"' ), 'icon-only buttons have an accessible name and local SVG' );
expect_render( false !== strpos( $html, '?x=1&amp;y=2' ), 'URL query separators are escaped without double encoding' );
preg_match_all( '/\bid="([^"]+)"/', $html, $ids );
expect_render( count( $ids[1] ) === count( array_unique( $ids[1] ) ), 'search, menu and menu-item IDs are unique across blocks and devices' );
expect_render( empty( $GLOBALS['renderer_filters']['nav_menu_item_id'] ), 'temporary menu filters are removed after rendering' );
expect_render( TCT_Header_Renderer::render_pair( array(), 'ES' ) === '', 'incomplete published snapshot renders nothing' );
expect_render( TCT_Header_Renderer::render_pair( $pair, 'ES' ) === $html, 'shared preview/public rendering is deterministic for the same context' );
$home_filter = static function ( $url, $market ) { return 'https://example.test/' . strtolower( $market ) . '/'; };
add_filter( 'taxocommerce_templates_header_home_url', $home_filter, 10, 2 );
expect_render( false !== strpos( TCT_Header_Renderer::render_pair( $pair, 'FR' ), 'href="https://example.test/fr/"' ), 'public home URL filter has the WordPress directory-compatible prefix' );
remove_filter( 'taxocommerce_templates_header_home_url', $home_filter );

foreach ( array( 'blue', 'red', 'green', 'brown', 'neutral', 'violet', 'white' ) as $palette ) {
    expect_render( TCT_Header_Renderer::palette( $palette )['contrast'] >= 4.5, 'normal text contrast passes for ' . $palette );
    expect_render( TCT_Header_Renderer::palette( $palette )['foreground'] === ( 'white' === $palette ? '#000000' : '#ffffff' ), 'readable foreground for the known palette ' . $palette );
}
foreach ( array( 'flag_es', 'flag_fr', 'flag_de', 'flag_nl', 'flag_us' ) as $flag ) {
    $layout = array( 'blocks' => array( render_block_fixture( 'flag', 'button', array( 'button_style' => 'icon', 'icon' => $flag, 'url' => 'https://example.test/' ) ) ) );
    $flag_html = TCT_Header_Renderer::render( $layout, 'FR', 'mobile' );
    expect_render( false !== strpos( $flag_html, 'tct-header-icon--flag' ), 'flag renders independently of operating-system emoji: ' . $flag );
}
$invalid_contact = array( 'blocks' => array(
    render_block_fixture( 'phone', 'phone', array( 'text' => '+34a123' ) ),
    render_block_fixture( 'email', 'email', array( 'text' => "test@example.test?subject=unexpected" ) ),
) );
$invalid_html = TCT_Header_Renderer::render( $invalid_contact, 'ES', 'desktop' );
expect_render( false === strpos( $invalid_html, 'href=' ), 'invalid contacts remain text, without changing their meaning or injecting actions' );

// Functions declared conditionally become available only here: exercise both modes.
if ( true ) {
    function wc_get_product() { return null; }
    function wc_get_cart_url() { return 'https://example.test/basket/'; }
    function wc_get_page_permalink( $page ) { return 'https://example.test/customer/'; }
}
$woo_html = TCT_Header_Renderer::render_pair( $pair, 'ES' );
expect_render( false !== strpos( $woo_html, 'href="https://example.test/basket/"' ), 'cart uses the WooCommerce URL' );
expect_render( false !== strpos( $woo_html, 'href="https://example.test/customer/"' ), 'account uses the WooCommerce URL' );
expect_render( false !== strpos( $woo_html, 'name="post_type" value="product"' ), 'WooCommerce enables real product search' );
$style_layout = array( 'blocks' => array(
    render_block_fixture( 'color', 'title', array( 'text' => 'Personalizado', 'style' => array( 'text_color' => '#123abc' ) ) ),
    render_block_fixture( 'unsafe-color', 'text', array( 'text' => 'Seguridad', 'style' => array( 'text_color' => 'expression(alert(1))' ) ) ),
) );
$style_html = TCT_Header_Renderer::render( $style_layout, 'ES', 'desktop' );
expect_render( false !== strpos( $style_html, 'style="--tct-block-color:#123abc"' ), 'validated text color applies to the specific block' );
expect_render( false === strpos( $style_html, 'expression(' ), 'unsafe CSS is never rendered' );
expect_render( false === strpos( TCT_Header_Renderer::render( array( 'blocks' => array( render_block_fixture( 'legacy', 'title' ) ) ), 'ES', 'desktop' ), '--tct-block-color:' ), 'legacy blocks are unchanged without a style value' );

$atomic_layout = array(
    'blocks' => array(
        render_block_fixture( 'title-atomic', 'title', array(
            'text' => 'Título azul',
            'style' => array(
                'text_color' => '#123abc', 'font_size' => 32, 'font_family' => 'Georgia',
                'font_weight' => '600', 'background_color' => '#ffffff',
                'line_height' => 1.4, 'text_align' => 'center',
            ),
        ) ),
        render_block_fixture( 'subtitle-atomic', 'tagline', array( 'text' => 'Subtítulo', 'style' => array( 'font_size' => 18 ) ) ),
        render_block_fixture( 'unsafe-atomic', 'text', array( 'text' => 'Seguro', 'style' => array( 'text_color' => '<script>', 'font_family' => 'url(javascript:evil)' ) ) ),
    ),
);
$atomic_html = TCT_Header_Renderer::render( $atomic_layout, 'ES', 'desktop', 'footer' );
expect_render( false !== strpos( $atomic_html, '--tct-block-size:32px' ), 'text ID carries its own size' );
expect_render( false !== strpos( $atomic_html, '--tct-block-size:18px' ), 'subtitle ID carries a different size' );
expect_render( false !== strpos( $atomic_html, '--tct-block-family:Georgia, serif' ), 'allowlisted font reaches isolated public HTML' );
expect_render( false !== strpos( $atomic_html, '--tct-block-align:center' ), 'alignment reaches public and audit renderer' );
expect_render( false === strpos( $atomic_html, 'javascript:' ) && false === strpos( $atomic_html, '<script>' ), 'unsafe CSS values never reach HTML' );
expect_render( false === strpos( TCT_Header_Renderer::render( array( 'blocks' => array( render_block_fixture( 'no-style', 'title' ) ) ), 'ES', 'desktop' ), '--tct-block-size' ), 'legacy title stays visually unchanged without opt-in' );

$family_layout = array( 'blocks' => array(
    render_block_fixture( 'title-h1', 'title', array( 'text' => 'Tienda', 'style' => array( 'text_tag' => 'h1', 'font_style' => 'italic' ) ) ),
    render_block_fixture( 'subtitle-h2', 'tagline', array( 'text' => 'Subtítulo', 'style' => array( 'text_tag' => 'h2' ) ) ),
    render_block_fixture( 'phone-safe', 'phone', array( 'text' => '+34 900 000 000', 'style' => array( 'text_tag' => 'h1' ) ) ),
    render_block_fixture( 'styled-button', 'button', array( 'text' => 'Comprar', 'style' => array(
        'background_color' => '#012345', 'border_radius' => 12, 'padding_x' => 16, 'hover_background_color' => '#abcdef',
    ) ) ),
    render_block_fixture( 'styled-image', 'image', array( 'text' => 'Imagen local', 'image_id' => 45, 'style' => array(
        'image_width' => 250, 'object_fit' => 'cover', 'border_radius' => 8,
    ) ) ),
    render_block_fixture( 'styled-form', 'search', array( 'style' => array( 'input_background' => '#aabbcc', 'padding_y' => 8 ) ) ),
    render_block_fixture( 'styled-spacer', 'spacer', array( 'style' => array( 'spacer_width' => 42, 'spacer_height' => 12 ) ) ),
) );
$family_html = TCT_Header_Renderer::render( $family_layout, 'ES', 'desktop', 'footer' );
expect_render( false !== strpos( $family_html, '<h1 class="tct-header-title">Tienda</h1>' ), 'only chosen title becomes real semantic H1' );
expect_render( false !== strpos( $family_html, '<h2 class="tct-header-tagline">Subtítulo</h2>' ), 'subtitle ID can become semantic H2' );
expect_render( false === strpos( $family_html, '<h1 class="tct-header-contact"' ), 'phone cannot be turned into H1' );
expect_render( false !== strpos( $family_html, '--tct-block-font-style:italic' ), 'text italic style reaches renderer' );
expect_render( false !== strpos( $family_html, '--tct-block-radius:12px' ), 'button radius reaches real public HTML' );
expect_render( false !== strpos( $family_html, '--tct-block-hover-bg:#abcdef' ), 'button hover style reaches renderer' );
expect_render( false !== strpos( $family_html, '--tct-block-image-width:250px' ), 'image size reaches renderer' );
expect_render( false !== strpos( $family_html, '--tct-block-fit:cover' ), 'image fit reaches renderer' );
expect_render( false !== strpos( $family_html, '--tct-block-input-background:#aabbcc' ), 'form field style reaches renderer' );
expect_render( false !== strpos( $family_html, '--tct-block-spacer-width:42px' ), 'spacer style reaches renderer' );
expect_render( false === strpos( $family_html, 'javascript:' ), 'custom CSS injection absent' );

echo "Header renderer: security, responsive IDs, menus, contact, palettes and optional WooCommerce PASS\n";
