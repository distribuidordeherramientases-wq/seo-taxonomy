<?php
/**
 * Plugin Name: TaxoCommerce Tasks Lite
 * Plugin URI: https://asociacionfocazul.com/taxocommerce-tasks-lite/
 * Description: Free, independent task manager with task creation, statuses, priorities and dates. No usage quotas.
 * Version: 0.1.4
 * Release Date: 2026-11-30
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-tasks-lite
 * Domain Path: /languages
 */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.4';
const SLUG = 'taxocommerce-tasks-lite';
const DOMAIN = 'taxocommerce-tasks-lite';

require_once __DIR__ . '/includes/class-storage.php';
require_once __DIR__ . '/includes/class-header.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-autocheck.php';
require_once __DIR__ . '/includes/class-user-guide.php';

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\\Storage', 'activate' ) );

add_action( 'init', static function () {
    $domain = DOMAIN;
    // WordPress language packs take precedence over the bundled catalogs.
    $locale = sanitize_file_name( determine_locale() );
    $official = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
    if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) {
        return;
    }

    $base = strtolower( substr( $locale, 0, 2 ) );
    $available = array( 'es' => 'es_ES', 'en' => 'en_US', 'fr' => 'fr_FR', 'de' => 'de_DE', 'nl' => 'nl_NL' );
    $fallback = isset( $available[ $base ] ) ? $available[ $base ] : $locale;
    $catalog = __DIR__ . '/languages/' . $domain . '-' . $locale . '.mo';
    if ( ! is_readable( $catalog ) ) {
        $catalog = __DIR__ . '/languages/' . $domain . '-' . $fallback . '.mo';
    }
    if ( is_readable( $catalog ) ) {
        load_textdomain( $domain, $catalog );
    }
}, 1 );

add_action( 'plugins_loaded', static function () {
    Admin::register();
    AutoCheck::register();
}, 30 );
