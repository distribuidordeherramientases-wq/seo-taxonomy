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
