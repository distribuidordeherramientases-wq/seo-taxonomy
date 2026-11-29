<?php
/** Offline fixture: no real WooCommerce commercial actions or HTTP. */
define('ABSPATH', __DIR__);
define('TAXOCOMMERCE_SYSTEM_CHECK_VERSION','test');
$GLOBALS['opt']=array('woocommerce_default_country'=>'ES:M','woocommerce_currency'=>'EUR','woocommerce_calc_taxes'=>'yes',
    'woocommerce_prices_include_tax'=>'yes','woocommerce_manage_stock'=>'yes','woocommerce_shipping_tax_class'=>'inherit',
    'woocommerce_allowed_countries'=>'specific','woocommerce_specific_allowed_countries'=>array('ES','FR'),
    'woocommerce_ship_to_countries'=>'specific','woocommerce_specific_ship_to_countries'=>array('ES','FR'),
    'woocommerce_flat_rate_1_settings'=>array('cost'=>'5','tax_status'=>'taxable'),
    'woocommerce_gateway_order'=>array('stripe'=>0),'woocommerce_stripe_settings'=>array('enabled'=>'yes','title'=>'Card payment','secret_key'=>'synthetic-private-key'));
$GLOBALS['quantity']=8;
$GLOBALS['virtual']=false;
$GLOBALS['methods']=array((object)array('method_id'=>'flat_rate','instance_id'=>1));
$GLOBALS['guard']=false;
$GLOBALS['throw']=false;
class WP_Error { public function __construct($c,$m){} }
function __($v,$d=''){return $v;}
function absint($v){return abs((int)$v);}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower($v));}
function get_option($k,$d=false){return $GLOBALS['opt'][$k]??$d;}
function wp_parse_url($u,$p){return parse_url($u,$p);}
function home_url($p='/'){return 'https://example.test'.$p;}
function wp_get_environment_type(){return 'production';}
function get_post($id){return (object)array('post_type'=>$id===99?'product':'page','post_status'=>'publish','post_password'=>'','post_content'=>$id===12?'[woocommerce_cart]':'[woocommerce_checkout]');}
function has_block($b,$p){return false;}
function has_shortcode($c,$s){return strpos($c,'['.$s.']')!==false;}
function check_rehearsal($ok,$label){if(!$ok)throw new RuntimeException($label);}
function add_filter($h,$cb,$p){check_rehearsal($h==='pre_http_request'&&!$GLOBALS['guard'],'guard is request scoped');$GLOBALS['guard']=true;check_rehearsal($cb(false) instanceof WP_Error,'HTTP blocked');}
function remove_filter($h,$cb,$p){check_rehearsal($GLOBALS['guard'],'guard removed');$GLOBALS['guard']=false;}
function wc_create_order(){throw new RuntimeException('No order');}
function WC(){throw new RuntimeException('No session or cart');}
function wp_remote_get(){throw new RuntimeException('No HTTP');}
function wp_remote_post(){throw new RuntimeException('No HTTP');}
function wc_get_page_id($n){return $n==='cart'?12:13;}
function wc_get_price_decimals(){return 2;}
function wc_get_product($id){if($id!==99)return false;return new class {
    function get_type(){return 'simple';}
    function get_price($c){return '121';}
    function get_stock_status($c){return 'instock';}
    function get_virtual($c){return $GLOBALS['virtual'];}
    function get_manage_stock($c){return true;}
    function get_stock_quantity($c){return $GLOBALS['quantity'];}
    function get_backorders($c){return 'no';}
    function get_sold_individually($c){return false;}
    function get_tax_status($c){return 'taxable';}
    function get_tax_class($c){return '';}
};}
class WC_Countries {
    function get_allowed_countries(){return array('ES'=>'Spain','FR'=>'France');}
    function get_shipping_countries(){return array('ES'=>'Spain','FR'=>'France');}
    function get_states($c){return $c==='ES'?array('M'=>'Madrid'):false;}
    function get_address_fields($c,$prefix){return array($prefix.'postcode'=>array('required'=>true),$prefix.'city'=>array('required'=>true),$prefix.'state'=>array('required'=>$c==='ES'&&$prefix==='shipping_'));}
    function get_base_country(){return 'ES';}
    function get_base_state(){return 'M';}
    function get_base_postcode(){return '28001';}
    function get_base_city(){return 'Madrid';}
}
class WC_Tax {
    static function find_rates($a){check_rehearsal($GLOBALS['guard'],'tax calls guarded');if($GLOBALS['throw'])throw new RuntimeException('synthetic private failure');return array(array('rate'=>$a['country']==='FR'?20:21));}
    static function get_base_tax_rates($c){return array(array('rate'=>21));}
    static function calc_tax($p,$r,$inclusive=false){$rate=$r?$r[0]['rate']/100:0;return array($inclusive?$p-$p/(1+$rate):$p*$rate);}
    static function find_shipping_rates($a){return self::find_rates($a);}
}
class WC_Data_Store {
    static function load($name){check_rehearsal($name==='shipping-zone','only shipping zone datastore');return new self;}
    function get_zone_id_from_package($p){check_rehearsal($GLOBALS['guard'],'zone calls guarded');return $p['destination']['country']==='FR'?2:1;}
    function get_methods($id,$enabled){check_rehearsal($enabled===true,'only enabled methods');return $GLOBALS['methods'];}
}
function indexed($r){return array_column($r['rows'],null,'id');}
require dirname(__DIR__).'/includes/class-taxocommerce-system-check-checkout.php';
require dirname(__DIR__).'/includes/class-taxocommerce-system-check-checkout-rehearsal.php';
$c='TaxoCommerce_System_Check_Checkout_Rehearsal';
$es=array('quantity'=>2,'country'=>'ES','state'=>'M','postcode'=>'28001','city'=>'Madrid');
$r=$c::collect(99,$es);$rows=indexed($r);
check_rehearsal(!$GLOBALS['guard'],'HTTP guard removed');
check_rehearsal($r['mode']==='local_rehearsal'&&$r['estimate']['line']['net']===200.0&&$r['estimate']['line']['tax']===42.0,'tax-inclusive base calculation');
check_rehearsal(abs($r['estimate']['shipping_options'][0]['estimated_total']-248.05)<0.00001,'fixed shipping plus tax');
check_rehearsal($rows['rehearsal_destination']['status']==='ok'&&$rows['rehearsal_quantity']['status']==='ok','destination and stock');
check_rehearsal($rows['rehearsal_payment']['evidence']['configured_enabled_ids']===array('stripe'),'configured gateway flags');
check_rehearsal(strpos(json_encode($r),'synthetic-private-key')===false&&strpos(json_encode($r),'28001')===false,'no credentials or postcode exported');
foreach($rows as $id=>$row)if(strpos($id,'runtime_')===0)check_rehearsal($row['status']==='skip','actual funnel unexecuted');
check_rehearsal(!$r['purchase_executed']&&!$r['analytics_events_sent']&&!$r['runtime_verified'],'no fake claims');
$named=$es;$named['state']='MADRID';
$r=$c::collect(99,$named);
check_rehearsal(indexed($r)['rehearsal_destination']['status']==='ok'&&$r['destination']['state']==='M'&&is_array($r['estimate']['line']),'actual reported MADRID input resolves to current state code');
$invalid_region=$es;$invalid_region['state']='unknown';
$r=$c::collect(99,$invalid_region);
check_rehearsal(indexed($r)['rehearsal_destination']['status']==='review'&&indexed($r)['rehearsal_shipping']['status']==='skip','invalid province is not guessed; shipping explicitly unexecuted');
check_rehearsal($c::normalize_state('same',array('A'=>'Same','B'=>'Same'))==='same','ambiguous state name not guessed');
check_rehearsal($c::destination_choices()['ES']['states']['M']==='Madrid','selectors use WooCommerce state definitions');
check_rehearsal(indexed($r)['rehearsal_payment']['evidence']['observed_methods'][0]['title']==='Card payment','merchant configured gateway label');
$fr=array('quantity'=>2,'country'=>'FR','state'=>'','postcode'=>'75001','city'=>'Paris');
$r=$c::collect(99,$fr);check_rehearsal(abs($r['estimate']['shipping_options'][0]['estimated_total']-246)<0.00001,'destination tax rebase');
$GLOBALS['quantity']=1;check_rehearsal(indexed($c::collect(99,$es))['rehearsal_quantity']['status']==='review','stock insufficient');
$GLOBALS['quantity']=8;
$GLOBALS['opt']['woocommerce_flat_rate_1_settings']['cost']='5 * [qty]';
$r=$c::collect(99,$es);check_rehearsal($r['estimate']['shipping_options']===array()&&indexed($r)['rehearsal_shipping']['status']==='review','formula not quoted as zero');
$GLOBALS['methods']=array((object)array('method_id'=>'external_carrier','instance_id'=>4));
check_rehearsal($c::collect(99,$es)['estimate']['shipping_options']===array(),'no remote carrier');
$GLOBALS['methods']=array((object)array('method_id'=>'free_shipping','instance_id'=>3));
$GLOBALS['opt']['woocommerce_free_shipping_3_settings']=array('requires'=>'min_amount','min_amount'=>'50');
check_rehearsal($c::collect(99,$es)['estimate']['shipping_options']===array(),'conditional free shipping not guessed');
$GLOBALS['opt']['woocommerce_free_shipping_3_settings']['requires']='';
check_rehearsal($c::collect(99,$es)['estimate']['shipping_options'][0]['shipping_gross']===0.0,'unconditional free shipping');
$GLOBALS['virtual']=true;
$v=$c::collect(99,$es);
check_rehearsal($v['estimate']['shipping_options'][0]['estimated_total']===242.0,'virtual no shipping');
check_rehearsal(indexed($v)['rehearsal_shipping']['status']==='na'&&indexed($v)['runtime_shipping']['status']==='na','virtual shipping correctly not applicable');
$virtual_address=$es;$virtual_address['state']='';
check_rehearsal(indexed($c::collect(99,$virtual_address))['rehearsal_destination']['status']==='ok','virtual billing does not require shipping state');
$GLOBALS['virtual']=false;
$invalid=$es;$invalid['country']='US';
check_rehearsal(indexed($c::collect(99,$invalid))['rehearsal_amount']['status']==='skip','disallowed country not quoted');
check_rehearsal(indexed($c::collect(99,$es))['rehearsal_measurement']['status']==='skip','optional Insights absent');
if (!class_exists('TaxoCommerce_Insights_Ecommerce')) {
    class TaxoCommerce_Insights_Ecommerce {
        public static function readiness(){return $GLOBALS['measurement_state'];}
    }
}
$GLOBALS['measurement_state']='ready';
$m=indexed($c::collect(99,$es))['rehearsal_measurement'];
check_rehearsal($m['status']==='ok'&&!$m['evidence']['event_delivery_verified'],'readiness never implies actual delivery');
$GLOBALS['measurement_state']='disabled';
check_rehearsal(indexed($c::collect(99,$es))['rehearsal_measurement']['status']==='not_configured','disabled adapter distinguished from failure');
$GLOBALS['opt']['woocommerce_stripe_settings']['enabled']='no';
check_rehearsal(indexed($c::collect(99,$es))['rehearsal_payment']['status']==='skip','partial inventory not proof of gateway failure');
$GLOBALS['opt']['woocommerce_stripe_settings']['enabled']='yes';
$GLOBALS['measurement_state']='legacy_conflict';
check_rehearsal(indexed($c::collect(99,$es))['rehearsal_measurement']['status']==='review','duplicate tracking risk');
$GLOBALS['throw']=true;
$r=$c::collect(99,$es);
check_rehearsal(!$GLOBALS['guard']&&indexed($r)['rehearsal_error']['status']==='review','guard removed on failure');
check_rehearsal(strpos(json_encode($r),'synthetic private failure')===false,'private failure not exported');
echo "Checkout local rehearsal regression: OK (tax, zones, stock, fixed/unknown quotes, no commercial actions).\n";
