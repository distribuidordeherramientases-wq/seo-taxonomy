<?php
/**
 * On-demand read-only snapshot of the selected products' canonical knowledge.
 * This is an analysis export, not a portable import package or audit result.
 *
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Product_Inventory {
    const BATCH_SIZE = 100;

    /** Keep the existing product dashboard's published-product scope. */
    public static function select_ids( $filters ) {
        global $wpdb;
        $category = absint( $filters['category_id'] ?? 0 );
        if ( $category ) {
            $term = get_term( $category, 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) {
                return new WP_Error( 'inventory_category_invalid' );
            }
        }
        // Reuse only the read-only selection contract, never begin/advance a cycle.
        if ( isset( $filters['plan'] ) && class_exists( 'TCV_Pro_Product_Queue', false ) ) {
            $plan = TCV_Pro_Product_Queue::settings( $filters['plan'] );
            $ids = TCV_Pro_Product_Queue::select_ids( $filters );
            if ( is_wp_error( $ids ) ) {
                return $ids;
            }
            $ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
            return 'single' === $plan['continuity'] ? array_slice( $ids, 0, $plan['block'] ) : $ids;
        }
        if ( 'full' === ( $filters['mode'] ?? '' ) ) {
            $query = new WP_Query( array(
                'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids',
                'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC',
                'no_found_rows' => true, 'cache_results' => false,
                'update_post_meta_cache' => false, 'update_post_term_cache' => false,
            ) );
            $ids = $query->posts;
        } else {
            $ids = TCV_Local_Enrichment::filtered_ids( $filters );
        }
        if ( ! empty( $wpdb->last_error ) || ! is_array( $ids ) ) {
            return new WP_Error( 'inventory_selection_failed' );
        }
        $ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
        sort( $ids, SORT_NUMERIC );
        return $ids;
    }

    /**
     * Read actual assignments in bounded groups, including missing/inactive
     * master references for diagnosis. Never call a classifier or a writer.
     */
    private static function read_batch( $ids ) {
        global $wpdb;
        if ( ! $ids ) {
            return array();
        }
        $posts = get_posts( array(
            'post_type' => 'product', 'post_status' => 'publish',
            'post__in' => $ids, 'numberposts' => count( $ids ),
            'orderby' => 'post__in', 'update_post_term_cache' => false,
        ) );
        if ( ! empty( $wpdb->last_error ) || count( $posts ) !== count( $ids ) ) {
            return new WP_Error( 'inventory_product_read_failed' );
        }
        $rows = array();
        foreach ( $posts as $post ) {
            $id = (int) $post->ID;
            if ( ! in_array( $id, $ids, true ) || 'product' !== $post->post_type || 'publish' !== $post->post_status || ! current_user_can( 'read_post', $id ) ) {
                return new WP_Error( 'inventory_product_access_denied' );
            }
            $sku = get_post_meta( $id, '_sku', true );
            if ( ! empty( $wpdb->last_error ) || ! is_scalar( $sku ) ) {
                return new WP_Error( 'inventory_product_read_failed' );
            }
            $rows[ $id ] = array(
                'product_id' => $id,
                'sku' => (string) $sku,
                'title' => (string) $post->post_title,
                'attributes' => array(),
                'semantic' => array(),
                'classification_status' => array(),
                'active_attribute_count' => 0,
                'active_label_count' => 0,
            );
        }
        $t = TCV_Schema::tables();
        // Generated exclusively from the size of the normalized, bounded ID list.
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the live canonical assignments of the selected products only.
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- wpdb::prepare supports a single array of arguments; its length is three fixed values plus one per generated ID placeholder (regression tested).
        $attributes = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated %d placeholders; all IDs and table identifiers are bound below.
            "SELECT pa.product_id,pa.atributo_id AS attribute_id,a.slug AS attribute_slug,a.nombre AS attribute_name,a.grupo AS attribute_group,a.tipo AS attribute_type,a.unidad_base AS unit_base,a.visible,a.activo AS attribute_active,pa.termino_id AS term_id,t.slug AS term_slug,t.nombre AS term_name,t.activo AS term_active,pa.valor_texto,pa.valor_numero,pa.valor_numero_max,pa.unidad,pa.valor_original,pa.orden FROM %i pa LEFT JOIN %i a ON a.id=pa.atributo_id LEFT JOIN %i t ON t.id=pa.termino_id AND t.atributo_id=pa.atributo_id WHERE pa.product_id IN ($placeholders) ORDER BY pa.product_id,pa.orden,pa.id",
            array_merge( array( $t['product_att'], $t['attributes'], $t['terms'] ), $ids )
        ), ARRAY_A );
        if ( ! is_array( $attributes ) || ! empty( $wpdb->last_error ) ) {
            return new WP_Error( 'inventory_attribute_read_failed' );
        }
        // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Same supported array form; three fixed values plus one per generated ID placeholder.
        $semantic = $wpdb->get_results( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated %d placeholders; all table identifiers and IDs are prepared.
            "SELECT ov.object_id AS product_id,ov.vocabulary_id,v.semantic_group,v.slug,v.label,v.active AS concept_active,ov.status AS assignment_status,ov.source,ov.confidence FROM %i ov LEFT JOIN %i v ON v.id=ov.vocabulary_id WHERE ov.object_type=%s AND ov.object_id IN ($placeholders) ORDER BY ov.object_id,v.semantic_group,v.slug,ov.id",
            array_merge( array( $t['objects'], $t['vocabulary'], 'product' ), $ids )
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! is_array( $semantic ) || ! empty( $wpdb->last_error ) ) {
            return new WP_Error( 'inventory_semantic_read_failed' );
        }
        foreach ( $attributes as $attribute ) {
            $id = (int) $attribute['product_id'];
            if ( ! isset( $rows[ $id ] ) ) {
                return new WP_Error( 'inventory_unexpected_product' );
            }
            unset( $attribute['product_id'] );
            $rows[ $id ]['attributes'][] = $attribute;
            if ( 1 === (int) $attribute['attribute_active'] &&
                    ( null === $attribute['term_id'] || 1 === (int) $attribute['term_active'] ) ) {
                ++$rows[ $id ]['active_attribute_count'];
            }
        }
        foreach ( $semantic as $concept ) {
            $id = (int) $concept['product_id'];
            if ( ! isset( $rows[ $id ] ) ) {
                return new WP_Error( 'inventory_unexpected_product' );
            }
            unset( $concept['product_id'] );
            $rows[ $id ]['semantic'][] = $concept;
            if ( 1 === (int) $concept['assignment_status'] && 1 === (int) $concept['concept_active'] ) {
                if ( 'estado_clasificacion' === $concept['semantic_group'] ) {
                    $rows[ $id ]['classification_status'][] = $concept['slug'];
                } else {
                    ++$rows[ $id ]['active_label_count'];
                }
            }
        }
        // A selected product without assignments is still an inventory record.
        $ordered = array();
        foreach ( $ids as $id ) {
            if ( ! isset( $rows[ $id ] ) ) {
                return new WP_Error( 'inventory_product_read_failed' );
            }
            $row = $rows[ $id ];
            $row['without_attributes'] = 0 === $row['active_attribute_count'];
            $row['without_labels'] = 0 === $row['active_label_count'];
            $ordered[] = $row;
        }
        return $ordered;
    }

    /**
     * Stream one JSON document; complete is true only after every selected row
     * was read and encoded. Controlled failures produce an explicit partial result.
     */
    public static function stream( $filters, $ids ) {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE;
        $metadata = wp_json_encode( array(
            'schema' => 'tcv-product-inventory-v1',
            'generated_at_utc' => gmdate( 'c' ),
            'filters' => $filters,
            'selection_mode' => isset( $filters['plan'] ) ? 'fresh_ordered_selection' : 'legacy_selection',
            'advances_audit_cycle' => false,
            'includes_subcategories' => ! empty( $filters['category_id'] ),
            'selected_products' => count( $ids ),
        ), $flags );
        if ( ! is_string( $metadata ) ) {
            echo '{"schema":"tcv-product-inventory-v1","products":[],"complete":false,"error":"inventory_encoding_failed"}';
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, not HTML; encoded metadata and records.
        echo substr( $metadata, 0, -1 ) . ',"products":[';
        $exported = 0;
        $without_attributes = 0;
        $without_labels = 0;
        $error = null;
        try {
            foreach ( array_chunk( $ids, self::BATCH_SIZE ) as $chunk ) {
                $rows = self::read_batch( $chunk );
                if ( is_wp_error( $rows ) ) {
                    $error = $rows->get_error_code();
                    break;
                }
                foreach ( $rows as $row ) {
                    $json = wp_json_encode( $row, $flags );
                    if ( ! is_string( $json ) ) {
                        $error = 'inventory_encoding_failed';
                        break 2;
                    }
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, not HTML; encoded row.
                    echo ( $exported ? ',' : '' ) . $json;
                    ++$exported;
                    $without_attributes += $row['without_attributes'] ? 1 : 0;
                    $without_labels += $row['without_labels'] ? 1 : 0;
                }
            }
        } catch ( \Throwable $exception ) {
            $error = 'inventory_read_failed';
        }
        $summary = array(
            'exported_products' => $exported,
            'products_without_attributes' => $without_attributes,
            'products_without_labels' => $without_labels,
            'complete' => null === $error && $exported === count( $ids ),
            'error' => $error,
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, not HTML; encoded summary.
        echo '],' . substr( wp_json_encode( $summary, $flags ), 1 );
    }

    /** Called only by the authenticated product dashboard's POST controller. */
    public static function download( $filters ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_classifier_job' );
        $ids = self::select_ids( $filters );
        if ( is_wp_error( $ids ) ) {
            wp_die( esc_html__( 'No se pudo leer la selección de productos para el inventario.', 'taxocommerce-vocabulary-pro' ) );
        }
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-vocabulary-inventory-' . gmdate( 'Ymd-His' ) . '.json"' );
        self::stream( $filters, $ids );
        exit;
    }
}
