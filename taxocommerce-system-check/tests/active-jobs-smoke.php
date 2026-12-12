<?php
/**
 * Independent read-only PHP-request observer and safe stop regression.
 *
 * @package TaxoCommerceSystemCheck
 */
define( 'ABSPATH', '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['tcs_active_options'] = array();
$GLOBALS['tcs_active_hooks'] = array();
$GLOBALS['tcs_active_denied'] = false;
$GLOBALS['tcs_active_calls'] = array();

function tcs_active_assert( $value, $message ) {
    if ( ! $value ) { throw new RuntimeException( $message ); }
}
function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
    $GLOBALS['tcs_active_hooks'][ $hook ][] = array( 'callback' => $callback, 'priority' => $priority );
}
function add_filter( $hook, $callback ) { $GLOBALS['tcs_active_hooks'][ $hook ][] = $callback; }
function wp_generate_uuid4() { return '12345678-1234-4123-8123-123456789012'; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return (string) $value; }
function wp_unslash( $value ) { return $value; }
function get_current_user_id() { return 7; }
function current_user_can() { return ! $GLOBALS['tcs_active_denied']; }
function absint( $value ) { return abs( (int) $value ); }
function __( $message ) { return $message; }
function esc_html__( $message ) { return $message; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function is_wp_error( $value ) { return false; }
function get_option( $key, $default = false ) { return $GLOBALS['tcs_active_options'][ $key ] ?? $default; }
function update_option( $key, $value ) { $GLOBALS['tcs_active_options'][ $key ] = $value; return true; }
function add_option( $key, $value ) {
    if ( isset( $GLOBALS['tcs_active_options'][ $key ] ) ) { return false; }
    $GLOBALS['tcs_active_options'][ $key ] = $value;
    return true;
}
function delete_option( $key ) { unset( $GLOBALS['tcs_active_options'][ $key ] ); return true; }
function maybe_unserialize( $raw ) { return unserialize( $raw ); }

class TCS_Active_WPDB {
    public $options = 'wp_options';
    public function esc_like( $value ) { return $value; }
    public function prepare( $query, ...$args ) { return $query; }
    public function get_col() {
        return array_map( 'serialize', array_values( array_filter(
            $GLOBALS['tcs_active_options'],
            static function( $value, $key ) { return 0 === strpos( $key, 'tcs_live_exec_' ); },
            ARRAY_FILTER_USE_BOTH
        ) ) );
    }
}
$GLOBALS['wpdb'] = new TCS_Active_WPDB();

class TCSUP_Stock_Job {
    public static function state() { return get_option( 'stock', array() ); }
    public static function command( $operation ) {
        $GLOBALS['tcs_active_calls'][] = $operation;
        $state = self::state();
        $state['status'] = 'stopped';
        update_option( 'stock', $state );
        return $state;
    }
}
class TaxoCommerce_Images_Background {
    public static function modes() { return array( 'audit', 'assignment_product' ); }
    public static function state( $mode ) { return get_option( 'image_' . $mode, array() ); }
    public static function stop( $mode ) {
        $state = self::state( $mode );
        $state['status'] = 'stopped';
        update_option( 'image_' . $mode, $state );
    }
}

require dirname( __DIR__ ) . '/includes/class-taxocommerce-system-check-active-jobs.php';
$class = 'TaxoCommerce_System_Check_Active_Jobs';
$class::boot();
tcs_active_assert( isset( $GLOBALS['tcs_active_hooks']['admin_init'] )
    && isset( $GLOBALS['tcs_active_hooks']['action_scheduler_before_execute'] ),
    'Only opt-in, relevant request observations are registered.' );

$_SERVER['SCRIPT_NAME'] = '/wp-admin/admin-ajax.php';
$_REQUEST['action'] = 'tcsup_inventory_job';
$class::watch_admin_request();
$live = $class::live();
tcs_active_assert( 1 === count( $live ) && 'http' === $live[0]['kind']
    && 'tcsup_inventory_job' === $live[0]['hook'], 'An active AJAX request is visible by name without its arguments.' );

$_REQUEST['action'] = 'woocommerce_checkout';
$class::watch_admin_request();
tcs_active_assert( 1 === count( $class::live() ), 'Checkout and unrelated AJAX do not create instrumentation records.' );
$GLOBALS['tcs_active_denied'] = true;
tcs_active_assert( ! $class::live(), 'Non-administrators cannot view active request details.' );
$GLOBALS['tcs_active_denied'] = false;

update_option( 'stock', array( 'status' => 'running', 'token' => '11111111-1111-4111-8111-111111111111', 'processed' => 24, 'total' => 100, 'updated' => time() - 15 ) );
$run = 'abcdef12-1234-4123-8123-123456789012';
update_option( 'image_audit', array( 'status' => 'running', 'run' => $run, 'processed' => 4, 'total' => 10, 'last_tick' => time() - 10 ) );
update_option( 'image_assignment_product', array( 'status' => 'completed', 'run' => $run ) );
$rows = $class::process_rows( array() );
tcs_active_assert( 2 === count( $rows ) && 'supplier-stock:11111111-1111-4111-8111-111111111111' === $rows[0]['id']
    && 'images:audit:' . $run === $rows[1]['id'], 'Only live logical states are listed, with progress and run identity.' );
tcs_active_assert( $class::process_stop( false, $rows[0]['id'] ) && 'stopped' === TCSUP_Stock_Job::state()['status'],
    'Stock stop goes through the owning plugin, not direct option mutation.' );
tcs_active_assert( ! $class::process_stop( false, 'images:audit:' . str_repeat( '0', 36 ) ),
    'Old or forged image job generations cannot be stopped.' );
tcs_active_assert( $class::process_stop( false, $rows[1]['id'] )
    && 'stopped' === TaxoCommerce_Images_Background::state( 'audit' )['status'],
    'Image stop uses its published native API.' );
$GLOBALS['tcs_active_denied'] = true;
tcs_active_assert( ! $class::process_stop( false, 'supplier-stock:11111111-1111-4111-8111-111111111111' ), 'Unauthorized stop blocked.' );
$GLOBALS['tcs_active_denied'] = false;
tcs_active_assert( ! $class::process_stop( false, 'woocommerce_checkout' ), 'Core and payment operations have no generic kill path.' );
echo "System Check active jobs regression: PASS\n";
