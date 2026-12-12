<?php
/** Internal Vocabulary module. Version: 0.3.33
 * Loaded exclusively by Vocabulary Pro. Canonical services and legacy public
 * interfaces retain their identifiers for existing installations.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-taxocommerce-autotest-code.php';
\TaxoCommerce_Vocabulary_Autotest_Code::boot();

define( 'TAXOCOMMERCE_VOCABULARY_VERSION', '0.3.33' );
define( 'TAXOCOMMERCE_VOCABULARY_PATH', plugin_dir_path( __FILE__ ) );
define( 'TAXOCOMMERCE_VOCABULARY_URL', plugin_dir_url( __FILE__ ) );

require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-schema.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-extractor.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-classifier.php';
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-classifier-batch.php';
TCV_Classifier_Batch::boot();
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-local-enrichment.php';
TCV_Local_Enrichment::boot();
require_once TAXOCOMMERCE_VOCABULARY_PATH . 'includes/class-tcv-product-inventory.php';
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
