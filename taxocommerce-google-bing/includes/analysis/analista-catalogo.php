<?php
/**
 * Snapshot compacto de la arquitectura y catalogo propio para Analista.
 */

defined('ABSPATH') || exit;

if (!function_exists('seo_analista_catalog_structure_snapshot')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_catalog_structure_snapshot(array $gsc_pages = array()) {
        global $wpdb;
        $nodes_table = esc_sql( $wpdb->prefix . 'seo_nodes' );
        $relations_table = esc_sql( $wpdb->prefix . 'seo_relations' );
        $out = array(
            'available' => false,
            'clusters' => 0,
            'hub_primary' => 0,
            'hub_secondary' => 0,
            'categories' => 0,
            'products' => 0,
            'relations' => array(),
            'seo_role_visibility' => array(),
            'top_seo_pages' => array(),
        );

        if (!seo_analista_table_exists($nodes_table) || !seo_analista_table_exists($relations_table)) return $out;
        $out['available'] = true;

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Trusted internal table identifiers; generated value placeholders are bound using wpdb::prepare (WordPress 5.8 compatibility).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native live read/write of plugin-owned tables, retaining immediate reporting consistency; query values are prepared.
        $nodes = (array) $wpdb->get_results(
            "SELECT DISTINCT n.object_id, n.seo_role, p.post_title
             FROM {$nodes_table} n
             INNER JOIN {$wpdb->posts} p ON p.ID=n.object_id
             WHERE n.status=1 AND p.post_status='publish'
               AND n.seo_role IN ('cluster','hub_primary','hub_secondary')",
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        foreach ($nodes as $node) {
            $role = (string) ($node['seo_role'] ?? '');
            if (isset($out[$role])) $out[$role]++;
        }

        $out['relations'] = array(
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Trusted internal table identifiers; generated value placeholders are bound using wpdb::prepare (WordPress 5.8 compatibility).
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native live read/write of plugin-owned tables, retaining immediate reporting consistency; query values are prepared.
            'cluster_to_primary' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$relations_table} WHERE relation_type='cluster_to_primary'"),
            'primary_to_secondary' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$relations_table} WHERE relation_type='hub_primary_to_hub_secondary'"),
            'secondary_to_category' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$relations_table} WHERE source_type='hub_secondary' AND target_type='product_cat'"),
        );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        // Compatibilidad con instalaciones donde el nodo cluster no conserva
        // seo_role='cluster' en seo_nodes, pero sí existe como origen real de
        // relaciones cluster_to_primary. Así evitamos mostrar "0 clusters"
        // mientras el árbol estructural sí contiene clusters activos.
        if ($out['clusters'] <= 0 && $out['relations']['cluster_to_primary'] > 0) {
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Trusted internal table identifiers; generated value placeholders are bound using wpdb::prepare (WordPress 5.8 compatibility).
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native live read/write of plugin-owned tables, retaining immediate reporting consistency; query values are prepared.
            $cluster_sources = (int) $wpdb->get_var(
                "SELECT COUNT(DISTINCT source_id)
                 FROM {$relations_table}
                 WHERE relation_type='cluster_to_primary'
                   AND source_id IS NOT NULL
                   AND source_id > 0"
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
            if ($cluster_sources > 0) $out['clusters'] = $cluster_sources;
        }

        if (post_type_exists('product')) {
            $counts = wp_count_posts('product');
            $out['products'] = isset($counts->publish) ? (int) $counts->publish : 0;
        }
        if (taxonomy_exists('product_cat')) {
            $term_count = wp_count_terms(array('taxonomy' => 'product_cat', 'hide_empty' => false));
            $out['categories'] = is_wp_error($term_count) ? 0 : (int) $term_count;
        }

        $gsc_by_path = array();
        foreach ($gsc_pages as $page) {
            $url = (string) ($page['page_url'] ?? '');
            $path = (string) wp_parse_url($url, PHP_URL_PATH);
            if ($path === '') $path = '/';
            $gsc_by_path[untrailingslashit($path) ?: '/'] = $page;
        }

        $visibility = array(
            'cluster' => array('pages' => 0, 'impressions' => 0.0, 'clicks' => 0.0),
            'hub_primary' => array('pages' => 0, 'impressions' => 0.0, 'clicks' => 0.0),
            'hub_secondary' => array('pages' => 0, 'impressions' => 0.0, 'clicks' => 0.0),
        );
        $top = array();
        foreach ($nodes as $node) {
            $id = (int) ($node['object_id'] ?? 0);
            $role = (string) ($node['seo_role'] ?? '');
            if (!$id || !isset($visibility[$role])) continue;
            $url = get_permalink($id);
            if (!$url) continue;
            $path = (string) wp_parse_url($url, PHP_URL_PATH);
            $path = untrailingslashit($path) ?: '/';
            $gsc = (array) ($gsc_by_path[$path] ?? array());
            if (!$gsc) continue;
            $visibility[$role]['pages']++;
            $visibility[$role]['impressions'] += (float) ($gsc['impressions'] ?? 0);
            $visibility[$role]['clicks'] += (float) ($gsc['clicks'] ?? 0);
            $top[] = array(
                'id' => $id,
                'role' => $role,
                'title' => (string) ($node['post_title'] ?? ''),
                'url' => $url,
                'impressions' => (float) ($gsc['impressions'] ?? 0),
                'clicks' => (float) ($gsc['clicks'] ?? 0),
                'position' => (float) ($gsc['position'] ?? 0),
            );
        }
        usort($top, static function($a, $b) {
            return (float) $b['impressions'] <=> (float) $a['impressions'];
        });
        $out['seo_role_visibility'] = $visibility;
        $out['top_seo_pages'] = array_slice($top, 0, 20);
        return $out;
    }
}

