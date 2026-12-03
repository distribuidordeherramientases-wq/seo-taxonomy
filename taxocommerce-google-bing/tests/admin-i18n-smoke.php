<?php
/**
 * Ensure compiled administrator gettext strings match each active locale.
 *
 * Run: php tests/admin-i18n-smoke.php
 *
 * @package TaxoCommerceInsights
 */
if ( 'cli' !== PHP_SAPI ) {
    exit;
}

$root = dirname( __DIR__ ) . '/languages/taxocommerce-google-bing-';
$expected = array(
    'es_ES' => array(
        'Etiquetas de cabecera' => 'Etiquetas de cabecera',
        'Indicadores para la acción' => 'Indicadores para la acción',
        'Navegación y salidas' => 'Navegación y salidas',
        'Calidad y coherencia de datos' => 'Calidad y coherencia de datos',
        'Descargar JSON completo' => 'Descargar JSON completo',
        'Comparar con Ojeador PRO' => 'Comparar con Ojeador PRO',
        'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.' => 'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.',
        'Activa la' => 'Activa la',
        'Pulsa' => 'Pulsa',
        'Insights' => 'Insights',
        'La clave se esta leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.' => 'La clave se está leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.',
        'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las APIs externas requieren revisión manual.' => 'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las API externas requieren revisión manual.',
        'Este clúster no tiene hubs primarios españoles publicados y relacionados.' => 'Este clúster no tiene hubs primarios españoles publicados y relacionados.',
        'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en “URIs de redireccionamiento autorizados”.' => 'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en «URIs de redireccionamiento autorizados».',
        'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.' => 'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.',
        'Google settings saved.' => 'Configuración de Google guardada.',
        'Client Secret' => 'Secreto de cliente',
        'Invalid report.' => 'Informe no válido.',
        'Clicks' => 'Clics',
        'Aplicar fechas (sin actualizar)' => 'Aplicar fechas (sin actualizar)',
    ),
    'en_US' => array(
        'Etiquetas de cabecera' => 'Head tags',
        'Indicadores para la acción' => 'Action indicators',
        'Navegación y salidas' => 'Navigation and outbound clicks',
        'Calidad y coherencia de datos' => 'Data quality and consistency',
        'Descargar JSON completo' => 'Download full JSON',
        'Comparar con Ojeador PRO' => 'Compare with Scout PRO',
        'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.' => 'No. The current version presents all eleven Analyst reports within Analysis. The former standalone Market and Executive Reports tabs are no longer part of the active interface.',
        'Activa la' => 'Enable the',
        'Pulsa' => 'Click',
        'Insights' => 'Insights',
        'La clave se esta leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.' => 'The key is being read from SEO_BING_WEBMASTER_API_KEY and is not stored in Analyst.',
        'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las APIs externas requieren revisión manual.' => 'No new regressions were detected among comparable tests. Skipped checks and external APIs require manual review.',
        'Este clúster no tiene hubs primarios españoles publicados y relacionados.' => 'This cluster has no published, associated Spanish primary hubs.',
        'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en “URIs de redireccionamiento autorizados”.' => 'The URI sent by TaxoCommerce SEO does not exactly match the Google Cloud configuration. Copy the URI shown above and register it, character for character, under “Authorized redirect URIs”.',
        'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.' => 'What to do and Action plan are presented together; the remaining reports are available on demand.',
        'Google settings saved.' => 'Google settings saved.',
        'Client Secret' => 'Client Secret',
        'Invalid report.' => 'Invalid report.',
        'Clicks' => 'Clicks',
        'Aplicar fechas (sin actualizar)' => 'Apply dates (without refreshing)',
    ),
    'fr_FR' => array(
        'Etiquetas de cabecera' => 'Balises d’en-tête',
        'Indicadores para la acción' => 'Indicateurs d’action',
        'Navegación y salidas' => 'Navigation et clics sortants',
        'Calidad y coherencia de datos' => 'Qualité et cohérence des données',
        'Descargar JSON completo' => 'Télécharger le JSON complet',
        'Comparar con Ojeador PRO' => 'Comparer avec Scout PRO',
        'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.' => 'Non. La version actuelle présente les onze rapports d’Analyst dans Analysis. Les anciens onglets indépendants Market et Executive Reports ne font plus partie de l’interface active.',
        'Activa la' => 'Activez l’API suivante :',
        'Pulsa' => 'Cliquez sur',
        'Insights' => 'Insights',
        'La clave se esta leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.' => 'La clé est lue depuis SEO_BING_WEBMASTER_API_KEY et n’est pas enregistrée dans Analyst.',
        'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las APIs externas requieren revisión manual.' => 'Aucune nouvelle régression n’a été détectée parmi les tests comparables. Les vérifications ignorées et les API externes nécessitent un examen manuel.',
        'Este clúster no tiene hubs primarios españoles publicados y relacionados.' => 'Ce cluster ne comporte aucun hub principal espagnol publié et associé.',
        'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en “URIs de redireccionamiento autorizados”.' => 'L’URI envoyée par TaxoCommerce SEO ne correspond pas exactement à la configuration de Google Cloud. Copiez l’URI affichée ci-dessus et enregistrez-la, caractère par caractère, dans « URI de redirection autorisés ».',
        'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.' => 'Actions à mener et Plan d’action sont présentés ensemble ; les autres rapports restent disponibles à la demande.',
        'Google settings saved.' => 'Paramètres Google enregistrés.',
        'Client Secret' => 'Secret client',
        'Invalid report.' => 'Rapport non valide.',
        'Clicks' => 'Clics',
        'Aplicar fechas (sin actualizar)' => 'Appliquer les dates (sans actualiser)',
    ),
    'de_DE' => array(
        'Etiquetas de cabecera' => 'Head-Tags',
        'Indicadores para la acción' => 'Handlungsindikatoren',
        'Navegación y salidas' => 'Navigation und ausgehende Klicks',
        'Calidad y coherencia de datos' => 'Datenqualität und -konsistenz',
        'Descargar JSON completo' => 'Vollständige JSON-Datei herunterladen',
        'Comparar con Ojeador PRO' => 'Mit Scout PRO vergleichen',
        'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.' => 'Nein. Die aktuelle Version zeigt alle elf Analyst-Berichte in Analysis. Die früheren eigenständigen Registerkarten Market und Executive Reports gehören nicht mehr zur aktiven Oberfläche.',
        'Activa la' => 'Aktivieren Sie die',
        'Pulsa' => 'Klicken Sie auf',
        'Insights' => 'Insights',
        'La clave se esta leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.' => 'Der Schlüssel wird aus SEO_BING_WEBMASTER_API_KEY gelesen und nicht in Analyst gespeichert.',
        'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las APIs externas requieren revisión manual.' => 'Bei vergleichbaren Tests wurden keine neuen Regressionen festgestellt. Übersprungene Prüfungen und externe APIs müssen manuell überprüft werden.',
        'Este clúster no tiene hubs primarios españoles publicados y relacionados.' => 'Dieser Cluster enthält keine veröffentlichten, zugeordneten spanischen primären Hubs.',
        'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en “URIs de redireccionamiento autorizados”.' => 'Die von TaxoCommerce SEO gesendete URI stimmt nicht genau mit der Google-Cloud-Konfiguration überein. Kopieren Sie die oben angezeigte URI und registrieren Sie sie zeichengetreu unter „Autorisierte Weiterleitungs-URIs“.',
        'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.' => 'Was zu tun ist und Maßnahmenplan werden gemeinsam dargestellt; die übrigen Berichte bleiben auf Anforderung verfügbar.',
        'Google settings saved.' => 'Google-Einstellungen gespeichert.',
        'Client Secret' => 'Client-Geheimnis',
        'Invalid report.' => 'Ungültiger Bericht.',
        'Clicks' => 'Klicks',
        'Aplicar fechas (sin actualizar)' => 'Zeitraum anwenden (ohne Aktualisierung)',
    ),
    'nl_NL' => array(
        'Etiquetas de cabecera' => 'Head-tags',
        'Indicadores para la acción' => 'Actie-indicatoren',
        'Navegación y salidas' => 'Navigatie en uitgaande klikken',
        'Calidad y coherencia de datos' => 'Gegevenskwaliteit en -consistentie',
        'Descargar JSON completo' => 'Volledige JSON downloaden',
        'Comparar con Ojeador PRO' => 'Vergelijken met Scout PRO',
        'No. La versión actual presenta los once informes de Analista dentro de Analysis. Las antiguas pestañas independientes Market y Executive Reports ya no forman parte de la interfaz activa.' => 'Nee. De huidige versie toont alle elf Analyst-rapporten in Analysis. De voormalige afzonderlijke tabbladen Market en Executive Reports maken geen deel meer uit van de actieve interface.',
        'Activa la' => 'Activeer de',
        'Pulsa' => 'Klik op',
        'Insights' => 'Insights',
        'La clave se esta leyendo desde SEO_BING_WEBMASTER_API_KEY y no se guarda en Analista.' => 'De sleutel wordt gelezen uit SEO_BING_WEBMASTER_API_KEY en wordt niet opgeslagen in Analyst.',
        'No se detectan nuevas regresiones entre las pruebas comparables. Las comprobaciones omitidas y las APIs externas requieren revisión manual.' => 'Er zijn geen nieuwe regressies vastgesteld bij vergelijkbare tests. Overgeslagen controles en externe API’s vereisen een handmatige beoordeling.',
        'Este clúster no tiene hubs primarios españoles publicados y relacionados.' => 'Dit cluster heeft geen gepubliceerde, gekoppelde Spaanse primaire hubs.',
        'La URI enviada por TaxoCommerce SEO no coincide exactamente con Google Cloud. Copia la URI mostrada arriba y regístrala, carácter por carácter, en “URIs de redireccionamiento autorizados”.' => 'De URI die TaxoCommerce SEO verzendt, komt niet exact overeen met de Google Cloud-configuratie. Kopieer de hierboven weergegeven URI en registreer deze teken voor teken onder ‘Geautoriseerde omleidings-URI’s’.',
        'Qué hacer y Plan de acción se presentan juntos; el resto de informes sigue bajo demanda.' => 'Wat te doen en Actieplan worden samen weergegeven; de overige rapporten blijven beschikbaar op aanvraag.',
        'Google settings saved.' => 'Google-instellingen opgeslagen.',
        'Client Secret' => 'Clientgeheim',
        'Invalid report.' => 'Ongeldig rapport.',
        'Clicks' => 'Klikken',
        'Aplicar fechas (sin actualizar)' => 'Datums toepassen (zonder bijwerken)',
    ),
);

