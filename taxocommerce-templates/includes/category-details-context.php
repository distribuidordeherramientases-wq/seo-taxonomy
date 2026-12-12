<?php
/** Shared category SEO, description fallback and structured data context. */
defined('ABSPATH') || exit;

/* ==========================================================
   DATOS SEO
========================================================== */

global $wpdb;

/*
 * Excerpt canonico: el editor de categorias lo guarda en seo_nodes.
 * Se conserva el term meta solo como respaldo legacy.
 */
$excerpt = (string) TCT_DB::get_var(
    $wpdb->prepare(
        "SELECT keywords
         FROM %i
         WHERE object_type = 'category'
           AND object_id = %d
           AND seo_role = 'excerpt'
           AND status = 1
         ORDER BY updated_at DESC, id DESC
         LIMIT 1", $wpdb->prefix . 'seo_nodes',
        $term->term_id
    )
);

if (trim(wp_strip_all_tags($excerpt)) === '') {
    $excerpt = (string) get_term_meta($term->term_id, 'seo_excerpt', true);
}

$keywords = (string) TCT_DB::get_var(
    $wpdb->prepare(
        "SELECT keywords
         FROM %i
         WHERE object_type = 'category'
           AND object_id = %d
           AND seo_role = 'category'
           AND status = 1
         ORDER BY id DESC
         LIMIT 1", $wpdb->prefix . 'seo_nodes',
        $term->term_id
    )
);

$category_description = (string) TCT_DB::get_var(
    $wpdb->prepare(
        "SELECT keywords
         FROM %i
         WHERE object_type = 'category'
           AND object_id = %d
           AND seo_role = 'description'
           AND status = 1
         ORDER BY updated_at DESC, id DESC
         LIMIT 1", $wpdb->prefix . 'seo_nodes',
        $term->term_id
    )
);

if (trim(wp_strip_all_tags($category_description)) === '') {
    $category_description = (string) term_description($term->term_id);
}

$category_description_plain = trim(wp_strip_all_tags($category_description));

/*
 * Preguntas y respuestas de Dependiente.
 * Internamente siguen almacenadas en seo_faq; el cambio es de presentacion
 * publica en la categoria, no de contrato de datos.
 */
$faq_table = $wpdb->prefix . 'seo_faq';
$category_faqs = (array) TCT_DB::get_results(
    $wpdb->prepare(
        "SELECT id, question, answer
         FROM %i
         WHERE object_type = %d
           AND object_id = %d
           AND active = 1
         ORDER BY sort_order ASC, id ASC", $faq_table,
        2,
        $term->term_id
    )
);

$category_tags = array_values(
    array_filter(
        array_map(
            'trim',
            explode(',', $keywords)
        )
    )
);


/* ==========================================================
   IMAGEN
========================================================== */

$thumbnail_id = get_term_meta(
    $term->term_id,
    'thumbnail_id',
    true
);

$category_image = dht_template_term_image_url($term->term_id, 'large', true);

if (!$category_image) {
    $category_image = dht_template_placeholder_image_url('woocommerce_single');
}


/* ==========================================================
   JSON-LD GOOGLE: COLLECTIONPAGE + ITEMLIST + BREADCRUMBLIST
========================================================== */
$subcats_json = get_terms(array(
    'taxonomy'   => 'product_cat',
    'parent'     => $term->term_id,
    'hide_empty' => true,
));

$item_list = array();
if (!is_wp_error($subcats_json)) {
    foreach ($subcats_json as $cat) {
        $term_link = get_term_link($cat);
        if (is_wp_error($term_link)) {
            continue;
        }

        $item_list[] = array(
            '@type'    => 'ListItem',
            'position' => count($item_list) + 1,
            'name'     => $cat->name,
            'item'     => $term_link,
        );
    }
}

$current_term_link = get_term_link($term);
$category_url = is_wp_error($current_term_link) ? '' : esc_url_raw((string) $current_term_link);
$collection_id = $category_url !== '' ? $category_url . '#collection' : '';
$item_list_id = $category_url !== '' ? $category_url . '#subcategories' : '';
$breadcrumb_id = $category_url !== '' ? $category_url . '#breadcrumb' : '';

$breadcrumb_items = array(
    array(
        '@type'    => 'ListItem',
        'position' => 1,
        'name'     => $taxocommerce_templates_category_labels_en ? 'Home' : 'Inicio',
        'item'     => trailingslashit(home_url('/')),
    ),
);

$ancestor_ids = array_reverse(get_ancestors($term->term_id, 'product_cat', 'taxonomy'));
foreach ($ancestor_ids as $ancestor_id) {
    $ancestor = get_term(absint($ancestor_id), 'product_cat');
    if (!$ancestor || is_wp_error($ancestor)) {
        continue;
    }

    $ancestor_link = get_term_link($ancestor);
    if (is_wp_error($ancestor_link)) {
        continue;
    }

    $breadcrumb_items[] = array(
        '@type'    => 'ListItem',
        'position' => count($breadcrumb_items) + 1,
        'name'     => $ancestor->name,
        'item'     => $ancestor_link,
    );
}

$breadcrumb_items[] = array(
    '@type'    => 'ListItem',
    'position' => count($breadcrumb_items) + 1,
    'name'     => $term->name,
    'item'     => $category_url,
);

$collection = array(
    '@type' => 'CollectionPage',
    'name'  => $term->name,
    'url'   => $category_url,
);
if ($collection_id !== '') {
    $collection['@id'] = $collection_id;
}

$schema_category_description = trim(wp_strip_all_tags((string) $category_description));
if ($schema_category_description !== '') {
    $collection['description'] = $schema_category_description;
}
if ($breadcrumb_id !== '') {
    $collection['breadcrumb'] = array('@id' => $breadcrumb_id);
}
if (!empty($item_list) && $item_list_id !== '') {
    $collection['mainEntity'] = array('@id' => $item_list_id);
}

$schema_graph = array($collection);

if (!empty($item_list)) {
    $subcategories = array(
        '@type'           => 'ItemList',
        'name'            => ($taxocommerce_templates_category_labels_en ? 'Subcategories of ' : 'Subcategorías de ') . $term->name,
        'numberOfItems'   => count($item_list),
        'itemListElement' => $item_list,
    );
    if ($item_list_id !== '') {
        $subcategories['@id'] = $item_list_id;
    }
    $schema_graph[] = $subcategories;
}

$breadcrumb = array(
    '@type'           => 'BreadcrumbList',
    'itemListElement' => $breadcrumb_items,
);
if ($breadcrumb_id !== '') {
    $breadcrumb['@id'] = $breadcrumb_id;
}
$schema_graph[] = $breadcrumb;

$json = array(
    '@context' => 'https://schema.org',
    '@graph'   => $schema_graph,
);
