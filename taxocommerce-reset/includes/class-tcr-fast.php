<?php
/**
 * Bounded SQL reset for explicitly approved test-site content.
 * Native deletion remains available for orders, terms, customers and nonstandard media.
 *
 * @package TaxoCommerceReset
 */
defined( 'ABSPATH' ) || exit;

final class TCR_Fast {
    public static function eligible( $task, $initial ) {
        if ( in_array( $task, array( 'post:product', 'post:product_variation' ), true ) ) {
            return ! array_diff( array( 'post:product', 'post:product_variation' ), $initial );
        }
        if ( in_array( $task, array( 'post:page', 'post:post', 'post:revision' ), true ) ) {
            return ! array_diff( array( 'post:page', 'post:post', 'post:revision' ), $initial );
        }
        if ( 'post:attachment' === $task ) {
            return in_array( 'uploads', $initial, true );
        }
        if ( 'comments' === $task ) {
            return ! function_exists( 'wc_get_product' ) || ! array_diff( array( 'post:product', 'post:product_variation' ), $initial );
        }
        if ( 0 === strpos( $task, 'tax:' ) ) {
            $taxonomy = get_taxonomy( substr( $task, 4 ) );
            if ( ! $taxonomy || ! current_user_can( $taxonomy->cap->delete_terms ) ) {
                return false;
            }
            // Partial content reset keeps native reparenting/default-term behaviour.
            foreach ( $taxonomy->object_type as $type ) {
                if ( ! in_array( 'post:' . $type, $initial, true ) ) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    public static function can_delete_type( $type ) {
        $object = get_post_type_object( $type );
        if ( ! $object ) {
            return false;
        }
        foreach ( array( 'delete_posts', 'delete_others_posts', 'delete_private_posts', 'delete_published_posts' ) as $cap ) {
            if ( ! empty( $object->cap->$cap ) && ! current_user_can( $object->cap->$cap ) ) {
                return false;
            }
        }
        return true;
    }

    public static function ordered( $tasks ) {
        // Remove conventional local media files first; retain the metadata until that phase succeeds.
        if ( in_array( 'post:attachment', $tasks, true ) && in_array( 'uploads', $tasks, true ) ) {
            $tasks = array_values( array_diff( $tasks, array( 'uploads' ) ) );
            $index = array_search( 'post:attachment', $tasks, true );
            array_splice( $tasks, $index, 0, array( 'uploads' ) );
        }
        return $tasks;
    }

    public static function limits( $priority ) {
        $priority = max( 1, min( 5, (int) $priority ) );
        return array( 'sql' => array( 250, 500, 1000, 2000, 4000 )[ $priority - 1 ],
            'files' => array( 100, 250, 500, 1000, 2000 )[ $priority - 1 ],
            'aux' => array( 2000, 5000, 10000, 25000, 50000 )[ $priority - 1 ] );
    }

    /**
     * Optional explicit auxiliary-table reset. Never bypass FK/trigger rules.
     * Null means the caller must use bounded DELETE instead.
     */
    public static function truncate_aux( $table ) {
        global $wpdb;
        $inventory = TCR_Inventory::tables();
        if ( empty( $inventory[ $table ]['allowed'] ) || 'innodb' !== strtolower( $inventory[ $table ]['engine'] ) ) {
            return null;
        }
        $old = $wpdb->suppress_errors( true );
        try {
            $fk = self::column( 'SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE (TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND REFERENCED_TABLE_NAME IS NOT NULL) OR (REFERENCED_TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME = %s)', array( $table, $table ) );
            $triggers = self::column( 'SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = %s', array( $table ) );
            if ( ! isset( $fk[0], $triggers[0] ) || $fk[0] || $triggers[0] ) {
                return null;
            }
            $rows = self::column( 'SELECT COUNT(*) FROM %i', array( $table ) );
            if ( ! isset( $rows[0] ) ) {
                return null;
            }
            self::query( 'TRUNCATE TABLE %i', array( $table ) );
        } catch ( RuntimeException $exception ) {
            // Missing DDL permission, metadata access or a restrictive FK: use DELETE.
            return null;
        } finally {
            $wpdb->suppress_errors( $old );
        }
        $remaining = self::column( 'SELECT COUNT(*) FROM %i', array( $table ) );
        if ( ! isset( $remaining[0] ) || 0 !== $remaining[0] ) {
            throw new RuntimeException( esc_html__( 'La tabla no quedó vacía tras TRUNCATE. Detén otros procesos de escritura.', 'taxocommerce-reset' ) );
        }
        return $rows[0];
    }

    private static function placeholders( $ids ) {
        return implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
    }

    private static function query( $sql, $args = array() ) {
        global $wpdb;
        if ( ! $args ) {
            // Fixed transaction commands only; never execute arbitrary unprepared SQL.
            switch ( $sql ) {
                case 'START TRANSACTION':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Begin explicit content transaction.
                    $result = $wpdb->query( 'START TRANSACTION' );
                    break;
                case 'COMMIT':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit explicit content transaction.
                    $result = $wpdb->query( 'COMMIT' );
                    break;
                case 'ROLLBACK':
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Roll back explicit content transaction.
                    $result = $wpdb->query( 'ROLLBACK' );
                    break;
                default:
                    throw new RuntimeException( esc_html__( 'Consulta interna no autorizada.', 'taxocommerce-reset' ) );
            }
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Private fixed SQL templates with generated %d lists only; all identifiers and values are escaped by wpdb::prepare. No request-derived SQL fragments.
            $result = $wpdb->query( $wpdb->prepare( $sql, $args ) );
        }
        if ( false === $result ) {
            throw new RuntimeException( esc_html__( 'Error SQL durante el vaciado masivo. No se ha avanzado el cursor.', 'taxocommerce-reset' ) );
        }
        return (int) $result;
    }

    private static function column( $sql, $args ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed internal SQL with generated %d lists; all identifiers and values escaped by wpdb::prepare; never cache live destructive-work selection.
        $result = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( esc_html__( 'No se pudo leer el lote SQL.', 'taxocommerce-reset' ) );
        }
        return array_map( 'absint', (array) $result );
    }

    private static function delete_ids( $table, $column, $ids ) {
        if ( ! $ids ) {
            return 0;
        }
        return self::query( 'DELETE FROM %i WHERE %i IN (' . self::placeholders( $ids ) . ')', array_merge( array( $table, $column ), $ids ) );
    }

    private static function require_transactional( $tables ) {
        $inventory = TCR_Inventory::tables();
        foreach ( $tables as $table ) {
            if ( ! isset( $inventory[ $table ] ) || 'innodb' !== strtolower( $inventory[ $table ]['engine'] ) ) {
                throw new RuntimeException( esc_html__( 'El modo rápido requiere tablas InnoDB. Reanuda en modo nativo si no son compatibles.', 'taxocommerce-reset' ) );
            }
        }
    }

    public static function post_batch( $type, $limit, &$count, $initial = array() ) {
        global $wpdb;
        $count = 0;
        if ( ! in_array( $type, TCR_Inventory::post_types(), true ) || ! self::can_delete_type( $type ) ) {
            throw new RuntimeException( esc_html__( 'Tipo de contenido no autorizado.', 'taxocommerce-reset' ) );
        }
        $ids = self::column( 'SELECT ID FROM %i WHERE post_type = %s ORDER BY ID LIMIT %d', array( $wpdb->posts, $type, $limit ) );
        if ( ! $ids ) {
            return array( 'count' => 0, 'done' => true );
        }
        if ( 'attachment' === $type ) {
            $root = TCR_Inventory::upload_root();
            if ( ! $root ) {
                throw new RuntimeException( esc_html__( 'Directorio de Media no autorizado.', 'taxocommerce-reset' ) );
            }
            // Files in the approved standard directories were already deleted. Nonstandard
            // attachment locations and remaining files must still use native deletion.
            $safe = array();
            update_meta_cache( 'post', $ids );
            foreach ( $ids as $id ) {
                $file = (string) get_post_meta( $id, '_wp_attached_file', true );
                if ( '' === $file || ( preg_match( '/\A(?:[0-9]{4}\/(?:0[1-9]|1[0-2])\/)?[^\/\\\\]+\z/', $file )
                    && TCR_Inventory::media_name( basename( $file ) ) && ! file_exists( $root . '/' . $file ) && ! is_link( $root . '/' . $file ) ) ) {
                    $safe[] = $id;
                } else {
                    if ( ! current_user_can( 'delete_post', $id ) || ! wp_delete_attachment( $id, true ) ) {
                        throw new RuntimeException( esc_html__( 'No se pudo eliminar un adjunto no estándar mediante WordPress.', 'taxocommerce-reset' ) );
                    }
                    ++$count;
                }
            }
            $ids = $safe;
            if ( ! $ids ) {
                return array( 'count' => $count, 'done' => false );
            }
        }
        $post_count = count( $ids );
        $lookup = array();
        if ( in_array( $type, array( 'product', 'product_variation' ), true ) ) {
            $inventory = TCR_Inventory::tables();
            foreach ( array( 'wc_product_meta_lookup' => array( 'product_id' ), 'wc_product_attributes_lookup' => array( 'product_id', 'product_or_parent_id' ), 'wc_reserved_stock' => array( 'product_id' ) ) as $suffix => $columns ) {
                $name = $wpdb->prefix . $suffix;
                if ( $columns && isset( $inventory[ $name ] ) ) {
                    $lookup[ $name ] = $columns;
                }
            }
        }
        $menu_ids = self::column( 'SELECT DISTINCT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID INNER JOIN %i t ON t.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = %s AND t.meta_key = %s AND t.meta_value = %s AND m.meta_value IN (' . self::placeholders( $ids ) . ')',
            array_merge( array( $wpdb->posts, $wpdb->postmeta, $wpdb->postmeta, 'nav_menu_item', '_menu_item_object_id', '_menu_item_type', 'post_type' ), $ids ) );
        $all = array_values( array_unique( array_merge( $ids, $menu_ids ) ) );
        $terms = self::column( 'SELECT DISTINCT term_taxonomy_id FROM %i WHERE object_id IN (' . self::placeholders( $all ) . ')', array_merge( array( $wpdb->term_relationships ), $all ) );
        $comments = self::column( 'SELECT comment_ID FROM %i WHERE comment_post_ID IN (' . self::placeholders( $all ) . ')', array_merge( array( $wpdb->comments ), $all ) );
        self::require_transactional( array_merge( array( $wpdb->posts, $wpdb->postmeta, $wpdb->comments, $wpdb->commentmeta, $wpdb->term_relationships ), array_keys( $lookup ) ) );
        self::query( 'START TRANSACTION' );
        try {
            foreach ( $lookup as $table => $columns ) {
                foreach ( $columns as $column ) {
                    self::delete_ids( $table, $column, $ids );
                }
            }
            if ( 'attachment' === $type ) {
                self::query( 'DELETE FROM %i WHERE meta_key = %s AND meta_value IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->postmeta, '_thumbnail_id' ), $ids ) );
            }
            self::delete_ids( $wpdb->commentmeta, 'comment_id', $comments );
            self::delete_ids( $wpdb->comments, 'comment_ID', $comments );
            self::delete_ids( $wpdb->term_relationships, 'object_id', $all );
            self::delete_ids( $wpdb->postmeta, 'post_id', $all );
            self::query( 'UPDATE %i SET post_parent = 0 WHERE post_parent IN (' . self::placeholders( $all ) . ')', array_merge( array( $wpdb->posts ), $all ) );
            $deleted = self::delete_ids( $wpdb->posts, 'ID', $all );
            if ( $deleted !== count( $all ) ) {
                throw new RuntimeException( esc_html__( 'Los contenidos cambiaron durante el reset. Detén otros procesos de escritura.', 'taxocommerce-reset' ) );
            }
            self::query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            self::query( 'ROLLBACK' );
            throw $exception;
        }
        $count += $post_count;
        self::repair_references( $type, $ids );
        // Reset the relevant native object caches without flushing unrelated sites.
        foreach ( $all as $id ) {
            wp_cache_delete( $id, 'posts' );
            wp_cache_delete( $id, 'post_meta' );
            foreach ( get_object_taxonomies( in_array( $id, $menu_ids, true ) ? 'nav_menu_item' : $type ) as $taxonomy ) {
                wp_cache_delete( $id, $taxonomy . '_relationships' );
            }
        }
        foreach ( $comments as $id ) {
            wp_cache_delete( $id, 'comment' );
            wp_cache_delete( $id, 'comment_meta' );
        }
        if ( function_exists( '_count_posts_cache_key' ) ) {
            wp_cache_delete( _count_posts_cache_key( $type ), 'counts' );
            wp_cache_delete( _count_posts_cache_key( $type, 'readable' ), 'counts' );
        }
        wp_cache_set_last_changed( 'posts' );
        wp_cache_set_last_changed( 'terms' );
        wp_cache_set_last_changed( 'comment' );
        if ( $terms ) {
            $groups = array();
            $objects = get_terms( array( 'term_taxonomy_id' => $terms, 'hide_empty' => false, 'update_term_meta_cache' => false ) );
            if ( ! is_wp_error( $objects ) ) {
                foreach ( $objects as $term ) {
                    // The selected taxonomy is about to be reset; recount only its surviving default.
                    if ( ! in_array( 'tax:' . $term->taxonomy, $initial, true ) || (int) $term->term_id === TCR_Inventory::default_term( $term->taxonomy ) ) {
                        $groups[ $term->taxonomy ][] = (int) $term->term_taxonomy_id;
                    }
                }
            }
            foreach ( $groups as $taxonomy => $term_ids ) {
                wp_update_term_count_now( $term_ids, $taxonomy );
            }
        }
        if ( in_array( $type, array( 'product', 'product_variation' ), true ) ) {
            if ( class_exists( 'WC_Cache_Helper' ) ) {
                WC_Cache_Helper::invalidate_cache_group( 'products' );
            }
            if ( function_exists( 'wc_delete_product_transients' ) ) {
                wc_delete_product_transients();
            }
        }
        return array( 'count' => $count, 'done' => false );
    }

    private static function repair_references( $type, $ids ) {
        // Keep site settings, removing only IDs that were actually deleted.
        if ( 'page' === $type ) {
            foreach ( array( 'page_on_front', 'page_for_posts', 'wp_page_for_privacy_policy', 'woocommerce_shop_page_id', 'woocommerce_cart_page_id', 'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'woocommerce_terms_page_id' ) as $option ) {
                if ( in_array( (int) get_option( $option ), $ids, true ) ) {
                    update_option( $option, 0 );
                    if ( 'page_on_front' === $option ) {
                        update_option( 'show_on_front', 'posts' );
                    }
                }
            }
        } elseif ( 'post' === $type ) {
            $sticky = (array) get_option( 'sticky_posts', array() );
            $remaining = array_values( array_diff( $sticky, $ids ) );
            if ( count( $sticky ) !== count( $remaining ) ) {
                update_option( 'sticky_posts', $remaining );
            }
        } elseif ( 'attachment' === $type ) {
            foreach ( array( 'site_icon', 'woocommerce_placeholder_image' ) as $option ) {
                if ( in_array( (int) get_option( $option ), $ids, true ) ) {
                    update_option( $option, 0 );
                }
            }
            if ( in_array( (int) get_theme_mod( 'custom_logo' ), $ids, true ) ) {
                remove_theme_mod( 'custom_logo' );
            }
        }
    }

    public static function taxonomy_batch( $taxonomy, $limit, &$count ) {
        global $wpdb;
        $count = 0;
        $object = get_taxonomy( $taxonomy );
        if ( ! in_array( $taxonomy, TCR_Inventory::taxonomies(), true ) || ! $object || ! current_user_can( $object->cap->delete_terms ) ) {
            throw new RuntimeException( esc_html__( 'Taxonomía protegida o ausente.', 'taxocommerce-reset' ) );
        }
        $default = TCR_Inventory::default_term( $taxonomy );
        $ids = self::column( 'SELECT term_id FROM %i WHERE taxonomy = %s AND term_id <> %d ORDER BY term_id LIMIT %d', array( $wpdb->term_taxonomy, $taxonomy, $default, $limit ) );
        if ( ! $ids ) {
            return array( 'count' => 0, 'done' => true );
        }
        $tt_ids = self::column( 'SELECT term_taxonomy_id FROM %i WHERE taxonomy = %s AND term_id IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->term_taxonomy, $taxonomy ), $ids ) );
        $objects = self::column( 'SELECT DISTINCT object_id FROM %i WHERE term_taxonomy_id IN (' . self::placeholders( $tt_ids ) . ')', array_merge( array( $wpdb->term_relationships ), $tt_ids ) );
        // If a retained object still uses these terms, honour native reassignment rules.
        if ( $objects && self::column( 'SELECT ID FROM %i WHERE ID IN (' . self::placeholders( $objects ) . ') LIMIT 1', array_merge( array( $wpdb->posts ), $objects ) ) ) {
            foreach ( array_slice( $ids, 0, 50 ) as $id ) {
                $result = wp_delete_term( $id, $taxonomy );
                if ( ! $result || is_wp_error( $result ) ) {
                    throw new RuntimeException( esc_html__( 'No se pudo borrar un término asociado a un objeto conservado.', 'taxocommerce-reset' ) );
                }
                ++$count;
            }
            return array( 'count' => $count, 'done' => false );
        }
        $menus = self::column( 'SELECT DISTINCT p.ID FROM %i p INNER JOIN %i m ON m.post_id = p.ID INNER JOIN %i t ON t.post_id = p.ID INNER JOIN %i x ON x.post_id = p.ID WHERE p.post_type = %s AND m.meta_key = %s AND t.meta_key = %s AND t.meta_value = %s AND x.meta_key = %s AND x.meta_value = %s AND m.meta_value IN (' . self::placeholders( $ids ) . ')',
            array_merge( array( $wpdb->posts, $wpdb->postmeta, $wpdb->postmeta, $wpdb->postmeta, 'nav_menu_item', '_menu_item_object_id', '_menu_item_type', 'taxonomy', '_menu_item_object', $taxonomy ), $ids ) );
        // WordPress handles nav menu associations, including menu counts and caches.
        foreach ( $menus as $id ) {
            if ( ! wp_delete_post( $id, true ) ) {
                throw new RuntimeException( esc_html__( 'No se pudo borrar un enlace de menú del término.', 'taxocommerce-reset' ) );
            }
        }
        $inventory = TCR_Inventory::tables();
        $category_lookup = $wpdb->prefix . 'wc_category_lookup';
        $attribute_lookup = $wpdb->prefix . 'wc_product_attributes_lookup';
        $tables = array( $wpdb->term_taxonomy, $wpdb->term_relationships, $wpdb->terms, $wpdb->termmeta );
        if ( 'product_cat' === $taxonomy && isset( $inventory[ $category_lookup ] ) ) {
            $tables[] = $category_lookup;
        }
        if ( 0 === strpos( $taxonomy, 'pa_' ) && isset( $inventory[ $attribute_lookup ] ) ) {
            $tables[] = $attribute_lookup;
        }
        self::require_transactional( $tables );
        self::query( 'START TRANSACTION' );
        try {
            if ( in_array( $category_lookup, $tables, true ) ) {
                self::delete_ids( $category_lookup, 'category_id', $ids );
                self::delete_ids( $category_lookup, 'category_tree_id', $ids );
            }
            if ( in_array( $attribute_lookup, $tables, true ) ) {
                self::query( 'DELETE FROM %i WHERE taxonomy = %s AND term_id IN (' . self::placeholders( $ids ) . ')', array_merge( array( $attribute_lookup, $taxonomy ), $ids ) );
            }
            self::delete_ids( $wpdb->term_relationships, 'term_taxonomy_id', $tt_ids );
            self::query( 'UPDATE %i SET parent = 0 WHERE taxonomy = %s AND parent IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->term_taxonomy, $taxonomy ), $ids ) );
            $deleted = self::delete_ids( $wpdb->term_taxonomy, 'term_taxonomy_id', $tt_ids );
            if ( $deleted !== count( $tt_ids ) ) {
                throw new RuntimeException( esc_html__( 'Las relaciones cambiaron durante el reset.', 'taxocommerce-reset' ) );
            }
            $orphan_ids = self::column( 'SELECT t.term_id FROM %i t LEFT JOIN %i tt ON tt.term_id = t.term_id WHERE tt.term_id IS NULL AND t.term_id IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->terms, $wpdb->term_taxonomy ), $ids ) );
            self::delete_ids( $wpdb->termmeta, 'term_id', $orphan_ids );
            self::delete_ids( $wpdb->terms, 'term_id', $orphan_ids );
            self::query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            self::query( 'ROLLBACK' );
            throw $exception;
        }
        $count = $deleted;
        foreach ( $objects as $id ) {
            wp_cache_delete( $id, $taxonomy . '_relationships' );
        }
        clean_term_cache( array_merge( $ids, $default ? array( $default ) : array() ), $taxonomy );
        if ( $default ) {
            $default_term = get_term( $default, $taxonomy );
            if ( $default_term && ! is_wp_error( $default_term ) ) {
                wp_update_term_count_now( array( (int) $default_term->term_taxonomy_id ), $taxonomy );
            }
        }
        return array( 'count' => $count, 'done' => false );
    }

    public static function comment_batch( $limit, &$count ) {
        global $wpdb;
        $count = 0;
        if ( ! current_user_can( 'moderate_comments' ) ) {
            throw new RuntimeException( esc_html__( 'Sin permiso para borrar comentarios.', 'taxocommerce-reset' ) );
        }
        $ids = self::column( 'SELECT comment_ID FROM %i ORDER BY comment_ID LIMIT %d', array( $wpdb->comments, $limit ) );
        if ( ! $ids ) {
            return array( 'count' => 0, 'done' => true );
        }
        self::require_transactional( array( $wpdb->comments, $wpdb->commentmeta ) );
        $posts = self::column( 'SELECT DISTINCT comment_post_ID FROM %i WHERE comment_ID IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->comments ), $ids ) );
        self::query( 'START TRANSACTION' );
        try {
            self::delete_ids( $wpdb->commentmeta, 'comment_id', $ids );
            $deleted = self::delete_ids( $wpdb->comments, 'comment_ID', $ids );
            self::query( 'COMMIT' );
        } catch ( Throwable $exception ) {
            self::query( 'ROLLBACK' );
            throw $exception;
        }
        $count = $deleted;
        foreach ( $ids as $id ) {
            wp_cache_delete( $id, 'comment' );
            wp_cache_delete( $id, 'comment_meta' );
        }
        foreach ( $posts as $id ) {
            wp_update_comment_count_now( $id );
        }
        wp_cache_set_last_changed( 'comment' );
        return array( 'count' => $count, 'done' => false );
    }
}
