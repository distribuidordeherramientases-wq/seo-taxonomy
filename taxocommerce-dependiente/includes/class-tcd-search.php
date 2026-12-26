<?php
defined( 'ABSPATH' ) || exit;

/**
 * Public Dependiente runtime.
 *
 * Uses semantic rules, Vocabulary, L9 memory and validated customer feedback.
 * Customer feedback never becomes active from a single click/answer.
 */
final class TaxoCommerce_Dependiente_Search {
    public static function boot() {
        add_filter( 'query_vars', static function ( $vars ) {
            if ( ! in_array( 'dep_q', $vars, true ) ) {
                $vars[] = 'dep_q';
            }
            return $vars;
        } );

        add_action( 'rest_api_init', static function () {
            register_rest_route( 'taxocommerce-dependiente/v1', '/search', array(
                'methods'=>'GET',
                'callback'=>array( __CLASS__, 'search' ),
                'permission_callback'=>'__return_true',
                'args'=>array(
                    'q'=>array( 'required'=>true, 'sanitize_callback'=>'sanitize_text_field' ),
                    'session'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_text_field' ),
                    'depth'=>array( 'required'=>false, 'sanitize_callback'=>'absint' ),
                    'hint_group'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_key' ),
                    'hint_slug'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_title' ),
                    'hint_label'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_text_field' ),
                    'other'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_text_field' ),
                ),
            ) );

            register_rest_route( 'taxocommerce-dependiente/v1', '/feedback', array(
                'methods'=>'POST',
                'callback'=>array( __CLASS__, 'feedback' ),
                'permission_callback'=>'__return_true',
                'args'=>array(
                    'q'=>array( 'required'=>true, 'sanitize_callback'=>'sanitize_text_field' ),
                    'session'=>array( 'required'=>true, 'sanitize_callback'=>'sanitize_text_field' ),
                    'event'=>array( 'required'=>true, 'sanitize_callback'=>'sanitize_key' ),
                    'rating'=>array( 'required'=>false, 'sanitize_callback'=>'sanitize_key' ),
                    'product_id'=>array( 'required'=>false, 'sanitize_callback'=>'absint' ),
                    'depth'=>array( 'required'=>false, 'sanitize_callback'=>'absint' ),
                    'confidence'=>array( 'required'=>false, 'sanitize_callback'=>'floatval' ),
                ),
            ) );
        } );

        /*
         * El shortcode canónico del plugin moderno es distinto del legado para
         * permitir comparación A/B con ambos plugins instalados.
         */
        add_action( 'init', array( __CLASS__, 'register_shortcodes' ), 100 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_styles' ) );
        add_filter( 'body_class', array( __CLASS__, 'assistant_page_classes' ) );
        add_filter( 'template_include', array( __CLASS__, 'standalone_template' ), 999 );
    }

    /**
     * Resolve a storefront image without importing supplier media.
     *
     * The optional supplier registry can be absent on independent WooCommerce
     * installations. Only a product-linked, active HTTP(S) image is eligible.
     *
     * @param WC_Product $product WooCommerce product.
     * @return string Image URL or empty string.
     */
    private static function product_image_url( $product ) {
        $attachment_id = absint( $product->get_image_id() );
        $local_url = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'woocommerce_thumbnail' ) : '';
        if ( is_string( $local_url ) && wp_http_validate_url( $local_url ) ) {
            return esc_url_raw( $local_url, array( 'http', 'https' ) );
        }

        global $wpdb;
        static $schema = null;
        if ( null === $schema ) {
            $schema = array();
            $table = $wpdb->prefix . 'seo_supplier_images';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional external inventory schema, checked once per request.
            $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
            if ( $found === $table ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Detect historical and current registry columns safely.
                $columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), 0 );
                $keys = array_values( array_intersect( array( 'product_id', 'object_id' ), $columns ) );
                if ( $keys && ! array_diff( array( 'image_url', 'status' ), $columns ) ) {
                    $schema = array(
                        'table'   => $table,
                        'keys'    => $keys,
                        'primary' => in_array( 'is_primary', $columns, true ),
                        'position'=> in_array( 'position', $columns, true ),
                        'http'    => in_array( 'http_status', $columns, true ),
                    );
                }
            }
        }
        if ( ! $schema ) {
            return '';
        }

        $product_id = absint( $product->get_id() );
        foreach ( $schema['keys'] as $key ) {
            if ( $schema['primary'] && $schema['position'] ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional, bounded supplier image registry read.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i = %d AND status = %s AND image_url <> %s ORDER BY is_primary DESC, position ASC, image_url ASC LIMIT 8', $schema['table'], $key, $product_id, 'active', '' ), ARRAY_A );
            } elseif ( $schema['primary'] ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional, bounded supplier image registry read.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT image_url FROM %i WHERE %i = %d AND status = %s AND image_url <> %s ORDER BY is_primary DESC, image_url ASC LIMIT 8', $schema['table'], $key, $product_id, 'active', '' ), ARRAY_A );
            } elseif ( $schema['position'] ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional, bounded supplier image registry read.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT image_url FROM %i WHERE %i = %d AND status = %s AND image_url <> %s ORDER BY position ASC, image_url ASC LIMIT 8', $schema['table'], $key, $product_id, 'active', '' ), ARRAY_A );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional, bounded supplier image registry read.
                $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT image_url FROM %i WHERE %i = %d AND status = %s AND image_url <> %s ORDER BY image_url ASC LIMIT 8', $schema['table'], $key, $product_id, 'active', '' ), ARRAY_A );
            }
            if ( ! is_array( $rows ) || $wpdb->last_error ) {
                continue;
            }
            foreach ( $rows as $row ) {
                if ( $schema['http'] && in_array( absint( $row['http_status'] ?? 0 ), array( 404, 410 ), true ) && ! empty( $row['last_checked'] ) ) {
                    continue;
                }
                $url = trim( (string) ( $row['image_url'] ?? '' ) );
                if ( wp_http_validate_url( $url ) ) {
                    return esc_url_raw( $url, array( 'http', 'https' ) );
                }
            }
        }
        return '';
    }

    public static function register_shortcodes() {
        add_shortcode( 'taxocommerce_dependiente_moderno', array( __CLASS__, 'shortcode' ) );

        if ( self::modern_alias_enabled() ) {
            add_shortcode( 'taxocommerce_dependiente', array( __CLASS__, 'shortcode' ) );
        }

        // Compatibility with pages migrated from the former public assistant.
        // Never replace a handler that belongs to another active plugin.
        if ( ! shortcode_exists( 'taxocommerce_dependiente_productos' ) ) {
            add_shortcode( 'taxocommerce_dependiente_productos', array( __CLASS__, 'shortcode' ) );
        }
    }

    /**
     * Only style pages that actually use the modern assistant shortcode.
     * This prevents changing unrelated featured images or theme templates.
     *
     * @return bool
     */
    private static function assistant_page() {
        if ( ! is_singular() ) {
            return false;
        }

        $post = get_post( get_queried_object_id() );
        if ( ! $post || ! isset( $post->post_content ) ) {
            return false;
        }

        $content = (string) $post->post_content;
        global $shortcode_tags;

        $compat_handler = isset( $shortcode_tags['taxocommerce_dependiente_productos'] )
            && $shortcode_tags['taxocommerce_dependiente_productos'] === array( __CLASS__, 'shortcode' );

        return has_shortcode( $content, 'taxocommerce_dependiente_moderno' )
            || ( self::modern_alias_enabled() && has_shortcode( $content, 'taxocommerce_dependiente' ) )
            || ( $compat_handler && has_shortcode( $content, 'taxocommerce_dependiente_productos' ) );
    }

    /**
     * Only dedicated shortcode pages use the full-width public page shell.
     * An assistant shortcode embedded within editorial content retains
     * the site's existing theme and template.
     *
     * @return bool
     */
    private static function standalone_page() {
        if ( ! is_singular( 'page' ) || ! self::assistant_page() ) {
            return false;
        }

        $post = get_post( get_queried_object_id() );
        if ( ! $post || 'page' !== (string) ( $post->post_type ?? '' ) ) {
            return false;
        }

        $selected_template = (string) get_page_template_slug( $post->ID );
        if ( '' !== $selected_template && 'default' !== $selected_template ) {
            return false;
        }

        // Gutenberg shortcode block comments must not count as editorial text.
        $clean = preg_replace( '/<!--.*?-->/s', '', (string) $post->post_content );
        $clean = trim( wp_strip_all_tags( strip_shortcodes( (string) $clean ) ) );
        return '' === $clean;
    }

    /**
     * Replace the theme only for a dedicated Dependiente page.
     * WordPress head, body and footer hooks remain in the replacement.
     *
     * @param string $template Current theme or plugin template path.
     * @return string
     */
    public static function standalone_template( $template ) {
        if ( ! self::standalone_page() ) {
            return $template;
        }

        $public_template = TAXOCOMMERCE_DEPENDIENTE_PATH . 'templates/assistant-page.php';
        return is_readable( $public_template ) ? $public_template : $template;
    }

    /**
     * Prevent the theme from repeating the featured image above the assistant.
     *
     * @param array $classes Current body classes.
     * @return array
     */
    public static function assistant_page_classes( $classes ) {
        if ( self::assistant_page() ) {
            $classes[] = 'tcd-assistant-page';
            if ( self::standalone_page() ) {
                $classes[] = 'tcd-assistant-standalone';
            }
        }
        return $classes;
    }

    /** Enqueue the public layout only when the assistant is present. */
    public static function enqueue_frontend_styles() {
        if ( ! self::assistant_page() ) {
            return;
        }
        wp_enqueue_style(
            'taxocommerce-dependiente-public',
            plugins_url( 'assets/assistant-public.css', TAXOCOMMERCE_DEPENDIENTE_FILE ),
            array(),
            TAXOCOMMERCE_DEPENDIENTE_VERSION
        );
    }

    private static function modern_alias_enabled() {
        if ( function_exists( 'wp_get_environment_type' ) && 'staging' === wp_get_environment_type() ) {
            return true;
        }

        $host = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
        $host = is_string( $host ) ? strtolower( $host ) : '';
        if ( 0 === strpos( $host, 'staging.' ) || false !== strpos( $host, '.staging.' ) ) {
            return true;
        }

        return ! defined( 'SEO_DEPENDIENTE_VERSION' );
    }

    public static function search( $request ) {
        $q = trim( sanitize_text_field( (string) $request->get_param( 'q' ) ) );
        if ( ! $q || mb_strlen( $q ) > 180 ) {
            return new WP_Error( 'tcd_invalid_query', 'Introduce una consulta de hasta 180 caracteres.', array( 'status'=>400 ) );
        }

        $session = trim( sanitize_text_field( (string) $request->get_param( 'session' ) ) );
        if ( ! TaxoCommerce_Dependiente_Feedback::session_hash( $session ) ) {
            $session = wp_generate_uuid4();
        }

        $depth = min( 2, absint( $request->get_param( 'depth' ) ) );
        $hint_group = sanitize_key( (string) $request->get_param( 'hint_group' ) );
        $hint_slug = sanitize_title( (string) $request->get_param( 'hint_slug' ) );
        $hint_label = trim( sanitize_text_field( (string) $request->get_param( 'hint_label' ) ) );
        $other = trim( sanitize_text_field( (string) $request->get_param( 'other' ) ) );

        $effective_query = $q;
        $feedback_query = $q;
        $runtime_hints = array();

        if ( $hint_group && $hint_slug && $hint_label ) {
            $runtime_hints[] = array(
                'group'=>$hint_group,
                'slug'=>$hint_slug,
                'label'=>$hint_label,
                'weight'=>280,
                'source'=>'customer_clarification',
            );
            $feedback_query = trim( $q . ' ' . $hint_label );
            TaxoCommerce_Dependiente_Feedback::record_clarification(
                $q,
                $session,
                array( 'group'=>$hint_group, 'slug'=>$hint_slug, 'label'=>$hint_label ),
                $depth,
                100
            );
        } elseif ( $other ) {
            $effective_query = trim( $q . ' ' . $other );
            $feedback_query = $effective_query;
            TaxoCommerce_Dependiente_Feedback::record_other( $q, $session, $other, $depth );
        }

        // Faithful port of the original Interpreter: it cleans and translates
        // human language. Product retrieval stays with Dependiente.
        $linguistic = TaxoCommerce_Dependiente_Original_Interprete::interpret( $effective_query );
        $interpreted_query = trim( (string) ( $linguistic['dependiente_query'] ?? '' ) );
        if ( '' === $interpreted_query ) $interpreted_query = $effective_query;
        $interpretation = TaxoCommerce_Dependiente_Intelligence::interpret( $interpreted_query, '', $runtime_hints );
        $interpretation['technical_requirements'] = TaxoCommerce_Dependiente_Technical::requirements( $effective_query );
        $ranked = TaxoCommerce_Dependiente_Intelligence::search_products( $interpreted_query, 24, '', $runtime_hints, $effective_query );
        $decision = TaxoCommerce_Dependiente_Intelligence::decision( $interpreted_query, $interpretation, $ranked );
        $suggestions = TaxoCommerce_Dependiente_Intelligence::suggestions_from_products( $ranked, 8 );

        $clarification = array();
        if ( ! empty( $decision['needs_choice'] ) && $depth < 2 ) {
            $choice = TaxoCommerce_Dependiente_Feedback::clarification_options( $q, $ranked, $interpretation, 5 );
            if ( ! empty( $choice['options'] ) && count( (array) $choice['options'] ) >= 2 ) {
                $clarification = array(
                    'prompt'=>(string) ( $choice['prompt'] ?? '¿Cuál encaja mejor?' ),
                    'group'=>(string) ( $choice['group'] ?? '' ),
                    'depth'=>$depth + 1,
                    'max_depth'=>2,
                    'options'=>array_values( (array) $choice['options'] ),
                    'allow_other'=>true,
                );
                $decision['message'] = $clarification['prompt'];
            }
        }

        if ( ! empty( $decision['needs_choice'] ) && $depth >= 2 && ! $clarification ) {
            $decision['message'] = 'Con estas dos aclaraciones todavía no tengo evidencia suficiente para recomendar un producto concreto. Puedes elegir una familia sugerida o reformular la necesidad.';
        }

        $results = ! empty( $decision['show_products'] ) ? array_slice( $ranked, 0, 8 ) : array();
        // Keep semantic ranking untouched. Add only storefront details from the
        // canonical WooCommerce product for display in product cards.
        foreach ( $results as &$result ) {
            $product_id = absint( $result['id'] ?? 0 );
            $product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
            if ( ! $product ) {
                continue;
            }
            $result['image'] = self::product_image_url( $product );
            $result['price_html'] = wp_kses_post( $product->get_price_html() );
            $result['excerpt'] = wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 22 );
            $result['stock_status'] = (string) $product->get_stock_status();
            $result['stock_label'] = $product->is_in_stock()
                ? __( 'Disponible', 'taxocommerce-dependiente' )
                : __( 'Sin existencias', 'taxocommerce-dependiente' );
            $result['categories'] = array();
            $terms = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'all' ) );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( array_slice( (array) $terms, 0, 3 ) as $term ) {
                    if ( ! $term instanceof WP_Term ) {
                        continue;
                    }
                    $term_url = get_term_link( $term );
                    if ( is_wp_error( $term_url ) ) {
                        continue;
                    }
                    $result['categories'][] = array(
                        'name' => (string) $term->name,
                        'url' => esc_url_raw( $term_url ),
                    );
                }
            }
        }
        unset( $result );

        // Compare only the products actually recommended by Dependiente.
        // Templates is optional: this uses its canonical WooCommerce metadata
        // and does not change semantic ranking or require another plugin.
        $compare_data = array();
        if ( defined( 'TCT_DIR' ) && class_exists( 'TaxoCommerce_Templates', false ) && TaxoCommerce_Templates::policies_enabled() ) {
            $helper = TCT_DIR . 'templates/template-helpers.php';
            if ( is_readable( $helper ) ) {
                require_once $helper;
            }
            if ( function_exists( 'dht_shared_product_compare_data' ) ) {
                foreach ( $results as $item ) {
                    $candidate = function_exists( 'wc_get_product' ) ? wc_get_product( absint( $item['id'] ?? 0 ) ) : false;
                    if ( $candidate instanceof WC_Product ) {
                        $comparable = dht_shared_product_compare_data( $candidate, 3 );
                        if ( is_array( $comparable ) && ! empty( $comparable['id'] ) ) {
                            $compare_data[] = $comparable;
                        }
                    }
                }
            }
        }

        $filter_data = array();
        if ( function_exists( 'dht_shared_product_facet_data' ) ) {
            foreach ( $results as $item ) {
                $candidate = function_exists( 'wc_get_product' ) ? wc_get_product( absint( $item['id'] ?? 0 ) ) : false;
                if ( $candidate instanceof WC_Product ) {
                    $filter_data[] = dht_shared_product_facet_data( $candidate );
                }
            }
        }

        // Category references are navigation, not a second clarification step
        // when there is already strong enough evidence to show products.
        foreach ( $suggestions as &$suggestion ) {
            $term_id = absint( $suggestion['id'] ?? 0 );
            $term_url = $term_id ? get_term_link( $term_id, 'product_cat' ) : '';
            $suggestion['url'] = ! is_wp_error( $term_url ) && is_string( $term_url )
                ? esc_url_raw( $term_url )
                : '';
        }
        unset( $suggestion );
        $navigation = self::storefront_navigation( $results, $suggestions, $q );
        $affiliate_blocks = self::storefront_affiliate_blocks( $results, $suggestions );
        $linguist_state = TaxoCommerce_Dependiente_Original_Linguista::state();
        $linguist_status = (string) ($linguist_state['status'] ?? 'stopped');
        $interpreter = array('status'=> 'completed' === $linguist_status
            ? 'ready' : ('error' === $linguist_status ? 'degraded' : 'building'));
        $state = TaxoCommerce_Dependiente_Academy::state();

        TaxoCommerce_Dependiente_Feedback::record_search( $q, $session, $depth, $decision, $results, $clarification );

        return rest_ensure_response( array(
            'session'=>$session,
            'query'=>$q,
            'effective_query'=>$interpreted_query,
            'linguistic_interpreter'=>array(
                'version'=>(string)($linguistic['version']??''),
                'search_query'=>(string)($linguistic['search_query']??''),
                'transformations'=>(array)($linguistic['transformations']??array()),
                'structured'=>(array)($linguistic['structured']??array()),
            ),
            'feedback_query'=>$feedback_query,
            'answer'=>(string) ( $decision['message'] ?? '' ),
            'results'=>$results,
            'compare_data'=>count( $compare_data ) >= 2 ? $compare_data : array(),
            'filter_data'=>$filter_data,
            'suggestions'=>$suggestions,
            'navigation'=>$navigation,
            'affiliate_blocks'=>$affiliate_blocks,
            'clarification'=>$clarification,
            'decision'=>$decision,
            'interpretation'=>array(
                'normalized'=>(string) ( $interpretation['normalized'] ?? '' ),
                'concepts'=>array_values( (array) ( $interpretation['groups'] ?? array() ) ),
                'actions'=>array_values( (array) ( $interpretation['actions'] ?? array() ) ),
                'semantic_hits'=>count( (array) ( $interpretation['semantic_hits'] ?? array() ) ),
            ),
            'knowledge_ready'=>'completed' === (string) ( $state['status'] ?? '' ),
            'interpreter_status'=>(string) ( $interpreter['status'] ?? 'building' ),
        ) );
    }

    /**
     * Read-only navigation for a confirmed product recommendation.
     *
     * Uses native WordPress taxonomy relations and published editorial content.
     * Other plugins can contribute factual hub, FAQ or supplier links via the
     * `taxocommerce_dependiente_related_sections` filter. No custom-table or
     * customer-specific dependency is required.
     *
     * @param array  $results     Confirmed product results.
     * @param array  $suggestions Ranked WooCommerce categories.
     * @param string $query       Customer's request.
     * @return array
     */
    /**
     * Render existing optional Templates affiliate assets for a confirmed
     * category, without copying supplier queries or affiliate configuration.
     * Empty blocks remain hidden on sites without Templates or inventory.
     *
     * @param array $results Confirmed WooCommerce matches.
     * @param array $suggestions Confirmed category suggestions.
     * @return array{vevor:string,amazon:string} Existing Templates markup.
     */
    private static function storefront_affiliate_blocks( $results, $suggestions ) {
        $blocks = array( 'vevor' => '', 'amazon' => '' );
        if (
            ! $results
            || ! defined( 'TCT_DIR' )
            || ! class_exists( 'TaxoCommerce_Templates', false )
            || ! TaxoCommerce_Templates::policies_enabled()
        ) {
            return $blocks;
        }

        $category = false;
        foreach ( (array) $suggestions as $suggestion ) {
            $term_id = absint( $suggestion['id'] ?? 0 );
            $term = $term_id ? get_term( $term_id, 'product_cat' ) : false;
            if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy ) {
                continue;
            }
            $url = get_term_link( $term );
            if ( ! is_wp_error( $url ) && $url ) {
                $category = $term;
                break;
            }
        }
        if ( ! $category ) {
            return $blocks;
        }

        $vevor_template = TCT_DIR . 'templates/template-vevor-affiliate.php';
        if ( class_exists( 'TCT_DB', false ) && is_readable( $vevor_template ) ) {
            // Render the pre-existing general VEVOR showcase. It must not
            // claim that unrelated supplier products belong to this category.
            ob_start();
            include $vevor_template;
            $blocks['vevor'] = str_replace(
                '<h2 id="dht-vevor-products-title">Productos destacados en VEVOR</h2>',
                '<h2 id="dht-vevor-products-title">' . esc_html__( 'Otros productos de VEVOR', 'taxocommerce-dependiente' ) . '</h2>',
                (string) ob_get_clean()
            );
        }

        $amazon_template = TCT_DIR . 'templates/template-amazon-category.php';
        if ( is_readable( $amazon_template ) ) {
            require_once $amazon_template;
            if ( function_exists( 'dht_render_amazon_category_block' ) ) {
                // Use the same category renderer as Templates. Its own affiliate
                // link builder enforces the Partner Tag; do not suppress the
                // entire block with a second, potentially stale configuration check.
                ob_start();
                dht_render_amazon_category_block(
                    $category,
                    array(
                        'limit'          => 8,
                        'title'          => __( 'Más opciones relacionadas en Amazon', 'taxocommerce-dependiente' ),
                        'mode'           => 'dynamic',
                        'affiliate_only' => true,
                    )
                );
                $blocks['amazon'] = (string) ob_get_clean();
            }
        }
        return $blocks;
    }

    /**
     * Featured category thumbnail defined by WooCommerce.
     *
     * @param WP_Term $term Product category.
     * @return string Valid image URL or empty string.
     */
    private static function storefront_category_image( $term ) {
        $attachment_id = absint( get_term_meta( $term->term_id, 'thumbnail_id', true ) );
        $url = $attachment_id ? wp_get_attachment_image_url( $attachment_id, 'woocommerce_thumbnail' ) : '';
        return is_string( $url ) ? esc_url_raw( $url, array( 'http', 'https' ) ) : '';
    }

    private static function storefront_navigation( $results, $suggestions, $query ) {
        $navigation = array( 'category' => array(), 'links' => array(), 'sections' => array() );
        if ( ! $results ) {
            return $navigation;
        }

        $category = false;
        foreach ( (array) $suggestions as $suggestion ) {
            $id = absint( $suggestion['id'] ?? 0 );
            $term = $id ? get_term( $id, 'product_cat' ) : false;
            if ( ! $term instanceof WP_Term ) {
                continue;
            }
            $url = get_term_link( $term );
            if ( is_wp_error( $url ) || ! $url ) {
                continue;
            }
            $category = $term;
            $navigation['category'] = array(
                'name'        => (string) $term->name,
                'url'         => esc_url_raw( $url ),
                'description' => wp_trim_words( wp_strip_all_tags( (string) $term->description ), 65 ),
                'image'       => self::storefront_category_image( $term ),
            );
            break;
        }
        if ( ! $category ) {
            return $navigation;
        }

        $seen = array( absint( $category->term_id ) => true );
        $add_category = static function ( $term ) use ( &$navigation, &$seen ) {
            if ( ! $term instanceof WP_Term || isset( $seen[ $term->term_id ] ) ) {
                return;
            }
            $url = get_term_link( $term );
            if ( is_wp_error( $url ) || ! $url ) {
                return;
            }
            $seen[ $term->term_id ] = true;
            $navigation['links'][] = array(
                'name'  => (string) $term->name,
                'url'   => esc_url_raw( $url ),
                'image' => self::storefront_category_image( $term ),
            );
        };

        // Actual WordPress ancestors and children, not guesses about SEO hubs.
        $ancestors = array_reverse( (array) get_ancestors( $category->term_id, 'product_cat', 'taxonomy' ) );
        foreach ( array_slice( $ancestors, 0, 4 ) as $term_id ) {
            $add_category( get_term( absint( $term_id ), 'product_cat' ) );
        }
        $children = get_terms( array(
            'taxonomy'   => 'product_cat',
            'parent'     => absint( $category->term_id ),
            'hide_empty' => true,
            'number'     => 6,
        ) );
        if ( ! is_wp_error( $children ) ) {
            foreach ( (array) $children as $term ) {
                $add_category( $term );
            }
        }
        foreach ( array_slice( (array) $suggestions, 0, 8 ) as $suggestion ) {
            $id = absint( $suggestion['id'] ?? 0 );
            if ( $id ) {
                $add_category( get_term( $id, 'product_cat' ) );
            }
        }
        $navigation['links'] = array_slice( $navigation['links'], 0, 12 );

        // Editorial items require an actual title match to this category;
        // never imply an SEO cluster/hub relationship merely from a keyword.
        $related_posts = get_posts( array(
            'post_type'           => array( 'post', 'page' ),
            'post_status'         => 'publish',
            's'                   => (string) $category->name,
            'posts_per_page'      => 8,
            'no_found_rows'       => true,
            'suppress_filters'    => false,
        ) );
        $editorial = array();
        foreach ( (array) $related_posts as $post ) {
            if ( ! $post instanceof WP_Post ) {
                continue;
            }
            $title = (string) get_the_title( $post->ID );
            if ( '' === $title || false === mb_stripos( $title, (string) $category->name ) ) {
                continue;
            }
            $url = get_permalink( $post->ID );
            if ( ! $url ) {
                continue;
            }
            $image_id = absint( get_post_thumbnail_id( $post->ID ) );
            $image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';
            $editorial[] = array(
                'name'  => $title,
                'url'   => esc_url_raw( $url ),
                'image' => is_string( $image_url ) ? esc_url_raw( $image_url, array( 'http', 'https' ) ) : '',
            );
            if ( count( $editorial ) >= 5 ) {
                break;
            }
        }
        if ( $editorial ) {
            $navigation['sections'][] = array(
                'title' => __( 'Artículos y páginas relacionados', 'taxocommerce-dependiente' ),
                'items' => $editorial,
            );
        }

        /**
         * Additional real relationships (cluster, hubs, FAQs, provider products).
         *
         * Each section: title, optional description, items containing name and
         * a valid URL (optionally image). No providers or external URLs are
         * fabricated here; installed integrations may supply their own.
         */
        $extra = apply_filters(
            'taxocommerce_dependiente_related_sections',
            array(),
            $category,
            $results,
            $query
        );
        foreach ( array_slice( is_array( $extra ) ? $extra : array(), 0, 8 ) as $section ) {
            if ( ! is_array( $section ) ) {
                continue;
            }
            $title = sanitize_text_field( (string) ( $section['title'] ?? '' ) );
            if ( '' === $title ) {
                continue;
            }
            $items = array();
            foreach ( array_slice( (array) ( $section['items'] ?? array() ), 0, 6 ) as $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                $name = sanitize_text_field( (string) ( $item['name'] ?? '' ) );
                $url = esc_url_raw( (string) ( $item['url'] ?? '' ), array( 'http', 'https' ) );
                if ( '' === $name || '' === $url ) {
                    continue;
                }
                $items[] = array(
                    'name'  => $name,
                    'url'   => $url,
                    'image' => esc_url_raw( (string) ( $item['image'] ?? '' ), array( 'http', 'https' ) ),
                );
            }
            if ( $items ) {
                $navigation['sections'][] = array(
                    'title'       => $title,
                    'description' => sanitize_text_field( (string) ( $section['description'] ?? '' ) ),
                    'items'       => $items,
                );
            }
        }
        return $navigation;
    }

    public static function feedback( $request ) {
        $event = sanitize_key( (string) $request->get_param( 'event' ) );
        if ( 'rating' === $event ) {
            $result = TaxoCommerce_Dependiente_Feedback::record_rating(
                (string) $request->get_param( 'q' ),
                (string) $request->get_param( 'session' ),
                (string) $request->get_param( 'rating' ),
                min( 2, absint( $request->get_param( 'depth' ) ) ),
                (float) $request->get_param( 'confidence' )
            );
        } elseif ( 'click' === $event ) {
            $result = TaxoCommerce_Dependiente_Feedback::record_click(
                (string) $request->get_param( 'q' ),
                (string) $request->get_param( 'session' ),
                absint( $request->get_param( 'product_id' ) ),
                min( 2, absint( $request->get_param( 'depth' ) ) ),
                (float) $request->get_param( 'confidence' )
            );
        } else {
            return new WP_Error( 'tcd_feedback_event', 'Evento de feedback no soportado.', array( 'status'=>400 ) );
        }

        if ( is_wp_error( $result ) ) return $result;

        return rest_ensure_response( array(
            'ok'=>true,
            'stored'=>! empty( $result['stored'] ),
            'duplicate'=>! empty( $result['duplicate'] ),
            'aggregate'=>(array) ( $result['aggregate'] ?? array() ),
        ) );
    }

    public static function shortcode() {
        // Load shared compare assets at page render, before REST results arrive.
        // Existing and independently installed Templates keeps full ownership.
        $compare_assets = false;
        if ( defined( 'TCT_DIR' ) && class_exists( 'TaxoCommerce_Templates', false ) && TaxoCommerce_Templates::policies_enabled() ) {
            $helper = TCT_DIR . 'templates/template-helpers.php';
            if ( is_readable( $helper ) ) {
                require_once $helper;
            }
            $compare_assets = function_exists( 'dht_shared_render_category_compare_assets' );
        }
        $id = wp_unique_id( 'tcd-search-' );
        $input_id = $id . '-input';
        $initial_query = get_query_var( 'dep_q', '' );
        $initial_query = is_string( $initial_query ) ? sanitize_text_field( $initial_query ) : '';
        $endpoint = rest_url( 'taxocommerce-dependiente/v1/search' );
        $feedback_endpoint = rest_url( 'taxocommerce-dependiente/v1/feedback' );
        // Reuse the host page's featured image. No shop-specific media URL.
        $page_id = is_singular() ? get_queried_object_id() : 0;
        $portrait = $page_id && has_post_thumbnail( $page_id )
            ? get_the_post_thumbnail( $page_id, 'medium', array( 'class' => 'tcd-assistant-avatar', 'loading' => 'lazy' ) )
            : '';
        ob_start();
        if ( $compare_assets ) {
            dht_shared_render_category_compare_assets();
            if ( function_exists( 'dht_shared_enqueue_product_facets' ) ) {
                dht_shared_enqueue_product_facets();
            }
        }
        ?>
        <div class="tcd-assistant-layout<?php echo $portrait ? ' tcd-assistant-layout--with-image' : ''; ?>">
            <div class="tcd-assistant-intro">
                <?php if ( $portrait ) : ?>
                    <figure class="tcd-assistant-portrait">
                        <?php echo wp_kses_post( $portrait ); ?>
                    </figure>
                <?php endif; ?>
                <form class="tcd-assistant-form" action="<?php echo esc_url( $endpoint ); ?>" method="get">
                    <label for="<?php echo esc_attr( $input_id ); ?>"><strong>¿Qué herramienta o información necesitas?</strong></label>
                    <div class="tcd-assistant-form-fields">
                        <input id="<?php echo esc_attr( $input_id ); ?>" name="q" value="<?php echo esc_attr( $initial_query ); ?>" required maxlength="180" type="search">
                        <button type="submit">Preguntar a Dependiente</button>
                    </div>
                </form>
            </div>
            <aside class="tcd-assistant-side" aria-label="Recorrido de la búsqueda">
                <section class="tcd-assistant-querylog">
                    <h2>Recorrido de la búsqueda</h2>
                    <div class="tcd-assistant-querylog-content" aria-live="polite">
                        <p class="tcd-assistant-querylog-empty">Aquí verás cómo se interpreta tu consulta.</p>
                    </div>
                </section>
            </aside>
            <div id="<?php echo esc_attr( $id ); ?>" class="tcd-assistant" data-search="<?php echo esc_url( $endpoint ); ?>" data-feedback="<?php echo esc_url( $feedback_endpoint ); ?>">
                <div class="tcd-assistant-workspace">
                    <section class="tcd-assistant-response" aria-label="Respuesta del Dependiente" hidden>
                        <h2>Respuesta de Dependiente</h2>
                        <div class="tcd-assistant-status" aria-live="polite"></div>
                        <div class="tcd-assistant-clarification"></div>
                    </section>
                    <section class="tcd-assistant-products" aria-label="Resultados de la búsqueda" hidden>
                        <h2 class="tcd-assistant-results-heading">Productos que mejor encajan</h2>
                        <div class="dht-product-facet-layout tcd-product-facet-layout" data-dht-facets data-dht-facet-data-id="<?php echo esc_attr( $id . '-facets' ); ?>">
                            <aside class="dht-product-facet-sidebar" data-dht-facet-sidebar aria-label="Filtros de resultados"></aside>
                            <div class="dht-product-facet-products">
                                <div class="tcd-assistant-results"></div>
                            </div>
                            <script type="application/json" id="<?php echo esc_attr( $id . '-facets' ); ?>">[]</script>
                        </div>
                        <div class="tcd-assistant-feedback" aria-live="polite" hidden></div>
                    </section>
                </div>
            </div>
            <div class="tcd-assistant-discovery" hidden>
                <section class="tcd-discovery-category" aria-label="Información de la categoría" hidden></section>
                <nav class="tcd-discovery-links" aria-label="Enlaces relacionados" hidden></nav>
                <div class="tcd-discovery-sections" hidden></div>
                <div class="tcd-discovery-affiliates" hidden></div>
            </div>
        </div>
        <script>
        (function(){
            var root=document.getElementById(<?php echo wp_json_encode( $id ); ?>);
            if(!root)return;
            var layout=root.closest('.tcd-assistant-layout');
            var form=layout?layout.querySelector('.tcd-assistant-form'):null;
            if(!form)return;
            var input=form.querySelector('input[name="q"]');
            var status=root.querySelector('.tcd-assistant-status');
            var clarification=root.querySelector('.tcd-assistant-clarification');
            var results=root.querySelector('.tcd-assistant-results');
            var facetRoot=root.querySelector('[data-dht-facets]');
            var facetSidebar=root.querySelector('[data-dht-facet-sidebar]');
            var facetDataNode=document.getElementById(<?php echo wp_json_encode( $id . '-facets' ); ?>);
            var responsePanel=root.querySelector('.tcd-assistant-response');
            var productsPanel=root.querySelector('.tcd-assistant-products');
            var feedback=root.querySelector('.tcd-assistant-feedback');
            var queryLog=layout?layout.querySelector('.tcd-assistant-querylog-content'):null;
            var discovery=layout?layout.querySelector('.tcd-assistant-discovery'):null;
            var categoryPanel=layout?layout.querySelector('.tcd-discovery-category'):null;
            var linksPanel=layout?layout.querySelector('.tcd-discovery-links'):null;
            var sectionsPanel=layout?layout.querySelector('.tcd-discovery-sections'):null;
            var affiliatePanel=layout?layout.querySelector('.tcd-discovery-affiliates'):null;
            var searchEndpoint=root.getAttribute('data-search');
            var feedbackEndpoint=root.getAttribute('data-feedback');
            var storageKey='tcd_feedback_session';
            var session='';
            try{session=sessionStorage.getItem(storageKey)||'';}catch(e){}
            if(!session){
                session=(window.crypto&&crypto.randomUUID)?crypto.randomUUID():('tcd-'+Date.now()+'-'+Math.random().toString(36).slice(2));
                try{sessionStorage.setItem(storageKey,session);}catch(e){}
            }
            var currentQuery='';
            var currentFeedbackQuery='';
            var currentDepth=0;
            var lastConfidence=0;

            function esc(value){
                var div=document.createElement('div');
                div.textContent=value==null?'':String(value);
                return div.innerHTML;
            }

            function clear(){
                clarification.innerHTML='';
                results.innerHTML='';
                if(facetRoot)facetRoot.removeAttribute('data-dht-facets-ready');
                if(facetSidebar)facetSidebar.innerHTML='';
                if(facetDataNode)facetDataNode.textContent='[]';
                feedback.innerHTML='';
                feedback.hidden=true;
                productsPanel.hidden=true;
                if(discovery)discovery.hidden=true;
                if(categoryPanel){categoryPanel.hidden=true;categoryPanel.innerHTML='';}
                if(linksPanel){linksPanel.hidden=true;linksPanel.innerHTML='';}
                if(sectionsPanel){sectionsPanel.hidden=true;sectionsPanel.innerHTML='';}
                if(affiliatePanel){affiliatePanel.hidden=true;affiliatePanel.innerHTML='';}
            }

            function renderLog(data){
                if(!queryLog)return;
                var linguistic=data.linguistic_interpreter||{};
                var interpretation=data.interpretation||{};
                var decision=data.decision||{};
                var entries=[
                    ['Consulta recibida',data.query||currentQuery],
                    ['Texto interpretado',linguistic.search_query||''],
                    ['Dependiente recibe',data.effective_query||''],
                    ['Consulta normalizada',interpretation.normalized||'']
                ];
                if(Array.isArray(interpretation.concepts)&&interpretation.concepts.length){
                    entries.push(['Conceptos detectados',interpretation.concepts.map(function(v){
                        return typeof v==='string'?v:(v&&typeof v==='object'?(v.label||v.slug||v.name||''):'');
                    }).filter(Boolean).join(', ')]);
                }
                if(Array.isArray(interpretation.actions)&&interpretation.actions.length){
                    entries.push(['Acciones detectadas',interpretation.actions.map(function(v){
                        return typeof v==='string'?v:(v&&typeof v==='object'?(v.label||v.slug||v.name||''):'');
                    }).filter(Boolean).join(', ')]);
                }
                if(decision.confidence!==undefined&&decision.confidence!==null){
                    entries.push(['Confianza informada',String(decision.confidence)]);
                }
                entries.push(['Estado',data.clarification&&data.clarification.options&&data.clarification.options.length
                    ? 'Pendiente de aclaración'
                    : (data.results&&data.results.length?'Resultados seleccionados':'Respuesta sin productos')]);
                queryLog.innerHTML='<dl>'+entries.filter(function(pair){return String(pair[1]||'').trim()!=='';})
                    .map(function(pair){return '<dt>'+esc(pair[0])+'</dt><dd>'+esc(pair[1])+'</dd>';}).join('')+'</dl>';
            }

            function renderFeedback(){
                feedback.hidden=false;
                feedback.innerHTML='<p><strong>¿Te ha servido esta respuesta?</strong></p>'
                    +'<button type="button" class="tcd-feedback-choice" data-rating="yes">Sí</button>'
                    +'<button type="button" class="tcd-feedback-choice" data-rating="no">No</button>';
                feedback.querySelectorAll('.tcd-feedback-choice').forEach(function(button){
                    button.addEventListener('click',function(){
                        var rating=button.getAttribute('data-rating');
                        feedback.querySelectorAll('button').forEach(function(b){b.disabled=true;});
                        fetch(feedbackEndpoint,{
                            method:'POST',
                            credentials:'same-origin',
                            headers:{'Content-Type':'application/json'},
                            body:JSON.stringify({
                                q:currentQuery,
                                session:session,
                                event:'rating',
                                rating:rating,
                                depth:currentDepth,
                                confidence:lastConfidence
                            })
                        }).then(function(r){
                            return r.json().then(function(j){if(!r.ok)throw j;return j;});
                        }).then(function(){
                            feedback.innerHTML='<p>Gracias. Hemos registrado tu valoración.</p>';
                        }).catch(function(){
                            feedback.innerHTML='<p>No se pudo guardar la valoración. Puedes intentarlo de nuevo con otra consulta.</p>';
                        });
                    });
                });
            }

            function request(query,depth,hint,other){
                currentQuery=query;
                currentDepth=depth||0;
                clear();
                responsePanel.hidden=false;
                status.textContent='Buscando…';
                if(queryLog){
                    queryLog.innerHTML='<dl><dt>Consulta recibida</dt><dd>'+esc(query)+'</dd>'
                        +'<dt>Estado</dt><dd>Interpretando la consulta…</dd></dl>';
                }
                var url=new URL(searchEndpoint,window.location.origin);
                url.searchParams.set('q',query);
                url.searchParams.set('session',session);
                url.searchParams.set('depth',String(currentDepth));
                if(hint){
                    url.searchParams.set('hint_group',hint.group||'');
                    url.searchParams.set('hint_slug',hint.slug||'');
                    url.searchParams.set('hint_label',hint.label||'');
                }
                if(other)url.searchParams.set('other',other);
                fetch(url.toString(),{credentials:'same-origin'})
                    .then(function(r){return r.json().then(function(j){if(!r.ok)throw j;return j;});})
                    .then(render)
                    .catch(function(err){
                        status.textContent=(err&&err.message)?err.message:'No se pudo consultar Dependiente.';
                    });
            }

            function render(data){
                if(data.session&&data.session!==session){
                    session=data.session;
                    try{sessionStorage.setItem(storageKey,session);}catch(e){}
                }
                lastConfidence=data.decision&&data.decision.confidence?Number(data.decision.confidence):0;
                currentFeedbackQuery=data.feedback_query||currentQuery;
                var matched=Array.isArray(data.results)&&data.results.length>0;
                responsePanel.hidden=matched;
                status.innerHTML='<strong>'+esc(data.answer||'')+'</strong>';
                renderLog(data);
                if(matched){
                    renderFeedback();
                }

                var c=data.clarification||{};
                if(c.options&&c.options.length){
                    var html='<div class="tcd-choice-heading"><strong>'+esc(c.prompt||'¿Cuál encaja mejor?')+'</strong></div><div class="tcd-choice-grid">';
                    c.options.forEach(function(option,index){
                        html+='<button type="button" class="tcd-choice-card tcd-clarify" data-index="'+index+'">'+esc(option.label||option.name||'Opción')+'</button>';
                    });
                    if(c.allow_other)html+='<button type="button" class="tcd-choice-card tcd-other">Otra opción</button>';
                    html+='</div><div class="tcd-other-box" style="display:none;margin-top:8px"></div>';
                    clarification.innerHTML=html;

                    clarification.querySelectorAll('.tcd-clarify').forEach(function(button){
                        button.addEventListener('click',function(){
                            var option=c.options[Number(button.getAttribute('data-index'))]||{};
                            request(currentQuery,Number(c.depth||1),{
                                group:option.group||c.group||'',
                                slug:option.slug||'',
                                label:option.label||option.name||''
                            },'');
                        });
                    });

                    var otherButton=clarification.querySelector('.tcd-other');
                    if(otherButton){
                        otherButton.addEventListener('click',function(){
                            var box=clarification.querySelector('.tcd-other-box');
                            box.style.display='block';
                            box.innerHTML='<input type="text" maxlength="120" placeholder="Descríbelo brevemente"> <button type="button" class="button button-primary">Continuar</button>';
                            var text=box.querySelector('input');
                            box.querySelector('button').addEventListener('click',function(){
                                var value=(text.value||'').trim();
                                if(value)request(currentQuery,Number(c.depth||1),null,value);
                            });
                            text.focus();
                        });
                    }
                }

                var rows=data.results||[];
                productsPanel.hidden=!rows.length;
                if(rows.length){
                    var compareItems=Array.isArray(data.compare_data)?data.compare_data:[];
                    var compareIds={};
                    compareItems.forEach(function(item){compareIds[String(item.id||'')]=true;});
                    var canCompare=compareItems.length>=2&&typeof window.dhtInitCategoryCompare==='function';
                    var compareDataId=<?php echo wp_json_encode( $id . '-compare-data' ); ?>;
                    var compareScope=canCompare?'<div class="dht-category-compare-scope tcd-assistant-compare-scope" data-dht-category-compare data-dht-compare-max="4" data-dht-compare-data-id="'+compareDataId+'">':'';
                    results.innerHTML=compareScope+'<div class="tcd-store-grid">'+rows.map(function(item){
                        var productId=Number(item.id||0);
                        var url=esc(item.url||'#');
                        var title=esc(item.title||'Producto');
                        var picture=item.image
                            ? '<img src="'+esc(item.image)+'" alt="'+title+'" loading="lazy" decoding="async">'
                            : '<span class="tcd-store-placeholder">Producto</span>';
                        var cats=(item.categories||[]).map(function(cat){
                            return '<a href="'+esc(cat.url||'#')+'">'+esc(cat.name||'')+'</a>';
                        }).join(' · ');
                        return '<article class="tcd-store-card" data-dht-facet-product="'+productId+'">'
                            +'<a class="tcd-store-image tcd-product-link" data-product="'+productId+'" href="'+url+'">'+picture+'</a>'
                            +'<div class="tcd-store-body">'
                            +(cats?'<div class="tcd-store-category">'+cats+'</div>':'')
                            +'<h3><a class="tcd-product-link" data-product="'+productId+'" href="'+url+'">'+title+'</a></h3>'
                            +(item.excerpt?'<p class="tcd-store-excerpt">'+esc(item.excerpt)+'</p>':'')
                            +'<div class="tcd-store-footer">'
                            +'<span class="tcd-store-price">'+(item.price_html||'')+'</span>'
                            +'<span class="tcd-store-stock">'+esc(item.stock_label||'')+'</span>'
                            +'</div>'
                            +'<a class="tcd-store-cta tcd-product-link" data-product="'+productId+'" href="'+url+'">Ver producto</a>'
                            +(canCompare&&compareIds[String(productId)]?'<button type="button" class="dht-category-compare-toggle tcd-compare-toggle" data-dht-compare-product="'+productId+'" aria-pressed="false">Comparar</button>':'')
                            +'</div></article>';
                    }).join('')+'</div>'
                        +(canCompare?'<div class="dht-category-live-compare" data-dht-compare-toolbar hidden>'
                            +'<div class="dht-category-live-compare-toolbar">'
                            +'<span class="dht-category-live-compare-count" data-dht-compare-count>0 productos seleccionados</span>'
                            +'<button type="button" data-dht-compare-show disabled>Comparar seleccionados</button>'
                            +'<button type="button" data-dht-compare-clear>Limpiar</button>'
                            +'<p class="dht-category-live-compare-note">Selecciona entre 2 y 4 productos para ver sus diferencias.</p>'
                            +'</div><div class="dht-category-live-compare-result" data-dht-compare-result hidden></div></div>'
                            +'<script type="application/json" id="'+compareDataId+'"></'+'script></div>':'');
                    if(canCompare){
                        var compareDataNode=results.querySelector('[id="'+compareDataId+'"]');
                        if(compareDataNode)compareDataNode.textContent=JSON.stringify(compareItems);
                        window.dhtInitCategoryCompare();
                    }
                    if(facetDataNode&&facetRoot&&typeof window.dhtInitProductFacets==='function'){
                        facetRoot.removeAttribute('data-dht-facets-ready');
                        if(facetSidebar)facetSidebar.innerHTML='';
                        facetDataNode.textContent=JSON.stringify(Array.isArray(data.filter_data)?data.filter_data:[]);
                        window.dhtInitProductFacets();
                    }
                    results.querySelectorAll('.tcd-product-link').forEach(function(link){
                        link.addEventListener('click',function(){
                            var payload={
                                q:currentQuery,
                                session:session,
                                event:'click',
                                product_id:Number(link.getAttribute('data-product')||0),
                                depth:currentDepth,
                                confidence:lastConfidence
                            };
                            try{
                                fetch(feedbackEndpoint,{
                                    method:'POST',
                                    credentials:'same-origin',
                                    keepalive:true,
                                    headers:{'Content-Type':'application/json'},
                                    body:JSON.stringify(payload)
                                });
                            }catch(e){}
                        });
                    });
                } else {
                    results.innerHTML='';

                }

                if(rows.length && discovery){
                    var navigation=data.navigation||{};
                    var category=navigation.category||null;
                    var links=Array.isArray(navigation.links)?navigation.links:[];
                    var sections=Array.isArray(navigation.sections)?navigation.sections:[];
                    var affiliate=data.affiliate_blocks||{};
                    var vevorMarkup=typeof affiliate.vevor==='string'?affiliate.vevor:'';
                    var amazonMarkup=typeof affiliate.amazon==='string'?affiliate.amazon:'';
                    if(affiliatePanel){
                        affiliatePanel.innerHTML=vevorMarkup+amazonMarkup;
                        affiliatePanel.hidden=!affiliatePanel.innerHTML.trim();
                    }
                    sections=sections.filter(function(section){
                        var label=String(section.title||'').trim().toLowerCase();
                        return !(vevorMarkup && label==='productos vevor')
                            && !(amazonMarkup && label==='productos amazon');
                    });
                    if(category&&category.name&&category.url){
                        categoryPanel.innerHTML='<div class="tcd-discovery-category-main">'
                            +(category.image?'<img loading="lazy" decoding="async" class="tcd-discovery-category-image" src="'+esc(category.image)+'" alt="'+esc(category.name)+'">':'')
                            +'<div><h2><a href="'+esc(category.url)+'">'+esc(category.name)+'</a></h2>'
                            +(category.description?'<p>'+esc(category.description)+'</p>':'')
                            +'<a class="tcd-discovery-action" href="'+esc(category.url)+'">Explorar esta categoría</a></div></div>';
                        categoryPanel.hidden=false;
                    }
                    if(links.length){
                        linksPanel.innerHTML='<h2>Explorar categorías relacionadas</h2><div class="tcd-discovery-link-grid">'
                            +links.slice(0,12).map(function(item){
                                return '<a class="tcd-discovery-link-card" href="'+esc(item.url||'#')+'">'
                                    +(item.image?'<img loading="lazy" decoding="async" src="'+esc(item.image)+'" alt="'+esc(item.name||'Categoría')+'">':'<span class="tcd-discovery-card-placeholder" aria-hidden="true"></span>')
                                    +'<span>'+esc(item.name||'Categoría')+'</span></a>';
                            }).join('')+'</div>';
                        linksPanel.hidden=false;
                    }
                    if(sections.length){
                        sectionsPanel.innerHTML=sections.slice(0,8).map(function(section){
                            var items=Array.isArray(section.items)?section.items:[];
                            if(!items.length||!section.title)return '';
                            return '<section class="tcd-discovery-extra"><h2>'+esc(section.title)+'</h2>'
                                +(section.description?'<p>'+esc(section.description)+'</p>':'')
                                +'<div class="tcd-discovery-extra-grid">'
                                +items.slice(0,6).map(function(item){
                                    return '<a class="tcd-discovery-extra-card" href="'+esc(item.url||'#')+'">'
                                        +(item.image?'<img loading="lazy" decoding="async" src="'+esc(item.image)+'" alt="'+esc(item.name||'Contenido relacionado')+'">':'<span class="tcd-discovery-card-placeholder" aria-hidden="true"></span>')
                                        +'<span>'+esc(item.name||'Ver contenido')+'</span></a>';
                                }).join('')
                                +'</div></section>';
                        }).join('');
                        sectionsPanel.hidden=!sectionsPanel.innerHTML;
                    }
                    discovery.hidden=categoryPanel.hidden&&linksPanel.hidden&&sectionsPanel.hidden&&(!affiliatePanel||affiliatePanel.hidden);
                }
            }

            form.addEventListener('submit',function(e){
                e.preventDefault();
                var query=(input.value||'').trim();
                if(query)request(query,0,null,'');
            });

            // Restore a query sent by the storefront and execute it once.
            var initialQuery=(input.value||'').trim();
            if(initialQuery)request(initialQuery,0,null,'');
        })();
        </script>
        <?php
        return (string) ob_get_clean();
    }
}
