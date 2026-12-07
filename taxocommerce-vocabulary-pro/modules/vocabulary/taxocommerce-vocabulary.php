<?php
/** Internal Vocabulary module. Version: 0.3.31
 * Loaded exclusively by Vocabulary Pro. Canonical services and legacy public
 * interfaces retain their identifiers for existing installations.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-taxocommerce-autotest-code.php';
\TaxoCommerce_Vocabulary_Autotest_Code::boot();

define( 'TAXOCOMMERCE_VOCABULARY_VERSION', '0.3.31' );
define( 'TAXOCOMMERCE_VOCABULARY_PATH', plugin_dir_path( __FILE__ ) );
define( 'TAXOCOMMERCE_VOCABULARY_URL', plugin_dir_url( __FILE__ ) );

require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-schema.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-extractor.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-classifier.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-classifier-batch.php';
TCV_Classifier_Batch::boot();
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-local-enrichment.php';
TCV_Local_Enrichment::boot();
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-io.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-portable.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-admin.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-manual.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-auto-test.php';


add_action(
    'plugins_loaded',
    static function () {
        TCV_Schema::maybe_upgrade();
        TCV_IO::boot();
        TCV_Portable::boot();
        if ( is_admin() ) {
            TCV_Admin::boot();
        }
    }
);


/* Native local gettext catalog fallback (#2062). */
add_action( 'init', static function () {
    $domain = 'taxocommerce-vocabulary';
    if ( is_textdomain_loaded( $domain ) ) {
        return;
    }
    $locale = sanitize_file_name( determine_locale() );
    // Prefer official WordPress language packs when installed.
    $official_pack = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
    if ( is_readable( $official_pack . '.mo' ) || is_readable( $official_pack . '.l10n.php' ) ) {
        return;
    }
    $catalog = __DIR__ . '/languages/' . $domain . '-' . $locale . '.mo';
    if ( ! is_readable( $catalog ) ) {
        // Use a bundled base-language catalog for WordPress locale variants.
        $language = strtolower( substr( $locale, 0, 2 ) );
        $fallback_locales = array(
            'es' => 'es_ES',
            'en' => 'en_US',
            'fr' => 'fr_FR',
            'de' => 'de_DE',
            'nl' => 'nl_NL',
        );
        if ( isset( $fallback_locales[ $language ] ) ) {
            $catalog = __DIR__ . '/languages/' . $domain . '-' . $fallback_locales[ $language ] . '.mo';
        }
    }
    if ( is_readable( $catalog ) ) {
        load_textdomain( $domain, $catalog );
    }
}, 1 );
