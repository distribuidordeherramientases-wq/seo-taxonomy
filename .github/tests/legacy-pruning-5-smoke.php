<?php
/** Regression for cleanup 5/5: inspect the changed plugin and family consumers. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
$removed = array(
    'taxocommerce-campaigns' => array( 'tccampaigns_social_image_draw_multiline' ),
    'taxocommerce-suppliers' => array( 'mapping_from_template' ),
    'taxocommerce-tasks' => array( 'tctasks_e' ),
    'taxocommerce-vocabulary-pro' => array( 'scope_tab_url', 'persisted_decision_context', 'score_term' ),
);
$slug = $argv[1] ?? '';
if ( ! isset( $removed[$slug] ) ) { exit( 1 ); }
$root = dirname( __DIR__, 2 );
$pattern = '/\\b(?:' . implode( '|', array_map( static function ( $name ) { return preg_quote( $name, '/' ); }, $removed[$slug] ) ) . ')\\b/';
$modules = in_array( $slug, array( 'taxocommerce-suppliers', 'taxocommerce-vocabulary-pro' ), true ) ? array( $root . '/' . $slug ) : glob( $root . '/taxocommerce-*', GLOB_ONLYDIR );
foreach ( $modules as $module ) {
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
echo 'PASS: ' . $slug . ' retired ' . count( $removed[$slug] ) . ' definitions; no remaining runtime references in scope.' . PHP_EOL;
