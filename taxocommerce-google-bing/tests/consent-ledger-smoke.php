<?php
/** Offline ledger contract. Run: php tests/consent-ledger-smoke.php */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

final class Ledger_Response extends RuntimeException {
    public $success;
    public $status;
    public $data;
    public function __construct( $success, $status, $data ) {
        parent::__construct( 'JSON response' );
        $this->success = $success;
        $this->status = $status;
        $this->data = $data;
    }
}
function wp_send_json_success( $data ) { throw new Ledger_Response( true, 200, $data ); }
function wp_send_json_error( $data, $status ) { throw new Ledger_Response( false, $status, $data ); }
function check_ajax_referer( $action, $key ) {
    if ( 'valid' !== ( $_POST[ $key ] ?? '' ) ) { wp_send_json_error( array(), 403 ); }
}
function get_option( $key, $default = false ) { return $GLOBALS['opts'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['opts'][ $key ] = $value; }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function esc_sql( $value ) { return $value; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function current_time( $type, $gmt ) { return '2026-12-08 10:00:00'; }
function ledger_assert( $value, $why ) {
    if ( ! $value ) { throw new RuntimeException( $why ); }
}

final class TaxoCommerce_Insights_Consent {
    public static $manifest_error = false;
    public static function settings() {
        return array( 'revision' => 1, 'texts' => array( 'es' => 'Fixture' ), 'cookie_policy_url' => 'https://shop.test/cookies' );
    }
    public static function active() { return true; }
    public static function language() { return 'es'; }
    public static function confirmed_tracking_manifest( $choices ) {
        if ( self::$manifest_error ) { throw new RuntimeException( 'fixture provider error' ); }
        ledger_assert( 3 === count( $GLOBALS['wpdb']->rows[ $_POST['decision_id'] ] ), 'manifest called before durable evidence' );
        return 'accepted' === $choices['statistics'] ? array( 'ga4' => array( 'G-ABC123456' ) ) : array();
    }
}

final class Ledger_DB_Fixture {
    public $prefix = 'wp_';
    public $rows = array();
    public $fail = false;
    public function prepare( $sql, ...$args ) {
        return array( $sql, 1 === count( $args ) && is_array( $args[0] ) ? $args[0] : $args );
    }
    public function query( $prepared ) {
        list( $sql, $args ) = $prepared;
        ledger_assert( false !== strpos( $sql, 'ON DUPLICATE KEY UPDATE id=id' ), 'insert must be idempotent' );
        ledger_assert( 27 === count( $args ), 'one statement must contain all three evidence rows' );
        if ( $this->fail ) { return false; }
        $count = 0;
        foreach ( array_chunk( $args, 9 ) as $row ) {
            list( $subject, $purpose, $decision, $locale, $revision, $hash, $source, $id, $date ) = $row;
            if ( ! isset( $this->rows[ $id ][ $purpose ] ) ) {
                $this->rows[ $id ][ $purpose ] = array( 'subject_hash' => $subject, 'purpose' => $purpose,
                    'decision' => $decision, 'legal_revision' => $revision, 'legal_hash' => $hash, 'erased_at' => null );
                $count++;
            }
        }
        return $count;
    }
    public function get_results( $prepared, $format ) {
        list( $sql, $args ) = $prepared;
        ledger_assert( false !== strpos( $sql, 'WHERE decision_id = %s' ), 'evidence lookup must be scoped' );
        return array_values( $this->rows[ $args[0] ] ?? array() );
    }
}

require dirname( __DIR__ ) . '/includes/class-taxocommerce-insights-consent-ledger.php';
$GLOBALS['opts'] = array(
    TaxoCommerce_Insights_Consent_Ledger::SCHEMA => '2',
    TaxoCommerce_Insights_Consent_Ledger::SECRET => str_repeat( 's', 64 ),
);
$GLOBALS['wpdb'] = new Ledger_DB_Fixture();
$_COOKIE['tci_consent_evidence'] = str_repeat( 'a', 64 );
function invoke_ledger( $id, $overrides = array() ) {
    $_POST = array_merge( array( 'nonce' => 'valid', 'revision' => '1', 'decision_id' => $id,
        'statistics' => '1', 'marketing' => '0', 'preferences' => '0' ), $overrides );
    try { TaxoCommerce_Insights_Consent_Ledger::record(); }
    catch ( Ledger_Response $response ) { return $response; }
    throw new RuntimeException( 'No JSON response' );
}
$id = str_repeat( 'b', 32 );
$r = invoke_ledger( $id );
ledger_assert( $r->success && $id === $r->data['decision_id'] && 3 === count( $GLOBALS['wpdb']->rows[ $id ] ), 'initial decision failed' );
$first = $GLOBALS['wpdb']->rows[ $id ];
$r = invoke_ledger( $id );
ledger_assert( $r->success && $first === $GLOBALS['wpdb']->rows[ $id ], 'duplicate retry changed historical evidence' );
$r = invoke_ledger( $id, array( 'statistics' => '0' ) );
ledger_assert( 409 === $r->status && $first === $GLOBALS['wpdb']->rows[ $id ], 'conflicting replay must fail without overwriting' );
ledger_assert( 400 === invoke_ledger( 'invalid' )->status, 'malformed decision ID accepted' );
ledger_assert( 400 === invoke_ledger( str_repeat( 'c', 32 ), array( 'statistics' => 'yes' ) )->status, 'malformed choice accepted' );
ledger_assert( 409 === invoke_ledger( str_repeat( 'c', 32 ), array( 'revision' => '2' ) )->status, 'stale legal revision accepted' );
ledger_assert( 403 === invoke_ledger( str_repeat( 'c', 32 ), array( 'nonce' => 'invalid' ) )->status, 'invalid nonce accepted' );
$GLOBALS['wpdb']->fail = true;
ledger_assert( 500 === invoke_ledger( str_repeat( 'c', 32 ) )->status, 'DB failure acknowledged' );
$GLOBALS['wpdb']->fail = false;
TaxoCommerce_Insights_Consent::$manifest_error = true;
$r = invoke_ledger( str_repeat( 'c', 32 ) );
ledger_assert( $r->success && empty( $r->data['tracking'] ), 'optional manifest error blocked durable evidence' );
TaxoCommerce_Insights_Consent::$manifest_error = false;
$GLOBALS['wpdb']->rows[ $id ]['statistics']['erased_at'] = '2026-12-08 10:01:00';
ledger_assert( 409 === invoke_ledger( $id )->status, 'erased evidence reused' );
echo "Consent ledger contract: 10 scenarios passed.\n";
