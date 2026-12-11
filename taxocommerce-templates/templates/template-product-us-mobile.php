<?php

/**
 * US product template
 * Archivo: template-product.php
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/template-helpers.php';
require_once __DIR__ . '/template-supplier-price.php';
require_once __DIR__ . '/template-product-stock-alert-us.php';

$amazon_product_template = __DIR__ . '/template-amazon-product.php';
if (is_readable($amazon_product_template)) {
    require_once $amazon_product_template;
}

global $product;

if (! $product instanceof WC_Product) {
    $product = wc_get_product(get_the_ID());
}

if (! $product instanceof WC_Product) {
    dht_template_render_header();
    echo '<main class="dht-page dht-status-page">' . '<section class="dht-section">' . '<div class="dht-content dht-status-card">' . '<h1>' . esc_html__( 'Product unavailable', 'taxocommerce-templates' ) . '</h1>' . '<p>' . esc_html__( 'Product information could not be loaded.', 'taxocommerce-templates' ) . '</p>' . '</div>' . '</section>' . '</main>';
    dht_template_render_footer();
    return;
}

dht_template_render_header();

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

    $add_product_specification('Weight', $weight_display, 'woocommerce_physical');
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

    $add_product_specification('Dimensions', $dimensions_display, 'woocommerce_physical');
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

/* US-English display labels for common canonical specifications. */
$us_specification_labels = array(
    'peso'        => 'Weight',
    'dimensiones' => 'Dimensions',
    'marca'       => 'Brand',
    'fabricante'  => 'Manufacturer',
    'modelo'      => 'Model',
    'potencia'    => 'Power',
    'voltaje'     => 'Voltage',
    'capacidad'   => 'Capacity',
    'par'         => 'Torque',
    'precision'   => 'Precision',
    'alcance'     => 'Range',
    'material'    => 'Material',
    'color'       => 'Color',
    'bateria'     => 'Battery',
    'tipo'        => 'Type',
    'longitud'    => 'Length',
    'anchura'     => 'Width',
    'ancho'       => 'Width',
    'altura'      => 'Height',
    'alto'        => 'Height',
    'velocidad'   => 'Speed',
    'frecuencia'  => 'Frequency',
    'temperatura' => 'Temperature',
    'presion'     => 'Pressure',
    'caudal'      => 'Flow rate',
    'aplicacion'  => 'Application',
    'uso'         => 'Use',
);
foreach ($product_specifications as &$us_product_specification) {
    $us_label_key = sanitize_title(remove_accents((string) ($us_product_specification['label'] ?? '')));
    if (isset($us_specification_labels[$us_label_key])) {
        $us_product_specification['label'] = $us_specification_labels[$us_label_key];
    }
}
unset($us_product_specification);

/*
 * Resumen de decisión para el primer pliegue.
 * Se priorizan datos técnicos útiles para comparar; marca/modelo/color quedan
 * como fallback. Todas las filas ya han pasado por las reglas de visibilidad.
 */
$product_decision_specifications = array();
$product_decision_candidates = array();

$decision_tokens = array(
    'par'          => 10,
    'torque'       => 10,
    'volt'         => 20,
    'potenc'       => 30,
    'capacidad'    => 40,
    'presion'      => 50,
    'caudal'       => 60,
    'frecuencia'   => 70,
    'temperatura'  => 80,
    'velocidad'    => 90,
    'rpm'          => 90,
    'longitud'     => 100,
    'bateria'      => 110,
    'batería'      => 110,
    'tipo'         => 120,
    'insercion'    => 130,
    'inserción'    => 130,
    'material'     => 140,
    'uso'          => 150,
    'aplicacion'   => 160,
    'aplicación'   => 160,
    'dimensiones'  => 300,
    'peso'         => 310,
    'marca'        => 700,
    'fabricante'   => 710,
    'modelo'       => 720,
    'color'        => 730,
);

foreach ($product_specifications as $decision_index => $decision_specification) {
    $decision_key = sanitize_title(remove_accents(
        (string) ($decision_specification['key'] ?? $decision_specification['label'] ?? '')
    ));
    $decision_score = 500 + $decision_index;

    foreach ($decision_tokens as $decision_token => $decision_priority) {
        $normalized_token = sanitize_title(remove_accents($decision_token));
        if ($normalized_token !== '' && strpos($decision_key, $normalized_token) !== false) {
            $decision_score = min($decision_score, $decision_priority);
        }
    }

    $decision_specification['_decision_score'] = $decision_score;
    $decision_specification['_decision_order'] = $decision_index;
    $product_decision_candidates[] = $decision_specification;
}

