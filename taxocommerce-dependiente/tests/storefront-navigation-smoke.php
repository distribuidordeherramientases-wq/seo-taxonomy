<?php
/**
 * Independent read-only navigation regression for the public Dependiente.
 *
 * Run: php taxocommerce-dependiente/tests/storefront-navigation-smoke.php
 *
 * @package TaxoCommerceDependiente
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );

class WP_Term {
    public $term_id;
    public $name;
    public $description;
    public $taxonomy = 'product_cat';
    public function __construct( $id, $name, $description = '' ) {
        $this->term_id = $id;
        $this->name = $name;
        $this->description = $description;
    }
}
class WP_Post {
    public $ID;
    public function __construct( $id ) {
        $this->ID = $id;
    }
}
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return false; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function wp_trim_words( $value, $limit ) {
    return implode( ' ', array_slice( explode( ' ', $value ), 0, $limit ) );
}
function get_term( $id, $taxonomy ) {
    $terms = array(
        5 => new WP_Term( 5, 'Herramientas' ),
        10 => new WP_Term( 10, 'Taladros', '<p>Herramientas para perforar</p>' ),
        11 => new WP_Term( 11, 'Taladros de banco' ),
        12 => new WP_Term( 12, 'Taladros magnéticos' ),
    );
    return 'product_cat' === $taxonomy ? ( $terms[$id] ?? false ) : false;
}
function get_term_meta( $id, $key, $single ) { return 11 === $id && 'thumbnail_id' === $key ? 311 : 0; }
function wp_get_attachment_image_url( $id, $size ) { return 'https://example.test/media/' . $id . '.jpg'; }
function get_post_thumbnail_id( $id ) { return 21 === $id ? 221 : 0; }
function current_user_can( $cap ) { return false; }
function get_term_link( $term ) {
    return 'https://example.test/categoria/' . $term->term_id . '/';
}
function get_ancestors( $id, $taxonomy, $type ) {
    return 10 === $id && 'product_cat' === $taxonomy ? array( 5 ) : array();
}
function get_terms( $args ) {
    return 10 === (int) $args['parent'] ? array( get_term( 11, 'product_cat' ) ) : array();
}
function get_posts( $args ) {
    if ( 'publish' !== $args['post_status'] || 8 !== $args['posts_per_page'] ) {
        throw new RuntimeException( 'Editorial results must be strictly bounded and published.' );
    }
    return array( new WP_Post( 21 ), new WP_Post( 22 ) );
}
function get_the_title( $id ) {
    return 21 === $id ? 'Guía de Taladros' : 'Contenido sin relación';
}
function get_permalink( $id ) {
    return 'https://example.test/articulo/' . $id . '/';
}
function esc_url_raw( $url, $protocols = array() ) {
    return preg_match( '#^https?://#i', $url ) ? $url : '';
}
function sanitize_text_field( $value ) {
    return trim( strip_tags( (string) $value ) );
}
function __( $value, $domain ) {
    return $value;
}
function esc_html__( $value, $domain ) { return $value; }
function apply_filters( $name, $sections, $category, $results, $query ) {
    if ( 'taxocommerce_dependiente_related_sections' !== $name || 10 !== $category->term_id || ! $results ) {
        throw new RuntimeException( 'Invalid independent provider integration context.' );
    }
    return array(
        array(
            'title' => 'Productos VEVOR',
            'items' => array(
                array( 'name' => 'Taladro de banco VEVOR', 'url' => 'https://vevor.example.test/p/1' ),
            ),
        ),
        array(
            'title' => 'Productos Amazon',
            'items' => array(
                array( 'name' => 'Enlace no seguro', 'url' => 'javascript:alert(1)' ),
            ),
        ),
    );
}
function nav_expect( $value, $message ) {
    if ( ! $value ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/includes/class-tcd-search.php';
$method = new ReflectionMethod( 'TaxoCommerce_Dependiente_Search', 'storefront_navigation' );
$empty = $method->invoke( null, array(), array(), 'taladro' );
nav_expect( array() === $empty['category'] && array() === $empty['links'] && array() === $empty['sections'], 'No fictitious navigation without confirmed products.' );

$results = array( array( 'id' => 101, 'title' => 'Taladro' ) );
$categories = array( array( 'id' => 10 ), array( 'id' => 12 ) );
$navigation = $method->invoke( null, $results, $categories, 'quiero un taladro' );
nav_expect( 'Taladros' === $navigation['category']['name'], 'Uses actual linked WooCommerce category.' );
nav_expect( '' === $navigation['category']['image'], 'No invented image when matched category has no thumbnail.' );
nav_expect( 'Herramientas para perforar' === $navigation['category']['description'], 'Uses the real sanitised category description.' );
nav_expect( 3 === count( $navigation['links'] ), 'Links only real ancestors, children and ranked categories.' );
nav_expect( 'Herramientas' === $navigation['links'][0]['name'], 'Native category parent is present.' );
nav_expect( 'https://example.test/media/311.jpg' === $navigation['links'][1]['image'], 'Existing WooCommerce taxonomy thumbnail is exposed.' );
nav_expect( 2 === count( $navigation['sections'] ), 'Related editorial content and valid configured providers only.' );
nav_expect( 'Artículos y páginas relacionados' === $navigation['sections'][0]['title'], 'Editorial links are separated from supplier links.' );
nav_expect( 1 === count( $navigation['sections'][0]['items'] ), 'Rejects editorial pages without an exact category phrase.' );
nav_expect( 'https://example.test/media/221.jpg' === $navigation['sections'][0]['items'][0]['image'], 'Editorial featured image is exposed.' );
nav_expect( 'Productos VEVOR' === $navigation['sections'][1]['title'], 'Provider integration can render genuine configured products.' );
nav_expect( false === strpos( serialize( $navigation ), 'javascript:' ), 'Unsafe provider links are rejected.' );
nav_expect( false === strpos( serialize( $navigation ), 'Productos Amazon' ), 'A provider without valid links is not rendered.' );
// Exercise the real optional Templates contract with tiny independent fixtures.
$affiliate_method = new ReflectionMethod( 'TaxoCommerce_Dependiente_Search', 'storefront_affiliate_blocks' );
$empty_affiliates = $affiliate_method->invoke( null, array(), $categories );
nav_expect( '' === $empty_affiliates['vevor'] && '' === $empty_affiliates['amazon'], 'No affiliate calls without confirmed products.' );
$test_dir = sys_get_temp_dir() . '/tcd-affiliate-' . uniqid( '', true );
mkdir( $test_dir . '/templates', 0700, true );
define( 'TCT_DIR', $test_dir . '/' );
class TaxoCommerce_Templates {
    public static function policies_enabled() { return true; }
}
class TCT_DB {}
file_put_contents( $test_dir . '/templates/template-vevor-affiliate.php', '<?php echo \'<section class="dht-vevor-products"><h2 id="dht-vevor-products-title">Productos destacados en VEVOR</h2></section>\';' );
file_put_contents( $test_dir . '/templates/template-amazon-category.php', '<?php function dht_amazon_partner_tag() { return ""; } function dht_render_amazon_category_block( $term, $args ) { echo "<section class=\"dht-amazon-section\" data-affiliate-only=\"" . ( ! empty( $args["affiliate_only"] ) ? "yes" : "no" ) . "\" data-mode=\"" . esc_html( $args["mode"] ?? "" ) . "\">" . esc_html( $term->name ) . "</section>"; }' );
function esc_html( $str ) { return htmlspecialchars( $str, ENT_QUOTES, 'UTF-8' ); }
$affiliate = $affiliate_method->invoke( null, $results, $categories );
nav_expect( false !== strpos( $affiliate['vevor'], 'dht-vevor-products' ), 'Renders existing VEVOR template for matched category.' );
nav_expect( false !== strpos( $affiliate['amazon'], 'dht-amazon-section' ), 'Renders existing Amazon template for matched category.' );
nav_expect( false !== strpos( $affiliate['amazon'], 'data-affiliate-only="yes"' ), 'Dependiente requests basic Amazon links without Creators OAuth.' );
nav_expect( false !== strpos( $affiliate['amazon'], 'data-mode="dynamic"' ), 'Dependiente uses the same dynamic category renderer mode as WooCommerce categories.' );
nav_expect( false !== strpos( $affiliate['amazon'], 'dht-amazon-section' ), 'Rendering is not suppressed by a duplicate stale Partner Tag gate.' );
nav_expect( false !== strpos( $affiliate['vevor'], 'Otros productos de VEVOR' ), 'VEVOR showcase has a neutral heading.' );
nav_expect( false === strpos( $affiliate['vevor'], 'Taladros' ), 'VEVOR showcase does not claim matching category.' );
nav_expect( false !== strpos( $affiliate['amazon'], 'Taladros' ), 'Amazon block uses the real matched category.' );
unlink( $test_dir . '/templates/template-vevor-affiliate.php' );
unlink( $test_dir . '/templates/template-amazon-category.php' );
rmdir( $test_dir . '/templates' );
rmdir( $test_dir );
echo 'Dependiente native taxonomy, editorial and optional provider navigation OK.' . PHP_EOL;
