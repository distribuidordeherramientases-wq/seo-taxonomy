<?php
/**
 * Search Console specialist: measured rows, coverage and bounded evidence.
 * No strategy or historical trend-series processing.
 */
defined( 'ABSPATH' ) || exit;

/** Compare actual equivalent adjacent windows, not just requested lengths. */
function taxocommerce_insights_search_coverage( array $data ) {
    $coverage = TaxoCommerce_Insights_Data_Quality::comparison_coverage( $data );
    $period = (array) ( $data['period'] ?? array() );
    $current = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['date_from'] ?? '', 'end' => $period['date_to'] ?? '' ) );
    $previous = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['previous_date_from'] ?? '', 'end' => $period['previous_date_to'] ?? '' ) );
    $equivalent = false;
    if ( $current && $previous ) {
        $start = new DateTimeImmutable( $current['start'] );
        $old_end = new DateTimeImmutable( $previous['end'] );
        $days = $start->diff( new DateTimeImmutable( $current['end'] ) )->days + 1;
        $old_days = ( new DateTimeImmutable( $previous['start'] ) )->diff( $old_end )->days + 1;
        $equivalent = $old_end->modify( '+1 day' )->format( 'Y-m-d' ) === $current['start']
            && $days === $old_days && $days === $coverage['current']['days_expected']
            && $old_days === $coverage['previous']['days_expected'];
    }
    $coverage['comparable'] = ! empty( $data['ready'] ) && ! empty( $coverage['comparable'] ) && $equivalent;
    $coverage['windows_equivalent'] = $equivalent;
    return $coverage;
}

/** A position must have observed impressions. Normalized query IDs are legacy IDs. */
function taxocommerce_insights_search_position_rows( array $rows ) {
    $observed = array();
    foreach ( $rows as $row ) {
        if ( ! empty( $row['query_hash'] ) && null !== TaxoCommerce_Insights_Data_Quality::gsc_metric( $row, 'position' ) ) {
            $observed[(string) $row['query_hash']] = $row;
        }
    }
    return $observed;
}

/** Reuse the established movement rule only for queries measured in both samples. */
function taxocommerce_insights_search_movement( array $current, array $previous, $comparable ) {
    $matched = array_intersect_key( $current, $previous );
    $old_matched = array_intersect_key( $previous, $current );
    $result = array(
        'state' => ! $comparable ? 'not_comparable' : ( $matched ? 'observed' : 'no_matched_positions' ),
        'matched_positions' => count( $matched ),
        'only_current_position_sample' => count( array_diff_key( $current, $previous ) ),
        'only_previous_position_sample' => count( array_diff_key( $previous, $current ) ),
        'movement' => null,
    );
    if ( $comparable && $matched ) {
        $movement = seo_analista_movement_snapshot( array_values( $matched ), array_values( $old_matched ) );
        // No inferred births, losses or threshold entries from absent rows.
        $result['movement'] = array_intersect_key( $movement, array_flip( array(
            'improved', 'stable', 'declined', 'entered_top100', 'entered_top50',
            'entered_top20', 'entered_top10', 'entered_top3', 'net_top100',
            'net_top50', 'net_top20', 'net_top10', 'net_top3',
        ) ) );
    }
    return $result;
}

function taxocommerce_insights_search_sample( array $rows, $kind, $limit ) {
    $sample = array();
    foreach ( $rows as $row ) {
        if ( count( $sample ) >= $limit ) {
            break;
        }
        if ( 'query' === $kind ) {
            $query = seo_analista_clean_query( $row['query_text'] ?? '' );
            if ( '' === $query ) {
                continue;
            }
            $item = array( 'query' => $query, 'intent_heuristic' => seo_analista_intent( $query ) );
        } else {
            $url = esc_url_raw( $row['page_url'] ?? '' );
            if ( '' === $url ) {
                continue;
            }
            $item = array( 'url' => $url );
        }
        $metrics = taxocommerce_insights_content_measurement( $row );
        unset( $metrics['available'] );
        $sample[] = $item + $metrics;
    }
    return $sample;
}

