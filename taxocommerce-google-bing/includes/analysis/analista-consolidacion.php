<?php
/**
 * Bounded, read-only reuse of specialist observations in executive context.
 * Never use rolling snapshots as calendar totals or infer a live connection.
 *
 * @package TaxoCommerce_Insights
 */
defined( 'ABSPATH' ) || exit;

function taxocommerce_insights_context_site() {
    $url = function_exists( 'home_url' ) ? home_url( '/' ) : '';
    return $url ? hash( 'sha256', $url . '|' . ( function_exists( 'get_current_blog_id' ) ? get_current_blog_id() : 0 ) ) : '';
}

/** Configuration identity only, not a credential or proof of connection. */
function taxocommerce_insights_context_merchant( array $settings ) {
    $account = is_callable( array( 'TaxoCommerce_Google_Bing_Merchant', 'account' ) )
        ? TaxoCommerce_Google_Bing_Merchant::account() : '';
    if ( '' === $account || ! $settings || ! function_exists( 'wp_json_encode' ) ) {
        return '';
    }
    $scope = wp_json_encode( array( $account, $settings ) );
    return is_string( $scope ) ? hash( 'sha256', $scope ) : '';
}

/** Validate the actual timestamp, not a date normalized from malformed input. */
function taxocommerce_insights_context_timestamp( $value, $local = false ) {
    if ( ! is_string( $value ) || '' === $value ) {
        return null;
    }
    $format = $local ? 'Y-m-d H:i:s' : DATE_ATOM;
    $zone = $local && function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
    $date = DateTimeImmutable::createFromFormat( '!' . $format, $value, $zone );
    return $date && $date->format( $format ) === $value ? $date->getTimestamp() : null;
}

function taxocommerce_insights_context_recent( $value, $now, $max_age = 900, $local = false ) {
    $timestamp = taxocommerce_insights_context_timestamp( $value, $local );
    return null !== $timestamp && $timestamp <= $now && $now - $timestamp < $max_age;
}

/**
 * Each source has its own scope. Reuse an observation, never the whole
 * report. Old reports without the new identity are intentionally ineligible.
 */
function taxocommerce_insights_context_candidate( array $saved, $report, $field, $now ) {
    $contract = (array) ( $saved['report_contract'] ?? array() );
    $site = taxocommerce_insights_context_site();
    if ( '' === $site || 'taxocommerce-insights-report' !== ( $saved['schema']['name'] ?? '' )
        || 1 !== ( $saved['schema']['version'] ?? null ) || $report !== ( $saved['report'] ?? '' )
        || 1 !== ( $contract['schema_version'] ?? null ) || $report !== ( $contract['report'] ?? '' )
        || 'structured' !== ( $contract['format'] ?? '' ) || '/' . $field !== ( $contract['data_path'] ?? '' )
        || $site !== ( $contract['context_identity']['site'] ?? '' )
        || ( $saved['generated_at'] ?? null ) !== ( $contract['generated_at'] ?? null )
        || ! taxocommerce_insights_context_recent( $saved['generated_at'] ?? null, $now )
        || ! is_array( $saved[$field] ?? null ) ) {
        return array();
    }
    return $saved[$field];
}

/** Default 28-day slot first; at most three stored options, no generation. */
function taxocommerce_insights_context_find( $report, $field, $accept, $now ) {
    if ( ! function_exists( 'taxocommerce_insights_last_report_export' ) ) {
        return array();
    }
    foreach ( array( 28, 60, 90 ) as $days ) {
        $saved = taxocommerce_insights_last_report_export( $report, $days );
        $data = is_array( $saved ) ? taxocommerce_insights_context_candidate( $saved, $report, $field, $now ) : array();
        if ( $data && call_user_func( $accept, $data, $saved ) ) {
            return array( 'data' => $data, 'generated_at' => $saved['generated_at'], 'report' => $report, 'slot_days' => $days );
        }
    }
    return array();
}

/** Accept enough of the identical ordered supplier sample, not live stock. */
function taxocommerce_insights_context_supplier_valid( array $data, $now ) {
    $scope = (array) ( $data['scope'] ?? array() );
    $summary = (array) ( $data['summary'] ?? array() );
    $rows = $data['rows'] ?? null;
    if ( 'supplier_inventory_snapshot' !== ( $data['kind'] ?? '' ) || 'local_supplier_catalog' !== ( $data['source'] ?? '' )
        || 'observed' !== ( $data['state'] ?? '' ) || ! taxocommerce_insights_context_recent( $data['read_at'] ?? null, $now )
        || false !== ( $scope['requested_period_applies'] ?? null )
        || 'observed' !== ( $scope['table_state'] ?? '' ) || 'observed' !== ( $scope['totals_state'] ?? '' )
        || 'observed' !== ( $scope['detail_state'] ?? '' ) || (int) ( $scope['detail_limit'] ?? 0 ) < 10
        || ! is_array( $rows ) || count( $rows ) !== ( $scope['detail_rows'] ?? null ) ) {
        return false;
    }
    foreach ( array( 'total', 'providers', 'linked_rows' ) as $key ) {
        if ( ! is_int( $summary[$key] ?? null ) || $summary[$key] < 0 ) {
            return false;
        }
    }
    $providers = $summary['providers'];
    return $summary['linked_rows'] <= $summary['total'] && count( $rows ) <= $providers
        && count( $rows ) >= min( 10, $providers )
        && ( $scope['detail_complete'] ?? null ) === ( count( $rows ) === $providers );
}

