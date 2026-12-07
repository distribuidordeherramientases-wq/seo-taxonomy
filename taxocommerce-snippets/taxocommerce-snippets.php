<?php
/**
 * Plugin Name: TaxoCommerce Snippets
 * Description: Reusable, safely filtered HTML snippets with native WordPress shortcodes, independent administration and audit tools.
 * Version: 0.1.0
 * Release Date: 2026-12-07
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

define( 'TAXOCOMMERCE_SNIPPETS_VERSION', '0.1.0' );
define( 'TAXOCOMMERCE_SNIPPETS_RELEASE_DATE', '2026-12-07' );
define( 'TAXOCOMMERCE_SNIPPETS_PATH', plugin_dir_path( __FILE__ ) );

require_once TAXOCOMMERCE_SNIPPETS_PATH . 'includes/class-tcs-snippets.php';
require_once TAXOCOMMERCE_SNIPPETS_PATH . 'includes/class-tcs-admin.php';

add_action( 'init', array( 'TCS_Snippets', 'register' ) );
add_action( 'add_meta_boxes_tcs_snippet', array( 'TCS_Admin', 'meta_boxes' ) );
add_action( 'save_post_tcs_snippet', array( 'TCS_Snippets', 'save' ), 10, 2 );
add_action( 'admin_menu', array( 'TCS_Admin', 'menu' ) );
add_filter( 'manage_tcs_snippet_posts_columns', array( 'TCS_Admin', 'columns' ) );
add_action( 'manage_tcs_snippet_posts_custom_column', array( 'TCS_Admin', 'column' ), 10, 2 );
add_filter( 'post_row_actions', array( 'TCS_Admin', 'row_actions' ), 10, 2 );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( 'TCS_Admin', 'plugin_links' ) );
