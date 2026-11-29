<?php
/**
 * Initial checkout diagnostic: read-only, bounded local configuration checks.
 * No HTTP, customer session, cart, payment, order or analytics event actions.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Checkout {
    const RUN = 'taxocommerce_system_check_checkout_run';
    const DOWNLOAD = 'taxocommerce_system_check_checkout_json';

    public static function boot() {
        add_action( 'admin_post_' . self::RUN, array( __CLASS__, 'run' ) );
        add_action( 'admin_post_' . self::DOWNLOAD, array( __CLASS__, 'download' ) );
    }

    private static function row( array &$rows, $id, $status, $label, $detail, array $evidence = array() ) {
        $rows[] = array( 'id'=>$id, 'status'=>$status, 'label'=>$label, 'detail'=>$detail, 'evidence'=>$evidence );
    }

    private static function page( array &$rows, $name, $label ) {
        $id = (int) wc_get_page_id( $name );
        $page = $id > 0 ? get_post( $id ) : null;
        $usable = $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === (string) $page->post_password;
        $native = $usable && ( has_block( 'woocommerce/' . $name, $page ) || has_shortcode( $page->post_content, 'woocommerce_' . $name ) );
        self::row( $rows, $name . '_page', $native ? 'ok' : 'review', $label,
            ! $usable ? __( 'No hay una página pública y publicada configurada.', 'taxocommerce-system-check' )
                : ( $native ? __( 'Página publicada con bloque o shortcode nativo. No se ha abierto en un navegador.', 'taxocommerce-system-check' )
                    : __( 'Página publicada sin contenido nativo detectable; revisa si utiliza una plantilla personalizada.', 'taxocommerce-system-check' ) ),
            array( 'page_id'=>max( 0, $id ), 'published_public'=>(bool) $usable, 'native_content'=>(bool) $native ) );
        return $usable ? $id : 0;
    }

    private static function product( array &$rows, $id, $shipping ) {
        $label = __( 'Producto seleccionado', 'taxocommerce-system-check' );
        if ( ! $id ) {
            self::row( $rows, 'product', 'skip', $label, __( 'Introduce el ID de un producto para comprobar su configuración.', 'taxocommerce-system-check' ) );
            return;
        }
        try {
            $post = get_post( $id );
            if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
                self::row( $rows, 'product', 'review', $label, __( 'El ID no corresponde a un producto público y publicado.', 'taxocommerce-system-check' ), array( 'product_id'=>$id ) );
                return;
            }
            $product = wc_get_product( $id );
            if ( ! $product ) {
                self::row( $rows, 'product', 'review', $label, __( 'No se pudo leer el producto con la API local.', 'taxocommerce-system-check' ), array( 'product_id'=>$id ) );
                return;
            }
            $type = sanitize_key( $product->get_type() );
            $stock = sanitize_key( $product->get_stock_status( 'edit' ) );
            $price = $product->get_price( 'edit' );
            $virtual = (bool) $product->get_virtual( 'edit' );
            $valid_price = is_numeric( $price ) && is_finite( (float) $price ) && (float) $price >= 0;
            $ready = 'simple' === $type && $valid_price && in_array( $stock, array( 'instock', 'onbackorder' ), true ) && ( $virtual || 'disabled' !== $shipping );
            self::row( $rows, 'product', $ready ? 'ok' : 'review', $label,
                $ready ? __( 'Producto simple con precio y stock configurados. No se ha añadido al carrito.', 'taxocommerce-system-check' )
                    : __( 'Revisar tipo, precio, stock o envío. Un producto variable necesita seleccionar una variación en la prueba real.', 'taxocommerce-system-check' ),
                array( 'product_id'=>$id, 'type'=>$type, 'stock_status'=>$stock, 'price_valid'=>$valid_price, 'virtual'=>$virtual,
                    'downloadable'=>is_callable( array( $product, 'get_downloadable' ) ) ? (bool) $product->get_downloadable( 'edit' ) : null ) );
            self::product_requirements( $rows, $product, $virtual );
        } catch ( Throwable $error ) {
            self::row( $rows, 'product', 'review', $label, __( 'No se pudo completar la lectura local del producto.', 'taxocommerce-system-check' ), array( 'product_id'=>$id ) );
        }
    }

    /** Product-specific requirements: no assumption that a store sells goods. */
    private static function product_requirements( array &$rows, $product, $virtual ) {
        $label = __( 'Datos logísticos del producto', 'taxocommerce-system-check' );
        if ( $virtual ) {
            self::row( $rows, 'product_shipping_profile', 'na', $label, __( 'Producto virtual: peso, dimensiones y clase de envío no son necesarios.', 'taxocommerce-system-check' ) );
        } else {
            $dimensions = array();
            $missing = array();
            $invalid = array();
            foreach ( array( 'weight', 'length', 'width', 'height' ) as $field ) {
                $getter = 'get_' . $field;
                $raw = is_callable( array( $product, $getter ) ) ? $product->$getter( 'edit' ) : null;
                $value = is_numeric( $raw ) && is_finite( (float) $raw ) && (float) $raw > 0 ? (float) $raw : null;
                $dimensions[$field] = $value;
                if ( null === $value ) {
                    if ( '' === $raw || null === $raw || ( is_numeric( $raw ) && 0.0 === (float) $raw ) ) $missing[] = $field;
                    else $invalid[] = $field;
                }
            }
            $class_id = is_callable( array( $product, 'get_shipping_class_id' ) ) ? absint( $product->get_shipping_class_id( 'edit' ) ) : null;
            self::row( $rows, 'product_shipping_profile', $invalid ? 'review' : ( $missing ? 'skip' : 'ok' ), $label,
                $invalid ? __( 'Hay magnitudes no válidas en la ficha. Revisa los valores almacenados.', 'taxocommerce-system-check' )
                    : ( $missing ? __( 'Faltan magnitudes positivas. Solo son obligatorias si las exige el método de envío; no se acredita un error de compra.', 'taxocommerce-system-check' )
                        : __( 'Peso y dimensiones informados; no se ha verificado que un transportista acepte el paquete.', 'taxocommerce-system-check' ) ),
                array( 'dimensions'=>$dimensions, 'weight_unit'=>(string) get_option( 'woocommerce_weight_unit', '' ),
                    'dimension_unit'=>(string) get_option( 'woocommerce_dimension_unit', '' ), 'shipping_class_id'=>$class_id,
                    'missing'=>$missing, 'invalid'=>$invalid ) );
        }
        if ( is_callable( array( $product, 'get_downloadable' ) ) && $product->get_downloadable( 'edit' ) ) {
            $downloads = is_callable( array( $product, 'get_downloads' ) ) ? $product->get_downloads( 'edit' ) : null;
            $count = is_array( $downloads ) ? count( $downloads ) : null;
            self::row( $rows, 'product_downloads', $count ? 'ok' : 'review', __( 'Archivos descargables', 'taxocommerce-system-check' ),
                $count ? __( 'Hay archivos asociados. No se han abierto ni verificado permisos de descarga.', 'taxocommerce-system-check' )
                    : __( 'No se acreditan archivos registrados; comprueba si la entrega se realiza mediante otro sistema.', 'taxocommerce-system-check' ),
                array( 'files_configured'=>$count ) );
        }
    }

    public static function collect( $product_id = 0 ) {
        $rows = array();
        $product_id = absint( $product_id );
        $wc = function_exists( 'wc_get_page_id' ) && function_exists( 'wc_get_product' );
        self::row( $rows, 'woocommerce', $wc ? 'ok' : 'skip', __( 'WooCommerce', 'taxocommerce-system-check' ),
            $wc ? __( 'API local de productos y páginas disponible.', 'taxocommerce-system-check' ) : __( 'WooCommerce no está disponible.', 'taxocommerce-system-check' ) );
        if ( $wc ) {
            $cart = self::page( $rows, 'cart', __( 'Página de carrito', 'taxocommerce-system-check' ) );
            $checkout = self::page( $rows, 'checkout', __( 'Página de finalizar compra', 'taxocommerce-system-check' ) );
            self::row( $rows, 'distinct_pages', ! $cart || ! $checkout ? 'skip' : ( $cart !== $checkout ? 'ok' : 'review' ), __( 'Asignación de páginas', 'taxocommerce-system-check' ),
                __( 'Se comprueba que las páginas nativas están asignadas por separado.', 'taxocommerce-system-check' ), array( 'cart_id'=>$cart, 'checkout_id'=>$checkout ) );
            $https = 'https' === strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ) );
            self::row( $rows, 'https', $https ? 'ok' : 'review', __( 'HTTPS configurado', 'taxocommerce-system-check' ),
                __( 'Se comprueba la URL base, no el certificado ni la conexión real.', 'taxocommerce-system-check' ), array( 'https'=>$https ) );
            $currency = (string) get_option( 'woocommerce_currency', '' );
            $currency = preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '';
            self::row( $rows, 'currency', $currency ? 'ok' : 'review', __( 'Moneda configurada', 'taxocommerce-system-check' ),
                __( 'Se lee la moneda; no se calculan importes ni impuestos.', 'taxocommerce-system-check' ), array( 'currency'=>$currency ) );
            self::row( $rows, 'account_policy', 'ok', __( 'Política de acceso al checkout', 'taxocommerce-system-check' ),
                __( 'Configuración observada. No se ha autenticado ni creado una cuenta.', 'taxocommerce-system-check' ),
                array( 'guest_enabled'=>'yes' === get_option( 'woocommerce_enable_guest_checkout', 'no' ), 'signup_enabled'=>'yes' === get_option( 'woocommerce_enable_signup_and_login_from_checkout', 'no' ) ) );
            $selling = (string) get_option( 'woocommerce_allowed_countries', 'all' );
            $shipping = (string) get_option( 'woocommerce_ship_to_countries', '' );
            $selling = in_array( $selling, array( 'all', 'all_except', 'specific' ), true ) ? $selling : 'unknown';
            $shipping = in_array( $shipping, array( '', 'all', 'specific', 'disabled' ), true ) ? $shipping : 'unknown';
            $countries = count( (array) get_option( 'woocommerce_specific_allowed_countries', array() ) );
            $destinations = count( (array) get_option( 'woocommerce_specific_ship_to_countries', array() ) );
            $review = 'unknown' === $selling || 'unknown' === $shipping || ( 'specific' === $selling && ! $countries ) || ( 'specific' === $shipping && ! $destinations );
            self::row( $rows, 'market', $review ? 'review' : 'ok', __( 'Mercados y envío configurados', 'taxocommerce-system-check' ),
                __( 'Se leen los ajustes de la instalación; no se calculan zonas ni portes.', 'taxocommerce-system-check' ),
                array( 'selling_policy'=>$selling, 'shipping_policy'=>$shipping, 'specific_selling_countries'=>$countries, 'specific_shipping_countries'=>$destinations ) );
            self::product( $rows, $product_id, $shipping );
        }
        $runtime = array(
            'session'=>__( 'Visitar tienda y medir session_start', 'taxocommerce-system-check' ),
            'view'=>__( 'Abrir ficha y medir view_item', 'taxocommerce-system-check' ),
            'cart'=>__( 'Añadir al carrito y medir add_to_cart', 'taxocommerce-system-check' ),
            'checkout'=>__( 'Iniciar compra y medir begin_checkout', 'taxocommerce-system-check' ),
            'shipping'=>__( 'Calcular portes y medir add_shipping_info', 'taxocommerce-system-check' ),
            'payment'=>__( 'Seleccionar pago y medir add_payment_info', 'taxocommerce-system-check' ),
            'purchase'=>__( 'Finalizar pedido y medir purchase', 'taxocommerce-system-check' ),
            'isolation'=>__( 'Aislamiento de estadísticas de prueba', 'taxocommerce-system-check' ),
        );
        $product_rows = array_column( $rows, null, 'id' );
        $virtual = true === ( $product_rows['product']['evidence']['virtual'] ?? false );
        foreach ( $runtime as $id => $label ) {
            $na = 'shipping' === $id && $virtual;
            self::row( $rows, 'runtime_' . $id, $na ? 'na' : 'skip', $label, $na
                ? __( 'No aplicable al producto virtual seleccionado. No se ha ejecutado ningún evento.', 'taxocommerce-system-check' )
                : __( 'No ejecutado: requiere una prueba integral aislada. No se ha creado ninguna sesión, pedido ni evento comercial.', 'taxocommerce-system-check' ) );
        }
        $totals = array( 'ok'=>0, 'review'=>0, 'skip'=>0, 'na'=>0, 'not_configured'=>0 );
        foreach ( $rows as $row ) {
            ++$totals[$row['status']];
        }
        return array( 'schema'=>2, 'version'=>TAXOCOMMERCE_SYSTEM_CHECK_VERSION, 'mode'=>'configuration_preflight',
            'site_host'=>(string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ),
            'generated_at'=>gmdate( 'c' ), 'environment'=>function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'unknown',
            'product_id'=>$product_id, 'totals'=>$totals, 'rows'=>$rows, 'purchase_executed'=>false, 'analytics_events_sent'=>false );
    }

    private static function key( $mode = '' ) {
        return 'tcs_checkout_preflight_' . get_current_blog_id() . '_' . get_current_user_id() . ( $mode ? '_' . $mode : '' );
    }

    /** Keep two independent results; a run never overwrites the other mode. */
    public static function save_report( array $report ) {
        $mode = $report['mode'] ?? '';
        if ( ! in_array( $mode, array( 'configuration_preflight', 'local_rehearsal' ), true ) ) return false;
        return set_transient( self::key( $mode ), $report, HOUR_IN_SECONDS );
    }

    public static function saved_report( $mode ) {
        if ( ! in_array( $mode, array( 'configuration_preflight', 'local_rehearsal' ), true ) ) return null;
        $report = get_transient( self::key( $mode ) );
        if ( is_array( $report ) && $mode === ( $report['mode'] ?? '' ) ) return $report;
        // Read the previous version's single slot, but never mislabel it.
        $legacy = get_transient( self::key() );
        return is_array( $legacy ) && $mode === ( $legacy['mode'] ?? '' ) ? $legacy : null;
    }

    private static function latest_report() {
        $preflight = self::saved_report( 'configuration_preflight' );
        $rehearsal = self::saved_report( 'local_rehearsal' );
        if ( ! $preflight ) return $rehearsal;
        if ( ! $rehearsal ) return $preflight;
        return strcmp( (string) $preflight['generated_at'], (string) $rehearsal['generated_at'] ) > 0 ? $preflight : $rehearsal;
    }

    public static function run() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
        }
        check_admin_referer( self::RUN );
        $id = isset( $_POST['product_id'] ) && is_scalar( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
        $example = isset( $_POST['example_product'] ) && is_scalar( $_POST['example_product'] ) ? absint( wp_unslash( $_POST['example_product'] ) ) : 0;
        if ( $example ) $id = $example;
        $mode = isset( $_POST['mode'] ) && is_scalar( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : 'preflight';
        if ( 'rehearsal' === $mode ) {
            if ( ! class_exists( 'TaxoCommerce_System_Check_Checkout_Rehearsal', false ) ) {
                wp_die( esc_html__( 'El motor de ensayo local no está disponible.', 'taxocommerce-system-check' ) );
            }
            $input = array();
            foreach ( array( 'quantity', 'country', 'state', 'postcode', 'city' ) as $field ) {
                $input[$field] = isset( $_POST[$field] ) && is_scalar( $_POST[$field] ) ? sanitize_text_field( wp_unslash( $_POST[$field] ) ) : '';
            }
            $report = TaxoCommerce_System_Check_Checkout_Rehearsal::collect( $id, $input );
        } else {
            $report = self::collect( $id );
        }
        self::save_report( $report );
        wp_safe_redirect( taxocommerce_system_check_tab_url( 'checkout' ) );
        exit;
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
        }
        check_admin_referer( self::DOWNLOAD );
        $mode = isset( $_POST['report_mode'] ) && is_scalar( $_POST['report_mode'] ) ? sanitize_key( wp_unslash( $_POST['report_mode'] ) ) : '';
        $report = '' === $mode ? self::latest_report() : self::saved_report( $mode );
        if ( ! is_array( $report ) || ! in_array( $report['mode'] ?? '', array( 'configuration_preflight', 'local_rehearsal' ), true ) ) {
            wp_die( esc_html__( 'No hay diagnóstico guardado. Ejecuta primero la comprobación.', 'taxocommerce-system-check' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        $filename = 'local_rehearsal' === $report['mode'] ? 'taxocommerce-checkout-rehearsal.json' : 'taxocommerce-checkout-preflight.json';
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Explicit JSON download.
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
        }
        $report = self::latest_report();
        $rehearsal = self::saved_report( 'local_rehearsal' );
        echo '<div class="wrap tcc-family-screen"><h2>' . esc_html__( 'Simulador de compra', 'taxocommerce-system-check' ) . '</h2>';
        echo '<p>' . esc_html__( 'Diagnóstico de configuración y ensayo local de cesta. No se inicia un checkout real ni se emiten eventos analíticos. Los importes son estimaciones, no precios finales de compra.', 'taxocommerce-system-check' ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::RUN ) . '">';
        wp_nonce_field( self::RUN );
        echo '<label for="tcs_checkout_product">' . esc_html__( 'ID de producto (opcional)', 'taxocommerce-system-check' ) . '</label> ';
        echo '<input id="tcs_checkout_product" type="number" min="1" name="product_id" value="' . esc_attr( ! empty( $report['product_id'] ) ? (string) $report['product_id'] : '' ) . '">';
        if ( function_exists( 'wc_get_products' ) ) {
            // Bounded convenience selector: no full catalogue load. The ID
            // field still permits any published product selected by the admin.
            try {
                $products = wc_get_products( array( 'status'=>'publish', 'type'=>'simple', 'limit'=>20, 'orderby'=>'date', 'order'=>'DESC', 'return'=>'objects' ) );
                echo '<p><label for="tcs_checkout_example">' . esc_html__( 'Productos simples recientes (opcional)', 'taxocommerce-system-check' ) . '</label> ';
                echo '<select id="tcs_checkout_example" name="example_product"><option value="0">' . esc_html__( 'Usar el ID introducido', 'taxocommerce-system-check' ) . '</option>';
                foreach ( is_array( $products ) ? $products : array() as $product ) {
                    echo '<option value="' . esc_attr( (string) $product->get_id() ) . '">' . esc_html( $product->get_name( 'edit' ) . ' (#' . $product->get_id() . ')' ) . '</option>';
                }
                echo '</select></p>';
            } catch ( Throwable $error ) {
                echo '<p>' . esc_html__( 'Selector no disponible; introduce un ID de producto.', 'taxocommerce-system-check' ) . '</p>';
            }
        }
        echo '<p><button class="button button-secondary" type="submit" name="mode" value="preflight">' . esc_html__( 'Ejecutar diagnóstico', 'taxocommerce-system-check' ) . '</button></p>';
        if ( class_exists( 'TaxoCommerce_System_Check_Checkout_Rehearsal', false ) ) {
            $defaults = TaxoCommerce_System_Check_Checkout_Rehearsal::defaults();
            $destination = is_array( $rehearsal['destination'] ?? null ) ? $rehearsal['destination'] : array();
            echo '<h3>' . esc_html__( 'Ensayo local de cesta', 'taxocommerce-system-check' ) . '</h3>';
            echo '<p>' . esc_html__( 'Selecciona un producto simple e indica cantidad y un destino ficticio (sin nombre, correo ni dirección personal). No se crea un carrito real.', 'taxocommerce-system-check' ) . '</p>';
            echo '<p><label for="tcs_quantity">' . esc_html__( 'Cantidad (1 a 10)', 'taxocommerce-system-check' ) . '</label> <input id="tcs_quantity" type="number" name="quantity" min="1" max="10" value="' . esc_attr( (string) ( $rehearsal['quantity'] ?? 1 ) ) . '"></p>';
            $choices = TaxoCommerce_System_Check_Checkout_Rehearsal::destination_choices();
            $country = (string) ( $destination['country'] ?? $defaults['country'] );
            if ( $choices && ! isset( $choices[$country] ) ) {
                $country = count( $choices ) === 1 ? (string) key( $choices ) : '';
            }
            $states = $choices[$country]['states'] ?? array();
            $state = TaxoCommerce_System_Check_Checkout_Rehearsal::normalize_state( $destination['state'] ?? $defaults['state'], $states );
            echo '<p><label for="tcs_country">' . esc_html__( 'País', 'taxocommerce-system-check' ) . '</label> ';
            if ( $choices ) {
                echo '<select name="country" id="tcs_country"><option value="">' . esc_html__( 'Seleccionar país', 'taxocommerce-system-check' ) . '</option>';
                foreach ( $choices as $code => $choice ) {
                    echo '<option value="' . esc_attr( $code ) . '" data-states="' . esc_attr( wp_json_encode( $choice['states'] ) ) . '"' . selected( $country, $code, false ) . '>' . esc_html( $choice['name'] ) . '</option>';
                }
                echo '</select>';
                // Footer script is restricted to this administrator screen.
                if ( is_readable( TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'assets/checkout-destination.js' ) ) {
                    wp_enqueue_script( 'taxocommerce-system-check-destination', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/checkout-destination.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
                }
            } else {
                echo '<input type="text" name="country" id="tcs_country" maxlength="2" value="' . esc_attr( $country ) . '">';
            }
            echo '</p><p><label for="tcs_state">' . esc_html__( 'Provincia o estado', 'taxocommerce-system-check' ) . '</label> ';
            // Progressive enhancement: without JS the validated code or name
            // can still be entered. Never use a stale province for another country.
            echo '<input type="text" name="state" id="tcs_state" maxlength="80" data-empty-label="' . esc_attr__( 'Seleccionar provincia o estado', 'taxocommerce-system-check' ) . '" value="' . esc_attr( $state ) . '"></p>';
            foreach ( array( 'postcode'=>__( 'Código postal ficticio', 'taxocommerce-system-check' ), 'city'=>__( 'Localidad de prueba', 'taxocommerce-system-check' ) ) as $field => $label ) {
                echo '<p><label for="tcs_' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label> <input id="tcs_' . esc_attr( $field ) . '" type="text" name="' . esc_attr( $field ) . '" maxlength="80" value=""></p>';
            }
            echo '<p><button class="button button-primary" type="submit" name="mode" value="rehearsal">' . esc_html__( 'Ensayar cesta local', 'taxocommerce-system-check' ) . '</button></p>';
        }
        echo '</form>';
        foreach ( array( 'configuration_preflight', 'local_rehearsal' ) as $mode ) {
            $saved = self::saved_report( $mode );
            if ( $saved ) self::render_report( $saved, ( $report['mode'] ?? '' ) === $mode );
        }
        echo '</div>';
    }

    private static function render_report( array $report, $open ) {
        $title = 'local_rehearsal' === $report['mode'] ? __( 'Resultado del ensayo local de cesta', 'taxocommerce-system-check' ) : __( 'Resultado del diagnóstico de configuración', 'taxocommerce-system-check' );
        $labels = array( 'ok'=>__( 'Correcto', 'taxocommerce-system-check' ), 'review'=>__( 'Revisar', 'taxocommerce-system-check' ),
            'skip'=>__( 'No ejecutado', 'taxocommerce-system-check' ), 'na'=>__( 'No aplicable', 'taxocommerce-system-check' ),
            'not_configured'=>__( 'No configurado', 'taxocommerce-system-check' ) );
        echo '<details' . ( $open ? ' open' : '' ) . ' style="margin:16px 0"><summary><strong>' . esc_html( $title ) . '</strong> · ' . esc_html( (string) $report['generated_at'] ) . '</summary>';
        echo '<p>' . esc_html( (string) ( $report['site_host'] ?? '' ) ) . ' · ' . esc_html( (string) $report['environment'] ) . ' · #' . esc_html( (string) $report['product_id'] ) . '</p>';
        foreach ( $labels as $status => $label ) {
            echo '<span style="display:inline-block;margin-right:18px"><strong>' . esc_html( (string) ( $report['totals'][$status] ?? 0 ) ) . '</strong> ' . esc_html( $label ) . '</span>';
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Comprobación', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Estado', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Resultado y evidencia', 'taxocommerce-system-check' ) . '</th></tr></thead><tbody>';
        foreach ( $report['rows'] as $row ) {
            echo '<tr><td>' . esc_html( $row['label'] ) . '</td><td><strong>' . esc_html( $labels[$row['status']] ?? $row['status'] ) . '</strong></td><td>' . esc_html( $row['detail'] );
            if ( ! empty( $row['evidence'] ) ) echo '<p><code>' . esc_html( wp_json_encode( $row['evidence'], JSON_UNESCAPED_UNICODE ) ) . '</code></p>';
            echo '</td></tr>';
        }
        echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::DOWNLOAD ) . '">';
        echo '<input type="hidden" name="report_mode" value="' . esc_attr( $report['mode'] ) . '">';
        wp_nonce_field( self::DOWNLOAD );
        submit_button( __( 'Descargar diagnóstico JSON', 'taxocommerce-system-check' ), 'secondary' );
        echo '</form></details>';
    }
}
