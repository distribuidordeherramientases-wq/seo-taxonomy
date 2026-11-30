<?php
/**
 * Standalone calendar indicator regression, no WordPress or provider account.
 */
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
function indicator_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL indicators: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
function absint( $value ) { return abs( (int) $value ); }
function wp_timezone() { return new DateTimeZone( 'Europe/Madrid' ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
class WP_Error {}
function number_format_i18n( $n, $decimals = 0 ) { return number_format( (float) $n, $decimals, ',', '.' ); }
function __( $value, $domain ) { return $value; }
function esc_html__( $value, $domain ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function sanitize_title( $title ) { return strtolower( trim( $title ) ); }
function get_term_by( $field, $value, $taxonomy ) {
    if ( 'product_cat' !== $taxonomy ) return false;
    if ( 'limpiadores-ultrasonicos' === $value ) return (object) array( 'term_id' => 456, 'name' => 'Limpiadores ultrasónicos', 'count' => 4 );
    if ( 'bolardos-de-seguridad' === $value ) return (object) array( 'term_id' => 57, 'name' => 'Bolardos de seguridad', 'count' => 14 );
    return false;
}
function get_term_link( $term ) { return 'https://example.test/tienda/' . ( 57 === $term->term_id ? 'bolardos-de-seguridad/' : 'limpiadores-ultrasonicos/' ); }
function home_url( $path ) { return 'https://example.test' . $path; }
function url_to_postid( $url ) { return false !== strpos( $url, '/producto/' ) ? 800 : ( false !== strpos( $url, '/noticias/' ) ? 900 : 0 ); }
function get_post_type( $id ) { return 800 === $id ? 'product' : ( 900 === $id ? 'post' : false ); }
function get_the_title( $id ) { return 800 === $id ? 'Taladro de muestra' : 'Noticia de muestra'; }
$GLOBALS['context_reads'] = array( 'suppliers' => 0, 'trends' => 0, 'rankings' => 0 );
$GLOBALS['ga4_calls'] = array();
$GLOBALS['ga4_unavailable'] = false;
$GLOBALS['indicator_cache'] = array();
$GLOBALS['indicator_identity'] = 'fixture-property-a';
$GLOBALS['gsc_reads'] = array();
class TaxoCommerce_Google_Bing_Connections {
    public static function report_connection_signature( $source ) { return $GLOBALS['indicator_identity']; }
}
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_transient( $key ) { return $GLOBALS['indicator_cache'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['indicator_cache'][ $key ] = $value; return true; }
function seo_google_analytics_run_report( $args ) {
    if ( ! empty( $GLOBALS['ga4_unavailable'] ) ) {
        return new WP_Error();
    }
    $from = $args['dateRanges'][0]['startDate'];
    $to = $args['dateRanges'][0]['endDate'];
    $GLOBALS['ga4_calls'][] = array( $from, $to );
    if ( isset( $args['dimensions'] ) && 'eventName' === $args['dimensions'][0]['name'] ) {
        return array( 'metricHeaders' => $args['metrics'], 'dimensionHeaders' => $args['dimensions'], 'rowCount' => 2,
            'metadata' => array( 'timeZone' => 'Europe/Madrid', 'subjectToThresholding' => ! empty( $GLOBALS['indicator_partial_events'] ) ),
            'rows' => array(
            array( 'dimensionValues' => array( array( 'value' => 'view_item' ) ), 'metricValues' => array( array( 'value' => '40' ) ) ),
            array( 'dimensionValues' => array( array( 'value' => 'add_to_cart' ) ), 'metricValues' => array( array( 'value' => '4' ) ) ),
        ) );
    }
    if ( isset( $args['dimensions'] ) ) {
        $dim = $args['dimensions'][0]['name'];
        $headers = array( 'metricHeaders' => $args['metrics'], 'dimensionHeaders' => $args['dimensions'], 'metadata' => array( 'timeZone' => 'Europe/Madrid' ) );
        if ( 'sessionSourceMedium' === $dim ) return $headers + array( 'rows' => array( array( 'dimensionValues' => array( array( 'value' => 'google / organic' ) ), 'metricValues' => array( array( 'value' => '25' ) ) ) ) );
        if ( 'pagePath' === $dim ) return $headers + array( 'rows' => array( array( 'dimensionValues' => array( array( 'value' => '/producto/taladro/' ), array( 'value' => 'Taladro de muestra' ) ), 'metricValues' => array( array( 'value' => '22' ) ) ), array( 'dimensionValues' => array( array( 'value' => '/noticias/articulo/' ), array( 'value' => 'Artículo nuevo' ) ), 'metricValues' => array( array( 'value' => '17' ) ) ) ) );
        if ( 'itemName' === $dim ) return $headers + array( 'rows' => array( array( 'dimensionValues' => array( array( 'value' => 'Taladro de muestra' ), array( 'value' => '800' ) ), 'metricValues' => array( array( 'value' => '14' ), array( 'value' => '3' ), array( 'value' => '0' ) ) ) ) );
        return new WP_Error();
    }
    if ( ! empty( $GLOBALS['indicator_malformed'] ) ) return array( 'rows' => array() );
    return array( 'metricHeaders' => $args['metrics'], 'rowCount' => 1, 'metadata' => array( 'timeZone' => 'Europe/Madrid' ), 'rows' => array( array( 'metricValues' => array_map(
        static function( $v ) { return array( 'value' => (string) $v ); },
        array( 60, 50, 90, 0, 0 )
    ) ) ) );
}
function seo_analista_resolve_property_id() { return 'sc-domain:example.test'; }
function seo_google_latest_data_date( $property ) { return '2026-11-08'; }
function seo_analista_period_metrics( $property, $from, $to ) {
    $GLOBALS['gsc_reads'][] = array( $property, $from, $to );
    $days = ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->days + 1;
    return array(
        'source' => 'gsc_property_web_final',
        'days_available' => '2026-11-15' === $to ? $days - 1 : $days,
        'days_expected' => $days,
        'impressions' => '2026-11-02' === $from ? 153 : 21,
        'clicks' => '2026-11-02' === $from ? 2 : 1,
        'position' => 19.4,
    );
}
function seo_analista_query_rows( $property, $from, $to, $limit ) {
    return array( array(
        'query_text' => 'limpiador ultrasonicos',
        'impressions' => '2026-11-02' === $from ? 100 : 10,
        'clicks' => 0,
        'position' => 15.0,
    ), array(
        'query_text' => 'venta de bolardos',
        'impressions' => '2026-11-02' === $from ? 30 : 3,
        'clicks' => 0,
        'position' => 5.0,
    ) );
}
function seo_google_pages_period_complete( $property, $from, $to ) { return true; }
function seo_analista_page_rows( $property, $from, $to, $limit ) {
    return array( array(
        'page_url' => 'https://example.test/tienda/limpiadores-ultrasonicos/',
        'impressions' => '2026-11-02' === $from ? 80 : 10,
        'clicks' => 2,
        'position' => 12.0,
    ), array(
        'page_url' => 'https://example.test/tienda/bolardos-de-seguridad/',
        'impressions' => '2026-11-02' === $from ? 35 : 4,
        'clicks' => 0,
        'position' => 9.9,
    ), array(
        'page_url' => 'https://example.test/producto/taladro/',
        'impressions' => '2026-11-02' === $from ? 20 : 12,
        'clicks' => 2,
        'position' => 8,
    ) );
}

require dirname( __DIR__ ) . '/includes/analysis/analista-direccion.php';
require dirname( __DIR__ ) . '/includes/analysis/analista-indicadores.php';

// Verify low-volume executive evidence that version 1.1.65 missed.
$bolard_query = taxocommerce_insights_indicators_explain( 'consulta_visible_sin_clics_organicos', 30, 0, 5, false );
indicator_assert( 'preliminary' === $bolard_query['confidence'], '30 impressions remain a preliminary signal' );
indicator_assert( null === $bolard_query['suggestion'], 'Low-volume example never triggers an action' );
$category_candidate = taxocommerce_insights_indicators_explain( 'visibilidad_sin_clics_organicos', 35, 0, 9.9, true );
indicator_assert( null === $category_candidate['suggestion'], '35 impressions still cannot prescribe actions' );
$verified_candidate = taxocommerce_insights_indicators_explain( 'visibilidad_sin_clics_organicos', 65, 0, 6, true );
indicator_assert( 'moderate' === $verified_candidate['confidence'], 'Moderate repeated evidence classified separately' );
indicator_assert( is_string( $verified_candidate['suggestion'] ) && '' !== $verified_candidate['suggestion'], 'Strong evidence allows a strictly bounded check recommendation' );
indicator_assert( null === taxocommerce_insights_indicators_explain( 'nicho_pequeno_con_clics', 65, 4, 8, true )['suggestion'], 'Niche identification does not prescribe commercial strategy' );
$test_findings = taxocommerce_insights_indicators_findings(
    array( array( 'query' => 'venta de bolardos', 'source' => 'Google Search Console', 'signals' => array( 'consulta_visible_sin_clics_organicos' ), 'metrics' => array( 'impressions' => 30, 'clicks' => 0, 'position' => 5, 'previous_impressions' => null ) ) ),
    'query',
    array( 'date_from' => '2026-11-02', 'date_to' => '2026-11-08' )
);
indicator_assert( 1 === count( $test_findings ), 'Low-volume finding serialized for executive report' );
indicator_assert( '2026-11-02' === $test_findings[0]['period']['date_from'] && 30 === $test_findings[0]['metrics']['impressions'], 'Finding preserves date and original evidence' );
indicator_assert( null === $test_findings[0]['suggestion'], 'Unverified executive finding is descriptive only' );

$weeks = taxocommerce_insights_indicators_periods( 'week', '2026-11-08', '2026-11-15', 4 );
indicator_assert( count( $weeks ) === 4, 'Four complete weeks' );
indicator_assert( $weeks[0]['date_from'] === '2026-11-02' && $weeks[0]['date_to'] === '2026-11-08', 'Shared last Monday-to-Sunday week' );
indicator_assert( $weeks[1]['date_from'] === '2026-10-26' && $weeks[1]['date_to'] === '2026-11-01', 'Previous week shares calendar boundaries' );
$months = taxocommerce_insights_indicators_periods( 'month', '2026-11-08', '2026-11-15', 3 );
indicator_assert( count( $months ) === 3, 'Three complete months' );
indicator_assert( '2026-10-01' === $months[0]['date_from'] && '2026-10-31' === $months[0]['date_to'], 'October is last complete month' );
indicator_assert( '2026-09-01' === $months[1]['date_from'] && '2026-09-30' === $months[1]['date_to'], 'September has 30 days' );
indicator_assert( '2026-08-01' === $months[2]['date_from'] && '2026-08-31' === $months[2]['date_to'], 'August has 31 days' );
$march = taxocommerce_insights_indicators_periods( 'month', '2026-03-30', '2026-03-30', 3 );
indicator_assert( '2026-02-01' === $march[0]['date_from'] && '2026-02-28' === $march[0]['date_to'], 'Month end never overflows into March' );
$leap = taxocommerce_insights_indicators_periods( 'month', '2024-03-02', '2024-03-02', 1 );
indicator_assert( '2024-02-29' === $leap[0]['date_to'], 'Leap-year February is complete' );
indicator_assert( taxocommerce_insights_indicators_delta( 10, 0 )['growth_pct'] === null, 'Zero baseline is not an infinite percentage' );
indicator_assert( taxocommerce_insights_indicators_delta( null, 0 ) === null, 'Unavailable source is not a measured zero' );

$report = taxocommerce_insights_indicators_build( 'week' );
indicator_assert( 4 === count( $GLOBALS['gsc_reads'] ), 'four unique GSC windows; first candidate not queried twice' );
indicator_assert( 'taxocommerce-insights-indicadores' === $report['schema']['name'], 'Evidence-only JSON schema' );
indicator_assert( 3 === $report['schema']['version'], 'Structured executive report schema version 3' );
indicator_assert( ! empty( $report['executive']['summary'] ), 'Executive summary with five clear business KPIs' );
indicator_assert( 'available' === $report['executive']['ga4_pages']['state'], 'GA4 pageviews grouped by pages' );
indicator_assert( 'product' === $report['executive']['ga4_pages']['rows'][0]['type'], 'Recognized product page' );
indicator_assert( 'post' === $report['executive']['ga4_pages']['rows'][1]['type'], 'Recognized recent entry' );
indicator_assert( ! empty( $report['executive']['ga4_pages_by_type']['product'][0] ), 'GA4 product visits are presented separately' );
indicator_assert( ! empty( $report['executive']['ga4_pages_by_type']['post'][0] ), 'GA4 article visits are presented separately' );
indicator_assert( 14 === $report['executive']['ga4_items']['rows'][0]['views'], 'Products viewed in GA4, not inferred from GSC' );
indicator_assert( 3 === $report['executive']['ga4_items']['most_added_to_cart'][0]['added_to_cart'], 'Cart product ranking available' );
indicator_assert( 'google / organic' === $report['executive']['ga4_traffic_sources']['rows'][0]['name'], 'Traffic provenance exposed' );
indicator_assert( ! empty( $report['executive']['gsc_rankings']['products'] ), 'Product search visibility list exposed' );
indicator_assert( 'unavailable' === $report['executive']['market']['suppliers']['state'], 'Unknown suppliers explicitly marked unavailable' );
indicator_assert( ! empty( $report['findings'] ), 'Exported JSON includes documented executive findings' );
indicator_assert( ! empty( $report['findings'][0]['observation'] ), 'Finding contains human-readable observation' );
indicator_assert( 'week' === $report['period_mode'], 'Calendar mode in JSON' );
indicator_assert( count( $report['periods'] ) === 4, 'Four historical periods exported' );
$history = $report['historical_comparison'];
$impressions = $history['metrics']['gsc_impressions'];
indicator_assert( 'oldest_to_newest' === $history['period_order'] && '2026-11-02' === $history['periods'][3]['date_from'], 'Historical chart is chronological' );
indicator_assert( 21.0 === $impressions['observations'][0]['value'] && 153.0 === $impressions['observations'][3]['value'], 'All observed blocks, not just previous period' );
indicator_assert( 132.0 === $impressions['observations'][0]['current_vs_period']['absolute_change'] && 3 === $impressions['previous_mean']['periods_used'] && 21.0 === $impressions['previous_mean']['value'], 'Current versus each block and previous-block mean' );
indicator_assert( null === $history['metrics']['ga4_purchases']['observations'][0]['current_vs_period']['percent_change'], 'Measured zero does not create infinite percentage' );
$missing = $report['periods'];
$missing[1]['gsc']['state'] = 'partial';
$missing[2]['ga4']['state'] = 'partial';
$missing[2]['ga4']['events'] = null;
$partial_history = taxocommerce_insights_indicators_history( $missing, 'week' );
indicator_assert( null === $partial_history['metrics']['gsc_impressions']['observations'][2]['value'] && 2 === $partial_history['metrics']['gsc_impressions']['previous_mean']['periods_used'], 'Partial source stays unknown, mean discloses coverage' );
indicator_assert( null === $partial_history['metrics']['ga4_add_to_cart']['observations'][1]['value'] && 60.0 === $partial_history['metrics']['ga4_sessions']['observations'][1]['value'], 'Partial events do not invalidate validated summary' );
$overlap = $report['periods'];
$overlap[1]['date_from'] = $overlap[0]['date_from'];
$overlap[1]['date_to'] = $overlap[0]['date_to'];
indicator_assert( array() === taxocommerce_insights_indicators_history( $overlap, 'week' ), 'Duplicate or overlapping period is rejected' );
indicator_assert( '2026-11-02' === $report['periods'][0]['date_from'], 'Same current window in GSC and GA4' );
indicator_assert( 'available' === $report['periods'][0]['gsc']['state'] && 'available' === $report['periods'][0]['ga4']['state'], 'Both sources available' );
indicator_assert( 153.0 === $report['periods'][0]['gsc']['metrics']['impressions'], 'GSC figures are sourced' );
indicator_assert( 60 === $report['periods'][0]['ga4']['metrics']['sessions'], 'GA4 figures are sourced' );
indicator_assert( 132.0 === $report['changes']['gsc_impressions']['delta'], 'Comparable GSC impression change' );
indicator_assert( ! empty( $report['signals']['categories'][0] ), 'Real category observation, linked to verified WooCommerce term URL' );
indicator_assert( in_array( 'nicho_pequeno_con_clics', $report['signals']['categories'][0]['signals'], true ), 'Small niche with organic clicks is an observation' );
indicator_assert( ! empty( $report['signals']['queries'][0] ), 'Search terms with rising impressions included' );
indicator_assert( (bool) array_filter( $report['signals']['queries'], static function ( $q ) { return 'venta de bolardos' === $q['query'] && in_array( 'consulta_visible_sin_clics_organicos', $q['signals'], true ); } ), 'A well-positioned 30-impression search term with integer zero clicks cannot disappear' );
indicator_assert( (bool) array_filter( $report['signals']['categories'], static function ( $c ) { return 'Bolardos de seguridad' === $c['name'] && in_array( 'visibilidad_sin_clics_organicos', $c['signals'], true ); } ), 'Category with 35 impressions and no clicks remains a measured finding' );
indicator_assert( ! isset( $report['plan_accion'] ) && ! isset( $report['recommended_changes'] ), 'No fabricated strategic actions' );
indicator_assert( $GLOBALS['ga4_calls'][0] === array( '2026-11-02', '2026-11-08' ), 'GA4 first call uses exact GSC dates' );
indicator_assert( $GLOBALS['ga4_calls'][2] === array( '2026-10-26', '2026-11-01' ), 'GA4 previous week dates are aligned' );

ob_start();
taxocommerce_insights_indicators_render( $report );
$html = ob_get_clean();
indicator_assert( false !== strpos( $html, 'Indicadores para la acción' ), 'New report title displayed' );
indicator_assert( false !== strpos( $html, 'Comparativa histórica por bloques' ) && false !== strpos( $html, '<meter ' ) && false !== strpos( $html, 'Media anterior' ), 'Multi-block history and bars visible' );
indicator_assert( false === strpos( $html, 'HACER AHORA' ), 'No execution queue in indicator report' );
indicator_assert( false !== strpos( $html, 'Resumen para dirección' ), 'Main report displays clear executive summary' );
indicator_assert( false !== strpos( $html, 'Productos más consultados' ), 'Executive product ranking is visible' );
indicator_assert( false !== strpos( $html, 'Categorías más visitadas (GA4)' ), 'Executives can see category visits separately' );
indicator_assert( false !== strpos( $html, 'Tendencias, proveedores y competencia' ), 'External source sections are visible even if unavailable' );

$monthly = taxocommerce_insights_indicators_build( 'month' );
indicator_assert( '2026-10-01' === $monthly['periods'][0]['date_from'], 'Monthly indicators anchored to last complete month' );
indicator_assert( '2026-10-31' === $monthly['periods'][0]['date_to'], 'Monthly GA4 aligned with GSC' );
$monthly_sessions = $monthly['historical_comparison']['metrics']['ga4_sessions'];
indicator_assert( 'per_day' === $monthly_sessions['comparison_basis'] && 60.0 === $monthly_sessions['observations'][1]['value'] && 2.0 === $monthly_sessions['observations'][1]['comparison_value'], 'Monthly totals are normalized by actual days' );
indicator_assert( abs( $monthly_sessions['observations'][2]['comparison_value'] - 60 / 31 ) < 0.0001, '31-day month uses its own denominator' );
indicator_assert( 'period' === $monthly['historical_comparison']['metrics']['gsc_ctr']['comparison_basis'], 'CTR is never divided by days' );

$exact = array( 'date_from' => '2026-11-02', 'date_to' => '2026-11-08' );
$before = count( $GLOBALS['ga4_calls'] );
$reuse = taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( $before === count( $GLOBALS['ga4_calls'] ) && 'reused' === $reuse['collection']['summary']['origin'] && 'reused' === $reuse['collection']['events']['origin'], 'exact compatible summary and event requests reuse validated data' );
$GLOBALS['indicator_identity'] = 'fixture-property-b';
$other = taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( $before + 2 === count( $GLOBALS['ga4_calls'] ) && 'collected' === $other['collection']['summary']['origin'], 'connection change cannot reuse old property' );
$before = count( $GLOBALS['ga4_calls'] );
$shift = array( 'date_from' => '2026-11-03', 'date_to' => '2026-11-09' );
taxocommerce_insights_indicators_ga4( $shift );
indicator_assert( $before + 2 === count( $GLOBALS['ga4_calls'] ), 'same length but different dates do not reuse' );
foreach ( $GLOBALS['indicator_cache'] as $key => &$entry ) {
    if ( 0 === strpos( $key, 'tgb_ga4_evidence_v1_' ) && isset( $entry['observed_at'] ) ) $entry['observed_at'] = time() - 901;
}
unset( $entry );
$before = count( $GLOBALS['ga4_calls'] );
taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( $before + 2 === count( $GLOBALS['ga4_calls'] ), 'expired collection cannot be reused' );
$GLOBALS['indicator_identity'] = 'fixture-property-c';
$GLOBALS['indicator_partial_events'] = true;
$partial = taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( 'partial' === $partial['state'] && null === $partial['events'], 'thresholded event sample is not complete or zero' );
$before = count( $GLOBALS['ga4_calls'] );
taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( $before + 1 === count( $GLOBALS['ga4_calls'] ), 'partial events are not reused, valid summary still is' );
$GLOBALS['indicator_partial_events'] = false;
$GLOBALS['indicator_identity'] = 'fixture-property-d';
$GLOBALS['indicator_malformed'] = true;
$bad = taxocommerce_insights_indicators_ga4( $exact );
indicator_assert( 'unavailable' === $bad['state'] && null === $bad['metrics'], 'malformed summary cannot become zero' );
$GLOBALS['indicator_malformed'] = false;
$GLOBALS['indicator_identity'] = 'fixture-property-a';

$GLOBALS['ga4_unavailable'] = true;
$missing_ga4 = taxocommerce_insights_indicators_ga4( array( 'date_from' => '2026-01-01', 'date_to' => '2026-01-31' ) );
indicator_assert( 'unavailable' === $missing_ga4['state'] && null === $missing_ga4['metrics'], 'Unavailable GA4 never reported as zero sessions/sales' );
$partial_gsc = taxocommerce_insights_indicators_gsc( 'sc-domain:example.test', array( 'date_from' => '2026-11-02', 'date_to' => '2026-11-15', 'days' => 14 ) );
indicator_assert( 'partial' === $partial_gsc['state'] && null === $partial_gsc['metrics'], 'Incomplete GSC interval never treated as complete' );
// Exercise the actual summary adapter, without a WordPress installation.
if ( ! function_exists( 'seo_analista_get_data' ) ) {
    function seo_analista_get_data( $days, $evidence_only = false ) {
        indicator_assert( true === $evidence_only, 'summary uses evidence-only GSC collector' );
        ++$GLOBALS['summary_gsc_calls'];
        return array( 'ready' => true, 'period' => array( 'days' => $days ), 'current' => array( 'impressions' => 20 ), 'previous' => array( 'impressions' => 10 ), 'queries' => array( array( 'query' => 'a' ) ), 'previous_queries' => array(), 'pages' => array( array( 'page_url' => '/sample/' ) ) );
    }
    function seo_analista_distribution( $rows ) { return array( 'top10' => count( $rows ) ); }
    function seo_analista_visibility_index( $distribution ) { return $distribution['top10']; }
    function seo_analista_page_type_summary( $pages ) { return array( 'sample' => count( $pages ) ); }
    function seo_analista_ga4_snapshot( $days ) { ++$GLOBALS['summary_ga4_calls']; return array( 'available' => true, 'sessions' => 0 ); }
    function seo_analista_google_snapshot() { throw new RuntimeException( 'Summary must not execute commercial Google engine' ); }
    function seo_analista_evolution_snapshot( $days, $data ) { indicator_assert( 1 === $data['visibility_index'], 'same measured rows for evolution' ); return array( 'ready' => true ); }
    function seo_analista_internal_search_snapshot( $days, $limit ) { return array( 'available' => true, 'total' => 0 ); }
    function seo_analista_catalog_structure_snapshot( $pages ) { return array( 'available' => true, 'products' => count( $pages ) ); }
    function seo_analista_render_where_we_are( $data, $google, $evolution, $search, $catalog ) {
        indicator_assert( 1 === $data['current']['queries'] && 0 === $data['previous']['queries'], 'normalized query counts preserved' );
        indicator_assert( 1 === $data['page_types']['sample'] && 1 === $catalog['products'], 'page groups and catalog retained' );
        indicator_assert( 0 === $google['ga4']['sessions'] && true === $evolution['ready'] && 0 === $search['total'], 'GA4, evolution and searches retained' );
        echo 'summary rendered';
    }
}
require dirname( __DIR__ ) . '/includes/analysis/analista-lazy.php';
$GLOBALS['summary_gsc_calls'] = 0;
$GLOBALS['summary_ga4_calls'] = 0;
ob_start();
seo_analista_lazy_render_summary( 28 );
$summary_html = ob_get_clean();
indicator_assert( 'summary rendered' === $summary_html && 1 === $GLOBALS['summary_gsc_calls'] && 1 === $GLOBALS['summary_ga4_calls'], 'summary uses single evidence collection and original renderer' );

// Specialist context reuse is deliberately separate from calendar metrics.
// Stubs fail if consolidation attempts to regenerate expensive reports.
$GLOBALS['context_reports'] = array();
$GLOBALS['context_reads'] = array( 'suppliers' => 0, 'trends' => 0, 'rankings' => 0 );
$GLOBALS['context_merchant_account'] = '';
$GLOBALS['context_competitive_settings'] = array( 'scope' => 'all', 'category_ids' => array(), 'signals' => array( 'visibility', 'popular' ) );
class TaxoCommerce_Google_Bing_Merchant {
    public static function account() { return $GLOBALS['context_merchant_account'] ?? ''; }
}
function taxocommerce_insights_competitive_settings() { return $GLOBALS['context_competitive_settings'] ?? array(); }
function taxocommerce_insights_last_report_export( $report, $days ) { return $GLOBALS['context_reports'][$report][$days] ?? array(); }
function taxocommerce_insights_supplier_collect( $limit ) {
    indicator_assert( 10 === $limit, 'supplier fallback bounded' );
    ++$GLOBALS['context_reads']['suppliers'];
    return $GLOBALS['context_supplier_fallback'] ?? array( 'state' => 'unavailable' );
}
function taxocommerce_insights_trends_market_snapshot( $limit ) {
    indicator_assert( 8 === $limit, 'Trends fallback bounded' );
    ++$GLOBALS['context_reads']['trends'];
    return $GLOBALS['context_trends_fallback'] ?? array( 'state' => 'unavailable' );
}
function seo_analista_market_signals() { throw new RuntimeException( 'Commercial trend ranking must not run' ); }
function taxocommerce_insights_catalog_build() { throw new RuntimeException( 'Catalog must not be regenerated' ); }
function taxocommerce_insights_competitive_build_report() { throw new RuntimeException( 'Competition must not be regenerated' ); }
function seo_analista_competition_snapshot( $limit ) {
    indicator_assert( 10 === $limit, 'external position adapter preserved' );
    ++$GLOBALS['context_reads']['rankings'];
    return array( 'available' => true, 'row_count' => 7, 'keyword_gaps' => array() );
}
function indicator_context_saved( $report, $field, $data, $stamp, $extra = array() ) {
    return array(
        'schema' => array( 'name' => 'taxocommerce-insights-report', 'version' => 1 ),
        'report' => $report, 'period_days' => 28, 'generated_at' => $stamp, 'html' => 'stored',
        $field => $data,
        'report_contract' => array_merge( array(
            'schema_version' => 1, 'report' => $report, 'format' => 'structured', 'data_path' => '/' . $field,
            'generated_at' => $stamp, 'context_identity' => array( 'site' => taxocommerce_insights_context_site() ),
        ), $extra ),
    );
}
$stamp = gmdate( 'c', time() - 10 );
$supplier = array(
    'kind' => 'supplier_inventory_snapshot', 'source' => 'local_supplier_catalog', 'state' => 'observed', 'read_at' => $stamp,
    'scope' => array( 'requested_period_applies' => false, 'table_state' => 'observed', 'totals_state' => 'observed', 'detail_state' => 'observed',
        'detail_limit' => 100, 'detail_rows' => 1, 'detail_complete' => true ),
    'summary' => array( 'total' => 4, 'providers' => 1, 'linked_rows' => 2 ),
    'rows' => array( array( 'proveedor' => 'Fixture supplier', 'total' => 4, 'linked' => 2, 'errors' => null, 'with_stock' => 0 ) ),
);
$trend_market = array(
    'state' => 'observed_sample', 'read_at' => $stamp, 'scope_filtered' => false, 'requested_gsc_period_applies' => false,
    'selection' => 'provider_type_round_robin_from_bounded_radar_first_sample', 'read_limit' => 500, 'export_limit' => 100, 'sample_rows' => 2, 'exported' => 2,
    'items' => array(
        array( 'query' => 'fixture discovery', 'provider' => 'public_autocomplete', 'metric' => 'discovery_only', 'value' => null ),
        array( 'query' => 'fixture growth', 'provider' => 'public_explore', 'metric' => 'related_growth_pct', 'value' => 12, 'source_timeframe' => 'now 7-d' ),
    ),
);
$cutoff = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
$from = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
$prior_to = gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS );
$prior_from = gmdate( 'Y-m-d', time() - 58 * DAY_IN_SECONDS );
$fingerprint = hash( 'sha256', 'sc-domain:example.test' );
$catalog = array(
    'kind' => 'catalog_evidence', 'property_fingerprint' => $fingerprint, 'gsc_ready' => true,
    'period' => array( 'date_from' => $from, 'date_to' => $cutoff, 'previous_date_from' => $prior_from, 'previous_date_to' => $prior_to ),
    'gsc_property_coverage' => array( 'comparable' => true, 'current' => array( 'complete' => true, 'days_expected' => 28 ), 'previous' => array( 'complete' => true, 'days_expected' => 28 ) ),
    'scope' => array( 'current_state' => 'observed_sample', 'previous_state' => 'observed_sample', 'exhaustive' => false ),
    'catalog' => array( 'category_state' => 'observed' ), 'summary' => array( 'mapped_sample_impressions' => 22, 'unmapped_sample_impressions' => 0 ),
    'categories' => array( array( 'name' => 'Fixture category' ) ), 'unmapped_queries' => array(),
);
$GLOBALS['context_merchant_account'] = '12345';
$settings = taxocommerce_insights_competitive_settings();
$competitive = array(
    'schema' => array( 'name' => 'seo_analista_competitive_report', 'version' => 2 ), 'evidence_version' => 1,
    'evidence_scope' => array( 'scope_resolved' => true ), 'configuration' => $settings, 'period_days' => 28,
    'sources' => array(
        'merchant_competitive_visibility' => array( 'status' => 'partial', 'complete' => false, 'updated_at' => ( new DateTimeImmutable( 'now', wp_timezone() ) )->modify( '-1 minute' )->format( 'Y-m-d H:i:s' ) ),
        'merchant_best_sellers' => array( 'status' => 'available', 'complete' => true, 'updated_at' => $stamp ),
    ),
    'market_competitors' => array( array( 'domain' => 'fixture.test' ) ),
    'popular_products' => array( array( 'title' => 'Fixture product' ) ),
);
$GLOBALS['context_reports'] = array(
    'proveedores' => array( 28 => indicator_context_saved( 'proveedores', 'suppliers_data', $supplier, $stamp ) ),
    'tendencias' => array( 28 => indicator_context_saved( 'tendencias', 'trends_data', array( 'kind' => 'trend_evidence', 'market' => $trend_market ), $stamp ) ),
    'catalogo' => array( 28 => indicator_context_saved( 'catalogo', 'catalog_data', $catalog, $stamp, array(
        'period' => array( 'windows' => array( 'gsc_current' => array( 'start' => $from, 'end' => $cutoff ), 'gsc_previous' => array( 'start' => $prior_from, 'end' => $prior_to ) ) ),
        'sources' => array( 'gsc' => array( 'property_fingerprint' => $fingerprint ) ),
    ) ) ),
    'competencia' => array( 28 => indicator_context_saved( 'competencia', 'competitive_data', $competitive, $stamp, array(
        'context_identity' => array( 'site' => taxocommerce_insights_context_site(), 'merchant_scope' => taxocommerce_insights_context_merchant( $settings ) ),
    ) ) ),
);
$context_report = array( 'source_cutoffs' => array( 'gsc_property_fingerprint' => $fingerprint, 'gsc_latest_imported_date' => $cutoff ), 'period_mode' => 'week' );
$before = $GLOBALS['context_reads'];
$market = taxocommerce_insights_executive_market_context( $context_report );
indicator_assert( 'saved_specialist' === $market['suppliers']['origin'] && $before['suppliers'] === $GLOBALS['context_reads']['suppliers'], 'compatible supplier report avoids aggregate reads' );
indicator_assert( 'saved_specialist' === $market['trends']['origin'] && $before['trends'] === $GLOBALS['context_reads']['trends'], 'compatible Trends report avoids local sample scan' );
indicator_assert( null === $market['suppliers']['rows'][0]['sync_errors'] && 0 === $market['suppliers']['rows'][0]['stock_known'], 'unknown supplier count differs from measured zero' );
indicator_assert( false === $market['suppliers']['current_stock_verified'] && false === $market['suppliers']['requested_period_applies'], 'stored inventory is not live or calendar scoped' );
indicator_assert( null === $market['trends']['rows'][0]['growth'] && 12.0 === $market['trends']['rows'][1]['growth'], 'only valid growth units interpreted as percentage' );
indicator_assert( 'observed_sample' === $market['catalog']['state'] && false === $market['catalog']['requested_period_applies'] && 0 === $market['catalog']['summary']['unmapped_sample_impressions'], 'catalog rolling context independent of calendar, observed zero retained' );
indicator_assert( 7 === $market['competition']['positions_count'] && 'partial' === $market['competition']['merchant']['visibility']['state'] && 'observed_sample' === $market['competition']['merchant']['best_sellers']['state'], 'Merchant source coverage stays separate from external rankings' );
indicator_assert( $before['rankings'] + 1 === $GLOBALS['context_reads']['rankings'], 'existing external ranking adapter retained' );
ob_start();
taxocommerce_insights_executive_render_specialist_context( $market );
$html = ob_get_clean();
indicator_assert( false !== strpos( $html, $from ) && false !== strpos( $html, 'fixture.test' ) && false !== strpos( $html, 'Parcial' ), 'saved context provenance, period and partial state visible' );

$valid_reports = $GLOBALS['context_reports'];
$GLOBALS['context_reports']['proveedores'][28]['report_contract']['context_identity']['site'] = 'other-site';
$GLOBALS['context_reports']['tendencias'][28]['trends_data']['market']['scope_filtered'] = true;
$GLOBALS['context_reports']['catalogo'][28]['catalog_data']['property_fingerprint'] = 'other-property';
$GLOBALS['context_merchant_account'] = '67890';
$before = $GLOBALS['context_reads'];
$rejected = taxocommerce_insights_executive_market_context( $context_report );
indicator_assert( $before['suppliers'] + 1 === $GLOBALS['context_reads']['suppliers'] && $before['trends'] + 1 === $GLOBALS['context_reads']['trends'], 'incompatible local snapshots fall back once to bounded collectors' );
indicator_assert( 'unverified' === $rejected['catalog']['state'] && 'unverified' === $rejected['competition']['merchant']['state'], 'wrong property or Merchant account never reused' );
$GLOBALS['context_reports'] = $valid_reports;
$GLOBALS['context_merchant_account'] = '12345';
$GLOBALS['context_competitive_settings']['signals'] = array( 'popular' );
$rejected = taxocommerce_insights_executive_market_context( $context_report );
indicator_assert( 'unverified' === $rejected['competition']['merchant']['state'], 'changed competitive settings reject old report' );
$GLOBALS['context_competitive_settings'] = $settings;
$invalid = $valid_reports['proveedores'][28];
$invalid['generated_at'] = $invalid['report_contract']['generated_at'] = gmdate( 'c', time() - 901 );
indicator_assert( array() === taxocommerce_insights_context_candidate( $invalid, 'proveedores', 'suppliers_data', time() ), 'expired report rejected' );
$invalid = $valid_reports['proveedores'][28];
unset( $invalid['report_contract']['context_identity'] );
indicator_assert( array() === taxocommerce_insights_context_candidate( $invalid, 'proveedores', 'suppliers_data', time() ), 'old report without identity rejected' );
$invalid = $supplier;
$invalid['read_at'] = gmdate( 'c', time() + 60 );
indicator_assert( ! taxocommerce_insights_context_supplier_valid( $invalid, time() ), 'future observation rejected' );
$invalid = $supplier;
$invalid['summary']['providers'] = 12;
indicator_assert( ! taxocommerce_insights_context_supplier_valid( $invalid, time() ), 'insufficient detail for top sample rejected' );
$invalid = $supplier;
$invalid['scope']['totals_state'] = 'failed';
indicator_assert( ! taxocommerce_insights_context_supplier_valid( $invalid, time() ), 'partial aggregate not reused as complete' );
$invalid = $trend_market;
$invalid['read_at'] = gmdate( 'c', time() - 901 );
indicator_assert( ! taxocommerce_insights_context_trends_valid( $invalid, time() ), 'stale local Trend read rejected' );
$invalid = $catalog;
$invalid['gsc_property_coverage']['previous']['complete'] = false;
indicator_assert( ! taxocommerce_insights_context_catalog_valid( $invalid, $valid_reports['catalogo'][28], $fingerprint, $cutoff ), 'catalog incomplete previous totals rejected' );
indicator_assert( ! taxocommerce_insights_context_catalog_valid( $catalog, $valid_reports['catalogo'][28], $fingerprint, gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) ), 'catalog window ending before current imported cutoff rejected' );
$invalid = $competitive;
$invalid['sources']['merchant_best_sellers']['updated_at'] = gmdate( 'c', time() - 8 * DAY_IN_SECONDS );
indicator_assert( 'unverified' === taxocommerce_insights_context_merchant_source( $invalid, 'merchant_best_sellers', 'popular_products', 'popular', time() )['state'], 'recent report does not prove old provider evidence fresh' );
indicator_assert( null === taxocommerce_insights_context_timestamp( '2026-02-31T12:00:00+00:00' ), 'invalid normalized date rejected' );
echo "Insights specialist consolidation: source identity, periods, freshness, bounded reuse and no regeneration OK\n";

echo "Insights calendar indicators: OK\n";
