<?php
/**
 * Isolated native Code Check proof, no WordPress installation.
 *
 * @package TaxoCommerceImages
 */
define( 'ABSPATH', '/' );
function __( $message, $domain = '' ) { return $message; }
function absint( $value ) { return abs( (int) $value ); }
function tci_code_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . "\n" );
        exit( 1 );
    }
}
require dirname( __DIR__ ) . '/includes/class-taxocommerce-autotest-code.php';
$cls = 'TaxoCommerce_Images_Autotest_Code';
$root = realpath( dirname( __DIR__ ) );
$valid = $cls::analyze_source( "<?php defined('ABSPATH') || exit; class ImagePluginCheck {}", 'includes/fixture.php', $root );
tci_code_assert( 'pass' === $valid['php']['status'], 'Correct PHP must pass.' );
$invalid = $cls::analyze_source( '<?php function broken( {', 'includes/fixture.php', $root );
tci_code_assert( 'fail' === $invalid['php']['status'], 'Invalid PHP must fail.' );
$unsafe = $cls::analyze_source( "<?php eval('echo 1;'); shell_exec('whoami');", 'includes/fixture.php', $root );
tci_code_assert( 'warning' === $unsafe['security']['status'], 'Risky calls must be detected without executing them.' );
$missing = $cls::analyze_source( "<?php require_once __DIR__ . '/never-exists-2401.php';", 'includes/fixture.php', $root );
tci_code_assert( 'warning' === $missing['wordpress']['status'], 'Missing local require must be detected.' );
$files = $cls::files();
tci_code_assert( in_array( 'taxocommerce-images.php', $files, true ), 'Main file is included.' );
tci_code_assert( count( $cls::speeds() ) === 5, 'Five CPU speeds required.' );
echo "Images Code Check: PASS\n";


// Verify complete local gettext catalogues, including multiline PO strings.
$catalog_root = dirname( __DIR__ ) . '/languages/taxocommerce-images';
$read_catalog = static function ( $path ) {
    $content = file_get_contents( $path );
    tci_code_assert( is_string( $content ), 'Readable catalogue ' . $path );
    $quoted = '"(?:[^"\x5c]|\x5c.)*"';
    $field = '(' . $quoted . '(?:\n' . $quoted . ')*)';
    preg_match_all( '/^msgid ' . $field . '\nmsgstr ' . $field . '$/m', $content, $entries, PREG_SET_ORDER );
    $decode = static function ( $field ) {
        $decoded = '';
        foreach ( explode( "\n", $field ) as $part ) {
            $value = json_decode( $part, true );
            tci_code_assert( is_string( $value ), 'Valid quoted gettext field' );
            $decoded .= $value;
        }
        return $decoded;
    };
    $map = array();
    foreach ( $entries as $entry ) {
        $id = $decode( $entry[1] );
        tci_code_assert( ! array_key_exists( $id, $map ), 'Unique gettext key' );
        $map[$id] = $decode( $entry[2] );
    }
    tci_code_assert( 331 === count( $map ) && 331 === preg_match_all( '/^msgid /m', $content ), '331 catalogue entries including metadata' );
    return $map;
};
$pot = $read_catalog( $catalog_root . '.pot' );
foreach ( array( 'es_ES', 'en_US', 'fr_FR', 'de_DE', 'nl_NL' ) as $locale ) {
    $po = $read_catalog( $catalog_root . '-' . $locale . '.po' );
    tci_code_assert( ! array_diff_key( $pot, $po ) && ! array_diff_key( $po, $pot ), 'POT/PO key parity ' . $locale );
    $raw = file_get_contents( $catalog_root . '-' . $locale . '.mo' );
    tci_code_assert( is_string( $raw ) && strlen( $raw ) >= 28, 'Readable MO ' . $locale );
    $hdr = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', $raw );
    tci_code_assert( 0x950412de === $hdr['magic'] && 331 === $hdr['count'], 'Valid MO header ' . $locale );
    $compiled = array();
    for ( $i = 0; $i < $hdr['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $raw, $hdr['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $raw, $hdr['translation'] + 8 * $i );
        $compiled[ substr( $raw, $id['offset'], $id['length'] ) ] = substr( $raw, $value['offset'], $value['length'] );
    }
    tci_code_assert( count( $compiled ) === count( $po ), 'MO key count ' . $locale );
    foreach ( $po as $id => $value ) {
        tci_code_assert( '' !== $value && ( $compiled[$id] ?? null ) === $value, 'PO/MO parity ' . $locale . ': ' . $id );
    }
    foreach ( array( 'Code Check', 'Errors to fix', 'Recommended action:', 'Version history and improvements' ) as $label ) {
        tci_code_assert( ! empty( $po[$label] ), 'Administrative label ' . $locale . ': ' . $label );
    }
}
echo "Images five gettext catalogues: POT/PO/MO parity passed.\n";
