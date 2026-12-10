<?php
/**
 * Explicit header publication and read-only audit exports.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Header_Publication {
    const OPTION_PREFIX = 'tct_header_publication_v1_';
    const FOOTER_OPTION_PREFIX = 'tct_footer_publication_v1_';
    const MAX_JSON_BYTES = 524288;

    private static function prefix( $part ) {
        return TCT_Header_Editor::is_complement( $part ) ? 'tct_' . $part . '_publication_v1_' : ( 'footer' === $part ? self::FOOTER_OPTION_PREFIX : self::OPTION_PREFIX );
    }

    /** A separate option per market avoids overwriting another market's work. */
    public static function state( $market, $part = 'header' ) {
        $prefix = self::prefix( $part );
        $stored = get_option( $prefix . strtolower( TCT_Header_Editor::market( $market ) ), array() );
        return self::normalize_state( $stored, $part );
    }

    private static function normalize_state( $stored, $part = 'header' ) {
        $stored = is_array( $stored ) ? $stored : array();
        return array(
            'current' => self::snapshot( $stored['current'] ?? null, $part ),
            'previous' => self::snapshot( $stored['previous'] ?? null, $part ),
            'has_previous' => ! empty( $stored['has_previous'] ),
            'revision' => isset( $stored['revision'] ) && is_string( $stored['revision'] ) ? $stored['revision'] : '',
        );
    }

    private static function snapshot( $raw, $part = 'header' ) {
        if ( ! is_array( $raw ) || ! isset( $raw['configuration'] ) ) {
            return null;
        }
        $layouts = self::layouts( $raw['configuration'], $part );
        if ( is_wp_error( $layouts ) ) {
            return null;
        }
        return array(
            'configuration' => $layouts,
            'published_at' => isset( $raw['published_at'] ) && is_string( $raw['published_at'] ) ? sanitize_text_field( $raw['published_at'] ) : '',
        );
    }

    /** Public adapters decide whether policies and the request context permit output. */
    public static function active( $market, $part = 'header' ) {
        $state = self::state( $market, $part );
        return $state['current'] ? $state['current']['configuration'] : null;
    }

    public static function layouts( $raw, $part = 'header' ) {
        if ( ! is_array( $raw ) || ! isset( $raw['desktop'], $raw['mobile'] ) || ! is_array( $raw['desktop'] ) || ! is_array( $raw['mobile'] ) ) {
            return new WP_Error( 'tct_header_invalid', __( 'La cabecera debe incluir las composiciones de ordenador y móvil.', 'taxocommerce-templates' ) );
        }
        return array(
            'desktop' => TCT_Header_Editor::normalize( $raw['desktop'], $part ),
            'mobile' => TCT_Header_Editor::normalize( $raw['mobile'], $part ),
        );
    }

    public static function decode( $json, $part = 'header' ) {
        if ( ! is_string( $json ) || strlen( $json ) > self::MAX_JSON_BYTES ) {
            return new WP_Error( 'tct_header_size', __( 'La definición de cabecera supera el tamaño permitido.', 'taxocommerce-templates' ) );
        }
        $raw = json_decode( $json, true, 32 );
        if ( JSON_ERROR_NONE !== json_last_error() ) {
            return new WP_Error( 'tct_header_json', __( 'La definición de cabecera no contiene un JSON válido.', 'taxocommerce-templates' ) );
        }
        return self::layouts( $raw, $part );
    }

    /** All mutation callers have already verified their nonce and capability. */
    public static function change( $market, $operation, $layouts, $expected_revision, $part = 'header' ) {
        if ( ! TCT_Header_Editor::valid_part( $part ) || ! is_string( $market ) || ! in_array( $market, TCT_Header_Editor::MARKETS, true ) || ! in_array( $operation, array( 'publish', 'restore', 'disable' ), true ) ) {
            return new WP_Error( 'tct_header_operation', __( 'La operación o el mercado de cabecera no son válidos.', 'taxocommerce-templates' ) );
        }
        $option = self::prefix( $part ) . strtolower( $market );
        $stored = get_option( $option, false );
        $state = self::normalize_state( $stored, $part );
        if ( ! is_string( $expected_revision ) || ! hash_equals( $state['revision'], $expected_revision ) ) {
            return new WP_Error( 'tct_header_conflict', __( 'La cabecera publicada ha cambiado en otra sesión. Recarga el editor antes de continuar.', 'taxocommerce-templates' ) );
        }
        if ( 'publish' === $operation ) {
            $layouts = self::layouts( $layouts, $part );
            if ( is_wp_error( $layouts ) ) {
                return $layouts;
            }
            foreach ( $layouts as $device => $layout ) {
                $rendered = TCT_Header_Renderer::render( $layout, $market, $device, $part );
                $has_text = '' !== trim( html_entity_decode( wp_strip_all_tags( $rendered ), ENT_QUOTES, 'UTF-8' ) );
                $has_media = 1 === preg_match( '/<(?:img|svg|input)\b/i', $rendered );
                if ( ! $has_text && ! $has_media ) {
                    return new WP_Error( 'tct_header_empty', __( 'Añade al menos un bloque visible en ordenador y en móvil antes de publicar.', 'taxocommerce-templates' ) );
                }
            }
            $next = array( 'configuration' => $layouts, 'published_at' => gmdate( 'c' ) );
        } elseif ( 'restore' === $operation ) {
            if ( ! $state['has_previous'] ) {
                return new WP_Error( 'tct_header_previous', __( 'Todavía no hay una cabecera anterior que recuperar.', 'taxocommerce-templates' ) );
            }
            $next = $state['previous'];
        } else {
            if ( null === $state['current'] ) {
                return true;
            }
            $next = null;
        }
        $new_state = array(
            'current' => $next,
            'previous' => $state['current'],
            'has_previous' => true,
            'revision' => wp_generate_uuid4(),
        );
        if ( ! self::compare_and_swap( $option, $stored, $new_state ) ) {
            return new WP_Error( 'tct_header_write', __( 'La publicación no se ha guardado: otra sesión puede haber actualizado la cabecera. Recarga el editor antes de continuar.', 'taxocommerce-templates' ) );
        }
        /** Let cache integrations invalidate public pages without hard dependencies. */
        do_action( 'taxocommerce_templates_' . $part . '_publication_changed', $market, $operation );
        return true;
    }

    /**
     * Atomically preserve the previous revision even with simultaneous publishers.
     *
     * The options API has no compare-and-swap operation. Only this plugin's
     * per-market option is written; invalidate all relevant option caches after
     * the conditional SQL write, including a failed competing insertion.
     */
    private static function compare_and_swap( $option, $previous, $next ) {
        global $wpdb;
        if ( false === $previous ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Atomic first publication; INSERT IGNORE cannot overwrite a simultaneous publisher.
            $written = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $option, maybe_serialize( $next ), 'no' ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Compare-and-swap prevents a lost publication; WordPress option caches are invalidated immediately below.
            $written = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value = %s, autoload = %s WHERE option_name = %s AND BINARY option_value = %s', $wpdb->options, maybe_serialize( $next ), 'no', $option, maybe_serialize( $previous ) ) );
        }
        wp_cache_delete( $option, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );
        return 1 === $written;
    }

    /** Restore/disable the published snapshot without touching the editor draft. */
    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-templates' ), '', array( 'response' => 403 ) );
        }
        $action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
        $part = TCT_Header_Editor::action_part( $action, 'publication' );
        if ( ! $part ) { wp_die( esc_html__( 'Operación no válida.', 'taxocommerce-templates' ) ); }
        check_admin_referer( 'tct_' . $part . '_publication' );
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        $operation = isset( $_POST['header_operation'] ) && is_string( $_POST['header_operation'] ) ? sanitize_key( wp_unslash( $_POST['header_operation'] ) ) : '';
        $revision = isset( $_POST['header_revision'] ) && is_string( $_POST['header_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['header_revision'] ) ) : '';
        if ( ! in_array( $operation, array( 'restore', 'disable' ), true ) ) {
            wp_die( esc_html__( 'Operación de cabecera no válida.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
        }
        $result = self::change( $market, $operation, null, $revision, $part );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
        }
        wp_safe_redirect( add_query_arg( array_merge( TCT_Header_Editor::url_args( $part, $market ), array( 'tct_' . $part . '_notice' => $operation ) ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /** Export exactly the normalized editor definition and its shared renderer output. */
    public static function audit( $market, $layouts, $part = 'header' ) {
        $layouts = self::layouts( $layouts, $part );
        if ( is_wp_error( $layouts ) ) {
            return $layouts;
        }
        $market = TCT_Header_Editor::market( $market );
        $state = self::state( $market, $part );
        $css = add_query_arg( 'ver', TCT_VERSION, TCT_URL . 'assets/header-public.css' );
        $definition = array(
            'schema_version' => 1,
            'component' => $part,
            'plugin_version' => TCT_VERSION,
            'scope' => 'draft',
            'market' => $market,
            'configuration' => $layouts,
            'publication' => array(
                'revision' => $state['revision'],
                'has_published_header' => 'header' === $part && null !== $state['current'],
                'has_published_footer' => 'footer' === $part && null !== $state['current'],
                'has_published_component' => null !== $state['current'],
            ),
            'stylesheet' => $css,
        );
        $html = TCT_Header_Renderer::render_pair( $layouts, $market, $part, $part );
        // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedStylesheet -- This is a standalone downloadable HTML document returned as JSON, not markup printed into WordPress. The public page enqueues the same stylesheet normally.
        $stylesheet = '<link rel="stylesheet" href="' . esc_url( $css ) . '">';
        $document = '<!doctype html><html lang="' . esc_attr( str_replace( '_', '-', get_locale() ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>' . esc_html( 'footer' === $part ? __( 'Auditoría del pie de página', 'taxocommerce-templates' ) : __( 'Auditoría de cabecera', 'taxocommerce-templates' ) ) . '</title>'
            . $stylesheet . '<style>html,body{margin:0;padding:0}body{font-family:system-ui,sans-serif}</style></head><body>'
            . $html . '</body></html>';
        return array(
            'json' => wp_json_encode( $definition, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'html' => $document,
            'preview' => $document,
        );
    }

    public static function ajax_audit() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permisos insuficientes.', 'taxocommerce-templates' ) ), 403 );
        }
        $action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
        $part = TCT_Header_Editor::action_part( $action, 'audit' );
        if ( ! $part ) { wp_send_json_error( array( 'message' => __( 'Operación no válida.', 'taxocommerce-templates' ) ), 400 ); }
        check_ajax_referer( 'tct_' . $part . '_audit', 'nonce' );
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        if ( ! in_array( $market, TCT_Header_Editor::MARKETS, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Mercado de cabecera no válido.', 'taxocommerce-templates' ) ), 400 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Decode bounds the payload and normalizes every stored property.
        $json = isset( $_POST['header_json'] ) && is_string( $_POST['header_json'] ) ? wp_unslash( $_POST['header_json'] ) : '';
        $layouts = self::decode( $json, $part );
        if ( is_wp_error( $layouts ) ) {
            wp_send_json_error( array( 'message' => $layouts->get_error_message() ), 400 );
        }
        wp_send_json_success( self::audit( $market, $layouts, $part ) );
    }
}
