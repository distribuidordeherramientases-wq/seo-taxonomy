<?php
/**
 * Shared, escaped HTML for published headers and their audit previews.
 *
 * @package TaxoCommerceTemplates
 */

defined( 'ABSPATH' ) || exit;

final class TCT_Header_Renderer {
    /**
     * Render both device layouts; CSS selects the visible one without varying caches.
     *
     * @param array  $layouts Desktop and mobile compositions.
     * @param string $market  Market code.
     * @param string $wrapper Only div is accepted inside a theme header; otherwise header.
     * @return string
     */
    public static function render_pair( $layouts, $market, $wrapper = 'header', $part = 'header' ) {
        if ( ! is_array( $layouts ) || ! isset( $layouts['desktop'], $layouts['mobile'] ) ) {
            return '';
        }
        $market = TCT_Header_Editor::market( $market );
        $part = TCT_Header_Editor::valid_part( $part ) ? $part : 'header';
        $complement = TCT_Header_Editor::is_complement( $part );
        $tag = $complement || 'div' === $wrapper ? 'div' : $part;
        $class = $complement ? 'tct-site-header tct-site-complement' : ( 'footer' === $part ? 'tct-site-header tct-site-footer' : 'tct-site-header' );
        $desktop = self::render( $layouts['desktop'], $market, 'desktop', $part );
        $mobile = self::render( $layouts['mobile'], $market, 'mobile', $part );
        if ( $complement && '' === $desktop && '' === $mobile ) { return ''; }
        $hidden = 'complement_preferences' === $part && ! is_admin() ? ' hidden data-tct-preference-wrapper' : '';
        return '<' . $tag . ' class="' . esc_attr( $class ) . '" data-market="' . esc_attr( $market ) . '"' . $hidden . '>'
            . $desktop . $mobile . '</' . $tag . '>';
    }

    /**
     * Render a normalized layout without printing or changing its saved state.
     *
     * @param array  $layout Composition.
     * @param string $market Market code.
     * @param string $device Desktop or mobile.
     * @return string
     */
    public static function render( $layout, $market, $device, $part = 'header' ) {
        $layout = TCT_Header_Editor::normalize( is_array( $layout ) ? $layout : TCT_Header_Editor::defaults( $part ), $part );
        $market = TCT_Header_Editor::market( $market );
        $device = 'mobile' === $device ? 'mobile' : 'desktop';
        $colors = self::palette( $layout['palette'] );
        $style  = '--tct-header-bg:' . $colors['background'] . ';--tct-header-fg:' . $colors['foreground'] . ';';
        $html   = '<div class="tct-header-layout tct-header-layout--' . esc_attr( $device ) . '" style="' . esc_attr( $style ) . '">';
        $has_collection = false;
        $has_data = false;
        $has_content = false;
        $rows   = array( $layout['columns'] );
        if ( $layout['second_row'] ) {
            $rows[] = $layout['second_columns'];
        }
        foreach ( $rows as $row_number => $columns ) {
            if ( 1 === $row_number && $layout['separator_enabled'] ) {
                $html .= '<div class="tct-header-divider" aria-hidden="true" style="border-color:' . esc_attr( $layout['separator_color'] ) . '"></div>';
            }
            $html .= '<div class="tct-header-row">';
            foreach ( $columns as $column_number => $width ) {
                $html .= '<div class="tct-header-column" style="--tct-header-column:' . esc_attr( (string) $width ) . '">';
                foreach ( $layout['blocks'] as $index => $block ) {
                    if ( ! $block['enabled'] || $block['row'] !== $row_number || $block['column'] !== $column_number ) {
                        continue;
                    }
                    // The position avoids collisions even if legacy IDs truncate identically.
                    $prefix  = 'tct-' . $part . '-' . strtolower( $market ) . '-' . $device . '-' . $index;
                    if ( 'collection' === $block['type'] && TCT_Header_Editor::is_complement( $part ) ) {
                        $has_collection = true;
                        $content = TCT_Complements::collection( $part, $block, $market, $device );
                        $has_data = $has_data || '' !== $content;
                    } else {
                        $content = self::block( $block, $market, $prefix );
                    }
                    if ( '' !== $content ) {
                        $has_content = true;
                        $declarations = TCT_Style_Model::css_declarations( $block['style'] ?? array(), $block['type'] );
                        $style_attr = '' !== $declarations ? ' style="' . esc_attr( $declarations ) . '"' : '';
                        $html .= '<div class="tct-header-item tct-header-item--' . esc_attr( $block['type'] ) . '" data-block="' . esc_attr( $block['id'] ) . '"' . $style_attr . '>' . $content . '</div>';
                    }
                }
                $html .= '</div>';
            }
            $html .= '</div>';
        }
        if ( TCT_Header_Editor::is_complement( $part ) && ( ! $has_content || ( $has_collection && ! $has_data ) ) ) { return ''; }
        return $html . '</div>';
    }

