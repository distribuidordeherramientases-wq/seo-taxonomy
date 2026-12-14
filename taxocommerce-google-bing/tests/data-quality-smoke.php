<?php
/** Standalone data collection and quality regressions; no WP, API or order writes. */
define( 'ABSPATH', __DIR__ );
function __( $text, $domain = '' ) { return $text; }
function get_option( $key, $fallback = array() ) { return $GLOBALS['quality_options'][$key] ?? $fallback; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['quality_options'][$key] = $value; return true; }
require dirname( __DIR__ ) . '/includes/class-taxocommerce-insights-data-quality.php';
function quality_assert( $condition, $label ) {
    if ( ! $condition ) throw new RuntimeException( $label );
}
$class = 'TaxoCommerce_Insights_Data_Quality';
quality_assert( '' === $class::date( '2026-02-30' ), 'invalid dates rejected' );
quality_assert( 'skip' === $class::assessment( array() )['status'], 'unknown does not pass' );
quality_assert( 'skip' === $class::assessment( array( 'state'=>'ok', 'observed_at'=>100 ), 1000000 )['status'], 'old evidence does not pass' );
quality_assert( 'fail' === $class::assessment( array( 'state'=>'partial', 'observed_at'=>100 ), 101 )['status'], 'partial is not pass' );
quality_assert( 'skip' === $class::assessment( array( 'state'=>'ok', 'observed_at'=>100 ), 101 )['status'], 'missing window cannot pass' );
$now = strtotime( '2026-11-29 12:00:00 UTC' );
$recent = array( 'state'=>'ok', 'observed_at'=>$now-60, 'period'=>array( 'start'=>'2026-11-01', 'end'=>'2026-11-28' ) );
quality_assert( 'pass' === $class::assessment( $recent, $now )['status'], 'valid recent collection passes' );
quality_assert( 'period_end_only' === $class::capture_metadata( $recent, $now )['freshness_basis'], 'window is not last observed data date' );
quality_assert( null === $class::capture_metadata( $recent, $now )['complete'], 'capture is not proof of coverage' );
$future = $recent;
$future['observed_at'] = $now + 1;
quality_assert( 'fail' === $class::assessment( $future, $now )['status'], 'future capture cannot pass' );
$future = $recent;
$future['period']['end'] = '2026-11-30';
quality_assert( 'invalid' === $class::capture_metadata( $future, $now )['freshness'], 'future window invalid' );
$invalid = $recent;
$invalid['latest_date'] = '2026-10-31';
quality_assert( 'invalid' === $class::capture_metadata( $invalid, $now )['freshness'], 'latest date outside period rejected' );
$historic = $recent;
$historic['period'] = array( 'start'=>'2026-09-01', 'end'=>'2026-09-28' );
quality_assert( 'stale' === $class::capture_metadata( $historic, $now )['freshness'] && 'skip' === $class::assessment( $historic, $now )['status'], 'recently retrieved historical report cannot prove freshness' );
quality_assert( ! $class::ga4_response_valid( array(), array('sessions') ), 'malformed response rejected' );
quality_assert( $class::ga4_response_valid( array('metricHeaders'=>array(array('name'=>'sessions'))), array('sessions') ), 'valid empty report is not malformed' );
quality_assert( ! $class::ga4_response_valid( array('metricHeaders'=>array(array('name'=>'sessions')), 'rows'=>array(array('metricValues'=>array()))), array('sessions') ), 'missing values rejected' );
$period = array('start'=>'2026-10-30','end'=>'2026-11-26');
$ga = array('state'=>'ok','period'=>$period,'metrics'=>array('sessions'=>310,'purchases'=>3),'channel_sessions'=>310,
    'funnel'=>array('begin_checkout'=>15,'add_shipping_info'=>0,'add_payment_info'=>3,'purchase'=>3),
    'chatgpt'=>array('sessions'=>151,'purchases'=>null));
