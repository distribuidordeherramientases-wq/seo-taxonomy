<?php
/**
 * Behavioural regression for total cancellation rectifying invoices.
 * Runs the real SEO_Facturas_Cancellations::issue() against CLI shims.
 * Run: php taxocommerce-facturacion/tests/cancellation-rectification-smoke.php
 */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { return $text; }
function add_action() {}
function do_action( $hook ) { $GLOBALS['tc_actions'][] = $hook; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_textarea_field( $value ) { return $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-25 12:00:00'; }
function wp_date( $format ) { return '2026'; }
function wp_cache_delete( $key, $group = '' ) { return true; }
class TC_Order {
    public function get_status() { return 'cancelled'; }
    public function get_refunds() { return array(); }
    public function get_total_refunded() { return 0; }
}
function wc_get_order( $id ) { return new TC_Order(); }

/** Database double: rollback restores both the document row and RECT sequence. */
class TC_DB {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $row = null;
    public $fail_insert = false;
    public $refunds_in_lock = 0;
    public $row_in_lock = null;
    public $in_transaction = false;
    private $saved;
    public function prepare( $sql ) { return $sql; }
    public function query( $sql ) {
        if ( 'START TRANSACTION' === $sql ) {
            $this->saved = array( $this->row, SEO_Facturas_Documents::$sequence );
            $this->in_transaction = true;
        } elseif ( 'ROLLBACK' === $sql ) {
            list( $this->row, SEO_Facturas_Documents::$sequence ) = $this->saved;
            $this->in_transaction = false;
        } else {
            $this->in_transaction = false;
        }
        return 0;
    }
    public function get_row( $sql ) {
        return $this->in_transaction && $this->row_in_lock ? $this->row_in_lock : $this->row;
    }
    public function get_var( $sql ) {
        if ( false !== strpos( $sql, 'FOR UPDATE' ) ) {
            return 1;
        }
        return $this->in_transaction ? $this->refunds_in_lock : 0;
    }
    public function insert( $table, $data ) {
        if ( $this->fail_insert ) {
            return false;
        }
        $this->insert_id = 1;
        $this->row = (object) ( $data + array( 'id' => 1 ) );
        return 1;
    }
    public function update( $table, $data ) {
        foreach ( $data as $key => $value ) {
            $this->row->$key = $value;
        }
        return 1;
    }
}
class SEO_Facturas_Refunds { public static function table_name() { return 'refunds'; } }
class SEO_Facturas_Settings { public static function series_for_type( $type ) { return 'RECT'; } }
class SEO_Facturas_Rectifications { public static function for_original( $id ) { return null; } }
class SEO_Facturas_PDF {
    public static $fail = false;
    public static function render_html( $snapshot ) { return self::$fail ? new WP_Error( 'render' ) : 'html'; }
    public static function create_pdf() { return array( 'path' => 'file.pdf', 'hash' => 'hash' ); }
}
class SEO_Facturas_Documents {
    const TYPE_INVOICE = 'invoice';
    const TYPE_RECTIFICATION = 'rectification';
    public static $sequence = 0;
    public static $source = array();
    public static function table_name() { return 'documents'; }
    public static function get( $id ) {
        return (object) array( 'id' => 1, 'order_id' => 10, 'status' => 'issued', 'document_type' => 'invoice', 'document_number' => 'FAC-1', 'issued_at' => '2026-12-01' );
    }
    public static function decode_snapshot( $document ) { return self::$source; }
    public static function ensure_sequence( $type ) {}
    public static function lock_sequence( $type ) { return true; }
    public static function reserve_number( $type ) {
        ++self::$sequence;
        return array( 'number' => 'RECT-' . self::$sequence, 'issued_at' => '2026-12-25 12:00:00' );
    }
}
require dirname( __DIR__ ) . '/includes/class-seo-facturas-cancellations.php';

function cancellation_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL cancellation rectification: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
function cancellation_line( $name, $base, $tax ) {
    return array( 'name' => $name, 'quantity' => 1, 'total' => $base, 'total_tax' => $tax );
}
function cancellation_run( $base, $tax, $shipping = array(), $fees = array(), $setup = null ) {
    $GLOBALS['wpdb'] = new TC_DB();
    $GLOBALS['tc_actions'] = array();
    SEO_Facturas_Documents::$sequence = 0;
    SEO_Facturas_PDF::$fail = false;
    SEO_Facturas_Documents::$source = array(
        'order' => array( 'id' => 10 ), 'document' => array( 'number' => 'FAC-1' ),
        'items' => array( cancellation_line( 'Producto', 29.55, 6.21 ) ),
        'shipping_lines' => $shipping, 'fee_lines' => $fees,
        'totals' => array( 'base_total' => $base, 'total_tax' => $tax, 'total' => $base + $tax ),
    );
    if ( $setup ) {
        $setup( $GLOBALS['wpdb'] );
    }
    return SEO_Facturas_Cancellations::issue( 1, 'Motivo de la anulación' );
}
function cancellation_check_issued( $result, $lines, $base, $tax, $label ) {
    cancellation_assert( ! is_wp_error( $result ) && 'issued' === $result->status && 'RECT-1' === $result->document_number, $label . ': issued with the first number' );
    $snapshot = json_decode( $result->snapshot, true );
    $items = $snapshot['rectification_items'];
    cancellation_assert( $lines === count( $items ), $label . ': expected line count' );
    cancellation_assert( abs( array_sum( array_column( $items, 'base' ) ) + $base ) < 0.005 && abs( array_sum( array_column( $items, 'tax' ) ) + $tax ) < 0.005, $label . ': negative lines reconcile' );
    cancellation_assert( abs( $snapshot['totals']['total'] + $base + $tax ) < 0.005, $label . ': negative total' );
    cancellation_assert( ! $GLOBALS['wpdb']->in_transaction && 1 === count( $GLOBALS['tc_actions'] ), $label . ': committed and notified once' );
}
function cancellation_check_rejected( $result, $code, $label ) {
    cancellation_assert( is_wp_error( $result ) && $code === $result->get_error_code(), $label . ': rejected with ' . $code );
    cancellation_assert( 0 === SEO_Facturas_Documents::$sequence, $label . ': no number is lost' );
    cancellation_assert( ! $GLOBALS['wpdb']->in_transaction && ! $GLOBALS['tc_actions'], $label . ': transaction closed, nothing notified' );
}

cancellation_check_issued( cancellation_run( 29.55, 6.21 ), 1, 29.55, 6.21, 'Products only' );
$repeated = SEO_Facturas_Cancellations::issue( 1, 'Motivo de la anulación' );
cancellation_assert( 'RECT-1' === $repeated->document_number && 1 === SEO_Facturas_Documents::$sequence, 'Repeating action returns same document' );

$shipping = array( cancellation_line( 'Envío', 5.00, 1.05 ) );
cancellation_check_issued( cancellation_run( 34.55, 7.26, $shipping ), 2, 34.55, 7.26, 'Charged shipping' );
cancellation_check_issued( cancellation_run( 29.55, 6.21, array( cancellation_line( 'Envío gratis', 0, 0 ) ) ), 1, 29.55, 6.21, 'Free shipping' );
cancellation_check_issued( cancellation_run( 36.55, 7.68, $shipping, array( cancellation_line( 'Recargo', 2.00, 0.42 ) ) ), 3, 36.55, 7.68, 'Shipping and fee' );
cancellation_check_issued( cancellation_run( 27.55, 5.79, array(), array( cancellation_line( 'Descuento', -2.00, -0.42 ) ) ), 2, 27.55, 5.79, 'Negative fee' );

cancellation_check_rejected( cancellation_run( 40.00, 8.40, $shipping ), 'sf_cancel_item_totals', 'Unreconciled lines' );
cancellation_check_rejected( cancellation_run( 29.55, 6.21, array(), array(), static function () { SEO_Facturas_PDF::$fail = true; } ), 'render', 'Render failure' );
cancellation_check_rejected( cancellation_run( 29.55, 6.21, array(), array(), static function ( $db ) { $db->fail_insert = true; } ), 'sf_cancel_save', 'Save failure' );
cancellation_check_rejected( cancellation_run( 29.55, 6.21, array(), array(), static function ( $db ) { $db->refunds_in_lock = 1; } ), 'sf_cancel_refunds', 'Refund appears during lock' );

$other = (object) array( 'id' => 7, 'status' => 'issued', 'document_number' => 'RECT-9' );
$result = cancellation_run( 29.55, 6.21, array(), array(), static function ( $db ) use ( $other ) { $db->row_in_lock = $other; } );
cancellation_assert( $other === $result && 0 === SEO_Facturas_Documents::$sequence, 'Concurrent cancellation reuses existing document without consuming a number' );

echo "TaxoCommerce Billing cancellation rectification smoke: PASS\n";
