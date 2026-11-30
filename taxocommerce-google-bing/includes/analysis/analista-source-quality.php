<?php
/**
 * Read-only source diagnostics using existing local collection evidence.
 *
 * @package TaxoCommerce_Insights
 */
defined( 'ABSPATH' ) || exit;

/** Probe an optional local integration without scanning its records. */
function taxocommerce_insights_source_table( $suffix ) {
    global $wpdb;
    $out = array( 'state' => 'unavailable', 'complete' => null, 'freshness' => 'unknown', 'period' => array(), 'observed_at' => null, 'live_connection_verified' => false );
    if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
        return $out;
    }
    $table = $wpdb->prefix . $suffix;
    if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $table ) ) {
        $out['state'] = 'failed';
        return $out;
    }
    $previous = $wpdb->suppress_errors( true );
    try {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Probe an optional local integration; no data scan or mutation.
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        $out['state'] = ! empty( $wpdb->last_error ) ? 'failed' : ( $found === $table ? 'present_unverified' : 'unavailable' );
    } catch ( Throwable $error ) {
        $out['state'] = 'failed';
    } finally {
        $wpdb->suppress_errors( $previous );
    }
    return $out;
}

/** Read evidence only, without calling specialist report builders. */
function taxocommerce_insights_sources_build( $days = 28 ) {
    $days = in_array( (int) $days, array( 28, 60, 90 ), true ) ? (int) $days : 28;
    $context = TaxoCommerce_Insights_Data_Quality::capture_context( $days );
    $sources = $context['details'];
    $now = time();
    $gsc = TaxoCommerce_Insights_Data_Quality::local_gsc_window( $days );
    $period = $gsc['period'];
    $sources['search_console'] = array(
        'state' => $gsc['property'] ? 'unverified' : 'unavailable',
        'period' => $period, 'observed_at' => null, 'freshness' => 'unknown', 'complete' => null,
        'property_fingerprint' => $gsc['property'] ? hash( 'sha256', $gsc['property'] ) : null,
        'coverage' => array(), 'live_connection_verified' => false,
    );
    if ( $period && function_exists( 'seo_analista_period_metrics' ) ) {
        $metrics = (array) seo_analista_period_metrics( $gsc['property'], $period['start'], $period['end'] );
        $coverage = TaxoCommerce_Insights_Data_Quality::comparison_coverage( array( 'current' => $metrics ) )['current'];
        $sources['search_console']['coverage'] = $coverage;
        $sources['search_console']['complete'] = $metrics ? $coverage['complete'] : null;
        $sources['search_console']['state'] = $coverage['complete'] ? 'observed' : ( $metrics ? 'partial' : 'unverified' );
        $sources['search_console']['freshness'] = $period['end'] > gmdate( 'Y-m-d', $now ) ? 'invalid'
            : ( strtotime( $period['end'] . ' 23:59:59 UTC' ) < $now - TaxoCommerce_Insights_Data_Quality::MAX_AGE ? 'stale' : 'recent' );
        $sources['search_console']['freshness_basis'] = 'local_period_end';
        if ( 'invalid' === $sources['search_console']['freshness'] ) {
            $sources['search_console']['state'] = 'failed';
            $sources['search_console']['complete'] = null;
        }
    }
    $trend_state = 'unavailable';
    $signals = function_exists( 'seo_google_trends_get_signals' ) ? seo_google_trends_get_signals( 1, true, $trend_state ) : array();
    $sources['trends'] = array(
        'state' => 'observed_sample' === $trend_state ? ( $signals ? 'observed_sample' : 'empty_sample' ) : $trend_state,
        'period' => array(), 'observed_at' => null, 'freshness' => 'unknown', 'complete' => null,
        'sample_rows' => 'observed_sample' === $trend_state ? count( $signals ) : null,
        'sample_limit' => 1, 'requested_period_applies' => false, 'live_connection_verified' => false,
    );
    $previous = function_exists( 'taxocommerce_insights_last_report_export' ) ? taxocommerce_insights_last_report_export( 'competencia', $days ) : array();
    $competitive_states = array();
    foreach ( (array) ( $previous['competitive_data']['sources'] ?? array() ) as $key => $row ) {
        if ( is_array( $row ) ) {
            $competitive_states[$key] = (string) ( $row['status'] ?? 'unverified' );
        }
    }
    $sources['competition'] = array(
        'state' => $competitive_states ? 'stored_report' : 'unverified',
        'period' => array(), 'observed_at' => null, 'freshness' => 'unknown', 'complete' => null,
        'report_generated_at' => $competitive_states ? ( $previous['generated_at'] ?? null ) : null,
        'stored_source_states' => $competitive_states, 'live_connection_verified' => false,
    );
    $sources['suppliers'] = taxocommerce_insights_source_table( 'seo_proveedores_productos' );
    $sources['internal_search'] = taxocommerce_insights_source_table( 'seo_search_log' );
    $sources['suppliers']['requested_period_applies'] = false;
    $ecommerce = $sources['ga4_analyst'];
    $metrics = (array) ( $context['ga4']['metrics'] ?? array() );
    if ( in_array( $ecommerce['state'], array( 'observed', 'partial' ), true ) && 'recent' === $ecommerce['freshness'] ) {
        if ( ! is_numeric( $metrics['purchases'] ?? null ) || ! is_numeric( $metrics['revenue'] ?? null ) ) {
            $ecommerce['state'] = 'partial';
        } elseif ( is_numeric( $metrics['sessions'] ?? null ) && $metrics['sessions'] >= 100 && 0.0 === (float) $metrics['purchases'] && $metrics['revenue'] <= 0 ) {
            $ecommerce['state'] = 'review';
        }
    }
    $ecommerce['metrics'] = $metrics;
    $sources['ecommerce'] = $ecommerce;
    $scheduler = function_exists( 'seo_analista_action_scheduler_health' ) ? seo_analista_action_scheduler_health() : array();
    $available = ! empty( $scheduler['available'] );
    return array(
        'schema' => 1, 'generated_at' => gmdate( 'c', $now ), 'days' => $days,
        'sources' => $sources, 'capture' => $context['capture'],
        'scheduler' => array(
            'state' => $available ? (string) ( $scheduler['state'] ?? 'unknown' ) : 'unavailable',
            'available' => $available, 'overdue' => $available && isset( $scheduler['overdue'] ) ? (int) $scheduler['overdue'] : null,
            'sample_limit' => 50, 'complete' => null,
        ),
    );
}

