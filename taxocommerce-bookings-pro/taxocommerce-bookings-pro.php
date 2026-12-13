<?php
/**
 * Plugin Name: TaxoCommerce Bookings Pro
 * Plugin URI: https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-bookings-pro
 * Description: Independent WooCommerce appointment scheduling and service availability. Private pilot; no real checkout or payments.
 * Version: 0.1.1
 * Release Date: 2026-12-13
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-bookings-pro
 * Domain Path: /languages
 *
 * @package TaxoCommerceBookingsPro
 */
defined( 'ABSPATH' ) || exit;
define( 'TAXOCOMMERCE_BOOKINGS_PRO_VERSION', '0.1.1' );
define( 'TAXOCOMMERCE_BOOKINGS_PRO_PATH', plugin_dir_path( __FILE__ ) );
require_once TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'includes/i18n.php';
require_once TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'includes/class-tcbp-schedule.php';
require_once TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'includes/class-tcbp-store.php';
require_once TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'includes/class-tcbp-app.php';
require_once TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'includes/admin-branding.php';
register_activation_hook( __FILE__, array( 'TCBP_Store', 'activate' ) );
add_action( 'init', 'tcbp_load_textdomain', 1 );
add_action( 'plugins_loaded', array( 'TCBP_App', 'boot' ), 20 );
add_action( 'before_woocommerce_init', static function () {
    if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
    }
} );
add_filter( 'taxocommerce_core_family_extensions', static function ( $extensions ) {
    $extensions = is_array( $extensions ) ? $extensions : array();
    $extensions['bookings_pro'] = array(
        'id' => 'bookings_pro',
        'name' => 'TaxoCommerce Bookings Pro',
        'plugin_file' => 'taxocommerce-bookings-pro/taxocommerce-bookings-pro.php',
        'org_slug' => 'taxocommerce-bookings-pro',
        'wordpress_org' => false,
        'admin_url' => admin_url( 'admin.php?page=taxocommerce-bookings-pro' ),
        'description' => 'Private pilot for service reservations and availability.',
    );
    return $extensions;
} );
add_action( 'taxocommerce_core_register_modules', static function ( $core ) {
    if ( is_object( $core ) && method_exists( $core, 'register_module' ) ) {
        $core->register_module( 'bookings_pro', array(
            'name' => 'TaxoCommerce Bookings Pro',
            'version' => TAXOCOMMERCE_BOOKINGS_PRO_VERSION,
            'status' => 'active',
            'description' => 'Service appointment scheduling.',
            'admin_url' => admin_url( 'admin.php?page=taxocommerce-bookings-pro' ),
        ) );
    }
} );
