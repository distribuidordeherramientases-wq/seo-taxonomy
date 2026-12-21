<?php
/**
 * Offline gettext and administrator-locale regression for Redirects Pro.
 * Run by the Plugin Check workflow; no WordPress database or HTTP is required.
 */
defined( 'PHP_SAPI' ) && 'cli' === PHP_SAPI || exit;

function tcrp_assert( $condition, $message ) {
    if ( ! $condition ) {
        throw new RuntimeException( $message );
    }
}

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}
$fixture = sys_get_temp_dir() . '/tcrp-i18n-' . bin2hex( random_bytes( 8 ) );
define( 'WP_LANG_DIR', $fixture );
$GLOBALS['tcrp_locale'] = 'es_ES';
$GLOBALS['tcrp_loaded'] = false;
$GLOBALS['tcrp_calls'] = array();
$GLOBALS['tcrp_hooks'] = array();

function add_action( $hook, $callback, $priority = 10 ) {
    $GLOBALS['tcrp_hooks'][ $hook ][] = array( $callback, $priority );
}
function register_activation_hook( $file, $callback ) {}
function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {}
function determine_locale() {
    return $GLOBALS['tcrp_locale'];
}
function sanitize_file_name( $name ) {
    return preg_replace( '/[^A-Za-z0-9_-]/', '', $name );
}
function is_textdomain_loaded( $domain ) {
    return $GLOBALS['tcrp_loaded'];
}
function load_textdomain( $domain, $path, $locale = null ) {
    $GLOBALS['tcrp_calls'][] = array( $domain, $path, $locale );
    return true;
}

require dirname( __DIR__ ) . '/taxocommerce-redirects.php';
$plugin = '\\TaxoCommerce\\Redirects\\Plugin';
$domain = 'taxocommerce-redirects-pro-seo-redirect-manager';
tcrp_assert( isset( $GLOBALS['tcrp_hooks']['init'] ), 'Register the locale loader on init.' );
tcrp_assert(
    array( array( 'TaxoCommerce\\Redirects\\Plugin', 'load_translations' ), 1 ) === $GLOBALS['tcrp_hooks']['init'][0],
    'Load translations before admin rendering.'
);
tcrp_assert( empty( $GLOBALS['tcrp_calls'] ), 'Do not load gettext before init.' );

