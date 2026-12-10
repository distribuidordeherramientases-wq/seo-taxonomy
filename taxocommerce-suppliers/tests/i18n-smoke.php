<?php
/**
 * Offline regression check for TaxoCommerce Suppliers native WordPress gettext.
 *
 * Does not start WordPress, access a database, or mutate site data.
 */
$base = dirname( __DIR__ );
$locales = array( 'en_US', 'fr_FR', 'es_ES', 'de_DE', 'nl_NL' );
$manual = file_get_contents( $base . '/includes/class-tcsup-manual.php' );
$admin  = file_get_contents( $base . '/includes/class-tcsup-admin.php' );

function tcsup_i18n_fail( $message ) {
    fwrite( STDERR, "FAIL i18n: {$message}\n" );
    exit( 1 );
}

function tcsup_i18n_parse_po( $file ) {
    $entries = array();
    $blocks  = preg_split( '/\R\s*\R/u', file_get_contents( $file ) );
    foreach ( $blocks as $block ) {
        $key   = null;
        $value = null;
        $mode  = '';
        foreach ( preg_split( '/\R/u', $block ) as $line ) {
            if ( 0 === strpos( $line, 'msgid ' ) ) {
                $key  = json_decode( substr( $line, 6 ), true );
                $mode = 'id';
            } elseif ( 0 === strpos( $line, 'msgstr ' ) ) {
                $value = json_decode( substr( $line, 7 ), true );
                $mode  = 'str';
            } elseif ( 0 === strpos( $line, '"' ) ) {
                $fragment = json_decode( $line, true );
                if ( null !== $fragment && 'id' === $mode ) {
                    $key .= $fragment;
                } elseif ( null !== $fragment && 'str' === $mode ) {
                    $value .= $fragment;
                }
            }
        }
        if ( null !== $key ) {
            if ( array_key_exists( $key, $entries ) ) {
                tcsup_i18n_fail( 'duplicate PO entry ' . $key );
            }
            $entries[ $key ] = $value;
        }
    }
    return $entries;
}

foreach ( array(
    '<p>Suppliers recibe catálogos CSV',
    '<th>Pestaña</th>',
    '<td>Consultar estas dos guías.</td>',
    '<option value="">All suppliers</option>',
    '<option value="">Bulk action</option>',
) as $literal ) {
    if ( false !== strpos( $manual . $admin, $literal ) ) {
        tcsup_i18n_fail( 'hardcoded UI: ' . $literal );
    }
}

