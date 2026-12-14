<?php
/**
 * Bounded, explicitly authorised data reset. No reset on activation.
 *
 * @package TaxoCommerceReset
 */
defined( 'ABSPATH' ) || exit;

final class TCR_Job {
    const OPTION = 'taxocommerce_reset_job';
    const HOOK = 'taxocommerce_reset_tick';
    const GENERATION = 'taxocommerce_reset_generation';
    public static function boot() {
        add_action( self::HOOK, array( __CLASS__, 'recover' ) );
        add_action( 'wp_ajax_taxocommerce_reset_worker', array( __CLASS__, 'worker' ) );
        add_action( 'wp_ajax_nopriv_taxocommerce_reset_worker', array( __CLASS__, 'worker' ) );
        add_action( 'wp_ajax_taxocommerce_reset_status', array( __CLASS__, 'status' ) );
        add_action( 'admin_post_taxocommerce_reset_control', array( __CLASS__, 'control' ) );
    }

    public static function state() {
        wp_cache_delete( self::OPTION, 'options' );
        $job = get_option( self::OPTION, array() );
        if ( ! is_array( $job ) ) { return array(); }
        if ( 'running' === ( $job['status'] ?? '' ) && ( $job['generation'] ?? '' ) !== self::generation() ) {
            $job['status'] = 'paused';
        }
        return $job;
    }
    private static function save( $job ) {
        update_option( self::OPTION, $job, false );
    }

