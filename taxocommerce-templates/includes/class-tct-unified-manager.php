<?php
/**
 * Unified admin surface for the existing Templates tools.
 *
 * Keeps the previous handlers, associations and editor intact. Old
 * ?tab=requests|roles|editor|composer URLs expand their matching section.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Unified_Manager {
    public static function sections() {
        return array(
            'composer' => array(
                'label' => 'Diseñar plantilla por módulos',
                'help'  => 'Selecciona cualquier petición o rol de Enrutamiento y configura sus diseños por mercado y dispositivo.',
            ),
            'editor' => array(
                'label' => 'Biblioteca y archivos PHP',
                'help'  => 'Crear, duplicar, descargar o editar archivos clásicos de plantilla.',
            ),
        );
    }

    /**
     * Use the same complete registry as the routing screen, including
     * WooCommerce fragments and existing custom assignments.
     */
    public static function render_design_selector() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only inventory view.
        $view = isset( $_GET['tct_design_view'] ) && is_string( $_GET['tct_design_view'] )
            ? sanitize_key( wp_unslash( $_GET['tct_design_view'] ) ) : 'managed'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized navigation, no state changes.
        if ( ! in_array( $view, array( 'managed', 'pending', 'all' ), true ) ) {
            $view = 'managed';
        }

        // Match Enrutamiento: the expensive WooCommerce file inventory is
        // loaded only when the administrator explicitly selects "Todas".
        $items   = TCT_Routing_Admin::items( 'all' === $view );
        $designs = TCT_Designs::all();
        $mapping = array();
        if ( TaxoCommerce_Templates::installed() ) {
            foreach ( TCT_Router::rows() as $row ) {
                $mapping[ $row->template_key ] = $row;
            }
        }

        $groups = array( 'all' => __( 'Todas las peticiones', 'taxocommerce-templates' ) );
        foreach ( $items as $item ) {
            $groups[ $item['group'] ] = $item['group'];
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only family filter.
        $group = isset( $_GET['tct_design_group'] ) && is_string( $_GET['tct_design_group'] )
            ? sanitize_text_field( wp_unslash( $_GET['tct_design_group'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized navigation, no state changes.
        if ( ! isset( $groups[ $group ] ) ) {
            $group = 'all';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
        $search = isset( $_GET['tct_design_search'] ) && is_string( $_GET['tct_design_search'] )
            ? substr( sanitize_text_field( wp_unslash( $_GET['tct_design_search'] ) ), 0, 120 ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized navigation, no state changes.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
        $page = isset( $_GET['tct_design_page'] ) && is_scalar( $_GET['tct_design_page'] )
            ? max( 1, absint( $_GET['tct_design_page'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized navigation, no state changes.

        $by_route = array();
        foreach ( $designs as $id => $design ) {
            if ( ! is_array( $design ) || empty( $design['route'] ) ) {
                continue;
            }
            $by_route[ (string) $design['route'] ][ $id ] = $design;
        }

        $visible = TCT_Routing_Admin::visible( $items, $mapping, $view, $group, $search );
        // Existing visual drafts appear in "Mis plantillas" even if they
        // have no active PHP mapping. Do not duplicate their routing rows.
        foreach ( $by_route as $route => $route_designs ) {
            if ( ! isset( $items[ $route ] ) ) {
                continue;
            }
            if ( 'pending' === $view ) {
                unset( $visible[ $route ] );
                continue;
            }
            if ( 'managed' !== $view ) {
                continue;
            }
            $item = $items[ $route ];
            if ( ( 'all' === $group || $group === $item['group'] )
                && ( '' === $search || false !== stripos(
                    $route . ' ' . $item['label'] . ' ' . $item['native'] . ' ' . $item['group'],
                    $search
                ) ) ) {
                $visible[ $route ] = $item;
            }
        }

        echo '<h2>' . esc_html__( 'Seleccionar plantilla', 'taxocommerce-templates' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Las mismas peticiones y roles de Enrutamiento aparecen aquí como entradas. Los diseños son borradores hasta que se configuran y activan explícitamente.', 'taxocommerce-templates' ) . '</p>';
        echo '<nav class="tct-routing-views" aria-label="' . esc_attr__( 'Vista de enrutamiento', 'taxocommerce-templates' ) . '">';
        foreach ( array(
            'managed' => __( 'Mis plantillas', 'taxocommerce-templates' ),
            'pending' => __( 'Por configurar', 'taxocommerce-templates' ),
            'all'     => __( 'Todas', 'taxocommerce-templates' ),
        ) as $code => $label ) {
            $url = TCT_Request_Admin::admin_url( 'designer', array(
                'tct_design_view' => $code,
                'tct_design_search' => $search,
            ) );
            echo '<a class="button ' . ( $view === $code ? 'button-primary' : 'button-secondary' ) .
                '" href="' . esc_url( $url ) . '"' .
                ( $view === $code ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a> ';
        }
        echo '</nav>';

        echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="tct-routing-filters">';
        echo '<input type="hidden" name="page" value="taxocommerce-templates">';
        echo '<input type="hidden" name="tab" value="designer">';
        echo '<input type="hidden" name="tct_design_view" value="' . esc_attr( $view ) . '">';
        echo '<label for="tct-design-group">' . esc_html__( 'Familia', 'taxocommerce-templates' ) . '</label> ';
        echo '<select name="tct_design_group" id="tct-design-group">';
        foreach ( $groups as $code => $label ) {
            echo '<option value="' . esc_attr( $code ) . '" ' . selected( $group, $code, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select> <label for="tct-design-search">' . esc_html__( 'Buscar', 'taxocommerce-templates' ) . '</label> ';
        echo '<input type="search" id="tct-design-search" name="tct_design_search" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Rol, petición o archivo', 'taxocommerce-templates' ) . '"> ';
        submit_button( __( 'Filtrar', 'taxocommerce-templates' ), 'secondary', 'submit', false );
        echo '</form>';

        $total = count( $visible );
        $page_size = 40;
        $pages = max( 1, (int) ceil( $total / $page_size ) );
        $page = min( $page, $pages );
        $visible = array_slice( $visible, ( $page - 1 ) * $page_size, $page_size, true );
        echo '<p><strong>' . (int) $total . '</strong> ' . esc_html__( 'plantillas y rutas', 'taxocommerce-templates' ) . '</p>';
        echo '<div class="tct-routing-scroll"><table class="widefat striped tct-design-routes">';
        echo '<thead><tr><th>' . esc_html__( 'Petición / rol', 'taxocommerce-templates' ) .
            '</th><th>' . esc_html__( 'Archivo PHP', 'taxocommerce-templates' ) .
            '</th><th>' . esc_html__( 'Estado', 'taxocommerce-templates' ) .
            '</th><th>' . esc_html__( 'Editor', 'taxocommerce-templates' ) . '</th></tr></thead><tbody>';
        if ( ! $visible ) {
            echo '<tr><td colspan="4">' . esc_html__( 'No hay rutas que coincidan con el filtro.', 'taxocommerce-templates' ) . '</td></tr>';
        }
        foreach ( $visible as $route => $item ) {
            $row = isset( $mapping[ $route ] ) ? $mapping[ $route ] : null;
            $file = $row ? (string) $row->template_file : '';
            $is_active = $row && ! empty( $row->is_active ) && '' !== $file;
            $current_designs = isset( $by_route[ $route ] ) ? $by_route[ $route ] : array();
            echo '<tr><td><strong>' . esc_html( $item['label'] ) . '</strong><br><code>' .
                esc_html( $route ) . '</code><br><small>' . esc_html( $item['group'] ) . '</small></td>';
            echo '<td>' . ( '' !== $file ? '<code>' . esc_html( $file ) . '</code>' : esc_html__( 'Sin asignar: WordPress / Tema', 'taxocommerce-templates' ) ) . '</td>';
            echo '<td>';
            if ( $is_active ) {
                echo esc_html__( 'Asignación activa', 'taxocommerce-templates' );
            } elseif ( $current_designs ) {
                echo esc_html__( 'Borrador / sin activar', 'taxocommerce-templates' );
            } else {
                echo esc_html__( 'Por configurar', 'taxocommerce-templates' );
            }
            echo '</td><td>';
            foreach ( $current_designs as $id => $design ) {
                $link = TCT_Request_Admin::admin_url( 'designer', array( 'tct_design' => $id ) );
                echo '<a class="button button-secondary" href="' . esc_url( $link ) . '">' .
                    esc_html__( 'Editar', 'taxocommerce-templates' ) . ': ' . esc_html( (string) $design['name'] ) . '</a> ';
            }
            TCT_Designs::create_form( $route, $current_designs ? __( 'Crear otra plantilla', 'taxocommerce-templates' ) : __( 'Crear plantilla', 'taxocommerce-templates' ) );
            if ( '' !== $file ) {
                $editor_url = TCT_Request_Admin::admin_url( 'editor', array( 'tct_source' => $file ) );
                echo ' <a href="' . esc_url( $editor_url ) . '">' . esc_html__( 'Ver archivo PHP', 'taxocommerce-templates' ) . '</a>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';

        if ( $pages > 1 ) {
            echo '<p class="tablenav-pages">';
            for ( $n = 1; $n <= $pages; ++$n ) {
                if ( $n === $page ) {
                    echo ' <strong>' . (int) $n . '</strong> ';
                } else {
                    $url = TCT_Request_Admin::admin_url( 'designer', array(
                        'tct_design_view' => $view,
                        'tct_design_group' => $group,
                        'tct_design_search' => $search,
                        'tct_design_page' => $n,
                    ) );
                    echo ' <a href="' . esc_url( $url ) . '">' . (int) $n . '</a> ';
                }
            }
            echo '</p>';
        }
        echo '<p class="description">' . esc_html__( 'Las rutas internacionales VEVOR pueden usar un controlador especializado con prioridad; esta lista refleja configuraciones y no garantiza el archivo finalmente ejecutado.', 'taxocommerce-templates' ) . '</p>';
        echo '<h3>' . esc_html__( 'Compositor FRONT existente', 'taxocommerce-templates' ) . '</h3>';
    }

    public static function render( $focus = 'manager' ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ) );
        }
        // Route-specific Edit buttons always open that exact saved design.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only design selection, no state change.
        $design_id = isset( $_GET['tct_design'] ) && is_string( $_GET['tct_design'] )
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
            ? sanitize_text_field( wp_unslash( $_GET['tct_design'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only sanitized navigation, no state changes.
        if ( '' !== $design_id ) {
            TCT_Designs::render( $design_id );
            return;
        }
        $sections = self::sections();
        if ( ! isset( $sections[ $focus ] ) ) {
            // A routing row can open the designer with the selected PHP file.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
            $focus = ( isset( $_GET['tct_source'] ) || isset( $_GET['tct_assign'] ) ) ? 'editor' : 'composer';
        }
        $front_file = '';
        if ( TaxoCommerce_Templates::installed() ) {
            foreach ( TCT_Router::rows() as $row ) {
                if ( 'front_page' === $row->template_key ) {
                    $front_file = (string) $row->template_file;
                    break;
                }
            }
        }
        echo '<div class="wrap tct-unified-manager">';
        echo '<p class="description">Selecciona una plantilla del catálogo de Enrutamiento o trabaja con sus archivos PHP. Para decidir qué rol o petición utiliza cada plantilla, utiliza <a href="' . esc_url( TCT_Request_Admin::admin_url( 'routing' ) ) . '">Enrutamiento</a>.</p>';

        if ( '' !== $front_file ) {
            echo '<div class="tct-manager-current">';
            echo '<strong>Plantilla FRONT existente</strong> · Rol <code>front_page</code> · Archivo <code>' . esc_html( $front_file ) . '</code>';
            echo ' · <a href="' . esc_url( TCT_Request_Admin::admin_url( 'editor', array( 'tct_source' => $front_file ) ) ) . '">Ver archivo</a>';
            echo '</div>';
        }

        foreach ( $sections as $key => $section ) {
            if ( $focus !== $key ) {
                // Deliberately lazy: do not execute the potentially expensive
                // SQL/page inventories or load PHP code-editor content when the
                // administrator is working in another section.
                echo '<a class="tct-manager-section tct-manager-section-link" id="tct-manager-' .
                    esc_attr( $key ) . '" href="' . esc_url( TCT_Request_Admin::admin_url( $key ) ) . '">';
                echo '<span class="tct-manager-section-title">' . esc_html( $section['label'] ) . '</span>';
                echo '<span class="tct-manager-section-help">' . esc_html( $section['help'] ) . '</span>';
                echo '</a>';
                continue;
            }
            echo '<details id="tct-manager-' . esc_attr( $key ) . '" class="tct-manager-section" open>';
            echo '<summary><span class="tct-manager-section-title">' . esc_html( $section['label'] ) . '</span><span class="tct-manager-section-help">' . esc_html( $section['help'] ) . '</span></summary>';
            echo '<div class="tct-manager-section-content">';
            switch ( $key ) {
                case 'composer':
                    self::render_design_selector();
                    TCT_Front_Composer::render( true );
                    break;
                case 'editor':
                    TCT_Template_Editor::render( true );
                    break;
            }
            echo '</div></details>';
        }
        echo '</div>';
    }
}
