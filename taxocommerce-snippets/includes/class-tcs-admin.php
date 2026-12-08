<?php
/**
 * Native WordPress administration and in-plugin manuals.
 *
 * @package TaxoCommerceSnippets
 */

defined( 'ABSPATH' ) || exit;

final class TCS_Admin {
    /**
     * Expose optional module information in the TaxoCommerce Core dashboard.
     * Standalone installs never require Core to be available.
     *
     * @param object $core Optional Core instance.
     * @return void
     */
    public static function register_core( $core ) {
        if ( is_object( $core ) && method_exists( $core, 'register_module' ) ) {
            $core->register_module(
                'snippets',
                array(
                    'name'        => 'TaxoCommerce Snippets',
                    'version'     => TAXOCOMMERCE_SNIPPETS_VERSION,
                    'status'      => 'active',
                    'description' => __( 'Fragmentos reutilizables con shortcodes propios.', 'taxocommerce-snippets' ),
                    'admin_url'   => admin_url( 'edit.php?post_type=' . TCS_Snippets::TYPE ),
                )
            );
        }
    }

    /**
     * Keep all tools accessible without creating extra TaxoCommerce menu items.
     * The native WordPress post-type submenu is the single Snippets entry.
     * Hidden admin pages preserve existing bookmarks and permission checks.
     */
    public static function menu() {
        add_submenu_page( null, __( 'Manual de usuario de Snippets', 'taxocommerce-snippets' ), __( 'Manual de usuario', 'taxocommerce-snippets' ), 'manage_options', 'tcs-user-manual', array( __CLASS__, 'manual_user' ) );
        add_submenu_page( null, __( 'Manual técnico de Snippets', 'taxocommerce-snippets' ), __( 'Manual técnico', 'taxocommerce-snippets' ), 'manage_options', 'tcs-technical-manual', array( __CLASS__, 'manual_technical' ) );
        add_submenu_page( null, __( 'Autocheck de Snippets', 'taxocommerce-snippets' ), __( 'Autocheck', 'taxocommerce-snippets' ), 'manage_options', 'tcs-autocheck', array( __CLASS__, 'autocheck' ) );
    }

