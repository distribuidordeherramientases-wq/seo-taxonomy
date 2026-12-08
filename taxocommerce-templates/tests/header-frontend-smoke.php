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
function tct_test_callback_key( $callback ) { return is_object( $callback ) ? spl_object_hash( $callback ) : ( is_array( $callback ) ? implode( '::', $callback ) : $callback ); }
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {
    $GLOBALS['tct_test_front']['hooks'][ $hook ][ $priority ][ tct_test_callback_key( $callback ) ] = $callback;
}
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) { add_action( $hook, $callback, $priority, $accepted ); }
function do_action( $hook ) {
    $priorities = $GLOBALS['tct_test_front']['hooks'][ $hook ] ?? array();
    ksort( $priorities );
    foreach ( $priorities as $callbacks ) {
        foreach ( $callbacks as $callback ) { call_user_func( $callback ); }
    }
}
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
function storefront_header_container() { echo '<div class="col-full">'; }
function storefront_skip_links() { echo '<a href="#site-navigation">Skip navigation</a><a href="#content">Skip content</a>'; }
function storefront_site_branding() { echo '<div>Native brand</div>'; }
function storefront_secondary_navigation() { echo '<nav>Native secondary</nav>'; }
function storefront_product_search() { echo '<form>Native search</form>'; }
function storefront_header_container_close() { echo '</div>'; }
function storefront_primary_navigation_wrapper() { echo '<div class="storefront-primary-navigation"><div class="col-full">'; }
function storefront_primary_navigation() { echo '<nav id="site-navigation">Native navigation</nav>'; }
function storefront_header_cart() { echo '<div>Native cart</div>'; }
function storefront_primary_navigation_wrapper_close() { echo '</div></div>'; }
function tct_test_third_party_header() { echo '<div>Third party header</div>'; }
function tct_test_third_party_navigation() { echo '<div>Third party navigation</div>'; }
function generate_construct_footer_widgets() { echo '<aside>Theme footer widgets</aside>'; }
function generate_construct_footer() { echo '<footer>Theme footer</footer>'; }
function storefront_footer_widgets() { echo '<aside>Storefront footer widgets</aside>'; }
function storefront_credit() { echo '<div>Storefront credit</div>'; }
function tct_test_third_party_footer() { echo '<p>Third party footer</p>'; }
final class TaxoCommerce_Templates {
    public static function policies_enabled() { return $GLOBALS['tct_test_front']['policies']; }
}
final class TCT_Header_Editor { const MARKETS = array( 'ES', 'US', 'DE', 'NL', 'FR' ); }
final class TCT_Designs {
    public static function market_for_request() { return $GLOBALS['tct_test_front']['market']; }
}
final class TCT_Header_Publication {
    public static function active( $market, $part = 'header' ) { return 'footer' === $part ? ( $GLOBALS['tct_test_front']['footers'][ $market ] ?? null ) : ( $GLOBALS['tct_test_front']['publications'][ $market ] ?? null ); }
}
final class TCT_Header_Renderer {
    public static function render_pair( $layouts, $market, $wrapper = 'header', $part = 'header' ) {
        $GLOBALS['tct_test_front']['rendered_markets'][] = $market;
        $tag = 'div' === $wrapper ? 'div' : ( 'footer' === $part ? 'footer' : 'header' );
        return '<' . $tag . ' data-market="' . htmlspecialchars( $market, ENT_QUOTES, 'UTF-8' ) . '">Published ' . $part . '</' . $tag . '>';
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

// Storefront keeps its masthead, wrappers, skip links and unrelated extensions.
$GLOBALS['tct_test_front']['block_theme'] = false;
$GLOBALS['tct_test_front']['theme'] = 'storefront';
$GLOBALS['tct_test_front']['publications'] = array();
$storefront_callbacks = array(
    'storefront_header_container' => 0, 'storefront_skip_links' => 5,
    'storefront_site_branding' => 20, 'tct_test_third_party_header' => 25,
    'storefront_secondary_navigation' => 30, 'storefront_product_search' => 40,
    'storefront_header_container_close' => 41, 'storefront_primary_navigation_wrapper' => 42,
    'storefront_primary_navigation' => 50, 'tct_test_third_party_navigation' => 55,
    'storefront_header_cart' => 60, 'storefront_primary_navigation_wrapper_close' => 68,
);
foreach ( $storefront_callbacks as $callback => $priority ) { add_action( 'storefront_header', $callback, $priority ); }
$original_hooks = $GLOBALS['tct_test_front']['hooks']['storefront_header'];
TCT_Header_Frontend::prepare_theme();
expect_frontend( $original_hooks === $GLOBALS['tct_test_front']['hooks']['storefront_header'], 'Storefront without publication keeps every original callback' );
expect_frontend( 'storefront' === TCT_Header_Frontend::integration_status()['mode'], 'Storefront automatic support is explicit' );
$GLOBALS['tct_test_front']['publications']['ES'] = $pair;
$GLOBALS['tct_test_front']['policies'] = false;
TCT_Header_Frontend::prepare_theme();
expect_frontend( $original_hooks === $GLOBALS['tct_test_front']['hooks']['storefront_header'], 'suspended policies keep Storefront callbacks intact' );
$GLOBALS['tct_test_front']['policies'] = true;
$GLOBALS['dht_pilot_market'] = 'FR';
TCT_Header_Frontend::prepare_theme();
expect_frontend( $original_hooks === $GLOBALS['tct_test_front']['hooks']['storefront_header'], 'Storefront does not borrow a different market publication' );
unset( $GLOBALS['dht_pilot_market'] );
remove_action( 'storefront_header', 'storefront_site_branding', 20 );
remove_action( 'storefront_header', 'storefront_primary_navigation', 50 );
TCT_Header_Frontend::prepare_theme();
expect_frontend( false === has_action( 'storefront_header', array( 'TCT_Header_Frontend', 'storefront_header' ) ), 'builder-owned Storefront area is not forced' );
add_action( 'storefront_header', 'storefront_site_branding', 20 );
add_action( 'storefront_header', 'storefront_primary_navigation', 50 );
TCT_Header_Frontend::prepare_theme();
foreach ( array( 'storefront_site_branding', 'storefront_secondary_navigation', 'storefront_product_search', 'storefront_primary_navigation', 'storefront_header_cart' ) as $callback ) {
    expect_frontend( false === has_action( 'storefront_header', $callback ), 'published Storefront replaces native content: ' . $callback );
}
foreach ( array( 'storefront_header_container', 'storefront_skip_links', 'storefront_header_container_close', 'storefront_primary_navigation_wrapper', 'storefront_primary_navigation_wrapper_close', 'tct_test_third_party_header', 'tct_test_third_party_navigation' ) as $callback ) {
    expect_frontend( $storefront_callbacks[ $callback ] === has_action( 'storefront_header', $callback ), 'Storefront preserves callback and priority: ' . $callback );
}
TCT_Header_Frontend::prepare_theme();
ob_start();
echo '<header id="masthead">';
do_action( 'storefront_header' );
echo '</header><main id="content"></main>';
$storefront_html = ob_get_clean();
expect_frontend( 1 === substr_count( $storefront_html, '<header' ) && 1 === substr_count( $storefront_html, 'Published header' ), 'Storefront emits one masthead and one div-wrapped responsive pair' );
expect_frontend( false === strpos( $storefront_html, 'Native ' ), 'Storefront native content is not duplicated' );
expect_frontend( false !== strpos( $storefront_html, 'Skip navigation' ) && false !== strpos( $storefront_html, 'Skip content' ), 'Storefront native skip links remain available' );
expect_frontend( 1 === substr_count( $storefront_html, 'id="site-navigation"' ) && false !== strpos( $storefront_html, '<span id="site-navigation" tabindex="-1"></span>' ), 'skip target is focusable and contains no search button for native navigation.js' );
expect_frontend( false !== strpos( $storefront_html, 'Third party header' ) && false !== strpos( $storefront_html, 'Third party navigation' ), 'Storefront third-party output survives publication' );
expect_frontend( in_array( 'tct-header-storefront', apply_filters( 'body_class', array( 'existing' ) ), true ), 'masthead CSS is scoped to the active Storefront adapter' );
$GLOBALS['tct_test_front']['policies'] = false;
expect_frontend( array( 'existing' ) === apply_filters( 'body_class', array( 'existing' ) ), 'Storefront styles remain inactive when policies are suspended' );
$GLOBALS['tct_test_front']['policies'] = true;
unset( $GLOBALS['tct_test_front']['publications']['ES'] );
ob_start();
do_action( 'storefront_header' );
$storefront_fallback = ob_get_clean();
expect_frontend( false === strpos( $storefront_fallback, 'Published header' ) && 1 === substr_count( $storefront_fallback, 'id="site-navigation"' ), 'Storefront falls back without duplicate navigation targets' );
foreach ( array( 'Native brand', 'Native secondary', 'Native search', 'Native navigation', 'Native cart' ) as $native ) {
    expect_frontend( false !== strpos( $storefront_fallback, $native ), 'Storefront restores original callback output: ' . $native );
}
expect_frontend( array( 'existing' ) === apply_filters( 'body_class', array( 'existing' ) ), 'Storefront spacing is unchanged without a publication' );

// Footer uses the same block renderer but owns separate callbacks, data and market.
require_once dirname( __DIR__ ) . '/includes/class-tct-footer-frontend.php';
$GLOBALS['tct_test_front']['theme'] = 'generatepress';
$GLOBALS['tct_test_front']['policies'] = false;
TCT_Footer_Frontend::boot();
expect_frontend( isset( $GLOBALS['tct_test_front']['shortcodes']['taxocommerce_footer'] ), 'footer shortcode is registered while policies are suspended' );
expect_frontend( false === has_action( 'get_footer', array( 'TCT_Footer_Frontend', 'prepare_theme' ) ), 'inactive policies never adapt theme footer' );

$GLOBALS['tct_test_front']['policies'] = true;
TCT_Footer_Frontend::boot();
expect_frontend( 100 === has_action( 'get_footer', array( 'TCT_Footer_Frontend', 'prepare_theme' ) ), 'footer waits for get_footer to resolve route market' );
add_action( 'generate_footer', 'generate_construct_footer_widgets', 5 );
add_action( 'generate_footer', 'generate_construct_footer', 10 );
add_action( 'generate_footer', 'tct_test_third_party_footer', 15 );
$GLOBALS['tct_test_front']['footers'] = array();
TCT_Footer_Frontend::prepare_theme();
expect_frontend( 10 === has_action( 'generate_footer', 'generate_construct_footer' ), 'no published footer leaves GeneratePress unchanged' );
$GLOBALS['tct_test_front']['footers']['ES'] = $pair;
TCT_Footer_Frontend::prepare_theme();
expect_frontend( false === has_action( 'generate_footer', 'generate_construct_footer' ), 'published footer replaces native GeneratePress callback' );
ob_start();
do_action( 'generate_footer' );
$gp_footer = ob_get_clean();
expect_frontend( 1 === substr_count( $gp_footer, 'Published footer' ) && 1 === substr_count( $gp_footer, '<footer' ), 'GeneratePress emits one published semantic footer' );
expect_frontend( false === strpos( $gp_footer, 'Theme footer' ) && false !== strpos( $gp_footer, 'Third party footer' ), 'GeneratePress preserves third-party footer callback' );
$GLOBALS['tct_test_front']['styles'] = array();
TCT_Footer_Frontend::enqueue();
expect_frontend( isset( $GLOBALS['tct_test_front']['styles']['tct-header-public'] ), 'footer uses shared responsive renderer stylesheet' );
expect_frontend( 'original' === TCT_Footer_Frontend::template_part( 'original', array( 'attrs' => array( 'area' => 'header' ) ) ), 'footer never replaces a header block part' );
expect_frontend( false !== strpos( TCT_Footer_Frontend::template_part( 'original', array( 'attrs' => array( 'area' => 'footer' ) ) ), 'Published footer' ), 'footer block template part is replaced' );
$GLOBALS['tct_test_front']['footers']['FR'] = $pair;
$GLOBALS['tct_test_front']['market'] = 'DE';
expect_frontend( '' === TCT_Footer_Frontend::render_current(), 'footer never borrows a different market' );
$GLOBALS['tct_test_front']['market'] = 'ES';
$GLOBALS['tct_test_front']['policies'] = false;
ob_start();
do_action( 'generate_footer' );
$gp_fallback = ob_get_clean();
expect_frontend( false !== strpos( $gp_fallback, 'Theme footer' ) && false === strpos( $gp_fallback, 'Published footer' ), 'GeneratePress restores native footer while policies are suspended' );
$GLOBALS['tct_test_front']['policies'] = true;
$GLOBALS['tct_test_front']['theme'] = 'storefront';
add_action( 'storefront_footer', 'storefront_footer_widgets', 10 );
add_action( 'storefront_footer', 'storefront_credit', 20 );
add_action( 'storefront_footer', 'tct_test_third_party_footer', 25 );
TCT_Footer_Frontend::prepare_theme();
ob_start();
do_action( 'storefront_footer' );
$sf_footer = ob_get_clean();
expect_frontend( false !== strpos( $sf_footer, 'Published footer' ) && false !== strpos( $sf_footer, '<div data-market=' ), 'Storefront renders footer inside existing landmark' );
expect_frontend( false === strpos( $sf_footer, 'Storefront footer widgets' ) && false === strpos( $sf_footer, 'Storefront credit' ), 'Storefront replaces only native footer content' );
expect_frontend( false !== strpos( $sf_footer, 'Third party footer' ), 'Storefront third-party callbacks remain' );
expect_frontend( in_array( 'tct-footer-storefront', apply_filters( 'body_class', array() ), true ), 'Storefront active footer receives scoped CSS class' );
unset( $GLOBALS['tct_test_front']['footers']['ES'] );
ob_start();
do_action( 'storefront_footer' );
$sf_fallback = ob_get_clean();
expect_frontend( false !== strpos( $sf_fallback, 'Storefront footer widgets' ) && false !== strpos( $sf_fallback, 'Storefront credit' ), 'Storefront original footer restored after deactivation' );
expect_frontend( array() === apply_filters( 'body_class', array() ), 'Storefront CSS modifier off after deactivation' );
$GLOBALS['tct_test_front']['theme'] = 'other-classic';
expect_frontend( 'template' === TCT_Header_Frontend::integration_status( 'footer' )['mode'], 'unknown classic theme exposes only shortcode' );
expect_frontend( '[taxocommerce_footer]' === TCT_Header_Frontend::integration_status( 'footer' )['shortcode'], 'footer integration status advertises correct shortcode' );

define( 'REST_REQUEST', true );
expect_frontend( '' === TCT_Header_Frontend::shortcode(), 'REST response never receives site header markup' );
echo "Published header frontend integration: OK\n";
