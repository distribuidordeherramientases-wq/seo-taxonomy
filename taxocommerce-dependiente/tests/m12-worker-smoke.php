<?php
/** M12 worker integration fixture: no WordPress server, customer data or network. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'DB_NAME', 'm12_fixture' );
define( 'ARRAY_A', 'ARRAY_A' );
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function current_time( $type ) { return '2026-12-01 20:00:00'; }
function wp_generate_uuid4() { static $i = 0; return sprintf( '00000000-0000-4000-8000-%012d', ++$i ); }
function sanitize_text_field( $v ) { return (string) $v; }
function wp_next_scheduled( $hook ) { return $GLOBALS['scheduled'] ?? false; }
function wp_schedule_single_event( $time, $hook, $args = array(), $error = false ) {
    if ( ! empty( $GLOBALS['cron_unavailable'] ) ) return false;
    $GLOBALS['scheduled'] = $time; return true;
}
function wp_clear_scheduled_hook( $hook, $args = array(), $error = false ) { $GLOBALS['scheduled'] = false; return 1; }
function wp_doing_cron() { return false; }
function wp_doing_ajax() { return false; }
function get_transient( $key ) { return $GLOBALS['transients'][$key] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['transients'][$key] = $value; return true; }
function seo_process_supervisor_settings() { throw new RuntimeException( 'The old supervisor must never be consulted.' ); }
function seo_process_supervisor_nudge( $delay, $source ) { throw new RuntimeException( 'The old supervisor must never be called.' ); }
function is_wp_error( $v ) { return false; }
function check_m12( $v, $message ) { if ( ! $v ) throw new RuntimeException( $message ); }
class TaxoCommerce_Dependiente_Academy {
    public static $course = array( 'run_id' => 'original', 'status' => 'completed', 'phase' => 'maintenance' );
    public static function state() { return self::$course; }
    public static function snapshots_table() { return 'fixture_snapshots'; }
    public static function items_table() { return 'fixture_items'; }
    public static function knowledge_table() { return 'fixture_knowledge'; }
    public static function log( $event, $context = array() ) {}
}
class TaxoCommerce_Dependiente_Knowledge_Transfer {
    public static function rules_table() { return 'fixture_rules'; }
    public static function l9_table() { return 'fixture_l9'; }
}
class TaxoCommerce_Dependiente_Load {
    public static function begin() { return array(); }
    public static function finish( $sample, $count ) { check_m12( $count <= 30, 'Bounded batch' ); }
    public static function batch_size() { return 600; }
    public static function delay() { return 8; }
}
class TaxoCommerce_Dependiente_Sources {
    public static $live = array(
        'product_cat' => array( 10 => 1, 11 => 1 ), 'product' => array(),
        'page' => array( 20 => 1, 22 => 1 ), 'post' => array( 21 => 1, 23 => 1 ),
        'faq' => array(), 'vocabulary' => array( 31 => 1 ), 'cross' => array( 31 => 1 ),
    );
    public static function item( $kind, $lesson, $id ) {
        if ( ! isset( self::$live[ $kind ][ $id ] ) ) return null;
        $version = self::$live[ $kind ][ $id ];
        $type = 'product_cat' === $kind ? 'termproduct_cat' : $kind;
        return array( 'lesson' => $lesson, 'source_type' => $type, 'source_id' => $id,
            'title' => $kind . ' ' . $id, 'facts' => array( 'version' => $version, 'modified_gmt' => '2026-12-01 10:00:00' ),
            'signature' => hash( 'sha256', "$kind:$id:$lesson:$version" ) );
    }
    public static function product_item( $lesson, $id ) { return self::item( 'product', $lesson, $id ); }
    public static function category_item( $id ) { return self::item( 'product_cat', 1, $id ); }
    public static function content_item( $id ) { return isset( self::$live['page'][ $id ] ) ? self::item( 'page', 5, $id ) : self::item( 'post', 5, $id ); }
    public static function faq_item( $id ) { return self::item( 'faq', 6, $id ); }
    public static function vocabulary_item( $id ) { return self::item( 'vocabulary', 3, $id ); }
    public static function cross_item( $id ) { return self::item( 'cross', 7, $id ); }
}
class TaxoCommerce_Dependiente_Intelligence {
    public static $failed = array( 'product:305' => true );
    public static $deferred = array();
    public static $calls = array();
    public static function quality_thresholds() { return array_fill( 1, 10, 90 ); }
    public static function train_continuous_source( $items, $stage, $thresholds ) {
        global $wpdb;
        $first = $items[0];
        $key = $first['source_type'] . ':' . $first['source_id'];
        self::$calls[] = $key;
        $wpdb->knowledge[$key] = $first['facts']['version'];
        $phases = array();
        foreach ( $items as $item ) $phases[$item['lesson']] = array( 'evaluated' => 1, 'top1' => 1, 'top3' => 1, 'top8' => 1, 'passed' => true );
        $phases[8] = $phases[10] = array( 'evaluated' => 1, 'top1' => 1, 'top3' => 1, 'top8' => 1, 'passed' => true );
        if ( isset( self::$deferred[$key] ) ) {
            $pending = array( 'evaluated'=>0, 'top1'=>0, 'top3'=>0, 'top8'=>0, 'passed'=>false,
                'pending_count'=>1, 'failed_count'=>0, 'cases'=>array( array(
                    'exam_revision'=>'l9-evidence-v2', 'exam_status'=>'evaluation_unverifiable',
                    'need_scope'=>'requirements', 'candidate_counts'=>array(), 'evaluable'=>false,
                ) ) );
            $phases[9] = $phases[10] = $pending;
            return array( 'passed'=>false, 'deferred'=>true, 'reason'=>'evaluation_unverifiable', 'phases'=>$phases );
        }
        if ( isset( self::$failed[$key] ) ) {
            $phases[10]['top8'] = 0;
            $phases[10]['passed'] = false;
            return array( 'passed' => false, 'reason' => 'quality_gate_failed', 'phases' => $phases );
        }
        return array( 'passed' => true, 'phases' => $phases );
    }
    public static function retire_continuous_source( $kind, $id ) {
        unset( $GLOBALS['wpdb']->knowledge[$kind . ':' . $id] );
    }
}
class M12_Fixture_DB {
    public $prefix = 'fixture_';
    public $posts = 'fixture_posts';
    public $term_taxonomy = 'fixture_term_taxonomy';
    public $last_error = '';
    public $snapshots = array();
    public $items = array();
    public $knowledge = array();
    public $next_snapshot = 0;
    public $next_item = 0;
    public $locked = false;
    public $force_lock_busy = false;
    public $fail_record_id = 0;
    private $transaction = null;
    public function esc_like( $v ) { return $v; }
    public function prepare( $q, ...$args ) { check_m12( false === strpos( $q, 'OFFSET' ), 'No offset pagination' ); return array( $q, $args ); }
    public function query( $q ) {
        $this->last_error = '';
        if ( 'START TRANSACTION' === $q ) { check_m12( null === $this->transaction, 'No nested transaction' ); $this->transaction = array( $this->snapshots, $this->items, $this->knowledge ); }
        elseif ( 'COMMIT' === $q ) { check_m12( null !== $this->transaction, 'Commit requires transaction' ); $this->transaction = null; }
        elseif ( 'ROLLBACK' === $q ) { if ( null !== $this->transaction ) list( $this->snapshots, $this->items, $this->knowledge ) = $this->transaction; $this->transaction = null; }
        else throw new RuntimeException( 'Unexpected query ' . (string) $q );
        return 1;
    }
    public function insert( $table, $data ) {
        $this->last_error = '';
        check_m12( 'fixture_snapshots' === $table, 'Only own snapshots inserted' );
        $data['id'] = ++$this->next_snapshot;
        $data += array( 'sealed_at' => null, 'completed_at' => null, 'learned_count' => 0, 'unlearned_count' => 0 );
        $this->snapshots[$data['id']] = $data;
        return 1;
    }
    public function replace( $table, $data ) {
        $this->last_error = '';
        check_m12( 'fixture_items' === $table, 'Only own items replaced' );
        $s = $data['snapshot_id']; $k = $data['source_type']; $id = $data['source_id'];
        $data['id'] = ++$this->next_item;
        $this->items[$s][$k][$id] = $data;
        return 1;
    }
    public function update( $table, $data, $where ) {
        $this->last_error = '';
        if ( 'fixture_snapshots' === $table ) {
            $id = $where['id'];
            check_m12( 12 === $this->snapshots[$id]['lesson'], 'Original snapshot immutable' );
            $this->snapshots[$id] = array_replace( $this->snapshots[$id], $data );
            return 1;
        }
        check_m12( 'fixture_items' === $table, 'Only own queue updated' );
        $s = $where['snapshot_id'];
        foreach ( $this->items[$s] as $kind => $rows ) foreach ( $rows as $id => $row ) {
            if ( $row['id'] !== $where['id'] ) continue;
            if ( $id === $this->fail_record_id && 'product' === $kind ) { $this->fail_record_id = 0; $this->last_error = 'injected checkpoint failure'; return false; }
            check_m12( ! isset( $data['status'] ) || in_array( $data['status'], array( 'learned', 'retired', 'deferred', 'failed' ), true ), 'Real schema: only canonical queue statuses, at most 20 characters' );
            $this->items[$s][$kind][$id] = array_replace( $row, $data );
            return 1;
        }
        throw new RuntimeException( 'Missing item' );
    }
    public function get_var( $prepared ) {
        list( $q, $a ) = $prepared; $this->last_error = '';
        if ( false !== strpos( $q, 'GET_LOCK' ) ) { if ( $this->force_lock_busy || $this->locked ) return '0'; $this->locked = true; return '1'; }
        if ( false !== strpos( $q, 'RELEASE_LOCK' ) ) { $this->locked = false; return '1'; }
        if ( false !== strpos( $q, 'information_schema.TABLES' ) ) return '5';
        if ( false !== strpos( $q, 'SHOW TABLES LIKE' ) ) return $a[0];
        if ( false !== strpos( $q, 'SELECT i.signature FROM' ) ) {
            foreach ( $this->snapshots as $s ) if ( $s['run_id'] === $a[2] && $s['lesson'] === $a[3] ) return $this->items[$s['id']][$a[4]][$a[5]]['signature'] ?? null;
            return null;
        }
        if ( false !== strpos( $q, 'SELECT completed_at' ) ) {
            foreach ( array_reverse( $this->snapshots, true ) as $s ) if ( 12 === $s['lesson'] && 'completed' === $s['status'] ) return $s['completed_at'];
            return null;
        }
        throw new RuntimeException( 'Unexpected scalar: ' . $q );
    }
    public function get_row( $prepared, $format ) {
        list( $q, $a ) = $prepared; $this->last_error = '';
        if ( false !== strpos( $q, 'WHERE lesson=%d ORDER BY id DESC' ) ) {
            foreach ( array_reverse( $this->snapshots, true ) as $s ) if ( 12 === $s['lesson'] ) return $s;
            return null;
        }
        if ( false !== strpos( $q, 'SELECT i.signature,i.status' ) ) {
            foreach ( array_reverse( $this->snapshots, true ) as $s ) {
                if ( 12 !== $s['lesson'] || $s['id'] >= $a[2] ) continue;
                $row = $this->items[$s['id']][$a[3]][$a[4]] ?? null;
                if ( $row && in_array( $row['status'], array( 'learned', 'retired' ), true ) ) return $row;
            }
            return null;
        }
        throw new RuntimeException( 'Unexpected row: ' . $q );
    }
    public function get_col( $prepared ) {
        list( $q, $a ) = $prepared; $this->last_error = '';
        if ( false !== strpos( $q, 'SELECT DISTINCT i.source_id' ) ) {
            $ids = array();
            foreach ( $this->snapshots as $s ) {
                if ( 12 === $s['lesson'] && $s['id'] < $a[3] ) {
                    foreach ( $this->items[$s['id']][$a[4]] ?? array() as $id => $row ) if ( in_array( $row['status'], array( 'learned', 'retired' ), true ) ) $ids[] = $id;
                } elseif ( $s['run_id'] === $a[5] && $s['lesson'] === $a[6] ) {
                    $ids = array_merge( $ids, array_keys( $this->items[$s['id']][$a[7]] ?? array() ) );
                }
            }
            $cursor = $a[2]; $limit = $a[8];
        } else {
            if ( false !== strpos( $q, 'post_type=%s' ) ) $kind = $a[1];
            elseif ( false !== strpos( $q, "taxonomy='product_cat'" ) ) $kind = 'product_cat';
            elseif ( false !== strpos( $q, 'SELECT v.id FROM' ) ) $kind = 'cross';
            elseif ( false !== strpos( $q, 'semantic_group IN' ) ) $kind = 'vocabulary';
            elseif ( false !== strpos( $q, 'active=1 AND id>' ) ) $kind = 'faq';
            else throw new RuntimeException( 'Unexpected list: ' . $q );
            $ids = array_keys( TaxoCommerce_Dependiente_Sources::$live[$kind] );
            $cursor = $a[count( $a ) - 2]; $limit = end( $a );
        }
        $ids = array_values( array_unique( array_filter( $ids, static function ( $id ) use ( $cursor ) { return $id > $cursor; } ) ) );
        sort( $ids, SORT_NUMERIC );
        return array_slice( $ids, 0, $limit );
    }
    public function get_results( $prepared, $format ) {
        list( $q, $a ) = $prepared; $this->last_error = '';
        check_m12( false !== strpos( $q, "status='pending'" ), 'Only pending queue is trained' );
        $rows = array();
        foreach ( $this->items[$a[1]] ?? array() as $kind => $items ) foreach ( $items as $row ) if ( 'pending' === $row['status'] ) $rows[] = $row;
        usort( $rows, static function ( $a, $b ) { return $a['id'] <=> $b['id']; } );
        return array_slice( $rows, 0, $a[2] );
    }
}
require dirname( __DIR__ ) . '/includes/class-tcd-continuous-training.php';
$GLOBALS['wpdb'] = new M12_Fixture_DB();
$db = $GLOBALS['wpdb'];
function m12_start() {
    $method = new ReflectionMethod( 'TaxoCommerce_Dependiente_Continuous_Training', 'start' );
    $method->setAccessible( true );
    $method->invoke( null );
}
function m12_make_due( $at = 0 ) {
    // Simulate elapsed scheduler time without sleeping in the fixture.
    global $db;
    $state = TaxoCommerce_Dependiente_Continuous_Training::state();
    if ( ! in_array( $state['status'] ?? '', array( 'building', 'learning' ), true ) ) return;
    $state['progress']['next_batch_at'] = $at;
    $db->snapshots[$state['id']]['syllabus_json'] = wp_json_encode( $state['progress'] );
}
function m12_browser_step( $snapshot ) {
    $method = new ReflectionMethod( 'TaxoCommerce_Dependiente_Continuous_Training', 'run_batch' );
    $method->setAccessible( true );
    return $method->invoke( null, $snapshot, 5 );
}
function m12_tick() {
    m12_make_due();
    $GLOBALS['scheduled'] = false;
    return TaxoCommerce_Dependiente_Continuous_Training::tick();
}
function m12_finish( $browser = false ) {
    for ( $i = 0; $i < 3000 && TaxoCommerce_Dependiente_Continuous_Training::busy(); ++$i ) {
        if ( $browser ) {
            m12_make_due();
            m12_browser_step( TaxoCommerce_Dependiente_Continuous_Training::state()['id'] );
        } else {
            m12_tick();
        }
    }
    check_m12( ! TaxoCommerce_Dependiente_Continuous_Training::busy(), 'Worker terminates within bounded fixture ticks' );
    return TaxoCommerce_Dependiente_Continuous_Training::state();
}
function m12_seed( $kind, $lesson, $id ) {
    global $db;
    $s = 0;
    foreach ( $db->snapshots as $row ) if ( 'original' === $row['run_id'] && $lesson === $row['lesson'] ) $s = $row['id'];
    if ( ! $s ) { $db->insert( 'fixture_snapshots', array( 'run_id' => 'original', 'lesson' => $lesson, 'status' => 'completed' ) ); $s = $db->next_snapshot; }
    $item = TaxoCommerce_Dependiente_Sources::item( $kind, $lesson, $id );
    $db->replace( 'fixture_items', array( 'snapshot_id' => $s, 'lesson' => $lesson, 'source_type' => $item['source_type'], 'source_id' => $id, 'signature' => $item['signature'], 'status' => 'learned' ) );
}
try {
    TaxoCommerce_Dependiente_Sources::$live['product'] = array_fill_keys( range( 1, 620 ), 1 );
    TaxoCommerce_Dependiente_Sources::$live['faq'] = array_fill_keys( range( 1, 321 ), 1 );
    foreach ( array( 1, 2, 3 ) as $id ) foreach ( array( 2, 4, 9 ) as $lesson ) m12_seed( 'product', $lesson, $id );
    m12_seed( 'product_cat', 1, 10 ); m12_seed( 'page', 5, 20 ); m12_seed( 'post', 5, 21 );
    m12_seed( 'vocabulary', 3, 31 ); m12_seed( 'cross', 7, 31 ); m12_seed( 'faq', 6, 1 );
    $original_snapshots = $db->snapshots; $original_items = $db->items;
    $db->knowledge = array( 'product:2' => 1, 'product:305' => 99 );
    TaxoCommerce_Dependiente_Sources::$live['product'][1] = 2;
    unset( TaxoCommerce_Dependiente_Sources::$live['product'][2] );
    TaxoCommerce_Dependiente_Sources::$live['product_cat'][10] = 2;
    TaxoCommerce_Dependiente_Sources::$live['page'][20] = 2;
    TaxoCommerce_Dependiente_Sources::$live['post'][21] = 2;
    TaxoCommerce_Dependiente_Sources::$live['vocabulary'][31] = 2;
    TaxoCommerce_Dependiente_Sources::$live['cross'][31] = 2;
    TaxoCommerce_Dependiente_Sources::$live['faq'][1] = 2;

    check_m12( TaxoCommerce_Dependiente_Continuous_Training::ready(), 'Completed initial course enables M12' );
    m12_start();
    $first = TaxoCommerce_Dependiente_Continuous_Training::state();
    $run_id = $first['id'];
    $summary = TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $first );
    check_m12( $summary['active'] && $summary['scanning'] && null === $summary['percent'] && 0 === $summary['scanned'] && 7 === $summary['groups_total'] && 'product_cat' === $summary['kind'], 'Scan shows real source progress without fake percentage' );
    $db->force_lock_busy = true; m12_tick(); $db->force_lock_busy = false;
    check_m12( TaxoCommerce_Dependiente_Continuous_Training::state()['progress']['cursor'] === 0, 'Concurrent worker excluded' );

    // A real orphaned snapshot has no cron event and may predate next_batch_at.
    $legacy = TaxoCommerce_Dependiente_Continuous_Training::state();
    unset( $legacy['progress']['next_batch_at'] );
    $db->snapshots[$run_id]['syllabus_json'] = wp_json_encode( $legacy['progress'] );
    $GLOBALS['scheduled'] = false;
    $GLOBALS['cron_unavailable'] = true;
    check_m12( m12_browser_step( $run_id ), 'Browser advances a legacy active snapshot even when cron scheduling fails' );
    $after_browser = TaxoCommerce_Dependiente_Continuous_Training::state();
    check_m12( $run_id === $after_browser['id'] && TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $after_browser )['scanned'] > 0 && ! wp_next_scheduled( 'tcd_continuous_training_tick' ), 'Cron-free batch preserved the checkpoint and advanced' );
    check_m12( $after_browser['progress']['next_batch_at'] >= time() + 6, 'The same durable regulator delay applies to browser batches' );
    check_m12( ! m12_browser_step( $run_id ) && ! TaxoCommerce_Dependiente_Continuous_Training::tick(), 'Duplicate early requests cannot bypass cooldown' );
    check_m12( $after_browser['progress'] === TaxoCommerce_Dependiente_Continuous_Training::state()['progress'], 'Early requests leave progress unchanged' );
    m12_make_due();
    check_m12( ! m12_browser_step( $run_id + 1 ), 'Stale browser cannot advance another snapshot' );
    $db->force_lock_busy = true;
    check_m12( ! m12_browser_step( $run_id ), 'Browser cannot overlap a worker' );
    $db->force_lock_busy = false;
    m12_make_due( time() );
    check_m12( m12_browser_step( $run_id ), 'An eligible browser batch is independent of the legacy supervisor' );
    m12_make_due( time() - 10 );
    check_m12( TaxoCommerce_Dependiente_Continuous_Training::tick(), 'Native Cron advances the same queue' );
    $GLOBALS['cron_unavailable'] = false;
    $GLOBALS['scheduled'] = false;
    TaxoCommerce_Dependiente_Continuous_Training::watchdog();
    check_m12( wp_next_scheduled( 'tcd_continuous_training_tick' ) > time(), 'Watchdog repairs missing native schedule' );
    $GLOBALS['scheduled'] = time() + 3600;
    $GLOBALS['transients'] = array();
    TaxoCommerce_Dependiente_Continuous_Training::watchdog();
    check_m12( wp_next_scheduled( 'tcd_continuous_training_tick' ) < time() + 120, 'Watchdog also repairs implausibly distant schedules' );
    for ( $i = 0; $i < 10; ++$i ) m12_tick();
    $before = TaxoCommerce_Dependiente_Continuous_Training::state()['progress'];
    TaxoCommerce_Dependiente_Continuous_Training::stop(); m12_tick();
    check_m12( 'stopped' === TaxoCommerce_Dependiente_Continuous_Training::state()['status'], 'Stop persists and scheduled tick cannot advance' );
    check_m12( $before === TaxoCommerce_Dependiente_Continuous_Training::state()['progress'], 'Stop preserves exact checkpoint' );
    check_m12( ! m12_browser_step( $run_id ) && ! TaxoCommerce_Dependiente_Continuous_Training::tick(), 'All drivers honor stop' );
    $GLOBALS['transients'] = array();
    TaxoCommerce_Dependiente_Continuous_Training::watchdog();
    check_m12( ! wp_next_scheduled( 'tcd_continuous_training_tick' ), 'Watchdog never restarts stopped M12' );
    m12_start();
    check_m12( $run_id === TaxoCommerce_Dependiente_Continuous_Training::state()['id'], 'Resume same run' );
    for ( $i = 0; $i < 3000 && 'building' === TaxoCommerce_Dependiente_Continuous_Training::state()['status']; ++$i ) m12_tick();
    $sealed = TaxoCommerce_Dependiente_Continuous_Training::state();
    check_m12( 'learning' === $sealed['status'], 'Scan seals queue' );
    $summary = TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $sealed );
    check_m12( ! $summary['scanning'] && 7 === $summary['groups_done'] && $summary['detected'] === $sealed['source_count'] && $summary['pending'] === $summary['detected'] && 0.0 === $summary['percent'] && ! empty( $summary['last_progress_at'] ), 'Sealed queue has exact denominator and persisted progress timestamp' );
    check_m12( 617 === $sealed['progress']['counts']['product']['new'] && 1 === $sealed['progress']['counts']['product']['modified'] && 1 === $sealed['progress']['counts']['product']['retired'] && 1 === $sealed['progress']['counts']['product']['unchanged'], 'All 620 original/live product IDs classified; no 300 limit loss' );
    check_m12( 320 === $sealed['progress']['counts']['faq']['new'], 'All FAQ rows scanned beyond 300' );
    check_m12( 1 === $sealed['progress']['counts']['page']['modified'] && 1 === $sealed['progress']['counts']['post']['modified'], 'Independent page and post changes' );
    check_m12( 1 === $sealed['progress']['counts']['product_cat']['modified'], 'Category modification without post date' );
    TaxoCommerce_Dependiente_Sources::$live['product'][306] = 2; // Change after scan is deferred, not incorrectly certified.
    $db->fail_record_id = 307; // A DB failure after simulated learning must roll back both.
    $GLOBALS['cron_unavailable'] = true;
    $GLOBALS['scheduled'] = false;
    $state = m12_finish( true );
    check_m12( 'error' === $state['status'] && ! isset( $db->knowledge['product:307'] ), 'Failed checkpoint rolls back learning' );
    check_m12( 'record_learning_unit' === ( $state['progress']['database_failure']['operation'] ?? '' ), 'Database failure operation retained after rollback' );
    m12_start();
    check_m12( $run_id === TaxoCommerce_Dependiente_Continuous_Training::state()['id'], 'Resume failed checkpoint' );
    $state = m12_finish( true );
    check_m12( ! wp_next_scheduled( 'tcd_continuous_training_tick' ) && ! m12_browser_step( $run_id ), 'Cron-free run finishes and browser stops on terminal state' );
    $GLOBALS['cron_unavailable'] = false;
    check_m12( 'quality_failed' === $state['status'], 'Failed/deferred units visible' );
    $summary = TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $state );
    check_m12( ! $summary['active'] && 100.0 === $summary['percent'] && 0 === $summary['pending'] && 1 === $summary['failed'] && 1 === $summary['deferred'] && $summary['processed'] === $summary['detected'] - 2, 'Finished progress is distinct from successful learning' );
    check_m12( 1 === $state['progress']['counts']['product']['failed'] && 1 === $state['progress']['counts']['product']['deferred'], 'Separate failure and concurrent-change evidence' );
    check_m12( 99 === $db->knowledge['product:305'] && ! isset( $db->knowledge['product:306'] ), 'Failed/deferred source keeps prior valid memory' );
    check_m12( ! isset( $db->knowledge['product:2'] ) && 2 === $db->knowledge['product:1'], 'Retirement and changed product applied' );
    check_m12( ! in_array( 'product:3', TaxoCommerce_Dependiente_Intelligence::$calls, true ), 'Unchanged product never trained' );
    TaxoCommerce_Dependiente_Intelligence::$failed = array();
    $calls = count( TaxoCommerce_Dependiente_Intelligence::$calls );
    m12_start(); $state = m12_finish();
    check_m12( 'completed' === $state['status'] && 2 === $state['source_count'], 'Next run retries only two outstanding products' );
    check_m12( count( TaxoCommerce_Dependiente_Intelligence::$calls ) === $calls + 2 && 2 === $db->knowledge['product:306'], 'Retry learns current version' );
    $calls = count( TaxoCommerce_Dependiente_Intelligence::$calls );
    m12_start(); $state = m12_finish();
    check_m12( 'completed' === $state['status'] && 0 === $state['source_count'] && $calls === count( TaxoCommerce_Dependiente_Intelligence::$calls ), 'Zero changes means zero retraining' );
    $summary = TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $state );
    check_m12( 100.0 === $summary['percent'] && 0 === $summary['resolved'] && 0 === $summary['pending'], 'Zero-change completed run has no pending work' );
    TaxoCommerce_Dependiente_Sources::$live['product'][621] = 1;
    TaxoCommerce_Dependiente_Intelligence::$deferred['product:621'] = true;
    m12_start(); $state = m12_finish();
    $summary = TaxoCommerce_Dependiente_Continuous_Training::progress_summary( $state );
    check_m12( 1 === $summary['deferred'] && 0 === $summary['failed'], 'Invalid L9 question deferred, not failed' );
    check_m12( ! isset( $db->knowledge['product:621'] ), 'Unverified learning transaction rolled back' );
    $unit = $db->items[$state['id']]['product'][621] ?? array();
    check_m12( 'deferred' === ( $unit['status'] ?? '' ) && 'evaluation_unverifiable' === ( $unit['reason'] ?? '' ), 'Queue status never overwritten by long internal exam verdict' );
    check_m12( 1 === $state['progress']['quality'][9]['pending_cases'] && 0 === $state['progress']['quality'][9]['failed_units'], 'Pending case excluded from failed units' );
    check_m12( 1 === $state['progress']['quality'][9]['l9_revisions']['l9-evidence-v2']['evaluation_unverifiable'], 'Revision and cause retained' );
    TaxoCommerce_Dependiente_Intelligence::$deferred = array();
    m12_start(); $state = m12_finish();
    check_m12( 'completed' === $state['status'] && 1 === $state['source_count'] && 1 === $db->knowledge['product:621'], 'Deferred source retried without losing earlier learning' );
    foreach ( $original_snapshots as $id => $snapshot ) check_m12( $snapshot === $db->snapshots[$id] && $original_items[$id] === $db->items[$id], 'Original course snapshots and material unchanged' );
    check_m12( 'original' === TaxoCommerce_Dependiente_Academy::state()['run_id'] && 'completed' === TaxoCommerce_Dependiente_Academy::state()['status'], 'Original course state unchanged' );
    echo "PASS: M12 worker with 620 product IDs, 321 FAQ IDs, independent categories/pages/posts, stop/resume, concurrency, rollback, retirement, retry and zero-change run; cron-free browser continuity, shared cooldown, stale snapshot, independent workers and watchdog recovery.\n";
} catch ( Throwable $error ) {
    fwrite( STDERR, 'FAIL M12: ' . $error->getMessage() . PHP_EOL ); exit( 1 );
}
