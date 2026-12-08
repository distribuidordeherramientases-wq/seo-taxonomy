<?php
// Offline test: no WordPress server, API key or network needed.
define( 'ABSPATH', __DIR__ . '/' );
define( 'TCAI_OPENAI_API_KEY', 'dummy-test-only' );
define( 'TCAI_VERSION', '0.1.2' );
$GLOBALS['opts'] = array();
$GLOBALS['calls'] = 0;
$GLOBALS['response'] = array();
$GLOBALS['admin'] = true;
$GLOBALS['ai_allowed'] = true;
function __( $s, $d = '' ) { return $s; }
function wp_parse_args( $a, $b ) { return array_merge( $b, $a ); }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][$k] ?? $d; }
function add_option( $k, $v, $d = '', $a = false ) { if (isset($GLOBALS['opts'][$k])) return false; $GLOBALS['opts'][$k]=$v; return true; }
function update_option( $k, $v, $a = false ) { $GLOBALS['opts'][$k]=$v; return true; }
function delete_option( $k ) { unset($GLOBALS['opts'][$k]); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode($v,$flags); }
function wp_salt( $s ) { return 'test-salt'; }
function sanitize_text_field( $s ) { return $s; }
function current_user_can( $s ) { return $GLOBALS['admin']; }
function wp_supports_ai() { return $GLOBALS['ai_allowed']; }
function get_plugins() { return array('taxocommerce-ai/taxocommerce-ai.php'=>array('Name'=>'AI','Version'=>'0.1.2'),'taxocommerce-core/taxocommerce-core.php'=>array('Name'=>'Core','Version'=>'1'),'taxocommerce-faqs/taxocommerce-faqs.php'=>array('Name'=>'FAQs','Version'=>'1'),'other/other.php'=>array('Name'=>'Other','Version'=>'1')) + ($GLOBALS['extra_plugins'] ?? array()); }
function is_plugin_active( $s ) { return 'taxocommerce-faqs/taxocommerce-faqs.php' !== $s && !in_array($s,$GLOBALS['inactive_plugins'] ?? array(),true); }
class WP_Error { private $code; function __construct($c,$m){$this->code=$c;} function get_error_code(){return $this->code;} }
function is_wp_error($v){return $v instanceof WP_Error;}
function rest_validate_value_from_schema($v,$s,$p){return array_keys($v)===$s['required'] && is_string($v['status']??null) ? true : new WP_Error('schema','');}
function wp_remote_post($url,$args){++$GLOBALS['calls'];if($url!=='https://api.openai.com/v1/responses'||$args['redirection']!==0||json_decode($args['body'],true)['store']!==false)throw new RuntimeException('unsafe transport');return $GLOBALS['response'];}
function wp_remote_retrieve_response_code($r){return $r['code'];}
function wp_remote_retrieve_body($r){return json_encode($r['data']);}
function expect($v,$label){if(!$v){fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
require dirname(__DIR__).'/includes/class-tcai-engine.php';
$owner='taxocommerce-core/taxocommerce-core.php';
expect(count(TCAI_Engine::inventory())===2,'native family inventory, excluding self and foreign plugins');
expect(!TCAI_Engine::enabled($owner),'default disabled');
expect(is_wp_error(TCAI_Engine::test_connection())&&$GLOBALS['calls']===0,'no call without configuration');
update_option(TCAI_Engine::SETTINGS,array('model'=>'test-model','input_rate'=>1,'output_rate'=>5,'budget'=>1,'max_output_tokens'=>128));
$schema=array('type'=>'object','properties'=>array('status'=>array('type'=>'string')),'required'=>array('status'),'additionalProperties'=>false);
$contract=array('label'=>'Future test','version'=>'1','instructions'=>'Return status ok','schema'=>$schema,'validator'=>static function($v){return $v===array('status'=>'ok');});
expect(TCAI_Engine::register($owner,'test',$contract),'trusted contract registration');
expect(!TCAI_Engine::register($owner,'test',$contract),'duplicate contract blocked');
$initial_preview=TCAI_Engine::preview($owner,'test','test');
expect(is_array($initial_preview)&&$initial_preview['request_bytes']>strlen('test')&&$initial_preview['input_tokens_approx']>0,'preflight counts the full exact request body');
expect(!$initial_preview['authorized']&&!$initial_preview['can_send']&&$GLOBALS['calls']===0&&!isset($GLOBALS['opts'][TCAI_Engine::LOCK]),'preflight neither authorizes nor bills nor reserves');
expect($initial_preview['reserve_micro_usd']>0&&$initial_preview['budget_fits'],'preflight budget reservation available without API');
expect(is_wp_error(TCAI_Engine::preview($owner,'not_registered','test')),'unknown operation cannot be previewed');
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===0,'registration does not authorize or send');
update_option(TCAI_Engine::ENABLED,array($owner=>true,'taxocommerce-faqs/taxocommerce-faqs.php'=>true));
expect(!TCAI_Engine::enabled('taxocommerce-faqs/taxocommerce-faqs.php'),'inactive owner remains disabled');
$ready_preview=TCAI_Engine::preview($owner,'test','test');
expect($ready_preview['authorized']&&$ready_preview['can_send']&&$GLOBALS['calls']===0,'authorized preflight still performs no request');
$GLOBALS['admin']=false;
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===0,'non-admin blocked');
$GLOBALS['admin']=true;
$GLOBALS['ai_allowed']=false;
expect(is_wp_error(TCAI_Engine::test_connection())&&$GLOBALS['calls']===0,'native AI opt-out blocks all requests');
$GLOBALS['ai_allowed']=true;
$GLOBALS['response']=array('code'=>200,'data'=>array('status'=>'completed','id'=>'resp_test','model'=>'test-model','usage'=>array('input_tokens'=>10,'output_tokens'=>2),'output'=>array(array('type'=>'message','role'=>'assistant','content'=>array(array('type'=>'output_text','text'=>'{"status":"ok"}'))))));
expect(TCAI_Engine::execute($owner,'test','test')===array('status'=>'ok'),'valid structured response');
$first_entry=TCAI_Engine::ledger()['history'][0]??array();
expect(($first_entry['reserved']??-1)===$ready_preview['reserve_micro_usd'],'simulated reserve equals real reserved amount before API call');
$m=TCAI_Engine::metrics(TCAI_Engine::ledger(),TCAI_Engine::month(),$owner);
expect($m['calls']===1&&$m['estimated']===20&&$m['uncertain']===0,'usage recorded in micro USD');
$GLOBALS['response']['data']['output'][0]['content'][0]['text']='{"status":"invalid"}';
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test')),'semantic failure rejected');
expect(TCAI_Engine::metrics(TCAI_Engine::ledger(),TCAI_Engine::month(),$owner)['errors']===1,'invalid response still billed');
$GLOBALS['response']=array('code'=>429,'data'=>array('error'=>'secret provider error'));
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test')),'HTTP failure rejected');
expect(TCAI_Engine::metrics(TCAI_Engine::ledger(),TCAI_Engine::month(),$owner)['uncertain']>0,'unconfirmed usage reserved');
expect(strpos(json_encode(TCAI_Engine::ledger()),'dummy-test-only')===false&&strpos(json_encode(TCAI_Engine::ledger()),'secret provider error')===false,'no secrets or raw provider errors in ledger');
add_option(TCAI_Engine::LOCK,time());
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===3,'concurrent request blocked');
delete_option(TCAI_Engine::LOCK);
$s=TCAI_Engine::settings();$s['budget']=0.000001;update_option(TCAI_Engine::SETTINGS,$s);
$low_budget=TCAI_Engine::preview($owner,'test','test');
expect(!$low_budget['budget_fits']&&!$low_budget['can_send'],'preflight warns before exceeding available budget');
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===3,'budget blocks next request');

