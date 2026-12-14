<?php
/**
 * Native management screen, manuals and non-destructive checks.
 *
 * @package TaxoCommerceReset
 */
defined( 'ABSPATH' ) || exit;
final class TCR_Admin {
    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'taxocommerce_core_register_modules', array( __CLASS__, 'register_core' ) );
    }
    public static function register_core( $core ) {
        if ( is_object( $core ) && method_exists( $core, 'register_module' ) ) {
            $core->register_module( 'reset', array( 'name' => 'TaxoCommerce Reset', 'version' => TAXOCOMMERCE_RESET_VERSION,
                'status' => 'active', 'description' => did_action( 'init' ) ? __( 'Vaciado selectivo de datos de pruebas.', 'taxocommerce-reset' ) : 'Selective test-site data reset.',
                'admin_url' => admin_url( 'tools.php?page=taxocommerce-reset' ) ) );
        }
    }
    public static function menu() {
        add_management_page( 'TaxoCommerce Reset', 'TaxoCommerce Reset', 'manage_options', 'taxocommerce-reset', array( __CLASS__, 'render' ) );
    }
    public static function assets( $hook ) {
        if ( 'tools_page_taxocommerce-reset' !== $hook ) {
            return;
        }
        wp_enqueue_script( 'taxocommerce-reset', plugin_dir_url( TAXOCOMMERCE_RESET_FILE ) . 'assets/reset.js', array(), TAXOCOMMERCE_RESET_VERSION, true );
        wp_localize_script( 'taxocommerce-reset', 'taxocommerceReset', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'taxocommerce_reset_status' ),
            'labels' => array( 'running' => __( 'En ejecución', 'taxocommerce-reset' ), 'paused' => __( 'Pausado', 'taxocommerce-reset' ), 'error' => __( 'Error', 'taxocommerce-reset' ), 'complete' => __( 'Completado', 'taxocommerce-reset' ), 'stopped' => __( 'Detenido', 'taxocommerce-reset' ), 'idle' => __( 'Sin ejecución', 'taxocommerce-reset' ), 'native' => __( 'Nativo', 'taxocommerce-reset' ), 'fast' => __( 'Rápido', 'taxocommerce-reset' ) ) ) );
    }
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sin permisos.', 'taxocommerce-reset' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'inventory';
        $tabs = array( 'inventory' => __( 'Inventario y selección', 'taxocommerce-reset' ), 'reset' => __( 'Ejecución', 'taxocommerce-reset' ),
            'user' => __( 'Manual de usuario', 'taxocommerce-reset' ), 'technical' => __( 'Manual técnico', 'taxocommerce-reset' ),
            'functional' => __( 'Chequeo funcional', 'taxocommerce-reset' ), 'code' => __( 'Chequeo de código', 'taxocommerce-reset' ) );
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'inventory';
        }
        echo '<div class="wrap">';
        echo '<nav class="nav-tab-wrapper">';
        foreach ( $tabs as $key => $label ) {
            echo '<a class="' . esc_attr( 'nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) ) . '" href="' . esc_url( add_query_arg( array( 'page' => 'taxocommerce-reset', 'tab' => $key ), admin_url( 'tools.php' ) ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        if ( ! TCR_Inventory::permitted() ) {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Solo lectura: se requiere un entorno WordPress local, development o staging, o una URL de pruebas autorizada en wp-config.php. Multisite no admite borrado.', 'taxocommerce-reset' ) . '</p></div>';
        }
        if ( 'inventory' === $tab ) {
            self::inventory();
        } elseif ( 'reset' === $tab ) {
            self::job();
        } elseif ( 'user' === $tab ) {
            require TAXOCOMMERCE_RESET_PATH . 'includes/manual-usuario.php';
        } elseif ( 'technical' === $tab ) {
            require TAXOCOMMERCE_RESET_PATH . 'includes/manual-tecnico.php';
        } else {
            self::checks( $tab );
        }
        echo '</div>';
    }

    private static function checkbox( $value, $label, $disabled = false ) {
        echo '<label><input type="checkbox" name="items[]" value="' . esc_attr( $value ) . '"';
        disabled( $disabled );
        echo '> ' . esc_html( $label ) . '</label>';
    }
    private static function inventory() {
        $job = TCR_Job::state();
        $blocked = ! TCR_Inventory::permitted() || in_array( $job['status'] ?? '', array( 'running', 'paused' ), true );
        echo '<h2>' . esc_html__( 'Datos que se conservarán', 'taxocommerce-reset' ) . '</h2><p>' . esc_html__( 'Dominio, base de datos, credenciales, usuarios administrativos, plugins, temas y opciones. Los términos por defecto, tablas nativas y las colas de procesos están protegidos. No se elimina ninguna estructura de tabla.', 'taxocommerce-reset' ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="taxocommerce_reset_control"><input type="hidden" name="operation" value="start">';
        wp_nonce_field( 'taxocommerce_reset_control', 'tcr_nonce' );
        echo '<h2>' . esc_html__( 'Contenidos', 'taxocommerce-reset' ) . '</h2><p>' . esc_html__( 'Selecciona explícitamente cada grupo. Los contadores son orientativos.', 'taxocommerce-reset' ) . '</p>';
        echo '<p><button type="button" class="button" data-tcr-select="content">' . esc_html__( 'Seleccionar todos los contenidos', 'taxocommerce-reset' ) . '</button></p>';
        echo '<table class="widefat striped"><tbody>';
        foreach ( TCR_Inventory::post_types() as $type ) {
            $object = get_post_type_object( $type );
            $counts = wp_count_posts( $type );
            echo '<tr><td>';
            self::checkbox( 'post:' . $type, $object->labels->name . ' (' . $type . ')', $blocked || ( 'attachment' === $type && ! TCR_Inventory::upload_root() ) );
            echo '</td><td>' . esc_html( number_format_i18n( array_sum( (array) $counts ) ) ) . '</td></tr>';
        }
        echo '<tr><td>';
        self::checkbox( 'orders', __( 'Pedidos y reembolsos de WooCommerce (HPOS incluido)', 'taxocommerce-reset' ), $blocked || ! function_exists( 'wc_get_orders' ) );
        echo '</td><td></td></tr><tr><td>';
        self::checkbox( 'comments', __( 'Comentarios y valoraciones', 'taxocommerce-reset' ), $blocked );
        echo '</td><td></td></tr><tr><td>';
        self::checkbox( 'customers', __( 'Usuarios con rol exclusivamente cliente', 'taxocommerce-reset' ), $blocked );
        echo '</td><td></td></tr></tbody></table><h2>' . esc_html__( 'Categorías y atributos', 'taxocommerce-reset' ) . '</h2>';
        foreach ( TCR_Inventory::taxonomies() as $name ) {
            echo '<p>';
            self::checkbox( 'tax:' . $name, $name, $blocked );
            echo '</p>';
        }
        echo '<h2>' . esc_html__( 'Tablas de la base de datos', 'taxocommerce-reset' ) . '</h2><p>' . esc_html__( 'Inventario dinámico del prefijo de esta instalación. El tamaño y filas de InnoDB son estimaciones. Selecciona solo tablas cuyo contenido conozcas; una tabla auxiliar puede contener configuraciones o credenciales. Se conservan las estructuras.', 'taxocommerce-reset' ) . '</p>';
        echo '<p><button type="button" class="button" data-tcr-select="tables">' . esc_html__( 'Seleccionar tablas auxiliares (revisar antes de confirmar)', 'taxocommerce-reset' ) . '</button></p>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Tabla', 'taxocommerce-reset' ) . '</th><th>' . esc_html__( 'Registros estimados', 'taxocommerce-reset' ) . '</th><th>' . esc_html__( 'Datos e índices', 'taxocommerce-reset' ) . '</th></tr></thead><tbody>';
        foreach ( TCR_Inventory::tables() as $name => $info ) {
            echo '<tr><td>';
            self::checkbox( 'table:' . $name, $name, $blocked || ! $info['allowed'] );
            if ( ! $info['allowed'] ) {
                echo ' — ' . esc_html__( 'Protegida', 'taxocommerce-reset' );
            }
            echo '</td><td>' . esc_html( number_format_i18n( $info['rows'] ) ) . '</td><td>' . esc_html( size_format( $info['bytes'] ) ) . '</td></tr>';
        }
        echo '</tbody></table><h2>' . esc_html__( 'Archivos residuales de subidas', 'taxocommerce-reset' ) . '</h2><p>';
        self::checkbox( 'uploads', __( 'Eliminar archivos de Media residuales en uploads y sus carpetas año/mes, incluso sin registro de Media', 'taxocommerce-reset' ), $blocked || ! TCR_Inventory::upload_root() );
        echo '</p><p>' . esc_html__( 'No recorre directorios de plugins, cachés ni enlaces simbólicos. Para eliminar los archivos residuales debes seleccionar también Media. Los archivos asociados a otros contenidos pueden desaparecer: este modo es un vaciado total de Media, no una auditoría de uso.', 'taxocommerce-reset' ) . '</p>';
        echo '<h2>' . esc_html__( 'Confirmación del borrado definitivo', 'taxocommerce-reset' ) . '</h2><p><label>' . esc_html__( 'Prioridad CPU (1–5)', 'taxocommerce-reset' ) . ' <input type="number" min="1" max="5" name="priority" value="3"></label></p>';
        echo '<p><label><input type="checkbox" name="fast" value="1"> <strong>' . esc_html__( 'Vaciado rápido (SQL y archivos por bloques)', 'taxocommerce-reset' ) . '</strong></label></p><p>' . esc_html__( 'Solo para instalaciones de pruebas. Omite los hooks individuales de borrado de contenidos masivos. Selecciona también sus tablas auxiliares; conserva las configuraciones conocidas. Las eliminaciones parciales de contenidos, los pedidos y los clientes siguen usando las API nativas. Las categorías y etiquetas seleccionadas se vacían por bloques, conservando los términos por defecto.', 'taxocommerce-reset' ) . '</p>';
        self::truncate_option();
        echo '<p><label><input type="checkbox" name="backup" value="1" required> ' . esc_html__( 'Dispongo de copia externa de archivos y base de datos.', 'taxocommerce-reset' ) . '</label></p>';
        echo '<p><label><input type="checkbox" name="quiescent" value="1" required> ' . esc_html__( 'He detenido importaciones, sincronizaciones, ventas y demás procesos de escritura.', 'taxocommerce-reset' ) . '</label></p>';
        echo '<p><label>' . esc_html__( 'Escribe exactamente esta URL:', 'taxocommerce-reset' ) . ' <code>' . esc_html( home_url() ) . '</code><br><input class="regular-text" name="site" required autocomplete="off"></label></p>';
        echo '<p><label>' . esc_html__( 'Escribe RESET para autorizar el borrado irreversible:', 'taxocommerce-reset' ) . ' <input name="phrase" required autocomplete="off"></label></p>';
        submit_button( __( 'Iniciar vaciado seleccionado', 'taxocommerce-reset' ), 'delete', 'submit', true, $blocked ? array( 'disabled' => 'disabled' ) : array() );
        echo '</form>';
    }

    private static function truncate_option() {
        echo '<p><label><input type="checkbox" name="truncate_aux" value="1"> ' . esc_html__( 'TRUNCATE de tablas auxiliares seleccionadas (solo modo rápido)', 'taxocommerce-reset' ) . '</label></p><p class="description">' . esc_html__( 'Puede recuperar espacio de tablas InnoDB y reinicia sus identificadores. Actívalo solo si no conservas datos que dependan de esos identificadores. Las tablas con claves externas, triggers o permisos insuficientes usan DELETE. Nunca se aplica a tablas protegidas.', 'taxocommerce-reset' ) . '</p>';
    }

    private static function job() {
        $job = TCR_Job::state();
        $summary = TCR_Job::summary( $job );
        $labels = array( 'status' => __( 'Estado', 'taxocommerce-reset' ), 'mode' => __( 'Modo', 'taxocommerce-reset' ),
            'current' => __( 'Tarea actual', 'taxocommerce-reset' ), 'groups' => __( 'Grupos completados', 'taxocommerce-reset' ),
            'batch' => __( 'Último lote', 'taxocommerce-reset' ), 'rate' => __( 'Operaciones/minuto (último lote)', 'taxocommerce-reset' ),
            'seconds' => __( 'Duración del lote (s)', 'taxocommerce-reset' ), 'cpu' => __( 'CPU PHP (%)', 'taxocommerce-reset' ),
            'memory' => __( 'Memoria PHP (MB)', 'taxocommerce-reset' ), 'bytes' => __( 'Archivos residuales liberados (bytes)', 'taxocommerce-reset' ),
            'last' => __( 'Última actividad', 'taxocommerce-reset' ) );
        echo '<h2>' . esc_html__( 'Estado del reset', 'taxocommerce-reset' ) . '</h2><table class="widefat striped"><tbody>';
        foreach ( $labels as $key => $label ) {
            echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td data-tcr-metric="' . esc_attr( $key ) . '">—</td></tr>';
        }
        echo '</tbody></table><p><progress data-tcr-progress max="100" value="0" style="width:100%"></progress></p><p data-tcr-message></p><h3>' . esc_html__( 'Resultados por grupo', 'taxocommerce-reset' ) . '</h3><table class="widefat striped"><tbody data-tcr-results>';
        foreach ( $summary['results'] as $name => $count ) {
            echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( number_format_i18n( $count ) ) . '</td></tr>';
        }
        echo '</tbody></table><details><summary>' . esc_html__( 'Diagnóstico JSON', 'taxocommerce-reset' ) . '</summary><pre data-tcr-status>' . esc_html( wp_json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';
        if ( ! TCR_Inventory::permitted() ) {
            return;
        }
        if ( in_array( $job['status'] ?? '', array( 'paused', 'error' ), true ) && (int) ( $job['actor'] ?? 0 ) === get_current_user_id() ) {
            echo '<h3>' . esc_html__( 'Cambiar modo del trabajo existente', 'taxocommerce-reset' ) . '</h3><p>' . esc_html__( 'Se conserva la selección y el progreso. El modo rápido omite los hooks individuales de borrado masivo; las tablas auxiliares deben estar incluidas en la selección original.', 'taxocommerce-reset' ) . '</p>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="taxocommerce_reset_control"><input type="hidden" name="operation" value="' . esc_attr( empty( $job['fast'] ) ? 'fast' : 'native' ) . '">';
            wp_nonce_field( 'taxocommerce_reset_control', 'tcr_nonce' );
            echo '<p><label>' . esc_html__( 'Escribe RESET para cambiar de modo:', 'taxocommerce-reset' ) . ' <input name="phrase" required autocomplete="off"></label></p>';
            if ( empty( $job['fast'] ) ) {
                self::truncate_option();
            }
            submit_button( empty( $job['fast'] ) ? __( 'Activar modo rápido', 'taxocommerce-reset' ) : __( 'Volver a modo nativo', 'taxocommerce-reset' ), 'secondary', 'submit', false );
            echo '</form><p>' . esc_html__( 'Después pulsa Reanudar.', 'taxocommerce-reset' ) . '</p>';
        }
        $ops = array( 'pause' => __( 'Pausar', 'taxocommerce-reset' ), 'resume' => __( 'Reanudar', 'taxocommerce-reset' ), 'stop' => __( 'Detener', 'taxocommerce-reset' ) );
        foreach ( $ops as $op => $label ) {
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="taxocommerce_reset_control"><input type="hidden" name="operation" value="' . esc_attr( $op ) . '">';
            wp_nonce_field( 'taxocommerce_reset_control', 'tcr_nonce' );
            submit_button( $label, 'secondary', 'submit', false );
            echo '</form> ';
        }
    }

    private static function checks( $tab ) {
        global $wpdb;
        $checks = array();
        if ( 'functional' === $tab ) {
            $tables = TCR_Inventory::tables();
            $checks = array(
                __( 'Inventario dinámico y opciones protegidas', 'taxocommerce-reset' ) => isset( $tables[ $wpdb->options ] ) && ! $tables[ $wpdb->options ]['allowed'],
                __( 'Usuarios y metadatos protegidos', 'taxocommerce-reset' ) => ! TCR_Inventory::table_allowed( $wpdb->users, $wpdb->prefix, $wpdb->tables( 'all', true ) ),
                __( 'API nativa de contenidos', 'taxocommerce-reset' ) => function_exists( 'wp_delete_post' ) && function_exists( 'wp_delete_attachment' ),
                __( 'Prioridades y lotes limitados', 'taxocommerce-reset' ) => TCR_Job::limits( 1 )['items'] < TCR_Job::limits( 5 )['items'],
                __( 'API de ejecución persistente', 'taxocommerce-reset' ) => has_action( TCR_Job::HOOK ) && function_exists( 'wp_remote_post' ),
            );
        } else {
            $paths = array( 'taxocommerce-reset.php', 'includes/class-tcr-inventory.php', 'includes/class-tcr-job.php', 'includes/class-tcr-fast.php', 'includes/class-tcr-admin.php', 'includes/manual-usuario.php', 'includes/manual-tecnico.php', 'includes/admin-branding.php' );
            foreach ( $paths as $path ) {
                $valid = false;
                try {
                    // Local bundled files only; token parsing does not execute source code.
                    $source = file_get_contents( TAXOCOMMERCE_RESET_PATH . $path );
                    $valid = is_string( $source ) && count( token_get_all( $source, TOKEN_PARSE ) ) > 0;
                    if ( $valid ) {
                        foreach ( token_get_all( $source ) as $token ) {
                            if ( is_array( $token ) && T_EVAL === $token[0] ) {
                                $valid = false;
                            }
                        }
                    }
                } catch ( Throwable $exception ) {
                    $valid = false;
                }
                $checks[ $path ] = $valid;
            }
            echo '<p>' . esc_html__( 'Chequeo local de sintaxis y uso de eval; no sustituye al Plugin Check oficial de GitHub.', 'taxocommerce-reset' ) . '</p>';
        }
        echo '<p>' . esc_html__( 'Pruebas de solo lectura. No ejecutan ningún borrado.', 'taxocommerce-reset' ) . '</p><table class="widefat striped"><tbody>';
        foreach ( $checks as $name => $passed ) {
            echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( $passed ? __( 'Correcto', 'taxocommerce-reset' ) : __( 'Revisar', 'taxocommerce-reset' ) ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
}
