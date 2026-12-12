<?php
/** Offline integration fixture: reuse the shared Cron worker and preserve review pages. */
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', __DIR__ . '/' );
define( 'DB_NAME', 'tcvp_classifier_fixture' );
class WP_Error {
    private $message;
    public function __construct( $code, $message ) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $v, $domain = '' ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_option( $k, $d = false ) { return $GLOBALS['fixture_options'][$k] ?? $d; }
function update_option( $k, $v, $autoload = false ) {
    if ( get_option( $k ) === $v ) { return false; }
    $GLOBALS['fixture_options'][$k] = $v; return true;
}
function add_option( $k, $v, $deprecated = '', $autoload = false ) {
    if ( array_key_exists( $k, $GLOBALS['fixture_options'] ) ) { return false; }
    $GLOBALS['fixture_options'][$k] = $v; return true;
}
function delete_option( $k ) { unset( $GLOBALS['fixture_options'][$k] ); }
function wp_generate_uuid4() { return 'token-' . ++$GLOBALS['fixture_uuid']; }
function wp_next_scheduled( $hook ) { return $GLOBALS['fixture_event'] ?: false; }
function wp_schedule_single_event( $when, $hook, $args = array(), $error = false ) { $GLOBALS['fixture_event'] = $when; return true; }
function wp_clear_scheduled_hook( $hook ) { $GLOBALS['fixture_event'] = 0; }
function current_time( $type, $gmt = false ) { return '2026-12-12 18:00:00'; }
function has_filter( $hook ) { return false; }
function get_post_status( $id ) { return 9 === $id ? 'draft' : 'publish'; }
function get_post_type( $id ) { return 'product'; }
class TCV_Schema {
    public static function tables() { return array( 'enrichment_log' => 'wp_log' ); }
}
class TCV_Pro_Product_Queue {
    public static function select_ids( $filters ) {
        $GLOBALS['fixture_selection'] = $filters;
        return range( 1, 520 );
    }
}
class TCV_Classifier {
    const VERSION = 'fixture';
    public static function sanitize_filters( $raw ) {
        return array( 'search' => $raw['search'] ?? '', 'category_id' => $raw['category_id'] ?? 0,
            'coverage' => $raw['coverage'] ?? 'missing_any', 'priority' => $raw['priority'] ?? 'all', 'rows' => 25 );
    }
    public static function product_matches_filters( $id, $filters ) {
        return 'all' === $filters['coverage'] || 0 !== $id % 3;
    }
    public static function source_fingerprint( $id ) { return hash( 'sha256', (string) $id ); }
    public static function analyze_product( $id ) {
        $GLOBALS['fixture_calls'][] = $id;
        return array( 'product_id' => $id,
            'labels' => array( array( 'group' => 'tipo', 'label' => 'Batería' ) ),
            'attributes' => array( array( 'attribute_id' => 12, 'attribute' => 'Tensión', 'value' => 18 ) ),
        );
    }
}
class Fixture_DB {
    public $posts = 'wp_posts';
    public $prefix = 'wp_';
    public $last_error = '';
    public $records = array();
    public $fail_insert = false;
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_var( $q ) {
        list( $sql, $args ) = $q;
        if ( false !== strpos( $sql, 'GET_LOCK' ) || false !== strpos( $sql, 'RELEASE_LOCK' ) ) { return '1'; }
        return $this->records[$args[1]][$args[2]] ?? null;
    }
    public function get_col( $q ) {
        list( $sql, $args ) = $q;
        if ( false !== strpos( $sql, 'SELECT ID' ) ) {
            if ( $args[3] >= $args[4] ) { return array(); }
            return array_slice( range( $args[3] + 1, $args[4] ), 0, $args[5] );
        }
        if ( false !== strpos( $sql, 'SELECT payload' ) ) {
            return array_slice( array_values( $this->records[$args[1]] ?? array() ), $args[3], $args[2] );
        }
        throw new RuntimeException( 'Unexpected SQL' );
    }
    public function insert( $table, $data, $formats ) {
        if ( $this->fail_insert || isset( $this->records[$data['run_id']][$data['product_id']] ) ) { return false; }
        $this->records[$data['run_id']][$data['product_id']] = $data['payload'];
        return 1;
    }
}
$GLOBALS['fixture_options'] = array();
$GLOBALS['fixture_uuid'] = $GLOBALS['fixture_event'] = 0;
$GLOBALS['fixture_calls'] = array();
$GLOBALS['wpdb'] = new Fixture_DB();
require dirname( __DIR__ ) . '/includes/class-tcv-pro-classifier-run.php';
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-classifier-batch.php';
function verify( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL ); exit( 1 ); }
    echo 'PASS: ' . $label . PHP_EOL;
}
function job( $id, $filters ) {
    return TCV_Pro_Classifier_Run::prepare( array(
        'id' => $id, 'status' => 'running', 'level' => 5, 'cursor' => 0, 'max_id' => 520, 'total' => 520,
        'processed' => 0, 'proposed' => 0, 'applied' => 0, 'failures' => 0,
        'started_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ),
    ), $filters );
}
function run_step() {
    $job = TCV_Classifier_Batch::status();
    $job['next_eligible_at'] = 0;
    update_option( TCV_Classifier_Batch::OPTION, $job, false );
    TCV_Classifier_Batch::step();
    return TCV_Classifier_Batch::status();
}
function finish() {
    for ( $i = 0; $i < 550; ++$i ) {
        $job = run_step();
        if ( 'running' !== $job['status'] ) { return $job; }
    }
    throw new RuntimeException( 'Worker did not terminate' );
}
$full = TCV_Pro_Classifier_Run::settings( array( 'mode'=>'full','search'=>'ignored','category_id'=>99,'coverage'=>'without_type','priority'=>'p1','review_size'=>100 ) );
verify( '' === $full['search'] && 0 === $full['category_id'] && 'all' === $full['coverage'] && 'all' === $full['priority'] && ! isset( $full['rows'] ), 'full scope includes semantically complete products and has no row limit' );
$full_job = job( 'full', $full );
update_option( TCV_Classifier_Batch::OPTION, $full_job, false );
$first = run_step();
verify( 0 < $first['processed'] && $first['processed'] <= 35 && $first['label_proposals'] === $first['attribute_proposals'] && $first['applied'] === 0, 'shared worker proposes both types within workload limit, never applies assignments' );
$paused = $first;
$paused['status'] = 'paused';
update_option( TCV_Classifier_Batch::OPTION, $paused, false );
TCV_Classifier_Batch::step();
verify( $paused === TCV_Classifier_Batch::status(), 'paused job does not advance' );
$paused['status'] = 'running';
update_option( TCV_Classifier_Batch::OPTION, $paused, false );
$done = finish();
verify( 'completed' === $done['status'] && 520 === $done['processed'] && 519 === $done['classified'] && 1 === $done['products_excluded'], 'full traversal extends past old 500-candidate cap' );
verify( count( array_unique( $GLOBALS['fixture_calls'] ) ) === count( $GLOBALS['fixture_calls'] ) && 519 === count( $GLOBALS['fixture_calls'] ), 'every eligible product analyzed once' );
verify( 519 === $done['label_proposals'] && 519 === $done['attribute_proposals'] && 0 === $done['applied'], 'classification totals separate attributes and semantic labels' );
$page1 = TCV_Pro_Classifier_Run::review_report( $done, 1 );
$page6 = TCV_Pro_Classifier_Run::review_report( $done, 6 );
verify( 100 === $page1['processed'] && 19 === $page6['processed'] && 6 === $page6['review_pages'] && 520 === $page6['results'][18]['product_id'], 'all previous review pages remain available and bounded for approval' );
verify( is_wp_error( TCV_Pro_Classifier_Run::review_report( $done, 7 ) ), 'invalid review page rejected' );
$calls = count( $GLOBALS['fixture_calls'] );
$retry = TCV_Pro_Classifier_Run::process( 1, $done );
verify( 1 === $retry['result']['product_id'] && $calls === count( $GLOBALS['fixture_calls'] ), 'durable result prevents repeated extraction on worker retry' );
$filtered = TCV_Pro_Classifier_Run::settings( array( 'mode'=>'filtered','search'=>'Bateria','category_id'=>5,'coverage'=>'missing_any','review_size'=>25 ) );
$filter_job = job( 'filtered', $filtered );
verify( 'Bateria' === $GLOBALS['fixture_selection']['search'] && 5 === $GLOBALS['fixture_selection']['category_id'] && 520 === $filter_job['total'], 'filtered scope freezes all matching IDs, not 500' );
update_option( TCV_Classifier_Batch::OPTION, $filter_job, false );
$filtered_done = finish();
verify( 'completed' === $filtered_done['status'] && 520 === $filtered_done['processed'] && 347 === $filtered_done['classified'] && 173 === $filtered_done['products_excluded'], 'coverage is evaluated across the entire filtered selection' );
verify( 2 === count( TCV_Pro_Classifier_Run::history() ) && 25 === TCV_Pro_Classifier_Run::review_report( $filtered_done, 1 )['processed'], 'review history is independent of page size and current job' );
$slow = array( 'last_block' => array( 'processed'=>10,'seconds'=>12,'php_cpu_seconds'=>11,'budget'=>array('max_rows'=>35) ) );
$fast = array( 'last_block' => array( 'processed'=>10,'seconds'=>1,'php_cpu_seconds'=>0.5,'budget'=>array('max_rows'=>35) ) );
verify( 8 === TCV_Pro_Classifier_Run::effective_rows( $slow, array('rows'=>35,'seconds'=>12) ) && 20 === TCV_Pro_Classifier_Run::effective_rows( $fast, array('rows'=>35,'seconds'=>12) ), 'next block adapts to measured time and CPU' );
verify( 5 === TCV_Pro_Classifier_Run::effective_rows( $slow, array('rows'=>5,'seconds'=>3) ), 'changed speed applies immediately' );
$GLOBALS['wpdb']->fail_insert = true;
verify( is_wp_error( TCV_Pro_Classifier_Run::process( 1, job( 'storage-failure', $full ) ) ), 'failed durable report write fails closed' );
echo "Adaptive classifier worker and review pages: PASS\n";
