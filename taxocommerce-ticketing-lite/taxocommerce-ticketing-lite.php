<?php
/**
 * Plugin Name: TaxoCommerce Ticketing Lite
 * Plugin URI: https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-ticketing-lite
 * Description: Receive and manage support tickets with a simple public form and private replies.
 * Version: 0.1.1
 * Release Date: 2026-12-01
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-ticketing-lite
 * Domain Path: /languages
 *
 * @package TaxoCommerceTicketingLite
 */
defined( 'ABSPATH' ) || exit;
define( 'TCTKL_VERSION', '0.1.1' );
define( 'TCTKL_PATH', plugin_dir_path( __FILE__ ) );
require_once TCTKL_PATH . 'includes/class-tctkl-store.php';
require_once TCTKL_PATH . 'includes/class-tctkl-ticketing.php';
require_once TCTKL_PATH . 'includes/class-tctkl-check.php';
require_once TCTKL_PATH . 'includes/admin-branding.php';

add_action( 'init', static function () {
    if ( is_textdomain_loaded( 'taxocommerce-ticketing-lite' ) ) {
        return;
    }
    $locale = sanitize_file_name( determine_locale() );
    $official = WP_LANG_DIR . '/plugins/taxocommerce-ticketing-lite-' . $locale;
    if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) {
        return;
    }
    $fallbacks = array( 'es' => 'es_ES', 'en' => 'en_US', 'fr' => 'fr_FR', 'de' => 'de_DE', 'nl' => 'nl_NL' );
    $catalog = TCTKL_PATH . 'languages/taxocommerce-ticketing-lite-' . ( $fallbacks[ substr( strtolower( $locale ), 0, 2 ) ] ?? $locale ) . '.mo';
    if ( is_readable( $catalog ) ) {
        load_textdomain( 'taxocommerce-ticketing-lite', $catalog, $locale );
    }
}, 0 );

register_activation_hook( __FILE__, array( 'TCTKL_Store', 'install' ) );
TCTKL_Ticketing::boot();
TCTKL_Check::boot();
