<?php
/**
 * Evidence-only Content report. The legacy decision engine retains its contract.
 */
defined( 'ABSPATH' ) || exit;

/** Read only the local page evidence needed by this report. */
function taxocommerce_insights_content_gsc_data( $days ) {
    $data = array( 'ready' => false, 'period' => array(), 'current' => array(), 'previous' => array(), 'pages' => array(), 'previous_pages' => array() );
    if ( ! seo_analista_is_ready() ) {
        return $data;
    }
    $property = seo_analista_resolve_property_id();
    $period = seo_analista_period( $property, $days );
    if ( ! $period ) {
        return $data;
    }
    $data['ready'] = true;
    $data['period'] = $period;
    $data['current'] = seo_analista_period_metrics( $property, $period['date_from'], $period['date_to'] );
    $data['previous'] = seo_analista_period_metrics( $property, $period['previous_date_from'], $period['previous_date_to'] );
    $data['pages'] = seo_analista_page_rows( $property, $period['date_from'], $period['date_to'], 3000 );
    $data['previous_pages'] = seo_analista_page_rows( $property, $period['previous_date_from'], $period['previous_date_to'], 3000 );
    return $data;
}

/** Do not merge different hosts, protocols, paths or query-string variants. */
function taxocommerce_insights_content_url_key( $url ) {
    $parts = wp_parse_url( (string) $url );
    $home = wp_parse_url( home_url( '/' ) );
    if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $home['host'] )
        || strtolower( $parts['host'] ) !== strtolower( $home['host'] )
        || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null )
        || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true )
        || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
        return '';
    }
    return strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] )
        . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' )
        . ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
}

function taxocommerce_insights_content_page_maps( array $data ) {
    $maps = array();
    foreach ( array( 'pages', 'previous_pages' ) as $field ) {
        $map = array();
        foreach ( (array) ( $data[$field] ?? array() ) as $row ) {
            $key = taxocommerce_insights_content_url_key( $row['page_url'] ?? '' );
            if ( '' !== $key ) {
                $map[$key] = $row;
            }
        }
        $maps[] = $map;
    }
    return $maps;
}

/** Unknown is null, not zero. CTR is a ratio. */
function taxocommerce_insights_content_measurement( array $row ) {
    $result = array();
    foreach ( array( 'impressions', 'clicks', 'ctr', 'position', 'queries' ) as $field ) {
        $result[$field] = TaxoCommerce_Insights_Data_Quality::gsc_metric( $row, $field );
    }
    $result['available'] = null !== $result['impressions'];
    return $result;
}

