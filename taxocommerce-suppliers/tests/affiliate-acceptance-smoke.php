<?php
/**
 * Isolated regression of the real Suppliers acceptance method.
 * No WordPress site, remote HTTP, or real database is touched.
 *
 * @package TaxoCommerceSuppliers
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['tcaf_rows'] = array();
$GLOBALS['tcaf_products'] = array();
$GLOBALS['tcaf_meta'] = array();
$GLOBALS['tcaf_next_id'] = 100;
$GLOBALS['tcaf_default_category'] = 76;
$GLOBALS['tcaf_fail_update'] = false;

class WP_Error {
	private $code;
	public function __construct( $code, $message = '' ) { $this->code = $code; }
	public function get_error_code() { return $this->code; }
}
class WooCommerce {}
function __( $text, $domain = '' ) { return $text; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function current_user_can( $cap, $id = 0 ) { return empty( $GLOBALS['tcaf_deny_edit'] ); }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_kses_post( $value ) { return $value; }
function esc_url_raw( $value, $protocols = array() ) { return preg_match( '#^https://#i', $value ) ? $value : ''; }
function wp_parse_url( $value ) { return parse_url( $value ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-01 12:00:00'; }
function wc_get_price_decimals() { return 2; }
function wc_format_decimal( $value ) { return number_format( (float) $value, 2, '.', '' ); }
function get_option( $key, $default = false ) {
	return 'default_product_cat' === $key ? $GLOBALS['tcaf_default_category'] : $default;
}
function term_exists( $id, $taxonomy ) { return 76 === $id && 'product_cat' === $taxonomy; }
function get_terms( $args ) { return array(); }
function get_post_type( $id ) { return isset( $GLOBALS['tcaf_products'][ $id ] ) ? 'product' : ''; }
function get_post_status( $id ) { return isset( $GLOBALS['tcaf_products'][ $id ] ) ? $GLOBALS['tcaf_products'][ $id ]->get_status() : ''; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['tcaf_meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['tcaf_meta'][ $id ][ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['tcaf_meta'][ $id ][ $key ] ); return true; }
function get_posts( $args ) {
	$ids = array();
	foreach ( $GLOBALS['tcaf_products'] as $id => $product ) {
		if ( in_array( $product->get_status(), $args['post_status'], true ) && (string) get_post_meta( $id, $args['meta_key'] ) === (string) $args['meta_value'] ) {
			$ids[] = $id;
		}
	}
	return array_slice( $ids, 0, $args['posts_per_page'] );
}
function wc_get_product( $id ) { return $GLOBALS['tcaf_products'][ $id ] ?? false; }
function wc_get_product_id_by_sku( $sku ) {
	foreach ( $GLOBALS['tcaf_products'] as $id => $product ) {
		if ( $sku === $product->get_sku() ) {
			return $id;
		}
	}
	return 0;
}
class WC_Product_Simple {
	private $id = 0;
	protected $type = 'simple';
	private $props = array( 'name' => '', 'sku' => '', 'regular_price' => '', 'sale_price' => '', 'price' => '', 'manage_stock' => false );
	private $meta = array();
	public function __call( $method, $args ) {
		if ( 0 === strpos( $method, 'set_' ) ) {
			$this->props[ substr( $method, 4 ) ] = $args[0];
			return;
		}
		if ( 0 === strpos( $method, 'get_' ) ) {
			return $this->props[ substr( $method, 4 ) ] ?? null;
		}
		throw new RuntimeException( 'Unexpected product method: ' . $method );
	}
	public function is_type( $type ) { return $this->type === $type; }
	public function update_meta_data( $key, $value ) { $this->meta[ $key ] = $value; }
	public function save() {
		if ( ! $this->id ) {
			$this->id = ++$GLOBALS['tcaf_next_id'];
		}
		$GLOBALS['tcaf_products'][ $this->id ] = $this;
		foreach ( $this->meta as $key => $value ) {
			update_post_meta( $this->id, $key, $value );
		}
		return $this->id;
	}
}
class WC_Product_External extends WC_Product_Simple {
	protected $type = 'external';
}
class TCSUP_Affiliate_Fixture_DB {
	public $prefix = 'fixture_';
	public $last_error = '';
	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_var( $query ) {
		if ( false !== strpos( $query[0], 'GET_LOCK' ) || false !== strpos( $query[0], 'RELEASE_LOCK' ) ) {
			return 1;
		}
		throw new RuntimeException( 'Unexpected scalar query' );
	}
	public function get_row( $query, $format ) { return $GLOBALS['tcaf_rows'][ $query[1][1] ] ?? null; }
	public function update( $table, $data, $where ) {
		if ( $GLOBALS['tcaf_fail_update'] ) {
			return false;
		}
		$id = $where['id'];
		$GLOBALS['tcaf_rows'][ $id ] = array_merge( $GLOBALS['tcaf_rows'][ $id ], $data );
		return 1;
	}
}
$GLOBALS['wpdb'] = new TCSUP_Affiliate_Fixture_DB();
class TCSUP_Price_History {
	public static function capture( $id, $source ) { return true; }
}
require dirname( __DIR__ ) . '/includes/class-tcsup-schema.php';
require dirname( __DIR__ ) . '/includes/class-tcsup-products.php';

function tcaf_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
		exit( 1 );
	}
}
function tcaf_row( $id, $context = '', $url = 'https://supplier.example/product' ) {
	return array(
		'id' => $id,
		'proveedor' => 'Fixture supplier',
		'proveedor_id_externo' => 'REF-' . $id,
		'sku' => 'SRC-' . $id,
		'pais_origen' => '',
		'contexto_comercial' => $context,
		'object_id' => null,
		'estado_seleccion' => 'pendiente',
		'nombre' => 'Fixture product ' . $id,
		'descripcion' => 'Editorial content',
		'precio_con_iva' => '10.00',
		'stock_cantidad' => '2',
		'url_origen' => $url,
		'modo_imagenes' => 'inherit',
	);
}

$GLOBALS['tcaf_rows'][1] = tcaf_row( 1, 'ES-AF' );
$accepted = TCSUP_Products::accept( 1 );
tcaf_assert( is_array( $accepted ) && $accepted['created'], 'affiliate accepted through actual acceptance entrypoint' );
$id = $accepted['product_id'];
$product = wc_get_product( $id );
tcaf_assert( $product->is_type( 'external' ) && 'draft' === $product->get_status(), 'native external draft' );
tcaf_assert( 'hidden' === $product->get_catalog_visibility() && array( 76 ) === $product->get_category_ids(), 'hidden and configured default category' );
tcaf_assert( 'https://supplier.example/product' === $product->get_product_url() && 'tcsup-af-1' === $product->get_sku(), 'source destination and stable separate SKU' );
tcaf_assert( '' === $product->get_price() && '' === $product->get_regular_price() && '' === $product->get_sale_price() && ! $product->get_manage_stock(), 'no retail margin or managed stock' );
tcaf_assert( 'ES-AF' === get_post_meta( $id, '_tcsup_commercial_context' ) && 'ES' === get_post_meta( $id, '_seo_pais_origen' ) && '' === get_post_meta( $id, '_seo_proveedor_pais' ), 'commercial context separate from original supplier country' );
tcaf_assert( 'aceptado' === $GLOBALS['tcaf_rows'][1]['estado_seleccion'] && $id === $GLOBALS['tcaf_rows'][1]['object_id'], 'catalogue linked after successful save' );
$again = TCSUP_Products::accept( 1 );
tcaf_assert( $id === $again['product_id'] && ! $again['created'] && 1 === count( $GLOBALS['tcaf_products'] ), 'reacceptance is idempotent' );
$GLOBALS['tcaf_rows'][1]['contexto_comercial'] = '';
tcaf_assert( is_wp_error( TCSUP_Products::accept( 1 ) ) && '' === $product->get_price(), 'ordinary acceptance cannot overwrite managed affiliate' );
$GLOBALS['tcaf_rows'][1]['contexto_comercial'] = 'ES-AF';

$GLOBALS['tcaf_rows'][2] = tcaf_row( 2 );
$GLOBALS['tcaf_rows'][2]['pais_origen'] = 'FR';
$direct = TCSUP_Products::accept( 2 );
tcaf_assert( is_array( $direct ) && $direct['created'], 'ordinary acceptance preserved' );
$direct_product = wc_get_product( $direct['product_id'] );
tcaf_assert( $direct_product->is_type( 'simple' ) && '12.00' === $direct_product->get_price() && '14.50' === $direct_product->get_regular_price() && true === $direct_product->get_manage_stock(), 'direct-sale margins and stock unchanged' );
tcaf_assert( 'FR' === get_post_meta( $direct['product_id'], '_seo_pais_origen' ) && 'FR' === get_post_meta( $direct['product_id'], '_seo_proveedor_pais' ), 'direct acceptance transfers market to both existing metadata keys' );
$GLOBALS['tcaf_rows'][2]['pais_origen'] = 'ES';
$conflict = TCSUP_Products::accept( 2 );
tcaf_assert( is_wp_error( $conflict ) && 'tcsup_market_conflict' === $conflict->get_error_code() && 'FR' === get_post_meta( $direct['product_id'], '_seo_pais_origen' ), 'a linked product in another market is never overwritten' );
$GLOBALS['tcaf_rows'][2]['pais_origen'] = 'FR';
update_post_meta( $direct['product_id'], '_seo_pais_origen', '' );
$repair = TCSUP_Products::accept( 2 );
tcaf_assert( is_array( $repair ) && ! $repair['created'] && 'FR' === get_post_meta( $direct['product_id'], '_seo_pais_origen' ), 'reacceptance fills missing product country without duplication' );
$GLOBALS['tcaf_rows'][2]['contexto_comercial'] = 'ES-AF';
tcaf_assert( is_wp_error( TCSUP_Products::accept( 2 ) ) && $direct_product->is_type( 'simple' ) && '12.00' === $direct_product->get_price(), 'no conversion of existing direct product' );

$GLOBALS['tcaf_rows'][3] = tcaf_row( 3, 'ES-AF', 'http://supplier.example/product' );
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'non-HTTPS destination refused' );
$GLOBALS['tcaf_rows'][3] = tcaf_row( 3, 'ES-AF', 'https://user:password@supplier.example/product' );
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'credential-bearing destination refused' );
$GLOBALS['tcaf_rows'][3] = tcaf_row( 3, 'ES-OTHER' );
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'unrecognised context fails closed' );
$GLOBALS['tcaf_rows'][3] = tcaf_row( 3, 'ES-AF' );
$GLOBALS['tcaf_rows'][3]['pais_origen'] = 'FR';
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'conflicting supplier country refused' );
$GLOBALS['tcaf_rows'][3]['pais_origen'] = '';
$GLOBALS['tcaf_default_category'] = 0;
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'missing configured category refuses affiliate creation' );
$GLOBALS['tcaf_default_category'] = 76;
$GLOBALS['tcaf_rows'][3]['proveedor_id_externo'] = $GLOBALS['tcaf_rows'][1]['proveedor_id_externo'];
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ), 'duplicate supplier reference refused' );
$GLOBALS['tcaf_rows'][3]['proveedor_id_externo'] = 'REF-3';
$GLOBALS['tcaf_fail_update'] = true;
tcaf_assert( is_wp_error( TCSUP_Products::accept( 3 ) ) && 3 === count( $GLOBALS['tcaf_products'] ), 'failed link reports error and leaves recoverable external draft' );
$GLOBALS['tcaf_fail_update'] = false;
$recovered = TCSUP_Products::accept( 3 );
tcaf_assert( is_array( $recovered ) && ! $recovered['created'] && 3 === count( $GLOBALS['tcaf_products'] ), 'retry recovers exact draft without duplicate' );

// Filtered jobs recheck the confirmed revision after acquiring the real row lock.
$GLOBALS['tcaf_rows'][4] = tcaf_row( 4 );
$GLOBALS['tcaf_rows'][4]['hash_producto'] = 'original';
$confirmed = TCSUP_Products::acceptance_fingerprint( $GLOBALS['tcaf_rows'][4] );
$GLOBALS['tcaf_rows'][4]['hash_producto'] = 'changed';
$before = count( $GLOBALS['tcaf_products'] );
$changed = TCSUP_Products::accept( 4, $confirmed );
tcaf_assert( is_wp_error( $changed ) && 'tcsup_accept_changed' === $changed->get_error_code() && $before === count( $GLOBALS['tcaf_products'] ), 'changed filtered row causes no product write' );
$confirmed = TCSUP_Products::acceptance_fingerprint( $GLOBALS['tcaf_rows'][4] );
$filtered = TCSUP_Products::accept( 4, $confirmed );
tcaf_assert( is_array( $filtered ) && $filtered['created'], 'unchanged filtered row uses the real draft creation path' );
$confirmed = TCSUP_Products::acceptance_fingerprint( $GLOBALS['tcaf_rows'][4] );
$GLOBALS['tcaf_deny_edit'] = true;
$denied = TCSUP_Products::accept( 4, $confirmed );
tcaf_assert( is_wp_error( $denied ) && 'forbidden' === $denied->get_error_code(), 'filtered linked product requires edit permission' );
unset( $GLOBALS['tcaf_deny_edit'] );

$schema = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-schema.php' );
$admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-admin.php' );
tcaf_assert( false !== strpos( $schema, "pais_origen VARCHAR(2)" ) && false !== strpos( $schema, "contexto_comercial VARCHAR(16) NOT NULL DEFAULT ''" ), 'schema keeps original country width and adds independent context' );
tcaf_assert( 3 === substr_count( $admin, "COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s" ), 'matching market filter in count, rows and export' );
echo "Suppliers affiliate acceptance regression: PASS\n";