    private static function lock_name() {
        global $wpdb;
        return 'tcr_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
    }
    private static function lock( $wait = 0 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Connection-owned nonblocking mutex prevents two destructive workers; never cache lock state.
        return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', self::lock_name(), $wait ) );
    }
    private static function unlock() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release only this connection's mutex.
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
    }
    private static function signature( $job ) {
        return hash_hmac( 'sha256', 'tcr|' . $job['run'] . '|' . $job['next'], wp_salt( 'auth' ) );
    }
    private static function generation() {
        wp_cache_delete( self::GENERATION, 'options' );
        return (string) get_option( self::GENERATION, '' );
    }
    private static function valid( $job ) {
        $generation = self::generation();
        return '' !== $generation && hash_equals( $generation, (string) ( $job['generation'] ?? '' ) ) && TCR_Inventory::permitted() && 'running' === ( $job['status'] ?? '' )
            && ! empty( $job['run'] ) && ! empty( $job['actor'] )
            && user_can( (int) $job['actor'], 'manage_options' )
            && home_url() === ( $job['site'] ?? '' );
    }
    public static function limits( $priority ) {
        $priority = max( 1, min( 5, (int) $priority ) );
        return array( 'items' => array( 1 => 5, 2 => 10, 3 => 20, 4 => 35, 5 => 50 )[ $priority ],
            'rows' => array( 1 => 250, 2 => 500, 3 => 1000, 4 => 2500, 5 => 5000 )[ $priority ],
            'delay' => array( 1 => 15, 2 => 8, 3 => 4, 4 => 2, 5 => 1 )[ $priority ] );
    }
    private static function arm( $job ) {
        if ( ! self::valid( $job ) ) {
            return;
        }
        if ( ! wp_next_scheduled( self::HOOK ) ) {
            wp_schedule_single_event( max( time() + 1, (int) $job['next'] ), self::HOOK );
        }
        wp_remote_post( admin_url( 'admin-ajax.php' ), array(
            'timeout' => 1, 'blocking' => false, 'redirection' => 0,
            'body' => array( 'action' => 'taxocommerce_reset_worker', 'run' => $job['run'],
                'due' => $job['next'], 'signature' => self::signature( $job ) ),
        ) );
    }

    public static function can_resume( $status ) {
        return in_array( $status, array( 'running', 'paused', 'error' ), true );
    }

    public static function control() {
        if ( ! current_user_can( 'manage_options' ) || ! TCR_Inventory::permitted() ) {
            wp_die( esc_html__( 'Reset no autorizado en esta instalación.', 'taxocommerce-reset' ) );
        }
        check_admin_referer( 'taxocommerce_reset_control', 'tcr_nonce' );
        $op = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        if ( ! self::lock( 5 ) ) {
            wp_die( esc_html__( 'Hay un lote activo. Vuelve a intentarlo cuando termine.', 'taxocommerce-reset' ) );
        }
        $error = '';
        try {
            $job = self::state();
            if ( 'start' === $op && ! in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) ) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every string is unslashed, sanitized and matched against the server inventory; non-string values are discarded.
                $items = isset( $_POST['items'] ) && is_array( $_POST['items'] ) ? array_map( 'sanitize_text_field', array_filter( wp_unslash( $_POST['items'] ), 'is_string' ) ) : array();
                $selection = TCR_Inventory::selection( $items );
                $site = isset( $_POST['site'] ) && is_string( $_POST['site'] ) ? sanitize_text_field( wp_unslash( $_POST['site'] ) ) : '';
                $phrase = isset( $_POST['phrase'] ) && is_string( $_POST['phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) : '';
                if ( ! $selection || home_url() !== $site || 'RESET' !== $phrase || empty( $_POST['backup'] ) || empty( $_POST['quiescent'] ) ) {
                    throw new RuntimeException( esc_html__( 'Selecciona los datos, confirma la copia y la detención de otros procesos, escribe RESET y la URL exacta.', 'taxocommerce-reset' ) );
                }
                $priority = isset( $_POST['priority'] ) && is_scalar( $_POST['priority'] ) ? absint( $_POST['priority'] ) : 3;
                $job = array( 'run' => wp_generate_uuid4(), 'actor' => get_current_user_id(), 'site' => home_url(),
                    'status' => 'running', 'generation' => self::generation(), 'tasks' => $selection, 'initial' => $selection, 'results' => array(),
                    'fast' => ! empty( $_POST['fast'] ), 'truncate' => ! empty( $_POST['fast'] ) && ! empty( $_POST['truncate_aux'] ),
                    'priority' => max( 1, min( 5, $priority ) ), 'scale' => 1.0, 'next' => time(),
                    'started' => current_time( 'mysql' ), 'last' => 0, 'message' => '' );
                if ( $job['fast'] ) {
                    $job['tasks'] = TCR_Fast::ordered( $job['tasks'] );
                }
            } elseif ( in_array( $op, array( 'fast', 'native' ), true ) && in_array( $job['status'] ?? '', array( 'paused', 'error' ), true ) ) {
                if ( (int) $job['actor'] !== get_current_user_id() || home_url() !== $job['site'] ) {
                    throw new RuntimeException( esc_html__( 'Solo el administrador que autorizó el reset puede cambiar el modo.', 'taxocommerce-reset' ) );
                }
                $confirmation = isset( $_POST['phrase'] ) && is_string( $_POST['phrase'] ) ? sanitize_text_field( wp_unslash( $_POST['phrase'] ) ) : '';
                if ( 'RESET' !== $confirmation ) {
                    throw new RuntimeException( esc_html__( 'Escribe RESET para confirmar el cambio de modo.', 'taxocommerce-reset' ) );
                }
                $job['fast'] = 'fast' === $op;
                $job['truncate'] = $job['fast'] && ! empty( $_POST['truncate_aux'] );
                if ( $job['fast'] ) {
                    $job['tasks'] = TCR_Fast::ordered( $job['tasks'] );
                }
                $job['scale'] = 1.0;
                $job['status'] = 'paused';
                $job['message'] = '';
            } elseif ( 'pause' === $op && 'running' === ( $job['status'] ?? '' ) ) {
                $job['status'] = 'paused';
            } elseif ( 'resume' === $op && self::can_resume( $job['status'] ?? '' ) ) {
                // Resume never changes the approved data selection or the authorising identity.
                if ( (int) $job['actor'] !== get_current_user_id() || home_url() !== $job['site'] ) {
                    throw new RuntimeException( esc_html__( 'Solo el administrador que autorizó el reset puede reanudarlo.', 'taxocommerce-reset' ) );
                }
                if ( 'running' !== $job['status'] ) {
                    $job['status'] = 'running';
                    $job['generation'] = self::generation();
                    $job['next'] = time();
                    $job['message'] = '';
                }
                // Running is idempotent: keep due time and selection, then re-arm.
            } elseif ( 'stop' === $op && in_array( $job['status'] ?? '', array( 'paused', 'running', 'error' ), true ) ) {
                $job['status'] = 'stopped';
            } else {
                throw new RuntimeException( esc_html__( 'Operación no disponible.', 'taxocommerce-reset' ) );
            }
            self::save( $job );
        } catch ( Throwable $exception ) {
            $error = $exception->getMessage();
        } finally {
            self::unlock();
        }
        if ( '' !== $error ) {
            wp_die( esc_html( $error ) );
        }
        if ( 'running' === $job['status'] ) {
            if ( 'resume' === $op && (int) $job['next'] <= time() ) {
                self::tick( $job['run'], (int) $job['next'] );
            } else {
                self::arm( $job );
            }
        }
        wp_safe_redirect( admin_url( 'tools.php?page=taxocommerce-reset&tab=reset' ) );
        exit;
    }

    public static function worker() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Private server continuation uses a secret HMAC bound to the exact approved job and due time, checked again under the mutex.
        $run = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
        $due = isset( $_POST['due'] ) && is_scalar( $_POST['due'] ) ? absint( $_POST['due'] ) : 0;
        $signature = isset( $_POST['signature'] ) && is_string( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $job = self::state();
        if ( ! self::valid( $job ) || $run !== $job['run'] || $due !== (int) $job['next'] || ! hash_equals( self::signature( $job ), $signature ) ) {
            status_header( 403 );
            wp_die();
        }
        if ( $due > time() ) {
            sleep( min( 15, $due - time() ) );
        }
        self::tick( $run, $due );
        wp_die();
    }

    public static function recover() {
        $job = self::state();
        if ( self::valid( $job ) ) {
            if ( (int) $job['next'] <= time() ) {
                self::tick( $job['run'], (int) $job['next'] );
            } else {
                self::arm( $job );
            }
        }
    }

    public static function status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array(), 403 );
        }
        check_ajax_referer( 'taxocommerce_reset_status', 'nonce' );
        $job = self::state();
        if ( self::valid( $job ) && time() > (int) $job['next'] + 10 ) {
            self::tick( $job['run'], (int) $job['next'] );
        }
        $job = self::state();
        wp_send_json_success( self::summary( $job ) );
    }

    public static function summary( $job ) {
        return array( 'status' => $job['status'] ?? '', 'current' => $job['tasks'][0] ?? '',
            'results' => $job['results'] ?? array(), 'pending' => count( $job['tasks'] ?? array() ),
            'sample' => $job['sample'] ?? array(), 'bytes' => $job['bytes'] ?? 0,
            'mode' => empty( $job['fast'] ) ? 'native' : 'fast', 'protected' => $job['protected'] ?? array(),
            'total' => count( $job['initial'] ?? array() ), 'truncated' => $job['truncated'] ?? array(), 'truncate_fallback' => array_values( array_unique( $job['truncate_fallback'] ?? array() ) ),
            'last' => (int) ( $job['last'] ?? 0 ), 'next' => (int) ( $job['next'] ?? 0 ), 'message' => $job['message'] ?? '' );
    }

    public static function tick( $run, $due ) {
        if ( ! self::lock() ) {
            return;
        }
        $previous = get_current_user_id();
        $next_job = array();
        try {
            $job = self::state();
            if ( ! self::valid( $job ) || $run !== $job['run'] || $due !== (int) $job['next'] || $due > time() ) {
                return;
            }
            wp_set_current_user( (int) $job['actor'] );
            $task = $job['tasks'][0] ?? '';
            if ( '' === $task ) {
                $job['status'] = 'complete';
                self::save( $job );
                return;
            }
            $limits = self::limits( $job['priority'] );
            $scale = max( 0.1, min( 1.0, (float) $job['scale'] ) );
            $start = microtime( true );
            $cpu_start = self::cpu();
            $partial = 0;
            try {
                $items = max( 1, (int) ( $limits['items'] * $scale ) );
                $rows = max( 1, (int) ( $limits['rows'] * $scale ) );
                if ( ! empty( $job['fast'] ) ) {
                    $fast = TCR_Fast::limits( $job['priority'] );
                    $rows = max( 1, (int) ( $fast['aux'] * $scale ) );
                    if ( 'uploads' === $task ) {
                        $items = max( 1, (int) ( $fast['files'] * $scale ) );
                    }
                }
                if ( ! empty( $job['fast'] ) && TCR_Fast::eligible( $task, $job['initial'] )
                    && ( 'post:attachment' !== $task || ! in_array( 'uploads', $job['tasks'], true ) )
                    && ( 0 !== strpos( $task, 'post:' ) || TCR_Fast::can_delete_type( substr( $task, 5 ) ) ) ) {
                    $sql_limit = max( 1, (int) ( $fast['sql'] * $scale ) );
                    if ( 'comments' === $task ) {
                        $result = TCR_Fast::comment_batch( $sql_limit, $partial );
                    } elseif ( 0 === strpos( $task, 'tax:' ) ) {
                        $result = TCR_Fast::taxonomy_batch( substr( $task, 4 ), $sql_limit, $partial );
                    } else {
                        $result = TCR_Fast::post_batch( substr( $task, 5 ), $sql_limit, $partial, $job['initial'] );
                    }
                } else {
                    $result = self::batch( $task, $items, $rows, $job, $partial );
                }
                $job['results'][ $task ] = (int) ( $job['results'][ $task ] ?? 0 ) + $result['count'];
                if ( $result['done'] ) {
                    array_shift( $job['tasks'] );
                }
                if ( ! $job['tasks'] ) {
                    $job['status'] = 'complete';
                }
            } catch ( Throwable $exception ) {
                $job['results'][ $task ] = (int) ( $job['results'][ $task ] ?? 0 ) + $partial;
                $job['status'] = 'error';
                $job['message'] = sanitize_text_field( $exception->getMessage() );
            }
            $elapsed = max( 0.001, microtime( true ) - $start );
            $cpu_end = self::cpu();
            $cpu = null === $cpu_start || null === $cpu_end ? null : min( 100, max( 0, 100 * ( $cpu_end - $cpu_start ) / $elapsed ) );
            $memory = memory_get_peak_usage( true );
            $target = array( 1 => 20, 2 => 35, 3 => 50, 4 => 70, 5 => 90 )[ max( 1, min( 5, (int) $job['priority'] ) ) ];
            $job['scale'] = $elapsed > 5 || ( null !== $cpu && $cpu > $target + 10 ) || $memory > 128 * 1024 * 1024
                ? max( 0.1, $scale * 0.5 ) : min( 1.0, $scale * 1.25 );
            $period = ! empty( $job['last'] ) ? max( $elapsed, microtime( true ) - (int) $job['last'] ) : $elapsed + $limits['delay'];
            $job['sample'] = array( 'seconds' => round( $elapsed, 3 ), 'cpu' => null === $cpu ? null : round( $cpu, 1 ), 'memory' => $memory, 'scale' => $job['scale'],
                'batch' => $partial, 'per_minute' => (int) round( 60 * $partial / max( 0.001, $period ) ) );
            $job['last'] = time();
            $job['next'] = max( $due + 1, time() + $limits['delay'] );
            self::save( $job );
            $next_job = $job;
        } finally {
            wp_set_current_user( $previous );
            self::unlock();
        }
        if ( self::valid( $next_job ) ) {
            self::arm( $next_job );
        }
    }

    private static function cpu() {
        if ( ! function_exists( 'getrusage' ) ) {
            return null;
        }
        $r = getrusage();
        return (float) ( $r['ru_utime.tv_sec'] ?? 0 ) + (float) ( $r['ru_stime.tv_sec'] ?? 0 )
            + ( (float) ( $r['ru_utime.tv_usec'] ?? 0 ) + (float) ( $r['ru_stime.tv_usec'] ?? 0 ) ) / 1000000;
    }

    private static function batch( $task, $limit, $rows, &$job, &$count ) {
        global $wpdb;
        $count = 0;
        if ( 0 === strpos( $task, 'table:' ) ) {
            $table = substr( $task, 6 );
            $inventory = TCR_Inventory::tables();
            if ( isset( $inventory[ $table ] ) && ! $inventory[ $table ]['allowed'] ) {
                $job['protected'][] = $table;
                return array( 'count' => 0, 'done' => true );
            }
            if ( ! isset( $inventory[ $table ] ) ) {
                throw new RuntimeException( esc_html__( 'Tabla protegida, ausente o no autorizada.', 'taxocommerce-reset' ) );
            }
            if ( ! empty( $job['fast'] ) && ! empty( $job['truncate'] ) && ! in_array( $table, $job['truncate_fallback'] ?? array(), true ) ) {
                $truncated = TCR_Fast::truncate_aux( $table );
                if ( null !== $truncated ) {
                    $count = $truncated;
                    $job['truncated'][] = $table;
                    return array( 'count' => $count, 'done' => true );
                }
                if ( ! in_array( $table, $job['truncate_fallback'] ?? array(), true ) ) {
                    $job['truncate_fallback'][] = $table;
                }
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicitly approved auxiliary table from live inventory; prepared identifier and bounded delete; no DROP or foreign-key bypass.
            $count = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i LIMIT %d', $table, $rows ) );
            if ( false === $count ) {
                $count = 0;
                throw new RuntimeException( esc_html__( 'La tabla no se pudo vaciar. Comprueba sus restricciones.', 'taxocommerce-reset' ) );
            }
            return array( 'count' => (int) $count, 'done' => $count < $rows );
        }
        if ( 0 === strpos( $task, 'post:' ) ) {
            $type = substr( $task, 5 );
            if ( ! in_array( $type, TCR_Inventory::post_types(), true ) || ( 'attachment' === $type && ! TCR_Inventory::upload_root() ) ) {
                throw new RuntimeException( esc_html__( 'Tipo de contenido no autorizado.', 'taxocommerce-reset' ) );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native APIs delete these IDs; bounded live selection includes trash, revisions and every post status.
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ID FROM %i WHERE post_type = %s ORDER BY ID LIMIT %d', $wpdb->posts, $type, $limit ) );
            if ( $wpdb->last_error ) {
                throw new RuntimeException( esc_html__( 'No se pudo leer el siguiente lote.', 'taxocommerce-reset' ) );
            }
            foreach ( (array) $ids as $id ) {
                $id = absint( $id );
                if ( ! get_post( $id ) ) {
                    continue;
                }
                if ( ! current_user_can( 'delete_post', $id ) ) {
                    throw new RuntimeException( esc_html__( 'Sin permiso para borrar un contenido seleccionado.', 'taxocommerce-reset' ) );
                }
                if ( 'attachment' === $type ) {
                    $ok = wp_delete_attachment( $id, true );
                } elseif ( in_array( $type, array( 'product', 'product_variation' ), true ) && function_exists( 'wc_get_product' ) && ( $product = wc_get_product( $id ) ) ) {
                    $product->delete( true );
                    $ok = ! get_post( $id );
                } else {
                    $ok = wp_delete_post( $id, true );
                }
                if ( ! $ok ) {
                    throw new RuntimeException( esc_html__( 'No se pudo borrar un contenido seleccionado.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => count( (array) $ids ) < $limit );
        }
        if ( 'orders' === $task ) {
            if ( ! function_exists( 'wc_get_orders' ) ) {
                throw new RuntimeException( esc_html__( 'WooCommerce no está activo.', 'taxocommerce-reset' ) );
            }
            $orders = wc_get_orders( array( 'limit' => $limit, 'orderby' => 'ID', 'order' => 'ASC',
                'type' => array( 'shop_order', 'shop_order_refund' ), 'status' => array_merge( array_keys( wc_get_order_statuses() ), array( 'trash', 'auto-draft', 'wc-checkout-draft' ) ) ) );
            foreach ( $orders as $order ) {
                $id = $order->get_id();
                $order->delete( true );
                if ( wc_get_order( $id ) ) {
                    throw new RuntimeException( esc_html__( 'No se pudo borrar un pedido.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => count( $orders ) < $limit );
        }
        if ( 'comments' === $task ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live bounded IDs including spam/trash; native comment deletion handles metadata.
            $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT comment_ID FROM %i ORDER BY comment_ID LIMIT %d', $wpdb->comments, $limit ) );
            if ( $wpdb->last_error ) {
                throw new RuntimeException( esc_html__( 'No se pudo leer el siguiente lote.', 'taxocommerce-reset' ) );
            }
            foreach ( (array) $ids as $id ) {
                if ( ! wp_delete_comment( (int) $id, true ) ) {
                    throw new RuntimeException( esc_html__( 'No se pudo borrar un comentario.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => count( (array) $ids ) < $limit );
        }
        if ( 0 === strpos( $task, 'tax:' ) ) {
            $taxonomy = substr( $task, 4 );
            if ( ! in_array( $taxonomy, TCR_Inventory::taxonomies(), true ) ) {
                throw new RuntimeException( esc_html__( 'Taxonomía protegida o ausente.', 'taxocommerce-reset' ) );
            }
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Exactly one protected default term, never an expanding exclusion list.
            $ids = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'fields' => 'ids', 'number' => $limit, 'exclude' => array( TCR_Inventory::default_term( $taxonomy ) ) ) );
            if ( is_wp_error( $ids ) ) {
                throw new RuntimeException( esc_html( $ids->get_error_message() ) );
            }
            foreach ( $ids as $id ) {
                $result = wp_delete_term( (int) $id, $taxonomy );
                if ( ! $result || is_wp_error( $result ) ) {
                    throw new RuntimeException( esc_html__( 'No se pudo borrar un término; los términos por defecto se conservan.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => count( $ids ) < $limit );
        }
        if ( 'customers' === $task ) {
            require_once ABSPATH . 'wp-admin/includes/user.php';
            $roles = array_diff( array_keys( wp_roles()->get_names() ), array( 'customer' ) );
            $users = get_users( array( 'role' => 'customer', 'role__not_in' => array_values( $roles ), 'exclude' => array( (int) $job['actor'] ), 'number' => $limit ) );
            foreach ( $users as $user ) {
                if ( array( 'customer' ) !== array_values( $user->roles ) || user_can( $user, 'manage_options' ) || ! wp_delete_user( $user->ID, (int) $job['actor'] ) ) {
                    throw new RuntimeException( esc_html__( 'Usuario protegido o no eliminable.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => count( $users ) < $limit );
        }
        if ( 'uploads' === $task ) {
            $root = TCR_Inventory::upload_root();
            if ( '' === $root ) {
                throw new RuntimeException( esc_html__( 'Directorio de subidas no autorizado.', 'taxocommerce-reset' ) );
            }
            if ( ! isset( $job['dirs'] ) ) {
                $job['dirs'] = TCR_Inventory::directories();
            }
            while ( $job['dirs'] && $count < $limit ) {
                $relative = $job['dirs'][0];
                if ( '' !== $relative && ! preg_match( '/\A[0-9]{4}(?:\/(?:0[1-9]|1[0-2]))?\z/', $relative ) ) {
                    throw new RuntimeException( esc_html__( 'Ruta no autorizada.', 'taxocommerce-reset' ) );
                }
                $dir = $root . ( '' === $relative ? '' : '/' . $relative );
                if ( realpath( $dir ) !== $dir || is_link( $dir ) ) {
                    throw new RuntimeException( esc_html__( 'Ruta de subidas modificada o enlazada.', 'taxocommerce-reset' ) );
                }
                foreach ( new DirectoryIterator( $dir ) as $entry ) {
                    if ( $entry->isDot() || $entry->isLink() || ! $entry->isFile() || ! TCR_Inventory::media_name( $entry->getFilename() ) ) {
                        continue;
                    }
                    $path = $entry->getPathname();
                    $size = $entry->getSize();
                    wp_delete_file( $path );
                    clearstatcache( true, $path );
                    if ( file_exists( $path ) ) {
                        throw new RuntimeException( esc_html__( 'No se pudo eliminar un archivo de subidas.', 'taxocommerce-reset' ) );
                    }
                    $job['bytes'] = (int) ( $job['bytes'] ?? 0 ) + $size;
                    ++$count;
                    if ( $count >= $limit ) {
                        break 2;
                    }
                }
                array_shift( $job['dirs'] );
            }
            return array( 'count' => $count, 'done' => ! $job['dirs'] );
        }
        throw new RuntimeException( esc_html__( 'Tarea desconocida.', 'taxocommerce-reset' ) );
    }

    public static function activate() {
        // A previous interrupted or deactivated job cannot automatically resume.
        update_option( self::GENERATION, wp_generate_uuid4(), false );
        wp_clear_scheduled_hook( self::HOOK );
        self::pause_previous_job();
    }
    public static function deactivate() {
        update_option( self::GENERATION, '', false );
        wp_clear_scheduled_hook( self::HOOK );
        self::pause_previous_job();
    }
    private static function pause_previous_job() {
        if ( self::lock() ) {
            try {
                $job = self::state();
                if ( 'running' === ( $job['status'] ?? '' ) ) {
                    $job['status'] = 'paused';
                    self::save( $job );
                }
            } finally {
                self::unlock();
            }
        }
    }
}
