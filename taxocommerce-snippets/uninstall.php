<?php
/**
 * Remove only TaxoCommerce Snippets data when the plugin is uninstalled.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$tcs_snippets_batch_size = 100;
do {
    $tcs_snippets_ids = get_posts(
        array(
            'post_type'              => 'tcs_snippet',
            'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft' ),
            'posts_per_page'         => $tcs_snippets_batch_size,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        )
    );
    foreach ( $tcs_snippets_ids as $post_id ) {
        wp_delete_post( (int) $post_id, true );
    }
} while ( count( $tcs_snippets_ids ) === $tcs_snippets_batch_size );
