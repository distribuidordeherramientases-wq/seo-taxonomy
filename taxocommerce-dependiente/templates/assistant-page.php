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
?>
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

    <footer class="tcd-public-shell__footer" role="contentinfo">
        <span><?php echo esc_html( sprintf(
            /* translators: 1: copyright year, 2: name of the WordPress site. */
            __( '© %1$s %2$s', 'taxocommerce-dependiente' ),
            wp_date( 'Y' ),
            $taxocommerce_dependiente_site_name
        ) ); ?></span>
        <a href="<?php echo esc_url( $taxocommerce_dependiente_home_url ); ?>"><?php esc_html_e( 'Volver al inicio', 'taxocommerce-dependiente' ); ?></a>
    </footer>
</div>
<?php wp_footer(); ?>
</body>
</html>
