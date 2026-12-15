<?php
/** Independent comparison and report view regressions, no live database. */
define( 'ABSPATH', __DIR__ . '/' );
function absint( $n ) { return abs( (int) $n ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function wp_upload_dir( ...$args ) { return array( 'basedir' => sys_get_temp_dir() . '/tcvp-peer-' . getmypid() ); }
function trailingslashit( $s ) { return rtrim( $s, '/' ) . '/'; }
function wp_mkdir_p( $s ) { return mkdir( $s, 0700, true ); }
function sanitize_file_name( $s ) { return basename( $s ); }
function wp_delete_file( $s ) { unlink( $s ); }
require dirname( __DIR__ ) . '/includes/class-tcv-pro-peer-audit.php';
require dirname( __DIR__ ) . '/modules/auditor/includes/class-export-store.php';
function verify( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL ); exit( 1 ); }
    echo 'PASS: ' . $label . PHP_EOL;
}
$profile = array(
    array( 'id'=>1,'label'=>'Power','supporters'=>99 ),
    array( 'id'=>2,'label'=>'Wheels','supporters'=>1 ),
    array( 'id'=>3,'label'=>'Weight','supporters'=>60 ),
    array( 'id'=>4,'label'=>'Colour','supporters'=>100 ),
);
$got = TCV_Pro_Peer_Audit::deviations( 100, $profile, array( 2=>true, 4=>true ) );
verify( array(1) === array_column($got['missing'],'id') && array(2) === array_column($got['rare'],'id'), 'missing common and unique unusual attribute; optional weight is not a defect' );
verify( 99 === $got['missing'][0]['peer_supporters'] && 0 === $got['rare'][0]['peer_supporters'] && 99 === $got['rare'][0]['peer_count'], 'target excluded from its own reference' );
verify( array() === TCV_Pro_Peer_Audit::deviations( 10, $profile, array() ), 'insufficient peers do not generate statistical anomalies' );
$edge = TCV_Pro_Peer_Audit::deviations( 21, array(array('id'=>1,'supporters'=>18),array('id'=>2,'supporters'=>2)), array(2=>true) );
verify( 90.0 === $edge['missing'][0]['peer_percent'] && 5.0 === $edge['rare'][0]['peer_percent'], 'inclusive threshold boundaries' );
$report = array('version'=>'test','processed'=>100,'finding_count'=>2,'quality'=>array('scored'=>100),'findings_sample'=>array(array('code'=>'sample')),'peer_comparison_policy'=>array('version'=>1),'full_findings_file'=>'test.jsonl');
use TaxoCommerce\Auditor\Export_Store;
verify( true === Export_Store::view_data('products','quality',$report)['sample_only'], 'quality export explicitly identifies sample' );
verify( array('version'=>1) === Export_Store::view_data('products','context',$report)['peer_comparison_policy'], 'saved policy included in context' );
verify( array(array('code'=>'x')) === Export_Store::view_data('products','ai',$report,array(array('code'=>'x')))['recommendations'], 'local AI recommendations export uses supplied saved evidence' );
verify( false === Export_Store::view_data('products','ai',$report)['external_api_called'], 'AI download does not invoke external API' );
ob_start();
Export_Store::stream_view('products','findings',$report);
$legacy = json_decode(ob_get_clean(),true);
verify( true === $legacy['sample_only'] && 1 === count($legacy['findings']), 'missing historical spool correctly reports sample' );
$path = Export_Store::path('test.jsonl');
try {
    verify( Export_Store::append('test.jsonl',array('code'=>'missing')) && Export_Store::append('test.jsonl',array('code'=>'rare')), 'persisted audit findings fixture' );
    foreach ( array('findings'=>'findings','plan'=>'priority_queue') as $view=>$key ) {
        ob_start(); Export_Store::stream_view('products',$view,$report); $data=json_decode(ob_get_clean(),true);
        verify( false === $data['sample_only'] && array('missing','rare') === array_column($data[$key],'code'), 'complete streamed ' . $view . ' JSON' );
    }
} finally {
    if ( is_file($path) ) { unlink($path); }
    rmdir(dirname($path)); rmdir(dirname(dirname($path)));
}