    /**
     * Calculate readable foreground colors for the fixed palette.
     *
     * @param string $name Palette name.
     * @return array
     */
    public static function palette( $name ) {
        $backgrounds = array(
            'blue' => '#173b72', 'red' => '#8f2638', 'green' => '#245a47',
            'brown' => '#65432b', 'neutral' => '#242b34', 'violet' => '#52358a',
            'white' => '#ffffff',
        );
        $background = $backgrounds[ $name ] ?? $backgrounds['blue'];
        $channels   = array();
        foreach ( array( 1, 3, 5 ) as $offset ) {
            $channel    = hexdec( substr( $background, $offset, 2 ) ) / 255;
            $channels[] = $channel <= 0.04045 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
        }
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        $black     = ( $luminance + 0.05 ) / 0.05;
        $white     = 1.05 / ( $luminance + 0.05 );
        return array(
            'background' => $background,
            'foreground' => $black >= $white ? '#000000' : '#ffffff',
            'contrast'   => round( max( $black, $white ), 2 ),
        );
    }

    /** Render one allowlisted block using WordPress/WooCommerce APIs. */
    private static function block( $block, $market, $prefix ) {
        $text = $block['text'];
        $url  = self::url( $block['url'] );
        switch ( $block['type'] ) {
            case 'logo':
                $label = '' !== $text ? $text : get_bloginfo( 'name' );
                $id    = $block['image_id'] ? $block['image_id'] : absint( get_theme_mod( 'custom_logo' ) );
                $image = self::image( $id, $label, 'tct-header-logo' );
                return self::link( $url ? $url : self::home( $market ), $image ? $image : '<strong>' . esc_html( $label ) . '</strong>', 'tct-header-brand' );
            case 'title':
                $tag = self::semantic_tag( $block, 'strong' );
                return '<' . $tag . ' class="tct-header-title">' . esc_html( '' !== $text ? $text : get_bloginfo( 'name' ) ) . '</' . $tag . '>';
            case 'tagline':
                $tag = self::semantic_tag( $block, 'span' );
                return '<' . $tag . ' class="tct-header-tagline">' . esc_html( '' !== $text ? $text : get_bloginfo( 'description' ) ) . '</' . $tag . '>';
            case 'image':
                $image = self::image( $block['image_id'], $text, 'tct-header-image' );
                return $image ? self::link( $url, $image, 'tct-header-image-link' ) : '';
            case 'menu':
                return self::menu( $text, $prefix );
            case 'copyright':
                return '<span class="tct-header-copyright">&copy; ' . esc_html( wp_date( 'Y' ) ) . ' ' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
            case 'search':
                return self::search( $market, $prefix );
            case 'shortcode':
                return TCT_Header_Shortcodes::render( $text );
            case 'button':
                return self::button( $block );
            case 'links':
                return self::link( $url, '<span class="tct-header-text">' . esc_html( $text ) . '</span>', 'tct-header-text-link' );
            case 'text':
                $tag = self::semantic_tag( $block, 'span' );
                return self::link( $url, '<' . $tag . ' class="tct-header-text">' . esc_html( $text ) . '</' . $tag . '>', 'tct-header-text-link' );
            case 'phone':
                $number = preg_replace( '/[\s().\-]/u', '', $text );
                $target = is_string( $number ) && preg_match( '/^\+?[0-9]{3,20}$/D', $number ) ? 'tel:' . $number : '';
                return self::link( $target, esc_html( $text ), 'tct-header-contact' );
            case 'email':
                $email = sanitize_email( $text );
                return self::link( $email && is_email( $email ) && $email === $text ? 'mailto:' . $email : '', esc_html( $text ), 'tct-header-contact' );
            case 'cart':
                return function_exists( 'wc_get_cart_url' ) ? self::link( self::url( wc_get_cart_url() ), esc_html__( 'Carrito', 'taxocommerce-templates' ), 'tct-header-cart' ) : '';
            case 'account':
                $account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
                return self::link( self::url( $account ), esc_html__( 'Mi cuenta', 'taxocommerce-templates' ), 'tct-header-account' );
            case 'spacer':
                return '<span class="tct-header-spacer" aria-hidden="true"></span>';
        }
        return '';
    }

