<?php
/**
 * Read-only provenance for queued callbacks. No task execution, plugin loading
 * or file-system scan takes place while resolving owners.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Process_Owner {

    /** Safe display names for well-known owners; unknown names remain slugs. */
    private static function display_name( $slug ) {
        $names = array(
            'taxocommerce-dependiente'        => 'TaxoCommerce Dependiente',
            'taxocommerce-google-bing'        => 'TaxoCommerce Insights',
            'taxocommerce-distribution'       => 'TaxoCommerce Distribution',
            'taxocommerce-suppliers'          => 'TaxoCommerce Suppliers',
            'taxocommerce-social'             => 'TaxoCommerce Social',
            'taxocommerce-customers'          => 'TaxoCommerce Customers',
            'taxocommerce-system-check'       => 'TaxoCommerce System Check',
            'taxocommerce-import-export-pro'  => 'TaxoCommerce Import-Export Pro',
            'woocommerce'                     => 'WooCommerce',
            'woocommerce-gateway-stripe'      => 'WooCommerce Stripe',
            'woocommerce-payments'            => 'WooPayments',
            'woo-update-manager'              => 'WooCommerce.com Update Manager',
        );
        if ( 0 === strpos( $slug, 'theme/' ) ) {
            return __( 'Tema', 'taxocommerce-system-check' ) . ': ' . substr( $slug, 6 );
        }
        return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
    }

    /** Classify the declaration's actual file path, not its hook prefix. */
    public static function file_owner( $file ) {
        if ( ! is_string( $file ) || '' === $file ) {
            return '';
        }
        $file = str_replace( '\\', '/', $file );
        $plugin_dir = defined( 'WP_PLUGIN_DIR' ) ? str_replace( '\\', '/', WP_PLUGIN_DIR ) : '';
        $mu_dir = defined( 'WPMU_PLUGIN_DIR' ) ? str_replace( '\\', '/', WPMU_PLUGIN_DIR ) : '';
        foreach ( array( $plugin_dir, $mu_dir ) as $index => $root ) {
            if ( '' === $root ) {
                continue;
            }
            $prefix = rtrim( $root, '/' ) . '/';
            if ( 0 !== strpos( $file, $prefix ) ) {
                continue;
            }
            $relative = substr( $file, strlen( $prefix ) );
            $parts = explode( '/', $relative );
            $slug = count( $parts ) > 1 ? $parts[0] : preg_replace( '/\.php$/i', '', $parts[0] );
            if ( '' === $slug ) {
                return '';
            }
            return 1 === $index ? 'mu-plugins/' . $slug : $slug;
        }
        // Theme, uploads and arbitrary wp-content callbacks are not core.
        $content_dir = defined( 'WP_CONTENT_DIR' ) ? str_replace( '\\', '/', WP_CONTENT_DIR ) : '';
        if ( '' !== $content_dir ) {
            $content_prefix = rtrim( $content_dir, '/' ) . '/';
            if ( 0 === strpos( $file, $content_prefix ) ) {
                $relative = substr( $file, strlen( $content_prefix ) );
                if ( 0 === strpos( $relative, 'themes/' ) ) {
                    $parts = explode( '/', substr( $relative, 7 ) );
                    return ! empty( $parts[0] ) ? 'theme/' . $parts[0] : '';
                }
                return '';
            }
        }
        $core = defined( 'ABSPATH' ) ? str_replace( '\\', '/', ABSPATH ) : '';
        if ( '' !== $core && 0 === strpos( $file, rtrim( $core, '/' ) . '/' ) ) {
            return 'WordPress';
        }
        return '';
    }

    /** Reflection is restricted to callbacks already registered in WordPress. */
    private static function callback_file( $callback ) {
        try {
            if ( $callback instanceof Closure ) {
                $reflection = new ReflectionFunction( $callback );
            } elseif ( is_array( $callback ) && 2 === count( $callback ) && is_string( $callback[1] ) ) {
                $reflection = new ReflectionMethod( $callback[0], $callback[1] );
            } elseif ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
                $parts = explode( '::', $callback, 2 );
                $reflection = new ReflectionMethod( $parts[0], $parts[1] );
            } elseif ( is_string( $callback ) && function_exists( $callback ) ) {
                $reflection = new ReflectionFunction( $callback );
            } elseif ( is_object( $callback ) && is_callable( $callback ) ) {
                $reflection = new ReflectionMethod( $callback, '__invoke' );
            } else {
                return '';
            }
            $file = $reflection->getFileName();
            return is_string( $file ) ? $file : '';
        } catch ( ReflectionException $error ) {
            return '';
        } catch ( TypeError $error ) {
            return '';
        }
    }

    /** Fallback is deliberately identified as inference, never proof. */
    public static function inferred_slug( $hook, $group = '' ) {
        foreach ( array(
            'taxocommerce-suppliers'         => array( 'tcsup_', 'taxocommerce-suppliers-' ),
            'taxocommerce-distribution'      => array( 'tcdist_', 'taxocommerce-distribution-' ),
            'taxocommerce-dependiente'       => array( 'tcd_', 'taxocommerce-dependiente-' ),
            'taxocommerce-customers'        => array( 'tccust_', 'taxocommerce-customers-' ),
            'taxocommerce-social'           => array( 'tcsocial_', 'taxocommerce-social-' ),
            'taxocommerce-system-check'     => array( 'taxocommerce_system_check_', 'taxocommerce-system-check-' ),
            'taxocommerce-google-bing'      => array( 'seo_google_trends_' ),
            'taxocommerce-import-export-pro' => array( 'taxocommerce_ie_', 'taxocommerce-import-export-' ),
            'woocommerce-gateway-stripe'    => array( 'wc_stripe_', 'woocommerce-gateway-stripe' ),
            'woocommerce-payments'          => array( 'wcpay_', 'woocommerce_payments' ),
            'woocommerce'                   => array( 'woocommerce_', 'wc_admin_', 'wc_' ),
            'WordPress'                     => array( 'wp_', 'recovery_mode_', 'delete_expired_transients' ),
            'Action Scheduler'              => array( 'action_scheduler_' ),
        ) as $slug => $prefixes ) {
            foreach ( $prefixes as $prefix ) {
                if ( 0 === strpos( $hook, $prefix ) || 0 === strpos( $group, $prefix ) ) {
                    return $slug;
                }
            }
        }
        if ( 'ActionScheduler' === $group ) {
            return 'Action Scheduler';
        }
        return '';
    }

    /**
     * Return a bounded, per-request-cached owner summary for a hook.
     * Callbacks registered conditionally on other requests may not be visible.
     */
    public static function identify( $hook, $group = '' ) {
        static $cache = array();
        $key = $hook . "\n" . $group;
        if ( isset( $cache[ $key ] ) ) {
            return $cache[ $key ];
        }
        global $wp_filter;
        $hooks = isset( $wp_filter[ $hook ] ) && is_object( $wp_filter[ $hook ] )
            && isset( $wp_filter[ $hook ]->callbacks ) && is_array( $wp_filter[ $hook ]->callbacks )
            ? $wp_filter[ $hook ]->callbacks : array();
        $owners = array();
        $registered = false;
        foreach ( $hooks as $callbacks ) {
            foreach ( (array) $callbacks as $entry ) {
                if ( ! is_array( $entry ) || ! isset( $entry['function'] ) ) {
                    continue;
                }
                $registered = true;
                $slug = self::file_owner( self::callback_file( $entry['function'] ) );
                if ( '' !== $slug ) {
                    $owners[ $slug ] = self::display_name( $slug );
                }
            }
        }
        if ( $owners ) {
            $result = array(
                'label' => implode( ', ', array_values( $owners ) ),
                'slugs' => implode( ', ', array_keys( $owners ) ),
                'source' => 'confirmed',
                'registered' => true,
            );
        } else {
            $slug = self::inferred_slug( $hook, $group );
            $result = array(
                'label' => $slug ? self::display_name( $slug ) : __( 'Sin identificar', 'taxocommerce-system-check' ),
                'slugs' => $slug,
                'source' => $slug ? 'inferred' : 'unknown',
                'registered' => $registered,
            );
        }
        $cache[ $key ] = $result;
        return $result;
    }

    /** Logical worker origins are explicit adapters, not inferred hooks. */
    public static function worker( $id ) {
        if ( 0 === strpos( $id, 'supplier-stock:' ) || 0 === strpos( $id, 'suppliers-export:' ) ) {
            $slug = 'taxocommerce-suppliers';
        } elseif ( 0 === strpos( $id, 'images:' ) ) {
            $slug = 'taxocommerce-images';
        } elseif ( 'unused-code' === $id || 'family-check' === $id || 0 === strpos( $id, 'storage-inventory:' ) || 0 === strpos( $id, 'self-code:' ) || 0 === strpos( $id, 'audit:' ) || 0 === strpos( $id, 'http:' ) ) {
            $slug = 'taxocommerce-system-check';
        } elseif ( 'dependiente' === $id ) {
            $slug = 'taxocommerce-dependiente';
        } elseif ( 'import' === $id || 0 === strpos( $id, 'export:' ) ) {
            $slug = 'taxocommerce-import-export-pro';
        } elseif ( 0 === strpos( $id, 'url:' ) ) {
            $slug = 'taxocommerce-system-check';
        } else {
            return array( 'label' => __( 'Sin identificar', 'taxocommerce-system-check' ), 'slugs' => '', 'source' => 'unknown', 'registered' => false );
        }
        return array( 'label' => self::display_name( $slug ), 'slugs' => $slug, 'source' => 'confirmed', 'registered' => true );
    }

    /** Admin-only read-only marker. No diagnostics change task state. */
    public static function render( $owner, $hook = false ) {
        echo '<strong>' . esc_html( $owner['label'] ) . '</strong>';
        if ( ! empty( $owner['slugs'] ) && $owner['slugs'] !== $owner['label'] ) {
            echo '<br><small><code>' . esc_html( $owner['slugs'] ) . '</code></small>';
        }
        if ( 'confirmed' === $owner['source'] ) {
            $detail = __( 'Confirmado por callback', 'taxocommerce-system-check' );
        } elseif ( 'inferred' === $owner['source'] ) {
            $detail = __( 'Estimado por prefijo o grupo', 'taxocommerce-system-check' );
        } else {
            $detail = __( 'Propietario no determinado', 'taxocommerce-system-check' );
        }
        echo '<br><small>' . esc_html( $detail ) . '</small>';
        if ( $hook && empty( $owner['registered'] ) ) {
            echo '<br><small>' . esc_html__( 'Sin callback registrado en esta petición; revisar, no borrar automáticamente.', 'taxocommerce-system-check' ) . '</small>';
        }
    }
}
