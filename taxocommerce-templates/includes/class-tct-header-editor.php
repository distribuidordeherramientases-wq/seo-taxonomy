<?php
/**
 * Visual block editor with separate drafts, explicit publication and audit exports.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tct-style-model.php';
require_once __DIR__ . '/class-taxocommerce-templates-body-editor.php';
require_once __DIR__ . '/class-tct-template-exchange.php';
require_once __DIR__ . '/class-tct-body-publication.php';

final class TCT_Header_Editor {
    const OPTION = 'tct_header_drafts_v1';
    const FOOTER_OPTION = 'tct_footer_drafts_v1';
    const TYPES = array( 'logo', 'title', 'tagline', 'menu', 'search', 'image', 'button', 'links', 'cart', 'account', 'spacer', 'text', 'phone', 'email', 'shortcode', 'copyright' );
    const MARKETS = array( 'ES', 'US', 'DE', 'NL', 'FR' );

    const COMPLEMENT_TYPES = array( 'preferences', 'categories', 'clusters', 'hub_primary', 'hub_secondary', 'related_categories', 'amazon', 'vevor' );

    public static function is_complement( $part ) {
        return is_string( $part ) && 0 === strpos( $part, 'complement_' ) && in_array( substr( $part, 11 ), self::COMPLEMENT_TYPES, true );
    }

    public static function valid_part( $part ) {
        return in_array( $part, array( 'header', 'footer' ), true ) || self::is_complement( $part );
    }

    public static function action_part( $action, $suffix ) {
        $part = substr( $action, 4, -strlen( $suffix ) - 1 );
        return self::valid_part( $part ) && $action === 'tct_' . $part . '_' . $suffix ? $part : '';
    }

    public static function url_args( $part, $market ) {
        $args = array( 'page' => 'taxocommerce-templates', 'tab' => $part, 'market' => $market );
        if ( self::is_complement( $part ) ) {
            $args['tab'] = 'complements';
            $args['complement'] = substr( $part, 11 );
        }
        return $args;
    }

    private static function draft_option( $part ) {
        return self::is_complement( $part ) ? 'tct_' . $part . '_drafts_v1' : ( 'footer' === $part ? self::FOOTER_OPTION : self::OPTION );
    }

    public static function defaults( $part = 'header' ) {
        if ( self::is_complement( $part ) ) {
            return array(
                'palette' => 'white', 'columns' => array( 100 ), 'second_row' => false,
                'second_columns' => array( 100 ), 'separator_enabled' => false, 'separator_color' => '#ffffff',
                'blocks' => array( array( 'id' => 'collection-1', 'type' => 'collection', 'row' => 0, 'column' => 0, 'enabled' => true, 'collection_limit' => 8, 'collection_columns' => 2, 'collection_scope' => 'related' === substr( $part, 11, 7 ) ? 'related' : 'all', 'collection_parent' => 0, 'collection_summary' => true ) ),
            );
        }
        if ( 'footer' === $part ) {
            return array(
                'palette' => 'neutral',
                'columns' => array( 34, 33, 33 ),
                'second_row' => true,
                'second_columns' => array( 100 ),
                'separator_enabled' => true,
                'separator_color' => '#ffffff',
                'blocks' => array(
                    array( 'id' => 'footer-brand', 'type' => 'logo', 'row' => 0, 'column' => 0, 'enabled' => true ),
                    array( 'id' => 'footer-navigation', 'type' => 'menu', 'row' => 0, 'column' => 1, 'enabled' => true ),
                    array( 'id' => 'footer-contact', 'type' => 'text', 'row' => 0, 'column' => 2, 'text' => '', 'enabled' => true ),
                    array( 'id' => 'footer-copyright', 'type' => 'copyright', 'row' => 1, 'column' => 0, 'enabled' => true ),
                ),
            );
        }
        return array(
            'palette' => 'blue',
            'columns' => array( 25, 50, 25 ),
            'second_row' => false,
            'second_columns' => array( 100 ),
            'separator_enabled' => false,
            'separator_color' => '#ffffff',
            'blocks' => array(
                array( 'id' => 'logo-1', 'type' => 'logo', 'column' => 0, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
                array( 'id' => 'search-1', 'type' => 'search', 'column' => 1, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
                array( 'id' => 'cart-1', 'type' => 'cart', 'column' => 2, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
            ),
        );
    }

    public static function normalize( $raw, $part = 'header' ) {
        $base = self::defaults( $part );
        if ( ! is_array( $raw ) ) {
            return $base;
        }
        $palette = isset( $raw['palette'] ) && is_string( $raw['palette'] ) ? sanitize_key( $raw['palette'] ) : 'blue';
        $base['palette'] = in_array( $palette, array( 'blue', 'red', 'green', 'brown', 'neutral', 'violet', 'white' ), true ) ? $palette : 'blue';
        $input_columns = isset( $raw['columns'] ) && is_array( $raw['columns'] ) ? array_values( $raw['columns'] ) : $base['columns'];
        if ( count( $input_columns ) >= 1 && count( $input_columns ) <= 4 ) {
            $columns = array_map( 'absint', $input_columns );
            $total = array_sum( $columns );
            if ( $total === 100 && min( $columns ) >= 10 ) {
                $base['columns'] = $columns;
            }
        }
        // Existing drafts have no row property: preserve all their blocks in row one.
        $base['second_row'] = ! empty( $raw['second_row'] );
        $base['separator_enabled'] = $base['second_row'] && ! empty( $raw['separator_enabled'] );
        $separator_color = isset( $raw['separator_color'] ) && is_string( $raw['separator_color'] )
            ? sanitize_hex_color( $raw['separator_color'] ) : false;
        $base['separator_color'] = $separator_color ? $separator_color : '#ffffff';
        if ( $base['second_row'] && isset( $raw['second_columns'] ) && is_array( $raw['second_columns'] ) ) {
            $secondary = array_map( 'absint', array_values( $raw['second_columns'] ) );
            if ( count( $secondary ) >= 1 && count( $secondary ) <= 4 && 100 === array_sum( $secondary ) && min( $secondary ) >= 10 ) {
                $base['second_columns'] = $secondary;
            }
        }
        if ( 'complement_preferences' === $part ) { $base['preferences_approved'] = true === ( $raw['preferences_approved'] ?? false ); }
        $base['blocks'] = array();
        $seen = array();
        $rows = isset( $raw['blocks'] ) && is_array( $raw['blocks'] ) ? array_slice( $raw['blocks'], 0, 40 ) : array();
        foreach ( $rows as $block ) {
            if ( ! is_array( $block ) ) {
                continue;
            }
            $type = isset( $block['type'] ) && is_string( $block['type'] ) ? sanitize_key( $block['type'] ) : '';
            $id = isset( $block['id'] ) && is_string( $block['id'] ) ? substr( sanitize_key( $block['id'] ), 0, 50 ) : '';
            if ( ( ! in_array( $type, self::TYPES, true ) && ! ( 'collection' === $type && self::is_complement( $part ) ) ) || '' === $id || isset( $seen[ $id ] ) ) {
                continue;
            }
            $seen[ $id ] = true;
            $row = $base['second_row'] && ! empty( $block['row'] ) ? 1 : 0;
            $row_columns = 1 === $row ? $base['second_columns'] : $base['columns'];
            $base['blocks'][] = array(
                'id' => substr( $id, 0, 50 ),
                'type' => $type,
                'row' => $row,
                'column' => min( count( $row_columns ) - 1, absint( $block['column'] ?? 0 ) ),
                'text' => isset( $block['text'] ) && is_string( $block['text'] ) ? ( 'text' === $type ? mb_substr( sanitize_textarea_field( $block['text'] ), 0, 500 ) : mb_substr( sanitize_text_field( $block['text'] ), 0, 'shortcode' === $type ? 600 : 160 ) ) : '',
                'url' => isset( $block['url'] ) && is_string( $block['url'] ) ? esc_url_raw( mb_substr( $block['url'], 0, 2048 ), array( 'http', 'https', 'mailto', 'tel' ) ) : '',
                'image_id' => absint( $block['image_id'] ?? 0 ),
                'button_style' => isset( $block['button_style'] ) && is_string( $block['button_style'] ) && in_array( sanitize_key( $block['button_style'] ), array( 'text', 'icon', 'image', 'icon_text', 'image_text' ), true ) ? sanitize_key( $block['button_style'] ) : 'text',
                'style' => TCT_Style_Model::sanitize_block_style( $block['style'] ?? array(), $type ),
                'icon' => isset( $block['icon'] ) && is_string( $block['icon'] ) && in_array( sanitize_key( $block['icon'] ), array( 'phone', 'email', 'whatsapp', 'globe', 'flag_es', 'flag_fr', 'flag_de', 'flag_nl', 'flag_us' ), true ) ? sanitize_key( $block['icon'] ) : 'phone',
                'enabled' => ! empty( $block['enabled'] ),
            );
            if ( 'collection' === $type ) {
                $last = count( $base['blocks'] ) - 1;
                $base['blocks'][ $last ] += array(
                'collection_limit' => min( 24, max( 1, absint( $block['collection_limit'] ?? 8 ) ) ),
                'collection_columns' => min( 4, max( 1, absint( $block['collection_columns'] ?? 3 ) ) ),
                'collection_scope' => in_array( $block['collection_scope'] ?? '', array( 'all', 'related', 'parent' ), true ) ? $block['collection_scope'] : 'all',
                'collection_parent' => absint( $block['collection_parent'] ?? 0 ),
                'collection_summary' => ! empty( $block['collection_summary'] ),
                );
            }
        }
        return $base;
    }

    public static function market( $value ) {
        return is_string( $value ) && in_array( strtoupper( $value ), self::MARKETS, true ) ? strtoupper( $value ) : 'ES';
    }

    public static function config( $market, $device, $part = 'header' ) {
        $option = self::draft_option( $part );
        $stored = get_option( $option, array() );
        $market = self::market( $market );
        $device = 'mobile' === $device ? 'mobile' : 'desktop';
        return is_array( $stored ) && isset( $stored[ $market ][ $device ] )
            ? self::normalize( $stored[ $market ][ $device ], $part ) : self::normalize( self::defaults( $part ), $part );
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-templates' ) );
        }
        $action = isset( $_POST['action'] ) && is_string( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
        $part = self::action_part( $action, 'save' );
        if ( ! $part ) { wp_die( esc_html__( 'Operación no válida.', 'taxocommerce-templates' ) ); }
        check_admin_referer( 'tct_' . $part . '_save' );
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        $operation = isset( $_POST['header_operation'] ) && is_string( $_POST['header_operation'] ) ? sanitize_key( wp_unslash( $_POST['header_operation'] ) ) : 'save';
        if ( ! in_array( $market, self::MARKETS, true ) || ! in_array( $operation, array( 'save', 'publish' ), true ) ) {
            wp_die( esc_html__( 'Operación o mercado de cabecera no válido.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every property is validated in normalize().
        $json = isset( $_POST['header_json'] ) && is_string( $_POST['header_json'] ) ? wp_unslash( $_POST['header_json'] ) : '';
        $layouts = TCT_Header_Publication::decode( $json, $part );
        if ( is_wp_error( $layouts ) ) {
            wp_die( esc_html( $layouts->get_error_message() ), '', array( 'response' => 400, 'back_link' => true ) );
        }
        if ( 'publish' === $operation ) {
            $revision = isset( $_POST['header_revision'] ) && is_string( $_POST['header_revision'] ) ? sanitize_text_field( wp_unslash( $_POST['header_revision'] ) ) : '';
            $result = TCT_Header_Publication::change( $market, 'publish', $layouts, $revision, $part );
            if ( is_wp_error( $result ) ) {
                wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409, 'back_link' => true ) );
            }
        }
        $option = self::draft_option( $part );
        $all = get_option( $option, array() );
        $all = is_array( $all ) ? $all : array();
        $all[ $market ] = $layouts;
        update_option( $option, $all, false );
        wp_safe_redirect( add_query_arg( array_merge( self::url_args( $part, $market ), array( 'tct_saved' => 1, 'tct_' . $part . '_notice' => $operation ) ), admin_url( 'admin.php' ) ) );
        exit;
    }

    /** Accept saves only an authenticated, validated draft; publication is always separate. */
    public static function save_style_draft() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permisos insuficientes.', 'taxocommerce-templates' ) ), 403 );
        }
        check_ajax_referer( 'tct_style_draft_save', 'nonce' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce checked above.
        $part_raw = isset( $_POST['part'] ) && is_string( $_POST['part'] ) ? sanitize_key( wp_unslash( $_POST['part'] ) ) : '';
        $part = self::valid_part( $part_raw ) ? $part_raw : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce checked above.
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
        if ( ! $part || ! in_array( $market, self::MARKETS, true ) ) {
            wp_send_json_error( array( 'message' => __( 'Mercado o sección no válidos.', 'taxocommerce-templates' ) ), 400 );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is fully decoded, size-limited and normalized.
        $json = isset( $_POST['header_json'] ) && is_string( $_POST['header_json'] ) ? wp_unslash( $_POST['header_json'] ) : '';
        $layouts = TCT_Header_Publication::decode( $json, $part );
        if ( is_wp_error( $layouts ) ) {
            wp_send_json_error( array( 'message' => $layouts->get_error_message() ), 400 );
        }
        // Protect against silently replacing another administrator's newer draft.
        $current = array(
            'desktop' => self::config( $market, 'desktop', $part ),
            'mobile' => self::config( $market, 'mobile', $part ),
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- AJAX nonce checked above.
        $expected = isset( $_POST['draft_revision'] ) && is_string( $_POST['draft_revision'] )
            ? sanitize_text_field( wp_unslash( $_POST['draft_revision'] ) ) : '';
        $revision = hash( 'sha256', wp_json_encode( $current ) );
        if ( ! $expected || ! hash_equals( $revision, $expected ) ) {
            wp_send_json_error( array( 'message' => __( 'Otro administrador ha modificado el borrador. Recarga el editor antes de guardar.', 'taxocommerce-templates' ) ), 409 );
        }
        $option = self::draft_option( $part );
        $all = get_option( $option, array() );
        $all = is_array( $all ) ? $all : array();
        $all[ $market ] = $layouts;
        update_option( $option, $all, false );
        wp_send_json_success( array(
            'revision' => hash( 'sha256', wp_json_encode( $layouts ) ),
            'message' => __( 'Estilos guardados en el borrador. La publicación no ha cambiado.', 'taxocommerce-templates' ),
        ) );
    }

    public static function enqueue() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        $body_design = 'taxocommerce-templates' === $page && 'designer' === $tab ? TaxoCommerce_Templates_Body_Editor::selected_design() : null;
        if ( 'taxocommerce-templates' !== $page || ( ! $body_design && ! in_array( $tab, array( 'header', 'footer', 'styles', 'complements' ), true ) ) ) {
            return;
        }
        wp_enqueue_style( 'tct-header-editor', TCT_URL . 'assets/header-editor.css', array(), TCT_VERSION );
        if ( 'styles' === $tab ) {
            return;
        }
        $part = $body_design ? 'body' : ( 'complements' === $tab ? TCT_Complements::selected_part() : ( 'footer' === $tab ? 'footer' : 'header' ) );
        if (!$body_design) { wp_enqueue_media(); }
        wp_enqueue_script( 'tct-header-editor', TCT_URL . 'assets/header-editor.js', array(), TCT_VERSION, true );
        $configs = array();
        $publications = array();
        $draft_revisions = array();
        $exchange_bundles = array();
        $exchange_published = array();
        $exchange_revisions = array();
        $markets = $body_design ? TCT_Designs::countries($body_design['countries']) : self::MARKETS;
        foreach ( $markets as $market ) {
            $configs[ $market ] = $body_design ? TaxoCommerce_Templates_Body_Editor::pair($body_design,$market)
                : array( 'desktop' => self::config( $market, 'desktop', $part ), 'mobile' => self::config( $market, 'mobile', $part ) );
            $draft_revisions[ $market ] = hash( 'sha256', wp_json_encode( $configs[ $market ] ) );
            if ($body_design) {
                $exchange_bundles[$market] = TCT_Template_Exchange::bundle($body_design,$market);
                $exchange_revisions[$market] = hash('sha256',wp_json_encode($exchange_bundles[$market]));
                $body_state = TCT_Body_Publication::state($body_design,$market);
                $exchange_published[$market] = array('header'=>TCT_Header_Publication::active($market),'body'=>TCT_Body_Publication::supports($body_design) ? $body_state['current'] : null,'footer'=>TCT_Header_Publication::active($market,'footer'));
                $publications[$market] = array('revision'=>$draft_revisions[$market], 'bodyRevision'=>$body_state['revision'], 'bodySource'=>TCT_Body_Publication::supports($body_design) ? TCT_Body_Publication::snapshot($body_design,$market)['source'] : 'unsupported', 'bodyRoute'=>!TaxoCommerce_Templates::policies_enabled() ? 'policies_off' : (empty($body_design['active']) ? 'route_inactive' : (1 !== count(TCT_Designs::matching($body_design['route'],$market)) ? 'route_conflict' : 'front-published-template.php')), 'active'=>null !== $body_state['current'], 'hasPrevious'=>$body_state['has_previous'], 'policiesEnabled'=>TaxoCommerce_Templates::policies_enabled() && !empty($body_design['active']));
                continue;
            }
            $state = TCT_Header_Publication::state( $market, $part );
            $exchange_published[$market] = $state['current'] ? $state['current']['configuration'] : null;
            $publications[ $market ] = array(
                'revision' => $state['revision'],
                'active' => null !== $state['current'],
                'hasPrevious' => $state['has_previous'],
                'policiesEnabled' => TaxoCommerce_Templates::policies_enabled(),
            );
        }
        // Only resolve image attachments already referenced by header drafts.
        $images = array();
        foreach ( $configs as $market_config ) {
            foreach ( $market_config as $device_config ) {
                foreach ( $device_config['blocks'] as $block ) {
                    if ( ! in_array( $block['type'], array( 'image', 'logo', 'button' ), true ) || empty( $block['image_id'] ) ) {
                        continue;
                    }
                    $image_id = absint( $block['image_id'] );
                    if ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) {
                        continue;
                    }
                    $url = wp_get_attachment_image_url( $image_id, 'medium' );
                    if ( $url ) {
                        $images[ $image_id ] = $url;
                    }
                }
            }
        }
        wp_add_inline_script( 'tct-header-editor', 'window.TCTHeaderEditor = ' . wp_json_encode( array(
            'images' => $images,
            'part' => $part,
            'body' => (bool) $body_design,
            'bodyCanPublish' => TCT_Body_Publication::supports($body_design),
            'bodyPublishConfirm' => __('¿Publicar el cuerpo de esta portada en ordenador y móvil? Se conservará la publicación anterior.', 'taxocommerce-templates'),
            'bodyRestoreConfirm' => __('¿Recuperar el cuerpo publicado anteriormente? El borrador se conserva.', 'taxocommerce-templates'),
            'bodyDisableConfirm' => __('¿Desactivar el cuerpo publicado y recuperar el PHP anterior?', 'taxocommerce-templates'),
            'bodyActive' => __('Cuerpo publicado. Guardar borrador no cambia la publicación.', 'taxocommerce-templates'),
            'bodyInactive' => __('Todavía se utiliza el cuerpo PHP anterior.', 'taxocommerce-templates'),
            'bodySuspended' => __('Cuerpo publicado, pero la ruta o las políticas están desactivadas.', 'taxocommerce-templates'),
            'exchange' => array(
                'url'=>admin_url('admin-ajax.php'), 'nonce'=>wp_create_nonce('tct_template_exchange'),
                'design'=>$body_design['id'] ?? '', 'route'=>$body_design['route'] ?? '',
                'bundles'=>$exchange_bundles, 'revisions'=>$exchange_revisions, 'published'=>$exchange_published,
                'confirm'=>__('¿Sustituir los borradores seleccionados? La publicación actual no cambia.', 'taxocommerce-templates'),
                'loaded'=>__('JSON importado en el borrador. Revisa la composición y guarda los cambios.', 'taxocommerce-templates'),
                'invalid'=>__('La definición JSON no es compatible con el componente seleccionado.', 'taxocommerce-templates'),
            ),
            'bodyLabels' => $body_design ? TaxoCommerce_Templates_Body_Editor::catalog($body_design['route']) : array(),
            'bodyTypes' => $body_design ? TaxoCommerce_Templates_Body_Editor::types($body_design['route']) : array(),
            'bodyMaxRows' => TaxoCommerce_Templates_Body_Editor::MAX_ROWS,
            'bodyAcceptStyle' => __('Aceptar', 'taxocommerce-templates'),
            'bodyStylePending' => __('Guarda el borrador para conservar los cambios.', 'taxocommerce-templates'),
            'bodyAddRow' => __('Añadir fila', 'taxocommerce-templates'),
            'bodyRemoveRow' => __('Eliminar fila', 'taxocommerce-templates'),
            'bodyRowCount' => __('Número de filas', 'taxocommerce-templates'),
            'bodyRemoveConfirm' => __('Los bloques de la fila eliminada pasarán a la anterior. ¿Continuar?', 'taxocommerce-templates'),
            'bodyPreviewLabel' => __('Vista previa de estructura; el contenido real depende del contexto y de las fuentes disponibles.', 'taxocommerce-templates'),
            'complement' => self::is_complement( $part ),
            'collectionKind' => self::is_complement( $part ) ? substr( $part, 11 ) : '',
            'collectionLabel' => __( 'Listado dinámico', 'taxocommerce-templates' ),
            'editorLabels' => array(
                'Logotipo' => __( 'Logotipo', 'taxocommerce-templates' ),
                'Título' => __( 'Título', 'taxocommerce-templates' ),
                'Descripción' => __( 'Descripción', 'taxocommerce-templates' ),
                'Menú' => __( 'Menú', 'taxocommerce-templates' ),
                'Buscador' => __( 'Buscador', 'taxocommerce-templates' ),
                'Imagen' => __( 'Imagen', 'taxocommerce-templates' ),
                'Botón' => __( 'Botón', 'taxocommerce-templates' ),
                'Enlace' => __( 'Enlace', 'taxocommerce-templates' ),
                'Carrito' => __( 'Carrito', 'taxocommerce-templates' ),
                'Mi cuenta' => __( 'Mi cuenta', 'taxocommerce-templates' ),
                'Espaciador' => __( 'Espaciador', 'taxocommerce-templates' ),
                'Texto libre' => __( 'Texto libre', 'taxocommerce-templates' ),
                'Teléfono' => __( 'Teléfono', 'taxocommerce-templates' ),
                'Correo electrónico' => __( 'Correo electrónico', 'taxocommerce-templates' ),
                'Shortcode' => __( 'Shortcode', 'taxocommerce-templates' ),
                'Derechos de autor' => __( 'Derechos de autor', 'taxocommerce-templates' ),
                'Correo' => __( 'Correo', 'taxocommerce-templates' ),
                'WhatsApp' => __( 'WhatsApp', 'taxocommerce-templates' ),
                'Web' => __( 'Web', 'taxocommerce-templates' ),
                'España' => __( 'España', 'taxocommerce-templates' ),
                'Francia' => __( 'Francia', 'taxocommerce-templates' ),
                'Alemania' => __( 'Alemania', 'taxocommerce-templates' ),
                'Países Bajos' => __( 'Países Bajos', 'taxocommerce-templates' ),
                'Estados Unidos' => __( 'Estados Unidos', 'taxocommerce-templates' ),
                'Fila 1' => __( 'Fila 1', 'taxocommerce-templates' ),
                'Fila 2' => __( 'Fila 2', 'taxocommerce-templates' ),
                'Visible' => __( 'Visible', 'taxocommerce-templates' ),
                'Fila' => __( 'Fila', 'taxocommerce-templates' ),
                'Columna' => __( 'Columna', 'taxocommerce-templates' ),
                'Texto' => __( 'Texto', 'taxocommerce-templates' ),
                'Título del listado' => __( 'Título del listado', 'taxocommerce-templates' ),
                'Máximo de elementos' => __( 'Máximo de elementos', 'taxocommerce-templates' ),
                'Columnas de tarjetas' => __( 'Columnas de tarjetas', 'taxocommerce-templates' ),
                'Origen del listado' => __( 'Origen del listado', 'taxocommerce-templates' ),
                'Todos los del mercado' => __( 'Todos los del mercado', 'taxocommerce-templates' ),
                'Relacionados con la página' => __( 'Relacionados con la página', 'taxocommerce-templates' ),
                'Relacionados con un ID concreto' => __( 'Relacionados con un ID concreto', 'taxocommerce-templates' ),
                'ID del elemento padre' => __( 'ID del elemento padre', 'taxocommerce-templates' ),
                'Mostrar descripción' => __( 'Mostrar descripción', 'taxocommerce-templates' ),
                'Si no hay datos válidos, el listado no se muestra en la web.' => __( 'Si no hay datos válidos, el listado no se muestra en la web.', 'taxocommerce-templates' ),
                'Texto libre (varias líneas)' => __( 'Texto libre (varias líneas)', 'taxocommerce-templates' ),
                'Enlace (URL)' => __( 'Enlace (URL)', 'taxocommerce-templates' ),
                'Presentación del botón' => __( 'Presentación del botón', 'taxocommerce-templates' ),
                'Solo icono' => __( 'Solo icono', 'taxocommerce-templates' ),
                'Icono y texto' => __( 'Icono y texto', 'taxocommerce-templates' ),
                'Solo imagen' => __( 'Solo imagen', 'taxocommerce-templates' ),
                'Imagen y texto' => __( 'Imagen y texto', 'taxocommerce-templates' ),
                'Icono del botón' => __( 'Icono del botón', 'taxocommerce-templates' ),
                'Escribe el teléfono con prefijo, por ejemplo +34. El bloque no utiliza datos de ninguna tienda concreta.' => __( 'Escribe el teléfono con prefijo, por ejemplo +34. El bloque no utiliza datos de ninguna tienda concreta.', 'taxocommerce-templates' ),
                'Introduce la dirección de correo electrónico que debe mostrarse.' => __( 'Introduce la dirección de correo electrónico que debe mostrarse.', 'taxocommerce-templates' ),
                'Elige una imagen existente o súbela a la biblioteca de medios.' => __( 'Elige una imagen existente o súbela a la biblioteca de medios.', 'taxocommerce-templates' ),
                'Seleccionar o subir imagen' => __( 'Seleccionar o subir imagen', 'taxocommerce-templates' ),
                'No se ha podido abrir la biblioteca de medios. Recarga la página.' => __( 'No se ha podido abrir la biblioteca de medios. Recarga la página.', 'taxocommerce-templates' ),
                'Logotipo e imágenes de cabecera' => __( 'Logotipo e imágenes de cabecera', 'taxocommerce-templates' ),
                'Usar esta imagen' => __( 'Usar esta imagen', 'taxocommerce-templates' ),
                'Quitar imagen' => __( 'Quitar imagen', 'taxocommerce-templates' ),
                'Sin imagen seleccionada. El logotipo mostrará el nombre de la tienda.' => __( 'Sin imagen seleccionada. El logotipo mostrará el nombre de la tienda.', 'taxocommerce-templates' ),
                'Sin imagen seleccionada.' => __( 'Sin imagen seleccionada.', 'taxocommerce-templates' ),
                'Buscador básico (vista previa). La selección entre básico y Dependiente se configurará en otra fase.' => __( 'Buscador básico (vista previa). La selección entre básico y Dependiente se configurará en otra fase.', 'taxocommerce-templates' ),
                'Menú de WordPress' => __( 'Menú de WordPress', 'taxocommerce-templates' ),
                'Menú predeterminado' => __( 'Menú predeterminado', 'taxocommerce-templates' ),
                'Eliminar bloque' => __( 'Eliminar bloque', 'taxocommerce-templates' ),
                'Subir' => __( 'Subir', 'taxocommerce-templates' ),
                'Bajar' => __( 'Bajar', 'taxocommerce-templates' ),
                'Separador entre filas' => __( 'Separador entre filas', 'taxocommerce-templates' ),
                'Los bloques de la segunda fila pasarán a la primera. ¿Continuar?' => __( 'Los bloques de la segunda fila pasarán a la primera. ¿Continuar?', 'taxocommerce-templates' ),
                'Hay cambios sin guardar. ¿Descartarlos?' => __( 'Hay cambios sin guardar. ¿Descartarlos?', 'taxocommerce-templates' ),
                'Selecciona un bloque para configurarlo.' => __( 'Selecciona un bloque para configurarlo.', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                '¿Eliminar el bloque «%s» del borrador?' => __( '¿Eliminar el bloque «%s» del borrador?', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                '%1$s · Columna %2$d (%%)' => __( '%1$s · Columna %2$d (%%)', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                'Fila %d' => __( 'Fila %d', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                'Imagen seleccionada (ID %d).' => __( 'Imagen seleccionada (ID %d).', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                'Columna %d · Arrastra bloques aquí' => __( 'Columna %d · Arrastra bloques aquí', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                '%s. Arrastra para mover entre filas y columnas o usa los selectores.' => __( '%s. Arrastra para mover entre filas y columnas o usa los selectores.', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                'Editar %s' => __( 'Editar %s', 'taxocommerce-templates' ),
                /* translators: %s: block or row label; %d: row, column or attachment number; %%: literal percent. */
                'Eliminar %s' => __( 'Eliminar %s', 'taxocommerce-templates' ),
            ),
            'configs' => $configs,
            'styleModel' => TCT_Style_Model::read(),
            'styleSchema' => TCT_Style_Model::schema(),
            'styleDraftRevisions' => $draft_revisions,
            'styleSaveUrl' => $body_design ? '' : admin_url( 'admin-ajax.php' ),
            'styleSettingsUrl' => add_query_arg( array( 'page' => 'taxocommerce-templates', 'tab' => 'styles' ), admin_url( 'admin.php' ) ),
            'styleSaveNonce' => wp_create_nonce( 'tct_style_draft_save' ),
            'registeredShortcodes' => array_values( array_filter( array_keys( (array) ( $GLOBALS['shortcode_tags'] ?? array() ) ), 'is_string' ) ),
            'version' => TCT_VERSION,
            'publications' => $publications,
            'auditUrl' => $body_design ? '' : admin_url( 'admin-ajax.php' ),
            'auditNonce' => wp_create_nonce( 'tct_' . $part . '_audit' ),
            'i18n' => array(
                'styleLabel' => __( 'Estilo', 'taxocommerce-templates' ),
                'styleGear' => __( 'Editar estilo del elemento', 'taxocommerce-templates' ),
                'styleBlock' => __( 'Elemento', 'taxocommerce-templates' ),
                'styleInherit' => __( 'Usar valor general', 'taxocommerce-templates' ),
                'styleUnchanged' => __( 'Sin personalizar: conserva el estilo original.', 'taxocommerce-templates' ),
                'styleColor' => __( 'Color del texto', 'taxocommerce-templates' ),
                'styleReset' => __( 'Quitar personalización', 'taxocommerce-templates' ),
                'styleAccept' => __( 'Aceptar y guardar borrador', 'taxocommerce-templates' ),
                'styleCancel' => __( 'Cancelar', 'taxocommerce-templates' ),
                'styleSaving' => __( 'Guardando estilos…', 'taxocommerce-templates' ),
                'styleSaveFailed' => __( 'No se pudieron guardar los estilos. El borrador no ha cambiado.', 'taxocommerce-templates' ),
                'styleNoFields' => __( 'Este tipo aún no tiene controles activados. Habilítalos en la pestaña Estilos.', 'taxocommerce-templates' ),
                'styleOriginal' => __( 'Usar aspecto original', 'taxocommerce-templates' ),
                'styleSaved' => __( 'Estilos guardados en el borrador; para aplicarlos a la web debes publicar.', 'taxocommerce-templates' ),
                'styleSemantic' => __( 'H1, H2 y H3 modifican el HTML real del elemento. Utilízalos respetando la jerarquía de la página.', 'taxocommerce-templates' ),
                'styleManageLink' => __( 'Abrir Gestor de estilos', 'taxocommerce-templates' ),
                'styleCustom' => __( 'Valor personalizado', 'taxocommerce-templates' ),
                'styleGeneral' => __( 'Valor general', 'taxocommerce-templates' ),
                'styleNative' => __( 'Aspecto original', 'taxocommerce-templates' ),
                'styleInvalid' => __( 'Valor fuera del intervalo permitido.', 'taxocommerce-templates' ),
                'shortcodeLabel' => __( 'Shortcode externo', 'taxocommerce-templates' ),
                'shortcodeField' => __( 'Shortcode registrado por otro plugin', 'taxocommerce-templates' ),
                'shortcodeEmpty' => __( 'Introduce el shortcode exacto facilitado por su plugin.', 'taxocommerce-templates' ),
                'shortcodeInvalid' => __( 'Solo se admite un shortcode simple; sin PHP, HTML ni shortcodes anidados.', 'taxocommerce-templates' ),
                /* translators: %s: shortcode tag. */
                'shortcodeUnavailable' => __( 'El shortcode %s no está registrado ahora. No se mostrará contenido hasta que el plugin correspondiente lo registre.', 'taxocommerce-templates' ),
                'shortcodeAvailable' => __( 'Shortcode registrado. Se mostrará usando la función de su plugin.', 'taxocommerce-templates' ),
                'shortcodeExample' => ( 'footer' === $part ? __( 'Ejemplo: [taxocommerce_snippet id="123"] o [taxocommerce_dependiente_moderno], si el plugin está activo.', 'taxocommerce-templates' ) : __( 'Ejemplo de Dependiente: [taxocommerce_dependiente_moderno]. El bloque Buscador sigue disponible por separado.', 'taxocommerce-templates' ) ),
                'auditPending' => __( 'Cambios pendientes de verificar. El JSON muestra el borrador local; se está generando el HTML.', 'taxocommerce-templates' ),
                'auditReady' => __( 'JSON validado y HTML generado a partir del borrador actual. La vista previa utiliza ese mismo HTML.', 'taxocommerce-templates' ),
                'auditError' => __( 'No se ha podido generar la vista previa y el HTML. El JSON local sigue disponible. Vuelve a intentarlo.', 'taxocommerce-templates' ),
                'auditCopied' => __( 'Contenido copiado.', 'taxocommerce-templates' ),
                'auditSelectToCopy' => __( 'Contenido seleccionado. Pulsa Ctrl+C o Cmd+C para copiarlo.', 'taxocommerce-templates' ),
                'auditDownloaded' => __( 'Descarga preparada.', 'taxocommerce-templates' ),
                'auditUnavailable' => __( 'Espera a que termine la generación del HTML.', 'taxocommerce-templates' ),
                /* translators: %s: selected market code. */
                'publishConfirm' => ( 'footer' === $part ? __( '¿Publicar este pie de página para %s, en ordenador y móvil? Se conservará la publicación anterior. Solo se aplica en esta instalación y con las políticas de Templates activadas.', 'taxocommerce-templates' ) : __( '¿Publicar esta cabecera para %s, en ordenador y móvil? Se conservará la publicación anterior. Solo se aplica en esta instalación y con las políticas de Templates activadas.', 'taxocommerce-templates' ) ),
                /* translators: %s: selected market name. */
                'complementPublishConfirm' => __( '¿Publicar el complemento para %s? Solo se mostrará cuando esté insertado en una plantilla. Para preferencias, comprueba antes la finalidad informada y el consentimiento vigente.', 'taxocommerce-templates' ),
                'complementRestoreConfirm' => __( '¿Recuperar la publicación anterior del complemento?', 'taxocommerce-templates' ),
                'complementDisableConfirm' => __( '¿Desactivar este complemento publicado?', 'taxocommerce-templates' ),
                'complementActive' => __( 'Complemento publicado para este mercado. Guardar borrador no cambia la publicación.', 'taxocommerce-templates' ),
                'complementNone' => __( 'Este complemento todavía no está publicado para este mercado.', 'taxocommerce-templates' ),
                'complementSuspended' => __( 'Complemento publicado, pero las políticas de Templates están suspendidas.', 'taxocommerce-templates' ),
                'previewDesktop' => __( 'Vista previa de ordenador', 'taxocommerce-templates' ),
                'previewMobile' => __( 'Vista previa de móvil', 'taxocommerce-templates' ),
                'publicationActive' => ( 'footer' === $part ? __( 'Hay un pie de página publicado para este mercado. Guardar borrador conserva la publicación actual.', 'taxocommerce-templates' ) : __( 'Hay una cabecera publicada para este mercado. Guardar borrador conserva la publicación actual.', 'taxocommerce-templates' ) ),
                'publicationNone' => ( 'footer' === $part ? __( 'Este mercado utiliza su pie anterior. Publica el borrador para aplicar el nuevo diseño.', 'taxocommerce-templates' ) : __( 'Este mercado utiliza su cabecera anterior. Publica el borrador para aplicar el nuevo diseño.', 'taxocommerce-templates' ) ),
                'publicationSuspended' => ( 'footer' === $part ? __( 'El pie está publicado, pero las políticas de Templates están suspendidas. Se aplicará al activarlas.', 'taxocommerce-templates' ) : __( 'La cabecera está publicada, pero las políticas de Templates están suspendidas. Se aplicará al activarlas.', 'taxocommerce-templates' ) ),
                'restoreConfirm' => ( 'footer' === $part ? __( '¿Recuperar el pie de página anterior de este mercado? El borrador guardado se conserva.', 'taxocommerce-templates' ) : __( '¿Recuperar la cabecera anterior de este mercado? El borrador guardado se conserva.', 'taxocommerce-templates' ) ),
                'disableConfirm' => ( 'footer' === $part ? __( '¿Desactivar este pie y recuperar el pie original del tema? El borrador guardado se conserva.', 'taxocommerce-templates' ) : __( '¿Desactivar esta cabecera y recuperar la cabecera del tema o de la plantilla anterior? El borrador guardado se conserva.', 'taxocommerce-templates' ) ),
                'unsavedActionConfirm' => __( 'Hay cambios sin guardar en el borrador. Esta acción recargará el editor y los descartará.', 'taxocommerce-templates' ),
            ),
            'siteName' => $body_design ? '' : get_bloginfo( 'name' ),
            'siteDescription' => $body_design ? '' : get_bloginfo( 'description' ),
            'logoUrl' => $body_design ? '' : ( (int) get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ) : get_site_icon_url( 96 ) ),
            'menus' => array_map( static function ( $menu ) {
                return array( 'id' => $menu->term_id, 'name' => $menu->name );
            }, $body_design ? array() : wp_get_nav_menus() ),
        ) ) . ';', 'before' );
    }

    public static function render( $part = 'header', $body_design = null ) {
        $body = is_array($body_design) && !empty($body_design['id']);
        $part = $body ? 'body' : ( self::valid_part( $part ) ? $part : 'header' );
        $complement = self::is_complement( $part );
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view choice.
        $market = isset( $_GET['market'] ) && is_string( $_GET['market'] ) ? self::market( sanitize_text_field( wp_unslash( $_GET['market'] ) ) ) : 'ES';
        if ($body) {
            $markets = TCT_Designs::countries($body_design['countries']);
            if (!$markets) { wp_die(esc_html__('Mercado o sección no válidos.', 'taxocommerce-templates')); }
            $market = in_array($market,$markets,true) ? $market : $markets[0];
            $publication = array('revision'=>hash('sha256',wp_json_encode(TaxoCommerce_Templates_Body_Editor::pair($body_design,$market))));
            $body_publication = TCT_Body_Publication::state($body_design,$market);
            $body_can_publish = TCT_Body_Publication::supports($body_design);
            $integration = array('automatic_theme_header'=>true);
        } else {
            $publication = TCT_Header_Publication::state( $market, $part );
            $integration = $complement ? array( 'automatic_theme_header' => true ) : TCT_Header_Frontend::integration_status( $part );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only result of the guarded POST operation.
        $notice = isset( $_GET['tct_' . $part . '_notice'] ) && is_string( $_GET['tct_' . $part . '_notice'] ) ? sanitize_key( wp_unslash( $_GET['tct_' . $part . '_notice'] ) ) : '';
        $notices = array(
            'save' => 'footer' === $part ? __( 'Borrador del pie de página guardado.', 'taxocommerce-templates' ) : __( 'Borrador de cabecera guardado.', 'taxocommerce-templates' ),
            'publish' => 'footer' === $part ? __( 'Pie de página publicado para este mercado. Se aplica con las políticas de Templates activadas.', 'taxocommerce-templates' ) : __( 'Cabecera publicada para este mercado. Se aplica con las políticas de Templates activadas.', 'taxocommerce-templates' ),
            'restore' => 'footer' === $part ? __( 'Pie de página anterior recuperado. El borrador guardado se conserva.', 'taxocommerce-templates' ) : __( 'Cabecera anterior recuperada. El borrador guardado se conserva.', 'taxocommerce-templates' ),
            'disable' => 'footer' === $part ? __( 'Pie de página desactivado. Se utiliza de nuevo el pie anterior de la web.', 'taxocommerce-templates' ) : __( 'Publicación desactivada. Se utiliza de nuevo la cabecera anterior de la web.', 'taxocommerce-templates' ),
        );
        if ( $complement ) {
            $notices = array( 'save' => __( 'Borrador guardado.', 'taxocommerce-templates' ), 'publish' => __( 'Complemento publicado.', 'taxocommerce-templates' ), 'restore' => __( 'Publicación anterior recuperada.', 'taxocommerce-templates' ), 'disable' => __( 'Complemento desactivado.', 'taxocommerce-templates' ) );
        }
        ?>
        <div class="tct-header-editor wrap">
            <?php if ($body) : ?>
                <p><a href="<?php echo esc_url(TCT_Request_Admin::admin_url('designer',array('tct_design'=>$body_design['id'],'market'=>$market))); ?>">&larr; <?php esc_html_e('Diseñador de plantillas','taxocommerce-templates'); ?></a></p>
                <h2><?php esc_html_e('Cuerpo de la plantilla','taxocommerce-templates'); ?> · <?php echo esc_html($body_design['name']); ?></h2>
                <p><?php esc_html_e('Piloto: edita un cuerpo independiente por plantilla, país y dispositivo. El borrador no modifica la web.','taxocommerce-templates'); ?></p>
                <?php if ($body_can_publish) : ?>
                    <p id="tct-header-publication-status" role="status" aria-live="polite"></p>
                    <?php if (in_array($notice,array('save','publish','restore','disable'),true)) : ?><div class="notice notice-success inline"><p><?php esc_html_e('Configuración guardada.','taxocommerce-templates'); ?></p></div><?php endif; ?>
                <?php else : ?><p><?php esc_html_e('La publicación del cuerpo está disponible inicialmente para la portada estática con el PHP FRONT integrado.','taxocommerce-templates'); ?></p><?php endif; ?>
            <?php else : ?>
            <h2><?php echo esc_html( $complement ? TCT_Complements::labels()[ substr( $part, 11 ) ] : ( 'footer' === $part ? __( 'Diseñador del pie de página', 'taxocommerce-templates' ) : __( 'Diseñador de cabecera', 'taxocommerce-templates' ) ) ); ?></h2>
            <p><?php echo esc_html( $complement ? __( 'Diseña un complemento reutilizable. Publicar solo habilita su uso cuando se inserta en una plantilla.', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Diseña el pie de página con los mismos bloques que la cabecera. Guardar borrador no cambia el pie público hasta que pulses Publicar.', 'taxocommerce-templates' ) : __( 'Diseña la cabecera, revisa su vista previa y publica cuando esté preparada. Guardar borrador permite seguir editando sin cambiar la publicación actual.', 'taxocommerce-templates' ) ) ); ?></p>
            <?php if ( isset( $notices[ $notice ] ) ) : ?><div class="notice notice-success inline"><p><?php echo esc_html( $notices[ $notice ] ); ?></p></div><?php endif; ?>
            <?php if ( ! TaxoCommerce_Templates::policies_enabled() ) : ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html( 'footer' === $part ? __( 'Las políticas están suspendidas. Puedes preparar y publicar el pie, pero la web seguirá usando el anterior hasta activar Templates.', 'taxocommerce-templates' ) : __( 'La aplicación de políticas está suspendida. Puedes preparar y publicar la composición, pero la web seguirá usando su cabecera anterior hasta activar el interruptor de Templates.', 'taxocommerce-templates' ) ); ?></p></div>
            <?php endif; ?>
            <?php if ( empty( $integration['automatic_theme_header'] ) ) : ?>
                <p class="description"><?php echo esc_html( 'footer' === $part ? __( 'En otros temas clásicos, coloca [taxocommerce_footer] en el área de pie de página del tema. GeneratePress, Storefront y las partes de pie de los temas de bloques disponen de integración automática.', 'taxocommerce-templates' ) : __( 'La publicación se integra con las plantillas de Templates. En otros temas clásicos, coloca [taxocommerce_header] en el área de cabecera mediante las herramientas del tema. GeneratePress, Storefront y las partes de cabecera de los temas de bloques disponen de integración automática.', 'taxocommerce-templates' ) ); ?></p>
            <?php endif; ?>
            <p id="tct-header-publication-status" role="status" aria-live="polite"></p>
            <?php endif; ?>
            <form id="tct-header-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tct_' . $part . '_save' ); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr( 'tct_' . $part . '_save' ); ?>">
                <?php if ($body) : ?><input type="hidden" name="design_id" value="<?php echo esc_attr($body_design['id']); ?>"><input type="hidden" name="body_publication_revision" id="tct-body-publication-revision" value="<?php echo esc_attr($body_publication['revision']); ?>"><?php endif; ?>
                <input type="hidden" name="header_json" id="tct-header-json">
                <input type="hidden" name="header_revision" id="tct-header-revision" value="<?php echo esc_attr( $publication['revision'] ); ?>">
                <div class="tct-header-toolbar">
                    <label><?php esc_html_e( 'Mercado', 'taxocommerce-templates' ); ?>
                        <select id="tct-header-market" name="market">
                            <?php foreach ( array( 'ES' => __( 'España', 'taxocommerce-templates' ), 'US' => __( 'Estados Unidos', 'taxocommerce-templates' ), 'DE' => __( 'Alemania', 'taxocommerce-templates' ), 'NL' => __( 'Países Bajos', 'taxocommerce-templates' ), 'FR' => __( 'Francia', 'taxocommerce-templates' ) ) as $code => $name ) : ?>
                                <?php if ($body && !in_array($code,$markets,true)) { continue; } ?>
                                <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $market, $code ); ?>><?php echo esc_html( $name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="tct-header-devices" role="group" aria-label="<?php esc_attr_e( 'Dispositivo', 'taxocommerce-templates' ); ?>">
                        <button class="button button-primary" type="button" data-device="desktop"><?php esc_html_e( 'Ordenador', 'taxocommerce-templates' ); ?></button>
                        <button class="button" type="button" data-device="mobile"><?php esc_html_e( 'Móvil', 'taxocommerce-templates' ); ?></button>
                    </div>
                </div>
                <?php if ( 'complement_preferences' === $part ) : ?>
                    <p><label><input id="tct-preferences-approved" type="checkbox"> <?php esc_html_e( 'Activar memoria comercial: he actualizado la política de cookies y renovado el consentimiento de preferencias cuando corresponde.', 'taxocommerce-templates' ); ?></label></p>
                <?php endif; ?>
                <div class="tct-header-workspace">
                    <section class="tct-header-controls" aria-label="<?php esc_attr_e( 'Elementos y configuración', 'taxocommerce-templates' ); ?>">
                        <h3><?php esc_html_e( 'Estructura y colores', 'taxocommerce-templates' ); ?></h3>
                        <label><?php esc_html_e( 'Número de columnas', 'taxocommerce-templates' ); ?>
                            <select id="tct-header-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select>
                        </label>
                        <div id="tct-header-widths"></div>
                        <h3><?php esc_html_e( 'Segunda fila', 'taxocommerce-templates' ); ?></h3>
                        <label class="tct-header-check"><input id="tct-header-second-row" type="checkbox"><?php echo esc_html( ($complement || $body) ? __( 'Mostrar una segunda fila', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Mostrar una segunda fila en el pie de página', 'taxocommerce-templates' ) : __( 'Mostrar una segunda fila bajo la cabecera', 'taxocommerce-templates' ) ) ); ?></label>
                        <div id="tct-header-second-settings">
                            <label><?php esc_html_e( 'Columnas de la segunda fila', 'taxocommerce-templates' ); ?>
                                <select id="tct-header-second-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select>
                            </label>
                            <div id="tct-header-second-widths"></div>
                            <label class="tct-header-check"><input id="tct-header-separator" type="checkbox"><?php esc_html_e( 'Mostrar separador horizontal entre filas', 'taxocommerce-templates' ); ?></label>
                            <label><?php esc_html_e( 'Color del separador', 'taxocommerce-templates' ); ?>
                                <input id="tct-header-separator-color" type="color" value="#ffffff">
                            </label>
                        </div>
                        <?php if ($body) : ?><div id="tct-body-extra-rows"></div><?php endif; ?>
                        <label><?php esc_html_e( 'Paleta', 'taxocommerce-templates' ); ?>
                            <select id="tct-header-palette">
                                <option value="blue"><?php esc_html_e( 'Azul profesional', 'taxocommerce-templates' ); ?></option><option value="red"><?php esc_html_e( 'Rojo comercial', 'taxocommerce-templates' ); ?></option>
                                <option value="green"><?php esc_html_e( 'Verde natural', 'taxocommerce-templates' ); ?></option><option value="brown"><?php esc_html_e( 'Marrón cálido', 'taxocommerce-templates' ); ?></option>
                                <option value="neutral"><?php esc_html_e( 'Gris elegante', 'taxocommerce-templates' ); ?></option><option value="violet"><?php esc_html_e( 'Violeta moderno', 'taxocommerce-templates' ); ?></option><option value="white"><?php esc_html_e( 'Blanco limpio', 'taxocommerce-templates' ); ?></option>
                            </select>
                        </label>
                        <h3><?php esc_html_e( 'Añadir bloques', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-library" class="tct-header-library"></div>
                        <h3><?php esc_html_e( 'Editar bloque', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-inspector"><p><?php esc_html_e( 'Selecciona un bloque para configurarlo.', 'taxocommerce-templates' ); ?></p></div>
                    </section>
                    <section class="tct-header-canvas">
                        <h3><?php esc_html_e( 'Composición', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-blocks"></div>
                        <h3><?php esc_html_e( 'Vista previa del borrador', 'taxocommerce-templates' ); ?></h3>
                        <?php if ($body) : ?>
                            <p class="description"><?php esc_html_e('Vista previa de estructura; el contenido real depende del contexto y de las fuentes disponibles.','taxocommerce-templates'); ?></p>
                            <div id="tct-body-preview" class="tct-body-preview"></div>
                        <?php else : ?>
                        <div id="tct-header-preview"><iframe id="tct-header-live-preview" sandbox="" title="<?php echo esc_attr( $complement ? __( 'Vista previa del complemento', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Vista previa del pie de página', 'taxocommerce-templates' ) : __( 'Vista previa de cabecera', 'taxocommerce-templates' ) ) ); ?>"></iframe></div>
                        <?php endif; ?>
                    </section>
                </div>
                <?php if ($body) : ?>
                    <p class="submit"><button class="button button-secondary" type="submit" name="header_operation" value="save"><?php esc_html_e('Guardar borrador','taxocommerce-templates'); ?></button>
                    <?php if ($body_can_publish) : ?><button class="button button-primary" type="submit" name="header_operation" value="publish"><?php esc_html_e('Publicar cuerpo','taxocommerce-templates'); ?></button><?php endif; ?></p>
                <?php else : ?>
                <p class="tct-front-notice"><?php echo esc_html( __( 'Publicar aplica las variantes de ordenador y móvil del mercado seleccionado en esta instalación. Se conserva la publicación anterior para recuperarla. La vista previa muestra el diseño con los datos actuales del sitio; enlaces y formularios se prueban en la web.', 'taxocommerce-templates' ) ); ?></p>
                <p class="submit">
                    <button class="button" type="submit" name="header_operation" value="save"><?php echo esc_html( $complement ? __( 'Guardar borrador', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Guardar borrador del pie', 'taxocommerce-templates' ) : __( 'Guardar borrador de cabecera', 'taxocommerce-templates' ) ) ); ?></button>
                    <button class="button button-primary" type="submit" name="header_operation" value="publish"><?php echo esc_html( $complement ? __( 'Publicar complemento', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Publicar pie de página', 'taxocommerce-templates' ) : __( 'Publicar cabecera', 'taxocommerce-templates' ) ) ); ?></button>
                </p>
                <?php endif; ?>
            </form>
            <?php if ($body && $body_can_publish) : ?>
            <form id="tct-header-publication-actions" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('tct_body_save'); ?>
                <input type="hidden" name="action" value="tct_body_save"><input type="hidden" name="design_id" value="<?php echo esc_attr($body_design['id']); ?>">
                <input type="hidden" name="market" id="tct-header-published-market" value="<?php echo esc_attr($market); ?>">
                <input type="hidden" name="body_publication_revision" id="tct-body-action-revision" value="<?php echo esc_attr($body_publication['revision']); ?>">
                <button id="tct-header-restore" class="button" type="submit" name="header_operation" value="restore"><?php esc_html_e('Recuperar composición anterior','taxocommerce-templates'); ?></button>
                <button id="tct-header-disable" class="button" type="submit" name="header_operation" value="disable"><?php esc_html_e('Desactivar composición publicada','taxocommerce-templates'); ?></button>
            </form>
            <?php endif; ?>
            <?php if (!$body) : ?>
            <form id="tct-header-publication-actions" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tct_' . $part . '_publication' ); ?>
                <input type="hidden" name="action" value="<?php echo esc_attr( 'tct_' . $part . '_publication' ); ?>">
                <input type="hidden" name="market" id="tct-header-published-market" value="<?php echo esc_attr( $market ); ?>">
                <input type="hidden" name="header_revision" id="tct-header-published-revision" value="<?php echo esc_attr( $publication['revision'] ); ?>">
                <button id="tct-header-restore" class="button" type="submit" name="header_operation" value="restore" <?php echo $publication['has_previous'] ? '' : 'hidden'; ?>><?php echo esc_html( $complement ? __( 'Recuperar complemento anterior', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Recuperar pie anterior', 'taxocommerce-templates' ) : __( 'Recuperar cabecera anterior', 'taxocommerce-templates' ) ) ); ?></button>
                <button id="tct-header-disable" class="button" type="submit" name="header_operation" value="disable" <?php echo $publication['current'] ? '' : 'hidden'; ?>><?php echo esc_html( $complement ? __( 'Desactivar complemento publicado', 'taxocommerce-templates' ) : ( 'footer' === $part ? __( 'Desactivar pie publicado', 'taxocommerce-templates' ) : __( 'Desactivar cabecera publicada', 'taxocommerce-templates' ) ) ); ?></button>
            </form>
            <section id="tct-header-audit" aria-labelledby="tct-header-audit-title">
                <h3 id="tct-header-audit-title"><?php esc_html_e( 'Definición para auditoría externa', 'taxocommerce-templates' ); ?></h3>
                <p><?php echo esc_html( 'footer' === $part ? __( 'El JSON describe el pie del borrador y el HTML corresponde al mismo renderizador que muestra el pie publicado. Puedes copiar o descargar ambos para una auditoría externa. No se envían a terceros.', 'taxocommerce-templates' ) : __( 'El JSON describe la estructura y configuración del borrador; el HTML muestra el resultado del mismo renderizador que utiliza la cabecera publicada. Puedes copiarlos o descargarlos para revisarlos fuera de WordPress. Estos campos son de solo lectura y no envían información a terceros.', 'taxocommerce-templates' ) ); ?></p>
                <p id="tct-header-audit-status" role="status" aria-live="polite"></p>
                <p><button id="tct-header-audit-refresh" class="button" type="button"><?php esc_html_e( 'Actualizar vista previa y auditoría', 'taxocommerce-templates' ); ?></button></p>
                <label for="tct-header-audit-json"><?php esc_html_e( 'JSON de la composición', 'taxocommerce-templates' ); ?></label>
                <textarea id="tct-header-audit-json" readonly rows="14" spellcheck="false"></textarea>
                <p><button class="button" type="button" data-tct-audit-copy="json"><?php esc_html_e( 'Copiar JSON', 'taxocommerce-templates' ); ?></button> <button class="button" type="button" data-tct-audit-download="json"><?php esc_html_e( 'Descargar JSON', 'taxocommerce-templates' ); ?></button></p>
                <label for="tct-header-audit-html"><?php esc_html_e( 'HTML generado', 'taxocommerce-templates' ); ?></label>
                <textarea id="tct-header-audit-html" readonly rows="14" spellcheck="false"></textarea>
                <p><button class="button" type="button" data-tct-audit-copy="html"><?php esc_html_e( 'Copiar HTML', 'taxocommerce-templates' ); ?></button> <button class="button" type="button" data-tct-audit-download="html"><?php esc_html_e( 'Descargar HTML', 'taxocommerce-templates' ); ?></button></p>
                <p id="tct-header-audit-copy-status" role="status" aria-live="polite"></p>
            </section>
            <?php else : ?>
            <section id="tct-header-audit" aria-labelledby="tct-header-audit-title">
                <h3 id="tct-header-audit-title"><?php esc_html_e('JSON de la composición','taxocommerce-templates'); ?></h3>
                <textarea id="tct-header-audit-json" readonly rows="12" spellcheck="false" class="large-text"></textarea>
                <p><button class="button" type="button" data-tct-audit-copy="json"><?php esc_html_e('Copiar JSON','taxocommerce-templates'); ?></button> <button class="button" type="button" data-tct-audit-download="json"><?php esc_html_e('Descargar JSON','taxocommerce-templates'); ?></button></p>
                <p id="tct-header-audit-copy-status" role="status" aria-live="polite"></p>
            </section>
            <?php endif; ?>
            <?php TCT_Template_Exchange::controls($body); ?>
        </div>
        <?php
    }
}

