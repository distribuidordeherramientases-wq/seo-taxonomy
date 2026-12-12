<?php
/**
 * Compatibility entry point for the mobile hub-secondary route.
 * The desktop file contains the shared layout; only CSS classes differ.
 */
defined('ABSPATH') || exit;
$taxocommerce_templates_structure_mobile = true;
require __DIR__ . '/template-hub-secondary-desktop.php';
unset($taxocommerce_templates_structure_mobile);
