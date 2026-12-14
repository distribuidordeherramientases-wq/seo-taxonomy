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
        return 0 === strpos( $task, 'tax:' );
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

    private static function placeholders( $ids ) {
        return implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
    }

    private static function query( $sql, $args = array() ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Internal fixed SQL templates only; identifier/value placeholders and bounded numeric IDs are prepared here. No request-derived SQL fragments.
        $result = $wpdb->query( $args ? $wpdb->prepare( $sql, $args ) : $sql );
        if ( false === $result ) {
            throw new RuntimeException( esc_html__( 'Error SQL durante el vaciado masivo. No se ha avanzado el cursor.', 'taxocommerce-reset' ) );
        }
        return (int) $result;
    }

    private static function column( $sql, $args ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed internal SQL, prepared identifiers and values; fresh destructive-work selection must not be cached.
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
        if ( ! in_array( $type, TCR_Inventory::post_types(), true ) ) {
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
        if ( in_array( $type, array( 'product', 'product_variation' ), true ) && class_exists( 'WC_Cache_Helper' ) ) {
            WC_Cache_Helper::invalidate_cache_group( 'products' );
        }
        return array( 'count' => $count, 'done' => false );
    }

    public static function taxonomy_batch( $taxonomy, $limit, &$count ) {
        global $wpdb;
        $count = 0;
        if ( ! in_array( $taxonomy, TCR_Inventory::taxonomies(), true ) ) {
            throw new RuntimeException( esc_html__( 'Taxonomía protegida o ausente.', 'taxocommerce-reset' ) );
        }
        $default = TCR_Inventory::default_term( $taxonomy );
        $ids = self::column( 'SELECT term_id FROM %i WHERE taxonomy = %s AND term_id <> %d ORDER BY term_id LIMIT %d', array( $wpdb->term_taxonomy, $taxonomy, $default, $limit ) );
        if ( ! $ids ) {
            return array( 'count' => 0, 'done' => true );
        }
        $tt_ids = self::column( 'SELECT term_taxonomy_id FROM %i WHERE taxonomy = %s AND term_id IN (' . self::placeholders( $ids ) . ')', array_merge( array( $wpdb->term_taxonomy, $taxonomy ), $ids ) );
        $objects = self::column( 'SELECT DISTINCT object_id FROM %i WHERE term_taxonomy_id IN (' . self::placeholders( $tt_ids ) . ')', array_merge( array( $wpdb->term_relationships ), $tt_ids ) );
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
