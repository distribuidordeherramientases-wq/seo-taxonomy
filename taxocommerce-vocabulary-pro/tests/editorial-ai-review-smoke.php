<?php
/**
 * Independent behavioral smoke for editorial AI proposals.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
function wp_strip_all_tags( $value ) { return trim( strip_tags( $value ) ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_user_can( ...$args ) { return $GLOBALS['allowed']; }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function wp_get_post_terms( ...$args ) { return array( '4 Ah', 'Litio' ); }
function get_post_meta( $id, $key, $single ) { return $GLOBALS['meta'][ $id ][ $key ] ?? ''; }
function wp_slash( $value ) { return $value; }
function update_post_meta( $id, $key, $value ) {
    $GLOBALS['meta'][ $id ][ $key ] = $value;
    return true;
}
function add_option( $key, $value, ...$args ) {
    if ( isset( $GLOBALS['opts'][ $key ] ) ) { return false; }
    $GLOBALS['opts'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ] ); }

class FakeEditorialDB {
    public $posts = 'wp_posts';
    public $last_error = '';
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_col( $query ) {
        $GLOBALS['query'] = $query;
        return array( '79266', '79292' );
    }
    public function get_results( $query, $format ) {
        if ( false !== strpos( $query[0], 'SELECT semantic_group' ) ) {
            return $GLOBALS['applied'];
        }
        if ( false !== strpos( $query[0], 'SELECT p.atributo_id' ) ) {
            return $GLOBALS['attrs'];
        }
        throw new RuntimeException( 'Unexpected SQL' );
    }
}
class TCV_Schema {
    public static function tables() {
        return array( 'proposals' => 'wp_proposals', 'product_att' => 'wp_product_attrs', 'attributes' => 'wp_attrs', 'terms' => 'wp_terms' );
    }
}
class TCV_Local_Enrichment {
    public static function concepts( $id ) { return $GLOBALS['concepts']; }
}
class TCV_Pro_AI_Review {
    const OWNER = 'fixture';
    const OPERATION = 'product_semantic_review';
    public static function authorized() { return $GLOBALS['authorized']; }
    public static function prepare( $id ) {
        return array( 'declared' => array( 'sku' => 'BAT-4AH', 'brand' => array( 'VEVOR' ), 'attributes' => array() ),
            'current' => array( 'categories' => array( 'Baterias' ) ) );
    }
}
class TCAI_Engine {
    public static $contract;
    public static function register( $owner, $name, $contract ) { self::$contract = $contract; }
    public static function execute( $owner, $name, $json ) {
        ++$GLOBALS['calls'];
        if ( $GLOBALS['concurrent'] ) {
            $GLOBALS['posts'][79266]->post_excerpt = 'Cambio durante consulta';
        }
        return $GLOBALS['answer'];
    }
}
function check( $ok, $label ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL );
        exit( 1 );
    }
    echo 'PASS: ' . $label . PHP_EOL;
}
$GLOBALS['wpdb'] = new FakeEditorialDB();
$GLOBALS['allowed'] = true;
$GLOBALS['authorized'] = true;
$GLOBALS['calls'] = 0;
$GLOBALS['concurrent'] = false;
$GLOBALS['meta'] = array();
$GLOBALS['opts'] = array();
$GLOBALS['posts'] = array( 79266 => (object) array(
    'ID' => 79266, 'post_type' => 'product', 'post_status' => 'publish',
    'post_title' => 'Bateria VEVOR 20 V 4 Ah', 'post_excerpt' => 'Bateria de 4 Ah compatible con el modelo A.',
    'post_content' => '<p>Repuesto de 4 Ah. No incluye cargador.</p>',
) );
$GLOBALS['attrs'] = array( array( 'atributo_id' => '10', 'termino_id' => null, 'valor_texto' => null,
    'valor_numero' => '4.000000', 'valor_numero_max' => null, 'unidad' => 'Ah', 'nombre' => 'Capacidad', 'tipo' => 'numero', 'term_name' => null ) );
$GLOBALS['applied'] = array( array( 'semantic_group' => 'attribute:10', 'vocabulary_id' => '0',
    'payload_json' => wp_json_encode( array( 'evidence' => array( 'attribute_id' => 10, 'value' => 4, 'unit' => 'Ah' ) ) ) ) );
$GLOBALS['concepts'] = array( array( 'id' => 100, 'semantic_group' => 'tipo', 'label' => 'Bateria de repuesto' ) );
$GLOBALS['answer'] = array( 'status' => 'proposal', 'title' => '', 'excerpt' => 'Bateria de repuesto compatible con el modelo A.',
    'description' => '<p>Repuesto. No incluye cargador.</p>', 'reason' => 'Capacidad ya estructurada; se mantiene la variante.' );

require dirname( __DIR__ ) . '/includes/class-tcv-pro-ai-editorial.php';
require dirname( __DIR__ ) . '/includes/class-tcv-pro-ai-request.php';
TCV_Pro_AI_Editorial::register_operation();
check( '1' === TCAI_Engine::$contract['version'], 'independent editorial contract registered' );
$ids = TCV_Pro_AI_Editorial::candidate_ids( 79200 );
check( array( 79266, 79292 ) === $ids && in_array( 'applied', $GLOBALS['query'][1], true ) &&
    in_array( 79200, $GLOBALS['query'][1], true ) && in_array( 21, $GLOBALS['query'][1], true ), 'bounded applied-only candidate query' );

$json = TCV_Pro_AI_Editorial::prepare( 79266 );
$payload = json_decode( $json, true );
$bundle = TCV_Pro_AI_Request::bundle( TCV_Pro_AI_Editorial::OPERATION, 79266, $json );
check( $bundle['input'] === $payload && $bundle['instructions'] === TCAI_Engine::$contract['instructions'] && $bundle['response_schema'] === TCAI_Engine::$contract['schema'] && null === $bundle['response_template_not_an_answer']['status'], 'editorial manual bundle exact contract without AI' );
check( count( $payload['verified_applied'] ) === 1 && '4.000000' === $payload['verified_applied'][0]['attribute']['valor_numero'], 'actual stored attribute matches applied evidence' );
check( $payload['original']['description'] === $GLOBALS['posts'][79266]->post_content && $GLOBALS['calls'] === 0, 'full HTML source and zero-cost preparation' );
check( TCV_Pro_AI_Editorial::validate_response( $GLOBALS['answer'] ), 'valid editorial proposal' );
$invalid = $GLOBALS['answer'];
$invalid['status'] = 'unchanged';
check( ! TCV_Pro_AI_Editorial::validate_response( $invalid ), 'unchanged cannot include replacements' );
$invalid = $GLOBALS['answer'];
$invalid['title'] = '<script>bad</script>';
check( ! TCV_Pro_AI_Editorial::validate_response( $invalid ), 'markup in proposed title rejected' );
$invalid = $GLOBALS['answer'];
$invalid['excerpt'] = ' ';
check( ! TCV_Pro_AI_Editorial::validate_response( $invalid ), 'blank replacement rejected' );
$nochange = array( 'status' => 'needs_review', 'title' => '', 'excerpt' => '', 'description' => '', 'reason' => 'Conflicting facts.' );
check( TCV_Pro_AI_Editorial::validate_response( $nochange ), 'inconclusive evidence returns no replacement' );

$fp = TCV_Pro_AI_Editorial::fingerprint( $json );
$original = serialize( $GLOBALS['posts'] );
check( is_wp_error( TCV_Pro_AI_Editorial::review( 79266, 'wrong' ) ) && $GLOBALS['calls'] === 0, 'stale preview cannot spend' );
$r = TCV_Pro_AI_Editorial::review( 79266, $fp );
check( ! is_wp_error( $r ) && $GLOBALS['calls'] === 1 && serialize( $GLOBALS['posts'] ) === $original, 'one paid request stores proposal only' );
check( TCV_Pro_AI_Editorial::saved( 79266, $json ) === $r && TCV_Pro_AI_Editorial::review( 79266, $fp ) === $r &&
    $GLOBALS['calls'] === 1, 'persistent product fingerprint prevents duplicate request' );

$saved_applied_fixture = $GLOBALS['applied'];
$GLOBALS['applied'] = array();
check( is_wp_error( TCV_Pro_AI_Editorial::prepare( 79266 ) ), 'no applied proposal excluded' );
$GLOBALS['applied'] = $saved_applied_fixture;
$GLOBALS['attrs'][0]['valor_numero'] = '2.000000';
check( is_wp_error( TCV_Pro_AI_Editorial::prepare( 79266 ) ), 'changed stored value invalidates applied evidence' );
$GLOBALS['attrs'][0]['valor_numero'] = '4.000000';
$GLOBALS['posts'][79266]->post_excerpt .= ' Revision manual.';
$new = TCV_Pro_AI_Editorial::prepare( 79266 );
check( ! TCV_Pro_AI_Editorial::saved( 79266, $new ) && TCV_Pro_AI_Editorial::fingerprint( $new ) !== $fp, 'text change invalidates prior result' );
$GLOBALS['authorized'] = false;
check( is_wp_error( TCV_Pro_AI_Editorial::review( 79266, TCV_Pro_AI_Editorial::fingerprint( $new ) ) ) && $GLOBALS['calls'] === 1, 'authorization required' );
$GLOBALS['authorized'] = true;
$GLOBALS['concurrent'] = true;
$stale = TCV_Pro_AI_Editorial::review( 79266, TCV_Pro_AI_Editorial::fingerprint( $new ) );
check( is_wp_error( $stale ) && 'tcv_editorial_stale' === $stale->get_error_code() &&
    $GLOBALS['meta'][79266][TCV_Pro_AI_Editorial::META] === $r && ! $GLOBALS['opts'], 'concurrent content change prevents saving obsolete proposal' );
$GLOBALS['concurrent'] = false;
$GLOBALS['allowed'] = false;
check( is_wp_error( TCV_Pro_AI_Editorial::prepare( 79266 ) ) && $GLOBALS['calls'] === 2, 'per-product permission required' );
echo "Editorial AI review smoke OK\n";
