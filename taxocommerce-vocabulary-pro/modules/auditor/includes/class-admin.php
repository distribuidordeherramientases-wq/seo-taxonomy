<?php
/**
 * Native WordPress administration for the independent content Auditor.
 */

namespace TaxoCommerce\Auditor;

defined( 'ABSPATH' ) || exit;

final class Admin {
    private static $monitor_enqueued = false;

    public static function register() {
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_action( 'admin_post_taxocommerce_auditor_action', array( __CLASS__, 'handle_action' ) );
        add_action( 'admin_post_taxocommerce_auditor_export', array( __CLASS__, 'handle_export' ) );
        add_action( 'wp_ajax_taxocommerce_auditor_watch', array( __CLASS__, 'handle_watch' ) );
    }

    public static function enqueue( $hook ) {
        if ( false === strpos( (string) $hook, Plugin::MENU_SLUG ) && false === strpos( (string) $hook, \TCV_Pro::SLUG ) ) {
            return;
        }
        wp_enqueue_style(
            'taxocommerce-auditor-admin',
            plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/taxocommerce-auditor.php' ),
            array(),
            Plugin::VERSION
        );
        self::enqueue_monitor();
    }

    /**
     * Enqueue the footer worker from the admin hook OR the actual Auditor
     * screen. WordPress custom menu hosts may use a different screen hook.
     */
    private static function enqueue_monitor() {
        if ( self::$monitor_enqueued ) {
            return;
        }
        self::$monitor_enqueued = true;
        wp_enqueue_script(
            'taxocommerce-auditor-watch',
            plugins_url( 'assets/admin-watch.js', dirname( __DIR__ ) . '/taxocommerce-auditor.php' ),
            array(),
            Plugin::VERSION,
            true
        );
        wp_localize_script(
            'taxocommerce-auditor-watch',
            'taxocommerceAuditorWatch',
            array(
                'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'taxocommerce_auditor_watch' ),
                'latest'   => __( 'Último lote', 'taxocommerce-vocabulary-pro' ),
                'none'       => __( 'Sin datos', 'taxocommerce-vocabulary-pro' ),
                'continuous' => __( 'Ejecución automática con regulación adaptativa de carga.', 'taxocommerce-vocabulary-pro' ),
                'nextBatch'  => __( 'Próximo lote', 'taxocommerce-vocabulary-pro' ),
                'duration'   => __( 'Duración', 'taxocommerce-vocabulary-pro' ),
                'cpu'        => __( 'CPU PHP', 'taxocommerce-vocabulary-pro' ),
                'failure'    => __( 'No se pudo procesar el siguiente lote. Comprueba la conexión; el sistema lo reintentará.', 'taxocommerce-vocabulary-pro' ),
            )
        );
    }

