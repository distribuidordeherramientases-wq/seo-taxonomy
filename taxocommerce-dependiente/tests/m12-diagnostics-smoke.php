<?php
/** M12 diagnostics must work on historical payloads without rerunning training. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
function __( $s, $domain = '' ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $v ) ); }
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function remove_accents( $v ) { return $v; }
function get_bloginfo( $v ) { return 'UTF-8'; }
function check_diagnosis( $value, $message ) { if ( ! $value ) throw new RuntimeException( $message ); }
require dirname( __DIR__ ) . '/includes/class-tcd-intelligence.php';
require dirname( __DIR__ ) . '/includes/class-tcd-m12-diagnostics.php';

// No database object is supplied: live search, writes or a new training run
// would fail immediately. Existing M12 0.3.49 payload shape is the fixture.
$product = array(
    'lesson' => 9, 'source_type' => 'product', 'source_id' => 32, 'title' => 'Cordless drill 18 V',
    'facts' => array(
        'sku' => 'D32', 'categories' => array( 'product_cat' => array( 7 ) ),
        'short_description' => 'Drills wood and metal.',
        'features' => array( 'attribute_labels' => array( 'voltage' => array( '18 V' ) ) ),
        'vocabulary' => array(), 'customer_need' => 'Drill 18 V',
    ),
);
$features = $product; $features['lesson'] = 4;
$case = array(
    'source_id' => 32, 'query' => 'Drill 18 V', 'need_scope' => 'product', 'rank' => 0,
    'exact_rank' => 0, 'family_rank' => 0, 'top8' => false,
    'observed_ids' => array( 33 ), 'observed' => array( array( 'id' => 33, 'title' => 'Equivalent drill' ) ),
);
$phase = array( 'passed' => false, 'threshold' => 88, 'ratio' => 0, 'evaluated' => 1, 'cases' => array( $case ) );
$payload = array( 'items' => array( $features, $product ), 'report' => array( 'phases' => array( 9 => $phase, 10 => $phase ) ) );
$row = array( 'id' => 91, 'source_id' => 32, 'source_type' => 'product', 'title' => $product['title'], 'status' => 'failed', 'reason' => 'quality_gate_failed', 'payload_json' => wp_json_encode( $payload ) );
try {
    $out = TaxoCommerce_Dependiente_M12_Diagnostics::describe( $row );
    check_diagnosis( ! $out['editor_review'] && 'technical_review' === $out['responsibility'], 'A product without optional Vocabulary is not assigned to editors for a ranking miss' );
    check_diagnosis( 2 === count( $out['failed_phases'] ) && 9 === $out['failed_phases'][0]['lesson'], 'Keep failed phases and integrated regression separately' );
    check_diagnosis( $case === $out['failed_phases'][0]['cases'][0], 'Preserve the exact stored query, expected ID, rank and alternatives' );
    check_diagnosis( false !== strpos( $out['diagnosis'], 'equivalent alternatives' ), 'Specific query can admit equivalent products' );

    $missing = $payload;
    foreach ( $missing['items'] as &$item ) {
        $item['facts']['categories'] = array();
        $item['facts']['short_description'] = '';
        $item['facts']['features'] = array();
    }
    unset( $item );
    $r = $row; $r['payload_json'] = wp_json_encode( $missing );
    $out = TaxoCommerce_Dependiente_M12_Diagnostics::describe( $r );
    check_diagnosis( $out['editor_review'] && 'editor_and_technical_review' === $out['responsibility'], 'Real source gaps are editorial review suggestions, not proven ranking causes' );
    $codes = array_column( $out['observations'], 'code' );
    check_diagnosis( in_array( 'sin_categoria_producto', $codes, true ) && in_array( 'sin_senales_diferenciadoras', $codes, true ), 'Concrete missing fields' );
    check_diagnosis( count( $codes ) === count( array_unique( $codes ) ), 'One observation per issue, not duplicate L2/L4/L9 rows' );
    check_diagnosis( ! in_array( 'sin_tipo', $codes, true ) && ! in_array( 'sin_rol', $codes, true ), 'Do not demand optional Vocabulary on a standalone installation' );

    $r['status'] = 'deferred'; $r['reason'] = 'source_changed_during_run';
    $out = TaxoCommerce_Dependiente_M12_Diagnostics::describe( $r );
    check_diagnosis( ! $out['editor_review'] && 'deferred' === $out['responsibility'], 'A changed source is not an editorial failure' );
    $r['status'] = 'failed'; $r['payload_json'] = '{bad';
    $out = TaxoCommerce_Dependiente_M12_Diagnostics::describe( $r );
    check_diagnosis( ! $out['editor_review'] && 'technical_review' === $out['responsibility'], 'Missing legacy evidence does not invent a source defect' );

    $csv = TaxoCommerce_Dependiente_M12_Diagnostics::csv_line( array( '=1+2', ' +cmd', '@SUM(1)', "-5", "a,b", 'a"b', "line\nbreak" ) );
    check_diagnosis( 0 === strpos( $csv, "\"'=1+2\",\"' +cmd\",\"'@SUM(1)\",\"'-5\"," ), 'Neutralize formulas and leading whitespace' );
    check_diagnosis( false !== strpos( $csv, '"a,b","a""b"' ), 'Correct RFC 4180 quoting' );
    check_diagnosis( "\r\n" === substr( $csv, -2 ), 'CSV line ending' );
    echo "PASS: historical M12 evidence, source/technical responsibility, optional integrations, deferred/corrupt items, deduplication and CSV safety.\n";
} catch ( Throwable $error ) {
    fwrite( STDERR, 'FAIL M12 diagnostics: ' . $error->getMessage() . PHP_EOL ); exit( 1 );
}
