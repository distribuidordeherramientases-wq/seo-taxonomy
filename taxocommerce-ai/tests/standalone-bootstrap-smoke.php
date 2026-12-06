<?php
// Offline test: no WordPress server, API key or network needed.
define( 'ABSPATH', __DIR__ . '/' );
define( 'TCAI_OPENAI_API_KEY', 'dummy-test-only' );
define( 'TCAI_VERSION', '0.1.1' );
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
function get_plugins() { return array('taxocommerce-ai/taxocommerce-ai.php'=>array('Name'=>'AI','Version'=>'0.1.1'),'taxocommerce-core/taxocommerce-core.php'=>array('Name'=>'Core','Version'=>'1'),'taxocommerce-faqs/taxocommerce-faqs.php'=>array('Name'=>'FAQs','Version'=>'1'),'other/other.php'=>array('Name'=>'Other','Version'=>'1')); }
function is_plugin_active( $s ) { return 'taxocommerce-faqs/taxocommerce-faqs.php' !== $s; }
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
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===0,'registration does not authorize or send');
update_option(TCAI_Engine::ENABLED,array($owner=>true,'taxocommerce-faqs/taxocommerce-faqs.php'=>true));
expect(!TCAI_Engine::enabled('taxocommerce-faqs/taxocommerce-faqs.php'),'inactive owner remains disabled');
$GLOBALS['admin']=false;
expect(is_wp_error(TCAI_Engine::execute($owner,'test','test'))&&$GLOBALS['calls']===0,'non-admin blocked');
$GLOBALS['admin']=true;
$GLOBALS['ai_allowed']=false;
expect(is_wp_error(TCAI_Engine::test_connection())&&$GLOBALS['calls']===0,'native AI opt-out blocks all requests');
$GLOBALS['ai_allowed']=true;
$GLOBALS['response']=array('code'=>200,'data'=>array('status'=>'completed','id'=>'resp_test','model'=>'test-model','usage'=>array('input_tokens'=>10,'output_tokens'=>2),'output'=>array(array('type'=>'message','role'=>'assistant','content'=>array(array('type'=>'output_text','text'=>'{"status":"ok"}'))))));
expect(TCAI_Engine::execute($owner,'test','test')===array('status'=>'ok'),'valid structured response');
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
echo "TaxoCommerce AI offline regression passed.\n";
