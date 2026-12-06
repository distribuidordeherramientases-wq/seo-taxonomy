<?php
/**
 * Verify WooCommerce facet extraction without external services or catalogue data.
 *
 * Run: php taxocommerce-templates/tests/product-facets-smoke.php
 *
 * @package TaxoCommerceTemplates
 */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
class WC_Product_Attribute {
    private $name;
    public function __construct( $name ) { $this->name = $name; }
    public function get_name() { return $this->name; }
}
class WC_Product {
    public function get_id() { return 45; }
    public function get_price() { return '45.70'; }
    public function get_attribute( $key ) {
        $values = array( 'pa_marca' => 'Makita', 'pa_potencia' => '650 W, 800 W' );
        return $values[$key] ?? '';
    }
    public function get_attributes() { return array( new WC_Product_Attribute( 'pa_potencia' ) ); }
}
function taxonomy_exists( $name ) { return false; }
function get_the_terms( $id, $tax ) {
    return 'product_tag' === $tax ? array( (object) array( 'name' => 'Taladro' ) ) : false;
}
function wc_attribute_label( $name ) { return 'pa_potencia' === $name ? 'Potencia' : $name; }
require dirname( __DIR__ ) . '/templates/template-helpers.php';
$actual = dht_shared_product_facet_data( new WC_Product() );
if ( 45 !== $actual['id']
    || 45.7 !== $actual['price']
    || 'Makita' !== $actual['brand']
    || array( 'Taladro' ) !== $actual['tags']
    || array( '650 W', '800 W' ) !== $actual['attributes']['Potencia'] ) {
    fwrite( STDERR, 'FAIL: Shared product facets do not match WooCommerce canonical metadata.' . PHP_EOL );
    exit( 1 );
}
if ( array() !== dht_shared_product_facet_data( null ) ) {
    fwrite( STDERR, 'FAIL: Invalid product should not yield filter data.' . PHP_EOL );
    exit( 1 );
}
echo 'Shared WooCommerce product faceting OK.' . PHP_EOL;
