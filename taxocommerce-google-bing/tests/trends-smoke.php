<?php
define( 'ABSPATH', __DIR__ );
define( 'TAXOCOMMERCE_GOOGLE_BING_URL', 'https://example.test/plugin/' );
define( 'TAXOCOMMERCE_GOOGLE_BING_VERSION', 'test' );
class WP_Error {
    private $message;
    public function __construct( $code, $message ) { $this->message = $message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function sanitize_text_field( $v ) { return trim( preg_replace( '/<[^>]*>/', '', (string) $v ) ); }
function get_option( $key, $fallback = array() ) { return $fallback; }
function admin_url( $path = '' ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
function esc_url( $v ) { return htmlspecialchars( $v, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $v ) { return htmlspecialchars( (string) $v, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $v ) { return esc_html( $v ); }
function get_current_user_id() { return 7; }
function get_transient( $key ) { return false; }
function delete_transient( $key ) { return true; }
function wp_unslash( $v ) { return $v; }
function wp_date( $format, $timestamp ) { return gmdate( $format, $timestamp ); }
function wp_enqueue_script( $handle, $src, $deps, $version, $footer ) { return true; }
function wp_nonce_field( $v ) { echo '<input type="hidden" name="_wpnonce" value="test">'; }
function wp_remote_get() { throw new RuntimeException( 'Unexpected remote request' ); }
function wp_safe_remote_get() { throw new RuntimeException( 'Unexpected remote request' ); }

require dirname( __DIR__ ) . '/includes/class-taxocommerce-google-bing-trends.php';
foreach ( array( 'ES', 'DE', 'FR', 'NL', 'US' ) as $geo ) {
    $_GET = array( 'trends_geo' => $geo );
    ob_start();
    TaxoCommerce_Google_Bing_Trends::render();
    $output = ob_get_clean();
    if ( false === strpos( $output, 'Search trends' ) || false === strpos( $output, 'tgb-trends-results' ) || false !== strpos( $output, 'Trending search' ) || false !== strpos( $output, 'Worldwide' ) || false === strpos( $output, 'name="explore_geo" value="ES"' ) ) {
        print( "Trends tab failed: $geo\n" );
        exit( 1 );
    }
}
$rss = '<?xml version="1.0"?><rss xmlns:ht="https://trends.google.com/trending/rss" version="2.0"><channel><item><title>taladros</title><pubDate>Fri, 23 Oct 2026 10:00:00 GMT</pubDate><ht:approx_traffic>2K+</ht:approx_traffic></item></channel></rss>';
$parsed = TaxoCommerce_Google_Bing_Trends::parse_rss( $rss );
if ( function_exists( 'simplexml_load_string' ) ) {
    if ( is_wp_error( $parsed ) || count( $parsed ) !== 1 || $parsed[0]['title'] !== 'taladros' || $parsed[0]['traffic_label'] !== '2K+' ) {
        print( "Google Trends RSS parser failed\n" );
        exit( 1 );
    }
} elseif ( ! is_wp_error( $parsed ) ) {
    print( "Missing SimpleXML should return an error\n" );
    exit( 1 );
}
$terms = TaxoCommerce_Google_Bing_Trends::parse_terms( "taladros a batería\namoladoras\ntaladros a batería" );
if ( is_wp_error( $terms ) || count( $terms ) !== 2 ) { print( "Terms parsing failed\n" ); exit( 1 ); }
$link = TaxoCommerce_Google_Bing_Trends::explore_link( $terms, '', 'today 12-m' );
if ( strpos( $link, 'geo=ES' ) === false || strpos( $link, 'trends/explore' ) === false ) { print( "Spain-only explore failed\n" ); exit( 1 ); }
$over = TaxoCommerce_Google_Bing_Trends::parse_terms( "a,b,c,d,e,f" );
if ( ! is_wp_error( $over ) ) { print( "Limit failed\n" ); exit( 1 ); }
echo "Trends smoke: OK - no remote call on rendering\n";

/* Exercise the actual local reader without installing or refreshing the source. */
function add_action($hook,$callback,$priority=10) {}
function absint($value) { return abs((int)$value); }
function esc_sql($value) { return $value; }
function seo_google_table_exists($table) { return $GLOBALS['trends_table_exists']; }
define('ARRAY_A','ARRAY_A');
$GLOBALS['trends_table_exists'] = true;
$GLOBALS['wpdb'] = new class {
    public $prefix = 'wp_';
    public $last_error = '';
    public $reads = 0;
    public $rows = array();
    public function prepare($sql,...$args) {
        if ( array(500) !== $args || false === strpos($sql,'LIMIT %d') ) throw new RuntimeException('Unexpected Trends query scope');
        return $sql;
    }
    public function get_results($sql,$format) { ++$this->reads; return $this->rows; }
    public function get_var($sql) { throw new RuntimeException('Read-only Trends must not install schema'); }
    public function query($sql) { throw new RuntimeException('Read-only Trends must not write'); }
};
require dirname(__DIR__) . '/includes/google/seo-google-trends.php';
$state = null;
$GLOBALS['wpdb']->rows = array(array('query_text'=>'Stored trend'));
if (1 !== count(seo_google_trends_get_signals(500,true,$state)) || 'observed_sample' !== $state || 1 !== $GLOBALS['wpdb']->reads) throw new RuntimeException('Stored Trends evidence not observed');
$GLOBALS['wpdb']->last_error = 'fixture SQL error';
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'unavailable' !== $state) throw new RuntimeException('Failed Trends read must not report partial stale rows');
$GLOBALS['wpdb']->last_error = '';
$GLOBALS['wpdb']->rows = array();
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'observed_sample' !== $state) throw new RuntimeException('Observed empty Trends sample differs from failure');
$GLOBALS['trends_table_exists'] = false;
$before = $GLOBALS['wpdb']->reads;
if (array() !== seo_google_trends_get_signals(500,true,$state) || 'unavailable' !== $state || $before !== $GLOBALS['wpdb']->reads) throw new RuntimeException('Missing table should not be read or installed');
echo "Trends read-only local reader: observed/empty/error/missing table without writes OK.\n";