/** Preserve measured sample values; absence below the sample threshold is not zero. */
function taxocommerce_insights_catalog_sample_metrics( array $row ) {
    $observed = isset( $row['impressions'] ) && is_numeric( $row['impressions'] ) && (float) $row['impressions'] > 0;
    $metrics = $observed ? taxocommerce_insights_content_measurement( $row ) : array_fill_keys( array( 'impressions', 'clicks', 'position', 'ctr' ), null );
    unset( $metrics['available'], $metrics['queries'] );
    return $metrics;
}

/** Small projection of existing query and URL evidence. No strategy fields. */
function taxocommerce_insights_catalog_query( array $row ) {
    $item = array( 'query' => seo_analista_clean_query( $row['query'] ?? '' ) ) + taxocommerce_insights_catalog_sample_metrics( $row );
    $old = $row['previous_impressions'] ?? null;
    $item['previous_sample_impressions'] = is_numeric( $old ) && (float) $old > 0 ? (float) $old : null;
    if ( isset( $row['pages'] ) ) {
        $item['page_sample'] = array();
        foreach ( array_slice( (array) $row['pages'], 0, 4 ) as $page ) {
            $item['page_sample'][] = array(
                'url' => esc_url_raw( $page['url'] ?? '' ),
                'impressions' => ! empty( $page['impressions'] ) ? (float) $page['impressions'] : null,
                'clicks' => ! empty( $page['impressions'] ) && isset( $page['clicks'] ) ? (float) $page['clicks'] : null,
            );
        }
    }
    return $item;
}