/** Build a bounded snapshot from the collector's existing maps. */
function taxocommerce_insights_content_context( array $data, array $rows, array $current, array $previous, array $query_map, $vocabulary_available, $scope = 'content' ) {
    $counts = taxocommerce_insights_entity_counts( $scope );
    foreach ( $rows as $row ) {
        $type = $row['entity']['type'] ?? '';
        if ( isset( $counts[$type] ) ) {
            ++$counts[$type];
        }
    }
    $coverage = TaxoCommerce_Insights_Data_Quality::comparison_coverage( $data );
    $observations = array();
    foreach ( array_slice( $rows, 0, 250 ) as $row ) {
        $url = (string) ( $row['entity']['url'] ?? '' );
        $key = taxocommerce_insights_content_url_key( $url );
        if ( '' === $key ) {
            continue;
        }
        $now = taxocommerce_insights_content_measurement( (array) ( $current[$key] ?? array() ) );
        $old = taxocommerce_insights_content_measurement( (array) ( $previous[$key] ?? array() ) );
        $current_status = empty( $data['ready'] ) ? 'unavailable'
            : ( empty( $coverage['current']['complete'] ) ? 'incomplete' : ( isset( $current[$key] ) ? 'measured' : 'not_observed' ) );
        $previous_status = empty( $data['ready'] ) ? 'unavailable'
            : ( empty( $coverage['previous']['complete'] ) ? 'incomplete' : ( isset( $previous[$key] ) ? 'measured' : 'not_observed' ) );
        $comparison = TaxoCommerce_Insights_Data_Quality::metric_comparison(
            $now['impressions'], $old['impressions'], ! empty( $coverage['comparable'] ), $current_status, $previous_status
        );
        $change = $comparison['comparison'];
        $comparable = in_array( $change['status'], array( 'valid', 'zero_baseline' ), true );
        $sample = array();
        $observed_queries = 0;
        foreach ( (array) ( $query_map[seo_analista_path_key( $url )] ?? array() ) as $query ) {
            if ( $key !== taxocommerce_insights_content_url_key( $query['page_url'] ?? '' ) || empty( $query['query_text'] ) ) {
                continue;
            }
            ++$observed_queries;
            if ( count( $sample ) >= 8 ) {
                continue;
            }
            $metrics = taxocommerce_insights_content_measurement( $query );
            unset( $metrics['available'], $metrics['queries'] );
            $sample[] = array( 'query' => sanitize_text_field( $query['query_text'] ) ) + $metrics;
        }
        $observations[$key] = array(
            'current' => $now,
            'previous' => $old,
            'comparison_available' => $comparable,
            'impressions_delta' => $change['absolute_change'],
            'impressions_growth_pct' => $change['percent_change'],
            'impressions_comparison' => $comparison,
            'observed_query_rows' => $observed_queries,
            'query_sample' => $sample,
        );
    }
    return array(
        'gsc_ready' => ! empty( $data['ready'] ),
        'period' => array_intersect_key( (array) ( $data['period'] ?? array() ), array_flip( array( 'days', 'date_from', 'date_to', 'previous_date_from', 'previous_date_to' ) ) ),
        'coverage' => $coverage,
        'page_rows_current' => count( (array) ( $data['pages'] ?? array() ) ),
        'page_rows_previous' => count( (array) ( $data['previous_pages'] ?? array() ) ),
        'vocabulary_available' => (bool) $vocabulary_available,
        'candidate_counts' => $counts,
        'observations' => $observations,
    );
}

function taxocommerce_insights_entity_counts( $scope ) {
    return 'structure' === $scope
        ? array( 'category' => 0, 'cluster' => 0, 'hub_primary' => 0, 'hub_secondary' => 0 )
        : array( 'post' => 0, 'page' => 0, 'landing' => 0, 'product' => 0 );
}

function taxocommerce_insights_content_snapshot( array $rows, array $context, $days, $scope = 'content' ) {
    $items = array();
    $counts = taxocommerce_insights_entity_counts( $scope );
    $flagged = 0;
    $structure = 'structure' === $scope;
    $export_limit = $structure ? 140 : 120;
    $display_limit = $structure ? 70 : 60;
    foreach ( $rows as $row ) {
        $entity = (array) ( $row['entity'] ?? array() );
        $type = $entity['type'] ?? '';
        if ( ! isset( $counts[$type] ) ) {
            continue;
        }
        if ( count( $items ) >= $export_limit ) {
            break;
        }
        ++$counts[$type];
        $key = taxocommerce_insights_content_url_key( $entity['url'] ?? '' );
        $issues = array_values( array_map( 'sanitize_text_field', (array) ( $row['issues'] ?? array() ) ) );
        if ( $issues ) {
            ++$flagged;
        }
        $content = (array) ( $row['content'] ?? array() );
        if ( empty( $context['vocabulary_available'] ) ) {
            $content['vocabulary_count'] = null;
        }
        $items[] = array(
            'entity' => array(
                'id' => absint( $entity['id'] ?? 0 ),
                'type' => $type,
                'title' => sanitize_text_field( $entity['title'] ?? '' ),
                'url' => esc_url_raw( $entity['url'] ?? '' ),
                'edit_url' => esc_url_raw( $entity['edit_url'] ?? '' ),
            ),
            'modified_at' => sanitize_text_field( $row['content_modified_at'] ?? '' ),
            'content' => $content,
            'seo_meta' => (array) ( $row['seo_meta'] ?? array() ),
            'editorial_signals' => $issues,
            'search_console' => $context['observations'][$key] ?? array(),
        );
    }
    return array(
        'kind' => $structure ? 'structure_evidence' : 'content_evidence',
        'period_days' => absint( $days ),
        'period' => (array) ( $context['period'] ?? array() ),
        'gsc_ready' => ! empty( $context['gsc_ready'] ),
        'gsc_property_coverage' => (array) ( $context['coverage'] ?? array() ),
        'vocabulary_available' => ! empty( $context['vocabulary_available'] ),
        'scope' => array(
            'selection' => $structure ? 'woocommerce_categories_and_published_optional_structural_pages' : 'published_editorial_and_products_with_observed_current_local_url',
            'order' => 'current_impressions_desc_then_id',
            'page_row_limit_per_period' => 3000,
            'page_rows_current' => (int) ( $context['page_rows_current'] ?? 0 ),
            'page_rows_previous' => (int) ( $context['page_rows_previous'] ?? 0 ),
            'query_page_row_limit' => 40000,
            'query_sample_limit_per_url' => 8,
            'query_sample_is_exhaustive' => false,
            'candidate_counts' => (array) ( $context['candidate_counts'] ?? array() ),
            'candidate_total' => array_sum( (array) ( $context['candidate_counts'] ?? array() ) ),
            'export_limit' => $export_limit,
            'exported' => count( $items ),
            'display_limit' => $display_limit,
            'displayed' => min( $display_limit, count( $items ) ),
            'editorial_signals_are_heuristic' => true,
            'seo_meta_is_local_snapshot_not_live_html' => true,
        ),
        'summary' => array( 'types' => $counts, 'with_editorial_signals' => $flagged ),
        'items' => $items,
    );
}