/** Use the exact same unfiltered, bounded specialist projection. */
function taxocommerce_insights_context_trends_valid( array $data, $now ) {
    $items = $data['items'] ?? null;
    return 'observed_sample' === ( $data['state'] ?? '' )
        && taxocommerce_insights_context_recent( $data['read_at'] ?? null, $now )
        && false === ( $data['scope_filtered'] ?? null ) && false === ( $data['requested_gsc_period_applies'] ?? null )
        && 'provider_type_round_robin_from_bounded_radar_first_sample' === ( $data['selection'] ?? '' )
        && 500 === ( $data['read_limit'] ?? null ) && (int) ( $data['export_limit'] ?? 0 ) >= 8
        && is_array( $items ) && count( $items ) === ( $data['exported'] ?? null )
        && is_int( $data['sample_rows'] ?? null ) && $data['sample_rows'] >= count( $items )
        && $data['sample_rows'] <= 500;
}

/** Catalog has an independent rolling context, not a substitute for calendar metrics. */
function taxocommerce_insights_context_catalog_valid( array $data, array $saved, $property, $cutoff ) {
    $period = (array) ( $data['period'] ?? array() );
    $windows = (array) ( $saved['report_contract']['period']['windows'] ?? array() );
    $current = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['date_from'] ?? '', 'end' => $period['date_to'] ?? '' ) );
    $prior = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['previous_date_from'] ?? '', 'end' => $period['previous_date_to'] ?? '' ) );
    $coverage = (array) ( $data['gsc_property_coverage'] ?? array() );
    $scope = (array) ( $data['scope'] ?? array() );
    if ( '' === $property || '' === $cutoff || 'catalog_evidence' !== ( $data['kind'] ?? '' )
        || $property !== ( $data['property_fingerprint'] ?? '' )
        || $property !== ( $saved['report_contract']['sources']['gsc']['property_fingerprint'] ?? '' )
        || empty( $data['gsc_ready'] ) || ! $current || ! $prior || $cutoff !== $current['end']
        || $current !== ( $windows['gsc_current'] ?? null ) || $prior !== ( $windows['gsc_previous'] ?? null )
        || empty( $coverage['comparable'] ) || empty( $coverage['current']['complete'] ) || empty( $coverage['previous']['complete'] )
        || 'observed_sample' !== ( $scope['current_state'] ?? '' ) || 'observed_sample' !== ( $scope['previous_state'] ?? '' )
        || false !== ( $scope['exhaustive'] ?? null ) || 'observed' !== ( $data['catalog']['category_state'] ?? '' )
        || ! is_array( $data['summary'] ?? null ) || ! is_array( $data['categories'] ?? null ) ) {
        return false;
    }
    $start = new DateTimeImmutable( $current['start'] );
    $end = new DateTimeImmutable( $current['end'] );
    $old_start = new DateTimeImmutable( $prior['start'] );
    $old_end = new DateTimeImmutable( $prior['end'] );
    $days = $start->diff( $end )->days + 1;
    return $old_end->modify( '+1 day' )->format( 'Y-m-d' ) === $current['start']
        && $days === $old_start->diff( $old_end )->days + 1
        && $days === ( $coverage['current']['days_expected'] ?? null )
        && $days === ( $coverage['previous']['days_expected'] ?? null );
}

/** Only an observed Merchant subset, for its own account and configuration. */
function taxocommerce_insights_context_competition_valid( array $data, array $saved, $fingerprint ) {
    return '' !== $fingerprint
        && $fingerprint === ( $saved['report_contract']['context_identity']['merchant_scope'] ?? '' )
        && $fingerprint === taxocommerce_insights_context_merchant( (array) ( $data['configuration'] ?? array() ) )
        && 2 === ( $data['schema']['version'] ?? null ) && 1 === ( $data['evidence_version'] ?? null )
        && true === ( $data['evidence_scope']['scope_resolved'] ?? null );
}

function taxocommerce_insights_context_merchant_source( array $data, $source, $rows_key, $signal, $now ) {
    $source_data = (array) ( $data['sources'][$source] ?? array() );
    $rows = $data[$rows_key] ?? null;
    $state = $source_data['status'] ?? 'unavailable';
    $date = $source_data['updated_at'] ?? '';
    $out = array( 'state' => 'unverified', 'source_status' => $state, 'complete' => null, 'observed_at' => null, 'rows' => array() );
    if ( ! in_array( $signal, (array) ( $data['configuration']['signals'] ?? array() ), true ) ) {
        $out['state'] = 'not_selected';
        return $out;
    }
    if ( ! in_array( $state, array( 'available', 'partial', 'no_data', 'no_sample_rows' ), true ) || ! is_array( $rows )
        || ! taxocommerce_insights_context_recent( $date, $now, TaxoCommerce_Insights_Data_Quality::MAX_AGE, true ) ) {
        return $out;
    }
    $complete = true === ( $source_data['complete'] ?? null ) && 'partial' !== $state;
    $out['state'] = $complete ? 'observed_sample' : 'partial';
    $out['complete'] = $complete;
    $out['observed_at'] = $date;
    $out['observation_timezone'] = function_exists( 'wp_timezone' ) ? wp_timezone()->getName() : 'UTC';
    $out['rows'] = array_slice( $rows, 0, 8 );
    $out['rows_are_exhaustive'] = false;
    return $out;
}
