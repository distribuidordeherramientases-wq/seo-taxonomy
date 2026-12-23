<?php
/**
 * Explicit, reversible body snapshots for supported native template families.
 * Specialized PHP templates keep their existing public behavior.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Body_Publication {
    const PREFIX = 'tct_body_publication_v1_';

    /**
     * The visual body editor is available to every page-level design route.
     * The selected PHP file remains the fallback; published JSON is rendered
     * by the fixed, safe public adapter and never overwrites plugin PHP.
     */
    public static function supports( $design ) {
        if ( ! is_array( $design ) ) { return false; }
        $route = isset( $design['route'] ) && is_string( $design['route'] ) ? sanitize_key( $design['route'] ) : '';
        $file  = isset( $design['file'] ) && is_string( $design['file'] ) ? $design['file'] : '';
        if ( '' === $route || 'affiliate' === $route || ! TCT_Router::valid_filename( $file ) ) {
            return false;
        }
        $definitions = TCT_Request_Registry::definitions( false );
        $page_roles = TCT_Router::page_roles();
        if ( ! isset( $definitions[ $route ] ) && ! isset( $page_roles[ $route ] ) ) {
            return false;
        }
        // Do not turn WooCommerce partials or mail templates into full documents.
        if ( false !== strpos( $file, '/' ) || in_array( $route, array( 'comments', 'email', 'mail' ), true ) ) {
            return false;
        }
        return true;
    }

    public static function category_route( $route ) {
        return in_array( $route, array( 'taxonomy_product_cat', 'category' ), true );
    }

    public static function product_route( $route ) {
        return in_array( $route, array( 'single_product', 'product' ), true );
    }

    public static function key( $design, $market ) {
        return self::PREFIX . hash( 'sha256', $design['id'] ) . '_' . strtolower( $market );
    }

    public static function state( $design, $market ) {
        $raw = get_option( self::key( $design, $market ), false );
        $state = is_array( $raw ) ? $raw : array();
        foreach ( array( 'current', 'previous' ) as $slot ) {
            $pair = TCT_Template_Exchange::pair( $state[ $slot ] ?? null, 'body', $design['route'] );
            $state[ $slot ] = is_wp_error( $pair ) ? null : $pair;
        }
        $state['revision'] = is_string( $state['revision'] ?? null ) ? $state['revision'] : '';
        $state['has_previous'] = ! empty( $state['has_previous'] );
        return $state;
    }

    public static function change( $design, $market, $operation, $layouts, $expected ) {
        if ( ! self::supports( $design ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) || ! in_array( $operation, array( 'publish', 'restore', 'disable' ), true ) ) {
            return new WP_Error( 'tct_body_operation', __( 'Operación no válida.', 'taxocommerce-templates' ) );
        }
        $key = self::key( $design, $market );
        $raw = get_option( $key, false );
        $state = self::state( $design, $market );
        if ( ! is_string( $expected ) || ! hash_equals( $state['revision'], $expected ) ) {
            return new WP_Error( 'tct_body_conflict', __( 'Otro administrador ha modificado el borrador. Recarga el editor antes de guardar.', 'taxocommerce-templates' ) );
        }
        if ( 'publish' === $operation ) {
            $next = TCT_Template_Exchange::pair( $layouts, 'body', $design['route'] );
            if ( is_wp_error( $next ) ) { return $next; }
            foreach ( $next as $layout ) {
                $visible = array_filter( $layout['blocks'], static function ( $block ) {
                    if ( ! $block['enabled'] || 'spacer' === $block['type'] ) { return false; }
                    if ( in_array( $block['type'], array( 'text', 'button', 'shortcode' ), true ) && '' === trim( $block['text'] ) ) { return false; }
                    return 'button' !== $block['type'] || '' !== $block['url'];
                } );
                if ( self::category_route( $design['route'] ) && in_array( 'body_product_filter', array_column( $visible, 'type' ), true ) && ! in_array( 'body_products', array_column( $visible, 'type' ), true ) ) {
                    return new WP_Error( 'tct_filter_requires_products', __( 'Añade al menos un bloque visible en ordenador y en móvil antes de publicar.', 'taxocommerce-templates' ) );
                }
                if ( ! $visible ) {
                    return new WP_Error( 'tct_body_empty', __( 'Añade al menos un bloque visible en ordenador y en móvil antes de publicar.', 'taxocommerce-templates' ) );
                }
            }
        } elseif ( 'restore' === $operation ) {
            if ( ! $state['has_previous'] ) { return new WP_Error( 'tct_body_previous', __( 'Operación no válida.', 'taxocommerce-templates' ) ); }
            $next = $state['previous'];
        } else {
            if ( null === $state['current'] ) { return true; }
            $next = null;
        }
        $files = null;
        if ( null !== $next ) {
            $files = self::write_files( $design, $market, $next );
            if ( is_wp_error( $files ) ) { return $files; }
        }
        $new = array( 'current' => $next, 'previous' => $state['current'], 'current_files' => $files, 'has_previous' => true, 'revision' => wp_generate_uuid4() );
        if ( ! TCT_Header_Publication::compare_and_swap( $key, $raw, $new ) ) {
            return new WP_Error( 'tct_body_write', __( 'No se pudo guardar la configuración.', 'taxocommerce-templates' ) );
        }
        do_action( 'taxocommerce_templates_body_publication_changed', $design['id'], $market, $operation );
        return true;
    }

    /** Published device files are immutable, isolated by design/market and outside the plugin. */
    private static function file_directory( $design, $market ) {
        $uploads = wp_upload_dir( null, false );
        if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return '';
        }
        return trailingslashit( $uploads['basedir'] ) . 'taxocommerce-templates/published-front/' . hash( 'sha256', $design['id'] ) . '/' . strtolower( $market );
    }

    private static function file_path( $design, $market, $device, $digest ) {
        if ( ! in_array( $device, array( 'desktop', 'mobile' ), true ) || ! is_string( $digest ) || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) {
            return '';
        }
        $directory = self::file_directory( $design, $market );
        return '' === $directory ? '' : $directory . '/' . $device . '-' . $digest . '.json';
    }

    private static function php_file_path( $design, $market, $device, $digest ) {
        if ( ! in_array( $device, array( 'desktop', 'mobile' ), true ) || ! is_string( $digest ) || ! preg_match( '/^[a-f0-9]{64}$/D', $digest ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) {
            return '';
        }
        $directory = self::file_directory( $design, $market );
        return '' === $directory ? '' : $directory . '/' . $device . '-' . $digest . '.php';
    }

    private static function route_file_path( $design, $market ) {
        if ( ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) {
            return '';
        }
        $directory = self::file_directory( $design, $market );
        return '' === $directory ? '' : $directory . '/template.php';
    }

    private static function file_error() {
        return new WP_Error( 'tct_body_files', __( 'No se pudo guardar la configuración.', 'taxocommerce-templates' ) );
    }

    /** Prepare both files before the atomic database publication pointer changes. */
    private static function write_files( $design, $market, $pair ) {
        $directory = self::file_directory( $design, $market );
        if ( '' === $directory || ( ! is_dir( $directory ) && ! wp_mkdir_p( $directory ) ) || is_link( $directory ) ) {
            return self::file_error();
        }
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        global $wp_filesystem;
        if ( ( ! $wp_filesystem && ! WP_Filesystem() ) || ! $wp_filesystem || ! $wp_filesystem->is_writable( $directory ) ) {
            return self::file_error();
        }
        $protect = array(
            '.htaccess' => "Require all denied\nDeny from all\n",
            'web.config' => '<?xml version="1.0"?><configuration><system.webServer><security><authorization><deny users="*" /></authorization></security></system.webServer></configuration>',
        );
        foreach ( $protect as $name => $contents ) {
            if ( ! $wp_filesystem->exists( $directory . '/' . $name ) && ! $wp_filesystem->put_contents( $directory . '/' . $name, $contents, 0644 ) ) {
                return self::file_error();
            }
        }
        $files = array();
        foreach ( array( 'desktop', 'mobile' ) as $device ) {
            $payload = wp_json_encode( $pair[ $device ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( ! is_string( $payload ) || strlen( $payload ) > TCT_Template_Exchange::MAX_BYTES ) {
                return self::file_error();
            }
            $digest = hash( 'sha256', $payload );
            $path = self::file_path( $design, $market, $device, $digest );
            if ( '' === $path || is_link( $path ) ) {
                return self::file_error();
            }
            if ( $wp_filesystem->exists( $path ) && $payload === $wp_filesystem->get_contents( $path ) ) {
                $files[ $device ] = $digest;
            } else {
                $temp = $path . '.' . wp_generate_uuid4() . '.tmp';
                if ( ! $wp_filesystem->put_contents( $temp, $payload, 0644 ) || ! $wp_filesystem->move( $temp, $path, true ) || $payload !== $wp_filesystem->get_contents( $path ) ) {
                    $wp_filesystem->delete( $temp );
                    return self::file_error();
                }
                $files[ $device ] = $digest;
            }

            // Store a generated PHP representation of the exact validated layout.
            // var_export emits data only; editor-supplied PHP is never executed.
            $php_payload = "<?php\n defined( 'ABSPATH' ) || exit;\n return " . var_export( $pair[ $device ], true ) . ";\n";
            if ( strlen( $php_payload ) > TCT_Template_Exchange::MAX_BYTES ) {
                return self::file_error();
            }
            $php_digest = hash( 'sha256', $php_payload );
            $php_path = self::php_file_path( $design, $market, $device, $php_digest );
            if ( '' === $php_path || is_link( $php_path ) ) {
                return self::file_error();
            }
            if ( ! $wp_filesystem->exists( $php_path ) || $php_payload !== $wp_filesystem->get_contents( $php_path ) ) {
                $php_temp = $php_path . '.' . wp_generate_uuid4() . '.tmp';
                if ( ! $wp_filesystem->put_contents( $php_temp, $php_payload, 0644 ) || ! $wp_filesystem->move( $php_temp, $php_path, true ) || $php_payload !== $wp_filesystem->get_contents( $php_path ) ) {
                    $wp_filesystem->delete( $php_temp );
                    return self::file_error();
                }
            }
            $files[ 'php_' . $device ] = $php_digest;
        }

        // This is the actual PHP template path selected by WordPress for this design.
        $route_payload = "<?php\n defined( 'ABSPATH' ) || exit;\n require " . var_export( self::template_path(), true ) . ";\n";
        $route_path = self::route_file_path( $design, $market );
        if ( '' === $route_path || is_link( $route_path ) ) {
            return self::file_error();
        }
        if ( ! $wp_filesystem->exists( $route_path ) || $route_payload !== $wp_filesystem->get_contents( $route_path ) ) {
            $route_temp = $route_path . '.' . wp_generate_uuid4() . '.tmp';
            if ( ! $wp_filesystem->put_contents( $route_temp, $route_payload, 0644 ) || ! $wp_filesystem->move( $route_temp, $route_path, true ) || $route_payload !== $wp_filesystem->get_contents( $route_path ) ) {
                $wp_filesystem->delete( $route_temp );
                return self::file_error();
            }
        }
        $files['route'] = hash( 'sha256', $route_payload );
        return $files;
    }
        }
        return $files;
    }

    /** Read only the files named by the published pointer; never execute JSON. */
    public static function snapshot( $design, $market ) {
        $state = self::state( $design, $market );
        if ( null === $state['current'] ) {
            return array( 'source' => 'none', 'layouts' => null );
        }
        $files = $state['current_files'] ?? null;
        if ( ! is_array( $files ) ) {
            // Existing 0.4.68 publications remain active without a migration write.
            return array( 'source' => 'database_legacy', 'layouts' => $state['current'], 'files' => null );
        }
        $pair = array();
        foreach ( array( 'desktop', 'mobile' ) as $device ) {
            $digest = $files[ $device ] ?? '';
            $path = self::file_path( $design, $market, $device, $digest );
            if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) || is_link( $path ) ) {
                break;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local read of a trusted published path, not a remote request.
            $payload = file_get_contents( $path, false, null, 0, TCT_Template_Exchange::MAX_BYTES + 1 );
            if ( ! is_string( $payload ) || strlen( $payload ) > TCT_Template_Exchange::MAX_BYTES || ! hash_equals( $digest, hash( 'sha256', $payload ) ) ) {
                break;
            }
            $pair[ $device ] = json_decode( $payload, true, 32 );
        }
        $validated = TCT_Template_Exchange::pair( $pair, 'body', $design['route'] );
        if ( ! is_wp_error( $validated ) && $validated === $state['current'] ) {
            return array( 'source' => 'json', 'layouts' => $validated, 'files' => $files );
        }
        // The last explicitly published database snapshot is the recovery copy.
        // A missing or corrupt file must never resurrect the commercial body.
        return array( 'source' => 'database_recovery', 'layouts' => $state['current'], 'files' => $files );
    }

    /**
     * Return the current queried object for any route exposed by the request
     * registry. Zero is a valid context for archives/search/404 and the posts
     * index; null means this design is not the active request.
     */
    private static function request_id( $route = 'front_page' ) {
        if ( ! TCT_Header_Frontend::is_frontend() || is_preview() || ! is_string( $route ) || '' === $route ) {
            return null;
        }
        if ( self::category_route( $route ) ) {
            return is_tax( 'product_cat' ) && function_exists( 'wc_get_product' ) ? absint( get_queried_object_id() ) : null;
        }
        if ( self::product_route( $route ) ) {
            $id = absint( get_queried_object_id() );
            if ( ! $id || ! is_singular( 'product' ) || ! function_exists( 'wc_get_product' ) || 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) {
                return null;
            }
            return wc_get_product( $id ) instanceof WC_Product ? $id : null;
        }
        if ( 'front_page' === $route ) {
            if ( ! is_front_page() ) { return null; }
            if ( is_home() ) { return 0; }
            $id = absint( get_queried_object_id() );
            return $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && '' === (string) get_post_field( 'post_password', $id ) ? $id : null;
        }
        $candidates = TCT_Request_Registry::candidates();
        if ( ! is_array( $candidates ) || ! in_array( $route, $candidates, true ) ) {
            return null;
        }
        if ( is_singular() ) {
            $id = absint( get_queried_object_id() );
            return $id && 'publish' === get_post_status( $id ) && '' === (string) get_post_field( 'post_password', $id ) ? $id : null;
        }
        if ( is_category() || is_tag() || is_tax() ) {
            return absint( get_queried_object_id() );
        }
        // Archives, search, 404, shop and posts index have no single post ID.
        return 0;
    }

    public static function template_path() {
        // This fixed renderer is not an editable file in the legacy PHP library.
        return __DIR__ . '/front-published-template.php';
    }

    /** Called by the design router before choosing any legacy PHP. */
    public static function route_for_design( $design, $market ) {
        if ( ! self::supports( $design ) || null === self::request_id( $design['route'] ) || empty( $design['active'] ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) {
            return '';
        }
        $snapshot = self::snapshot( $design, $market );
        if ( ! is_array( $snapshot['layouts'] ) ) {
            return '';
        }
        $files = $snapshot['files'] ?? null;
        if ( is_array( $files ) && isset( $files['route'] ) ) {
            $path = self::route_file_path( $design, $market );
            if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) || is_link( $path ) ) {
                return '';
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local read of the generated PHP template.
            $source = file_get_contents( $path, false, null, 0, 4097 );
            return is_string( $source ) && hash_equals( $files['route'], hash( 'sha256', $source ) ) ? $path : '';
        }
        // Keep older JSON-only publications working until they are republished.
        $path = self::template_path();
        return is_file( $path ) && is_readable( $path ) ? $path : '';
    }

    /** Register after the old template loader; only an explicit FRONT publication wins. */
    public static function register_front_router() {
        add_filter( 'template_include', array( __CLASS__, 'prefer_front' ), PHP_INT_MAX );
    }

    public static function prefer_front( $original ) {
        // A legacy product loader may run after the primary registry. Reuse
        // its exact precedence (affiliate, pilot, assigned roles) rather than
        // selecting an arbitrary product design in this late filter.
        if ( is_singular( 'product' ) && self::template_path() !== $original && in_array( basename( (string) $original ), array( 'single-product.php', 'template-product.php', 'template-product-desktop.php', 'template-product-mobile.php' ), true ) ) {
            return TCT_Request_Registry::resolve( $original );
        }
        $route = is_tax( 'product_cat' ) ? 'taxonomy_product_cat' : 'front_page';
        if ( self::template_path() === $original || null === self::request_id( $route ) || ! TaxoCommerce_Templates::installed() ) {
            return $original;
        }
        // Keep protected provider and legal-page pilot routes ahead of FRONT.
        if ( in_array( basename( (string) $original ), array( 'template-pilot-vevor.php', 'template-category-fr.php', 'template-product-fr.php' ), true ) || '' !== TCT_Pilot_Router::resolve() ) {
            return $original;
        }
        $market = TCT_Designs::market_for_request();
        $found = TCT_Designs::matching( $route, $market );
        if ( ! $found && self::category_route( $route ) ) { $found = TCT_Designs::matching( 'category', $market ); }
        if ( 1 !== count( $found ) ) {
            return $original;
        }
        $design = reset( $found );
        $path = self::route_for_design( $design, $market );
        if ( '' === $path ) {
            return $original;
        }
        $GLOBALS['tct_template_route'] = $design['route'];
        $GLOBALS['tct_template_file'] = basename( $path );
        $GLOBALS['tct_template_design_id'] = $design['id'];
        $GLOBALS['tct_template_country'] = $market;
        return $path;
    }

    /** Resolve the exact published design selected by the router, never a draft. */
    public static function front_context( $device ) {
        $route = $GLOBALS['tct_template_route'] ?? '';
        $id = self::request_id( $route );
        if ( null === $id || ! in_array( $device, array( 'desktop', 'mobile' ), true ) ) {
            return null;
        }
        $design = TCT_Designs::get( $GLOBALS['tct_template_design_id'] ?? '' );
        $market = $GLOBALS['tct_template_country'] ?? '';
        if ( ! self::supports( $design ) || $route !== $design['route'] || empty( $design['active'] ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) {
            return null;
        }
        $snapshot = self::snapshot( $design, $market );
        if ( ! isset( $snapshot['layouts'][ $device ] ) ) {
            return null;
        }
        $layout = $snapshot['layouts'][ $device ];
        $files = $snapshot['files'] ?? null;
        if ( is_array( $files ) && isset( $files[ 'php_' . $device ] ) ) {
            $php_path = self::php_file_path( $design, $market, $device, $files[ 'php_' . $device ] );
            if ( '' === $php_path || ! is_file( $php_path ) || ! is_readable( $php_path ) || is_link( $php_path ) ) {
                return null;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local read of generated PHP.
            $php_source = file_get_contents( $php_path, false, null, 0, TCT_Template_Exchange::MAX_BYTES + 1 );
            if ( ! is_string( $php_source ) || strlen( $php_source ) > TCT_Template_Exchange::MAX_BYTES || ! hash_equals( $files[ 'php_' . $device ], hash( 'sha256', $php_source ) ) ) {
                return null;
            }
            $generated_layout = ( static function ( $file ) {
                return include $file;
            } )( $php_path );
            if ( ! is_array( $generated_layout ) || $generated_layout !== $layout ) {
                return null;
            }
            $layout = $generated_layout;
        }
        return array( 'layout' => $layout, 'device' => $device, 'id' => $id, 'market' => $market, 'source' => isset( $files[ 'php_' . $device ] ) ? 'php' : $snapshot['source'], 'route' => $route );
    }

    public static function front_layout( $device ) {
        $context = self::front_context( $device );
        return $context['layout'] ?? null;
    }

    private static function in_market( $id, $type, $market ) {
        if ( class_exists( 'TaxoCommerce_Core_Country', false ) ) {
            $value = 'product_cat' === $type ? TaxoCommerce_Core_Country::term( $id ) : TaxoCommerce_Core_Country::post( $id );
        } else {
            $value = 'product_cat' === $type ? get_term_meta( $id, '_seo_pais_origen', true ) : get_post_meta( $id, '_seo_pais_origen', true );
        }
        return $market === TCT_Header_Editor::market( is_string( $value ) ? $value : '' );
    }

    private static function card( $url, $title, $image = '', $summary = '' ) {
        if ( ! $url || is_wp_error( $url ) ) { return ''; }
        return '<a class="tct-body-card" href="' . esc_url( $url ) . '">' . $image . '<strong>' . esc_html( $title ) . '</strong>' . ( '' !== $summary ? '<span>' . esc_html( $summary ) . '</span>' : '' ) . '</a>';
    }

    private static function collection( $block, $id, $market ) {
        $limit = $block['collection_limit'] ?? 8;
        $cards = array();
        if ( 'body_subcategories' === $block['type'] && taxonomy_exists( 'product_cat' ) ) {
            $terms = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => 0, 'hide_empty' => true, 'number' => 48, 'orderby' => 'name' ) );
            if ( ! is_wp_error( $terms ) ) {
                foreach ( $terms as $term ) {
                    if ( ! self::in_market( $term->term_id, 'product_cat', $market ) ) { continue; }
                    $image = wp_get_attachment_image( absint( get_term_meta( $term->term_id, 'thumbnail_id', true ) ), 'thumbnail' );
                    $cards[] = self::card( get_term_link( $term ), $term->name, $image, ! empty( $block['collection_summary'] ) ? wp_strip_all_tags( $term->description ) : '' );
                    if ( count( $cards ) >= $limit ) { break; }
                }
            }
        } elseif ( 'body_products' === $block['type'] && function_exists( 'wc_get_products' ) ) {
            foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 48, 'orderby' => 'title', 'order' => 'ASC' ) ) as $product ) {
                if ( ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true ) || ! $product->is_visible() || '' !== (string) get_post_field( 'post_password', $product->get_id() ) || ! self::in_market( $product->get_id(), 'product', $market ) ) { continue; }
                $cards[] = self::card( $product->get_permalink(), $product->get_name(), $product->get_image( 'woocommerce_thumbnail' ), ! empty( $block['collection_summary'] ) ? wp_strip_all_tags( $product->get_short_description() ) : '' );
                if ( count( $cards ) >= $limit ) { break; }
            }
        } elseif ( 'body_children' === $block['type'] && $id ) {
            foreach ( get_pages( array( 'parent' => $id, 'number' => 48, 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) ) as $page ) {
                if ( '' !== (string) $page->post_password || ! self::in_market( $page->ID, 'page', $market ) ) { continue; }
                $cards[] = self::card( get_permalink( $page ), get_the_title( $page ), get_the_post_thumbnail( $page, 'thumbnail' ), ! empty( $block['collection_summary'] ) ? wp_strip_all_tags( $page->post_excerpt ) : '' );
                if ( count( $cards ) >= $limit ) { break; }
            }
        } elseif ( 'body_posts' === $block['type'] ) {
            $args = array(
                'post_type' => 'post',
                'post_status' => 'publish',
                'posts_per_page' => min( 48, max( 1, (int) $limit ) ),
                'ignore_sticky_posts' => true,
                'no_found_rows' => true,
            );
            if ( is_search() ) {
                $args['s'] = get_search_query();
            } elseif ( is_category() ) {
                $args['cat'] = absint( get_queried_object_id() );
            } elseif ( is_tag() ) {
                $args['tag_id'] = absint( get_queried_object_id() );
            } elseif ( is_tax() ) {
                $term = get_queried_object();
                if ( $term && ! empty( $term->taxonomy ) && ! empty( $term->term_id ) ) {
                    $args['tax_query'] = array( array(
                        'taxonomy' => sanitize_key( $term->taxonomy ),
                        'field' => 'term_id',
                        'terms' => absint( $term->term_id ),
                    ) );
                }
            }
            $posts = new WP_Query( $args );
            foreach ( $posts->posts as $post_item ) {
                if ( '' !== (string) get_post_field( 'post_password', $post_item->ID ) ) { continue; }
                $summary = ! empty( $block['collection_summary'] ) ? wp_strip_all_tags( get_the_excerpt( $post_item ) ) : '';
                $cards[] = self::card( get_permalink( $post_item ), get_the_title( $post_item ), get_the_post_thumbnail( $post_item, 'thumbnail' ), $summary );
            }
        }
        $html = implode( '', $cards );
        if ( '' === $html ) { return ''; }
        return ( '' !== $block['text'] ? '<h2>' . esc_html( $block['text'] ) . '</h2>' : '' ) . '<div class="tct-body-card-grid" style="--tct-body-cards:' . esc_attr( (string) ( $block['collection_columns'] ?? 3 ) ) . '">' . $html . '</div>';
    }

    private static function block( $block, $id, $market ) {
        switch ( $block['type'] ) {
            case 'body_title':
                $tag = $block['style']['text_tag'] ?? 'h1';
                $tag = in_array( $tag, array( 'h1', 'h2', 'h3', 'p', 'span' ), true ) ? $tag : 'h1';
                return '<' . $tag . ' class="tct-header-title">' . esc_html( $id ? get_the_title( $id ) : get_bloginfo( 'name' ) ) . '</' . $tag . '>';
            case 'body_image':
                return $id ? get_the_post_thumbnail( $id, 'large', array( 'class' => 'tct-header-image' ) ) : '';
            case 'body_excerpt':
                return wpautop( esc_html( $id ? get_post_field( 'post_excerpt', $id ) : get_bloginfo( 'description' ) ) );
            case 'body_content':
                // Native WordPress editorial rendering, including registered page blocks and shortcodes.
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core content filter, not a plugin-defined hook.
                return $id ? (string) apply_filters( 'the_content', get_post_field( 'post_content', $id ) ) : '';
            case 'body_date':
                return $id ? '<time class="tct-body-date" datetime="' . esc_attr( get_the_date( DATE_W3C, $id ) ) . '">' . esc_html( get_the_date( '', $id ) ) . '</time>' : '';
            case 'body_author':
                $author_id = $id ? absint( get_post_field( 'post_author', $id ) ) : 0;
                return $author_id ? '<span class="tct-body-author">' . esc_html( get_the_author_meta( 'display_name', $author_id ) ) . '</span>' : '';
            case 'body_children':
            case 'body_subcategories':
            case 'body_products':
                return self::collection( $block, $id, $market );
            case 'text':
                $tag = $block['style']['text_tag'] ?? 'p';
                $tag = in_array( $tag, array( 'h1', 'h2', 'h3', 'p', 'span' ), true ) ? $tag : 'p';
                return '<' . $tag . ' class="tct-header-text">' . esc_html( $block['text'] ) . '</' . $tag . '>';
            case 'button':
                return '' !== $block['url'] ? '<a class="tct-header-button" href="' . esc_url( $block['url'] ) . '">' . esc_html( $block['text'] ) . '</a>' : '';
            case 'shortcode':
                return TCT_Header_Shortcodes::render( $block['text'] );
            case 'spacer':
                return '<span class="tct-header-spacer" aria-hidden="true"></span>';
        }
        return '';
    }

    /** Render one device variant, as the existing FRONT PHP dispatcher does. */
    public static function render( $layout, $device, $id, $market, $route = 'front_page' ) {
        $layout = TaxoCommerce_Templates_Body_Editor::normalize( $layout, $route, $device );
        $colors = TCT_Header_Renderer::palette( $layout['palette'] );
        $html = '<main class="tct-site-header tct-body-public"><div class="tct-header-layout" style="--tct-header-bg:' . esc_attr( $colors['background'] ) . ';--tct-header-fg:' . esc_attr( $colors['foreground'] ) . '">';
        $rows = array( $layout['columns'] );
        if ( $layout['second_row'] ) { $rows = array_merge( $rows, array( $layout['second_columns'] ), $layout['extra_rows'] ); }
        $types = TaxoCommerce_Templates_Body_Editor::types( $route );
        $catalog = null;
        if ( self::category_route( $route ) ) {
            require_once __DIR__ . '/class-tct-catalog-blocks.php';
            $catalog = new TaxoCommerce_Templates_Catalog_Blocks( $id, $device, $layout );
        }
        $product_blocks = null;
        if ( self::product_route( $route ) ) {
            require_once __DIR__ . '/class-tct-product-blocks.php';
            $product = wc_get_product( $id );
            if ( $product instanceof WC_Product ) {
                $product_blocks = new TaxoCommerce_Templates_Product_Blocks( $product, $market );
            }
        }
        if ( $product_blocks ) {
            $html = str_replace( 'tct-body-public"', 'tct-body-public tct-body-product product"', $html );
            ob_start();
            wc_print_notices();
            $html .= ob_get_clean();
        }
        foreach ( $rows as $row => $columns ) {
            if ( $row && $layout['separator_enabled'] ) { $html .= '<div class="tct-header-divider" aria-hidden="true" style="border-color:' . esc_attr( $layout['separator_color'] ) . '"></div>'; }
            $html .= '<div class="tct-header-row">';
            foreach ( $columns as $column => $width ) {
                $html .= '<div class="tct-header-column" style="--tct-header-column:' . esc_attr( (string) $width ) . '">';
                foreach ( $layout['blocks'] as $block ) {
                    if ( ! $block['enabled'] || $row !== $block['row'] || $column !== $block['column'] ) { continue; }
                    $content = $product_blocks ? $product_blocks->render( $block ) : ( $catalog ? $catalog->render( $block ) : self::block( $block, $id, $market ) );
                    if ( null === $content ) { $content = self::block( $block, $id, $market ); }
                    if ( '' === $content ) { continue; }
                    $style = TCT_Style_Model::css_declarations( $block['style'], $types[ $block['type'] ] );
                    $kind = 'body_image' === $block['type'] ? 'image' : $block['type'];
                    $html .= '<div class="tct-header-item tct-header-item--' . esc_attr( $kind ) . '" data-block="' . esc_attr( $block['id'] ) . '" style="' . esc_attr( $style ) . '">' . $content . '</div>';
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        return $html . '</div></main>';
    }
}