usort($product_decision_candidates, static function ($left, $right) {
    $score_compare = ($left['_decision_score'] ?? 999) <=> ($right['_decision_score'] ?? 999);
    if ($score_compare !== 0) {
        return $score_compare;
    }
    return ($left['_decision_order'] ?? 0) <=> ($right['_decision_order'] ?? 0);
});

foreach (array_slice($product_decision_candidates, 0, 6) as $decision_specification) {
    unset($decision_specification['_decision_score'], $decision_specification['_decision_order']);
    $product_decision_specifications[] = $decision_specification;
}

$summary_specifications = array_slice($product_specifications, 0, 6);

/* Evita repetir en etiquetas técnicas las etiquetas reales de WooCommerce. */
$product_tag_names = array_map(
    static function ($term) {
        return strtolower(remove_accents((string) $term->name));
    },
    $product_tag_terms
);

$technical_tags = array_values(array_filter(
    $technical_tags,
    static function ($tag) use ($product_tag_names) {
        return !in_array(strtolower(remove_accents((string) $tag)), $product_tag_names, true);
    }
));


/* ==========================================================
   JSON-LD GOOGLE: PRODUCT + OFFER + BREADCRUMBLIST
   Datos exclusivamente reales de WooCommerce / producto.
========================================================== */
$schema_product_url = esc_url_raw((string) get_permalink($product_id));
$schema_product_id = $schema_product_url !== '' ? $schema_product_url . '#product' : '';
$schema_breadcrumb_id = $schema_product_url !== '' ? $schema_product_url . '#breadcrumb' : '';

$schema_images = function_exists('seo_images_get_public_product_urls')
    ? seo_images_get_public_product_urls($product, 10, true)
    : array();

if (empty($schema_images)) {
    foreach ($gallery_ids as $schema_image_id) {
        $schema_image_url = wp_get_attachment_image_url(absint($schema_image_id), 'full');
        if ($schema_image_url) {
            $schema_images[] = esc_url_raw((string) $schema_image_url);
        }
    }
    foreach ($external_images as $schema_external_image) {
        $schema_image_url = esc_url_raw((string) ($schema_external_image['url'] ?? ''));
        if ($schema_image_url !== '') {
            $schema_images[] = $schema_image_url;
        }
    }
}
$schema_images = array_values(array_unique(array_filter($schema_images)));

$schema_description = trim(wp_strip_all_tags((string) $short_description));
if ($schema_description === '') {
    $schema_description = trim(wp_strip_all_tags((string) $product->get_description()));
}

$schema_product = array(
    '@type' => 'Product',
    'name'  => $product->get_name(),
    'url'   => $schema_product_url,
);
if ($schema_product_id !== '') {
    $schema_product['@id'] = $schema_product_id;
}
if (!empty($schema_images)) {
    $schema_product['image'] = array_slice($schema_images, 0, 10);
}
if ($schema_description !== '') {
    $schema_product['description'] = $schema_description;
}
if ($sku !== '' && !preg_match('/\s/u', (string) $sku)) {
    $schema_product['sku'] = (string) $sku;
}

/* GTIN nativo de WooCommerce cuando existe y es inequívocamente numérico. */
if (method_exists($product, 'get_global_unique_id')) {
    $schema_gtin = preg_replace('/[\s-]+/', '', trim((string) $product->get_global_unique_id()));
    $schema_gtin_lengths = array(8 => 'gtin8', 12 => 'gtin12', 13 => 'gtin13', 14 => 'gtin14');
    $schema_gtin_length = strlen($schema_gtin);
    if ($schema_gtin !== '' && ctype_digit($schema_gtin) && isset($schema_gtin_lengths[$schema_gtin_length])) {
        $schema_product[$schema_gtin_lengths[$schema_gtin_length]] = $schema_gtin;
    }
}

/* Marca: usar solo un dato real ya expuesto en las especificaciones. */
$schema_brand = '';
foreach ($product_specifications as $schema_specification) {
    if (in_array((string) ($schema_specification['key'] ?? ''), array('marca', 'fabricante'), true)) {
        $schema_brand = trim((string) ($schema_specification['value'] ?? ''));
        if ($schema_brand !== '') {
            break;
        }
    }
}
if ($schema_brand !== '' && !preg_match('/[,;|]/', $schema_brand)) {
    $schema_product['brand'] = array(
        '@type' => 'Brand',
        'name'  => $schema_brand,
    );
}

