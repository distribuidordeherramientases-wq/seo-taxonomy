<?php
/**
 * TaxoCommerce Insights - Google Analytics 4 ecommerce for WooCommerce.
 *
 * Envia los eventos recomendados de comercio electronico de GA4 usando la
 * Measurement ID de una etiqueta GA4 activa en Insights > Cabeceras.
 * No requiere credenciales, API keys ni cambios en Search Console/Analytics.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'TCI_GOOGLE_ECOMMERCE_VERSION' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standalone Insights ecommerce constant.
    define( 'TCI_GOOGLE_ECOMMERCE_VERSION', '1.0.0' );
}

if ( ! defined( 'TCI_GOOGLE_ECOMMERCE_QUEUE_KEY' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standalone Insights ecommerce constant.
    define( 'TCI_GOOGLE_ECOMMERCE_QUEUE_KEY', 'tci_ga4_ecommerce_queue_v1' );
}

if ( ! function_exists( 'tci_google_ecommerce_tracking_active' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_tracking_active() {
        $doing_ajax = function_exists( 'wp_doing_ajax' ) && wp_doing_ajax();
        if ( is_admin() && ! $doing_ajax ) {
            return false;
        }
        if ( current_user_can( 'manage_options' ) ) {
            return false;
        }

        // The modern tracker has its own explicitly enabled option and shares
        // only the selected active GA4 head tag and statistics consent.
        // Never use seo_google_search_settings.tracking_enabled.
        return class_exists( 'TaxoCommerce_Insights_Ecommerce', false )
            && TaxoCommerce_Insights_Ecommerce::active();
    }
}


if ( ! function_exists( 'tci_google_ecommerce_wc_runtime' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_wc_runtime() {
        if ( ! function_exists( 'WC' ) ) {
            return null;
        }
        $wc = WC();
        if ( $wc && empty( $wc->session ) && function_exists( 'wc_load_cart' ) && did_action( 'woocommerce_init' ) ) {
            wc_load_cart();
            $wc = WC();
        }
        return $wc;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_currency' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_currency() {
        return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : '';
    }
}

if ( ! function_exists( 'tci_google_ecommerce_round' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_round( $value ) {
        $decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
        return round( (float) $value, max( 0, (int) $decimals ) );
    }
}

if ( ! function_exists( 'tci_google_ecommerce_product_base' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_product_base( $product ) {
        if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) {
            return null;
        }

        if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) {
            $parent_id = absint( $product->get_parent_id() );
            if ( $parent_id > 0 ) {
                $parent = wc_get_product( $parent_id );
                if ( $parent ) {
                    return $parent;
                }
            }
        }

        return $product;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_category_path' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_category_path( $product ) {
        $base = tci_google_ecommerce_product_base( $product );
        if ( ! $base ) {
            return [];
        }

        $terms = get_the_terms( $base->get_id(), 'product_cat' );
        if ( is_wp_error( $terms ) || empty( $terms ) ) {
            return [];
        }

        $best = null;
        $best_depth = -1;
        foreach ( $terms as $term ) {
            $ancestors = array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) );
            $depth = count( $ancestors );
            if ( $depth > $best_depth ) {
                $best = $term;
                $best_depth = $depth;
            }
        }

        if ( ! $best ) {
            return [];
        }

        $ids = array_reverse( get_ancestors( $best->term_id, 'product_cat', 'taxonomy' ) );
        $ids[] = $best->term_id;
        $names = [];
        foreach ( array_slice( $ids, 0, 5 ) as $term_id ) {
            $term = get_term( $term_id, 'product_cat' );
            if ( $term && ! is_wp_error( $term ) && '' !== trim( (string) $term->name ) ) {
                $names[] = (string) $term->name;
            }
        }

        return $names;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_brand' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_brand( $product ) {
        $base = tci_google_ecommerce_product_base( $product );
        if ( ! $base ) {
            return '';
        }

        foreach ( [ 'product_brand', 'pa_marca', 'pa_brand', 'pa_fabricante' ] as $taxonomy ) {
            if ( ! taxonomy_exists( $taxonomy ) ) {
                continue;
            }
            $terms = get_the_terms( $base->get_id(), $taxonomy );
            if ( is_wp_error( $terms ) || empty( $terms ) ) {
                continue;
            }
            $name = trim( (string) reset( $terms )->name );
            if ( '' !== $name ) {
                return $name;
            }
        }

        foreach ( [ '_brand', 'brand', 'marca', 'Brand', 'Marca' ] as $meta_key ) {
            $value = trim( wp_strip_all_tags( (string) get_post_meta( $base->get_id(), $meta_key, true ) ) );
            if ( '' !== $value ) {
                return $value;
            }
        }

        return '';
    }
}

if ( ! function_exists( 'tci_google_ecommerce_variant' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_variant( $product ) {
        if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product_Variation' ) ) {
            return '';
        }

        $parts = [];
        foreach ( (array) $product->get_variation_attributes() as $key => $value ) {
            $value = trim( (string) $value );
            if ( '' === $value ) {
                continue;
            }
            $taxonomy = str_replace( 'attribute_', '', (string) $key );
            if ( taxonomy_exists( $taxonomy ) ) {
                $term = get_term_by( 'slug', $value, $taxonomy );
                if ( $term && ! is_wp_error( $term ) ) {
                    $value = (string) $term->name;
                }
            }
            $parts[] = $value;
        }

        return implode( ' / ', array_values( array_unique( $parts ) ) );
    }
}

if ( ! function_exists( 'tci_google_ecommerce_item' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_item( $product, $quantity = 1, $unit_price = null, $unit_discount = 0.0, $index = null ) {
        if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) {
            return [];
        }

        $quantity = max( 1, (float) $quantity );
        if ( null === $unit_price ) {
            if ( function_exists( 'wc_get_price_excluding_tax' ) ) {
                $unit_price = wc_get_price_excluding_tax( $product, [ 'qty' => 1 ] );
            } else {
                $unit_price = (float) $product->get_price();
            }
        }

        $item = [
            'item_id'   => (string) $product->get_id(),
            'item_name' => (string) $product->get_name(),
            'price'     => tci_google_ecommerce_round( max( 0, (float) $unit_price ) ),
            'quantity'  => $quantity,
        ];

        if ( null !== $index ) {
            $item['index'] = max( 0, (int) $index );
        }

        $unit_discount = max( 0, (float) $unit_discount );
        if ( $unit_discount > 0 ) {
            $item['discount'] = tci_google_ecommerce_round( $unit_discount );
        }

        $sku = trim( (string) $product->get_sku() );
        if ( '' !== $sku ) {
            $item['sku'] = $sku;
        }

        $brand = tci_google_ecommerce_brand( $product );
        if ( '' !== $brand ) {
            $item['item_brand'] = $brand;
        }

        $categories = tci_google_ecommerce_category_path( $product );
        foreach ( array_slice( $categories, 0, 5 ) as $offset => $category ) {
            $key = 0 === $offset ? 'item_category' : 'item_category' . ( $offset + 1 );
            $item[ $key ] = (string) $category;
        }

        $variant = tci_google_ecommerce_variant( $product );
        if ( '' !== $variant ) {
            $item['item_variant'] = $variant;
        }

        return $item;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_cart_payload' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_cart_payload() {
        $payload = [
            'currency' => tci_google_ecommerce_currency(),
            'value'    => 0.0,
            'items'    => [],
        ];

        $wc = tci_google_ecommerce_wc_runtime();
        $cart = $wc && ! empty( $wc->cart ) ? $wc->cart : null;
        if ( ! $cart || ! method_exists( $cart, 'get_cart' ) ) {
            return $payload;
        }

        $value = 0.0;
        $index = 0;
        foreach ( (array) $cart->get_cart() as $cart_item ) {
            $product = ! empty( $cart_item['data'] ) && is_object( $cart_item['data'] ) ? $cart_item['data'] : null;
            $quantity = max( 1, (float) ( $cart_item['quantity'] ?? 1 ) );
            if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
                continue;
            }

            $line_total = isset( $cart_item['line_total'] ) ? max( 0, (float) $cart_item['line_total'] ) : 0.0;
            $line_subtotal = isset( $cart_item['line_subtotal'] ) ? max( 0, (float) $cart_item['line_subtotal'] ) : $line_total;
            $unit_price = $quantity > 0 ? ( $line_total / $quantity ) : 0.0;
            $unit_discount = $quantity > 0 ? max( 0, ( $line_subtotal - $line_total ) / $quantity ) : 0.0;

            $item = tci_google_ecommerce_item( $product, $quantity, $unit_price, $unit_discount, $index );
            if ( $item ) {
                $payload['items'][] = $item;
                $value += max( 0, $unit_price ) * $quantity;
                $index++;
            }
        }

        $payload['value'] = tci_google_ecommerce_round( $value );
        if ( method_exists( $cart, 'get_applied_coupons' ) ) {
            $coupons = array_values( array_filter( array_map( 'strval', (array) $cart->get_applied_coupons() ) ) );
            if ( $coupons ) {
                $payload['coupon'] = (string) reset( $coupons );
            }
        }

        return $payload;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_order_payload' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_order_payload( $order ) {
        if ( ! is_object( $order ) || ! is_a( $order, 'WC_Order' ) ) {
            return [];
        }

        $currency = (string) $order->get_currency();
        $items = [];
        $value = 0.0;
        $index = 0;
        foreach ( $order->get_items( 'line_item' ) as $order_item ) {
            $product = $order_item->get_product();
            if ( ! $product ) {
                continue;
            }
            $quantity = max( 1, (float) $order_item->get_quantity() );
            $line_total = max( 0, (float) $order_item->get_total() );
            $line_subtotal = max( 0, (float) $order_item->get_subtotal() );
            $unit_price = $quantity > 0 ? ( $line_total / $quantity ) : 0.0;
            $unit_discount = $quantity > 0 ? max( 0, ( $line_subtotal - $line_total ) / $quantity ) : 0.0;
            $item = tci_google_ecommerce_item( $product, $quantity, $unit_price, $unit_discount, $index );
            if ( $item ) {
                // Mantiene el nombre que figuraba en el pedido aunque el producto cambie despues.
                $order_name = trim( (string) $order_item->get_name() );
                if ( '' !== $order_name ) {
                    $item['item_name'] = $order_name;
                }
                $items[] = $item;
                $value += $unit_price * $quantity;
                $index++;
            }
        }

        if ( ! $items ) {
            return [];
        }

        $payload = [
            'transaction_id' => (string) $order->get_order_number(),
            'value'          => tci_google_ecommerce_round( $value ),
            'tax'            => tci_google_ecommerce_round( max( 0, (float) $order->get_total_tax() ) ),
            'shipping'       => tci_google_ecommerce_round( max( 0, (float) $order->get_shipping_total() ) ),
            'currency'       => $currency,
            'items'          => $items,
        ];

        $coupons = method_exists( $order, 'get_coupon_codes' ) ? (array) $order->get_coupon_codes() : [];
        $coupons = array_values( array_filter( array_map( 'strval', $coupons ) ) );
        if ( $coupons ) {
            $payload['coupon'] = (string) reset( $coupons );
        }

        return $payload;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_queue_event' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_queue_event( $event_name, array $params ) {
        $wc = tci_google_ecommerce_wc_runtime();
        if ( ! $wc || empty( $wc->session ) ) {
            return;
        }

        $event_name = sanitize_key( (string) $event_name );
        if ( '' === $event_name || empty( $params['items'] ) ) {
            return;
        }

        $queue = $wc->session->get( TCI_GOOGLE_ECOMMERCE_QUEUE_KEY, [] );
        $queue = is_array( $queue ) ? $queue : [];

        $fingerprint = md5( $event_name . '|' . wp_json_encode( $params ) );
        $now = time();
        foreach ( array_reverse( $queue ) as $queued ) {
            if ( (string) ( $queued['fingerprint'] ?? '' ) === $fingerprint && ( $now - absint( $queued['queued_at'] ?? 0 ) ) < 3 ) {
                return;
            }
        }

        $queue[] = [
            'event'       => $event_name,
            'params'      => $params,
            'queued_at'   => $now,
            'fingerprint' => $fingerprint,
        ];
        if ( count( $queue ) > 20 ) {
            $queue = array_slice( $queue, -20 );
        }

        $wc->session->set( TCI_GOOGLE_ECOMMERCE_QUEUE_KEY, $queue );
    }
}

if ( ! function_exists( 'tci_google_ecommerce_pop_queue' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_pop_queue() {
        $wc = tci_google_ecommerce_wc_runtime();
        if ( ! $wc || empty( $wc->session ) ) {
            return [];
        }

        $queue = $wc->session->get( TCI_GOOGLE_ECOMMERCE_QUEUE_KEY, [] );
        $queue = is_array( $queue ) ? $queue : [];
        $wc->session->set( TCI_GOOGLE_ECOMMERCE_QUEUE_KEY, [] );

        $events = [];
        foreach ( $queue as $queued ) {
            $event = sanitize_key( (string) ( $queued['event'] ?? '' ) );
            $params = isset( $queued['params'] ) && is_array( $queued['params'] ) ? $queued['params'] : [];
            if ( '' !== $event && ! empty( $params['items'] ) ) {
                $events[] = [ 'event' => $event, 'params' => $params ];
            }
        }
        return $events;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_queue_add_to_cart' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_queue_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id = 0, $variation = [], $cart_item_data = [] ) {
        unset( $cart_item_key, $variation, $cart_item_data );
        if ( ! tci_google_ecommerce_tracking_active() ) {
            return;
        }
        $product = wc_get_product( absint( $variation_id ) ?: absint( $product_id ) );
        if ( ! $product ) {
            return;
        }
        $quantity = max( 1, (float) $quantity );
        $price = function_exists( 'wc_get_price_excluding_tax' ) ? wc_get_price_excluding_tax( $product, [ 'qty' => 1 ] ) : (float) $product->get_price();
        $item = tci_google_ecommerce_item( $product, $quantity, $price );
        if ( ! $item ) {
            return;
        }
        tci_google_ecommerce_queue_event( 'add_to_cart', [
            'currency' => tci_google_ecommerce_currency(),
            'value'    => tci_google_ecommerce_round( (float) $item['price'] * $quantity ),
            'items'    => [ $item ],
        ] );
    }
    add_action( 'woocommerce_add_to_cart', 'tci_google_ecommerce_queue_add_to_cart', 20, 6 );
}

if ( ! function_exists( 'tci_google_ecommerce_queue_removed_item' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_queue_removed_item( $cart_item_key, $cart ) {
        if ( ! tci_google_ecommerce_tracking_active() || ! is_object( $cart ) ) {
            return;
        }
        $removed = isset( $cart->removed_cart_contents[ $cart_item_key ] ) ? $cart->removed_cart_contents[ $cart_item_key ] : null;
        if ( ! is_array( $removed ) || empty( $removed['data'] ) || ! is_object( $removed['data'] ) ) {
            return;
        }
        $product = $removed['data'];
        $quantity = max( 1, (float) ( $removed['quantity'] ?? 1 ) );
        $line_total = isset( $removed['line_total'] ) ? max( 0, (float) $removed['line_total'] ) : 0.0;
        $line_subtotal = isset( $removed['line_subtotal'] ) ? max( 0, (float) $removed['line_subtotal'] ) : $line_total;
        $price = $quantity > 0 ? $line_total / $quantity : 0.0;
        $discount = $quantity > 0 ? max( 0, ( $line_subtotal - $line_total ) / $quantity ) : 0.0;
        $item = tci_google_ecommerce_item( $product, $quantity, $price, $discount );
        if ( ! $item ) {
            return;
        }
        tci_google_ecommerce_queue_event( 'remove_from_cart', [
            'currency' => tci_google_ecommerce_currency(),
            'value'    => tci_google_ecommerce_round( $price * $quantity ),
            'items'    => [ $item ],
        ] );
    }
    add_action( 'woocommerce_cart_item_removed', 'tci_google_ecommerce_queue_removed_item', 20, 2 );
}

if ( ! function_exists( 'tci_google_ecommerce_queue_quantity_change' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_queue_quantity_change( $cart_item_key, $quantity, $old_quantity, $cart ) {
        if ( ! tci_google_ecommerce_tracking_active() || ! is_object( $cart ) ) {
            return;
        }
        $quantity = (float) $quantity;
        $old_quantity = (float) $old_quantity;
        $delta = $quantity - $old_quantity;
        if ( 0.0 === $delta ) {
            return;
        }
        $cart_contents = method_exists( $cart, 'get_cart' ) ? $cart->get_cart() : [];
        $row = isset( $cart_contents[ $cart_item_key ] ) ? $cart_contents[ $cart_item_key ] : null;
        if ( ! is_array( $row ) || empty( $row['data'] ) || ! is_object( $row['data'] ) ) {
            return;
        }
        $product = $row['data'];
        $event_qty = abs( $delta );
        $price = function_exists( 'wc_get_price_excluding_tax' ) ? wc_get_price_excluding_tax( $product, [ 'qty' => 1 ] ) : (float) $product->get_price();
        $item = tci_google_ecommerce_item( $product, $event_qty, $price );
        if ( ! $item ) {
            return;
        }
        tci_google_ecommerce_queue_event( $delta > 0 ? 'add_to_cart' : 'remove_from_cart', [
            'currency' => tci_google_ecommerce_currency(),
            'value'    => tci_google_ecommerce_round( (float) $item['price'] * $event_qty ),
            'items'    => [ $item ],
        ] );
    }
    add_action( 'woocommerce_after_cart_item_quantity_update', 'tci_google_ecommerce_queue_quantity_change', 20, 4 );
}

if ( ! function_exists( 'tci_google_ecommerce_page_events' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_page_events() {
        $events = [];

        if ( function_exists( 'is_product' ) && is_product() ) {
            global $post;
            $product = $post ? wc_get_product( $post->ID ) : null;
            if ( $product ) {
                $item = tci_google_ecommerce_item( $product, 1 );
                if ( $item ) {
                    $events[] = [
                        'event'  => 'view_item',
                        'params' => [
                            'currency' => tci_google_ecommerce_currency(),
                            'value'    => (float) $item['price'],
                            'items'    => [ $item ],
                        ],
                    ];
                }
            }
        }

        if ( function_exists( 'is_cart' ) && is_cart() ) {
            $payload = tci_google_ecommerce_cart_payload();
            if ( ! empty( $payload['items'] ) ) {
                $events[] = [ 'event' => 'view_cart', 'params' => $payload ];
            }
        }

        $is_order_received = function_exists( 'is_order_received_page' ) && is_order_received_page();
        if ( function_exists( 'is_checkout' ) && is_checkout() && ! $is_order_received ) {
            $payload = tci_google_ecommerce_cart_payload();
            if ( ! empty( $payload['items'] ) ) {
                $events[] = [ 'event' => 'begin_checkout', 'params' => $payload ];
            }
        }

        if ( $is_order_received || get_query_var( 'order-received' ) || isset( $GLOBALS['wp']->query_vars['order-received'] ) ) {
            $order_id = absint( get_query_var( 'order-received' ) );
            if ( ! $order_id && isset( $GLOBALS['wp']->query_vars['order-received'] ) ) {
                $order_id = absint( $GLOBALS['wp']->query_vars['order-received'] );
            }
            if ( $order_id > 0 ) {
                $order = wc_get_order( $order_id );
                $purchase_statuses = $order
                    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Existing public hook name is retained to preserve connected callbacks.
                    ? (array) apply_filters( 'tci_google_ecommerce_purchase_statuses', [ 'processing', 'completed', 'on-hold' ], $order )
                    : [];
                if ( $order && $purchase_statuses && $order->has_status( $purchase_statuses ) ) {
                    $payload = tci_google_ecommerce_order_payload( $order );
                    if ( ! empty( $payload['transaction_id'] ) && ! empty( $payload['items'] ) ) {
                        $events[] = [ 'event' => 'purchase', 'params' => $payload ];
                    }
                }
            }
        }

        return $events;
    }
}

if ( ! function_exists( 'tci_google_ecommerce_ajax_pop_queue' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_ajax_pop_queue() {
        if ( ! check_ajax_referer( 'tci_google_ecommerce_pop', 'nonce', false ) ) {
            wp_send_json_error( [ 'message' => 'Nonce no valido.' ], 403 );
        }
        if ( ! tci_google_ecommerce_tracking_active() ) {
            wp_send_json_success( [ 'events' => [] ] );
        }
        wp_send_json_success( [ 'events' => tci_google_ecommerce_pop_queue() ] );
    }
    add_action( 'wp_ajax_tci_google_ecommerce_pop_queue', 'tci_google_ecommerce_ajax_pop_queue' );
    add_action( 'wp_ajax_nopriv_tci_google_ecommerce_pop_queue', 'tci_google_ecommerce_ajax_pop_queue' );
}

if ( ! function_exists( 'tci_google_ecommerce_frontend_events' ) ) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Standalone event collector with namespaced functions, independent from the legacy module.
    function tci_google_ecommerce_frontend_events() {
        if ( ! tci_google_ecommerce_tracking_active() ) {
            return;
        }

        $page_events = array_merge( tci_google_ecommerce_pop_queue(), tci_google_ecommerce_page_events() );
        $checkout = tci_google_ecommerce_cart_payload();
        $ajax_url = admin_url( 'admin-ajax.php' );
        $nonce = wp_create_nonce( 'tci_google_ecommerce_pop' );
        $settings = TaxoCommerce_Insights_Ecommerce::settings();
        $measurement_id = strtoupper( (string) $settings['measurement_id'] );
        if ( ! preg_match( '/\AG-[A-Z0-9]{5,32}\z/', $measurement_id ) ) {
            return;
        }
        // Buffer only JavaScript, then emit using the WordPress inline-script API.
        ob_start();
        ?>
        (function(){
            'use strict';
            var pageEvents = <?php echo wp_json_encode( $page_events, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?> || [];
            var checkoutPayload = <?php echo wp_json_encode( $checkout, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); ?> || {};
            var ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
            var ajaxNonce = <?php echo wp_json_encode( $nonce ); ?>;
            var measurementId = <?php echo wp_json_encode( $measurement_id ); ?>;

            function canSend(){ return typeof window.gtag === 'function'; }
            function eventKey(name, params){
                if(name === 'purchase' && params && params.transaction_id){ return 'purchase:' + measurementId + ':' + params.transaction_id; }
                return '';
            }
            function alreadySent(key){
                if(!key) return false;
                try { return window.sessionStorage.getItem('tci_ga4_' + key) === '1'; } catch(e) { return false; }
            }
            function markSent(key){
                if(!key) return;
                try { window.sessionStorage.setItem('tci_ga4_' + key, '1'); } catch(e) {}
            }
            function send(name, params, key){
                if(!name || !params || !canSend()) return false;
                key = key || eventKey(name, params);
                if(alreadySent(key)) return true;
                // Route only to the GA4 property selected in Insights.
                window.gtag('event', name, Object.assign({}, params, {send_to: measurementId}));
                markSent(key);
                return true;
            }
            function flush(events){
                (events || []).forEach(function(row){
                    if(row && row.event && row.params) send(row.event, row.params);
                });
            }
            function flushServerQueue(){
                if(!window.fetch) return;
                var body = new URLSearchParams();
                body.set('action', 'tci_google_ecommerce_pop_queue');
                body.set('nonce', ajaxNonce);
                window.fetch(ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {'Content-Type':'application/x-www-form-urlencoded; charset=UTF-8'},
                    body: body.toString()
                }).then(function(response){ return response.json(); })
                  .then(function(json){ if(json && json.success && json.data) flush(json.data.events || []); })
                  .catch(function(){});
            }

            function checkoutStep(name, extra){
                if(!checkoutPayload || !checkoutPayload.items || !checkoutPayload.items.length) return;
                var params = Object.assign({}, checkoutPayload, extra || {});
                var extraValue = '';
                if(extra && extra.shipping_tier) extraValue = String(extra.shipping_tier);
                if(extra && extra.payment_type) extraValue = String(extra.payment_type);
                var cartKey = (checkoutPayload.items || []).map(function(item){ return String(item.item_id) + 'x' + String(item.quantity || 1); }).join('-');
                send(name, params, name + ':' + measurementId + ':' + cartKey + ':' + extraValue);
            }

            function fieldLabel(el){
                if(!el) return '';
                var label = el.labels && el.labels.length ? el.labels[0].textContent : '';
                if(!label && el.selectedOptions && el.selectedOptions.length){
                    label = el.selectedOptions[0].textContent;
                }
                return String(label || el.value || '').replace(/\s+/g,' ').trim();
            }
            function selectedShipping(form){
                // Classic checkout uses hidden inputs for packages with a
                // single available rate. Read all packages, not just the first.
                var rates = Object.create(null);
                var order = [];
                function add(el, overwrite){
                    if(!el.name || !el.value) return;
                    var value = fieldLabel(el);
                    if(!value) return;
                    if(!Object.prototype.hasOwnProperty.call(rates, el.name)){
                        order.push(el.name);
                        rates[el.name] = value;
                    } else if(overwrite){
                        rates[el.name] = value;
                    }
                }
                Array.prototype.forEach.call(form.querySelectorAll('input[type="hidden"][name^="shipping_method"]'), function(el){ add(el, false); });
                Array.prototype.forEach.call(form.querySelectorAll('input[name^="shipping_method"]:checked, select[name^="shipping_method"]'), function(el){ add(el, true); });
                return order.map(function(name){ return rates[name]; }).join(' / ');
            }
            function sendCheckoutSteps(form){
                if(!form || !form.querySelectorAll || !form.querySelector) return;
                var shipping = selectedShipping(form);
                if(shipping) checkoutStep('add_shipping_info', {shipping_tier: shipping});
                var payment = fieldLabel(form.querySelector('input[name="payment_method"]:checked'));
                if(payment) checkoutStep('add_payment_info', {payment_type: payment});
            }

            function start(){
                flush(pageEvents);

                document.addEventListener('submit', function(ev){
                    var form = ev.target;
                    if(form && form.matches && form.matches('form.checkout, form.woocommerce-checkout')){
                        sendCheckoutSteps(form);
                    }
                }, true);

                if(window.jQuery){
                    window.jQuery(function($){
                        $(document.body).on('added_to_cart removed_from_cart', function(){
                            window.setTimeout(flushServerQueue, 50);
                        });
                        $('form.checkout').on('checkout_place_order', function(){
                            sendCheckoutSteps(this);
                            return true;
                        });
                    });
                }
            }

            if(document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once:true});
            else start();
        })();
        <?php
        $script = (string) ob_get_clean();
        wp_print_inline_script_tag( $script );
    }
    add_action( 'wp_footer', 'tci_google_ecommerce_frontend_events', 50 );
}
