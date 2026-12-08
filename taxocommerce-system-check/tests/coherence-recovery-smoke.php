<?php
/**
 * Offline checkpoint and lost-response regression for manual Coherence checks.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
require __DIR__ . '/coherence-smoke.php';

define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['tcs_runs'] = array();
$GLOBALS['tcs_user'] = 1;
$GLOBALS['tcs_probes'] = 0;
$GLOBALS['tcs_http_status'] = 200;
function get_current_user_id() { return $GLOBALS['tcs_user']; }
function get_transient( $key ) { return $GLOBALS['tcs_runs'][ $key ] ?? false; }
function set_transient( $key, $value, $ttl ) { $GLOBALS['tcs_runs'][ $key ] = $value; return true; }
function update_option( $key, $value, $autoload ) { return true; }
function wp_generate_uuid4() { static $count = 0; return 'run-' . ++$count; }
function __( $message, $domain ) { return $message; }
function is_wp_error( $value ) { return false; }
function wp_safe_remote_get( $url, $args ) {
    ++$GLOBALS['tcs_probes'];
    return array( 'response' => $GLOBALS['tcs_http_status'], 'body' => '<html lang="es"><body><nav class="main"><a href="/a/catalog/">Herramientas</a></nav></body></html>' );
}
function wp_remote_retrieve_response_code( $response ) { return $response['response']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }
function wp_remote_retrieve_header( $response, $header ) { return 'text/html'; }

$method = new ReflectionMethod( 'TaxoCommerce_System_Check_Coherence', 'command' );
if ( PHP_VERSION_ID < 80100 ) {
    $method->setAccessible( true );
}
$call = static function ( $command, $token = '', $index = 0, $json = '' ) use ( $method ) {
    return $method->invoke( null, $command, $json, $token, $index );
};
$checkpoints = static function () {
    $GLOBALS['tcs_runs']['tcs_coherence_1']['next_at'] = 0;
    $GLOBALS['tcs_runs']['tcs_coherence_next_probe'] = 0;
};

$start = $call( 'start', '', 0, json_encode( array( $profile, $other ) ) );
tcs_coherence_assert( 200 === $start['status'], 'start manual run' );
$token = $start['data']['token'];
tcs_coherence_assert( 409 === $call( 'start', '', 0, json_encode( array( $profile ) ) )['status'], 'cannot replace live run' );
$first = $call( 'step', $token, 0 );
tcs_coherence_assert( 1 === $first['data']['report']['processed'] && 1 === $GLOBALS['tcs_probes'], 'first checkpoint' );
$replay = $call( 'step', $token, 0 );
tcs_coherence_assert( 200 === $replay['status'] && 1 === $replay['data']['report']['processed'] && 1 === $GLOBALS['tcs_probes'], 'lost step response is idempotent even during cooldown' );
$saved = $call( 'status' );
tcs_coherence_assert( $token === $saved['data']['token'] && 1 === $saved['data']['report']['processed'] && ! empty( $saved['data']['report']['updated_at'] ), 'recover own token, checkpoint and timestamp' );
tcs_coherence_assert( 409 === $call( 'status', 'wrong' )['status'], 'old tab cannot recover replacement token' );
$GLOBALS['tcs_user'] = 2;
tcs_coherence_assert( null === $call( 'status' )['data']['report'] && 409 === $call( 'stop', $token )['status'], 'other administrator isolated' );
$GLOBALS['tcs_user'] = 1;
$paused = $call( 'pause', $token );
tcs_coherence_assert( 'paused' === $paused['data']['report']['status'], 'pause persisted' );
tcs_coherence_assert( 'paused' === $call( 'step', $token, 1 )['data']['report']['status'] && 1 === $GLOBALS['tcs_probes'], 'stale browser cannot advance paused run' );
tcs_coherence_assert( 'running' === $call( 'resume', $token )['data']['report']['status'], 'resume same saved run' );
$checkpoints();
$GLOBALS['tcs_http_status'] = 503;
$distress = $call( 'step', $token, 1 );
tcs_coherence_assert( 'paused' === $distress['data']['report']['status'] && 2 === $distress['data']['report']['processed'], 'protective HTTP pause persisted before response' );
$stopped = $call( 'stop', $token );
tcs_coherence_assert( 'stopped' === $stopped['data']['report']['status'] && 2 === $stopped['data']['report']['processed'], 'stop paused run without losing results' );
tcs_coherence_assert( 'stopped' === $call( 'stop', $token )['data']['report']['status'] && 'stopped' === $call( 'resume', $token )['data']['report']['status'], 'terminal run cannot be resurrected' );
$replacement = $call( 'start', '', 0, json_encode( array( $profile ) ) );
tcs_coherence_assert( 200 === $replacement['status'] && $token !== $replacement['data']['token'], 'new run allowed after stop' );
tcs_coherence_assert( 409 === $call( 'step', $token, 2 )['status'], 'old token rejected after replacement' );
$token = $replacement['data']['token'];
// Simulate an existing pre-upgrade running transient without updated_at.
unset( $GLOBALS['tcs_runs']['tcs_coherence_1']['updated_at'] );
$old = $call( 'status' );
tcs_coherence_assert( $old['data']['report']['updated_at'] === $old['data']['report']['started_at'], 'legacy checkpoint timestamp fallback' );
$GLOBALS['tcs_http_status'] = 200;
$checkpoints();
$call( 'step', $token, 0 );
$checkpoints();
$done = $call( 'step', $token, 1 );
tcs_coherence_assert( 'complete' === $done['data']['report']['status'] && 2 === $done['data']['report']['processed'], 'resume to completion' );
tcs_coherence_assert( 'complete' === $call( 'step', $token, 1 )['data']['report']['status'], 'lost final response reconciled' );
unset( $GLOBALS['tcs_runs']['tcs_coherence_1'] );
$expired = $call( 'status', $token );
tcs_coherence_assert( 200 === $expired['status'] && '' === $expired['data']['token'] && null === $expired['data']['report'], 'expired checkpoint clears stale controls' );
echo "PASS: coherence recovery, saved checkpoints, authenticated scope, lost responses, pause/resume/stop and terminal state.\n";
