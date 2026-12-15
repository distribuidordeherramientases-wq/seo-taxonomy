<?php
/** Offline native-catalogue retrieval and L2 examination regressions. */
if ('cli'!==PHP_SAPI) exit(1);
define('ABSPATH',__DIR__.'/');
define('ARRAY_A','ARRAY_A');
function absint($v){return abs((int)$v);}
function wp_strip_all_tags($v){return strip_tags((string)$v);}
function remove_accents($v){return strtr((string)$v,array('á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U'));}
function sanitize_key($v){return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$v));}
function sanitize_title($v){return trim(preg_replace('/[^a-z0-9]+/','-',strtolower(remove_accents($v))),'-');}
function sanitize_text_field($v){return trim(strip_tags((string)$v));}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function get_bloginfo($key){return 'UTF-8';}
function current_time($key){return '2026-12-11 23:00:00';}
function get_option($key,$default=false){return $default;}
function is_wp_error($v){return false;}
function taxonomy_exists($v){return in_array($v,array('product_tag','product_cat','product_brand','pa_tension'),true);}
function get_object_taxonomies($type){return array('product_tag','product_cat','product_brand','pa_tension');}
function get_post_status($id){return 'publish';}
function get_permalink($id){return 'https://example.test/product/'.$id;}
class WP_Post{
    public $ID; public $post_title;
    function __construct($id,$title){$this->ID=$id;$this->post_title=$title;}
}
class WP_Term{
    public $term_id;public $term_taxonomy_id;public $taxonomy;public $name;public $slug;
    function __construct($id,$tax,$name){$this->term_id=$id;$this->term_taxonomy_id=$id;$this->taxonomy=$tax;$this->name=$name;$this->slug=sanitize_title($name);}
}
class L2_Attribute{
    private $name;private $values;
    function __construct($name,$values){$this->name=$name;$this->values=$values;}
    function get_name(){return $this->name;}
    function get_options(){return $this->values;}
}
class L2_Product{
    public $id;public $title;public $excerpt;public $description;public $sku;public $attributes;public $terms;public $visibility='visible';
    function __construct($id,$title,$excerpt,$description,$sku,$attributes=array(),$terms=array()){
        $this->id=$id;$this->title=$title;$this->excerpt=$excerpt;$this->description=$description;$this->sku=$sku;$this->attributes=$attributes;$this->terms=$terms;
    }
    function get_id(){return $this->id;}
    function get_name(){return $this->title;}
    function get_short_description(){return $this->excerpt;}
    function get_description(){return $this->description;}
    function get_sku(){return $this->sku;}
    function get_attributes(){return $this->attributes;}
    function get_catalog_visibility(){return $this->visibility;}
}
function wc_get_product($id){return $GLOBALS['products'][$id]??false;}
function wc_get_product_id_by_sku($sku){foreach($GLOBALS['products'] as $p)if($p->id!==($GLOBALS['omit_id']??0)&&0===strcasecmp($p->sku,$sku))return $p->id;return 0;}
function get_post_type($id){return 'product';}
function get_post_field($field,$id){return 'post_password'===$field&&$id===($GLOBALS['protected_id']??0)?'protected':'';}
function get_the_terms($id,$taxonomy){return array_values(array_filter(wc_get_product($id)->terms,static function($t)use($taxonomy){return $t->taxonomy===$taxonomy;}));}
function wp_get_object_terms($id,$taxonomy,$args=array()){
    $out=array();
    foreach((array)$taxonomy as $tax)$out=array_merge($out,get_the_terms($id,$tax));
    if('ids'===($args['fields']??''))return array_column($out,'term_id');
    if('names'===($args['fields']??''))return array_column($out,'name');
    return $out;
}
function wp_get_post_terms($id,$taxonomy,$args=array()){return wp_get_object_terms($id,$taxonomy,$args);}
function get_term($id,$taxonomy){foreach($GLOBALS['products'] as $p)foreach($p->terms as $t)if($t->term_id===$id&&$t->taxonomy===$taxonomy)return $t;return false;}
function wc_attribute_label($name){return 'pa_tension'===$name?'Tensión':$name;}
function l2_plain($s){return strtolower(remove_accents((string)$s));}
function get_terms($args){
    $ids=array();
    foreach($GLOBALS['products'] as $p)foreach($p->terms as $t){
        if(in_array($t->taxonomy,$args['taxonomy'],true)&&false!==strpos(l2_plain($t->name),l2_plain($args['name__like'])))$ids[$t->term_taxonomy_id]=$t->term_taxonomy_id;
    }
    return array_slice(array_values($ids),0,$args['number']);
}
/** Model WP's AND of search words across title/excerpt/content, never return
 * every product unconditionally. Structured queries separately model WP APIs.
 */
