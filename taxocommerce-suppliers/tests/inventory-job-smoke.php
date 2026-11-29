<?php
/** Persistent export regression: separate scheduler calls, checkpoints and ownership. */
require_once dirname( __DIR__ ) . '/includes/class-tcsup-inventory-export.php';

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		public function __construct( $code ) { $this->code = $code; }
		public function get_error_code() { return $this->code; }
	}
}
if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $value ) { return $value instanceof WP_Error; }
}
if ( ! function_exists( 'update_option' ) ) {
	function update_option( $key, $value, $autoload = false ) { $GLOBALS['tcsup_smoke_options'][ $key ] = $value; return true; }
}
if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( $key ) { unset( $GLOBALS['tcsup_smoke_options'][ $key ] ); return true; }
}
if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() { return $GLOBALS['tcsup_job_owner']; }
}
if ( ! function_exists( 'user_can' ) ) {
	function user_can( $owner, $cap ) { return $GLOBALS['tcsup_export_permitted']; }
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
}
if ( ! function_exists( 'get_current_blog_id' ) ) {
	function get_current_blog_id() { return 1; }
}
if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( $scheme ) { return 'export-fixture-' . getmypid(); }
}
if ( ! function_exists( 'get_temp_dir' ) ) {
	function get_temp_dir() { return sys_get_temp_dir(); }
}
if ( ! function_exists( 'wp_is_writable' ) ) {
	function wp_is_writable( $path ) { return is_writable( $path ); }
}
if ( ! function_exists( 'wp_normalize_path' ) ) {
	function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
}
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $path ) { return rtrim( $path, '/\\' ) . '/'; }
}
if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0700, true ); }
}
if ( ! function_exists( 'wp_delete_file' ) ) {
	function wp_delete_file( $path ) { if ( is_file( $path ) ) { unlink( $path ); } }
}
if ( ! function_exists( 'as_enqueue_async_action' ) ) {
	function as_enqueue_async_action( $hook, $args, $group, $unique = false ) {
		$GLOBALS['tcsup_job_queue'][] = array( $hook, $args );
		return count( $GLOBALS['tcsup_job_queue'] );
	}
}
if ( ! function_exists( 'as_schedule_single_action' ) ) {
	function as_schedule_single_action( $time, $hook, $args, $group, $unique = false ) {
		$GLOBALS['tcsup_job_scheduled'][] = array( $hook, $args );
		return count( $GLOBALS['tcsup_job_scheduled'] );
	}
}

function tcsup_job_request( $input ) {
	$_POST = $input;
	try {
		TCSUP_Inventory_Export::ajax();
	} catch ( TCSUP_Export_Response $response ) {
		$_POST = array();
		return $response;
	}
	throw new RuntimeException( 'Missing job response' );
}
function tcsup_job_run_next() {
	$action = array_shift( $GLOBALS['tcsup_job_queue'] );
	tcsup_assert( is_array( $action ) && TCSUP_Inventory_Export::HOOK === $action[0], 'server queued next inventory chunk' );
	$_POST = array();
	TCSUP_Inventory_Export::tick( ...$action[1] );
	return $action;
}
$prior_db = $GLOBALS['wpdb'] ?? null;
$prior_post = $_POST;
$prior_options = $GLOBALS['tcsup_smoke_options'];
$GLOBALS['wpdb'] = new TCSUP_Export_Test_DB();
$job_db = $GLOBALS['wpdb'];
$GLOBALS['tcsup_export_permitted'] = true;
$GLOBALS['tcsup_export_nonce'] = true;
$GLOBALS['tcsup_job_owner'] = 7;
$GLOBALS['tcsup_job_queue'] = array();
$GLOBALS['tcsup_job_scheduled'] = array();
$start = tcsup_job_request( array( 'operation' => 'start', 'supplier' => 'Test', 'country' => 'ES', 'linked' => '1', 'batch_size' => '1' ) )->payload;
tcsup_assert( 'running' === $start['status'] && 0 === $start['rows'] && 0 === $job_db->calls, 'start persists and queues without querying catalogue' );
$token = $start['token'];
$duplicate = tcsup_job_request( array( 'operation' => 'start' ) )->payload;
tcsup_assert( $token === $duplicate['token'] && 1 === count( $GLOBALS['tcsup_job_queue'] ), 'no duplicate active jobs' );

