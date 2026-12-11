<?php
/** Portable export regression with deterministic SQL pages and no writes. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $v ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', $v ) ); }
function sanitize_text_field( $v ) { return strip_tags( $v ); }
function sanitize_textarea_field( $v ) { return strip_tags( $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
class TaxoCommerce_Dependiente_Academy { public static function knowledge_table() { return 'wp_knowledge'; } }
class Export_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $data = array();
    public $calls = array();
    public $fail = false;
    public function prepare( $sql, ...$args ) { return array( $sql, $args ); }
    public function get_results( $query, $format ) {
        list( $sql, $args ) = $query;
        if ( false === strpos( $sql, 'id > %d AND id <= %d ORDER BY id ASC LIMIT %d' ) ) throw new RuntimeException( 'Unexpected SQL' );
        list( $table, $cursor, $upper, $limit ) = $args;
        $this->calls[] = $args;
        if ( $this->fail ) { $this->last_error = 'Simulated SQL failure'; return null; }
        $this->last_error = '';
        return array_slice( array_values( array_filter( $this->data[ $table ] ?? array(), static function ( $r ) use ( $cursor, $upper ) { return $r['id'] > $cursor && $r['id'] <= $upper; } ) ), 0, $limit );
    }
}
require dirname( __DIR__ ) . '/includes/class-tcd-knowledge-transfer.php';
function exp_check( $ok, $message ) { if ( ! $ok ) throw new RuntimeException( $message ); }
function exp_decode( $page ) { return json_decode( '[' . $page['json'] . ']', true, 512, JSON_THROW_ON_ERROR ); }
$db = new Export_Test_DB();
$GLOBALS['wpdb'] = $db;
for ( $i = 1; $i <= 251; ++$i ) {
    $db->data['wp_tcd_l9_memory'][] = array( 'id'=>$i*2, 'product_id'=>123, 'weight'=>7, 'active'=>$i%2, 'vocabulary_id'=>0, 'signal_text'=>'Señal ' . $i, 'metadata'=>'{"origin":"test"}' );
}
try {
    $first = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'lesson9_memory', 0, 500, 1 );
    exp_check( 100 === $first['count'] && 200 === $first['cursor'] && ! $first['done'], 'Priority 1 bounded by 100 rows, cursor not offset' );
    exp_check( $first['delay'] >= 1000, 'Low priority delay' );
    $rows = exp_decode( $first );
    exp_check( ! isset( $rows[0]['id'] ) && 123 === $rows[0]['product_id'] && 'test' === $rows[0]['metadata']['origin'] && 0 === $rows[1]['active'], 'Original mapper preserves active and inactive rows, removes internal IDs' );
    $retry = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'lesson9_memory', 0, 500, 1 );
    exp_check( $retry['json'] === $first['json'], 'Same cursor replays same rows without advancing server state' );
    $next = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'lesson9_memory', $first['cursor'], 500, 5 );
    exp_check( $next['done'] && 150 === $next['count'] && 500 === $next['cursor'], 'High-water mark excludes new rows and finishes without duplicate' );
    exp_check( 'Señal 250' === exp_decode( $next )[149]['signal_text'], 'Complete final row' );
    $db->data['wp_knowledge'] = array(
        array( 'id'=>1, 'lesson'=>4, 'source_id'=>123, 'source_type'=>'product', 'signature'=>str_repeat( 'a', 64 ), 'context_json'=>json_encode( array( 'body'=>str_repeat( 'a', 600000 ) ) ), 'status'=>'learned' ),
        array( 'id'=>2, 'lesson'=>4, 'source_id'=>124, 'source_type'=>'product', 'signature'=>str_repeat( 'b', 64 ), 'context_json'=>json_encode( array( 'body'=>str_repeat( 'b', 600000 ) ) ), 'status'=>'unlearned' ),
    );
    $large = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'modern_knowledge', 0, 2, 5 );
    exp_check( 1 === $large['count'] && ! $large['done'] && 1 === $large['cursor'], 'Encoded bytes are bounded without skipping an oversized next page' );
    $second = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'modern_knowledge', 1, 2, 5 );
    exp_check( 1 === $second['count'] && $second['done'] && 'unlearned' === exp_decode( $second )[0]['status'], 'Resume retains complete context and status' );
    $empty = TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'legacy_completed_lessons', 0, 0, 2 );
    exp_check( $empty['done'] && 0 === $empty['count'] && '' === $empty['json'], 'Empty section valid' );
    $db->fail = true;
    try {
        TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'lesson9_memory', 0, 500, 1 );
        throw new LogicException( 'SQL error ignored' );
    } catch ( RuntimeException $error ) { exp_check( 'export_database_error' === $error->getMessage(), 'SQL errors are not mistaken for EOF' ); }
    try {
        TaxoCommerce_Dependiente_Knowledge_Transfer::export_page( 'wp_users', 0, 1, 1 );
        throw new LogicException( 'Unknown section allowed' );
    } catch ( RuntimeException $error ) { exp_check( 'export_invalid_cursor' === $error->getMessage(), 'Only portable tables are accepted' ); }
    echo "PASS: portable export cursor, high-water mark, bounded JSON, retry, mapping, empty sections and failure handling.\n";
} catch ( Throwable $error ) { fwrite( STDERR, 'FAIL portable export: ' . $error->getMessage() . PHP_EOL ); exit( 1 ); }
