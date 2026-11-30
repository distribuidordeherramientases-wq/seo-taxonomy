<?php
/**
 * Private storage and safe task operations for the Lite edition.
 * This intentionally uses a separate table from the existing full Tasks plugin
 * so testers can install both plugins together without modifying Pro data.
 */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

final class Storage {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tctasks_lite_tasks';
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $collate = $wpdb->get_charset_collate();
        // Keep the column shape compatible with the existing Tasks Pro table,
        // while keeping Lite data isolated for the trial installation.
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            description longtext NOT NULL,
            category_id bigint(20) unsigned NOT NULL DEFAULT 0,
            priority varchar(20) NOT NULL DEFAULT 'normal',
            status varchar(20) NOT NULL DEFAULT 'pending',
            assignee_id bigint(20) unsigned NOT NULL DEFAULT 0,
            start_date date DEFAULT NULL,
            due_date date DEFAULT NULL,
            completed_at datetime DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY status (status),
            KEY priority (priority),
            KEY due_date (due_date)
        ) {$collate};" );
        update_option( 'tctl_db_version', VERSION, false );
    }

    public static function priorities() {
        return array(
            'low' => __( 'Low', 'taxocommerce-tasks-lite' ),
            'normal' => __( 'Normal', 'taxocommerce-tasks-lite' ),
            'high' => __( 'High', 'taxocommerce-tasks-lite' ),
            'urgent' => __( 'Urgent', 'taxocommerce-tasks-lite' ),
        );
    }

    public static function statuses() {
        return array(
            'pending' => __( 'Pending', 'taxocommerce-tasks-lite' ),
            'progress' => __( 'In progress', 'taxocommerce-tasks-lite' ),
            'blocked' => __( 'Blocked', 'taxocommerce-tasks-lite' ),
            'completed' => __( 'Completed', 'taxocommerce-tasks-lite' ),
        );
    }

    public static function valid_date( $value ) {
        if ( '' === $value ) {
            return null;
        }
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
            return new \WP_Error( 'invalid_date', __( 'Invalid date.', 'taxocommerce-tasks-lite' ) );
        }
        $parts = array_map( 'intval', explode( '-', $value ) );
        return checkdate( $parts[1], $parts[2], $parts[0] )
            ? $value
            : new \WP_Error( 'invalid_date', __( 'Invalid date.', 'taxocommerce-tasks-lite' ) );
    }

    public static function find( $id ) {
        global $wpdb;
        if ( $id < 1 ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin-owned private task table.
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ) );
    }

    public static function count( $status = '' ) {
        global $wpdb;
        if ( '' !== $status ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Filtered count of private Lite tasks.
            return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', self::table(), $status ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Simple private-task count.
        return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) );
    }

    public static function rows( $status = '', $page = 1, $per_page = 25 ) {
        global $wpdb;
        $offset = ( max( 1, (int) $page ) - 1 ) * $per_page;
        if ( '' !== $status ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared paged read of private task records.
            return (array) $wpdb->get_results( $wpdb->prepare(
                'SELECT * FROM %i WHERE status = %s ORDER BY due_date IS NULL, due_date ASC, id DESC LIMIT %d OFFSET %d',
                self::table(), $status, $per_page, $offset
            ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared paged read of private task records.
        return (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT * FROM %i ORDER BY due_date IS NULL, due_date ASC, id DESC LIMIT %d OFFSET %d',
            self::table(), $per_page, $offset
        ) );
    }

    /** Validate only the basic fields; no premium categories or assignees are accepted. */
    public static function parse_input( $input ) {
        $input = is_array( $input ) ? $input : array();
        $get = static function ( $key ) use ( $input ) {
            return isset( $input[ $key ] ) && is_string( $input[ $key ] )
                ? wp_unslash( $input[ $key ] ) : '';
        };
        $title = sanitize_text_field( $get( 'title' ) );
        $details = sanitize_textarea_field( $get( 'description' ) );
        $priority = sanitize_key( $get( 'priority' ) );
        $status = sanitize_key( $get( 'status' ) );
        $start = self::valid_date( sanitize_text_field( $get( 'start_date' ) ) );
        $due = self::valid_date( sanitize_text_field( $get( 'due_date' ) ) );
        if ( '' === $title || strlen( $title ) > 255 ) {
            return new \WP_Error( 'invalid_title', __( 'Enter a task title (maximum 255 characters).', 'taxocommerce-tasks-lite' ) );
        }
        if ( ! array_key_exists( $priority, self::priorities() ) || ! array_key_exists( $status, self::statuses() ) ) {
            return new \WP_Error( 'invalid_choice', __( 'Invalid task status or priority.', 'taxocommerce-tasks-lite' ) );
        }
        if ( is_wp_error( $start ) || is_wp_error( $due ) ) {
            return new \WP_Error( 'invalid_date', __( 'Invalid date.', 'taxocommerce-tasks-lite' ) );
        }
        if ( null !== $start && null !== $due && $start > $due ) {
            return new \WP_Error( 'date_order', __( 'Due date cannot be earlier than start date.', 'taxocommerce-tasks-lite' ) );
        }
        return array(
            'title' => $title,
            'description' => $details,
            'priority' => $priority,
            'status' => $status,
            'start_date' => $start,
            'due_date' => $due,
        );
    }

    public static function save( $input, $id = 0 ) {
        global $wpdb;
        $data = self::parse_input( $input );
        if ( is_wp_error( $data ) ) {
            return $data;
        }
        $now = current_time( 'mysql' );
        $id = absint( $id );
        if ( $id ) {
            $original = self::find( $id );
            if ( ! $original ) {
                return new \WP_Error( 'not_found', __( 'Task not found.', 'taxocommerce-tasks-lite' ) );
            }
            $data['completed_at'] = 'completed' === $data['status']
                ? ( 'completed' === $original->status && $original->completed_at ? $original->completed_at : $now )
                : null;
            $data['updated_at'] = $now;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A single-record UPDATE is a mutation, not a cacheable read; Lite does not cache task rows.
            $result = $wpdb->update( self::table(), $data, array( 'id' => $id ) );
        } else {
            $data['category_id'] = 0;
            $data['assignee_id'] = 0;
            $data['completed_at'] = 'completed' === $data['status'] ? $now : null;
            $data['created_at'] = $now;
            $data['updated_at'] = $now;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Private Lite table; no equivalent WordPress entity API.
            $result = $wpdb->insert( self::table(), $data );
        }
        if ( false === $result ) {
            return new \WP_Error( 'database_error', __( 'Database error. Task was not saved.', 'taxocommerce-tasks-lite' ) );
        }
        return true;
    }

    public static function delete( $id ) {
        global $wpdb;
        if ( $id < 1 || ! self::find( $id ) ) {
            return new \WP_Error( 'not_found', __( 'Task not found.', 'taxocommerce-tasks-lite' ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A guarded DELETE is a mutation, not a cacheable read; Lite does not cache task rows.
        $result = $wpdb->delete( self::table(), array( 'id' => $id ) );
        return false === $result
            ? new \WP_Error( 'database_error', __( 'Database error. Task was not deleted.', 'taxocommerce-tasks-lite' ) )
            : true;
    }
}
