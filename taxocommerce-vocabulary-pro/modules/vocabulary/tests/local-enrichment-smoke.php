<?php
/**
 * Offline local enrichment regression. No live WordPress, network or writes.
 *
 * @package TaxoCommerceVocabulary
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function remove_accents( $s ) { return strtr( $s, array( 'á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','Á'=>'A','É'=>'E','Í'=>'I','Ó'=>'O','Ú'=>'U' ) ); }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $v ) ); }
function __( $s, $domain = '' ) { return $s; }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_post_status( $id ) { return 9 === $id ? 'draft' : 'publish'; }
function get_post_type( $id ) { return 'product'; }
function get_the_title( $id ) { return 'Taladro percutor'; }
function get_post( $id ) { return (object) array( 'ID'=>$id, 'post_type'=>'product', 'post_title'=>'Taladro percutor MAKITA 680 W', 'post_excerpt'=>'', 'post_content'=>'' ); }
function wp_get_post_terms( $id, $tax, $args = array() ) { return array(); }
function taxonomy_exists( $tax ) { return false; }
function get_post_meta( $id, $key, $single = true ) { return ''; }
function has_filter( $name ) {
    return ( 'taxocommerce_auditor_inspect_product_for_enrichment' === $name && isset( $GLOBALS['tcv_test_inspection'] ) ) ||
        ( 'taxocommerce_auditor_start_product_audit' === $name && isset( $GLOBALS['tcv_test_start_audit'] ) );
}
function apply_filters( $name, $value, ...$args ) {
    if ( 'taxocommerce_auditor_start_product_audit' === $name && has_filter( $name ) ) {
        return call_user_func( $GLOBALS['tcv_test_start_audit'], $value, ...$args );
    }
    return has_filter( $name ) ? call_user_func( $GLOBALS['tcv_test_inspection'], $args[0] ) : $value;
}
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function current_time( $type, $gmt = false ) { return '2026-12-06 12:00:00'; }
function current_user_can( $cap ) { return true; }
function get_option( $key, $default = false ) { return $GLOBALS['tcv_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['tcv_options'][$key] = $value; return true; }
function admin_url( $path ) { return '/wp-admin/' . $path; }
function esc_html( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $s, $domain = '' ) { return esc_html( $s ); }
function wp_nonce_field( $action, $name = '_wpnonce', $referer = true ) { echo '<input name="_wpnonce" value="test">'; }
function selected( $a, $b, $echo = true ) { return (string) $a === (string) $b ? ' selected="selected"' : ''; }
function get_terms( $args ) { return array( 57423 => 'Taladros percutores', 999 => 'Otra categoría' ); }
function esc_attr__( $s, $domain = '' ) { return esc_attr( $s ); }
function wp_nonce_url( $url, $action ) { return $url; }
function add_query_arg( $key, $value, $url ) { return $url . '&' . $key . '=' . $value; }
function disabled( $a, $b, $echo = true ) { return $a === $b ? 'disabled' : ''; }
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Query {
    public static $last;
    public $posts;
    public function __construct( $args ) { self::$last = $args; $this->posts = isset( $args['p'] ) ? array( $args['p'] ) : array( 7, 3, 7 ); }
}
require dirname( __DIR__ ) . '/includes/class-tcv-schema.php';
require dirname( __DIR__ ) . '/includes/class-tcv-extractor.php';
require dirname( __DIR__ ) . '/includes/class-tcv-classifier.php';
require dirname( __DIR__ ) . '/includes/class-tcv-local-enrichment.php';
require dirname( __DIR__ ) . '/includes/class-tcv-classifier-batch.php';
require dirname( __DIR__, 2 ) . '/auditor/includes/class-export-store.php';

function tcv_local_assert( $ok, $message ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL local enrichment: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
class TCV_Local_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $unavailable = false;
    public $concepts = array();
    public $relations = array();
    public $logs = array();
    public $relation_writes = 0;
    public $proposal_writes = 0;
    public $numeric_writes = 0;
    public $apps = array();
    public $attributes = array( array( 'id'=>7, 'slug'=>'potencia', 'nombre'=>'Potencia', 'tipo'=>'numero', 'unidad_base'=>'W' ) );
    public $units = array( array( 'id'=>99,'atributo_id'=>5,'nombre'=>'Peso','unidad'=>' kg ','unidad_base'=>'kg','valor_numero'=>'1.5' ) );
    public function esc_like( $value ) { return $value; }
    public function get_col( $q ) { return array( 5 ); }
    public function get_row( $q, $format = null ) { return array( 'id'=>25, 'label'=>'Herramienta' ); }
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_results( $q, $format = null ) {
        list( $sql, $args ) = $q;
        $this->last_error = '';
        if ( false !== strpos( $sql, 'SELECT DISTINCT v.id' ) || false !== strpos( $sql, 'SELECT v.semantic_group,v.id,v.label' ) ) {
            if ( $this->unavailable ) { $this->last_error = 'unavailable'; return null; }
            return $this->concepts;
        }
        if ( false !== strpos( $sql, 'SELECT kind,term' ) ) { return array_values( $this->relations[$args[1]] ?? array() ); }
        if ( false !== strpos( $sql, 'SELECT id,label' ) ) { return $this->apps; }
        if ( false !== strpos( $sql, 'SELECT id,slug,label' ) ) {
            $group = $args[1];
            if ( 'tipo' === $group ) {
                return array( array( 'id'=>12,'slug'=>'taladro','label'=>'Taladro' ), array( 'id'=>16,'slug'=>'lijadora','label'=>'Lijadora' ) );
            }
            if ( 'aplicacion' === $group ) {
                return $this->apps;
            }
            if ( 'subtipo' === $group ) {
                return array( array( 'id'=>30,'slug'=>'taladro-percutor','label'=>'Taladro percutor' ) );
            }
            return array();
        }
        if ( false !== strpos( $sql, 'SELECT id,slug,nombre,tipo,unidad_base' ) ) { return $this->attributes; }
        if ( false !== strpos( $sql, 'SELECT id,atributo_id,slug,nombre' ) || false !== strpos( $sql, 'SELECT atributo_id,termino_id,alias' ) ) { return array(); }
        if ( false !== strpos( $sql, 'SELECT p.id,p.atributo_id' ) ) { return $this->units; }
        throw new RuntimeException( 'unexpected read' );
    }
    public function query( $q ) {
        list( $sql, $args ) = $q;
        if ( false !== strpos( $sql, '(run_id,product_id,payload)' ) ) {
            $key = $args[1] . ':' . $args[2];
            if ( isset( $this->logs[$key] ) ) return 0;
            $this->logs[$key] = $args[3];
            return 1;
        }
        if ( false !== strpos( $sql, '(vocabulary_id,kind,term,normalized,source,active)' ) ) {
            $key = $args[2] . '|' . $args[4];
            if ( isset( $this->relations[$args[1]][$key] ) ) return 0;
            $this->relations[$args[1]][$key] = array( 'kind'=>$args[2], 'term'=>$args[3], 'normalized'=>$args[4], 'source'=>$args[5] );
            ++$this->relation_writes;
            return 1;
        }
        if ( false !== strpos( $sql, 'classifier_version' ) ) { ++$this->proposal_writes; return 1; }
        throw new RuntimeException( 'unexpected write' );
    }
    public function get_var( $q ) { return 0 === strpos( $q[0], 'SHOW TABLES LIKE' ) ? null : ( $this->logs[$q[1][1] . ':' . $q[1][2]] ?? null ); }
    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        if ( array_key_exists( 'valor_numero', $data ) ) {
            foreach ( $this->units as &$unit ) {
                if ( (int) $unit['id'] !== $where['id'] || (int) $unit['atributo_id'] !== $where['atributo_id'] ) {
                    continue;
                }
                foreach ( array( 'valor_texto', 'valor_numero', 'valor_numero_max', 'termino_id', 'unidad', 'valor_original' ) as $field ) {
                    if ( $unit[$field] !== $where[$field] ) {
                        return 0;
                    }
                }
                $unit = array_merge( $unit, $data );
                ++$this->numeric_writes;
                return 1;
            }
            return 0;
        }
        $this->logs[$where['run_id'] . ':' . $where['product_id']] = $data['payload'];
        return 1;
    }
}
// Real product audit feedback: verify contextual guards and exact numeric
// normalization without changing the classifier or inventing a specification.
$drill_type = array( array( 'semantic_group' => 'tipo', 'label' => 'Taladro' ) );
$size = array( 'attribute'=>'Talla', 'value'=>'M', 'source'=>'content' );
$material = array( 'attribute'=>'Material', 'value'=>'Madera', 'source'=>'supplier' );
$zero = array( 'attribute'=>'Par', 'value'=>'0', 'source'=>'supplier' );
tcv_local_assert( 'size_unit_or_model_context' === TCV_Local_Enrichment::context_rejection( $size, 'Taladro percutor de 80 N·m', $drill_type ), 'torque unit is not clothing size' );
tcv_local_assert( 'size_unit_or_model_context' === TCV_Local_Enrichment::context_rejection( $size, 'Taladro con Systainer SYS3 M 187', $drill_type ), 'model code is not clothing size' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( $size, 'Chaqueta talla M', array() ), 'legitimate clothing size retained' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( array_merge( $size, array( 'source'=>'native_named_attribute' ) ), 'Taladro de 80 N·m', $drill_type ), 'exact named evidence is not discarded' );
tcv_local_assert( 'workpiece_not_manufacturing_material' === TCV_Local_Enrichment::context_rejection( $material, 'Taladro para aplicaciones de taladrado en madera y metal', $drill_type ), 'workpiece is not manufacturing material' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( $material, 'Banco fabricado en madera; para taladrar en madera', array() ), 'explicit manufacturing evidence retained' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( $material, 'Producto de madera', array() ), 'no blanket rejection of material' );
tcv_local_assert( 'zero_standalone_drill_torque' === TCV_Local_Enrichment::context_rejection( $zero, 'Taladro', $drill_type ), 'zero drill torque is not a useful new scalar' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( array_merge( $zero, array( 'number_max'=>'80' ) ), 'Taladro', $drill_type ), 'zero lower bound of a range is retained' );
tcv_local_assert( '' === TCV_Local_Enrichment::context_rejection( $zero, 'Instrumento', array() ), 'zero not globally invalid' );
tcv_local_assert( array( 'number'=>'5.0', 'number_max'=>null ) === TCV_Local_Enrichment::numeric_text_value( '5,0 Ah', 'Ah', 'numero' ), 'battery capacity normalized without changing magnitude' );
tcv_local_assert( array( 'number'=>'80', 'number_max'=>null ) === TCV_Local_Enrichment::numeric_text_value( '80 N·m', 'N·m', 'numero' ), 'torque unit preserved' );
tcv_local_assert( array( 'number'=>'100', 'number_max'=>'277' ) === TCV_Local_Enrichment::numeric_text_value( '100–277 V', 'V', 'rango' ), 'complete voltage range preserved' );
tcv_local_assert( array( 'number'=>'0', 'number_max'=>null ) === TCV_Local_Enrichment::numeric_text_value( '0 V', 'V', 'numero' ), 'zero not confused with absence' );
foreach ( array( '2 x 5 Ah', '5 Ah + 18 V', '5 mAh', '1,000 Ah', '5-2 Ah', '5' ) as $bad ) {
    tcv_local_assert( null === TCV_Local_Enrichment::numeric_text_value( $bad, 'Ah', 'numero' ), 'ambiguous text remains manual: ' . $bad );
}
tcv_local_assert( null === TCV_Local_Enrichment::numeric_text_value( '5 Ah', 'Ah', 'rango' ), 'mandatory range cannot become scalar' );

$wpdb = new TCV_Local_Test_DB();
$drill = array( 'id'=>12,'semantic_group'=>'tipo','label'=>'Taladro','slug'=>'taladro' );
$wpdb->concepts = array( $drill );
$dict = TCV_Local_Enrichment::dictionary( 'tipo', 'Taladro' );
$verbs = array_column( array_values( array_filter( $dict, static function ( $r ) { return 'verb' === $r['kind']; } ) ), 'term' );
tcv_local_assert( array( 'taladrar', 'perforar', 'agujerear' ) === $verbs, 'explicit drilling verbs' );
tcv_local_assert( ! TCV_Local_Enrichment::dictionary( 'tipo', 'Soporte de taladro' ), 'no substring inference for an accessory' );
tcv_local_assert( ! TCV_Local_Enrichment::dictionary( 'rol', 'Herramienta' ), 'roles do not require action verbs' );
tcv_local_assert( ! TCV_Local_Enrichment::dictionary( 'tipo', 'Objeto desconocido' ), 'unknown terms remain unresolved' );
tcv_local_assert( in_array( 'medir', array_column( TCV_Local_Enrichment::dictionary( 'tipo', 'Multímetro' ), 'term' ), true ), 'short verb is not excluded' );
tcv_local_assert( ! TCV_Local_Enrichment::missing_relations( $dict, $dict ), 'known dictionary rows are idempotent' );
tcv_local_assert( array( 'relations' ) === TCV_Local_Enrichment::actions( 'relations' ), 'selected action is isolated' );
tcv_local_assert( 4 === count( TCV_Local_Enrichment::actions( 'all' ) ) && ! TCV_Local_Enrichment::actions( 'unknown' ), 'action allowlist' );
tcv_local_assert( array( 138763 ) === TCV_Local_Enrichment::filtered_ids( array( 'search'=>'138763','rows'=>10 ) ), 'numeric filter is exact ID' );
tcv_local_assert( ! isset( WP_Query::$last['s'] ) && 138763 === WP_Query::$last['p'], 'ID is not a text search' );
tcv_local_assert( array( 3, 7 ) === TCV_Local_Enrichment::filtered_ids( array( 'search'=>'taladro','category_id'=>2,'rows'=>9999 ) ), 'snapshot sorted, deduplicated' );
tcv_local_assert( 250 === WP_Query::$last['posts_per_page'] && array( 2 ) === WP_Query::$last['tax_query'][0]['terms'], 'filtered scope and maximum retained' );
$wpdb->unavailable = true;
tcv_local_assert( null === TCV_Local_Enrichment::audit_count( 0, 138763 ), 'unavailable source is not an empty master' );
$wpdb->unavailable = false;
tcv_local_assert( 1 === TCV_Local_Enrichment::audit_count( null, 138763 ), 'canonical count without public taxonomy' );
$wpdb->apps = array( array( 'id'=>21,'slug'=>'perforacion','label'=>'Perforación' ) );
$findings = TCV_Local_Enrichment::audit_findings( array(), 138763, 'Taladro' );
tcv_local_assert( in_array( 'product_linguistic_relations_missing', array_column( $findings, 'code' ), true ), 'Auditor identifies enrichment even without an existing finding' );
tcv_local_assert( 0 === $wpdb->relation_writes && 0 === $wpdb->proposal_writes && ! $wpdb->logs, 'Auditor is read only' );
$by_code = array_column( $findings, null, 'code' );
tcv_local_assert( isset( $by_code['product_local_classification'], $by_code['product_local_attributes'], $by_code['product_local_unit_normalization'] ), 'real classifier and normalization proposals visible in Auditor' );
$labels = array_column( $by_code['product_local_classification']['local_enrichment']['proposals'], 'term' );
tcv_local_assert( in_array( 'Perforación', $labels, true ) && in_array( 'Taladro percutor', $labels, true ) && in_array( 'Herramienta', $labels, true ), 'classification candidates include application, subtype and derived role' );
$attrs = $by_code['product_local_attributes']['local_enrichment']['proposals'];
tcv_local_assert( 'Potencia' === $attrs[0]['attribute'] && 680.0 === (float) $attrs[0]['value'] && 'W' === $attrs[0]['unit'], 'actual numeric extraction from product title' );
$rel = $by_code['product_linguistic_relations_missing'];
tcv_local_assert( 'local_available' === $rel['local_enrichment']['state'] && 'relations' === $rel['local_enrichment']['action'], 'typed actionable relation finding' );
tcv_local_assert( false !== strpos( $rel['evidence'], 'Verbo: taladrar' ) && false !== strpos( $rel['evidence'], 'Sustantivo relacionado:' ), 'report explains the missing words and relation kinds' );
$rel['task_id'] = 'tc-aud-0123456789abcdef0123';
$approval_report = array( 'completed_gmt' => '2026-12-14 20:00:00', 'source_run_id' => 'fixture', 'processed' => 1, 'finding_count' => count( $findings ), 'findings_sample' => $findings );
$entries = TCV_Local_Enrichment::approval_entries( $findings );
$relation_entries = array_filter( $entries, static function ( $entry ) { return 'relations' === $entry['action']; } );
$one_key = key( $relation_entries );
$run = TCV_Local_Enrichment::approval_run( $approval_report );
$selected = TCV_Local_Enrichment::approval_selection( $approval_report, $run, array( $one_key ) );
tcv_local_assert( array( 138763 => array( 'relations' => array( $one_key => true ) ) ) === $selected, 'approval resolves the exact selected proposal, not the action group' );
tcv_local_assert( ! TCV_Local_Enrichment::approval_selection( $approval_report, str_repeat( '0', 64 ), array( $one_key ) ) &&
    ! TCV_Local_Enrichment::approval_selection( $approval_report, $run, array( str_repeat( '0', 64 ) ) ), 'unknown or stale approvals fail closed' );
tcv_local_assert( TCV_Local_Enrichment::approval_matches( 138763, $selected[138763], $findings ) &&
    ! TCV_Local_Enrichment::approval_matches( 7, $selected[138763], $findings ), 'exact approval only authorizes the displayed product' );
$changed_report = $approval_report;
$changed_report['findings_sample'] = array();
tcv_local_assert( $run !== TCV_Local_Enrichment::approval_run( $changed_report ), 'approve-all fingerprint also binds the exact visible set' );
ob_start();
TCV_Local_Enrichment::render_plan_action( $rel, $approval_report );
$html = ob_get_clean();
tcv_local_assert( false === strpos( $html, 'start_local_approved' ), 'row approval is no longer exposed' );
ob_start();
TCV_Local_Enrichment::render_plan_action( $by_code['product_local_attributes'], $approval_report );
$html = ob_get_clean();
tcv_local_assert( false === strpos( $html, 'local_approved' ) && 'manual_review' === $by_code['product_local_attributes']['local_enrichment']['state'] &&
    false === $attrs[0]['approval_eligible'], 'text extraction without exact native evidence is review only' );
ob_start();
TCV_Local_Enrichment::render_local_approval( $approval_report );
$html = ob_get_clean();
$global_run = TCV_Local_Enrichment::approval_run( $approval_report, 'all' );
tcv_local_assert( 1 === substr_count( $html, 'value="start_local_approved"' ) && false !== strpos( $html, $global_run ) &&
    false !== strpos( $html, 'name="local_confirm"' ) && false !== strpos( $html, 'value="export_local_proposals"' ) &&
    false === strpos( $html, 'name="local_approved[]"' ), 'one global approval and one exact proposal export' );
$no_proposals = $approval_report;
$no_proposals['findings_sample'] = array();
$no_proposals['finding_count'] = 0;
ob_start();
TCV_Local_Enrichment::render_local_approval( $no_proposals, null, 'all', 0, 'https://example.test/blockers' );
$empty_html = ob_get_clean();
tcv_local_assert( 1 === substr_count( $empty_html, 'value="export_local_proposals"' ) && false === strpos( $empty_html, 'value="start_local_approved"' ) && false !== strpos( $empty_html, 'https://example.test/blockers' ), 'empty completed report still offers solutions and blockers JSON but no approval' );
$global_report = $approval_report;
$global_report['findings_sample'] = array();
for ( $i = 1; $i <= 250; ++$i ) {
    $row = $rel;
    $row['entity_id'] = $i;
    $global_report['findings_sample'][] = $row;
    $manual = $by_code['product_local_attributes'];
    $manual['entity_id'] = $i;
    $global_report['findings_sample'][] = $manual;
}
$global_report['findings_sample'][] = $by_code['product_local_unit_normalization'];
$global_report['finding_count'] = count( $global_report['findings_sample'] );
$global_report['processed'] = 251;
$global_entries = TCV_Local_Enrichment::approval_window( $global_report, 'all' )['entries'];
$global_run = TCV_Local_Enrichment::approval_run( $global_report, 'all' );
$global_selected = TCV_Local_Enrichment::approval_selection( $global_report, $global_run, array(), 'all', 0, true );
tcv_local_assert( count( $global_entries ) > 200 && count( $global_selected ) === 251 && isset( $global_selected[250]['relations'], $global_selected[138763]['normalization'] ) &&
    ! isset( $global_selected[250]['attributes'] ), 'global approval includes more than 200 candidates and multiple rules but excludes uncertain attributes' );
tcv_local_assert( ! TCV_Local_Enrichment::approval_selection( $global_report, $global_run, array( key( $global_entries ) ), 'all', 0, false ) &&
    ! TCV_Local_Enrichment::approval_selection( $global_report, $global_run, array(), 'all', 200, true ), 'global approval cannot select a fragment or offset' );
$incomplete = $global_report;
array_pop( $incomplete['findings_sample'] );
tcv_local_assert( ! TCV_Local_Enrichment::approval_window( $incomplete, 'all' )['entries'] &&
    ! TCV_Local_Enrichment::approval_selection( $incomplete, $global_run, array(), 'all', 0, true ), 'incomplete sample fails closed' );
$changed_global = $global_report;
$changed_global['source_run_id'] = 'another-run';
tcv_local_assert( ! TCV_Local_Enrichment::approval_selection( $changed_global, $global_run, array(), 'all', 0, true ), 'stale report cannot authorize another run' );
$group = 'product_linguistic_relations_missing';
$group_window = TCV_Local_Enrichment::approval_window( $approval_report, $group );
$group_run = TCV_Local_Enrichment::approval_run( $approval_report, $group );
$group_selected = TCV_Local_Enrichment::approval_selection( $approval_report, $group_run, array(), $group, 0, true );
tcv_local_assert( array('relations') === array_keys($group_selected[138763]) && count($group_window['entries']) === count($group_selected[138763]['relations']), 'approve-all only approves the selected actual rule group' );
tcv_local_assert( ! TCV_Local_Enrichment::approval_selection($approval_report,$group_run,array(), 'product_local_unit_normalization',0,true), 'group and exact window are bound to approval fingerprint' );
tcv_local_assert( ! TCV_Local_Enrichment::approval_selection($approval_report,$group_run,array(),$group,200,true), 'page cannot be changed after approval' );
tcv_local_assert( TCV_Local_Enrichment::proposal_key(1,'attributes',array('value'=>1.0)) === TCV_Local_Enrichment::proposal_key(1,'attributes',array('value'=>1)), 'integral values remain identical across persisted JSON round trip' );
$wpdb_saved = clone $wpdb;
$GLOBALS['tcv_test_inspection'] = static function ( $id ) {
    return array( 'provider'=>'auditor','quality'=>array('score'=>92),'findings'=>TCV_Local_Enrichment::audit_findings(array(),$id,'Taladro') );
};
$job = array( 'id'=>'approved-exact', 'workflow'=>'audit_improve', 'local_actions'=>array('relations','classification','attributes','normalization'), 'mode'=>'safe', 'approved_local'=>$selected );
$one_result = TCV_Local_Enrichment::process(138763,$job);
tcv_local_assert( 1 === $one_result['applied'] && 1 === $wpdb->relation_writes && 0 === $wpdb->proposal_writes && array('relations') === $one_result['actions'], 'only the one explicitly approved relation is applied and verified' );
$job['id'] = 'approved-stale';
$stale_result = TCV_Local_Enrichment::process(138763,$job);
tcv_local_assert( 0 === $stale_result['applied'] && 1 === $wpdb->relation_writes && 'approved_proposal_changed_or_unavailable' === $stale_result['audit']['block_reason'], 'stale approval never applies another newly calculated candidate' );
$wpdb = clone $wpdb_saved;
$numeric_row = array( 'id'=>100,'atributo_id'=>10,'nombre'=>'Capacidad de batería','slug'=>'capacidad_bateria','tipo'=>'numero','multiple'=>'1',
    'unidad'=>null,'unidad_base'=>'Ah','valor_numero'=>null,'valor_numero_max'=>null,'valor_texto'=>'5,0 Ah','valor_original'=>'5,0 Ah','termino_id'=>null,'term_label'=>null );
$wpdb->units = array( $numeric_row );
$numeric_findings = TCV_Local_Enrichment::audit_findings( array(), 138763, 'Taladro' );
$numeric_groups = array_column( $numeric_findings, null, 'code' );
$number_proposals = $numeric_groups['product_local_numeric_normalization']['local_enrichment']['proposals'] ?? array();
tcv_local_assert( 1 === count( $number_proposals ) && true === $number_proposals[0]['approval_eligible'] &&
    '5.0' === $number_proposals[0]['proposed_number'] && 0 === $wpdb->numeric_writes, 'real audit exposes exact numeric repair without writing' );
$number_keys = TCV_Local_Enrichment::approval_entries( $numeric_findings );
$number_keys = array_filter( $number_keys, static function ( $entry ) { return 'normalization' === $entry['action']; } );
$number_key = key( $number_keys );
$number_job = array( 'id'=>'numeric-approval', 'workflow'=>'audit_improve', 'local_actions'=>array('normalization'), 'mode'=>'safe',
    'approved_local'=>array(138763=>array('normalization'=>array($number_key=>true))) );
$number_job_legacy = array( 'id'=>'numeric-legacy', 'local_actions'=>array('normalization'), 'mode'=>'safe' );
TCV_Local_Enrichment::process(138763,$number_job_legacy);
tcv_local_assert( 0 === $wpdb->numeric_writes, 'legacy broad safe run does not write new numeric repair' );
$number_result = TCV_Local_Enrichment::process(138763,$number_job);
tcv_local_assert( ! is_wp_error( $number_result ) && 1 === $number_result['applied'] && 1 === $wpdb->numeric_writes &&
    '5.0' === $wpdb->units[0]['valor_numero'] && null === $wpdb->units[0]['valor_texto'] &&
    'Ah' === $wpdb->units[0]['unidad'] && '5,0 Ah' === $wpdb->units[0]['valor_original'], 'approved numeric repair preserves original evidence and writes exact magnitude' );
$number_job['id'] = 'numeric-stale';
$number_result = TCV_Local_Enrichment::process(138763,$number_job);
tcv_local_assert( 0 === $number_result['applied'] && 1 === $wpdb->numeric_writes, 'numeric repair cannot be replayed against changed state' );
$wpdb->units = array( $numeric_row, array_merge( $numeric_row, array( 'id'=>101,'valor_texto'=>null,'valor_numero'=>'5.000000','unidad'=>'Ah' ) ) );
$duplicate = array_column( TCV_Local_Enrichment::audit_findings( array(), 138763, 'Taladro' ), null, 'code' );
tcv_local_assert( ! isset( $duplicate['product_local_numeric_normalization'] ) && isset( $duplicate['product_local_unit_review'] ), 'duplicate normalized value remains review-only' );
$wpdb = $wpdb_saved;
unset( $GLOBALS['tcv_test_inspection'] );
$preview = TCV_Classifier::analyze_product( 138763, array( 'labels', 'attributes' ), true, false );
tcv_local_assert( ! is_wp_error( $preview ) && 0 === $wpdb->proposal_writes, 'classifier preview has no persistence' );
$prepared = TCV_Classifier::analyze_product( 138763, array( 'labels', 'attributes' ), true, true );
tcv_local_assert( ! is_wp_error( $prepared ) && $wpdb->proposal_writes === count( $prepared['labels'] ) + count( $prepared['attributes'] ), 'explicit action persists proposals' );
$wpdb->apps = array( array( 'id'=>21,'label'=>'Perforación' ) );
$ctx = TCV_Extractor::context( array( 'title'=>'Taladro percutor MAKITA 680 W' ) );
$app = TCV_Local_Enrichment::application_proposal( 138763, $ctx );
tcv_local_assert( 21 === $app['vocabulary_id'] && 'aplicacion' === $app['group'], 'known type can suggest a canonical application' );
$wpdb->apps[] = array( 'id'=>22,'label'=>'Taladrado' );
tcv_local_assert( null === TCV_Local_Enrichment::application_proposal( 138763, $ctx ), 'ambiguous canonical applications are not guessed' );
$review = array( 'id'=>'review','local_actions'=>array('relations'),'mode'=>'review' );
$result = TCV_Local_Enrichment::process( 138763, $review );
tcv_local_assert( ! is_wp_error( $result ) && count( $dict ) === $result['proposed'] && 0 === $result['applied'], 'review produces proposals but no writes to the master' );
tcv_local_assert( isset( $wpdb->logs['review:138763'] ) && ! $wpdb->relation_writes, 'preview has durable per-product evidence' );
$safe = array( 'id'=>'safe','local_actions'=>array('relations'),'mode'=>'safe' );
$result = TCV_Local_Enrichment::process( 138763, $safe );
tcv_local_assert( count( $dict ) === $result['applied'] && count( $dict ) === $wpdb->relation_writes, 'opt-in applies explicit dictionary relations' );
$writes_after_first = $wpdb->relation_writes;
tcv_local_assert( $result === TCV_Local_Enrichment::process( 138763, $safe ) && $writes_after_first === $wpdb->relation_writes, 'replayed product returns the existing log without repeating writes' );
$safe['id'] = 'another-run';
$result = TCV_Local_Enrichment::process( 138763, $safe );
tcv_local_assert( 0 === $result['applied'] && 0 === $result['proposed'], 'second run does not duplicate canonical relationships' );
$safe['id'] = 'excluded';
$result = TCV_Local_Enrichment::process( 9, $safe );
tcv_local_assert( 'excluded' === $result['status'] && 0 === $result['applied'], 'unpublished product is excluded and logged' );
$wpdb->concepts = array( array( 'id'=>13,'semantic_group'=>'tipo','label'=>'Concepto desconocido','slug'=>'desconocido' ) );
$safe['id'] = 'unknown';
$result = TCV_Local_Enrichment::process( 7, $safe );
tcv_local_assert( 'unresolved_local' === $result['results']['relations'][0]['status'] && 0 === $result['applied'], 'unknown relation is logged for review rather than fabricated' );
$unknown = array( 'entity_type'=>'product', 'entity_id'=>7, 'local_enrichment'=>array( 'provider'=>'vocabulary','state'=>'needs_evidence','action'=>'' ) );
ob_start();
TCV_Local_Enrichment::render_plan_action( $unknown, array() );
$html = ob_get_clean();
tcv_local_assert( false === strpos( $html, '<button' ) && false !== strpos( $html, 'no se ha consultado IA' ), 'unknown evidence has no automatic action or AI call' );
TCV_Local_Enrichment::save_job( array( 'id'=>'first','local_actions'=>array('relations') ) );
TCV_Local_Enrichment::save_job( array( 'id'=>'second','local_actions'=>array('attributes') ) );
tcv_local_assert( isset( $GLOBALS['tcv_options'][TCV_Local_Enrichment::HISTORY]['first'], $GLOBALS['tcv_options'][TCV_Local_Enrichment::HISTORY]['second'] ), 'successive actions retain accessible log history' );
$full_scope = TCV_Local_Enrichment::scope_filters( 'full', '138763', 57423, 10 );
tcv_local_assert( array( 'mode'=>'full','search'=>'','category_id'=>0,'rows'=>0 ) === $full_scope, 'full scope ignores previous product and category filter' );
$selection = TCV_Local_Enrichment::scope_filters( 'filtered', '138763', 57423, 10 );
tcv_local_assert( array( 'mode'=>'filtered','search'=>'138763','category_id'=>57423,'rows'=>10 ) === $selection, 'filtered scope retains explicit selection' );
tcv_local_assert( 250 === TCV_Local_Enrichment::scope_filters( 'filtered', '', 0, 9999 )['rows'], 'filtered sample limit' );
ob_start();
TCV_Local_Enrichment::render_dashboard( array(), array(), false, 3 );
$html = ob_get_clean();
tcv_local_assert( false !== strpos( $html, 'Mejorar productos' ) && false !== strpos( $html, 'name="local_scope"' ) && false !== strpos( $html, 'value="full"' ) && false !== strpos( $html, 'name="return_to" value="auditor_dashboard"' ), 'dashboard launcher works without previous report' );
tcv_local_assert( false !== strpos( $html, 'name="apply_safe" value="1" checked="checked">' ) && false !== strpos( $html, 'name="local_action"' ) && false !== strpos( $html, 'name="cpu_level"' ), 'explicit application opt-in, action and speed selectors' );
ob_start();
TCV_Local_Enrichment::render_dashboard( array( 'filters'=>$selection ), array(), true, 3 );
$html = ob_get_clean();
tcv_local_assert( false !== strpos( $html, 'name="local_search" type="text" value="138763"' ) && false !== strpos( $html, 'value="57423" selected="selected"' ), 'previous selection is editable' );
tcv_local_assert( false === strpos( $html, 'name="operation" value="start_local" disabled' ), 'active read-only audit does not block the integrated writer' );
tcv_local_assert( ! method_exists( 'TCV_Local_Enrichment', 'render_auditor' ), 'obsolete plan-wide launcher removed, not hidden' );
ob_start();
TCV_Local_Enrichment::render();
$html = ob_get_clean();
tcv_local_assert( false !== strpos( $html, 'name="return_to" value="vocabulary"' ) && false !== strpos( $html, 'name="operation" value="start_local"' ), 'standalone Vocabulary launcher remains available' );
// Optional combined service: the same product is inspected before and after
// the real canonical relation writer. No separate catalogue selection.
$wpdb->concepts = array( $drill );
unset( $wpdb->relations[12] );
$GLOBALS['tcv_test_inspection'] = static function ( $id ) use ( $wpdb ) {
    $missing = TCV_Local_Enrichment::missing_relations( array_values( $wpdb->relations[12] ?? array() ), TCV_Local_Enrichment::dictionary( 'tipo', 'Taladro' ) );
    return array( 'provider'=>'auditor', 'quality'=>array('score'=>92), 'findings'=>$missing ? array( array('code'=>'product_linguistic_relations_missing','severity'=>'low','entity_id'=>$id) ) : array() );
};
$combined = array( 'id'=>'combined', 'local_actions'=>array('relations'), 'mode'=>'safe', 'workflow'=>'audit_improve' );
$result = TCV_Local_Enrichment::process( 138763, $combined );
tcv_local_assert( count( $dict ) === $result['applied'] && 'checked' === $result['audit']['verification'] &&
    1 === $result['audit']['findings_before'] && 0 === $result['audit']['findings_after'] &&
    138763 === $result['audit']['before']['findings'][0]['entity_id'], 'combined audit applies and verifies on the same ID' );
$writes_after_combined = $wpdb->relation_writes;
tcv_local_assert( $result === TCV_Local_Enrichment::process( 138763, $combined ) && $writes_after_combined === $wpdb->relation_writes, 'combined retry preserves initial and final evidence without repeating writes' );
$combined['id'] = 'combined-unchanged';
$result = TCV_Local_Enrichment::process( 138763, $combined );
tcv_local_assert( 0 === $result['applied'] && 'not_modified' === $result['audit']['verification'] && null === $result['audit']['after'], 'unchanged product avoids redundant second audit' );
unset( $wpdb->relations[12] );
$writes = $wpdb->relation_writes;
$GLOBALS['tcv_test_inspection'] = static function ( $id ) {
    return array( 'provider'=>'auditor','quality'=>array('score'=>40),'findings'=>array(array('severity'=>'high','code'=>'product_title_excerpt_drift','entity_id'=>$id)) );
};
$combined['id'] = 'combined-blocked';
$result = TCV_Local_Enrichment::process( 138763, $combined );
tcv_local_assert( 0 === $result['applied'] && $writes === $wpdb->relation_writes && 'serious_audit_finding' === $result['audit']['block_reason'], 'serious identity finding blocks every write' );
ob_start();
TCV_Local_Enrichment::render_dashboard( array(), array(), false, 3 );
$html = ob_get_clean();
tcv_local_assert( false !== strpos( $html, 'Auditar y mejorar productos' ) && false !== strpos( $html, 'name="local_workflow" value="audit_improve"' ), 'same launcher selects combined mode when Auditor offers the service' );
unset( $GLOBALS['tcv_test_inspection'] );
$combined['id'] = 'combined-provider-missing';
$result = TCV_Local_Enrichment::process( 138763, $combined );
tcv_local_assert( 0 === $result['applied'] && 'auditor_inspection_unavailable' === $result['audit']['block_reason'] && $writes === $wpdb->relation_writes, 'missing Auditor never silently writes' );
// Separate decisions, not merely rows with a positive aggregate counter.
$mixed = array(
    'product_id'=>138763, 'title'=>'Taladro', 'status'=>'pending', 'mode'=>'safe',
    'actions'=>array('classification','attributes','relations','normalization'), 'applied'=>2, 'pending'=>4,
    'before'=>array($drill), 'after'=>array($drill), 'missing_groups'=>array('aplicacion','subtipo'),
    'results'=>array(
        'classifier'=>array(
            'labels'=>array(array('label'=>'Herramienta','execution_status'=>'applied','execution_reason'=>'active_type_role_mapping')),
            'attributes'=>array(array('attribute'=>'Material','value'=>'Goma','execution_status'=>'needs_evidence','execution_reason'=>'no_exact_native_field')),
            'conflicts'=>array(),
        ),
        'relations'=>array(
            array('concept'=>$drill,'status'=>'proposals','proposals'=>array(array('kind'=>'verb','term'=>'taladrar','status'=>'applied'))),
            array('concept'=>array('id'=>30,'label'=>'Desconocido'),'status'=>'unresolved_local','proposals'=>array()),
        ),
        'normalization'=>array('status'=>'proposals','proposals'=>array(array('nombre'=>'Peso','status'=>'manual_verification'))),
    ),
    'audit'=>array(
        'verification'=>'checked',
        'before'=>array('findings'=>array(array('code'=>'resolved_finding'))),
        'after'=>array('findings'=>array(array('code'=>'remaining_finding'))),
    ),
);
$applied_view = TCV_Local_Enrichment::export_record( $mixed, 'applied' );
$pending_view = TCV_Local_Enrichment::export_record( $mixed, 'pending' );
tcv_local_assert( 138763 === $applied_view['product_id'] && 138763 === $pending_view['product_id'], 'mixed product appears in both reports' );
tcv_local_assert( 2 === $applied_view['applied_count'] && array('applied','applied') === array_column($applied_view['applied_actions'],'status'), 'applied report contains only confirmed writes' );
tcv_local_assert( 3 === $pending_view['not_applied_count'] && ! in_array('applied',array_column($pending_view['not_applied_actions'],'status'),true), 'pending report excludes confirmed decisions' );
tcv_local_assert( array('no_exact_native_field','unresolved_local','manual_verification') === array_column($pending_view['not_applied_actions'],'reason'), 'pending retains exact evidence and reason' );
tcv_local_assert( 'concept' === $applied_view['applied_actions'][1]['scope'] && 12 === $applied_view['applied_actions'][1]['concept']['id'], 'canonical concept identity preserved for auditing' );
tcv_local_assert( array('aplicacion') === $pending_view['missing_required_groups'] && array('remaining_finding') === array_column($pending_view['audit_findings'],'code') && ! $pending_view['audit_findings_historical'], 'pending report retains current findings and required gaps only' );
$unchanged = array('product_id'=>7,'status'=>'processed','applied'=>0,'pending'=>0,'audit'=>array('verification'=>'not_modified','before'=>array('findings'=>array())));
tcv_local_assert( null === TCV_Local_Enrichment::export_record($unchanged,'applied') && null === TCV_Local_Enrichment::export_record($unchanged,'pending'), 'clean unchanged products excluded from both views' );
$blocked = array('product_id'=>7,'status'=>'pending','pending'=>1,'audit'=>array('block_reason'=>'serious_audit_finding','verification'=>'not_modified','before'=>array('findings'=>array(array('code'=>'product_title_excerpt_drift')))));
tcv_local_assert( null === TCV_Local_Enrichment::export_record($blocked,'applied') && 'serious_audit_finding' === TCV_Local_Enrichment::export_record($blocked,'pending')['execution_issues'][0]['reason'], 'blocked product retains the reason without inventing proposals' );
$interrupted = array('product_id'=>7,'status'=>'interrupted_review');
tcv_local_assert( 'write_outcome_unknown' === TCV_Local_Enrichment::export_record($interrupted,'pending')['execution_issues'][0]['reason'], 'interrupted write is not falsely classified as confirmed not applied' );
tcv_local_assert( $mixed === TCV_Local_Enrichment::export_record($mixed,'full'), 'legacy full JSON remains lossless' );
TCV_Local_Enrichment::save_job( array('id'=>'two-views','workflow'=>'audit_improve','local_actions'=>array('relations'),'status'=>'completed') );
ob_start();
TCV_Local_Enrichment::render_dashboard(array(),array(),false,3);
$html = ob_get_clean();
tcv_local_assert( false !== strpos($html,'JSON de mejoras aplicadas') && false !== strpos($html,'JSON de mejoras pendientes') && false !== strpos($html,'view=applied') && false !== strpos($html,'view=pending') && false !== strpos($html,'run=two-views'), 'both links are pinned to the same run' );
$GLOBALS['tcv_test_inspection'] = static function ( $id ) { return array(); };
$GLOBALS['tcv_test_start_audit'] = static function ( $fallback, $filters, $level ) {
    $GLOBALS['tcv_test_dispatched'] = array( $filters, $level );
    return true;
};
$writes_before = $wpdb->relation_writes;
$job_before = TCV_Classifier_Batch::status();
$selection = TCV_Local_Enrichment::scope_filters( 'filtered', 'taladro', 57423, 37 );
tcv_local_assert( TCV_Classifier_Batch::start_audit_only( $selection, 4 ) && array($selection,4) === $GLOBALS['tcv_test_dispatched'], 'Read-only button passes the exact selection and speed to Auditor' );
tcv_local_assert( $job_before === TCV_Classifier_Batch::status() && $writes_before === $wpdb->relation_writes, 'Read-only dispatch never starts the Vocabulary worker or writes relations' );
ob_start();
TCV_Local_Enrichment::render_dashboard( array('filters'=>$selection), array(), false, 4 );
$html = ob_get_clean();
tcv_local_assert( 1 === substr_count($html,'name="local_scope"') && 1 === substr_count($html,'name="local_category"') && 1 === substr_count($html,'name="cpu_level"') && false !== strpos($html,'value="start_audit"') && false !== strpos($html,'Solo auditar') && false !== strpos($html,'Auditar y mejorar productos'), 'Both actions share exactly one scope, category and speed selector' );
// A paused legacy writer cannot disable the independent read-only button.
$GLOBALS['tcv_options'][TCV_Classifier_Batch::OPTION] = array( 'id'=>'old-classifier','status'=>'paused','processed'=>10,'total'=>50 );
ob_start();
TCV_Local_Enrichment::render_dashboard(array(),array(),false,3);
$html = ob_get_clean();
tcv_local_assert( false === strpos($html,'name="operation" value="start_audit" disabled') && false !== strpos($html,'name="operation" value="start_local" disabled'), 'only the competing writer is disabled' );
tcv_local_assert( false !== strpos($html,'name="operation" value="cancel"') && false === strpos($html,'name="operation" value="resume"'), 'incompatible old job can be cancelled but not replayed' );
tcv_local_assert( TCV_Classifier_Batch::start_audit_only( $selection, 4 ), 'native read-only dispatch works with a paused writer' );
unset($GLOBALS['tcv_options'][TCV_Classifier_Batch::OPTION]);
$preview = array('product_id'=>138763,'labels'=>array(array('label'=>'Taladro')),'attributes'=>array(array('attribute'=>'Potencia')),'conflicts'=>array(array('group'=>'tipo')));
$selected_preview = TCV_Local_Enrichment::select_initial_analysis(138763,array('attributes'),$preview);
tcv_local_assert( array() === $selected_preview['labels'] && array() === $selected_preview['conflicts'] && $preview['attributes'] === $selected_preview['attributes'], 'same product preview is reused and only selected actions are kept' );
$before_writes = $wpdb->proposal_writes;
$GLOBALS['tcv_test_inspection'] = static function ( $id ) {
    return array( 'provider'=>'auditor','quality'=>array('score'=>92),'findings'=>TCV_Local_Enrichment::audit_findings(array(),$id,'Taladro') );
};
$review = TCV_Local_Enrichment::process(138763,array('id'=>'pro-review','workflow'=>'audit_improve','local_actions'=>array('classification','attributes'),'mode'=>'review'));
tcv_local_assert( is_array($review) && 0 === $review['applied'] && $before_writes === $wpdb->proposal_writes, 'combined review records decisions without populating the approval queue' );
unset( $GLOBALS['tcv_test_start_audit'], $GLOBALS['tcv_test_inspection'] );
tcv_local_assert( ! TCV_Classifier_Batch::start_audit_only( $selection, 4 ), 'No fallback from unavailable read-only provider to enrichment' );
echo "Vocabulary local enrichment: PASS\n";
