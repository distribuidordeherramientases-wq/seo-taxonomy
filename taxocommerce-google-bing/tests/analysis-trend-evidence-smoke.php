<?php
/**
 * Exercise the real trend selectors with bounded, local evidence fixtures.
 * No WordPress database, network requests or external credentials.
 */
define( 'ABSPATH', __DIR__ );
function __( $message, $domain = '' ) { return $message; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $key ) ); }
function seo_analista_days( $days ) { return (int) $days; }
function seo_analista_clean_query( $value ) { return trim( (string) $value ); }
function seo_analista_normalize_text( $value ) { return strtolower( trim( (string) $value ) ); }
function seo_analista_query_is_actionable( $query ) { return '' !== $query; }
function seo_analista_intent( $query ) { return 'comercial'; }
function seo_analista_rows_map( $rows, $key ) { return array_column( $rows, null, $key ); }
function seo_analista_get_data( $days ) { $GLOBALS['data_calls']++; return $GLOBALS['trend_data']; }
function seo_google_trends_market_summary( $limit ) {
    $GLOBALS['trends_calls']++;
    return array_slice( $GLOBALS['market_rows'], 0, $limit );
}
function seo_google_opportunity_catalog_context( $query, $seeds = array() ) {
    $GLOBALS['catalog_calls'][] = $query;
    return array( 'product_count'=>3 );
}
function seo_analista_local_category_context( $query ) {
    $GLOBALS['local_calls'][] = $query;
    return array();
}
function seo_analista_action_meta( $action ) { return array( 'label'=>$action,'channel'=>'seo' ); }
function must_pass( $condition, $message ) { if ( ! $condition ) throw new RuntimeException( $message ); }
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/analysis/analista-estrategia.php';
require $root . '/includes/analysis/analista-mercado.php';
$GLOBALS['catalog_calls'] = array();
$GLOBALS['local_calls'] = array();
$GLOBALS['data_calls'] = 0;
$GLOBALS['trends_calls'] = 0;
$GLOBALS['market_rows'] = array();
for ( $i = 1; $i <= 500; $i++ ) {
    $GLOBALS['market_rows'][] = array(
        'query'=>'Market ' . $i, 'score'=>$i / 5, 'signal_kind'=>'market', 'max_growth'=>20,
    );
}
$market = seo_analista_market_signals( 20 );
must_pass( 20 === count($market) && 20 === count($GLOBALS['catalog_calls']), '500 market candidates enrich only selected twenty' );
must_pass( 'Market 500' === $market[0]['query'] && 'Market 481' === $market[19]['query'], 'market rank and shortlist preserved' );
must_pass( 3 === $market[0]['catalog']['product_count'], 'selected rows retain catalog' );
$complete = array( 'source'=>'gsc_property_web_final','days_expected'=>90,'days_available'=>90 );
$partial = array( 'source'=>'query_page_partial','days_expected'=>90,'days_available'=>60 );
$current = array();
$previous = array();
for ( $i = 1; $i <= 100; $i++ ) {
    $current[] = array( 'query_hash'=>'q'.$i,'query_text'=>'Query '.$i,'impressions'=>100+$i*10,'position'=>5 );
    $previous[] = array( 'query_hash'=>'q'.$i,'query_text'=>'Query '.$i,'impressions'=>10,'position'=>20 );
}
$current[] = array( 'query_hash'=>'missing','query_text'=>'No historic row','impressions'=>100000,'position'=>1 );
$current[] = array( 'query_hash'=>'zero','query_text'=>'Zero denominator','impressions'=>100000,'position'=>1 );
$previous[] = array( 'query_hash'=>'zero','query_text'=>'Zero denominator','impressions'=>0,'position'=>20 );
$data = array( 'current'=>$complete,'previous'=>$partial,'queries'=>$current,'previous_queries'=>$previous );
$GLOBALS['trend_data'] = $data;
$GLOBALS['catalog_calls'] = array();
$GLOBALS['local_calls'] = array();
must_pass( array() === seo_analista_search_acceleration(90,20), 'incomplete GSC periods cannot generate acceleration' );
must_pass( 0 === count($GLOBALS['catalog_calls']) && 0 === count($GLOBALS['local_calls']), 'invalid comparison does not touch catalog' );
$data['previous'] = $complete;
$GLOBALS['trend_data'] = $data;
$calls = $GLOBALS['data_calls'];
$accel = seo_analista_search_acceleration(90,20,$data);
must_pass( $calls === $GLOBALS['data_calls'], 'supplied dataset reused without extra retrieval' );
must_pass( 20 === count($accel) && 20 === count($GLOBALS['catalog_calls']) && 20 === count($GLOBALS['local_calls']), 'acceleration enrichment is limited' );
$names = array_column($accel,'query');
must_pass( !in_array('No historic row',$names,true) && !in_array('Zero denominator',$names,true), 'absent or zero denominator not reported as growth' );
foreach ($accel as $row) {
    must_pass( 10.0 === $row['previous_impressions'] && $row['delta_impressions'] === $row['impressions'] - 10.0, 'measured baseline and exact delta' );
    must_pass( $row['raw_growth'] > 0 && 15.0 === $row['position_gain'], 'real acceleration preserved' );
}
$before = array($GLOBALS['data_calls'],$GLOBALS['trends_calls'],count($GLOBALS['catalog_calls']));
$work = seo_analista_trend_work(90,100,array_slice($market,0,3),array_slice($accel,0,3));
must_pass( count($work) === 6, 'both independent sources retained in recommendations' );
must_pass( $before === array($GLOBALS['data_calls'],$GLOBALS['trends_calls'],count($GLOBALS['catalog_calls'])), 'provided signal lists are not fetched or enriched again' );
$work = seo_analista_trend_work(90,100,array_slice($market,0,3),array());
must_pass( count($work) === 3, 'empty acceleration list does not block Trends or trigger a recalculation' );
must_pass( $before === array($GLOBALS['data_calls'],$GLOBALS['trends_calls'],count($GLOBALS['catalog_calls'])), 'explicit empty list reused' );
$core = file_get_contents($root.'/includes/analysis/analista-core.php');
must_pass( false !== strpos($core, "seo_analista_top_opportunities(\$queries, !empty(\$coverage['comparable']) ? \$previous_queries : array(), 40)"), 'partial periods do not add historical bonus to current shortlist' );
echo "Insights trend evidence: comparable periods, observed baseline, 500-to-20 shortlist, source independence and reuse OK.\n";
