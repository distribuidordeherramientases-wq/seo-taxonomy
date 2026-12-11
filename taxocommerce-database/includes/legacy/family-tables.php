<?php
/**
 * Read-only inventory of TaxoCommerce-owned tables in the current site.
 *
 * @package TaxoCommerceDatabase
 */
namespace TCDB_Legacy;

defined( 'ABSPATH' ) || exit;

/**
 * Reserved table namespaces found in the standalone family and the monolith.
 * No dependency on active plugins: retained tables remain exportable.
 *
 * @return string[]
 */
function tcdb_family_table_prefixes(): array {
    return array(
        'seo_',          // Historical monolith and migrated plugins.
        'taxocommerce_', // Standalone Customers, Accounting, Insights, Redirects Lite, etc.
        'tcd_',          // Assistant / Dependiente.
        'tctasks_',      // Tasks and Tasks Lite.
        'tctk_',         // Ticketing.
        'tctkl_',        // Ticketing Lite.
        'tca_',          // Accounting treasury.
    );
}

/**
 * Restrict legacy generic SQL names to tables owned by Vocabulary.
 *
 * @return string[]
 */
function tcdb_family_table_suffixes(): array {
    return array( 'sql_atributos', 'sql_atributos_terminos', 'sql_atributos_aliases', 'sql_product_atributos' );
}

/**
 * Classify only safe names belonging to the current WordPress site.
 * The numeric prefix of another multisite blog is not a family namespace.
 */
function tcdb_is_family_table( string $name, string $prefix ): bool {
    if ( '' === $prefix || 0 !== strpos( $name, $prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $name ) ) {
        return false;
    }
    $suffix = substr( $name, strlen( $prefix ) );
    foreach ( tcdb_family_table_prefixes() as $namespace ) {
        if ( strlen( $suffix ) > strlen( $namespace ) && 0 === strpos( $suffix, $namespace ) ) {
            return true;
        }
    }
    return in_array( $suffix, tcdb_family_table_suffixes(), true );
}

/**
 * Existing family tables only. No schema changes and no count scans.
 *
 * @return string[]
 */
function tcdb_family_table_names(): array {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Administrative inventory must reflect the current site's actual tables.
    $names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
    $tables = array();
    foreach ( (array) $names as $name ) {
        if ( is_string( $name ) && tcdb_is_family_table( $name, $wpdb->prefix ) ) {
            $tables[] = $name;
        }
    }
    $tables = array_values( array_unique( $tables ) );
    sort( $tables, SORT_NATURAL | SORT_FLAG_CASE );
    return $tables;
}
