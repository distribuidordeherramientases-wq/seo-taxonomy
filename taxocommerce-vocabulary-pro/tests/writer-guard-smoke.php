<?php
/**
 * Offline request/worker boundaries for the shared writer guard.
 * Actual cross-session database locking is checked on STAGING.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DB_NAME', 'tcvp_guard_fixture' );

$GLOBALS['tcvp_guard_nonce_valid'] = true;
$GLOBALS['tcvp_guard_nonce_checks'] = array();
$GLOBALS['tcvp_guard_options'] = array();
$GLOBALS['tcvp_guard_scheduled'] = array();
$GLOBALS['tcvp_guard_updates'] = 0;
$GLOBALS['tcvp_guard_audit_calls'] = array();

function tcvp_guard_assert( $ok, $message ) {
    if ( ! $ok ) {
        throw new RuntimeException( 'Writer guard: ' . $message );
    }
}
function check_admin_referer( $action ) {
    $GLOBALS['tcvp_guard_nonce_checks'][] = $action;
    if ( ! $GLOBALS['tcvp_guard_nonce_valid'] ) {
        throw new RuntimeException( 'invalid_nonce' );
    }
    return 1;
}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function esc_html__( $text, $domain ) { return $text; }
function wp_die( $message, $title = '', $args = array() ) {
    throw new RuntimeException( $message, isset( $args['response'] ) ? $args['response'] : 0 );
}
function current_user_can( $capability ) { return true; }
function has_filter( $hook ) { return true; }
function apply_filters( $hook, $value, $filters, $level ) {
    $GLOBALS['tcvp_guard_audit_calls'][] = array( $hook, $filters, $level );
    return true;
}
function get_option( $key, $default = false ) {
    return isset( $GLOBALS['tcvp_guard_options'][ $key ] ) ? $GLOBALS['tcvp_guard_options'][ $key ] : $default;
}
function add_option( $key, $value, $deprecated = '', $autoload = false ) {
    if ( isset( $GLOBALS['tcvp_guard_options'][ $key ] ) ) {
        return false;
    }
    $GLOBALS['tcvp_guard_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { unset( $GLOBALS['tcvp_guard_options'][ $key ] ); }
function update_option( $key, $value, $autoload = false ) {
    ++$GLOBALS['tcvp_guard_updates'];
    $GLOBALS['tcvp_guard_options'][ $key ] = $value;
}
function wp_generate_uuid4() { return 'guard-fixture-token'; }
function wp_next_scheduled( $hook ) { return false; }
function wp_schedule_single_event( $when, $hook, $args = array(), $wp_error = false ) {
    $GLOBALS['tcvp_guard_scheduled'][] = array( 'when' => $when, 'hook' => $hook );
    return true;
}
function is_wp_error( $value ) { return false; }

final class TCVP_Guard_DB {
    public $prefix = 'wp_fixture_';
    public $last_error = '';
    public $result = 0;
    public $query_error = '';
    public $queries = array();

    public function prepare( $query, $name ) {
        return array( 'query' => $query, 'name' => $name );
    }

    public function get_var( $query ) {
        $this->queries[] = $query;
        $this->last_error = $this->query_error;
        return $this->result;
    }
}

final class TCV_Local_Enrichment {
    public static $filter_calls = 0;
    public static $process_calls = 0;
    public static $saved_jobs = 0;

    public static function scope_filters( $scope, $search, $category, $rows ) {
        ++self::$filter_calls;
        return array( 'mode' => $scope, 'search' => $search, 'category' => $category, 'rows' => $rows );
    }
    public static function process( $product_id, $job ) {
        ++self::$process_calls;
        throw new RuntimeException( 'A blocked writer reached the product processor.' );
    }
    public static function save_job( $job ) { ++self::$saved_jobs; }
}

$wpdb = new TCVP_Guard_DB();
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-classifier-batch.php';

// Every caller of the input helper must pass the same nonce as the main form.
$read_filters = new ReflectionMethod( 'TCV_Classifier_Batch', 'requested_local_filters' );
$read_filters->setAccessible( true );
$_POST = array( 'local_scope' => 'full', 'local_search' => '  <b>taladro</b>  ', 'local_category' => '12', 'local_rows' => '5' );
$GLOBALS['tcvp_guard_nonce_valid'] = false;
$rejected = false;
try {
    $read_filters->invoke( null );
} catch ( RuntimeException $error ) {
    $rejected = 'invalid_nonce' === $error->getMessage();
}
tcvp_guard_assert( $rejected && 0 === TCV_Local_Enrichment::$filter_calls, 'an invalid nonce stops before filters reach either operation' );
tcvp_guard_assert( array( 'tcv_classifier_job' ) === $GLOBALS['tcvp_guard_nonce_checks'], 'the helper verifies the existing product form nonce' );
$GLOBALS['tcvp_guard_nonce_valid'] = true;
$filters = $read_filters->invoke( null );
tcvp_guard_assert( array( 'mode' => 'full', 'search' => 'taladro', 'category' => 12, 'rows' => 5 ) === $filters, 'a valid form preserves sanitized scope selection' );

// Busy/unsupported/error results must fail closed for manual writers.
foreach ( array( array( 0, '' ), array( null, '' ), array( '1', 'database error' ) ) as $fixture ) {
    $wpdb->result = $fixture[0];
    $wpdb->query_error = $fixture[1];
    tcvp_guard_assert( false === TCV_Classifier_Batch::acquire_write_guard(), 'a guard is not granted on contention or a database error' );
    $rejected = false;
    try {
        TCV_Classifier_Batch::require_write_guard();
    } catch ( RuntimeException $error ) {
        $rejected = 409 === $error->getCode();
    }
    tcvp_guard_assert( $rejected, 'manual writes stop with HTTP 409 when a guard is unavailable' );
}

// A blocked scheduled writer retries later without changing its job or cursor.
foreach ( array( array( 0, '' ), array( null, 'database error' ) ) as $fixture ) {
    $wpdb->result = $fixture[0];
    $wpdb->query_error = $fixture[1];
    $job = array(
        'id' => 'fixture-run', 'status' => 'running', 'workflow' => 'audit_improve',
        'local_actions' => array( 'labels' ), 'cursor' => 7, 'processed' => 2,
        'level' => 1, 'ids' => array( 8 ), 'total' => 3,
    );
    $GLOBALS['tcvp_guard_options'] = array( TCV_Classifier_Batch::OPTION => $job );
    $GLOBALS['tcvp_guard_scheduled'] = array();
    $before = time();
    TCV_Classifier_Batch::step();
    tcvp_guard_assert( $job === get_option( TCV_Classifier_Batch::OPTION ), 'contention preserves the complete saved job and cursor' );
    tcvp_guard_assert( false === get_option( TCV_Classifier_Batch::LOCK ), 'contention releases the batch option lock' );
    tcvp_guard_assert( 0 === TCV_Local_Enrichment::$process_calls && 0 === $GLOBALS['tcvp_guard_updates'] && 0 === TCV_Local_Enrichment::$saved_jobs, 'contention does not enter product processing or save misleading progress' );
    tcvp_guard_assert( 1 === count( $GLOBALS['tcvp_guard_scheduled'] ), 'contention schedules one bounded retry' );
    $retry = $GLOBALS['tcvp_guard_scheduled'][0];
    tcvp_guard_assert( TCV_Classifier_Batch::HOOK === $retry['hook'] && $retry['when'] >= $before + 30 && $retry['when'] <= time() + 30, 'retry leaves a thirty-second interval' );
}

// The native read-only auditor remains independent of writer contention.
$query_count = count( $wpdb->queries );
tcvp_guard_assert( TCV_Classifier_Batch::start_audit_only( $filters, 2 ), 'read-only audit remains available' );
tcvp_guard_assert( $query_count === count( $wpdb->queries ), 'starting a read-only audit does not acquire a writer lock' );
tcvp_guard_assert( array( array( 'taxocommerce_auditor_start_product_audit', $filters, 2 ) ) === $GLOBALS['tcvp_guard_audit_calls'], 'audit receives the selected filters and CPU level' );

// A granted guard uses a database/site-specific name and can be released.
$wpdb->result = '1';
$wpdb->query_error = '';
$name = TCV_Classifier_Batch::acquire_write_guard();
tcvp_guard_assert( 'tcvp:' . md5( DB_NAME . ':' . $wpdb->prefix ) === $name, 'guard name isolates the database and site' );
TCV_Classifier_Batch::release_write_guard( $name );
$release = end( $wpdb->queries );
tcvp_guard_assert( 'SELECT RELEASE_LOCK(%s)' === $release['query'] && $name === $release['name'], 'explicit release uses the acquired guard' );

echo "Vocabulary Pro writer guard boundaries: PASS\n";
