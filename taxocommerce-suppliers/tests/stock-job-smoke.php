<?php
/** Offline integration fixture: real stock adapter, store and persistent worker. */
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
defined( 'DB_NAME' ) || define( 'DB_NAME', 'fixture' );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );
defined( 'TAXOCOMMERCE_SUPPLIERS_VERSION' ) || define( 'TAXOCOMMERCE_SUPPLIERS_VERSION', '0.2.37' );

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
if ( ! function_exists( 'wp_parse_url' ) ) { function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); } }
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
if ( ! function_exists( 'absint' ) ) { function absint( $value ) { return abs( (int) $value ); } }
if ( ! function_exists( 'sanitize_text_field' ) ) { function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); } }
if ( ! function_exists( 'sanitize_key' ) ) { function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); } }
if ( ! function_exists( 'wp_kses_post' ) ) { function wp_kses_post( $value ) { return strip_tags( $value, '<p><b><strong>' ); } }
if ( ! function_exists( 'wp_json_encode' ) ) { function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); } }
if ( ! function_exists( 'current_time' ) ) { function current_time( $type, $gmt = false ) { return gmdate( 'Y-m-d H:i:s' ); } }
if ( ! function_exists( 'wp_timezone' ) ) { function wp_timezone() { return new DateTimeZone( 'Europe/Madrid' ); } }
if ( ! function_exists( 'add_query_arg' ) ) { function add_query_arg( $params, $url ) { return $url . '?' . http_build_query( $params ); } }
if ( ! function_exists( 'wp_safe_remote_get' ) ) {
	function wp_safe_remote_get( $url, $args ) {
		tcsup_assert( $GLOBALS['wpdb']->locked, 'HTTP requires installation lock' );
		if ( 0 === strpos( $url, 'https://serpapi.com/search.json?' ) ) {
			tcsup_assert( 12 === $args['timeout'] && 0 === $args['redirection'], 'bounded indexed discovery' );
			parse_str( parse_url( $url, PHP_URL_QUERY ), $params );
			$GLOBALS['tcsup_discovery_queries'][] = $params['engine'];
			tcsup_assert( 'site:a.example solder' === $params['q'], 'only configured public domain and keywords transmitted' );
			return array( 'code' => 200, 'body' => json_encode( $GLOBALS['tcsup_discovery_fixture'] ) );
		}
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

foreach ( array( 'schema', 'admin', 'stock-adapter', 'stock-store', 'stock-job', 'stock-admin', 'price-history', 'indexed-stock', 'profiles', 'catalog-automation' ) as $class ) {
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
		'stock_observation_http' => 0, 'stock_observation_error' => '', 'stock_failure_count' => 0, 'stock_job_marker' => '', 'stock_woo_result' => '', 'contexto_comercial' => '', 'precio_sin_iva' => null, 'precio_con_iva' => null, 'iva_porcentaje' => null, 'moneda' => 'EUR',
	) );
}
// The forms and manuals share a closed disclosure generated from the real pacing limits.
if ( ! function_exists( 'esc_html' ) ) { function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); } }
if ( ! function_exists( 'esc_html_e' ) ) { function esc_html_e( $value, $domain = '' ) { echo esc_html( $value ); } }
ob_start();
TCSUP_Stock_Admin::render_pacing_help();
$pacing_html = ob_get_clean();
tcsup_assert( false !== strpos( $pacing_html, '<details class="tcsup-card">' ) && ! preg_match( '/<details[^>]*\bopen\b/', $pacing_html ), 'pacing disclosure closed by default' );
foreach ( range( 1, 5 ) as $pacing_level ) {
	$limits = TCSUP_Stock_Job::limits( $pacing_level );
	$expected_row = '<tr><th scope="row">' . $pacing_level . '</th><td>' . $limits[0] . '</td><td>' . $limits[1] . '</td><td>' . $limits[3] . '</td></tr>';
	tcsup_assert( false !== strpos( $pacing_html, $expected_row ), 'rendered help matches runtime limits at level ' . $pacing_level );
}
$catalog_ui = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-catalog-automation.php' );
$stock_ui = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-stock-admin.php' );
$manual_ui = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-manual.php' );
tcsup_assert( 1 === substr_count( $catalog_ui, 'TCSUP_Stock_Admin::render_pacing_help();' ) && 1 === substr_count( $stock_ui, 'self::render_pacing_help();' ) && 2 === substr_count( $manual_ui, 'TCSUP_Stock_Admin::render_pacing_help();' ), 'shared help included in both synchronization forms and both manuals' );
tcsup_assert( 1 === preg_match( '/<details class="tcsup-card">\s*<summary>[^\r\n]*How synchronization works/', $catalog_ui ), 'general synchronization guidance is collapsible and closed by default' );
$adapter = new TCSUP_Stock_Adapter();
$row = tcsup_stock_row( 1, 'A', 'SKU-1', 'https://a.example/1' );
$available = $adapter->observe( tcsup_stock_html( tcsup_stock_product( 'SKU-1', 'InStock', 7 ) ), $row );
tcsup_assert( TCSUP_Stock_Adapter::confirmed( $available ) && 7 === $available['availability']['quantity'], 'exact available identity and integer quantity' );
$unavailable = $adapter->observe( tcsup_stock_html( tcsup_stock_product( 'SKU-1', 'OutOfStock' ) ), $row );
$changes = TCSUP_Stock_Store::changes( $row, $unavailable );
tcsup_assert( 'outofstock' === $changes['stock_estado'] && null === $changes['stock_cantidad'] && '12.0000' === $changes['stock_last_known_quantity'] && ! isset( $changes['stock_quantity_confirmed_at'] ), 'out of stock cannot retain old numeric quantity as current' );
$unknown = $adapter->observe( '<html>Access denied</html>', $row );
tcsup_assert( 'unknown' === $unknown['availability']['status'] && ! array_key_exists( 'stock_estado', TCSUP_Stock_Store::changes( $row, $unknown ) ), 'unknown preserves stock' );
$not_ok = $unavailable;
$not_ok['meta']['http_status'] = 202;
tcsup_assert( ! array_key_exists( 'stock_estado', TCSUP_Stock_Store::changes( $row, $not_ok ) ), 'even forged availability on HTTP 202 preserves intermediate stock' );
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
	public $term_relationships = 'fixture_term_relationships';
	public $term_taxonomy = 'fixture_term_taxonomy';
	public $categories = array();
	public $last_error = '';
	public $args = array();
	public $rows = array();
	public $locked = false;
	public $interrupt = false;
	public $writes = 0;
	public $history = array();
	public $insert_id = 0;

	public function prepare( $sql, ...$args ) { $this->args = 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args; return $sql; }
	public function get_var( $sql ) {
		if ( false !== strpos( $sql, 'GET_LOCK' ) ) {
			if ( $this->locked ) { return '0'; }
			$this->locked = true; return '1';
		}
		if ( false !== strpos( $sql, 'IS_USED_LOCK' ) ) { return $this->locked ? '1' : '0'; }
		if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) { $this->locked = false; return '1'; }
		if ( false !== strpos( $sql, 'SELECT stock_job_marker' ) ) { return $this->rows[ $this->args[1] ]['stock_job_marker'] ?? null; }
		if ( false !== strpos( $sql, 'SELECT stock_woo_result' ) ) {
			$row = $this->rows[ $this->args[1] ] ?? array();
			return ( $row['stock_job_marker'] ?? '' ) === $this->args[2] && ( $row['stock_checked_at'] ?? '' ) === $this->args[3] ? $row['stock_woo_result'] : null;
		}
		if ( false !== strpos( $sql, 'WHERE proveedor=%s AND (url_origen=%s OR url_canonica=%s)' ) ) {
			list( , $supplier, $url ) = $this->args;
			foreach ( $this->rows as $item ) {
				if ( $supplier === $item['proveedor'] && ( $url === $item['url_origen'] || $url === $item['url_canonica'] ) ) { return $item['id']; }
			}
			return null;
		}
		if ( false !== strpos( $sql, 'WHERE proveedor=%s AND (sku=%s OR proveedor_id_externo=%s' ) ) {
			list( , $supplier, $sku, $external, $mpn, , , $url ) = $this->args;
			foreach ( $this->rows as $item ) {
				if ( $supplier === $item['proveedor'] && ( $sku === $item['sku'] || $external === $item['proveedor_id_externo'] || ( '' !== $mpn && $mpn === $item['mpn'] ) || $url === $item['url_origen'] || $url === $item['url_canonica'] ) ) { return $item['id']; }
			}
			return null;
		}
		if ( false !== strpos( $sql, 'SELECT id FROM' ) ) {
			list( $table, $supplier, $country, $id, $field, $value ) = $this->args;
			foreach ( $this->rows as $item ) {
				if ( $item['id'] !== $id && $item['proveedor'] === $supplier && $item['pais_origen'] === $country && $item[ $field ] === $value ) { return $item['id']; }
			}
			return null;
		}
		throw new RuntimeException( 'Unexpected SQL: ' . $sql );
	}
	private function in_scope( $item, $args ) {
		list( $object, , $sku, , $woo, , $category_active, , , , $categories ) = $args;
		return ( ! $object || (int) $item['object_id'] === $object )
			&& ( '' === $sku || $sku === $item['sku'] || ( $woo && (int) $item['object_id'] === $woo ) )
			&& ( ! $category_active || ( '' !== $categories && array_intersect( explode( ',', $categories ), $this->categories[ $item['object_id'] ] ?? array() ) ) );
	}

	public function get_results( $sql, $format ) {
		if ( false !== strpos( $sql, 'WHERE object_id=%d AND estado_seleccion IN' ) ) {
			$id = $this->args[1];
			return array_values( array_filter( $this->rows, static function ( $row ) use ( $id ) { return (int) $row['object_id'] === (int) $id && in_array( $row['estado_seleccion'], array( 'aceptado', 'publicado', 'actualizar' ), true ); } ) );
		}
		if ( false !== strpos( $sql, 'stock_checked_at IS NOT NULL' ) ) {
			list( $table, $after, $supplier, , $status, , $http, , $id, , $since, , $limit ) = $this->args;
			tcsup_assert( 'fixture_seo_proveedores_productos' === $table && 101 === $limit, 'diagnostics only read bounded supplier observations' );
			$rows = array_filter( $this->rows, static function ( $item ) use ( $after, $supplier, $status, $http, $id, $since ) {
				return $item['id'] > $after && null !== $item['stock_checked_at']
					&& ( '' === $supplier || $supplier === $item['proveedor'] )
					&& ( '' === $status || $status === $item['stock_observation_status'] )
					&& ( $http < 0 || $http === (int) $item['stock_observation_http'] )
					&& ( ! $id || $id === $item['id'] )
					&& ( '' === $since || strcmp( $item['stock_checked_at'], $since ) >= 0 );
			} );
			ksort( $rows );
			return array_slice( array_values( $rows ), 0, $limit );
		}
		list( $table, $read_only, $accepted, $supplier, , $country, , $id ) = $this->args;
		$scope = array_slice( $this->args, 9 );
		$group = array();
		foreach ( $this->rows as $item ) {
			if ( ( ! $read_only && $item['estado_seleccion'] !== $accepted ) || ( $supplier && $item['proveedor'] !== $supplier ) || ( $country && $item['pais_origen'] !== $country ) || ( $id && $item['id'] !== $id ) || ! $this->in_scope( $item, $scope ) ) { continue; }
			$key = $item['proveedor'];
			if ( ! isset( $group[ $key ] ) ) { $group[ $key ] = array( 'proveedor' => $key, 'boundary' => 0, 'total' => 0 ); }
			$group[ $key ]['boundary'] = max( $group[ $key ]['boundary'], $item['id'] ); ++$group[ $key ]['total'];
		}
		ksort( $group ); return array_values( $group );
	}
	public function get_row( $sql, $format ) {
		if ( false !== strpos( $sql, 'SELECT id,object_id,precio_sin_iva,precio_con_iva,moneda FROM' ) ) {
			return $this->rows[ $this->args[1] ] ?? null;
		}
		if ( false !== strpos( $sql, 'WHERE catalog_id=%d ORDER BY fecha DESC' ) ) {
			$rows = array_values( array_filter( $this->history, function ( $row ) { return $row['catalog_id'] === $this->args[1]; } ) );
			return $rows ? end( $rows ) : null;
		}
		if ( false !== strpos( $sql, 'SELECT * FROM %i WHERE id=%d LIMIT 1' ) ) {
			return $this->rows[ $this->args[1] ] ?? null;
		}
		tcsup_assert( false !== strpos( $sql, 'SELECT c.id,c.proveedor,c.proveedor_id_externo' ) && false !== strpos( $sql, 'c.stock_job_marker,c.nombre,c.precio_sin_iva,c.precio_con_iva,c.iva_porcentaje,c.moneda FROM %i c' ), 'literal bounded projection with prepared table identifier' );
		list( $table, $any_supplier, $supplier, $read_only, $accepted, $cursor, $boundary, $country, , $id ) = $this->args;
		$scope = array_slice( $this->args, 11 );
		foreach ( $this->rows as $item ) {
			if ( ( $any_supplier || $item['proveedor'] === $supplier ) && ( $read_only || $item['estado_seleccion'] === $accepted ) && $item['id'] > $cursor && $item['id'] <= $boundary && ( ! $country || $item['pais_origen'] === $country ) && ( ! $id || $item['id'] === $id ) && $this->in_scope( $item, $scope ) ) { return $item; }
		}
		return null;
	}
	public function insert( $table, $data ) {
		tcsup_assert( $this->locked, 'all scheduled catalogue writes under lock' );
		if ( 'fixture_seo_proveedores_productos_historico' === $table ) {
			$this->history[] = $data;
			return 1;
		}
		tcsup_assert( 'fixture_seo_proveedores_productos' === $table && 'pendiente' === $data['estado_seleccion'] && empty( $data['object_id'] ), 'discovery inserts only unlinked pending rows' );
		$this->insert_id = max( array_keys( $this->rows ) ?: array( 0 ) ) + 1;
		$this->rows[ $this->insert_id ] = array_merge( tcsup_stock_row( $this->insert_id, $data['proveedor'], $data['sku'], $data['url_origen'] ), array( 'object_id' => null ), $data );
		return 1;
	}
	public function update( $table, $data, $where ) {
		tcsup_assert( $this->locked && 'fixture_seo_proveedores_productos' === $table, 'write only supplier inventory under lock' );
		foreach ( array_keys( $data ) as $field ) { tcsup_assert( 0 === strpos( $field, 'stock_' ) || ( ! empty( $GLOBALS['tcsup_catalog_price_test'] ) && in_array( $field, array( 'precio_sin_iva', 'precio_con_iva' ), true ) ), 'only explicit scheduled supplier prices and stock; no content or selection writes' ); }
		$id = $where['id'];
		foreach ( $where as $key => $value ) {
			if ( $this->rows[ $id ][ $key ] !== $value ) { return 0; }
		}
		$changed = array_merge( $this->rows[ $id ], $data );
		if ( $changed === $this->rows[ $id ] ) { return 0; }
		$this->rows[ $id ] = $changed;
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
tcsup_assert( 2 === count( $s['cycles'] ) && $s['cycles'][1]['next_cycle'] >= time() + DAY_IN_SECONDS - 2 && 1 === $s['cycles'][1]['processed'], 'completed cycles retained across jobs' );
TCSUP_Stock_Job::command( 'stop' );

// A read-only scan covers pending rows too, shares the persistent worker and cannot write stock.
$db->categories = array( 106 => array( 55 ) );
$fixture = tcsup_stock_product( 'SKU-6', 'OutOfStock' );
$fixture['offers']['price'] = '12.30';
$fixture['offers']['priceCurrency'] = 'EUR';
$GLOBALS['tcsup_stock_responses']['https://b.example/6'] = array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( $fixture ) ) );
$before = $db->rows;
$writes = $db->writes;
$filters = array( 'supplier' => 'B', 'country' => 'ES', 'id' => 0, 'level' => 2, 'repeat' => true, 'woo' => true, 'read_only' => true, 'scope' => array( 'sku' => 'SKU-6', 'categories' => array( 55 ) ) );
$s = TCSUP_Stock_Job::command( 'start', $filters );
tcsup_assert( 1 === $s['total'] && ! $s['woo'] && ! $s['repeat'], 'preview has the same filters but no writes or repetition' );
$s = tcsup_stock_tick();
tcsup_assert( $before === $db->rows && $writes === $db->writes && 1 === $s['processed'], 'read-only scan leaves every inventory field intact' );
tcsup_assert( 'preview' === $s['last']['mode'] && '12.30' === $s['last']['preview']['price'] && 'EUR' === $s['last']['preview']['currency'] && 'OutOfStock' === $s['last']['preview']['stock'] && 'not_requested' === $s['last']['woo_result'], 'single direct observation retains informational price and stock' );
for ( $i = 0; $i < 3 && 'completed' !== $s['status']; ++$i ) { $s = tcsup_stock_tick(); }
tcsup_assert( 'completed' === $s['status'] && 3 === count( $s['cycles'] ) && 'preview' === $s['cycles'][2]['mode'], 'preview has a completed cycle history' );
$filters['read_only'] = false; $filters['woo'] = false; $filters['repeat'] = false;
$s = TCSUP_Stock_Job::command( 'start', $filters );
tcsup_assert( 0 === $s['total'], 'same filters cannot write a pending inventory row' );
TCSUP_Stock_Job::command( 'stop' );
$filters['read_only'] = true; $filters['scope']['categories'] = array();
$s = TCSUP_Stock_Job::command( 'start', $filters );
tcsup_assert( 0 === $s['total'], 'empty hierarchy intersection never widens scope' );
TCSUP_Stock_Job::command( 'stop' );