$pot = tcsup_i18n_parse_po( $base . '/languages/taxocommerce-suppliers.pot' );
$pot_keys = array_keys( $pot );
sort( $pot_keys );
$key_sets = null;
foreach ( $locales as $locale ) {
    $prefix = $base . '/languages/taxocommerce-suppliers-' . $locale;
    $po = tcsup_i18n_parse_po( $prefix . '.po' );
    if ( count( $po ) < 775 ) {
        tcsup_i18n_fail( $locale . ' catalog has too few entries: ' . count( $po ) );
    }
    foreach ( $po as $key => $value ) {
        if ( '' !== $key && ( ! is_string( $value ) || '' === $value ) ) {
            tcsup_i18n_fail( $locale . ' blank translation for ' . $key );
        }
    }
    $keys = array_keys( $po );
    sort( $keys );
    if ( $keys !== $pot_keys ) {
        tcsup_i18n_fail( 'PO/POT key mismatch for ' . $locale );
    }
    foreach ( array( 'Price history', 'Read-only price snapshots. The first entry reflects the first captured price, not a reconstructed earlier price.', 'Code Check', 'Functionality Check', 'Official plugin page', 'Errors to fix', 'Recommended action:', 'Select supplier', 'Sincronización', 'Comprobar enlaces', 'Vincular producto manual', 'Supplier availability protection', 'Stopped', 'Completed', 'Update supplier availability', 'Confirmed available', 'Confirmed unavailable', 'Ambiguous identity or availability', 'Repeat 24 hours after each completed cycle', 'Stale availability', 'Availability diagnostics', 'Recent scan events (last 100)', 'Consecutive failures', 'Supplier synchronization and schedules', 'Current or last synchronization', 'Targeted checks and stock-only updates', 'Use supplier preferences', 'Scan URL', 'Preferred scanning method', 'Download synchronization report (JSON)', 'Download filtered availability diagnostics (JSON)' ) as $required_ui ) {
        if ( empty( $po[ $required_ui ] ) ) {
            tcsup_i18n_fail( $locale . ' missing visible UI translation: ' . $required_ui );
        }
    }
    foreach ( array( 'How synchronization works', 'Speed levels and safety pauses', 'Requests per block (maximum)', 'Minimum spacing (seconds)', 'Block rest (seconds)', 'Choose level 3 initially. The selected level is a ceiling, not a guaranteed rate. New scans start at level 2 or lower; after 15 consecutive verified HTTP 200 responses within 3 seconds from the same host, speed may increase one level at the end of a block. Slow or blocked responses reduce speed. Unverified results reset the success streak.', 'HTTP 202 and 429 defer the affected host for at least 5 minutes; HTTP 401 and 403 for at least 6 hours. Repeated restrictions or a longer Retry-After can extend the wait. HTTP 404 does not change stock. No access restriction is bypassed.', 'Only one synchronization runs at a time. Other schedules wait. These are minimum waits for direct HTTP checks, not completion-time estimates; scheduler delays, memory pressure and provider restrictions can extend them. Google and Bing discovery has separate search limits and direct verification still follows this pacing.', 'Adaptive pacing and persistent worker', 'The worker uses TCSUP_Stock_Job::limits() for request ceilings, spacing, HTTP time budget, block rests and repeated-error cooldowns. Each invocation makes at most one network request. The persisted level, effective, pace_host, healthy_streak, batch_items, batch_seconds, due and hosts fields preserve adaptive state and deferrals. The installation lock, token and step protect checkpoints; Action Scheduler or WP-Cron dispatches the next step without sleeping in PHP. The same limits table is rendered in the configuration help; the global JSON exposes the requested/effective level and recent pacing diagnostics.' ) as $pacing_key ) {
        if ( empty( $po[ $pacing_key ] ) ) {
            tcsup_i18n_fail( $locale . ' missing pacing help translation: ' . $pacing_key );
        }
    }
    if ( null === $key_sets ) {
        $key_sets = $keys;
    } elseif ( $keys !== $key_sets ) {
        tcsup_i18n_fail( 'catalog key mismatch in ' . $locale );
    }
    $mo = file_get_contents( $prefix . '.mo' );
    if ( strlen( $mo ) < 28 ) {
        tcsup_i18n_fail( 'invalid MO length ' . $locale );
    }
    $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation/Vhash_count/Vhash_table', substr( $mo, 0, 28 ) );
    if (
        0x950412de !== $header['magic']
        || 0 !== $header['revision']
        || $header['count'] !== count( $po )
        || $header['original'] < 28
        || $header['translation'] < $header['original'] + 8 * $header['count']
        || $header['hash_table'] < $header['translation'] + 8 * $header['count']
        || $header['hash_table'] > strlen( $mo )
    ) {
        tcsup_i18n_fail( 'malformed MO index table for ' . $locale );
    }
    // Check every compiled translation, not only the MO header and entry count.
    $compiled = array();
    for ( $i = 0; $i < $header['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $mo, $header['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $mo, $header['translation'] + 8 * $i );
        if ( $id['offset'] + $id['length'] >= strlen( $mo ) ||
             $value['offset'] + $value['length'] >= strlen( $mo ) ||
             "\0" !== $mo[ $id['offset'] + $id['length'] ] ||
             "\0" !== $mo[ $value['offset'] + $value['length'] ] ) {
            tcsup_i18n_fail( 'invalid MO string boundaries ' . $locale );
        }
        $key = substr( $mo, $id['offset'], $id['length'] );
        if ( array_key_exists( $key, $compiled ) ) {
            tcsup_i18n_fail( 'duplicate MO key ' . $locale . ': ' . $key );
        }
        $compiled[$key] = substr( $mo, $value['offset'], $value['length'] );
    }
    if ( count( $compiled ) !== count( $po ) ) {
        tcsup_i18n_fail( 'MO/PO count mismatch ' . $locale );
    }
    foreach ( $po as $key => $value ) {
        if ( ! array_key_exists( $key, $compiled ) || $value !== $compiled[$key] ) {
            tcsup_i18n_fail( 'MO/PO translation mismatch ' . $locale . ': ' . $key );
        }
    }
    if ( 'en_US' === $locale && '1.1 What it solves' !== ( $po['1.1 Qué resuelve'] ?? '' ) ) {
        tcsup_i18n_fail( 'English translation for manual heading is wrong' );
    }
}

// WordPress Plugin Check: only prose belongs in gettext catalogs.
if ( preg_match( '/__\\s*\\(\\s*\x27<code>[^<]+<\\/code>(?:[, ]+<code>[^<]+<\\/code>)*\x27\\s*,/', $manual ) ) {
    tcsup_i18n_fail( 'technical code-only identifiers must not be translated' );
}
if ( 1 !== substr_count( file_get_contents( $base . '/includes/class-tcsup-autotest.php' ), "echo '<h3>' . esc_html__( 'Resumen'" ) ) {
    tcsup_i18n_fail( 'Autocheck must render the summary once' );
}
echo "Suppliers i18n smoke passed: five complete catalogs, native gettext and manual UI\n";
