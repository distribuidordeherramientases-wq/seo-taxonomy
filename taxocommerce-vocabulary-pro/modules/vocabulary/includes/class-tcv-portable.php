<?php

defined( 'ABSPATH' ) || exit;

/**
 * Portable JSON backup/transfer for the canonical Vocabulary catalog.
 *
 * Numeric source IDs are exported only for audit. Destination resolution uses
 * portable keys (group+slug, attribute slug, supplier/external id, SKU, slug).
 */
final class TCV_Portable {
    const SCHEMA = 'taxocommerce_vocabulary_portable';
    const VERSION = 1;
    const PREVIEW_TTL = 7200;
    const EXPORT_BATCH_SIZE = 100;

    public static function boot() {
        add_action( 'admin_post_tcv_export_portable_json', array( __CLASS__, 'export_download' ) );
        add_action( 'wp_ajax_tcv_portable_export_batch', array( __CLASS__, 'export_batch_request' ) );
        add_action( 'admin_post_tcv_import_portable_json', array( __CLASS__, 'import_request' ) );
    }

    private static function guard() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para gestionar Vocabulary.', 'taxocommerce-vocabulary-pro' ) );
        }
    }

    public static function allowed_scopes() {
        return array( 'masters', 'product_semantic', 'category_semantic', 'product_attributes', 'product_tags', 'post_semantic', 'page_semantic' );
    }

    public static function render_panel() {
        $preview = get_transient( self::preview_key() );
        $report = get_transient( self::preview_key() . '_report' );
        echo '<div class="tcv-panel" style="margin-top:20px">' . '<h2>' . esc_html__( 'Catálogo completo · JSON portable', 'taxocommerce-vocabulary-pro' ) . '</h2>';
        echo '<p>' . esc_html__( 'Copia portable para backup, análisis externo o traslado entre instalaciones. Los IDs numéricos viajan solo como auditoría; el destino se resuelve mediante claves portables.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<div class="tcv-grid">';

        echo '<div><h3>' . esc_html__( 'Exportar catálogo', 'taxocommerce-vocabulary-pro' ) . '</h3><form id="tcv-portable-export" data-endpoint="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-export-label="' . esc_attr( __( 'Exportación', 'taxocommerce-vocabulary-pro' ) ) . '" data-error-label="' . esc_attr( __( 'Error', 'taxocommerce-vocabulary-pro' ) ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tcv_export_portable_json">';
        wp_nonce_field( 'tcv_export_portable_json' );
        $labels = array(
            'masters'            => __( 'Maestros: Vocabulary, TIPO → ROL y atributos', 'taxocommerce-vocabulary-pro' ),
            'product_semantic'   => __( 'Producto → Vocabulary', 'taxocommerce-vocabulary-pro' ),
            'category_semantic'  => __( 'Categoría → Vocabulary', 'taxocommerce-vocabulary-pro' ),
            'product_attributes' => __( 'Producto → atributos canónicos', 'taxocommerce-vocabulary-pro' ),
            'product_tags'       => __( 'Producto → etiquetas WooCommerce', 'taxocommerce-vocabulary-pro' ),
            'post_semantic'       => __( 'Entradas → Vocabulary', 'taxocommerce-vocabulary-pro' ),
            'page_semantic'       => __( 'Páginas y landings → Vocabulary', 'taxocommerce-vocabulary-pro' ),
        );
        echo '<p><label for="tcv-portable-category"><strong>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' ) . '</strong></label><br>';
        wp_dropdown_categories( array(
            'taxonomy'        => 'product_cat',
            'name'            => 'export_category_id',
            'id'              => 'tcv-portable-category',
            'hide_empty'      => false,
            'hierarchical'    => true,
            'show_option_all' => __( 'Todas las categorías', 'taxocommerce-vocabulary-pro' ),
            'value_field'     => 'term_id',
        ) );
        echo '</p>';
        foreach ( $labels as $scope => $label ) {
            echo '<label style="display:block;margin:6px 0"><input type="checkbox" name="scope[]" value="' . esc_attr( $scope ) . '" checked> ' . esc_html( $label ) . '</label>';
        }
        echo '<p>' . '<button class="button button-primary">' . esc_html__( 'Descargar JSON completo', 'taxocommerce-vocabulary-pro' ) . '</button> <button type="button" class="button" data-export-cancel hidden>' . esc_html__( 'Cancelar', 'taxocommerce-vocabulary-pro' ) . '</button>' . '</p><progress max="1" value="0" hidden></progress><p role="status" aria-live="polite"></p></form>';
        echo '<p class="description">' . esc_html__( 'No incluye productos completos, imágenes, pedidos, usuarios ni configuración general de WordPress.', 'taxocommerce-vocabulary-pro' ) . '</p>' . '</div>';

        echo '<div>' . '<h3>' . esc_html__( 'Importar catálogo', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<p>' . '<strong>' . esc_html__( 'La simulación es obligatoria.', 'taxocommerce-vocabulary-pro' ) . '</strong>' . ' ' . esc_html__( 'Para aplicar debes volver a subir exactamente el mismo archivo y mantener el mismo modo.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tcv_import_portable_json">';
        wp_nonce_field( 'tcv_import_portable_json' );
        echo '<p><input type="file" name="portable_json" accept=".json,.csv,application/json,text/csv" required></p>';
        echo '<p>' . '<label>' . '<strong>' . esc_html__( 'Modo', 'taxocommerce-vocabulary-pro' ) . '</strong>' . '<br>' . '<select name="portable_mode">';
        echo '<option value="merge">' . esc_html__( 'MERGE · añadir/actualizar sin retirar asignaciones locales', 'taxocommerce-vocabulary-pro' ) . '</option>';
        echo '<option value="mirror">' . esc_html__( 'MIRROR · igualar asignaciones de los objetos incluidos', 'taxocommerce-vocabulary-pro' ) . '</option>';
        echo '</select></label></p>';
        echo '<p>' . '<button class="button button-primary" name="portable_intent" value="preview">' . esc_html__( '1. Simular importación', 'taxocommerce-vocabulary-pro' ) . '</button>' . '</p>';
        echo '<p>' . '<button class="button" name="portable_intent" value="apply">' . esc_html__( '2. Aplicar archivo simulado', 'taxocommerce-vocabulary-pro' ) . '</button>' . '</p>';
        echo '</form>';
        if ( is_array( $preview ) && ! empty( $preview['summary'] ) ) {
            echo '<p class="description"><strong>' . esc_html__( 'Última simulación:', 'taxocommerce-vocabulary-pro' ) . '</strong> ' . esc_html( wp_json_encode( $preview['summary'], JSON_UNESCAPED_UNICODE ) ) . '</p>';
        }
        if ( ! empty( $preview['conflicts'] ) ) {
            echo '<pre>' . esc_html( implode( "\n", $preview['conflicts'] ) ) . '</pre>';
        }
        if ( is_array( $report ) ) {
            echo '<p><strong>' . esc_html__( 'Último resultado:', 'taxocommerce-vocabulary-pro' ) . '</strong></p><pre>' . esc_html( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
        }
        echo '<p class="description">' . esc_html__( 'MIRROR sustituye las asignaciones incluidas de productos/categorías y sus atributos; por seguridad no borra maestros canónicos que no estén en el paquete.', 'taxocommerce-vocabulary-pro' ) . '</p>' . '</div>';
        echo '</div></div>';
    }

    private static function requested_scopes() {
        // Verify the export form within the input-reading method as well as its caller.
        check_admin_referer( 'tcv_export_portable_json' );
        $raw = isset( $_POST['scope'] ) && is_array( $_POST['scope'] )
            ? array_map( 'sanitize_key', wp_unslash( $_POST['scope'] ) )
            : self::allowed_scopes();
        return array_values( array_intersect( self::allowed_scopes(), array_unique( $raw ) ) );
    }

    /** Validate category selection in both batch and traditional export endpoints. */
    private static function requested_category() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Both caller endpoints check tcv_export_portable_json before reading this value.
        $raw = isset( $_POST['export_category_id'] ) ? sanitize_text_field( wp_unslash( $_POST['export_category_id'] ) ) : '0';
        if ( ! is_string( $raw ) || ! preg_match( '/^(0|[1-9][0-9]*)$/', $raw ) ) {
            throw new InvalidArgumentException( 'invalid_category' );
        }
        $category_id = absint( $raw );
        self::category_ids( $category_id );
        return $category_id;
    }

    /** Category and all descendants, verified against the native WooCommerce taxonomy. */
    private static function category_ids( $category_id ) {
        $category_id = absint( $category_id );
        if ( 0 === $category_id ) {
            return array();
        }
        $term = get_term( $category_id, 'product_cat' );
        if ( ! $term || is_wp_error( $term ) || 'product_cat' !== $term->taxonomy ) {
            throw new InvalidArgumentException( 'invalid_category' );
        }
        $children = get_term_children( $category_id, 'product_cat' );
        if ( is_wp_error( $children ) ) {
            throw new RuntimeException( 'category_children' );
        }
        return array_values( array_unique( array_map( 'absint', array_merge( array( $category_id ), $children ) ) ) );
    }

    /** Categories are validated native term IDs, supplied only through %s prepared placeholders. */
    private static function product_category_list( $category_id ) {
        return implode( ',', self::category_ids( $category_id ) );
    }

    private static function canonical_json( $value ) {
        return wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
    }

    private static function fingerprint( $value ) {
        return hash( 'sha256', (string) self::canonical_json( $value ) );
    }

    public static function export_download() {
        self::guard();
        check_admin_referer( 'tcv_export_portable_json' );
        $scopes = self::requested_scopes();
        if ( ! $scopes ) {
            wp_die( 'Selecciona al menos una capa.' );
        }

        try {
            $category_id = self::requested_category();
            if ( self::includes_products( $scopes ) && count( self::product_page_ids( $scopes, 0, PHP_INT_MAX, 101, $category_id ) ) > 100 ) {
                wp_die( esc_html__( 'Descargar JSON completo', 'taxocommerce-vocabulary-pro' ) . ': JavaScript. ' . esc_html__( 'Error', 'taxocommerce-vocabulary-pro' ) );
            }
            $document = self::build_document( $scopes, $category_id );
        } catch ( Throwable $error ) {
            wp_die( esc_html__( 'Error', 'taxocommerce-vocabulary-pro' ), '', array( 'response'=>500 ) );
        }
        if ( is_wp_error( $document ) ) {
            wp_die( esc_html( $document->get_error_message() ) );
        }

        $json = wp_json_encode( $document, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
        if ( ! is_string( $json ) || '' === $json ) {
            wp_die( 'No se pudo generar el catálogo portable.' );
        }

        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-vocabulary-' . gmdate( 'Ymd-His' ) . '.json"' );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    private static function includes_products( $scopes ) {
        return (bool) array_intersect( array( 'product_semantic', 'product_attributes', 'product_tags' ), $scopes );
    }

    /** Page native product identities without materializing the full ID list. */
    public static function product_page_ids( $scopes, $after, $ceiling, $limit, $category_id = 0 ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live canonical export, never serve stale assignments.
        $ids = $wpdb->get_col( $wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p
             WHERE p.post_type='product' AND p.ID>%d AND p.ID<=%d
             AND ((%d=1 AND EXISTS (SELECT 1 FROM %i ov WHERE ov.object_type='product' AND ov.object_id=p.ID))
             OR (%d=1 AND EXISTS (SELECT 1 FROM %i pa WHERE pa.product_id=p.ID))
             OR (%d=1 AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=p.ID AND tt.taxonomy='product_tag')))
             AND (%d=0 OR EXISTS (SELECT 1 FROM {$wpdb->term_relationships} ctr
                 INNER JOIN {$wpdb->term_taxonomy} ctt ON ctt.term_taxonomy_id=ctr.term_taxonomy_id
                 WHERE ctr.object_id=p.ID AND ctt.taxonomy='product_cat'
                 AND FIND_IN_SET(ctt.term_id, %s)>0))
             ORDER BY p.ID LIMIT %d",
            $after, $ceiling, (int) in_array( 'product_semantic', $scopes, true ), $t['objects'],
            (int) in_array( 'product_attributes', $scopes, true ), $t['product_att'],
            (int) in_array( 'product_tags', $scopes, true ), $category_id, self::product_category_list( $category_id ), min( 101, max( 1, $limit ) )
        ) );
        if ( $wpdb->last_error || ! is_array( $ids ) ) {
            throw new RuntimeException( 'product_ids' );
        }
        return array_map( 'absint', (array) $ids );
    }

    /** Count the selected product rows and freeze the upper identity bound. */
    public static function product_bounds( $scopes, $category_id = 0 ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live bounds of the export, including products assigned by other modules.
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS n,COALESCE(MAX(p.ID),0) AS ceiling FROM {$wpdb->posts} p
             WHERE p.post_type='product'
             AND ((%d=1 AND EXISTS (SELECT 1 FROM %i ov WHERE ov.object_type='product' AND ov.object_id=p.ID))
             OR (%d=1 AND EXISTS (SELECT 1 FROM %i pa WHERE pa.product_id=p.ID))
             OR (%d=1 AND EXISTS (SELECT 1 FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id=tr.term_taxonomy_id WHERE tr.object_id=p.ID AND tt.taxonomy='product_tag')))
             AND (%d=0 OR EXISTS (SELECT 1 FROM {$wpdb->term_relationships} ctr
                 INNER JOIN {$wpdb->term_taxonomy} ctt ON ctt.term_taxonomy_id=ctr.term_taxonomy_id
                 WHERE ctr.object_id=p.ID AND ctt.taxonomy='product_cat'
                 AND FIND_IN_SET(ctt.term_id, %s)>0))",
            (int) in_array( 'product_semantic', $scopes, true ), $t['objects'],
            (int) in_array( 'product_attributes', $scopes, true ), $t['product_att'],
            (int) in_array( 'product_tags', $scopes, true ), $category_id, self::product_category_list( $category_id )
        ), ARRAY_A );
        if ( $wpdb->last_error || ! is_array( $row ) ) {
            throw new RuntimeException( 'product_bounds' );
        }
        return array( 'total' => absint( $row['n'] ), 'ceiling' => absint( $row['ceiling'] ) );
    }

    public static function export_batch_request() {
        self::guard();
        check_ajax_referer( 'tcv_export_portable_json' );
        $scopes = self::requested_scopes();
        if ( ! $scopes ) {
            wp_send_json_error( array(), 400 );
        }
        $phase = isset( $_POST['phase'] ) ? sanitize_key( wp_unslash( $_POST['phase'] ) ) : '';
        try {
            $category_id = self::requested_category();
            if ( 'start' === $phase ) {
                $bounds = self::includes_products( $scopes ) ? self::product_bounds( $scopes, $category_id ) : array( 'total'=>0, 'ceiling'=>0 );
                $small = self::build_document( array_diff( $scopes, array( 'product_semantic', 'product_attributes', 'product_tags' ) ), $category_id );
                $small['manifest']['scope'] = $scopes;
                $small['manifest']['plugin_version'] = TAXOCOMMERCE_VOCABULARY_PRO_VERSION;
                $small['manifest']['snapshot_policy'] = 'live_batched_not_transactional';
                $small['manifest']['counts']['products'] = $bounds['total'];
                $sections = array();
                foreach ( $small['sections'] as $name => $section ) {
                    $sections[$name] = self::canonical_json( $section );
                    if ( ! is_string( $sections[$name] ) ) throw new RuntimeException( 'encode_section' );
                }
                unset( $small['sections'] );
                wp_send_json_success( array_merge( $bounds, array( 'document'=>$small, 'sections'=>$sections, 'products'=>self::includes_products( $scopes ), 'batch_size'=>self::EXPORT_BATCH_SIZE ) ) );
            }
            $ceiling = isset( $_POST['ceiling'] ) ? absint( $_POST['ceiling'] ) : 0;
            $after = isset( $_POST['after'] ) ? absint( $_POST['after'] ) : 0;
            if ( 'finish' === $phase ) {
                wp_send_json_success( self::includes_products( $scopes ) ? self::product_bounds( $scopes, $category_id ) : array( 'total'=>0, 'ceiling'=>0 ) );
            }
            if ( 'page' !== $phase || ! self::includes_products( $scopes ) || $after > $ceiling ) {
                wp_send_json_error( array(), 400 );
            }
            $ids = self::product_page_ids( $scopes, $after, $ceiling, self::EXPORT_BATCH_SIZE, $category_id );
            $rows = self::export_products( $scopes, $ids, $category_id );
            if ( count( $rows ) !== count( $ids ) ) throw new RuntimeException( 'catalog_changed' );
            $json = self::canonical_json( $rows );
            if ( ! is_string( $json ) ) throw new RuntimeException( 'encode_products' );
            wp_send_json_success( array( 'rows'=>$json, 'count'=>count($ids), 'cursor'=>$ids ? end($ids) : $after, 'done'=>count($ids)<self::EXPORT_BATCH_SIZE ) );
        } catch ( Throwable $error ) {
            wp_send_json_error( array( 'code'=>'tcv_portable_export_failed' ), 500 );
        }
    }

    public static function build_document( $scopes, $category_id = 0 ) {
        $scopes = array_values( array_intersect( self::allowed_scopes(), (array) $scopes ) );
        $sections = array();

        if ( in_array( 'masters', $scopes, true ) ) {
            $sections['masters'] = self::export_masters();
        }
        if ( in_array( 'product_semantic', $scopes, true ) || in_array( 'product_attributes', $scopes, true ) || in_array( 'product_tags', $scopes, true ) ) {
            $sections['products'] = self::export_products( $scopes, null, $category_id );
        }
        if ( in_array( 'category_semantic', $scopes, true ) ) {
            $sections['categories'] = self::export_categories( $category_id );
        }
        if ( in_array( 'post_semantic', $scopes, true ) || in_array( 'page_semantic', $scopes, true ) ) {
            $sections['content'] = self::export_content( $scopes );
        }

        $integrity = self::integrity_summary();
        return array(
            'schema' => array(
                'name'    => self::SCHEMA,
                'version' => self::VERSION,
            ),
            'manifest' => array(
                'plugin_version'  => defined( 'TAXOCOMMERCE_VOCABULARY_VERSION' ) ? TAXOCOMMERCE_VOCABULARY_VERSION : '',
                'generated_at'    => gmdate( 'c' ),
                'source_home_url' => home_url( '/' ),
                'environment'     => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : '',
                'scope'           => $scopes,
                'category_filter' => $category_id ? array( 'category' => self::category_identity( get_term( $category_id, 'product_cat' ) ), 'include_descendants' => true ) : null,
                'identity_policy' => 'numeric_ids_audit_only',
                'fingerprint'     => self::fingerprint( $sections ),
                'counts'          => self::counts( $sections ),
            ),
            'integrity_summary' => $integrity,
            'sections'          => $sections,
        );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function export_masters() {
        global $wpdb;
        $t = TCV_Schema::tables();

        $vocabulary = $wpdb->get_results(
            $wpdb->prepare( "SELECT id,semantic_group,slug,label,parent_id,source,active
             FROM %i
             ORDER BY semantic_group,slug", $t['vocabulary'] ),
            ARRAY_A
        );
        $type_roles = $wpdb->get_results(
            $wpdb->prepare( "SELECT tv.slug AS type_slug,rv.slug AS role_slug,m.confidence,m.source,m.active
             FROM %i m
             INNER JOIN %i tv ON tv.id=m.type_vocabulary_id
             INNER JOIN %i rv ON rv.id=m.role_vocabulary_id
             ORDER BY tv.slug", $t['type_role'], $t['vocabulary'], $t['vocabulary'] ),
            ARRAY_A
        );
        $attributes = $wpdb->get_results(
            $wpdb->prepare( "SELECT id,slug,nombre,grupo,tipo,unidad_tipo,unidad_base,multiple,filtrable,visible,seo,orden,activo
             FROM %i ORDER BY orden,slug", $t['attributes'] ),
            ARRAY_A
        );
        $terms = $wpdb->get_results(
            $wpdb->prepare( "SELECT a.slug AS attribute_slug,t.id,t.slug,t.nombre,t.orden,t.activo
             FROM %i t INNER JOIN %i a ON a.id=t.atributo_id
             ORDER BY a.slug,t.orden,t.slug", $t['terms'], $t['attributes'] ),
            ARRAY_A
        );
        $aliases = $wpdb->get_results(
            $wpdb->prepare( "SELECT a.slug AS attribute_slug,t.slug AS term_slug,x.alias
             FROM %i x
             INNER JOIN %i a ON a.id=x.atributo_id
             LEFT JOIN %i t ON t.id=x.termino_id
             ORDER BY a.slug,t.slug,x.alias", $t['aliases'], $t['attributes'], $t['terms'] ),
            ARRAY_A
        );

        $id_to_key = array();
        foreach ( (array) $vocabulary as $row ) {
            $id_to_key[ absint( $row['id'] ) ] = sanitize_key( $row['semantic_group'] ) . ':' . sanitize_title( $row['slug'] );
        }
        foreach ( $vocabulary as &$row ) {
            $row['source_id'] = absint( $row['id'] );
            $row['parent_key'] = ! empty( $row['parent_id'] ) && isset( $id_to_key[ absint( $row['parent_id'] ) ] ) ? $id_to_key[ absint( $row['parent_id'] ) ] : '';
            unset( $row['id'], $row['parent_id'] );
        }
        unset( $row );

        foreach ( $attributes as &$row ) {
            $row['source_id'] = absint( $row['id'] );
            unset( $row['id'] );
        }
        unset( $row );
        foreach ( $terms as &$row ) {
            $row['source_id'] = absint( $row['id'] );
            unset( $row['id'] );
        }
        unset( $row );

        return array(
            'vocabulary'       => array_values( $vocabulary ),
            'type_role_map'    => array_values( $type_roles ),
            'attributes'       => array_values( $attributes ),
            'attribute_terms'  => array_values( $terms ),
            'attribute_aliases'=> array_values( $aliases ),
        );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function product_identity( $product_id ) {
        $post = get_post( $product_id );
        return array(
            'source_id'            => absint( $product_id ),
            'provider'             => sanitize_text_field( (string) get_post_meta( $product_id, '_seo_proveedor', true ) ),
            'provider_external_id' => sanitize_text_field( (string) get_post_meta( $product_id, '_seo_proveedor_id_externo', true ) ),
            'sku'                  => sanitize_text_field( (string) get_post_meta( $product_id, '_sku', true ) ),
            'slug'                 => $post ? sanitize_title( $post->post_name ) : '',
        );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function export_products( $scopes, $selected_ids = null, $category_id = 0 ) {
        if ( null === $selected_ids ) {
            $bounds = self::product_bounds( $scopes, $category_id );
            $out = array();
            $cursor = 0;
            do {
                $ids = self::product_page_ids( $scopes, $cursor, $bounds['ceiling'], self::EXPORT_BATCH_SIZE, $category_id );
                if ( ! $ids ) {
                    break;
                }
                $out = array_merge( $out, self::export_products( $scopes, $ids, $category_id ) );
                $cursor = end( $ids );
            } while ( count( $ids ) === self::EXPORT_BATCH_SIZE );
            if ( count( $out ) !== $bounds['total'] ) {
                throw new RuntimeException( 'catalog_changed' );
            }
            return $out;
        }
        if ( ! $selected_ids ) {
            return array();
        }
        global $wpdb;
        $t = TCV_Schema::tables();
        $ids = array_values( array_unique( array_map( 'absint', $selected_ids ) ) );
        if ( count( $ids ) > self::EXPORT_BATCH_SIZE ) {
            throw new RuntimeException( 'batch_limit' );
        }
        $rows = array();
        $sem = in_array( 'product_semantic', $scopes, true );
        $att = in_array( 'product_attributes', $scopes, true );
        $tags = in_array( 'product_tags', $scopes, true );
        foreach ( $ids as $id ) {
            if ( 'product' !== get_post_type( $id ) ) {
                throw new RuntimeException( 'catalog_changed' );
            }
            $rows[$id] = array( 'identity' => self::product_identity( $id ) );
            if ( $wpdb->last_error ) {
                throw new RuntimeException( 'product_identity' );
            }
            if ( $sem ) {
                $rows[$id]['semantic'] = array();
            }
            if ( $att ) {
                $rows[$id]['attributes'] = array();
            }
            if ( $tags ) {
                $rows[$id]['product_tags'] = array();
            }
        }
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        if ( $sem ) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One prepared ID for each generated %d placeholder.
            $values = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Generated placeholders only; all identifiers and IDs are prepared.
                "SELECT ov.object_id AS product_id,v.semantic_group,v.slug,v.label,ov.source,ov.confidence,ov.status FROM %i ov INNER JOIN %i v ON v.id=ov.vocabulary_id WHERE ov.object_type='product' AND ov.object_id IN ($placeholders) ORDER BY ov.object_id,v.semantic_group,v.slug", array_merge( array( $t['objects'], $t['vocabulary'] ), $ids )
            ), ARRAY_A );
            if ( $wpdb->last_error || ! is_array( $values ) ) {
                throw new RuntimeException( 'semantic_export' );
            }
            foreach ( $values as $value ) {
                $id = absint( $value['product_id'] );
                unset( $value['product_id'] );
                $rows[$id]['semantic'][] = $value;
            }
        }
        if ( $att ) {
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One prepared ID for each generated %d placeholder.
            $values = $wpdb->get_results( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Generated placeholders only; all identifiers and IDs are prepared.
                "SELECT pa.product_id,a.slug AS attribute_slug,t.slug AS term_slug,pa.valor_texto,pa.valor_numero,pa.valor_numero_max,pa.unidad,pa.valor_original,pa.orden FROM %i pa INNER JOIN %i a ON a.id=pa.atributo_id LEFT JOIN %i t ON t.id=pa.termino_id WHERE pa.product_id IN ($placeholders) ORDER BY pa.product_id,pa.orden,pa.id",
                array_merge( array( $t['product_att'], $t['attributes'], $t['terms'] ), $ids )
            ), ARRAY_A );
            if ( $wpdb->last_error || ! is_array( $values ) ) {
                throw new RuntimeException( 'attribute_export' );
            }
            foreach ( $values as $value ) {
                $id = absint( $value['product_id'] );
                unset( $value['product_id'] );
                $rows[$id]['attributes'][] = $value;
            }
        }
        if ( $tags ) {
            $terms = wp_get_object_terms( $ids, 'product_tag', array( 'fields'=>'all_with_object_id' ) );
            if ( is_wp_error( $terms ) || $wpdb->last_error ) {
                throw new RuntimeException( 'tag_export' );
            }
            foreach ( $terms as $term ) {
                $id = absint( $term->object_id );
                $rows[$id]['product_tags'][] = array( 'slug'=>$term->slug, 'name'=>$term->name );
            }
        }
        return array_values( $rows );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function category_identity( $term ) {
        $path = array();
        $parent = absint( $term->parent );
        $guard = 0;
        while ( $parent && $guard++ < 30 ) {
            $p = get_term( $parent, 'product_cat' );
            if ( ! $p || is_wp_error( $p ) ) {
                break;
            }
            array_unshift( $path, $p->slug );
            $parent = absint( $p->parent );
        }
        return array(
            'source_id' => absint( $term->term_id ),
            'taxonomy'  => 'product_cat',
            'slug'      => $term->slug,
            'path_slugs'=> $path,
        );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function export_categories( $category_id = 0 ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $ids = (array) $wpdb->get_col(
            $wpdb->prepare( "SELECT DISTINCT object_id FROM %i WHERE object_type='product_cat' ORDER BY object_id", $t['objects'] )
        );
        $out = array();
        $allowed_ids = self::category_ids( $category_id );
        foreach ( $ids as $term_id ) {
            if ( $category_id && ! in_array( absint( $term_id ), $allowed_ids, true ) ) {
                continue;
            }
            $term = get_term( absint( $term_id ), 'product_cat' );
            if ( ! $term || is_wp_error( $term ) ) {
                continue;
            }
            $semantic = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT v.semantic_group,v.slug,v.label,ov.source,ov.confidence,ov.status
                     FROM %i ov
                     INNER JOIN %i v ON v.id=ov.vocabulary_id
                     WHERE ov.object_type='product_cat' AND ov.object_id=%d
                     ORDER BY v.semantic_group,v.slug", $t['objects'], $t['vocabulary'],
                    $term->term_id
                ),
                ARRAY_A
            );
            $out[] = array(
                'identity' => self::category_identity( $term ),
                'semantic' => $semantic,
            );
        }
        return $out;
    }


    /**
     * Export semantic assignments for native WordPress posts and pages.
     * Landings are regular pages with a structural role and use object_type=page.
     * Numeric source IDs are audit-only; resolution uses the portable path.
     *
     * @param array $scopes Selected export sections.
     * @return array
     */
    private static function export_content( $scopes ) {
        global $wpdb;
        $tables = TCV_Schema::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit export of the canonical semantic relations with live state.
        $objects = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT object_type,object_id FROM %i
                 WHERE object_type IN ('post','page') ORDER BY object_type,object_id",
                $tables['objects']
            ),
            ARRAY_A
        );
        $result = array();
        foreach ( $objects as $row ) {
            $type = sanitize_key( (string) ( $row['object_type'] ?? '' ) );
            if ( ! in_array( $type . '_semantic', $scopes, true ) ) {
                continue;
            }
            $id = absint( $row['object_id'] ?? 0 );
            $post = $id ? get_post( $id ) : null;
            if ( ! $post || $post->post_type !== $type || 'trash' === $post->post_status ) {
                continue;
            }
            $path = 'page' === $type ? get_page_uri( $id ) : $post->post_name;
            if ( ! is_string( $path ) || '' === $path ) {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The export must read the current canonical associations.
            $semantic = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT v.semantic_group,v.slug,v.label,ov.source,ov.confidence,ov.status
                     FROM %i ov INNER JOIN %i v ON v.id=ov.vocabulary_id
                     WHERE ov.object_type=%s AND ov.object_id=%d
                     ORDER BY v.semantic_group,v.slug",
                    $tables['objects'],
                    $tables['vocabulary'],
                    $type,
                    $id
                ),
                ARRAY_A
            );
            $result[] = array(
                'identity' => array(
                    'source_id' => $id,
                    'post_type' => $type,
                    'path'      => $path,
                ),
                'semantic' => $semantic,
            );
        }
        return $result;
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function counts( $sections ) {
        return array(
            'vocabulary'  => count( (array) ( $sections['masters']['vocabulary'] ?? array() ) ),
            'type_role'   => count( (array) ( $sections['masters']['type_role_map'] ?? array() ) ),
            'attributes'  => count( (array) ( $sections['masters']['attributes'] ?? array() ) ),
            'attribute_terms' => count( (array) ( $sections['masters']['attribute_terms'] ?? array() ) ),
            'attribute_aliases' => count( (array) ( $sections['masters']['attribute_aliases'] ?? array() ) ),
            'products'    => count( (array) ( $sections['products'] ?? array() ) ),
            'categories'  => count( (array) ( $sections['categories'] ?? array() ) ),
            'content'     => count( (array) ( $sections['content'] ?? array() ) ),
        );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    public static function integrity_summary() {
        global $wpdb;
        $t = TCV_Schema::tables();
        $groups = $wpdb->get_results(
            $wpdb->prepare( "SELECT semantic_group,COUNT(*) n FROM %i WHERE active=1 GROUP BY semantic_group", $t['vocabulary'] ),
            OBJECT_K
        );
        $orphans = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM %i ov LEFT JOIN %i v ON v.id=ov.vocabulary_id WHERE v.id IS NULL", $t['objects'], $t['vocabulary'] )
        );
        $inactive_relations = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM %i ov INNER JOIN %i v ON v.id=ov.vocabulary_id WHERE ov.status=1 AND v.active=0", $t['objects'], $t['vocabulary'] )
        );
        $types_without_role = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*)
             FROM %i v
             LEFT JOIN %i m ON m.type_vocabulary_id=v.id AND m.active=1
             WHERE v.semantic_group='tipo' AND v.active=1 AND m.id IS NULL", $t['vocabulary'], $t['type_role'] )
        );
        return array(
            'groups' => array(
                'tipo'       => (int) ( $groups['tipo']->n ?? 0 ),
                'rol'        => (int) ( $groups['rol']->n ?? 0 ),
                'aplicacion' => (int) ( $groups['aplicacion']->n ?? 0 ),
                'plataforma' => (int) ( $groups['plataforma']->n ?? 0 ),
                'subtipo'    => (int) ( $groups['subtipo']->n ?? 0 ),
            ),
            'object_relations'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status=1", $t['objects'] ) ),
            'product_attribute_rows'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $t['product_att'] ) ),
            'orphan_relations'        => $orphans,
            'inactive_term_relations' => $inactive_relations,
            'active_types_without_role'=> $types_without_role,
        );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function read_uploaded_document() {
        // The only caller is nonce-protected; check here too so the upload
        // cannot be read through a future unprotected caller.
        check_admin_referer( 'tcv_import_portable_json' );
        // An uploaded temporary path must remain unchanged, so validate its
        // PHP origin and upload error rather than rewriting the path.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- PHP's uploaded-file metadata must remain unmodified; validated with UPLOAD_ERR_OK, is_uploaded_file() and size.
        $upload = isset( $_FILES['portable_json'] ) && is_array( $_FILES['portable_json'] ) ? $_FILES['portable_json'] : array();
        $tmp_path = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
        $upload_error = isset( $upload['error'] ) ? absint( $upload['error'] ) : UPLOAD_ERR_NO_FILE;
        if ( UPLOAD_ERR_OK !== $upload_error || '' === $tmp_path || ! is_uploaded_file( $tmp_path ) ) {
            return new WP_Error( 'tcv_portable_missing', 'No se ha recibido ningún JSON.' );
        }
        $size = absint( $upload['size'] ?? 0 );
        if ( $size < 2 || $size > 268435456 ) {
            return new WP_Error( 'tcv_portable_size', 'El archivo está vacío o supera 256 MiB.' );
        }
        $raw = file_get_contents( $tmp_path );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return new WP_Error( 'tcv_portable_read', 'No se pudo leer el archivo.' );
        }
        $document = json_decode( $raw, true );
        if ( ! is_array( $document ) && 0 === strpos( ltrim( $raw, "\xEF\xBB\xBF" ), 'row_type;' ) ) {
            $document = self::parse_attribute_csv( $raw );
            if ( is_wp_error( $document ) ) {
                return $document;
            }
        }
        if ( ! is_array( $document ) ) {
            return new WP_Error( 'tcv_portable_json', 'El archivo no contiene JSON válido.' );
        }
        $valid = self::validate_document( $document );
        if ( is_wp_error( $valid ) ) {
            return $valid;
        }
        return array( 'document' => $document, 'hash' => hash( 'sha256', $raw ) );
    }

    private static function parse_attribute_csv( $raw ) {
        $stream = fopen( 'php://temp', 'w+' );
        fwrite( $stream, ltrim( $raw, "\xEF\xBB\xBF" ) );
        rewind( $stream );
        $header = fgetcsv( $stream, 0, ';', '"', '' );
        $required = explode( ';', 'row_type;attribute_slug;attribute_name;group;type;unit_type;unit_base;multiple;filterable;visible;seo;sort;active;term_slug;term_name;term_sort;term_active;alias' );
        if ( ! is_array( $header ) || array_diff( $required, $header ) || count( $header ) !== count( array_unique( $header ) ) ) {
            fclose( $stream );
            return new WP_Error( 'tcv_csv_header', 'CSV: cabecera incompatible con la exportación de atributos.' );
        }
        $masters = array( 'attributes' => array(), 'attribute_terms' => array(), 'attribute_aliases' => array() );
        $line = 1;
        while ( false !== ( $values = fgetcsv( $stream, 0, ';', '"', '' ) ) ) {
            ++$line;
            if ( array( null ) === $values ) { continue; }
            if ( count( $header ) !== count( $values ) ) {
                fclose( $stream );
                return new WP_Error( 'tcv_csv_columns', 'CSV: columnas incorrectas, fila ' . $line );
            }
            $row = array_combine( $header, $values );
            $slug = $row['attribute_slug'] ?? '';
            if ( 'attribute' === $row['row_type'] && $slug && ! empty( $row['attribute_name'] ) ) {
                $masters['attributes'][] = array( 'slug'=>$slug, 'nombre'=>$row['attribute_name'], 'grupo'=>$row['group'], 'tipo'=>$row['type'], 'unidad_tipo'=>$row['unit_type'], 'unidad_base'=>$row['unit_base'], 'multiple'=>$row['multiple'], 'filtrable'=>$row['filterable'], 'visible'=>$row['visible'], 'seo'=>$row['seo'], 'orden'=>$row['sort'], 'activo'=>$row['active'] );
            } elseif ( 'term' === $row['row_type'] && $slug && ! empty( $row['term_slug'] ) && ! empty( $row['term_name'] ) ) {
                $masters['attribute_terms'][] = array( 'attribute_slug'=>$slug, 'slug'=>$row['term_slug'], 'nombre'=>$row['term_name'], 'orden'=>$row['term_sort'], 'activo'=>$row['term_active'] );
            } elseif ( 'alias' === $row['row_type'] && $slug && ! empty( $row['alias'] ) ) {
                $masters['attribute_aliases'][] = array( 'attribute_slug'=>$slug, 'term_slug'=>$row['term_slug'] ?? '', 'alias'=>$row['alias'] );
            } else {
                fclose( $stream );
                return new WP_Error( 'tcv_csv_row', 'CSV: fila no válida ' . $line );
            }
        }
        fclose( $stream );
        return array( 'schema'=>array( 'name'=>self::SCHEMA, 'version'=>self::VERSION ), 'sections'=>array( 'masters'=>$masters ) );
    }

    private static function validate_document( $document ) {
        if ( (string) ( $document['schema']['name'] ?? '' ) !== self::SCHEMA || absint( $document['schema']['version'] ?? 0 ) !== self::VERSION ) {
            return new WP_Error( 'tcv_portable_schema', 'Esquema de catálogo portable no compatible.' );
        }
        if ( empty( $document['sections'] ) || ! is_array( $document['sections'] ) ) {
            return new WP_Error( 'tcv_portable_sections', 'El paquete no contiene secciones.' );
        }
        return true;
    }

    private static function preview_key() {
        return 'tcv_portable_preview_' . get_current_user_id();
    }

    public static function import_request() {
        self::guard();
        check_admin_referer( 'tcv_import_portable_json' );
        delete_transient( self::preview_key() . '_report' );
        $loaded = self::read_uploaded_document();
        if ( is_wp_error( $loaded ) ) {
            self::redirect( 'error', $loaded->get_error_message() );
        }

        $mode = isset( $_POST['portable_mode'] ) ? sanitize_key( wp_unslash( $_POST['portable_mode'] ) ) : 'merge';
        if ( ! in_array( $mode, array( 'merge', 'mirror' ), true ) ) {
            $mode = 'merge';
        }
        $intent = isset( $_POST['portable_intent'] ) ? sanitize_key( wp_unslash( $_POST['portable_intent'] ) ) : 'preview';
        if ( ! in_array( $intent, array( 'preview', 'apply' ), true ) ) {
            self::redirect( 'error', __( 'Acción de importación no válida.', 'taxocommerce-vocabulary-pro' ) );
        }

        // Preview only reads the catalogue. For apply, keep the same session
        // lock from analysis through validation and writes; the registered
        // shutdown callback also releases it on redirect/error exits.
        if ( 'apply' === $intent ) {
            TCV_Classifier_Batch::require_write_guard();
        }
        $plan = self::analyze_document( $loaded['document'], $mode );
        set_transient( self::preview_key() . '_report', array( 'phase'=>$intent, 'status'=>'running', 'summary'=>$plan['summary'], 'conflicts'=>$plan['conflicts'] ), self::PREVIEW_TTL );

        if ( 'preview' === $intent ) {
            set_transient(
                self::preview_key(),
                array(
                    'hash'        => $loaded['hash'],
                    'mode'        => $mode,
                    'fingerprint' => $plan['plan_fingerprint'],
                    'summary'     => $plan['summary'],
                    'conflicts'   => $plan['conflicts'],
                ),
                self::PREVIEW_TTL
            );
            $message = sprintf(
                'Simulación completada: %d objetos resolubles, %d conflictos. No se ha escrito ningún dato.',
                absint( $plan['summary']['resolved_objects'] ?? 0 ),
                count( $plan['conflicts'] )
            );
            self::redirect( count( $plan['conflicts'] ) ? 'error' : 'success', $message );
        }

        $preview = get_transient( self::preview_key() );
        if ( ! is_array( $preview ) || ! hash_equals( (string) ( $preview['hash'] ?? '' ), (string) $loaded['hash'] ) || (string) ( $preview['mode'] ?? '' ) !== $mode ) {
            self::redirect( 'error', 'Debes simular exactamente este mismo archivo y modo antes de aplicarlo.' );
        }
        if ( ! empty( $plan['conflicts'] ) ) {
            self::redirect( 'error', 'La importación contiene conflictos y no se ha aplicado.' );
        }
        if ( ! hash_equals( (string) ( $preview['fingerprint'] ?? '' ), (string) $plan['plan_fingerprint'] ) ) {
            self::redirect( 'error', 'El destino ha cambiado desde la simulación. Repite la simulación.' );
        }

        $result = self::apply_document( $loaded['document'], $mode );
        if ( is_wp_error( $result ) ) {
            self::redirect( 'error', $result->get_error_message() );
        }
        delete_transient( self::preview_key() );
        $report = get_transient( self::preview_key() . '_report' );
        $report['processed'] = $result;
        set_transient( self::preview_key() . '_report', $report, self::PREVIEW_TTL );
        self::redirect(
            'success',
            sprintf(
                'Catálogo aplicado: %d maestros actualizados/creados, %d objetos procesados.',
                absint( $result['masters'] ),
                absint( $result['objects'] )
            )
        );
    }

    private static function analyze_document( $document, $mode ) {
        $conflicts = array();
        $resolved = 0;

        foreach ( (array) ( $document['sections']['products'] ?? array() ) as $row ) {
            $id = self::resolve_product( (array) ( $row['identity'] ?? array() ) );
            if ( is_wp_error( $id ) ) {
                $conflicts[] = 'Producto: ' . $id->get_error_message();
            } else {
                $resolved++;
            }
        }
        foreach ( (array) ( $document['sections']['categories'] ?? array() ) as $row ) {
            $id = self::resolve_category( (array) ( $row['identity'] ?? array() ) );
            if ( is_wp_error( $id ) ) {
                $conflicts[] = 'Categoría: ' . $id->get_error_message();
            } else {
                $resolved++;
            }
        }

        foreach ( (array) ( $document['sections']['content'] ?? array() ) as $row ) {
            $id = self::resolve_content( (array) ( $row['identity'] ?? array() ) );
            if ( is_wp_error( $id ) ) {
                $conflicts[] = 'Contenido: ' . $id->get_error_message();
                continue;
            }
            foreach ( (array) ( $row['semantic'] ?? array() ) as $semantic ) {
                $group = sanitize_key( (string) ( $semantic['semantic_group'] ?? '' ) );
                $slug = sanitize_title( (string) ( $semantic['slug'] ?? '' ) );
                $in_package = false;
                foreach ( (array) ( $document['sections']['masters']['vocabulary'] ?? array() ) as $master ) {
                    if ( $group === sanitize_key( (string) ( $master['semantic_group'] ?? '' ) ) && $slug === sanitize_title( (string) ( $master['slug'] ?? '' ) ) ) {
                        $in_package = true;
                        break;
                    }
                }
                if ( ! in_array( $group, TCV_Classifier::GROUPS, true ) || '' === $slug || ( ! $in_package && ! self::vocabulary_id( $group, $slug ) ) ) {
                    $conflicts[] = 'Contenido: término de Vocabulary inexistente (' . $group . ':' . $slug . ').';
                }
            }
            $resolved++;
        }

        $counts = self::counts( $document['sections'] );
        if ( ! array_sum( $counts ) ) {
            $conflicts[] = 'El archivo no contiene registros importables en las secciones reconocidas.';
        }
        $summary = array(
            'mode'             => $mode,
            'resolved_objects' => $resolved,
            'masters'          => $counts,
            'products'         => count( (array) ( $document['sections']['products'] ?? array() ) ),
            'categories'       => count( (array) ( $document['sections']['categories'] ?? array() ) ),
            'content'          => count( (array) ( $document['sections']['content'] ?? array() ) ),
            'conflicts'        => count( $conflicts ),
        );
        $state = array(
            'document_fingerprint' => (string) ( $document['manifest']['fingerprint'] ?? self::fingerprint( $document['sections'] ) ),
            'summary'              => $summary,
            'conflicts'            => $conflicts,
            'destination_integrity'=> self::integrity_summary(),
        );
        return array(
            'summary'          => $summary,
            'conflicts'        => $conflicts,
            'plan_fingerprint' => self::fingerprint( $state ),
        );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function resolve_product( $identity ) {
        global $wpdb;
        $provider = sanitize_text_field( (string) ( $identity['provider'] ?? '' ) );
        $external = sanitize_text_field( (string) ( $identity['provider_external_id'] ?? '' ) );
        $sku = sanitize_text_field( (string) ( $identity['sku'] ?? '' ) );
        $slug = sanitize_title( (string) ( $identity['slug'] ?? '' ) );

        if ( '' !== $provider && '' !== $external ) {
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT p.ID
                     FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pe ON pe.post_id=p.ID AND pe.meta_key='_seo_proveedor_id_externo' AND pe.meta_value=%s
                     INNER JOIN {$wpdb->postmeta} pp ON pp.post_id=p.ID AND pp.meta_key='_seo_proveedor' AND pp.meta_value=%s
                     WHERE p.post_type='product' AND p.post_status<>'trash' LIMIT 2",
                    $external,
                    $provider
                )
            );
            if ( 1 === count( $ids ) ) {
                return absint( $ids[0] );
            }
            if ( count( $ids ) > 1 ) {
                return new WP_Error( 'tcv_product_ambiguous_provider', 'proveedor + id externo no es único.' );
            }
        }
        if ( '' !== $sku ) {
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT p.ID FROM {$wpdb->posts} p
                     INNER JOIN {$wpdb->postmeta} pm ON pm.post_id=p.ID AND pm.meta_key='_sku' AND pm.meta_value=%s
                     WHERE p.post_type='product' AND p.post_status<>'trash' LIMIT 2",
                    $sku
                )
            );
            if ( 1 === count( $ids ) ) {
                return absint( $ids[0] );
            }
            if ( count( $ids ) > 1 ) {
                return new WP_Error( 'tcv_product_ambiguous_sku', 'SKU duplicado: ' . $sku );
            }
        }
        if ( '' !== $slug ) {
            $post = get_page_by_path( $slug, OBJECT, 'product' );
            if ( $post && 'trash' !== $post->post_status ) {
                return absint( $post->ID );
            }
        }
        return new WP_Error( 'tcv_product_unresolved', 'no se pudo resolver ' . ( $sku ?: $external ?: $slug ?: 'sin identidad portable' ) );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function resolve_category( $identity ) {
        $slug = sanitize_title( (string) ( $identity['slug'] ?? '' ) );
        if ( '' === $slug ) {
            return new WP_Error( 'tcv_category_missing_slug', 'slug vacío.' );
        }
        $term = get_term_by( 'slug', $slug, 'product_cat' );
        if ( ! $term || is_wp_error( $term ) ) {
            return new WP_Error( 'tcv_category_unresolved', 'no existe product_cat/' . $slug );
        }

        $expected = array_values( array_filter( array_map( 'sanitize_title', (array) ( $identity['path_slugs'] ?? array() ) ) ) );
        if ( $expected ) {
            $actual = self::category_identity( $term );
            if ( $expected !== (array) $actual['path_slugs'] ) {
                return new WP_Error( 'tcv_category_path_conflict', 'la ruta de ' . $slug . ' no coincide.' );
            }
        }
        return absint( $term->term_id );
    }


    /**
     * Resolve a WordPress post or hierarchical page by portable path, never by
     * the numeric source ID. Reject ambiguous or deleted destinations.
     *
     * @param array $identity Portable source identity.
     * @return int|WP_Error
     */
    private static function resolve_content( $identity ) {
        $type = sanitize_key( (string) ( $identity['post_type'] ?? '' ) );
        if ( ! in_array( $type, array( 'post', 'page' ), true ) ) {
            return new WP_Error( 'tcv_content_type', 'Solo se admiten entradas y páginas de WordPress.' );
        }
        $raw_path = trim( (string) ( $identity['path'] ?? '' ), '/' );
        $parts = array_values( array_filter( array_map( 'sanitize_title', explode( '/', $raw_path ) ) ) );
        $path = implode( '/', $parts );
        if ( '' === $path || ( 'post' === $type && count( $parts ) !== 1 ) ) {
            return new WP_Error( 'tcv_content_path', 'Ruta de entrada o página vacía o inválida.' );
        }
        $post = get_page_by_path( $path, OBJECT, $type );
        if ( ! $post || $post->post_type !== $type || 'trash' === $post->post_status ) {
            return new WP_Error( 'tcv_content_not_found', 'No se encontró ' . $type . '/' . $path );
        }
        return absint( $post->ID );
    }

    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function vocabulary_id( $group, $slug ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        return absint(
            $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id FROM %i WHERE semantic_group=%s AND slug=%s LIMIT 1", $t['vocabulary'],
                    sanitize_key( $group ),
                    sanitize_title( $slug )
                )
            )
        );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function attribute_id( $slug ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        return absint( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE slug=%s LIMIT 1", $t['attributes'], sanitize_title( $slug ) ) ) );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function attribute_term_id( $attribute_id, $slug ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        if ( ! $attribute_id || ! $slug ) {
            return 0;
        }
        return absint( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE atributo_id=%d AND slug=%s LIMIT 1", $t['terms'], $attribute_id, sanitize_title( $slug ) ) ) );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    // Portable export, identity resolution and MERGE/MIRROR transactions require the live shared tables; no cross-module cache invalidation exists.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    /** WordPress returns false on SQL failure; it does not throw an exception. */
    private static function check_database_write( $result ) {
        global $wpdb;
        if ( false === $result ) {
            throw new RuntimeException( esc_html( $wpdb->last_error ?: __( 'Error', 'taxocommerce-vocabulary-pro' ) ) );
        }
    }

    private static function apply_document( $document, $mode ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $masters_count = 0;
        $objects_count = 0;

        $transaction_started = false;
        try {
            self::check_database_write( $wpdb->query( 'START TRANSACTION' ) );
            $transaction_started = true;
            $masters = (array) ( $document['sections']['masters'] ?? array() );
            if ( $masters ) {
                foreach ( (array) ( $masters['vocabulary'] ?? array() ) as $row ) {
                    $group = sanitize_key( $row['semantic_group'] ?? '' );
                    $slug = sanitize_title( $row['slug'] ?? '' );
                    $label = sanitize_text_field( $row['label'] ?? '' );
                    if ( ! in_array( $group, TCV_Classifier::GROUPS, true ) || ! $slug || ! $label ) {
                        continue;
                    }
                    self::check_database_write( $wpdb->query(
                        $wpdb->prepare(
                            "INSERT INTO %i (semantic_group,slug,label,source,active)
                             VALUES (%s,%s,%s,%s,%d)
                             ON DUPLICATE KEY UPDATE label=VALUES(label),source=VALUES(source),active=VALUES(active),updated_at=CURRENT_TIMESTAMP", $t['vocabulary'],
                            $group,
                            $slug,
                            $label,
                            sanitize_key( $row['source'] ?? 'portable' ),
                            empty( $row['active'] ) ? 0 : 1
                        )
                    ) );
                    $masters_count++;
                }

                foreach ( (array) ( $masters['vocabulary'] ?? array() ) as $row ) {
                    $key = (string) ( $row['parent_key'] ?? '' );
                    if ( ! $key || false === strpos( $key, ':' ) ) {
                        continue;
                    }
                    list( $pg, $ps ) = explode( ':', $key, 2 );
                    $child = self::vocabulary_id( $row['semantic_group'] ?? '', $row['slug'] ?? '' );
                    $parent = self::vocabulary_id( $pg, $ps );
                    if ( $child && $parent ) {
                        self::check_database_write( $wpdb->update( $t['vocabulary'], array( 'parent_id' => $parent ), array( 'id' => $child ) ) );
                    }
                }

                foreach ( (array) ( $masters['type_role_map'] ?? array() ) as $row ) {
                    $type = self::vocabulary_id( 'tipo', $row['type_slug'] ?? '' );
                    $role = self::vocabulary_id( 'rol', $row['role_slug'] ?? '' );
                    if ( $type && $role ) {
                        self::check_database_write( $wpdb->query(
                            $wpdb->prepare(
                                "INSERT INTO %i (type_vocabulary_id,role_vocabulary_id,confidence,source,active)
                                 VALUES (%d,%d,%f,%s,%d)
                                 ON DUPLICATE KEY UPDATE role_vocabulary_id=VALUES(role_vocabulary_id),confidence=VALUES(confidence),source=VALUES(source),active=VALUES(active)", $t['type_role'],
                                $type,
                                $role,
                                max( 0, min( 1, (float) ( $row['confidence'] ?? 1 ) ) ),
                                sanitize_key( $row['source'] ?? 'portable' ),
                                empty( $row['active'] ) ? 0 : 1
                            )
                        ) );
                        $masters_count++;
                    }
                }

                foreach ( (array) ( $masters['attributes'] ?? array() ) as $row ) {
                    $slug = sanitize_title( $row['slug'] ?? '' );
                    $name = sanitize_text_field( $row['nombre'] ?? '' );
                    if ( ! $slug || ! $name ) {
                        continue;
                    }
                    $type = in_array( $row['tipo'] ?? '', array( 'texto','numero','boolean','termino','rango' ), true ) ? $row['tipo'] : 'texto';
                    self::check_database_write( $wpdb->query(
                        $wpdb->prepare(
                            "INSERT INTO %i (slug,nombre,grupo,tipo,unidad_tipo,unidad_base,multiple,filtrable,visible,seo,orden,activo)
                             VALUES (%s,%s,%s,%s,%s,%s,%d,%d,%d,%d,%d,%d)
                             ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),grupo=VALUES(grupo),tipo=VALUES(tipo),unidad_tipo=VALUES(unidad_tipo),unidad_base=VALUES(unidad_base),multiple=VALUES(multiple),filtrable=VALUES(filtrable),visible=VALUES(visible),seo=VALUES(seo),orden=VALUES(orden),activo=VALUES(activo)", $t['attributes'],
                            $slug, $name, sanitize_text_field( $row['grupo'] ?? '' ), $type,
                            sanitize_text_field( $row['unidad_tipo'] ?? '' ), sanitize_text_field( $row['unidad_base'] ?? '' ),
                            empty( $row['multiple'] ) ? 0 : 1, empty( $row['filtrable'] ) ? 0 : 1,
                            empty( $row['visible'] ) ? 0 : 1, empty( $row['seo'] ) ? 0 : 1,
                            intval( $row['orden'] ?? 0 ), empty( $row['activo'] ) ? 0 : 1
                        )
                    ) );
                    $masters_count++;
                }

                foreach ( (array) ( $masters['attribute_terms'] ?? array() ) as $row ) {
                    $aid = self::attribute_id( $row['attribute_slug'] ?? '' );
                    $slug = sanitize_title( $row['slug'] ?? '' );
                    $name = sanitize_text_field( $row['nombre'] ?? '' );
                    if ( ! $aid || ! $slug || ! $name ) {
                        continue;
                    }
                    self::check_database_write( $wpdb->query(
                        $wpdb->prepare(
                            "INSERT INTO %i (atributo_id,slug,nombre,orden,activo)
                             VALUES (%d,%s,%s,%d,%d)
                             ON DUPLICATE KEY UPDATE nombre=VALUES(nombre),orden=VALUES(orden),activo=VALUES(activo)", $t['terms'],
                            $aid, $slug, $name, intval( $row['orden'] ?? 0 ), empty( $row['activo'] ) ? 0 : 1
                        )
                    ) );
                    $masters_count++;
                }

                foreach ( (array) ( $masters['attribute_aliases'] ?? array() ) as $row ) {
                    $aid = self::attribute_id( $row['attribute_slug'] ?? '' );
                    $term = self::attribute_term_id( $aid, $row['term_slug'] ?? '' );
                    $alias = sanitize_text_field( $row['alias'] ?? '' );
                    if ( ! $aid || ! $alias ) {
                        continue;
                    }
                    $exists = $wpdb->get_var(
                        $wpdb->prepare(
                            "SELECT id FROM %i WHERE atributo_id=%d AND COALESCE(termino_id,0)=%d AND alias=%s LIMIT 1", $t['aliases'],
                            $aid, $term, $alias
                        )
                    );
                    if ( ! $exists ) {
                        self::check_database_write( $wpdb->insert( $t['aliases'], array( 'atributo_id'=>$aid, 'termino_id'=>$term ?: null, 'alias'=>$alias ) ) );
                    }
                    $masters_count++;
                }
            }

            foreach ( (array) ( $document['sections']['products'] ?? array() ) as $row ) {
                $product_id = self::resolve_product( (array) ( $row['identity'] ?? array() ) );
                if ( is_wp_error( $product_id ) ) {
                    throw new RuntimeException( $product_id->get_error_message() );
                }

                if ( array_key_exists( 'semantic', $row ) ) {
                    if ( 'mirror' === $mode ) {
                        self::check_database_write( $wpdb->delete( $t['objects'], array( 'object_type'=>'product', 'object_id'=>$product_id ) ) );
                    }
                    foreach ( (array) $row['semantic'] as $semantic ) {
                        $vid = self::vocabulary_id( $semantic['semantic_group'] ?? '', $semantic['slug'] ?? '' );
                        if ( ! $vid ) {
                            continue;
                        }
                        self::check_database_write( $wpdb->query(
                            $wpdb->prepare(
                                "INSERT INTO %i (object_type,object_id,vocabulary_id,source,confidence,status)
                                 VALUES ('product',%d,%d,%s,%f,%d)
                                 ON DUPLICATE KEY UPDATE source=VALUES(source),confidence=VALUES(confidence),status=VALUES(status),updated_at=CURRENT_TIMESTAMP", $t['objects'],
                                $product_id, $vid, sanitize_key( $semantic['source'] ?? 'portable' ),
                                max( 0, min( 1, (float) ( $semantic['confidence'] ?? 1 ) ) ),
                                empty( $semantic['status'] ) ? 0 : 1
                            )
                        ) );
                    }
                }

                if ( array_key_exists( 'attributes', $row ) ) {
                    if ( 'mirror' === $mode ) {
                        self::check_database_write( $wpdb->delete( $t['product_att'], array( 'product_id'=>$product_id ) ) );
                    }
                    $cleared_attributes = array();
                    foreach ( (array) $row['attributes'] as $attribute ) {
                        $aid = self::attribute_id( $attribute['attribute_slug'] ?? '' );
                        if ( ! $aid ) {
                            continue;
                        }
                        $term_id = self::attribute_term_id( $aid, $attribute['term_slug'] ?? '' );
                        if ( 'merge' === $mode && empty( $cleared_attributes[ $aid ] ) ) {
                            self::check_database_write( $wpdb->delete( $t['product_att'], array( 'product_id'=>$product_id, 'atributo_id'=>$aid ) ) );
                            $cleared_attributes[ $aid ] = true;
                        }
                        self::check_database_write( $wpdb->insert(
                            $t['product_att'],
                            array(
                                'product_id'       => $product_id,
                                'atributo_id'      => $aid,
                                'termino_id'       => $term_id ?: null,
                                'valor_texto'      => sanitize_textarea_field( (string) ( $attribute['valor_texto'] ?? '' ) ),
                                'valor_numero'     => is_numeric( $attribute['valor_numero'] ?? null ) ? (float) $attribute['valor_numero'] : null,
                                'valor_numero_max' => is_numeric( $attribute['valor_numero_max'] ?? null ) ? (float) $attribute['valor_numero_max'] : null,
                                'unidad'           => sanitize_text_field( (string) ( $attribute['unidad'] ?? '' ) ),
                                'valor_original'   => sanitize_textarea_field( (string) ( $attribute['valor_original'] ?? '' ) ),
                                'orden'            => intval( $attribute['orden'] ?? 0 ),
                            )
                        ) );
                    }
                }

                if ( array_key_exists( 'product_tags', $row ) ) {
                    $tag_names = array_values( array_filter( array_map(
                        static function ( $tag ) { return sanitize_text_field( (string) ( $tag['name'] ?? '' ) ); },
                        (array) $row['product_tags']
                    ) ) );
                    $set = wp_set_object_terms( $product_id, $tag_names, 'product_tag', 'merge' === $mode );
                    if ( is_wp_error( $set ) ) {
                        throw new RuntimeException( $set->get_error_message() );
                    }
                }
                $objects_count++;
            }

            foreach ( (array) ( $document['sections']['categories'] ?? array() ) as $row ) {
                $term_id = self::resolve_category( (array) ( $row['identity'] ?? array() ) );
                if ( is_wp_error( $term_id ) ) {
                    throw new RuntimeException( $term_id->get_error_message() );
                }
                if ( 'mirror' === $mode ) {
                    self::check_database_write( $wpdb->delete( $t['objects'], array( 'object_type'=>'product_cat', 'object_id'=>$term_id ) ) );
                }
                foreach ( (array) ( $row['semantic'] ?? array() ) as $semantic ) {
                    $vid = self::vocabulary_id( $semantic['semantic_group'] ?? '', $semantic['slug'] ?? '' );
                    if ( ! $vid ) {
                        continue;
                    }
                    self::check_database_write( $wpdb->query(
                        $wpdb->prepare(
                            "INSERT INTO %i (object_type,object_id,vocabulary_id,source,confidence,status)
                             VALUES ('product_cat',%d,%d,%s,%f,%d)
                             ON DUPLICATE KEY UPDATE source=VALUES(source),confidence=VALUES(confidence),status=VALUES(status),updated_at=CURRENT_TIMESTAMP", $t['objects'],
                            $term_id, $vid, sanitize_key( $semantic['source'] ?? 'portable' ),
                            max( 0, min( 1, (float) ( $semantic['confidence'] ?? 1 ) ) ),
                            empty( $semantic['status'] ) ? 0 : 1
                        )
                    ) );
                }
                $objects_count++;
            }


            // Apply WordPress posts and pages only when the section is supplied.
            foreach ( (array) ( $document['sections']['content'] ?? array() ) as $row ) {
                $identity = (array) ( $row['identity'] ?? array() );
                $content_id = self::resolve_content( $identity );
                if ( is_wp_error( $content_id ) ) {
                    throw new RuntimeException( $content_id->get_error_message() );
                }
                if ( ! array_key_exists( 'semantic', $row ) ) {
                    continue;
                }
                $type = sanitize_key( (string) ( $identity['post_type'] ?? '' ) );
                if ( 'mirror' === $mode ) {
                    self::check_database_write( $wpdb->delete( $t['objects'], array( 'object_type' => $type, 'object_id' => $content_id ) ) );
                }
                foreach ( (array) $row['semantic'] as $semantic ) {
                    $vocabulary_id = self::vocabulary_id( $semantic['semantic_group'] ?? '', $semantic['slug'] ?? '' );
                    if ( ! $vocabulary_id ) {
                        throw new RuntimeException( 'No se encontró la etiqueta semántica de la importación.' );
                    }
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transactional upsert in the canonical Vocabulary association table.
                    self::check_database_write( $wpdb->query(
                        $wpdb->prepare(
                            "INSERT INTO %i (object_type,object_id,vocabulary_id,source,confidence,status)
                             VALUES (%s,%d,%d,%s,%f,%d)
                             ON DUPLICATE KEY UPDATE source=VALUES(source),confidence=VALUES(confidence),status=VALUES(status),updated_at=CURRENT_TIMESTAMP",
                            $t['objects'],
                            $type,
                            $content_id,
                            $vocabulary_id,
                            sanitize_key( $semantic['source'] ?? 'portable' ),
                            max( 0, min( 1, (float) ( $semantic['confidence'] ?? 1 ) ) ),
                            empty( $semantic['status'] ) ? 0 : 1
                        )
                    ) );
                }
                $objects_count++;
            }

            self::check_database_write( $wpdb->query( 'COMMIT' ) );
        } catch ( Throwable $e ) {
            // Preserve the original failure before ROLLBACK resets last_error.
            if ( $transaction_started && false === $wpdb->query( 'ROLLBACK' ) ) {
                $rollback_error = $wpdb->last_error ?: __( 'Error', 'taxocommerce-vocabulary-pro' );
                return new WP_Error( 'tcv_portable_rollback', $e->getMessage() . ' / ROLLBACK: ' . $rollback_error );
            }
            return new WP_Error( 'tcv_portable_apply', $e->getMessage() );
        }

        return array( 'masters'=>$masters_count, 'objects'=>$objects_count );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
    private static function redirect( $status, $message ) {
        $report = (array) get_transient( self::preview_key() . '_report' );
        $report['status'] = $status;
        $report['message'] = $message;
        $report['finished_gmt'] = gmdate( 'c' );
        set_transient( self::preview_key() . '_report', $report, self::PREVIEW_TTL );
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'        => 'taxocommerce-vocabulary',
                    'tab'         => 'io',
                    'tcv_status'  => $status,
                    'tcv_message' => rawurlencode( $message ),
                ),
                admin_url( 'admin.php' )
            )
        );
        exit;
    }
}

