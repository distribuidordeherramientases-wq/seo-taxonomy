<?php
/** Execute isolated M12 worker and evaluator fixtures. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
foreach ( array( 'm12-worker-smoke.php', 'm12-evaluator-smoke.php', 'm12-diagnostics-smoke.php', 'i18n-catalog-smoke.php' ) as $script ) {
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $script ), $status );
    if ( 0 !== $status ) exit( $status );
}