$findings = array_column( $class::compare($ga,array('start'=>'2026-10-28','end'=>'2026-11-24'),array('available'=>true,'paid_status'=>2)), 'state', 'code' );
quality_assert( 'unavailable' === $findings['periods'], 'different periods not compared' );
quality_assert( 'ok' === $findings['session_totals'], 'sessions reconcile' );
quality_assert( 'review' === $findings['funnel_events'], 'missing shipping flagged without claiming a defect' );
quality_assert( 'review' === $findings['woocommerce'], 'paid-order discrepancy flagged' );
quality_assert( 'unavailable' === $findings['chatgpt_attribution'], 'missing conversion is not zero' );
$ga['chatgpt']['purchases'] = 0;
$findings = array_column($class::compare($ga,$period,array('available'=>false)), 'state', 'code');
quality_assert( 'ok' === $findings['chatgpt_attribution'] && 'unavailable' === $findings['woocommerce'], 'measured zero distinct from unavailable orders' );
$class::record_ga4(array('available'=>true,'period'=>array_merge($period,array('days'=>28)), 'sessions'=>310, 'purchases'=>3, 'funnel'=>array('purchase'=>3), 'errors'=>array('events'=>'SECRET'), 'chatgpt'=>array('sessions'=>151,'purchases'=>0)));
$evidence = $class::evidence('ga4_28');
quality_assert( 'partial' === $evidence['state'] && null === $evidence['funnel']['purchase'] && false === strpos(json_encode($evidence),'SECRET'), 'partial capture and no raw error leakage' );

