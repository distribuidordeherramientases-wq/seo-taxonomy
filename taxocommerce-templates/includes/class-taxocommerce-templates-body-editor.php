<?php
/**
 * Independent body layout drafts, keyed by design, market and device.
 * The administrative pilot does not register frontend rendering hooks.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Templates_Body_Editor {
    const MAX_ROWS = 6;
    const MAX_BLOCKS = 40;
    const OPTION_PREFIX = 'taxocommerce_templates_body_v1_';

    public static function family( $route ) {
        if ( in_array( $route, array( 'affiliate', 'single_product', 'product' ), true ) ) {
            return 'product';
        }
        if ( in_array( $route, array( 'taxonomy_product_cat', 'category', 'shop' ), true ) ) {
            return 'products';
        }
        if ( in_array( $route, array( 'blog_index', 'taxonomy_category', 'trnplate_blog', 'search' ), true ) ) {
            return 'archive';
        }
        if ( in_array( $route, array( 'cluster', 'hub_primary', 'hub_secondary', 'front_page', 'landing', 'noticias-landings' ), true ) ) {
            return 'structure';
        }
        return 'single_post' === $route ? 'post' : 'page';
    }

    /** Semantic data sources, not static copies of a particular product. */
    public static function types( $route ) {
        $common = array( 'body_title'=>'title', 'body_image'=>'image', 'body_excerpt'=>'text', 'body_content'=>'text', 'text'=>'text', 'button'=>'button', 'spacer'=>'spacer' );
        $extra = array(
            'product'=>array( 'body_gallery'=>'image', 'body_price'=>'text', 'body_purchase'=>'button', 'body_attributes'=>'text', 'body_reviews'=>'text', 'body_related'=>'collection' ),
            'products'=>array( 'body_subcategories'=>'collection', 'body_products'=>'collection' ),
            'archive'=>array( 'body_posts'=>'collection' ),
            'structure'=>array( 'body_children'=>'collection', 'body_products'=>'collection' ),
            'post'=>array( 'body_date'=>'text', 'body_author'=>'text', 'body_posts'=>'collection' ),
        );
        $types = array_merge( $common, $extra[ self::family( $route ) ] ?? array() );
        if ('front_page' === $route) { $types += array('body_subcategories'=>'collection','shortcode'=>'shortcode'); }
        if ( in_array( $route, array( 'single_product', 'product' ), true ) ) { $types['shortcode'] = 'shortcode'; }
        if ( in_array( $route, array( 'taxonomy_product_cat', 'category' ), true ) ) { $types['body_product_filter'] = 'text'; }
        return $types;
    }

    public static function catalog( $route ) {
        $labels = array(
            'body_title'=>__( 'Título', 'taxocommerce-templates' ),
            'body_image'=>__( 'Imagen destacada', 'taxocommerce-templates' ),
            'body_excerpt'=>__( 'Extracto', 'taxocommerce-templates' ),
            'body_content'=>__( 'Contenido de la plantilla', 'taxocommerce-templates' ),
            'body_gallery'=>__( 'Galería del producto', 'taxocommerce-templates' ),
            'body_price'=>__( 'Precio del producto', 'taxocommerce-templates' ),
            'body_purchase'=>__( 'Botón de compra', 'taxocommerce-templates' ),
            'body_attributes'=>__( 'Especificaciones técnicas', 'taxocommerce-templates' ),
            'body_reviews'=>__( 'Opiniones de clientes', 'taxocommerce-templates' ),
            'body_related'=>__( 'Productos relacionados', 'taxocommerce-templates' ),
            'body_subcategories'=>__( 'Subcategorías', 'taxocommerce-templates' ),
            'body_products'=>__( 'Listado de productos', 'taxocommerce-templates' ),
            'body_product_filter'=>__( 'Filtros de productos', 'taxocommerce-templates' ),
            'body_posts'=>__( 'Listado de entradas', 'taxocommerce-templates' ),
            'body_children'=>__( 'Contenidos relacionados', 'taxocommerce-templates' ),
            'body_date'=>__( 'Fecha de publicación', 'taxocommerce-templates' ),
            'body_author'=>__( 'Autor', 'taxocommerce-templates' ),
            'text'=>__( 'Texto libre', 'taxocommerce-templates' ),
            'button'=>__( 'Botón', 'taxocommerce-templates' ),
            'spacer'=>__( 'Espaciador', 'taxocommerce-templates' ),
            'shortcode'=>__('Shortcode externo','taxocommerce-templates'),
        );
        if ('product' === self::family($route)) {
            $labels['body_content'] = __('Descripción del producto', 'taxocommerce-templates');
        }
        if ('front_page' === $route) { $labels['body_subcategories'] = __('Categorías','taxocommerce-templates'); }
        return array_intersect_key( $labels, self::types( $route ) );
    }

    public static function defaults( $route, $device ) {
        $family = self::family( $route );
        $mobile = 'mobile' === $device;
        $first = $mobile ? array(100) : array(40,60);
        $items = array();
        if ( 'product' === $family ) {
            $items = array(
                array('body_gallery',0,0), array('body_title',0,$mobile ? 0 : 1), array('body_excerpt',0,$mobile ? 0 : 1),
                array('body_price',0,$mobile ? 0 : 1), array('body_purchase',0,$mobile ? 0 : 1),
                array('body_content',1,0), array('body_attributes',1,0), array('body_reviews',2,0), array('body_related',2,0),
            );
        } else {
            $items = array(array('body_title',0,$mobile ? 0 : 1),array('body_image',0,0),array('body_excerpt',0,$mobile ? 0 : 1),array('body_content',1,0));
            if ('products' === $family) {
                $items[] = array('body_subcategories',2,0);
                $items[] = array('body_products',2,0);
            } elseif ('structure' === $family) {
                $items[] = array('body_children',2,0);
            } elseif ('archive' === $family) {
                $items[] = array('body_posts',2,0);
            } elseif ('post' === $family) {
                $items[] = array('body_date',0,$mobile ? 0 : 1);
                $items[] = array('body_author',0,$mobile ? 0 : 1);
                $items[] = array('body_posts',2,0);
            }
        }
        $blocks = array();
        foreach ($items as $item) {
            $style = array();
            if ('body_title' === $item[0]) {
                $style = array('font_size'=>$mobile ? 26 : 32, 'font_weight'=>'700', 'text_color'=>'#222222', 'text_tag'=>'h1');
            } elseif ('body_purchase' === $item[0]) {
                $style = array('background_color'=>'#2459a6', 'text_color'=>'#ffffff', 'border_radius'=>5, 'padding_x'=>16, 'padding_y'=>10);
            } elseif ('body_content' === $item[0] || 'body_excerpt' === $item[0]) {
                $style = array('font_size'=>16, 'line_height'=>1.5, 'text_color'=>'#222222');
            }
            $blocks[] = array('id'=>$item[0].'-1','type'=>$item[0],'row'=>$item[1],'column'=>$item[2],'enabled'=>true,'text'=>'','url'=>'','style'=>$style);
        }
        $extra = array();
        if (in_array($family,array('product','products','structure','archive','post'),true)) {
            $extra[] = array(100);
        }
        return array('palette'=>'white','columns'=>$first,'second_row'=>true,'second_columns'=>array(100),
            'separator_enabled'=>false,'separator_color'=>'#ffffff','extra_rows'=>$extra,'blocks'=>$blocks);
    }

    public static function normalize_columns( $raw, $fallback = array(100) ) {
        if (!is_array($raw) || count($raw) < 1 || count($raw) > 4) {
            return $fallback;
        }
        $columns = array();
        foreach ($raw as $value) {
            if (!is_numeric($value) || (float)(int)$value !== (float)$value || $value < 10 || $value > 100) {
                return $fallback;
            }
            $columns[] = (int)$value;
        }
        return 100 === array_sum($columns) ? $columns : $fallback;
    }

    public static function normalize( $raw, $route, $device ) {
        $defaults = self::defaults($route,$device);
        if (!is_array($raw)) {
            $raw = $defaults;
        }
        // Reuse the header editor's validated palette and two-row structure.
        $structure = array_intersect_key($raw,array_flip(array('palette','second_row','separator_enabled','separator_color')));
        $structure['columns'] = self::normalize_columns($raw['columns'] ?? null,$defaults['columns']);
        $structure['second_columns'] = self::normalize_columns($raw['second_columns'] ?? null,array(100));
        $base = TCT_Header_Editor::normalize(array_merge($defaults,$structure,array('blocks'=>array())), 'header');
        $base['columns'] = self::normalize_columns($raw['columns'] ?? null, $defaults['columns']);
        $base['second_columns'] = self::normalize_columns($raw['second_columns'] ?? null, array(100));
        $base['extra_rows'] = array();
        if ($base['second_row'] && isset($raw['extra_rows']) && is_array($raw['extra_rows'])) {
            foreach (array_slice($raw['extra_rows'],0,self::MAX_ROWS-2) as $columns) {
                $base['extra_rows'][] = self::normalize_columns($columns);
            }
        }
        $rows = array($base['columns']);
        if ($base['second_row']) {
            $rows[] = $base['second_columns'];
            $rows = array_merge($rows,$base['extra_rows']);
        }
        $types = self::types($route);
        $seen = array();
        $base['blocks'] = array();
        $blocks = isset($raw['blocks']) && is_array($raw['blocks']) ? array_slice($raw['blocks'],0,self::MAX_BLOCKS) : $defaults['blocks'];
        foreach ($blocks as $block) {
            if (!is_array($block) || !isset($block['id'],$block['type']) || !is_string($block['id']) || !is_string($block['type'])) {
                continue;
            }
            $id = substr(sanitize_key($block['id']),0,50);
            $type = $block['type'];
            if ('' === $id || isset($seen[$id]) || !isset($types[$type])) {
                continue;
            }
            $seen[$id] = true;
            $row = min(count($rows)-1,absint(is_scalar($block['row'] ?? null) ? $block['row'] : 0));
            $column = min(count($rows[$row])-1,absint(is_scalar($block['column'] ?? null) ? $block['column'] : 0));
            $is_collection = 'collection' === $types[$type];
            $text = isset($block['text']) && is_string($block['text']) && ($is_collection || in_array($type,array('text','button','body_purchase','shortcode'),true))
                ? mb_substr(sanitize_textarea_field($block['text']),0,'shortcode' === $type ? 600 : 500) : '';
            $url = 'button' === $type && isset($block['url']) && is_string($block['url'])
                ? esc_url_raw(mb_substr($block['url'],0,2048),array('http','https')) : '';
            $base['blocks'][] = array('id'=>$id,'type'=>$type,'row'=>$row,'column'=>$column,
                'enabled'=>!empty($block['enabled']),'text'=>$text,'url'=>$url,
                'style'=>TCT_Style_Model::sanitize_block_style($block['style'] ?? array(),$types[$type]));
            if ($is_collection) {
                $last = count($base['blocks'])-1;
                $base['blocks'][$last] += array('collection_limit'=>min(24,max(1,absint($block['collection_limit'] ?? 8))), 'collection_columns'=>min(4,max(1,absint($block['collection_columns'] ?? ('mobile' === $device ? 2 : 3)))), 'collection_summary'=>!empty($block['collection_summary']));
            }
        }
        return $base;
    }

    public static function option_key( $id, $market ) {
        return self::OPTION_PREFIX . hash('sha256',$id) . '_' . strtolower($market);
    }

    public static function config( $design, $market, $device ) {
        $saved = get_option(self::option_key($design['id'],$market),array());
        return self::normalize(is_array($saved) ? ($saved[$device] ?? null) : null,$design['route'],$device);
    }

    public static function pair( $design, $market ) {
        return array('desktop'=>self::config($design,$market,'desktop'),'mobile'=>self::config($design,$market,'mobile'));
    }

    public static function url( $id, $market ) {
        return TCT_Request_Admin::admin_url('designer',array('tct_design'=>$id,'tct_body'=>'1','market'=>$market));
    }

    /** Read-only admin navigation. No body context is inferred on frontend requests. */
    public static function selected_design() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $body = isset($_GET['tct_body']) && is_string($_GET['tct_body']) ? sanitize_key(wp_unslash($_GET['tct_body'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $id = isset($_GET['tct_design']) && is_string($_GET['tct_design']) ? sanitize_text_field(wp_unslash($_GET['tct_design'])) : '';
        return '1' === $body && '' !== $id ? TCT_Designs::get($id) : null;
    }

    public static function save() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Acceso denegado.','taxocommerce-templates'));
        }
        check_admin_referer('tct_body_save');
        $id = isset($_POST['design_id']) && is_string($_POST['design_id']) ? sanitize_text_field(wp_unslash($_POST['design_id'])) : '';
        $design = TCT_Designs::get($id);
        $market = isset($_POST['market']) && is_string($_POST['market']) ? strtoupper(sanitize_text_field(wp_unslash($_POST['market']))) : '';
        if (!$design || ($design['id'] ?? '') !== $id || !in_array($market,TCT_Designs::countries($design['countries']),true)) {
            wp_die(esc_html__('Mercado o sección no válidos.','taxocommerce-templates'),'',array('response'=>400));
        }
        $operation = isset($_POST['header_operation']) && is_string($_POST['header_operation']) ? sanitize_key(wp_unslash($_POST['header_operation'])) : 'save';
        $published_revision = isset($_POST['body_publication_revision']) && is_string($_POST['body_publication_revision']) ? sanitize_text_field(wp_unslash($_POST['body_publication_revision'])) : '';
        if (!in_array($operation,array('save','publish','restore','disable'),true) || ('save' !== $operation && !TCT_Body_Publication::supports($design))) {
            wp_die(esc_html__('Operación no válida.','taxocommerce-templates'),'',array('response'=>400));
        }
        if (in_array($operation,array('restore','disable'),true)) {
            $result = TCT_Body_Publication::change($design,$market,$operation,null,$published_revision);
            if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()),'',array('response'=>409,'back_link'=>true)); }
            wp_safe_redirect(add_query_arg('tct_body_notice',$operation,self::url($id,$market))); exit;
        }
        $revision = isset($_POST['header_revision']) && is_string($_POST['header_revision']) ? sanitize_text_field(wp_unslash($_POST['header_revision'])) : '';
        if (!hash_equals(hash('sha256',wp_json_encode(self::pair($design,$market))),$revision)) {
            wp_die(esc_html__('Otro administrador ha modificado el borrador. Recarga el editor antes de guardar.','taxocommerce-templates'),'',array('response'=>409,'back_link'=>true));
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is bounded, decoded and every property is normalized below.
        $json = isset($_POST['header_json']) && is_string($_POST['header_json']) ? wp_unslash($_POST['header_json']) : '';
        $raw = strlen($json) <= 524288 ? json_decode($json,true,32) : null;
        if (!is_array($raw) || !isset($raw['desktop'],$raw['mobile']) || !is_array($raw['desktop']) || !is_array($raw['mobile']) || JSON_ERROR_NONE !== json_last_error()) {
            wp_die(esc_html__('Operación no válida.','taxocommerce-templates'),'',array('response'=>400,'back_link'=>true));
        }
        $pair = 'publish' === $operation ? TCT_Template_Exchange::pair($raw,'body',$design['route']) : array('desktop'=>self::normalize($raw['desktop'],$design['route'],'desktop'),
            'mobile'=>self::normalize($raw['mobile'],$design['route'],'mobile'));
        if (is_wp_error($pair)) { wp_die(esc_html($pair->get_error_message()),'',array('response'=>400,'back_link'=>true)); }
        $key = self::option_key($id,$market);
        if (!update_option($key,$pair,false) && get_option($key) !== $pair) {
            wp_die(esc_html__('No se pudo guardar la configuración.','taxocommerce-templates'),'',array('response'=>500));
        }
        if ('publish' === $operation) {
            $result = TCT_Body_Publication::change($design,$market,$operation,$pair,$published_revision);
            if (is_wp_error($result)) { wp_die(esc_html($result->get_error_message()),'',array('response'=>409,'back_link'=>true)); }
        }
        wp_safe_redirect(add_query_arg('tct_body_notice',$operation,self::url($id,$market)));
        exit;
    }
}

