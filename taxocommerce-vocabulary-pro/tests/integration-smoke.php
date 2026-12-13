<?php
/** Offline package transition/boot regression. Never loads a live WordPress. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DB_NAME', 'tcvp_fixture' );
define( 'ARRAY_A', 'ARRAY_A' );
$scenario = $argv[1] ?? 'clean';
$GLOBALS['tcvp_options'] = array( 'taxocommerce_vocabulary_db_version' => '0.3.1' );
$GLOBALS['tcvp_hooks'] = array();
$GLOBALS['tcvp_writes'] = 0;
$GLOBALS['tcvp_menus'] = array();
$GLOBALS['tcvp_network'] = array();
$GLOBALS['tcvp_translations'] = array();
if ( 'conflict' === $scenario ) {
    $GLOBALS['tcvp_options']['active_plugins'] = array( 'taxocommerce-vocabulary/taxocommerce-vocabulary.php' );
} elseif ( 'network-conflict' === $scenario ) {
    $GLOBALS['tcvp_network'] = array( 'taxocommerce-auditor/taxocommerce-auditor.php' => time() );
}
function tcvp_assert( $ok, $message ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL Vocabulary Pro: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
    $GLOBALS['tcvp_hooks'][$hook][] = array( $callback, $priority );
    return true;
}
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { return add_action( $hook, $callback, $priority, $args ); }
function do_action( $hook, ...$args ) {
    $callbacks = $GLOBALS['tcvp_hooks'][$hook] ?? array();
    usort( $callbacks, static function ( $a, $b ) { return $a[1] <=> $b[1]; } );
    foreach ( $callbacks as $callback ) { call_user_func_array( $callback[0], $args ); }
}
function has_filter( $hook ) { return ! empty( $GLOBALS['tcvp_hooks'][$hook] ); }
function has_action( $hook ) { return has_filter( $hook ); }
function register_activation_hook( $file, $callback ) { add_action( 'activate_fixture', $callback ); }
function register_deactivation_hook( $file, $callback ) { add_action( 'deactivate_fixture', $callback ); }
function get_option( $key, $default = false ) { return $GLOBALS['tcvp_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = null ) { ++$GLOBALS['tcvp_writes']; $GLOBALS['tcvp_options'][$key] = $value; return true; }
function get_site_option( $key, $default = false ) { return $GLOBALS['tcvp_network']; }
function is_multisite() { return ! empty( $GLOBALS['tcvp_network'] ); }
function get_transient( $key ) { return false; }
function absint( $value ) { return abs( (int) $value ); }
function plugin_dir_path( $path ) { return dirname( $path ) . '/'; }
function plugin_dir_url( $path ) { return 'https://example.invalid/' . basename( dirname( $path ) ) . '/'; }
function is_admin() { return true; }
function current_user_can( $cap ) { return true; }
function did_action( $hook ) { return 0; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function __( $value, $domain = '' ) { $GLOBALS['tcvp_translations'][] = $domain; return $value; }
function esc_html__( $value, $domain = '' ) { return esc_html( __( $value, $domain ) ); }
function esc_attr__( $value, $domain = '' ) { return esc_attr( __( $value, $domain ) ); }
function admin_url( $path ) { return '/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function add_menu_page( $title, $label, $cap, $slug, $callback, ...$rest ) { $GLOBALS['tcvp_menus'][$slug] = $callback; }
function add_submenu_page( $parent, $title, $label, $cap, $slug, $callback ) { $GLOBALS['tcvp_menus'][$slug] = $callback; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { $GLOBALS['tcvp_cleared'][] = array( $hook, $args ); return 1; }
function current_time( $type, $gmt = false ) { return '2026-12-07 10:00:00'; }
function get_file_data( $file, $fields ) {
    preg_match( '/^ \* Release Date: (.+)$/m', file_get_contents( $file ), $match );
    return array( 'released' => $match[1] ?? '' );
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/i', '', $value ) ); }
function wp_unslash( $value ) { return $value; }
function wp_enqueue_style( $handle, $src = '', $deps = array(), $ver = false ) { $GLOBALS['tcvp_assets'][$handle] = $ver; }
function wp_enqueue_script( $handle, $src = '', $deps = array(), $ver = false, $footer = false ) { $GLOBALS['tcvp_assets'][$handle] = array( $ver, $footer ); }
function wp_register_style( ...$args ) {}
function wp_add_inline_style( ...$args ) {}
function wp_die( $message ) { throw new RuntimeException( $message ); }
require dirname( __DIR__ ) . '/taxocommerce-vocabulary-pro.php';
tcvp_assert( array() === $GLOBALS['tcvp_translations'], 'bootstrap triggers no early translations' );
tcvp_assert( 1 === count( $GLOBALS['tcvp_hooks']['activate_fixture'] ) && 1 === count( $GLOBALS['tcvp_hooks']['deactivate_fixture'] ), 'one activation/deactivation owner' );
if ( 'clean' !== $scenario ) {
    tcvp_assert( ! class_exists('TCV_Schema',false) && ! class_exists('TaxoCommerce\\Auditor\\Plugin',false), 'legacy active => no duplicate service boot' );
    tcvp_assert( ! has_action('tcv_classifier_catalogue_step') && ! has_action('taxocommerce_auditor_process_batch'), 'conflict registers no worker' );
    try { TCV_Pro::activate(); tcvp_assert(false,'conflicting activation must fail'); } catch ( RuntimeException $e ) {}
    tcvp_assert( 0 === $GLOBALS['tcvp_writes'], 'conflict changes no data' );
    echo 'Vocabulary Pro conflict regression: PASS (' . $scenario . ')' . PHP_EOL;
    exit( 0 );
}
do_action('plugins_loaded');
tcvp_assert( array() === $GLOBALS['tcvp_translations'], 'internal services trigger no translations before init' );
tcvp_assert( class_exists('TCV_Classifier') && class_exists('TaxoCommerce\\Auditor\\Rules'), 'both native modules loaded from the integrated package' );
tcvp_assert( has_action('admin_post_tcv_classifier_load_review') && has_action('wp_ajax_tcv_classifier_run_approve') && has_action('wp_ajax_tcv_classifier_run_tick') && class_exists('TCV_Pro_Classifier_Run'), 'adaptive classifier registers review loader without another worker' );
tcvp_assert( 1 === count($GLOBALS['tcvp_hooks']['tcv_classifier_catalogue_step']) && 1 === count($GLOBALS['tcvp_hooks']['taxocommerce_auditor_process_batch']), 'exactly one callback per worker' );
tcvp_assert( has_filter('taxocommerce_vocabulary_linguistic_relations') && has_filter('taxocommerce_auditor_inspect_product_for_enrichment'), 'existing consumer hooks preserved' );
tcvp_assert( ! has_filter('taxocommerce_auditor_product_audit_busy'), 'no cross-reader blocker registered' );
tcvp_assert( 1 === count($GLOBALS['tcvp_hooks']['admin_menu']), 'one menu owner' );
TCV_Pro_Admin::menu();
tcvp_assert( array('taxocommerce-vocabulary-pro','taxocommerce-vocabulary','taxocommerce-auditor') === array_keys($GLOBALS['tcvp_menus']), 'one new menu and two legacy route aliases' );
ob_start();
TCV_Pro_Admin::navigation('audit','products');
$html = ob_get_clean();
tcvp_assert( false !== strpos($html,'Productos') && false !== strpos($html,'Atributos') && false !== strpos($html,'Clasificador') && false === strpos($html,'Revisar propuestas') && false !== strpos($html,'FAQs') && 1 === substr_count($html,'nav-tab-active'), 'shared navigation includes both modules with one selected tab' );
ob_start();
TCV_Pro_Admin::header();
$header = ob_get_clean();
tcvp_assert( false !== strpos( $header, 'tc-family-hero' ) && false !== strpos( $header, 'v' . TAXOCOMMERCE_VOCABULARY_PRO_VERSION ) && false !== strpos( $header, '2026-12-13' ) && false !== strpos( $header, 'Historial' ), 'common header exposes actual version, release date and changelog' );
$GLOBALS['tcvp_assets'] = array();
$_GET['page'] = 'taxocommerce-vocabulary';
TCV_Admin::assets( 'custom-host-screen' );
TCV_Pro_Admin::assets( 'custom-host-screen' );
tcvp_assert( array( TAXOCOMMERCE_VOCABULARY_PRO_VERSION, true ) === $GLOBALS['tcvp_assets']['tcv-classifier-bulk'] && TAXOCOMMERCE_VOCABULARY_PRO_VERSION === $GLOBALS['tcvp_assets']['tcv-pro-family-header'], 'custom host loads worker and header with actual package version' );
unset( $_GET['page'] );
$classifier_admin = file_get_contents( dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-admin.php' );
$classifier_screen = substr( $classifier_admin, strpos( $classifier_admin, 'private static function classifier()' ), strpos( $classifier_admin, 'public static function analyze_filtered()' ) - strpos( $classifier_admin, 'private static function classifier()' ) );
tcvp_assert( false === strpos( $classifier_screen, 'Auditar y mejorar productos' ) && false !== strpos( $classifier_screen, 'Clasificar productos' ) && false !== strpos( $classifier_screen, '1. Proponer mejoras' ) && false !== strpos( $classifier_screen, 'start_classifier' ) && false !== strpos( $classifier_screen, 'tcv_analyze_filtered' ), 'Classifier UI is separate from product auditing and retains its proposal action' );
TCV_Pro::activate();
tcvp_assert( 0 === $GLOBALS['tcvp_writes'], 'existing schema version activates without changing data' );
$GLOBALS['tcvp_options']['tcv_classifier_catalogue_job'] = array('id'=>'fixture','status'=>'running','cursor'=>25,'total'=>50);
$GLOBALS['tcvp_options']['taxocommerce_auditor_state_products'] = array('status'=>'queued','cursor'=>20);
$GLOBALS['tcvp_options']['taxocommerce_auditor_report_products'] = array('completed_gmt'=>'2026-12-01','finding_count'=>2);
tcvp_assert( array('vocabulary','products') === TCV_Pro::transition_blockers(), 'transition detects live legacy work' );
try { TCV_Pro::activate(); tcvp_assert(false,'live jobs must prevent transition'); } catch ( RuntimeException $e ) {}
$report = $GLOBALS['tcvp_options']['taxocommerce_auditor_report_products'];
TCV_Pro::deactivate();
tcvp_assert( 'paused' === $GLOBALS['tcvp_options']['tcv_classifier_catalogue_job']['status'] && 25 === $GLOBALS['tcvp_options']['tcv_classifier_catalogue_job']['cursor'], 'deactivation pauses the writer and preserves its cursor' );
tcvp_assert( 'paused' === $GLOBALS['tcvp_options']['taxocommerce_auditor_state_products']['status'] && $report === $GLOBALS['tcvp_options']['taxocommerce_auditor_report_products'], 'deactivation preserves native audit history' );
tcvp_assert( array() === TCV_Pro::transition_blockers(), 'paused workers allow explicit transition after lock release' );
echo "Vocabulary Pro integrated bootstrap and transition: PASS\n";
