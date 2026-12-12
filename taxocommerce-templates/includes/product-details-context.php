<?php
/** Shared product gallery and specification data, in the calling template scope. */
defined('ABSPATH') || exit;

/**
 * GALERÍA CUSTOM (ESTILO AMAZON)
 *
 * Prioridad de imágenes:
 * 1. Biblioteca de medios / galería WooCommerce.
 * 2. Tabla wp_seo_supplier_images por product_id.
 * 3. Placeholder de WooCommerce.
 */
/*
 * WooCommerce puede conservar IDs de imagen/galería aunque el attachment haya
 * sido eliminado de wp_posts. Esos IDs rotos no deben bloquear el fallback a
 * imágenes externas del proveedor.
 */
$is_valid_product_attachment = static function ($attachment_id) {
    $attachment_id = absint($attachment_id);

    if ($attachment_id < 1 || 'attachment' !== get_post_type($attachment_id)) {
        return false;
    }

    if (!wp_attachment_is_image($attachment_id)) {
        return false;
    }

    return (bool) wp_get_attachment_image_url($attachment_id, 'full');
};

$main_image_id = absint($product->get_image_id());
if (!$is_valid_product_attachment($main_image_id)) {
    $main_image_id = 0;
}

$attachment_ids = array_values(array_filter(
    array_map('absint', (array) $product->get_gallery_image_ids()),
    $is_valid_product_attachment
));

if (!$main_image_id && !empty($attachment_ids)) {
    $main_image_id = $attachment_ids[0];
}

$product_id       = $product->get_id();
$taxocommerce_templates_supplier_price_data = taxocommerce_templates_supplier_price( $product );
$taxocommerce_templates_has_supplier_price_source = is_array( $taxocommerce_templates_supplier_price_data );
$sku              = $product->get_sku();
$rating_count     = $product->get_rating_count();
$average_rating   = $product->get_average_rating();
$short_description = $product->get_short_description();
$gallery_ids      = array_values(array_unique(array_filter(
    array_merge([$main_image_id], $attachment_ids)
)));

global $wpdb;

$faq_table = $wpdb->prefix . 'seo_faq';
$product_faqs = (array) TCT_DB::get_results(
    $wpdb->prepare(
        "SELECT id, question, answer
         FROM %i
         WHERE object_type = %d
           AND object_id = %d
           AND active = 1
         ORDER BY sort_order ASC, id ASC", $faq_table,
        3,
        $product_id
    )
);

$supplier_stock = dht_supplier_product_stock_state($product_id);
$supplier_out_of_stock = !empty($supplier_stock['is_out_of_stock']);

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

/*
 * Etiquetas visibles de la ficha.
 * Fuente única: vocabulario canónico (APLICACION / PLATAFORMA / SUBTIPO).
 * Las keywords legacy de producto están retiradas y no se usan como fallback.
 */
$technical_tags = [];
if (function_exists('seo_catalog_get_product_public_semantic_labels')) {
    $semantic_rows = seo_catalog_get_product_public_semantic_labels($product_id, 8);
    foreach ($semantic_rows as $semantic_row) {
        $semantic_label = trim((string) ($semantic_row['label'] ?? ''));
        if ($semantic_label !== '') {
            $technical_tags[] = $semantic_label;
        }
    }
}



/*
 * Datos físicos, atributos WooCommerce, atributos SEO y etiquetas.
 * La plantilla muestra todos los atributos con valor, aunque WooCommerce no
 * tenga marcada la casilla «Visible en la página del producto».
 */
$product_tag_terms = get_the_terms($product_id, 'product_tag');
$product_tag_terms = (!is_wp_error($product_tag_terms) && is_array($product_tag_terms))
    ? array_values($product_tag_terms)
    : array();

/*
 * Clasificación compacta visible en la compra:
 * categorías product_cat asignadas + ancestros para conservar contexto.
 */
$product_category_terms = get_the_terms($product_id, 'product_cat');
$product_category_terms = (!is_wp_error($product_category_terms) && is_array($product_category_terms))
    ? array_values($product_category_terms)
    : array();

$classification_category_terms = array();
foreach ($product_category_terms as $product_category_term) {
    $ancestor_ids = array_reverse(get_ancestors($product_category_term->term_id, 'product_cat', 'taxonomy'));
    foreach ($ancestor_ids as $ancestor_id) {
        $ancestor_term = get_term(absint($ancestor_id), 'product_cat');
        if ($ancestor_term instanceof WP_Term && !is_wp_error($ancestor_term)) {
            $classification_category_terms[$ancestor_term->term_id] = $ancestor_term;
        }
    }
    $classification_category_terms[$product_category_term->term_id] = $product_category_term;
}
$classification_category_terms = array_values($classification_category_terms);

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

    $add_product_specification($taxocommerce_templates_product_labels_en ? 'Weight' : 'Peso', $weight_display, 'woocommerce_physical');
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

    $add_product_specification($taxocommerce_templates_product_labels_en ? 'Dimensions' : 'Dimensiones', $dimensions_display, 'woocommerce_physical');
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
