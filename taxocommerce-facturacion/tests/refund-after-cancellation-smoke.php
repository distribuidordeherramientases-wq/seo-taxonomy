<?php
/**
 * Behavioural regression: refunds of a cancelled invoice and RECT numbering on draft issue.
 * Run: php taxocommerce-facturacion/tests/refund-after-cancellation-smoke.php
 * In-memory doubles only: no WordPress bootstrap, database or network.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
    private $code;
    private $message;
    public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { return $text; }
function esc_html__( $text, $domain = '' ) { return $text; }
function add_action() {}
function do_action() {}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_textarea_field( $text ) { return $text; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-25 12:00:00'; }
function wp_date( $format ) { return '2026'; }
function wp_cache_delete() { return true; }

class RAC_Date { public function date( $format ) { return '2026-12-20 10:00:00'; } }
class RAC_Item {
    public function get_total() { return -29.55; }
    public function get_taxes() { return array( 'total' => array( 1 => -6.21 ) ); }
    public function get_quantity() { return -1; }
    public function get_name() { return 'Product'; }
}
class WC_Order_Refund {
    public function get_id() { return 55; }
    public function get_parent_id() { return 10; }
    public function get_amount() { return 35.76; }
    public function get_total_tax() { return -6.21; }
    public function get_items( $type ) { return 'line_item' === $type ? array( new RAC_Item() ) : array(); }
    public function get_date_created() { return new RAC_Date(); }
    public function get_reason() { return 'Order cancelled by the customer'; }
}
class RAC_Order {
    public function get_id() { return 10; }
    public function get_currency() { return 'EUR'; }
    public function get_refunds() { return array( new WC_Order_Refund() ); }
}
function wc_get_order( $id ) { return 55 === (int) $id ? new WC_Order_Refund() : new RAC_Order(); }

/** Keeps one refund row and the sequence; ROLLBACK restores both. */
class RAC_DB {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $row = null;
    public $sequence = 0;
    public $fail_update = false;
    public $on_lock = null;
    private $saved = null;
    public function prepare( $sql, ...$args ) { return $sql; }
    public function query( $sql ) {
        if ( 'START TRANSACTION' === $sql ) {
            $this->saved = array( $this->row ? clone $this->row : null, $this->sequence );
        } elseif ( 'ROLLBACK' === $sql && $this->saved ) {
            list( $this->row, $this->sequence ) = $this->saved;
            $this->saved = null;
        } elseif ( 'COMMIT' === $sql ) {
            $this->saved = null;
        }
        return 0;
    }
    public function get_row( $sql ) { return $this->row ? clone $this->row : null; }
    public function get_var( $sql ) {
        if ( false === strpos( $sql, 'FOR UPDATE' ) ) {
            return 0;
        }
        if ( $this->on_lock ) {
            call_user_func( $this->on_lock );
            $this->saved = array( $this->row ? clone $this->row : null, $this->sequence );
        }
        return 1;
    }
    public function insert( $table, $data ) {
        $this->insert_id = 1;
        $this->row = (object) ( $data + array( 'id' => 1 ) );
        return 1;
    }
    public function update( $table, $data, $where ) {
        if ( $this->fail_update || ! $this->row || $this->row->status !== $where['status'] ) {
            return $this->fail_update ? false : 0;
        }
        foreach ( $data as $key => $value ) {
            $this->row->$key = $value;
        }
        return 1;
    }
}
class SEO_Facturas_Settings { public static function series_for_type( $type ) { return 'RECT'; } }
class SEO_Facturas_Rectifications { public static function for_original( $id ) { return null; } }
class SEO_Facturas_Cancellations {
    public static $document = null;
    public static function for_original( $id ) { return self::$document; }
}
class SEO_Facturas_PDF {
    public static $fail = false;
    public static function render_html( $snapshot ) { return self::$fail ? new WP_Error( 'render' ) : '<html></html>'; }
    public static function create_pdf() { return array( 'path' => 'x.pdf', 'hash' => 'x' ); }
}
class SEO_Facturas_Documents {
    const TYPE_INVOICE = 'invoice';
    const TYPE_RECTIFICATION = 'rectification';
    public static function table_name() { return 'wp_documents'; }
    public static function get( $id ) {
        return (object) array( 'id' => 1, 'order_id' => 10, 'status' => 'issued', 'document_type' => 'invoice', 'document_number' => 'FAC-1', 'issued_at' => '2026-12-01 10:00:00' );
    }
    public static function get_for_order( $order_id, $type ) { return self::get( 1 ); }
    public static function decode_snapshot( $document ) {
        return array(
            'seller' => array(), 'billing' => array(),
            'order' => array( 'id' => 10, 'currency' => 'EUR' ),
            'document' => array( 'number' => 'FAC-1' ),
            'tax_lines' => array( array( 'rate_percent' => 21 ) ),
            'totals' => array( 'base_total' => 29.55, 'total_tax' => 6.21, 'total' => 35.76 ),
        );
    }
    public static function ensure_sequence( $type ) {}
    public static function lock_sequence( $type ) { return true; }
    public static function reserve_number( $type ) {
        global $wpdb;
        $wpdb->sequence++;
        return array( 'number' => 'RECT-' . $wpdb->sequence, 'issued_at' => '2026-12-25 12:00:00' );
    }
}

