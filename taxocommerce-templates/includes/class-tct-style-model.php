<?php
/**
 * Optional shared style controls for the Header and Footer designers.
 *
 * The model is kept as one installation-specific JSON file, outside plugin
 * directories, so updating Templates cannot overwrite customer choices.
 *
 * @package TaxoCommerceTemplates
 */

defined( 'ABSPATH' ) || exit;

final class TCT_Style_Model {
    const RELATIVE_PATH = '/taxocommerce-templates/styles/style-model.json';

    public static function defaults() {
        return array(
            'version' => 1,
            'parts'   => array(
                'header' => array( 'text_color' => false ),
                'footer' => array( 'text_color' => false ),
            ),
        );
    }

    /** Reject unknown fields and keep disabled controls disabled by default. */
    public static function normalize( $raw ) {
        $model = self::defaults();
        if ( ! is_array( $raw ) || ! isset( $raw['parts'] ) || ! is_array( $raw['parts'] ) ) {
            return $model;
        }
        foreach ( array( 'header', 'footer' ) as $part ) {
            if ( isset( $raw['parts'][ $part ] ) && is_array( $raw['parts'][ $part ] ) ) {
                $model['parts'][ $part ]['text_color'] = true === ( $raw['parts'][ $part ]['text_color'] ?? false );
            }
        }
        return $model;
    }

    /** Keep only supported per-block values; do not allow arbitrary CSS. */
    public static function sanitize_block_style( $raw ) {
        $clean = array();
        if ( ! is_array( $raw ) ) {
            return $clean;
        }
        if ( isset( $raw['text_color'] ) && is_string( $raw['text_color'] ) ) {
            $color = sanitize_hex_color( $raw['text_color'] );
            if ( $color ) {
                $clean['text_color'] = $color;
            }
        }
        return $clean;
    }

    /** Return the site's uploads path; never write inside the plugin. */
    public static function file_path() {
        $uploads = wp_upload_dir( null, false );
        if ( ! is_array( $uploads ) || ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return '';
        }
        return rtrim( (string) $uploads['basedir'], '/\\' ) . self::RELATIVE_PATH;
    }

    public static function read() {
        $path = self::file_path();
        if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
            return self::defaults();
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a small local configuration file, never a remote URL.
        $json = file_get_contents( $path, false, null, 0, 16384 );
        if ( ! is_string( $json ) ) {
            return self::defaults();
        }
        return self::normalize( json_decode( $json, true ) );
    }

    public static function enabled( $part, $property ) {
        $model = self::read();
        return ! empty( $model['parts'][ $part ][ $property ] );
    }

    /** Safe filesystem operation with no PHP/CSS execution or code editing. */
    public static function write( $model ) {
        $path = self::file_path();
        if ( '' === $path ) {
            return new WP_Error( 'tct_styles_path', __( 'No se encuentra la carpeta de subidas de WordPress.', 'taxocommerce-templates' ) );
        }
        $folder = dirname( $path );
        if ( ! wp_mkdir_p( $folder ) ) {
            return new WP_Error( 'tct_styles_dir', __( 'No se puede crear la carpeta de estilos.', 'taxocommerce-templates' ) );
        }
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        global $wp_filesystem;
        if ( ! $wp_filesystem && ! WP_Filesystem() ) {
            return new WP_Error( 'tct_styles_filesystem', __( 'WordPress no permite guardar el archivo de estilos.', 'taxocommerce-templates' ) );
        }
        if ( ! $wp_filesystem || ! $wp_filesystem->is_writable( $folder ) ) {
            return new WP_Error( 'tct_styles_writable', __( 'La carpeta de estilos no tiene permisos de escritura.', 'taxocommerce-templates' ) );
        }
        $protect = array(
            '.htaccess' => "Require all denied\nDeny from all\n",
            'web.config' => '<?xml version="1.0"?><configuration><system.webServer><security><authorization><deny users="*" /></authorization></security></system.webServer></configuration>',
        );
        foreach ( $protect as $name => $contents ) {
            if ( ! $wp_filesystem->exists( $folder . '/' . $name ) && ! $wp_filesystem->put_contents( $folder . '/' . $name, $contents, 0644 ) ) {
                return new WP_Error( 'tct_styles_protect', __( 'No se ha podido proteger el directorio de estilos.', 'taxocommerce-templates' ) );
            }
        }
        $payload = wp_json_encode( self::normalize( $model ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $payload ) ) {
            return new WP_Error( 'tct_styles_json', __( 'No se ha podido generar el archivo JSON.', 'taxocommerce-templates' ) );
        }
        $temp = $path . '.tmp';
        if ( ! $wp_filesystem->put_contents( $temp, $payload . "\n", 0644 ) || ! $wp_filesystem->move( $temp, $path, true ) ) {
            $wp_filesystem->delete( $temp );
            return new WP_Error( 'tct_styles_write', __( 'No se ha podido guardar el archivo JSON de estilos.', 'taxocommerce-templates' ) );
        }
        return true;
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-templates' ) );
        }
        check_admin_referer( 'tct_style_model_save' );
        $model = self::defaults();
        $model['parts']['header']['text_color'] = isset( $_POST['header_text_color'] );
        $model['parts']['footer']['text_color'] = isset( $_POST['footer_text_color'] );
        $result = self::write( $model );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), '', array( 'back_link' => true ) );
        }
        wp_safe_redirect( add_query_arg( array( 'page' => 'taxocommerce-templates', 'tab' => 'styles', 'tct_styles_saved' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $model = self::read();
        echo '<div class="wrap"><h2>' . esc_html__( 'Modelo de estilos', 'taxocommerce-templates' ) . '</h2>';
        echo '<p>' . esc_html__( 'Activa únicamente los controles que quieras ofrecer al editar un bloque. Cabecera y Pie usan el mismo formulario de estilo, sin alterar sus diseños actuales.', 'taxocommerce-templates' ) . '</p>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success message, write protected by nonce.
        if ( isset( $_GET['tct_styles_saved'] ) ) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Modelo de estilos guardado en un archivo JSON de esta instalación.', 'taxocommerce-templates' ) . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tct_style_model_save">';
        wp_nonce_field( 'tct_style_model_save' );
        echo '<table class="widefat striped" style="max-width:760px"><thead><tr><th>' . esc_html__( 'Propiedad', 'taxocommerce-templates' ) . '</th><th>' . esc_html__( 'Cabecera', 'taxocommerce-templates' ) . '</th><th>' . esc_html__( 'Pie de página', 'taxocommerce-templates' ) . '</th></tr></thead><tbody>';
        echo '<tr><th scope="row">' . esc_html__( 'Color del texto', 'taxocommerce-templates' ) . '</th>';
        foreach ( array( 'header', 'footer' ) as $part ) {
            $name = $part . '_text_color';
            echo '<td><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $model['parts'][ $part ]['text_color'] ), true, false ) . '> ' . esc_html__( 'Habilitar', 'taxocommerce-templates' ) . '</label></td>';
        }
        echo '</tr></tbody></table>';
        echo '<p class="description">' . esc_html__( 'Desactivar un control lo oculta en el editor, pero no borra los valores guardados. Los cambios de estilos de los bloques solo llegan a la web al publicar Cabecera o Pie.', 'taxocommerce-templates' ) . '</p>';
        submit_button( __( 'Guardar modelo de estilos', 'taxocommerce-templates' ) );
        echo '</form></div>';
    }
}