function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function wp_unslash($v){return $v;}
function plugins_url($p,$f){return $p;}
function wp_enqueue_script(...$args){++$GLOBALS['assets'];}
function wp_enqueue_style(...$args){++$GLOBALS['assets'];}
define('HOUR_IN_SECONDS',3600);
require dirname(__DIR__).'/includes/class-taxocommerce-autotest-code.php';
$GLOBALS['assets']=0;
$_GET=array('page'=>'taxocommerce-core','tc_autotest_section'=>'code');
TaxoCommerce_AI_Autotest_Code::assets();
expect($GLOBALS['assets']===0,'no assets on another plugin screen');
$_GET['page']='taxocommerce-ai';
TaxoCommerce_AI_Autotest_Code::assets();
expect($GLOBALS['assets']===2,'assets on own Code Check screen');

// Menu registration follows the existing family pattern, with standalone fallback.
function add_menu_page(...$args) { $GLOBALS['registered_menus'][] = array('top', $args); }
function add_submenu_page(...$args) { $GLOBALS['registered_menus'][] = array('sub', $args); }
require dirname(__DIR__).'/includes/class-tcai-admin.php';
$GLOBALS['registered_menus'] = array();
TCAI_Admin::menu();
expect($GLOBALS['registered_menus'] === array(array('top', array('TaxoCommerce AI','TaxoCommerce AI','manage_options','taxocommerce-ai',array('TCAI_Admin','screen'),'dashicons-lightbulb',64))), 'standalone menu remains accessible');
if (!function_exists('taxocommerce_core')) {
    function taxocommerce_core() { return null; }
}
$GLOBALS['registered_menus'] = array();
TCAI_Admin::menu();
expect($GLOBALS['registered_menus'] === array(array('sub', array('taxocommerce-core','TaxoCommerce AI','TaxoCommerce AI','manage_options','taxocommerce-ai',array('TCAI_Admin','screen')))), 'Core family submenu only, unchanged slug and capability');

