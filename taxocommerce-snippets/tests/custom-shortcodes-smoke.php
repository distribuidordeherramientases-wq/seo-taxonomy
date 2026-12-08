<?php
/**
 * Independent tests: user-named shortcodes, collisions, composition and recursion.
 *
 * Run: php tests/custom-shortcodes-smoke.php
 *
 * @package TaxoCommerceSnippets
 */
define( 'ABSPATH', __DIR__ );
define( 'DOING_AUTOSAVE', false );

$GLOBALS['tcs_custom_posts'] = array();
$GLOBALS['tcs_custom_meta'] = array();
$GLOBALS['tcs_custom_codes'] = array();
$GLOBALS['tcs_custom_allow_edit'] = true;

function tcs_custom_expect( $actual, $expected, $message ) {
    if ( $actual !== $expected ) {
        fwrite( STDERR, 'FAIL ' . $message . ': ' . var_export( $actual, true ) . PHP_EOL );
        exit( 1 );
    }
}
function is_admin() { return false; }
function __( $s, $domain = '' ) { return $s; }
function register_post_type( $slug, $args ) { return true; }
function add_shortcode( $tag, $callback ) { $GLOBALS['tcs_custom_codes'][ $tag ] = $callback; }
function shortcode_exists( $tag ) { return isset( $GLOBALS['tcs_custom_codes'][ $tag ] ); }
function shortcode_atts( $defaults, $atts, $tag ) { return array_merge( $defaults, (array) $atts ); }
function current_user_can( $cap ) { return $GLOBALS['tcs_custom_allow_edit']; }
function wp_is_post_revision( $id ) { return false; }
function absint( $id ) { return abs( (int) $id ); }
function sanitize_text_field( $s ) { return strip_tags( $s ); }
function wp_unslash( $s ) { return stripslashes( $s ); }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'test-' . $action; }
function wp_kses_post( $html ) { return strip_tags( $html, '<div><p><strong><em><span><a><br>' ); }
function add_query_arg( $key, $value, $location ) { return $location . '?' . $key . '=' . $value; }
function get_post( $id ) { return $GLOBALS['tcs_custom_posts'][ $id ] ?? null; }
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['tcs_custom_meta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['tcs_custom_meta'][ $id ][ $key ] = $value; }
function get_posts( $args ) {
    $result = array();
    foreach ( $GLOBALS['tcs_custom_posts'] as $id => $post ) {
        if ( $post->post_type !== $args['post_type'] || in_array( (int) $id, $args['post__not_in'] ?? array(), true ) ) {
            continue;
        }
        $status = $args['post_status'] ?? 'publish';
        if ( ! in_array( $post->post_status, (array) $status, true ) ) {
            continue;
        }
        foreach ( $args['meta_query'] ?? array() as $filter ) {
            $value = $GLOBALS['tcs_custom_meta'][ $id ][ $filter['key'] ] ?? null;
            if ( 'EXISTS' === ( $filter['compare'] ?? '' ) ? null === $value : $value !== $filter['value'] ) {
                continue 2;
            }
        }
        $result[] = $id;
    }
    sort( $result );
    $page = (int) ( $args['paged'] ?? 1 );
    return array_slice( $result, ( $page - 1 ) * $args['posts_per_page'], $args['posts_per_page'] );
}
function do_shortcode( $text ) {
    return preg_replace_callback( '/\\[([a-z][a-z0-9_]*)([^\\]]*)\\]/i', static function ( $match ) {
        $tag = strtolower( $match[1] );
        if ( ! isset( $GLOBALS['tcs_custom_codes'][ $tag ] ) ) {
            return $match[0];
        }
        $attributes = array();
        if ( preg_match( '/id="([0-9]+)"/', $match[2], $id ) ) {
            $attributes['id'] = $id[1];
        }
        return call_user_func( $GLOBALS['tcs_custom_codes'][ $tag ], $attributes, null, $tag );
    }, $text );
}

require_once dirname( __DIR__ ) . '/includes/class-tcs-snippets.php';
TCS_Snippets::register();

tcs_custom_expect( TCS_Snippets::normalize_alias( '[codigo_para_listar_cosas_]' ), 'codigo_para_listar_cosas_', 'bracketed identifier' );
tcs_custom_expect( TCS_Snippets::normalize_alias( 'Mi_Codigo' ), 'mi_codigo', 'case normalization' );
tcs_custom_expect( TCS_Snippets::normalize_alias( '[mal codigo]' ), '', 'space rejected' );
tcs_custom_expect( TCS_Snippets::normalize_alias( '123mal' ), '', 'numeric prefix rejected' );
tcs_custom_expect( TCS_Snippets::normalize_alias( 'mal-codigo' ), '', 'hyphen rejected' );
tcs_custom_expect( TCS_Snippets::normalize_alias( str_repeat( 'a', 65 ) ), '', 'oversized rejected' );

foreach ( array( 101, 102, 103 ) as $id ) {
    $GLOBALS['tcs_custom_posts'][ $id ] = (object) array(
        'ID' => $id,
        'post_type' => TCS_Snippets::TYPE,
        'post_status' => 'publish',
    );
}
function tcs_custom_save( $id, $alias, $html, $enabled = '1' ) {
    $_POST = array(
        'tcs_snippet_nonce' => 'test-tcs_snippet_save_' . $id,
        'tcs_snippet_html' => $html,
        'tcs_snippet_enabled' => $enabled,
        'tcs_snippet_alias' => $alias,
    );
    TCS_Snippets::save( $id, $GLOBALS['tcs_custom_posts'][ $id ] );
}
tcs_custom_save( 101, '[codigo_para_listar_cosas_]', '<p>Listado personalizado</p>' );
tcs_custom_expect( get_post_meta( 101, TCS_Snippets::ALIAS_META ), 'codigo_para_listar_cosas_', 'alias saved' );
tcs_custom_expect( TCS_Snippets::code( 101 ), '[codigo_para_listar_cosas_]', 'public copyable shortcode' );
tcs_custom_expect( TCS_Snippets::legacy_code( 101 ), '[taxocommerce_snippet id="101"]', 'original ID shortcode preserved' );

tcs_custom_save( 102, 'codigo_para_listar_cosas_', '<p>Otro</p>' );
tcs_custom_expect( get_post_meta( 102, TCS_Snippets::ALIAS_META ), '', 'duplicate alias cannot be saved' );
tcs_custom_expect( strpos( TCS_Snippets::save_redirect( '/post.php' ), 'collision' ) !== false, true, 'collision feedback sent to editor' );

$GLOBALS['tcs_custom_codes']['otro_plugin'] = static function () { return '<strong>Componente externo</strong>'; };
tcs_custom_save( 102, 'otro_plugin', '<p>Otro</p>' );
tcs_custom_expect( get_post_meta( 102, TCS_Snippets::ALIAS_META ), '', 'third-party shortcode cannot be hijacked' );

tcs_custom_save( 103, 'lista_auxiliar', '<p>Auxiliar</p>' );
TCS_Snippets::register_aliases();
tcs_custom_expect( shortcode_exists( 'codigo_para_listar_cosas_' ), true, 'named shortcode registered' );
tcs_custom_expect( shortcode_exists( 'lista_auxiliar' ), true, 'second named shortcode registered' );
tcs_custom_expect( do_shortcode( '[codigo_para_listar_cosas_]' ), '<p>Listado personalizado</p>', 'named shortcode works' );
tcs_custom_expect( do_shortcode( '[taxocommerce_snippet id="101"]' ), '<p>Listado personalizado</p>', 'legacy shortcode still works' );

tcs_custom_save( 101, 'codigo_para_listar_cosas_', '<div>[lista_auxiliar] [otro_plugin]</div>' );
tcs_custom_expect( do_shortcode( '[codigo_para_listar_cosas_]' ), '<div><p>Auxiliar</p> <strong>Componente externo</strong></div>', 'nested registered shortcodes compose dynamic output' );

tcs_custom_save( 101, 'codigo_para_listar_cosas_', '[lista_auxiliar]' );
tcs_custom_save( 103, 'lista_auxiliar', '[codigo_para_listar_cosas_]' );
tcs_custom_expect( do_shortcode( '[codigo_para_listar_cosas_]' ), '', 'cycles stopped safely' );

tcs_custom_save( 101, 'codigo_para_listar_cosas_', '<p>No visible</p>', '0' );
tcs_custom_expect( do_shortcode( '[codigo_para_listar_cosas_]' ), '', 'disabled shortcode stops rendering' );

tcs_custom_save( 101, 'codigo_para_listar_cosas_', '<p>Visible</p>', '1' );
$GLOBALS['tcs_custom_posts'][101]->post_status = 'draft';
tcs_custom_expect( do_shortcode( '[codigo_para_listar_cosas_]' ), '', 'draft shortcode stops rendering' );

$GLOBALS['tcs_custom_allow_edit'] = false;
tcs_custom_save( 103, 'cambio_no_autorizado', '<p>Inseguro</p>' );
tcs_custom_expect( get_post_meta( 103, TCS_Snippets::ALIAS_META ), 'lista_auxiliar', 'permission guard' );

echo "TaxoCommerce custom shortcode regression: OK\n";
