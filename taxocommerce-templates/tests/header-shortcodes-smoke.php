<?php
/**
 * Standalone native-shortcode bridge regression.
 *
 * Run: php tests/header-shortcodes-smoke.php
 *
 * @package TaxoCommerceTemplates
 */
define( 'ABSPATH', __DIR__ );

$registered_shortcodes = array( 'taxocommerce_dependiente_moderno', 'example_feature' );
$calls = array();

function shortcode_exists( $name ) {
    return in_array( $name, $GLOBALS['registered_shortcodes'], true );
}

function do_shortcode( $code ) {
    $GLOBALS['calls'][] = $code;
    return '<form class="external-plugin-search"><input type="search"></form>';
}

require_once dirname( __DIR__ ) . '/includes/class-tct-header-shortcodes.php';

function tct_shortcode_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}

tct_shortcode_assert(
    'taxocommerce_dependiente_moderno' === TCT_Header_Shortcodes::registered_tag( '[taxocommerce_dependiente_moderno]' ),
    'canonical Dependiente shortcode is recognized'
);
tct_shortcode_assert(
    'example_feature' === TCT_Header_Shortcodes::registered_tag( '[example_feature mode="compact" id="3"]' ),
    'simple shortcode attributes are accepted'
);
$expected = '<form class="external-plugin-search"><input type="search"></form>';
tct_shortcode_assert(
    $expected === TCT_Header_Shortcodes::render( '[taxocommerce_dependiente_moderno]' ),
    'native plugin HTML is returned without destructive escaping'
);
tct_shortcode_assert(
    TCT_Header_Shortcodes::render( '[example_feature mode="compact"]' ) === $expected,
    'registered independent plugin can render'
);
$called = count( $GLOBALS['calls'] );
foreach ( array(
    '[uninstalled_plugin]', '[example_feature][/example_feature]', '[example_feature][example_feature]',
    'before [example_feature]', '<b>[example_feature]</b>', '<?php example(); ?>',
    '[example_feature [nested]]', '[example_feature] extra', '[example_feature] [uninstalled_plugin]',
) as $invalid ) {
    tct_shortcode_assert( '' === TCT_Header_Shortcodes::render( $invalid ), 'disallowed shortcode input: ' . $invalid );
}
tct_shortcode_assert( $called === count( $GLOBALS['calls'] ), 'disallowed codes never invoke callbacks' );
echo "Registered header shortcodes: OK\n";
