<?php
/**
 * Verify the original standalone SEO Data Table migration without WordPress.
 * Intended for PHP 7.4+.
 */
if ( PHP_SAPI !== 'cli' ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
$GLOBALS['tcdb_hooks'] = array();
function add_action( $hook, $callback ) { $GLOBALS['tcdb_hooks'][$hook] = $callback; }
function tcdb_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . "\n" ); exit( 1 ); }
}
function __( $message, $domain = '' ) { return $message; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $message, $domain = '' ) { return esc_html( __( $message, $domain ) ); }
function esc_url( $url ) { return esc_html( $url ); }
function number_format_i18n( $number ) { return number_format( $number ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $args, $url ) {
    return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args, '', '&', PHP_QUERY_RFC3986 );
}
function wp_nonce_url( $url, $action ) { return add_query_arg( array( '_wpnonce' => $action ), $url ); }
class TCDB_Fake_DB {
    public $prefix = 'wp_';
    public function esc_like( $text ) { return str_replace( '_', '\\_', $text ); }
    public function prepare( $sql, $arg ) { return str_replace( '%s', "'" . addslashes( $arg ) . "'", $sql ); }
    public function get_col( $sql ) { return array( 'wp_seo_nodes', 'wp_seo_relations' ); }
    public function get_row( $sql, $format = null ) {
        return array( 'TABLE_ROWS' => 50, 'DATA_LENGTH' => 256, 'INDEX_LENGTH' => 128, 'ENGINE' => 'InnoDB', 'TABLE_COLLATION' => 'utf8mb4_unicode_ci' );
    }
}
define( 'ARRAY_A', 'ARRAY_A' );
$GLOBALS['wpdb'] = new TCDB_Fake_DB();
require dirname( __DIR__ ) . '/includes/legacy/seo-database-report.php';
$src = file_get_contents( dirname( __DIR__ ) . '/includes/legacy/seo-database-report.php' );
foreach ( array(
    'seo_data_table_page', 'seo_data_get_tables', 'seo_data_render_overview',
    'seo_data_render_explorer', 'seo_data_render_export',
    'seo_data_export_table_csv', 'seo_data_export_table_sql',
    'seo_data_export_all', 'seo_data_write_table_csv', 'seo_data_write_table_sql',
) as $name ) {
    tcdb_assert( function_exists( 'TCDB_Legacy\\' . $name ), 'Original function retained: ' . $name );
}
tcdb_assert( ! function_exists( 'TCDB_Legacy\\seo_data_handle_rollback_operation' ), 'Rollback excluded' );
tcdb_assert( false === strpos( $src, 'SEO_Data_Rollback' ), 'No rollback class dependency' );
tcdb_assert( false === strpos( $src, 'SEO_Data_Layer' ), 'No Data Layer class dependency' );
tcdb_assert( false !== strpos( $src, "'per_page', 100" ), 'Original paginated explorer' );
tcdb_assert( false !== strpos( $src, "filter_column" ), 'Original column filters' );
foreach ( array( 'seo_data_table_exists', 'seo_data_render_pagination' ) as $retired ) {
    tcdb_assert( ! function_exists( 'TCDB_Legacy\\' . $retired ), 'Unused helper retired: ' . $retired );
}
tcdb_assert( false !== strpos( $src, 'LIMIT %d OFFSET %d' ), 'Explorer retains SQL paging' );
tcdb_assert( 1 === substr_count( $src, 'paginate_links(' ), 'Single active pagination implementation retained' );
$tables = \TCDB_Legacy\seo_data_get_tables();
tcdb_assert( 2 === count( $tables ), 'Discovers SEO tables dynamically' );
tcdb_assert( 'Nodos SEO' === $tables['wp_seo_nodes']['label'], 'Original table labels' );
// Exercise the real read-only renderer with fixture URLs rather than matching obsolete untranslated source.
ob_start();
\TCDB_Legacy\seo_data_render_export( $tables );
$html = ob_get_clean();
foreach ( array( 'Todas en CSV', 'Todas en SQL', 'CSV + SQL' ) as $label ) {
    tcdb_assert( false !== strpos( $html, esc_html( $label ) ), 'Export label retained: ' . $label );
}
preg_match_all( '/href="([^"]+)"/', $html, $links );
$actual = array();
foreach ( $links[1] as $link ) {
    parse_str( (string) parse_url( html_entity_decode( $link, ENT_QUOTES, 'UTF-8' ), PHP_URL_QUERY ), $query );
    $key = $query['action'] . ':' . ( $query['format'] ?? $query['table'] ?? '' );
    $actual[ $key ] = $query['_wpnonce'] ?? '';
}
$expected = array();
foreach ( array( 'csv', 'sql', 'both' ) as $format ) {
    $expected[ 'tcdb_legacy_data_export_all:' . $format ] = 'seo_data_export_all_' . $format;
}
foreach ( array_keys( $tables ) as $table ) {
    foreach ( array( 'csv', 'sql' ) as $format ) {
        $action = 'tcdb_legacy_data_export_table_' . $format;
        $expected[ $action . ':' . $table ] = $action . '_' . $table;
    }
}
ksort( $actual );
ksort( $expected );
tcdb_assert( count( $links[1] ) === count( $expected ) && $actual === $expected, 'All individual and ZIP export URLs and nonce actions retained' );
foreach ( array(
    'admin_post_tcdb_legacy_data_export_table_csv',
    'admin_post_tcdb_legacy_data_export_table_sql',
    'admin_post_tcdb_legacy_data_export_all',
) as $hook ) {
    tcdb_assert( isset( $GLOBALS['tcdb_hooks'][$hook] ), 'Original export hook mapped: ' . $hook );
}
tcdb_assert( 3 === count( $GLOBALS['tcdb_hooks'] ), 'No duplicate or rollback hooks' );
echo "SEO Data Table legacy tests OK: original inventory, explorer and CSV/SQL/ZIP export; no Data Layer.\n";
