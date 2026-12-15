<?php
/**
 * Front page comercial / marketplace - ESCRITORIO.
 * Plantilla fisica independiente para este entorno.
 */

defined('ABSPATH') || exit;

require_once __DIR__ . '/template-helpers.php';

$taxocommerce_templates_body_front = class_exists('TCT_Body_Publication',false) ? TCT_Body_Publication::front_layout('desktop') : null;
if (is_array($taxocommerce_templates_body_front)) { wp_enqueue_style('tct-header-public',TCT_URL . 'assets/header-public.css',array(),TCT_VERSION); }

dht_template_render_header();

global $wpdb;

/* ==========================================================
   JSON-LD GOOGLE: ORGANIZATION + WEBSITE
   Solo en portada. No se inventan datos corporativos ausentes.
========================================================== */
$schema_home_url = trailingslashit(home_url('/'));
$schema_site_name = trim((string) get_bloginfo('name'));
$schema_language = trim((string) get_bloginfo('language'));
$schema_organization_id = $schema_home_url . '#organization';
$schema_website_id = $schema_home_url . '#website';
$schema_logo_candidate = function_exists('dht_shared_site_logo_candidate')
    ? dht_shared_site_logo_candidate()
    : null;

$schema_organization = array(
    '@type' => 'Organization',
    '@id'   => $schema_organization_id,
    'name'  => $schema_site_name,
    'url'   => $schema_home_url,
);

/* Politicas Merchant globales referenciadas por los Offer de producto. */
if (function_exists('dht_template_schema_merchant_organization_properties')) {
    $schema_organization = array_merge(
        $schema_organization,
        dht_template_schema_merchant_organization_properties()
    );
}

if (!empty($schema_logo_candidate['url'])) {
    $schema_organization['logo'] = array(
        '@type' => 'ImageObject',
        'url'   => esc_url_raw((string) $schema_logo_candidate['url']),
    );
}

$schema_website = array(
    '@type'     => 'WebSite',
    '@id'       => $schema_website_id,
    'name'      => $schema_site_name,
    'url'       => $schema_home_url,
    'publisher' => array('@id' => $schema_organization_id),
);

if ($schema_language !== '') {
    $schema_website['inLanguage'] = $schema_language;
}

$schema_front = array(
    '@context' => 'https://schema.org',
    '@graph'   => array($schema_organization, $schema_website),
);
?>
<script type="application/ld+json" id="dht-schema-front">
<?php echo wp_json_encode($schema_front, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>
</script>
<?php
if (is_array($taxocommerce_templates_body_front)) {
    $taxocommerce_templates_body_html = TCT_Body_Publication::render($taxocommerce_templates_body_front,'desktop',get_queried_object_id(),$GLOBALS['tct_template_country']);
    if ('' !== $taxocommerce_templates_body_html) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes dynamic values and uses native WordPress/WooCommerce content APIs.
        echo $taxocommerce_templates_body_html;
        dht_template_render_footer();
        return;
    }
}

/* ==========================================================
   IMAGENES DE PRODUCTO
   Orden estricto y sin prechequeos HTTP desde PHP:
   1) Media / biblioteca local
   2) Tabla de imagenes de proveedor, en orden
   3) Logo del sitio

   Si una imagen falla en el navegador, onerror prueba la siguiente
   candidata. Esto evita una peticion HTTP previa por imagen y permite
   que un proveedor tenga varias URLs aunque alguna este rota.
========================================================== */
if (!function_exists('dht_template_add_attachment_candidates')) {
    function dht_template_add_attachment_candidates(&$candidates, $attachment_id, $size = 'woocommerce_thumbnail', $source = 'media') {
        $attachment_id = absint($attachment_id);
        if ($attachment_id < 1 || !wp_attachment_is_image($attachment_id)) {
            return;
        }

        $urls = array(
            wp_get_attachment_image_url($attachment_id, $size),
            wp_get_attachment_image_url($attachment_id, 'full'),
        );

        foreach ($urls as $url) {
            $url = $url ? esc_url_raw($url) : '';
            if ($url) {
                $candidates[] = array(
                    'attachment_id' => $attachment_id,
                    'url'           => $url,
                    'source'        => $source,
                );
            }
        }
    }
}

if (!function_exists('dht_template_get_media_product_image_candidates')) {
    function dht_template_get_media_product_image_candidates($product_id, $size = 'woocommerce_thumbnail') {
        global $wpdb;

        $product_id = absint($product_id);
        if ($product_id < 1) {
            return array();
        }

        $candidates = array();
        $product = function_exists('wc_get_product') ? wc_get_product($product_id) : null;

        /* WooCommerce: destacada y galeria son siempre la primera prioridad. */
        if ($product && is_a($product, 'WC_Product')) {
            dht_template_add_attachment_candidates($candidates, $product->get_image_id(), $size, 'media');
            foreach ((array) $product->get_gallery_image_ids() as $gallery_id) {
                dht_template_add_attachment_candidates($candidates, $gallery_id, $size, 'media');
            }
        }

        /* Indice Media SEO. */
        $usage_table = function_exists('seo_images_table_usages')
            ? seo_images_table_usages()
            : $wpdb->prefix . 'seo_media_usos';
        $images_table = function_exists('seo_images_table_images')
            ? seo_images_table_images()
            : $wpdb->prefix . 'seo_media_imagenes';

        static $media_tables_available = array();
        $media_key = $usage_table . '|' . $images_table;
        if (!array_key_exists($media_key, $media_tables_available)) {
            $usage_exists = TCT_DB::get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($usage_table)));
            $images_exists = TCT_DB::get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($images_table)));
            $media_tables_available[$media_key] = ($usage_exists === $usage_table && $images_exists === $images_table);
        }

        if ($media_tables_available[$media_key]) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- Media table names come from internal helpers and both tables are existence-checked above.
            $rows = TCT_DB::get_results(
                $wpdb->prepare(
                    "SELECT u.attachment_id, u.tipo_uso, i.url_origen
                     FROM %i u
                     LEFT JOIN %i i ON i.attachment_id = u.attachment_id
                     WHERE u.object_id = %d
                       AND u.object_type = 'product'
                     ORDER BY CASE u.tipo_uso
                         WHEN 'featured' THEN 1
                         WHEN 'gallery' THEN 2
                         WHEN 'content' THEN 3
                         ELSE 9 END ASC,
                         u.fecha DESC", $usage_table, $images_table,
                    $product_id
                )
            );

            foreach ((array) $rows as $row) {
                $attachment_id = absint($row->attachment_id ?? 0);
                if ($attachment_id > 0) {
                    dht_template_add_attachment_candidates($candidates, $attachment_id, $size, 'media');
                }

                /* URL de origen como ultimo recurso dentro del bloque Media. */
                $external_url = isset($row->url_origen) ? esc_url_raw($row->url_origen) : '';
                if ($external_url && in_array(strtolower((string) wp_parse_url($external_url, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                    $candidates[] = array(
                        'attachment_id' => 0,
                        'url'           => $external_url,
                        'source'        => 'media-origin',
                    );
                }
            }
        }

        return $candidates;
    }
}

