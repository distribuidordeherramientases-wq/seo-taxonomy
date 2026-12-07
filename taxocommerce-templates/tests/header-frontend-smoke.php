<?php
/**
 * Publication integration boundaries: php tests/header-frontend-smoke.php
 */
define( 'ABSPATH', __DIR__ );
define( 'TCT_URL', 'https://example.test/wp-content/plugins/taxocommerce-templates/' );
define( 'TCT_VERSION', 'test' );
$GLOBALS['tct_test_front'] = array(
    'policies' => false, 'admin' => false, 'feed' => false, 'embed' => false,
    'ajax' => false, 'cron' => false, 'json' => false, 'email' => false,
    'theme' => 'generatepress', 'block_theme' => false, 'market' => 'ES',
    'publications' => array(), 'hooks' => array(), 'styles' => array(), 'parts' => array(),
    'native_headers' => 0, 'rendered_markets' => array(),
);
function tct_test_callback_key( $callback ) { return is_array( $callback ) ? implode( '::', $callback ) : $callback; }
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {
    $GLOBALS['tct_test_front']['hooks'][ $hook ][ $priority ][ tct_test_callback_key( $callback ) ] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { add_action( $hook, $callback, $priority, $accepted ); }
function has_action( $hook, $callback ) {
    foreach ( $GLOBALS['tct_test_front']['hooks'][ $hook ] ?? array() as $priority => $callbacks ) {
        if ( isset( $callbacks[ tct_test_callback_key( $callback ) ] ) ) { return $priority; }
    }
    return false;
}
function remove_action( $hook, $callback, $priority = 10 ) {
    unset( $GLOBALS['tct_test_front']['hooks'][ $hook ][ $priority ][ tct_test_callback_key( $callback ) ] );
}
function apply_filters( $hook, $value ) {
    $priorities = $GLOBALS['tct_test_front']['hooks'][ $hook ] ?? array();
    ksort( $priorities );
    foreach ( $priorities as $callbacks ) {
        foreach ( $callbacks as $callback ) { $value = call_user_func( $callback, $value ); }
    }
    return $value;
}
function add_shortcode( $name, $callback ) { $GLOBALS['tct_test_front']['shortcodes'][ $name ] = $callback; }
function is_admin() { return $GLOBALS['tct_test_front']['admin']; }
function is_feed() { return $GLOBALS['tct_test_front']['feed']; }
function is_embed() { return $GLOBALS['tct_test_front']['embed']; }
function wp_doing_ajax() { return $GLOBALS['tct_test_front']['ajax']; }
function wp_doing_cron() { return $GLOBALS['tct_test_front']['cron']; }
function wp_is_json_request() { return $GLOBALS['tct_test_front']['json']; }
function doing_action( $hook ) { return $GLOBALS['tct_test_front']['email'] && 'woocommerce_email_header' === $hook; }
function get_template() { return $GLOBALS['tct_test_front']['theme']; }
function get_stylesheet() { return get_template(); }
function wp_is_block_theme() { return $GLOBALS['tct_test_front']['block_theme']; }
function get_block_template( $id, $type ) { return $GLOBALS['tct_test_front']['parts'][ $id ] ?? null; }
function wp_enqueue_style( $handle, $url, $deps, $version ) { $GLOBALS['tct_test_front']['styles'][ $handle ] = $url; }
function generate_construct_header() { ++$GLOBALS['tct_test_front']['native_headers']; echo '<header>Theme header</header>'; }
final class TaxoCommerce_Templates {
    public static function policies_enabled() { return $GLOBALS['tct_test_front']['policies']; }
}
final class TCT_Header_Editor { const MARKETS = array( 'ES', 'US', 'DE', 'NL', 'FR' ); }
final class TCT_Designs {
    public static function market_for_request() { return $GLOBALS['tct_test_front']['market']; }
}
final class TCT_Header_Publication {
    public static function active( $market ) { return $GLOBALS['tct_test_front']['publications'][ $market ] ?? null; }
}
final class TCT_Header_Renderer {
    public static function render_pair( $layouts, $market ) {
        $GLOBALS['tct_test_front']['rendered_markets'][] = $market;
        return '<header data-market="' . htmlspecialchars( $market, ENT_QUOTES, 'UTF-8' ) . '">Published header</header>';
    }
}
require_once dirname( __DIR__ ) . '/includes/class-tct-header-frontend.php';
function expect_frontend( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
TCT_Header_Frontend::boot();
expect_frontend( isset( $GLOBALS['tct_test_front']['shortcodes']['taxocommerce_header'] ), 'master suspension keeps shortcode inert instead of literal' );
expect_frontend( false === has_action( 'get_header', array( 'TCT_Header_Frontend', 'prepare_theme' ) ), 'master suspension registers no theme adapter' );
expect_frontend( false === has_action( 'wp_enqueue_scripts', array( 'TCT_Header_Frontend', 'enqueue' ) ), 'master suspension registers no asset hook' );
expect_frontend( false === has_action( 'render_block_core/template-part', array( 'TCT_Header_Frontend', 'template_part' ) ), 'master suspension registers no block adapter' );
add_action( 'generate_header', 'generate_construct_header', 10 );
$pair = array( 'desktop' => array( 'blocks' => array() ), 'mobile' => array( 'blocks' => array() ) );
$GLOBALS['tct_test_front']['publications']['ES'] = $pair;
expect_frontend( '' === TCT_Header_Frontend::render_current(), 'master suspension preserves theme even with publication' );
TCT_Header_Frontend::prepare_theme();
TCT_Header_Frontend::enqueue();
expect_frontend( 10 === has_action( 'generate_header', 'generate_construct_header' ), 'master suspension keeps native callback' );
expect_frontend( array() === $GLOBALS['tct_test_front']['styles'], 'master suspension does not load header assets' );

$GLOBALS['tct_test_front']['policies'] = true;
TCT_Header_Frontend::boot();
expect_frontend( 100 === has_action( 'get_header', array( 'TCT_Header_Frontend', 'prepare_theme' ) ), 'native integration waits until the template route has resolved' );
expect_frontend( false === has_action( 'wp', array( 'TCT_Header_Frontend', 'prepare_theme' ) ), 'no premature market decision on wp' );
$GLOBALS['tct_test_front']['publications'] = array();
TCT_Header_Frontend::prepare_theme();
expect_frontend( '' === TCT_Header_Frontend::render_current(), 'no published version means normal fallback' );
expect_frontend( 10 === has_action( 'generate_header', 'generate_construct_header' ), 'draft-only state does not remove theme header' );
expect_frontend( 'original' === TCT_Header_Frontend::template_part( 'original', array( 'attrs' => array( 'area' => 'header' ) ) ), 'draft-only block header remains intact' );

$GLOBALS['tct_test_front']['publications']['ES'] = $pair;
expect_frontend( false !== strpos( TCT_Header_Frontend::render_current(), 'Published header' ), 'published snapshot renders' );
expect_frontend( '' === TCT_Header_Frontend::render_current( 'FR' ), 'one market never borrows another publication' );
expect_frontend( '' === TCT_Header_Frontend::render_current( '../../ES' ), 'invalid explicit market cannot render' );
$GLOBALS['dht_pilot_market'] = 'FR';
TCT_Header_Frontend::prepare_theme();
TCT_Header_Frontend::enqueue();
expect_frontend( 10 === has_action( 'generate_header', 'generate_construct_header' ), 'resolved unpublished pilot does not borrow ES publication for theme adapter' );
expect_frontend( array() === $GLOBALS['tct_test_front']['styles'], 'resolved unpublished pilot does not enqueue ES header assets' );
unset( $GLOBALS['dht_pilot_market'] );
TCT_Header_Frontend::prepare_theme();
expect_frontend( false === has_action( 'generate_header', 'generate_construct_header' ), 'published GeneratePress header replaces native callback' );
expect_frontend( 10 === has_action( 'generate_header', array( 'TCT_Header_Frontend', 'generatepress_header' ) ), 'replacement stays at native header position' );
expect_frontend( '' === TCT_Header_Frontend::navigation_location( 'nav-below-header' ), 'native primary navigation is not duplicated' );
$options = array( 'mobile_header' => 'enable', 'mobile_header_sticky' => 'enable', 'unrelated' => 'preserve' );
$filtered = TCT_Header_Frontend::menu_plus_settings( $options );
expect_frontend( 'disable' === $filtered['mobile_header'] && 'disable' === $filtered['mobile_header_sticky'], 'optional mobile header is not duplicated' );
expect_frontend( 'preserve' === $filtered['unrelated'] && 'enable' === $options['mobile_header'], 'theme preferences are preserved without persistence' );
ob_start();
TCT_Header_Frontend::generatepress_header();
$output = ob_get_clean();
expect_frontend( 1 === substr_count( $output, '<header' ) && 0 === $GLOBALS['tct_test_front']['native_headers'], 'GeneratePress outputs exactly one header region' );
TCT_Header_Frontend::enqueue();
expect_frontend( isset( $GLOBALS['tct_test_front']['styles']['tct-header-public'] ), 'published header loads shared CSS' );

$GLOBALS['tct_test_front']['parts']['generatepress//brand-top'] = (object) array( 'area' => 'header' );
expect_frontend( false !== strpos( TCT_Header_Frontend::template_part( 'original', array( 'attrs' => array( 'slug' => 'brand-top' ) ) ), 'Published header' ), 'template part metadata identifies a custom header slug' );
expect_frontend( 'footer' === TCT_Header_Frontend::template_part( 'footer', array( 'attrs' => array( 'area' => 'footer', 'slug' => 'header' ) ) ), 'explicit non-header area is preserved' );
expect_frontend( 'sidebar' === TCT_Header_Frontend::template_part( 'sidebar', array( 'attrs' => array( 'slug' => 'sidebar' ) ) ), 'unrelated template part is untouched' );
expect_frontend( false !== strpos( TCT_Header_Frontend::template_part( 'original', array( 'attrs' => array( 'slug' => 'header' ) ) ), 'Published header' ), 'standard header slug is supported' );

$GLOBALS['tct_test_front']['publications']['FR'] = $pair;
$GLOBALS['dht_pilot_market'] = 'FR';
expect_frontend( 'FR' === TCT_Header_Frontend::current_market(), 'resolved pilot market has priority' );
expect_frontend( false !== strpos( TCT_Header_Frontend::render_current(), 'data-market="FR"' ), 'published pilot snapshot matches market' );
unset( $GLOBALS['dht_pilot_market'] );
$GLOBALS['tct_test_front']['market'] = 'DE';
expect_frontend( 'DE' === TCT_Header_Frontend::current_market(), 'independent existing detector is reused' );
expect_frontend( 'original' === TCT_Header_Frontend::template_part( 'original', array( 'attrs' => array( 'area' => 'header' ) ) ), 'unpublished market preserves block template' );
expect_frontend( 'nav-below-header' === TCT_Header_Frontend::navigation_location( 'nav-below-header' ), 'unpublished market preserves navigation' );
ob_start();
TCT_Header_Frontend::generatepress_header();
$output = ob_get_clean();
expect_frontend( false !== strpos( $output, 'Theme header' ), 'native callback provides fallback if publication is absent' );
$GLOBALS['tct_test_front']['market'] = 'ES';

foreach ( array( 'admin', 'feed', 'embed', 'ajax', 'cron', 'json', 'email' ) as $context ) {
    $GLOBALS['tct_test_front'][ $context ] = true;
    expect_frontend( '' === TCT_Header_Frontend::render_current(), $context . ' is excluded' );
    expect_frontend( 'original' === TCT_Header_Frontend::template_part( 'original', array( 'attrs' => array( 'area' => 'header' ) ) ), $context . ' block is unchanged' );
    $GLOBALS['tct_test_front'][ $context ] = false;
}
$GLOBALS['tct_test_front']['theme'] = 'other-classic';
$status = TCT_Header_Frontend::integration_status();
expect_frontend( false === $status['automatic_theme_header'] && 'template' === $status['mode'], 'unknown classic theme does not claim automatic replacement' );
$GLOBALS['tct_test_front']['block_theme'] = true;
expect_frontend( 'block_theme' === TCT_Header_Frontend::integration_status()['mode'], 'block theme support is explicit' );
define( 'REST_REQUEST', true );
expect_frontend( '' === TCT_Header_Frontend::shortcode(), 'REST response never receives site header markup' );
echo "Published header frontend integration: OK\n";
