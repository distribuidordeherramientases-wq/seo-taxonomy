<?php
/**
 * Read-only relationship context for the shared international structural view.
 * Uses the existing role and relationship model, with the content market as guard.
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'taxocommerce_templates_international_structure_context' ) ) {
    function taxocommerce_templates_international_structure_context( $role, $page_id, $market ) {
        $definitions = array(
            'cluster' => array( 'child' => 'hub_primary', 'child_rel' => 'cluster_to_primary', 'child_alt' => 'cluster_to_hub_primary', 'cat_rel' => 'cluster_to_category' ),
            'hub_primary' => array( 'child' => 'hub_secondary', 'child_rel' => 'hub_primary_to_hub_secondary', 'cat_rel' => 'hub_primary_to_category', 'parent' => 'cluster', 'parent_rel' => 'cluster_to_primary', 'parent_alt' => 'cluster_to_hub_primary' ),
            'hub_secondary' => array( 'cat_rel' => 'hub_secondary_to_category', 'parent' => 'hub_primary', 'parent_rel' => 'hub_primary_to_hub_secondary' ),
        );
        $definition = $definitions[ $role ] ?? $definitions['cluster'];
        global $wpdb;
        $table = $wpdb->prefix . 'seo_relations';
        $raw_hubs = array();
        $raw_parents = array();
        if ( isset( $definition['child'] ) ) {
            $raw_hubs = TCT_DB::get_col( $wpdb->prepare(
                "SELECT target_id FROM %i WHERE source_type = %s AND source_id = %d AND target_type = %s
                 AND relation_type IN (%s, %s) ORDER BY id ASC", $table, $role, $page_id,
                $definition['child'], $definition['child_rel'], $definition['child_alt'] ?? $definition['child_rel']
            ) );
        }
        if ( isset( $definition['parent'] ) ) {
            $raw_parents = TCT_DB::get_col( $wpdb->prepare(
                "SELECT source_id FROM %i WHERE source_type = %s AND target_type = %s AND target_id = %d
                 AND relation_type IN (%s, %s) ORDER BY id ASC", $table, $definition['parent'], $role, $page_id,
                $definition['parent_rel'], $definition['parent_alt'] ?? $definition['parent_rel']
            ) );
        }
        $raw_categories = TCT_DB::get_col( $wpdb->prepare(
            "SELECT target_id FROM %i WHERE source_type = %s AND source_id = %d AND target_type = 'product_cat'
             AND relation_type = %s ORDER BY id ASC", $table, $role, $page_id, $definition['cat_rel']
        ) );
        $same_market = static function ( $id ) use ( $market ) {
            return dht_cluster_country_for_page( $id ) === $market;
        };
        $hubs = array_values( array_filter( dht_template_public_post_ids( $raw_hubs ), $same_market ) );
        $parents = array_values( array_filter( dht_template_public_post_ids( $raw_parents ), $same_market ) );
        $categories = array_values( array_filter(
            dht_template_public_term_ids( $raw_categories, 'product_cat' ),
            static function ( $id ) use ( $market ) {
                $term = get_term( $id, 'product_cat' );
                $explicit = taxocommerce_templates_pilot_declared_market_for_term( $term );
                if ( '' !== $explicit ) { return $explicit === $market; }
                if ( class_exists( 'TaxoCommerce_Core_Country', false ) ) {
                    return TaxoCommerce_Core_Country::term( $id ) === $market;
                }
                return dht_pilot_country_for_term( $term ) === $market;
            }
        ) );
        return array( 'hubs' => $hubs, 'categories' => $categories, 'parent' => $parents[0] ?? 0, 'child_role' => $definition['child'] ?? '' );
    }
}
