<?php
/**
 * Exercise the real portable handlers, uploaded-file check and shutdown guard
 * over loopback HTTP. Only WordPress services and the database are fixtures.
 * Run: php taxocommerce-vocabulary-pro/tests/portable-write-guard-smoke.php
 */
if ( 'cli-server' === PHP_SAPI ) {
    define( 'ABSPATH', __DIR__ . '/' );
    define( 'DB_NAME', 'tcvp_portable_fixture' );
    define( 'OBJECT_K', 'OBJECT_K' );
    define( 'OBJECT', 'OBJECT' );
    define( 'ARRAY_A', 'ARRAY_A' );
    $GLOBALS['tcvp_fixture_dir'] = getenv( 'TCVP_PORTABLE_FIXTURE' );
    $GLOBALS['tcvp_redirect'] = '';
    $GLOBALS['tcvp_failure'] = null;
    $GLOBALS['tcvp_die'] = '';

    class TCVP_Portable_Database_Fixture {
        public $prefix = 'fixture_';
        public $last_error = '';
        public $held = false;
        public $events = array();
        public $pending_writes = array();
        public $committed_writes = array();
        public $transaction_open = false;
        public $mutation_count = 0;
        private $revision = 1;

        public function prepare( $query, ...$args ) { return $query; }
        public function get_var( $query ) {
            $this->last_error = '';
            if ( 0 === strpos( $query, 'SELECT GET_LOCK(' ) ) {
                $this->events[] = array( 'kind' => 'lock_attempt' );
                if ( 'busy' === ( $_GET['scenario'] ?? '' ) ) { return 0; }
                $this->held = true;
                $this->events[] = array( 'kind' => 'lock_acquired' );
                // Emulate another writer finishing just before our acquisition.
                if ( 'changed' === ( $_GET['scenario'] ?? '' ) ) { $this->revision = 2; }
                return 1;
            }
            if ( 0 === strpos( $query, 'SELECT RELEASE_LOCK(' ) ) {
                $this->events[] = array( 'kind' => 'lock_released' );
                $this->held = false;
                return 1;
            }
            $this->events[] = array( 'kind' => 'read', 'held' => $this->held );
            // Exercise the new-alias INSERT rather than skipping an existing row.
            if ( false !== strpos( $query, 'COALESCE(termino_id,0)' ) ) { return 0; }
            return $this->revision;
        }
        public function get_results( $query, $format = null ) {
            $this->last_error = '';
            $this->events[] = array( 'kind' => 'read', 'held' => $this->held );
            return array();
        }
        public function query( $query ) {
            // Real wpdb clears last_error and returns false; it does not throw.
            $this->last_error = '';
            $this->events[] = array( 'kind' => 'write', 'held' => $this->held, 'sql' => $query );
            if ( ! $this->held ) { throw new RuntimeException( 'Catalogue write without its guard.' ); }
            $scenario = $_GET['scenario'] ?? '';
            if ( 'START TRANSACTION' === $query ) {
                if ( 'start_false' === $scenario ) {
                    $this->last_error = 'Fixture transaction start failure.';
                    return false;
                }
                $this->transaction_open = true;
                return 0;
            }
            if ( 'ROLLBACK' === $query ) {
                if ( 'rollback_false' === $scenario ) {
                    $this->last_error = 'Fixture rollback failure.';
                    return false;
                }
                $this->pending_writes = array();
                $this->transaction_open = false;
                return 0;
            }
            if ( 'COMMIT' === $query ) {
                if ( 'commit_false' === $scenario ) {
                    $this->last_error = 'Fixture commit failure.';
                    return false;
                }
                $this->committed_writes = $this->pending_writes;
                $this->pending_writes = array();
                $this->transaction_open = false;
                return 0;
            }
            ++$this->mutation_count;
            if ( ( 'false_' . $this->mutation_count ) === $scenario ||
                ( 'rollback_false' === $scenario && 2 === $this->mutation_count ) ||
                ( in_array( $scenario, array( 'false_empty_error', 'false_html_error' ), true ) && 1 === $this->mutation_count ) ) {
                $this->last_error = 'false_empty_error' === $scenario ? '' : 'Fixture SQL failure at mutation ' . $this->mutation_count . '.';
                if ( 'false_html_error' === $scenario ) { $this->last_error = '<script>fixture</script> & database'; }
                return false;
            }
            if ( 'failure' === $scenario && 0 === strpos( ltrim( $query ), 'INSERT' ) ) {
                throw new RuntimeException( 'Fixture write failure.' );
            }
            if ( ! $this->transaction_open ) { throw new RuntimeException( 'Mutation without a transaction.' ); }
            if ( 'zero_success' !== $scenario ) { $this->pending_writes[] = $query; }
            return 'zero_success' === $scenario ? 0 : 1;
        }
        public function insert( $table, $data ) { return $this->query( 'INSERT INTO ' . $table ); }
        public function update( $table, $data, $where ) { return $this->query( 'UPDATE ' . $table ); }
        public function delete( $table, $where ) { return $this->query( 'DELETE FROM ' . $table ); }
    }
    $GLOBALS['wpdb'] = new TCVP_Portable_Database_Fixture();
    class WP_Error {
        private $message;
        public function __construct( $code, $message ) { $this->message = $message; }
        public function get_error_message() { return $this->message; }
    }
    function is_wp_error( $value ) { return $value instanceof WP_Error; }
    function current_user_can( $cap ) { return true; }
    function get_current_user_id() { return 1; }
    function check_admin_referer( $action ) {
        if ( 'fixture' !== ( $_POST['_wpnonce'] ?? '' ) ) { throw new RuntimeException( 'Missing fixture nonce.' ); }
    }
    function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="fixture">'; }
    function wp_dropdown_categories( $args ) { echo '<select name="' . esc_attr( $args['name'] ) . '"><option value="0">Todas las categorías</option></select>'; }
    function wp_unslash( $value ) { return $value; }
    function absint( $value ) { return abs( (int) $value ); }
    function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
    function sanitize_title( $value ) { return sanitize_key( $value ); }
    function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
    function sanitize_textarea_field( $value ) { return sanitize_text_field( $value ); }
    function get_page_by_path( $path, $output, $post_type ) {
        return (object) array( 'ID' => 101, 'post_type' => $post_type, 'post_status' => 'publish' );
    }
    function get_term_by( $field, $value, $taxonomy ) { return (object) array( 'term_id' => 201 ); }
    function wp_set_object_terms( $object, $terms, $taxonomy, $append ) {
        return 'tag_error' === ( $_GET['scenario'] ?? '' ) ? new WP_Error( 'fixture_tag_error', 'Fixture taxonomy failure.' ) : array( 301 );
    }
    function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
    function __( $value, $domain = '' ) { return $value; }
    function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
    function esc_attr( $value ) { return esc_html( $value ); }
    function esc_url( $value ) { return esc_html( $value ); }
    function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
    function admin_url( $path ) { return '/wp-admin/' . $path; }
    function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
    function wp_safe_redirect( $url ) { $GLOBALS['tcvp_redirect'] = $url; return true; }
    function wp_die( $message, $title = '', $args = array() ) {
        $GLOBALS['tcvp_die'] = $message;
        http_response_code( $args['response'] ?? 500 );
        exit;
    }
    function get_transient( $key ) {
        $path = $GLOBALS['tcvp_fixture_dir'] . '/' . $key . '.json';
        return is_file( $path ) ? json_decode( file_get_contents( $path ), true ) : false;
    }
    function set_transient( $key, $value, $ttl ) {
        file_put_contents( $GLOBALS['tcvp_fixture_dir'] . '/' . $key . '.json', json_encode( $value ) );
        return true;
    }
    function delete_transient( $key ) {
        $path = $GLOBALS['tcvp_fixture_dir'] . '/' . $key . '.json';
        if ( is_file( $path ) ) { unlink( $path ); }
        return true;
    }
    function tcvp_emit_response() {
        $html = ob_get_clean();
        header( 'Content-Type: application/json' );
        echo json_encode( array(
            'events' => $GLOBALS['wpdb']->events,
            'held' => $GLOBALS['wpdb']->held,
            'pending_writes' => $GLOBALS['wpdb']->pending_writes,
            'committed_writes' => $GLOBALS['wpdb']->committed_writes,
            'transaction_open' => $GLOBALS['wpdb']->transaction_open,
            'mutation_count' => $GLOBALS['wpdb']->mutation_count,
            'redirect' => $GLOBALS['tcvp_redirect'],
            'die' => $GLOBALS['tcvp_die'],
            'failure' => $GLOBALS['tcvp_failure'],
            'html' => $html,
            'preview' => get_transient( 'tcv_portable_preview_1' ),
        ), JSON_UNESCAPED_UNICODE );
    }
    // Queue output after the production guard's shutdown callback, even when
    // the real redirect/wp_die path exits before returning to this fixture.
    register_shutdown_function( static function () { register_shutdown_function( 'tcvp_emit_response' ); } );
    set_error_handler( static function ( $severity, $message, $file, $line ) {
        throw new ErrorException( $message, 0, $severity, $file, $line );
    } );
    ob_start();
    try {
        $includes = dirname( __DIR__ ) . '/modules/vocabulary/includes/';
        require $includes . 'class-tcv-schema.php';
        require $includes . 'class-tcv-classifier.php';
        require $includes . 'class-tcv-classifier-batch.php';
        require $includes . 'class-tcv-portable.php';
        if ( 'render' === ( $_GET['scenario'] ?? '' ) ) {
            TCV_Portable::render_panel();
        } else {
            TCV_Portable::import_request();
        }
    } catch ( Throwable $error ) {
        $GLOBALS['tcvp_failure'] = $error->getMessage();
    }
    return;
}

