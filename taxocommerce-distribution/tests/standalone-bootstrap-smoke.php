<?php
/**
 * Synthetic Distribution feed recovery contract. No WordPress site, SQL server,
 * real catalog, remote HTTP or public feed paths are used.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'TCDIST_FEED_GROUP', 'fixture' );
define( 'TCDIST_FEED_VERSION', '0.1.25' );
$GLOBALS['fixture_options'] = array();
$GLOBALS['fixture_actions'] = array();
$GLOBALS['fixture_cron'] = array();
$GLOBALS['fixture_reads'] = 0;
$GLOBALS['fixture_dir'] = sys_get_temp_dir() . '/tcdist-' . bin2hex( random_bytes( 8 ) );
mkdir( $GLOBALS['fixture_dir'] );
class WP_Error {
    private $code;
    private $message;
    public function __construct( $code, $message ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function absint( $value ) { return abs( (int) $value ); }
function __( $value, $domain = '' ) { return $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_file_name( $value ) { return basename( (string) $value ); }
function get_option( $key, $default = false ) { return $GLOBALS['fixture_options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) {
    if ( array_key_exists( $key, $GLOBALS['fixture_options'] ) && $GLOBALS['fixture_options'][ $key ] === $value ) {
        return false;
    }
    $GLOBALS['fixture_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { unset( $GLOBALS['fixture_options'][ $key ] ); return true; }
function wp_cache_delete( $key, $group = '' ) { return true; }
function current_time( $type, $gmt = false ) { return gmdate( 'Y-m-d H:i:s' ); }
function wp_date( $format, $timestamp ) { return gmdate( $format, $timestamp ); }
function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) { $GLOBALS['fixture_actions'][ $hook ][] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $accepted = 1 ) {}
function apply_filters( $hook, $value, ...$args ) { return $value; }
function wp_next_scheduled( $hook, $args = array() ) { return $GLOBALS['fixture_cron'][ $hook . json_encode( $args ) ] ?? false; }
function wp_schedule_single_event( $at, $hook, $args = array(), $error = false ) { $GLOBALS['fixture_cron'][ $hook . json_encode( $args ) ] = $at; return true; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { unset( $GLOBALS['fixture_cron'][ $hook . json_encode( $args ) ] ); }
function wp_upload_dir( $time = null, $create = true ) { return array( 'basedir' => $GLOBALS['fixture_dir'], 'baseurl' => 'https://example.test/uploads', 'error' => false ); }
function wp_mkdir_p( $path ) { return is_dir( $path ) || mkdir( $path, 0700, true ); }
function wp_normalize_path( $path ) { return $path; }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function untrailingslashit( $path ) { return rtrim( $path, '/' ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function get_bloginfo( $key ) { return 'Fixture Shop'; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_delete_file( $path ) { if ( is_file( $path ) ) { unlink( $path ); } }
function wp_convert_hr_to_bytes( $value ) { return 1024 * 1024 * 1024; }
function wp_get_environment_type() { return 'staging'; }
function get_theme_mod( $key ) { return 900; }
function get_post_thumbnail_id( $id ) { return 3 === $id ? 300 : ( 5 === $id ? 900 : 0 ); }
function get_post_meta( $id, $key, $single = true ) { return 9 === $id && '_tcsup_commercial_context' === $key ? 'ES-AF' : ''; }
function wp_attachment_is_image( $id ) { return in_array( $id, array( 300, 301, 900 ), true ); }
function wp_get_attachment_image_url( $id, $size ) { return 'https://example.test/media/' . $id . '.jpg'; }
function esc_url_raw( $url, $protocols = null ) { return preg_match( '#^https?://#', $url ) ? $url : ''; }
function wp_remote_get() { throw new RuntimeException( 'No remote HTTP permitted.' ); }
function wc_get_product( $id ) { return new TCDIST_Fixture_Product( $id ); }
class TCDIST_Fixture_Product {
    private $id;
    public function __construct( $id ) { $this->id = $id; }
    public function get_id() { return $this->id; }
    public function get_parent_id() { return 4 === $this->id ? 2 : 0; }
    public function get_image_id() { return 0; }
    public function get_gallery_image_ids() { return array(); }
    public function is_type( $type ) { return 'variable' === $type; }
}
class TCDIST_Fixture_DB {
    public $prefix = 'fixture_';
    public $posts = 'fixture_posts';
    public $last_error = '';
    public $error = false;
    public $image_error = false;
    public $ids = array();
    public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
    public function esc_like( $value ) { return $value; }
    public function get_var( $query ) {
        $this->last_error = '';
        return is_array( $query ) ? $query[1][0] : count( $this->ids );
    }
    public function get_col( $query, $column = 0 ) {
        $this->last_error = '';
        if ( str_starts_with_fixture( $query[0], 'SHOW COLUMNS' ) ) {
            return str_ends_with_fixture( $query[1][0], 'seo_media_usos' ) ? array( 'object_id', 'object_type', 'attachment_id' ) : array( 'product_id', 'object_id', 'image_url', 'status', 'http_status', 'last_checked', 'is_primary', 'position', 'id' );
        }
        if ( str_starts_with_fixture( $query[0], 'SELECT attachment_id' ) ) {
            return 6 === $query[1][1] ? array( 301 ) : array();
        }
        if ( $this->error ) {
            $this->last_error = 'fixture database timeout';
            return array();
        }
        return array_slice( array_values( array_filter( $this->ids, static function ( $id ) use ( $query ) { return $id > $query[1][0]; } ) ), 0, $query[1][1] );
    }
    public function get_results( $query, $format ) {
        $this->last_error = '';
        if ( $this->image_error ) {
            $this->last_error = 'fixture image query failure';
            return array();
        }
        $id = $query[1][2];
        $key = $query[1][1];
        if ( 2 === $id && 'object_id' === $key ) {
            return array(
                array( 'image_url' => 'https://supplier.test/dead.jpg', 'http_status' => 404, 'last_checked' => '2026-11-29', 'is_primary' => 1 ),
                array( 'image_url' => 'https://supplier.test/real.jpg', 'http_status' => 200, 'last_checked' => '2026-11-29', 'is_primary' => 0 ),
            );
        }
        return array();
    }
}
function str_starts_with_fixture( $s, $prefix ) { return 0 === strpos( $s, $prefix ); }
function str_ends_with_fixture( $s, $suffix ) { return substr( $s, -strlen( $suffix ) ) === $suffix; }
function tcdist_test( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( 'FAIL: ' . $message );
    }
}
$GLOBALS['wpdb'] = new TCDIST_Fixture_DB();
require dirname( __DIR__ ) . '/includes/worker.php';
require dirname( __DIR__ ) . '/includes/feeds/core.php';
require dirname( __DIR__ ) . '/includes/feeds/channels.php';
$dir = $GLOBALS['fixture_dir'];
try {
    tcdist_test( ! function_exists( 'seo_images_get_external_product_images' ), 'No legacy PHP dependency' );
    tcdist_test( array( 'https://supplier.test/real.jpg' ) === tcdist_feed_product_images( new TCDIST_Fixture_Product( 2 ) ), 'External registry via object_id; confirmed 404 excluded' );
    tcdist_test( array( 'https://supplier.test/real.jpg' ) === tcdist_feed_product_images( new TCDIST_Fixture_Product( 4 ) ), 'Variation inherits parent supplier image' );
    tcdist_test( array( 'https://example.test/media/300.jpg' ) === tcdist_feed_product_images( new TCDIST_Fixture_Product( 3 ) ), 'Native media' );
    tcdist_test( array( 'https://example.test/media/301.jpg' ) === tcdist_feed_product_images( new TCDIST_Fixture_Product( 6 ) ), 'Registered local media' );
    tcdist_test( array() === tcdist_feed_product_images( new TCDIST_Fixture_Product( 5 ) ), 'No logo masquerading as product image' );
    $GLOBALS['wpdb']->image_error = true;
    tcdist_test( is_wp_error( tcdist_feed_product_images( new TCDIST_Fixture_Product( 2 ) ) ), 'Image read error is not missing_image' );
    $GLOBALS['wpdb']->image_error = false;
    $GLOBALS['wpdb']->last_error = '';
    $low = tcdist_feed_adaptive_config();
    $high = array( 'last_batch_rows' => 100, 'last_batch_target_rows' => 100, 'last_batch_duration' => 3.0, 'last_batch_cpu_percent' => 92, 'last_batch_memory_ratio' => 0.20 );
    tcdist_test( tcdist_feed_adaptive_plan( $high )['batch_size'] < 100 && tcdist_feed_adaptive_delay( $high ) >= 15, 'CPU pressure shrinks batch and increases rest' );
    update_option( 'tcdist_feed_workload_v1', 1 );
    tcdist_test( tcdist_feed_adaptive_config()['max_rows'] < $low['max_rows'], 'Five-level load control' );
    update_option( 'tcdist_feed_workload_v1', 3 );
    $file_a = $dir . '/a.tmp';
    $file_b = $dir . '/b.tmp';
    $final_a = $dir . '/public-a.xml';
    $final_b = $dir . '/public-b.json';
    file_put_contents( $final_a, 'PREVIOUS_A' );
    file_put_contents( $final_b, 'PREVIOUS_B' );
    tcdist_test( true === tcdist_feed_channel_write_header( 'google', $file_a ), 'XML header' );
    tcdist_test( true === tcdist_feed_channel_write_header( 'json', $file_b ), 'JSON header' );
    $state = array( 'run_id' => 'fixture-run', 'status' => 'running', 'checkpoint_version' => TCDIST_FEED_CHECKPOINT_VERSION, 'cursor' => 0, 'candidate_total' => 2, 'processed' => 0, 'written' => 0, 'excluded' => 0, 'excluded_reasons' => array(), 'errors' => array(), 'not_before' => 0, 'adaptive_next_batch_size' => 100, 'files' => array(
        'google' => array( 'temp' => $file_a, 'final' => $final_a, 'filename' => 'public-a.xml' ),
        'json' => array( 'temp' => $file_b, 'final' => $final_b, 'filename' => 'public-b.json' ),
    ) );
    tcdist_feed_commit_state( $state );
    $checkpoint = tcdist_feed_checkpoint( $state, 100 );
    $saved_a = file_get_contents( $file_a );
    $saved_b = file_get_contents( $file_b );
    file_put_contents( $file_a, '<partial>', FILE_APPEND );
    file_put_contents( $file_b, 'partial json', FILE_APPEND );
    // Simulate fatal PHP after the append and before cursor commit.
    tcdist_test( false === tcdist_feed_run_manager_slice( 8, 'fixture' ), 'Interrupted batch schedules retry' );
    $retry = tcdist_feed_state();
    tcdist_test( 1 === $retry['retry_count'] && 50 === $retry['adaptive_next_batch_size'] && 0 === $retry['processed'], 'Retry from committed cursor with smaller batch' );
    tcdist_test( false !== wp_next_scheduled( TCDIST_FEED_WATCHDOG_HOOK, array( 'fixture-run' ) ), 'Watchdog scheduled before work' );
    tcdist_test( tcdist_feed_restore_checkpoint( $retry ) && file_get_contents( $file_a ) === $saved_a && file_get_contents( $file_b ) === $saved_b, 'All temporary files rolled back exactly' );
    tcdist_test( 'PREVIOUS_A' === file_get_contents( $final_a ) && 'PREVIOUS_B' === file_get_contents( $final_b ), 'Old public files untouched during recovery' );
    $retry['not_before'] = 0;
    tcdist_feed_commit_state( $retry );
    $GLOBALS['wpdb']->error = true;
    tcdist_feed_run_manager_slice( 8, 'fixture' );
    $after_error = tcdist_feed_state();
    tcdist_test( 'running' === $after_error['status'] && 0 === $after_error['processed'] && 2 === $after_error['retry_count'], 'Failed SQL cursor read cannot complete generation' );
    $GLOBALS['wpdb']->error = false;
    $GLOBALS['wpdb']->last_error = '';
    $GLOBALS['wpdb']->ids = array( 1, 9 );
    $after_error['not_before'] = 0;
    tcdist_feed_commit_state( $after_error );
    tcdist_feed_run_manager_slice( 8, 'fixture' );
    $done = tcdist_feed_state();
    tcdist_test( 'completed' === $done['status'] && 2 === $done['processed'] && 2 === $done['excluded'] && 1 === $done['excluded_reasons']['variable_parent'] && 1 === $done['excluded_reasons']['affiliate_product'], 'Affiliate exclusion and ordinary eligibility counted once, without retry or feed record' );
    tcdist_test( array() === json_decode( file_get_contents( $final_b ), true )['products'], 'Final JSON is valid after replay' );
    tcdist_test( 1 === substr_count( file_get_contents( $final_a ), '</rss>' ), 'XML footer written exactly once' );
    // A real record must round-trip and write errors must propagate.
    $json = $dir . '/record.json';
    tcdist_test( true === tcdist_feed_channel_write_header( 'json', $json ), 'Record JSON header' );
    tcdist_test( true === tcdist_feed_channel_append_record( 'json', $json, array( 'id' => 'wc-1', 'title' => 'Fixture' ) ), 'JSON record serialized' );
    tcdist_test( true === tcdist_feed_channel_finalize( 'json', $json ) && 'wc-1' === json_decode( file_get_contents( $json ), true )['products'][0]['id'], 'JSON record round-trip' );
    tcdist_test( is_wp_error( tcdist_feed_channel_append_record( 'json', $dir . '/missing/record.json', array( 'id' => 'wc-1' ) ) ), 'Write error propagated' );
    echo "PASS: native and external images, PHP load limits, watchdog, exact checkpoint recovery, SQL error retry and complete feed files.\n";
} finally {
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
    foreach ( $iterator as $file ) {
        $file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
    }
    rmdir( $dir );
}

require __DIR__ . '/overview-i18n-smoke.php';
