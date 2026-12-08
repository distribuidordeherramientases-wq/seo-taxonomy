<?php
/**
 * Validate the five standalone gettext catalogs for Dependiente.
 *
 * @package TaxoCommerceDependiente
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root = dirname( __DIR__ );

/**
 * Fail with a useful error rather than producing a false green CI result.
 *
 * @param string $message Diagnostic message.
 * @return void
 */
function tcd_i18n_fail( $message ) {
	fwrite( STDERR, 'FAIL Dependiente i18n: ' . $message . PHP_EOL );
	exit( 1 );
}

/**
 * Decode a PO file without depending on a system gettext binary.
 *
 * @param string $path PO or POT file path.
 * @return array<string,string>
 */
function tcd_i18n_parse_po( $path ) {
	$source = file_get_contents( $path );
	if ( false === $source ) {
		tcd_i18n_fail( 'Unable to read ' . $path );
	}
	$catalog = array();
	foreach ( preg_split( '/\R[ \t]*\R/u', $source ) as $block ) {
		$key    = null;
		$fields = array();
		foreach ( preg_split( '/\R/u', $block ) as $line ) {
			if ( preg_match( '/^(msgid|msgstr) (".*")$/u', $line, $match ) ) {
				$key           = $match[1];
				$fields[$key]  = json_decode( $match[2], true );
				if ( ! is_string( $fields[$key] ) ) {
					tcd_i18n_fail( 'Invalid PO field in ' . $path );
				}
			} elseif ( null !== $key && preg_match( '/^(".*")$/u', $line, $match ) ) {
				$part = json_decode( $match[1], true );
				if ( ! is_string( $part ) ) {
					tcd_i18n_fail( 'Invalid PO continuation in ' . $path );
				}
				$fields[$key] .= $part;
			}
		}
		if ( ! isset( $fields['msgid'], $fields['msgstr'] ) ) {
			continue;
		}
		if ( array_key_exists( $fields['msgid'], $catalog ) ) {
			tcd_i18n_fail( 'Duplicate msgid in ' . $path );
		}
		$catalog[ $fields['msgid'] ] = $fields['msgstr'];
	}
	return $catalog;
}

/**
 * Decode a GNU gettext MO file and validate boundaries.
 *
 * @param string $path MO path.
 * @return array<string,string>
 */
function tcd_i18n_parse_mo( $path ) {
	$data = file_get_contents( $path );
	if ( false === $data || strlen( $data ) < 28 ) {
		tcd_i18n_fail( 'Missing or invalid MO: ' . $path );
	}
	$header = unpack( 'Vmagic/Vrevision/Vcount/VoriginalTable/VtranslatedTable/VhashSize/VhashOffset', substr( $data, 0, 28 ) );
	if ( ! is_array( $header ) || 0x950412de !== $header['magic'] ) {
		tcd_i18n_fail( 'Incorrect MO header: ' . $path );
	}
	$catalog = array();
	for ( $index = 0; $index < $header['count']; $index++ ) {
		$originals   = substr( $data, $header['originalTable'] + 8 * $index, 8 );
		$translated  = substr( $data, $header['translatedTable'] + 8 * $index, 8 );
		if ( 8 !== strlen( $originals ) || 8 !== strlen( $translated ) ) {
			tcd_i18n_fail( 'Truncated MO index: ' . $path );
		}
		$original = unpack( 'Vlength/Voffset', $originals );
		$target   = unpack( 'Vlength/Voffset', $translated );
		if ( $original['offset'] + $original['length'] >= strlen( $data ) || $target['offset'] + $target['length'] >= strlen( $data ) ) {
			tcd_i18n_fail( 'MO data out of bounds: ' . $path );
		}
		$id    = substr( $data, $original['offset'], $original['length'] );
		$value = substr( $data, $target['offset'], $target['length'] );
		if ( isset( $catalog[$id] ) ) {
			tcd_i18n_fail( 'Duplicate MO key: ' . $id );
		}
		$catalog[$id] = $value;
	}
	return $catalog;
}

