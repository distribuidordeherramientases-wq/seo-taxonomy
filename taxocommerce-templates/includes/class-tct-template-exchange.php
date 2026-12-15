<?php
/**
 * Versioned JSON exchange for the visual designer. Imported data is never
 * executed as PHP and never changes a published layout or a request route.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Template_Exchange {
    const MAX_BYTES = 1572864;

    private static function invalid() {
        return new WP_Error( 'tct_exchange_invalid', __( 'La definición JSON no es compatible con el componente seleccionado.', 'taxocommerce-templates' ) );
    }

    /** Validate the entire pair before using the existing canonical normalizers. */
    public static function pair( $raw, $part, $route = '' ) {
        if ( ! is_array( $raw ) || ! isset( $raw['desktop'], $raw['mobile'] ) || ( 'body' !== $part && ! TCT_Header_Editor::valid_part( $part ) ) ) {
            return self::invalid();
        }
        $allowed = 'body' === $part ? array_keys( TaxoCommerce_Templates_Body_Editor::types( $route ) ) : TCT_Header_Editor::TYPES;
        if ( TCT_Header_Editor::is_complement( $part ) ) {
            $allowed[] = 'collection';
        }
        $result = array();
        foreach ( array( 'desktop', 'mobile' ) as $device ) {
            $layout = $raw[ $device ];
            if ( ! is_array( $layout ) || ! isset( $layout['columns'], $layout['blocks'] ) || ! is_array( $layout['blocks'] ) || count( $layout['blocks'] ) > 40 ) {
                return self::invalid();
            }
            if ( isset( $layout['palette'] ) && ! in_array( $layout['palette'], array( 'blue', 'red', 'green', 'brown', 'neutral', 'violet', 'white' ), true ) ) { return self::invalid(); }
            foreach ( array( 'second_row', 'separator_enabled' ) as $flag ) {
                if ( isset( $layout[ $flag ] ) && ! is_bool( $layout[ $flag ] ) ) { return self::invalid(); }
            }
            $rows = array( $layout['columns'] );
            if ( ! empty( $layout['second_row'] ) ) {
                $rows[] = $layout['second_columns'] ?? null;
                if ( 'body' === $part ) {
                    if ( ! is_array( $layout['extra_rows'] ?? array() ) || count( $layout['extra_rows'] ?? array() ) > TaxoCommerce_Templates_Body_Editor::MAX_ROWS - 2 ) {
                        return self::invalid();
                    }
                    $rows = array_merge( $rows, $layout['extra_rows'] ?? array() );
                }
            }
            foreach ( $rows as $columns ) {
                if ( ! is_array( $columns ) || array_values( $columns ) !== $columns || ! $columns || count( $columns ) > 4 || array_filter( $columns, static function ( $width ) { return ! is_int( $width ) || $width < 10 || $width > 100; } ) || 100 !== array_sum( $columns ) ) {
                    return self::invalid();
                }
            }
            $seen = array();
            foreach ( $layout['blocks'] as $block ) {
                if ( ! is_array( $block ) || ! is_string( $block['id'] ?? null ) || ! preg_match( '/^[a-z0-9_-]{1,50}$/D', $block['id'] ) || isset( $seen[ $block['id'] ] ) || ! in_array( $block['type'] ?? null, $allowed, true ) ) {
                    return self::invalid();
                }
                $row = $block['row'] ?? 0;
                $column = $block['column'] ?? 0;
                if ( ! is_int( $row ) || ! is_int( $column ) || ! isset( $rows[ $row ][ $column ] ) || ( isset( $block['style'] ) && ! is_array( $block['style'] ) ) ) {
                    return self::invalid();
                }
                foreach ( array( 'text', 'url', 'icon', 'button_style', 'collection_scope' ) as $field ) {
                    if ( isset( $block[ $field ] ) && ! is_string( $block[ $field ] ) ) { return self::invalid(); }
                }
                foreach ( array( 'image_id', 'collection_limit', 'collection_columns', 'collection_parent' ) as $field ) {
                    if ( isset( $block[ $field ] ) && ( ! is_int( $block[ $field ] ) || $block[ $field ] < 0 ) ) { return self::invalid(); }
                }
                foreach ( array( 'enabled', 'collection_summary' ) as $flag ) {
                    if ( isset( $block[ $flag ] ) && ! is_bool( $block[ $flag ] ) ) { return self::invalid(); }
                }
                $seen[ $block['id'] ] = true;
            }
            $result[ $device ] = 'body' === $part ? TaxoCommerce_Templates_Body_Editor::normalize( $layout, $route, $device ) : TCT_Header_Editor::normalize( $layout, $part );
        }
        return $result;
    }

    public static function definition( $json, $part, $route = '' ) {
        if ( ! is_string( $json ) || strlen( $json ) > self::MAX_BYTES ) {
            return self::invalid();
        }
        $raw = json_decode( $json, true, 32 );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $raw ) || 1 !== ( $raw['schema_version'] ?? null ) || $part !== ( $raw['component'] ?? null ) ) {
            return self::invalid();
        }
        if ( in_array( $part, array( 'body', 'template' ), true ) && isset( $raw['route'] ) && $route !== $raw['route'] ) {
            return self::invalid();
        }
        if ( 'template' !== $part ) {
            return self::pair( $raw['configuration'] ?? null, $part, $route );
        }
        if ( $route !== ( $raw['route'] ?? null ) || ! is_array( $raw['configuration'] ?? null ) ) {
            return self::invalid();
        }
        $parts = array();
        foreach ( array( 'header', 'body', 'footer' ) as $component ) {
            $parts[ $component ] = self::pair( $raw['configuration'][ $component ] ?? null, $component, $route );
            if ( is_wp_error( $parts[ $component ] ) ) {
                return $parts[ $component ];
            }
        }
        return $parts;
    }

    public static function bundle( $design, $market ) {
        return array(
            'header' => array( 'desktop' => TCT_Header_Editor::config( $market, 'desktop' ), 'mobile' => TCT_Header_Editor::config( $market, 'mobile' ) ),
            'body' => TaxoCommerce_Templates_Body_Editor::pair( $design, $market ),
            'footer' => array( 'desktop' => TCT_Header_Editor::config( $market, 'desktop', 'footer' ), 'mobile' => TCT_Header_Editor::config( $market, 'mobile', 'footer' ) ),
        );
    }

    /** Full import updates only the selected market's three drafts. Compare and
     * swap each option, preserving other markets and compensating on conflict.
     */
    public static function save_bundle( $design, $market, $parts, $expected ) {
        $keys = array( 'header' => TCT_Header_Editor::OPTION, 'body' => TaxoCommerce_Templates_Body_Editor::option_key( $design['id'], $market ), 'footer' => TCT_Header_Editor::FOOTER_OPTION );
        $old = array();
        foreach ( $keys as $part => $key ) {
            $old[ $part ] = get_option( $key, false );
        }
        if ( ! hash_equals( hash( 'sha256', wp_json_encode( self::bundle( $design, $market ) ) ), $expected ) ) {
            return new WP_Error( 'tct_exchange_conflict', __( 'Otro administrador ha modificado el borrador. Recarga el editor antes de guardar.', 'taxocommerce-templates' ) );
        }
        $written = array();
        foreach ( $keys as $part => $key ) {
            $next = $parts[ $part ];
            if ( 'body' !== $part ) {
                $next = is_array( $old[ $part ] ) ? $old[ $part ] : array();
                $next[ $market ] = $parts[ $part ];
            }
            if ( $next === $old[ $part ] ) {
                continue;
            }
            if ( ! TCT_Header_Publication::compare_and_swap( $key, $old[ $part ], $next ) ) {
                foreach ( array_reverse( $written ) as $entry ) {
                    TCT_Header_Publication::compare_and_swap( $entry['key'], $entry['next'], $entry['old'] );
                }
                return new WP_Error( 'tct_exchange_write', __( 'No se pudo guardar la configuración. Recarga y comprueba los borradores.', 'taxocommerce-templates' ) );
            }
            $written[] = array( 'key' => $key, 'next' => $next, 'old' => false === $old[ $part ] ? array() : $old[ $part ] );
        }
        return true;
    }

    public static function ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permisos insuficientes.', 'taxocommerce-templates' ) ), 403 );
        }
        check_ajax_referer( 'tct_template_exchange', 'nonce' );
        $part = isset( $_POST['component'] ) && is_string( $_POST['component'] ) ? sanitize_key( wp_unslash( $_POST['component'] ) ) : '';
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        $id = isset( $_POST['design_id'] ) && is_string( $_POST['design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['design_id'] ) ) : '';
        $design = in_array( $part, array( 'body', 'template' ), true ) ? TCT_Designs::get( $id ) : null;
        if ( ! in_array( $market, TCT_Header_Editor::MARKETS, true ) || ( ! TCT_Header_Editor::valid_part( $part ) && ( ! $design || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) ) ) {
            wp_send_json_error( array( 'message' => __( 'Operación no válida.', 'taxocommerce-templates' ) ), 400 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Versioned, size-limited JSON, with allowlisted block types and normalized properties.
        $json = isset( $_POST['json'] ) && is_string( $_POST['json'] ) ? wp_unslash( $_POST['json'] ) : '';
        $parts = self::definition( $json, $part, $design['route'] ?? '' );
        if ( is_wp_error( $parts ) ) {
            wp_send_json_error( array( 'message' => $parts->get_error_message() ), 400 );
        }
        if ( 'template' === $part ) {
            $expected = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? sanitize_text_field( wp_unslash( $_POST['revision'] ) ) : '';
            $result = self::save_bundle( $design, $market, $parts, $expected );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
            }
        }
        wp_send_json_success( array( 'configuration' => $parts ) );
    }

    public static function controls( $body ) {
        ?>
        <section class="tct-header-audit" id="tct-template-exchange">
            <h3><?php esc_html_e( 'Intercambio JSON', 'taxocommerce-templates' ); ?></h3>
            <p><?php esc_html_e( 'Importa únicamente el borrador. Los identificadores de imágenes y menús son locales; revísalos antes de publicar.', 'taxocommerce-templates' ); ?></p>
            <p><button class="button" type="button" id="tct-exchange-import"><?php esc_html_e( 'Importar JSON', 'taxocommerce-templates' ); ?></button>
            <button class="button" type="button" id="tct-exchange-published"><?php esc_html_e( 'Descargar JSON publicado', 'taxocommerce-templates' ); ?></button></p>
            <?php if ( $body ) : ?>
                <p><?php esc_html_e( 'La plantilla completa incluye cabecera y pie compartidos del mercado y el cuerpo de esta plantilla. Importarla sustituye los tres borradores del mercado seleccionado, no sus publicaciones.', 'taxocommerce-templates' ); ?></p>
                <p><button class="button" type="button" id="tct-exchange-download-all"><?php esc_html_e( 'Descargar plantilla completa (JSON)', 'taxocommerce-templates' ); ?></button>
                <button class="button" type="button" id="tct-exchange-import-all"><?php esc_html_e( 'Importar plantilla completa (JSON)', 'taxocommerce-templates' ); ?></button></p>
                <p><button class="button" type="button" id="tct-exchange-published-all"><?php esc_html_e( 'Descargar plantilla completa publicada (JSON)', 'taxocommerce-templates' ); ?></button></p>
            <?php endif; ?>
            <input id="tct-exchange-file" type="file" accept=".json,application/json" hidden>
            <p id="tct-exchange-status" role="status" aria-live="polite"></p>
        </section>
        <?php
    }
}
