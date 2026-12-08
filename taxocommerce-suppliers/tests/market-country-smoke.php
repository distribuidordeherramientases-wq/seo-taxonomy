<?php
/** Regression for market-aware manual CSV import. No real database or WordPress changes. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

function __( $message, $domain = '' ) { return $message; }
function WC() { return (object) array( 'countries' => new TCSUP_Test_Countries() ); }
class TCSUP_Test_Countries {
	public function get_countries() { return array( 'ES' => 'Spain', 'FR' => 'France', 'DE' => 'Germany', 'GB' => 'United Kingdom', 'JP' => 'Japan' ); }
}
function get_option( $key, $default = false ) { return $default; }
function get_current_user_id() { return 1; }
function get_transient( $key ) { return $GLOBALS['csv_state']; }
function delete_transient( $key ) { $GLOBALS['csv_state'] = array(); }
function check_admin_referer( $action ) {}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return $value; }
function map_deep( $value, $callback ) { return array_map( $callback, $value ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_Error {}
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-08 10:00:00'; }
function wp_generate_uuid4() { return uniqid( 'test-', true ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function esc_url_raw( $value ) { return $value; }
class TCSUP_Schema { public static function catalog_table() { return 'fixture_catalog'; } }
class TCSUP_Price_History { public static function capture( $id, $source ) {} }

class TCSUP_Test_Market_DB {
	public $rows = array();
	public $last_error = '';
	public $insert_id = 0;
	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_results( $prepared, $format ) {
		list( $query, $args ) = $prepared;
		$matches = array();
		foreach ( $this->rows as $row ) {
			if ( $row['proveedor'] !== $args[1] ) { continue; }
			if ( false !== strpos( $query, 'AND %i=%s' ) ) {
				if ( ( $row[ $args[2] ] ?? '' ) !== $args[3] || ( '' !== $args[4] && ! in_array( $row['pais_origen'], array( '', $args[4] ), true ) ) ) { continue; }
			} else {
				if ( $row['pais_origen'] !== $args[2] || $row['proveedor_id_externo'] !== $args[3] ) { continue; }
				if ( false !== strpos( $query, 'source_row_key=%s' ) && ( $row['source_row_key'] ?? '' ) !== $args[4] ) { continue; }
				if ( false !== strpos( $query, "source_row_key=''" ) && ( ( $row['source_row_key'] ?? '' ) !== '' || $row['sku'] !== $args[4] || $row['nombre'] !== $args[5] ) ) { continue; }
				if ( false !== strpos( $query, 'source_row_key=%s AND sku=%s' ) && ( $row['sku'] !== $args[5] || $row['nombre'] !== $args[6] ) ) { continue; }
			}
			$matches[] = $row;
		}
		return array_slice( $matches, 0, 2 );
	}
	public function get_row( $prepared, $format ) { return $this->get_results( $prepared, $format )[0] ?? null; }
	public function insert( $table, $data ) {
		$id = ++$this->insert_id;
		$this->rows[ $id ] = array_merge( array( 'id' => $id, 'object_id' => 0 ), $data );
		return 1;
	}
	public function update( $table, $data, $where ) {
		$this->rows[ $where['id'] ] = array_merge( $this->rows[ $where['id'] ], $data );
		return 1;
	}
}
function tcsup_market_assert( $condition, $message ) {
	if ( ! $condition ) { fwrite( STDERR, "FAIL market import: {$message}\n" ); exit( 1 ); }
}
require dirname( __DIR__ ) . '/includes/class-tcsup-csv.php';
$GLOBALS['wpdb'] = new TCSUP_Test_Market_DB();
function tcsup_import_fixture( $csv, $default = '', $provider = 'Example Supplier', $mode = 'canonical', $mapping = array() ) {
	$path = tempnam( sys_get_temp_dir(), 'tcsup-market-' );
	file_put_contents( $path, $csv );
	$GLOBALS['csv_state'] = array( 'path' => $path, 'delimiter' => ';', 'provider' => $provider, 'template_id' => $mode );
	$_POST = array( 'provider' => $provider, 'template_id' => $mode, 'default_country' => $default, 'mapping' => $mapping ?: array( 'proveedor_id_externo' => '0', 'sku' => '1', 'nombre' => '2', 'pais_origen' => '3' ) );
	$method = new ReflectionMethod( TCSUP_CSV::class, 'process_import' );
	$method->setAccessible( true );
	try { return $method->invoke( null ); } finally { unlink( $path ); }
}
$db = $GLOBALS['wpdb'];
$header = "id;sku;name;country\n";
$r = tcsup_import_fixture( $header . "A;SKU-A;Original;\nB;SKU-B;Foreign;FR\nC;SKU-C;Invalid;ESP\n", 'es' );
tcsup_market_assert( 2 === $r['new'] && 1 === $r['errors'], 'fallback and explicit country accepted; invalid CSV country rejected' );
tcsup_market_assert( 'ES' === $db->rows[1]['pais_origen'] && 'FR' === $db->rows[2]['pais_origen'], 'explicit CSV market takes precedence' );
$r = tcsup_import_fixture( "id;sku;name\nD;SKU-D;Missing\n" );
tcsup_market_assert( 1 === $r['errors'] && 0 === $r['new'], 'new countryless reference skipped' );
$r = tcsup_import_fixture( "id;sku;name\nA;SKU-A;Edited\n" );
tcsup_market_assert( 1 === $r['updated'] && 'ES' === $db->rows[1]['pais_origen'], 'partial import preserves existing market' );
$r = tcsup_import_fixture( $header . "A;SKU-A;French variant;FR\n" );
tcsup_market_assert( 1 === $r['new'] && 'ES' === $db->rows[1]['pais_origen'] && 'FR' === $db->rows[3]['pais_origen'], 'same supplier identity can exist in distinct markets' );
$r = tcsup_import_fixture( "id;sku;name\nA;SKU-A;Ambiguous\n" );
tcsup_market_assert( 1 === $r['errors'] && 0 === $r['updated'] && 0 === $r['new'], 'missing country cannot select between multiple markets' );
$r = tcsup_import_fixture( "id;sku;name\nA;SKU-A;French update\n", 'FR' );
tcsup_market_assert( 1 === $r['updated'] && 'Edited' === $db->rows[1]['nombre'] && 'French update' === $db->rows[3]['nombre'], 'selected market isolates reimport' );
$r = tcsup_import_fixture( $header . "X;SKU-X;Test;ES\n", 'ZZ' );
tcsup_market_assert( 'market_country' === $r['tc_error'] && 3 === count( $db->rows ), 'invalid form country refuses import' );
$db->insert( 'fixture_catalog', array( 'proveedor' => 'Example Supplier', 'proveedor_id_externo' => 'L', 'sku' => 'LEGACY', 'nombre' => 'Legacy', 'pais_origen' => '', 'object_id' => 700 ) );
$r = tcsup_import_fixture( "id;sku;name\nL;LEGACY;Legacy\n", 'JP' );
tcsup_market_assert( 1 === $r['updated'] && 'JP' === $db->rows[4]['pais_origen'] && 700 === $db->rows[4]['object_id'], 'unassigned legacy row gets explicit fallback without new row or link change' );
$r = tcsup_import_fixture( "id;sku;price\nA;SKU-A;12\n", 'FR', 'Example Supplier', 'price_update', array( 'proveedor_id_externo' => '0', 'sku' => '1', 'precio_con_iva' => '2' ) );
tcsup_market_assert( 1 === $r['updated'] && '12' === $db->rows[3]['precio_con_iva'] && ! isset( $db->rows[1]['precio_con_iva'] ) && 'FR' === $db->rows[3]['pais_origen'], 'price-only update scoped to selected market' );
$legacy_base = hash( 'sha256', wp_json_encode( array( '', 'p_123456789012', 'Legacy V', '123456789012' ) ) );
$legacy_key = hash( 'sha256', $legacy_base . ':1' );
$db->insert( 'fixture_catalog', array( 'proveedor' => 'VEVOR', 'proveedor_id_externo' => '123456789012', 'sku' => 'p_123456789012', 'nombre' => 'Legacy V', 'pais_origen' => 'ES', 'source_row_key' => $legacy_key, 'object_id' => 701 ) );
$r = tcsup_import_fixture( "Name;URL to product;categoryPath;URL to image;Currency;Sales\nLegacy V;https://vevor.es/p_123456789012;Tools;;EUR;25\n", 'FR', 'VEVOR' );
tcsup_market_assert( 1 === $r['updated'] && 0 === $r['new'] && 'ES' === $db->rows[5]['pais_origen'] && 701 === $db->rows[5]['object_id'], 'regional URL country wins and previously generated countryless key recovers existing row' );
tcsup_market_assert( $legacy_key !== $db->rows[5]['source_row_key'], 'recovered variant uses normalized market key' );
echo "Suppliers market CSV regression: PASS\n";
