<?php
/**
 * Isolated bootstrap/render smoke test for the contextual navigation component.
 * No WordPress installation, database or external services are required.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
define( 'ABSPATH', __DIR__ );
class WP_Term {
    public $term_id;
    public $taxonomy = 'product_cat';
    public $parent;
    public $name;
    public function __construct( $id, $parent = 0 ) {
        $this->term_id = $id;
        $this->parent = $parent;
        $this->name = 'Term ' . $id;
    }
}
class Mock_WPDB {
    public $prefix = 'wp_';
    public function esc_like( $value ) { return $value; }
    public function prepare( $sql, ...$args ) {
        if ( preg_match_all( '/%[ids]/', $sql ) !== count( $args ) ) {
            throw new RuntimeException( 'SQL placeholder mismatch' );
        }
        return array( $sql, $args );
    }
}
$wpdb = new Mock_WPDB();
class TCT_DB {
    public static $queries = 0;
    public static function get_results( $query ) { return array(); }
    public static function get_var( $query ) {
        return 'wp_seo_relations' === $query[1][0] ? 'wp_seo_relations' : '';
    }
    public static function get_col( $query ) {
        ++self::$queries;
        if ( 24 !== end( $query[1] ) ) {
            throw new RuntimeException( 'Unbounded relation read' );
        }
        if ( false !== strpos( $query[0], 'SELECT source_id' ) ) {
            return array( 11, 31, 32 );
        }
        if ( 'hub_primary' === $query[1][1] ) {
            return array( 21, 21, 31, 32, 33, 34, 35, 36, 37, 38, 39 );
        }
        if ( 'cluster' === $query[1][1] ) {
            return array( 11, 12 );
        }
        return array( 100, 101, 102 );
    }
}
function absint( $v ) { return abs( (int) $v ); }
function dht_cluster_country_for_page( $id ) { return 32 === $id ? 'FR' : 'ES'; }
function get_post( $id ) {
    return (object) array( 'post_type' => 'page', 'post_status' => 31 === $id ? 'draft' : 'publish', 'post_password' => 33 === $id ? 'secret' : '' );
}
function get_permalink( $id ) { return 'https://example.test/page/' . $id; }
function get_the_title( $id ) { return 'Page <' . $id . '>'; }
function get_term( $id, $taxonomy ) { return new WP_Term( $id, 90 ); }
function get_term_meta( $id, $key, $single ) { return 102 === $id ? 'FR' : ''; }
function dht_template_safe_term_link( $term ) { return 'https://example.test/category/' . $term->term_id; }
function get_ancestors( $id, $taxonomy, $type ) { return array( 90 ); }
function get_query_var( $key ) { return $GLOBALS['paged'] ?? 1; }
function dht_template_category_has_filter_query() { return $GLOBALS['faceted'] ?? false; }
function get_terms( $args ) {
    if ( 90 !== $args['parent'] || 24 !== $args['number'] || ! $args['hide_empty'] ) {
        throw new RuntimeException( 'Unexpected sibling query' );
    }
    return array( 90, 100, 101, 102, 103, 104, 105, 106, 107, 108 );
}
class WP_Error {
    public $code;
    public $message;
    public function __construct($code,$message) { $this->code=$code; $this->message=$message; }
    public function get_error_message() { return $this->message; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value, $domain ) { return $value; }
function esc_html__( $value, $domain ) { return esc_html( $value ); }
function esc_html( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $value ) { return esc_html( $value ); }
function esc_url( $value ) { return esc_html( $value ); }

require dirname( __DIR__ ) . '/templates/template-discovery-links.php';
function capture( $callback ) { ob_start(); $callback(); return ob_get_clean(); }
function check( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: $message\n" );
        exit( 1 );
    }
}
$cluster = capture( static function () { TCT_Discovery_Links::cluster( 1, array( 11 ) ); } );
check( 6 === substr_count( $cluster, '<a href=' ), 'cluster block limited to six links' );
check( 1 === substr_count( $cluster, '/page/21"' ), 'duplicate relations omitted' );
check( false === strpos( $cluster, '/page/31"' ) && false === strpos( $cluster, '/page/32"' ) && false === strpos( $cluster, '/page/33"' ), 'draft, foreign market and password-protected pages excluded' );
check( false !== strpos( $cluster, 'Page &lt;21&gt;' ), 'escaped anchor text' );
$primary = capture( static function () { TCT_Discovery_Links::primary( 11, 1, array( 21 ), array( 100 ) ); } );
check( false !== strpos( $primary, '/page/12"' ) && false === strpos( $primary, '/page/11"' ), 'primary siblings without self-link' );
check( false !== strpos( $primary, '/category/101"' ) && false === strpos( $primary, '/category/100"' ) && false === strpos( $primary, '/category/102"' ), 'descendant category links exclude direct or foreign categories' );
$secondary = capture( static function () { TCT_Discovery_Links::secondary( 21, 11 ); } );
check( false !== strpos( $secondary, '/page/34"' ) && false === strpos( $secondary, '/page/21"' ), 'secondary siblings exclude current page' );
$category = capture( static function () { TCT_Discovery_Links::category( new WP_Term( 100 ) ); } );
check( false !== strpos( $category, '/page/11"' ) && 1 === substr_count( $category, '<a href=' ), 'explicit reverse links to published Spanish pages' );
$GLOBALS['faceted'] = true;
$before = TCT_DB::$queries;
check( '' === capture( static function () { TCT_Discovery_Links::category( new WP_Term( 100 ) ); } ) && $before === TCT_DB::$queries, 'faceted category omits queries and markup' );
$GLOBALS['faceted'] = false;
$assigned = array( new WP_Term( 100, 90 ) );
$classification = array( new WP_Term( 90 ), $assigned[0] );
$product = capture( static function () use ( $assigned, $classification ) { TCT_Discovery_Links::product( 200, $assigned, $classification ); } );
check( 6 === substr_count( $product, '<a href=' ), 'product sibling block bounded' );
check( false === strpos( $product, '/category/90"' ) && false === strpos( $product, '/category/100"' ) && false === strpos( $product, '/category/102"' ), 'product excludes ancestors, assigned and foreign categories' );
$before = TCT_DB::$queries;
check( '' === capture( static function () { TCT_Discovery_Links::cluster( 32, array( 11 ) ); } ) && $before === TCT_DB::$queries, 'international market unchanged' );
$wpdb->prefix = 'missing_';
check( '' === capture( static function () { TCT_Discovery_Links::category( new WP_Term( 100 ) ); } ), 'missing relation table is safe' );
foreach ( array( 'cluster', 'hub-primary', 'hub-secondary', 'category', 'product' ) as $kind ) {
    foreach ( array( 'desktop', 'mobile' ) as $device ) {
        $source = file_get_contents( dirname( __DIR__ ) . '/templates/template-' . $kind . '-' . $device . '.php' );
        if ('mobile' === $device && in_array($kind, array('cluster','hub-primary','hub-secondary'), true)) {
            check(false !== strpos($source, "require __DIR__ . '/template-" . $kind . "-desktop.php';"), 'Mobile route delegates to shared layout: ' . $kind);
            $source = file_get_contents(dirname(__DIR__) . '/templates/template-' . $kind . '-desktop.php');
        }
        check( 1 === substr_count( $source, 'TCT_Discovery_Links::' ), 'one shared block call in ' . $kind . ' ' . $device );
    }
}
echo "PASS: contextual navigation bootstrap, bounded links, exclusions, markets and ten integrations.\n";

 // Affiliate inventory and PHP copy checks also run in the official preflight.
require_once dirname(__DIR__) . '/includes/class-tct-routing-admin.php';
require_once dirname(__DIR__) . '/includes/class-tct-template-editor.php';
$affiliate_item = array('affiliate'=>array('label'=>'Producto afiliado','group'=>'WooCommerce - paginas','native'=>'single-product.php','role'=>''));
check(isset(TCT_Routing_Admin::visible($affiliate_item, array(), 'managed', 'all', 'template-affiliate.php')['affiliate']), 'affiliate entry and default filename are visible without activation');
check(isset(TCT_Routing_Admin::visible($affiliate_item, array(), 'pending')['affiliate']), 'unassigned affiliate remains pending');
check(!TCT_Routing_Admin::managed(null), 'visibility must not activate a mapping');
foreach (TCT_Routing_Admin::affiliate_renderers() as $renderer) {
    $source_path = dirname(__DIR__) . '/templates/' . $renderer;
    check(is_readable($source_path), 'affiliate source exists: ' . $renderer);
    $copy = TCT_Template_Editor::affiliate_copy_source(file_get_contents($source_path));
    check(is_array(token_get_all($copy, TOKEN_PARSE)), 'valid PHP for persistent affiliate copy: ' . $renderer);
    foreach (token_get_all($copy) as $token) {
        check(!is_array($token) || T_DIR !== $token[0], 'copied dependency paths remain valid in library: ' . $renderer);
    }
}
check(strpos(TCT_Template_Editor::affiliate_copy_source('<?php echo "__DIR__";'), 'echo "__DIR__"') !== false, 'literal strings are not altered');
check(false === strpos(file_get_contents(dirname(__DIR__) . '/includes/class-tct-unified-manager.php'), 'render_design_selector'), 'one routing inventory');
echo "PASS: affiliate inventory, inactive state, source copy syntax and single routing inventory.\n";

require_once dirname(__DIR__) . '/includes/class-taxocommerce-templates-affiliate-layout.php';
function sanitize_text_field($value) { return trim(strip_tags((string) $value)); }
function wp_is_mobile() { return !empty($GLOBALS['affiliate_test_mobile']); }
class TaxoCommerce_Templates {
    public static function policies_enabled() { return !empty($GLOBALS['affiliate_test_enabled']); }
    public static function installed() { return true; }
    public static function nodes() { return 'wp_seo_nodes'; }
    public static function templates() { return 'wp_seo_templates'; }
}
function is_singular($type = '') { return in_array($type,array('','product'),true) && (!empty($GLOBALS['affiliate_test_external']) || !empty($GLOBALS['product_test_request'])); }
class WC_Product {
    private $id;
    public function __construct($id) { $this->id=$id; }
    public function is_type($type) { return 'external' === $type && !empty($GLOBALS['affiliate_test_external']); }
    public function get_id() { return $this->id; }
    public function get_name() { return 'Product <'.$this->id.'>'; }
    public function get_short_description() { return '<p>REAL_EXCERPT</p>'; }
    public function get_price_html() { return '<span>REAL_PRICE</span>'; }
    public function get_image_id() { return 1; }
    public function get_gallery_image_ids() { return array(); }
    public function get_weight() { return ''; }
    public function get_dimensions($formatted) { return array(); }
    public function get_attributes() { return array(); }
    public function is_visible() { return true; }
    public function get_permalink() { return 'https://example.test/product/'.$this->id; }
    public function get_image($size) { return '<img src="https://example.test/image.png">'; }
}
function wc_get_product($id) { return new WC_Product($id); }
function wp_attachment_is_image($id) { return 1 === $id; }
function wp_kses_post($html) { return $html; }
function wp_strip_all_tags($html) { return strip_tags($html); }
function sanitize_title($text) { return strtolower($text); }
function remove_accents($text) { return $text; }
function seo_attributes_get_product_rows($id) { return array((object) array('attribute_type'=>'power','attribute_name'=>'Power','attribute_value'=>'18 V','attribute_visible'=>1)); }
function wc_print_notices() { echo '<!--PRODUCT_NOTICES-->'; }
function woocommerce_show_product_images() { echo 'NATIVE_GALLERY_'.$GLOBALS['product']->get_id(); }
function woocommerce_template_single_add_to_cart() { echo 'NATIVE_PURCHASE_'.$GLOBALS['product']->get_id(); }
function comments_open($id) { return true; }
function comments_template() { echo 'NATIVE_REVIEWS'; }
function wc_get_related_products($id,$limit) { return array(124); }
function is_search() { return false; }
function is_attachment() { return false; }

function is_front_page() { return in_array($GLOBALS['front_test_request'] ?? '', array('static','posts'), true); }
function is_home() { return 'posts' === ($GLOBALS['front_test_request'] ?? ''); }
function is_preview() { return !empty($GLOBALS['front_test_preview']); }
function is_404() { return false; }
function is_category() { return false; }
function is_tag() { return false; }
function is_tax() { return false; }
function is_paged() { return false; }
function get_queried_object_id() { return is_home() ? 0 : 123; }
function get_post_type($id) { return !empty($GLOBALS['product_test_request']) ? 'product' : 'page'; }
function get_post_status($id) { return 'publish'; }
function get_post_field($key,$id) { return 'post_password' === $key && !empty($GLOBALS['front_test_password']) ? 'secret' : ('post_content' === $key && !empty($GLOBALS['product_test_request']) ? '<p>REAL_DESCRIPTION</p>' : ''); }
function get_post_meta($id,$key,$single) { return $GLOBALS['front_test_market'] ?? 'ES'; }
function apply_filters($hook,$value) { return $value; }
function wp_cache_get($key,$group) { return false; }
function wp_cache_set($key,$value,$group,$expire) {}
function trailingslashit($value) { return rtrim($value, '/\\') . '/'; }
class TCT_Pilot_Router {
    public static function resolve() { return $GLOBALS['front_test_pilot'] ?? ''; }
}
define('TCT_DIR', dirname(__DIR__) . '/');
define('TCT_URL', 'https://example.test/plugin/');
define('TCT_VERSION', '0.4.69');
define('WP_CONTENT_DIR', sys_get_temp_dir() . '/tct-front-test-' . bin2hex(random_bytes(8)));
require_once TCT_DIR . 'includes/class-tct-router.php';
require_once TCT_DIR . 'includes/class-tct-request-registry.php';
require_once TCT_DIR . 'includes/class-tct-designs.php';
$layout_class = TaxoCommerce_Templates_Affiliate_Layout::class;
$design = array('route'=>'affiliate', 'file'=>'template-affiliate.php', 'name'=>'Affiliate', 'active'=>true, 'countries'=>array('ES','FR'), 'layouts'=>array('ES'=>array('desktop'=>array('legacy'))));
$original = $design;
check(null === $layout_class::selected($design, 'ES', 'desktop'), 'legacy active rule without publication preserves original rendering');
$desktop = array(
    array('id'=>'reviews','enabled'=>true,'title'=>'<b>Reviews</b>'),
    array('id'=>'description','enabled'=>true,'title'=>'Details'),
    array('id'=>'assistant','enabled'=>false,'title'=>'Not supported'),
    array('id'=>'unknown','enabled'=>true),
    array('id'=>'reviews','enabled'=>true,'title'=>'Duplicate'),
);
$mobile = array(array('id'=>'specifications','enabled'=>true,'title'=>'Specs'));
$design = $layout_class::with_draft($design, 'ES', array('desktop'=>$desktop,'mobile'=>$mobile));
check($original['layouts'] === $design['layouts'], 'legacy drafts are retained');
check(null === $layout_class::selected($design, 'ES', 'desktop'), 'saving draft does not publish');
$design = $layout_class::publish($design, 'ES');
check(array('reviews','description','assistant') === array_column($layout_class::selected($design, 'ES','desktop'),'id'), 'normalize published order and reject unknown and duplicate IDs');
check(array('specifications') === array_column($layout_class::selected($design,'ES','mobile'),'id'), 'device compositions independent');
check(null === $layout_class::selected($design,'FR','desktop'), 'other market unchanged');
$inactive = $design; $inactive['active'] = false;
check(null === $layout_class::selected($inactive,'ES','desktop'), 'inactive rule ignored');
$direct = $design; $direct['route'] = 'single_product';
check(null === $layout_class::selected($direct,'ES','desktop'), 'direct products unaffected');
$custom = $design; $custom['file'] = 'custom-product.php';
check(null === $layout_class::selected($custom,'ES','desktop'), 'unsupported PHP file preserves original output');
$changed = $layout_class::with_draft($design,'ES',array('desktop'=>$mobile,'mobile'=>$desktop));
check($layout_class::selected($changed,'ES','desktop') === $layout_class::selected($design,'ES','desktop'), 'draft changes do not replace published snapshot');
$changed = $layout_class::publish($changed,'ES');
$changed = $layout_class::restore($changed,'ES');
check($layout_class::selected($changed,'ES','desktop') === $layout_class::selected($design,'ES','desktop'), 'restore previous publication');
$changed = $layout_class::unpublish($changed,'ES');
check(null === $layout_class::selected($changed,'ES','desktop'), 'disable returns original rendering');
$GLOBALS['body_test_options'][TCT_Designs::OPTION]['test-affiliate'] = $design;
$GLOBALS['affiliate_test_enabled'] = true;
$GLOBALS['affiliate_test_external'] = true;
$GLOBALS['tct_template_route'] = 'affiliate';
$GLOBALS['tct_template_design_id'] = 'test-affiliate';
$GLOBALS['tct_template_country'] = 'ES';
$GLOBALS['affiliate_test_mobile'] = false;
$renderer = $layout_class::for_request();
check('Reviews' === $renderer->heading('reviews','Original'), 'sanitized custom title');
check('Original' === $renderer->heading('assistant','Original'), 'unsupported title ignored');
ob_start();
foreach (array('assistant'=>'ASSISTANT','description'=>'DESCRIPTION','reviews'=>'REVIEWS') as $key=>$value) {
    if ($renderer->begin($key)) { echo $value; $renderer->end(); }
}
$renderer->output();
check('REVIEWSDESCRIPTION' === ob_get_clean(), 'body reorders and hides blocks without executing hidden output');
$GLOBALS['affiliate_test_enabled'] = false;
$fallback = $layout_class::for_request();
ob_start();
foreach (array('assistant'=>'ASSISTANT','description'=>'DESCRIPTION','reviews'=>'REVIEWS') as $key=>$value) {
    if ($fallback->begin($key)) { echo $value; $fallback->end(); }
}
$fallback->output();
check('ASSISTANTDESCRIPTIONREVIEWS' === ob_get_clean(), 'suspended policies preserve original block order');
foreach (array('template-product-desktop.php','template-product-mobile.php','template-product-us-desktop.php','template-product-us-mobile.php') as $file) {
    $source = file_get_contents(dirname(__DIR__) . '/templates/' . $file);
    foreach ($layout_class::KEYS as $key) {
        check(1 === substr_count($source, "->begin('" . $key . "')"), 'each supported body block captured exactly once: ' . $file . ' ' . $key);
    }
    check(1 === substr_count($source, '->output();'), 'one body output: ' . $file);
}
$pilot_source = file_get_contents(dirname(__DIR__) . '/templates/template-pilot-vevor.php');
check(1 === substr_count($pilot_source, "->begin('description')") && 1 === substr_count($pilot_source, "->begin('specifications')"), 'pilot product body connected');
echo "PASS: affiliate publication isolation, order, visibility, title, restoration and five renderer integrations.\n";

require_once dirname(__DIR__) . '/includes/class-tct-header-editor.php';
function sanitize_key($value) { return preg_replace('/[^a-z0-9_-]/','',strtolower((string)$value)); }
function sanitize_textarea_field($value) { return strip_tags((string)$value); }
function sanitize_hex_color($value) { return preg_match('/^#[a-fA-F0-9]{6}$/',$value) ? $value : null; }
function esc_url_raw($value,$protocols=array()) { return preg_match('~^https?://~',$value) ? $value : ''; }
function get_option($key,$default=false) { return $GLOBALS['body_test_options'][$key] ?? $default; }
$body_class = TaxoCommerce_Templates_Body_Editor::class;
$body_product = $body_class::normalize(null,'affiliate','desktop');
$body_page = $body_class::normalize(null,'corporate_page','desktop');
$body_mobile = $body_class::normalize(null,'affiliate','mobile');
check(array(40,60) === $body_product['columns'] && array(100) === $body_mobile['columns'], 'responsive body defaults');
check(in_array('body_purchase',array_column($body_product['blocks'],'type'),true) && !in_array('body_purchase',array_column($body_page['blocks'],'type'),true), 'role-specific dynamic blocks');
check('h1' === $body_product['blocks'][1]['style']['text_tag'], 'default title semantic style');
check(isset($body_class::types('taxonomy_product_cat')['body_products']) && !isset($body_class::types('single_post')['body_price']), 'category/post catalog isolation');
$raw_body = $body_product;
$raw_body['columns'] = array(20,20);
$raw_body['extra_rows'] = array_fill(0,8,array(100));
$raw_body['blocks'][] = array('id'=>'bad','type'=>'unknown','row'=>8,'column'=>0,'enabled'=>true);
$raw_body['blocks'][] = array('id'=>'safe','type'=>'body_title','row'=>100,'column'=>100,'enabled'=>true,'style'=>array('font_size'=>999,'text_color'=>'#123456'));
$raw_body['blocks'][] = array('id'=>'safe','type'=>'body_title','enabled'=>true);
$normalized_body = $body_class::normalize($raw_body,'affiliate','desktop');
check(array(40,60) === $normalized_body['columns'] && 4 === count($normalized_body['extra_rows']), 'invalid widths and row count bounded');
$last_body = end($normalized_body['blocks']);
check('safe' === $last_body['id'] && 5 === $last_body['row'] && 0 === $last_body['column'], 'block location clamped and duplicate rejected');
check(!isset($last_body['style']['font_size']) && '#123456' === $last_body['style']['text_color'], 'shared style validation');
$design_a = array('id'=>'design-a','route'=>'affiliate');
$design_b = array('id'=>'design-b','route'=>'affiliate');
$GLOBALS['body_test_options'] = array($body_class::option_key('design-a','ES')=>array('desktop'=>$normalized_body,'mobile'=>$body_mobile));
check($normalized_body === $body_class::config($design_a,'ES','desktop'), 'saved body reloaded');
check($body_product === $body_class::config($design_a,'FR','desktop') && $body_product === $body_class::config($design_b,'ES','desktop'), 'design and country isolation');
check($body_mobile === $body_class::config($design_a,'ES','mobile'), 'device isolation');
check('header' !== $body_class::option_key('design-a','ES') && TCT_Header_Editor::OPTION !== $body_class::option_key('design-a','ES'), 'body never writes global header option');
check(false === TCT_Header_Editor::valid_part('body'), 'body cannot enter shared publication endpoint');
echo "PASS: independent body drafts, default layouts, catalogs, rows, styles and isolation.\n";

require_once dirname(__DIR__) . '/includes/class-tct-header-renderer.php';
require_once dirname(__DIR__) . '/includes/class-tct-header-publication.php';
function wp_json_encode($value,$flags=0) { return json_encode($value,$flags); }
function wp_generate_uuid4() { static $count=0; return 'test-revision-'.++$count; }
function wp_cache_delete($key,$group) {}
function maybe_serialize($value) { return serialize($value); }
function do_action($hook,...$args) {}
class TCT_Body_Test_WPDB {
    public $options = 'test_options';
    public $prefix = 'wp_';
    public function esc_like($value) { return $value; }
    public function get_var($query) { return ''; }
    public $fail_once = '';
    public function prepare($sql,...$args) { return array($sql,$args); }
    public function query($prepared) {
        list($sql,$args) = $prepared;
        if (0 === strpos($sql,'INSERT IGNORE')) {
            list(,$key,$value,$autoload) = $args;
            if (array_key_exists($key,$GLOBALS['body_test_options'])) { return 0; }
        } else {
            list(,$value,$autoload,$key,$previous) = $args;
            if (!array_key_exists($key,$GLOBALS['body_test_options']) || serialize($GLOBALS['body_test_options'][$key]) !== $previous) { return 0; }
        }
        if ($key === $this->fail_once) { $this->fail_once=''; return 0; }
        check('no' === $autoload,'snapshots never autoload');
        $GLOBALS['body_test_options'][$key] = unserialize($value);
        return 1;
    }
}
$wpdb = new TCT_Body_Test_WPDB();
function wp_upload_dir($time=null,$create=true) { return array('basedir'=>WP_CONTENT_DIR . '/uploads','error'=>false); }
function wp_mkdir_p($dir) { return is_dir($dir) || mkdir($dir, 0755, true); }
function WP_Filesystem() { return true; }
class TCT_Body_Test_Filesystem {
    public $fail_write = false;
    public function is_writable($path) { return is_writable($path); }
    public function exists($path) { return file_exists($path); }
    public function put_contents($path,$contents,$mode) { return !$this->fail_write && false !== file_put_contents($path,$contents); }
    public function get_contents($path) { return file_get_contents($path); }
    public function move($from,$to,$overwrite) { return rename($from,$to); }
    public function delete($path) { return !file_exists($path) || unlink($path); }
}
$wp_filesystem = new TCT_Body_Test_Filesystem();
register_shutdown_function(static function () {
    if (!is_dir(WP_CONTENT_DIR)) { return; }
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(WP_CONTENT_DIR, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir(WP_CONTENT_DIR);
});
class TCT_Header_Frontend {
    public static function is_frontend() { return TaxoCommerce_Templates::policies_enabled(); }
    public static function render_current($market='') { return '<header>HEADER_' . esc_html($market) . '</header>'; }
}
class TCT_Footer_Frontend {
    public static function render_current($market='') { return '<footer>FOOTER_' . esc_html($market) . '</footer>'; }
}
function wp_enqueue_style(...$args) {}
function wp_enqueue_script(...$args) {}
function home_url($path='') { return 'https://example.test' . $path; }
function get_bloginfo($key) { return array('name'=>'Fede Test','description'=>'Servicios','language'=>'es-ES','charset'=>'UTF-8')[$key] ?? ''; }
function bloginfo($key) { echo esc_html(get_bloginfo($key)); }
function language_attributes() { echo 'lang="es"'; }
function wp_head() { echo '<!--HEAD-->'; }
function wp_body_open() { echo '<!--BODY_OPEN-->'; }
function wp_footer() { echo '<!--WP_FOOTER-->'; }
function body_class($class) { echo 'class="' . esc_attr($class) . '"'; }
function wpautop($text) { return '' === $text ? '' : '<p>' . $text . '</p>'; }
function the_privacy_policy_link() {}
function get_header() { throw new RuntimeException('Unexpected native fallback'); }
function get_footer() { throw new RuntimeException('Unexpected native fallback'); }
function get_the_post_thumbnail($id,$size,$args) { return ''; }
$front = array('id'=>'front-test','route'=>'front_page','file'=>'template-front.php','countries'=>array('ES','FR'),'active'=>true);
$body_layout = array('palette'=>'white','columns'=>array(100),'second_row'=>true,'second_columns'=>array(100),'extra_rows'=>array(array(100)),
    'blocks'=>array(
        array('id'=>'heading','type'=>'body_title','enabled'=>true,'row'=>0,'column'=>0,'style'=>array('font_size'=>32,'text_tag'=>'h1')),
        array('id'=>'hidden','type'=>'text','enabled'=>false,'row'=>0,'column'=>0,'text'=>'NEVER_SHOWN'),
        array('id'=>'cta','type'=>'button','enabled'=>true,'row'=>2,'column'=>0,'text'=>'Reservar','url'=>'https://example.test/reservas/'),
    ));
$mobile_layout = $body_layout;
$mobile_layout['blocks'][2]['text'] = 'MOBILE_ACTION';
$body_pair = TCT_Template_Exchange::pair(array('desktop'=>$body_layout,'mobile'=>$mobile_layout),'body','front_page');
check(!is_wp_error($body_pair),'body pair validates');
$bundle = TCT_Template_Exchange::bundle($front,'ES');
$bundle['body'] = $body_pair;
$definition = array('schema_version'=>1,'component'=>'template','route'=>'front_page','configuration'=>$bundle);
$validated = TCT_Template_Exchange::definition(json_encode($definition),'template','front_page');
check(!is_wp_error($validated) && $body_pair === $validated['body'],'complete JSON round trip');
check(is_wp_error(TCT_Template_Exchange::definition(json_encode($definition),'template','affiliate')),'cross-route bundle rejected');
$bad = $definition; $bad['configuration']['body']['desktop']['blocks'][0]['type']='php';
check(is_wp_error(TCT_Template_Exchange::definition(json_encode($bad),'template','front_page')),'unsupported type cannot be silently discarded');
$bad = $definition; $bad['configuration']['body']['desktop']['columns']=array(30,40);
check(is_wp_error(TCT_Template_Exchange::definition(json_encode($bad),'template','front_page')),'invalid widths rejected');
$bad = $definition; $bad['configuration']['body']['desktop']['blocks'][]=$bad['configuration']['body']['desktop']['blocks'][0];
check(is_wp_error(TCT_Template_Exchange::definition(json_encode($bad),'template','front_page')),'duplicate IDs rejected');
$before = hash('sha256',wp_json_encode(TCT_Template_Exchange::bundle($front,'ES')));
check(true === TCT_Template_Exchange::save_bundle($front,'ES',$validated,$before),'complete import saves validated drafts');
check($body_pair === $body_class::pair($front,'ES'),'imported body restored in designer');
check(null === TCT_Body_Publication::state($front,'ES')['current'],'import never publishes');
check(is_wp_error(TCT_Template_Exchange::save_bundle($front,'ES',$validated,'stale')),'stale complete draft rejected');
check(true === TCT_Body_Publication::change($front,'ES','publish',$body_pair,''),'publish front explicitly');
$state = TCT_Body_Publication::state($front,'ES');
check($body_pair === $state['current'] && null === $state['previous'],'first publication isolated from fallback');
check(null === TCT_Body_Publication::state($front,'FR')['current'],'FR remains untouched');
check(is_wp_error(TCT_Body_Publication::change($front,'ES','disable',null,'')),'stale publication rejected');
$html = TCT_Body_Publication::render($state['current']['desktop'],'desktop',123,'ES');
check(false !== strpos($html,'Page &lt;123&gt;') && false !== strpos($html,'Reservar') && false === strpos($html,'NEVER_SHOWN'),'native title, ordered button, disabled block and escaping');
check(false !== strpos($html,'--tct-block-size:32px'),'individual style reaches public renderer');

check('json' === TCT_Body_Publication::snapshot($front,'ES')['source'],'published JSON files are the active source');
$directory = WP_CONTENT_DIR . '/uploads/taxocommerce-templates/published-front/' . hash('sha256',$front['id']) . '/es';
$desktop_file = $directory . '/desktop-' . $state['current_files']['desktop'] . '.json';
$mobile_file = $directory . '/mobile-' . $state['current_files']['mobile'] . '.json';
check(is_readable($desktop_file) && is_readable($mobile_file) && is_readable($directory.'/.htaccess'),'two device files and access protection exist');
check($body_pair['desktop'] === json_decode(file_get_contents($desktop_file),true),'desktop file is the published layout');
check($body_pair['mobile'] === json_decode(file_get_contents($mobile_file),true),'mobile file is independent');
$GLOBALS['body_test_options'][TCT_Designs::OPTION] = array($front['id']=>$front);
$GLOBALS['affiliate_test_enabled'] = true;
$GLOBALS['affiliate_test_external'] = false;
$GLOBALS['front_test_request'] = 'static';
$GLOBALS['front_test_market'] = 'ES';
$GLOBALS['affiliate_test_mobile'] = false;
wp_mkdir_p(TCT_Router::library_dir());
$legacy_file = TCT_Router::library_dir() . 'template-front.php';
file_put_contents($legacy_file, '<?php echo "LEGACY_BODY";');
check($legacy_file === TCT_Router::path('template-front.php'),'legacy library override exists');
$fixed = TCT_Body_Publication::template_path();
$resolved = TCT_Request_Registry::resolve('/theme/front-page.php');
check($fixed === $resolved && $front['id'] === $GLOBALS['tct_template_design_id'],'complete route selects fixed renderer over library PHP');
check($fixed === TCT_Body_Publication::prefer_front($legacy_file),'late legacy loader cannot replace published FRONT');
$html = capture(static function () use ($resolved) { require $resolved; });
check(false !== strpos($html,'HEADER_ES') && false !== strpos($html,'FOOTER_ES') && false !== strpos($html,'Page &lt;123&gt;') && false !== strpos($html,'Reservar') && false === strpos($html,'MOBILE_ACTION') && false === strpos($html,'LEGACY_BODY'),'desktop public document renders published body and independent header/footer');
check(1 === substr_count($html,'<!--HEAD-->') && 1 === substr_count($html,'<!--WP_FOOTER-->'),'WordPress document hooks run once');
$GLOBALS['affiliate_test_mobile'] = true;
$resolved = TCT_Request_Registry::resolve('/theme/front-page.php');
$html = capture(static function () use ($resolved) { require $resolved; });
check(false !== strpos($html,'MOBILE_ACTION') && false === strpos($html,'Reservar'),'mobile request uses its own JSON');
$GLOBALS['affiliate_test_mobile'] = false;
$GLOBALS['front_test_request'] = 'posts';
$resolved = TCT_Request_Registry::resolve('/theme/home.php');
check($fixed === $resolved,'posts homepage can render a published FRONT without a static page');
$html = capture(static function () use ($resolved) { require $resolved; });
check(false !== strpos($html,'Fede Test') && false !== strpos($html,'Reservar'),'posts homepage title falls back to native site name');
$GLOBALS['front_test_request'] = 'static';
$GLOBALS['front_test_preview'] = true;
check('' === TCT_Body_Publication::route_for_design($front,'ES'),'preview never uses published replacement');
$GLOBALS['front_test_preview'] = false;
$GLOBALS['front_test_password'] = true;
check('' === TCT_Body_Publication::route_for_design($front,'ES'),'password protected page never uses published replacement');
$GLOBALS['front_test_password'] = false;
$GLOBALS['front_test_market'] = 'FR';
check($legacy_file === TCT_Request_Registry::resolve('/theme/front-page.php'),'unpublished market retains legacy fallback');
$GLOBALS['front_test_market'] = 'ES';
$GLOBALS['affiliate_test_enabled'] = false;
check('/theme/front-page.php' === TCT_Request_Registry::resolve('/theme/front-page.php') && $legacy_file === TCT_Body_Publication::prefer_front($legacy_file),'policy switch suspends both routers');
$GLOBALS['affiliate_test_enabled'] = true;
$GLOBALS['front_test_pilot'] = '/pilot/template-pilot-vevor.php';
check($GLOBALS['front_test_pilot'] === TCT_Request_Registry::resolve('/theme/front-page.php') && $GLOBALS['front_test_pilot'] === TCT_Body_Publication::prefer_front($GLOBALS['front_test_pilot']),'protected pilot retains priority');
unset($GLOBALS['front_test_pilot']);
$other = $front; $other['id'] = 'conflict';
$GLOBALS['body_test_options'][TCT_Designs::OPTION][$other['id']] = $other;
check($legacy_file === TCT_Body_Publication::prefer_front($legacy_file),'conflicting active designs are never chosen arbitrarily');
unset($GLOBALS['body_test_options'][TCT_Designs::OPTION][$other['id']]);
$GLOBALS['body_test_options'][TCT_Designs::OPTION][$front['id']]['active'] = false;
check($legacy_file === TCT_Body_Publication::prefer_front($legacy_file),'inactive design never overrides legacy');
$GLOBALS['body_test_options'][TCT_Designs::OPTION][$front['id']]['active'] = true;
$option = TCT_Body_Publication::PREFIX . hash('sha256',$front['id']) . '_es';
$raw_state = $GLOBALS['body_test_options'][$option];
unset($GLOBALS['body_test_options'][$option]['current_files']);
check('database_legacy' === TCT_Body_Publication::snapshot($front,'ES')['source'] && $fixed === TCT_Request_Registry::resolve('/theme/front-page.php'),'0.4.68 publications work without migration writes');
$GLOBALS['body_test_options'][$option] = $raw_state;
file_put_contents($desktop_file,'{"invalid":true}');
check('database_recovery' === TCT_Body_Publication::snapshot($front,'ES')['source'] && $fixed === TCT_Request_Registry::resolve('/theme/front-page.php'),'corrupt JSON retains last published database copy and never loads old FRONT');
$html = capture(static function () use ($fixed) { require $fixed; });
check(false !== strpos($html,'Reservar') && false === strpos($html,'LEGACY_BODY'),'recovery renders the valid publication');
$changed = $body_pair; $changed['desktop']['blocks'][2]['text'] = 'NEW_ACTION';
$wp_filesystem->fail_write = true;
check(is_wp_error(TCT_Body_Publication::change($front,'ES','publish',$changed,$state['revision'])),'failed file write rejects publication');
check($state['current'] === TCT_Body_Publication::state($front,'ES')['current'] && $state['revision'] === TCT_Body_Publication::state($front,'ES')['revision'],'failed write leaves current publication and revision unchanged');
$wp_filesystem->fail_write = false;
check(true === TCT_Body_Publication::change($front,'ES','publish',$changed,$state['revision']),'second explicit publication succeeds');
$second = TCT_Body_Publication::state($front,'ES');
$html = capture(static function () use ($fixed) { require $fixed; });
check(false !== strpos($html,'NEW_ACTION') && false === strpos($html,'Reservar'),'second publication takes effect in the same fixed renderer');
check(true === TCT_Body_Publication::change($front,'ES','restore',null,$second['revision']),'restore previous composition');
check($body_pair === TCT_Body_Publication::snapshot($front,'ES')['layouts'] && 'json' === TCT_Body_Publication::snapshot($front,'ES')['source'],'restore repairs and selects previous JSON');
$restored = TCT_Body_Publication::state($front,'ES');
check(true === TCT_Body_Publication::change($front,'ES','disable',null,$restored['revision']),'disable restores legacy route');
check(null === TCT_Body_Publication::state($front,'ES')['current'] && $body_pair === $body_class::pair($front,'ES'),'disable preserves draft');
check($legacy_file === TCT_Request_Registry::resolve('/theme/front-page.php'),'legacy PHP only runs without applicable publication');
check(!TCT_Body_Publication::supports(array('route'=>'single_product','file'=>'custom-product.php')),'arbitrary custom commercial PHP is not replaced');
$empty = array('palette'=>'white','columns'=>array(100),'blocks'=>array(array('id'=>'image','type'=>'body_image','enabled'=>true,'row'=>0,'column'=>0)));
check(false !== strpos(TCT_Body_Publication::render($empty,'desktop',0,'ES'),'tct-body-public'),'empty optional dynamic content retains published container');
foreach (array('desktop','mobile') as $device) {
    $source=file_get_contents(dirname(__DIR__).'/templates/template-front-'.$device.'.php');
    check(false === strpos($source,'TCT_Body_Publication::'),'legacy variants are no longer the dynamic rendering engine');
}
echo "PASS: complete JSON, persistent FRONT publication, independent public route and document, device/market isolation, legacy conflict, recovery and rollback.\n";

$category_design = array('id'=>'category-filter-test','route'=>'taxonomy_product_cat','file'=>'template-category.php','countries'=>array('ES'),'active'=>true);
check(TCT_Body_Publication::supports($category_design),'native category supports publication');
check(isset($body_class::types('taxonomy_product_cat')['body_product_filter']),'category filter registered');
check(!isset($body_class::types('front_page')['body_product_filter']),'FRONT does not expose disconnected filter');
$category_layout = array('palette'=>'white','columns'=>array(30,70),'blocks'=>array(
    array('id'=>'filter','type'=>'body_product_filter','enabled'=>true,'row'=>0,'column'=>0),
    array('id'=>'results','type'=>'body_products','enabled'=>true,'row'=>0,'column'=>1,'collection_limit'=>12,'collection_columns'=>2)
));
$category_pair = TCT_Template_Exchange::pair(array('desktop'=>$category_layout,'mobile'=>$category_layout),'body','taxonomy_product_cat');
check(!is_wp_error($category_pair),'filter survives JSON validation');
check(true === TCT_Body_Publication::change($category_design,'ES','publish',$category_pair,''),'category publication persisted');
check('json' === TCT_Body_Publication::snapshot($category_design,'ES')['source'],'category snapshot is JSON');
$invalid_pair = $category_pair;
$invalid_pair['desktop']['blocks'][1]['enabled'] = false;
$category_state = TCT_Body_Publication::state($category_design,'ES');
check(is_wp_error(TCT_Body_Publication::change($category_design,'ES','publish',$invalid_pair,$category_state['revision'])),'filter without results rejected');
echo "PASS: category filter registration, JSON and publication guard.\n";


// Product publication must take effect on the real router, not only the draft.
$product_design = array('id'=>'product-test','route'=>'single_product','file'=>'template-product.php','countries'=>array('ES','FR'),'active'=>true);
check(TCT_Body_Publication::supports($product_design),'built-in product publication enabled');
check(!TCT_Body_Publication::supports(array('route'=>'affiliate','file'=>'template-affiliate.php')),'specialized affiliate stays independent');
check(isset($body_class::types('single_product')['shortcode']) && !isset($body_class::types('single_product')['body_product_filter']),'optional registered integrations, no disconnected filter');
$desktop_product = $body_class::normalize(null,'single_product','desktop');
$mobile_product = $body_class::normalize(null,'single_product','mobile');
$mobile_product['blocks'] = array_values(array_filter($mobile_product['blocks'],static function($block) { return !in_array($block['type'],array('body_price','body_reviews'),true); }));
$product_pair = TCT_Template_Exchange::pair(array('desktop'=>$desktop_product,'mobile'=>$mobile_product),'body','single_product');
check(!is_wp_error($product_pair),'default product JSON pair validates');
$GLOBALS['body_test_options'][TCT_Designs::OPTION] = array($product_design['id']=>$product_design);
$GLOBALS['front_test_request'] = '';
$GLOBALS['product_test_request'] = true;
$GLOBALS['front_test_market'] = 'ES';
$GLOBALS['affiliate_test_enabled'] = true;
$GLOBALS['affiliate_test_external'] = false;
$legacy_product = TCT_Router::path('template-product.php');
check($legacy_product === TCT_Request_Registry::resolve('/theme/single-product.php'),'draft-only product retains legacy PHP');
check(true === TCT_Body_Publication::change($product_design,'ES','publish',$product_pair,''),'publish product body');
check('json' === TCT_Body_Publication::snapshot($product_design,'ES')['source'],'product pair physically published');
check($fixed === TCT_Request_Registry::resolve('/theme/single-product.php'),'product resolver selects fixed public renderer');
check($fixed === TCT_Body_Publication::prefer_front($legacy_product),'late product loader respects explicit publication');
$html = capture(static function() use ($fixed) { require $fixed; });
foreach (array('NATIVE_GALLERY_123','REAL_EXCERPT','REAL_DESCRIPTION','REAL_PRICE','NATIVE_PURCHASE_123','18 V','NATIVE_REVIEWS','Product &lt;124&gt;','HEADER_ES','FOOTER_ES') as $expected) {
    check(false !== strpos($html,$expected),'published desktop contains '.$expected);
}
check(taxocommerce_templates_stock_alert_published_product() && false !== strpos(taxocommerce_templates_stock_alert_consent_text(),'Fede Test') && false === strpos(taxocommerce_templates_stock_alert_consent_text(),'Distribuidor de Herramientas'),'stock alert consent uses the current site on published products');
check(false === stripos($html,'dependiente') && false === strpos($html,'LEGACY_BODY'),'no implicit commercial block');
$GLOBALS['affiliate_test_mobile'] = true;
$html = capture(static function() use ($fixed) { require $fixed; });
check(false === strpos($html,'REAL_PRICE') && false === strpos($html,'NATIVE_REVIEWS') && false !== strpos($html,'NATIVE_PURCHASE_123'),'mobile selection controls rendered blocks');
$GLOBALS['affiliate_test_mobile'] = false;
$GLOBALS['front_test_password'] = true;
check('' === TCT_Body_Publication::route_for_design($product_design,'ES'),'password protected product does not bypass native access');
$GLOBALS['front_test_password'] = false;
$GLOBALS['front_test_market'] = 'FR';
check($legacy_product === TCT_Request_Registry::resolve('/theme/single-product.php'),'unpublished product market keeps legacy');
$GLOBALS['front_test_market'] = 'ES';
$GLOBALS['front_test_pilot'] = '/pilot/template-pilot-vevor.php';
check($GLOBALS['front_test_pilot'] === TCT_Request_Registry::resolve('/theme/single-product.php'),'pilot retains precedence over product design');
unset($GLOBALS['front_test_pilot']);
$affiliate_design = array('id'=>'protected-affiliate','route'=>'affiliate','file'=>'template-affiliate.php','countries'=>array('ES'),'active'=>true);
$GLOBALS['body_test_options'][TCT_Designs::OPTION][$affiliate_design['id']] = $affiliate_design;
$GLOBALS['affiliate_test_external'] = true;
check(TCT_Router::path('template-affiliate.php') === TCT_Request_Registry::resolve('/theme/single-product.php'),'explicit affiliate retains precedence');
$GLOBALS['affiliate_test_external'] = false;
$product_state = TCT_Body_Publication::state($product_design,'ES');
check(true === TCT_Body_Publication::change($product_design,'ES','disable',null,$product_state['revision']),'product rollback disables publication');
check($legacy_product === TCT_Request_Registry::resolve('/theme/single-product.php'),'disable returns product legacy PHP');
echo "PASS: product publication, physical JSON, native product blocks, device isolation and route precedence.\n";
