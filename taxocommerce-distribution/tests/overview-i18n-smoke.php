<?php
/**
 * Verify the compiled Spanish administration navigation label.
 *
 * Run: php tests/overview-i18n-smoke.php
 *
 * @package TaxoCommerceDistribution
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
$mo_file = dirname( __DIR__ ) . '/languages/taxocommerce-distribution-es_ES.mo';
$mo      = file_get_contents( $mo_file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local CLI test.
if ( false === $mo || strlen( $mo ) < 28 ) {
    throw new RuntimeException( 'Missing or truncated Spanish gettext catalog.' );
}
$header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslated', substr( $mo, 0, 20 ) );
if ( 0x950412de !== $header['magic'] || 0 !== $header['revision'] ) {
    throw new RuntimeException( 'Invalid Spanish gettext catalog.' );
}
$found = false;
for ( $i = 0; $i < $header['count']; ++$i ) {
    $key = unpack( 'Vlen/Voff', substr( $mo, $header['original'] + 8 * $i, 8 ) );
    $val = unpack( 'Vlen/Voff', substr( $mo, $header['translated'] + 8 * $i, 8 ) );
    if ( $key['len'] + $key['off'] > strlen( $mo ) || $val['len'] + $val['off'] > strlen( $mo ) ) {
        throw new RuntimeException( 'Malformed gettext MO offsets.' );
    }
    if ( 'Overview' === substr( $mo, $key['off'], $key['len'] ) ) {
        $found = true;
        if ( 'Resumen' !== substr( $mo, $val['off'], $val['len'] ) ) {
            throw new RuntimeException( 'Overview must display as Resumen in Spanish.' );
        }
    }
}
if ( ! $found ) {
    throw new RuntimeException( 'Missing Overview label in Spanish gettext catalog.' );
}
echo "Distribution es_ES Overview translation: PASS.\n";


// Check complete gettext catalogues, including multiline strings and metadata.
$catalog_root = dirname( __DIR__ ) . '/languages/taxocommerce-distribution';
$read_catalog = static function ( $path ) {
    $content = file_get_contents( $path );
    if ( ! is_string( $content ) ) {
        throw new RuntimeException( 'Missing catalogue: ' . $path );
    }
    $quoted = '"(?:[^"\x5c]|\x5c.)*"';
    $field = '(' . $quoted . '(?:\n' . $quoted . ')*)';
    preg_match_all( '/^msgid ' . $field . '\nmsgstr ' . $field . '$/m', $content, $entries, PREG_SET_ORDER );
    $decode = static function ( $field ) {
        $decoded = '';
        foreach ( explode( "\n", $field ) as $part ) {
            $value = json_decode( $part, true );
            if ( ! is_string( $value ) ) {
                throw new RuntimeException( 'Invalid quoted gettext field' );
            }
            $decoded .= $value;
        }
        return $decoded;
    };
    $map = array();
    foreach ( $entries as $entry ) {
        $id = $decode( $entry[1] );
        if ( array_key_exists( $id, $map ) ) {
            throw new RuntimeException( 'Duplicate gettext key: ' . $id );
        }
        $map[$id] = $decode( $entry[2] );
    }
    if ( 451 !== count( $map ) || 451 !== preg_match_all( '/^msgid /m', $content ) ) {
        throw new RuntimeException( 'Unexpected gettext count: ' . $path );
    }
    return $map;
};
$pot = $read_catalog( $catalog_root . '.pot' );
foreach ( array( 'es_ES', 'en_US', 'fr_FR', 'de_DE', 'nl_NL' ) as $locale ) {
    $po = $read_catalog( $catalog_root . '-' . $locale . '.po' );
    if ( array_diff_key( $pot, $po ) || array_diff_key( $po, $pot ) ) {
        throw new RuntimeException( 'POT/PO key mismatch: ' . $locale );
    }
    $raw = file_get_contents( $catalog_root . '-' . $locale . '.mo' );
    if ( ! is_string( $raw ) || strlen( $raw ) < 28 ) {
        throw new RuntimeException( 'Missing MO: ' . $locale );
    }
    $hdr = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', $raw );
    if ( 0x950412de !== $hdr['magic'] || 0 !== $hdr['revision'] || 451 !== $hdr['count'] ||
         $hdr['original'] + 8 * $hdr['count'] > strlen( $raw ) ||
         $hdr['translation'] + 8 * $hdr['count'] > strlen( $raw ) ) {
        throw new RuntimeException( 'Invalid MO header: ' . $locale );
    }
    $compiled = array();
    for ( $i = 0; $i < $hdr['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $raw, $hdr['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $raw, $hdr['translation'] + 8 * $i );
        if ( $id['offset'] + $id['length'] >= strlen( $raw ) ||
             $value['offset'] + $value['length'] >= strlen( $raw ) ||
             "\0" !== $raw[$id['offset'] + $id['length']] ||
             "\0" !== $raw[$value['offset'] + $value['length']] ) {
            throw new RuntimeException( 'Invalid MO offsets: ' . $locale );
        }
        $key = substr( $raw, $id['offset'], $id['length'] );
        if ( array_key_exists( $key, $compiled ) ) {
            throw new RuntimeException( 'Duplicate MO key: ' . $locale );
        }
        $compiled[$key] = substr( $raw, $value['offset'], $value['length'] );
    }
    if ( count( $compiled ) !== count( $po ) ) {
        throw new RuntimeException( 'PO/MO count mismatch: ' . $locale );
    }
    foreach ( $po as $id => $value ) {
        if ( '' === $value || ( $compiled[$id] ?? null ) !== $value ) {
            throw new RuntimeException( 'PO/MO mismatch: ' . $locale . ': ' . $id );
        }
    }
    foreach ( array( 'Code Check', 'Errors to fix', 'Recommended action:', 'Guardar elección',
        'Otro plugin gestiona actualmente el sitemap.',
        'Organic search only. A generated file does not mean the merchant or market has been approved by OpenAI.' ) as $label ) {
        if ( empty( $po[$label] ) ) {
            throw new RuntimeException( 'Missing administrative translation: ' . $locale . ': ' . $label );
        }
    }
}
echo "Distribution five gettext catalogues: POT/PO/MO parity passed.\n";