// Exercise the actual existing provider snapshot, not just fabricated evidence.
define('MINUTE_IN_SECONDS', 60);
define('DAY_IN_SECONDS', 86400);
class WP_Error {
    private $message;
    public function __construct($code, $message) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error($value) { return $value instanceof WP_Error; }
function wp_timezone() { return new DateTimeZone('UTC'); }
function seo_analista_days($days) { return (int) $days; }
function get_current_blog_id() { return 1; }
function get_transient($key) { return $GLOBALS['quality_cache'][$key] ?? false; }
function set_transient($key, $value, $ttl) { $GLOBALS['quality_cache'][$key] = $value; }
function remove_accents($text) { return $text; }
function absint($value) { return abs((int) $value); }
function sanitize_key($key) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $key)); }
function home_url($path = '/') { return 'https://example.test' . $path; }
function wp_parse_args($args, $defaults) { return array_merge($defaults, $args); }
function esc_url_raw($url) { return $url; }
function apply_filters($hook, $value) { return $value; }
function seo_google_analytics_run_report($request) {
    $GLOBALS['quality_api_calls'] = ($GLOBALS['quality_api_calls'] ?? 0) + 1;
    $dims = array_column($request['dimensions'] ?? array(), 'name');
    $kind = $dims[0] ?? 'summary';
    $response = array(
        'metricHeaders'=>$request['metrics'],
        'dimensionHeaders'=>$request['dimensions'] ?? array(),
        'metadata'=>array('timeZone'=>'Europe/Madrid','currencyCode'=>'EUR'),
    );
    if (count($request['dateRanges']) === 2) {
        $response['dimensionHeaders'][] = array('name'=>'dateRange');
        $v = array('310','280','200','190','62','9300','700','90','3','125.50');
        $v_previous = array('300','270','190','120','40','3000','400','60','2','90');
        $label = 'newVsReturning' === $kind ? 'returning' : ('sessionSourceMedium' === $kind ? 'chatgpt.com / ai-assistant' : 'Spain');
        $prefix = 'summary' === $kind ? array() : array($label);
        $values = array(array(array_merge($prefix,array('current')),$v),array(array_merge($prefix,array('previous')),$v_previous));
    } elseif ('summary' === $kind) {
        $values = array(array(array(), array('310','280','700','3','125.50')));
    } elseif ('date' === $kind) {
        $values = array(array(array(str_replace('-', '', $request['dateRanges'][0]['endDate'])), array('10')));
    } elseif ('eventName' === $kind) {
        if (!empty($GLOBALS['quality_bad_events'])) return array('rows'=>array());
        $values = array(array(array('view_item'), array('50')), array(array('begin_checkout'), array('15')));
    } elseif ('sessionSourceMedium' === $kind) {
        $values = array(array(array('chatgpt.com / ai-assistant'), array('151','130')), array(array('google / organic'), array('159','150')));
    } else {
        $values = array();
    }
    $response['rows'] = array_map(static function($row) {
        return array(
            'dimensionValues'=>array_map(static function($v) { return array('value'=>$v); }, $row[0]),
            'metricValues'=>array_map(static function($v) { return array('value'=>$v); }, $row[1]),
        );
    }, $values);
    $response['rowCount'] = count($values);
    if ('sessionSourceMedium' === $kind && !empty($GLOBALS['quality_partial_sources'])) $response['rowCount'] = 120;
    return $response;
}
require dirname(__DIR__) . '/includes/analysis/analista-fuentes.php';
require dirname(__DIR__) . '/includes/analysis/analista-bing.php';
require dirname(__DIR__) . '/includes/analysis/analista-validacion.php';
$snapshot = seo_analista_ga4_snapshot(90);
$evidence = $class::evidence('ga4_90');
quality_assert(10 === $GLOBALS['quality_api_calls'], 'six existing and four bounded audience GA4 requests');
$audience = $snapshot['audience_quality'];
quality_assert($audience['available'] && 90.0 === $audience['sections']['summary']['rows']['current']['total']['scrolled_users'], 'scroll users exported');
quality_assert(30.0 === $audience['sections']['summary']['rows']['current']['total']['average_engagement_seconds_per_session'], 'engagement divided by sessions');
quality_assert(62.0 === $audience['sections']['summary']['rows']['current']['total']['average_session_seconds'], 'provider duration preserved');
quality_assert(280.0 === $audience['sections']['summary']['rows']['current']['total']['returning_users'], 'returning cohort not inferred by subtraction');
quality_assert(40.0 === $audience['sections']['summary']['rows']['previous']['total']['average_session_seconds'], 'previous period distinct');
quality_assert(10 === $GLOBALS['quality_api_calls'] && $audience === TaxoCommerce_Insights_Audience_Quality::collect($snapshot['period']['start'],$snapshot['period']['end']) && 10 === $GLOBALS['quality_api_calls'], 'shared quality cache');
quality_assert('unavailable' === TaxoCommerce_Insights_Audience_Quality::parse(array(), '')['state'], 'malformed audience response unavailable');
quality_assert(true === $snapshot['available'] && 'ok' === $evidence['state'] && 310.0 === $evidence['metrics']['sessions'], 'real snapshot records current capture');
quality_assert('Europe/Madrid' === $evidence['timezone'] && 'EUR' === $evidence['metrics']['currency'], 'provider timezone and currency retained');
quality_assert(151.0 === $evidence['chatgpt']['sessions'] && null === $evidence['chatgpt']['purchases'], 'identifiable AI traffic without invented purchases');
quality_assert(0 === $snapshot['funnel']['purchase'] && 3 === $snapshot['purchases'], 'purchase event not substituted by ecommercePurchases');
quality_assert($snapshot === seo_analista_ga4_snapshot(90) && 10 === $GLOBALS['quality_api_calls'], 'cache reuses unchanged responses');
quality_assert($evidence === $class::evidence('ga4_90'), 'cache hit does not rewrite evidence');
seo_analista_ga4_snapshot(90, '2026-01-10');
quality_assert(20 === $GLOBALS['quality_api_calls'] && $evidence === $class::evidence('ga4_90'), 'historic windows cannot overwrite current evidence');
$GLOBALS['quality_cache'] = array();
$GLOBALS['quality_bad_events'] = true;
$GLOBALS['quality_partial_sources'] = true;
$partial = seo_analista_ga4_snapshot(90);
$evidence = $class::evidence('ga4_90');
quality_assert(30 === $GLOBALS['quality_api_calls'], 'partial result no retries or extra calls');
quality_assert(null === $partial['funnel']['purchase'] && 'partial' === $evidence['state'], 'failed event response not zero');
quality_assert(null === $evidence['channel_sessions'] && null === $evidence['chatgpt']['sessions'], 'limited rows cannot prove total sessions');
$bing = seo_analista_bing_snapshot(90);
quality_assert(false === $bing['available'] && null === $bing['traffic']['clicks'] && null === $bing['crawl']['in_index'], 'unconfigured Bing not zero');
quality_assert('unavailable' === $class::evidence('bing_analyst')['state'], 'Bing captured as unavailable');
$complete = array('source'=>'gsc_property_web_final','days_available'=>90,'days_expected'=>90);
$partial = array('source'=>'query_page_partial','days_available'=>60,'days_expected'=>90);
quality_assert(true === $class::comparison_coverage(array('current'=>$complete,'previous'=>$complete))['comparable'], 'complete equal GSC periods comparable');
quality_assert(false === $class::comparison_coverage(array('current'=>$complete,'previous'=>$partial))['comparable'], '90 versus 60 days cannot compare');
quality_assert(false === $class::comparison_coverage(array())['comparable'], 'unknown periods cannot compare');
$validation = array('target'=>array('url'=>home_url('/test/'),'resolved'=>true));
$gate = array('state'=>'READY','bucket'=>'HACER_AHORA');
$row = array('query'=>'test');
foreach (array('REVISAR_META','MEJORAR_COBERTURA','MEJORAR_FICHA','ACTUALIZAR_CONTENIDO','revisar_enlazado') as $type) {
    $action = seo_analista_action_execution_profile(array('type'=>$type,'owner'=>'Editor'), $row, $validation, $gate);
    quality_assert($action['executable'] && '' !== $action['verb'] && '' !== $action['object'] && strtoupper($type) === $action['type'], 'valid action contract ' . $type);
}
foreach (array('VIGILAR','ESPERAR_DATOS','INVESTIGAR_COBERTURA','CORREGIR_ASOCIACION','CREAR_POST','REVISAR_OFERTA_PRECIO','UNKNOWN') as $type) {
    $action = seo_analista_action_execution_profile(array('type'=>$type,'owner'=>'Editor'), $row, $validation, $gate);
    quality_assert(false === $action['executable'], 'not executable: ' . $type);
}
$action = seo_analista_action_execution_profile(array('type'=>'REVISAR_META','owner'=>'Editor','verb'=>''), $row, $validation, $gate);
quality_assert(false === $action['executable'], 'explicit missing verb cannot pass');
$action = seo_analista_action_execution_profile(array('type'=>'REVISAR_META','owner'=>'Editor'), $row, $validation, array('state'=>'BLOCKED'));
quality_assert(false === $action['executable'], 'blocked action cannot pass');
$measure = seo_analista_measurement_for_primary_action(array('type'=>'REVISAR_META'), $row);
quality_assert(false !== strpos($measure[0], 'CTR'), 'measurement uses normalized action type');
// A saved download must belong to the configured connection and exact period.
if ( ! class_exists( 'TaxoCommerce_Google_Bing_Connections', false ) ) {
    class TaxoCommerce_Google_Bing_Connections {
        public static function report_connection_signature( $source ) {
            return $GLOBALS['quality_signatures'][$source] ?? '';
        }
    }
}
if ( ! class_exists( 'TaxoCommerce_Google_Bing_Reports', false ) ) {
    class TaxoCommerce_Google_Bing_Reports {
        public static function get_saved_snapshot( $source, $start, $end ) {
            return $GLOBALS['quality_saved'][$source] ?? null;
        }
    }
}
$recent_period = array( 'start' => gmdate( 'Y-m-d', time() - 28 * 86400 ), 'end' => gmdate( 'Y-m-d', time() - 86400 ) );
$GLOBALS['quality_signatures']['analytics'] = 'property-a';
$class::record_manual( 'analytics', $recent_period, true, true );
$GLOBALS['quality_saved']['analytics'] = array( 'current' => $recent_period, 'connection_signature' => 'property-a' );
quality_assert( 'pass' === $class::manual_check( 'analytics' )['status'], 'manual download exact period and current connection' );
$GLOBALS['quality_saved']['analytics']['current']['end'] = gmdate( 'Y-m-d', time() - 2 * 86400 );
quality_assert( 'fail' === $class::manual_check( 'analytics' )['status'], 'wrong saved period cannot certify capture' );
$GLOBALS['quality_saved']['analytics']['current'] = $recent_period;
$GLOBALS['quality_saved']['analytics']['connection_signature'] = 'property-b';
quality_assert( 'fail' === $class::manual_check( 'analytics' )['status'], 'wrong saved signature cannot certify capture' );
$GLOBALS['quality_signatures']['analytics'] = 'property-b';
quality_assert( 'skip' === $class::manual_check( 'analytics' )['status'], 'changed connection invalidates old evidence' );
$GLOBALS['quality_signatures']['analytics'] = '';
$class::record_manual( 'analytics', $recent_period, true, true );
quality_assert( array() === $class::evidence( 'manual_analytics' ), 'empty connection signature cannot certify a successful capture' );

echo "Insights data quality smoke: OK; live adapter fixture, six calls, cache, incomplete periods, Bing and action contracts.\n";

