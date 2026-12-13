<?php
/**
 * Persistent selection cycles and local product-quality index.
 *
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_Product_Queue {
    const SCORE = '_tcvp_auditor_quality_v1';
    const AUDITED = '_tcvp_auditor_last_review_v1';
    const MAX_IDS = 100000;

    public static function settings( $raw ) {
        $orders = array( 'quality_asc', 'quality_desc', 'modified_desc', 'modified_asc', 'audit_asc', 'never', 'id' );
        $order = $raw['order'] ?? 'audit_asc';
        return array(
            'order' => in_array( $order, $orders, true ) ? $order : 'audit_asc',
            'block' => max( 1, min( 250, absint( $raw['block'] ?? 250 ) ?: 250 ) ),
            'continuity' => 'single' === ( $raw['continuity'] ?? '' ) ? 'single' : 'continuous',
            'reset' => ! empty( $raw['reset'] ),
        );
    }

    /** The underlying existing audit score, independent of catalogue duplicate samples. */
    public static function record_quality( $id, $quality ) {
        if ( ! is_array( $quality ) || ! isset( $quality['score'] ) || ! is_numeric( $quality['score'] ) ||
                $quality['score'] < 0 || $quality['score'] > 100 ) {
            return false;
        }
        $score = (int) $quality['score'];
        $at = time();
        // Metadata only; post_modified and the product's content stay intact.
        $score_ok = update_post_meta( $id, self::SCORE, $score ) ||
            (string) $score === (string) get_post_meta( $id, self::SCORE, true );
        if ( ! $score_ok ) {
            return false;
        }
        return (bool) update_post_meta( $id, self::AUDITED, $at ) ||
            (string) $at === (string) get_post_meta( $id, self::AUDITED, true );
    }

    /** Scoped SQL ordering keeps products without a quality record in the selection. */
    public static function order_clauses( $clauses, $query ) {
        $order = $query->get( 'tcvp_product_queue_order' );
        if ( ! in_array( $order, array( 'quality_asc', 'quality_desc', 'audit_asc', 'never', 'ai_quality_asc' ), true ) ) {
            return $clauses;
        }
        global $wpdb;
        $clauses['join'] .= $wpdb->prepare(
            " LEFT JOIN %i tcvp_audited ON (tcvp_audited.post_id = {$wpdb->posts}.ID AND tcvp_audited.meta_key = %s)",
            $wpdb->postmeta, self::AUDITED
        );
        if ( 'never' === $order ) {
            $clauses['where'] .= ' AND tcvp_audited.meta_id IS NULL';
            return $clauses;
        }
        $clauses['groupby'] = "{$wpdb->posts}.ID";
        $date_order = 'COALESCE(MAX(CAST(tcvp_audited.meta_value AS UNSIGNED)),0) ASC';
        if ( 'audit_asc' === $order ) {
            $clauses['orderby'] = $date_order . ", {$wpdb->posts}.ID ASC";
        } else {
            $clauses['join'] .= $wpdb->prepare(
                " LEFT JOIN %i tcvp_quality ON (tcvp_quality.post_id = {$wpdb->posts}.ID AND tcvp_quality.meta_key = %s)",
                $wpdb->postmeta, 'ai_quality_asc' === $order ? TCV_Pro_AI_Review::LATEST_SCORE : self::SCORE
            );
            $direction = 'quality_desc' === $order ? 'DESC' : 'ASC';
            $clauses['orderby'] = "CASE WHEN MAX(tcvp_quality.meta_id) IS NULL THEN 1 ELSE 0 END ASC, MAX(CAST(tcvp_quality.meta_value AS UNSIGNED)) {$direction}, {$date_order}, {$wpdb->posts}.ID ASC";
        }
        return $clauses;
    }

    /** Freeze the scope and sort once, without hydrating WooCommerce objects. */
    public static function select_ids( $filters ) {
        $settings = self::settings( $filters['plan'] ?? array() );
        $order = $settings['order'];
        $args = array(
            'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids',
            'posts_per_page' => self::MAX_IDS + 1, 'no_found_rows' => true,
            'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => false,
            'cache_results' => false, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
            'tcvp_product_queue_order' => $order,
        );
        if ( in_array( $order, array( 'modified_asc', 'modified_desc' ), true ) ) {
            $args['orderby'] = array( 'modified' => 'modified_asc' === $order ? 'ASC' : 'DESC', 'ID' => 'ASC' );
        }
        if ( 'full' !== ( $filters['mode'] ?? 'filtered' ) ) {
            $search = (string) ( $filters['search'] ?? '' );
            if ( ctype_digit( $search ) ) {
                $args['p'] = absint( $search );
            } elseif ( '' !== $search ) {
                $args['s'] = $search;
            }
            if ( ! empty( $filters['category_id'] ) ) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Explicit product category scope; one ID-only snapshot per cycle.
                $args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( absint( $filters['category_id'] ) ) ) );
            }
        }
        global $wpdb;
        add_filter( 'posts_clauses', array( __CLASS__, 'order_clauses' ), 20, 2 );
        try {
            $query = new WP_Query( $args );
            if ( ! empty( $wpdb->last_error ) ) {
                return new WP_Error( 'tcvp_queue_query', __( 'No se pudo preparar el ciclo de productos.', 'taxocommerce-vocabulary-pro' ) );
            }
            $ids = array_values( array_unique( array_map( 'absint', (array) $query->posts ) ) );
        } finally {
            remove_filter( 'posts_clauses', array( __CLASS__, 'order_clauses' ), 20 );
        }
        if ( count( $ids ) > self::MAX_IDS ) {
            return new WP_Error( 'tcvp_queue_size', __( 'La selección supera 100.000 productos. Reduce el ámbito del ciclo.', 'taxocommerce-vocabulary-pro' ) );
        }
        return $ids;
    }

    private static function key( $kind ) {
        return 'tcvp_product_cycle_' . ( 'improve' === $kind ? 'improve' : 'audit' );
    }

    private static function signature( $filters ) {
        $full = 'full' === ( $filters['mode'] ?? '' );
        return hash( 'sha256', wp_json_encode( array(
            $full ? 'full' : 'filtered',
            $full ? '' : (string) ( $filters['search'] ?? '' ),
            $full ? 0 : absint( $filters['category_id'] ?? 0 ),
            self::settings( $filters['plan'] ?? array() )['order'],
        ) ) );
    }

    /** Read the last durable cursor; selections are stored once, not copied into run history. */
    public static function progress( $kind ) {
        $queue = get_option( self::key( $kind ), array() );
        $position = get_option( self::key( $kind ) . '_position', array() );
        if ( ! is_array( $queue ) || empty( $queue['token'] ) || ! is_array( $queue['ids'] ?? null ) ) {
            return array();
        }
        $offset = ( $position['token'] ?? '' ) === $queue['token'] ? absint( $position['offset'] ?? 0 ) : 0;
        return array( 'processed' => min( count( $queue['ids'] ), $offset ), 'total' => count( $queue['ids'] ) );
    }

    /** Same filters/order resume; changing the order or explicitly resetting starts a new cycle. */
    public static function begin( $kind, $filters, $previous = array() ) {
        $key = self::key( $kind );
        $settings = self::settings( $filters['plan'] ?? array() );
        $signature = self::signature( $filters );
        $queue = get_option( $key, array() );
        if ( $settings['reset'] || ( $queue['signature'] ?? '' ) !== $signature || empty( $queue['token'] ) ||
                ! is_array( $queue['ids'] ?? null ) ) {
            $ids = self::select_ids( $filters );
            if ( is_wp_error( $ids ) ) {
                return $ids;
            }
            $queue = array( 'signature' => $signature, 'token' => wp_generate_uuid4(), 'ids' => $ids );
            if ( ! update_option( $key, $queue, false ) ) {
                return new WP_Error( 'tcvp_queue_storage', __( 'No se pudo preparar el ciclo de productos.', 'taxocommerce-vocabulary-pro' ) );
            }
        }
        // Recover the durable run cursor if the small position write was interrupted.
        if ( ( $previous['selection_plan']['token'] ?? '' ) === $queue['token'] &&
                ! self::advance( $kind, $previous['selection_plan'], $previous['processed'] ?? 0 ) ) {
            return new WP_Error( 'tcvp_queue_storage', __( 'No se pudo preparar el ciclo de productos.', 'taxocommerce-vocabulary-pro' ) );
        }
        $progress = self::progress( $kind );
        $offset = $progress['processed'] ?? 0;
        $total = count( $queue['ids'] );
        $remaining = max( 0, $total - $offset );
        if ( ! $remaining ) {
            return new WP_Error( 'tcvp_queue_complete', __( 'No quedan productos en este ciclo. Reinicia el ciclo o cambia los filtros.', 'taxocommerce-vocabulary-pro' ) );
        }
        return array(
            'token' => $queue['token'], 'start' => $offset,
            'total' => $total, 'block' => $settings['block'],
            'length' => 'single' === $settings['continuity'] ? min( $remaining, $settings['block'] ) : $remaining,
        );
    }

    /** Limit a worker request to both its CPU budget and the next logical block boundary. */
    public static function slice( $kind, $plan, $processed, $budget ) {
        $queue = get_option( self::key( $kind ), array() );
        if ( ! is_array( $queue ) || ( $queue['token'] ?? '' ) !== ( $plan['token'] ?? '' ) || ! is_array( $queue['ids'] ?? null ) ) {
            throw new RuntimeException( 'Product selection cycle is unavailable.' );
        }
        $processed = absint( $processed );
        $remaining = max( 0, absint( $plan['length'] ) - $processed );
        $block = max( 1, absint( $plan['block'] ) );
        $length = min( $remaining, max( 1, absint( $budget ) ), $block - ( $processed % $block ) );
        return array_slice( $queue['ids'], absint( $plan['start'] ) + $processed, $length );
    }

    /** Advance only after a worker has durably saved its actual run progress. */
    public static function advance( $kind, $plan, $processed ) {
        $key = self::key( $kind );
        $queue = get_option( $key, array() );
        if ( ( $queue['token'] ?? '' ) !== ( $plan['token'] ?? '' ) ) {
            return false;
        }
        $offset = absint( $plan['start'] ) + min( absint( $plan['length'] ), absint( $processed ) );
        $current = get_option( $key . '_position', array() );
        if ( ( $current['token'] ?? '' ) === $plan['token'] ) {
            $offset = max( $offset, absint( $current['offset'] ?? 0 ) );
        }
        $position = array( 'token' => $plan['token'], 'offset' => $offset );
        return update_option( $key . '_position', $position, false ) ||
            $position === get_option( $key . '_position', array() );
    }
}
