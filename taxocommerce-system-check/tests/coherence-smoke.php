<?php
/**
 * Offline regression for configurable public HTML market/menu/language checks.
 * No network, WordPress installation or commercial data needed.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ );
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
class WP_Http {
    public static function make_absolute_url( $href, $url ) {
        if ( 0 === strpos( $href, 'https://' ) || 0 === strpos( $href, 'http://' ) ) {
            return $href;
        }
        if ( 0 === strpos( $href, '//' ) ) {
            return 'https:' . $href;
        }
        return 'https://example.test' . ( '/' === $href[0] ? $href : '/' . $href );
    }
}
function tcs_coherence_assert( $ok, $name ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $name . PHP_EOL );
        exit( 1 );
    }
}
require dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-coherence.php';
$profile = array(
    'market' => 'Market A', 'pages' => "/a/\n/a/product/",
    'language' => 'es', 'menu' => 'nav.main', 'required' => '/a/catalog/',
    'forbidden' => '/b/', 'menu_text' => 'Herramientas',
    'marker' => 'body.market-a', 'switch' => 'nav.switcher', 'targets' => '/b/',
);
$other = array_merge( $profile, array( 'market' => 'Market B', 'pages' => '/b/', 'language' => 'fr', 'marker' => 'body.market-b' ) );
$valid = TaxoCommerce_System_Check_Coherence::validate( array( $profile, $other ) );
tcs_coherence_assert( is_array( $valid ) && 2 === count( $valid ), 'valid independent expectations' );
tcs_coherence_assert( null === TaxoCommerce_System_Check_Coherence::validate( array( $profile, $profile ) ), 'duplicate sample rejected' );
foreach ( array( '//other.test/a', 'https://other.test/', '/a/../b', '/a/%2e%2e/b', '/a%2fb', '/a?key=1', '/a#token', '/wp-admin/' ) as $bad ) {
    tcs_coherence_assert( '' === TaxoCommerce_System_Check_Coherence::path( $bad ), 'unsafe path rejected: ' . $bad );
}
tcs_coherence_assert( '/' === TaxoCommerce_System_Check_Coherence::path( '/' ), 'homepage accepted' );
tcs_coherence_assert( null === TaxoCommerce_System_Check_Coherence::validate( array( array_merge( $profile, array( 'menu' => '//nav[@id]' ) ) ) ), 'XPath injection rejected' );
tcs_coherence_assert( TaxoCommerce_System_Check_Coherence::matches( array( '/a/catalog/drills/' ), '/a/catalog/' ), 'descendant match' );
tcs_coherence_assert( ! TaxoCommerce_System_Check_Coherence::matches( array( '/a/catalogue/' ), '/a/catalog/' ), 'prefix boundary' );
tcs_coherence_assert( ! TaxoCommerce_System_Check_Coherence::matches( array( '/a/' ), '/' ), 'root exact only' );
tcs_coherence_assert( TaxoCommerce_System_Check_Coherence::language_matches( 'es', 'es-ES' ), 'base language accepted' );
tcs_coherence_assert( ! TaxoCommerce_System_Check_Coherence::language_matches( 'fr-FR', 'fr-CA' ), 'locale distinction' );
$html = '<!doctype html><html lang="es-ES"><head><meta charset="UTF-8"></head><body class="market-a"><nav class="main"><a href="/a/catalog/drills/">Herramientas</a><nav class="switcher"><a href="/b/">B</a></nav><a href="https://other.test/b/">External</a></nav></body></html>';
$result = TaxoCommerce_System_Check_Coherence::inspect( $html, 'https://example.test/a/', $valid[0] );
foreach ( array( 'language', 'menu', 'market', 'switch' ) as $key ) {
    tcs_coherence_assert( 'ok' === ( $result[ $key ]['state'] ?? '' ), 'correct HTML: ' . $key );
}
tcs_coherence_assert( array( '/a/catalog/drills/' ) === $result['menu']['evidence']['links'], 'market switcher and external links not mixed into menu' );
$wrong = str_replace( array( 'es-ES', 'market-a', '/a/catalog/drills/', 'Herramientas', 'href="/b/"' ), array( 'fr-FR', 'market-b', '/b/catalog/', 'Outils', 'href="/wrong/"' ), $html );
$bad = TaxoCommerce_System_Check_Coherence::inspect( $wrong, 'https://example.test/a/', $valid[0] );
foreach ( array( 'language', 'menu', 'market', 'switch' ) as $key ) {
    tcs_coherence_assert( 'error' === $bad[ $key ]['state'], 'confirmed mismatch: ' . $key );
}
tcs_coherence_assert( $result['signature'] !== $bad['signature'], 'repeated sample can detect changed navigation' );
$missing = array_merge( $valid[0], array( 'language' => '', 'menu' => '', 'marker' => '', 'switch' => '' ) );
$unknown = TaxoCommerce_System_Check_Coherence::inspect( $html, 'https://example.test/a/', $missing );
foreach ( array( 'language', 'menu', 'market', 'switch' ) as $key ) {
    tcs_coherence_assert( 'unavailable' === $unknown[ $key ]['state'], 'no false success without rule: ' . $key );
}
$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-coherence.php' );
$entry = file_get_contents( dirname( __DIR__ ) . '/taxocommerce-system-check.php' );
tcs_coherence_assert( false !== strpos( $source, 'wp_safe_remote_get(' ) && false !== strpos( $source, "'redirection' => 0" ) && false !== strpos( $source, "'limit_response_size' => self::MAX_BYTES" ), 'bounded safe HTTP requests' );
tcs_coherence_assert( false !== strpos( $source, "check_ajax_referer( 'taxocommerce_system_check_coherence', 'nonce' )" ) && false !== strpos( $source, "check_admin_referer( 'taxocommerce_system_check_coherence_json' )" ), 'mutations and exports authenticated' );
tcs_coherence_assert( false !== strpos( $entry, "TaxoCommerce_System_Check_Coherence::render()" ) && false !== strpos( $entry, "TaxoCommerce_System_Check_Coherence::enqueue()" ), 'new tab wired to isolated module' );
echo "PASS: coherence rules, scoped navigation, language, unknown states, changed signatures, request and security contracts.\n";