function taxocommerce_insights_search_snapshot( array $data, $days ) {
    $coverage = taxocommerce_insights_search_coverage( $data );
    $ready = ! empty( $data['ready'] );
    $current = (array) ( $data['current'] ?? array() );
    $previous = (array) ( $data['previous'] ?? array() );
    $metrics = array();
    foreach ( array( 'impressions', 'clicks', 'position', 'ctr', 'pages' ) as $metric ) {
        $metrics[$metric] = TaxoCommerce_Insights_Data_Quality::metric_comparison(
            $ready ? TaxoCommerce_Insights_Data_Quality::gsc_metric( $current, $metric ) : null,
            $ready ? TaxoCommerce_Insights_Data_Quality::gsc_metric( $previous, $metric ) : null,
            $coverage['comparable'],
            ! $ready ? 'unavailable' : ( $coverage['current']['complete'] ? 'measured' : 'incomplete' ),
            ! $ready ? 'unavailable' : ( $coverage['previous']['complete'] ? 'measured' : 'incomplete' )
        );
    }
    $queries = $ready ? (array) ( $data['queries'] ?? array() ) : array();
    $old_queries = $ready ? (array) ( $data['previous_queries'] ?? array() ) : array();
    $pages = $ready ? (array) ( $data['pages'] ?? array() ) : array();
    $old_pages = $ready ? (array) ( $data['previous_pages'] ?? array() ) : array();
    $observed = taxocommerce_insights_search_position_rows( $queries );
    $old_observed = taxocommerce_insights_search_position_rows( $old_queries );
    return array(
        'kind' => 'search_console_evidence',
        'period_days' => absint( $days ),
        'period' => (array) ( $data['period'] ?? array() ),
        'gsc_ready' => $ready,
        'property_fingerprint' => $data['property_fingerprint'] ?? null,
        'gsc_property_coverage' => $coverage,
        'metric_sources' => array( 'current' => $current['source'] ?? null, 'previous' => $previous['source'] ?? null ),
        'metrics' => $metrics,
        'scope' => array(
            'query_rows_limit_per_period' => 10000, 'page_rows_limit_per_period' => 3000,
            'query_rows_current' => $ready ? count( $queries ) : null,
            'query_rows_previous' => $ready ? count( $old_queries ) : null,
            'page_rows_current' => $ready ? count( $pages ) : null,
            'page_rows_previous' => $ready ? count( $old_pages ) : null,
            'position_rows_current' => $ready ? count( $observed ) : null,
            'position_rows_previous' => $ready ? count( $old_observed ) : null,
            'query_export_limit' => 40, 'page_export_limit' => 40,
            'samples_are_exhaustive' => false,
            'query_identity' => 'legacy_cleaned_normalized_query',
            'page_type_method' => 'legacy_url_path_heuristic',
            'page_type_queries_are_sum_of_page_counts' => true,
        ),
        'distribution' => array(
            'current' => $observed ? seo_analista_distribution( array_values( $observed ) ) : null,
            'previous' => $old_observed ? seo_analista_distribution( array_values( $old_observed ) ) : null,
        ),
        'query_movement' => taxocommerce_insights_search_movement( $observed, $old_observed, $coverage['comparable'] ),
        'page_types' => $pages ? seo_analista_page_type_summary( $pages ) : array(),
        'query_sample' => taxocommerce_insights_search_sample( $queries, 'query', 40 ),
        'page_sample' => taxocommerce_insights_search_sample( $pages, 'page', 40 ),
    );
}

function taxocommerce_insights_search_build( $days ) {
    return taxocommerce_insights_search_snapshot( seo_analista_get_data( $days, true ), $days );
}

