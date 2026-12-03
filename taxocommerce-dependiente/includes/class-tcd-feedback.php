<?php
defined( 'ABSPATH' ) || exit;

/**
 * Anonymous customer-feedback loop for Dependiente.
 *
 * Two evidence channels:
 * - implicit: a customer clicks a recommended product;
 * - explicit: a customer resolves an ambiguity through a closed clarification.
 *
 * No IP address or personal identifier is stored. The browser sends a random
 * session id and only its SHA-256 hash is persisted.
 */
final class TaxoCommerce_Dependiente_Feedback {
    const DB_VERSION = '1.0.0';
    const DB_OPTION = 'tcd_feedback_db_version';
    const RETENTION_DAYS = 180;
    const MAX_EVENTS_PER_SESSION_HOUR = 120;

    public static function events_table() {
        global $wpdb;
        return $wpdb->prefix . 'tcd_feedback_events';
    }

    public static function learning_table() {
        global $wpdb;
        return $wpdb->prefix . 'tcd_feedback_learning';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $events = self::events_table();
        $learning = self::learning_table();

        dbDelta(
            "CREATE TABLE {$events} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                event_hash char(64) NOT NULL,
                session_hash char(64) NOT NULL,
                query_hash char(64) NOT NULL,
                query_text varchar(255) NOT NULL,
                event_type varchar(32) NOT NULL,
                product_id bigint(20) unsigned NULL,
                semantic_group varchar(50) NULL,
                semantic_slug varchar(190) NULL,
                semantic_label varchar(255) NULL,
                depth tinyint(3) unsigned NOT NULL DEFAULT 0,
                confidence decimal(6,2) NOT NULL DEFAULT 0,
                context_json longtext NULL,
                created_at datetime NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY event_hash (event_hash),
                KEY query_event (query_hash,event_type),
                KEY product_id (product_id),
                KEY semantic_target (semantic_group,semantic_slug),
                KEY session_hash (session_hash),
                KEY created_at (created_at)
            ) {$charset};"
        );

