<?php
/** Offline supplier fallback regression: no WordPress site or live HTTP calls. */
define( 'ARRAY_A', 'ARRAY_A' );
define( 'ABSPATH', sys_get_temp_dir() . '/tci-supplier-' . bin2hex( random_bytes( 6 ) ) . '/' );
foreach ( array( ABSPATH, ABSPATH . 'wp-admin', ABSPATH . 'wp-admin/includes' ) as $dir ) { mkdir( $dir ); }
foreach ( array( 'file.php', 'media.php', 'image.php' ) as $file ) { touch( ABSPATH . 'wp-admin/includes/' . $file ); }

class WP_Error {
	private $code; private $message; private $data;
	public function __construct( $code, $message, $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\\-]/', '', strtolower( $value ) ); }
function set_post_thumbnail( $id, $attachment ) { $GLOBALS['thumbnails'][ $id ] = $attachment; return true; }
function absint( $value ) { return abs( (int) $value ); }
function __( $message, $domain = '' ) { return $message; }
function taxonomy_exists( $scope ) { return 'product_cat' === $scope; }
function current_user_can( $cap, $id = 0 ) { return true; }
function get_post_type( $id ) { return isset( $GLOBALS['products'][ $id ] ) ? 'product' : false; }
function get_post_thumbnail_id( $id ) { return $GLOBALS['thumbnails'][ $id ] ?? 0; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][ $id ][ $key ] = $value; }
function current_time( $type ) { return '2026-12-13 12:00:00'; }
function get_the_title( $id ) { return 'Test product ' . $id; }
function wp_http_validate_url( $url ) { return 1 === preg_match( '#^https://example[.]test/[^ ]+$#', $url ); }
function wp_max_upload_size() { return 8000000; }
function wp_tempnam( $prefix ) { return tempnam( ABSPATH, $prefix ); }
function wp_delete_file( $path ) { if ( file_exists( $path ) ) { unlink( $path ); } }
function wp_getimagesize( $file ) { return getimagesize( $file ); }
function esc_sql( $sql ) { return $sql; }
function get_posts( $args ) { return array(); }
function wp_attachment_is_image( $id ) { return isset( $GLOBALS['attachments'][ $id ] ); }
function get_attached_file( $id ) { return $GLOBALS['attachments'][ $id ] ?? ''; }
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['calls'][] = $url;
	if ( false !== strpos( $url, 'forbidden' ) ) { return array( 'response' => array( 'code' => 403 ) ); }
	if ( false !== strpos( $url, 'blocked' ) ) { return new WP_Error( 'http_error', 'Blocked' ); }
	file_put_contents( $args['filename'], false !== strpos( $url, 'html' ) ? '<html>Not an image</html>' : base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVQIHWP4z8DwHwAFgAI/ScLttAAAAABJRU5ErkJggg==' ) );
	return array( 'response' => array( 'code' => 200 ) );
}
function wp_remote_retrieve_response_code( $response ) { return $response['response']['code'] ?? 0; }
function media_handle_sideload( $info, $id, $title ) {
	$attachment_id = 200 + count( $GLOBALS['attachments'] );
	$target = ABSPATH . basename( $info['name'] );
	rename( $info['tmp_name'], $target );
	$GLOBALS['attachments'][ $attachment_id ] = $target;
	return $attachment_id;
}
class TaxoCommerce_Images_Maintenance {
	private static $locked = false;
	public static function lock( $scope ) { if ( self::$locked ) { return false; } self::$locked = true; return true; }
	public static function unlock( $scope ) { self::$locked = false; }
}
class SupplierFixtureDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public function esc_like( $value ) { return $value; }
	public function prepare( $query, ...$args ) { return array( $query, $args ); }
	public function get_var( $prepared ) {
		list( $query, $args ) = $prepared;
		return 0 === strpos( $query, 'SHOW TABLES LIKE' ) && in_array( $args[0], array( 'wp_seo_supplier_images', 'wp_seo_proveedores_productos' ), true ) ? $args[0] : null;
	}
	public function get_results( $prepared, $format ) {
		list( $query, $args ) = $prepared;
		if ( false === strpos( $query, 'SELECT id, imagenes' ) ) { throw new RuntimeException( 'Unexpected SQL: ' . $query ); }
		$result = array();
		foreach ( $GLOBALS['catalog'] as $owner => $values ) {
			foreach ( $values as $i => $value ) {
				$row_id = $owner * 10 + $i;
				if ( ( $owner === $args[1] || ( 0 === $owner && $row_id === $args[2] ) ) && ( ! in_array( $owner, array( 107, 108 ), true ) || 1 === $args[3] ) ) { $result[] = array( 'id' => $row_id, 'imagenes' => $value ); }
			}
		}
		if ( 700 === $args[2] && false !== strpos( $query, 'object_id IS NULL OR object_id = 0' ) ) { $result[] = array( 'id' => 700, 'imagenes' => '{"gallery":[{"url":"https://example.test/forward.png"}]}' ); }
		return $result;
	}
	public function get_col( $prepared ) {
		list( $query, $args ) = $prepared;
		if ( 0 === strpos( $query, 'SHOW COLUMNS' ) ) {
			return 'wp_seo_supplier_images' === $args[0] ? array( 'id', 'product_id', 'status', 'image_url', 'is_primary', 'position' ) : array( 'id', 'object_id', 'estado_seleccion', 'imagenes' );
		}
		if ( false !== strpos( $query, 'SELECT image_url' ) ) {
			$active = $GLOBALS['registered'][ $args[2] ] ?? array();
			return 1 === ( $args[4] ?? 0 ) ? array_merge( $active, $GLOBALS['inactive'][ $args[2] ] ?? array() ) : $active;
		}
		if ( false !== strpos( $query, 'SELECT imagenes' ) ) { return $GLOBALS['catalog'][ $args[1] ] ?? array(); }
		throw new RuntimeException( 'Unexpected SQL: ' . $query );
	}
}
function verify_supplier( $condition, $message ) {
	if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $message ); }
	echo 'PASS: ' . $message . PHP_EOL;
}
$GLOBALS['wpdb'] = new SupplierFixtureDB();
$GLOBALS['products'] = array_fill_keys( range( 101, 110 ), true );
$GLOBALS['thumbnails'] = array( 103 => 777 );
$GLOBALS['meta'] = array( 106 => array( '_seo_proveedor_catalogo_id' => 700 ), 110 => array( '_seo_proveedor_catalogo_id' => 1070 ) );
$GLOBALS['calls'] = array();
$GLOBALS['attachments'] = array();
$GLOBALS['registered'] = array(
	101 => array( 'https://example.test/blocked-primary.png', 'https://example.test/good-registry.png' ),
	103 => array( 'https://example.test/not-needed.png' ),
	105 => array( 'https://example.test/blocked-a.png', 'https://example.test/blocked-b.png', 'https://example.test/blocked-c.png', 'https://example.test/blocked-d.png' ),
);
$GLOBALS['inactive'] = array( 109 => array( 'https://example.test/inactive.png' ) );
$GLOBALS['catalog'] = array(
	101 => array( '["https://example.test/html-inventory.png","https://example.test/good-inventory.png"]' ),
	102 => array( '["https://example.test/blocked-inventory.png","https://example.test/good-catalog.png"]' ),
	107 => array( '["https://example.test/other-state.png"]' ),
	108 => array( '["https://example.test/forbidden-other-state.png"]' ),
);
require dirname( __DIR__ ) . '/includes/class-taxocommerce-images-assignment.php';
try {
	$urls = TaxoCommerce_Images_Assignment::supplier_urls( 101 );
	verify_supplier( array( 'https://example.test/blocked-primary.png', 'https://example.test/html-inventory.png', 'https://example.test/good-inventory.png', 'https://example.test/good-registry.png' ) === $urls, 'registry and inventory alternatives interleave without borrowing other products' );
	verify_supplier( array( 'https://example.test/blocked-inventory.png', 'https://example.test/good-catalog.png' ) === TaxoCommerce_Images_Assignment::supplier_urls( 102 ), 'catalog-only JSON array is supported' );
	$method = new ReflectionMethod( 'TaxoCommerce_Images_Assignment', 'import_supplier_image' );
	$one = $method->invoke( null, 101 );
	verify_supplier( is_int( $one ) && is_file( $GLOBALS['attachments'][ $one ] ), 'failed primary and invalid downloaded bytes fall through to a real local Media image' );
	verify_supplier( array_slice( $GLOBALS['calls'], 0, 3 ) === array_slice( $urls, 0, 3 ), 'bounded primary, invalid and alternate HTTP requests in expected order' );
	$two = $method->invoke( null, 102 );
	verify_supplier( is_int( $two ) && is_file( $GLOBALS['attachments'][ $two ] ), 'catalog-only product can be imported without supplier registry image' );
	$count = count( $GLOBALS['calls'] );
	$existing = $method->invoke( null, 103 );
	verify_supplier( is_wp_error( $existing ) && 'tci_supplier_permission' === $existing->get_error_code() && count( $GLOBALS['calls'] ) === $count, 'existing product featured image is never overwritten or downloaded' );
	$none = $method->invoke( null, 104 );
	verify_supplier( is_wp_error( $none ) && 'tci_supplier_missing' === $none->get_error_code(), 'product without any registered source remains pending' );
	$failed = $method->invoke( null, 105 );
	verify_supplier( is_wp_error( $failed ) && 'tci_supplier_more' === $failed->get_error_code() && 3 === ( $failed->get_error_data()['attempts'] ?? 0 ), 'first batch stops after three HTTP attempts without exhausting the gallery' );
	$data = $failed->get_error_data();
	$GLOBALS['meta'][105]['_taxocommerce_images_supplier_assignment'] = array_merge( $data, array( 'status' => 'searching', 'policy' => TaxoCommerce_Images_Assignment::PRODUCT_ASSIGNMENT_POLICY ) );
	$failed = $method->invoke( null, 105 );
	verify_supplier( is_wp_error( $failed ) && 'tci_supplier_http' === $failed->get_error_code() && 4 === ( $failed->get_error_data()['attempts'] ?? 0 ), 'next batch tries fourth URL and only then finishes' );
	verify_supplier( 9 === count( $GLOBALS['calls'] ), 'no unrelated URL or repeated HTTP downloads' );
	verify_supplier( array( 'https://example.test/forward.png' ) === TaxoCommerce_Images_Assignment::supplier_urls( 106 ), 'exact forward catalog link and nested JSON gallery are supported' );
	verify_supplier( 'http_error' === ( $failed->get_error_data()['transport_code'] ?? '' ), 'transport error code survives gallery continuation' );
	$GLOBALS['registered'][106] = array( 'https://example.test/forbidden.png' );
	$count = count( $GLOBALS['calls'] );
	$foreign = TaxoCommerce_Images_Assignment::assign_from_supplier( 106, hash( 'sha256', 'https://example.test/good-registry.png' ) );
	verify_supplier( is_wp_error( $foreign ) && count( $GLOBALS['calls'] ) === $count, 'manual selection cannot import another product URL' );
	$denied = TaxoCommerce_Images_Assignment::assign_from_supplier( 106, hash( 'sha256', 'https://example.test/forbidden.png' ) );
	verify_supplier( is_wp_error( $denied ) && 403 === ( $denied->get_error_data()['http_status'] ?? 0 ) && count( $GLOBALS['calls'] ) === $count + 1, 'manual selection attempts only selected URL and exposes HTTP 403' );
	$selected = TaxoCommerce_Images_Assignment::assign_from_supplier( 106, hash( 'sha256', 'https://example.test/forward.png' ) );
	verify_supplier( true === $selected && ! empty( $GLOBALS['thumbnails'][106] ) && count( $GLOBALS['calls'] ) === $count + 2, 'selected alternate is assigned locally without retrying blocked URL' );
	$existing = TaxoCommerce_Images_Assignment::assign_from_supplier( 106, hash( 'sha256', 'https://example.test/forward.png' ) );
	verify_supplier( is_wp_error( $existing ) && count( $GLOBALS['calls'] ) === $count + 2, 'manual selection never replaces existing featured image' );
	verify_supplier( array() === TaxoCommerce_Images_Assignment::supplier_urls( 107 ), 'Legacy commercial-state filter unchanged' );
	verify_supplier( array( 'https://example.test/other-state.png' ) === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 107 ), 'Assignment sees exact catalogue regardless of commercial state' );
	verify_supplier( array( 'https://example.test/other-state.png' ) === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 107, true ), 'Manual link visible independently of commercial state' );
	verify_supplier( array() === TaxoCommerce_Images_Assignment::supplier_urls( 109 ) && array() === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 109 ), 'Inactive registry remains excluded from legacy and automatic assignment' );
	verify_supplier( array( 'https://example.test/inactive.png' ) === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 109, true ), 'Inactive registered URL visible for explicit manual selection' );
	verify_supplier( array() === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 110, true ), 'Conflicting forward catalogue ownership never leaks URLs' );
	$before = count( $GLOBALS['calls'] );
	$failed_state = $method->invoke( null, 108 );
	verify_supplier( is_wp_error( $failed_state ) && 403 === ( $failed_state->get_error_data()['http_status'] ?? 0 ), 'Existing catalogue URL with HTTP failure is not misreported as missing' );
	verify_supplier( array( 'https://example.test/forbidden-other-state.png' ) === TaxoCommerce_Images_Assignment::assignment_supplier_urls( 108, true ), 'Manual URL remains visible after HTTP failure' );
	verify_supplier( true === TaxoCommerce_Images_Assignment::assign_from_supplier( 109, hash( 'sha256', 'https://example.test/inactive.png' ) ) && count( $GLOBALS['calls'] ) === $before + 2, 'Explicit same-product inactive URL can be imported with normal safety checks' );
} finally {
	foreach ( glob( ABSPATH . '*' ) as $item ) {
		if ( is_dir( $item ) ) {
			foreach ( glob( $item . '/*' ) as $child ) {
				if ( is_dir( $child ) ) { foreach ( glob( $child . '/*' ) as $file ) { unlink( $file ); } rmdir( $child ); }
			}
			rmdir( $item );
		} else { unlink( $item ); }
	}
	rmdir( ABSPATH );
}
