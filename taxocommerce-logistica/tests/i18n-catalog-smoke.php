<?php
/**
 * Validates bundled GNU gettext MO catalogs without WordPress or write access.
 * This file is also included by the existing Logistics regression suite.
 *
 * @package TaxoCommerce_Logistica
 */
$tc_logistica_dir = dirname( __DIR__ ) . '/languages/';
$tc_logistica_purchasing = array(
    'es_ES' => 'Compras a proveedores',
    'en_US' => 'Supplier purchases',
    'fr_FR' => 'Achats fournisseurs',
    'de_DE' => 'Lieferanteneinkäufe',
    'nl_NL' => 'Leveranciersinkopen',
);
$tc_logistica_examples = array(
    'es_ES' => 'No tienes permisos para acceder a esta página.',
    'en_US' => 'You do not have permission to access this page.',
    'fr_FR' => "Vous n'avez pas l'autorisation d'accéder à cette page.",
    'de_DE' => 'Du hast keine Berechtigung, diese Seite aufzurufen.',
    'nl_NL' => 'Je hebt geen toestemming om deze pagina te openen.',
);
// Read all singular gettext entries, including multiline strings.
$tc_read_catalog = static function ( $path ) {
    $content = file_get_contents( $path );
    if ( ! is_string( $content ) ) {
        throw new RuntimeException( 'Missing Logistics catalogue: ' . $path );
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
            throw new RuntimeException( 'Duplicate Logistics gettext key: ' . $id );
        }
        $map[$id] = $decode( $entry[2] );
    }
    if ( count( $map ) < 336 || count( $map ) !== preg_match_all( '/^msgid /m', $content ) ) {
        throw new RuntimeException( 'Invalid Logistics gettext count: ' . $path );
    }
    return $map;
};
$tc_pot = $tc_read_catalog( $tc_logistica_dir . 'taxocommerce-logistica.pot' );
foreach ( $tc_logistica_examples as $tc_locale => $tc_expected ) {
    $tc_po = $tc_read_catalog( $tc_logistica_dir . 'taxocommerce-logistica-' . $tc_locale . '.po' );
    if ( array_diff_key( $tc_pot, $tc_po ) || array_diff_key( $tc_po, $tc_pot ) ) {
        throw new RuntimeException( 'Logistics POT/PO key mismatch: ' . $tc_locale );
    }
    $tc_compiled = array();
    $tc_mo_path = $tc_logistica_dir . 'taxocommerce-logistica-' . $tc_locale . '.mo';
    $tc_mo = file_get_contents( $tc_mo_path );
    if ( false === $tc_mo || strlen( $tc_mo ) < 28 ) {
        throw new RuntimeException( 'Missing or empty Logistics MO: ' . $tc_locale );
    }
    $tc_magic = unpack( 'V', substr( $tc_mo, 0, 4 ) )[1];
    $tc_meta = unpack( 'Vrevision/Vcount/Voriginal/Vtranslation', substr( $tc_mo, 4, 16 ) );
    if ( 0x950412de !== $tc_magic || count( $tc_po ) !== $tc_meta['count'] ) {
        throw new RuntimeException( 'Invalid Logistics GNU MO header: ' . $tc_locale );
    }
    $tc_found = false;
    for ( $tc_i = 0; $tc_i < $tc_meta['count']; ++$tc_i ) {
        $tc_original = unpack( 'Vlength/Voffset', substr( $tc_mo, $tc_meta['original'] + $tc_i * 8, 8 ) );
        $tc_translated = unpack( 'Vlength/Voffset', substr( $tc_mo, $tc_meta['translation'] + $tc_i * 8, 8 ) );
        if ( $tc_original['offset'] + $tc_original['length'] > strlen( $tc_mo ) ||
             $tc_translated['offset'] + $tc_translated['length'] > strlen( $tc_mo ) ) {
            throw new RuntimeException( 'Out-of-bounds Logistics MO: ' . $tc_locale );
        }
        $tc_key = substr( $tc_mo, $tc_original['offset'], $tc_original['length'] );
        $tc_value = substr( $tc_mo, $tc_translated['offset'], $tc_translated['length'] );
        if ( array_key_exists( $tc_key, $tc_compiled ) ) {
            throw new RuntimeException( 'Duplicate Logistics MO key: ' . $tc_locale );
        }
        $tc_compiled[$tc_key] = $tc_value;
        if ( '' !== $tc_key && '' === $tc_value ) {
            throw new RuntimeException( 'Empty Logistics translation in ' . $tc_locale );
        }
        if ( 'No tienes permisos para acceder a esta página.' === $tc_key ) {
            $tc_found = $tc_expected === $tc_value;
        }
        if ( 'Supplier purchases' === $tc_key && $tc_value !== $tc_logistica_purchasing[ $tc_locale ] ) {
            throw new RuntimeException( 'Supplier purchases label not translated in ' . $tc_locale );
        }
        if ( 'Regla activa' === $tc_key ) {
            $tc_labels = array( 'es_ES' => 'Regla activa', 'en_US' => 'Active rule', 'fr_FR' => 'Règle active', 'de_DE' => 'Aktive Regel', 'nl_NL' => 'Actieve regel' );
            if ( $tc_value !== $tc_labels[ $tc_locale ] ) {
                throw new RuntimeException( 'Shipping interface label not translated for ' . $tc_locale );
            }
        }
    }
    if ( count( $tc_compiled ) !== count( $tc_po ) ) {
        throw new RuntimeException( 'Logistics PO/MO key count mismatch: ' . $tc_locale );
    }
    foreach ( $tc_po as $tc_id => $tc_translation ) {
        if ( '' === $tc_translation || ( $tc_compiled[$tc_id] ?? null ) !== $tc_translation ) {
            throw new RuntimeException( 'Logistics PO/MO mismatch: ' . $tc_locale . ': ' . $tc_id );
        }
    }
    foreach ( array( 'Code Check', 'Errors to fix', 'Recommended action:', 'Version history and improvements' ) as $tc_label ) {
        if ( empty( $tc_po[$tc_label] ) ) {
            throw new RuntimeException( 'Missing Logistics administrative translation: ' . $tc_locale . ': ' . $tc_label );
        }
    }
    if ( ! $tc_found ) {
        throw new RuntimeException( 'Logistics permission message not translated for ' . $tc_locale );
    }
}
echo 'Logistics gettext catalogs validated.' . PHP_EOL;