$pot = tcd_i18n_parse_po( $root . '/languages/taxocommerce-dependiente.pot' );
// New administrative messages may be added while translations are maintained.
// The tests below still require every POT key in every PO and compiled MO.
if ( count( $pot ) < 527 ) {
	tcd_i18n_fail( 'Unexpectedly incomplete POT size: ' . count( $pot ) );
}
$required_check_ids = array(
    'El aprendizaje y el mantenimiento continuo pueden consumir bastante CPU y memoria, especialmente en catálogos grandes. En alojamientos compartidos, usa prioridad 1 o 2 y evita ejecutar otros trabajos intensivos al mismo tiempo. La autorregulación local no garantiza respetar el límite global del alojamiento.',
    'Code Check', 'Errors to fix', 'Recommended action:',
    'No tienes permisos para ejecutar Autocheck.',
    'Sin permisos para descargar el autocheck.',
    'Ejecuta el autocheck antes de descargar el JSON.',
    'No se pudo generar el informe JSON.',
    'No tienes permisos para abrir Autocheck.',
    'Descargar resultados (JSON)',
    'Autocheck',
    'Ejecutar Autocheck completo',
    'Fecha de ejecución:',
    'Start / resume continuous training M12',
    'Stop M12 training',
    'Download M12 audit (JSON)',
    'M12 learning diagnostics',
    'Download editor review (CSV)',
    'Download technical incidents (JSON)',
    'Completed with pending corrections',
    'Source groups completed', 'Changes detected', 'Last saved progress',
    'Next eligible batch', 'While this panel is open, it requests the next eligible batch. Background execution uses WP-Cron or the optional process supervisor.',
    'Next scheduled execution', 'No scheduled execution recorded',
    'Scheduled execution overdue', 'Detailed diagnostics are refreshed when the page is reloaded.',
);
foreach ( $required_check_ids as $id ) {
    if ( ! array_key_exists( $id, $pot ) ) {
        tcd_i18n_fail( 'Missing administrative check key: ' . $id );
    }
}
$examples = array(
	'es_ES' => 'Guardar prioridad',
	'en_US' => 'Save priority',
	'fr_FR' => 'Enregistrer la priorité',
	'de_DE' => 'Priorität speichern',
	'nl_NL' => 'Prioriteit opslaan',
);
$required_user_guide = array(
    'es_ES' => '7. Utilizar el buscador en la tienda',
    'en_US' => '7. Using the search on the store',
    'fr_FR' => '7. Utiliser la recherche dans la boutique',
    'de_DE' => '7. Suche im Shop verwenden',
    'nl_NL' => '7. De zoekfunctie in de winkel gebruiken',
);
$required_modern_knowledge = array(
    'es_ES' => 'Conocimiento moderno',
    'en_US' => 'Modern knowledge',
    'fr_FR' => 'Connaissances modernes',
    'de_DE' => 'Modernes Wissen',
    'nl_NL' => 'Moderne kennis',
);
$pot_source = file_get_contents( $root . '/languages/taxocommerce-dependiente.pot' );
if ( false === $pot_source ) {
	tcd_i18n_fail( 'Cannot read gettext template for administration coverage.' );
}
$required_admin_ids = array();
foreach ( preg_split( '/\R[ \t]*\R/u', $pot_source ) as $block ) {
	if ( ! preg_match( '/^#: /m', $block ) || false !== strpos( $block, 'class-tcd-manual.php' ) ) {
		continue;
	}
	$message_id = null;
	$reading_id = false;
	foreach ( preg_split( '/\R/u', $block ) as $line ) {
		if ( 0 === strpos( $line, 'msgid "' ) ) {
			$message_id = json_decode( substr( $line, 6 ), true );
			$reading_id = true;
		} elseif ( $reading_id && 0 === strpos( $line, '"' ) ) {
			$message_id .= json_decode( $line, true );
		} elseif ( $reading_id ) {
			break;
		}
	}
	if ( is_string( $message_id ) && '' !== $message_id ) {
		$required_admin_ids[ $message_id ] = true;
	}
}
if ( count( $required_admin_ids ) < 170 ) {
	tcd_i18n_fail( 'Administration source inventory unexpectedly incomplete.' );
}

