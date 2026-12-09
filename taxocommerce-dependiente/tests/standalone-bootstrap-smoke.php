<?php
/** Execute isolated M12 worker and evaluator fixtures. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
foreach ( array( 'l9-query-regression.php', 'l10-evaluator-provenance.php', 'm12-worker-smoke.php', 'm12-evaluator-smoke.php', 'm12-diagnostics-smoke.php', 'i18n-catalog-smoke.php', 'prefix-compat-smoke.php', 'first-install-catalog-smoke.php', 'clean-install-smoke.php', 'load-boost-smoke.php', 'manual-smoke.php', 'auto-test-smoke.php', 'm11-scheduler-smoke.php', 'independent-worker-code-smoke.php' ) as $script ) {
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $script ), $status );
    if ( 0 !== $status ) exit( $status );
}
