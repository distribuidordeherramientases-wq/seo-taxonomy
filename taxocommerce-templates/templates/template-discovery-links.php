<?php
/**
 * Lightweight, server-rendered contextual links for built-in storefront templates.
 * Existing SEO relations and WooCommerce terms are the only sources.
 *
 * @package TaxoCommerceTemplates
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/template-cluster-market.php';

final class TCT_Discovery_Links {
    private const DISPLAY_LIMIT = 6;
    private const QUERY_LIMIT = 24;

    private static function term_country( $id ) {
        if ( class_exists( 'TaxoCommerce_Core_Country', false ) ) {
            return TaxoCommerce_Core_Country::term( $id );
        }
        $country = strtoupper( trim( (string) get_term_meta( $id, '_seo_pais_origen', true ) ) );
        if ( '' !== $country ) {
            return $country;
        }
        $locale = strtolower( str_replace( '_', '-', (string) get_term_meta( $id, '_seo_locale', true ) ) );
        return ( '' === $locale || 'es' === $locale || 0 === strpos( $locale, 'es-' ) ) ? 'ES' : '';
    }

    private static function relation_table() {
        global $wpdb;
        static $tables = array();
        $table = $wpdb->prefix . 'seo_relations';
        if ( ! array_key_exists( $table, $tables ) ) {
            $tables[ $table ] = class_exists( 'TCT_DB' ) &&
                $table === TCT_DB::get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        }
        return $tables[ $table ] ? $table : '';
    }

    private static function ids( $values ) {
        return array_values( array_unique( array_filter( array_map( 'absint', (array) $values ) ) ) );
    }

    /**
     * One bounded relation lookup for at most twelve known parent IDs.
     * The cache wrapper is request-scoped; taxonomy edits are not persisted here.
     */
    private static function descendants( $sources, $source_type, $target_type, $relation, $alias = '' ) {
        global $wpdb;
        $sources = array_slice( self::ids( $sources ), 0, 12 );
        if ( ! $sources || ! ( $table = self::relation_table() ) ) {
            return array();
        }
        // Fixed placeholders: pad with 0 (never a valid source ID).
        $sources = array_pad( $sources, 12, 0 );
        return self::ids( TCT_DB::get_col( $wpdb->prepare(
            "SELECT target_id FROM %i
             WHERE source_type = %s AND target_type = %s
               AND relation_type IN (%s, %s)
               AND source_id IN (%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d,%d)
             ORDER BY id ASC LIMIT %d",
            $table, $source_type, $target_type, $relation, $alias ?: $relation,
            $sources[0], $sources[1], $sources[2], $sources[3],
            $sources[4], $sources[5], $sources[6], $sources[7],
            $sources[8], $sources[9], $sources[10], $sources[11],
            self::QUERY_LIMIT
        ) ) );
    }

    private static function page_ids_es( $ids ) {
        $ids = array_slice( self::ids( $ids ), 0, self::QUERY_LIMIT );
        if ( $ids && function_exists( '_prime_post_caches' ) ) {
            _prime_post_caches( $ids, false, true );
        }
        $valid = array();
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( $post && 'page' === $post->post_type && 'publish' === $post->post_status &&
                '' === $post->post_password && 'ES' === dht_cluster_country_for_page( $id ) ) {
                $valid[] = $id;
            }
        }
        return $valid;
    }

    private static function page_links( $ids, $exclude = array() ) {
        $links = array();
        foreach ( self::page_ids_es( array_diff( self::ids( $ids ), self::ids( $exclude ) ) ) as $id ) {
            $url = get_permalink( $id );
            $title = get_the_title( $id );
            if ( $url && '' !== trim( $title ) ) {
                $links[ $url ] = $title;
            }
            if ( count( $links ) >= self::DISPLAY_LIMIT ) {
                break;
            }
        }
        return $links;
    }

    private static function term_links( $ids, $exclude = array() ) {
        $links = array();
        $ids = array_slice( array_diff( self::ids( $ids ), self::ids( $exclude ) ), 0, self::QUERY_LIMIT );
        if ( $ids && function_exists( '_prime_term_caches' ) ) {
            _prime_term_caches( $ids, true );
        }
        foreach ( $ids as $id ) {
            $term = get_term( $id, 'product_cat' );
            if ( ! $term instanceof WP_Term || 'ES' !== self::term_country( $id ) ) {
                continue;
            }
            $url = dht_template_safe_term_link( $term );
            if ( $url && '' !== trim( $term->name ) ) {
                $links[ $url ] = $term->name;
            }
            if ( count( $links ) >= self::DISPLAY_LIMIT ) {
                break;
            }
        }
        return $links;
    }

    private static function render( $title, $links, $context ) {
        $links = array_filter( $links, static function ( $label, $url ) {
            return '' !== esc_url( $url ) && '' !== trim( (string) $label );
        }, ARRAY_FILTER_USE_BOTH );
        if ( ! $links ) {
            return;
        }
        $section = 'hub' === $context ? 'hub-section' : ( 'category' === $context ? 'dht-section' : 'dh-product-classification-section' );
        $container = 'hub' === $context ? 'hub-container' : ( 'category' === $context ? 'dht-container' : 'dh-product-classification' );
        ?>
        <section class="<?php echo esc_attr( $section . ' dht-discovery-links' ); ?>">
            <div class="<?php echo esc_attr( $container ); ?>">
                <h2><?php echo esc_html( $title ); ?></h2>
                <ul>
                    <?php foreach ( array_slice( $links, 0, self::DISPLAY_LIMIT, true ) as $url => $name ) : ?>
                        <li><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $name ); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
        <?php
    }

    public static function cluster( $id, $primary_ids ) {
        if ( 'ES' !== dht_cluster_country_for_page( $id ) ) {
            return;
        }
        $ids = self::descendants( self::page_ids_es( $primary_ids ), 'hub_primary', 'hub_secondary', 'hub_primary_to_hub_secondary' );
        self::render( __( 'Explorar especializaciones', 'taxocommerce-templates' ), self::page_links( $ids, array_merge( array( $id ), (array) $primary_ids ) ), 'hub' );
    }

    public static function primary( $id, $cluster_id, $secondary_ids, $direct_categories ) {
        if ( 'ES' !== dht_cluster_country_for_page( $id ) ) {
            return;
        }
        $siblings = self::descendants( self::page_ids_es( array( $cluster_id ) ), 'cluster', 'hub_primary', 'cluster_to_primary', 'cluster_to_hub_primary' );
        self::render( __( 'Otras familias de esta área', 'taxocommerce-templates' ), self::page_links( $siblings, array_merge( array( $id, $cluster_id ), (array) $secondary_ids ) ), 'hub' );
        $categories = self::descendants( self::page_ids_es( $secondary_ids ), 'hub_secondary', 'product_cat', 'hub_secondary_to_category' );
        self::render( __( 'Categorías de las especializaciones', 'taxocommerce-templates' ), self::term_links( $categories, $direct_categories ), 'hub' );
    }

    public static function secondary( $id, $primary_id ) {
        if ( 'ES' !== dht_cluster_country_for_page( $id ) ) {
            return;
        }
        $siblings = self::descendants( self::page_ids_es( array( $primary_id ) ), 'hub_primary', 'hub_secondary', 'hub_primary_to_hub_secondary' );
        self::render( __( 'Otras especializaciones de esta familia', 'taxocommerce-templates' ), self::page_links( $siblings, array( $id, $primary_id ) ), 'hub' );
    }

    public static function category( $term ) {
        global $wpdb;
        if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy ||
            'ES' !== self::term_country( $term->term_id ) ||
            ( function_exists( 'dht_template_category_has_filter_query' ) && dht_template_category_has_filter_query() ) ||
            absint( get_query_var( 'paged' ) ) > 1 || ! ( $table = self::relation_table() ) ) {
            return;
        }
        $ids = TCT_DB::get_col( $wpdb->prepare(
            "SELECT source_id FROM %i
             WHERE target_type = 'product_cat' AND target_id = %d
               AND ((source_type = 'hub_secondary' AND relation_type = 'hub_secondary_to_category')
                 OR (source_type = 'hub_primary' AND relation_type = 'hub_primary_to_category')
                 OR (source_type = 'cluster' AND relation_type = 'cluster_to_category'))
             ORDER BY id ASC LIMIT %d",
            $table, $term->term_id, self::QUERY_LIMIT
        ) );
        self::render( __( 'Áreas temáticas de esta categoría', 'taxocommerce-templates' ), self::page_links( $ids ), 'category' );
    }

    public static function product( $product_id, $assigned, $classification ) {
        if ( 'ES' !== dht_cluster_country_for_page( $product_id ) ) {
            return;
        }
        $exclude = array();
        foreach ( (array) $classification as $term ) {
            if ( $term instanceof WP_Term ) {
                $exclude[] = $term->term_id;
            }
        }
        // Use the most specific assigned category with an actual parent.
        $parent = 0;
        $depth = 0;
        foreach ( array_slice( (array) $assigned, 0, 12 ) as $term ) {
            if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy || ! $term->parent ||
                'ES' !== self::term_country( $term->term_id ) ) {
                continue;
            }
            $candidate_depth = count( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
            if ( $candidate_depth > $depth ) {
                $parent = absint( $term->parent );
                $depth = $candidate_depth;
            }
        }
        if ( ! $parent ) {
            return;
        }
        $ids = get_terms( array(
            'taxonomy' => 'product_cat',
            'parent' => $parent,
            'hide_empty' => true,
            'number' => self::QUERY_LIMIT,
            'fields' => 'ids',
            'orderby' => 'name',
        ) );
        if ( ! is_wp_error( $ids ) ) {
            self::render( __( 'Otras categorías de esta familia', 'taxocommerce-templates' ), self::term_links( $ids, $exclude ), 'product' );
        }
    }
}
