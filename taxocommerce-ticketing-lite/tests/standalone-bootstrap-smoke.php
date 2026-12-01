<?php
/**
 * Offline regression using a synthetic WordPress and database fixture.
 * Tests never send emails or connect to a real WordPress site.
 */
if ( PHP_SAPI !== 'cli' ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['tctkl_hooks'] = array();
$GLOBALS['tctkl_shortcodes'] = array();
$GLOBALS['tctkl_menu'] = array();
$GLOBALS['tctkl_cap'] = true;
$GLOBALS['tctkl_sent'] = 0;
$GLOBALS['tctkl_form_page'] = null;
$GLOBALS['tctkl_is_page'] = false;
$GLOBALS['tctkl_nocache_headers'] = 0;
function is_singular( $type ) { return 'page' === $type && $GLOBALS['tctkl_is_page']; }
function get_queried_object_id() { return 73; }
function get_post( $id ) { return 73 === $id ? $GLOBALS['tctkl_form_page'] : null; }
function has_shortcode( $content, $shortcode ) { return false !== strpos( $content, '[' . $shortcode . ']' ); }
function get_permalink( $post ) { return 'https://example.test/contact/'; }
function nocache_headers() { ++$GLOBALS['tctkl_nocache_headers']; }
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['tctkl_hooks'][ $hook ][] = $callback; }
function add_filter( $hook, $callback ) {}
function has_action( $hook ) { return isset( $GLOBALS['tctkl_hooks'][ $hook ] ); }
function add_shortcode( $code, $callback ) { $GLOBALS['tctkl_shortcodes'][ $code ] = $callback; }
function shortcode_exists( $code ) { return isset( $GLOBALS['tctkl_shortcodes'][ $code ] ); }
function register_activation_hook( $file, $callback ) { $GLOBALS['tctkl_activation'] = $callback; }
function plugin_dir_path( $file ) { return dirname( $file ) . '/'; }
function __( $text, $domain = '' ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['tctkl_cap']; }
function wp_die( $message, $title = '', $args = array() ) { throw new RuntimeException( $message ); }
function wp_salt( $type ) { return 'offline-fixture-salt-' . $type; }
function current_time( $type, $gmt = false ) { return '2026-11-29 12:00:00'; }
function is_email( $email ) { return filter_var( $email, FILTER_VALIDATE_EMAIL ); }
function get_option( $name, $default = false ) { return 'admin_email' === $name ? 'admin@example.test' : $default; }
function wp_generate_uuid4() { return 'offline-diagnostic-fixture'; }
function wp_mail( ...$args ) { ++$GLOBALS['tctkl_sent']; throw new RuntimeException( 'Tests must not send mail' ); }
function add_menu_page( ...$args ) { $GLOBALS['tctkl_menu'][] = $args; }
function add_submenu_page( ...$args ) { throw new RuntimeException( 'Lite must remain independent' ); }
function tctkl_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
class TCTKL_Fixture_DB {
    public $prefix = 'custom_';
    public $last_error = '';
    public $insert_id = 0;
    public $data = array( 'custom_tctkl_tickets' => array(), 'custom_tctkl_messages' => array() );
    public $next = 1;
    public $fail_read = false;
    public $fail_insert = false;
    public $fail_update = false;
    public $missing_table = '';
    public function esc_like( $value ) { return $value; }
    public function prepare( $query, ...$args ) {
        preg_match_all( '/%[ids]/', $query, $matches );
        tctkl_assert( count( $matches[0] ) === count( $args ), 'Prepared SQL placeholders' );
        return array( $query, $args );
    }
    public function get_var( $q ) {
        $this->last_error = '';
        $name = $q[1][0];
        return isset( $this->data[ $name ] ) && $this->missing_table !== $name ? $name : null;
    }
    public function insert( $name, $data ) {
        tctkl_assert( isset( $this->data[ $name ] ), 'Only Lite tables' );
        if ( $this->fail_insert ) {
            return false;
        }
        $this->insert_id = $this->next++;
        $data['id'] = $this->insert_id;
        $this->data[ $name ][ $data['id'] ] = (object) $data;
        return 1;
    }
    private function matches( $row, $where ) {
        foreach ( $where as $key => $value ) {
            if ( (string) $row->$key !== (string) $value ) {
                return false;
            }
        }
        return true;
    }
    public function get_row( $q ) {
        $this->last_error = '';
        $a = $q[1];
        $row = $this->data[ $a[0] ][ $a[1] ] ?? null;
        return $row && $this->matches( $row, array( 'is_diagnostic' => $a[2] ) ) ? clone $row : null;
    }
    public function get_results( $q ) {
        $this->last_error = $this->fail_read ? 'fixture_error' : '';
        if ( $this->fail_read ) {
            return null;
        }
        $args = $q[1];
        $rows = array_values( $this->data[ $args[0] ] );
        if ( false !== strpos( $q[0], 'WHERE ticket_id = %d' ) ) {
            $rows = array_values( array_filter( $rows, static function ( $row ) use ( $args ) { return (int) $row->ticket_id === (int) $args[1]; } ) );
        } else {
            $rows = array_values( array_filter( $rows, static function ( $row ) use ( $args, $q ) {
                return ! $row->is_diagnostic && ( false === strpos( $q[0], 'status = %s' ) || $row->status === $args[1] );
            } ) );
            $rows = array_reverse( $rows );
        }
        $limit = $args[ count( $args ) - 2 ];
        $offset = end( $args );
        return array_slice( $rows, $offset, $limit );
    }
    public function update( $name, $values, $where ) {
        if ( $this->fail_update ) {
            return false;
        }
        $count = 0;
        foreach ( $this->data[ $name ] as $row ) {
            if ( $this->matches( $row, $where ) ) {
                foreach ( $values as $key => $value ) {
                    $row->$key = $value;
                }
                ++$count;
            }
        }
        $this->insert_id = 0;
        return $count;
    }
    public function delete( $name, $where, $formats = array() ) {
        $count = 0;
        foreach ( $this->data[ $name ] as $id => $row ) {
            if ( $this->matches( $row, $where ) ) {
                unset( $this->data[ $name ][ $id ] );
                ++$count;
            }
        }
        return $count;
    }
}
$GLOBALS['wpdb'] = new TCTKL_Fixture_DB();
require dirname( __DIR__ ) . '/taxocommerce-ticketing-lite.php';
TCTKL_Ticketing::menu();
define( 'TAXOCOMMERCE_CORE_VERSION', 'fixture' );
TCTKL_Ticketing::menu();
foreach ( $GLOBALS['tctkl_menu'] as $menu ) {
    tctkl_assert( 'taxocommerce-ticketing-lite' === $menu[3] && 'manage_options' === $menu[2], 'Independent menu and permission' );
}
tctkl_assert( array( 'tickets', 'autocheck', 'manual', 'pro' ) === array_keys( TCTKL_Ticketing::tabs() ), 'Only agreed Lite tabs' );
tctkl_assert( shortcode_exists( 'taxocommerce_ticket_form_lite' ) && ! shortcode_exists( 'taxocommerce_ticket_form' ), 'Distinct shortcode' );
// Only a published page containing the Lite form requires cache exclusion.
$fixture = (object) array( 'ID' => 73, 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '[taxocommerce_ticket_form_lite]' );
$GLOBALS['tctkl_form_page'] = $fixture;
TCTKL_Ticketing::uncache_form();
tctkl_assert( ! defined( 'DONOTCACHEPAGE' ) && 0 === $GLOBALS['tctkl_nocache_headers'], 'Non-page request must not affect cache' );
$GLOBALS['tctkl_is_page'] = true;
$fixture->post_content = 'Unrelated page';
TCTKL_Ticketing::uncache_form();
tctkl_assert( ! defined( 'DONOTCACHEPAGE' ) && 0 === $GLOBALS['tctkl_nocache_headers'], 'Unrelated published page remains cacheable' );
$fixture->post_content = '[taxocommerce_ticket_form_lite]';
$fixture->post_status = 'draft';
TCTKL_Ticketing::uncache_form();
tctkl_assert( ! defined( 'DONOTCACHEPAGE' ) && 0 === $GLOBALS['tctkl_nocache_headers'], 'Draft form page is not served as public form' );
$fixture->post_status = 'publish';
TCTKL_Ticketing::uncache_form();
tctkl_assert( defined( 'DONOTCACHEPAGE' ) && DONOTCACHEPAGE && 1 === $GLOBALS['tctkl_nocache_headers'], 'Published form requires cache-plugin exclusion and no-cache headers' );
TCTKL_Ticketing::uncache_form();
tctkl_assert( 2 === $GLOBALS['tctkl_nocache_headers'], 'Repeated exclusion is idempotent for the shared constant' );
foreach ( array( 'staff_reply', 'status', 'check', 'json' ) as $action ) {
    tctkl_assert( ! has_action( 'admin_post_nopriv_tctkl_' . $action ), 'Staff handler must not be public' );
}
foreach ( array( 'submit', 'view', 'customer_reply' ) as $action ) {
    tctkl_assert( has_action( 'admin_post_nopriv_tctkl_' . $action ), 'Guest handler exists' );
}
tctkl_assert( ! TCTKL_Ticketing::valid_request( 'A', 'bad-address', 'S', 'B' ), 'Reject invalid email' );
tctkl_assert( ! TCTKL_Ticketing::valid_request( 'A', 'a@example.test', '', 'B' ), 'Reject empty subject' );
tctkl_assert( TCTKL_Ticketing::valid_request( 'A', 'a@example.test', 'S', 'B' ), 'Accept valid request' );
$token = str_repeat( 'a', 64 );
$id = TCTKL_Store::create( 'Fixture', 'a@example.test', 'Real fixture', '<unsafe>', $token );
$ticket = TCTKL_Store::ticket( $id );
tctkl_assert( $ticket && $ticket->body === '<unsafe>' && $ticket->secret_hash !== $token, 'Persist original body and only token hash' );
tctkl_assert( TCTKL_Store::authorized_ticket( $id, $token ) && ! TCTKL_Store::authorized_ticket( $id, str_repeat( 'b', 64 ) ) && ! TCTKL_Store::authorized_ticket( $id, 'bad' ), 'Private token authorization' );
$id2 = TCTKL_Store::create( 'Other', 'b@example.test', 'Other fixture', 'Other body', str_repeat( 'c', 64 ) );
tctkl_assert( ! TCTKL_Store::authorized_ticket( $id2, $token ), 'Token cannot open another ticket' );
$mid = TCTKL_Store::add_message( $id, 'Support', 'Reply', true );
tctkl_assert( $mid > 0 && (int) TCTKL_Store::messages( $id, 1 )[0]->id === $mid, 'Reply ID survives timestamp update' );
tctkl_assert( ! TCTKL_Store::messages( $id2, 1 ), 'No other ticket messages' );
tctkl_assert( TCTKL_Store::status( $id, 'closed' ) && 'closed' === TCTKL_Store::ticket( $id )->status && ! TCTKL_Store::status( $id, 'unknown' ), 'Validated status update' );
tctkl_assert( 1 === count( TCTKL_Store::inbox( 'closed', 1 ) ), 'Inbox status filter' );
tctkl_assert( ! TCTKL_Store::add_message( $id, 'Support', 'Closed reply', true ), 'Cannot reply to a closed ticket' );
tctkl_assert( TCTKL_Store::status( $id, 'open' ), 'Staff can reopen a closed ticket' );
tctkl_assert( ! TCTKL_Store::remove_probe( $id, 'Real fixture' ), 'Diagnostic cannot delete real record' );
$GLOBALS['wpdb']->fail_insert = true;
tctkl_assert( ! TCTKL_Store::add_message( $id, 'Support', 'Failed', true ), 'Failed reply insert is not a success' );
$GLOBALS['wpdb']->fail_insert = false;
$GLOBALS['wpdb']->fail_read = true;
tctkl_assert( null === TCTKL_Store::inbox( '', 1 ), 'DB error is not an empty inbox' );
$GLOBALS['wpdb']->fail_read = false;
$report = TCTKL_Check::report();
tctkl_assert( 0 === $report['totals']['error'] && 1 === $report['totals']['warning'] && 10 === count( $report['rows'] ), 'Functional probe successful with explicit mail warning' );
tctkl_assert( 2 === count( TCTKL_Store::inbox( '', 1 ) ) && 1 === count( TCTKL_Store::messages( $id, 1 ) ), 'Synthetic check leaves real fixture unchanged' );
tctkl_assert( 0 === $GLOBALS['tctkl_sent'], 'No emails sent by check' );
$GLOBALS['wpdb']->missing_table = 'custom_tctkl_messages';
tctkl_assert( TCTKL_Check::report()['totals']['error'] > 0, 'Missing table reported' );
$GLOBALS['tctkl_cap'] = false;
try {
    TCTKL_Ticketing::permission();
    tctkl_assert( false, 'Unauthorized staff allowed' );
} catch ( RuntimeException $error ) {}
$root = dirname( __DIR__, 2 );
$old = file_get_contents( $root . '/taxocommerce-ticketing/includes/admin-branding.php' );
$new = file_get_contents( dirname( __DIR__ ) . '/includes/admin-branding.php' );
tctkl_assert( false !== strpos( $old, 'return $page === $tc_brand_slug;' ) && false !== strpos( $new, 'return $page === $tc_brand_slug;' ), 'No duplicate edition header' );
tctkl_assert( is_file( dirname( __DIR__ ) . '/CHANGELOG.md' ), 'History included' );
echo "PASS: Ticketing Lite independent inbox, private tokens, replies, statuses, synthetic functional check, permissions and no duplicate header.\n";
