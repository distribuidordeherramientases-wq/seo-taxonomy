<?php
/** Regression for cleanup 4/5: inspect runtime references without booting WordPress. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
$removed = array(
    'taxocommerce-core' => array( 'render_editor_header', 'render_status_select', 'render_relation_forms', 'render_relation_card', 'post_meta_ids' ),
    'taxocommerce-social' => array( 'tcsocial_network_handle_save_automation', 'tcsocial_network_handle_scheduler_action', 'tcsocial_network_handle_sync_reports', 'tcsocial_network_render_admin_tab', 'tcsocial_network_render_automation', 'tcsocial_network_render_scheduler', 'tcsocial_network_render_reports', 'tcsocial_network_publication_status_badge', 'tcsocial_programador_is_campaign_reserved_time' ),
    'taxocommerce-distribution' => array( 'tcdist_feed_batch_is_locked', 'tcdist_sitemap_create_sitemap_group' ),
);
$slug = $argv[1] ?? '';
if ( ! isset( $removed[$slug] ) ) { exit( 1 ); }
$root = dirname( __DIR__, 2 );
$pattern = '/\\b(?:' . implode( '|', array_map( static function ( $name ) { return preg_quote( $name, '/' ); }, $removed[$slug] ) ) . ')\\b/';
foreach ( glob( $root . '/taxocommerce-*', GLOB_ONLYDIR ) as $module ) {
    $directory = new RecursiveDirectoryIterator( $module, FilesystemIterator::SKIP_DOTS );
    $filter = new RecursiveCallbackFilterIterator( $directory, static function ( $entry ) {
        return ! $entry->isLink() && ( ! $entry->isDir() || ! in_array( $entry->getFilename(), array( 'tests', 'vendor', 'node_modules', 'languages', '.git' ), true ) );
    } );
    foreach ( new RecursiveIteratorIterator( $filter ) as $file ) {
        if ( ! $file->isFile() || ! in_array( strtolower( $file->getExtension() ), array( 'php', 'inc', 'js' ), true ) ) { continue; }
        if ( preg_match( $pattern, file_get_contents( $file->getPathname() ), $match ) ) {
            fwrite( STDERR, 'FAIL: retained reference to ' . $match[0] . ' in ' . $file->getPathname() . PHP_EOL );
            exit( 1 );
        }
    }
}
echo 'PASS: ' . $slug . ' retired ' . count( $removed[$slug] ) . ' definitions; no remaining family runtime references.' . PHP_EOL;
