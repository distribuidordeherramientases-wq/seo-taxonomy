<?php
/**
 * Optional local supplier inventory evidence. No feed refresh or writes.
 *
 * @package TaxoCommerce_Insights
 */
defined( 'ABSPATH' ) || exit;

/** A failed or missing count must never become a measured zero. */
function taxocommerce_insights_supplier_count( $value ) {
    return is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 ? (int) $value : null;
}

/** Supplier DATETIME fields are recorded in the WordPress local timezone. */
function taxocommerce_insights_supplier_date( $value, $now, DateTimeZone $timezone ) {
    $value = is_string( $value ) && '' !== $value ? $value : null;
    $result = array( 'value' => $value, 'state' => 'not_observed', 'age_seconds' => null );
    if ( null === $value || '0000-00-00 00:00:00' === $value ) {
        $result['value'] = null;
        return $result;
    }
    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value ) ) {
        $result['state'] = 'invalid';
        return $result;
    }
    $date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, $timezone );
    if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
        $result['state'] = 'invalid';
        return $result;
    }
    $age = $now - $date->getTimestamp();
    $result['state'] = $age < 0 ? 'future' : 'observed';
    $result['age_seconds'] = $age < 0 ? null : $age;
    return $result;
}

/** Read the existing optional table once for totals and once for detail. */
function taxocommerce_insights_supplier_collect( $limit = 100 ) {
    global $wpdb;
    $limit = max( 5, min( 100, absint( $limit ) ) );
    $now = time();
    $result = array(
        'kind' => 'supplier_inventory_snapshot',
        'read_at' => gmdate( 'c', $now ),
        'source' => 'local_supplier_catalog',
        'scope' => array(
            'table_state' => 'unavailable',
            'totals_state' => 'unavailable',
            'detail_state' => 'unavailable',
            'detail_limit' => $limit,
            'detail_rows' => null,
            'detail_complete' => null,
            'detail_truncated' => null,
            'requested_period_applies' => false,
            'record_timezone' => null,
            'read_consistency' => 'independent_local_aggregates',
        ),
        'state' => 'unavailable',
        'summary' => array( 'total' => null, 'providers' => null, 'linked_rows' => null, 'providers_with_alerts_in_sample' => null ),
        'thresholds' => array( 'import_age_seconds' => 7 * DAY_IN_SECONDS, 'pending_ratio' => 0.5 ),
        'rows' => array(),
    );
    if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) ) {
        return $result;
    }
    $table = $wpdb->prefix . 'seo_proveedores_productos';
    // The prefix is supplied by WordPress; no request value is a table identifier.
    if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) {
        $result['state'] = $result['scope']['table_state'] = 'failed';
        return $result;
    }
    $previous_suppression = $wpdb->suppress_errors( true );
    try {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Probe an optional local integration; a missing table is normal.
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        if ( ! empty( $wpdb->last_error ) ) {
            $result['state'] = $result['scope']['table_state'] = 'failed';
            return $result;
        }
        if ( $found !== $table ) {
            return $result;
        }
        $result['scope']['table_state'] = 'observed';
        $table = esc_sql( $table );
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated WordPress prefix and fixed table name; supports WordPress 5.8 without %i.
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only aggregate of the existing local integration. Do not cache live inventory behind the supplier's own data.
        $totals = $wpdb->get_row( "SELECT COUNT(*) total, COUNT(DISTINCT proveedor) providers, COUNT(CASE WHEN object_id>0 THEN 1 END) linked FROM {$table}", ARRAY_A );
        $totals_ok = is_array( $totals ) && empty( $wpdb->last_error );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL; only the validated identifier is interpolated and the row limit is bound.
        $sql = $wpdb->prepare(
            "SELECT proveedor,
                COUNT(*) total,
                COUNT(CASE WHEN object_id>0 THEN 1 END) linked,
                COUNT(CASE WHEN estado_seleccion='descartado' THEN 1 END) discarded,
                COUNT(CASE WHEN estado_seleccion='pendiente' THEN 1 END) pending,
                COUNT(CASE WHEN ultimo_error_sync IS NOT NULL AND ultimo_error_sync<>'' THEN 1 END) errors,
                COUNT(CASE WHEN stock_estado IN ('instock','in_stock','disponible') OR stock_cantidad>0 THEN 1 END) with_stock,
                MAX(ultima_importacion) last_import,
                MAX(ultima_sincronizacion) last_sync
             FROM {$table}
             GROUP BY proveedor ORDER BY total DESC, proveedor ASC LIMIT %d",
            $limit
        );
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; read the current optional inventory, never modify it.
        $rows = $wpdb->get_results( $sql, ARRAY_A );
        $detail_ok = is_array( $rows ) && empty( $wpdb->last_error );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    } finally {
        $wpdb->suppress_errors( $previous_suppression );
    }
    if ( $totals_ok ) {
        foreach ( array( 'total' => 'total', 'providers' => 'providers', 'linked_rows' => 'linked' ) as $name => $field ) {
            $result['summary'][ $name ] = taxocommerce_insights_supplier_count( $totals[ $field ] ?? null );
            if ( null === $result['summary'][ $name ] ) {
                $totals_ok = false;
            }
        }
    }
    $result['scope']['totals_state'] = $totals_ok ? 'observed' : 'failed';
    $result['scope']['detail_state'] = $detail_ok ? 'observed' : 'failed';
    $result['state'] = $totals_ok && $detail_ok ? 'observed' : ( $totals_ok || $detail_ok ? 'partial' : 'failed' );
    if ( ! $detail_ok ) {
        return $result;
    }
    $timezone = wp_timezone();
    $result['scope']['record_timezone'] = $timezone->getName();
    $alerts = 0;
    foreach ( $rows as $row ) {
        $item = array( 'proveedor' => (string) ( $row['proveedor'] ?? '' ) );
        foreach ( array( 'total', 'linked', 'discarded', 'pending', 'errors', 'with_stock' ) as $name ) {
            $item[ $name ] = taxocommerce_insights_supplier_count( $row[ $name ] ?? null );
        }
        $import = taxocommerce_insights_supplier_date( $row['last_import'] ?? null, $now, $timezone );
        $sync = taxocommerce_insights_supplier_date( $row['last_sync'] ?? null, $now, $timezone );
        $item['last_import'] = $import['value'];
        $item['last_sync'] = $sync['value'];
        $item['import_observation'] = $import;
        $item['sync_observation'] = $sync;
        $item['pending_ratio'] = $item['total'] > 0 && null !== $item['pending'] ? $item['pending'] / $item['total'] : null;
        $item['signals'] = array();
        if ( $item['errors'] > 0 ) {
            $item['signals'][] = 'sync_error_rows';
        }
        if ( $import['age_seconds'] > $result['thresholds']['import_age_seconds'] ) {
            $item['signals'][] = 'import_older_than_threshold';
        }
        if ( $item['pending_ratio'] > $result['thresholds']['pending_ratio'] ) {
            $item['signals'][] = 'pending_above_threshold';
        }
        if ( $item['signals'] ) {
            ++$alerts;
        }
        $result['rows'][] = $item;
    }
    $count = count( $result['rows'] );
    $result['scope']['detail_rows'] = $count;
    $result['summary']['providers_with_alerts_in_sample'] = $alerts;
    if ( $totals_ok ) {
        $result['scope']['detail_truncated'] = $result['summary']['providers'] > $count;
        // Separate SQL statements can observe concurrent changes. A count
        // mismatch must not be advertised as complete coverage.
        $result['scope']['detail_complete'] = $result['summary']['providers'] === $count;
    }
    return $result;
}

