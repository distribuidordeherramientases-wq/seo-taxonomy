<?php
/**
 * Standalone front-end page for a dedicated Dependiente shortcode page.
 *
 * Uses the regular WordPress head/body/footer hooks while avoiding an
 * unrelated theme's hero, sidebar, menu and footer wrappers.
 *
 * @package TaxoCommerceDependiente
 */

defined( 'ABSPATH' ) || exit;

$taxocommerce_dependiente_site_name = (string) get_bloginfo( 'name' );
$taxocommerce_dependiente_home_url  = home_url( '/' );
$taxocommerce_dependiente_shop_url  = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
/*
 * Templates owns the storefront header. Reuse it when that independently
 * installed plugin has enabled public rendering; otherwise retain the
 * standalone WordPress/WooCommerce header below.
 */
$taxocommerce_dependiente_shared_header = false;
if (
    defined( 'TCT_DIR' )
    && class_exists( 'TaxoCommerce_Templates', false )
    && method_exists( 'TaxoCommerce_Templates', 'policies_enabled' )
    && TaxoCommerce_Templates::policies_enabled()
) {
    $taxocommerce_dependiente_helpers = TCT_DIR . 'templates/template-helpers.php';
    $taxocommerce_dependiente_header  = TCT_DIR . 'templates/header.php';
    if ( is_readable( $taxocommerce_dependiente_helpers ) && is_readable( $taxocommerce_dependiente_header ) ) {
        require_once $taxocommerce_dependiente_helpers;
        $taxocommerce_dependiente_shared_header = function_exists( 'dht_template_render_header' );
    }
}
?>
<?php if ( $taxocommerce_dependiente_shared_header ) : ?>
    <?php
    // Suppress Templates' campaign/value bars and breadcrumbs for this focused
    // assistant page, while retaining the genuine shared header and menu.
    $taxocommerce_dependiente_previous_compact = $GLOBALS['dht_compact_dependiente_header'] ?? null;
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Existing optional Templates public integration flag.
    $GLOBALS['dht_compact_dependiente_header'] = true;
    dht_template_render_header();
    if ( null === $taxocommerce_dependiente_previous_compact ) {
        unset( $GLOBALS['dht_compact_dependiente_header'] );
    } else {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Restore existing Templates public integration flag.
        $GLOBALS['dht_compact_dependiente_header'] = $taxocommerce_dependiente_previous_compact;
    }
    ?>
<?php else : ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php wp_head(); ?>
</head>
<body <?php body_class( 'tcd-assistant-standalone' ); ?>>
<?php wp_body_open(); ?>
<a class="tcd-public-shell__skip" href="#tcd-main"><?php esc_html_e( 'Saltar al contenido', 'taxocommerce-dependiente' ); ?></a>
<div class="tcd-public-shell">
    <header class="tcd-public-shell__header" role="banner">
        <div class="tcd-public-shell__header-inner">
            <div class="tcd-public-shell__brand">
                <a class="tcd-public-shell__site" href="<?php echo esc_url( $taxocommerce_dependiente_home_url ); ?>" rel="home"><?php echo esc_html( $taxocommerce_dependiente_site_name ); ?></a>
                <span class="tcd-public-shell__product"><?php esc_html_e( 'Dependiente', 'taxocommerce-dependiente' ); ?></span>
            </div>
            <nav class="tcd-public-shell__nav" aria-label="<?php esc_attr_e( 'Navegación principal', 'taxocommerce-dependiente' ); ?>">
                <a href="<?php echo esc_url( $taxocommerce_dependiente_home_url ); ?>"><?php esc_html_e( 'Inicio', 'taxocommerce-dependiente' ); ?></a>
                <?php if ( $taxocommerce_dependiente_shop_url && ! is_wp_error( $taxocommerce_dependiente_shop_url ) ) : ?>
                    <a href="<?php echo esc_url( $taxocommerce_dependiente_shop_url ); ?>"><?php esc_html_e( 'Ver tienda', 'taxocommerce-dependiente' ); ?></a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
<?php endif; ?>

<?php if ( $taxocommerce_dependiente_shared_header ) : ?>
<div class="tcd-public-shell">
<?php endif; ?>
    <main id="tcd-main" class="tcd-public-shell__main">
        <?php while ( have_posts() ) : the_post(); ?>
            <header class="tcd-public-shell__heading">
                <h1><?php the_title(); ?></h1>
            </header>
            <div class="tcd-public-shell__content">
                <?php the_content(); ?>
            </div>
        <?php endwhile; ?>
    </main>

<?php if ( ! $taxocommerce_dependiente_shared_header ) : ?>
    <footer class="tcd-public-shell__footer" role="contentinfo">
        <span><?php echo esc_html( sprintf(
            /* translators: 1: copyright year, 2: name of the WordPress site. */
            __( '© %1$s %2$s', 'taxocommerce-dependiente' ),
            wp_date( 'Y' ),
            $taxocommerce_dependiente_site_name
        ) ); ?></span>
        <a href="<?php echo esc_url( $taxocommerce_dependiente_home_url ); ?>"><?php esc_html_e( 'Volver al inicio', 'taxocommerce-dependiente' ); ?></a>
    </footer>
<?php endif; ?>
</div>
<?php if ( $taxocommerce_dependiente_shared_header && function_exists( 'dht_template_render_footer' ) ) : ?>
    <?php
    // The shared footer closes body/html and invokes wp_footer() itself.
    dht_template_render_footer();
    ?>
<?php else : ?>
    <?php wp_footer(); ?>
</body>
</html>
<?php endif; ?>
