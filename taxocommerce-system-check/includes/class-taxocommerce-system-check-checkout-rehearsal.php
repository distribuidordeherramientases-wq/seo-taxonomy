<?php
/**
 * Read-only purchase rehearsal using actual local product and WooCommerce
 * configuration. No customer, WC_Cart, checkout, orders, gateway execution,
 * browser requests or analytics dispatch. Unknown dynamic rates stay unknown.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Checkout_Rehearsal {
    const MAX_QUANTITY = 10;
    const MAX_METHODS = 30;

    private static function row( array &$rows, $id, $status, $label, $detail, array $evidence = array() ) {
        $rows[] = array( 'id'=>$id, 'status'=>$status, 'label'=>$label, 'detail'=>$detail, 'evidence'=>$evidence );
    }

    public static function block_http( $preempt ) {
        // Request-scoped protection, not a firewall for arbitrary extensions.
        return new WP_Error( 'tcs_rehearsal_http_blocked', __( 'Las consultas HTTP están bloqueadas durante el ensayo local.', 'taxocommerce-system-check' ) );
    }

    public static function defaults() {
        $base = explode( ':', (string) get_option( 'woocommerce_default_country', '' ), 2 );
        return array( 'quantity'=>1, 'country'=>$base[0] ?? '', 'state'=>$base[1] ?? '',
            'postcode'=>'', 'city'=>'' );
    }

    private static function location( array $input ) {
        $country = strtoupper( sanitize_text_field( (string) ( $input['country'] ?? '' ) ) );
        return array(
            'country'=>preg_match( '/^[A-Z]{2}$/D', $country ) ? $country : '',
            'state'=>substr( sanitize_text_field( (string) ( $input['state'] ?? '' ) ), 0, 80 ),
            'postcode'=>substr( sanitize_text_field( (string) ( $input['postcode'] ?? '' ) ), 0, 16 ),
            'city'=>substr( sanitize_text_field( (string) ( $input['city'] ?? '' ) ), 0, 80 ),
        );
    }

    /** Match actual configured codes or an unambiguous localized state name. */
    public static function normalize_state( $value, $states ) {
        $value = trim( (string) $value );
        if ( ! is_array( $states ) || ! $states || '' === $value ) return $value;
        if ( isset( $states[$value] ) ) return $value;
        $code = strtoupper( $value );
        if ( isset( $states[$code] ) ) return $code;
        $normalize = static function ( $text ) {
            $text = trim( (string) $text );
            if ( function_exists( 'remove_accents' ) ) $text = remove_accents( $text );
            return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
        };
        $needle = $normalize( $value );
        $matches = array();
        foreach ( $states as $key => $label ) {
            if ( $needle === $normalize( $label ) ) $matches[] = (string) $key;
        }
        return 1 === count( $matches ) ? $matches[0] : $value;
    }

    /** The form is derived from WooCommerce's current selling-country list. */
    public static function destination_choices() {
        $choices = array();
        if ( ! class_exists( 'WC_Countries' ) ) return $choices;
        try {
            $countries = new WC_Countries();
            foreach ( array_slice( (array) $countries->get_allowed_countries(), 0, 250, true ) as $code => $name ) {
                if ( ! preg_match( '/^[A-Z]{2}$/D', (string) $code ) ) continue;
                $states = $countries->get_states( $code );
                $choices[$code] = array( 'name'=>(string) $name, 'states'=>is_array( $states ) ? $states : array() );
            }
        } catch ( Throwable $error ) {
            return array();
        }
        return $choices;
    }

    private static function money( $value ) {
        return is_numeric( $value ) && is_finite( (float) $value ) && (float) $value >= 0 && (float) $value <= 1000000000
            ? (float) $value : null;
    }

    private static function round_money( $value ) {
        $precision = function_exists( 'wc_get_price_decimals' ) ? max( 0, min( 4, (int) wc_get_price_decimals() ) ) : 2;
        return round( (float) $value, $precision );
    }

    private static function tax_sum( $amount, array $rates, $inclusive ) {
        $taxes = WC_Tax::calc_tax( $amount, $rates, $inclusive );
        if ( ! is_array( $taxes ) ) return null;
        $sum = 0.0;
        foreach ( $taxes as $tax ) {
            $value = self::money( $tax );
            if ( null === $value ) return null;
            $sum += $value;
        }
        return $sum;
    }

    private static function tax_location( array $destination ) {
        if ( 'base' !== get_option( 'woocommerce_tax_based_on', 'shipping' ) ) return $destination;
        $countries = new WC_Countries();
        return array( 'country'=>$countries->get_base_country(), 'state'=>$countries->get_base_state(),
            'postcode'=>$countries->get_base_postcode(), 'city'=>$countries->get_base_city() );
    }

    /** Calculate one line from stored price; never calculate a WC_Cart. */
    private static function line( $product, $quantity, array $destination ) {
        $unit = self::money( $product->get_price( 'edit' ) );
        if ( null === $unit ) return null;
        $raw = $unit * $quantity;
        $net = $raw;
        $tax = 0.0;
        $matched = null;
        $tax_enabled = 'yes' === get_option( 'woocommerce_calc_taxes', 'no' );
        $taxable = 'taxable' === $product->get_tax_status( 'edit' );
        $tax_class = (string) $product->get_tax_class( 'edit' );
        $inclusive = $tax_enabled && 'yes' === get_option( 'woocommerce_prices_include_tax', 'no' );
        if ( $tax_enabled && $taxable ) {
            if ( ! class_exists( 'WC_Tax' ) || ! class_exists( 'WC_Countries' ) || empty( $destination['country'] ) ) return null;
            $location = self::tax_location( $destination );
            $rates = WC_Tax::find_rates( array_merge( $location, array( 'tax_class'=>$tax_class ) ) );
            if ( ! is_array( $rates ) ) return null;
            $matched = count( $rates );
            if ( $inclusive ) {
                // Stored tax-inclusive price contains the shop's base rates.
                // Rebase that price before applying the requested destination.
                $base_rates = WC_Tax::get_base_tax_rates( $tax_class );
                if ( ! is_array( $base_rates ) ) return null;
                $base_tax = self::tax_sum( $raw, $base_rates, true );
                if ( null === $base_tax || $base_tax > $raw ) return null;
                $net = $raw - $base_tax;
            }
            $tax = self::tax_sum( $net, $rates, false );
            if ( null === $tax ) return null;
        }
        return array( 'unit_price'=>$unit, 'quantity'=>$quantity, 'stored_subtotal'=>self::round_money( $raw ),
            'net'=>self::round_money( $net ), 'tax'=>self::round_money( $tax ),
            'gross'=>self::round_money( $net + $tax ), 'rates_matched'=>$matched,
            'tax_class'=>$tax_class, 'tax_status'=>$product->get_tax_status( 'edit' ), 'tax_enabled'=>$tax_enabled, 'prices_include_tax'=>$inclusive );
    }

    /** Quote only unambiguous native methods; do not instantiate method classes. */
    private static function native_shipping_cost( $method, array $settings ) {
        if ( 'free_shipping' === $method ) {
            return array_key_exists( 'requires', $settings ) && '' === $settings['requires'] ? 0.0 : null;
        }
        if ( 'flat_rate' !== $method ) return null;
        // WooCommerce supports formulas and per-class charges. Do not evaluate
        // arbitrary formulas or presume that a missing value means free.
        foreach ( $settings as $key => $value ) {
            if ( ( 0 === strpos( (string) $key, 'class_cost_' ) || 'no_class_cost' === $key )
                && '' !== $value && null !== $value && 0.0 !== self::money( $value ) ) return null;
        }
        return self::money( $settings['cost'] ?? null );
    }

    private static function shipping( array &$rows, $product, array $destination, $line ) {
        $label = __( 'Zona, métodos y estimación de portes', 'taxocommerce-system-check' );
        if ( $product->get_virtual( 'edit' ) ) {
            self::row( $rows, 'rehearsal_shipping', 'na', $label, __( 'Producto virtual: no requiere envío. No se ha calculado una tarifa de transportista.', 'taxocommerce-system-check' ),
                array( 'required'=>false, 'gross'=>0.0 ) );
            return array( array( 'method'=>'not_required', 'shipping_gross'=>0.0, 'estimated_total'=>is_array( $line ) ? $line['gross'] : null ) );
        }
        if ( ! class_exists( 'WC_Data_Store' ) ) {
            self::row( $rows, 'rehearsal_shipping', 'skip', $label, __( 'No se dispone del almacén nativo de zonas de envío.', 'taxocommerce-system-check' ) );
            return array();
        }
        $store = WC_Data_Store::load( 'shipping-zone' );
        if ( ! is_callable( array( $store, 'get_zone_id_from_package' ) ) || ! is_callable( array( $store, 'get_methods' ) ) ) {
            self::row( $rows, 'rehearsal_shipping', 'skip', $label, __( 'No se puede consultar la configuración de zonas mediante la API disponible.', 'taxocommerce-system-check' ) );
            return array();
        }
        $zone = (int) $store->get_zone_id_from_package( array( 'destination'=>$destination ) );
        $methods = $store->get_methods( $zone, true );
        if ( ! is_array( $methods ) ) {
            self::row( $rows, 'rehearsal_shipping', 'review', $label, __( 'No se pudieron leer los métodos habilitados de la zona.', 'taxocommerce-system-check' ) );
            return array();
        }
        $quotes = array();
        $unquoted = array();
        foreach ( array_slice( $methods, 0, self::MAX_METHODS ) as $method ) {
            $id = sanitize_key( (string) ( $method->method_id ?? '' ) );
            $instance = absint( $method->instance_id ?? 0 );
            if ( '' === $id || ! $instance ) continue;
            // Only known native method settings are loaded; never read
            // a carrier's API credentials or execute calculate_shipping().
            $cost = null;
            $settings = array();
            if ( in_array( $id, array( 'flat_rate', 'free_shipping' ), true ) ) {
                $settings = (array) get_option( 'woocommerce_' . $id . '_' . $instance . '_settings', array() );
                $cost = self::native_shipping_cost( $id, $settings );
            }
            $shipping_tax = 0.0;
            if ( null !== $cost && $cost > 0 && 'yes' === get_option( 'woocommerce_calc_taxes', 'no' ) ) {
                if ( 'taxable' === ( $settings['tax_status'] ?? '' ) ) {
                    if ( ! class_exists( 'WC_Tax' ) || ! is_array( $line ) ) {
                        $cost = null;
                    } else {
                        $class = (string) get_option( 'woocommerce_shipping_tax_class', 'inherit' );
                        // Inheritance can depend on cart tax classes/exemptions.
                        // Without a taxable item, do not guess the shipping rate.
                        if ( 'inherit' === $class && 'taxable' !== $line['tax_status'] ) {
                            $shipping_tax = null;
                        } else {
                            $class = 'inherit' === $class ? $line['tax_class'] : ( 'standard' === $class ? '' : $class );
                            $rates = WC_Tax::find_shipping_rates( array_merge( self::tax_location( $destination ), array( 'tax_class'=>$class ) ) );
                            $shipping_tax = is_array( $rates ) ? self::tax_sum( $cost, $rates, false ) : null;
                        }
                        if ( null === $shipping_tax ) $cost = null;
                    }
                } elseif ( 'none' !== ( $settings['tax_status'] ?? '' ) ) {
                    $cost = null;
                }
            }
            if ( null === $cost ) {
                $unquoted[] = array( 'method'=>$id, 'instance_id'=>$instance );
                continue;
            }
            $gross = self::round_money( $cost + $shipping_tax );
            $quotes[] = array( 'method'=>$id, 'instance_id'=>$instance, 'shipping_net'=>self::round_money( $cost ),
                'shipping_tax'=>self::round_money( $shipping_tax ), 'shipping_gross'=>$gross,
                'estimated_total'=>is_array( $line ) ? self::round_money( $line['gross'] + $gross ) : null );
        }
        $partial = count( $methods ) > self::MAX_METHODS || ! empty( $unquoted );
        self::row( $rows, 'rehearsal_shipping', $methods && ! $partial && $quotes ? 'ok' : 'review', $label,
            ! $methods ? __( 'La zona del destino no tiene métodos de envío habilitados.', 'taxocommerce-system-check' )
                : __( 'Zona y métodos leídos de WooCommerce. Solo se estiman costes nativos fijos inequívocos; las fórmulas, condiciones y transportistas externos requieren checkout real.', 'taxocommerce-system-check' ),
            array( 'zone_id'=>$zone, 'enabled_methods'=>count( $methods ), 'estimated_methods'=>$quotes,
                'not_quoted'=>$unquoted, 'truncated'=>count( $methods ) > self::MAX_METHODS ) );
        return $quotes;
    }

    private static function payment( array &$rows ) {
        // Read only enabled flags, without gateway objects or payment calls.
        // Core identifiers are standard WooCommerce defaults, not merchant
        // configuration. Other IDs come from the administrator's ordering.
        $order = get_option( 'woocommerce_gateway_order', array() );
        $ids = array_slice( array_unique( array_merge( array( 'bacs', 'cheque', 'cod' ), array_keys( is_array( $order ) ? $order : array() ) ) ), 0, self::MAX_METHODS );
        $enabled = array();
        $methods = array();
        foreach ( $ids as $id ) {
            $id = (string) $id;
            if ( '' === $id || sanitize_key( $id ) !== $id ) continue;
            $settings = get_option( 'woocommerce_' . $id . '_settings', array() );
            if ( ! is_array( $settings ) || ! array_key_exists( 'enabled', $settings ) ) continue;
            $active = 'yes' === $settings['enabled'];
            if ( $active ) $enabled[] = $id;
            // Export only the administrator's public-facing title and flag.
            $methods[] = array( 'id'=>$id, 'title'=>substr( sanitize_text_field( (string) ( $settings['title'] ?? '' ) ), 0, 120 ), 'configured_enabled'=>$active );
        }
        self::row( $rows, 'rehearsal_payment', $enabled ? 'ok' : 'skip', __( 'Configuración de métodos de pago', 'taxocommerce-system-check' ),
            $enabled ? __( 'Indicadores de activación y títulos guardados. No verifica disponibilidad para el cliente, credenciales, autorización ni cobro.', 'taxocommerce-system-check' )
                : __( 'No se han encontrado métodos habilitados en el inventario parcial. Esto no demuestra que no haya pasarelas disponibles.', 'taxocommerce-system-check' ),
            array( 'configured_enabled_ids'=>$enabled, 'observed_methods'=>$methods, 'inventory_complete'=>false, 'payment_executed'=>false ) );
    }

    /** Optional, read-only integration with the tracking provider. */
    private static function measurement( array &$rows ) {
        $label = __( 'Preparación de la medición del embudo', 'taxocommerce-system-check' );
        if ( ! is_callable( array( 'TaxoCommerce_Insights_Ecommerce', 'readiness' ) ) ) {
            self::row( $rows, 'rehearsal_measurement', 'skip', $label, __( 'No se dispone de un adaptador de medición compatible. No se presupone que Analytics esté configurado.', 'taxocommerce-system-check' ) );
            return;
        }
        $state = TaxoCommerce_Insights_Ecommerce::readiness();
        if ( ! in_array( $state, array( 'ready', 'disabled', 'missing_tag', 'legacy_conflict', 'missing_woocommerce' ), true ) ) $state = 'unknown';
        $details = array(
            'ready'=>__( 'Insights declara preparada la configuración del seguimiento. No acredita que el navegador genere eventos ni que Google los reciba.', 'taxocommerce-system-check' ),
            'disabled'=>__( 'El seguimiento de comercio electrónico de Insights está desactivado. No se ha verificado si otro proveedor realiza la medición.', 'taxocommerce-system-check' ),
            'missing_tag'=>__( 'No hay una etiqueta GA4 activa asociada al seguimiento.', 'taxocommerce-system-check' ),
            'legacy_conflict'=>__( 'Insights detecta seguimiento antiguo activo; existe riesgo de duplicidad.', 'taxocommerce-system-check' ),
            'missing_woocommerce'=>__( 'El adaptador de medición no detecta WooCommerce.', 'taxocommerce-system-check' ),
            'unknown'=>__( 'El adaptador no permite acreditar la configuración actual.', 'taxocommerce-system-check' ),
        );
        self::row( $rows, 'rehearsal_measurement', 'ready' === $state ? 'ok' : ( 'disabled' === $state ? 'not_configured' : 'review' ), $label, $details[$state],
            array( 'adapter'=>'insights', 'readiness'=>$state, 'event_delivery_verified'=>false ) );
    }

    public static function collect( $product_id, array $input ) {
        $id = absint( $product_id );
        $quantity = max( 1, min( self::MAX_QUANTITY, absint( $input['quantity'] ?? 1 ) ) );
        $destination = self::location( $input );
        $rows = array();
        $quotes = array();
        $line = null;
        // Guard the entire local diagnostic, including preflight, in this
        // request only. Do not suppress analytics or writes globally.
        add_filter( 'pre_http_request', array( __CLASS__, 'block_http' ), PHP_INT_MAX );
        try {
            $report = TaxoCommerce_System_Check_Checkout::collect( $id );
            $base_rows = $report['rows'];
            $rows = array_values( array_filter( $base_rows, static function ( $row ) { return 0 !== strpos( $row['id'], 'runtime_' ); } ) );
            if ( ! function_exists( 'wc_get_product' ) || ! class_exists( 'WC_Countries' ) ) {
                self::row( $rows, 'rehearsal_ready', 'skip', __( 'Ensayo local', 'taxocommerce-system-check' ), __( 'WooCommerce o las API de países no están disponibles.', 'taxocommerce-system-check' ) );
            } else {
                $countries = new WC_Countries();
                $allowed = $countries->get_allowed_countries();
                $shipping = $countries->get_shipping_countries();
                $post = $id ? get_post( $id ) : null;
                $product = $post && 'product' === $post->post_type && 'publish' === $post->post_status && '' === (string) $post->post_password ? wc_get_product( $id ) : null;
                $virtual = $product && (bool) $product->get_virtual( 'edit' );
                $country_ok = isset( $allowed[$destination['country']] );
                $states = $country_ok ? $countries->get_states( $destination['country'] ) : array();
                $destination['state'] = self::normalize_state( $destination['state'], $states );
                $billing = $country_ok ? (array) $countries->get_address_fields( $destination['country'], 'billing_' ) : array();
                $delivery = $country_ok && ! $virtual ? (array) $countries->get_address_fields( $destination['country'], 'shipping_' ) : array();
                $required = static function ( $field ) use ( $billing, $delivery ) {
                    return ! empty( $billing['billing_' . $field]['required'] ) || ! empty( $delivery['shipping_' . $field]['required'] );
                };
                $state_present = '' !== $destination['state'];
                $state_ok = ( ! $state_present && ! $required( 'state' ) )
                    || ( $state_present && ( ! is_array( $states ) || ! $states || isset( $states[$destination['state']] ) ) );
                $postal_ok = ! $required( 'postcode' ) || '' !== $destination['postcode'];
                $city_ok = ! $required( 'city' ) || '' !== $destination['city'];
                $valid_destination = $country_ok && $state_ok && $postal_ok && $city_ok;
                // Only canonical region codes are exported. Free text is used
                // transiently for calculation, not retained as address data.
                $region_code = is_array( $states ) && isset( $states[$destination['state']] ) ? $destination['state'] : '';
                self::row( $rows, 'rehearsal_destination', $valid_destination ? 'ok' : 'review', __( 'Destino de prueba', 'taxocommerce-system-check' ),
                    $virtual ? __( 'Producto virtual: solo se comprueban los requisitos geográficos de facturación. No se valida una dirección postal real.', 'taxocommerce-system-check' )
                        : __( 'Se comprueban los campos geográficos de facturación y envío. No se valida una dirección postal real.', 'taxocommerce-system-check' ),
                    array( 'country'=>$destination['country'], 'state'=>$region_code, 'country_allowed'=>$country_ok,
                        'shipping_required'=>! $virtual, 'state_valid'=>$state_ok, 'state_required'=>$required( 'state' ),
                        'postcode_present'=>'' !== $destination['postcode'], 'postcode_required'=>$required( 'postcode' ),
                        'city_present'=>'' !== $destination['city'], 'city_required'=>$required( 'city' ) ) );
                if ( ! $product || 'simple' !== $product->get_type() ) {
                    self::row( $rows, 'rehearsal_quantity', 'skip', __( 'Cantidad y stock', 'taxocommerce-system-check' ), __( 'Selecciona un producto simple publicado. No se presupone una variación.', 'taxocommerce-system-check' ) );
                } else {
                    $manage = 'yes' === get_option( 'woocommerce_manage_stock', 'yes' ) && (bool) $product->get_manage_stock( 'edit' );
                    $stock = self::money( $product->get_stock_quantity( 'edit' ) );
                    $backorders = in_array( $product->get_backorders( 'edit' ), array( 'yes', 'notify' ), true );
                    $stock_ok = in_array( $product->get_stock_status( 'edit' ), array( 'instock', 'onbackorder' ), true )
                        && ( ! $product->get_sold_individually( 'edit' ) || 1 === $quantity )
                        && ( ! $manage || $backorders || ( null !== $stock && $stock >= $quantity ) );
                    self::row( $rows, 'rehearsal_quantity', $stock_ok ? 'ok' : 'review', __( 'Cantidad y stock', 'taxocommerce-system-check' ),
                        __( 'Cantidad contrastada con el stock y las restricciones almacenadas. No reserva unidades ni comprueba reservas concurrentes o filtros de compra.', 'taxocommerce-system-check' ),
                        array( 'quantity'=>$quantity, 'stock_managed'=>$manage, 'stock_quantity'=>$manage ? $stock : null, 'backorders_allowed'=>$backorders ) );
                    if ( $valid_destination ) {
                        $line = self::line( $product, $quantity, $destination );
                        $currency = (string) get_option( 'woocommerce_currency', '' );
                        $currency = preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '';
                        self::row( $rows, 'rehearsal_amount', is_array( $line ) && '' !== $currency && 0 !== $line['rates_matched'] ? 'ok' : 'review', __( 'Subtotal e impuestos estimados', 'taxocommerce-system-check' ),
                            __( 'Estimación de una línea con el precio almacenado y las reglas fiscales nativas. Sin cupones, descuentos dinámicos, recargos ni exenciones de cliente. Cero tasas coincidentes requiere revisión, no implica error fiscal.', 'taxocommerce-system-check' ),
                            array( 'currency'=>$currency, 'amount'=>$line ) );
                        $virtual = (bool) $product->get_virtual( 'edit' );
                        if ( ! $virtual && ( 'disabled' === get_option( 'woocommerce_ship_to_countries', '' ) || ! isset( $shipping[$destination['country']] ) ) ) {
                            self::row( $rows, 'rehearsal_shipping', 'review', __( 'Zona, métodos y estimación de portes', 'taxocommerce-system-check' ), __( 'El destino no está habilitado para envío.', 'taxocommerce-system-check' ) );
                        } else {
                            $quotes = self::shipping( $rows, $product, $destination, $line );
                        }
                    } else {
                        self::row( $rows, 'rehearsal_amount', 'skip', __( 'Subtotal e impuestos estimados', 'taxocommerce-system-check' ), __( 'Completa un destino ficticio válido para calcular importes.', 'taxocommerce-system-check' ) );
                        self::row( $rows, 'rehearsal_shipping', $virtual ? 'na' : 'skip', __( 'Zona, métodos y estimación de portes', 'taxocommerce-system-check' ),
                            $virtual ? __( 'Producto virtual: no requiere envío.', 'taxocommerce-system-check' ) : __( 'Completa el destino antes de comprobar la zona y los métodos de envío.', 'taxocommerce-system-check' ) );
                    }
                }
                self::payment( $rows );
            }
            self::measurement( $rows );
            foreach ( $base_rows as $row ) {
                if ( 0 === strpos( $row['id'], 'runtime_' ) ) $rows[] = $row;
            }
        } catch ( Throwable $error ) {
            // Do not export arbitrary exception messages from integrations.
            $report = isset( $report ) && is_array( $report ) ? $report : array( 'schema'=>2, 'version'=>TAXOCOMMERCE_SYSTEM_CHECK_VERSION,
                'site_host'=>(string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
                'generated_at'=>gmdate( 'c' ), 'environment'=>function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'unknown', 'product_id'=>$id );
            $rows = isset( $base_rows ) ? $base_rows : array();
            self::row( $rows, 'rehearsal_error', 'review', __( 'Ensayo local', 'taxocommerce-system-check' ), __( 'No se pudo completar la lectura o el cálculo local. No se ejecutó el checkout.', 'taxocommerce-system-check' ) );
            $quotes = array();
            $line = null;
        } finally {
            remove_filter( 'pre_http_request', array( __CLASS__, 'block_http' ), PHP_INT_MAX );
        }
        $totals = array( 'ok'=>0, 'review'=>0, 'skip'=>0, 'na'=>0, 'not_configured'=>0 );
        foreach ( $rows as $row ) ++$totals[$row['status']];
        $report['mode'] = 'local_rehearsal';
        $report['rows'] = $rows;
        $report['totals'] = $totals;
        $report['quantity'] = $quantity;
        // Export only country/state, not full address or arbitrary input.
        $report['destination'] = array( 'country'=>$destination['country'], 'state'=>$region_code ?? '' );
        $report['estimate'] = array( 'line'=>$line, 'shipping_options'=>$quotes, 'is_final_checkout_total'=>false );
        $report['purchase_executed'] = false;
        $report['analytics_events_sent'] = false;
        $report['runtime_verified'] = false;
        return $report;
    }
}
