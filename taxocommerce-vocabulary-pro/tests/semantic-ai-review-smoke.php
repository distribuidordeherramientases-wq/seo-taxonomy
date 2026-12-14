<?php
/**
 * Independent behavioral smoke for Vocabulary Pro semantic AI reviews.
 * Run: php taxocommerce-vocabulary-pro/tests/semantic-ai-review-smoke.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['opts'] = array();
$GLOBALS['meta'] = array();
$GLOBALS['api_calls'] = 0;
$GLOBALS['authorized'] = true;
$GLOBALS['preview_calls'] = 0;
$GLOBALS['products'] = array(
    5106 => (object) array( 'ID' => 5106, 'post_type' => 'product', 'post_status' => 'publish',
        'post_title' => 'Bateria AGM 12 V 4 Ah', 'post_excerpt' => 'Bateria para moto',
        'post_content' => 'Tecnologia AGM, no litio.' ),
    2886 => (object) array( 'ID' => 2886, 'post_type' => 'product', 'post_status' => 'publish',
        'post_title' => 'Baliza V16 sin geolocalizacion', 'post_excerpt' => 'No conectada', 'post_content' => '' ),
    7777 => (object) array( 'ID' => 7777, 'post_type' => 'product', 'post_status' => 'publish',
        'post_title' => 'Pila', 'post_excerpt' => '', 'post_content' => '' ),
);
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s, $domain = '' ) { return $s; }
function add_action( ...$args ) {}
function absint( $v ) { return abs( (int) $v ); }
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function get_post_meta( $id, $key, $single ) { return $key === '_sku' ? 'BAT-AGM' : ( $GLOBALS['meta'][$id][$key] ?? '' ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['meta'][$id][$key] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['meta'][$id][$key] ); return true; }
function wp_slash( $value ) { return $value; }
function current_user_can( ...$args ) { return $GLOBALS['permitted'] ?? true; }
function get_locale() { return 'es_ES'; }
function get_post( $id ) { return $GLOBALS['products'][ $id ] ?? null; }
function wc_get_product( $id ) { return false; }
function wp_get_post_terms( $id, $tax, $args ) { return 'product_cat' === $tax ? ( 'ids' === ( $args['fields'] ?? '' ) ? array( 7 ) : array( 'Baterias para moto' ) ) : ( 'product_tag' === $tax ? array( 'AGM', 'flotabilidad' ) : array() ); }
function get_ancestors( ...$args ) { return array(); }
function taxonomy_exists( $tax ) { return false; }
function get_option( $key, $default = false ) { return $GLOBALS['opts'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['opts'][ $key ] = $value; return true; }
function add_option( $key, $value, $deprecated = '', $autoload = false ) {
    if ( array_key_exists( $key, $GLOBALS['opts'] ) ) { return false; }
    $GLOBALS['opts'][ $key ] = $value; return true;
}
function delete_option( $key ) { unset( $GLOBALS['opts'][ $key ] ); }
function gmdate_mock() { return '2026-12-07'; }
class FakeDB {
    public $last_error = '';
    public function prepare( $query, ...$args ) { $GLOBALS['sql_args'] = $args; return $query; }
    public function get_results( $query, $format ) {
        if ( false !== strpos( $query, 'SELECT a.nombre' ) ) {
            if ( in_array( 7777, $GLOBALS['sql_args'], true ) ) { return array(); }
            return array( array( 'id' => 51, 'atributo_id' => 9, 'termino_id' => null, 'nombre' => 'Capacidad', 'valor_texto' => null, 'valor_numero' => '4', 'valor_numero_max' => null, 'unidad' => 'Ah', 'term_name' => null ) );
        }
        return array( array( 'id' => 21, 'vocabulary_id' => null, 'semantic_group' => 'quimica_bateria', 'label' => 'Litio', 'state' => 'pending', 'payload_json' => '{}' ) );
    }
}
$GLOBALS['wpdb'] = new FakeDB();
define( 'ARRAY_A', 'ARRAY_A' );
class TCV_Schema {
    public static function tables() { return array( 'proposals' => 'wp_seo_classifier_proposals', 'product_att' => 'wp_product_attrs', 'attributes' => 'wp_attrs', 'terms' => 'wp_terms' ); }
}
class TCV_Local_Enrichment {
    public static function concepts( $id ) {
        return array( array( 'id' => 100, 'semantic_group' => 'tipo', 'label' => 'Baterias para moto' ) );
    }
}
class WP_Query {
    public $posts = array( 5106, 2886 );
    public function __construct( $args ) {}
}
class TCAI_Engine {
    public static $contract;
    public static function enabled( $owner ) { return $GLOBALS['authorized']; }
    public static function register( $owner, $name, $contract ) { self::$contract = $contract; return true; }
    public static function settings() { return array( 'model' => 'test-model' ); }
    public static function preview( $owner, $name, $input ) {
        ++$GLOBALS['preview_calls'];
        return array( 'model' => 'test-model', 'product_json_bytes' => strlen( $input ),
            'input_tokens_approx' => 240, 'output_token_cap' => 1024,
            'reserve_micro_usd' => 900, 'available_micro_usd' => 1000000, 'settings_ready' => true,
            'authorized' => $GLOBALS['authorized'], 'can_send' => $GLOBALS['authorized'] );
    }
    public static function ledger() { return array( 'history' => array( array( 'plugin' => TCV_Pro_AI_Review::OWNER, 'operation' => TCV_Pro_AI_Review::OPERATION, 'input' => 135, 'output' => 170, 'estimated' => 55 ) ) ); }
    public static function execute( $owner, $name, $input ) {
        ++$GLOBALS['api_calls'];
        if ( ! empty( $GLOBALS['change_during_api'] ) ) {
            $GLOBALS['products'][5106]->post_content .= ' Cambio concurrente.';
        }
        $payload = json_decode( $input, true );
        if ( $payload['current']['proposals'][0]['label'] !== 'Litio' ) {
            return new WP_Error( 'unexpected' );
        }
        return array(
            'identity' => array( 'kind' => 'Bateria AGM', 'function' => 'Arranque', 'context' => 'Moto' ),
            'status' => 'inconsistent', 'evidence_sufficiency' => 'adequate',
            'scores' => array( 'correctness' => empty( $GLOBALS['contradictory_api_rating'] ) ? 80 : 95, 'homogeneity' => 75 ),
            'findings' => array( array( 'field' => 'chemistry', 'verdict' => 'incorrect', 'severity' => 'high',
                'reason' => 'AGM no es litio', 'evidence_ref' => 'declared.description', 'evidence_id' => 0, 'suggestion' => 'Revisar' ) ),
            'summary' => 'Contradiccion tecnica',
        );
    }
}
function check( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL ); exit( 1 ); }
    echo 'PASS: ' . $label . PHP_EOL;
}
require dirname( __DIR__ ) . '/includes/class-tcv-pro-ai-review.php';
require dirname( __DIR__ ) . '/includes/class-tcv-pro-ai-request.php';
TCV_Pro_AI_Review::register_operation();
check( is_array( TCAI_Engine::$contract ) && '5' === TCAI_Engine::$contract['version'], 'registered operation contract' );
$input = TCV_Pro_AI_Review::prepare( 5106 );
check( is_array( $input ) && $input['declared']['title'] === 'Bateria AGM 12 V 4 Ah', 'read-only product identity extraction' );
check( $input['current']['proposals'][0]['label'] === 'Litio', 'local hypotheses separate from declared facts' );
check( 7 === $input['current']['category_sample_term_id'] && 2886 === $input['current']['category_sample'][0]['id'] && ! isset( $input['current']['category_sample'][0]['description'] ), 'bounded title-only peer comparison excludes target' );
check( ! isset( $input['declared']['customer'] ) && strlen( wp_json_encode( $input ) ) < 11000, 'compact allowed fields only' );
check( TCV_Pro_AI_Review::context_sufficient( $input ), 'product has enough facts for a useful review' );
check( ! TCV_Pro_AI_Review::context_sufficient( TCV_Pro_AI_Review::prepare( 7777 ) ), 'sparse product blocked before spending' );
$bundle = TCV_Pro_AI_Request::bundle( TCV_Pro_AI_Review::OPERATION, 5106, wp_json_encode( $input ) );
check( $bundle['input'] === $input && $bundle['instructions'] === TCAI_Engine::$contract['instructions'] && $bundle['response_schema'] === TCAI_Engine::$contract['schema'], 'manual bundle uses exact registered input and schema' );
check( array() === $bundle['score_weights'] && array( 'correctness' => null, 'homogeneity' => null ) === $bundle['response_template_not_an_answer']['scores'], 'two independent scores and blank manual response' );
check( in_array( 'flotabilidad', $input['declared']['tags'], true ), 'native tags included in evidence' );
check( '4' === $input['current']['canonical_attributes'][0]['number'] && 'Ah' === $input['current']['canonical_attributes'][0]['unit'], 'canonical attributes included separately' );
check( false === TCV_Pro_AI_Request::bundle( TCV_Pro_AI_Review::OPERATION, 999, wp_json_encode( $input ) ), 'product ID mismatch rejected' );
$ready = array( 'authorized' => true, 'ai_allowed' => true, 'settings_ready' => true, 'key_present' => true, 'budget_fits' => true, 'can_send' => true );
foreach ( array( 'authorized' => 'unauthorized', 'ai_allowed' => 'wp_disabled', 'settings_ready' => 'configuration', 'key_present' => 'configuration', 'budget_fits' => 'budget' ) as $field => $state ) {
    check( $state === TCV_Pro_AI_Request::state( true, true, true, array_merge( $ready, array( $field => false ) ) ), 'status ' . $state );
}
check( 'missing' === TCV_Pro_AI_Request::state( false, false, false, null ) && 'inactive' === TCV_Pro_AI_Request::state( true, false, false, null ) && 'incompatible' === TCV_Pro_AI_Request::state( true, true, false, null ) && 'ready' === TCV_Pro_AI_Request::state( true, true, true, $ready ), 'installation and readiness states' );
$dedup = TCV_Pro_AI_Review::editorial_input( 'Compresor', 'Una frase extensa y exacta del extracto de producto.', 'Una frase extensa y exacta del extracto de producto. Datos adicionales.' );
check( 'Datos adicionales.' === $dedup['description'] && $dedup['checks']['description_excerpt_prefix_removed'], 'exact duplicated excerpt removed only in diagnostic input' );
check( $bundle['manual_response_envelope']['request_digest'] === TCV_Pro_AI_Review::request_digest( $input ), 'export binds manual response to exact evidence' );
$before = serialize( $GLOBALS['opts'] );
$preview = TCV_Pro_AI_Review::simulate( 5106 );
check( is_array( $preview ) && $preview['json_bytes'] > 0 && $preview['estimate']['input_tokens_approx'] === 240, 'free simulation reads actual JSON and estimated tokens' );
check( $GLOBALS['api_calls'] === 0 && $GLOBALS['preview_calls'] === 1 && serialize( $GLOBALS['opts'] ) === $before, 'simulation does not call API or write options' );
check( is_wp_error( TCV_Pro_AI_Review::prepare( 999 ) ), 'absent products rejected' );
check( count( TCV_Pro_AI_Review::select_ids( 50, '5106,2886,5106' ) ) === 2, 'IDs deduplicated' );
check( ! TCV_Pro_AI_Review::select_ids( 50, '5106,evil' ), 'invalid ID list rejected' );
check( count( TCV_Pro_AI_Review::select_ids( 100, '' ) ) === 2, 'bounded automatic sample' );
$valid = TCAI_Engine::execute( '', '', wp_json_encode( $input ) );
check( TCV_Pro_AI_Review::validate_response( $valid ), 'valid compact diagnostic' );
$verbose = $valid;
$verbose['findings'][0]['reason'] = str_repeat( 'Explicacion innecesaria. ', 15 );
check( ! TCV_Pro_AI_Review::validate_response( $verbose ), 'long irrelevant explanation rejected' );
$verbose = $valid;
$verbose['summary'] = str_repeat( 'Resumen excesivo ', 18 );
check( ! TCV_Pro_AI_Review::validate_response( $verbose ), 'verbose summary rejected' );
$contradiction = $valid;
$contradiction['status'] = 'coherent';
check( ! TCV_Pro_AI_Review::validate_response( $contradiction ), 'coherent response cannot contain errors' );
check( TCV_Pro_AI_Review::score( $valid['scores'] ) === 80 && 75 === $valid['scores']['homogeneity'], 'independent ratings; correctness sorting index' );
check( 73 === TCV_Pro_AI_Review::score( array( 'identity' => 90, 'specifications' => 60, 'classification' => 50, 'content' => 90, 'completeness' => 70 ) ), 'old ratings remain readable' );
check( TCV_Pro_AI_Review::evidence_exists( $valid, $input ), 'evidence points to present input field' );
$bad_evidence = $valid;
$bad_evidence['findings'][0]['evidence_ref'] = 'current.missing';
check( ! TCV_Pro_AI_Review::evidence_exists( $bad_evidence, $input ), 'fabricated evidence rejected' );
$invalid = $valid;
$invalid['scores']['correctness'] = 101;
check( ! TCV_Pro_AI_Review::validate_response( $invalid ), 'out-of-range score rejected' );
$invalid = $valid;
$invalid['scores']['correctness'] = 95;
check( ! TCV_Pro_AI_Review::validate_response( $invalid ), 'high severity error cannot have 95 correctness' );
foreach ( array( 'high' => 80, 'medium' => 90, 'low' => 95 ) as $severity => $ceiling ) {
    $bounded = $valid;
    $bounded['findings'][0]['severity'] = $severity;
    $bounded['scores'] = array( 'correctness' => $ceiling, 'homogeneity' => 100 );
    check( TCV_Pro_AI_Review::validate_response( $bounded ), 'clear error ceiling and independent homogeneity: ' . $severity );
    ++$bounded['scores']['correctness'];
    check( ! TCV_Pro_AI_Review::validate_response( $bounded ), 'contradictory rating rejected: ' . $severity );
}
$bounded = $valid;
$bounded['findings'][0]['severity'] = 'low';
$bounded['findings'][] = $valid['findings'][0];
$bounded['scores']['correctness'] = 90;
check( ! TCV_Pro_AI_Review::validate_response( $bounded ), 'strictest clear error ceiling applies irrespective of order' );
$doubtful = $valid;
$doubtful['findings'][0]['verdict'] = 'doubtful';
$doubtful['status'] = 'uncertain';
$doubtful['scores']['correctness'] = 93;
check( TCV_Pro_AI_Review::validate_response( $doubtful ), 'uncertain anomaly is not a proven error; integer ratings remain flexible' );
$variant = $valid;
$variant['identity']['kind'] = 'Taladro a bateria de tension poco habitual';
$variant['status'] = 'coherent';
$variant['findings'] = array();
$variant['scores'] = array( 'correctness' => 100, 'homogeneity' => 100 );
$variant['summary'] = 'Variante valida; sin incompatibilidad demostrada.';
check( TCV_Pro_AI_Review::validate_response( $variant ), 'valid unusual variant can receive full independent ratings' );
check( false !== strpos( TCV_Pro_AI_Review::instructions(), 'NOT similarity or frequency' ) && false !== strpos( TCV_Pro_AI_Review::instructions(), 'rare but valid variant' ), 'model explicitly instructed not to equate rarity with incompatibility' );
$unknown = $valid;
$unknown['scores'] = array( 'correctness' => null, 'homogeneity' => null );
$unknown['status'] = 'insufficient_evidence';
$unknown['evidence_sufficiency'] = 'insufficient';
$unknown['findings'] = array();
check( TCV_Pro_AI_Review::validate_response( $unknown ) && null === TCV_Pro_AI_Review::score( $unknown['scores'] ), 'insufficient evidence is unrated, not zero' );
$unknown['scores']['correctness'] = 50;
check( ! TCV_Pro_AI_Review::validate_response( $unknown ), 'insufficient evidence cannot receive a fabricated rating' );
$invalid = $valid;
$invalid['extra'] = 'unexpected';
check( ! TCV_Pro_AI_Review::validate_response( $invalid ), 'unknown response fields rejected' );
$invalid = $valid;
$invalid['status'] = 'invented';
check( ! TCV_Pro_AI_Review::validate_response( $invalid ), 'invalid enum rejected' );
$precise = $valid;
$precise['findings'][0]['evidence_ref'] = 'current.proposals';
$precise['findings'][0]['evidence_id'] = 21;
check( TCV_Pro_AI_Review::evidence_exists( $precise, $input ), 'precise proposal ID verified' );
$precise['findings'][0]['evidence_id'] = 999;
check( ! TCV_Pro_AI_Review::evidence_exists( $precise, $input ), 'fabricated proposal ID rejected' );
$invalid = $valid;
$invalid['findings'] = array_fill( 0, 6, $valid['findings'][0] );
check( ! TCV_Pro_AI_Review::validate_response( $invalid ), 'excessive findings rejected' );
update_option( TCV_Pro_AI_Review::JOB, array( 'status' => 'ready', 'cursor' => 0, 'ids' => array( 5106, 5106 ), 'results' => array() ) );
$GLOBALS['api_calls'] = 0;
check( is_wp_error( TCV_Pro_AI_Review::step( 'stale' ) ) && $GLOBALS['api_calls'] === 0, 'stale simulation blocked before spending' );
$r1 = TCV_Pro_AI_Review::step( TCV_Pro_AI_Review::simulate( 5106 )['request_fingerprint'] );
check( ! is_wp_error( $r1 ) && $GLOBALS['api_calls'] === 1 && 'success' === $r1['status'], 'first explicit review' );
$r2 = TCV_Pro_AI_Review::step();
check( ! is_wp_error( $r2 ) && $GLOBALS['api_calls'] === 1 && 'reused' === $r2['status'], 'same input reused without extra call' );
check( TCV_Pro_AI_Review::job()['status'] === 'completed', 'job completes' );
$reused = TCV_Pro_AI_Review::simulate( 5106 );
check( $reused['reused'] && $GLOBALS['api_calls'] === 1, 'simulation detects reusable answer at zero additional cost' );
update_option( TCV_Pro_AI_Review::JOB, array( 'status' => 'ready', 'cursor' => 0, 'ids' => array( 7777 ), 'results' => array() ) );
$blocked = TCV_Pro_AI_Review::step();
check( is_wp_error( $blocked ) && 'tcv_ai_context' === $blocked->get_error_code() && $GLOBALS['api_calls'] === 1 &&
    TCV_Pro_AI_Review::job()['cursor'] === 0, 'insufficient evidence prevents a paid request' );
$GLOBALS['authorized'] = false;
check( is_wp_error( TCV_Pro_AI_Review::step() ) && $GLOBALS['api_calls'] === 1, 'authorization required' );
check( count( TCV_Pro_AI_Review::history( 5106 ) ) === 1 && 'provider' === TCV_Pro_AI_Review::history( 5106 )[0]['source'], 'paid and reused responses store one historical record' );
update_option( TCV_Pro_AI_Review::JOB, array( 'status' => 'ready', 'cursor' => 0, 'ids' => array( 5106 ), 'results' => array() ) );
$envelope = $bundle['manual_response_envelope'];
$envelope['response'] = $valid;
$contradictory = $envelope;
$contradictory['response']['scores']['correctness'] = 95;
check( is_wp_error( TCV_Pro_AI_Review::import_response( $contradictory ) ) && 0 === TCV_Pro_AI_Review::job()['cursor'] && 1 === count( TCV_Pro_AI_Review::history( 5106 ) ), 'manual import rejects contradictory ratings without saving or advancing' );
$stale = $envelope;
$stale['request_digest'] = str_repeat( '0', 64 );
check( is_wp_error( TCV_Pro_AI_Review::import_response( $stale ) ) && 0 === TCV_Pro_AI_Review::job()['cursor'], 'stale manual answer rejected without advancing' );
$wrong = $envelope;
$wrong['product_id'] = 2886;
check( is_wp_error( TCV_Pro_AI_Review::import_response( $wrong ) ), 'wrong product rejected' );
$GLOBALS['permitted'] = false;
check( is_wp_error( TCV_Pro_AI_Review::import_response( $envelope ) ), 'permission required for manual import' );
$GLOBALS['permitted'] = true;
$source_before = serialize( $GLOBALS['products'] );
$manual = TCV_Pro_AI_Review::import_response( $envelope );
check( ! is_wp_error( $manual ) && 'manual' === $manual['source'] && 0 === $manual['cost_micro_usd'] && 1 === $GLOBALS['api_calls'], 'manual answer independent from authorization and costs' );
check( 'completed' === TCV_Pro_AI_Review::job()['status'] && 2 === count( TCV_Pro_AI_Review::history( 5106 ) ) && 80 === get_post_meta( 5106, TCV_Pro_AI_Review::LATEST_SCORE, true ) && $source_before === serialize( $GLOBALS['products'] ), 'manual diagnosis advances selection and stores private score only' );
check( is_wp_error( TCV_Pro_AI_Review::import_response( $envelope ) ), 'completed selection cannot be replayed' );
$GLOBALS['authorized'] = true;
$GLOBALS['products'][5106]->post_excerpt .= ' Revision de prueba.';
update_option( TCV_Pro_AI_Review::JOB, array( 'status' => 'ready', 'cursor' => 0, 'ids' => array( 5106 ), 'results' => array() ) );
$GLOBALS['change_during_api'] = true;
$stale_paid = TCV_Pro_AI_Review::step( TCV_Pro_AI_Review::simulate( 5106 )['request_fingerprint'] );
check( ! is_wp_error( $stale_paid ) && 'stale' === $stale_paid['status'] && $stale_paid['evidence_changed'] && 2 === $GLOBALS['api_calls'] && 80 === get_post_meta( 5106, TCV_Pro_AI_Review::LATEST_SCORE, true ), 'concurrent source changes mark paid evidence stale without overwriting score' );
$GLOBALS['change_during_api'] = false;
$GLOBALS['contradictory_api_rating'] = true;
$GLOBALS['products'][5106]->post_excerpt .= ' Otra revision.';
update_option( TCV_Pro_AI_Review::JOB, array( 'status' => 'ready', 'cursor' => 0, 'ids' => array( 5106 ), 'results' => array() ) );
$before_history = TCV_Pro_AI_Review::history( 5106 );
$invalid_paid = TCV_Pro_AI_Review::step( TCV_Pro_AI_Review::simulate( 5106 )['request_fingerprint'] );
check( ! is_wp_error( $invalid_paid ) && 'error' === $invalid_paid['status'] && ! isset( $invalid_paid['result'] ) && $before_history === TCV_Pro_AI_Review::history( 5106 ) && 80 === get_post_meta( 5106, TCV_Pro_AI_Review::LATEST_SCORE, true ), 'invalid provider rating is not saved or indexed' );
// Block export uses the actual selected product inputs, with no writes or provider calls.
$ids = array();
for ( $i = 1; $i <= 51; ++$i ) {
    $id = 10000 + $i;
    $ids[] = $id;
    $GLOBALS['products'][ $id ] = clone $GLOBALS['products'][5106];
    $GLOBALS['products'][ $id ]->ID = $id;
    $GLOBALS['products'][ $id ]->post_title = 'Product ' . $id;
}
$before_block = serialize( array( $GLOBALS['opts'], $GLOBALS['meta'], $GLOBALS['products'], $GLOBALS['api_calls'], $GLOBALS['preview_calls'] ) );
foreach ( array( 1, 10, 25, 50 ) as $size ) {
    $job = array( 'status' => 'ready', 'ids' => array_slice( $ids, 0, $size ), 'cursor' => 0, 'created_at' => 'test' );
    $fingerprint = TCV_Pro_AI_Request::selection_fingerprint( $job );
    $block = TCV_Pro_AI_Request::block_bundle( $job, $fingerprint );
    check( is_array( $block ) && 'taxocommerce-ai-manual-block-v1' === $block['format'] && $size === $block['selected_count'] && $size === $block['pending_count'] && $job['ids'] === array_column( $block['requests'], 'product_id' ), 'block export includes all ' . $size . ' selected products in order' );
    foreach ( $block['requests'] as $request ) {
        $individual = TCV_Pro_AI_Request::bundle( TCV_Pro_AI_Review::OPERATION, $request['product_id'], wp_json_encode( TCV_Pro_AI_Review::prepare( $request['product_id'] ) ) );
        if ( $request !== $individual ) {
            check( false, 'block request differs from individual request' );
        }
    }
    check( true, 'all individual v5 instructions, data, schema and fingerprints preserved for ' . $size );
}
$partial = $job;
$partial['cursor'] = 7;
check( false === TCV_Pro_AI_Request::block_bundle( $partial, $fingerprint ), 'old selection fingerprint rejected after progress' );
$block = TCV_Pro_AI_Request::block_bundle( $partial, TCV_Pro_AI_Request::selection_fingerprint( $partial ) );
check( 43 === $block['pending_count'] && array_slice( $job['ids'], 7 ) === array_column( $block['requests'], 'product_id' ), 'partial block exports only outstanding products in order' );
$invalid = $job;
$invalid['ids'][49] = 999;
check( false === TCV_Pro_AI_Request::block_bundle( $invalid, TCV_Pro_AI_Request::selection_fingerprint( $invalid ) ), 'unavailable product rejects complete download, no silent omission' );
$invalid['ids'] = $ids;
check( '' === TCV_Pro_AI_Request::selection_fingerprint( $invalid ), 'block size capped at 50' );
$GLOBALS['permitted'] = false;
check( false === TCV_Pro_AI_Request::block_bundle( $job, $fingerprint ), 'block export requires permission' );
$GLOBALS['permitted'] = true;
check( $before_block === serialize( array( $GLOBALS['opts'], $GLOBALS['meta'], $GLOBALS['products'], $GLOBALS['api_calls'], $GLOBALS['preview_calls'] ) ), 'block export does not call AI, change product data, history, or cursor' );
echo "Semantic AI review smoke OK\n";
