<?php
/**
 * Read-only database metrics and explicitly requested, bounded cleanup.
 * Derived from the generic cleanup queries in Database; no SEO data repairs.
 *
 * @package TaxoCommerceDatabaseLite
 */
defined( 'ABSPATH' ) || exit;

final class TCDBL_Data {
    const BATCH = 100;

    public static function actions() {
        return array( 'revisions', 'auto_drafts', 'trashed_posts', 'spam_comments', 'trashed_comments', 'expired_transients', 'orphan_postmeta', 'orphan_commentmeta', 'orphan_termmeta', 'orphan_usermeta' );
    }

    public static function labels() {
        return array(
            'revisions' => __( 'Revisions', 'taxocommerce-database-lite' ),
            'auto_drafts' => __( 'Auto-drafts older than 7 days', 'taxocommerce-database-lite' ),
            'trashed_posts' => __( 'Public content in Trash (excluding media and orders)', 'taxocommerce-database-lite' ),
            'spam_comments' => __( 'Spam comments', 'taxocommerce-database-lite' ),
            'trashed_comments' => __( 'Trashed comments', 'taxocommerce-database-lite' ),
            'expired_transients' => __( 'Expired transients', 'taxocommerce-database-lite' ),
            'orphan_postmeta' => __( 'Orphan post metadata', 'taxocommerce-database-lite' ),
            'orphan_commentmeta' => __( 'Orphan comment metadata', 'taxocommerce-database-lite' ),
            'orphan_termmeta' => __( 'Orphan term metadata', 'taxocommerce-database-lite' ),
            'orphan_term_relationships' => __( 'Term relationships without a matching post', 'taxocommerce-database-lite' ),
            'wc_sessions' => __( 'Expired WooCommerce sessions', 'taxocommerce-database-lite' ),
            'orphan_usermeta' => __( 'Orphan user metadata', 'taxocommerce-database-lite' ),
            'as_orphan_logs' => __( 'Action Scheduler orphan logs', 'taxocommerce-database-lite' ),
            'as_old_completed_logs' => __( 'Action Scheduler completed or canceled logs older than 30 days', 'taxocommerce-database-lite' ),
            'as_orphan_claims' => __( 'Action Scheduler orphan claims older than 24 hours', 'taxocommerce-database-lite' ),
            'wc_expired_reserved_stock' => __( 'Expired WooCommerce stock reservations', 'taxocommerce-database-lite' ),
            'wc_orphan_order_itemmeta' => __( 'WooCommerce orphan order item metadata', 'taxocommerce-database-lite' ),
        );
    }

    public static function public_types() {
        return array_values( array_diff( get_post_types( array( 'public' => true ), 'names' ), array( 'attachment', 'revision', 'shop_order', 'shop_order_refund', 'shop_order_placehold' ) ) );
    }

    public static function global_user_meta_allowed() {
        return ! is_multisite() || ( is_super_admin() && current_user_can( 'manage_network_options' ) );
    }

