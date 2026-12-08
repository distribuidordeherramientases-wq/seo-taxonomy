<?php
/**
 * Standalone regression for the independent plugin bootstrap and shortcode.
 *
 * Run: php tests/standalone-bootstrap-smoke.php
 *
 * @package TaxoCommerceSnippets
 */
define( 'ABSPATH', __DIR__ );
define( 'DOING_AUTOSAVE', false );

$GLOBALS['tcs_test_posts'] = array();
$GLOBALS['tcs_test_meta'] = array();
$GLOBALS['tcs_test_shortcodes'] = array();
$GLOBALS['tcs_test_hooks'] = array();
$GLOBALS['tcs_test_cpt'] = array();
$GLOBALS['tcs_test_submenus'] = array();

function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function plugin_basename( $file ) { return basename( dirname( $file ) ) . '/' . basename( $file ); }
function add_action( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['tcs_test_hooks'][ $hook ] = $callback; }
function add_filter( $hook, $callback, $priority = 10, $args = 1 ) { $GLOBALS['tcs_test_hooks'][ $hook ] = $callback; }
function __( $text, $domain = '' ) { return $text; }
function register_post_type( $slug, $args ) { $GLOBALS['tcs_test_cpt'][ $slug ] = $args; }
function add_shortcode( $tag, $callback ) { $GLOBALS['tcs_test_shortcodes'][ $tag ] = $callback; }
function add_submenu_page( $parent_slug, $page_title, $menu_title, $capability, $menu_slug, $callback ) {
    $GLOBALS['tcs_test_submenus'][] = array( 'parent' => $parent_slug, 'slug' => $menu_slug );
    return 'taxocommerce-test-screen';
}
function admin_url( $path ) { return '/wp-admin/' . $path; }
function did_action( $hook ) { return 0; }
function shortcode_atts( $defaults, $atts, $tag ) { return array_merge( $defaults, $atts ); }
function absint( $id ) { return abs( (int) $id ); }
function current_user_can( $cap ) { return 'manage_options' === $cap; }
function wp_is_post_revision( $id ) { return false; }
function wp_unslash( $value ) { return stripslashes( $value ); }
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'valid-' . $action; }
function wp_kses_post( $value ) { return strip_tags( $value, '<p><strong><em><a><span><br>' ); }
function update_post_meta( $id, $key, $value ) { $GLOBALS['tcs_test_meta'][ $id ][ $key ] = $value; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['tcs_test_meta'][ $id ][ $key ] ?? ''; }
function get_post( $id ) { return $GLOBALS['tcs_test_posts'][ $id ] ?? null; }

function tcs_test_expect( $actual, $expected, $message ) {
    if ( $actual !== $expected ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/taxocommerce-snippets.php';
TCS_Snippets::register();

tcs_test_expect( isset( $GLOBALS['tcs_test_cpt']['tcs_snippet'] ), true, 'private post type registered' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['public'], false, 'not publicly queryable' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_rest'], false, 'REST disabled' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['capabilities']['edit_posts'], 'manage_options', 'admin-only modification' );
tcs_test_expect( isset( $GLOBALS['tcs_test_shortcodes']['taxocommerce_snippet'] ), true, 'native shortcode registered' );
// A clean site without Core must retain a working native WordPress menu.
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_menu'], true, 'standalone menu without Core' );
TCS_Admin::menu();
tcs_test_expect( count( $GLOBALS['tcs_test_submenus'] ), 3, 'standalone manuals and autocheck available' );
foreach ( $GLOBALS['tcs_test_submenus'] as $entry ) {
    tcs_test_expect( $entry['parent'], 'edit.php?post_type=tcs_snippet', 'standalone menu parent' );
}

// A second bootstrap scenario with the optional family Core: the CPT is nested.
if ( true ) {
    function taxocommerce_core() { return null; }
}
TCS_Snippets::register();
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_menu'], 'taxocommerce-core', 'Core family submenu, no separate top-level entry' );
$GLOBALS['tcs_test_submenus'] = array();
TCS_Admin::menu();
tcs_test_expect( count( $GLOBALS['tcs_test_submenus'] ), 3, 'family manuals and autocheck available' );
foreach ( $GLOBALS['tcs_test_submenus'] as $entry ) {
    tcs_test_expect( $entry['parent'], 'taxocommerce-core', 'family documentation parent' );
}
$module_registry = new class() {
    public $registered = array();
    public function register_module( $key, $settings ) { $this->registered[$key] = $settings; }
};
TCS_Admin::register_core( $module_registry );
tcs_test_expect( isset( $module_registry->registered['snippets'] ), true, 'optional Core module registration' );
tcs_test_expect( $module_registry->registered['snippets']['admin_url'], '/wp-admin/edit.php?post_type=tcs_snippet', 'Core dashboard links to native list' );
tcs_test_expect( TCS_Snippets::code( 123 ), '[taxocommerce_snippet id="123"]', 'shortcode generated' );

$post = (object) array( 'ID' => 123, 'post_type' => TCS_Snippets::TYPE, 'post_status' => 'publish' );
$GLOBALS['tcs_test_posts'][123] = $post;
$_POST = array(
    'tcs_snippet_nonce' => 'valid-tcs_snippet_save_123',
    'tcs_snippet_html' => '<p>Horario <strong>abierto</strong><script>alert(1)</script></p>',
    'tcs_snippet_enabled' => '1',
);
TCS_Snippets::save( 123, $post );
tcs_test_expect( get_post_meta( 123, TCS_Snippets::ACTIVE_META ), '1', 'activation saved' );
tcs_test_expect( strpos( get_post_meta( 123, TCS_Snippets::CODE_META ), '<script>' ), false, 'unsafe tag removed on save' );
tcs_test_expect( strpos( TCS_Snippets::shortcode( array( 'id' => 123 ) ), '<p>Horario' ) === 0, true, 'active snippet renders' );

$_POST['tcs_snippet_enabled'] = '0';
TCS_Snippets::save( 123, $post );
tcs_test_expect( TCS_Snippets::shortcode( array( 'id' => 123 ) ), '', 'disabled snippet hidden' );

$_POST['tcs_snippet_enabled'] = '1';
$_POST['tcs_snippet_nonce'] = 'bad';
TCS_Snippets::save( 123, $post );
tcs_test_expect( get_post_meta( 123, TCS_Snippets::ACTIVE_META ), '0', 'invalid nonce cannot update' );

$GLOBALS['tcs_test_posts'][123]->post_status = 'draft';
tcs_test_expect( TCS_Snippets::shortcode( array( 'id' => 123 ) ), '', 'draft hidden' );
tcs_test_expect( TCS_Snippets::shortcode( array( 'id' => 999 ) ), '', 'unknown ID hidden' );
tcs_test_expect( TCS_Snippets::shortcode( array( 'id' => 0 ) ), '', 'invalid ID hidden' );

echo "TaxoCommerce Snippets standalone regression: OK\n";
