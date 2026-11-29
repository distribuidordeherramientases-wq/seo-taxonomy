<?php
/**
 * Regression: use the current user's connection in both Bing consumers.
 * No WordPress install, network, real credentials or writes to a live site.
 */
define( 'ABSPATH', __DIR__ );
define( 'TAXOCOMMERCE_GOOGLE_BING_VERSION', 'test' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'MINUTE_IN_SECONDS', 60 );
$GLOBALS['bing_options'] = array();
$GLOBALS['bing_cache'] = array();
$GLOBALS['bing_requests'] = array();
$GLOBALS['bing_blog'] = 1;
$GLOBALS['bing_mode'] = 'ok';
class WP_Error {
    private $code;
    private $message;
    public function __construct( $code, $message ) { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}
function __( $value, $domain = '' ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $default = false ) { return $GLOBALS['bing_options'][$key] ?? $default; }
function update_option( $key, $value, $autoload = false ) { $GLOBALS['bing_options'][$key] = $value; return true; }
function wp_parse_args( $value, $defaults ) { return array_merge( $defaults, $value ); }
function home_url( $path = '/' ) { return 'https://unconfigured.example.test' . $path; }
function esc_url_raw( $url ) { return (string) $url; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function wp_salt( $scheme ) { return 'synthetic-test-salt'; }
function get_current_blog_id() { return $GLOBALS['bing_blog']; }
function get_transient( $key ) { return $GLOBALS['bing_cache'][$key] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['bing_cache'][$key] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['bing_cache'][$key] ); return true; }
function add_query_arg( $params, $url ) { return $url . '?' . http_build_query( $params ); }
function wp_remote_retrieve_response_code( $value ) { return $value['response']['code']; }
function wp_remote_retrieve_body( $value ) { return $value['body']; }
function absint( $value ) { return abs( (int) $value ); }
function number_format_i18n( $value ) { return (string) $value; }
function wp_remote_get( $url, $args ) {
    parse_str( parse_url( $url, PHP_URL_QUERY ), $query );
    $method = basename( parse_url( $url, PHP_URL_PATH ) );
    $GLOBALS['bing_requests'][] = array( $query, $method );
    if ( 'error' === $GLOBALS['bing_mode'] ) {
        return new WP_Error( 'http_request_failed', 'Synthetic secret in transport URL: ' . $url );
    }
    if ( 'malformed' === $GLOBALS['bing_mode'] ) {
        return array( 'response'=>array( 'code'=>200 ), 'body'=>'{"unexpected":[]}' );
    }
    if ( 'partial' === $GLOBALS['bing_mode'] && 'GetQueryStats' === $method ) {
        return array( 'response'=>array( 'code'=>403 ), 'body'=>'{}' );
    }
    $row = array( 'Date'=>gmdate('Y-m-d'), 'Clicks'=>2, 'Impressions'=>10, 'InIndex'=>7, 'CrawledPages'=>4, 'Query'=>'test', 'Url'=>$query['siteUrl'] );
    $rows = 'empty' === $GLOBALS['bing_mode'] ? array() : array( $row );
    return array( 'response'=>array( 'code'=>200 ), 'body'=>json_encode( array( 'd'=>$rows ) ) );
}
function bing_assert( $ok, $label ) {
    if ( ! $ok ) throw new RuntimeException( $label );
}
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-connections-google-bing.php';
require $root . '/includes/class-taxocommerce-google-bing-connections.php';
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/class-taxocommerce-google-bing-bing-service.php';
require $root . '/includes/class-taxocommerce-google-bing-reports.php';
$connection = 'TaxoCommerce_Google_Bing_Connections';
$quality = 'TaxoCommerce_Insights_Data_Quality';
$option = $connection::BING_OPTION;
$GLOBALS['bing_options']['seo_analista_bing_settings'] = array( 'enabled'=>true, 'site_url'=>'https://legacy.example.test/', 'api_key'=>'obsolete-test-key' );
bing_assert( '' === seo_analista_bing_api_key() && ! seo_analista_bing_snapshot()['configured'], 'legacy key must not silently enable Bing' );
bing_assert( count( $GLOBALS['bing_requests'] ) === 0, 'unconfigured is offline' );
$GLOBALS['bing_options'][$option] = array( 'enabled'=>true, 'indexnow_enabled'=>false, 'site_url'=>'https://shop-a.example.test/', 'api_key'=>'synthetic-key-a' );
bing_assert( 'synthetic-key-a' === seo_analista_bing_api_key(), 'Analista reads Connections key' );
bing_assert( 'https://shop-a.example.test/' === seo_analista_bing_get_settings()['site_url'], 'Analista reads selected site' );
// Exercise the individual report's actual private request bridge, not just a mock.
$manual = new ReflectionMethod( 'TaxoCommerce_Google_Bing_Reports', 'bing_request' );
$manual->setAccessible( true );
$rows = $manual->invoke( null, 'GetRankAndTrafficStats' );
bing_assert( is_array( $rows ) && 2 === $rows[0]['Clicks'], 'individual report gets data' );
$first = count( $GLOBALS['bing_requests'] );
bing_assert( $rows === seo_analista_bing_request('GetRankAndTrafficStats') && $first === count( $GLOBALS['bing_requests'] ), 'Analysis reuses manual response' );
$health = seo_analista_bing_source_health(28);
bing_assert( 'ok' === $health['state'] && $health['connected'], 'healthy connection reaches Analista' );
bing_assert( 'ok' === $quality::evidence('bing_analyst')['state'], 'capture evidence recorded' );
bing_assert( false === strpos( json_encode( $quality::evidence('bing_analyst') ), 'synthetic-key-a' ) && ! isset( $quality::evidence('bing_analyst')['connection_signature'] ), 'no key or signature in exported evidence' );
foreach ( $GLOBALS['bing_requests'] as $request ) {
    bing_assert( 'https://shop-a.example.test/' === $request[0]['siteUrl'] && 'synthetic-key-a' === $request[0]['apikey'], 'same site/key for all Bing requests' );
}
$before = count( $GLOBALS['bing_requests'] );
bing_assert( is_wp_error( seo_analista_bing_request('GetRankAndTrafficStats', array('siteUrl'=>'https://other.example.test/')) ), 'site override rejected' );
bing_assert( is_wp_error( seo_analista_bing_request('GetRankAndTrafficStats', array('apikey'=>'other')) ), 'key override rejected' );
bing_assert( $before === count( $GLOBALS['bing_requests'] ), 'override never sent' );
$GLOBALS['bing_options'][$option]['site_url'] = 'https://shop-b.example.test/';
$GLOBALS['bing_options'][$option]['api_key'] = 'synthetic-key-b';
bing_assert( array() === $quality::evidence('bing_analyst'), 'previous connection evidence invalidated' );
seo_analista_bing_request('GetRankAndTrafficStats');
bing_assert( $before + 1 === count( $GLOBALS['bing_requests'] ), 'new connection invalidates old cache' );
$last = end( $GLOBALS['bing_requests'] );
bing_assert( 'https://shop-b.example.test/' === $last[0]['siteUrl'] && 'synthetic-key-b' === $last[0]['apikey'], 'changed user config used immediately' );
$GLOBALS['bing_blog'] = 2;
seo_analista_bing_request('GetRankAndTrafficStats');
bing_assert( $before + 2 === count( $GLOBALS['bing_requests'] ), 'cache segregated by WP blog' );
$GLOBALS['bing_options'][$option]['enabled'] = false;
$before = count( $GLOBALS['bing_requests'] );
bing_assert( ! seo_analista_bing_snapshot()['enabled'] && is_wp_error( $manual->invoke( null, 'GetRankAndTrafficStats' ) ), 'disabled source remains disabled in both consumers' );
bing_assert( $before === count( $GLOBALS['bing_requests'] ), 'disabled never queries API' );
$GLOBALS['bing_options'][$option]['enabled'] = true;
$GLOBALS['bing_options'][$option]['api_key'] = '';
bing_assert( ! seo_analista_bing_snapshot()['configured'] && is_wp_error( $manual->invoke( null, 'GetRankAndTrafficStats' ) ), 'cleared key cannot revive old legacy credentials' );
bing_assert( $before === count( $GLOBALS['bing_requests'] ), 'cleared key never queries API' );
$GLOBALS['bing_options'][$option]['api_key'] = 'synthetic-key-c';
$GLOBALS['bing_mode'] = 'malformed';
bing_assert( is_wp_error( $manual->invoke( null, 'GetRankAndTrafficStats' ) ), 'missing data block is not a valid zero report' );
$GLOBALS['bing_mode'] = 'error';
$error = seo_analista_bing_request('GetRankAndTrafficStats');
bing_assert( is_wp_error( $error ) && false === strpos( $error->get_error_message(), 'synthetic-key-c' ), 'transport error redacted' );
$GLOBALS['bing_mode'] = 'partial';
$snapshot = seo_analista_bing_snapshot(28);
bing_assert( $snapshot['available'] && isset($snapshot['errors']['queries']) && 'partial' === $quality::evidence('bing_analyst')['state'], 'partial retrieval recorded without discarding good blocks' );
$GLOBALS['bing_options'][$option]['api_key'] = 'synthetic-key-d';
$GLOBALS['bing_mode'] = 'empty';
$snapshot = seo_analista_bing_snapshot(28);
bing_assert( $snapshot['connected'] && ! $snapshot['available'] && 'unavailable' === $quality::evidence('bing_analyst')['state'], 'valid empty response distinct from missing API' );
$adapter = file_get_contents( $root . '/includes/analysis/analista-bing.php' );
bing_assert( false === strpos($adapter, 'update_option(SEO_ANALISTA_BING_OPTION') && false === strpos($adapter, 'get_option(SEO_ANALISTA_BING_OPTION'), 'legacy form and reader cannot write/read second connection' );
echo "Shared Bing connection regression: OK.\n";
