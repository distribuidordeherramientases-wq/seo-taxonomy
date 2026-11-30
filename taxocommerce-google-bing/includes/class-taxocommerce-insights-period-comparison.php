<?php
/**
 * Read-only multi-period comparisons. No provider, database or cache calls.
 *
 * @package TaxoCommerce_Google_Bing
 */
defined( 'ABSPATH' ) || exit;

/** Strict calendar date, independent of DST. */
function taxocommerce_insights_history_date( $value ) {
    if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
        return null;
    }
    $date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value, new DateTimeZone( 'UTC' ) );
    return $date && $date->format( 'Y-m-d' ) === $value ? $date : null;
}

/** Never convert missing observations to zero. */
function taxocommerce_insights_history_value( $value, $kind ) {
    if ( ! is_numeric( $value ) || ! is_finite( (float) $value ) || $value < 0 || ( 'position' === $kind && $value <= 0 ) ) {
        return null;
    }
    return (float) $value;
}

/** Compare current to an observed prior value; ratios and ranks use differences. */
function taxocommerce_insights_history_delta( $current, $prior, $kind ) {
    if ( null === $current || null === $prior ) {
        return null;
    }
    return array(
        'absolute_change' => round( $current - $prior, 4 ),
        'percent_change'  => in_array( $kind, array( 'total', 'period_count' ), true ) && $prior > 0
            ? round( 100 * ( $current - $prior ) / $prior, 2 ) : null,
        'previous_zero'   => 0.0 === (float) $prior,
    );
}

/**
 * Input: consecutive closed periods with flattened measured metrics.
 * Output: chronological series, current versus each past block, and simple
 * mean of previous comparable blocks (at least two), with explicit coverage.
 * Calendar-month totals use per-day rates; unique period users remain counts.
 */
function taxocommerce_insights_history_compare( array $periods, array $definitions, $normalize_totals = false ) {
    if ( count( $periods ) < 2 || count( $periods ) > 8 ) {
        return array();
    }
    $ordered = array();
    foreach ( $periods as $period ) {
        $from = taxocommerce_insights_history_date( $period['date_from'] ?? null );
        $to = taxocommerce_insights_history_date( $period['date_to'] ?? null );
        if ( ! $from || ! $to || $to < $from || isset( $ordered[ $period['date_from'] ] ) ) {
            return array();
        }
        $days = (int) $from->diff( $to )->days + 1;
        if ( $days !== (int) ( $period['days'] ?? 0 ) || $days > 366 ) {
            return array();
        }
        $ordered[ $period['date_from'] ] = array(
            'date_from' => $from->format( 'Y-m-d' ),
            'date_to' => $to->format( 'Y-m-d' ),
            'days' => $days,
            'metrics' => (array) ( $period['metrics'] ?? array() ),
        );
    }
    ksort( $ordered, SORT_STRING );
    $ordered = array_values( $ordered );
    $last_end = null;
    foreach ( $ordered as $period ) {
        if ( $last_end && $last_end->modify( '+1 day' )->format( 'Y-m-d' ) !== $period['date_from'] ) {
            return array();
        }
        $last_end = taxocommerce_insights_history_date( $period['date_to'] );
    }
    $out = array(
        'schema' => 1,
        'period_order' => 'oldest_to_newest',
        'periods' => array(),
        'metrics' => array(),
    );
    foreach ( $ordered as $period ) {
        $out['periods'][] = array_intersect_key( $period, array_flip( array( 'date_from', 'date_to', 'days' ) ) );
    }
    foreach ( $definitions as $key => $kind ) {
        if ( ! in_array( $kind, array( 'total', 'period_count', 'percent', 'position' ), true ) ) {
            continue;
        }
        $per_day = $normalize_totals && 'total' === $kind;
        $points = array();
        $comparison_values = array();
        foreach ( $ordered as $period ) {
            $value = taxocommerce_insights_history_value( $period['metrics'][ $key ] ?? null, $kind );
            $comparable = null === $value ? null : ( $per_day ? $value / $period['days'] : $value );
            $comparison_values[] = $comparable;
            $points[] = array(
                'value' => $value,
                'comparison_value' => null === $comparable ? null : round( $comparable, 4 ),
                'current_vs_period' => null,
            );
        }
        $current = array_pop( $comparison_values );
        $previous_values = array();
        foreach ( $comparison_values as $index => $value ) {
            $points[ $index ]['current_vs_period'] = taxocommerce_insights_history_delta( $current, $value, $kind );
            if ( null !== $value ) {
                $previous_values[] = $value;
            }
        }
        $used = count( $previous_values );
        $mean = $used >= 2 ? array_sum( $previous_values ) / $used : null;
        $out['metrics'][ $key ] = array(
            'kind' => $kind,
            'comparison_basis' => $per_day ? 'per_day' : 'period',
            'observations' => $points,
            'previous_mean' => array(
                'value' => null === $mean ? null : round( $mean, 4 ),
                'periods_used' => $used,
                'periods_expected' => count( $comparison_values ),
                'current_vs_mean' => taxocommerce_insights_history_delta( $current, $mean, $kind ),
            ),
        );
    }
    return $out;
}

