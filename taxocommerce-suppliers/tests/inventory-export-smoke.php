<?php
/** Exercise the real AJAX callback against a read-only database fixture. */
defined( 'ABSPATH' ) || define( 'ABSPATH', dirname( __DIR__ ) . '/' );
defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
require_once dirname( __DIR__ ) . '/includes/class-tcsup-schema.php';
require_once dirname( __DIR__ ) . '/includes/class-tcsup-admin.php';
if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability ) { return $GLOBALS['tcsup_export_permitted']; }
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) { return stripslashes( $value ); }
}
if ( ! function_exists( 'check_ajax_referer' ) ) {
	function check_ajax_referer( $action ) {
		tcsup_assert( 'tcsup_inventory_export' === $action, 'export nonce action' );
		if ( ! $GLOBALS['tcsup_export_nonce'] ) { throw new TCSUP_Export_Response( 403, array() ); }
	}
}
if ( ! function_exists( 'wp_send_json_error' ) ) {
	function wp_send_json_error( $data, $status = 400 ) { throw new TCSUP_Export_Response( $status, $data ); }
}
if ( ! function_exists( 'wp_send_json_success' ) ) {
	function wp_send_json_success( $data ) { throw new TCSUP_Export_Response( 200, $data ); }
}
final class TCSUP_Export_Response extends Exception {
	public $payload;
	public function __construct( $status, $payload ) { parent::__construct( 'AJAX', $status ); $this->payload = $payload; }
}
final class TCSUP_Export_Test_DB {
	public $prefix = 'fixture_';
	public $last_error = '';
	public $sql = '';
	public $args = array();
	public $calls = 0;
	public $rows = array();
	public function esc_like( $value ) { return addcslashes( $value, '_%\\' ); }
	public function prepare( $sql, ...$args ) { $this->sql = $sql; $this->args = $args; return $sql; }
	public function get_results( $sql, $format ) { ++$this->calls; return $this->rows; }
}
function tcsup_export_request( $input ) {
	$_POST = $input;
	try { TCSUP_Admin::inventory_export_batch(); } catch ( TCSUP_Export_Response $response ) { return $response; }
	throw new RuntimeException( 'Missing AJAX response' );
}
$previous_db = $GLOBALS['wpdb'] ?? null;
$previous_post = $_POST;
$GLOBALS['wpdb'] = new TCSUP_Export_Test_DB();
$db = $GLOBALS['wpdb'];
$GLOBALS['tcsup_export_permitted'] = false;
$GLOBALS['tcsup_export_nonce'] = true;
tcsup_assert( 403 === tcsup_export_request( array() )->getCode() && 0 === $db->calls, 'inventory export checks capability before database access' );
$GLOBALS['tcsup_export_permitted'] = true;
$GLOBALS['tcsup_export_nonce'] = false;
tcsup_assert( 403 === tcsup_export_request( array() )->getCode() && 0 === $db->calls, 'inventory export requires nonce' );
$GLOBALS['tcsup_export_nonce'] = true;
tcsup_assert( 400 === tcsup_export_request( array( 'supplier' => array( 'unexpected' ) ) )->getCode() && 0 === $db->calls, 'invalid filter does not broaden export' );
$db->rows = array( array( 'id' => '17', 'object_id' => '42', 'sku' => '00123', 'descripcion' => "Texto, \"citado\"\nLínea", 'precio_sin_iva' => '0.000000', 'raw_json' => 'private' ) );
$result = tcsup_export_request( array( 'supplier' => 'Test', 'selection' => 'aceptado', 'country' => 'es', 's' => 'A%_B', 'cursor' => '10', 'linked' => '1', 'batch_size' => '1' ) );
tcsup_assert( 200 === $result->getCode(), 'export callback returns success' );
$data = $result->payload;
tcsup_assert( 29 === count( $data['headers'] ) && 29 === count( $data['rows'][0] ), 'stable 29-column export' );
$item = array_combine( $data['headers'], $data['rows'][0] );
tcsup_assert( '00123' === $item['sku'] && '0.000000' === $item['precio_sin_iva'] && "Texto, \"citado\"\nLínea" === $item['descripcion'], 'preserve SKU, zero price and multiline description' );
tcsup_assert( ! isset( $item['raw_json'] ) && ! isset( $item['snapshot_aplicado'] ), 'exclude raw internal data' );
tcsup_assert( 17 === $data['cursor'] && false === $data['done'], 'full batch advances cursor' );
tcsup_assert( array( 'fixture_seo_proveedores_productos', 10, 'Test', 'Test', 'aceptado', 'aceptado', 'ES', 'ES', 'A%_B', '%A\\%\\_B%', '%A\\%\\_B%', '%A\\%\\_B%', 1, 1 ) === $db->args, 'combined filters and escaped wildcards' );
tcsup_assert( false !== strpos( $db->sql, 'id>%d' ) && false !== strpos( $db->sql, 'object_id>0' ) && false !== strpos( $db->sql, 'ORDER BY id ASC LIMIT %d' ) && false === strpos( $db->sql, 'OFFSET' ), 'stable pagination and linked filter in SQL' );
$db->rows = array();
$data = tcsup_export_request( array( 'cursor' => '17', 'batch_size' => '999999' ) )->payload;
tcsup_assert( true === $data['done'] && 17 === $data['cursor'] && array() === $data['rows'] && 200 === end( $db->args ), 'empty final batch and server-side limit' );
$db->last_error = 'fixture error';
tcsup_assert( 500 === tcsup_export_request( array() )->getCode(), 'database failure is not a successful empty export' );
$GLOBALS['wpdb'] = $previous_db;
$_POST = $previous_post;
echo "Supplier inventory export smoke passed\n";
