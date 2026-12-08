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
function is_admin() { return $GLOBALS['tcs_test_admin'] ?? true; }
function __( $text, $domain = '' ) {
    if ( 'taxocommerce-snippets' === $domain && ! empty( $GLOBALS['tcs_test_forbid_gettext'] ) ) {
        throw new RuntimeException( 'Unnecessary Snippets translation: ' . $text );
    }
    return $text;
}
function esc_attr__( $text, $domain = '' ) { return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $url ) { return esc_html( $url ); }
function sanitize_key( $text ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $text ) ); }
function get_current_screen() { return $GLOBALS['tcs_test_screen'] ?? null; }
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
$GLOBALS['tcs_test_admin'] = false;
$GLOBALS['tcs_test_forbid_gettext'] = true;
TCS_Snippets::register();
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['labels'], array(), 'no private admin labels on storefront' );
tcs_test_expect( isset( $GLOBALS['tcs_test_shortcodes']['taxocommerce_snippet'] ), true, 'storefront shortcode remains registered' );
$early_registry = new class() {
    public $registered = array();
    public function register_module( $key, $settings ) { $this->registered[$key] = $settings; }
};
TCS_Admin::register_core( $early_registry );
tcs_test_expect( isset( $early_registry->registered['snippets'] ), true, 'technical registry works before init without gettext' );
$GLOBALS['tcs_test_admin'] = true;
$GLOBALS['tcs_test_forbid_gettext'] = false;
TCS_Snippets::register();

tcs_test_expect( isset( $GLOBALS['tcs_test_cpt']['tcs_snippet'] ), true, 'private post type registered' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['public'], false, 'not publicly queryable' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_rest'], false, 'REST disabled' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['capabilities']['edit_posts'], 'manage_options', 'admin-only modification' );
tcs_test_expect( isset( $GLOBALS['tcs_test_shortcodes']['taxocommerce_snippet'] ), true, 'native shortcode registered' );
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['labels']['all_items'], 'Snippets', 'single main menu label' );
// A clean site without Core must retain a working native WordPress menu.
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_menu'], true, 'standalone menu without Core' );
TCS_Admin::menu();
tcs_test_expect( count( $GLOBALS['tcs_test_submenus'] ), 3, 'standalone hidden tools are registered' );
foreach ( $GLOBALS['tcs_test_submenus'] as $entry ) {
    tcs_test_expect( $entry['parent'], null, 'standalone tools are hidden from native menu' );
}

// A second bootstrap scenario with the optional family Core: the CPT is nested.
if ( true ) {
    function taxocommerce_core() { return null; }
}
TCS_Snippets::register();
tcs_test_expect( $GLOBALS['tcs_test_cpt']['tcs_snippet']['show_in_menu'], 'taxocommerce-core', 'Core family submenu, no separate top-level entry' );
$GLOBALS['tcs_test_submenus'] = array();
TCS_Admin::menu();
tcs_test_expect( count( $GLOBALS['tcs_test_submenus'] ), 3, 'family tools are available but not added to Core menu' );
foreach ( $GLOBALS['tcs_test_submenus'] as $entry ) {
    tcs_test_expect( $entry['parent'], null, 'Core menu contains no separate tools' );
}
// All tool links remain within the plugin even though only one menu item is visible.
ob_start();
TCS_Admin::tabs( 'user' );
$tabs = ob_get_clean();
tcs_test_expect( substr_count( $tabs, '<a class="nav-tab' ), 5, 'five internal tabs exist' );
tcs_test_expect( substr_count( $tabs, 'nav-tab-active' ), 1, 'one selected tab' );
foreach ( array( 'edit.php?post_type=tcs_snippet', 'post-new.php?post_type=tcs_snippet', 'page=tcs-user-manual', 'page=tcs-technical-manual', 'page=tcs-autocheck' ) as $link ) {
    tcs_test_expect( false !== strpos( $tabs, $link ), true, 'native editing and existing tool links remain' );
}
$GLOBALS['tcs_test_screen'] = (object) array( 'post_type' => TCS_Snippets::TYPE, 'base' => 'edit', 'action' => '' );
ob_start();
TCS_Admin::native_tabs();
$native = ob_get_clean();
tcs_test_expect( false !== strpos( $native, 'nav-tab-active' ), true, 'list has internal tabs' );
$GLOBALS['tcs_test_screen'] = (object) array( 'post_type' => 'post', 'base' => 'edit', 'action' => '' );
ob_start();
TCS_Admin::native_tabs();
tcs_test_expect( ob_get_clean(), '', 'other WordPress editors unaffected' );
$_GET['page'] = 'tcs-autocheck';
tcs_test_expect( TCS_Admin::parent_file( 'other-parent' ), 'taxocommerce-core', 'tools highlight TaxoCommerce family root' );
tcs_test_expect( TCS_Admin::submenu_file( 'other-slug' ), 'edit.php?post_type=tcs_snippet', 'tools highlight the single Snippets entry' );
$_GET['page'] = 'other-plugin';
tcs_test_expect( TCS_Admin::parent_file( 'other-parent' ), 'other-parent', 'unrelated admin root unchanged' );
tcs_test_expect( TCS_Admin::submenu_file( 'other-slug' ), 'other-slug', 'unrelated admin submenu unchanged' );
unset( $_GET['page'] );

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
