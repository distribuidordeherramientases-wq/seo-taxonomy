<?php
/**
 * Native WordPress administration and in-plugin manuals.
 *
 * @package TaxoCommerceSnippets
 */

defined( 'ABSPATH' ) || exit;

final class TCS_Admin {
    /** Register management and documentation screens. */
    public static function menu() {
        $root = 'edit.php?post_type=' . TCS_Snippets::TYPE;
        add_submenu_page( $root, __( 'Manual de usuario', 'taxocommerce-snippets' ), __( 'Manual de usuario', 'taxocommerce-snippets' ), 'manage_options', 'tcs-user-manual', array( __CLASS__, 'manual_user' ) );
        add_submenu_page( $root, __( 'Manual técnico', 'taxocommerce-snippets' ), __( 'Manual técnico', 'taxocommerce-snippets' ), 'manage_options', 'tcs-technical-manual', array( __CLASS__, 'manual_technical' ) );
        add_submenu_page( $root, __( 'Autocheck', 'taxocommerce-snippets' ), __( 'Autocheck', 'taxocommerce-snippets' ), 'manage_options', 'tcs-autocheck', array( __CLASS__, 'autocheck' ) );
    }

    /** Add the content editor and read-only identifiers. */
    public static function meta_boxes() {
        add_meta_box( 'tcs_snippet_code', __( 'Contenido HTML del fragmento', 'taxocommerce-snippets' ), array( __CLASS__, 'editor' ), TCS_Snippets::TYPE, 'normal', 'high' );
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
        <p><?php esc_html_e( 'Introduce HTML seguro. WordPress elimina scripts, PHP, eventos JavaScript y etiquetas no permitidas al guardar. No se ejecuta código PHP.', 'taxocommerce-snippets' ); ?></p>
        <textarea name="tcs_snippet_html" id="tcs_snippet_html" rows="16" spellcheck="false" style="width:100%;font-family:monospace" aria-label="<?php esc_attr_e( 'Código HTML seguro del fragmento', 'taxocommerce-snippets' ); ?>"><?php echo esc_textarea( (string) $html ); ?></textarea>
        <p class="description"><?php esc_html_e( 'El contenido solo se muestra al publicar y activar este fragmento. Utiliza el shortcode de la columna lateral para compartirlo.', 'taxocommerce-snippets' ); ?></p>
        <?php
    }

    /** Enabled toggle, shortcode and immutable WordPress timestamps. */
    public static function details( $post ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $saved = metadata_exists( 'post', $post->ID, TCS_Snippets::ACTIVE_META );
        $enabled = ! $saved || '1' === get_post_meta( $post->ID, TCS_Snippets::ACTIVE_META, true );
        ?>
        <p><label><input type="checkbox" name="tcs_snippet_enabled" value="1" <?php checked( $enabled ); ?>> <?php esc_html_e( 'Activo', 'taxocommerce-snippets' ); ?></label></p>
        <?php if ( $post->ID && 'auto-draft' !== $post->post_status ) : ?>
            <p><strong><?php esc_html_e( 'Shortcode para compartir', 'taxocommerce-snippets' ); ?></strong></p>
            <p><input type="text" readonly onclick="this.select()" value="<?php echo esc_attr( TCS_Snippets::code( $post->ID ) ); ?>" style="width:100%" aria-label="<?php esc_attr_e( 'Shortcode para compartir', 'taxocommerce-snippets' ); ?>"></p>
            <p><strong><?php esc_html_e( 'Creado', 'taxocommerce-snippets' ); ?>:</strong> <?php echo esc_html( get_the_date( 'Y-m-d H:i', $post ) ); ?></p>
            <p><strong><?php esc_html_e( 'Modificado', 'taxocommerce-snippets' ); ?>:</strong> <?php echo esc_html( get_the_modified_date( 'Y-m-d H:i', $post ) ); ?></p>
        <?php else : ?>
            <p class="description"><?php esc_html_e( 'El shortcode estará disponible tras guardar el fragmento.', 'taxocommerce-snippets' ); ?></p>
        <?php endif; ?>
        <p class="description"><?php esc_html_e( 'Un fragmento en borrador, en la papelera o desactivado no se muestra en la web.', 'taxocommerce-snippets' ); ?></p>
        <?php
    }

    /** Extend the native WordPress list with shortcode and enabled state. */
    public static function columns( $columns ) {
        $columns['tcs_shortcode'] = __( 'Shortcode', 'taxocommerce-snippets' );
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

    /** Keep WordPress standard Edit/Trash actions. */
    public static function row_actions( $actions, $post ) {
        return $actions;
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
            __( 'Metadatos y shortcode seguros para identificar registros', 'taxocommerce-snippets' ) => 0 === strpos( TCS_Snippets::code( 1 ), '[taxocommerce_snippet id=' ),
        );
        echo '<div class="wrap"><h1>' . esc_html__( 'Autocheck de TaxoCommerce Snippets', 'taxocommerce-snippets' ) . '</h1>';
        echo '<p>' . esc_html__( 'Comprobaciones de lectura y registro; no crean, ejecutan ni borran fragmentos. Las pruebas completas de sintaxis y WordPress Plugin Check se realizan en GitHub.', 'taxocommerce-snippets' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Comprobación', 'taxocommerce-snippets' ) . '</th><th>' . esc_html__( 'Resultado', 'taxocommerce-snippets' ) . '</th></tr></thead><tbody>';
        foreach ( $checks as $title => $passed ) {
            echo '<tr><td>' . esc_html( $title ) . '</td><td>' . esc_html( $passed ? __( 'Correcto', 'taxocommerce-snippets' ) : __( 'Revisar', 'taxocommerce-snippets' ) ) . '</td></tr>';
        }
        echo '</tbody></table><h2>' . esc_html__( 'Checklist de calidad', 'taxocommerce-snippets' ) . '</h2>';
        echo '<p>' . esc_html__( 'Validar además: creación, edición, desactivación, papelera, fecha de modificación, permisos, nonces, HTML filtrado, shortcodes en cabecera y páginas, sintaxis PHP y Plugin Check oficial.', 'taxocommerce-snippets' ) . '</p></div>';
    }
}