/* Categoría principal: elegir la más profunda para reflejar la jerarquía. */
$schema_product_terms = get_the_terms($product_id, 'product_cat');
$schema_primary_term = null;
$schema_primary_depth = -1;
if (!is_wp_error($schema_product_terms) && is_array($schema_product_terms)) {
    foreach ($schema_product_terms as $schema_term) {
        $schema_depth = count(get_ancestors($schema_term->term_id, 'product_cat', 'taxonomy'));
        if ($schema_depth > $schema_primary_depth) {
            $schema_primary_depth = $schema_depth;
            $schema_primary_term = $schema_term;
        }
    }
}

$schema_category_names = array();
$breadcrumb_items = array(
    array(
        '@type'    => 'ListItem',
        'position' => 1,
        'name'     => 'Home',
        'item'     => trailingslashit(home_url('/')),
    ),
);

if ($schema_primary_term) {
    $schema_ancestor_ids = array_reverse(get_ancestors($schema_primary_term->term_id, 'product_cat', 'taxonomy'));
    foreach ($schema_ancestor_ids as $schema_ancestor_id) {
        $schema_ancestor = get_term(absint($schema_ancestor_id), 'product_cat');
        if (!$schema_ancestor || is_wp_error($schema_ancestor)) {
            continue;
        }
        $schema_ancestor_link = get_term_link($schema_ancestor);
        if (is_wp_error($schema_ancestor_link)) {
            continue;
        }
        $schema_category_names[] = $schema_ancestor->name;
        $breadcrumb_items[] = array(
            '@type'    => 'ListItem',
            'position' => count($breadcrumb_items) + 1,
            'name'     => $schema_ancestor->name,
            'item'     => $schema_ancestor_link,
        );
    }

    $schema_primary_term_link = get_term_link($schema_primary_term);
    if (!is_wp_error($schema_primary_term_link)) {
        $schema_category_names[] = $schema_primary_term->name;
        $breadcrumb_items[] = array(
            '@type'    => 'ListItem',
            'position' => count($breadcrumb_items) + 1,
            'name'     => $schema_primary_term->name,
            'item'     => $schema_primary_term_link,
        );
    }
}

if (!empty($schema_category_names)) {
    $schema_product['category'] = implode(' > ', $schema_category_names);
}

$breadcrumb_items[] = array(
    '@type'    => 'ListItem',
    'position' => count($breadcrumb_items) + 1,
    'name'     => $product->get_name(),
    'item'     => $schema_product_url,
);
if ($schema_breadcrumb_id !== '') {
    $schema_product['breadcrumb'] = array('@id' => $schema_breadcrumb_id);
}

/* Oferta actual: precio, moneda y disponibilidad deben coincidir con la ficha. */
$schema_active_price = $taxocommerce_templates_has_supplier_price_source ? (float) ( $taxocommerce_templates_supplier_price_data['price'] ?? 0 ) : (float) $product->get_price();
if ($schema_active_price > 0 && $product->is_purchasable()) {
    $schema_currency = $taxocommerce_templates_has_supplier_price_source ? (string) $taxocommerce_templates_supplier_price_data['currency'] : get_woocommerce_currency();
    $schema_stock_map = array(
        'instock'     => 'https://schema.org/InStock',
        'outofstock'  => 'https://schema.org/OutOfStock',
        'onbackorder' => 'https://schema.org/BackOrder',
    );
    $schema_stock_status = $supplier_out_of_stock
        ? 'outofstock'
        : (string) $product->get_stock_status();

    $schema_offer = array(
        '@type'         => 'Offer',
        'url'           => $taxocommerce_templates_has_supplier_price_source ? esc_url_raw( $product->get_product_url() ) : $schema_product_url,
        'price'         => wc_format_decimal($schema_active_price, wc_get_price_decimals()),
        'priceCurrency' => $schema_currency,
    );
    if (isset($schema_stock_map[$schema_stock_status])) {
        $schema_offer['availability'] = $schema_stock_map[$schema_stock_status];
    }

    /*
     * Politicas Merchant globales. No duplicamos tarifas/plazos por producto:
     * cada Offer referencia la politica corporativa mediante @id.
     */
    if (!$taxocommerce_templates_has_supplier_price_source && function_exists('dht_template_schema_offer_merchant_policies')) {
        $schema_offer = array_merge(
            $schema_offer,
            dht_template_schema_offer_merchant_policies()
        );
    }

    $schema_regular_price = (float) $product->get_regular_price();
    if (!$taxocommerce_templates_has_supplier_price_source && $product->is_on_sale() && $schema_regular_price > $schema_active_price) {
        $schema_offer['priceSpecification'] = array(
            '@type'         => 'UnitPriceSpecification',
            'priceType'     => 'https://schema.org/StrikethroughPrice',
            'price'         => wc_format_decimal($schema_regular_price, wc_get_price_decimals()),
            'priceCurrency' => $schema_currency,
        );
    }

    $schema_product['offers'] = $schema_offer;
}

