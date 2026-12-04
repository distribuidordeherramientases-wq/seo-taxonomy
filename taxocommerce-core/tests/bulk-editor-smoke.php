<?php
/** Isolated regression of bulk operations, without an installed WordPress or database. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'EMPTY_TRASH_DAYS', 0 );
class WP_Error {
    private $message;
    public function __construct( $code, $message ) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function __( $s, $domain = '' ) { return $s; }
function translate( $s, $domain = '' ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function sanitize_text_field( $v ) { return trim( strip_tags( $v ) ); }
function wp_kses_post( $v ) { return strip_tags( $v, '<p><strong>' ); }
function wp_slash( $v ) { return $v; }
function current_user_can( $cap, $id = 0 ) { return empty( $GLOBALS['denied'][ $cap ] ) && empty( $GLOBALS['denied'][ $cap . ':' . $id ] ); }
function get_taxonomy( $tax ) {
    return in_array( $tax, array( 'category', 'post_tag', 'product_cat', 'product_tag' ), true ) ? (object) array( 'cap' => (object) array( 'edit_terms' => 'edit_' . $tax, 'assign_terms' => 'assign_' . $tax ), 'labels' => (object) array( 'name' => $tax ) ) : false;
}
function get_post_type_object( $type ) { return (object) array( 'cap' => (object) array( 'publish_posts' => 'publish_' . $type ) ); }
function get_post( $id ) { return $GLOBALS['posts'][ $id ] ?? null; }
function get_post_type( $id ) { return get_post( $id )->post_type ?? ''; }
function get_post_status( $id ) { return get_post( $id )->post_status ?? false; }
function wp_update_post( $args, $error = false ) {
    $id = $args['ID'];
    $GLOBALS['writes'][] = $args;
    foreach ( $args as $k => $v ) $GLOBALS['posts'][ $id ]->$k = $v;
    return $id;
}
function wp_trash_post( $id ) { throw new RuntimeException( 'Trash API must not be called when disabled' ); }
function get_term( $id, $tax ) { return $GLOBALS['terms'][ $tax ][ $id ] ?? false; }
function term_is_ancestor_of( $id, $parent, $tax ) {
    while ( $parent ) {
        if ( $parent === $id ) return true;
        $parent = get_term( $parent, $tax )->parent ?? 0;
    }
    return false;
}
function wp_update_term( $id, $tax, $args ) {
    $GLOBALS['writes'][] = $args;
    foreach ( $args as $k => $v ) $GLOBALS['terms'][ $tax ][ $id ]->$k = $v;
    return array( 'term_id' => $id );
}
function get_post_meta( $id, $key, $single = true ) { return $GLOBALS['postmeta'][ $id ][ $key ] ?? ''; }
function update_post_meta( $id, $key, $value ) { $GLOBALS['postmeta'][ $id ][ $key ] = $value; return true; }
function delete_post_meta( $id, $key ) { unset( $GLOBALS['postmeta'][ $id ][ $key ] ); return true; }
function get_term_meta( $id, $key, $single = true ) { return $GLOBALS['termmeta'][ $id ][ $key ] ?? ''; }
function update_term_meta( $id, $key, $value ) { $GLOBALS['termmeta'][ $id ][ $key ] = $value; return true; }
function delete_term_meta( $id, $key ) { unset( $GLOBALS['termmeta'][ $id ][ $key ] ); return true; }
function wp_get_object_terms( $id, $tax, $args ) { return $GLOBALS['assign'][ $id ][ $tax ] ?? array(); }
function wp_set_object_terms( $id, $terms, $tax, $append ) {
    if ( ! $append ) throw new RuntimeException( 'Bulk addition must append' );
    $GLOBALS['assign'][ $id ][ $tax ] = array_values( array_unique( array_merge( wp_get_object_terms( $id, $tax, array() ), $terms ) ) );
    return $GLOBALS['assign'][ $id ][ $tax ];
}
function wp_remove_object_terms( $id, $term, $tax ) {
    $GLOBALS['assign'][ $id ][ $tax ] = array_values( array_diff( wp_get_object_terms( $id, $tax, array() ), array( $term ) ) );
    return true;
}
class TCC_Bulk_Product {
    public $kind = 'simple';
    public $managed = false;
    public $regular = '100';
    public $sale = '80';
    public $stock = 'instock';
    public $description = 'Product description';
    public $excerpt = 'Short description';
    public $status = 'draft';
    public $sku = 'KEEP-SKU';
    public $url = 'https://example.test/affiliate';
    public $categories = array( 11 );
    public $tags = array( 21 );
    public $saves = 0;
    public function is_type( $type ) { return $this->kind === $type; }
    public function managing_stock() { return $this->managed; }
    public function get_regular_price( $context ) { return $this->regular; }
    public function get_sale_price( $context ) { return $this->sale; }
    public function set_regular_price( $v ) { $this->regular = $v; }
    public function set_sale_price( $v ) { $this->sale = $v; }
    public function set_stock_status( $v ) { $this->stock = $v; }
    public function set_status( $v ) { $this->status = $v; }
    public function set_description( $v ) { $this->description = $v; }
    public function set_short_description( $v ) { $this->excerpt = $v; }
    public function set_category_ids( $v ) { $this->categories = $v; }
    public function set_tag_ids( $v ) { $this->tags = $v; }
    public function save() { ++$this->saves; $GLOBALS['assign'][3]['product_cat'] = $this->categories; $GLOBALS['assign'][3]['product_tag'] = $this->tags; return 3; }
}
function wc_get_product( $id ) { return 3 === $id ? $GLOBALS['product'] : false; }
function wc_format_decimal( $v ) { return (string) $v; }
require dirname( __DIR__ ) . '/includes/class-taxocommerce-core-country.php';
require dirname( __DIR__ ) . '/includes/class-taxocommerce-core-bulk-editor.php';

function check_bulk( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL bulk: ' . $label . PHP_EOL ); exit( 1 ); }
}
function bulk( $type, $id, $field, $value ) { return TaxoCommerce_Core_Bulk_Editor::apply( $type, $id, $field, $value ); }
foreach ( array( 1 => 'page', 2 => 'post', 3 => 'product', 4 => 'page' ) as $id => $type ) {
    $GLOBALS['posts'][ $id ] = (object) array( 'ID' => $id, 'post_type' => $type, 'post_status' => 4 === $id ? 'trash' : 'draft', 'post_title' => 'Original', 'post_name' => 'keep-' . $id, 'post_content' => '<p>Original body</p>', 'post_excerpt' => 'Original excerpt' );
}
foreach ( array( 'product_cat' => array( 11 => 0, 12 => 11, 13 => 0 ), 'product_tag' => array( 21 => 0, 22 => 0 ), 'category' => array( 31 => 0, 32 => 31, 33 => 0 ), 'post_tag' => array( 41 => 0, 42 => 0 ) ) as $tax => $fixture_terms ) {
    foreach ( $fixture_terms as $id => $parent ) $GLOBALS['terms'][ $tax ][ $id ] = (object) array( 'term_id' => $id, 'taxonomy' => $tax, 'name' => 'Keep ' . $id, 'slug' => 'term-' . $id, 'parent' => $parent, 'description' => 'Original' );
}
$GLOBALS['product'] = new TCC_Bulk_Product();
$GLOBALS['assign'] = array( 2 => array( 'category' => array( 31 ), 'post_tag' => array( 41 ) ), 3 => array( 'product_cat' => array( 11 ), 'product_tag' => array( 21 ) ) );
$GLOBALS['writes'] = array();

check_bulk( true === bulk( 'pages', 1, 'status', 'publish' ), 'Publish selected page' );
check_bulk( array( 'ID' => 1, 'post_status' => 'publish' ) === end( $GLOBALS['writes'] ), 'Only selected status sent to WP' );
check_bulk( 'keep-1' === get_post( 1 )->post_name && '<p>Original body</p>' === get_post( 1 )->post_content && 'draft' === get_post_status( 2 ), 'Other fields and objects preserved' );
check_bulk( is_wp_error( bulk( 'pages', 2, 'status', 'publish' ) ) && is_wp_error( bulk( 'pages', 4, 'status', 'publish' ) ), 'Wrong type and trashed input rejected' );
$GLOBALS['denied']['publish_page'] = true;
check_bulk( is_wp_error( bulk( 'pages', 1, 'status', 'private' ) ), 'Publish capability required' );
unset( $GLOBALS['denied'] );
check_bulk( is_wp_error( bulk( 'pages', 1, 'status', 'trash' ) ), 'Disabled trash cannot cause deletion' );
check_bulk( is_wp_error( bulk( 'pages', 1, 'slug', 'bad' ) ), 'Unknown field blocked' );
$GLOBALS['denied']['edit_post:1'] = true;
check_bulk( is_wp_error( bulk( 'pages', 1, 'description', 'Wrong' ) ), 'Object capability required' );
unset( $GLOBALS['denied'] );
check_bulk( true === bulk( 'pages', 1, 'excerpt', '<strong>New</strong>' ) && '<strong>New</strong>' === get_post( 1 )->post_excerpt, 'Only excerpt updated' );
check_bulk( true === bulk( 'posts', 2, 'category_add', '33' ) && array( 31, 33 ) === $GLOBALS['assign'][2]['category'], 'Add post category preserves original' );
check_bulk( true === bulk( 'posts', 2, 'category_remove', '31' ) && array( 33 ) === $GLOBALS['assign'][2]['category'], 'Remove one selected category' );
check_bulk( is_wp_error( bulk( 'posts', 2, 'category_remove', '33' ) ), 'Cannot silently remove final category' );
check_bulk( true === bulk( 'posts', 2, 'tag_add', '42' ) && array( 41, 42 ) === $GLOBALS['assign'][2]['post_tag'], 'Native post tags additive' );
$GLOBALS['denied']['assign_post_tag'] = true;
check_bulk( is_wp_error( bulk( 'posts', 2, 'tag_remove', '41' ) ), 'Taxonomy assignment capability required' );
unset( $GLOBALS['denied'] );
check_bulk( true === bulk( 'products', 3, 'category_add', '13' ) && array( 11, 13 ) === $GLOBALS['product']->categories, 'Woo category CRUD preserves terms' );
check_bulk( true === bulk( 'products', 3, 'tag_add', '22' ) && array( 21, 22 ) === $GLOBALS['product']->tags, 'Woo tag CRUD preserves terms' );
check_bulk( true === bulk( 'products', 3, 'stock', 'outofstock' ) && 'outofstock' === $GLOBALS['product']->stock, 'Simple stock status' );
$GLOBALS['product']->managed = true;
check_bulk( is_wp_error( bulk( 'products', 3, 'stock', 'instock' ) ), 'Quantity-managed stock cannot be contradicted' );
$GLOBALS['product']->managed = false;
check_bulk( is_wp_error( bulk( 'products', 3, 'regular_price', '50' ) ) && '100' === $GLOBALS['product']->regular, 'Reject regular price below sale price' );
check_bulk( true === bulk( 'products', 3, 'regular_price', '120,50' ) && '120.50' === $GLOBALS['product']->regular && '80' === $GLOBALS['product']->sale, 'Price changes only selected field' );
check_bulk( is_wp_error( bulk( 'products', 3, 'sale_price', '-1' ) ), 'Negative price rejected' );
$GLOBALS['product']->kind = 'external';
check_bulk( is_wp_error( bulk( 'products', 3, 'stock', 'instock' ) ) && 'KEEP-SKU' === $GLOBALS['product']->sku && 'https://example.test/affiliate' === $GLOBALS['product']->url, 'Affiliate stock and identity protected' );

check_bulk( true === bulk( 'categories', 11, 'description', '<p>New</p>' ) && 'term-11' === get_term( 11, 'product_cat' )->slug, 'Product category description only' );
check_bulk( is_wp_error( bulk( 'categories', 11, 'parent', '12' ) ) && 0 === get_term( 11, 'product_cat' )->parent, 'Cycle prevented' );
check_bulk( true === bulk( 'wp_categories', 31, 'parent', '33' ) && 33 === get_term( 31, 'category' )->parent, 'Native category parent' );
check_bulk( is_wp_error( bulk( 'wp_categories', 11, 'description', 'wrong taxonomy' ) ), 'Cross-taxonomy ID rejected' );
check_bulk( true === bulk( 'wp_categories', 31, 'country', 'ES' ) && 'ES' === get_term_meta( 31, TaxoCommerce_Core_Country::META ), 'Native category country via canonical API' );
check_bulk( true === bulk( 'wp_categories', 31, 'country', '' ) && '' === get_term_meta( 31, TaxoCommerce_Core_Country::META ), 'Explicit clear country' );
check_bulk( true === bulk( 'pages', 1, 'country', 'FR' ) && 'FR' === get_post_meta( 1, TaxoCommerce_Core_Country::META ), 'Page country canonical meta' );
check_bulk( is_wp_error( bulk( 'categories', 11, 'status', 'publish' ) ) && is_wp_error( bulk( 'pages', 1, 'category_add', '31' ) ), 'Unsupported operations blocked' );
echo "PASS: Core bulk editor: five entity types, partial native writes, permissions, taxonomy safety, stock, price, country and no permanent deletion\n";
