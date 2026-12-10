<?php
/** Publication lifecycle, authorization, exports and simultaneous writer regression. */
require __DIR__ . '/header-renderer-smoke.php';
define( 'TCT_VERSION', '0.4.48-test' );
define( 'TCT_URL', 'https://example.test/wp-content/plugins/taxocommerce-templates/' );
class WP_Error {
    private $code;
    private $message;
    public function __construct( $code, $message ) { $this->code = $code; $this->message = $message; }
    public function get_error_message() { return $this->message; }
    public function get_error_code() { return $this->code; }
}
class Header_Test_Response extends Exception {
    public $data;
    public function __construct( $data ) { $this->data = $data; parent::__construct( 'Response' ); }
}
$GLOBALS['header_options'] = array();
$GLOBALS['header_cache_invalidations'] = array();
$GLOBALS['header_authorized'] = true;
$GLOBALS['header_nonce_valid'] = true;
$GLOBALS['header_events'] = array();
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_option( $key, $fallback = false ) { return array_key_exists( $key, $GLOBALS['header_options'] ) ? $GLOBALS['header_options'][ $key ] : $fallback; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['header_options'][ $key ] = $value; return true; }
function maybe_serialize( $value ) { return serialize( $value ); }
function wp_cache_delete( $key, $group ) { $GLOBALS['header_cache_invalidations'][] = array( $key, $group ); }
function wp_generate_uuid4() { static $count = 0; return 'revision-' . ++$count; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function get_locale() { return 'es_ES'; }
function current_user_can( $cap ) { return 'manage_options' === $cap && $GLOBALS['header_authorized']; }
function check_admin_referer( $action ) { if ( ! $GLOBALS['header_nonce_valid'] ) { throw new Header_Test_Response( 'nonce' ); } }
function check_ajax_referer( $action, $key ) { check_admin_referer( $action ); }
function wp_unslash( $value ) { return $value; }
function wp_die( $message, $title = '', $args = array() ) { throw new Header_Test_Response( array( 'die' => $message, 'status' => $args['response'] ?? 500 ) ); }
function wp_send_json_error( $data, $status = 400 ) { throw new Header_Test_Response( array( 'success' => false, 'data' => $data, 'status' => $status ) ); }
function wp_send_json_success( $data ) { throw new Header_Test_Response( array( 'success' => true, 'data' => $data ) ); }
function wp_safe_redirect( $url ) { throw new Header_Test_Response( array( 'redirect' => $url ) ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $key, $value, $url = null ) {
    $args = is_array( $key ) ? $key : array( $key => $value );
    $base = is_array( $key ) ? $value : $url;
    return $base . '?' . http_build_query( $args );
}
function do_action( $hook, ...$args ) { $GLOBALS['header_events'][] = array( $hook, $args ); }
class Header_Test_WPDB {
    public $options = 'test_options';
    public $before_query;
    public function prepare( $query, ...$args ) {
        expect_render( preg_match_all( '/%[is]/', $query ) === count( $args ), 'all SQL values are parameterized' );
        return array( $query, $args );
    }
    public function query( $prepared ) {
        if ( $this->before_query ) { $callback = $this->before_query; $this->before_query = null; $callback(); }
        list( $sql, $args ) = $prepared;
        expect_render( 'test_options' === $args[0], 'only the options table is addressed' );
        if ( 0 === strpos( $sql, 'INSERT IGNORE' ) ) {
            list( , $key, $value, $autoload ) = $args;
            if ( array_key_exists( $key, $GLOBALS['header_options'] ) ) { return 0; }
        } else {
            list( , $value, $autoload, $key, $previous ) = $args;
            expect_render( false !== strpos( $sql, 'BINARY option_value = %s' ), 'revision comparison is binary' );
            if ( ! array_key_exists( $key, $GLOBALS['header_options'] ) || serialize( $GLOBALS['header_options'][ $key ] ) !== $previous ) { return 0; }
        }
        expect_render( ( 0 === strpos( $key, 'tct_header_publication_v1_' ) || 0 === strpos( $key, 'tct_footer_publication_v1_' ) || 0 === strpos( $key, 'tct_complement_' ) ) && 'no' === $autoload, 'writes stay in scoped non-autoload header/footer options' );
        $GLOBALS['header_options'][ $key ] = unserialize( $value );
        return 1;
    }
}
$wpdb = new Header_Test_WPDB();
require dirname( __DIR__ ) . '/includes/class-tct-header-publication.php';
function header_response( $callback ) {
    try { $callback(); } catch ( Header_Test_Response $result ) { return $result->data; }
    throw new RuntimeException( 'Expected endpoint response.' );
}
function publication_pair( $label ) {
    $layout = array( 'palette' => 'white', 'columns' => array( 100 ), 'blocks' => array( render_block_fixture( 'title', 'text', array( 'text' => $label ) ) ) );
    return array( 'desktop' => $layout, 'mobile' => $layout );
}
function revision_for( $market ) { return TCT_Header_Publication::state( $market )['revision']; }
$a = publication_pair( 'Cabecera A' );
$b = publication_pair( 'Cabecera B' );
expect_render( null === TCT_Header_Publication::active( 'ES' ), 'a fresh installation does not publish default drafts' );
expect_render( is_wp_error( TCT_Header_Publication::decode( '{invalid' ) ), 'invalid JSON rejected' );
expect_render( is_wp_error( TCT_Header_Publication::decode( str_repeat( 'x', TCT_Header_Publication::MAX_JSON_BYTES + 1 ) ) ), 'oversized payload rejected' );
expect_render( is_wp_error( TCT_Header_Publication::decode( '{"desktop":[],"mobile":"invalid"}' ) ), 'both device layouts must be arrays' );
expect_render( is_wp_error( TCT_Header_Publication::change( 'UNKNOWN', 'publish', $a, '' ) ), 'unknown market cannot become ES' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $a, '' ), 'first publication succeeds' );
$first_revision = revision_for( 'ES' );
$first_state = TCT_Header_Publication::state( 'ES' );
expect_render( $first_state['has_previous'] && null === $first_state['previous'], 'first publication can return to the original theme header' );
$GLOBALS['header_options'][ TCT_Header_Editor::OPTION ] = array( 'ES' => $b );
expect_render( 'Cabecera A' === TCT_Header_Publication::active( 'ES' )['desktop']['blocks'][0]['text'], 'editing a draft leaves the active snapshot unchanged' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'publish', $b, $first_revision ), 'second publication succeeds' );
expect_render( 'Cabecera A' === TCT_Header_Publication::state( 'ES' )['previous']['configuration']['desktop']['blocks'][0]['text'], 'prior snapshot is retained exactly' );
$before = serialize( $GLOBALS['header_options'] );
expect_render( is_wp_error( TCT_Header_Publication::change( 'ES', 'publish', $a, $first_revision ) ), 'a stale tab cannot overwrite the published revision' );
expect_render( $before === serialize( $GLOBALS['header_options'] ), 'conflict has no side effects' );
expect_render( true === TCT_Header_Publication::change( 'FR', 'publish', $a, '' ), 'market FR has independent publication' );
expect_render( 'Cabecera B' === TCT_Header_Publication::active( 'ES' )['desktop']['blocks'][0]['text'], 'FR publication cannot alter ES' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'restore', null, revision_for( 'ES' ) ), 'restore succeeds' );
expect_render( 'Cabecera A' === TCT_Header_Publication::active( 'ES' )['desktop']['blocks'][0]['text'], 'restore selects the actual previous composition' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'disable', null, revision_for( 'ES' ) ), 'disable succeeds' );
expect_render( null === TCT_Header_Publication::active( 'ES' ) && null !== TCT_Header_Publication::active( 'FR' ), 'disable affects only its own market' );
expect_render( $GLOBALS['header_options'][ TCT_Header_Editor::OPTION ]['ES'] === $b, 'restore and disable preserve the editor draft' );
expect_render( true === TCT_Header_Publication::change( 'ES', 'restore', null, revision_for( 'ES' ) ), 'disabled publication can be recovered' );
foreach ( array( publication_pair( '' ), array( 'desktop' => array( 'blocks' => array() ), 'mobile' => array( 'blocks' => array() ) ) ) as $empty ) {
    expect_render( is_wp_error( TCT_Header_Publication::change( 'ES', 'publish', $empty, revision_for( 'ES' ) ) ), 'actually empty layouts cannot replace a visible header' );
}
$before = serialize( $GLOBALS['header_options'] );
$audit = TCT_Header_Publication::audit( 'ES', $b );
expect_render( $before === serialize( $GLOBALS['header_options'] ), 'audit never persists the unsaved draft' );
$json = json_decode( $audit['json'], true );
expect_render( 1 === $json['schema_version'] && 'draft' === $json['scope'] && 'ES' === $json['market'], 'audit has an explicit version, scope and market' );
expect_render( $json['configuration'] === TCT_Header_Publication::layouts( $b ), 'JSON contains the normalized composition' );
expect_render( false !== strpos( $audit['html'], TCT_Header_Renderer::render_pair( $json['configuration'], 'ES' ) ) && $audit['html'] === $audit['preview'], 'HTML export and preview use the public renderer exactly' );
expect_render( false === strpos( $audit['json'], 'nonce' ) && false === strpos( $audit['html'], '<script' ), 'export has no admin tokens or executable scripts' );