$job_db->rows = array( array( 'id' => '17', 'object_id' => '42', 'sku' => '00123', 'nombre' => '=DANGEROUS', 'descripcion' => "A, \"B\"\nC" ) );
$first = tcsup_job_run_next();
$job = get_option( 'tcsup_inventory_export_7' );
tcsup_assert( 1 === $job['rows'] && 17 === $job['cursor'] && $job['offset'] > 0 && 'running' === $job['status'], 'background checkpoint after navigation' );
tcsup_assert( 'Test' === $job_db->args[2] && 'ES' === $job_db->args[6] && 1 === $job_db->args[12], 'original filters persist outside browser' );
$call_count = $job_db->calls;
TCSUP_Inventory_Export::tick( ...$first[1] );
tcsup_assert( $call_count === $job_db->calls, 'stale scheduled action cannot replay committed rows' );
$spool = realpath( sys_get_temp_dir() ) . '/tcsup-export-' . hash_hmac( 'sha256', ABSPATH . '|1', wp_salt( 'auth' ) );
$csv_path = $spool . '/export-' . $token . '.csv';
file_put_contents( $csv_path, "UNCOMMITTED\n", FILE_APPEND );
$job_db->last_error = 'fixture error';
tcsup_job_run_next();
$failed = tcsup_job_request( array( 'operation' => 'status' ) )->payload;
tcsup_assert( 'failed' === $failed['status'] && 1 === $failed['rows'], 'failed read preserves committed checkpoint' );
$job_db->last_error = '';
tcsup_assert( 'running' === tcsup_job_request( array( 'operation' => 'resume', 'token' => $token ) )->payload['status'], 'resume schedules same job' );
$job_db->rows = array( array( 'id' => '18', 'object_id' => '43', 'sku' => '00999', 'nombre' => 'Second' ) );
tcsup_job_run_next();
$job_db->rows = array();
tcsup_job_run_next();
$done = tcsup_job_request( array( 'operation' => 'status' ) )->payload;
tcsup_assert( 'done' === $done['status'] && 2 === $done['rows'], 'finished job visible from a fresh request' );
$handle = fopen( $csv_path, 'rb' );
tcsup_assert( "\xEF\xBB\xBF" === fread( $handle, 3 ), 'UTF-8 BOM preserved' );
$headers = fgetcsv( $handle, 0, ',', '"', '' );
$row1 = array_combine( $headers, fgetcsv( $handle, 0, ',', '"', '' ) );
$row2 = array_combine( $headers, fgetcsv( $handle, 0, ',', '"', '' ) );
tcsup_assert( 29 === count( $headers ) && '00123' === $row1['sku'] && "'=DANGEROUS" === $row1['nombre'] && "A, \"B\"\nC" === $row1['descripcion'], 'CSV preserves fields, escapes formula and multiline data' );
tcsup_assert( '00999' === $row2['sku'] && false === fgetcsv( $handle, 0, ',', '"', '' ), 'interrupted tail truncated; no duplicate headers or rows' );
fclose( $handle );
$GLOBALS['tcsup_job_owner'] = 8;
tcsup_assert( 'idle' === tcsup_job_request( array( 'operation' => 'status' ) )->payload['status'], 'other user cannot see owner job' );
tcsup_assert( 500 === tcsup_job_request( array( 'operation' => 'stop', 'token' => $token ) )->getCode(), 'another user cannot stop owner job' );
$GLOBALS['tcsup_job_owner'] = 7;
$second = tcsup_job_request( array( 'operation' => 'start' ) )->payload;
tcsup_assert( ! file_exists( $csv_path ) && $token !== $second['token'], 'new explicit export replaces previous private file' );
tcsup_assert( 'cancelled' === tcsup_job_request( array( 'operation' => 'stop', 'token' => $second['token'] ) )->payload['status'], 'stop cancels persistent job' );
$call_count = $job_db->calls;
tcsup_job_run_next();
tcsup_assert( $call_count === $job_db->calls, 'cancelled queued worker performs no query' );
$expired = get_option( 'tcsup_inventory_export_7' );
$expired['updated'] = time() - TCSUP_Inventory_Export::TTL - 1;
update_option( 'tcsup_inventory_export_7', $expired, false );
TCSUP_Inventory_Export::cleanup( 7, $second['token'] );
tcsup_assert( false === get_option( 'tcsup_inventory_export_7' ), 'expired private job state cleaned' );
foreach ( array( 7, 8 ) as $owner ) {
	$lock = $spool . '/owner-' . $owner . '.lock';
	if ( is_file( $lock ) ) { unlink( $lock ); }
}
if ( is_dir( $spool ) ) { rmdir( $spool ); }
$GLOBALS['wpdb'] = $prior_db;
$GLOBALS['tcsup_smoke_options'] = $prior_options;
$_POST = $prior_post;
$script = file_get_contents( dirname( __DIR__ ) . '/assets/inventory-export.js' );
tcsup_assert( false !== strpos( $script, "request('status')" ) && false === strpos( $script, 'new Blob' ), 'browser only views persistent job, not assembling CSV' );
echo "Supplier persistent inventory export smoke passed\n";