        dbDelta(
            "CREATE TABLE {$learning} (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                query_hash char(64) NOT NULL,
                normalized_query varchar(255) NOT NULL,
                target_type varchar(20) NOT NULL,
                target_key char(64) NOT NULL,
                product_id bigint(20) unsigned NULL,
                semantic_group varchar(50) NULL,
                semantic_slug varchar(190) NULL,
                semantic_label varchar(255) NULL,
                click_sessions int unsigned NOT NULL DEFAULT 0,
                clarification_sessions int unsigned NOT NULL DEFAULT 0,
                weighted_score int unsigned NOT NULL DEFAULT 0,
                evidence_share decimal(7,4) NOT NULL DEFAULT 0,
                confidence decimal(7,4) NOT NULL DEFAULT 0,
                status varchar(20) NOT NULL DEFAULT 'staged',
                first_seen datetime NOT NULL,
                last_seen datetime NOT NULL,
                promoted_at datetime NULL,
                PRIMARY KEY (id),
                UNIQUE KEY query_target (query_hash,target_key),
                KEY query_status (query_hash,status),
                KEY status_last (status,last_seen),
                KEY product_id (product_id),
                KEY semantic_target (semantic_group,semantic_slug)
            ) {$charset};"
        );

        update_option( self::DB_OPTION, self::DB_VERSION, false );
    }

    public static function boot() {
        if ( self::DB_VERSION !== (string) get_option( self::DB_OPTION, '' ) ) {
            self::install();
        }
    }

    public static function normalize_query( $query ) {
        $query = trim( sanitize_text_field( (string) $query ) );
        $normalized = class_exists( 'TaxoCommerce_Dependiente_Intelligence', false )
            ? TaxoCommerce_Dependiente_Intelligence::normalize( $query )
            : sanitize_title( $query );
        return substr( trim( (string) $normalized ), 0, 255 );
    }

    public static function query_hash( $query ) {
        return hash( 'sha256', self::normalize_query( $query ) );
    }

    public static function session_hash( $session_id ) {
        $session_id = preg_replace( '/[^a-zA-Z0-9._:-]/', '', (string) $session_id );
        if ( strlen( $session_id ) < 8 || strlen( $session_id ) > 96 ) {
            return '';
        }
        return hash( 'sha256', 'tcd-feedback|' . $session_id );
    }

    public static function record_search( $query, $session_id, $depth, $decision, $ranked, $clarification = array() ) {
        self::remember_search_context( $query, $session_id, $depth, $decision, $ranked, $clarification );
        $context = array(
            'decision'=>(array) $decision,
            'ranked_ids'=>array_values( array_filter( array_map( static function ( $row ) {
                return absint( is_array( $row ) ? ( $row['id'] ?? 0 ) : 0 );
            }, array_slice( (array) $ranked, 0, 12 ) ) ) ),
            'clarification'=>is_array( $clarification ) ? $clarification : array(),
        );

        return self::record_event( array(
            'query'=>$query,
            'session_id'=>$session_id,
            'event_type'=>'search',
            'depth'=>$depth,
            'confidence'=>(float) ( $decision['confidence'] ?? 0 ),
            'context'=>$context,
        ) );
    }

    public static function record_click( $query, $session_id, $product_id, $depth = 0, $confidence = 0 ) {
        $product_id = absint( $product_id );
        if ( ! $product_id || 'publish' !== get_post_status( $product_id ) || 'product' !== get_post_type( $product_id ) ) {
            return new WP_Error( 'tcd_feedback_product', 'El producto indicado no es válido.' );
        }
        if ( ! self::was_product_shown( $query, $session_id, $depth, $product_id ) ) {
            return new WP_Error( 'tcd_feedback_product_context', 'El producto no pertenece a los resultados mostrados en esta sesión.' );
        }

        return self::record_event( array(
            'query'=>$query,
            'session_id'=>$session_id,
            'event_type'=>'click',
            'product_id'=>$product_id,
            'depth'=>$depth,
            'confidence'=>$confidence,
        ) );
    }

    /**
     * Record an explicit answer rating for a recently shown response.
     * Ratings are evidence for editorial review, not automatic learning.
     *
     * @param string $query User's query.
     * @param string $session_id Anonymous browser session.
     * @param string $rating Either yes or no.
     * @param int    $depth Clarification depth.
     * @param float  $confidence Response confidence.
     * @return array|WP_Error
     */
    public static function record_rating( $query, $session_id, $rating, $depth = 0, $confidence = 0 ) {
        $rating = sanitize_key( (string) $rating );
        if ( ! in_array( $rating, array( 'yes', 'no' ), true ) ) {
            return new WP_Error( 'tcd_rating_invalid', 'La valoración no es válida.', array( 'status' => 400 ) );
        }
        // Only accept ratings for a response issued in this session in the last 30 minutes.
        $context = self::search_context( $query, $session_id, min( 2, absint( $depth ) ) );
        if ( empty( $context['created_at'] ) ) {
            return new WP_Error( 'tcd_rating_context', 'No se encontró la respuesta de esta sesión.', array( 'status' => 400 ) );
        }

        return self::record_event( array(
            'query'      => $query,
            'session_id' => $session_id,
            'event_type' => 'rating_' . $rating,
            'depth'      => $depth,
            'confidence' => $confidence,
            'context'    => array( 'helpful' => 'yes' === $rating ),
        ) );
    }

    public static function record_clarification( $query, $session_id, $option, $depth = 1, $confidence = 0 ) {
        $option = is_array( $option ) ? $option : array();
        $group = sanitize_key( (string) ( $option['group'] ?? '' ) );
        $slug = sanitize_title( (string) ( $option['slug'] ?? '' ) );
        $label = trim( sanitize_text_field( (string) ( $option['label'] ?? '' ) ) );

        if ( ! $group || ! $slug || ! $label ) {
            return new WP_Error( 'tcd_feedback_clarification', 'La opción de aclaración no es válida.' );
        }
        if ( ! self::was_clarification_offered( $query, $session_id, max( 0, absint( $depth ) - 1 ), $group, $slug ) ) {
            return new WP_Error( 'tcd_feedback_clarification_context', 'La aclaración no pertenece a las opciones ofrecidas en esta sesión.' );
        }

        return self::record_event( array(
            'query'=>$query,
            'session_id'=>$session_id,
            'event_type'=>'clarification',
            'semantic_group'=>$group,
            'semantic_slug'=>$slug,
            'semantic_label'=>$label,
            'depth'=>$depth,
            'confidence'=>$confidence,
        ) );
    }

    public static function record_other( $query, $session_id, $text, $depth = 1 ) {
        $text = trim( sanitize_text_field( (string) $text ) );
        if ( strlen( $text ) < 2 ) {
            return new WP_Error( 'tcd_feedback_other', 'La aclaración está vacía.' );
        }
        if ( ! self::had_clarification_step( $query, $session_id, max( 0, absint( $depth ) - 1 ) ) ) {
            return new WP_Error( 'tcd_feedback_other_context', 'No hay una aclaración abierta para esta sesión.' );
        }

        return self::record_event( array(
            'query'=>$query,
            'session_id'=>$session_id,
            'event_type'=>'clarification_other',
            'semantic_label'=>substr( $text, 0, 255 ),
            'depth'=>$depth,
            'context'=>array( 'free_text'=>$text ),
        ) );
    }

    private static function remember_search_context( $query, $session_id, $depth, $decision, $ranked, $clarification ) {
        $session_hash = self::session_hash( $session_id );
        if ( ! $session_hash ) return;

        $products = array_values( array_filter( array_map( static function ( $row ) {
            return absint( is_array( $row ) ? ( $row['id'] ?? 0 ) : 0 );
        }, array_slice( (array) $ranked, 0, 24 ) ) ) );

        $options = array();
        foreach ( (array) ( $clarification['options'] ?? array() ) as $option ) {
            if ( ! is_array( $option ) ) continue;
            $group = sanitize_key( (string) ( $option['group'] ?? $clarification['group'] ?? '' ) );
            $slug = sanitize_title( (string) ( $option['slug'] ?? '' ) );
            if ( $group && $slug ) $options[] = $group . ':' . $slug;
        }

        set_transient(
            self::context_key( $query, $session_hash, $depth ),
            array(
                'products'=>$products,
                'options'=>array_values( array_unique( $options ) ),
                'allow_other'=>! empty( $clarification['allow_other'] ),
                'confidence'=>(float) ( $decision['confidence'] ?? 0 ),
                'created_at'=>time(),
            ),
            30 * MINUTE_IN_SECONDS
        );
    }

    private static function was_product_shown( $query, $session_id, $depth, $product_id ) {
        $context = self::search_context( $query, $session_id, $depth );
        return in_array( absint( $product_id ), array_map( 'absint', (array) ( $context['products'] ?? array() ) ), true );
    }

    private static function was_clarification_offered( $query, $session_id, $depth, $group, $slug ) {
        $context = self::search_context( $query, $session_id, $depth );
        $needle = sanitize_key( $group ) . ':' . sanitize_title( $slug );
        return in_array( $needle, (array) ( $context['options'] ?? array() ), true );
    }

    private static function had_clarification_step( $query, $session_id, $depth ) {
        $context = self::search_context( $query, $session_id, $depth );
        return ! empty( $context['allow_other'] );
    }

    private static function search_context( $query, $session_id, $depth ) {
        $session_hash = self::session_hash( $session_id );
        if ( ! $session_hash ) return array();
        $context = get_transient( self::context_key( $query, $session_hash, $depth ) );
        return is_array( $context ) ? $context : array();
    }

    private static function context_key( $query, $session_hash, $depth ) {
        return 'tcd_fb_ctx_' . substr( $session_hash, 0, 16 ) . '_' . substr( self::query_hash( $query ), 0, 16 ) . '_' . min( 2, absint( $depth ) );
    }

    private static function record_event( $args ) {
        global $wpdb;

        $args = wp_parse_args( (array) $args, array(
            'query'=>'',
            'session_id'=>'',
            'event_type'=>'',
            'product_id'=>0,
            'semantic_group'=>'',
            'semantic_slug'=>'',
            'semantic_label'=>'',
            'depth'=>0,
            'confidence'=>0,
            'context'=>array(),
        ) );

        $query = trim( sanitize_text_field( (string) $args['query'] ) );
        if ( ! $query || mb_strlen( $query ) > 180 ) {
            return new WP_Error( 'tcd_feedback_query', 'La consulta no es válida.' );
        }

        $session_hash = self::session_hash( $args['session_id'] );
        if ( ! $session_hash ) {
            return new WP_Error( 'tcd_feedback_session', 'La sesión de feedback no es válida.' );
        }

        $event_type = sanitize_key( (string) $args['event_type'] );
        if ( ! in_array( $event_type, array( 'search','click','clarification','clarification_other','rating_yes','rating_no' ), true ) ) {
            return new WP_Error( 'tcd_feedback_event', 'El tipo de feedback no es válido.' );
        }

        if ( ! self::allow_event( $session_hash ) ) {
            return new WP_Error( 'tcd_feedback_rate', 'Demasiados eventos de feedback en esta sesión.', array( 'status'=>429 ) );
        }

        $normalized = self::normalize_query( $query );
        $query_hash = hash( 'sha256', $normalized );
        $product_id = absint( $args['product_id'] );
        $semantic_group = sanitize_key( (string) $args['semantic_group'] );
        $semantic_slug = sanitize_title( (string) $args['semantic_slug'] );
        $semantic_label = substr( trim( sanitize_text_field( (string) $args['semantic_label'] ) ), 0, 255 );
        $depth = min( 2, absint( $args['depth'] ) );
        $confidence = max( 0, min( 100, (float) $args['confidence'] ) );

        $target_raw = 'none';
        if ( $product_id ) {
            $target_raw = 'product:' . $product_id;
        } elseif ( $semantic_group && $semantic_slug ) {
            $target_raw = 'semantic:' . $semantic_group . ':' . $semantic_slug;
        } elseif ( $semantic_label ) {
            $target_raw = 'text:' . self::normalize_query( $semantic_label );
        }
        $target_key = hash( 'sha256', $target_raw );

        // Same session + same query + same target + same event/depth counts once.
        $event_hash = hash( 'sha256', implode( '|', array(
            $session_hash, $query_hash, $event_type, $target_key, $depth,
        ) ) );

        $table = self::events_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $inserted = $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO %i
            (event_hash,session_hash,query_hash,query_text,event_type,product_id,semantic_group,semantic_slug,semantic_label,depth,confidence,context_json,created_at)
            VALUES (%s,%s,%s,%s,%s,%d,%s,%s,%s,%d,%f,%s,%s)",
            $table,
            $event_hash,
            $session_hash,
            $query_hash,
            substr( $query, 0, 255 ),
            $event_type,
            $product_id,
            $semantic_group,
            $semantic_slug,
            $semantic_label,
            $depth,
            $confidence,
            wp_json_encode( (array) $args['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            current_time( 'mysql' )
        ) );
        if ( false === $inserted ) {
            self::trace( 'ERROR', 'feedback_db_error', array(
                'event_type'=>$event_type,
                'error'=>substr( (string) $wpdb->last_error, 0, 1000 ),
            ) );
            return new WP_Error( 'tcd_feedback_db', 'No se pudo guardar el feedback.' );
        }

        if ( 0 === $inserted ) {
            return array( 'stored'=>false, 'duplicate'=>true );
        }

        self::trace( 'INFO', 'feedback_event', array(
            'event_type'=>$event_type,
            'query'=>$normalized,
            'product_id'=>$product_id,
            'semantic_group'=>$semantic_group,
            'semantic_slug'=>$semantic_slug,
            'depth'=>$depth,
        ) );

        $aggregate = array();
        if ( in_array( $event_type, array( 'click','clarification' ), true ) ) {
            $aggregate = self::recalculate_target( array(
                'query_hash'=>$query_hash,
                'normalized_query'=>$normalized,
                'target_type'=>$product_id ? 'product' : 'semantic',
                'target_key'=>$target_key,
                'product_id'=>$product_id,
                'semantic_group'=>$semantic_group,
                'semantic_slug'=>$semantic_slug,
                'semantic_label'=>$semantic_label,
            ) );
            self::recalculate_competitors( $query_hash, $target_key );
        }

        return array(
            'stored'=>true,
            'duplicate'=>false,
            'aggregate'=>$aggregate,
        );
    }

    private static function recalculate_target( $target ) {
        global $wpdb;

        $events = self::events_table();
        $learning = self::learning_table();
        $query_hash = (string) ( $target['query_hash'] ?? '' );
        $target_type = sanitize_key( (string) ( $target['target_type'] ?? '' ) );
        $product_id = absint( $target['product_id'] ?? 0 );
        $group = sanitize_key( (string) ( $target['semantic_group'] ?? '' ) );
        $slug = sanitize_title( (string) ( $target['semantic_slug'] ?? '' ) );
        $target_key = substr( (string) ( $target['target_key'] ?? '' ), 0, 64 );

        if ( 'product' === $target_type ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $click_sessions = absint( $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT session_hash) FROM %i
                 WHERE query_hash=%s AND event_type='click' AND product_id=%d",
                $events, $query_hash, $product_id
            ) ) );
            $clarification_sessions = 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $total_sessions = absint( $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE query_hash=%s AND event_type='click'",
                $events, $query_hash
            ) ) );
        } else {
            $click_sessions = 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $clarification_sessions = absint( $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(DISTINCT session_hash) FROM %i
                 WHERE query_hash=%s AND event_type='clarification'
                   AND semantic_group=%s AND semantic_slug=%s",
                $events, $query_hash, $group, $slug
            ) ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $total_sessions = absint( $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i
                 WHERE query_hash=%s AND event_type='clarification'",
                $events, $query_hash
            ) ) );
        }

        $share = $total_sessions ? ( $click_sessions + $clarification_sessions ) / $total_sessions : 0;
        $weighted = $click_sessions + ( 3 * $clarification_sessions );

        $status = 'staged';
        $interpreter = class_exists( 'TaxoCommerce_Dependiente_Intelligence', false ) ? TaxoCommerce_Dependiente_Intelligence::interpreter_state() : array();
        $can_promote = in_array( (string) ( $interpreter['status'] ?? '' ), array( 'ready', 'degraded' ), true )
            || ( class_exists('TaxoCommerce_Dependiente_Original_Linguista', false)
                && 'completed' === (string) ( TaxoCommerce_Dependiente_Original_Linguista::state()['status'] ?? '' ) );

        if ( $can_promote && $clarification_sessions >= 2 && $share >= 0.60 ) {
            $status = 'active';
        } elseif ( $can_promote && $click_sessions >= 4 && $share >= 0.65 ) {
            $status = 'active';
        } elseif ( $can_promote && $weighted >= 6 && ( $click_sessions + $clarification_sessions ) >= 3 && $share >= 0.60 ) {
            $status = 'active';
        } elseif ( $clarification_sessions >= 1 || $click_sessions >= 2 ) {
            $status = 'validated';
        }

        $confidence = min(
            0.98,
            max(
                0.10,
                0.30 + ( 0.06 * $click_sessions ) + ( 0.14 * $clarification_sessions ) + ( 0.30 * min( 1, $share ) )
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $existing = $wpdb->get_row( $wpdb->prepare(
            "SELECT id,status,promoted_at,first_seen FROM %i WHERE query_hash=%s AND target_key=%s LIMIT 1",
            $learning, $query_hash, $target_key
        ), ARRAY_A );

        $now = current_time( 'mysql' );
        $previous_status = (string) ( $existing['status'] ?? '' );
        $newly_promoted = 'active' === $status && 'active' !== $previous_status;
        $promoted_at = (string) ( $existing['promoted_at'] ?? '' );
        if ( $newly_promoted ) {
            if ( ! $promoted_at ) $promoted_at = $now;
            update_option( 'tcd_feedback_dirty', time(), false );
            self::trace( 'INFO', 'feedback_promoted', array(
                'query'=>(string) ( $target['normalized_query'] ?? '' ),
                'target_type'=>$target_type,
                'target_key'=>$target_key,
                'click_sessions'=>$click_sessions,
                'clarification_sessions'=>$clarification_sessions,
                'share'=>round( $share, 4 ),
                'confidence'=>round( $confidence, 4 ),
            ) );
        } elseif ( 'active' === $previous_status && 'active' !== $status ) {
            update_option( 'tcd_feedback_dirty', time(), false );
            self::trace( 'WARN', 'feedback_demoted', array(
                'query'=>(string) ( $target['normalized_query'] ?? '' ),
                'target_type'=>$target_type,
                'target_key'=>$target_key,
                'new_status'=>$status,
                'share'=>round( $share, 4 ),
                'confidence'=>round( $confidence, 4 ),
            ) );
        }

        $row = array(
            'query_hash'=>$query_hash,
            'normalized_query'=>substr( (string) ( $target['normalized_query'] ?? '' ), 0, 255 ),
            'target_type'=>$target_type,
            'target_key'=>$target_key,
            'product_id'=>$product_id ?: null,
            'semantic_group'=>$group ?: null,
            'semantic_slug'=>$slug ?: null,
            'semantic_label'=>substr( (string) ( $target['semantic_label'] ?? '' ), 0, 255 ) ?: null,
            'click_sessions'=>$click_sessions,
            'clarification_sessions'=>$clarification_sessions,
            'weighted_score'=>$weighted,
            'evidence_share'=>$share,
            'confidence'=>$confidence,
            'status'=>$status,
            'first_seen'=>(string) ( $existing['first_seen'] ?? $now ),
            'last_seen'=>$now,
            'promoted_at'=>$promoted_at ?: null,
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $wpdb->replace( $learning, $row );
        self::sync_portable_knowledge( $row );

        return array(
            'status'=>$status,
            'click_sessions'=>$click_sessions,
            'clarification_sessions'=>$clarification_sessions,
            'weighted_score'=>$weighted,
            'share'=>round( $share, 4 ),
            'confidence'=>round( $confidence, 4 ),
            'newly_promoted'=>$newly_promoted,
            'previous_status'=>$previous_status,
        );
    }

    private static function sync_portable_knowledge( $row ) {
        if ( ! class_exists( 'TaxoCommerce_Dependiente_Knowledge_Transfer', false ) ) return;

        $status = sanitize_key( (string) ( $row['status'] ?? '' ) );
        $target_type = sanitize_key( (string) ( $row['target_type'] ?? '' ) );

        if ( 'product' === $target_type ) {
            self::sync_product_signal( $row, 'active' === $status );
        } elseif ( 'semantic' === $target_type ) {
            self::sync_semantic_rule( $row, 'active' === $status );
        }
    }

    private static function sync_product_signal( $row, $active ) {
        global $wpdb;

        $table = TaxoCommerce_Dependiente_Knowledge_Transfer::l9_table();
        $product_id = absint( $row['product_id'] ?? 0 );
        $full_query = self::normalize_query( $row['normalized_query'] ?? '' );
        $query = self::portable_phrase( $full_query );
        if ( ! $product_id || ! $query ) return;

        $hash = hash( 'sha256', 'customer_feedback|' . (string) ( $row['query_hash'] ?? '' ) . '|product:' . $product_id );
        if ( ! $active ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $wpdb->delete(
                $table,
                array(
                    'lesson_key'=>'feedback_customer_query',
                    'product_id'=>$product_id,
                    'source_hash'=>$hash,
                )
            );
            return;
        }

        $confidence = max( 0, min( 1, (float) ( $row['confidence'] ?? 0 ) ) );
        $weight = min( 360, max( 180, 180 + (int) round( 180 * $confidence ) ) );
        $metadata = array(
            'origin'=>'customer_feedback',
            'evidence'=>'click',
            'click_sessions'=>absint( $row['click_sessions'] ?? 0 ),
            'evidence_share'=>round( (float) ( $row['evidence_share'] ?? 0 ), 4 ),
            'confidence'=>round( $confidence, 4 ),
            'normalized_query'=>$full_query,
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $wpdb->replace( $table, array(
            'lesson_key'=>'feedback_customer_query',
            'product_id'=>$product_id,
            'signal_type'=>'customer_query',
            'signal_text'=>substr( $query, 0, 250 ),
            'normalized_signal'=>substr( $query, 0, 250 ),
            'semantic_group'=>'customer_feedback',
            'vocabulary_id'=>null,
            'weight'=>$weight,
            'source_hash'=>$hash,
            'metadata'=>wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'active'=>1,
            'source_brain_id'=>'feedback:' . substr( (string) ( $row['query_hash'] ?? '' ), 0, 55 ),
            'updated_at'=>current_time( 'mysql' ),
        ) );
    }

    private static function sync_semantic_rule( $row, $active ) {
        global $wpdb;

        $table = TaxoCommerce_Dependiente_Knowledge_Transfer::rules_table();
        $full_query = self::normalize_query( $row['normalized_query'] ?? '' );
        $query = self::portable_phrase( $full_query );
        $group = sanitize_key( (string) ( $row['semantic_group'] ?? '' ) );
        $slug = sanitize_title( (string) ( $row['semantic_slug'] ?? '' ) );
        $label = trim( sanitize_text_field( (string) ( $row['semantic_label'] ?? '' ) ) );
        if ( ! $query || ! $group || ! $slug ) return;

        $rule_key = sanitize_key( 'feedback_' . substr( hash( 'sha256', (string) ( $row['query_hash'] ?? '' ) . '|' . $group . '|' . $slug ), 0, 48 ) );
        if ( ! $active ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $wpdb->delete( $table, array( 'rule_key'=>$rule_key, 'source'=>'customer_feedback' ) );
            return;
        }

        $confidence = max( 0, min( 1, (float) ( $row['confidence'] ?? 0 ) ) );
        $weight = min( 340, max( 190, 190 + (int) round( 150 * $confidence ) ) );
        $priority = 1;
        $metadata = array(
            'origin'=>'customer_feedback',
            'evidence'=>'clarification',
            'clarification_sessions'=>absint( $row['clarification_sessions'] ?? 0 ),
            'evidence_share'=>round( (float) ( $row['evidence_share'] ?? 0 ), 4 ),
            'confidence'=>round( $confidence, 4 ),
            'normalized_query'=>$full_query,
        );
        $rule_hash = hash( 'sha256', wp_json_encode( array(
            'alias',$query,$group,$slug,$weight,$priority,round( $confidence, 4 )
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $wpdb->replace( $table, array(
            'rule_key'=>$rule_key,
            'rule_type'=>'alias',
            'expression'=>substr( $query, 0, 255 ),
            'normalized_expression'=>substr( $query, 0, 255 ),
            'canonical_expression'=>substr( $label ?: str_replace( '-', ' ', $slug ), 0, 255 ),
            'match_type'=>false !== strpos( $query, ' ' ) ? 'phrase' : 'token',
            'semantic_role'=>$group,
            'source_group'=>$group,
            'source_slug'=>$slug,
            'context_group'=>null,
            'context_slug'=>null,
            'target_group'=>$group,
            'target_slug'=>$slug,
            'relation_type'=>'customer_clarification',
            'result_role'=>$group,
            'weight'=>$weight,
            'priority'=>$priority,
            'confidence'=>$confidence,
            'language'=>'es',
            'source'=>'customer_feedback',
            'metadata'=>wp_json_encode( $metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
            'active'=>1,
            'rule_hash'=>$rule_hash,
            'source_brain_id'=>'feedback:' . substr( (string) ( $row['query_hash'] ?? '' ), 0, 55 ),
            'created_at'=>current_time( 'mysql' ),
            'updated_at'=>current_time( 'mysql' ),
        ) );
    }

    private static function recalculate_competitors( $query_hash, $except_target_key ) {
        global $wpdb;
        $table = self::learning_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $rows = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT * FROM %i
             WHERE query_hash=%s AND target_key<>%s
             ORDER BY id ASC LIMIT 50",
            $table, (string) $query_hash,
            (string) $except_target_key
        ), ARRAY_A );

        foreach ( $rows as $row ) {
            self::recalculate_target( array(
                'query_hash'=>(string) ( $row['query_hash'] ?? '' ),
                'normalized_query'=>(string) ( $row['normalized_query'] ?? '' ),
                'target_type'=>(string) ( $row['target_type'] ?? '' ),
                'target_key'=>(string) ( $row['target_key'] ?? '' ),
                'product_id'=>absint( $row['product_id'] ?? 0 ),
                'semantic_group'=>(string) ( $row['semantic_group'] ?? '' ),
                'semantic_slug'=>(string) ( $row['semantic_slug'] ?? '' ),
                'semantic_label'=>(string) ( $row['semantic_label'] ?? '' ),
            ) );
        }
    }

    public static function active_product_scores( $query ) {
        global $wpdb;
        $hash = self::query_hash( $query );
        $table = self::learning_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $rows = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT product_id,click_sessions,evidence_share,confidence
             FROM %i
             WHERE query_hash=%s AND target_type='product' AND status='active'
             ORDER BY confidence DESC,click_sessions DESC,id ASC LIMIT 20",
            $table, $hash
        ), ARRAY_A );

        $out = array();
        foreach ( $rows as $row ) {
            $id = absint( $row['product_id'] ?? 0 );
            if ( ! $id ) continue;
            $out[ $id ] = array(
                'score'=>420 + (int) round( 260 * (float) ( $row['confidence'] ?? 0 ) ),
                'confidence'=>(float) ( $row['confidence'] ?? 0 ),
                'sessions'=>absint( $row['click_sessions'] ?? 0 ),
                'share'=>(float) ( $row['evidence_share'] ?? 0 ),
            );
        }
        return $out;
    }

    public static function active_semantic_hints( $query ) {
        global $wpdb;
        $hash = self::query_hash( $query );
        $table = self::learning_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $rows = (array) $wpdb->get_results( $wpdb->prepare(
            "SELECT semantic_group,semantic_slug,semantic_label,clarification_sessions,evidence_share,confidence
             FROM %i
             WHERE query_hash=%s AND target_type='semantic' AND status='active'
             ORDER BY confidence DESC,clarification_sessions DESC,id ASC LIMIT 12",
            $table, $hash
        ), ARRAY_A );

        $out = array();
        foreach ( $rows as $row ) {
            $group = sanitize_key( (string) ( $row['semantic_group'] ?? '' ) );
            $slug = sanitize_title( (string) ( $row['semantic_slug'] ?? '' ) );
            if ( ! $group || ! $slug ) continue;
            $out[] = array(
                'group'=>$group,
                'slug'=>$slug,
                'label'=>(string) ( $row['semantic_label'] ?? '' ),
                'weight'=>190 + (int) round( 110 * (float) ( $row['confidence'] ?? 0 ) ),
                'source'=>'customer_feedback',
            );
        }
        return $out;
    }

    public static function clarification_options( $query, $ranked, $interpretation, $limit = 5 ) {
        global $wpdb;

        $limit = min( 5, max( 3, absint( $limit ) ) );
        $ids = array_values( array_unique( array_filter( array_map( static function ( $row ) {
            return absint( is_array( $row ) ? ( $row['id'] ?? 0 ) : 0 );
        }, array_slice( (array) $ranked, 0, 24 ) ) ) ) );

        if ( ! $ids ) return array();

        $known = array();
        foreach ( (array) ( $interpretation['groups'] ?? array() ) as $group ) {
            $key = sanitize_key( (string) ( $group['group'] ?? '' ) ) . ':' . sanitize_title( (string) ( $group['slug'] ?? '' ) );
            $known[ $key ] = true;
        }

        $rel = $wpdb->prefix . 'seo_object_vocabulary';
        $voc = $wpdb->prefix . 'seo_vocabulary';
        if ( self::table_exists( $rel ) && self::table_exists( $voc ) ) {
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN list contains only generated %d/%s placeholders and all identifiers/values are bound through $wpdb->prepare().
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
            $rows = (array) $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT r.object_id,v.semantic_group,v.slug,v.label
                     FROM %i r
                     INNER JOIN %i v ON v.id=r.vocabulary_id
                     WHERE r.object_type='product' AND r.status=1 AND v.active=1
                       AND r.object_id IN ({$placeholders})
                       AND v.semantic_group IN ('aplicacion','tipo','subtipo','plataforma','rol')
                     LIMIT 800",
                    array_merge( array( $rel, $voc ), $ids )
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

            $rank_map = array();
            foreach ( $ids as $position => $id ) $rank_map[ $id ] = $position;

            $groups = array();
            foreach ( $rows as $row ) {
                $group = sanitize_key( (string) ( $row['semantic_group'] ?? '' ) );
                $slug = sanitize_title( (string) ( $row['slug'] ?? '' ) );
                $label = trim( (string) ( $row['label'] ?? '' ) );
                if ( ! $group || ! $slug || ! $label || isset( $known[ $group . ':' . $slug ] ) ) continue;
                if ( ! isset( $groups[ $group ][ $slug ] ) ) {
                    $groups[ $group ][ $slug ] = array(
                        'group'=>$group,
                        'slug'=>$slug,
                        'label'=>$label,
                        'count'=>0,
                        'rank'=>999,
                    );
                }
                $groups[ $group ][ $slug ]['count']++;
                $product_id = absint( $row['object_id'] ?? 0 );
                $groups[ $group ][ $slug ]['rank'] = min(
                    absint( $groups[ $group ][ $slug ]['rank'] ),
                    absint( $rank_map[ $product_id ] ?? 999 )
                );
            }

            $preference = array( 'aplicacion'=>5, 'tipo'=>4, 'subtipo'=>3, 'plataforma'=>2, 'rol'=>1 );
            $best_group = '';
            $best_score = -1;
            foreach ( $groups as $group => $options ) {
                $distinct = count( $options );
                if ( $distinct < 2 ) continue;
                $coverage = 0;
                foreach ( $options as $option ) $coverage += absint( $option['count'] ?? 0 );
                $score = min( 5, $distinct ) * 100 + min( 99, $coverage ) + ( 10 * absint( $preference[ $group ] ?? 0 ) );
                if ( $score > $best_score ) {
                    $best_group = $group;
                    $best_score = $score;
                }
            }

            if ( $best_group && ! empty( $groups[ $best_group ] ) ) {
                $options = array_values( $groups[ $best_group ] );
                usort( $options, static function ( $a, $b ) {
                    $cmp = absint( $b['count'] ?? 0 ) <=> absint( $a['count'] ?? 0 );
                    if ( 0 !== $cmp ) return $cmp;
                    $cmp = absint( $a['rank'] ?? 999 ) <=> absint( $b['rank'] ?? 999 );
                    if ( 0 !== $cmp ) return $cmp;
                    return strcmp( (string) ( $a['label'] ?? '' ), (string) ( $b['label'] ?? '' ) );
                } );

                return array(
                    'prompt'=>self::prompt_for_group( $best_group ),
                    'group'=>$best_group,
                    'options'=>array_slice( $options, 0, $limit ),
                );
            }
        }

        $categories = class_exists( 'TaxoCommerce_Dependiente_Intelligence', false )
            ? TaxoCommerce_Dependiente_Intelligence::suggestions_from_products( $ranked, $limit )
            : array();

        if ( count( $categories ) >= 2 ) {
            $options = array();
            foreach ( $categories as $category ) {
                $options[] = array(
                    'group'=>'product_cat',
                    'slug'=>sanitize_title( (string) ( $category['slug'] ?? '' ) ),
                    'label'=>(string) ( $category['name'] ?? '' ),
                    'count'=>absint( $category['count'] ?? 0 ),
                    'rank'=>absint( $category['first_rank'] ?? 999 ),
                );
            }
            return array(
                'prompt'=>'¿Qué familia se acerca más a lo que necesitas?',
                'group'=>'product_cat',
                'options'=>$options,
            );
        }

        return array();
    }

    public static function consolidate( $limit = 200 ) {
        global $wpdb;
        $table = self::learning_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM %i
                 WHERE status IN ('staged','validated','active')
                 ORDER BY last_seen ASC,id ASC LIMIT %d",
                $table, min( 500, max( 1, absint( $limit ) ) )
            ),
            ARRAY_A
        );

        $promoted = 0;
        $checked = 0;
        foreach ( $rows as $row ) {
            $checked++;
            $result = self::recalculate_target( array(
                'query_hash'=>(string) ( $row['query_hash'] ?? '' ),
                'normalized_query'=>(string) ( $row['normalized_query'] ?? '' ),
                'target_type'=>(string) ( $row['target_type'] ?? '' ),
                'target_key'=>(string) ( $row['target_key'] ?? '' ),
                'product_id'=>absint( $row['product_id'] ?? 0 ),
                'semantic_group'=>(string) ( $row['semantic_group'] ?? '' ),
                'semantic_slug'=>(string) ( $row['semantic_slug'] ?? '' ),
                'semantic_label'=>(string) ( $row['semantic_label'] ?? '' ),
            ) );
            if ( ! empty( $result['newly_promoted'] ) ) $promoted++;
        }

        self::prune();

        return array(
            'checked'=>$checked,
            'promoted'=>$promoted,
            'stats'=>self::stats(),
        );
    }

    public static function stats() {
        global $wpdb;
        $events = self::events_table();
        $learning = self::learning_table();

        $stats = array(
            'events'=>0,
            'searches'=>0,
            'clicks'=>0,
            'clarifications'=>0,
            'other'=>0,
            'staged'=>0,
            'validated'=>0,
            'active'=>0,
            'active_products'=>0,
            'active_semantic'=>0,
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        foreach ( (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT event_type,COUNT(*) total FROM %i GROUP BY event_type", $events ),
            ARRAY_A
        ) as $row ) {
            $total = absint( $row['total'] ?? 0 );
            $stats['events'] += $total;
            $type = sanitize_key( (string) ( $row['event_type'] ?? '' ) );
            if ( 'search' === $type ) $stats['searches'] = $total;
            elseif ( 'click' === $type ) $stats['clicks'] = $total;
            elseif ( 'clarification' === $type ) $stats['clarifications'] = $total;
            elseif ( 'clarification_other' === $type ) $stats['other'] = $total;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        foreach ( (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT status,target_type,COUNT(*) total FROM %i GROUP BY status,target_type", $learning ),
            ARRAY_A
        ) as $row ) {
            $status = sanitize_key( (string) ( $row['status'] ?? '' ) );
            $target_type = sanitize_key( (string) ( $row['target_type'] ?? '' ) );
            $total = absint( $row['total'] ?? 0 );
            if ( isset( $stats[ $status ] ) ) $stats[ $status ] += $total;
            if ( 'active' === $status && 'product' === $target_type ) $stats['active_products'] += $total;
            if ( 'active' === $status && 'semantic' === $target_type ) $stats['active_semantic'] += $total;
        }

        return $stats;
    }

    private static function prune() {
        global $wpdb;
        $last = absint( get_option( 'tcd_feedback_last_prune', 0 ) );
        if ( $last && time() - $last < DAY_IN_SECONDS ) return;

        $events = self::events_table();
        $learning = self::learning_table();
        $cutoff = gmdate( 'Y-m-d H:i:s', time() - ( self::RETENTION_DAYS * DAY_IN_SECONDS ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE created_at<%s", $events, $cutoff ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        $wpdb->query( $wpdb->prepare(
            "DELETE FROM %i WHERE status<>'active' AND last_seen<%s",
            $learning, $cutoff
        ) );

        update_option( 'tcd_feedback_last_prune', time(), false );
    }

    private static function allow_event( $session_hash ) {
        $key = 'tcd_fb_rate_' . substr( $session_hash, 0, 24 );
        $count = absint( get_transient( $key ) );
        if ( $count >= self::MAX_EVENTS_PER_SESSION_HOUR ) return false;
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
        return true;
    }

    private static function portable_phrase( $query ) {
        $normalized = self::normalize_query( $query );
        if ( ! $normalized ) return '';

        $stop = array(
            'a','al','algo','de','del','el','la','las','los','un','una','unos','unas','y','o',
            'para','por','con','sobre','que','quiero','necesito','busco','buscar','dame','mostrar',
            'muestra','producto','productos'
        );
        $words = array_values( array_filter( explode( ' ', $normalized ), static function ( $word ) use ( $stop ) {
            return strlen( $word ) >= 2 && ! in_array( $word, $stop, true );
        } ) );
        if ( ! $words ) $words = array_values( array_filter( explode( ' ', $normalized ) ) );
        return implode( ' ', array_slice( $words, 0, 5 ) );
    }

    private static function prompt_for_group( $group ) {
        $prompts = array(
            'aplicacion'=>'¿Para qué aplicación lo necesitas?',
            'tipo'=>'¿Qué tipo de solución encaja mejor?',
            'subtipo'=>'¿Qué variante necesitas?',
            'plataforma'=>'¿Para qué equipo o plataforma lo necesitas?',
            'rol'=>'¿Qué función debe cumplir?',
        );
        return (string) ( $prompts[ sanitize_key( $group ) ] ?? '¿Cuál de estas opciones encaja mejor?' );
    }

    private static function table_exists( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Feedback reads/writes live plugin-specific clicks, learning and rules; a shared cache would serve stale learning decisions.
        return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === (string) $table;
    }

    private static function trace( $level, $event, $context = array() ) {
        if ( class_exists( 'TaxoCommerce_Dependiente_Learning_Log', false ) ) {
            TaxoCommerce_Dependiente_Learning_Log::write( $level, $event, $context );
        }
    }
}
