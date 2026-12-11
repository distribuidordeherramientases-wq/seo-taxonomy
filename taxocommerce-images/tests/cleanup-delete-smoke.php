<?php
/** Offline deletion regression with temporary fixture files only. */
define( 'ABSPATH', __DIR__ );
class WP_Error {
	private $code; private $message;
	public function __construct( $code, $message ) { $this->code = $code; $this->message = $message; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function absint( $v ) { return abs( (int) $v ); }
function current_user_can( $cap, $id = 0 ) { return 110 !== (int) $id; }
function get_current_user_id() { return 7; }
function current_time( $format ) { return '2026-12-09 15:00:00'; }
function wp_cache_delete( $key, $group ) {}
function wp_normalize_path( $path ) { return $path; }
function wp_basename( $path ) { return basename( $path ); }
function apply_filters( $name, $value, $id ) { return $value; }
function get_option( $key, $default = false ) { return $GLOBALS['opts'][$key] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['opts'][$key] = $value; return true; }
function get_post( $id ) { return $GLOBALS['posts'][$id] ?? null; }
function get_post_status( $id ) { return isset( $GLOBALS['posts'][$id] ) ? $GLOBALS['posts'][$id]->post_status : false; }
function get_post_field( $field, $id ) { return $GLOBALS['posts'][$id]->{$field} ?? 0; }
function wp_attachment_is_image( $id ) { return isset( $GLOBALS['files'][$id] ) && isset( $GLOBALS['posts'][$id] ); }
function get_attached_file( $id, $unfiltered = false ) { return $GLOBALS['files'][$id] ?? false; }
function get_post_meta( $id, $key, $single = false ) { return $GLOBALS['meta'][$id][$key] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][$id][$key] = $value; return true; }
function taxocommerce_images_refs_get_attachment_files( $id ) { return isset( $GLOBALS['files'][$id] ) ? array( $GLOBALS['files'][$id] ) : array(); }
function taxocommerce_images_refs_build_usage_report( $posts, $strict = false ) {
	if ( $strict || $GLOBALS['fail_references'] ) { throw new RuntimeException( 'Deletion must never rebuild the reference report.' ); }
	$usage = array();
	foreach ( $posts as $post ) { $usage[$post->ID] = 102 === $post->ID ? 1 : 0; }
	return $usage;
}
function wp_delete_attachment( $id, $force = false ) {
	if ( ! $force ) { throw new RuntimeException( 'Expected explicit deletion' ); }
	$GLOBALS['deleted'][] = $id;
	$post = $GLOBALS['posts'][$id];
	unlink( $GLOBALS['files'][$id] );
	unset( $GLOBALS['posts'][$id] );
	return $post;
}
class FixtureDB {
	public $posts = 'wp_posts';
	public $postmeta = 'wp_postmeta';
	public $termmeta = 'wp_termmeta';
	public $prefix = 'wp_';
	public $last_error = '';
	public function esc_like( $v ) { return $v; }
	public function prepare( $query, ...$args ) { return array( $query, count( $args ) === 1 && is_array( $args[0] ) ? $args[0] : $args ); }
	public function get_col( $prepared ) {
		list( $query, $args ) = $prepared;
		if ( strpos( $query, 'SELECT DISTINCT p.ID' ) !== false ) {
			$cursor = $args[7];
			return array_slice( array_values( array_filter( range( 101, 110 ), function ( $id ) use ( $cursor ) {
				return $id > $cursor && isset( $GLOBALS['posts'][$id] )
					&& in_array( $GLOBALS['meta'][$id]['_taxocommerce_images_cleanup_result']['status'], array( 'unused', 'duplicate' ), true );
			} ) ), 0, $args[8] );
		}
		if ( strpos( $query, 'SELECT DISTINCT pm.post_id' ) !== false ) { return 106 === (int) $args[2] ? array( 111 ) : array(); }
		if ( strpos( $query, 'SHOW COLUMNS' ) !== false ) { return array( 'image_url' ); }
		throw new RuntimeException( 'Unexpected get_col: ' . $query );
	}
	public function get_var( $prepared ) {
		list( $query, $args ) = $prepared;
		if ( strpos( $query, 'SHOW TABLES' ) !== false ) { return 'wp_seo_supplier_images' === $args[0] ? $args[0] : null; }
		if ( strpos( $query, "meta_key='_thumbnail_id'" ) !== false ) { return '105' === $args[1] ? 1 : null; }
		if ( strpos( $query, "meta_key='thumbnail_id'" ) !== false ) { return null; }
		if ( strpos( $query, 'SELECT 1 FROM %i WHERE %i LIKE %s' ) !== false ) { return strpos( implode( ' ', $args ), 'image-109.png' ) !== false ? 1 : null; }
		throw new RuntimeException( 'Unexpected get_var: ' . $query );
	}
}
class TaxoCommerce_Images_Assignment {
	public static function scopes() { return array( 'product' => 'Products', 'page' => 'Pages' ); }
}
class TaxoCommerce_Images_Load {
	public static function batch_size( $mode ) { return 25; }
	public static function priority( $mode ) { return 5; }
	public static function begin() { return array(); }
	public static function memory_percent() { return 10; }
	public static function finish( $mode, $measure, $processed ) { return array( 'items' => $processed ); }
}
class TaxoCommerce_Images_Maintenance {
	public static $report = array( 'run' => 'report-1', 'status' => 'complete', 'delete_policy' => 2 );
	public static $held = array();
	public static $removed = 0;
	public static function state( $mode ) { return self::$report; }
	public static function lock( $name ) { if ( isset( self::$held[$name] ) ) { return false; } self::$held[$name] = true; return true; }
	public static function unlock( $name ) { unset( self::$held[$name] ); }
	public static function local_file( $path ) { return is_string( $path ) && is_file( $path ) && strpos( realpath( $path ), $GLOBALS['root'] . DIRECTORY_SEPARATOR ) === 0; }
	public static function record_cleanup_removal( $run, $bytes ) { ++self::$removed; }
}
function check_delete( $ok, $message ) { if ( ! $ok ) { throw new RuntimeException( 'FAIL: ' . $message ); } echo 'PASS: ' . $message . PHP_EOL; }
$GLOBALS['root'] = sys_get_temp_dir() . '/tci-delete-' . bin2hex( random_bytes( 8 ) );
mkdir( $GLOBALS['root'] );
$GLOBALS['posts'] = $GLOBALS['files'] = $GLOBALS['meta'] = $GLOBALS['opts'] = $GLOBALS['deleted'] = array();
$GLOBALS['fail_references'] = false;
$GLOBALS['wpdb'] = new FixtureDB();
require dirname( __DIR__ ) . '/includes/class-taxocommerce-images-delete.php';
try {
	foreach ( range( 100, 111 ) as $id ) {
		$file = $GLOBALS['root'] . '/image-' . $id . '.png';
		file_put_contents( $file, in_array( $id, array( 100, 102, 103, 104 ), true ) ? 'identical' : 'fixture-' . $id );
		$GLOBALS['files'][$id] = $file;
		$GLOBALS['posts'][$id] = (object) array( 'ID' => $id, 'post_status' => 'inherit', 'post_parent' => 107 === $id ? 900 : 0 );
		$status = 100 === $id ? 'keeper' : ( 103 === $id ? 'duplicate' : ( in_array( $id, array( 101, 110 ), true ) ? 'unused' : 'review' ) );
		$GLOBALS['meta'][$id] = array( '_taxocommerce_images_cleanup_result' => array( 'run' => 'report-1', 'status' => $status, 'duplicate' => 104 === $id ? 999 : 100 ), '_taxocommerce_images_digest' => hash_file( 'sha256', $file ) );
	}
	$GLOBALS['posts'][900] = (object) array( 'ID' => 900, 'post_status' => 'publish' );
	$GLOBALS['files'][111] = $GLOBALS['files'][106];
	file_put_contents( $GLOBALS['files'][108], 'changed-after-report' );
	$job = array( 'status' => 'running', 'actor' => 7, 'report_run' => 'report-1', 'cursor' => 0, 'reviewed' => 0, 'removed' => 0, 'protected' => 0, 'errors' => 0, 'saved_bytes' => 0, 'recent' => array() );
	$GLOBALS['fail_references'] = true;
	// Evaluate analysis against provisional candidate rows, then restore the
	// finalized statuses that the deletion cursor is allowed to consume.
	foreach ( range( 102, 109 ) as $id ) {
		$GLOBALS['meta'][$id]['_taxocommerce_images_cleanup_result']['status'] = 104 === $id ? 'duplicate' : 'unused';
	}
	check_delete( 'referenced' === TaxoCommerce_Images_Delete::scan_protection( 105, 'report-1', array( 105 => 0 ) ), 'native thumbnail reference is rejected during analysis' );
	check_delete( 'referenced' === TaxoCommerce_Images_Delete::scan_protection( 102, 'report-1', array( 102 => 1 ) ), 'used duplicate is rejected during analysis' );
	check_delete( 'active_parent' === TaxoCommerce_Images_Delete::scan_protection( 107, 'report-1', array( 107 => 0 ) ), 'active parent is rejected during analysis' );
	check_delete( 'file_changed' === TaxoCommerce_Images_Delete::scan_protection( 108, 'report-1', array( 108 => 0 ) ), 'changed file is rejected during analysis' );
	check_delete( 'keeper_not_verified' === TaxoCommerce_Images_Delete::scan_protection( 104, 'report-1', array( 104 => 0 ) ), 'missing duplicate keeper is rejected during analysis' );
	check_delete( 'shared_files' === TaxoCommerce_Images_Delete::scan_protection( 106, 'report-1', array( 106 => 0 ) ), 'shared source files are rejected during analysis' );
	check_delete( 'supplier_reference' === TaxoCommerce_Images_Delete::scan_protection( 109, 'report-1', array( 109 => 0 ) ), 'supplier reference is rejected during analysis' );
	foreach ( range( 102, 109 ) as $id ) {
		$GLOBALS['meta'][$id]['_taxocommerce_images_cleanup_result']['status'] = 103 === $id ? 'duplicate' : 'review';
	}
	TaxoCommerce_Images_Maintenance::$report['delete_policy'] = 1;
	$result = TaxoCommerce_Images_Delete::batch( $job );
	check_delete( is_wp_error( $result ) && ! $GLOBALS['deleted'], 'old policy cannot authorize deletion' );
	TaxoCommerce_Images_Maintenance::$report['delete_policy'] = 2;
	$result = TaxoCommerce_Images_Delete::batch( array_merge( $job, array( 'report_run' => 'old' ) ) );
	check_delete( is_wp_error( $result ) && ! $GLOBALS['deleted'], 'stale report cannot authorize deletion' );
	$result = TaxoCommerce_Images_Delete::batch( array_merge( $job, array( 'status' => 'paused' ) ) );
	check_delete( is_wp_error( $result ) && ! $GLOBALS['deleted'], 'paused job cannot delete' );
	$result = TaxoCommerce_Images_Delete::batch( $job );
	check_delete( ! is_wp_error( $result ), 'safe batch finishes' );
	check_delete( array( 101, 103 ) === $GLOBALS['deleted'], 'only scan-approved attachment and duplicate removed' );
	check_delete( 'complete' === $result['status'] && 3 === $result['reviewed'] && 2 === $result['removed'] && 1 === $result['protected'], 'progress and protected totals persist' );
	check_delete( is_file( $GLOBALS['files'][100] ) && is_file( $GLOBALS['files'][102] ) && is_file( $GLOBALS['files'][106] ), 'keeper, used duplicate and shared file preserved' );
	check_delete( 2 === TaxoCommerce_Images_Maintenance::$removed && $result['saved_bytes'] > 0, 'only confirmed removed files counted' );
	check_delete( ! TaxoCommerce_Images_Maintenance::$held, 'locks released on every outcome' );
	check_delete( 'permission_denied' === $GLOBALS['meta'][110][TaxoCommerce_Images_Delete::RESULT]['reason'], 'specific permission failure is logged without re-checking references' );
} finally {
	foreach ( glob( $GLOBALS['root'] . '/*' ) as $file ) { unlink( $file ); }
	rmdir( $GLOBALS['root'] );
}
