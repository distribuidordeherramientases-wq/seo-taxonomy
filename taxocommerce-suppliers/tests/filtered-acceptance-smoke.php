<?php
/** Isolated filtered acceptance worker regression; no real store is modified. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'DB_NAME', 'fixture_db' );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
	private $code;
	private $message;
	public function __construct( $code, $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
class WooCommerce {}
function __( $message, $domain = '' ) { return $message; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_current_user_id() { return $GLOBALS['owner']; }
function current_user_can( $cap ) { return ! empty( $GLOBALS['allowed'] ) && ( 'manage_options' !== $cap || ! empty( $GLOBALS['admin'] ) ); }
function wp_cache_delete( $key, $group ) {}
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['options'][ $key ] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['options'][ $key ] ); return true; }
function wp_convert_hr_to_bytes( $value ) { return $GLOBALS['memory_limit'] ?? -1; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function absint( $value ) { return abs( (int) $value ); }
function check_ajax_referer( $action ) { if ( ! $GLOBALS['nonce'] ) { throw new RuntimeException( 'bad nonce' ); } }
final class Fixture_Response extends RuntimeException {
	public $payload;
	public $success;
	public function __construct( $success, $data ) { $this->success = $success; $this->payload = $data; }
}
function wp_send_json_success( $data ) { throw new Fixture_Response( true, $data ); }
function wp_send_json_error( $data, $status = 400 ) { throw new Fixture_Response( false, $data ); }
class TCSUP_Schema {
	public static function catalog_table() { return 'wp_fixture_inventory'; }
}
class TCSUP_Products {
	public static function acceptance_fingerprint( $row ) {
		$parts = array();
		foreach ( array( 'id', 'proveedor', 'proveedor_id_externo', 'source_row_key', 'pais_origen', 'contexto_comercial', 'estado_seleccion', 'object_id', 'hash_producto', 'actualizado' ) as $field ) {
			$parts[] = (string) ( $row[ $field ] ?? '' );
		}
		return hash( 'sha256', json_encode( $parts ) );
	}
	public static function accept( $id, $expected = null ) {
		$row = $GLOBALS['rows'][ $id ];
		$GLOBALS['attempts'][] = $id;
		if ( self::acceptance_fingerprint( $row ) !== $expected ) {
			return new WP_Error( 'tcsup_accept_changed', 'changed' );
		}
		if ( 7 === $id ) { return new WP_Error( 'fixture_error', 'save failed' ); }
		$GLOBALS['rows'][ $id ]['estado_seleccion'] = 'aceptado';
		$GLOBALS['rows'][ $id ]['object_id'] = 1000 + $id;
		return array( 'product_id' => 1000 + $id, 'created' => 5 !== $id );
	}
}
class Fixture_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $lock = false;
	public $force_busy = false;
	public $query;
	public function esc_like( $value ) { return addcslashes( $value, '_%\\' ); }
	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_var( $prepared ) {
		$sql = $prepared[0];
		if ( false !== strpos( $sql, 'GET_LOCK' ) ) {
			if ( $this->force_busy || $this->lock ) { return '0'; }
			$this->lock = true;
			return '1';
		}
		if ( false !== strpos( $sql, 'IS_USED_LOCK' ) ) { return $this->lock ? '1' : '0'; }
		if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) { $this->lock = false; return '1'; }
		return null;
	}
	public function get_results( $prepared, $format ) {
		$this->query = $prepared;
		$a = $prepared[1];
		$result = array();
		foreach ( $GLOBALS['rows'] as $row ) {
			$market = $row['contexto_comercial'] ?: $row['pais_origen'];
			if ( ( '' !== $a[1] && $a[1] !== $row['proveedor'] ) || ( '' !== $a[3] && $a[3] !== $row['estado_seleccion'] ) || ( '' !== $a[5] && $a[5] !== $market ) || ( '' !== $a[7] && false === stripos( $row['nombre'] . ' ' . $row['sku'] . ' ' . $row['proveedor_id_externo'], $a[7] ) ) ) {
				continue;
			}
			$result[] = $row;
		}
		usort( $result, static function ( $a, $b ) { return $a['id'] <=> $b['id']; } );
		return array_slice( $result, 0, $a[11] );
	}
}
function verify( $condition, $message ) {
	if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
function fixture_row( $id, $supplier = 'Fixture', $country = 'ES', $decision = 'pendiente', $context = '', $name = 'Target' ) {
	return array(
		'id' => $id, 'proveedor' => $supplier, 'proveedor_id_externo' => 'EXT-' . $id, 'sku' => 'SKU-' . $id,
		'pais_origen' => $country, 'contexto_comercial' => $context, 'source_row_key' => '',
		'estado_seleccion' => $decision, 'object_id' => 0, 'hash_producto' => 'hash-' . $id,
		'actualizado' => '2026-12-03 10:00:00', 'nombre' => $name,
	);
}
function command( $operation, $state = array(), $filters = array(), $total = 0 ) {
	return TCSUP_Inventory_Acceptance::command( $operation, $state['token'] ?? '', $state['position'] ?? 0, $filters, $total );
}
function request( $input ) {
	$_POST = $input;
	try {
		TCSUP_Inventory_Acceptance::ajax();
	} catch ( Fixture_Response $response ) {
		return $response;
	} finally {
		$_POST = array();
	}
	throw new RuntimeException( 'No AJAX response' );
}
require dirname( __DIR__ ) . '/includes/class-tcsup-inventory-acceptance.php';
$GLOBALS['owner'] = 9;
$GLOBALS['allowed'] = true;
$GLOBALS['admin'] = false;
$GLOBALS['nonce'] = true;
$GLOBALS['options'] = array();
$GLOBALS['rows'] = array();
$GLOBALS['attempts'] = array();
$GLOBALS['wpdb'] = new Fixture_DB();
for ( $i = 1; $i <= 123; ++$i ) { $GLOBALS['rows'][ $i ] = fixture_row( $i ); }
$GLOBALS['rows'][124] = fixture_row( 124, 'Other' );
$GLOBALS['rows'][125] = fixture_row( 125, 'Fixture', 'FR' );
$GLOBALS['rows'][126] = fixture_row( 126, 'Fixture', 'ES', 'aceptado' );
$GLOBALS['rows'][127] = fixture_row( 127, 'Fixture', 'ES', 'pendiente', 'ES-AF' );
$GLOBALS['rows'][128] = fixture_row( 128, 'Fixture', 'ES', 'pendiente', '', 'Different' );
$f = array( 'supplier' => 'Fixture', 'selection' => 'pendiente', 'country' => 'ES', 's' => 'Target' );
verify( is_wp_error( command( 'start', array(), $f, 122 ) ) && array() === $GLOBALS['attempts'], 'changed count fails before any write' );
verify( is_wp_error( command( 'start', array(), array_fill_keys( array_keys( $f ), '' ), 128 ) ), 'explicit filter required' );
verify( is_wp_error( command( 'start', array(), $f, 100001 ) ), 'oversized scope refused, never partially accepted' );
$no_confirm = request( array_merge( $f, array( 'operation' => 'start', 'expected' => '123' ) ) );
verify( ! $no_confirm->success && array() === $GLOBALS['attempts'], 'explicit confirmation required' );
$GLOBALS['nonce'] = false;
try {
	request( array_merge( $f, array( 'operation' => 'start', 'expected' => '123', 'confirmed' => '1' ) ) );
	verify( false, 'bad nonce blocked' );
} catch ( RuntimeException $error ) {
	verify( 'bad nonce' === $error->getMessage(), 'nonce checked before any job' );
}
$GLOBALS['nonce'] = true;
$start = request( array_merge( $f, array( 'operation' => 'start', 'expected' => '123', 'confirmed' => '1' ) ) );
$state = $start->payload;
verify( $start->success && 123 === $state['total'] && 0 === $state['position'] && array() === $GLOBALS['attempts'], 'start snapshots all matches across pages without writing products' );
verify( false !== strpos( $GLOBALS['wpdb']->query[0], "COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s" ) && false !== strpos( $GLOBALS['wpdb']->query[0], 'ORDER BY id ASC LIMIT %d' ), 'snapshot uses matching market and stable ordering' );
verify( is_wp_error( command( 'start', array(), $f, 123 ) ), 'no duplicate active job' );
$GLOBALS['rows'][129] = fixture_row( 129 );
$GLOBALS['rows'][9]['hash_producto'] = 'new version';
$GLOBALS['wpdb']->force_busy = true;
verify( is_wp_error( command( 'step', $state ) ) && array() === $GLOBALS['attempts'], 'concurrent worker is refused' );
$GLOBALS['wpdb']->force_busy = false;
$first = $state;
$state = command( 'step', $state );
verify( 5 === $state['position'] && 4 === $state['created'] && 1 === $state['linked'], 'first bounded batch distinguishes new drafts from existing links' );
$replay = command( 'step', $first );
verify( 5 === $replay['position'] && 5 === count( $GLOBALS['attempts'] ), 'stale browser position cannot replay' );
$state = command( 'pause', $state );
verify( 'paused' === $state['status'] && 5 === command( 'step', $state )['position'], 'pause retains checkpoint' );
$GLOBALS['owner'] = 10;
verify( 'busy' === command( 'status' )['status'] && is_wp_error( command( 'resume', $state ) ), 'other owner cannot resume job' );
$GLOBALS['allowed'] = false;
verify( is_wp_error( command( 'step', $state ) ), 'revoked permissions block writes' );
$GLOBALS['allowed'] = true;
$GLOBALS['owner'] = 9;
$state = command( 'resume', $state );
verify( 'running' === $state['status'], 'owner resumes same snapshot' );
$state = command( 'step', $state );
verify( 10 === $state['position'] && 1 === $state['errors'] && 1 === $state['skipped'], 'failed and changed references reported' );
// Simulate PHP termination after WooCommerce may have committed the next row.
$state['inflight'] = 11;
update_option( TCSUP_Inventory_Acceptance::OPTION, $state, false );
$state = command( 'step', $state );
verify( 'paused' === $state['status'] && 10 === $state['position'] && ! in_array( 11, $GLOBALS['attempts'], true ), 'uncertain write pauses rather than replaying' );
$state = command( 'resume', $state );
verify( 11 === $state['position'] && 2 === $state['errors'] && ! in_array( 11, $GLOBALS['attempts'], true ), 'explicit resume records uncertain row for review' );
for ( $i = 0; $i < 100 && 'running' === $state['status']; ++$i ) { $state = command( 'step', $state ); }
verify( 'done' === $state['status'] && 123 === $state['position'] && 119 === $state['created'] && 1 === $state['linked'] && 2 === $state['errors'] && 1 === $state['skipped'], 'all 123 original matches accounted for across changing pending set' );
verify( count( $GLOBALS['attempts'] ) === count( array_unique( $GLOBALS['attempts'] ) ) && ! in_array( 129, $GLOBALS['attempts'], true ) && ! in_array( 127, $GLOBALS['attempts'], true ), 'no duplicate or newly matching or wrong-market acceptance' );
verify( ! get_option( TCSUP_Inventory_Acceptance::SNAPSHOT ) && 'done' === command( 'status' )['status'], 'completion retains summary but clears snapshot' );
$state = command( 'start', array(), $f, 4 );
verify( is_array( $state ) && 4 === $state['total'], 'remaining pending matches form a new explicit job' );
$GLOBALS['memory_limit'] = 1;
$state = command( 'step', $state );
verify( 'paused' === $state['status'] && 0 === $state['position'], 'memory pressure pauses without writes' );
unset( $GLOBALS['memory_limit'] );
$state = command( 'resume', $state );
$state = command( 'stop', $state );
verify( 'cancelled' === $state['status'] && ! get_option( TCSUP_Inventory_Acceptance::SNAPSHOT ) && 0 === command( 'step', $state )['position'], 'stop retains changes and prevents further work' );
$admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-admin.php' );
$js = file_get_contents( dirname( __DIR__ ) . '/assets/inventory-acceptance.js' );
verify( false !== strpos( $admin, "TCSUP_Inventory_Acceptance::render( \$applied_filters, \$result['total'] )" ) && false !== strpos( $admin, 'Accept selected products' ) && false !== strpos( $admin, 'name="return_' ), 'separate filtered panel, selected action and preserved filters' );
verify( false !== strpos( $js, "window.confirm(panel.dataset.total" ) && false !== strpos( $js, "setTimeout(() => run('step'), 750)" ) && false !== strpos( $js, "credentials: 'same-origin'" ), 'explicit confirmation and sequential browser batches' );
echo "Suppliers filtered acceptance: all matches, stable snapshot, permissions, pause/resume, errors and stop PASS\n";
