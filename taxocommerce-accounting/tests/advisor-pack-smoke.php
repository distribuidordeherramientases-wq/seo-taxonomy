<?php
/**
 * Territory labels, sale classification, expense gates and quarterly send rules.
 */
define( 'ABSPATH', __DIR__ . '/' );
function __( $value, $domain = '' ) { return $value; }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
function add_action( $hook, $handler ) {}
function tca_test_assert( $ok, $message ) {
    if ( ! $ok ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}
require_once dirname( __DIR__ ) . '/includes/class-tca-hacienda.php';
require_once dirname( __DIR__ ) . '/includes/class-tca-advisor-pack.php';

foreach ( TCA_Advisor_Pack::profiles() as $key => $profile ) {
    tca_test_assert( '' !== $profile['authority'] && '' !== $profile['tax_name'] && '' !== $profile['url'], 'Profile complete: ' . $key );
    $sections = TCA_Advisor_Pack::sections( $key );
    foreach ( $sections as $id => $section ) {
        if ( 'aeat' === $key ) {
            tca_test_assert( 0 === strpos( $section['url'], 'https://sede.agenciatributaria.gob.es/' ), 'AEAT keeps its sede: ' . $id );
        } else {
            tca_test_assert( false === strpos( $section['url'], 'sede.agenciatributaria.gob.es' ), 'Non-AEAT tab must not link to AEAT: ' . $key . ' ' . $id );
        }
    }
    if ( 'aeat' !== $key ) {
        tca_test_assert( ! isset( $sections['303'] ), 'Foral and special territories do not show AEAT model 303: ' . $key );
    }
}

tca_test_assert( 'CANARIAS' === TCA_Advisor_Pack::sale_operation( 'ES', '35001', '', '' ), 'Canarias postcode' );
tca_test_assert( 'CEUTA' === TCA_Advisor_Pack::sale_operation( 'ES', '51001', '', '' ), 'Ceuta postcode' );
tca_test_assert( 'MELILLA' === TCA_Advisor_Pack::sale_operation( 'ES', '52001', '', '' ), 'Melilla postcode' );
tca_test_assert( 'ES_STANDARD' === TCA_Advisor_Pack::sale_operation( 'ES', '28001', '', '' ), 'Peninsula' );
tca_test_assert( 'EU_B2B' === TCA_Advisor_Pack::sale_operation( 'FR', '75001', 'intra_eu_reverse_charge', '' ), 'Intra EU' );
tca_test_assert( 'EU_B2C' === TCA_Advisor_Pack::sale_operation( 'FR', '75001', '', '' ), 'EU consumer' );
tca_test_assert( 'EXPORT' === TCA_Advisor_Pack::sale_operation( 'US', '10001', '', '' ), 'Export' );
tca_test_assert( 'review' === TCA_Advisor_Pack::ledger_treatment( 'CANARIAS', 'domestic' ), 'Canarias is not domestic VAT' );
tca_test_assert( 'intra' === TCA_Advisor_Pack::ledger_treatment( 'EU_B2B', 'domestic' ), 'B2B stays intra' );

$expense = (object) array( 'kind' => 'expense', 'fiscal_date' => '2026-03-15', 'party' => 'Orange', 'amount_base' => 50, 'amount_tax' => 10.5, 'amount_total' => 60.5 );
tca_test_assert( array( 'attachment' ) === TCA_Advisor_Pack::expense_blockers( $expense, false ), 'Expense needs an original' );
tca_test_assert( array() === TCA_Advisor_Pack::expense_blockers( $expense, true ), 'Coherent expense with file can be validated' );
$expense->amount_total = 61;
tca_test_assert( in_array( 'totals', TCA_Advisor_Pack::expense_blockers( $expense, true ), true ), 'Base plus tax must match total' );
$sale = (object) array( 'kind' => 'sale', 'fiscal_date' => '', 'party' => '', 'amount_base' => 1, 'amount_tax' => 0, 'amount_total' => 9 );
tca_test_assert( array() === TCA_Advisor_Pack::expense_blockers( $sale, false ), 'Sales are not blocked by the expense rule' );

tca_test_assert( '' === TCA_Advisor_Pack::due_quarter( '2026-04-02', 1 ), 'Wrong day does not send' );
tca_test_assert( '' === TCA_Advisor_Pack::due_quarter( '2026-05-01', 1 ), 'May is not a quarter close' );
tca_test_assert( '2026-Q1' === TCA_Advisor_Pack::due_quarter( '2026-04-01', 1 ), 'April sends Q1' );
tca_test_assert( '2026-Q4' === TCA_Advisor_Pack::due_quarter( '2027-01-15', 15 ), 'January sends the previous Q4' );
tca_test_assert( array( '2026-01-01', '2026-03-31' ) === TCA_Advisor_Pack::quarter_bounds( '2026-Q1' ), 'Q1 bounds' );
tca_test_assert( TCA_Advisor_Pack::already_sent( '2026-Q1', array( '2026-Q1' ) ), 'Same quarter is not sent twice' );
tca_test_assert( ! TCA_Advisor_Pack::already_sent( '2026-Q2', array( '2026-Q1' ) ), 'Another quarter can still be sent' );
tca_test_assert( false === strpos( file_get_contents( dirname( __DIR__ ) . '/includes/class-tca-advisor-mail.php' ), 'wp-admin' ), 'The mail class does not link to wp-admin' );
echo "TaxoCommerce Accounting advisor pack PASS\n";