function tcvp_check( $ok, $message ) {
    if ( ! $ok ) { throw new RuntimeException( $message ); }
}
function tcvp_events( $response, $kind ) {
    return array_values( array_filter( $response['events'], static function ( $event ) use ( $kind ) { return $kind === $event['kind']; } ) );
}
function tcvp_status( $response ) {
    parse_str( (string) parse_url( $response['redirect'], PHP_URL_QUERY ), $query );
    return $query;
}
function tcvp_request( $address, $scenario, $document = null, $intent = 'preview', $mode = 'merge' ) {
    $options = array( 'method' => 'GET', 'ignore_errors' => true, 'timeout' => 5 );
    if ( null !== $document ) {
        $boundary = 'tcvp_' . bin2hex( random_bytes( 12 ) );
        $body = '';
        foreach ( array( '_wpnonce' => 'fixture', 'portable_intent' => $intent, 'portable_mode' => $mode ) as $key => $value ) {
            $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $key . "\"\r\n\r\n" . $value . "\r\n";
        }
        $body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"portable_json\"; filename=\"catalogue.json\"\r\nContent-Type: application/json\r\n\r\n" . json_encode( $document ) . "\r\n--" . $boundary . "--\r\n";
        $options['method'] = 'POST';
        $options['header'] = 'Content-Type: multipart/form-data; boundary=' . $boundary;
        $options['content'] = $body;
    }
    $raw = file_get_contents( 'http://' . $address . '/?scenario=' . $scenario, false, stream_context_create( array( 'http' => $options ) ) );
    $response = json_decode( (string) $raw, true );
    tcvp_check( is_array( $response ), 'Fixture returned invalid JSON: ' . $raw );
    tcvp_check( null === $response['failure'], 'PHP warning/error: ' . $response['failure'] );
    return $response;
}
function tcvp_released( $response ) {
    tcvp_check( ! $response['held'] && 1 === count( tcvp_events( $response, 'lock_released' ) ), 'Guard must be released on request shutdown.' );
}

