<?php
/**
 * Offline regression for standalone routes, all ten cleanup actions,
 * seventeen metrics, the fixed export selection and read-only Autocheck.
 * Never loads WordPress or touches a real database.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'ARRAY_N', 'ARRAY_N' );
$GLOBALS['tcdbl_hooks'] = array();
$GLOBALS['tcdbl_menu'] = array();
$GLOBALS['tcdbl_deleted'] = array();
$GLOBALS['tcdbl_cap'] = true;
$GLOBALS['tcdbl_multi'] = false;
$GLOBALS['tcdbl_parent'] = false;
$GLOBALS['tcdbl_mode'] = '';
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['tcdbl_hooks'][ $hook ] = $callback; }
function add_filter( $hook, $callback ) {}
function has_action( $hook ) { return isset( $GLOBALS['tcdbl_hooks'][ $hook ] ); }
function __( $text, $domain = '' ) { return $text; }
function current_user_can( $cap ) { return $GLOBALS['tcdbl_cap'] && 'manage_network_options' !== $cap; }
function is_multisite() { return $GLOBALS['tcdbl_multi']; }
function is_super_admin() { return false; }
function add_menu_page( ...$args ) { $GLOBALS['tcdbl_menu'][] = $args; }
function add_submenu_page( ...$args ) { throw new RuntimeException( 'Lite must remain outside Core' ); }
function get_post_types( $args, $output ) { return array( 'post', 'page', 'product', 'attachment', 'shop_order' ); }
function wp_date( $format, $time ) { return gmdate( $format, $time ); }
function number_format_i18n( $value ) { return (string) $value; }
function wp_is_post_revision( $id ) { return 9; }
function wp_delete_post_revision( $id ) { $GLOBALS['tcdbl_deleted'][] = 'revision'; return true; }
function wp_delete_post( $id, $force ) { $GLOBALS['tcdbl_deleted'][] = 'post'; return $force; }
function get_post( $id ) {
    if ( 'auto_drafts' === $GLOBALS['tcdbl_mode'] || 'trashed_posts' === $GLOBALS['tcdbl_mode'] ) {
        return (object) array( 'ID' => $id, 'post_type' => 'post', 'post_status' => 'auto_drafts' === $GLOBALS['tcdbl_mode'] ? 'auto-draft' : 'trash', 'post_modified' => '2001-01-01 00:00:00' );
    }
    return $GLOBALS['tcdbl_parent'];
}
function get_comment( $id ) {
    return in_array( $GLOBALS['tcdbl_mode'], array( 'spam_comments', 'trashed_comments' ), true )
        ? (object) array( 'comment_approved' => 'spam_comments' === $GLOBALS['tcdbl_mode'] ? 'spam' : 'trash' ) : $GLOBALS['tcdbl_parent'];
}
function wp_delete_comment( $id, $force ) { $GLOBALS['tcdbl_deleted'][] = 'comment'; return $force; }
function get_metadata_by_mid( $type, $id ) { return (object) array( $type . '_id' => 5 ); }
function delete_metadata_by_mid( $type, $id ) { $GLOBALS['tcdbl_deleted'][] = $type . 'meta'; return true; }
function get_term( $id ) { return $GLOBALS['tcdbl_parent']; }
function get_userdata( $id ) { return $GLOBALS['tcdbl_parent']; }
function is_wp_error( $value ) { return false; }
function wp_cache_delete( $key, $group ) {}
class TCDBL_Test_DB {
    public $prefix = 'custom_';
    public $posts = 'custom_posts';
    public $postmeta = 'custom_postmeta';
    public $comments = 'custom_comments';
    public $commentmeta = 'custom_commentmeta';
    public $terms = 'custom_terms';
    public $termmeta = 'custom_termmeta';
    public $term_taxonomy = 'custom_term_taxonomy';
    public $term_relationships = 'custom_term_relationships';
    public $options = 'custom_options';
    public $users = 'custom_users';
    public $usermeta = 'custom_usermeta';
    public $last_error = '';
    public $charset = 'utf8mb4';
    public $missing_optional = false;
    public $read_failure = false;
    public $last_count_query = null;
    public $last_candidate_query = null;
    public function esc_like( $s ) { return $s; }
    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        preg_match_all( '/%[ids]/', $query, $matches );
        if ( count( $matches[0] ) !== count( $args ) ) {
            throw new RuntimeException( 'Bad SQL placeholders: ' . $query );
        }
        return array( $query, $args );
    }
    public function get_var( $q ) {
        $this->last_error = '';
        if ( 0 === strpos( $q[0], 'SHOW TABLES' ) ) {
            return $this->missing_optional ? null : $q[1][0];
        }
        if ( $this->read_failure ) {
            $this->last_error = 'fixture failure';
            return null;
        }
        $this->last_count_query = $q;
        return '1';
    }
    public function get_col( $q ) {
        $this->last_candidate_query = $q;
        $this->last_error = '';
        if ( false === strpos( $q[0], 'LIMIT %d' ) || 100 !== end( $q[1] ) ) {
            throw new RuntimeException( 'Cleanup batch missing' );
        }
        return 'expired_transients' === $GLOBALS['tcdbl_mode'] ? array( '_transient_timeout_fixture' ) : array( '8' );
    }
    public function get_row( $q, $format ) { return array( $q[1][0], 'CREATE TABLE fixture (ID bigint)' ); }
    public function query( $q ) {
        if ( false === strpos( $q[0], 'CAST(timeout_option.option_value AS UNSIGNED) < %d' ) ) {
            throw new RuntimeException( 'Expiration was not rechecked' );
        }
        $GLOBALS['tcdbl_deleted'][] = 'transient';
        return 2;
    }
}
function tcdbl_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: " . $message . "\n" );
        exit( 1 );
    }
}
$GLOBALS['wpdb'] = new TCDBL_Test_DB();
require dirname( __DIR__ ) . '/taxocommerce-database-lite.php';
TCDBL_Admin::menu();
define( 'TAXOCOMMERCE_CORE_VERSION', 'test' );
TCDBL_Admin::menu();
foreach ( $GLOBALS['tcdbl_menu'] as $menu ) {
    tcdbl_assert( 'taxocommerce-database-lite' === $menu[3] && 'manage_options' === $menu[2], 'Independent admin menu' );
}
tcdbl_assert( array( 'cleanup', 'export', 'autocheck', 'manual', 'pro' ) === array_keys( TCDBL_Admin::tabs() ), 'Exactly five Lite tabs' );
$metrics = TCDBL_Data::metrics();
tcdbl_assert( 17 === count( $metrics ) && 10 === count( TCDBL_Data::actions() ), 'Exact agreed scope' );
foreach ( $metrics as $key => $metric ) {
    tcdbl_assert( 'ok' === $metric['status'] && 1 === $metric['value'], 'Prepared count succeeds for every metric: ' . $key );
}
$GLOBALS['wpdb']->last_count_query = null;
tcdbl_assert( null === TCDBL_Data::count( "revisions' OR 1=1" ) && null === $GLOBALS['wpdb']->last_count_query, 'Reject unknown count key without querying' );
tcdbl_assert( 5 === count( TCDBL_Export::selection( 'all' ) ) && 1 === count( TCDBL_Export::selection( 'posts' ) ), 'Five exports or single table' );
tcdbl_assert( ! TCDBL_Export::selection( 'options' ) && ! TCDBL_Export::selection( 'users' ) && ! TCDBL_Export::selection( 'seo_nodes' ), 'No arbitrary export' );
tcdbl_assert( 'custom_posts' === TCDBL_Export::tables()['posts'][0], 'Real WordPress table prefix' );
$sql = TCDBL_Export::insert_sql( 'custom_posts', array( 'ID' => '123', 'post_content' => "a'\\\n; DROP TABLE test;", 'value' => null ), 'utf8mb4' );
tcdbl_assert( false !== strpos( $sql, "CONVERT(X'313233' USING utf8mb4)" ) && false !== strpos( $sql, 'NULL' ) && false === strpos( $sql, 'DROP TABLE' ), 'Safe SQL encoding' );
$allowed_ids = array( 'revisions' => 'ID', 'auto_drafts' => 'ID', 'trashed_posts' => 'ID', 'spam_comments' => 'comment_ID', 'trashed_comments' => 'comment_ID', 'expired_transients' => 'option_name', 'orphan_postmeta' => 'm.meta_id', 'orphan_commentmeta' => 'm.meta_id', 'orphan_termmeta' => 'm.meta_id', 'orphan_usermeta' => 'm.umeta_id' );
foreach ( TCDBL_Data::actions() as $key ) {
    $GLOBALS['tcdbl_mode'] = $key;
    $result = TCDBL_Data::clean( $key );
    tcdbl_assert( 1 === $result['removed'] && 1 === $result['checked'], 'Cleanup action works: ' . $key );
    $count = $GLOBALS['wpdb']->last_count_query;
    $candidate = $GLOBALS['wpdb']->last_candidate_query;
    $id = $allowed_ids[ $key ];
    tcdbl_assert( 0 === strpos( $count[0], 'SELECT COUNT(*) FROM %i' ), 'Count uses prepared table placeholder: ' . $key );
    $predicate = substr( $count[0], strlen( 'SELECT COUNT(*) ' ) );
    tcdbl_assert( 'SELECT ' . $id . ' ' . $predicate . ' ORDER BY ' . $id . ' LIMIT %d' === $candidate[0], 'Candidate selection shares exact predicate and fixed ID expression: ' . $key );
    tcdbl_assert( $count[1][0] === $candidate[1][0] && count( $count[1] ) + 1 === count( $candidate[1] ), 'Candidate arguments are bound with same table and extra limit: ' . $key );
}
tcdbl_assert( 10 === count( $GLOBALS['tcdbl_deleted'] ), 'All ten operations called appropriate deletion API' );
$GLOBALS['tcdbl_mode'] = 'orphan_postmeta';
$GLOBALS['tcdbl_parent'] = (object) array( 'ID' => 5 );
tcdbl_assert( 0 === TCDBL_Data::clean( 'orphan_postmeta' )['removed'], 'Recheck parent before deleting metadata' );
$GLOBALS['tcdbl_cap'] = false;
try {
    TCDBL_Data::clean( 'revisions' );
    tcdbl_assert( false, 'Permission check missing' );
} catch ( RuntimeException $e ) {}
$GLOBALS['tcdbl_cap'] = true;
$GLOBALS['wpdb']->last_candidate_query = null;
try {
    TCDBL_Data::clean( "revisions' OR 1=1" );
    tcdbl_assert( false, 'Unknown cleanup key accepted' );
} catch ( RuntimeException $e ) {}
tcdbl_assert( null === $GLOBALS['wpdb']->last_candidate_query, 'Unknown cleanup key never reaches SQL' );
try {
    TCDBL_Data::clean( 'wc_sessions' );
    tcdbl_assert( false, 'Read-only indicator must not execute cleanup' );
} catch ( RuntimeException $e ) {}
$GLOBALS['tcdbl_multi'] = true;
try {
    TCDBL_Data::clean( 'orphan_usermeta' );
    tcdbl_assert( false, 'Network permission check missing' );
} catch ( RuntimeException $e ) {}
tcdbl_assert( 'skip' === TCDBL_Data::metrics()['orphan_usermeta']['status'], 'Network-global metadata skipped for site admins' );
$GLOBALS['tcdbl_multi'] = false;
$GLOBALS['wpdb']->missing_optional = true;
tcdbl_assert( 'skip' === TCDBL_Data::metrics()['wc_sessions']['status'], 'Optional WooCommerce tables skipped' );
$GLOBALS['wpdb']->read_failure = true;
tcdbl_assert( 'error' === TCDBL_Data::metrics()['revisions']['status'], 'DB error never displayed as zero' );
$GLOBALS['wpdb']->read_failure = false;
$report = TCDBL_Admin::report();
tcdbl_assert( $report['read_only'] && 23 === count( $report['rows'] ), 'Functional report covers all KPIs, schemas and registered routes' );
tcdbl_assert( 10 === count( $GLOBALS['tcdbl_deleted'] ), 'Functional check does not delete data' );
$base = dirname( __DIR__ );
tcdbl_assert( is_file( $base . '/CHANGELOG.md' ) && is_file( $base . '/changelog.txt' ), 'Header history bundled' );
$branding = file_get_contents( $base . '/includes/admin-branding.php' );
tcdbl_assert( false !== strpos( $branding, 'return $page === $tc_brand_slug;' ), 'Header is scoped to Lite, not Pro' );
echo "PASS: Database Lite independent menu, 17 metrics, 10 cleanup paths, 5 exports, protection, read-only report and history.\n";
