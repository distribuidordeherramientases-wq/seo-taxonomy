<?php
/**
 * Catalogue classification review, using the existing shared worker.
 *
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_Classifier_Run {
    const WORKFLOW = 'classifier_review';
    const SELECTION = 'tcvp_classifier_selection';
    const HISTORY = 'tcvp_classifier_review_runs';
    const APPROVALS = 'tcvp_classifier_run_approvals';
    const APPROVAL_JOB = 'tcvp_classifier_approval_job';
    const APPROVAL_HOOK = 'tcvp_classifier_approval_step';
    const REPORT_OPTION = 'taxocommerce_vocabulary_classifier_last_report';

    public static function boot() {
        add_action( 'admin_post_tcv_classifier_export_run', array( __CLASS__, 'export_run' ) );
        add_action( 'admin_post_tcv_classifier_load_review', array( __CLASS__, 'load_review' ) );
        add_action( 'wp_ajax_tcv_classifier_run_tick', array( __CLASS__, 'tick' ) );
        add_action( 'wp_ajax_tcv_classifier_run_approve', array( __CLASS__, 'approve_run' ) );
        add_action( self::APPROVAL_HOOK, array( __CLASS__, 'approval_step' ) );
        add_action( 'init', array( __CLASS__, 'approval_watchdog' ), 20 );
    }

    /** The review size is not a limit on the catalogue or a PHP batch size. */
    public static function settings( $raw ) {
        $mode = 'full' === ( $raw['mode'] ?? '' ) ? 'full' : 'filtered';
        $filters = TCV_Classifier::sanitize_filters( $raw );
        $filters['mode'] = $mode;
        if ( 'full' === $mode ) {
            $filters['search'] = '';
            $filters['category_id'] = 0;
            $filters['coverage'] = 'all';
            $filters['priority'] = 'all';
        }
        unset( $filters['rows'] );
        $size = absint( $raw['review_size'] ?? 100 );
        $filters['review_size'] = in_array( $size, array( 10, 25, 50, 100 ), true ) ? $size : 100;
        return $filters;
    }

    public static function is_review( $job ) {
        return self::WORKFLOW === ( $job['workflow'] ?? '' );
    }

    /** Full scope uses the existing ID cursor; filtered scope freezes only IDs. */
    public static function prepare( $job, $filters ) {
        $job['workflow'] = self::WORKFLOW;
        $job['mode'] = 'review';
        $job['filters'] = $filters;
        foreach ( array( 'classified', 'reported', 'products_excluded', 'label_proposals', 'attribute_proposals' ) as $counter ) {
            $job[ $counter ] = 0;
        }
        if ( 'filtered' === $filters['mode'] ) {
            $selection = array(
                'mode' => 'filtered', 'search' => $filters['search'],
                'category_id' => $filters['category_id'],
                'plan' => array( 'order' => 'id' ),
            );
            $ids = TCV_Pro_Product_Queue::select_ids( $selection );
            if ( is_wp_error( $ids ) ) {
                return $ids;
            }
            $snapshot = array( 'run' => $job['id'], 'ids' => $ids );
            if ( ! update_option( self::SELECTION, $snapshot, false ) ) {
                return new WP_Error( 'tcvp_classifier_selection', __( 'No se pudo preparar el ciclo de productos.', 'taxocommerce-vocabulary-pro' ) );
            }
            $job['total'] = count( $ids );
            $job['max_id'] = $ids ? max( $ids ) : 0;
        }
        return $job;
    }

    /** null means the existing full-scope keyset query must be used. */
    public static function filtered_slice( $job, $budget ) {
        if ( 'full' === $job['filters']['mode'] ) {
            return null;
        }
        $snapshot = get_option( self::SELECTION, array() );
        if ( ( $snapshot['run'] ?? '' ) !== $job['id'] || ! is_array( $snapshot['ids'] ?? null ) ) {
            throw new RuntimeException( 'Classifier selection unavailable.' );
        }
        return array_slice( $snapshot['ids'], absint( $job['processed'] ), max( 1, absint( $budget ) ) );
    }

    /** Classifier-only ceilings; the Auditor retains its existing workload levels. */
    public static function budget( $level ) {
        $level = min( 5, max( 1, absint( $level ) ) );
        $budget = TCV_Classifier_Batch::budget( $level );
        $ceilings = array( 1 => 4, 2 => 12, 3 => 30, 4 => 80, 5 => 200 );
        $budget['rows'] = $ceilings[ $level ];
        return $budget;
    }

    /** Adapt the next request to observed elapsed time and PHP CPU; never exceed the selected level. */
    public static function effective_rows( $job, $budget ) {
        $last = $job['last_block'] ?? array();
        $max = absint( $budget['rows'] );
        $done = absint( $last['processed'] ?? 0 );
        if ( ! $done ) {
            return min( $max, 35 );
        }
        $seconds = max( 0.001, (float) ( $last['seconds'] ?? 0 ), (float) ( $last['php_cpu_seconds'] ?? 0 ) );
        return max( 1, min( $max, $done * 2, (int) floor( $done * 0.8 * $budget['seconds'] / $seconds ) ) );
    }

    public static function history() {
        return (array) get_option( self::HISTORY, array() );
    }

    public static function save_job( $job ) {
        if ( ! self::is_review( $job ) ) {
            return;
        }
        $history = self::history();
        unset( $history[ $job['id'] ] );
        $history = array( $job['id'] => $job ) + $history;
        update_option( self::HISTORY, array_slice( $history, 0, 20, true ), false );
    }

    /**
     * Reuse the canonical proposal writer, not the Auditor improvement path.
     * Save a durable, report-compatible result before the worker advances.
     * The shared writer lock is held by the caller.
     */
    public static function process( $id, $job ) {
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        $id = absint( $id );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the durable per-run result; retries must not reclassify a completed product.
        $previous = $wpdb->get_var( $wpdb->prepare( 'SELECT payload FROM %i WHERE run_id=%s AND product_id=%d', $table, $job['id'], $id ) );
        if ( ! empty( $wpdb->last_error ) ) {
            return self::storage_error();
        }
        if ( null !== $previous ) {
            $row = json_decode( (string) $previous, true );
            return is_array( $row ) && isset( $row['result'] ) ? $row : self::storage_error();
        }
        if ( 'publish' !== get_post_status( $id ) || 'product' !== get_post_type( $id ) ) {
            return array( 'status' => 'excluded' );
        }
        $matches = TCV_Classifier::product_matches_filters( $id, $job['filters'] );
        if ( ! empty( $wpdb->last_error ) ) {
            return self::storage_error();
        }
        if ( ! $matches ) {
            return array( 'status' => 'excluded' );
        }
        $fingerprint = TCV_Classifier::source_fingerprint( $id );
        $analysis = TCV_Classifier::analyze_product( $id );
        if ( is_wp_error( $analysis ) ) {
            $result = array( 'product_id' => $id, 'error' => $analysis->get_error_message() );
        } else {
            $result = $analysis;
            $result['source_fingerprint'] = hash_equals( $fingerprint, TCV_Classifier::source_fingerprint( $id ) ) ? $fingerprint : '';
        }
        $row = array(
            'workflow' => self::WORKFLOW,
            'status' => isset( $result['error'] ) ? 'error' : 'processed',
            'result' => $result,
            'label_proposals' => count( (array) ( $result['labels'] ?? array() ) ),
            'attribute_proposals' => count( (array) ( $result['attributes'] ?? array() ) ),
        );
        $encoded = wp_json_encode( $row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Store only the report row in the existing run log, not canonical product assignments.
        $saved = is_string( $encoded ) ? $wpdb->insert( $table, array( 'run_id' => $job['id'], 'product_id' => $id, 'payload' => $encoded ), array( '%s', '%d', '%s' ) ) : false;
        return false === $saved ? self::storage_error() : json_decode( $encoded, true );
    }

    private static function storage_error() {
        return new WP_Error( 'tcvp_classifier_report', __( 'No se pudo guardar o recuperar el informe del Clasificador.', 'taxocommerce-vocabulary-pro' ) );
    }

    /** Preserve exactly the bounded report shape consumed by bulk approval. */
    public static function review_report( $job, $page ) {
        if ( ! self::is_review( $job ) ) {
            return self::storage_error();
        }
        $size = self::settings( $job['filters'] )['review_size'];
        $page = max( 1, absint( $page ) );
        $pages = max( 1, (int) ceil( absint( $job['reported'] ?? 0 ) / $size ) );
        if ( $page > $pages ) {
            return self::storage_error();
        }
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, indexed run review; current report selection must reflect the durable log.
        $rows = $wpdb->get_col( $wpdb->prepare(
            'SELECT payload FROM %i WHERE run_id=%s ORDER BY id ASC LIMIT %d OFFSET %d',
            $table, $job['id'], $size, ( $page - 1 ) * $size
        ) );
        if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
            return self::storage_error();
        }
        $results = array();
        foreach ( $rows as $raw ) {
            $row = json_decode( $raw, true );
            if ( ! is_array( $row['result'] ?? null ) ) {
                return self::storage_error();
            }
            $results[] = $row['result'];
        }
        return array(
            'schema' => 'taxocommerce_vocabulary_classifier_v1',
            'version' => TCV_Classifier::VERSION,
            'generated_gmt' => $job['updated_at'],
            'filters' => $job['filters'],
            'run_id' => $job['id'], 'review_page' => $page, 'review_pages' => $pages,
            'processed' => count( $results ), 'results' => $results,
        );
    }

    /** Stream the saved run, not the optional review sample or another run. */
    public static function export_run() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        $run = isset( $_GET['run'] ) && is_string( $_GET['run'] ) ? sanitize_text_field( wp_unslash( $_GET['run'] ) ) : '';
        check_admin_referer( 'tcvp_export_' . $run );
        $job = self::history()[ $run ] ?? array();
        if ( ! self::is_review( $job ) || empty( $job['reported'] ) || $run !== ( $job['id'] ?? '' ) ) {
            wp_die( esc_html__( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) );
        }
        $total = absint( $job['reported'] );
        $metadata = array(
            'schema' => 'taxocommerce_vocabulary_classifier_proposals_v1',
            'run_id' => $run,
            'status' => $job['status'] ?? '',
            'generated_gmt' => $job['updated_at'] ?? '',
            'filters' => $job['filters'],
            'products_reported' => $total,
            'products_total' => absint( $job['total'] ?? 0 ),
            'label_proposals' => absint( $job['label_proposals'] ?? 0 ),
            'attribute_proposals' => absint( $job['attribute_proposals'] ?? 0 ),
            'approval_totals' => self::approval_state( $run ),
            'eligibility_scope' => 'saved_proposal_policy_only; live source and proposal matching are checked at application; historical per-proposal outcomes are not stored',
        );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-classifier-proposals-' . sanitize_file_name( $run ) . '.json"' );
        self::stream_export( $metadata, $total );
        exit;
    }

    /** Bounded keyset reads; never rerun classification or write product data. */
    public static function stream_export( $metadata, $total ) {
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        $flags = JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION;
        $cursor = 0;
        $exported = 0;
        $eligible = 0;
        $excluded = 0;
        $reasons = array();
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, encoded with wp_json_encode, not HTML.
        echo substr( wp_json_encode( $metadata, $flags ), 0, -1 ) . ',"results":[';
        while ( $exported < $total ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read immutable saved results for this exact run in bounded pages.
            $rows = $wpdb->get_results( $wpdb->prepare(
                'SELECT id,payload FROM %i WHERE run_id=%s AND id>%d ORDER BY id ASC LIMIT %d',
                $table, $metadata['run_id'], $cursor, min( 100, $total - $exported )
            ), ARRAY_A );
            if ( ! is_array( $rows ) || ! $rows || ! empty( $wpdb->last_error ) ) {
                break;
            }
            foreach ( $rows as $raw ) {
                $row = json_decode( (string) $raw['payload'], true );
                if ( ! is_array( $row['result'] ?? null ) || self::WORKFLOW !== ( $row['workflow'] ?? '' ) || absint( $raw['id'] ) <= $cursor ) {
                    break 2;
                }
                $row['proposal_decisions'] = TCV_Classifier_Bulk::proposal_decisions( $row['result'] );
                foreach ( $row['proposal_decisions'] as $decision ) {
                    if ( $decision['eligible'] ) {
                        ++$eligible;
                    } else {
                        ++$excluded;
                        $reason = $decision['reason'];
                        $reasons[ $reason ] = ( $reasons[ $reason ] ?? 0 ) + 1;
                    }
                }
                $encoded = wp_json_encode( $row, $flags );
                if ( ! is_string( $encoded ) ) {
                    break 2;
                }
                echo ( $exported ? ',' : '' ) . $encoded;
                ++$exported;
                $cursor = absint( $raw['id'] );
            }
        }
        echo '],"summary":' . wp_json_encode( array( 'products_exported' => $exported, 'eligible' => $eligible, 'excluded' => $excluded, 'exclusion_reasons' => $reasons ), $flags );
        echo ',"export_complete":' . ( $exported === $total ? 'true' : 'false' ) . '}';
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public static function load_review() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_classifier_load_review' );
        TCV_Classifier_Batch::require_write_guard();
        $run = isset( $_POST['review_run'] ) && is_string( $_POST['review_run'] ) ? sanitize_text_field( wp_unslash( $_POST['review_run'] ) ) : '';
        $page = isset( $_POST['review_page'] ) && is_scalar( $_POST['review_page'] ) ? absint( wp_unslash( $_POST['review_page'] ) ) : 1;
        if ( 'running' === ( TCV_Classifier_Batch::status()['status'] ?? '' ) ) {
            wp_die( esc_html__( 'Detén la clasificación en curso antes de aprobar el bloque.', 'taxocommerce-vocabulary-pro' ) );
        }
        $history = self::history();
        $report = self::review_report( $history[ $run ] ?? array(), $page );
        if ( is_wp_error( $report ) ) {
            wp_die( esc_html( $report->get_error_message() ) );
        }
        if ( ! update_option( self::REPORT_OPTION, $report, false ) && $report !== get_option( self::REPORT_OPTION ) ) {
            wp_die( esc_html__( 'No se pudo guardar o recuperar el informe del Clasificador.', 'taxocommerce-vocabulary-pro' ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) );
        exit;
    }

    private static function last_batch_label( $job ) {
        $block = $job['last_block'] ?? array();
        if ( ! $block ) {
            return '—';
        }
        return absint( $block['processed'] ?? 0 ) . ' · ' . ( $block['seconds'] ?? 0 ) . ' s · CPU ' . ( $block['php_cpu_seconds'] ?? 'N/D' ) . ' s · ' . round( ( $block['php_peak_memory_bytes'] ?? 0 ) / 1048576, 1 ) . ' MiB';
    }

    private static function next_event_label() {
        $next = wp_next_scheduled( TCV_Classifier_Batch::HOOK );
        return $next ? gmdate( 'Y-m-d H:i:s', $next ) . ' UTC' : '—';
    }

    /** Authenticated fallback while the Classifier screen is open. The same worker and cooldown apply. */
    public static function tick() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) ), 403 );
        }
        check_ajax_referer( 'tcvp_classifier_tick', 'nonce' );
        $run = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
        $job = TCV_Classifier_Batch::status();
        if ( ! self::is_review( $job ) || ( $job['id'] ?? '' ) !== $run ) {
            wp_send_json_error( array( 'message' => __( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) ), 409 );
        }
        if ( 'running' === $job['status'] && ! TCV_Classifier_Batch::cooldown( $job, time() ) ) {
            TCV_Classifier_Batch::step( $run );
        }
        $job = TCV_Classifier_Batch::status();
        if ( ( $job['id'] ?? '' ) !== $run ) {
            wp_send_json_error( array( 'message' => __( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) ), 409 );
        }
        wp_send_json_success( array(
            'status' => $job['status'], 'processed' => absint( $job['processed'] ?? 0 ),
            'total' => absint( $job['total'] ?? 0 ), 'classified' => absint( $job['classified'] ?? 0 ),
            'labels' => absint( $job['label_proposals'] ?? 0 ), 'attributes' => absint( $job['attribute_proposals'] ?? 0 ),
            'excluded' => absint( $job['products_excluded'] ?? 0 ), 'failed' => absint( $job['failures'] ?? 0 ),
            'block_errors' => absint( $job['block_errors'] ?? 0 ),
            'message' => (string) ( $job['message'] ?? '' ),
            'next' => self::next_event_label(), 'last' => self::last_batch_label( $job ),
            'delay' => max( 5, min( 30, TCV_Classifier_Batch::cooldown( $job, time() ) ) ),
        ) );
    }

    private static function initial_approval() {
        return array( 'cursor' => 0, 'processed' => 0, 'total' => 0, 'applied' => 0, 'skipped' => 0, 'failed' => 0, 'excluded' => 0 );
    }

    public static function approval_state( $run ) {
        $states = (array) get_option( self::APPROVALS, array() );
        return array_merge( self::initial_approval(), (array) ( $states[ $run ] ?? array() ) );
    }

    /** Apply only the durable rows of the explicitly chosen stopped run, using the existing canonical writer. */
    public static function approve_batch( $job, $total, $retry = false, $budget = null, $guard_held = false ) {
        global $wpdb;
        $run = $job['id'] ?? '';
        if ( ! self::is_review( $job ) || ! $run || $total !== absint( $job['reported'] ?? 0 ) || ! $total ) {
            return self::storage_error();
        }
        $guard = $guard_held ? false : TCV_Classifier_Batch::acquire_write_guard();
        if ( ! $guard_held && ! $guard ) {
            return new WP_Error( 'tcvp_approval_busy', __( 'Hay otra escritura en curso. Vuelve a intentarlo.', 'taxocommerce-vocabulary-pro' ) );
        }
        try {
            $live = TCV_Classifier_Batch::status();
            $history = self::history();
            if ( 'running' === ( $live['status'] ?? '' ) ) {
                return new WP_Error( 'tcvp_approval_running', __( 'Detén la clasificación en curso antes de aprobar el bloque.', 'taxocommerce-vocabulary-pro' ) );
            }
            if ( $total !== absint( $history[ $run ]['reported'] ?? 0 ) ) {
                return self::storage_error();
            }
            $states = (array) get_option( self::APPROVALS, array() );
            $state = self::approval_state( $run );
            if ( $state['processed'] > $total ) {
                return self::storage_error();
            }
            if ( $retry && $state['processed'] >= $state['total'] && $state['failed'] > 0 ) {
                $state = self::initial_approval();
            }
            $state['total'] = $total;
            $remaining = $total - $state['processed'];
            if ( ! $remaining ) {
                return $state;
            }
            $budget = $budget ?? self::budget( $job['level'] ?? 2 );
            $table = TCV_Schema::tables()['enrichment_log'];
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read only the chosen run's next indexed, bounded review rows; never trust a client-supplied proposal.
            $rows = $wpdb->get_results( $wpdb->prepare(
                'SELECT id,payload FROM %i WHERE run_id=%s AND id>%d ORDER BY id ASC LIMIT %d',
                $table, $run, $state['cursor'], min( 50, $budget['rows'], $remaining )
            ), ARRAY_A );
            if ( ! is_array( $rows ) || ! $rows || ! empty( $wpdb->last_error ) ) {
                return self::storage_error();
            }
            $start = microtime( true );
            foreach ( $rows as $raw ) {
                if ( 'running' === ( TCV_Classifier_Batch::status()['status'] ?? '' ) ) {
                    break;
                }
                if ( microtime( true ) - $start >= $budget['seconds'] || TCV_Classifier_Batch::memory_pressure() ) {
                    break;
                }
                $row = json_decode( (string) $raw['payload'], true );
                if ( ! is_array( $row['result'] ?? null ) || self::WORKFLOW !== ( $row['workflow'] ?? '' ) || absint( $raw['id'] ) <= $state['cursor'] ) {
                    return self::storage_error();
                }
                $generated = count( (array) ( $row['result']['labels'] ?? array() ) ) + count( (array) ( $row['result']['attributes'] ?? array() ) );
                $eligible = count( TCV_Classifier_Bulk::expected( $row['result'] ) );
                $state['excluded'] += max( 0, $generated - $eligible );
                $counts = TCV_Classifier_Bulk::apply_product( $row['result'] );
                foreach ( array( 'applied', 'skipped', 'failed' ) as $key ) {
                    $state[ $key ] += absint( $counts[ $key ] ?? 0 );
                }
                $state['cursor'] = absint( $raw['id'] );
                ++$state['processed'];
            }
            // Persist progress even if the request is interrupted between client calls.
            // Retrying after a failed state write is safe: applied proposals no longer match.
            unset( $states[ $run ] );
            $states = array( $run => $state ) + $states;
            $states = array_slice( $states, 0, 20, true );
            if ( ! update_option( self::APPROVALS, $states, false ) && $states !== get_option( self::APPROVALS ) ) {
                return self::storage_error();
            }
            return $state;
        } finally {
            if ( $guard ) {
                TCV_Classifier_Batch::release_write_guard( $guard );
            }
        }
    }

    /** One authorized durable job; all writes use the existing shared writer guard. */
    public static function approval_job() {
        return (array) get_option( self::APPROVAL_JOB, array() );
    }

    public static function approval_busy() {
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( self::APPROVAL_JOB, 'options' );
            wp_cache_delete( 'notoptions', 'options' );
        }
        return 'running' === ( self::approval_job()['status'] ?? '' );
    }

    private static function refresh_approval_options() {
        if ( function_exists( 'wp_cache_delete' ) ) {
            foreach ( array( self::APPROVAL_JOB, self::APPROVALS, self::HISTORY, TCV_Classifier_Batch::OPTION, 'notoptions' ) as $key ) {
                wp_cache_delete( $key, 'options' );
            }
        }
    }

    private static function schedule_approval( $delay = 5 ) {
        if ( ! wp_next_scheduled( self::APPROVAL_HOOK ) ) {
            wp_schedule_single_event( time() + max( 1, absint( $delay ) ), self::APPROVAL_HOOK, array(), true );
        }
    }

    public static function pause_approval() {
        $guard = self::approval_busy() ? TCV_Classifier_Batch::acquire_write_guard() : false;
        if ( $guard ) {
            try {
                self::refresh_approval_options();
                $job = self::approval_job();
                if ( 'running' === ( $job['status'] ?? '' ) ) {
                    $job['status'] = 'paused';
                    update_option( self::APPROVAL_JOB, $job, false );
                }
            } finally {
                TCV_Classifier_Batch::release_write_guard( $guard );
            }
        }
        wp_clear_scheduled_hook( self::APPROVAL_HOOK );
    }

    public static function approval_watchdog() {
        $job = self::approval_job();
        if ( 'running' === ( $job['status'] ?? '' ) ) {
            self::schedule_approval( max( 5, absint( $job['next_eligible_at'] ?? 0 ) - time() ) );
        }
    }

    /** Explicit nonce-protected authorization is checked by approve_run(). */
    public static function start_approval( $run, $total, $level, $token ) {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            return new WP_Error( 'tcvp_approval_permissions', __( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        $guard = TCV_Classifier_Batch::acquire_write_guard();
        if ( ! $guard ) {
            return new WP_Error( 'tcvp_approval_busy', __( 'Hay otra escritura en curso. Vuelve a intentarlo.', 'taxocommerce-vocabulary-pro' ) );
        }
        try {
            self::refresh_approval_options();
            $existing = self::approval_job();
            if ( $run === ( $existing['run'] ?? '' ) && $total === ( $existing['total'] ?? 0 ) && $token === ( $existing['token'] ?? '' ) ) {
                return true;
            }
            if ( 'running' === ( $existing['status'] ?? '' ) ) {
                return $run === $existing['run'] && $total === $existing['total'] ? true : new WP_Error( 'tcvp_approval_busy', __( 'Hay otra aprobación en curso.', 'taxocommerce-vocabulary-pro' ) );
            }
            $review = self::history()[ $run ] ?? array();
            if ( ! self::is_review( $review ) || ! $total || $total !== absint( $review['reported'] ?? 0 ) ||
                    'running' === ( TCV_Classifier_Batch::status()['status'] ?? '' ) ) {
                return self::storage_error();
            }
            $state = self::approval_state( $run );
            if ( $state['processed'] >= $total && $state['failed'] > 0 ) {
                // Explicit retry of the same durable report; applied rows remain protected by the writer.
                $states = (array) get_option( self::APPROVALS, array() );
                $states[ $run ] = self::initial_approval();
                if ( ! update_option( self::APPROVALS, $states, false ) && $states !== get_option( self::APPROVALS ) ) {
                    return self::storage_error();
                }
            } elseif ( $state['processed'] >= $total ) {
                return self::storage_error();
            }
            $job = array(
                'run' => $run, 'total' => $total, 'user_id' => get_current_user_id(), 'token' => $token,
                'level' => min( 5, max( 1, absint( $level ) ) ), 'status' => 'running',
                'next_eligible_at' => 0, 'retries' => 0, 'message' => '', 'last_block' => array(),
            );
            if ( ! $job['user_id'] || ( ! update_option( self::APPROVAL_JOB, $job, false ) && $job !== self::approval_job() ) ) {
                return self::storage_error();
            }
            self::schedule_approval();
            return true;
        } finally {
            TCV_Classifier_Batch::release_write_guard( $guard );
        }
    }

    /** Cron and browser both advance the same stored authorization and cursor. */
    public static function approval_step( $expected_run = '' ) {
        if ( ! self::approval_busy() ) {
            return;
        }
        $guard = TCV_Classifier_Batch::acquire_write_guard();
        if ( ! $guard ) {
            self::schedule_approval( 30 );
            return;
        }
        $original_user = get_current_user_id();
        try {
            self::refresh_approval_options();
            $job = self::approval_job();
            if ( 'running' !== ( $job['status'] ?? '' ) || ( '' !== $expected_run && $expected_run !== $job['run'] ) ) {
                return;
            }
            $delay = absint( $job['next_eligible_at'] ?? 0 ) - time();
            if ( $delay > 0 ) {
                self::schedule_approval( $delay );
                return;
            }
            wp_set_current_user( absint( $job['user_id'] ) );
            if ( ! get_current_user_id() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) ) {
                $job['status'] = 'error';
                $job['message'] = __( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' );
            } else {
                $review = self::history()[ $job['run'] ] ?? array();
                $before = self::approval_state( $job['run'] )['processed'];
                $budget = self::budget( $job['level'] );
                $budget['rows'] = min( 50, self::effective_rows( $job, $budget ) );
                if ( ! empty( $job['retries'] ) ) {
                    $budget['rows'] = max( 1, (int) floor( $budget['rows'] / pow( 2, min( 3, $job['retries'] ) ) ) );
                }
                $start = microtime( true );
                $cpu_start = TCV_Classifier_Batch::cpu_seconds();
                try {
                    $state = self::approve_batch( $review, $job['total'], false, $budget, true );
                } catch ( Throwable $exception ) {
                    $state = self::storage_error();
                }
                $cpu_end = TCV_Classifier_Batch::cpu_seconds();
                if ( is_wp_error( $state ) || ( $state['processed'] <= $before && $state['processed'] < $job['total'] ) ) {
                    ++$job['retries'];
                    $job['message'] = is_wp_error( $state ) ? $state->get_error_message() : __( 'Lote sin avance. Revisa la carga del servidor.', 'taxocommerce-vocabulary-pro' );
                    if ( $job['retries'] > 3 ) {
                        $job['status'] = 'error';
                    }
                    $job['next_eligible_at'] = time() + max( $budget['delay'], 30 * $job['retries'] );
                } else {
                    $job['retries'] = 0;
                    $job['message'] = '';
                    $job['last_block'] = array(
                        'processed' => $state['processed'] - $before,
                        'seconds' => round( microtime( true ) - $start, 4 ),
                        'php_cpu_seconds' => null === $cpu_start || null === $cpu_end ? null : round( max( 0, $cpu_end - $cpu_start ), 4 ),
                        'php_peak_memory_bytes' => memory_get_peak_usage( true ),
                    );
                    $job['next_eligible_at'] = time() + $budget['delay'];
                    if ( $state['processed'] >= $job['total'] ) {
                        $job['status'] = 'completed';
                    }
                }
            }
            if ( ! update_option( self::APPROVAL_JOB, $job, false ) && $job !== self::approval_job() ) {
                self::schedule_approval( 30 );
                return;
            }
            if ( 'running' === $job['status'] ) {
                self::schedule_approval( max( 5, $job['next_eligible_at'] - time() ) );
            } else {
                wp_clear_scheduled_hook( self::APPROVAL_HOOK );
            }
        } finally {
            wp_set_current_user( $original_user );
            TCV_Classifier_Batch::release_write_guard( $guard );
        }
    }

    public static function approve_run() {
        if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( array( 'message' => __( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) ), 403 );
        }
        $run = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
        $total = isset( $_POST['total'] ) && is_scalar( $_POST['total'] ) ? absint( wp_unslash( $_POST['total'] ) ) : 0;
        if ( ! check_ajax_referer( 'tcvp_approve_' . $run . '_' . $total, 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => __( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) ), 409 );
        }
        $start = isset( $_POST['start'] ) && is_string( $_POST['start'] ) && '1' === sanitize_key( wp_unslash( $_POST['start'] ) );
        if ( $start ) {
            $level = isset( $_POST['level'] ) && is_scalar( $_POST['level'] ) ? absint( wp_unslash( $_POST['level'] ) ) : 2;
            $token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_key( wp_unslash( $_POST['token'] ) ) : '';
            if ( '' === $token || strlen( $token ) > 80 ) {
                wp_send_json_error( array( 'message' => __( 'Operación no disponible para el estado actual.', 'taxocommerce-vocabulary-pro' ) ), 400 );
            }
            $result = self::start_approval( $run, $total, $level, $token );
            if ( is_wp_error( $result ) ) {
                wp_send_json_error( array( 'message' => $result->get_error_message(), 'retryable' => 'tcvp_approval_busy' === $result->get_error_code() ), 409 );
            }
        }
        $job = self::approval_job();
        if ( $run !== ( $job['run'] ?? '' ) || $total !== ( $job['total'] ?? 0 ) ) {
            wp_send_json_error( array( 'message' => __( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) ), 409 );
        }
        if ( 'running' === $job['status'] && absint( $job['next_eligible_at'] ?? 0 ) <= time() ) {
            self::approval_step( $run );
        }
        self::refresh_approval_options();
        $job = self::approval_job();
        if ( $run !== ( $job['run'] ?? '' ) ) {
            wp_send_json_error( array( 'message' => __( 'El análisis ha cambiado o ha caducado. Recarga la página.', 'taxocommerce-vocabulary-pro' ) ), 409 );
        }
        $state = self::approval_state( $run );
        $state['total'] = $total;
        $state['status'] = $job['status'];
        $state['message'] = $job['message'];
        $state['delay'] = max( 5, min( 30, absint( $job['next_eligible_at'] ?? 0 ) - time() ) );
        $state['last'] = self::last_batch_label( $job );
        wp_send_json_success( $state );
    }

    /** An automatic, bounded sample is optional; the full approval never depends on loading a sample. */
    private static function render_sample( $job, $preview ) {
        $pages = max( 1, (int) ceil( absint( $job['reported'] ) / self::settings( $job['filters'] )['review_size'] ) );
        echo '<details><summary>' . esc_html__( 'Revisar muestra de propuestas', 'taxocommerce-vocabulary-pro' ) . '</summary>';
        if ( $preview ) {
            $report = self::review_report( $job, 1 );
            if ( is_wp_error( $report ) ) {
                echo '<p>' . esc_html( $report->get_error_message() ) . '</p></details>';
                return;
            }
            echo '<ul>';
            $shown = 0;
            foreach ( $report['results'] as $item ) {
                $expected = TCV_Classifier_Bulk::expected( $item );
                if ( ! $expected ) {
                    continue;
                }
                $labels = array();
                foreach ( $expected as $proposal ) {
                    $labels[] = $proposal['label'] . ' (' . number_format_i18n( 100 * (float) $proposal['confidence'], 1 ) . '%)';
                }
                echo '<li>#' . esc_html( absint( $item['product_id'] ) ) . ': ' . esc_html( implode( ' · ', $labels ) ) . '</li>';
                if ( ++$shown >= 10 ) {
                    break;
                }
            }
            echo '</ul>';
            if ( ! $shown ) {
                echo '<p>' . esc_html__( 'No hay propuestas verificables en este análisis. Analiza el filtro de nuevo si es anterior a esta versión.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            }
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tcv_classifier_load_review' );
        echo '<input type="hidden" name="action" value="tcv_classifier_load_review"><input type="hidden" name="review_run" value="' . esc_attr( $job['id'] ) . '">';
        echo '<p><label>' . esc_html__( 'Bloque de revisión', 'taxocommerce-vocabulary-pro' ) . ' <input type="number" name="review_page" min="1" max="' . esc_attr( $pages ) . '" value="1" required></label> / ' . esc_html( $pages ) . ' ';
        echo '<button class="button"' . disabled( 'running' === ( TCV_Classifier_Batch::status()['status'] ?? '' ), true, false ) . '>' . esc_html__( 'Cargar bloque de propuestas', 'taxocommerce-vocabulary-pro' ) . '</button></p></form></details>';
    }

    private static function render_approval( $job, $active_job, $preview = true ) {
        $total = absint( $job['reported'] ?? 0 );
        $state = self::approval_state( $job['id'] );
        $approval = self::approval_job();
        $active = 'running' === ( $approval['status'] ?? '' );
        $own = $active && $job['id'] === ( $approval['run'] ?? '' );
        $busy = 'running' === ( $active_job['status'] ?? '' ) || $active;
        $complete = $state['processed'] >= $total && ! $state['failed'];
        echo '<div data-tcv-run-approval="1" data-active="' . esc_attr( $own ? '1' : '0' ) . '" data-run="' . esc_attr( $job['id'] ) . '" data-total="' . esc_attr( $total ) . '" data-cursor="' . esc_attr( $state['processed'] ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'tcvp_approve_' . $job['id'] . '_' . $total ) ) . '" data-confirm="' . esc_attr( __( '¿Aprobar todas las propuestas vigentes de este recorrido? Comprueba la muestra antes de continuar.', 'taxocommerce-vocabulary-pro' ) . ' ' . __( 'Incorporar al maestro', 'taxocommerce-vocabulary-pro' ) ) . '" data-done="' . esc_attr__( 'Aprobación del recorrido finalizada. Recarga para consultar el resultado.', 'taxocommerce-vocabulary-pro' ) . '" data-error="' . esc_attr__( 'Proceso interrumpido. Recarga y vuelve a iniciar; no se repiten las propuestas aplicadas.', 'taxocommerce-vocabulary-pro' ) . '">';
        echo '<p>' . esc_html( $job['started_at'] . ' UTC · ' . $total ) . ' · ' . esc_html__( 'Etiquetas propuestas:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['label_proposals'] ?? 0 ) ) . ' · ' . esc_html__( 'Atributos propuestos:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['attribute_proposals'] ?? 0 ) ) . '</p>';
        $export_url = wp_nonce_url( add_query_arg( array( 'action' => 'tcv_classifier_export_run', 'run' => $job['id'] ), admin_url( 'admin-post.php' ) ), 'tcvp_export_' . $job['id'] );
        echo '<p><a class="button" href="' . esc_url( $export_url ) . '">' . esc_html__( 'Descargar JSON de propuestas', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
        self::render_sample( $job, $preview );
        echo '<p><label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select data-approve-level' . disabled( $busy, true, false ) . '>';
        for ( $level = 1; $level <= 5; ++$level ) {
            echo '<option value="' . esc_attr( $level ) . '"' . selected( $own ? $approval['level'] : ( $job['level'] ?? 2 ), $level, false ) . '>' . esc_html( $level ) . '</option>';
        }
        echo '</select></label> <button type="button" class="button button-primary" data-approve-start' . disabled( $busy || $complete, true, false ) . '>' . esc_html( $state['processed'] >= $total && $state['failed'] ? __( 'Reintentar aprobación', 'taxocommerce-vocabulary-pro' ) : __( 'Aprobar y aplicar todas las propuestas pendientes', 'taxocommerce-vocabulary-pro' ) ) . '</button>';
        echo '</p><progress data-approve-progress max="' . esc_attr( $total ) . '" value="' . esc_attr( min( $total, $state['processed'] ) ) . '"></progress>';
        echo '<p>' . esc_html__( 'Productos revisados:', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<p data-approve-status role="status">' . esc_html( $state['processed'] . ' / ' . $total . ( $job['id'] === ( $approval['run'] ?? '' ) && ! empty( $approval['message'] ) ? ' · ' . $approval['message'] : '' ) ) . '</p>';
        echo '<p>' . esc_html__( 'Último lote PHP:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-last>' . esc_html( $job['id'] === ( $approval['run'] ?? '' ) ? self::last_batch_label( $approval ) : '—' ) . '</span></p>';
        echo '<p>' . esc_html__( 'Aplicadas:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-applied>' . esc_html( $state['applied'] ) . '</span> · ' . esc_html__( 'Omitidas:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-skipped>' . esc_html( $state['skipped'] ) . '</span> · ' . esc_html__( 'Errores:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-failed>' . esc_html( $state['failed'] ) . '</span></p>';
        $generated = absint( $job['label_proposals'] ?? 0 ) + absint( $job['attribute_proposals'] ?? 0 );
        $unreconciled = max( 0, $generated - $state['applied'] - $state['skipped'] - $state['failed'] - $state['excluded'] );
        echo '<p>' . esc_html__( 'Excluidas antes de aplicar:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-excluded>' . esc_html( $state['excluded'] ) . '</span> · ' . esc_html__( 'Sin contabilizar en los resultados:', 'taxocommerce-vocabulary-pro' ) . ' <span data-approve-unreconciled data-generated="' . esc_attr( $generated ) . '">' . esc_html( $unreconciled ) . '</span></p>';
        echo '<p>' . esc_html__( 'El progreso mide productos recorridos, no propuestas aceptadas. Las exclusiones incluyen conceptos sin normalizar, conflictos y límites de elegibilidad. Los recorridos antiguos pueden carecer de este desglose; la diferencia no equivale a propuestas pendientes.', 'taxocommerce-vocabulary-pro' ) . '</p></div>';
    }

    public static function render_review_controls( $active_job ) {
        $history = self::history();
        if ( ! $history ) {
            return;
        }
        echo '<div class="tcv-panel"><h2>' . esc_html__( '2. Revisar y aprobar propuestas', 'taxocommerce-vocabulary-pro' ) . '</h2>';
        echo '<p>' . esc_html__( 'Pausa el escaneo o espera a que termine. Una sola aprobación recorre todas las propuestas del recorrido seleccionado por bloques. WP-Cron continúa en segundo plano y conserva el avance.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        $shown = 0;
        foreach ( $history as $job ) {
            if ( empty( $job['reported'] ) ) {
                continue;
            }
            if ( $shown++ ) {
                echo '<details><summary>' . esc_html( $job['started_at'] . ' UTC' ) . '</summary>';
                self::render_approval( $job, $active_job, false );
                echo '</details>';
            } else {
                self::render_approval( $job, $active_job );
            }
        }
        echo '</div>';
    }

    public static function render_progress( $job ) {
        if ( ! self::is_review( $job ) ) {
            return;
        }
        echo '<div class="tcv-panel" id="tcv-classifier-live" data-run="' . esc_attr( $job['id'] ) . '" data-status="' . esc_attr( $job['status'] ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'tcvp_classifier_tick' ) ) . '"><p><strong>' . esc_html__( 'Estado del Clasificador', 'taxocommerce-vocabulary-pro' ) . ':</strong> <span data-scan-status>' . esc_html( $job['status'] . ' · ' . absint( $job['processed'] ?? 0 ) . ' / ' . absint( $job['total'] ?? 0 ) ) . '</span></p>';
        echo '<progress data-scan-progress max="' . esc_attr( max( 1, absint( $job['total'] ?? 0 ) ) ) . '" value="' . esc_attr( absint( $job['processed'] ?? 0 ) ) . '"></progress>';
        echo '<p>' . esc_html__( 'Clasificados:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-classified>' . esc_html( absint( $job['classified'] ?? 0 ) ) . '</span> · ' . esc_html__( 'Etiquetas propuestas:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-labels>' . esc_html( absint( $job['label_proposals'] ?? 0 ) ) . '</span> · ' . esc_html__( 'Atributos propuestos:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-attributes>' . esc_html( absint( $job['attribute_proposals'] ?? 0 ) ) . '</span> · ' . esc_html__( 'Omitidos:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-excluded>' . esc_html( absint( $job['products_excluded'] ?? 0 ) ) . '</span> · ' . esc_html__( 'Errores:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-failed>' . esc_html( absint( $job['failures'] ?? 0 ) ) . '</span></p>';
        echo '<p>' . esc_html__( 'Errores de lote:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-block-errors>' . esc_html( absint( $job['block_errors'] ?? 0 ) ) . '</span></p>';
        echo '<p data-scan-message>' . esc_html( (string) ( $job['message'] ?? '' ) ) . '</p>';
        if ( isset( $job['cron_retry_at'] ) ) {
            echo '<p>' . esc_html__( 'Reintento automático de programación WP-Cron.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Próximo evento WP-Cron:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-next>' . esc_html( self::next_event_label() ) . '</span></p>';
        echo '<p>' . esc_html__( 'Último lote PHP:', 'taxocommerce-vocabulary-pro' ) . ' <span data-scan-last>' . esc_html( self::last_batch_label( $job ) ) . '</span></p>';
        if ( in_array( $job['status'], array( 'running', 'paused', 'error', 'cancelled' ), true ) ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'tcv_classifier_job' );
            echo '<input type="hidden" name="action" value="tcv_classifier_job"><input type="hidden" name="expected_run" value="' . esc_attr( $job['id'] ) . '"><label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select name="cpu_level">';
            for ( $level = 1; $level <= 5; ++$level ) {
                echo '<option value="' . esc_attr( $level ) . '"' . selected( $job['level'], $level, false ) . '>' . esc_html( $level ) . '</option>';
            }
            echo '</select></label> <button class="button" name="operation" value="speed">' . esc_html__( 'Guardar velocidad', 'taxocommerce-vocabulary-pro' ) . '</button> ';
            if ( 'running' === $job['status'] ) {
                echo '<button class="button" name="operation" value="pause">' . esc_html__( 'Pausar', 'taxocommerce-vocabulary-pro' ) . '</button> ';
                if ( current_user_can( 'manage_options' ) ) {
                    echo '<button class="button" name="operation" value="step">' . esc_html__( 'Procesar siguiente bloque', 'taxocommerce-vocabulary-pro' ) . '</button> ';
                }
            } else {
                echo '<button class="button" name="operation" value="resume">' . esc_html__( 'Reanudar', 'taxocommerce-vocabulary-pro' ) . '</button> ';
            }
            if ( 'cancelled' !== $job['status'] ) {
                echo '<button class="button" name="operation" value="cancel">' . esc_html__( 'Cancelar', 'taxocommerce-vocabulary-pro' ) . '</button>';
            }
            echo '</form>';
            echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) ) . '">' . esc_html__( 'Actualizar progreso', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
        }
        echo '</div>';
    }
}

