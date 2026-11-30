<?php
/** CLI-only smoke test of the independent Tasks Lite admin header. */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}

define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['tctl_test_actions'] = array();
$GLOBALS['tctl_test_assets'] = array();
$GLOBALS['tctl_test_allowed'] = true;
$GLOBALS['tctl_test_count'] = 0;
function tctl_assert( $result, $message ) {
    if ( ! $result ) {
        fwrite( STDERR, $message . "\n" );
        exit( 1 );
    }
    ++$GLOBALS['tctl_test_count'];
}
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['tctl_test_actions'][ $hook ][] = $callback; }
function register_activation_hook( $file, $callback ) { $GLOBALS['tctl_test_activation'] = $callback; }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['tctl_test_allowed']; }
function wp_die( $message, $title = '', $args = array() ) { throw new RuntimeException( $message, $args['response'] ?? 500 ); }
function __( $message, $domain ) { tctl_assert( 'taxocommerce-tasks-lite' === $domain, 'Wrong text domain' ); return $message; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $message, $domain ) { return esc_html( __( $message, $domain ) ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_attr__( $message, $domain ) { return esc_attr( __( $message, $domain ) ); }
function esc_textarea( $value ) { return esc_html( $value ); }
function esc_url( $url ) { return esc_html( $url ); }
function sanitize_key( $key ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function wp_unslash( $value ) { return $value; }
function admin_url( $path ) { return '/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function plugins_url( $path, $file ) { return '/plugins/taxocommerce-tasks-lite/' . $path; }
function wp_enqueue_style( $handle, $src, $deps, $version ) { $GLOBALS['tctl_test_assets'][] = array( $handle, $src, $version ); }
function wp_enqueue_script( $handle, $src, $deps, $version, $footer ) { $GLOBALS['tctl_test_assets'][] = array( $handle, $src, $version ); }
function get_file_data( $file, $headers ) {
    $text = file_get_contents( $file );
    $result = array();
    foreach ( $headers as $key => $label ) {
        $result[ $key ] = preg_match( '/^\s*\*\s*' . preg_quote( $label, '/' ) . ':\s*(.+)$/m', $text, $match ) ? trim( $match[1] ) : '';
    }
    return $result;
}
function get_option( $key, $default = false ) { return $default; }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="test">'; }
function submit_button( $text, $type = 'primary', $name = 'submit', $wrap = true ) { echo '<button>' . esc_html( $text ) . '</button>'; }
function selected( $value, $current, $echo = true ) { return $value === $current ? ' selected="selected"' : ''; }
function absint( $value ) { return abs( (int) $value ); }
class TCTL_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public function prepare( $query, ...$args ) { return $query; }
    public function get_var( $query ) { return 0; }
    public function get_results( $query ) { return array(); }
}
$GLOBALS['wpdb'] = new TCTL_Test_DB();
require dirname( __DIR__ ) . '/taxocommerce-tasks-lite.php';
use TaxoCommerce\TasksLite\Admin;
use TaxoCommerce\TasksLite\Header;
use TaxoCommerce\TasksLite\Storage;
use const TaxoCommerce\TasksLite\VERSION;
foreach ( $GLOBALS['tctl_test_actions']['plugins_loaded'] as $callback ) { $callback(); }
tctl_assert( '0.1.4' === VERSION, 'Wrong version' );
tctl_assert( 'wp_tctasks_lite_tasks' === Storage::table(), 'Lite task table changed' );
tctl_assert( isset( $GLOBALS['tctl_test_actions']['admin_post_tctl_save_task'], $GLOBALS['tctl_test_actions']['admin_post_tctl_delete_task'], $GLOBALS['tctl_test_actions']['admin_post_tctl_autocheck_run'], $GLOBALS['tctl_test_actions']['admin_post_tctl_autocheck_export'] ), 'Existing admin actions missing' );
foreach ( array( 'tasks', 'manual', 'autocheck', 'pro', 'unexpected' ) as $tab ) {
    $_GET = array( 'page' => 'taxocommerce-tasks-lite', 'tab' => $tab );
    ob_start(); Admin::render(); $html = ob_get_clean();
    tctl_assert( 1 === substr_count( $html, '<header class="tctl-hero">' ), 'Missing or duplicate header: ' . $tab );
    tctl_assert( 1 === substr_count( $html, '<h1>' ), 'Duplicate h1: ' . $tab );
    tctl_assert( false !== strpos( $html, 'TaxoCommerce Tasks Lite' ), 'Wrong title' );
    tctl_assert( false !== strpos( $html, 'https://asociacionfocazul.com/taxocommerce-tasks-lite/' ), 'Wrong official link' );
    tctl_assert( false !== strpos( $html, 'Version 0.1.4' ) && false !== strpos( $html, 'Last updated: 2026-11-30' ), 'Wrong release metadata' );
    tctl_assert( false !== strpos( $html, '<details class="tctl-hero-history">' ) && false !== strpos( $html, '## 0.1.3' ), 'History missing' );
    tctl_assert( false === strpos( $html, 'tc-family-hero' ), 'Pro header included' );
    tctl_assert( 4 === substr_count( $html, 'class="nav-tab' ) - 1, 'Navigation changed' );
    if ( 'manual' === $tab && getenv( 'TCTL_RENDER' ) ) { file_put_contents( getenv( 'TCTL_RENDER' ), $html ); }
}
$_GET = array( 'page' => 'taxocommerce-tasks' ); Admin::assets();
tctl_assert( 0 === count( $GLOBALS['tctl_test_assets'] ), 'Lite assets loaded in Pro' );
$_GET = array( 'page' => 'taxocommerce-tasks-lite' ); Admin::assets();
tctl_assert( 2 === count( $GLOBALS['tctl_test_assets'] ), 'Lite assets not loaded' );
tctl_assert( '0.1.4' === $GLOBALS['tctl_test_assets'][0][2], 'Styles not cache-busted' );
$GLOBALS['tctl_test_allowed'] = false;
try { Admin::render(); tctl_assert( false, 'Unauthorized render permitted' ); }
catch ( RuntimeException $e ) { tctl_assert( 403 === $e->getCode(), 'Wrong permission response' ); }
Admin::assets();
tctl_assert( 2 === count( $GLOBALS['tctl_test_assets'] ), 'Assets loaded for unauthorized user' );
echo 'PASS: ' . $GLOBALS['tctl_test_count'] . " assertions (including gettext domain calls).\n";
