<?php
/** Offline integration fixture: real worker, intermediate store, WooCommerce availability adapter and source identity. */
require __DIR__ . '/stock-job-smoke.php';
foreach ( array( 'products', 'source-safety', 'stock-woo' ) as $class ) {
	require_once dirname( __DIR__ ) . '/includes/class-tcsup-' . $class . '.php';
}
if ( ! function_exists( 'absint' ) ) { function absint( $value ) { return abs( (int) $value ); } }
function get_post_type( $id ) { return isset( $GLOBALS['woo_stock_products'][ $id ] ) ? 'product' : ''; }
function get_post_status( $id ) { return $GLOBALS['woo_stock_products'][ $id ]['status'] ?? ''; }
function get_post_meta( $id, $key, $single = true ) {
	return '_seo_proveedor_catalogo_id' === $key ? ( $GLOBALS['woo_stock_products'][ $id ]['catalog'] ?? 0 ) : '';
}
function get_posts( $args ) { return array(); }
final class TCSUP_Stock_Fake_Woo {
	private $id;
	private $pending;
	public function __construct( $id ) { $this->id = $id; $this->pending = $GLOBALS['woo_stock_products'][ $id ]['stock']; }
	public function is_type( $type ) { return $type === $GLOBALS['woo_stock_products'][ $this->id ]['type']; }
	public function get_status( $context = 'view' ) { return $GLOBALS['woo_stock_products'][ $this->id ]['status']; }
	public function get_stock_status( $context = 'view' ) { return $this->pending; }
	public function get_manage_stock( $context = 'view' ) { return $GLOBALS['woo_stock_products'][ $this->id ]['managed']; }
	public function managing_stock() { return $this->get_manage_stock(); }
	public function get_stock_quantity( $context = 'view' ) { return $GLOBALS['woo_stock_products'][ $this->id ]['qty']; }
	public function get_backorders( $context = 'view' ) { return 'no'; }
	public function get_low_stock_amount( $context = 'view' ) { return ''; }
	public function set_stock_status( $status ) { $this->pending = $status; }
	public function save() {
		tcsup_assert( $GLOBALS['wpdb']->locked, 'Woo write happens under worker lock' );
		$GLOBALS['woo_stock_products'][ $this->id ]['stock'] = $this->pending;
		$GLOBALS['woo_stock_saves'][] = $this->id;
		return $this->id;
	}
}
function wc_get_product( $id ) { return isset( $GLOBALS['woo_stock_products'][ $id ] ) ? new TCSUP_Stock_Fake_Woo( $id ) : false; }
function tcsup_woo_fixture( $id, $catalog, $stock = 'instock', $managed = false ) {
	return array( 'catalog' => $catalog, 'stock' => $stock, 'type' => 'simple', 'status' => 'publish', 'managed' => $managed, 'qty' => $managed ? 12 : null, 'price' => '19.99', 'title' => 'Fixture product' );
}
function tcsup_woo_run( $supplier, $id, $enable = true ) {
	$previous = TCSUP_Stock_Job::state();
	if ( in_array( $previous['status'] ?? '', array( 'running', 'waiting', 'paused' ), true ) ) {
		TCSUP_Stock_Job::command( 'stop' );
	}
	// Isolate each test cycle; host backoff is covered by the original worker fixture.
	$GLOBALS['tcsup_smoke_options'] = array();
	$filters = array( 'supplier' => $supplier, 'country' => '', 'id' => $id, 'level' => 2, 'repeat' => false, 'woo' => $enable );
	$s = TCSUP_Stock_Job::command( 'start', $filters );
	tcsup_assert( is_array( $s ) && 1 === $s['total'], 'only selected supplier/reference is queued' );
	$s = tcsup_stock_tick();
	tcsup_assert( 1 === $s['processed'], 'one reference processed' );
	return $s;
}
$db = new TCSUP_Stock_Test_DB();
$GLOBALS['wpdb'] = $db;
$GLOBALS['tcsup_smoke_options'] = array();
$GLOBALS['tcsup_export_permitted'] = true;
$GLOBALS['tcsup_job_owner'] = 7;
$GLOBALS['tcsup_stock_cron'] = array();
$GLOBALS['tcsup_job_scheduled'] = array();
$GLOBALS['tcsup_stock_http'] = array();
$GLOBALS['woo_stock_saves'] = array();
$db->rows = array(
	856 => tcsup_stock_row( 856, 'Provider One', 'EXACT-856', 'https://a.example/856' ),
	99 => tcsup_stock_row( 99, 'Provider Two', 'OTHER-99', 'https://b.example/99' ),
);
$GLOBALS['woo_stock_products'] = array( 956 => tcsup_woo_fixture( 956, 856 ), 199 => tcsup_woo_fixture( 199, 99 ) );
$url = 'https://a.example/856';
$GLOBALS['tcsup_stock_responses'] = array( $url => array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'EXACT-856', 'OutOfStock' ) ) ) ) );
tcsup_assert( is_wp_error( TCSUP_Stock_Job::command( 'start', array( 'supplier' => '', 'country' => '', 'id' => 0, 'level' => 2, 'repeat' => false, 'woo' => true ) ) ), 'all-supplier catalogue write requires explicit provider selection' );
$s = tcsup_woo_run( 'Provider One', 856, false );
tcsup_assert( 'outofstock' === $db->rows[856]['stock_estado'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'] && ! $GLOBALS['woo_stock_saves'], 'default remains intermediate-only' );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'outofstock' === $GLOBALS['woo_stock_products'][956]['stock'] && 'updated_outofstock' === $db->rows[856]['stock_woo_result'] && 1 === $s['woo_counts']['updated_outofstock'], 'verified HTTP 200 blocks purchase through native WC status' );
tcsup_assert( array( 956 ) === $GLOBALS['woo_stock_saves'] && 'instock' === $GLOBALS['woo_stock_products'][199]['stock'] && '19.99' === $GLOBALS['woo_stock_products'][956]['price'] && null === $GLOBALS['woo_stock_products'][956]['qty'], 'no other product, price or quantity modification' );
tcsup_assert( 'updated_outofstock' === $s['last']['woo_result'], 'stock sync outcome recorded in event' );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'unchanged_outofstock' === $db->rows[856]['stock_woo_result'] && 1 === count( $GLOBALS['woo_stock_saves'] ), 'identical observation does not save again' );
foreach ( array( 202, 403, 404, 429, 500 ) as $code ) {
	$GLOBALS['tcsup_stock_responses'][ $url ]['response'] = array( 'code' => $code, 'body' => tcsup_stock_html( tcsup_stock_product( 'EXACT-856', 'InStock' ) ) );
	$s = tcsup_woo_run( 'Provider One', 856 );
	tcsup_assert( 'skipped_http' === $db->rows[856]['stock_woo_result'] && $code === $db->rows[856]['stock_observation_http'] && 'outofstock' === $GLOBALS['woo_stock_products'][956]['stock'] && 'outofstock' === $db->rows[856]['stock_estado'], 'non-200 preserves both inventories and records failure' );
}
$GLOBALS['tcsup_stock_responses'][ $url ]['response'] = array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'WRONG-SKU', 'InStock' ) ) );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'unverified' === $db->rows[856]['stock_woo_result'] && 'outofstock' === $GLOBALS['woo_stock_products'][956]['stock'], 'HTTP 200 without exact identity cannot restore stock' );
$GLOBALS['tcsup_stock_responses'][ $url ]['response'] = array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'EXACT-856', 'InStock' ) ) );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'updated_instock' === $db->rows[856]['stock_woo_result'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'], 'verified restock restores Woo availability' );
$GLOBALS['tcsup_stock_responses'][ $url ]['response']['body'] = tcsup_stock_html( tcsup_stock_product( 'EXACT-856', 'OutOfStock' ) );
$alternate = tcsup_stock_row( 857, 'Provider Two', 'ALT-857', 'https://b.example/857' );
$alternate['object_id'] = 956;
$db->rows[857] = $alternate;
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'other_source' === $db->rows[856]['stock_woo_result'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'], 'unknown alternative protects existing availability' );
$alt_result = ( new TCSUP_Stock_Adapter() )->observe( tcsup_stock_html( tcsup_stock_product( 'ALT-857', 'InStock' ) ), $alternate );
$db->rows[857] = array_merge( $alternate, TCSUP_Stock_Store::changes( $alternate, $alt_result ) );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'other_source' === $db->rows[856]['stock_woo_result'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'], 'verified available alternative protects sale' );
$alt_result = ( new TCSUP_Stock_Adapter() )->observe( tcsup_stock_html( tcsup_stock_product( 'ALT-857', 'OutOfStock' ) ), $alternate );
$db->rows[857] = array_merge( $alternate, TCSUP_Stock_Store::changes( $alternate, $alt_result ) );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'updated_outofstock' === $db->rows[856]['stock_woo_result'] && 'outofstock' === $GLOBALS['woo_stock_products'][956]['stock'], 'all explicitly linked sources confirmed unavailable' );
unset( $db->rows[857] );
$GLOBALS['woo_stock_products'][956] = tcsup_woo_fixture( 956, 856, 'instock', true );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'managed_stock' === $db->rows[856]['stock_woo_result'] && 12 === $GLOBALS['woo_stock_products'][956]['qty'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'], 'quantity-managed local stock preserved' );
$GLOBALS['woo_stock_products'][956] = tcsup_woo_fixture( 956, 99 );
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'unlinked' === $db->rows[856]['stock_woo_result'] && 'instock' === $GLOBALS['woo_stock_products'][956]['stock'], 'unsafe Woo link not modified' );
$GLOBALS['woo_stock_products'][956] = tcsup_woo_fixture( 956, 856 );
$GLOBALS['woo_stock_products'][956]['type'] = 'external';
$s = tcsup_woo_run( 'Provider One', 856 );
tcsup_assert( 'unsupported' === $db->rows[856]['stock_woo_result'], 'affiliate product never changed' );
// A different provider uses exactly the same implementation, no provider-specific name.
$GLOBALS['tcsup_stock_responses']['https://b.example/99'] = array( 'response' => array( 'code' => 200, 'body' => tcsup_stock_html( tcsup_stock_product( 'OTHER-99', 'OutOfStock' ) ) ) );
$s = tcsup_woo_run( 'Provider Two', 99 );
tcsup_assert( 'outofstock' === $GLOBALS['woo_stock_products'][199]['stock'] && 'updated_outofstock' === $db->rows[99]['stock_woo_result'], 'any selected provider can sync verified stock' );
$diag = TCSUP_Stock_Store::diagnostics( array( 'supplier' => 'Provider Two', 'status' => '', 'http' => -1, 'id' => 99, 'since' => '', 'after' => 0 ) );
tcsup_assert( 'updated_outofstock' === $diag['rows'][0]['stock_woo_result'], 'latest outcome survives beyond recent event history' );
echo "Suppliers WooCommerce stock synchronization smoke passed\n";
