<?php
/**
 * Behavioural regression: a failed or simultaneous issue leaves no invoice numbering gap.
 * Run: php taxocommerce-facturacion/tests/invoice-numbering-smoke.php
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
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return strtolower( (string) $value ); }
function apply_filters( $hook, $value ) { return $value; }
function do_action() {}
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function current_time( $type ) { return '2026-12-25 12:00:00'; }
function wp_date( $format, $timestamp = null ) { return '2026'; }
function wp_cache_delete() { return true; }
function add_option( $name, $value ) {
    global $wpdb;
    if ( null !== $wpdb->sequence ) {
        return false;
    }
    $wpdb->sequence = (int) $value;
    return true;
}
function wc_transaction_query( $type = 'start' ) {
    global $wpdb;
    $wpdb->query( array( 'start' => 'START TRANSACTION', 'commit' => 'COMMIT', 'rollback' => 'ROLLBACK' )[ $type ] );
}

class INS_Order {
    public function get_id() { return 10; }
    public function is_paid() { return true; }
    public function get_status() { return 'processing'; }
    public function get_payment_method() { return 'bacs'; }
}
function wc_get_order( $id ) { return new INS_Order(); }

/** Keeps the sequence and one document; ROLLBACK restores the sequence. */
class INS_DB {
    public $prefix = 'wp_';
    public $options = 'wp_options';
    public $insert_id = 0;
    public $last_error = '';
    public $sequence = null;
    public $row = null;
    public $insert_mode = 'ok';
    public $open = false;
    public $locked = true;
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
        } elseif ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
            $this->sequence = null === $this->sequence ? 0 : $this->sequence;
        } elseif ( 0 === strpos( $sql, 'UPDATE' ) ) {
            $this->sequence++;
        }
        return 1;
    }
    public function get_var( $sql ) {
        if ( false !== strpos( $sql, 'FOR UPDATE' ) ) {
            return $this->locked ? 1 : null;
        }
        return false !== strpos( $sql, 'LAST_INSERT_ID' ) ? $this->sequence : ( null === $this->sequence ? null : 1 );
    }
    public function get_row( $sql ) { return $this->row; }
    public function insert( $table, $data ) {
        if ( 'fail' === $this->insert_mode ) {
            return false;
        }
        $this->insert_id = 1;
        $this->row = (object) ( $data + array( 'id' => 1, 'pdf_path' => __FILE__ ) );
        if ( 'duplicate' === $this->insert_mode ) {
            $this->row->document_number = 'FAC-OTHER-REQUEST';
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
class SEO_Facturas_Install { public static function table_name() { return 'wp_documents'; } }
class SEO_Facturas_Settings {
    public static function get( $key, $default = null ) { return 1; }
    public static function padding_for_type( $type ) { return 6; }
    public static function series_for_type( $type ) {
        return array( 'invoice' => 'FAC', 'proforma' => 'PRO', 'quote' => 'PRE', 'rectification' => 'RECT' )[ $type ];
    }
}
class SEO_Facturas_Snapshot {
    public static $fail = false;
    public static function from_order() { return self::$fail ? new WP_Error( 'snapshot' ) : array( 'ok' => 1 ); }
}
class SEO_Facturas_PDF {
    public static $mode = 'ok';
    public static function render_html( $snapshot ) {
        if ( 'throw' === self::$mode ) {
            throw new RuntimeException( 'render' );
        }
        return 'fail' === self::$mode ? new WP_Error( 'render' ) : '<html></html>';
    }
    public static function create_pdf() { return array( 'path' => __FILE__, 'hash' => 'x' ); }
}
require dirname( __DIR__ ) . '/includes/class-seo-facturas-documents.php';

$failures = 0;
$check = static function ( $condition, $message ) use ( &$failures ) {
    if ( ! $condition ) {
        $failures++;
        fwrite( STDERR, 'FAIL invoice numbering: ' . $message . PHP_EOL );
    }
};
$run = static function ( $sequence, $setup = null ) {
    global $wpdb;
    $wpdb = new INS_DB();
    $wpdb->sequence = $sequence;
    SEO_Facturas_Snapshot::$fail = false;
    SEO_Facturas_PDF::$mode = 'ok';
    if ( $setup ) {
        $setup( $wpdb );
    }
    try {
        return SEO_Facturas_Documents::issue_for_order( 10, 'invoice' );
    } catch ( RuntimeException $e ) {
        return 'thrown';
    }
};

$issued = $run( 7 );
$check( ! is_wp_error( $issued ) && 'issued' === $issued->status && 'FAC-2026-000008' === $issued->document_number && 8 === $wpdb->sequence && ! $wpdb->open, 'A valid invoice takes the next number and closes the transaction' );
$issued = $run( null );
$check( ! is_wp_error( $issued ) && 'FAC-2026-000001' === $issued->document_number && 1 === $wpdb->sequence, 'The first document of a series is number 1' );
$failed = $run( 7, static function () { SEO_Facturas_Snapshot::$fail = true; } );
$check( is_wp_error( $failed ) && 7 === $wpdb->sequence && ! $wpdb->open, 'A snapshot failure releases the number' );
$failed = $run( 7, static function () { SEO_Facturas_PDF::$mode = 'fail'; } );
$check( is_wp_error( $failed ) && 7 === $wpdb->sequence && ! $wpdb->open, 'A rendering failure releases the number' );
$failed = $run( 7, static function () { SEO_Facturas_PDF::$mode = 'throw'; } );
$check( 'thrown' === $failed && 7 === $wpdb->sequence && ! $wpdb->open, 'An exception releases the number, closes the transaction and is rethrown' );
$failed = $run( 7, static function ( $db ) { $db->insert_mode = 'fail'; } );
$check( is_wp_error( $failed ) && 'seo_facturas_insert_failed' === $failed->get_error_code() && 7 === $wpdb->sequence && ! $wpdb->open, 'A failed insert releases the number' );
$existing = $run( 7, static function ( $db ) { $db->insert_mode = 'duplicate'; } );
$check( ! is_wp_error( $existing ) && 'FAC-OTHER-REQUEST' === $existing->document_number && 7 === $wpdb->sequence, 'A simultaneous issue returns the existing document and releases the number' );

$failed = $run( 7, static function ( $db ) { $db->locked = false; } );
$check( is_wp_error( $failed ) && null === $wpdb->row && 7 === $wpdb->sequence && ! $wpdb->open, 'Without the sequence lock nothing is issued' );

if ( $failures ) {
    exit( 1 );
}
echo "TaxoCommerce Billing invoice numbering smoke: PASS\n";
