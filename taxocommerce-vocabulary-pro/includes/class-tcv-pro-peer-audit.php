<?php
/**
 * Independent, read-only category comparison of canonical product assignments.
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_Peer_Audit {
    const MIN_PEERS = 10;
    const COMMON_PERCENT = 90;
    const RARE_PERCENT = 5;
    private static $profiles = array();

    public static function boot() {
        add_filter( 'taxocommerce_auditor_product_semantic_findings', array( __CLASS__, 'findings' ), 20, 3 );
    }

    /** Compare against other published members, never against the target itself. */
    public static function deviations( $total, $profile, $assigned ) {
        $peers = $total - 1;
        if ( $peers < self::MIN_PEERS ) {
            return array();
        }
        $out = array( 'missing' => array(), 'rare' => array() );
        foreach ( $profile as $row ) {
            $id = absint( $row['id'] );
            $present = isset( $assigned[ $id ] );
            $support = absint( $row['supporters'] ) - ( $present ? 1 : 0 );
            if ( $support < 0 || $support > $peers ) {
                continue;
            }
            $row['peer_count'] = $peers;
            $row['peer_supporters'] = $support;
            $row['peer_percent'] = round( 100 * $support / $peers, 2 );
            if ( ! $present && 100 * $support >= self::COMMON_PERCENT * $peers ) {
                $out['missing'][] = $row;
            } elseif ( $present && 100 * $support <= self::RARE_PERCENT * $peers ) {
                $out['rare'][] = $row;
            }
        }
        return $out;
    }

    /** One category/type profile per PHP request; never persist stale statistics. */
    private static function profile( $category, $type ) {
        $key = $category . ':' . $type;
        if ( array_key_exists( $key, self::$profiles ) ) {
            return self::$profiles[ $key ];
        }
        global $wpdb;
        $t = TCV_Schema::tables();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Indexed, current canonical assignments; profiles are cached for this request only.
        $total = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID) FROM %i p JOIN %i tr ON tr.object_id=p.ID JOIN %i tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN %i ov ON ov.object_id=p.ID WHERE p.post_type='product' AND p.post_status='publish' AND tt.taxonomy='product_cat' AND tt.term_id=%d AND ov.object_type='product' AND ov.status=1 AND ov.vocabulary_id=%d",
            $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, $t['objects'], $category, $type
        ) );
        if ( null === $total || $wpdb->last_error ) {
            return self::$profiles[ $key ] = null;
        }
        if ( (int) $total <= self::MIN_PEERS ) {
            return self::$profiles[ $key ] = array( 'total' => (int) $total, 'attributes' => array(), 'labels' => array() );
        }
        $attributes = $wpdb->get_results( $wpdb->prepare(
            "SELECT a.id,a.nombre AS label,COUNT(DISTINCT p.ID) AS supporters FROM %i p JOIN %i tr ON tr.object_id=p.ID JOIN %i tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN %i ov ON ov.object_id=p.ID JOIN %i pa ON pa.product_id=p.ID JOIN %i a ON a.id=pa.atributo_id WHERE p.post_type='product' AND p.post_status='publish' AND tt.taxonomy='product_cat' AND tt.term_id=%d AND ov.object_type='product' AND ov.status=1 AND ov.vocabulary_id=%d AND a.activo=1 AND (pa.termino_id>0 OR pa.valor_numero IS NOT NULL OR (pa.valor_texto IS NOT NULL AND TRIM(pa.valor_texto)<>'')) GROUP BY a.id,a.nombre",
            $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, $t['objects'], $t['product_att'], $t['attributes'], $category, $type
        ), ARRAY_A );
        if ( ! is_array( $attributes ) || $wpdb->last_error ) {
            return self::$profiles[ $key ] = null;
        }
        $labels = $wpdb->get_results( $wpdb->prepare(
            "SELECT v.id,v.label,v.semantic_group,COUNT(DISTINCT p.ID) AS supporters FROM %i p JOIN %i tr ON tr.object_id=p.ID JOIN %i tt ON tt.term_taxonomy_id=tr.term_taxonomy_id JOIN %i ov ON ov.object_id=p.ID JOIN %i cv ON cv.object_id=p.ID JOIN %i v ON v.id=cv.vocabulary_id WHERE p.post_type='product' AND p.post_status='publish' AND tt.taxonomy='product_cat' AND tt.term_id=%d AND ov.object_type='product' AND ov.status=1 AND ov.vocabulary_id=%d AND cv.object_type='product' AND cv.status=1 AND v.active=1 AND v.semantic_group IN ('aplicacion','subtipo','rol','plataforma') GROUP BY v.id,v.label,v.semantic_group",
            $wpdb->posts, $wpdb->term_relationships, $wpdb->term_taxonomy, $t['objects'], $t['objects'], $t['vocabulary'], $category, $type
        ), ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! is_array( $labels ) || $wpdb->last_error ) {
            return self::$profiles[ $key ] = null;
        }
        return self::$profiles[ $key ] = array( 'total' => (int) $total, 'attributes' => $attributes, 'labels' => $labels );
    }

    private static function finding( $id, $title, $code, $severity, $evidence, $recommendation, $details = array() ) {
        return array( 'code' => $code, 'severity' => $severity, 'entity_type' => 'product', 'entity_id' => $id,
            'title' => $title, 'evidence' => $evidence, 'recommendation' => $recommendation, 'peer_comparison' => $details );
    }

    public static function findings( $findings, $id, $title ) {
        $id = absint( $id );
        $categories = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) );
        $concepts = TCV_Local_Enrichment::concepts( $id );
        $types = array_values( array_filter( (array) $concepts, static function ( $row ) { return 'tipo' === $row['semantic_group']; } ) );
        // Do not mix accessories, machines, categories or ambiguous identities.
        if ( is_wp_error( $categories ) || ! is_array( $categories ) || 1 !== count( $categories ) || 1 !== count( $types ) ) {
            $findings[] = self::finding( $id, $title, 'product_peer_comparison_unavailable', 'info', 'ambiguous_category_or_type', __( 'No hay una referencia comparable suficiente.', 'taxocommerce-vocabulary-pro' ) );
            return $findings;
        }
        $category = absint( $categories[0] );
        $type = absint( $types[0]['id'] );
        $profile = self::profile( $category, $type );
        $details = array( 'category_id' => $category, 'type_id' => $type, 'peer_count' => null === $profile ? null : max( 0, $profile['total'] - 1 ), 'minimum_peers' => self::MIN_PEERS );
        if ( null === $profile || $profile['total'] <= self::MIN_PEERS ) {
            $findings[] = self::finding( $id, $title, 'product_peer_comparison_unavailable', 'info', null === $profile ? 'source_unavailable' : 'insufficient_peers', __( 'No hay una referencia comparable suficiente.', 'taxocommerce-vocabulary-pro' ), $details );
            return $findings;
        }
        global $wpdb;
        $t = TCV_Schema::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the actual current assignments, not classifier proposals.
        $ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT pa.atributo_id FROM %i pa JOIN %i a ON a.id=pa.atributo_id WHERE pa.product_id=%d AND a.activo=1 AND (pa.termino_id>0 OR pa.valor_numero IS NOT NULL OR (pa.valor_texto IS NOT NULL AND TRIM(pa.valor_texto)<>''))", $t['product_att'], $t['attributes'], $id ) );
        if ( ! is_array( $ids ) || $wpdb->last_error ) {
            $findings[] = self::finding( $id, $title, 'product_peer_comparison_unavailable', 'info', 'source_unavailable', __( 'No hay una referencia comparable suficiente.', 'taxocommerce-vocabulary-pro' ), $details );
            return $findings;
        }
        $attributes = self::deviations( $profile['total'], $profile['attributes'], array_fill_keys( $ids, true ) );
        $labels = self::deviations( $profile['total'], $profile['labels'], array_fill_keys( array_column( $concepts, 'id' ), true ) );
        $groups = array(
            'product_peer_attribute_missing' => $attributes['missing'],
            'product_peer_attribute_rare' => $attributes['rare'],
            'product_peer_label_rare' => $labels['rare'],
        );
        foreach ( $groups as $code => $rows ) {
            if ( ! $rows ) {
                continue;
            }
            $parts = array();
            foreach ( $rows as $row ) {
                $parts[] = $row['label'] . ': ' . $row['peer_supporters'] . '/' . $row['peer_count'] . ' (' . $row['peer_percent'] . '%)';
            }
            $evidence = $details;
            $evidence['deviations'] = $rows;
            // Rarity is a comparison signal, not a defect or an instruction to
            // remove legitimate differentiators (e.g. a valid speed or platform).
            $severity = 'product_peer_attribute_missing' === $code ? 'medium' : 'info';
            $findings[] = self::finding( $id, $title, $code, $severity, implode( '; ', $parts ), __( 'Contrastar con la ficha original. Una excepción estadística no demuestra un error.', 'taxocommerce-vocabulary-pro' ), $evidence );
        }
        return $findings;
    }
}
