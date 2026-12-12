<?php
/** Offline price-only preview regression. */
define( 'ABSPATH', __DIR__ );
define( 'DB_NAME', 'price-fixture' );
class WooCommerce {}

function __( $s, $domain = '' ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wc_format_decimal( $v, $d = 2 ) { return number_format( (float) $v, $d, '.', '' ); }
function wc_get_price_decimals() { return 2; }
function wc_prices_include_tax() { return true; }
function get_woocommerce_currency() { return 'EUR'; }
function get_current_user_id() { return $GLOBALS['user'] ?? 1; }
function wp_set_current_user( $id ) { $GLOBALS['user'] = $id; }
function wp_cache_delete( $key, $group ) { return true; }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); }
function wp_next_scheduled( $hook, $args = array() ) { return false; }
function wp_schedule_event( $time, $interval, $hook ) { return true; }
function wp_schedule_single_event( $time, $hook, $args ) { $GLOBALS['scheduled'][] = $args; return true; }
function wp_unschedule_hook( $hook ) { return true; }
function wp_clear_scheduled_hook( $hook ) { return true; }
function wp_convert_hr_to_bytes( $value ) { return 1073741824; }
function current_user_can( $cap, ...$args ) { return true; }
function sanitize_text_field( $s ) { return $s; }
function wp_unslash( $s ) { return $s; }
function wp_json_encode( $v ) { return json_encode( $v ); }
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
	public $prefix = 'wp_';
	public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_col( $query ) {
		$args = $query[1];
		return array_slice( array_keys( array_filter( $GLOBALS['rows'], static function ( $row ) use ( $args ) {
			return $row['proveedor'] === $args[1] && ( '' === $args[2] || $row['estado_seleccion'] === $args[2] ) && ( '' === $args[4] || ( $row['pais_origen'] ?? '' ) === $args[4] );
		} ) ), 0, end( $args ) );
	}
	public function get_var( $query ) {
		if ( false !== strpos( $query[0], 'LOCK(' ) ) { return '1'; }
		$args = $query[1];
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
function command( $operation, $fields = array() ) {
	global $method;
	$_POST = $fields;
	return $method->invoke( null, $operation );
}
function tick_now() {
	$plan = get_option( TCSUP_Price_Preview::OPTION );
	$plan['due'] = 0;
	update_option( TCSUP_Price_Preview::OPTION, $plan );
	TCSUP_Price_Preview::tick( $plan['token'], $plan['generation'] );
	return command( 'status' );
}
function finish_phase( $phase ) {
	for ( $i = 0; $i < 3000; ++$i ) {
		$result = command( 'status' );
		if ( $result['phase'] !== $phase ) { return $result; }
		check( empty( $result['paused'] ), 'Unexpected pause.' );
		tick_now();
	}
	check( false, 'Phase did not finish.' );
}
for ( $i = 9; $i <= 2210; ++$i ) {
	$rows[ $i ] = $rows[1];
	$rows[ $i ]['id'] = $i;
	$rows[ $i ]['proveedor'] = 'Bulk';
	$rows[ $i ]['object_id'] = 0;
}
check( is_wp_error( command( 'start', array( 'suppliers' => '[]', 'sale_margin' => '125', 'regular_margin' => '150' ) ) ), 'Empty selection must not broaden the scope.' );
$result = command( 'start', array( 'suppliers' => '["Supplier","Bulk"]', 'sale_margin' => '125', 'regular_margin' => '150', 'speed' => '5' ) );
check( ! is_wp_error( $result ) && 2209 === $result['total'] && array( 'Supplier', 'Bulk' ) === $result['suppliers'], 'Multiple-supplier scope above 2,000 failed.' );
$token = $result['token'];
check( is_wp_error( command( 'confirm', array( 'token' => $token ) ) ), 'Cannot confirm unfinished preview.' );
check( is_wp_error( command( 'start', array( 'supplier' => 'Other', 'sale_margin' => '100', 'regular_margin' => '125' ) ) ), 'Cannot replace an active job.' );
$result = tick_now();
check( $result['position'] > 0 && $result['position'] < $result['total'] && $result['token'] === $token, 'Preview checkpoint not visible in a new request.' );
$before = $result['position'];
$result = command( 'pause', array( 'token' => $token ) );
check( $result['paused'], 'Pause was not persisted.' );
tick_now();
check( $before === command( 'status' )['position'], 'Paused job advanced.' );
$generation = get_option( TCSUP_Price_Preview::OPTION )['generation'];
command( 'resume', array( 'token' => $token ) );
TCSUP_Price_Preview::tick( $token, $generation );
check( $before === command( 'status' )['position'], 'Stale scheduled generation replayed.' );
$result = finish_phase( 'preview' );
check( 'confirm' === $result['phase'] && 2 === $result['ready'] && 2207 === $result['excluded'] && 2209 === $result['previewed'], 'Preview eligibility or large-job totals failed.' );
check( $result['report'] && array_sum( array_column( $products, 'writes' ) ) === 0 && ! $history, 'Preview modified products or history.' );
$original_rows = $rows;
$rows[2]['precio_con_iva'] = '6.0000';
$GLOBALS['user'] = 2;
check( 'busy' === command( 'status' )['phase'] && is_wp_error( command( 'confirm', array( 'token' => $token ) ) ), 'Another user can see or confirm owner job.' );
$GLOBALS['user'] = 1;
$result = command( 'confirm', array( 'token' => $token ) );
check( 'apply' === $result['phase'] && 0 === $products[101]->writes, 'Confirmation must not itself write.' );
$result = finish_phase( 'apply' );
check( 'done' === $result['phase'] && 1 === $result['applied'] && 1 === $result['skipped'] && 0 === $result['errors'], 'Price write or stale check failed.' );
check( '14.16' === $products[101]->regular && '12.74' === $products[101]->sale && '12.74' === $products[101]->price, 'Wrong product price.' );
check( 0 === $products[102]->writes && 0 === $products[108]->writes && 1 === array_sum( array_column( $products, 'writes' ) ), 'Changed another product.' );
check( $original_rows[1] === $rows[1] && count( $history ) === 2, 'Supplier cost or history changed unexpectedly.' );
check( 'done' === command( 'status' )['phase'] && command( 'status' )['report'], 'Result lost after reload.' );

// Interrupted write: preserve the recorded outcome and never replay an uncertain write.
$result = command( 'start', array( 'supplier' => 'Supplier', 'sale_margin' => '100', 'regular_margin' => '125', 'speed' => '5' ) );
check( count( $result['history'] ) === 1 && 1 === $result['history'][0]['applied'], 'Run summary not archived.' );
$token = $result['token'];
$result = finish_phase( 'preview' );
check( 'confirm' === $result['phase'] && 2 === $result['ready'], 'Second preview failed.' );
command( 'confirm', array( 'token' => $token ) );
$plan = get_option( TCSUP_Price_Preview::OPTION );
$plan['inflight'] = 0;
update_option( TCSUP_Price_Preview::OPTION, $plan );
$prior_writes = $products[101]->writes;
$result = tick_now();
check( $result['paused'] && 0 === $result['position'], 'Interrupted write must pause.' );
$result = command( 'resume', array( 'token' => $token ) );
check( 1 === $result['errors'] && 1 === $result['position'], 'Uncertain write not counted.' );
$result = finish_phase( 'apply' );
check( 'done' === $result['phase'] && $prior_writes === $products[101]->writes && 1 === $result['errors'] && 1 === $result['applied'], 'Uncertain write replayed or other valid row not processed.' );
$result = command( 'start', array( 'supplier' => 'Other', 'sale_margin' => '100', 'regular_margin' => '125' ) );
$token = $result['token'];
$result = command( 'cancel', array( 'token' => $token ) );
check( 'stopped' === $result['phase'] && 0 === $products[108]->writes, 'Stop during preview wrote prices.' );
echo "Supplier persistent price update smoke passed.\n";
