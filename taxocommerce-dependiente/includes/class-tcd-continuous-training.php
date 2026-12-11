<?php
/**
 * Manual, resumable M12 course. Its own snapshots live in the existing backup
 * tables; the original course state, snapshots and exams are never replaced.
 *
 * @package TaxoCommerceDependiente
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Dependiente_Continuous_Training {
    const HOOK = 'tcd_continuous_training_tick';
    const LESSON = 12;
    const WATCHDOG = 'tcd_m12_watchdog_checked';

    public static function boot() {
        add_action( self::HOOK, array( __CLASS__, 'tick' ) );
        add_action( 'admin_post_tcd_continuous_training', array( __CLASS__, 'control' ) );
        add_action( 'admin_post_tcd_continuous_training_json', array( __CLASS__, 'download' ) );
        add_action( 'wp_ajax_tcd_m12_progress', array( __CLASS__, 'ajax_progress' ) );
        add_action( 'wp_ajax_tcd_m12_step', array( __CLASS__, 'ajax_step' ) );
        add_action( 'init', array( __CLASS__, 'watchdog' ), 30 );
    }

    /** Source types, in dependency order, and their original lesson. */
    public static function kinds() {
        return array(
            'product_cat' => array( 1, 'termproduct_cat' ),
            'vocabulary'  => array( 3, 'vocabulary' ),
            'product'     => array( 2, 'product' ),
            'page'        => array( 5, 'page' ),
            'post'        => array( 5, 'post' ),
            'faq'         => array( 6, 'faq' ),
            'cross'       => array( 7, 'cross' ),
        );
    }

    public static function ready() {
        $state = TaxoCommerce_Dependiente_Academy::state();
        return 'completed' === (string) ( $state['status'] ?? '' )
            && 'maintenance' === (string) ( $state['phase'] ?? '' )
            && ! empty( $state['run_id'] );
    }

    private static function assert_admin() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-dependiente' ), '', array( 'response' => 403 ) );
        }
    }

    private static $database_failure = array();

    private static function checked( $result, $operation = 'database_operation' ) {
        global $wpdb;
        if ( false === $result || '' !== (string) $wpdb->last_error ) {
            // wpdb may return false before issuing SQL (for example a
            // value exceeding a varchar). Never expose a raw SQL statement.
            $message = (string) $wpdb->last_error;
            $kind = 'write_or_query_failed';
            if ( preg_match( '/data too long|value too long|truncat/i', $message ) ) $kind = 'value_length';
            elseif ( preg_match( '/deadlock|lock wait timeout/i', $message ) ) $kind = 'transaction_contention';
            elseif ( preg_match( '/server has gone away|lost connection|max_allowed_packet/i', $message ) ) $kind = 'connection_or_packet';
            elseif ( preg_match( '/duplicate entry/i', $message ) ) $kind = 'duplicate_key';
            elseif ( preg_match( '/unknown column|doesn.t exist/i', $message ) ) $kind = 'schema';
            elseif ( '' === $message ) $kind = 'wpdb_rejected_or_no_error_detail';
            self::$database_failure = array( 'operation'=>$operation, 'kind'=>$kind );
            throw new RuntimeException( 'm12_database_error' );
        }
        return $result;
    }

    private static function lock_name() {
        global $wpdb;
        return 'tcd_m12_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
    }

    /** Connection-owned lock: released even after a PHP timeout/disconnect. */
    public static function acquire() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic, connection-local worker mutex; must not be cached.
        return '1' === (string) self::checked( $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ) );
    }

    public static function release() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release only the lock owned by this connection.
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
    }

    private static function transactional_tables() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify that a failed exam can roll back all plugin-owned writes, including its checkpoint.
        $count = self::checked( $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_NAME IN (%s,%s,%s,%s,%s)",
            TaxoCommerce_Dependiente_Academy::snapshots_table(), TaxoCommerce_Dependiente_Academy::items_table(), TaxoCommerce_Dependiente_Academy::knowledge_table(),
            TaxoCommerce_Dependiente_Knowledge_Transfer::rules_table(), TaxoCommerce_Dependiente_Knowledge_Transfer::l9_table()
        ) ) );
        return 5 === (int) $count;
    }

    private static function begin() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic unit of learning and checkpoint.
        self::checked( $wpdb->query( 'START TRANSACTION' ), 'begin_transaction' );
    }

    private static function commit() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit only verified learning and its checkpoint together.
        self::checked( $wpdb->query( 'COMMIT' ), 'commit_transaction' );
    }

    private static function rollback() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve previous knowledge on any failure.
        $wpdb->query( 'ROLLBACK' );
    }

    public static function state() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Latest independent M12 snapshot; never use the original course's snapshot pointer.
        $row = self::checked( $wpdb->get_row( $wpdb->prepare(
            'SELECT * FROM %i WHERE lesson=%d ORDER BY id DESC LIMIT 1', TaxoCommerce_Dependiente_Academy::snapshots_table(), self::LESSON
        ), ARRAY_A ) );
        if ( ! is_array( $row ) ) {
            return array();
        }
        $row['progress'] = json_decode( (string) $row['syllabus_json'], true );
        if ( ! is_array( $row['progress'] ) || empty( $row['progress']['course'] ) ) {
            throw new RuntimeException( 'm12_invalid_checkpoint' );
        }
        return $row;
    }

    public static function busy() {
        $state = self::state();
        return in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true );
    }

    private static function counts() {
        return array_fill_keys( array_keys( self::kinds() ), array_fill_keys(
            array( 'scanned', 'new', 'modified', 'unchanged', 'retired', 'processed', 'failed', 'deferred' ), 0
        ) );
    }

    private static function sum( $progress, $field ) {
        return array_sum( array_column( $progress['counts'], $field ) );
    }

    private static function save( &$state, $status ) {
        global $wpdb;
        $progress = $state['progress'];
        $state['status'] = $status;
        $state['source_count'] = self::sum( $progress, 'new' ) + self::sum( $progress, 'modified' ) + self::sum( $progress, 'retired' );
        $state['learned_count'] = self::sum( $progress, 'processed' );
        $state['unlearned_count'] = self::sum( $progress, 'failed' ) + self::sum( $progress, 'deferred' );
        $data = array(
            'status'          => $status,
            'syllabus_json'   => wp_json_encode( $progress, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'source_count'    => $state['source_count'],
            'learned_count'   => $state['learned_count'],
            'unlearned_count' => $state['unlearned_count'],
        );
        if ( 'learning' === $status && empty( $state['sealed_at'] ) ) {
            $data['sealed_at'] = $state['sealed_at'] = current_time( 'mysql' );
        }
        if ( in_array( $status, array( 'completed', 'quality_failed' ), true ) ) {
            $data['completed_at'] = $state['completed_at'] = current_time( 'mysql' );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Persistent M12 checkpoint, not a transient or original-course update.
        self::checked( $wpdb->update( TaxoCommerce_Dependiente_Academy::snapshots_table(), $data, array( 'id' => absint( $state['id'] ), 'lesson' => self::LESSON ) ), 'save_checkpoint' );
    }

    private static function start() {
        global $wpdb;
        $state = self::state();
        if ( in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true ) ) {
            return;
        }
        $course = (string) TaxoCommerce_Dependiente_Academy::state()['run_id'];
        // A v1 exam could store its verdict in the queue status column.
        // Preserve the damaged run for diagnosis; a fresh snapshot uses only
        // previously certified baselines, not those malformed statuses.
        $legacy_exam = ! empty( $state['progress']['quality'][9]['l9_revisions']['l9-evidence-v1'] );
        if ( ! $legacy_exam && in_array( (string) ( $state['status'] ?? '' ), array( 'stopped', 'error' ), true ) && $course === $state['progress']['course'] ) {
            $state['progress']['error'] = '';
            unset( $state['progress']['database_failure'] );
            $state['progress']['attempts'] = 0;
            $state['progress']['next_batch_at'] = 0;
            self::save( $state, 'scan' === $state['progress']['phase'] ? 'building' : 'learning' );
            return;
        }
        $progress = array(
            'course'     => $course,
            'phase'      => 'scan',
            'kind_index' => 0,
            'cursor'     => 0,
            'counts'     => self::counts(),
            'thresholds' => TaxoCommerce_Dependiente_Intelligence::quality_thresholds(),
            'quality'    => array(),
            'attempts'   => 0,
            'error'      => '',
            'last_progress_at' => current_time( 'mysql' ),
            'next_batch_at' => 0,
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Own M12 snapshot; original L1-L10 and M11 data are untouched.
        self::checked( $wpdb->insert( TaxoCommerce_Dependiente_Academy::snapshots_table(), array(
            'run_id' => wp_generate_uuid4(),
            'lesson' => self::LESSON,
            'status' => 'building',
            'source_count' => 0,
            'syllabus_json' => wp_json_encode( $progress ),
            'created_at' => current_time( 'mysql' ),
        ) ) );
    }

    public static function stop() {
        $state = self::state();
        if ( in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true ) ) {
            self::save( $state, 'stopped' );
        }
        wp_clear_scheduled_hook( self::HOOK );
    }

    /** WP-Cron is a backup, not a prerequisite for an eligible batch. */
    private static function schedule( $delay, $replace = false ) {
        $when = time() + max( 1, absint( $delay ) );
        try {
            $next = wp_next_scheduled( self::HOOK );
            if ( $next && $replace && abs( $next - $when ) > 1 ) {
                $cleared = wp_clear_scheduled_hook( self::HOOK, array(), true );
                if ( false === $cleared || is_wp_error( $cleared ) ) {
                    throw new RuntimeException( 'm12_schedule_clear_error' );
                }
                $next = wp_next_scheduled( self::HOOK );
            }
            if ( ! $next ) {
                $result = wp_schedule_single_event( $when, self::HOOK, array(), true );
                if ( is_wp_error( $result ) || false === $result ) {
                    throw new RuntimeException( 'm12_schedule_error' );
                }
            }
            return true;
        } catch ( Throwable $error ) {
            TaxoCommerce_Dependiente_Academy::log( 'm12_schedule_warning', array( 'code' => $error->getMessage() ) );
            return false;
        }
    }

    private static function active( $state ) {
        return in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true );
    }

    private static function remaining_delay( $state ) {
        return max( 0, absint( $state['progress']['next_batch_at'] ?? 0 ) - time() );
    }

    /** Repair an active but orphaned cron queue on ordinary WordPress visits. */
    public static function watchdog() {
        if ( wp_doing_cron() || wp_doing_ajax() ) return;
        $next = wp_next_scheduled( self::HOOK );
        if ( $next && $next >= time() - 15 && $next <= time() + 120 ) return;
        if ( get_transient( self::WATCHDOG ) ) return;
        set_transient( self::WATCHDOG, 1, 30 );
        $locked = false;
        try {
            $locked = self::acquire();
            if ( ! $locked ) return;
            $state = self::state();
            if ( self::active( $state ) ) {
                $delay = max( 1, self::remaining_delay( $state ) );
                self::schedule( $delay, true );
            }
        } catch ( Throwable $error ) {
            // Ordinary site requests must never fail because of the watchdog.
        } finally {
            if ( $locked ) self::release();
        }
    }

    public static function control() {
        self::assert_admin();
        check_admin_referer( 'tcd_continuous_training' );
        $action = isset( $_POST['tcd_m12_action'] ) && is_string( $_POST['tcd_m12_action'] ) ? sanitize_key( wp_unslash( $_POST['tcd_m12_action'] ) ) : '';
        $notice = 'busy';
        $locked = false;
        try {
            $locked = self::acquire();
            if ( $locked ) {
                if ( 'stop' === $action ) {
                    self::stop();
                    $notice = 'stopped';
                } elseif ( 'start' === $action && self::ready() ) {
                    if ( ! self::transactional_tables() ) {
                        throw new RuntimeException( 'm12_requires_innodb' );
                    }
                    self::start();
                    self::schedule( max( 1, self::remaining_delay( self::state() ) ), true );
                    $notice = 'started';
                } else {
                    $notice = 'not_ready';
                }
            }
        } catch ( Throwable $error ) {
            $notice = 'error';
            TaxoCommerce_Dependiente_Academy::log( 'm12_control_error', array( 'code' => $error->getMessage() ) );
        } finally {
            if ( $locked ) self::release();
        }
        wp_safe_redirect( add_query_arg( 'tcd_m12_notice', $notice, admin_url( 'admin.php?page=taxocommerce-dependiente' ) ) . '#tcd-m12-training' );
        exit;
    }

    private static function table_exists( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional source may be installed or removed between runs.
        return $table === (string) self::checked( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) );
    }

    /** Keyset pagination, not offsets or a timestamp-only cursor. */
    private static function live_ids( $kind, $cursor, $limit ) {
        global $wpdb;
        if ( in_array( $kind, array( 'product', 'post', 'page' ), true ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Stable ID traversal; WP_Query offsets can omit concurrent additions/deletions.
            $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM %i WHERE post_type=%s AND post_status='publish' AND ID>%d ORDER BY ID ASC LIMIT %d", $wpdb->posts, $kind, $cursor, $limit ) );
        } elseif ( 'product_cat' === $kind ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Categories have no native modified timestamp; scan their IDs and compare learned signatures.
            $ids = $wpdb->get_col( $wpdb->prepare( "SELECT term_id FROM %i WHERE taxonomy='product_cat' AND term_id>%d ORDER BY term_id ASC LIMIT %d", $wpdb->term_taxonomy, $cursor, $limit ) );
        } elseif ( 'faq' === $kind ) {
            $table = $wpdb->prefix . 'seo_faq';
            if ( ! self::table_exists( $table ) ) return array();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional live FAQ source, no writes.
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE active=1 AND id>%d ORDER BY id ASC LIMIT %d', $table, $cursor, $limit ) );
        } else {
            $voc = $wpdb->prefix . 'seo_vocabulary';
            $rel = $wpdb->prefix . 'seo_object_vocabulary';
            if ( ! self::table_exists( $voc ) ) return array();
            if ( 'vocabulary' === $kind ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Same applicable L3 TIPO/ROL sources as initial Academy.
                $ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE active=1 AND semantic_group IN ('tipo','rol') AND id>%d ORDER BY id ASC LIMIT %d", $voc, $cursor, $limit ) );
            } else {
                if ( ! self::table_exists( $rel ) ) return array();
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Same cross-source contract as L7, without offset pagination.
                $ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT v.id FROM %i v INNER JOIN %i r ON r.vocabulary_id=v.id WHERE v.active=1 AND v.id>%d GROUP BY v.id HAVING SUM(r.object_type='product' AND r.status=1)>0 AND SUM(r.object_type IN ('post','page') AND r.status=1)>0 ORDER BY v.id ASC LIMIT %d",
                    $voc, $rel, $cursor, $limit
                ) );
            }
        }
        self::checked( $ids );
        return array_map( 'absint', (array) $ids );
    }

    private static function prior_ids( $state, $kind, $cursor, $limit ) {
        global $wpdb;
        list( $lesson, $type ) = self::kinds()[ $kind ];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Include previous material to detect retirement/deletion, including categories. Never treat a failed M12 item as a learned baseline.
        $ids = self::checked( $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT i.source_id FROM %i i INNER JOIN %i s ON s.id=i.snapshot_id WHERE i.source_id>%d AND ((s.lesson=12 AND s.id<%d AND i.source_type=%s AND i.status IN ('learned','retired')) OR (s.run_id=%s AND s.lesson=%d AND i.source_type=%s)) ORDER BY i.source_id ASC LIMIT %d",
            TaxoCommerce_Dependiente_Academy::items_table(), TaxoCommerce_Dependiente_Academy::snapshots_table(), $cursor, $state['id'], $kind, $state['progress']['course'], $lesson, $type, $limit
        ) ) );
        return array_map( 'absint', (array) $ids );
    }

    public static function merge_ids( $live, $prior, $limit ) {
        $ids = array_values( array_unique( array_merge( $live, $prior ) ) );
        sort( $ids, SORT_NUMERIC );
        return array_slice( $ids, 0, $limit );
    }

    private static function material( $kind, $id ) {
        if ( 'product' === $kind ) {
            $items = array();
            foreach ( array( 2, 4, 9 ) as $lesson ) {
                $item = self::checked( TaxoCommerce_Dependiente_Sources::product_item( $lesson, $id ) );
                if ( ! is_array( $item ) || absint( $item['source_id'] ?? 0 ) !== $id || 'product' !== ( $item['source_type'] ?? '' ) ) return array();
                $items[] = $item;
            }
            return $items;
        }
        switch ( $kind ) {
            case 'product_cat': $item = TaxoCommerce_Dependiente_Sources::category_item( $id ); break;
            case 'page':
            case 'post': $item = TaxoCommerce_Dependiente_Sources::content_item( $id ); break;
            case 'faq': $item = TaxoCommerce_Dependiente_Sources::faq_item( $id ); break;
            case 'vocabulary': $item = TaxoCommerce_Dependiente_Sources::vocabulary_item( $id ); break;
            case 'cross': $item = TaxoCommerce_Dependiente_Sources::cross_item( $id ); break;
            default: return array();
        }
        self::checked( $item );
        return is_array( $item ) && absint( $item['source_id'] ?? 0 ) === $id && self::kinds()[ $kind ][1] === ( $item['source_type'] ?? '' ) ? array( $item ) : array();
    }

    public static function signature( $items ) {
        $signatures = array();
        foreach ( $items as $item ) {
            $signatures[ absint( $item['lesson'] ) ] = (string) $item['signature'];
        }
        ksort( $signatures, SORT_NUMERIC );
        return hash( 'sha256', wp_json_encode( $signatures ) );
    }

    /** The historical baseline is deliberately not the automatically refreshed knowledge table. */
    private static function baseline( $state, $kind, $id, $items ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Last individually successful M12 unit, even if a different unit failed.
        $previous = self::checked( $wpdb->get_row( $wpdb->prepare(
            "SELECT i.signature,i.status FROM %i i INNER JOIN %i s ON s.id=i.snapshot_id WHERE s.lesson=12 AND s.id<%d AND i.source_type=%s AND i.source_id=%d AND i.status IN ('learned','retired') ORDER BY s.id DESC LIMIT 1",
            TaxoCommerce_Dependiente_Academy::items_table(), TaxoCommerce_Dependiente_Academy::snapshots_table(), $state['id'], $kind, $id
        ), ARRAY_A ) );
        if ( is_array( $previous ) ) {
            return $previous;
        }
        $signatures = array();
        $known = false;
        $expected = $items;
        if ( ! $expected ) {
            list( $lesson, $type ) = self::kinds()[ $kind ];
            $expected = array( array( 'lesson' => $lesson, 'source_type' => $type ) );
        }
        foreach ( $expected as $item ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read immutable original course material, not automatic maintenance timestamps.
            $value = self::checked( $wpdb->get_var( $wpdb->prepare(
                'SELECT i.signature FROM %i i INNER JOIN %i s ON s.id=i.snapshot_id WHERE s.run_id=%s AND s.lesson=%d AND i.source_type=%s AND i.source_id=%d LIMIT 1',
                TaxoCommerce_Dependiente_Academy::items_table(), TaxoCommerce_Dependiente_Academy::snapshots_table(), $state['progress']['course'], $item['lesson'], $item['source_type'], $id
            ) ) );
            if ( null !== $value ) {
                $known = true;
                $signatures[] = array( 'lesson' => $item['lesson'], 'signature' => $value );
            }
        }
        return $known ? array( 'status' => 'learned', 'signature' => self::signature( $signatures ) ) : array();
    }

    public static function classify( $baseline, $live, $signature, $usable ) {
        if ( ! $live ) {
            return empty( $baseline ) || 'retired' === $baseline['status'] ? 'unchanged' : 'retired';
        }
        if ( empty( $baseline ) || 'retired' === $baseline['status'] ) return 'new';
        return $usable && hash_equals( (string) $baseline['signature'], $signature ) ? 'unchanged' : 'modified';
    }

    private static function scan( &$state, $limit, $deadline ) {
        global $wpdb;
        $kinds = array_keys( self::kinds() );
        $index = absint( $state['progress']['kind_index'] );
        if ( ! isset( $kinds[ $index ] ) ) {
            $state['progress']['phase'] = 'train';
            $state['progress']['last_progress_at'] = current_time( 'mysql' );
            self::save( $state, 'learning' );
            return 0;
        }
        $kind = $kinds[ $index ];
        $cursor = absint( $state['progress']['cursor'] );
        $live = self::live_ids( $kind, $cursor, $limit );
        $prior = self::prior_ids( $state, $kind, $cursor, $limit );
        $ids = self::merge_ids( $live, $prior, $limit );
        if ( ! $ids ) {
            ++$state['progress']['kind_index'];
            $state['progress']['cursor'] = 0;
            $state['progress']['last_progress_at'] = current_time( 'mysql' );
            self::save( $state, 'building' );
            return 0;
        }
        $done = 0;
        foreach ( $ids as $id ) {
            if ( $done && microtime( true ) >= $deadline ) break;
            $is_live = in_array( $id, $live, true );
            $items = $is_live ? self::material( $kind, $id ) : array();
            $signature = self::signature( $items );
            $baseline = self::baseline( $state, $kind, $id, $items );
            $change = self::classify( $baseline, $is_live, $signature, ! empty( $items ) );
            $next = $state;
            ++$next['progress']['counts'][ $kind ]['scanned'];
            ++$next['progress']['counts'][ $kind ][ $change ];
            $next['progress']['cursor'] = $id;
            $next['progress']['last_progress_at'] = current_time( 'mysql' );
            $next['progress']['attempts'] = 0;
            self::begin();
            try {
                if ( 'unchanged' !== $change ) {
                    $payload = array( 'change' => $change, 'items' => $items );
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Idempotent candidate row and cursor are committed atomically.
                    self::checked( $wpdb->replace( TaxoCommerce_Dependiente_Academy::items_table(), array(
                        'snapshot_id' => $state['id'], 'lesson' => self::LESSON,
                        'source_type' => $kind, 'source_id' => $id, 'source_key' => $kind . ':' . $id,
                        'signature' => $signature, 'title' => (string) ( $items[0]['title'] ?? '' ),
                        'payload_json' => wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
                        'status' => 'pending',
                    ) ) );
                }
                self::save( $next, 'building' );
                self::commit();
                $state = $next;
            } catch ( Throwable $error ) {
                self::rollback();
                throw $error;
            }
            ++$done;
        }
        return $done;
    }

    private static function is_live( $kind, $id ) {
        $ids = self::live_ids( $kind, max( 0, $id - 1 ), 1 );
        return isset( $ids[0] ) && $id === $ids[0];
    }

    private static function record( &$state, $row, $payload, $status, $report, $reason = '' ) {
        global $wpdb;
        if ( ! in_array( $status, array( 'learned', 'retired', 'deferred', 'failed' ), true ) ) {
            throw new RuntimeException( 'm12_invalid_queue_status' );
        }
        $kind = $row['source_type'];
        $field = in_array( $status, array( 'learned', 'retired' ), true ) ? 'processed' : ( 'deferred' === $status ? 'deferred' : 'failed' );
        ++$state['progress']['counts'][ $kind ][ $field ];
        $state['progress']['last_progress_at'] = current_time( 'mysql' );
        $state['progress']['attempts'] = 0;
        foreach ( (array) ( $report['phases'] ?? array() ) as $lesson => $phase ) {
            if ( ! isset( $state['progress']['quality'][ $lesson ] ) ) {
                $state['progress']['quality'][ $lesson ] = array_fill_keys( array( 'evaluated', 'top1', 'top3', 'top8', 'failed_units' ), 0 );
            }
            foreach ( array( 'evaluated', 'top1', 'top3', 'top8' ) as $key ) {
                $state['progress']['quality'][ $lesson ][ $key ] += absint( $phase[ $key ] ?? 0 );
            }
            $quality = &$state['progress']['quality'][ $lesson ];
            $pending = absint( $phase['pending_count'] ?? 0 );
            $quality['pending_cases'] = absint( $quality['pending_cases'] ?? 0 ) + $pending;
            if ( empty( $phase['passed'] ) ) {
                if ( $pending && empty( $phase['failed_count'] ) ) {
                    $quality['deferred_units'] = absint( $quality['deferred_units'] ?? 0 ) + 1;
                } else {
                    ++$quality['failed_units'];
                }
            }
            foreach ( (array) ( $phase['cases'] ?? array() ) as $case ) {
                if ( empty( $case['exam_revision'] ) ) continue;
                $revision = (string) $case['exam_revision'];
                $exam_status = (string) $case['exam_status'];
                $quality['l9_revisions'][ $revision ][ $exam_status ] = absint( $quality['l9_revisions'][ $revision ][ $exam_status ] ?? 0 ) + 1;
                $depth = (string) ( $case['exam_depth'] ?? 'full' );
                $quality['l9_depth_counts'][ $depth ][ $exam_status ] = absint( $quality['l9_depth_counts'][ $depth ][ $exam_status ] ?? 0 ) + 1;
                $scope = (string) ( $case['need_scope'] ?? 'unknown' );
                $quality['l9_scope_counts'][ $scope ][ $exam_status ] = absint( $quality['l9_scope_counts'][ $scope ][ $exam_status ] ?? 0 ) + 1;
                foreach ( (array) ( $case['candidate_counts'] ?? array() ) as $key => $count ) {
                    $quality['l9_candidate_counts'][ $key ] = absint( $quality['l9_candidate_counts'][ $key ] ?? 0 ) + absint( $count );
                }
            }
            $counts = (array) ( $quality['l9_candidate_counts'] ?? array() );
            if ( $counts ) {
                $matches = absint( $counts['matches'] ?? 0 );
                $verified = $matches + absint( $counts['does_not_match'] ?? 0 );
                $total = $verified + absint( $counts['unknown'] ?? 0 );
                $quality['l9_precision_verified'] = $verified ? $matches / $verified : null;
                $quality['l9_candidate_coverage'] = $total ? $verified / $total : null;
            }
            unset( $quality );
        }
        $payload['report'] = $report;
        $json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE );
        if ( false === $json ) throw new RuntimeException( 'm12_payload_encoding_error' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve exact source material and evaluation evidence in its own M12 snapshot.
        self::checked( $wpdb->update( TaxoCommerce_Dependiente_Academy::items_table(), array(
            'status' => $status, 'reason' => $reason,
            'payload_json' => $json,
            'learned_at' => current_time( 'mysql' ),
        ), array( 'id' => absint( $row['id'] ), 'snapshot_id' => absint( $state['id'] ) ) ), 'record_learning_unit' );
        self::save( $state, 'learning' );
    }

    private static function train( &$state, $limit, $deadline ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded, durable pending queue; never advance beyond an uncommitted item.
        $rows = self::checked( $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM %i WHERE snapshot_id=%d AND status='pending' ORDER BY id ASC LIMIT %d", TaxoCommerce_Dependiente_Academy::items_table(), $state['id'], $limit
        ), ARRAY_A ) );
        if ( ! $rows ) {
            $state['progress']['last_progress_at'] = current_time( 'mysql' );
            self::save( $state, self::sum( $state['progress'], 'failed' ) || self::sum( $state['progress'], 'deferred' ) ? 'quality_failed' : 'completed' );
            TaxoCommerce_Dependiente_Academy::log( 'm12_training_finished', array( 'snapshot_id' => $state['id'], 'status' => $state['status'], 'counts' => $state['progress']['counts'] ) );
            return 0;
        }
        $done = 0;
        foreach ( $rows as $row ) {
            if ( $done && microtime( true ) >= $deadline ) break;
            $payload = json_decode( (string) $row['payload_json'], true );
            if ( ! is_array( $payload ) || ! isset( $payload['change'], $payload['items'] ) || ! isset( self::kinds()[ $row['source_type'] ] ) ) throw new RuntimeException( 'm12_invalid_candidate' );
            $id = absint( $row['source_id'] );
            $kind = $row['source_type'];
            $live = self::is_live( $kind, $id );
            $current = $live ? self::material( $kind, $id ) : array();
            $next = $state;
            $report = array();
            $reason = '';
            $status = 'failed';
            self::begin();
            try {
                if ( ( 'retired' === $payload['change'] ) !== ! $live || ! hash_equals( (string) $row['signature'], self::signature( $current ) ) ) {
                    $status = 'deferred';
                    $reason = 'source_changed_during_run';
                } elseif ( ! $live ) {
                    TaxoCommerce_Dependiente_Intelligence::retire_continuous_source( $kind, $id );
                    $status = 'retired';
                } elseif ( ! $current ) {
                    $reason = 'source_unreadable';
                } else {
                    $report = TaxoCommerce_Dependiente_Intelligence::train_continuous_source( $payload['items'], 'maintenance:m12:' . $state['id'] . ':' . $row['id'], $state['progress']['thresholds'] );
                    $status = ! empty( $report['passed'] ) ? 'learned' : ( ! empty( $report['deferred'] ) ? 'deferred' : 'failed' );
                    $reason = (string) ( $report['reason'] ?? '' );
                }
                if ( 'failed' === $status || ( 'deferred' === $status && ! empty( $report['deferred'] ) ) ) {
                    self::rollback();
                    self::begin();
                }
                self::record( $next, $row, $payload, $status, $report, $reason );
                self::commit();
                $state = $next;
            } catch ( Throwable $error ) {
                self::rollback();
                throw $error;
            }
            ++$done;
        }
        return $done;
    }

    public static function tick() {
        return self::run_batch();
    }

    /**
     * All drivers share one connection-owned lock, durable cooldown and worker.
     * Never run another snapshot requested by an old administrator tab.
     */
    private static function run_batch( $snapshot_id = 0, $budget = 5 ) {
        self::$database_failure = array();
        $locked = false;
        $state = array();
        $worked = false;
        $next_delay = null;
        try {
            $locked = self::acquire();
            if ( ! $locked ) return false;
            $state = self::state();
            if ( ! self::active( $state ) || ( $snapshot_id && $snapshot_id !== absint( $state['id'] ) ) ) return false;
            $wait = self::remaining_delay( $state );
            if ( $wait ) {
                self::schedule( $wait );
                return false;
            }
            if ( ! self::ready() || (string) TaxoCommerce_Dependiente_Academy::state()['run_id'] !== $state['progress']['course'] || ! self::transactional_tables() ) {
                throw new RuntimeException( 'm12_course_or_database_not_ready' );
            }
            $sample = TaxoCommerce_Dependiente_Load::begin();
            // The durable retry time also protects against a killed request
            // when the cron scheduler is unavailable. The DB lock protects
            // concurrent drivers even if a single source takes longer.
            $state['progress']['next_batch_at'] = time() + 60;
            ++$state['progress']['attempts'];
            if ( $state['progress']['attempts'] > 3 ) throw new RuntimeException( 'm12_repeated_interruption' );
            self::save( $state, $state['status'] );
            self::schedule( 60, true );
            $limit = max( 1, min( 30, TaxoCommerce_Dependiente_Load::batch_size() ) );
            $deadline = microtime( true ) + max( 1, min( 5, (float) $budget ) );
            $done = 'building' === $state['status'] ? self::scan( $state, $limit, $deadline ) : self::train( $state, $limit, $deadline );
            TaxoCommerce_Dependiente_Load::finish( $sample, $done );
            $state['progress']['attempts'] = 0;
            $next_delay = self::active( $state ) ? max( 1, absint( TaxoCommerce_Dependiente_Load::delay() ) ) : null;
            $state['progress']['next_batch_at'] = null === $next_delay ? 0 : time() + $next_delay;
            self::save( $state, $state['status'] );
            if ( null !== $next_delay ) {
                self::schedule( $next_delay, true );
            } else {
                wp_clear_scheduled_hook( self::HOOK );
            }
            $worked = true;
        } catch ( Throwable $error ) {
            $next_delay = null;
            $database_failure = self::$database_failure;
            if ( $locked && ! empty( $state['id'] ) ) {
                try {
                    $state = self::state();
                    $state['progress']['error'] = sanitize_text_field( $error->getMessage() );
                    if ( $database_failure ) $state['progress']['database_failure'] = $database_failure;
                    $state['progress']['next_batch_at'] = 0;
                    self::save( $state, 'error' );
                } catch ( Throwable $ignored ) {
                    // Preserve last committed database checkpoint.
                }
            }
            TaxoCommerce_Dependiente_Academy::log( 'm12_training_error', array( 'code' => $error->getMessage(), 'database_failure'=>$database_failure ) );
            if ( $locked ) wp_clear_scheduled_hook( self::HOOK );
        } finally {
            if ( $locked ) self::release();
        }
        return $worked;
    }

    public static function last_completed() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Last completely successful M12 run, independent of automatic cron cursor.
        return (string) self::checked( $wpdb->get_var( $wpdb->prepare(
            "SELECT completed_at FROM %i WHERE lesson=12 AND status='completed' ORDER BY id DESC LIMIT 1", TaxoCommerce_Dependiente_Academy::snapshots_table()
        ) ) );
    }

    public static function render() {
        echo '<div id="tcd-m12-training" class="card" style="max-width:none">';
        echo '<h3>' . esc_html__( 'M12 · Continuous training', 'taxocommerce-dependiente' ) . '</h3>';
        echo '<p>' . esc_html__( 'Review new and changed published products, product categories, pages, posts and available semantic sources without resetting the original course. Only changed learning signatures are queued.', 'taxocommerce-dependiente' ) . '</p>';
        try {
            $state = self::state();
            $last = self::last_completed();
        } catch ( Throwable $error ) {
            echo '<p>' . esc_html__( 'M12 could not read its checkpoint.', 'taxocommerce-dependiente' ) . '</p></div>';
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notification key from a fixed allowlist.
        $notice = isset( $_GET['tcd_m12_notice'] ) && is_string( $_GET['tcd_m12_notice'] ) ? sanitize_key( wp_unslash( $_GET['tcd_m12_notice'] ) ) : '';
        $notices = array(
            'started' => __( 'M12 scheduled.', 'taxocommerce-dependiente' ),
            'stopped' => __( 'M12 stopped; progress preserved.', 'taxocommerce-dependiente' ),
            'busy' => __( 'M12 is processing a batch. Try again after the batch finishes.', 'taxocommerce-dependiente' ),
            'not_ready' => __( 'Complete L1–L10 and M11 before starting M12 training.', 'taxocommerce-dependiente' ),
            'error' => __( 'M12 could not start. Check the learning log.', 'taxocommerce-dependiente' ),
        );
        if ( isset( $notices[ $notice ] ) ) echo '<p role="status">' . esc_html( $notices[ $notice ] ) . '</p>';
        echo '<p><strong>' . esc_html__( 'Last completed M12 training:', 'taxocommerce-dependiente' ) . '</strong> ' . esc_html( $last ?: '—' ) . '</p>';
        if ( self::ready() || in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true ) ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            wp_nonce_field( 'tcd_continuous_training' );
            echo '<input type="hidden" name="action" value="tcd_continuous_training">';
            if ( self::ready() ) echo '<button class="button button-primary" name="tcd_m12_action" value="start">' . esc_html__( 'Start / resume continuous training M12', 'taxocommerce-dependiente' ) . '</button> ';
            echo '<button class="button" name="tcd_m12_action" value="stop">' . esc_html__( 'Stop M12 training', 'taxocommerce-dependiente' ) . '</button></form>';
        } else {
            echo '<p>' . esc_html( $notices['not_ready'] ) . '</p>';
        }
        $active = in_array( (string) ( $state['status'] ?? '' ), array( 'building', 'learning' ), true );
        echo '<div id="tcd-m12-progress" data-active="' . esc_attr( $active ? '1' : '0' ) . '" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'tcd_m12_progress' ) ) . '" data-step-nonce="' . esc_attr( wp_create_nonce( 'tcd_m12_step' ) ) . '" data-snapshot="' . esc_attr( (string) ( $state['id'] ?? 0 ) ) . '" data-error="' . esc_attr__( 'M12 could not read its checkpoint.', 'taxocommerce-dependiente' ) . '">';
        echo '<p data-m12-poll-error role="status" hidden></p><div data-m12-progress-body>';
        self::render_progress( $state );
        echo '</div></div>';
        if ( $active ) {
            wp_enqueue_script( 'taxocommerce-dependiente-m12-progress', plugins_url( 'assets/m12-progress.js', TAXOCOMMERCE_DEPENDIENTE_FILE ), array(), TAXOCOMMERCE_DEPENDIENTE_VERSION, true );
        }
        if ( $state ) {
            echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=tcd_continuous_training_json' ), 'tcd_continuous_training_json' ) ) . '">' . esc_html__( 'Download M12 audit (JSON)', 'taxocommerce-dependiente' ) . '</a></p>';
            TaxoCommerce_Dependiente_M12_Diagnostics::render( $state );
            echo '<p class="description">' . esc_html__( 'Detailed diagnostics are refreshed when the page is reloaded.', 'taxocommerce-dependiente' ) . '</p>';
        }
        echo '</div>';
    }

    /** Read exclusively from the persisted M12 checkpoint, not the live catalogue. */
    public static function progress_summary( $state ) {
        $progress = $state['progress'];
        $kinds = array_keys( self::kinds() );
        $groups = count( $kinds );
        $scanning = 'scan' === $progress['phase'];
        $index = min( $groups, absint( $progress['kind_index'] ) );
        $detected = self::sum( $progress, 'new' ) + self::sum( $progress, 'modified' ) + self::sum( $progress, 'retired' );
        $processed = self::sum( $progress, 'processed' );
        $failed = self::sum( $progress, 'failed' );
        $deferred = self::sum( $progress, 'deferred' );
        $resolved = min( $detected, $processed + $failed + $deferred );
        $terminal = in_array( $state['status'], array( 'completed', 'quality_failed' ), true );
        return array(
            'active' => in_array( $state['status'], array( 'building', 'learning' ), true ),
            'scanning' => $scanning,
            'groups_total' => $groups,
            'groups_done' => $scanning ? $index : $groups,
            'kind' => $scanning ? ( $kinds[ $index ] ?? '' ) : '',
            'scanned' => self::sum( $progress, 'scanned' ),
            'detected' => $detected,
            'processed' => $processed,
            'failed' => $failed,
            'deferred' => $deferred,
            'resolved' => $resolved,
            'pending' => max( 0, $detected - $resolved ),
            'percent' => $scanning ? null : ( $detected ? round( 100 * $resolved / $detected, 1 ) : ( $terminal ? 100.0 : 0.0 ) ),
            'last_progress_at' => (string) ( $progress['last_progress_at'] ?? '' ),
        );
    }

    /** Authenticated browser fallback; only advance the already active run. */
    public static function ajax_step() {
        self::assert_admin();
        check_ajax_referer( 'tcd_m12_step', 'nonce' );
        $raw = isset( $_POST['snapshot'] ) && is_string( $_POST['snapshot'] ) ? sanitize_text_field( wp_unslash( $_POST['snapshot'] ) ) : '';
        $snapshot = ctype_digit( $raw ) ? absint( $raw ) : 0;
        if ( ! $snapshot ) wp_send_json_error( array( 'message' => __( 'M12 could not read its checkpoint.', 'taxocommerce-dependiente' ) ), 400 );
        self::run_batch( $snapshot, 5 );
        self::send_progress( $snapshot );
    }

    /** Read-only authenticated status; never advances, starts or schedules training. */
    public static function ajax_progress() {
        self::assert_admin();
        check_ajax_referer( 'tcd_m12_progress', 'nonce' );
        self::send_progress();
    }

    private static function send_progress( $snapshot = 0 ) {
        try {
            $state = self::state();
            ob_start();
            try {
                self::render_progress( $state );
            } finally {
                $html = ob_get_clean();
            }
            wp_send_json_success( array(
                'html' => $html,
                'active' => self::active( $state ) && ( ! $snapshot || $snapshot === absint( $state['id'] ) ),
                'retry_after' => max( 2, min( 15, self::remaining_delay( $state ) ) ),
                // Rotate only after a successfully authenticated batch request.
                'step_nonce' => $snapshot ? wp_create_nonce( 'tcd_m12_step' ) : '',
            ) );
        } catch ( Throwable $error ) {
            wp_send_json_error( array( 'message' => __( 'M12 could not read its checkpoint.', 'taxocommerce-dependiente' ) ), 500 );
        }
    }

    private static function render_progress( $state ) {
        if ( ! $state ) {
            echo '<p>' . esc_html__( 'No M12 training yet.', 'taxocommerce-dependiente' ) . '</p>';
            return;
        }
        $status_labels = array(
            'building' => __( 'Detecting changes', 'taxocommerce-dependiente' ),
            'learning' => __( 'Learning and evaluating', 'taxocommerce-dependiente' ),
            'stopped' => __( 'Stopped', 'taxocommerce-dependiente' ),
            'error' => __( 'Error', 'taxocommerce-dependiente' ),
            'completed' => __( 'Completed', 'taxocommerce-dependiente' ),
            'quality_failed' => __( 'Completed with pending corrections', 'taxocommerce-dependiente' ),
        );
        echo '<p><strong>' . esc_html__( 'Status:', 'taxocommerce-dependiente' ) . '</strong> ' . esc_html( $status_labels[ $state['status'] ] ?? $state['status'] ) . ' · ' . esc_html( (string) $state['created_at'] ) . '</p>';
        if ( ! empty( $state['progress']['error'] ) ) echo '<p><code>' . esc_html( $state['progress']['error'] ) . '</code></p>';
        $labels = array(
            'product_cat' => __( 'Product categories', 'taxocommerce-dependiente' ),
            'product' => __( 'Products', 'taxocommerce-dependiente' ),
            'page' => __( 'Pages', 'taxocommerce-dependiente' ),
            'post' => __( 'Posts', 'taxocommerce-dependiente' ),
            'faq' => 'FAQs', 'vocabulary' => 'Vocabulary', 'cross' => 'L7',
        );
        $summary = self::progress_summary( $state );
        echo '<div style="background:#f6f7f7;padding:12px;margin:12px 0">';
        echo '<h4 style="margin-top:0">' . esc_html__( 'Progress', 'taxocommerce-dependiente' ) . '</h4>';
        if ( $summary['scanning'] ) {
            echo '<p><strong>' . esc_html__( 'Source groups completed', 'taxocommerce-dependiente' ) . ':</strong> ' . esc_html( number_format_i18n( $summary['groups_done'] ) . ' / ' . number_format_i18n( $summary['groups_total'] ) ) . '</p>';
            echo '<progress aria-label="' . esc_attr__( 'Source groups completed', 'taxocommerce-dependiente' ) . '" style="width:100%;height:18px" max="' . esc_attr( (string) $summary['groups_total'] ) . '" value="' . esc_attr( (string) $summary['groups_done'] ) . '"></progress>';
            if ( $summary['kind'] ) {
                echo '<p><strong>' . esc_html__( 'Source', 'taxocommerce-dependiente' ) . ':</strong> ' . esc_html( $labels[ $summary['kind'] ] ?? $summary['kind'] ) . '</p>';
            }
        } else {
            echo '<p><strong>' . esc_html__( 'Progress', 'taxocommerce-dependiente' ) . ':</strong> ' . esc_html( number_format_i18n( $summary['resolved'] ) . ' / ' . number_format_i18n( $summary['detected'] ) . ' · ' . number_format_i18n( $summary['percent'], 1 ) . '%' ) . '</p>';
            echo '<progress aria-label="' . esc_attr__( 'Progress', 'taxocommerce-dependiente' ) . '" style="width:100%;height:18px" max="100" value="' . esc_attr( (string) $summary['percent'] ) . '"></progress>';
        }
        $totals = array(
            __( 'Scanned', 'taxocommerce-dependiente' ) => $summary['scanned'],
            __( 'Changes detected', 'taxocommerce-dependiente' ) => $summary['detected'],
            __( 'Processed', 'taxocommerce-dependiente' ) => $summary['processed'],
            __( 'Failed', 'taxocommerce-dependiente' ) => $summary['failed'],
            __( 'Deferred', 'taxocommerce-dependiente' ) => $summary['deferred'],
            __( 'Pending:', 'taxocommerce-dependiente' ) => $summary['pending'],
        );
        echo '<div style="display:flex;flex-wrap:wrap;gap:12px;margin:12px 0">';
        foreach ( $totals as $label => $value ) {
            echo '<span><strong>' . esc_html( $label ) . '</strong> ' . esc_html( number_format_i18n( $value ) ) . '</span>';
        }
        echo '</div><p><strong>' . esc_html__( 'Last saved progress', 'taxocommerce-dependiente' ) . ':</strong> ' . esc_html( $summary['last_progress_at'] ?: '—' ) . '</p>';
        if ( $summary['active'] ) {
            echo '<p class="description">' . esc_html__( 'While this panel is open, it requests the next eligible batch. Background execution uses WP-Cron.', 'taxocommerce-dependiente' ) . '</p>';
            $eligible = absint( $state['progress']['next_batch_at'] ?? 0 );
            echo '<p><strong>' . esc_html__( 'Next eligible batch', 'taxocommerce-dependiente' ) . ':</strong> ' . esc_html( $eligible ? wp_date( 'Y-m-d H:i:s', $eligible ) : '—' ) . '</p>';
            $next = wp_next_scheduled( self::HOOK );
            echo '<p><strong>' . esc_html__( 'Next scheduled execution', 'taxocommerce-dependiente' ) . ':</strong> ';
            if ( false === $next ) {
                echo esc_html__( 'No scheduled execution recorded', 'taxocommerce-dependiente' );
            } else {
                echo esc_html( wp_date( 'Y-m-d H:i:s', $next ) );
                if ( $next < time() - 120 ) echo ' · ' . esc_html__( 'Scheduled execution overdue', 'taxocommerce-dependiente' );
            }
            echo '</p>';
        }
        echo '</div>';

        $columns = array(
            'scanned' => __( 'Scanned', 'taxocommerce-dependiente' ),
            'new' => __( 'New', 'taxocommerce-dependiente' ),
            'modified' => __( 'Modified', 'taxocommerce-dependiente' ),
            'unchanged' => __( 'Unchanged', 'taxocommerce-dependiente' ),
            'retired' => __( 'Retired', 'taxocommerce-dependiente' ),
            'processed' => __( 'Processed', 'taxocommerce-dependiente' ),
            'failed' => __( 'Failed', 'taxocommerce-dependiente' ),
            'deferred' => __( 'Deferred', 'taxocommerce-dependiente' ),
        );
        echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'taxocommerce-dependiente' ) . '</th>';
        foreach ( $columns as $label ) echo '<th>' . esc_html( $label ) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ( $state['progress']['counts'] as $kind => $counts ) {
            echo '<tr><th scope="row">' . esc_html( $labels[ $kind ] ?? $kind ) . '</th>';
            foreach ( array_keys( $columns ) as $key ) echo '<td>' . esc_html( number_format_i18n( absint( $counts[ $key ] ?? 0 ) ) ) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Lesson', 'taxocommerce-dependiente' ) . '</th><th>Top 1</th><th>Top 3</th><th>Top 8</th><th>' . esc_html__( 'Evaluated', 'taxocommerce-dependiente' ) . '</th><th>' . esc_html__( 'Failed units', 'taxocommerce-dependiente' ) . '</th><th>' . esc_html__( 'Deferred', 'taxocommerce-dependiente' ) . '</th></tr></thead><tbody>';
        for ( $lesson = 1; $lesson <= 10; ++$lesson ) {
            $phase = $state['progress']['quality'][ $lesson ] ?? array();
            echo '<tr><th scope="row">L' . esc_html( (string) $lesson ) . '</th>';
            foreach ( array( 'top1', 'top3', 'top8', 'evaluated', 'failed_units', 'pending_cases' ) as $key ) echo '<td>' . esc_html( isset( $phase[ $key ] ) ? number_format_i18n( $phase[ $key ] ) : '—' ) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        $l9 = (array) ( $state['progress']['quality'][9] ?? array() );
        if ( ! empty( $l9['l9_revisions'] ) ) {
            echo '<p><strong>L9</strong> · <code>' . esc_html( wp_json_encode( $l9['l9_revisions'] ) ) . '</code></p>';
            if ( ! empty( $l9['l9_depth_counts'] ) ) echo '<p><code>' . esc_html( wp_json_encode( $l9['l9_depth_counts'] ) ) . '</code></p>';
            if ( isset( $l9['l9_precision_verified'], $l9['l9_candidate_coverage'] ) ) {
                echo '<p><code>precision_verified</code>: ' . esc_html( number_format_i18n( 100 * $l9['l9_precision_verified'], 1 ) ) . '% · <code>candidate_coverage</code>: ' . esc_html( number_format_i18n( 100 * $l9['l9_candidate_coverage'], 1 ) ) . '%</p>';
            }
        }
    }

    public static function download() {
        self::assert_admin();
        check_admin_referer( 'tcd_continuous_training_json' );
        global $wpdb;
        $state = self::state();
        if ( ! $state ) wp_die( esc_html__( 'No M12 training yet.', 'taxocommerce-dependiente' ) );
        unset( $state['syllabus_json'] );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="dependiente-m12-' . absint( $state['id'] ) . '.json"' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated JSON attachment, encoded with the WordPress JSON encoder.
        echo '{"schema":"tcd_m12_training_v1","snapshot":' . wp_json_encode( $state, JSON_INVALID_UTF8_SUBSTITUTE ) . ',"items":[';
        $cursor = 0;
        $first = true;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Stream the fixed run in bounded chunks.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE snapshot_id=%d AND id>%d ORDER BY id ASC LIMIT 100', TaxoCommerce_Dependiente_Academy::items_table(), $state['id'], $cursor ), ARRAY_A );
            if ( $wpdb->last_error || ! is_array( $rows ) ) {
                echo '],"complete":false}';
                exit;
            }
            foreach ( $rows as $row ) {
                $cursor = absint( $row['id'] );
                if ( ! $first ) echo ',';
                $first = false;
                $row['payload'] = json_decode( $row['payload_json'], true );
                unset( $row['payload_json'] );
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated JSON attachment, no HTML context.
                echo wp_json_encode( $row, JSON_INVALID_UTF8_SUBSTITUTE );
            }
        } while ( $rows );
        echo '],"complete":true}';
        exit;
    }
}
