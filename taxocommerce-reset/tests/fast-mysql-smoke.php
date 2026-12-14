<?php
/**
 * Real MySQL fixture, local CI only. No WordPress site or hosting credentials.
 * The database is freshly created with a random name and removed in finally.
 */
mysqli_report( MYSQLI_REPORT_OFF );
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

function check_fast( $ok, $message ) {
    if ( ! $ok ) {
        throw new RuntimeException( $message );
    }
}
function absint( $v ) { return abs( (int) $v ); }
function esc_html__( $s, $domain = '' ) { return $s; }
function current_user_can( $cap ) { return true; }
function post_type_exists( $type ) { return true; }
function get_post_type_object( $type ) { return (object) array( 'cap' => (object) array( 'delete_posts' => 'delete_posts' ) ); }
function get_taxonomies() { return array( 'product_cat', 'category', 'post_tag' ); }
function get_taxonomy( $name ) { return (object) array( 'object_type' => array( 'product' ), 'cap' => (object) array( 'delete_terms' => 'manage_options' ) ); }
function get_object_taxonomies( $type ) { return array( 'product_cat', 'category', 'nav_menu' ); }
function wp_cache_delete( $key, $group ) {}
function wp_cache_set_last_changed( $group ) {}
function is_wp_error( $value ) { return false; }
function get_option( $key, $default = false ) { return $GLOBALS['fixture_options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['fixture_options'][ $key ] = $value; }
function get_terms( $args ) {
    global $wpdb;
    $ids = implode( ',', array_map( 'absint', $args['term_taxonomy_id'] ) );
    return array_map( static function ( $row ) { return (object) $row; }, $wpdb->get_results( "SELECT * FROM tcr_term_taxonomy WHERE term_taxonomy_id IN ($ids)", ARRAY_A ) );
}
function get_term( $id, $tax ) {
    global $wpdb;
    $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE term_id = %d AND taxonomy = %s', $wpdb->term_taxonomy, $id, $tax ), ARRAY_A );
    return $rows ? (object) $rows[0] : false;
}
function wp_update_term_count_now( $ids, $taxonomy ) {
    global $wpdb;
    foreach ( $ids as $id ) {
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET count = (SELECT COUNT(*) FROM %i WHERE term_taxonomy_id = %d) WHERE term_taxonomy_id = %d', $wpdb->term_taxonomy, $wpdb->term_relationships, $id, $id ) );
    }
}
function clean_term_cache( $ids, $taxonomy ) {}
function wp_update_comment_count_now( $id ) {
    global $wpdb;
    $wpdb->query( $wpdb->prepare( 'UPDATE %i SET comment_count = (SELECT COUNT(*) FROM %i WHERE comment_post_ID = %d) WHERE ID = %d', $wpdb->posts, $wpdb->comments, $id, $id ) );
}
function wp_delete_term() { throw new RuntimeException( 'Unexpected native fallback in empty fixture' ); }
function wp_delete_post() { throw new RuntimeException( 'Unexpected native menu fallback in fixture' ); }

class Fixture_DB {
    public $prefix = 'tcr_';
    public $posts = 'tcr_posts';
    public $postmeta = 'tcr_postmeta';
    public $comments = 'tcr_comments';
    public $commentmeta = 'tcr_commentmeta';
    public $terms = 'tcr_terms';
    public $termmeta = 'tcr_termmeta';
    public $term_taxonomy = 'tcr_term_taxonomy';
    public $term_relationships = 'tcr_term_relationships';
    public $options = 'tcr_options';
    public $last_error = '';
    private $conn;
    private $suppressed = false;
    function suppress_errors( $value ) { $old = $this->suppressed; $this->suppressed = $value; return $old; }
    function __construct( $conn ) { $this->conn = $conn; }
    function tables( $scope, $prefix ) {
        return array( $this->posts, $this->postmeta, $this->comments, $this->commentmeta, $this->terms, $this->termmeta, $this->term_taxonomy, $this->term_relationships, $this->options, 'tcr_users', 'tcr_usermeta' );
    }
    function prepare( $sql, ...$args ) {
        if ( count( $args ) === 1 && is_array( $args[0] ) ) { $args = $args[0]; }
        $i = 0;
        $output = preg_replace_callback( '/%[ids]/', function ( $m ) use ( &$i, $args ) {
            check_fast( array_key_exists( $i, $args ), 'Missing SQL argument' );
            $v = $args[$i++];
            if ( '%i' === $m[0] ) { return '`' . str_replace( '`', '``', $v ) . '`'; }
            if ( '%d' === $m[0] ) { return (string) (int) $v; }
            return "'" . $this->conn->real_escape_string( $v ) . "'";
        }, $sql );
        check_fast( $i === count( $args ), 'Extra SQL arguments' );
        return $output;
    }
    function query( $sql ) {
        $r = $this->conn->query( $sql );
        $this->last_error = $this->conn->error;
        if ( false === $r ) { return false; }
        if ( $r instanceof mysqli_result ) { return $r->num_rows; }
        return $this->conn->affected_rows;
    }
    function get_results( $sql, $format ) {
        $r = $this->conn->query( $sql );
        $this->last_error = $this->conn->error;
        return $r instanceof mysqli_result ? $r->fetch_all( MYSQLI_ASSOC ) : array();
    }
    function get_col( $sql ) {
        $r = $this->conn->query( $sql );
        $this->last_error = $this->conn->error;
        return $r instanceof mysqli_result ? array_column( $r->fetch_all( MYSQLI_NUM ), 0 ) : array();
    }
}
function sql( $q ) {
    global $wpdb;
    check_fast( false !== $wpdb->query( $q ), $wpdb->last_error . ' [' . substr( $q, 0, 200 ) . ']' );
}
function n( $q ) {
    global $wpdb;
    return (int) ( $wpdb->get_col( $q )[0] ?? -1 );
}

require dirname( __DIR__ ) . '/includes/class-tcr-inventory.php';
require dirname( __DIR__ ) . '/includes/class-tcr-fast.php';
$conn = new mysqli( 'localhost', 'root', 'root' );
check_fast( ! $conn->connect_errno, 'Local test MySQL connection failed' );
$database = 'tcr_reset_ci_' . bin2hex( random_bytes( 8 ) );
check_fast( $conn->query( "CREATE DATABASE `$database`" ), 'Could not create fresh fixture database' );
try {
    check_fast( $conn->select_db( $database ), 'Fixture database not selected' );
    $wpdb = new Fixture_DB( $conn );
    $GLOBALS['fixture_options'] = array( 'default_product_cat' => 1, 'page_on_front' => 5001, 'show_on_front' => 'page', 'home' => 'https://staging.example' );
    $schema = array(
        'posts' => 'ID BIGINT PRIMARY KEY, post_type VARCHAR(32), post_parent BIGINT DEFAULT 0, comment_count BIGINT DEFAULT 0, KEY (post_type,ID), KEY (post_parent)',
        'postmeta' => 'meta_id BIGINT AUTO_INCREMENT PRIMARY KEY, post_id BIGINT, meta_key VARCHAR(64), meta_value TEXT, KEY (post_id), KEY (meta_key)',
        'comments' => 'comment_ID BIGINT PRIMARY KEY, comment_post_ID BIGINT, KEY (comment_post_ID)',
        'commentmeta' => 'meta_id BIGINT AUTO_INCREMENT PRIMARY KEY, comment_id BIGINT, KEY (comment_id)',
        'terms' => 'term_id BIGINT PRIMARY KEY',
        'termmeta' => 'meta_id BIGINT AUTO_INCREMENT PRIMARY KEY, term_id BIGINT, KEY (term_id)',
        'term_taxonomy' => 'term_taxonomy_id BIGINT PRIMARY KEY, term_id BIGINT, taxonomy VARCHAR(32), parent BIGINT DEFAULT 0, count BIGINT DEFAULT 0, KEY (term_id), KEY (taxonomy)',
        'term_relationships' => 'object_id BIGINT, term_taxonomy_id BIGINT, PRIMARY KEY (object_id,term_taxonomy_id), KEY (term_taxonomy_id)',
        'wc_product_meta_lookup' => 'product_id BIGINT PRIMARY KEY',
        'wc_product_attributes_lookup' => 'product_id BIGINT, product_or_parent_id BIGINT, taxonomy VARCHAR(32), term_id BIGINT, KEY (product_id), KEY (product_or_parent_id)',
        'wc_reserved_stock' => 'product_id BIGINT PRIMARY KEY',
        'wc_category_lookup' => 'category_id BIGINT, category_tree_id BIGINT, PRIMARY KEY (category_id,category_tree_id)',
        'options' => 'id BIGINT PRIMARY KEY', 'users' => 'id BIGINT PRIMARY KEY', 'usermeta' => 'id BIGINT PRIMARY KEY',
        'seo_nodes' => 'id BIGINT PRIMARY KEY', 'seo_templates' => 'id BIGINT PRIMARY KEY',
    );
    foreach ( $schema as $name => $columns ) { sql( "CREATE TABLE tcr_$name ($columns) ENGINE=InnoDB" ); }
    sql( 'CREATE TABLE other_posts (ID BIGINT PRIMARY KEY) ENGINE=InnoDB' );
    sql( 'INSERT INTO other_posts VALUES (1)' );
    sql( 'INSERT INTO tcr_users VALUES (1)' );
    sql( 'INSERT INTO tcr_options VALUES (1)' );
    sql( 'INSERT INTO tcr_seo_templates VALUES (1)' );
    sql( 'INSERT INTO tcr_seo_nodes VALUES (1)' );
    sql( 'INSERT INTO tcr_terms VALUES (1),(2),(3),(4)' );
    sql( 'INSERT INTO tcr_term_taxonomy VALUES (10,1,"product_cat",0,0),(20,2,"product_cat",0,4000),(30,3,"product_cat",2,0),(40,2,"post_tag",0,0),(50,4,"nav_menu",0,1)' );
    sql( 'INSERT INTO tcr_termmeta (term_id) VALUES (1),(2),(3),(4)' );
    sql( 'INSERT INTO tcr_wc_category_lookup VALUES (1,1),(2,2),(3,2)' );
    for ( $first = 1; $first <= 4000; $first += 500 ) {
        $posts = $meta = $lookup = $relations = array();
        for ( $id = $first; $id < $first + 500; ++$id ) {
            $posts[] = "($id,'product',0,0)";
            $meta[] = "($id,'_price','10')";
            $lookup[] = "($id)";
            $relations[] = "($id,20)";
        }
        sql( 'INSERT INTO tcr_posts VALUES ' . implode( ',', $posts ) );
        sql( 'INSERT INTO tcr_postmeta (post_id,meta_key,meta_value) VALUES ' . implode( ',', $meta ) );
        sql( 'INSERT INTO tcr_wc_product_meta_lookup VALUES ' . implode( ',', $lookup ) );
        sql( 'INSERT INTO tcr_term_relationships VALUES ' . implode( ',', $relations ) );
    }
    sql( "INSERT INTO tcr_posts VALUES (5001,'page',0,1),(5002,'nav_menu_item',0,0),(5003,'custom_type',0,0)" );
    sql( "INSERT INTO tcr_postmeta (post_id,meta_key,meta_value) VALUES (5002,'_menu_item_object_id','1'),(5002,'_menu_item_type','post_type'),(5003,'keep','yes')" );
    sql( 'INSERT INTO tcr_term_relationships VALUES (5002,50)' );
    sql( 'INSERT INTO tcr_comments VALUES (1,1),(2,5001)' );
    sql( 'INSERT INTO tcr_commentmeta (comment_id) VALUES (1),(2)' );
    sql( 'INSERT INTO tcr_wc_product_attributes_lookup VALUES (1,1,"pa_color",2)' );
    sql( 'INSERT INTO tcr_wc_reserved_stock VALUES (1)' );
    sql( "CREATE TRIGGER tcr_fail_delete BEFORE DELETE ON tcr_posts FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'fixture rollback'" );
    $count = 0;
    $failed = false;
    try { TCR_Fast::post_batch( 'product', 4000, $count ); } catch ( RuntimeException $e ) { $failed = true; }
    check_fast( $failed && 0 === $count, 'Injected failure must not advance count' );
    check_fast( 4000 === n( "SELECT COUNT(*) FROM tcr_posts WHERE post_type='product'" ), 'Rollback restored products' );
    check_fast( 4000 === n( 'SELECT COUNT(*) FROM tcr_wc_product_meta_lookup' ), 'Rollback restored lookup' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_commentmeta WHERE comment_id=1' ), 'Rollback restored comment metadata' );
    check_fast( 4001 === n( 'SELECT COUNT(*) FROM tcr_term_relationships' ), 'Rollback restored relationships' );
    sql( 'DROP TRIGGER tcr_fail_delete' );
    $started = microtime( true );
    $result = TCR_Fast::post_batch( 'product', 4000, $count, array( 'tax:product_cat' ) );
    printf( "4000-product fixture batch: %.3f seconds\n", microtime( true ) - $started );
    check_fast( 4000 === $count && 4000 === $result['count'], 'Bulk product count' );
    check_fast( 0 === n( "SELECT COUNT(*) FROM tcr_posts WHERE post_type='product'" ), 'No remaining products' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_wc_product_meta_lookup' ), 'Product lookup empty' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_wc_product_attributes_lookup' ), 'Attribute lookup empty' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_wc_reserved_stock' ), 'Reserved stock empty' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_posts WHERE ID=5002' ), 'Associated menu item deleted' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_postmeta WHERE post_id=5003' ), 'Custom content preserved' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_commentmeta WHERE comment_id=1' ), 'Product comment metadata deleted' );
    check_fast( TCR_Fast::post_batch( 'product', 4000, $count )['done'], 'Empty group verified' );
    TCR_Fast::taxonomy_batch( 'product_cat', 4000, $count );
    check_fast( 2 === $count, 'Taxonomy removed two nondefault terms' );
    check_fast( 1 === n( "SELECT COUNT(*) FROM tcr_term_taxonomy WHERE taxonomy='product_cat' AND term_id=1" ), 'Default preserved' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_terms WHERE term_id=2' ), 'Shared term preserved' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_termmeta WHERE term_id=2' ), 'Shared term metadata preserved' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_terms WHERE term_id=3' ), 'Orphan term deleted' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_wc_category_lookup' ), 'Default lookup preserved' );
    TCR_Fast::comment_batch( 4000, $count );
    check_fast( 1 === $count && 0 === n( 'SELECT COUNT(*) FROM tcr_commentmeta' ), 'Remaining comment removed' );
    check_fast( 0 === n( 'SELECT comment_count FROM tcr_posts WHERE ID=5001' ), 'Comment count repaired' );
    TCR_Fast::post_batch( 'page', 4000, $count );
    check_fast( 1 === $count && 0 === get_option( 'page_on_front' ) && 'posts' === get_option( 'show_on_front' ), 'Deleted page references repaired' );
    check_fast( 'https://staging.example' === get_option( 'home' ), 'Site URL preserved' );
    foreach ( array( 'tcr_users', 'tcr_options', 'tcr_seo_nodes', 'tcr_seo_templates', 'other_posts' ) as $table ) {
        check_fast( 1 === n( "SELECT COUNT(*) FROM $table" ), 'Unselected table preserved: ' . $table );
    }
    check_fast( null === TCR_Fast::truncate_aux( 'tcr_options' ), 'Protected options cannot be truncated' );
    sql( 'INSERT INTO tcr_seo_nodes VALUES (2),(3)' );
    check_fast( 3 === TCR_Fast::truncate_aux( 'tcr_seo_nodes' ), 'Explicit auxiliary TRUNCATE returns exact count' );
    check_fast( 0 === n( 'SELECT COUNT(*) FROM tcr_seo_nodes' ), 'Selected auxiliary empty' );
    sql( 'CREATE TABLE tcr_fk_parent (id BIGINT PRIMARY KEY) ENGINE=InnoDB' );
    sql( 'CREATE TABLE tcr_fk_child (id BIGINT PRIMARY KEY, parent_id BIGINT, FOREIGN KEY (parent_id) REFERENCES tcr_fk_parent(id)) ENGINE=InnoDB' );
    sql( 'INSERT INTO tcr_fk_parent VALUES (1)' );
    sql( 'INSERT INTO tcr_fk_child VALUES (1,1)' );
    check_fast( null === TCR_Fast::truncate_aux( 'tcr_fk_parent' ), 'Incoming foreign key prevents truncate' );
    check_fast( null === TCR_Fast::truncate_aux( 'tcr_fk_child' ), 'Outgoing foreign key prevents truncate' );
    check_fast( 1 === n( 'SELECT COUNT(*) FROM tcr_fk_parent' ), 'FK data not changed' );
    echo "Real MySQL bulk deletion, rollback, term sharing and protected content: PASS\n";
} finally {
    $conn->query( "DROP DATABASE `$database`" );
    $conn->close();
}
