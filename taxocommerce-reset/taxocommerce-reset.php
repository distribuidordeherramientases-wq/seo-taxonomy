<?php
/**
 * Plugin Name: TaxoCommerce Reset
 * Plugin URI: https://asociacionfocazul.com/taxocommerce-reset/
 * Description: Vacía selectivamente datos y archivos de una instalación de pruebas de WordPress y WooCommerce, conservando su infraestructura.
 * Version: 0.2.0
 * Release Date: 2026-12-14
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-reset
 * Domain Path: /languages
 *
 * @package TaxoCommerceReset
 */
defined( 'ABSPATH' ) || exit;
define( 'TAXOCOMMERCE_RESET_VERSION', '0.2.0' );
define( 'TAXOCOMMERCE_RESET_DATE', '2026-12-14' );
define( 'TAXOCOMMERCE_RESET_PATH', plugin_dir_path( __FILE__ ) );
define( 'TAXOCOMMERCE_RESET_FILE', __FILE__ );
require_once TAXOCOMMERCE_RESET_PATH . 'includes/admin-branding.php';
require_once TAXOCOMMERCE_RESET_PATH . 'includes/class-tcr-inventory.php';
require_once TAXOCOMMERCE_RESET_PATH . 'includes/class-tcr-fast.php';
require_once TAXOCOMMERCE_RESET_PATH . 'includes/class-tcr-job.php';
require_once TAXOCOMMERCE_RESET_PATH . 'includes/class-tcr-admin.php';
TCR_Job::boot();
TCR_Admin::boot();
register_activation_hook( __FILE__, array( 'TCR_Job', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TCR_Job', 'deactivate' ) );
