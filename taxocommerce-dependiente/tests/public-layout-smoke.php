<?php
/**
 * Minimal public layout regression without WordPress or database.
 *
 * Run: php taxocommerce-dependiente/tests/public-layout-smoke.php
 */
define( 'ABSPATH', __DIR__ );
define( 'TAXOCOMMERCE_DEPENDIENTE_VERSION', '0.3.81' );
define( 'TAXOCOMMERCE_DEPENDIENTE_FILE', dirname( __DIR__ ) . '/taxocommerce-dependiente.php' );
define( 'TAXOCOMMERCE_DEPENDIENTE_PATH', dirname( __DIR__ ) . '/' );

$GLOBALS['tcd_test_thumbnail'] = true;
$GLOBALS['tcd_test_content'] = '[taxocommerce_dependiente_moderno]';
$GLOBALS['tcd_test_styles'] = array();
$GLOBALS['tcd_test_page_template'] = '';
$GLOBALS['shortcode_tags'] = array();

function is_singular() { return true; }
function get_queried_object_id() { return 100; }
function get_post( $id ) { return (object) array( 'ID' => $id, 'post_type' => 'page', 'post_content' => $GLOBALS['tcd_test_content'] ); }
function get_page_template_slug( $id ) { return $GLOBALS['tcd_test_page_template']; }
function strip_shortcodes( $content ) { return preg_replace( '/\\[\\/?taxocommerce_dependiente(?:_moderno|_productos)?(?:[^\\]]*)\\]/', '', $content ); }
function shortcode_exists( $tag ) { return isset( $GLOBALS['shortcode_tags'][ $tag ] ); }
function add_shortcode( $tag, $callback ) { $GLOBALS['shortcode_tags'][ $tag ] = $callback; }
function wp_strip_all_tags( $content ) { return strip_tags( $content ); }
function has_shortcode( $content, $shortcode ) { return 1 === preg_match( '/\\[' . preg_quote( $shortcode, '/' ) . '(?=[\\s\\]\\/])/', $content ); }
function has_post_thumbnail( $id ) { return $GLOBALS['tcd_test_thumbnail']; }
function get_the_post_thumbnail( $id, $size, $args ) { return '<img src="portrait.jpg" class="' . $args['class'] . '" alt="Dependiente">'; }
function wp_kses_post( $markup ) { return $markup; }
function wp_unique_id( $prefix ) { return $prefix . '1'; }
function rest_url( $path ) { return 'https://example.test/wp-json/' . $path; }
function esc_attr( $value ) { return htmlspecialchars( $value, ENT_QUOTES, 'UTF-8' ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function get_query_var( $name, $default = '' ) { return $GLOBALS['tcd_test_query_vars'][ $name ] ?? $default; }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function esc_attr__( $value, $domain ) { return $value; }
function esc_url( $value ) { return $value; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function plugins_url( $path, $plugin ) { return 'https://example.test/wp-content/plugins/taxocommerce-dependiente/' . $path; }
function wp_enqueue_style( $name, $url, $deps, $version ) { $GLOBALS['tcd_test_styles'][] = array( $name, $url, $version ); }
function home_url( $path ) { return 'https://example.test' . $path; }
function wp_parse_url( $url, $part ) { return parse_url( $url, $part ); }
function wp_get_environment_type() { return 'production'; }

require dirname( __DIR__ ) . '/includes/class-tcd-search.php';

function tcd_expect( $condition, $why ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $why . PHP_EOL );
        exit( 1 );
    }
}

$body = TaxoCommerce_Dependiente_Search::assistant_page_classes( array( 'page' ) );
tcd_expect( in_array( 'tcd-assistant-page', $body, true ), 'Assistant pages are scoped with a body class' );
TaxoCommerce_Dependiente_Search::enqueue_frontend_styles();
tcd_expect( 1 === count( $GLOBALS['tcd_test_styles'] ), 'Public CSS is enqueued for shortcode page' );
tcd_expect( false !== strpos( $GLOBALS['tcd_test_styles'][0][1], 'assistant-public.css' ), 'Expected public stylesheet' );

$theme_template = '/theme/page.php';
$standalone = TaxoCommerce_Dependiente_Search::standalone_template( $theme_template );
tcd_expect( $standalone !== $theme_template, 'Dedicated shortcode page uses independent Dependiente shell' );
tcd_expect( is_readable( $standalone ), 'Public shell template exists' );
tcd_expect( false !== strpos( $standalone, 'templates/assistant-page.php' ), 'Loaded plugin template, not customer theme' );
tcd_expect( in_array( 'tcd-assistant-standalone', $body, true ), 'Dedicated shortcode page gets standalone class' );
$template_source = file_get_contents( $standalone );
tcd_expect( false !== strpos( $template_source, 'dht_template_render_footer()' ), 'Shared Templates footer is rendered only with shared header' );
tcd_expect( false !== strpos( $template_source, 'if ( ! $taxocommerce_dependiente_shared_header )' ), 'Independent fallback footer remains' );
tcd_expect( false !== strpos( $template_source, 'The shared footer closes body/html and invokes wp_footer() itself' ), 'Footer hooks are not duplicated on shared pages' );
tcd_expect( false !== strpos( $template_source, "TaxoCommerce_Templates::policies_enabled()" ), 'Templates header is only used when enabled' );
tcd_expect( false !== strpos( $template_source, "dht_template_render_header()" ), 'Dedicated assistant can use the storefront shared header' );
tcd_expect( false !== strpos( $template_source, "dht_compact_dependiente_header" ), 'Shared header keeps the existing compact assistant mode' );
tcd_expect( false !== strpos( $template_source, "<?php else : ?>\n<!doctype html>" ), 'Standalone fallback remains when Templates is absent' );

foreach ( array( 'wp_head()', 'wp_footer()', 'wp_body_open()', 'the_content()', 'tcd-public-shell__header', 'tcd-public-shell__main', 'tcd-public-shell__footer' ) as $required ) {
    tcd_expect( false !== strpos( $template_source, $required ), 'Standalone shell preserves ' . $required );
}
tcd_expect( false === strpos( $template_source, 'get_header()' ), 'Standalone shell cannot inherit oversized theme header' );
tcd_expect( false === strpos( $template_source, 'get_footer()' ), 'Standalone shell cannot put theme footer in side column' );

$GLOBALS['tcd_test_content'] = '<!-- wp:shortcode -->[taxocommerce_dependiente_moderno]<!-- /wp:shortcode -->';
tcd_expect( $standalone === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Gutenberg shortcode block qualifies for standalone shell' );
$GLOBALS['tcd_test_content'] = '<h2>Editorial content</h2>[taxocommerce_dependiente_moderno]';
tcd_expect( $theme_template === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Embedding assistant in an article retains its original theme' );
// A legacy plugin's shortcode must be left alone, even if it is installed.
$GLOBALS['shortcode_tags']['taxocommerce_dependiente_productos'] = 'legacy_other_plugin';
TaxoCommerce_Dependiente_Search::register_shortcodes();
tcd_expect( 'legacy_other_plugin' === $GLOBALS['shortcode_tags']['taxocommerce_dependiente_productos'], 'Another plugin keeps its legacy shortcode handler' );
$GLOBALS['tcd_test_content'] = '[taxocommerce_dependiente_productos]';
tcd_expect( $theme_template === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Other plugin legacy page retains its template' );

// An unclaimed historical shortcode can use the modern frontend, no DB change.
unset( $GLOBALS['shortcode_tags']['taxocommerce_dependiente_productos'] );
TaxoCommerce_Dependiente_Search::register_shortcodes();
tcd_expect(
    array( 'TaxoCommerce_Dependiente_Search', 'shortcode' ) === $GLOBALS['shortcode_tags']['taxocommerce_dependiente_productos'],
    'Modern plugin registers only an unclaimed legacy shortcode'
);
tcd_expect( $standalone === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Historical shortcode now selects the same independent template' );
tcd_expect( in_array( 'tcd-assistant-standalone', TaxoCommerce_Dependiente_Search::assistant_page_classes( array( 'page' ) ), true ), 'Historical shortcode shares safe body scope' );

$GLOBALS['tcd_test_content'] = '[taxocommerce_dependiente_moderno]';
$GLOBALS['tcd_test_page_template'] = 'templates/custom-page.php';
tcd_expect( $theme_template === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Explicit page template is never replaced' );
$GLOBALS['tcd_test_page_template'] = '';

// Storefront handoff: the registered dep_q query var is restored into the input and auto-run.
$GLOBALS['tcd_test_query_vars']['dep_q'] = 'Taladro & batería';
$html = TaxoCommerce_Dependiente_Search::shortcode();
tcd_expect( false !== strpos( $html, 'value="Taladro &amp; batería"' ), 'URL query is safely restored into the public search input' );
tcd_expect( false !== strpos( $html, "var initialQuery=(input.value||'').trim();" ), 'Restored query is read on page load' );
tcd_expect( false !== strpos( $html, "if(initialQuery)request(initialQuery,0,null,'');" ), 'Restored query is automatically submitted once on page load' );
unset( $GLOBALS['tcd_test_query_vars']['dep_q'] );

// A direct visit without a query keeps the search idle.
$GLOBALS['tcd_test_query_vars'] = array();
$html = TaxoCommerce_Dependiente_Search::shortcode();
tcd_expect( false === strpos( $html, 'value="Taladro &amp; batería"' ), 'No stale query is retained on a direct visit' );
tcd_expect( false !== strpos( $html, "if(initialQuery)request(initialQuery,0,null,'');" ), 'Automatic search is conditional on a non-empty input' );

$html = TaxoCommerce_Dependiente_Search::shortcode();
tcd_expect( false === strpos( $html, 'tcd-assistant-note' ), 'Internal L9 explanatory note is not exposed to customers' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-layout--with-image' ), 'Portrait layout is rendered for featured image' );
tcd_expect( 1 === substr_count( $html, 'portrait.jpg' ), 'Featured image appears exactly once inside layout' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-form-fields' ), 'Prominent search form exists' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-status' ), 'Answers retained' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-results' ), 'Results retained' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-querylog' ), 'Classic left query log is restored' );

tcd_expect( false !== strpos( $html, 'tcd-assistant-intro' ), 'Portrait and search share the top row' );
tcd_expect( strpos( $html, 'class="tcd-assistant-intro"' ) < strpos( $html, 'class="tcd-assistant-side"' ), 'The search header precedes the left trace' );
tcd_expect( strpos( $html, 'class="tcd-assistant-portrait"' ) < strpos( $html, 'class="tcd-assistant-form"' ), 'Portrait precedes the search input' );
tcd_expect( strpos( $html, 'class="tcd-assistant-side"' ) < strpos( $html, 'class="tcd-assistant"' ), 'Search trace is left of answers in source order' );
tcd_expect( false !== strpos( $html, 'class="tcd-assistant-discovery" hidden' ), 'Full-width navigation hidden before a confirmed search' );
tcd_expect( strpos( $html, 'class="tcd-assistant-products"' ) < strpos( $html, 'class="tcd-assistant-discovery"' ), 'Category and extra navigation follow storefront results' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-category' ), 'Current related product category has a dedicated section' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-links' ), 'Native product-category hierarchy has a dedicated section' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-sections' ), 'Optional related editorial and supplier sections are supported' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-category-image' ), 'Related category uses its saved thumbnail.' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-link-card' ), 'Taxonomy links use illustrated cards.' );
tcd_expect( false === strpos( $html, '<h2>Categoría relacionada</h2>' ), 'Redundant related category heading is removed.' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-card-placeholder' ), 'Editorial cards have accessible fallback when there is no image.' );
tcd_expect( false !== strpos( $html, 'tcd-discovery-affiliates' ), 'Reusable VEVOR and Amazon assets have a full-width results container' );
tcd_expect( false !== strpos( $html, 'data.affiliate_blocks||{}' ), 'Affiliate HTML is bound to the current confirmed search response' );
tcd_expect( false !== strpos( $html, "if(affiliatePanel){affiliatePanel.hidden=true;affiliatePanel.innerHTML='';}" ), 'New searches clear stale affiliate blocks' );
tcd_expect( false !== strpos( $html, 'var navigation=data.navigation||{}' ), 'Frontend uses only returned navigation evidence' );
tcd_expect( false !== strpos( $html, "var form=layout?layout.querySelector('.tcd-assistant-form'):null;" ), 'Moved form remains connected to existing search endpoint' );

tcd_expect( false !== strpos( $html, 'Recorrido de la búsqueda' ), 'Classic query trace heading is restored' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-response' ), 'Answer panel retained' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-feedback' ), 'Explicit yes/no response rating is restored' );
tcd_expect( false !== strpos( $html, 'renderLog(data)' ), 'Query data is rendered in the left log' );
tcd_expect( false !== strpos( $html, 'renderFeedback()' ), 'Answer rating is rendered on response' );
tcd_expect( false !== strpos( $html, "event:'rating'" ), 'Answer rating uses existing feedback endpoint' );
tcd_expect( false !== strpos( $html, 'tcd-assistant-products' ), 'Optional products panel retained below response' );
tcd_expect( false !== strpos( $html, 'productsPanel.hidden=!rows.length' ), 'Products are hidden unless returned' );
tcd_expect( false !== strpos( $html, 'fetch(url.toString()' ), 'Existing search transport is unchanged' );
tcd_expect( false !== strpos( $html, 'tcd-product-link' ), 'Product feedback code retained' );
tcd_expect( false !== strpos( $html, 'tcd-store-grid' ), 'Storefront cards restore legacy commercial product layout' );
tcd_expect( false !== strpos( $html, 'data-dht-facets' ), 'Search recommendations contain a lateral facet scope.' );
tcd_expect( false !== strpos( $html, 'data-dht-facets data-dht-facet-data-id=' ), 'Facet root wraps the full assistant layout.' );
tcd_expect( strpos( $html, 'class="tcd-assistant-querylog"' ) < strpos( $html, 'data-dht-facet-sidebar' ), 'Filters render directly below the query trace in the left column.' );
tcd_expect( false !== strpos( $html, "var facetRoot=layout?layout.querySelector('[data-dht-facets]'):null;" ), 'Shared filters initialize from the outer assistant layout.' );
tcd_expect( false !== strpos( $html, 'data-dht-facet-product' ), 'Product cards support individual facet visibility.' );
tcd_expect( false !== strpos( $html, 'window.dhtInitProductFacets()' ), 'Dynamic REST products activate the optional shared facet renderer.' );
tcd_expect( false !== strpos( $html, "facetRoot.removeAttribute('data-dht-facets-ready')" ), 'A new query resets any previous filter state.' );
tcd_expect( false !== strpos( $html, 'tcd-store-image' ), 'Product cards support image or missing-image placeholder' );
tcd_expect( false !== strpos( $html, 'tcd-store-price' ), 'Product cards render WooCommerce price when available' );
tcd_expect( false !== strpos( $html, 'data-dht-compare-product' ), 'REST recommendation cards support the same compare button as Templates' );
tcd_expect( false !== strpos( $html, 'data-dht-compare-max="4"' ), 'Shared comparator limits assistant selections to four products' );
tcd_expect( false !== strpos( $html, 'window.dhtInitCategoryCompare()' ), 'REST result render activates the shared Templates comparator' );
tcd_expect( false !== strpos( $html, 'results.innerHTML=\'\';' ), 'Clearing a subsequent query removes the prior comparator and selections' );
tcd_expect( false !== strpos( $html, 'Array.isArray(data.compare_data)' ), 'Absent Templates data gracefully disables comparison' );
tcd_expect( false !== strpos( $html, 'class="tcd-discovery-category"' ), 'Category and descriptive links are full width after product results' );
tcd_expect( false !== strpos( $html, 'tcd-choice-card' ), 'Ambiguous queries retain selectable clarification cards' );
tcd_expect( false !== strpos( $html, 'responsePanel.hidden=matched' ), 'Confident product results take priority over generic response text' );
tcd_expect( false !== strpos( $html, 'if(matched){' ), 'Rating appears only after confirmed product results' );
tcd_expect( false !== strpos( $html, 'renderFeedback()' ), 'Historical feedback endpoint is retained' );
tcd_expect( strpos( $html, 'class="tcd-assistant-results"' ) < strpos( $html, 'class="tcd-assistant-feedback"' ), 'Rating controls are below product cards' );
$search_source = file_get_contents( dirname( __DIR__ ) . '/includes/class-tcd-search.php' );
tcd_expect( false !== strpos( $search_source, "add_filter( 'query_vars'" ), 'Storefront dep_q is registered as a public WordPress query var' );
tcd_expect( false !== strpos( $search_source, "get_query_var( 'dep_q', '' )" ), 'Initial storefront search uses the registered query var' );
tcd_expect( false === strpos( $search_source, "\$_GET['dep_q']" ), 'Storefront search does not read an unverified request superglobal' );
tcd_expect( false !== strpos( $search_source, "get_price_html()" ), 'Product data uses WooCommerce canonical pricing' );
tcd_expect( false !== strpos( $search_source, 'get_term_link( $term' ), 'Product categories use native WordPress links' );


$GLOBALS['tcd_test_thumbnail'] = false;
$without = TaxoCommerce_Dependiente_Search::shortcode();
tcd_expect( false === strpos( $without, 'tcd-assistant-portrait' ), 'Pages without a portrait have no empty media column' );
tcd_expect( false !== strpos( $without, 'class="tcd-assistant-layout"' ), 'Pages without a portrait still have a chat layout' );

$GLOBALS['tcd_test_content'] = 'Ordinary page';
tcd_expect( $theme_template === TaxoCommerce_Dependiente_Search::standalone_template( $theme_template ), 'Other pages retain their theme' );
tcd_expect( array( 'page' ) === TaxoCommerce_Dependiente_Search::assistant_page_classes( array( 'page' ) ), 'Other pages are not restyled' );
TaxoCommerce_Dependiente_Search::enqueue_frontend_styles();
tcd_expect( 1 === count( $GLOBALS['tcd_test_styles'] ), 'No styling is enqueued outside assistant page' );

$css = file_get_contents( dirname( __DIR__ ) . '/assets/assistant-public.css' );
tcd_expect( false !== strpos( $css, '.featured-image.page-header-image' ), 'Legacy theme hero override exists only for standalone page' );
tcd_expect( false !== strpos( $css, 'body.tcd-assistant-standalone' ), 'Full-screen styles are limited to dedicated assistant shell' );
tcd_expect( false !== strpos( $css, '.tcd-public-shell__header' ), 'Compact header is styled' );
tcd_expect( false !== strpos( $css, '.tcd-public-shell__main' ), 'Full-width main container is styled' );
tcd_expect( false !== strpos( $css, '.tcd-public-shell__footer' ), 'Footer is outside query columns' );
tcd_expect( false !== strpos( $css, 'grid-template-columns:' ), 'Classic query sidebar and conversation are side by side' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-querylog' ), 'Left query trace is visibly styled' );
tcd_expect( false !== strpos( $css, ".tcd-assistant-side {\n    position: static;" ), 'Query trace no longer sticks over the full-width discovery' );
tcd_expect( false !== strpos( $css, 'grid-row: 3;' ), 'Full-width discovery begins after results row' );
tcd_expect( false !== strpos( $css, 'border-top: 1px solid #dfe5eb;' ), 'Full-width discovery is visibly separated from results' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-portrait' ), 'Configured featured portrait is compact within top search row' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-response' ), 'Responses dominate main panel' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-feedback' ), 'Explicit rating appears within response' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-products' ), 'Products appear below response when returned' );
tcd_expect( false !== strpos( $css, '.tcd-store-grid' ), 'Storefront grid CSS is scoped to the assistant' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-intro' ), 'Top portrait/search row is styled' );
tcd_expect( false !== strpos( $css, '.tcd-assistant-discovery[hidden]' ), 'Related sections are genuinely hidden before results' );
tcd_expect( false !== strpos( $css, '.tcd-discovery-extra-card' ), 'Related content cards are styled for all widths' );

tcd_expect( false !== strpos( $css, '.tcd-choice-grid' ), 'Clarification choices are presented as cards' );

tcd_expect( false !== strpos( $css, '@media (max-width: 700px)' ), 'Small screens prioritize full-width query/answer and move log below' );

echo 'Dependiente frontend layout smoke OK.' . PHP_EOL;
