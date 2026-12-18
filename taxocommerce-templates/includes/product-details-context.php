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

require_once __DIR__ . '/class-tct-product-blocks.php';
$external_images = TaxoCommerce_Templates_Product_Blocks::external_images( $product_id );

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

$product_specifications = TaxoCommerce_Templates_Product_Blocks::specifications( $product, $taxocommerce_templates_product_labels_en );
