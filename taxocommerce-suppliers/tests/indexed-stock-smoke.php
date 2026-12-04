<?php
/** Offline fixtures: exact identity, variants and contradictory evidence. */
define( 'ABSPATH', __DIR__ );
function wp_parse_url( $value ) { return parse_url( $value ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function add_query_arg( $params, $url ) { return $url . '?' . http_build_query( $params ); }
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['indexed_requests'][] = array( $url, $args );
	return array( 'code' => 200, 'body' => json_encode( $GLOBALS['indexed_fixture'] ) );
}
function is_wp_error( $value ) { return false; }
function wp_remote_retrieve_response_code( $value ) { return $value['code']; }
function wp_remote_retrieve_body( $value ) { return $value['body']; }
require_once dirname( __DIR__ ) . '/includes/class-tcsup-indexed-stock.php';
function indexed_assert( $value, $message ) {
	if ( ! $value ) {
		fwrite( STDERR, 'FAIL indexed stock: ' . $message . "\n" );
		exit( 1 );
	}
}
$url = 'https://shop.example/item?variant=12';
$other = 'https://shop.example/item?variant=24';
$body = array( 'organic_results' => array(
	array( 'link' => $other, 'snippet' => 'En stock' ),
	array( 'link' => $url, 'snippet' => 'Agotado.' ),
) );
indexed_assert( 'unavailable' === TCSUP_Indexed_Stock::observation( $body, $url )['status'], 'exact product only' );
$body['organic_results'][] = array( 'link' => $url, 'rich_snippet' => array( 'top' => array( 'extensions' => array( 'En stock' ) ) ) );
indexed_assert( 'ambiguous' === TCSUP_Indexed_Stock::observation( $body, $url )['status'], 'conflicting signals' );
indexed_assert( 'no_match' === TCSUP_Indexed_Stock::observation( $body, 'https://shop.example/item' )['status'], 'different query is not same variant' );
indexed_assert( 'unknown' === TCSUP_Indexed_Stock::observation( array( 'organic_results' => array( array( 'link' => $url, 'snippet' => 'Other versions available' ) ) ), $url )['status'], 'no inference from prose' );
indexed_assert( 'unavailable' === TCSUP_Indexed_Stock::marker( 'No disponible' ), 'negation' );
indexed_assert( '' === TCSUP_Indexed_Stock::identity( 'https://name:secret@shop.example/item' ), 'reject credentials' );
indexed_assert( '' === TCSUP_Indexed_Stock::identity( 'https://shop.example/item#variant=12' ), 'reject fragment variant' );
$GLOBALS['indexed_requests'] = array();
$GLOBALS['indexed_fixture'] = array( 'search_metadata' => array( 'status' => 'Success', 'created_at' => '2026-12-04 09:00:00 UTC' ), 'organic_results' => array( array( 'link' => $url, 'snippet' => 'Agotado' ) ) );
$result = TCSUP_Indexed_Stock::search( $url, 'bing', 'es-ES', 'fixture-secret' );
indexed_assert( 'unavailable' === $result['status'] && 1 === count( $GLOBALS['indexed_requests'] ), 'one search with evidence' );
$request = $GLOBALS['indexed_requests'][0];
parse_str( parse_url( $request[0], PHP_URL_QUERY ), $params );
indexed_assert( 'site:shop.example/item' === $params['q'] && 'es-ES' === $params['mkt'] && 0 === $request[1]['redirection'], 'bounded market request without supplier query' );
indexed_assert( false === strpos( json_encode( $result ), 'fixture-secret' ), 'secret not exposed' );
$GLOBALS['indexed_fixture'] = array( 'error' => 'fixture-secret' );
$result = TCSUP_Indexed_Stock::search( $url, 'google', 'es-ES', 'fixture-secret' );
indexed_assert( 'error' === $result['status'] && false === strpos( json_encode( $result ), 'fixture-secret' ), 'API errors do not leak key or confirm stock' );
echo "Suppliers indexed stock smoke passed\n";
