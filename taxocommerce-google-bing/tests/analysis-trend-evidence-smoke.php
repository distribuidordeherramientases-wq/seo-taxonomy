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
function seo_analista_get_data( $days, $evidence_only = false, $include_pages = true ) { $GLOBALS['data_calls']++; $GLOBALS['last_data_scope'] = array($evidence_only,$include_pages); return $GLOBALS['trend_data']; }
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

function sanitize_text_field( $value ) { return trim(strip_tags((string)$value)); }
function esc_html( $value ) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }
function esc_html__( $value, $domain = '' ) { return esc_html($value); }
function number_format_i18n( $value, $decimals = 0 ) { return number_format((float)$value,$decimals); }
function seo_google_trends_meta_decode( $value ) { return is_array($value) ? $value : array(); }
function seo_google_trends_get_signals( $limit, $read_only, &$state ) {
    must_pass(500 === $limit && true === $read_only,'bounded local read only');
    ++$GLOBALS['stored_reads'];
    $state = $GLOBALS['stored_state'];
    return $GLOBALS['stored_market'];
}
require $root . '/includes/analysis/analista-contenido.php';
require $root . '/includes/analysis/analista-search-console.php';
require $root . '/includes/analysis/analista-tendencias.php';
$base = array('query_text'=>'Query 100','seed'=>'seed A','geo'=>'FR','timeframe'=>'today 12-m','observed_at'=>'2026-11-22 10:00:00','imported_at'=>'2026-11-23 09:00:00','trend_value'=>5000);
$GLOBALS['stored_market'] = array(
    array('provider'=>'public_explore','result_type'=>'rising','is_breakout'=>1) + $base,
    array('provider'=>'public_explore','result_type'=>'top','trend_value'=>90) + $base,
    array('provider'=>'public_autocomplete','result_type'=>'suggestion','trend_value'=>0,'timeframe'=>'discovery') + $base,
    array('provider'=>'trending_now_rss','result_type'=>'trending_now','signal_meta'=>array('traffic'=>1000,'traffic_label'=>'1000+'),'timeframe'=>'now_24h') + $base,
    array('provider'=>'public_explore','result_type'=>'interest','signal_meta'=>array('anchor'=>'Anchor','anchor_avg'=>20,'anchor_index'=>150,'average'=>30,'recent'=>24,'previous'=>30,'change_pct'=>-20,'points'=>12)) + $base,
    array('provider'=>'public_explore','result_type'=>'interest','signal_meta'=>array('anchor'=>'Anchor','anchor_avg'=>0,'average'=>20,'recent'=>20,'previous'=>0,'change_pct'=>100,'points'=>12)) + $base,
    array('provider'=>'external','result_type'=>'unknown','trend_value'=>999) + $base,
);
$GLOBALS['stored_reads'] = 0;
$GLOBALS['stored_state'] = 'observed_sample';
$data['ready'] = true;
$data['period'] = array('date_from'=>'2026-09-01','date_to'=>'2026-11-29','previous_date_from'=>'2026-06-03','previous_date_to'=>'2026-08-31');
$data['property_fingerprint'] = hash('sha256','sc-domain:example.test');
$data['previous_queries'][99]['position'] = 0;
$GLOBALS['trend_data'] = $data;
$before = array(count($GLOBALS['catalog_calls']),count($GLOBALS['local_calls']),$GLOBALS['data_calls'],$GLOBALS['trends_calls']);
$report = taxocommerce_insights_trends_build(90);
must_pass(1 === $GLOBALS['stored_reads'] && array(true,false) === $GLOBALS['last_data_scope'],'one market read and query-only evidence collector');
must_pass($before === array(count($GLOBALS['catalog_calls']),count($GLOBALS['local_calls']),$GLOBALS['data_calls']-1,$GLOBALS['trends_calls']),'no catalog enrichment or legacy market summary');
$market = $report['market']['items'];
// Group-aware selection can move the second interest row after other types.
$market = array_merge(array_slice($market,0,5),array_slice($market,6,1),array_slice($market,5,1));
must_pass(7 === count($market) && 'Query 100' === $market[0]['query'] && 'Query 100' === $market[1]['query'],'same query from distinct observations remains separate');
must_pass('related_growth_pct' === $market[0]['metric'] && true === $market[0]['breakout'] && null === $market[0]['value'],'breakout qualitative not exact percent');
must_pass('related_interest_index' === $market[1]['metric'] && 90.0 === $market[1]['value'],'top index not growth percent');
must_pass('discovery_only' === $market[2]['metric'] && null === $market[2]['value'],'autocomplete discovery not demand');
must_pass('approximate_searches' === $market[3]['metric'] && 1000.0 === $market[3]['value'] && 'now_24h' === $market[3]['source_timeframe'],'RSS estimate and independent source timeframe');
must_pass(150.0 === $market[4]['value'] && -20.0 === $market[4]['details']['interest_change_pct'] && null === $market[5]['value'] && null === $market[5]['details']['interest_change_pct'],'anchor-relative values, negative direction and zero baseline preserved');
must_pass(null === $market[6]['value'] && 'FR' === $market[0]['geo'] && '2026-11-22 10:00:00' === $market[0]['observed_at'],'unknown units suppressed, geography and observation date preserved');
$own = $report['own_search']['items'];
must_pass(60 === count($own) && 'Query 100' === $own[0]['query'] && null === $own[0]['previous_position'] && null === $own[0]['position_gain'],'own-search evidence ordered by delta, missing position not zero');
must_pass(!isset($own[0]['score']) && !isset($own[0]['catalog']) && !in_array('No historic row',array_column($own,'query'),true),'no priorities, no invented baseline');
$GLOBALS['trend_data']['period']['previous_date_from'] = '2026-06-02';
$invalid = taxocommerce_insights_trends_build(90);
must_pass('not_comparable' === $invalid['own_search']['state'] && 7 === count($invalid['market']['items']),'incompatible GSC window does not block external signals');
$csv = taxocommerce_insights_trend_market_row(array('provider'=>'csv','result_type'=>'rising','query_text'=>'imported','trend_value'=>0,'observed_at'=>'2026-11-29 10:00:00'));
must_pass(null === $csv['value'] && 'import_timestamp_not_market_date' === $csv['observation_basis'],'CSV defaults and import timestamps are not measurements');
$GLOBALS['stored_market'] = array_merge(array_fill(0,499,$GLOBALS['stored_market'][3]),array($GLOBALS['stored_market'][2]));
$GLOBALS['trend_data'] = $data;
$bounded = taxocommerce_insights_trends_build(90);
must_pass(500 === $bounded['market']['sample_rows'] && 100 === $bounded['market']['exported'] && 'public_autocomplete' === $bounded['market']['items'][1]['provider'],'bounded export includes other source types present in sample');
$GLOBALS['stored_state'] = 'unavailable';
$GLOBALS['stored_market'] = array();
$missing = taxocommerce_insights_trends_build(90);
must_pass(null === $missing['market']['sample_rows'] && 60 === count($missing['own_search']['items']),'missing external source does not block own-search evidence');
ob_start();
taxocommerce_insights_trends_render($report);
$html = ob_get_clean();
must_pass(false !== strpos($html,'Señales externas') && false !== strpos($html,'Aceleraciones observadas de Search Console') && false !== strpos($html,'Descubrimiento sin medición de demanda'),'independent evidence rendered from saved snapshot');
echo "Insights Trends report: independent source units, dates, read limits, observed baseline and neutral rendering OK.\n";
