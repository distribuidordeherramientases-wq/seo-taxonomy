<?php
/**
 * Standalone regression: the Insights AJAX action unifies commercial advice,
 * evidence-based GEO and the historical roadmap, with one decision-plan call.
 * No WordPress installation or network access is required.
 */
define( 'ABSPATH', __DIR__ );
define( 'SEO_ANALISTA_VERSION', '3.9.0' );
define( 'DAY_IN_SECONDS', 86400 );
class Insights_Stop_Response extends Exception {}
$without_legacy = in_array( '--without-legacy', $argv, true );
$without_dispatcher = in_array( '--without-dispatcher', $argv, true );
$missing_builder = in_array( '--missing-competition-builder', $argv, true );
set_error_handler( static function ( $severity, $message, $file, $line ) { throw new ErrorException( $message, 0, $severity, $file, $line ); } );
$GLOBALS['invocations'] = array(
    'decision_plan' => 0, 'directrices' => 0, 'roadmap' => 0,
    'geo' => 0, 'google_snapshot' => 0, 'other' => 0, 'competition' => 0, 'indicators' => 0,
);
function insights_check( $condition, $description ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL unified Analysis: ' . $description . PHP_EOL );
        exit( 1 );
    }
}
function current_user_can( $capability ) { return 'manage_options' === $capability; }
function check_ajax_referer( $action, $query_arg ) {
    insights_check( 'taxocommerce_insights_analysis' === $action, 'Insights nonce' );
    insights_check( 'nonce' === $query_arg, 'nonce field' );
}
function sanitize_key( $value ) { return preg_replace( '/[^a-z_]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
$GLOBALS['mock_options'] = array();
$GLOBALS['last_autoload'] = null;
function get_option( $name, $fallback = false ) { return $GLOBALS['mock_options'][ $name ] ?? $fallback; }
function update_option( $name, $value, $autoload = null ) {
    $GLOBALS['mock_options'][ $name ] = $value;
    $GLOBALS['last_autoload'] = $autoload;
    return true;
}
function wp_date( $format, $timestamp ) { return gmdate( $format, $timestamp ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
// Match WordPress: wp_nonce_url() returns an HTML-escaped URL, which is
// invalid if injected directly by JavaScript .attr('href', rawAjaxUrl).
function wp_nonce_url( $url, $action ) { return $url . '&amp;_wpnonce=' . rawurlencode( $action ); }
function wp_create_nonce( $action ) { return 'test_nonce_' . $action; }
function sanitize_text_field( $value ) { return strip_tags( (string) $value ); }
function wp_strip_all_tags( $html ) { return strip_tags( (string) $html ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain ) { return esc_html( $value ); }
function __( $value, $domain ) { return $value; }
function number_format_i18n( $value, $decimals = 0 ) { return number_format( (float) $value, $decimals ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function seo_analista_content_work( $days, $limit, &$context, $scope = 'content' ) { $context = array(); return array(); }
function wp_send_json_success( $payload ) {
    $GLOBALS['last_response'] = array( 'success' => true, 'data' => $payload );
    throw new Insights_Stop_Response();
}
function wp_send_json_error( $payload, $status ) {
    $GLOBALS['last_response'] = array( 'success' => false, 'status' => $status, 'data' => $payload );
    throw new Insights_Stop_Response();
}
function wp_remote_get() { throw new RuntimeException( 'Unexpected remote request' ); }
function wp_remote_post() { throw new RuntimeException( 'Unexpected remote request' ); }
if ( ! $without_legacy ) {
if ( ! $without_dispatcher ) {
function seo_analista_lazy_reports() {
    return array(
        'directrices' => array( 'label' => 'Qué hacer', 'description' => 'Comercial' ),
        'trabajo' => array( 'label' => 'Plan de acción', 'description' => 'Cartera' ),
        'resumen' => array( 'label' => 'Resumen', 'description' => 'Fuentes' ),
        'competencia' => array( 'label' => 'Competencia', 'description' => 'Mercado' ),
    );
}
function seo_analista_lazy_render_partial( $report, $days ) {
    if ( 'directrices' === $report ) {
        $GLOBALS['invocations']['directrices']++;
        echo '<section><h2>Qué hacer para vender más</h2><p>Diagnóstico comercial histórico</p></section>';
    } else {
        $GLOBALS['invocations']['other']++;
        echo '<section>Informe especializado ' . esc_html( $report ) . '</section>';
    }
}
}
function insights_mock_legacy_renderer( $report, $days ) {
    $GLOBALS['invocations']['other']++;
    echo '<section>Informe especializado ' . esc_html( $report ) . '</section>';
}
function seo_analista_lazy_render_summary( $days ) { insights_mock_legacy_renderer( 'resumen', $days ); }
function seo_analista_lazy_render_search_console( $days ) { insights_mock_legacy_renderer( 'search_console', $days ); }
function seo_analista_render_structure_view( $days ) { insights_mock_legacy_renderer( 'estructura', $days ); }
function seo_analista_lazy_render_catalog( $days ) { insights_mock_legacy_renderer( 'catalogo', $days ); }
function seo_analista_render_trends_view( $days ) { insights_mock_legacy_renderer( 'tendencias', $days ); }
function seo_analista_lazy_render_suppliers( $days ) { insights_mock_legacy_renderer( 'proveedores', $days ); }
function seo_analista_lazy_render_sources( $days ) { insights_mock_legacy_renderer( 'fuentes', $days ); }
}
// The one-click Competition report introduced in Insights 1.1.54 builds
// and saves before rendering. Stub its owned helpers in this offline test.
if ( ! $missing_builder ) {
function taxocommerce_insights_competitive_build_report( $days ) {
    return array(
        'schema' => array( 'name' => 'seo_analista_competitive_report', 'version' => 2 ),
        'period_days' => in_array( (int) $days, array( 28, 90 ), true ) ? (int) $days : 28,
        'opportunities' => array(),
    );
}
}
function taxocommerce_insights_competitive_save_report( $report ) {
    $GLOBALS['mock_options']['taxocommerce_insights_competitive_report_v2'] = $report;
    return true;
}
function taxocommerce_insights_competitive_render_panel( $days, $report = null ) {
    insights_check( is_array( $report ) && $GLOBALS['mock_options']['taxocommerce_insights_competitive_report_v2'] === $report, 'renderer receives exact saved competition payload' );
    $GLOBALS['invocations']['competition']++;
    echo '<section><h2>Inteligencia competitiva · fuentes oficiales</h2><p>Mercado sin scrapers</p></section>';
}
function seo_analista_decision_plan( $days, $limit ) {
    $GLOBALS['invocations']['decision_plan']++;
    insights_check( 40 === $limit, 'full portfolio limit preserved' );
    return array( array( 'work_bucket' => 'INVESTIGAR', 'topic' => 'Prueba', 'reason' => 'Datos insuficientes', 'issues' => array( 'Sin asociación fiable' ), 'recommended_changes' => array( 'Revisar la asociación' ) ) );
}
function seo_analista_google_snapshot( $days, $refresh ) {
    $GLOBALS['invocations']['google_snapshot']++;
    insights_check( false === $refresh, 'read-only GA4 snapshot' );
    return array( 'ga4' => array(
        'available' => true,
        'period' => array( 'start' => '2026-10-15' ),
        'traffic_quality' => array( 'ai_sessions' => 5 ),
        'sources' => array( array( 'channel' => 'ai', 'source_medium' => 'chatgpt.com / referral', 'sessions' => 5 ) ),
        'sessions' => 100, 'purchases' => 2,
    ) );
}
function seo_analista_ga4_snapshot( $days, $end_date = '' ) {
    insights_check( '2026-10-14' === $end_date, 'preceding equal-length GA4 period' );
    return array( 'available' => true, 'traffic_quality' => array( 'ai_sessions' => 2 ) );
}
function seo_analista_get_data( $days ) {
    return array(
        'queries' => array( array( 'query_text' => 'grapadoras', 'impressions' => 40, 'clicks' => 2, 'position' => 8 ) ),
        'previous_queries' => array( array( 'query_text' => 'grapadoras', 'impressions' => 15 ) ),
    );
}
function seo_analista_normalize_text( $text ) { return strtolower( trim( $text ) ); }
function seo_analista_query_is_actionable( $query ) { return true; }
function taxocommerce_google_bing_geo_render_summary( $days, array $ga4 = array(), $plan = null ) {
    $GLOBALS['invocations']['geo']++;
    insights_check( is_array( $plan ) && 1 === count( $plan ), 'GEO receives same decision portfolio' );
    insights_check( 3 === $ga4['traffic_quality']['ai_sessions'], 'GA4 snapshot reused' );
    echo '<section>Hasta cinco mejoras prioritarias verificables</section>';
}
function seo_analista_plan_consistency_report( $plan ) {
    return array( 'ok' => false, 'issues' => array( array( 'code' => 'TEST' ) ) );
}
function seo_analista_task_contract( $row ) { return array( 'task_id' => 'task-example', 'final_bucket' => $row['work_bucket'], 'primary_action' => array( 'type' => 'INVESTIGAR', 'executable' => false ) ); }
function seo_analista_plan_summary( $plan ) {
    return array( 'investigar' => count( $plan ), 'hacer_ahora' => 0 );
}
function seo_analista_supplier_snapshot( $limit ) { return array( 'issues' => array() ); }
function seo_analista_internal_search_snapshot( $days, $limit ) { return array( 'gaps' => array() ); }
function seo_analista_render_roadmap( $plan, $summary, $suppliers, $search ) {
    $GLOBALS['invocations']['roadmap']++;
    insights_check( 0 === $summary['hacer_ahora'], 'do not fabricate executable tasks' );
    echo '<section>Plan conservado: ' . (int) $summary['investigar'] . ' para investigar</section>';
}
function add_action( $tag, $handler ) { return true; }

function taxocommerce_insights_indicators_build( $mode = 'week' ) {
    $GLOBALS['invocations']['indicators']++;
    insights_check( 'week' === $mode, 'calendar mode forwarded to indicator builder' );
    return array(
        'schema' => array( 'name' => 'taxocommerce-insights-indicadores', 'version' => 1 ),
        'generated_at' => gmdate( 'c' ),
        'period_mode' => $mode,
        'source_cutoffs' => array( 'gsc_latest_imported_date' => '2026-11-08' ),
        'periods' => array( array(
            'date_from' => '2026-11-02',
            'date_to' => '2026-11-08',
            'gsc' => array( 'source' => 'Google Search Console', 'metrics' => array( 'impressions' => 100 ) ),
            'ga4' => array( 'source' => 'Google Analytics 4', 'metrics' => array( 'sessions' => 20 ) ),
        ) ),
        'signals' => array( 'categories' => array(), 'queries' => array( array( 'query' => 'grapadoras' ) ) ),
    );
}
function taxocommerce_insights_indicators_render( array $report ) {
    echo '<section><h2>Indicadores para la acción</h2><p>2026-11-02 a 2026-11-08 · grapadoras</p></section>';
}

require dirname( __DIR__ ) . '/includes/analysis/analista-geo-bridge.php';

$reports = taxocommerce_google_bing_analysis_reports();
insights_check( 12 === count( $reports ) && isset( $reports['calidad_datos'], $reports['contenido'], $reports['navegacion'] ), 'all twelve Insights reports registered' );
if ( $without_legacy || $without_dispatcher ) {
    insights_check( ! function_exists( 'seo_analista_lazy_reports' ) && ! function_exists( 'seo_analista_lazy_render_partial' ), 'both legacy functions truly absent' );
}
insights_check( ! isset( $reports['trabajo'] ), 'duplicate work button remains absent' );
insights_check( 'Indicadores para la acción' === $reports['directrices']['label'], 'evidence report label replaces action plan' );

$_POST = array( 'report' => 'directrices', 'days' => '28', 'period_mode' => 'week' );
try {
    taxocommerce_insights_analysis_ajax();
} catch ( Insights_Stop_Response $stop ) {
}
$result = $GLOBALS['last_response'];
insights_check( true === $result['success'], 'market report response succeeds' );
$html = $result['data']['html'];
insights_check( false !== strpos( $html, 'Indicadores para la acción' ), 'observable indicators replace commercial action advice' );
insights_check( false !== strpos( $html, '2026-11-02' ), 'shared calendar dates displayed' );
insights_check( false === strpos( $html, 'Crear post' ), 'report does not prescribe content creation' );
insights_check( false !== strpos( $html, 'grapadoras' ), 'GSC demand opportunity included' );
insights_check( false === strpos( $html, 'Plan de acción incoherente' ), 'legacy entity audit gate not shown' );
$export = $result['data']['plan_export'] ?? array();
insights_check( 'taxocommerce-insights-indicadores' === (string) ( $export['schema']['name'] ?? '' ), 'evidence-only JSON schema' );
insights_check( 'week' === (string) ( $export['period_mode'] ?? '' ), 'calendar mode persisted' );
insights_check( 1 === count( (array) ( $export['periods'] ?? array() ) ), 'complete calendar period exported' );
insights_check( ! isset( $export['plan_accion'] ), 'no executable action plan exported' );
insights_check( 'Google Search Console' === (string) ( $export['periods'][0]['gsc']['source'] ?? '' ), 'source attribution preserved' );
insights_check( '2026-11-08' === ( $export['source_cutoffs']['gsc_latest_imported_date'] ?? '' ), 'cutoff retained for provenance' );
insights_check( 1 === $GLOBALS['invocations']['indicators'], 'new indicator builder runs once' );
$contract = $export['report_contract'];
insights_check( 1 === $contract['schema_version'] && 'consolidation' === $contract['layer'] && '' === $contract['data_path'], 'calendar contract references root payload' );
insights_check( null === $contract['period']['requested_days'] && 'week' === $contract['period']['effective_mode'] && '2026-11-02' === $contract['period']['windows'][0]['start'], 'calendar contract preserves actual dates' );
insights_check( false === $contract['reuse']['eligible'], 'calendar is not automatically reused' );
insights_check( 0 === $GLOBALS['invocations']['directrices'], 'legacy directrices renderer is skipped' );
insights_check( 0 === $GLOBALS['invocations']['decision_plan'], 'legacy editorial validation not executed' );
insights_check( 0 === $GLOBALS['invocations']['roadmap'], 'legacy editorial roadmap not executed' );
insights_check( 0 === $GLOBALS['invocations']['geo'], 'legacy GEO editorial selection not executed' );
insights_check( false === $GLOBALS['last_autoload'], 'latest market plan is never autoloaded' );
insights_check( $export === taxocommerce_insights_last_plan_export(), 'market plan stored for standalone download' );
insights_check( ! empty( $result['data']['plan_saved_at_display'] ), 'latest JSON date returned' );
insights_check( false !== strpos( taxocommerce_insights_plan_json_download_url(), 'admin-post.php?action=taxocommerce_insights_plan_json_download' ), 'signed download retained' );
// AJAX JSON must carry literal ampersands: HTML entities cannot be assigned
// directly to href with jQuery .attr(), or WordPress receives amp;_wpnonce.
$plan_url = taxocommerce_insights_plan_json_download_url();
insights_check( false === strpos( $plan_url, '&amp;' ) && false === strpos( $plan_url, '&#038;' ), 'plan URL uses raw query separators' );
parse_str( (string) parse_url( $plan_url, PHP_URL_QUERY ), $plan_params );
insights_check( 'test_nonce_taxocommerce_insights_plan_json_download' === ( $plan_params['_wpnonce'] ?? '' ), 'plan nonce parsed as _wpnonce' );
insights_check( 'taxocommerce_insights_plan_json_download' === ( $plan_params['action'] ?? '' ), 'plan download action preserved' );

// A stored legacy snapshot remains readable even if its renderer is unavailable.
if ( $without_legacy ) {
    $historical = array(
        'schema' => array( 'name' => 'taxocommerce-insights-report', 'version' => 1 ),
        'report' => 'resumen', 'period_days' => 60, 'generated_at' => '2026-11-28T10:00:00Z',
        'html' => '<section>Historical summary</section>', 'text' => 'Historical summary',
    );
    $GLOBALS['mock_options']['taxocommerce_insights_report_resumen_60'] = $historical;
    $_POST = array( 'report' => 'resumen', 'days' => '60' );
    try { taxocommerce_insights_analysis_ajax(); } catch ( Insights_Stop_Response $stop ) {}
    insights_check( 503 === $GLOBALS['last_response']['status'] && 'report_dependency_missing' === $GLOBALS['last_response']['data']['code'], 'missing legacy dependency fails individually' );
    insights_check( $historical === taxocommerce_insights_last_report_export( 'resumen', 60 ), 'historical snapshot unchanged and readable without legacy registry' );
} else {
$_POST = array( 'report' => 'resumen', 'days' => '60' );
try {
    taxocommerce_insights_analysis_ajax();
} catch ( Insights_Stop_Response $stop ) {
}
insights_check( true === $GLOBALS['last_response']['success'], 'specialist report still available' );
insights_check( 60 === taxocommerce_insights_last_report_export( 'resumen', 60 )['period_days'], 'specialist report saved' );
$presentation = taxocommerce_insights_last_report_export( 'resumen', 60 )['report_contract'];
insights_check( 'presentation_only' === $presentation['format'] && null === $presentation['data_path'] && array() === $presentation['period']['windows'] && false === $presentation['reuse']['eligible'], 'presentation-only cannot imply measured dates or reuse' );
$_POST = array( 'report' => 'resumen', 'days' => '60' );
try { taxocommerce_insights_analysis_ajax(); } catch ( Insights_Stop_Response $stop ) {}
// Report URL returned inside the AJAX JSON must be usable by the same
// session without an HTML entity decoding step.
$report_url = (string) ( $GLOBALS['last_response']['data']['report_download_url'] ?? '' );
insights_check( false !== $report_url && '' !== $report_url, 'AJAX supplies signed report URL' );
insights_check( false === strpos( $report_url, '&amp;' ) && false === strpos( $report_url, '&#038;' ), 'AJAX report URL contains no HTML entities' );
parse_str( (string) parse_url( $report_url, PHP_URL_QUERY ), $report_params );
insights_check( 'test_nonce_taxocommerce_insights_report_json_download' === ( $report_params['_wpnonce'] ?? '' ), 'report nonce parsed as _wpnonce' );
insights_check( 'resumen' === ( $report_params['report'] ?? '' ) && '60' === (string) ( $report_params['days'] ?? '' ), 'report and period preserved in download' );
insights_check( 'taxocommerce_insights_report_json_download' === ( $report_params['action'] ?? '' ), 'report download action preserved' );
insights_check( false !== strpos( $report_url, '&_wpnonce=' ), 'JavaScript href receives a literal ampersand before nonce' );
insights_check( ! isset( $GLOBALS['last_response']['data']['plan_export'] ), 'specialist report does not export market plan' );
insights_check( $export === taxocommerce_insights_last_plan_export(), 'specialist does not replace last market plan' );
insights_check( 0 === $GLOBALS['invocations']['decision_plan'], 'specialist report did not trigger editorial plan' );

}

// Simulate legacy monolith's generic renderer already loaded. Competition
// must use the Insights-owned callback and never emit historical SERP HTML.
$other_before = $GLOBALS['invocations']['other'];
$_POST = array( 'report' => 'competencia', 'days' => '60' );
try {
    taxocommerce_insights_analysis_ajax();
} catch ( Insights_Stop_Response $stop ) {
}
if ( $missing_builder ) {
    insights_check( 503 === $GLOBALS['last_response']['status'] && 'report_dependency_missing' === $GLOBALS['last_response']['data']['code'], 'missing native builder returns specific error' );
    insights_check( false !== strpos( $GLOBALS['last_response']['data']['message'], 'taxocommerce_insights_competitive_build_report' ), 'missing component identified' );
    insights_check( 0 === $GLOBALS['invocations']['competition'], 'no partial native execution' );
} else {
insights_check( true === $GLOBALS['last_response']['success'], 'competition response succeeds with monolith renderer present' );
insights_check( 1 === $GLOBALS['invocations']['competition'], 'Insights competition renderer executes exactly once' );
insights_check( $other_before === $GLOBALS['invocations']['other'], 'legacy renderer never executes for competition' );
insights_check( false !== strpos( $GLOBALS['last_response']['data']['html'], 'Inteligencia competitiva' ), 'new market report displayed' );
insights_check( false === strpos( $GLOBALS['last_response']['data']['html'], 'SerpApi/ScraperAPI' ), 'old SERP report not displayed' );
$competition = taxocommerce_insights_last_report_export( 'competencia', 60 );
insights_check( 60 === $competition['report_contract']['period']['requested_days'] && 28 === $competition['report_contract']['period']['effective_days'] && array() === $competition['report_contract']['period']['windows'], 'competition requested vs effective period, no fabricated dates' );

}

foreach ( array( 'contenido' => 'content_data', 'estructura' => 'structure_data', 'search_console' => 'search_console_data', 'catalogo' => 'catalog_data', 'tendencias' => 'trends_data', 'proveedores' => 'suppliers_data', 'fuentes' => 'sources_data', 'calidad_datos' => 'data_quality' ) as $native => $field ) {
    $_POST = array( 'report' => $native, 'days' => '28' );
    ob_start();
    try { taxocommerce_insights_analysis_ajax(); } catch ( Insights_Stop_Response $stop ) {}
    $output = ob_get_clean();
    insights_check( '' === $output && true === $GLOBALS['last_response']['success'], 'native route returns clean AJAX response: ' . $native );
    $stored = taxocommerce_insights_last_report_export( $native, 28 );
    insights_check( isset( $stored[$field] ) && isset( $stored['html'], $stored['text'] ), 'native structured and historical export fields preserved: ' . $native );
    if ( 'catalogo' === $native ) {
        insights_check( false === $stored[$field]['gsc_ready'] && null === $stored[$field]['scope']['current_pairs'], 'catalog source unavailable without fabricating zeros' );
    }
    if ( 'fuentes' === $native ) {
        insights_check( 'unverified' === $stored[$field]['sources']['ga4_analyst']['state'], 'source report uses only stored capture evidence' );
        insights_check( null === $stored[$field]['scheduler']['overdue'] && null === $stored[$field]['sources']['suppliers']['complete'], 'optional local sources do not fabricate zero or coverage' );
        insights_check( 'per_source' === $stored['report_contract']['period']['scope'] && array() === $stored['report_contract']['period']['windows'], 'no fabricated source windows' );
    }
    if ( 'proveedores' === $native ) {
        insights_check( 'unavailable' === $stored[$field]['state'] && null === $stored[$field]['summary']['providers'], 'optional source does not fabricate zero counts' );
        insights_check( 'snapshot' === $stored['report_contract']['period']['kind'] && false === $stored['report_contract']['period']['requested_period_applies'] && null === $stored['report_contract']['period']['effective_days'] && array() === $stored['report_contract']['period']['windows'], 'supplier snapshot cannot imply a historical date window' );
    }
    insights_check( 'structured' === $stored['report_contract']['format'] && '/' . $field === $stored['report_contract']['data_path'] && false === $stored['report_contract']['reuse']['eligible'], 'structured contract references existing data: ' . $native );
}
$_POST = array( 'report' => array( 'invalid' ), 'days' => '28' );
try { taxocommerce_insights_analysis_ajax(); } catch ( Insights_Stop_Response $stop ) {}
insights_check( 400 === $GLOBALS['last_response']['status'] && 'report_unknown' === $GLOBALS['last_response']['data']['code'], 'malformed report identifier fails cleanly' );

$_POST = array( 'report' => 'trabajo', 'days' => '28' );
try {
    taxocommerce_insights_analysis_ajax();
} catch ( Insights_Stop_Response $stop ) {
}
insights_check( 400 === $GLOBALS['last_response']['status'], 'duplicate work action remains rejected' );
// Exercise local-source diagnostics independently of the legacy report engine.
class Insights_Source_Probe_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $calls = 0;
    private $suppressed = false;
    public function suppress_errors( $value ) {
        $old = $this->suppressed;
        $this->suppressed = $value;
        return $old;
    }
    public function esc_like( $value ) { return $value; }
    public function prepare( $query, $table ) {
        insights_check( 'SHOW TABLES LIKE %s' === $query, 'only optional table probes allowed' );
        return $table;
    }
    public function get_var( $table ) {
        ++$this->calls;
        $this->last_error = 'wp_seo_search_log' === $table ? 'test database error' : '';
        return 'wp_seo_proveedores_productos' === $table ? $table : null;
    }
}
if ( ! function_exists( 'seo_google_trends_get_signals' ) ) {
    function seo_google_trends_get_signals( $limit, $read_only, &$state ) {
        insights_check( 1 === $limit && true === $read_only, 'only bounded read-only Trends sample' );
        $state = 'observed_sample';
        return array( array( 'query_text' => 'fixture' ) );
    }
}
if ( ! function_exists( 'seo_analista_resolve_property_id' ) ) {
    function seo_analista_resolve_property_id() { return 'sc-domain:example.test'; }
}
if ( ! function_exists( 'seo_analista_period' ) ) {
    function seo_analista_period( $property, $days ) {
        return array( 'date_from' => gmdate( 'Y-m-d', time() - 29 * 86400 ), 'date_to' => gmdate( 'Y-m-d', time() - 2 * 86400 ) );
    }
}
if ( ! function_exists( 'seo_analista_period_metrics' ) ) {
    function seo_analista_period_metrics( $property, $start, $end ) {
        return array( 'source' => 'legacy_query_page', 'days_available' => 2, 'days_expected' => 28 );
    }
}
$GLOBALS['wpdb'] = new Insights_Source_Probe_DB();
$GLOBALS['mock_options']['tgb_capture_evidence_ga4_28'] = array(
    'state' => 'ok', 'observed_at' => time(),
    'period' => array( 'start' => gmdate( 'Y-m-d', time() - 29 * 86400 ), 'end' => gmdate( 'Y-m-d', time() - 2 * 86400 ) ),
    'metrics' => array( 'sessions' => 150, 'purchases' => 0, 'revenue' => 0 ),
);
$before = $GLOBALS['invocations']['google_snapshot'];
$source_report = taxocommerce_insights_sources_build( 28 );
insights_check( 2 === $GLOBALS['wpdb']->calls, 'one probe per optional local integration' );
insights_check( 'present_unverified' === $source_report['sources']['suppliers']['state'], 'table existence is not data availability' );
insights_check( 'failed' === $source_report['sources']['internal_search']['state'], 'database error differs from absence' );
insights_check( 'partial' === $source_report['sources']['search_console']['state'], 'partial GSC totals not complete' );
insights_check( 'observed_sample' === $source_report['sources']['trends']['state'] && null === $source_report['sources']['trends']['complete'], 'sample is not coverage' );
insights_check( 'review' === $source_report['sources']['ecommerce']['state'], 'observed zero purchases is a review signal' );
insights_check( $before === $GLOBALS['invocations']['google_snapshot'], 'no GA4 or opportunity report is executed for diagnostics' );
unset( $GLOBALS['wpdb'] );

$GLOBALS['mock_options'] = array();
insights_check( array() === taxocommerce_insights_last_plan_export(), 'empty snapshot handled' );

// Exercise the actual navigation builder through the authenticated report dispatcher.
// Install GA4 fixtures only after the unavailable-source regressions have run.
if ( ! function_exists( 'seo_google_analytics_run_report' ) ) {
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function home_url() { return 'https://example.test/'; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function is_wp_error( $value ) { return false; }
function remove_accents( $value ) { return str_replace( 'á', 'a', $value ); }
class TaxoCommerce_Google_Bing_Connections {
    public static function report_connection_signature( $source ) { return $GLOBALS['navigation_connection'] ?? 'test-analytics'; }
}
$GLOBALS['navigation_requests'] = array();
function seo_google_analytics_run_report( $request ) {
    $GLOBALS['navigation_requests'][] = $request;
    $names = array_column( $request['dimensions'], 'name' );
    $rows = array();
    if ( array( 'linkDomain' ) === $names ) {
        $current = $request['dateRanges'][0]['endDate'] === TaxoCommerce_Insights_Navigation::period( 28 )['end'];
        $rows = array( array( array( 'supplier.example' ), array( $current ? '7' : '3' ) ) );
    } elseif ( array( 'pagePath', 'linkDomain', 'linkUrl' ) === $names ) {
        $rows = array(
            array( array( '/product/long-product-title-with-many-words-and-specifications/', 'supplier.example', 'https://supplier.example/item?tag=SECRET#fragment' ), array( '4' ) ),
            array( array( '/product/long-product-title-with-many-words-and-specifications/', 'supplier.example', 'https://supplier.example/item?tag=OTHER' ), array( '3' ) ),
        );
    } elseif ( array( 'pageReferrer', 'pagePath' ) === $names ) {
        $rows = array( array( array( 'https://example.test/catalog?token=SECRET', '/product/item' ), array( '5' ) ) );
    } else {
        $rows = array( array( array( '/missing', 'Page not found' ), array( '2', '3.5' ) ) );
    }
    return array(
        'dimensionHeaders' => $request['dimensions'],
        'metricHeaders' => $request['metrics'],
        'metadata' => array( 'timeZone' => 'UTC' ),
        'rowCount' => count( $rows ),
        'rows' => array_map( static function ( $row ) {
            return array( 'dimensionValues' => array_map( static function ( $value ) { return array( 'value' => $value ); }, $row[0] ),
                'metricValues' => array_map( static function ( $value ) { return array( 'value' => $value ); }, $row[1] ) );
        }, $rows ),
    );
}
}
$_POST = array( 'report' => 'navegacion', 'days' => '28' );
try { taxocommerce_insights_analysis_ajax(); } catch ( Insights_Stop_Response $stop ) {}
insights_check( true === $GLOBALS['last_response']['success'], 'navigation AJAX succeeds' );
$navigation_saved = taxocommerce_insights_last_report_export( 'navegacion', 28 );
$navigation = $navigation_saved['navigation_data'];
insights_check( 5 === count( $GLOBALS['navigation_requests'] ), 'five bounded report reads' );
insights_check( 'observed' === $navigation['state'] && 7 === $navigation['sections']['domains']['observed_count'], 'measured outbound clicks' );
insights_check( 4 === $navigation['comparison']['rows'][0]['change'], 'previous period comparison' );
insights_check( 7 === $navigation['sections']['links']['rows'][0]['count'] && '/item' === $navigation['sections']['links']['rows'][0]['destination_path'], 'aggregate sanitized links' );
insights_check( '/product/long-product-title-with-many-words-and-specifications/' === $navigation['sections']['links']['rows'][0]['origin'], 'long SEO product slug retained' );
insights_check( false === strpos( wp_json_encode( $navigation_saved ), 'SECRET' ) && false === strpos( wp_json_encode( $navigation_saved ), 'OTHER' ), 'query parameters never persisted' );
insights_check( true === $navigation['sections']['pages']['rows'][0]['not_found_signal'], 'title is a potential 404 only' );
insights_check( null === $navigation['exits']['value'], 'unknown exits are not invented' );
insights_check( '' === TaxoCommerce_Insights_Navigation::path( '/checkout/order-pay/123' ), 'sensitive path suppressed' );
insights_check( '' === TaxoCommerce_Insights_Navigation::path( '/reset-password/abcd' ), 'reset path suppressed' );
foreach ( $GLOBALS['navigation_requests'] as $request ) {
    $filters = $request['dimensionFilter']['andGroup']['expressions'];
    insights_check( 'hostName' === $filters[0]['filter']['fieldName'] && 'example.test' === $filters[0]['filter']['stringFilter']['value'], 'each query scoped to site' );
    insights_check( 150 === $request['limit'], 'each query bounded' );
}
$domain_request = $GLOBALS['navigation_requests'][0];
$bad = seo_google_analytics_run_report( $domain_request );
$bad['metadata']['subjectToThresholding'] = true;
$partial = TaxoCommerce_Insights_Navigation::normalize( $bad, $domain_request, 'domains', 'example.test' );
insights_check( 'partial' === $partial['state'] && ! $partial['complete'], 'thresholding prevents complete comparison' );
insights_check( 'unavailable' === TaxoCommerce_Insights_Navigation::compare_domains( $partial, $navigation['sections']['previous_domains'] )['state'], 'partial comparisons suppressed' );
$bad['metadata']['subjectToThresholding'] = false;
$bad['rows'] = array();
$bad['rowCount'] = 0;
$zero = TaxoCommerce_Insights_Navigation::normalize( $bad, $domain_request, 'domains', 'example.test' );
insights_check( 'observed' === $zero['state'] && 0 === $zero['observed_count'], 'observed empty differs from unavailable' );
insights_check( 'unavailable' === TaxoCommerce_Insights_Navigation::normalize( array(), $domain_request, 'domains', 'example.test' )['state'], 'malformed response unavailable' );
$before = count( $GLOBALS['navigation_requests'] );
insights_check( 7 === TaxoCommerce_Insights_Navigation::latest_context()['clicks'], 'saved navigation reused' );
insights_check( $before === count( $GLOBALS['navigation_requests'] ), 'saved context makes no GA4 call' );
$GLOBALS['navigation_connection'] = 'changed-property';
insights_check( null === TaxoCommerce_Insights_Navigation::latest_context(), 'different connection cannot reuse evidence' );
unset( $GLOBALS['navigation_connection'] );

echo "Insights market unified Analysis regression: OK (legacy=" . ( $without_legacy ? "absent" : "present" ) . ", competition builder=" . ( $missing_builder ? "absent" : "present" ) . ")\n";
