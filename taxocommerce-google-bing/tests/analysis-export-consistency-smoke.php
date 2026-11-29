<?php
/**
 * Real chunked JSON worker + builder with bounded in-memory source fixtures.
 * No WordPress installation, external calls or persistent test data.
 */
define( 'ABSPATH', __DIR__ );
function __( $message, $domain = '' ) { return $message; }
function add_action( $name, $callback ) {}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function check_ajax_referer( $action, $field ) {}
function get_current_user_id() { return 1; }
function get_option( $key, $default = false ) { return $GLOBALS['export_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['export_options'][$key] = $value; return true; }
function delete_option( $key ) { unset( $GLOBALS['export_options'][$key] ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function get_temp_dir() { return sys_get_temp_dir() . DIRECTORY_SEPARATOR; }
function wp_delete_file( $file ) { unlink( $file ); }
function wp_generate_password( $length, $special = true, $extra = false ) { return str_repeat( 'a', $length ); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function admin_url( $path ) { return home_url( '/wp-admin/' . $path ); }
function wp_create_nonce( $action ) { return 'nonce'; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
class Export_Consistency_Response extends RuntimeException {
    public $data;
    public function __construct( $data ) { parent::__construct( 'response' ); $this->data = $data; }
}
function wp_send_json_success( $data ) { throw new Export_Consistency_Response( $data ); }
function wp_send_json_error( $data, $status = 500 ) { throw new RuntimeException( $status . ': ' . json_encode( $data ) ); }
function must_pass( $condition, $message ) {
    if ( ! $condition ) throw new RuntimeException( $message );
}
function seo_analista_days( $days ) { return in_array( (int) $days, array( 28, 60, 90 ), true ) ? (int) $days : 28; }
function seo_analista_resolve_property_id() { return 'sc-domain:example.test'; }
function seo_analista_is_ready() { return true; }
function seo_analista_period( $property, $days ) {
    return array( 'days'=>$days, 'date_from'=>'2026-10-30', 'date_to'=>'2026-11-26', 'previous_date_from'=>'2026-10-02', 'previous_date_to'=>'2026-10-29' );
}
function seo_analista_get_data( $days ) {
    $GLOBALS['data_calls']++;
    return array(
        'ready'=>true, 'period'=>seo_analista_period( 'fixture', $days ),
        'current'=>array('source'=>'gsc_property_web_final','days_available'=>28,'days_expected'=>28,'clicks'=>5),
        'previous'=>array('source'=>'query_page_partial','days_available'=>17,'days_expected'=>28,'clicks'=>0),
        'queries'=>array(), 'previous_queries'=>array(), 'pages'=>array(),
    );
}
function taxocommerce_insights_gsc_trend_health( $property, $days ) {
    $GLOBALS['health_calls']++;
    return array( 'sql_date'=>'2026-11-26', 'snapshot_date'=>'2026-11-26', 'finalized_date'=>'2026-11-26', 'snapshot_rows'=>array() );
}
function seo_analista_rows_map( $rows, $key ) { return array(); }
function seo_analista_distribution( $rows ) { return array(); }
function seo_analista_google_snapshot( $days, $refresh = false ) {
    return array( 'ga4'=>array( 'available'=>true, 'sessions'=>0, 'purchases'=>null ) );
}
function seo_analista_decision_plan( $days, $limit ) {
    $GLOBALS['plan_calls']++;
    return array( array( 'task_id'=>'fixture', 'generation'=>$GLOBALS['plan_calls'], 'metrics'=>array('clicks'=>0,'position'=>null) ) );
}
function seo_analista_plan_summary( $plan ) { return array( 'total'=>count($plan), 'generation'=>$plan[0]['generation'] ?? null ); }
function seo_analista_competition_snapshot( $limit ) { return array(); }
function seo_analista_internal_search_snapshot( $days, $limit ) { return array(); }
function seo_analista_supplier_snapshot( $limit ) { return array(); }
function seo_analista_market_signals( $limit ) { return array(); }
function seo_analista_catalog_guidance( $days, $limit ) { return array(); }
function seo_analista_google_source_health( $days ) { return array(); }
function seo_analista_catalog_structure_snapshot( $pages ) { return array(); }
function seo_analista_tracked_keyword_snapshot( $rows, $previous ) { return array(); }
function seo_analista_bing_snapshot( $days, $limit ) {
    return array( 'available'=>false, 'traffic'=>array('clicks'=>null,'impressions'=>null) );
}
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/analysis/analista-evolucion.php';
require $root . '/includes/analysis/analista-json.php';
require $root . '/includes/analysis/analista-chunked-export.php';
$GLOBALS['data_calls'] = 0;
$GLOBALS['plan_calls'] = 0;
$GLOBALS['health_calls'] = 0;
$meta = seo_analista_build_json_export( 28, 'meta' );
must_pass( 0 === $GLOBALS['data_calls'] && 1 === $GLOBALS['health_calls'], 'metadata only checks dates and GSC health' );
must_pass( '2026-11-26' === $meta['period']['date_to'], 'metadata retains exact period' );
$summary = seo_analista_build_json_export( 28, 'donde_estamos' );
must_pass( 1 === $GLOBALS['data_calls'], 'summary and evolution use one GSC dataset' );
must_pass( false === $summary['comparison_quality']['comparable'], 'incomplete previous period cannot compare' );
must_pass( array_key_exists('improved',$summary['movement']) && null === $summary['movement']['improved'], 'unavailable movement kept in JSON' );
must_pass( 0 === $summary['ga4']['sessions'] && array_key_exists('purchases',$summary['ga4']) && null === $summary['ga4']['purchases'], 'measured zero and explicit null distinct' );
$before = $GLOBALS['data_calls'];
seo_analista_evolution_snapshot( 28, array() );
must_pass( $before === $GLOBALS['data_calls'], 'empty supplied dataset does not trigger requery' );
seo_analista_evolution_snapshot( 28 );
must_pass( $before + 1 === $GLOBALS['data_calls'], 'legacy evolution call still loads data' );
$health_before = $GLOBALS['health_calls'];
$bing = seo_analista_build_json_export( 28, 'comparacion', 'bing' );
must_pass( $health_before === $GLOBALS['health_calls'], 'unrelated fragments skip GSC metadata calculation' );
must_pass( array_key_exists('clicks',$bing['traffic']) && null === $bing['traffic']['clicks'], 'Bing unavailable preserved' );
$deep = 'discard';
for ( $i = 0; $i < 12; $i++ ) $deep = array( 'nested'=>$deep );
$clean = seo_analista_json_clean_value( array( 'zero'=>0, 'missing'=>null, 'deep'=>$deep ) );
must_pass( array_key_exists('missing',$clean) && null === $clean['missing'] && 0 === $clean['zero'], 'cleaner preserves real null and zero' );
must_pass( false === strpos( json_encode($clean), 'discard' ), 'depth limit remains intact' );

function run_export_operation( $post ) {
    $_POST = $post;
    try { TaxoCommerce_Insights_Chunked_Export::ajax(); }
    catch ( Export_Consistency_Response $response ) { return $response->data; }
    throw new RuntimeException( 'Missing AJAX response' );
}
function run_export_layout( $legacy ) {
    $GLOBALS['plan_calls'] = 0;
    $state = run_export_operation( array( 'op'=>'start','days'=>28,'speed'=>3 ) );
    $key = 'tgb_chunked_json_1';
    $file = get_option($key)['file'];
    try {
        if ( $legacy ) {
            // Simulate an export already started by the previous plugin version.
            unset( $GLOBALS['export_options'][$key]['layout'] );
            $state = run_export_operation( array( 'op'=>'status' ) );
        }
        $total = $legacy ? 22 : 21;
        must_pass( $total === $state['total'], 'layout-specific progress total' );
        for ( $i = 0; $i < $total; $i++ ) {
            $state = run_export_operation( array( 'op'=>'step','job'=>$state['id'] ) );
            must_pass( $i+1 === $state['done'] && $total === $state['total'], 'one fragment per request' );
        }
        must_pass( ! empty($state['complete']) && ! empty($state['download_url']), 'complete downloadable JSON' );
        $json = file_get_contents( $file );
        $report = json_decode( $json, true );
        must_pass( JSON_ERROR_NONE === json_last_error() && is_array($report), 'assembled JSON valid' );
        foreach ( array('schema','site','period','donde_estamos','directrices','comparacion','estrategia','campanas','arquitectura','hacia_donde_vamos','sources','operational_health','calidad_datos','privacy') as $field ) {
            must_pass( array_key_exists($field,$report), 'preserved top-level field: ' . $field );
        }
        must_pass( 9 === $report['schema']['version'] && isset($report['estrategia']['validation']), 'same public schema and strategy validation' );
        must_pass( 1 === substr_count($json,'"hacia_donde_vamos":'), 'projection only emitted once' );
        must_pass( ($legacy ? 2 : 1) === $GLOBALS['plan_calls'], 'no redundant new plan calculation' );
        if ( ! $legacy ) {
            must_pass( $report['estrategia']['plan_accion'] === $report['hacia_donde_vamos']['plan'], 'identical plan rows' );
            must_pass( $report['estrategia']['summary'] === $report['hacia_donde_vamos']['summary'], 'identical plan summary' );
        }
        must_pass( array_key_exists('clicks',$report['comparacion']['bing']['traffic']) && null === $report['comparacion']['bing']['traffic']['clicks'], 'null survives complete export' );
    } finally {
        run_export_operation( array( 'op'=>'cancel','job'=>$state['id'] ) );
        must_pass( ! file_exists($file) && ! file_exists($file . '.lock'), 'private temporary files removed' );
    }
}
run_export_layout( false );
run_export_layout( true );
echo "Insights export consistency: metadata, one GSC dataset, nulls, one action plan, 21/22-step JSON and cleanup OK.\n";