// Simulate a competing write after the read but immediately before conditional UPDATE.
$wpdb->before_query = static function () { $GLOBALS['header_options']['tct_header_publication_v1_es']['revision'] = 'another-publisher'; };
expect_render( is_wp_error( TCT_Header_Publication::change( 'ES', 'publish', $b, revision_for( 'ES' ) ) ), 'simultaneous writer defeats the atomic UPDATE' );
expect_render( 'another-publisher' === revision_for( 'ES' ) && 'Cabecera A' === TCT_Header_Publication::active( 'ES' )['desktop']['blocks'][0]['text'], 'competing publication is not overwritten' );
$wpdb->before_query = static function () { $GLOBALS['header_options']['tct_header_publication_v1_de'] = array( 'revision' => 'first-winner', 'current' => null ); };
expect_render( is_wp_error( TCT_Header_Publication::change( 'DE', 'publish', $a, '' ) ), 'simultaneous first publication cannot be overwritten by INSERT' );
expect_render( 'first-winner' === revision_for( 'DE' ), 'atomic insertion preserves its winner' );

$_POST = array( 'action' => 'tct_header_audit', 'market' => 'ES', 'header_operation' => 'save', 'header_json' => json_encode( $b ) );
$GLOBALS['header_authorized'] = false;
expect_render( 403 === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) )['status'], 'audit requires administrator capability' );
$_POST['action'] = 'tct_header_publication';
expect_render( 403 === header_response( array( 'TCT_Header_Publication', 'handle' ) )['status'], 'restore requires administrator capability' );
$_POST['action'] = 'tct_header_save';
expect_render( isset( header_response( array( 'TCT_Header_Editor', 'save' ) )['die'] ), 'save/publication requires administrator capability' );
$GLOBALS['header_authorized'] = true;
$GLOBALS['header_nonce_valid'] = false;
$_POST['action'] = 'tct_header_audit';
expect_render( 'nonce' === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) ), 'audit requires nonce' );
$_POST['action'] = 'tct_header_save';
expect_render( 'nonce' === header_response( array( 'TCT_Header_Editor', 'save' ) ), 'save/publication requires nonce' );
$_POST['action'] = 'tct_header_publication';
expect_render( 'nonce' === header_response( array( 'TCT_Header_Publication', 'handle' ) ), 'restore/disable requires nonce' );
$GLOBALS['header_nonce_valid'] = true;
$_POST['action'] = 'tct_invalid_audit';
expect_render( 400 === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) )['status'], 'unknown audit action rejected' );
$_POST['action'] = 'tct_header_save';
$before_active = TCT_Header_Publication::active( 'ES' );
expect_render( isset( header_response( array( 'TCT_Header_Editor', 'save' ) )['redirect'] ), 'real save handler redirects after persistence' );
expect_render( $before_active === TCT_Header_Publication::active( 'ES' ), 'real save handler does not publish' );
$_POST['header_operation'] = 'publish';
$_POST['header_revision'] = revision_for( 'ES' );
expect_render( isset( header_response( array( 'TCT_Header_Editor', 'save' ) )['redirect'] ), 'real publish handler uses the submitted validated snapshot' );
expect_render( 'Cabecera B' === TCT_Header_Publication::active( 'ES' )['mobile']['blocks'][0]['text'], 'real handler publishes mobile as well as desktop' );
$_POST['action'] = 'tct_header_audit';
expect_render( true === header_response( array( 'TCT_Header_Publication', 'ajax_audit' ) )['success'], 'authorized AJAX audit responds successfully' );

