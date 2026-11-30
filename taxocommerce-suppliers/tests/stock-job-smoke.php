<?php
/** Offline integration fixture: real stock adapter, store and persistent worker. */
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'DB_NAME' ) || define( 'DB_NAME', 'fixture' );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'TAXOCOMMERCE_SUPPLIERS_VERSION' ) || define( 'TAXOCOMMERCE_SUPPLIERS_VERSION', '0.2.36' );

if ( ! function_exists( 'tcsup_assert' ) ) {
	function tcsup_assert( $value, $message ) { if ( ! $value ) { throw new RuntimeException( $message ); } }
}
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		public function __construct( $code ) { $this->code = $code; }
		public function get_error_code() { return $this->code; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) { function is_wp_error( $value ) { return $value instanceof WP_Error; } }
if ( ! function_exists( 'get_option' ) ) { function get_option( $key, $default = false ) { return $GLOBALS['tcsup_smoke_options'][ $key ] ?? $default; } }
if ( ! function_exists( 'update_option' ) ) { function update_option( $key, $value, $autoload = false ) { $GLOBALS['tcsup_smoke_options'][ $key ] = $value; return true; } }
if ( ! function_exists( 'get_current_user_id' ) ) { function get_current_user_id() { return $GLOBALS['tcsup_job_owner']; } }
if ( ! function_exists( 'user_can' ) ) { function user_can( $id, $cap ) { return $GLOBALS['tcsup_export_permitted']; } }
if ( ! function_exists( 'wp_cache_delete' ) ) { function wp_cache_delete( $key, $group ) { return true; } }
if ( ! function_exists( 'wp_generate_uuid4' ) ) { function wp_generate_uuid4() { static $seq = 0; return sprintf( '12345678-0000-4000-8000-%012d', ++$seq ); } }
if ( ! function_exists( 'wp_convert_hr_to_bytes' ) ) { function wp_convert_hr_to_bytes( $value ) { return 1073741824; } }
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); } }
if ( ! function_exists( 'wp_http_validate_url' ) ) { function wp_http_validate_url( $url ) { return strpos( $url, 'https://' ) === 0 ? $url : false; } }
if ( ! function_exists( 'as_has_scheduled_action' ) ) { function as_has_scheduled_action( $hook, $args, $group ) { return false; } }
if ( ! function_exists( 'as_schedule_single_action' ) ) {
	function as_schedule_single_action( $time, $hook, $args, $group, $unique ) { $GLOBALS['tcsup_job_scheduled'][] = array( $hook, $args ); return 1; }
}
if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['tcsup_stock_cron'][ $hook ] ?? false; }
}
if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $time, $interval, $hook ) { $GLOBALS['tcsup_stock_cron'][ $hook ] = $time; return true; }
}
if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	function wp_safe_remote_get( $url, $args ) {
		tcsup_assert( $GLOBALS['wpdb']->locked, 'HTTP requires installation lock' );
		tcsup_assert( 8 === $args['timeout'] && 0 === $args['redirection'] && 1048576 === $args['limit_response_size'] && array() === $args['cookies'], 'bounded safe HTTP' );
		tcsup_assert( 0 === strpos( $args['user-agent'], 'TaxoCommerce Suppliers/' ), 'transparent user agent' );
		$GLOBALS['tcsup_stock_http'][] = $url;
		$fixture = $GLOBALS['tcsup_stock_responses'][ $url ];
		if ( isset( $fixture['during'] ) ) { $fixture['during'](); }
		return $fixture['response'];
	}
}
if ( ! function_exists( 'wp_remote_retrieve_response_code' ) ) { function wp_remote_retrieve_response_code( $r ) { return $r['code']; } }
if ( ! function_exists( 'wp_remote_retrieve_header' ) ) { function wp_remote_retrieve_header( $r, $key ) { return $r['headers'][ $key ] ?? ''; } }
if ( ! function_exists( 'wp_remote_retrieve_body' ) ) { function wp_remote_retrieve_body( $r ) { return $r['body'] ?? ''; } }