function taxocommerce_insights_supplier_build( $days ) {
    $report = taxocommerce_insights_supplier_collect( 100 );
    $report['requested_period_days'] = absint( $days );
    return $report;
}

/** Shared labels for the old warning adapter and the evidence-only report. */
function taxocommerce_insights_supplier_signal_labels( array $row ) {
    $labels = array(
        // translators: %s: number of supplier records with sync errors.
        'sync_error_rows' => sprintf( __( '%s errores de sincronización', 'taxocommerce-google-bing' ), number_format_i18n( (int) $row['errors'] ) ),
        'import_older_than_threshold' => __( 'importación sin actualizar > 7 días', 'taxocommerce-google-bing' ),
        'pending_above_threshold' => __( 'más del 50% pendiente de revisar', 'taxocommerce-google-bing' ),
    );
    return array_values( array_intersect_key( $labels, array_flip( $row['signals'] ) ) );
}

function taxocommerce_insights_supplier_render( array $report ) {
    $number = 'taxocommerce_insights_content_number';
    $scope = $report['scope'];
    $summary = $report['summary'];
    $states = array(
        'observed' => __( 'Observado', 'taxocommerce-google-bing' ),
        'partial' => __( 'Parcial', 'taxocommerce-google-bing' ),
        'failed' => __( 'Error de lectura', 'taxocommerce-google-bing' ),
        'unavailable' => __( 'No disponible', 'taxocommerce-google-bing' ),
        'not_observed' => __( 'Sin fecha registrada', 'taxocommerce-google-bing' ),
        'invalid' => __( 'Fecha no válida', 'taxocommerce-google-bing' ),
        'future' => __( 'Fecha futura', 'taxocommerce-google-bing' ),
    );
    echo '<p>' . esc_html__( 'Inventario local actual de proveedores, no un histórico del periodo seleccionado. La fuente es opcional y no se actualiza al generar el informe.', 'taxocommerce-google-bing' ) . '</p>';
    echo '<p>' . esc_html__( 'Estado de lectura', 'taxocommerce-google-bing' ) . ': ' . esc_html( $states[ $report['state'] ] ) . ' · ' . esc_html( $report['read_at'] ) . '</p>';
    taxocommerce_insights_search_table( __( 'Estado de proveedores', 'taxocommerce-google-bing' ), array( __( 'Indicador', 'taxocommerce-google-bing' ), __( 'Valor', 'taxocommerce-google-bing' ) ), array(
        array( __( 'Proveedores en el inventario', 'taxocommerce-google-bing' ), $number( $summary['providers'] ) ),
        array( __( 'Registros', 'taxocommerce-google-bing' ), $number( $summary['total'] ) ),
        array( __( 'Registros con ID vinculado', 'taxocommerce-google-bing' ), $number( $summary['linked_rows'] ) ),
        array( __( 'Proveedores con avisos en la muestra', 'taxocommerce-google-bing' ), $number( $summary['providers_with_alerts_in_sample'] ) ),
        array( __( 'Proveedores mostrados', 'taxocommerce-google-bing' ), $number( $scope['detail_rows'] ) . ' / ' . $number( $scope['detail_limit'] ) ),
        array( __( 'Lectura de totales', 'taxocommerce-google-bing' ), $states[ $scope['totals_state'] ] ),
        array( __( 'Lectura del detalle', 'taxocommerce-google-bing' ), $states[ $scope['detail_state'] ] ),
    ) );
    if ( 'unavailable' === $report['state'] ) {
        echo '<p>' . esc_html__( 'No hay una fuente local de proveedores disponible. No implica que la tienda tenga cero proveedores.', 'taxocommerce-google-bing' ) . '</p>';
        return;
    }
    if ( true !== $scope['detail_complete'] ) {
        echo '<p>' . esc_html__( 'El detalle no acredita una cobertura completa del inventario.', 'taxocommerce-google-bing' ) . '</p>';
    }
    echo '<p>' . esc_html__( 'Los ID vinculados no confirman productos publicados. El stock procede de registros de proveedor y no demuestra existencias actuales. Las últimas fechas corresponden a registros individuales, no a la finalización correcta de un feed completo.', 'taxocommerce-google-bing' ) . '</p>';
    $rows = array();
    foreach ( $report['rows'] as $row ) {
        $import = $row['import_observation'];
        $sync = $row['sync_observation'];
        $format_date = static function ( $observation ) use ( $states ) {
            return ( $observation['value'] ?? '—' ) . ( 'observed' === $observation['state'] ? '' : ' · ' . $states[ $observation['state'] ] );
        };
        $rows[] = array(
            $row['proveedor'], $number( $row['total'] ), $number( $row['linked'] ),
            $number( $row['pending'] ), $number( $row['discarded'] ), $number( $row['errors'] ),
            $number( $row['with_stock'] ), $format_date( $import ), $format_date( $sync ),
            implode( ' · ', taxocommerce_insights_supplier_signal_labels( $row ) ),
        );
    }
    taxocommerce_insights_search_table( __( 'Detalle del inventario registrado', 'taxocommerce-google-bing' ), array(
        __( 'Proveedor', 'taxocommerce-google-bing' ), __( 'Total', 'taxocommerce-google-bing' ), __( 'Vinculados', 'taxocommerce-google-bing' ),
        __( 'Pendientes', 'taxocommerce-google-bing' ), __( 'Descartados', 'taxocommerce-google-bing' ), __( 'Errores', 'taxocommerce-google-bing' ),
        __( 'Indicación de stock', 'taxocommerce-google-bing' ), __( 'Última importación registrada', 'taxocommerce-google-bing' ),
        __( 'Última sincronización registrada', 'taxocommerce-google-bing' ), __( 'Avisos orientativos', 'taxocommerce-google-bing' ),
    ), $rows );
}