    /** Tabs on WordPress's native list and editor; no replacement CRUD interface. */
    public static function native_tabs() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $screen = get_current_screen();
        if ( ! $screen || TCS_Snippets::TYPE !== $screen->post_type ) {
            return;
        }
        $active = 'post' === $screen->base && 'add' === $screen->action ? 'new' : 'list';
        self::tabs( $active );
    }

    /** One internal navigation bar shared by the list, editor and tool pages. */
    public static function tabs( $active ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $tabs = array(
            'list' => array(
                'label' => __( 'Fragmentos', 'taxocommerce-snippets' ),
                'url' => admin_url( 'edit.php?post_type=' . TCS_Snippets::TYPE ),
            ),
            'new' => array(
                'label' => __( 'Añadir', 'taxocommerce-snippets' ),
                'url' => admin_url( 'post-new.php?post_type=' . TCS_Snippets::TYPE ),
            ),
            'user' => array(
                'label' => __( 'Manual de usuario', 'taxocommerce-snippets' ),
                'url' => admin_url( 'admin.php?page=tcs-user-manual' ),
            ),
            'technical' => array(
                'label' => __( 'Manual técnico', 'taxocommerce-snippets' ),
                'url' => admin_url( 'admin.php?page=tcs-technical-manual' ),
            ),
            'autocheck' => array(
                'label' => __( 'Autocheck', 'taxocommerce-snippets' ),
                'url' => admin_url( 'admin.php?page=tcs-autocheck' ),
            ),
        );
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Herramientas de TaxoCommerce Snippets', 'taxocommerce-snippets' ) . '">';
        foreach ( $tabs as $slug => $tab ) {
            $class = 'nav-tab' . ( $active === $slug ? ' nav-tab-active' : '' );
            echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $tab['url'] ) . '">' . esc_html( $tab['label'] ) . '</a>';
        }
        echo '</nav>';
    }

    /** Restore the family menu highlight while viewing a hidden tool page. */
    public static function parent_file( $parent ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation, no state changes.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( in_array( $page, array( 'tcs-user-manual', 'tcs-technical-manual', 'tcs-autocheck' ), true ) ) {
            return function_exists( 'taxocommerce_core' ) ? 'taxocommerce-core' : 'edit.php?post_type=' . TCS_Snippets::TYPE;
        }
        return $parent;
    }

    /** Highlight only Snippets, never a separate manual or Autocheck item. */
    public static function submenu_file( $submenu ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation, no state changes.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        return in_array( $page, array( 'tcs-user-manual', 'tcs-technical-manual', 'tcs-autocheck' ), true )
            ? 'edit.php?post_type=' . TCS_Snippets::TYPE : $submenu;
    }

    /** Add the content editor and read-only identifiers. */
    public static function meta_boxes() {
        add_meta_box( 'tcs_snippet_code', __( 'Código del fragmento (HTML y shortcodes)', 'taxocommerce-snippets' ), array( __CLASS__, 'editor' ), TCS_Snippets::TYPE, 'normal', 'high' );
        add_meta_box( 'tcs_snippet_metadata', __( 'Publicación y reutilización', 'taxocommerce-snippets' ), array( __CLASS__, 'details' ), TCS_Snippets::TYPE, 'side', 'default' );
    }

    /** Editable, sanitized HTML stored in post meta. */
    public static function editor( $post ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_nonce_field( 'tcs_snippet_save_' . $post->ID, 'tcs_snippet_nonce' );
        $html = get_post_meta( $post->ID, TCS_Snippets::CODE_META, true );
        ?>
        <p><?php esc_html_e( 'Escribe HTML seguro y, si lo necesitas, shortcodes registrados de otros plugins (por ejemplo, [products limit="4"]). No se ejecuta PHP ni JavaScript introducido como código.', 'taxocommerce-snippets' ); ?></p>
        <textarea name="tcs_snippet_html" id="tcs_snippet_html" rows="16" spellcheck="false" style="width:100%;font-family:monospace" aria-label="<?php esc_attr_e( 'Código HTML seguro del fragmento', 'taxocommerce-snippets' ); ?>"><?php echo esc_textarea( (string) $html ); ?></textarea>
        <p class="description"><?php esc_html_e( 'El fragmento solo se muestra al publicarlo y activarlo. Dale un nombre de shortcode en el panel lateral para llamarlo desde cualquier plantilla compatible.', 'taxocommerce-snippets' ); ?></p>
        <?php
    }

    /** Enabled toggle, shortcode and immutable WordPress timestamps. */
    public static function details( $post ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $saved = metadata_exists( 'post', $post->ID, TCS_Snippets::ACTIVE_META );
        $enabled = ! $saved || '1' === get_post_meta( $post->ID, TCS_Snippets::ACTIVE_META, true );
        $alias = get_post_meta( $post->ID, TCS_Snippets::ALIAS_META, true );
        ?>
        <p><label for="tcs_snippet_alias"><strong><?php esc_html_e( 'Identificador de tu shortcode', 'taxocommerce-snippets' ); ?></strong></label></p>
        <p><input name="tcs_snippet_alias" id="tcs_snippet_alias" type="text" value="<?php echo esc_attr( is_string( $alias ) ? $alias : '' ); ?>" placeholder="codigo_para_listar_cosas_" maxlength="66" pattern="\\[?[A-Za-z][A-Za-z0-9_]*\\]?" style="width:100%" autocomplete="off"></p>
        <p class="description"><?php esc_html_e( 'Escribe un nombre único: letras, números y guiones bajos; debe empezar por una letra. Puedes incluir los corchetes. Si cambias el nombre, las referencias anteriores dejarán de funcionar.', 'taxocommerce-snippets' ); ?></p>
        <p><label><input type="checkbox" name="tcs_snippet_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Activo', 'taxocommerce-snippets' ); ?></label></p>
        <?php if ( $post->ID && 'auto-draft' !== $post->post_status ) : ?>
            <p><strong><?php esc_html_e( 'Shortcode para compartir', 'taxocommerce-snippets' ); ?></strong></p>
            <p><input type="text" readonly onclick="this.select()" value="<?php echo esc_attr( TCS_Snippets::code( $post->ID ) ); ?>" style="width:100%" aria-label="<?php esc_attr_e( 'Shortcode para compartir', 'taxocommerce-snippets' ); ?>"></p>
            <p class="description"><?php esc_html_e( 'Llamada alternativa compatible con versiones anteriores:', 'taxocommerce-snippets' ); ?> <code><?php echo esc_html( TCS_Snippets::legacy_code( $post->ID ) ); ?></code></p>
            <p><strong><?php esc_html_e( 'Creado', 'taxocommerce-snippets' ); ?>:</strong> <?php echo esc_html( get_the_date( 'Y-m-d H:i', $post ) ); ?></p>
            <p><strong><?php esc_html_e( 'Modificado', 'taxocommerce-snippets' ); ?>:</strong> <?php echo esc_html( get_the_modified_date( 'Y-m-d H:i', $post ) ); ?></p>
        <?php else : ?>
            <p class="description"><?php esc_html_e( 'El shortcode estará disponible tras guardar el fragmento.', 'taxocommerce-snippets' ); ?></p>
        <?php endif; ?>
        <p class="description"><?php esc_html_e( 'Un fragmento en borrador, en la papelera o desactivado no se muestra en la web.', 'taxocommerce-snippets' ); ?></p>
        <?php
    }

    /** Display validation failures without overwriting an earlier working shortcode. */
    public static function alias_notices() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice; saving remains nonce protected.
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_GET['tcs_snippet_error'] ) || ! is_string( $_GET['tcs_snippet_error'] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only an allowlisted read-only message key is consumed.
        $error = sanitize_key( wp_unslash( $_GET['tcs_snippet_error'] ) );
        $messages = array(
            'invalid' => __( 'El identificador no es válido. Usa letras, números y guiones bajos, comenzando por una letra (máximo 64 caracteres). El nombre anterior se ha conservado.', 'taxocommerce-snippets' ),
            'collision' => __( 'Este shortcode ya pertenece a otro fragmento o plugin. Introduce un nombre diferente; el identificador anterior se ha conservado.', 'taxocommerce-snippets' ),
        );
        if ( ! isset( $messages[ $error ] ) ) {
            return;
        }
        echo '<div class="notice notice-error is-dismissible"><p>' . esc_html( $messages[ $error ] ) . '</p></div>';
    }

    /** Extend the native WordPress list with shortcode and enabled state. */
    public static function columns( $columns ) {
        $columns['tcs_shortcode'] = __( 'Shortcode propio', 'taxocommerce-snippets' );
        $columns['tcs_enabled'] = __( 'Estado', 'taxocommerce-snippets' );
        $columns['tcs_created'] = __( 'Creado', 'taxocommerce-snippets' );
        $columns['tcs_modified'] = __( 'Modificado', 'taxocommerce-snippets' );
        return $columns;
    }

    /** Display native ID and dates, escaped. */
    public static function column( $column, $id ) {
        if ( 'tcs_shortcode' === $column ) {
            echo '<code>' . esc_html( TCS_Snippets::code( $id ) ) . '</code>';
        } elseif ( 'tcs_enabled' === $column ) {
            $enabled = '1' === (string) get_post_meta( $id, TCS_Snippets::ACTIVE_META, true ) && 'publish' === get_post_status( $id );
            echo esc_html( $enabled ? __( 'Activo', 'taxocommerce-snippets' ) : __( 'Inactivo', 'taxocommerce-snippets' ) );
        } elseif ( 'tcs_created' === $column ) {
            echo esc_html( get_the_date( 'Y-m-d H:i', $id ) );
        } elseif ( 'tcs_modified' === $column ) {
            echo esc_html( get_the_modified_date( 'Y-m-d H:i', $id ) );
        }
    }

    /** Quick link from the installed plugins screen. */
    public static function plugin_links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'edit.php?post_type=' . TCS_Snippets::TYPE ) ) . '">' . esc_html__( 'Administrar fragmentos', 'taxocommerce-snippets' ) . '</a>' );
        return $links;
    }

    /** User-facing manual directly available from administration. */
    public static function manual_user() {
        self::doc_page( __( 'Manual de usuario', 'taxocommerce-snippets' ), 'manual-usuario.php' );
    }

    /** Technical manual directly available from administration. */
    public static function manual_technical() {
        self::doc_page( __( 'Manual técnico', 'taxocommerce-snippets' ), 'manual-tecnico.php' );
    }

    /** Render a bundled and non-editable document, with a permission gate. */
    private static function doc_page( $title, $file ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-snippets' ) );
        }
        echo '<div class="wrap"><h1>' . esc_html( $title ) . '</h1>';
        self::tabs( 'manual-usuario.php' === $file ? 'user' : 'technical' );
        require TAXOCOMMERCE_SNIPPETS_PATH . 'includes/' . $file;
        echo '</div>';
    }

    /** Run lightweight functional and static-presence checks without changing content. */
    public static function autocheck() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-snippets' ) );
        }
        $checks = array(
            __( 'Tipo privado de fragmento registrado', 'taxocommerce-snippets' ) => post_type_exists( TCS_Snippets::TYPE ) && ! is_post_type_viewable( TCS_Snippets::TYPE ),
            __( 'Shortcode registrado', 'taxocommerce-snippets' ) => shortcode_exists( TCS_Snippets::SHORTCODE ),
            __( 'API de limpieza HTML disponible', 'taxocommerce-snippets' ) => function_exists( 'wp_kses_post' ),
            __( 'API de comprobación de permisos disponible', 'taxocommerce-snippets' ) => function_exists( 'current_user_can' ),
            __( 'Editor y manuales presentes', 'taxocommerce-snippets' ) => is_readable( TAXOCOMMERCE_SNIPPETS_PATH . 'includes/class-tcs-admin.php' ) && is_readable( TAXOCOMMERCE_SNIPPETS_PATH . 'includes/manual-usuario.php' ) && is_readable( TAXOCOMMERCE_SNIPPETS_PATH . 'includes/manual-tecnico.php' ),
            __( 'Shortcode de compatibilidad y alias personalizados', 'taxocommerce-snippets' ) => 0 === strpos( TCS_Snippets::legacy_code( 1 ), '[taxocommerce_snippet id=' ) && is_callable( array( 'TCS_Snippets', 'register_aliases' ) ),
        );
        echo '<div class="wrap"><h1>' . esc_html__( 'Autocheck de TaxoCommerce Snippets', 'taxocommerce-snippets' ) . '</h1>';
        self::tabs( 'autocheck' );
        echo '<p>' . esc_html__( 'Comprobaciones de lectura y registro; no crean, ejecutan ni borran fragmentos. Las pruebas completas de sintaxis y WordPress Plugin Check se realizan en GitHub.', 'taxocommerce-snippets' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Comprobación', 'taxocommerce-snippets' ) . '</th><th>' . esc_html__( 'Resultado', 'taxocommerce-snippets' ) . '</th></tr></thead><tbody>';
        foreach ( $checks as $title => $passed ) {
            echo '<tr><td>' . esc_html( $title ) . '</td><td>' . esc_html( $passed ? __( 'Correcto', 'taxocommerce-snippets' ) : __( 'Revisar', 'taxocommerce-snippets' ) ) . '</td></tr>';
        }
        echo '</tbody></table><h2>' . esc_html__( 'Checklist de calidad', 'taxocommerce-snippets' ) . '</h2>';
        echo '<p>' . esc_html__( 'Validar además: creación, edición y cambio de alias, colisiones, desactivación, papelera, fechas, permisos, nonces, HTML filtrado, composición de shortcodes y protección de recursión, sintaxis PHP y Plugin Check oficial.', 'taxocommerce-snippets' ) . '</p></div>';
    }
}
