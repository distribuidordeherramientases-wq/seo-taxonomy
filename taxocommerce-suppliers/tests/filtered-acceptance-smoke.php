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
function wp_set_current_user( $id ) { $GLOBALS['owner'] = (int) $id; return (object) array( 'ID' => $id ); }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['cron'][ serialize( array( $hook, $args ) ) ]['due'] ?? false; }
function wp_schedule_event( $due, $interval, $hook ) {
	if ( ! $GLOBALS['cron_available'] ) return false;
	$GLOBALS['cron'][ serialize( array( $hook, array() ) ) ] = array( 'hook' => $hook, 'args' => array(), 'due' => $due );
	return true;
}
function wp_schedule_single_event( $due, $hook, $args ) {
	if ( ! $GLOBALS['cron_available'] ) return false;
	$GLOBALS['cron'][ serialize( array( $hook, $args ) ) ] = array( 'hook' => $hook, 'args' => $args, 'due' => $due );
	return true;
}
function wp_unschedule_hook( $hook ) { foreach ( $GLOBALS['cron'] as $key => $action ) { if ( $action['hook'] === $hook ) unset( $GLOBALS['cron'][ $key ] ); } }
function wp_clear_scheduled_hook( $hook ) { wp_unschedule_hook( $hook ); }
function as_has_scheduled_action( $hook, $args, $group ) { return isset( $GLOBALS['actions'][ serialize( array( $hook, $args ) ) ] ); }
function as_schedule_single_action( $due, $hook, $args, $group, $unique ) {
	if ( ! $GLOBALS['as_available'] ) return 0;
	$GLOBALS['actions'][ serialize( array( $hook, $args ) ) ] = array( 'hook' => $hook, 'args' => $args, 'due' => $due );
	return count( $GLOBALS['actions'] );
}
function as_enqueue_async_action( $hook, $args, $group, $unique ) { return as_schedule_single_action( time(), $hook, $args, $group, $unique ); }
function as_schedule_recurring_action( $due, $interval, $hook, $args, $group, $unique ) { return as_schedule_single_action( $due, $hook, $args, $group, $unique ); }
function as_unschedule_all_actions( $hook, $args, $group ) { foreach ( $GLOBALS['actions'] as $key => $action ) { if ( $action['hook'] === $hook ) unset( $GLOBALS['actions'][ $key ] ); } }
function current_user_can( $cap ) { return 0 < get_current_user_id() && ! empty( $GLOBALS['allowed'] ) && ( 'manage_options' !== $cap || ! empty( $GLOBALS['admin'] ) ); }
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
		$GLOBALS['accept_users'][] = get_current_user_id();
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
function command( $operation, $state = array(), $filters = array(), $total = 0, $level = 1 ) {
	return TCSUP_Inventory_Acceptance::command( $operation, $state['token'] ?? '', $state['position'] ?? 0, $filters, $total, $level );
}
function checkpoint() { return get_option( TCSUP_Inventory_Acceptance::OPTION, array() ); }
function scheduled_tick( $watchdog = false ) {
	$state = checkpoint();
	$args = array( $state['token'], (int) $state['scheduler_step'] );
	$key = serialize( array( TCSUP_Inventory_Acceptance::HOOK, $args ) );
	if ( ! $watchdog ) {
		verify( isset( $GLOBALS['actions'][ $key ] ) || isset( $GLOBALS['cron'][ $key ] ), 'server dispatch exists for this generation' );
		unset( $GLOBALS['actions'][ $key ], $GLOBALS['cron'][ $key ] );
	}
	// Simulate reaching the scheduled time without sleeping in the test.
	$state['due'] = time() - 1;
	update_option( TCSUP_Inventory_Acceptance::OPTION, $state, false );
	$owner = get_current_user_id();
	wp_set_current_user( 0 );
	if ( $watchdog ) {
		TCSUP_Inventory_Acceptance::watchdog();
	} else {
		TCSUP_Inventory_Acceptance::tick( ...$args );
	}
	verify( 0 === get_current_user_id(), 'scheduled request restores anonymous identity' );
	wp_set_current_user( $owner );
	return checkpoint();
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
$GLOBALS['accept_users'] = array();
$GLOBALS['actions'] = array();
$GLOBALS['cron'] = array();
$GLOBALS['as_available'] = true;
$GLOBALS['cron_available'] = true;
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
$start = request( array_merge( $f, array( 'operation' => 'start', 'expected' => '123', 'confirmed' => '1', 'level' => '1' ) ) );
$state = $start->payload;
verify( $start->success && 123 === $state['total'] && 0 === $state['position'] && array() === $GLOBALS['attempts'], 'start snapshots all matches across pages without writing products' );
verify( false !== strpos( $GLOBALS['wpdb']->query[0], "COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s" ) && false !== strpos( $GLOBALS['wpdb']->query[0], 'ORDER BY id ASC LIMIT %d' ), 'snapshot uses matching market and stable ordering' );
verify( is_wp_error( command( 'start', array(), $f, 123 ) ), 'no duplicate active job' );
$GLOBALS['rows'][129] = fixture_row( 129 );
$GLOBALS['rows'][9]['hash_producto'] = 'new version';
verify( 1 === $state['scheduler_step'] && 1 === $state['level'] && as_has_scheduled_action( TCSUP_Inventory_Acceptance::HOOK, array( $state['token'], 1 ), TCSUP_Inventory_Acceptance::GROUP ), 'start queues the first server action' );
verify( as_has_scheduled_action( TCSUP_Inventory_Acceptance::WATCHDOG, array(), TCSUP_Inventory_Acceptance::GROUP ) && wp_next_scheduled( TCSUP_Inventory_Acceptance::WATCHDOG ), 'independent watchdogs are registered' );
verify( 0 === command( 'step', $state )['position'] && array() === $GLOBALS['attempts'], 'legacy AJAX step is read-only' );
$GLOBALS['wpdb']->force_busy = true;
TCSUP_Inventory_Acceptance::tick( $state['token'], $state['scheduler_step'] );
verify( array() === $GLOBALS['attempts'], 'concurrent worker is refused' );
$GLOBALS['wpdb']->force_busy = false;
$first = $state;
$state = scheduled_tick();
verify( 5 === $state['position'] && 4 === $state['created'] && 1 === $state['linked'], 'first server batch distinguishes drafts and links' );
verify( 10 === $state['load']['next'] && 5 === $state['load']['size'], 'healthy actual batch grows automatically' );
TCSUP_Inventory_Acceptance::tick( $first['token'], $first['scheduler_step'] );
verify( 5 === checkpoint()['position'] && 5 === count( $GLOBALS['attempts'] ), 'stale server generation cannot replay' );
$before = $state;
$state = command( 'pause', $state );
verify( 'paused' === $state['status'] && 5 === command( 'step', $state )['position'], 'pause retains checkpoint' );
TCSUP_Inventory_Acceptance::tick( $before['token'], $before['scheduler_step'] );
verify( 5 === checkpoint()['position'], 'paused job ignores already queued callback' );
$GLOBALS['owner'] = 10;
verify( 'busy' === command( 'status' )['status'] && is_wp_error( command( 'resume', $state ) ), 'other owner cannot resume job' );
$GLOBALS['owner'] = 9;
$state = command( 'resume', $state );
verify( 'running' === $state['status'], 'owner resumes same snapshot' );
$GLOBALS['allowed'] = false;
$state = scheduled_tick();
verify( 'paused' === $state['status'] && 5 === $state['position'], 'revoked initiating permissions stop server writes' );
$GLOBALS['allowed'] = true;
$state = command( 'resume', $state );

// Simulate a 0.2.39 job with five confirmed products and no server scheduler fields.
$legacy = checkpoint();
unset( $legacy['scheduler_step'], $legacy['due'], $legacy['level'], $legacy['load'], $legacy['empty_batches'] );
update_option( TCSUP_Inventory_Acceptance::OPTION, $legacy, false );
$GLOBALS['actions'] = array();
$GLOBALS['cron'] = array();
TCSUP_Inventory_Acceptance::recover_legacy();
$state = checkpoint();
verify( $legacy['token'] === $state['token'] && 5 === $state['position'] && 4 === $state['created'] && 1 === $state['linked'] && 3 === $state['level'] && 1 === $state['scheduler_step'], 'legacy migration preserves confirmed scope and all progress' );
verify( 5 === count( $GLOBALS['attempts'] ), 'migration does not itself write products' );
TCSUP_Inventory_Acceptance::recover_legacy();
verify( $state === checkpoint(), 'legacy migration runs once' );
$state = command( 'speed', $state, array(), 0, 5 );
verify( 5 === $state['level'] && array() === $state['load'] && 5 === $state['position'], 'change speed without resetting progress' );

// An interrupted write is never silently replayed.
$state['inflight'] = 6;
update_option( TCSUP_Inventory_Acceptance::OPTION, $state, false );
$state = scheduled_tick();
verify( 'paused' === $state['status'] && 5 === $state['position'] && ! in_array( 6, $GLOBALS['attempts'], true ), 'uncertain write pauses rather than replaying' );
$state = command( 'resume', $state );
verify( 6 === $state['position'] && 1 === $state['errors'] && ! in_array( 6, $GLOBALS['attempts'], true ), 'explicit resume records uncertain row for review' );

// Lose the next dispatch; watchdog processes it with no browser request.
$GLOBALS['actions'] = array();
$GLOBALS['cron'] = array();
$state = scheduled_tick( true );
verify( $state['position'] > 6 && 2 === $state['errors'] && 1 === $state['skipped'], 'watchdog recovers lost dispatch and reports failed/changed rows' );
for ( $i = 0; $i < 100 && 'running' === $state['status']; ++$i ) { $state = scheduled_tick(); }
verify( 'done' === $state['status'] && 123 === $state['position'] && 119 === $state['created'] && 1 === $state['linked'] && 2 === $state['errors'] && 1 === $state['skipped'], 'all 123 original matches accounted for without AJAX steps' );
verify( count( $GLOBALS['attempts'] ) === count( array_unique( $GLOBALS['attempts'] ) ) && ! in_array( 129, $GLOBALS['attempts'], true ) && ! in_array( 127, $GLOBALS['attempts'], true ), 'no duplicate or newly matching or wrong-market acceptance' );
verify( array( 9 ) === array_values( array_unique( $GLOBALS['accept_users'] ) ), 'every native acceptance uses initiating administrator' );
verify( ! get_option( TCSUP_Inventory_Acceptance::SNAPSHOT ) && 'done' === command( 'status' )['status'], 'completion retains summary but clears snapshot' );

// CPU and memory control are bounded independently of machine speed.
foreach ( array( 1, 2, 3, 4, 5 ) as $level ) {
	$p = TCSUP_Acceptance_Load::profile( $level );
	$growth = TCSUP_Acceptance_Load::adjust( $level, $p['initial'], $p['initial'], 0.1, $p['seconds'], 30, 25 );
	$shrink = TCSUP_Acceptance_Load::adjust( $level, $p['max'], $p['max'], $p['seconds'], $p['seconds'], 80, 95 );
	verify( $growth['next'] > $p['initial'] && $growth['next'] <= $p['max'] && $shrink['next'] < $p['max'] && $shrink['delay'] >= 15, 'level ' . $level . ' grows and shrinks inside ceiling' );
}
verify( 10 === TCSUP_Acceptance_Load::adjust( 3, 20, 20, 7, 8, 40, 99 )['next'], 'sustained PHP CPU saturation reduces size' );
verify( 10 === TCSUP_Acceptance_Load::adjust( 3, 20, 20, 9, 8, 40, null )['next'], 'slow processing reduces size without CPU metric' );
verify( 10 === TCSUP_Acceptance_Load::adjust( 3, 20, 20, 2, 8, 40, 10, 11 )['next'], 'error pressure reduces size' );
$GLOBALS['as_available'] = false;
$state = command( 'start', array(), $f, 4, 3 );
verify( is_array( $state ) && 4 === $state['total'] && wp_next_scheduled( TCSUP_Inventory_Acceptance::HOOK, array( $state['token'], $state['scheduler_step'] ) ), 'WP-Cron fallback dispatches when Action Scheduler unavailable' );
$GLOBALS['memory_limit'] = 1;
$state = scheduled_tick();
verify( 'running' === $state['status'] && 0 === $state['position'] && $state['load']['delay'] >= 30 && 10 === $state['load']['next'], 'memory pressure reduces size and backs off without writes' );
for ( $i = 0; $i < 4; ++$i ) { $state = scheduled_tick(); }
verify( 'paused' === $state['status'] && 0 === $state['position'], 'sustained memory pressure pauses after five empty batches' );
unset( $GLOBALS['memory_limit'] );
$state = command( 'resume', $state );
$old = $state;
$state = command( 'stop', $state );
TCSUP_Inventory_Acceptance::tick( $old['token'], $old['scheduler_step'] );
verify( 'cancelled' === $state['status'] && ! get_option( TCSUP_Inventory_Acceptance::SNAPSHOT ) && 0 === checkpoint()['position'], 'stop retains changes and prevents further work' );
$GLOBALS['cron_available'] = false;
$state = command( 'start', array(), $f, 4 );
verify( 'paused' === $state['status'] && 0 === $state['position'], 'no working scheduler configuration fails closed' );
$state = command( 'stop', $state );
$GLOBALS['as_available'] = true;
$GLOBALS['cron_available'] = true;
$state = command( 'start', array(), $f, 4 );
TCSUP_Inventory_Acceptance::deactivate();
verify( 'paused' === checkpoint()['status'] && ! $GLOBALS['actions'] && ! $GLOBALS['cron'], 'deactivation pauses and unschedules the job' );
$admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-admin.php' );
$js = file_get_contents( dirname( __DIR__ ) . '/assets/inventory-acceptance.js' );
verify( false !== strpos( $admin, "TCSUP_Inventory_Acceptance::render( \$applied_filters, \$result['total'] )" ) && false !== strpos( $admin, 'Accept selected products' ) && false !== strpos( $admin, 'name="return_' ), 'separate filtered panel, selected action and preserved filters' );
verify( false !== strpos( $js, "window.confirm(panel.dataset.total" ) && false === strpos( $js, "run('step')" ) && false !== strpos( $js, "setTimeout(() => run('status'), 4000)" ), 'browser polls progress, never executes acceptance batches' );
echo "Suppliers unattended acceptance: server queue, legacy migration, five adaptive levels, permissions, watchdog and checkpoint PASS\n";
