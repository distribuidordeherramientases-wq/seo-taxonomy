<?php
/**
 * Supplier catalogue price fixture: offline, no WordPress or database writes.
 *
 * Run: php taxocommerce-templates/tests/supplier-price-smoke.php
 *
 * @package TaxoCommerceTemplates
 */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WC_Product {
	private $id;
	private $type;
	private $url;
	private $sku;
	public function __construct( $id, $type, $url, $sku = '' ) {
		$this->id = $id; $this->type = $type; $this->url = $url; $this->sku = $sku;
	}
	public function get_id() { return $this->id; }
	public function is_type( $type ) { return $this->type === $type; }
	public function get_product_url() { return $this->url; }
	public function get_sku() { return $this->sku; }
}

class TCT_Test_Catalog_DB {
	public $prefix = 'wp_';
	public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) {
		if ( preg_match_all( '/%[ids]/', $query ) !== count( $args ) ) {
			throw new RuntimeException( 'Unexpected SQL parameters' );
		}
		return array( $query, $args );
	}
}
class TCT_DB {
	public static $reads = 0;
	public static function get_var( $query ) {
		return 'wp_seo_proveedores_productos';
	}
	public static function get_results( $query, $format ) {
		++self::$reads;
		$id = $query[1][1];
		return $GLOBALS['catalog_rows'][ $id ] ?? array();
	}
}
function absint( $value ) { return abs( (int) $value ); }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['product_meta'][ $id ][ $key ] ?? ''; }
function tct_check( $pass, $description ) {
	if ( ! $pass ) { fwrite( STDERR, 'FAIL: ' . $description . PHP_EOL ); exit( 1 ); }
}
function catalog_row( $id, $country, $price, $currency, $url, $provider = 'VEVOR' ) {
	return array(
		'id' => $id,
		'proveedor' => $provider,
		'pais_origen' => $country,
		'precio_con_iva' => $price,
		'moneda' => $currency,
		'url_origen' => $url,
		'url_canonica' => '',
	);
}

$GLOBALS['wpdb'] = new TCT_Test_Catalog_DB();
$GLOBALS['catalog_rows'] = array(
	162337 => array( catalog_row( 14857, 'ES', '120.900000', 'EUR', 'https://www.vevor.es/grifo?campaign=1' ) ),
	154401 => array(
		catalog_row( 4105, 'ES', '124.900000', 'EUR', 'https://www.vevor.es/other' ),
		catalog_row( 59971, 'FR', '131.900000', 'EUR', 'https://www.vevor.fr/article' ),
	),
	145368 => array( catalog_row( 45000, 'US', '106.630000', 'USD', 'https://www.vevor.com/machine' ) ),
	9999 => array( catalog_row( 3, 'ES', '', 'EUR', 'https://www.vevor.es/stock' ) ),
	9910 => array(
		catalog_row( 20, 'FR', '12.00', 'EUR', 'https://www.vevor.fr/item' ),
		catalog_row( 21, 'FR', '99.00', 'EUR', 'https://www.vevor.fr/item' ),
	),
	9950 => array( catalog_row( 50, 'FR', '49.50', 'EUR', 'https://www.vevor.fr/item' ) ),
);
$GLOBALS['product_meta'] = array(
	162337 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'ES', '_seo_proveedor_catalogo_id' => 14857 ),
	154401 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'FR' ),
	145368 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'US' ),
	9999 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'ES' ),
	9930 => array( '_seo_proveedor' => 'VEVOR', '_seo_proveedor_precio_con_iva' => '35.40', '_seo_proveedor_moneda' => 'EUR' ),
	9910 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'FR' ),
	9950 => array( '_seo_proveedor' => 'VEVOR', '_seo_pais_origen' => 'ES' ),
);
require dirname( __DIR__ ) . '/templates/template-supplier-price.php';

$simple_reads = TCT_DB::$reads;
tct_check( null === taxocommerce_templates_supplier_price( new WC_Product( 162337, 'simple', 'https://www.vevor.es/grifo' ) ), 'Direct-sale product is untouched.' );
tct_check( $simple_reads === TCT_DB::$reads, 'Simple products never query supplier catalogue.' );

