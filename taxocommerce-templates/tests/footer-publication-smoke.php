<?php
/**
 * Independent footer publishing, drafts, recovery, permissions, audit and isolation.
 * Run: php tests/footer-publication-smoke.php
 *
 * @package TaxoCommerceTemplates
 */
function wp_date( $format ) { return 'Y' === $format ? '2026' : '2026-12-08'; }
require __DIR__ . '/header-publication-smoke.php';

$footer_default = TCT_Header_Editor::normalize( TCT_Header_Editor::defaults( 'footer' ), 'footer' );
expect_render( 'neutral' === $footer_default['palette'], 'footer defaults to neutral palette' );
expect_render( 3 === count( $footer_default['columns'] ), 'default footer includes three columns' );
expect_render( true === $footer_default['second_row'], 'default footer supports a second row' );
expect_render( count( $footer_default['blocks'] ) === 4, 'default footer supplies four editable blocks' );
expect_render( 'copyright' === $footer_default['blocks'][3]['type'], 'dynamic copyright block is available' );

$pair_a = array( 'desktop' => $footer_default, 'mobile' => $footer_default );
$pair_b = array(
    'desktop' => array(
        'palette' => 'green',
        'columns' => array( 50, 50 ),
        'blocks' => array( render_block_fixture( 'footer-title', 'text', array( 'text' => 'Pie B', 'column' => 1 ) ) ),
    ),
    'mobile' => array(
        'palette' => 'green',
        'columns' => array( 100 ),
        'blocks' => array( render_block_fixture( 'footer-title', 'text', array( 'text' => 'Pie B móvil' ) ) ),
    ),
);

$header_before = serialize( TCT_Header_Publication::state( 'ES' ) );
$header_drafts_before = isset( $GLOBALS['header_options'][ TCT_Header_Editor::OPTION ] )
    ? serialize( $GLOBALS['header_options'][ TCT_Header_Editor::OPTION ] ) : '';
expect_render( null === TCT_Header_Publication::active( 'ES', 'footer' ), 'header publication never activates the footer automatically' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $pair_a, '', 'footer' ), 'footer first publication succeeds' );
$first = TCT_Header_Publication::state( 'ES', 'footer' )['revision'];
expect_render( $header_before === serialize( TCT_Header_Publication::state( 'ES' ) ), 'footer publication does not mutate active header' );
expect_render( $header_drafts_before === serialize( $GLOBALS['header_options'][ TCT_Header_Editor::OPTION ] ), 'footer publication leaves header drafts intact' );
expect_render( '2026' !== '' && false !== strpos( TCT_Header_Renderer::render_pair( $pair_a, 'ES', 'footer', 'footer' ), '&copy; 2026' ), 'footer renders current-year copyright' );
$markup = TCT_Header_Renderer::render_pair( $pair_a, 'ES', 'footer', 'footer' );
expect_render( 1 === substr_count( $markup, '<footer' ) && 0 === substr_count( $markup, '<header' ) && false !== strpos( $markup, 'tct-site-footer' ), 'footer semantic landmark is independent' );

expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $pair_b, $first, 'footer' ), 'second footer publication succeeds' );
expect_render( is_wp_error( TCT_Header_Publication::change( 'ES', 'disable', null, $first, 'footer' ) ), 'outdated browser tab cannot replace footer' );
expect_render( 'Pie B móvil' === TCT_Header_Publication::active( 'ES', 'footer' )['mobile']['blocks'][0]['text'], 'mobile footer publishes independently' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'restore', null, TCT_Header_Publication::state( 'ES', 'footer' )['revision'], 'footer' ), 'footer restore succeeds' );
expect_render( 'copyright' === TCT_Header_Publication::active( 'ES', 'footer' )['desktop']['blocks'][3]['type'], 'footer restore retrieves previous layout' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'disable', null, TCT_Header_Publication::state( 'ES', 'footer' )['revision'], 'footer' ), 'footer disable succeeds' );
expect_render( null === TCT_Header_Publication::active( 'ES', 'footer' ), 'disabled footer falls back to theme' );
expect_render( $header_before === serialize( TCT_Header_Publication::state( 'ES' ) ), 'footer restore and disable never change header' );

$export = TCT_Header_Publication::audit( 'ES', $pair_b, 'footer' );
$definition = json_decode( $export['json'], true );
expect_render( 'footer' === $definition['component'] && 'ES' === $definition['market'], 'footer audit JSON identifies separate component' );
expect_render( false !== strpos( $export['html'], '<footer' ) && $export['html'] === $export['preview'], 'export matches footer live renderer and preview' );
expect_render( false === strpos( $export['html'], '<script>' ), 'footer audit remains script-free' );
expect_render( $header_before === serialize( TCT_Header_Publication::state( 'ES' ) ), 'footer audit is read-only for header' );

$_POST = array( 'action' => 'tct_footer_save', 'market' => 'FR', 'header_operation' => 'save', 'header_json' => json_encode( $pair_b ) );
expect_render( isset( header_response( array( 'TCT_Header_Editor', 'save' ) )['redirect'] ), 'saving footer draft redirects to its own tab' );
expect_render( isset( $GLOBALS['header_options'][ TCT_Header_Editor::FOOTER_OPTION ]['FR'] ), 'footer draft has its own option and market' );
expect_render( null === TCT_Header_Publication::active( 'FR', 'footer' ), 'footer draft alone does not publish' );
expect_render( $header_drafts_before === serialize( $GLOBALS['header_options'][ TCT_Header_Editor::OPTION ] ), 'saving footer does not mutate header drafts' );

$_POST['header_operation'] = 'publish';
$_POST['header_revision'] = '';
expect_render( isset( header_response( array( 'TCT_Header_Editor', 'save' ) )['redirect'] ), 'footer publication through shared POST handler works' );
expect_render( 'Pie B' === TCT_Header_Publication::active( 'FR', 'footer' )['desktop']['blocks'][0]['text'], 'footer publication retains desktop layout' );
expect_render( null === TCT_Header_Publication::active( 'ES', 'footer' ), 'FR footer does not activate ES footer' );
expect_render( $header_before === serialize( TCT_Header_Publication::state( 'ES' ) ), 'header unchanged by footer endpoint' );

$_POST = array( 'action' => 'tct_footer_audit', 'market' => 'FR', 'header_json' => json_encode( $pair_b ) );
expect_render( true === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) )['success'], 'footer AJAX audit returns validated HTML/JSON' );
$GLOBALS['header_nonce_valid'] = false;
expect_render( 'nonce' === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) ), 'footer audit checks its own nonce' );
$GLOBALS['header_nonce_valid'] = true;

echo "Footer publication: separate responsive drafts, publication, restore/disable, market, nonce and JSON/HTML audit PASS\n";
