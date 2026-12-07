<?php
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}
require_once dirname( __DIR__ ) . '/includes/class-tcsup-url-sync.php';
require_once dirname( __DIR__ ) . '/includes/class-tcsup-stock-adapter.php';
function tcsup_url_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL URL sync: $message\n" );
		exit( 1 );
	}
}
$row = array( 'sku' => 'ABC-1', 'nombre' => 'Edited title' );
$html = '<script type="application/ld+json">{"@graph":[{"@type":"Product","sku":"ABC-1","name":"Different title","offers":{"price":"19.95","priceCurrency":"EUR","availability":"https://schema.org/InStock"}}]}</script>';
$found = TCSUP_URL_Sync::observation( $html, $row );
tcsup_url_assert( 'matched' === $found['identity'] && '19.95' === $found['price'] && 'EUR' === $found['currency'] && 'InStock' === $found['stock'], 'structured product independent of title' );
$wrong = TCSUP_URL_Sync::observation( $html, array( 'sku' => 'OTHER' ) );
tcsup_url_assert( 'unverified' === $wrong['identity'], 'different reference never verified' );
$empty = TCSUP_URL_Sync::observation( 'Access denied', $row );
tcsup_url_assert( '' === $empty['stock'] && '' === $empty['price'], 'blocked or missing data is not out of stock' );
$multiple = '<script type="application/ld+json">[{"@type":"Product","sku":"ABC-1","offers":{"price":1}},{"@type":"Product","sku":"ABC-1","offers":{"price":2}}]</script>';
tcsup_url_assert( 'unverified' === TCSUP_URL_Sync::observation( $multiple, $row )['identity'], 'ambiguous identity' );
$source = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-url-sync.php' );
$job = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-stock-job.php' );
tcsup_url_assert( false === strpos( $source, 'wp_safe_remote_get' ) && false === strpos( $source, 'json_decode(' ) && false !== strpos( $source, 'TCSUP_Stock_Job::observe( $row )' ) && false !== strpos( $job, 'wp_safe_remote_get' ) && false !== strpos( $source, 'check_ajax_referer' ), 'single direct transport, parser and nonce' );
tcsup_url_assert( false === strpos( $source, 'set_regular_price(' ) && false === strpos( $source, 'set_stock_status(' ) && false === strpos( $source, 'set_name(' ), 'observation does not modify WooCommerce commerce or SEO' );
echo "Supplier URL observation smoke passed\n";

$edges = array(
 array('source_id'=>1,'target_id'=>2,'relation_type'=>'cluster_to_primary'),
 array('source_id'=>2,'target_id'=>3,'relation_type'=>'hub_primary_to_hub_secondary'),
 array('source_id'=>3,'target_id'=>4,'relation_type'=>'hub_secondary_to_category'),
 array('source_id'=>3,'target_id'=>5,'relation_type'=>'hub_secondary_to_category'),
);
tcsup_url_assert( array(4,5) === TCSUP_URL_Sync::category_ids($edges,1,2,3,0), 'combined hierarchy');
tcsup_url_assert( array(5) === TCSUP_URL_Sync::category_ids($edges,1,0,0,5), 'category intersection');
tcsup_url_assert( array() === TCSUP_URL_Sync::category_ids($edges,1,0,0,9), 'incompatible category never broadens');
tcsup_url_assert( array(5) === TCSUP_URL_Sync::category_ids(array(),0,0,0,5), 'standalone native category');
tcsup_url_assert( null === TCSUP_URL_Sync::category_ids(array(),0,0,0,0), 'unfiltered inventory');

$js = file_get_contents( dirname( __DIR__ ) . '/assets/url-sync.js' );
tcsup_url_assert( strpos( $source, 'if ( $resolve ) {' ) < strpos( $source, 'TCSUP_Stock_Job::observe( $row )' ), 'local resolution precedes network call' );
$stock_admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-stock-admin.php' );
tcsup_url_assert( 1 === substr_count( $stock_admin, 'TCSUP_URL_Sync::render_filters(' ) && strpos( $stock_admin, 'TCSUP_URL_Sync::render_filters(' ) < strpos( $stock_admin, 'TCSUP_Indexed_Stock::render();' ), 'single shared filters before all source controls' );
tcsup_url_assert( false !== strpos( $stock_admin, 'value="preview"' ) && false !== strpos( $stock_admin, 'value="start"' ) && false === strpos( $js, 'while (!stopped) {' ), 'persistent read-only and update modes replace the browser scan' );
tcsup_url_assert( false !== strpos( $js, "mode:'resolve'" ) && false !== strpos( $js, "rows.length > 5" ), 'same filters and bounded reference count' );
tcsup_url_assert( false !== strpos( $js, "sku:value('sku')" ) && false !== strpos( $js, 'row.market' ), 'SKU and per-row market carried to search' );

$admin_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-admin.php' );
$plan_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcsup-catalog-automation.php' );
$import_start = strpos( $admin_source, 'private static function render_import()' );
$import_end = strpos( $admin_source, 'private static function template_for_state(', $import_start );
$import_source = substr( $admin_source, $import_start, $import_end - $import_start );
tcsup_url_assert( 1 === substr_count( $admin_source, 'TCSUP_Catalog_Automation::render();' ) && preg_match( "/case 'sync':\\s*TCSUP_Catalog_Automation::render\\(\\);\\s*TCSUP_URL_Sync::render\\(\\);/", $admin_source ), 'one plan manager in synchronization only' );
tcsup_url_assert( false === strpos( $import_source, 'TCSUP_Catalog_Automation' ) && false !== strpos( $import_source, 'tcsup_analyze_csv' ) && false !== strpos( $import_source, "self::tab_url( 'sync' )" ), 'CSV import remains manual and links to synchronization' );
tcsup_url_assert( preg_match( "/if \\( 'sync' === self::active_tab\\(\\) \\) \\{\\s*wp_enqueue_script\\( 'tcsup-catalog-preferences'/", $admin_source ) && false === strpos( $plan_source, 'tab=import' ) && false !== strpos( $plan_source, 'tab=sync' ), 'plan actions and supplier-picker asset stay on the same tab' );
tcsup_url_assert( 1 === substr_count( $stock_admin, 'id="tcsup-stock-progress"' ) && false !== strpos( $plan_source, 'href="#tcsup-stock-progress"' ) && false === strpos( $plan_source, "array_reverse( \$state['cycles']" ) && false !== strpos( $stock_admin, "array_reverse( \$state['cycles']" ), 'single progress and cycle history' );
tcsup_url_assert( false !== strpos( $stock_admin, "price_counts" ) && false !== strpos( $stock_admin, "discovery" ) && false !== strpos( $plan_source, 'tcsup_catalog_report' ) && false !== strpos( $stock_admin, 'download_diagnostics' ), 'preserve price/discovery counters and both distinct diagnostic exports' );
echo "Supplier unified synchronization screen smoke passed\n";
