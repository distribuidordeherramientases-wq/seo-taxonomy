<?php
/**
 * Site-local, read-only inventory of active application jobs and bounded
 * observation of actual PHP requests. No shell, process killing or job starts.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Active_Jobs {
    const PREFIX = 'tcs_live_exec_';
    const LIMIT = 50;
    private static $executions = array();

    public static function boot() {
        add_action( 'admin_init', array( __CLASS__, 'watch_admin_request' ), 99 );
        add_action( 'action_scheduler_before_execute', array( __CLASS__, 'before_action' ), 10, 1 );
        add_action( 'action_scheduler_after_execute', array( __CLASS__, 'after_action' ), 10, 1 );
        add_action( 'wp_loaded', array( __CLASS__, 'watch_cron' ), 99 );
        add_filter( 'taxocommerce_system_check_process_workers', array( __CLASS__, 'process_rows' ) );
        add_filter( 'taxocommerce_system_check_stop_worker', array( __CLASS__, 'process_stop' ), 10, 2 );
    }

    /** Only monitor potentially expensive operations of the plugin family. */
    private static function relevant( $hook ) {
        if ( ! preg_match( '/^(?:taxocommerce_|tcsup_|tcd_|tcdist_|tcsocial_|tccust_|tcs_|seo_)/', $hook ) ) {
            return false;
        }
        return (bool) preg_match( '/(?:scan|audit|check|batch|worker|process|import|export|sync|learn|train|assignment|assign|cleanup|tick|dispatch|stock|run|job|rotate|unused)/', $hook );
    }

    private static function begin( $kind, $hook ) {
        if ( ! self::relevant( $hook ) || isset( self::$executions[ $kind . ':' . $hook ] ) ) {
            return;
        }
        $key = self::PREFIX . str_replace( '-', '', wp_generate_uuid4() );
        $value = array(
            'kind' => $kind,
            'hook' => sanitize_key( $hook ),
            'started' => time(),
            'owner_id' => get_current_user_id(),
        );
        if ( ! add_option( $key, $value, '', false ) ) {
            return;
        }
        self::$executions[ $kind . ':' . $hook ] = $key;
        // shutdown also runs after a PHP fatal, but cannot terminate a running request.
        register_shutdown_function( static function () use ( $key ) {
            delete_option( $key );
        } );
    }

    private static function finish( $kind, $hook ) {
        $id = $kind . ':' . $hook;
        if ( isset( self::$executions[ $id ] ) ) {
            delete_option( self::$executions[ $id ] );
            unset( self::$executions[ $id ] );
        }
    }

    /** Instrument only heavy authenticated admin AJAX/post requests. */
    public static function watch_admin_request() {
        $script = isset( $_SERVER['SCRIPT_NAME'] ) && is_string( $_SERVER['SCRIPT_NAME'] )
            ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
        if ( ! in_array( $script, array( 'admin-ajax.php', 'admin-post.php' ), true ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only instrumentation of an operation name; it does not invoke it.
        $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
        if ( '' !== $action ) {
            self::begin( 'admin-ajax.php' === $script ? 'ajax' : 'post', $action );
        }
    }

    /** Observe Action Scheduler dispatch only; do not alter its retry policy. */
    public static function before_action( $id ) {
        if ( ! class_exists( 'ActionScheduler', false ) ) {
            return;
        }
        try {
            $action = ActionScheduler::store()->fetch_action( absint( $id ) );
            if ( is_object( $action ) && is_callable( array( $action, 'get_hook' ) ) ) {
                self::begin( 'scheduler', (string) $action->get_hook() );
            }
        } catch ( Throwable $error ) {
            // Diagnostics must never interrupt the queue.
        }
    }

    public static function after_action( $id ) {
        if ( ! class_exists( 'ActionScheduler', false ) ) {
            return;
        }
        try {
            $action = ActionScheduler::store()->fetch_action( absint( $id ) );
            if ( is_object( $action ) && is_callable( array( $action, 'get_hook' ) ) ) {
                self::finish( 'scheduler', (string) $action->get_hook() );
            }
        } catch ( Throwable $error ) {
            // The request-level shutdown handler still releases a record.
        }
    }

    /** On Cron requests, instrument registered family hooks without touching others. */
    public static function watch_cron() {
        if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON || ! function_exists( '_get_cron_array' ) ) {
            return;
        }
        $all = _get_cron_array();
        $seen = array();
        foreach ( (array) $all as $events ) {
            foreach ( (array) $events as $hook => $entries ) {
                if ( isset( $seen[ $hook ] ) || ! self::relevant( (string) $hook ) ) {
                    continue;
                }
                $seen[ $hook ] = true;
                add_action( $hook, static function () use ( $hook ) { self::begin( 'cron', $hook ); }, -999999, 0 );
                add_action( $hook, static function () use ( $hook ) { self::finish( 'cron', $hook ); }, 999999, 0 );
            }
        }
    }

    /** Live PHP snapshots: one indexed, bounded options query only on this admin tab. */
    public static function live() {
        global $wpdb;
        if ( ! current_user_can( 'manage_options' ) || ! isset( $wpdb->options ) ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Transient execution records must reflect current DB state; bounded indexed lookup, never cached.
        $records = $wpdb->get_col( $wpdb->prepare(
            'SELECT option_value FROM %i WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT %d',
            $wpdb->options,
            $wpdb->esc_like( self::PREFIX ) . '%',
            self::LIMIT
        ) );
        $rows = array();
        foreach ( (array) $records as $raw ) {
            $record = maybe_unserialize( $raw );
            if ( ! is_array( $record ) || empty( $record['hook'] ) || empty( $record['started'] ) ) {
                continue;
            }
            $rows[] = array(
                'hook' => sanitize_key( (string) $record['hook'] ),
                'kind' => sanitize_key( (string) ( $record['kind'] ?? '' ) ),
                'started' => absint( $record['started'] ),
                'stale' => time() - absint( $record['started'] ) > HOUR_IN_SECONDS,
            );
        }
        return $rows;
    }

    private static function state_row( $id, $label, $state, $owner, $stop, $processed = 0, $total = 0 ) {
        $status = sanitize_key( (string) ( $state['status'] ?? '' ) );
        if ( ! in_array( $status, array( 'running', 'waiting', 'paused', 'error', 'failed' ), true ) ) {
            return false;
        }
        $updated = absint( $state['updated'] ?? $state['last_tick'] ?? $state['updated_at'] ?? 0 );
        $detail = absint( $processed ) . '/' . absint( $total );
        if ( $updated ) {
            $detail .= ' · ' . sprintf(
                // translators: %s: the last recorded activity timestamp in UTC.
                __( 'Última actividad: %s UTC', 'taxocommerce-system-check' ),
                gmdate( 'Y-m-d H:i:s', $updated )
            );
            if ( 'running' === $status && time() - $updated > 300 ) {
                $detail .= ' · ' . __( 'Sin actividad reciente; comprobar el ejecutor', 'taxocommerce-system-check' );
            }
        } else {
            $detail .= ' · ' . __( 'Sin marca de actividad verificable', 'taxocommerce-system-check' );
        }
        return array(
            'id' => $id,
            'label' => $label,
            'status' => $status,
            'detail' => $detail,
            'can_stop' => $stop,
            'owner' => $owner,
        );
    }

    /** Persisted logical jobs; never conflate "running" with an active PHP PID. */
    public static function process_rows( $rows ) {
        if ( class_exists( 'TCSUP_Stock_Job', false ) && is_callable( array( 'TCSUP_Stock_Job', 'state' ) ) ) {
            $state = TCSUP_Stock_Job::state();
            $row = self::state_row(
                'supplier-stock:' . sanitize_text_field( (string) ( $state['token'] ?? '' ) ), __( 'Sincronización de stock de proveedores', 'taxocommerce-system-check' ),
                $state, 'taxocommerce-suppliers',
                in_array( $state['status'] ?? '', array( 'running', 'waiting', 'paused' ), true ),
                $state['processed'] ?? 0, $state['total'] ?? 0
            );
            if ( $row ) {
                $rows[] = $row;
            }
        }
        // Suppliers' inventory export has one private checkpoint per owner.
        // Discover owners from its bounded native queue; never enumerate users.
        if ( class_exists( 'TCSUP_Inventory_Export', false )
            && class_exists( 'ActionScheduler', false ) && function_exists( 'as_get_scheduled_actions' ) ) {
            try {
                $ids = as_get_scheduled_actions( array(
                    'hook' => 'tcsup_inventory_export_tick', 'status' => 'pending',
                    'per_page' => 20, 'orderby' => 'date', 'order' => 'ASC',
                ), 'ids' );
                $seen = array();
                foreach ( (array) $ids as $id ) {
                    $action = ActionScheduler::store()->fetch_action( absint( $id ) );
                    if ( ! is_object( $action ) || ! is_callable( array( $action, 'get_args' ) ) ) {
                        continue;
                    }
                    $args = $action->get_args();
                    $owner = absint( $args[0] ?? 0 );
                    $token = (string) ( $args[1] ?? '' );
                    if ( ! $owner || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) || isset( $seen[ $owner ] ) ) {
                        continue;
                    }
                    $seen[ $owner ] = true;
                    $state = get_option( 'tcsup_inventory_export_' . $owner, array() );
                    if ( ! is_array( $state ) || ! hash_equals( $token, (string) ( $state['token'] ?? '' ) ) ) {
                        continue;
                    }
                    $row = self::state_row(
                        'suppliers-export:' . $owner,
                        __( 'Exportación de inventario del proveedor', 'taxocommerce-system-check' ),
                        $state, 'taxocommerce-suppliers', false,
                        $state['rows'] ?? 0, $state['total'] ?? 0
                    );
                    if ( $row ) {
                        $rows[] = $row;
                    }
                }
            } catch ( Throwable $error ) {
                // Optional Action Scheduler cannot make the admin page fatal.
            }
        }
        if ( class_exists( 'TaxoCommerce_Images_Background', false )
            && is_callable( array( 'TaxoCommerce_Images_Background', 'modes' ) )
            && is_callable( array( 'TaxoCommerce_Images_Background', 'state' ) ) ) {
            foreach ( array_slice( TaxoCommerce_Images_Background::modes(), 0, 20 ) as $mode ) {
                $mode = sanitize_key( (string) $mode );
                $modern = is_callable( array( 'TaxoCommerce_Images_Background', 'process_state' ) );
                $state = $modern ? TaxoCommerce_Images_Background::process_state( $mode ) : TaxoCommerce_Images_Background::state( $mode );
                $run = (string) ( $state['run'] ?? '' );
                if ( '' === $run || ! preg_match( '/^[a-f0-9-]{36}$/i', $run ) ) {
                    continue;
                }
                $row = self::state_row(
                    'images:' . $mode . ':' . $run,
                    sprintf(
                        // translators: %s: the image processing mode, such as audit or assignment.
                        __( 'Imágenes: %s', 'taxocommerce-system-check' ),
                        str_replace( '_', ' ', $mode )
                    ),
                    $state, 'taxocommerce-images',
                    in_array( $state['status'] ?? '', $modern ? array( 'running', 'paused', 'error' ) : array( 'running', 'paused' ), true ),
                    $state['processed'] ?? 0, $state['total'] ?? 0
                );
                if ( $row ) {
                    $rows[] = $row;
                }
            }
        }
        return $rows;
    }

    /** Call the existing plugin-specific stop contract, never mutate its cursor. */
    public static function process_stop( $stopped, $id ) {
        if ( $stopped || ! current_user_can( 'manage_options' ) || ! is_string( $id ) ) {
            return $stopped;
        }
        if ( 0 === strpos( $id, 'supplier-stock:' ) && class_exists( 'TCSUP_Stock_Job', false )
            && is_callable( array( 'TCSUP_Stock_Job', 'command' ) ) ) {
            $state = TCSUP_Stock_Job::state();
            if ( ! in_array( $state['status'] ?? '', array( 'running', 'waiting', 'paused' ), true )
                || '' === (string) ( $state['token'] ?? '' )
                || ! hash_equals( 'supplier-stock:' . (string) $state['token'], $id ) ) {
                return false;
            }
            $result = TCSUP_Stock_Job::command( 'stop' );
            return ! is_wp_error( $result ) && 'stopped' === ( $result['status'] ?? '' );
        }
        if ( 0 === strpos( $id, 'images:' ) && class_exists( 'TaxoCommerce_Images_Background', false ) ) {
            $parts = explode( ':', $id, 3 );
            $mode = sanitize_key( (string) ( $parts[1] ?? '' ) );
            $run = (string) ( $parts[2] ?? '' );
            if ( ! in_array( $mode, TaxoCommerce_Images_Background::modes(), true ) ) {
                return false;
            }
            $modern = is_callable( array( 'TaxoCommerce_Images_Background', 'process_state' ) );
            $state = $modern ? TaxoCommerce_Images_Background::process_state( $mode ) : TaxoCommerce_Images_Background::state( $mode );
            if ( '' === $run || ! hash_equals( $run, (string) ( $state['run'] ?? '' ) )
                || ! in_array( $state['status'] ?? '', $modern ? array( 'running', 'paused', 'error' ) : array( 'running', 'paused' ), true ) ) {
                return false;
            }
            if ( $modern ) { return TaxoCommerce_Images_Background::stop( $mode, $run ); }
            TaxoCommerce_Images_Background::stop( $mode );
            return 'stopped' === ( TaxoCommerce_Images_Background::state( $mode )['status'] ?? '' );
        }
        return $stopped;
    }
}