/* Ratings solo si son visibles en la propia plantilla. */
if ($rating_count >= 3 && (float) $average_rating > 0) {
    $schema_rating = array(
        '@type'       => 'AggregateRating',
        'ratingValue' => (float) $average_rating,
        'ratingCount' => (int) $rating_count,
        'bestRating'  => 5,
        'worstRating' => 1,
    );
    $schema_review_count = method_exists($product, 'get_review_count') ? (int) $product->get_review_count() : 0;
    if ($schema_review_count > 0) {
        $schema_rating['reviewCount'] = $schema_review_count;
    }
    $schema_product['aggregateRating'] = $schema_rating;
}

$schema_breadcrumb = array(
    '@type'           => 'BreadcrumbList',
    'itemListElement' => $breadcrumb_items,
);
if ($schema_breadcrumb_id !== '') {
    $schema_breadcrumb['@id'] = $schema_breadcrumb_id;
}

/*
 * Google Merchant Listing exige Product.name + Product.image + Product.offers.
 * Si falta una imagen real o una oferta real, no publicamos un Product incompleto:
 * mantenemos el BreadcrumbList y evitamos generar errores de datos estructurados.
 */
$schema_product_nodes = array();
if (!empty($schema_product['image']) && !empty($schema_product['offers'])) {
    $schema_product_nodes[] = $schema_product;
}
$schema_product_nodes[] = $schema_breadcrumb;

