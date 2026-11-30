<?php
/**
 * CLI regression for ChatGPT Search attribution tab.
 *
 * @package TaxoCommerce_Google_Bing
 */
define( 'ABSPATH', __DIR__ );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
    private $message;
    public function __construct( $code, $message ) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_timezone() { return new DateTimeZone( 'Europe/Madrid' ); }
function get_option( $key, $fallback = array() ) { return $GLOBALS['chatgpt_options'][ $key ] ?? $fallback; }
function current_user_can( $cap ) { return 'manage_options' === $cap && empty( $GLOBALS['chatgpt_denied'] ); }
function wp_die( $message ) { throw new RuntimeException( $message ); }
function check_admin_referer( $action ) { throw new RuntimeException( 'nonce:' . $action ); }
function get_current_user_id() { return 1; }
function get_transient( $key ) { return false; }
function delete_transient( $key ) { return true; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function home_url( $path = '' ) { return 'https://example.test' . $path; }
function wp_nonce_field( $name ) { echo '<input type="hidden" name="_wpnonce">'; }
function __( $value, $domain = '' ) { return $value; }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function number_format_i18n( $value ) { return (string) $value; }
function wp_date( $format, $timestamp ) { return gmdate( $format, $timestamp ); }
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function wp_remote_get() { throw new RuntimeException( 'GET must not call external APIs' ); }
function wp_remote_post() { throw new RuntimeException( 'GET must not call external APIs' ); }

class TaxoCommerce_Google_Bing_Connections {
    public static function report_connection_signature( $source ) { return $GLOBALS['chatgpt_signature'] ?? 'private-signature'; }
}
class TaxoCommerce_Google_Bing_Google_Service {
    public static $requests = array();
    public static function analytics_run_report( $request ) {
        self::$requests[] = $request;
        if ( 'chatgpt.com' !== $request['dimensionFilter']['filter']['inListFilter']['values'][0] ) {
            throw new RuntimeException( 'Invalid GA4 sessionSource filter.' );
        }
        if ( ! empty( $request['dimensions'] ) ) {
            return array(
                'rows' => array(
                    array( 'dimensionValues' => array( array( 'value' => '/producto/taladro/?utm_source=chatgpt.com' ) ), 'metricValues' => array( array( 'value' => '4' ) ) ),
                    array( 'dimensionValues' => array( array( 'value' => '/producto/taladro/?secret=123' ) ), 'metricValues' => array( array( 'value' => '2' ) ) ),
                    array( 'dimensionValues' => array( array( 'value' => '/otro/?x=1' ) ), 'metricValues' => array( array( 'value' => '1' ) ) ),
                ),
            );
        }
        return array(
            'rows' => array(
                array( 'metricValues' => array(
                    array( 'value' => '10' ),
                    array( 'value' => '9' ),
                    array( 'value' => '7' ),
                    array( 'value' => '23' ),
                ) ),
            ),
        );
    }
}
require dirname( __DIR__ ) . '/includes/class-taxocommerce-insights-chatgpt-search.php';

$period = TaxoCommerce_Insights_ChatGPT_Search::periods();
if ( 28 !== ( ( strtotime( $period['end'] ) - strtotime( $period['start'] ) ) / 86400 ) + 1 ) {
    throw new RuntimeException( 'Incorrect period width.' );
}
$report = TaxoCommerce_Insights_ChatGPT_Search::fetch();
if ( count( TaxoCommerce_Google_Bing_Google_Service::$requests ) !== 3
    || 10 !== $report['current']['sessions']
    || 7 !== $report['current']['engaged_sessions']
    || 6 !== $report['landing_pages']['/producto/taladro/']
    || isset( $report['landing_pages']['/producto/taladro/?secret=123'] )
    || null !== $report['organic_search_impressions']
    || null !== $report['organic_search_ctr'] ) {
    throw new RuntimeException( 'Incorrect GA4 attribution or invented ChatGPT organic metrics.' );
}
ob_start();
TaxoCommerce_Insights_ChatGPT_Search::render();
$html = ob_get_clean();
if ( false === strpos( $html, 'Consultar GA4' )
    || false === strpos( $html, 'no proporciona actualmente una API pública' )
    || false !== strpos( $html, 'secret=123' )
    || false !== strpos( $html, 'Descargar JSON' )
    || false !== strpos( $html, '100 %' ) ) {
    throw new RuntimeException( 'Incorrect tab rendering or leakage of query parameters.' );
}
if ( 3 !== count( TaxoCommerce_Google_Bing_Google_Service::$requests ) ) {
    throw new RuntimeException( 'Rendering unexpectedly called GA4.' );
}
if ( null !== TaxoCommerce_Insights_ChatGPT_Search::export_snapshot() ) {
    throw new RuntimeException( 'Missing saved snapshot must not fabricate a report.' );
}
$report['connection_signature'] = 'private-signature';
$report['unexpected_private_value'] = 'private-token';
$report['landing_pages']['/producto/taladro/?secret=123'] = 2;
$GLOBALS['chatgpt_options'][ TaxoCommerce_Insights_ChatGPT_Search::STORE ] = array( $report );
$export = TaxoCommerce_Insights_ChatGPT_Search::export_snapshot();
if ( 'chatgpt' !== $export['source'] || 1 !== $export['schema']
    || $period['start'] !== $export['current']['start']
    || $period['previous_end'] !== $export['previous']['end']
    || $report['downloaded_at'] !== $export['downloaded_at']
    || 10 !== $export['data']['summary']['current']['sessions']
    || 8 !== $export['data']['landing_pages']['/producto/taladro/']
    || null !== $export['data']['summary']['current']['purchases']
    || null !== $export['data']['summary']['previous']['revenue']
    || null !== $export['data']['organic_search_clicks']
    || false !== strpos( json_encode( $export ), 'private-' )
    || false !== strpos( json_encode( $export ), 'secret=123' ) ) {
    throw new RuntimeException( 'Incorrect or unsafe export contract.' );
}
$history = $export['data']['historical_comparison'];
if ( 4 !== count( $history['periods'] )
    || null !== $history['metrics']['sessions']['observations'][0]['value']
    || 10.0 !== $history['metrics']['sessions']['observations'][3]['value']
    || null !== $history['metrics']['sessions']['previous_mean']['value'] ) {
    throw new RuntimeException( 'Unknown historical blocks must stay unknown.' );
}
$older = $report;
$older['period']['start'] = ( new DateTimeImmutable( $period['start'] ) )->modify( '-56 days' )->format( 'Y-m-d' );
$older['period']['end'] = ( new DateTimeImmutable( $older['period']['start'] ) )->modify( '+27 days' )->format( 'Y-m-d' );
$older['period']['previous_start'] = ( new DateTimeImmutable( $older['period']['start'] ) )->modify( '-28 days' )->format( 'Y-m-d' );
$older['period']['previous_end'] = ( new DateTimeImmutable( $older['period']['start'] ) )->modify( '-1 day' )->format( 'Y-m-d' );
$older['downloaded_at'] -= 100;
$older['current']['sessions'] = 5;
$older['previous']['sessions'] = 0;
$foreign = $older;
$foreign['connection_signature'] = 'different-property';
$foreign['downloaded_at'] += 10;
$foreign['current']['sessions'] = 999;
$overlap = $older;
$overlap['period']['start'] = ( new DateTimeImmutable( $older['period']['start'] ) )->modify( '+1 day' )->format( 'Y-m-d' );
$overlap['period']['end'] = ( new DateTimeImmutable( $older['period']['end'] ) )->modify( '+1 day' )->format( 'Y-m-d' );
$overlap['current']['sessions'] = 888;
$GLOBALS['chatgpt_options'][ TaxoCommerce_Insights_ChatGPT_Search::STORE ] = array( $older, $foreign, $overlap, $report );
$history = TaxoCommerce_Insights_ChatGPT_Search::export_snapshot()['data']['historical_comparison'];
if ( 0.0 !== $history['metrics']['sessions']['observations'][0]['value']
    || 5.0 !== $history['metrics']['sessions']['observations'][1]['value']
    || null !== $history['metrics']['sessions']['observations'][0]['current_vs_period']['percent_change']
    || 3 !== $history['metrics']['sessions']['previous_mean']['periods_used'] ) {
    throw new RuntimeException( 'History must use exact same-property blocks only.' );
}
$GLOBALS['chatgpt_signature'] = 'new-property';
if ( array() !== TaxoCommerce_Insights_ChatGPT_Search::export_snapshot()['data']['historical_comparison'] ) {
    throw new RuntimeException( 'History must not mix GA4 properties.' );
}
$GLOBALS['chatgpt_signature'] = 'private-signature';
ob_start();
TaxoCommerce_Insights_ChatGPT_Search::render();
$html = ob_get_clean();
if ( false === strpos( $html, 'Comparativa histórica por bloques' ) || false === strpos( $html, '<meter ' ) ) {
    throw new RuntimeException( 'Historical comparison was not rendered.' );
}
if ( false === strpos( $html, 'Descargar JSON' ) || false === strpos( $html, 'tgb_chatgpt_export' ) ) {
    throw new RuntimeException( 'Missing saved-report export action.' );
}
$GLOBALS['chatgpt_denied'] = true;
try {
    TaxoCommerce_Insights_ChatGPT_Search::export_json();
    throw new RuntimeException( 'Unauthorized export allowed.' );
} catch ( RuntimeException $e ) {
    if ( 'Acceso no autorizado.' !== $e->getMessage() ) { throw $e; }
}
$GLOBALS['chatgpt_denied'] = false;
try {
    TaxoCommerce_Insights_ChatGPT_Search::export_json();
    throw new RuntimeException( 'Export without nonce allowed.' );
} catch ( RuntimeException $e ) {
    if ( 'nonce:tgb_chatgpt_export' !== $e->getMessage() ) { throw $e; }
}
if ( 3 !== count( TaxoCommerce_Google_Bing_Google_Service::$requests ) ) {
    throw new RuntimeException( 'Export unexpectedly called GA4.' );
}
echo "ChatGPT Search GA4 tab and saved JSON export smoke: OK.\n";
