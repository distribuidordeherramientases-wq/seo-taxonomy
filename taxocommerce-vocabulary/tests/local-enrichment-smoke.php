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
    public $apps = array();
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_results( $q, $format = null ) {
        list( $sql, $args ) = $q;
        $this->last_error = '';
        if ( false !== strpos( $sql, 'SELECT DISTINCT v.id' ) ) {
            if ( $this->unavailable ) { $this->last_error = 'unavailable'; return null; }
            return $this->concepts;
        }
        if ( false !== strpos( $sql, 'SELECT kind,term' ) ) { return array_values( $this->relations[$args[1]] ?? array() ); }
        if ( false !== strpos( $sql, 'SELECT id,label' ) ) { return $this->apps; }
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
        throw new RuntimeException( 'unexpected write' );
    }
    public function get_var( $q ) { return $this->logs[$q[1][1] . ':' . $q[1][2]] ?? null; }
    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $this->logs[$where['run_id'] . ':' . $where['product_id']] = $data['payload'];
        return 1;
    }
}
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
$findings = TCV_Local_Enrichment::audit_findings( array(), 138763, 'Taladro' );
tcv_local_assert( in_array( 'product_linguistic_relations_missing', array_column( $findings, 'code' ), true ), 'Auditor identifies enrichment even without an existing finding' );
tcv_local_assert( 0 === $wpdb->relation_writes && ! $wpdb->logs, 'Auditor is read only' );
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
tcv_local_assert( $result === TCV_Local_Enrichment::process( 138763, $safe ), 'replayed product returns the existing log without repeating writes' );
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
echo "Vocabulary local enrichment: PASS\n";
