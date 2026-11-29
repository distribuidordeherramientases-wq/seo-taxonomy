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
