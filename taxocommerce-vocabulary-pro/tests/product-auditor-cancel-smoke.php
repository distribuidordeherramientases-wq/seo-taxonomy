<?php
/**
 * Standalone regression test for the compact Product Auditor controls.
 * Run: php taxocommerce-vocabulary-pro/tests/product-auditor-cancel-smoke.php
 */

define( 'ABSPATH', __DIR__ );
function __( $text, $domain = '' ) { return $text; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function absint( $value ) { return abs( (int) $value ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function wp_nonce_field( $action ) { echo '<input name="_wpnonce" value="' . esc_attr( $action ) . '">'; }
function get_terms( $args ) { return array(); }
function is_wp_error( $value ) { return false; }
function selected( $value, $expected, $echo = true ) { return (string) $value === (string) $expected ? ' selected="selected"' : ''; }
function disabled( $value, $expected, $echo = true ) { return $value === $expected ? ' disabled="disabled"' : ''; }

class TCV_Classifier_Batch {
    public static $job = array();
    public static function status() { return self::$job; }
}
class TCV_Pro_Product_Queue {
    public static function settings( $filters ) { return array( 'order' => 'id', 'block' => 50 ); }
}

require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-local-enrichment.php';

function check_controls( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, $message . PHP_EOL );
        exit( 1 );
    }
}

$render = new ReflectionMethod( 'TCV_Local_Enrichment', 'render_compact_products' );
$render->setAccessible( true );
foreach ( array( 'running', 'paused', 'completed', 'cancelled' ) as $status ) {
    foreach ( array( false, true ) as $local ) {
        TCV_Classifier_Batch::$job = array(
            'id' => 'run-fixture',
            'status' => $status,
            'processed' => 4,
            'total' => 10,
            'local_actions' => $local ? array( 'attributes' ) : array(),
        );
        ob_start();
        $render->invoke( null, array(), false, 2 );
        $html = ob_get_clean();
        $active = in_array( $status, array( 'running', 'paused' ), true );
        check_controls( ( false !== strpos( $html, 'value="cancel"' ) ) === $active, 'Cancel must follow active status: ' . $status );
        check_controls( false !== strpos( $html, 'name="expected_run" value="run-fixture"' ), 'Cancellation must be bound to the displayed run.' );
        check_controls( ( false !== strpos( $html, 'value="start_audit"  disabled="disabled"' ) ) === $active, 'The launch button must be locked only during active work.' );
        check_controls( ( false !== strpos( $html, '4/10' ) ) === $active, 'Active work must show progress.' );
        check_controls( false !== strpos( $html, 'name="_wpnonce" value="tcv_classifier_job"' ), 'The existing POST nonce must remain.' );
    }
}
echo "Product Auditor cancellation controls OK\n";
