<?php
/**
 * SQL export of five fixed WordPress content and taxonomy tables.
 *
 * @package TaxoCommerceDatabaseLite
 */
defined( 'ABSPATH' ) || exit;

final class TCDBL_Export {
    const BATCH = 200;

    public static function tables() {
        global $wpdb;
        return array(
            'posts' => array( $wpdb->posts, 'ID' ),
            'postmeta' => array( $wpdb->postmeta, 'meta_id' ),
            'terms' => array( $wpdb->terms, 'term_id' ),
            'term_taxonomy' => array( $wpdb->term_taxonomy, 'term_taxonomy_id' ),
            'term_relationships' => array( $wpdb->term_relationships, 'object_id', 'term_taxonomy_id' ),
        );
    }

    public static function selection( $key ) {
        $tables = self::tables();
        if ( 'all' === $key ) {
            return $tables;
        }
        return isset( $tables[ $key ] ) ? array( $key => $tables[ $key ] ) : array();
    }

    public static function schema( $table ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- SHOW CREATE TABLE is a read-only administrative schema inspection.
        $row = $wpdb->get_row( $wpdb->prepare( 'SHOW CREATE TABLE %i', $table ), ARRAY_N );
        if ( $wpdb->last_error || empty( $row[1] ) || 0 !== stripos( $row[1], 'CREATE TABLE ' ) ) {
            throw new RuntimeException( 'export_schema_failed' );
        }
        return $row[1];
    }

    private static function charset() {
        global $wpdb;
        // WP connection encoding, not an HTTP parameter. Hex literals protect every value.
        $charset = strtolower( (string) $wpdb->charset );
        if ( ! in_array( $charset, array( 'utf8', 'utf8mb3', 'utf8mb4', 'latin1', 'ascii' ), true ) ) {
            throw new RuntimeException( 'export_charset_unsupported' );
        }
        return $charset;
    }

    private static function identifier( $value ) {
        return '`' . str_replace( '`', '``', $value ) . '`';
    }

    /** Serialize values as text in the connection encoding; NULL stays NULL. */
    public static function insert_sql( $table, $row, $charset ) {
        if ( ! in_array( $charset, array( 'utf8', 'utf8mb3', 'utf8mb4', 'latin1', 'ascii' ), true ) || ! $row ) {
            throw new RuntimeException( 'export_row_failed' );
        }
        $columns = array_map( array( __CLASS__, 'identifier' ), array_keys( $row ) );
        $values = array_map( static function ( $value ) use ( $charset ) {
            return null === $value ? 'NULL' : "CONVERT(X'" . bin2hex( (string) $value ) . "' USING " . $charset . ')';
        }, array_values( $row ) );
        return 'INSERT INTO ' . self::identifier( $table ) . ' (' . implode( ', ', $columns ) . ') VALUES (' . implode( ', ', $values ) . ");\n";
    }

    private static function rows( $definition, $cursor ) {
        global $wpdb;
        if ( 3 === count( $definition ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit export with keyset pagination; no data changes or persistent cache.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE (%i > %d OR (%i = %d AND %i > %d)) ORDER BY %i, %i LIMIT %d', $definition[0], $definition[1], $cursor[0], $definition[1], $cursor[0], $definition[2], $cursor[1], $definition[1], $definition[2], self::BATCH ), ARRAY_A );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit export with keyset pagination.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i > %d ORDER BY %i LIMIT %d', $definition[0], $definition[1], $cursor[0], $definition[1], self::BATCH ), ARRAY_A );
        }
        if ( $wpdb->last_error || ! is_array( $rows ) ) {
            throw new RuntimeException( 'export_read_failed' );
        }
        return $rows;
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-database-lite' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'tcdbl_export' );
        $key = isset( $_POST['table'] ) && is_string( $_POST['table'] ) ? sanitize_key( wp_unslash( $_POST['table'] ) ) : '';
        $selection = self::selection( $key );
        if ( ! $selection ) {
            wp_die( esc_html__( 'Invalid export selection.', 'taxocommerce-database-lite' ), '', array( 'response' => 400 ) );
        }

        try {
            $charset = self::charset();
            $schemas = array();
            foreach ( $selection as $id => $definition ) {
                $schemas[ $id ] = self::schema( $definition[0] );
            }
        } catch ( Throwable $error ) {
            wp_die( esc_html__( 'The export could not be prepared. Check the database connection and tables.', 'taxocommerce-database-lite' ), '', array( 'response' => 500 ) );
        }

        nocache_headers();
        header( 'Content-Type: application/sql; charset=UTF-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-content-' . $key . '-' . gmdate( 'Ymd-His' ) . '.sql"' );
        echo "-- TaxoCommerce Database Lite: content and taxonomy SQL export\n";
        echo "-- Not a complete backup; contains private content and metadata. Store securely.\n";
        echo "-- Import only into an isolated database; no DROP statements are included.\n";
        echo "-- Live export is not a transactional snapshot. Check the final completion marker.\n\n";
        try {
            foreach ( $selection as $id => $definition ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw database DDL in a SQL attachment, not HTML.
                echo $schemas[ $id ] . ";\n";
                $cursor = array( -1, -1 );
                do {
                    $rows = self::rows( $definition, $cursor );
                    foreach ( $rows as $row ) {
                        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SQL attachment; insert_sql quotes identifiers and hex-encodes all data.
                        echo self::insert_sql( $definition[0], $row, $charset );
                        $cursor[0] = (int) $row[ $definition[1] ];
                        if ( isset( $definition[2] ) ) {
                            $cursor[1] = (int) $row[ $definition[2] ];
                        }
                    }
                } while ( count( $rows ) === self::BATCH );
                echo "\n";
            }
            echo "-- EXPORT COMPLETE\n";
        } catch ( Throwable $error ) {
            echo "\n-- EXPORT INCOMPLETE: database read failed; do not import this file.\n";
        }
        exit;
    }
}
