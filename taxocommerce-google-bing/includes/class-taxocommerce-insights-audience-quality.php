<?php
/**
 * Optional, bounded audience-quality reports using the existing GA4 connection.
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Insights_Audience_Quality {
    const METRICS = array( 'sessions', 'activeUsers', 'newUsers', 'engagedSessions', 'averageSessionDuration', 'userEngagementDuration', 'screenPageViews', 'scrolledUsers', 'ecommercePurchases', 'purchaseRevenue' );
    const GROUPS = array( 'summary' => '', 'sources' => 'sessionSourceMedium', 'countries' => 'country', 'recurrence' => 'newVsReturning' );

    public static function collect( $start, $end ) {
        $result = array( 'available' => false, 'periods' => array(), 'sections' => array() );
        if ( ! function_exists( 'seo_google_analytics_run_report' ) || ! class_exists( 'TaxoCommerce_Insights_Data_Quality', false ) ) {
            return $result;
        }
        try {
            $first = new DateTimeImmutable( $start );
            $last = new DateTimeImmutable( $end );
            if ( $first->format( 'Y-m-d' ) !== $start || $last->format( 'Y-m-d' ) !== $end || $first > $last || $first->diff( $last )->days > 89 ) {
                return $result;
            }
        } catch ( Exception $exception ) {
            return $result;
        }
        $days = $first->diff( $last )->days + 1;
        $result['periods'] = array(
            'current' => array( 'start' => $start, 'end' => $end ),
            'previous' => array( 'start' => $first->modify( '-' . $days . ' days' )->format( 'Y-m-d' ), 'end' => $first->modify( '-1 day' )->format( 'Y-m-d' ) ),
        );
        $identity = is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) )
            ? TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'analytics' ) : 'standalone';
        if ( '' === $identity ) {
            return $result;
        }
        $key = 'tgb_audience_v1_' . hash( 'sha256', get_current_blog_id() . '|' . $identity . '|' . $start . '|' . $end );
        $cached = get_transient( $key );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        $ranges = array();
        foreach ( $result['periods'] as $name => $range ) {
            $ranges[] = array( 'startDate' => $range['start'], 'endDate' => $range['end'], 'name' => $name );
        }
        foreach ( self::GROUPS as $group => $dimension ) {
            $request = array( 'dateRanges' => $ranges, 'metrics' => array_map( static function ( $name ) { return array( 'name' => $name ); }, self::METRICS ), 'limit' => 200 );
            if ( $dimension ) {
                $request['dimensions'] = array( array( 'name' => $dimension ) );
            }
            // GA4 automatically adds dateRange to multi-window responses.
            $response = seo_google_analytics_run_report( $request );
            $result['sections'][ $group ] = self::parse( $response, $dimension );
        }
        $result['available'] = 'ok' === $result['sections']['summary']['state'];
        $result['currency'] = $result['sections']['summary']['currency'];
        if ( 'ok' === $result['sections']['recurrence']['state'] ) {
            foreach ( array( 'current', 'previous' ) as $period ) {
                $summary = &$result['sections']['summary']['rows'][ $period ];
                if ( ! isset( $summary['total'] ) ) {
                    unset( $summary );
                    continue;
                }
                $cohorts = $result['sections']['recurrence']['rows'][ $period ];
                // GA4 user cohorts can overlap; never derive returning users by subtraction.
                $returning = $cohorts['returning']['active_users'] ?? null;
                if ( null === $returning && ! empty( $cohorts ) ) {
                    $returning = 0.0;
                }
                $summary['total']['returning_users'] = $returning;
                $summary['total']['returning_user_pct'] = self::ratio( $returning, $summary['total']['active_users'], 100 );
                unset( $summary );
            }
        }
        set_transient( $key, $result, $result['available'] ? 900 : 300 );
        return $result;
    }

    private static function ratio( $numerator, $denominator, $factor = 1 ) {
        return null !== $numerator && $denominator > 0 ? round( $numerator * $factor / $denominator, 2 ) : null;
    }

    public static function parse( $response, $dimension ) {
        $out = array( 'state' => 'unavailable', 'currency' => '', 'rows' => array( 'current' => array(), 'previous' => array() ) );
        if ( ! is_array( $response ) ) {
            return $out;
        }
        $dimensions = array_column( (array) ( $response['dimensionHeaders'] ?? array() ), 'name' );
        $expected = $dimension ? array( $dimension, 'dateRange' ) : array( 'dateRange' );
        if ( count( $dimensions ) !== count( $expected ) || array_diff( $expected, $dimensions )
            || ! TaxoCommerce_Insights_Data_Quality::ga4_response_valid( $response, self::METRICS, $dimensions ) ) {
            return $out;
        }
        if ( ! TaxoCommerce_Insights_Data_Quality::ga4_complete( $response, 200 ) ) {
            $out['state'] = 'partial';
            return $out;
        }
        $date_index = array_search( 'dateRange', $dimensions, true );
        $group_index = $dimension ? array_search( $dimension, $dimensions, true ) : false;
        foreach ( (array) ( $response['rows'] ?? array() ) as $row ) {
            $period = $row['dimensionValues'][ $date_index ]['value'];
            $label = false === $group_index ? 'total' : $row['dimensionValues'][ $group_index ]['value'];
            if ( ! isset( $out['rows'][ $period ] ) || isset( $out['rows'][ $period ][ $label ] ) ) {
                return array( 'state' => 'unavailable', 'currency' => '', 'rows' => array( 'current' => array(), 'previous' => array() ) );
            }
            $v = array_map( 'floatval', array_column( $row['metricValues'], 'value' ) );
            $out['rows'][ $period ][ $label ] = array(
                'sessions' => $v[0], 'active_users' => $v[1], 'new_users' => $v[2], 'engaged_sessions' => $v[3],
                'average_session_seconds' => $v[0] > 0 ? $v[4] : null,
                'engagement_seconds' => $v[5], 'pageviews' => $v[6], 'scrolled_users' => $v[7],
                'purchases' => $v[8], 'revenue' => $v[9],
                'engagement_rate_pct' => self::ratio( $v[3], $v[0], 100 ),
                'bounce_rate_pct' => $v[0] > 0 ? round( 100 - 100 * $v[3] / $v[0], 2 ) : null,
                'average_engagement_seconds_per_session' => self::ratio( $v[5], $v[0] ),
                'average_engagement_seconds_per_user' => self::ratio( $v[5], $v[1] ),
                'pages_per_session' => self::ratio( $v[6], $v[0] ),
                'sessions_per_user' => self::ratio( $v[0], $v[1] ),
                'purchase_events_per_100_sessions' => self::ratio( $v[8], $v[0], 100 ),
            );
        }
        $currency = (string) ( $response['metadata']['currencyCode'] ?? '' );
        $out['currency'] = preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '';
        $out['state'] = 'ok';
        return $out;
    }

    public static function render( array $quality ) {
        if ( empty( $quality['sections'] ) ) {
            return;
        }
        $labels = array(
            'sessions' => __( 'Sesiones', 'taxocommerce-google-bing' ),
            'active_users' => __( 'Usuarios', 'taxocommerce-google-bing' ),
            'new_users' => __( 'Usuarios nuevos', 'taxocommerce-google-bing' ),
            'returning_users' => __( 'Usuarios recurrentes', 'taxocommerce-google-bing' ),
            'returning_user_pct' => __( 'Recurrencia (%)', 'taxocommerce-google-bing' ),
            'engaged_sessions' => __( 'Sesiones con interacción', 'taxocommerce-google-bing' ),
            'average_session_seconds' => __( 'Duración media de sesión (s)', 'taxocommerce-google-bing' ),
            'average_engagement_seconds_per_session' => __( 'Interacción media por sesión (s)', 'taxocommerce-google-bing' ),
            'average_engagement_seconds_per_user' => __( 'Interacción media por usuario (s)', 'taxocommerce-google-bing' ),
            'engagement_rate_pct' => __( 'Tasa de interacción (%)', 'taxocommerce-google-bing' ),
            'bounce_rate_pct' => __( 'Tasa de rebote (%)', 'taxocommerce-google-bing' ),
            'scrolled_users' => __( 'Usuarios con scroll al 90 %', 'taxocommerce-google-bing' ),
            'pageviews' => __( 'Páginas', 'taxocommerce-google-bing' ),
            'pages_per_session' => __( 'Páginas por sesión', 'taxocommerce-google-bing' ),
            'sessions_per_user' => __( 'Sesiones por usuario', 'taxocommerce-google-bing' ),
            'purchases' => __( 'Compras GA4', 'taxocommerce-google-bing' ),
            'purchase_events_per_100_sessions' => __( 'Compras por 100 sesiones', 'taxocommerce-google-bing' ),
            'revenue' => __( 'Ingresos GA4', 'taxocommerce-google-bing' ),
        );
        $groups = array( 'summary' => __( 'Calidad del tráfico', 'taxocommerce-google-bing' ), 'sources' => __( 'Fuente / medio', 'taxocommerce-google-bing' ), 'countries' => __( 'País', 'taxocommerce-google-bing' ), 'recurrence' => __( 'Usuarios nuevos y recurrentes', 'taxocommerce-google-bing' ) );
        $periods = array( 'current' => __( 'Actual', 'taxocommerce-google-bing' ), 'previous' => __( 'Periodo anterior', 'taxocommerce-google-bing' ) );
        echo '<h3>' . esc_html( $groups['summary'] ) . '</h3>';
        foreach ( $periods as $key => $label ) {
            $range = $quality['periods'][ $key ] ?? array();
            echo '<p>' . esc_html( $label . ': ' . ( $range['start'] ?? '' ) . ' – ' . ( $range['end'] ?? '' ) ) . '</p>';
        }
        echo '<p class="description">' . esc_html__( 'Los usuarios pueden pertenecer a varios grupos. Las compras GA4 no equivalen a pedidos pagados. El scroll mide usuarios con el evento del 90 %; no identifica robots ni acredita lectura.', 'taxocommerce-google-bing' ) . '</p>';
        foreach ( $groups as $group => $heading ) {
            $section = $quality['sections'][ $group ] ?? array();
            echo '<h4>' . esc_html( $heading ) . '</h4>';
            if ( 'ok' !== ( $section['state'] ?? '' ) ) {
                echo '<p>' . esc_html__( 'N/D (GA4 no disponible).', 'taxocommerce-google-bing' ) . '</p>';
                continue;
            }
            $current = $section['rows']['current'] ?? array();
            $previous = $section['rows']['previous'] ?? array();
            $names = array_slice( array_unique( array_merge( array_keys( $current ), array_keys( $previous ) ) ), 0, 20 );
            $columns = $labels;
            if ( 'summary' !== $group ) {
                unset( $columns['returning_users'], $columns['returning_user_pct'] );
            }
            echo '<div class="seo-analista-table-wrap tgb-table-scroll"><table class="widefat striped"><thead><tr><th>' . esc_html( $heading ) . '</th><th>' . esc_html( $periods['current'] ) . '</th><th>' . esc_html( $periods['previous'] ) . '</th></tr></thead><tbody>';
            foreach ( $names as $name ) {
                if ( 'summary' !== $group ) {
                    echo '<tr><th colspan="3">' . esc_html( (string) $name ) . '</th></tr>';
                }
                foreach ( $columns as $metric => $label ) {
                    echo '<tr><td>' . esc_html( $label ) . '</td>';
                    foreach ( array( $current, $previous ) as $rows ) {
                        $value = $rows[ $name ][ $metric ] ?? null;
                        echo '<td>' . esc_html( null === $value ? '—' : number_format_i18n( $value, 2 ) . ( 'revenue' === $metric ? ' ' . ( $section['currency'] ?? '' ) : '' ) ) . '</td>';
                    }
                    echo '</tr>';
                }
            }
            echo '</tbody></table></div>';
        }
    }
}
