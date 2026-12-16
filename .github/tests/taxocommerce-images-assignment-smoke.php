<?php
/**
 * Dependency-free smoke test of category-scoped Media suggestions.
 *
 * Run: php .github/tests/taxocommerce-images-assignment-smoke.php
 */

declare( strict_types = 1 );

define( 'ABSPATH', __DIR__ . '/' );

class WP_Term {
	public $term_id;
	public $name;
	public function __construct( int $id, string $name ) {
		$this->term_id = $id;
		$this->name = $name;
	}
}

class TCI_Test_WPDB {
	public $prefix = 'wp_';
	public function prepare( $query, ...$args ) {
		return array( $query, $args );
	}
	public function get_var( $query ) {
		return in_array( '--legacy', $_SERVER['argv'], true ) ? 'wp_seo_relations' : null;
	}
	public function get_col( $query ) { return array(); }
	public function get_results( $query ) {
		return ( $query[1][1] ?? 0 ) === 70 ? array( (object) array( 'target_id' => 71, 'target_type' => 'hub_primary' ) ) : array();
	}
	public function esc_like( $value ) {
		return $value;
	}
}

$GLOBALS['wpdb'] = new TCI_Test_WPDB();

function __( $text, $domain = '' ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( (string) $value ); }
function is_wp_error( $value ) { return false; }
function taxonomy_exists( $value ) { return in_array( $value, array( 'product_cat', 'category' ), true ); }
function post_type_exists( $value ) { return in_array( $value, array( 'product', 'page', 'post' ), true ); }
function wp_get_object_terms( $post_id, $taxonomy, $args = array() ) {
	if ( 42 === $post_id && 'product_cat' === $taxonomy ) {
		return array( 9 ); // Taladros.
	}
	if ( 42 === $post_id && 'category' === $taxonomy ) {
		return array( 7 ); // Blog general, not a valid product image source.
	}
	return array();
}
function term_exists( $term_id, $taxonomy = '' ) {
	return (int) $term_id > 0;
}
function get_term( $term_id, $taxonomy = '' ) {
	return 9 === (int) $term_id ? new WP_Term( 9, 'Taladros' ) : new WP_Term( 7, 'General' );
}
function get_term_meta( $term_id, $key, $single = false ) {
	if ( 'thumbnail_id' === $key ) {
		return $GLOBALS['term_images'][ $term_id ] ?? ( 9 === (int) $term_id ? 91 : 93 );
	}
	return '';
}
function get_post_meta( $post_id, $key, $single = false ) {
	if ( '_taxocommerce_core_seo_role' === $key ) {
		return array( 50 => 'cluster', 51 => 'hub_primary', 52 => 'hub_secondary' )[ $post_id ] ?? '';
	}
	return '_product_image_gallery' === $key && 201 === (int) $post_id ? '94' : '';
}
function apply_filters( $hook, $value, ...$args ) {
	return $value;
}
function get_post_type( $id ) { return in_array( $id, array( 51, 52, 71 ), true ) ? 'page' : false; }
function get_post_status( $id ) { return 'publish'; }
function get_terms( $args ) { return '52' === ( $args['meta_query'][0]['value'] ?? '' ) ? array( 9 ) : array(); }
function get_posts( $args ) {
	if ( 'page' === ( $args['post_type'] ?? '' ) ) {
		$parent = $args['meta_query'][0]['value'] ?? '';
		if ( '50' === $parent ) { return array( 51 ); }
		if ( '51' === $parent ) { return array( 52 ); }
		return array();
	}
	if ( 'product' === ( $args['post_type'] ?? '' ) ) {
		if ( ! empty( $GLOBALS['paginate_products'] ) && 1 === ( $args['paged'] ?? 1 ) ) { return range( 1000, 1149 ); }
		return array( 201 );
	}
	return array();
}
function get_the_title( $post_id ) {
	return 201 === (int) $post_id ? 'Taladro de prueba' : 'Otro';
}
function get_post_thumbnail_id( $post_id ) {
	return $GLOBALS['post_images'][ $post_id ] ?? ( 201 === (int) $post_id ? 92 : 0 );
}
function wp_attachment_is_image( $id ) {
	return in_array( (int) $id, array( 91, 92, 93, 94, 95, 96, 97 ), true );
}
function get_attached_file( $id ) {
	return __FILE__; // A readable test fixture: production code checks existence only.
}

require_once dirname( __DIR__, 2 ) . '/taxocommerce-images/includes/class-taxocommerce-images-assignment.php';

function tci_assert( $condition, $reason ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAILED: $reason\n" );
		exit( 1 );
	}
}

$scopes = TaxoCommerce_Images_Assignment::scopes();
tci_assert( array_keys( $scopes ) === array( 'page', 'post', 'product_cat', 'product' ), 'Four sections' );

$relations = TaxoCommerce_Images_Assignment::related_terms( 'page', 42 );
tci_assert( $relations['product_cat'] === array( 9 ), 'Real commercial category is identified' );
tci_assert( array() === $relations['category'], 'Generic WordPress category is excluded when product category exists' );

$suggestions = TaxoCommerce_Images_Assignment::candidates( 'page', 42, 4 );
$ids = array_column( $suggestions, 'id' );
tci_assert( $ids === array( 91, 92, 94 ), 'Prioritize category image, then product featured and gallery' );
tci_assert( ! in_array( 93, $ids, true ), 'Never suggest unrelated images' );

$unlinked = TaxoCommerce_Images_Assignment::candidates( 'page', 44, 4 );
tci_assert( array() === $unlinked, 'Content without a verified category receives no random image' );

$category = TaxoCommerce_Images_Assignment::candidates( 'product_cat', 9, 3 );
tci_assert( array_column( $category, 'id' ) === array( 91, 92, 94 ), 'Native category itself follows the same selection rules' );

$GLOBALS['post_images'] = array( 51 => 95, 52 => 96, 71 => 97 );
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 50, 1 ), 'id' ) === array( 95 ), 'Cluster prioritizes primary hub' );
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 51, 1 ), 'id' ) === array( 96 ), 'Primary hub prioritizes secondary hub' );
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 52, 1 ), 'id' ) === array( 91 ), 'Secondary hub prioritizes category' );
$GLOBALS['post_images'][51] = 0;
$GLOBALS['post_images'][52] = 0;
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 50, 1 ), 'id' ) === array( 91 ), 'Cluster traverses missing child images in the same pass' );
$GLOBALS['term_images'][9] = 0;
$GLOBALS['paginate_products'] = true;
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 50, 1 ), 'id' ) === array( 92 ), 'Full hierarchy resolves a product beyond the first batch' );
tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'product_cat', 9, 1 ), 'id' ) === array( 92 ), 'Category inherits its own product image' );
if ( in_array( '--legacy', $_SERVER['argv'], true ) ) {
	tci_assert( array_column( TaxoCommerce_Images_Assignment::candidates( 'page', 70, 1 ), 'id' ) === array( 97 ), 'Legacy direct child image is recognized without Core' );
}
echo "TaxoCommerce Images hierarchy assignment smoke passed.\n";

