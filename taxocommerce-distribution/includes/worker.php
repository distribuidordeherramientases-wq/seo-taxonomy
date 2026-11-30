<?php
/**
 * Independent bounded worker for TaxoCommerce Distribution.
 */

defined( 'ABSPATH' ) || exit;

const TCDIST_WORKER_HOOK = 'taxocommerce_distribution_feed_worker';
const TCDIST_FEED_WATCHDOG_HOOK = 'taxocommerce_distribution_feed_watchdog';

function tcdist_process_settings() {
    return array(
        'enabled'          => 1,
        'commercial_feeds' => 1,
    );
}

function tcdist_process_state() {
    $state = get_option( 'tcdist_worker_state', array() );
    return is_array( $state ) ? $state : array();
}

function tcdist_process_save_state( $patch ) {
    $state = array_merge( tcdist_process_state(), is_array( $patch ) ? $patch : array() );
    update_option( 'tcdist_worker_state', $state, false );
    return $state;
}

function tcdist_process_managed_update( $key, $patch ) {
    $all = get_option( 'tcdist_worker_components', array() );
    $all = is_array( $all ) ? $all : array();
    $all[ sanitize_key( (string) $key ) ] = is_array( $patch ) ? $patch : array();
    update_option( 'tcdist_worker_components', $all, false );
}

function tcdist_process_log( $level, $code, $message, $component = '', $context = array() ) {
    tcdist_process_save_state(
        array(
            'last_event' => array(
                'level'     => sanitize_key( (string) $level ),
                'code'      => sanitize_key( (string) $code ),
                'message'   => sanitize_text_field( (string) $message ),
                'component' => sanitize_text_field( (string) $component ),
                'at'        => time(),
            ),
        )
    );
}

function tcdist_processes_state( $code, $label, $tone ) {
    return array(
        'code'  => sanitize_key( (string) $code ),
        'label' => sanitize_text_field( (string) $label ),
        'tone'  => sanitize_key( (string) $tone ),
    );
}

function tcdist_processes_format_age( $seconds ) {
    $seconds = max( 0, absint( $seconds ) );
    if ( $seconds < 60 ) {
        return $seconds . ' s';
    }
    if ( $seconds < HOUR_IN_SECONDS ) {
        return floor( $seconds / MINUTE_IN_SECONDS ) . ' min';
    }
    return floor( $seconds / HOUR_IN_SECONDS ) . ' h';
}

/**
 * Schedule the next bounded window.
 */
function tcdist_process_nudge( $delay = 0, $source = '' ) {
    $delay = max( 0, absint( $delay ) );
    $timestamp = time() + max( 1, $delay );

    $existing = wp_next_scheduled( TCDIST_WORKER_HOOK );
    if ( ! $existing ) {
        $scheduled = wp_schedule_single_event( $timestamp, TCDIST_WORKER_HOOK, array(), true );
        if ( is_wp_error( $scheduled ) || ! $scheduled ) {
            tcdist_process_save_state( array( 'next_run_at' => 0, 'schedule_error' => 1 ) );
            return false;
        }
    } else {
        $timestamp = $existing;
    }
    tcdist_process_save_state(
        array(
            'next_run_at' => $timestamp,
            'source'      => sanitize_key( (string) $source ),
            'schedule_error' => 0,
        )
    );
    return true;
}

function tcdist_process_arm_watchdog( $run_id ) {
    $args = array( (string) $run_id );
    if ( wp_next_scheduled( TCDIST_FEED_WATCHDOG_HOOK, $args ) ) {
        return true;
    }
    $scheduled = wp_schedule_single_event( time() + 60, TCDIST_FEED_WATCHDOG_HOOK, $args, true );
    return ! is_wp_error( $scheduled ) && true === $scheduled;
}

function tcdist_distribution_feed_watchdog( $run_id ) {
    $state = tcdist_feed_state();
    if ( 'running' === ( $state['status'] ?? '' ) && (string) $run_id === (string) ( $state['run_id'] ?? '' ) ) {
        tcdist_process_arm_watchdog( $run_id );
        tcdist_distribution_feed_worker_tick();
    }
}
add_action( TCDIST_FEED_WATCHDOG_HOOK, 'tcdist_distribution_feed_watchdog', 10, 1 );

function tcdist_process_start( $force = false, $source = '' ) {
    tcdist_process_nudge( 0, $source );
    return true;
}

/**
 * One worker window. The migrated feed engine keeps its adaptive batch sizing,
 * lock, cursor, atomic final publication and failure semantics.
 */
function tcdist_distribution_feed_worker_tick() {
    if ( ! function_exists( 'tcdist_feed_run_manager_slice' ) ) {
        return;
    }

    $state = tcdist_feed_state();
    if ( 'running' !== sanitize_key( (string) ( $state['status'] ?? '' ) ) ) {
        return;
    }

    $due = absint( $state['not_before'] ?? 0 );
    if ( $due > time() ) {
        tcdist_process_nudge( $due - time(), 'adaptive_wait' );
        return;
    }

    $ran = tcdist_feed_run_manager_slice( 15, 'distribution_worker' );

    $after = tcdist_feed_state();
    if ( 'running' === sanitize_key( (string) ( $after['status'] ?? '' ) ) ) {
        $next_due = absint( $after['not_before'] ?? 0 );
        tcdist_process_nudge( max( $ran ? 1 : 15, $next_due - time() ), 'distribution_worker' );
    }
}
add_action( TCDIST_WORKER_HOOK, 'tcdist_distribution_feed_worker_tick' );

/**
 * Browser/admin pulse compatibility.
 */
add_action(
    'admin_init',
    static function () {
        if ( ! function_exists( 'tcdist_feed_state' ) ) {
            return;
        }
        $state = tcdist_feed_state();
        if ( 'running' === sanitize_key( (string) ( $state['status'] ?? '' ) ) && ! wp_next_scheduled( TCDIST_WORKER_HOOK ) ) {
            tcdist_process_nudge( max( 1, absint( $state['not_before'] ?? 0 ) - time() ), 'admin_recovery' );
        }
    },
    50
);
