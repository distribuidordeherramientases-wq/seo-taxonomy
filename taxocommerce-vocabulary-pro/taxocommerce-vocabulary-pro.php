<?php
/**
 * Plugin Name: TaxoCommerce Vocabulary Pro
 * Description: Canonical vocabulary, technical attributes, classification, content audit and safe local enrichment in one independent plugin.
 * Version: 0.1.38
 * Release Date: 2026-12-18
 * Requires at least: 6.7
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-vocabulary-pro
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'TAXOCOMMERCE_VOCABULARY_PRO_VERSION', '0.1.38' );
define( 'TAXOCOMMERCE_VOCABULARY_PRO_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-tcv-pro.php';
TCV_Pro::register( __FILE__ );

