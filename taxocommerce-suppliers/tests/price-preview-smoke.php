<?php
/** Offline price-only preview regression. */
define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );

function __( $s, $domain = '' ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wc_format_decimal( $v, $d = 2 ) { return number_format( (float) $v, $d, '.', '' ); }
function wc_get_price_decimals() { return 2; }
function wc_prices_include_tax() { return true; }
function get_woocommerce_currency() { return 'EUR'; }
function get_current_user_id() { return 1; }
function current_user_can( $cap, ...$args ) { return true; }
function sanitize_text_field( $s ) { return $s; }
function wp_unslash( $s ) { return $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_uuid4() { return 'preview-token'; }
function get_transient( $key ) { return $GLOBALS['plan'] ?? false; }
function set_transient( $key, $plan, $expiry ) { $GLOBALS['plan'] = $plan; return true; }
function delete_transient( $key ) { unset( $GLOBALS['plan'] ); }
function wc_get_product( $id ) { return $GLOBALS['products'][ $id ] ?? false; }
function get_post_meta( $id, $key, $single = true ) { return ''; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_Error { public function __construct( $code, $message ) {} }
class TCSUP_Schema { public static function catalog_table() { return 'catalog'; } }
class TCSUP_Products { public static function row( $id ) { return $GLOBALS['rows'][ $id ] ?? null; } }
class TCSUP_Price_History {
	public static function capture( $id, $source, $product ) {
		$GLOBALS['history'][] = array( $id, $source );
		return true;
	}
}
class Preview_DB {
	public $last_error = '';
	public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) { return $args; }
	public function get_col( $args ) {
		return array_keys( array_filter( $GLOBALS['rows'], static function ( $row ) use ( $args ) { return $row['proveedor'] === $args[1]; } ) );
	}
	public function get_var( $args ) {
		return count( array_filter( $GLOBALS['rows'], static function ( $row ) use ( $args ) { return $row['object_id'] === $args[1]; } ) );
	}
}
class Preview_Product {
	public $regular = '8.21';
	public $sale = '6.80';
	public $price = '6.80';
	public $type = 'simple';
	public $scheduled = false;
	public $writes = 0;
	public function is_type( $type ) { return $this->type === $type; }
	public function get_status() { return 'publish'; }
	public function get_regular_price( $context = '' ) { return $this->regular; }
	public function get_sale_price( $context = '' ) { return $this->sale; }
	public function get_price( $context = '' ) { return $this->price; }
	public function get_date_on_sale_from( $context = '' ) { return $this->scheduled; }
	public function get_date_on_sale_to( $context = '' ) { return false; }
	public function set_regular_price( $value ) { $this->regular = $value; }
	public function set_sale_price( $value ) { $this->sale = $value; }
	public function set_price( $value ) { $this->price = $value; }
	public function save() { ++$this->writes; return 100; }
}
require dirname( __DIR__ ) . '/includes/class-tcsup-price-preview.php';
function check( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, $message . PHP_EOL );
		exit( 1 );
	}
}
$wpdb = new Preview_DB();
$history = array();
$rows = array();
$products = array();
for ( $i = 1; $i <= 8; ++$i ) {
	$rows[ $i ] = array(
		'id' => $i, 'nombre' => 'Product ' . $i, 'sku' => 'SKU' . $i, 'proveedor' => 8 === $i ? 'Other' : 'Supplier',
		'object_id' => 100 + $i, 'estado_seleccion' => 'aceptado', 'contexto_comercial' => '',
		'moneda' => 'EUR', 'precio_sin_iva' => '4.680000', 'precio_con_iva' => '5.662800', 'iva_porcentaje' => '21.0000',
	);
	$products[ 100 + $i ] = new Preview_Product();
}
$products[103]->type = 'external';
$rows[4]['precio_con_iva'] = '';
$products[105]->scheduled = true;
$rows[6]['object_id'] = 107; // Two references for one product: skip both.
check( array( 'regular' => '14.16', 'sale' => '12.74' ) === TCSUP_Price_Preview::calculate( $rows[1], 125, 150, true, 2 ), 'Gross formula or rounding incorrect.' );
check( array( 'regular' => '11.70', 'sale' => '10.53' ) === TCSUP_Price_Preview::calculate( $rows[1], 125, 150, false, 2 ), 'Net formula incorrect.' );
check( '' === TCSUP_Price_Preview::calculate( $rows[1], 150, 150, true, 2 )['sale'], 'Equal prices must not create an offer.' );
check( array() === TCSUP_Price_Preview::calculate( $rows[4], 125, 150, true, 2 ), 'Missing cost should not create a price.' );
$method = new ReflectionMethod( TCSUP_Price_Preview::class, 'command' );
$method->setAccessible( true );
$_POST = array( 'supplier' => 'Supplier', 'sale_margin' => '125', 'regular_margin' => '150' );
$result = $method->invoke( null, 'start' );
check( ! is_wp_error( $result ) && 7 === $result['total'], 'Supplier scope invalid.' );
$_POST = array( 'token' => $result['token'] );
check( is_wp_error( $method->invoke( null, 'apply' ) ), 'Applying before confirmation should fail.' );
$result = $method->invoke( null, 'preview' );
check( 'confirm' === $result['phase'] && 2 === $result['ready'], 'Eligibility filters failed.' );
check( array_sum( array_column( $products, 'writes' ) ) === 0 && ! $history, 'Preview modified products or history.' );
$original_rows = $rows;
$rows[2]['precio_con_iva'] = '6.0000'; // Stale price after preview.
$result = $method->invoke( null, 'confirm' );
check( 'apply' === $result['phase'] && 0 === $products[101]->writes, 'Confirmation must not itself write.' );
$result = $method->invoke( null, 'apply' );
check( 'done' === $result['phase'] && 1 === $result['applied'] && 1 === $result['skipped'] && 0 === $result['errors'], 'Price write or stale check failed.' );
check( '14.16' === $products[101]->regular && '12.74' === $products[101]->sale && '12.74' === $products[101]->price, 'Wrong product price.' );
check( 0 === $products[102]->writes && 0 === $products[108]->writes && 1 === array_sum( array_column( $products, 'writes' ) ), 'Changed another product.' );
check( $original_rows[1] === $rows[1] && count( $history ) === 2, 'Supplier cost or history changed unexpectedly.' );
echo "Supplier price preview smoke passed.\n";
