<?php
/** Offline contract: Analysis follows the configured installation. */
define('ABSPATH', __DIR__);
define('TAXOCOMMERCE_GOOGLE_BING_VERSION', 'test');
$GLOBALS['options'] = array();
$GLOBALS['site_name'] = 'Example Garden';
$GLOBALS['site_url'] = 'https://examplegarden.test';
$GLOBALS['allowed'] = array('FR'=>'France');
function __( $value, $domain = '' ) { return $value; }
function wp_parse_args($args,$defaults) { return array_merge($defaults,$args); }
function get_option($name,$default=false) { return $GLOBALS['options'][$name] ?? $default; }
function update_option($name,$value,$autoload=false) { $GLOBALS['options'][$name]=$value; return true; }
function home_url($path='/') { return $GLOBALS['site_url'].$path; }
function get_bloginfo($key) { return $GLOBALS['site_name']; }
function wp_parse_url($url,$part) { return parse_url($url,$part); }
function wp_strip_all_tags($text) { return strip_tags($text); }
function remove_accents($text) { return $text; }
function sanitize_text_field($text) { return strip_tags($text); }
function absint($value) { return abs((int)$value); }
function esc_url_raw($url) { return $url; }
function wp_json_encode($value) { return json_encode($value); }
function wp_salt($scheme) { return 'synthetic-test-salt'; }
function WC() {
    return (object) array('countries'=>new class {
        public function get_allowed_countries() { return $GLOBALS['allowed']; }
    });
}
function check_dynamic($value,$label) { if (!$value) throw new RuntimeException($label); }
$root=dirname(__DIR__);
require $root.'/includes/class-taxocommerce-connections-google-bing.php';
require $root.'/includes/class-taxocommerce-google-bing-connections.php';
require $root.'/includes/class-taxocommerce-google-bing-gsc-sync-bridge.php';
require $root.'/includes/class-taxocommerce-google-bing-reports.php';
require $root.'/includes/class-taxocommerce-insights-chatgpt-search.php';
require $root.'/includes/class-taxocommerce-insights-data-quality.php';
require $root.'/includes/analysis/analista-core.php';
$c='TaxoCommerce_Google_Bing_Connections';
$q='TaxoCommerce_Insights_Data_Quality';
$r='TaxoCommerce_Google_Bing_Reports';
$chat='TaxoCommerce_Insights_ChatGPT_Search';
check_dynamic(array() === seo_analista_get_settings()['competitors'],'fresh installation has no inherited competitors');
$GLOBALS['options'][SEO_ANALISTA_OPTION_SETTINGS]=array('competitors'=>array('rival.test'));
check_dynamic(array('rival.test')===seo_analista_get_settings()['competitors'],'saved user competitor retained');
check_dynamic('navegacion'===seo_analista_intent('example garden'),'current WordPress brand');
$GLOBALS['site_name']='Example Motors';
$GLOBALS['site_url']='https://examplemotors.test';
check_dynamic('navegacion'===seo_analista_intent('example motors') && 'navegacion'!==seo_analista_intent('example garden'),'site change reflected');
check_dynamic('FR'===seo_analista_market_country()['country_id'],'single selling country derived from configuration');
$GLOBALS['allowed']=array('DE'=>'Germany','NL'=>'Netherlands');
check_dynamic(''===seo_analista_market_country()['country_id'],'multiple selling countries do not invent a single target');
$GLOBALS['options']['seo_google_intelligence_settings']=array('property_id'=>'sc-domain:legacy.test');
check_dynamic(''===seo_analista_resolve_property_id(),'no property chosen from obsolete settings or SQL');
$google=$c::GOOGLE_OPTION;
$GLOBALS['options'][$google]=array('analytics_property_id'=>'1234','service_account_json'=>'synthetic-account-a','search_console_site_url'=>'sc-domain:current.test');
check_dynamic('sc-domain:current.test'===seo_analista_resolve_property_id(),'configured property used');
$signature=$c::report_connection_signature('analytics');
check_dynamic(''!==$signature && $signature===$c::report_connection_signature('chatgpt'),'GA4 and ChatGPT use same connection');
$period=array('start'=>'2026-10-30','end'=>'2026-11-26');
$entry=array('connection_signature'=>$signature,'current'=>$period,'downloaded_at'=>time(),'data'=>array('summary'=>array('current'=>array('sessions'=>100,'activeUsers'=>80,'screenPageViews'=>110,'ecommercePurchases'=>2))));
$GLOBALS['options'][$r::STORE_PREFIX.'analytics']=array('old'=>array('current'=>$period),'matched'=>$entry);
$GLOBALS['options'][$chat::STORE]=array('matched'=>array('connection_signature'=>$signature,'period'=>$period,'downloaded_at'=>time(),'current'=>array('sessions'=>17,'users'=>15)));
check_dynamic(is_array($r::analysis_snapshot('analytics'))&&!isset($r::analysis_snapshot('analytics')['connection_signature']),'individual report reused without identity leakage');
$context=$q::individual_reports();
check_dynamic($context['chatgpt']['available']&&17.0===$context['chatgpt']['metrics']['sessions']&&$period===$context['chatgpt']['period'],'saved ChatGPT metrics and period reused');
check_dynamic(2.0===$context['analytics']['metrics']['purchases']&&80.0===$context['analytics']['metrics']['users'],'manual GA4 metric names mapped correctly');
$q::record_manual('analytics',$period,true,true);
check_dynamic('ok'===$q::evidence('manual_analytics')['state'],'evidence bound to current settings');
$GLOBALS['options'][$google]['analytics_property_id']='5678';
check_dynamic(null===$r::analysis_snapshot('analytics')&&null===$chat::analysis_snapshot(),'changing GA4 account excludes old reports');
check_dynamic(array()===$q::evidence('manual_analytics'),'old evidence invalidated');
$GLOBALS['options'][$google]=array();
check_dynamic(''===seo_analista_resolve_property_id()&&''===$c::report_connection_signature('analytics'),'cleared configuration does not restore history');
echo "Dynamic installation regression: OK.\n";
