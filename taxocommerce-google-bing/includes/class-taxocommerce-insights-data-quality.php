<?php
/**
 * Local collection evidence and an independent, read-only quality report.
 *
 * @package TaxoCommerce_Google_Bing
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Insights_Data_Quality {
    const PREFIX = 'tgb_capture_evidence_';
    const MAX_AGE = 604800;

    public static function date( $value ) {
        if ( ! is_string( $value ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) ) {
            return '';
        }
        $parts = explode( '-', $value );
        return checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ? $value : '';
    }

    public static function window( $value ) {
        if ( ! is_array( $value ) ) {
            return array();
        }
        $start = self::date( $value['start'] ?? '' );
        $end = self::date( $value['end'] ?? '' );
        return $start && $end && $start <= $end ? array( 'start' => $start, 'end' => $end ) : array();
    }

    private static function number( $value ) {
        return is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 ? (float) $value : null;
    }

    /** Do not let malformed API responses become plausible zero metrics. */
    public static function ga4_response_valid( $response, array $metrics, array $dimensions = array() ) {
        if ( ! is_array( $response ) || ! is_array( $response['metricHeaders'] ?? null )
            || array_column( $response['metricHeaders'], 'name' ) !== $metrics
            || array_column( (array) ( $response['dimensionHeaders'] ?? array() ), 'name' ) !== $dimensions
            || ( isset( $response['rows'] ) && ! is_array( $response['rows'] ) )
            || ( ! empty( $response['rowCount'] ) && empty( $response['rows'] ) ) ) {
            return false;
        }
        foreach ( (array) ( $response['rows'] ?? array() ) as $row ) {
            if ( ! is_array( $row ) || ! is_array( $row['metricValues'] ?? null )
                || count( $row['metricValues'] ) !== count( $metrics )
                || count( (array) ( $row['dimensionValues'] ?? array() ) ) !== count( $dimensions ) ) {
                return false;
            }
            foreach ( $row['metricValues'] as $metric ) {
                if ( ! is_numeric( $metric['value'] ?? null ) || ! is_finite( (float) $metric['value'] ) ) {
                    return false;
                }
            }
            foreach ( (array) ( $row['dimensionValues'] ?? array() ) as $dimension ) {
                if ( ! is_string( $dimension['value'] ?? null ) ) {
                    return false;
                }
            }
        }
        return true;
    }

    public static function validate_ga4( $response, array $metrics, array $dimensions = array() ) {
        if ( is_wp_error( $response ) || self::ga4_response_valid( $response, $metrics, $dimensions ) ) {
            return $response;
        }
        return new WP_Error( 'tgb_ga4_invalid_columns', __( 'GA4 devolvió columnas ausentes o una respuesta incompleta.', 'taxocommerce-google-bing' ) );
    }

    /**
     * True only when the response is not truncated or thresholded. A
     * correctly formed empty report remains an observed zero.
     */
    public static function ga4_complete( array $response, $limit, $summary = false ) {
        $count = count( (array) ( $response['rows'] ?? array() ) );
        if ( ! empty( $response['metadata']['subjectToThresholding'] ) || ! empty( $response['metadata']['dataLossFromOtherRow'] ) ) {
            return false;
        }
        if ( $summary && $count > 1 ) {
            return false;
        }
        if ( isset( $response['rowCount'] ) ) {
            return is_numeric( $response['rowCount'] ) && (float) $response['rowCount'] === (float) $count;
        }
        return $summary ? $count <= 1 : $count < $limit;
    }

    /**
     * Only identical, unfiltered summary and event requests are reusable.
     * Scope includes the configured connection and all request arguments.
     * No general cross-report or cross-window reuse is enabled.
     */
    public static function ga4_shared_report( array $request ) {
        $metrics = array_column( (array) ( $request['metrics'] ?? array() ), 'name' );
        $dimensions = array_column( (array) ( $request['dimensions'] ?? array() ), 'name' );
        $ranges = (array) ( $request['dateRanges'] ?? array() );
        $range = count( $ranges ) === 1 ? (array) reset( $ranges ) : array();
        $period = self::window( array( 'start' => $range['startDate'] ?? '', 'end' => $range['endDate'] ?? '' ) );
        $summary = ! $dimensions && array( 'sessions', 'activeUsers', 'screenPageViews', 'ecommercePurchases', 'purchaseRevenue' ) === $metrics
            && 1 === ( $request['limit'] ?? null );
        $events = array( 'eventName' ) === $dimensions && array( 'eventCount' ) === $metrics && 250 === ( $request['limit'] ?? null );
        $expected_keys = $summary ? array( 'dateRanges', 'metrics', 'limit' ) : array( 'dateRanges', 'dimensions', 'metrics', 'limit' );
        $identity = is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) )
            ? TaxoCommerce_Google_Bing_Connections::report_connection_signature( 'analytics' ) : '';
        $key = '';
        if ( ( $summary || $events ) && $period && '' !== $identity
            && ! array_diff( array_keys( $request ), $expected_keys ) && ! array_diff( $expected_keys, array_keys( $request ) )
            && function_exists( 'get_transient' ) && function_exists( 'set_transient' ) ) {
            $canonical = $request;
            ksort( $canonical );
            $encoded = wp_json_encode( $canonical );
            if ( is_string( $encoded ) ) {
                $key = 'tgb_ga4_evidence_v1_' . hash( 'sha256', $identity . '|' . $encoded );
            }
        }
        $now = time();
        if ( $key ) {
            $stored = get_transient( $key );
            if ( is_array( $stored ) && ( $stored['period'] ?? null ) === $period
                && isset( $stored['observed_at'], $stored['response'] )
                && is_int( $stored['observed_at'] ) && $stored['observed_at'] <= $now && $now - $stored['observed_at'] < 900
                && self::ga4_response_valid( $stored['response'], $metrics, $dimensions )
                && self::ga4_complete( $stored['response'], $request['limit'], $summary )
                && self::ga4_closed_window( $period, $stored['response'] ) ) {
                $response = $stored['response'];
                $response['_tgb_evidence'] = array( 'origin' => 'reused', 'observed_at' => $stored['observed_at'], 'period' => $period );
                return $response;
            }
        }
        $response = self::validate_ga4( seo_google_analytics_run_report( $request ), $metrics, $dimensions );
        if ( is_wp_error( $response ) ) {
            return $response;
        }
        $observed = time();
        if ( $key && self::ga4_complete( $response, $request['limit'], $summary ) && self::ga4_closed_window( $period, $response ) ) {
            set_transient( $key, array( 'period' => $period, 'observed_at' => $observed, 'response' => $response ), 900 );
        }
        $response['_tgb_evidence'] = array( 'origin' => 'collected', 'observed_at' => $observed, 'period' => $period );
        return $response;
    }

    /** GA4 calendar windows are defined by the property's time zone. */
    private static function ga4_closed_window( array $period, array $response ) {
        $timezone = $response['metadata']['timeZone'] ?? '';
        if ( ! is_string( $timezone ) || ! in_array( $timezone, DateTimeZone::listIdentifiers( DateTimeZone::ALL_WITH_BC ), true ) ) {
            return false;
        }
        return $period['end'] < ( new DateTimeImmutable( 'today', new DateTimeZone( $timezone ) ) )->format( 'Y-m-d' );
    }

    private static function evidence_source( $key ) {
        if ( 'bing_analyst' === $key ) return 'bing';
        if ( 0 === strpos( $key, 'ga4_' ) ) return 'analytics';
        return 0 === strpos( $key, 'manual_' ) ? substr( $key, 7 ) : '';
    }

    private static function store( $key, array $record ) {
        $record['observed_at'] = time();
        if ( is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) ) ) {
            $record['connection_signature'] = TaxoCommerce_Google_Bing_Connections::report_connection_signature( self::evidence_source( $key ) );
        }
        update_option( self::PREFIX . $key, $record, false );
    }

    public static function evidence( $key ) {
        $value = get_option( self::PREFIX . $key, array() );
        if ( ! is_array( $value ) ) return array();
        if ( is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) ) ) {
            $signature = TaxoCommerce_Google_Bing_Connections::report_connection_signature( self::evidence_source( $key ) );
            if ( ! array_key_exists( 'connection_signature', $value ) || ! hash_equals( $signature, (string) $value['connection_signature'] ) || ( '' === $signature && 'unavailable' !== ( $value['state'] ?? '' ) ) ) return array();
        }
        unset( $value['connection_signature'] );
        return $value;
    }

    public static function record_manual( $source, array $range, $success, $persisted = false, $partial = false ) {
        if ( ! in_array( $source, array( 'analytics', 'search', 'bing', 'chatgpt' ), true ) ) {
            return;
        }
        self::store( 'manual_' . $source, array(
            'period' => self::window( $range ),
            'state' => ! $success || ! $persisted ? 'error' : ( $partial ? 'partial' : 'ok' ),
            'persisted' => (bool) $persisted,
        ) );
    }

    public static function record_ga4( array $snapshot ) {
        $days = (int) ( $snapshot['period']['days'] ?? 0 );
        if ( ! in_array( $days, array( 28, 60, 90 ), true ) ) {
            return;
        }
        $errors = array_intersect( array( 'latest_date', 'events', 'sources', 'countries', 'not_found', 'chatgpt' ), array_keys( (array) ( $snapshot['errors'] ?? array() ) ) );
        if ( ! empty( $snapshot['source_rows_limited'] ) ) {
            $errors[] = 'sources_limited';
        }
        $latest = self::date( $snapshot['period']['latest_date'] ?? '' );
        if ( ! empty( $snapshot['period']['latest_date'] ) && ! $latest ) {
            $errors[] = 'latest_date';
        }
        $errors = array_unique( $errors );
        $available = ! empty( $snapshot['available'] );
        $metrics = array();
        foreach ( array( 'sessions', 'purchases' ) as $name ) {
            $metrics[$name] = $available ? self::number( $snapshot[$name] ?? null ) : null;
        }
        $metrics['revenue'] = $available && is_numeric( $snapshot['revenue'] ?? null ) && is_finite( (float) $snapshot['revenue'] ) ? (float) $snapshot['revenue'] : null;
        $currency = (string) ( $snapshot['currency'] ?? '' );
        $metrics['currency'] = preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '';
        $funnel = array();
        foreach ( array( 'view_item', 'add_to_cart', 'view_cart', 'begin_checkout', 'add_shipping_info', 'add_payment_info', 'purchase', 'view_search_results' ) as $name ) {
            $funnel[$name] = $available && ! in_array( 'events', $errors, true ) ? self::number( $snapshot['funnel'][$name] ?? null ) : null;
        }
        $chatgpt = array();
        foreach ( array( 'sessions', 'purchases' ) as $name ) {
            $chatgpt[$name] = $available && ! array_intersect( array( 'sources', 'sources_limited', 'chatgpt' ), $errors ) ? self::number( $snapshot['chatgpt'][$name] ?? null ) : null;
        }
        $revenue = $snapshot['chatgpt']['revenue'] ?? null;
        $chatgpt['revenue'] = $available && ! array_intersect( array( 'sources', 'sources_limited', 'chatgpt' ), $errors ) && is_numeric( $revenue ) && is_finite( (float) $revenue ) ? (float) $revenue : null;
        $currency = (string) ( $snapshot['chatgpt']['currency'] ?? '' );
        $chatgpt['currency'] = preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '';
        $channels = null;
        if ( $available && ! in_array( 'sources', $errors, true ) && empty( $snapshot['source_rows_limited'] ) && ! empty( $snapshot['channels'] ) ) {
            $channels = array_sum( (array) ( $snapshot['channels'] ?? array() ) );
        }
        $timezone = (string) ( $snapshot['timezone'] ?? '' );
        self::store( 'ga4_' . $days, array(
            'state' => ! $available ? 'error' : ( $errors ? 'partial' : 'ok' ),
            'period' => self::window( $snapshot['period'] ?? array() ),
            'latest_date' => self::date( $snapshot['period']['latest_date'] ?? '' ),
            'timezone' => in_array( $timezone, DateTimeZone::listIdentifiers( DateTimeZone::ALL_WITH_BC ), true ) ? $timezone : '',
            'errors' => array_values( $errors ), 'metrics' => $metrics, 'funnel' => $funnel,
            'chatgpt' => $chatgpt, 'channel_sessions' => $channels,
        ) );
    }

    public static function record_bing( array $snapshot ) {
        $record = array(
            'state' => empty( $snapshot['enabled'] ) || empty( $snapshot['configured'] ) ? 'unavailable'
                : ( empty( $snapshot['connected'] ) ? 'error' : ( ! empty( $snapshot['errors'] ) ? 'partial' : ( ! empty( $snapshot['available'] ) ? 'ok' : 'unavailable' ) ) ),
            'period' => self::window( $snapshot['period'] ?? array() ),
            'latest_date' => self::date( $snapshot['latest_date'] ?? '' ),
            'errors' => array_values( array_intersect( array( 'traffic', 'crawl', 'queries', 'pages' ), array_keys( (array) ( $snapshot['errors'] ?? array() ) ) ) ),
        );
        // Avoid rewriting identical evidence during consecutive cached reports.
        $previous = self::evidence( 'bing_analyst' );
        $observed = (int) ( $previous['observed_at'] ?? 0 );
        unset( $previous['observed_at'] );
        if ( $previous !== $record || time() - $observed >= 900 ) {
            self::store( 'bing_analyst', $record );
        }
    }

    /**
     * Normalize a scalar without converting missing or invalid values to zero.
     * Incomplete/stale observations can retain measured values for display;
     * they cannot support a comparison. Signed metrics (e.g. net revenue)
     * remain valid. Source adapters decide when a negative value is invalid.
     *
     * @param mixed  $value  Observed value.
     * @param string $status Evidence status supplied by the source.
     * @return array
     */
    public static function metric_observation( $value, $status = 'measured' ) {
        $number = is_numeric( $value ) && is_finite( (float) $value ) ? (float) $value : null;
        if ( in_array( $status, array( 'measured', 'measured_zero' ), true ) ) {
            $status = null === $number ? 'unavailable' : ( 0.0 === $number ? 'measured_zero' : 'measured' );
        } elseif ( ! in_array( $status, array( 'incomplete', 'stale' ), true ) ) {
            $number = null;
            $status = in_array( $status, array( 'unavailable', 'not_observed', 'failed' ), true ) ? $status : 'unavailable';
        }
        return array( 'value' => $number, 'status' => $status );
    }

    /**
     * Common comparison contract. A zero denominator permits an absolute
     * change, never a percentage or a claim that an entity is new.
     * Period/source compatibility must be established by the caller.
     *
     * @param mixed  $current         Current observation.
     * @param mixed  $previous        Previous observation.
     * @param bool   $comparable      Whether source/period are comparable.
     * @param string $current_status  Current evidence status.
     * @param string $previous_status Previous evidence status.
     * @return array
     */
    public static function metric_comparison( $current, $previous, $comparable = true, $current_status = 'measured', $previous_status = 'measured' ) {
        $now = self::metric_observation( $current, $current_status );
        $old = self::metric_observation( $previous, $previous_status );
        $comparison = array( 'status' => 'not_comparable', 'reason' => '', 'absolute_change' => null, 'percent_change' => null );
        if ( ! $comparable ) {
            $comparison['reason'] = 'period_or_source_not_comparable';
        } elseif ( ! in_array( $now['status'], array( 'measured', 'measured_zero' ), true ) ) {
            $comparison['reason'] = 'current_' . $now['status'];
        } elseif ( ! in_array( $old['status'], array( 'measured', 'measured_zero' ), true ) ) {
            $comparison['reason'] = 'previous_' . $old['status'];
        } else {
            $delta = $now['value'] - $old['value'];
            if ( ! is_finite( $delta ) ) {
                $comparison['reason'] = 'non_finite_change';
            } else {
                $comparison['absolute_change'] = $delta;
                if ( 0.0 === $old['value'] ) {
                    $comparison['status'] = 'zero_baseline';
                    $comparison['reason'] = 'previous_measured_zero';
                } else {
                    $percent = 100 * ( $delta / abs( $old['value'] ) );
                    if ( is_finite( $percent ) ) {
                        $comparison['status'] = 'valid';
                        $comparison['percent_change'] = $percent;
                    } else {
                        $comparison['reason'] = 'non_finite_percentage';
                        $comparison['absolute_change'] = null;
                    }
                }
            }
        }
        return array( 'current' => $now, 'previous' => $old, 'comparison' => $comparison );
    }

    /** GSC position and CTR are undefined without observed impressions. */
    public static function gsc_metric( array $row, $metric ) {
        $value = self::number( $row[$metric] ?? null );
        if ( in_array( $metric, array( 'position', 'ctr' ), true ) ) {
            $impressions = self::number( $row['impressions'] ?? null );
            if ( null === $impressions || 0.0 === $impressions || ( 'position' === $metric && 0.0 === $value ) ) {
                return null;
            }
        }
        return $value;
    }

    /** Compare only equivalent, complete property-total periods. No new queries. */
    public static function comparison_coverage( array $data ) {
        $coverage = array();
        foreach ( array( 'current', 'previous' ) as $key ) {
            $row = (array) ( $data[$key] ?? array() );
            $available = isset( $row['days_available'] ) ? (int) $row['days_available'] : null;
            $expected = isset( $row['days_expected'] ) ? (int) $row['days_expected'] : null;
            $coverage[$key] = array(
                'days_available' => $available, 'days_expected' => $expected,
                'complete' => 'gsc_property_web_final' === ( $row['source'] ?? '' )
                    && $expected > 0 && $available === $expected,
            );
        }
        $coverage['comparable'] = $coverage['current']['complete'] && $coverage['previous']['complete']
            && $coverage['current']['days_expected'] === $coverage['previous']['days_expected'];
        return $coverage;
    }

    /** Stored evidence is not a live connection or proof of complete coverage. */
    public static function capture_metadata( array $record, $now = null ) {
        $now = null === $now ? time() : (int) $now;
        $timestamp = (int) ( $record['observed_at'] ?? 0 );
        $period = self::window( $record['period'] ?? array() );
        $raw_latest = $record['latest_date'] ?? '';
        $latest = self::date( $raw_latest );
        $states = array( 'ok' => 'observed', 'partial' => 'partial', 'error' => 'failed', 'unavailable' => 'unavailable' );
        $out = array(
            'state' => $states[$record['state'] ?? ''] ?? 'unverified',
            'observed_at' => $timestamp > 0 ? $timestamp : null,
            'period' => $period, 'latest_date' => $latest ?: null,
            'freshness' => 'unknown', 'freshness_basis' => null,
            'complete' => null, 'live_connection_verified' => false,
        );
        if ( $timestamp > $now || ( $period && $period['end'] > gmdate( 'Y-m-d', $now ) )
            || ( '' !== $raw_latest && ( ! $latest || ! $period || $latest < $period['start'] || $latest > $period['end'] ) ) ) {
            $out['freshness'] = 'invalid';
        } elseif ( $timestamp > 0 && $period ) {
            $out['freshness_basis'] = $latest ? 'latest_observed_date' : 'period_end_only';
            $date = $latest ?: $period['end'];
            $out['freshness'] = $now - $timestamp > self::MAX_AGE || strtotime( $date . ' 23:59:59 UTC' ) < $now - self::MAX_AGE ? 'stale' : 'recent';
        }
        if ( 'observed' === $out['state'] && ! $period ) {
            $out['state'] = 'unverified';
        }
        return $out;
    }

    public static function assessment( array $record, $now = null ) {
        $meta = self::capture_metadata( $record, $now );
        $timestamp = $meta['observed_at'];
        if ( ! $timestamp ) {
            return array( 'status' => 'skip', 'message' => __( 'Sin evidencia de recopilación desde esta versión. Actualiza la fuente y vuelve a comprobar.', 'taxocommerce-google-bing' ) );
        }
        $detail = gmdate( 'Y-m-d H:i', $timestamp ) . ' UTC';
        if ( $meta['period'] ) {
            $detail .= ' · ' . $meta['period']['start'] . ' / ' . $meta['period']['end'];
        }
        if ( $meta['latest_date'] ) {
            $detail .= ' · ' . $meta['latest_date'];
        }
        if ( ! empty( $record['errors'] ) ) {
            $detail .= ' · ' . implode( ', ', (array) $record['errors'] );
        }
        if ( in_array( $meta['state'], array( 'failed', 'partial' ), true ) || 'invalid' === $meta['freshness'] ) {
            return array( 'status' => 'fail', 'message' => __( 'Última recopilación fallida, parcial o con fechas incoherentes:', 'taxocommerce-google-bing' ) . ' ' . $detail );
        }
        if ( 'observed' !== $meta['state'] || 'recent' !== $meta['freshness'] ) {
            return array( 'status' => 'skip', 'message' => __( 'Fuente no disponible o evidencia antigua o insuficiente; no acredita una conexión actual.', 'taxocommerce-google-bing' ) . ' ' . $detail );
        }
        return array( 'status' => 'pass', 'message' => __( 'Última recopilación observada correcta (no es una prueba HTTP en directo ni garantiza cobertura):', 'taxocommerce-google-bing' ) . ' ' . $detail );
    }

    public static function manual_check( $source, $record = null ) {
        $record = is_array( $record ) ? $record : self::evidence( 'manual_' . $source );
        if ( 'ok' === ( $record['state'] ?? '' ) ) {
            $period = self::window( $record['period'] ?? array() );
            $saved = null;
            if ( $period ) {
                if ( 'chatgpt' === $source && is_callable( array( 'TaxoCommerce_Insights_ChatGPT_Search', 'latest' ) ) ) {
                    $saved = TaxoCommerce_Insights_ChatGPT_Search::latest();
                } elseif ( 'chatgpt' !== $source && is_callable( array( 'TaxoCommerce_Google_Bing_Reports', 'get_saved_snapshot' ) ) ) {
                    $saved = TaxoCommerce_Google_Bing_Reports::get_saved_snapshot( $source, $period['start'], $period['end'] );
                }
            }
            $valid = is_array( $saved ) && $period === self::window( $saved['current'] ?? $saved['period'] ?? array() );
            // ChatGPT stores metrics in current, and dates separately in period.
            if ( 'chatgpt' === $source ) {
                $valid = is_array( $saved ) && $period === self::window( $saved['period'] ?? array() );
            }
            if ( $valid && is_callable( array( 'TaxoCommerce_Google_Bing_Connections', 'report_connection_signature' ) ) ) {
                $signature = TaxoCommerce_Google_Bing_Connections::report_connection_signature( $source );
                $valid = '' !== $signature && hash_equals( $signature, (string) ( $saved['connection_signature'] ?? '' ) );
            }
            if ( ! $valid ) {
                return array( 'status' => 'fail', 'message' => __( 'El informe de la última descarga no puede recuperarse del almacén con el periodo y la conexión actuales.', 'taxocommerce-google-bing' ) );
            }
        }
        return self::assessment( $record );
    }

    /** Shared connection-scoped capture context; each record is read once. */
    public static function capture_context( $days ) {
        $ga4 = self::evidence( 'ga4_' . $days );
        $records = array( 'ga4_analyst' => $ga4, 'bing_analyst' => self::evidence( 'bing_analyst' ) );
        foreach ( array( 'search', 'analytics', 'bing', 'chatgpt' ) as $source ) {
            $records[$source] = self::evidence( 'manual_' . $source );
        }
        $checks = array();
        $details = array();
        $now = time();
        foreach ( $records as $source => $record ) {
            $manual = ! in_array( $source, array( 'ga4_analyst', 'bing_analyst' ), true );
            $checks[$source] = $manual ? self::manual_check( $source, $record ) : self::assessment( $record, $now );
            $details[$source] = self::capture_metadata( $record, $now );
            $details[$source]['capture_status'] = $checks[$source]['status'];
            if ( 'fail' === $checks[$source]['status'] && 'observed' === $details[$source]['state'] ) {
                $details[$source]['state'] = 'failed';
            }
        }
        return array( 'ga4' => $ga4, 'capture' => $checks, 'details' => $details );
    }

    /** Local property and selected window only. No provider report generation. */
    public static function local_gsc_window( $days ) {
        $property = function_exists( 'seo_analista_resolve_property_id' ) ? seo_analista_resolve_property_id() : '';
        $period = $property && function_exists( 'seo_analista_period' ) ? (array) seo_analista_period( $property, $days ) : array();
        return array(
            'property' => $property,
            'period' => self::window( array( 'start' => $period['date_from'] ?? '', 'end' => $period['date_to'] ?? '' ) ),
        );
    }

    /** Read-only, bounded WooCommerce CRUD query. No order/customer IDs exported. */
    public static function paid_orders( array $period, $timezone ) {
        if ( ! self::window( $period ) || ! $timezone || ! function_exists( 'wc_get_orders' ) || ! function_exists( 'wc_get_order_statuses' ) ) {
            return array( 'available' => false );
        }
        try {
            $tz = new DateTimeZone( $timezone );
            $start = new DateTimeImmutable( $period['start'] . ' 00:00:00', $tz );
            $end = ( new DateTimeImmutable( $period['end'] . ' 00:00:00', $tz ) )->modify( '+1 day' )->modify( '-1 second' );
            $orders = wc_get_orders( array(
                'type' => 'shop_order', 'status' => array_keys( wc_get_order_statuses() ),
                'date_paid' => $start->getTimestamp() . '...' . $end->getTimestamp(),
                'limit' => 501, 'return' => 'objects',
            ) );
            if ( ! is_array( $orders ) || count( $orders ) > 500 ) {
                return array( 'available' => false, 'limit_reached' => true );
            }
            $paid = 0;
            $other = 0;
            foreach ( $orders as $order ) {
                $date = $order->get_date_paid();
                if ( ! $date || $date->getTimestamp() < $start->getTimestamp() || $date->getTimestamp() > $end->getTimestamp() ) {
                    return array( 'available' => false );
                }
                if ( $order->is_paid() ) {
                    ++$paid;
                } else {
                    ++$other;
                }
            }
            return array( 'available' => true, 'paid_status' => $paid, 'other_status_with_paid_date' => $other );
        } catch ( Throwable $error ) {
            return array( 'available' => false );
        }
    }

    private static function finding( $code, $state, $message, array $values = array() ) {
        return array( 'code' => $code, 'state' => $state, 'message' => $message, 'values' => $values );
    }

    public static function compare( array $ga4, array $gsc, array $orders ) {
        $period = self::window( $ga4['period'] ?? array() );
        if ( ! $period || ! in_array( $ga4['state'] ?? '', array( 'ok', 'partial' ), true ) ) {
            return array( self::finding( 'ga4_missing', 'unavailable', __( 'No hay evidencia utilizable de GA4 para este periodo. Ejecuta el informe de Resumen.', 'taxocommerce-google-bing' ) ) );
        }
        $findings = array();
        $same = $period === self::window( $gsc );
        $findings[] = self::finding( 'periods', $same ? 'ok' : 'unavailable',
            $same ? __( 'Las ventanas de GA4 y Search Console coinciden; esto no acredita cobertura completa. Clics y sesiones son métricas distintas.', 'taxocommerce-google-bing' )
                : __( 'Las ventanas no coinciden o falta una fuente. No comparar directamente clics y sesiones.', 'taxocommerce-google-bing' ),
            array( 'ga4' => $period, 'gsc' => self::window( $gsc ) ) );
        $metrics = (array) ( $ga4['metrics'] ?? array() );
        $f = (array) ( $ga4['funnel'] ?? array() );
        $sessions = self::number( $metrics['sessions'] ?? null );
        $purchases = self::number( $metrics['purchases'] ?? null );
        $channels = self::number( $ga4['channel_sessions'] ?? null );
        $findings[] = self::finding( 'session_totals', null === $sessions || null === $channels ? 'unavailable' : ( $sessions === $channels ? 'ok' : 'review' ),
            __( 'Comparar sesiones totales con suma de canales completos; límites de filas y umbrales pueden explicar diferencias.', 'taxocommerce-google-bing' ),
            array( 'sessions' => $sessions, 'channels' => $channels ) );
        $checkout = self::number( $f['begin_checkout'] ?? null );
        $shipping = self::number( $f['add_shipping_info'] ?? null );
        $payment = self::number( $f['add_payment_info'] ?? null );
        $findings[] = self::finding( 'funnel_events', null === $checkout || null === $shipping || null === $payment ? 'unavailable' : ( $checkout > 0 && ( 0.0 === $shipping || 0.0 === $payment ) ? 'review' : 'ok' ),
            __( 'Revisar eventos de envío y pago cuando hay inicios de compra. No todas las compras requieren ambos pasos; los eventos no son usuarios únicos.', 'taxocommerce-google-bing' ), $f );
        $event_purchases = self::number( $f['purchase'] ?? null );
        $findings[] = self::finding( 'purchase_events', null === $purchases || null === $event_purchases ? 'unavailable' : ( $purchases === $event_purchases ? 'ok' : 'review' ),
            __( 'Contrastar ecommercePurchases y eventos purchase. No sustituir una métrica ausente por la otra.', 'taxocommerce-google-bing' ),
            array( 'ecommerce_purchases' => $purchases, 'purchase_events' => $event_purchases ) );
        $paid = ! empty( $orders['available'] ) ? self::number( $orders['paid_status'] ?? null ) : null;
        $findings[] = self::finding( 'woocommerce', null === $paid || null === $purchases ? 'unavailable' : ( $paid === $purchases ? 'ok' : 'review' ),
            __( 'WooCommerce: pedidos con fecha de pago y estado pagado frente a compras GA4. Consentimiento, atribución, cancelaciones y estados pueden explicar diferencias; no verifica liquidaciones bancarias.', 'taxocommerce-google-bing' ),
            array( 'ga4_purchases' => $purchases, 'woocommerce_paid_status' => $paid, 'other_status_with_paid_date' => $orders['other_status_with_paid_date'] ?? null ) );
        $chat = (array) ( $ga4['chatgpt'] ?? array() );
        $chat_sessions = self::number( $chat['sessions'] ?? null );
        $chat_purchases = self::number( $chat['purchases'] ?? null );
        $findings[] = self::finding( 'chatgpt_attribution', null === $chat_sessions || null === $chat_purchases || null === $sessions || null === $purchases ? 'unavailable' : ( $chat_sessions > $sessions || $chat_purchases > $purchases ? 'review' : 'ok' ),
            __( 'Tráfico y compras atribuidos por sessionSource a chatgpt.com/chat.openai.com. No equivale a impresiones, clics orgánicos ni atribución causal de OpenAI.', 'taxocommerce-google-bing' ), $chat );
        return $findings;
    }

    /**
     * Read the individual reports already collected with current credentials.
     * Retain their original periods; never mix totals from different windows.
     * No network requests or credential data in this exported context.
     */
    public static function individual_reports() {
        $out = array();
        foreach ( array( 'search', 'analytics', 'bing', 'chatgpt' ) as $source ) {
            $entry = 'chatgpt' === $source
                ? ( is_callable( array( 'TaxoCommerce_Insights_ChatGPT_Search', 'analysis_snapshot' ) ) ? TaxoCommerce_Insights_ChatGPT_Search::analysis_snapshot() : null )
                : ( is_callable( array( 'TaxoCommerce_Google_Bing_Reports', 'analysis_snapshot' ) ) ? TaxoCommerce_Google_Bing_Reports::analysis_snapshot( $source ) : null );
            $period = self::window( $entry['period'] ?? $entry['current'] ?? array() );
            $item = array( 'available'=> is_array( $entry ) && ! empty( $period ), 'period'=>$period,
                'downloaded_at'=> (int) ( $entry['downloaded_at'] ?? 0 ), 'metrics'=>array() );
            if ( $item['available'] ) {
                $data = (array) ( $entry['data'] ?? array() );
                if ( 'chatgpt' === $source ) {
                    foreach ( array( 'sessions', 'users', 'engaged_sessions', 'pageviews' ) as $metric ) {
                        $item['metrics'][$metric] = self::number( $entry['current'][$metric] ?? null );
                    }
                } elseif ( 'bing' === $source ) {
                    foreach ( array( 'clicks', 'impressions', 'ctr' ) as $metric ) {
                        $item['metrics'][$metric] = self::number( $data['traffic']['current'][$metric] ?? null );
                    }
                } elseif ( 'search' === $source ) {
                    foreach ( array( 'clicks', 'impressions', 'ctr', 'position' ) as $metric ) {
                        $item['metrics'][$metric] = self::number( $data['summary']['current'][$metric] ?? null );
                    }
                } elseif ( 'analytics' === $source ) {
                    foreach ( array( 'sessions'=>'sessions', 'users'=>'activeUsers', 'pageviews'=>'screenPageViews', 'purchases'=>'ecommercePurchases' ) as $metric => $field ) {
                        $item['metrics'][$metric] = self::number( $data['summary']['current'][$field] ?? null );
                    }
                }
                $item['partial'] = ! empty( $data['warnings'] );
            }
            $out[$source] = $item;
        }
        return $out;
    }

    public static function build( $days ) {
        $days = in_array( (int) $days, array( 28, 60, 90 ), true ) ? (int) $days : 28;
        $context = self::capture_context( $days );
        $ga4 = $context['ga4'];
        $gsc = self::local_gsc_window( $days )['period'];
        $fresh = 'recent' === $context['details']['ga4_analyst']['freshness']
            && in_array( $context['details']['ga4_analyst']['state'], array( 'observed', 'partial' ), true );
        $orders = $fresh && null !== self::number( $ga4['metrics']['purchases'] ?? null )
            ? self::paid_orders( self::window( $ga4['period'] ?? array() ), $ga4['timezone'] ?? '' ) : array( 'available' => false );
        return array( 'schema' => 1, 'generated_at' => gmdate( 'c' ), 'days' => $days, 'capture' => $context['capture'],
            'capture_details' => $context['details'], 'ga4' => $ga4, 'gsc_period' => $gsc, 'orders' => $orders,
            'individual_reports' => self::individual_reports(), 'findings' => self::compare( $fresh ? $ga4 : array(), $gsc, $orders ) );
    }

    public static function render( array $report ) {
        echo '<h2>' . esc_html__( 'Calidad y coherencia de datos', 'taxocommerce-google-bing' ) . '</h2><p>'
            . esc_html__( 'Contrastes sobre datos recibidos. Una discrepancia requiere revisión; no demuestra un fallo comercial. Los datos ausentes no se consideran cero.', 'taxocommerce-google-bing' ) . '</p>';
        $labels = array( 'ok' => __( 'Coherente', 'taxocommerce-google-bing' ), 'review' => __( 'Revisar', 'taxocommerce-google-bing' ), 'unavailable' => __( 'No evaluable', 'taxocommerce-google-bing' ) );
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Comprobación', 'taxocommerce-google-bing' ) . '</th><th>' . esc_html__( 'Estado', 'taxocommerce-google-bing' ) . '</th><th>' . esc_html__( 'Evidencia', 'taxocommerce-google-bing' ) . '</th></tr></thead><tbody>';
        foreach ( $report['findings'] as $row ) {
            echo '<tr><td>' . esc_html( $row['message'] ) . '</td><td><strong>' . esc_html( $labels[$row['state']] ?? $row['state'] ) . '</strong></td><td><code>' . esc_html( wp_json_encode( $row['values'], JSON_UNESCAPED_UNICODE ) ) . '</code></td></tr>';
        }
        echo '</tbody></table>';
    }
}
