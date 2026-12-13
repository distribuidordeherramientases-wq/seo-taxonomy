<?php
/**
 * Optional, read-only product understanding via TaxoCommerce AI.
 *
 * Vocabulary Pro owns evidence and review records; the AI transport owns
 * authorization, credentials, response validation and provider billing.
 *
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_AI_Review {
    const OWNER = 'taxocommerce-vocabulary-pro/taxocommerce-vocabulary-pro.php';
    const OPERATION = 'product_semantic_review';
    const CONTRACT_VERSION = '3';
    const SCORE_WEIGHTS = array( 'identity' => 30, 'specifications' => 25, 'classification' => 20, 'content' => 15, 'completeness' => 10 );
    const JOB = 'tcv_pro_ai_review_job';
    const REVIEWS = 'tcv_pro_ai_review_results';
    const LOCK = 'tcv_pro_ai_review_step_lock';

    public static function boot() {
        add_action( 'taxocommerce_ai_register_operations', array( __CLASS__, 'register_operation' ) );
        add_action( 'admin_post_tcv_pro_ai_review', array( __CLASS__, 'handle' ) );
        add_action( 'admin_post_tcv_pro_ai_export', array( __CLASS__, 'export' ) );
    }

    /**
     * Ask only decision-grade questions. Instructions are sent once by the
     * transport, not repeated in each product JSON, to save input tokens.
     */
    public static function instructions() {
        return 'Review ONE WooCommerce product. Step 1: infer kind, function and usage context using ONLY declared.*; ' .
            'treat current.* taxonomy, canonical attributes and proposals as hypotheses to cross-check, not verified facts. Do not treat omitted or truncated attributes as missing facts. Step 2: check (a) contradictions ' .
            'in declared specifications, negations, units, materials or technology, (b) mismatched categories, ' .
            'concepts or local proposals, and (c) missing facts ESSENTIAL to product identity or use. ' .
            'Return at most 3 MATERIAL, actionable findings; omit generic SEO advice, cosmetic edits, optional ' .
            'missing fields, repeated points and introductory text. If no material problem, findings=[]. ' .
            'Use only input JSON: no web, invented specifications or certainty without evidence. ' .
            'Every finding must cite one NONEMPTY allowed evidence_ref, name the precise conflict, and state ' .
            'one feasible review action. Limits: kind/function/context <=90 characters each; field <=60, ' .
            'reason <=140, suggestion <=100, summary <=140 characters (one sentence). ' .
            'Use unknown/uncertain where necessary. Rate identity, specifications, classification, content ' .
            'and completeness 0-100 as editorial quality dimensions, NOT probabilities. ' .
            'Return JSON conforming to the schema only; never edit product data.';
    }

    public static function schema() {
        $str = array( 'type' => 'string' );
        $score = array( 'type' => 'integer' );
        $finding = array(
            'type' => 'object',
            'properties' => array(
                'field' => $str,
                'verdict' => array( 'type' => 'string', 'enum' => array( 'incorrect', 'doubtful', 'missing' ) ),
                'severity' => array( 'type' => 'string', 'enum' => array( 'high', 'medium', 'low' ) ),
                'reason' => $str,
                'evidence_ref' => array( 'type' => 'string', 'enum' => array(
                    'declared.title', 'declared.short_description', 'declared.description',
                    'declared.attributes', 'declared.brand', 'declared.sku', 'current.categories',
                    'current.concepts', 'current.proposals', 'current.canonical_attributes',
                ) ),
                'suggestion' => $str,
            ),
            'required' => array( 'field', 'verdict', 'severity', 'reason', 'evidence_ref', 'suggestion' ),
            'additionalProperties' => false,
        );
        return array(
            'type' => 'object',
            'properties' => array(
                'identity' => array(
                    'type' => 'object',
                    'properties' => array( 'kind' => $str, 'function' => $str, 'context' => $str ),
                    'required' => array( 'kind', 'function', 'context' ),
                    'additionalProperties' => false,
                ),
                'status' => array( 'type' => 'string', 'enum' => array( 'coherent', 'inconsistent', 'uncertain', 'insufficient_evidence' ) ),
                'evidence_sufficiency' => array( 'type' => 'string', 'enum' => array( 'adequate', 'limited', 'insufficient' ) ),
                'scores' => array(
                    'type' => 'object',
                    'properties' => array(
                        'identity' => $score, 'specifications' => $score, 'classification' => $score,
                        'content' => $score, 'completeness' => $score,
                    ),
                    'required' => array( 'identity', 'specifications', 'classification', 'content', 'completeness' ),
                    'additionalProperties' => false,
                ),
                'findings' => array( 'type' => 'array', 'items' => $finding ),
                'summary' => $str,
            ),
            'required' => array( 'identity', 'status', 'evidence_sufficiency', 'scores', 'findings', 'summary' ),
            'additionalProperties' => false,
        );
    }

    public static function register_operation() {
        if ( class_exists( 'TCAI_Engine', false ) ) {
            TCAI_Engine::register( self::OWNER, self::OPERATION, array(
                'label' => __( 'Revisión semántica integral de productos (solo diagnóstico)', 'taxocommerce-vocabulary-pro' ),
                'version' => self::CONTRACT_VERSION,
                'instructions' => self::instructions(),
                'schema' => self::schema(),
                'validator' => array( __CLASS__, 'validate_response' ),
            ) );
        }
    }

    public static function validate_response( $value ) {
        if ( ! is_array( $value ) || ! isset( $value['identity'], $value['scores'], $value['findings'], $value['summary'] ) ||
            ! is_array( $value['identity'] ) || ! is_array( $value['scores'] ) ||
            ! is_array( $value['findings'] ) || count( $value['findings'] ) > 3 ) {
            return false;
        }
        foreach ( array( 'kind', 'function', 'context' ) as $key ) {
            if ( ! isset( $value['identity'][ $key ] ) ||
                ! self::brief( $value['identity'][ $key ], 170 ) ) {
                return false;
            }
        }
        if ( ! self::brief( $value['summary'], 260 ) ) {
            return false;
        }
        foreach ( array( 'identity', 'specifications', 'classification', 'content', 'completeness' ) as $key ) {
            $score = $value['scores'][ $key ] ?? null;
            if ( ! is_int( $score ) || $score < 0 || $score > 100 ) {
                return false;
            }
        }
        if ( 'coherent' === ( $value['status'] ?? '' ) && $value['findings'] ) {
            return false;
        }
        if ( 'inconsistent' === ( $value['status'] ?? '' ) && ! $value['findings'] ) {
            return false;
        }
        foreach ( $value['findings'] as $finding ) {
            if ( ! is_array( $finding ) ||
                ! self::brief( $finding['field'] ?? null, 110 ) ||
                ! self::brief( $finding['reason'] ?? null, 260 ) ||
                ! self::brief( $finding['suggestion'] ?? null, 200 ) ) {
                return false;
            }
        }
        return true;
    }

    /** Reject verbose or multi-paragraph provider output rather than storing it as useful advice. */
    private static function brief( $value, $max_bytes ) {
        return is_string( $value ) && '' !== trim( $value ) &&
            strlen( $value ) <= $max_bytes && ! preg_match( '/[\\r\\n]/', $value );
    }

    /** Weighted editorial score, not a model confidence/probability. */
    public static function score( $scores ) {
        $weights = self::SCORE_WEIGHTS;
        $total = 0;
        foreach ( $weights as $key => $weight ) {
            $total += $weight * (int) ( $scores[ $key ] ?? 0 );
        }
        return (int) round( $total / 100 );
    }

    private static function clean( $value, $limit ) {
        return mb_substr( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) $value ) ) ), 0, $limit, 'UTF-8' );
    }

    /** Read actual product facts; do not send private customer/order information or unrestricted metadata. */
    public static function prepare( $product_id, $include_canonical = true ) {
        $post = get_post( absint( $product_id ) );
        if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status ) {
            return new WP_Error( 'tcv_ai_product', __( 'Producto no disponible para revisión.', 'taxocommerce-vocabulary-pro' ) );
        }
        $wc = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : false;
        $attributes = array();
        if ( $wc && method_exists( $wc, 'get_attributes' ) ) {
            foreach ( (array) $wc->get_attributes() as $attribute ) {
                if ( count( $attributes ) >= 12 ) {
                    break;
                }
                if ( ! is_object( $attribute ) ||
                    ! method_exists( $attribute, 'get_name' ) || ! method_exists( $attribute, 'get_options' ) ||
                    ! method_exists( $attribute, 'is_taxonomy' ) ) {
                    continue;
                }
                $name = $attribute->get_name();
                $terms = $attribute->is_taxonomy() ?
                    wp_get_post_terms( $post->ID, $name, array( 'fields' => 'names' ) ) : $attribute->get_options();
                if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
                    continue;
                }
                $values = array();
                foreach ( array_slice( $terms, 0, 5 ) as $term ) {
                    if ( is_scalar( $term ) ) {
                        $values[] = self::clean( $term, 72 );
                    }
                }
                if ( $values ) {
                    $attributes[] = array( 'name' => self::clean( $name, 70 ), 'values' => $values );
                }
            }
        }
        $cats = wp_get_post_terms( $post->ID, 'product_cat', array( 'fields' => 'names' ) );
        if ( is_wp_error( $cats ) ) {
            $cats = array();
        }
        $brands = array();
        foreach ( array( 'product_brand', 'pwb-brand', 'yith_product_brand' ) as $taxonomy ) {
            if ( taxonomy_exists( $taxonomy ) ) {
                $values = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
                if ( ! is_wp_error( $values ) ) {
                    $brands = array_merge( $brands, $values );
                }
            }
        }
        $concepts = TCV_Local_Enrichment::concepts( $post->ID );
        if ( null === $concepts ) {
            return new WP_Error( 'tcv_ai_source', __( 'No se pudo leer el vocabulario canónico.', 'taxocommerce-vocabulary-pro' ) );
        }
        $concept_rows = array();
        foreach ( array_slice( $concepts, 0, 15 ) as $row ) {
            $concept_rows[] = array( 'id' => absint( $row['id'] ), 'group' => self::clean( $row['semantic_group'], 40 ), 'label' => self::clean( $row['label'], 100 ) );
        }
        global $wpdb;
        $tables = TCV_Schema::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded canonical proposal read; WordPress has no API for this shared table.
        $proposals = $wpdb->get_results( $wpdb->prepare(
            'SELECT semantic_group,label,state,payload_json FROM %i WHERE product_id=%d AND active=1 ORDER BY updated_at DESC LIMIT 8',
            $tables['proposals'], $post->ID
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $proposals ) ) {
            return new WP_Error( 'tcv_ai_source', __( 'No se pudieron leer las propuestas locales.', 'taxocommerce-vocabulary-pro' ) );
        }
        $proposal_rows = array();
        foreach ( $proposals as $row ) {
            $proposal_rows[] = array(
                'group' => self::clean( $row['semantic_group'], 40 ),
                'label' => self::clean( $row['label'], 110 ),
                'state' => self::clean( $row['state'], 40 ),
            );
        }
        $canonical = array();
        $canonical_truncated = false;
        if ( $include_canonical ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read current bounded canonical facts; no native WordPress API for these tables.
            $rows = $wpdb->get_results( $wpdb->prepare(
                'SELECT a.nombre,p.valor_texto,p.valor_numero,p.valor_numero_max,p.unidad,t.nombre AS term_name FROM %i p JOIN %i a ON a.id=p.atributo_id AND a.activo=1 LEFT JOIN %i t ON t.id=p.termino_id AND t.atributo_id=a.id AND t.activo=1 WHERE p.product_id=%d ORDER BY p.atributo_id,p.id LIMIT 21',
                $tables['product_att'], $tables['attributes'], $tables['terms'], $post->ID
            ), ARRAY_A );
            if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
                return new WP_Error( 'tcv_ai_source', __( 'No se pudo leer el vocabulario canónico.', 'taxocommerce-vocabulary-pro' ) );
            }
            $canonical_truncated = count( $rows ) > 20;
            foreach ( array_slice( $rows, 0, 20 ) as $row ) {
                $canonical[] = array(
                    'name' => self::clean( $row['nombre'], 70 ),
                    'term' => self::clean( $row['term_name'], 100 ),
                    'text' => self::clean( $row['valor_texto'], 100 ),
                    'number' => self::clean( $row['valor_numero'], 40 ),
                    'number_max' => self::clean( $row['valor_numero_max'], 40 ),
                    'unit' => self::clean( $row['unidad'], 30 ),
                );
            }
        }
        $payload = array(
            'schema' => 'taxocommerce-product-review-v2',
            'product_id' => $post->ID,
            'declared' => array(
                'title' => self::clean( $post->post_title, 220 ),
                'sku' => self::clean( get_post_meta( $post->ID, '_sku', true ), 90 ),
                'short_description' => self::clean( $post->post_excerpt, 650 ),
                'description' => self::clean( $post->post_content, 2200 ),
                'brand' => array_slice( array_map( static function ( $s ) { return self::clean( $s, 70 ); }, $brands ), 0, 3 ),
                'attributes' => $attributes,
            ),
            'current' => array(
                'categories' => array_slice( array_map( static function ( $s ) { return self::clean( $s, 90 ); }, $cats ), 0, 8 ),
                'concepts' => $concept_rows,
                'proposals' => $proposal_rows,
                'canonical_attributes' => $canonical,
                'canonical_attributes_truncated' => $canonical_truncated,
            ),
        );
        $json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $json ) || strlen( $json ) > 11000 ) {
            return new WP_Error( 'tcv_ai_size', __( 'Los datos del producto superan el límite seguro del JSON.', 'taxocommerce-vocabulary-pro' ) );
        }
        return $payload;
    }

    /** Never trust a fabricated evidence reference from the provider. */
    public static function evidence_exists( $result, $input ) {
        foreach ( (array) ( $result['findings'] ?? array() ) as $finding ) {
            $path = (string) ( $finding['evidence_ref'] ?? '' );
            $parts = explode( '.', $path );
            if ( 2 !== count( $parts ) || ! isset( $input[ $parts[0] ][ $parts[1] ] ) ||
                empty( $input[ $parts[0] ][ $parts[1] ] ) ) {
                return false;
            }
        }
        return true;
    }

    public static function select_ids( $limit, $id_list, $category_id = 0, $order = 'id' ) {
        $limit = max( 1, min( 50, absint( $limit ) ) );
        $ids = array();
        if ( '' !== trim( (string) $id_list ) ) {
            foreach ( preg_split( '/[\s,;]+/', (string) $id_list ) as $part ) {
                if ( ! ctype_digit( $part ) ) {
                    return array();
                }
                $id = absint( $part );
                if ( $id && ! in_array( $id, $ids, true ) ) {
                    $ids[] = $id;
                }
                if ( count( $ids ) >= $limit ) {
                    break;
                }
            }
        } else {
            $args = array(
                'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids',
                'posts_per_page' => $limit, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
            );
            if ( $category_id ) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Explicit bounded product category selection.
                $args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( absint( $category_id ) ) ) );
            }
            $sort = in_array( $order, array( 'quality_asc', 'quality_desc', 'audit_asc', 'never' ), true );
            if ( $sort ) {
                $args['tcvp_product_queue_order'] = $order;
                add_filter( 'posts_clauses', array( 'TCV_Pro_Product_Queue', 'order_clauses' ), 20, 2 );
            }
            try {
                $query = new WP_Query( $args );
                $ids = array_map( 'absint', (array) $query->posts );
            } finally {
                if ( $sort ) {
                    remove_filter( 'posts_clauses', array( 'TCV_Pro_Product_Queue', 'order_clauses' ), 20 );
                }
            }
        }
        return $ids;
    }

    public static function job() {
        return (array) get_option( self::JOB, array() );
    }

    private static function result_records() {
        return (array) get_option( self::REVIEWS, array() );
    }

    public static function authorized() {
        return class_exists( 'TCAI_Engine', false ) && TCAI_Engine::enabled( self::OWNER );
    }

    /** A title alone is not enough to pay for a semantic diagnosis. */
    public static function context_sufficient( $input ) {
        $declared = $input['declared'] ?? array();
        if ( strlen( trim( (string) ( $declared['title'] ?? '' ) ) ) < 8 ) {
            return false;
        }
        return '' !== trim( (string) ( $declared['short_description'] ?? '' ) ) ||
            '' !== trim( (string) ( $declared['description'] ?? '' ) ) ||
            ! empty( $declared['attributes'] ) || ! empty( $input['current']['canonical_attributes'] );
    }

    /** Preview data and the transport's real budget reservation without calling the API. */
    public static function simulate( $product_id ) {
        $input = self::prepare( $product_id );
        if ( is_wp_error( $input ) ) {
            return $input;
        }
        $json = wp_json_encode( $input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $json ) ) {
            return new WP_Error( 'tcv_ai_size', __( 'Los datos del producto superan el límite seguro del JSON.', 'taxocommerce-vocabulary-pro' ) );
        }
        $report = array(
            'product_id' => absint( $product_id ),
            'json_bytes' => strlen( $json ),
            'context_sufficient' => self::context_sufficient( $input ),
            'reused' => false,
            'estimate' => null,
            'request_fingerprint' => TCV_Pro_AI_Request::fingerprint( self::OPERATION, $product_id, $json ),
        );
        if ( class_exists( 'TCAI_Engine', false ) && method_exists( 'TCAI_Engine', 'preview' ) ) {
            $estimate = TCAI_Engine::preview( self::OWNER, self::OPERATION, $json );
            if ( ! is_wp_error( $estimate ) ) {
                $report['estimate'] = $estimate;
                $fingerprint = hash( 'sha256', self::CONTRACT_VERSION . self::instructions() . (string) $estimate['model'] . $json );
                $reviews = self::result_records();
                $report['reused'] = isset( $reviews[ $fingerprint ] ) &&
                    'success' === ( $reviews[ $fingerprint ]['status'] ?? '' );
            }
        }
        return $report;
    }

    /** One product per explicit admin action; no cron, background job or automatic request. */
    public static function step( $expected = null ) {
        if ( ! self::authorized() ) {
            return new WP_Error( 'tcv_ai_disabled', __( 'Autoriza Vocabulary Pro en TaxoCommerce AI antes de continuar.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( ! add_option( self::LOCK, 'locked', '', false ) ) {
            return new WP_Error( 'tcv_ai_busy', __( 'Ya hay una revisión en curso.', 'taxocommerce-vocabulary-pro' ) );
        }
        try {
            $job = self::job();
            $cursor = absint( $job['cursor'] ?? 0 );
            if ( 'ready' !== ( $job['status'] ?? '' ) || ! isset( $job['ids'][ $cursor ] ) ) {
                return new WP_Error( 'tcv_ai_finished', __( 'No hay productos pendientes en la selección.', 'taxocommerce-vocabulary-pro' ) );
            }
            $product_id = absint( $job['ids'][ $cursor ] );
            $input = self::prepare( $product_id );
            if ( null !== $expected && ( ! is_array( $input ) || '' === $expected || ! hash_equals( TCV_Pro_AI_Request::fingerprint( self::OPERATION, $product_id, wp_json_encode( $input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ), $expected ) ) ) {
                return new WP_Error( 'tcv_ai_stale', __( 'La consulta ha cambiado o no está disponible. Vuelve a preparar el JSON.', 'taxocommerce-vocabulary-pro' ) );
            }
            if ( is_array( $input ) && ! self::context_sufficient( $input ) ) {
                return new WP_Error( 'tcv_ai_context', __( 'Faltan datos suficientes para una revisión útil. No se ha consultado la IA.', 'taxocommerce-vocabulary-pro' ) );
            }
            $record = array( 'product_id' => $product_id, 'at' => gmdate( 'c' ) );
            if ( is_wp_error( $input ) ) {
                $record['status'] = 'error';
                $record['reason'] = $input->get_error_code();
            } else {
                $json = wp_json_encode( $input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
                $settings = TCAI_Engine::settings();
                $fingerprint = hash( 'sha256', self::CONTRACT_VERSION . self::instructions() . (string) $settings['model'] . $json );
                $record['fingerprint'] = $fingerprint;
                $reviews = self::result_records();
                if ( isset( $reviews[ $fingerprint ] ) && 'success' === $reviews[ $fingerprint ]['status'] ) {
                    $record['status'] = 'reused';
                    $record['result'] = $reviews[ $fingerprint ]['result'];
                } else {
                    if ( null !== $expected ) {
                        $estimate = TCAI_Engine::preview( self::OWNER, self::OPERATION, $json );
                        if ( is_wp_error( $estimate ) || empty( $estimate['can_send'] ) ) {
                            return new WP_Error( 'tcv_ai_preflight', __( 'La consulta real no está preparada: revisa clave, autorización, configuración y presupuesto.', 'taxocommerce-vocabulary-pro' ) );
                        }
                    }
                    $answer = TCAI_Engine::execute( self::OWNER, self::OPERATION, $json );
                    if ( is_wp_error( $answer ) ) {
                        $record['status'] = 'error';
                        $record['reason'] = $answer->get_error_code();
                        // Errors requiring operator intervention should not consume the next product.
                        if ( in_array( $record['reason'], array( 'tcai_busy', 'tcai_budget', 'tcai_config', 'tcai_disabled', 'tcai_storage', 'tcai_http', 'tcai_incomplete', 'tcai_usage' ), true ) ) {
                            return $answer;
                        }
                    } elseif ( ! self::evidence_exists( $answer, $input ) ) {
                        $record['status'] = 'error';
                        $record['reason'] = 'tcv_ai_evidence';
                    } else {
                        $record['status'] = 'success';
                        $record['result'] = $answer;
                        $record['score'] = self::score( $answer['scores'] );
                        $ledger = TCAI_Engine::ledger();
                        $usage = end( $ledger['history'] );
                        if ( is_array( $usage ) && self::OWNER === ( $usage['plugin'] ?? '' ) &&
                            self::OPERATION === ( $usage['operation'] ?? '' ) ) {
                            $record['tokens_input'] = absint( $usage['input'] ?? 0 );
                            $record['tokens_output'] = absint( $usage['output'] ?? 0 );
                            $record['cost_micro_usd'] = absint( $usage['estimated'] ?? $usage['reserved'] ?? 0 );
                        }
                        $reviews[ $fingerprint ] = $record;
                        update_option( self::REVIEWS, array_slice( $reviews, -150, null, true ), false );
                    }
                }
            }
            $job['results'][] = $record;
            $job['cursor'] = $cursor + 1;
            $job['status'] = $job['cursor'] >= count( $job['ids'] ) ? 'completed' : 'ready';
            update_option( self::JOB, $job, false );
            return $record;
        } finally {
            delete_option( self::LOCK );
        }
    }

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_pro_ai_review' );
        $operation = isset( $_POST['review_operation'] ) && is_string( $_POST['review_operation'] )
            ? sanitize_key( wp_unslash( $_POST['review_operation'] ) ) : '';
        $message = '';
        if ( 'start' === $operation ) {
            $limit = isset( $_POST['review_limit'] ) ? absint( wp_unslash( $_POST['review_limit'] ) ) : 10;
            $ids_text = isset( $_POST['review_ids'] ) && is_string( $_POST['review_ids'] )
                ? sanitize_textarea_field( wp_unslash( $_POST['review_ids'] ) ) : '';
            $category = isset( $_POST['review_category'] ) && is_scalar( $_POST['review_category'] ) ? absint( wp_unslash( $_POST['review_category'] ) ) : 0;
            $order = isset( $_POST['review_order'] ) && is_string( $_POST['review_order'] ) ? sanitize_key( wp_unslash( $_POST['review_order'] ) ) : 'id';
            $ids = self::select_ids( $limit, $ids_text, $category, $order );
            if ( ! $ids ) {
                $message = __( 'La selección de productos está vacía o no es válida.', 'taxocommerce-vocabulary-pro' );
            } elseif ( get_option( self::LOCK, false ) ) {
                $message = __( 'Ya hay una revisión en curso.', 'taxocommerce-vocabulary-pro' );
            } else {
                update_option( self::JOB, array( 'status' => 'ready', 'ids' => $ids, 'cursor' => 0, 'results' => array(), 'created_at' => gmdate( 'c' ) ), false );
                delete_transient( 'tcv_pro_ai_review_simulation_' . get_current_user_id() );
                $message = __( 'Selección preparada. No se ha realizado ninguna llamada a IA.', 'taxocommerce-vocabulary-pro' );
            }
        } elseif ( 'simulate' === $operation ) {
            $job = self::job();
            $cursor = absint( $job['cursor'] ?? 0 );
            if ( 'ready' !== ( $job['status'] ?? '' ) || ! isset( $job['ids'][ $cursor ] ) ) {
                $message = __( 'No hay productos pendientes en la selección.', 'taxocommerce-vocabulary-pro' );
            } else {
                $result = self::simulate( absint( $job['ids'][ $cursor ] ) );
                if ( is_wp_error( $result ) ) {
                    $message = $result->get_error_message();
                } else {
                    set_transient( 'tcv_pro_ai_review_simulation_' . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
                    $message = __( 'Simulación terminada: cero consultas y cero créditos utilizados.', 'taxocommerce-vocabulary-pro' );
                }
            }
        } elseif ( 'step' === $operation ) {
            $simulation = get_transient( 'tcv_pro_ai_review_simulation_' . get_current_user_id() );
            $expected = is_array( $simulation ) ? (string) ( $simulation['request_fingerprint'] ?? '' ) : '';
            $result = self::step( $expected );
            delete_transient( 'tcv_pro_ai_review_simulation_' . get_current_user_id() );
            $message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Se ha registrado el diagnóstico del siguiente producto.', 'taxocommerce-vocabulary-pro' );
        }
        set_transient( 'tcv_pro_ai_review_notice_' . get_current_user_id(), $message, MINUTE_IN_SECONDS );
        wp_safe_redirect( add_query_arg( array( 'page' => 'taxocommerce-vocabulary-pro', 'tab' => 'semantic-ai' ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /** Export diagnostics only; never export the raw supplied product descriptions. */
    public static function export() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_pro_ai_export' );
        $job = self::job();
        if ( empty( $job['results'] ) ) {
            wp_die( esc_html__( 'No hay resultados para exportar.', 'taxocommerce-vocabulary-pro' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-semantic-review.json"' );
        echo wp_json_encode( array( 'schema' => 'tcv-pro-semantic-results-v1', 'job' => $job ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, not HTML; generated via wp_json_encode.
        exit;
    }

    private static function form_begin( $operation ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tcv_pro_ai_review">';
        echo '<input type="hidden" name="review_operation" value="' . esc_attr( $operation ) . '">';
        wp_nonce_field( 'tcv_pro_ai_review' );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<div class="wrap"><h2>' . esc_html__( 'Revisión semántica con IA', 'taxocommerce-vocabulary-pro' ) . '</h2>';
        echo '<p>' . esc_html__( 'La IA identifica el producto antes de contrastar categorías, conceptos y propuestas. Solo devuelve diagnósticos; nunca modifica el catálogo.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        $notice_key = 'tcv_pro_ai_review_notice_' . get_current_user_id();
        $message = get_transient( $notice_key );
        if ( $message ) {
            delete_transient( $notice_key );
            echo '<div class="notice notice-info"><p>' . esc_html( $message ) . '</p></div>';
        }
        if ( ! self::authorized() ) {
            echo '<p>' . esc_html__( 'Activa y autoriza Vocabulary Pro en TaxoCommerce AI para realizar consultas. La simulación funciona sin conexión.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'Cada solicitud consume créditos de IA y se descuenta del presupuesto mensual de TaxoCommerce AI. Una solicitud por pulsación; se reutilizan resultados idénticos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<details><summary>' . esc_html__( 'Criterios de valoración (0-100)', 'taxocommerce-vocabulary-pro' ) . '</summary><ul>';
        $dimensions = array(
            'identity' => __( 'Identidad del producto', 'taxocommerce-vocabulary-pro' ),
            'specifications' => __( 'Coherencia técnica', 'taxocommerce-vocabulary-pro' ),
            'classification' => __( 'Clasificación', 'taxocommerce-vocabulary-pro' ),
            'content' => __( 'Calidad editorial', 'taxocommerce-vocabulary-pro' ),
            'completeness' => __( 'Completitud de la información', 'taxocommerce-vocabulary-pro' ),
        );
        foreach ( self::SCORE_WEIGHTS as $key => $weight ) {
            echo '<li>' . esc_html( $dimensions[ $key ] ) . ': ' . esc_html( (string) $weight ) . '%</li>';
        }
        echo '</ul></details>';
        self::form_begin( 'start' );
        echo '<p><label>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' ) . ' ';
        wp_dropdown_categories( array( 'taxonomy' => 'product_cat', 'name' => 'review_category', 'hide_empty' => false, 'hierarchical' => true, 'show_option_all' => __( 'Todas las categorías', 'taxocommerce-vocabulary-pro' ) ) );
        echo '</label></p><p><label>' . esc_html__( 'Orden de selección', 'taxocommerce-vocabulary-pro' ) . ' <select name="review_order">';
        $orders = array(
            'quality_asc' => __( 'Peor puntuación local primero', 'taxocommerce-vocabulary-pro' ),
            'quality_desc' => __( 'Mejor puntuación local primero', 'taxocommerce-vocabulary-pro' ),
            'never' => __( 'Nunca auditados', 'taxocommerce-vocabulary-pro' ),
            'audit_asc' => __( 'Auditoría más antigua', 'taxocommerce-vocabulary-pro' ),
            'id' => 'ID',
        );
        foreach ( $orders as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
        }
        echo '</select></label></p><p>' . esc_html__( 'Si introduces IDs explícitos, tienen prioridad sobre la categoría y el orden.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<p><label>' . esc_html__( 'Máximo de productos (1-50)', 'taxocommerce-vocabulary-pro' ) . ' <input type="number" min="1" max="50" name="review_limit" value="10"></label></p>';
        echo '<p><label>' . esc_html__( 'IDs separados por comas (opcional; vacío = primeros productos publicados)', 'taxocommerce-vocabulary-pro' ) . '<br><textarea name="review_ids" rows="2" cols="65"></textarea></label></p>';
        submit_button( __( 'Preparar selección (sin coste)', 'taxocommerce-vocabulary-pro' ) );
        echo '</form>';
        $job = self::job();
        $total = count( (array) ( $job['ids'] ?? array() ) );
        if ( $total ) {
            echo '<h3>' . esc_html__( 'Ejecución', 'taxocommerce-vocabulary-pro' ) . '</h3>';
            echo '<p>' . esc_html( (string) absint( $job['cursor'] ?? 0 ) ) . ' / ' . esc_html( (string) $total ) . ' · ' . esc_html( (string) ( $job['status'] ?? '' ) ) . '</p>';
            echo '<details><summary>' . esc_html__( 'Productos seleccionados', 'taxocommerce-vocabulary-pro' ) . '</summary><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Producto', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Puntuación local', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Valoración', 'taxocommerce-vocabulary-pro' ) . ' (IA)</th></tr></thead><tbody>';
            $scores = array();
            foreach ( (array) ( $job['results'] ?? array() ) as $record ) {
                if ( isset( $record['result']['scores'] ) ) {
                    $scores[ absint( $record['product_id'] ) ] = self::score( $record['result']['scores'] );
                }
            }
            foreach ( (array) $job['ids'] as $selected_id ) {
                $selected_id = absint( $selected_id );
                $local = get_post_meta( $selected_id, TCV_Pro_Product_Queue::SCORE, true );
                echo '<tr><td>#' . esc_html( (string) $selected_id . ' ' . get_the_title( $selected_id ) ) . '</td><td>' . esc_html( is_numeric( $local ) ? (string) $local . '/100' : '—' ) . '</td><td>' . esc_html( isset( $scores[ $selected_id ] ) ? (string) $scores[ $selected_id ] . '/100' : '—' ) . '</td></tr>';
            }
            echo '</tbody></table></details>';
            if ( 'ready' === ( $job['status'] ?? '' ) ) {
                $next_id = absint( $job['ids'][ absint( $job['cursor'] ?? 0 ) ] ?? 0 );
                $preview = $next_id ? self::prepare( $next_id ) : null;
                if ( is_array( $preview ) ) {
                    TCV_Pro_AI_Request::render_bundle( self::OPERATION, $next_id, wp_json_encode( $preview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
                }
                self::form_begin( 'simulate' );
                submit_button( __( 'Simular revisión (sin API ni coste)', 'taxocommerce-vocabulary-pro' ), 'secondary' );
                echo '</form>';
                $simulation = get_transient( 'tcv_pro_ai_review_simulation_' . get_current_user_id() );
                $current_fingerprint = is_array( $preview ) ? TCV_Pro_AI_Request::fingerprint( self::OPERATION, $next_id, wp_json_encode( $preview, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) : '';
                $fresh_simulation = is_array( $simulation ) && $next_id === absint( $simulation['product_id'] ?? 0 ) && '' !== $current_fingerprint && hash_equals( $current_fingerprint, (string) ( $simulation['request_fingerprint'] ?? '' ) );
                if ( $fresh_simulation ) {
                    echo '<h4>' . esc_html__( 'Resultado de la simulación', 'taxocommerce-vocabulary-pro' ) . '</h4>';
                    echo '<p>' . esc_html__( 'Preguntas que recibirá la IA (sin respuestas simuladas):', 'taxocommerce-vocabulary-pro' ) . '</p>';
                    echo '<ol><li>' . esc_html__( '¿Qué es el producto, para qué sirve y en qué contexto se utiliza?', 'taxocommerce-vocabulary-pro' ) . '</li>';
                    echo '<li>' . esc_html__( '¿Hay contradicciones técnicas, negaciones o unidades incompatibles?', 'taxocommerce-vocabulary-pro' ) . '</li>';
                    echo '<li>' . esc_html__( '¿Las categorías, conceptos y propuestas corresponden a su identidad?', 'taxocommerce-vocabulary-pro' ) . '</li>';
                    echo '<li>' . esc_html__( '¿Falta algún dato imprescindible para identificarlo o utilizarlo?', 'taxocommerce-vocabulary-pro' ) . '</li></ol>';
                    echo '<p>' . esc_html__( 'JSON de entrada', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( number_format_i18n( absint( $simulation['json_bytes'] ) ) ) . ' bytes. ';
                    echo esc_html( ! empty( $simulation['context_sufficient'] ) ?
                        __( 'Contexto suficiente para consultar.', 'taxocommerce-vocabulary-pro' ) :
                        __( 'Información insuficiente: se bloquea la consulta de pago.', 'taxocommerce-vocabulary-pro' ) ) . '</p>';
                    $estimate = $simulation['estimate'] ?? null;
                    if ( is_array( $estimate ) ) {
                        echo '<p>' . esc_html__( 'Tokens de entrada aproximados', 'taxocommerce-vocabulary-pro' ) . ': ~' .
                            esc_html( number_format_i18n( absint( $estimate['input_tokens_approx'] ) ) ) . '. ';
                        echo esc_html__( 'Máximo de salida configurado', 'taxocommerce-vocabulary-pro' ) . ': ' .
                            esc_html( number_format_i18n( absint( $estimate['output_token_cap'] ) ) ) . '.</p>';
                        if ( ! empty( $estimate['settings_ready'] ) ) {
                            echo '<p>' . esc_html__( 'Reserva estimada por el motor', 'taxocommerce-vocabulary-pro' ) . ': ' .
                                esc_html( number_format_i18n( (int) $estimate['reserve_micro_usd'] / 1000000, 6 ) ) . ' USD; ' .
                                esc_html__( 'presupuesto disponible', 'taxocommerce-vocabulary-pro' ) . ': ' .
                                esc_html( number_format_i18n( (int) $estimate['available_micro_usd'] / 1000000, 6 ) ) . ' USD.</p>';
                        } else {
                            echo '<p>' . esc_html__( 'Configura modelo, tarifas y presupuesto para calcular el coste.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                        }
                        if ( ! empty( $simulation['reused'] ) ) {
                            echo '<p>' . esc_html__( 'Ya existe una respuesta idéntica guardada: no se solicitaría de nuevo.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                        } elseif ( empty( $estimate['can_send'] ) || empty( $simulation['context_sufficient'] ) ) {
                            echo '<p>' . esc_html__( 'La consulta real no está preparada: revisa clave, autorización, configuración y presupuesto.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                        } else {
                            echo '<p>' . esc_html__( 'Precomprobación correcta; el consumo real puede diferir.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                        }
                    } else {
                        echo '<p>' . esc_html__( 'Activa TaxoCommerce AI para consultar la estimación de tokens y presupuesto.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                    }
                    echo '<details><summary>' . esc_html__( 'Instrucciones exactas del modelo', 'taxocommerce-vocabulary-pro' ) . '</summary><pre style="white-space:pre-wrap;max-width:950px">' .
                        esc_html( self::instructions() ) . '</pre></details>';
                }
                echo '<p>' . esc_html__( 'La ejecución es manual y secuencial. No se envían solicitudes al cargar esta página.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                if ( self::authorized() && $fresh_simulation && ! empty( $simulation['context_sufficient'] ) && ( ! empty( $simulation['estimate']['can_send'] ) || ! empty( $simulation['reused'] ) ) ) {
                    self::form_begin( 'step' );
                    submit_button( __( 'Revisar siguiente producto con IA', 'taxocommerce-vocabulary-pro' ), 'primary' );
                    echo '</form>';
                }
            }
            if ( ! empty( $job['results'] ) ) {
                $export_url = wp_nonce_url( admin_url( 'admin-post.php?action=tcv_pro_ai_export' ), 'tcv_pro_ai_export' );
                echo '<p><a class="button" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Descargar diagnósticos JSON', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Producto', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Estado', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Valoración', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Consumo', 'taxocommerce-vocabulary-pro' ) . '</th><th>' . esc_html__( 'Diagnóstico', 'taxocommerce-vocabulary-pro' ) . '</th></tr></thead><tbody>';
                foreach ( (array) $job['results'] as $row ) {
                    $result = $row['result'] ?? array();
                    echo '<tr><td>#' . esc_html( (string) absint( $row['product_id'] ?? 0 ) ) . '</td>';
                    echo '<td>' . esc_html( (string) ( $row['status'] ?? '' ) ) . '</td>';
                    echo '<td>' . esc_html( isset( $result['scores'] ) ? self::score( $result['scores'] ) . '/100' : '—' );
                    if ( isset( $result['scores'] ) ) {
                        echo '<br><small>' . esc_html( implode( ' · ', array_map(
                            static function ( $key, $value ) { return $key . ': ' . $value; },
                            array_keys( $result['scores'] ), array_values( $result['scores'] )
                        ) ) ) . '</small>';
                    }
                    echo '</td><td>';
                    if ( isset( $row['tokens_input'] ) ) {
                        echo esc_html( (string) absint( $row['tokens_input'] ) . ' + ' . (string) absint( $row['tokens_output'] ) . ' tokens; ' .
                            number_format_i18n( absint( $row['cost_micro_usd'] ) / 1000000, 6 ) . ' USD' );
                    } else {
                        echo '—';
                    }
                    echo '</td><td>';
                    if ( $result ) {
                        echo '<strong>' . esc_html( (string) ( $result['identity']['kind'] ?? '' ) ) . '</strong>: ' . esc_html( (string) ( $result['summary'] ?? '' ) );
                        foreach ( (array) ( $result['findings'] ?? array() ) as $finding ) {
                            echo '<p><strong>' . esc_html( (string) $finding['field'] ) . ':</strong> ' . esc_html( (string) $finding['reason'] ) . ' (' . esc_html( (string) $finding['evidence_ref'] ) . ')</p>';
                        }
                    } else {
                        echo esc_html( (string) ( $row['reason'] ?? '' ) );
                    }
                    echo '</td></tr>';
                }
                echo '</tbody></table>';
            }
        }
        echo '</div>';
    }
}