function tcrp_po( $path ) {
    $entries = array();
    $id = null;
    $value = '';
    $part = '';
    $flush = static function () use ( &$entries, &$id, &$value, &$part ) {
        if ( null !== $id ) {
            tcrp_assert( ! array_key_exists( $id, $entries ), 'Duplicate gettext key.' );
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
            $part = 'id';
        } elseif ( 0 === strpos( $line, 'msgstr ' ) ) {
            $value = json_decode( substr( $line, 7 ), true );
            $part = 'value';
        } elseif ( isset( $line[0] ) && '"' === $line[0] ) {
            $fragment = json_decode( $line, true );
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

function tcrp_mo( $path ) {
    $bytes = file_get_contents( $path );
    tcrp_assert( is_string( $bytes ) && strlen( $bytes ) >= 28, 'MO header exists.' );
    $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation/Vhash_size/Vhash_offset', substr( $bytes, 0, 28 ) );
    tcrp_assert( 0x950412de === $header['magic'] && 0 === $header['revision'], 'Valid GNU MO.' );
    tcrp_assert(
        $header['original'] >= 28
            && $header['translation'] >= $header['original'] + 8 * $header['count']
            && $header['translation'] + 8 * $header['count'] <= strlen( $bytes ),
        'MO tables are inside the file.'
    );
    $entries = array();
    for ( $i = 0; $i < $header['count']; ++$i ) {
        $key = unpack( 'Vlength/Voffset', substr( $bytes, $header['original'] + 8 * $i, 8 ) );
        $value = unpack( 'Vlength/Voffset', substr( $bytes, $header['translation'] + 8 * $i, 8 ) );
        tcrp_assert(
            $key['offset'] + $key['length'] < strlen( $bytes )
                && $value['offset'] + $value['length'] < strlen( $bytes ),
            'MO entry bounds.'
        );
        $id = substr( $bytes, $key['offset'], $key['length'] );
        tcrp_assert( ! array_key_exists( $id, $entries ), 'Unique compiled key.' );
        $entries[ $id ] = substr( $bytes, $value['offset'], $value['length'] );
    }
    ksort( $entries );
    return $entries;
}

$base = dirname( __DIR__ ) . '/languages/' . $domain;
$pot = tcrp_po( $base . '.pot' );
tcrp_assert( 246 === count( $pot ), 'POT contains the complete 246-key administration inventory.' );
foreach ( array( 'de_DE', 'en_US', 'es_ES', 'fr_FR', 'nl_NL' ) as $locale ) {
    $po = tcrp_po( $base . '-' . $locale . '.po' );
    $mo = tcrp_mo( $base . '-' . $locale . '.mo' );
    tcrp_assert( array_keys( $po ) === array_keys( $pot ), 'POT/PO key parity: ' . $locale );
    unset( $mo[''], $po[''] ); // The compiled MO keeps its original Project-Id-Version header.
    tcrp_assert( $mo === $po, 'PO/MO translation entries match: ' . $locale );
    foreach ( $po as $key => $value ) {
        tcrp_assert( '' === $key || '' !== $value, 'No missing translation: ' . $locale );
        preg_match_all( '/%(?:\\d+\\$)?[sdif]/', $key, $source_formats );
        preg_match_all( '/%(?:\\d+\\$)?[sdif]/', $value, $target_formats );
        sort( $source_formats[0] );
        sort( $target_formats[0] );
        tcrp_assert( $source_formats[0] === $target_formats[0], 'Preserve printf placeholders: ' . $locale );
    }
    $GLOBALS['tcrp_locale'] = $locale;
    $GLOBALS['tcrp_calls'] = array();
    $plugin::load_translations();
    tcrp_assert(
        array( array( $domain, $base . '-' . $locale . '.mo', $locale ) ) === $GLOBALS['tcrp_calls'],
        'Load exact administrator locale: ' . $locale
    );
}

foreach ( array( 'es_MX' => 'es_ES', 'en_GB' => 'en_US', 'fr_CA' => 'fr_FR', 'de_AT' => 'de_DE', 'nl_BE' => 'nl_NL' ) as $locale => $fallback ) {
    $GLOBALS['tcrp_locale'] = $locale;
    $GLOBALS['tcrp_calls'] = array();
    $plugin::load_translations();
    tcrp_assert(
        array( array( $domain, $base . '-' . $fallback . '.mo', $locale ) ) === $GLOBALS['tcrp_calls'],
        'Regional locale fallback: ' . $locale
    );
}

$GLOBALS['tcrp_locale'] = 'it_IT';
$GLOBALS['tcrp_calls'] = array();
$plugin::load_translations();
tcrp_assert( empty( $GLOBALS['tcrp_calls'] ), 'Unsupported locale uses source strings.' );
$GLOBALS['tcrp_locale'] = 'fr_FR';
$GLOBALS['tcrp_loaded'] = true;
$plugin::load_translations();
tcrp_assert( empty( $GLOBALS['tcrp_calls'] ), 'Do not replace an already loaded text domain.' );
$GLOBALS['tcrp_loaded'] = false;

$official = $fixture . '/plugins/' . $domain . '-fr_FR.mo';
try {
    tcrp_assert( mkdir( dirname( $official ), 0700, true ), 'Create isolated WP language directory.' );
    tcrp_assert( false !== file_put_contents( $official, 'fixture' ), 'Create official MO fixture.' );
    $plugin::load_translations();
    tcrp_assert( empty( $GLOBALS['tcrp_calls'] ), 'Official MO takes precedence.' );
    unlink( $official );
    $official_php = substr( $official, 0, -3 ) . '.l10n.php';
    tcrp_assert( false !== file_put_contents( $official_php, '<?php return array();' ), 'Create official PHP catalog fixture.' );
    $plugin::load_translations();
    tcrp_assert( empty( $GLOBALS['tcrp_calls'] ), 'Official PHP catalog takes precedence.' );
} finally {
    if ( is_file( $official ) ) {
        unlink( $official );
    }
    if ( isset( $official_php ) && is_file( $official_php ) ) {
        unlink( $official_php );
    }
    if ( is_dir( dirname( $official ) ) ) {
        rmdir( dirname( $official ) );
    }
    if ( is_dir( $fixture ) ) {
        rmdir( $fixture );
    }
}

echo "OK: Redirects Pro five-language gettext and administrator-locale regression\\n";
