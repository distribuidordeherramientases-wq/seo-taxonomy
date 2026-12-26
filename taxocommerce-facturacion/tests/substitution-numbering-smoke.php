<?php
/**
 * Behavioural regression: a failed or simultaneous substitution leaves no RECT numbering gap.
 * Run: php taxocommerce-facturacion/tests/substitution-numbering-smoke.php
 * In-memory doubles only: no WordPress bootstrap, database or network.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
define( 'ABSPATH', __DIR__ . '/' );

class WP_Error {
    private $code;
    public function __construct( $code = '', $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text ) { return $text; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_textarea_field( $value ) { return $value; }
function do_action() {}
function add_filter() { return true; }
function add_action() { return true; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-25 12:00:00'; }

/** Keeps the RECT sequence and one rectification; ROLLBACK restores the sequence. */
class SNS_DB {
    public $prefix = 'wp_';
    public $insert_id = 0;
    public $sequence = 7;
    public $row = null;
    public $insert_mode = 'ok';
    public $open = false;
    private $saved = null;
    public function prepare( $sql, ...$args ) { return $sql; }
    public function query( $sql ) {
        if ( 'START TRANSACTION' === $sql ) {
            $this->open = true;
            $this->saved = $this->sequence;
        } elseif ( 'ROLLBACK' === $sql ) {
            $this->sequence = $this->saved;
            $this->open = false;
        } elseif ( 'COMMIT' === $sql ) {
            $this->open = false;
        }
        return 0;
    }
    public function get_row( $sql ) { return $this->row; }
    public function insert( $table, $data ) {
        if ( 'fail' === $this->insert_mode ) {
            return false;
        }
        $this->insert_id = 1;
        $this->row = (object) ( $data + array( 'id' => 1 ) );
        if ( 'duplicate' === $this->insert_mode ) {
            $this->row->document_number = 'RECT-OTHER-REQUEST';
            return false;
        }
        return 1;
    }
    public function update( $table, $data, $where ) {
        foreach ( $data as $key => $value ) {
            $this->row->$key = $value;
        }
        return 1;
    }
}
class SEO_Facturas_Documents {
    const TYPE_INVOICE = 'invoice';
    const TYPE_RECTIFICATION = 'rectification';
    public static $locked = true;
    public static function get( $id ) {
        return (object) array( 'id' => 5, 'order_id' => 10, 'document_type' => 'invoice', 'status' => 'issued', 'document_number' => 'FAC-2026-000001', 'issued_at' => '2026-12-20 10:00:00' );
    }
    public static function decode_snapshot( $original ) {
        return array(
            'document' => array( 'number' => 'FAC-2026-000001' ), 'order' => array( 'id' => 10 ), 'seller' => array(), 'billing' => array(),
            'items' => array( array( 'name' => 'Product', 'quantity' => 1, 'total' => 100.0, 'total_tax' => 21.0, 'tax_class' => '' ) ),
            'totals' => array( 'base_total' => 100.0, 'total_tax' => 21.0, 'total' => 121.0 ),
        );
    }
    public static function ensure_sequence( $type ) {}
    public static function lock_sequence( $type ) { return self::$locked; }
    public static function reserve_number( $type ) {
        global $wpdb;
        $wpdb->sequence++;
        return array( 'number' => 'RECT-2026-' . $wpdb->sequence, 'issued_at' => '2026-12-25 12:00:00' );
    }
}
class SEO_Facturas_PDF {
    public static $mode = 'ok';
    public static $number = '';
    public static function render_html( $snapshot ) {
        self::$number = $snapshot['document']['number'];
        if ( 'throw' === self::$mode ) {
            throw new RuntimeException( 'render' );
        }
        return 'fail' === self::$mode ? new WP_Error( 'render' ) : '<html></html>';
    }
    public static function create_pdf() { return array( 'path' => __FILE__, 'hash' => 'x' ); }
}
require dirname( __DIR__ ) . '/includes/class-seo-facturas-rectifications.php';

$failures = 0;
$check = static function ( $condition, $message ) use ( &$failures ) {
    if ( ! $condition ) {
        $failures++;
        fwrite( STDERR, 'FAIL substitution numbering: ' . $message . PHP_EOL );
    }
};
$run = static function ( $insert_mode = 'ok', $pdf_mode = 'ok', $locked = true ) {
    global $wpdb;
    $wpdb = new SNS_DB();
    $wpdb->insert_mode = $insert_mode;
    SEO_Facturas_PDF::$mode = $pdf_mode;
    SEO_Facturas_Documents::$locked = $locked;
    try {
        return SEO_Facturas_Rectifications::issue( 5, 10, 'Wrong VAT rate on the original invoice' );
    } catch ( RuntimeException $e ) {
        return 'thrown';
    }
};

$issued = $run();
$check( is_object( $issued ) && ! is_wp_error( $issued ) && 'issued' === $issued->status && 'RECT-2026-8' === $issued->document_number && 8 === $wpdb->sequence && ! $wpdb->open, 'A valid substitution takes the next number and closes the transaction' );
$stored = json_decode( $issued->snapshot, true );
$check( 'RECT-2026-8' === $stored['document']['number'] && 'RECT-2026-8' === SEO_Facturas_PDF::$number && 110.0 === (float) $stored['totals']['base_total'] && 11.0 === (float) $stored['totals']['total_tax'], 'The snapshot and the document carry the reserved number and the corrected amounts' );
$failed = $run( 'fail' );
$check( is_wp_error( $failed ) && 'sf_rectification_save' === $failed->get_error_code() && 7 === $wpdb->sequence && ! $wpdb->open, 'A failed insert releases the number' );
$failed = $run( 'ok', 'fail' );
$check( is_wp_error( $failed ) && null === $wpdb->row && 7 === $wpdb->sequence && ! $wpdb->open, 'A rendering failure releases the number' );
$failed = $run( 'ok', 'throw' );
$check( 'thrown' === $failed && 7 === $wpdb->sequence && ! $wpdb->open, 'An exception releases the number, closes the transaction and is rethrown' );
$existing = $run( 'duplicate' );
$check( is_object( $existing ) && ! is_wp_error( $existing ) && 'RECT-OTHER-REQUEST' === $existing->document_number && 7 === $wpdb->sequence && ! $wpdb->open, 'A simultaneous substitution returns the existing document and releases the number' );
$failed = $run( 'ok', 'ok', false );
$check( is_wp_error( $failed ) && null === $wpdb->row && 7 === $wpdb->sequence && ! $wpdb->open, 'Without the sequence lock nothing is issued' );

if ( $failures ) {
    exit( 1 );
}
echo "TaxoCommerce Billing substitution numbering smoke: PASS\n";
