<?php
/** Offline regression of the real shared comparison and display functions. */
define( 'ABSPATH', __DIR__ );
function __( $value, $domain = '' ) { return $value; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_attr( $value ) { return esc_html( $value ); }
function number_format_i18n( $value, $decimals = 0 ) { return number_format( (float) $value, $decimals ); }
function add_action( $tag, $callback ) {}
function metric_assert( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_text_field( $value ) { return strip_tags( (string) $value ); }
function esc_url_raw( $value ) { return (string) $value; }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function remove_accents( $value ) { return $value; }
function get_bloginfo( $field ) { return 'Example shop'; }
function home_url( $path ) { return 'https://example.test' . $path; }
function wp_parse_url( $value, $component = -1 ) { return parse_url( $value, $component ); }
function seo_analista_is_ready() { return true; }
function seo_analista_resolve_property_id() { return 'sc-domain:example.test'; }
function seo_google_latest_data_date( $property ) { return '2026-11-28'; }
function seo_analista_period_metrics( $property, $from, $to ) {
    $GLOBALS['search_reads'][] = 'totals';
    return array( 'source' => 'gsc_property_web_final', 'days_expected' => 28, 'days_available' => 28, 'impressions' => '2026-11-01' === $from ? 100 : 50, 'clicks' => 0, 'position' => 8, 'ctr' => 0, 'pages' => 2 );
}
function seo_analista_query_rows( $property, $from, $to, $limit ) {
    $GLOBALS['search_reads'][] = 'queries';
    $current = '2026-11-01' === $from;
    return array(
        array( 'query_hash'=>'common', 'query_text'=>'drill', 'impressions'=>20, 'clicks'=>0, 'ctr'=>0, 'position'=>$current ? 8 : 12 ),
        array( 'query_hash'=>$current ? 'only-now' : 'only-old', 'query_text'=>$current ? 'current query' : 'old query', 'impressions'=>10, 'clicks'=>0, 'position'=>2 ),
        array( 'query_hash'=>'unknown', 'query_text'=>'unknown', 'impressions'=>0, 'position'=>0 ),
    );
}
function seo_analista_page_rows( $property, $from, $to, $limit ) {
    $GLOBALS['search_reads'][] = 'pages';
    return array( array( 'page_url'=>'https://example.test/product/drill/', 'impressions'=>20, 'clicks'=>0, 'queries'=>2, 'position'=>8 ) );
}
function seo_analista_top_opportunities( $queries, $previous, $limit ) { throw new RuntimeException( 'Unexpected commercial processing' ); }
function seo_analista_evolution_snapshot( $days, $data = null ) { throw new RuntimeException( 'Unexpected historical series processing' ); }
$root = dirname( __DIR__ );
require $root . '/includes/analysis/analista-core.php';
require $root . '/includes/analysis/analista-informe.php';
require $root . '/includes/analysis/analista-indicadores.php';
$class = 'TaxoCommerce_Insights_Data_Quality';

$valid = $class::metric_comparison( 1240, '950' );
metric_assert( 'measured' === $valid['current']['status'] && 'valid' === $valid['comparison']['status'], 'positive observed values' );
metric_assert( 290.0 === $valid['comparison']['absolute_change'] && abs( $valid['comparison']['percent_change'] - 30.526315789 ) < 0.000001, 'exact growth' );
metric_assert( -50.0 === seo_analista_percent_change( 50, 100 ), 'legacy decline' );
metric_assert( -100.0 === seo_analista_percent_change( 0, 100 ), 'current measured zero is valid' );
metric_assert( 50.0 === seo_analista_percent_change( -50, -100 ), 'legacy signed metric convention preserved' );
foreach ( array( 0, 25 ) as $current ) {
    $zero = $class::metric_comparison( $current, 0 );
    metric_assert( 'measured_zero' === $zero['previous']['status'] && 'zero_baseline' === $zero['comparison']['status'], 'measured zero baseline' );
    metric_assert( (float) $current === $zero['comparison']['absolute_change'] && null === $zero['comparison']['percent_change'], 'zero baseline absolute only' );
    metric_assert( null === seo_analista_percent_change( $current, 0 ), 'undefined legacy percentage remains null' );
    metric_assert( null === taxocommerce_insights_indicators_delta( $current, 0 )['growth_pct'], 'undefined executive percentage' );
}
foreach ( array( null, '', false, 'bad', INF, NAN ) as $missing ) {
    $comparison = $class::metric_comparison( 100, $missing );
    metric_assert( null === $comparison['previous']['value'] && 'unavailable' === $comparison['previous']['status'], 'missing invalid history is not zero' );
    metric_assert( 'not_comparable' === $comparison['comparison']['status'] && null === $comparison['comparison']['absolute_change'], 'missing history has no delta' );
    metric_assert( null === seo_analista_percent_change( $missing, 100 ) && null === seo_analista_percent_change( 100, $missing ), 'missing operand is not a decline or growth' );
    metric_assert( null === taxocommerce_insights_indicators_delta( 100, $missing ), 'executive adapter rejects invalid operands' );
}
foreach ( array( 'not_observed', 'incomplete', 'stale', 'failed' ) as $state ) {
    $comparison = $class::metric_comparison( 25, 12, true, 'measured', $state );
    metric_assert( $state === $comparison['previous']['status'], 'explicit evidence state preserved: ' . $state );
    metric_assert( 'not_comparable' === $comparison['comparison']['status'] && null === $comparison['comparison']['percent_change'], 'blocked evidence cannot compare: ' . $state );
}
$complete = array( 'source'=>'gsc_property_web_final', 'days_expected'=>28, 'days_available'=>28 );
$partial = array( 'source'=>'gsc_property_web_final', 'days_expected'=>28, 'days_available'=>15 );
$different = array( 'source'=>'gsc_property_web_final', 'days_expected'=>60, 'days_available'=>60 );
foreach ( array( array(), $partial, $different ) as $previous ) {
    $coverage = $class::comparison_coverage( array( 'current'=>$complete, 'previous'=>$previous ) );
    $comparison = $class::metric_comparison( 100, 50, $coverage['comparable'] );
    metric_assert( 'not_comparable' === $comparison['comparison']['status'] && null === $comparison['comparison']['absolute_change'], 'missing/partial/unequal periods blocked' );
}
metric_assert( null === $class::gsc_metric( array( 'impressions'=>0, 'position'=>0, 'ctr'=>0 ), 'position' ), 'unmeasured position not zero' );
metric_assert( null === $class::gsc_metric( array( 'impressions'=>0, 'ctr'=>0 ), 'ctr' ), 'unmeasured CTR not zero' );
metric_assert( 0.0 === $class::gsc_metric( array( 'impressions'=>100, 'ctr'=>0 ), 'ctr' ), 'observed zero CTR retained' );
metric_assert( 0.0 === $class::gsc_metric( array( 'clicks'=>0 ), 'clicks' ), 'observed zero clicks retained' );
metric_assert( false !== strpos( seo_analista_metric_delta( 8, 12, true ), 'seo-analista-good' ), 'inverse position gain' );
metric_assert( false !== strpos( seo_analista_metric_delta( 12, 8, true ), 'seo-analista-bad' ), 'inverse position decline' );
metric_assert( false !== strpos( seo_analista_metric_delta( 20, null ), 'No comparable' ), 'unavailable metric label' );
metric_assert( false !== strpos( seo_analista_metric_delta( 20, 0 ), 'Base anterior cero' ), 'zero baseline label' );
metric_assert( false !== strpos( seo_analista_metric_delta( 20, 10, false, false ), 'No comparable' ), 'blocked period label' );
metric_assert( '—' === taxocommerce_insights_metric_number( null ) && '0' === taxocommerce_insights_metric_number( 0 ), 'display distinguishes missing and zero' );
metric_assert( '0.00%' === taxocommerce_insights_metric_number( 0, 2, 100, '%' ), 'observed zero percent display' );
echo "Insights metric comparison regression: explicit states, finite observations, comparable periods, zero baseline, legacy adapters and display OK.\n";

require $root . '/includes/analysis/analista-contenido.php';
require $root . '/includes/analysis/analista-evolucion.php';
require $root . '/includes/analysis/analista-search-console.php';
$GLOBALS['search_reads'] = array();
$report = taxocommerce_insights_search_build( 28 );
metric_assert( array( 'queries', 'queries', 'pages', 'pages', 'totals', 'totals' ) === $GLOBALS['search_reads'], 'specialist reads only the six existing local inputs, no legacy strategy or trends' );
metric_assert( hash('sha256','sc-domain:example.test') === $report['property_fingerprint'] && $report['gsc_property_coverage']['comparable'], 'exact property identity and equivalent complete windows' );
metric_assert( 50.0 === $report['metrics']['impressions']['comparison']['absolute_change'] && 0.0 === $report['metrics']['clicks']['current']['value'], 'property totals and observed zero' );
metric_assert( 3 === $report['scope']['query_rows_current'] && 2 === $report['scope']['position_rows_current'] && false === $report['scope']['samples_are_exhaustive'], 'sample count differs from observed positions; not exhaustive' );
$movement = $report['query_movement'];
metric_assert( 1 === $movement['matched_positions'] && 1 === $movement['only_current_position_sample'] && 1 === $movement['only_previous_position_sample'], 'sample membership is not a real birth or loss' );
metric_assert( 1 === $movement['movement']['improved'] && 1 === $movement['movement']['entered_top10'] && !array_key_exists('new',$movement['movement']) && !array_key_exists('lost',$movement['movement']), 'movement only from measured matched positions' );
metric_assert( 1 === $report['distribution']['current']['top3'] && 1 === $report['distribution']['current']['top10'], 'observed sample distribution' );
$data = seo_analista_get_data( 28, true );
$data['previous']['days_available'] = 15;
$partial_report = taxocommerce_insights_search_snapshot( $data, 28 );
metric_assert( null === $partial_report['query_movement']['movement'] && null === $partial_report['metrics']['impressions']['comparison']['absolute_change'], 'partial history blocks movement and metric comparison' );
$data['previous']['days_available'] = 28;
$data['period']['previous_date_to'] = '2026-10-30';
$wrong_window = taxocommerce_insights_search_snapshot( $data, 28 );
metric_assert( false === $wrong_window['gsc_property_coverage']['comparable'], 'unequal/nonadjacent actual periods blocked' );
$missing = taxocommerce_insights_search_snapshot( array(), 28 );
metric_assert( null === $missing['scope']['query_rows_current'] && null === $missing['distribution']['current'] && null === $missing['metrics']['clicks']['current']['value'], 'unavailable data not fabricated as zeros' );
$many = array_fill( 0, 50, $data['queries'][0] );
metric_assert( 40 === count( taxocommerce_insights_search_sample( $many, 'query', 40 ) ), 'bounded sample export' );
ob_start();
taxocommerce_insights_search_render( $report );
$html = ob_get_clean();
metric_assert( false !== strpos($html,'Solo en muestra actual') && false !== strpos($html,'Saldo Top 10 (coincidentes)') && false !== strpos($html,'Consultas principales'), 'same structured evidence rendered without strategy' );
echo "Insights Search Console: scoped collector, actual windows, bounded samples, observed positions and neutral movement OK.\n";

$GLOBALS['search_reads'] = array();
$query_only = seo_analista_get_data(28,true,false);
metric_assert(array('queries','queries','totals','totals') === $GLOBALS['search_reads'] && array() === $query_only['pages'] && array() === $query_only['previous_pages'],'real query-only collector does not read pages or legacy rankings');
echo "Insights query-only evidence collector: four local inputs, no page reads OK.\n";