/** Reuse the acquisition layer's existing local aggregation in evidence mode. */
function taxocommerce_insights_catalog_build( $days ) {
    $report = array(
        'kind' => 'catalog_evidence',
        'period_days' => absint( $days ),
        'period' => array(),
        'gsc_ready' => false,
        'property_fingerprint' => null,
        'gsc_property_coverage' => taxocommerce_insights_search_coverage( array() ),
        'scope' => array(
            'current_state' => 'unavailable', 'previous_state' => 'unavailable',
            'current_pairs' => null, 'previous_pairs' => null,
            'limit_per_period' => 40000, 'minimum_impressions_per_pair' => 2,
            'exhaustive' => false, 'sample_comparable' => false,
            'category_limit' => 30, 'unmapped_query_limit' => 200, 'unmapped_export_limit' => 40, 'family_limit' => 30,
            'category_mapping' => 'local_url_and_current_catalog_hierarchy',
            'category_counts_overlap' => true, 'catalog_counts_are_not_stock' => true,
            'family_identity' => 'lexical_heuristic_not_verified_product_identity',
        ),
        'catalog' => array( 'category_state' => 'unavailable', 'product_count_state' => 'unavailable', 'categories_in_catalog' => null ),
        'summary' => array( 'mapped_sample_impressions' => null, 'unmapped_sample_impressions' => null, 'mapped_share_of_sample' => null, 'categories_with_sample_evidence' => null ),
        'categories' => array(), 'unmapped_queries' => array(), 'families' => array(),
    );
    $required = array( 'seo_analista_is_ready', 'seo_analista_resolve_property_id', 'seo_google_get_analysis_period', 'seo_google_demand_get_query_page_rows', 'seo_google_demand_build_category_metrics', 'seo_google_demand_build_unmapped_queries', 'seo_google_demand_build_intent_clusters' );
    foreach ( $required as $callback ) {
        if ( ! is_callable( $callback ) ) {
            return $report;
        }
    }
    if ( ! seo_analista_is_ready() ) {
        return $report;
    }
    $property = seo_analista_resolve_property_id();
    if ( '' === $property ) {
        return $report;
    }
    $period = seo_google_get_analysis_period( $property, $days );
    if ( ! is_array( $period ) || ! TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['current_from'] ?? '', 'end' => $period['current_to'] ?? '' ) )
        || ! TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['previous_from'] ?? '', 'end' => $period['previous_to'] ?? '' ) ) ) {
        return $report;
    }
    $report['period'] = array( 'date_from' => $period['current_from'], 'date_to' => $period['current_to'], 'previous_date_from' => $period['previous_from'], 'previous_date_to' => $period['previous_to'] );
    $report['property_fingerprint'] = hash( 'sha256', $property );
    $scope = array();
    // Read the same query/URL pairs only once per window. Both aggregators
    // receive the exact same sample; neither performs its own SQL read.
    $rows = seo_google_demand_get_query_page_rows( $property, $period, 2, 40000, $scope );
    $report['scope'] = array_merge( $report['scope'], $scope );
    $report['gsc_ready'] = 'observed_sample' === $scope['current_state'];
    if ( function_exists( 'seo_analista_period_metrics' ) ) {
        $report['gsc_property_coverage'] = taxocommerce_insights_search_coverage( array(
            'ready' => $report['gsc_ready'],
            'period' => $report['period'],
            'current' => seo_analista_period_metrics( $property, $period['current_from'], $period['current_to'] ),
            'previous' => seo_analista_period_metrics( $property, $period['previous_from'], $period['previous_to'] ),
        ) );
    }
    $mapped = seo_google_demand_build_category_metrics( $property, $period, 2, $rows, true );
    $report['catalog'] = array(
        'category_state' => $mapped['category_state'],
        'product_count_state' => $mapped['catalog_state'],
        'categories_in_catalog' => $mapped['category_count'],
    );
    $unmapped = seo_google_demand_build_unmapped_queries( $property, $period, 2, 200, $rows, true );
    $clusters = seo_google_demand_build_intent_clusters( $unmapped, 30, true );
    unset( $rows );
    if ( $report['gsc_ready'] && 'observed' === $mapped['category_state'] ) {
        $total = $mapped['mapped_impressions'] + $mapped['unmapped_impressions'];
        $report['summary'] = array(
            'mapped_sample_impressions' => (float) $mapped['mapped_impressions'],
            'unmapped_sample_impressions' => (float) $mapped['unmapped_impressions'],
            'mapped_share_of_sample' => $total > 0 ? $mapped['mapped_impressions'] / $total : null,
            'categories_with_sample_evidence' => count( $mapped['categories'] ),
        );
    }
    $categories = $mapped['categories'];
    usort( $categories, static function ( $a, $b ) {
        return (float) $b['impressions'] <=> (float) $a['impressions'] ?: (float) $b['previous_impressions'] <=> (float) $a['previous_impressions'];
    } );
    foreach ( array_slice( $categories, 0, 30 ) as $category ) {
        $row = array(
            'term_id' => absint( $category['term_id'] ), 'parent_term_id' => absint( $category['parent'] ),
            'name' => sanitize_text_field( $category['name'] ), 'published_products_in_branch' => $category['product_count'],
            'previous_sample_impressions' => $category['previous_impressions'] > 0 ? (float) $category['previous_impressions'] : null,
            'query_count_in_either_sample' => (int) $category['query_count'],
            'landing_count_in_either_sample' => (int) $category['landing_count'],
            'query_sample' => array(),
        ) + taxocommerce_insights_catalog_sample_metrics( $category );
        foreach ( $category['top_queries'] as $query ) {
            $row['query_sample'][] = taxocommerce_insights_catalog_query( $query );
        }
        $report['categories'][] = $row;
    }
    foreach ( array_slice( $unmapped, 0, 40 ) as $query ) {
        $report['unmapped_queries'][] = taxocommerce_insights_catalog_query( $query );
    }
    foreach ( $clusters as $cluster ) {
        $row = array(
            'label' => seo_analista_clean_query( $cluster['label'] ),
            'query_count_in_cluster_sample' => (int) $cluster['query_count'],
            'lexical_category_candidate' => $cluster['suggested_category'] ?? null,
            'query_sample' => array(),
        ) + taxocommerce_insights_catalog_sample_metrics( $cluster );
        foreach ( $cluster['queries'] as $query ) {
            $row['query_sample'][] = taxocommerce_insights_catalog_query( $query );
        }
        $report['families'][] = $row;
    }
    $report['scope']['categories_exported'] = count( $report['categories'] );
    $report['scope']['unmapped_queries_exported'] = count( $report['unmapped_queries'] );
    $report['scope']['families_exported'] = count( $report['families'] );
    return $report;
}

