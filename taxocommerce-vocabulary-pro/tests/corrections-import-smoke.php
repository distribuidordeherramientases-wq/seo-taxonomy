<?php
/**
 * Behavioral fixture for the manual correction model, preview and guarded writes.
 * Run independently: php taxocommerce-vocabulary-pro/tests/corrections-import-smoke.php
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
    private $message;
    public function __construct( $code, $message = '' ) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s, $domain = '' ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function home_url( $p ) { return 'https://fixture.invalid' . $p; }
function current_user_can( ...$args ) { return ! empty( $GLOBALS['allowed'] ); }
function wp_strip_all_tags( $s ) { return strip_tags( $s ); }
function sanitize_text_field( $s ) { return trim( strip_tags( $s ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( $s ) ); }
function wp_kses_post( $s ) { return preg_replace( '~<script.*?</script>~is', '', $s ); }
function current_time( ...$args ) { return '2026-12-14 13:00:00'; }
function wp_slash( $v ) { return $v; }
function clean_post_cache( $id ) {}
function clean_object_term_cache( $id, $type ) {}
function wc_delete_product_transients( $id ) {}
function get_post( $id ) { return isset( $GLOBALS['state']['posts'][ $id ] ) ? (object) $GLOBALS['state']['posts'][ $id ] : null; }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['state']['meta'][ $id ][ $key ] ?? ''; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['state']['meta'][ $id ][ $key ] ); return true; }
function get_term( $id, $taxonomy ) {
    return isset( $GLOBALS['term_master'][ $taxonomy ][ $id ] ) ? (object) array( 'term_id' => $id, 'name' => $GLOBALS['term_master'][ $taxonomy ][ $id ], 'parent' => 0 ) : null;
}
function get_terms( $args ) {
    $out = array();
    foreach ( array_keys( $GLOBALS['term_master'][ $args['taxonomy'] ] ) as $id ) { $out[] = get_term( $id, $args['taxonomy'] ); }
    return $out;
}
function wp_get_post_terms( $id, $taxonomy, $args ) {
    return array_map( static function ( $term ) use ( $taxonomy ) { return get_term( $term, $taxonomy ); }, $GLOBALS['state']['tax'][ $id ][ $taxonomy ] );
}
function wp_set_object_terms( $id, $terms, $taxonomy, $append ) {
    $GLOBALS['state']['tax'][ $id ][ $taxonomy ] = $terms;
    return $terms;
}
function wp_update_post( $data, $return_error ) {
    if ( ! empty( $GLOBALS['fail_post'] ) ) { return new WP_Error( 'fixture_failure' ); }
    $id = $data['ID'];
    unset( $data['ID'] );
    $GLOBALS['state']['posts'][ $id ] = array_merge( $GLOBALS['state']['posts'][ $id ], $data, array( 'post_modified_gmt' => '2026-12-14 13:00:00' ) );
    return $id;
}
class TCV_Schema {
    public static function tables() {
        return array( 'attributes' => 'attributes', 'terms' => 'terms', 'vocabulary' => 'vocabulary', 'product_att' => 'product_att', 'objects' => 'objects', 'proposals' => 'proposals', 'enrichment_log' => 'log' );
    }
}
class TCV_Classifier { const GROUPS = array( 'tipo', 'rol', 'aplicacion', 'plataforma', 'subtipo' ); }
class TCV_Pro_AI_Review {
    const LATEST_SCORE = 'score';
    public static function job() { return array( 'ids' => array( 101, 102 ) ); }
    public static function prepare( $id ) { ++$GLOBALS['ai_prepare_calls']; return array( 'product_id' => $id ); }
    public static function request_digest( $data ) { return hash( 'sha256', json_encode( $data ) ); }
}
class FixtureDB {
    public $posts = 'posts';
    public $postmeta = 'meta';
    public $term_relationships = 'tax';
    public $last_error = '';
    public $insert_id = 0;
    private $backup;
    public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
    private function matches( $row, $where ) {
        foreach ( $where as $key => $value ) { if ( (string) ( $row[ $key ] ?? '' ) !== (string) $value ) { return false; } }
        return true;
    }
    public function get_results( $query, $format = null ) {
        list( $sql, $a ) = $query;
        if ( false !== strpos( $sql, 'FOR UPDATE' ) ) { return array(); }
        if ( 0 === strpos( $sql, 'SELECT id,atributo_id,termino_id' ) ) {
            $out = array();
            foreach ( $GLOBALS['state']['product_att'] as $row ) {
                if ( $row['product_id'] === $a[1] ) { unset( $row['product_id'] ); $out[] = $row; }
            }
            return $out;
        }
        if ( 0 === strpos( $sql, 'SELECT o.vocabulary_id' ) ) {
            $out = array();
            foreach ( $GLOBALS['state']['objects'] as $row ) {
                if ( $row['object_type'] === 'product' && $row['object_id'] === $a[2] && $row['status'] === 1 ) {
                    $m = $GLOBALS['masters']['vocabulary'][ $row['vocabulary_id'] ];
                    $out[] = array( 'vocabulary_id' => $row['vocabulary_id'], 'semantic_group' => $m['semantic_group'], 'label' => $m['label'], 'active' => 1, 'source' => $row['source'], 'confidence' => $row['confidence'] );
                }
            }
            usort( $out, static function ( $a, $b ) { return $a['vocabulary_id'] <=> $b['vocabulary_id']; } );
            return $out;
        }
        if ( 0 === strpos( $sql, 'SELECT id,semantic_group,vocabulary_id,state' ) ) {
            $out = array();
            foreach ( $GLOBALS['state']['proposals'] as $row ) {
                if ( $row['product_id'] === $a[1] && $row['active'] === 1 ) {
                    unset( $row['product_id'], $row['active'] );
                    $out[] = $row;
                }
            }
            return $out;
        }
        if ( 0 === strpos( $sql, 'SELECT id,nombre,slug' ) ) { return array_values( $GLOBALS['masters']['attributes'] ); }
        if ( 0 === strpos( $sql, 'SELECT t.id,t.atributo_id' ) ) { return array_values( $GLOBALS['masters']['terms'] ); }
        if ( 0 === strpos( $sql, 'SELECT id,semantic_group,label' ) ) { return array_values( $GLOBALS['masters']['vocabulary'] ); }
        throw new RuntimeException( 'Unexpected SELECT: ' . $sql );
    }
    public function get_row( $query, $format ) {
        list( $sql, $a ) = $query;
        $row = $GLOBALS['masters'][ $a[0] ][ $a[1] ] ?? null;
        if ( $row && 'attributes' === $a[0] ) { unset( $row['slug'] ); }
        return $row;
    }
    public function get_var( $query ) {
        list( $sql, $a ) = $query;
        $row = $GLOBALS['masters']['terms'][ $a[1] ] ?? null;
        return $row && $row['atributo_id'] === $a[2] ? $row['id'] : null;
    }
    public function update( $table, $data, $where ) {
        $count = 0;
        foreach ( $GLOBALS['state'][ $table ] as &$row ) {
            if ( $this->matches( $row, $where ) ) { $row = array_merge( $row, $data ); ++$count; }
        }
        unset( $row );
        return $count;
    }
    public function insert( $table, $data ) {
        if ( 'product_att' === $table ) { $data['id'] = $this->insert_id = 999; $data['orden'] = 0; }
        $GLOBALS['state'][ $table ][] = $data;
        return 1;
    }
    public function delete( $table, $where ) {
        $count = 0;
        foreach ( $GLOBALS['state'][ $table ] as $key => $row ) {
            if ( $this->matches( $row, $where ) ) { unset( $GLOBALS['state'][ $table ][ $key ] ); ++$count; }
        }
        return $count;
    }
    public function query( $query ) {
        if ( 'START TRANSACTION' === $query ) { $this->backup = $GLOBALS['state']; return 1; }
        if ( 'ROLLBACK' === $query ) { $GLOBALS['state'] = $this->backup; return 1; }
        if ( 'COMMIT' === $query ) { $this->backup = null; return 1; }
        if ( is_array( $query ) && 0 === strpos( $query[0], 'INSERT INTO' ) ) {
            $row = array( 'object_type' => 'product', 'object_id' => $query[1][1], 'vocabulary_id' => $query[1][2], 'source' => 'ai_reviewed', 'confidence' => 1, 'status' => 1 );
            foreach ( $GLOBALS['state']['objects'] as &$old ) {
                if ( $this->matches( $old, array_intersect_key( $row, array_flip( array( 'object_type', 'object_id', 'vocabulary_id' ) ) ) ) ) { $old = $row; unset( $old ); return 1; }
            }
            unset( $old );
            $GLOBALS['state']['objects'][] = $row;
            return 1;
        }
        throw new RuntimeException( 'Unexpected query' );
    }
}
$GLOBALS['wpdb'] = new FixtureDB();
$GLOBALS['allowed'] = true;
$GLOBALS['term_master'] = array( 'product_cat' => array( 1 => 'General', 2 => 'Lighting' ), 'product_tag' => array( 3 => 'LED', 4 => 'Old' ) );
$GLOBALS['masters'] = array(
    'attributes' => array(
        60 => array( 'id' => 60, 'nombre' => 'Voltage', 'slug' => 'voltage', 'tipo' => 'numero', 'unidad_base' => 'V', 'multiple' => 0 ),
        61 => array( 'id' => 61, 'nombre' => 'Color temperature', 'slug' => 'color-temperature', 'tipo' => 'numero', 'unidad_base' => 'K', 'multiple' => 0 ),
        62 => array( 'id' => 62, 'nombre' => 'Material', 'slug' => 'material', 'tipo' => 'termino', 'unidad_base' => null, 'multiple' => 0 ),
    ),
    'terms' => array( 7 => array( 'id' => 7, 'atributo_id' => 62, 'nombre' => 'Steel' ) ),
    'vocabulary' => array(
        268 => array( 'id' => 268, 'semantic_group' => 'tipo', 'label' => 'Cutting discs' ),
        300 => array( 'id' => 300, 'semantic_group' => 'tipo', 'label' => 'LED fixtures' ),
        301 => array( 'id' => 301, 'semantic_group' => 'aplicacion', 'label' => 'Lighting' ),
    ),
);
$base_post = array( 'post_type' => 'product', 'post_status' => 'publish', 'post_modified_gmt' => '2026-12-13 12:00:00', 'post_name' => 'led', 'post_title' => 'LED 100-277V 5000K steel', 'post_excerpt' => '', 'post_content' => '<p>Storage and furniture.</p>' );
$GLOBALS['state'] = array(
    'posts' => array( 101 => array_merge( $base_post, array( 'ID' => 101 ) ), 102 => array_merge( $base_post, array( 'ID' => 102 ) ) ),
    'meta' => array( 101 => array( '_sku' => 'LED-A', '_price' => '99', '_stock' => '3', 'score' => 42 ), 102 => array( '_sku' => 'LED-B', '_price' => '88', 'score' => 90 ) ),
    'tax' => array( 101 => array( 'product_cat' => array( 1 ), 'product_tag' => array( 4 ) ), 102 => array( 'product_cat' => array( 2 ), 'product_tag' => array() ) ),
    'product_att' => array(
        array( 'id' => 11, 'product_id' => 101, 'atributo_id' => 60, 'termino_id' => null, 'valor_texto' => null, 'valor_numero' => '277.000000', 'valor_numero_max' => null, 'unidad' => 'V', 'valor_original' => '277V', 'orden' => 3 ),
        array( 'id' => 12, 'product_id' => 101, 'atributo_id' => 62, 'termino_id' => 7, 'valor_texto' => null, 'valor_numero' => null, 'valor_numero_max' => null, 'unidad' => null, 'valor_original' => 'steel', 'orden' => 4 ),
        array( 'id' => 13, 'product_id' => 102, 'atributo_id' => 60, 'termino_id' => null, 'valor_texto' => null, 'valor_numero' => '277.000000', 'valor_numero_max' => null, 'unidad' => 'V', 'valor_original' => '277V', 'orden' => 5 ),
    ),
    'objects' => array( array( 'object_type' => 'product', 'object_id' => 101, 'vocabulary_id' => 268, 'source' => 'classifier_auto', 'confidence' => 1, 'status' => 1 ), array( 'object_type' => 'product', 'object_id' => 102, 'vocabulary_id' => 300, 'source' => 'manual', 'confidence' => 1, 'status' => 1 ) ),
    'proposals' => array(
        array( 'id' => 71, 'product_id' => 101, 'semantic_group' => 'tipo', 'vocabulary_id' => 268, 'state' => 'applied', 'label' => 'Cutting discs', 'active' => 1, 'updated_at' => '2026-12-13' ),
        array( 'id' => 72, 'product_id' => 101, 'semantic_group' => 'attribute:60', 'vocabulary_id' => 0, 'state' => 'applied', 'label' => '277V', 'active' => 1, 'updated_at' => '2026-12-13' ),
    ),
    'log' => array(),
);
require dirname( __DIR__ ) . '/includes/class-tcv-pro-corrections.php';
function check( $ok, $label ) { if ( ! $ok ) { fwrite( STDERR, 'FAIL ' . $label . PHP_EOL ); exit( 1 ); } echo 'PASS ' . $label . PHP_EOL; }
function op( $target, $action, $id, $value, $evidence ) { return array( 'target' => $target, 'action' => $action, 'id' => $id, 'value' => $value, 'evidence' => $evidence, 'reason' => 'Fixture correction' ); }
function numeric_value( $number, $max, $unit ) { return array( 'term_id' => null, 'text' => null, 'number' => $number, 'number_max' => $max, 'unit' => $unit ); }
class Fixture_Auditor_Runner {
    public static $report = array();
    public static function report( $scope ) { return self::$report; }
}
class_alias( 'Fixture_Auditor_Runner', 'TaxoCommerce\Auditor\Runner' );
Fixture_Auditor_Runner::$report = array( 'source_run_id' => 'products-local.jsonl', 'source_workflow' => 'read_only', 'completed_gmt' => '2026-12-14 13:00:00', 'filters' => array( 'category_id' => 2 ), 'processed' => 2, 'review_ids' => array( 102 ) );
$GLOBALS['ai_prepare_calls'] = 0;
$initial = serialize( $GLOBALS['state'] );
$native = TCV_Pro_Corrections::model( 'audit', 'products-local.jsonl' );
check( ! is_wp_error( $native ) && array( 102 ) === array_column( $native['response_template']['products'], 'product_id' ) && 0 === $GLOBALS['ai_prepare_calls'], 'native model uses audited IDs rather than AI selection and never prepares an AI request' );
check( $native['local_audit']['selection_is_partial'] && ! $native['local_audit']['external_api_called'] && 'products-local.jsonl' === $native['local_audit']['source_run_id'] && 2 === $native['local_audit']['filters']['category_id'], 'native model declares exact audit run, scope and bounded selection' );
check( is_wp_error( TCV_Pro_Corrections::model( 'audit', 'stale-run' ) ), 'old audit model request rejected' );
$select = new ReflectionMethod( 'TCV_Pro_Corrections', 'selection' );
$select->setAccessible( true );
check( array( 102 ) === $select->invoke( null, 'audit', 'products-local.jsonl' ), 'native import scope equals model scope' );
require dirname( __DIR__ ) . '/modules/auditor/includes/class-export-store.php';
Fixture_Auditor_Runner::$report['rule_counts'] = array('group_x'=>2,'group_y'=>1);
Fixture_Auditor_Runner::$report['finding_count'] = 3;
Fixture_Auditor_Runner::$report['findings_sample'] = array(
    array('entity_type'=>'product','entity_id'=>101,'code'=>'group_x','severity'=>'low','local_enrichment'=>array('approval_policy'=>'exact_local_v1','state'=>'local_available','proposals'=>array(array('approval_eligible'=>true)))),
    array('entity_type'=>'product','entity_id'=>102,'code'=>'group_x','severity'=>'medium','evidence'=>'conflict'),
    array('entity_type'=>'product','entity_id'=>101,'code'=>'group_y','severity'=>'medium')
);
$group_model = TCV_Pro_Corrections::model('audit','products-local.jsonl','group_x',0);
check( ! is_wp_error($group_model) && array(102) === array_column($group_model['response_template']['products'],'product_id') && 'group_x' === $group_model['local_audit']['group'] && 1 === count($group_model['local_audit']['pending_findings']), 'group model includes only pending product and its evidence' );
check( array(102) === $select->invoke(null,'audit','products-local.jsonl','group_x',0) && array(101) === $select->invoke(null,'audit','products-local.jsonl','group_y',0), 'external import scope bound to the selected group' );
check( is_wp_error(TCV_Pro_Corrections::model('audit','products-local.jsonl','unknown',0)), 'unknown group rejected' );
Fixture_Auditor_Runner::$report['source_run_id'] = 'new-run';
check( array() === $select->invoke( null, 'audit', 'products-local.jsonl' ), 'new audit invalidates earlier native preview scope' );
check( $initial === serialize( $GLOBALS['state'] ), 'native model and scope checks are read-only' );
$model = TCV_Pro_Corrections::model();
check( ! is_wp_error( $model ) && 2 === count( $model['sources'] ) && 2 === count( $model['response_template']['products'] ) && count( $model['masters']['attributes'] ) === 3 && isset( $model['sources'][0]['audit_request_digest'] ), 'model contains exact selected source, audit binding, master IDs and blank response' );
$doc = $model['response_template'];
$ops = array(
    op( 'attribute', 'replace', 11, numeric_value( '100', '277', 'V' ), '100-277V' ),
    op( 'attribute', 'add', 61, numeric_value( '5000', null, 'K' ), '5000K' ),
    op( 'attribute', 'remove', 12, null, 'steel' ),
    op( 'concept', 'replace', 268, 300, 'LED' ),
    op( 'description', 'replace', 0, '<p>LED lighting fixture.</p>', 'Storage and furniture.' ),
    op( 'excerpt', 'add', 0, 'LED 100-277V', 'LED' ),
    op( 'category', 'replace', 1, 2, 'LED' ),
    op( 'tag', 'remove', 4, null, 'Old' ),
    op( 'tag', 'add', 3, null, 'LED' ),
);
$doc['products'][0]['changes'] = $ops;
$plan = TCV_Pro_Corrections::plan( $doc, array( 101, 102 ) );
check( is_array( $plan ) && 1 === count( $plan ) && count( $plan[0]['changes'] ) === 9 && $initial === serialize( $GLOBALS['state'] ), 'mixed product and Vocabulary preview is read-only and omits empty products' );
check( '277.000000' === $plan[0]['changes'][0]['before']['valor_numero'] && '100' === $plan[0]['changes'][0]['after']['valor_numero'] && '277' === $plan[0]['changes'][0]['after']['valor_numero_max'], 'numeric range preserves previous value and both endpoints' );
foreach ( array(
    'wrong unit' => op( 'attribute', 'replace', 11, numeric_value( '100', '277', 'W' ), '100-277V' ),
    'reversed precise range' => op( 'attribute', 'replace', 11, numeric_value( '99999999999999.000002', '99999999999999.000001', 'V' ), '100-277V' ),
    'unknown attribute' => op( 'attribute', 'add', 999, numeric_value( '1', null, 'V' ), 'LED' ),
    'foreign attribute row' => op( 'attribute', 'remove', 13, null, 'LED' ),
    'unknown evidence' => op( 'description', 'replace', 0, 'X', 'invented fact' ),
    'commercial field' => op( 'price', 'replace', 0, '0', 'LED' ),
    'cross-group concept' => op( 'concept', 'replace', 268, 301, 'LED' ),
    'last category' => op( 'category', 'remove', 1, null, 'LED' ),
    'unknown category' => op( 'category', 'replace', 1, 999, 'LED' ),
    'unsafe HTML' => op( 'description', 'replace', 0, '<script>bad</script>', 'LED' ),
    'numeric no-op' => op( 'attribute', 'replace', 11, numeric_value( '0277.00', null, 'V' ), '100-277V' ),
) as $label => $bad_op ) {
    $bad = $doc;
    $bad['products'][0]['changes'] = array( $bad_op );
    check( is_wp_error( TCV_Pro_Corrections::plan( $bad, array( 101, 102 ) ) ), 'rejects ' . $label );
}
$bad = $doc;
$bad['products'][0]['changes'][] = $ops[0];
check( is_wp_error( TCV_Pro_Corrections::plan( $bad, array( 101, 102 ) ) ), 'duplicate change rejected' );
$bad = $doc;
$bad['products'][0]['source_digest'] = str_repeat( '0', 64 );
check( is_wp_error( TCV_Pro_Corrections::plan( $bad, array( 101, 102 ) ) ), 'stale source rejected' );
check( is_wp_error( TCV_Pro_Corrections::plan( $doc, array( 102 ) ) ), 'different selection rejected' );
$GLOBALS['allowed'] = false;
check( is_wp_error( TCV_Pro_Corrections::plan( $doc, array( 101, 102 ) ) ), 'permission required' );
$GLOBALS['allowed'] = true;
check( $initial === serialize( $GLOBALS['state'] ), 'all failed previews leave catalogue untouched' );
$GLOBALS['fail_post'] = true;
check( is_wp_error( TCV_Pro_Corrections::apply_product( $plan[0], 'fixture-failed' ) ) && $initial === serialize( $GLOBALS['state'] ), 'failed WP update rolls back canonical modifications and writes no success log' );
$GLOBALS['fail_post'] = false;
check( true === TCV_Pro_Corrections::apply_product( $plan[0], 'fixture-ok' ), 'approved product and canonical transaction completes and verifies' );
$s = TCV_Pro_Corrections::snapshot( 101 );
check( '100' === $s['attribute'][0]['valor_numero'] && '277' === $s['attribute'][0]['valor_numero_max'] && 3 === $s['attribute'][0]['orden'], 'specific attribute row corrected; order retained' );
check( 2 === count( $s['attribute'] ) && 61 === $s['attribute'][1]['atributo_id'] && '5000' === $s['attribute'][1]['valor_numero'], 'attribute added and wrong row removed' );
check( array( 300 ) === array_column( $s['concept'], 'vocabulary_id' ) && ! $s['proposals'], 'concept replaced; obsolete applied proposals deactivated without deleting evidence' );
check( array( 2 ) === array_column( $s['category'], 'id' ) && array( 3 ) === array_column( $s['tag'], 'id' ) && '<p>LED lighting fixture.</p>' === $s['original']['description'] && 'LED 100-277V' === $s['original']['excerpt'], 'actual product text and taxonomy changes verified' );
check( 'LED-A' === get_post_meta( 101, '_sku', true ) && '99' === get_post_meta( 101, '_price', true ) && '3' === get_post_meta( 101, '_stock', true ) && '' === get_post_meta( 101, 'score', true ), 'commercial data untouched; stale AI score index invalidated' );
$old = unserialize( $initial );
check( $GLOBALS['state']['posts'][102] === $old['posts'][102] && $GLOBALS['state']['meta'][102] === $old['meta'][102] && $GLOBALS['state']['tax'][102] === $old['tax'][102], 'unrelated product unchanged' );
$log = json_decode( $GLOBALS['state']['log'][0]['payload'], true );
check( 'applied' === $log['status'] && count( $log['changes'] ) === 9 && '277.000000' === $log['changes'][0]['before']['valor_numero'], 'durable log includes old and new values' );
check( is_wp_error( TCV_Pro_Corrections::plan( $doc, array( 101, 102 ) ) ), 'applied file cannot be silently replayed' );
echo "Correction import smoke OK\n";