$schema_product_graph = array(
    '@context' => 'https://schema.org',
    '@graph'   => $schema_product_nodes,
);
?>
<script type="application/ld+json" id="dht-schema-product">
<?php echo wp_json_encode($schema_product_graph, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
</script>

<div class="dh-product-page dht-mobile-template">
  <nav class="dh-mobile-product-jump" aria-label="Product shortcuts">
    <a href="#dh-product-purchase"><?php echo $supplier_out_of_stock ? 'Availability' : 'Buy'; ?></a>
    <a href="#dh-product-description">Details</a>
    <?php if (!empty($product_specifications)) : ?><a href="#dh-product-specifications-title">Specifications</a><?php endif; ?>
  </nav>

  <div class="dh-product-layout dh-mobile-product-layout">

    <div class="dh-product-gallery">

      <?php if ($main_image_id) : ?>

        <div class="dh-gallery dh-gallery--stacked">

          <div class="dh-gallery-main">
            <?php echo wp_get_attachment_image($main_image_id, 'large', false, [
                'id'      => 'dh-main-img',
                'loading' => 'eager',
            ]); ?>
          </div>

          <?php
          /*
           * Miniaturas mixtas:
           * - imágenes locales de WooCommerce;
           * - imágenes externas complementarias de seo_supplier_images.
           *
           * Si existe imagen local principal, omitimos la externa marcada como
           * principal para evitar duplicar visualmente la misma portada.
           */
          $external_complementary_images = array_values(array_filter(
              $external_images,
              static function ($external_image) {
                  return empty($external_image['is_primary']);
              }
          ));

          $mixed_thumb_count = count($gallery_ids) + count($external_complementary_images);
          ?>

          <?php if ($mixed_thumb_count > 1) : ?>
            <div class="dh-gallery-thumbs">

              <?php foreach ($gallery_ids as $id) : ?>
                <?php
                $large = wp_get_attachment_image_url($id, 'large');
                ?>

                <button
                  type="button"
                  class="dh-gallery-thumb"
                  data-large="<?php echo esc_url($large); ?>"
                  aria-label="View product image"
                >
                  <?php echo wp_get_attachment_image($id, 'thumbnail'); ?>
                </button>
              <?php endforeach; ?>

              <?php foreach ($external_complementary_images as $external_image) : ?>
                <button
                  type="button"
                  class="dh-gallery-thumb dh-gallery-thumb--external"
                  data-large="<?php echo esc_url($external_image['url']); ?>"
                  aria-label="View additional product image"
                >
                  <img
                    src="<?php echo esc_url($external_image['url']); ?>"
                    alt=""
                    loading="lazy"
                    decoding="async"
                  >
                </button>
              <?php endforeach; ?>

            </div>
          <?php endif; ?>

        </div>

      <?php elseif (!empty($external_images)) : ?>

        <?php $external_main = $external_images[0]['url']; ?>
        <div class="dh-gallery dh-gallery--stacked dh-gallery--external">

          <div class="dh-gallery-main">
            <img
              id="dh-main-img"
              src="<?php echo esc_url($external_main); ?>"
              alt="<?php echo esc_attr($product->get_name()); ?>"
              loading="eager"
              decoding="async"
            >
          </div>

          <?php if (count($external_images) > 1) : ?>
            <div class="dh-gallery-thumbs">
              <?php foreach ($external_images as $external_image) : ?>
                <button
                  type="button"
                  class="dh-gallery-thumb"
                  data-large="<?php echo esc_url($external_image['url']); ?>"
                  aria-label="View product image"
                >
                  <img
                    src="<?php echo esc_url($external_image['url']); ?>"
                    alt=""
                    loading="lazy"
                    decoding="async"
                  >
                </button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

        </div>

      <?php else : ?>

        <div class="dh-product-no-image">
          <?php echo wp_kses_post(wc_placeholder_img('woocommerce_single')); ?>
        </div>

      <?php endif; ?>

    </div>

    <section class="dh-product-summary">

      <h1 class="dh-product-title"><?php the_title(); ?></h1>

      <div class="dh-product-reference">

        <?php if ($rating_count > 0) : ?>
          <a class="dh-product-rating" href="#reviews">
            <span class="dh-product-rating__value"><?php echo esc_html(number_format((float) $average_rating, 1, '.', ',')); ?></span>
            <?php
            echo wp_kses_post(wc_get_rating_html(
                $average_rating,
                $rating_count
            ));
            ?>
            <span><?php echo intval($rating_count); ?> reviews</span>
          </a>
        <?php endif; ?>

        <?php if ($sku !== '') : ?>
          <span class="dh-product-reference-item">SKU: <?php echo esc_html($sku); ?></span>
        <?php endif; ?>

      </div>

      <div class="dh-product-mini-meta" aria-label="Quick product details">
        <?php if (!empty($classification_category_terms)) : ?>
          <?php $mini_category = end($classification_category_terms); ?>
          <?php $mini_category_url = $mini_category instanceof WP_Term ? get_term_link($mini_category) : ''; ?>
          <?php if ($mini_category instanceof WP_Term && !is_wp_error($mini_category_url)) : ?>
            <a href="<?php echo esc_url($mini_category_url); ?>"><?php echo esc_html($mini_category->name); ?></a>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php if (!empty($product_decision_specifications)) : ?>
        <div class="dh-product-decision" aria-label="Key product details">
          <span class="dh-product-decision__kicker">Key details</span>
          <dl class="dh-product-decision__grid">
            <?php foreach ($product_decision_specifications as $decision_specification) : ?>
              <div class="dh-product-decision__item">
                <dt><?php echo esc_html($decision_specification['label']); ?></dt>
                <dd><?php echo esc_html($decision_specification['value']); ?></dd>
              </div>
            <?php endforeach; ?>
          </dl>
        </div>
      <?php endif; ?>

      <?php if ($short_description !== '') : ?>
        <div class="dh-product-excerpt dh-product-excerpt--summary">
          <?php
          echo wp_kses_post(apply_filters(
              'woocommerce_short_description',
              $short_description
          ));
          ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($technical_tags)) : ?>
        <div class="dh-product-applications" aria-label="Applications and features">
          <span class="dh-product-applications__label">Applications and features</span>
          <div class="dh-product-applications__items">
            <?php foreach (array_slice($technical_tags, 0, 5) as $public_tag) : ?>
              <span><?php echo esc_html($public_tag); ?></span>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endif; ?>

      <div class="dh-commerce-stack">

        <div id="dh-product-purchase" class="dh-buybox-card">

          <div class="dh-price-card dh-price-card--buybox">
            <div class="dh-price">
              <?php
              /*
               * El importador guarda en WooCommerce el PVP final calculado sobre
               * precio_con_iva del proveedor. No volvemos a sumar IVA aquí.
               */
              $regular = (float) $product->get_regular_price();
              $sale    = (float) $product->get_sale_price();
              $current = (float) $product->get_price();
              ?>

              <?php if ($taxocommerce_templates_has_supplier_price_source) : ?>
                <?php if (null !== $taxocommerce_templates_supplier_price_data['price']) : ?>
                  <div class="dh-price-current">
                    <?php echo wp_kses_post(wc_price($taxocommerce_templates_supplier_price_data['price'], array('currency' => $taxocommerce_templates_supplier_price_data['currency']))); ?>
                  </div>
                  <div class="dh-tax-label">Supplier catalogue price</div>
                <?php else : ?>
                  <div class="dh-tax-label">Check price at supplier</div>
                <?php endif; ?>
              <?php elseif ($product->is_on_sale() && $sale > 0 && $regular > $sale) : ?>

                <div class="dh-price-current">
                  <?php echo wp_kses_post(wc_price($sale)); ?>
                </div>

                <div class="dh-price-old">
                  <span class="dh-label-old">Previous price</span>
                  <del><?php echo wp_kses_post(wc_price($regular)); ?></del>
                </div>

                <div class="dh-price-save">
                  <?php
                  $save    = $regular - $sale;
                  $percent = ($regular > 0) ? round(($save / $regular) * 100) : 0;
                  echo 'You save ' . wp_kses_post(wc_price($save)) . ' (' . intval($percent) . '%)';
                  ?>
                </div>

              <?php elseif ($current > 0) : ?>

                <div class="dh-price-current">
                  <?php echo wp_kses_post(wc_price($current)); ?>
                </div>

              <?php endif; ?>

              <?php if (!$taxocommerce_templates_has_supplier_price_source) : ?>
                <div class="dh-tax-label">Taxes calculated at checkout</div>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($supplier_out_of_stock) : ?>
            <?php dht_render_us_stock_alert_form($product_id); ?>
          <?php else : ?>
            <div class="dh-purchase-actions">
              <div class="dh-cart">
                <?php
                /*
                 * WooCommerce ya imprime el stock dentro del template de
                 * add-to-cart. No añadimos wc_get_stock_html() otra vez.
                 */
                woocommerce_template_single_add_to_cart();
                ?>
              </div>

              <?php if ($product->is_type('simple') && $product->is_purchasable() && $product->is_in_stock()) : ?>
                <?php
                $buy_now_url = add_query_arg(
                    array(
                        'add-to-cart' => $product_id,
                        'quantity'    => 1,
                    ),
                    wc_get_checkout_url()
                );
                ?>
                <a class="dh-buy-now-button" href="<?php echo esc_url($buy_now_url); ?>">Buy now</a>
              <?php endif; ?>
            </div>
          <?php endif; ?>

          <div class="dh-product-trust" aria-label="Purchase terms">
            <a href="<?php echo esc_url(dht_template_shipping_policy_url()); ?>"><span aria-hidden="true">🚚</span><strong>2–3 day shipping</strong></a>
            <div><span aria-hidden="true">🔒</span><strong>Secure payment</strong></div>
            <a href="<?php echo esc_url(dht_template_return_policy_url()); ?>"><span aria-hidden="true">↩️</span><strong>Returns</strong></a>
            <div><span aria-hidden="true">🛡️</span><strong>Warranty</strong></div>
          </div>


        </div>

      </div>
    </section>

  </div>

  <section class="dh-product-decision-assistant" aria-label="Check whether this product is right for you">
    <aside class="dht-assistant-cta dht-assistant-cta--product" aria-label="Ask the Shopping Assistant">
      <div class="dht-assistant-cta__copy">
        <span class="dht-assistant-cta__kicker">Check before you buy</span>
        <strong class="dht-assistant-cta__title">Is this product right for your needs?</strong>
        <p>Ask about use, compatibility, dimensions or features before making a decision.</p>
      </div>
      <div class="dht-assistant-cta__action">
        <form class="dht-assistant-cta__form" action="<?php echo esc_url(dht_template_dependiente_page_url()); ?>" method="get">
          <?php $us_assistant_input_id = wp_unique_id('dht-us-product-query-'); ?>
          <label class="screen-reader-text" for="<?php echo esc_attr($us_assistant_input_id); ?>">Describe what you need</label>
          <input id="<?php echo esc_attr($us_assistant_input_id); ?>" type="search" name="dep_q" value="<?php echo esc_attr('About "' . $product->get_name() . '": '); ?>" placeholder="Example: Is this suitable for my project?" autocomplete="off">
          <button type="submit">Ask the Shopping Assistant</button>
        </form>
      </div>
    </aside>
  </section>

  <section id="dh-product-description" class="dh-product-description dh-product-description--mobile">
    <div class="dh-product-section-heading">
      <span>Product information</span>
      <h2>Description</h2>
    </div>
    <div class="dh-product-description-content">
      <?php the_content(); ?>
    </div>
  </section>

  <?php if (!empty($product_specifications)) : ?>
    <section class="dh-product-specifications dh-product-specifications--mobile" aria-labelledby="dh-product-specifications-title">
      <div class="dh-product-section-heading">
        <span>Technical details</span>
        <h2 id="dh-product-specifications-title">Technical specifications</h2>
      </div>
      <dl class="dh-product-specifications-list">
        <?php foreach ($product_specifications as $specification) : ?>
          <div class="dh-product-specification-row">
            <dt><?php echo esc_html($specification['label']); ?></dt>
            <dd><?php echo esc_html($specification['value']); ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
    </section>
  <?php endif; ?>

  <?php if (!empty($classification_category_terms) || !empty($technical_tags)) : ?>
    <section class="dh-product-classification-section dh-product-classification-section--secondary" aria-label="Related categories and uses">
      <div class="dh-product-classification">
        <div class="dh-product-classification__chips">
          <?php foreach ($classification_category_terms as $product_category_term) : ?>
            <?php $product_category_url = get_term_link($product_category_term); ?>
            <?php if (!is_wp_error($product_category_url)) : ?>
              <a class="dh-product-chip dh-product-chip--category" href="<?php echo esc_url($product_category_url); ?>"><?php echo esc_html($product_category_term->name); ?></a>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php foreach (array_slice($technical_tags, 0, 5) as $tag) : ?>
            <span class="dh-product-chip dh-product-chip--semantic"><?php echo esc_html($tag); ?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>

  <div class="dh-product-complementary">
    <header class="dh-product-complementary__header">
      <span>Additional information</span>
      <h2>More about this product</h2>
      <p>Comparisons, guides, technical content and external experiences to help you evaluate the product in more depth.</p>
    </header>

  <?php
  /*
   * Contenido contextual persistido.
   * La selección y el render viven en template-helpers.php para mantener
   * idéntico contrato funcional en desktop y móvil.
   */
  if (function_exists('dht_template_render_product_context_blocks')) {
      dht_template_render_product_context_blocks($product_id);
  }
  ?>


  <?php if (!empty($product_faqs)) : ?>
    <section class="dht-product-faq-section" aria-label="Shopping Assistant questions and answers">
      <div class="dht-category-knowledge-row">
        <details class="dht-category-knowledge-card">
          <summary>
            <span>Shopping Assistant questions and answers</span>
            <small><?php echo esc_html(number_format((int) count($product_faqs), 0, '.', ',')); ?> questions</small>
            <span class="dht-category-knowledge-card__icon" aria-hidden="true"></span>
          </summary>
          <div class="dht-category-knowledge-card__body dht-category-dependiente-qa">
            <?php foreach ($product_faqs as $product_faq) : ?>
              <details
                class="dht-category-dependiente-qa__item"
                data-seo-faq-id="<?php echo esc_attr((string) $product_faq->id); ?>"
              >
                <summary><?php echo esc_html($product_faq->question); ?></summary>
                <div class="dht-category-dependiente-qa__answer">
                  <?php echo wp_kses_post($product_faq->answer); ?>
                </div>
              </details>
            <?php endforeach; ?>
          </div>
        </details>
      </div>
    </section>
  <?php endif; ?>

  </div>

  <section id="reviews" class="dh-product-reviews dh-product-customer-reviews">
    <h2>Customer reviews</h2>
    <?php comments_template(); ?>
  </section>

  <section class="dh-related-products">
    <h2>Related products</h2>
    <?php
    $related_ids = function_exists('wc_get_related_products')
        ? wc_get_related_products($product_id, 4, array($product_id))
        : array();
    $related_products = array();
    foreach ((array) $related_ids as $related_id) {
        $related_product = wc_get_product($related_id);
        if ($related_product && is_a($related_product, 'WC_Product')) {
            $related_products[] = $related_product;
        }
    }
    if ($related_products) {
        dht_shared_render_product_grid($related_products, 'dht-related-product-grid', 3);
    } else {
        echo '<p>' . esc_html__( 'No related products are available.', 'taxocommerce-templates' ) . '</p>';
    }
    ?>
  </section>

  <?php
  if (function_exists('dht_render_amazon_product_block')) {
      dht_render_amazon_product_block($product, array(
          'limit' => 6,
          'title' => 'More options on Amazon',
          'mode'  => 'dynamic',
      ));
  }
  ?>

  <?php
  // VEVOR afiliado: productos descartados + ignorados, renderizados al final de la ficha.
  $vevor_template = __DIR__ . '/template-vevor-affiliate.php';
  if (is_readable($vevor_template)) {
      include $vevor_template;
  }
  ?>

