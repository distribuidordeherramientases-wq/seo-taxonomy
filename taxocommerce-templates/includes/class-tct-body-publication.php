<?php
/**
 * Explicit, reversible body snapshots. Only the native FRONT adapter is
 * enabled; specialized PHP templates keep their existing public behavior.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Body_Publication {
    const PREFIX = 'tct_body_publication_v1_';

    public static function supports( $design ) {
        return is_array( $design ) && 'front_page' === ( $design['route'] ?? '' ) && in_array( $design['file'] ?? '', array( 'template-front.php', 'template-front-desktop.php', 'template-front-mobile.php' ), true );
    }

    private static function key( $design, $market ) {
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
        $new = array( 'current' => $next, 'previous' => $state['current'], 'has_previous' => true, 'revision' => wp_generate_uuid4() );
        if ( ! TCT_Header_Publication::compare_and_swap( $key, $raw, $new ) ) {
            return new WP_Error( 'tct_body_write', __( 'No se pudo guardar la configuración.', 'taxocommerce-templates' ) );
        }
        do_action( 'taxocommerce_templates_body_publication_changed', $design['id'], $market, $operation );
        return true;
    }

    /** Only the explicitly resolved design can replace a static public front. */
    public static function front_layout( $device ) {
        if ( ! TCT_Header_Frontend::is_frontend() || ! is_front_page() || is_preview() || 'front_page' !== ( $GLOBALS['tct_template_route'] ?? '' ) ) { return null; }
        $id = get_queried_object_id();
        if ( ! $id || 'page' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) { return null; }
        $design = TCT_Designs::get( $GLOBALS['tct_template_design_id'] ?? '' );
        $market = $GLOBALS['tct_template_country'] ?? '';
        if ( ! self::supports( $design ) || empty( $design['active'] ) || ! in_array( $market, TCT_Designs::countries( $design['countries'] ), true ) ) { return null; }
        $state = self::state( $design, $market );
        return $state['current'][ $device ] ?? null;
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
        } elseif ( 'body_children' === $block['type'] ) {
            foreach ( get_pages( array( 'parent' => $id, 'number' => 48, 'post_status' => 'publish', 'sort_column' => 'menu_order,post_title' ) ) as $page ) {
                if ( '' !== (string) $page->post_password || ! self::in_market( $page->ID, 'page', $market ) ) { continue; }
                $cards[] = self::card( get_permalink( $page ), get_the_title( $page ), get_the_post_thumbnail( $page, 'thumbnail' ), ! empty( $block['collection_summary'] ) ? wp_strip_all_tags( $page->post_excerpt ) : '' );
                if ( count( $cards ) >= $limit ) { break; }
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
                return '<' . $tag . ' class="tct-header-title">' . esc_html( get_the_title( $id ) ) . '</' . $tag . '>';
            case 'body_image':
                return get_the_post_thumbnail( $id, 'large', array( 'class' => 'tct-header-image' ) );
            case 'body_excerpt':
                return wpautop( esc_html( get_post_field( 'post_excerpt', $id ) ) );
            case 'body_content':
                // Native WordPress editorial rendering, including registered page blocks and shortcodes.
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core content filter, not a plugin-defined hook.
                return (string) apply_filters( 'the_content', get_post_field( 'post_content', $id ) );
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
    public static function render( $layout, $device, $id, $market ) {
        $layout = TaxoCommerce_Templates_Body_Editor::normalize( $layout, 'front_page', $device );
        $colors = TCT_Header_Renderer::palette( $layout['palette'] );
        $html = '<main class="tct-site-header tct-body-public"><div class="tct-header-layout" style="--tct-header-bg:' . esc_attr( $colors['background'] ) . ';--tct-header-fg:' . esc_attr( $colors['foreground'] ) . '">';
        $rows = array( $layout['columns'] );
        if ( $layout['second_row'] ) { $rows = array_merge( $rows, array( $layout['second_columns'] ), $layout['extra_rows'] ); }
        $types = TaxoCommerce_Templates_Body_Editor::types( 'front_page' );
        $has_content = false;
        foreach ( $rows as $row => $columns ) {
            if ( $row && $layout['separator_enabled'] ) { $html .= '<div class="tct-header-divider" aria-hidden="true" style="border-color:' . esc_attr( $layout['separator_color'] ) . '"></div>'; }
            $html .= '<div class="tct-header-row">';
            foreach ( $columns as $column => $width ) {
                $html .= '<div class="tct-header-column" style="--tct-header-column:' . esc_attr( (string) $width ) . '">';
                foreach ( $layout['blocks'] as $block ) {
                    if ( ! $block['enabled'] || $row !== $block['row'] || $column !== $block['column'] ) { continue; }
                    $content = self::block( $block, $id, $market );
                    if ( '' === $content ) { continue; }
                    $has_content = $has_content || 'spacer' !== $block['type'];
                    $style = TCT_Style_Model::css_declarations( $block['style'], $types[ $block['type'] ] );
                    $kind = 'body_image' === $block['type'] ? 'image' : $block['type'];
                    $html .= '<div class="tct-header-item tct-header-item--' . esc_attr( $kind ) . '" data-block="' . esc_attr( $block['id'] ) . '" style="' . esc_attr( $style ) . '">' . $content . '</div>';
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        return $has_content ? $html . '</div></main>' : '';
    }
}
