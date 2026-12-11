<?php
/**
 * Verify the unused-code administration strings in the five bundled catalogs.
 *
 * @package TaxoCommerceSystemCheck
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
$root = dirname( __DIR__ ) . '/languages/taxocommerce-system-check';
$required = array(
    'Referenced',
    'Possible references',
    'Tests only',
    'Existence checks only',
    'No references found',
    'No analysis has been run.',
    'Inventory',
    'Declarations',
    'References',
    'Completed',
    '%1$s: %2$d / %3$d. Files: %4$d. Symbols: %5$d. Omissions: %6$d.',
    'Paused',
    'Unavailable',
    'Another analysis request is running. Reload to continue.',
    'Unable to save or complete the analysis. Reload to review the last saved state.',
    'Unused code',
    'Find functions and methods of active TaxoCommerce plugins. Search references in WordPress core, active plugins, must-use plugins and the active and parent themes. Inactive plugins are not scanned. Core is not required.',
    'Read-only, manual analysis in browser-driven batches. No cron, no code execution or deletion. Keep this tab open; reopen it to continue a saved running analysis.',
    'Speed',
    'Start analysis',
    'Pause',
    'Resume',
    'JavaScript is required for the manual batch analysis.',
    'No detected reference is not proof of dead code. Dynamic calls, public APIs, snippets stored in the database, unscanned files and external consumers require manual verification. Counts are static reference locations, not executions.',
    'Partial coverage: some files or symbols were omitted. Do not remove code on the basis of this report alone.',
    'Download JSON',
    'Analysis coverage',
    'Inactive plugins excluded: %1$d.',
    'Declaration files: %1$d / %2$d. Reference files: %3$d / %4$d.',
    'Active',
    'Inactive',
    'Candidates for review',
    'All symbols',
    'Symbol',
    'File',
    'Line',
    'Status',
    'Previous',
    'Next',
    'Reports are private to the administrator and site, expire after 24 hours, and contain relative source locations and counts, not source text. Download JSON for review.',
);
$expected_titles = array(
    'es_ES' => 'Código sin uso',
    'en_US' => 'Unused code',
    'fr_FR' => 'Code inutilisé',
    'de_DE' => 'Ungenutzter Code',
    'nl_NL' => 'Ongebruikte code',
);
function tcs_unused_i18n_assert( $ok, $message ) {
    if ( ! $ok ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}
function tcs_unused_i18n_read_mo( $binary, $expected_count ) {
    $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslated', substr( $binary, 0, 20 ) );
    tcs_unused_i18n_assert( is_array( $header ) && 0x950412de === $header['magic'] && $expected_count === $header['count'], 'Unexpected MO header or entry count' );
    $entries = array();
    for ( $i = 0; $i < $header['count']; ++$i ) {
        $o = unpack( 'Vlength/Voffset', substr( $binary, $header['original'] + 8 * $i, 8 ) );
        $t = unpack( 'Vlength/Voffset', substr( $binary, $header['translated'] + 8 * $i, 8 ) );
        $key = substr( $binary, $o['offset'], $o['length'] );
        $entries[ $key ] = substr( $binary, $t['offset'], $t['length'] );
    }
    return $entries;
}
$pot = file_get_contents( $root . '.pot' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local CLI fixture.
tcs_unused_i18n_assert( is_string( $pot ), 'POT file available' );
$expected_count = preg_match_all( '/^msgid /m', $pot );
tcs_unused_i18n_assert( $expected_count >= 959, 'Catalog includes new keys' );
foreach ( $expected_titles as $locale => $title ) {
    $po = file_get_contents( $root . '-' . $locale . '.po' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local CLI fixture.
    $mo = file_get_contents( $root . '-' . $locale . '.mo' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local CLI fixture.
    tcs_unused_i18n_assert( is_string( $po ) && is_string( $mo ), 'Catalog files: ' . $locale );
    tcs_unused_i18n_assert( $expected_count === preg_match_all( '/^msgid /m', $po ), 'PO entry count: ' . $locale );
    $entries = tcs_unused_i18n_read_mo( $mo, $expected_count );
    foreach ( $required as $key ) {
        $marker = 'msgid ' . json_encode( $key, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        tcs_unused_i18n_assert( false !== strpos( $pot, $marker ), 'POT key: ' . $key );
        tcs_unused_i18n_assert( 1 === preg_match( '/^' . preg_quote( $marker, '/' ) . '\\r?\\nmsgstr ("[^\\r\\n]*")\\r?$/m', $po, $match ), 'PO key: ' . $locale . ' ' . $key );
        $translation = json_decode( $match[1], true );
        tcs_unused_i18n_assert( isset( $entries[ $key ] ) && '' !== $entries[ $key ] && $translation === $entries[ $key ], 'PO/MO match: ' . $locale . ' ' . $key );
        preg_match_all( '/%[0-9]+\\$[ds]/', $key, $source_formats );
        preg_match_all( '/%[0-9]+\\$[ds]/', $entries[ $key ], $target_formats );
        sort( $source_formats[0] );
        sort( $target_formats[0] );
        tcs_unused_i18n_assert( $source_formats[0] === $target_formats[0], 'Format placeholders: ' . $locale . ' ' . $key );
    }
    tcs_unused_i18n_assert( $title === $entries['Unused code'], 'Localized tab title: ' . $locale );
}
echo "System Check unused-code i18n: 40 keys in five locales OK.\n";
