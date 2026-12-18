<?php
/**
 * Portable export category filter regression without WordPress or database writes.
 * Execute: php tests/portable-category-export-smoke.php
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
function absint( $value ) { return abs( (int) $value ); }
function is_wp_error( $value ) { return false; }
function get_term( $id, $taxonomy ) {
    return 'product_cat' === $taxonomy && in_array( (int) $id, array( 12, 13, 30 ), true )
        ? (object) array( 'term_id' => (int) $id, 'parent' => 0, 'slug' => 'category-' . $id, 'taxonomy' => $taxonomy ) : null;
}
function get_term_children( $id, $taxonomy ) { return 12 === (int) $id ? array( 13 ) : array(); }
function sanitize_text_field( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
class TCV_Schema {
    public static function tables() {
        return array( 'objects' => 'tcv_objects', 'product_att' => 'tcv_product_att' );
    }
}
class Fake_DB {
    public $posts = 'wp_posts';
    public $term_relationships = 'wp_term_relationships';
    public $term_taxonomy = 'wp_term_taxonomy';
    public $last_error = '';
    public $query = '';
    public $args = array();
    public function prepare( $query, ...$args ) {
        $this->args = $args;
        $this->query = $query;
        return $query;
    }
    public function get_col( $query ) { $this->query = $query; return array( 7, 9 ); }
    public function get_row( $query, $format ) { $this->query = $query; return array( 'n' => 2, 'ceiling' => 9 ); }
}
$wpdb = new Fake_DB();
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-portable.php';
function ensure( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
    echo 'PASS: ' . $message . PHP_EOL;
}
TCV_Portable::product_page_ids( array( 'product_semantic' ), 0, 100, 100, 0 );
ensure( false !== strpos( $wpdb->query, 'FIND_IN_SET(ctt.term_id, %s)' ) && 0 === $wpdb->args[count( $wpdb->args ) - 3], 'All categories is a prepared unrestricted condition' );
TCV_Portable::product_page_ids( array( 'product_semantic' ), 0, 100, 100, 12 );
ensure( 12 === $wpdb->args[count( $wpdb->args ) - 3] && '12,13' === $wpdb->args[count( $wpdb->args ) - 2], 'Selected category and descendants are prepared for each product page' );
TCV_Portable::product_bounds( array( 'product_semantic' ), 12 );
ensure( 12 === $wpdb->args[count( $wpdb->args ) - 2] && '12,13' === $wpdb->args[count( $wpdb->args ) - 1], 'Selected category is prepared for count and upper bound' );
TCV_Portable::product_bounds( array( 'product_semantic' ), 0 );
ensure( 0 === $wpdb->args[count( $wpdb->args ) - 2] && '' === $wpdb->args[count( $wpdb->args ) - 1], 'Unrestricted category filter is prepared with zero' );
$method = new ReflectionMethod( 'TCV_Portable', 'requested_category' );
$method->setAccessible( true );
$_POST['export_category_id'] = '12';
ensure( 12 === $method->invoke( null ), 'Selected native category accepted' );
foreach ( array( '999', '12 OR 1=1', '-1', '12.3' ) as $bad ) {
    $_POST['export_category_id'] = $bad;
    try {
        $method->invoke( null );
        ensure( false, 'Invalid category rejected: ' . $bad );
    } catch ( InvalidArgumentException $exception ) {
        ensure( true, 'Invalid category rejected: ' . $bad );
    }
}
