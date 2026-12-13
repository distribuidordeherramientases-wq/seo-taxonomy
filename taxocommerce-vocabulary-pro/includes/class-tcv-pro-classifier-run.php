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
    const REPORT_OPTION = 'taxocommerce_vocabulary_classifier_last_report';

    public static function boot() {
        add_action( 'admin_post_tcv_classifier_load_review', array( __CLASS__, 'load_review' ) );
        add_action( 'wp_ajax_tcv_classifier_run_tick', array( __CLASS__, 'tick' ) );
        add_action( 'wp_ajax_tcv_classifier_run_approve', array( __CLASS__, 'approve_run' ) );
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

    public static function render_review_controls( $active_job ) {
        $history = self::history();
        if ( ! $history ) {
            return;
        }
        echo '<div class="tcv-panel"><h2>' . esc_html__( 'Bloques de revisión del Clasificador', 'taxocommerce-vocabulary-pro' ) . '</h2>';
        echo '<p>' . esc_html__( 'Los bloques de revisión se conservan; puedes cargar y aprobar cualquiera de los últimos 20 recorridos. Pausa el proceso o espera a que termine antes de aprobar.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        foreach ( $history as $job ) {
            $count = absint( $job['reported'] ?? 0 );
            if ( ! $count ) {
                continue;
            }
            $pages = (int) ceil( $count / self::settings( $job['filters'] )['review_size'] );
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'tcv_classifier_load_review' );
            echo '<input type="hidden" name="action" value="tcv_classifier_load_review"><input type="hidden" name="review_run" value="' . esc_attr( $job['id'] ) . '">';
            echo '<p>' . esc_html( $job['started_at'] . ' UTC · ' . $count ) . ' <label>' . esc_html__( 'Bloque de revisión', 'taxocommerce-vocabulary-pro' ) . ' <input type="number" name="review_page" min="1" max="' . esc_attr( $pages ) . '" value="1" required></label> / ' . esc_html( $pages ) . ' ';
            echo '<button class="button"' . disabled( 'running' === ( $active_job['status'] ?? '' ), true, false ) . '>' . esc_html__( 'Cargar bloque de propuestas', 'taxocommerce-vocabulary-pro' ) . '</button></p></form>';
        }
        echo '</div>';
    }

    public static function render_progress( $job ) {
        if ( ! self::is_review( $job ) ) {
            return;
        }
        echo '<div class="tcv-panel"><p><strong>' . esc_html__( 'Estado del Clasificador', 'taxocommerce-vocabulary-pro' ) . ':</strong> ' . esc_html( $job['status'] . ' · ' . absint( $job['processed'] ?? 0 ) . ' / ' . absint( $job['total'] ?? 0 ) ) . '</p>';
        echo '<progress max="' . esc_attr( max( 1, absint( $job['total'] ?? 0 ) ) ) . '" value="' . esc_attr( absint( $job['processed'] ?? 0 ) ) . '"></progress>';
        echo '<p>' . esc_html__( 'Clasificados:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['classified'] ?? 0 ) ) . ' · ' . esc_html__( 'Etiquetas propuestas:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['label_proposals'] ?? 0 ) ) . ' · ' . esc_html__( 'Atributos propuestos:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['attribute_proposals'] ?? 0 ) ) . ' · ' . esc_html__( 'Omitidos:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['products_excluded'] ?? 0 ) ) . ' · ' . esc_html__( 'Errores:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $job['failures'] ?? 0 ) ) . '</p>';
        if ( ! empty( $job['message'] ) ) {
            echo '<p>' . esc_html( $job['message'] ) . '</p>';
        }
        if ( ! empty( $job['last_block'] ) ) {
            $block = $job['last_block'];
            echo '<p>' . esc_html__( 'Último lote PHP:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( absint( $block['processed'] ) . ' · ' . $block['seconds'] . ' s · CPU ' . ( $block['php_cpu_seconds'] ?? 'N/D' ) . ' s · ' . round( $block['php_peak_memory_bytes'] / 1048576, 1 ) . ' MiB' ) . '</p>';
        }
        if ( in_array( $job['status'], array( 'running', 'paused', 'error' ), true ) ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'tcv_classifier_job' );
            echo '<input type="hidden" name="action" value="tcv_classifier_job"><label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select name="cpu_level">';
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
            echo '<button class="button" name="operation" value="cancel">' . esc_html__( 'Cancelar', 'taxocommerce-vocabulary-pro' ) . '</button></form>';
            echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) ) . '">' . esc_html__( 'Actualizar progreso', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
        }
        echo '</div>';
    }
}