/** Render exactly the saved evidence; never re-run collection or rankings. */
function taxocommerce_insights_catalog_render( array $report ) {
    echo '<p>' . esc_html__( 'Demanda observada en Search Console y catálogo publicado actual. No mide el mercado completo ni las existencias; las categorías ascendientes y descendientes comparten productos e impresiones.', 'taxocommerce-google-bing' ) . '</p>';
    if ( empty( $report['gsc_ready'] ) ) {
        echo '<p>' . esc_html__( 'Muestra actual de Search Console no disponible.', 'taxocommerce-google-bing' ) . '</p>';
    }
    if ( 'observed' !== $report['catalog']['category_state'] ) {
        echo '<p>' . esc_html__( 'No se ha podido observar la taxonomía de categorías de WooCommerce. Una consulta no mapeada no demuestra un hueco de surtido.', 'taxocommerce-google-bing' ) . '</p>';
    }
    if ( ! empty( $report['period']['date_from'] ) ) {
        $period = $report['period'];
        echo '<p>' . esc_html__( 'Periodo actual / anterior', 'taxocommerce-google-bing' ) . ': ' . esc_html( $period['date_from'] . ' / ' . $period['date_to'] . ' · ' . $period['previous_date_from'] . ' / ' . $period['previous_date_to'] ) . '</p>';
    }
    if ( empty( $report['gsc_property_coverage']['comparable'] ) || 'observed_sample' !== $report['scope']['previous_state'] ) {
        echo '<p>' . esc_html__( 'Cobertura incompleta o histórico no disponible. Las muestras no permiten una comparación exhaustiva.', 'taxocommerce-google-bing' ) . '</p>';
    }
    $number = 'taxocommerce_insights_content_number';
    $scope = $report['scope'];
    $summary = $report['summary'];
    taxocommerce_insights_search_table( __( 'Alcance de la muestra', 'taxocommerce-google-bing' ), array( __( 'Indicador', 'taxocommerce-google-bing' ), __( 'Valor', 'taxocommerce-google-bing' ) ), array(
        array( __( 'Pares consulta/URL actuales', 'taxocommerce-google-bing' ), $number( $scope['current_pairs'] ) ),
        array( __( 'Pares consulta/URL anteriores', 'taxocommerce-google-bing' ), $number( $scope['previous_pairs'] ) ),
        array( __( 'Impresiones mapeadas de la muestra', 'taxocommerce-google-bing' ), $number( $summary['mapped_sample_impressions'] ) ),
        array( __( 'Impresiones no mapeadas de la muestra', 'taxocommerce-google-bing' ), $number( $summary['unmapped_sample_impressions'] ) ),
        array( __( 'Proporción mapeada de la muestra', 'taxocommerce-google-bing' ), null === $summary['mapped_share_of_sample'] ? '—' : $number( 100 * $summary['mapped_share_of_sample'], 1 ) . '%' ),
        array( __( 'Categorías del catálogo', 'taxocommerce-google-bing' ), $number( $report['catalog']['categories_in_catalog'] ) ),
    ) );
    echo '<p>' . esc_html__( 'Se recuperan hasta 40.000 pares por periodo, con un mínimo de dos impresiones por par. Las ausencias no son ceros y no se calculan variaciones de demanda a partir de estas muestras.', 'taxocommerce-google-bing' ) . '</p>';
    $rows = array();
    foreach ( $report['categories'] as $item ) {
        $rows[] = array( $item['name'], $number( $item['impressions'] ), $number( $item['previous_sample_impressions'] ), $number( $item['clicks'] ), $number( $item['position'], 1 ), $number( $item['published_products_in_branch'] ) );
    }
    taxocommerce_insights_search_table( __( 'Categorías con evidencia observada', 'taxocommerce-google-bing' ), array( __( 'Categoría', 'taxocommerce-google-bing' ), __( 'Impresiones actuales (muestra)', 'taxocommerce-google-bing' ), __( 'Impresiones anteriores (muestra)', 'taxocommerce-google-bing' ), __( 'Clics', 'taxocommerce-google-bing' ), __( 'Posición', 'taxocommerce-google-bing' ), __( 'Productos publicados en la rama', 'taxocommerce-google-bing' ) ), $rows );
    $rows = array();
    foreach ( $report['unmapped_queries'] as $item ) {
        $rows[] = array( $item['query'], $number( $item['impressions'] ), $number( $item['previous_sample_impressions'] ), $number( $item['clicks'] ), $number( $item['position'], 1 ) );
    }
    taxocommerce_insights_search_table( __( 'Consultas sin relación de catálogo verificada', 'taxocommerce-google-bing' ), array( __( 'Consulta', 'taxocommerce-google-bing' ), __( 'Impresiones actuales (muestra)', 'taxocommerce-google-bing' ), __( 'Impresiones anteriores (muestra)', 'taxocommerce-google-bing' ), __( 'Clics', 'taxocommerce-google-bing' ), __( 'Posición', 'taxocommerce-google-bing' ) ), $rows );
    $rows = array();
    foreach ( $report['families'] as $item ) {
        $rows[] = array( $item['label'], $number( $item['impressions'] ), $number( $item['query_count_in_cluster_sample'] ), $item['lexical_category_candidate']['name'] ?? '—', implode( ' · ', array_column( $item['query_sample'], 'query' ) ) );
    }
    echo '<p>' . esc_html__( 'Las familias y categorías candidatas proceden de coincidencias léxicas; no acreditan identidad de producto ni necesidad de ampliar el surtido.', 'taxocommerce-google-bing' ) . '</p>';
    taxocommerce_insights_search_table( __( 'Familias de consultas (heurística)', 'taxocommerce-google-bing' ), array( __( 'Familia', 'taxocommerce-google-bing' ), __( 'Impresiones de la muestra', 'taxocommerce-google-bing' ), __( 'Consultas', 'taxocommerce-google-bing' ), __( 'Categoría similar', 'taxocommerce-google-bing' ), __( 'Ejemplos', 'taxocommerce-google-bing' ) ), $rows );
}