$wpdb = new RAC_DB();
require dirname( __DIR__ ) . '/includes/class-seo-facturas-refunds.php';

$failures = 0;
$check = static function ( $condition, $message ) use ( &$failures ) {
    if ( ! $condition ) {
        $failures++;
        fwrite( STDERR, 'FAIL refund after cancellation: ' . $message . PHP_EOL );
    }
};
$code = static function ( $result ) { return is_wp_error( $result ) ? $result->get_error_code() : ''; };
$cancellation = (object) array( 'id' => 1, 'status' => 'issued' );
$reset = static function ( $with_draft ) use ( &$wpdb ) {
    $wpdb = new RAC_DB();
    $GLOBALS['wpdb'] = $wpdb;
    SEO_Facturas_Cancellations::$document = null;
    SEO_Facturas_PDF::$fail = false;
    if ( $with_draft ) {
        SEO_Facturas_Refunds::sync_order_refunds( 10 );
    }
};

// Normal flow is preserved.
$reset( true );
$check( $wpdb->row && 'draft' === $wpdb->row->status && 0 === $wpdb->sequence, 'A refund creates an unnumbered draft' );
$issued = SEO_Facturas_Refunds::issue_draft( 1 );
$check( ! is_wp_error( $issued ) && 'issued' === $issued->status && 'RECT-1' === $issued->document_number, 'A valid draft is issued with the next number' );

// A cancelled invoice accepts no refund rectification.
$reset( false );
SEO_Facturas_Cancellations::$document = $cancellation;
SEO_Facturas_Refunds::sync_order_refunds( 10 );
$check( null === $wpdb->row, 'No automatic draft for a cancelled invoice' );
$reset( false );
SEO_Facturas_Cancellations::$document = $cancellation;
$check( 'sf_refund_cancelled_invoice' === $code( SEO_Facturas_Refunds::issue( 1, 55, 'Detailed refund reason' ) ), 'No manual draft for a cancelled invoice' );
$reset( false );
$wpdb->on_lock = static function () use ( $cancellation ) { SEO_Facturas_Cancellations::$document = $cancellation; };
$check( 'sf_refund_cancelled_invoice' === $code( SEO_Facturas_Refunds::issue( 1, 55, 'Detailed refund reason' ) ) && null === $wpdb->row, 'A cancellation issued before the lock is detected' );
$reset( true );
SEO_Facturas_Cancellations::$document = $cancellation;
$check( 'sf_refund_cancelled_invoice' === $code( SEO_Facturas_Refunds::issue_draft( 1 ) ) && 0 === $wpdb->sequence && 'draft' === $wpdb->row->status, 'A pre-existing draft of a cancelled invoice cannot be issued' );

// Failures do not consume a fiscal number.
$reset( true );
SEO_Facturas_PDF::$fail = true;
$check( 'render' === $code( SEO_Facturas_Refunds::issue_draft( 1 ) ) && 0 === $wpdb->sequence, 'A rendering failure releases the number' );
$reset( true );
$wpdb->row->snapshot = '{}';
$check( 'sf_refund_draft_snapshot' === $code( SEO_Facturas_Refunds::issue_draft( 1 ) ) && 0 === $wpdb->sequence, 'An unverifiable draft reserves no number' );
$reset( true );
$wpdb->fail_update = true;
$check( is_wp_error( SEO_Facturas_Refunds::issue_draft( 1 ) ) && 0 === $wpdb->sequence, 'A failed update releases the number' );
$reset( true );
$wpdb->on_lock = static function () { $GLOBALS['wpdb']->row->status = 'issued'; };
$check( 'sf_refund_draft_race' === $code( SEO_Facturas_Refunds::issue_draft( 1 ) ) && 0 === $wpdb->sequence, 'A concurrent validation reserves no second number' );

if ( $failures ) {
    exit( 1 );
}
echo "TaxoCommerce Billing refund after cancellation smoke: PASS\n";
