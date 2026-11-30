<?php
/** Content evidence projection and rendering without provider credentials. */
define( 'ABSPATH', __DIR__ );
function __( $value, $domain = '' ) { return $value; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain ) { return esc_html( $value ); }
function esc_url_raw( $value ) { return (string) $value; }
function esc_url( $value ) { return esc_html( $value ); }
function sanitize_text_field( $value ) { return strip_tags( (string) $value ); }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function number_format_i18n( $value, $decimals = 0 ) { return number_format( $value, $decimals ); }
function wp_parse_url( $value, $component = -1 ) { return parse_url( $value, $component ); }
function home_url( $path ) { return 'https://example.test' . $path; }
function seo_analista_path_key( $url ) { return rtrim( parse_url( $url, PHP_URL_PATH ), '/' ); }
function content_assert( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); }
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/analysis/analista-contenido.php';
require $root . '/includes/analysis/analista-estructura.php';

$url = home_url( '/store/drill/' );
$entity = array( 'type'=>'product', 'id'=>17, 'title'=>'Drill <script>', 'url'=>$url, 'edit_url'=>'https://example.test/wp-admin/post.php?post=17&action=edit' );
$row = array( 'entity'=>$entity, 'content'=>array('word_count'=>130,'vocabulary_count'=>0), 'issues'=>array('Short description'), 'priority'=>97, 'primary_action'=>array('verb'=>'rewrite'), 'recommended_changes'=>array('Rewrite it') );
$complete = array( 'source'=>'gsc_property_web_final', 'days_expected'=>28, 'days_available'=>28 );
$partial = array( 'source'=>'query_page_partial', 'days_expected'=>28, 'days_available'=>15 );
$current = array( 'page_url'=>$url, 'impressions'=>18, 'clicks'=>0, 'ctr'=>0, 'position'=>2.3, 'queries'=>10 );
$previous = array( 'page_url'=>$url, 'impressions'=>3, 'clicks'=>1, 'ctr'=>1/3, 'position'=>4 );
$foreign = array( 'page_url'=>'https://other.test/store/drill/', 'impressions'=>999 );
$variant = array( 'page_url'=>$url . '?variant=2', 'impressions'=>99, 'query_text'=>'other model' );
$data = array( 'ready'=>true,'period'=>array('date_from'=>'2026-11-01','date_to'=>'2026-11-28','previous_date_from'=>'2026-10-04','previous_date_to'=>'2026-10-31','days'=>28), 'current'=>$complete,'previous'=>$complete,'pages'=>array($current,$foreign,$variant),'previous_pages'=>array($previous) );
list( $now, $old ) = taxocommerce_insights_content_page_maps( $data );
content_assert( 2 === count($now) && 18 === $now[$url]['impressions'], 'foreign host excluded; variant distinct' );
content_assert( '' === taxocommerce_insights_content_url_key('https://other.test/store/drill/'), 'wrong site excluded' );
$queries = array();
for ( $i=0; $i<10; ++$i ) { $queries[] = array('query_text'=>'drill ' . $i, 'page_url'=>$url, 'impressions'=>2, 'clicks'=>0, 'ctr'=>0, 'position'=>2); }
$queries[] = $variant;
$queries[] = $foreign + array('query_text'=>'wrong site');
$context = taxocommerce_insights_content_context($data,array($row),$now,$old,array('/store/drill'=>$queries),false);
$report = taxocommerce_insights_content_snapshot(array($row),$context,28);
$item = $report['items'][0];
$gsc = $item['search_console'];
content_assert( 18.0 === $gsc['current']['impressions'] && 0.0 === $gsc['current']['clicks'] && 15.0 === $gsc['impressions_delta'], 'observed data and measured zero preserved' );
content_assert( 10 === $gsc['observed_query_rows'] && 8 === count($gsc['query_sample']) && 'drill 0' === $gsc['query_sample'][0]['query'], 'bounded real queries, exact URL only' );
content_assert( null === $item['content']['vocabulary_count'], 'optional vocabulary not zero' );
content_assert( !isset($item['priority']) && !isset($item['primary_action']) && !isset($item['recommended_changes']) && 1 === $report['scope']['exported'], 'neutral structured report' );
$data['previous'] = $partial;
$context = taxocommerce_insights_content_context($data,array($row),$now,$old,array(),true);
$report = taxocommerce_insights_content_snapshot(array($row),$context,28);
$gsc = $report['items'][0]['search_console'];
content_assert( 3.0 === $gsc['previous']['impressions'] && false === $gsc['comparison_available'] && null === $gsc['impressions_delta'], 'partial history retained without misleading comparison' );
$data['previous'] = $complete;
$context = taxocommerce_insights_content_context($data,array($row),array(),array($url=>array('impressions'=>0,'clicks'=>0,'position'=>0,'ctr'=>0)),array(),true);
$report = taxocommerce_insights_content_snapshot(array($row),$context,28);
$gsc = $report['items'][0]['search_console'];
content_assert( null === $gsc['current']['impressions'] && 0.0 === $gsc['previous']['impressions'] && null === $gsc['previous']['position'] && null === $gsc['impressions_growth_pct'], 'unknown distinct from measured zero' );
ob_start();
taxocommerce_insights_content_render($report);
$html = ob_get_clean();
content_assert( false === strpos($html,'gate READY') && false === strpos($html,'Qué hacer') && false === strpos($html,'<script>') && false !== strpos($html,'Consultas observadas'), 'safe evidence renderer without execution blocks' );
$bridge = file_get_contents($root . '/includes/analysis/analista-geo-bridge.php');
content_assert( false !== strpos($bridge, "'renderer' => 'taxocommerce_insights_content_render'") && false !== strpos($bridge, "'payload_field' => 'content_data'") && false !== strpos($bridge, "call_user_func( \$definition['renderer'], \$payload )") && false !== strpos($bridge, "\$saved_report[\$definition['payload_field']] = \$payload"), 'same registered snapshot persisted and rendered' );
echo "Insights Content report: exact local URL, observed metrics, partial history, optional Vocabulary, bounded queries and neutral renderer OK.\n";

