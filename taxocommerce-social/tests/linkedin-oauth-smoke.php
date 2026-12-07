<?php
/**
 * LinkedIn OAuth regressions using the real provider and notice renderer.
 *
 * Run: php taxocommerce-social/tests/linkedin-oauth-smoke.php
 * Requires PHP 7.4+ with OpenSSL. All credentials are fixtures; HTTP is stubbed.
 * No database, WordPress installation or external account is accessed.
 *
 * @package TaxoCommerce_Social
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct($code, $message = '', $data = null) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
class WP_REST_Request {
    private $params;
    public function __construct($params = array()) { $this->params = $params; }
    public function get_param($key) { return $this->params[$key] ?? null; }
}
class WP_REST_Response {
    private $data;
    private $status;
    public function __construct($data, $status = 200) { $this->data = $data; $this->status = $status; }
    public function get_data() { return $this->data; }
    public function get_status() { return $this->status; }
}
class WP_Post {
    public $post_title = 'Fixture article';
    public $post_excerpt = 'Fixture excerpt';
    public $post_content = 'Fixture content';
}
class LinkedInSmokeRedirect extends RuntimeException {
    public $url;
    public function __construct($url) {
        parent::__construct('Intercepted redirect.');
        $this->url = $url;
    }
}

function add_action($name, $callback, $priority = 10, $accepted_args = 1) {}
function add_filter($name, $callback, $priority = 10, $accepted_args = 1) {}
function apply_filters($name, $value) { return $value; }
function __($text, $domain = '') { return $text; }
function esc_html__($text, $domain = '') { return esc_html($text); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function esc_attr($value) { return esc_html($value); }
function esc_url_raw($value) { return trim((string) $value); }
function is_wp_error($value) { return $value instanceof WP_Error; }
function absint($value) { return abs((int) $value); }
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value)); }
function sanitize_title($value) { return trim(preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $value)), '-'); }
function wp_strip_all_tags($value) {
    return strip_tags(preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $value));
}
function sanitize_text_field($value) {
    if (!is_scalar($value)) { return ''; }
    return trim(preg_replace('/[\r\n\t ]+/', ' ', wp_strip_all_tags((string) $value)));
}
function wp_unslash($value) {
    return is_array($value) ? array_map('wp_unslash', $value) : stripslashes((string) $value);
}
function wp_json_encode($value) { return json_encode($value); }
function wp_salt($scheme = 'auth') { return 'linkedin-smoke-only-fixture-salt'; }
function admin_url($path) { return 'https://example.invalid/wp-admin/' . ltrim($path, '/'); }
function rest_url($path) { return 'https://example.invalid/wp-json/' . ltrim($path, '/'); }
function add_query_arg($args, $url) {
    $fragment = '';
    if (false !== strpos($url, '#')) { list($url, $fragment) = explode('#', $url, 2); $fragment = '#' . $fragment; }
    $query = array();
    if (false !== strpos($url, '?')) { list($url, $existing) = explode('?', $url, 2); parse_str($existing, $query); }
    return $url . '?' . http_build_query(array_merge($query, $args), '', '&', PHP_QUERY_RFC3986) . $fragment;
}
function wp_generate_password($length, $special_chars = true, $extra_special_chars = false) {
    ++$GLOBALS['li_smoke']['state_sequence'];
    return substr(hash('sha256', 'fixture-state-' . $GLOBALS['li_smoke']['state_sequence']), 0, $length);
}
function get_current_user_id() { return $GLOBALS['li_smoke']['current_user']; }
function get_user_by($field, $id) {
    return isset($GLOBALS['li_smoke']['users'][(int) $id])
        ? (object) array('ID' => (int) $id, 'manage_options' => $GLOBALS['li_smoke']['users'][(int) $id]) : false;
}
function user_can($user, $capability) { return 'manage_options' === $capability && !empty($user->manage_options); }
function current_user_can($capability) { return user_can(get_user_by('id', get_current_user_id()), $capability); }
function check_admin_referer($action) { $GLOBALS['li_smoke']['nonce_checks'][] = $action; return 1; }
function wp_die($message) { throw new RuntimeException('Request was denied.'); }
function wp_redirect($url, $status = 302, $by = '') { throw new LinkedInSmokeRedirect($url); }
function wp_safe_redirect($url, $status = 302, $by = '') { throw new LinkedInSmokeRedirect($url); }
function get_option($key, $default = false) { return $GLOBALS['li_smoke']['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) {
    $GLOBALS['li_smoke']['option_writes'][] = $key;
    $GLOBALS['li_smoke']['options'][$key] = $value;
    return true;
}
function add_option($key, $value, $deprecated = '', $autoload = 'yes') { return update_option($key, $value, $autoload); }
function set_transient($key, $value, $ttl = 0) {
    $GLOBALS['li_smoke']['transients'][$key] = array('value' => $value, 'expires' => $ttl ? time() + $ttl : 0);
    return true;
}
function get_transient($key) {
    if (!isset($GLOBALS['li_smoke']['transients'][$key])) { return false; }
    $entry = $GLOBALS['li_smoke']['transients'][$key];
    if ($entry['expires'] && $entry['expires'] <= time()) { unset($GLOBALS['li_smoke']['transients'][$key]); return false; }
    return $entry['value'];
}
function delete_transient($key) { unset($GLOBALS['li_smoke']['transients'][$key]); return true; }
function wp_remote_post($url, $args) { return li_smoke_http('POST', $url, $args); }
function wp_remote_get($url, $args) { return li_smoke_http('GET', $url, $args); }
function wp_remote_retrieve_response_code($response) { return $response['response']['code'] ?? 0; }
function wp_remote_retrieve_body($response) { return $response['body'] ?? ''; }
function wp_remote_retrieve_header($response, $name) {
    $headers = array_change_key_case($response['headers'] ?? array(), CASE_LOWER);
    return $headers[strtolower($name)] ?? '';
}
function get_the_title($post) { return $post->post_title; }
function has_excerpt($post) { return '' !== $post->post_excerpt; }

require_once dirname(__DIR__) . '/includes/core.php';
require_once dirname(__DIR__) . '/includes/linkedin.php';

function li_smoke_check($condition, $message) {
    if (!$condition) { throw new RuntimeException($message); }
}
function li_smoke_reset() {
    $GLOBALS['li_smoke'] = array(
        'current_user' => 41,
        'users' => array(41 => true, 99 => true, 77 => false),
        'options' => array(), 'option_writes' => array(), 'transients' => array(),
        'http_calls' => array(), 'http_queue' => array(), 'nonce_checks' => array(), 'state_sequence' => 0,
    );
    $_GET = array();
    $settings = tcsocial_network_default_settings();
    $settings['auto_publish']['post'] = 1;
    $settings['templates']['linkedin']['post'] = 'Preserve this fixture template';
    $settings['providers']['linkedin'] = array_replace($settings['providers']['linkedin'], array(
        'enabled' => 1,
        'client_id' => 'fixture-client',
        'client_secret_enc' => tcsocial_network_encrypt_secret('fixture-client-secret-do-not-display'),
        'access_token_enc' => tcsocial_network_encrypt_secret('fixture-old-access-do-not-display'),
        'token_expires_at' => time() + 3600,
        'organization_id' => '4242',
        'organization_name' => 'Existing fixture organization',
        'api_version' => '202608',
        'publish_mode' => 'article',
    ));
    li_smoke_check(!is_wp_error($settings['providers']['linkedin']['client_secret_enc']), 'Fixture encryption requires OpenSSL.');
    $GLOBALS['li_smoke']['options'][TCSOCIAL_NETWORK_SETTINGS_OPTION] = $settings;
    return $settings;
}
function li_smoke_state($state = 'fixture-oauth-state', $user_id = 41) {
    set_transient('seo_li_state_' . substr(hash('sha256', $state), 0, 32), array('user_id' => $user_id, 'created' => time()), 600);
    return $state;
}
function li_smoke_redirect($callback) {
    try { call_user_func($callback); } catch (LinkedInSmokeRedirect $redirect) { return $redirect->url; }
    throw new RuntimeException('Expected an OAuth redirect.');
}
function li_smoke_query($url) {
    $query = array();
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
    return $query;
}
function li_smoke_notice($user_id, $message = 'linkedin_oauth_failed') {
    $GLOBALS['li_smoke']['current_user'] = $user_id;
    $_GET = array('social_msg' => $message);
    ob_start();
    try { tcsocial_network_render_notice(); return ob_get_contents(); } finally { ob_end_clean(); }
}
function li_smoke_private_text($text, $extra = array()) {
    $private = array(
        'fixture-client-secret-do-not-display', 'fixture-old-access-do-not-display',
        'fixture-new-access-do-not-display', 'fixture-refresh-do-not-display', 'fixture-code-do-not-display',
    );
    foreach (array_merge($private, $extra) as $value) {
        li_smoke_check(false === strpos($text, $value), 'A credential or OAuth state leaked into a notice or redirect.');
    }
}
function li_smoke_no_settings_or_http($before) {
    li_smoke_check($before === get_option(TCSOCIAL_NETWORK_SETTINGS_OPTION), 'Failure changed the saved connection or publication settings.');
    li_smoke_check(array() === $GLOBALS['li_smoke']['option_writes'], 'Failure wrote connection settings.');
    li_smoke_check(array() === $GLOBALS['li_smoke']['http_calls'], 'Invalid authorization unexpectedly made an HTTP request.');
}
function li_smoke_queue($method, $path, $status, $data, $headers = array()) {
    $GLOBALS['li_smoke']['http_queue'][] = array(
        'method' => $method, 'path' => $path,
        'response' => array('response' => array('code' => $status), 'body' => json_encode($data), 'headers' => $headers),
    );
}
function li_smoke_http($method, $url, $args) {
    // Fail closed: no test function can fall through to a real HTTP client.
    $GLOBALS['li_smoke']['http_calls'][] = array('method' => $method, 'url' => $url, 'args' => $args);
    li_smoke_check(!empty($GLOBALS['li_smoke']['http_queue']), 'Unexpected HTTP call; no fixture response was queued.');
    $expected = array_shift($GLOBALS['li_smoke']['http_queue']);
    li_smoke_check($expected['method'] === $method && $expected['path'] === parse_url($url, PHP_URL_PATH), 'Unexpected HTTP method or endpoint.');
    li_smoke_check(in_array(parse_url($url, PHP_URL_HOST), array('www.linkedin.com', 'api.linkedin.com'), true), 'Unexpected HTTP host.');
    return $expected['response'];
}
function li_smoke_test($name, $callback) {
    try {
        call_user_func($callback);
        li_smoke_check(array() === $GLOBALS['li_smoke']['http_queue'], 'A queued HTTP response was not used.');
        echo 'PASS: ' . $name . "\n";
    } catch (Throwable $error) {
        fwrite(STDERR, 'FAIL: ' . $name . ': ' . $error->getMessage() . "\n");
        exit(1);
    }
}

set_error_handler(function ($severity, $message, $file, $line) {
    if (!(error_reporting() & $severity)) { return false; }
    throw new ErrorException($message, 0, $severity, $file, $line);
});

li_smoke_test('OAuth requests the granted scopes and clears only this user\'s old error', function () {
    $before = li_smoke_reset();
    set_transient('tcsocial_linkedin_oauth_error_41', 'Old owner error', 90);
    set_transient('tcsocial_linkedin_oauth_error_99', 'Other user error', 90);
    $url = li_smoke_redirect('tcsocial_linkedin_oauth_start');
    $query = li_smoke_query($url);
    li_smoke_check('https' === parse_url($url, PHP_URL_SCHEME) && 'www.linkedin.com' === parse_url($url, PHP_URL_HOST), 'OAuth uses the wrong authorization origin.');
    li_smoke_check('/oauth/v2/authorization' === parse_url($url, PHP_URL_PATH), 'OAuth uses the wrong authorization endpoint.');
    li_smoke_check('rw_organization_admin w_organization_social' === $query['scope'], 'OAuth requests an ungranted or unexpected scope.');
    li_smoke_check('code' === $query['response_type'] && 'fixture-client' === $query['client_id'], 'OAuth request parameters changed.');
    li_smoke_check(tcsocial_linkedin_redirect_uri() === $query['redirect_uri'], 'OAuth callback URL changed.');
    $owner = get_transient('seo_li_state_' . substr(hash('sha256', $query['state']), 0, 32));
    li_smoke_check(41 === $owner['user_id'] && strlen($query['state']) >= 32, 'OAuth state is not bound to the initiating user.');
    li_smoke_check(array('tcsocial_linkedin_oauth_start') === $GLOBALS['li_smoke']['nonce_checks'], 'OAuth start skipped the admin nonce.');
    li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_41'), 'A new authorization retained an old error.');
    li_smoke_check('Other user error' === get_transient('tcsocial_linkedin_oauth_error_99'), 'A new authorization cleared another user\'s error.');
    li_smoke_private_text($url);
    li_smoke_no_settings_or_http($before);
});

li_smoke_test('Provider rejection keeps its cause, isolates users and consumes the escaped notice once', function () {
    $before = li_smoke_reset();
    $state = li_smoke_state();
    $GLOBALS['li_smoke']['current_user'] = 0; // REST callback need not carry the admin session.
    $request = new WP_REST_Request(array(
        'state' => $state, 'code' => 'fixture-code-do-not-display',
        'error' => 'unauthorized_scope_error',
        'error_description' => 'Scope <b>r_organization_admin</b> is unavailable & "denied".',
    ));
    li_smoke_check(true === tcsocial_linkedin_oauth_permission($request), 'A valid owner-bound callback was rejected.');
    $url = li_smoke_redirect(function () use ($request) { tcsocial_linkedin_oauth_callback($request); });
    li_smoke_check('linkedin_oauth_failed' === li_smoke_query($url)['social_msg'], 'Rejection did not redirect to the failure notice.');
    $detail = get_transient('tcsocial_linkedin_oauth_error_41');
    li_smoke_check(is_string($detail) && false !== strpos($detail, 'unauthorized_scope_error') && false !== strpos($detail, 'r_organization_admin'), 'Provider code or description was discarded.');
    li_smoke_check(false === strpos($detail, '<b>'), 'Provider description was not sanitized.');
    li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_0'), 'Callback stored the error under the anonymous REST user.');
    li_smoke_private_text($detail . $url, array($state));
    li_smoke_no_settings_or_http($before);
    $other_notice = li_smoke_notice(99);
    li_smoke_check(false === strpos($other_notice, 'unauthorized_scope_error'), 'Another administrator saw the owner\'s error.');
    li_smoke_check($detail === get_transient('tcsocial_linkedin_oauth_error_41'), 'Another administrator consumed the owner\'s error.');
    $notice = li_smoke_notice(41);
    li_smoke_check(false !== strpos($notice, 'unauthorized_scope_error') && false !== strpos($notice, '&amp;') && false !== strpos($notice, '&quot;denied&quot;'), 'Notice omitted or failed to escape the provider cause.');
    li_smoke_private_text($notice, array($state));
    li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_41'), 'Displayed error was not consumed.');
    li_smoke_check(false === strpos(li_smoke_notice(41), 'unauthorized_scope_error'), 'Provider detail was displayed more than once.');
    li_smoke_check(is_wp_error(tcsocial_linkedin_oauth_permission($request)), 'Consumed state could be replayed.');
});

li_smoke_test('The notice renderer escapes stored HTML independently of callback sanitization', function () {
    li_smoke_reset();
    set_transient('tcsocial_linkedin_oauth_error_41', '<script>alert("fixture")</script> & unsafe', 90);
    $notice = li_smoke_notice(41);
    li_smoke_check(false === strpos($notice, '<script>') && false !== strpos($notice, '&lt;script&gt;'), 'Stored provider detail became executable HTML.');
});

li_smoke_test('Provider descriptions are bounded before storage', function () {
    $before = li_smoke_reset();
    $request = new WP_REST_Request(array('state' => li_smoke_state(), 'error' => 'access_denied', 'error_description' => str_repeat('Long fixture description. ', 1000)));
    li_smoke_redirect(function () use ($request) { tcsocial_linkedin_oauth_callback($request); });
    $detail = get_transient('tcsocial_linkedin_oauth_error_41');
    li_smoke_check(is_string($detail) && strlen($detail) > 0 && strlen($detail) <= 1000, 'An unbounded provider description was stored.');
    li_smoke_no_settings_or_http($before);
});

li_smoke_test('Missing code gets a fresh detail without exchanging or replacing credentials', function () {
    $before = li_smoke_reset();
    set_transient('tcsocial_linkedin_oauth_error_41', 'Stale unrelated failure', 90);
    $request = new WP_REST_Request(array('state' => li_smoke_state()));
    li_smoke_redirect(function () use ($request) { tcsocial_linkedin_oauth_callback($request); });
    $detail = get_transient('tcsocial_linkedin_oauth_error_41');
    li_smoke_check(is_string($detail) && '' !== $detail && false === strpos($detail, 'Stale unrelated failure'), 'Missing code reused an unrelated error.');
    li_smoke_no_settings_or_http($before);
});

li_smoke_test('Missing, invalid and expired states cannot call HTTP or alter the connection', function () {
    foreach (array('', 'unknown-state', 'expired-state') as $state) {
        $before = li_smoke_reset();
        if ('expired-state' === $state) { set_transient('seo_li_state_' . substr(hash('sha256', $state), 0, 32), array('user_id' => 41), -1); }
        $request = new WP_REST_Request(array('state' => $state, 'code' => 'fixture-code-do-not-display', 'error_description' => 'Untrusted failure'));
        li_smoke_check(is_wp_error(tcsocial_linkedin_oauth_permission($request)), 'The REST permission check accepted an invalid state.');
        $result = tcsocial_linkedin_oauth_callback($request);
        li_smoke_check($result instanceof WP_REST_Response && $result->get_status() >= 400, 'Callback accepted an invalid state when invoked directly.');
        li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_41'), 'An invalid state wrote an administrator notice.');
        li_smoke_no_settings_or_http($before);
    }
});

li_smoke_test('An initiating user who lost permission cannot finish OAuth', function () {
    $before = li_smoke_reset();
    $request = new WP_REST_Request(array('state' => li_smoke_state('forbidden-state', 77), 'code' => 'fixture-code-do-not-display'));
    li_smoke_check(is_wp_error(tcsocial_linkedin_oauth_permission($request)), 'REST allowed an owner without manage_options.');
    $result = tcsocial_linkedin_oauth_callback($request);
    li_smoke_check($result instanceof WP_REST_Response && 403 === $result->get_status(), 'Callback allowed an owner without manage_options.');
    li_smoke_no_settings_or_http($before);
});

li_smoke_test('Token exchange failure reaches the same notice without replacing saved settings', function () {
    $before = li_smoke_reset();
    $state = li_smoke_state();
    li_smoke_queue('POST', '/oauth/v2/accessToken', 400, array('error' => 'invalid_client', 'error_description' => 'Fixture exchange rejected & retry required.'));
    $request = new WP_REST_Request(array('state' => $state, 'code' => 'fixture-code-do-not-display'));
    $url = li_smoke_redirect(function () use ($request) { tcsocial_linkedin_oauth_callback($request); });
    li_smoke_check('linkedin_oauth_failed' === li_smoke_query($url)['social_msg'], 'Exchange rejection did not redirect to the failure notice.');
    li_smoke_check(1 === count($GLOBALS['li_smoke']['http_calls']), 'Exchange rejection made additional API requests.');
    li_smoke_check($before === get_option(TCSOCIAL_NETWORK_SETTINGS_OPTION) && array() === $GLOBALS['li_smoke']['option_writes'], 'Exchange failure replaced a saved connection.');
    $notice = li_smoke_notice(41);
    li_smoke_check(false !== strpos($notice, 'Fixture exchange rejected &amp; retry required.'), 'The exchange detail was lost between writer and notice reader.');
    li_smoke_private_text($notice . $url, array($state));
    li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_41'), 'Exchange error was not consumed by its notice.');
});

li_smoke_test('Successful OAuth preserves settings and the connection/publication paths still work with mocked HTTP', function () {
    $before = li_smoke_reset();
    $state = li_smoke_state();
    set_transient('tcsocial_linkedin_oauth_error_41', 'Previous exchange failure', 90);
    set_transient('tcsocial_linkedin_oauth_error_99', 'Other administrator failure', 90);
    $GLOBALS['li_smoke']['current_user'] = 0;
    li_smoke_queue('POST', '/oauth/v2/accessToken', 200, array(
        'access_token' => 'fixture-new-access-do-not-display', 'expires_in' => 3600,
        'refresh_token' => 'fixture-refresh-do-not-display', 'refresh_token_expires_in' => 7200,
    ));
    li_smoke_queue('GET', '/rest/organizationAcls', 200, array('elements' => array(
        array('role' => 'ADMINISTRATOR', 'organization' => 'urn:li:organization:9999'),
        array('role' => 'CONTENT_ADMIN', 'organization' => 'urn:li:organization:4242'),
    )));
    li_smoke_queue('GET', '/rest/organizations/9999', 200, array('localizedName' => 'Other fixture organization', 'vanityName' => 'other-fixture'));
    li_smoke_queue('GET', '/rest/organizations/4242', 200, array('localizedName' => 'Selected fixture organization', 'vanityName' => 'selected-fixture'));
    $request = new WP_REST_Request(array('state' => $state, 'code' => 'fixture-code-do-not-display'));
    $url = li_smoke_redirect(function () use ($request) { tcsocial_linkedin_oauth_callback($request); });
    li_smoke_check('linkedin_connected' === li_smoke_query($url)['social_msg'], 'Successful OAuth did not reach the connection notice.');
    $after = get_option(TCSOCIAL_NETWORK_SETTINGS_OPTION);
    $config = $after['providers']['linkedin'];
    li_smoke_check('fixture-new-access-do-not-display' === tcsocial_network_decrypt_secret($config['access_token_enc']), 'The new access token was not stored encrypted.');
    li_smoke_check('fixture-refresh-do-not-display' === tcsocial_network_decrypt_secret($config['refresh_token_enc']), 'The refresh token was not stored encrypted.');
    li_smoke_check($config['token_expires_at'] > time() + 3000 && $config['token_expires_at'] <= time() + 3600, 'Token expiry was not updated.');
    li_smoke_check('4242' === $config['organization_id'] && 'Selected fixture organization' === $config['page_name'] && 1 === $config['enabled'], 'OAuth lost the selected organization.');
    foreach (array('client_id', 'client_secret_enc', 'api_version', 'publish_mode') as $key) {
        li_smoke_check($before['providers']['linkedin'][$key] === $config[$key], 'OAuth changed an unrelated connection setting.');
    }
    $before_other = $before; $after_other = $after;
    unset($before_other['providers']['linkedin'], $after_other['providers']['linkedin']);
    li_smoke_check($before_other === $after_other, 'OAuth altered templates, publication settings or another provider.');
    li_smoke_check(false === get_transient('tcsocial_linkedin_oauth_error_41') && 'Other administrator failure' === get_transient('tcsocial_linkedin_oauth_error_99'), 'Success did not clear only the initiating user\'s stale error.');
    li_smoke_check(4 === count($GLOBALS['li_smoke']['http_calls']), 'OAuth made an unexpected request or attempted to publish.');
    li_smoke_private_text($url . li_smoke_notice(41, 'linkedin_connected'), array($state));

    li_smoke_queue('GET', '/rest/organizations/4242', 200, array('localizedName' => 'Selected fixture organization', 'vanityName' => 'selected-fixture'));
    $connection = tcsocial_linkedin_test_connection($config);
    li_smoke_check(!is_wp_error($connection) && 'Selected fixture organization' === $connection['page_name'], 'Read-only connection testing regressed.');

    // This invokes the real publisher only against the fail-closed HTTP stub.
    li_smoke_queue('POST', '/rest/posts', 201, array(), array('x-restli-id' => 'urn:li:share:70001'));
    $published = tcsocial_linkedin_publish(array(
        'provider' => $config, 'message' => 'Fixture publication',
        'target_url' => 'https://example.invalid/fixture-article/', 'post' => new WP_Post(),
    ));
    li_smoke_check(!is_wp_error($published) && 'urn:li:share:70001' === $published['remote_id'], 'Publication no longer returns its remote identifier.');
    $last = $GLOBALS['li_smoke']['http_calls'][count($GLOBALS['li_smoke']['http_calls']) - 1];
    $body = json_decode($last['args']['body'], true);
    li_smoke_check('urn:li:organization:4242' === $body['author'] && 'PUBLISHED' === $body['lifecycleState'], 'Publication author or lifecycle changed.');
    li_smoke_check('https://example.invalid/fixture-article/' === $body['content']['article']['source'], 'Article publication lost its target link.');
    li_smoke_check('Bearer fixture-new-access-do-not-display' === $last['args']['headers']['Authorization'] && '202608' === $last['args']['headers']['Linkedin-Version'], 'Publication did not use the renewed token and configured API version.');
});

echo "LinkedIn OAuth smoke checks passed; no external HTTP requests were made.\n";
