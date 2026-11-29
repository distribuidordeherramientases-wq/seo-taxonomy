<?php
/**
 * Plugin Name: TaxoCommerce Database Lite
 * Plugin URI: https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-database-lite
 * Description: Clean WordPress database residue and export content and taxonomy tables.
 * Version: 0.1.0
 * Release Date: 2026-11-29
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-database-lite
 * Domain Path: /languages
 *
 * @package TaxoCommerceDatabaseLite
 */
defined( 'ABSPATH' ) || exit;

define( 'TCDBL_VERSION', '0.1.0' );
require_once __DIR__ . '/includes/class-tcdbl-data.php';
require_once __DIR__ . '/includes/class-tcdbl-admin.php';
require_once __DIR__ . '/includes/class-tcdbl-export.php';
require_once __DIR__ . '/includes/admin-branding.php';

add_action( 'init', static function () {
    if ( is_textdomain_loaded( 'taxocommerce-database-lite' ) ) {
        return;
    }
    $locale = sanitize_file_name( determine_locale() );
    $official = WP_LANG_DIR . '/plugins/taxocommerce-database-lite-' . $locale;
    if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) {
        return;
    }
    $locales = array( 'en' => 'en_US', 'es' => 'es_ES', 'fr' => 'fr_FR', 'de' => 'de_DE', 'nl' => 'nl_NL' );
    $catalog = __DIR__ . '/languages/taxocommerce-database-lite-' . ( $locales[ substr( strtolower( $locale ), 0, 2 ) ] ?? $locale ) . '.mo';
    if ( is_readable( $catalog ) ) {
        load_textdomain( 'taxocommerce-database-lite', $catalog, $locale );
    }
}, 0 );

TCDBL_Admin::boot();