$cat = $row;
$cat['entity']['type'] = 'category';
$cat['content']['child_count'] = 2;
$cat['content']['category_product_count'] = 14;
$cat['content']['parent_term_id'] = 0;
$ctx = taxocommerce_insights_content_context($data,array($cat,$row),$now,$old,array(),false,'structure');
$structure = taxocommerce_insights_content_snapshot(array($cat,$row),$ctx,28,'structure');
content_assert('structure_evidence' === $structure['kind'] && 1 === $structure['scope']['exported'] && 1 === $structure['scope']['candidate_total'], 'structure does not include products');
content_assert(2 === $structure['items'][0]['content']['child_count'] && 14 === $structure['items'][0]['content']['category_product_count'] && null === $structure['items'][0]['content']['vocabulary_count'], 'native hierarchy and absent optional vocabulary preserved');
content_assert(140 === $structure['scope']['export_limit'] && 70 === $structure['scope']['display_limit'], 'explicit structure limits');
$findings = taxocommerce_insights_structure_findings(array('recommendations'=>array(array('action'=>'MOVER_CATEGORIA_HUB','topic'=>'Drill family','entity'=>$cat['entity'],'catalog'=>array('products'=>14,'impressions'=>999),'evidence'=>array('Hub actual: A','Hub candidato: B'),'recommended_changes'=>array('Move now'),'priority'=>99))));
content_assert('family_alignment' === $findings[0]['signal'] && $findings[0]['heuristic'] && 14 === $findings[0]['category_product_count_sum'] && !isset($findings[0]['action']) && !isset($findings[0]['recommended_changes']) && !isset($findings[0]['priority']) && !isset($findings[0]['impressions']), 'architecture evidence not orders or falsely attributed GSC totals');
$structure['architecture'] = array('heuristics_available'=>true,'category_state'=>'observed','findings'=>$findings);
ob_start();
taxocommerce_insights_structure_render($structure);
$html = ob_get_clean();
content_assert(false !== strpos($html,'Descendencia directa') && false !== strpos($html,'Correspondencia de familia') && false === strpos($html,'Move now'), 'structure renderer uses evidence');
echo "Insights Structure report: shared evidence, bounded scope, native hierarchy and neutral architecture findings OK.\n";

/* Exercise the real collector, not only its projection. SQL reads of
 * unrelated products or posts throw immediately in this fixture. */
