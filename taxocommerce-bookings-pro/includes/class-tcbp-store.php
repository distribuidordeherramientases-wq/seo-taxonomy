<?php
/**
 * Independent storage. A unique UTC five-minute occupancy key prevents
 * overlapping bookings even when two customers submit at the same time.
 * One atomic InnoDB INSERT writes the reservation header and every occupied slot.
 *
 * @package TaxoCommerceBookingsPro
 */
defined( 'ABSPATH' ) || exit;

final class TCBP_Store {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'tcbp_bookings';
    }

    public static function activate( $network_wide = false ) {
        if ( $network_wide ) {
            wp_die( esc_html__( 'Activate this pilot separately on each site.', 'taxocommerce-bookings-pro' ) );
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $charset = $wpdb->get_charset_collate();
        // dbDelta requires the local table identifier and charset in the DDL.
        dbDelta( "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_key char(36) NOT NULL,
            slot_utc bigint(20) unsigned DEFAULT NULL,
            product_id bigint(20) unsigned NOT NULL DEFAULT 0,
            user_id bigint(20) unsigned NOT NULL DEFAULT 0,
            start_utc bigint(20) unsigned NOT NULL DEFAULT 0,
            end_utc bigint(20) unsigned NOT NULL DEFAULT 0,
            occupied_from bigint(20) unsigned NOT NULL DEFAULT 0,
            occupied_until bigint(20) unsigned NOT NULL DEFAULT 0,
            status varchar(12) NOT NULL,
            created_utc bigint(20) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY slot_utc (slot_utc),
            KEY booking_key (booking_key),
            KEY calendar_range (status,occupied_from,occupied_until)
        ) ENGINE=InnoDB $charset;" );
        if ( ! self::healthy() ) {
            wp_die( esc_html__( 'Booking storage could not be verified. No reservations are enabled.', 'taxocommerce-bookings-pro' ) );
        }
        add_option( TCBP_Schedule::OPTION, TCBP_Schedule::defaults(), '', false );
    }

    /**
     * All direct SQL is limited to the plugin's own table; WP has no booking
     * storage API. Occupancy checks must be uncached to prevent stale decisions.
     */
    public static function healthy() {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $old = $wpdb->suppress_errors( true );
        $table = $wpdb->get_row( $wpdb->prepare( 'SHOW TABLE STATUS WHERE Name = %s', self::table() ) );
        $indexes = $table ? $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', self::table() ) ) : array();
        $wpdb->suppress_errors( $old );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( ! $table || 'innodb' !== strtolower( $table->Engine ?? '' ) ) {
            return false;
        }
        $unique = array();
        foreach ( (array) $indexes as $index ) {
            if ( 'slot_utc' === $index->Key_name ) {
                $unique[] = $index;
            }
        }
        return 1 === count( $unique ) && 'slot_utc' === $unique[0]->Column_name && 0 === (int) $unique[0]->Non_unique;
    }

    public static function service( $id ) {
        if ( ! function_exists( 'wc_get_product' ) ) {
            return null;
        }
        $product = wc_get_product( $id );
        if ( ! $product || ! $product->is_type( 'simple' ) || ! $product->is_virtual() || 'private' !== $product->get_status() || 'yes' !== $product->get_meta( '_tcbp_enabled' ) ) {
            return null;
        }
        $result = array(
            'product' => $product,
            'duration' => TCBP_Schedule::number( $product->get_meta( '_tcbp_duration' ), 5, 720, 5 ),
            'pre' => TCBP_Schedule::number( $product->get_meta( '_tcbp_pre' ), 0, 180, 5 ),
            'post' => TCBP_Schedule::number( $product->get_meta( '_tcbp_post' ), 0, 180, 5 ),
        );
        return in_array( null, $result, true ) ? null : $result;
    }

    public static function services() {
        $products = wc_get_products( array( 'status' => 'private', 'type' => 'simple', 'limit' => 100, 'orderby' => 'name', 'order' => 'ASC' ) );
        $result = array();
        foreach ( $products as $product ) {
            $service = self::service( $product->get_id() );
            if ( $service ) {
                $result[$product->get_id()] = $service;
            }
        }
        return $result;
    }

    public static function busy( $from, $until ) {
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $old = $wpdb->suppress_errors( true );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT occupied_from, occupied_until FROM %i WHERE status = 'confirmed' AND occupied_from < %d AND occupied_until > %d",
            self::table(), $until, $from
        ), ARRAY_A );
        $error = $wpdb->last_error;
        $wpdb->suppress_errors( $old );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $error || ! is_array( $rows ) ? null : $rows;
    }

    public static function availability( $product_id, $date ) {
        $service = self::service( $product_id );
        $zone = wp_timezone();
        $day = TCBP_Schedule::date( $date, $zone );
        if ( ! $service || ! $day || ! self::healthy() ) {
            return array();
        }
        $busy = self::busy( $day->getTimestamp(), $day->modify( '+1 day' )->getTimestamp() );
        if ( null === $busy ) {
            return array();
        }
        $settings = TCBP_Schedule::validate( TCBP_Schedule::settings(), $zone );
        return $settings ? TCBP_Schedule::slots( $date, $service, $settings, $busy, time(), $zone ) : array();
    }

    public static function reserve( $product_id, $start, $user_id ) {
        global $wpdb;
        if ( $user_id < 1 || $start < 1 ) {
            return false;
        }
        $date = wp_date( 'Y-m-d', $start, wp_timezone() );
        $available = self::availability( $product_id, $date );
        if ( ! isset( $available[$start] ) ) {
            return false;
        }
        $slot = $available[$start];
        $key = wp_generate_uuid4();
        $now = time();
        // Prepare each value tuple separately; table identifier is prepared
        // separately. The single statement is atomic on the verified InnoDB engine.
        $values = array( $wpdb->prepare(
            "(%s,NULL,%d,%d,%d,%d,%d,%d,'confirmed',%d)",
            $key, $product_id, $user_id, $slot['start'], $slot['end'], $slot['from'], $slot['until'], $now
        ) );
        for ( $t = $slot['from']; $t < $slot['until']; $t += 300 ) {
            $values[] = $wpdb->prepare( "(%s,%d,0,0,0,0,0,0,'slot',%d)", $key, $t, $now );
        }
        $sql = $wpdb->prepare( 'INSERT INTO %i (booking_key,slot_utc,product_id,user_id,start_utc,end_utc,occupied_from,occupied_until,status,created_utc) VALUES ', self::table() ) . implode( ',', $values );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $old = $wpdb->suppress_errors( true );
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Identifier and every tuple are separately prepared above.
        $written = $wpdb->query( $sql );
        $wpdb->suppress_errors( $old );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( count( $values ) !== $written ) {
            self::log( 'reservation_conflict_or_storage_error' );
            return false;
        }
        self::log( 'reservation_confirmed' );
        return $key;
    }

    public static function cancel( $key ) {
        global $wpdb;
        if ( ! wp_is_uuid( $key, 4 ) || ! self::healthy() ) {
            return false;
        }
        // Atomically release every occupancy key while retaining the historical header.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $old = $wpdb->suppress_errors( true );
        $changed = $wpdb->query( $wpdb->prepare( "UPDATE %i SET slot_utc = NULL, status = 'cancelled' WHERE booking_key = %s AND status IN ('confirmed','slot')", self::table(), $key ) );
        $wpdb->suppress_errors( $old );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ( $changed > 0 ) {
            self::log( 'reservation_cancelled' );
            return true;
        }
        return false;
    }

    public static function rows( $from, $until ) {
        global $wpdb;
        if ( ! self::healthy() ) {
            return null;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $old = $wpdb->suppress_errors( true );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT booking_key,product_id,user_id,start_utc,end_utc,occupied_from,occupied_until,status FROM %i WHERE product_id > 0 AND occupied_from < %d AND occupied_until > %d ORDER BY start_utc LIMIT 500",
            self::table(), $until, $from
        ), ARRAY_A );
        $error = $wpdb->last_error;
        $wpdb->suppress_errors( $old );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $error || ! is_array( $rows ) ? null : $rows;
    }

    public static function log( $code ) {
        // Fixed codes only; no name, address, email, payment data or raw SQL.
        if ( function_exists( 'wc_get_logger' ) && in_array( $code, array( 'reservation_confirmed', 'reservation_cancelled', 'reservation_conflict_or_storage_error', 'settings_saved', 'pilot_created', 'pilot_creation_failed' ), true ) ) {
            wc_get_logger()->info( $code, array( 'source' => 'taxocommerce-bookings-pro' ) );
        }
    }
}
