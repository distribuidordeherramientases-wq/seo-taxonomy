<?php
/** Run Scrappers' offline functional and static checks in the normal delivery gate. */
if ( 'cli' !== PHP_SAPI ) exit( 1 );
foreach ( array( 'manual-autotest-smoke.php', 'lifecycle-smoke.php', 'independent-workers-smoke.php' ) as $script ) {
    passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $script ), $status );
    if ( 0 !== $status ) exit( $status );
}