function taxocommerce_insights_sources_render( array $report ) {
    $labels = array(
        'ga4_analyst' => 'Google Analytics 4 · Analista', 'bing_analyst' => 'Bing Webmaster · Analista',
        'search' => __( 'Search Console · descarga individual', 'taxocommerce-google-bing' ),
        'analytics' => __( 'GA4 · descarga individual', 'taxocommerce-google-bing' ),
        'bing' => __( 'Bing · descarga individual', 'taxocommerce-google-bing' ),
        'chatgpt' => __( 'ChatGPT · atribución GA4', 'taxocommerce-google-bing' ),
        'search_console' => __( 'Search Console · histórico local', 'taxocommerce-google-bing' ),
        'trends' => 'Google Trends', 'competition' => __( 'Competencia', 'taxocommerce-google-bing' ),
        'suppliers' => __( 'Proveedores', 'taxocommerce-google-bing' ),
        'internal_search' => __( 'Búsqueda interna', 'taxocommerce-google-bing' ),
        'ecommerce' => 'GA4 ecommerce',
    );
    $states = array(
        'observed' => __( 'Observado', 'taxocommerce-google-bing' ),
        'observed_sample' => __( 'Muestra observada', 'taxocommerce-google-bing' ),
        'empty_sample' => __( 'Muestra vacía', 'taxocommerce-google-bing' ),
        'partial' => __( 'Parcial', 'taxocommerce-google-bing' ),
        'failed' => __( 'Error', 'taxocommerce-google-bing' ),
        'unavailable' => __( 'No disponible', 'taxocommerce-google-bing' ),
        'unverified' => __( 'Sin verificar', 'taxocommerce-google-bing' ),
        'present_unverified' => __( 'Almacén presente; datos sin verificar', 'taxocommerce-google-bing' ),
        'stored_report' => __( 'Informe guardado', 'taxocommerce-google-bing' ),
        'review' => __( 'Revisar medición', 'taxocommerce-google-bing' ),
    );
    $freshness = array(
        'recent' => __( 'Ventana reciente', 'taxocommerce-google-bing' ),
        'stale' => __( 'Desactualizada', 'taxocommerce-google-bing' ),
        'invalid' => __( 'Fechas incoherentes', 'taxocommerce-google-bing' ),
        'unknown' => __( 'Vigencia no verificada', 'taxocommerce-google-bing' ),
    );
    echo '<section class="seo-analista-section"><h2>' . esc_html__( 'Fuentes y calidad de datos', 'taxocommerce-google-bing' ) . '</h2><p>'
        . esc_html__( 'Evidencia local y descargas anteriores. No es una prueba de conexión en directo; una ventana reciente no garantiza datos completos.', 'taxocommerce-google-bing' ) . '</p>';
    echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Fuente', 'taxocommerce-google-bing' ) . '</th><th>' . esc_html__( 'Estado', 'taxocommerce-google-bing' ) . '</th><th>' . esc_html__( 'Periodo y evidencia', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
    foreach ( $report['sources'] as $key => $row ) {
        $period = (array) ( $row['period'] ?? array() );
        $detail = $period ? $period['start'] . ' / ' . $period['end'] . ' · ' : '';
        $detail .= $freshness[$row['freshness'] ?? 'unknown'] ?? '';
        if ( ! empty( $row['observed_at'] ) ) {
            $detail .= ' · ' . gmdate( 'Y-m-d H:i', $row['observed_at'] ) . ' UTC';
        }
        if ( isset( $row['coverage']['days_available'], $row['coverage']['days_expected'] ) ) {
            $detail .= ' · ' . $row['coverage']['days_available'] . '/' . $row['coverage']['days_expected'] . ' ' . __( 'días', 'taxocommerce-google-bing' );
        }
        if ( isset( $row['sample_rows'] ) ) {
            $detail .= ' · ' . $row['sample_rows'] . '/' . $row['sample_limit'] . ' ' . __( 'filas de la muestra', 'taxocommerce-google-bing' );
        }
        if ( ! empty( $row['report_generated_at'] ) ) {
            $detail .= ' · ' . $row['report_generated_at'];
        }
        if ( ! empty( $report['capture'][$key]['message'] ) ) {
            $detail .= ' · ' . $report['capture'][$key]['message'];
        }
        if ( 'review' === ( $row['state'] ?? '' ) && 'ecommerce' === $key ) {
            $detail .= ' · ' . __( 'Sesiones registradas sin compras ni ingresos; revisar instrumentación antes de interpretar ventas.', 'taxocommerce-google-bing' );
        }
        echo '<tr><td>' . esc_html( $labels[$key] ?? $key ) . '</td><td><strong>' . esc_html( $states[$row['state']] ?? $row['state'] ) . '</strong></td><td>' . esc_html( $detail ) . '</td></tr>';
    }
    echo '</tbody></table><p>' . esc_html__( 'Los recuentos de inventario, búsquedas y competencia se conservan en sus informes específicos y exportaciones. Las pruebas del motor editorial se ejecutan desde Autotest, no al consultar fuentes.', 'taxocommerce-google-bing' ) . '</p>';
    $scheduler = $report['scheduler'];
    echo '<h3>' . esc_html__( 'Frescura operativa · Action Scheduler', 'taxocommerce-google-bing' ) . '</h3><p>';
    if ( $scheduler['available'] && null !== $scheduler['overdue'] ) {
        printf(
            /* translators: 1: observed overdue actions; 2: maximum sample size. */
            esc_html__( 'Acciones vencidas observadas: %1$d (muestra de hasta %2$d). No es el total de la cola.', 'taxocommerce-google-bing' ),
            (int) $scheduler['overdue'],
            (int) $scheduler['sample_limit']
        );
    } else {
        echo esc_html__( 'No se ha podido comprobar la cola.', 'taxocommerce-google-bing' );
    }
    echo '</p></section>';
    if ( function_exists( 'seo_analista_render_bing_settings_form' ) ) {
        seo_analista_render_bing_settings_form();
    }
}
