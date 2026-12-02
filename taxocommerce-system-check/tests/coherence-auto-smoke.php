<?php
/**
 * Automatic coherence sample regression: native menus, optional market metadata,
 * standalone fallback, external product exclusion and observed HTML.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
require __DIR__ . '/coherence-smoke.php';
require dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-coherence-sample.php';

function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $v ) ); }
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function get_locale() { return 'es_ES'; }
function apply_filters( $name, $value, ...$args ) { return $value; }
function is_wp_error( $value ) { return false; }
function get_option( $key, $default = false ) {
    return array( 'show_on_front' => 'page', 'page_on_front' => 1 )[ $key ] ?? $default;
}
function get_nav_menu_locations() { return array( 'primary' => 101 ); }
function wp_get_nav_menus() { return array( (object) array( 'name' => 'TaxoCommerce - ES' ), (object) array( 'name' => 'TaxoCommerce - FR' ) ); }
function wp_get_nav_menu_object( $id ) { return (object) array( 'name' => 101 === $id ? 'TaxoCommerce - ES' : 'TaxoCommerce - FR' ); }
function wp_get_nav_menu_items( $id ) {
    $rows = 101 === $id ? array( array( 201, 'Home', 'page', 1 ), array( 202, 'Tools', 'page', 2 ), array( 203, 'Catalog', 'product_cat', 21 ) )
        : array( array( 301, 'France', 'page', 11 ), array( 302, 'Catalogue', 'product_cat', 22 ) );
    return array_map( static function ( $row ) {
        return (object) array( 'ID' => $row[0], 'title' => $row[1], 'object' => $row[2], 'object_id' => $row[3],
            'url' => 'product_cat' === $row[2] ? get_term_link( $row[3], 'product_cat' ) : get_permalink( $row[3] ), 'menu_item_parent' => 0 );
    }, $rows );
}
$GLOBALS['fixture_posts'] = array(
    1 => array( 'page', 'ES' ), 2 => array( 'page', 'ES' ), 3 => array( 'post', 'ES' ),
    4 => array( 'product', 'ES' ), 5 => array( 'product', 'ES' ), 6 => array( 'product', 'ES-AF' ),
    7 => array( 'product', 'ES' ), 8 => array( 'page', 'ES' ),
    11 => array( 'page', 'FR' ), 12 => array( 'post', 'FR' ), 13 => array( 'product', 'FR' ),
    14 => array( 'product', 'FR' ), 15 => array( 'page', 'FR' ),
);
function get_posts( $args ) {
    $ids = array();
    foreach ( $GLOBALS['fixture_posts'] as $id => $row ) {
        if ( $row[0] !== $args['post_type'] ) {
            continue;
        }
        if ( isset( $args['meta_query'] ) && $row[1] !== $args['meta_query'][0]['value'] ) {
            continue;
        }
        if ( isset( $args['tax_query'] ) ) {
            foreach ( $args['tax_query'] as $clause ) {
                if ( 'product_type' === ( $clause['taxonomy'] ?? '' ) && 5 === $id ) {
                    continue 2;
                }
                if ( 'product_cat' === ( $clause['taxonomy'] ?? '' ) && ! in_array( 'FR' === $row[1] ? 22 : 21, $clause['terms'], true ) ) {
                    continue 2;
                }
            }
        }
        $ids[] = $id;
    }
    return array_slice( $ids, 0, $args['posts_per_page'] ?? 20 );
}
function get_post_meta( $id, $key, $single ) { return '_seo_pais_origen' === $key ? ( $GLOBALS['fixture_posts'][ $id ][1] ?? '' ) : ''; }
function get_term_meta( $id, $key, $single ) { return '_seo_pais_origen' === $key ? ( 22 === $id ? 'FR' : 'ES' ) : ''; }
function get_ancestors( $id, $type, $kind ) { return array(); }
function taxonomy_exists( $type ) { return in_array( $type, array( 'product_cat', 'product_type' ), true ); }
function post_type_exists( $type ) { return in_array( $type, array( 'page', 'post', 'product' ), true ); }
function get_permalink( $id ) { return home_url( 1 === $id ? '/' : '/post-' . $id . '/' ); }
function get_term_link( $id, $type ) { return home_url( '/category-' . $id . '/' ); }
function get_the_terms( $id, $type ) { return array( (object) array( 'term_id' => 'FR' === $GLOBALS['fixture_posts'][ $id ][1] ? 22 : 21 ) ); }
function get_terms( $args ) {
    $country = $args['meta_query'][0]['value'] ?? '';
    return array_map( static function ( $id ) { return (object) array( 'term_id' => $id ); }, 'FR' === $country ? array( 22 ) : ( 'ES' === $country ? array( 21 ) : array( 21, 22 ) ) );
}
function has_term( $term, $tax, $id ) { return 5 === $id; }

$standalone = TaxoCommerce_System_Check_Coherence_Sample::build();
tcs_coherence_assert( 1 === $standalone['discovered_markets'] && 'Global' === $standalone['coverage'][0]['market'], 'standalone site uses Global, no customer assumptions' );
tcs_coherence_assert( 'es-ES' === $standalone['samples'][0]['profile']['language'], 'standalone site locale' );
tcs_coherence_assert( ! in_array( '/post-5/', array_column( $standalone['samples'], 'path' ), true ), 'standalone external products excluded' );

// Conditional declarations keep the initial standalone check genuinely independent.
if ( true ) {
    class TaxoCommerce_Core_Country { const META = '_seo_pais_origen'; }
    class TaxoCommerce_Core_Menu {
        public static function managed_menu_id( $country, $create = false ) { return 'ES' === $country ? 101 : ( 'FR' === $country ? 102 : 0 ); }
    }
}
define( 'TCT_VERSION', 'test' );
$plan = TaxoCommerce_System_Check_Coherence_Sample::build();
tcs_coherence_assert( 2 === $plan['discovered_markets'], 'only configured markets' );
tcs_coherence_assert( array( 'ES', 'FR' ) === array_column( $plan['coverage'], 'market' ), 'ES and FR coverage' );
$paths = array_column( $plan['samples'], 'path' );
tcs_coherence_assert( ! in_array( '/post-5/', $paths, true ) && ! in_array( '/post-6/', $paths, true ), 'external and affiliate routing values excluded' );
tcs_coherence_assert( 2 === $plan['coverage'][0]['types']['product'] && 2 === $plan['coverage'][1]['types']['product'], 'two direct products per market' );
tcs_coherence_assert( ! empty( $plan['samples'][ count( $plan['samples'] ) - 1 ]['repeat'] ), 'repeat first page after market transition' );
$es = $plan['samples'][0]['profile'] + $plan['rules']['ES'];
$fr = null;
foreach ( $plan['samples'] as $sample ) {
    if ( 'FR' === $sample['profile']['market'] ) {
        $fr = $sample['profile'] + $plan['rules']['FR'];
        break;
    }
}
tcs_coherence_assert( 'fr-FR' === $fr['language'] && 2 === count( $fr['expected_menu'] ), 'FR template language and native expected menu' );
$html = '<html lang="es-ES"><head><meta charset="UTF-8"></head><body><nav><ul><li id="menu-item-201"><a href="/">Home</a></li><li class="menu-item menu-item-202"><a href="/post-2/">Tools</a></li><li id="menu-item-203"><a href="/category-21/">Catalog</a></li></ul></nav><nav><a href="/category-22/">France flag</a></nav><footer><nav><li id="menu-item-301"><a href="/post-11/">France</a></li></nav></footer></body></html>';
$result = TaxoCommerce_System_Check_Coherence::inspect( $html, 'https://example.test/', $es );
tcs_coherence_assert( 'ok' === $result['language']['state'] && 'ok' === $result['menu']['state'], 'matching menu and declared locale; footer and flags ignored' );
$wrong = TaxoCommerce_System_Check_Coherence::inspect( $html, 'https://example.test/', $fr );
tcs_coherence_assert( 'error' === $wrong['language']['state'] && 'error' === $wrong['menu']['state'], 'incorrect foreign menu and locale detected' );
$mixed_html = str_replace( '</ul></nav>', '<li id="menu-item-301"><a href="/post-11/">France</a></li></ul></nav>', $html );
$mixed = TaxoCommerce_System_Check_Coherence::inspect( $mixed_html, 'https://example.test/', $es );
tcs_coherence_assert( 'warning' === $mixed['menu']['state'] && 1 === $mixed['menu']['evidence']['foreign_count'], 'mixed markets flagged' );
$changed = TaxoCommerce_System_Check_Coherence::inspect( str_replace( '>Tools<', '>Outils<', $html ), 'https://example.test/', $es );
tcs_coherence_assert( 'warning' === $changed['menu']['state'], 'changed native label detected' );
$cross = $es;
$cross['expected_menu'][1]['target_market'] = 'FR';
$cross_result = TaxoCommerce_System_Check_Coherence::inspect( $html, 'https://example.test/', $cross );
tcs_coherence_assert( 'warning' === $cross_result['menu']['state'] && 1 === $cross_result['menu']['evidence']['cross_market_count'], 'wrong target assignment in correct menu flagged' );
$no_ids = TaxoCommerce_System_Check_Coherence::inspect( '<html lang="es"><body><nav><a href="/">Home</a></nav></body></html>', 'https://example.test/', $es );
tcs_coherence_assert( 'unavailable' === $no_ids['menu']['state'], 'unidentifiable block/custom menu is not certified' );
echo "PASS: automatic sample, independent standalone, market coverage, excluded affiliates, native menu identity, cross-market links and unknown states.\n";
