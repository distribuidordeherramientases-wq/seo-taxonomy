<?php
/** Mobile compatibility entry point for the shared campaign strip. */
defined('ABSPATH') || exit;
$taxocommerce_templates_campaign_mobile = true;
require __DIR__ . '/template-campaign-desktop.php';
unset($taxocommerce_templates_campaign_mobile);
