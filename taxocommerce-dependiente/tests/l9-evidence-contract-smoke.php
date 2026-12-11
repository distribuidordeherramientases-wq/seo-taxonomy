<?php
/** Independent L9 exam contract regression, without WordPress, network or database. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
require __DIR__ . '/l9-query-regression.php';
require dirname( __DIR__ ) . '/includes/class-tcd-intelligence.php';
if ( ! function_exists( 'absint' ) ) {
    function absint( $value ) { return abs( (int) $value ); }
}
function exam_expect( $condition, $message ) {
    if ( ! $condition ) throw new RuntimeException( $message );
}
function exam_facts( $title, $category, $brand = '', $attrs = array(), $type = '' ) {
    $out = array(
        'title'=>$title, 'categories_detail'=>array( array( 'taxonomy'=>'product_cat', 'name'=>$category ) ),
        'brands_detail'=>$brand ? array( array( 'name'=>$brand ) ) : array(),
        'features'=>array( 'attribute_labels'=>$attrs ),
    );
    if ( $type ) $out['vocabulary'] = array( 'tipo'=>array( array( 'label'=>$type ) ) );
    return $out;
}
function exam_need( $facts ) {
    return TaxoCommerce_Dependiente_Sources::l9_exam_need( $facts, $facts['title'] );
}
function exam_grade( $need, $facts ) {
    return TaxoCommerce_Dependiente_Sources::l9_candidate_verdict( $need, $facts );
}
function exam_result( $need, $verdicts ) {
    return TaxoCommerce_Dependiente_Sources::l9_exam_result( $need, $verdicts );
}
try {
    $source = exam_facts( 'Batería Makita 18 V y 5 Ah', 'Baterías', 'Makita', array( 'Tensión'=>array( '18 V' ), 'Capacidad'=>array( '5 Ah' ) ) );
    $need = exam_need( $source );
    exam_expect( $need['question_valid'] && 'requirements' === $need['scope'], 'Technical requirements are not identity' );
    exam_expect( false !== strpos( $need['query'], '18 V' ) && false !== strpos( $need['query'], '5 Ah' ), 'Every expressed requirement reaches the public question' );
    exam_expect( $need === exam_need( $source ), 'Deterministic frozen evidence' );
    $low = exam_facts( 'Batería Makita 18 V y 2 Ah', 'Baterías', 'Makita', array( 'Tensión'=>array( '18 V' ), 'Capacidad'=>array( '2 Ah' ) ) );
    $wrong_voltage = exam_facts( 'Batería Makita 12 V y 5 Ah', 'Baterías', 'Makita', array( 'Tensión'=>array( '12 V' ), 'Capacidad'=>array( '5 Ah' ) ) );
    $alternative = exam_facts( 'Batería Makita profesional 18V 5Ah', 'Baterías', 'Makita', array( 'Tensión'=>array( '18V' ), 'Capacidad'=>array( '5Ah' ) ) );
    $unknown = exam_facts( 'Batería Makita 18 V', 'Baterías', 'Makita', array( 'Tensión'=>array( '18 V' ) ) );
    $v = array( exam_grade( $need, $low ), exam_grade( $need, $wrong_voltage ), exam_grade( $need, $alternative ), exam_grade( $need, $unknown ) );
    exam_expect( array( 'does_not_match', 'does_not_match', 'matches', 'unknown' ) === array_column( $v, 'state' ), 'Reject wrong quantities, accept different product, preserve unknowns' );
    $result = exam_result( $need, $v );
    exam_expect( 'passed' === $result['exam_status'] && 3 === $result['rank'] && ! $result['top1'] && $result['top3'] && $result['top8'], 'Top ranks count only verified answers' );
    exam_expect( abs( $result['precision_verified'] - 1/3 ) < 0.00001 && 0.75 === $result['coverage'], 'Precision and coverage have independent denominators' );
    $pending = exam_result( $need, array( $v[0], $v[3] ) );
    exam_expect( ! $pending['evaluable'] && 'evaluation_unverifiable' === $pending['exam_status'], 'Unknowns are not failed exams' );
    exam_expect( 'retrieval_failed' === exam_result( $need, array( $v[0], $v[1] ) )['exam_status'], 'Only confirmed incompatible results fail' );
    exam_expect( 'retrieval_failed' === exam_result( $need, array() )['exam_status'], 'Valid question with no results fails' );
    $early_unknown = exam_result( $need, array( $v[3], $v[2] ) );
    exam_expect( 'unknown' === $early_unknown['top_status']['top1'] && 'matches' === $early_unknown['top_status']['top3'], 'Unverified earlier rank is not declared incorrect' );

    $family = exam_need( exam_facts( 'Taladro', 'Taladros' ) );
    exam_expect( 'family' === $family['scope'] && $family['question_valid'], 'Simple family exam' );
    $compatible_category = exam_facts( 'Taladro profesional', 'Herramientas eléctricas', '', array( 'Tipo'=>array( 'Taladro' ) ) );
    exam_expect( 'matches' === exam_grade( $family, $compatible_category )['state'], 'Equivalent native type with different category is accepted' );
    $accessory = exam_facts( 'Soporte para taladro', 'Taladros', '', array(), 'Taladros' );
    exam_expect( 'matches' !== exam_grade( $family, $accessory )['state'], 'Compatibility mention and taxonomy alone cannot approve accessory' );
    $bad = exam_need( exam_facts( 'Microscopio multidireccional', 'Tornillos de banco', '', array(), 'Tornillos de banco' ) );
    exam_expect( ! $bad['question_valid'] && ! exam_result( $bad, array() )['evaluable'], 'Contradictory family cannot penalize or approve learner' );

    $direct = exam_need( exam_facts( 'Taladro de 18 V', 'Taladros' ) );
    exam_expect( 'requirements' === $direct['scope'] && $direct['question_valid'], 'Unambiguous title measurement is a requirement' );
    exam_expect( 'matches' === exam_grade( $direct, exam_facts( 'Taladro de 18V', 'Taladros' ) )['state'], 'Equivalent typography accepted' );
    exam_expect( 'does_not_match' === exam_grade( $direct, exam_facts( 'Taladro de 12V', 'Taladros' ) )['state'], 'Explicit wrong quantity rejected' );
    exam_expect( 'unknown' === exam_grade( $direct, exam_facts( 'Taladro con cargador de 18V', 'Taladros' ) )['state'], 'Quantity of an accessory is not the requested magnitude' );
    $conflict = exam_need( exam_facts( 'Taladro de 18 V', 'Taladros', '', array( 'Tensión'=>array( '12 V' ) ) ) );
    exam_expect( ! $conflict['question_valid'], 'Conflicting or ambiguous quantity roles are excluded' );
    $range = exam_need( exam_facts( 'Llave de 10–24 mm', 'Llaves' ) );
    exam_expect( $range['question_valid'] && false !== strpos( $range['query'], '10–24 mm' ), 'Full range preserved without splitting or truncation' );
    exam_expect( 'matches' === exam_grade( $range, exam_facts( 'Llave de 10-24mm', 'Llaves' ) )['state'], 'Equivalent range typography accepted' );
    $ambiguous = exam_need( exam_facts( 'Llave de 10–24 mm con mango de 120 mm', 'Llaves' ) );
    exam_expect( $ambiguous['question_valid'] && 'family_only_fallback' === $ambiguous['exam_depth'] && 1 === count( $ambiguous['requirements'] ), 'Unlabelled multiple measurements are omitted explicitly, not invented' );

    // Real M12 #22 examples, reduced to their native source facts.
    $polipasto = exam_facts( 'VEVOR Mini Polipasto Manual de Palanca 0,5 T Polipasto de Cadena', 'Polipastos de palanca', 'VEVOR.ES', array(), 'Polipasto' );
    $polipasto['tags_detail'] = array( array( 'name'=>'carga máxima 0.5 T' ) );
    $p = exam_need( $polipasto );
    exam_expect( $p['question_valid'] && 'requirements' === $p['scope'] && false !== strpos( $p['query'], '0.5 T' ), 'Country-domain brand, prefix and corroborated load tag from #22' );
    $other = $polipasto;
    $other['title'] = 'VEVOR Polipasto Manual de Palanca 1 T';
    $other['tags_detail'] = array( array( 'name'=>'carga máxima 1 T' ) );
    exam_expect( 'does_not_match' === exam_grade( $p, $other )['state'], 'Different confirmed load fails technical question' );
    $vasos = exam_facts( 'VEVOR Juego de Vasos de Impacto 9,5 mm Juego de Vasos de Impacto Métricos 15 piezas 10-24 mm', 'Juego de Dados de Impacto', 'VEVOR.ES', array(), 'Juego de vasos de impacto' );
    $v_need = exam_need( $vasos );
    exam_expect( $v_need['question_valid'] && 'family_only_fallback' === $v_need['exam_depth'], 'Native category and title-backed Vocabulary synonym, #22' );
    $torno = exam_facts( 'Torno de Cerámica Eléctrico 280 mm 450W | Máquina de Alfarería Profesional con LCD', 'Tornos de alfarería y cerámica', '', array(), 'Tornos de alfarería y cerámica' );
    $t_need = exam_need( $torno );
    exam_expect( $t_need['question_valid'] && false !== strpos( $t_need['query'], 'Cerámica' ), 'Coordinated category preserves distinguishing title phrase, #22' );
    $gato = exam_need( exam_facts( 'Gato hidráulico de carretilla 2 toneladas para coche', 'Gato de Piso', 'TSX TOOL', array(), 'Gato para vehículo' ) );
    exam_expect( $gato['question_valid'] && 'matches' !== exam_grade( $gato, exam_facts( 'Gato para levantar estructuras', 'Gatos para estructuras' ) )['state'], 'Fallback does not equate unrelated product applications, #22' );
    $identity = exam_need( exam_facts( 'Taladro Makita DHP482Z', 'Taladros', 'Makita', array( 'Modelo'=>array( 'DHP482Z' ) ) ) );
    exam_expect( $identity['question_valid'] && 'identity' === $identity['scope'], 'Explicit corroborated model and brand create identity exam' );
    exam_expect( 'matches' === exam_grade( $identity, exam_facts( 'Taladro Makita DHP482Z', 'Taladros', 'Makita', array( 'Modelo'=>array( 'DHP482Z' ) ) ) )['state'], 'Same model verified without database ID' );
    exam_expect( 'does_not_match' === exam_grade( $identity, exam_facts( 'Taladro Makita DHP483Z', 'Taladros', 'Makita', array( 'Modelo'=>array( 'DHP483Z' ) ) ) )['state'], 'Different model cannot pass identity' );
    exam_expect( 'unknown' === exam_grade( $identity, exam_facts( 'Accesorio para Makita DHP482Z', 'Accesorios', 'Makita' ) )['state'], 'Compatibility mention does not verify model identity' );

    $metric = new ReflectionMethod( TaxoCommerce_Dependiente_Intelligence::class, 'record_l9_exam_metrics' );
    $metric->setAccessible( true );
    $report = array();
    $case = array_merge( $result, array( 'need_scope'=>'requirements' ) );
    $metric->invokeArgs( null, array( &$report, $case ) );
    exam_expect( 1 === $report['l9_status_counts']['passed'] && 0.75 === $report['l9_candidate_coverage'], 'Aggregated candidate evidence and coverage retained' );
    $is_pending = new ReflectionMethod( TaxoCommerce_Dependiente_Intelligence::class, 'exam_pending' );
    $is_pending->setAccessible( true );
    exam_expect( $is_pending->invoke( null, $pending ) && ! $is_pending->invoke( null, array( 'top8'=>false ) ), 'Pending semantics apply only to new contract, other lessons unchanged' );
    echo "PASS: L9 source-backed contracts, alternatives, identity, tri-state, ranges, provenance and metric denominators.\n";
} catch ( Throwable $error ) {
    fwrite( STDERR, 'FAIL L9 evidence contract: ' . $error->getMessage() . PHP_EOL );
    exit( 1 );
}