$required_manual_labels = array(
	'es_ES' => array( 'Contenido', 'Responsabilidad', 'Versión cargada:', '10. Seguridad, permisos y privacidad' ),
	'en_US' => array( 'Content', 'Responsibility', 'Loaded version:', '10. Security, permissions and privacy' ),
	'fr_FR' => array( 'Contenu', 'Responsabilité', 'Version chargée :', '10. Sécurité, autorisations et confidentialité' ),
	'de_DE' => array( 'Inhalt', 'Verantwortungsbereich', 'Geladene Version:', '10. Sicherheit, Berechtigungen und Datenschutz' ),
	'nl_NL' => array( 'Inhoud', 'Verantwoordelijkheid', 'Geladen versie:', '10. Beveiliging, machtigingen en privacy' ),
);
foreach ( $examples as $locale => $expected_label ) {
	$base = $root . '/languages/taxocommerce-dependiente-' . $locale;
	$po   = tcd_i18n_parse_po( $base . '.po' );
	$mo   = tcd_i18n_parse_mo( $base . '.mo' );
	$pot_ids = array_keys( $pot );
	$po_ids  = array_keys( $po );
	sort( $pot_ids, SORT_STRING );
	sort( $po_ids, SORT_STRING );
	if ( $pot_ids !== $po_ids ) {
		tcd_i18n_fail( 'POT/PO keys differ: ' . $locale );
	}
	$translated = array();
	foreach ( $po as $id => $value ) {
		if ( '' === $value ) {
			tcd_i18n_fail( 'Empty gettext entry in ' . $locale . ': ' . $id );
		}
		$translated[$id] = $value;
	}
	if ( $translated !== $mo ) {
		ksort( $translated, SORT_STRING );
		ksort( $mo, SORT_STRING );
		if ( $translated !== $mo ) {
			tcd_i18n_fail( 'PO/MO mismatch: ' . $locale );
		}
	}
	if ( ! isset( $mo['Guardar prioridad'] ) || $expected_label !== $mo['Guardar prioridad'] || count( $translated ) !== count( $pot ) ) {
		tcd_i18n_fail( 'Admin label missing or insufficient coverage: ' . $locale );
	}
	if ( ( $mo['7. Utilizar el buscador en la tienda'] ?? '' ) !== $required_user_guide[ $locale ] ) {
        tcd_i18n_fail( 'Search guide translation missing: ' . $locale );
    }
	foreach ( array( 'Contenido', 'Responsabilidad', 'Versión cargada:', '10. Seguridad, permisos y privacidad' ) as $index => $manual_id ) {
		if ( ( $mo[ $manual_id ] ?? '' ) !== $required_manual_labels[ $locale ][ $index ] ) {
			tcd_i18n_fail( 'Manual label missing or incorrect: ' . $locale . ': ' . $manual_id );
		}
	}
	foreach ( array_keys( $pot ) as $message_id ) {
		if ( ! isset( $mo[ $message_id ] ) || '' === $mo[ $message_id ] ) {
			tcd_i18n_fail( 'Missing compiled gettext entry in ' . $locale . ': ' . $message_id );
		}
	}
	foreach ( array_keys( $required_admin_ids ) as $admin_id ) {
		if ( ! isset( $po[ $admin_id ] ) || '' === $po[ $admin_id ] || ! isset( $mo[ $admin_id ] ) || $mo[ $admin_id ] !== $po[ $admin_id ] ) {
			tcd_i18n_fail( 'Missing or mismatched administration message in ' . $locale . ': ' . $admin_id );
		}
	}
	if ( ( $mo['Conocimiento moderno'] ?? '' ) !== $required_modern_knowledge[ $locale ] ) {
        tcd_i18n_fail( 'Portable knowledge translation missing: ' . $locale );
    }
	echo 'PASS Dependiente gettext ' . $locale . ': ' . ( count( $translated ) - 1 ) . ' translated entries.' . PHP_EOL;
}
