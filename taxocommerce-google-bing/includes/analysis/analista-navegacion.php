<?php
/**
 * Bounded, read-only GA4 navigation evidence.
 *
 * @package TaxoCommerce_Google_Bing
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Insights_Navigation {
    const LIMIT = 150;
    const MAX_SECONDS = 12;

    public static function period( $days ) {
        $days = in_array( (int) $days, array( 28, 60, 90 ), true ) ? (int) $days : 28;
        $end = new DateTimeImmutable( 'yesterday', wp_timezone() );
        return array( 'start' => $end->modify( '-' . ( $days - 1 ) . ' days' )->format( 'Y-m-d' ), 'end' => $end->format( 'Y-m-d' ) );
    }

    /** Explicit site scope: a shared property must not mix installations. */
    public static function host() {
        return self::domain( wp_parse_url( home_url(), PHP_URL_HOST ) );
    }

    private static function domain( $host ) {
        $host = strtolower( rtrim( trim( (string) $host ), '.' ) );
        return strlen( $host ) <= 253 && preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/D', $host ) ? $host : '';
    }

    public static function identity() {
        $signature = is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) )
            ? TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'analytics' ) : '';
        return $signature && self::host() ? hash( 'sha256', $signature . '|' . self::host() ) : '';
    }

    /** Do not persist query strings, fragments, credentials or sensitive paths. */
    public static function path( $value ) {
        if ( ! is_string( $value ) || 0 !== strpos( $value, '/' ) || 0 === strpos( $value, '//' ) ) {
            return '';
        }
        $path = preg_split( '/[?#]/', $value, 2 )[0];
        $decoded = rawurldecode( $path );
        if ( strlen( $path ) > 300 || preg_match( '~[\x00-\x20\x7f<>"@\\\\]|(?:^|/)(?:order-pay|order-received|reset-password|lost-password|wp-admin|wp-login\.php|checkout|my-account|account)(?:/|$)|(?:^|/)[a-z0-9_]{32,}(?:/|$)|[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}|%[a-f0-9]{2}~i', $decoded ) ) {
            return '';
        }
        return $path;
    }

    private static function url( $value ) {
        $parts = wp_parse_url( $value );
        if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return array( '', '' );
        }
        return array( self::domain( $parts['host'] ?? '' ), self::path( $parts['path'] ?? '/' ) );
    }

    private static function filter( $name, $value ) {
        return array( 'filter' => array( 'fieldName' => $name, 'stringFilter' => array( 'matchType' => 'EXACT', 'value' => $value, 'caseSensitive' => false ) ) );
    }

    public static function request( array $period, $host, $kind ) {
        $spec = array(
            'domains' => array( array( 'linkDomain' ), array( 'eventCount' ), 'click' ),
            'links' => array( array( 'pagePath', 'linkDomain', 'linkUrl' ), array( 'eventCount' ), 'click' ),
            'internal' => array( array( 'pageReferrer', 'pagePath' ), array( 'eventCount' ), 'page_view' ),
            'pages' => array( array( 'pagePath', 'pageTitle' ), array( 'screenPageViews', 'userEngagementDuration' ), '' ),
        );
        if ( ! isset( $spec[ $kind ] ) || ! $host ) {
            return array();
        }
        list( $dimensions, $metrics, $event ) = $spec[ $kind ];
        $filters = array( self::filter( 'hostName', $host ) );
        if ( $event ) {
            $filters[] = self::filter( 'eventName', $event );
        }
        if ( 'click' === $event ) {
            $filters[] = self::filter( 'outbound', 'true' );
        }
        if ( 'internal' === $kind ) {
            // Exclude external/blank referrers at the API before ranking.
            $filters[] = array( 'filter' => array( 'fieldName' => 'pageReferrer', 'stringFilter' => array( 'matchType' => 'PARTIAL_REGEXP', 'value' => '^https?://' . preg_quote( $host, '/' ) . '(?::[0-9]+)?(?:/|$)', 'caseSensitive' => false ) ) );
        }
        return array(
            'dateRanges' => array( array( 'startDate' => $period['start'], 'endDate' => $period['end'] ) ),
            'dimensions' => array_map( static function ( $name ) { return array( 'name' => $name ); }, $dimensions ),
            'metrics' => array_map( static function ( $name ) { return array( 'name' => $name ); }, $metrics ),
            'dimensionFilter' => array( 'andGroup' => array( 'expressions' => $filters ) ),
            'orderBys' => array( array( 'metric' => array( 'metricName' => $metrics[0] ), 'desc' => true ) ),
            'limit' => self::LIMIT,
        );
    }

    private static function empty_section( $reason ) {
        return array( 'state' => 'unavailable', 'reason' => $reason, 'complete' => false, 'row_count' => null, 'returned_rows' => 0, 'observed_count' => null, 'rows' => array(), 'timezone' => '', 'observed_at' => null );
    }

    /** Aggregate only the bounded projection; never sum users across rows. */
    public static function normalize( $response, array $request, $kind, $host ) {
        $dimensions = array_column( $request['dimensions'], 'name' );
        $metrics = array_column( $request['metrics'], 'name' );
        if ( is_wp_error( $response ) || ! TaxoCommerce_Insights_Data_Quality::ga4_response_valid( $response, $metrics, $dimensions ) ) {
            return self::empty_section( 'api_unavailable' );
        }
        $rows = (array) ( $response['rows'] ?? array() );
        $timezone = $response['metadata']['timeZone'] ?? '';
        if ( count( $rows ) > self::LIMIT || ! is_string( $timezone ) || ! in_array( $timezone, DateTimeZone::listIdentifiers( DateTimeZone::ALL_WITH_BC ), true ) ) {
            return self::empty_section( 'invalid_response' );
        }
        $closed = $request['dateRanges'][0]['endDate'] < ( new DateTimeImmutable( 'today', new DateTimeZone( $timezone ) ) )->format( 'Y-m-d' );
        $complete = $closed && TaxoCommerce_Insights_Data_Quality::ga4_complete( $response, self::LIMIT );
        // Sampling metadata may be present even without thresholding.
        foreach ( (array) ( $response['metadata']['samplingMetadatas'] ?? array() ) as $sample ) {
            if ( ! isset( $sample['samplesReadCount'], $sample['samplingSpaceSize'] ) || (float) $sample['samplesReadCount'] < (float) $sample['samplingSpaceSize'] ) {
                $complete = false;
            }
        }
        $out = array( 'state' => 'observed', 'reason' => '', 'complete' => $complete, 'row_count' => isset( $response['rowCount'] ) ? (int) $response['rowCount'] : null, 'returned_rows' => count( $rows ), 'observed_count' => 0, 'rows' => array(), 'timezone' => $timezone, 'observed_at' => gmdate( 'c' ) );
        $grouped = array();
        foreach ( $rows as $row ) {
            $d = array_column( $row['dimensionValues'], 'value' );
            $m = array_map( 'floatval', array_column( $row['metricValues'], 'value' ) );
            if ( $m[0] < 0 || floor( $m[0] ) !== $m[0] || ( isset( $m[1] ) && $m[1] < 0 ) ) {
                return self::empty_section( 'invalid_response' );
            }
            $count = (int) $m[0];
            $out['observed_count'] += $count;
            $item = array();
            if ( 'domains' === $kind ) {
                $domain = self::domain( $d[0] );
                if ( ! $domain || $domain === $host ) {
                    $out['complete'] = false;
                    continue;
                }
                $item = array( 'domain' => $domain );
            } elseif ( 'links' === $kind ) {
                $domain = self::domain( $d[1] );
                list( $target_host, $target_path ) = self::url( $d[2] );
                if ( ! $domain || $domain === $host || $domain !== $target_host ) {
                    $out['complete'] = false;
                    continue;
                }
                $item = array( 'origin' => self::path( $d[0] ), 'domain' => $domain, 'destination_path' => $target_path );
            } elseif ( 'internal' === $kind ) {
                list( $ref_host, $ref_path ) = self::url( $d[0] );
                if ( $host !== $ref_host ) {
                    $out['complete'] = false;
                    continue;
                }
                $item = array( 'origin' => $ref_path, 'destination_path' => self::path( $d[1] ) );
            } else {
                // A title signal is not proof of an HTTP 404 response.
                $title = strtolower( remove_accents( $d[1] ) );
                $not_found = false !== strpos( $title, 'pagina no encontrada' ) || false !== strpos( $title, 'page not found' ) || (bool) preg_match( '/(?:^|[^0-9])404(?:[^0-9]|$)/', $title );
                $item = array( 'page' => self::path( $d[0] ), 'not_found_signal' => $not_found );
            }
            $key = wp_json_encode( $item );
            if ( ! isset( $grouped[ $key ] ) ) {
                $grouped[ $key ] = $item + array( 'count' => 0 );
                if ( 'pages' === $kind ) {
                    $grouped[ $key ]['engagement_seconds'] = 0.0;
                }
            }
            $grouped[ $key ]['count'] += $count;
            if ( 'pages' === $kind ) {
                $grouped[ $key ]['engagement_seconds'] += $m[1];
            }
        }
        $out['rows'] = array_values( $grouped );
        usort( $out['rows'], static function ( $a, $b ) { return $b['count'] <=> $a['count']; } );
        if ( ! $out['complete'] ) {
            $out['state'] = 'partial';
            $out['reason'] = 'coverage_limited';
        }
        return $out;
    }

    /** Compare equal-length windows only if both complete domain projections agree on timezone. */
    public static function compare_domains( array $current, array $previous ) {
        $result = array( 'state' => 'unavailable', 'rows' => array() );
        if ( empty( $current['complete'] ) || empty( $previous['complete'] )
            || 'observed' !== ( $current['state'] ?? '' ) || 'observed' !== ( $previous['state'] ?? '' )
            || empty( $current['timezone'] ) || $current['timezone'] !== ( $previous['timezone'] ?? '' ) ) {
            return $result;
        }
        $domains = array();
        foreach ( array( 'current' => $current, 'previous' => $previous ) as $window => $section ) {
            foreach ( $section['rows'] as $row ) {
                $domain = $row['domain'];
                if ( ! isset( $domains[ $domain ] ) ) {
                    $domains[ $domain ] = array( 'domain' => $domain, 'current' => 0, 'previous' => 0 );
                }
                $domains[ $domain ][ $window ] = $row['count'];
            }
        }
        foreach ( $domains as &$row ) {
            $row['change'] = $row['current'] - $row['previous'];
            $row['growth_pct'] = $row['previous'] > 0 ? round( 100 * $row['change'] / $row['previous'], 2 ) : null;
        }
        unset( $row );
        $result['rows'] = array_values( $domains );
        usort( $result['rows'], static function ( $a, $b ) { return $b['current'] <=> $a['current'] ?: strcmp( $a['domain'], $b['domain'] ); } );
        $result['state'] = 'observed';
        return $result;
    }

    public static function build( $days ) {
        $period = self::period( $days );
        $start = new DateTimeImmutable( $period['start'], wp_timezone() );
        $end = new DateTimeImmutable( $period['end'], wp_timezone() );
        $length = $start->diff( $end )->days + 1;
        $previous_period = array( 'start' => $start->modify( '-' . $length . ' days' )->format( 'Y-m-d' ), 'end' => $start->modify( '-1 day' )->format( 'Y-m-d' ) );
        $host = self::host();
        $identity = self::identity();
        $report = array(
            'schema_version' => 1, 'state' => 'unavailable', 'period' => $period, 'host' => $host, 'connection_fingerprint' => $identity,
            'generated_at' => gmdate( 'c' ), 'previous_period' => $previous_period, 'sessions_with_outbound_click' => array( 'state' => 'unavailable', 'value' => null, 'reason' => 'not_verified' ), 'exits' => array( 'state' => 'unavailable', 'value' => null, 'reason' => 'metric_not_in_standard_data_api' ),
            'affiliate_attribution' => array( 'state' => 'unavailable', 'reason' => 'domain_is_not_attribution' ),
            'sections' => array(),
        );
        $started = microtime( true );
        foreach ( array( 'domains', 'links', 'previous_domains', 'internal', 'pages' ) as $kind ) {
            if ( ! $host || ! $identity || ! function_exists( 'seo_google_analytics_run_report' ) ) {
                $report['sections'][ $kind ] = self::empty_section( 'connection_unavailable' );
                continue;
            }
            if ( microtime( true ) - $started >= self::MAX_SECONDS ) {
                $report['sections'][ $kind ] = self::empty_section( 'time_budget' );
                continue;
            }
            $previous = 'previous_domains' === $kind;
            $request_kind = $previous ? 'domains' : $kind;
            $request = self::request( $previous ? $previous_period : $period, $host, $request_kind );
            $response = TaxoCommerce_Insights_Data_Quality::ga4_shared_report( $request );
            $report['sections'][ $kind ] = self::normalize( $response, $request, $request_kind, $host );
        }
        $states = array_column( $report['sections'], 'state' );
        $report['state'] = count( array_filter( $states, static function ( $state ) { return 'observed' === $state; } ) ) === count( $states )
            ? 'observed' : ( array_diff( $states, array( 'unavailable' ) ) ? 'partial' : 'unavailable' );
        if ( $identity && $identity !== self::identity() ) {
            // Connection changed during acquisition: do not mix properties.
            foreach ( $report['sections'] as $kind => $section ) {
                $report['sections'][ $kind ] = self::empty_section( 'connection_changed' );
            }
            $report['state'] = 'unavailable';
            $report['connection_fingerprint'] = '';
        }
        $report['comparison'] = self::compare_domains( $report['sections']['domains'], $report['sections']['previous_domains'] );
        return $report;
    }

    /** No refresh from consolidation; only identical, recent, complete evidence. */
    public static function saved_context( $days, array $period ) {
        if ( ! in_array( (int) $days, array( 28, 60, 90 ), true ) || ! function_exists( 'get_option' ) || ! function_exists( 'home_url' ) ) {
            return null;
        }
        $saved = get_option( 'taxocommerce_insights_report_navegacion_' . (int) $days, array() );
        $data = $saved['navigation_data'] ?? null;
        $stamp = is_array( $data ) ? strtotime( $data['generated_at'] ?? '' ) : false;
        $identity = self::identity();
        if ( ! $identity || ! is_array( $data ) || 1 !== ( $data['schema_version'] ?? null ) || $identity !== ( $data['connection_fingerprint'] ?? '' )
            || self::host() !== ( $data['host'] ?? '' ) || $period !== ( $data['period'] ?? null ) || ! $stamp || $stamp > time() || time() - $stamp >= 900
            || empty( $data['sections']['domains']['complete'] ) || 'observed' !== ( $data['sections']['domains']['state'] ?? '' ) ) {
            return null;
        }
        return array( 'period' => $period, 'host' => $data['host'], 'observed_at' => $data['sections']['domains']['observed_at'], 'clicks' => $data['sections']['domains']['observed_count'], 'domains' => array_slice( $data['sections']['domains']['rows'], 0, 10 ), 'state' => 'observed' );
    }

    /** A dated rolling context, never a substitute for calendar indicators. */
    public static function latest_context() {
        if ( ! function_exists( 'wp_timezone' ) || ! function_exists( 'home_url' ) ) {
            return null;
        }
        $latest = null;
        foreach ( array( 28, 60, 90 ) as $days ) {
            $candidate = self::saved_context( $days, self::period( $days ) );
            if ( $candidate && ( ! $latest || $candidate['observed_at'] > $latest['observed_at'] ) ) {
                $latest = $candidate;
            }
        }
        return $latest;
    }

    public static function render_context( array $data ) {
        echo '<section class="seo-analista-section"><h3>' . esc_html__( 'Navegación y salidas', 'taxocommerce-google-bing' ) . '</h3>';
        echo '<p>' . esc_html( $data['period']['start'] . ' – ' . $data['period']['end'] ) . ' · ' . esc_html__( 'Clics salientes observados', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $data['clicks'] ) ) . '</p>';
        echo '<p>' . esc_html__( 'Evidencia guardada de un periodo móvil propio. No sustituye a los indicadores de calendario.', 'taxocommerce-google-bing' ) . '</p>';
        self::table( $data['domains'], 'domains' );
        echo '</section>';
    }

    private static function table( array $rows, $kind ) {
        $columns = array(
            'domains' => array( 'domain' => __( 'Dominio de destino', 'taxocommerce-google-bing' ), 'count' => __( 'Clics', 'taxocommerce-google-bing' ) ),
            'comparison' => array( 'domain' => __( 'Dominio de destino', 'taxocommerce-google-bing' ), 'current' => __( 'Clics actuales', 'taxocommerce-google-bing' ), 'previous' => __( 'Clics anteriores', 'taxocommerce-google-bing' ), 'change' => __( 'Variación de clics', 'taxocommerce-google-bing' ) ),
            'links' => array( 'origin' => __( 'Página de origen', 'taxocommerce-google-bing' ), 'domain' => __( 'Dominio de destino', 'taxocommerce-google-bing' ), 'destination_path' => __( 'Ruta de destino', 'taxocommerce-google-bing' ), 'count' => __( 'Clics', 'taxocommerce-google-bing' ) ),
            'internal' => array( 'origin' => __( 'Página de origen', 'taxocommerce-google-bing' ), 'destination_path' => __( 'Ruta de destino', 'taxocommerce-google-bing' ), 'count' => __( 'Vistas', 'taxocommerce-google-bing' ) ),
            'pages' => array( 'page' => __( 'Página', 'taxocommerce-google-bing' ), 'count' => __( 'Vistas', 'taxocommerce-google-bing' ), 'engagement_seconds' => __( 'Interacción total (s)', 'taxocommerce-google-bing' ) ),
        );
        echo '<div class="seo-analista-table-wrap"><table class="widefat striped"><thead><tr>';
        foreach ( $columns[ $kind ] as $label ) {
            echo '<th>' . esc_html( $label ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( $rows as $row ) {
            echo '<tr>';
            foreach ( $columns[ $kind ] as $key => $label ) {
                $value = $row[ $key ] ?? '';
                echo '<td>' . esc_html( is_numeric( $value ) && in_array( $key, array( 'count', 'engagement_seconds', 'current', 'previous', 'change' ), true ) ? number_format_i18n( $value ) : ( '' === $value ? '—' : (string) $value ) ) . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function render( array $report ) {
        echo '<section class="seo-analista-section"><h2>' . esc_html__( 'Navegación y salidas', 'taxocommerce-google-bing' ) . '</h2><p>' . esc_html( $report['host'] . ' · ' . $report['period']['start'] . ' – ' . $report['period']['end'] ) . '</p>';
        echo '<p>' . esc_html__( 'Los clics salientes no equivalen a pérdida de clientes, compras ni comisiones. No se observa la navegación posterior a un abandono sin clic.', 'taxocommerce-google-bing' ) . '</p>';
        echo '<p>' . esc_html__( 'Páginas de salida: no disponibles en la API estándar de GA4. Los recorridos internos son referencias entre páginas, no sesiones individuales.', 'taxocommerce-google-bing' ) . '</p></section>';
        echo '<section class="seo-analista-section"><h3>' . esc_html__( 'Comparación de clics por dominio', 'taxocommerce-google-bing' ) . '</h3>';
        echo '<p>' . esc_html( $report['previous_period']['start'] . ' – ' . $report['previous_period']['end'] ) . ' · ' . esc_html__( 'Periodo anterior de igual duración', 'taxocommerce-google-bing' ) . '</p>';
        if ( 'observed' === ( $report['comparison']['state'] ?? '' ) ) {
            self::table( $report['comparison']['rows'], 'comparison' );
        } else {
            echo '<p>' . esc_html__( 'Comparación no disponible: se necesitan ambos periodos completos y compatibles.', 'taxocommerce-google-bing' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Los recuentos corresponden a eventos, no a sesiones únicas. GA4 puede revisar los datos recientes.', 'taxocommerce-google-bing' ) . '</p></section>';
        $labels = array(
            'domains' => __( 'Dominios de destino', 'taxocommerce-google-bing' ),
            'links' => __( 'Enlaces salientes y páginas de origen', 'taxocommerce-google-bing' ),
            'internal' => __( 'Recorridos internos observados', 'taxocommerce-google-bing' ),
            'pages' => __( 'Interacción por página', 'taxocommerce-google-bing' ),
        );
        foreach ( $labels as $kind => $label ) {
            $section = $report['sections'][ $kind ];
            echo '<section class="seo-analista-section"><h3>' . esc_html( $label ) . '</h3>';
            if ( 'unavailable' === $section['state'] ) {
                echo '<p>' . esc_html__( 'Datos no disponibles.', 'taxocommerce-google-bing' ) . ' (' . esc_html( $section['reason'] ) . ')</p></section>';
                continue;
            }
            echo '<p>' . esc_html__( 'Observaciones registradas', 'taxocommerce-google-bing' ) . ': ' . esc_html( number_format_i18n( $section['observed_count'] ) ) . ' · ' . esc_html( $section['timezone'] ) . '</p>';
            if ( ! $section['complete'] ) {
                echo '<p>' . esc_html__( 'Cobertura parcial: los datos mostrados no representan necesariamente el total.', 'taxocommerce-google-bing' ) . '</p>';
            }
            if ( ! $section['rows'] ) {
                echo '<p>' . esc_html__( 'No se han registrado filas para este periodo. No demuestra ausencia de visitas o clics.', 'taxocommerce-google-bing' ) . '</p>';
            } else {
                self::table( $section['rows'], $kind );
            }
            if ( 'pages' === $kind ) {
                echo '<h4>' . esc_html__( 'Posibles páginas no encontradas', 'taxocommerce-google-bing' ) . '</h4><p>' . esc_html__( 'Señales por título dentro de la muestra; no son códigos HTTP verificados.', 'taxocommerce-google-bing' ) . '</p>';
                self::table( array_values( array_filter( $section['rows'], static function ( $row ) { return ! empty( $row['not_found_signal'] ); } ) ), 'pages' );
            }
            echo '</section>';
        }
    }
}
