<?php
/** Independent product inventory fixtures; no WordPress server or writer. */
if ( 'cli' !== PHP_SAPI ) { exit( 1 ); }
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
class WP_Error {
    private $code;
    public function __construct( $code ) { $this->code = $code; }
    public function get_error_code() { return $this->code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function absint( $v ) { return abs( (int) $v ); }
function wp_json_encode( $v, $flags = 0 ) { return json_encode( $v, $flags ); }
function add_filter( $tag, $callback, $priority, $accepted ) { $GLOBALS['inventory_hooks'][$tag] = $callback; }
function remove_filter( $tag, $callback, $priority ) { unset( $GLOBALS['inventory_hooks'][$tag] ); }
function get_term( $id, $tax ) { return 47808 === $id && 'product_cat' === $tax ? (object) array( 'term_id' => $id ) : false; }
function current_user_can( $cap, $id = 0 ) { return $id !== ( $GLOBALS['denied_id'] ?? -1 ); }
function get_post_meta( $id, $key, $single ) { return 'SKU-' . $id; }
function get_posts( $args ) {
    if ( 'publish' !== $args['post_status'] || 'product' !== $args['post_type'] || count( $args['post__in'] ) > 100 ) {
        throw new RuntimeException( 'Invalid bounded post query' );
    }
    return array_map( static function ( $id ) {
        return (object) array( 'ID' => $id, 'post_title' => 'Batería ' . $id, 'post_type' => 'product', 'post_status' => ( $id === ( $GLOBALS['changed_status_id'] ?? -1 ) ? 'draft' : 'publish' ) );
    }, $args['post__in'] );
}
class WP_Query {
    public $posts;
    public static $last;
    public function __construct( $args ) {
        self::$last = $args;
        $this->posts = isset( $args['p'] ) ? array( $args['p'] ) : ( -1 === $args['posts_per_page'] ? range( 1, 202 ) : array( 79292, 79266 ) );
    }
}
class Inventory_DB {
    public $prefix = 'test_';
    public $last_error = '';
    public $queries = 0;
    public $fail_at = 0;
    public function prepare( $query, $args ) { return array( $query, $args ); }
    public function get_results( $prepared, $format ) {
        ++$this->queries;
        $this->last_error = '';
        if ( $this->queries === $this->fail_at ) {
            $this->last_error = 'fixture';
            return null;
        }
        list( $sql, $args ) = $prepared;
        if ( 0 !== strpos( $sql, 'SELECT ' ) ) { throw new RuntimeException( 'Write attempted' ); }
        $ids = array_slice( $args, 3 );
        if ( ! $ids || count( $ids ) > 100 || substr_count( $sql, '%d' ) !== count( $ids ) ) {
            throw new RuntimeException( 'Invalid bounded prepared query' );
        }
        if ( ! in_array( 79266, $ids, true ) ) { return array(); }
        if ( $args[0] === 'test_sql_product_atributos' ) {
            return array(
                array( 'product_id' => '79266', 'attribute_id' => '1', 'attribute_slug' => 'voltaje', 'attribute_name' => 'Voltaje', 'attribute_active' => '1', 'term_id' => null, 'term_active' => null, 'valor_numero' => '20.000000', 'unidad' => 'V' ),
                array( 'product_id' => '79266', 'attribute_id' => '2', 'attribute_slug' => 'capacidad', 'attribute_name' => 'Capacidad', 'attribute_active' => '1', 'term_id' => null, 'term_active' => null, 'valor_numero' => '4.000000', 'unidad' => 'Ah' ),
                array( 'product_id' => '79266', 'attribute_id' => '99', 'attribute_slug' => null, 'attribute_name' => null, 'attribute_active' => null, 'term_id' => null, 'term_active' => null, 'valor_numero' => null, 'unidad' => null ),
            );
        }
        return array(
            array( 'product_id' => '79266', 'semantic_group' => 'tipo', 'slug' => 'bateria', 'label' => 'Batería', 'assignment_status' => '1', 'concept_active' => '1' ),
            array( 'product_id' => '79266', 'semantic_group' => 'estado_clasificacion', 'slug' => 'parcial', 'label' => 'Clasificación parcial', 'assignment_status' => '1', 'concept_active' => '1' ),
            array( 'product_id' => '79266', 'semantic_group' => 'aplicacion', 'slug' => 'inactivo', 'label' => 'Inactivo', 'assignment_status' => '0', 'concept_active' => '1' ),
        );
    }
}
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-schema.php';
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-local-enrichment.php';
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-product-inventory.php';
require dirname( __DIR__ ) . '/includes/class-tcv-pro-product-queue.php';
function inventory_assert( $ok, $message ) {
    if ( ! $ok ) { fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL ); exit( 1 ); }
}
function inventory_json( $filters, $ids ) {
    ob_start();
    TCV_Product_Inventory::stream( $filters, $ids );
    $json = json_decode( ob_get_clean(), true );
    inventory_assert( is_array( $json ), 'Valid JSON' );
    return $json;
}
$wpdb = new Inventory_DB();
$filters = TCV_Local_Enrichment::scope_filters( 'filtered', '', 47808, 50 );
$ids = TCV_Product_Inventory::select_ids( $filters );
inventory_assert( array( 79266, 79292 ) === $ids && 50 === WP_Query::$last['posts_per_page'] && array( 47808 ) === WP_Query::$last['tax_query'][0]['terms'], 'Same category and maximum as dashboard' );
inventory_assert( is_wp_error( TCV_Product_Inventory::select_ids( array( 'mode' => 'filtered', 'category_id' => 999 ) ) ), 'Invalid category fails closed' );
$report = inventory_json( $filters, $ids );
inventory_assert( $report['complete'] && 2 === $report['selected_products'] && 2 === $report['exported_products'], 'Both selected products exported' );
$a = $report['products'][0];
$b = $report['products'][1];
inventory_assert( 'SKU-79266' === $a['sku'] && '20.000000' === $a['attributes'][0]['valor_numero'] && 'Ah' === $a['attributes'][1]['unidad'], 'Canonical numeric values and units preserved' );
inventory_assert( 3 === count( $a['attributes'] ) && 2 === $a['active_attribute_count'] && 3 === count( $a['semantic'] ) && 1 === $a['active_label_count'] && array( 'parcial' ) === $a['classification_status'], 'Inactive/missing master and classification distinct from active labels' );
inventory_assert( array() === $b['attributes'] && array() === $b['semantic'] && $b['without_attributes'] && $b['without_labels'] && 1 === $report['products_without_attributes'], 'Unclassified product included, not lost' );
$full = TCV_Local_Enrichment::scope_filters( 'full', 'ignored', 47808, 50 );
$full_ids = TCV_Product_Inventory::select_ids( $full );
$wpdb->queries = 0;
$report = inventory_json( $full, $full_ids );
inventory_assert( 202 === $report['exported_products'] && $report['complete'] && 6 === $wpdb->queries, 'Full scope uses three bounded batches with two queries each' );
$wpdb->queries = 0;
$wpdb->fail_at = 3;
$report = inventory_json( $full, $full_ids );
inventory_assert( ! $report['complete'] && 100 === $report['exported_products'] && 'inventory_attribute_read_failed' === $report['error'], 'Database error produces explicit partial result, never false empty inventory' );
$wpdb->fail_at = 0;
$wpdb->last_error = ''; // New request: the preceding controlled error is not reused.
$GLOBALS['denied_id'] = 79292;
$report = inventory_json( $filters, $ids );
inventory_assert( ! $report['complete'] && 0 === $report['exported_products'] && 'inventory_product_access_denied' === $report['error'], 'Record access denied without exporting batch' );
unset( $GLOBALS['denied_id'] );
$GLOBALS['changed_status_id'] = 79292;
$report = inventory_json( $filters, $ids );
inventory_assert( ! $report['complete'] && 0 === $report['exported_products'], 'Product no longer published fails closed' );
unset( $GLOBALS['changed_status_id'] );
$ordered = $filters;
$ordered['plan'] = array( 'order' => 'modified_desc', 'block' => 1, 'continuity' => 'single', 'reset' => true );
inventory_assert( array( 79292 ) === TCV_Product_Inventory::select_ids( $ordered ), 'Single inventory block uses the first freshly ordered ID' );
inventory_assert( array( 'modified' => 'DESC', 'ID' => 'ASC' ) === WP_Query::$last['orderby'] && array( 47808 ) === WP_Query::$last['tax_query'][0]['terms'], 'New selection order and category passed through' );
inventory_assert( empty( $GLOBALS['inventory_hooks'] ), 'Selection hook is removed; no cycle APIs invoked' );
$ordered['plan']['continuity'] = 'continuous';
inventory_assert( array( 79292, 79266 ) === TCV_Product_Inventory::select_ids( $ordered ), 'Continuous inventory includes all selected products in order' );
$report = inventory_json( $ordered, array( 79292, 79266 ) );
inventory_assert( $report['complete'] && 79292 === $report['products'][0]['product_id'] && false === $report['advances_audit_cycle'], 'JSON preserves selection order and identifies independent export' );
$handler = file_get_contents( dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-classifier-batch.php' );
$ui = file_get_contents( dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-local-enrichment.php' );
inventory_assert( strpos( $handler, "'export_inventory' === \$operation" ) < strpos( $handler, "\$job = self::status();", strpos( $handler, 'public static function handle()' ) ), 'Read-only handler precedes job lookup' );
inventory_assert( false !== strpos( $ui, 'name="operation" value="export_inventory"' ), 'Inventory button exists in shared form' );
// Exercise the real nonce-checked parser used by all three operations.
function check_admin_referer( $action ) { inventory_assert( 'tcv_classifier_job' === $action, 'Shared form nonce' ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return $value; }
require dirname( __DIR__ ) . '/modules/vocabulary/includes/class-tcv-classifier-batch.php';
$parse = new ReflectionMethod( 'TCV_Classifier_Batch', 'requested_local_filters' );
$parse->setAccessible( true );
$_POST = array( 'local_scope' => 'full', 'local_category' => '47808', 'local_block' => '50', 'local_order' => 'quality_asc', 'local_continuity' => 'single' );
$actual = $parse->invoke( null );
inventory_assert( 'filtered' === $actual['mode'] && 47808 === $actual['category_id'] && 50 === $actual['plan']['block'], 'Old full scope with visible category cannot silently discard it' );
unset( $_POST['local_scope'] );
$actual = $parse->invoke( null );
inventory_assert( 'filtered' === $actual['mode'] && 47808 === $actual['category_id'], 'Simplified form preserves category without scope field' );
$_POST['local_search'] = '79266';
$actual = $parse->invoke( null );
inventory_assert( '79266' === $actual['search'] && 47808 === $actual['category_id'], 'ID and category both survive' );
unset( $_POST['local_category'] );
$actual = $parse->invoke( null );
inventory_assert( 'filtered' === $actual['mode'] && '79266' === $actual['search'], 'ID alone uses filtered mode' );
unset( $_POST['local_search'] );
$actual = $parse->invoke( null );
inventory_assert( 'full' === $actual['mode'] && 0 === $actual['category_id'] && 50 === $actual['plan']['block'], 'No filters selects full catalogue but retains block limit' );
$_POST = array( 'local_scope' => 'full', 'local_category' => '47808', 'local_rows' => '10' );
$actual = $parse->invoke( null );
inventory_assert( 'full' === $actual['mode'] && 0 === $actual['category_id'] && ! isset( $actual['plan'] ), 'Legacy unplanned scope semantics unchanged' );
$_POST = array();
$resolve = new ReflectionMethod( 'TCV_Classifier_Batch', 'resolve_operation' );
$resolve->setAccessible( true );
inventory_assert( 'start_audit' === $resolve->invoke( null, 'start_audit', '', true ) && 'start_audit' === $resolve->invoke( null, 'start_audit', 'audit', true ), 'Default click never starts local writes' );
inventory_assert( 'start_local' === $resolve->invoke( null, 'start_audit', 'improve', true ), 'Explicit advanced mode dispatches existing improvement' );
inventory_assert( 'start_audit' === $resolve->invoke( null, 'start_audit', 'improve', false ) && 'export_inventory' === $resolve->invoke( null, 'export_inventory', 'improve', true ), 'Legacy and export actions not reinterpreted' );
function get_option( $key, $default = false ) { return $default; }
function has_filter( $tag ) { return in_array( $tag, array( 'taxocommerce_auditor_start_product_audit', 'taxocommerce_auditor_inspect_product_for_enrichment' ), true ); }
function __( $value, $domain = '' ) { return $value; }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }
function admin_url( $value ) { return $value; }
function wp_nonce_field( $action ) { echo '<input type="hidden" name="_wpnonce" value="fixture">'; }
function selected( $value, $expected, $echo = true ) { return (string) $value === (string) $expected ? ' selected="selected"' : ''; }
function disabled( $value, $expected, $echo = true ) { return $value === $expected ? ' disabled="disabled"' : ''; }
function get_terms( $args ) { return array( 47808 => 'Compresores de aire para taller' ); }
ob_start();
TCV_Local_Enrichment::render( array( 'mode' => 'filtered', 'category_id' => 47808, 'plan' => array( 'block' => 50, 'order' => 'quality_asc', 'continuity' => 'single' ) ), true, false, 5 );
$html = ob_get_clean();
inventory_assert( false === strpos( $html, 'name="local_scope"' ) && false !== strpos( $html, 'value="47808" selected="selected"' ), 'Simplified form preserves selected category and removes contradictory scope' );
$advanced = strpos( $html, '<details class="tcv-audit-advanced">' );
$end = strpos( $html, '</details>', $advanced );
inventory_assert( false !== $advanced && strpos( $html, 'name="operation" value="start_audit"' ) < $advanced && $advanced < strpos( $html, 'name="local_run_mode"' ) && strpos( $html, 'name="operation" value="export_inventory"' ) < $end, 'One visible audit button, advanced mode and inventory folded' );
inventory_assert( false === strpos( $html, 'name="operation" value="start_local"' ) && false !== strpos( $html, 'value="audit" selected="selected"' ) && false !== strpos( $html, 'value="improve"' ) && false === strpos( $html, 'name="apply_safe" value="1" checked' ), 'Read-only default and opt-in improvement available without second button' );
echo "PASS canonical inventory and simplified product form: filter precedence, legacy scope, preserved advanced controls, read-only export\n";