if (!function_exists('dht_template_get_supplier_product_image_candidates')) {
    function dht_template_get_supplier_product_image_candidates($product_id) {
        global $wpdb;

        $product_id = absint($product_id);
        if ($product_id < 1) {
            return array();
        }

        $candidates = array();
        $supplier_table = esc_sql( $wpdb->prefix . 'seo_supplier_images' );
        static $supplier_table_exists = null;

        if (null === $supplier_table_exists) {
            $supplier_table_exists = TCT_DB::get_var(
                $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($supplier_table))
            ) === $supplier_table;
        }

        /* Todas las URLs activas: principal primero y luego el resto. */
        if ($supplier_table_exists) {
            $supplier_urls = TCT_DB::get_col(
                $wpdb->prepare(
                    "SELECT image_url
                     FROM %i
                     WHERE product_id = %d
                       AND status = 'active'
                       AND image_url IS NOT NULL
                       AND TRIM(image_url) <> ''
                     ORDER BY is_primary DESC, position ASC, id ASC", $supplier_table,
                    $product_id
                )
            );

            foreach ((array) $supplier_urls as $supplier_url) {
                $supplier_url = esc_url_raw($supplier_url);
                if ($supplier_url && in_array(strtolower((string) wp_parse_url($supplier_url, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                    $candidates[] = array(
                        'attachment_id' => 0,
                        'url'           => $supplier_url,
                        'source'        => 'supplier',
                    );
                }
            }
        }

        /* Compatibilidad con el indice/API: se deduplicara despues. */
        if (function_exists('seo_supplier_v2_external_primary_url')) {
            $supplier_url = esc_url_raw(seo_supplier_v2_external_primary_url($product_id));
            if ($supplier_url && in_array(strtolower((string) wp_parse_url($supplier_url, PHP_URL_SCHEME)), array('http', 'https'), true)) {
                $candidates[] = array(
                    'attachment_id' => 0,
                    'url'           => $supplier_url,
                    'source'        => 'supplier',
                );
            }
        }

        return $candidates;
    }
}

if (!function_exists('dht_template_get_site_logo_candidate')) {
    function dht_template_get_site_logo_candidate() {
        $logo_id = absint(get_theme_mod('custom_logo'));
        if ($logo_id > 0 && wp_attachment_is_image($logo_id)) {
            $logo_url = wp_get_attachment_image_url($logo_id, 'medium');
            if (!$logo_url) {
                $logo_url = wp_get_attachment_image_url($logo_id, 'full');
            }
            if ($logo_url) {
                return array(
                    'attachment_id' => $logo_id,
                    'url'           => esc_url_raw($logo_url),
                    'source'        => 'logo',
                );
            }
        }

        $site_icon = function_exists('get_site_icon_url') ? get_site_icon_url(512) : '';
        if ($site_icon) {
            return array(
                'attachment_id' => 0,
                'url'           => esc_url_raw($site_icon),
                'source'        => 'logo',
            );
        }

        return null;
    }
}

if (!function_exists('dht_template_get_product_image_candidates')) {
    function dht_template_get_product_image_candidates($product_id, $size = 'woocommerce_thumbnail') {
        static $cache = array();

        $cache_key = absint($product_id) . '|' . (string) $size;
        if (isset($cache[$cache_key])) {
            return $cache[$cache_key];
        }

        $all = array_merge(
            dht_template_get_media_product_image_candidates($product_id, $size),
            dht_template_get_supplier_product_image_candidates($product_id)
        );

        $logo = dht_template_get_site_logo_candidate();
        if ($logo) {
            $all[] = $logo;
        }

        /* Elimina URLs repetidas conservando el primer origen/prioridad. */
        $seen = array();
        $unique = array();
        foreach ($all as $candidate) {
            $url = !empty($candidate['url']) ? esc_url_raw($candidate['url']) : '';
            if (!$url || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $candidate['url'] = $url;
            $unique[] = $candidate;
        }

        $cache[$cache_key] = $unique;
        return $unique;
    }
}

if (!function_exists('dht_template_get_external_product_image')) {
    function dht_template_get_external_product_image($product_id, $size = 'woocommerce_thumbnail') {
        $candidates = dht_template_get_product_image_candidates($product_id, $size);
        return !empty($candidates) ? $candidates[0] : null;
    }
}

if (!function_exists('dht_template_build_image_fallback_onerror')) {
    function dht_template_build_image_fallback_onerror($fallback_urls) {
        $urls = array();
        foreach ((array) $fallback_urls as $url) {
            $url = esc_url_raw($url);
            if ($url && !in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        if (empty($urls)) {
            return 'this.onerror=null;';
        }

        $json = wp_json_encode(
            array_values($urls),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return "var f={$json},i=parseInt(this.getAttribute('data-dht-fallback-index')||'0',10);"
            . "this.removeAttribute('srcset');this.removeAttribute('sizes');"
            . "if(i<f.length){this.setAttribute('data-dht-fallback-index',String(i+1));this.src=f[i];}"
            . "else{this.onerror=null;}";
    }
}

if (!function_exists('dht_template_product_image_external_fallback')) {
    function dht_template_product_image_external_fallback($image, $product, $size, $attr, $placeholder, $original = '') {
        if (!is_a($product, 'WC_Product')) {
            return $image;
        }

        $candidates = dht_template_get_product_image_candidates($product->get_id(), $size);
        if (empty($candidates)) {
            return $image;
        }

        $selected = array_shift($candidates);
        if (empty($selected['url'])) {
            return $image;
        }

        $fallback_urls = array();
        foreach ($candidates as $candidate) {
            if (!empty($candidate['url'])) {
                $fallback_urls[] = $candidate['url'];
            }
        }

        $attr = is_array($attr) ? $attr : array();
        $is_logo = isset($selected['source']) && 'logo' === $selected['source'];
        $alt = $is_logo ? get_bloginfo('name') : (!empty($attr['alt']) ? $attr['alt'] : $product->get_name());
        $onerror = dht_template_build_image_fallback_onerror($fallback_urls);

        if (!empty($selected['attachment_id'])) {
            $attachment_id = absint($selected['attachment_id']);
            $requested_url = wp_get_attachment_image_url($attachment_id, $size);

            /* Mantiene srcset para Media local; si falla, onerror lo elimina antes del fallback. */
            if ($requested_url && esc_url_raw($requested_url) === esc_url_raw($selected['url'])) {
                $local_attr = array_merge($attr, array(
                    'alt'                     => $alt,
                    'loading'                 => $attr['loading'] ?? 'lazy',
                    'decoding'                => 'async',
                    'class'                   => trim(($attr['class'] ?? '') . ' attachment-woocommerce_thumbnail size-woocommerce_thumbnail wp-post-image dht-product-image dht-media-product-image'),
                    'onerror'                 => $onerror,
                    'data-dht-fallback-index' => '0',
                ));

                $local = wp_get_attachment_image($attachment_id, $size, false, $local_attr);
                if ($local) {
                    return $local;
                }
            }
        }

        return sprintf(
            '<img src="%s" alt="%s" class="attachment-woocommerce_thumbnail size-woocommerce_thumbnail wp-post-image dht-product-image dht-%s-product-image" loading="lazy" decoding="async" data-dht-fallback-index="0" onerror="%s">',
            esc_url($selected['url']),
            esc_attr($alt),
            esc_attr($selected['source'] ?? 'external'),
            esc_attr($onerror)
        );
    }
}


$default_product_cat = absint(get_option('default_product_cat'));

$root_categories = get_terms(array(
    'taxonomy'   => 'product_cat',
    'hide_empty' => true,
    'parent'     => 0,
    // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Bounded WordPress storefront taxonomy or metadata query; routing and category filtering must be preserved.
    'exclude'    => $default_product_cat ? array($default_product_cat) : array(),
    'number'     => 16,
    'orderby'    => 'count',
    'order'      => 'DESC',
));

if (is_wp_error($root_categories)) {
    $root_categories = array();
}

$get_children = static function ($term_id, $limit = 4) use ($default_product_cat) {
    $children = get_terms(array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => true,
        'parent'     => absint($term_id),
        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Bounded WordPress storefront taxonomy or metadata query; routing and category filtering must be preserved.
        'exclude'    => $default_product_cat ? array($default_product_cat) : array(),
        'number'     => absint($limit),
        'orderby'    => 'count',
        'order'      => 'DESC',
    ));

    return is_wp_error($children) ? array() : $children;
};

$get_term_image = static function ($term, $size = 'medium_large') use ($wpdb) {
    if (!$term || is_wp_error($term)) {
        return '';
    }

    /* 1) Imagen real de la categoria. */
    $thumbnail_id = absint(get_term_meta($term->term_id, 'thumbnail_id', true));
    if ($thumbnail_id > 0 && wp_attachment_is_image($thumbnail_id)) {
        $url = wp_get_attachment_image_url($thumbnail_id, $size);
        if ($url) {
            return $url;
        }
    }

    /* 2) Producto representativo de la categoria: local o proveedor. */
    $product_ids = get_posts(array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        'posts_per_page' => 6,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'orderby'        => 'date',
        'order'          => 'DESC',
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded WordPress storefront taxonomy or metadata query; routing and category filtering must be preserved.
        'tax_query'      => array(array(
            'taxonomy'         => 'product_cat',
            'field'            => 'term_id',
            'terms'            => array(absint($term->term_id)),
            'include_children' => true,
        )),
    ));

    foreach ((array) $product_ids as $product_id) {
        $image_id = absint(get_post_thumbnail_id($product_id));
        if ($image_id > 0 && wp_attachment_is_image($image_id)) {
            $url = wp_get_attachment_image_url($image_id, $size);
            if ($url) {
                return $url;
            }
        }

        $external = dht_template_get_external_product_image($product_id);
        if (!empty($external['url'])) {
            return $external['url'];
        }
    }

    /* 3) Sin imagen util: mejor fondo neutro que una imagen enorme/incorrecta. */
    return '';
};

// The homepage only needs a small rotating VEVOR showcase.
 // Load published product IDs with one bounded lookup every two hours. No
 // international-market, category or catalogue-exclusion joins are needed.
$front_vevor_ids = get_transient( 'dht_front_vevor_showcase_ids_v1' );
if ( ! is_array( $front_vevor_ids ) ) {
    $front_vevor_ids = array_map(
        'absint',
        (array) TCT_DB::get_col(
            $wpdb->prepare(
                "SELECT p.ID FROM %i p
                 WHERE p.post_type = 'product'
                   AND p.post_status = 'publish'
                   AND EXISTS (
                       SELECT 1 FROM %i pm
                       WHERE pm.post_id = p.ID
                         AND pm.meta_key = %s
                         AND pm.meta_value = %s
                   )
                 ORDER BY p.ID DESC LIMIT %d",
                $wpdb->posts,
                $wpdb->postmeta,
                '_seo_proveedor',
                'VEVOR',
                180
            )
        )
    );
    $front_vevor_ids = array_values( array_unique( array_filter( $front_vevor_ids ) ) );
    shuffle( $front_vevor_ids );
    $front_vevor_ids = array_slice( $front_vevor_ids, 0, 12 );
    set_transient( 'dht_front_vevor_showcase_ids_v1', $front_vevor_ids, 2 * HOUR_IN_SECONDS );
}
$new_products = array();
if ( function_exists( 'wc_get_product' ) ) {
    foreach ( $front_vevor_ids as $front_vevor_id ) {
        $front_vevor_product = wc_get_product( absint( $front_vevor_id ) );
        if ( $front_vevor_product instanceof WC_Product && 'publish' === $front_vevor_product->get_status() ) {
            $new_products[] = $front_vevor_product;
        }
    }
}

$render_products = static function ( $products, $extra_class = '' ) {
    if ( empty( $products ) ) {
        echo '<p class="sf-empty">' . esc_html__( 'No hay productos VEVOR publicados disponibles.', 'taxocommerce-templates' ) . '</p>';
        return;
    }

    // These cards only open a product detail. Never offer a Spanish cart action
    // for an international affiliate product from the homepage.
    add_filter( 'woocommerce_product_get_image', 'dht_template_product_image_external_fallback', 20, 6 );
    echo '<ul class="products sf-products ' . esc_attr( $extra_class ) . '">';
    foreach ( $products as $product ) {
        if ( ! $product instanceof WC_Product ) {
            continue;
        }
        $url = get_permalink( $product->get_id() );
        if ( ! $url ) {
            continue;
        }
        echo '<li class="product type-product">';
        echo '<a class="woocommerce-LoopProduct-link woocommerce-loop-product__link" href="' . esc_url( $url ) . '">';
        echo wp_kses_post( $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) ) );
        echo '<h2 class="woocommerce-loop-product__title">' . esc_html( $product->get_name() ) . '</h2>';
        echo '</a>';
        echo '<a class="button" href="' . esc_url( $url ) . '">Ver producto</a>';
        echo '</li>';
    }
    echo '</ul>';
    remove_filter( 'woocommerce_product_get_image', 'dht_template_product_image_external_fallback', 20 );
};

/* Estructura editorial real: cluster -> hub primario -> hub secundario. */
$cluster_ids = array();
$hub_primary_ids = array();
$hub_secondary_by_primary = array();
$relations_table = esc_sql( $wpdb->prefix . 'seo_relations' );
$table_exists = TCT_DB::get_var($wpdb->prepare('SHOW TABLES LIKE %s', $relations_table));

if ($table_exists === $relations_table) {
    $cluster_ids = TCT_DB::get_col(
        $wpdb->prepare("SELECT source_id
         FROM %i
         WHERE source_type = 'cluster'
         GROUP BY source_id
         ORDER BY MIN(id) ASC
         LIMIT 12", $relations_table)
    );
    $cluster_ids = dht_template_public_post_ids($cluster_ids);

    /* Prioridad estrategica de portada: negocio profesional primero, despues automocion y bricolaje. */
    $cluster_weights = array(
        'equipamiento-profesional' => 300,
        'automocion'               => 200,
        'bricolaje'                => 100,
    );
    usort($cluster_ids, static function ($left, $right) use ($cluster_weights) {
        $left_key  = sanitize_title(get_the_title($left));
        $right_key = sanitize_title(get_the_title($right));
        $left_weight  = $cluster_weights[$left_key] ?? 0;
        $right_weight = $cluster_weights[$right_key] ?? 0;
        if ($left_weight === $right_weight) {
            return $left <=> $right;
        }
        return $right_weight <=> $left_weight;
    });
    $cluster_ids = dht_template_public_post_ids(array_slice($cluster_ids, 0, 3));

    $primary_from_targets = TCT_DB::get_col(
        $wpdb->prepare("SELECT target_id
         FROM %i
         WHERE target_type = 'hub_primary'
         GROUP BY target_id
         ORDER BY MIN(id) ASC
         LIMIT 30", $relations_table)
    );
    $primary_from_sources = TCT_DB::get_col(
        $wpdb->prepare("SELECT source_id
         FROM %i
         WHERE source_type = 'hub_primary'
         GROUP BY source_id
         ORDER BY MIN(id) ASC
         LIMIT 30", $relations_table)
    );
    $hub_primary_ids = dht_template_public_post_ids(array_merge($primary_from_targets, $primary_from_sources));

    /* La portada no muestra todos los hubs ni depende del orden de alta.
     * Reparte hasta ocho hubs entre los clusters visibles para representar
     * de forma equilibrada la arquitectura real del catalogo. */
    if (!empty($hub_primary_ids) && !empty($cluster_ids)) {
        $candidate_lookup = array_fill_keys(array_map('absint', $hub_primary_ids), true);
        $cluster_hub_rows = TCT_DB::get_results(
            $wpdb->prepare("SELECT source_id, target_id, MIN(id) AS sort_id
             FROM %i
             WHERE source_type = 'cluster'
               AND target_type = 'hub_primary'
               AND relation_type IN ('cluster_to_primary', 'cluster_to_hub_primary')
             GROUP BY source_id, target_id
             ORDER BY sort_id ASC", $relations_table)
        );
        $hubs_by_cluster = array();
        foreach ((array) $cluster_hub_rows as $row) {
            $cluster_id = absint($row->source_id ?? 0);
            $hub_id = absint($row->target_id ?? 0);
            if ($cluster_id < 1 || $hub_id < 1 || empty($candidate_lookup[$hub_id])) {
                continue;
            }
            $hubs_by_cluster[$cluster_id][] = $hub_id;
        }

        $selected_hubs = array();
        $max_front_hubs = 8;
        for ($round = 0; $round < $max_front_hubs && count($selected_hubs) < $max_front_hubs; $round++) {
            foreach ($cluster_ids as $cluster_id) {
                $candidate = $hubs_by_cluster[$cluster_id][$round] ?? 0;
                if ($candidate && !in_array($candidate, $selected_hubs, true)) {
                    $selected_hubs[] = $candidate;
                    if (count($selected_hubs) >= $max_front_hubs) {
                        break 2;
                    }
                }
            }
        }
        foreach ($hub_primary_ids as $candidate) {
            if (count($selected_hubs) >= $max_front_hubs) {
                break;
            }
            if (!in_array($candidate, $selected_hubs, true)) {
                $selected_hubs[] = $candidate;
            }
        }
        $hub_primary_ids = dht_template_public_post_ids($selected_hubs);
    } else {
        $hub_primary_ids = array_slice($hub_primary_ids, 0, 8);
    }

    if (!empty($hub_primary_ids)) {
        $primary_lookup = array_fill_keys(array_map('absint', $hub_primary_ids), true);
        $secondary_rows = TCT_DB::get_results(
            $wpdb->prepare("SELECT source_id, target_id, MIN(id) AS sort_id
             FROM %i
             WHERE source_type = 'hub_primary'
               AND target_type = 'hub_secondary'
               AND relation_type = 'hub_primary_to_hub_secondary'
             GROUP BY source_id, target_id
             ORDER BY sort_id ASC", $relations_table)
        );

        foreach ((array) $secondary_rows as $row) {
            $primary_id = absint($row->source_id ?? 0);
            $secondary_id = absint($row->target_id ?? 0);
            if ($primary_id < 1 || $secondary_id < 1 || empty($primary_lookup[$primary_id])) {
                continue;
            }
            if (!isset($hub_secondary_by_primary[$primary_id])) {
                $hub_secondary_by_primary[$primary_id] = array();
            }
            if (count($hub_secondary_by_primary[$primary_id]) >= 3) {
                continue;
            }
            if (get_post_status($secondary_id) === 'publish' && get_permalink($secondary_id)) {
                $hub_secondary_by_primary[$primary_id][] = $secondary_id;
            }
        }
    }
}

$get_cluster_image = static function ($cluster_id) use ($wpdb, $relations_table, $table_exists) {
    $image = dht_template_post_image_url($cluster_id, 'medium_large');
    if ($image || $table_exists !== $relations_table) {
        return $image;
    }

    $term_id = absint(
        TCT_DB::get_var(
            $wpdb->prepare(
                "SELECT target_id
                 FROM %i
                 WHERE source_type = 'cluster'
                   AND source_id = %d
                   AND target_type = 'product_cat'
                 ORDER BY id ASC
                 LIMIT 1", $relations_table,
                $cluster_id
            )
        )
    );

    return $term_id ? dht_template_term_image_url($term_id, 'medium_large', true) : '';
};

/* Portada comercial: interés real + campaña activa. */
$dht_front_top_categories = function_exists('dht_template_front_top_viewed_categories')
    ? dht_template_front_top_viewed_categories(4, 28)
    : array();

$dht_front_campaign = null;
$dht_front_campaign_products = array();
if (function_exists('seo_marketing_campaigns_get_public_active')) {
    foreach ((array) seo_marketing_campaigns_get_public_active() as $dht_campaign_candidate) {
        if (empty($dht_campaign_candidate['campaign']) || empty($dht_campaign_candidate['products'])) {
            continue;
        }
        $dht_front_campaign = $dht_campaign_candidate['campaign'];
        $dht_front_campaign_products = array_values((array) $dht_campaign_candidate['products']);
        break;
    }
}

/* Primera fila estructural: 3 clusters + hub primario de Taller. */
$dht_front_area_items = array();
foreach (array_slice((array) $cluster_ids, 0, 3) as $dht_cluster_id) {
    $dht_front_area_items[] = array(
        'type' => 'cluster',
        'id'   => absint($dht_cluster_id),
    );
}

$dht_taller_hub_id = 0;
foreach ((array) $hub_primary_ids as $dht_hub_id) {
    $dht_hub_search_text = remove_accents(strtolower(
        (string) get_the_title($dht_hub_id) . ' ' .
        (string) get_post_field('post_excerpt', $dht_hub_id) . ' ' .
        (string) get_post_field('post_content', $dht_hub_id)
    ));
    if (false !== strpos($dht_hub_search_text, 'taller')) {
        $dht_taller_hub_id = absint($dht_hub_id);
        break;
    }
}
if ($dht_taller_hub_id < 1 && !empty($hub_primary_ids)) {
    $dht_taller_hub_id = absint(reset($hub_primary_ids));
}
if ($dht_taller_hub_id > 0) {
    $dht_front_area_items[] = array(
        'type' => 'hub_primary',
        'id'   => $dht_taller_hub_id,
    );
}

$latest_posts = get_posts(array(
    'post_type'      => 'post',
    'post_status'    => 'publish',
    'posts_per_page' => 4,
    'orderby'        => 'date',
    'order'          => 'DESC',
    'no_found_rows'  => true,
));

$department_categories = array_slice($root_categories, 0, 8);
$more_categories = array_slice($root_categories, 8, 8);

/* Presentacion del Dependiente y servicio humano sin depender de archivos adicionales. */
$dht_service_url = home_url('/nuestro-servicio/');
$dht_phone_label = '+34 640 87 45 40';
$dht_phone_href  = 'tel:+34640874540';
$dht_whatsapp_url = 'https://wa.me/34640874540';

$dht_dependiente_image = '';

/*
 * La imagen del Dependiente se localiza por el archivo real de Media y no
 * solamente por el slug del attachment. WordPress puede modificar el slug
 * aunque el fichero siga llamandose dependiente.webp.
 */
$dht_dependiente_relative_file = '2026/09/dependiente.webp';
$dht_dependiente_ids = get_posts(array(
    'post_type'      => 'attachment',
    'post_status'    => 'inherit',
    'posts_per_page' => 1,
    'fields'         => 'ids',
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded WordPress storefront taxonomy or metadata query; routing and category filtering must be preserved.
    'meta_key'       => '_wp_attached_file',
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Bounded WordPress storefront taxonomy or metadata query; routing and category filtering must be preserved.
    'meta_value'     => $dht_dependiente_relative_file,
    'no_found_rows'  => true,
));

if (!empty($dht_dependiente_ids)) {
    $dht_dependiente_image = wp_get_attachment_image_url((int) $dht_dependiente_ids[0], 'large');
    if (!$dht_dependiente_image) {
        $dht_dependiente_image = wp_get_attachment_url((int) $dht_dependiente_ids[0]);
    }
}

/* Fallback directo al archivo si Media no devuelve el attachment. */
if (!$dht_dependiente_image) {
    $dht_upload_dir = wp_upload_dir();
    if (empty($dht_upload_dir['error']) && !empty($dht_upload_dir['baseurl'])) {
        $dht_dependiente_image = trailingslashit($dht_upload_dir['baseurl']) . $dht_dependiente_relative_file;
    }
}

$dht_dependiente_image = (string) apply_filters('dht_front_dependiente_image_url', $dht_dependiente_image);
?>



<main class="dht-storefront dht-storefront--desktop dht-front-structure" id="dht-storefront">
    <div class="sf-layout sf-layout--desktop">
        <section class="sf-dependiente-hero" aria-labelledby="dht-home-title">
            <div class="sf-shell">
                <div class="sf-dependiente-hero__grid">
                    <div class="sf-dependiente-hero__media">
                        <?php if ($dht_dependiente_image) : ?>
                            <img src="<?php echo esc_url($dht_dependiente_image); ?>" alt="Dependiente, asistente del catálogo" loading="eager">
                        <?php endif; ?>
                        <span>Tu Dependiente de confianza</span>
                    </div>

                    <div class="sf-dependiente-hero__main">
                        <span class="sf-eyebrow">Ayuda para elegir</span>
                        <h1 id="dht-home-title">¿Qué necesitas hacer?</h1>
                        <p class="sf-dependiente-hero__lead">Explícaselo al Dependiente y te ayudamos a encontrar la herramienta adecuada, aunque no sepas cómo se llama.</p>

                        <form class="sf-dependiente-hero__form" role="search" method="get" action="<?php echo esc_url(home_url('/dependiente/')); ?>">
                            <label class="screen-reader-text" for="dht-home-search">Describe qué necesitas hacer</label>
                            <input id="dht-home-search" type="search" name="dep_q" placeholder="Ej.: Necesito quitar unos tornillos muy duros de las ruedas del coche..." autocomplete="off">
                            <button type="submit">Preguntar al Dependiente</button>
                        </form>

                        <div class="sf-dependiente-hero__examples" aria-label="Ejemplos de preguntas">
                            <?php
                            $dht_dependiente_examples = array(
                                '¿Qué compresor necesito para pintar un coche?',
                                'Herramienta para cortar azulejos de gran formato',
                                'Taladro a batería para uso profesional intenso',
                            );
                            foreach ($dht_dependiente_examples as $dht_example) :
                                $dht_example_url = add_query_arg('dep_q', $dht_example, home_url('/dependiente/'));
                                ?>
                                <a href="<?php echo esc_url($dht_example_url); ?>"><?php echo esc_html($dht_example); ?></a>
                            <?php endforeach; ?>
                        </div>

                        <ul class="sf-dependiente-hero__proof">
                            <li>Te orienta por uso, medidas, compatibilidad y características.</li>
                            <li>Trabaja con productos de nuestro catálogo.</li>
                            <li>Puedes explicarte con tus propias palabras.</li>
                        </ul>
                    </div>

                    <aside class="sf-dependiente-hero__human" aria-label="Atención humana">
                        <span class="sf-service-kicker">Atención humana</span>
                        <strong>¿Prefieres hablar con una persona?</strong>
                        <p>Para dudas de compra, pedidos, entregas, devoluciones o incidencias.</p>
                        <a class="sf-dependiente-hero__whatsapp" href="<?php echo esc_url($dht_whatsapp_url); ?>" target="_blank" rel="noopener noreferrer">Hablar por WhatsApp</a>
                        <a class="sf-dependiente-hero__secondary" href="<?php echo esc_url($dht_service_url); ?>">Ver cómo te ayudamos <span aria-hidden="true">→</span></a>
                    </aside>
                </div>
            </div>
        </section>

        <section class="sf-front-benefits" aria-label="Ventajas del servicio">
            <div class="sf-shell sf-front-benefits__grid">
                <div class="sf-front-benefit"><span aria-hidden="true">🚚</span><div><strong>Envío gratis desde 50 €</strong><small>Península. Islas con tarifa específica.</small></div></div>
                <div class="sf-front-benefit"><span aria-hidden="true">◉</span><div><strong>Te acompañamos en el proceso</strong><small>Preventa, seguimiento, postventa y garantía.</small></div></div>
                <div class="sf-front-benefit"><span aria-hidden="true">↩</span><div><strong>Devoluciones e incidencias</strong><small>También con proveedores externos.</small></div></div>
                <div class="sf-front-benefit"><span aria-hidden="true">✓</span><div><strong>Compra con confianza</strong><small>Catálogo profesional y soporte cuando lo necesitas.</small></div></div>
            </div>
        </section>

        <section class="sf-front-commercial" aria-label="Interés y campañas">
            <div class="sf-shell sf-front-commercial__grid<?php echo empty($dht_front_campaign_products) ? ' sf-front-commercial__grid--single' : ''; ?>">
                <section class="sf-front-interest" aria-labelledby="dht-front-interest-title">
                    <div class="sf-front-panel-head">
                        <div>
                            <span class="sf-eyebrow">Más visitadas</span>
                            <h2 id="dht-front-interest-title">Lo que más interesa</h2>
                        </div>
                        <a href="<?php echo esc_url(dht_template_shop_url()); ?>">Ver catálogo <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="sf-front-interest-grid">
                        <?php foreach ($dht_front_top_categories as $dht_interest_term) :
                            $dht_interest_image = $get_term_image($dht_interest_term, 'woocommerce_thumbnail');
                            ?>
                            <a class="sf-front-interest-card" href="<?php echo esc_url(dht_template_safe_term_link($dht_interest_term)); ?>">
                                <span class="sf-front-interest-media">
                                    <?php if ($dht_interest_image) : ?>
                                        <img src="<?php echo esc_url($dht_interest_image); ?>" alt="<?php echo esc_attr($dht_interest_term->name); ?>" loading="lazy">
                                    <?php else : ?>
                                        <span class="sf-structure-placeholder" aria-hidden="true">Cat.</span>
                                    <?php endif; ?>
                                </span>
                                <strong><?php echo esc_html($dht_interest_term->name); ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php if (!empty($dht_front_campaign_products) && $dht_front_campaign) : ?>
                    <section class="sf-front-campaign" aria-labelledby="dht-front-campaign-title" data-front-campaign>
                        <div class="sf-front-panel-head">
                            <div>
                                <span class="sf-eyebrow">Campaña activa</span>
                                <h2 id="dht-front-campaign-title"><?php echo esc_html((string) $dht_front_campaign->name); ?></h2>
                            </div>
                            <?php if (count($dht_front_campaign_products) > 4) : ?>
                                <div class="sf-front-campaign-nav" aria-label="Cambiar productos de campaña">
                                    <button type="button" data-front-campaign-prev aria-label="Productos anteriores">‹</button>
                                    <button type="button" data-front-campaign-next aria-label="Productos siguientes">›</button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="sf-front-campaign-pages">
                            <?php foreach (array_chunk($dht_front_campaign_products, 4) as $dht_campaign_page_index => $dht_campaign_page) : ?>
                                <div class="sf-front-campaign-page<?php echo 0 === $dht_campaign_page_index ? ' is-active' : ''; ?>" data-front-campaign-page="<?php echo esc_attr((string) $dht_campaign_page_index); ?>"<?php echo 0 === $dht_campaign_page_index ? '' : ' hidden'; ?>>
                                    <?php foreach ($dht_campaign_page as $dht_product_item) :
                                        $dht_campaign_product = $dht_product_item['product'] ?? null;
                                        if (!$dht_campaign_product || !is_a($dht_campaign_product, 'WC_Product')) {
                                            continue;
                                        }
                                        $dht_campaign_url = function_exists('seo_marketing_performance_campaign_url')
                                            ? seo_marketing_performance_campaign_url($dht_front_campaign, absint($dht_product_item['id'] ?? 0), (string) ($dht_product_item['url'] ?? get_permalink($dht_campaign_product->get_id())))
                                            : (string) ($dht_product_item['url'] ?? get_permalink($dht_campaign_product->get_id()));
                                        $dht_campaign_image = function_exists('dht_shared_product_card_image_html')
                                            ? dht_shared_product_card_image_html(
                                                $dht_campaign_product,
                                                'woocommerce_thumbnail',
                                                3,
                                                array(
                                                    'loading' => 'lazy',
                                                    'alt'     => (string) ($dht_product_item['name'] ?? $dht_campaign_product->get_name()),
                                                )
                                            )
                                            : $dht_campaign_product->get_image('woocommerce_thumbnail');
                                        $dht_campaign_price = (float) ($dht_product_item['campaign_price'] ?? $dht_campaign_product->get_price());
                                        $dht_regular_price = (float) ($dht_product_item['regular_price'] ?? $dht_campaign_product->get_regular_price());
                                        ?>
                                        <a class="sf-front-campaign-card" href="<?php echo esc_url($dht_campaign_url); ?>">
                                            <span class="sf-front-campaign-media">
                                                <?php if (!empty($dht_product_item['discount_percent'])) : ?>
                                                    <span class="sf-front-campaign-discount">-<?php echo esc_html((string) absint($dht_product_item['discount_percent'])); ?>%</span>
                                                <?php endif; ?>
                                                <?php echo $dht_campaign_image; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                            </span>
                                            <strong><?php echo esc_html((string) ($dht_product_item['name'] ?? $dht_campaign_product->get_name())); ?></strong>
                                            <span class="sf-front-campaign-prices">
                                                <b><?php echo wp_kses_post(wc_price($dht_campaign_price)); ?></b>
                                                <?php if ($dht_regular_price > $dht_campaign_price && $dht_regular_price > 0) : ?>
                                                    <del><?php echo wp_kses_post(wc_price($dht_regular_price)); ?></del>
                                                <?php endif; ?>
                                            </span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </section>

        <?php if (!empty($dht_front_area_items)) : ?>
            <section class="sf-section sf-section--structure sf-section--clusters" aria-labelledby="dht-clusters-title">
                <div class="sf-shell">
                    <div class="sf-section-head">
                        <div>
                            <span class="sf-eyebrow">Visión general</span>
                            <h2 id="dht-clusters-title">Empieza por el área que mejor encaja contigo</h2>
                        </div>
                    </div>
                    <div class="sf-structure-cluster-grid">
                        <?php foreach ($dht_front_area_items as $dht_area_item) :
                            $dht_area_id = absint($dht_area_item['id'] ?? 0);
                            $dht_area_type = (string) ($dht_area_item['type'] ?? 'cluster');
                            if ($dht_area_id < 1) {
                                continue;
                            }
                            $dht_area_image = 'hub_primary' === $dht_area_type
                                ? dht_template_node_image_url('hub_primary', $dht_area_id, 'medium_large')
                                : $get_cluster_image($dht_area_id);
                            $dht_area_summary = dht_template_post_summary($dht_area_id, 18);
                            ?>
                            <a class="sf-structure-cluster<?php echo 'hub_primary' === $dht_area_type ? ' sf-structure-cluster--hub' : ''; ?>" href="<?php echo esc_url(get_permalink($dht_area_id)); ?>">
                                <span class="sf-structure-cluster-media">
                                    <?php if ($dht_area_image) : ?>
                                        <img src="<?php echo esc_url($dht_area_image); ?>" alt="<?php echo esc_attr(get_the_title($dht_area_id)); ?>" loading="lazy">
                                    <?php else : ?>
                                        <span class="sf-structure-placeholder" aria-hidden="true"><?php echo 'hub_primary' === $dht_area_type ? 'Taller' : 'Área'; ?></span>
                                    <?php endif; ?>
                                </span>
                                <span class="sf-structure-cluster-copy">
                                    <strong><?php echo esc_html(get_the_title($dht_area_id)); ?></strong>
                                    <?php if ($dht_area_summary) : ?><span><?php echo esc_html($dht_area_summary); ?></span><?php endif; ?>
                                    <em><?php echo 'hub_primary' === $dht_area_type ? 'Explorar Taller' : 'Explorar área'; ?> <span aria-hidden="true">→</span></em>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($hub_primary_ids)) : ?>
            <section class="sf-section sf-section--hubs" aria-labelledby="dht-hubs-title">
                <div class="sf-shell">
                    <div class="sf-section-head">
                        <div>
                            <span class="sf-eyebrow">Explora por especialidad</span>
                            <h2 id="dht-hubs-title">Áreas principales del catálogo</h2>
                        </div>
                        <a class="sf-text-link" href="<?php echo esc_url(dht_template_shop_url()); ?>">Ir a la tienda <span aria-hidden="true">→</span></a>
                    </div>

                    <div class="sf-primary-hub-grid">
                        <?php foreach ($hub_primary_ids as $hub_id) :
                            $hub_image = dht_template_node_image_url('hub_primary', $hub_id, 'medium_large');
                            $hub_summary = dht_template_post_summary($hub_id, 16);
                            $secondary_ids = $hub_secondary_by_primary[$hub_id] ?? array();
                            ?>
                            <article class="sf-primary-hub-card">
                                <a class="sf-primary-hub-main" href="<?php echo esc_url(get_permalink($hub_id)); ?>">
                                    <span class="sf-primary-hub-media">
                                        <?php if ($hub_image) : ?>
                                            <img src="<?php echo esc_url($hub_image); ?>" alt="<?php echo esc_attr(get_the_title($hub_id)); ?>" loading="lazy">
                                        <?php else : ?>
                                            <span class="sf-structure-placeholder" aria-hidden="true">DHT</span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="sf-primary-hub-copy">
                                        <strong><?php echo esc_html(get_the_title($hub_id)); ?></strong>
                                        <?php if ($hub_summary) : ?><span><?php echo esc_html($hub_summary); ?></span><?php endif; ?>
                                    </span>
                                </a>

                                <?php if (!empty($secondary_ids)) : ?>
                                    <div class="sf-secondary-links" aria-label="Subáreas de <?php echo esc_attr(get_the_title($hub_id)); ?>">
                                        <?php foreach ($secondary_ids as $secondary_id) : ?>
                                            <a href="<?php echo esc_url(get_permalink($secondary_id)); ?>"><?php echo esc_html(get_the_title($secondary_id)); ?></a>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>

                                <a class="sf-primary-hub-more" href="<?php echo esc_url(get_permalink($hub_id)); ?>">Ver área completa <span aria-hidden="true">→</span></a>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($root_categories)) : ?>
            <nav class="sf-quick-nav sf-quick-nav--after-structure" aria-label="Accesos rápidos a categorías">
                <div class="sf-shell sf-quick-nav-row">
                    <span class="sf-quick-nav-label">Categorías con más referencias:</span>
                    <?php foreach (array_slice($root_categories, 0, 12) as $term) : ?>
                        <a href="<?php echo esc_url(dht_template_safe_term_link($term)); ?>"><?php echo esc_html($term->name); ?></a>
                    <?php endforeach; ?>
                </div>
            </nav>
        <?php endif; ?>

        <section class="sf-section sf-section--departments">
            <div class="sf-shell">
                <div class="sf-section-head">
                    <div>
                        <span class="sf-eyebrow">Catálogo directo</span>
                        <h2>Explora categorías amplias cuando ya sabes qué buscas</h2>
                    </div>
                    <a class="sf-text-link" href="<?php echo esc_url(dht_template_shop_url()); ?>">Ver catálogo completo <span aria-hidden="true">→</span></a>
                </div>

                <div class="sf-department-grid">
                    <?php foreach ($department_categories as $term) :
                        $children = $get_children($term->term_id, 4);
                        ?>
                        <article class="sf-department-card">
                            <div class="sf-department-title-row">
                                <h3><?php echo esc_html($term->name); ?></h3>
                                <a href="<?php echo esc_url(dht_template_safe_term_link($term)); ?>">Ver todo</a>
                            </div>

                            <?php if (!empty($children)) : ?>
                                <div class="sf-subcat-grid">
                                    <?php foreach ($children as $child) :
                                        $child_image = $get_term_image($child, 'woocommerce_thumbnail');
                                        ?>
                                        <a class="sf-subcat" href="<?php echo esc_url(dht_template_safe_term_link($child)); ?>">
                                            <span class="sf-subcat-media">
                                                <?php if ($child_image) : ?><img src="<?php echo esc_url($child_image); ?>" alt="<?php echo esc_attr($child->name); ?>" loading="lazy"><?php endif; ?>
                                            </span>
                                            <span class="sf-subcat-name"><?php echo esc_html($child->name); ?></span>
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                            <?php else :
                                $root_image = $get_term_image($term, 'large');
                                ?>
                                <a class="sf-department-fallback" href="<?php echo esc_url(dht_template_safe_term_link($term)); ?>">
                                    <?php if ($root_image) : ?><img src="<?php echo esc_url($root_image); ?>" alt="<?php echo esc_attr($term->name); ?>" loading="lazy"><?php endif; ?>
                                    <span>Explorar <?php echo esc_html($term->name); ?></span>
                                </a>
                            <?php endif; ?>
                        </article>
                    <?php endforeach; ?>
                </div>
            </div>
        </section>





        <?php if (!empty($more_categories)) : ?>
            <section class="sf-section">
                <div class="sf-shell">
                    <div class="sf-section-head sf-section-head--tight"><div><span class="sf-eyebrow">Sigue explorando</span><h2>Más categorías</h2></div></div>
                    <div class="sf-category-strip">
                        <?php foreach ($more_categories as $term) :
                            $image = $get_term_image($term, 'woocommerce_thumbnail');
                            ?>
                            <a class="sf-category-mini" href="<?php echo esc_url(dht_template_safe_term_link($term)); ?>">
                                <span><?php if ($image) : ?><img src="<?php echo esc_url($image); ?>" alt="<?php echo esc_attr($term->name); ?>" loading="lazy"><?php endif; ?></span>
                                <strong><?php echo esc_html($term->name); ?></strong>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <section class="sf-section sf-section--products">
            <div class="sf-shell">
                <div class="sf-section-head sf-section-head--tight"><div><span class="sf-eyebrow">Selección VEVOR</span><h2>Productos VEVOR para descubrir</h2></div></div>
                <?php $render_products($new_products, 'sf-products--desktop'); ?>
            </div>
        </section>

        <?php if (!empty($latest_posts)) : ?>
            <section class="sf-section sf-section--content">
                <div class="sf-shell">
                    <div class="sf-section-head">
                        <div><span class="sf-eyebrow">Guías y consejos</span><h2>Contenido para comprar y trabajar mejor</h2></div>
                        <a class="sf-text-link" href="<?php echo esc_url(dht_template_blog_url()); ?>">Ir al blog <span aria-hidden="true">→</span></a>
                    </div>
                    <div class="sf-article-grid">
                        <?php foreach ($latest_posts as $article) :
                            $image = dht_template_post_image_url($article->ID, 'medium_large');
                            ?>
                            <article class="sf-article-card">
                                <a class="sf-article-media" href="<?php echo esc_url(get_permalink($article)); ?>"><?php if ($image) : ?><img src="<?php echo esc_url($image); ?>" alt="<?php echo esc_attr(get_the_title($article)); ?>" loading="lazy"><?php endif; ?></a>
                                <div class="sf-article-body">
                                    <h3><a href="<?php echo esc_url(get_permalink($article)); ?>"><?php echo esc_html(get_the_title($article)); ?></a></h3>
                                    <p><?php echo esc_html(dht_template_post_summary($article->ID, 18)); ?></p>
                                    <a href="<?php echo esc_url(get_permalink($article)); ?>">Leer guía →</a>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    </div>
</main>

<script>
document.addEventListener('click', function (event) {
    const button = event.target.closest('[data-front-campaign-prev],[data-front-campaign-next]');
    if (!button) return;
    const campaign = button.closest('[data-front-campaign]');
    if (!campaign) return;
    const pages = Array.from(campaign.querySelectorAll('[data-front-campaign-page]'));
    if (pages.length < 2) return;
    let index = pages.findIndex(function (page) { return !page.hidden; });
    if (index < 0) index = 0;
    index += button.hasAttribute('data-front-campaign-next') ? 1 : -1;
    if (index < 0) index = pages.length - 1;
    if (index >= pages.length) index = 0;
    pages.forEach(function (page, pageIndex) {
        page.hidden = pageIndex !== index;
        page.classList.toggle('is-active', pageIndex === index);
    });
});
</script>

<?php dht_template_render_footer(); ?>
