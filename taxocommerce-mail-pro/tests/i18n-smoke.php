<?php
/**
 * Offline administration-locale regression for Mail Pro.
 * Runs the real edition loader, menu and header callbacks against bundled gettext.
 * No WordPress database, mail server, external HTTP or real account is accessed.
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
require_once dirname( __DIR__ ) . '/includes/i18n.php';
function add_action( $hook, $callback, ...$args ) { $GLOBALS['tcmailpro_test_actions'][$hook][] = $callback; }
function add_filter( $hook, $callback, ...$args ) {}
function add_menu_page( ...$args ) { $GLOBALS['tcmailpro_menus'][] = $args; }
function add_submenu_page( ...$args ) { throw new RuntimeException( 'Pro must be standalone without Core.' ); }
function wp_unslash( $value ) { return $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
require_once dirname( __DIR__ ) . '/includes/class-tcmailpro-admin.php';
require_once dirname( __DIR__ ) . '/includes/admin-branding.php';
function determine_locale() { return $GLOBALS['tcmailpro_test_locale']; }
function sanitize_file_name( $value ) { return preg_replace( '/[^a-zA-Z0-9_-]/', '', $value ); }
function is_textdomain_loaded( $domain ) {
    return 'taxocommerce-mail-pro' === $domain && isset( $GLOBALS['tcmailpro_test_catalog'] );
}
function get_file_data( $file, $headers, $context = '' ) {
    $source = file_get_contents( $file );
    $result = array();
    foreach ( $headers as $key => $header ) {
        $result[$key] = preg_match( '/^\s*\*\s*' . preg_quote( $header, '/' ) . ':\s*(.*?)\s*$/m', $source, $match ) ? $match[1] : '';
    }
    return $result;
}
function get_plugin_data( $file, $markup = true, $translate = true ) {
    assert_mail( false === $markup && true === $translate, 'Header must request WordPress-translated metadata without markup.' );
    $data = get_file_data( $file, array( 'Name' => 'Plugin Name', 'Version' => 'Version', 'Description' => 'Description' ) );
    $data['Description'] = __( $data['Description'], 'taxocommerce-mail-pro' );
    return $data;
}
function esc_html( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_url( $url ) { return esc_html( $url ); }
function esc_url_raw( $url, $protocols = array() ) { return $url; }

function tcmailpro_test_read_po( $file ) {
    $source = file_get_contents( $file );
    assert_mail( is_string( $source ), 'Readable gettext source: ' . $file );
    $entries = array();
    foreach ( preg_split( '/\R[ \t]*\R/u', $source ) as $block ) {
        $key = null;
        $fields = array();
        foreach ( preg_split( '/\R/u', $block ) as $line ) {
            if ( preg_match( '/^(msgid|msgstr) (".*")$/u', $line, $match ) ) {
                $key = $match[1];
                $fields[$key] = json_decode( $match[2], true );
                assert_mail( is_string( $fields[$key] ), 'Valid quoted gettext field.' );
            } elseif ( null !== $key && preg_match( '/^(".*")$/u', $line, $match ) ) {
                $fragment = json_decode( $match[1], true );
                assert_mail( is_string( $fragment ), 'Valid quoted gettext continuation.' );
                $fields[$key] .= $fragment;
            }
        }
        if ( isset( $fields['msgid'], $fields['msgstr'] ) ) {
            assert_mail( ! array_key_exists( $fields['msgid'], $entries ), 'No duplicate gettext key.' );
            $entries[$fields['msgid']] = $fields['msgstr'];
        }
    }
    assert_mail( count( $entries ) === preg_match_all( '/^msgid /m', $source ), 'All source keys parsed.' );
    return $entries;
}

function tcmailpro_test_read_mo( $file ) {
    $raw = file_get_contents( $file );
    assert_mail( is_string( $raw ) && strlen( $raw ) >= 28, 'Readable MO: ' . $file );
    $hdr = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', $raw );
    assert_mail( 0x950412de === $hdr['magic'] && 0 === $hdr['revision'] &&
        $hdr['original'] >= 28 &&
        $hdr['translation'] >= $hdr['original'] + 8 * $hdr['count'] &&
        $hdr['translation'] + 8 * $hdr['count'] <= strlen( $raw ), 'MO header and bounds.' );
    $map = array();
    for ( $i = 0; $i < $hdr['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $raw, $hdr['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $raw, $hdr['translation'] + 8 * $i );
        assert_mail( $id['offset'] + $id['length'] < strlen( $raw ) &&
            $value['offset'] + $value['length'] < strlen( $raw ) &&
            "\0" === $raw[$id['offset'] + $id['length']] &&
            "\0" === $raw[$value['offset'] + $value['length']], 'MO string boundaries.' );
        $key = substr( $raw, $id['offset'], $id['length'] );
        assert_mail( ! array_key_exists( $key, $map ), 'Unique compiled key.' );
        $map[$key] = substr( $raw, $value['offset'], $value['length'] );
    }
    return $map;
}

function load_textdomain( $domain, $catalog, $locale = null ) {
    assert_mail( 'taxocommerce-mail-pro' === $domain, 'No other edition domain may be loaded.' );
    assert_mail( determine_locale() === $locale, 'Load under the requested administrator locale.' );
    $GLOBALS['tcmailpro_test_loads'][] = array( $catalog, $locale );
    $GLOBALS['tcmailpro_test_catalog'] = tcmailpro_test_read_mo( $catalog );
    return true;
}

$root = dirname( __DIR__ );
$catalog_base = $root . '/languages/taxocommerce-mail-pro';
$pot = tcmailpro_test_read_po( $catalog_base . '.pot' );
assert_mail( count( $pot ) >= 210, 'Expected complete catalogue.' );
$expected = array(
    'es_ES' => array( 'Correo', 'Bandeja de entrada', 'Versión', 'Última actualización', 'Historial de versiones y mejoras', 'Página oficial del plugin' ),
    'en_US' => array( 'Mail', 'Inbox', 'Version', 'Last updated', 'Version history and improvements', 'Official plugin page' ),
    'fr_FR' => array( 'Courrier', 'Boîte de réception', 'Version', 'Dernière mise à jour', 'Historique des versions et améliorations', 'Page officielle de l’extension' ),
    'de_DE' => array( 'E-Mail', 'Posteingang', 'Version', 'Zuletzt aktualisiert', 'Versionsverlauf und Verbesserungen', 'Offizielle Plugin-Seite' ),
    'nl_NL' => array( 'E-mail', 'Postvak IN', 'Versie', 'Laatst bijgewerkt', 'Versiegeschiedenis en verbeteringen', 'Officiële pluginpagina' ),
);
$labels = array( 'Mail', 'Inbox', 'Version', 'Last updated', 'Version history and improvements', 'Official plugin page' );
$variants = array(
    'es_ES' => 'es_ES', 'es_MX' => 'es_ES',
    'en_US' => 'en_US', 'en_GB' => 'en_US',
    'fr_FR' => 'fr_FR', 'fr_CA' => 'fr_FR',
    'de_DE' => 'de_DE', 'de_AT' => 'de_DE', 'de_DE_formal' => 'de_DE',
    'nl_NL' => 'nl_NL', 'nl_BE' => 'nl_NL',
);
$main_path = $root . '/taxocommerce-mail-pro.php';
$metadata = get_file_data( $main_path, array( 'description' => 'Description', 'version' => 'Version' ) );
assert_mail( false !== strpos( file_get_contents( $main_path ), "add_action( 'init', 'tcmailpro_load_textdomain', 1 );" ), 'Load current locale at init.' );
foreach ( $expected as $locale => $values ) {
    $po = tcmailpro_test_read_po( $catalog_base . '-' . $locale . '.po' );
    $mo = tcmailpro_test_read_mo( $catalog_base . '-' . $locale . '.mo' );
    assert_mail( ! array_diff_key( $po, $pot ) && ! array_diff_key( $pot, $po ), 'POT/PO key parity: ' . $locale );
    ksort( $po, SORT_STRING );
    ksort( $mo, SORT_STRING );
    assert_mail( $mo === $po && ! in_array( '', $po, true ), 'All PO/MO values match: ' . $locale );
    foreach ( $labels as $index => $key ) {
        assert_mail( $values[$index] === ( $mo[$key] ?? null ), 'Correct language for ' . $key . ': ' . $locale );
    }
    $description = $mo[$metadata['description']] ?? '';
    assert_mail( '' !== $description && ( 'en_US' === $locale || $description !== $metadata['description'] ), 'Metadata description translated: ' . $locale );
}
$fixture = sys_get_temp_dir() . '/tcmailpro-i18n-' . bin2hex( random_bytes( 8 ) );
assert_mail( mkdir( $fixture, 0700 ) && mkdir( $fixture . '/plugins', 0700 ), 'Isolated language directory.' );
define( 'WP_LANG_DIR', $fixture );
$prior_options = $GLOBALS['tcmailpro_options'];
try {
    foreach ( $variants as $requested => $bundled ) {
        // Each iteration simulates a separate request by another administrator.
        $GLOBALS['tcmailpro_test_locale'] = $requested;
        $GLOBALS['tcmailpro_test_loads'] = array();
        unset( $GLOBALS['tcmailpro_test_catalog'] );
        tcmailpro_load_textdomain();
        assert_mail( array( array( $catalog_base . '-' . $bundled . '.mo', $requested ) ) === $GLOBALS['tcmailpro_test_loads'], 'Correct exact or regional catalogue: ' . $requested );
        tcmailpro_load_textdomain();
        assert_mail( 1 === count( $GLOBALS['tcmailpro_test_loads'] ), 'No repeated loading in a request.' );
        foreach ( $labels as $index => $key ) {
            assert_mail( $expected[$bundled][$index] === __( $key, 'taxocommerce-mail-pro' ), 'Visible translation for ' . $requested . ': ' . $key );
        }
        $GLOBALS['tcmailpro_menus'] = array();
        TCMAILPRO_Admin::menu();
        $menu = $GLOBALS['tcmailpro_menus'][0] ?? array();
        assert_mail( ( $expected[$bundled][0] . ' Pro' ) === ( $menu[1] ?? '' ) && 'taxocommerce-mail-pro' === ( $menu[3] ?? '' ), 'Real edition menu translated: ' . $requested );
        $_GET['page'] = 'taxocommerce-mail-pro';
        ob_start();
        foreach ( $GLOBALS['tcmailpro_test_actions']['admin_notices'] as $callback ) {
            $callback();
        }
        $header = ob_get_clean();
        unset( $_GET['page'] );
        assert_mail( 1 === substr_count( $header, '<header class="tc-family-hero">' ), 'One edition header.' );
        assert_mail( false !== strpos( $header, esc_html( $expected[$bundled][2] . ' ' . $metadata['version'] ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][3] . ':' ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][4] ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][5] ) ), 'Header labels translated: ' . $requested );
        assert_mail( false !== strpos( $header, esc_html( __( $metadata['description'], 'taxocommerce-mail-pro' ) ) ), 'Real header uses translated description.' );

        $message = 'The server rejected authentication. Check the mailbox username, password and server access policy; the server may not distinguish them.';
        $diagnostic = TCMAILPRO_Diagnostics::message( 'imap_auth_rejected' );
        assert_mail( $GLOBALS['tcmailpro_test_catalog'][$message] === $diagnostic, 'Diagnostic uses current locale: ' . $requested );
        $stored = array( 'check' => 'fixture@example.test / IMAP', 'status' => 'error', 'details' => 'Stored diagnostic', 'code' => 'imap_auth_rejected' );
        $before = $stored;
        $display = new ReflectionMethod( 'TCMAILPRO_Autocheck', 'display_row' );
        $display->setAccessible( true );
        $row = $display->invoke( null, $stored );
        assert_mail( $before === $stored && $row['details'] === $diagnostic && $row['status'] === __( 'Error', 'taxocommerce-mail-pro' ), 'Existing diagnostics translated without changing stored evidence.' );
        foreach ( array( 'Checking IMAP accounts:', 'The check was interrupted. Check accounts individually; completed results were retained.' ) as $js_label ) {
            assert_mail( ! empty( $GLOBALS['tcmailpro_test_catalog'][$js_label] ), 'JavaScript notice is bundled.' );
        }
    }
    $GLOBALS['tcmailpro_test_locale'] = 'it_IT';
    $GLOBALS['tcmailpro_test_loads'] = array();
    unset( $GLOBALS['tcmailpro_test_catalog'] );
    tcmailpro_load_textdomain();
    assert_mail( array() === $GLOBALS['tcmailpro_test_loads'], 'Unsupported locale does not force another language.' );
    foreach ( array( '.mo', '.l10n.php' ) as $ext ) {
        $official = WP_LANG_DIR . '/plugins/taxocommerce-mail-pro-de_AT' . $ext;
        assert_mail( false !== file_put_contents( $official, 'test language pack marker' ), 'Official pack fixture.' );
        $GLOBALS['tcmailpro_test_locale'] = 'de_AT';
        $GLOBALS['tcmailpro_test_loads'] = array();
        unset( $GLOBALS['tcmailpro_test_catalog'] );
        tcmailpro_load_textdomain();
        assert_mail( array() === $GLOBALS['tcmailpro_test_loads'], 'Installed WordPress language pack has priority: ' . $ext );
        unlink( $official );
    }
    assert_mail( $prior_options === $GLOBALS['tcmailpro_options'], 'Locale selection never changes saved site or account settings.' );
} finally {
    foreach ( glob( WP_LANG_DIR . '/plugins/*' ) ?: array() as $file ) {
        unlink( $file );
    }
    rmdir( WP_LANG_DIR . '/plugins' );
    rmdir( WP_LANG_DIR );
    unset( $GLOBALS['tcmailpro_test_catalog'] );
    $GLOBALS['tcmailpro_test_locale'] = 'en_US';
}
echo "PASS: Mail Pro independent administrator locales, regional fallbacks, official pack priority, translated menus/metadata/diagnostics and POT/PO/MO parity.\n";