function taxocommerce_insights_history_format( $value, $kind, $per_day = false ) {
    if ( null === $value ) {
        return __( 'No disponible', 'taxocommerce-google-bing' );
    }
    $decimals = $per_day || in_array( $kind, array( 'percent', 'position' ), true ) || floor( (float) $value ) !== (float) $value ? 2 : 0;
    return number_format_i18n( $value, $decimals ) . ( 'percent' === $kind ? ' %' : '' );
}

function taxocommerce_insights_history_format_delta( $change, $kind, $per_day ) {
    if ( ! is_array( $change ) ) {
        return __( 'No disponible', 'taxocommerce-google-bing' );
    }
    if ( null !== $change['percent_change'] ) {
        return ( $change['percent_change'] > 0 ? '+' : '' ) . number_format_i18n( $change['percent_change'], 1 ) . ' %';
    }
    $delta = $change['absolute_change'];
    $suffix = 'percent' === $kind ? ' pp' : ( $per_day ? ' / ' . __( 'día', 'taxocommerce-google-bing' ) : '' );
    return ( $delta > 0 ? '+' : '' ) . number_format_i18n( $delta, 2 ) . $suffix;
}

/** Native HTML bars and an accessible table; no scripts or chart dependency. */
function taxocommerce_insights_history_render( array $history, array $labels ) {
    if ( empty( $history['periods'] ) || empty( $history['metrics'] ) ) {
        return;
    }
    $periods = $history['periods'];
    $last = count( $periods ) - 1;
    echo '<section class="seo-analista-section"><h3>' . esc_html__( 'Comparativa histórica por bloques', 'taxocommerce-google-bing' ) . '</h3>';
    echo '<p>' . esc_html__( 'Barras por indicador: escala propia para cada fila. Actual frente a cada bloque anterior y media de los bloques anteriores disponibles (mínimo dos). En meses, los totales comparables se normalizan por día. La media del CTR o de la posición es la media simple de los bloques, no una media ponderada. Una posición menor es mejor. No disponible no significa cero.', 'taxocommerce-google-bing' ) . '</p>';
    echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Indicador', 'taxocommerce-google-bing' ) . '</th>';
    foreach ( $periods as $index => $period ) {
        echo '<th scope="col">' . esc_html( $period['date_from'] . ' / ' . $period['date_to'] ) . '<br><small>' . esc_html( ( $index === $last ? __( 'Actual', 'taxocommerce-google-bing' ) . ' · ' : '' ) . $period['days'] . ' ' . __( 'días', 'taxocommerce-google-bing' ) ) . '</small></th>';
    }
    echo '<th scope="col">' . esc_html__( 'Media anterior', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
    foreach ( $history['metrics'] as $key => $metric ) {
        $label = $labels[ $key ] ?? $key;
        $kind = $metric['kind'];
        $per_day = 'per_day' === $metric['comparison_basis'];
        $max = 1.0;
        foreach ( $metric['observations'] as $point ) {
            if ( null !== $point['comparison_value'] ) {
                $max = max( $max, $point['comparison_value'] );
            }
        }
        echo '<tr><th scope="row">' . esc_html( $label ) . '</th>';
        foreach ( $metric['observations'] as $index => $point ) {
            $formatted = taxocommerce_insights_history_format( $point['value'], $kind );
            echo '<td><strong>' . esc_html( $formatted ) . '</strong>';
            if ( null !== $point['comparison_value'] ) {
                $bar_label = $label . ' · ' . $periods[ $index ]['date_from'] . ' · ' . taxocommerce_insights_history_format( $point['comparison_value'], $kind, $per_day );
                echo '<br><meter min="0" max="' . esc_attr( (string) $max ) . '" value="' . esc_attr( (string) $point['comparison_value'] ) . '" aria-label="' . esc_attr( $bar_label ) . '" style="width:100%;min-width:60px"></meter>';
                if ( $per_day ) {
                    echo '<br><small>' . esc_html( taxocommerce_insights_history_format( $point['comparison_value'], $kind, true ) . ' / ' . __( 'día', 'taxocommerce-google-bing' ) ) . '</small>';
                }
            }
            if ( $index !== $last ) {
                echo '<br><small>' . esc_html( __( 'Actual frente a este bloque:', 'taxocommerce-google-bing' ) . ' ' . taxocommerce_insights_history_format_delta( $point['current_vs_period'], $kind, $per_day ) ) . '</small>';
            }
            echo '</td>';
        }
        $mean = $metric['previous_mean'];
        echo '<td><strong>' . esc_html( taxocommerce_insights_history_format( $mean['value'], $kind, $per_day ) . ( $per_day && null !== $mean['value'] ? ' / ' . __( 'día', 'taxocommerce-google-bing' ) : '' ) ) . '</strong>';
        echo '<br><small>' . esc_html( $mean['periods_used'] . '/' . $mean['periods_expected'] . ' ' . __( 'bloques anteriores disponibles', 'taxocommerce-google-bing' ) ) . '</small>';
        echo '<br><small>' . esc_html( __( 'Actual frente a la media:', 'taxocommerce-google-bing' ) . ' ' . taxocommerce_insights_history_format_delta( $mean['current_vs_mean'], $kind, $per_day ) ) . '</small></td></tr>';
    }
    echo '</tbody></table></div></section>';
}
