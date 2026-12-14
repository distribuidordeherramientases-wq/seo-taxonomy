<?php
/** Offline regressions for technical extraction, L4/L9 evidence and isolated course state. */
if ( 'cli' !== PHP_SAPI ) exit(1);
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
function current_time($key){return '2026-12-11 20:00:00';}
function wp_parse_args($a,$b){return array_merge($b,$a);}
function get_option($key,$default=false){return $default;}
function wp_generate_uuid4(){return 'fixture-parent-uuid';}
function is_wp_error($v){return false;}
function taxonomy_exists($v){return false;}
function wp_get_post_terms($id,$tax,$args=array()){return array();}
function get_post_status($id){return 'publish';}
function get_permalink($id){return 'https://example.test/product/'.$id;}
class WP_Term {}
class WP_Post {
    public $ID;
    public $post_title;
    public function __construct($id,$title){$this->ID=$id;$this->post_title=$title;}
}
class TCD_Fixture_Product {
    private $id; private $title; private $body;
    public function __construct($id,$title,$body){$this->id=$id;$this->title=$title;$this->body=$body;}
    public function get_id(){return $this->id;}
    public function get_name(){return $this->title;}
    public function get_status(){return 'publish';}
    public function get_description(){return $this->body;}
    public function get_short_description(){return 'Motor y transmisión.';}
    public function get_attributes(){return array();}
}
function wc_get_product($id){return $GLOBALS['products'][$id]??false;}
function get_posts($args){return array_map(static function($p){return new WP_Post($p->get_id(),$p->get_name());},array_values($GLOBALS['products']??array()));}
class TaxoCommerce_Dependiente_Knowledge_Transfer {
    public static function l9_table(){return 'fixture_l9';}
    public static function rules_table(){return 'fixture_rules';}
}
class Technical_Test_DB {
    public $last_error='';
    public $prefix='fixture_';
    public $rows=array();
    public $writes=0;
    public function prepare($sql,...$args){return array($sql,count($args)===1&&is_array($args[0])?$args[0]:$args);}
    public function replace($table,$row){++$this->writes;$this->rows[$row['source_hash']]=$row;return 1;}
    public function get_var($query){return null;} // Optional Vocabulary absent.
    public function esc_like($value){return $value;}
    public function get_col($query){
        list($sql,$args)=$query;
        return array_column(array_filter($this->rows,static function($row)use($args){return $row['product_id']===$args[1]&&$row['lesson_key']===$args[2]&&$row['active'];}),'source_hash');
    }
    public function get_results($query,$mode=null){
        list($sql,$args)=$query;
        if(strpos($sql,'WHERE product_id=%d AND lesson_key=%s')!==false){
            return array_values(array_filter($this->rows,static function($row)use($args){return $row['product_id']===$args[1]&&$row['lesson_key']===$args[2]&&($row['active']||$row['source_brain_id']===$args[3]);}));
        }
        // Real runtime exercised with native catalog fallback, no fake semantic hits.
        return array();
    }
}
require dirname(__DIR__).'/includes/class-tcd-sources.php';
require dirname(__DIR__).'/includes/class-tcd-academy.php';
require dirname(__DIR__).'/includes/class-tcd-intelligence.php';
function verify_tcd($ok,$msg){if(!$ok)throw new RuntimeException($msg);}
function tcd_private($name,...$args){$m=new ReflectionMethod('TaxoCommerce_Dependiente_Intelligence',$name);$m->setAccessible(true);return $m->invokeArgs(null,$args);}
try{
    $title='Taladro Percutor DeWALT DCD996M1';
    $body=str_repeat('Descripción del motor y transmisión. ',80).'<table><tr><td>Amperaje</td><td>4.0Ah</td></tr><tr><td>Voltaje</td><td>18V</td></tr><tr><td>Nº de Baterías</td><td>1 Ud.</td></tr></table>';
    $t=TaxoCommerce_Dependiente_Technical::extract($title,'Tres velocidades',$body);
    verify_tcd('18 V'===$t['specs']['voltage']['value'],'18 V in long description past old snapshot truncation');
    verify_tcd(in_array('description:label',$t['specs']['voltage']['sources'],true),'Preserve evidence source');
    verify_tcd('4 Ah'===$t['specs']['battery_capacity']['value'],'Normalize amperage capacity');
    verify_tcd('yes'===$t['specs']['percussion']['value'],'Percussion in title');
    $wanted=TaxoCommerce_Dependiente_Technical::requirements('taladro 18V');
    verify_tcd('18 V'===$wanted['voltage']['value'],'Compact voltage query');
    verify_tcd('18 V'===TaxoCommerce_Dependiente_Technical::requirements('taladro 0,018 kV')['voltage']['value'],'Convert kV and decimal comma');
    verify_tcd('yes'===TaxoCommerce_Dependiente_Technical::requirements('taladro 18 V con percusión')['percussion']['value'],'Explicit second condition');
    verify_tcd(array()===TaxoCommerce_Dependiente_Technical::requirements('taladro entre 18 y 20 V'),'Do not treat range as equality');
    verify_tcd(array()===TaxoCommerce_Dependiente_Technical::requirements('taladro 18-20V'),'Do not treat compact range as equality');
    verify_tcd(array()===TaxoCommerce_Dependiente_Technical::requirements('taladro profesional de media potencia'),'No numeric inference from preferences');
    $corded=TaxoCommerce_Dependiente_Technical::extract('Taladro Makita 750 W','','Voltaje: 230 V');
    verify_tcd(!TaxoCommerce_Dependiente_Technical::matches($wanted,$corded),'230 V cannot meet 18 V');
    verify_tcd(!TaxoCommerce_Dependiente_Technical::matches($wanted,TaxoCommerce_Dependiente_Technical::extract('Taladro 450 W','','')),'Unknown voltage cannot meet 18 V');
    $conflict=TaxoCommerce_Dependiente_Technical::extract($title,'',$body,array('Tensión (V)'=>array('230')));
    verify_tcd(isset($conflict['conflicts']['voltage'])&&!isset($conflict['specs']['voltage']),'Conflicting attribute and text are not silently resolved');
    $compat=TaxoCommerce_Dependiente_Technical::extract('Adaptador compatible con taladro 18V','','');
    verify_tcd(!isset($compat['specs']['voltage']),'Compatibility mention is not a product voltage');
    $facts=array('technical'=>$t,'features'=>array(),'vocabulary'=>array('tipo'=>array(array('label'=>'Taladro','slug'=>'taladro','id'=>1))),
        'categories_detail'=>array(array('name'=>'Taladros percutores','taxonomy'=>'product_cat')),
        'brands_detail'=>array(array('name'=>'DeWALT')),'short_description'=>'Tres velocidades y transmisión metálica');
    $item=array('lesson'=>4,'source_id'=>139379,'source_type'=>'product','title'=>$title,'facts'=>$facts);
    $row=array('source_id'=>139379,'source_type'=>'product','title'=>$title,'context_json'=>wp_json_encode($facts),'status'=>'learned');
    $GLOBALS['wpdb']=new Technical_Test_DB();
    $stage='modern:L4:S99';
    verify_tcd(!tcd_private('evaluate_row',4,$row,$stage)['top8'],'Identity and frozen source alone cannot pass L4');
    tcd_private('stage_l4_features',$item,$stage,true);
    $exam=tcd_private('evaluate_row',4,$row,$stage);
    verify_tcd($exam['top8']&&count($exam['expected_features'])>=3,'Actual learned typed signals pass L4');
    $before=$GLOBALS['wpdb']->writes;
    foreach($GLOBALS['wpdb']->rows as &$signal)$signal['active']=1;
    unset($signal);
    tcd_private('stage_l4_features',$item,'modern:L4:S100',true);
    verify_tcd($before===$GLOBALS['wpdb']->writes,'Repeating a lesson preserves existing active identical memory');
    foreach($GLOBALS['wpdb']->rows as $hash=>$signal)if('technical_voltage'===$signal['signal_type'])unset($GLOBALS['wpdb']->rows[$hash]);
    $exam=tcd_private('evaluate_row',4,$row,$stage);
    verify_tcd(!$exam['top8']&&'technical_voltage'===$exam['missing_features'][0]['signal_type'],'Missing voltage fails L4 although other features exist');
    $legacy=$row;$old=$facts;unset($old['technical']);$legacy['context_json']=wp_json_encode($old);
    verify_tcd(!tcd_private('evaluate_row',4,$legacy,$stage)['evaluable'],'Old identity-only L4 report requires retraining');
    // Optional adapter must be safe with no Vocabulary plugin.
    $missing_provider=TaxoCommerce_Dependiente_Sources::canonical_product_attributes(139379);
    verify_tcd('unavailable'===$missing_provider['status']&&!$missing_provider['rows'],'No mandatory Vocabulary dependency');
    // Late provider fixture mirrors the real schema; all reads use the product ID.
    class TCV_Schema {
        public static function tables(){return array('product_att'=>'fixture_pa','attributes'=>'fixture_a','terms'=>'fixture_t');}
    }
    $native_db=$GLOBALS['wpdb'];
    $GLOBALS['wpdb']=new class extends Technical_Test_DB {
        public $canonical=array();
        public $fail_read=false;
        public function get_results($query,$mode=null){
            if(strpos($query[0],'a.slug AS attribute_slug')!==false){
                verify_tcd($query[1]===array('fixture_pa','fixture_a','fixture_t',145370),'Prepared exact product lookup');
                verify_tcd(strpos($query[0],'a.activo=1')!==false&&strpos($query[0],'t.activo=1')!==false,'Only active compatible terms');
                $this->last_error=$this->fail_read?'fixture error':'';
                return $this->fail_read?null:$this->canonical;
            }
            return parent::get_results($query,$mode);
        }
    };
    $db=$GLOBALS['wpdb'];
    $base_attr=array('attribute_type'=>'termino','unit_base'=>null,'term_slug'=>null,'term_name'=>null,'valor_texto'=>null,'valor_numero'=>null,'valor_numero_max'=>null,'unidad'=>null,'valor_original'=>null);
    $brand=array_merge($base_attr,array('attribute_slug'=>'marca','attribute_name'=>'Marca','term_slug'=>'vevor','term_name'=>'VEVOR'));
    $chemistry=array_merge($base_attr,array('attribute_slug'=>'quimica','attribute_name'=>'Química','term_slug'=>'lifepo4','term_name'=>'LiFePO4'));
    $range=array_merge($base_attr,array('attribute_slug'=>'tension','attribute_name'=>'Tensión','attribute_type'=>'rango','valor_numero'=>'12.000000','valor_numero_max'=>'24.000000','unidad'=>'V'));
    $db->canonical=array($brand,$chemistry,$range);
    $canonical=TaxoCommerce_Dependiente_Sources::canonical_product_attributes(145370);
    verify_tcd('available'===$canonical['status']&&3===count($canonical['rows'])&&'24.000000'===$canonical['rows'][2]['valor_numero_max'],'Read canonical term and exact range without losing units');
    $cfacts=array('technical'=>TaxoCommerce_Dependiente_Technical::extract('Battery charger','',''),'features'=>array(),'vocabulary'=>array(),'canonical_attributes'=>$canonical);
    $citem=array('lesson'=>4,'source_id'=>145370,'source_type'=>'product','title'=>'Battery charger','facts'=>$cfacts);
    $crow=array('source_id'=>145370,'source_type'=>'product','title'=>'Battery charger','context_json'=>wp_json_encode($cfacts));
    verify_tcd(!tcd_private('evaluate_row',4,$crow,$stage)['top8'],'Canonical data alone without persisted memory does not pass');
    tcd_private('stage_l4_features',$citem,$stage);
    $cexam=tcd_private('evaluate_row',4,$crow,$stage);
    verify_tcd($cexam['top8']&&3===count($cexam['expected_features']),'Learn canonical attributes including terms and ranges');
    verify_tcd(!in_array('technical_voltage',array_column($cexam['expected_features'],'signal_type'),true),'Range not turned into exact voltage');
    foreach($db->rows as $hash=>$signal)if('feature_canonical'===$signal['signal_type']){unset($db->rows[$hash]);break;}
    verify_tcd(!tcd_private('evaluate_row',4,$crow,$stage)['top8'],'A missing canonical signal fails the exam');
    $cfacts['canonical_attributes']['rows']=array($brand);
    $crow['context_json']=wp_json_encode($cfacts);
    verify_tcd(!tcd_private('evaluate_row',4,$crow,$stage)['evaluable'],'Brand alone does not pass L4');
    $db->canonical=array();
    verify_tcd('empty'===TaxoCommerce_Dependiente_Sources::canonical_product_attributes(145370)['status'],'Genuine empty attributes distinguished from unavailable plugin');
    $db->canonical=array_fill(0,257,$brand);
    verify_tcd('limit_exceeded'===TaxoCommerce_Dependiente_Sources::canonical_product_attributes(145370)['status'],'Never silently truncate canonical source');
    $db->fail_read=true;
    $cfacts['canonical_attributes']=TaxoCommerce_Dependiente_Sources::canonical_product_attributes(145370);
    $crow['context_json']=wp_json_encode($cfacts);
    verify_tcd('l4_canonical_read_incomplete'===tcd_private('evaluate_row',4,$crow,$stage)['exam_status'],'Provider read failure not treated as missing catalogue data');
    verify_tcd(TaxoCommerce_Dependiente_Intelligence::quality_report_is_stale(4,array('quality_engine_revision'=>'l4-l9-technical-v1')),'Old L4 report stale');
    $GLOBALS['wpdb']=$native_db;
    $signals=tcd_private('signals_from_item',$item);
    verify_tcd(in_array('technical_voltage',array_column($signals,'signal_type'),true),'L9 carries the voltage into searchable memory');
    $need=TaxoCommerce_Dependiente_Sources::l9_exam_need($facts,$title);
    verify_tcd($need['question_valid']&&'requirements'===$need['scope']&&false!==strpos($need['query'],'18 V'),'L9 asks for typed condition, not SKU');
    $other=$facts;$other['title']='Taladro Percutor Bosch 18V';$other['brands_detail']=array(array('name'=>'Bosch'));
    verify_tcd('matches'===TaxoCommerce_Dependiente_Sources::l9_candidate_verdict($need,$other)['state'],'Equivalent product can satisfy technical need without original brand or ID');
    $other['technical']=$corded;
    verify_tcd('does_not_match'===TaxoCommerce_Dependiente_Sources::l9_candidate_verdict($need,$other)['state'],'Contradictory candidate fails independent exam');
    $GLOBALS['products']=array(
        139379=>new TCD_Fixture_Product(139379,$title,$body),
        2=>new TCD_Fixture_Product(2,'Taladro Makita 750 W','Voltaje: 230 V'),
        3=>new TCD_Fixture_Product(3,'Taladro Makita 450 W','Sin especificación de tensión')
    );
    $results=TaxoCommerce_Dependiente_Intelligence::search_products('taladro 18V',8);
    verify_tcd(array(139379)===array_column($results,'id'),'Runtime excludes higher-ranked incompatible and unknown products');
    verify_tcd(count(TaxoCommerce_Dependiente_Intelligence::search_products('taladro',8))===3,'Broad nontechnical search remains unchanged');
    $parent=array('run_id'=>'original','status'=>'completed','lesson'=>12,'phase'=>'maintenance','snapshot_id'=>0,'processed'=>1234,'individual_snapshots'=>array(2=>40));
    foreach(range(1,11) as $lesson){
        $run=TaxoCommerce_Dependiente_Academy::individual_state($parent,$lesson,'isolated-'.$lesson);
        verify_tcd($lesson===$run['lesson']&&'running'===$run['status']&&$run['individual_parent']['run_id']==='original','All eleven selectable modules');
        verify_tcd(!TaxoCommerce_Dependiente_Academy::can_start_individual($run),'No concurrent isolated lesson');
        $restored=TaxoCommerce_Dependiente_Academy::individual_return_state($run,$lesson<=10?100+$lesson:0,true);
        verify_tcd('original'===$restored['run_id']&&12===$restored['lesson']&&'completed'===$restored['status']&&1234===$restored['processed'],'Preserve original course and M12 identity');
        verify_tcd(empty($restored['individual_parent']),'No auto-advance or nested isolated run');
        if($lesson<=10)verify_tcd(100+$lesson===$restored['individual_snapshots'][$lesson],'New snapshot remains addressable');
    }
    $paused=$parent;$paused['status']='stopped';$paused['lesson']=4;$paused['phase']='quality';$paused['snapshot_id']=12;
    $run=TaxoCommerce_Dependiente_Academy::individual_state($paused,4,'isolated');
    $restored=TaxoCommerce_Dependiente_Academy::individual_return_state($run,99,true);
    verify_tcd(5===$restored['lesson']&&'stopped'===$restored['status'],'Completing the blocked lesson does not automatically launch the next');
    $exit=TaxoCommerce_Dependiente_Academy::individual_return_state($run,99,false);
    verify_tcd(4===$exit['lesson']&&12===$exit['snapshot_id']&&'stopped'===$exit['status'],'Exit preserves original paused cursor, no fake pass');
    echo "PASS: full-description technical facts, units, conflicts, L4 learned evidence, L9 independent need, real search filter and L1–L10/M11 isolated course state.\n";
}catch(Throwable $e){fwrite(STDERR,'FAIL technical learning: '.$e->getMessage().PHP_EOL);exit(1);}