function get_posts($args){
    if (!empty($GLOBALS['forbid_search'])) throw new RuntimeException('L2 inventory audit must not search');
    $out=array();
    foreach($GLOBALS['products'] as $p){
        if($p->id===($GLOBALS['omit_id']??0))continue;
        if(isset($args['s'])){
            $haystack=l2_plain($p->title.' '.$p->excerpt.' '.$p->description);
            foreach(preg_split('/\s+/',l2_plain($args['s']),-1,PREG_SPLIT_NO_EMPTY) as $word)if(false===strpos($haystack,$word))continue 2;
        }
        if(isset($args['tax_query'])){
            if(!array_intersect(array_column($p->terms,'term_taxonomy_id'),$args['tax_query'][0]['terms']))continue;
        }
        if(isset($args['meta_query'])){
            $matches=array();
            foreach($args['meta_query'] as $rule){
                if(!is_array($rule))continue;
                $haystack=$p->sku;
                if('_product_attributes'===$rule['key']){
                    $haystack='';
                    foreach($p->attributes as $a)$haystack.=' '.$a->get_name().' '.implode(' ',$a->get_options());
                }
                $matches[]=false!==strpos(l2_plain($haystack),l2_plain($rule['value']));
            }
            if(!$matches||('AND'===($args['meta_query']['relation']??'AND')?in_array(false,$matches,true):!in_array(true,$matches,true)))continue;
        }
        $out[]=new WP_Post($p->id,$p->title);
    }
    return array_slice($out,0,$args['posts_per_page']??80);
}
class TaxoCommerce_Dependiente_Knowledge_Transfer{
    public static function l9_table(){return 'fixture_l9';}
    public static function rules_table(){return 'fixture_rules';}
}
class L2_DB{
    public $last_error='';public $prefix='fixture_';public $rows=array();public $writes=0;
    function prepare($sql,...$args){return array($sql,count($args)===1&&is_array($args[0])?$args[0]:$args);}
    function replace($table,$row){++$this->writes;$this->rows[$row['source_hash']]=$row;return 1;}
    function get_col($query){
        list($sql,$args)=$query;
        return array_column(array_filter($this->rows,static function($r)use($args){return $r['product_id']===$args[1]&&$r['lesson_key']===$args[2]&&$r['active'];}),'source_hash');
    }
    function get_var($query){
        list($sql,$args)=$query;
        if(false!==strpos($sql,'AND source_hash=%s AND')){
            $r=$this->rows[$args[3]]??null;
            return $r&&$r['product_id']===$args[1]&&$r['lesson_key']===$args[2]&&($r['active']||$r['source_brain_id']===$args[4])?$r['source_hash']:null;
        }
        return null;
    }
    function get_results($query,$mode=null){return array();}
    function esc_like($s){return $s;}
}
require dirname(__DIR__).'/includes/class-tcd-sources.php';
require dirname(__DIR__).'/includes/class-tcd-intelligence.php';
function check_l2($condition,$message){if(!$condition)throw new RuntimeException($message);}
function private_l2($name,...$args){$m=new ReflectionMethod('TaxoCommerce_Dependiente_Intelligence',$name);$m->setAccessible(true);return $m->invokeArgs(null,$args);}
try{
    $body=str_repeat('Descripción del motor y transmisión. ',80).'<table><tr><td>Amperaje</td><td>4.0Ah</td></tr><tr><td>Voltaje</td><td>18V</td></tr></table>';
    $GLOBALS['products']=array(
        139379=>new L2_Product(139379,'Taladro Percutor DeWALT DCD996M1','Transmisión metálica reforzada',$body,'DCD996M1-SKU'),
        2=>new L2_Product(2,'Taladro Makita 750W','Motor','Voltaje: 230 V','MAK-230'),
        3=>new L2_Product(3,'Sierra 18V','Sierra','Voltaje 18V','SIERRA18'),
        4=>new L2_Product(4,'Taladro Bosch','Motor','Portátil','BOSCH18',array(new L2_Attribute('Voltaje',array('18 V')))),
        5=>new L2_Product(5,'Taladro Einhell','Motor','Voltaje: 118 V','EIN118'),
        6=>new L2_Product(6,'Taladro Metabo','Motor','Motor','META',array(),array(new WP_Term(61,'product_tag','Voltaje 18V'))),
        7=>new L2_Product(7,'Taladro Milwaukee','Motor 18 V','Motor','MIL'),
        8=>new L2_Product(8,'Taladro oculto 18V','Motor','Voltaje 18V','HIDDEN'),
    );
    $GLOBALS['products'][8]->visibility='hidden';
    // Crowded source and taxonomy pools reproduce the reported failure modes.
    for($i=100;$i<165;$i++){
        $GLOBALS['products'][$i]=new L2_Product($i,'VEVOR accesorio genérico','Repuesto','Descripción genérica','vevor-us-p_'.str_pad((string)$i,12,'0',STR_PAD_LEFT),array(),array(new WP_Term(80,'product_cat','Carros posicionadores de vehículos')));
    }
    $GLOBALS['products'][145427]=new L2_Product(145427,'VEVOR bomba manual','Bomba','Motor','vevor-us-p_010546827122');
    $GLOBALS['products'][11072]=new L2_Product(11072,'Gato Eléctrico para Remolque','Control remoto','Elevación de remolque','GATO-1',array(),array(new WP_Term(80,'product_cat','Carros posicionadores de vehículos')));
    $GLOBALS['products'][56944]=new L2_Product(56944,'Cubierta solar 6,1 m','Piscina','Protección solar','CUB-61');
    $GLOBALS['products'][81055]=new L2_Product(81055,'Aoyue C005A','Soldadura','Estación','56');
    $GLOBALS['products'][999]=new L2_Product(999,'Gato privado','Control','Motor','PRIVATE-999');
    $GLOBALS['protected_id']=999;
    $GLOBALS['wpdb']=new L2_DB();
    $fields=TaxoCommerce_Dependiente_Lexical::fields(wc_get_product(139379));
    $snapshot=TaxoCommerce_Dependiente_Lexical::snapshot($fields);
    check_l2($snapshot['fields']['description']['bytes']>1700,'Full description read before preview truncation');
    check_l2('18v'===$snapshot['probes']['description']['term'],'Independent voltage probe not present in title');
    check_l2(!isset($snapshot['description'])&&strlen(wp_json_encode($snapshot))<3500,'No copied description in compact receipt/probes');
    check_l2(TaxoCommerce_Dependiente_Lexical::normalize('18V')===TaxoCommerce_Dependiente_Lexical::normalize('18 V'),'Compact and spaced units');
    $hits=TaxoCommerce_Dependiente_Lexical::search('Busco un taladro de 18 V');
    foreach(array(139379,4,6,7) as $id)check_l2(isset($hits[$id]),'Recover all supported native channels: '.$id);
    foreach(array(2,3,5,8) as $id)check_l2(!isset($hits[$id]),'Reject wrong term/voltage or nonsearchable source: '.$id);
    check_l2(TaxoCommerce_Dependiente_Lexical::field_matches('18 V','description',$hits[139379]),'Actual long description is evidence');
    check_l2(TaxoCommerce_Dependiente_Lexical::field_matches('18 V','attributes',$hits[4]),'Native custom attribute is evidence');
    check_l2(TaxoCommerce_Dependiente_Lexical::field_matches('18 V','tags',$hits[6]),'Native taxonomy label is evidence');
    check_l2(TaxoCommerce_Dependiente_Lexical::field_matches('18 V','excerpt',$hits[7]),'Native excerpt is evidence');
    check_l2(isset(TaxoCommerce_Dependiente_Lexical::search('DCD996M1-SKU')[139379]),'Native SKU recovery');
    check_l2(145427===array_key_first(TaxoCommerce_Dependiente_Lexical::search('vevor-us-p_010546827122')),'Exact punctuated SKU outranks crowded prefix');
    check_l2(145427===array_key_first(TaxoCommerce_Dependiente_Lexical::search('vevor us p 010546827122')),'Old normalized SKU probe recovered without using target ID');
    check_l2(81055===array_key_first(TaxoCommerce_Dependiente_Lexical::search('56')),'Short numeric SKU exact identity');
    $mixed=TaxoCommerce_Dependiente_Lexical::search('gato electrico posicionadores');
    check_l2(isset($mixed[11072])&&TaxoCommerce_Dependiente_Lexical::field_matches('posicionadores','categories',$mixed[11072]),'Native text AND category recovers target beyond crowded taxonomy pool');
    check_l2(isset(TaxoCommerce_Dependiente_Lexical::search('cubierta solar 6.1m')[56944]),'Decimal comma and spaced unit candidates');
    check_l2(!isset(TaxoCommerce_Dependiente_Lexical::search('PRIVATE-999')[999]),'Exact SKU cannot expose a password-protected product');
    $legacy_sku=$snapshot;$legacy_sku['probes']['sku']['query']=TaxoCommerce_Dependiente_Lexical::normalize($fields['sku']);
    check_l2(TaxoCommerce_Dependiente_Lexical::digest($legacy_sku)===TaxoCommerce_Dependiente_Lexical::digest($snapshot),'Changing query strategy does not invalidate source fingerprint');
    $facts=array('lexical'=>$snapshot);
    $item=array('source_id'=>139379,'source_type'=>'product','title'=>$fields['title'],'facts'=>$facts);
    $row=array('source_id'=>139379,'source_type'=>'product','title'=>$fields['title'],'context_json'=>wp_json_encode($facts));
    $stage='modern:L2:S77';
    check_l2('l2_receipt_missing'===private_l2('evaluate_row',2,$row,$stage)['exam_status'],'Title/native catalogue alone cannot pass acquisition exam');
    private_l2('stage_l2_lexical',$item,$stage);
    $GLOBALS['forbid_search']=true;
    $case=private_l2('evaluate_row',2,$row,$stage);
    check_l2($case['acquisition_passed']&&$case['top8']&&!$case['top1']&&!$case['top3']&&0===$case['rank']&&''===$case['query'],'Actual acquired receipt passes L2 without search or rank');
    check_l2('inventory_integrity'===$case['quality_metric']&&'verified'===$case['field_checks']['description']&&'empty'===$case['field_checks']['attributes'],'Present fields verified and empty attributes reported separately');
    $without_probes=TaxoCommerce_Dependiente_Lexical::snapshot($fields,false);
    check_l2(empty($without_probes['probes'])&&TaxoCommerce_Dependiente_Lexical::digest($without_probes)===TaxoCommerce_Dependiente_Lexical::digest($snapshot),'New acquisition creates no questions, old receipts still valid');
    $report=array();$record=new ReflectionMethod('TaxoCommerce_Dependiente_Intelligence','record_l9_exam_metrics');$record->setAccessible(true);$record->invokeArgs(null,array(&$report,$case));
    check_l2(1===$report['l2_fields']['description']['verified']&&1===$report['l2_fields']['attributes']['empty']&&1===$report['acquisition_passed'],'Report measured verified and empty fields separately');
    $GLOBALS['omit_id']=139379;
    check_l2('passed'===private_l2('evaluate_row',2,$row,$stage)['exam_status'],'An acquisition audit does not require the product to rank in a query');
    unset($GLOBALS['forbid_search']);
    unset($GLOBALS['omit_id']);
    foreach($GLOBALS['wpdb']->rows as &$receipt)$receipt['active']=1;
    unset($receipt);
    $writes=$GLOBALS['wpdb']->writes;
    private_l2('stage_l2_lexical',$item,'modern:L2:S78');
    check_l2($writes===$GLOBALS['wpdb']->writes,'No duplicate identical approved receipt');
    $GLOBALS['products'][139379]->description.=' Modificado.';
    check_l2('l2_source_changed'===private_l2('evaluate_row',2,$row,$stage)['exam_status'],'Changed live source is not falsely marked a retrieval failure');
    $changed=private_l2('evaluate_row',2,$row,$stage);
    check_l2(!$changed['evaluable']&&'changed'===$changed['field_checks']['description'],'Changed field explicitly reported, not silently counted as acquired');
    $GLOBALS['products'][139379]->description=$body;
    $legacy=$row;$legacy['context_json']='{}';
    check_l2(!private_l2('evaluate_row',2,$legacy,$stage)['evaluable'],'Old title-only exam requires fresh L2');
    check_l2(TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(2,array('quality_engine_revision'=>'l4-l9-technical-v1')),'Only old L2 report invalidated');
    check_l2(TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(4,array('quality_engine_revision'=>'l4-l9-technical-v1')),'Previous L4 report requires canonical attribute retraining');
    check_l2(!TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(4,array('quality_engine_revision'=>'l4-canonical-evidence-v2')),'Current L4 report preserved');
    check_l2(!TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(9,array('quality_engine_revision'=>'l4-l9-technical-v1')),'L9 report preserved');
    check_l2(TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(2,array('quality_engine_revision'=>'l2-native-text-v1')),'Previous L2 exam is stale; source receipt still valid');
    check_l2(TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(2,array('quality_engine_revision'=>'l2-native-retrieval-v2')),'Old rank exam cannot validate new acquisition');
    $result=TaxoCommerce_Dependiente_Intelligence::search_products('taladro',8,'',array(),'taladro 18 V');
    $ids=array_column($result,'id');
    check_l2(in_array(139379,$ids,true)&&!in_array(2,$ids,true)&&!in_array(5,$ids,true),'Raw query retained and technical gate preserved in public ranking');
    $dewalt=array_values(array_filter($result,static function($r){return 139379===$r['id'];}))[0];
    check_l2(in_array('l2_text',$dewalt['sources'],true)&&!empty($dewalt['lexical_evidence']['fields']['description']),'Public evidence identifies L2 description channel');
    echo "PASS: L2 complete native field acquisition, compact receipts, sampled acquisition without ranking, independent literal search, original query and L4/L9 constraints.\n";
}catch(Throwable $e){fwrite(STDERR,'FAIL L2 lexical: '.$e->getMessage().PHP_EOL);exit(1);}