/**
 * Decode a single GNU gettext MO catalog for the required strings.
 *
 * @param string $mo       Binary catalog.
 * @param array  $required Source strings to read.
 * @return array
 */
function tc_insights_admin_i18n_read( $mo, $required ) {
    if ( strlen( $mo ) < 28 ) {
        throw new RuntimeException( 'Truncated MO catalog.' );
    }
    $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslated', substr( $mo, 0, 20 ) );
    if ( 0x950412de !== $header['magic'] || 0 !== $header['revision'] ) {
        throw new RuntimeException( 'Invalid MO catalog header.' );
    }
    $found = array();
    for ( $i = 0; $i < $header['count']; ++$i ) {
        $o = unpack( 'Vlength/Voffset', substr( $mo, $header['original'] + $i * 8, 8 ) );
        $t = unpack( 'Vlength/Voffset', substr( $mo, $header['translated'] + $i * 8, 8 ) );
        if ( $o['offset'] + $o['length'] > strlen( $mo ) || $t['offset'] + $t['length'] > strlen( $mo ) ) {
            throw new RuntimeException( 'Malformed MO offset.' );
        }
        $id = substr( $mo, $o['offset'], $o['length'] );
        if ( isset( $required[ $id ] ) ) {
            $found[ $id ] = substr( $mo, $t['offset'], $t['length'] );
        }
    }
    return $found;
}

foreach ( $expected as $locale => $strings ) {
    $path = $root . $locale . '.mo';
    $binary = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- CLI regression only.
    if ( false === $binary ) {
        throw new RuntimeException( 'Missing MO catalog for ' . $locale );
    }
    $catalog_header = unpack( 'Vmagic/Vrevision/Vcount', substr( $binary, 0, 12 ) );
    if ( 896 !== $catalog_header['count'] ) {
        throw new RuntimeException( 'Incomplete Insights catalog: ' . $locale );
    }
    $actual = tc_insights_admin_i18n_read( $binary, $strings );
    foreach ( $strings as $source => $translation ) {
        if ( ! isset( $actual[ $source ] ) || $actual[ $source ] !== $translation ) {
            throw new RuntimeException( 'Incorrect administrative translation for ' . $locale . ': ' . $source );
        }
    }
    echo $locale . ': Insights administration strings match compiled MO.' . PHP_EOL;
}
