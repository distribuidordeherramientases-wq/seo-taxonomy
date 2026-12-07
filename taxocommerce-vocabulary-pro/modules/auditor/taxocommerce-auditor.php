<?php
/** Internal Auditor module. Version: 0.3.34
 * Loaded exclusively by Vocabulary Pro. Preserve public audit hooks and
 * report identifiers; this is not a separately activatable plugin.
 */

namespace TaxoCommerce\Auditor;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/class-taxocommerce-autotest-code.php';
\TaxoCommerce_Auditor_Autotest_Code::boot();

require_once __DIR__ . '/includes/class-rules.php';
require_once __DIR__ . '/includes/class-editorial-specialist.php';
require_once __DIR__ . '/includes/class-category-review.php';
require_once __DIR__ . '/includes/class-priority.php';
require_once __DIR__ . '/includes/class-faq-source.php';
require_once __DIR__ . '/includes/class-export-store.php';
require_once __DIR__ . '/includes/class-decision-context.php';
require_once __DIR__ . '/includes/class-runner.php';
require_once __DIR__ . '/includes/class-workload.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-manual.php';
require_once __DIR__ . '/includes/class-auto-test.php';

/**
 * Standalone entry point. No SEO_SYSTEM_* globals or legacy source files.
 */
final class Plugin {
    const VERSION = '0.3.34';
    const MENU_SLUG = 'taxocommerce-auditor';

    public static function boot() {
        Runner::register();
        // Optional read-only service. Vocabulary owns its batch and writes.
        add_filter( 'taxocommerce_auditor_inspect_product_for_enrichment', array( __NAMESPACE__ . '\Rules', 'inspect_for_enrichment' ), 10, 2 );
        add_filter( 'taxocommerce_auditor_start_product_audit', array( __NAMESPACE__ . '\Runner', 'start_product_audit' ), 10, 3 );
        add_filter( 'taxocommerce_auditor_set_product_audit_speed', array( __NAMESPACE__ . '\Runner', 'set_product_audit_speed' ), 10, 2 );
        Admin::register();
        Auto_Test::register();

    }

}

add_action( 'plugins_loaded', array( __NAMESPACE__ . '\\Plugin', 'boot' ), 30 );
