<?php
/**
 * Verify native WordPress GNU MO catalogs for TaxoCommerce Auditor.
 *
 * Offline regression: no WordPress bootstrap or network requests.
 * This file is deliberately excluded from the installable ZIP.
 */
/** Parse singular PO/POT entries, including multiline quoted strings. */
function tc_auditor_catalog_entries( $contents ) {
    $entries = array();
    $id = null;
    $value = '';
    $part = '';
    $flush = static function () use ( &$entries, &$id, &$value, &$part ) {
        if ( null !== $id ) {
            if ( array_key_exists( $id, $entries ) ) {
                throw new RuntimeException( 'Duplicate catalog key: ' . $id );
            }
            $entries[ $id ] = $value;
        }
        $id = null;
        $value = '';
        $part = '';
    };
    foreach ( preg_split( '/\\r?\\n/', $contents ) as $line ) {
        if ( 0 === strpos( $line, 'msgid ' ) ) {
            $flush();
            $id = json_decode( substr( $line, 6 ), true );
            $part = 'id';
        } elseif ( 0 === strpos( $line, 'msgstr ' ) ) {
            $value = json_decode( substr( $line, 7 ), true );
            $part = 'value';
        } elseif ( isset( $line[0] ) && '"' === $line[0] ) {
            if ( 'id' === $part ) {
                $id .= json_decode( $line, true );
            } elseif ( 'value' === $part ) {
                $value .= json_decode( $line, true );
            }
        } elseif ( '' === trim( $line ) ) {
            $flush();
        }
    }
    $flush();
    return $entries;
}

$tc_auditor_root = dirname( __DIR__ );
$tc_auditor_domain = 'taxocommerce-auditor';
$tc_auditor_source = $tc_auditor_root . '/languages/' . $tc_auditor_domain . '.pot';
if ( ! is_readable( $tc_auditor_source ) ) {
    fwrite( STDERR, "Missing Auditor POT\n" );
    exit( 1 );
}
$tc_auditor_pot = file_get_contents( $tc_auditor_source );
$tc_auditor_entries = preg_match_all( '/^msgid /m', $tc_auditor_pot );
$tc_auditor_keys = tc_auditor_catalog_entries( $tc_auditor_pot );
if ( count( $tc_auditor_keys ) !== $tc_auditor_entries ) { throw new RuntimeException( 'Invalid POT keys' ); }
foreach ( array( 'The check failed but returned no source location.', 'Recommended action:', 'Recomendaciones IA', 'Revisión humana necesaria', 'Identidad', 'Advertencia', 'Sin comprobar', 'Official plugin page', 'Contrato de extensión de informes' ) as $required ) {
    if ( ! array_key_exists( $required, $tc_auditor_keys ) ) { throw new RuntimeException( 'Missing administrative string: ' . $required ); }
}
if ( $tc_auditor_entries < 672 ) {
    fwrite( STDERR, "Auditor POT is unexpectedly incomplete\n" );
    exit( 1 );
}

foreach ( array( 'es_ES', 'en_US', 'fr_FR', 'de_DE', 'nl_NL' ) as $locale ) {
    $stem = $tc_auditor_root . '/languages/' . $tc_auditor_domain . '-' . $locale;
    if ( ! is_readable( $stem . '.po' ) || ! is_readable( $stem . '.mo' ) ) {
        fwrite( STDERR, "Missing Auditor locale: {$locale}\n" );
        exit( 1 );
    }
    $po = file_get_contents( $stem . '.po' );
    if ( preg_match_all( '/^msgid /m', $po ) !== $tc_auditor_entries ) {
        fwrite( STDERR, "Stale Auditor PO: {$locale}\n" );
        exit( 1 );
    }
    $po_entries = tc_auditor_catalog_entries( $po );
    if ( array_diff_key( $po_entries, $tc_auditor_keys ) || array_diff_key( $tc_auditor_keys, $po_entries ) ) {
        throw new RuntimeException( 'POT/PO keys differ: ' . $locale );
    }
    $mo_entries = array();
    $bytes = file_get_contents( $stem . '.mo' );
    if ( strlen( $bytes ) < 28 ) {
        fwrite( STDERR, "Truncated Auditor MO: {$locale}\n" );
        exit( 1 );
    }
    $magic = unpack( 'V', substr( $bytes, 0, 4 ) )[1];
    if ( 0x950412de !== $magic ) {
        fwrite( STDERR, "Invalid Auditor MO magic: {$locale}\n" );
        exit( 1 );
    }
    $count = unpack( 'V', substr( $bytes, 8, 4 ) )[1];
    $orig_table = unpack( 'V', substr( $bytes, 12, 4 ) )[1];
    $trans_table = unpack( 'V', substr( $bytes, 16, 4 ) )[1];
    if ( $count !== $tc_auditor_entries ||
        $orig_table + ( $count * 8 ) > strlen( $bytes ) ||
        $trans_table + ( $count * 8 ) > strlen( $bytes ) ) {
        fwrite( STDERR, "Invalid Auditor MO index: {$locale}\n" );
        exit( 1 );
    }
    $has_header = false;
    for ( $i = 0; $i < $count; $i++ ) {
        $origin = unpack( 'Vlength/Voffset', substr( $bytes, $orig_table + 8 * $i, 8 ) );
        $target = unpack( 'Vlength/Voffset', substr( $bytes, $trans_table + 8 * $i, 8 ) );
        if ( $origin['offset'] + $origin['length'] >= strlen( $bytes ) ||
            $target['offset'] + $target['length'] >= strlen( $bytes ) ) {
            fwrite( STDERR, "Invalid Auditor MO string pointer: {$locale}\n" );
            exit( 1 );
        }
        $key = substr( $bytes, $origin['offset'], $origin['length'] );
        $value = substr( $bytes, $target['offset'], $target['length'] );
        if ( array_key_exists( $key, $mo_entries ) ) { throw new RuntimeException( 'Duplicate MO key: ' . $locale ); }
        $mo_entries[ $key ] = $value;
        if ( 0 === $origin['length'] ) {
            $has_header = true;
        } elseif ( 0 === $target['length'] ) {
            fwrite( STDERR, "Untranslated Auditor MO entry: {$locale}\n" );
            exit( 1 );
        }
    }
    ksort( $po_entries );
    ksort( $mo_entries );
    if ( $po_entries !== $mo_entries ) { throw new RuntimeException( 'PO/MO translations differ: ' . $locale ); }
    if ( ! $has_header ) {
        fwrite( STDERR, "Auditor MO header missing: {$locale}\n" );
        exit( 1 );
    }
}
echo "Auditor five-locale native gettext catalogs: OK\n";
