<?php
/** Focused country routing and international relationship fixture, no real site writes. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
class WP_Term {
    public $taxonomy = 'product_cat';
    public $term_id;
    public $slug;
    public function __construct( $id, $slug ) { $this->term_id = $id; $this->slug = $slug; }
}
function absint( $v ) { return abs( (int) $v ); }
function get_term( $id, $taxonomy ) { return $GLOBALS['terms'][ $id ] ?? null; }
function get_ancestors( $id, $taxonomy, $type ) { return $GLOBALS['ancestors'][ $id ] ?? array(); }
function get_term_meta( $id, $key, $single ) { return $GLOBALS['term_meta'][ $id ][ $key ] ?? ''; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['post_meta'][ $id ][ $key ] ?? ''; }
function get_post_field( $field, $id ) { return 'page-' . $id; }
function get_the_terms( $id, $taxonomy ) { return $GLOBALS['product_terms'][ $id ] ?? array(); }
function dht_template_public_post_ids( $ids ) { return array_values( array_filter( (array) $ids, static function ( $id ) { return ! in_array( $id, array( 99 ), true ); } ) ); }
function dht_template_public_term_ids( $ids, $taxonomy ) { return array_values( array_filter( (array) $ids, static function ( $id ) { return isset( $GLOBALS['terms'][ $id ] ); } ) ); }
class TCT_Test_Structure_DB {
    public $prefix = 'wp_';
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
}
class TCT_DB {
    public static function get_col( $prepared ) {
        list( $sql, $args ) = $prepared;
        if ( false !== strpos( $sql, 'SELECT source_id' ) ) {
            return $GLOBALS['parents'][ $args[2] ][ $args[3] ] ?? array();
        }
        if ( false !== strpos( $sql, "target_type = 'product_cat'" ) ) {
            return $GLOBALS['categories'][ $args[1] ][ $args[2] ] ?? array();
        }
        return $GLOBALS['children'][ $args[1] ][ $args[2] ] ?? array();
    }
}
function market_assert( $value, $message ) {
    if ( ! $value ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
$GLOBALS['wpdb'] = new TCT_Test_Structure_DB();
$GLOBALS['terms'] = array(
    1 => new WP_Term( 1, 'vevor-us-tools' ),
    2 => new WP_Term( 2, 'vevor-de-materialtransport' ),
    3 => new WP_Term( 3, 'vevor-fr-tools' ),
    4 => new WP_Term( 4, 'local-tools' ),
    5 => new WP_Term( 5, 'vevor-de-old-slug' ),
    6 => new WP_Term( 6, 'unrelated-category' ),
);
$GLOBALS['term_meta'] = array(
    1 => array( '_seo_pais_origen' => 'US' ),
    2 => array( '_seo_pais_origen' => 'DE' ),
    3 => array( '_seo_pais_origen' => 'FR' ),
    4 => array( '_seo_pais_origen' => 'ES' ),
    5 => array( '_seo_pais_origen' => 'ES' ),
    6 => array( '_seo_pais_origen' => 'DE' ),
);
$GLOBALS['post_meta'] = array(
    10 => array( '_seo_pais_origen' => 'ES', '_seo_proveedor' => 'VEVOR' ),
    11 => array( '_seo_pais_origen' => 'US', '_seo_proveedor' => 'VEVOR' ),
    12 => array( '_seo_pais_origen' => 'DE', '_seo_proveedor' => 'Other supplier' ),
    20 => array( '_seo_pais_origen' => 'DE' ),
    21 => array( '_seo_pais_origen' => 'DE' ),
    22 => array( '_seo_pais_origen' => 'DE' ),
    23 => array( '_seo_pais_origen' => 'FR' ),
    24 => array( '_seo_pais_origen' => 'DE' ),
    99 => array( '_seo_pais_origen' => 'DE' ),
);
$GLOBALS['product_terms'] = array(
    10 => array( $GLOBALS['terms'][1] ),
    11 => array( $GLOBALS['terms'][2] ),
    12 => array( $GLOBALS['terms'][2] ),
    13 => array( $GLOBALS['terms'][1], $GLOBALS['terms'][4] ),
    14 => array( $GLOBALS['terms'][2] ),
    15 => array( $GLOBALS['terms'][1], $GLOBALS['terms'][3] ),
);
$GLOBALS['children'] = array( 'cluster' => array( 20 => array( 21, 23, 99 ) ), 'hub_primary' => array( 21 => array( 22, 23 ) ) );
$GLOBALS['parents'] = array( 'hub_primary' => array( 21 => array( 23, 20 ) ), 'hub_secondary' => array( 22 => array( 23, 21 ) ) );
$GLOBALS['categories'] = array( 'cluster' => array( 20 => array( 2, 3 ) ), 'hub_primary' => array( 21 => array( 6, 3 ) ), 'hub_secondary' => array( 22 => array( 2, 4, 6 ) ) );
require dirname( __DIR__ ) . '/templates/template-pilot-market.php';
require dirname( __DIR__ ) . '/templates/template-cluster-market.php';
require dirname( __DIR__ ) . '/templates/template-international-structure.php';
market_assert( '' === dht_pilot_market_for_term( $GLOBALS['terms'][5] ), 'Explicit ES category does not route abroad by slug.' );
market_assert( 'DE' === dht_pilot_market_for_term( $GLOBALS['terms'][2] ), 'DE category with flat legacy slug routes correctly.' );
market_assert( '' === dht_pilot_market_for_term( $GLOBALS['terms'][6] ), 'Ordinary foreign category does not become an affiliate pilot.' );
market_assert( '' === taxocommerce_templates_pilot_market_for_product( 10 ), 'Explicit ES product does not inherit US pilot.' );
market_assert( 'US' === taxocommerce_templates_pilot_market_for_product( 11 ), 'Explicit US VEVOR product wins over conflicting category.' );
market_assert( '' === taxocommerce_templates_pilot_market_for_product( 12 ), 'Unrelated supplier does not enter VEVOR pilot.' );
market_assert( '' === taxocommerce_templates_pilot_market_for_product( 13 ) && '' === taxocommerce_templates_pilot_market_for_product( 15 ), 'Mixed markets never select the first category.' );
market_assert( 'DE' === taxocommerce_templates_pilot_market_for_product( 14 ), 'Unassigned legacy product can use one clear pilot category.' );
$cluster = taxocommerce_templates_international_structure_context( 'cluster', 20, 'DE' );
market_assert( array( 21 ) === $cluster['hubs'] && array( 2 ) === $cluster['categories'] && 0 === $cluster['parent'], 'Cluster children and categories remain same-market and published.' );
$primary = taxocommerce_templates_international_structure_context( 'hub_primary', 21, 'DE' );
market_assert( array( 22 ) === $primary['hubs'] && array( 6 ) === $primary['categories'] && 20 === $primary['parent'] && 'hub_secondary' === $primary['child_role'], 'Primary hub preserves its children, direct categories and parent.' );
$secondary = taxocommerce_templates_international_structure_context( 'hub_secondary', 22, 'DE' );
market_assert( array() === $secondary['hubs'] && array( 2, 6 ) === $secondary['categories'] && 21 === $secondary['parent'], 'Secondary hub preserves direct categories and parent, excludes ES.' );
echo "Templates market routing and structure regression: PASS\n";
