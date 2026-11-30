<?php
/**
 * CLI-only synthetic WooCommerce objects. Produce the real Insights frontend
 * JavaScript without a WP installation, external service or real identifiers.
 */
if ( 'cli' !== PHP_SAPI ) exit;
define( 'ABSPATH', __DIR__ );
$scenario = $argv[1] ?? 'checkout';
$GLOBALS['fixture_scenario'] = $scenario;
$GLOBALS['fixture_id'] = 'G-FIXTURE001';
$GLOBALS['fixture_options'] = array(
    'taxocommerce_insights_ecommerce_settings'=>array('enabled'=>1,'measurement_id'=>$GLOBALS['fixture_id']),
    'taxocommerce_insights_head_tags'=>array(array('enabled'=>true,'provider'=>'google_analytics','kind'=>'tracking','provider_id'=>$GLOBALS['fixture_id'])),
);
if ($scenario === 'other_property') {
    $GLOBALS['fixture_id']='G-FIXTURE002';
    $GLOBALS['fixture_options']['taxocommerce_insights_ecommerce_settings']['measurement_id']=$GLOBALS['fixture_id'];
    $GLOBALS['fixture_options']['taxocommerce_insights_head_tags'][]=array('enabled'=>true,'provider'=>'google_analytics','kind'=>'tracking','provider_id'=>$GLOBALS['fixture_id']);
}
if ($scenario === 'disabled') $GLOBALS['fixture_options']['taxocommerce_insights_ecommerce_settings']['enabled']=0;
if ($scenario === 'legacy') $GLOBALS['fixture_options']['seo_google_search_settings']=array('tracking_enabled'=>1,'measurement_id'=>'G-LEGACYTEST');
function get_option($k,$d=false){return $GLOBALS['fixture_options'][$k]??$d;}
function wp_parse_args($a,$d=array()){return array_merge($d,is_array($a)?$a:array());}
function add_action($h,$cb,$p=10,$args=1){}
function apply_filters($h,$v,...$args){return $v;}
function is_admin(){return false;}
function wp_doing_ajax(){return false;}
function current_user_can($c){return $GLOBALS['fixture_scenario']==='admin';}
function wp_has_consent($c){return $c==='statistics'&&$GLOBALS['fixture_scenario']!=='no_consent';}
function absint($v){return abs((int)$v);}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function admin_url($p){return '/wp-admin/'.$p;}
function wp_create_nonce($a){return 'fixture-nonce';}
function wp_print_inline_script_tag($s){echo $s;}
function get_woocommerce_currency(){return $GLOBALS['fixture_scenario']==='other_property'?'USD':'EUR';}
function wc_get_price_decimals(){return 2;}
function wc_get_price_excluding_tax($p,$a){return 30.0;}
function get_the_terms($id,$tax){return false;}
function is_wp_error($v){return false;}
function taxonomy_exists($t){return false;}
function wp_strip_all_tags($s){return strip_tags($s);}
function get_post_meta($id,$k,$single){return '';}
function is_product(){return $GLOBALS['fixture_scenario']==='product';}
function is_cart(){return $GLOBALS['fixture_scenario']==='cart';}
function is_checkout(){return in_array($GLOBALS['fixture_scenario'],array('checkout','other_property','purchase','failed'),true);}
function is_order_received_page(){return in_array($GLOBALS['fixture_scenario'],array('purchase','failed'),true);}
function get_query_var($key){return $key==='order-received'&&is_order_received_page()?101:0;}
function wc_get_product($id){return $id===99?new WC_Product():null;}
function wc_get_order($id){return $id===101?new WC_Order():null;}
function WC(){return $GLOBALS['fixture_wc'];}
function wp_remote_get(){throw new RuntimeException('No network in fixture');}
function wp_remote_post(){throw new RuntimeException('No network in fixture');}
function wc_create_order(){throw new RuntimeException('No commercial order in fixture');}
class WC_Product {
    public function get_id(){return 99;}
    public function get_name(){return 'Synthetic product';}
    public function get_sku(){return 'FIXTURE-SKU';}
    public function get_price(){return '30';}
    public function is_type($t){return $t==='simple';}
}
class Fixture_Cart {
    public function get_cart(){
        return array(array('data'=>new WC_Product(),'quantity'=>2,'line_total'=>50,'line_subtotal'=>60));
    }
    public function get_applied_coupons(){return array('FIXTURE');}
}
class Fixture_Session {
    private $data=array();
    public function get($k,$d){return $this->data[$k]??$d;}
    public function set($k,$v){$this->data[$k]=$v;}
}
class Fixture_Order_Item {
    public function get_product(){return new WC_Product();}
    public function get_quantity(){return 2;}
    public function get_total(){return 50;}
    public function get_subtotal(){return 60;}
    public function get_name(){return 'Historical synthetic product';}
}
class WC_Order {
    public function get_currency(){return 'EUR';}
    public function get_items($kind){return array(new Fixture_Order_Item());}
    public function get_order_number(){return 'FIXTURE-101';}
    public function get_total_tax(){return '10.50';}
    public function get_shipping_total(){return '5.00';}
    public function get_coupon_codes(){return array('FIXTURE');}
    public function has_status($statuses){return in_array($GLOBALS['fixture_scenario']==='failed'?'failed':'processing',$statuses,true);}
}
$GLOBALS['post']=(object)array('ID'=>99);
$GLOBALS['fixture_wc']=(object)array('session'=>new Fixture_Session(),'cart'=>new Fixture_Cart());
require dirname(__DIR__).'/includes/class-taxocommerce-insights-ecommerce.php';
require dirname(__DIR__).'/includes/ecommerce/ga4-events.php';
if ($scenario==='cart') {
    tci_google_ecommerce_queue_add_to_cart('synthetic',99,2);
}
tci_google_ecommerce_frontend_events();
