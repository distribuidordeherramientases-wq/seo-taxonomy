<?php
/** Offline fixtures: exact identity, variants and contradictory evidence. */
define( 'ABSPATH', __DIR__ );
function wp_parse_url( $value ) { return parse_url( $value ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function add_query_arg( $params, $url ) { return $url . '?' . http_build_query( $params ); }
function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['indexed_requests'][] = array( $url, $args );
	$fixture = ! empty( $GLOBALS['indexed_queue'] ) ? array_shift( $GLOBALS['indexed_queue'] ) : $GLOBALS['indexed_fixture'];
	return array( 'code' => 200, 'body' => json_encode( $fixture ) );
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
$target = 'https://shop.example/heater-pump-p_010835814456';
indexed_assert( 'site:shop.example "010835814456"' === TCSUP_Indexed_Stock::query( $target, '12 V fuel pump', 'google' ), 'query public product reference' );
indexed_assert( 'site:shop.example 12 V fuel pump' === TCSUP_Indexed_Stock::query( $target, '12 V fuel pump', 'scraper_google' ), 'independent title search' );
indexed_assert( TCSUP_Indexed_Stock::identity( $url ) === TCSUP_Indexed_Stock::identity( $url . '&utm_source=google&srsltid=abc' ), 'only known tracking removed' );
indexed_assert( TCSUP_Indexed_Stock::identity( $url ) !== TCSUP_Indexed_Stock::identity( $url . '&country=FR' ), 'retain market' );
indexed_assert( 'available' === TCSUP_Indexed_Stock::marker( 'In stock online and nearby' ), 'commercial stock label' );
indexed_assert( '' === TCSUP_Indexed_Stock::marker( 'Available in other variants' ), 'not neighbouring variants' );
$commercial = array( 'product_results' => array( 'stores' => array(
	array( 'link' => $other, 'details_and_offers' => array( 'In stock online' ) ),
	array( 'link' => $url . '&srsltid=abc', 'details_and_offers' => array( 'Out of stock online', 'Free delivery' ), 'price' => '100' ),
	array( 'link' => 'https://another.example/item?variant=12', 'details_and_offers' => array( 'In stock online' ) ),
) ) );
$observed = TCSUP_Indexed_Stock::observation( $commercial, $url );
indexed_assert( 'unavailable' === $observed['status'] && 1 === $observed['matches'] && 3 === $observed['results'], 'official seller and exact variant only' );
indexed_assert( array( 'Out of stock online' ) === $observed['evidence'], 'no price or unrelated shipping data' );
$shopping = array( 'search_metadata' => array( 'status' => 'Success' ), 'shopping_results' => array( array( 'source' => 'Shop', 'title' => '12 V diesel fuel pump', 'immersive_product_page_token' => 'token123=' ) ) );
$commercial['search_metadata'] = array( 'status' => 'Success', 'created_at' => '2026-12-04 10:30:00 UTC' );
$GLOBALS['indexed_queue'] = array( $shopping, $commercial );
$GLOBALS['indexed_requests'] = array();
$result = TCSUP_Indexed_Stock::search( $url, 'google_shopping', 'es-ES', 'fixture-secret', '12 V diesel fuel pump', 'Shop' );
indexed_assert( 'unavailable' === $result['status'] && 2 === count( $GLOBALS['indexed_requests'] ) && 2 === count( $result['attempts'] ), 'shopping then exact seller details, bounded' );
parse_str( parse_url( $GLOBALS['indexed_requests'][1][0], PHP_URL_QUERY ), $params );
indexed_assert( 'google_immersive_product' === $params['engine'] && 'token123=' === $params['page_token'], 'detail endpoint' );
indexed_assert( false === strpos( json_encode( $result ), 'fixture-secret' ), 'no secret in diagnostics' );
$GLOBALS['indexed_fixture'] = array( 'organic_results' => array( array( 'link' => $url, 'snippet' => 'Agotado' ) ) );
$GLOBALS['indexed_requests'] = array();
$result = TCSUP_Indexed_Stock::search( $url, 'scraper_google', 'es-ES', 'fixture-secret', '12 V fuel pump' );
indexed_assert( 'unavailable' === $result['status'] && 1 === count( $GLOBALS['indexed_requests'] ), 'independent search JSON without SerpApi metadata' );
indexed_assert( 0 === strpos( $GLOBALS['indexed_requests'][0][0], 'https://api.scraperapi.com/structured/google/search?' ), 'fixed alternative endpoint' );
$GLOBALS['indexed_fixture'] = array( 'search_metadata' => array( 'status' => 'Success' ), 'shopping_results' => array() );
$result = TCSUP_Indexed_Stock::search( $url, 'google_shopping', 'es-ES', 'fixture-secret', '12 V pump' );
indexed_assert( 'no_match' === $result['status'] && 0 === $result['results'], 'no offer is not an out-of-stock assertion' );
indexed_assert( 'es-ES' === TCSUP_Indexed_Stock::market_for_row( 'ES', 'es-ES' ), 'Spanish product remains Spanish' );
indexed_assert( 'fr-FR' === TCSUP_Indexed_Stock::market_for_row( 'FR', 'es-ES' ), 'same SKU in France uses French market' );
indexed_assert( 'en-GB' === TCSUP_Indexed_Stock::market_for_row( 'GB', 'es-ES' ), 'British market' );
indexed_assert( 'nl-NL' === TCSUP_Indexed_Stock::market_for_row( '', 'nl-NL' ), 'explicit market for row without country' );
indexed_assert( '' === TCSUP_Indexed_Stock::market_for_row( 'ES-AF', 'es-ES' ), 'invalid origin not confused with commercial context' );
indexed_assert( '' === TCSUP_Indexed_Stock::market_for_row( 'ES', 'invalid' ), 'invalid market not guessed' );
echo "Suppliers indexed stock smoke passed\n";
