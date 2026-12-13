<?php
/**
 * Native WooCommerce product fields, private storefront and administration.
 *
 * @package TaxoCommerceBookingsPro
 */
defined( 'ABSPATH' ) || exit;

final class TCBP_App {
    const CAP = 'manage_woocommerce';
    const SLUG = 'taxocommerce-bookings-pro';

    public static function boot() {
        if ( ! class_exists( 'WooCommerce' ) ) {
            add_action( 'admin_notices', array( __CLASS__, 'missing_wc' ) );
            return;
        }
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 50 );
        add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'product_fields' ) );
        add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
        add_filter( 'woocommerce_is_purchasable', array( __CLASS__, 'pilot_not_purchasable' ), 10, 2 );
        add_shortcode( 'taxocommerce_bookings_pro', array( __CLASS__, 'shortcode' ) );
        add_action( 'template_redirect', array( __CLASS__, 'protect_page' ) );
        add_action( 'admin_post_tcbp_save', array( __CLASS__, 'save_settings' ) );
        add_action( 'admin_post_tcbp_seed', array( __CLASS__, 'seed' ) );
        add_action( 'admin_post_tcbp_reserve', array( __CLASS__, 'reserve' ) );
        add_action( 'admin_post_tcbp_cancel', array( __CLASS__, 'cancel' ) );
        add_action( 'admin_post_tcbp_report', array( __CLASS__, 'export_report' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( TAXOCOMMERCE_BOOKINGS_PRO_PATH . self::SLUG . '.php' ), array( __CLASS__, 'links' ) );
    }

    public static function missing_wc() {
        if ( current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'TaxoCommerce Bookings Pro requires WooCommerce.', 'taxocommerce-bookings-pro' ) . '</p></div>';
        }
    }

    public static function allowed() {
        if ( ! is_user_logged_in() ) {
            return false;
        }
        $settings = TCBP_Schedule::settings();
        $ids = array_map( 'absint', explode( ',', $settings['testers'] ) );
        return current_user_can( self::CAP ) || in_array( get_current_user_id(), $ids, true );
    }

    public static function links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( self::url( 'availability' ) ) . '">' . esc_html__( 'Settings', 'taxocommerce-bookings-pro' ) . '</a>' );
        return $links;
    }

    public static function menu() {
        $label = __( 'Bookings Pro', 'taxocommerce-bookings-pro' );
        if ( function_exists( 'taxocommerce_core' ) || defined( 'TAXOCOMMERCE_CORE_VERSION' ) ) {
            add_submenu_page( 'taxocommerce-core', $label, $label, self::CAP, self::SLUG, array( __CLASS__, 'render' ) );
        } else {
            add_menu_page( $label, $label, self::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-calendar-alt', 55 );
        }
    }

    private static function url( $tab = 'agenda', $extra = array() ) {
        return add_query_arg( array_merge( array( 'page' => self::SLUG, 'tab' => $tab ), $extra ), admin_url( 'admin.php' ) );
    }

    private static function admin_guard( $nonce ) {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-bookings-pro' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( $nonce );
    }

    private static function redirect( $tab, $status ) {
        wp_safe_redirect( self::url( $tab, array( 'tcbp_result' => $status ) ) );
        exit;
    }

    public static function product_fields() {
        global $product_object;
        if ( ! $product_object || ! $product_object->is_type( 'simple' ) ) {
            return;
        }
        echo '<div class="options_group show_if_simple"><p class="form-field"><strong>' . esc_html__( 'Bookings Pro — private pilot', 'taxocommerce-bookings-pro' ) . '</strong></p>';
        wp_nonce_field( 'tcbp_product', 'tcbp_product_nonce' );
        woocommerce_wp_checkbox( array( 'id' => '_tcbp_enabled', 'label' => __( 'Reservable service', 'taxocommerce-bookings-pro' ), 'description' => __( 'Only private virtual simple products can be booked in this pilot.', 'taxocommerce-bookings-pro' ), 'value' => $product_object->get_meta( '_tcbp_enabled' ) ) );
        foreach ( array( '_tcbp_duration' => array( __( 'Duration (minutes)', 'taxocommerce-bookings-pro' ), 60, 5, 720 ), '_tcbp_pre' => array( __( 'Preparation before (minutes)', 'taxocommerce-bookings-pro' ), 0, 0, 180 ), '_tcbp_post' => array( __( 'Travel / cleanup after (minutes)', 'taxocommerce-bookings-pro' ), 0, 0, 180 ) ) as $id => $field ) {
            $value = $product_object->get_meta( $id );
            woocommerce_wp_text_input( array( 'id' => $id, 'label' => $field[0], 'type' => 'number', 'value' => '' === $value ? $field[1] : $value, 'custom_attributes' => array( 'min' => $field[2], 'max' => $field[3], 'step' => 5 ) ) );
        }
        echo '</div>';
    }

    public static function save_product( $product ) {
        if ( ! current_user_can( 'edit_post', $product->get_id() ) || ! isset( $_POST['tcbp_product_nonce'] ) || ! is_string( $_POST['tcbp_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tcbp_product_nonce'] ) ), 'tcbp_product' ) ) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Own nonce verified above.
        $enabled = isset( $_POST['_tcbp_enabled'] ) && is_string( $_POST['_tcbp_enabled'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['_tcbp_enabled'] ) );
        if ( ! $enabled ) {
            $product->delete_meta_data( '_tcbp_enabled' );
            return;
        }
        if ( ! $product->is_type( 'simple' ) || ! $product->is_virtual() || 'private' !== $product->get_status() ) {
            WC_Admin_Meta_Boxes::add_error( __( 'Bookings Pro requires a private virtual simple product during the pilot.', 'taxocommerce-bookings-pro' ) );
            $product->delete_meta_data( '_tcbp_enabled' );
            return;
        }
        $values = array();
        foreach ( array( '_tcbp_duration' => array( 5, 720 ), '_tcbp_pre' => array( 0, 180 ), '_tcbp_post' => array( 0, 180 ) ) as $id => $limit ) {
            $raw = isset( $_POST[$id] ) && is_string( $_POST[$id] ) ? sanitize_text_field( wp_unslash( $_POST[$id] ) ) : '';
            $values[$id] = TCBP_Schedule::number( $raw, $limit[0], $limit[1], 5 );
            if ( null === $values[$id] ) {
                WC_Admin_Meta_Boxes::add_error( __( 'Enter valid five-minute multiples for service duration and buffers.', 'taxocommerce-bookings-pro' ) );
                return;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        foreach ( $values as $id => $value ) {
            $product->update_meta_data( $id, $value );
        }
        $product->update_meta_data( '_tcbp_enabled', 'yes' );
    }

    public static function pilot_not_purchasable( $purchasable, $product ) {
        // Only plugin-marked services are blocked from real checkout.
        // Also block demo products if someone manually changes their visibility.
        if ( 'yes' === $product->get_meta( '_tcbp_demo' ) || ( 'private' === $product->get_status() && 'yes' === $product->get_meta( '_tcbp_enabled' ) ) ) {
            return false;
        }
        return $purchasable;
    }

    public static function save_settings() {
        self::admin_guard( 'tcbp_save' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Own nonce verified above.
        $input = isset( $_POST['tcbp_settings'] ) && is_array( $_POST['tcbp_settings'] ) ? map_deep( wp_unslash( $_POST['tcbp_settings'] ), 'sanitize_textarea_field' ) : array();
        $clean = TCBP_Schedule::validate( $input, wp_timezone() );
        if ( ! $clean ) {
            self::redirect( 'availability', 'invalid' );
        }
        update_option( TCBP_Schedule::OPTION, $clean, false );
        TCBP_Store::log( 'settings_saved' );
        self::redirect( 'availability', 'saved' );
    }

    public static function seed() {
        self::admin_guard( 'tcbp_seed' );
        if ( ! current_user_can( 'edit_products' ) || ! current_user_can( 'publish_products' ) || ! current_user_can( 'edit_pages' ) || ! current_user_can( 'publish_pages' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-bookings-pro' ), '', array( 'response' => 403 ) );
        }
        $examples = array(
            array( 'consultation', __( 'Pilot — Initial consultation', 'taxocommerce-bookings-pro' ), 0, 15, 0 ),
            array( 'diagnosis', __( 'Pilot — Technical diagnosis', 'taxocommerce-bookings-pro' ), 20, 45, 30 ),
            array( 'tap', __( 'Pilot — Tap installation', 'taxocommerce-bookings-pro' ), 50, 60, 30 ),
            array( 'basin', __( 'Pilot — Basin installation', 'taxocommerce-bookings-pro' ), 90, 120, 30 ),
            array( 'shower', __( 'Pilot — Shower installation', 'taxocommerce-bookings-pro' ), 200, 180, 30 ),
        );
        try {
            foreach ( $examples as $example ) {
                $sku = 'tcbp-pilot-' . $example[0];
                $existing = wc_get_product_id_by_sku( $sku );
                if ( $existing ) {
                    $product = wc_get_product( $existing );
                    if ( ! $product || 'yes' !== $product->get_meta( '_tcbp_demo' ) || 'private' !== $product->get_status() ) {
                        self::redirect( 'services', 'seed_conflict' );
                    }
                    continue;
                }
                $product = new WC_Product_Simple();
                $product->set_name( $example[1] );
                $product->set_sku( $sku );
                $product->set_virtual( true );
                $product->set_status( 'private' );
                $product->set_catalog_visibility( 'hidden' );
                $product->set_regular_price( (string) $example[2] );
                $product->set_price( (string) $example[2] );
                $product->set_description( __( 'Fictional test service. No real purchase, charge or appointment.', 'taxocommerce-bookings-pro' ) );
                $product->update_meta_data( '_tcbp_demo', 'yes' );
                $product->update_meta_data( '_tcbp_enabled', 'yes' );
                $product->update_meta_data( '_tcbp_duration', $example[3] );
                $product->update_meta_data( '_tcbp_pre', 0 );
                $product->update_meta_data( '_tcbp_post', $example[4] );
                if ( ! $product->save() ) {
                    throw new RuntimeException( 'pilot_product_save' );
                }
            }
            $page = absint( get_option( 'tcbp_pilot_page', 0 ) );
            if ( ! $page || 'private' !== get_post_status( $page ) ) {
                $page = wp_insert_post( array(
                    'post_type' => 'page',
                    'post_status' => 'private',
                    'post_title' => __( 'Bookings Pro — private pilot', 'taxocommerce-bookings-pro' ),
                    'post_content' => '[taxocommerce_bookings_pro]',
                ), true );
                if ( is_wp_error( $page ) || ! $page ) {
                    throw new RuntimeException( 'pilot_page_save' );
                }
                update_option( 'tcbp_pilot_page', $page, false );
            }
        } catch ( Exception $exception ) {
            TCBP_Store::log( 'pilot_creation_failed' );
            self::redirect( 'services', 'failed' );
        }
        TCBP_Store::log( 'pilot_created' );
        self::redirect( 'services', 'seeded' );
    }

    public static function protect_page() {
        if ( is_singular() ) {
            $post = get_queried_object();
            if ( $post instanceof WP_Post && ( (int) $post->ID === (int) get_option( 'tcbp_pilot_page', 0 ) || has_shortcode( $post->post_content, 'taxocommerce_bookings_pro' ) ) ) {
                nocache_headers();
                if ( ! self::allowed() ) {
                    wp_die( esc_html__( 'Private test. Access denied.', 'taxocommerce-bookings-pro' ), '', array( 'response' => 403 ) );
                }
            }
        }
    }

    private static function text_query( $name, $default = '' ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only date, tab and service selectors.
        return isset( $_GET[$name] ) && is_string( $_GET[$name] ) ? sanitize_text_field( wp_unslash( $_GET[$name] ) ) : $default;
    }

    public static function reserve() {
        if ( ! self::allowed() ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-bookings-pro' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( 'tcbp_reserve' );
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Own nonce verified above.
        $product = isset( $_POST['product'] ) && is_string( $_POST['product'] ) ? absint( wp_unslash( $_POST['product'] ) ) : 0;
        $start = isset( $_POST['start'] ) && is_string( $_POST['start'] ) ? absint( wp_unslash( $_POST['start'] ) ) : 0;
        $page = isset( $_POST['page_id'] ) && is_string( $_POST['page_id'] ) ? absint( wp_unslash( $_POST['page_id'] ) ) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $result = TCBP_Store::reserve( $product, $start, get_current_user_id() );
        $target = $page && 'page' === get_post_type( $page ) ? get_permalink( $page ) : self::url( 'agenda' );
        wp_safe_redirect( add_query_arg( array( 'tcbp_result' => $result ? 'reserved' : 'unavailable', 'tcbp_product' => $product, 'tcbp_date' => $start ? wp_date( 'Y-m-d', $start, wp_timezone() ) : '' ), $target ) );
        exit;
    }

    public static function cancel() {
        self::admin_guard( 'tcbp_cancel' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Own nonce verified above.
        $key = isset( $_POST['booking'] ) && is_string( $_POST['booking'] ) ? sanitize_text_field( wp_unslash( $_POST['booking'] ) ) : '';
        self::redirect( 'reservations', TCBP_Store::cancel( $key ) ? 'cancelled' : 'failed' );
    }

    private static function notice() {
        $messages = array(
            'saved' => __( 'Settings saved.', 'taxocommerce-bookings-pro' ),
            'invalid' => __( 'Invalid settings. Previous settings preserved.', 'taxocommerce-bookings-pro' ),
            'reserved' => __( 'Test appointment confirmed. No payment or order was created.', 'taxocommerce-bookings-pro' ),
            'unavailable' => __( 'The appointment is no longer available or storage could not be verified.', 'taxocommerce-bookings-pro' ),
            'cancelled' => __( 'Test appointment cancelled. Time released.', 'taxocommerce-bookings-pro' ),
            'seeded' => __( 'Private pilot products and test page are available.', 'taxocommerce-bookings-pro' ),
            'seed_conflict' => __( 'Pilot SKU conflicts with an existing product. No existing product was modified.', 'taxocommerce-bookings-pro' ),
            'failed' => __( 'The operation failed. Review the WooCommerce log.', 'taxocommerce-bookings-pro' ),
        );
        $status = self::text_query( 'tcbp_result' );
        if ( isset( $messages[$status] ) ) {
            echo '<p role="status"><strong>' . esc_html( $messages[$status] ) . '</strong></p>';
        }
    }

    public static function shortcode() {
        if ( ! self::allowed() ) {
            return '';
        }
        $post = get_queried_object();
        if ( ! $post instanceof WP_Post || ( 'private' !== $post->post_status && ( '' === $post->post_password || post_password_required( $post ) ) ) ) {
            return '';
        }
        $services = TCBP_Store::services();
        $product = absint( self::text_query( 'tcbp_product' ) );
        $date = self::text_query( 'tcbp_date', wp_date( 'Y-m-d' ) );
        $today = new DateTimeImmutable( 'today', wp_timezone() );
        $settings = TCBP_Schedule::settings();
        $page = get_queried_object_id();
        $url = $page ? get_permalink( $page ) : self::url();
        if ( ! isset( $services[$product] ) && $services ) {
            $product = (int) key( $services );
        }
        ob_start();
        echo '<section class="tcbp-booking"><h2>' . esc_html__( 'Book a service', 'taxocommerce-bookings-pro' ) . '</h2><p>' . esc_html__( 'Private simulation. No orders, charges or real appointments.', 'taxocommerce-bookings-pro' ) . '</p>';
        self::notice();
        if ( ! $services ) {
            echo '<p>' . esc_html__( 'No reservable pilot services.', 'taxocommerce-bookings-pro' ) . '</p></section>';
            return ob_get_clean();
        }
        // GET filter uses the page's actual URL. Explicit page_id also supports plain permalinks.
        echo '<form method="get" action="' . esc_url( $url ) . '">';
        if ( $page ) {
            echo '<input type="hidden" name="page_id" value="' . esc_attr( $page ) . '">';
        }
        echo '<p><label>' . esc_html__( 'Service', 'taxocommerce-bookings-pro' ) . ' <select name="tcbp_product">';
        foreach ( $services as $id => $service ) {
            echo '<option value="' . esc_attr( $id ) . '"' . selected( $product, $id, false ) . '>' . esc_html( $service['product']->get_name() . ' — ' . $service['duration'] . ' min — ' . wp_strip_all_tags( wc_price( $service['product']->get_price() ) ) ) . '</option>';
        }
        echo '</select></label></p><p><label>' . esc_html__( 'Date', 'taxocommerce-bookings-pro' ) . ' <input required type="date" name="tcbp_date" value="' . esc_attr( $date ) . '" min="' . esc_attr( $today->format( 'Y-m-d' ) ) . '" max="' . esc_attr( $today->modify( '+' . (int) $settings['horizon'] . ' days' )->format( 'Y-m-d' ) ) . '"></label></p><p><button type="submit">' . esc_html__( 'Show available times', 'taxocommerce-bookings-pro' ) . '</button></p></form>';
        if ( isset( $services[$product] ) ) {
            $slots = TCBP_Store::availability( $product, $date );
            if ( ! $slots ) {
                echo '<p>' . esc_html__( 'No available appointments on this date.', 'taxocommerce-bookings-pro' ) . '</p>';
            } else {
                echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcbp_reserve"><input type="hidden" name="product" value="' . esc_attr( $product ) . '"><input type="hidden" name="page_id" value="' . esc_attr( $page ) . '">';
                wp_nonce_field( 'tcbp_reserve' );
                echo '<fieldset><legend>' . esc_html__( 'Available times', 'taxocommerce-bookings-pro' ) . '</legend>';
                foreach ( $slots as $slot ) {
                    echo '<label style="display:inline-block;margin:0.4em"><input required type="radio" name="start" value="' . esc_attr( $slot['start'] ) . '"> ' . esc_html( wp_date( 'H:i', $slot['start'] ) . '–' . wp_date( 'H:i', $slot['end'] ) ) . '</label> ';
                }
                echo '</fieldset><p><button type="submit">' . esc_html__( 'Confirm test appointment', 'taxocommerce-bookings-pro' ) . '</button></p></form>';
            }
        }
        echo '</section>';
        return ob_get_clean();
    }

    public static function render() {
        if ( ! current_user_can( self::CAP ) ) {
            return;
        }
        $tabs = array(
            'agenda' => __( 'Agenda', 'taxocommerce-bookings-pro' ),
            'reservations' => __( 'Reservations', 'taxocommerce-bookings-pro' ),
            'services' => __( 'Services', 'taxocommerce-bookings-pro' ),
            'availability' => __( 'Availability', 'taxocommerce-bookings-pro' ),
            'autotest' => __( 'Autotest', 'taxocommerce-bookings-pro' ),
            'manual' => __( 'User manual', 'taxocommerce-bookings-pro' ),
            'technical' => __( 'Technical manual', 'taxocommerce-bookings-pro' ),
        );
        $tab = self::text_query( 'tab', 'agenda' );
        $tab = isset( $tabs[$tab] ) ? $tab : 'agenda';
        echo '<div class="wrap"><h1 class="screen-reader-text">TaxoCommerce Bookings Pro</h1><p>' . esc_html__( 'Private pilot — one shared professional calendar; no real checkout or notifications.', 'taxocommerce-bookings-pro' ) . '</p><nav class="nav-tab-wrapper">';
        foreach ( $tabs as $id => $label ) {
            echo '<a class="nav-tab' . ( $id === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $id ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        self::notice();
        switch ( $tab ) {
            case 'agenda':
            case 'reservations':
                self::calendar( $tab );
                break;
            case 'services':
                self::services_view();
                break;
            case 'availability':
                self::settings_view();
                break;
            case 'autotest':
                self::autotest_view();
                break;
            default:
                $lang = 'es' === substr( determine_locale(), 0, 2 ) ? 'es' : 'en';
                $file = TAXOCOMMERCE_BOOKINGS_PRO_PATH . 'docs/' . ( 'manual' === $tab ? 'user-' : 'technical-' ) . $lang . '.txt';
                echo '<pre style="white-space:pre-wrap;max-width:1000px">' . esc_html( is_readable( $file ) ? file_get_contents( $file ) : '' ) . '</pre>';
        }
        echo '</div>';
    }

    private static function form_start( $action ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
        wp_nonce_field( $action );
    }

    private static function services_view() {
        echo '<h2>' . esc_html__( 'Pilot services', 'taxocommerce-bookings-pro' ) . '</h2><p>' . esc_html__( 'Create five fictional private WooCommerce products and a private page. Existing products are not edited.', 'taxocommerce-bookings-pro' ) . '</p>';
        self::form_start( 'tcbp_seed' );
        submit_button( __( 'Create private pilot', 'taxocommerce-bookings-pro' ) );
        echo '</form>';
        $page = absint( get_option( 'tcbp_pilot_page', 0 ) );
        if ( $page && 'private' === get_post_status( $page ) ) {
            echo '<p><a class="button button-primary" href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html__( 'Open customer booking pilot', 'taxocommerce-bookings-pro' ) . '</a></p>';
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Service', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Duration (minutes)', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Preparation before (minutes)', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Travel / cleanup after (minutes)', 'taxocommerce-bookings-pro' ) . '</th></tr></thead><tbody>';
        foreach ( TCBP_Store::services() as $id => $service ) {
            echo '<tr><td><a href="' . esc_url( get_edit_post_link( $id, '' ) ) . '">' . esc_html( $service['product']->get_name() ) . '</a></td><td>' . esc_html( $service['duration'] ) . '</td><td>' . esc_html( $service['pre'] ) . '</td><td>' . esc_html( $service['post'] ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    private static function settings_view() {
        $s = TCBP_Schedule::settings();
        self::form_start( 'tcbp_save' );
        echo '<h2>' . esc_html__( 'Working hours', 'taxocommerce-bookings-pro' ) . '</h2><p>' . esc_html__( 'Use HH:MM-HH:MM, comma-separated for split shifts. Leave empty for closed days. Five-minute multiples only.', 'taxocommerce-bookings-pro' ) . '</p>';
        $days = array( __( 'Monday', 'taxocommerce-bookings-pro' ), __( 'Tuesday', 'taxocommerce-bookings-pro' ), __( 'Wednesday', 'taxocommerce-bookings-pro' ), __( 'Thursday', 'taxocommerce-bookings-pro' ), __( 'Friday', 'taxocommerce-bookings-pro' ), __( 'Saturday', 'taxocommerce-bookings-pro' ), __( 'Sunday', 'taxocommerce-bookings-pro' ) );
        foreach ( $days as $index => $day ) {
            $key = $index + 1;
            echo '<p><label>' . esc_html( $day ) . ' <input class="regular-text" name="tcbp_settings[week][' . esc_attr( $key ) . ']" value="' . esc_attr( $s['week'][$key] ?? '' ) . '"></label></p>';
        }
        echo '<h2>' . esc_html__( 'Blocked dates and times', 'taxocommerce-bookings-pro' ) . '</h2><p>' . esc_html__( 'One per line: YYYY-MM-DD or YYYY-MM-DD HH:MM-HH:MM. Existing reservations are preserved.', 'taxocommerce-bookings-pro' ) . '</p><textarea aria-label="' . esc_attr__( 'Blocked dates and times', 'taxocommerce-bookings-pro' ) . '" rows="5" cols="55" name="tcbp_settings[blackouts]">' . esc_textarea( $s['blackouts'] ) . '</textarea>';
        foreach ( array( 'step' => array( __( 'Appointment start interval (minutes)', 'taxocommerce-bookings-pro' ), 5, 60, 5 ), 'lead' => array( __( 'Minimum advance notice (minutes)', 'taxocommerce-bookings-pro' ), 0, 10080, 1 ), 'horizon' => array( __( 'Maximum advance booking (days)', 'taxocommerce-bookings-pro' ), 1, 90, 1 ) ) as $key => $field ) {
            echo '<p><label>' . esc_html( $field[0] ) . ' <input type="number" min="' . esc_attr( $field[1] ) . '" max="' . esc_attr( $field[2] ) . '" step="' . esc_attr( $field[3] ) . '" name="tcbp_settings[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[$key] ) . '" required></label></p>';
        }
        echo '<p><label>' . esc_html__( 'Authorized test user IDs (comma-separated)', 'taxocommerce-bookings-pro' ) . ' <input class="regular-text" name="tcbp_settings[testers]" value="' . esc_attr( $s['testers'] ) . '"></label></p><p>' . esc_html__( 'Administrators and shop managers can test by default. Other authorized users need access to a protected page containing the shortcode.', 'taxocommerce-bookings-pro' ) . '</p>';
        submit_button();
        echo '</form>';
    }

    private static function calendar( $tab ) {
        $zone = wp_timezone();
        $day = TCBP_Schedule::date( self::text_query( 'date', wp_date( 'Y-m-d' ) ), $zone ) ?: new DateTimeImmutable( 'today', $zone );
        $view = self::text_query( 'view', 'week' );
        if ( 'month' === $view ) {
            $from = $day->modify( 'first day of this month' );
            $until = $from->modify( '+1 month' );
        } elseif ( 'day' === $view ) {
            $from = $day;
            $until = $from->modify( '+1 day' );
        } else {
            $from = $day->modify( 'monday this week' );
            $until = $from->modify( '+7 days' );
            $view = 'week';
        }
        echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '"><p><label>' . esc_html__( 'Date', 'taxocommerce-bookings-pro' ) . ' <input type="date" name="date" value="' . esc_attr( $day->format( 'Y-m-d' ) ) . '"></label> <select aria-label="' . esc_attr__( 'Agenda', 'taxocommerce-bookings-pro' ) . '" name="view">';
        foreach ( array( 'day' => __( 'Day', 'taxocommerce-bookings-pro' ), 'week' => __( 'Week', 'taxocommerce-bookings-pro' ), 'month' => __( 'Month', 'taxocommerce-bookings-pro' ) ) as $id => $label ) {
            echo '<option value="' . esc_attr( $id ) . '"' . selected( $view, $id, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select> <button class="button">' . esc_html__( 'View', 'taxocommerce-bookings-pro' ) . '</button></p></form>';
        echo '<h2>' . esc_html( $from->format( 'Y-m-d' ) . ' — ' . $until->modify( '-1 day' )->format( 'Y-m-d' ) ) . '</h2>';
        $rows = TCBP_Store::rows( $from->getTimestamp(), $until->getTimestamp() );
        if ( null === $rows ) {
            echo '<p>' . esc_html__( 'Booking storage could not be verified. No reservations are enabled.', 'taxocommerce-bookings-pro' ) . '</p>';
            return;
        }
        if ( ! $rows ) {
            echo '<p>' . esc_html__( 'No appointments in this period.', 'taxocommerce-bookings-pro' ) . '</p>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Service', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Occupied time', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Test user', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Status', 'taxocommerce-bookings-pro' ) . '</th><th>' . esc_html__( 'Action', 'taxocommerce-bookings-pro' ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            $product = wc_get_product( $row['product_id'] );
            $user = get_userdata( $row['user_id'] );
            echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['start_utc'] ) . '–' . wp_date( 'H:i', (int) $row['end_utc'] ) ) . '</td><td>' . esc_html( $product ? $product->get_name() : '#' . $row['product_id'] ) . '</td><td>' . esc_html( wp_date( 'H:i', (int) $row['occupied_from'] ) . '–' . wp_date( 'H:i', (int) $row['occupied_until'] ) ) . '</td><td>' . esc_html( $user ? $user->display_name : '#' . $row['user_id'] ) . '</td><td>' . esc_html( 'confirmed' === $row['status'] ? __( 'Confirmed', 'taxocommerce-bookings-pro' ) : __( 'Cancelled', 'taxocommerce-bookings-pro' ) ) . '</td><td>';
            if ( 'confirmed' === $row['status'] ) {
                self::form_start( 'tcbp_cancel' );
                echo '<input type="hidden" name="booking" value="' . esc_attr( $row['booking_key'] ) . '"><button class="button">' . esc_html__( 'Cancel appointment', 'taxocommerce-bookings-pro' ) . '</button></form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table>';
        if ( count( $rows ) >= 500 ) {
            echo '<p>' . esc_html__( 'Result limited to 500 appointments. Select a smaller date range.', 'taxocommerce-bookings-pro' ) . '</p>';
        }
    }

    private static function report() {
        $rows = array();
        $rows['woocommerce'] = class_exists( 'WooCommerce' );
        $rows['storage_unique_innodb'] = TCBP_Store::healthy();
        $rows['settings'] = null !== TCBP_Schedule::validate( TCBP_Schedule::settings(), wp_timezone() );
        $rows['overlap'] = TCBP_Schedule::overlap( 0, 10, 9, 20 ) && ! TCBP_Schedule::overlap( 0, 10, 10, 20 );
        $rows['duration_validation'] = 60 === TCBP_Schedule::number( 60, 5, 720, 5 ) && null === TCBP_Schedule::number( 0, 5, 720, 5 );
        $rows['private_checkout_block'] = true;
        foreach ( TCBP_Store::services() as $service ) {
            $rows['private_checkout_block'] = $rows['private_checkout_block'] && ! $service['product']->is_purchasable();
        }
        $code = array();
        foreach ( array( 'taxocommerce-bookings-pro.php', 'includes/class-tcbp-schedule.php', 'includes/class-tcbp-store.php', 'includes/class-tcbp-app.php', 'includes/admin-branding.php', 'includes/official-excerpt.php', 'includes/i18n.php' ) as $path ) {
            try {
                $source = is_readable( TAXOCOMMERCE_BOOKINGS_PRO_PATH . $path ) ? file_get_contents( TAXOCOMMERCE_BOOKINGS_PRO_PATH . $path ) : false;
                if ( false === $source ) {
                    $code[$path] = false;
                    continue;
                }
                token_get_all( $source, TOKEN_PARSE );
                $code[$path] = true;
            } catch ( ParseError $error ) {
                $code[$path] = false;
            }
        }
        return array( 'plugin' => self::SLUG, 'version' => TAXOCOMMERCE_BOOKINGS_PRO_VERSION, 'executed_at' => gmdate( 'c' ), 'functionality' => $rows, 'code' => $code, 'official_plugin_check' => 'not_run_by_this_report', 'concurrent_live_checkout' => 'not_tested', 'real_payments' => 'disabled' );
    }

    private static function autotest_view() {
        $report = self::report();
        echo '<h2>' . esc_html__( 'Read-only functionality and code checks', 'taxocommerce-bookings-pro' ) . '</h2><p>' . esc_html__( 'Internal checks are not a substitute for official Plugin Check or a concurrent live database test.', 'taxocommerce-bookings-pro' ) . '</p><table class="widefat striped"><tbody>';
        foreach ( array_merge( $report['functionality'], $report['code'] ) as $name => $result ) {
            echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( $result ? 'OK' : 'ERROR' ) . '</td></tr>';
        }
        echo '</tbody></table><p><a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ) . '">' . esc_html__( 'WooCommerce logs — source: taxocommerce-bookings-pro', 'taxocommerce-bookings-pro' ) . '</a></p>';
        self::form_start( 'tcbp_report' );
        submit_button( __( 'Download JSON report', 'taxocommerce-bookings-pro' ) );
        echo '</form>';
    }

    public static function export_report() {
        self::admin_guard( 'tcbp_report' );
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-bookings-pro-autotest.json"' );
        echo wp_json_encode( self::report(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
        exit;
    }
}