foreach ( array( 'schema', 'admin', 'stock-adapter', 'stock-store', 'stock-job' ) as $class ) {
	require_once dirname( __DIR__ ) . '/includes/class-tcsup-' . $class . '.php';
}
function tcsup_stock_html( $data ) { return '<script type="application/ld+json">' . json_encode( $data ) . '</script>'; }
function tcsup_stock_product( $sku, $state, $qty = null ) {
	$offer = array( '@type' => 'Offer', 'availability' => 'https://schema.org/' . $state );
	if ( null !== $qty ) { $offer['inventoryLevel'] = array( '@type' => 'QuantitativeValue', 'value' => $qty ); }
	return array( '@type' => 'Product', 'sku' => $sku, 'offers' => $offer );
}
function tcsup_stock_row( $id, $supplier, $sku, $url ) {
	$row = array_fill_keys( explode( ',', 'id,proveedor,proveedor_id_externo,source_row_key,sku,mpn,pais_origen,url_origen,url_canonica,object_id,estado_seleccion,hash_producto,actualizado,ultima_importacion,stock_estado,stock_cantidad,stock_texto,stock_checked_at,stock_availability_confirmed_at,stock_quantity_confirmed_at,stock_last_known_quantity,stock_confirmed_status,stock_observation_status,stock_observation_http,stock_observation_error,stock_failure_count,stock_job_marker' ), null );
	return array_merge( $row, array(
		'id' => $id, 'proveedor' => $supplier, 'proveedor_id_externo' => (string) $id, 'source_row_key' => '', 'sku' => $sku, 'mpn' => '', 'pais_origen' => 'ES',
		'url_origen' => $url, 'url_canonica' => null, 'object_id' => 100 + $id, 'estado_seleccion' => 'aceptado',
		'hash_producto' => 'csv', 'actualizado' => '2026-11-29 12:00:00', 'ultima_importacion' => '2026-11-29 12:00:00',
		'stock_estado' => 'instock', 'stock_cantidad' => '12.0000', 'stock_texto' => '', 'stock_confirmed_status' => '', 'stock_observation_status' => '',
		'stock_observation_http' => 0, 'stock_observation_error' => '', 'stock_failure_count' => 0, 'stock_job_marker' => '',
	) );
}
$adapter = new TCSUP_Stock_Adapter();
$row = tcsup_stock_row( 1, 'A', 'SKU-1', 'https://a.example/1' );
$available = $adapter->observe( tcsup_stock_html( tcsup_stock_product( 'SKU-1', 'InStock', 7 ) ), $row );
tcsup_assert( TCSUP_Stock_Adapter::confirmed( $available ) && 7 === $available['availability']['quantity'], 'exact available identity and integer quantity' );
$unavailable = $adapter->observe( tcsup_stock_html( tcsup_stock_product( 'SKU-1', 'OutOfStock' ) ), $row );
$changes = TCSUP_Stock_Store::changes( $row, $unavailable );
tcsup_assert( 'outofstock' === $changes['stock_estado'] && null === $changes['stock_cantidad'] && '12.0000' === $changes['stock_last_known_quantity'] && ! isset( $changes['stock_quantity_confirmed_at'] ), 'out of stock cannot retain old numeric quantity as current' );
$unknown = $adapter->observe( '<html>Access denied</html>', $row );
tcsup_assert( 'unknown' === $unknown['availability']['status'] && ! array_key_exists( 'stock_estado', TCSUP_Stock_Store::changes( $row, $unknown ) ), 'unknown preserves stock' );
$group = array( '@type' => 'ProductGroup', 'sku' => 'SKU-1', 'hasVariant' => array( tcsup_stock_product( 'SKU-2', 'InStock' ), tcsup_stock_product( 'SKU-3', 'OutOfStock' ) ) );
tcsup_assert( 'ambiguous' === $adapter->observe( tcsup_stock_html( $group ), $row )['availability']['status'], 'parent SKU cannot confirm a child' );
$variant = $row; $variant['sku'] = 'SKU-3';
tcsup_assert( 'confirmed_unavailable' === $adapter->observe( tcsup_stock_html( $group ), $variant )['availability']['status'], 'individual group variant is matched' );
tcsup_assert( 'ambiguous' === $adapter->observe( tcsup_stock_html( array( tcsup_stock_product( 'SKU-1', 'InStock' ), tcsup_stock_product( 'SKU-1', 'OutOfStock' ) ) ), $row )['availability']['status'], 'duplicate conflicting offers are ambiguous' );
tcsup_assert( TCSUP_Stock_Store::stale( null ) && TCSUP_Stock_Store::stale( gmdate( 'Y-m-d H:i:s', time() - 73 * HOUR_IN_SECONDS ) ) && ! TCSUP_Stock_Store::stale( gmdate( 'Y-m-d H:i:s' ) ), 'freshness is informational and date based' );
tcsup_assert( 130 === TCSUP_Stock_Job::retry_after( '30', 100 ) && 180 === TCSUP_Stock_Job::retry_after( gmdate( 'D, d M Y H:i:s', 180 ) . ' GMT', 100 ), 'Retry-After numeric and HTTP-date' );
foreach ( range( 1, 5 ) as $level ) { tcsup_assert( TCSUP_Stock_Job::limits( $level )[1] >= 1, 'no subsecond busy waiting' ); }