    /** Semantic headings are explicitly selected for this ID; never inferred from type. */
    private static function semantic_tag( $block, $default ) {
        $style = TCT_Style_Model::sanitize_block_style( $block['style'] ?? array(), $block['type'] );
        $tag = $style['text_tag'] ?? 'default';
        return in_array( $tag, array( 'h1', 'h2', 'h3', 'p', 'span' ), true ) ? $tag : $default;
    }

    /** Resolve a neutral home URL; multilingual plugins can filter their own route. */
    private static function home( $market ) {
        $url = apply_filters( 'taxocommerce_templates_header_home_url', home_url( '/' ), $market );
        return self::url( is_string( $url ) ? $url : home_url( '/' ) );
    }

    /** Allow only navigational and contact schemes, never script/data/file URLs. */
    private static function url( $url ) {
        return is_string( $url ) ? esc_url( $url, array( 'http', 'https', 'mailto', 'tel' ) ) : '';
    }

    /** Wrap already escaped markup in a link, or leave non-linked content readable. */
    private static function link( $url, $content, $class, $label = '' ) {
        $url = self::url( $url );
        $attributes = ' class="' . esc_attr( $class ) . '"';
        if ( '' !== $label ) {
            $attributes .= ' aria-label="' . esc_attr( $label ) . '"';
            if ( ! $url ) {
                $attributes .= ' role="img"';
            }
        }
        return $url ? '<a' . $attributes . ' href="' . $url . '">' . $content . '</a>' : '<span' . $attributes . '>' . $content . '</span>';
    }

    /** Attachment HTML is generated and escaped by WordPress, not supplied by drafts. */
    private static function image( $id, $alt, $class ) {
        $id = absint( $id );
        if ( ! $id || 'attachment' !== get_post_type( $id ) || ! wp_attachment_is_image( $id ) ) {
            return '';
        }
        return (string) wp_get_attachment_image( $id, 'medium', false, array( 'alt' => $alt, 'class' => $class, 'decoding' => 'async' ) );
    }

