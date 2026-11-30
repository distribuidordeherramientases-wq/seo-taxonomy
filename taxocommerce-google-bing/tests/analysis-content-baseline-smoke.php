<?php
/**
 * Real editorial row builder, strategy and evidence regression, local fixtures.
 * No provider calls or WordPress database required.
 */
define( 'ABSPATH', __DIR__ );
function __( $message, $domain = '' ) { return $message; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function wp_strip_all_tags( $value ) { return strip_tags($value); }
function strip_shortcodes( $value ) { return $value; }
function wp_parse_url( $value, $component = -1 ) { return parse_url($value, $component); }
function untrailingslashit( $value ) { return rtrim($value, '/\\'); }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function number_format_i18n( $number, $decimals = 0 ) { return number_format($number,$decimals); }
function seo_analista_normalize_text( $value ) { return strtolower(trim($value)); }
function seo_analista_intent( $value ) { return 'comercial'; }
function must_pass( $condition, $message ) { if (!$condition) throw new RuntimeException($message); }
$root = dirname(__DIR__);
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/analysis/analista-literatura.php';
require $root . '/includes/analysis/analista-estrategia.php';
require $root . '/includes/analysis/analista-validacion.php';

$complete = array('source'=>'gsc_property_web_final','days_expected'=>90,'days_available'=>90);
$partial = array('source'=>'query_page_partial','days_expected'=>90,'days_available'=>60);
$current = array('page_url'=>home_url('/example/'),'impressions'=>100,'clicks'=>5,'position'=>15,'ctr'=>0.05,'queries'=>4);
$prior = array('page_url'=>home_url('/example/'),'impressions'=>40,'clicks'=>1,'position'=>23,'ctr'=>0.025,'queries'=>3);
$data = array('current'=>$complete,'previous'=>$partial,'pages'=>array($current),'previous_pages'=>array($prior));
list($now,$old) = seo_analista_page_metric_maps($data);
must_pass($now['/example'] === $current && array() === $old,'partial historical rows excluded, current rows retained');
$data['previous'] = $complete;
list($now,$old) = seo_analista_page_metric_maps($data);
must_pass($old['/example'] === $prior,'complete comparable page history retained');
must_pass(0 === seo_analista_gsc_demand_score(array(),array()),'missing position/demand does not receive points');
must_pass(seo_analista_gsc_demand_score(array('impressions'=>25,'position'=>0)) === seo_analista_gsc_demand_score(array('impressions'=>25,'position'=>101)), 'unknown position does not earn top 20 bonus');
must_pass(seo_analista_gsc_demand_score($current,$prior) > seo_analista_gsc_demand_score($current,array()), 'observed growth still contributes');
must_pass(seo_analista_gsc_demand_score($current,array('impressions'=>0)) > seo_analista_gsc_demand_score($current,array()), 'observed zero differs from missing baseline');

function fixture_row( $now, $old ) {
    return seo_analista_build_entity_work_row('product',17,'Example drill for precise work',home_url('/example/'),array(
        'title'=>'Example drill for precise work','content'=>'Short product text.','excerpt'=>'Drill.',
        'seo_meta'=>array('title'=>'Drill','description'=>'Drill specifications'),
    ),$now,$old,2,1);
}
$optional_profile = seo_analista_content_issue_profile('product',array('title'=>'Example drill','content'=>'Short product text','excerpt'=>'Drill'),array('title'=>'Drill','description'=>'Drill'),null,0,1);
must_pass(!in_array('Sin Vocabulary asociado.',$optional_profile['issues'],true),'unavailable optional vocabulary is not an issue');
$missing = fixture_row($current,array());
must_pass(false === $missing['metrics']['comparison_available'] && null === $missing['metrics']['previous_impressions'] && null === $missing['metrics']['impressions_delta'] && null === $missing['metrics']['impressions_growth_pct'], 'absent prior has explicit nulls');
must_pass(100.0 === $missing['metrics']['impressions'] && 5.0 === $missing['metrics']['clicks'] && !empty($missing['issues']), 'current evidence and genuine editorial controls retained');
$observed = fixture_row($current,$prior);
must_pass(true === $observed['metrics']['comparison_available'] && 40.0 === $observed['metrics']['previous_impressions'] && 60.0 === $observed['metrics']['impressions_delta'] && 150.0 === $observed['metrics']['impressions_growth_pct'], 'exact observed delta and percent');
must_pass(23.0 === $observed['metrics']['previous_position'] && $observed['priority'] > $missing['priority'], 'measured historical evidence preserved');
$zero = fixture_row($current,array('impressions'=>0,'position'=>0));
must_pass(true === $zero['metrics']['comparison_available'] && 0.0 === $zero['metrics']['previous_impressions'] && 100.0 === $zero['metrics']['impressions_delta'] && null === $zero['metrics']['impressions_growth_pct'], 'measured zero has delta but no percentage');
$missing_current = fixture_row(array(),$prior);
must_pass(false === $missing_current['metrics']['comparison_available'] && null === $missing_current['metrics']['impressions_delta'],'missing current row cannot prove decline');

$health = array('search_console'=>array('state'=>'ok'));
$scores = seo_analista_business_scores($missing,$health);
$observed_scores = seo_analista_business_scores($observed,$health);
must_pass(0.0 === $scores['growth']['signal'] && null === $scores['growth']['delta'] && null === $scores['growth']['previous'], 'strategy does not invent history');
must_pass($observed_scores['traffic'] > $scores['traffic'], 'real growth still raises traffic opportunity');
$evidence = seo_analista_evidence_profile($missing);
must_pass(false === $evidence['comparison_available'] && null === $evidence['previous_impressions'] && null === $evidence['absolute_delta'] && false === $evidence['growth_unstable'], 'missing history is not unstable growth or artificial penalty');
$evidence_zero = seo_analista_evidence_profile($zero);
must_pass(true === $evidence_zero['comparison_available'] && 0 === $evidence_zero['previous_impressions'] && 100.0 === $evidence_zero['absolute_delta'], 'measured zero evidence remains valid');
$enriched = seo_analista_enrich_business_row($missing,$health);
must_pass(null === $enriched['metrics']['previous_impressions'] && null === $enriched['metrics']['impressions_delta'] && null === $enriched['position_movement']['gain'] && 'unavailable' === $enriched['position_movement']['state'], 'complete strategic row retains unavailable comparison');
must_pass('NOT_COMPARABLE' === seo_analista_signal_state($enriched,$evidence)['code'], 'not comparable is not stable');
$enriched_observed = seo_analista_enrich_business_row($observed,$health);
must_pass(8.0 === $enriched_observed['position_movement']['gain'] && 'improved' === $enriched_observed['position_movement']['state'], 'measured position gain retained');
$enriched_zero = seo_analista_enrich_business_row($zero,$health);
must_pass(null === $enriched_zero['metrics']['impressions_growth_pct'] && 'unavailable' === $enriched_zero['position_movement']['state'], 'zero baseline not represented as percentage or stable position');
echo "Insights content evidence: partial history, observed zero, unknown position, strategy and evidence OK.\n";

$native_category = seo_analista_content_issue_profile('category',array('title'=>'Native WooCommerce category','content'=>'Description','category_extended_fields_available'=>false),array(),null,0,0);
must_pass(!in_array('Excerpt de categoría insuficiente.',$native_category['issues'],true) && !in_array('Categoría sin etiquetas SEO.',$native_category['issues'],true) && !in_array('Sin Vocabulary asociado.',$native_category['issues'],true),'optional extensions not required by standard WooCommerce');
