<?php
/**
 * Inventory and protected-data rules. Read-only until an approved job runs.
 *
 * @package TaxoCommerceReset
 */
defined( 'ABSPATH' ) || exit;

final class TCR_Inventory {
    public static function permitted() {
        if ( is_multisite() ) {
            return false;
        }
        // An explicitly configured URL is required if the hosting has not set WP_ENVIRONMENT_TYPE.
        return in_array( wp_get_environment_type(), array( 'local', 'development', 'staging' ), true )
            || ( defined( 'TAXOCOMMERCE_RESET_SITE' ) && is_string( TAXOCOMMERCE_RESET_SITE )
                && hash_equals( untrailingslashit( home_url() ), untrailingslashit( TAXOCOMMERCE_RESET_SITE ) ) );
    }

    public static function table_allowed( $name, $prefix, $core ) {
        if ( ! is_string( $name ) || ! preg_match( '/\A[A-Za-z0-9_]+\z/', $name )
            || '' === $prefix || 0 !== strpos( $name, $prefix ) || in_array( $name, $core, true ) ) {
            return false;
        }
        $suffix = substr( $name, strlen( $prefix ) );
        // Preserve known settings tables; unknown auxiliary tables still require explicit review.
        if ( preg_match( '/\A(?:woocommerce_(?:api_keys|attribute_taxonomies|shipping_zone.*|tax_rates|tax_rate_locations|payment_token.*)|wc_(?:webhooks|tax_rate_classes|product_download_directories)|seo_(?:templates|mail_templates)|tca_treasury_accounts)\z/i', $suffix ) ) {
            return false;
        }
        // Native user/configuration tables, HPOS/order storage and running schedulers must not be truncated.
        return '' !== $suffix && ! preg_match( '/\A[0-9]+_/', $suffix ) && ! preg_match( '/\A(?:options|users|usermeta|blogs|blogmeta|site|sitemeta|signups|registration_log|posts|postmeta|terms|termmeta|term_taxonomy|term_relationships|comments|commentmeta|links)\z/i', $suffix )
            && ! preg_match( '/\A(?:actionscheduler_|wc_orders(?:_|\z)|wc_order_|woocommerce_order_item|woocommerce_downloadable_product_permissions|woocommerce_sessions)/i', $suffix );
    }