</div>

<script>
(function () {
    const purchaseBox = document.getElementById('dh-product-purchase');
    if (!purchaseBox) {
        return;
    }

    const quantity = purchaseBox.querySelector('.quantity');
    const input = quantity ? quantity.querySelector('input.qty') : null;
    if (!quantity || !input || quantity.classList.contains('dh-qty-stepper')) {
        return;
    }

    quantity.classList.add('dh-qty-stepper');

    const minus = document.createElement('button');
    minus.type = 'button';
    minus.className = 'dh-qty-button dh-qty-button--minus';
    minus.setAttribute('aria-label', 'Decrease quantity');
    minus.textContent = '−';

    const plus = document.createElement('button');
    plus.type = 'button';
    plus.className = 'dh-qty-button dh-qty-button--plus';
    plus.setAttribute('aria-label', 'Increase quantity');
    plus.textContent = '+';

    quantity.insertBefore(minus, input);
    quantity.appendChild(plus);
})();

document.addEventListener('click', function (event) {

    const quantityButton = event.target.closest('.dh-qty-button');
    if (quantityButton) {
        event.preventDefault();

        const stepper = quantityButton.closest('.dh-qty-stepper');
        const input = stepper ? stepper.querySelector('input.qty') : null;
        if (!input) {
            return;
        }

        const step = parseFloat(input.step) > 0 ? parseFloat(input.step) : 1;
        const min = input.min !== '' && Number.isFinite(parseFloat(input.min)) ? parseFloat(input.min) : 1;
        const max = input.max !== '' && Number.isFinite(parseFloat(input.max)) ? parseFloat(input.max) : Infinity;
        let value = Number.isFinite(parseFloat(input.value)) ? parseFloat(input.value) : min;

        value += quantityButton.classList.contains('dh-qty-button--plus') ? step : -step;
        value = Math.max(min, Math.min(max, value));

        input.value = String(value);
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        return;
    }

    const buyNowButton = event.target.closest('.dh-buy-now-button');

    if (buyNowButton) {
        event.preventDefault();

        let buyNowUrl;
        try {
            buyNowUrl = new URL(buyNowButton.href, window.location.origin);
        } catch (error) {
            window.location.href = buyNowButton.href;
            return;
        }

        const purchaseBox = buyNowButton.closest('#dh-product-purchase');
        const quantityInput = purchaseBox ? purchaseBox.querySelector('input.qty') : null;
        const quantity = quantityInput ? parseFloat(quantityInput.value) : 1;

        buyNowUrl.searchParams.set('quantity', Number.isFinite(quantity) && quantity > 0 ? quantity : 1);
        window.location.href = buyNowUrl.toString();
        return;
    }
    const thumbButton = event.target.closest('.dh-gallery-thumb');

    if (thumbButton) {
        const mainImage = document.getElementById('dh-main-img');

        if (mainImage && thumbButton.dataset.large) {
            mainImage.src = thumbButton.dataset.large;
            mainImage.removeAttribute('srcset');
        }
    }

    const copyButton = event.target.closest('.dh-copy-sku');

    if (copyButton && copyButton.dataset.sku) {
        const originalText = copyButton.textContent;
        const markCopied = function () {
            copyButton.textContent = 'Copied';
            window.setTimeout(function () {
                copyButton.textContent = originalText;
            }, 1500);
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(copyButton.dataset.sku).then(markCopied).catch(function () {});
        }
    }
});
</script>

<?php dht_template_render_footer(); ?>