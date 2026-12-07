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
        return is_array( $job ) ? $job : array();
    }

    private static function save( $job ) {
        update_option( self::OPTION, $job, false );
        if ( class_exists( 'TCV_Local_Enrichment' ) ) {
            TCV_Local_Enrichment::save_job( $job );
        }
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
            wp_die( esc_html__( 'Hay otra escritura en curso o no está disponible el bloqueo de base de datos. No se han modificado datos; vuelve a intentarlo.', 'taxocommerce-vocabulary' ), '', array( 'response' => 409 ) );
        }
    }

    private static function schedule( $seconds ) {
        if ( wp_next_scheduled( self::HOOK ) ) {
            return true;
        }
        return wp_schedule_single_event( time() + max( 1, absint( $seconds ) ), self::HOOK, array(), true );
    }

    private static function record_schedule_error( $job, $error ) {
        $job['status']  = 'error';
        $job['message'] = is_wp_error( $error ) ? $error->get_error_message() : __( 'WordPress no pudo crear el siguiente evento WP-Cron.', 'taxocommerce-vocabulary' );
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
        $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
        if ( is_wp_error( $scheduled ) || ! $scheduled ) {
            self::record_schedule_error( $job, $scheduled );
        }
    }

    /** Shared input parser for both product operations. */
    private static function requested_local_filters() {
        $scope = isset( $_POST['local_scope'] ) && is_string( $_POST['local_scope'] ) && 'full' === sanitize_key( wp_unslash( $_POST['local_scope'] ) ) ? 'full' : 'filtered';
        return TCV_Local_Enrichment::scope_filters(
            $scope,
            isset( $_POST['local_search'] ) && is_string( $_POST['local_search'] ) ? sanitize_text_field( wp_unslash( $_POST['local_search'] ) ) : '',
            isset( $_POST['local_category'] ) && is_scalar( $_POST['local_category'] ) ? absint( wp_unslash( $_POST['local_category'] ) ) : 0,
            isset( $_POST['local_rows'] ) && is_scalar( $_POST['local_rows'] ) ? absint( wp_unslash( $_POST['local_rows'] ) ) : 10
        );
    }

    /** Read-only dispatch through the optional Auditor contract. */
    public static function start_audit_only( $filters, $level ) {
        if ( ! current_user_can( 'manage_options' ) || ! has_filter( 'taxocommerce_auditor_start_product_audit' ) ) {
            return false;
        }
        return true === apply_filters( 'taxocommerce_auditor_start_product_audit', false, $filters, $level );
    }

    /**
     * Operate only through a capability- and nonce-checked administrator POST.
     */
    public static function handle() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary' ) );
        }
        check_admin_referer( 'tcv_classifier_job' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $level = isset( $_POST['cpu_level'] ) && is_scalar( $_POST['cpu_level'] ) ? min( 5, max( 1, absint( wp_unslash( $_POST['cpu_level'] ) ) ) ) : 2;
        if ( 'audit_speed' === $operation ) {
            if ( ! current_user_can( 'manage_options' ) || ! apply_filters( 'taxocommerce_auditor_set_product_audit_speed', false, $level ) ) {
                wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary' ) );
            }
            wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products' ) );
            exit;
        }
        if ( 'start_audit' === $operation ) {
            // The same scope/CPU selection, but never call the local writer,
            // irrespective of the state of the safe-application checkbox.
            if ( ! self::start_audit_only( self::requested_local_filters(), $level ) ) {
                wp_die( esc_html__( 'No se pudo iniciar la auditoría de solo lectura. Comprueba los permisos, la disponibilidad de Auditor y que no haya otro recorrido activo.', 'taxocommerce-vocabulary' ) );
            }
            wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products' ) );
            exit;
        }
        if ( 'start' === $operation ) {
            wp_die( esc_html__( 'Usa el formulario de Productos para iniciar un recorrido.', 'taxocommerce-vocabulary' ) );
        }
        $job = self::status();
        if ( ( 'start_local' === $operation || ! empty( $job['local_actions'] ) ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary' ) );
        }
        $combined = 'start_local' === $operation;
        if ( ( $combined || ( 'resume' === $operation && 'audit_improve' === ( $job['workflow'] ?? '' ) ) ) &&
                ! has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' ) ) {
            wp_die( esc_html__( 'El proveedor de auditoría no está disponible. Actualiza Auditor antes de ejecutar este recorrido.', 'taxocommerce-vocabulary' ) );
        }
        $start_guard = false;
        if ( 'start_local' === $operation ) {
            $start_guard = self::acquire_write_guard();
            if ( ! $start_guard ) {
                wp_die( esc_html__( 'Hay otra escritura en curso o no está disponible el bloqueo de base de datos.', 'taxocommerce-vocabulary' ), '', array( 'response' => 409 ) );
            }
            // Serialize start requests, and re-read state after acquiring.
            $job = self::status();
        }
        $notice = __( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary' );
        // A paused or cancelled worker may still be finishing its current
        // product. Do not replace its job while its lock is fresh.
        $lock = get_option( self::LOCK, array() );
        if ( in_array( $operation, array( 'start', 'start_local' ), true ) &&
            is_array( $lock ) && isset( $lock['at'] ) && time() - absint( $lock['at'] ) < 300 ) {
            wp_die( esc_html__( 'Hay un bloque de trabajo en curso. No se ha iniciado otro recorrido.', 'taxocommerce-vocabulary' ) );
        }

        if ( in_array( $operation, array( 'start', 'start_local' ), true ) && ! in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) ) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded catalogue snapshot uses the standard indexed WordPress posts table.
            $snapshot = $wpdb->get_row( $wpdb->prepare(
                "SELECT COALESCE(MAX(ID),0) AS max_id, COUNT(*) AS total FROM %i WHERE post_type=%s AND post_status=%s",
                $wpdb->posts, 'product', 'publish'
            ), ARRAY_A );
            if ( ! is_array( $snapshot ) || ! empty( $wpdb->last_error ) ) {
                wp_die( esc_html__( 'No se ha podido leer el catálogo; no se ha iniciado el recorrido.', 'taxocommerce-vocabulary' ) );
            }
            $mode = isset( $_POST['apply_safe'] ) && is_string( $_POST['apply_safe'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['apply_safe'] ) ) ? 'safe' : 'review';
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
                    wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary' ) );
                }
                $selected = isset( $_POST['local_action'] ) && is_string( $_POST['local_action'] ) ? sanitize_key( wp_unslash( $_POST['local_action'] ) ) : '';
                $actions = TCV_Local_Enrichment::actions( $selected );
                if ( ! $actions ) {
                    wp_die( esc_html__( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary' ) );
                }
                $filters = self::requested_local_filters();
                $scope = $filters['mode'];
                $job['local_actions'] = $actions;
                if ( $combined ) {
                    $job['workflow'] = 'audit_improve';
                    foreach ( array( 'audit_checked', 'audit_blocked', 'audit_verified', 'audit_unavailable', 'audit_comparable_products', 'audit_findings_before', 'audit_findings_after' ) as $counter ) {
                        $job[ $counter ] = 0;
                    }
                }
                $task_id = isset( $_POST['local_task_id'] ) && is_string( $_POST['local_task_id'] ) ? sanitize_key( wp_unslash( $_POST['local_task_id'] ) ) : '';
                if ( preg_match( '/^tc-aud-[a-f0-9]{20}$/D', $task_id ) && 'filtered' === $scope && ctype_digit( $filters['search'] ) && 1 === $filters['rows'] && 1 === count( $actions ) ) {
                    $job['audit_task_id'] = $task_id;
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
                if ( 'filtered' === $scope ) {
                    $job['ids'] = TCV_Local_Enrichment::filtered_ids( $filters );
                    $job['total'] = count( $job['ids'] );
                    $job['max_id'] = $job['ids'] ? max( $job['ids'] ) : 0;
                }
            }
            wp_clear_scheduled_hook( self::HOOK );
            self::save( $job );
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
                $notice = __( 'No se ha podido programar WP-Cron.', 'taxocommerce-vocabulary' );
            } else {
                $notice = __( 'Clasificación del catálogo programada.', 'taxocommerce-vocabulary' );
            }
            if ( $start_guard ) {
                self::release_write_guard( $start_guard );
                $start_guard = false;
            }
            // Run the first explicit local block now, rather than relying on traffic.
            if ( 'start_local' === $operation && 'running' === ( self::status()['status'] ?? '' ) ) {
                self::step();
            }
        } elseif ( 'step' === $operation && 'running' === ( $job['status'] ?? '' ) && current_user_can( 'manage_options' ) ) {
            self::step();
            $notice = __( 'Bloque procesado.', 'taxocommerce-vocabulary' );
        } elseif ( 'pause' === $operation && 'running' === ( $job['status'] ?? '' ) ) {
            $job['status'] = 'paused';
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            wp_clear_scheduled_hook( self::HOOK );
            $notice = __( 'Clasificador pausado.', 'taxocommerce-vocabulary' );
        } elseif ( 'resume' === $operation && in_array( $job['status'] ?? '', array( 'paused', 'error' ), true ) ) {
            $job['status'] = 'running';
            $job['message'] = '';
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            $scheduled = self::schedule( max( 5, self::cooldown( $job, time() ) ) );
            if ( is_wp_error( $scheduled ) || ! $scheduled ) {
                self::record_schedule_error( $job, $scheduled );
            } else {
                $notice = __( 'Clasificador reanudado.', 'taxocommerce-vocabulary' );
            }
        } elseif ( 'cancel' === $operation && in_array( $job['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) {
            $job['status'] = 'cancelled';
            $job['updated_at'] = current_time( 'mysql', true );
            self::save( $job );
            wp_clear_scheduled_hook( self::HOOK );
            $notice = __( 'Clasificación cancelada; no se han eliminado datos.', 'taxocommerce-vocabulary' );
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
            $notice = __( 'Velocidad actualizada.', 'taxocommerce-vocabulary' );
        }

        if ( $start_guard ) {
            self::release_write_guard( $start_guard );
        }
        $return_to = isset( $_POST['return_to'] ) && is_string( $_POST['return_to'] ) ? sanitize_key( wp_unslash( $_POST['return_to'] ) ) : '';
        $dashboard = 'auditor_dashboard' === $return_to && current_user_can( 'manage_options' );
        if ( ( 'auditor' === $return_to && current_user_can( 'manage_options' ) ) || $dashboard ) {
            $destination = array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products' );
            if ( ! $dashboard ) {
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
    public static function step() {
        $job = self::status();
        if ( 'running' !== ( $job['status'] ?? '' ) || empty( $job['id'] ) ) {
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
            if ( 'running' !== ( $job['status'] ?? '' ) || self::cooldown( $job, time() ) > 0 ) {
                return;
            }
            // Do not fall back silently to a write-only run if the optional
            // inspection provider disappears between requests.
            if ( 'audit_improve' === ( $job['workflow'] ?? '' ) && ! has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' ) ) {
                $job['status'] = 'paused';
                $job['message'] = __( 'Pausado: falta el servicio interno de auditoría.', 'taxocommerce-vocabulary' );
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
            // A manual first step may have a pending five-second event.
            // Replace it with the minimum cooldown of the actual block.
            wp_clear_scheduled_hook( self::HOOK );
            $budget = self::budget( $job['level'] ?? 2 );
            $start = microtime( true );
            $cpu_start = self::cpu_seconds();
            $processed_before = absint( $job['processed'] ?? 0 );
            global $wpdb;
            $read_error = false;
            if ( isset( $job['ids'] ) ) {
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
                $job['message'] = __( 'Error de consulta al recorrer productos.', 'taxocommerce-vocabulary' );
                $job['failures']++;
            } elseif ( ! $ids ) {
                $job['status'] = 'completed';
            } else {
                foreach ( $ids as $id ) {
                    $live = self::status();
                    if ( ( $live['id'] ?? '' ) !== $job['id'] || 'running' !== ( $live['status'] ?? '' ) ) {
                        $job['status'] = $live['status'] ?? 'paused';
                        break;
                    }
                    $active_budget = self::budget( $live['level'] ?? $job['level'] );
                    if ( microtime( true ) - $start >= min( $budget['seconds'], $active_budget['seconds'] ) ||
                        absint( $job['processed'] ) - $processed_before >= min( $budget['rows'], $active_budget['rows'] ) ) {
                        break;
                    }
                    if ( self::memory_pressure() ) {
                        $job['status'] = 'paused';
                        $job['message'] = __( 'Pausado por falta de margen de memoria PHP. Revisa la carga antes de reanudar.', 'taxocommerce-vocabulary' );
                        break;
                    }
                    $product_id = absint( $id );
                    if ( ! empty( $job['local_actions'] ) ) {
                        $local = TCV_Local_Enrichment::process( $product_id, $job );
                        if ( is_wp_error( $local ) ) {
                            $job['status'] = 'error';
                            $job['message'] = $local->get_error_message();
                            ++$job['failures'];
                            break;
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
                        continue;
                    }
                    try {
                        $result = TCV_Classifier::analyze_product( $product_id );
                    } catch ( Throwable $exception ) {
                        $result = new WP_Error( 'tcv_classifier_product_error', __( 'No se pudo analizar el producto.', 'taxocommerce-vocabulary' ) );
                    }
                    if ( is_wp_error( $result ) ) {
                        ++$job['failures'];
                        $job['message'] = sprintf(
                            /* translators: %d: product ID. */
                            __( 'No se pudo analizar el producto #%d.', 'taxocommerce-vocabulary' ),
                            $product_id
                        );
                    } else {
                        $job['proposed'] += count( $result['labels'] ) + count( $result['attributes'] );
                        if ( 'safe' === ( $job['mode'] ?? 'review' ) ) {
                            $job['applied'] += TCV_Classifier::apply_safe_labels( $product_id, $result['labels'] );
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
                if ( ! empty( $job['local_actions'] ) && 'running' === $job['status'] && isset( $job['ids'] ) && $job['processed'] >= $job['total'] ) {
                    $job['status'] = 'completed';
                }
                $job['level'] = $live['level'] ?? $job['level'];
                $job['updated_at'] = current_time( 'mysql', true );
                $finished = time();
                $delay = self::budget( $job['level'] )['delay'];
                $job['last_block_finished_at'] = $finished;
                $job['next_eligible_at'] = $finished + $delay;
                if ( ! empty( $job['local_actions'] ) ) {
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
                self::save( $job );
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
                $job['message'] = __( 'Error inesperado en el bloque. Consulta el registro antes de reanudar.', 'taxocommerce-vocabulary' );
                $job['failures'] = absint( $job['failures'] ?? 0 ) + 1;
                $job['updated_at'] = current_time( 'mysql', true );
                self::save( $job );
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
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary' ) );
        }
        $proposal_id = isset( $_POST['proposal_id'] ) ? absint( wp_unslash( $_POST['proposal_id'] ) ) : 0;
        check_admin_referer( 'tcv_classifier_approve_' . $proposal_id );
        self::require_write_guard();
        $result = TCV_Classifier::apply_proposal( $proposal_id );
        $success = ! is_wp_error( $result );
        $message = $success ? __( 'Propuesta aplicada.', 'taxocommerce-vocabulary' ) : $result->get_error_message();
        wp_safe_redirect( add_query_arg(
            array( 'page' => 'taxocommerce-vocabulary', 'tab' => 'classifier', 'tcv_status' => $success ? 'success' : 'error', 'tcv_message' => rawurlencode( $message ) ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    public static function export() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary' ) );
        }
        check_admin_referer( 'tcv_classifier_job_export' );
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-clasificador-progreso.json"' );
        echo wp_json_encode( self::status(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }

    public static function render() {
        $job = self::status();
        $level = absint( $job['level'] ?? 2 );
        $budget = self::budget( $level );
        $status = sanitize_key( $job['status'] ?? 'not_started' );
        $progress = absint( $job['total'] ?? 0 ) ? min( 100, round( 100 * absint( $job['processed'] ?? 0 ) / absint( $job['total'] ) ) ) : 0;
        echo '<div class="tcv-panel"><h2>' . esc_html__( 'Clasificación integral · control de CPU', 'taxocommerce-vocabulary' ) . '</h2>';
        echo '<p>' . esc_html__( 'Recorre productos publicados por bloques. No consulta servicios externos. La carga se limita por productos, tiempo máximo y pausa entre ejecuciones; no controla el porcentaje real de CPU del servidor.', 'taxocommerce-vocabulary' ) . '</p>';
        echo '<p><strong>' . esc_html__( 'Estado:', 'taxocommerce-vocabulary' ) . '</strong> ' . esc_html( $status ) .
            ' · ' . esc_html__( 'Productos analizados:', 'taxocommerce-vocabulary' ) . ' <strong>' . esc_html( number_format_i18n( absint( $job['processed'] ?? 0 ) ) ) . ' / ' . esc_html( number_format_i18n( absint( $job['total'] ?? 0 ) ) ) . '</strong>' .
            ' · ' . esc_html__( 'Propuestas:', 'taxocommerce-vocabulary' ) . ' ' . esc_html( number_format_i18n( absint( $job['proposed'] ?? 0 ) ) ) .
            ' · ' . esc_html__( 'Etiquetas aplicadas:', 'taxocommerce-vocabulary' ) . ' ' . esc_html( number_format_i18n( absint( $job['applied'] ?? 0 ) ) ) .
            ' · ' . esc_html__( 'Errores:', 'taxocommerce-vocabulary' ) . ' ' . esc_html( number_format_i18n( absint( $job['failures'] ?? 0 ) ) ) . '</p>';
        echo '<progress max="100" value="' . esc_attr( $progress ) . '" style="width:100%"></progress>';
        echo '<p class="description">' . esc_html__( 'Última actividad (UTC):', 'taxocommerce-vocabulary' ) . ' ' . esc_html( (string) ( $job['updated_at'] ?? '—' ) ) .
            ' · ' . esc_html__( 'Último ID:', 'taxocommerce-vocabulary' ) . ' ' . esc_html( (string) absint( $job['cursor'] ?? 0 ) ) .
            ' · ' . esc_html__( 'Siguiente evento WP-Cron:', 'taxocommerce-vocabulary' ) . ' ' . esc_html( wp_next_scheduled( self::HOOK ) ? wp_date( 'Y-m-d H:i:s', wp_next_scheduled( self::HOOK ) ) : '—' ) . '</p>';
        if ( ! empty( $job['message'] ) ) {
            echo '<p class="notice notice-warning">' . esc_html( $job['message'] ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tcv_classifier_job' );
        echo '<input type="hidden" name="action" value="tcv_classifier_job">';
        echo '<label for="tcv-cpu">' . esc_html__( 'Velocidad (1 mínima, 5 máxima)', 'taxocommerce-vocabulary' ) . ' </label>';
        echo '<select id="tcv-cpu" name="cpu_level">';
        for ( $i = 1; $i <= 5; $i++ ) {
            $b = self::budget( $i );
            $label = sprintf(
                /* translators: 1: CPU speed level, 2: maximum products per batch. */
                __( 'Nivel %1$d · máximo %2$d productos por bloque', 'taxocommerce-vocabulary' ),
                $i, $b['rows']
            );
            echo '<option value="' . esc_attr( $i ) . '" ' . selected( $level, $i, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select> ';
        echo '<span class="description">' . esc_html( sprintf(
            /* translators: 1: maximum seconds, 2: delay in seconds. */
            __( 'Límite: %1$d s/bloque; pausa mínima: %2$d s.', 'taxocommerce-vocabulary' ),
            $budget['seconds'], $budget['delay']
        ) ) . '</span><p>';
        if ( ! in_array( $status, array( 'running', 'paused' ), true ) ) {
            echo '<label><input type="checkbox" name="apply_safe" value="1"> ' . esc_html__( 'Aplicar automáticamente solo etiquetas canónicas seguras; nunca crear términos ni sobrescribir valores', 'taxocommerce-vocabulary' ) . '</label></p>';
            echo '<button type="submit" class="button button-primary" name="operation" value="start">' . esc_html__( 'Iniciar recorrido completo', 'taxocommerce-vocabulary' ) . '</button> ';
        }
        if ( 'running' === $status ) {
            echo '<button type="submit" class="button" name="operation" value="pause">' . esc_html__( 'Pausar', 'taxocommerce-vocabulary' ) . '</button> ';
        } elseif ( in_array( $status, array( 'paused', 'error' ), true ) ) {
            echo '<button type="submit" class="button button-primary" name="operation" value="resume">' . esc_html__( 'Reanudar', 'taxocommerce-vocabulary' ) . '</button> ';
        }
        if ( in_array( $status, array( 'running', 'paused', 'error' ), true ) ) {
            echo '<button type="submit" class="button" name="operation" value="cancel">' . esc_html__( 'Cancelar', 'taxocommerce-vocabulary' ) . '</button> ';
        }
        echo '<button type="submit" class="button" name="operation" value="speed">' . esc_html__( 'Guardar velocidad', 'taxocommerce-vocabulary' ) . '</button></form>';
        $export = wp_nonce_url( admin_url( 'admin-post.php?action=tcv_classifier_job_export' ), 'tcv_classifier_job_export' );
        echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Descargar progreso JSON', 'taxocommerce-vocabulary' ) . '</a></p>';
        echo '<p class="description">' . esc_html__( 'WP-Cron necesita tráfico o un ejecutor de cron configurado. Las propuestas nuevas y los atributos requieren aprobación; no se modifican precios, inventario ni fichas comerciales.', 'taxocommerce-vocabulary' ) . '</p></div>';
    }
}
