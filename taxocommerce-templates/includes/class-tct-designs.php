<?php
/**
 * Independently editable country-aware template designs.
 *
 * WordPress option storage deliberately avoids changing the legacy SEO tables.
 * Existing routes are never migrated or enabled automatically.
 */
defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/class-taxocommerce-templates-affiliate-layout.php';

final class TCT_Designs {
    const OPTION = 'tct_template_designs_v1';
    const COUNTRIES = array( 'ES', 'US', 'DE', 'NL', 'FR' );

    public static function all() {
        $value = get_option( self::OPTION, array() );
        return is_array( $value ) ? $value : array();
    }

    public static function get( $id ) {
        $all = self::all();
        return is_string( $id ) && isset( $all[ $id ] ) && is_array( $all[ $id ] )
            ? $all[ $id ] : null;
    }

    public static function countries( $input ) {
        $clean = array();
        foreach ( (array) $input as $code ) {
            if ( is_string( $code ) ) {
                $code = strtoupper( trim( $code ) );
                if ( in_array( $code, self::COUNTRIES, true ) && ! in_array( $code, $clean, true ) ) {
                    $clean[] = $code;
                }
            }
        }
        return $clean;
    }

    public static function default_layout() {
        $layout = array();
        foreach ( array( 'header', 'menu', 'content', 'footer' ) as $module ) {
            $layout[] = array( 'id' => $module, 'enabled' => true, 'title' => '' );
        }
        return $layout;
    }

    public static function config( $design, $country ) {
        if ('affiliate' === ($design['route'] ?? '')) {
            $config = TaxoCommerce_Templates_Affiliate_Layout::config($design, $country);
            $config['published'] = isset($design[TaxoCommerce_Templates_Affiliate_Layout::LIVE][$country]);
            $config['previous'] = isset($design[TaxoCommerce_Templates_Affiliate_Layout::PREVIOUS][$country]);
            $config['publicationLabel'] = $config['published']
                ? __('Composición de afiliación publicada para este mercado.', 'taxocommerce-templates')
                : __('Composición sin publicar: se utiliza el renderizado original.', 'taxocommerce-templates');
            return $config;
        }
        $layouts = isset( $design['layouts'] ) && is_array( $design['layouts'] )
            ? $design['layouts'] : array();
        $stored = isset( $layouts[ $country ] ) && is_array( $layouts[ $country ] )
            ? $layouts[ $country ] : array();
        $defaults = self::default_layout();
        return array(
            'name' => (string) $design['name'],
            'desktop' => isset( $stored['desktop'] )
                ? TCT_Front_Composer::normalize_layout( $stored['desktop'] ) : $defaults,
            'mobile' => isset( $stored['mobile'] )
                ? TCT_Front_Composer::normalize_layout( $stored['mobile'] ) : $defaults,
        );
    }

    public static function name_for( $label, $country, $number ) {
        return substr( sanitize_text_field( $label ), 0, 60 ) . ' · ' .
            implode( ', ', self::countries( $country ) ) . ' · ' . (int) $number;
    }

    private static function redirect( $message, $id = '', $country = '' ) {
        $args = array( 'tct_notice' => $message );
        if ( $id ) { $args['tct_design'] = $id; }
        if ( $country ) { $args['market'] = $country; }
        wp_safe_redirect( TCT_Request_Admin::admin_url( $id ? 'designer' : 'routing', $args ) );
        exit;
    }

