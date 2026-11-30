<?php
/** Offline regression of the actual optional supplier inventory collector. */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
set_error_handler( static function ( $severity, $message, $file, $line ) {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );
function supplier_assert( $ok, $message ) {
    if ( ! $ok ) {
        throw new RuntimeException( 'FAIL supplier: ' . $message );
    }
}
function absint( $value ) { return abs( (int) $value ); }
function esc_sql( $value ) { return $value; }
function wp_timezone() { return new DateTimeZone( 'Europe/Madrid' ); }
function __( $value, $domain = '' ) { return $value; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function number_format_i18n( $value, $decimals = 0 ) { return number_format( (float) $value, $decimals ); }
function wp_remote_get() { throw new RuntimeException( 'Unexpected remote request' ); }
function wp_remote_post() { throw new RuntimeException( 'Unexpected remote request' ); }
function fixture_date( $offset ) {
    return ( new DateTimeImmutable( '@' . ( time() + $offset ) ) )->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
}
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public $last_error = '';
    public $suppressed = false;
    public $exists = true;
    public $fail_probe = false;
    public $fail_totals = false;
    public $fail_rows = false;
    public $reads = array();
    public $totals = array( 'total' => '10', 'providers' => '2', 'linked' => '4' );
    public $rows = array();
    public function suppress_errors( $value ) {
        $old = $this->suppressed;
        $this->suppressed = $value;
        return $old;
    }
    public function esc_like( $value ) { return addcslashes( $value, '_%\\' ); }
    public function prepare( $sql, ...$values ) {
        return array( 'sql' => $sql, 'values' => $values );
    }
    public function get_var( $query ) {
        supplier_assert( $this->suppressed && 'SHOW TABLES LIKE %s' === $query['sql'] && array( $this->esc_like( 'wp_seo_proveedores_productos' ) ) === $query['values'], 'escaped optional table probe' );
        $this->reads[] = 'probe';
        $this->last_error = $this->fail_probe ? 'fixture probe failure' : '';
        return $this->exists && ! $this->fail_probe ? 'wp_seo_proveedores_productos' : null;
    }
    public function get_row( $sql, $format ) {
        supplier_assert( $this->suppressed && false !== strpos( $sql, 'COUNT(*) total, COUNT(DISTINCT proveedor) providers, COUNT(CASE WHEN object_id>0 THEN 1 END) linked' ) && false !== strpos( $sql, 'FROM wp_seo_proveedores_productos' ), 'one existing aggregate for all global counts' );
        $this->reads[] = 'totals';
        $this->last_error = $this->fail_totals ? 'fixture totals failure' : '';
        return $this->fail_totals ? null : $this->totals;
    }
    public function get_results( $query, $format ) {
        supplier_assert( $this->suppressed && false !== strpos( $query['sql'], 'GROUP BY proveedor ORDER BY total DESC, proveedor ASC LIMIT %d' ) && false !== strpos( $query['sql'], 'MAX(ultima_importacion)' ), 'one bounded provider aggregate' );
        supplier_assert( $query['values'][0] >= 5 && $query['values'][0] <= 100, 'existing bound respected' );
        $this->reads[] = 'detail';
        $this->last_error = $this->fail_rows ? 'fixture detail failure' : '';
        return $this->fail_rows ? null : array_slice( $this->rows, 0, $query['values'][0] );
    }
    public function query( $sql ) { throw new RuntimeException( 'Unexpected inventory write' ); }
};
$wpdb = $GLOBALS['wpdb'];
$wpdb->rows = array(
    array( 'proveedor' => '<Supplier A>', 'total'=>'6','linked'=>'4','pending'=>'4','discarded'=>'1','errors'=>'2','with_stock'=>'5','last_import'=>fixture_date(-8*DAY_IN_SECONDS),'last_sync'=>fixture_date(3600) ),
    array( 'proveedor' => 'Supplier B', 'total'=>'4','linked'=>'0','pending'=>'0','discarded'=>'0','errors'=>'0','with_stock'=>'0','last_import'=>null,'last_sync'=>'2026-02-30 12:00:00' ),
);
$root = dirname( __DIR__ );
require $root . '/includes/analysis/analista-fuentes.php';
require $root . '/includes/analysis/analista-contenido.php';
require $root . '/includes/analysis/analista-search-console.php';
$report = taxocommerce_insights_supplier_build( 90 );
supplier_assert( array('probe','totals','detail') === $wpdb->reads && ! $wpdb->suppressed, 'two aggregates plus table probe; restore DB state' );
supplier_assert( 'observed' === $report['state'] && 10 === $report['summary']['total'] && 2 === $report['summary']['providers'] && 4 === $report['summary']['linked_rows'], 'global counts preserve their actual meaning' );
supplier_assert( 'supplier_inventory_snapshot' === $report['kind'] && 90 === $report['requested_period_days'] && false === $report['scope']['requested_period_applies'] && true === $report['scope']['detail_complete'], 'current inventory not a historical interval' );
supplier_assert( 1 === $report['summary']['providers_with_alerts_in_sample'] && array('sync_error_rows','import_older_than_threshold','pending_above_threshold') === $report['rows'][0]['signals'], 'all existing warning rules preserved' );
supplier_assert( 'Europe/Madrid' === $report['scope']['record_timezone'] && $report['rows'][0]['import_observation']['age_seconds'] >= 8*DAY_IN_SECONDS && 'future' === $report['rows'][0]['sync_observation']['state'] && null === $report['rows'][0]['sync_observation']['age_seconds'], 'local timestamps and future date handling' );
supplier_assert( 0 === $report['rows'][1]['with_stock'] && 0 === $report['rows'][1]['linked'] && 'not_observed' === $report['rows'][1]['import_observation']['state'] && 'invalid' === $report['rows'][1]['sync_observation']['state'], 'zeros, missing and invalid timestamps remain distinct' );
$reads = $wpdb->reads;
ob_start();
taxocommerce_insights_supplier_render($report);
$html = ob_get_clean();
supplier_assert( $reads === $wpdb->reads && false !== strpos($html,'&lt;Supplier A&gt;') && false !== strpos($html,'ID vinculados no confirman productos publicados') && false !== strpos($html,'Fecha futura'), 'render only the saved evidence; escape supplier names and explain limitations' );
$legacy = seo_analista_supplier_snapshot(20);
supplier_assert( true === $legacy['available'] && 4 === $legacy['published_links'] && 1 === count($legacy['issues']) && 3 === count($legacy['issues'][0]['problems']) && !isset($legacy['rows'][0]['signals']), 'legacy keys and warning structure preserved' );
$wpdb->fail_totals = true;
$partial = taxocommerce_insights_supplier_build(28);
supplier_assert( 'partial' === $partial['state'] && null === $partial['summary']['total'] && 2 === $partial['scope']['detail_rows'] && null === $partial['scope']['detail_complete'], 'failed totals do not invalidate observed detail or fabricate counts' );
$wpdb->fail_totals = false;
$wpdb->fail_rows = true;
$partial = taxocommerce_insights_supplier_build(28);
supplier_assert( 'partial' === $partial['state'] && 10 === $partial['summary']['total'] && null === $partial['summary']['providers_with_alerts_in_sample'] && null === $partial['scope']['detail_rows'], 'failed detail not an observed empty sample' );
$wpdb->fail_totals = true;
$failed = taxocommerce_insights_supplier_build(28);
supplier_assert( 'failed' === $failed['state'] && null === $failed['summary']['total'] && !$wpdb->suppressed, 'both reads failed and database state restored' );
$wpdb->fail_totals = $wpdb->fail_rows = false;
$wpdb->totals['providers'] = '110';
$limited = taxocommerce_insights_supplier_build(60);
supplier_assert( true === $limited['scope']['detail_truncated'] && false === $limited['scope']['detail_complete'] && 110 === $limited['summary']['providers'], 'bounded or inconsistent detail not complete' );
$wpdb->totals = array('total'=>'0','providers'=>'0','linked'=>'0');
$wpdb->rows = array();
$empty = taxocommerce_insights_supplier_build(28);
supplier_assert( 'observed' === $empty['state'] && 0 === $empty['summary']['total'] && 0 === $empty['summary']['providers_with_alerts_in_sample'] && true === $empty['scope']['detail_complete'], 'real observed empty inventory' );
$wpdb->exists = false;
$wpdb->reads = array();
$missing = taxocommerce_insights_supplier_build(28);
supplier_assert( 'unavailable' === $missing['state'] && null === $missing['summary']['total'] && array('probe') === $wpdb->reads, 'missing optional integration not installed or queried' );
$old = seo_analista_supplier_snapshot(20);
supplier_assert( false === $old['available'] && 0 === $old['total'], 'historical unavailable shape preserved' );
$wpdb->fail_probe = true;
$wpdb->reads = array();
$probe = taxocommerce_insights_supplier_build(28);
supplier_assert( 'failed' === $probe['state'] && array('probe') === $wpdb->reads && !$wpdb->suppressed, 'failed probe differs from absent table' );
echo "Insights Suppliers: two aggregates, optional source, measured zero, partial reads, timestamps, neutral rendering and legacy adapter OK.\n";
