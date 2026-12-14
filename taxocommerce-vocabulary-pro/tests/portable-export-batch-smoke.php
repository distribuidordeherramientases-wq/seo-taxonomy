<?php
/** Regression for the bounded v1 export projection. */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
class TCV_Schema {
    public static function tables() {
        return array( 'objects'=>'objects', 'vocabulary'=>'vocabulary', 'product_att'=>'product_att', 'attributes'=>'attributes', 'terms'=>'terms' );
    }
}
class Portable_Export_DB {
    public $posts='posts';
    public $term_relationships='term_relationships';
    public $term_taxonomy='term_taxonomy';
    public $last_error='';
    public $reads=0;
    public function prepare($sql,...$args) {
        if(count($args)===1 && is_array($args[0])) $args=$args[0];
        return array($sql,$args);
    }
    public function get_row($request,$format) {
        return array('n'=>'28580','ceiling'=>'28580');
    }
    public function get_col($request) {
        list($sql,$args)=$request;
        $after=$args[0];$ceiling=$args[1];$limit=end($args);
        if($limit>101) throw new RuntimeException('Unbounded IDs');
        return $after >= $ceiling ? array() : range($after+1,min($ceiling,$after+$limit));
    }
    public function get_results($request,$format) {
        ++$this->reads;
        list($sql,$args)=$request;
        $semantic=false!==strpos($sql,'ov.object_id AS product_id');
        $ids=array_slice($args,$semantic?2:3);
        if(count($ids)>100) throw new RuntimeException('Unbounded relation query');
        return array_map(static function($id)use($semantic){
            return $semantic?array('product_id'=>$id,'semantic_group'=>'tipo','slug'=>'taladro','label'=>'Taladro','source'=>'classifier','confidence'=>'1','status'=>'1'):array('product_id'=>$id,'attribute_slug'=>'voltaje','term_slug'=>null,'valor_texto'=>null,'valor_numero'=>'18','valor_numero_max'=>null,'unidad'=>'V','valor_original'=>'18 V','orden'=>'0');
        },$ids);
    }
}
$GLOBALS['wpdb']=new Portable_Export_DB();
function absint($value){return abs((int)$value);}
function get_post_type($id){return 'product';}
function get_post($id){return (object)array('post_name'=>'producto-'.$id);}
function get_post_meta($id,$key,$single){return '_sku'===$key?'SKU-'.$id:'';}
function sanitize_title($s){return $s;}
function sanitize_text_field($s){return $s;}
function is_wp_error($v){return false;}
function wp_get_object_terms($ids,$taxonomy,$args){
    if(count($ids)>100||'all_with_object_id'!==$args['fields'])throw new RuntimeException('Invalid tag batch');
    return array_map(static function($id){return(object)array('object_id'=>$id,'slug'=>'bateria','name'=>'Batería');},$ids);
}
require dirname(__DIR__).'/modules/vocabulary/includes/class-tcv-portable.php';
function check_export($condition,$message){if(!$condition)throw new RuntimeException($message);}
$scopes=array('product_semantic','product_attributes','product_tags');
$bounds=TCV_Portable::product_bounds($scopes);
check_export($bounds===array('total'=>28580,'ceiling'=>28580),'Bounds');
$method=new ReflectionMethod('TCV_Portable','export_products');
$method->setAccessible(true);
$cursor=0;$count=0;$pages=0;
do{
    $ids=TCV_Portable::product_page_ids($scopes,$cursor,$bounds['ceiling'],TCV_Portable::EXPORT_BATCH_SIZE);
    $rows=$method->invoke(null,$scopes,$ids);
    check_export(count($rows)===count($ids),'Complete batch');
    foreach($rows as $row){
        ++$count;
        check_export($row['identity']['source_id']===$count,'Ordered, no duplicate product');
        check_export('18'===$row['attributes'][0]['valor_numero']&&'taladro'===$row['semantic'][0]['slug']&&'bateria'===$row['product_tags'][0]['slug'],'Exact v1 projection');
        check_export(!isset($row['attributes'][0]['product_id']),'No internal join ID');
    }
    if($ids)$cursor=end($ids);
    ++$pages;
}while(count($ids)===TCV_Portable::EXPORT_BATCH_SIZE);
check_export(28580===$count&&286===$pages&&572===$GLOBALS['wpdb']->reads,'Large catalogue uses exactly two assignment queries per batch');
$single=$method->invoke(null,array('product_attributes'),array(1));
check_export(isset($single[0]['attributes'])&&!isset($single[0]['semantic'],$single[0]['product_tags']),'Scope preserved');
echo "Portable export: 28,580 products in 286 bounded pages: PASS\n";
