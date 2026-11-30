<?php
/**
 * Stored market signals and own search visibility remain independent.
 */
defined( 'ABSPATH' ) || exit;

function taxocommerce_insights_trend_number( $value, $allow_negative = false ) {
    return is_numeric( $value ) && is_finite( (float) $value ) && ( $allow_negative || (float) $value >= 0 ) ? (float) $value : null;
}

/** Keep provenance and units of each stored signal instead of merging scores. */
function taxocommerce_insights_trend_market_row( array $row ) {
    $provider = sanitize_key( $row['provider'] ?? '' );
    $type = sanitize_key( $row['result_type'] ?? '' );
    $query = sanitize_text_field( $row['query_text'] ?? '' );
    if ( '' === $query ) {
        return null;
    }
    $meta = function_exists( 'seo_google_trends_meta_decode' ) ? seo_google_trends_meta_decode( $row['signal_meta'] ?? '' ) : array();
    $value = taxocommerce_insights_trend_number( $row['trend_value'] ?? null );
    $metric = 'unspecified';
    $breakout = ! empty( $row['is_breakout'] );
    $extra = array();
    if ( 'public_autocomplete' === $provider || 'suggestion' === $type ) {
        $metric = 'discovery_only';
        $value = null;
        $breakout = false;
        $extra['entity_type'] = sanitize_text_field( $meta['type'] ?? '' );
        $extra['topic_id'] = sanitize_text_field( $meta['mid'] ?? '' );
    } elseif ( 'trending_now_rss' === $provider || 'trending_now' === $type ) {
        $metric = 'approximate_searches';
        $value = taxocommerce_insights_trend_number( $meta['traffic'] ?? $value );
        // RSS parser stores zero when an estimate is missing.
        if ( 0.0 === $value ) {
            $value = null;
        }
        $extra['traffic_label'] = sanitize_text_field( $meta['traffic_label'] ?? '' );
    } elseif ( 'public_explore' === $provider && 'interest' === $type ) {
        $anchor = sanitize_text_field( $meta['anchor'] ?? '' );
        $anchor_average = taxocommerce_insights_trend_number( $meta['anchor_avg'] ?? null );
        $metric = '' !== $anchor && null !== $anchor_average && $anchor_average > 0 ? 'relative_interest_vs_anchor' : 'relative_interest_without_valid_anchor';
        $value = 'relative_interest_vs_anchor' === $metric ? taxocommerce_insights_trend_number( $meta['anchor_index'] ?? $value ) : null;
        $extra = array(
            'anchor' => '' !== $anchor ? $anchor : null,
            'anchor_average' => $anchor_average,
            'average_interest' => taxocommerce_insights_trend_number( $meta['average'] ?? null ),
            'interest_change_pct' => null,
            'recent_average' => taxocommerce_insights_trend_number( $meta['recent'] ?? null ),
            'previous_average' => taxocommerce_insights_trend_number( $meta['previous'] ?? null ),
            'points' => taxocommerce_insights_trend_number( $meta['points'] ?? null ),
            'comparison_basis' => 'stored_relative_series_summaries',
        );
        // The acquisition code uses up to eight points per window. Its
        // fallback for short series or a zero previous average is not a
        // measured percentage change. Keep stored measurements, not that
        // fallback. Do not imply exact dates for the point windows.
        $points = $extra['points'];
        $window = min( 8, max( 2, (int) floor( ( $points ?? 0 ) / 4 ) ) );
        if ( $points >= 2 * $window && null !== $extra['recent_average'] && $extra['previous_average'] > 0 ) {
            $extra['interest_change_pct'] = ( $extra['recent_average'] - $extra['previous_average'] ) / $extra['previous_average'] * 100;
        }
        if ( empty( $extra['points'] ) ) {
            $extra['interest_change_pct'] = null;
            $extra['average_interest'] = null;
            $value = null;
        }
    } elseif ( in_array( $provider, array( 'public_explore', 'csv' ), true ) && 'rising' === $type ) {
        $metric = 'related_growth_pct';
        // Breakout is a qualitative source label; stored 5000 may be a floor.
        // The CSV importer cannot distinguish a missing value from zero.
        $value = $breakout || ( 'csv' === $provider && 0.0 === $value ) ? null : $value;
    } elseif ( in_array( $provider, array( 'public_explore', 'csv' ), true ) && 'top' === $type ) {
        $metric = 'related_interest_index';
        if ( 'csv' === $provider && 0.0 === $value ) {
            $value = null;
        }
    } else {
        // An unknown provider/type has no demonstrated unit.
        $value = null;
    }
    return array(
        'query' => $query, 'provider' => $provider, 'result_type' => $type,
        'seed' => sanitize_text_field( $row['seed'] ?? '' ),
        'geo' => sanitize_text_field( $row['geo'] ?? '' ),
        'source_timeframe' => sanitize_text_field( $row['timeframe'] ?? '' ),
        'observed_at' => ! empty( $row['observed_at'] ) ? sanitize_text_field( $row['observed_at'] ) : null,
        'observation_basis' => 'csv' === $provider ? 'import_timestamp_not_market_date' : 'stored_source_timestamp',
        'imported_at' => ! empty( $row['imported_at'] ) ? sanitize_text_field( $row['imported_at'] ) : null,
        'source_note' => sanitize_text_field( $row['source_note'] ?? '' ),
        'metric' => $metric, 'value' => $value, 'breakout' => $breakout,
        'details' => $extra,
    );
}

