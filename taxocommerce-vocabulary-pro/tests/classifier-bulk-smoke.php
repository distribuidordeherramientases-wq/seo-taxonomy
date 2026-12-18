<?php
// CLI regression: no WordPress boot, catalogue writes are in-memory fixtures.
if ( PHP_SAPI !== 'cli' ) { exit; }
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function current_user_can( $cap, $id = 0 ) { return 100 === $id; }
function get_post_status( $id ) { return 'publish'; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function current_time( $type, $gmt ) { return '2026-12-12 12:00:00'; }
function __( $s, $domain ) { return $s; }
function get_post( $id ) {
    return $GLOBALS['posts'][ $id ] ?? null;
}
class WP_Error {
    public function __construct( $code, $message ) {}
}
class TCV_Schema {
    public static function tables() {
        return array( 'proposals' => 'proposals', 'attributes' => 'attributes', 'product_att' => 'product_att' );
    }
}
class TestDB {
    public $rows = array();
    public $stored = array();
    public $last_error = '';
    public function prepare( $query, ...$args ) { return array( $query, $args ); }
    public function get_row( $q, $format ) {
        list( $sql, $args ) = $q;
        if ( 'attributes' === $args[0] ) {
            return array( 'id' => 60, 'tipo' => 'numero', 'unidad_base' => 'V', 'multiple' => 0 );
        }
        foreach ( $this->rows as $row ) {
            if ( false !== strpos( $sql, 'semantic_group=%s' ) ) {
                if ( $row['product_id'] === $args[1] && $row['semantic_group'] === $args[2] ) return $row;
            } elseif ( $row['id'] === $args[1] ) {
                return $row;
            }
        }
        return null;
    }
    public function get_var( $q ) {
        list( $sql, $args ) = $q;
        if ( 'product_att' === $args[0] ) return isset( $this->stored[ $args[1] ] ) ? 1 : null;
        return $this->rows[ $args[1] ]['state'] ?? null;
    }
    public function insert( $table, $data, $formats ) {
        $this->stored[ $data['product_id'] ] = $data;
        return 1;
    }
    public function update( $table, $data, $where, $formats, $where_formats ) {
        $this->rows[ $where['id'] ]['state'] = $data['state'];
        return 1;
    }
}
$root = dirname( __DIR__ );
if ( is_dir( $root . '/modules/vocabulary' ) ) $root .= '/modules/vocabulary';
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function remove_accents( $v ) { return $v; }
function sanitize_title( $v ) { return trim( strtolower( preg_replace( '/[^a-zA-Z0-9]+/', '-', $v ) ), '-' ); }
require $root . '/includes/class-tcv-extractor.php';
require $root . '/includes/class-tcv-classifier.php';
require $root . '/includes/class-tcv-classifier-bulk.php';
function expect( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: $message\n" ); exit( 1 ); }
}
$GLOBALS['posts'] = array(
    100 => (object) array( 'post_type' => 'product', 'post_title' => 'Taladro 18 V', 'post_excerpt' => 'Taladro', 'post_content' => 'Tensión: 18 V', 'post_modified_gmt' => '2026-12-12 11:00:00' ),
    101 => (object) array( 'post_type' => 'product', 'post_title' => 'Otro producto', 'post_excerpt' => '', 'post_content' => 'Tensión: 18 V', 'post_modified_gmt' => '2026-12-12 11:00:00' ),
);
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', (string) $v ) ); }
expect( 'all' === TCV_Classifier::sanitize_filters( array( 'coverage' => 'all' ) )['coverage'], 'unrestricted semantic coverage accepted' );
expect( TCV_Classifier::product_matches_filters( 100, array( 'coverage'=>'all','priority'=>'all' ) ), 'full classifier does not require missing semantic groups' );
$attr = array( 'attribute_id' => 60, 'attribute' => 'Tensión', 'value' => '18', 'unit' => 'V', 'confidence' => 0.95, 'source' => 'title' );
$item = array(
    'product_id' => 100, 'source_fingerprint' => TCV_Classifier::source_fingerprint( 100 ),
    'attributes' => array( $attr ),
    'labels' => array(
        array( 'group' => 'tipo', 'label' => 'Unknown', 'vocabulary_id' => 0, 'state' => 'review' ),
        array( 'group' => 'aplicacion', 'label' => 'Conflict', 'vocabulary_id' => 2, 'state' => 'review', 'evidence' => array( 'reason' => 'conflicts_with_existing_value' ) ),
    ),
);
$context = TCV_Extractor::context( array( 'title' => 'Example Commercial Deep Fryer, 3000 W 110 V', 'content' => '<ul><li>Capacity: 10 L</li><li>Material: Stainless steel</li><li>Tank length: 30 cm</li></ul>' ) );
$context['native_pairs'] = array( array( 'name' => 'Basket size', 'values' => array( '20 cm' ), 'single' => true ) );
$fields = TCV_Extractor::review_fields( $context );
expect( 'Deep fryer' === TCV_Extractor::review_identity( 'tipo', $context )['label'], 'identity independent of canonical master' );
expect( '3000' === $fields['potencia']['value'] && '110' === $fields['tension']['value'] && '10' === $fields['capacidad']['value'], 'discover explicit technical quantities without master' );
expect( 'Stainless steel' === $fields['material']['value'] && '30' === $fields['tank_length']['value'] && '20' === $fields['basket_size']['value'], 'discover named text and unknown technical fields' );
$accessory = TCV_Extractor::context( array( 'title' => 'Replacement filter for ice maker' ) );
expect( null === TCV_Extractor::review_identity( 'tipo', $accessory ), 'do not mistake compatible equipment for primary identity' );
$conflicting = TCV_Extractor::context( array( 'title' => 'Device 110 V', 'content' => 'Voltage: 220 V' ) );
expect( ! isset( TCV_Extractor::review_fields( $conflicting )['tension'] ), 'conflicting voltage evidence excluded' );
$new = array( 'group' => 'tipo', 'label' => 'Deep fryer', 'vocabulary_id' => 0, 'state' => 'review', 'new_term' => true, 'discovery_policy' => 'review_discovery_v1', 'discovery_hash' => str_repeat( 'a', 64 ) );
$new_attr = array( 'attribute_id' => 0, 'attribute' => 'Capacity', 'attribute_slug' => 'capacidad', 'attribute_type' => 'numero', 'new_attribute' => true, 'value' => '10', 'unit' => 'L', 'confidence' => 0.9, 'discovery_policy' => 'review_discovery_v1', 'discovery_hash' => str_repeat( 'a', 64 ) );
$novel = TCV_Classifier_Bulk::expected( array( 'labels' => array( $new ), 'attributes' => array( $new_attr ) ) );
expect( isset( $novel['tipo'], $novel[ TCV_Classifier::attribute_key( $new_attr ) ] ) && 'Capacity: 10 L' === $novel[ TCV_Classifier::attribute_key( $new_attr ) ]['label'], 'new discoveries eligible for explicit approval with unique keys and units' );
$expected = TCV_Classifier_Bulk::expected( $item );
expect( array_keys( $expected ) === array( 'attribute:60' ), 'exclude unresolved and conflicting labels' );
$decisions = TCV_Classifier_Bulk::proposal_decisions( $item );
expect( array_column( $decisions, 'reason' ) === array( 'missing_canonical_term', 'conflicts_with_existing_value', 'selected_by_approval_policy' ), 'export explains exact eligibility' );
$duplicate = $item;
$duplicate['attributes'] = array_fill( 0, 21, $attr );
$decisions = TCV_Classifier_Bulk::proposal_decisions( $duplicate );
expect( 1 === count( array_filter( $decisions, static function ( $d ) { return $d['eligible']; } ) ), 'duplicate and limit do not overcount eligible proposals' );
expect( 'attribute_review_limit' === end( $decisions )['reason'] && 'duplicate_proposal_key' === $decisions[2]['reason'], 'attribute cap and duplicate reasons are explicit' );
$proposal = $expected['attribute:60'];
$row = array( 'id' => 1, 'product_id' => 100, 'semantic_group' => 'attribute:60', 'active' => 1, 'state' => 'review', 'vocabulary_id' => 0, 'label' => 'Tensión: 18', 'payload_json' => wp_json_encode( $proposal ), 'confidence' => 0.95 );
expect( TCV_Classifier_Bulk::matches( $row, 100, 'attribute:60', $proposal ), 'exact report match' );
$changed = $row;
$changed['payload_json'] = str_replace( '"18"', '"12"', $changed['payload_json'] );
expect( ! TCV_Classifier_Bulk::matches( $changed, 100, 'attribute:60', $proposal ), 'changed evidence rejected' );
expect( ! TCV_Classifier_Bulk::matches( $row, 101, 'attribute:60', $proposal ), 'other product rejected' );
$wpdb = new TestDB();
$wpdb->rows[1] = $row;
$wpdb->rows[2] = array_merge( $row, array( 'id' => 2, 'product_id' => 101 ) );
$wpdb->rows[3] = array_merge( $row, array( 'id' => 3, 'semantic_group' => 'attribute:99' ) );
$old = $GLOBALS['posts'][100]->post_content;
$GLOBALS['posts'][100]->post_content = 'Tensión: 12 V';
expect( TCV_Classifier_Bulk::apply_product( $item )['skipped'] === 1 && ! $wpdb->stored, 'stale source skipped without writes' );
$GLOBALS['posts'][100]->post_content = $old;
$unauthorized = $item;
$unauthorized['product_id'] = 101;
$unauthorized['source_fingerprint'] = TCV_Classifier::source_fingerprint( 101 );
expect( TCV_Classifier_Bulk::apply_product( $unauthorized )['skipped'] === 1 && ! $wpdb->stored, 'per-product permission enforced' );
expect( TCV_Classifier_Bulk::apply_product( $item ) === array( 'applied' => 1, 'skipped' => 0, 'failed' => 0 ), 'canonical writer applies exact attribute' );
expect( 18.0 === $wpdb->stored[100]['valor_numero'] && 'V' === $wpdb->stored[100]['unidad'], 'canonical numeric value and unit preserved' );
expect( 'review' === $wpdb->rows[2]['state'] && 'review' === $wpdb->rows[3]['state'], 'outside report rows untouched' );
expect( TCV_Classifier_Bulk::apply_product( $item )['skipped'] === 1, 'idempotent retry' );
expect( $GLOBALS['posts'][100]->post_content === $old, 'original content untouched' );
expect( TCV_Classifier_Bulk::report_key( array( 1 ) ) !== TCV_Classifier_Bulk::report_key( array( 2 ) ), 'report nonce scope changes' );
echo "PASS: scoped bulk proposal approval, permissions, stale evidence, canonical writer, retry and unchanged content.\n";

