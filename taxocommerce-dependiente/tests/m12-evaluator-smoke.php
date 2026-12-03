<?php
/** Real M12 evaluation paths for category/editorial material, with WP/SQL stubs. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function current_time( $type ) { return '2026-12-01 20:00:00'; }
function sanitize_text_field( $v ) { return trim( strip_tags( (string) $v ) ); }
function sanitize_key( $v ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $v ) ); }
function sanitize_title( $v ) { return preg_replace( '/[^a-z0-9]+/', '-', strtolower( trim( $v ) ) ); }
function wp_strip_all_tags( $v ) { return strip_tags( $v ); }
function remove_accents( $v ) { return $v; }
function get_bloginfo( $name ) { return 'UTF-8'; }
function get_option( $key, $default = false ) { return $default; }
function is_wp_error( $v ) { return false; }
function check_eval( $v, $message ) { if ( ! $v ) throw new RuntimeException( $message ); }
class WP_Term {
    public $term_id = 71;
    public $name = 'Power tools';
}
class WP_Post {
    public $ID = 81;
    public $post_title = 'Shop guide';
    public $post_type = 'page';
    public $post_status = 'publish';
}
function get_term( $id, $tax = '' ) { return 71 === $id ? new WP_Term() : null; }
function get_term_by( $field, $name, $tax ) { return 'Power tools' === $name ? new WP_Term() : false; }
function get_terms( $args ) { return 'Power tools' === $args['search'] ? array( new WP_Term() ) : array(); }
function get_posts( $args ) { return 'Shop guide' === ( $args['title'] ?? $args['s'] ?? '' ) ? array( new WP_Post() ) : array(); }
function get_the_title( $id ) { return 81 === $id ? 'Shop guide' : ''; }
class TaxoCommerce_Dependiente_Knowledge_Transfer {
    public static function rules_table() { return 'fixture_rules'; }
    public static function l9_table() { return 'fixture_l9'; }
}
class TaxoCommerce_Dependiente_Academy {
    public static $writes = array();
    public static function upsert_maintenance_item( $lesson, $item ) { self::$writes[] = array( $lesson, $item['source_id'] ); return true; }
}
class M12_Eval_DB {
    public $last_error = '';
    public $rules = array();
    public $activations = 0;
    public $fail_write = false;
    public function prepare( $q, ...$args ) { return array( $q, $args ); }
    public function get_col( $q ) { return array(); }
    public function get_row( $q, $fmt ) {
        check_eval( false !== strpos( $q[0], 'SELECT active,rule_hash' ), 'Only exact shared rule lookup expected' );
        return $this->rules[$q[1][1]] ?? null;
    }
    public function replace( $table, $row ) {
        check_eval( 'fixture_rules' === $table, 'Only generated rule rows' );
        if ( $this->fail_write ) return false;
        $this->rules[$row['rule_key']] = $row;
        return 1;
    }
    public function query( $prepared ) {
        list( $q, $args ) = $prepared;
        check_eval( false !== strpos( $q, 'UPDATE %i SET active=1' ), 'Only activation expected' );
        ++$this->activations;
        if ( 'fixture_rules' === $args[0] ) foreach ( $this->rules as &$row ) if ( $row['source_brain_id'] === $args[2] ) $row['active'] = 1;
        return 1;
    }
}
$GLOBALS['wpdb'] = new M12_Eval_DB();
require dirname( __DIR__ ) . '/includes/class-tcd-sources.php';
require dirname( __DIR__ ) . '/includes/class-tcd-intelligence.php';
try {
    $thresholds = TaxoCommerce_Dependiente_Intelligence::default_quality_thresholds();
    $category = array(
        'lesson' => 1, 'source_type' => 'termproduct_cat', 'source_id' => 71, 'title' => 'Power tools',
        'facts' => array( 'taxonomy' => 'product_cat', 'vocabulary' => array( 'tipo' => array( array( 'label' => 'Power tools', 'slug' => 'power-tools' ) ) ) ),
    );
    $result = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $category ), 'maintenance:m12:1:1', $thresholds );
    check_eval( $result['passed'], 'Real category and integrated regressions pass' );
    check_eval( array( 1, 8, 10 ) === array_keys( $result['phases'] ), 'Only applicable phases evaluated' );
    foreach ( $result['phases'] as $phase ) check_eval( 1 === $phase['evaluated'] && 1 === $phase['top1'] && 1 === $phase['top8'], 'Actual category identity and regression' );
    check_eval( array( array( 1, 71 ) ) === TaxoCommerce_Dependiente_Academy::$writes, 'Knowledge writes only after all quality phases' );
    $old_rules = $GLOBALS['wpdb']->rules;
    $result = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $category ), 'maintenance:m12:2:1', $thresholds );
    check_eval( $result['passed'] && $old_rules === $GLOBALS['wpdb']->rules, 'Existing active global rules preserved exactly' );
    $page = array( 'lesson' => 5, 'source_type' => 'page', 'source_id' => 81, 'title' => 'Shop guide', 'facts' => array( 'tags' => array( 'post_tag' => array( 'guide' ) ) ) );
    $result = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $page ), 'maintenance:m12:3:1', $thresholds );
    check_eval( $result['passed'] && array( 5, 8, 10 ) === array_keys( $result['phases'] ), 'Independent editorial content uses real L5/L8/L10' );
    $writes = TaxoCommerce_Dependiente_Academy::$writes;
    $activations = $GLOBALS['wpdb']->activations;
    $bad = $page; $bad['title'] = 'No search match';
    $result = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $bad ), 'maintenance:m12:4:1', $thresholds );
    check_eval( ! $result['passed'] && 0 === $result['phases'][5]['top8'], 'No invented pass for failed retrieval' );
    check_eval( $writes === TaxoCommerce_Dependiente_Academy::$writes && $activations === $GLOBALS['wpdb']->activations, 'Failed quality cannot promote or overwrite knowledge' );
    $bad = $page; $bad['facts'] = array();
    $result = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $bad ), 'maintenance:m12:4:2', $thresholds );
    check_eval( ! $result['passed'] && 0 === $result['phases'][5]['evaluated'], 'Invalid source not given fictional score' );
    $new = $category; $new['facts']['vocabulary']['tipo'][0] = array( 'label' => 'Drills', 'slug' => 'drills' );
    $GLOBALS['wpdb']->fail_write = true;
    $failed = false;
    try { TaxoCommerce_Dependiente_Intelligence::train_continuous_source( array( $new ), 'maintenance:m12:5:1', $thresholds ); } catch ( RuntimeException $error ) { $failed = 'm12_rule_write_error' === $error->getMessage(); }
    check_eval( $failed && $writes === TaxoCommerce_Dependiente_Academy::$writes, 'SQL stage failures propagate for transaction rollback' );
    echo "PASS: real M12 category/editorial evaluators, integrated L8/L10, shared-rule preservation, quality gates and write error propagation.\n";
} catch ( Throwable $error ) { fwrite( STDERR, 'FAIL M12 evaluator: ' . $error->getMessage() . PHP_EOL ); exit( 1 ); }
