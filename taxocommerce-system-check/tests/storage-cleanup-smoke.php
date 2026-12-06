<?php
/** Isolated filesystem fixtures. Never use a live WordPress directory. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', '/' );
define( 'DAY_IN_SECONDS', 86400 );
$fixture = sys_get_temp_dir() . '/tcs-storage-fixture-' . bin2hex( random_bytes( 8 ) );
mkdir( $fixture . '/content/uploads', 0700, true );
define( 'WP_CONTENT_DIR', $fixture . '/content' );
$GLOBALS['tcs_options'] = array();
$GLOBALS['tcs_transients'] = array();
$GLOBALS['tcs_hooks'] = array();
$GLOBALS['tcs_allowed'] = true;
$GLOBALS['tcs_multisite'] = false;
function current_user_can( $cap ) { return $GLOBALS['tcs_allowed'] && 'manage_options' === $cap; }
function wp_die( $message ) { throw new RuntimeException( $message ); }
function __( $message, $domain = '' ) { return $message; }
function esc_html__( $message, $domain = '' ) { return $message; }
function add_action( $hook, $callback ) { $GLOBALS['tcs_hooks'][ $hook ] = $callback; }
function is_multisite() { return $GLOBALS['tcs_multisite']; }
function wp_get_upload_dir() { return array( 'basedir' => WP_CONTENT_DIR . '/uploads', 'error' => false ); }
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function get_option( $key, $default = false ) { return $GLOBALS['tcs_options'][ $key ] ?? $default; }
function get_transient( $key ) { return $GLOBALS['tcs_transients'][ $key ] ?? false; }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return 2; }
function wp_generate_uuid4() { return bin2hex( random_bytes( 16 ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function check_admin_referer( $action ) { if ( empty( $GLOBALS['tcs_nonce'] ) ) { throw new RuntimeException( 'Invalid nonce' ); } }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_unslash( $value ) { return $value; }
function add_filter( $hook, $callback, $priority ) { $GLOBALS['tcs_delete_filter'] = $callback; }
function remove_filter( $hook, $callback, $priority ) { unset( $GLOBALS['tcs_delete_filter'] ); }
function wp_delete_file_from_directory( $file, $root ) {
    if ( 0 !== strpos( realpath( $file ), realpath( $root ) . '/' ) ) { throw new RuntimeException( 'Outside fixture root' ); }
    $target = $GLOBALS['tcs_redirect_delete'] ?? $file;
    if ( isset( $GLOBALS['tcs_delete_filter'] ) ) { $target = $GLOBALS['tcs_delete_filter']( $target ); }
    if ( $target ) { unlink( $target ); }
    // Simulate older supported WordPress: no useful return value.
}
function storage_expect( $condition, $message ) {
    if ( ! $condition ) { throw new RuntimeException( 'FAIL: ' . $message ); }
    echo 'PASS: ' . $message . "\n";
}
function fixture_file( $relative, $data = 'fixture', $old = true ) {
    $file = WP_CONTENT_DIR . '/' . $relative;
    if ( ! is_dir( dirname( $file ) ) ) { mkdir( dirname( $file ), 0700, true ); }
    file_put_contents( $file, $data );
    if ( $old ) { touch( $file, time() - 40 * DAY_IN_SECONDS ); }
    return $file;
}
function cleanup_fixture( $dir ) {
    foreach ( new FilesystemIterator( $dir, FilesystemIterator::SKIP_DOTS ) as $entry ) {
        if ( $entry->isLink() || ! $entry->isDir() ) { unlink( $entry->getPathname() ); }
        else { cleanup_fixture( $entry->getPathname() ); }
    }
    rmdir( $dir );
}
require dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-storage.php';
try {
    TaxoCommerce_System_Check_Storage::boot();
    storage_expect( isset( $GLOBALS['tcs_hooks']['admin_post_' . TaxoCommerce_System_Check_Storage::SCAN_ACTION], $GLOBALS['tcs_hooks']['admin_post_' . TaxoCommerce_System_Check_Storage::DELETE_ACTION] ), 'Both protected handlers registered' );
    $orphan = fixture_file( 'uploads/taxocommerce-auditor/products-20261001-000000-aaaaaaaa.jsonl' );
    $active = fixture_file( 'uploads/taxocommerce-auditor/products-20261001-000000-bbbbbbbb.jsonl' );
    $later = fixture_file( 'uploads/taxocommerce-auditor/products-20261001-000000-cccccccc.jsonl' );
    $paused = fixture_file( 'uploads/taxocommerce-auditor/pages-20261001-000000-dddddddd.jsonl' );
    $GLOBALS['tcs_options']['taxocommerce_auditor_report_products'] = array( 'full_findings_file' => basename( $active ) );
    $GLOBALS['tcs_options']['taxocommerce_auditor_state_pages'] = array( 'status' => 'paused', 'run_file' => basename( $paused ) );
    $done = fixture_file( 'uploads/taxocommerce-import-export/queue/imported/import.csv.log.json' );
    $original = fixture_file( 'uploads/taxocommerce-import-export/queue/imported/import.csv' );
    $failed = fixture_file( 'uploads/taxocommerce-import-export/queue/failed/fail.csv.log.json' );
    $failed_csv = fixture_file( 'uploads/taxocommerce-import-export/queue/failed/fail.csv' );
    $orphan_log = fixture_file( 'uploads/taxocommerce-import-export/queue/failed/orphan.csv.log.json' );
    $pending = fixture_file( 'uploads/taxocommerce-import-export/queue/processing/current.csv.log.json' );
    $feed = fixture_file( 'uploads/taxocommerce-distribution/catalog.json' );
    $learning = fixture_file( 'uploads/taxocommerce-dependiente-private/learning.log' );
    $unknown = fixture_file( 'uploads/taxocommerce-unknown/report.json' );
    $active_log = fixture_file( 'debug.log' );
    $rotated = fixture_file( 'debug.log.1' );
    $changed = fixture_file( 'debug.log.2' );
    $recent = fixture_file( 'debug.log.3', 'fresh', false );
    $link_target = fixture_file( 'uploads/taxocommerce-unknown/target.json' );
    symlink( $link_target, WP_CONTENT_DIR . '/debug.log.4' );
    $swap = fixture_file( 'debug.log.5' );
    $hard = WP_CONTENT_DIR . '/debug.log.6';
    link( $link_target, $hard );
    $report = TaxoCommerce_System_Check_Storage::scan();
    $candidates = array_column( $report['candidates'], 'relative' );
    storage_expect( count( $candidates ) === 7 && ! $report['partial'], 'Only exact old orphan reports, completed diagnostics and rotated logs are proposed' );
    storage_expect( file_exists( $orphan ) && file_exists( $rotated ) && $report['candidate_bytes'] > 0, 'Analysis is read-only and measures recoverable bytes' );
    storage_expect( ! in_array( 'taxocommerce-auditor/' . basename( $active ), $candidates, true ) && ! in_array( 'debug.log.6', $candidates, true ), 'Referenced report and hardlinked file are protected' );
    $GLOBALS['tcs_options']['taxocommerce_auditor_state_products'] = array( 'status' => 'paused', 'run_file' => basename( $later ) );
    // Protect the newly referenced report but permit unrelated orphan cleanup
    // after the scope is completed.
    $GLOBALS['tcs_options']['taxocommerce_auditor_state_products']['status'] = 'completed';
    file_put_contents( $changed, 'changed after scan' );
    unlink( $swap );
    symlink( $link_target, $swap );
    $apply = new ReflectionMethod( 'TaxoCommerce_System_Check_Storage', 'apply_manifest' );
    $apply->setAccessible( true );
    $result = $apply->invoke( null, $report );
    storage_expect( 4 === $result['deleted'] && 3 === $result['skipped'] && 0 === $result['errors'], 'Only reviewed unchanged files deleted; new reference, replacement and modification skipped' );
    storage_expect( ! file_exists( $orphan ) && ! file_exists( $done ) && ! file_exists( $orphan_log ) && ! file_exists( $rotated ), 'Old disposable JSON, JSONL and rotated log actually removed' );
    foreach ( array( $active, $later, $paused, $original, $failed, $failed_csv, $pending, $feed, $learning, $unknown, $active_log, $changed, $recent, $link_target, $hard ) as $protected ) {
        storage_expect( file_exists( $protected ), 'Preserved ' . basename( $protected ) );
    }
    storage_expect( is_link( $swap ) && is_link( WP_CONTENT_DIR . '/debug.log.4' ), 'Symbolic links never deleted or followed' );
    $another = fixture_file( 'debug.log.7' );
    $expired = TaxoCommerce_System_Check_Storage::scan();
    $expired['created'] = time() - 1801;
    storage_expect( 0 === $apply->invoke( null, $expired )['deleted'] && file_exists( $another ), 'Expired plan cannot delete files' );
    $veto = TaxoCommerce_System_Check_Storage::scan();
    $GLOBALS['tcs_redirect_delete'] = $active;
    $veto_result = $apply->invoke( null, $veto );
    storage_expect( 0 === $veto_result['deleted'] && $veto_result['errors'] > 0 && file_exists( $active ) && file_exists( $another ), 'Native delete filter cannot redirect cleanup to an unreviewed file' );
    unset( $GLOBALS['tcs_redirect_delete'] );
    $GLOBALS['tcs_options']['taxocommerce_auditor_history_faqs'] = 'malformed';
    $unknown_contract = fixture_file( 'uploads/taxocommerce-auditor/posts-20261001-000000-eeeeeeee.jsonl' );
    storage_expect( ! in_array( 'taxocommerce-auditor/' . basename( $unknown_contract ), array_column( TaxoCommerce_System_Check_Storage::scan()['candidates'], 'relative' ), true ), 'Unknown Auditor state schema fails closed' );
    unset( $GLOBALS['tcs_options']['taxocommerce_auditor_history_faqs'] );
    $GLOBALS['tcs_multisite'] = true;
    storage_expect( empty( TaxoCommerce_System_Check_Storage::scan()['candidates'] ), 'Multisite inventory cannot propose shared-file deletion' );
    $GLOBALS['tcs_multisite'] = false;
    $GLOBALS['tcs_allowed'] = false;
    try {
        TaxoCommerce_System_Check_Storage::scan();
        throw new LogicException( 'Non-admin scan allowed' );
    } catch ( RuntimeException $error ) {
        storage_expect( 'Acceso no autorizado.' === $error->getMessage(), 'Non-admin access denied' );
    }
    $GLOBALS['tcs_allowed'] = true;
    try {
        TaxoCommerce_System_Check_Storage::handle_delete();
        throw new LogicException( 'Missing nonce accepted' );
    } catch ( RuntimeException $error ) {
        storage_expect( 'Invalid nonce' === $error->getMessage(), 'Delete handler requires nonce' );
    }
    $GLOBALS['tcs_nonce'] = true;
    try {
        TaxoCommerce_System_Check_Storage::handle_delete();
        throw new LogicException( 'Missing confirmation accepted' );
    } catch ( RuntimeException $error ) {
        storage_expect( 'Review a current storage analysis and confirm deletion first.' === $error->getMessage(), 'Delete handler requires explicit current confirmation' );
    }
    echo "Storage cleanup filesystem regression passed.\n";
} finally {
    cleanup_fixture( $fixture );
}
