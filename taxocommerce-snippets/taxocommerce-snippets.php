<?php
/**
 * Plugin Name: TaxoCommerce Snippets
 * Description: Create reusable HTML fragments with personal shortcode names, compose registered WordPress shortcodes, and manage them independently.
 * Version: 0.1.3
 * Release Date: 2026-12-08
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-snippets
 * Domain Path: /languages
 *
 * @package TaxoCommerceSnippets
 */

defined( 'ABSPATH' ) || exit;

define( 'TAXOCOMMERCE_SNIPPETS_VERSION', '0.1.3' );
define( 'TAXOCOMMERCE_SNIPPETS_RELEASE_DATE', '2026-12-08' );
define( 'TAXOCOMMERCE_SNIPPETS_PATH', plugin_dir_path( __FILE__ ) );

require_once TAXOCOMMERCE_SNIPPETS_PATH . 'includes/class-tcs-snippets.php';
require_once TAXOCOMMERCE_SNIPPETS_PATH . 'includes/class-tcs-admin.php';

add_action( 'init', array( 'TCS_Snippets', 'register' ) );
add_action( 'wp_loaded', array( 'TCS_Snippets', 'register_aliases' ) );
add_filter( 'redirect_post_location', array( 'TCS_Snippets', 'save_redirect' ) );
add_action( 'add_meta_boxes_tcs_snippet', array( 'TCS_Admin', 'meta_boxes' ) );
add_action( 'save_post_tcs_snippet', array( 'TCS_Snippets', 'save' ), 10, 2 );
add_action( 'admin_menu', array( 'TCS_Admin', 'menu' ), 60 );
add_action( 'admin_notices', array( 'TCS_Admin', 'native_tabs' ), 8 );
add_filter( 'parent_file', array( 'TCS_Admin', 'parent_file' ) );
add_filter( 'submenu_file', array( 'TCS_Admin', 'submenu_file' ) );
add_action( 'taxocommerce_core_register_modules', array( 'TCS_Admin', 'register_core' ) );
// Support late activation without a hard dependency on TaxoCommerce Core.
if ( function_exists( 'taxocommerce_core' ) && did_action( 'taxocommerce_core_loaded' ) ) {
    TCS_Admin::register_core( taxocommerce_core() );
}
add_action( 'admin_notices', array( 'TCS_Admin', 'alias_notices' ) );
add_filter( 'manage_tcs_snippet_posts_columns', array( 'TCS_Admin', 'columns' ) );
add_action( 'manage_tcs_snippet_posts_custom_column', array( 'TCS_Admin', 'column' ), 10, 2 );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'TCS_Admin', 'plugin_links' ) );
