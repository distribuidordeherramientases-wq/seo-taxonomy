<?php
/**
 * Exercise the real local demand collector, both aggregators and the specialist.
 * WordPress and database access are simulated; no remote data or credentials.
 */
define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );
set_error_handler( static function ( $severity, $message, $file, $line ) {
    throw new ErrorException( $message, 0, $severity, $file, $line );
} );
function catalog_assert( $condition, $description ) {
    if ( ! $condition ) { throw new RuntimeException( $description ); }
}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function remove_accents( $value ) { return $value; }
function __( $value, $domain = '' ) { return $value; }
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_url_raw( $value ) { return (string) $value; }
function number_format_i18n( $value, $decimals = 0 ) { return number_format( (float) $value, $decimals ); }
function home_url( $path ) { return 'https://example.test' . $path; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function seo_google_normalize_url( $url ) { return rtrim( $url, '/' ); }
function seo_google_table( $suffix ) { return 'wp_seo_google_' . $suffix; }
function seo_google_table_exists( $table ) { return true; }
function taxonomy_exists( $taxonomy ) { return 'product_cat' === $taxonomy && empty( $GLOBALS['no_taxonomy'] ); }
function is_wp_error( $value ) { return false; }
function get_terms( $args ) {
    return array(
        (object) array( 'term_id' => 10, 'name' => 'Drills', 'slug' => 'drills', 'parent' => 0 ),
        (object) array( 'term_id' => 11, 'name' => 'Cordless drills', 'slug' => 'cordless-drills', 'parent' => 10 ),
    );
}
function get_term_link( $term ) { return home_url( '/categories/' . $term->slug . '/' ); }
function url_to_postid( $url ) {
    return false !== strpos( $url, '/drill-product/' ) ? 42 : 0;
}
function get_post_type( $id ) { return 'product'; }
function get_post_status( $id ) { return 'publish'; }
function wp_get_post_terms( $id, $taxonomy ) { return array( get_terms( array() )[1] ); }
function seo_analista_is_ready() { return empty( $GLOBALS['no_gsc'] ); }
function seo_analista_resolve_property_id() { return 'sc-domain:example.test'; }
function seo_analista_clean_query( $text ) { return sanitize_text_field( $text ); }
function seo_google_get_analysis_period( $property, $days ) {
    return array( 'current_from' => '2026-11-01', 'current_to' => '2026-11-28', 'previous_from' => '2026-10-04', 'previous_to' => '2026-10-31' );
}
function seo_analista_period_metrics( $property, $from, $to ) {
    $GLOBALS['coverage_reads']++;
    return array( 'source'=>'gsc_property_web_final', 'days_expected'=>28, 'days_available'=>28 );
}
function get_transient( $key ) { throw new RuntimeException( 'Unexpected legacy cache read' ); }
function set_transient( $key, $value, $ttl ) { throw new RuntimeException( 'Unexpected legacy cache write' ); }
function wp_remote_get() { throw new RuntimeException( 'Unexpected remote call' ); }
function wp_remote_post() { throw new RuntimeException( 'Unexpected remote call' ); }
function fixture_pair( $query, $url, $impressions, $clicks, $position ) {
    return array( 'query_hash'=>hash('sha256',$query), 'page_hash'=>hash('sha256',$url), 'query_text'=>$query, 'page_url'=>$url, 'impressions'=>$impressions, 'clicks'=>$clicks, 'position_weight'=>$position*$impressions );
}
$GLOBALS['coverage_reads'] = 0;
$GLOBALS['wpdb'] = new class {
    public $term_relationships = 'wp_term_relationships';
    public $term_taxonomy = 'wp_term_taxonomy';
    public $posts = 'wp_posts';
    public $last_error = '';
    public $pair_reads = 0;
    public $catalog_reads = 0;
    public $fail_previous = false;
    public $fail_catalog = false;
    public $empty_sample = false;
    public function prepare( $sql, ...$values ) { return array( 'sql'=>$sql, 'values'=>$values ); }
    public function get_results( $query, $format ) {
        $this->last_error = '';
        if ( is_array( $query ) && false !== strpos( $query['sql'], 'GROUP BY query_hash,page_hash' ) ) {
            ++$this->pair_reads;
            $current = '2026-11-01' === $query['values'][1];
            catalog_assert( 2.0 === $query['values'][3] && 40000 === $query['values'][4], 'existing pair threshold and bound' );
            if ( !$current && $this->fail_previous ) {
                $this->last_error = 'fixture failure';
                return null;
            }
            if ( $this->empty_sample ) { return array(); }
            if ( $current ) {
                return array(
                    fixture_pair('cordless drill',home_url('/drill-product/'),20,0,8),
                    fixture_pair('drill category',home_url('/categories/cordless-drills/'),10,1,6),
                    fixture_pair('remote drill','https://foreign.test/drill-product/',7,0,9),
                    fixture_pair('blue textile',home_url('/textile/'),5,0,3),
                    fixture_pair('blue textiles',home_url('/textile/'),4,1,5),
                );
            }
            return array(
                fixture_pair('cordless drill',home_url('/drill-product/'),10,1,12),
                fixture_pair('old query',home_url('/categories/drills/'),6,0,4),
            );
        }
        if ( is_string( $query ) && false !== strpos( $query, 'SELECT tr.object_id, tt.term_id' ) ) {
            ++$this->catalog_reads;
            if ( $this->fail_catalog ) { $this->last_error = 'fixture failure'; return null; }
            return array( array('object_id'=>42,'term_id'=>10),array('object_id'=>42,'term_id'=>11),array('object_id'=>43,'term_id'=>11) );
        }
        throw new RuntimeException( 'Unexpected additional SQL read' );
    }
    public function get_row( $sql, $format ) { return array('stored_rows'=>7,'latest_date'=>'2026-11-28','current_rows'=>5,'previous_rows'=>2); }
    public function get_var( $sql ) { return 7; }
};
$root = dirname( __DIR__ );
require $root . '/includes/class-taxocommerce-insights-data-quality.php';
require $root . '/includes/google/seo-google-demand-catalog.php';
require $root . '/includes/analysis/analista-contenido.php';
require $root . '/includes/analysis/analista-search-console.php';
require $root . '/includes/analysis/analista-catalogo.php';

if ( in_array( '--no-taxonomy', $argv, true ) ) {
    $GLOBALS['no_taxonomy'] = true;
    $report = taxocommerce_insights_catalog_build( 28 );
    catalog_assert( 'unavailable' === $report['catalog']['category_state'] && null === $report['catalog']['categories_in_catalog'], 'ordinary WordPress without WooCommerce: no fake zero categories' );
    catalog_assert( null === $report['summary']['mapped_sample_impressions'] && array() === $report['categories'] && 0 === $GLOBALS['wpdb']->catalog_reads, 'missing category mapping is not a zero coverage result' );
    catalog_assert( 2 === $GLOBALS['wpdb']->pair_reads && !empty($report['unmapped_queries']), 'GSC evidence remains visible without optional catalog' );
    $unmapped = array_column($report['unmapped_queries'],null,'query');
    catalog_assert( 20.0 === $unmapped['cordless drill']['impressions'], 'product with no category in the current index remains unmapped' );
    echo "Insights Catalog: unavailable WooCommerce taxonomy handled independently OK.\n";
    exit(0);
}

$report = taxocommerce_insights_catalog_build( 28 );
catalog_assert( 2 === $GLOBALS['wpdb']->pair_reads && 1 === $GLOBALS['wpdb']->catalog_reads && 2 === $GLOBALS['coverage_reads'], 'one pair read per period, one catalog read, existing property coverage reads' );
catalog_assert( 'catalog_evidence' === $report['kind'] && hash('sha256','sc-domain:example.test') === $report['property_fingerprint'], 'structured snapshot and identity' );
catalog_assert( 5 === $report['scope']['current_pairs'] && 2 === $report['scope']['previous_pairs'] && false === $report['scope']['exhaustive'] && false === $report['scope']['sample_comparable'], 'bounded pair samples not exhaustiveness or comparable total demand' );
catalog_assert( true === $report['gsc_property_coverage']['comparable'] && 30.0 === $report['summary']['mapped_sample_impressions'] && 16.0 === $report['summary']['unmapped_sample_impressions'], 'property coverage does not promote sample to total; foreign host not mapped' );
$by_id = array_column($report['categories'],null,'term_id');
catalog_assert( 2 === $by_id[10]['published_products_in_branch'] && 2 === $by_id[11]['published_products_in_branch'], 'native branch products deduplicated within branch, not across ancestors' );
catalog_assert( 30.0 === $by_id[10]['impressions'] && 30.0 === $by_id[11]['impressions'], 'ancestor rollup retained, summary counts evidence only once' );
$child_queries = array_column($by_id[11]['query_sample'],null,'query');
catalog_assert( 10.0 === $child_queries['cordless drill']['previous_sample_impressions'], 'observed prior query evidence retained within the category' );
catalog_assert( 16.0 === $by_id[10]['previous_sample_impressions'] && 10.0 === $by_id[11]['previous_sample_impressions'], 'previous sample preserved, not fabricated growth' );
$unmapped = array_column($report['unmapped_queries'],null,'query');
catalog_assert( 7.0 === $unmapped['remote drill']['impressions'] && 0.0 === $unmapped['remote drill']['clicks'] && null === $unmapped['remote drill']['previous_sample_impressions'], 'observed zero clicks and absent history differ' );
catalog_assert( !empty($report['families']) && !array_key_exists('decision',$report['families'][0]) && !array_key_exists('score',$report['families'][0]), 'lexical families without action or priority' );
catalog_assert( !array_key_exists('trend',$by_id[10]) && !array_key_exists('decision',$by_id[10]), 'no unsupported comparison or commercial instruction' );
$before = $GLOBALS['wpdb']->pair_reads;
ob_start();
taxocommerce_insights_catalog_render( $report );
$html = ob_get_clean();
catalog_assert( $before === $GLOBALS['wpdb']->pair_reads && false !== strpos($html,'Consultas sin relación de catálogo verificada') && false !== strpos($html,'Familias de consultas'), 'same snapshot rendered without collection' );

$GLOBALS['wpdb']->fail_previous = true;
$GLOBALS['wpdb']->fail_catalog = true;
$partial = taxocommerce_insights_catalog_build( 28 );
catalog_assert( null === $partial['scope']['previous_pairs'] && 'unavailable' === $partial['scope']['previous_state'] && null === $partial['categories'][0]['previous_sample_impressions'], 'failed previous sample is not zero' );
catalog_assert( 'failed' === $partial['catalog']['product_count_state'] && null === $partial['categories'][0]['published_products_in_branch'], 'failed catalog count remains unavailable' );
$GLOBALS['wpdb']->fail_previous = false;
$GLOBALS['wpdb']->fail_catalog = false;
$GLOBALS['wpdb']->empty_sample = true;
$empty = taxocommerce_insights_catalog_build( 28 );
catalog_assert( 0 === $empty['scope']['current_pairs'] && 0.0 === $empty['summary']['mapped_sample_impressions'] && null === $empty['summary']['mapped_share_of_sample'], 'observed empty sample and undefined share' );
$GLOBALS['no_gsc'] = true;
$missing = taxocommerce_insights_catalog_build(28);
catalog_assert( false === $missing['gsc_ready'] && null === $missing['summary']['mapped_sample_impressions'] && null === $missing['scope']['current_pairs'], 'unavailable GSC distinguished from successful empty read' );
$GLOBALS['no_gsc'] = false;
$GLOBALS['wpdb']->empty_sample = false;

// Original consumers still receive their commercial fields and data shape.
$period = seo_google_get_analysis_period('sc-domain:example.test',28);
$pairs = seo_google_demand_get_query_page_rows('sc-domain:example.test',$period,2);
$legacy_categories = seo_google_demand_build_category_metrics('sc-domain:example.test',$period,2,$pairs);
$legacy_unmapped = seo_google_demand_build_unmapped_queries('sc-domain:example.test',$period,2,200,$pairs);
$legacy_clusters = seo_google_demand_build_intent_clusters($legacy_unmapped,30);
catalog_assert( isset($legacy_categories['categories'][0]['recommendation'],$legacy_categories['categories'][0]['score']) && isset($legacy_clusters[0]['decision'],$legacy_clusters[0]['score']), 'legacy recommendation APIs retain existing semantics by default' );
echo "Insights Catalog: shared local pair reads, native counts, absent/zero evidence, source failures, neutral families and legacy compatibility OK.\n";
