<?php
/**
 * Lite-only storage, derived from the original ticket and message services.
 * @package TaxoCommerceTicketingLite
 */
defined( 'ABSPATH' ) || exit;

final class TCTKL_Store {
    const SCHEMA = '1';
    const PAGE_SIZE = 30;

    public static function tables() {
        global $wpdb;
        return array( 'tickets' => $wpdb->prefix . 'tctkl_tickets', 'messages' => $wpdb->prefix . 'tctkl_messages' );
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::tables();
        $collate = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE {$t['tickets']} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
secret_hash char(64) NOT NULL,
customer_name varchar(190) NOT NULL,
customer_email varchar(190) NOT NULL,
subject varchar(255) NOT NULL,
body longtext NOT NULL,
status varchar(24) NOT NULL DEFAULT 'open',
is_diagnostic tinyint(1) NOT NULL DEFAULT 0,
created_at datetime NOT NULL,
updated_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY status_updated (status,updated_at),
KEY updated_at (updated_at)
) $collate;" );
        dbDelta( "CREATE TABLE {$t['messages']} (
id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
ticket_id bigint(20) unsigned NOT NULL,
is_staff tinyint(1) NOT NULL DEFAULT 0,
author varchar(190) NOT NULL,
body longtext NOT NULL,
created_at datetime NOT NULL,
PRIMARY KEY  (id),
KEY ticket_id (ticket_id,id)
) $collate;" );
        if ( self::table_exists( $t['tickets'] ) && self::table_exists( $t['messages'] ) ) {
            update_option( 'tctkl_schema_version', self::SCHEMA, false );
        }
    }

    public static function table_exists( $name ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect a live plugin-owned table.
        return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) && ! $wpdb->last_error;
    }

    public static function statuses() {
        return array( 'open' => __( 'Open', 'taxocommerce-ticketing-lite' ), 'progress' => __( 'In progress', 'taxocommerce-ticketing-lite' ), 'waiting' => __( 'Waiting for customer', 'taxocommerce-ticketing-lite' ), 'resolved' => __( 'Resolved', 'taxocommerce-ticketing-lite' ), 'closed' => __( 'Closed', 'taxocommerce-ticketing-lite' ) );
    }

    public static function signed_hash( $token ) {
        return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
    }

    public static function create( $name, $email, $subject, $body, $token, $diagnostic = false ) {
        global $wpdb;
        $t = self::tables();
        $now = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert a ticket and its initial body atomically in one row.
        $ok = $wpdb->insert( $t['tickets'], array( 'secret_hash' => self::signed_hash( $token ), 'customer_name' => $name, 'customer_email' => $email, 'subject' => $subject, 'body' => $body, 'status' => 'open', 'is_diagnostic' => $diagnostic ? 1 : 0, 'created_at' => $now, 'updated_at' => $now ) );
        return $ok ? (int) $wpdb->insert_id : 0;
    }

    public static function ticket( $id, $diagnostic = false ) {
        global $wpdb;
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Private plugin-owned ticket.
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND is_diagnostic = %d', $t['tickets'], $id, $diagnostic ? 1 : 0 ) );
    }

    public static function authorized_ticket( $id, $token ) {
        if ( ! $id || ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
            return null;
        }
        $ticket = self::ticket( $id );
        return $ticket && hash_equals( (string) $ticket->secret_hash, self::signed_hash( $token ) ) ? $ticket : null;
    }

    public static function inbox( $status, $page ) {
        global $wpdb;
        $t = self::tables();
        $offset = ( $page - 1 ) * self::PAGE_SIZE;
        if ( isset( self::statuses()[ $status ] ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated private inbox.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,customer_name,customer_email,subject,status,updated_at FROM %i WHERE is_diagnostic = 0 AND status = %s ORDER BY updated_at DESC,id DESC LIMIT %d OFFSET %d', $t['tickets'], $status, self::PAGE_SIZE + 1, $offset ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated private inbox.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,customer_name,customer_email,subject,status,updated_at FROM %i WHERE is_diagnostic = 0 ORDER BY updated_at DESC,id DESC LIMIT %d OFFSET %d', $t['tickets'], self::PAGE_SIZE + 1, $offset ) );
        }
        return $wpdb->last_error || ! is_array( $rows ) ? null : $rows;
    }

    public static function messages( $id, $page ) {
        global $wpdb;
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated conversation for an already authorized ticket.
        $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,author,is_staff,body,created_at FROM %i WHERE ticket_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', $t['messages'], $id, self::PAGE_SIZE + 1, ( $page - 1 ) * self::PAGE_SIZE ) );
        return $wpdb->last_error || ! is_array( $rows ) ? null : $rows;
    }

    public static function add_message( $id, $author, $body, $staff, $diagnostic = false ) {
        global $wpdb;
        $t = self::tables();
        $ticket = self::ticket( $id, $diagnostic );
        if ( ! $ticket || ( ! $diagnostic && 'closed' === $ticket->status ) ) {
            return 0;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert a reply for the selected ticket.
        $ok = $wpdb->insert( $t['messages'], array( 'ticket_id' => $id, 'author' => $author, 'body' => $body, 'is_staff' => $staff ? 1 : 0, 'created_at' => current_time( 'mysql', true ) ) );
        if ( ! $ok ) {
            return 0;
        }
        $mid = (int) $wpdb->insert_id;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Refresh ticket timestamp, preserving the reply ID.
        $updated = $wpdb->update( $t['tickets'], array( 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id, 'is_diagnostic' => $diagnostic ? 1 : 0 ) );
        return false === $updated ? -$mid : $mid;
    }

    public static function status( $id, $status, $diagnostic = false ) {
        global $wpdb;
        if ( ! isset( self::statuses()[ $status ] ) ) {
            return false;
        }
        $t = self::tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit ticket status change.
        return false !== $wpdb->update( $t['tickets'], array( 'status' => $status, 'updated_at' => current_time( 'mysql', true ) ), array( 'id' => $id, 'is_diagnostic' => $diagnostic ? 1 : 0 ) );
    }

    public static function remove_probe( $id, $subject ) {
        global $wpdb;
        $t = self::tables();
        $ticket = self::ticket( $id, true );
        if ( ! $ticket || $ticket->subject !== $subject ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only replies belonging to this verified synthetic ticket.
        $messages = $wpdb->delete( $t['messages'], array( 'ticket_id' => $id ), array( '%d' ) );
        if ( false === $messages ) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the unique synthetic ticket.
        return 1 === $wpdb->delete( $t['tickets'], array( 'id' => $id, 'is_diagnostic' => 1, 'subject' => $subject ), array( '%d', '%d', '%s' ) );
    }
}