    /** Native menus with a deterministic fallback and no duplicate per-device IDs. */
    private static function menu( $selected, $prefix ) {
        $menu = absint( $selected );
        if ( $menu && ! wp_get_nav_menu_object( $menu ) ) {
            return '';
        }
        if ( ! $menu ) {
            foreach ( (array) get_nav_menu_locations() as $assigned ) {
                if ( $assigned && wp_get_nav_menu_object( $assigned ) ) {
                    $menu = absint( $assigned );
                    break;
                }
            }
        }
        if ( ! $menu ) {
            return '';
        }
        $menu_id = $prefix . '-menu';
        $unique_id = static function ( $id, $item, $args ) use ( $menu_id ) {
            return isset( $args->menu_id ) && $menu_id === $args->menu_id
                ? $menu_id . '-item-' . absint( $item->ID ) : $id;
        };
        add_filter( 'nav_menu_item_id', $unique_id, 10, 3 );
        try {
            $html = wp_nav_menu( array(
                'menu' => $menu,
                'menu_id' => $menu_id,
                'menu_class' => 'tct-header-menu',
                'container' => false,
                'fallback_cb' => false,
                'echo' => false,
                'item_spacing' => 'discard',
            ) );
        } finally {
            remove_filter( 'nav_menu_item_id', $unique_id, 10 );
        }
        return is_string( $html ) && '' !== $html
            ? '<nav class="tct-header-navigation" aria-label="' . esc_attr__( 'Navegación de la cabecera', 'taxocommerce-templates' ) . '">' . $html . '</nav>' : '';
    }

    /** Real WordPress search; product scope is added only when WooCommerce exists. */
    private static function search( $market, $prefix ) {
        $products = function_exists( 'wc_get_product' );
        $label = $products ? __( 'Buscar productos', 'taxocommerce-templates' ) : __( 'Buscar', 'taxocommerce-templates' );
        $id = $prefix . '-search';
        $html = '<form class="tct-header-search" role="search" method="get" action="' . self::home( $market ) . '">'
            . '<label class="tct-header-sr-only" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
            . '<input id="' . esc_attr( $id ) . '" type="search" name="s" value="' . esc_attr( get_search_query( false ) ) . '" placeholder="' . esc_attr( $label ) . '">';
        if ( $products ) {
            $html .= '<input type="hidden" name="post_type" value="product">';
        }
        return $html . '<button type="submit">' . esc_html__( 'Buscar', 'taxocommerce-templates' ) . '</button></form>';
    }

    /** Five button styles sharing the same safe link and attachment rendering. */
    private static function button( $block ) {
        $style   = $block['button_style'];
        $has_text = in_array( $style, array( 'text', 'icon_text', 'image_text' ), true );
        $labels = array(
            'phone' => __( 'Teléfono', 'taxocommerce-templates' ),
            'email' => __( 'Correo electrónico', 'taxocommerce-templates' ),
            'whatsapp' => __( 'WhatsApp', 'taxocommerce-templates' ),
            'globe' => __( 'Web', 'taxocommerce-templates' ),
            'flag_es' => __( 'España', 'taxocommerce-templates' ),
            'flag_fr' => __( 'Francia', 'taxocommerce-templates' ),
            'flag_de' => __( 'Alemania', 'taxocommerce-templates' ),
            'flag_nl' => __( 'Países Bajos', 'taxocommerce-templates' ),
            'flag_us' => __( 'Estados Unidos', 'taxocommerce-templates' ),
        );
        $label = '' !== $block['text'] ? $block['text'] : ( $labels[ $block['icon'] ] ?? __( 'Botón', 'taxocommerce-templates' ) );
        if ( ! in_array( $style, array( 'icon', 'icon_text' ), true ) && '' === $block['text'] ) {
            $label = __( 'Botón', 'taxocommerce-templates' );
        }
        $content = '';
        if ( in_array( $style, array( 'icon', 'icon_text' ), true ) ) {
            $content .= self::icon( $block['icon'] );
        }
        if ( in_array( $style, array( 'image', 'image_text' ), true ) ) {
            $content .= self::image( $block['image_id'], '', 'tct-header-button-image' );
        }
        if ( $has_text || '' === $content ) {
            $content .= '<span>' . esc_html( $label ) . '</span>';
        }
        return self::link( $block['url'], $content, 'tct-header-button tct-header-button--' . $style, $has_text ? '' : $label );
    }

