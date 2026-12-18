<?php
/**
 * Visual category blocks share the existing catalog query.
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Templates_Catalog_Blocks {
    private $state;
    private $term;
    private $device;

    public function __construct( $id, $device, $layout ) {
        $this->term = get_term( $id, 'product_cat' );
        $this->device = $device;
        if ( ! $this->term || is_wp_error( $this->term ) || ! function_exists( 'wc_get_product' ) ) { return; }
        require_once TCT_DIR . 'templates/template-helpers.php';
        $limit = 24;
        foreach ( $layout['blocks'] as $block ) {
            if ( $block['enabled'] && 'body_products' === $block['type'] ) {
                $limit = $block['collection_limit'];
                break;
            }
        }
        $this->state = dht_template_category_catalog_state( $id, $limit );
    }

    /** Null delegates unrelated blocks to the shared body renderer. */
    public function render( $block ) {
        if ( ! $this->term || is_wp_error( $this->term ) ) { return ''; }
        switch ( $block['type'] ) {
            case 'body_title':
                return '<h1>' . esc_html( $this->term->name ) . '</h1>';
            case 'body_image':
                return wp_get_attachment_image( absint( get_term_meta( $this->term->term_id, 'thumbnail_id', true ) ), 'large' );
            case 'body_excerpt':
            case 'body_content':
                return wp_kses_post( term_description( $this->term->term_id ) );
            case 'body_product_filter':
                if ( ! is_array( $this->state ) ) { return ''; }
                ob_start();
                dht_template_render_category_filter_form( $this->state, $this->device );
                return ob_get_clean();
            case 'body_products':
                if ( ! is_array( $this->state ) ) { return ''; }
                ob_start();
                dht_template_render_category_toolbar( $this->state, $this->term->name );
                dht_template_render_category_active_filters( $this->state );
                if ( ! empty( $this->state['products'] ) ) {
                    echo '<div class="tct-catalog-grid" style="--tct-catalog-columns:' . esc_attr( (string) $block['collection_columns'] ) . '">';
                    foreach ( $this->state['products'] as $product ) {
                        echo '<article><a href="' . esc_url( $product->get_permalink() ) . '">' . wp_kses_post( $product->get_image( 'woocommerce_thumbnail' ) ) . '<strong>' . esc_html( $product->get_name() ) . '</strong></a><div>' . wp_kses_post( $product->get_price_html() ) . '</div>';
                        echo wp_kses_post( do_shortcode( '[add_to_cart id="' . absint( $product->get_id() ) . '" show_price="false"]' ) );
                        echo '</article>';
                    }
                    echo '</div>';
                    dht_template_render_category_pagination( $this->state );
                } else {
                    echo '<p>' . esc_html__( 'No hay productos con estos filtros.', 'taxocommerce-templates' ) . '</p>';
                }
                return ob_get_clean();
            case 'body_subcategories':
                $terms = get_terms( array( 'taxonomy' => 'product_cat', 'parent' => $this->term->term_id, 'hide_empty' => true, 'number' => $block['collection_limit'] ) );
                if ( is_wp_error( $terms ) ) { return ''; }
                $html = '<ul>';
                foreach ( $terms as $term ) {
                    $url = get_term_link( $term );
                    if ( ! is_wp_error( $url ) ) { $html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $term->name ) . '</a></li>'; }
                }
                return $html . '</ul>';
        }
        return null;
    }
}

