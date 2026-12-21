<?php
/** Offline integration fixture: reuse the shared Cron worker and preserve review pages. */
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', __DIR__ . '/' );
define( 'DB_NAME', 'tcvp_classifier_fixture' );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
    private $message;
    private $code;
    public function __construct( $code, $message ) { $this->message = $message; $this->code = $code; }
    public function get_error_message() { return $this->message; }
    public function get_error_code() { return $this->code; }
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
function wp_schedule_single_event( $when, $hook, $args = array(), $error = false ) {
    ++$GLOBALS['fixture_schedule_calls'];
    if ( 'could_not_set' === $GLOBALS['fixture_schedule_error'] ) {
        return new WP_Error( 'could_not_set', 'Cannot save cron events' );
    }
    $GLOBALS['fixture_event'] = $when;
    if ( 'duplicate_event' === $GLOBALS['fixture_schedule_error'] ) {
        return new WP_Error( 'duplicate_event', 'Concurrent scheduling' );
    }
    return true;
}
function wp_clear_scheduled_hook( $hook ) { $GLOBALS['fixture_event'] = 0; }
function current_time( $type, $gmt = false ) { return '2026-12-12 18:00:00'; }
function has_filter( $hook ) { return false; }
function get_current_user_id() { return $GLOBALS['fixture_user'] ?? 42; }
function wp_set_current_user( $id ) { $GLOBALS['fixture_user'] = $id; }
function current_user_can( $cap ) { return 42 === get_current_user_id() && empty( $GLOBALS['fixture_revoke'] ); }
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
class TCV_Classifier_Bulk {
    public static function expected( $item ) {
        // Product 1 has one candidate excluded by the fixture's eligibility rules.
        return 1 === $item['product_id'] ? $item['labels'] : array_merge( $item['labels'], $item['attributes'] );
    }
    public static function proposal_decisions( $item ) {
        return array( array( 'eligible' => true, 'reason' => 'selected_by_approval_policy' ),
            array( 'eligible' => 1 !== $item['product_id'], 'reason' => 1 === $item['product_id'] ? 'fixture_excluded' : 'selected_by_approval_policy' ) );
    }
    public static function apply_product( $item ) {
        $id = $item['product_id'];
        $eligible = count( self::expected( $item ) );
        if ( isset( $GLOBALS['fixture_applied'][$id] ) ) {
            return array( 'applied' => 0, 'skipped' => $eligible, 'failed' => 0 );
        }
        if ( $id === $GLOBALS['fixture_approval_failure'] ) {
            return array( 'applied' => 0, 'skipped' => 0, 'failed' => $eligible );
        }
        $GLOBALS['fixture_applied'][$id] = true;
        return array( 'applied' => $eligible, 'skipped' => 0, 'failed' => 0 );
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
    public function get_results( $q, $format ) {
        list( $sql, $args ) = $q;
        $out = array();
        foreach ( $this->records[$args[1]] ?? array() as $id => $payload ) {
            if ( $id > $args[2] ) {
                $out[] = array( 'id' => $id, 'payload' => $payload );
            }
        }
        return array_slice( $out, 0, $args[3] );
    }
    public function insert( $table, $data, $formats ) {
        if ( $this->fail_insert || isset( $this->records[$data['run_id']][$data['product_id']] ) ) { return false; }
        $this->records[$data['run_id']][$data['product_id']] = $data['payload'];
        return 1;
    }
}
$GLOBALS['fixture_options'] = array();
$GLOBALS['fixture_uuid'] = $GLOBALS['fixture_event'] = 0;
$GLOBALS['fixture_schedule_calls'] = $GLOBALS['fixture_approval_failure'] = 0;
$GLOBALS['fixture_schedule_error'] = '';
$GLOBALS['fixture_applied'] = array();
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
$stored = $GLOBALS['wpdb']->records;
ob_start();
TCV_Pro_Classifier_Run::stream_export( array( 'run_id' => $done['id'] ), 519 );
$export = json_decode( ob_get_clean(), true );
verify( true === $export['export_complete'] && 519 === count( $export['results'] ) && 1037 === $export['summary']['eligible'] && 1 === $export['summary']['excluded'], 'export all historical rows across bounded pages with eligibility totals' );
verify( 520 === $export['results'][518]['result']['product_id'] && $stored === $GLOBALS['wpdb']->records, 'export does not modify stored classification or include another run' );
ob_start();
TCV_Pro_Classifier_Run::stream_export( array( 'run_id' => $done['id'] ), 520 );
$partial = json_decode( ob_get_clean(), true );
verify( false === $partial['export_complete'] && 519 === count( $partial['results'] ), 'incomplete storage explicitly marked in export' );
$slow = array( 'last_block' => array( 'processed'=>10,'seconds'=>12,'php_cpu_seconds'=>11,'budget'=>array('max_rows'=>35) ) );
$fast = array( 'last_block' => array( 'processed'=>10,'seconds'=>1,'php_cpu_seconds'=>0.5,'budget'=>array('max_rows'=>35) ) );
verify( 8 === TCV_Pro_Classifier_Run::effective_rows( $slow, array('rows'=>35,'seconds'=>12) ) && 20 === TCV_Pro_Classifier_Run::effective_rows( $fast, array('rows'=>35,'seconds'=>12) ), 'next block adapts to measured time and CPU' );
verify( 2 === TCV_Pro_Classifier_Run::effective_rows( $slow, array('rows'=>5,'seconds'=>3) ), 'changed speed and measured duration apply immediately' );
verify( 200 === TCV_Pro_Classifier_Run::budget(5)['rows'] && 35 === TCV_Classifier_Batch::budget(5)['rows'], 'larger adaptive ceiling only for classifier; Auditor unchanged' );
$old_batch = array( 'last_block' => array( 'processed'=>35,'seconds'=>1.86,'php_cpu_seconds'=>1.46,'budget'=>array('max_rows'=>35) ) );
verify( 70 === TCV_Pro_Classifier_Run::effective_rows( $old_batch, TCV_Pro_Classifier_Run::budget(5) ), 'existing interrupted run ramps up gradually' );

$approval = TCV_Pro_Classifier_Run::approve_batch( $done, 519 );
verify( ! is_wp_error( $approval ) && 50 === $approval['processed'] && 99 === $approval['applied'] && 1 === $approval['excluded'], 'single action begins bounded approval for entire historical run' );
verify( $approval === TCV_Pro_Classifier_Run::approval_state( $done['id'] ), 'approval cursor saved on server' );
verify( is_wp_error( TCV_Pro_Classifier_Run::approve_batch( $done, 518 ) ), 'changed report size rejected' );
$GLOBALS['fixture_approval_failure'] = 200;
for ( $i = 0; $i < 20 && $approval['processed'] < 519; ++$i ) {
    $approval = TCV_Pro_Classifier_Run::approve_batch( $done, 519 );
}
verify( 519 === $approval['processed'] && 1035 === $approval['applied'] && 2 === $approval['failed'] && 1 === $approval['excluded'], 'all 519 report rows approved without loading pages, failures visible' );
$GLOBALS['fixture_approval_failure'] = 0;
$approval = TCV_Pro_Classifier_Run::approve_batch( $done, 519, true );
for ( $i = 0; $i < 20 && $approval['processed'] < 519; ++$i ) {
    $approval = TCV_Pro_Classifier_Run::approve_batch( $done, 519 );
}
verify( 519 === $approval['processed'] && 2 === $approval['applied'] && 1035 === $approval['skipped'] && 0 === $approval['failed'] && 1 === $approval['excluded'], 'explicit retry skips already applied proposals and applies prior failure' );
verify( 519 === count( $GLOBALS['fixture_applied'] ) && 0 === TCV_Pro_Classifier_Run::approval_state( $filtered_done['id'] )['processed'], 'approval isolated to selected run' );

$cron_job = job( 'cron-retry', $full );
update_option( TCV_Classifier_Batch::OPTION, $cron_job, false );
$GLOBALS['fixture_event'] = 0;
$GLOBALS['fixture_schedule_error'] = 'could_not_set';
$interrupted = run_step();
verify( 'running' === $interrupted['status'] && $interrupted['processed'] > 0 && $interrupted['cron_retry_at'] > time() && 0 === $interrupted['failures'], 'transient cron error preserves cursor and running state' );
verify( is_wp_error( TCV_Pro_Classifier_Run::approve_batch( $done, 519 ) ), 'approval blocked while scan active' );
$schedule_calls = $GLOBALS['fixture_schedule_calls'];
TCV_Classifier_Batch::watchdog();
verify( $schedule_calls === $GLOBALS['fixture_schedule_calls'], 'watchdog throttles transient scheduling retries' );
$interrupted['cron_retry_at'] = time() - 1;
update_option( TCV_Classifier_Batch::OPTION, $interrupted, false );
$GLOBALS['fixture_schedule_error'] = '';
TCV_Classifier_Batch::watchdog();
verify( false !== wp_next_scheduled( TCV_Classifier_Batch::HOOK ), 'watchdog recovers after transient cron error' );
$continued = run_step();
verify( $continued['processed'] > $interrupted['processed'] && ! isset( $continued['cron_retry_at'] ), 'successful worker continues same cursor and clears retry flag' );
$GLOBALS['fixture_event'] = 0;
$GLOBALS['fixture_schedule_error'] = 'duplicate_event';
$duplicate = run_step();
verify( 'running' === $duplicate['status'] && ! isset( $duplicate['cron_retry_at'] ) && $duplicate['processed'] > $continued['processed'], 'concurrent valid cron event does not stop scan' );
$GLOBALS['fixture_schedule_error'] = '';
$GLOBALS['wpdb']->fail_insert = true;
verify( is_wp_error( TCV_Pro_Classifier_Run::process( 1, job( 'storage-failure', $full ) ) ), 'failed durable report write fails closed' );
$GLOBALS['wpdb']->fail_insert = false;
$stop_job = job( 'stop-active', $full );
$stop_job['processed'] = 7;
update_option( TCV_Classifier_Batch::OPTION, $stop_job, false );
$GLOBALS['fixture_event'] = time() + 60;
verify( ! TCV_Classifier_Batch::cancel_run( 'older-run' ) && 'running' === TCV_Classifier_Batch::status()['status'], 'stale stop cannot cancel current run' );
verify( TCV_Classifier_Batch::cancel_run( 'stop-active' ) && 'cancelled' === TCV_Classifier_Batch::status()['status'] && ! wp_next_scheduled( TCV_Classifier_Batch::HOOK ), 'stop preserves cursor and clears scheduled work' );
$stop_job['processed'] = 8;
update_option( TCV_Classifier_Batch::OPTION, $stop_job, false );
verify( 'cancelled' === TCV_Classifier_Batch::status()['status'] && 8 === TCV_Classifier_Batch::status()['processed'], 'late running worker snapshot cannot revive cancelled run' );
$before = count( $GLOBALS['fixture_calls'] );
TCV_Classifier_Batch::step( 'stop-active' );
verify( $before === count( $GLOBALS['fixture_calls'] ), 'cancelled run does not process more products' );
verify( ! TCV_Classifier_Batch::resume_review( 'older-run' ), 'stale resume rejected' );
update_option( TCV_Classifier_Batch::LOCK, array( 'id' => 'busy', 'at' => time() ), false );
verify( ! TCV_Classifier_Batch::resume_review( 'stop-active' ), 'resume cannot overlap an active block' );
delete_option( TCV_Classifier_Batch::LOCK );
verify( TCV_Classifier_Batch::resume_review( 'stop-active' ) && 'running' === TCV_Classifier_Batch::status()['status'] && 8 === TCV_Classifier_Batch::status()['processed'], 'explicit resume preserves cancelled cursor and run ID' );
verify( ! TCV_Classifier_Batch::resume_review( 'stop-active' ), 'running job cannot be resumed twice' );

update_option( TCV_Classifier_Batch::OPTION, job( 'retry-block', $full ), false );
$confirmed = run_step();
$GLOBALS['wpdb']->fail_insert = true;
for ( $attempt = 1; $attempt <= 3; ++$attempt ) {
    $retried = run_step();
    verify( 'running' === $retried['status'] && $attempt === $retried['block_retry_count'] && $confirmed['cursor'] === $retried['cursor'] && $confirmed['processed'] === $retried['processed'] && $retried['next_eligible_at'] > time(), 'block retry retains confirmed cursor and waits' );
}
$exhausted = run_step();
verify( 'error' === $exhausted['status'] && 4 === $exhausted['block_errors'] && $confirmed['cursor'] === $exhausted['cursor'], 'persistent failure stops without skipping products' );
$GLOBALS['wpdb']->fail_insert = false;
verify( TCV_Classifier_Batch::resume_review( 'retry-block' ), 'explicit retry after persistent error' );
$recovered = run_step();
verify( $recovered['processed'] > $confirmed['processed'] && 0 === $recovered['block_retry_count'], 'recovery advances same cursor after storage returns' );

update_option( TCV_Classifier_Batch::OPTION, job( 'transient-block', $full ), false );
$GLOBALS['wpdb']->fail_insert = true;
$retried = run_step();
verify( 'running' === $retried['status'] && 1 === $retried['block_retry_count'] && 0 === $retried['processed'], 'transient block failure schedules retry without advance' );
$GLOBALS['wpdb']->fail_insert = false;
$recovered = run_step();
verify( 'running' === $recovered['status'] && $recovered['processed'] > 0 && 0 === $recovered['block_retry_count'] && 1 === $recovered['block_errors'], 'automatic retry recovers and resets consecutive attempts' );

update_option( TCV_Classifier_Batch::OPTION, job( 'next-run', $full ), false );
verify( 'running' === TCV_Classifier_Batch::status()['status'] && ! TCV_Classifier_Batch::cancel_run( 'stop-active' ), 'new run is independent of cancelled run' );
$approval_job = job( 'background-approval', $full );
$approval_job['total'] = $approval_job['max_id'] = 8;
update_option( TCV_Classifier_Batch::OPTION, $approval_job, false );
$done_background = finish();
verify( 8 === $done_background['reported'], 'background approval fixture report' );
verify( true === TCV_Pro_Classifier_Run::start_approval( 'background-approval', 8, 1, 'intent-one' ), 'one explicit authorization persists approval job' );
wp_set_current_user( 0 );
TCV_Pro_Classifier_Run::approval_step();
$approval_progress = TCV_Pro_Classifier_Run::approval_state( 'background-approval' );
verify( 4 === $approval_progress['processed'] && 0 === get_current_user_id(), 'cron applies bounded block and restores user' );
$approval_job = TCV_Pro_Classifier_Run::approval_job();
verify( 'running' === $approval_job['status'] && $approval_job['next_eligible_at'] > time(), 'approval applies CPU cooldown' );
TCV_Pro_Classifier_Run::approval_step();
verify( $approval_progress === TCV_Pro_Classifier_Run::approval_state( 'background-approval' ), 'early tick cannot bypass cooldown' );
$approval_job['next_eligible_at'] = 0;
update_option( TCV_Pro_Classifier_Run::APPROVAL_JOB, $approval_job, false );
TCV_Pro_Classifier_Run::approval_step();
verify( 8 === TCV_Pro_Classifier_Run::approval_state( 'background-approval' )['processed'] && 'completed' === TCV_Pro_Classifier_Run::approval_job()['status'], 'background chain completes without another approval' );
wp_set_current_user( 42 );
verify( true === TCV_Pro_Classifier_Run::start_approval( 'background-approval', 8, 1, 'intent-one' ), 'lost start response is idempotent' );
echo "Adaptive classifier worker and review pages: PASS\n";