function taxocommerce_insights_content_build( $days ) {
    $context = array();
    $rows = seo_analista_content_work( $days, 120, $context );
    return taxocommerce_insights_content_snapshot( $rows, $context, $days );
}

function taxocommerce_insights_content_number( $value, $decimals = 0 ) {
    return null === $value ? '—' : number_format_i18n( (float) $value, $decimals );
}

/** Render the same snapshot that will be saved in the specialist JSON. */
function taxocommerce_insights_content_render( array $report ) {
    $scope = $report['scope'];
    $counts = $report['summary']['types'];
    $period = $report['period'];
    $structure = 'structure_evidence' === ( $report['kind'] ?? '' );
    echo '<section class="seo-analista-section"><h2>' . esc_html( $structure ? __( 'Estructura', 'taxocommerce-google-bing' ) : __( 'Contenido', 'taxocommerce-google-bing' ) ) . '</h2><p>'
        . esc_html__( 'Mediciones de WordPress y Search Console. Las señales editoriales son heurísticas; no constituyen instrucciones de trabajo.', 'taxocommerce-google-bing' ) . '</p>';
    if ( ! empty( $report['gsc_ready'] ) && ! empty( $period['date_from'] ) ) {
        echo '<p>' . esc_html__( 'Periodo', 'taxocommerce-google-bing' ) . ': ' . esc_html( $period['date_from'] . ' / ' . $period['date_to'] )
            . ' · ' . esc_html__( 'Periodo anterior', 'taxocommerce-google-bing' ) . ': ' . esc_html( $period['previous_date_from'] . ' / ' . $period['previous_date_to'] ) . '</p>';
        if ( empty( $report['gsc_property_coverage']['comparable'] ) ) {
            echo '<p>' . esc_html__( 'Periodos sin cobertura completa comparable. No se calculan variaciones.', 'taxocommerce-google-bing' ) . '</p>';
        }
    } else {
        echo '<p>' . esc_html__( 'Search Console: datos no disponibles.', 'taxocommerce-google-bing' ) . '</p>';
    }
    echo '<p>' . esc_html__( 'Candidatos', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $scope['candidate_total'] ) )
        . ' · ' . esc_html__( 'Exportados', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $scope['exported'] ) )
        . ' · ' . esc_html__( 'Mostrados', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $scope['displayed'] ) ) . '</p>';
    if ( $structure ) {
        $labels = array( 'category' => __( 'Categorías', 'taxocommerce-google-bing' ), 'cluster' => __( 'Clusters', 'taxocommerce-google-bing' ), 'hub_primary' => __( 'Hubs primarios', 'taxocommerce-google-bing' ), 'hub_secondary' => __( 'Hubs secundarios', 'taxocommerce-google-bing' ) );
        $parts = array();
        foreach ( $labels as $type => $label ) {
            $parts[] = $label . ': ' . number_format_i18n( $counts[$type] );
        }
        echo '<p>' . esc_html( implode( ' · ', $parts ) ) . '</p>';
    } else {
        echo '<p>' . esc_html__( 'Entradas', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $counts['post'] ) )
            . ' · ' . esc_html__( 'Páginas', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $counts['page'] + $counts['landing'] ) )
            . ' · ' . esc_html__( 'Productos', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $counts['product'] ) ) . '</p>';
    }
    echo '<p>' . esc_html__( 'Muestra limitada, ordenada por impresiones actuales. Una fila ausente no equivale a cero; las consultas observadas no son términos obligatorios.', 'taxocommerce-google-bing' ) . '</p>';
    echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr>';
    $columns = array(
        $structure ? __( 'Nodo estructural', 'taxocommerce-google-bing' ) : __( 'Contenido', 'taxocommerce-google-bing' ), __( 'Impresiones', 'taxocommerce-google-bing' ),
        __( 'Clics', 'taxocommerce-google-bing' ), __( 'CTR', 'taxocommerce-google-bing' ),
        __( 'Posición', 'taxocommerce-google-bing' ), __( 'Impresiones anteriores', 'taxocommerce-google-bing' ),
        __( 'Variación absoluta', 'taxocommerce-google-bing' ), __( 'Palabras', 'taxocommerce-google-bing' ),
        __( 'Señales editoriales', 'taxocommerce-google-bing' ), __( 'Consultas observadas', 'taxocommerce-google-bing' ),
    );
    if ( $structure ) {
        $columns[] = __( 'Descendencia directa', 'taxocommerce-google-bing' );
        $columns[] = __( 'Recuento de productos de categoría', 'taxocommerce-google-bing' );
    }
    foreach ( $columns as $label ) {
        echo '<th scope="col">' . esc_html( $label ) . '</th>';
    }
    echo '</tr></thead><tbody>';
    foreach ( array_slice( $report['items'], 0, (int) $scope['display_limit'] ) as $item ) {
        $entity = $item['entity'];
        $gsc = $item['search_console'];
        $now = (array) ( $gsc['current'] ?? array() );
        $old = (array) ( $gsc['previous'] ?? array() );
        $queries = array_column( (array) ( $gsc['query_sample'] ?? array() ), 'query' );
        echo '<tr><td><strong><a href="' . esc_url( $entity['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $entity['title'] ) . '</a></strong>';
        if ( ! empty( $entity['edit_url'] ) ) {
            echo ' <a href="' . esc_url( $entity['edit_url'] ) . '">' . esc_html__( 'Editar', 'taxocommerce-google-bing' ) . '</a>';
        }
        echo '</td>';
        $values = array(
            taxocommerce_insights_content_number( $now['impressions'] ?? null ),
            taxocommerce_insights_content_number( $now['clicks'] ?? null ),
            isset( $now['ctr'] ) ? taxocommerce_insights_content_number( 100 * $now['ctr'], 2 ) . '%' : '—',
            taxocommerce_insights_content_number( $now['position'] ?? null, 1 ),
            taxocommerce_insights_content_number( $old['impressions'] ?? null ),
            taxocommerce_insights_content_number( $gsc['impressions_delta'] ?? null ),
            taxocommerce_insights_content_number( $item['content']['word_count'] ?? null ),
            implode( ' · ', $item['editorial_signals'] ),
            implode( ' · ', $queries ),
        );
        if ( $structure ) {
            $values[] = taxocommerce_insights_content_number( $item['content']['child_count'] ?? null );
            $values[] = taxocommerce_insights_content_number( $item['content']['category_product_count'] ?? null );
        }
        foreach ( $values as $value ) {
            echo '<td>' . esc_html( $value ) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div></section>';
}
