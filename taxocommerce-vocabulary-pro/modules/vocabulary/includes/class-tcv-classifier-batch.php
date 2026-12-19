<?php
/**
 * Resumable standalone catalogue classification with bounded CPU usage.
 *
 * No legacy bootstrap, external service or mandatory TaxoCommerce dependency.
 *
 * @package TaxoCommerceVocabulary
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Classifier_Batch {
    const OPTION = 'tcv_classifier_catalogue_job';
    const LOCK   = 'tcv_classifier_catalogue_lock';
    const HOOK   = 'tcv_classifier_catalogue_step';
    const CANCELLED_RUN = 'tcv_classifier_catalogue_cancelled_run';

    public static function boot() {
        add_action( 'init', array( __CLASS__, 'watchdog' ), 20 );
        add_action( self::HOOK, array( __CLASS__, 'step' ) );
        add_action( 'admin_post_tcv_classifier_job', array( __CLASS__, 'handle' ) );
        add_action( 'admin_post_tcv_classifier_approve', array( __CLASS__, 'approve' ) );
        add_action( 'admin_post_tcv_classifier_job_export', array( __CLASS__, 'export' ) );
    }

    /**
     * A deliberately conservative five-step budget. The actual CPU usage
     * depends on hosting and WP-Cron; this limits work, not server CPU percent.
     *
     * @return array{rows:int,seconds:int,delay:int}
     */
    public static function budget( $level ) {
        $levels = array(
            1 => array( 'rows' => 2,  'seconds' => 2,  'delay' => 120 ),
            2 => array( 'rows' => 5,  'seconds' => 3,  'delay' => 90 ),
            3 => array( 'rows' => 10, 'seconds' => 5,  'delay' => 60 ),
            4 => array( 'rows' => 20, 'seconds' => 8,  'delay' => 30 ),
            5 => array( 'rows' => 35, 'seconds' => 12, 'delay' => 15 ),
        );
        $level = min( 5, max( 1, absint( $level ) ) );
        return $levels[ $level ];
    }

    /** PHP worker resource measurements, never a global host CPU percentage. */
    public static function cpu_seconds() {
        if ( ! function_exists( 'getrusage' ) ) {
            return null;
        }
        $r = getrusage();
        if ( ! is_array( $r ) || ! isset( $r['ru_utime.tv_sec'], $r['ru_utime.tv_usec'], $r['ru_stime.tv_sec'], $r['ru_stime.tv_usec'] ) ) {
            return null;
        }
        return $r['ru_utime.tv_sec'] + $r['ru_stime.tv_sec'] + ( $r['ru_utime.tv_usec'] + $r['ru_stime.tv_usec'] ) / 1000000;
    }

    /** Stop before another product when the PHP worker lacks memory headroom. */
    public static function memory_pressure() {
        $raw = ini_get( 'memory_limit' );
        if ( ! $raw || '-1' === trim( (string) $raw ) || ! function_exists( 'wp_convert_hr_to_bytes' ) ) {
            return false;
        }
        $limit = wp_convert_hr_to_bytes( $raw );
        return $limit > 0 && memory_get_usage( true ) >= 0.85 * $limit;
    }

    public static function cooldown( $job, $now ) {
        return max( 0, absint( $job['next_eligible_at'] ?? 0 ) - absint( $now ) );
    }

    public static function status() {
        $job = get_option( self::OPTION, array() );
        return self::respect_cancellation( is_array( $job ) ? $job : array() );
    }

    /** Cancellation is separate from the cursor so an active worker cannot overwrite it. */
    private static function respect_cancellation( $job ) {
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( self::CANCELLED_RUN, 'options' );
            wp_cache_delete( 'notoptions', 'options' );
        }
        if ( ! empty( $job['id'] ) && $job['id'] === get_option( self::CANCELLED_RUN, '' ) ) {
            $job['status'] = 'cancelled';
        }
        return $job;
    }

    /** Called only by the authenticated, nonce-protected job handler. */
    public static function cancel_run( $expected_id ) {
        $job = self::status();
        if ( '' === $expected_id || $expected_id !== ( $job['id'] ?? '' ) ||
                ! in_array( $job['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) {
            return false;
        }
        update_option( self::CANCELLED_RUN, $expected_id, false );
        if ( 'cancelled' !== ( self::respect_cancellation( $job )['status'] ?? '' ) ) {
            return false;
        }
        wp_clear_scheduled_hook( self::HOOK );
        // If a writer owns the guard, leave its cursor alone; it will save
        // the confirmed progress with the cancellation marker applied.
        $guard = self::acquire_write_guard();
        if ( $guard ) {
            try {
                if ( function_exists( 'wp_cache_delete' ) ) {
                    wp_cache_delete( self::OPTION, 'options' );
                }
                $live = self::status();
                if ( $expected_id === ( $live['id'] ?? '' ) ) {
                    $live['updated_at'] = current_time( 'mysql', true );
                    self::save( $live );
                }
            } finally {
                self::release_write_guard( $guard );
            }
        }
        return true;
    }

    /** Resume the same read-only review, only after the previous writer has drained. */
    public static function resume_review( $expected_id ) {
        $guard = self::acquire_write_guard();
        if ( ! $guard ) {
            return false;
        }
        try {
            if ( function_exists( 'wp_cache_delete' ) ) {
                wp_cache_delete( self::OPTION, 'options' );
                wp_cache_delete( self::LOCK, 'options' );
                wp_cache_delete( 'notoptions', 'options' );
            }
            $job = self::status();
            $lock = get_option( self::LOCK, array() );
            if ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::approval_busy() ) {
                return false;
            }
            if ( '' === $expected_id || $expected_id !== ( $job['id'] ?? '' ) ||
                    ! class_exists( 'TCV_Pro_Classifier_Run', false ) || ! TCV_Pro_Classifier_Run::is_review( $job ) ||
                    ! in_array( $job['status'] ?? '', array( 'paused', 'error', 'cancelled' ), true ) ||
                    ( is_array( $lock ) && isset( $lock['at'] ) && time() - absint( $lock['at'] ) < 300 ) ) {
                return false;
            }
            if ( 'cancelled' === $job['status'] ) {
                // Commit the stopped state before removing its independent marker.
                self::save( $job );
                $stored = get_option( self::OPTION, array() );
                if ( $expected_id !== ( $stored['id'] ?? '' ) || 'cancelled' !== ( $stored['status'] ?? '' ) ) {
                    return false;
                }
                if ( $expected_id === get_option( self::CANCELLED_RUN, '' ) ) {
                    delete_option( self::CANCELLED_RUN );
                }
                if ( $expected_id === get_option( self::CANCELLED_RUN, '' ) ) {
                    return false;
                }
            }
            $job['status'] = 'running';
            $job['message'] = '';
            $job['block_retry_count'] = 0;
            unset( $job['cron_retry_at'] );
            $job['updated_at'] = current_time( 'mysql', true );
            $job = self::save( $job );
            if ( 'running' !== ( self::status()['status'] ?? '' ) ) {
                return false;
            }
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
            }
            return 'running' === ( self::status()['status'] ?? '' );
        } finally {
            self::release_write_guard( $guard );
        }
    }

    /** Retry a read-only block without skipping its first uncommitted product. */
    private static function retry_review_block( &$job ) {
        $job['block_errors'] = absint( $job['block_errors'] ?? 0 ) + 1;
        $attempt = absint( $job['block_retry_count'] ?? 0 ) + 1;
        $job['block_retry_count'] = $attempt;
        $job['last_block_error'] = (string) ( $job['message'] ?? '' );
        if ( $attempt <= 3 ) {
            $job['status'] = 'running';
            $job['next_eligible_at'] = max( absint( $job['next_eligible_at'] ?? 0 ), time() + 30 * $attempt );
            /* translators: 1: retry attempt, 2: maximum retries, 3: diagnostic message. */
            $job['message'] = sprintf( __( 'Reintento automático de lote %1$d/%2$d: %3$s', 'taxocommerce-vocabulary-pro' ), $attempt, 3, $job['last_block_error'] );
        } else {
            /* translators: %s: diagnostic message. */
            $job['message'] = sprintf( __( 'Lote detenido tras agotar los reintentos. Reanuda para continuar desde el último producto confirmado. %s', 'taxocommerce-vocabulary-pro' ), $job['last_block_error'] );
        }
    }

    private static function save( $job ) {
        $job = self::respect_cancellation( $job );
        update_option( self::OPTION, $job, false );
        if ( class_exists( 'TCV_Local_Enrichment' ) ) {
            TCV_Local_Enrichment::save_job( $job );
        }
        if ( class_exists( 'TCV_Pro_Classifier_Run', false ) ) {
            TCV_Pro_Classifier_Run::save_job( $job );
        }
        return $job;
    }

    /** Preserve the cursor and reports while changing installed packages. */
    public static function pause_for_transition() {
        $job = self::status();
        if ( 'running' === ( $job['status'] ?? '' ) ) {
            $job['status'] = 'paused';
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
        }
        wp_clear_scheduled_hook( self::HOOK );
    }

    /** Site-scoped, non-blocking advisory lock for this package's writers.
     * The old durable option lock still protects the batch cursor. MySQL
     * releases this additional lock if the PHP database session terminates.
     */
    public static function acquire_write_guard() {
        global $wpdb;
        $name = 'tcvp:' . md5( DB_NAME . ':' . $wpdb->prefix );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-local MySQL advisory lock; never cache its result.
        $locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $name ) );
        if ( '1' !== (string) $locked || ! empty( $wpdb->last_error ) ) {
            return false;
        }
        register_shutdown_function( array( __CLASS__, 'release_write_guard' ), $name );
        return $name;
    }

    public static function release_write_guard( $name ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only this session can release its advisory lock.
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
    }

    /** Used only after a mutating administrator action's capability and nonce. */
    public static function require_write_guard() {
        if ( ! self::acquire_write_guard() ) {
            wp_die( esc_html__( 'Hay otra escritura en curso o no está disponible el bloqueo de base de datos. No se han modificado datos; vuelve a intentarlo.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
        }
    }

    private static function schedule( $seconds ) {
        if ( wp_next_scheduled( self::HOOK ) ) {
            return true;
        }
        return wp_schedule_single_event( time() + max( 1, absint( $seconds ) ), self::HOOK, array(), true );
    }

    private static function record_schedule_error( $job, $error ) {
        $message = is_wp_error( $error ) ? $error->get_error_message() : __( 'WordPress no pudo crear el siguiente evento WP-Cron.', 'taxocommerce-vocabulary-pro' );
        if ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::is_review( $job ) ) {
            // Another request may have scheduled the same event while WordPress
            // was updating the shared cron option. Do not stop a valid run.
            if ( wp_next_scheduled( self::HOOK ) ) {
                return;
            }
            $live = self::status();
            if ( ( $live['id'] ?? '' ) !== ( $job['id'] ?? '' ) || 'running' !== ( $live['status'] ?? '' ) ||
                    absint( $live['processed'] ?? 0 ) !== absint( $job['processed'] ?? 0 ) ) {
                return;
            }
            $code = is_wp_error( $error ) ? $error->get_error_code() : 'could_not_set';
            if ( in_array( $code, array( 'could_not_set', 'duplicate_event' ), true ) ) {
                $live['cron_retry_at'] = time() + 30;
                $live['cron_retries'] = absint( $live['cron_retries'] ?? 0 ) + 1;
                $live['message'] = $message;
                self::save( $live );
                return;
            }
            $job = $live;
        }
        $job['status']  = 'error';
        $job['message'] = $message;
        self::save( $job );
    }

    /**
     * Recover an interrupted or missing WP-Cron event on the next site request.
     * The lock prevents requeueing while an existing batch is executing.
     */
    public static function watchdog() {
        $job = self::status();
        if ( 'running' !== ( $job['status'] ?? '' ) || wp_next_scheduled( self::HOOK ) ) {
            return;
        }
        $lock = get_option( self::LOCK, array() );
        if ( is_array( $lock ) && isset( $lock['at'] ) && time() - absint( $lock['at'] ) < 300 ) {
            return;
        }
        $review = class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::is_review( $job );
        if ( $review && absint( $job['cron_retry_at'] ?? 0 ) > time() ) {
            return;
        }
        $guard = $review ? self::acquire_write_guard() : false;
        if ( $review && ! $guard ) {
            return;
        }
        try {
            // Recheck after obtaining the writer guard; avoid stale watchdog writes.
            $job = self::status();
            if ( 'running' !== ( $job['status'] ?? '' ) || wp_next_scheduled( self::HOOK ) ||
                    ( $review && absint( $job['cron_retry_at'] ?? 0 ) > time() ) ) {
                return;
            }
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
            }
        } finally {
            if ( $guard ) {
                self::release_write_guard( $guard );
            }
        }
    }

    /** Shared input parser for both product operations. */
    private static function requested_local_filters() {
        // Verify the form where its fields are read, as well as in handle().
        check_admin_referer( 'tcv_classifier_job' );
        $scope = isset( $_POST['local_scope'] ) && is_string( $_POST['local_scope'] ) && 'full' === sanitize_key( wp_unslash( $_POST['local_scope'] ) ) ? 'full' : 'filtered';
        $search = isset( $_POST['local_search'] ) && is_string( $_POST['local_search'] ) ? sanitize_text_field( wp_unslash( $_POST['local_search'] ) ) : '';
        $category = isset( $_POST['local_category'] ) && is_scalar( $_POST['local_category'] ) ? absint( wp_unslash( $_POST['local_category'] ) ) : 0;
        $rows = isset( $_POST['local_rows'] ) && is_scalar( $_POST['local_rows'] ) ? absint( wp_unslash( $_POST['local_rows'] ) ) : 10;
        // Planned Products forms infer the scope; stale forms must not discard filters.
        $planned = class_exists( 'TCV_Pro_Product_Queue', false ) && isset( $_POST['local_block'] ) && is_scalar( $_POST['local_block'] );
        if ( $planned ) {
            $scope = '' !== $search || $category ? 'filtered' : 'full';
        }
        $filters = TCV_Local_Enrichment::scope_filters( $scope, $search, $category, $rows );
        if ( $planned ) {
            $filters['plan'] = TCV_Pro_Product_Queue::settings( array(
                'block' => absint( wp_unslash( $_POST['local_block'] ) ),
                'order' => isset( $_POST['local_order'] ) && is_string( $_POST['local_order'] ) ? sanitize_key( wp_unslash( $_POST['local_order'] ) ) : '',
                'continuity' => isset( $_POST['local_continuity'] ) && is_string( $_POST['local_continuity'] ) ? sanitize_key( wp_unslash( $_POST['local_continuity'] ) ) : '',
                'reset' => isset( $_POST['local_reset'] ) && is_string( $_POST['local_reset'] ) && '1' === sanitize_key( wp_unslash( $_POST['local_reset'] ) ),
            ) );
        }
        return $filters;
    }

    /** Read-only unless the administrator explicitly selects the advanced mode. */
    private static function resolve_operation( $operation, $mode, $planned ) {
        return 'start_audit' === $operation && $planned && 'improve' === $mode ? 'start_local' : $operation;
    }

    /** Read-only dispatch through the optional Auditor contract. */
    public static function start_audit_only( $filters, $level ) {
        if ( ! current_user_can( 'manage_options' ) || ! has_filter( 'taxocommerce_auditor_start_product_audit' ) ) {
            return false;
        }
        $result = apply_filters( 'taxocommerce_auditor_start_product_audit', false, $filters, $level );
        return is_wp_error( $result ) ? $result : true === $result;
    }

    /**
     * Operate only through a capability- and nonce-checked administrator POST.
     */
    public static function handle() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_classifier_job' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $run_mode = isset( $_POST['local_run_mode'] ) && is_string( $_POST['local_run_mode'] ) ? sanitize_key( wp_unslash( $_POST['local_run_mode'] ) ) : '';
        $planned = class_exists( 'TCV_Pro_Product_Queue', false ) && isset( $_POST['local_block'] ) && is_scalar( $_POST['local_block'] );
        if ( 'export_local_proposals' === $operation ) {
            $run = isset( $_POST['local_approval_run'] ) && is_string( $_POST['local_approval_run'] ) ? sanitize_key( wp_unslash( $_POST['local_approval_run'] ) ) : '';
            $report = class_exists( '\TaxoCommerce\Auditor\Runner', false ) ? \TaxoCommerce\Auditor\Runner::report( 'products' ) : array();
            if ( ! current_user_can( 'manage_options' ) || ! TCV_Local_Enrichment::export_local_proposals( $report, $run ) ) {
                wp_die( esc_html__( 'La propuesta no está disponible para aprobar.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            exit;
        }
        $approved_mode = 'start_local_approved' === $operation;
        $operation = $approved_mode ? 'start_local' : self::resolve_operation( $operation, $run_mode, $planned );
        $level = isset( $_POST['cpu_level'] ) && is_scalar( $_POST['cpu_level'] ) ? min( 5, max( 1, absint( wp_unslash( $_POST['cpu_level'] ) ) ) ) : 2;
        if ( 'export_inventory' === $operation ) {
            // Read-only download: no job lookup, lock, audit, inference or writes.
            TCV_Product_Inventory::download( self::requested_local_filters() );
            return;
        }
        if ( 'audit_speed' === $operation ) {
            if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'taxocommerce_auditor_set_product_audit_speed', false, $level ) ) {
                wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' ) );
            }
            wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products' ) );
            exit;
        }
        if ( 'start_audit' === $operation ) {
            // The same scope/CPU selection, but never call the local writer,
            // irrespective of the state of the safe-application checkbox.
            $started = self::start_audit_only( self::requested_local_filters(), $level );
            if ( is_wp_error( $started ) ) {
                wp_die( esc_html( $started->get_error_message() ) );
            }
            if ( ! $started ) {
                wp_die( esc_html__( 'No se pudo iniciar la auditoría de solo lectura. Comprueba los permisos, la disponibilidad de Auditor y que no haya otro recorrido activo.', 'taxocommerce-vocabulary-pro' ) );
            }
            wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products' ) );
            exit;
        }
        if ( 'start' === $operation ) {
            wp_die( esc_html__( 'Usa el formulario de Productos para iniciar un recorrido.', 'taxocommerce-vocabulary-pro' ) );
        }
        $job = self::status();
        $classifier_available = class_exists( 'TCV_Pro_Classifier_Run', false );
        $classifier_start = $classifier_available && 'start_classifier' === $operation;
        $classifier_review = $classifier_available && TCV_Pro_Classifier_Run::is_review( $job );
        if ( ( 'start_local' === $operation || ! empty( $job['local_actions'] ) ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        $combined = 'start_local' === $operation;
        if ( 'resume' === $operation && ! $classifier_review && 'audit_improve' !== ( $job['workflow'] ?? '' ) ) {
            wp_die( esc_html__( 'Cancela el recorrido anterior e inicia una auditoría y mejora desde Productos. El historial y los cambios previos se conservan.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( ( $combined || ( 'resume' === $operation && 'audit_improve' === ( $job['workflow'] ?? '' ) ) ) &&
                ! has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' ) ) {
            wp_die( esc_html__( 'El proveedor de auditoría no está disponible. Actualiza Auditor antes de ejecutar este recorrido.', 'taxocommerce-vocabulary-pro' ) );
        }
        $start_guard = false;
        if ( 'start_local' === $operation || $classifier_start ) {
            $start_guard = self::acquire_write_guard();
            if ( ! $start_guard ) {
                wp_die( esc_html__( 'Hay otra escritura en curso o no está disponible el bloqueo de base de datos.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            // Serialize start requests, and re-read state after acquiring.
            $job = self::status();
            if ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::approval_busy() ) {
                self::release_write_guard( $start_guard );
                wp_die( esc_html__( 'Hay otra aprobación en curso.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
        }
        $notice = __( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' );
        // A paused or cancelled worker may still be finishing its current
        // product. Do not replace its job while its lock is fresh.
        $lock = get_option( self::LOCK, array() );
        if ( ( 'start_local' === $operation || $classifier_start ) &&
            is_array( $lock ) && isset( $lock['at'] ) && time() - absint( $lock['at'] ) < 300 ) {
            wp_die( esc_html__( 'Hay un bloque de trabajo en curso. No se ha iniciado otro recorrido.', 'taxocommerce-vocabulary-pro' ) );
        }

        if ( ( 'start_local' === $operation || $classifier_start ) && ! in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded catalogue snapshot uses the standard indexed WordPress posts table.
            $snapshot = $wpdb->get_row( $wpdb->prepare(
                "SELECT COALESCE(MAX(ID),0) AS max_id, COUNT(*) AS total FROM %i WHERE post_type=%s AND post_status=%s",
                $wpdb->posts, 'product', 'publish'
            ), ARRAY_A );
            if ( ! is_array( $snapshot ) || ! empty( $wpdb->last_error ) ) {
                wp_die( esc_html__( 'No se ha podido leer el catálogo; no se ha iniciado el recorrido.', 'taxocommerce-vocabulary-pro' ) );
            }
            $mode = $approved_mode ? 'safe' : ( isset( $_POST['apply_safe'] ) && is_string( $_POST['apply_safe'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['apply_safe'] ) ) ? 'safe' : 'review' );
            $previous_job = $job;
            $job = array(
                'id' => wp_generate_uuid4(), 'status' => 'running', 'level' => $level, 'mode' => $mode,
                'cursor' => 0, 'max_id' => absint( $snapshot['max_id'] ?? 0 ),
                'total' => absint( $snapshot['total'] ?? 0 ), 'processed' => 0,
                'proposed' => 0, 'applied' => 0, 'failures' => 0,
                'started_at' => current_time( 'mysql', true ), 'updated_at' => current_time( 'mysql', true ),
                'message' => '',
            );
            if ( 'start_local' === $operation ) {
                if ( ! current_user_can( 'manage_options' ) ) {
                    wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
                }
                $selected = isset( $_POST['local_action'] ) && is_string( $_POST['local_action'] ) ? sanitize_key( wp_unslash( $_POST['local_action'] ) ) : '';
                $actions = TCV_Local_Enrichment::actions( $approved_mode ? 'all' : $selected );
                if ( ! $actions ) {
                    wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' ) );
                }
                $filters = self::requested_local_filters();
                if ( $approved_mode ) {
                    $run = isset( $_POST['local_approval_run'] ) && is_string( $_POST['local_approval_run'] ) ? sanitize_key( wp_unslash( $_POST['local_approval_run'] ) ) : '';
                    $report = class_exists( '\TaxoCommerce\Auditor\Runner', false ) ? \TaxoCommerce\Auditor\Runner::report( 'products' ) : array();
                    $confirm = isset( $_POST['local_confirm'] ) && is_string( $_POST['local_confirm'] ) && '1' === sanitize_key( wp_unslash( $_POST['local_confirm'] ) );
                    $approval = $confirm ? TCV_Local_Enrichment::approval_selection( $report, $run, array(), 'all', 0, true ) : array();
                    if ( ! $approval ) {
                        self::release_write_guard( $start_guard );
                        wp_die( esc_html__( 'La propuesta no está disponible para aprobar.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
                    }
                    $job['approved_local'] = $approval;
                    $job['approved_audit_run'] = $run;
                    $filters = TCV_Local_Enrichment::scope_filters( 'filtered', '', 0, count( $approval ) );
                }
                $scope = $filters['mode'];
                $job['local_actions'] = $actions;
                if ( $combined ) {
                    $job['workflow'] = 'audit_improve';
                    foreach ( array( 'audit_checked', 'audit_blocked', 'audit_verified', 'audit_unavailable', 'audit_comparable_products', 'audit_findings_before', 'audit_findings_after' ) as $counter ) {
                        $job[ $counter ] = 0;
                    }
                }
                $task_id = isset( $_POST['local_task_id'] ) && is_string( $_POST['local_task_id'] ) ? sanitize_key( wp_unslash( $_POST['local_task_id'] ) ) : '';
                // Stale Auditor buttons did not bind the exact displayed proposals.
                if ( '' !== $task_id ) {
                    self::release_write_guard( $start_guard );
                    wp_die( esc_html__( 'La propuesta no está disponible para aprobar.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
                }
                $job['filters'] = $filters;
                $job['pending'] = 0;
                $job['products_with_changes'] = 0;
                $job['products_pending'] = 0;
                $job['products_errors'] = 0;
                $job['products_excluded'] = 0;
                $job['products_without_changes_or_pending'] = 0;
                $job['blocks'] = 0;
                $job['total_block_seconds'] = 0.0;
                $job['total_php_cpu_seconds'] = null;
                $job['peak_php_memory_bytes'] = 0;
                $job['next_eligible_at'] = 0;
                if ( $approved_mode ) {
                    $job['ids'] = array_map( 'absint', array_keys( $job['approved_local'] ) );
                    sort( $job['ids'], SORT_NUMERIC );
                    $job['total'] = count( $job['ids'] );
                    $job['max_id'] = max( $job['ids'] );
                } elseif ( isset( $filters['plan'] ) && class_exists( 'TCV_Pro_Product_Queue', false ) ) {
                    $plan = TCV_Pro_Product_Queue::begin( 'improve', $filters, $previous_job );
                    if ( is_wp_error( $plan ) ) {
                        self::release_write_guard( $start_guard );
                        wp_die( esc_html( $plan->get_error_message() ) );
                    }
                    $job['filters']['plan']['reset'] = false;
                    $job['selection_plan'] = $plan;
                    $job['total'] = $plan['length'];
                } elseif ( 'filtered' === $scope ) {
                    $job['ids'] = TCV_Local_Enrichment::filtered_ids( $filters );
                    $job['total'] = count( $job['ids'] );
                    $job['max_id'] = $job['ids'] ? max( $job['ids'] ) : 0;
                }
            }
            if ( $classifier_start ) {
                $filters = TCV_Pro_Classifier_Run::settings( array(
                    'mode' => isset( $_POST['classifier_scope'] ) && is_string( $_POST['classifier_scope'] ) ? sanitize_key( wp_unslash( $_POST['classifier_scope'] ) ) : 'filtered',
                    'search' => isset( $_POST['search'] ) && is_string( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
                    'category_id' => isset( $_POST['category_id'] ) && is_scalar( $_POST['category_id'] ) ? absint( wp_unslash( $_POST['category_id'] ) ) : 0,
                    'coverage' => isset( $_POST['coverage'] ) && is_string( $_POST['coverage'] ) ? sanitize_key( wp_unslash( $_POST['coverage'] ) ) : 'all',
                    'priority' => isset( $_POST['priority'] ) && is_string( $_POST['priority'] ) ? sanitize_key( wp_unslash( $_POST['priority'] ) ) : 'all',
                    'review_size' => isset( $_POST['review_size'] ) && is_scalar( $_POST['review_size'] ) ? absint( wp_unslash( $_POST['review_size'] ) ) : 100,
                ) );
                $job = TCV_Pro_Classifier_Run::prepare( $job, $filters );
                if ( is_wp_error( $job ) ) {
                    self::release_write_guard( $start_guard );
                    wp_die( esc_html( $job->get_error_message() ) );
                }
            }
            wp_clear_scheduled_hook( self::HOOK );
            self::save( $job );
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
                $notice = __( 'No se ha podido programar WP-Cron.', 'taxocommerce-vocabulary-pro' );
            } else {
                $notice = __( 'Clasificación del catálogo programada.', 'taxocommerce-vocabulary-pro' );
            }
            if ( $start_guard ) {
                self::release_write_guard( $start_guard );
                $start_guard = false;
            }
            // Run the first explicit local block now, rather than relying on traffic.
            if ( ( 'start_local' === $operation || $classifier_start ) && 'running' === ( self::status()['status'] ?? '' ) ) {
                self::step();
            }
        } elseif ( 'step' === $operation && 'running' === ( $job['status'] ?? '' ) && current_user_can( 'manage_options' ) ) {
            self::step();
            $notice = __( 'Bloque procesado.', 'taxocommerce-vocabulary-pro' );
        } elseif ( 'pause' === $operation && 'running' === ( $job['status'] ?? '' ) ) {
            $job['status'] = 'paused';
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            wp_clear_scheduled_hook( self::HOOK );
            $notice = __( 'Clasificador pausado.', 'taxocommerce-vocabulary-pro' );
        } elseif ( 'resume' === $operation && $classifier_review ) {
            $expected = isset( $_POST['expected_run'] ) && is_string( $_POST['expected_run'] )
                ? sanitize_text_field( wp_unslash( $_POST['expected_run'] ) ) : '';
            if ( ! self::resume_review( $expected ) ) {
                wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            $notice = __( 'Clasificador reanudado.', 'taxocommerce-vocabulary-pro' );
        } elseif ( 'resume' === $operation && in_array( $job['status'] ?? '', array( 'paused', 'error' ), true ) ) {
            if ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::approval_busy() ) {
                wp_die( esc_html__( 'Hay otra aprobación en curso.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            $job['status'] = 'running';
            $job['message'] = '';
            unset( $job['cron_retry_at'] );
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
            } else {
                $notice = __( 'Clasificador reanudado.', 'taxocommerce-vocabulary-pro' );
            }
        } elseif ( 'cancel' === $operation ) {
            $expected = isset( $_POST['expected_run'] ) && is_string( $_POST['expected_run'] )
                ? sanitize_text_field( wp_unslash( $_POST['expected_run'] ) ) : (string) ( $job['id'] ?? '' );
            if ( ! self::cancel_run( $expected ) ) {
                wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            $notice = __( 'Clasificación cancelada; no se han eliminado datos.', 'taxocommerce-vocabulary-pro' );
        } elseif ( 'speed' === $operation && ! empty( $job ) ) {
            $job['level'] = $level;
            if ( ! empty( $job['last_block_finished_at'] ) ) {
                $job['next_eligible_at'] = max( absint( $job['next_eligible_at'] ?? 0 ), absint( $job['last_block_finished_at'] ) + self::budget( $level )['delay'] );
            }
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            if ( 'running' === ( $job['status'] ?? '' ) ) {
                wp_clear_scheduled_hook( self::HOOK );
                $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
                if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                    self::record_schedule_error( $job, $scheduled );
                }
            }
            $notice = __( 'Velocidad actualizada.', 'taxocommerce-vocabulary-pro' );
        }

        if ( $start_guard ) {
            self::release_write_guard( $start_guard );
        }
        $return_to = isset( $_POST['return_to'] ) && is_string( $_POST['return_to'] ) ? sanitize_key( wp_unslash( $_POST['return_to'] ) ) : '';
        $dashboard = 'auditor_dashboard' === $return_to && current_user_can( 'manage_options' );
        if ( ( 'auditor' === $return_to && current_user_can( 'manage_options' ) ) || $dashboard ) {
            $destination = array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products' );
            if ( ! $dashboard && ! $approved_mode ) {
                $destination['auditor_view'] = 'plan';
            }
        } else {
            $destination = array( 'page' => 'taxocommerce-vocabulary', 'tab' => 'classifier', 'tcv_status' => 'success', 'tcv_message' => rawurlencode( $notice ) );
        }
        wp_safe_redirect( add_query_arg( $destination, admin_url( 'admin.php' ) ) . ( $dashboard ? '#tcv-local-dashboard' : '' ) );
        exit;
    }

    /**
     * A lock prevents two overlapping cron requests from applying twice.
     */
    public static function step( $expected_id = '' ) {
        $job = self::status();
        if ( 'running' !== ( $job['status'] ?? '' ) || empty( $job['id'] ) ||
                ( '' !== $expected_id && $expected_id !== $job['id'] ) ) {
            return;
        }
        $cooldown = self::cooldown( $job, time() );
        if ( $cooldown > 0 ) {
            $scheduled = self::schedule( $cooldown );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
            }
            return;
        }
        $token = wp_generate_uuid4();
        if ( ! add_option( self::LOCK, array( 'id' => $token, 'at' => time() ), '', false ) ) {
            $old = get_option( self::LOCK, array() );
            if ( is_array( $old ) && ! empty( $old['at'] ) && ( time() - absint( $old['at'] ) ) > 300 ) {
                delete_option( self::LOCK );
                if ( ! add_option( self::LOCK, array( 'id' => $token, 'at' => time() ), '', false ) ) {
                    return;
                }
            } else {
                return;
            }
        }

        $write_guard = false;
        try {
            $job = self::status();
            if ( 'running' !== ( $job['status'] ?? '' ) || self::cooldown( $job, time() ) > 0 ||
                    ( '' !== $expected_id && $expected_id !== ( $job['id'] ?? '' ) ) ) {
                return;
            }
            // Do not fall back silently to a write-only run if the optional
            // inspection provider disappears between requests.
            $classifier_review = class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::is_review( $job );
            if ( ! $classifier_review && ( 'audit_improve' !== ( $job['workflow'] ?? '' ) || empty( $job['local_actions'] ) || ! has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' ) ) ) {
                $job['status'] = 'paused';
                $job['message'] = __( 'Pausado: recorrido antiguo incompatible o servicio de auditoría no disponible.', 'taxocommerce-vocabulary-pro' );
                $job['updated_at'] = current_time( 'mysql', true );
                self::save( $job );
                wp_clear_scheduled_hook( self::HOOK );
                return;
            }
            $write_guard = self::acquire_write_guard();
            if ( ! $write_guard ) {
                // A manual import or approval is finishing. Retry without
                // advancing the cursor, never block an audit read or spin.
                $scheduled = self::schedule( 30 );
                if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                    self::record_schedule_error( $job, $scheduled );
                }
                return;
            }
            // Review scans do not clear a valid scheduled event on every step.
            // An early event will respect cooldown and arrange the next one.
            if ( ! $classifier_review ) {
                wp_clear_scheduled_hook( self::HOOK );
            } elseif ( isset( $job['cron_retry_at'] ) ) {
                unset( $job['cron_retry_at'] );
                $job['message'] = '';
            }
            $budget = $classifier_review ? TCV_Pro_Classifier_Run::budget( $job['level'] ?? 2 ) : self::budget( $job['level'] ?? 2 );
            if ( $classifier_review ) {
                $budget['max_rows'] = $budget['rows'];
                $budget['rows'] = TCV_Pro_Classifier_Run::effective_rows( $job, $budget );
                if ( ! empty( $job['block_retry_count'] ) ) {
                    $budget['rows'] = max( 1, (int) floor( $budget['rows'] / pow( 2, min( 3, absint( $job['block_retry_count'] ) ) ) ) );
                }
            }
            $start = microtime( true );
            $cpu_start = self::cpu_seconds();
            $processed_before = absint( $job['processed'] ?? 0 );
            global $wpdb;
            $read_error = false;
            $classifier_ids = $classifier_review ? TCV_Pro_Classifier_Run::filtered_slice( $job, $budget['rows'] ) : null;
            if ( null !== $classifier_ids ) {
                $ids = $classifier_ids;
            } elseif ( isset( $job['selection_plan'] ) && class_exists( 'TCV_Pro_Product_Queue', false ) ) {
                $ids = TCV_Pro_Product_Queue::slice( 'improve', $job['selection_plan'], $job['processed'], $budget['rows'] );
            } elseif ( isset( $job['ids'] ) ) {
                // Filtered jobs retain the bounded, explicitly selected ID snapshot.
                $ids = array_slice( array_values( array_filter( $job['ids'], static function ( $id ) use ( $job ) {
                    return absint( $id ) > absint( $job['cursor'] );
                } ) ), 0, $budget['rows'] );
            } else {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset pagination on the standard indexed posts ID avoids OFFSET and unbounded scans.
                $ids = $wpdb->get_col( $wpdb->prepare(
                    'SELECT ID FROM %i WHERE post_type=%s AND post_status=%s AND ID>%d AND ID<=%d ORDER BY ID ASC LIMIT %d',
                    $wpdb->posts, 'product', 'publish', absint( $job['cursor'] ), absint( $job['max_id'] ), $budget['rows']
                ) );
                $read_error = ! empty( $wpdb->last_error );
            }
            if ( $read_error ) {
                $job['status'] = 'error';
                $job['message'] = __( 'Error de consulta al recorrer productos.', 'taxocommerce-vocabulary-pro' );
                if ( ! $classifier_review ) {
                    $job['failures']++;
                }
            } elseif ( ! $ids ) {
                $job['status'] = 'completed';
            } else {
                foreach ( $ids as $id ) {
                    $live = self::status();
                    if ( ( $live['id'] ?? '' ) !== $job['id'] || 'running' !== ( $live['status'] ?? '' ) ) {
                        $job['status'] = $live['status'] ?? 'paused';
                        break;
                    }
                    $active_budget = $classifier_review ? TCV_Pro_Classifier_Run::budget( $live['level'] ?? $job['level'] ) : self::budget( $live['level'] ?? $job['level'] );
                    if ( microtime( true ) - $start >= min( $budget['seconds'], $active_budget['seconds'] ) ||
                        absint( $job['processed'] ) - $processed_before >= min( $budget['rows'], $active_budget['rows'] ) ) {
                        break;
                    }
                    if ( self::memory_pressure() ) {
                        $job['status'] = 'paused';
                        $job['message'] = __( 'Pausado por falta de margen de memoria PHP. Revisa la carga antes de reanudar.', 'taxocommerce-vocabulary-pro' );
                        break;
                    }
                    $product_id = absint( $id );
                    if ( $classifier_review ) {
                        $review = TCV_Pro_Classifier_Run::process( $product_id, $job );
                        if ( is_wp_error( $review ) ) {
                            $job['status'] = 'error';
                            $job['message'] = $review->get_error_message();
                            break;
                        }
                        if ( 'excluded' === $review['status'] ) {
                            ++$job['products_excluded'];
                        } else {
                            ++$job['reported'];
                            if ( 'error' === $review['status'] ) {
                                ++$job['failures'];
                            } else {
                                ++$job['classified'];
                            }
                            $job['label_proposals'] += $review['label_proposals'];
                            $job['attribute_proposals'] += $review['attribute_proposals'];
                            $job['proposed'] += $review['label_proposals'] + $review['attribute_proposals'];
                        }
                        $job['cursor'] = $product_id;
                        ++$job['processed'];
                        continue;
                    }
                    $local = TCV_Local_Enrichment::process( $product_id, $job );
                    if ( is_wp_error( $local ) ) {
                        $job['status'] = 'error';
                        $job['message'] = $local->get_error_message();
                        ++$job['failures'];
                        break;
                    }
                    if ( class_exists( 'TCV_Pro_Product_Queue', false ) && isset( $local['audit'] ) ) {
                        $quality = 'checked' === ( $local['audit']['verification'] ?? '' )
                            ? ( $local['audit']['after']['quality'] ?? null )
                            : ( 'not_modified' === ( $local['audit']['verification'] ?? '' ) ? ( $local['audit']['before']['quality'] ?? null ) : null );
                        if ( is_array( $quality ) && ! TCV_Pro_Product_Queue::record_quality( $product_id, $quality ) ) {
                            // The durable enrichment log makes retrying this row safe.
                            $job['status'] = 'error';
                            $job['message'] = __( 'No se pudo guardar el índice de calidad del producto.', 'taxocommerce-vocabulary-pro' );
                            break;
                        }
                    }
                    if ( 'audit_improve' === ( $job['workflow'] ?? '' ) && class_exists( '\TaxoCommerce\Auditor\Runner', false ) ) {
                        if ( ! isset( $job['combined_report_state'] ) && 0 === absint( $job['processed'] ) ) {
                            $job['combined_report_state'] = \TaxoCommerce\Auditor\Runner::combined_state();
                        }
                        if ( isset( $job['combined_report_state'] ) ) {
                            \TaxoCommerce\Auditor\Runner::combined_add( $job['combined_report_state'], $local );
                        }
                    }
                    foreach ( array( 'applied', 'proposed', 'pending', 'failures' ) as $counter ) {
                        $job[ $counter ] = absint( $job[ $counter ] ?? 0 ) + absint( $local[ $counter ] ?? 0 );
                    }
                    foreach ( array(
                        'products_with_changes' => ! empty( $local['applied'] ),
                        'products_pending' => ! empty( $local['pending'] ),
                        'products_errors' => ! empty( $local['failures'] ),
                        'products_excluded' => 'excluded' === ( $local['status'] ?? '' ),
                        'products_without_changes_or_pending' => 'processed' === ( $local['status'] ?? '' ) && empty( $local['applied'] ),
                    ) as $counter => $increment ) {
                        $job[ $counter ] = absint( $job[ $counter ] ?? 0 ) + ( $increment ? 1 : 0 );
                    }
                    if ( 'audit_improve' === ( $job['workflow'] ?? '' ) && isset( $local['audit'] ) ) {
                        $audit = $local['audit'];
                        $inspected = 'inspected' === ( $audit['before']['status'] ?? '' );
                        $verification = $audit['verification'] ?? '';
                        $job['audit_checked'] += $inspected ? 1 : 0;
                        $job['audit_blocked'] += ! empty( $audit['block_reason'] ) ? 1 : 0;
                        $job['audit_verified'] += 'checked' === $verification ? 1 : 0;
                        $job['audit_unavailable'] += ! $inspected || 'unavailable' === $verification ? 1 : 0;
                        if ( in_array( $verification, array( 'checked', 'not_modified' ), true ) &&
                                is_int( $audit['findings_before'] ?? null ) && is_int( $audit['findings_after'] ?? null ) ) {
                            ++$job['audit_comparable_products'];
                            $job['audit_findings_before'] += $audit['findings_before'];
                            $job['audit_findings_after'] += $audit['findings_after'];
                        }
                    }
                    $job['cursor'] = $product_id;
                    ++$job['processed'];
                }
            }

            $live = self::status();
            if ( ( $live['id'] ?? '' ) === $job['id'] ) {
                if ( 'running' !== ( $live['status'] ?? '' ) ) {
                    $job['status'] = $live['status'];
                }
                if ( ! empty( $job['local_actions'] ) && 'running' === $job['status'] && ( isset( $job['ids'] ) || isset( $job['selection_plan'] ) ) && $job['processed'] >= $job['total'] ) {
                    $job['status'] = 'completed';
                }
                if ( $classifier_review && 'running' === $job['status'] && null !== $classifier_ids && $job['processed'] >= $job['total'] ) {
                    $job['status'] = 'completed';
                }
                $job['level'] = $live['level'] ?? $job['level'];
                $job['updated_at'] = current_time( 'mysql', true );
                $finished = time();
                $delay = self::budget( $job['level'] )['delay'];
                $job['last_block_finished_at'] = $finished;
                $job['next_eligible_at'] = $finished + $delay;
                if ( $classifier_review && 'running' === ( $live['status'] ?? '' ) ) {
                    if ( 'error' === $job['status'] ) {
                        self::retry_review_block( $job );
                    } elseif ( in_array( $job['status'], array( 'running', 'completed' ), true ) && ! empty( $job['block_retry_count'] ) ) {
                        $job['block_retry_count'] = 0;
                        $job['message'] = '';
                    }
                }
                if ( $classifier_review || ! empty( $job['local_actions'] ) ) {
                    $elapsed = round( microtime( true ) - $start, 4 );
                    $cpu_end = self::cpu_seconds();
                    $cpu = null === $cpu_start || null === $cpu_end ? null : round( max( 0, $cpu_end - $cpu_start ), 4 );
                    $peak = memory_get_peak_usage( true );
                    $job['blocks'] = absint( $job['blocks'] ?? 0 ) + 1;
                    $job['total_block_seconds'] = round( (float) ( $job['total_block_seconds'] ?? 0 ) + $elapsed, 4 );
                    $job['total_php_cpu_seconds'] = null === $cpu ? ( $job['total_php_cpu_seconds'] ?? null ) : round( (float) ( $job['total_php_cpu_seconds'] ?? 0 ) + $cpu, 4 );
                    $job['peak_php_memory_bytes'] = max( absint( $job['peak_php_memory_bytes'] ?? 0 ), $peak );
                    $job['last_block'] = array(
                        'processed' => absint( $job['processed'] ) - $processed_before, 'seconds' => $elapsed,
                        'php_cpu_seconds' => $cpu, 'php_peak_memory_bytes' => $peak,
                        'budget' => $budget, 'delay_seconds' => $delay, 'finished_gmt' => $job['updated_at'],
                    );
                }
                $job = self::save( $job );
                if ( isset( $job['selection_plan'] ) && class_exists( 'TCV_Pro_Product_Queue', false ) ) {
                    $persisted = self::status();
                    if ( ( $persisted['id'] ?? '' ) === $job['id'] && (int) $persisted['processed'] === (int) $job['processed'] ) {
                        TCV_Pro_Product_Queue::advance( 'improve', $job['selection_plan'], $job['processed'] );
                    }
                }
                if ( 'running' === $job['status'] ) {
                    $scheduled = self::schedule( self::cooldown( $job, time() ) );
                    if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                        self::record_schedule_error( $job, $scheduled );
                    }
                }
            }
        } catch ( Throwable $exception ) {
            $live = self::status();
            if ( ( $live['id'] ?? '' ) === ( $job['id'] ?? null ) && 'running' === ( $live['status'] ?? '' ) ) {
                $job['status'] = 'error';
                $job['message'] = __( 'Error inesperado en el bloque. Consulta el registro antes de reanudar.', 'taxocommerce-vocabulary-pro' );
                $job['updated_at'] = current_time( 'mysql', true );
                if ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::is_review( $job ) && $write_guard ) {
                    self::retry_review_block( $job );
                } else {
                    $job['failures'] = absint( $job['failures'] ?? 0 ) + 1;
                }
                $job = self::save( $job );
                if ( 'running' === $job['status'] ) {
                    $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
                    if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                        self::record_schedule_error( $job, $scheduled );
                    }
                }
            }
        } finally {
            if ( $write_guard ) {
                self::release_write_guard( $write_guard );
            }
            $lock = get_option( self::LOCK, array() );
            if ( is_array( $lock ) && ( $lock['id'] ?? '' ) === $token ) {
                delete_option( self::LOCK );
            }
        }
    }

    /**
     * Manual approval of an existing canonical concept or existing attribute.
     * Never inserts a new vocabulary/attribute definition or overwrites a value.
     */
    public static function approve() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        $proposal_id = isset( $_POST['proposal_id'] ) ? absint( wp_unslash( $_POST['proposal_id'] ) ) : 0;
        check_admin_referer( 'tcv_classifier_approve_' . $proposal_id );
        self::require_write_guard();
        $result = TCV_Classifier::apply_proposal( $proposal_id );
        $success = ! is_wp_error( $result );
        $message = $success ? __( 'Propuesta aplicada.', 'taxocommerce-vocabulary-pro' ) : $result->get_error_message();
        wp_safe_redirect( add_query_arg(
            array( 'page' => 'taxocommerce-vocabulary', 'tab' => 'classifier', 'tcv_status' => $success ? 'success' : 'error', 'tcv_message' => rawurlencode( $message ) ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    public static function export() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_classifier_job_export' );
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-clasificador-progreso.json"' );
        echo wp_json_encode( self::status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }

}
