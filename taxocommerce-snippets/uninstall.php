<?php
/**
 * Remove only TaxoCommerce Snippets data when the plugin is uninstalled.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$taxocommerce_snippets_batch_size = 100;
do {
    $taxocommerce_snippets_ids = get_posts(
        array(
            'post_type'              => 'tcs_snippet',
            'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft' ),
            'posts_per_page'         => $taxocommerce_snippets_batch_size,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        )
    );
    foreach ( $taxocommerce_snippets_ids as $post_id ) {
        wp_delete_post( (int) $post_id, true );
    }
} while ( count( $taxocommerce_snippets_ids ) === $taxocommerce_snippets_batch_size );
