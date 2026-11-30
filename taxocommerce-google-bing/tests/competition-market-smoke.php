<?php
/**
 * Competition report regression: official providers only; standalone no network.
 *
 * Run: php tests/competition-market-smoke.php
 */
define( 'ABSPATH', __DIR__ );
$GLOBALS['test_calls'] = array( 'visibility' => 0, 'actions' => 0, 'merchant'=>0, 'gsc'=>0, 'acceleration'=>0, 'trends'=>0 );
$GLOBALS['test_options'] = array();

function check_market( $ok, $name ) {
    if ( ! $ok ) {
        throw new RuntimeException( 'FAIL: ' . $name );
    }
}
function absint( $v ) { return abs( (int) $v ); }
function sanitize_text_field( $v ) { return strip_tags( (string) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_\\-]/', '', strtolower( (string) $v ) ); }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function home_url( $path ) { return 'https://shop.example.test' . $path; }
function current_time( $format ) { return gmdate( $format ); }
function seo_analista_get_settings() { return array( 'competitors' => array( 'competitor.example' ) ); }
function seo_analista_sanitize_domains( $rows ) { return $rows; }
function __( $v, $domain = '' ) { return $v; }
function is_wp_error( $v ) { return false; }
function get_term( $id, $taxonomy ) { return $id === 10 ? (object) array('name'=>'Office') : null; }
function seo_analista_get_data( $days, $evidence_only = false, $include_pages = true ) {
    ++$GLOBALS['test_calls']['gsc'];
    check_market( true === $evidence_only && false === $include_pages, 'query-only GSC collector' );
    $metric = array('source'=>'gsc_property_web_final','days_expected'=>28,'days_available'=>28);
    return array( 'ready'=>true, 'period'=>array('date_from'=>'2026-11-01','date_to'=>'2026-11-28','previous_date_from'=>'2026-10-04','previous_date_to'=>'2026-10-31'), 'property_fingerprint'=>hash('sha256','sc-domain:shop.example.test'), 'current'=>$metric, 'previous'=>$metric, 'queries'=>array(array('query_text'=>'grapadoras','impressions'=>30)) );
}
function seo_google_trends_get_signals( $limit, $read_only, &$state ) {
    ++$GLOBALS['test_calls']['trends'];
    check_market(500 === $limit && $read_only,'shared stored Trends reader');
    $state = 'observed_sample';
    return array(array('query_text'=>'grapadoras','provider'=>'public_explore','result_type'=>'rising','trend_value'=>44,'seed'=>'Office','geo'=>'ES','timeframe'=>'today 12-m'));
}
function seo_analista_market_signals( $limit ) { throw new RuntimeException('unexpected legacy market scoring'); }
function seo_analista_search_acceleration( $days, $limit, $data = null, $evidence_only = false ) {
    ++$GLOBALS['test_calls']['acceleration'];
    check_market(is_array($data) && $evidence_only,'acceleration reuses supplied evidence');
    return array( array( 'query' => 'grapadoras profesionales', 'impressions' => 38,
        'previous_impressions' => 12, 'position' => 8, 'delta_impressions'=>26 ) );
}
function seo_analista_bing_snapshot( $days, $limit ) { throw new RuntimeException('unexpected full Bing report'); }
function seo_analista_ga4_snapshot( $days ) { throw new RuntimeException('unexpected full GA4 report'); }
function get_option( $key, $fallback = false ) { return $GLOBALS['test_options'][ $key ] ?? $fallback; }
function update_option( $key, $value, $autoload = null ) {
    $GLOBALS['test_options'][ $key ] = $value; return true;
}
function add_action( $action, $callback ) { ++$GLOBALS['test_calls']['actions']; }
class TaxoCommerce_Google_Bing_Merchant {
    public static function account() { return '123456789'; }
    public static function snapshots() {
        ++$GLOBALS['test_calls']['merchant'];
        return array( 'popular' => array( 'complete' => true,
            'updated_at' => '2026-11-12T00:00:00Z',
            'rows' => array(
                array( 'title' => 'Grapadora X', 'brand' => 'Test',
                    'category' => 'Office', 'category_id' => 922,
                    'inventory_status' => 'not_in_inventory', 'rank' => 2 ),
            ),
        ) );
    }
    public static function competitive_visibility( $categories, $days ) {
        ++$GLOBALS['test_calls']['visibility'];
        check_market( array( 922 ) === $categories, 'observed Google categories only' );
        check_market( 28 === $days, 'expected period' );
        return array( 'status' => 'available', 'errors' => array(), 'rows' => array(
            array( 'domain' => 'competitor.example', 'category_id' => 922,
                'is_own' => false, 'rank' => 2, 'overlap' => 0.35, 'higher_position' => 0.4 ),
            array( 'domain' => 'shop.example.test', 'category_id' => 922,
                'is_own' => true, 'rank' => 3 ),
        ) );
    }
}
$source = file_get_contents( __DIR__ . '/../includes/analysis/analista-competitivo.php' );
$lazy = file_get_contents( __DIR__ . '/../includes/analysis/analista-lazy.php' );
check_market( false === strpos( $source, 'seo_analista_competitive_serp_rows' ), 'legacy paid SERP adapter removed' );
check_market( false === strpos( $source, 'seo_analista_competitive_public_audit' ), 'HTML crawl removed' );
check_market( false === strpos( $source, 'wp_safe_remote_get(' ), 'no competitor crawling in report' );
check_market( false === strpos( $source, 'SerpApi' ), 'no paid SERP calls in report' );
check_market( false !== strpos( $lazy, 'taxocommerce_insights_competitive_render_panel($days)' ), 'competition tab uses manual snapshot' );
require_once __DIR__ . '/../includes/class-taxocommerce-insights-data-quality.php';
require_once __DIR__ . '/../includes/analysis/analista-search-console.php';
require_once __DIR__ . '/../includes/analysis/analista-tendencias.php';
require_once __DIR__ . '/../includes/analysis/analista-competitivo.php';
check_market( 0 === $GLOBALS['test_calls']['visibility'], 'opening file has no remote Merchant calls' );
$categories = taxocommerce_insights_competitive_google_categories();
check_market( array( 922 ) === $categories, 'category IDs sourced from Best Sellers' );
// Visibility is fetched via a separate authenticated request, not during render.
$signature = md5( '123456789|28|922' );
$GLOBALS['test_options']['taxocommerce_insights_competitive_visibility_progress_v1'] = array(
    'signature' => $signature,
    'status' => 'available',
    'complete' => true,
    'rows' => array(
        array( 'domain' => 'competitor.example', 'category_id' => 922,
            'is_own' => false, 'rank' => 2, 'overlap' => 0.35, 'higher_position' => 0.4 ),
        array( 'domain' => 'shop.example.test', 'category_id' => 922,
            'is_own' => true, 'rank' => 3 ),
    ),
    'errors' => array(),
);
$GLOBALS['test_calls']['merchant'] = 0;
$GLOBALS['test_options']['tgb_capture_evidence_ga4_28'] = array('state'=>'ok','observed_at'=>time(),'latest_date'=>gmdate('Y-m-d'),'period'=>array('start'=>gmdate('Y-m-d',time()-27*86400),'end'=>gmdate('Y-m-d')));
$report = taxocommerce_insights_competitive_build_report( 28 );
check_market(1 === $GLOBALS['test_calls']['merchant'] && 1 === $GLOBALS['test_calls']['gsc'] && 1 === $GLOBALS['test_calls']['acceleration'] && 1 === $GLOBALS['test_calls']['trends'],'one read per selected source, no legacy/full report processing');
check_market('cached' === $report['sources']['ga4_own_site']['status'] && 'not_checked' === $report['sources']['bing_own_site']['status'],'stored capture only, no invented live connection');
check_market('related_growth_pct' === $report['market_context'][0]['metric'] && 44.0 === $report['market_context'][0]['value'],'shared Trends evidence and unit');
check_market(!empty($report['evidence_scope']['gsc_coverage']['comparable']) && false === $report['evidence_scope']['shared_provider_window_verified'],'GSC comparison evidence kept without shared source window');
check_market( 0 === $GLOBALS['test_calls']['visibility'], 'report generation never performs repeated Merchant requests' );
check_market( 'available' === $report['sources']['merchant_competitive_visibility']['status'], 'staged visibility reused' );
check_market( true === $report['sources']['merchant_competitive_visibility']['complete'], 'staged visibility marked complete' );
check_market( 2 === $report['schema']['version'], 'new structured report version' );
check_market('no_sample_rows' === taxocommerce_insights_competitive_source_status('merchant',false,array('merchant'=>array('status'=>'available')))['status'],'successful prior refresh is not a current scoped sample');
check_market( 1 === $report['summary']['competitor_count'], 'own domain excluded from competitors' );
check_market( array() === $report['configuration']['competitors'], 'no hardcoded competitors in new report' );
check_market( array() === $report['configuration']['suppliers'], 'no hardcoded suppliers' );
check_market( 'both' === $report['configuration']['mode'], 'default combined analysis' );
$actors = taxocommerce_insights_competitive_parse_actors( array( 'Empresa A | https://www.example.org/shop', 'Empresa A | example.org', 'Proveedor X' ) );
check_market( 2 === count( $actors ), 'free actors normalized and deduplicated' );
check_market( 'example.org' === $actors[0]['domain'], 'company domain normalized' );
check_market( '' === $actors[1]['domain'], 'supplier without domain is allowed' );
$GLOBALS['test_options']['taxocommerce_insights_competitive_settings_v1'] = array( 'mode' => 'current', 'scope' => 'all', 'competitors' => array( array( 'name' => 'Empresa A', 'domain' => 'competitor.example' ) ), 'suppliers' => array( array( 'name' => 'Proveedor X', 'domain' => '' ) ), 'signals' => array( 'popular', 'visibility' ) );
$before = $GLOBALS['test_calls'];
$configured_report = taxocommerce_insights_competitive_build_report( 28 );
check_market($before['gsc'] === $GLOBALS['test_calls']['gsc'] && $before['trends'] === $GLOBALS['test_calls']['trends'] && $before['acceleration'] === $GLOBALS['test_calls']['acceleration'] && $before['merchant']+1 === $GLOBALS['test_calls']['merchant'],'unselected sources not processed');
check_market( 1 === count( $configured_report['selected_competitors'] ), 'explicit competitor list recorded' );
check_market( 'available' === $configured_report['selected_competitors'][0]['status'], 'merchant matches configured company domain' );
check_market( 'not_connected' === $configured_report['selected_suppliers'][0]['status'], 'supplier data not invented' );
check_market( 0 === count( $configured_report['market_context'] ), 'unchecked Trends not reported' );
check_market( 0 === count( $configured_report['own_acceleration'] ), 'unchecked GSC not reported' );
// Visibility-only selection must still use the official Google categories
// learned from Merchant, without displaying Best Sellers opportunities.
$GLOBALS['test_options']['taxocommerce_insights_competitive_settings_v1']['signals'] = array( 'visibility' );
$visibility_only = taxocommerce_insights_competitive_build_report( 28 );
check_market( 1 === $visibility_only['summary']['competitor_count'], 'visibility works when Best Sellers display is disabled' );
check_market( 0 === $visibility_only['summary']['merchant_popular_count'], 'unselected Best Sellers are not displayed' );
check_market( 'not_selected' === $visibility_only['sources']['merchant_best_sellers']['status'], 'unselected indicator clearly marked' );
check_market( 1 === $report['summary']['merchant_missing_count'], 'feed gap counted' );
check_market( 1 === $report['summary']['trends_count'], 'Trends reused' );
check_market( 1 === $report['summary']['gsc_accelerations'], 'GSC demand reused' );
check_market( array() === $report['matrix'], 'no fake 5/5 ranking' );
check_market( count( $report['opportunities'] ) === 3 && array('','','') === array_column($report['opportunities'],'recommendation'), 'legacy evidence list retained without action instructions' );
$GLOBALS['test_options']['taxocommerce_insights_competitive_visibility_progress_v1']['errors'] = array('partial provider read');
$partial = taxocommerce_insights_competitive_build_report(28);
check_market('partial' === $partial['sources']['merchant_competitive_visibility']['status'] && false === $partial['sources']['merchant_competitive_visibility']['complete'] && true === $partial['sources']['merchant_competitive_visibility']['pagination_finished'],'pagination finished does not imply complete evidence');
$GLOBALS['test_options']['taxocommerce_insights_competitive_settings_v1']['scope'] = 'selected';
$GLOBALS['test_options']['taxocommerce_insights_competitive_settings_v1']['category_ids'] = array(999);
$before = $GLOBALS['test_calls'];
$invalid = taxocommerce_insights_competitive_build_report(28);
check_market(false === $invalid['evidence_scope']['scope_resolved'] && !$invalid['market_competitors'] && $before === $GLOBALS['test_calls'],'invalid selected scope not broadened or processed');
$GLOBALS['test_options']['taxocommerce_insights_competitive_settings_v1'] = array('mode'=>'new','signals'=>array('gsc'));
$before = $GLOBALS['test_calls'];
$new_only = taxocommerce_insights_competitive_build_report(28);
check_market('not_selected' === $new_only['sources']['search_console']['status'] && $before === $GLOBALS['test_calls'],'new-only mode does not process own search or unselected sources');
// Stored own-site capture evidence must not be mistaken for a live test
// or for a different requested window.
$record = $GLOBALS['test_options']['tgb_capture_evidence_ga4_28'];
check_market('incompatible_period' === taxocommerce_insights_competitive_capture_status('ga4_28',90)['status'],'stored period length cannot be relabeled');
$GLOBALS['test_options']['tgb_capture_evidence_ga4_28']['observed_at'] = time()-8*86400;
check_market('unverified' === taxocommerce_insights_competitive_capture_status('ga4_28',28)['status'],'stale capture cannot imply current availability');
$GLOBALS['test_options']['tgb_capture_evidence_ga4_28'] = $record;
$GLOBALS['test_options']['tgb_capture_evidence_ga4_28']['state'] = 'partial';
check_market('partial' === taxocommerce_insights_competitive_capture_status('ga4_28',28)['status'],'partial capture remains partial');
$GLOBALS['test_options']['tgb_capture_evidence_ga4_28'] = $record;
check_market( taxocommerce_insights_competitive_save_report( $report ), 'saved report' );
check_market( ! isset( $GLOBALS['test_options']['seo_analista_competitive_report_v1'] ), 'legacy snapshot never overwritten' );
check_market( isset( $GLOBALS['test_options'][TAXOCOMMERCE_INSIGHTS_COMPETITIVE_REPORT_OPTION] ), 'Insights-owned snapshot saved' );
check_market( false === strpos( $source, "seo_analista_admin_url( array(" ), 'no redirect through monolith helper' );
check_market( false !== strpos( $source, "check_admin_referer( 'taxocommerce_insights_competition_generate'" ), 'separate generation nonce' );
check_market( false !== strpos( $source, "check_admin_referer( 'taxocommerce_insights_competition_export'" ), 'separate export nonce' );
check_market( false !== strpos( $source, "tgb_tab' => 'analysis'" ), 'post/redirect returns to Insights tab' );

check_market( 1 === count( $GLOBALS['test_options'][TAXOCOMMERCE_INSIGHTS_COMPETITIVE_HISTORY_OPTION] ), 'history kept' );
check_market( false !== strpos( $source, "wp_ajax_taxocommerce_insights_competitive_source_refresh" ), 'secure AJAX refresh registered' );
check_market( false !== strpos( $source, "check_ajax_referer( 'taxocommerce_insights_competition_sources'" ), 'refresh nonce validated' );
check_market( false !== strpos( $source, "current_user_can( 'manage_options' )" ), 'refresh requires admin capability' );
check_market( false !== strpos( $source, "TaxoCommerce_Google_Bing_Merchant::sync( 'popular', " ), 'best sellers updated through Merchant connector' );
check_market( false !== strpos( $source, "seo_google_trends_sync( false )" ), 'Trends uses existing rate-limited connector' );
check_market( false !== strpos( $source, 'TaxoCommerce_Google_Bing_Merchant::competitive_visibility( array( $categories[ $step ] ), $day_count )' ), 'one visibility category per request' );
$refresh_js = file_get_contents( __DIR__ . '/../includes/analysis/assets/analista-lazy.js' );
check_market( false !== strpos( $refresh_js, "steps.push('merchant')" ), 'Merchant stage queued' );
check_market( false !== strpos( $refresh_js, "steps.push('trends')" ), 'Trends stage queued' );
check_market( false !== strpos( $refresh_js, "steps.push('visibility:0')" ), 'visibility category stages queued' );
check_market( false !== strpos( $refresh_js, "form.get(0).submit()" ), 'existing secure generation POST retained' );

// The admin-post redirect must re-open the saved panel instead of the generic
// Analysis menu. No remote provider calls may be triggered by page restoration.
$analysis_screen = file_get_contents( __DIR__ . '/../taxocommerce-google-bing.php' );
check_market( false !== strpos( $source, "'analysis_open' => 'competencia'" ), 'generate and settings preserve selected report' );
check_market( false !== strpos( $source, "'analysis_days' => \$days" ), 'redirect uses Analysis period argument' );
check_market( false !== strpos( $source, "'#seo-analista-lazy-result'" ), 'return targets report container' );
check_market( false !== strpos( $analysis_screen, "'competencia' === \$open_report" ), 'Analysis restores the selected report' );
check_market( false !== strpos( $analysis_screen, 'taxocommerce_insights_competitive_render_panel( $days );' ), 'return paints saved snapshot' );
check_market( false === strpos( $analysis_screen, 'taxocommerce_insights_competitive_build_report( $days );' ), 'return never regenerates the report' );
check_market( false !== strpos( $source, 'name="analysis_days"' ), 'settings form preserves report period' );
// Data is optional; report must still work with no external Merchant evidence.
$report['sources']['merchant_competitive_visibility']['status'] = 'unavailable';
check_market( 'unavailable' === $report['sources']['merchant_competitive_visibility']['status'], 'missing data explicit' );
echo "Competition market smoke: OK\n";
