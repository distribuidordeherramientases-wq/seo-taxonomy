<?php
/** Ordered product cycle regression, with a stub of WordPress native queries. */
define( 'ABSPATH', __DIR__ . '/' );
class WP_Error {
    public $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $v, $domain = '' ) { return $v; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v ) { return json_encode( $v ); }
function wp_generate_uuid4() { return 'cycle-' . ++$GLOBALS['uuid']; }
function get_option( $k, $d = false ) { return $GLOBALS['opts'][$k] ?? $d; }
function update_option( $k, $v, $autoload = false ) {
    if ( get_option( $k ) === $v ) { return false; }
    $GLOBALS['opts'][$k] = $v; return true;
}
function get_post_meta( $id, $k, $single = true ) { return $GLOBALS['meta'][$id][$k] ?? ''; }
function update_post_meta( $id, $k, $v ) {
    if ( get_post_meta( $id, $k ) === $v ) { return false; }
    $GLOBALS['meta'][$id][$k] = $v; return true;
}
function add_filter( $tag, $callback, $priority, $accepted ) { $GLOBALS['queue_filter_hooks'][$tag] = $callback; }
function remove_filter( $tag, $callback, $priority ) { unset( $GLOBALS['queue_filter_hooks'][$tag] ); }
class FakeDB {
    public $posts = 'wp_posts';
    public $postmeta = 'wp_postmeta';
    public $last_error = '';
    public function prepare( $query, ...$args ) { return $query; }
}
class WP_Query {
    public $posts;
    private $args;
    public function get( $key ) { return $this->args[$key] ?? null; }
    public function __construct( $args ) {
        ++$GLOBALS['queries'];
        $this->args = $args;
        $GLOBALS['query'] = $args;
        $GLOBALS['clauses'] = call_user_func( $GLOBALS['queue_filter_hooks']['posts_clauses'], array( 'join'=>'', 'where'=>'', 'groupby'=>'', 'orderby'=>'' ), $this );
        $order = $args['tcvp_product_queue_order'];
        $ids = $GLOBALS['ids'];
        if ( isset( $args['p'] ) ) { $ids = array_values( array_intersect( $ids, array( $args['p'] ) ) ); }
        if ( 'never' === $order ) {
            $ids = array_values( array_filter( $ids, static function( $id ) { return '' === get_post_meta( $id, TCV_Pro_Product_Queue::AUDITED ); } ) );
        }
        usort( $ids, static function( $a, $b ) use ( $order ) {
            $sa = get_post_meta( $a, TCV_Pro_Product_Queue::SCORE );
            $sb = get_post_meta( $b, TCV_Pro_Product_Queue::SCORE );
            $da = (int) get_post_meta( $a, TCV_Pro_Product_Queue::AUDITED );
            $db = (int) get_post_meta( $b, TCV_Pro_Product_Queue::AUDITED );
            if ( in_array( $order, array( 'quality_asc','quality_desc' ), true ) ) {
                if ( ( '' === $sa ) !== ( '' === $sb ) ) { return '' === $sa ? 1 : -1; }
                if ( $sa !== $sb ) { return 'quality_asc' === $order ? $sa <=> $sb : $sb <=> $sa; }
                if ( $da !== $db ) { return $da <=> $db; }
            } elseif ( 'audit_asc' === $order && $da !== $db ) { return $da <=> $db; }
            elseif ( 'modified_desc' === $order ) { return $b <=> $a; }
            return $a <=> $b;
        } );
        $this->posts = $ids;
    }
}
$GLOBALS['wpdb'] = new FakeDB();
$GLOBALS['opts'] = $GLOBALS['meta'] = $GLOBALS['queue_filter_hooks'] = array();
$GLOBALS['uuid'] = $GLOBALS['queries'] = 0;
$GLOBALS['ids'] = array(10,20,30,40,50);
require dirname( __DIR__ ) . '/includes/class-tcv-pro-product-queue.php';
function verify( $ok, $label ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $label . PHP_EOL ); exit( 1 ); }
    echo 'PASS: ' . $label . PHP_EOL;
}
foreach ( array(10=>80,20=>50,30=>70,40=>20) as $id=>$score ) {
    $GLOBALS['meta'][$id] = array( TCV_Pro_Product_Queue::SCORE=>$score, TCV_Pro_Product_Queue::AUDITED=>100+$id );
}
$filters = array( 'mode'=>'full','search'=>'ignored','category_id'=>2,'plan'=>array('order'=>'quality_asc','block'=>2,'continuity'=>'single') );
verify( array(40,20,30,10,50) === TCV_Pro_Product_Queue::select_ids($filters), 'lowest quality first; unknown scores last' );
verify( ! isset($GLOBALS['query']['tax_query']) && ! isset($GLOBALS['query']['s']) && empty($GLOBALS['queue_filter_hooks']), 'full scope ignores filters; scoped callback removed' );
verify( false !== strpos($GLOBALS['clauses']['orderby'],'AS UNSIGNED)) ASC') && false !== strpos($GLOBALS['clauses']['join'],'LEFT JOIN'), 'numeric SQL ordering includes unscored products' );
$desc=$filters; $desc['plan']['order']='quality_desc';
verify( array(10,30,20,40,50) === TCV_Pro_Product_Queue::select_ids($desc) && false !== strpos($GLOBALS['clauses']['orderby'],'AS UNSIGNED)) DESC'), 'highest quality first' );
$recent=$filters; $recent['plan']['order']='modified_desc';
TCV_Pro_Product_Queue::select_ids($recent);
verify( array('modified'=>'DESC','ID'=>'ASC') === $GLOBALS['query']['orderby'], 'native modification date and stable ID tie-break' );
$recent['plan']['order']='modified_asc'; TCV_Pro_Product_Queue::select_ids($recent);
verify( array('modified'=>'ASC','ID'=>'ASC') === $GLOBALS['query']['orderby'], 'oldest modified first' );
$never=$filters; $never['plan']['order']='never';
verify( array(50) === TCV_Pro_Product_Queue::select_ids($never) && false !== strpos($GLOBALS['clauses']['where'],'meta_id IS NULL'), 'never analyzed only' );
$old=$filters; $old['plan']['order']='audit_asc';
verify( array(50,10,20,30,40) === TCV_Pro_Product_Queue::select_ids($old), 'oldest audit prioritizes unknown' );
$one=$filters; $one['mode']='filtered'; $one['search']='30';
verify( array(30) === TCV_Pro_Product_Queue::select_ids($one) && 30 === $GLOBALS['query']['p'] && array(2) === $GLOBALS['query']['tax_query'][0]['terms'], 'exact ID and category preserved' );
$settings=TCV_Pro_Product_Queue::settings(array('order'=>'invalid','block'=>999));
verify( 'audit_asc' === $settings['order'] && 250 === $settings['block'], 'validated order and bounded block' );
$p=TCV_Pro_Product_Queue::begin('improve',$filters);
verify( 2 === $p['length'] && array(40) === TCV_Pro_Product_Queue::slice('improve',$p,0,1), 'logical block respects smaller CPU budget' );
verify( TCV_Pro_Product_Queue::advance('improve',$p,1) && array(20) === TCV_Pro_Product_Queue::slice('improve',$p,1,20), 'resume ordered position not ID' );
TCV_Pro_Product_Queue::advance('improve',$p,2);
$GLOBALS['meta'][40][TCV_Pro_Product_Queue::SCORE]=100;
$queries=$GLOBALS['queries']; $p2=TCV_Pro_Product_Queue::begin('improve',$filters);
verify( $p['token'] === $p2['token'] && 2 === $p2['start'] && array(30,10) === TCV_Pro_Product_Queue::slice('improve',$p2,0,99) && $queries === $GLOBALS['queries'], 'next block without repeating after score change' );
TCV_Pro_Product_Queue::advance('improve',$p2,2);
TCV_Pro_Product_Queue::advance('improve',$p,1);
$p3=TCV_Pro_Product_Queue::begin('improve',$filters);
verify( 4 === $p3['start'] && 1 === $p3['length'] && array(50) === TCV_Pro_Product_Queue::slice('improve',$p3,0,20), 'stale advance cannot regress; short final block' );
TCV_Pro_Product_Queue::advance('improve',$p3,1);
$end=TCV_Pro_Product_Queue::begin('improve',$filters);
verify( is_wp_error($end) && 'tcvp_queue_complete' === $end->code, 'exhausted cycle never repeats silently' );
$reset=$filters; $reset['plan']['reset']=true; $reset['plan']['continuity']='continuous';
$again=TCV_Pro_Product_Queue::begin('improve',$reset);
verify( 0 === $again['start'] && 5 === $again['length'] && $again['token'] !== $p['token'] && array(30) === TCV_Pro_Product_Queue::slice('improve',$again,1,10), 'explicit reset and continuous mode honor logical boundary' );
$a=TCV_Pro_Product_Queue::begin('audit',$filters);
verify( 0 === $a['start'] && $a['token'] !== $again['token'], 'audit and improvement cycles independent' );
$next=TCV_Pro_Product_Queue::begin('audit',$filters,array('selection_plan'=>$a,'processed'=>1));
verify( 1 === $next['start'], 'durable worker cursor restores interrupted position write' );
verify( TCV_Pro_Product_Queue::record_quality(50,array('score'=>0)) && 0 === get_post_meta(50,TCV_Pro_Product_Queue::SCORE) && get_post_meta(50,TCV_Pro_Product_Queue::AUDITED)>0, 'zero score is valid and timestamp is persisted' );
verify( ! TCV_Pro_Product_Queue::record_quality(50,array('score'=>101)), 'invalid score not stored' );
echo "Progressive product audit queue: PASS\n";
