<?php
/** Isolated metadata-only inventory regression; never scans a real website. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
$fixture = sys_get_temp_dir() . '/tcs-inventory-' . bin2hex( random_bytes( 8 ) );
mkdir( $fixture . '/content/uploads/2026/12', 0700, true );
mkdir( $fixture . '/content/plugins/sample', 0700, true );
mkdir( $fixture . '/content/mu-plugins', 0700, true );
mkdir( $fixture . '/content/themes/example', 0700, true );
mkdir( $fixture . '/content/cache', 0700, true );
mkdir( $fixture . '/outside', 0700, true );
define( 'ABSPATH', $fixture . '/' );
define( 'WP_CONTENT_DIR', $fixture . '/content' );
define( 'WP_PLUGIN_DIR', WP_CONTENT_DIR . '/plugins' );
define( 'WPMU_PLUGIN_DIR', WP_CONTENT_DIR . '/mu-plugins' );
$GLOBALS['tcs_inventory_options'] = array();
$GLOBALS['tcs_inventory_transients'] = array();
$GLOBALS['tcs_inventory_hooks'] = array();
$GLOBALS['tcs_inventory_user'] = 7;
$GLOBALS['tcs_inventory_site'] = 1;
$GLOBALS['tcs_inventory_allowed'] = true;
$GLOBALS['tcs_inventory_nonce'] = true;
$GLOBALS['tcs_inventory_multisite'] = false;
function __( $message, $domain = '' ) { return $message; }
function add_action( $hook, $callback ) { $GLOBALS['tcs_inventory_hooks'][ $hook ] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['tcs_inventory_hooks'][ $hook ] = $callback; }
function is_multisite() { return $GLOBALS['tcs_inventory_multisite']; }
function wp_get_upload_dir() { return array( 'basedir' => WP_CONTENT_DIR . '/uploads', 'error' => false ); }
function get_theme_root() { return WP_CONTENT_DIR . '/themes'; }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function get_current_blog_id() { return $GLOBALS['tcs_inventory_site']; }
function get_current_user_id() { return $GLOBALS['tcs_inventory_user']; }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['tcs_inventory_allowed']; }
function check_ajax_referer( $action, $field ) { if ( ! $GLOBALS['tcs_inventory_nonce'] ) throw new RuntimeException( 'nonce' ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_unslash( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function get_option( $key, $default = false ) { return $GLOBALS['tcs_inventory_options'][ $key ] ?? $default; }
function add_option( $key, $value, $unused = '', $autoload = false ) {
    if ( isset( $GLOBALS['tcs_inventory_options'][ $key ] ) ) return false;
    $GLOBALS['tcs_inventory_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { unset( $GLOBALS['tcs_inventory_options'][ $key ] ); }
function get_transient( $key ) { return $GLOBALS['tcs_inventory_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['tcs_inventory_transients'][ $key ] = $value; return true; }
function size_format( $bytes, $decimals = 0 ) { return $bytes . ' B'; }
function number_format_i18n( $number ) { return (string) $number; }
class TCS_Inventory_Response extends RuntimeException {
    public $data;
    public $success;
    public $status;
    public function __construct( $success, $data, $status ) { $this->success = $success; $this->data = $data; $this->status = $status; }
}
function wp_send_json_success( $data ) { throw new TCS_Inventory_Response( true, $data, 200 ); }
function wp_send_json_error( $data, $status ) { throw new TCS_Inventory_Response( false, $data, $status ); }
function inventory_check( $ok, $description ) {
    if ( ! $ok ) throw new RuntimeException( 'FAIL: ' . $description );
    echo 'PASS: ' . $description . PHP_EOL;
}
function inventory_file( $path, $bytes ) { file_put_contents( $path, str_repeat( 'x', $bytes ) ); }
function inventory_remove( $path ) {
    foreach ( new FilesystemIterator( $path, FilesystemIterator::SKIP_DOTS ) as $entry ) {
        if ( $entry->isLink() || ! $entry->isDir() ) unlink( $entry->getPathname() );
        else inventory_remove( $entry->getPathname() );
    }
    rmdir( $path );
}
require dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-storage-inventory.php';
$class = 'TaxoCommerce_System_Check_Storage_Inventory';
function inventory_method( $name, ...$args ) {
    $method = new ReflectionMethod( 'TaxoCommerce_System_Check_Storage_Inventory', $name );
    $method->setAccessible( true );
    return $method->invoke( null, ...$args );
}
function inventory_request( $operation, $id = '', $sequence = 0 ) {
    $_POST = array( 'operation' => $operation, 'speed' => '1', 'id' => $id, 'sequence' => (string) $sequence );
    try { TaxoCommerce_System_Check_Storage_Inventory::ajax(); }
    catch ( TCS_Inventory_Response $response ) { return $response; }
    throw new RuntimeException( 'No AJAX response' );
}
function inventory_complete( $state ) {
    $batches = 0;
    while ( 'running' === $state['status'] && $batches++ < 1000 ) {
        $state = inventory_method( 'advance', $state, 1 );
    }
    inventory_check( $batches < 1000, 'Bounded cursor terminates' );
    return $state;
}
try {
    $class::boot();
    inventory_check( isset( $GLOBALS['tcs_inventory_hooks']['wp_ajax_' . $class::ACTION] ), 'Only authenticated manual handler registered' );
    inventory_file( WP_CONTENT_DIR . '/uploads/2026/12/original.jpg', 10 );
    inventory_file( WP_CONTENT_DIR . '/uploads/2026/12/original-150x150.jpg', 3 );
    inventory_file( WP_CONTENT_DIR . '/uploads/2026/12/document.pdf', 5 );
    for ( $i = 0; $i < 240; ++$i ) inventory_file( WP_CONTENT_DIR . '/uploads/2026/12/other-' . $i . '.txt', 2 );
    inventory_file( WP_PLUGIN_DIR . '/sample/file.php', 17 );
    inventory_file( WPMU_PLUGIN_DIR . '/must.php', 11 );
    inventory_file( WP_CONTENT_DIR . '/themes/example/style.css', 13 );
    inventory_file( WP_CONTENT_DIR . '/cache/cached.bin', 19 );
    inventory_file( WP_CONTENT_DIR . '/debug.log', 23 );
    inventory_file( $fixture . '/outside/secret.png', 1000 );
    symlink( $fixture . '/outside', WP_CONTENT_DIR . '/uploads/escape' );
    symlink( WP_CONTENT_DIR . '/uploads', WP_CONTENT_DIR . '/loop' );
    link( WP_CONTENT_DIR . '/uploads/2026/12/original.jpg', WP_CONTENT_DIR . '/uploads/2026/12/hard.jpg' );
    $state = inventory_method( 'begin', 1 );
    inventory_check( 0 === $state['visited'], 'Starting creates only a cursor, no walk' );
    inventory_check( null === inventory_method( 'summary', null )['media_size'] && null === inventory_method( 'summary', $state )['media_size'], 'Unmeasured Media never displays a fabricated zero' );
    $first = inventory_method( 'advance', $state, 1 );
    inventory_check( 'running' === $first['status'] && $first['visited'] <= 100 && $first['sequence'] === 1, 'Speed 1 is bounded and resumable' );
    $done = inventory_complete( $first );
    inventory_check( 'completed' === $done['status'] && 0 === $done['omitted'], 'Stable tree measured without coverage omissions' );
    $totals = $done['totals'];
    inventory_check( 508 === $totals['uploads']['bytes'] && 244 === $totals['uploads']['files'] && 3 === $totals['uploads']['images'] && 23 === $totals['uploads']['image_bytes'], 'All image bytes including thumbnails and hardlink paths; other files counted separately' );
    inventory_check( 3 === $totals['uploads']['directories'] && 1 === $totals['uploads']['links'] && 2 === $totals['uploads']['hardlinks'], 'Directory, symlink and hardlink counts' );
    inventory_check( 42 === $totals['content']['bytes'] && 2 === $totals['content']['files'] && 1 === $totals['content']['links'], 'Other wp-content excludes separate roots, counts log and cache' );
    inventory_check( 17 === $totals['plugins']['bytes'] && 11 === $totals['mu-plugins']['bytes'] && 13 === $totals['themes']['bytes'], 'Plugin/theme roots counted exactly once' );
    inventory_check( 508 === $done['groups']['uploads']['dir:2026']['bytes'] && 508 === $done['groups']['uploads']['dir:2026/12']['bytes'], 'Inclusive year/month folder totals' );
    $report = inventory_method( 'summary', $done );
    inventory_check( '23 B' === $report['media_size'], 'Visible Media size uses existing image bytes including thumbnails, not all uploads' );
    inventory_check( false === strpos( file_get_contents( dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-storage-inventory.php' ), 'id="tcs-storage-inventory-media-size" hidden' ), 'Media size is not hidden' );
    inventory_check( 591 === $report['total']['bytes'] && ! isset( $report['stack'], $report['root_hash'] ) && false === strpos( json_encode( $report ), $fixture ), 'Global logical bytes are not double counted; no private paths or cursor in JSON' );
    inventory_check( is_file( $fixture . '/outside/secret.png' ) && 10 === filesize( WP_CONTENT_DIR . '/uploads/2026/12/original.jpg' ) && is_link( WP_CONTENT_DIR . '/uploads/escape' ), 'Metadata-only scan did not change files or follow links' );
    $pending = inventory_method( 'begin', 1 );
    $pending = inventory_method( 'advance', $pending, 1 );
    $frame = end( $pending['stack'] );
    $roots = inventory_method( 'roots' );
    $changed = $roots[ $frame['root'] ] . ( '' === $frame['relative'] ? '' : '/' . $frame['relative'] );
    touch( $changed, time() + 10 );
    $partial = inventory_complete( $pending );
    inventory_check( 'partial' === $partial['status'] && $partial['omitted'] > 0, 'Directory changed across requests is reported partial, not recounted' );
    $GLOBALS['tcs_inventory_multisite'] = true;
    mkdir( WP_CONTENT_DIR . '/uploads/sites/2', 0700, true );
    inventory_file( WP_CONTENT_DIR . '/uploads/sites/2/other.jpg', 999 );
    $multi = inventory_complete( inventory_method( 'begin', 1 ) );
    inventory_check( array( 'uploads' ) === array_keys( $multi['totals'] ) && 508 === $multi['totals']['uploads']['bytes'], 'Multisite limits scan to current uploads, excluding sites subtree' );
    $GLOBALS['tcs_inventory_multisite'] = false;
    $started = inventory_request( 'start' );
    inventory_check( $started->success && 0 === $started->data['sequence'], 'Explicit start creates saved administrator cursor' );
    $id = $started->data['id'];
    $step = inventory_request( 'step', $id, 0 );
    $retry = inventory_request( 'step', $id, 0 );
    inventory_check( $step->success && 1 === $step->data['sequence'] && $retry->data === $step->data, 'Stale retry cannot advance the same cursor twice' );
    inventory_check( ! inventory_request( 'step', 'wrong-generation', 1 )->success, 'Stale generation rejected' );
    $GLOBALS['tcs_inventory_user'] = 8;
    inventory_check( ! inventory_request( 'step', $id, 1 )->success, 'Another administrator cannot read or advance this report' );
    $GLOBALS['tcs_inventory_user'] = 7;
    $GLOBALS['tcs_inventory_site'] = 2;
    inventory_check( ! inventory_request( 'step', $id, 1 )->success, 'Another site cannot read or advance this report' );
    $GLOBALS['tcs_inventory_site'] = 1;
    $rows = $class::process_rows( array() );
    inventory_check( 1 === count( $rows ) && $rows[0]['can_stop'], 'Active inventory appears in Processes' );
    $late = inventory_method( 'state' );
    $GLOBALS['tcs_inventory_options']['tcs_storage_inventory_request_lock'] = time() . ':active';
    inventory_check( $class::process_stop( false, $rows[0]['id'] ), 'Stop succeeds without stealing an active batch lock' );
    inventory_check( isset( $GLOBALS['tcs_inventory_options']['tcs_storage_inventory_request_lock'] ), 'Stop leaves active request lock intact' );
    unset( $GLOBALS['tcs_inventory_options']['tcs_storage_inventory_request_lock'] );
    // Simulate a delayed old worker overwriting its saved checkpoint.
    set_transient( inventory_method( 'key' ), $late, $class::TTL );
    $stopped = inventory_request( 'step', $id, 1 );
    inventory_check( $stopped->success && 'stopped' === $stopped->data['status'] && 1 === $stopped->data['sequence'], 'Late checkpoint cannot resurrect a stopped run' );
    $next = inventory_request( 'start' );
    inventory_check( $next->success && 'running' === $next->data['status'] && $id !== $next->data['id'], 'Explicit new scan has a new identity' );
    inventory_check( ! $class::process_stop( false, $rows[0]['id'] ), 'Stale stop cannot stop newer generation' );
    inventory_check( inventory_request( 'stop', $next->data['id'] )->success, 'Native stop endpoint persists a stop' );
    $GLOBALS['tcs_inventory_allowed'] = false;
    inventory_check( 403 === inventory_request( 'start' )->status, 'Permission required before scanning' );
    $GLOBALS['tcs_inventory_allowed'] = true;
    $GLOBALS['tcs_inventory_nonce'] = false;
    try {
        inventory_request( 'start' );
        throw new LogicException( 'Missing nonce accepted' );
    } catch ( RuntimeException $error ) {
        inventory_check( 'nonce' === $error->getMessage(), 'AJAX nonce required' );
    }
    $GLOBALS['tcs_inventory_nonce'] = true;
    inventory_check( empty( $GLOBALS['tcs_inventory_options'] ), 'Per-site batch lock released after every outcome' );
    echo "Storage folder inventory regression passed.\n";
} finally {
    inventory_remove( $fixture );
}
