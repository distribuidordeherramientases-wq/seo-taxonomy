<?php
/**
 * Amazon basic affiliate links must use current Connections settings, without Creators API.
 *
 * Run: php taxocommerce-templates/tests/amazon-basic-links-smoke.php
 *
 * @package TaxoCommerceTemplates
 */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
$options = array(
    'taxocommerce_connections_amazon' => array( 'partner_tag' => 'current-21' ),
    'seo_amazon_creators_recipe_settings' => array( 'partner_tag' => 'stale-21' ),
);
$legacy_tag = 'stale-21';
class WP_Term {
    public $taxonomy = 'product_cat';
    public $term_id = 17;
    public $name = 'Gatos y elevadores de vehículos';
}
function get_ancestors( $id, $taxonomy ) { return array(); }
function get_terms( $args ) { return array(); }
function is_wp_error( $value ) { return false; }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, $args ); }
function absint( $value ) { return abs( (int) $value ); }
function remove_accents( $value ) { return $value; }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( (string) $value ) ), '-' ); }
function apply_filters( $name, $value ) { return $value; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain ) { return $value; }
function get_option( $key, $default = false ) {
    global $options;
    return $options[ $key ] ?? $default;
}
function seo_supplier_recipe_amazon_settings() {
    global $legacy_tag;
    return array( 'partner_tag' => $legacy_tag );
}
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( (string) $value ); }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function amz_expect( $value, $message ) {
    if ( ! $value ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
require_once dirname( __DIR__ ) . '/templates/template-amazon-category.php';
amz_expect( 'current-21' === dht_amazon_partner_tag(), 'Current Connections Partner Tag outranks legacy helper.' );
amz_expect( false !== strpos( dht_amazon_search_url( 'gatos hidráulicos' ), 'tag=current-21' ), 'Basic link uses current tag and requires no API credentials.' );
// Creators API is intentionally absent. The category template must still render
// trackable affiliate searches instead of disappearing.
ob_start();
dht_render_amazon_category_block( new WP_Term(), array( 'limit' => 8, 'title' => 'Más productos en Amazon' ) );
$rendered = ob_get_clean();
amz_expect( false !== strpos( $rendered, 'dht-amazon-intent-grid' ), 'Amazon basic category cards render without Creators API.' );
amz_expect( false !== strpos( $rendered, 'tag=current-21' ), 'Affiliate cards contain the configured Partner Tag.' );
amz_expect( false !== strpos( $rendered, 'Gatos y elevadores' ), 'Affiliate searches derive from the current WooCommerce category.' );
unset( $options['taxocommerce_connections_amazon'] );
amz_expect( 'stale-21' === dht_amazon_partner_tag(), 'Legacy settings remain supported on older shops.' );
$options['taxocommerce_connections_amazon'] = array( 'partner_tag' => 'new-21' );
$legacy_tag = '';
amz_expect( 'new-21' === dht_amazon_partner_tag(), 'An empty legacy recipe never hides a configured current Partner Tag.' );
$options['taxocommerce_connections_amazon'] = array( 'partner_tag' => '' );
unset( $options['seo_amazon_creators_recipe_settings'] );
amz_expect( '' === dht_amazon_search_url( 'gatos' ), 'Never generate untagged Amazon links.' );
echo 'Amazon current and legacy Partner Tag selection OK.' . PHP_EOL;