function taxocommerce_insights_trends_market_snapshot( $limit = 100, $filter = null ) {
    $limit = max( 1, min( 100, absint( $limit ) ) );
    $state = 'unavailable';
    $stored = function_exists( 'seo_google_trends_get_signals' ) ? seo_google_trends_get_signals( 500, true, $state ) : array();
    $market = array();
    $groups = array();
    $providers = array();
    foreach ( $stored as $row ) {
        if ( ! is_array( $row ) ) {
            continue;
        }
        $item = taxocommerce_insights_trend_market_row( $row );
        if ( null === $item ) {
            continue;
        }
        $key = $item['provider'];
        $providers[$key] = ( $providers[$key] ?? 0 ) + 1;
        // Round robin over provider/type groups in the bounded local sample
        // so a large radar batch does not hide every other source present.
        if ( is_callable( $filter ) && ! call_user_func( $filter, $item ) ) {
            continue;
        }
        $group = $key . '|' . $item['result_type'];
        $groups[$group][] = $item;
    }
    for ( $index = 0; count( $market ) < $limit; ++$index ) {
        $added = false;
        foreach ( $groups as $group ) {
            if ( isset( $group[$index] ) ) {
                $market[] = $group[$index];
                $added = true;
                if ( $limit === count( $market ) ) {
                    break;
                }
            }
        }
        if ( ! $added ) {
            break;
        }
    }
    return array(
            'state' => $state,
            'read_at' => gmdate( 'c' ),
            'sample_rows' => 'observed_sample' === $state ? count( $stored ) : null,
            'provider_rows_in_sample' => $providers,
            'read_limit' => 500, 'export_limit' => $limit,
            'exported' => count( $market ),
            'selection' => 'provider_type_round_robin_from_bounded_radar_first_sample',
            'requested_gsc_period_applies' => false,
            'freshness_verified' => false,
            'items' => $market,
            'scope_filtered' => is_callable( $filter ),
    );
}

function taxocommerce_insights_trends_build( $days ) {
    $market = taxocommerce_insights_trends_market_snapshot();
    $data = function_exists( 'seo_analista_get_data' ) ? seo_analista_get_data( $days, true, false ) : array();
    $coverage = taxocommerce_insights_search_coverage( $data );
    $accel = ! empty( $coverage['comparable'] ) && function_exists( 'seo_analista_search_acceleration' )
        ? seo_analista_search_acceleration( $days, 60, $data, true ) : array();
    return array(
        'kind' => 'trend_evidence',
        'period_days' => absint( $days ),
        'period' => (array) ( $data['period'] ?? array() ),
        'gsc_ready' => ! empty( $data['ready'] ),
        'property_fingerprint' => $data['property_fingerprint'] ?? null,
        'gsc_property_coverage' => $coverage,
        'scope' => array(
            'query_limit_per_period' => 10000,
            'query_rows_current' => ! empty( $data['ready'] ) ? count( (array) ( $data['queries'] ?? array() ) ) : null,
            'query_rows_previous' => ! empty( $data['ready'] ) ? count( (array) ( $data['previous_queries'] ?? array() ) ) : null,
            'acceleration_limit' => 60,
            'minimum_current_impressions' => 5,
            'previous_impressions_must_be_positive' => true,
            'query_sample_exhaustive' => false,
        ),
        'market' => $market,
        'own_search' => array(
            'state' => empty( $coverage['comparable'] ) ? 'not_comparable' : ( function_exists( 'seo_analista_search_acceleration' ) ? 'observed_sample' : 'unavailable' ),
            'items' => $accel,
        ),
    );
}