$fixture_dir = sys_get_temp_dir() . '/tcvp-portable-' . bin2hex( random_bytes( 8 ) );
mkdir( $fixture_dir, 0700 );
$process = null;
$failure = null;
try {
    $socket = stream_socket_server( 'tcp://127.0.0.1:0', $errno, $error );
    tcvp_check( false !== $socket, 'Cannot reserve loopback test port: ' . $error );
    $address = stream_socket_get_name( $socket, false );
    fclose( $socket );
    $environment = getenv();
    $environment['TCVP_PORTABLE_FIXTURE'] = $fixture_dir;
    $process = proc_open(
        array( PHP_BINARY, '-d', 'display_errors=0', '-S', $address, __FILE__ ),
        array( 0 => array( 'pipe', 'r' ), 1 => array( 'file', $fixture_dir . '/server.log', 'a' ), 2 => array( 'file', $fixture_dir . '/server.log', 'a' ) ),
        $pipes,
        __DIR__,
        $environment
    );
    tcvp_check( is_resource( $process ), 'Cannot start PHP fixture server.' );
    fclose( $pipes[0] );
    $ready = false;
    for ( $attempt = 0; $attempt < 50; ++$attempt ) {
        $connection = @stream_socket_client( 'tcp://' . $address, $errno, $error, 0.1 );
        if ( $connection ) { fclose( $connection ); $ready = true; break; }
        usleep( 50000 );
    }
    tcvp_check( $ready, 'PHP fixture server did not start.' );

    $document = array(
        'schema' => array( 'name' => 'taxocommerce_vocabulary_portable', 'version' => 1 ),
        'sections' => array( 'masters' => array( 'vocabulary' => array(
            array( 'semantic_group' => 'tipo', 'slug' => 'taladro', 'label' => 'Taladro', 'active' => 1 ),
        ) ) ),
    );
    $render = tcvp_request( $address, 'render' );
    tcvp_check( false !== strpos( $render['html'], 'Simular importación' ) && array() === $render['events'], 'Rendering must not analyze, lock or write the catalogue.' );
    tcvp_check( false !== strpos( $render['html'], 'name="export_category_id"' ), 'Portable export shows the WooCommerce category filter.' );

    $missing = tcvp_request( $address, 'normal', $document, 'apply' );
    tcvp_check( 'error' === tcvp_status( $missing )['tcv_status'] && ! tcvp_events( $missing, 'write' ), 'Apply without a preview must not write.' );
    tcvp_released( $missing );

    $preview = tcvp_request( $address, 'normal', $document );
    tcvp_check( 'success' === tcvp_status( $preview )['tcv_status'] && $preview['preview'], 'Preview must persist its result.' );
    tcvp_check( tcvp_events( $preview, 'read' ) && ! tcvp_events( $preview, 'lock_attempt' ) && ! tcvp_events( $preview, 'write' ), 'Preview must only read the catalogue.' );

    $invalid = tcvp_request( $address, 'normal', $document, 'unexpected-action' );
    tcvp_check( 'error' === tcvp_status( $invalid )['tcv_status'] && array() === $invalid['events'], 'Unknown intents must not analyze, acquire a lock or write.' );

    $busy = tcvp_request( $address, 'busy', $document, 'apply' );
    tcvp_check( $busy['die'] && ! tcvp_events( $busy, 'read' ) && ! tcvp_events( $busy, 'write' ), 'Unavailable guard must reject before analyzing or writing.' );

    $changed = tcvp_request( $address, 'changed', $document, 'apply' );
    tcvp_check( 'error' === tcvp_status( $changed )['tcv_status'] && false !== strpos( rawurldecode( tcvp_status( $changed )['tcv_message'] ), 'destino ha cambiado' ) && ! tcvp_events( $changed, 'write' ), 'Changes immediately before lock acquisition must invalidate the preview.' );
    foreach ( tcvp_events( $changed, 'read' ) as $read ) { tcvp_check( $read['held'], 'Apply analysis must run under the guard.' ); }
    tcvp_released( $changed );

    $failed = tcvp_request( $address, 'failure', $document, 'apply' );
    $failed_sql = array_column( tcvp_events( $failed, 'write' ), 'sql' );
    tcvp_check( 'error' === tcvp_status( $failed )['tcv_status'] && in_array( 'ROLLBACK', $failed_sql, true ) && $failed['preview'], 'Failed apply must roll back and retain the preview.' );
    tcvp_released( $failed );

    $applied = tcvp_request( $address, 'normal', $document, 'apply' );
    tcvp_check( 'success' === tcvp_status( $applied )['tcv_status'] && ! $applied['preview'], 'Successful apply must consume its preview.' );
    tcvp_check( count( tcvp_events( $applied, 'write' ) ) >= 3, 'Successful apply must execute the real transaction and insert.' );
    foreach ( array_merge( tcvp_events( $applied, 'read' ), tcvp_events( $applied, 'write' ) ) as $operation ) {
        tcvp_check( $operation['held'], 'Every apply read/write must execute under the same guard.' );
    }
    tcvp_released( $applied );

    // Cover every direct write site with wpdb's actual false-return contract,
    // including failures after earlier writes and both assignment modes.
    $semantic = array( array( 'semantic_group' => 'tipo', 'slug' => 'taladro', 'status' => 1 ) );
    $complete_document = array(
        'schema' => $document['schema'],
        'sections' => array(
            'masters' => array(
                'vocabulary' => array(
                    array( 'semantic_group' => 'tipo', 'slug' => 'taladro', 'label' => 'Taladro', 'active' => 1 ),
                    array( 'semantic_group' => 'rol', 'slug' => 'perforar', 'label' => 'Perforar', 'active' => 1, 'parent_key' => 'tipo:taladro' ),
                ),
                'type_role_map' => array( array( 'type_slug' => 'taladro', 'role_slug' => 'perforar', 'active' => 1 ) ),
                'attributes' => array( array( 'slug' => 'potencia', 'nombre' => 'Potencia', 'tipo' => 'numero', 'activo' => 1 ) ),
                'attribute_terms' => array( array( 'attribute_slug' => 'potencia', 'slug' => '500w', 'nombre' => '500 W', 'activo' => 1 ) ),
                'attribute_aliases' => array( array( 'attribute_slug' => 'potencia', 'term_slug' => '500w', 'alias' => 'quinientos' ) ),
            ),
            'products' => array( array(
                'identity' => array( 'slug' => 'taladro' ),
                'semantic' => $semantic,
                'attributes' => array( array( 'attribute_slug' => 'potencia', 'term_slug' => '500w', 'valor_numero' => 500 ) ),
                'product_tags' => array( array( 'name' => 'Taladro' ) ),
            ) ),
            'categories' => array( array( 'identity' => array( 'slug' => 'taladros' ), 'semantic' => $semantic ) ),
            'content' => array( array( 'identity' => array( 'post_type' => 'post', 'path' => 'guia-taladros' ), 'semantic' => $semantic ) ),
        ),
    );
    foreach ( array( 'merge', 'mirror' ) as $mode ) {
        tcvp_request( $address, 'normal', $complete_document, 'preview', $mode );
        $success = tcvp_request( $address, 'normal', $complete_document, 'apply', $mode );
        tcvp_check( 'success' === tcvp_status( $success )['tcv_status'] && ! $success['preview'], 'Complete import must succeed in ' . $mode . '.' );
        $mutation_total = $success['mutation_count'];
        tcvp_check( $mutation_total >= 12 && count( $success['committed_writes'] ) === $mutation_total, 'Fixture must cover masters, hierarchy, aliases, attributes and object assignments.' );
        tcvp_check( ! $success['transaction_open'] && ! $success['pending_writes'], 'A successful commit closes its transaction.' );
        tcvp_released( $success );

        for ( $failed_write = 1; $failed_write <= $mutation_total; ++$failed_write ) {
            tcvp_request( $address, 'normal', $complete_document, 'preview', $mode );
            $rejected = tcvp_request( $address, 'false_' . $failed_write, $complete_document, 'apply', $mode );
            $sql = array_column( tcvp_events( $rejected, 'write' ), 'sql' );
            tcvp_check( 'error' === tcvp_status( $rejected )['tcv_status'] && $rejected['preview'], 'A false SQL result must retain its preview and report failure: ' . $mode . '/' . $failed_write );
            tcvp_check( $failed_write === $rejected['mutation_count'] && 'ROLLBACK' === end( $sql ) && ! in_array( 'COMMIT', $sql, true ), 'SQL failure must stop subsequent writes and roll back before commit.' );
            tcvp_check( ! $rejected['committed_writes'] && ! $rejected['pending_writes'] && ! $rejected['transaction_open'], 'An intermediate SQL failure must leave no partial writes committed.' );
            tcvp_check( false !== strpos( rawurldecode( tcvp_status( $rejected )['tcv_message'] ), 'Fixture SQL failure at mutation ' . $failed_write ), 'Rollback must not erase the original error.' );
            tcvp_released( $rejected );
        }

        foreach ( array( 'start_false', 'commit_false', 'false_empty_error', 'false_html_error', 'tag_error', 'rollback_false', 'zero_success' ) as $scenario ) {
            tcvp_request( $address, 'normal', $complete_document, 'preview', $mode );
            $response = tcvp_request( $address, $scenario, $complete_document, 'apply', $mode );
            $sql = array_column( tcvp_events( $response, 'write' ), 'sql' );
            $status = tcvp_status( $response );
            if ( 'zero_success' === $scenario ) {
                tcvp_check( 'success' === $status['tcv_status'] && ! $response['preview'] && in_array( 'COMMIT', $sql, true ), 'Zero affected rows are successful, not false.' );
            } else {
                tcvp_check( 'error' === $status['tcv_status'] && $response['preview'] && ! $response['committed_writes'], 'Failed transaction/API operation must not report success or consume its preview: ' . $scenario );
                if ( 'start_false' === $scenario ) {
                    tcvp_check( array( 'START TRANSACTION' ) === $sql && 0 === $response['mutation_count'], 'A failed transaction start must prevent every mutation.' );
                } elseif ( 'rollback_false' === $scenario ) {
                    tcvp_check( 'ROLLBACK' === end( $sql ) && false !== strpos( rawurldecode( $status['tcv_message'] ), 'ROLLBACK: Fixture rollback failure.' ), 'Rollback failure must remain an explicit error.' );
                } else {
                    tcvp_check( 'ROLLBACK' === end( $sql ) && ! $response['pending_writes'] && ! $response['transaction_open'], 'A failed apply or commit must roll back staged writes.' );
                    if ( 'false_html_error' === $scenario ) {
                        $message = rawurldecode( $status['tcv_message'] );
                        tcvp_check( false === strpos( $message, '<script>' ) && false !== strpos( $message, '&lt;script&gt;fixture&lt;/script&gt; &amp; database' ), 'Database exception output must escape HTML without losing its diagnostic.' );
                    }
                }
            }
            tcvp_released( $response );
        }
    }
} catch ( Throwable $error ) {
    $failure = $error->getMessage();
} finally {
    if ( is_resource( $process ) ) { proc_terminate( $process ); proc_close( $process ); }
    if ( null !== $failure && is_file( $fixture_dir . '/server.log' ) ) {
        fwrite( STDERR, file_get_contents( $fixture_dir . '/server.log' ) );
    }
    foreach ( glob( $fixture_dir . '/*' ) as $path ) { unlink( $path ); }
    rmdir( $fixture_dir );
}
if ( null !== $failure ) { fwrite( STDERR, 'FAIL portable write guard: ' . $failure . PHP_EOL ); exit( 1 ); }
echo "Portable render, preview, apply and shutdown guard regression: PASS\n";