// HTTP 202 may contain an intermediate page, not trustworthy availability.
$GLOBALS['tcsup_smoke_options'] = array();
$db->rows = array(
	1 => tcsup_stock_row( 1, 'A', 'SKU-1', 'https://a.example/1' ),
	2 => tcsup_stock_row( 2, 'A', 'SKU-2', 'https://a.example/2' ),
	3 => tcsup_stock_row( 3, 'A', 'SKU-3', 'https://a.example/3' ),
	4 => tcsup_stock_row( 4, 'A', 'SKU-4', 'https://a.example/4' ),
	5 => tcsup_stock_row( 5, 'B', 'SKU-5', 'https://b.example/5' ),
);
$body = tcsup_stock_html( tcsup_stock_product( 'SKU-1', 'InStock', 99 ) );
$GLOBALS['tcsup_stock_responses'] = array(
	'https://a.example/1' => array( 'response' => array( 'code' => 202, 'headers' => array( 'retry-after' => '900', 'content-type' => 'text/html; charset=UTF-8' ), 'body' => $body ) ),
	'https://a.example/2' => array( 'response' => array( 'code' => 202 ) ),
	'https://a.example/3' => array( 'response' => array( 'code' => 202 ) ),
	'https://b.example/5' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'SKU-5', 'InStock', 7 ) ) ) ),
);
$GLOBALS['tcsup_stock_http'] = array();
$filters = array( 'supplier' => '', 'country' => 'ES', 'id' => 0, 'level' => 5, 'repeat' => false );
$s = TCSUP_Stock_Job::command( 'start', $filters );
$s = tcsup_stock_tick();
tcsup_assert( 1 === $s['processed'] && $s['queue'][0]['until'] >= time() + 895 && $s['effective'] <= 3, '202 defers immediately, respecting Retry-After' );
tcsup_assert( '12.0000' === $db->rows[1]['stock_cantidad'] && 'http_202' === $db->rows[1]['stock_observation_error'] && null === $db->rows[1]['stock_availability_confirmed_at'], '202 with Product JSON never confirms stock' );
$event = $s['recent'][0];
tcsup_assert( 'http_202' === $event['error'] && 202 === $event['http'] && 'text/html' === $event['response']['content_type'] && strlen( $body ) === $event['response']['bytes'] && isset( $event['seconds'] ) && ! isset( $event['response']['body'] ), 'safe diagnostic event with latency, MIME and size, no body' );
$s = tcsup_stock_tick();
tcsup_assert( 2 === $s['processed'] && 7 === $db->rows[5]['stock_cantidad'], '202 does not block unrelated suppliers' );
$s = tcsup_stock_tick();
$s = tcsup_stock_tick();
tcsup_assert( 2 === count( $GLOBALS['tcsup_stock_http'] ), 'deferred host receives no further HTTP before cooldown' );
for ( $i = 0; $i < 2; ++$i ) {
	$s['queue'][0]['until'] = time() - 1;
	$s['hosts'] = array();
	update_option( TCSUP_Stock_Job::OPTION, $s, false );
	$s = tcsup_stock_tick();
}
tcsup_assert( 3 === $s['queue'][0]['errors'] && $s['queue'][0]['until'] >= time() + 21595 && 4 === count( $GLOBALS['tcsup_stock_http'] ), 'third 202 imposes at least six-hour cooldown' );
tcsup_assert( '' === $db->rows[4]['stock_job_marker'], 'fourth reference not queried during circuit breaker' );
$diag = array( 'supplier' => 'A', 'status' => 'error', 'http' => 202, 'id' => 0, 'since' => '', 'after' => 0 );
$page = TCSUP_Stock_Store::diagnostics( $diag );
tcsup_assert( 3 === count( $page['rows'] ) && null === $page['next_after'], 'diagnostics filter saved latest observations including 202' );
tcsup_assert( 3 === count( TCSUP_Stock_Admin::recent_events( $s, $diag ) ), 'recent event filter' );
$old_event = $s['recent'][0];
$s['recent'] = array_fill( 0, 101, $old_event );
tcsup_assert( 100 === count( TCSUP_Stock_Admin::recent_events( $s, $diag ) ), 'recent history bounded even with oversized old state' );
for ( $id = 10; $id < 115; ++$id ) {
	$item = tcsup_stock_row( $id, 'A', 'SKU-' . $id, 'https://a.example/item' );
	$item['stock_checked_at'] = gmdate( 'Y-m-d H:i:s' );
	$item['stock_observation_status'] = 'error';
	$item['stock_observation_http'] = 202;
	$item['stock_observation_error'] = 'http_error';
	$db->rows[ $id ] = $item;
}
$page = TCSUP_Stock_Store::diagnostics( $diag );
tcsup_assert( 100 === count( $page['rows'] ) && null !== $page['next_after'], 'latest observation report bounded and exposes next cursor' );
$diag['after'] = $page['next_after'];
$page = TCSUP_Stock_Store::diagnostics( $diag );
tcsup_assert( 8 === count( $page['rows'] ) && null === $page['next_after'], 'subsequent report page includes legacy observations without rescan' );
TCSUP_Stock_Job::command( 'stop' );