    /** Static local SVG symbols; no remote assets or user-supplied SVG are accepted. */
    private static function icon( $name ) {
        $paths = array(
            'phone' => '<path d="M5 3h4l2 5-3 2c1 3 3 5 6 6l2-3 5 2v4c0 1-1 2-2 2C10 21 3 14 3 5c0-1 1-2 2-2Z"/>',
            'email' => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
            'whatsapp' => '<path d="M20 11.6a8 8 0 0 1-11.8 7L4 20l1.4-4A8 8 0 1 1 20 11.6z"/><path d="M8.6 8.3c.2-.4.4-.4.7-.4h.5c.2 0 .4.1.5.4l.8 1.9c.1.3 0 .5-.2.7l-.6.7c-.2.2-.2.4 0 .7.7 1.2 1.7 2.2 3 2.9.3.2.5.2.7 0l.8-.9c.2-.2.4-.3.7-.2l1.9.9c.3.1.4.3.4.5 0 .4-.2 1.2-.8 1.7-.6.5-1.4.7-2.1.6-1.3-.2-3.1-.8-4.9-2.4-1.5-1.3-2.5-2.9-3-4.2-.5-1.2-.1-2.3.3-2.9z"/>',
        );
        if ( isset( $paths[ $name ] ) ) {
            return '<svg class="tct-header-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
        }
        $flags = array(
            'flag_es' => '<path fill="#aa151b" d="M0 0h30v20H0z"/><path fill="#f1bf00" d="M0 5h30v10H0z"/>',
            'flag_fr' => '<path fill="#fff" d="M0 0h30v20H0z"/><path fill="#002395" d="M0 0h10v20H0z"/><path fill="#ed2939" d="M20 0h10v20H20z"/>',
            'flag_de' => '<path fill="#000" d="M0 0h30v7H0z"/><path fill="#d00" d="M0 7h30v6H0z"/><path fill="#ffce00" d="M0 13h30v7H0z"/>',
            'flag_nl' => '<path fill="#ae1c28" d="M0 0h30v7H0z"/><path fill="#fff" d="M0 7h30v6H0z"/><path fill="#21468b" d="M0 13h30v7H0z"/>',
            'flag_us' => '<path fill="#fff" d="M0 0h30v20H0z"/><path stroke="#b22234" stroke-width="1.54" d="M0 .77h30M0 3.85h30M0 6.93h30M0 10.01h30M0 13.09h30M0 16.17h30M0 19.23h30"/><path fill="#3c3b6e" d="M0 0h12v10.78H0z"/><path fill="#fff" d="m2 2 .3.7.7.1-.5.5.1.7L2 3.7l-.6.3.1-.7-.5-.5.7-.1zm4 0 .3.7.7.1-.5.5.1.7L6 3.7l-.6.3.1-.7-.5-.5.7-.1zm4 0 .3.7.7.1-.5.5.1.7-.6-.3-.6.3.1-.7-.5-.5.7-.1zM4 5l.3.7.7.1-.5.5.1.7L4 6.7l-.6.3.1-.7-.5-.5.7-.1zm4 0 .3.7.7.1-.5.5.1.7L8 6.7l-.6.3.1-.7-.5-.5.7-.1zM2 8l.3.7.7.1-.5.5.1.7L2 9.7l-.6.3.1-.7-.5-.5.7-.1zm4 0 .3.7.7.1-.5.5.1.7L6 9.7l-.6.3.1-.7-.5-.5.7-.1zm4 0 .3.7.7.1-.5.5.1.7-.6-.3-.6.3.1-.7-.5-.5.7-.1z"/>',
        );
        return isset( $flags[ $name ] )
            ? '<svg class="tct-header-icon tct-header-icon--flag" viewBox="0 0 30 20" aria-hidden="true" focusable="false">' . $flags[ $name ] . '</svg>' : '';
    }
}
