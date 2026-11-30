<?php
/**
 * ChatGPT-attributed website traffic, based on the existing GA4 connection.
 *
 * ChatGPT Search does not publish organic query, impression or click-through
 * reports to website owners. This is referral attribution, not a Search API.
 *
 * @package TaxoCommerce_Google_Bing
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-taxocommerce-insights-period-comparison.php';

final class TaxoCommerce_Insights_ChatGPT_Search {
    const STORE = 'tgb_chatgpt_search_snapshots_v1';

    public static function register() {
        add_action( 'admin_post_tgb_chatgpt_refresh', array( __CLASS__, 'refresh' ) );
        add_action( 'admin_post_tgb_chatgpt_export', array( __CLASS__, 'export_json' ) );
    }

    public static function periods() {
        // A conservative three-day delay avoids mixing partially processed dates.
        $end = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-3 days' );
        $start = $end->modify( '-27 days' );
        return array(
            'start'          => $start->format( 'Y-m-d' ),
            'end'            => $end->format( 'Y-m-d' ),
            'previous_start' => $start->modify( '-28 days' )->format( 'Y-m-d' ),
            'previous_end'   => $start->modify( '-1 day' )->format( 'Y-m-d' ),
        );
    }

    public static function snapshots() {
        $stored = get_option( self::STORE, array() );
        return is_array( $stored ) ? $stored : array();
    }

    public static function latest() {
        $stored = self::snapshots();
        return empty( $stored ) ? null : end( $stored );
    }

    /** Return only a saved report attributable to the current GA4 property. */
    public static function analysis_snapshot() {
        $signature = TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'chatgpt' );
        if ( '' === $signature ) return null;
        foreach ( array_reverse( self::snapshots(), true ) as $report ) {
            if ( ! is_array( $report ) || ! hash_equals( $signature, (string) ( $report['connection_signature'] ?? '' ) ) ) continue;
            unset( $report['connection_signature'] );
            return $report;
        }
        return null;
    }

    private static function ga4_filter() {
        // Session-scoped attribution only. Do not guess anonymous/direct sources.
        return array(
            'filter' => array(
                'fieldName'    => 'sessionSource',
                'inListFilter' => array(
                    'values' => array( 'chatgpt.com', 'chat.openai.com' ),
                ),
            ),
        );
    }

    private static function request( $from, $to, $landing_pages = false ) {
        $request = array(
            'dateRanges'       => array( array( 'startDate' => $from, 'endDate' => $to ) ),
            'dimensionFilter'  => self::ga4_filter(),
            'metrics'          => array(
                array( 'name' => 'sessions' ),
                array( 'name' => 'totalUsers' ),
                array( 'name' => 'engagedSessions' ),
                array( 'name' => 'screenPageViews' ),
            ),
            'limit'            => $landing_pages ? 100 : 1,
            'keepEmptyRows'    => false,
        );
        if ( $landing_pages ) {
            $request['dimensions'] = array( array( 'name' => 'landingPagePlusQueryString' ) );
            $request['orderBys'] = array( array( 'metric' => array( 'metricName' => 'sessions' ), 'desc' => true ) );
        }
        return TaxoCommerce_Google_Bing_Google_Service::analytics_run_report( $request );
    }

    private static function metrics( $response ) {
        $row = isset( $response['rows'][0]['metricValues'] ) ? $response['rows'][0]['metricValues'] : array();
        $values = array();
        foreach ( array( 'sessions', 'users', 'engaged_sessions', 'pageviews' ) as $index => $name ) {
            $values[ $name ] = isset( $row[ $index ]['value'] ) ? max( 0, (int) $row[ $index ]['value'] ) : 0;
        }
        return $values;
    }

    private static function landing_pages( $response ) {
        $pages = array();
        foreach ( (array) ( $response['rows'] ?? array() ) as $row ) {
            $raw = (string) ( $row['dimensionValues'][0]['value'] ?? '' );
            $path = strtok( $raw, '?#' );
            if ( ! is_string( $path ) || '' === $path || '/' !== substr( $path, 0, 1 ) ) {
                continue;
            }
            // Strip query parameters, fragments, and untrusted control characters.
            $path = sanitize_text_field( $path );
            if ( '' === $path || strlen( $path ) > 512 ) {
                continue;
            }
            $pages[ $path ] = ( $pages[ $path ] ?? 0 ) + max( 0, (int) ( $row['metricValues'][0]['value'] ?? 0 ) );
        }
        arsort( $pages, SORT_NUMERIC );
        return array_slice( $pages, 0, 25, true );
    }

    public static function fetch() {
        $period = self::periods();
        $current = self::request( $period['start'], $period['end'] );
        if ( is_wp_error( $current ) ) {
            return $current;
        }
        $previous = self::request( $period['previous_start'], $period['previous_end'] );
        if ( is_wp_error( $previous ) ) {
            return $previous;
        }
        $landing = self::request( $period['start'], $period['end'], true );
        if ( is_wp_error( $landing ) ) {
            return $landing;
        }
        return array(
            'period'        => $period,
            'source'        => 'Google Analytics 4 / sessionSource (ChatGPT referral)',
            'downloaded_at' => time(),
            'current'       => self::metrics( $current ),
            'previous'      => self::metrics( $previous ),
            'landing_pages' => self::landing_pages( $landing ),
            'organic_search_impressions' => null,
            'organic_search_clicks'      => null,
            'organic_search_ctr'         => null,
            'search_queries'             => null,
        );
    }

    public static function refresh() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-google-bing' ) );
        }
        check_admin_referer( 'tgb_chatgpt_refresh' );
        $report = self::fetch();
        if ( is_wp_error( $report ) ) {
            TaxoCommerce_Insights_Data_Quality::record_manual( 'chatgpt', self::periods(), false );
            set_transient(
                'tgb_chatgpt_notice_' . get_current_user_id(),
                array( 'error' => true, 'message' => $report->get_error_message() ),
                MINUTE_IN_SECONDS
            );
        } else {
            $report['connection_signature'] = TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'chatgpt' );
            $stored = self::snapshots();
            $key = $report['period']['start'] . '/' . $report['period']['end'];
            unset( $stored[ $key ] );
            $stored[ $key ] = $report;
            update_option( self::STORE, array_slice( $stored, -10, null, true ), false );
            $persisted = self::latest() === $report;
            TaxoCommerce_Insights_Data_Quality::record_manual( 'chatgpt', $report['period'], true, $persisted );
            set_transient(
                'tgb_chatgpt_notice_' . get_current_user_id(),
                array( 'error' => ! $persisted, 'message' => $persisted ? __( 'Datos de GA4 actualizados y guardados.', 'taxocommerce-google-bing' ) : __( 'No se pudo recuperar el informe recién guardado.', 'taxocommerce-google-bing' ) ),
                MINUTE_IN_SECONDS
            );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-google-bing&tgb_tab=chatgpt_search' ) );
        exit;
    }

    /**
     * Four consecutive 28-day windows anchored to the saved report.
     * Only exact windows from the same currently configured connection
     * are eligible. Never split, prorate or add overlapping snapshots.
     */
    public static function historical_comparison( array $report ) {
        if ( ! class_exists( 'TaxoCommerce_Google_Bing_Connections' ) ) {
            return array();
        }
        $signature = TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'chatgpt' );
        if ( '' === $signature || ! hash_equals( $signature, (string) ( $report['connection_signature'] ?? '' ) ) ) {
            return array();
        }
        $start = taxocommerce_insights_history_date( $report['period']['start'] ?? null );
        $end = taxocommerce_insights_history_date( $report['period']['end'] ?? null );
        if ( ! $start || ! $end || $start->modify( '+27 days' )->format( 'Y-m-d' ) !== $end->format( 'Y-m-d' ) ) {
            return array();
        }
        $saved = array();
        foreach ( array_slice( self::snapshots(), -10 ) as $snapshot ) {
            if ( ! is_array( $snapshot ) || ! hash_equals( $signature, (string) ( $snapshot['connection_signature'] ?? '' ) ) ) {
                continue;
            }
            foreach ( array( 'current', 'previous' ) as $kind ) {
                $prefix = 'previous' === $kind ? 'previous_' : '';
                $from = taxocommerce_insights_history_date( $snapshot['period'][ $prefix . 'start' ] ?? null );
                $to = taxocommerce_insights_history_date( $snapshot['period'][ $prefix . 'end' ] ?? null );
                if ( ! $from || ! $to || $from->modify( '+27 days' )->format( 'Y-m-d' ) !== $to->format( 'Y-m-d' ) || ! is_array( $snapshot[ $kind ] ?? null ) ) {
                    continue;
                }
                $key = $from->format( 'Y-m-d' ) . '/' . $to->format( 'Y-m-d' );
                $stamp = (int) ( $snapshot['downloaded_at'] ?? 0 );
                if ( $stamp <= 0 || ( isset( $saved[ $key ] ) && $saved[ $key ]['downloaded_at'] > $stamp ) ) {
                    continue;
                }
                $saved[ $key ] = array( 'metrics' => $snapshot[ $kind ], 'downloaded_at' => $stamp );
            }
        }
        $periods = array();
        for ( $i = 0; $i < 4; $i++ ) {
            $from = $start->modify( '-' . ( 28 * $i ) . ' days' );
            $to = $from->modify( '+27 days' );
            $key = $from->format( 'Y-m-d' ) . '/' . $to->format( 'Y-m-d' );
            // Current and previous values must match the report displayed.
            $row = $saved[ $key ] ?? array();
            if ( 0 === $i ) {
                $row = array( 'metrics' => $report['current'] ?? array(), 'downloaded_at' => (int) ( $report['downloaded_at'] ?? 0 ) );
            } elseif ( 1 === $i && $from->format( 'Y-m-d' ) === ( $report['period']['previous_start'] ?? '' ) && $to->format( 'Y-m-d' ) === ( $report['period']['previous_end'] ?? '' ) ) {
                $row = array( 'metrics' => $report['previous'] ?? array(), 'downloaded_at' => (int) ( $report['downloaded_at'] ?? 0 ) );
            }
            $metrics = (array) ( $row['metrics'] ?? array() );
            $sessions = taxocommerce_insights_history_value( $metrics['sessions'] ?? null, 'total' );
            $engaged = taxocommerce_insights_history_value( $metrics['engaged_sessions'] ?? null, 'total' );
            $metrics['engagement_rate'] = null !== $sessions && $sessions > 0 && null !== $engaged && $engaged <= $sessions
                ? 100 * $engaged / $sessions : null;
            $periods[] = array(
                'date_from' => $from->format( 'Y-m-d' ),
                'date_to' => $to->format( 'Y-m-d' ),
                'days' => 28,
                'metrics' => $metrics,
            );
        }
        return taxocommerce_insights_history_compare( $periods, array(
            'sessions' => 'total',
            'users' => 'period_count',
            'engaged_sessions' => 'total',
            'pageviews' => 'total',
            'engagement_rate' => 'percent',
        ) );
    }

    /**
     * Export the saved report shown in the tab, not a fresh GA4 request.
     * Allowlist the public report contract; never export connection signatures.
     */
    public static function export_snapshot() {
        $report = self::latest();
        if ( ! is_array( $report ) || ! isset( $report['period'] ) || ! is_array( $report['period'] ) ) {
            return null;
        }
        $period = $report['period'];
        foreach ( array( 'start', 'end', 'previous_start', 'previous_end' ) as $key ) {
            $value = $period[ $key ] ?? '';
            if ( ! is_string( $value ) || ! preg_match( '/\\A[0-9]{4}-[0-9]{2}-[0-9]{2}\\z/', $value ) ) {
                return null;
            }
        }
        $ranges = array(
            'current'  => array( 'start' => $period['start'], 'end' => $period['end'] ),
            'previous' => array( 'start' => $period['previous_start'], 'end' => $period['previous_end'] ),
        );
        $metrics = array();
        foreach ( $ranges as $range => $dates ) {
            foreach ( array( 'sessions', 'users', 'engaged_sessions', 'pageviews' ) as $key ) {
                $value = $report[ $range ][ $key ] ?? null;
                $metrics[ $range ][ $key ] = is_numeric( $value ) && $value >= 0 ? (int) $value : null;
            }
            // The current snapshot does not collect attributed ecommerce metrics.
            $metrics[ $range ]['purchases'] = null;
            $metrics[ $range ]['revenue'] = null;
        }
        $pages = array();
        foreach ( array_slice( (array) ( $report['landing_pages'] ?? array() ), 0, 25, true ) as $path => $count ) {
            $clean_path = strtok( (string) $path, '?#' );
            if ( ! is_string( $clean_path ) || '/' !== substr( $clean_path, 0, 1 ) ) {
                continue;
            }
            $clean_path = sanitize_text_field( $clean_path );
            if ( '' === $clean_path || strlen( $clean_path ) > 512 || ! is_numeric( $count ) || $count < 0 ) {
                continue;
            }
            $pages[ $clean_path ] = ( $pages[ $clean_path ] ?? 0 ) + (int) $count;
        }
        return array(
            'source'        => 'chatgpt',
            'schema'        => 1,
            'downloaded_at' => (int) ( $report['downloaded_at'] ?? 0 ),
            'current'       => $ranges['current'],
            'previous'      => $ranges['previous'],
            'data'          => array(
                'attribution'                => 'Google Analytics 4 / sessionSource (ChatGPT referral)',
                'session_sources'            => array( 'chatgpt.com', 'chat.openai.com' ),
                'summary'                    => $metrics,
                'historical_comparison'      => self::historical_comparison( $report ),
                'landing_pages'              => $pages,
                'landing_pages_limit'        => 25,
                'organic_search_impressions' => null,
                'organic_search_clicks'      => null,
                'organic_search_ctr'         => null,
                'search_queries'             => null,
            ),
        );
    }

    public static function export_json() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-google-bing' ) );
        }
        check_admin_referer( 'tgb_chatgpt_export' );
        $snapshot = self::export_snapshot();
        if ( null === $snapshot ) {
            wp_die( esc_html__( 'Report not available. Download it first.', 'taxocommerce-google-bing' ) );
        }
        $json = wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $json ) ) {
            wp_die( esc_html__( 'No se pudo preparar el JSON.', 'taxocommerce-google-bing' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="taxocommerce_chatgpt_' . $snapshot['current']['start'] . '_' . $snapshot['current']['end'] . '.json"' );
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Explicit JSON download, not HTML.
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $report = self::latest();
        $period = self::periods();

        echo '<div class="tgb-chatgpt-search">';
        echo '<h2>' . esc_html__( 'ChatGPT Search — tráfico atribuido', 'taxocommerce-google-bing' ) . '</h2>';
        echo '<p>' . esc_html__( 'Esta pestaña mide visitas a tu web atribuidas a ChatGPT mediante Google Analytics 4. No es una conexión a la API de ChatGPT Search.', 'taxocommerce-google-bing' ) . '</p>';
        echo '<p><strong>' . esc_html__( 'Ventana cerrada:', 'taxocommerce-google-bing' ) . '</strong> '
            . esc_html( $period['start'] . ' / ' . $period['end'] ) . ' (28 ' . esc_html__( 'días', 'taxocommerce-google-bing' ) . '). '
            . esc_html__( 'Se excluyen los tres días más recientes para evitar datos incompletos.', 'taxocommerce-google-bing' ) . '</p>';

        $notice_key = 'tgb_chatgpt_notice_' . get_current_user_id();
        $notice = get_transient( $notice_key );
        if ( is_array( $notice ) ) {
            echo '<div class="notice ' . ( ! empty( $notice['error'] ) ? 'notice-error' : 'notice-success' ) . ' inline"><p>'
                . esc_html( (string) ( $notice['message'] ?? '' ) ) . '</p></div>';
            delete_transient( $notice_key );
        }

        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tgb_chatgpt_refresh">';
        wp_nonce_field( 'tgb_chatgpt_refresh' );
        echo '<p><button class="button button-primary" type="submit">' . esc_html__( 'Consultar GA4 y guardar datos de ChatGPT', 'taxocommerce-google-bing' ) . '</button></p></form>';

        if ( null === $report ) {
            echo '<p>' . esc_html__( 'Todavía no hay datos descargados. Usa la conexión de Google Analytics 4 ya configurada en Insights.', 'taxocommerce-google-bing' ) . '</p>';
        } else {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="tgb_chatgpt_export">';
            wp_nonce_field( 'tgb_chatgpt_export' );
            echo '<p><button class="button" type="submit">' . esc_html__( 'Descargar JSON', 'taxocommerce-google-bing' ) . '</button></p></form>';
            $dates = $report['period'];
            echo '<p>' . esc_html__( 'Origen:', 'taxocommerce-google-bing' ) . ' '
                . esc_html( $report['source'] ) . ' · '
                . esc_html__( 'Datos descargados:', 'taxocommerce-google-bing' ) . ' '
                . esc_html( wp_date( 'd/m/Y H:i', (int) $report['downloaded_at'] ) ) . '</p>';
            echo '<p><strong>' . esc_html__( 'Periodo guardado:', 'taxocommerce-google-bing' ) . '</strong> '
                . esc_html( $dates['start'] . ' / ' . $dates['end'] ) . ' · '
                . esc_html__( 'Comparación:', 'taxocommerce-google-bing' ) . ' '
                . esc_html( $dates['previous_start'] . ' / ' . $dates['previous_end'] ) . '</p>';
            echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Métrica de GA4', 'taxocommerce-google-bing' )
                . '</th><th>' . esc_html__( 'Actual', 'taxocommerce-google-bing' )
                . '</th><th>' . esc_html__( 'Anterior', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
            $labels = array(
                'sessions'         => __( 'Sesiones', 'taxocommerce-google-bing' ),
                'users'            => __( 'Usuarios', 'taxocommerce-google-bing' ),
                'engaged_sessions' => __( 'Sesiones con interacción', 'taxocommerce-google-bing' ),
                'pageviews'        => __( 'Páginas vistas', 'taxocommerce-google-bing' ),
            );
            foreach ( $labels as $key => $label ) {
                echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>'
                    . esc_html( number_format_i18n( (int) ( $report['current'][ $key ] ?? 0 ) ) ) . '</td><td>'
                    . esc_html( number_format_i18n( (int) ( $report['previous'][ $key ] ?? 0 ) ) ) . '</td></tr>';
            }
            echo '</tbody></table>';
            $history = self::historical_comparison( $report );
            if ( $history ) {
                echo '<p>' . esc_html__( 'Histórico de ChatGPT: únicamente periodos guardados exactos de la conexión actual. Los bloques no guardados permanecen sin datos.', 'taxocommerce-google-bing' ) . '</p>';
                taxocommerce_insights_history_render( $history, array(
                    'sessions' => __( 'Sesiones', 'taxocommerce-google-bing' ),
                    'users' => __( 'Usuarios', 'taxocommerce-google-bing' ),
                    'engaged_sessions' => __( 'Sesiones con interacción', 'taxocommerce-google-bing' ),
                    'pageviews' => __( 'Páginas vistas', 'taxocommerce-google-bing' ),
                    'engagement_rate' => __( 'Tasa de interacción', 'taxocommerce-google-bing' ),
                ) );
            }
            echo '<h3>' . esc_html__( 'Páginas de entrada desde ChatGPT', 'taxocommerce-google-bing' ) . '</h3>';
            echo '<p>' . esc_html__( 'Sesiones atribuidas al origen ChatGPT. No equivalen a impresiones de respuestas ni a clics medidos por OpenAI.', 'taxocommerce-google-bing' ) . '</p>';
            if ( empty( $report['landing_pages'] ) ) {
                echo '<p>' . esc_html__( 'Sin páginas de entrada atribuidas en este periodo.', 'taxocommerce-google-bing' ) . '</p>';
            } else {
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Ruta de entrada', 'taxocommerce-google-bing' )
                    . '</th><th>' . esc_html__( 'Sesiones', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
                foreach ( $report['landing_pages'] as $path => $count ) {
                    echo '<tr><td><a href="' . esc_url( home_url( $path ) ) . '" target="_blank" rel="noopener noreferrer">'
                        . esc_html( $path ) . '</a></td><td>' . esc_html( number_format_i18n( (int) $count ) ) . '</td></tr>';
                }
                echo '</tbody></table>';
            }
        }

        echo '<h3>' . esc_html__( 'Datos no disponibles de ChatGPT Search orgánico', 'taxocommerce-google-bing' ) . '</h3>';
        echo '<p>' . esc_html__( 'OpenAI no proporciona actualmente una API pública equivalente a Search Console con consultas de usuarios, impresiones de recomendaciones, clics orgánicos o CTR. Estas métricas no se estiman a partir de sesiones GA4.', 'taxocommerce-google-bing' ) . '</p>';
        echo '<p>' . esc_html__( 'ChatGPT Ads es publicidad y utiliza métricas distintas. La publicación de feeds o sitemaps de productos tampoco habilita por sí sola estadísticas orgánicas de ChatGPT.', 'taxocommerce-google-bing' ) . '</p>';
        echo '</div>';
    }
}
