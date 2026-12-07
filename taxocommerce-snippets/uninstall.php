<?php
/**
 * Remove only TaxoCommerce Snippets data when the plugin is uninstalled.
 *
 * @package TaxoCommerceSnippets
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$batch_size = 100;
do {
    $ids = get_posts(
        array(
            'post_type'              => 'tcs_snippet',
            'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private', 'trash', 'auto-draft' ),
            'posts_per_page'         => $batch_size,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'suppress_filters'       => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        )
    );
    foreach ( $ids as $post_id ) {
        wp_delete_post( (int) $post_id, true );
    }
} while ( count( $ids ) === $batch_size );
