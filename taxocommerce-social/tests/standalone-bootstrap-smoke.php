<?php
/**
 * Entry point used by the selective CI workflow for this independent plugin.
 * Reuse the existing functional and manual smoke, including its locale regression.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
require __DIR__ . '/auto-test-manual-smoke.php';
