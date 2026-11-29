<?php
/** Offline fixture: reject any network, session or order operation. */
define('ABSPATH', __DIR__);
define('TAXOCOMMERCE_SYSTEM_CHECK_VERSION', 'test');
define('HOUR_IN_SECONDS', 3600);
$GLOBALS['checkout_reports']=array();
$GLOBALS['checkout_admin']=1;
$GLOBALS['checkout_blog']=1;
function get_current_blog_id(){return $GLOBALS['checkout_blog'];}
function get_current_user_id(){return $GLOBALS['checkout_admin'];}
function set_transient($k,$v,$ttl){$GLOBALS['checkout_reports'][$k]=$v;return true;}
function get_transient($k){return $GLOBALS['checkout_reports'][$k]??false;}
$GLOBALS['settings']=array('woocommerce_currency'=>'USD','woocommerce_allowed_countries'=>'specific','woocommerce_specific_allowed_countries'=>array('US'),'woocommerce_ship_to_countries'=>'specific','woocommerce_specific_ship_to_countries'=>array('US'));
$GLOBALS['pages']=array('cart'=>12,'checkout'=>13);
$GLOBALS['stock']='instock';
$GLOBALS['price']='15.50';
$GLOBALS['product_type']='simple';
$GLOBALS['virtual']=false;
function __($v,$d=''){return $v;}
function absint($x){return abs((int)$x);}
function sanitize_key($x){return preg_replace('/[^a-z0-9_-]/','',strtolower($x));}
function get_option($k,$d=false){return $GLOBALS['settings'][$k]??$d;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function home_url($path='/'){return 'https://example.test'.$path;}
function wp_get_environment_type(){return 'production';}
function get_post($id){return (object)array('post_type'=>$id===99?'product':'page','post_status'=>'publish','post_password'=>'','post_content'=>$id===12?'[woocommerce_cart]':'[woocommerce_checkout]');}
function has_block($block,$post){return false;}
function has_shortcode($content,$code){return false!==strpos($content,'['.$code.']');}
function check_checkout($ok,$label){if(!$ok)throw new RuntimeException($label);}
function wc_create_order(){throw new RuntimeException('No order');}
function wp_remote_get(){throw new RuntimeException('No HTTP');}
function wp_remote_post(){throw new RuntimeException('No HTTP');}
function WC(){throw new RuntimeException('No session or cart');}
function indexed($r){return array_column($r['rows'],null,'id');}
require dirname(__DIR__).'/includes/class-taxocommerce-system-check-checkout.php';
$c='TaxoCommerce_System_Check_Checkout';
check_checkout('skip'===indexed($c::collect())['woocommerce']['status'],'independent of WooCommerce');
if(!function_exists('wc_get_page_id')){
    function wc_get_page_id($name){return $GLOBALS['pages'][$name]??-1;}
    function wc_get_product($id){
        if(99!==$id)return false;
        return new class {
            public function get_type(){return $GLOBALS['product_type'];}
            public function get_stock_status($context){return $GLOBALS['stock'];}
            public function get_price($context){return $GLOBALS['price'];}
            public function get_virtual($context){return $GLOBALS['virtual'];}
            public function get_downloadable($context){return $GLOBALS['virtual'];}
            public function get_downloads($context){return array('synthetic'=>array('file'=>'private-download-url'));}
            public function get_weight($context){return '2';}
            public function get_length($context){return '30';}
            public function get_width($context){return '20';}
            public function get_height($context){return '10';}
            public function get_shipping_class_id($context){return 5;}
        };
    }
}
$r=$c::collect(99);
$rows=indexed($r);
check_checkout('ok'===$rows['product']['status']&&'ok'===$rows['cart_page']['status']&&'ok'===$rows['checkout_page']['status'],'configured simple product and pages');
check_checkout('USD'===$rows['currency']['evidence']['currency'],'dynamic currency');
foreach($rows as $id=>$row)if(0===strpos($id,'runtime_'))check_checkout('skip'===$row['status'],'runtime remains unexecuted');
check_checkout(false===$r['purchase_executed']&&false===$r['analytics_events_sent'],'no commercial effects');
$GLOBALS['settings']['woocommerce_ship_to_countries']='disabled';
check_checkout('review'===indexed($c::collect(99))['product']['status'],'physical product shipping disabled');
$GLOBALS['virtual']=true;
$virtual_report=$c::collect(99);
check_checkout('ok'===indexed($virtual_report)['product']['status'],'virtual product without shipping');
check_checkout('na'===indexed($virtual_report)['product_shipping_profile']['status']&&'na'===indexed($virtual_report)['runtime_shipping']['status'],'virtual logistics not applicable');
check_checkout('ok'===indexed($virtual_report)['product_downloads']['status']&&strpos(json_encode($virtual_report),'private-download-url')===false,'only download count exported');
check_checkout($virtual_report['site_host']==='example.test','site identity');
$GLOBALS['product_type']='variable';
check_checkout('review'===indexed($c::collect(99))['product']['status'],'variable needs selection');
$GLOBALS['product_type']='simple';
$GLOBALS['stock']='outofstock';
check_checkout('review'===indexed($c::collect(99))['product']['status'],'out of stock');
$GLOBALS['stock']='instock';
$GLOBALS['price']='';
check_checkout('review'===indexed($c::collect(99))['product']['status'],'missing price');
$GLOBALS['price']='0';
check_checkout('ok'===indexed($c::collect(99))['product']['status'],'valid zero price');
$GLOBALS['pages']['checkout']=-1;
check_checkout('review'===indexed($c::collect(99))['checkout_page']['status'],'missing checkout');
check_checkout('skip'===indexed($c::collect())['product']['status'],'optional product not guessed');
check_checkout('review'===indexed($c::collect(123))['product']['status'],'invalid product');
$first=$c::collect(99);
$second=$first;$second['mode']='local_rehearsal';$second['product_id']=12;
check_checkout($c::save_report($first)&&$c::save_report($second),'save distinct modes');
check_checkout($c::saved_report('configuration_preflight')===$first&&$c::saved_report('local_rehearsal')===$second,'second report cannot replace first');
$GLOBALS['checkout_admin']=2;
check_checkout(null===$c::saved_report('configuration_preflight'),'admin isolation');
$GLOBALS['checkout_admin']=1;$GLOBALS['checkout_blog']=2;
check_checkout(null===$c::saved_report('local_rehearsal'),'site isolation');
$GLOBALS['checkout_reports']['tcs_checkout_preflight_2_1']=$second;
check_checkout($c::saved_report('local_rehearsal')===$second&&null===$c::saved_report('configuration_preflight'),'legacy snapshot read only as correct mode');
check_checkout(!$c::save_report(array('mode'=>'unexpected')),'invalid mode rejected');
echo "Checkout configuration preflight regression: OK (no sessions, orders, HTTP or analytics).\n";
