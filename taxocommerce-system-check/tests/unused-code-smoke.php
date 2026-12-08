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
            public function registered_method() {}
        }
        add_action("init", array("TCS_Example", "registered_method"));
    ' );
    tcs_unused_write( 'plugins/taxocommerce-first/tests/fixture.php', '<?php function tcs_test_helper() {} tcs_test_only();' );
    tcs_unused_write( 'plugins/taxocommerce-first/vendor/third-party.php', '<?php function tcs_vendor_helper() {}' );
    tcs_unused_write( 'plugins/taxocommerce-second/second.php', '<?php function tcs_duplicate() {} function tcs_second_unused() {}' );
    tcs_unused_write( 'plugins/renamed/custom.php', '<?php function tcs_renamed_unused() {}' );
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
    $report = TaxoCommerce_System_Check_Unused_Code::report( $state );
    tcs_unused_assert( ! $report['partial'], 'Unexpected incomplete coverage in fixture.' );
    $rows = array_column( $report['symbols'], null, 'name' );
    foreach ( array( 'tcs_cross', 'tcs_theme_ref', 'tcs_core_ref', 'tcs_mu_ref', 'tcs_callback', 'tcs_runtime' ) as $name ) {
        tcs_unused_assert( 'referenced' === $rows[ $name ]['status'], 'Cross-scope callback or reference missed: ' . $name );
    }
    foreach ( array( 'tcs_unused', 'tcs_recurse', 'tcs_second_unused', 'tcs_renamed_unused', 'TCS_Example::candidate_method' ) as $name ) {
        tcs_unused_assert( 'no_reference' === $rows[ $name ]['status'], 'False incoming reference: ' . $name );
    }
    tcs_unused_assert( 'guard_only' === $rows['tcs_guarded']['status'], 'Existence check is not execution.' );
    tcs_unused_assert( 'test_only' === $rows['tcs_test_only']['status'], 'Test references must be separated.' );
    tcs_unused_assert( 'review' === $rows['tcs_inactive_ref']['status'], 'Inactive consumers must not be ignored or marked active.' );
    tcs_unused_assert( 'review' === $rows['tcs_duplicate']['status'] && 2 === count( $rows['tcs_duplicate']['locations'] ), 'Duplicate declarations must be retained.' );
    tcs_unused_assert( 'no_reference' !== $rows['TCS_Example::registered_method']['status'], 'Literal method callback was missed.' );
    tcs_unused_assert( ! isset( $rows['external_function'], $rows['tcs_test_helper'], $rows['tcs_vendor_helper'] ), 'Non-family/test/vendor definitions must not become targets.' );
    tcs_unused_assert( $report['coverage']['files_discovered'] === $report['coverage']['reference_files_read'], 'Reference coverage mismatch.' );
    tcs_unused_assert( false === strpos( json_encode( $report ), $fixture ), 'Absolute paths leaked in report.' );
    $main = file_get_contents( $base . '/taxocommerce-system-check.php' );
    $server = file_get_contents( $base . '/includes/system-check/seo-system-server-status.php' );
    $source = file_get_contents( $base . '/includes/class-taxocommerce-system-check-unused-code.php' );
    tcs_unused_assert( false !== strpos( $server, "$" . "tabs['unused_code']" ) && false !== strpos( $main, 'assets/unused-code.js' ), 'Subtab or assets not connected.' );
    tcs_unused_assert( false === strpos( $source, 'wp_schedule_' ) && false === strpos( $source, 'as_schedule_' ), 'Do not add another permanent worker.' );
    echo "Unused code: cross-plugin/core/theme/MU references, guard, test, recursion, inactive, duplicate, methods, coverage and routing OK.\n";
} finally {
    $iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fixture, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
    foreach ( $iterator as $entry ) {
        if ( $entry->isDir() && ! $entry->isLink() ) { rmdir( $entry->getPathname() ); } else { unlink( $entry->getPathname() ); }
    }
    rmdir( $fixture );
}
