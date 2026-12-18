<?php
/**
 * WooCommerce adapters for the published product body, shared with legacy
 * templates for optional supplier images and technical specifications.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Templates_Product_Blocks {
    private $product;
    private $market;

    public function __construct( $product, $market ) {
        $this->product = $product;
        $this->market = $market;
    }

    public static function external_images( $product_id ) {
        global $wpdb;
        $external_images = [];

        /*
         * Imágenes externas del proveedor.
         *
         * Se consultan SIEMPRE, incluso cuando el producto ya tiene imagen local de
         * WooCommerce. De este modo podemos mezclar una imagen principal/local con
         * imágenes complementarias externas asociadas por product_id.
         *
         * No modifica _thumbnail_id ni _product_image_gallery: es solo presentación.
         */
        $supplier_images_table = $wpdb->prefix . 'seo_supplier_images';

        $supplier_images_exists = TCT_DB::get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($supplier_images_table))
        ) === $supplier_images_table;

        if ($supplier_images_exists) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $supplier_images_table is an internal prefixed table and is existence-checked above.
            $external_rows = TCT_DB::get_results(
                $wpdb->prepare(
                    "SELECT
                        id,
                        image_url,
                        image_hash,
                        position,
                        is_primary,
                        status
                     FROM %i
                     WHERE product_id = %d
                       AND status = 'active'
                       AND image_url IS NOT NULL
                       AND TRIM(image_url) <> ''
                     ORDER BY
                        is_primary DESC,
                        position ASC,
                        id ASC", $supplier_images_table,
                    $product_id
                ),
                ARRAY_A
            );

            $seen_external = [];

            foreach ((array) $external_rows as $external_row) {
                $url = esc_url_raw((string) ($external_row['image_url'] ?? ''));

                if ('' === $url) {
                    continue;
                }

                $dedupe_key = md5($url);
                if (isset($seen_external[$dedupe_key])) {
                    continue;
                }
                $seen_external[$dedupe_key] = true;

                $external_images[] = [
                    'url'           => $url,
                    'attachment_id' => 0,
                    'usage'         => !empty($external_row['is_primary']) ? 'featured' : 'gallery',
                    'is_primary'    => !empty($external_row['is_primary']),
                ];
            }
        }
        return $external_images;
    }

    public static function specifications( $product, $taxocommerce_templates_product_labels_en = null ) {
        $product_id = $product->get_id();
        $format_specification_label = static function ($raw_label) {
            $raw_label = preg_replace('/^pa_/', '', (string) $raw_label);
            $raw_label = str_replace(array('_', '-'), ' ', $raw_label);
            $raw_label = trim((string) preg_replace('/\s+/u', ' ', $raw_label));

            if ($raw_label === '') {
                return '';
            }

            if (function_exists('mb_convert_case')) {
                return mb_convert_case($raw_label, MB_CASE_TITLE, 'UTF-8');
            }

            return ucwords($raw_label);
        };

        $product_specifications = array();
        $specification_keys = array();

        $add_product_specification = static function ($label, $value, $source = '') use (&$product_specifications, &$specification_keys) {
            $label = trim(wp_strip_all_tags((string) $label));
            $value = trim(wp_strip_all_tags((string) $value));

            if ($label === '' || $value === '') {
                return;
            }

            $key = sanitize_title(remove_accents($label));
            if ($key === '' || isset($specification_keys[$key])) {
                return;
            }

            $specification_keys[$key] = true;
            $product_specifications[] = array(
                'key'    => $key,
                'label'  => $label,
                'value'  => $value,
                'source' => sanitize_key($source),
            );
        };

        /* Peso de WooCommerce. */
        $product_weight = trim((string) $product->get_weight());
        if ($product_weight !== '' && is_numeric($product_weight) && (float) $product_weight > 0) {
            $weight_display = function_exists('wc_format_weight')
                ? wc_format_weight($product_weight)
                : $product_weight . ' ' . get_option('woocommerce_weight_unit', 'kg');

            $add_product_specification(null === $taxocommerce_templates_product_labels_en ? __( 'Peso', 'taxocommerce-templates' ) : ( $taxocommerce_templates_product_labels_en ? 'Weight' : 'Peso' ), $weight_display, 'woocommerce_physical');
        }

        /* Dimensiones de WooCommerce: longitud × anchura × altura. */
        $product_dimensions = $product->get_dimensions(false);
        $dimension_unit = (string) get_option('woocommerce_dimension_unit', 'cm');
        $dimension_labels = array(
            'length' => 'L',
            'width'  => 'An',
            'height' => 'Al',
        );
        $dimension_values = array();

        if (is_array($product_dimensions)) {
            foreach ($dimension_labels as $dimension_key => $short_label) {
                $dimension_value = isset($product_dimensions[$dimension_key])
                    ? trim((string) $product_dimensions[$dimension_key])
                    : '';

                if ($dimension_value === '' || !is_numeric($dimension_value) || (float) $dimension_value <= 0) {
                    continue;
                }

                $formatted_dimension = function_exists('wc_format_localized_decimal')
                    ? wc_format_localized_decimal($dimension_value)
                    : $dimension_value;

                $dimension_values[$dimension_key] = array(
                    'label' => $short_label,
                    'value' => $formatted_dimension,
                );
            }
        }

        if (!empty($dimension_values)) {
            if (count($dimension_values) === 3) {
                $dimensions_display = implode(' × ', array_column($dimension_values, 'value')) . ' ' . $dimension_unit;
                $dimensions_display .= ' (L × An × Al)';
            } else {
                $dimension_parts = array();
                foreach ($dimension_values as $dimension) {
                    $dimension_parts[] = $dimension['label'] . ': ' . $dimension['value'] . ' ' . $dimension_unit;
                }
                $dimensions_display = implode(' · ', $dimension_parts);
            }

            $add_product_specification(null === $taxocommerce_templates_product_labels_en ? __( 'Dimensiones', 'taxocommerce-templates' ) : ( $taxocommerce_templates_product_labels_en ? 'Dimensions' : 'Dimensiones' ), $dimensions_display, 'woocommerce_physical');
        }

        /* Atributos nativos de WooCommerce. */
        foreach ($product->get_attributes() as $attribute) {
            if (!$attribute instanceof WC_Product_Attribute) {
                continue;
            }

            /* Solo atributos públicos: respeta «Visible en la página del producto». */
            if (method_exists($attribute, 'get_visible') && !$attribute->get_visible()) {
                continue;
            }

            $attribute_name = $attribute->get_name();
            $attribute_label = wc_attribute_label($attribute_name, $product);

            if ($attribute_label === '' || $attribute_label === $attribute_name) {
                $attribute_label = $format_specification_label($attribute_name);
            }

            if ($attribute->is_taxonomy()) {
                $attribute_values = wc_get_product_terms(
                    $product_id,
                    $attribute_name,
                    array('fields' => 'names')
                );

                if (is_wp_error($attribute_values)) {
                    $attribute_values = array();
                }
            } else {
                $attribute_values = $attribute->get_options();
            }

            $attribute_values = array_values(array_filter(array_map(
                static function ($value) {
                    return trim(wp_strip_all_tags((string) $value));
                },
                (array) $attribute_values
            )));

            if (!empty($attribute_values)) {
                $add_product_specification(
                    $attribute_label,
                    implode(', ', array_unique($attribute_values)),
                    'woocommerce_attribute'
                );
            }
        }

        /* Atributos técnicos canónicos almacenados por TaxoCommerce SEO. */
        $seo_attribute_rows = function_exists('seo_attributes_get_product_rows')
            ? seo_attributes_get_product_rows($product_id)
            : array();

        $seo_attribute_groups = array();
        foreach ((array) $seo_attribute_rows as $seo_attribute) {
            if (isset($seo_attribute->attribute_visible) && !(int) $seo_attribute->attribute_visible) {
                continue;
            }

            $attribute_type = sanitize_key($seo_attribute->attribute_type ?? '');
            $attribute_value = trim((string) ($seo_attribute->attribute_value ?? ''));
            if ($attribute_type === '' || $attribute_value === '') {
                continue;
            }

            if (!isset($seo_attribute_groups[$attribute_type])) {
                $label = trim((string) ($seo_attribute->attribute_name ?? ''));
                if ($label === '') {
                    $label = $format_specification_label($attribute_type);
                }
                $seo_attribute_groups[$attribute_type] = array(
                    'label'  => $label,
                    'values' => array(),
                );
            }
            $seo_attribute_groups[$attribute_type]['values'][$attribute_value] = true;
        }

        foreach ($seo_attribute_groups as $attribute_type => $group) {
            $values = array_keys((array) ($group['values'] ?? array()));
            if (!$values) {
                continue;
            }
            $add_product_specification(
                (string) ($group['label'] ?? $attribute_type),
                implode(', ', $values),
                'seo_attribute'
            );
        }

        /* Orden estable: datos comerciales relevantes primero y el resto después. */
        $specification_priority = array(
            'marca'       => 10,
            'fabricante'  => 20,
            'modelo'      => 30,
            'potencia'    => 40,
            'voltaje'     => 50,
            'capacidad'   => 60,
            'par'         => 70,
            'precision'   => 80,
            'alcance'     => 90,
            'material'    => 100,
            'dimensiones' => 400,
            'peso'        => 410,
            'color'       => 420,
        );

        foreach ($product_specifications as $index => &$product_specification) {
            $product_specification['_order'] = $index;
            $product_specification['_priority'] = $specification_priority[$product_specification['key']] ?? 500;
        }
        unset($product_specification);

        usort($product_specifications, static function ($left, $right) {
            if ($left['_priority'] === $right['_priority']) {
                return $left['_order'] <=> $right['_order'];
            }

            return $left['_priority'] <=> $right['_priority'];
        });

        foreach ($product_specifications as &$product_specification) {
            unset($product_specification['_order'], $product_specification['_priority']);
        }
        unset($product_specification);
        return $product_specifications;
    }

    /** Preserve native product form hooks and globals for WooCommerce extensions. */
    private function native( $callback ) {
        $previous = $GLOBALS['product'] ?? null;
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Standard WooCommerce product template context, not a plugin-defined global.
        $GLOBALS['product'] = $this->product;
        ob_start();
        try {
            call_user_func( $callback );
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore WooCommerce's standard global context.
            $GLOBALS['product'] = $previous;
        }
    }

    public function render( $block ) {
        $product = $this->product;
        switch ( $block['type'] ) {
            case 'body_excerpt':
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Native WooCommerce filter.
                return (string) apply_filters( 'woocommerce_short_description', $product->get_short_description() );
            case 'body_gallery':
                $html = '';
                $images = self::external_images( $product->get_id() );
                $local_ids = array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() );
                $valid_local = array_filter( $local_ids, static function ( $id ) { return $id && wp_attachment_is_image( $id ); } );
                if ( $valid_local || ! $images ) {
                    $html .= $this->native( 'woocommerce_show_product_images' );
                }
                foreach ( $images as $image ) {
                    $html .= '<a class="tct-product-external-image" href="' . esc_url( $image['url'] ) . '"><img src="' . esc_url( $image['url'] ) . '" alt="' . esc_attr( $product->get_name() ) . '" loading="lazy"></a>';
                }
                return $html;
            case 'body_price':
                require_once dirname( __DIR__ ) . '/templates/template-supplier-price.php';
                $supplier = taxocommerce_templates_supplier_price( $product );
                if ( is_array( $supplier ) ) {
                    return null === $supplier['price'] ? esc_html__( 'Consulta el precio en el proveedor', 'taxocommerce-templates' ) : wp_kses_post( wc_price( $supplier['price'], array( 'currency' => $supplier['currency'] ) ) );
                }
                return wp_kses_post( $product->get_price_html() );
            case 'body_purchase':
                require_once __DIR__ . '/supplier-stock-state.php';
                $stock = dht_supplier_product_stock_state( $product->get_id() );
                if ( ! empty( $stock['is_out_of_stock'] ) ) {
                    if ( function_exists( 'dht_render_stock_alert_form' ) ) {
                        ob_start();
                        dht_render_stock_alert_form( $product->get_id() );
                        return '<div id="dh-product-purchase">' . ob_get_clean() . '</div>';
                    }
                    return '<p class="stock out-of-stock">' . esc_html__( 'Fuera de stock', 'taxocommerce-templates' ) . '</p>';
                }
                return $this->native( 'woocommerce_template_single_add_to_cart' );
            case 'body_attributes':
                $rows = self::specifications( $product );
                if ( ! $rows ) { return ''; }
                $html = '<dl class="tct-product-specifications">';
                foreach ( $rows as $row ) {
                    $html .= '<dt>' . esc_html( $row['label'] ) . '</dt><dd>' . esc_html( $row['value'] ) . '</dd>';
                }
                return $html . '</dl>';
            case 'body_reviews':
                return comments_open( $product->get_id() ) || get_comments_number( $product->get_id() ) ? $this->native( 'comments_template' ) : '';
            case 'body_related':
                $limit = $block['collection_limit'] ?? 8;
                $cards = '';
                foreach ( wc_get_related_products( $product->get_id(), $limit ) as $id ) {
                    $related = wc_get_product( $id );
                    $market = class_exists( 'TaxoCommerce_Core_Country', false ) ? TaxoCommerce_Core_Country::post( $id ) : get_post_meta( $id, '_seo_pais_origen', true );
                    if ( '' !== (string) $market && $this->market !== strtoupper( (string) $market ) ) { continue; }
                    if ( ! $related || ! $related->is_visible() || 'publish' !== get_post_status( $id ) || '' !== (string) get_post_field( 'post_password', $id ) ) { continue; }
                    $cards .= '<a class="tct-body-card" href="' . esc_url( $related->get_permalink() ) . '">' . $related->get_image( 'woocommerce_thumbnail' ) . '<strong>' . esc_html( $related->get_name() ) . '</strong>';
                    if ( ! empty( $block['collection_summary'] ) ) {
                        $cards .= '<span>' . esc_html( wp_strip_all_tags( $related->get_short_description() ) ) . '</span>';
                    }
                    $cards .= '</a>';
                }
                return '' === $cards ? '' : '<h2>' . esc_html( '' !== $block['text'] ? $block['text'] : __( 'Productos relacionados', 'taxocommerce-templates' ) ) . '</h2><div class="tct-body-card-grid" style="--tct-body-cards:' . esc_attr( (string) ( $block['collection_columns'] ?? 3 ) ) . '">' . $cards . '</div>';
        }
        return null; // Shared semantic/text blocks use the common body renderer.
    }
}
