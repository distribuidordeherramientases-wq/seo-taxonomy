<?php
/**
 * Validate all 5 native gettext MO files after IndexNow locale update.
 * Offline smoke; does not require WordPress, network or DB.
 */
$root = dirname(__DIR__) . '/languages/taxocommerce-google-bing-';
$expected = array(
    'es_ES' => 'Añadir a la cola IndexNow',
    'en_US' => 'Add to IndexNow queue',
    'fr_FR' => 'Ajouter à la file IndexNow',
    'de_DE' => 'Zur IndexNow-Warteschlange hinzufügen',
    'nl_NL' => 'Toevoegen aan IndexNow-wachtrij',
);
$required_connection_translations = array(
    'es_ES' => array( 'Guardar Google', 'Probar Pinterest', 'Conexiones' ),
    'en_US' => array( 'Save Google', 'Test Pinterest', 'Connections' ),
    'fr_FR' => array( 'Enregistrer Google', 'Tester Pinterest', 'Connexions' ),
    'de_DE' => array( 'Google speichern', 'Pinterest testen', 'Verbindungen' ),
    'nl_NL' => array( 'Google opslaan', 'Pinterest testen', 'Verbindingen' ),
);
$required_gsc_translations = array(
    'es_ES' => array( 'Selecciona una propiedad', 'Sincronizar ahora', 'No hay datos para este período.', 'Laboratorio de datos' ),
    'en_US' => array( 'Select a property', 'Synchronize now', 'No data for this period.', 'Data lab' ),
    'fr_FR' => array( 'Sélectionner une propriété', 'Synchroniser maintenant', 'Aucune donnée pour cette période.', 'Laboratoire de données' ),
    'de_DE' => array( 'Property auswählen', 'Jetzt synchronisieren', 'Keine Daten für diesen Zeitraum.', 'Datenlabor' ),
    'nl_NL' => array( 'Selecteer een property', 'Nu synchroniseren', 'Geen gegevens voor deze periode.', 'Datalab' ),
);
$required_demand_translations = array(
    'es_ES' => array( 'Demanda × Catálogo', 'Prioridad por categoría', 'Cobertura observada', 'Exploración de mercado' ),
    'en_US' => array( 'Demand × Catalog', 'Priority by category', 'Observed coverage', 'Market exploration' ),
    'fr_FR' => array( 'Demande × Catalogue', 'Priorité par catégorie', 'Couverture observée', 'Exploration du marché' ),
    'de_DE' => array( 'Nachfrage × Katalog', 'Priorität nach Kategorie', 'Beobachtete Abdeckung', 'Markterkundung' ),
    'nl_NL' => array( 'Vraag × Catalogus', 'Prioriteit per categorie', 'Waargenomen dekking', 'Marktverkenning' ),
);
$required_trends_translations = array(
    'es_ES' => array( 'Configuración del radar guardada.', 'Importación CSV · alternativa manual', 'Señales externas almacenadas', 'Región:', 'Análisis' ),
    'en_US' => array( 'Radar settings saved.', 'CSV import · manual fallback', 'Stored external signals', 'Region:', 'Analysis' ),
    'fr_FR' => array( 'Paramètres du radar enregistrés.', 'Importation CSV · solution manuelle de secours', 'Signaux externes enregistrés', 'Région :', 'Analyse' ),
    'de_DE' => array( 'Radar-Einstellungen gespeichert.', 'CSV-Import · manuelle Alternative', 'Gespeicherte externe Signale', 'Region:', 'Analyse' ),
    'nl_NL' => array( 'Radarinstellingen opgeslagen.', 'CSV-import · handmatig alternatief', 'Opgeslagen externe signalen', 'Regio:', 'Analyse' ),
);
$required_manual_translations = array(
    'es_ES' => array( 'Guía de usuario', 'Manual técnico', 'Abrir Conexiones', '11. Diagnóstico y mantenimiento' ),
    'en_US' => array( 'User Guide', 'Technical Manual', 'Open Connections', '11. Diagnostics and maintenance' ),
    'fr_FR' => array( 'Guide utilisateur', 'Manuel technique', 'Ouvrir Connexions', '11. Diagnostic et maintenance' ),
    'de_DE' => array( 'Benutzerleitfaden', 'Technisches Handbuch', 'Verbindungen öffnen', '11. Diagnose und Wartung' ),
    'nl_NL' => array( 'Gebruikersgids', 'Technische handleiding', 'Verbindingen openen', '11. Diagnose en onderhoud' ),
);
$required_reporting_translations = array(
    'es_ES' => array( 'Plan estratégico integrado: ventas, SEO y visibilidad en IA', 'Analytics no está disponible. Comprueba la conexión antes de interpretar ventas o conversión.', 'No se muestran las claves guardadas. Esta pantalla no efectúa consultas de mercado.' ),
    'en_US' => array( 'Integrated strategic plan: sales, SEO and AI visibility', 'Analytics is unavailable. Check the connection before interpreting sales or conversion.', 'Saved keys are not displayed. This screen does not perform market queries.' ),
    'fr_FR' => array( 'Plan stratégique intégré : ventes, SEO et visibilité dans l\'IA', 'Analytics est indisponible. Vérifiez la connexion avant d\'interpréter les ventes ou la conversion.', 'Les clés enregistrées ne sont pas affichées. Cet écran n\'effectue pas de requêtes de marché.' ),
    'de_DE' => array( 'Integrierter Strategieplan: Verkäufe, SEO und KI-Sichtbarkeit', 'Analytics ist nicht verfügbar. Prüfen Sie die Verbindung, bevor Sie Verkäufe oder Conversion interpretieren.', 'Gespeicherte Schlüssel werden nicht angezeigt. Diese Seite führt keine Marktabfragen aus.' ),
    'nl_NL' => array( 'Geïntegreerd strategisch plan: verkoop, SEO en AI-zichtbaarheid', 'Analytics is niet beschikbaar. Controleer de verbinding voordat je verkopen of conversie interpreteert.', 'Opgeslagen sleutels worden niet weergegeven. Dit scherm voert geen marktquery\'s uit.' ),
);
foreach ($expected as $locale => $translation) {
    $po = file_get_contents($root . $locale . '.po');
    $bytes = file_get_contents($root . $locale . '.mo');
    if (!$bytes || strlen($bytes) < 28 || !$po) {
        fwrite(STDERR, "FAIL missing language $locale\n");
        exit(1);
    }
    $header = unpack('Vmagic/Vrevision/Vcount/Vorig/Vtrans/Vhashsize/Vhash', substr($bytes, 0, 28));
    if (0x950412de !== $header['magic'] || !$header['count'] ||
        $header['orig'] + $header['count'] * 8 > strlen($bytes) ||
        $header['trans'] + $header['count'] * 8 > strlen($bytes)) {
        fwrite(STDERR, "FAIL invalid MO header $locale\n");
        exit(1);
    }
    if ($header['count'] > preg_match_all('/^msgid "/m', $po)) {
        fwrite(STDERR, "FAIL MO has more entries than its PO source $locale\n");
        exit(1);
    }
    $catalog = array();
    for ($i = 0; $i < $header['count']; ++$i) {
        $orig = unpack('Vlength/Voffset', substr($bytes, $header['orig'] + $i * 8, 8));
        $trans = unpack('Vlength/Voffset', substr($bytes, $header['trans'] + $i * 8, 8));
        if ($orig['offset'] + $orig['length'] >= strlen($bytes) ||
            $trans['offset'] + $trans['length'] >= strlen($bytes)) {
            fwrite(STDERR, "FAIL out-of-range MO offset $locale\n");
            exit(1);
        }
        $original = substr($bytes, $orig['offset'], $orig['length']);
        $translated = substr($bytes, $trans['offset'], $trans['length']);
        if ( '' !== $original && '' === str_replace( chr(0), '', $translated ) ) {
            fwrite(STDERR, "FAIL empty compiled translation hides UI label $locale: $original\n");
            exit(1);
        }
        if ( $i > 0 && strcmp( $previous_original, $original ) >= 0 ) {
            fwrite( STDERR, "FAIL unsorted MO originals $locale\n" );
            exit( 1 );
        }
        $previous_original = $original;
        $catalog[$original] = $translated;
    }
    $manual_keys = array( 'User Guide', 'Technical Manual', 'Abrir Connections', '11. Diagnóstico y mantenimiento' );
    foreach ( $manual_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $required_manual_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL manual navigation translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $reporting_keys = array( 'Plan estratégico integrado: ventas, SEO y visibilidad en IA', 'Analytics no está disponible. Comprueba la conexión antes de interpretar ventas o conversión.', 'No se muestran las claves guardadas. Esta pantalla no efectúa consultas de mercado.' );
    foreach ( $reporting_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $required_reporting_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL administrative reporting translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $user_guide_key = 'Configura cada servicio que quieras consultar. Las instrucciones y los enlaces oficiales están junto a los campos de conexión.';
    $user_guide_translations = array(
        'es_ES' => 'Configura cada servicio que quieras consultar. Las instrucciones y los enlaces oficiales están junto a los campos de conexión.',
        'en_US' => 'Configure each service you want to use. Instructions and official links are next to the connection fields.',
        'fr_FR' => 'Configurez chaque service que vous souhaitez consulter. Les instructions et les liens officiels se trouvent à côté des champs de connexion.',
        'de_DE' => 'Konfigurieren Sie jeden Dienst, den Sie nutzen möchten. Anleitungen und offizielle Links stehen neben den Verbindungsfeldern.',
        'nl_NL' => 'Configureer elke dienst die je wilt raadplegen. De instructies en officiële links staan naast de verbindingsvelden.',
    );
    if ( ( $catalog[$user_guide_key] ?? null ) !== $user_guide_translations[$locale] ) {
        fwrite( STDERR, "FAIL user guide translation $locale\n" );
        exit( 1 );
    }
    $navigation_keys = array( 'Alcance y requisitos', 'Resumen', 'Primeros pasos' );
    $navigation_expected = array(
        'es_ES' => array( 'Alcance y requisitos', 'Resumen', 'Primeros pasos' ),
        'en_US' => array( 'Scope and requirements', 'Overview', 'Getting started' ),
        'fr_FR' => array( 'Périmètre et prérequis', 'Vue d’ensemble', 'Premiers pas' ),
        'de_DE' => array( 'Umfang und Voraussetzungen', 'Übersicht', 'Erste Schritte' ),
        'nl_NL' => array( 'Reikwijdte en vereisten', 'Overzicht', 'Aan de slag' ),
    );
    foreach ( $navigation_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $navigation_expected[$locale][$i] ) {
            fwrite( STDERR, "FAIL manual navigation translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $technical_guide_key = 'Conexión autorizada → Descarga solicitada → API del proveedor → Snapshot en options → Visualización / JSON';
    $technical_guide_translations = array(
        'es_ES' => 'Conexión autorizada → Descarga solicitada → API del proveedor → Snapshot en options → Visualización / JSON',
        'en_US' => 'Authorized connection → Requested download → Provider API → Snapshot in options → Display / JSON',
        'fr_FR' => 'Connexion autorisée → Téléchargement demandé → API du fournisseur → Instantané dans les options → Affichage / JSON',
        'de_DE' => 'Autorisierte Verbindung → Angeforderter Download → Anbieter-API → Snapshot in Optionen → Anzeige / JSON',
        'nl_NL' => 'Geautoriseerde verbinding → Aangevraagde download → API van de aanbieder → Momentopname in opties → Weergave / JSON',
    );
    if ( ( $catalog[$technical_guide_key] ?? null ) !== $technical_guide_translations[$locale] ) {
        fwrite( STDERR, "FAIL technical guide translation $locale\n" );
        exit( 1 );
    }
    $diagnostic_keys = array( 'Operación Merchant guardada. Revisa los recuentos y el estado de sincronización.', 'Las escalas 0–100 de gráficos distintos no son directamente comparables.', 'Cobertura parcial basada en consultas visibles hasta completar la sincronización diaria de páginas.' );
    $diagnostic_translations = array(
        'es_ES' => array( 'Operación Merchant guardada. Revisa los recuentos y el estado de sincronización.', 'Las escalas 0–100 de gráficos distintos no son directamente comparables.', 'Cobertura parcial basada en consultas visibles hasta completar la sincronización diaria de páginas.' ),
        'en_US' => array( 'Merchant operation saved. Check the counts and synchronization status.', 'The 0–100 scales of different charts are not directly comparable.', 'Partial coverage based on visible queries until daily page synchronization is complete.' ),
        'fr_FR' => array( 'Opération Merchant enregistrée. Vérifiez les décomptes et l’état de synchronisation.', 'Les échelles de 0 à 100 de graphiques différents ne sont pas directement comparables.', 'Couverture partielle basée sur les requêtes visibles jusqu’à la fin de la synchronisation quotidienne des pages.' ),
        'de_DE' => array( 'Merchant-Vorgang gespeichert. Prüfen Sie die Anzahlen und den Synchronisierungsstatus.', 'Die Skalen von 0 bis 100 verschiedener Diagramme sind nicht direkt vergleichbar.', 'Teilweise Abdeckung anhand sichtbarer Suchanfragen, bis die tägliche Seitensynchronisierung abgeschlossen ist.' ),
        'nl_NL' => array( 'Merchant-bewerking opgeslagen. Controleer de aantallen en de synchronisatiestatus.', 'De schalen van 0 tot 100 van verschillende grafieken zijn niet rechtstreeks vergelijkbaar.', 'Gedeeltelijke dekking op basis van zichtbare zoekopdrachten totdat de dagelijkse paginasynchronisatie is voltooid.' ),
    );
    foreach ( $diagnostic_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $diagnostic_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL provider diagnostic translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $catalog_demand_key = 'Relaciona consultas reales de Search Console con las categorias y productos actuales de WooCommerce.';
    $catalog_demand_translations = array(
        'es_ES' => 'Relaciona consultas reales de Search Console con las categorías y productos actuales de WooCommerce.',
        'en_US' => 'Matches actual Search Console queries with current WooCommerce categories and products.',
        'fr_FR' => 'Associe les requêtes réelles de Search Console aux catégories et produits actuels de WooCommerce.',
        'de_DE' => 'Ordnet tatsächliche Search Console-Suchanfragen den aktuellen Kategorien und Produkten von WooCommerce zu.',
        'nl_NL' => 'Koppelt werkelijke Search Console-zoekopdrachten aan de huidige WooCommerce-categorieën en -producten.',
    );
    if ( ( $catalog[$catalog_demand_key] ?? null ) !== $catalog_demand_translations[$locale] ) {
        fwrite( STDERR, "FAIL catalog demand translation $locale\n" );
        exit( 1 );
    }
    $radar_empty_key = 'Todavía no hay señales almacenadas. Actualiza el radar o importa un CSV de Explore.';
    $radar_empty_translations = array(
        'es_ES' => 'Todavía no hay señales almacenadas. Actualiza el radar o importa un CSV de Explore.',
        'en_US' => 'No signals are stored yet. Update the radar or import an Explore CSV.',
        'fr_FR' => 'Aucun signal n’est encore enregistré. Actualisez le radar ou importez un fichier CSV Explore.',
        'de_DE' => 'Es sind noch keine Signale gespeichert. Aktualisieren Sie den Radar oder importieren Sie eine Explore-CSV-Datei.',
        'nl_NL' => 'Er zijn nog geen signalen opgeslagen. Werk de radar bij of importeer een CSV-bestand uit Explore.',
    );
    if ( ( $catalog[$radar_empty_key] ?? null ) !== $radar_empty_translations[$locale] ) {
        fwrite( STDERR, "FAIL empty radar translation $locale\n" );
        exit( 1 );
    }
    if ( count( $catalog ) < ( 'es_ES' === $locale ? 777 : 779 ) || empty( $catalog['External connections, provider data downloads, and the restored legacy Analysis dashboard.'] ) ) {
        fwrite( STDERR, "FAIL insufficient administrative catalog coverage $locale\n" );
        exit( 1 );
    }
    $trends_keys = array( 'Configuración del radar guardada.', 'Importación CSV · respaldo manual', 'Señales externas almacenadas', 'Región:', 'Analysis' );
    foreach ( $trends_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $required_trends_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL Trends translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $demand_keys = array( 'Demanda × Catalogo', 'Prioridad por categoria', 'Cobertura observada', 'Exploración de mercado' );
    foreach ( $demand_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $required_demand_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL demand reporting translation $locale: $key\n" );
            exit( 1 );
        }
    }
    $gsc_keys = array( 'Selecciona una propiedad', 'Sincronizar ahora', 'No hay datos para este período.', 'Laboratorio de datos' );
    foreach ( $gsc_keys as $i => $key ) {
        if ( ( $catalog[$key] ?? null ) !== $required_gsc_translations[$locale][$i] ) {
            fwrite( STDERR, "FAIL Search Console translation $locale: $key\n" );
            exit( 1 );
        }
    }
    if (($catalog['Añadir a la cola IndexNow'] ?? null) !== $translation ||
        !isset($catalog['Activar IndexNow para avisar a Bing de URL creadas, modificadas o eliminadas. No actives esta opción si otro servicio ya envía estas notificaciones.']) ||
        '' === $catalog['Activar IndexNow para avisar a Bing de URL creadas, modificadas o eliminadas. No actives esta opción si otro servicio ya envía estas notificaciones.'] ||
        empty($catalog['Plan de acción']) ||
        empty($catalog['Estado de proveedores']) ||
        ($catalog['Save Google'] ?? null) !== $required_connection_translations[$locale][0] ||
        ($catalog['Test Pinterest'] ?? null) !== $required_connection_translations[$locale][1] ||
        ($catalog['Connections'] ?? null) !== $required_connection_translations[$locale][2]) {
        fwrite(STDERR, "FAIL wrong IndexNow translation $locale\n");
        exit(1);
    }
}
echo "Insights IndexNow five-language MO catalogs: PASS\n";
