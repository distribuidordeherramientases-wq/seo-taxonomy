<?php
/**
 * Independent public shell for an explicitly published visual body.
 * No legacy commercial template or provider-specific content is included.
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

$taxocommerce_templates_front_device = wp_is_mobile() ? 'mobile' : 'desktop';
$taxocommerce_templates_front = TCT_Body_Publication::front_context( $taxocommerce_templates_front_device );
if ( ! is_array( $taxocommerce_templates_front ) ) {
    // The publication may have changed concurrently after routing.
    // Use the native theme rather than silently returning to the commercial FRONT.
    get_header();
    while ( have_posts() ) {
        the_post();
        the_title( '<h1>', '</h1>' );
        the_content();
    }
    get_footer();
    return;
}

if ( TCT_Body_Publication::category_route( $taxocommerce_templates_front['route'] ) ) {
    wp_enqueue_style( 'tct-catalog-blocks', TCT_URL . 'assets/catalog-blocks.css', array(), TCT_VERSION );
}
if ( TCT_Body_Publication::product_route( $taxocommerce_templates_front['route'] ) ) {
    // WooCommerce templates and extension hooks use the queried global product.
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Standard WooCommerce product template context, not a plugin-defined global.
    $GLOBALS['product'] = wc_get_product( $taxocommerce_templates_front['id'] );
    wp_enqueue_script( 'wc-single-product' );
    // The stock alert handler redirects before output. Load it only when the
    // administrator selected a purchase block in this published variant.
    foreach ( $taxocommerce_templates_front['layout']['blocks'] as $taxocommerce_templates_front_block ) {
        if ( $taxocommerce_templates_front_block['enabled'] && 'body_purchase' === $taxocommerce_templates_front_block['type'] ) {
            require_once dirname( __DIR__ ) . '/templates/template-product-stock-alert.php';
            break;
        }
    }
    require_once dirname( __DIR__ ) . '/templates/template-supplier-price.php';
    // The full WooCommerce summary hook is intentionally not called: it would
    // reinsert hidden blocks. Generate native product schema independently.
    if ( function_exists( 'WC' ) && isset( WC()->structured_data ) && ! is_array( taxocommerce_templates_supplier_price( $GLOBALS['product'] ) ) ) {
        WC()->structured_data->generate_product_data( $GLOBALS['product'] );
    }
}
wp_enqueue_style( 'tct-header-public', TCT_URL . 'assets/header-public.css', array(), TCT_VERSION );
$taxocommerce_templates_front_market = $taxocommerce_templates_front['market'];
$taxocommerce_templates_front_header = TCT_Header_Frontend::render_current( $taxocommerce_templates_front_market );
$taxocommerce_templates_front_footer = TCT_Footer_Frontend::render_current( $taxocommerce_templates_front_market );
$taxocommerce_templates_front_url = trailingslashit( home_url( '/' ) );
$taxocommerce_templates_front_name = get_bloginfo( 'name' );
$taxocommerce_templates_front_schema = array(
    '@context' => 'https://schema.org',
    '@graph' => array(
        array( '@type' => 'Organization', '@id' => $taxocommerce_templates_front_url . '#organization', 'url' => $taxocommerce_templates_front_url, 'name' => $taxocommerce_templates_front_name ),
        array( '@type' => 'WebSite', '@id' => $taxocommerce_templates_front_url . '#website', 'url' => $taxocommerce_templates_front_url, 'name' => $taxocommerce_templates_front_name, 'inLanguage' => get_bloginfo( 'language' ), 'publisher' => array( '@id' => $taxocommerce_templates_front_url . '#organization' ) ),
    ),
);
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
    <script type="application/ld+json" id="tct-schema-front"><?php echo wp_json_encode( $taxocommerce_templates_front_schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script>
</head>
<body <?php body_class( 'tct-published-front' ); ?>>
<?php wp_body_open(); ?>
<?php if ( '' !== $taxocommerce_templates_front_header ) : ?>
    <?php echo $taxocommerce_templates_front_header; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes its dynamic output. ?>
<?php else : ?>
    <header class="tct-front-native-header"><a href="<?php echo esc_url( $taxocommerce_templates_front_url ); ?>" rel="home"><?php echo esc_html( $taxocommerce_templates_front_name ); ?></a></header>
<?php endif; ?>
<?php
// The body is authoritative even when its optional image, excerpt or collections are empty.
echo TCT_Body_Publication::render( $taxocommerce_templates_front['layout'], $taxocommerce_templates_front_device, $taxocommerce_templates_front['id'], $taxocommerce_templates_front_market, $taxocommerce_templates_front['route'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes dynamic values and uses native WordPress content APIs.
?>
<?php if ( '' !== $taxocommerce_templates_front_footer ) : ?>
    <?php echo $taxocommerce_templates_front_footer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes its dynamic output. ?>
<?php else : ?>
    <footer class="tct-front-native-footer"><?php echo esc_html( $taxocommerce_templates_front_name ); ?> <?php the_privacy_policy_link(); ?></footer>
<?php endif; ?>
<?php wp_footer(); ?>
</body>
</html>

