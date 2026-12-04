<?php
/**
 * Run the family discovery regression on scoped CI builds as well.
 */
require __DIR__ . '/family-extension-discovery-smoke.php';

// Keep the bulk fixtures isolated from the family discovery WordPress stubs.
passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/bulk-editor-smoke.php' ), $bulk_status );
exit( $bulk_status );