/** Shared table rendering; all content is escaped, no calculation/collection. */
function taxocommerce_insights_search_table( $title, array $headers, array $rows ) {
    echo '<section class="seo-analista-section"><h2>' . esc_html( $title ) . '</h2><div class="seo-analista-table-wrap"><table class="widefat striped"><thead><tr>';
    foreach ( $headers as $label ) {
        echo '<th scope="col">' . esc_html( $label ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( $rows as $row ) {
        echo '<tr>';
        foreach ( $row as $value ) {
            echo '<td>' . esc_html( $value ) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
}

function taxocommerce_insights_search_render( array $report ) {
    if ( empty( $report['gsc_ready'] ) ) {
        echo '<p>' . esc_html__( 'Search Console no tiene datos utilizables para este periodo.', 'taxocommerce-google-bing' ) . '</p>';
        return;
    }
    $period = $report['period'];
    echo '<p>' . esc_html( ( $period['date_from'] ?? '—' ) . ' / ' . ( $period['date_to'] ?? '—' ) . ' · ' . ( $period['previous_date_from'] ?? '—' ) . ' / ' . ( $period['previous_date_to'] ?? '—' ) ) . '</p>';
    if ( empty( $report['gsc_property_coverage']['comparable'] ) ) {
        echo '<p>' . esc_html__( 'Periodos incompletos o incompatibles. No se calculan variaciones.', 'taxocommerce-google-bing' ) . '</p>';
    }
    $labels = array( 'impressions' => __( 'Impresiones', 'taxocommerce-google-bing' ), 'clicks' => __( 'Clics', 'taxocommerce-google-bing' ), 'position' => __( 'Posición media', 'taxocommerce-google-bing' ), 'ctr' => __( 'CTR', 'taxocommerce-google-bing' ), 'pages' => __( 'Páginas según la fuente', 'taxocommerce-google-bing' ) );
    $rows = array();
    foreach ( $labels as $metric => $label ) {
        $comparison = $report['metrics'][$metric];
        $factor = 'ctr' === $metric ? 100 : 1;
        $decimals = 'ctr' === $metric ? 2 : ( 'position' === $metric ? 1 : 0 );
        $format = static function ( $value ) use ( $factor, $decimals ) {
            return null === $value ? '—' : taxocommerce_insights_content_number( $value * $factor, $decimals );
        };
        $change = $comparison['comparison'];
        $rows[] = array( $label, $format( $comparison['current']['value'] ), $format( $comparison['previous']['value'] ),
            $format( $change['absolute_change'] ),
            null === $change['percent_change'] ? '—' : number_format_i18n( $change['percent_change'], 1 ) . '%',
            'zero_baseline' === $change['status'] ? __( 'Base anterior cero', 'taxocommerce-google-bing' ) : ( 'valid' === $change['status'] ? __( 'Comparable', 'taxocommerce-google-bing' ) : __( 'No comparable', 'taxocommerce-google-bing' ) ),
        );
    }
    echo '<p>' . esc_html__( 'CTR en porcentaje; su diferencia absoluta se expresa en puntos porcentuales. Las consultas y páginas recuperadas son muestras limitadas, no totales exhaustivos.', 'taxocommerce-google-bing' ) . '</p>';
    taxocommerce_insights_search_table( __( 'Métricas de Search Console', 'taxocommerce-google-bing' ), array( __( 'Métrica', 'taxocommerce-google-bing' ), __( 'Actual', 'taxocommerce-google-bing' ), __( 'Anterior', 'taxocommerce-google-bing' ), __( 'Variación absoluta', 'taxocommerce-google-bing' ), __( 'Variación relativa', 'taxocommerce-google-bing' ), __( 'Comparación', 'taxocommerce-google-bing' ) ), $rows );
    $scope = $report['scope'];
    taxocommerce_insights_search_table( __( 'Cobertura de las muestras', 'taxocommerce-google-bing' ), array( __( 'Muestra', 'taxocommerce-google-bing' ), __( 'Actual', 'taxocommerce-google-bing' ), __( 'Anterior', 'taxocommerce-google-bing' ) ), array(
        array( __( 'Consultas normalizadas', 'taxocommerce-google-bing' ), taxocommerce_insights_content_number( $scope['query_rows_current'] ), taxocommerce_insights_content_number( $scope['query_rows_previous'] ) ),
        array( __( 'Páginas recuperadas', 'taxocommerce-google-bing' ), taxocommerce_insights_content_number( $scope['page_rows_current'] ), taxocommerce_insights_content_number( $scope['page_rows_previous'] ) ),
        array( __( 'Consultas con posición observada', 'taxocommerce-google-bing' ), taxocommerce_insights_content_number( $scope['position_rows_current'] ), taxocommerce_insights_content_number( $scope['position_rows_previous'] ) ),
    ) );
    $rows = array();
    foreach ( array( 'top3' => '1–3', 'top10' => '4–10', 'top20' => '11–20', 'top50' => '21–50', 'top100' => '51–100', 'outside' => '>100' ) as $key => $label ) {
        $rows[] = array( $label, taxocommerce_insights_content_number( $report['distribution']['current'][$key] ?? null ), taxocommerce_insights_content_number( $report['distribution']['previous'][$key] ?? null ) );
    }
    taxocommerce_insights_search_table( __( 'Distribución de posiciones observadas', 'taxocommerce-google-bing' ), array( __( 'Posición', 'taxocommerce-google-bing' ), __( 'Actual', 'taxocommerce-google-bing' ), __( 'Anterior', 'taxocommerce-google-bing' ) ), $rows );
    $movement = $report['query_movement'];
    echo '<p>' . esc_html__( 'El movimiento solo compara consultas normalizadas con posición observada en ambos periodos. Una ausencia en la muestra no demuestra una alta o una pérdida real.', 'taxocommerce-google-bing' ) . '</p>';
    $rows = array();
    foreach ( array( 'matched_positions' => __( 'Consultas coincidentes', 'taxocommerce-google-bing' ), 'only_current_position_sample' => __( 'Solo en muestra actual de posiciones', 'taxocommerce-google-bing' ), 'only_previous_position_sample' => __( 'Solo en muestra anterior de posiciones', 'taxocommerce-google-bing' ) ) as $key => $label ) {
        $rows[] = array( $label, taxocommerce_insights_content_number( $movement[$key] ) );
    }
    foreach ( array( 'improved' => __( 'Subieron', 'taxocommerce-google-bing' ), 'stable' => __( 'Estables', 'taxocommerce-google-bing' ), 'declined' => __( 'Bajaron', 'taxocommerce-google-bing' ), 'net_top50' => __( 'Saldo Top 50 (coincidentes)', 'taxocommerce-google-bing' ), 'net_top10' => __( 'Saldo Top 10 (coincidentes)', 'taxocommerce-google-bing' ) ) as $key => $label ) {
        $rows[] = array( $label, taxocommerce_insights_content_number( $movement['movement'][$key] ?? null ) );
    }
    taxocommerce_insights_search_table( __( 'Movimiento de consultas', 'taxocommerce-google-bing' ), array( __( 'Indicador', 'taxocommerce-google-bing' ), __( 'Consultas', 'taxocommerce-google-bing' ) ), $rows );
    $rows = array();
    foreach ( $report['page_types'] as $type => $row ) {
        $rows[] = array( $type, taxocommerce_insights_content_number( $row['pages'] ?? null ), taxocommerce_insights_content_number( $row['impressions'] ?? null ), taxocommerce_insights_content_number( $row['clicks'] ?? null ), taxocommerce_insights_content_number( $row['queries'] ?? null ) );
    }
    echo '<p>' . esc_html__( 'La clasificación por ruta de URL es heurística; la suma de consultas por página no equivale a consultas únicas.', 'taxocommerce-google-bing' ) . '</p>';
    taxocommerce_insights_search_table( __( 'Visibilidad por tipo de URL', 'taxocommerce-google-bing' ), array( __( 'Tipo', 'taxocommerce-google-bing' ), __( 'Páginas', 'taxocommerce-google-bing' ), __( 'Impresiones', 'taxocommerce-google-bing' ), __( 'Clics', 'taxocommerce-google-bing' ), __( 'Suma de consultas por página', 'taxocommerce-google-bing' ) ), $rows );
    $rows = array();
    foreach ( $report['query_sample'] as $row ) {
        $rows[] = array( $row['query'], taxocommerce_insights_content_number( $row['impressions'] ), taxocommerce_insights_content_number( $row['clicks'] ), taxocommerce_insights_content_number( $row['position'], 1 ), $row['intent_heuristic'] );
    }
    taxocommerce_insights_search_table( __( 'Consultas principales', 'taxocommerce-google-bing' ), array( __( 'Consulta', 'taxocommerce-google-bing' ), __( 'Impresiones', 'taxocommerce-google-bing' ), __( 'Clics', 'taxocommerce-google-bing' ), __( 'Posición', 'taxocommerce-google-bing' ), __( 'Intención heurística', 'taxocommerce-google-bing' ) ), $rows );
}
