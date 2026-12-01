<?php
/** Independent Social gettext and administration rendering checks. */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}
function determine_locale() { return $GLOBALS['social_test_locale']; }
function sanitize_file_name( $value ) { return preg_replace( '/[^a-zA-Z0-9_-]/', '', $value ); }
function is_textdomain_loaded( $domain ) { return 'taxocommerce-social' === $domain && isset( $GLOBALS['social_test_catalog'] ); }
function get_file_data( $file, $headers, $context = '' ) {
    $source = file_get_contents( $file );
    $result = array();
    foreach ( $headers as $key => $header ) {
        $result[$key] = preg_match( '/^\s*\*\s*' . preg_quote( $header, '/' ) . ':\s*(.*?)\s*$/m', $source, $match ) ? $match[1] : '';
    }
    return $result;
}
function get_plugin_data( $file, $markup = true, $translate = true ) {
    social_assert( false === $markup && true === $translate, 'Header requests translated metadata without markup.' );
    $data = get_file_data( $file, array( 'Name' => 'Plugin Name', 'Version' => 'Version', 'Description' => 'Description' ) );
    $data['Description'] = __( $data['Description'], 'taxocommerce-social' );
    return $data;
}
function esc_url_raw( $value, $protocols = array() ) { return $value; }

function tcsocial_test_read_po( $file ) {
    $source = file_get_contents( $file );
    social_assert( is_string( $source ), 'Readable gettext: ' . $file );
    $quoted = '"(?:[^"\x5c]|\x5c.)*"';
    $field = '(' . $quoted . '(?:\n' . $quoted . ')*)';
    preg_match_all( '/^msgid ' . $field . '\nmsgstr ' . $field . '$/m', $source, $rows, PREG_SET_ORDER );
    $decode = static function ( $field ) {
        $result = '';
        foreach ( explode( "\n", $field ) as $fragment ) {
            $value = json_decode( $fragment, true );
            social_assert( is_string( $value ), 'Valid quoted gettext field.' );
            $result .= $value;
        }
        return $result;
    };
    $map = array();
    foreach ( $rows as $row ) {
        $id = $decode( $row[1] );
        social_assert( ! array_key_exists( $id, $map ), 'Unique gettext key.' );
        $map[$id] = $decode( $row[2] );
    }
    social_assert( count( $map ) >= 406 && count( $map ) === preg_match_all( '/^msgid /m', $source ), 'All singular catalog keys parsed.' );
    return $map;
}

function tcsocial_test_read_mo( $file ) {
    $raw = file_get_contents( $file );
    social_assert( is_string( $raw ) && strlen( $raw ) >= 28, 'Readable MO: ' . $file );
    $hdr = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation', $raw );
    social_assert( 0x950412de === $hdr['magic'] && 0 === $hdr['revision'] &&
        $hdr['original'] >= 28 &&
        $hdr['translation'] >= $hdr['original'] + 8 * $hdr['count'] &&
        $hdr['translation'] + 8 * $hdr['count'] <= strlen( $raw ), 'MO header and bounds.' );
    $map = array();
    for ( $i = 0; $i < $hdr['count']; ++$i ) {
        $id = unpack( 'Vlength/Voffset', $raw, $hdr['original'] + 8 * $i );
        $value = unpack( 'Vlength/Voffset', $raw, $hdr['translation'] + 8 * $i );
        social_assert( $id['offset'] + $id['length'] < strlen( $raw ) &&
            $value['offset'] + $value['length'] < strlen( $raw ) &&
            "\0" === $raw[$id['offset'] + $id['length']] &&
            "\0" === $raw[$value['offset'] + $value['length']], 'MO string boundaries.' );
        $key = substr( $raw, $id['offset'], $id['length'] );
        social_assert( ! array_key_exists( $key, $map ), 'Unique MO key.' );
        $map[$key] = substr( $raw, $value['offset'], $value['length'] );
    }
    return $map;
}

function load_textdomain( $domain, $file, $locale = null ) {
    social_assert( 'taxocommerce-social' === $domain && determine_locale() === $locale, 'Load under the real request locale.' );
    $GLOBALS['social_test_loads'][] = array( $file, $locale );
    $GLOBALS['social_test_catalog'] = tcsocial_test_read_mo( $file );
    return true;
}

