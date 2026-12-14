<?php
/**
 * Native WordPress/WooCommerce source adapters for the ten fixed lessons.
 *
 * Reads canonical WordPress/WooCommerce content plus the shared legacy-compatible
 * seo_faq / Vocabulary stores during the modular migration. No writes to source content.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-tcd-technical.php';
require_once __DIR__ . '/class-tcd-lexical.php';

final class TaxoCommerce_Dependiente_Sources {
    const GROUP_TAXONOMIES = array( 'tc_tipo', 'tc_rol', 'tc_semantic_tag' );
    const FAQ_TYPES = array( 'tc_faq', 'taxocommerce_faq', 'faq' );
    const L4_CANONICAL_REVISION = 'vocabulary-attributes-v1';

    public static function syllabus() {
        return array(
            1 => array(
                'key'=>'v2_l1_categories','name'=>'Mapa del catálogo',
                'source'=>'Categorías WooCommerce + Vocabulary',
                'objective'=>'Categorías, jerarquía y lenguaje básico con el que el cliente entiende las familias de producto.',
            ),
            2 => array(
                'key'=>'v2_l2_inventory','name'=>'Inventario y producto',
                'source'=>'Productos publicados: título, excerpt, descripción completa, SKU, etiquetas, atributos, marcas y categorías',
                'objective'=>'Leer todos los campos del catálogo y registrar sus huellas. Comprobar la adquisición e integridad mediante una muestra, sin preguntas ni ranking comercial.',
            ),
            3 => array(
                'key'=>'v2_l3_type_role','name'=>'TIPO y ROL',
                'source'=>'Vocabulary canónico + asignaciones a productos',
                'objective'=>'Aprender TIPO, ROL y las rutas semánticas principales del catálogo.',
            ),
            4 => array(
                'key'=>'v2_l4_features','name'=>'Características y necesidades',
                'source'=>'Productos + título, excerpt, descripción completa, atributos nativos y canónicos, etiquetas y Vocabulary',
                'objective'=>'Aprender características técnicas con unidades y evidencia, aplicaciones, plataformas y subtipos; comprobar su presencia en la memoria del producto.',
            ),
            5 => array(
                'key'=>'v2_l5_editorial','name'=>'Posts y páginas con Vocabulary común',
                'source'=>'Posts/páginas + Vocabulary',
                'objective'=>'Relacionar contenido editorial con catálogo mediante vocabulario canónico compartido.',
            ),
            6 => array(
                'key'=>'v2_l6_faq','name'=>'FAQs contextualizadas',
                'source'=>'TaxoCommerce FAQs (seo_faq)',
                'objective'=>'Aprender cada pregunta y respuesta dentro de su categoría o producto propietario.',
            ),
            7 => array(
                'key'=>'v2_l7_cross','name'=>'Relaciones cruzadas',
                'source'=>'Vocabulary usado por catálogo y contenido',
                'objective'=>'Comprender conceptos que conectan productos, categorías, posts y páginas.',
            ),
            8 => array(
                'key'=>'v2_l8_exam','name'=>'Examen integrado y regresión',
                'source'=>'Conocimiento aprendido en L1-L7',
                'objective'=>'Revisar conjuntamente las siete primeras lecciones y detectar deuda antes de continuar.',
            ),
            9 => array(
                'key'=>'v2_l9_product_language','name'=>'Necesidades y productos',
                'source'=>'Producto + TIPO/ROL + aplicaciones + atributos + texto',
                'objective'=>'Volver desde el lenguaje natural de una necesidad hasta la familia o producto adecuado.',
            ),
            10 => array(
                'key'=>'v2_l10_consolidation_debt','name'=>'Consolidación, deuda y regresión',
                'source'=>'Conocimiento L1-L9',
                'objective'=>'Consolidar lo aprendido, localizar deuda y verificar coherencia global del conocimiento.',
            ),
        );
    }

    public static function faq_type() {
        $types = apply_filters( 'taxocommerce_dependiente_faq_post_types', self::FAQ_TYPES );
        foreach ( (array) $types as $type ) {
            $type = sanitize_key( (string) $type );
            if ( $type && post_type_exists( $type ) ) {
                return $type;
            }
        }
        return '';
    }

    public static function semantic_taxonomies() {
        return array_values( array_filter( self::GROUP_TAXONOMIES, 'taxonomy_exists' ) );
    }

    public static function source_total( $lesson ) {
        global $wpdb;
        $lesson = absint( $lesson );
        if ( 1 === $lesson ) {
            $count = wp_count_terms( array( 'taxonomy'=>'product_cat', 'hide_empty'=>false ) );
            return is_wp_error( $count ) ? 0 : absint( $count );
        }
        if ( in_array( $lesson, array( 2, 4, 9 ), true ) ) {
            $counts = wp_count_posts( 'product' );
            return isset( $counts->publish ) ? absint( $counts->publish ) : 0;
        }
        if ( 3 === $lesson ) {
            $voc = $wpdb->prefix . 'seo_vocabulary';
            if ( ! self::table_exists( $voc ) ) return 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
            return absint( $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE active=1 AND semantic_group IN ('tipo','rol')", $voc )
            ) );
        }
        if ( 5 === $lesson ) {
            $posts = wp_count_posts( 'post' );
            $pages = wp_count_posts( 'page' );
            return absint( $posts->publish ?? 0 ) + absint( $pages->publish ?? 0 );
        }
        if ( 6 === $lesson ) {
            $faq = $wpdb->prefix . 'seo_faq';
            if ( ! self::table_exists( $faq ) ) return 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
            return absint( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE active=1", $faq ) ) );
        }
        if ( 7 === $lesson ) {
            $voc=$wpdb->prefix.'seo_vocabulary';
            $rel=$wpdb->prefix.'seo_object_vocabulary';
            if(!self::table_exists($voc)||!self::table_exists($rel))return 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
            return absint($wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM (
                    SELECT v.id
                    FROM %i v INNER JOIN %i r ON r.vocabulary_id=v.id
                    WHERE v.active=1
                    GROUP BY v.id
                    HAVING SUM(r.object_type='product' AND r.status=1)>0
                       AND SUM(r.object_type IN ('post','page') AND r.status=1)>0
                ) tc_cross", $voc, $rel )
            ));
        }
        if ( in_array( $lesson, array( 8, 10 ), true ) ) {
            return self::review_source_total( $lesson );
        }
        return 0;
    }

    public static function batch( $lesson, $cursor, $limit ) {
        $lesson = absint( $lesson );
        $cursor = max( 0, absint( $cursor ) );
        $limit = max( 1, min( 100, absint( $limit ) ) );

        if ( 1 === $lesson ) {
            return self::category_batch( $cursor, $limit );
        }
        if ( 3 === $lesson ) {
            return self::vocabulary_batch( $cursor, $limit );
        }
        if ( 6 === $lesson ) {
            return self::faq_batch( $cursor, $limit );
        }
        if ( 7 === $lesson ) {
            return self::cross_batch( $cursor, $limit );
        }
        if ( in_array( $lesson, array( 8, 10 ), true ) ) {
            return self::review_batch( $lesson, $cursor, $limit );
        }
        if ( 5 === $lesson ) {
            return self::post_batch( $lesson, $cursor, $limit, array( 'post', 'page' ) );
        }
        return self::post_batch( $lesson, $cursor, $limit, array( 'product' ) );
    }

    public static function product_item( $lesson, $id ) {
        $lesson = absint( $lesson );
        return in_array( $lesson, array( 2, 4, 9 ), true ) ? self::post_item( $lesson, absint( $id ) ) : null;
    }

    public static function content_item( $id ) {
        return self::post_item( 5, absint( $id ) );
    }

    public static function category_item( $id ) {
        $term = get_term( absint( $id ), 'product_cat' );
        return $term instanceof WP_Term ? self::term_item( 1, $term ) : null;
    }

    public static function faq_item( $id ) {
        global $wpdb;
        $table = $wpdb->prefix . 'seo_faq';
        if ( ! self::table_exists( $table ) ) return null;

        // Legacy FAQ schemas omit optional fields such as product_cat_id.
        // Read the stored row and let faq_row_item() normalize optional values.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $row = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE id=%d AND active=1 LIMIT 1',
                $table,
                absint( $id )
            ),
            ARRAY_A
        );
        return is_array( $row ) ? self::faq_row_item( $row ) : null;
    }

    public static function vocabulary_item( $id ) {
        global $wpdb;
        $voc = $wpdb->prefix . 'seo_vocabulary';
        $rel = $wpdb->prefix . 'seo_object_vocabulary';
        if ( ! self::table_exists( $voc ) ) return null;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT id,semantic_group,slug,label FROM %i WHERE id=%d AND active=1 LIMIT 1",
            $voc, absint( $id )
        ), ARRAY_A );
        if ( ! is_array( $row ) ) return null;
        $product_ids = array();
        if ( self::table_exists( $rel ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
            $product_ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare(
                "SELECT object_id FROM %i
                 WHERE object_type='product' AND vocabulary_id=%d AND status=1
                 ORDER BY object_id ASC LIMIT 200",
                $rel, absint( $row['id'] ?? 0 )
            ) ) );
        }
        $facts = array(
            'group'=>sanitize_key( (string) ( $row['semantic_group'] ?? '' ) ),
            'slug'=>sanitize_title( (string) ( $row['slug'] ?? '' ) ),
            'product_ids'=>$product_ids,
            'product_count'=>count( $product_ids ),
        );
        return self::item( 3, 'vocabulary', absint( $row['id'] ?? 0 ), (string) ( $row['label'] ?? '' ), '', $facts );
    }

    public static function cross_item( $id ) {
        global $wpdb;
        $id = absint( $id );
        if ( ! $id ) return null;

        $voc = $wpdb->prefix . 'seo_vocabulary';
        $rel = $wpdb->prefix . 'seo_object_vocabulary';
        if ( ! self::table_exists( $voc ) || ! self::table_exists( $rel ) ) return null;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT v.id,v.semantic_group,v.slug,v.label,
                    SUM(r.object_type='product' AND r.status=1) product_uses,
                    SUM(r.object_type IN ('post','page') AND r.status=1) editorial_uses
             FROM %i v
             INNER JOIN %i r ON r.vocabulary_id=v.id
             WHERE v.id=%d AND v.active=1
             GROUP BY v.id,v.semantic_group,v.slug,v.label
             LIMIT 1",
            $voc, $rel, $id
        ), ARRAY_A );
        if ( ! is_array( $row ) ) return null;

        return self::item( 7, 'cross', $id, (string) ( $row['label'] ?? '' ), '', array(
            'group'=>sanitize_key( (string) ( $row['semantic_group'] ?? '' ) ),
            'slug'=>sanitize_title( (string) ( $row['slug'] ?? '' ) ),
            'product_uses'=>absint( $row['product_uses'] ?? 0 ),
            'editorial_uses'=>absint( $row['editorial_uses'] ?? 0 ),
        ) );
    }

    public static function review_item( $lesson, $knowledge_id ) {
        global $wpdb;

        $lesson = absint( $lesson );
        $knowledge_id = absint( $knowledge_id );
        if ( ! in_array( $lesson, array( 8, 10 ), true ) || ! $knowledge_id ) return null;

        $table = TaxoCommerce_Dependiente_Academy::knowledge_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT id,lesson,source_type,source_id,title,context_json,status
             FROM %i WHERE id=%d LIMIT 1",
            $table, $knowledge_id
        ), ARRAY_A );
        if ( ! is_array( $row ) ) return null;

        $original_lesson = absint( $row['lesson'] ?? 0 );
        $original_type = sanitize_key( (string) ( $row['source_type'] ?? '' ) );
        $original_id = absint( $row['source_id'] ?? 0 );
        $stored_context = json_decode( (string) ( $row['context_json'] ?? '' ), true );
        $stored_context = is_array( $stored_context ) ? $stored_context : array();

        $fresh = self::live_source_item( $original_lesson, $original_type, $original_id );
        $original_context = $stored_context;
        $title = (string) ( $row['title'] ?? '' );
        $previous_status = sanitize_key( (string) ( $row['status'] ?? '' ) );

        if ( is_array( $fresh ) ) {
            $original_context = (array) ( $fresh['facts'] ?? array() );
            $title = (string) ( $fresh['title'] ?? $title );
            $previous_status = self::validate_snapshot( $fresh ) ? 'unlearned' : 'learned';
        }

        return self::item( $lesson, 'review', $knowledge_id, $title, '', array(
            'original_lesson'=>$original_lesson,
            'original_type'=>$original_type,
            'original_id'=>$original_id,
            'previous_status'=>$previous_status,
            'original_context'=>$original_context,
        ) );
    }

    private static function live_source_item( $lesson, $source_type, $source_id ) {
        $lesson = absint( $lesson );
        $source_type = sanitize_key( (string) $source_type );
        $source_id = absint( $source_id );
        if ( ! $source_id ) return null;

        if ( in_array( $lesson, array( 2, 4, 9 ), true ) || 'product' === $source_type ) {
            return self::product_item( $lesson, $source_id );
        }
        if ( 1 === $lesson || false !== strpos( $source_type, 'product_cat' ) ) {
            return self::category_item( $source_id );
        }
        if ( 3 === $lesson || 'vocabulary' === $source_type ) {
            return self::vocabulary_item( $source_id );
        }
        if ( 5 === $lesson && in_array( $source_type, array( 'post','page' ), true ) ) {
            return self::content_item( $source_id );
        }
        if ( 6 === $lesson || in_array( $source_type, array( 'faq','seo_faq' ), true ) ) {
            return self::faq_item( $source_id );
        }
        if ( 7 === $lesson || 'cross' === $source_type ) {
            return self::cross_item( $source_id );
        }
        if ( in_array( $lesson, array( 8, 10 ), true ) || 'review' === $source_type ) {
            return self::review_item( $lesson, $source_id );
        }
        return null;
    }

    private static function category_batch( $cursor, $limit ) {
        $terms = get_terms( array(
            'taxonomy'=>'product_cat','hide_empty'=>false,'number'=>$limit + 1,
            'offset'=>$cursor,'orderby'=>'term_id','order'=>'ASC',
        ) );
        if ( is_wp_error( $terms ) ) return $terms;
        $more = count( $terms ) > $limit;
        $terms = array_slice( $terms, 0, $limit );
        $items = array();
        foreach ( $terms as $term ) {
            if ( ! $term instanceof WP_Term ) continue;
            $items[] = self::term_item( 1, $term );
        }
        return array( 'items'=>array_values( array_filter( $items ) ), 'cursor'=>$cursor + count( $terms ), 'more'=>$more );
    }

    private static function post_batch( $lesson, $cursor, $limit, $types ) {
        $query = new WP_Query( array(
            'post_type'=>$types,'post_status'=>'publish','fields'=>'ids',
            'posts_per_page'=>$limit + 1,'offset'=>$cursor,'orderby'=>'ID','order'=>'ASC',
            'no_found_rows'=>true,'suppress_filters'=>false,'ignore_sticky_posts'=>true,
        ) );
        $ids = array_map( 'absint', (array) $query->posts );
        $more = count( $ids ) > $limit;
        $page_ids = array_slice( $ids, 0, $limit );
        $items = array();
        foreach ( $page_ids as $id ) {
            $item = self::post_item( $lesson, $id );
            if ( $item ) $items[] = $item;
        }
        return array( 'items'=>$items, 'cursor'=>$cursor + count( $page_ids ), 'more'=>$more );
    }

    /**
     * Read-only FAQ preflight for L6 and the administrator log.
     *
     * The original SEO plugin did not have product_cat_id, whereas the modern
     * FAQs module adds it. An additional column is not a reason to block L6.
     * Never migrate tables, enable records, or modify source content here.
     */
    public static function faq_diagnostics() {
        global $wpdb;
        $table = $wpdb->prefix . 'seo_faq';
        $diagnosis = array(
            'table' => $table,
            'exists' => false,
            'total' => null,
            'active' => null,
            'inactive' => null,
            'has_product_cat_id' => null,
            'missing_columns' => array(),
            'status' => 'missing_table',
            'message' => 'No existe la tabla de FAQs de esta instalación de WordPress.',
        );

        if ( ! self::table_exists( $table ) ) {
            return $diagnosis;
        }
        $diagnosis['exists'] = true;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
        if ( $wpdb->last_error || ! is_array( $columns ) || ! $columns ) {
            $diagnosis['status'] = 'schema_error';
            $diagnosis['message'] = 'No se pudieron inspeccionar las columnas de seo_faq: ' . sanitize_text_field( (string) $wpdb->last_error );
            return $diagnosis;
        }

        $columns = array_map( 'strtolower', array_map( 'strval', $columns ) );
        $required = array( 'id', 'object_type', 'object_id', 'question', 'answer', 'active' );
        $diagnosis['missing_columns'] = array_values( array_diff( $required, $columns ) );
        $diagnosis['has_product_cat_id'] = in_array( 'product_cat_id', $columns, true );

        if ( $diagnosis['missing_columns'] ) {
            $diagnosis['status'] = 'schema_incompatible';
            $diagnosis['message'] = 'La tabla seo_faq no tiene las columnas imprescindibles: ' . implode( ', ', $diagnosis['missing_columns'] ) . '. Las columnas sort_order y product_cat_id son opcionales.';
            return $diagnosis;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $counts = $wpdb->get_row(
            $wpdb->prepare(
                'SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN active=1 THEN 1 ELSE 0 END),0) AS active_count FROM %i',
                $table
            ),
            ARRAY_A
        );
        if ( $wpdb->last_error || ! is_array( $counts ) ) {
            $diagnosis['status'] = 'count_error';
            $diagnosis['message'] = 'No se pudo contar el material FAQ de L6: ' . sanitize_text_field( (string) $wpdb->last_error );
            return $diagnosis;
        }

        $diagnosis['total'] = absint( $counts['total'] ?? 0 );
        $diagnosis['active'] = absint( $counts['active_count'] ?? 0 );
        $diagnosis['inactive'] = max( 0, $diagnosis['total'] - $diagnosis['active'] );
        if ( 0 === $diagnosis['total'] ) {
            $diagnosis['status'] = 'empty_table';
            $diagnosis['message'] = 'La tabla seo_faq existe, pero está vacía. Comprueba que las FAQs se hayan importado a esta base de datos.';
        } elseif ( 0 === $diagnosis['active'] ) {
            $diagnosis['status'] = 'no_active_rows';
            $diagnosis['message'] = 'Hay ' . number_format_i18n( $diagnosis['total'] ) . ' FAQs, pero ninguna tiene active=1. Revisa el estado de las FAQs; Dependiente no las activa automáticamente.';
        } else {
            $diagnosis['status'] = 'ready';
            $diagnosis['message'] = 'Hay ' . number_format_i18n( $diagnosis['active'] ) . ' FAQs activas de ' . number_format_i18n( $diagnosis['total'] ) . ' registros.';
        }
        return $diagnosis;
    }

    private static function faq_batch( $cursor, $limit ) {
        global $wpdb;
        $table = $wpdb->prefix . 'seo_faq';
        if ( ! self::table_exists( $table ) ) {
            if ( $wpdb->last_error ) return new WP_Error( 'tcd_faq_source_query', sanitize_text_field( (string) $wpdb->last_error ) );
            // FAQs is optional. No installed table means no training material,
            // not an error: build_snapshot will audit the skipped lesson.
            return array( 'items'=>array(), 'cursor'=>$cursor, 'more'=>false );
        }

        // Optional legacy/modern FAQ fields vary. The batch size is bounded
        // to 100 and faq_row_item() maps missing optional values safely.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE active=1 ORDER BY id ASC LIMIT %d OFFSET %d',
                $table,
                $limit + 1,
                $cursor
            ),
            ARRAY_A
        );
        if ( $wpdb->last_error || ! is_array( $rows ) ) {
            return new WP_Error(
                'tcd_faq_source_query',
                'No se han podido leer las FAQs para L6: ' . sanitize_text_field( (string) $wpdb->last_error )
            );
        }
        if ( 0 === $cursor && ! $rows ) {
            $diagnosis = self::faq_diagnostics();
            $message = (string) $diagnosis['message'];
            if ( in_array( (string) $diagnosis['status'], array( 'empty_table', 'no_active_rows' ), true ) ) {
                return array( 'items'=>array(), 'cursor'=>$cursor, 'more'=>false );
            }
            if ( 'ready' === $diagnosis['status'] ) {
                $message .= ' Sin embargo, el lote de lectura devuelve 0 filas. Verifica la versión del plugin y el acceso SQL; no se considera una lección vacía.';
            }
            return new WP_Error( 'tcd_faq_source_empty', $message );
        }

        $more = count( $rows ) > $limit;
        $rows = array_slice( $rows, 0, $limit );
        $items = array();
        foreach ( $rows as $row ) {
            $item = self::faq_row_item( $row );
            if ( $item ) $items[] = $item;
        }
        if ( 0 === $cursor && ! $more && $rows && ! $items ) {
            return new WP_Error( 'tcd_faq_source_unusable', 'Hay FAQs activas, pero ninguna del lote contiene una pregunta válida. Revisa las preguntas en TaxoCommerce FAQs.' );
        }
        return array( 'items'=>$items, 'cursor'=>$cursor + count( $rows ), 'more'=>$more );
    }

    private static function faq_row_item( $row ) {
        $id = absint( $row['id'] ?? 0 );
        $question = trim( wp_strip_all_tags( (string) ( $row['question'] ?? '' ) ) );
        $answer = trim( wp_strip_all_tags( (string) ( $row['answer'] ?? '' ) ) );
        if ( ! $id || '' === $question ) return null;
        $object_type = absint( $row['object_type'] ?? 0 );
        $category_id = absint( $row['product_cat_id'] ?? 0 );
        $owner_type = 3 === $object_type ? 'product' : 'product_cat';
        $owner_id = 3 === $object_type
            ? absint( $row['object_id'] ?? 0 )
            : ( $category_id ?: absint( $row['object_id'] ?? 0 ) );
        $facts = array(
            'owner_type'=>$owner_type,'owner_id'=>$owner_id,
            'product_cat_id'=>$category_id,
            'answer'=>mb_substr( $answer, 0, 2500 ),
            'sort_order'=>absint( $row['sort_order'] ?? 0 ),
            'vocabulary'=>self::vocabulary_for_object( 'faq', $id ),
        );
        return self::item( 6, 'faq', $id, $question, 'Pregunta: '.$question.'. Respuesta: '.$answer, $facts );
    }

    private static function vocabulary_batch( $cursor, $limit ) {
        global $wpdb;
        $voc = $wpdb->prefix . 'seo_vocabulary';
        $rel = $wpdb->prefix . 'seo_object_vocabulary';
        $voc_exists = self::table_exists( $voc );
        if ( $wpdb->last_error ) return new WP_Error( 'tcd_vocabulary_query', sanitize_text_field( (string) $wpdb->last_error ) );
        if ( ! $voc_exists ) {
            return array( 'items'=>array(), 'cursor'=>$cursor, 'more'=>false );
        }
        $rel_exists = self::table_exists( $rel );
        if ( $wpdb->last_error ) return new WP_Error( 'tcd_vocabulary_query', sanitize_text_field( (string) $wpdb->last_error ) );
        // Vocabulary terms remain useful even if the optional object mapping
        // table has not yet been installed on a new site.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id,semantic_group,slug,label FROM %i
             WHERE active=1 AND semantic_group IN ('tipo','rol')
             ORDER BY id ASC LIMIT %d OFFSET %d",
            $voc, $limit + 1, $cursor
        ), ARRAY_A );
        if ( $wpdb->last_error || ! is_array( $rows ) ) {
            return new WP_Error( 'tcd_vocabulary_query', 'Error de lectura de Vocabulary: ' . sanitize_text_field( (string) $wpdb->last_error ) );
        }
        $more = count( $rows ) > $limit;
        $rows = array_slice( $rows, 0, $limit );
        $items = array();
        foreach ( $rows as $row ) {
            $id=absint($row['id']??0); if(!$id)continue;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
            $product_ids = array();
            if ( $rel_exists ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read live optional vocabulary links while building an immutable lesson snapshot.
                $product_ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT object_id FROM %i WHERE object_type='product' AND vocabulary_id=%d AND status=1 ORDER BY object_id ASC LIMIT 200",
                    $rel, $id
                ) );
                if ( $wpdb->last_error || ! is_array( $product_ids ) ) {
                    return new WP_Error( 'tcd_vocabulary_query', 'Error al consultar las relaciones de Vocabulary: ' . sanitize_text_field( (string) $wpdb->last_error ) );
                }
            }
            $facts=array(
                'group'=>sanitize_key((string)$row['semantic_group']),
                'slug'=>sanitize_title((string)$row['slug']),
                'product_ids'=>array_map('absint',(array)$product_ids),
                'product_count'=>count((array)$product_ids),
            );
            $items[]=self::item(3,'vocabulary',$id,(string)$row['label'],'',$facts);
        }
        return array('items'=>$items,'cursor'=>$cursor+count($rows),'more'=>$more);
    }

    private static function cross_batch( $cursor, $limit ) {
        global $wpdb;
        $voc=$wpdb->prefix.'seo_vocabulary';
        $rel=$wpdb->prefix.'seo_object_vocabulary';
        $voc_exists = self::table_exists( $voc );
        if ( $wpdb->last_error ) return new WP_Error( 'tcd_cross_query', sanitize_text_field( (string) $wpdb->last_error ) );
        $rel_exists = self::table_exists( $rel );
        if ( $wpdb->last_error ) return new WP_Error( 'tcd_cross_query', sanitize_text_field( (string) $wpdb->last_error ) );
        if ( ! $voc_exists || ! $rel_exists ) {
            return array( 'items'=>array(), 'cursor'=>$cursor, 'more'=>false );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT v.id,v.semantic_group,v.slug,v.label,
                    SUM(r.object_type='product' AND r.status=1) product_uses,
                    SUM(r.object_type IN ('post','page') AND r.status=1) editorial_uses
             FROM %i v INNER JOIN %i r ON r.vocabulary_id=v.id
             WHERE v.active=1
             GROUP BY v.id,v.semantic_group,v.slug,v.label
             HAVING product_uses>0 AND editorial_uses>0
             ORDER BY v.id ASC LIMIT %d OFFSET %d",
            $voc, $rel, $limit + 1,$cursor
        ),ARRAY_A);
        if ( $wpdb->last_error || ! is_array( $rows ) ) {
            return new WP_Error( 'tcd_cross_query', 'Error de lectura de relaciones Vocabulary: ' . sanitize_text_field( (string) $wpdb->last_error ) );
        }
        $more=count($rows)>$limit;
        $rows=array_slice($rows,0,$limit);
        $items=array();
        foreach($rows as $row){
            $items[]=self::item(7,'cross',absint($row['id']),(string)$row['label'],'',array(
                'group'=>sanitize_key((string)$row['semantic_group']),
                'slug'=>sanitize_title((string)$row['slug']),
                'product_uses'=>absint($row['product_uses']),
                'editorial_uses'=>absint($row['editorial_uses']),
            ));
        }
        return array('items'=>$items,'cursor'=>$cursor+count($rows),'more'=>$more);
    }


    private static function table_exists( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === (string) $table;
    }

    private static function vocabulary_for_object( $object_type, $object_id ) {
        global $wpdb;
        $voc=$wpdb->prefix.'seo_vocabulary';
        $rel=$wpdb->prefix.'seo_object_vocabulary';
        if(!self::table_exists($voc)||!self::table_exists($rel))return array();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $rows=$wpdb->get_results($wpdb->prepare(
            "SELECT v.id,v.semantic_group,v.slug,v.label
             FROM %i r INNER JOIN %i v ON v.id=r.vocabulary_id
             WHERE r.object_type=%s AND r.object_id=%d AND r.status=1 AND v.active=1
             ORDER BY v.semantic_group,v.id",
            $rel, $voc, sanitize_key($object_type),absint($object_id)
        ),ARRAY_A);
        $out=array();
        foreach((array)$rows as $row){
            $group=sanitize_key((string)$row['semantic_group']);
            if(!isset($out[$group]))$out[$group]=array();
            $out[$group][]=array(
                'id'=>absint($row['id']),'slug'=>sanitize_title((string)$row['slug']),'label'=>(string)$row['label']
            );
        }
        return $out;
    }

    private static function term_item( $lesson, $term ) {
        $id = absint( $term->term_id );
        $title = wp_strip_all_tags( (string) $term->name );
        $facts = array( 'taxonomy'=>$term->taxonomy, 'slug'=>$term->slug );
        $content = wp_strip_all_tags( (string) $term->description );
        if ( 1 === $lesson ) {
            $facts['parent'] = absint( $term->parent );
            $facts['ancestors'] = array_map( 'absint', (array) get_ancestors( $id, 'product_cat', 'taxonomy' ) );
            $facts['products'] = absint( $term->count );
            $facts['semantic_ids'] = self::category_semantic_ids( $id );
            $facts['vocabulary'] = self::vocabulary_for_object( 'product_cat', $id );
            $excerpt = get_term_meta( $id, 'excerpt', true );
            if ( is_string( $excerpt ) && '' !== trim( $excerpt ) ) {
                $content .= ' ' . wp_strip_all_tags( $excerpt );
            }
        }
        if ( 3 === $lesson ) {
            $facts['group'] = in_array( $term->taxonomy, array( 'tc_tipo', 'tc_rol' ), true )
                ? substr( $term->taxonomy, 3 ) : sanitize_key( (string) get_term_meta( $id, 'tc_semantic_group', true ) );
        }
        if ( 7 === $lesson ) {
            $objects = get_objects_in_term( $id, $term->taxonomy );
            $product_id = 0;
            $editorial_id = 0;
            if ( ! is_wp_error( $objects ) ) {
                foreach ( (array) $objects as $oid ) {
                    $post = get_post( absint( $oid ) );
                    if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
                        continue;
                    }
                    if ( 'product' === $post->post_type ) {
                        $product_id = absint( $oid );
                    } elseif ( in_array( $post->post_type, array( 'post','page' ), true ) ) {
                        $editorial_id = absint( $oid );
                    }
                    if ( $product_id && $editorial_id ) {
                        break;
                    }
                }
            }
            $facts['product_id'] = $product_id;
            $facts['editorial_id'] = $editorial_id;
        }
        return self::item( $lesson, 'term:' . $term->taxonomy, $id, $title, $content, $facts );
    }

    private static function category_semantic_ids( $category_id ) {
        $ids = get_term_meta( absint( $category_id ), '_taxocommerce_vocabulary_semantic_terms', true );
        return is_array( $ids ) ? array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 50 ) : array();
    }

    private static function post_item( $lesson, $id ) {
        $post = get_post( $id );
        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) return null;
        $title = wp_strip_all_tags( (string) $post->post_title );
        $body = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
        $facts = array(
            'post_type'=>$post->post_type,
            'modified_gmt'=>$post->post_modified_gmt,
            'vocabulary'=>self::vocabulary_for_object( $post->post_type, $id ),
        );

        if ( 5 === $lesson ) {
            $facts['tags'] = self::object_terms( $id, array( 'post_tag' ) );
        } else {
            $product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
            if ( ! $product ) return null;
            $facts['sku'] = (string) $product->get_sku();
            $facts['categories'] = self::object_terms( $id, array( 'product_cat' ) );
            $facts['brands'] = self::object_terms( $id, array( 'product_brand', 'pa_marca' ) );
            $facts['categories_detail'] = self::object_term_details( $id, array( 'product_cat' ) );
            $facts['brands_detail'] = self::object_term_details( $id, array( 'product_brand', 'pa_marca' ) );
            $facts['tags_detail'] = self::object_term_details( $id, array( 'product_tag' ) );
            $facts['short_description'] = wp_strip_all_tags( (string) $product->get_short_description() );
            $facts['vocabulary'] = self::vocabulary_for_object( 'product', $id );
            if ( 2 === $lesson ) {
                // Record complete native sources before the legacy preview is truncated.
                // The catalogue is the lexical corpus; do not duplicate its descriptions.
                $facts['lexical'] = TaxoCommerce_Dependiente_Lexical::snapshot( TaxoCommerce_Dependiente_Lexical::fields( $product ), false );
            }
            if ( in_array( $lesson, array( 4, 9 ), true ) ) {
                $facts['features'] = self::product_features( $id, $product );
                $facts['technical'] = TaxoCommerce_Dependiente_Technical::extract( $title, (string) $product->get_short_description(), (string) $post->post_content, $facts['features']['attribute_labels'] ?? array(), $facts['tags_detail'] );
            }
            if ( 4 === $lesson ) {
                $facts['canonical_attributes'] = self::canonical_product_attributes( $id );
            }
            if ( 9 === $lesson ) {
                // Prefer the most specific assigned category. Never use the
                // temporary "Nuevos productos" bucket in customer language.
                $category_label = 'herramientas';
                $category_depth = -1;
                $categories = wp_get_post_terms( $id, 'product_cat', array( 'fields'=>'all' ) );
                if ( ! is_wp_error( $categories ) ) {
                    foreach ( (array) $categories as $category ) {
                        if ( ! $category instanceof WP_Term ) continue;
                        if ( 'nuevos-productos' === sanitize_title( (string) $category->name ) ) continue;
                        $depth = $category->parent ? 1 : 0;
                        if ( $depth > $category_depth ) {
                            $category_label = (string) $category->name;
                            $category_depth = $depth;
                        }
                    }
                }
                // Keep derived v2 metadata stable so M12 signatures do not change with the exam wording.
                $need = self::snapshot_customer_need_v2(
                    $category_label,
                    (array) $facts['vocabulary'],
                    (array) $facts['features'],
                    $title
                );
                $facts['customer_need_category'] = $category_label;
                $facts['customer_need'] = $need['query'];
                $facts['customer_need_scope'] = $need['scope'];
                $facts['customer_need_qualifiers'] = $need['qualifiers'];
            }
            $body = (string) $product->get_short_description() . ' ' . $body;
        }
        return self::item( $lesson, $post->post_type, $id, $title, $body, $facts );
    }


    /**
     * Build an independent customer need, not a copy of the product title.
     * Generic family requests and product-specific requests must have different
     * evaluation criteria; only source-backed attributes and model/dimension
     * qualifiers make a request specific.
     */
    /**
     * Rebuild L9 evaluation language from the *sealed* knowledge snapshot.
     * Historical rows kept customer_need="Necesito ..." even after the
     * generator changed. Reading that stale sentence prevented the new
     * evaluation/ranking from being exercised.
     *
     * This method deliberately does not read live product data or write to
     * WordPress; the same snapshot gives the same independent query.
     */
    public static function customer_need_from_facts( $facts, $title, $linguistic_legacy = false ) {
        $facts = is_array( $facts ) ? $facts : array();
        $title = (string) $title;
        $category = trim( (string) ( $facts['customer_need_category'] ?? '' ) );
        if ( '' === $category || 'nuevos-productos' === sanitize_title( $category ) ) {
            $category = '';
            $best = -1;
            foreach ( (array) ( $facts['categories_detail'] ?? array() ) as $term ) {
                if ( ! is_array( $term ) || 'product_cat' !== (string) ( $term['taxonomy'] ?? 'product_cat' ) ) continue;
                $name = trim( (string) ( $term['name'] ?? '' ) );
                if ( '' === $name || 'nuevos-productos' === sanitize_title( $name ) ) continue;
                $score = self::need_label_overlap( $name, $title );
                if ( $score > $best ) {
                    $best = $score;
                    $category = $name;
                }
            }
        }
        if ( '' === $category ) $category = 'herramientas';
        // M11 tests the preservation of all archived semantic conditions, not
        // the retrieval of a product. Keep that independent linguistic exam stable.
        if ( $linguistic_legacy ) {
            return self::snapshot_customer_need_v2( $category, (array) ( $facts['vocabulary'] ?? array() ), (array) ( $facts['features'] ?? array() ), $title );
        }
        return self::customer_need_for_product(
            $category,
            (array) ( $facts['vocabulary'] ?? array() ),
            (array) ( $facts['features'] ?? array() ),
            $title,
            $facts
        );
    }

    /**
     * Prefer the product's real function to a generic Vocabulary label.
     * Scores use only source text and source classifications, not exam IDs.
     */
    private static function need_label_overlap( $label, $title ) {
        $title_tokens = array_fill_keys( array_filter( explode( '-', sanitize_title( (string) $title ) ) ), true );
        $ignore = array_flip( array( 'de', 'del', 'la', 'el', 'los', 'las', 'y', 'para',
            'con', 'una', 'uno', 'vevor', 'kit', 'juego', 'herramienta', 'herramientas',
            'equipo', 'equipamiento', 'producto', 'accesorio', 'accesorios' ) );
        $matched = 0;
        foreach ( explode( '-', sanitize_title( (string) $label ) ) as $token ) {
            if ( strlen( $token ) < 4 || isset( $ignore[ $token ] ) ) continue;
            if ( isset( $title_tokens[ $token ] ) ) $matched++;
        }
        return $matched;
    }


    /**
     * Build a source-backed question without altering the grading scope or
     * historical snapshot signatures. This is a lexical formulation, not an
     * inference of missing technical properties.
     */
    public static function customer_need_for_product( $category, $vocabulary, $features, $title, $facts = array() ) {
        $legacy = self::snapshot_customer_need_v2( $category, $vocabulary, $features, $title );
        $title = self::need_plain_text( $title );
        $description = mb_substr( self::need_plain_text( $facts['short_description'] ?? '' ), 0, 1200 );
        $specs = self::need_measurements( $title );
        $clauses = preg_split( '/[,;|](?!\d)|\s*\(/u', $title, -1, PREG_SPLIT_NO_EMPTY );
        $focus = trim( (string) ( $clauses[0] ?? $title ), " \t\n\r\0\x0B,;:()-" );

        // Preserve the actual product phrase instead of replacing it with a
        // broad or incorrect family. Include a complete first specification
        // only if it belongs to this clause and fits the bounded phrase.
        $first_spec = $specs[0] ?? null;
        if ( $first_spec && $first_spec[1] < strlen( $focus ) ) {
            $prefix = trim( substr( $title, 0, $first_spec[1] ) );
            $complete = trim( substr( $title, 0, $first_spec[1] + strlen( $first_spec[0] ) ) );
            if ( '' !== $prefix ) {
                $focus = mb_strlen( $complete ) <= 112 ? $complete : $prefix;
            }
        }
        $focus = self::need_bounded_phrase( $focus, 112 );
        $evidence = $title . ' ' . $description;

        // A corroborated family label can supply missing context, but never
        // replace an identifiable title or require an optional plugin.
        $labels = array();
        foreach ( array( 'subtipo', 'tipo', 'rol' ) as $group ) {
            foreach ( array_slice( (array) ( $vocabulary[$group] ?? array() ), 0, 8 ) as $row ) {
                if ( ! is_array( $row ) ) continue;
                $label = self::need_plain_text( $row['label'] ?? $row['name'] ?? '' );
                if ( $label && self::need_corroborated( $label, $evidence ) ) $labels[] = $label;
            }
        }
        foreach ( array_merge( array( $category ), array_column( array_filter( (array) ( $facts['categories_detail'] ?? array() ), 'is_array' ), 'name' ) ) as $label ) {
            $label = self::need_plain_text( $label );
            if ( $label && 'nuevos-productos' !== sanitize_title( $label ) && self::need_corroborated( $label, $evidence ) ) $labels[] = $label;
        }
        if ( '' === $focus ) {
            $focus = $labels ? self::need_bounded_phrase( $labels[0], 112 ) : self::need_bounded_phrase( $title, 112 );
        }
        if ( '' === $focus ) return $legacy;

        $query = 'Busco ' . $focus;
        $details = array();
        $previous_end = 0;
        foreach ( $specs as $spec ) {
            list( $value, $offset ) = $spec;
            // Keep the label immediately preceding a measurement where it
            // supplies the meaning (e.g. maximum aperture vs jaw width).
            $context = trim( substr( $title, $previous_end, max( 0, $offset - $previous_end ) ), " \t\n\r\0\x0B,;:()-" );
            $previous_end = $offset + strlen( $value );
            if ( self::need_contains( $query, $value ) ) continue;
            $context = (string) preg_replace( '/^(?:y|and|et|und|en|con|with)\s+/iu', '', $context );
            $words = preg_split( '/\s+/u', $context, -1, PREG_SPLIT_NO_EMPTY );
            if ( count( $words ) > 6 || ( $context && self::need_corroborated( $context, $query ) ) ) $context = '';
            $detail = trim( ( $context ? $context . ' ' : '' ) . $value );
            if ( ! self::need_contains( implode( ' ', $details ), $value ) ) $details[] = $detail;
            if ( count( $details ) >= 4 ) break;
        }

        // Preserve explicit negative constraints and complete model tokens.
        // No ID, SKU or search result is supplied to the question builder.
        if ( preg_match_all( '/\b(?:sin|without|sans|ohne|zonder)\s+[\p{L}][\p{L}-]*(?:\s+(?:de|of|en)\s+[\p{L}][\p{L}-]*)?/iu', $title, $negative ) ) {
            foreach ( array_slice( $negative[0], 0, 2 ) as $constraint ) {
                if ( ! self::need_contains( $query . ' ' . implode( ' ', $details ), $constraint ) ) array_unshift( $details, $constraint );
            }
        }
        if ( preg_match_all( '/(?<![\p{L}\p{N}])[A-Z]{1,6}-?\d{2,}[A-Z0-9]*(?:[-\/][A-Z0-9]+)*(?![\p{L}\p{N}])/u', $title, $models ) ) {
            foreach ( array_slice( $models[0], 0, 2 ) as $model ) {
                if ( ! self::need_contains( $query . ' ' . implode( ' ', $details ), $model ) ) array_unshift( $details, $model );
            }
        }

        // Attributes are explicit source facts, not guessed uses. Do not
        // arbitrarily select one value from a variation list.
        $attributes = array();
        foreach ( array_slice( (array) ( $features['attribute_labels'] ?? array() ), 0, 24, true ) as $name => $values ) {
            $name = self::need_plain_text( $name );
            $values = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'need_plain_text' ), array_filter( (array) $values, 'is_scalar' ) ) ) ) );
            if ( '' === $name || 1 !== count( $values ) || preg_match( '/\b(?:id|sku|ean|gtin|upc|url|slug)\b/i', $name ) ) continue;
            $value = $values[0];
            $candidate = $name . ' ' . $value;
            if ( mb_strlen( $candidate ) > 60 || self::need_contains( $query . ' ' . implode( ' ', $details ), $value ) ) continue;
            $priority = ( preg_match( '/\d/u', $value ) ? 2 : 0 ) + ( self::need_corroborated( $value, $evidence ) ? 1 : 0 );
            $attributes[] = array( 'text' => $candidate, 'priority' => $priority );
        }
        usort( $attributes, static function ( $a, $b ) {
            return ( $b['priority'] <=> $a['priority'] ) ?: strcmp( $a['text'], $b['text'] );
        } );
        foreach ( array_slice( $attributes, 0, 2 ) as $attribute ) $details[] = $attribute['text'];

        // At most one corroborated context label, not a chain of taxonomy
        // labels. Labels whose words are already in the request are redundant.
        foreach ( array( 'aplicacion', 'plataforma' ) as $group ) {
            foreach ( array_slice( (array) ( $vocabulary[$group] ?? array() ), 0, 8 ) as $row ) {
                if ( ! is_array( $row ) ) continue;
                $label = self::need_plain_text( $row['label'] ?? $row['name'] ?? '' );
                if ( $label && self::need_corroborated( $label, $evidence ) ) $labels[] = $label;
            }
        }
        foreach ( array_values( array_unique( $labels ) ) as $label ) {
            if ( ! self::need_corroborated( $label, $query . ' ' . implode( ' ', $details ) ) && mb_strlen( $label ) <= 55 ) {
                $details[] = $label;
                break;
            }
        }
        $brands = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'need_plain_text' ), array_column( array_filter( (array) ( $facts['brands_detail'] ?? array() ), 'is_array' ), 'name' ) ) ) ) );
        if ( 1 === count( $brands ) && ! self::need_contains( $query, $brands[0] ) && mb_strlen( $brands[0] ) <= 30 ) {
            $details[] = $brands[0];
        }

        // Respect the public endpoint's maximum length. Append whole
        // evidence phrases rather than cutting a dimension or unit.
        foreach ( array_values( array_unique( $details ) ) as $detail ) {
            $detail = self::need_plain_text( $detail );
            if ( '' === $detail || self::need_contains( $query, $detail ) ) continue;
            $next = $query . ', ' . $detail;
            if ( mb_strlen( $next ) <= 180 ) $query = $next;
        }
        return array(
            'query' => sanitize_text_field( $query ),
            'scope' => $legacy['scope'],
            'qualifiers' => array_values( array_unique( array_column( $specs, 0 ) ) ),
        );
    }


    /**
     * Independent L9 exam contract. Do not alter archived signatures or M11
     * linguistic questions. Only ask for conditions we can cite and verify.
     */
    public static function l9_exam_need( $facts, $title ) {
        $facts = (array) $facts;
        $title = self::need_plain_text( $title );
        $out = array( 'query'=>'', 'scope'=>'family', 'requirements'=>array(), 'preferences'=>array(),
            'source_valid'=>null, 'question_valid'=>false, 'reason'=>'family_not_verifiable',
            'exam_revision'=>'l9-evidence-v2', 'exam_depth'=>'full', 'omitted'=>array() );
        if ( '' === $title ) {
            $out['source_valid'] = false;
            $out['reason'] = 'source_title_missing';
            return $out;
        }

        $facts['title'] = $title;
        $brands = self::l9_brand_names( $facts );
        $labels = array();
        foreach ( (array) ( $facts['categories_detail'] ?? array() ) as $term ) {
            if ( is_array( $term ) && 'product_cat' === ( $term['taxonomy'] ?? 'product_cat' ) ) {
                $labels[] = array( 'value'=>self::need_plain_text( $term['name'] ?? '' ), 'evidence'=>'category+title' );
            }
        }
        foreach ( array( 'subtipo', 'tipo' ) as $group ) {
            foreach ( (array) ( $facts['vocabulary'][ $group ] ?? array() ) as $term ) {
                if ( is_array( $term ) ) $labels[] = array( 'value'=>self::need_plain_text( $term['label'] ?? $term['name'] ?? '' ), 'evidence'=>'vocabulary:' . $group . '+title' );
            }
        }
        $family = null;
        foreach ( $labels as $label ) {
            $value = $label['value'];
            if ( ! $value || in_array( sanitize_title( $value ), array( 'nuevos-productos', 'herramientas', 'tools', 'products', 'productos', 'accessories', 'accesorios', 'equipamiento', 'equipment' ), true ) ) continue;
            if ( mb_strlen( $value ) > 80 || ! self::l9_title_family( $title, $value, $brands ) ) continue;
            if ( null === $family || mb_strlen( $value ) > mb_strlen( $family['value'] ) ) $family = $label;
        }
        // Coordinated/long category names can describe several branches.
        // Fall back to the product head corroborated by a native category,
        // not an arbitrary word anywhere in the title or Vocabulary alone.
        if ( null === $family ) {
            foreach ( $labels as $label ) {
                if ( 'category+title' !== $label['evidence'] ) continue;
                $head = self::l9_family_head( $label['value'] );
                if ( ! $head || in_array( sanitize_title( $head ), array( 'herramientas','herramienta','tools','tool','productos','products','equipos','equipamiento','equipment','accesorios','accessories','juegos','juego','sets','set','kits','kit','material','componentes','components','nuevos' ), true ) ) continue;
                if ( ! self::l9_title_family( $title, $head, $brands ) ) continue;
                $phrase = self::l9_title_family_phrase( $title, $head, $brands );
                $family = array( 'value'=>$phrase, 'evidence'=>'category_head+title', 'category_hint'=>$label['value'] );
                $out['exam_depth'] = 'family_head_fallback';
                $out['omitted'][] = array( 'value'=>$label['value'], 'reason'=>'unverified_family_qualifiers' );
                break;
            }
        }
        if ( null === $family ) return $out;
        $family['kind'] = 'family';
        $out['requirements'][] = $family;
        $out['query'] = 'Busco ' . $family['value'];

        // An explicitly named, single-valued native attribute is stronger
        // evidence than a number taken out of its title context. Never choose
        // an arbitrary option from a variable product's attribute list.
        $attributes = self::l9_attributes( $facts );
        $model = null;
        foreach ( $attributes as $key => $attribute ) {
            if ( 1 !== count( $attribute['values'] ) ) continue;
            $value = $attribute['values'][0];
            if ( in_array( $key, array( 'modelo', 'model', 'modell', 'modele', 'modelnummer' ), true )
                && preg_match( '/^(?=.*[a-z])(?=.*\d)[a-z0-9][a-z0-9\/._-]{2,39}$/i', $value )
                && self::need_contains( $title, $value ) && 1 === count( $brands ) && self::need_contains( $title, $brands[0] ) ) {
                $model = array( 'kind'=>'model', 'field'=>$key, 'label'=>$attribute['label'], 'value'=>$value, 'evidence'=>'native_attribute+title' );
                break;
            }
        }
        $technical = (array) ( $facts['technical']['specs'] ?? array() );
        $conflicts = (array) ( $facts['technical']['conflicts'] ?? array() );
        if ( $technical ) {
            // A technical need is a product family plus verified conditions,
            // not an arbitrary source SKU or automatic brand preference.
            $out['exam_revision'] = 'l9-technical-v3';
            $priority = array( 'voltage','power','percussion','power_source','torque','pressure','battery_capacity','speed','current','frequency','diameter','length','width','height','weight' );
            foreach ( $priority as $field ) {
                if ( empty( $technical[$field]['value'] ) ) continue;
                $spec = $technical[$field];
                $part = TaxoCommerce_Dependiente_Technical::label( $field, $spec['value'] );
                if ( count( $out['requirements'] ) >= 4 || mb_strlen( $out['query'] . ', ' . $part ) > 180 ) {
                    $out['omitted'][] = array('field'=>$field,'reason'=>'bounded_technical_requirements');
                    continue;
                }
                $out['query'] .= ', ' . $part;
                $out['requirements'][] = array('kind'=>'technical','field'=>$field,'value'=>$spec['value'],'evidence'=>$spec['sources'] ?? array());
            }
            foreach ( $conflicts as $field=>$values ) $out['omitted'][] = array('field'=>$field,'reason'=>'conflicting_source_values','values'=>$values);
            $out['scope'] = count($out['requirements']) > 1 ? 'requirements' : 'family';
        } elseif ( $conflicts ) {
            $out['reason'] = 'conflicting_technical_source_values';
            $out['exam_revision'] = 'l9-technical-v3';
            $out['omitted'] = $conflicts;
            return $out;
        } elseif ( $model ) {
            $out['query'] = 'Busco ' . $brands[0] . ' ' . $model['value'];
            $out['scope'] = 'identity';
            $out['requirements'] = array(
                array( 'kind'=>'brand', 'value'=>$brands[0], 'evidence'=>'native_brand' ),
                $model,
            );
        } else {
            if ( 1 === count( $brands ) && self::need_contains( $title, $brands[0] ) ) {
                $out['requirements'][] = array( 'kind'=>'brand', 'value'=>$brands[0], 'evidence'=>'native_brand+title' );
                $out['query'] .= ', marca ' . $brands[0];
            }
            $selected = 0;
            foreach ( $attributes as $key => $attribute ) {
                if ( 1 !== count( $attribute['values'] ) ) {
                    $out['omitted'][] = array( 'field'=>$key, 'reason'=>'multiple_values' );
                    continue;
                }
                if ( $selected >= 4 ) {
                    $out['omitted'][] = array( 'field'=>$key, 'reason'=>'bounded_attributes' );
                    continue;
                }
                $value = $attribute['values'][0];
                if ( in_array( $key, array( 'modelo', 'model', 'modell', 'modele', 'modelnummer', 'marca', 'brand', 'marque', 'marke', 'merk' ), true ) ) continue;
                $part = $attribute['label'] . ' ' . $value;
                if ( mb_strlen( $part ) > 65 || mb_strlen( $out['query'] . ', ' . $part ) > 180 ) {
                    $out['omitted'][] = array( 'field'=>$key, 'value'=>$value, 'reason'=>'query_length' );
                    continue;
                }
                $out['query'] .= ', ' . $part;
                $out['requirements'][] = array( 'kind'=>'attribute', 'field'=>$key, 'label'=>$attribute['label'], 'value'=>$value, 'evidence'=>$attribute['evidence'] ?? 'native_attribute' );
                ++$selected;
            }
            // Preserve a complete title measurement as a requirement only
            // when its role is not ambiguous: the quantity follows the
            // family name directly. Other title measurements are recorded,
            // not silently reinterpreted as technical conditions.
            $specs = self::need_measurements( $title );
            $unresolved = false;
            foreach ( $specs as $spec ) {
                $value = $spec[0];
                $covered = false;
                foreach ( $out['requirements'] as $requirement ) {
                    if ( 'attribute' === $requirement['kind'] && self::l9_value( $requirement['value'] ) === self::l9_value( $value ) ) {
                        $covered = true;
                        break;
                    }
                }
                if ( $covered ) continue;
                $prefix = trim( substr( $title, 0, $spec[1] ) );
                if ( 1 === count( $specs ) && self::l9_direct_measurement( $prefix, $family['value'], $brands ) ) {
                    foreach ( $out['requirements'] as $requirement ) {
                        if ( 'attribute' === $requirement['kind'] && self::l9_distinct_quantity( $requirement['value'], $value ) ) {
                            // Different quantities of the same unit can refer to
                            // different roles. Do not assert a contradiction or
                            // construct an ambiguous question without evidence.
                            $out['reason'] = 'measurement_roles_conflict_or_ambiguous';
                            return $out;
                        }
                    }
                }
                if ( 1 === count( $specs ) && self::l9_direct_measurement( $prefix, $family['value'], $brands )
                    && mb_strlen( $out['query'] . ', ' . $value ) <= 180 ) {
                    $out['query'] .= ', ' . $value;
                    $out['requirements'][] = array( 'kind'=>'title_measurement', 'value'=>$value, 'evidence'=>'title:direct_family_quantity' );
                } else {
                    $out['omitted'][] = array( 'value'=>$value, 'reason'=>'measurement_role_not_verifiable' );
                    $unresolved = true;
                }
            }
            // Do not turn a poorly described technical product into an
            // artificially easy family-only exam.
            // Explicit exclusions must not be silently changed into positive
            // requirements or dropped from a technical exam.
            if ( preg_match( '/\b(?:sin|without|sans|ohne|zonder)\s+[\p{L}]/iu', $title ) ) {
                $out['omitted'][] = array( 'reason'=>'negative_constraint_requires_review' );
                $unresolved = true;
            }
            if ( $unresolved ) {
                // A simpler, explicitly labelled exam is useful even when
                // some measurements cannot be assigned a verified role.
                // Never drop an explicit exclusion or a conflicting value.
                if ( preg_match( '/\b(?:sin|without|sans|ohne|zonder)\s+[\p{L}]/iu', $title ) ) {
                    $out['reason'] = 'technical_requirements_not_verifiable';
                    return $out;
                }
                $technical = array_filter( $out['requirements'], static function ( $requirement ) { return in_array( $requirement['kind'], array( 'attribute', 'title_measurement' ), true ); } );
                $out['exam_depth'] = $technical ? 'partial_requirements' : 'family_only_fallback';
            }
            if ( count( $out['requirements'] ) > 1 ) $out['scope'] = 'requirements';
        }

        if ( 'full' === $out['exam_depth'] && $out['omitted'] ) $out['exam_depth'] = 'partial_requirements';
        if ( mb_strlen( $out['query'] ) > 180 ) {
            $out['reason'] = 'query_length';
            return $out;
        }
        $out['query'] = sanitize_text_field( $out['query'] );
        // Verify the originating product against the same independent native
        // evidence rules that will be applied to every returned alternative.
        $origin = $facts;
        $origin['title'] = $title;
        $out['source_check'] = self::l9_candidate_verdict( $out, $origin );
        if ( 'matches' !== $out['source_check']['state'] ) {
            $out['reason'] = 'source_requirements_not_verifiable';
            return $out;
        }
        $out['source_valid'] = true;
        $out['question_valid'] = true;
        $out['reason'] = '';
        return $out;
    }

    private static function l9_brand_names( $facts ) {
        $names = array();
        foreach ( (array) ( $facts['brands_detail'] ?? array() ) as $row ) {
            if ( ! is_array( $row ) ) continue;
            $name = self::need_plain_text( $row['name'] ?? '' );
            if ( $name ) $names[] = $name;
        }
        return array_values( array_unique( $names ) );
    }

    private static function l9_attributes( $facts ) {
        $out = array();
        foreach ( array_slice( (array) ( $facts['features']['attribute_labels'] ?? array() ), 0, 24, true ) as $name => $values ) {
            $label = self::need_plain_text( $name );
            $key = sanitize_title( $label );
            if ( ! $key || preg_match( '/(?:^|-)(?:id|sku|ean|gtin|upc|url|slug)(?:-|$)/i', $key ) ) continue;
            $values = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'need_plain_text' ), (array) $values ), 'strlen' ) ) );
            if ( $values ) {
                if ( isset( $out[ $key ] ) ) $values = array_values( array_unique( array_merge( $out[ $key ]['values'], $values ) ) );
                $out[ $key ] = array( 'label'=>$label, 'values'=>$values );
            }
        }
        // Technical product tags are optional native WordPress evidence.
        // Accept a labelled quantity only when the complete value is also
        // present in the title. Do not infer a role from a bare number.
        $title = self::need_plain_text( $facts['title'] ?? '' );
        $measurements = array_map( array( __CLASS__, 'l9_value' ), array_column( self::need_measurements( $title ), 0 ) );
        foreach ( array_slice( (array) ( $facts['tags_detail'] ?? array() ), 0, 40 ) as $tag ) {
            if ( ! is_array( $tag ) ) continue;
            $name = self::need_plain_text( $tag['name'] ?? '' );
            $spec = self::need_measurements( $name );
            if ( 1 !== count( $spec ) || $spec[0][1] <= 0 ) continue;
            $label = trim( substr( $name, 0, $spec[0][1] ), ' :-' );
            $key = sanitize_title( $label );
            if ( ! preg_match( '/^(?:carga-maxima|capacidad-de-carga|tension|voltaje|potencia|capacidad|diametro|longitud|anchura|altura|peso|presion|frecuencia|intensidad|maximum-load|load-capacity|voltage|power|capacity|diameter|length|width|height|weight|pressure|frequency|spannung|leistung|pression|puissance|tension-nominale|spanning|vermogen)$/u', $key ) ) continue;
            $value = $spec[0][0];
            if ( ! in_array( self::l9_value( $value ), $measurements, true ) || isset( $out[ $key ] ) ) continue;
            $out[ $key ] = array( 'label'=>$label, 'values'=>array( $value ), 'evidence'=>'product_tag+title' );
        }
        return $out;
    }

    /** Normalize typography, not dimensions or decimal magnitude. */
    private static function l9_value( $value ) {
        $value = mb_strtolower( self::need_plain_text( $value ), 'UTF-8' );
        $value = str_replace( array( '–', '—', '−', '×' ), array( '-', '-', '-', 'x' ), $value );
        $value = preg_replace( '/(?<=\d),(?=\d)/u', '.', $value );
        $value = preg_replace( '/(?<=\d)\s+(?=[\p{L}])/u', '', $value );
        return trim( preg_replace( '/\s*([-x])\s*/u', '$1', $value ) );
    }

    private static function l9_family_tokens( $value ) {
        $tokens = explode( '-', sanitize_title( $value ) );
        return array_values( array_filter( array_map( static function ( $token ) {
            // Conservative plural normalization; do not strip arbitrary stems.
            if ( strlen( $token ) > 5 && preg_match( '/(?:r|l|n|d)es$/', $token ) ) return substr( $token, 0, -2 );
            return strlen( $token ) > 4 && 's' === substr( $token, -1 ) ? substr( $token, 0, -1 ) : $token;
        }, $tokens ), 'strlen' ) );
    }

    private static function l9_without_brand( $text, $brands ) {
        $text = sanitize_title( $text );
        foreach ( $brands as $brand_name ) {
            $brand = sanitize_title( $brand_name );
            if ( $brand ) $text = trim( str_replace( '-' . $brand . '-', '-', '-' . $text . '-' ), '-' );
            // A brand explicitly recorded with a country domain may appear
            // in the title without that suffix (e.g. Brand.ES / Brand).
            if ( preg_match( '/^(.+)\.(?:[a-z]{2}|com|net|org)$/i', self::need_plain_text( $brand_name ), $match ) ) {
                $alias = sanitize_title( $match[1] );
                if ( $alias && 0 === strpos( $text . '-', $alias . '-' ) ) $text = substr( $text, strlen( $alias ) + 1 );
            }
        }
        return $text;
    }

    /** Extract a short title phrase anchored by the corroborated category
     * noun. Stop before numbers, measurements or compatibility clauses. */
    private static function l9_title_family_phrase( $title, $head, $brands ) {
        $parts = preg_split( '/[\s,;|()]+/u', $title, -1, PREG_SPLIT_NO_EMPTY );
        $expected = self::l9_family_tokens( $head );
        $phrase = array();
        foreach ( array_slice( $parts, 0, 18 ) as $word ) {
            $tokens = self::l9_family_tokens( $word );
            if ( ! $phrase && $tokens !== $expected ) continue;
            if ( preg_match( '/\d/u', $word ) || in_array( sanitize_title( $word ), array( 'para','for','pour','fur','voor','compatible','con','with','mit','avec','met','sin','without' ), true ) ) break;
            // Do not turn a trailing brand into a technical family name.
            $is_brand = false;
            foreach ( $brands as $brand ) {
                $alias = preg_replace( '/\.(?:[a-z]{2}|com|net|org)$/i', '', $brand );
                if ( sanitize_title( $word ) === sanitize_title( $brand ) || sanitize_title( $word ) === sanitize_title( $alias ) ) { $is_brand = true; break; }
            }
            if ( $is_brand ) break;
            $phrase[] = $word;
            if ( count( $phrase ) >= 5 ) break;
        }
        while ( count( $phrase ) > 1 && in_array( sanitize_title( end( $phrase ) ), array( 'de','del','la','el','y','of','the','and','der','die','das','et','und','van' ), true ) ) array_pop( $phrase );
        $text = implode( ' ', $phrase );
        return $text && mb_strlen( $text ) <= 80 && self::l9_title_family( $title, $text, $brands ) ? $text : $head;
    }

    private static function l9_family_head( $label ) {
        $words = preg_split( '/[\s\/,]+/u', self::need_plain_text( $label ), -1, PREG_SPLIT_NO_EMPTY );
        return $words[0] ?? '';
    }

    /** Preserve product role: a family mentioned only after a different
     * noun or compatibility marker cannot establish the product type. */
    private static function l9_title_family( $title, $family, $brands ) {
        $expected = self::l9_family_tokens( $family );
        $actual = self::l9_family_tokens( self::l9_without_brand( $title, $brands ) );
        $prefix = array( 'mini','micro','nuevo','nueva','new','professional','profesional','compacto','compacta','portable','portatil','industrial','electric','electrico','electrica' );
        while ( $actual && in_array( $actual[0], $prefix, true ) && ( ! $expected || $actual[0] !== $expected[0] ) ) array_shift( $actual );
        if ( ! $expected || ! $actual || $expected[0] !== $actual[0] ) return false;
        if ( $expected === array_slice( $actual, 0, count( $expected ) ) ) return true;
        // Match remaining meaningful family words in the first title clause,
        // allowing intervening adjectives and reordered descriptors.
        $stop = array( 'de','del','la','el','los','las','of','the','der','die','das','des','du','van','het','een' );
        $actual = array_slice( $actual, 1, 10 );
        foreach ( $actual as $i => $token ) {
            if ( preg_match( '/^\d/u', $token ) || in_array( $token, array( 'para','for','pour','fur','voor','compatible','compatibilidad','replacement','repuesto','recambio','sin','without','sans','ohne','zonder' ), true ) ) {
                $actual = array_slice( $actual, 0, $i );
                break;
            }
        }
        $wanted = array_values( array_diff( array_slice( $expected, 1 ), $stop ) );
        if ( array_intersect( $wanted, array( 'para','for','pour','fur','voor','compatible' ) ) ) return false;
        return ! array_diff( $wanted, $actual );
    }

    /** Native category or type supports a more specific title label if its
     * head agrees and it shares a distinguishing token (or is a broad head). */
    private static function l9_family_related( $label, $family ) {
        $stop = array( 'de','del','la','el','los','las','of','the','der','die','das','des','du','van','het','een','y','and','et','und','en','para','for','pour','fur','voor' );
        $a = array_values( array_diff( self::l9_family_tokens( $label ), $stop ) );
        $b = array_values( array_diff( self::l9_family_tokens( $family ), $stop ) );
        if ( ! $a || ! $b || $a[0] !== $b[0] ) return false;
        if ( $a === $b ) return true;
        if ( in_array( $a[0], array( 'juego','set','kit','equipo','herramienta','accesorio','componente','material' ), true ) ) return count( array_intersect( array_slice( $a, 1 ), array_slice( $b, 1 ) ) ) > 0;
        return 1 === count( $a ) || 1 === count( $b ) || count( array_intersect( array_slice( $a, 1 ), array_slice( $b, 1 ) ) ) > 0;
    }

    private static function l9_direct_measurement( $prefix, $family, $brands ) {
        $actual = self::l9_family_tokens( self::l9_without_brand( $prefix, $brands ) );
        $expected = self::l9_family_tokens( $family );
        if ( $expected !== array_slice( $actual, 0, count( $expected ) ) ) return false;
        $tail = array_slice( $actual, count( $expected ) );
        return ! $tail || in_array( implode( '-', $tail ), array( 'de', 'con', 'with', 'mit', 'avec', 'met' ), true );
    }

    /** Current native facts for returned candidates; no Vocabulary or learning writes. */
    public static function l9_candidate_facts( $id ) {
        $product = function_exists( 'wc_get_product' ) ? wc_get_product( $id ) : false;
        if ( ! $product || 'publish' !== $product->get_status() ) return array();
        $features = self::product_features( $id, $product );
        $tags = self::object_term_details( $id, array( 'product_tag' ) );
        return array(
            'title'=>$product->get_name(),
            'brands_detail'=>self::object_term_details( $id, array( 'product_brand', 'pa_marca' ) ),
            'features'=>$features,
            'categories_detail'=>self::object_term_details( $id, array( 'product_cat' ) ),
            'tags_detail'=>$tags,
            'technical'=>self::technical_product_facts( $product, $features, $tags ),
        );
    }

    /** Read actual WooCommerce evidence; no learning writes or dependency on Vocabulary. */
    public static function technical_product_facts( $product, $features = null, $tags = null ) {
        if ( null === $features ) $features = self::product_features( $product->get_id(), $product );
        if ( null === $tags ) $tags = self::object_term_details( $product->get_id(), array('product_tag') );
        return TaxoCommerce_Dependiente_Technical::extract(
            $product->get_name(),
            method_exists($product,'get_short_description') ? $product->get_short_description() : '',
            method_exists($product,'get_description') ? $product->get_description() : '',
            $features['attribute_labels'] ?? array(), $tags
        );
    }

    /** Evaluate each expressed condition independently of rank, source ID and Vocabulary. */
    public static function l9_candidate_verdict( $need, $candidate ) {
        $checks = array();
        $title = self::need_plain_text( $candidate['title'] ?? '' );
        $brands = self::l9_brand_names( $candidate );
        $attributes = self::l9_attributes( $candidate );
        $family = '';
        foreach ( (array) ( $need['requirements'] ?? array() ) as $index => $requirement ) {
            $value = $requirement['value'];
            $kind = $requirement['kind'];
            $state = 'unknown';
            $evidence = array();
            if ( 'family' === $kind ) {
                $family = $value;
                // Absence of a lexical family match is not proof of a
                // different function (synonyms and catalog languages exist).
                if ( $title && self::l9_title_family( $title, $value, $brands ) ) {
                    $evidence = array( 'title'=>$title );
                    // Corroborate product role independently with native
                    // categories or a native type attribute. A competing or
                    // absent classification is unknown, never an automatic fail.
                    foreach ( (array) ( $candidate['categories_detail'] ?? array() ) as $term ) {
                        if ( ! is_array( $term ) ) continue;
                        $label = self::need_plain_text( $term['name'] ?? '' );
                        if ( ! $label ) continue;
                        if ( self::l9_family_related( $label, $value ) || ( ! empty( $requirement['category_hint'] ) && self::l9_family_related( $label, $requirement['category_hint'] ) ) ) {
                            $state = 'matches';
                            $evidence['category'] = $label;
                            break;
                        }
                    }
                    if ( 'unknown' === $state ) {
                        foreach ( array( 'tipo', 'type', 'typ', 'product-type', 'tipo-de-producto', 'type-de-produit', 'producttype' ) as $key ) {
                            $attribute = $attributes[ $key ] ?? null;
                            if ( $attribute && 1 === count( $attribute['values'] ) && self::l9_family_related( $attribute['values'][0], $value ) ) {
                                $state = 'matches';
                                $evidence['native_type'] = $attribute['values'][0];
                                break;
                            }
                        }
                    }
                }
            } elseif ( 'technical' === $kind ) {
                $field = (string) ($requirement['field'] ?? '');
                $actual = $candidate['technical']['specs'][$field] ?? null;
                if ( isset($candidate['technical']['conflicts'][$field]) ) {
                    $evidence = array('conflicting_values'=>$candidate['technical']['conflicts'][$field]);
                } elseif ( is_array($actual) ) {
                    $evidence = array('value'=>$actual['value'],'sources'=>$actual['sources'] ?? array());
                    if ( (string)$actual['value'] === (string)$value ) $state = 'matches';
                    elseif ( in_array($field,array('percussion','power_source'),true) || self::l9_distinct_quantity($actual['value'],$value) ) $state = 'does_not_match';
                }
            } elseif ( 'brand' === $kind && $brands ) {
                $evidence = array( 'brands'=>$brands );
                $normalized = array_map( array( __CLASS__, 'l9_value' ), $brands );
                $state = in_array( self::l9_value( $value ), $normalized, true ) ? ( 1 === count( $brands ) ? 'matches' : 'unknown' ) : 'does_not_match';
            } elseif ( in_array( $kind, array( 'attribute', 'model' ), true ) ) {
                $attribute = $attributes[ $requirement['field'] ] ?? null;
                if ( ! $attribute && 'model' === $kind ) {
                    foreach ( array( 'modelo', 'model', 'modell', 'modele', 'modelnummer' ) as $key ) {
                        if ( isset( $attributes[ $key ] ) ) { $attribute = $attributes[ $key ]; break; }
                    }
                }
                if ( $attribute && 1 === count( $attribute['values'] ) ) {
                    $actual = $attribute['values'][0];
                    $evidence = array( 'attribute'=>$attribute['label'], 'value'=>$actual, 'source'=>$attribute['evidence'] ?? 'native_attribute' );
                    if ( self::l9_value( $actual ) === self::l9_value( $value ) ) {
                        $state = 'matches';
                        if ( 'model' === $kind && ! self::need_contains( $title, $value ) ) {
                            $state = 'unknown';
                            $evidence['reason'] = 'model_not_corroborated_by_title';
                        }
                        if ( 'attribute' === $kind && $family && $title ) {
                            $specs = self::need_measurements( $title );
                            if ( 1 === count( $specs ) && self::l9_direct_measurement( trim( substr( $title, 0, $specs[0][1] ) ), $family, $brands )
                                && self::l9_distinct_quantity( $actual, $specs[0][0] ) ) {
                                $state = 'unknown';
                                $evidence['title_measurement'] = $specs[0][0];
                                $evidence['reason'] = 'measurement_roles_conflict_or_ambiguous';
                            }
                        }
                    } elseif ( 'model' === $kind || self::l9_distinct_quantity( $actual, $value ) ) {
                        $state = 'does_not_match';
                    }
                } elseif ( 'model' === $kind && $title && self::need_contains( $title, $value ) ) {
                    // A mention alone could describe compatibility, not identity.
                    $evidence = array( 'title'=>$title, 'reason'=>'model_mention_only' );
                }
            } elseif ( 'title_measurement' === $kind && $family && $title ) {
                $specs = self::need_measurements( $title );
                if ( 1 === count( $specs ) && self::l9_direct_measurement( trim( substr( $title, 0, $specs[0][1] ) ), $family, $brands ) ) {
                    $actual = $specs[0][0];
                    $evidence = array( 'title_measurement'=>$actual );
                    if ( self::l9_value( $actual ) === self::l9_value( $value ) ) {
                        $state = 'matches';
                        foreach ( $attributes as $attribute ) {
                            if ( 1 === count( $attribute['values'] ) && self::l9_distinct_quantity( $attribute['values'][0], $actual ) ) {
                                $state = 'unknown';
                                $evidence['conflicting_or_other_role_attribute'] = $attribute;
                                break;
                            }
                        }
                    } elseif ( self::l9_distinct_quantity( $actual, $value ) ) $state = 'does_not_match';
                }
            }
            $checks[] = array( 'requirement_index'=>$index, 'state'=>$state, 'evidence'=>$evidence );
        }
        $states = array_column( $checks, 'state' );
        $state = in_array( 'does_not_match', $states, true ) ? 'does_not_match' : ( $states && ! in_array( 'unknown', $states, true ) ? 'matches' : 'unknown' );
        return array( 'state'=>$state, 'checks'=>$checks );
    }

    /** Only explicit unequal scalar quantities with the same unit disprove equality. */
    private static function l9_distinct_quantity( $left, $right ) {
        $pattern = '/^(\d+(?:\.\d+)?)([\p{L}]+)$/u';
        return preg_match( $pattern, self::l9_value( $left ), $a )
            && preg_match( $pattern, self::l9_value( $right ), $b )
            && $a[2] === $b[2] && (float) $a[1] !== (float) $b[1];
    }

    /** Preserve confirmed ranks, and expose unknowns instead of counting them as failures. */
    public static function l9_exam_result( $need, $verdicts ) {
        $counts = array( 'matches'=>0, 'does_not_match'=>0, 'unknown'=>0 );
        $rank = 0;
        foreach ( array_values( $verdicts ) as $offset => $verdict ) {
            $state = $verdict['state'] ?? 'unknown';
            if ( ! isset( $counts[ $state ] ) ) $state = 'unknown';
            ++$counts[ $state ];
            if ( ! $rank && 'matches' === $state ) $rank = $offset + 1;
        }
        $verified = $counts['matches'] + $counts['does_not_match'];
        $total = array_sum( $counts );
        $status = empty( $need['question_valid'] ) ? 'question_invalid'
            : ( $rank ? 'passed' : ( $counts['unknown'] ? 'evaluation_unverifiable' : 'retrieval_failed' ) );
        if ( false === ( $need['source_valid'] ?? null ) ) $status = 'source_invalid';
        return array(
            'rank'=>$rank, 'exam_status'=>$status, 'exam_revision'=>$need['exam_revision'], 'exam_depth'=>$need['exam_depth'] ?? 'full',
            'evaluable'=>in_array( $status, array( 'passed', 'retrieval_failed' ), true ),
            'top_status'=>array(
                'top1'=>self::l9_top_status( $verdicts, 1, $status ),
                'top3'=>self::l9_top_status( $verdicts, 3, $status ),
                'top8'=>self::l9_top_status( $verdicts, 8, $status ),
            ),
            'candidate_counts'=>$counts,
            'precision_verified'=>$verified ? $counts['matches'] / $verified : null,
            'coverage'=>$total ? $verified / $total : null,
            'top1'=>1 === $rank, 'top3'=>$rank > 0 && $rank <= 3, 'top8'=>$rank > 0 && $rank <= 8,
        );
    }

    private static function l9_top_status( $verdicts, $limit, $status ) {
        if ( in_array( $status, array( 'question_invalid', 'source_invalid' ), true ) ) return 'unknown';
        $states = array_column( array_slice( array_values( $verdicts ), 0, $limit ), 'state' );
        if ( in_array( 'matches', $states, true ) ) return 'matches';
        return in_array( 'unknown', $states, true ) ? 'unknown' : 'does_not_match';
    }

    private static function need_plain_text( $value ) {
        if ( ! is_scalar( $value ) ) return '';
        return trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) ) );
    }

    private static function need_bounded_phrase( $value, $limit ) {
        if ( mb_strlen( $value ) <= $limit ) return $value;
        $prefix = mb_substr( $value, 0, $limit + 1 );
        $cut = mb_strrpos( $prefix, ' ' );
        return trim( false === $cut ? '' : mb_substr( $prefix, 0, $cut ), ' ,;:-' );
    }

    /** Test for a complete normalized phrase rather than part of a token. */
    private static function need_contains( $haystack, $needle ) {
        $needle = sanitize_title( $needle );
        return '' !== $needle && false !== strpos( '-' . sanitize_title( $haystack ) . '-', '-' . $needle . '-' );
    }

    /** Conservative lexical corroboration, not an inference of compatibility. */
    private static function need_corroborated( $label, $evidence ) {
        $ignore = array( 'de', 'del', 'la', 'el', 'los', 'las', 'y', 'para', 'con', 'a', 'the', 'of', 'for', 'and', 'with', 'der', 'die', 'das', 'les', 'des', 'et', 'van', 'en' );
        $source = array();
        foreach ( explode( '-', sanitize_title( $evidence ) ) as $token ) {
            if ( strlen( $token ) < 3 || in_array( $token, $ignore, true ) ) continue;
            $source[rtrim( $token, 's' )] = true;
        }
        $matched = 0;
        foreach ( explode( '-', sanitize_title( $label ) ) as $token ) {
            if ( strlen( $token ) < 3 || in_array( $token, $ignore, true ) ) continue;
            if ( ! isset( $source[rtrim( $token, 's' )] ) ) return false;
            ++$matched;
        }
        return $matched > 0;
    }

    /** Complete technical quantities, ranges, and compound units. */
    private static function need_measurements( $title ) {
        $number = '\d+(?:[.,]\d+)*(?:\s*\/\s*\d+)?';
        $units = '(?:W\s*\/\s*mK|W\s*\/\s*\(?m[·* ]?K\)?|mm²|mm2|cm²|m²|kVA|kWh|mAh|Ah|AWG|N[· ]?m|Nm|amp(?:erios?)?|inches|inch|lbs|lb|feet|ft|pieces|piezas?|unidades?|uds?\.?|pines?|pins?|pcs|tiempos?|pilas?|cc|rpm|psi|bar|kW|kg|mm|cm|mL|Hz|HP|W|V|A|L|m|g|t|["″])';
        $pattern = '~(?<![\p{L}\p{N}])' . $number . '(?:\s*(?:[-–—×x]|\ba\b|\bto\b)\s*' . $number . '){0,2}\s*' . $units . '(?![\p{L}\p{N}²]|\s*/\s*[\p{L}]|[-–—][\p{L}\p{N}])~iu';
        if ( ! preg_match_all( $pattern, $title, $matches, PREG_OFFSET_CAPTURE ) ) return array();
        return array_slice( $matches[0], 0, 12 );
    }

    /** Historical derived fields, retained for source signatures and the existing scope contract. */
    private static function snapshot_customer_need_v2( $category, $vocabulary, $features, $title ) {
        $labels = array();
        foreach ( array( 'subtipo', 'tipo', 'aplicacion', 'plataforma' ) as $group ) {
            foreach ( array_slice( (array) ( $vocabulary[ $group ] ?? array() ), 0, 1 ) as $row ) {
                if ( ! is_array( $row ) ) continue;
                $label = trim( (string) ( $row['label'] ?? $row['name'] ?? '' ) );
                if ( '' !== $label ) $labels[ $group ] = $label;
            }
        }

        $category = trim( (string) $category );
        $focus = (string) ( $labels['subtipo'] ?? $labels['tipo'] ?? ( $category ?: 'herramientas' ) );
        $focus_score = self::need_label_overlap( $focus, $title );
        foreach ( array( 'tipo', 'subtipo' ) as $group ) {
            $candidate = (string) ( $labels[ $group ] ?? '' );
            $candidate_score = self::need_label_overlap( $candidate, $title );
            if ( '' !== $candidate && $candidate_score > $focus_score ) {
                $focus = $candidate;
                $focus_score = $candidate_score;
            }
        }
        // Incorrect or overly broad Vocabulary sometimes says "kit" while
        // the archived category and title describe a specific tool family.
        $category_score = self::need_label_overlap( $category, $title );
        if ( 'herramientas' !== $category && $category_score > $focus_score ) {
            $focus = $category;
        }
        $query = 'Busco ' . $focus;
        if ( '' !== $category && 'herramientas' !== $category
            && sanitize_title( $category ) !== sanitize_title( $focus )
            && 'nuevos-productos' !== sanitize_title( $category ) ) {
            $query .= ' de ' . $category;
        }

        $application = trim( (string) ( $labels['aplicacion'] ?? '' ) );
        $platform = trim( (string) ( $labels['plataforma'] ?? '' ) );
        if ( '' !== $application && sanitize_title( $application ) !== sanitize_title( $focus ) ) {
            $query .= ' para ' . $application;
        }
        if ( '' !== $platform && sanitize_title( $platform ) !== sanitize_title( $focus )
            && sanitize_title( $platform ) !== sanitize_title( $application ) ) {
            $query .= ' compatible con ' . $platform;
        }

        $details = array();
        foreach ( (array) ( $features['attribute_labels'] ?? array() ) as $name => $values ) {
            foreach ( array_slice( (array) $values, 0, 1 ) as $value ) {
                $text = trim( (string) $name . ' ' . (string) $value );
                if ( '' !== trim( (string) $value ) && ! in_array( $text, $details, true ) ) {
                    $details[] = $text;
                }
            }
            if ( count( $details ) >= 2 ) break;
        }

        $qualifiers = self::product_qualifiers( $title );
        foreach ( $qualifiers as $qualifier ) {
            $already_in_details = false;
            foreach ( $details as $detail ) {
                if ( false !== stripos( $detail, $qualifier ) ) {
                    $already_in_details = true;
                    break;
                }
            }
            if ( ! $already_in_details ) $details[] = $qualifier;
        }

        // Attributes such as colour or material are useful language but
        // cannot by themselves identify one SKU among equivalent products.
        $specific = (bool) $qualifiers;
        if ( ! $specific ) {
            foreach ( (array) ( $features['attribute_labels'] ?? array() ) as $name => $values ) {
                foreach ( (array) $values as $value ) {
                    if ( preg_match( '/[0-9]/u', (string) $value )
                        || preg_match( '/modelo|referencia|compatib|talla/iu', (string) $name ) ) {
                        $specific = true;
                        break 2;
                    }
                }
            }
        }
        // No complete title, SKU or expected product ID is ever injected
        // into the test query, so product-level retrieval remains meaningful.
        $details = array_slice( array_values( array_unique( $details ) ), 0, 4 );
        if ( $details ) $query .= ' con ' . implode( ', ', $details );
        return array(
            'query'=>sanitize_text_field( $query ),
            'scope'=>$specific ? 'product' : 'family',
            'qualifiers'=>$qualifiers,
        );
    }

    /**
     * Quantities, dimensions and model codes from a title, independent of the
     * category/role boilerplate. Small bounded output for shared L9 matching.
     */
    public static function product_qualifiers( $title ) {
        $title = wp_strip_all_tags( (string) $title );
        $patterns = array(
            '/\b\d+(?:[,.]\d+)?(?:\s*[x×]\s*\d+(?:[,.]\d+)?){1,2}\s*(?:mm|cm|m)?\b/iu',
            '/\b\d+(?:[,.]\d+)?\s*(?:mm²|mm2|mm|cm|kg|kw|mah|rpm|psi|hp|ah|ml|piezas?|unidades?|pines?|pcs|hz|bar|w|v|l|m|g|t|a)\b/iu',
            '/\b[A-Z]{1,4}-?\d{2,}[A-Z0-9-]*\b/u',
        );
        $found = array();
        foreach ( $patterns as $pattern ) {
            if ( ! preg_match_all( $pattern, $title, $matches ) ) continue;
            foreach ( (array) $matches[0] as $match ) {
                $match = trim( preg_replace( '/\s+/u', ' ', (string) $match ) );
                if ( '' !== $match && ! in_array( $match, $found, true ) ) $found[] = $match;
                if ( count( $found ) >= 3 ) return $found;
            }
        }
        return $found;
    }

    public static function faq_owner( $post ) {
        $filtered = apply_filters( 'taxocommerce_dependiente_faq_owner', null, $post );
        if ( is_array( $filtered ) && isset( $filtered['type'], $filtered['id'] ) ) {
            return array( 'type'=>sanitize_key( (string) $filtered['type'] ), 'id'=>absint( $filtered['id'] ) );
        }
        foreach ( array( '_tc_faq_owner_', '_taxocommerce_faq_owner_', 'tc_faq_owner_', 'faq_owner_' ) as $prefix ) {
            $type = sanitize_key( (string) get_post_meta( $post->ID, $prefix . 'type', true ) );
            $id = absint( get_post_meta( $post->ID, $prefix . 'id', true ) );
            if ( $type && $id ) {
                return array( 'type'=>$type, 'id'=>$id );
            }
        }
        return array( 'type'=>'', 'id'=>0 );
    }

    private static function object_terms( $id, $taxonomies ) {
        $terms = array();
        foreach ( $taxonomies as $taxonomy ) {
            if ( ! taxonomy_exists( $taxonomy ) ) {
                continue;
            }
            $ids = wp_get_object_terms( $id, $taxonomy, array( 'fields'=>'ids' ) );
            if ( ! is_wp_error( $ids ) ) {
                $terms[ $taxonomy ] = array_slice( array_map( 'absint', (array) $ids ), 0, 50 );
            }
        }
        return $terms;
    }

    private static function object_term_details( $id, $taxonomies ) {
        $out = array();
        foreach ( (array) $taxonomies as $taxonomy ) {
            if ( ! taxonomy_exists( $taxonomy ) ) continue;
            $rows = wp_get_object_terms( $id, $taxonomy, array( 'fields'=>'all' ) );
            if ( is_wp_error( $rows ) ) continue;
            foreach ( array_slice( (array) $rows, 0, 30 ) as $term ) {
                if ( ! $term instanceof WP_Term ) continue;
                $out[] = array(
                    'id'=>absint( $term->term_id ),
                    'taxonomy'=>$taxonomy,
                    'slug'=>(string) $term->slug,
                    'name'=>(string) $term->name,
                );
            }
        }
        return $out;
    }

    /** Optional read-only Vocabulary adapter. Keep the original value and units;
     * a range is not an exact scalar and a brand is not a technical capability.
     */
    public static function canonical_product_attributes( $id ) {
        global $wpdb;
        $result = array( 'revision'=>self::L4_CANONICAL_REVISION, 'status'=>'unavailable', 'rows'=>array() );
        if ( ! class_exists( 'TCV_Schema' ) || ! is_callable( array( 'TCV_Schema', 'tables' ) ) ) {
            return $result;
        }
        $tables = TCV_Schema::tables();
        if ( empty( $tables['product_att'] ) || empty( $tables['attributes'] ) || empty( $tables['terms'] ) ) {
            $result['status'] = 'schema_error';
            return $result;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read live optional provider assignments by indexed product ID; never write to the provider.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT a.slug AS attribute_slug,a.nombre AS attribute_name,a.tipo AS attribute_type,a.unidad_base AS unit_base,t.slug AS term_slug,t.nombre AS term_name,pa.valor_texto,pa.valor_numero,pa.valor_numero_max,pa.unidad,pa.valor_original FROM %i pa INNER JOIN %i a ON a.id=pa.atributo_id AND a.activo=1 LEFT JOIN %i t ON t.id=pa.termino_id AND t.atributo_id=a.id AND t.activo=1 WHERE pa.product_id=%d AND (pa.termino_id IS NULL OR t.id IS NOT NULL) ORDER BY a.slug,pa.orden,pa.id LIMIT 257",
            $tables['product_att'], $tables['attributes'], $tables['terms'], absint( $id )
        ), ARRAY_A );
        if ( $wpdb->last_error || ! is_array( $rows ) ) {
            $result['status'] = 'read_error';
            return $result;
        }
        if ( count( $rows ) > 256 ) {
            $result['status'] = 'limit_exceeded';
            return $result;
        }
        foreach ( $rows as $row ) {
            $entry = array();
            foreach ( array( 'attribute_slug','attribute_name','attribute_type','unit_base','term_slug','term_name','valor_texto','valor_numero','valor_numero_max','unidad','valor_original' ) as $key ) {
                $entry[$key] = isset( $row[$key] ) ? (string) $row[$key] : null;
            }
            $result['rows'][] = $entry;
        }
        $result['status'] = $result['rows'] ? 'available' : 'empty';
        return $result;
    }

    private static function product_features( $id, $product ) {
        $features = self::object_terms( $id, array( 'product_tag', 'tc_tipo', 'tc_rol', 'tc_semantic_tag' ) );
        foreach ( (array) $product->get_attributes() as $attribute ) {
            if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_name' ) ) continue;
            $raw_name = (string) $attribute->get_name();
            $name = sanitize_key( $raw_name );
            if ( ! $name ) continue;
            $options = method_exists( $attribute, 'get_options' ) ? array_slice( (array) $attribute->get_options(), 0, 30 ) : array();
            $features['attributes'][ $name ] = $options;
            $label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $raw_name ) : $raw_name;
            $labels = array();
            if ( taxonomy_exists( $raw_name ) ) {
                foreach ( $options as $option ) {
                    $term = get_term( absint( $option ), $raw_name );
                    if ( $term instanceof WP_Term ) $labels[] = (string) $term->name;
                }
            } else {
                foreach ( $options as $option ) {
                    if ( is_scalar( $option ) && '' !== trim( (string) $option ) ) $labels[] = (string) $option;
                }
            }
            if ( $labels ) $features['attribute_labels'][ trim( (string) $label ) ?: $name ] = array_values( array_unique( $labels ) );
        }
        return $features;
    }

    private static function review_source_lessons( $lesson ) {
        return 8 === absint( $lesson ) ? range( 1, 7 ) : range( 1, 9 );
    }

    private static function review_source_total( $lesson ) {
        global $wpdb;
        $table = TaxoCommerce_Dependiente_Academy::knowledge_table();
        // L8 samples L1-L7; L10 samples L1-L9. All lesson numbers are contiguous.
        // Read the grouped counts once instead of issuing seven or nine SQL round trips.
        $max_lesson = 8 === absint( $lesson ) ? 7 : 9;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Academy source batches read live plugin-owned data with prepared queries; caching would conceal new lesson records.
        $counts = $wpdb->get_results(
            $wpdb->prepare(
                'SELECT lesson, COUNT(*) AS total FROM %i WHERE lesson BETWEEN %d AND %d GROUP BY lesson',
                $table,
                1,
                $max_lesson
            ),
            ARRAY_A
        );
        if ( ! is_array( $counts ) || $wpdb->last_error ) {
            return 0;
        }

        $total = 0;
        foreach ( $counts as $row ) {
            $source_lesson = absint( $row['lesson'] ?? 0 );
            if ( $source_lesson >= 1 && $source_lesson <= $max_lesson ) {
                $total += min( 110, absint( $row['total'] ?? 0 ) );
            }
        }
        return $total;
    }

    private static function review_batch( $lesson, $cursor, $limit ) {
        global $wpdb;
        $table = TaxoCommerce_Dependiente_Academy::knowledge_table();
        // L8 reviews L1-L7 and L10 reviews L1-L9. Keep the query structure
        // constant: -1 makes the two unused L8 branches return no rows.
        // The 110-row cap is applied inside each lesson before global pagination.
        $source_lessons = array_pad( self::review_source_lessons( $lesson ), 9, -1 );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live, plugin-owned learning snapshots must not be cached between batches.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM (
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                     UNION ALL
                     (SELECT id,lesson,source_type,source_id,title,context_json,status
                        FROM %i
                        WHERE lesson=%d
                        ORDER BY id ASC
                        LIMIT 110)
                 ) tcd_review_sample
                 ORDER BY lesson ASC,id ASC LIMIT %d OFFSET %d',
                $table, (int) $source_lessons[0],
                $table, (int) $source_lessons[1],
                $table, (int) $source_lessons[2],
                $table, (int) $source_lessons[3],
                $table, (int) $source_lessons[4],
                $table, (int) $source_lessons[5],
                $table, (int) $source_lessons[6],
                $table, (int) $source_lessons[7],
                $table, (int) $source_lessons[8],
                $limit + 1, $cursor
            ),
            ARRAY_A
        );
        $more = count( $rows ) > $limit;
        $rows = array_slice( $rows, 0, $limit );
        $items = array();
        foreach ( $rows as $row ) {
            $snapshot = json_decode( (string) $row['context_json'], true );
            $items[] = self::item( $lesson, 'review', absint( $row['id'] ), (string) $row['title'], '', array(
                'original_lesson'=>absint( $row['lesson'] ),
                'original_type'=>sanitize_key( (string) $row['source_type'] ),
                'original_id'=>absint( $row['source_id'] ),
                'previous_status'=>sanitize_key( (string) $row['status'] ),
                'original_context'=>is_array( $snapshot ) ? $snapshot : array(),
            ) );
        }
        return array(
            'items'=>$items,
            'cursor'=>$cursor + count( $rows ),
            'more'=>$more,
        );
    }

    private static function item( $lesson, $type, $id, $title, $body, $facts ) {
        $title = trim( sanitize_text_field( $title ) );
        $body = trim( mb_substr( sanitize_textarea_field( $body ), 0, 1700 ) );
        return array(
            'lesson'=>absint( $lesson ), 'source_type'=>sanitize_key( $type ),
            'source_id'=>absint( $id ), 'source_key'=>sanitize_key( $type ) . ':' . absint( $id ), 'title'=>$title, 'body'=>$body,
            'facts'=>$facts,
            'signature'=>hash( 'sha256', wp_json_encode( array( $title, $body, $facts ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ),
        );
    }

    public static function validate_snapshot( $item ) {
        $lesson=absint($item['lesson']??0);
        $id=absint($item['source_id']??0);
        $title=trim((string)($item['title']??''));
        $facts=(array)($item['facts']??array());
        if(!$id || ''===$title)return 'Fuente congelada sin identificador o título.';
        if(1===$lesson && empty($facts['taxonomy']))return 'Categoría sin taxonomía congelada.';
        if(2===$lesson && empty($facts['categories']['product_cat']) && empty($facts['categories']))return 'Producto sin categoría en la foto fija.';
        if(3===$lesson && (empty($facts['group']) || empty($facts['slug'])))return 'Vocabulary TIPO/ROL incompleto.';
        if ( 4 === $lesson && in_array( (string) ( $facts['canonical_attributes']['status'] ?? '' ), array( 'schema_error','read_error','limit_exceeded' ), true ) ) return 'L4: lectura incompleta de atributos canónicos de Vocabulary.';
        if(4===$lesson && empty($facts['technical']['specs']) && empty($facts['features']) && empty($facts['vocabulary']) && empty($facts['canonical_attributes']['rows']))return 'Producto sin características ni Vocabulary.';
        if(5===$lesson && empty($facts['vocabulary']) && empty($facts['tags']))return 'Contenido editorial sin Vocabulary ni etiquetas.';
        if(6===$lesson){
            if(!in_array((string)($facts['owner_type']??''),array('product','product_cat'),true) || !absint($facts['owner_id']??0))return 'FAQ sin propietario canónico.';
            if(''===trim((string)($facts['answer']??'')))return 'FAQ sin respuesta.';
        }
        if(7===$lesson && (!absint($facts['product_uses']??0) || !absint($facts['editorial_uses']??0)))return 'Concepto sin relación cruzada catálogo/editorial.';
        if(in_array($lesson,array(8,10),true) && 'unlearned'===(string)($facts['previous_status']??''))return 'Deuda previa: la fuente no estaba aprendida.';
        if(9===$lesson && ''===trim((string)($facts['customer_need']??'')))return 'Producto sin necesidad natural construida.';
        return '';
    }

    public static function validate( $item ) {
        return self::validate_snapshot( $item );
    }

}