define('ARRAY_A','ARRAY_A');
define('OBJECT','OBJECT');
$GLOBALS['structure_fixture_advanced'] = false;
$GLOBALS['structure_fixture_post_reads'] = 0;
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public $posts = 'wp_posts';
    public function get_results($sql,$mode) {
        if (false !== strpos($sql,'post_status')) throw new RuntimeException('Unexpected broad product/post scan');
        if (false !== strpos($sql,'SELECT object_id, seo_role, keywords')) return array();
        if (false !== strpos($sql,'SELECT object_id, seo_role')) return array(array('object_id'=>33,'seo_role'=>'hub_primary'));
        if (false !== strpos($sql,'SELECT source_type, source_id')) return array();
        throw new RuntimeException('Unexpected SQL: ' . $sql);
    }
};
function esc_sql($value) { return $value; }
function seo_analista_table_exists($table) { return $GLOBALS['structure_fixture_advanced'] && in_array($table,array('wp_seo_nodes','wp_seo_relations'),true); }
function seo_analista_days($days) { return (int)$days; }
function seo_analista_is_ready() { return true; }
function seo_analista_resolve_property_id() { return 'https://example.test/'; }
function seo_analista_period($property,$days) {
    return array('days'=>$days,'date_from'=>'2026-11-01','date_to'=>'2026-11-28','previous_date_from'=>'2026-10-04','previous_date_to'=>'2026-10-31');
}
function seo_analista_period_metrics($property,$from,$to) { return array('source'=>'gsc_property_web_final','days_expected'=>28,'days_available'=>28); }
function seo_analista_page_rows($property,$from,$to,$limit) {
    return array(
        array('page_url'=>home_url('/categories/drills/'),'impressions'=>'2026-11-01' === $from ? 12 : 0,'clicks'=>0,'position'=>5,'ctr'=>0),
        array('page_url'=>home_url('/product/ignored/'),'impressions'=>500,'clicks'=>10,'position'=>3,'ctr'=>.02),
    );
}
function seo_analista_page_query_map($property,$from,$to,$limit) {
    return array('/categories/drills'=>array(array('page_url'=>home_url('/categories/drills/'),'query_text'=>'drill category','impressions'=>12,'clicks'=>0,'position'=>5,'ctr'=>0)));
}
function taxonomy_exists($name) { return 'product_cat' === $name; }
function is_wp_error($value) { return false; }
function get_terms($args) {
    return array(
        (object)array('term_id'=>7,'parent'=>0,'name'=>'Tools and accessories','slug'=>'tools','description'=>'Tools','count'=>0),
        (object)array('term_id'=>8,'parent'=>7,'name'=>'Drills and accessories','slug'=>'drills','description'=>'Drills','count'=>14),
    );
}
function get_term_link($term,$taxonomy) { return home_url('/categories/' . $term->slug . '/'); }
function get_edit_term_link($id,$taxonomy) { return home_url('/wp-admin/term.php?tag_ID=' . $id); }
function wp_strip_all_tags($value) { return strip_tags($value); }
function strip_shortcodes($value) { return $value; }
function get_option($name,$default=false) { return $default; }
function get_page_by_path($slug,$output,$type) { return null; }
function get_posts($args) {
    ++$GLOBALS['structure_fixture_post_reads'];
    content_assert(array(33) === $args['post__in'] && 'page' === $args['post_type'] && 'publish' === $args['post_status'], 'only registered published structural pages queried');
    return array((object)array('ID'=>33,'post_type'=>'page','post_title'=>'Professional tools hub','post_content'=>'Hub content','post_excerpt'=>'Hub','post_modified'=>'2026-11-01 00:00:00'));
}
function get_permalink($id) { return home_url('/hub/'); }
function get_edit_post_link($id,$context) { return home_url('/wp-admin/post.php?post=' . $id); }
function seo_analista_seo_meta_snapshot($id) { return array('title'=>'Hub','description'=>'Hub description'); }
require $root . '/includes/analysis/analista-literatura.php';
$standard = taxocommerce_insights_structure_build(28);
content_assert(2 === $standard['scope']['candidate_total'] && 2 === $standard['scope']['exported'] && 'observed' === $standard['architecture']['category_state'], 'real standard WooCommerce category collection');
content_assert(false === $standard['architecture']['optional_relations_available'] && false === $standard['architecture']['heuristics_available'] && 0 === $GLOBALS['structure_fixture_post_reads'], 'ordinary store does not need optional tables or post reads');
$drills = $standard['items'][0];
$tools = $standard['items'][1];
content_assert(8 === $drills['entity']['id'] && 7 === $drills['content']['parent_term_id'] && 14 === $drills['content']['category_product_count'], 'native parent and count');
content_assert(1 === $tools['content']['child_count'] && 0 === $tools['content']['category_product_count'], 'native child count and observed zero products');
content_assert(null === $drills['content']['excerpt_word_count'] && null === $drills['content']['tag_count'] && null === $drills['content']['vocabulary_count'], 'missing optional metadata stays null');
content_assert(12.0 === $drills['search_console']['current']['impressions'] && 0.0 === $drills['search_console']['previous']['impressions'] && 12.0 === $drills['search_console']['impressions_delta'] && 'drill category' === $drills['search_console']['query_sample'][0]['query'], 'collector uses actual URL measurements and queries, not product visibility');
content_assert(null === $tools['search_console']['current']['impressions'], 'missing category observation is not zero');
$GLOBALS['structure_fixture_advanced'] = true;
$advanced = taxocommerce_insights_structure_build(60);
content_assert(3 === $advanced['scope']['exported'] && 1 === $advanced['summary']['types']['hub_primary'] && 1 === $GLOBALS['structure_fixture_post_reads'], 'optional hub collected by ID, no product/post scan');
content_assert(true === $advanced['architecture']['optional_relations_available'], 'optional relation availability recorded');
$hub = array_values(array_filter($advanced['items'],static function($item){return 'hub_primary' === $item['entity']['type'];}))[0];
content_assert(0 === $hub['content']['child_count'], 'observed empty relationship count preserved');
echo "Insights Structure collector: standard WooCommerce and optional hierarchy; no unrelated post/product reads OK.\n";
