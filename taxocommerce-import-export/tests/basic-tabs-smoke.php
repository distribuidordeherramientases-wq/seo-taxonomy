<?php
/**
 * Verify the real admin routing and basic CSV renderers without a WordPress database.
 */
if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['allowed'] = true;
$GLOBALS['state'] = false;
$GLOBALS['reads'] = 0;
function __( $text, $domain = '' ) { return $text; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function esc_html__( $text, $domain = '' ) { return esc_html( $text ); }
function esc_html_e( $text, $domain = '' ) { echo esc_html( $text ); }
function esc_attr_e( $text, $domain = '' ) { echo esc_attr( $text ); }
function esc_js( $value ) { return addslashes( (string) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) { return $value; }
function absint( $value ) { return abs( (int) $value ); }
function current_user_can( $cap ) { return $GLOBALS['allowed']; }
function apply_filters( $name, $value ) { return $value; }
function wp_die( $message ) { throw new RuntimeException( $message ); }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function wp_create_nonce( $action ) { return 'nonce-' . $action; }
function wp_nonce_field( $action, $name = '_wpnonce' ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">'; }
function submit_button( $text, $type, $name, $wrap ) { echo '<button type="submit">' . esc_html( $text ) . '</button>'; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function get_current_user_id() { return 7; }
function get_transient( $key ) { ++$GLOBALS['reads']; return $GLOBALS['state']; }

require dirname( __DIR__ ) . '/includes/class-taxocommerce-import-export-basic.php';
require dirname( __DIR__ ) . '/includes/class-taxocommerce-import-export.php';

class TaxoCommerce_Import_Export_Manual {
	public static function render() { echo 'manual-rendered'; }
}
class TaxoCommerce_Import_Export_Auto_Test {
	public static function render() { echo 'autocheck-rendered'; }
}

$plugin = TaxoCommerce_Import_Export::instance();
$basic = new TaxoCommerce_Import_Export_Basic();
$fixtures = array(
	'basic'    => $basic,
	'exporter' => new class {
		public function render() { echo 'advanced-export-rendered'; }
	},
	'batch'    => new class {
		public function render() { echo 'batch-import-rendered'; }
	},
);
foreach ( $fixtures as $key => $object ) {
	$property = new ReflectionProperty( TaxoCommerce_Import_Export::class, $key );
	$property->setAccessible( true );
	$property->setValue( $plugin, $object );
}
function check_tabs( $condition, $why ) {
	if ( ! $condition ) {
		throw new RuntimeException( $why );
	}
}
function render_tab( $plugin, $tab, $args = array() ) {
	$_GET = array_merge( array( 'page' => 'taxocommerce-import-export' ), $args );
	if ( null !== $tab ) {
		$_GET['tc_ie_tab'] = $tab;
	}
	ob_start();
	try {
		$plugin->render_page();
		return ob_get_contents();
	} finally {
		ob_end_clean();
	}
}
$export_markers = array(
	'name="action" value="tc_ie_basic_export"',
	'id="tc-ie-basic-export-type"',
	'name="fields[product][]" value="featured_image"',
	'nonce-tc_ie_basic_export',
	'var exportSelect=',
	'advanced-export-rendered',
	'name="action" value="taxocommerce_import_export_media_export"',
);
$import_markers = array(
	'Importar CSV asignando columnas',
	'name="action" value="taxocommerce_import_export_media_import"',
	'var form=document.getElementById(\'tc-ie-basic-map-form\')',
);
foreach ( array( 'export', null, 'invalid' ) as $tab ) {
	$html = render_tab( $plugin, $tab, array( 'tc_ie_basic_token' => 'some-token' ) );
	foreach ( $export_markers as $marker ) {
		check_tabs( 1 === substr_count( $html, $marker ), 'Export route must expose exactly one ' . $marker );
	}
	foreach ( $import_markers as $marker ) {
		check_tabs( false === strpos( $html, $marker ), 'No import controls or script on Export route: ' . $marker );
	}
	check_tabs( false === strpos( $html, 'name="action" value="tc_ie_basic_upload"' ), 'No upload form on Export route' );
}
check_tabs( 0 === $GLOBALS['reads'], 'Export tab never loads private import transient' );

$html = render_tab( $plugin, 'individual' );
foreach ( $export_markers as $marker ) {
	check_tabs( false === strpos( $html, $marker ), 'No export controls or script on Individual route: ' . $marker );
}
foreach ( $import_markers as $marker ) {
	check_tabs( 1 === substr_count( $html, $marker ), 'Individual route retains ' . $marker );
}
check_tabs( false !== strpos( $html, 'name="action" value="tc_ie_basic_upload"' ), 'Individual retains native file upload' );
check_tabs( false !== strpos( $html, 'nonce-tc_ie_basic_upload' ), 'Individual retains upload nonce' );
check_tabs( false === strpos( $html, 'Importación y exportación básica de WordPress y WooCommerce' ), 'No misleading mixed heading' );

$GLOBALS['state'] = array(
	'filename' => 'example.csv',
	'headers' => array( 'SKU', 'Images' ),
	'sample' => array( array( 'SERVICE-1', 'https://example.test/uploads/sample.jpg' ) ),
);
$html = render_tab( $plugin, 'individual', array( 'tc_ie_basic_token' => 'example-token' ) );
check_tabs( 1 === $GLOBALS['reads'], 'Only the individual route loads the private mapping state' );
check_tabs( false !== strpos( $html, 'example.csv' ) && false !== strpos( $html, 'id="tc-ie-basic-map-form"' ), 'Uploaded CSV mapping retained' );
check_tabs( false !== strpos( $html, 'name="mapping[0]"' ) && false !== strpos( $html, 'name="mapping[1]"' ), 'Mapping of SKU and image columns retained' );
check_tabs( false !== strpos( $html, 'images:\'featured_image\'' ), 'WooCommerce image-column alias retained' );
check_tabs( false !== strpos( $html, 'nonce-tc_ie_basic_step' ) && false !== strpos( $html, "payload.append('action','tc_ie_basic_step')" ), 'AJAX import step and nonce retained' );
check_tabs( false !== strpos( $html, '<option value="update">' ), 'Update-only mode retained' );
foreach ( $export_markers as $marker ) {
	check_tabs( false === strpos( $html, $marker ), 'Loaded CSV must not reintroduce export UI: ' . $marker );
}

foreach ( array( 'batch' => 'batch-import-rendered', 'manual' => 'manual-rendered', 'auto-test' => 'autocheck-rendered' ) as $tab => $marker ) {
	$html = render_tab( $plugin, $tab );
	check_tabs( false !== strpos( $html, $marker ), 'Existing ' . $tab . ' route retained' );
	check_tabs( false === strpos( $html, 'id="tc-ie-basic-export-type"' ) && false === strpos( $html, 'Importar CSV asignando columnas' ), 'No basic CSV card on ' . $tab );
}
$GLOBALS['allowed'] = false;
foreach ( array( 'export', 'individual' ) as $tab ) {
	try {
		render_tab( $plugin, $tab );
		throw new LogicException( 'Unauthorized render accepted' );
	} catch ( RuntimeException $error ) {
		check_tabs( false !== strpos( $error->getMessage(), 'permisos' ), 'Permission gate retained' );
	}
}
echo "PASS: tab isolation, field selector, mapping/upload/AJAX, Media, navigation, permissions.\n";
