<?php
/**
 * Reusable commercial collections, separate from the page body and shell.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Complements {
    private static $rendering = array();
    private static $affiliate_cache = array();
    private static $sequence = 0;

    public static function labels() {
        return array(
            'preferences' => __( 'Preferencias del visitante', 'taxocommerce-templates' ),
            'categories' => __( 'Categorías', 'taxocommerce-templates' ),
            'clusters' => __( 'Clústeres', 'taxocommerce-templates' ),
            'hub_primary' => __( 'Hubs primarios', 'taxocommerce-templates' ),
            'hub_secondary' => __( 'Hubs secundarios', 'taxocommerce-templates' ),
            'related_categories' => __( 'Categorías relacionadas', 'taxocommerce-templates' ),
            'amazon' => 'Amazon',
            'vevor' => 'VEVOR',
        );
    }

    public static function boot() {
        foreach ( TCT_Header_Editor::COMPLEMENT_TYPES as $kind ) {
            $part = 'complement_' . $kind;
            add_action( 'admin_post_tct_' . $part . '_save', array( 'TCT_Header_Editor', 'save' ) );
            add_action( 'admin_post_tct_' . $part . '_publication', array( 'TCT_Header_Publication', 'handle' ) );
            add_action( 'wp_ajax_tct_' . $part . '_audit', array( 'TCT_Header_Publication', 'ajax_audit' ) );
        }
        add_shortcode( 'taxocommerce_complement', array( __CLASS__, 'shortcode' ) );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'wp_ajax_tct_complement_preferences', array( __CLASS__, 'preferences_ajax' ) );
        add_action( 'wp_ajax_nopriv_tct_complement_preferences', array( __CLASS__, 'preferences_ajax' ) );
    }

    public static function selected_part() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
        $kind = isset( $_GET['complement'] ) && is_string( $_GET['complement'] ) ? sanitize_key( wp_unslash( $_GET['complement'] ) ) : '';
        return 'complement_' . ( in_array( $kind, TCT_Header_Editor::COMPLEMENT_TYPES, true ) ? $kind : 'preferences' );
    }

    public static function render() {
        $part = self::selected_part();
        echo '<div class="wrap"><h2>' . esc_html__( 'Complementos reutilizables', 'taxocommerce-templates' ) . '</h2><p>' . esc_html__( 'Edita listados y secciones sin modificar la cabecera, el pie ni el cuerpo de las plantillas existentes.', 'taxocommerce-templates' ) . '</p><nav class="nav-tab-wrapper">';
        foreach ( self::labels() as $kind => $name ) {
            $url = TCT_Request_Admin::admin_url( 'complements', array( 'complement' => $kind ) );
            echo '<a class="nav-tab ' . ( 'complement_' . $kind === $part ? 'nav-tab-active' : '' ) . '" href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>';
        }
        echo '</nav><p><code>' . esc_html( '[taxocommerce_complement type="' . substr( $part, 11 ) . '"]' ) . '</code></p>';
        if ( 'complement_preferences' === $part ) {
            echo '<p class="description">' . esc_html__( 'La memoria de preferencias se guarda únicamente en el navegador. Antes de publicar, informa de esta finalidad en la política de cookies y renueva el consentimiento correspondiente. Sin autorización vigente, no se registra ni se muestra contenido personalizado.', 'taxocommerce-templates' ) . '</p>';
        }
        echo '</div>';
        TCT_Header_Editor::render( $part );
    }

    public static function shortcode( $atts ) {
        $atts = shortcode_atts( array( 'type' => '' ), $atts, 'taxocommerce_complement' );
        $kind = is_string( $atts['type'] ) ? sanitize_key( $atts['type'] ) : '';
        if ( ! in_array( $kind, TCT_Header_Editor::COMPLEMENT_TYPES, true ) || ! TCT_Header_Frontend::is_frontend() || isset( self::$rendering[ $kind ] ) || count( self::$rendering ) >= 2 ) {
            return '';
        }
        $market = TCT_Header_Frontend::current_market();
        $part = 'complement_' . $kind;
        $layouts = TCT_Header_Publication::active( $market, $part );
        if ( ! is_array( $layouts ) ) { return ''; }
        self::$rendering[ $kind ] = true;
        try {
            return TCT_Header_Renderer::render_pair( $layouts, $market, 'div', $part );
        } finally {
            unset( self::$rendering[ $kind ] );
        }
    }

    private static function table() {
        global $wpdb;
        $table = $wpdb->prefix . 'seo_relations';
        return $table === TCT_DB::get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ? $table : '';
    }

    /** Respect the resolved market, without requiring Core. Unclassified content is Spanish only. */
    private static function in_market( $id, $type, $market ) {
        if ( class_exists( 'TaxoCommerce_Core_Country', false ) ) {
            $value = 'product_cat' === $type ? TaxoCommerce_Core_Country::term( $id ) : TaxoCommerce_Core_Country::post( $id );
        } else {
            $value = 'product_cat' === $type ? get_term_meta( $id, '_seo_pais_origen', true ) : get_post_meta( $id, '_seo_pais_origen', true );
        }
        return $market === TCT_Header_Editor::market( is_string( $value ) ? $value : '' );
    }

    private static function type_of( $id ) {
        $type = get_post_type( $id );
        if ( 'page' === $type ) {
            $role = TaxoCommerce_Templates::page_role( $id );
            if ( in_array( $role, array( 'cluster', 'hub_primary', 'hub_secondary', 'landing_page' ), true ) ) { return $role; }
        }
        return in_array( $type, array( 'page', 'post', 'product' ), true ) ? $type : '';
    }

    private static function context() {
        $id = absint( get_queried_object_id() );
        if ( is_tax( 'product_cat' ) ) { return array( 'product_cat', $id ); }
        if ( ! is_singular() || ! $id || is_preview() || 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) { return array( '', 0 ); }
        return array( self::type_of( $id ), $id );
    }

    /** Exact edges from the existing SEO graph, never a guess based on a title. */
    private static function children( $type, $id, $target, $limit = 24 ) {
        global $wpdb;
        $table = self::table();
        if ( ! $table || ! $id || ! $type ) { return array(); }
        return array_map( 'absint', (array) TCT_DB::get_col( $wpdb->prepare(
            'SELECT target_id FROM %i WHERE source_type=%s AND source_id=%d AND target_type=%s GROUP BY target_id ORDER BY MIN(id) ASC LIMIT %d',
            $table, $type, $id, $target, max( 1, min( 96, $limit ) )
        ) ) );
    }

    private static function public_categories( $ids, $market, $limit ) {
        $result = array();
        foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $id ) {
            $term = get_term( $id, 'product_cat' );
            if ( $term instanceof WP_Term && self::in_market( $id, 'product_cat', $market ) ) { $result[] = $id; }
            if ( count( $result ) >= $limit ) { break; }
        }
        return $result;
    }

    /** Collapse only existing, bounded relationships into commercial category IDs. */
    private static function context_categories( $market, $context = null ) {
        if ( ! taxonomy_exists( 'product_cat' ) ) { return array(); }
        list( $type, $id ) = $context ?? self::context();
        if ( ! $type || ! $id ) { return array(); }
        if ( 'product_cat' === $type ) { return self::public_categories( array( $id ), $market, 8 ); }
        if ( ! self::in_market( $id, $type, $market ) ) { return array(); }
        $native = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'ids' ) );
        $ids = is_wp_error( $native ) ? array() : (array) $native;
        $ids = array_merge( $ids, self::children( $type, $id, 'product_cat', 16 ) );
        if ( 'cluster' === $type || 'hub_primary' === $type ) {
            $primary = 'cluster' === $type ? self::children( 'cluster', $id, 'hub_primary', 8 ) : array( $id );
            foreach ( $primary as $hub ) {
                if ( 'publish' !== get_post_status( $hub ) || ! self::in_market( $hub, 'hub_primary', $market ) ) { continue; }
                $ids = array_merge( $ids, self::children( 'hub_primary', $hub, 'product_cat', 8 ) );
                foreach ( self::children( 'hub_primary', $hub, 'hub_secondary', 4 ) as $secondary ) {
                    if ( 'publish' === get_post_status( $secondary ) && self::in_market( $secondary, 'hub_secondary', $market ) ) {
                        $ids = array_merge( $ids, self::children( 'hub_secondary', $secondary, 'product_cat', 8 ) );
                    }
                    if ( count( $ids ) >= 24 ) { break 2; }
                }
            }
        }
        return self::public_categories( $ids, $market, 8 );
    }

    private static function structure_ids( $kind, $block, $market ) {
        global $wpdb;
        $target = in_array( $kind, array( 'categories', 'related_categories' ), true ) ? 'product_cat' : ( 'clusters' === $kind ? 'cluster' : $kind );
        $scope = $block['collection_scope'];
        $limit = $block['collection_limit'];
        $max = min( 96, $limit * 4 );
        if ( 'all' !== $scope ) {
            $context = self::context();
            if ( 'parent' === $scope ) {
                $parent = absint( $block['collection_parent'] );
                $context = array( self::type_of( $parent ), $parent );
            }
            list( $type, $id ) = $context;
            if ( ! $type || ! $id || ! self::in_market( $id, $type, $market ) ) { return array(); }
            if ( 'product_cat' === $target ) {
                if ( 'product_cat' === $type ) {
                    $ids = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $id, 'hide_empty' => true, 'fields' => 'ids', 'number' => $max ) );
                    return is_wp_error( $ids ) ? array() : self::public_categories( $ids, $market, $limit );
                }
                if ( in_array( $type, array( 'cluster', 'hub_primary', 'hub_secondary' ), true ) ) {
                    return self::public_categories( self::children( $type, $id, 'product_cat', $max ), $market, $limit );
                }
                return array_slice( self::context_categories( $market, $context ), 0, $limit );
            }
            return self::children( $type, $id, $target, $max );
        }
        if ( 'product_cat' === $target ) {
            if ( ! taxonomy_exists( 'product_cat' ) ) { return array(); }
            $ids = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'fields' => 'ids', 'number' => $max, 'orderby' => 'count', 'order' => 'DESC' ) );
            return is_wp_error( $ids ) ? array() : self::public_categories( $ids, $market, $limit );
        }
        $table = self::table();
        if ( ! $table ) { return array(); }
        $sources = TCT_DB::get_col( $wpdb->prepare( 'SELECT source_id FROM %i WHERE source_type=%s GROUP BY source_id ORDER BY MIN(id) ASC LIMIT %d', $table, $target, $max ) );
        $targets = TCT_DB::get_col( $wpdb->prepare( 'SELECT target_id FROM %i WHERE target_type=%s GROUP BY target_id ORDER BY MIN(id) ASC LIMIT %d', $table, $target, $max ) );
        return array_values( array_unique( array_map( 'absint', array_merge( (array) $sources, (array) $targets ) ) ) );
    }

    private static function cards( $kind, $ids, $block, $market ) {
        require_once TCT_DIR . 'templates/template-helpers.php';
        $type = in_array( $kind, array( 'categories', 'related_categories' ), true ) ? 'product_cat' : ( 'clusters' === $kind ? 'cluster' : $kind );
        $html = '';
        $count = 0;
        foreach ( $ids as $id ) {
            if ( ! self::in_market( $id, $type, $market ) ) { continue; }
            if ( 'product_cat' === $type ) {
                $term = get_term( $id, 'product_cat' );
                if ( ! $term instanceof WP_Term ) { continue; }
                $url = dht_template_safe_term_link( $term );
                $title = $term->name;
                $image = dht_template_term_image_url( $id, 'medium_large', true );
                $summary = wp_trim_words( wp_strip_all_tags( $term->description ), 20 );
            } else {
                if ( 'page' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) { continue; }
                $url = get_permalink( $id );
                $title = get_the_title( $id );
                $image = dht_template_node_image_url( $type, $id, 'medium_large' );
                $summary = dht_template_post_summary( $id, 20 );
            }
            if ( ! $url || ! $title ) { continue; }
            $html .= self::card( $url, $title, $image, $block['collection_summary'] ? $summary : '' );
            if ( ++$count >= $block['collection_limit'] ) { break; }
        }
        return $html;
    }

    private static function card( $url, $title, $image, $summary = '' ) {
        return '<a class="tct-complement-card" href="' . esc_url( $url ) . '">'
            . ( $image ? '<img src="' . esc_url( $image ) . '" alt="" loading="lazy" decoding="async">' : '<span class="tct-complement-placeholder" aria-hidden="true"></span>' )
            . '<span class="tct-complement-copy"><strong>' . esc_html( $title ) . '</strong>'
            . ( $summary ? '<span>' . esc_html( $summary ) . '</span>' : '' ) . '</span></a>';
    }

    private static function grid( $html, $block, $title ) {
        if ( '' === $html ) { return ''; }
        return '<section class="tct-complement-collection">' . ( $title ? '<h2>' . esc_html( $title ) . '</h2>' : '' )
            . '<div class="tct-complement-grid" style="--tct-card-columns:' . esc_attr( (string) $block['collection_columns'] ) . '">' . $html . '</div></section>';
    }

    /** Existing affiliate data sources and markup; no API call from the admin preview. */
    private static function affiliate( $kind, $block, $market, $title ) {
        if ( ! in_array( $market, array( 'ES', 'US' ), true ) ) { return ''; }
        $ids = self::context_categories( $market );
        if ( ! $ids ) { return ''; }
        $term = get_term( reset( $ids ), 'product_cat' );
        if ( ! $term instanceof WP_Term ) { return ''; }
        $key = $kind . '|' . $market . '|' . $term->term_id . '|' . $block['collection_limit'] . '|' . $title;
        if ( ! isset( self::$affiliate_cache[ $key ] ) ) {
            require_once TCT_DIR . 'templates/template-helpers.php';
            if ( 'amazon' === $kind ) {
                $file = TCT_DIR . 'templates/template-amazon-category' . ( 'US' === $market ? '-us' : '' ) . '.php';
                if ( ! is_readable( $file ) ) { return ''; }
                require_once $file;
                if ( ! function_exists( 'dht_render_amazon_category_block' ) || ! function_exists( 'dht_amazon_partner_tag' ) || '' === dht_amazon_partner_tag() ) { return ''; }
                ob_start();
                dht_render_amazon_category_block( $term, array( 'limit' => $block['collection_limit'], 'title' => $title, 'affiliate_only' => true, 'complement_limit' => $block['collection_limit'] ) );
                self::$affiliate_cache[ $key ] = (string) ob_get_clean();
            } else {
                global $wpdb;
                $table = $wpdb->prefix . 'seo_proveedores_productos';
                if ( $table !== TCT_DB::get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) { return ''; }
                $file = TCT_DIR . 'templates/template-vevor-affiliate' . ( 'US' === $market ? '-us' : '' ) . '.php';
                if ( ! is_readable( $file ) ) { return ''; }
                $dht_vevor_category_term = $term;
                $dht_vevor_category_keywords = '';
                $columns = (array) TCT_DB::get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
                if ( ! in_array( 'pais_origen', $columns, true ) ) { return ''; }
                $dht_vevor_block_market = $market;
                $dht_vevor_block_limit = $block['collection_limit'];
                $dht_vevor_block_title = $title;
                ob_start();
                include $file;
                self::$affiliate_cache[ $key ] = (string) ob_get_clean();
            }
        }
        $html = self::$affiliate_cache[ $key ];
        if ( '' === trim( wp_strip_all_tags( $html ) ) ) { return ''; }
        $html = str_replace( 'dht-vevor-products-title', 'tct-vevor-title-' . ++self::$sequence, $html );
        return '<div class="tct-complement-affiliate" style="--tct-card-columns:' . esc_attr( (string) $block['collection_columns'] ) . '">' . $html . '</div>';
    }

    public static function collection( $part, $block, $market, $device ) {
        $kind = substr( $part, 11 );
        $labels = self::labels();
        if ( ! isset( $labels[ $kind ] ) ) { return ''; }
        $title = '' !== $block['text'] ? $block['text'] : $labels[ $kind ];
        if ( 'preferences' === $kind ) {
            if ( is_admin() ) { return self::preview( $title, $block ); }
            return '<section class="tct-complement-collection" data-tct-preference-list="' . esc_attr( $block['id'] ) . '" data-device="' . esc_attr( $device ) . '" data-limit="' . esc_attr( (string) $block['collection_limit'] ) . '"><h2>' . esc_html( $title ) . '</h2><div class="tct-complement-grid" style="--tct-card-columns:' . esc_attr( (string) $block['collection_columns'] ) . '"></div></section>';
        }
        if ( in_array( $kind, array( 'amazon', 'vevor' ), true ) ) {
            return is_admin() ? self::preview( $title, $block ) : self::affiliate( $kind, $block, $market, $title );
        }
        $ids = self::structure_ids( $kind, $block, $market );
        $html = self::cards( $kind, $ids, $block, $market );
        return '' === $html && is_admin() ? self::preview( $title, $block ) : self::grid( $html, $block, $title );
    }

    /** A clearly labelled sample when the editor has no public request context. */
    private static function preview( $title, $block ) {
        $html = '';
        for ( $i = 1; $i <= min( 6, $block['collection_limit'] ); ++$i ) {
            $html .= '<div class="tct-complement-card"><span class="tct-complement-placeholder"></span><span class="tct-complement-copy"><strong>' . esc_html__( 'Elemento de ejemplo', 'taxocommerce-templates' ) . ' ' . esc_html( (string) $i ) . '</strong></span></div>';
        }
        return self::grid( $html, $block, $title ) . '<p>' . esc_html__( 'Vista previa de estructura; el contenido real depende del contexto y de las fuentes disponibles.', 'taxocommerce-templates' ) . '</p>';
    }

    /** Only the optional, explicitly authorized preference purpose may be used. */
    private static function consent() {
        return function_exists( 'taxocommerce_insights_has_consent' ) ? true === taxocommerce_insights_has_consent( 'preferences' )
            : true === apply_filters( 'taxocommerce_templates_preferences_consent', false );
    }

    private static function preferences_ready( $market ) {
        $layouts = TCT_Header_Publication::active( $market, 'complement_preferences' );
        return is_array( $layouts ) && true === ( $layouts['desktop']['preferences_approved'] ?? false ) && true === ( $layouts['mobile']['preferences_approved'] ?? false );
    }

    public static function enqueue() {
        if ( ! TCT_Header_Frontend::is_frontend() ) { return; }
        $market = TCT_Header_Frontend::current_market();
        $has = false;
        foreach ( TCT_Header_Editor::COMPLEMENT_TYPES as $kind ) {
            if ( is_array( TCT_Header_Publication::active( $market, 'complement_' . $kind ) ) ) { $has = true; break; }
        }
        if ( $has ) { wp_enqueue_style( 'tct-header-public', TCT_URL . 'assets/header-public.css', array(), TCT_VERSION ); }
        if ( ! self::preferences_ready( $market ) ) { return; }
        // Consent is checked again by the non-cacheable endpoint, never taken from cached HTML.
        wp_enqueue_script( 'tct-complement-preferences', TCT_URL . 'assets/complement-preferences.js', array(), TCT_VERSION, true );
        wp_add_inline_script( 'tct-complement-preferences', 'window.TCTComplementPreferences=' . wp_json_encode( array(
            'market' => $market, 'context' => self::context_categories( $market ),
            'endpoint' => admin_url( 'admin-ajax.php' ),
            'insights' => function_exists( 'taxocommerce_insights_has_consent' ),
            'integration' => (bool) has_filter( 'taxocommerce_templates_preferences_consent' ),
        ) ) . ';', 'before' );
    }

    /** Read-only, consent-gated public catalogue lookup; no visitor records are written. */
    public static function preferences_ajax() {
        nocache_headers();
        if ( ! TaxoCommerce_Templates::policies_enabled() || ! self::consent() ) { wp_send_json_success( array( 'allowed' => false, 'cards' => array() ) ); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Anonymous read-only public catalogue lookup. No mutations or personal account data; consent checked above.
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        if ( ! in_array( $market, TCT_Header_Editor::MARKETS, true ) || ! self::preferences_ready( $market ) ) { wp_send_json_success( array( 'allowed' => false, 'cards' => array() ) ); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Bounded list of public category identifiers, never persisted.
        $raw = isset( $_POST['ids'] ) && is_string( $_POST['ids'] ) ? sanitize_text_field( wp_unslash( $_POST['ids'] ) ) : '';
        $ids = strlen( $raw ) <= 128 && preg_match( '/^[0-9,]+$/D', $raw ) ? array_slice( array_map( 'absint', explode( ',', $raw ) ), 0, 8 ) : array();
        $cards = array();
        if ( $ids && taxonomy_exists( 'product_cat' ) ) {
            require_once TCT_DIR . 'templates/template-helpers.php';
            $ids = self::public_categories( $ids, $market, 8 );
            foreach ( dht_template_products_for_category_ids( $ids, 24 ) as $product ) {
                $id = $product->get_id();
                if ( ! self::in_market( $id, 'product', $market ) || '' !== (string) get_post_field( 'post_password', $id ) ) { continue; }
                $url = get_permalink( $id );
                if ( ! $url ) { continue; }
                $cards[] = array( 'title' => $product->get_name(), 'url' => esc_url_raw( $url ), 'image' => esc_url_raw( (string) wp_get_attachment_image_url( $product->get_image_id(), 'woocommerce_thumbnail' ) ) );
            }
        }
        wp_send_json_success( array( 'allowed' => true, 'cards' => $cards ) );
    }
}
