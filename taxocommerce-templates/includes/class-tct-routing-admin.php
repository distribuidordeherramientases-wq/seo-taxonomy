<?php
/**
 * Single routing registry: native WordPress/WooCommerce requests and SEO
 * page roles both use the existing seo_templates mappings.
 *
 * This is a configuration screen, not a replacement for template hierarchy.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Routing_Admin {
    public static function enqueue() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['page'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            || ! is_string( $_GET['page'] ) || 'taxocommerce-templates' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
            ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'routing'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter, sanitized and without state-changing effects.
        if ( ! in_array( $tab, array( 'routing', 'roles', 'requests', 'audit' ), true ) ) {
            return;
        }
        wp_enqueue_style( 'tct-routing-admin', TCT_URL . 'assets/routing-admin.css', array(), TCT_VERSION );
    }

    public static function items( $include_woocommerce_fragments = true ) {
        // Scanning hundreds of native WooCommerce partial files is only
        // necessary in the explicit "Todas" inventory. Existing saved
        // mappings are still appended from seo_templates in either view.
        $defs = TCT_Request_Registry::definitions( $include_woocommerce_fragments );
        $items = array();
        foreach ( $defs as $key => $def ) {
            if ( ! is_array( $def ) || count( $def ) < 3 ) {
                continue;
            }
            $key = sanitize_key( (string) $key );
            if ( '' === $key ) {
                continue;
            }
            $items[ $key ] = array(
                'label' => (string) $def[0],
                'group' => (string) $def[1],
                'native' => (string) $def[2],
                'role' => '',
            );
        }
        foreach ( TCT_Router::catalog() as $key => $data ) {
            if ( 'automatic' === $data[3] && isset( $items[ $key ] ) ) {
                continue;
            }
            if ( ! isset( $items[ $key ] ) ) {
                $items[ $key ] = array(
                    'label' => (string) $data[0],
                    'group' => 'TaxoCommerce - roles y rutas',
                    'native' => '',
                    'role' => '',
                );
            }
            if ( 'automatic' !== $data[3] ) {
                $items[ $key ]['role'] = $key;
                $items[ $key ]['group'] = 'TaxoCommerce - roles y rutas';
            }
        }
        if ( TaxoCommerce_Templates::installed() ) {
            foreach ( TCT_Router::rows() as $row ) {
                $key = (string) $row->template_key;
                if ( ! isset( $items[ $key ] ) ) {
                    $items[ $key ] = array(
                        'label' => (string) $row->template_name,
                        'group' => 'TaxoCommerce - roles y rutas',
                        'native' => '',
                        'role' => '',
                    );
                }
                if ( (int) $row->is_assignable && in_array( $row->assignment_mode, array( 'single', 'multiple' ), true ) ) {
                    $items[ $key ]['role'] = $key;
                    $items[ $key ]['group'] = 'TaxoCommerce - roles y rutas';
                }
            }
        }
        return $items;
    }

    /** Existing renderer sources for explicit, non-activating affiliate copies. */
    public static function affiliate_renderers() {
        return array('template-affiliate.php', 'template-product.php', 'template-product-desktop.php', 'template-product-mobile.php', 'template-pilot-vevor.php', 'template-product-us-desktop.php', 'template-product-us-mobile.php');
    }

    public static function managed( $row ) {
        return is_object( $row )
            && ! empty( $row->is_active )
            && isset( $row->template_file )
            && '' !== (string) $row->template_file;
    }

    public static function advanced( $item ) {
        $group = isset( $item['group'] ) ? (string) $item['group'] : '';
        return in_array( $group, array(
            'WooCommerce - fragmentos',
            'WooCommerce - correos',
            'WordPress - fragmentos',
        ), true );
    }

    /**
     * Filtering never deletes or changes the registered routes.
     * Pending intentionally omits low-level partials by default.
     */
    public static function visible( $items, $mapping, $view, $group = 'all', $search = '' ) {
        $visible = array();
        foreach ( $items as $key => $item ) {
            $managed = self::managed( isset( $mapping[ $key ] ) ? $mapping[ $key ] : null );
            if ( 'managed' === $view && ! $managed && 'affiliate' !== $key ) {
                continue;
            }
            if ( 'pending' === $view && ( $managed || self::advanced( $item ) ) ) {
                continue;
            }
            if ( 'all' !== $group && $item['group'] !== $group ) {
                continue;
            }
            if ( '' !== $search && false === stripos(
                $key . ' ' . $item['label'] . ' ' . $item['group'] . ' ' . $item['native'] .
                ' ' . ( isset( $mapping[ $key ] ) ? $mapping[ $key ]->template_file : '' ) . ( 'affiliate' === $key ? ' template-affiliate.php template-pilot-vevor.php' : '' ), $search
            ) ) {
                continue;
            }
            $visible[ $key ] = $item;
        }
        return $visible;
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ) );
        }
        check_admin_referer( 'tct_save_route_mapping' );
        if ( ! TaxoCommerce_Templates::installed() ) {
            self::redirect( 'No están disponibles las tablas del gestor.' );
        }
        $key = isset( $_POST['route_key'] ) && is_string( $_POST['route_key'] )
            ? sanitize_key( wp_unslash( $_POST['route_key'] ) ) : '';
        $file = isset( $_POST['template_file'] ) && is_string( $_POST['template_file'] )
            ? sanitize_file_name( wp_unslash( $_POST['template_file'] ) ) : '';
        $items = self::items();
        if ( '' === $key || ! isset( $items[ $key ] ) ) {
            self::redirect( 'La ruta seleccionada no está registrada.' );
        }
        if ( '' !== $file && ( ! TCT_Router::valid_filename( $file ) || ! TCT_Router::path( $file ) ) ) {
            self::redirect( 'La plantilla no existe en la biblioteca autorizada.' );
        }

        global $wpdb;
        $table = TaxoCommerce_Templates::templates();
        $old = TCT_DB::get_row( $wpdb->prepare(
            "SELECT id FROM %i WHERE template_key = %s LIMIT 1", $table, $key
        ) );
        $now = current_time( 'mysql' );
        if ( $old ) {
            // Keep role assignments, type, per-device variants and metadata intact.
            $saved = TCT_DB::update(
                $table,
                array( 'template_file' => $file, 'is_active' => '' !== $file ? 1 : 0, 'updated_at' => $now ),
                array( 'id' => (int) $old->id )
            );
        } else {
            // Only known request definitions may create automatic routes.
            $defs = TCT_Request_Registry::definitions();
            if ( ! isset( $defs[ $key ] ) ) {
                self::redirect( 'Antes de asociar esta ruta debes registrar el rol en TaxoCommerce.' );
            }
            $group = (string) $defs[ $key ][1];
            $type = 0 === strpos( $group, 'WooCommerce - correos' ) ? 'email'
                : ( 0 === strpos( $group, 'WooCommerce' ) ? 'woocommerce' : 'system' );
            $saved = TCT_DB::insert( $table, array(
                'template_key' => $key,
                'template_name' => (string) $defs[ $key ][0],
                'template_file' => $file,
                'template_type' => $type,
                'assignment_mode' => 'automatic',
                'is_assignable' => 0,
                'is_public' => 1,
                'is_active' => '' !== $file ? 1 : 0,
                'created_at' => $now,
                'updated_at' => $now,
            ) );
        }
        self::redirect( false === $saved
            ? 'No se pudo guardar el enrutamiento.'
            : ( '' === $file ? 'Ruta devuelta a WordPress / tema.' : 'Relación petición → plantilla guardada.' ) );
    }

    private static function redirect( $message ) {
        // Redirect parameters are read only after save() has verified its nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by save() before calling this helper.
        $group = isset( $_POST['tct_group'] ) && is_string( $_POST['tct_group'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This handler already verifies its form nonce before using these fields.
            ? sanitize_text_field( wp_unslash( $_POST['tct_group'] ) ) : '';
        $search = isset( $_POST['tct_search'] ) && is_string( $_POST['tct_search'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the handler's existing check_admin_referer guard.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This handler already verifies its form nonce before using these fields.
            ? sanitize_text_field( wp_unslash( $_POST['tct_search'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the handler's existing check_admin_referer guard.
        $view = isset( $_POST['tct_view'] ) && is_string( $_POST['tct_view'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the handler's existing check_admin_referer guard.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- This handler already verifies its form nonce before using these fields.
            ? sanitize_key( wp_unslash( $_POST['tct_view'] ) ) : 'managed'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the handler's existing check_admin_referer guard.
        if ( ! in_array( $view, array( 'managed', 'pending', 'all' ), true ) ) {
            $view = 'managed';
        }
        wp_safe_redirect( TCT_Request_Admin::admin_url( 'routing', array(
            'tct_group' => $group,
            'tct_view' => $view,
            'tct_search' => substr( $search, 0, 120 ),
            'tct_notice' => $message,
        ) ) );
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ) );
        }
        $installed = TaxoCommerce_Templates::installed();
        $enabled = (bool) TaxoCommerce_Templates::policies_enabled();
        // Managed is the primary work view. The full WooCommerce template
        // inventory is only discovered when explicitly requested.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view selection.
        $view = isset( $_GET['tct_view'] ) && is_string( $_GET['tct_view'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
            ? sanitize_key( wp_unslash( $_GET['tct_view'] ) ) : 'managed';
        if ( ! in_array( $view, array( 'managed', 'pending', 'all' ), true ) ) {
            $view = 'managed';
        }
        $items = self::items( 'all' === $view );
        $request_defs = TCT_Request_Registry::definitions( 'all' === $view );
        $designs = TCT_Designs::all();
        $mapping = array();
        if ( $installed ) {
            foreach ( TCT_Router::rows() as $row ) {
                $mapping[ $row->template_key ] = $row;
            }
        }
        $files = TCT_Router::available_files();
        $groups = array( 'all' => __( 'Todas las peticiones', 'taxocommerce-templates' ) );
        foreach ( $items as $item ) {
            $groups[ $item['group'] ] = $item['group'];
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- UI filters are read-only.
        $group = isset( $_GET['tct_group'] ) && is_string( $_GET['tct_group'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
            ? sanitize_text_field( wp_unslash( $_GET['tct_group'] ) ) : 'all';
        if ( ! isset( $groups[ $group ] ) ) {
            $group = 'all';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- UI filters are read-only.
        $search = isset( $_GET['tct_search'] ) && is_string( $_GET['tct_search'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
            ? substr( sanitize_text_field( wp_unslash( $_GET['tct_search'] ) ), 0, 120 ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- UI pagination is read-only.
        $page = isset( $_GET['tct_paged'] ) ? max( 1, absint( $_GET['tct_paged'] ) ) : 1;
        $visible = self::visible( $items, $mapping, $view, $group, $search );
        // A created design no longer needs another "pending" entry.
        if ( 'pending' === $view ) {
            foreach ( $designs as $design ) {
                unset( $visible[ $design['route'] ] );
            }
        }
        $total = count( $visible );
        $page_size = 40;
        $visible = array_slice( $visible, ( $page - 1 ) * $page_size, $page_size, true );

        echo '<div class="wrap tct-routing-admin">';
        echo '<h2>' . esc_html__( 'Enrutamiento de plantillas', 'taxocommerce-templates' ) . '</h2>';
        echo '<p>' . esc_html__( 'Selecciona qué archivo usa cada petición de WordPress, WooCommerce o rol SEO. Las asociaciones se guardan en seo_templates, sin modificar archivos PHP.', 'taxocommerce-templates' ) . '</p>';
        echo '<div class="notice notice-' . ( $enabled ? 'success' : 'warning' ) . ' inline"><p><strong>';
        echo esc_html( $enabled ? __( 'Enrutador TaxoCommerce habilitado.', 'taxocommerce-templates' ) : __( 'Enrutador TaxoCommerce desactivado.', 'taxocommerce-templates' ) );
        echo '</strong> ';
        echo $enabled
            ? esc_html__( 'Las rutas especializadas y el tema pueden tener prioridad; esta tabla muestra configuraciones, no una ejecución comprobada.', 'taxocommerce-templates' )
            : esc_html__( 'Puedes guardar relaciones, pero no sustituirán la plantilla pública mientras el enrutador esté desactivado.', 'taxocommerce-templates' );
        echo '</p></div>';
        if ( ! $installed ) {
            echo '<div class="notice notice-error inline">' . '<p>' . esc_html__( 'Las tablas de plantillas no están disponibles; no se pueden guardar asociaciones. El interruptor superior sigue funcionando.', 'taxocommerce-templates' ) . '</p>' . '</div>';
        }

        $managed_count = count( self::visible( $items, $mapping, 'managed' ) );
        $pending_items = self::visible( $items, $mapping, 'pending' );
        foreach ( $designs as $design ) {
            if ( isset( $items[ $design['route'] ] ) ) {
                ++$managed_count;
                unset( $pending_items[ $design['route'] ] );
            }
        }
        $pending_count = count( $pending_items );
        echo '<nav class="tct-routing-views" aria-label="' . esc_attr__( 'Vista de enrutamiento', 'taxocommerce-templates' ) . '">';
        foreach ( array(
            'managed' => __( 'Mis plantillas', 'taxocommerce-templates' ) . ' (' . $managed_count . ')',
            'pending' => __( 'Por configurar', 'taxocommerce-templates' ) . ' (' . $pending_count . ')',
            'all' => __( 'Todas', 'taxocommerce-templates' ) . ( 'all' === $view ? ' (' . count( $items ) . ')' : '' ),
        ) as $code => $label ) {
            $url = TCT_Request_Admin::admin_url( 'routing', array(
                'tct_view' => $code,
                'tct_search' => $search,
            ) );
            echo '<a class="tct-routing-view ' . ( $view === $code ? 'is-active' : '' ) . '" href="' .
                esc_url( $url ) . '"' . ( $view === $code ? ' aria-current="page"' : '' ) . '>' .
                esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        echo '<p class="description">' . esc_html( 'managed' === $view
            ? __( 'Archivo asignado / respaldo', 'taxocommerce-templates' ) . ' · ' . __( 'Inventario completo, incluidos archivos internos WooCommerce y rutas todavía no configuradas.', 'taxocommerce-templates' )
            : ( 'pending' === $view
                ? __( 'Tipos principales que aún no tienen una plantilla activa. Los fragmentos internos de WooCommerce están en «Todas».', 'taxocommerce-templates' )
                : __( 'Inventario completo, incluidos archivos internos WooCommerce y rutas todavía no configuradas.', 'taxocommerce-templates' ) ) ) . '</p>';

        echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="tct-routing-filters">';
        echo '<input type="hidden" name="page" value="taxocommerce-templates"><input type="hidden" name="tab" value="routing">';
        echo '<input type="hidden" name="tct_view" value="' . esc_attr( $view ) . '">';
        echo '<label for="tct-routing-group">' . esc_html__( 'Familia', 'taxocommerce-templates' ) . '</label>' . '<select id="tct-routing-group" name="tct_group">';
        foreach ( $groups as $code => $label ) {
            echo '<option value="' . esc_attr( $code ) . '" ' . selected( $group, $code, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select>' . '<label for="tct-routing-search">' . esc_html__( 'Buscar', 'taxocommerce-templates' ) . '</label>';
        echo '<input id="tct-routing-search" name="tct_search" type="search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Rol, petición o archivo', 'taxocommerce-templates' ) . '">';
        submit_button( __( 'Filtrar', 'taxocommerce-templates' ), 'secondary', 'submit', false );
        echo '</form>';
        $design_count = 0;
        if ( 'pending' !== $view ) {
            foreach ( $designs as $design ) {
                if ( ! isset( $items[ $design['route'] ] ) ) { continue; }
                if ( 'all' !== $group && $items[ $design['route'] ]['group'] !== $group ) { continue; }
                if ( '' !== $search && false === stripos(
                    $design['name'] . ' ' . $design['route'] . ' ' . implode( ' ', $design['countries'] ), $search
                ) ) { continue; }
                ++$design_count;
            }
        }
        echo '<p><strong>' . (int) ( $total + $design_count ) . '</strong> ' . esc_html(
            'managed' === $view ? __( 'plantillas y rutas propias', 'taxocommerce-templates' ) : ( 'pending' === $view ? __( 'tipos pendientes', 'taxocommerce-templates' ) : __( 'opciones y plantillas', 'taxocommerce-templates' ) )
        ) . '. <a href="' . esc_url( TCT_Request_Admin::admin_url( 'designer' ) ) .
            '">' . esc_html__( 'Ir al Diseñador de plantillas', 'taxocommerce-templates' ) . '</a></p>';
        TCT_Designs::render_routes( $view, $items, $search, $group );
        if ( ! $total && 'managed' === $view ) {
            echo '<p>' . esc_html__( 'Aún no tienes plantillas asignadas y activas.', 'taxocommerce-templates' ) . ' <a href="' .
                esc_url( TCT_Request_Admin::admin_url( 'routing', array( 'tct_view' => 'pending' ) ) ) .
                '">' . esc_html__( 'Elegir el primer tipo de contenido para configurar', 'taxocommerce-templates' ) . '</a>.</p>';
        }

        if ( $total ) {
        echo '<h3>' . esc_html( 'managed' === $view ? __( 'Rutas heredadas existentes', 'taxocommerce-templates' ) : __( 'Catálogo de peticiones', 'taxocommerce-templates' ) ) . '</h3>';
        echo '<div class="tct-routing-scroll"><table class="widefat striped tct-routing-table"><thead><tr>';
        echo '<th>' . esc_html__( 'Petición WordPress / WooCommerce', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Rol SEO', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Archivo / plantilla', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Estado y origen', 'taxocommerce-templates' ) . '</th>' . '<th>' . esc_html__( 'Diseñador', 'taxocommerce-templates' ) . '</th>';
        echo '</tr></thead><tbody>';
        if ( ! $visible ) {
            echo '<tr>' . '<td colspan="5">' . esc_html__( 'No hay rutas que coincidan con el filtro.', 'taxocommerce-templates' ) . '</td>' . '</tr>';
        }
        foreach ( $visible as $key => $item ) {
            $row = isset( $mapping[ $key ] ) ? $mapping[ $key ] : null;
            $selected = $row ? (string) $row->template_file : '';
            $valid = '' !== $selected && (bool) TCT_Router::path( $selected );
            $active = $row && (int) $row->is_active;
            $editor_file = $valid ? $selected : ( 'affiliate' === $key && TCT_Router::path( 'template-affiliate.php' ) ? 'template-affiliate.php' : '' );
            $editor_url = TCT_Request_Admin::admin_url( 'editor', array(
                'tct_source' => $editor_file,
                // The code editor auto-associates only registered request
                // keys. SEO page roles are assigned in this routing table.
                'tct_assign' => 'affiliate' !== $key && isset( $request_defs[ $key ] ) ? $key : '',
            ) );
            echo '<tr><td><strong>' . esc_html( $item['label'] ) . '</strong>';
            echo '<br><code>' . esc_html( $key ) . '</code><br><small>' . esc_html( $item['group'] ) . '</small>';
            if ( '' !== $item['native'] ) {
                echo '<br><small>WordPress: <code>' . esc_html( $item['native'] ) . '</code></small>';
            }
            echo '</td><td>';
            if ( '' !== $item['role'] ) {
                echo '<code>' . esc_html( $item['role'] ) . '</code>';
            } else {
                echo esc_html__( 'Automático / sin rol SEO', 'taxocommerce-templates' );
            }
            echo '</td>';
            echo '<td>';
            echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
            wp_nonce_field( 'tct_save_route_mapping' );
            echo '<input type="hidden" name="action" value="tct_save_route_mapping">';
            echo '<input type="hidden" name="route_key" value="' . esc_attr( $key ) . '">';
            echo '<input type="hidden" name="tct_group" value="' . esc_attr( $group ) . '">';
            echo '<input type="hidden" name="tct_view" value="' . esc_attr( $view ) . '">';
            echo '<input type="hidden" name="tct_search" value="' . esc_attr( $search ) . '">';
            echo '<select name="template_file" aria-label="Plantilla para ' . esc_attr( $item['label'] ) . '" ' . disabled( ! $installed, true, false ) . '>';
            echo '<option value="">' . esc_html__( 'WordPress / Tema (sin asignación)', 'taxocommerce-templates' ) . '</option>';
            if ( '' !== $selected && ! in_array( $selected, $files, true ) ) {
                echo '<option selected disabled value="' . esc_attr( $selected ) . '">' . esc_html( $selected . ' (no disponible)' ) . '</option>';
            }
            foreach ( $files as $file ) {
                echo '<option value="' . esc_attr( $file ) . '" ' . selected( $file, $selected, false ) . '>' . esc_html( $file ) . '</option>';
            }
            echo '</select> ';
            submit_button( __( 'Guardar', 'taxocommerce-templates' ), 'secondary', 'submit', false, $installed ? array() : array( 'disabled' => 'disabled' ) );
            echo '</form></td><td>';
            if ( 'affiliate' === $key && ( ! $active || '' === $selected ) ) {
                echo '<strong>' . esc_html__( 'Por configurar', 'taxocommerce-templates' ) . '</strong>';
                echo '<br><code>template-affiliate.php</code><br><small>' . esc_html__( 'Archivo asignado / respaldo', 'taxocommerce-templates' ) . ': <code>template-product.php</code> / <code>template-pilot-vevor.php</code></small>';
            } elseif ( ! $active || '' === $selected ) {
                echo '' !== $selected
                    ? '<strong>Sin activar; archivo guardado</strong>'
                    : '<strong>Sin asignar: WordPress / Tema</strong>';
            } elseif ( ! $valid ) {
                echo '<strong class="tct-routing-error">' . esc_html__( 'Archivo no encontrado', 'taxocommerce-templates' ) . '</strong>';
            } elseif ( ! $enabled ) {
                echo '<strong>' . esc_html__( 'Configurado; motor desactivado', 'taxocommerce-templates' ) . '</strong>';
            } else {
                echo '<strong>' . esc_html__( 'Asignación activa', 'taxocommerce-templates' ) . '</strong>';
            }
            if ( in_array( $key, array( 'taxonomy_product_cat', 'single_product', 'landing', 'affiliate' ), true ) ) {
                echo '<br>' . '<small>' . esc_html__( 'VEVOR US/DE/NL/FR: ruta especializada con prioridad.', 'taxocommerce-templates' ) . '</small>';
            }
            echo '</td><td>';
            $editing = '';
            foreach ( $designs as $design_id => $design ) {
                if ( $key === (string) $design['route'] ) {
                    $editing = TCT_Request_Admin::admin_url( 'designer', array( 'tct_design' => $design_id ) );
                    break;
                }
            }
            if ( $editing ) {
                echo '<a class="button button-secondary" href="' . esc_url( $editing ) . '">Editar</a> ';
                TCT_Designs::create_form( $key, 'Crear otra plantilla' );
            } else {
                TCT_Designs::create_form( $key, 'pending' === $view ? 'Crear plantilla' : 'Editar');
            }
            echo '<p><a href="' . esc_url( $editor_url ) . '">' . esc_html__( 'Ver archivo PHP', 'taxocommerce-templates' ) . '</a></p>';
            if ( 'affiliate' === $key ) {
                echo '<details><summary>' . esc_html__( 'Ver archivo PHP', 'taxocommerce-templates' ) . ' (ES / US / DE / NL / FR)</summary>';
                foreach ( self::affiliate_renderers() as $renderer ) {
                    if ( TCT_Router::path( $renderer ) ) {
                        echo '<p><a href="' . esc_url( TCT_Request_Admin::admin_url( 'editor', array( 'tct_source' => $renderer ) ) ) . '"><code>' . esc_html( $renderer ) . '</code></a></p>';
                    }
                }
                echo '</details>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
        } // End legacy/pending table.

        $pages = (int) ceil( $total / $page_size );
        if ( $pages > 1 ) {
            echo '<p class="tablenav-pages">';
            for ( $n = 1; $n <= $pages; ++$n ) {
                if ( $n === $page ) {
                    echo ' <strong>' . (int) $n . '</strong> ';
                } else {
                    echo ' <a href="' . esc_url( TCT_Request_Admin::admin_url( 'routing', array(
                        'tct_group' => $group, 'tct_search' => $search, 'tct_view' => $view, 'tct_paged' => $n,
                    ) ) ) . '">' . (int) $n . '</a> ';
                }
            }
            echo '</p>';
        }

        echo '<details class="tct-routing-special">' . '<summary>' . esc_html__( 'Excepciones y diagnósticos del enrutamiento', 'taxocommerce-templates' ) . '</summary>';
        echo '<p>' . esc_html__( 'Las rutas VEVOR internacionales pueden ser atendidas por el piloto especializado y el antiguo monolito antes de la tabla general. También tienen rutas propias Dependiente y los componentes WooCommerce por bloques.', 'taxocommerce-templates' ) . '</p>';
        echo '<p>La asignación de una ruta no garantiza que sea la plantilla PHP finalmente ejecutada. Para verificar una URL real deben comprobarse el rol, el país y el filtro <code>template_include</code> del servidor.</p>';
        echo '<p><a href="' . esc_url( TCT_Request_Admin::admin_url( 'audit' ) ) . '">' . esc_html__( 'Abrir auditoría técnica de asociaciones existentes', 'taxocommerce-templates' ) . '</a></p>';
        echo '<p><a href="' . esc_url( TCT_Request_Admin::admin_url( 'roles' ) ) . '">' . esc_html__( 'Gestionar las páginas asignadas a cada rol', 'taxocommerce-templates' ) . '</a></p>';
        echo '</details></div>';
    }
}
