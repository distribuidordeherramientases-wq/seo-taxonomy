<?php
/**
 * Offline smoke: account encryption, validation and non-executing MIME parsing.
 *
 * Run: php taxocommerce-mail-lite/tests/smoke.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['tcmail_options'] = array();
function wp_salt( $scheme ) { return 'test-only-deterministic-salt-' . $scheme; }
function current_user_can( $capability ) { return 'manage_options' === $capability && empty( $GLOBALS['tcmail_deny_admin'] ); }
function get_option( $name, $default = false ) { return isset( $GLOBALS['tcmail_options'][$name] ) ? $GLOBALS['tcmail_options'][$name] : $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['tcmail_options'][$name] = $value; return true; }
function wp_generate_uuid4() { static $i = 0; return sprintf( '90000000-0000-4000-8000-%012d', ++$i ); }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_email( $value ) { return strtolower( filter_var( $value, FILTER_SANITIZE_EMAIL ) ); }
function is_email( $value ) { return (bool) filter_var( $value, FILTER_VALIDATE_EMAIL ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return preg_replace( '/[\x00-\x1f\x7f]/', '', strip_tags( (string) $value ) ); }
require_once dirname( __DIR__ ) . '/includes/class-tcmail-accounts.php';
require_once dirname( __DIR__ ) . '/includes/class-tcmail-imap.php';
function assert_mail( $value, $message ) {
    if ( ! $value ) {
        fwrite( STDERR, "FAIL: $message\n" );
        exit( 1 );
    }
}
$input = array(
    'name' => 'Store support', 'email' => 'support@shop.example',
    'username' => 'support@shop.example', 'imap_host' => 'mail.shop.example',
    'smtp_host' => 'mail.shop.example', 'smtp_port' => 465,
);
$minimal = TCMAIL_Accounts::basic_defaults( array(
    'username' => 'support@shop.example',
    'imap_host' => 'mail.shop.example',
) );
assert_mail( 'support@shop.example' === $minimal['email'], 'Quick setup must use the complete address.' );
assert_mail( 'support' === $minimal['name'], 'Quick setup must derive a default display name.' );
assert_mail( 'mail.shop.example' === $minimal['smtp_host'] && 465 === $minimal['smtp_port'], 'Quick setup must retain optional SMTP functionality.' );
assert_mail( TCMAIL_Accounts::validate( $minimal ) !== false, 'Three-field quick setup must validate.' );
assert_mail( TCMAIL_Accounts::ready(), 'OpenSSL AES-256-GCM is required.' );
assert_mail( TCMAIL_Accounts::save( $input, 'local-test-secret' ), 'Cannot save first mailbox.' );
$saved = $GLOBALS['tcmail_options'][TCMAIL_Accounts::OPTION];
assert_mail( 1 === count( $saved ) && false === strpos( serialize( $saved ), 'local-test-secret' ), 'Password leaked into stored account.' );
$id = $saved[0]['id'];
assert_mail( 'local-test-secret' === TCMAIL_Accounts::credentials( $id )['password'], 'Encrypted password cannot be recovered.' );
assert_mail( TCMAIL_Accounts::save( $input, '', $id ), 'Editing the mailbox did not retain password.' );
assert_mail( 'local-test-secret' === TCMAIL_Accounts::credentials( $id )['password'], 'Password retention changed the secret.' );
$invalid = $input;
$invalid['imap_host'] = 'localhost';
assert_mail( false === TCMAIL_Accounts::save( $invalid, 'x' ), 'Unsafe localhost hostname accepted.' );
$invalid = $input;
$invalid['smtp_port'] = 25;
assert_mail( false === TCMAIL_Accounts::save( $invalid, 'x' ), 'Unencrypted SMTP port accepted.' );
$parsed = TCMAIL_IMAP::parse_message("From: Customer <client@example.test>\r\nSubject: =?UTF-8?B?UHJ1ZWJh?=\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode( "Hola, necesito ayuda\n" ) );
assert_mail( false !== strpos( $parsed['subject'], 'Prueba' ) && false !== strpos( $parsed['body'], 'Hola, necesito ayuda' ), 'MIME/plain-text parsing failed.' );
$parts = 'TEST_SEPARATOR';
$multipart = "From: customer@example.test\r\nContent-Type: multipart/alternative; boundary=\"{$parts}\"\r\n\r\n"
    . "--{$parts}\r\nContent-Type: text/plain\r\n\r\nPreferred plain part\r\n"
    . "--{$parts}\r\nContent-Type: text/html\r\n\r\n<img src='https://tracker.example/x'>HTML\r\n--{$parts}--\r\n";
$parsed = TCMAIL_IMAP::parse_message( $multipart );
assert_mail( 'Preferred plain part' === $parsed['body'], 'Multipart alternative should use text/plain.' );
assert_mail( TCMAIL_Accounts::remove( $id ) && 0 === count( TCMAIL_Accounts::public_list() ), 'Disconnecting mailbox failed.' );
echo "PASS: encrypted account storage, mailbox validation and basic MIME reading.\n";

// The same menu registration is used before and after Core activation.
function __( $text, $domain = '' ) {
    if ( 'taxocommerce-mail-lite' === $domain ) {
        return $GLOBALS['tcmail_test_catalog'][$text] ?? $text;
    }
    return $text;
}
function add_menu_page( ...$args ) { $GLOBALS['tcmail_menus'][] = $args; }
function add_submenu_page( ...$args ) { throw new RuntimeException( 'Lite must not register a submenu.' ); }
require_once dirname( __DIR__ ) . '/includes/class-tcmail-admin.php';
TCMAIL_Admin::menu();
define( 'TAXOCOMMERCE_CORE_VERSION', 'test' );
TCMAIL_Admin::menu();
assert_mail( 2 === count( $GLOBALS['tcmail_menus'] ), 'Menu must be registered in both configurations.' );
foreach ( $GLOBALS['tcmail_menus'] as $menu ) {
    assert_mail( 'taxocommerce-mail' === $menu[3] && 'manage_options' === $menu[2], 'Menu route or permission changed.' );
}
function add_action( $hook, $callback, ...$args ) { $GLOBALS['tcmail_test_actions'][$hook][] = $callback; }
function add_filter( $hook, $callback ) { $GLOBALS['tcmail_filters'][$hook] = $callback; }
function wp_unslash( $value ) { return $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
require_once dirname( __DIR__ ) . '/includes/admin-branding.php';
$_GET['page'] = 'taxocommerce-mail';
assert_mail( ' tc-family-screen' === $GLOBALS['tcmail_filters']['admin_body_class']( '' ), 'Lite branding must be visible on its own route.' );
$_GET['page'] = 'taxocommerce-mail-pro';
assert_mail( '' === $GLOBALS['tcmail_filters']['admin_body_class']( '' ), 'Lite branding must not appear on Pro.' );
unset( $_GET['page'] );
echo "PASS: independent Lite menu with and without Core, isolated branding.\n";

require_once __DIR__ . '/i18n-smoke.php';


// Regression for WordPress.org review #3594: no artificial account quota.
for ( $i = 0; $i < 25; $i++ ) {
    $mailbox = $input;
    $mailbox['email'] = $mailbox['username'] = 'account' . $i . '@shop.example';
    assert_mail( TCMAIL_Accounts::save( $mailbox, 'local-test-secret' ), 'Mailbox quota regression.' );
}
assert_mail( 25 === count( TCMAIL_Accounts::public_list() ), 'Every configured mailbox must remain accessible.' );

// Verify fail-closed read authorization without contacting an IMAP server.
if ( ! function_exists( 'wp_die' ) ) {
    function wp_die( $message, $title = '', $args = array() ) { throw new RuntimeException( $message ); }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $message, $domain = '' ) { return $message; }
}
if ( ! function_exists( 'wp_verify_nonce' ) ) {
    function wp_verify_nonce( $nonce, $action ) { return 'valid-test-nonce' === $nonce && 'tcmail_read' === $action; }
}
foreach ( array( array(), array( '_wpnonce' => 'invalid' ), array( '_wpnonce' => array( 'valid-test-nonce' ) ) ) as $query ) {
    $_GET = $query;
    $blocked = false;
    try {
        TCMAIL_Admin::require_read();
    } catch ( RuntimeException $error ) {
        $blocked = true;
    }
    assert_mail( $blocked, 'Private read must reject missing, invalid or malformed nonce.' );
}
$_GET = array( '_wpnonce' => 'valid-test-nonce' );
TCMAIL_Admin::require_read();
$GLOBALS['tcmail_deny_admin'] = true;
$blocked = false;
try {
    TCMAIL_Admin::require_read();
} catch ( RuntimeException $error ) {
    $blocked = true;
}
assert_mail( $blocked, 'A nonce alone must not grant access.' );
unset( $GLOBALS['tcmail_deny_admin'] );
$_GET = array();
echo "PASS: more than 20 mailboxes, GET nonce validation and administrator permissions.\n";