// Accepting a style saves a draft JSON only; publishing requires the separate action.
$style_baseline = array(
    'desktop' => TCT_Header_Editor::config( 'ES', 'desktop' ),
    'mobile' => TCT_Header_Editor::config( 'ES', 'mobile' ),
);
$style_candidate = $style_baseline;
$style_candidate['desktop']['blocks'][0]['style'] = array( 'font_size' => 28, 'text_color' => '#123abc' );
$style_candidate['mobile']['blocks'][0]['style'] = array( 'font_size' => 18, 'text_color' => '#abcdef' );
$style_public_before = serialize( TCT_Header_Publication::active( 'ES' ) );
$style_post = array(
    'part' => 'header',
    'market' => 'ES',
    'draft_revision' => hash( 'sha256', wp_json_encode( $style_baseline ) ),
    'header_json' => wp_json_encode( $style_candidate ),
);
$_POST = $style_post;
$GLOBALS['header_authorized'] = false;
expect_render( 403 === header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) )['status'], 'style acceptance requires manage_options' );
$GLOBALS['header_authorized'] = true;
$GLOBALS['header_nonce_valid'] = false;
expect_render( 'nonce' === header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) ), 'style acceptance verifies its AJAX nonce' );
$GLOBALS['header_nonce_valid'] = true;
$style_success = header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) );
expect_render( $style_success['success'], 'style Accept persists a validated JSON draft' );
expect_render( 28 === TCT_Header_Editor::config( 'ES', 'desktop' )['blocks'][0]['style']['font_size'], 'desktop ID style is stored' );
expect_render( 18 === TCT_Header_Editor::config( 'ES', 'mobile' )['blocks'][0]['style']['font_size'], 'mobile ID style is independent' );
expect_render( $style_public_before === serialize( TCT_Header_Publication::active( 'ES' ) ), 'style Accept never changes a published header' );
expect_render( $style_success['data']['revision'] === hash( 'sha256', wp_json_encode( array(
    'desktop' => TCT_Header_Editor::config( 'ES', 'desktop' ),
    'mobile' => TCT_Header_Editor::config( 'ES', 'mobile' ),
) ) ), 'AJAX response exposes the next draft revision' );
expect_render( 409 === header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) )['status'], 'stale draft revision is rejected without overwriting newer style' );
$_POST['draft_revision'] = $style_success['data']['revision'];
$_POST['header_json'] = '{bad';
expect_render( 400 === header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) )['status'], 'invalid JSON cannot overwrite drafts' );
$_POST['header_json'] = str_repeat( 'x', TCT_Header_Publication::MAX_JSON_BYTES + 1 );
expect_render( 400 === header_response( array( 'TCT_Header_Editor', 'save_style_draft' ) )['status'], 'oversized draft rejected' );
expect_render( $style_public_before === serialize( TCT_Header_Publication::active( 'ES' ) ), 'failed writes do not publish' );

echo "Header publication: drafts, publish/restore/disable, markets, CAS races, export, capability and nonce PASS\n";