function taxocommerce_insights_trends_metric_labels() {
    return array(
        'discovery_only' => __( 'Descubrimiento sin medición de demanda', 'taxocommerce-google-bing' ),
        'approximate_searches' => __( 'Búsquedas aproximadas', 'taxocommerce-google-bing' ),
        'relative_interest_vs_anchor' => __( 'Interés relativo frente a referencia', 'taxocommerce-google-bing' ),
        'relative_interest_without_valid_anchor' => __( 'Interés sin referencia válida', 'taxocommerce-google-bing' ),
        'related_growth_pct' => __( 'Variación relacionada (%)', 'taxocommerce-google-bing' ),
        'related_interest_index' => __( 'Índice de interés relacionado', 'taxocommerce-google-bing' ),
        'unspecified' => __( 'Unidad no verificada', 'taxocommerce-google-bing' ),
    );
}

function taxocommerce_insights_trends_render( array $report ) {
    $number = 'taxocommerce_insights_content_number';
    $market = $report['market'];
    echo '<p>' . esc_html__( 'Señales externas almacenadas, con unidades y fechas de cada fuente. No se descargan datos ni se confirma su vigencia al generar este informe. El periodo seleccionado se aplica solo a Search Console.', 'taxocommerce-google-bing' ) . '</p>';
    if ( 'observed_sample' !== $market['state'] ) {
        echo '<p>' . esc_html__( 'No se ha podido leer la fuente local de tendencias.', 'taxocommerce-google-bing' ) . '</p>';
    }
    echo '<p>' . esc_html__( 'Registros recuperados / exportados', 'taxocommerce-google-bing' ) . ': ' . esc_html( $number( $market['sample_rows'] ) . ' / ' . $number( $market['exported'] ) ) . '</p>';
    $labels = taxocommerce_insights_trends_metric_labels();
    $rows = array();
    foreach ( $market['items'] as $item ) {
        $rows[] = array( $item['query'], $item['provider'], $item['seed'], $item['geo'], $item['source_timeframe'], ( 'import_timestamp_not_market_date' === $item['observation_basis'] ? __( 'Importación:', 'taxocommerce-google-bing' ) . ' ' : '' ) . ( $item['observed_at'] ?? '—' ), $labels[$item['metric']], $item['breakout'] ? 'Breakout' : $number( $item['value'], 2 ), $item['details']['anchor'] ?? '—' );
    }
    taxocommerce_insights_search_table( __( 'Señales externas', 'taxocommerce-google-bing' ), array( __( 'Consulta', 'taxocommerce-google-bing' ), __( 'Proveedor', 'taxocommerce-google-bing' ), __( 'Semilla', 'taxocommerce-google-bing' ), __( 'Mercado', 'taxocommerce-google-bing' ), __( 'Periodo de origen', 'taxocommerce-google-bing' ), __( 'Fecha de observación', 'taxocommerce-google-bing' ), __( 'Métrica', 'taxocommerce-google-bing' ), __( 'Valor', 'taxocommerce-google-bing' ), __( 'Referencia', 'taxocommerce-google-bing' ) ), $rows );
    echo '<p>' . esc_html__( 'La aceleración de Search Console mide visibilidad de la propia web, no crecimiento del mercado. Solo se comparan consultas con base anterior positiva observada y ventanas completas y equivalentes.', 'taxocommerce-google-bing' ) . '</p>';
    $period = $report['period'];
    if ( ! empty( $period['date_from'] ) ) {
        echo '<p>' . esc_html( ( $period['date_from'] ?? '—' ) . ' / ' . ( $period['date_to'] ?? '—' ) . ' · ' . ( $period['previous_date_from'] ?? '—' ) . ' / ' . ( $period['previous_date_to'] ?? '—' ) ) . '</p>';
    }
    if ( 'observed_sample' !== $report['own_search']['state'] ) {
        echo '<p>' . esc_html__( 'Aceleraciones no evaluables para este periodo.', 'taxocommerce-google-bing' ) . '</p>';
        return;
    }
    $rows = array();
    foreach ( $report['own_search']['items'] as $item ) {
        $rows[] = array( $item['query'], $number( $item['impressions'] ), $number( $item['previous_impressions'] ), $number( $item['delta_impressions'] ), $number( $item['raw_growth'], 1 ) . '%', $number( $item['position'], 1 ), $number( $item['previous_position'], 1 ), $number( $item['position_gain'], 1 ) );
    }
    taxocommerce_insights_search_table( __( 'Aceleraciones observadas de Search Console', 'taxocommerce-google-bing' ), array( __( 'Consulta', 'taxocommerce-google-bing' ), __( 'Impresiones actuales', 'taxocommerce-google-bing' ), __( 'Impresiones anteriores', 'taxocommerce-google-bing' ), __( 'Diferencia', 'taxocommerce-google-bing' ), __( 'Variación relativa', 'taxocommerce-google-bing' ), __( 'Posición actual', 'taxocommerce-google-bing' ), __( 'Posición anterior', 'taxocommerce-google-bing' ), __( 'Mejora de posición', 'taxocommerce-google-bing' ) ), $rows );
}
