<?php
/**
 * Structure evidence, using the existing scoped entity collector.
 */
defined( 'ABSPATH' ) || exit;

/** Preserve architecture-rule evidence without producing execution tasks. */
function taxocommerce_insights_structure_findings( array $architecture ) {
    $labels = array(
        'MOVER_CATEGORIA_HUB' => 'family_alignment',
        'CREAR_HUB_SECUNDARIO' => 'mixed_secondary_families',
        'CREAR_HUB_PRIMARIO' => 'multiple_primary_families',
        'CREAR_CLUSTER' => 'multiple_commercial_domains',
        'EVALUAR_NUEVO_CLUSTER' => 'multiple_commercial_domains',
    );
    $findings = array();
    foreach ( array_slice( (array) ( $architecture['recommendations'] ?? array() ), 0, 80 ) as $row ) {
        $entity = (array) ( $row['entity'] ?? array() );
        $catalog = (array) ( $row['catalog'] ?? array() );
        $findings[] = array(
            'signal' => $labels[$row['action'] ?? ''] ?? 'architecture_review',
            'topic' => sanitize_text_field( $row['topic'] ?? '' ),
            'entity' => array(
                'type' => sanitize_key( $entity['type'] ?? '' ),
                'id' => absint( $entity['id'] ?? 0 ),
                'url' => esc_url_raw( $entity['url'] ?? '' ),
                'edit_url' => esc_url_raw( $entity['edit_url'] ?? '' ),
            ),
            'category_product_count_sum' => isset( $catalog['products'] ) ? absint( $catalog['products'] ) : null,
            'evidence' => array_values( array_map( 'sanitize_text_field', (array) ( $row['evidence'] ?? array() ) ) ),
            'heuristic' => true,
        );
    }
    return $findings;
}

function taxocommerce_insights_structure_build( $days ) {
    $context = array();
    $rows = seo_analista_content_work( $days, 140, $context, 'structure' );
    $report = taxocommerce_insights_content_snapshot( $rows, $context, $days, 'structure' );
    $relations = ! empty( $context['relations_available'] );
    // Standard WooCommerce does not require the optional hierarchy.
    $architecture = $relations && function_exists( 'seo_analista_architecture_advice' )
        ? seo_analista_architecture_advice( $days, 80 ) : array();
    $report['architecture'] = array(
        'category_state' => $context['category_state'] ?? 'unavailable',
        'optional_relations_available' => $relations,
        'heuristics_available' => ! empty( $architecture['available'] ),
        'summary' => array(
            'gpc_rows' => isset( $architecture['summary']['gpc_rows'] ) ? (int) $architecture['summary']['gpc_rows'] : null,
            'gpc_products' => isset( $architecture['summary']['gpc_products'] ) ? (int) $architecture['summary']['gpc_products'] : null,
        ),
        'findings' => taxocommerce_insights_structure_findings( $architecture ),
        'finding_limit' => 80,
        'display_limit' => 60,
        'limitations' => array( 'heuristic_family_matching_not_verified_identity', 'category_product_counts_can_overlap', 'legacy_architecture_cache_may_be_reused' ),
    );
    return $report;
}

function taxocommerce_insights_structure_render( array $report ) {
    taxocommerce_insights_content_render( $report );
    $architecture = $report['architecture'];
    echo '<section class="seo-analista-section"><h2>' . esc_html__( 'Señales de arquitectura comercial', 'taxocommerce-google-bing' ) . '</h2>';
    echo '<p>' . esc_html__( 'Las relaciones avanzadas son opcionales. Las coincidencias de familias son heurísticas, no instrucciones para crear o mover nodos. Los recuentos de categorías pueden compartir productos.', 'taxocommerce-google-bing' ) . '</p>';
    if ( 'observed' !== ( $architecture['category_state'] ?? 'unavailable' ) ) {
        echo '<p>' . esc_html__( 'No se ha podido observar la taxonomía de categorías de WooCommerce.', 'taxocommerce-google-bing' ) . '</p>';
    }
    if ( empty( $architecture['heuristics_available'] ) ) {
        echo '<p>' . esc_html__( 'Análisis de relaciones avanzadas no disponible. No es un requisito de WooCommerce.', 'taxocommerce-google-bing' ) . '</p></section>';
        return;
    }
    $findings = $architecture['findings'];
    echo '<p>' . esc_html__( 'Señales exportadas', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( count( $findings ) ) ) . ' · ' . esc_html__( 'Mostradas', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( min( 60, count( $findings ) ) ) ) . '</p>';
    $labels = array(
        'family_alignment' => __( 'Correspondencia de familia', 'taxocommerce-google-bing' ),
        'mixed_secondary_families' => __( 'Familias secundarias mezcladas', 'taxocommerce-google-bing' ),
        'multiple_primary_families' => __( 'Varias familias comerciales', 'taxocommerce-google-bing' ),
        'multiple_commercial_domains' => __( 'Varios dominios comerciales', 'taxocommerce-google-bing' ),
        'architecture_review' => __( 'Señal estructural', 'taxocommerce-google-bing' ),
    );
    echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Entidad', 'taxocommerce-google-bing' ) . '</th><th scope="col">' . esc_html__( 'Señal', 'taxocommerce-google-bing' ) . '</th><th scope="col">' . esc_html__( 'Evidencia', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
    foreach ( array_slice( $findings, 0, 60 ) as $finding ) {
        echo '<tr><td>' . esc_html( $finding['topic'] ) . '</td><td>' . esc_html( $labels[$finding['signal']] ?? $labels['architecture_review'] ) . '</td><td>' . esc_html( implode( ' · ', $finding['evidence'] ) ) . '</td></tr>';
    }
    echo '</tbody></table></section>';
}
