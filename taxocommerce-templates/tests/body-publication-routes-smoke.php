<?php
/**
 * CLI regression for visual body publication route coverage.
 * Runs without WordPress or a database.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ );
function sanitize_key( $value ) {
    return strtolower( preg_replace( '/[^a-zA-Z0-9_\\-]/', '', (string) $value ) );
}
class TCT_Router {
    public static function valid_filename( $file ) {
        return is_string( $file ) && (bool) preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._-]*\\.php$/D', $file );
    }
    public static function page_roles() {
        return array( 'cluster' => 'Cluster', 'hub_primary' => 'Hub principal', 'hub_secondary' => 'Hub secundario', 'landing' => 'Landing', 'noticias-landings' => 'Noticias' );
    }
}
class TCT_Request_Registry {
    public static function definitions( $with_woocommerce_files = true ) {
        return array_fill_keys( array( 'front_page', 'blog_index', 'page', 'single_post', 'single', 'search', 'taxonomy_category', 'taxonomy_product_cat', 'single_product', 'product', 'shop', 'archive', 'error_404', 'privacy_policy' ), array() );
    }
}
require dirname( __DIR__ ) . '/includes/class-tct-body-publication.php';
function check_route( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
$routes = array(
    'front_page', 'blog_index', 'page', 'single_post', 'single', 'search',
    'taxonomy_category', 'taxonomy_product_cat', 'single_product', 'product',
    'shop', 'archive', 'error_404', 'privacy_policy',
    'cluster', 'hub_primary', 'hub_secondary', 'landing', 'noticias-landings',
);
foreach ( $routes as $route ) {
    check_route(
        TCT_Body_Publication::supports( array( 'route' => $route, 'file' => 'template-generic.php' ) ),
        'visual publication supports editor route ' . $route
    );
}
check_route(
    ! TCT_Body_Publication::supports( array( 'route' => 'affiliate', 'file' => 'template-affiliate.php' ) ),
    'affiliate-specific renderer remains outside generic body publication'
);
check_route(
    ! TCT_Body_Publication::supports( array( 'route' => 'comments', 'file' => 'comments.php' ) ),
    'comment fragments cannot be published as full-page documents'
);
check_route(
    ! TCT_Body_Publication::supports( array( 'route' => 'hub_secondary', 'file' => '../outside.php' ) ),
    'unsafe template paths are rejected'
);
echo "PASS: visual body publication coverage for all registered page routes; protected renderer and invalid paths excluded." . PHP_EOL;
