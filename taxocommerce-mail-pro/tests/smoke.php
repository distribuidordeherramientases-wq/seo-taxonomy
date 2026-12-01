<?php
/**
 * Offline smoke: account encryption, validation and non-executing MIME parsing.
 *
 * Run: php taxocommerce-mail-pro/tests/smoke.php
 */
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['tcmailpro_options'] = array();
function wp_salt( $scheme ) { return 'test-only-deterministic-salt-' . $scheme; }
function current_user_can( $capability ) { return 'manage_options' === $capability; }
function get_option( $name, $default = false ) { return isset( $GLOBALS['tcmailpro_options'][$name] ) ? $GLOBALS['tcmailpro_options'][$name] : $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['tcmailpro_options'][$name] = $value; return true; }
function wp_generate_uuid4() { return '90000000-0000-4000-8000-000000000001'; }
function absint( $value ) { return abs( (int) $value ); }
function sanitize_email( $value ) { return strtolower( filter_var( $value, FILTER_SANITIZE_EMAIL ) ); }
function is_email( $value ) { return (bool) filter_var( $value, FILTER_VALIDATE_EMAIL ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return preg_replace( '/[\x00-\x1f\x7f]/', '', strip_tags( (string) $value ) ); }
require_once dirname( __DIR__ ) . '/includes/class-tcmailpro-accounts.php';
require_once dirname( __DIR__ ) . '/includes/class-tcmailpro-diagnostics.php';
function __( $text, $domain = '' ) {
    if ( 'taxocommerce-mail-pro' === $domain ) {
        if ( ! empty( $GLOBALS['tcmailpro_test_translation'] ) ) { return 'i18n:' . $text; }
        return $GLOBALS['tcmailpro_test_catalog'][$text] ?? $text;
    }
    return $text;
}
require_once dirname( __DIR__ ) . '/includes/class-tcmailpro-imap.php';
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
$minimal = TCMAILPRO_Accounts::basic_defaults( array(
    'username' => 'support@shop.example',
    'imap_host' => 'mail.shop.example',
) );
assert_mail( 'support@shop.example' === $minimal['email'], 'Quick setup must use the complete address.' );
assert_mail( 'support' === $minimal['name'], 'Quick setup must derive a default display name.' );
assert_mail( 'mail.shop.example' === $minimal['smtp_host'] && 465 === $minimal['smtp_port'], 'Quick setup must retain optional SMTP functionality.' );
assert_mail( TCMAILPRO_Accounts::validate( $minimal ) !== false, 'Three-field quick setup must validate.' );
assert_mail( TCMAILPRO_Accounts::ready(), 'OpenSSL AES-256-GCM is required.' );
assert_mail( TCMAILPRO_Accounts::save( $input, 'local-test-secret' ), 'Cannot save first mailbox.' );
$saved = $GLOBALS['tcmailpro_options'][TCMAILPRO_Accounts::OPTION];
assert_mail( 1 === count( $saved ) && false === strpos( serialize( $saved ), 'local-test-secret' ), 'Password leaked into stored account.' );
$id = $saved[0]['id'];
assert_mail( 'local-test-secret' === TCMAILPRO_Accounts::credentials( $id )['password'], 'Encrypted password cannot be recovered.' );
assert_mail( TCMAILPRO_Accounts::save( $input, '', $id ), 'Editing the mailbox did not retain password.' );
assert_mail( 'local-test-secret' === TCMAILPRO_Accounts::credentials( $id )['password'], 'Password retention changed the secret.' );
$invalid = $input;
$invalid['imap_host'] = 'localhost';
assert_mail( false === TCMAILPRO_Accounts::save( $invalid, 'x' ), 'Unsafe localhost hostname accepted.' );
$invalid = $input;
$invalid['smtp_port'] = 25;
assert_mail( false === TCMAILPRO_Accounts::save( $invalid, 'x' ), 'Unencrypted SMTP port accepted.' );
$parsed = TCMAILPRO_IMAP::parse_message("From: Customer <client@example.test>\r\nSubject: =?UTF-8?B?UHJ1ZWJh?=\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . base64_encode( "Hola, necesito ayuda\n" ) );
assert_mail( false !== strpos( $parsed['subject'], 'Prueba' ) && false !== strpos( $parsed['body'], 'Hola, necesito ayuda' ), 'MIME/plain-text parsing failed.' );
$parts = 'TEST_SEPARATOR';
$multipart = "From: customer@example.test\r\nContent-Type: multipart/alternative; boundary=\"{$parts}\"\r\n\r\n"
    . "--{$parts}\r\nContent-Type: text/plain\r\n\r\nPreferred plain part\r\n"
    . "--{$parts}\r\nContent-Type: text/html\r\n\r\n<img src='https://tracker.example/x'>HTML\r\n--{$parts}--\r\n";
$parsed = TCMAILPRO_IMAP::parse_message( $multipart );
assert_mail( 'Preferred plain part' === $parsed['body'], 'Multipart alternative should use text/plain.' );
assert_mail( TCMAILPRO_Accounts::remove( $id ) && 0 === count( TCMAILPRO_Accounts::public_list() ), 'Disconnecting mailbox failed.' );
assert_mail( array( 1, 2 ) === TCMAILPRO_IMAP::safe_uids( array( '1', '2', '1' ) ), 'Unique selected UIDs are not validated.' );
assert_mail( array() === TCMAILPRO_IMAP::safe_uids( array( '1', '0' ) ), 'Invalid UID must reject whole selection.' );
assert_mail( TCMAILPRO_IMAP::valid_folder_name( 'My Archive 2026' ), 'Personal folder should be permitted.' );
assert_mail( ! TCMAILPRO_IMAP::valid_folder_name( 'INBOX' ), 'System folder must not be renamable.' );
assert_mail( ! TCMAILPRO_IMAP::valid_folder_name( '../tmp' ), 'Unsafe folder name accepted.' );
assert_mail( 'Sent' === TCMAILPRO_IMAP::special_folder( array( 'Sent' => array( 'sent' => true ) ), 'sent' ), 'Sent folder detection failed.' );
echo "PASS: Pro independent encrypted accounts, MIME, safe UIDs, safe folders and mailbox operation guards.\n";

assert_mail( 'imap_auth_rejected' === TCMAILPRO_IMAP::command_rejection( 'T00001 NO Authentication failed', 'T00001', 'authentication' ), 'LOGIN NO classification' );
assert_mail( 'imap_protocol_rejected' === TCMAILPRO_IMAP::command_rejection( 'T00001 BAD Invalid command', 'T00001', 'authentication' ), 'LOGIN BAD classification' );
assert_mail( 'imap_inbox_rejected' === TCMAILPRO_IMAP::command_rejection( 'T00002 NO Mailbox unavailable', 'T00002', 'inbox' ), 'INBOX rejection classification' );
assert_mail( 'imap_dns_failed' === TCMAILPRO_IMAP::socket_failure( 0, 'getaddrinfo failed' ), 'DNS classification' );
assert_mail( 'imap_tcp_failed' === TCMAILPRO_IMAP::socket_failure( 111, 'Connection refused' ), 'TCP classification' );
assert_mail( 'imap_timeout' === TCMAILPRO_IMAP::socket_failure( 110, 'Timed out' ), 'Timeout classification' );
assert_mail( ! TCMAILPRO_Diagnostics::known( 'raw secret' ), 'Unknown diagnostics rejected' );
// External error text and IMAP replies must never become exception messages or diagnostic codes.
$remote_marker = '<script>alert("remote-secret")</script>';
foreach ( array( 0, 60, 110, 111, 10060 ) as $errno ) {
    foreach ( array( $remote_marker, 'getaddrinfo ' . $remote_marker ) as $remote_error ) {
        $code = TCMAILPRO_IMAP::socket_failure( $errno, $remote_error );
        assert_mail( in_array( $code, array( 'imap_dns_failed', 'imap_timeout', 'imap_tcp_failed' ), true ) && TCMAILPRO_Diagnostics::known( $code ), 'Socket error maps only to a fixed known identifier.' );
    }
}
foreach ( array( 'authentication', 'inbox', 'other' ) as $phase ) {
    foreach ( array( 'NO', 'BAD', 'NO [PRIVACYREQUIRED]' ) as $reply ) {
        $code = TCMAILPRO_IMAP::command_rejection( 'T00001 ' . $reply . ' ' . $remote_marker, 'T00001', $phase );
        assert_mail( in_array( $code, array( 'imap_auth_rejected', 'imap_auth_policy', 'imap_protocol_rejected', 'imap_inbox_rejected', 'imap_command_rejected' ), true ), 'IMAP rejection maps only to a fixed internal identifier.' );
    }
}
echo "PASS: diagnostic classification.\n";

// The saved diagnostic remains unchanged when the administrator changes locale.
require_once dirname( __DIR__ ) . '/includes/class-tcmailpro-autocheck.php';
$GLOBALS['tcmailpro_test_translation'] = true;
$display_row = new ReflectionMethod( 'TCMAILPRO_Autocheck', 'display_row' );
$display_row->setAccessible( true );
$row = array( 'check' => 'official_plugin_check', 'status' => 'warning', 'details' => 'This is an internal static syntax scan, not an official WordPress Plugin Check or security audit.' );
$original = $row;
$display = $display_row->invoke( null, $row );
assert_mail( 'i18n:Official Plugin Check' === $display['check'] && 'i18n:Warning' === $display['status'] && 0 === strpos( $display['details'], 'i18n:' ), 'Static diagnostic labels must be localized.' );
assert_mail( $original === $row, 'Stored diagnostic row must not be changed.' );
$row = array( 'check' => 'support@example.test / IMAP', 'status' => 'error', 'details' => 'Old locale message', 'code' => 'imap_auth_rejected', 'stage' => 'authentication', 'tested_at' => '2026-11-29T10:00:00+00:00' );
$original = $row;
$display = $display_row->invoke( null, $row );
assert_mail( $row['check'] === $display['check'] && 'i18n:Error' === $display['status'] && TCMAILPRO_Diagnostics::message( 'imap_auth_rejected' ) . ' [i18n:Authentication] ' . $row['tested_at'] === $display['details'], 'Account diagnostic must use current locale and preserve stage date.' );
assert_mail( $original === $row, 'Account evidence must remain unchanged.' );
$row = array( 'check' => 'support@example.test / Configuración', 'status' => 'ok', 'details' => 'Old locale message', 'code' => 'configuration_ok' );
$display = $display_row->invoke( null, $row );
assert_mail( 'support@example.test / i18n:Configuration' === $display['check'], 'Saved configuration label must use current locale.' );
$row = array( 'check' => 'future_check', 'status' => 'future_status', 'details' => 'Future detail' );
assert_mail( $row === $display_row->invoke( null, $row ), 'Unknown legacy fields must remain visible.' );
unset( $GLOBALS['tcmailpro_test_translation'] );
echo "PASS: localized Autocheck presentation and stable saved reports.\n";

require_once __DIR__ . '/i18n-smoke.php';
