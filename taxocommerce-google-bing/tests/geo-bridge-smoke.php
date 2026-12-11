<?php
/** Verify Insights owns the AJAX action without modifying the legacy engine. */
$root = dirname( __DIR__ );
$plugin = file_get_contents( $root . '/taxocommerce-google-bing.php' );
$bridge = file_get_contents( $root . '/includes/analysis/analista-geo-bridge.php' );
$client = file_get_contents( $root . '/includes/analysis/assets/analista-lazy.js' );
$checks = array(
    strpos( $plugin, "require_once TAXOCOMMERCE_GOOGLE_BING_PATH . 'includes/analysis/analista-geo-bridge.php'" ) !== false,
    strpos( $plugin, "TAXOCOMMERCE_GOOGLE_BING_URL . 'includes/analysis/assets/analista-lazy.js'" ) !== false,
    strpos( $plugin, "wp_create_nonce( 'taxocommerce_insights_analysis' )" ) !== false,
    strpos( $client, "action: 'taxocommerce_insights_analysis'" ) !== false,
    strpos( $bridge, "add_action( 'wp_ajax_taxocommerce_insights_analysis'" ) !== false,
    strpos( $bridge, "seo_analista_lazy_render_partial( \$report, \$days )" ) === false && strpos( $bridge, "call_user_func( \$definition['renderer'], \$days )" ) !== false,
    strpos( $bridge, "'renderer' => 'taxocommerce_insights_indicators_render'" ) !== false,
    strpos( $bridge, "check_ajax_referer( 'taxocommerce_insights_analysis'" ) !== false,
    strpos( $bridge, 'seo_analista_lazy_reports()' ) === false && strpos( $bridge, "'trabajo' => array(" ) === false,
    strpos( $bridge, "'builder' => 'taxocommerce_insights_indicators_build'" ) !== false && strpos( $bridge, "'period_kind' => 'calendar'" ) !== false,
    strpos( $bridge, "require_once __DIR__ . '/analista-mercado-ejecutivo.php'" ) === false,
    ! preg_match( '/\\bfunction\\s+/', file_get_contents( $root . '/includes/analysis/analista-mercado-ejecutivo.php' ) ),
);
foreach ( $checks as $i => $ok ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'Insights GEO bridge failed check ' . ( $i + 1 ) . PHP_EOL );
        exit( 1 );
    }
}
echo "Insights GEO bridge smoke: OK\n";

$retired = array( 'taxocommerce_google_bing_analysis_render_work', 'taxocommerce_insights_action_plan_export', 'taxocommerce_insights_market_ai_trend', 'taxocommerce_insights_market_item', 'taxocommerce_insights_market_plan', 'taxocommerce_insights_market_render', 'seo_google_render_growth_guidance' );
$pattern = '/\\b(?:' . implode( '|', array_map( static function ( $name ) { return preg_quote( $name, '/' ); }, $retired ) ) . ')\\b/';
foreach ( glob( dirname( $root ) . '/taxocommerce-*', GLOB_ONLYDIR ) ?: array( $root ) as $module ) {
    $filter = new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator( $module, FilesystemIterator::SKIP_DOTS ),
        static function ( $item ) {
            return ! $item->isLink() && ( ! $item->isDir() || ! in_array( $item->getFilename(), array( 'tests', 'vendor', 'node_modules', '.git', '.github', 'languages' ), true ) );
        }
    );
    foreach ( new RecursiveIteratorIterator( $filter ) as $item ) {
        if ( ! $item->isFile() || ! in_array( strtolower( $item->getExtension() ), array( 'php', 'inc', 'js' ), true ) ) { continue; }
        $contents = file_get_contents( $item->getPathname() );
        if ( false === $contents || preg_match( $pattern, $contents ) ) {
            fwrite( STDERR, 'FAIL retired Insights report reference: ' . $item->getPathname() . PHP_EOL );
            exit( 1 );
        }
    }
}
echo "Insights legacy reports retired; family reference scan passed.\n";
$trends_status = 1;
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/trends-smoke.php' ), $trends_status );
if ( 0 !== $trends_status ) { exit( $trends_status ); }