    public static function table_exists( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live table inventory; names derive solely from WordPress schema.
        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'database_read_failed' );
        }
        return $table === $found;
    }

    /**
     * Fixed query definitions; request input can only select a known key.
     * The same predicate is used for counts and candidates.
     */
    private static function spec( $key ) {
        global $wpdb;
        $p = $wpdb->prefix;
        $now = time();
        $types = self::public_types();
        $auto_cutoff = wp_date( 'Y-m-d H:i:s', $now - 7 * DAY_IN_SECONDS );
        $meta = array(
            'orphan_postmeta' => array( $wpdb->postmeta, $wpdb->posts, 'meta_id', 'post_id', 'ID' ),
            'orphan_commentmeta' => array( $wpdb->commentmeta, $wpdb->comments, 'meta_id', 'comment_id', 'comment_ID' ),
            'orphan_termmeta' => array( $wpdb->termmeta, $wpdb->terms, 'meta_id', 'term_id', 'term_id' ),
            'orphan_usermeta' => array( $wpdb->usermeta, $wpdb->users, 'umeta_id', 'user_id', 'ID' ),
        );
        if ( isset( $meta[ $key ] ) ) {
            if ( 'orphan_usermeta' === $key && ! self::global_user_meta_allowed() ) {
                return null;
            }
            $m = $meta[ $key ];
            return array( 'id' => 'm.' . $m[2], 'sql' => 'FROM %i m LEFT JOIN %i p ON p.%i = m.%i WHERE p.%i IS NULL', 'args' => array( $m[0], $m[1], $m[4], $m[3], $m[4] ), 'optional' => array() );
        }
        $specs = array(
            'revisions' => array( 'id' => 'ID', 'sql' => "FROM %i WHERE post_type = 'revision'", 'args' => array( $wpdb->posts ), 'optional' => array() ),
            'auto_drafts' => array( 'id' => 'ID', 'sql' => "FROM %i WHERE post_status = 'auto-draft' AND post_modified < %s AND post_type NOT IN ('attachment','shop_order','shop_order_refund','shop_order_placehold')", 'args' => array( $wpdb->posts, $auto_cutoff ), 'optional' => array() ),
            'spam_comments' => array( 'id' => 'comment_ID', 'sql' => "FROM %i WHERE comment_approved = 'spam'", 'args' => array( $wpdb->comments ), 'optional' => array() ),
            'trashed_comments' => array( 'id' => 'comment_ID', 'sql' => "FROM %i WHERE comment_approved = 'trash'", 'args' => array( $wpdb->comments ), 'optional' => array() ),
            'expired_transients' => array( 'id' => 'option_name', 'sql' => 'FROM %i WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d', 'args' => array( $wpdb->options, $wpdb->esc_like( '_transient_timeout_' ) . '%', $now ), 'optional' => array() ),
            'orphan_term_relationships' => array( 'id' => '', 'sql' => 'FROM %i r LEFT JOIN %i p ON p.ID = r.object_id WHERE p.ID IS NULL', 'args' => array( $wpdb->term_relationships, $wpdb->posts ), 'optional' => array() ),
            'wc_sessions' => array( 'id' => '', 'sql' => 'FROM %i WHERE session_expiry < %d', 'args' => array( $p . 'woocommerce_sessions', $now ), 'optional' => array( $p . 'woocommerce_sessions' ) ),
            'as_orphan_logs' => array( 'id' => '', 'sql' => 'FROM %i l LEFT JOIN %i a ON a.action_id = l.action_id WHERE a.action_id IS NULL', 'args' => array( $p . 'actionscheduler_logs', $p . 'actionscheduler_actions' ), 'optional' => array( $p . 'actionscheduler_logs', $p . 'actionscheduler_actions' ) ),
            'as_old_completed_logs' => array( 'id' => '', 'sql' => "FROM %i l INNER JOIN %i a ON a.action_id = l.action_id WHERE a.status IN ('complete','canceled') AND l.log_date_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY)", 'args' => array( $p . 'actionscheduler_logs', $p . 'actionscheduler_actions' ), 'optional' => array( $p . 'actionscheduler_logs', $p . 'actionscheduler_actions' ) ),
            'as_orphan_claims' => array( 'id' => '', 'sql' => 'FROM %i c LEFT JOIN %i a ON a.claim_id = c.claim_id WHERE a.action_id IS NULL AND c.date_created_gmt < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)', 'args' => array( $p . 'actionscheduler_claims', $p . 'actionscheduler_actions' ), 'optional' => array( $p . 'actionscheduler_claims', $p . 'actionscheduler_actions' ) ),
            'wc_expired_reserved_stock' => array( 'id' => '', 'sql' => 'FROM %i WHERE expires < UTC_TIMESTAMP()', 'args' => array( $p . 'wc_reserved_stock' ), 'optional' => array( $p . 'wc_reserved_stock' ) ),
            'wc_orphan_order_itemmeta' => array( 'id' => '', 'sql' => 'FROM %i m LEFT JOIN %i i ON i.order_item_id = m.order_item_id WHERE i.order_item_id IS NULL', 'args' => array( $p . 'woocommerce_order_itemmeta', $p . 'woocommerce_order_items' ), 'optional' => array( $p . 'woocommerce_order_itemmeta', $p . 'woocommerce_order_items' ) ),
        );
        $specs['trashed_posts'] = array(
            'id' => 'ID',
            'sql' => "FROM %i WHERE post_status = 'trash' AND post_type IN (" . implode( ',', array_fill( 0, count( $types ) ?: 1, '%s' ) ) . ')',
            'args' => array_merge( array( $wpdb->posts ), $types ?: array( '' ) ),
            'optional' => array(),
        );
        return $specs[ $key ] ?? null;
    }

    public static function count( $key ) {
        global $wpdb;
        $spec = self::spec( $key );
        if ( null === $spec ) {
            return null;
        }
        foreach ( $spec['optional'] as $table ) {
            if ( ! self::table_exists( $table ) ) {
                return null;
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- False positives: spec() only selects private, fixed SQL fragments (the only dynamic syntax is a generated list of %s placeholders). All table names, columns in joins and values are bound by prepare().
        $value = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) ' . $spec['sql'], $spec['args'] ) );
        if ( $wpdb->last_error || null === $value ) {
            throw new RuntimeException( 'database_read_failed' );
        }
        return (int) $value;
    }

    public static function metrics() {
        $results = array();
        foreach ( self::labels() as $key => $label ) {
            try {
                $value = self::count( $key );
                $results[ $key ] = array( 'status' => null === $value ? 'skip' : 'ok', 'value' => $value );
            } catch ( Throwable $error ) {
                $results[ $key ] = array( 'status' => 'error', 'value' => null );
            }
        }
        return $results;
    }

    private static function candidates( $key ) {
        global $wpdb;
        $spec = self::spec( $key );
        if ( ! $spec || ! $spec['id'] || ! in_array( $key, self::actions(), true ) ) {
            throw new RuntimeException( 'invalid_cleanup' );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- False positive: the selected ID expression is from the fixed internal allowlist; predicates come from spec(), never request text. prepare() binds table names, join identifiers, values and batch limit.
        $ids = $wpdb->get_col( $wpdb->prepare( 'SELECT ' . $spec['id'] . ' ' . $spec['sql'] . ' ORDER BY ' . $spec['id'] . ' LIMIT %d', array_merge( $spec['args'], array( self::BATCH ) ) ) );
        if ( $wpdb->last_error || ! is_array( $ids ) ) {
            throw new RuntimeException( 'database_read_failed' );
        }
        return $ids;
    }

    private static function remove( $key, $id ) {
        switch ( $key ) {
            case 'revisions':
                return wp_is_post_revision( (int) $id ) && (bool) wp_delete_post_revision( (int) $id );
            case 'auto_drafts':
            case 'trashed_posts':
                $post = get_post( (int) $id );
                if ( ! $post || in_array( $post->post_type, array( 'attachment', 'shop_order', 'shop_order_refund', 'shop_order_placehold' ), true ) ) {
                    return false;
                }
                if ( 'auto_drafts' === $key && ( 'auto-draft' !== $post->post_status || $post->post_modified >= wp_date( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) ) {
                    return false;
                }
                if ( 'trashed_posts' === $key && ( 'trash' !== $post->post_status || ! in_array( $post->post_type, self::public_types(), true ) ) ) {
                    return false;
                }
                return (bool) wp_delete_post( $post->ID, true );
            case 'spam_comments':
            case 'trashed_comments':
                $comment = get_comment( (int) $id );
                return $comment && ( 'spam_comments' === $key ? 'spam' : 'trash' ) === $comment->comment_approved && (bool) wp_delete_comment( (int) $id, true );
            case 'expired_transients':
                $prefix = '_transient_timeout_';
                if ( 0 !== strpos( $id, $prefix ) ) {
                    return false;
                }
                global $wpdb;
                $value_name = '_transient_' . substr( $id, strlen( $prefix ) );
                // Recheck expiration in the same statement, so a refreshed timeout
                // cannot be deleted based on a stale earlier read.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit administrator cleanup of one expired timeout/value pair, restricted by name and timestamp.
                $deleted = $wpdb->query( $wpdb->prepare( 'DELETE timeout_option, value_option FROM %i timeout_option LEFT JOIN %i value_option ON value_option.option_name = %s WHERE timeout_option.option_name = %s AND CAST(timeout_option.option_value AS UNSIGNED) < %d', $wpdb->options, $wpdb->options, $value_name, $id, time() ) );
                if ( false === $deleted ) {
                    throw new RuntimeException( 'database_write_failed' );
                }
                if ( $deleted > 0 ) {
                    wp_cache_delete( $id, 'options' );
                    wp_cache_delete( $value_name, 'options' );
                    wp_cache_delete( 'alloptions', 'options' );
                    wp_cache_delete( 'notoptions', 'options' );
                }
                return $deleted > 0;
            case 'orphan_postmeta':
            case 'orphan_commentmeta':
            case 'orphan_termmeta':
            case 'orphan_usermeta':
                $types = array( 'orphan_postmeta' => 'post', 'orphan_commentmeta' => 'comment', 'orphan_termmeta' => 'term', 'orphan_usermeta' => 'user' );
                $type = $types[ $key ];
                if ( 'user' === $type && ! self::global_user_meta_allowed() ) {
                    return false;
                }
                $meta = get_metadata_by_mid( $type, (int) $id );
                if ( ! $meta ) {
                    return false;
                }
                $parent_id = (int) $meta->{ $type . '_id' };
                if ( $parent_id <= 0 ) {
                    return delete_metadata_by_mid( $type, (int) $id );
                }
                if ( 'post' === $type ) {
                    $parent = get_post( $parent_id );
                } elseif ( 'comment' === $type ) {
                    $parent = get_comment( $parent_id );
                } elseif ( 'term' === $type ) {
                    $parent = get_term( $parent_id );
                    if ( is_wp_error( $parent ) ) {
                        return false;
                    }
                } else {
                    $parent = get_userdata( $parent_id );
                }
                return ! $parent && delete_metadata_by_mid( $type, (int) $id );
        }
        return false;
    }

    public static function clean( $key ) {
        if ( ! current_user_can( 'manage_options' ) || ! in_array( $key, self::actions(), true ) ) {
            throw new RuntimeException( 'invalid_cleanup' );
        }
        if ( 'orphan_usermeta' === $key && ! self::global_user_meta_allowed() ) {
            throw new RuntimeException( 'invalid_cleanup' );
        }
        $ids = self::candidates( $key );
        $removed = 0;
        foreach ( $ids as $id ) {
            if ( self::remove( $key, $id ) ) {
                ++$removed;
            }
        }
        return array( 'checked' => count( $ids ), 'removed' => $removed, 'remaining' => self::count( $key ) );
    }
}
