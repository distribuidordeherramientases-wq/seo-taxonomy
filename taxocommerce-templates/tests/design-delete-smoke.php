<?php
/** Isolated regression for deleting an inactive design, without WordPress or a database. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ );
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function __( $message, $domain = '' ) { return $message; }
function get_option( $key, $default = false ) { return $GLOBALS['tct_test_options'][ $key ] ?? $default; }
function delete_option( $key ) { unset( $GLOBALS['tct_test_options'][ $key ] ); return true; }
final class TCT_Header_Publication {
    public static $reject = false;
    public static function compare_and_swap( $key, $previous, $next ) {
        if ( self::$reject || get_option( $key ) !== $previous ) { return false; }
        $GLOBALS['tct_test_options'][ $key ] = $next;
        return true;
    }
}
require_once __DIR__ . '/../includes/class-tct-designs.php';
require_once __DIR__ . '/../includes/class-taxocommerce-templates-body-editor.php';
require_once __DIR__ . '/../includes/class-tct-body-publication.php';
function tct_test_check( $result, $message ) {
    if ( ! $result ) { throw new RuntimeException( $message ); }
}
$draft = array( 'id' => 'draft', 'active' => false, 'countries' => array( 'ES' ), 'file' => 'template-product.php' );
$active = array( 'id' => 'active', 'active' => true, 'countries' => array( 'ES' ), 'file' => 'template-product.php' );
$draft_option = TaxoCommerce_Templates_Body_Editor::option_key( 'draft', 'FR' );
$publication_option = TCT_Body_Publication::key( $draft, 'ES' );
$other_option = TaxoCommerce_Templates_Body_Editor::option_key( 'active', 'ES' );
$GLOBALS['tct_test_options'] = array(
    TCT_Designs::OPTION => array( 'draft' => $draft, 'active' => $active ),
    $draft_option => array( 'desktop' => array() ),
    $publication_option => array( 'current' => array() ),
    $other_option => array( 'desktop' => array() ),
    'unrelated' => 'preserve',
);
$before = $GLOBALS['tct_test_options'];
tct_test_check( 'tct_design_missing' === TCT_Designs::delete_design( 'unknown' )->get_error_code(), 'Unknown ID must be rejected.' );
tct_test_check( 'tct_design_active' === TCT_Designs::delete_design( 'active' )->get_error_code(), 'Active design must be rejected.' );
tct_test_check( $before === $GLOBALS['tct_test_options'], 'Rejections must not alter storage.' );
TCT_Header_Publication::$reject = true;
tct_test_check( 'tct_design_delete_failed' === TCT_Designs::delete_design( 'draft' )->get_error_code(), 'Concurrent registry changes must be rejected.' );
tct_test_check( $before === $GLOBALS['tct_test_options'], 'Failed registry write must not clean body data.' );
TCT_Header_Publication::$reject = false;
tct_test_check( true === TCT_Designs::delete_design( 'draft' ), 'Inactive design must be deletable.' );
tct_test_check( array( 'active' => $active ) === TCT_Designs::all(), 'Other design must be preserved.' );
tct_test_check( false === get_option( $draft_option ) && false === get_option( $publication_option ), 'All design-specific market data must be removed.' );
tct_test_check( $before[$other_option] === get_option( $other_option ) && 'preserve' === get_option( 'unrelated' ), 'Unrelated options must be preserved.' );
echo "Design deletion smoke test passed.\n";