$catalog_root = dirname( __DIR__ ) . '/languages/taxocommerce-social';
$pot = tcsocial_test_read_po( $catalog_root . '.pot' );
$labels = array( 'Version', 'Last updated', 'Version history and improvements', 'Official plugin page', 'Nueva fecha y hora', 'Guardar cambios', 'Publicado', 'Pausada', 'Autocheck de TaxoCommerce Social' );
$expected = array(
    'es_ES' => array( 'Versión', 'Última actualización', 'Historial de versiones y mejoras', 'Página oficial del plugin', 'Nueva fecha y hora', 'Guardar cambios', 'Publicado', 'Pausada', 'Autocheck de TaxoCommerce Social' ),
    'en_US' => array( 'Version', 'Last updated', 'Version history and improvements', 'Official plugin page', 'New date and time', 'Save changes', 'Published', 'Paused', 'TaxoCommerce Social Autocheck' ),
    'fr_FR' => array( 'Version', 'Dernière mise à jour', 'Historique des versions et améliorations', 'Page officielle de l’extension', 'Nouvelle date et heure', 'Enregistrer les modifications', 'Publié', 'En pause', 'Autocontrôle de TaxoCommerce Social' ),
    'de_DE' => array( 'Version', 'Zuletzt aktualisiert', 'Versionsverlauf und Verbesserungen', 'Offizielle Plugin-Seite', 'Neues Datum und neue Uhrzeit', 'Änderungen speichern', 'Veröffentlicht', 'Pausiert', 'TaxoCommerce Social – Selbstprüfung' ),
    'nl_NL' => array( 'Versie', 'Laatst bijgewerkt', 'Versiegeschiedenis en verbeteringen', 'Officiële pluginpagina', 'Nieuwe datum en tijd', 'Wijzigingen opslaan', 'Gepubliceerd', 'Gepauzeerd', 'TaxoCommerce Social-zelfcontrole' ),
);
foreach ( $expected as $locale => $values ) {
    $po = tcsocial_test_read_po( $catalog_root . '-' . $locale . '.po' );
    $mo = tcsocial_test_read_mo( $catalog_root . '-' . $locale . '.mo' );
    social_assert( ! array_diff_key( $po, $pot ) && ! array_diff_key( $pot, $po ), 'POT/PO key parity: ' . $locale );
    ksort( $po, SORT_STRING );
    ksort( $mo, SORT_STRING );
    social_assert( $po === $mo && ! in_array( '', $po, true ), 'PO/MO value parity: ' . $locale );
    foreach ( $labels as $index => $id ) {
        social_assert( $values[$index] === ( $mo[$id] ?? null ), 'Correct language for ' . $id . ': ' . $locale );
    }
}
$fixture = sys_get_temp_dir() . '/tcsocial-i18n-' . bin2hex( random_bytes( 8 ) );
social_assert( mkdir( $fixture, 0700 ) && mkdir( $fixture . '/plugins', 0700 ), 'Isolated language directory.' );
define( 'WP_LANG_DIR', $fixture );
$variants = array( 'es_ES' => 'es_ES', 'es_MX' => 'es_ES', 'en_US' => 'en_US', 'en_GB' => 'en_US', 'fr_FR' => 'fr_FR', 'fr_CA' => 'fr_FR', 'de_DE' => 'de_DE', 'de_AT' => 'de_DE', 'de_DE_formal' => 'de_DE', 'nl_NL' => 'nl_NL', 'nl_BE' => 'nl_NL' );
social_assert( in_array( 'tcsocial_load_textdomain', $GLOBALS['social_hooks']['init'], true ), 'Real loader registered at init.' );
try {
    foreach ( $variants as $requested => $bundled ) {
        $GLOBALS['social_test_locale'] = $requested;
        $GLOBALS['social_test_loads'] = array();
        unset( $GLOBALS['social_test_catalog'] );
        tcsocial_load_textdomain();
        tcsocial_load_textdomain();
        social_assert( array( array( $catalog_root . '-' . $bundled . '.mo', $requested ) ) === $GLOBALS['social_test_loads'], 'Exact or regional catalog loaded once: ' . $requested );
        foreach ( $labels as $index => $id ) {
            social_assert( $expected[$bundled][$index] === __( $id, 'taxocommerce-social' ), 'Correct locale: ' . $requested . ' ' . $id );
        }
        $_GET['page'] = 'taxocommerce-social';
        ob_start();
        foreach ( $GLOBALS['social_hooks']['admin_notices'] as $callback ) {
            $callback();
        }
        $header = ob_get_clean();
        unset( $_GET['page'] );
        social_assert( 1 === substr_count( $header, '<header class="tc-family-hero">' ), 'One plugin header.' );
        social_assert( false !== strpos( $header, esc_html( $expected[$bundled][0] . ' ' . TAXOCOMMERCE_SOCIAL_VERSION ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][1] . ':' ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][2] ) ) &&
            false !== strpos( $header, esc_html( $expected[$bundled][3] ) ), 'Header uses current locale: ' . $requested );
        $description = 'Social network connections, publishing templates and calendar for the TaxoCommerce family.';
        $translated = __( $description, 'taxocommerce-social' );
        social_assert( ( 'en_US' === $bundled || $translated !== $description ) && false !== strpos( $header, esc_html( $translated ) ), 'Localized description: ' . $requested );
        ob_start();
        TCSocial_Auto_Test::render();
        $check = ob_get_clean();
        social_assert( false !== strpos( $check, esc_html( $expected[$bundled][8] ) ) &&
            false !== strpos( $check, esc_html( __( 'Ejecutar Autocheck', 'taxocommerce-social' ) ) ) &&
            false !== strpos( $check, esc_html( __( 'No existen resultados todavía. Pulsa Ejecutar Autocheck.', 'taxocommerce-social' ) ) ), 'Real Autocheck screen translated: ' . $requested );

        // Render the complete user manual and index, not only individual translations.
        $GLOBALS['social_manual_lookups'] = array();
        ob_start();
        tcsocial_manual_render();
        $manual = ob_get_clean();
        $lookups = $GLOBALS['social_manual_lookups'];
        unset( $GLOBALS['social_manual_lookups'] );
        $boundary = strpos( $manual, '<section class="seo-social-card" id="tcsocial-manual-tech"' );
        social_assert( false !== $boundary, 'Technical manual remains available.' );
        $user_manual = substr( $manual, 0, $boundary );
        $titles = array( 'es_ES' => 'Manual de usuario', 'en_US' => 'User manual', 'fr_FR' => 'Manuel utilisateur', 'de_DE' => 'Benutzerhandbuch', 'nl_NL' => 'Gebruikershandleiding' );
        social_assert( false !== strpos( $user_manual, '<h1 id="tcsocial-user-heading">' . esc_html( $titles[$bundled] ) . '</h1>' ), 'User manual title rendered in selected language: ' . $requested );
        social_assert( 108 === count( $lookups ), 'All 107 index/user manual nodes and index aria-label call gettext.' );
        foreach ( $lookups as $id ) {
            social_assert( array_key_exists( $id, $GLOBALS['social_test_catalog'] ), 'Manual gettext key available: ' . $requested . ' ' . $id );
            $value = $GLOBALS['social_test_catalog'][$id];
            if ( 'Documentación de TaxoCommerce Social · v%s' === $id ) {
                $value = sprintf( $value, TAXOCOMMERCE_SOCIAL_VERSION );
            }
            $rendered = false !== strpos( $value, '<' ) ? wp_kses_post( $value ) : esc_html( $value );
            social_assert( false !== strpos( $user_manual, $rendered ), 'Translated manual content rendered: ' . $requested . ' ' . $id );
            preg_match_all( '~<code>(.*?)</code>~s', $id, $source_codes );
            preg_match_all( '~<code>(.*?)</code>~s', $value, $translated_codes );
            social_assert( $source_codes[1] === $translated_codes[1], 'Preserved literal technical tokens: ' . $requested );
            preg_match_all( '~href="([^"]+)"~', $id, $source_links );
            preg_match_all( '~href="([^"]+)"~', $value, $translated_links );
            social_assert( $source_links[1] === $translated_links[1], 'Preserved internal manual links: ' . $requested );
        }
        foreach ( array( 'start', 'connections', 'templates', 'calendar', 'csv', 'results' ) as $section ) {
            social_assert( false !== strpos( $user_manual, 'id="tcsocial-user-' . $section . '"' ) &&
                false !== strpos( $user_manual, 'href="#tcsocial-user-' . $section . '"' ), 'Every user chapter and index anchor preserved.' );
        }
        foreach ( array( '{titulo}', '{extracto}', '{fecha}', '{url}', '{sitio}', '{autor}', '{tipo}', '{categorias}', '{imagen}', 'manage_options', 'contenido_id', 'fecha_hora', 'accion=cancelar' ) as $token ) {
            social_assert( false !== strpos( $user_manual, '<code>' . $token . '</code>' ), 'Untranslated operational identifier: ' . $token );
        }
        social_assert( false !== strpos( $user_manual, '22 ' ) && false === strpos( $user_manual, '16 comprobaciones' ), 'Current Autocheck count is documented.' );

    }
    $GLOBALS['social_test_locale'] = 'it_IT';
    unset( $GLOBALS['social_test_catalog'] );
    $GLOBALS['social_test_loads'] = array();
    tcsocial_load_textdomain();
    social_assert( array() === $GLOBALS['social_test_loads'], 'Unsupported locale not forced into another language.' );
    foreach ( array( '.mo', '.l10n.php' ) as $ext ) {
        $path = WP_LANG_DIR . '/plugins/taxocommerce-social-de_AT' . $ext;
        social_assert( false !== file_put_contents( $path, 'official pack fixture' ), 'Official pack marker.' );
        $GLOBALS['social_test_locale'] = 'de_AT';
        tcsocial_load_textdomain();
        social_assert( array() === $GLOBALS['social_test_loads'], 'Installed official pack has priority.' );
        unlink( $path );
    }
    social_assert( 0 === $GLOBALS['social_remote_calls'] && 0 === $GLOBALS['social_writes'], 'Localization and diagnostics display have no remote calls or writes.' );
} finally {
    foreach ( glob( WP_LANG_DIR . '/plugins/*' ) ?: array() as $file ) {
        unlink( $file );
    }
    rmdir( WP_LANG_DIR . '/plugins' );
    rmdir( WP_LANG_DIR );
    unset( $GLOBALS['social_test_catalog'] );
}
echo "PASS: Social real locale loader, header, Autocheck and complete user manual rendering with all POT/PO/MO values.\n";