// Adaptive direct pacing: exercise real worker checkpoints without waiting or making live HTTP requests.
$db = new TCSUP_Stock_Test_DB();
$GLOBALS['wpdb'] = $db;
$GLOBALS['tcsup_smoke_options'] = array();
$GLOBALS['tcsup_stock_http'] = array();
$GLOBALS['tcsup_stock_responses'] = array();
for ( $id = 1; $id <= 55; ++$id ) {
	$url = 'https://pace.example/' . $id;
	$db->rows[ $id ] = tcsup_stock_row( $id, 'Pace', 'PACE-' . $id, $url );
	$GLOBALS['tcsup_stock_responses'][ $url ] = array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'PACE-' . $id, 'InStock', 7 ) ) ) );
}
$GLOBALS['tcsup_stock_responses']['https://pace.example/1'] = array( 'response' => array( 'code' => 202 ) );
$GLOBALS['tcsup_stock_responses']['https://pace.example/53'] = array( 'response' => array( 'code' => 404 ) );
$GLOBALS['tcsup_stock_responses']['https://pace.example/54'] = array( 'response' => array( 'code' => 429, 'headers' => array( 'retry-after' => '900' ) ) );
$GLOBALS['tcsup_stock_responses']['https://pace.example/55'] = array( 'response' => array( 'code' => 403 ) );
$s = TCSUP_Stock_Job::command( 'start', array( 'supplier' => 'Pace', 'country' => 'ES', 'id' => 0, 'level' => 3, 'repeat' => false ) );
tcsup_assert( 2 === $s['effective'] && 55 === $s['total'], 'starts below administrator ceiling' );
$s = tcsup_stock_tick();
tcsup_assert( 1 === $s['effective'] && $s['queue'][0]['until'] >= time() + 295 && 0 === $s['healthy_streak'], '202 reduces speed and retains five-minute host cooldown' );
TCSUP_Stock_Job::tick( $s['token'], $s['step'] );
tcsup_assert( 1 === count( $GLOBALS['tcsup_stock_http'] ), 'no request before persisted due time' );
$s = tcsup_stock_tick();
tcsup_assert( 1 === count( $GLOBALS['tcsup_stock_http'] ), 'even a forced early tick cannot bypass host cooldown' );
// Simulate the end of the provider's cooldown, and a persisted pre-upgrade checkpoint.
$s['queue'][0]['until'] = time() - 1;
$s['hosts'] = array();
unset( $s['pace_host'], $s['healthy_streak'] );
update_option( TCSUP_Stock_Job::OPTION, $s, false );
for ( $i = 1; $i <= 15; ++$i ) {
	$s = tcsup_stock_tick();
	tcsup_assert( $s['processed'] === $i + 1, 'one HTTP observation per tick during recovery' );
	if ( 0 === $i % 5 ) {
		tcsup_assert( $s['due'] >= time() + 119 && 120 === $s['last']['next_delay'], 'level one rests for two minutes at block boundary, including promotion' );
	}
	if ( $i < 15 ) {
		tcsup_assert( 1 === $s['effective'], 'no early promotion' );
	}
}
tcsup_assert( 2 === $s['effective'] && 0 === $s['healthy_streak'], '15 verified fast responses restore level two only after block rest' );
for ( $i = 1; $i <= 16; ++$i ) {
	$s = tcsup_stock_tick();
	if ( 0 === $i % 8 ) {
		tcsup_assert( $s['due'] >= time() + 89 && 90 === $s['last']['next_delay'], 'level two retains ninety-second rests' );
	}
}
tcsup_assert( 3 === $s['effective'], 'next verified blocks recover to administrator level' );
for ( $i = 1; $i <= 20; ++$i ) {
	$s = tcsup_stock_tick();
	tcsup_assert( 3 === $s['effective'], 'never exceeds configured ceiling' );
	if ( 0 === $i % 10 ) {
		tcsup_assert( $s['due'] >= time() + 59 && 60 === $s['last']['next_delay'], 'level three retains one-minute rests' );
	}
}
$s = tcsup_stock_tick();
tcsup_assert( 404 === $s['last']['http'] && 0 === $s['healthy_streak'] && 3 === $s['effective'] && '12.0000' === $db->rows[53]['stock_cantidad'], '404 clears success streak without changing stock' );
$s = tcsup_stock_tick();
tcsup_assert( 2 === $s['effective'] && $s['queue'][0]['until'] >= time() + 895 && '12.0000' === $db->rows[54]['stock_cantidad'], '429 reduces speed and respects a longer Retry-After' );
$s = tcsup_stock_tick();
tcsup_assert( 54 === count( $GLOBALS['tcsup_stock_http'] ), '429 cooldown blocks further requests' );
$s['queue'][0]['until'] = time() - 1;
$s['hosts'] = array();
update_option( TCSUP_Stock_Job::OPTION, $s, false );
$s = tcsup_stock_tick();
tcsup_assert( 403 === $s['last']['http'] && $s['queue'][0]['until'] >= time() + 21595 && '12.0000' === $db->rows[55]['stock_cantidad'], 'access denied rests at least six hours and does not change stock' );
tcsup_assert( 55 === count( $GLOBALS['tcsup_stock_http'] ), 'exactly one request per processed reference, no parallel or retry multiplication' );
TCSUP_Stock_Job::command( 'stop' );