// Auditor recommendations are an optional LOCAL capability, not a paid operation.
function add_filter($hook,$callback,$priority=10,$args=1){$GLOBALS['tcai_filters'][$hook][]=$callback;}
function add_action($hook,$callback,$priority=10,$args=1){$GLOBALS['tcai_actions'][$hook][]=$callback;}
function apply_filters($hook,$value,...$args){foreach($GLOBALS['tcai_filters'][$hook]??array() as $callback){$value=$callback($value,...$args);}return $value;}
function do_action($hook,...$args){foreach($GLOBALS['tcai_actions'][$hook]??array() as $callback){$callback(...$args);}}
function absint($v){return abs((int)$v);}
function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function esc_html__($v,$domain=''){return esc_html($v);}
function esc_url($v){return esc_html($v);}
function get_edit_post_link($id,$context=''){return '/wp-admin/post.php?post='.$id.'&action=edit';}
require dirname(__DIR__).'/includes/class-tcai-auditor-integration.php';
TCAI_Auditor_Integration::register();
$auditor=TCAI_Auditor_Integration::OWNER;
$local_views=static function($scope='products'){return apply_filters('taxocommerce_auditor_report_views',array(),$scope);};
$render_local=static function($view,$scope,$report){ob_start();do_action('taxocommerce_auditor_render_report_view',$view,$scope,$report);return ob_get_clean();};
$local_report=array('findings_sample'=>array());
$codes=array('product_missing_title'=>'identity','product_missing_excerpt'=>'use_case','product_missing_description'=>'use_case','product_without_category'=>'architecture','product_attribute_title_conflict'=>'specifications','product_tag_numeric_conflict'=>'specifications','product_title_excerpt_drift'=>'consistency','product_no_stable_sku'=>'identity','product_unreadable'=>'technical');
foreach($codes as $code=>$area){$local_report['findings_sample'][]=array('entity_type'=>'product','entity_id'=>7,'title'=>'<Test>','code'=>$code,'evidence'=>'<Evidence>','priority'=>'P1');}
$local_report['findings_sample'][]=array('entity_type'=>'page','code'=>'product_missing_title');
$local_report['findings_sample'][]=array('entity_type'=>'product','code'=>'unrelated_rule');
$local_snapshot=$local_report;
$before_opts=$GLOBALS['opts'];$before_calls=$GLOBALS['calls'];
expect($local_views()===array()&&$render_local('ai','products',$local_report)==='','Auditor absent: no view or output');
$GLOBALS['extra_plugins'][$auditor]=array('Name'=>'Auditor','Version'=>'0.3.28');
expect(strpos(implode(';',apply_filters('taxocommerce_ai_capability_labels',array(),$auditor,array('version'=>'0.3.28'))),'0.3.29')!==false,'old Auditor compatibility requirement visible');
$GLOBALS['opts'][TCAI_Engine::ENABLED][$auditor]=true;
expect($local_views()===array(),'old Auditor cannot activate new integration');
$GLOBALS['extra_plugins'][$auditor]['Version']='0.3.29';
unset($GLOBALS['opts'][TCAI_Engine::ENABLED][$auditor]);
expect($local_views()===array()&&$render_local('ai','products',$local_report)==='','authorization required even for direct hook');
expect(strpos(implode(';',apply_filters('taxocommerce_ai_capability_labels',array(),$auditor,array('version'=>'0.3.29'))),'sin coste')!==false,'local capability advertised before authorization');
$GLOBALS['opts'][TCAI_Engine::ENABLED][$auditor]=true;
expect($local_views()===array('ai'=>'Recomendaciones IA')&&$local_views('categories')===array(),'only authorized products report gets tab');
$rows=TCAI_Auditor_Integration::from_report($local_report);
expect(count($rows)===9&&array_column($rows,'area','code')===$codes,'all nine original recommendation rules and stable areas retained');
expect($rows[0]['priority']==='P1'&&$rows[0]['entity_id']===7&&$rows[0]['evidence']==='<Evidence>','recommendations preserve original report evidence');
$html=$render_local('ai','products',$local_report);
expect(strpos($html,'&lt;Evidence&gt;')!==false&&strpos($html,'&lt;Test&gt;')!==false&&strpos($html,'post=7')!==false,'read-only view escapes evidence and preserves edit link');
expect($render_local('ai','categories',$local_report)===''&&$render_local('other','products',$local_report)==='','direct hook limited to intended scope and view');
$many=array('findings_sample'=>array_fill(0,205,$local_report['findings_sample'][0]));
expect(substr_count($render_local('ai','products',$many),'<tr>')===201,'original 200-row limit preserved');
$GLOBALS['admin']=false;
expect($local_views()===array()&&$render_local('ai','products',$local_report)==='','non-admin cannot expose or render');
$GLOBALS['admin']=true;
$GLOBALS['inactive_plugins']=array($auditor);
expect($local_views()===array()&&$render_local('ai','products',$local_report)==='','inactive Auditor cannot expose or render');
$GLOBALS['inactive_plugins']=array();
unset($GLOBALS['opts'][TCAI_Engine::ENABLED][$auditor]);
expect($local_views()===array()&&$render_local('ai','products',$local_report)==='','revocation blocks direct hook');
expect(TCAI_Engine::capabilities($auditor)===array()&&$GLOBALS['calls']===$before_calls,'no remote operation registered and zero additional API calls');
expect($local_snapshot===$local_report&&$before_opts===$GLOBALS['opts'],'report, ledger and persisted options unchanged');

echo "TaxoCommerce AI offline regression passed.\n";

require __DIR__ . '/i18n-catalog-smoke.php';
