<?php
/**
 * Standalone regression for the cross-plugin unused-code inventory.
 *
 * @package TaxoCommerceSystemCheck
 */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
$base = dirname( __DIR__ );
$fixture = sys_get_temp_dir() . '/tcs-unused-' . bin2hex( random_bytes( 6 ) );
mkdir( $fixture );
define( 'ABSPATH', $fixture . '/' );
define( 'WP_PLUGIN_DIR', $fixture . '/plugins' );
define( 'WPMU_PLUGIN_DIR', $fixture . '/mu-plugins' );
define( 'SEO_SYSTEM_DIAGNOSTICS_RECIPIENT', '' );
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function wp_normalize_path( $path ) { return str_replace( '\\', '/', $path ); }
function untrailingslashit( $path ) { return rtrim( $path, '/\\' ); }
function trailingslashit( $path ) { return untrailingslashit( $path ) . '/'; }
function absint( $value ) { return abs( (int) $value ); }
function wp_convert_hr_to_bytes( $value ) { return -1; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function get_current_blog_id() { return 1; }
function get_current_user_id() { return 7; }
function wp_generate_uuid4() {
    $id = bin2hex( random_bytes( 16 ) );
    return substr( $id, 0, 8 ) . '-' . substr( $id, 8, 4 ) . '-' . substr( $id, 12, 4 ) . '-' . substr( $id, 16, 4 ) . '-' . substr( $id, 20 );
}
function get_transient( $key ) { return $GLOBALS['tcs_unused_store'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) {
    if ( ! empty( $GLOBALS['tcs_unused_fail_save'] ) && 'tcs_unused_1_7' !== $key ) { return false; }
    $GLOBALS['tcs_unused_store'][ $key ] = $value;
    return true;
}
function delete_transient( $key ) { unset( $GLOBALS['tcs_unused_store'][ $key ] ); return true; }
$GLOBALS['tcs_unused_store'] = array();
function get_plugins() {
    return array(
        'taxocommerce-first/first.php' => array( 'Name' => 'TaxoCommerce First', 'Version' => '1.0' ),
        'taxocommerce-second/second.php' => array( 'Name' => 'TaxoCommerce Second', 'Version' => '2.0' ),
        'external/external.php' => array( 'Name' => 'External', 'Version' => '3.0' ),
        'inactive/inactive.php' => array( 'Name' => 'Inactive', 'Version' => '1.0' ),
        'renamed/custom.php' => array( 'Name' => 'TaxoCommerce Renamed', 'Version' => '1.0' ),
    );
}
function is_plugin_active( $entry ) { return ! in_array( $entry, array( 'inactive/inactive.php', 'taxocommerce-second/second.php' ), true ); }
function get_template_directory() { return ABSPATH . 'theme'; }
function get_stylesheet_directory() { return ABSPATH . 'theme'; }
class WP_Hook { public $callbacks = array(); }
function tcs_unused_assert( $condition, $message ) {
    if ( ! $condition ) { throw new RuntimeException( $message ); }
}
function tcs_unused_write( $relative, $source ) {
    $path = ABSPATH . $relative;
    if ( ! is_dir( dirname( $path ) ) ) { mkdir( dirname( $path ), 0777, true ); }
    file_put_contents( $path, $source );
}
try {
    require_once $base . '/includes/system-check/seo-core-validation.php';
    require_once $base . '/includes/class-taxocommerce-system-check-unused-code.php';
    require_once $base . '/includes/system-check/seo-system-diagnostics-reporting.php';
    // These are retired internal helpers and views, not dynamic Autotest methods.
    $retired = array(
        'seo_core_system_test_is_nonproduction',
        'seo_core_system_test_render_business_report',
        'seo_core_system_test_render_functional_business',
        'seo_core_system_test_render_links_404',
        'seo_core_system_test_render_styles',
        'seo_core_system_test_response_contains_text',
        'seo_core_system_test_text_contains_normalized',
        'seo_system_diagnostics_build_recommendations',
        'seo_system_diagnostics_core_active_tab',
        'seo_system_diagnostics_pdf_line',
        'seo_system_diagnostics_render_report_page',
        'seo_system_diagnostics_score_or_null',
    );
    foreach ( $retired as $name ) {
        tcs_unused_assert( ! function_exists( $name ), 'Retired function is still loaded: ' . $name );
    }
    foreach ( array( 'seo_core_system_test', 'seo_core_system_test_environment_type', 'seo_core_system_test_text_match_analysis', 'seo_core_system_test_parse_php_tokens', 'seo_system_diagnostics_build_recommendation_groups', 'seo_system_diagnostics_build_export_payload', 'seo_system_diagnostics_render_export_panel', 'seo_system_diagnostics_handle_download_json', 'seo_system_diagnostics_handle_download_pdf', 'seo_system_diagnostics_pdf_compile' ) as $name ) {
        tcs_unused_assert( function_exists( $name ), 'Active or compatibility function missing: ' . $name );
    }
    // Scan the full family checkout (or just this plugin when run standalone).
    // Do not inspect the independent historical monolith, vendor or test fixtures.
    $pattern = '/\\b(?:' . implode( '|', array_map( static function ( $name ) { return preg_quote( $name, '/' ); }, $retired ) ) . ')\\b/';
    foreach ( glob( dirname( $base ) . '/taxocommerce-*', GLOB_ONLYDIR ) ?: array( $base ) as $root ) {
        $filter = new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ),
            static function ( $item ) {
                return ! $item->isLink() && ( ! $item->isDir() || ! in_array( $item->getFilename(), array( 'tests', 'vendor', 'node_modules', '.git', '.github', 'languages' ), true ) );
            }
        );
        foreach ( new RecursiveIteratorIterator( $filter ) as $item ) {
            if ( ! $item->isFile() || ! in_array( strtolower( $item->getExtension() ), array( 'php', 'inc', 'js' ), true ) ) { continue; }
            $contents = file_get_contents( $item->getPathname() );
            tcs_unused_assert( false !== $contents && ! preg_match( $pattern, $contents ), 'Retired function still referenced in ' . $item->getPathname() );
        }
    }
    echo "Legacy pruning: 12 removed functions, active contracts and family reference scan OK.\n";
    tcs_unused_write( 'plugins/taxocommerce-first/first.php', '<?php
        function tcs_cross() {}
        function tcs_unused() {}
        function tcs_guarded() {}
        function tcs_test_only() {}
        function tcs_inactive_ref() {}
        function tcs_theme_ref() {}
        function tcs_core_ref() {}
        function tcs_mu_ref() {}
        function tcs_recurse() { tcs_recurse(); }
        function tcs_callback() {}
        function tcs_runtime() {}
        function tcs_duplicate() {}
        if ( ! function_exists("tcs_guarded") ) {}
        add_action("init", "tcs_callback");
        class TCS_Example {
            public function candidate_method() {}
            public function __construct() {}
            public function registered_method() {}
        }
        add_action("init", array("TCS_Example", "registered_method"));
    ' );
    tcs_unused_write( 'plugins/taxocommerce-first/tests/fixture.php', '<?php function tcs_test_helper() {} tcs_test_only();' );
    tcs_unused_write( 'plugins/taxocommerce-first/vendor/third-party.php', '<?php function tcs_vendor_helper() {}' );
    tcs_unused_write( 'plugins/taxocommerce-second/second.php', '<?php function tcs_duplicate() {} function tcs_second_unused() {}' );
    tcs_unused_write( 'plugins/renamed/custom.php', '<?php function tcs_renamed_unused() {} function tcs_duplicate() {}' );
    tcs_unused_write( 'plugins/external/external.php', '<?php tcs_cross(); function external_function() {}' );
    tcs_unused_write( 'plugins/inactive/inactive.php', '<?php tcs_inactive_ref();' );
    tcs_unused_write( 'theme/functions.php', '<?php tcs_theme_ref();' );
    tcs_unused_write( 'mu-plugins/mu.php', '<?php tcs_mu_ref();' );
    tcs_unused_write( 'wp-includes/test.php', '<?php tcs_core_ref();' );
    tcs_unused_write( 'wp-admin/index.php', '<?php /* no reference */' );
    tcs_unused_write( 'wp-config.php', '<?php tcs_unused();' );
    $hook = new WP_Hook();
    $hook->callbacks = array( 10 => array( array( 'function' => 'tcs_runtime' ) ) );
    $GLOBALS['wp_filter'] = array( 'init' => $hook );
    $GLOBALS['shortcode_tags'] = array();
    $state = TaxoCommerce_System_Check_Unused_Code::begin( 5 );
    for ( $i = 0; $i < 200 && 'running' === $state['status']; ++$i ) {
        $state = TaxoCommerce_System_Check_Unused_Code::advance( $state );
    }
    tcs_unused_assert( 'completed' === $state['status'], 'The bounded scan did not finish.' );
    tcs_unused_assert( TaxoCommerce_System_Check_Unused_Code::save( $state ), 'Unable to save private snapshot.' );
    $saved = TaxoCommerce_System_Check_Unused_Code::state();
    tcs_unused_assert( $saved === $state, 'Compressed/chunked snapshot did not round-trip.' );
    $GLOBALS['tcs_unused_fail_save'] = true;
    $new = $state;
    $new['status'] = 'paused';
    tcs_unused_assert( ! TaxoCommerce_System_Check_Unused_Code::save( $new ) && $saved === TaxoCommerce_System_Check_Unused_Code::state(), 'Interrupted snapshot must preserve the previous report.' );
    $GLOBALS['tcs_unused_fail_save'] = false;
    tcs_unused_assert( TaxoCommerce_System_Check_Unused_Code::save( $state ) && count( $GLOBALS['tcs_unused_store'] ) === 2, 'The previous snapshot chunks must be removed.' );
    $report = TaxoCommerce_System_Check_Unused_Code::report( $state );
    tcs_unused_assert( ! $report['partial'], 'Unexpected incomplete coverage in fixture.' );
    $rows = array_column( $report['symbols'], null, 'name' );
    foreach ( array( 'tcs_cross', 'tcs_theme_ref', 'tcs_core_ref', 'tcs_mu_ref', 'tcs_callback', 'tcs_runtime' ) as $name ) {
        tcs_unused_assert( 'referenced' === $rows[ $name ]['status'], 'Cross-scope callback or reference missed: ' . $name );
    }
    foreach ( array( 'tcs_unused', 'tcs_recurse', 'tcs_renamed_unused', 'tcs_inactive_ref', 'TCS_Example::candidate_method' ) as $name ) {
        tcs_unused_assert( 'no_reference' === $rows[ $name ]['status'], 'False incoming reference: ' . $name );
    }
    tcs_unused_assert( 'guard_only' === $rows['tcs_guarded']['status'], 'Existence check is not execution.' );
    tcs_unused_assert( 'test_only' === $rows['tcs_test_only']['status'], 'Test references must be separated.' );
    tcs_unused_assert( ! isset( $rows['tcs_second_unused'] ), 'Inactive family definitions must be excluded.' );
    tcs_unused_assert( 0 === $rows['tcs_inactive_ref']['counts']['inactive'], 'Inactive consumer files must not be scanned.' );
    tcs_unused_assert( 2 === $report['schema'] && 'active_plugins_only' === $report['scope'], 'Explicit active-only schema and scope.' );
    tcs_unused_assert( 2 === $report['coverage']['inactive_plugins_excluded'] && 3 === count( $report['plugins'] ), 'Only active plugin entries and separate excluded count.' );
    foreach ( $report['plugins'] as $plugin ) {
        tcs_unused_assert( true === $plugin['active'], 'Inactive plugin must not be listed.' );
    }
    foreach ( $report['roots'] as $root ) {
        tcs_unused_assert( ! in_array( $root['label'], array( 'plugins/inactive', 'plugins/taxocommerce-second' ), true ), 'Inactive roots must not be inventoried.' );
    }
    tcs_unused_assert( in_array( 'inactive_plugins_not_scanned', $report['limitations'], true ), 'The scope limitation must be explicit.' );
    tcs_unused_assert( 'review' === $rows['tcs_duplicate']['status'] && 2 === count( $rows['tcs_duplicate']['locations'] ), 'Duplicate declarations must be retained.' );
    tcs_unused_assert( 'no_reference' !== $rows['TCS_Example::registered_method']['status'], 'Literal method callback was missed.' );
    tcs_unused_assert( 'review' === $rows['TCS_Example::__construct']['status'], 'Implicit language callbacks require review.' );
    tcs_unused_assert( ! isset( $rows['external_function'] ) && ! isset( $rows['tcs_test_helper'] ) && ! isset( $rows['tcs_vendor_helper'] ), 'Non-family/test/vendor definitions must not become targets.' );
    tcs_unused_assert( $report['coverage']['files_discovered'] === $report['coverage']['reference_files_read'], 'Reference coverage mismatch.' );
    tcs_unused_assert( false === strpos( json_encode( $report ), $fixture ), 'Absolute paths leaked in report.' );
    $old_state = $state;
    $old_state['schema'] = 1;
    tcs_unused_assert( TaxoCommerce_System_Check_Unused_Code::save( $old_state ) && false === TaxoCommerce_System_Check_Unused_Code::state(), 'Old-scope snapshots must not be presented as active-only.' );
    tcs_unused_assert( TaxoCommerce_System_Check_Unused_Code::save( $state ) && $state === TaxoCommerce_System_Check_Unused_Code::state(), 'Current scope still round-trips.' );
    $main = file_get_contents( $base . '/taxocommerce-system-check.php' );
    $server = file_get_contents( $base . '/includes/system-check/seo-system-server-status.php' );
    $source = file_get_contents( $base . '/includes/class-taxocommerce-system-check-unused-code.php' );
    tcs_unused_assert( false !== strpos( $server, "$" . "tabs['unused_code']" ) && false !== strpos( $main, 'assets/unused-code.js' ), 'Subtab or assets not connected.' );
    tcs_unused_assert( false === strpos( $source, 'wp_schedule_' ) && false === strpos( $source, 'as_schedule_' ), 'Do not add another permanent worker.' );
    echo "Unused code: cross-plugin/core/theme/MU references, guard, test, recursion, active-only scope, duplicate, methods, coverage and routing OK.\n";
} finally {
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fixture, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
    foreach ( $iterator as $entry ) {
        if ( $entry->isDir() && ! $entry->isLink() ) { rmdir( $entry->getPathname() ); } else { unlink( $entry->getPathname() ); }
    }
    rmdir( $fixture );
}