/* Combined-run report contract: no DB or external calls, use immutable log fixture. */
function __( $s, $domain = '' ) { return $s; }
function sanitize_key( $s ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', $s ) ); }
function wp_count_terms( $args ) { return 7; }
function is_wp_error( $v ) { return false; }
function current_time( $type, $gmt = false ) { return '2026-12-14 11:40:25'; }
function get_date_from_gmt( $date ) { return $date; }
function get_option( $key, $default = false ) { return $GLOBALS['report_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['report_options'][$key] = $value; return true; }
class Test_Auditor_Plugin { const VERSION = 'test'; }
class Test_Decision_Context { public static function public_snapshot() { return array( 'sources' => array() ); } }
class TCV_Local_Enrichment {
    public static function log_rows( $run ) {
        foreach ( $GLOBALS['combined_log'] as $row ) {
            yield $row;
        }
    }
}
class_alias( 'Test_Auditor_Plugin', 'TaxoCommerce\Auditor\Plugin' );
class_alias( 'Test_Decision_Context', 'TaxoCommerce\Auditor\Decision_Context' );
require dirname( __DIR__ ) . '/modules/auditor/includes/class-rules.php';
require dirname( __DIR__ ) . '/modules/auditor/includes/class-priority.php';
require dirname( __DIR__ ) . '/modules/auditor/includes/class-runner.php';
use TaxoCommerce\Auditor\Runner;
$state = Runner::combined_state();
$log = array();
$make_finding = static function ( $id, $code, $severity ) {
    return array( 'entity_type' => 'product', 'entity_id' => $id, 'code' => $code, 'severity' => $severity, 'evidence' => 'fixture' );
};
$make_inspection = static function ( $score, $findings ) {
    return array( 'status' => 'inspected', 'quality' => array( 'score' => $score, 'dimensions' => array( 'utility' => 20 ) ), 'findings' => $findings );
};
for ( $id = 1; $id <= 50; ++$id ) {
    $findings = array( $make_finding( $id, 'product_linguistic_coverage_unknown', 'info' ) );
    if ( $id <= 23 ) {
        $findings[] = $make_finding( $id, 'product_peer_comparison_unavailable', 'info' );
    } elseif ( $id <= 33 ) {
        $findings[] = $make_finding( $id, 'product_local_classification_conflict', 'low' );
    }
    $inspection = $make_inspection( 90, $findings );
    $log[] = array( 'product_id' => $id, 'title' => 'Product ' . $id, 'status' => 'pending', 'applied' => 0, 'failures' => 0,
        'audit' => array( 'before' => $inspection, 'verification' => 'not_modified', 'after' => null ) );
    Runner::combined_add( $state, end( $log ) );
}
$GLOBALS['combined_log'] = $log;
$GLOBALS['report_options']['taxocommerce_auditor_report_products'] = array( 'processed' => 2, 'completed_gmt' => '2026-12-13 12:00:00', 'full_findings_file' => 'independent.jsonl' );
$job = array( 'id' => 'fixture-run', 'workflow' => 'audit_improve', 'status' => 'completed', 'processed' => 50, 'total' => 50,
    'started_at' => '2026-12-14 11:39:47', 'updated_at' => '2026-12-14 11:40:25', 'combined_report_state' => $state );
verify( Runner::publish_combined( $job ), 'completed combined block publishes report' );
$combined = Runner::report( 'products' );
verify( 50 === $combined['processed'] && 83 === $combined['finding_count'] && 50 === $combined['quality']['scored'] && 90.0 === $combined['quality']['average'], 'latest 50 product run replaces stale 2-product UI source and uses actual local quality' );
verify( 73 === $combined['severity_counts']['info'] && 10 === $combined['severity_counts']['low'] && 50 === count( $combined['review_ids'] ), 'informational findings distinct; all inspected block IDs available' );
verify( 2 === $GLOBALS['report_options']['taxocommerce_auditor_report_products']['processed'], 'independent audit report remains intact' );
verify( range( 24, 33 ) === Runner::ai_candidates( $combined ), 'semantic candidates exclude insufficient peers and informational gaps' );
verify( 'filtered_sample' === $combined['scope_kpis']['coverage'] && false === $combined['global_duplicate_checks'], 'combined audit does not claim global duplicate checks' );
foreach ( array( 'summary', 'quality', 'plan', 'findings', 'context', 'history', 'ai' ) as $view ) {
    $data = Export_Store::view_data( 'products', $view, $combined );
    verify( 'fixture-run' === $data['source_run_id'] && 50 === $data['processed'], 'same source in JSON view ' . $view );
}
ob_start();
Export_Store::stream_view( 'products', 'findings', $combined );
$data = json_decode( ob_get_clean(), true );
verify( $data['export_complete'] && ! $data['sample_only'] && 83 === count( $data['findings'] ), 'combined JSON streams all 83 findings from durable log' );
$combined['filters'] = array( 'mode' => 'filtered', 'category_id' => 47808 );
ob_start();
Export_Store::stream_report( 'products', $combined );
$full = json_decode( ob_get_clean(), true );
verify( $full['export_complete'] && 50 === $full['processed'] && 47808 === $full['filters']['category_id'] && range( 1, 50 ) === $full['review_ids'] && 10 === $full['summary']['non_informational'] && false === $full['external_api_called'], 'full diagnostic identifies exact scope, selection and informative versus non-informative findings' );
array_pop( $GLOBALS['combined_log'] );
ob_start();
Export_Store::stream_view( 'products', 'plan', $combined );
$data = json_decode( ob_get_clean(), true );
verify( false === $data['export_complete'], 'partial log cannot claim complete export' );
$GLOBALS['combined_log'] = $log;
verify( Runner::publish_combined( $job ) && 1 === count( Runner::history( 'products' ) ), 'repeat publish is idempotent' );
$legacy = $job;
unset( $legacy['combined_report_state'] );
$legacy['id'] = 'legacy-run';
$legacy['updated_at'] = '2026-12-14 11:41:25';
verify( Runner::publish_combined( $legacy ) && 83 === Runner::report( 'products' )['finding_count'], 'old completed block rebuilt from persisted rows' );
$changed = $log[0];
$changed['applied'] = 1;
$changed['audit']['verification'] = 'checked';
$changed['audit']['after'] = $make_inspection( 100, array() );
$state = Runner::combined_state();
Runner::combined_add( $state, $changed );
verify( 0 === $state['finding_count'] && 100 === $state['quality_total'], 'verified post-change inspection supersedes initial findings' );
$changed['audit']['verification'] = 'unavailable';
Runner::combined_add( $state, $changed );
verify( 1 === $state['audit_unavailable'] && 1 === $state['quality_scored'], 'unverified product is not counted as clean or scored' );
$GLOBALS['report_options']['taxocommerce_auditor_report_products']['completed_gmt'] = '2026-12-14 11:42:25';
verify( 2 === Runner::report( 'products' )['processed'], 'a newer read-only report becomes the active source' );

/* Grouping uses whole-run counts, while examples remain bounded and independent. */
$grouped = Export_Store::proposal_groups( $combined );
$by_rule = array_column( $grouped, null, 'code' );
verify( 50 === $by_rule['product_linguistic_coverage_unknown']['finding_count'] && 3 === count( $by_rule['product_linguistic_coverage_unknown']['examples'] ), 'group has exact count and at most three examples' );
verify( 10 === $by_rule['product_local_classification_conflict']['finding_count'] && 3 === count( $by_rule['product_local_classification_conflict']['examples'] ), 'actionable issues grouped without losing whole-run count' );
verify( $grouped === $full['proposal_groups'], 'full JSON exposes same grouped proposals as the screen' );
$partial = Export_Store::proposal_groups( array( 'rule_counts' => array( 'rare' => 99 ), 'findings_sample' => array( array( 'code' => 'legacy' ) ) ) );
$partial = array_column( $partial, null, 'code' );
verify( 99 === $partial['rare']['finding_count'] && array() === $partial['rare']['examples'] && null === $partial['legacy']['finding_count'], 'rules outside sample retained and unknown legacy counts not invented' );

// Mixed local proposals remain distinct from doubtful values and unavailable sources.
$local_report = array( 'finding_count' => 8, 'findings_sample' => array(
    array( 'entity_type'=>'product','entity_id'=>201,'code'=>'product_local_attributes','severity'=>'low','local_enrichment'=>array('approval_policy'=>'exact_local_v1','state'=>'local_available','proposals'=>array(array('approval_eligible'=>true),array('approval_eligible'=>false)))),
    array( 'entity_type'=>'product','entity_id'=>202,'code'=>'product_local_classification','severity'=>'low','local_enrichment'=>array('approval_policy'=>'exact_local_v1','state'=>'local_available','proposals'=>array(array('approval_eligible'=>true)))),
    array( 'entity_type'=>'product','entity_id'=>203,'code'=>'product_local_unit_review','severity'=>'info','local_enrichment'=>array('approval_policy'=>'exact_local_v1','state'=>'manual_review','proposals'=>array(array('approval_eligible'=>false)))),
    array( 'entity_type'=>'product','entity_id'=>204,'code'=>'product_local_attributes','severity'=>'low','local_enrichment'=>array('approval_policy'=>'exact_local_v1','state'=>'source_unavailable','proposals'=>array())),
) );
$local_review = Export_Store::local_review($local_report);
verify( true === $local_review['sample_only'] && 8 === $local_review['total_findings'] && 2 === $local_review['eligible_candidates_in_sample'] && 2 === $local_review['review_candidates_in_sample'] && 1 === $local_review['unavailable_findings_in_sample'], 'JSON separates eligible, doubtful and unavailable evidence without claiming full coverage' );
verify( array(201,203) === Runner::ai_candidates($local_report), 'AI selection excludes verified-only and unavailable, retains mixed and doubtful conversions' );

/* Actual result groups, with an immutable spool independent of the UI sample. */
$groups = array();
foreach ( $local_report['findings_sample'] as $row ) {
    Export_Store::count_group( $groups, $row );
}
$local_report['review_group_counts'] = $groups;
$local_report['finding_count'] = 4;
$local_report['rule_counts'] = array( 'product_local_attributes'=>2, 'product_local_classification'=>1, 'product_local_unit_review'=>1 );
$review_groups = Export_Store::review_groups($local_report);
verify( $review_groups['complete'] && 1 === $review_groups['groups']['product_local_attributes']['mixed'] && 1 === $review_groups['groups']['product_local_attributes']['unavailable'], 'actual disposition drives groups, not a rule name or generic label' );
$group_file = 'group-test.jsonl';
$group_path = Export_Store::path($group_file);
try {
    foreach ( $local_report['findings_sample'] as $row ) {
        verify( Export_Store::append($group_file,$row), 'persist group fixture' );
    }
    $local_report['full_findings_file'] = $group_file;
    $local_report['findings_sample'] = array();
    verify( Export_Store::review_groups($local_report)['complete'], 'whole-run group counts do not depend on global UI sample' );
    ob_start();
    Export_Store::stream_group($local_report,'product_local_attributes',false);
    $diagnostic = json_decode(ob_get_clean(),true);
    verify( $diagnostic['export_complete'] && 2 === $diagnostic['included'], 'complete group diagnostic contains all matching rows outside global sample' );
    ob_start();
    Export_Store::stream_group($local_report,'product_local_attributes',true);
    $pending = json_decode(ob_get_clean(),true);
    verify( $pending['export_complete'] && 1 === $pending['included'] && array(false) === array_column($pending['findings'][0]['local_enrichment']['proposals'],'approval_eligible'), 'pending JSON excludes verified and unavailable candidates' );
    $window = Export_Store::pending_window($local_report,'product_local_attributes');
    verify( array(201) === $window['ids'] && ! $window['sample_only'] && ! $window['more'], 'external solution model is scoped to unresolved product IDs' );
    verify( array() === Export_Store::pending_window($local_report,'product_local_classification')['ids'], 'verified-only group never enters external model' );
    $local_report['source_run_id'] = 'complete-fixture';
    ob_start();
    $blockers_available = Export_Store::stream_blockers($local_report);
    $blockers = json_decode(ob_get_clean(),true);
    verify( $blockers_available, 'blockers stream available' );
    verify( $blockers['export_complete'] && 3 === $blockers['included'] && 4 === $blockers['findings_scanned'] && array(201,203,204) === array_column($blockers['findings'],'entity_id'), 'complete blockers include mixed, review and unavailable, exclude safe-only' );
    verify( array(false) === array_column($blockers['findings'][0]['local_enrichment']['proposals'],'approval_eligible'), 'mixed blocker never repeats safe candidate' );
    verify( array(201,203) === Export_Store::pending_window($local_report,'all')['ids'], 'AI models span all unresolved rules but exclude unavailable sources' );
    $local_report['finding_count'] = 5;
    ob_start();
    Export_Store::stream_blockers($local_report);
    $bad_blockers = json_decode(ob_get_clean(),true);
    verify( false === $bad_blockers['export_complete'], 'corrupt report is never marked complete' );
    verify( array() === Export_Store::pending_window($local_report,'product_local_attributes')['ids'], 'incomplete spool fails closed for correction model' );
} finally {
    if ( is_file($group_path) ) { unlink($group_path); }
    rmdir(dirname($group_path)); rmdir(dirname(dirname($group_path)));
}
$approved_job = $job;
$approved_job['id'] = 'approved-partial';
$approved_job['approved_audit_run'] = 'original-audit';
$prior_report = Runner::report('products');
verify( ! Runner::publish_combined($approved_job) && $prior_report === Runner::report('products'), 'partial approvals never supersede original source audit' );
