<?php
/**
 * Resolves the market of existing regional pilot content using explicit country
 * before legacy category slug prefixes. Ordinary storefronts remain unchanged.
 */
defined('ABSPATH') || exit;

if (!function_exists('taxocommerce_templates_pilot_declared_market_for_term')) {
    /** Explicit category country wins; an ancestor is only a fallback. */
    function taxocommerce_templates_pilot_declared_market_for_term($term) {
        if (!($term instanceof WP_Term) || 'product_cat' !== $term->taxonomy) {
            return '';
        }
        foreach (array_merge(array((int) $term->term_id), get_ancestors($term->term_id, 'product_cat', 'taxonomy')) as $id) {
            $code = strtoupper(trim((string) get_term_meta((int) $id, '_seo_pais_origen', true)));
            if (preg_match('/^[A-Z]{2}$/D', $code)) {
                return $code;
            }
        }
        return '';
    }
}

if (!function_exists('dht_pilot_market_for_term')) {
    function dht_pilot_market_for_term($term) {
        if (!($term instanceof WP_Term) || 'product_cat' !== $term->taxonomy) {
            return '';
        }
        $declared = taxocommerce_templates_pilot_declared_market_for_term($term);
        if ($declared !== '' && !in_array($declared, array('US','DE','NL','FR'), true)) { return ''; }
        $ids = array_merge(
            array((int) $term->term_id),
            get_ancestors($term->term_id, 'product_cat', 'taxonomy')
        );
        $patterns = array(
            'US' => '/^(?:vevor-)?(?:us|usa|eua|eeuu|estados-unidos|united-states|en-us)(?:-|$)/',
            'DE' => '/^(?:vevor-de(?:-|$)|(?:vevor-)?(?:(?:de|deu)(?:$|-(?:best-sellers|bestsellers|kategorie|category|produkte|products)(?:-|$))|(?:deutschland|alemania|germany|de-de)(?:-|$)))/',
            'NL' => '/^(?:vevor-)?(?:nl|nld|nederland|netherlands|holanda|paises-bajos|nl-nl)(?:-|$)/',
            'FR' => '/^(?:vevor-)?(?:fr|fra|france|fr-fr)(?:-|$)/',
        );
        foreach ($ids as $id) {
            $category = get_term((int) $id, 'product_cat');
            if (!($category instanceof WP_Term)) {
                continue;
            }
            foreach ($patterns as $country => $pattern) {
                if (preg_match($pattern, (string) $category->slug)) {
                    return $declared !== '' ? $declared : $country;
                }
            }
        }
        return '';
    }
}

if (!function_exists('taxocommerce_templates_pilot_market_for_product')) {
    /** Use one product decision for both the main router and template dispatcher. */
    function taxocommerce_templates_pilot_market_for_product($product_id) {
        $product_id = absint($product_id);
        $country = strtoupper(trim((string) get_post_meta($product_id, '_seo_pais_origen', true)));
        $provider = strtoupper(trim((string) get_post_meta($product_id, '_seo_proveedor', true)));
        $supported = array('US','DE','NL','FR');
        if (preg_match('/^[A-Z]{2}$/D', $country)) {
            if (!in_array($country, $supported, true) || ($provider !== '' && 'VEVOR' !== $provider)) {
                return '';
            }
            if ('VEVOR' === $provider) {
                return $country;
            }
        }
        if ($provider !== '' && 'VEVOR' !== $provider) { return ''; }
        $terms = get_the_terms($product_id, 'product_cat');
        $markets = array();
        $pilot = array();
        foreach (is_array($terms) ? $terms : array() as $term) {
            $declared = taxocommerce_templates_pilot_declared_market_for_term($term);
            $market = dht_pilot_market_for_term($term);
            if ($declared !== '') { $markets[$declared] = true; }
            if ($market !== '') { $markets[$market] = true; $pilot[$market] = true; }
        }
        if ($country !== '') {
            return isset($pilot[$country]) && 1 === count($markets) ? $country : '';
        }
        return 1 === count($markets) && 1 === count($pilot) ? (string) key($pilot) : '';
    }
}

if (!function_exists('dht_pilot_country_for_term')) {
    function dht_pilot_country_for_term($term) {
        return dht_pilot_market_for_term($term);
    }
}