    public static function create() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Acceso denegado.' ); }
        check_admin_referer( 'tct_design_create' );
        $key = isset( $_POST['route_key'] ) && is_string( $_POST['route_key'] )
            ? sanitize_key( wp_unslash( $_POST['route_key'] ) ) : '';
        $items = TCT_Routing_Admin::items();
        if ( ! isset( $items[ $key ] ) ) {
            self::redirect( 'No existe ese tipo de petición o rol.' );
        }
        $all = self::all();
        $file = '';
        if ( TaxoCommerce_Templates::installed() ) {
            foreach ( TCT_Router::rows() as $row ) {
                if ( $key === (string) $row->template_key && TCT_Router::path( $row->template_file ) ) {
                    $file = (string) $row->template_file;
                    break;
                }
            }
        }
        if ('' === $file && 'affiliate' === $key && TCT_Router::path('template-affiliate.php')) {
            $file = 'template-affiliate.php';
        }
        $countries = 'affiliate' === $key ? self::COUNTRIES : array('ES');
        $id = wp_generate_uuid4();
        $all[ $id ] = array(
            'id' => $id,
            'route' => $key,
            'name' => self::name_for( $items[ $key ]['label'], $countries, count( $all ) + 1 ),
            'countries' => $countries,
            'file' => $file,
            'active' => false,
            'layouts' => array(),
        );
        if ( ! update_option( self::OPTION, $all, false ) ) {
            self::redirect( 'No se pudo crear la plantilla.' );
        }
        self::redirect( 'Plantilla creada. Configúrala antes de activarla.', $id, 'ES' );
    }

    /** Remove only an inactive, explicitly selected design. Never delete shared PHP or routes. */
    public static function delete_design( $id ) {
        $all = self::all();
        if ( ! isset( $all[ $id ] ) || ! is_array( $all[ $id ] ) || ( $all[ $id ]['id'] ?? '' ) !== $id ) {
            return new WP_Error( 'tct_design_missing', __( 'La plantilla no existe.', 'taxocommerce-templates' ) );
        }
        if ( ! empty( $all[ $id ]['active'] ) ) {
            return new WP_Error( 'tct_design_active', __( 'Desactiva la plantilla y guarda antes de borrarla.', 'taxocommerce-templates' ) );
        }
        $design = $all[ $id ];
        $next = $all;
        unset( $next[ $id ] );
        if ( ! TCT_Header_Publication::compare_and_swap( self::OPTION, $all, $next ) ) {
            return new WP_Error( 'tct_design_delete_failed', __( 'No se pudo borrar la plantilla. Recarga la página e inténtalo de nuevo.', 'taxocommerce-templates' ) );
        }
        // Clear isolated body drafts and publication pointers, including markets previously removed.
        // Keep immutable physical JSON snapshots and shared PHP files untouched.
        $clean = true;
        foreach ( self::COUNTRIES as $country ) {
            foreach ( array( TaxoCommerce_Templates_Body_Editor::option_key( $id, $country ), TCT_Body_Publication::key( $design, $country ) ) as $option ) {
                delete_option( $option );
                if ( false !== get_option( $option, false ) ) { $clean = false; }
            }
        }
        return $clean ? true : new WP_Error( 'tct_design_cleanup_failed', __( 'Plantilla borrada, pero no se pudieron limpiar todos sus datos de cuerpo.', 'taxocommerce-templates' ) );
    }

    public static function delete() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ), '', array( 'response' => 403 ) ); }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- ID is required to verify the per-design nonce immediately below; no write before verification.
        $id = isset( $_POST['design_id'] ) && is_string( $_POST['design_id'] ) ? sanitize_text_field( wp_unslash( $_POST['design_id'] ) ) : '';
        check_admin_referer( 'tct_design_delete_' . $id );
        if ( ! isset( $_POST['confirm_delete'] ) || ! is_string( $_POST['confirm_delete'] ) || '1' !== sanitize_key( wp_unslash( $_POST['confirm_delete'] ) ) ) {
            self::redirect( __( 'Confirma que quieres borrar la plantilla.', 'taxocommerce-templates' ) );
        }
        $result = self::delete_design( $id );
        self::redirect( is_wp_error( $result ) ? $result->get_error_message() : __( 'Plantilla borrada.', 'taxocommerce-templates' ) );
    }

    private static function render_delete_form( $id, $design ) {
        if ( ! empty( $design['active'] ) ) {
            echo '<button type="button" class="button" disabled>' . esc_html__( 'Borrar plantilla', 'taxocommerce-templates' ) . '</button><br><small>' . esc_html__( 'Desactiva la plantilla antes de borrarla.', 'taxocommerce-templates' ) . '</small>';
            return;
        }
        echo '<details><summary class="button button-link-delete">' . esc_html__( 'Borrar plantilla', 'taxocommerce-templates' ) . '</summary>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tct_design_delete_' . $id );
        echo '<input type="hidden" name="action" value="tct_design_delete">';
        echo '<input type="hidden" name="design_id" value="' . esc_attr( $id ) . '">';
        echo '<p>' . esc_html__( 'Se borrará el diseño y sus configuraciones de todos los países. Los archivos PHP y las rutas clásicas se conservarán.', 'taxocommerce-templates' ) . '</p>';
        echo '<button type="submit" class="button button-link-delete" name="confirm_delete" value="1">' . esc_html__( 'Borrar definitivamente', 'taxocommerce-templates' ) . '</button>';
        echo '</form></details>';
    }

    public static function can_activate( $all, $id, $route, $countries, $file ) {
        // WooCommerce partials/emails/comments use specialized hooks rather
        // than the template_include candidates used by this new engine.
        if ( 0 === strpos( $route, 'woo_file_' ) || in_array( $route, array(
            'comments', 'email_processing', 'email_completed',
            'email_refunded', 'email_cancelled',
        ), true ) ) {
            return 'Esta petición usa un controlador especializado. Puedes diseñarla, pero aún no se puede activar desde el enrutador principal.';
        }
        if ( '' === $file || ! TCT_Router::path( $file ) ) {
            return 'Para activar una ruta necesitas seleccionar un archivo PHP existente. El compositor por módulos continúa siendo un borrador hasta disponer de renderizador.';
        }
        foreach ( $all as $other_id => $other ) {
            if ( $id === $other_id || empty( $other['active'] ) || $route !== (string) $other['route'] ) {
                continue;
            }
            if ( array_intersect( $countries, self::countries( $other['countries'] ) ) ) {
                return 'Conflicto: otra plantilla activa del mismo rol ya está asignada a alguno de estos países.';
            }
        }
        return '';
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Acceso denegado.' ); }
        check_admin_referer( 'tct_design_save' );
        $id = isset( $_POST['design_id'] ) && is_string( $_POST['design_id'] )
            ? sanitize_text_field( wp_unslash( $_POST['design_id'] ) ) : '';
        $all = self::all();
        if ( ! isset( $all[ $id ] ) ) { self::redirect( 'Plantilla desconocida.' ); }
        $design = $all[ $id ];
        $is_affiliate = 'affiliate' === $design['route'];
        if ($is_affiliate && (isset($_POST['affiliate_unpublish']) || isset($_POST['affiliate_restore']))) {
            $market = isset($_POST['market']) && is_string($_POST['market'])
                ? strtoupper(sanitize_text_field(wp_unslash($_POST['market']))) : '';
            if (!in_array($market, self::countries($design['countries']), true)) {
                self::redirect(__('Selecciona una composición de origen y un país de destino válidos.', 'taxocommerce-templates'), $id);
            }
            $restore = isset($_POST['affiliate_restore']);
            $all[$id] = $restore ? TaxoCommerce_Templates_Affiliate_Layout::restore($design, $market)
                : TaxoCommerce_Templates_Affiliate_Layout::unpublish($design, $market);
            if (!update_option(self::OPTION, $all, false) && self::get($id) !== $all[$id]) {
                self::redirect(__('No se pudo guardar la configuración.', 'taxocommerce-templates'), $id, $market);
            }
            self::redirect($restore ? __('Publicación anterior recuperada.', 'taxocommerce-templates')
                : __('Composición desactivada. Se utiliza el renderizado original.', 'taxocommerce-templates'), $id, $market);
        }
        if (isset($_POST['copy_layout'])) {
            $source = isset($_POST['copy_source']) && is_string($_POST['copy_source'])
                ? sanitize_text_field(wp_unslash($_POST['copy_source'])) : '';
            $market = isset($_POST['copy_market']) && is_string($_POST['copy_market'])
                ? strtoupper(sanitize_text_field(wp_unslash($_POST['copy_market']))) : '';
            self::copy_layout($all, $id, $source, $market);
            return;
        }
        $name = isset( $_POST['template_name'] ) && is_string( $_POST['template_name'] )
            ? substr( sanitize_text_field( wp_unslash( $_POST['template_name'] ) ), 0, 100 ) : '';
        $raw_countries = isset( $_POST['countries'] ) && is_array( $_POST['countries'] )
            ? array_map( 'sanitize_text_field', wp_unslash( $_POST['countries'] ) ) : array();
        $countries = self::countries( $raw_countries );
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] )
            ? strtoupper( sanitize_text_field( wp_unslash( $_POST['market'] ) ) ) : '';
        $file = isset( $_POST['template_file'] ) && is_string( $_POST['template_file'] )
            ? sanitize_file_name( wp_unslash( $_POST['template_file'] ) ) : '';
        $active = ! empty( $_POST['is_active'] );
        if ( '' === $name || ! $countries || ! in_array( $market, $countries, true ) ) {
            self::redirect( 'Indica un nombre, selecciona países y edita un país incluido en la plantilla.', $id );
        }
        if ( '' !== $file && ! TCT_Router::path( $file ) ) {
            self::redirect( 'Archivo de plantilla no disponible.', $id, $market );
        }
        if ( $active ) {
            $conflict = self::can_activate( $all, $id, $design['route'], $countries, $file );
            if ( $conflict ) { self::redirect( $conflict, $id, $market ); }
        }
        $layouts = array();
        foreach ( array( 'desktop', 'mobile' ) as $device ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Keep JSON valid until decoding, then normalize each module and sanitize its text fields.
            $raw = isset( $_POST['layout_' . $device] ) && is_string( $_POST['layout_' . $device] ) ? wp_unslash( $_POST['layout_' . $device] ) : '';
            $data = strlen( $raw ) < 20000 ? json_decode( $raw, true ) : null;
            if ( ! is_array( $data ) || json_last_error() !== JSON_ERROR_NONE ) {
                self::redirect( 'La composición no es válida. No se ha guardado.', $id, $market );
            }
            $layouts[ $device ] = $is_affiliate ? TaxoCommerce_Templates_Affiliate_Layout::normalize($data)
                : TCT_Front_Composer::normalize_layout( $data );
        }
        $design['name'] = $name;
        $design['countries'] = $countries;
        $design['file'] = $file;
        $design['active'] = $active;
        if ($is_affiliate) {
            $publish = isset($_POST['affiliate_publish']);
            if ($publish && 'template-affiliate.php' !== $file) {
                self::redirect(__('Para publicar esta composición, selecciona template-affiliate.php.', 'taxocommerce-templates'), $id, $market);
            }
            $design = TaxoCommerce_Templates_Affiliate_Layout::with_draft($design, $market, $layouts);
            if ($publish) {
                $design = TaxoCommerce_Templates_Affiliate_Layout::publish($design, $market);
            }
        } else {
            if ( ! isset( $design['layouts'] ) || ! is_array( $design['layouts'] ) ) {
                $design['layouts'] = array();
            }
            $design['layouts'][ $market ] = $layouts;
        }
        $all[ $id ] = $design;
        if (!update_option(self::OPTION, $all, false) && self::get($id) !== $design) {
            self::redirect(__('No se pudo guardar la configuración.', 'taxocommerce-templates'), $id, $market);
        }
        if ($is_affiliate) {
            self::redirect($publish ? __('Composición publicada. Se aplica con la regla activa y las políticas habilitadas.', 'taxocommerce-templates')
                : __('Borrador guardado.', 'taxocommerce-templates'), $id, $market);
        }
        self::redirect( $active
            ? 'Plantilla guardada y activada. Comprueba su ruta en STAGING.'
            : 'Configuración guardada como borrador, sin modificar la página pública.', $id, $market );
    }

    /**
     * Copy only normalized layouts, not identity, file, assignments or status.
     * Called only from the nonce/capability checked save handler.
     */
    public static function with_copied_layout($target, $market, $config) {
        if (!isset($target['layouts']) || !is_array($target['layouts'])) {
            $target['layouts'] = array();
        }
        $target['layouts'][$market] = array(
            'desktop' => TCT_Front_Composer::normalize_layout($config['desktop']),
            'mobile' => TCT_Front_Composer::normalize_layout($config['mobile']),
        );
        return $target;
    }

    private static function copy_layout($all, $id, $source, $market) {
        $parts = explode(':', $source, 2);
        $source_id = $parts[0];
        $source_market = isset($parts[1]) ? $parts[1] : '';
        $front = 'front-composer' === $source_id;
        if (!in_array($market, self::countries($all[$id]['countries']), true)
            || !in_array($source_market, self::COUNTRIES, true)
            || (!$front && (!isset($all[$source_id])
                || !in_array($source_market, self::countries($all[$source_id]['countries']), true)))
            || ($id === $source_id && $market === $source_market)) {
            self::redirect(__('Selecciona una composición de origen y un país de destino válidos.', 'taxocommerce-templates'), $id);
        }
        $target_affiliate = 'affiliate' === $all[$id]['route'];
        $source_affiliate = !$front && 'affiliate' === $all[$source_id]['route'];
        if ($target_affiliate !== $source_affiliate) {
            self::redirect(__('La copia solo se admite entre composiciones compatibles.', 'taxocommerce-templates'), $id, $market);
        }
        $config = $front ? TCT_Front_Composer::config($source_market) : self::config($all[$source_id], $source_market);
        $all[$id] = $target_affiliate
            ? TaxoCommerce_Templates_Affiliate_Layout::with_draft($all[$id], $market, $config)
            : self::with_copied_layout($all[$id], $market, $config);
        $saved = update_option(self::OPTION, $all, false);
        self::redirect($saved
            ? __('Composición copiada. El archivo, los países y la activación no se han modificado.', 'taxocommerce-templates')
            : __('No se ha cambiado la composición guardada.', 'taxocommerce-templates'), $id, $market);
    }

    private static function render_copy_form($id, $design) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('tct_design_save');
        echo '<input type="hidden" name="action" value="tct_design_save">';
        echo '<input type="hidden" name="design_id" value="' . esc_attr($id) . '">';
        echo '<h3>' . esc_html__('Copiar configuración de otra plantilla', 'taxocommerce-templates') . '</h3>';
        echo '<p>' . esc_html__('Copia los módulos de ordenador y móvil al país de destino, sustituyendo su composición guardada. No modifica el archivo PHP, el enrutamiento ni la activación. Guarda otros cambios antes de copiar.', 'taxocommerce-templates') . '</p>';
        echo '<label for="tct-copy-source">' . esc_html__('Plantilla y país de origen', 'taxocommerce-templates') . '</label> ';
        echo '<select name="copy_source" id="tct-copy-source" required><option value="">' . esc_html__('Seleccionar', 'taxocommerce-templates') . '</option>';
        $is_affiliate = 'affiliate' === $design['route'];
        if (!$is_affiliate) {
            foreach (self::COUNTRIES as $country) {
                echo '<option value="' . esc_attr('front-composer:' . $country) . '">' . esc_html('FRONT / ' . $country) . '</option>';
            }
        }
        foreach (self::all() as $source_id => $source) {
            if ($is_affiliate !== ('affiliate' === $source['route'])) {
                continue;
            }
            foreach (self::countries($source['countries']) as $country) {
                echo '<option value="' . esc_attr($source_id . ':' . $country) . '">' . esc_html($source['name'] . ' (' . $source['route'] . ' / ' . $country . ')') . '</option>';
            }
        }
        echo '</select> <label for="tct-copy-market">' . esc_html__('País de destino', 'taxocommerce-templates') . '</label> ';
        echo '<select name="copy_market" id="tct-copy-market" required>';
        foreach (self::countries($design['countries']) as $country) {
            echo '<option value="' . esc_attr($country) . '">' . esc_html($country) . '</option>';
        }
        echo '</select> ';
        submit_button(__('Copiar configuración', 'taxocommerce-templates'), 'secondary', 'copy_layout', false);
        echo '</form>';
    }

    public static function market_for_request() {
        $id = absint( get_queried_object_id() );
        if ( class_exists( 'TaxoCommerce_Core_Country', false ) ) {
            $market = ( is_category() || is_tag() || is_tax() )
                ? TaxoCommerce_Core_Country::term( $id )
                : TaxoCommerce_Core_Country::post( $id );
            return in_array( $market, self::COUNTRIES, true ) ? $market : 'ES';
        }
        $meta = ( is_category() || is_tag() || is_tax() )
            ? get_term_meta( $id, '_seo_pais_origen', true )
            : get_post_meta( $id, '_seo_pais_origen', true );
        $market = strtoupper( (string) $meta );
        return in_array( $market, self::COUNTRIES, true ) ? $market : 'ES';
    }

    /** Find active designs without changing the current request context. */
    public static function matching( $key, $country, $all = null ) {
        $found = array();
        foreach ( null === $all ? self::all() : $all as $design ) {
            if ( ! empty( $design['active'] ) && $key === $design['route']
                && in_array( $country, self::countries( $design['countries'] ), true ) ) {
                $found[] = $design;
            }
        }
        return $found;
    }

    /** The caller already checked the global router switch and pilot priority. */
    public static function resolve( $candidates ) {
        if ( ! TaxoCommerce_Templates::policies_enabled() ) {
            return '';
        }
        $all = self::all();
        if ( ! $all ) { return ''; }
        $country = self::market_for_request();
        foreach ( $candidates as $key ) {
            $found = self::matching( $key, $country, $all );
            // Never choose arbitrarily between two overlapping active rules.
            if ( count( $found ) > 1 ) { return ''; }
            if ( count( $found ) === 1 ) {
                $file = (string) $found[0]['file'];
                $path = '';
                if ( class_exists( 'TCT_Body_Publication', false ) && TCT_Body_Publication::supports( $found[0] ) ) {
                    $path = TCT_Body_Publication::route_for_design( $found[0], $country );
                }
                if ( '' === $path ) {
                    $path = TCT_Router::path( $file );
                }
                if ( $path ) {
                    $GLOBALS['tct_template_route'] = $key;
                    $GLOBALS['tct_template_file'] = basename( $path );
                    $GLOBALS['tct_template_design_id'] = $found[0]['id'];
                    $GLOBALS['tct_template_country'] = $country;
                    return $path;
                }
            }
        }
        return '';
    }

    public static function enqueue() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) || ! is_string( $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            || 'taxocommerce-templates' !== $_GET['page'] ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        $id = isset( $_GET['tct_design'] ) && is_string( $_GET['tct_design'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            ? sanitize_text_field( wp_unslash( $_GET['tct_design'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
        $design = self::get( $id );
        if ( ! $design || TaxoCommerce_Templates_Body_Editor::selected_design() ) { return; }
        $configs = array();
        foreach ( self::COUNTRIES as $country ) {
            $configs[ $country ] = self::config( $design, $country );
        }
        wp_localize_script( 'tct-front-composer', 'TCTDesignComposer', array(
            'catalog' => 'affiliate' === $design['route'] ? TaxoCommerce_Templates_Affiliate_Layout::catalog() : TCT_Front_Composer::catalog(),
            'bodyEditorUrl' => TaxoCommerce_Templates_Body_Editor::url($id, $design['countries'][0]),
            'bodyEditorLabel' => __('Editar cuerpo', 'taxocommerce-templates'),
            'bodyEditorMarkets' => self::countries($design['countries']),
            'titleModules' => 'affiliate' === $design['route'] ? TaxoCommerce_Templates_Affiliate_Layout::TITLES : null,
            'configs' => $configs,
            'labels' => array(
                'add' => 'Añadir', 'remove' => 'Quitar', 'configure' => 'Configurar',
                'visible' => 'Visible', 'title' => 'Título opcional del módulo',
                'up' => 'Subir', 'down' => 'Bajar',
                'unsaved' => 'Los cambios de módulos del país actual sin guardar se perderán. ¿Continuar?',
            ),
        ) );
    }

    public static function render( $id ) {
        $design = self::get( $id );
        if ( ! $design ) {
            echo '<p>La plantilla no existe. <a href="' . esc_url( TCT_Request_Admin::admin_url( 'routing' ) ) . '">Volver al enrutamiento</a>.</p>';
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        $market = isset( $_GET['market'] ) && is_string( $_GET['market'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            ? strtoupper( sanitize_text_field( wp_unslash( $_GET['market'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
        if ( ! in_array( $market, self::COUNTRIES, true ) ) { $market = $design['countries'][0]; }
        $items = TCT_Routing_Admin::items( false );
        $label = isset( $items[ $design['route'] ] ) ? $items[ $design['route'] ]['label'] : $design['route'];
        $files = TCT_Router::available_files();
        echo '<div class="wrap tct-front-composer tct-design-editor">';
        echo '<p><a href="' . esc_url( TCT_Request_Admin::admin_url( 'routing' ) ) . '">← Enrutamiento</a></p>';
        echo '<h2>Editar plantilla: ' . esc_html( $design['name'] ) . '</h2>';
        echo '<p>Petición / rol: <strong>' . esc_html( $label ) . '</strong> · <code>' . esc_html( $design['route'] ) . '</code></p>';
        $is_affiliate = 'affiliate' === $design['route'];
        if ($is_affiliate) {
            echo '<p class="description">' . esc_html__('Cabecera, menú, ficha principal (imagen, título, extracto, precio y compra) y pie se conservan. Los módulos se muestran solo si el renderizador y los datos del producto los admiten.', 'taxocommerce-templates') . '</p>';
        } else {
            echo '<p class="description">' . esc_html__( 'Cada plantilla tiene su propia configuración. Selecciona los países a los que se aplica y configura por separado los módulos de cada país. La presentación modular es un borrador mientras no exista un renderizador público.', 'taxocommerce-templates' ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="tct-front-composer-form">';
        wp_nonce_field( 'tct_design_save' );
        echo '<input type="hidden" name="action" value="tct_design_save">';
        echo '<input type="hidden" name="design_id" value="' . esc_attr( $id ) . '">';
        echo '<input type="hidden" name="layout_desktop" id="tct-front-desktop-json">';
        echo '<input type="hidden" name="layout_mobile" id="tct-front-mobile-json">';
        echo '<div class="tct-front-fields">' . '<label>' . esc_html__( 'Nombre de la plantilla', 'taxocommerce-templates' );
        echo '<input id="tct-front-name" name="template_name" maxlength="100" required value="' . esc_attr( $design['name'] ) . '"></label>';
        echo '<label>' . esc_html__( 'Archivo PHP asociado', 'taxocommerce-templates' ) . ' ' . '<select name="template_file">';
        echo '<option value="">' . esc_html__( 'Sin archivo (borrador visual)', 'taxocommerce-templates' ) . '</option>';
        foreach ( $files as $file ) {
            echo '<option value="' . esc_attr( $file ) . '" ' . selected( $file, $design['file'], false ) . '>' . esc_html( $file ) . '</option>';
        }
        echo '</select></label></div>';
        echo '<fieldset class="tct-design-countries">' . '<legend>' . '<strong>' . esc_html__( 'Países de esta plantilla', 'taxocommerce-templates' ) . '</strong>' . '</legend>';
        foreach ( self::COUNTRIES as $code ) {
            echo '<label><input type="checkbox" name="countries[]" value="' . esc_attr( $code ) . '" ' .
                checked( in_array( $code, $design['countries'], true ), true, false ) . '> ' . esc_html( $code ) . '</label> ';
        }
        echo '</fieldset>';
        echo '<p>' . '<label for="tct-front-market">' . '<strong>' . esc_html__( 'Editar módulos del país', 'taxocommerce-templates' ) . '</strong>' . '</label>' . ' ';
        echo '<select id="tct-front-market" name="market">';
        foreach ( self::COUNTRIES as $code ) {
            echo '<option value="' . esc_attr( $code ) . '" ' . selected( $code, $market, false ) . '>' . esc_html( $code ) . '</option>';
        }
        echo '</select>' . ' ' . '<span class="description">' . esc_html__( 'Guarda antes de cambiar de país para conservar los cambios de esta composición.', 'taxocommerce-templates' ) . '</span>' . '</p>';
        echo '<p><a id="tct-edit-body" class="button button-secondary" href="' . esc_url(TaxoCommerce_Templates_Body_Editor::url($id,$market)) . '">&#9881; ' . esc_html__('Editar cuerpo', 'taxocommerce-templates') . '</a></p>';
        echo '<div class="tct-front-device-tabs" role="group">';
        echo '<button class="button button-primary" type="button" data-tct-device="desktop" aria-pressed="true">' . esc_html__( 'Ordenador', 'taxocommerce-templates' ) . '</button>' . ' ';
        echo '<button class="button" type="button" data-tct-device="mobile" aria-pressed="false">' . esc_html__( 'Móvil', 'taxocommerce-templates' ) . '</button>' . '</div>';
        echo '<div class="tct-front-columns">' . '<section class="tct-front-panel">' . '<h3>' . esc_html__( 'Módulos disponibles', 'taxocommerce-templates' ) . '</h3>' . '<ul id="tct-front-available-list" class="tct-front-list">' . '</ul>' . '</section>';
        echo '<section class="tct-front-panel">' . '<h3>' . esc_html__( 'Composición de la plantilla', 'taxocommerce-templates' ) . '</h3>' . '<ul id="tct-front-selected-list" class="tct-front-list">' . '</ul>' . '</section>' . '</div>';
        if ('affiliate' === $design['route']) {
            echo '<details><summary>' . esc_html__( 'Ver archivo PHP', 'taxocommerce-templates' ) . ' (ES / US / DE / NL / FR)</summary>';
            foreach (TCT_Routing_Admin::affiliate_renderers() as $renderer) {
                if (TCT_Router::path($renderer)) {
                    echo '<p><a href="' . esc_url(TCT_Request_Admin::admin_url('editor', array('tct_source' => $renderer))) . '"><code>' . esc_html($renderer) . '</code></a></p>';
                }
            }
            echo '</details>';
        }
        if ( $design['file'] && TCT_Router::path( $design['file'] ) ) {
            echo '<p><a href="' . esc_url( TCT_Request_Admin::admin_url( 'editor', array(
                'tct_source' => $design['file'],
            ) ) ) . '">Consultar o editar código del archivo PHP</a></p>';
        }
        echo '<p><label><input type="checkbox" name="is_active" value="1" ' .
            checked( ! empty( $design['active'] ), true, false ) . '> Activar esta ruta para los países seleccionados</label></p>';
        if ($is_affiliate) {
            echo '<p class="description">' . esc_html__('Guarda el borrador o publica expresamente la composición de ordenador y móvil del país seleccionado.', 'taxocommerce-templates') . '</p>';
            $config = self::config($design, $market);
            echo '<p id="tct-affiliate-publication-status" role="status">' . esc_html($config['publicationLabel']) . '</p>';
            submit_button(__('Guardar borrador', 'taxocommerce-templates'), 'secondary', 'submit', false);
            echo ' ';
            submit_button(__('Publicar composición', 'taxocommerce-templates'), 'primary', 'affiliate_publish', false);
            echo ' ';
            submit_button(__('Desactivar composición publicada', 'taxocommerce-templates'), 'secondary', 'affiliate_unpublish', false, $config['published'] ? array() : array('disabled' => 'disabled'));
            echo ' ';
            submit_button(__('Recuperar composición anterior', 'taxocommerce-templates'), 'secondary', 'affiliate_restore', false, $config['previous'] ? array() : array('disabled' => 'disabled'));
        } else {
            echo '<p class="description">' . esc_html__( 'Solo se puede activar con archivo PHP existente y sin países solapados con otra plantilla activa del mismo rol. Requiere además el enrutador general habilitado. Los módulos visuales no modifican todavía el PHP.', 'taxocommerce-templates' ) . '</p>';
            submit_button( 'Guardar configuración de esta plantilla' );
        }
        echo '</form>';
        self::render_copy_form($id, $design);
        self::render_delete_form( $id, $design );
        echo '</div>';
    }

    public static function create_form( $route, $label = 'Crear plantilla' ) {
        echo '<form class="tct-design-create" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tct_design_create' );
        echo '<input type="hidden" name="action" value="tct_design_create">';
        echo '<input type="hidden" name="route_key" value="' . esc_attr( $route ) . '">';
        submit_button( $label, 'secondary', 'submit', false );
        echo '</form>';
    }

    public static function render_routes( $view, $items, $search = '', $group = 'all' ) {
        $all = self::all();
        if ( 'pending' === $view || ! $all ) { return; }
        $rows = array();
        foreach ( $all as $id => $design ) {
            $route = (string) $design['route'];
            $item = isset( $items[ $route ] ) ? $items[ $route ] : null;
            if ( ! $item ) { continue; }
            if ( 'all' !== $group && $item['group'] !== $group ) { continue; }
            if ( '' !== $search && false === stripos(
                $design['name'] . ' ' . $route . ' ' . implode( ' ', $design['countries'] ), $search
            ) ) { continue; }
            $rows[ $id ] = $design;
        }
        if ( ! $rows ) { return; }
        echo '<h3>Plantillas configuradas (' . count( $rows ) . ')</h3>';
        echo '<table class="widefat striped tct-design-routes">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Petición / rol', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Plantilla', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Archivo PHP', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Países', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Estado', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Editor', 'taxocommerce-templates' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( $rows as $id => $design ) {
            $item = $items[ $design['route'] ];
            $link = TCT_Request_Admin::admin_url( 'designer', array( 'tct_design' => $id ) );
            echo '<tr><td><strong>' . esc_html( $item['label'] ) . '</strong><br><code>' . esc_html( $design['route'] ) . '</code></td>';
            echo '<td>' . esc_html( $design['name'] ) . '</td><td><code>' .
                esc_html( $design['file'] ? $design['file'] : 'Borrador visual' ) . '</code></td><td>' .
                esc_html( implode( ' · ', $design['countries'] ) ) . '</td><td>' .
                ( $design['active']
                    ? ( TaxoCommerce_Templates::policies_enabled()
                        ? 'Regla activada' : 'Activada; enrutador global desactivado' )
                    : 'Borrador / sin activar' );
            if ('affiliate' === $design['route']) {
                $published_markets = array_intersect(self::countries($design['countries']), array_keys((array) ($design[TaxoCommerce_Templates_Affiliate_Layout::LIVE] ?? array())));
                if ('template-affiliate.php' !== $design['file']) {
                    echo '<br><small>' . esc_html__('Para publicar esta composición, selecciona template-affiliate.php.', 'taxocommerce-templates') . '</small>';
                } elseif (!$published_markets) {
                    echo '<br><small>' . esc_html__('Composición sin publicar: se utiliza el renderizado original.', 'taxocommerce-templates') . '</small>';
                } else {
                    echo '<br><small>' . esc_html__('Composición de afiliación publicada para este mercado.', 'taxocommerce-templates') . ' <code>' . esc_html(implode(' · ', $published_markets)) . '</code></small>';
                }
            }
            echo '</td><td><a class="button button-secondary" href="' . esc_url( $link ) . '">Editar</a>';
            self::render_delete_form( $id, $design );
            echo '</td></tr>';
        }
        echo '</tbody></table>';
    }
}

