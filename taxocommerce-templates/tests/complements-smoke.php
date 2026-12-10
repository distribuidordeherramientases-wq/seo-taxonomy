<?php
require __DIR__ . '/header-publication-smoke.php';
function is_admin() { return $GLOBALS['complement_admin'] ?? true; }
require dirname( __DIR__ ) . '/includes/class-tct-complements.php';
$part = 'complement_preferences';
$header_before = serialize( TCT_Header_Publication::active( 'ES' ) );
$layout = TCT_Header_Editor::config( 'ES', 'desktop', $part );
$pair = array( 'desktop' => $layout, 'mobile' => $layout );
expect_render( null === TCT_Header_Publication::active( 'ES', $part ), 'new complement is not published' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $pair, '', $part ), 'complement publication succeeds' );
expect_render( null === TCT_Header_Publication::active( 'US', $part ), 'complement publication is market-specific' );
expect_render( null === TCT_Header_Publication::active( 'ES', 'complement_categories' ), 'other complement is not published' );
expect_render( $header_before === serialize( TCT_Header_Publication::active( 'ES' ) ), 'header is unchanged' );
$ready = new ReflectionMethod( 'TCT_Complements', 'preferences_ready' );
if ( PHP_VERSION_ID < 80100 ) { $ready->setAccessible( true ); }
expect_render( false === $ready->invoke( null, 'ES' ), 'publication alone does not enable preference collection' );
$pair['desktop']['preferences_approved'] = true;
$pair['mobile']['preferences_approved'] = true;
$revision = TCT_Header_Publication::state( 'ES', $part )['revision'];
expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $pair, $revision, $part ), 'approval publication succeeds' );
expect_render( true === $ready->invoke( null, 'ES' ), 'both approved layouts enable the optional feature' );
$consent = new ReflectionMethod( 'TCT_Complements', 'consent' );
if ( PHP_VERSION_ID < 80100 ) { $consent->setAccessible( true ); }
expect_render( false === $consent->invoke( null ), 'no consent provider defaults to denial' );
$GLOBALS['complement_admin'] = false;
$html = TCT_Header_Renderer::render_pair( $pair, 'ES', 'div', $part );
expect_render( false !== strpos( $html, 'hidden data-tct-preference-wrapper' ), 'public preferences remain hidden until data is available' );
expect_render( false === strpos( $html, 'Elemento de ejemplo' ), 'sample preview is never public' );
$revision = TCT_Header_Publication::state( 'ES', $part )['revision'];
expect_render( true === TCT_Header_Publication::change( 'ES', 'disable', null, $revision, $part ), 'complement can be disabled independently' );
expect_render( false === $ready->invoke( null, 'ES' ), 'disabled complement cannot collect preferences' );
echo "Complement isolation, publication and consent defaults: PASS\n";
