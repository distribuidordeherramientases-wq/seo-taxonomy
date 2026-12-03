<?php
/**
 * Offline gettext catalog regression for Billing.
 * No WordPress bootstrap, database, network or invoice operations.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}
function tcf_i18n_assert( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}
function tcf_i18n_po( $path ) {
    $entries = array();
    $id = null;
    $value = '';
    $part = '';
    $flush = static function () use ( &$entries, &$id, &$value, &$part ) {
        if ( null !== $id ) {
            tcf_i18n_assert( ! array_key_exists( $id, $entries ), 'Duplicate gettext key.' );
            $entries[ $id ] = $value;
        }
        $id = null;
        $value = '';
        $part = '';
    };
    foreach ( file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
        if ( 0 === strpos( $line, 'msgid ' ) ) {
            $flush();
            $id = json_decode( substr( $line, 6 ), true );
            tcf_i18n_assert( is_string( $id ), 'Invalid PO key.' );
            $part = 'id';
        } elseif ( 0 === strpos( $line, 'msgstr ' ) ) {
            $value = json_decode( substr( $line, 7 ), true );
            tcf_i18n_assert( is_string( $value ), 'Invalid PO value.' );
            $part = 'value';
        } elseif ( isset( $line[0] ) && '"' === $line[0] ) {
            $fragment = json_decode( $line, true );
            tcf_i18n_assert( is_string( $fragment ), 'Invalid PO continuation.' );
            if ( 'id' === $part ) {
                $id .= $fragment;
            } elseif ( 'value' === $part ) {
                $value .= $fragment;
            }
        } elseif ( '' === trim( $line ) ) {
            $flush();
        }
    }
    $flush();
    ksort( $entries );
    return $entries;
}
function tcf_i18n_mo( $path ) {
    $bytes = file_get_contents( $path );
    tcf_i18n_assert( is_string( $bytes ) && strlen( $bytes ) >= 28, 'MO header exists.' );
    $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation/Vhash_size/Vhash_offset', substr( $bytes, 0, 28 ) );
    tcf_i18n_assert( 0x950412de === $header['magic'] && 0 === $header['revision'], 'Valid GNU MO.' );
    tcf_i18n_assert( $header['original'] + 8 * $header['count'] <= strlen( $bytes ) && $header['translation'] + 8 * $header['count'] <= strlen( $bytes ), 'Valid MO indices.' );
    $entries = array();
    for ( $i = 0; $i < $header['count']; ++$i ) {
        $key = unpack( 'Vlength/Voffset', substr( $bytes, $header['original'] + 8 * $i, 8 ) );
        $value = unpack( 'Vlength/Voffset', substr( $bytes, $header['translation'] + 8 * $i, 8 ) );
        tcf_i18n_assert( $key['offset'] + $key['length'] < strlen( $bytes ) && $value['offset'] + $value['length'] < strlen( $bytes ), 'MO entry bounds.' );
        $id = substr( $bytes, $key['offset'], $key['length'] );
        tcf_i18n_assert( ! array_key_exists( $id, $entries ), 'Unique MO entry.' );
        $entries[ $id ] = substr( $bytes, $value['offset'], $value['length'] );
    }
    ksort( $entries );
    return $entries;
}
$tcf_stem = dirname( __DIR__ ) . '/languages/taxocommerce-facturacion';
$tcf_pot = tcf_i18n_po( $tcf_stem . '.pot' );
tcf_i18n_assert( count( $tcf_pot ) >= 154, 'Administrative catalog regressed.' );
foreach ( array( 'The check failed but returned no source location.', 'Recommended action:', 'Version', 'Last updated', 'Official plugin page', 'Autocheck de Billing', 'Sin permisos para descargar el Autocheck.', 'Autocheck', 'Rectifying invoice issued. The original remains unchanged.', 'Rectifying invoice sent to customer.' ) as $tcf_key ) {
    tcf_i18n_assert( array_key_exists( $tcf_key, $tcf_pot ), 'Missing administrative gettext key: ' . $tcf_key );
}
foreach ( array( 'es_ES', 'en_US', 'fr_FR', 'de_DE', 'nl_NL' ) as $tcf_locale ) {
    $tcf_po = tcf_i18n_po( $tcf_stem . '-' . $tcf_locale . '.po' );
    $tcf_mo = tcf_i18n_mo( $tcf_stem . '-' . $tcf_locale . '.mo' );
    tcf_i18n_assert( array_keys( $tcf_po ) === array_keys( $tcf_pot ), 'POT/PO keys: ' . $tcf_locale );
    tcf_i18n_assert( $tcf_po === $tcf_mo, 'PO/MO values: ' . $tcf_locale );
    foreach ( $tcf_po as $tcf_key => $tcf_value ) {
        tcf_i18n_assert( '' === $tcf_key || '' !== $tcf_value, 'Empty translation.' );
    }
}
$tcf_main = file_get_contents( dirname( __DIR__ ) . '/taxocommerce-facturacion.php' );
tcf_i18n_assert( false !== strpos( $tcf_main, 'determine_locale()' ), 'Use WordPress request locale.' );
echo "OK: Billing five-locale gettext regression\n";
