<?php
/** Compatibility entry point for the desktop campaign route. */
defined('ABSPATH') || exit;
$taxocommerce_templates_campaign_mobile = false;
$taxocommerce_templates_campaign_view = dirname(__DIR__) . '/includes/campaign-view.php';
if (is_readable($taxocommerce_templates_campaign_view)) {
    require $taxocommerce_templates_campaign_view;
}
unset($taxocommerce_templates_campaign_mobile, $taxocommerce_templates_campaign_view);