$es = taxocommerce_templates_supplier_price( new WC_Product( 162337, 'external', 'https://www.vevor.es/grifo' ) );
tct_check( is_array( $es ) && 120.9 === $es['price'] && 'EUR' === $es['currency'], 'ES 162337 uses supplier 120.90, never marked-up Woo 145.08.' );
$fr = taxocommerce_templates_supplier_price( new WC_Product( 154401, 'external', 'https://www.vevor.fr/article?utm_medium=affiliate' ) );
tct_check( 131.9 === $fr['price'] && 'EUR' === $fr['currency'], 'FR chooses FR row when a product is also linked to an ES record.' );
$us = taxocommerce_templates_supplier_price( new WC_Product( 145368, 'external', 'https://www.vevor.com/machine', 'vevor-us-row-45000' ) );
tct_check( 106.63 === $us['price'] && 'USD' === $us['currency'], 'US price has correct currency; no implicit EUR conversion.' );
$unknown = taxocommerce_templates_supplier_price( new WC_Product( 9999, 'external', 'https://www.vevor.es/stock' ) );
tct_check( is_array( $unknown ) && null === $unknown['price'], 'No supplier price => never display stale WooCommerce markup.' );
$missing = taxocommerce_templates_supplier_price( new WC_Product( 9930, 'external', 'https://www.vevor.es/other' ) );
tct_check( 35.4 === $missing['price'], 'Optional saved supplier price works for products missing a catalogue row.' );
$unlinked_vevor = taxocommerce_templates_supplier_price( new WC_Product( 9901, 'external', 'https://www.vevor.es/unlinked' ) );
tct_check( is_array( $unlinked_vevor ) && null === $unlinked_vevor['price'], 'Unlinked VEVOR affiliate must not display a marked-up WooCommerce price.' );
$unrelated = taxocommerce_templates_supplier_price( new WC_Product( 9900, 'external', 'https://another-shop.example/item' ) );
tct_check( null === $unrelated, 'Other WooCommerce affiliate merchants keep their native pricing.' );
$ambiguous = taxocommerce_templates_supplier_price( new WC_Product( 9910, 'external', 'https://www.vevor.fr/item' ) );
tct_check( is_array( $ambiguous ) && null === $ambiguous['price'], 'Ambiguous rows never pick an arbitrary source price.' );
$wrong_market = taxocommerce_templates_supplier_price( new WC_Product( 9950, 'external', 'https://www.vevor.fr/item' ) );
tct_check( is_array( $wrong_market ) && null === $wrong_market['price'], 'Country mismatch blocks foreign supplier price.' );

foreach ( array( 'template-product-desktop.php', 'template-product-mobile.php', 'template-product-us-desktop.php', 'template-product-us-mobile.php' ) as $file ) {
	$code = file_get_contents( dirname( __DIR__ ) . '/templates/' . $file );
	tct_check( false !== strpos( $code, "require dirname(__DIR__) . '/includes/product-details-context.php';" ), $file . ': shared product context loaded.' );
	$context = file_get_contents( dirname( __DIR__ ) . '/includes/product-details-context.php' );
	tct_check( false !== strpos( $context, 'taxocommerce_templates_supplier_price( $product )' ), $file . ': supplier source bound.' );
	tct_check( false !== strpos( $code, '$schema_active_price = $taxocommerce_templates_has_supplier_price_source' ), $file . ': structured price uses same source.' );
	tct_check( false !== strpos( $code, '<?php if ($taxocommerce_templates_has_supplier_price_source) : ?>' ), $file . ': rendered price uses same source.' );
}
$pilot = file_get_contents( dirname( __DIR__ ) . '/templates/template-pilot-vevor.php' );
tct_check( false !== strpos( $pilot, 'taxocommerce_templates_supplier_price( $product )' ), 'International pilot uses supplier price.' );

echo 'PASS: ES/FR/US supplier prices, currency, ambiguity, no stock/price writes, direct sale and four templates.' . PHP_EOL;
