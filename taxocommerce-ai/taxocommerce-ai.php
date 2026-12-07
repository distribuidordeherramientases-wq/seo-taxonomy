<?php
/**
 * Plugin Name: TaxoCommerce AI
 * Plugin URI: https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-ai
 * Description: Optional AI connections, integration permissions, structured requests and usage monitoring for TaxoCommerce.
 * Version: 0.1.3
 * Release Date: 2026-12-06
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-ai
 * Domain Path: /languages
 *
 * @package TaxoCommerceAI
 */
defined( 'ABSPATH' ) || exit;

define( 'TCAI_VERSION', '0.1.3' );
require_once __DIR__ . '/includes/class-tcai-engine.php';
require_once __DIR__ . '/includes/class-tcai-admin.php';
require_once __DIR__ . '/includes/class-tcai-auditor-integration.php';
require_once __DIR__ . '/includes/admin-branding.php';
require_once __DIR__ . '/includes/class-taxocommerce-autotest-code.php';

TaxoCommerce_AI_Autotest_Code::boot();
TCAI_Admin::boot();
TCAI_Auditor_Integration::register();

// No automatic requests, cron, frontend endpoints or changes to other plugins.
add_action( 'init', static function () {
    /**
     * Trusted installed PHP integrations can register their operation contracts.
     * Registration does not grant authorization or execute requests.
     */
    do_action( 'taxocommerce_ai_register_operations' );
}, 20 );

/* Native local gettext catalog fallback (#2062). */
add_action( 'init', static function () {
    $domain = 'taxocommerce-ai';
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
