<?php
/**
 * Common entry point for external WooCommerce products.
 * Keep the existing market renderers during migration; no provider-specific
 * route needs to be configured by the administrator.
 *
 * @package TaxoCommerceTemplates
 */
defined('ABSPATH') || exit;

$taxocommerce_templates_affiliate_legacy = TCT_Pilot_Router::resolve();
if ('' !== $taxocommerce_templates_affiliate_legacy
    && 'template-pilot-vevor.php' === basename($taxocommerce_templates_affiliate_legacy)) {
    require $taxocommerce_templates_affiliate_legacy;
    return;
}
require __DIR__ . '/template-product.php';
