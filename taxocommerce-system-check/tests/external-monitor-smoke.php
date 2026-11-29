<?php
/**
 * Offline monitor receiver, retention, chart and read-only navigation tests.
 * No WordPress site, network, SQL, cron or mail is used.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit(1);
}
define('ABSPATH', __DIR__);
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
$GLOBALS['tcs_monitor_options'] = array();
$GLOBALS['tcs_monitor_mutations'] = 0;
$GLOBALS['tcs_monitor_routes'] = array();
$GLOBALS['tcs_monitor_allowed'] = true;

function get_option($name, $default = false) { return $GLOBALS['tcs_monitor_options'][$name] ?? $default; }
function update_option($name, $value, $autoload = null) {
    ++$GLOBALS['tcs_monitor_mutations'];
    if (isset($GLOBALS['tcs_monitor_options'][$name]) && $GLOBALS['tcs_monitor_options'][$name] === $value) {
        return false;
    }
    $GLOBALS['tcs_monitor_options'][$name] = $value;
    return true;
}
function add_option($name, $value, $unused = '', $autoload = null) {
    if (array_key_exists($name, $GLOBALS['tcs_monitor_options'])) {
        return false;
    }
    return update_option($name, $value, $autoload);
}
function delete_option($name) {
    ++$GLOBALS['tcs_monitor_mutations'];
    unset($GLOBALS['tcs_monitor_options'][$name]);
    return true;
}
function wp_generate_uuid4() { return 'fixture-lock'; }
function current_user_can($capability) { return 'manage_options' === $capability && $GLOBALS['tcs_monitor_allowed']; }
function wp_die($message) { throw new RuntimeException($message); }
function __($value, $domain = '') { return $value; }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_html__($value, $domain = '') { return esc_html($value); }
function esc_attr($value) { return esc_html($value); }
function esc_attr__($value, $domain = '') { return esc_attr($value); }
function esc_url($value) { return esc_html($value); }
function esc_url_raw($value, $protocols = null) { return $value; }
function wp_parse_url($url, $component = -1) { return parse_url($url, $component); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)); }
function wp_unslash($value) { return stripslashes($value); }
function date_i18n($format, $timestamp) { return gmdate($format, $timestamp); }
function wp_date($format, $timestamp) { return gmdate($format, $timestamp); }
function number_format_i18n($value, $decimals = 0) { return number_format($value, $decimals); }
function wp_kses($value, $allowed) { return $value; }
function wp_kses_post($value) { return $value; }
function home_url($path = '') { return 'https://example.test' . $path; }
function rest_url($path = '') { return 'https://example.test/wp-json/' . $path; }
function remove_query_arg($key) { return '/wp-admin/admin.php?page=taxocommerce-system-check'; }
function add_query_arg($key, $value, $url = '') { return ($url ?: '/wp-admin/admin.php') . '&' . $key . '=' . $value; }
function wp_nonce_field($action, $name = '_wpnonce') { echo '<input type="hidden" name="' . esc_attr($name) . '" value="fixture">'; }
function submit_button($label, $type = '', $name = '', $wrap = true, $attributes = null) { echo '<button>' . esc_html($label) . '</button>'; }
function wp_remote_get() { throw new RuntimeException('External requests forbidden in test'); }
function wp_mail() { throw new RuntimeException('Emails forbidden in test'); }
function register_rest_route($namespace, $route, $args) { $GLOBALS['tcs_monitor_routes'][$namespace . $route] = $args; }
class WP_REST_Server { const CREATABLE = 'POST'; }
class WP_Error {
    public $code;
    public $data;
    public function __construct($code, $message, $data = array()) { $this->code = $code; $this->data = $data; }
}
class WP_REST_Response {
    public $data;
    public $status;
    public function __construct($data, $status = 200) { $this->data = $data; $this->status = $status; }
}
class WP_REST_Request {
    private $body;
    private $signature;
    public function __construct($body, $signature) { $this->body = $body; $this->signature = $signature; }
    public function get_body() { return $this->body; }
    public function get_header($name) { return $this->signature; }
}
function tcs_monitor_assert($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

require dirname(__DIR__) . '/includes/system-check/seo-system-server-status.php';

$_GET = array('seo_status_tab' => 'availability');
$_POST = array();
ob_start();
seo_server_status();
$html = ob_get_clean();
tcs_monitor_assert(false !== strpos($html, 'Disponibilidad y rendimiento'), 'Availability tab renders with no snapshot');
tcs_monitor_assert(false !== strpos($html, 'Sin muestra externa reciente'), 'No data is not uptime or downtime');
tcs_monitor_assert(0 === $GLOBALS['tcs_monitor_mutations'], 'Opening monitor does not collect diagnostics or create secret');

seo_server_status_register_external_monitor_route();
$route = $GLOBALS['tcs_monitor_routes']['seo-system/v1/external-monitor'];
tcs_monitor_assert('POST' === $route['methods'] && 'seo_server_status_external_monitor_permission' === $route['permission_callback'], 'Existing authenticated route');
$secret = str_repeat('a', 64);
update_option(seo_server_status_monitor_secret_option_name(), $secret, false);
$now = time();
function tcs_monitor_sample($time, $id, $code, $latency, $exit = 0) {
    return array('timestamp' => $time, 'sample_id' => $id, 'http_code' => $code, 'response_ms' => $latency, 'curl_exit' => $exit, 'interval_seconds' => 300, 'ttfb_ms' => $code === 200 ? 100 : null, 'target_url' => 'https://example.test/');
}
function tcs_monitor_request($secret, $samples, $sent_at) {
    $body = json_encode(array('sent_at' => $sent_at, 'samples' => $samples));
    return new WP_REST_Request($body, 'sha256=' . hash_hmac('sha256', $body, $secret));
}
$samples = array(
    tcs_monitor_sample($now - 1200, 'first', 200, 200),
    tcs_monitor_sample($now - 900, 'slow', 200, 4000),
    tcs_monitor_sample($now - 600, 'failed', 503, 5000),
    tcs_monitor_sample($now - 300, 'failed2', 0, 10000, 28),
    tcs_monitor_sample($now - 30, 'recover', 200, 300),
);
$before = $GLOBALS['tcs_monitor_mutations'];
$unauth = seo_server_status_external_monitor_receive(tcs_monitor_request(str_repeat('b', 64), $samples, $now));
tcs_monitor_assert($unauth instanceof WP_Error && 401 === $unauth->data['status'] && $before === $GLOBALS['tcs_monitor_mutations'], 'Invalid HMAC cannot write');
$stale = seo_server_status_external_monitor_receive(tcs_monitor_request($secret, $samples, $now - 1000));
tcs_monitor_assert($stale instanceof WP_Error && 401 === $stale->data['status'], 'Stale envelope rejected');
$first = seo_server_status_external_monitor_receive(tcs_monitor_request($secret, $samples, $now));
tcs_monitor_assert($first instanceof WP_REST_Response && 5 === $first->data['inserted'] && 0 === $first->data['rejected'], 'Signed samples persisted');
$repeat = seo_server_status_external_monitor_receive(tcs_monitor_request($secret, $samples, $now));
tcs_monitor_assert(0 === $repeat->data['inserted'] && 5 === $repeat->data['duplicates'], 'Replay is idempotent');
$invalid = seo_server_status_external_monitor_receive(tcs_monitor_request($secret, array(tcs_monitor_sample($now, 'invalid', 999, 1), tcs_monitor_sample($now - 36 * DAY_IN_SECONDS, 'expired', 200, 1)), $now));
tcs_monitor_assert(2 === $invalid->data['rejected'], 'Invalid HTTP and expired data rejected');
$raw = seo_server_status_monitor_raw_for_range('day');
$summary = seo_server_status_monitor_summary($raw, DAY_IN_SECONDS, $now);
tcs_monitor_assert(5 === count($raw) && 60.0 === $summary['availability'], 'Observed availability counts only HTTP 2xx without errors');
tcs_monitor_assert(1500.0 === $summary['average'] && 4000.0 === $summary['p95'], 'Timeouts and error responses excluded from latency');
tcs_monitor_assert(2 === count($summary['incidents']) && $summary['incidents'][0]['recovered'] === $now - 30, 'Observed slow/failure/recovery episodes');
tcs_monitor_assert($summary['coverage'] > 0 && $summary['coverage'] < 10, 'Incomplete coverage is visible');
tcs_monitor_assert(!$summary['incidents'][1]['recovered'], 'Transition to outage is not healthy recovery');
$missing = seo_server_status_monitor_summary(array(), DAY_IN_SECONDS, $now);
tcs_monitor_assert(null === $missing['availability'] && null === $missing['average'] && !$missing['fresh'], 'Empty series unknown');
$late = seo_server_status_monitor_summary(array($raw[0]), DAY_IN_SECONDS, $now + 20000);
tcs_monitor_assert(!$late['fresh'], 'Stale history not current');
$points = seo_server_status_monitor_points_for_range('day', array($raw[2], $raw[3]));
tcs_monitor_assert(null === $points[0]['response_ms'], 'Failed buckets never plotted as zero latency');
tcs_monitor_assert(false !== strpos(seo_server_status_monitor_svg($points, 'day'), 'seo-monitor-dot-error'), 'Error marker rendered');
$legacy = seo_server_status_monitor_sample(tcs_monitor_sample($now - 2 * DAY_IN_SECONDS, 'old', 200, 200), $now);
update_option(seo_server_status_monitor_option_name(), array($legacy), false);
tcs_monitor_assert(6 === count(seo_server_status_monitor_raw_for_range('week')), 'Legacy history retained');
$old_day = gmdate('Ymd', $now - 36 * DAY_IN_SECONDS);
update_option(seo_server_status_monitor_day_option($old_day), array($legacy), false);
update_option('seo_server_status_external_days_v1', array_merge(seo_server_status_monitor_days(), array($old_day)), false);
seo_server_status_external_monitor_receive(tcs_monitor_request($secret, array(tcs_monitor_sample($now - 1, 'new', 200, 50)), $now));
tcs_monitor_assert(false === get_option(seo_server_status_monitor_day_option($old_day)), 'Expired daily partitions pruned');
$before = $GLOBALS['tcs_monitor_mutations'];
ob_start();
seo_server_status();
$html = ob_get_clean();
tcs_monitor_assert(false !== strpos($html, 'Estado HTTP externo') && false !== strpos($html, 'Incidencias observadas'), 'Real saved data shown');
tcs_monitor_assert($before === $GLOBALS['tcs_monitor_mutations'], 'Viewing saved chart makes no writes');
echo "PASS: signed external monitor, idempotency, retention, legacy data, latency, incident coverage and read-only display.\n";