    public static function tables() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit live inventory of actual local database tables; no user input, no mutation or reusable cache.
        $rows = $wpdb->get_results( 'SHOW TABLE STATUS', ARRAY_A );
        $result = array();
        $names = array_column( (array) $rows, 'Name' );
        $other_prefixes = array();
        foreach ( $names as $name ) {
            if ( $name !== $wpdb->options && substr( $name, -7 ) === 'options' ) {
                $candidate = substr( $name, 0, -7 );
                if ( $candidate !== $wpdb->prefix && in_array( $candidate . 'posts', $names, true ) && in_array( $candidate . 'users', $names, true ) ) {
                    $other_prefixes[] = $candidate;
                }
            }
        }
        foreach ( (array) $rows as $row ) {
            $name = (string) ( $row['Name'] ?? '' );
            if ( 0 !== strpos( $name, $wpdb->prefix ) ) {
                continue;
            }
            $foreign = false;
            foreach ( $other_prefixes as $candidate ) {
                if ( 0 === strpos( $name, $candidate ) ) { $foreign = true; break; }
            }
            $result[ $name ] = array(
                'allowed' => ! $foreign && ! empty( $row['Engine'] ) && self::table_allowed( $name, $wpdb->prefix, $wpdb->tables( 'all', true ) ),
                'engine' => (string) ( $row['Engine'] ?? '' ),
                'rows' => (int) ( $row['Rows'] ?? 0 ),
                'bytes' => (int) ( $row['Data_length'] ?? 0 ) + (int) ( $row['Index_length'] ?? 0 ),
            );
        }
        ksort( $result );
        return $result;
    }

    public static function post_types() {
        $types = array( 'product_variation', 'product', 'page', 'post', 'revision', 'attachment' );
        return array_values( array_filter( $types, 'post_type_exists' ) );
    }

    public static function taxonomies() {
        $result = array();
        foreach ( get_taxonomies() as $name ) {
            if ( in_array( $name, array( 'category', 'post_tag', 'product_cat', 'product_tag' ), true ) || 0 === strpos( $name, 'pa_' ) ) {
                $result[] = $name;
            }
        }
        return $result;
    }

    public static function default_term( $taxonomy ) {
        if ( 'category' === $taxonomy ) {
            return absint( get_option( 'default_category' ) );
        }
        if ( 'product_cat' === $taxonomy ) {
            return absint( get_option( 'default_product_cat' ) );
        }
        return absint( get_option( 'default_term_' . $taxonomy ) );
    }

    public static function upload_root() {
        $info = wp_get_upload_dir();
        $content = realpath( WP_CONTENT_DIR );
        $site_root = realpath( ABSPATH );
        $base = realpath( $info['basedir'] );
        // Reject shared/custom/symlinked upload roots, never traverse arbitrary paths.
        if ( ! $content || ! $site_root || is_link( WP_CONTENT_DIR ) || 0 !== strpos( $content, $site_root . DIRECTORY_SEPARATOR )
            || ! $base || $base !== $content . DIRECTORY_SEPARATOR . 'uploads'
            || is_link( $info['basedir'] ) || ! is_dir( $base ) ) {
            return '';
        }
        return $base;
    }

    public static function media_name( $name ) {
        return (bool) preg_match( '/\.(?:jpe?g|png|gif|webp|avif|bmp|tiff?|ico|svg|pdf|mp[34]|m4[av]|webm|mov|avi|wav|ogg|ogv|docx?|xlsx?|pptx?|od[stp]|txt|csv|zip)\z/i', $name )
            && '.' !== substr( $name, 0, 1 );
    }

    public static function directories() {
        $root = self::upload_root();
        if ( '' === $root ) {
            return array();
        }
        $dirs = array( '' );
        foreach ( new DirectoryIterator( $root ) as $year ) {
            if ( $year->isDot() || $year->isLink() || ! $year->isDir() || ! preg_match( '/\A[0-9]{4}\z/', $year->getFilename() ) ) {
                continue;
            }
            $name = $year->getFilename();
            $dirs[] = $name;
            foreach ( new DirectoryIterator( $year->getPathname() ) as $month ) {
                if ( ! $month->isDot() && ! $month->isLink() && $month->isDir() && preg_match( '/\A(?:0[1-9]|1[0-2])\z/', $month->getFilename() ) ) {
                    $dirs[] = $name . '/' . $month->getFilename();
                }
            }
        }
        return $dirs;
    }

    public static function selection( $items ) {
        // Canonical allowlist and execution order; posted strings are never SQL identifiers without validation.
        $allowed = array();
        if ( function_exists( 'wc_get_orders' ) ) {
            $allowed[] = 'orders';
        }
        foreach ( self::post_types() as $type ) {
            if ( 'attachment' !== $type || self::upload_root() ) { $allowed[] = 'post:' . $type; }
        }
        $allowed[] = 'comments';
        foreach ( self::taxonomies() as $taxonomy ) {
            $allowed[] = 'tax:' . $taxonomy;
        }
        $allowed[] = 'customers';
        foreach ( self::tables() as $name => $info ) {
            if ( $info['allowed'] ) {
                $allowed[] = 'table:' . $name;
            }
        }
        if ( self::upload_root() ) {
            $allowed[] = 'uploads';
        }
        if ( in_array( 'uploads', $items, true ) && ! in_array( 'post:attachment', $items, true ) ) {
            return array();
        }
        foreach ( $items as $item ) {
            if ( ! in_array( $item, $allowed, true ) ) {
                return array();
            }
        }
        return array_values( array_intersect( $allowed, $items ) );
    }
}