// Scheduled catalogue pilot: one worker, civil-time appointments, exact prices and bounded indexed discovery.
$db = new TCSUP_Stock_Test_DB();
$GLOBALS['wpdb'] = $db;
$GLOBALS['tcsup_smoke_options'] = array( 'seo_ojeador_shopping_settings' => array( 'api_key' => 'fixture-secret' ) );
$GLOBALS['tcsup_catalog_price_test'] = true;
$GLOBALS['tcsup_discovery_queries'] = array();
$db->rows = array( 1 => tcsup_stock_row( 1, 'A', 'SKU-1', 'https://a.example/1' ), 2 => tcsup_stock_row( 2, 'B', 'SKU-2', 'https://b.example/2' ) );
$db->rows[1]['precio_con_iva'] = '12.100000';
$db->rows[1]['precio_sin_iva'] = '10.000000';
$db->rows[1]['iva_porcentaje'] = '21.0000';
$db->rows[1]['object_id'] = null;
$offer = tcsup_stock_product( 'SKU-1', 'InStock', 3 );
$offer['offers']['price'] = '24.20';
$offer['offers']['priceCurrency'] = 'EUR';
$offer['offers']['valueAddedTaxIncluded'] = true;
$new = tcsup_stock_product( 'NEW-3', 'OutOfStock' );
$new['name'] = 'New solder product';
$new['url'] = 'https://a.example/new';
$new['productID'] = 'EXT-3';
$new['offers']['price'] = '5.00';
$new['offers']['priceCurrency'] = 'EUR';
$duplicate = $new;
$duplicate['sku'] = 'SKU-1';
$duplicate['url'] = 'https://a.example/duplicate';
$duplicate['productID'] = 'EXT-other';
$wrong = $new;
$wrong['url'] = 'https://a.example/unrelated';
$GLOBALS['tcsup_stock_responses'] = array(
	'https://a.example/1' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( $offer ) ) ),
	'https://a.example/new' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( $new ) ) ),
	'https://a.example/duplicate' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( $duplicate ) ) ),
	'https://a.example/category' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( $wrong ) ) ),
	'https://b.example/2' => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'SKU-2', 'InStock' ) ) ) ),
);
$GLOBALS['tcsup_discovery_fixture'] = array( 'search_metadata' => array( 'status' => 'Success' ), 'organic_results' => array(
	array( 'link' => 'https://a.example/1' ), array( 'link' => 'https://a.example/new?utm_source=google' ), array( 'link' => 'https://a.example/duplicate' ), array( 'link' => 'https://a.example/category' ),
	array( 'link' => 'https://b.example/intruder' ), array( 'link' => 'https://a.example/item?variant=7' ), array( 'link' => 'https://a.example/' ),
) );
$input = array( 'supplier' => 'A', 'host' => 'a.example', 'hour' => '04:00', 'country' => '', 'market' => 'es-ES', 'search' => 'both', 'keywords' => 'solder', 'price_basis' => 'gross', 'level' => '5', 'days' => '1', 'woo' => '0', 'enabled' => '1' );
$tz = new DateTimeZone( 'Europe/Madrid' );
$before_dst = ( new DateTimeImmutable( '2026-03-28 04:00:00', $tz ) )->getTimestamp();
$after_dst = TCSUP_Catalog_Automation::next_due( $before_dst, '04:00', 1, $tz, true );
tcsup_assert( 23 * HOUR_IN_SECONDS === $after_dst - $before_dst, 'calendar appointment preserves civil hour across DST' );
$pricing = TCSUP_Catalog_Automation::price_changes( $db->rows[1], $adapter->observe( tcsup_stock_html( $offer ), $db->rows[1] ), 'gross' );
tcsup_assert( '24.200000' === $pricing['changes']['precio_con_iva'] && '20.000000' === $pricing['changes']['precio_sin_iva'], 'verified gross offer calculates known VAT' );
tcsup_assert( ! TCSUP_Catalog_Automation::price_changes( $db->rows[1], $adapter->observe( tcsup_stock_html( $offer ), $db->rows[1] ), 'net' )['changes'], 'contradictory tax basis cannot change price' );
$ambiguous = $adapter->observe( tcsup_stock_html( array( $offer, $offer ) ), $db->rows[1] );
tcsup_assert( ! TCSUP_Catalog_Automation::price_changes( $db->rows[1], $ambiguous, 'gross' )['changes'], 'ambiguous offer cannot change price' );
tcsup_assert( ! TCSUP_Catalog_Automation::price_host_matches( $db->rows[1], 'b.example' ), 'different host cannot change price' );
tcsup_assert( 'a.example' === TCSUP_Catalog_Automation::normalize( array_merge( $input, array( 'host' => 'https://www.a.example/catalog' ) ), 7 )['host'], 'full supplier URL is normalized to its domain' );
tcsup_assert( is_wp_error( TCSUP_Catalog_Automation::normalize( array_merge( $input, array( 'host' => 'https://user:pass@a.example/' ) ), 7 ) ), 'credential-bearing supplier URL rejected' );
tcsup_assert( is_wp_error( TCSUP_Catalog_Automation::normalize( array_merge( $input, array( 'host' => 'https://a.example:8080/' ) ), 7 ) ), 'supplier URL with explicit port rejected' );
tcsup_assert( 'https://a.example/' === TCSUP_Profiles::scan_url( 'www.a.example/path' ) && TCSUP_Profiles::valid_scan_source( 'both' ) && ! TCSUP_Profiles::valid_scan_source( 'unknown' ), 'profile scan preferences normalize and constrain discovery sources' );
$manual = TCSUP_Stock_Job::command( 'start', array( 'supplier' => 'B', 'country' => '', 'id' => 2, 'level' => 2, 'repeat' => false ) );
tcsup_assert( true === TCSUP_Catalog_Automation::configure( $input, 7, true ), 'save and queue without replacing a running scan' );
tcsup_assert( $manual['token'] === TCSUP_Stock_Job::state()['token'] && ! $GLOBALS['tcsup_discovery_queries'], 'manual worker not interrupted, no search on config save' );
TCSUP_Stock_Job::command( 'stop' );
TCSUP_Catalog_Automation::dispatch();
$s = TCSUP_Stock_Job::state();
tcsup_assert( 'A' === $s['supplier'] && 1 === $s['total'] && 7 === $s['owner'], 'scheduled job reuses worker with saved owner' );
for ( $i = 0; $i < 25 && 'completed' !== $s['status']; ++$i ) { $s = tcsup_stock_tick(); }
tcsup_assert( 'completed' === $s['status'] && 1 === $s['processed'], 'scheduled catalogue completes without re-scanning existing product' );
tcsup_assert( array( 'google', 'bing' ) === $GLOBALS['tcsup_discovery_queries'], 'one paid request per selected engine, no fallback multiplication' );
tcsup_assert( '24.200000' === $db->rows[1]['precio_con_iva'] && '20.000000' === $db->rows[1]['precio_sin_iva'] && 'aceptado' === $db->rows[1]['estado_seleccion'] && 1 === $s['price_counts']['updated'], 'same direct stock observation updates only opted-in supplier prices' );
tcsup_assert( 3 === count( $db->rows ) && 'NEW-3' === $db->rows[3]['sku'] && 'pendiente' === $db->rows[3]['estado_seleccion'] && null === $db->rows[3]['object_id'], 'only unambiguous new product inserted pending, duplicate and category rejected' );
tcsup_assert( 1 === $s['discovery']['counts']['inserted_pending'] && 2 === $s['discovery']['counts']['existing'] && 1 === $s['discovery']['counts']['unverified'], 'discovery counters and deduplication are durable' );
tcsup_assert( 3 === count( $db->history ) && 'catalog_auto' === $db->history[1]['origen'], 'old and new supplier prices plus pending observation are retained' );
tcsup_assert( $s['cycles'][ count( $s['cycles'] ) - 1 ]['discovery']['inserted_pending'] === 1, 'completed run retains discovery summary' );
TCSUP_Catalog_Automation::dispatch();
tcsup_assert( 'completed' === TCSUP_Stock_Job::state()['status'], 'same scheduled occurrence cannot restart' );
unset( $GLOBALS['tcsup_catalog_price_test'] );

$GLOBALS['wpdb'] = $prior_db;
$GLOBALS['tcsup_smoke_options'] = $prior_options;
echo "Supplier stock worker smoke passed\n";