final class TCSUP_Stock_Test_DB {
	public $prefix = 'fixture_';
	public $last_error = '';
	public $args = array();
	public $rows = array();
	public $locked = false;
	public $interrupt = false;
	public $writes = 0;

	public function prepare( $sql, ...$args ) { $this->args = $args; return $sql; }
	public function get_var( $sql ) {
		if ( false !== strpos( $sql, 'GET_LOCK' ) ) {
			if ( $this->locked ) { return '0'; }
			$this->locked = true; return '1';
		}
		if ( false !== strpos( $sql, 'IS_USED_LOCK' ) ) { return $this->locked ? '1' : '0'; }
		if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) { $this->locked = false; return '1'; }
		if ( false !== strpos( $sql, 'SELECT stock_job_marker' ) ) { return $this->rows[ $this->args[1] ]['stock_job_marker'] ?? null; }
		if ( false !== strpos( $sql, 'SELECT id FROM' ) ) {
			list( $table, $supplier, $country, $id, $field, $value ) = $this->args;
			foreach ( $this->rows as $item ) {
				if ( $item['id'] !== $id && $item['proveedor'] === $supplier && $item['pais_origen'] === $country && $item[ $field ] === $value ) { return $item['id']; }
			}
			return null;
		}
		throw new RuntimeException( 'Unexpected SQL: ' . $sql );
	}
	public function get_results( $sql, $format ) {
		list( $table, $accepted, $supplier, , $country, , $id ) = $this->args;
		$group = array();
		foreach ( $this->rows as $item ) {
			if ( $item['estado_seleccion'] !== $accepted || ( $supplier && $item['proveedor'] !== $supplier ) || ( $country && $item['pais_origen'] !== $country ) || ( $id && $item['id'] !== $id ) ) { continue; }
			$key = $item['proveedor'];
			if ( ! isset( $group[ $key ] ) ) { $group[ $key ] = array( 'proveedor' => $key, 'boundary' => 0, 'total' => 0 ); }
			$group[ $key ]['boundary'] = max( $group[ $key ]['boundary'], $item['id'] ); ++$group[ $key ]['total'];
		}
		ksort( $group ); return array_values( $group );
	}
	public function get_row( $sql, $format ) {
		tcsup_assert( false !== strpos( $sql, 'SELECT id,proveedor,proveedor_id_externo,source_row_key,sku,mpn,pais_origen,url_origen,url_canonica,object_id,estado_seleccion,hash_producto,actualizado,ultima_importacion,stock_estado,stock_cantidad,stock_texto,stock_checked_at,stock_availability_confirmed_at,stock_quantity_confirmed_at,stock_last_known_quantity,stock_confirmed_status,stock_observation_status,stock_observation_http,stock_observation_error,stock_failure_count,stock_job_marker FROM %i' ), 'literal bounded projection with prepared table identifier' );
		list( $table, $supplier, $accepted, $cursor, $boundary, $country, , $id ) = $this->args;
		foreach ( $this->rows as $item ) {
			if ( $item['proveedor'] === $supplier && $item['estado_seleccion'] === $accepted && $item['id'] > $cursor && $item['id'] <= $boundary && ( ! $country || $item['pais_origen'] === $country ) && ( ! $id || $item['id'] === $id ) ) { return $item; }
		}
		return null;
	}
	public function update( $table, $data, $where ) {
		tcsup_assert( $this->locked && 'fixture_seo_proveedores_productos' === $table, 'write only supplier inventory under lock' );
		foreach ( array_keys( $data ) as $field ) { tcsup_assert( 0 === strpos( $field, 'stock_' ), 'no price, content or selection writes' ); }
		$id = $where['id'];
		foreach ( $where as $key => $value ) {
			if ( $this->rows[ $id ][ $key ] !== $value ) { return 0; }
		}
		$this->rows[ $id ] = array_merge( $this->rows[ $id ], $data );
		++$this->writes;
		if ( $this->interrupt ) { $this->interrupt = false; throw new RuntimeException( 'simulated interruption after committed write' ); }
		return 1;
	}
}
function tcsup_stock_tick() {
	$s = TCSUP_Stock_Job::state();
	$s['due'] = time() - 1;
	update_option( TCSUP_Stock_Job::OPTION, $s, false );
	TCSUP_Stock_Job::tick( $s['token'], $s['step'] );
	return TCSUP_Stock_Job::state();
}
$prior_db = $GLOBALS['wpdb'] ?? null;
$prior_options = $GLOBALS['tcsup_smoke_options'] ?? array();
$db = new TCSUP_Stock_Test_DB();
$GLOBALS['wpdb'] = $db;
$GLOBALS['tcsup_smoke_options'] = array();
$GLOBALS['tcsup_export_permitted'] = true;
$GLOBALS['tcsup_job_owner'] = 7;
$GLOBALS['tcsup_stock_cron'] = array();
$GLOBALS['tcsup_job_scheduled'] = array();
$GLOBALS['tcsup_stock_http'] = array();
$db->rows = array(
	1 => $row,
	2 => tcsup_stock_row( 2, 'A', 'SKU-2', 'https://a.example/2' ),
	3 => tcsup_stock_row( 3, 'B', 'SKU-3', 'https://b.example/3' ),
	4 => tcsup_stock_row( 4, 'B', 'SKU-4', 'https://b.example/4' ),
	5 => tcsup_stock_row( 5, 'B', 'SKU-5', 'https://b.example/5' ),
	6 => tcsup_stock_row( 6, 'B', 'SKU-6', 'https://b.example/6' ),
);
$db->rows[6]['estado_seleccion'] = 'pendiente';
$GLOBALS['tcsup_stock_responses'] = array(
	'https://a.example/1' => array( 'response' => array( 'code' => 429, 'headers' => array( 'retry-after' => '120' ) ) ),
	'https://a.example/2' => array( 'response' => array( 'code' => 404 ) ),
	'https://b.example/3' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'SKU-3', 'InStock', 7 ) ) ) ),
	'https://b.example/4' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'SKU-4', 'OutOfStock' ) ) ), 'during' => static function () {
		$GLOBALS['wpdb']->rows[4]['stock_job_marker'] = 'csv:new';
		$GLOBALS['wpdb']->rows[4]['stock_cantidad'] = '99.0000';
	} ),
	'https://b.example/5' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'SKU-5', 'OutOfStock' ) ) ) ),
);
$filters = array( 'supplier' => '', 'country' => 'ES', 'id' => 0, 'level' => 5, 'repeat' => false );
$s = TCSUP_Stock_Job::command( 'start', $filters );
tcsup_assert( is_array( $s ) && 5 === $s['total'] && 0 === count( $GLOBALS['tcsup_stock_http'] ), 'start queues accepted rows without requesting HTTP' );
tcsup_assert( is_wp_error( TCSUP_Stock_Job::command( 'start', $filters ) ), 'duplicate job blocked' );
$db->locked = true; TCSUP_Stock_Job::watchdog(); $db->locked = false;
tcsup_assert( 0 === count( $GLOBALS['tcsup_stock_http'] ), 'concurrent watchdog fails closed' );
$old = $s;
$s = tcsup_stock_tick();
tcsup_assert( 1 === $s['processed'] && $s['queue'][0]['until'] >= time() + 115 && $s['effective'] <= 3 && '12.0000' === $db->rows[1]['stock_cantidad'], '429 respects Retry-After and preserves stock' );
TCSUP_Stock_Job::tick( $old['token'], $old['step'] );
tcsup_assert( 1 === count( $GLOBALS['tcsup_stock_http'] ), 'duplicate scheduled action cannot repeat a finished step' );
$s = tcsup_stock_tick();
tcsup_assert( 2 === $s['processed'] && 7 === $db->rows[3]['stock_cantidad'] && 'https://b.example/3' === end( $GLOBALS['tcsup_stock_http'] ), 'another provider progresses during defer' );
$s = TCSUP_Stock_Job::command( 'pause' );
tcsup_assert( 'paused' === $s['status'], 'pauses persistent job' );
tcsup_stock_tick();
tcsup_assert( 2 === count( $GLOBALS['tcsup_stock_http'] ), 'paused worker cannot request HTTP' );
TCSUP_Stock_Job::command( 'resume' );
$s = tcsup_stock_tick();
tcsup_assert( 1 === $s['counts']['conflict'] && '99.0000' === $db->rows[4]['stock_cantidad'] && 'csv:new' === $db->rows[4]['stock_job_marker'], 'CSV revision during HTTP prevents stale write' );
$db->interrupt = true;
$s = tcsup_stock_tick();
tcsup_assert( 'paused' === $s['status'] && is_array( $s['pending'] ) && 'outofstock' === $db->rows[5]['stock_estado'], 'interrupted committed row retains durable pending result' );
$requests = count( $GLOBALS['tcsup_stock_http'] ); $writes = $db->writes;
TCSUP_Stock_Job::command( 'resume' );
$s = tcsup_stock_tick();
tcsup_assert( 4 === $s['processed'] && $requests === count( $GLOBALS['tcsup_stock_http'] ) && $writes === $db->writes && null === $s['pending'], 'checkpoint replay is idempotent, no duplicate HTTP or write' );
$s['queue'][0]['until'] = time() - 1; $s['hosts'] = array(); update_option( TCSUP_Stock_Job::OPTION, $s, false );
$s = tcsup_stock_tick();
tcsup_assert( 5 === $s['processed'] && '12.0000' === $db->rows[2]['stock_cantidad'], 'deferred supplier resumes and 404 preserves existing stock' );
for ( $i = 0; $i < 3 && 'completed' !== $s['status']; ++$i ) { $s = tcsup_stock_tick(); }
tcsup_assert( 'completed' === $s['status'] && 5 === $s['processed'] && '' === $db->rows[6]['stock_job_marker'], 'cycle completes without touching pending rows' );
$filters['id'] = 3; $filters['repeat'] = true;
$s = TCSUP_Stock_Job::command( 'start', $filters );
tcsup_assert( 1 === $s['total'], 'single-reference pilot filter' );
$s = tcsup_stock_tick();
$s = tcsup_stock_tick();
$s = tcsup_stock_tick();
tcsup_assert( 'waiting' === $s['status'] && $s['due'] >= time() + DAY_IN_SECONDS - 2, 'recurring cycle waits 24 hours after completion' );
TCSUP_Stock_Job::command( 'stop' );
$GLOBALS['wpdb'] = $prior_db;
$GLOBALS['tcsup_smoke_options'] = $prior_options;
echo "Supplier stock worker smoke passed\n";