    private static function guard() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'No tienes permisos para consultar Auditor.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 403 ) );
        }
    }

    private static function state_label( $status ) {
        $labels = array(
            'queued'       => __( 'En cola', 'taxocommerce-vocabulary-pro' ),
            'running'      => __( 'En curso', 'taxocommerce-vocabulary-pro' ),
            'completed'    => __( 'Completado', 'taxocommerce-vocabulary-pro' ),
            'paused'       => __( 'Pausado', 'taxocommerce-vocabulary-pro' ),
            'error'        => __( 'Error', 'taxocommerce-vocabulary-pro' ),
            'unavailable'  => __( 'Fuente no disponible', 'taxocommerce-vocabulary-pro' ),
        );
        return $labels[ $status ] ?? __( 'Sin ejecutar', 'taxocommerce-vocabulary-pro' );
    }

    private static function scope_link( $scope ) {
        return add_query_arg( array( 'page' => Plugin::MENU_SLUG, 'auditor_scope' => $scope ), admin_url( 'admin.php' ) );
    }

    private static function action_form( $scope, $task, $label, $primary = false ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="taxocommerce_auditor_action">';
        echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
        echo '<input type="hidden" name="task" value="' . esc_attr( $task ) . '">';
        wp_nonce_field( 'taxocommerce_auditor_action_' . $scope );
        echo '<button type="submit" class="' . esc_attr( $primary ? 'button button-primary' : 'button' ) . '">' . esc_html( $label ) . '</button>';
        echo '</form>';
    }

    private static function filter_form( $scope, $label ) {
        $state = Runner::state( $scope );
        $filters = Runner::sanitize_filters( $scope, (array) ( $state['filters'] ?? array() ) );
        echo '<div class="taxocommerce-auditor-filter-wrap">' . '<p>' . '<strong>' . esc_html__( 'Auditoría filtrada', 'taxocommerce-vocabulary-pro' ) . '</strong>' . ' ' . esc_html__( '· revisión rápida de una muestra o búsqueda concreta.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<form class="taxocommerce-auditor-filter" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="taxocommerce_auditor_action">';
        echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
        echo '<input type="hidden" name="task" value="start">';
        wp_nonce_field( 'taxocommerce_auditor_action_' . $scope );
        echo '<label>' . esc_html__( 'Buscar', 'taxocommerce-vocabulary-pro' ) . ' <input type="text" name="search" value="' . esc_attr( $filters['search'] ) . '" placeholder="' . esc_attr__( 'Título o ID', 'taxocommerce-vocabulary-pro' ) . '"></label>';
        if ( 'products' === $scope ) {
            $categories = get_terms( array( 'taxonomy'=>'product_cat', 'hide_empty'=>false, 'number'=>250, 'orderby'=>'name', 'order'=>'ASC' ) );
            if ( is_wp_error( $categories ) ) {
                $categories = array();
            }
            echo '<label>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' ) . ' ' . '<select name="category_id">' . '<option value="0">' . esc_html__( 'Todas', 'taxocommerce-vocabulary-pro' ) . '</option>';
            foreach ( $categories as $category ) {
                echo '<option value="' . esc_attr( $category->term_id ) . '" ' . selected( $filters['category_id'], $category->term_id, false ) . '>' . esc_html( $category->name ) . '</option>';
            }
            echo '</select></label>';
        }
        echo '<label>' . esc_html__( 'Máximo', 'taxocommerce-vocabulary-pro' ) . ' ' . '<select name="rows">';
        foreach ( array(10,25,50,100,250) as $n ) {
            echo '<option value="' . esc_attr( $n ) . '" ' . selected( $filters['rows'], $n, false ) . '>' . esc_html( $n ) . '</option>';
        }
        echo '</select></label>';
        echo '<button type="submit" class="button">' . esc_html( $label ) . '</button>';
        echo '</form></div>';
    }

    private static function render_scope_controls( $scope ) {
        $state  = Runner::state( $scope );
        $report = Runner::report( $scope );
        $status = (string) ( $state['status'] ?? '' );
        $count = isset( $state['processed'] ) ? absint( $state['processed'] ) : 0;
        $expected = isset( $state['total'] ) ? absint( $state['total'] ) : null;
        $has_improvement = 'products' === $scope && has_action( 'taxocommerce_auditor_render_product_improvement' );
        $unified = $has_improvement && apply_filters( 'taxocommerce_auditor_unified_product_controls', false );
        $audit_active = in_array( $status, array( 'queued', 'running', 'paused' ), true );

        echo '<section class="card taxocommerce-auditor-scope-controls">';
        echo '<div class="taxocommerce-auditor-scope-status"><div>';
        echo '<h2> ' . esc_html__( 'Auditoría de', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( Runner::scopes()[ $scope ] ) . '</h2>';
        echo '<p><strong> ' . esc_html( $unified ? __( 'Estado de auditoría de solo lectura:', 'taxocommerce-vocabulary-pro' ) : __( 'Estado:', 'taxocommerce-vocabulary-pro' ) ) . '  <span data-tca-status-label>' . esc_html( self::state_label( $status ) ) . '</span>';
        if ( in_array( $status, array( 'queued', 'running', 'paused' ), true ) ) {
            echo ' · <span data-tca-counter>' . esc_html( (string) $count ) . ' / ' . esc_html( null === $expected ? __( 'sin recuento disponible', 'taxocommerce-vocabulary-pro' ) : (string) $expected ) . '</span>';
        }
        echo '</p>';
        if ( in_array( $status, array( 'queued', 'running' ), true ) ) {
            echo '<div class="taxocommerce-auditor-live" data-tca-live data-scope="' . esc_attr( $scope ) . '">';
            echo '<p class="description" data-tca-progress>' . esc_html__( 'Modo automático: los lotes avanzan solos y se ajustan a la carga disponible. Mantén abierta la pestaña.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            echo '<p class="description" role="status" data-tca-warning hidden></p>';
            echo '</div>';
        }
        if ( ! empty( $state['reason'] ) ) {
            echo '<p>' . esc_html( (string) $state['reason'] ) . '</p>';
        }
        echo '</div>';

        if ( $report ) {
            $mode = 'full' === (string) ( $report['run_mode'] ?? '' ) ? __( 'completa', 'taxocommerce-vocabulary-pro' ) : __( 'filtrada', 'taxocommerce-vocabulary-pro' );
            echo '<div class="taxocommerce-auditor-last-run">';
            echo '<strong>' . esc_html( __( 'Último informe', 'taxocommerce-vocabulary-pro' ) ) . '</strong>';
            echo '<span>' . esc_html( (string) ( $report['completed_gmt'] ?? '' ) ) . ' UTC</span>';
            echo '<span>' . esc_html( ucfirst( $mode ) ) . ' · ' . esc_html( (string) absint( $report['processed'] ?? 0 ) ) . ' ' . esc_html__( 'revisados', 'taxocommerce-vocabulary-pro' ) . ' · ' . esc_html( (string) absint( $report['finding_count'] ?? 0 ) ) . ' ' . esc_html__( 'hallazgos', 'taxocommerce-vocabulary-pro' ) . '</span>';
            if ( 'products' === $scope && isset( $report['filters'] ) ) {
                $category_id = absint( $report['filters']['category_id'] ?? 0 );
                $category = $category_id ? get_term( $category_id, 'product_cat' ) : null;
                $label = $category_id ? ( ! is_wp_error( $category ) && isset( $category->name ) ? $category->name : '#' . $category_id ) : __( 'Todas', 'taxocommerce-vocabulary-pro' );
                echo '<span>' . esc_html( 'audit_improve' === ( $report['source_workflow'] ?? '' ) ? __( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) : __( 'Solo auditar', 'taxocommerce-vocabulary-pro' ) ) . '</span>';
                echo '<span>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( $label ) . '</span>';
                if ( ! empty( $report['filters']['search'] ) ) {
                    echo '<span>' . esc_html__( 'Producto o ID', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) $report['filters']['search'] ) . '</span>';
                }
            }
            $export_args = array( 'action' => 'taxocommerce_auditor_export', 'scope' => $scope );
            if ( 'products' === $scope && ! empty( $report['source_run_id'] ) ) {
                $export_args['run'] = $report['source_run_id'];
            }
            $export = wp_nonce_url(
                add_query_arg( $export_args, admin_url( 'admin-post.php' ) ),
                'taxocommerce_auditor_export_' . $scope
            );
            echo '<a class="button" href="' . esc_url( $export ) . '"> ' . esc_html( 'products' === $scope ? __( 'Descargar diagnóstico JSON', 'taxocommerce-vocabulary-pro' ) : __( 'JSON completo', 'taxocommerce-vocabulary-pro' ) ) . '</a>';
            echo '</div>';
        }
        echo '</div>';

        if ( $unified ) {
            echo '<div class="taxocommerce-auditor-unified-products">';
            do_action( 'taxocommerce_auditor_render_product_improvement', $state, $report, $audit_active, Workload::speed( $scope ) );
            echo '</div>';
            if ( $report && ! $audit_active ) {
                echo '<section class="tcv-audit-corrections">';
                self::render_product_diagnostic( $report );
                do_action( 'taxocommerce_auditor_render_product_corrections', $report );
                echo '</section>';
            }
            if ( in_array( $status, array( 'queued', 'running' ), true ) ) {
                echo '<div class="taxocommerce-auditor-process-actions">';
                self::action_form( $scope, 'pause', __( 'Pausar auditoría de solo lectura', 'taxocommerce-vocabulary-pro' ) );
                echo '</div>';
            } elseif ( 'paused' === $status ) {
                echo '<div class="taxocommerce-auditor-process-actions">';
                self::action_form( $scope, 'resume', __( 'Reanudar auditoría de solo lectura', 'taxocommerce-vocabulary-pro' ) );
                echo '</div>';
            }
            echo '</section>';
            return;
        }

        // Each audit scope has its own persisted workload setting. The form
        // neither resets the active run nor changes other scopes.
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="taxocommerce-auditor-workload">';
        echo '<input type="hidden" name="action" value="taxocommerce_auditor_action">';
        echo '<input type="hidden" name="scope" value="' . esc_attr( $scope ) . '">';
        echo '<input type="hidden" name="task" value="speed">';
        wp_nonce_field( 'taxocommerce_auditor_action_' . $scope );
        echo '<label for="taxocommerce-auditor-speed"><strong>' . esc_html__( 'Velocidad de auditoría', 'taxocommerce-vocabulary-pro' ) . '</strong></label> ';
        echo '<select id="taxocommerce-auditor-speed" name="speed">';
        for ( $speed = 1; $speed <= 5; $speed++ ) {
            echo '<option value="' . esc_attr( (string) $speed ) . '" ' . selected( Workload::speed( $scope ), $speed, false ) . '>'
                . esc_html( (string) $speed . ' · ' . Workload::label( $speed ) ) . '</option>';
        }
        echo '</select> <button type="submit" class="button">' . esc_html__( 'Guardar velocidad', 'taxocommerce-vocabulary-pro' ) . '</button>';
        echo '<p class="description">' . esc_html__( 'El nivel establece la carga máxima. Auditor adapta los lotes según duración, CPU del proceso PHP y memoria disponible. No mide el porcentaje global de CPU del servidor. Cambiarlo no reinicia el progreso.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '</form>';

        // Non-product scopes keep the established native audit controls.
        if ( ! in_array( $status, array( 'queued', 'running', 'paused' ), true ) ) {
            echo '<div class="taxocommerce-auditor-run-modes">';
            echo '<div class="taxocommerce-auditor-full"><p><strong>' . esc_html__( 'Auditoría completa', 'taxocommerce-vocabulary-pro' ) . '</strong></p>';
            self::action_form( $scope, 'start_full', $report ? __( 'Repetir auditoría completa', 'taxocommerce-vocabulary-pro' ) : __( 'Auditar todo', 'taxocommerce-vocabulary-pro' ), true );
            echo '</div>';
            self::filter_form( $scope, $report ? __( 'Repetir filtro', 'taxocommerce-vocabulary-pro' ) : __( 'Auditar filtro', 'taxocommerce-vocabulary-pro' ) );
            echo '</div>';
        }

        if ( in_array( $status, array( 'queued', 'running' ), true ) ) {
            // Next batch is driven automatically by assets/admin-watch.js.
            // Keep the previous 'step' handler for API/backwards compatibility,
            // but remove the manual step button from all five audit screens.
            echo '<div class="taxocommerce-auditor-process-actions">';
            self::action_form( $scope, 'pause', __( 'Pausar', 'taxocommerce-vocabulary-pro' ) );
            echo '</div>';
        } elseif ( 'paused' === $status ) {
            echo '<div class="taxocommerce-auditor-process-actions">';
            self::action_form( $scope, 'resume', __( 'Reanudar', 'taxocommerce-vocabulary-pro' ) );
            echo '</div>';
        }
        echo '</section>';
    }

    public static function render() {
        self::guard();
        // Reliable fallback when the menu is hosted by another plugin and
        // admin_enqueue_scripts receives a non-standard page hook. The script
        // is footer-loaded so registration here remains in time for printing.
        self::enqueue_monitor();
        $scopes = Runner::scopes();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only scope selection.
        $selected = isset( $_GET['auditor_scope'] ) ? sanitize_key( wp_unslash( $_GET['auditor_scope'] ) ) : 'products';
        if ( ! Runner::valid_scope( $selected ) && ! in_array( $selected, array( 'auto-test', 'manual' ), true ) ) {
            $selected = 'products';
        }

        echo '<div class="wrap">';
        \TCV_Pro_Admin::header();
        echo '<p>' . esc_html__( 'Auditoría de calidad y coherencia de contenidos. La mejora de productos es opcional, local y limitada a cambios semánticos respaldados por evidencia.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<p>' . '<strong>' . esc_html__( 'Fuentes:', 'taxocommerce-vocabulary-pro' ) . '</strong>' . ' ' . esc_html__( 'WordPress/WooCommerce nativo, Vocabulary, TaxoCommerce FAQs y contexto local persistido de otros módulos cuando existe. No ejecuta APIs externas durante la auditoría.', 'taxocommerce-vocabulary-pro' ) . '</p>';

        \TCV_Pro_Admin::navigation( 'audit', $selected );

        if ( 'auto-test' === $selected ) {
            Auto_Test::render();
            echo '</div>';
            return;
        }
        if ( 'manual' === $selected ) {
            Manual::render();
            echo '</div>';
            return;
        }

        self::render_scope_controls( $selected );

        $report = Runner::report( $selected );
        if ( $report ) {
            if ( 'products' === $selected ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report tab controls the details disclosure.
                $open = isset( $_GET['auditor_view'] );
                echo '<details class="tcv-audit-detail"' . ( $open ? ' open' : '' ) . '><summary>' . esc_html__( 'Detalle del informe', 'taxocommerce-vocabulary-pro' ) . '</summary>';
            }
            echo '<section class="taxocommerce-auditor-scope-kpis">';
            self::render_kpis( $selected, $report );
            echo '</section>';
            self::render_report( $selected );
            if ( 'products' === $selected ) {
                echo '</details>';
            }
        } else {
            echo '<section class="taxocommerce-auditor-empty-report">';
            echo '<h2> ' . esc_html__( 'KPIs de', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( $scopes[ $selected ] ) . '</h2>';
            echo '<p>' . esc_html__( 'Los KPIs aparecerán aquí en cuanto finalice la primera auditoría de este bloque. Para indicadores representativos del conjunto, utiliza', 'taxocommerce-vocabulary-pro' ) . ' ' . '<strong>' . esc_html__( 'Auditar todo', 'taxocommerce-vocabulary-pro' ) . '</strong>' . '.' . '</p>';
            echo '</section>';
        }

        echo '</div>';
    }

    private static function edit_url( $type, $id ) {
        if ( 'product_cat' === $type || 'category' === $type ) {
            $url = get_edit_term_link( $id, 'product_cat' );
            return is_wp_error( $url ) ? '' : (string) $url;
        }
        if ( 'faq' === $type ) {
            if ( class_exists( '\\TaxoCommerce_FAQs' ) && is_callable( array( '\\TaxoCommerce_FAQs', 'url' ) ) ) {
                return (string) \TaxoCommerce_FAQs::url( array( 'faq_id' => absint( $id ) ) );
            }
            return (string) add_query_arg(
                array( 'page' => 'taxocommerce-core-content', 'tc_type' => 'faqs', 'faq_id' => absint( $id ) ),
                admin_url( 'admin.php' )
            );
        }
        return (string) get_edit_post_link( $id, '' );
    }

    private static function report_url( $scope, $view ) {
        return add_query_arg(
            array(
                'page'          => Plugin::MENU_SLUG,
                'auditor_scope' => $scope,
                'auditor_view'  => $view,
            ),
            admin_url( 'admin.php' )
        );
    }

    private static function entity_url( $row ) {
        return self::edit_url(
            sanitize_key( (string) ( $row['entity_type'] ?? '' ) ),
            absint( $row['entity_id'] ?? 0 )
        );
    }

    /**
     * Optional report view labels registered by trusted installed plugins.
     *
     * Extensions receive the scope, not the report, during registration.
     * Their identifiers must not collide with any native report view.
     */
    private static function extension_views( $scope ) {
        /**
         * Filter additional report view labels.
         *
         * @param array  $extensions Map of view identifiers to translated labels.
         * @param string $scope      Current validated audit scope.
         */
        $extensions = apply_filters( 'taxocommerce_auditor_report_views', array(), $scope );
        $valid = array();
        foreach ( (array) $extensions as $key => $label ) {
            if ( ! is_string( $key ) || '' === $key || sanitize_key( $key ) !== $key ||
                ! is_string( $label ) || '' === trim( $label ) ||
                in_array( $key, array( 'summary', 'quality', 'plan', 'findings', 'context', 'history', 'balance' ), true ) ) {
                continue;
            }
            $valid[ $key ] = $label;
        }
        return $valid;
    }

    private static function render_report( $scope ) {
        self::guard();
        $report = Runner::report( $scope );
        echo '<section class="taxocommerce-auditor-report">';
        echo '<h2>' . esc_html__( 'Detalle del informe', 'taxocommerce-vocabulary-pro' ) . '</h2>';
        if ( ! $report ) {
            echo '<p>' . esc_html__( 'No hay todavía un informe finalizado para este bloque. Ejecuta Auditar y consulta su estado.', 'taxocommerce-vocabulary-pro' ) . '</p>' . '</section>';
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report view selector.
        $view = isset( $_GET['auditor_view'] ) && is_string( $_GET['auditor_view'] ) ? sanitize_key( wp_unslash( $_GET['auditor_view'] ) ) : 'summary';
        $views = array(
            'summary'  => __( 'Resumen', 'taxocommerce-vocabulary-pro' ),
            'quality'  => 'products' === $scope ? __( 'Calidad del dato', 'taxocommerce-vocabulary-pro' ) : __( 'Calidad interna', 'taxocommerce-vocabulary-pro' ),
            'plan'     => __( 'Plan priorizado', 'taxocommerce-vocabulary-pro' ),
            'findings' => __( 'Hallazgos', 'taxocommerce-vocabulary-pro' ),
            'context'  => __( 'Contexto de decisión', 'taxocommerce-vocabulary-pro' ),
            'history'  => __( 'Historial', 'taxocommerce-vocabulary-pro' ),
        );
        if ( 'categories' === $scope ) {
            $views['balance'] = __( 'Reequilibrio', 'taxocommerce-vocabulary-pro' );
        }
        $extensions = self::extension_views( $scope );
        $views += $extensions;
        if ( ! isset( $views[ $view ] ) ) {
            $view = 'summary';
        }

        echo '<nav class="nav-tab-wrapper taxocommerce-auditor-tabs" aria-label="' . esc_attr__( 'Vistas del informe', 'taxocommerce-vocabulary-pro' ) . '">';
        foreach ( $views as $key => $name ) {
            echo '<a href="' . esc_url( self::report_url( $scope, $key ) ) . '" class="nav-tab' . ( $view === $key ? ' nav-tab-active' : '' ) . '"' . ( $view === $key ? ' aria-current="page"' : '' ) . '>' . esc_html( $name ) . '</a>';
        }
        echo '</nav>';
        $export = wp_nonce_url(
            add_query_arg( array( 'action' => 'taxocommerce_auditor_export', 'scope' => $scope, 'view' => $view ), admin_url( 'admin-post.php' ) ),
            'taxocommerce_auditor_export_' . $scope . '_' . $view
        );
        echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Descargar JSON de esta vista', 'taxocommerce-vocabulary-pro' ) . '</a></p>';

        if ( 'quality' === $view ) {
            self::render_quality( $report );
        } elseif ( 'plan' === $view ) {
            self::render_plan( $report );
        } elseif ( 'findings' === $view ) {
            self::render_findings( $report );
        } elseif ( 'balance' === $view ) {
            self::render_balance( $report );
        } elseif ( 'context' === $view ) {
            self::render_context( $report );
        } elseif ( 'history' === $view ) {
            self::render_history( $scope );
        } elseif ( isset( $extensions[ $view ] ) ) {
            /**
             * Render a registered extension using the saved report (read only).
             * The extension must verify its own authorization before rendering.
             *
             * @param string $view   Registered view identifier.
             * @param string $scope  Current audit scope.
             * @param array  $report Persisted, bounded report; no new audit is run.
             */
            do_action( 'taxocommerce_auditor_render_report_view', $view, $scope, $report );
        } else {
            self::render_summary( $report );
        }
        echo '</section>';
    }

    private static function render_metric( $value, $label ) {
        echo '<div class="taxocommerce-auditor-metric"><strong>' . esc_html( (string) $value ) . '</strong><span>' . esc_html( $label ) . '</span></div>';
    }

    private static function render_kpi_card( $row ) {
        $row = is_array( $row ) ? $row : array();
        $tone = sanitize_key( (string) ( $row['tone'] ?? 'neutral' ) );
        if ( ! in_array( $tone, array( 'good', 'warn', 'bad', 'neutral' ), true ) ) {
            $tone = 'neutral';
        }
        $value = (string) ( $row['value'] ?? 'N/D' );
        $unit = (string) ( $row['unit'] ?? '' );
        echo '<div class="taxocommerce-auditor-kpi is-' . esc_attr( $tone ) . '">';
        echo '<div class="taxocommerce-auditor-kpi-value"><strong>' . esc_html( $value ) . '</strong>';
        if ( '' !== $unit ) {
            echo '<span>' . esc_html( $unit ) . '</span>';
        }
        echo '</div>';
        echo '<h4>' . esc_html( (string) ( $row['label'] ?? '' ) ) . '</h4>';
        if ( ! empty( $row['detail'] ) ) {
            echo '<p>' . esc_html( (string) $row['detail'] ) . '</p>';
        }
        echo '</div>';
    }

    private static function render_kpis( $scope, $report ) {
        $kpis = (array) ( $report['scope_kpis'] ?? Runner::scope_kpis( $scope, $report ) );
        $scope_labels = array(
            'products'   => __( 'Productos', 'taxocommerce-vocabulary-pro' ),
            'categories' => __( 'Categorías', 'taxocommerce-vocabulary-pro' ),
            'posts'      => __( 'Posts', 'taxocommerce-vocabulary-pro' ),
            'pages'      => __( 'Páginas y landings', 'taxocommerce-vocabulary-pro' ),
            'faqs'       => 'FAQs',
        );
        $coverage = 'complete_scope' === (string) ( $kpis['coverage'] ?? '' )
            ? 'auditoría completa'
            : 'auditoría filtrada';

        echo '<div class="taxocommerce-auditor-kpi-head">';
        echo '<div><h3> ' . esc_html__( 'KPIs de', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( $scope_labels[ $scope ] ?? $scope ) . '</h3>';
        echo '<p>' . esc_html__( 'Indicadores específicos de calidad, integridad y errores a corregir sobre la última', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( $coverage ) . '.</p></div>';
        echo '<span class="taxocommerce-auditor-kpi-mode">' . esc_html( $coverage ) . '</span>';
        echo '</div>';
        $combined = 'audit_improve' === ( $report['source_workflow'] ?? '' );
        echo '<p><strong>' . esc_html( $combined ? __( 'Auditoría y mejora en el mismo recorrido:', 'taxocommerce-vocabulary-pro' ) : __( 'Última auditoría de solo lectura', 'taxocommerce-vocabulary-pro' ) ) . '</strong> ' .
            esc_html( (string) ( $report['completed_gmt'] ?? '' ) . ' UTC · ' . (string) ( $report['source_run_id'] ?? '' ) ) . '</p>';
        if ( $combined ) {
            echo '<p class="description">' . esc_html__( 'Auditoría y mejora: diagnóstico final por producto durante el recorrido. No incluye las comprobaciones globales de duplicidad de Solo auditar.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }

        echo '<h4 class="taxocommerce-auditor-kpi-section">' . esc_html__( 'Estado general', 'taxocommerce-vocabulary-pro' ) . '</h4>';
        echo '<div class="taxocommerce-auditor-kpi-grid">';
        foreach ( (array) ( $kpis['general'] ?? array() ) as $row ) {
            self::render_kpi_card( $row );
        }
        echo '</div>';

        echo '<h4 class="taxocommerce-auditor-kpi-section">' . esc_html__( 'Diagnóstico específico', 'taxocommerce-vocabulary-pro' ) . '</h4>';
        echo '<div class="taxocommerce-auditor-kpi-grid">';
        foreach ( (array) ( $kpis['specific'] ?? array() ) as $row ) {
            self::render_kpi_card( $row );
        }
        if ( empty( $kpis['specific'] ) ) {
            echo '<p>' . esc_html__( 'No hay indicadores específicos disponibles para este bloque.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '</div>';

        echo '<div class="notice notice-info inline"><p>' . esc_html( (string) ( $kpis['note'] ?? '' ) ) . '</p></div>';
    }

    /** Compact entry point to the existing diagnosis; no new rules or queries. */
    private static function render_product_diagnostic( $report ) {
        $counts = (array) ( $report['severity_counts'] ?? array() );
        $quality = (array) ( $report['quality'] ?? array() );
        echo '<h3>' . esc_html__( 'Diagnóstico', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<div class="taxocommerce-auditor-metrics">';
        self::render_metric( absint( $report['processed'] ?? 0 ), __( 'Entidades revisadas', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $report['finding_count'] ?? 0 ), __( 'Hallazgos', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $report['audit_unavailable'] ?? 0 ), __( 'No disponible', 'taxocommerce-vocabulary-pro' ) );
        echo '</div>';
        echo '<p>' . esc_html__( 'Calidad media / 100', 'taxocommerce-vocabulary-pro' ) . ': <strong>' . esc_html( null === ( $quality['average'] ?? null ) ? 'N/D' : (string) $quality['average'] ) . '</strong> · ';
        foreach ( array( 'critical' => __( 'Críticos', 'taxocommerce-vocabulary-pro' ), 'high' => __( 'Alta', 'taxocommerce-vocabulary-pro' ), 'medium' => __( 'Media', 'taxocommerce-vocabulary-pro' ), 'low' => __( 'Baja', 'taxocommerce-vocabulary-pro' ), 'info' => __( 'Informativo', 'taxocommerce-vocabulary-pro' ) ) as $severity => $label ) {
            echo esc_html( $label . ': ' . absint( $counts[ $severity ] ?? 0 ) ) . ' · ';
        }
        echo esc_html__( 'Avisos informativos: no equivalen a errores confirmados.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        self::render_product_proposals( $report );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection; approval and export use their own nonce.
        $group = isset( $_GET['audit_group'] ) && is_string( $_GET['audit_group'] ) ? sanitize_key( wp_unslash( $_GET['audit_group'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination of the selected group.
        $offset = isset( $_GET['audit_offset'] ) && is_scalar( $_GET['audit_offset'] ) ? absint( wp_unslash( $_GET['audit_offset'] ) ) : 0;
        if ( '' !== $group && isset( $report['rule_counts'][ $group ] ) ) {
            do_action( 'taxocommerce_auditor_render_local_approval', $report, null, $group, $offset );
        }
        $candidates = Runner::ai_candidates( $report );
        if ( $candidates ) {
            $url = add_query_arg( array( 'page' => 'taxocommerce-vocabulary-pro', 'tab' => 'semantic-ai',
                'audit_selection' => 'candidates', 'audit_run' => $report['source_run_id'] ?? $report['completed_gmt'] ), admin_url( 'admin.php' ) );
            echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( __( 'Preparar candidatos semánticos del plan para IA', 'taxocommerce-vocabulary-pro' ) . ' (' . count( $candidates ) . ')' ) . '</a></p>';
        }
        echo '<p><a href="' . esc_url( self::report_url( 'products', 'plan' ) ) . '">' . esc_html__( 'Plan de revisión priorizado', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
    }

    /** Display exact rule counts and bounded, individually evidenced proposals. */
    private static function render_product_proposals( $report ) {
        $groups = Export_Store::proposal_groups( $report );
        echo '<h3>' . esc_html__( 'Propuestas', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        if ( ! $groups && empty( $report['finding_count'] ) ) {
            echo '<p>' . esc_html__( 'Sin hallazgos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            return;
        }
        $review = Export_Store::review_groups( $report );
        echo '<p>' . esc_html__( 'Propuestas basadas en evidencia semántica; no ejecutan cambios.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        if ( ! $review['complete'] ) {
            echo '<p>' . esc_html__( 'La tabla contiene una muestra de propuestas, no el total.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        foreach ( $groups as $group ) {
            $code = $group['code'];
            $counts = $review['groups'][ $code ] ?? array();
            $name = $counts['recommendation'] ?? ( $group['examples'][0]['recommendation'] ?? $code );
            echo '<div class="taxocommerce-auditor-table"><h4>' . esc_html( $name ) . '</h4><p><code>' . esc_html( $code ) . '</code> · ' . esc_html( __( 'Hallazgos', 'taxocommerce-vocabulary-pro' ) . ': ' . ( null === $group['finding_count'] ? 'N/D' : (string) $group['finding_count'] ) ) . '</p>';
            if ( $counts ) {
                $labels = array( 'local' => __( 'Correcciones pendientes de aprobación', 'taxocommerce-vocabulary-pro' ), 'mixed' => __( 'Revisar propuestas', 'taxocommerce-vocabulary-pro' ) . ' + ' . __( 'Requiere revisión', 'taxocommerce-vocabulary-pro' ), 'review' => __( 'Requiere revisión', 'taxocommerce-vocabulary-pro' ), 'unavailable' => __( 'Fuente no disponible', 'taxocommerce-vocabulary-pro' ), 'info' => __( 'Informativo', 'taxocommerce-vocabulary-pro' ) );
                echo '<p>';
                foreach ( $labels as $kind => $label ) {
                    if ( ! empty( $counts[ $kind ] ) ) {
                        echo esc_html( $label . ': ' . absint( $counts[ $kind ] ) ) . ' · ';
                    }
                }
                echo '</p>';
            }
            $args = array( 'action' => 'taxocommerce_auditor_export', 'scope' => 'products', 'view' => 'group', 'group' => $code, 'run' => $report['source_run_id'] ?? '' );
            $export = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'taxocommerce_auditor_export_products_group' );
            echo '<p><a class="button" href="' . esc_url( $export ) . '">' . esc_html__( 'Descargar diagnóstico JSON', 'taxocommerce-vocabulary-pro' ) . '</a> ';
            if ( ! empty( $counts['eligible_candidates'] ) ) {
                $url = add_query_arg( array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products', 'audit_group' => $code ), admin_url( 'admin.php' ) );
                echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html( __( 'Revisar propuestas del bloque', 'taxocommerce-vocabulary-pro' ) . ' (' . absint( $counts['eligible_candidates'] ) . ')' ) . '</a> ';
            }
            if ( ! empty( $counts['mixed'] ) || ! empty( $counts['review'] ) || ! $review['complete'] ) {
                $args['pending'] = 1;
                $pending = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'taxocommerce_auditor_export_products_group' );
                $url = add_query_arg( array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products', 'audit_group' => $code ), admin_url( 'admin.php' ) );
                echo '<a class="button" href="' . esc_url( $pending ) . '">' . esc_html__( 'JSON de mejoras pendientes', 'taxocommerce-vocabulary-pro' ) . '</a> ';
                echo '<a class="button" href="' . esc_url( $url . '#tcvp-group-corrections' ) . '">' . esc_html__( 'Descargar modelo JSON de soluciones', 'taxocommerce-vocabulary-pro' ) . '</a>';
            }
            echo '</p>';
            if ( ! $group['examples'] ) {
                echo '<p>' . esc_html__( 'No disponible', 'taxocommerce-vocabulary-pro' ) . '</p></div>';
                continue;
            }
            echo '<details><summary>' . esc_html__( 'Datos de contexto', 'taxocommerce-vocabulary-pro' ) . '</summary>';
            foreach ( $group['examples'] as $row ) {
                $url = self::entity_url( $row );
                $title = (string) ( $row['title'] ?? '' );
                $id = absint( $row['entity_id'] ?? 0 );
                echo '<p><strong>' . esc_html( (string) ( $row['priority'] ?? '' ) . ' · ' . (string) ( $row['severity'] ?? '' ) ) . '</strong> · ';
                if ( $url ) {
                    echo '<a href="' . esc_url( $url ) . '">' . esc_html( $title . ' #' . $id ) . '</a>';
                } else {
                    echo esc_html( $title . ' #' . $id );
                }
                $evidence = $row['evidence'] ?? '';
                echo '<br><strong>' . esc_html__( 'Evidencia', 'taxocommerce-vocabulary-pro' ) . ':</strong> ' . esc_html( is_scalar( $evidence ) ? (string) $evidence : wp_json_encode( $evidence, JSON_UNESCAPED_UNICODE ) );
                echo '<br><strong>' . esc_html__( 'Recomendación', 'taxocommerce-vocabulary-pro' ) . ':</strong> ' . esc_html( (string) ( $row['recommendation'] ?? '' ) );
                $local = $row['local_enrichment'] ?? array();
                if ( 'exact_local_v1' === ( $local['approval_policy'] ?? '' ) ) {
                    $eligible = 'local_available' === ( $local['state'] ?? '' ) ? count( array_filter( (array) ( $local['proposals'] ?? array() ), static function ( $proposal ) { return true === ( $proposal['approval_eligible'] ?? false ); } ) ) : 0;
                    $pending = count( (array) ( $local['proposals'] ?? array() ) ) - $eligible;
                    echo '<br>' . esc_html( __( 'Correcciones pendientes de aprobación', 'taxocommerce-vocabulary-pro' ) . ': ' . $eligible . ' · ' . __( 'Requiere revisión', 'taxocommerce-vocabulary-pro' ) . ': ' . $pending );
                    if ( ! empty( $local['approval_block'] ) || in_array( $local['state'] ?? '', array( 'needs_evidence', 'manual_review', 'source_unavailable' ), true ) ) {
                        echo '<br>' . esc_html__( 'La evidencia no permite una aplicación automática segura.', 'taxocommerce-vocabulary-pro' );
                    }
                }
                echo '</p>';
            }
            echo '</details></div>';
        }
    }

    private static function render_summary( $report ) {
        $counts = (array) ( $report['severity_counts'] ?? array() );
        $quality = (array) ( $report['quality'] ?? array() );
        echo '<h3>' . esc_html__( 'Resumen del último análisis', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<p>' . esc_html__( 'Finalizado:', 'taxocommerce-vocabulary-pro' ) . ' <strong>' . esc_html( (string) ( $report['completed_gmt'] ?? '' ) ) . ' UTC</strong> · ' . esc_html__( 'Duración:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $report['duration_seconds'] ?? 0 ) ) . ' ' . esc_html__( 'segundos', 'taxocommerce-vocabulary-pro' ) . '.</p>';
        echo '<div class="taxocommerce-auditor-metrics">';
        self::render_metric( absint( $report['processed'] ?? 0 ), __( 'Entidades revisadas', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $report['finding_count'] ?? 0 ), __( 'Hallazgos', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $counts['critical'] ?? 0 ), __( 'Críticos', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $counts['high'] ?? 0 ), __( 'Alta', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $counts['medium'] ?? 0 ), __( 'Media', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( null === ( $quality['average'] ?? null ) ? 'N/D' : (string) $quality['average'], __( 'Calidad media / 100', 'taxocommerce-vocabulary-pro' ) );
        echo '</div>';

        if ( absint( $report['excluded'] ?? 0 ) ) {
            echo '<p>' . esc_html__( 'Páginas funcionales/corporativas excluidas del diagnóstico editorial:', 'taxocommerce-vocabulary-pro' ) . ' <strong>' . esc_html( (string) absint( $report['excluded'] ) ) . '</strong>.</p>';
        }
        self::render_priority_counts( (array) ( $report['priority_counts'] ?? array() ) );

        $scope = sanitize_key( (string) ( $report['scope'] ?? '' ) );
        $kpis = (array) ( $report['scope_kpis'] ?? ( $scope ? Runner::scope_kpis( $scope, $report ) : array() ) );
        if ( ! empty( $kpis['specific'] ) ) {
            echo '<h3>' . esc_html__( 'KPIs específicos', 'taxocommerce-vocabulary-pro' ) . '</h3>' . '<div class="taxocommerce-auditor-kpi-grid is-compact">';
            foreach ( array_slice( (array) $kpis['specific'], 0, 4 ) as $row ) {
                self::render_kpi_card( $row );
            }
            echo '</div>';
            echo '<p class="description">' . esc_html__( 'El panel completo de KPIs de este tipo se muestra encima del detalle del informe.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }

        $rules = (array) ( $report['rule_counts'] ?? array() );
        arsort( $rules, SORT_NUMERIC );
        echo '<h3>' . esc_html__( 'Reglas con más incidencias', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Regla', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Hallazgos', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( array_slice( $rules, 0, 25, true ) as $code => $total ) {
            echo '<tr><td><code>' . esc_html( (string) $code ) . '</code></td><td>' . esc_html( (string) absint( $total ) ) . '</td></tr>';
        }
        if ( ! $rules ) {
            echo '<tr>' . '<td colspan="2">' . esc_html__( 'Sin incidencias registradas.', 'taxocommerce-vocabulary-pro' ) . '</td>' . '</tr>';
        }
        echo '</tbody></table></div>';

        if ( ! empty( $report['findings_sample_truncated'] ) ) {
            echo '<p>' . '<strong>' . esc_html__( 'Atención:', 'taxocommerce-vocabulary-pro' ) . '</strong>' . ' ' . esc_html__( 'se conservan los recuentos completos por regla y prioridad, pero las tareas mostradas son una muestra acotada para evitar informes demasiado pesados.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'El índice de calidad es una evaluación interna para ordenar revisiones. No equivale a una puntuación de Google ni de Bing.', 'taxocommerce-vocabulary-pro' ) . '</p>';
    }

    private static function render_priority_counts( $counts ) {
        echo '<h3>' . esc_html__( 'Plan de trabajo · prioridades P1–P5', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        $labels = array(
            'P1' => __( 'Atender primero / verificar incidencias', 'taxocommerce-vocabulary-pro' ),
            'P2' => __( 'Esperar enriquecimiento', 'taxocommerce-vocabulary-pro' ),
            'P3' => __( 'Migrar a Solucionador', 'taxocommerce-vocabulary-pro' ),
            'P4' => __( 'Revisar', 'taxocommerce-vocabulary-pro' ),
            'P5' => __( 'Informativo', 'taxocommerce-vocabulary-pro' ),
        );
        echo '<div class="taxocommerce-auditor-metrics">';
        foreach ( $labels as $priority => $label ) {
            self::render_metric( absint( $counts[ $priority ] ?? 0 ), $priority . ' · ' . $label );
        }
        echo '</div>';
    }

    private static function render_quality( $report ) {
        $quality = (array) ( $report['quality'] ?? array() );
        echo '<h3>' . esc_html__( 'Puntuación interna de calidad', 'taxocommerce-vocabulary-pro' ) . '</h3>' . '<p>' . esc_html__( 'Se conservan las cinco dimensiones del Auditor anterior; es una señal de priorización propia, no el algoritmo de un buscador.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        if ( 'products' === ( $report['scope'] ?? '' ) ) {
            echo '<p>' . esc_html__( 'La puntuación histórica no certifica la exactitud de los atributos. Consulta las excepciones comparativas en Hallazgos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Entidades puntuadas:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $quality['scored'] ?? 0 ) );
        echo ' · ' . esc_html__( 'Media:', 'taxocommerce-vocabulary-pro' ) . ' <strong>' . esc_html( null === ( $quality['average'] ?? null ) ? __( 'No disponible', 'taxocommerce-vocabulary-pro' ) : (string) $quality['average'] . '/100' ) . '</strong>.</p>';
        $dimensions = array(
            'utility'         => __( 'Relevancia y utilidad', 'taxocommerce-vocabulary-pro' ),
            'trust'           => __( 'Confianza y rigor', 'taxocommerce-vocabulary-pro' ),
            'differentiation' => __( 'Diferenciación / canibalización', 'taxocommerce-vocabulary-pro' ),
            'architecture'    => __( 'Arquitectura semántica', 'taxocommerce-vocabulary-pro' ),
            'technical'       => __( 'Preparación técnica', 'taxocommerce-vocabulary-pro' ),
        );
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Dimensión', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Máximo', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( $dimensions as $key => $label ) {
            echo '<tr><td>' . esc_html( $label ) . '</td><td>' . esc_html( (string) absint( $quality['dimensions'][ $key ] ?? 0 ) ) . '</td></tr>';
        }
        echo '</tbody></table></div>';

        $bands = (array) ( $quality['bands'] ?? array() );
        echo '<div class="taxocommerce-auditor-metrics">';
        foreach ( array( 'fuerte' => __( 'Fuerte', 'taxocommerce-vocabulary-pro' ), 'correcta' => __( 'Correcta', 'taxocommerce-vocabulary-pro' ), 'mejorable' => __( 'Mejorable', 'taxocommerce-vocabulary-pro' ), 'debil' => __( 'Débil', 'taxocommerce-vocabulary-pro' ) ) as $key => $label ) {
            self::render_metric( absint( $bands[ $key ] ?? 0 ), $label );
        }
        echo '</div>';

        echo '<h3>' . esc_html__( 'Entidades con menor puntuación', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Entidad', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Calidad', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Dimensiones', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( (array) ( $quality['lowest_scored_sample'] ?? array() ) as $row ) {
            $url = self::entity_url( $row );
            echo '<tr><td>';
            if ( $url ) {
                echo '<a href="' . esc_url( $url ) . '">' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</a>';
            } else {
                echo esc_html( (string) ( $row['title'] ?? '' ) );
            }
            echo ' <code>#' . esc_html( (string) absint( $row['entity_id'] ?? 0 ) ) . '</code></td>';
            echo '<td><strong>' . esc_html( (string) absint( $row['score'] ?? 0 ) ) . '/100</strong> · ' . esc_html( (string) ( $row['band'] ?? '' ) ) . '</td>';
            $parts = array();
            foreach ( (array) ( $row['dimensions'] ?? array() ) as $key => $value ) {
                $parts[] = ( $dimensions[ $key ] ?? $key ) . ': ' . absint( $value );
            }
            echo '<td>' . esc_html( implode( ' · ', $parts ) ) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function render_plan( $report ) {
        $rows = (array) ( $report['findings_sample'] ?? array() );
        echo '<h3>' . esc_html__( 'Plan de revisión priorizado', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<p>' . esc_html__( 'Cada tarea incluye prioridad, estado, evidencia y recomendación. Una prioridad alta no autoriza a modificar automáticamente contenidos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        if ( ! empty( $report['findings_sample_truncated'] ) ) {
            echo '<p>' . esc_html__( 'El listado es una muestra priorizada de', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) count( $rows ) ) . ' ' . esc_html__( 'tareas sobre', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $report['finding_count'] ?? 0 ) ) . ' ' . esc_html__( 'hallazgos. Consulta los contadores completos en Resumen.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( 'products' === ( $report['scope'] ?? '' ) ) {
            $candidates = Runner::ai_candidates( $report );
            $all = (array) ( $report['review_ids'] ?? array() );
            foreach ( array( 'candidates' => $candidates, 'block' => $all ) as $mode => $ids ) {
                if ( ! $ids ) {
                    continue;
                }
                $url = add_query_arg( array( 'page' => 'taxocommerce-vocabulary-pro', 'tab' => 'semantic-ai',
                    'audit_selection' => $mode, 'audit_run' => $report['source_run_id'] ?? $report['completed_gmt'] ), admin_url( 'admin.php' ) );
                $label = 'candidates' === $mode ? __( 'Preparar candidatos semánticos del plan para IA', 'taxocommerce-vocabulary-pro' ) : __( 'Preparar productos del bloque auditado para IA', 'taxocommerce-vocabulary-pro' );
                echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label . ' (' . count( $ids ) . ')' ) . '</a></p>';
            }
            echo '<p class="description">' . esc_html__( 'Selección sin coste: hasta 50 productos. Los candidatos proceden de la muestra del plan; el bloque incluye productos sin anomalías. No se consulta IA al preparar la selección.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( ! $rows ) {
            echo '<p>' . esc_html__( 'Sin hallazgos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            return;
        }

        echo '<div class="taxocommerce-auditor-table"><table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__( 'Prioridad', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Entidad', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Problema', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Evidencia', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Recomendación', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Estado', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( array_slice( $rows, 0, 200 ) as $row ) {
            $url = self::entity_url( $row );
            $type = sanitize_key( (string) ( $row['entity_type'] ?? '' ) );
            $id = absint( $row['entity_id'] ?? 0 );
            echo '<tr><td><strong>' . esc_html( (string) ( $row['priority'] ?? 'P5' ) ) . '</strong>';
            echo '<br>' . esc_html( (string) ( $row['severity'] ?? '' ) );
            echo '<br><small>' . esc_html( (string) ( $row['priority_score'] ?? '' ) ) . '</small></td>';
            echo '<td>';
            if ( $url ) {
                echo '<a href="' . esc_url( $url ) . '">' . esc_html( (string) ( $row['title'] ?? '' ) ) . '</a>';
            } else {
                echo esc_html( (string) ( $row['title'] ?? '' ) );
            }
            echo '<br><code>' . esc_html( $type . ' #' . $id ) . '</code></td>';
            echo '<td><code>' . esc_html( (string) ( $row['code'] ?? '' ) ) . '</code>';
            echo '<br><small>' . esc_html( (string) ( $row['task_id'] ?? '' ) ) . '</small></td>';
            echo '<td>' . esc_html( (string) ( $row['evidence'] ?? '' ) );
            if ( ! empty( $row['context'] ) ) {
                echo '<details><summary>' . esc_html__( 'Datos de contexto', 'taxocommerce-vocabulary-pro' ) . '</summary><pre>' . esc_html( wp_json_encode( $row['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
            }
            echo '</td><td>' . esc_html( (string) ( $row['recommendation'] ?? '' ) ) . '</td>';
            echo '<td>' . esc_html( (string) ( $row['status'] ?? 'REVIEW_REQUIRED' ) );
            // Optional module-owned actions may render a nonce-protected form.
            // Auditor itself still cannot modify a product or invoke AI.
            do_action( 'taxocommerce_auditor_render_plan_action', $row, $report );
            echo '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function render_findings( $report ) {
        echo '<h3>' . esc_html__( 'Hallazgos por regla', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        $rows = (array) ( $report['rule_counts'] ?? array() );
        arsort( $rows, SORT_NUMERIC );
        echo '<p>' . esc_html__( 'Esta vista resume la totalidad de incidencias contabilizadas, no solo las que caben en la muestra de tareas.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Código de hallazgo', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Incidencias', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( $rows as $code => $count ) {
            echo '<tr><td><code>' . esc_html( (string) $code ) . '</code></td><td>' . esc_html( (string) absint( $count ) ) . '</td></tr>';
        }
        if ( ! $rows ) {
            echo '<tr>' . '<td colspan="2">' . esc_html__( 'Ninguna incidencia.', 'taxocommerce-vocabulary-pro' ) . '</td>' . '</tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function render_balance( $report ) {
        $balance = (array) ( $report['category_rebalance'] ?? array() );
        $summary = (array) ( $balance['summary'] ?? array() );
        echo '<h3>' . esc_html__( 'Reequilibrio de categorías', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        echo '<p>' . esc_html__( 'Se conserva la referencia histórica de 5–10 productos por categoría. El tamaño solo señala casos para revisar:', 'taxocommerce-vocabulary-pro' ) . ' ' . '<strong>' . esc_html__( 'no justifica por sí solo dividir, fusionar ni crear una URL', 'taxocommerce-vocabulary-pro' ) . '</strong>' . '.' . '</p>';
        echo '<div class="taxocommerce-auditor-metrics">';
        self::render_metric( absint( $summary['review_split'] ?? 0 ), __( 'Revisar por división', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $summary['split_proposals'] ?? 0 ), __( 'Propuestas de división', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $summary['review_merge'] ?? 0 ), __( 'Revisar concentración', 'taxocommerce-vocabulary-pro' ) );
        self::render_metric( absint( $summary['merge_proposals'] ?? 0 ), __( 'Propuestas de concentración', 'taxocommerce-vocabulary-pro' ) );
        echo '</div>';
        echo '<p>' . esc_html__( 'La generación de propuestas está activa. La aprobación/aplicación con movimiento de productos y redirecciones 301 sigue deshabilitada en esta migración: requiere una capa transaccional nativa validada.', 'taxocommerce-vocabulary-pro' ) . '</p>';

        $rows = (array) ( $balance['proposals'] ?? array() );
        if ( ! $rows ) {
            echo '<p>' . esc_html__( 'No hay propuestas respaldadas por evidencia semántica suficiente. Las categorías fuera del tamaño de referencia siguen reflejadas como hallazgos para revisión manual.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            return;
        }
        if ( ! empty( $balance['sample_truncated'] ) ) {
            echo '<p>' . esc_html__( 'La tabla contiene una muestra de propuestas, no el total.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Categoría origen', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Tipo', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Productos', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Evidencia', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Acción', 'taxocommerce-vocabulary-pro' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( array_slice( $rows, 0, 150 ) as $row ) {
            $id = absint( $row['category_id'] ?? 0 );
            $url = self::edit_url( 'product_cat', $id );
            $proposal = (array) ( $row['proposal'] ?? array() );
            $split = ! empty( $row['split_proposal'] );
            echo '<tr><td><strong>' . esc_html( (string) ( $row['category_name'] ?? '' ) ) . '</strong><br><code>#' . esc_html( (string) $id ) . '</code></td>';
            echo '<td>' . esc_html( $split ? __( 'División por TIPO', 'taxocommerce-vocabulary-pro' ) : __( 'Concentración en hermana', 'taxocommerce-vocabulary-pro' ) ) . '</td>';
            echo '<td>' . esc_html( (string) absint( $row['products'] ?? 0 ) ) . '</td><td>';
            if ( $split ) {
                foreach ( array_slice( (array) ( $proposal['cohorts'] ?? array() ), 0, 8 ) as $cohort ) {
                    echo '<p><strong>' . esc_html( (string) ( $cohort['label'] ?? '' ) ) . '</strong>: ' . esc_html( (string) absint( $cohort['products'] ?? 0 ) ) . ' ' . esc_html__( 'productos', 'taxocommerce-vocabulary-pro' ) . '</p>';
                }
                echo '<small>' . esc_html__( 'Ambiguos:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $proposal['ambiguous_products'] ?? 0 ) ) . '</small>';
            } else {
                echo esc_html__( 'Destino sugerido:', 'taxocommerce-vocabulary-pro' ) . ' <strong>' . esc_html( (string) ( $proposal['target_name'] ?? '' ) ) . '</strong> #' . esc_html( (string) absint( $proposal['target_id'] ?? 0 ) );
                echo '<p>' . esc_html__( 'Similitud de nombre:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) ( $proposal['title_similarity'] ?? 'N/D' ) ) . ' · ' . esc_html__( 'Vocabulary:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) ( $proposal['concept_overlap'] ?? 'N/D' ) ) . '</p>';
            }
            echo '</td><td>';
            if ( $url ) {
                echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Abrir categoría', 'taxocommerce-vocabulary-pro' ) . '</a>';
            }
            echo '<p>' . '<small>' . esc_html__( 'Revisión; no hay cambios automáticos.', 'taxocommerce-vocabulary-pro' ) . '</small>' . '</p>' . '</td>' . '</tr>';
        }
        echo '</tbody></table></div>';
    }

    private static function render_context( $report ) {
        echo '<h3>' . esc_html__( 'Contexto de decisión', 'taxocommerce-vocabulary-pro' ) . '</h3>' . '<p>' . esc_html__( 'Auditor evalúa consistencia interna y no consulta directamente APIs de buscadores, compras ni analítica.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<p>' . esc_html__( 'Fuentes nativas disponibles para esta ejecución:', 'taxocommerce-vocabulary-pro' ) . ' <strong>' . esc_html( (string) ( $report['source_model'] ?? 'WordPress / WooCommerce' ) ) . '</strong>.</p>';
        $context = $report['decision_context'] ?? null;
        if ( ! is_array( $context ) || ! $context ) {
            echo '<p>' . '<strong>' . esc_html__( 'Analista, Ojeador, Dependiente y Comparador:', 'taxocommerce-vocabulary-pro' ) . '</strong>' . ' ' . esc_html__( 'datos no disponibles para este informe. Ausente no significa cero; no se ha inventado ningún valor.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        } else {
            echo '<p>' . esc_html__( 'Contexto leído exclusivamente de proveedores persistidos mediante el filtro de integración del nuevo Auditor.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            echo '<pre class="taxocommerce-auditor-json">' . esc_html( wp_json_encode( $context, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
        }
        if ( ! empty( $report['peer_comparison_policy'] ) ) {
            echo '<h4>' . esc_html__( 'Coherencia comparativa', 'taxocommerce-vocabulary-pro' ) . '</h4>';
            echo '<p>' . esc_html__( 'Comparación estadística local; no demuestra un error.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            echo '<pre class="taxocommerce-auditor-json">' . esc_html( wp_json_encode( $report['peer_comparison_policy'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre>';
        }
        if ( ! empty( $report['editorial_comparison'] ) ) {
            $map = (array) $report['editorial_comparison'];
            echo '<p>' . esc_html__( 'Mapa editorial indexado:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $map['indexed_posts_pages'] ?? 0 ) ) . ' ' . esc_html__( 'objetos', 'taxocommerce-vocabulary-pro' ) . '.';
            echo ! empty( $map['partial'] ) ? ' ' . esc_html__( 'La comparación es parcial por límite de seguridad.', 'taxocommerce-vocabulary-pro' ) . '</p>' : '</p>';
        }
        echo '<p>' . esc_html__( 'Los enlaces a fuentes y el contraste externo son tareas distintas de la auditoría de contenidos.', 'taxocommerce-vocabulary-pro' ) . '</p>';
    }

    private static function render_history( $scope ) {
        $history = Runner::history( $scope );
        echo '<h3>' . esc_html__( 'Historial de auditorías completadas', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        if ( ! $history ) {
            echo '<p>' . esc_html__( 'No existen ejecuciones completadas todavía.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            return;
        }
        echo '<div class="taxocommerce-auditor-table">' . '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Fecha UTC', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Duración', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Revisados', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . esc_html__( 'Hallazgos', 'taxocommerce-vocabulary-pro' ) . '</th>' . '<th>' . 'P1–P5' . '</th>' . '</tr>' . '</thead>' . '<tbody>';
        foreach ( $history as $row ) {
            $priorities = array();
            foreach ( array( 'P1','P2','P3','P4','P5' ) as $priority ) {
                $priorities[] = $priority . ': ' . absint( $row['priority_counts'][ $priority ] ?? 0 );
            }
            echo '<tr><td>' . esc_html( (string) ( $row['completed_gmt'] ?? '' ) ) . '<br><small>' . esc_html( 'audit_improve' === ( $row['source_workflow'] ?? '' ) ? __( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) : __( 'Solo auditar', 'taxocommerce-vocabulary-pro' ) ) . '</small></td>';
            echo '<td>' . esc_html( (string) absint( $row['duration_seconds'] ?? 0 ) ) . ' s</td>';
            echo '<td>' . esc_html( (string) absint( $row['processed'] ?? 0 ) ) . '</td>';
            echo '<td>' . esc_html( (string) absint( $row['finding_count'] ?? 0 ) ) . '</td>';
            echo '<td>' . esc_html( implode( ' · ', $priorities ) ) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Authenticated browser worker: execute one bounded batch per request.
     * The next AJAX request follows the previous response. No WP-Cron
     * timestamp is consulted before running; WP-Cron remains an optional
     * background fallback for installations where it is available.
     */
    public static function handle_watch() {
        self::guard();
        check_ajax_referer( 'taxocommerce_auditor_watch', 'nonce' );
        $scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] )
            ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
        if ( ! Runner::valid_scope( $scope ) ) {
            wp_send_json_error( array( 'message' => __( 'Bloque Auditor no reconocido.', 'taxocommerce-vocabulary-pro' ) ), 400 );
        }

        $before = Runner::state( $scope );
        if ( in_array( (string) ( $before['status'] ?? '' ), array( 'queued', 'running' ), true ) ) {
            // run_batch() owns the existing per-scope atomic lock, budget,
            // cursor and JSONL persistence; it also respects pause/error.
            Runner::run_batch( $scope );
        }
        $progress = Runner::progress( $scope );
        $progress['batch_processed'] = max( 0, absint( $progress['processed'] ) - absint( $before['processed'] ?? 0 ) );
        $progress['status_label'] = self::state_label( $progress['status'] );
        // Refresh the admin nonce during very long scans without reopening a tab.
        $progress['nonce'] = wp_create_nonce( 'taxocommerce_auditor_watch' );
        wp_send_json_success( $progress );
    }

    public static function handle_action() {
        self::guard();
        $scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] )
            ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
        $task = isset( $_POST['task'] ) && is_string( $_POST['task'] )
            ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
        if ( ! Runner::valid_scope( $scope ) ) {
            wp_die( esc_html__( 'Bloque Auditor no reconocido.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
        }
        check_admin_referer( 'taxocommerce_auditor_action_' . $scope );
        if ( 'speed' === $task ) {
            $raw_speed = isset( $_POST['speed'] ) && is_scalar( $_POST['speed'] )
                ? sanitize_text_field( wp_unslash( (string) $_POST['speed'] ) ) : '';
            if ( ! Workload::set_speed( $scope, $raw_speed ) ) {
                wp_die( esc_html__( 'Velocidad no válida.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
            }
            Runner::reschedule( $scope );
        } elseif ( in_array( $task, array( 'start', 'start_full' ), true ) ) {
            $current = Runner::state( $scope );
            if ( in_array( (string) ( $current['status'] ?? '' ), array( 'queued', 'running', 'paused' ), true ) ) {
                // Stale tabs must not restart active work or discard progress.
                wp_safe_redirect( self::scope_link( $scope ) );
                exit;
            }
            $filters = Runner::sanitize_filters( $scope, array(
                'mode'        => 'start_full' === $task ? 'full' : 'filtered',
                'search'      => isset( $_POST['search'] ) && is_string( $_POST['search'] )
                    ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
                'category_id' => isset( $_POST['category_id'] ) && is_scalar( $_POST['category_id'] )
                    ? absint( wp_unslash( (string) $_POST['category_id'] ) ) : 0,
                'rows'        => isset( $_POST['rows'] ) && is_scalar( $_POST['rows'] )
                    ? absint( wp_unslash( (string) $_POST['rows'] ) ) : 25,
            ) );
            if ( ! Runner::start( $scope, $filters ) ) {
                wp_die( esc_html__( 'Ya hay una auditoría o mejora de este bloque en curso. Finalízala antes de iniciar otro recorrido.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
            }
            // The admin screen starts a browser-driven batch chain after redirect.
            // WP-Cron is a secondary fallback only; no event must fire first.
        } elseif ( 'step' === $task ) {
            Runner::run_batch( $scope );
        } elseif ( 'pause' === $task ) {
            Runner::pause( $scope );
        } elseif ( 'resume' === $task ) {
            Runner::resume( $scope );
        } else {
            wp_die( esc_html__( 'Acción no reconocida.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
        }
        wp_safe_redirect( self::scope_link( $scope ) );
        exit;
    }

    public static function handle_export() {
        self::guard();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Validated immediately after scope.
        $scope = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : '';
        if ( ! Runner::valid_scope( $scope ) ) {
            wp_die( esc_html__( 'Bloque Auditor no reconocido.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified with the view-specific nonce below.
        $view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
        $native = array( 'summary', 'quality', 'plan', 'findings', 'context', 'history' );
        if ( 'categories' === $scope ) {
            $native[] = 'balance';
        } elseif ( 'products' === $scope ) {
            $native[] = 'group';
        }
        if ( '' !== $view && ! in_array( $view, $native, true ) && ! isset( self::extension_views( $scope )[ $view ] ) ) {
            wp_die( esc_html__( 'Bloque Auditor no reconocido.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
        }
        check_admin_referer( 'taxocommerce_auditor_export_' . $scope . ( '' === $view ? '' : '_' . $view ) );
        $report = Runner::report( $scope );
        if ( ! $report ) {
            wp_die( esc_html__( 'No hay informe completo que exportar.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 404 ) );
        }
        $run = isset( $_GET['run'] ) && is_string( $_GET['run'] ) ? sanitize_text_field( wp_unslash( $_GET['run'] ) ) : '';
        if ( '' !== $run && $run !== ( $report['source_run_id'] ?? '' ) ) {
            wp_die( esc_html__( 'El informe ha cambiado. Vuelve a abrir la página.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
        }
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-auditor-' . $scope . ( '' === $view ? '' : '-' . $view ) . '-' . gmdate( 'Ymd-His' ) . '.json"' );
        if ( 'group' === $view ) {
            $group = isset( $_GET['group'] ) && is_string( $_GET['group'] ) ? sanitize_key( wp_unslash( $_GET['group'] ) ) : '';
            $pending = isset( $_GET['pending'] ) && is_string( $_GET['pending'] ) && '1' === sanitize_key( wp_unslash( $_GET['pending'] ) );
            if ( '' === $group || ! isset( $report['rule_counts'][ $group ] ) || '' === $run ) {
                wp_die( esc_html__( 'Bloque Auditor no reconocido.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 400 ) );
            }
            header( 'Content-Disposition: attachment; filename="taxocommerce-auditor-' . $group . ( $pending ? '-pending' : '' ) . '-' . gmdate( 'Ymd-His' ) . '.json"' );
            Export_Store::stream_group( $report, $group, $pending );
            exit;
        }
        if ( '' !== $view ) {
            $extra = array();
            if ( 'history' === $view ) {
                $extra = Runner::history( $scope );
            } elseif ( 'ai' === $view && class_exists( '\TCAI_Auditor_Integration' ) && is_callable( array( '\TCAI_Auditor_Integration', 'from_report' ) ) ) {
                // The registered view is authorized above; local transformation only, no API.
                $extra = \TCAI_Auditor_Integration::from_report( $report );
            }
            Export_Store::stream_view( $scope, $view, $report, $extra );
            exit;
        }
        if ( ! Export_Store::stream_report( $scope, $report ) ) {
            // Backward compatibility for reports created before the complete
            // JSON spool existed.
            if ( 'products' === $scope ) {
                $report['proposal_groups'] = Export_Store::proposal_groups( $report );
                $report['local_review'] = Export_Store::local_review( $report );
                $report['review_groups'] = Export_Store::review_groups( $report );
            }
            echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
        }
        exit;
    }
}
