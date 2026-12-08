<?php
/**
 * Isolated regression through the real invoice save and settlement handlers.
 * All database writes and WordPress calls use local test doubles.
 */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
function __( $message, $domain = '' ) { return $message; }
function add_action( ...$args ) {}
function add_filter( ...$args ) {}
function register_activation_hook( ...$args ) {}
function register_deactivation_hook( ...$args ) {}
function plugin_dir_path( $path ) { return dirname( $path ) . '/'; }
function current_user_can( $cap ) { return 'manage_woocommerce' === $cap; }
function check_admin_referer( $action ) { if ( 'tca_action' !== $action ) throw new Exception( 'Bad nonce action' ); }
function wp_unslash( $value ) { return $value; }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_parse_args( $args, $defaults ) { return array_merge( $defaults, (array) $args ); }
function get_option( $key, $default = false ) { return $default; }
function current_time( $format ) { return 'mysql' === $format ? '2026-12-08 10:00:00' : '2026-12-08'; }
function absint( $value ) { return abs( (int) $value ); }
function wp_generate_uuid4() { static $id = 0; return sprintf( '%08x-0000-4000-8000-000000000001', ++$id ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
class TCA_Test_Redirect extends RuntimeException {}
function wp_safe_redirect( $url ) { throw new TCA_Test_Redirect( $url ); }
class WP_Error {
    public $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
require dirname( __DIR__ ) . '/taxocommerce-accounting.php';

class TCA_Credit_DB {
    public $prefix = 'wp_';
    public $insert_id = 1;
    public $entries = array();
    public $movements = array();
    public $links = array();
    public $transactions = array();
    public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
    public function query( $sql ) { $this->transactions[] = $sql; return 1; }
    public function get_row( $query ) {
        list( $sql, $args ) = $query;
        if ( tca_table() === $args[0] ) return isset( $this->entries[ $args[1] ] ) ? (object) $this->entries[ $args[1] ] : null;
        if ( TCA_Treasury::accounts_table() === $args[0] && 7 === $args[1] ) return (object) array( 'kind' => 'bank', 'opened_on' => '2026-01-01' );
        return null;
    }
    public function get_var( $query ) {
        list( $sql, $args ) = $query;
        if ( false !== strpos( $sql, 'request_key = %s' ) ) {
            foreach ( $this->links as $id => $link ) if ( $link['request_key'] === $args[1] ) return $id;
            return null;
        }
        if ( false !== strpos( $sql, 'SUM(m.amount)' ) ) {
            $sum = 0;
            foreach ( $this->links as $link ) if ( $link['entry_id'] === $args[2] ) $sum += $this->movements[ $link['movement_id'] ]['amount'];
            return $sum;
        }
        return null;
    }
    public function insert( $table, $data, $format = null ) {
        $id = ++$this->insert_id;
        if ( tca_table() === $table ) $this->entries[ $id ] = $data;
        elseif ( TCA_Treasury::movements_table() === $table ) $this->movements[ $id ] = $data;
        elseif ( TCA_Settlements::table() === $table ) $this->links[ $id ] = $data;
        else throw new Exception( 'Unexpected write' );
        return 1;
    }
    public function get_results( $query ) {
        list( $sql, $args ) = $query;
        if ( false === strpos( $sql, 'SUM(amount_base)' ) ) throw new Exception( 'Unexpected summary query' );
        $groups = array();
        foreach ( $this->entries as $entry ) {
            if ( $entry['fiscal_date'] < $args[1] || $entry['fiscal_date'] > $args[2] ) continue;
            $groups[] = (object) array_merge( $entry, array( 'period' => substr( $entry['fiscal_date'], 0, 7 ), 'entry_count' => 1,
                'deductible_tax' => $entry['amount_tax'] * $entry['deductible_pct'] / 100 ) );
        }
        return $groups;
    }
}
function credit_assert( $ok, $name ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $name . PHP_EOL );
        exit( 1 );
    }
}
function submit_credit( $overrides = array() ) {
    $_POST = array_merge( array(
        'operation' => 'save', 'kind' => 'expense', 'fiscal_date' => '2026-12-07',
        'document_no' => 'CREDIT-01', 'party' => 'Supplier fixture', 'tax_id' => 'TEST',
        'concept' => 'Credit of INV-01', 'amount_base' => '-3.47', 'amount_tax' => '-0.73',
        'deductible_pct' => '100', 'treatment' => 'review', 'notes' => 'Original INV-01',
        'tca_payment_confirmed' => '', 'tca_payment_amount' => '-4.20',
    ), $overrides );
    try { tca_handle(); } catch ( TCA_Test_Redirect $redirect ) {
        parse_str( parse_url( $redirect->getMessage(), PHP_URL_QUERY ), $query );
        return $query['notice'];
    }
    throw new Exception( 'No result' );
}
$GLOBALS['wpdb'] = new TCA_Credit_DB();
$db = $GLOBALS['wpdb'];
$original = array( 'kind' => 'expense', 'status' => 'validated', 'treatment' => 'domestic', 'fiscal_date' => '2026-09-21', 'document_no' => 'INV-01',
    'amount_base' => 20.0, 'amount_tax' => 4.20, 'amount_total' => 24.20, 'deductible_pct' => 100 );
$db->entries[1] = $original;
credit_assert( 'saved' === submit_credit(), 'negative supplier invoice saved through actual handler' );
credit_assert( 2 === count( $db->entries ) && $original === $db->entries[1], 'original untouched and separate credit created' );
$credit = $db->entries[2];
credit_assert( 'draft' === $credit['status'] && 'review' === $credit['treatment'] && -3.47 === $credit['amount_base'] && -0.73 === $credit['amount_tax'] && -4.20 === $credit['amount_total'], 'signed fiscal draft and total' );
credit_assert( ! $db->movements, 'unconfirmed refund never creates cash movement even with posted amount' );
credit_assert( 'invalid' === submit_credit( array( 'amount_tax' => '0.73' ) ), 'mixed signs blocked in actual handler' );
credit_assert( 'invalid' === submit_credit( array( 'kind' => 'asset' ) ), 'negative fixed asset blocked' );
credit_assert( 'invalid' === submit_credit( array( 'deductible_pct' => '101' ) ), 'deduction bounds preserved' );
credit_assert( 2 === count( $db->entries ), 'invalid entries never written' );
$key = '00000000-0000-4000-8000-000000000001';
credit_assert( is_wp_error( TCA_Settlements::settle( 2, 7, '2026-12-08', '-4.20', $key ) ), 'bank amount is a positive magnitude' );
credit_assert( true === TCA_Settlements::settle( 2, 7, '2026-12-08', '4.20', $key ), 'actual refund registered' );
$movement = reset( $db->movements );
credit_assert( 4.20 === $movement['amount'] && 'in' === $movement['direction'] && 'CREDIT-01' === $movement['reference'], 'refund is positive money in, linked to credit' );
credit_assert( 0.0 === TCA_Settlements::outstanding( -4.20, TCA_Settlements::sum( 2 ) ), 'credit fully settled' );
credit_assert( true === TCA_Settlements::settle( 2, 7, '2026-12-08', '4.20', $key ) && 1 === count( $db->movements ), 'same request cannot duplicate movement' );
credit_assert( is_wp_error( TCA_Settlements::settle( 2, 7, '2026-12-08', '0.01', '10000000-0000-4000-8000-000000000001' ) ), 'settlement cannot exceed actual credit' );
credit_assert( 'saved' === submit_credit( array( 'kind' => 'purchase', 'document_no' => 'CREDIT-02', 'tca_payment_confirmed' => '1', 'tca_payment_amount' => '4.20', 'tca_payment_date' => '2026-12-08', 'tca_payment_account_id' => '7', 'tca_payment_key' => '20000000-0000-4000-8000-000000000001' ) ), 'explicit confirmation on new credit uses same incoming settlement' );
credit_assert( 2 === count( $db->movements ) && 'in' === end( $db->movements )['direction'], 'confirmed purchase refund is money in' );
$draft_summary = TCA_Hacienda::vat_summary( 2026, 4 );
credit_assert( 0.0 === $draft_summary[0]['purchases'] && 0.0 === $draft_summary[0]['deductible_input_vat'], 'unreviewed credits do not affect fiscal totals' );
$db->entries[2]['status'] = 'validated';
$db->entries[2]['treatment'] = 'domestic';
$summary = TCA_Hacienda::vat_summary( 2026, 4 );
credit_assert( -4.20 === $summary[0]['purchases'] && -3.47 === $summary[0]['purchases_base'] && -0.73 === $summary[0]['deductible_input_vat'], 'validated credit reduces purchases and deductible VAT in its own period' );
credit_assert( $original === $db->entries[1], 'original invoice remains unchanged throughout' );
credit_assert( 'out' === TCA_Settlements::direction( 'refund', -4.20 ) && 'out' === TCA_Settlements::direction( 'expense', 4.20 ) && 'in' === TCA_Settlements::direction( 'sale', 4.20 ), 'prior cash directions preserved' );
echo "Accounting supplier credit save, original preservation, signed VAT and incoming refund: PASS\n";
