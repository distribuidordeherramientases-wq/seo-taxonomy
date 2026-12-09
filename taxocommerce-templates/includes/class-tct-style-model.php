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

    const TEXT_PROPERTIES = array(
        'text_color', 'font_size', 'font_family', 'font_weight',
        'background_color', 'line_height', 'text_align',
    );

    const TEXT_BLOCKS = array( 'title', 'tagline', 'text', 'phone', 'email', 'copyright' );

    /** Central, extensible catalog. Each block instance keeps its existing stable ID. */
    public static function schema() {
        return array(
            'text' => array(
                'label' => __( 'Texto', 'taxocommerce-templates' ),
                'blocks' => self::TEXT_BLOCKS,
                'properties' => array(
                    'text_color' => array( 'label' => __( 'Color del texto', 'taxocommerce-templates' ), 'type' => 'color' ),
                    'font_size' => array( 'label' => __( 'Tamaño del texto', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 10, 'max' => 96, 'step' => 1, 'unit' => 'px' ),
                    'font_family' => array(
                        'label' => __( 'Tipo de letra', 'taxocommerce-templates' ),
                        'type' => 'select',
                        'options' => array(
                            'inherit' => __( 'Heredar del tema', 'taxocommerce-templates' ),
                            'system-ui' => __( 'Fuente del sistema', 'taxocommerce-templates' ),
                            'Arial' => 'Arial', 'Georgia' => 'Georgia', 'Verdana' => 'Verdana',
                        ),
                    ),
                    'font_weight' => array(
                        'label' => __( 'Grosor del texto', 'taxocommerce-templates' ),
                        'type' => 'select',
                        'options' => array( '400' => __( 'Normal', 'taxocommerce-templates' ), '500' => '500', '600' => '600', '700' => __( 'Negrita', 'taxocommerce-templates' ) ),
                    ),
                    'background_color' => array( 'label' => __( 'Fondo del elemento', 'taxocommerce-templates' ), 'type' => 'color' ),
                    'line_height' => array( 'label' => __( 'Interlineado', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 1, 'max' => 3, 'step' => 0.1 ),
                    'text_align' => array(
                        'label' => __( 'Alineación', 'taxocommerce-templates' ),
                        'type' => 'select',
                        'options' => array(
                            'left' => __( 'Izquierda', 'taxocommerce-templates' ),
                            'center' => __( 'Centro', 'taxocommerce-templates' ),
                            'right' => __( 'Derecha', 'taxocommerce-templates' ),
                        ),
                    ),
                ),
            ),
        );
    }

    /** Defaults are inert until a block explicitly opts in to a global property. */
    public static function defaults() {
        return array(
            'version' => 2,
            'types' => array(
                'text' => array( 'properties' => array_fill_keys( self::TEXT_PROPERTIES, false ) ),
            ),
            'globals' => array(
                'text_color' => '#222222',
                'font_size' => 16,
                'font_family' => 'inherit',
                'font_weight' => '400',
                'background_color' => '#ffffff',
                'line_height' => 1.5,
                'text_align' => 'left',
            ),
        );
    }

    public static function type_for_block( $block_type ) {
        return in_array( $block_type, self::TEXT_BLOCKS, true ) ? 'text' : '';
    }

    /** Upgrade v1 (per-area color toggle) without dropping pre-existing draft styles. */
    public static function normalize( $raw ) {
        $model = self::defaults();
        if ( ! is_array( $raw ) ) {
            return $model;
        }
        if ( isset( $raw['types']['text']['properties'] ) && is_array( $raw['types']['text']['properties'] ) ) {
            foreach ( self::TEXT_PROPERTIES as $property ) {
                $model['types']['text']['properties'][ $property ] = true === ( $raw['types']['text']['properties'][ $property ] ?? false );
            }
        } elseif ( isset( $raw['parts'] ) && is_array( $raw['parts'] ) ) {
            // The old checkbox was global to an area; the new definition is shared by type.
            $model['types']['text']['properties']['text_color'] =
                ! empty( $raw['parts']['header']['text_color'] ) || ! empty( $raw['parts']['footer']['text_color'] );
        }
        if ( isset( $raw['globals'] ) && is_array( $raw['globals'] ) ) {
            foreach ( self::TEXT_PROPERTIES as $property ) {
                if ( array_key_exists( $property, $raw['globals'] ) ) {
                    $value = self::sanitize_value( $property, $raw['globals'][ $property ] );
                    if ( null !== $value ) {
                        $model['globals'][ $property ] = $value;
                    }
                }
            }
        }
        return $model;
    }

    /** Reject arbitrary CSS, unsafe fonts and values outside bounded ranges. */
    public static function sanitize_value( $property, $value ) {
        if ( ! is_string( $property ) || ! is_scalar( $value ) ) {
            return null;
        }
        if ( in_array( $property, array( 'text_color', 'background_color' ), true ) ) {
            return is_string( $value ) ? ( sanitize_hex_color( $value ) ?: null ) : null;
        }
        if ( 'font_size' === $property && is_numeric( $value ) ) {
            $number = (float) $value;
            return $number >= 10 && $number <= 96 && floor( $number ) === $number ? (int) $number : null;
        }
        if ( 'line_height' === $property && is_numeric( $value ) ) {
            $number = (float) $value;
            return $number >= 1 && $number <= 3 ? round( $number, 2 ) : null;
        }
        if ( 'font_family' === $property ) {
            return in_array( $value, array( 'inherit', 'system-ui', 'Arial', 'Georgia', 'Verdana' ), true ) ? $value : null;
        }
        if ( 'font_weight' === $property ) {
            return in_array( (string) $value, array( '400', '500', '600', '700' ), true ) ? (string) $value : null;
        }
        if ( 'text_align' === $property ) {
            return in_array( $value, array( 'left', 'center', 'right' ), true ) ? $value : null;
        }
        return null;
    }

    /** An ID's saved values are part of its draft/published layout, not shared across instances. */
    public static function sanitize_block_style( $raw ) {
        $clean = array();
        if ( ! is_array( $raw ) ) {
            return $clean;
        }
        foreach ( self::TEXT_PROPERTIES as $property ) {
            if ( array_key_exists( $property, $raw ) ) {
                $value = self::sanitize_value( $property, $raw[ $property ] );
                if ( null !== $value ) {
                    $clean[ $property ] = $value;
                }
            }
        }
        if ( ! empty( $raw['inherit'] ) && is_array( $raw['inherit'] ) ) {
            $clean['inherit'] = array_values( array_unique( array_intersect( self::TEXT_PROPERTIES, $raw['inherit'] ) ) );
        }
        return $clean;
    }

    /** Resolve explicit per-ID overrides before opt-in globals; no implicit changes to old blocks. */
    public static function resolve_block_style( $raw ) {
        $style = self::sanitize_block_style( $raw );
        if ( ! empty( $style['inherit'] ) ) {
            $globals = self::read()['globals'];
            foreach ( $style['inherit'] as $property ) {
                if ( ! array_key_exists( $property, $style ) ) {
                    $style[ $property ] = $globals[ $property ];
                }
            }
        }
        unset( $style['inherit'] );
        return $style;
    }

    /** Produce only known CSS custom properties with strictly validated values. */
    public static function css_declarations( $raw ) {
        $style = self::resolve_block_style( $raw );
        $names = array(
            'text_color' => '--tct-block-color',
            'font_size' => '--tct-block-size',
            'font_family' => '--tct-block-family',
            'font_weight' => '--tct-block-weight',
            'background_color' => '--tct-block-background',
            'line_height' => '--tct-block-line-height',
            'text_align' => '--tct-block-align',
        );
        $fonts = array(
            'inherit' => 'inherit', 'system-ui' => 'system-ui, sans-serif',
            'Arial' => 'Arial, sans-serif', 'Georgia' => 'Georgia, serif',
            'Verdana' => 'Verdana, sans-serif',
        );
        $parts = array();
        foreach ( $names as $property => $css_name ) {
            if ( ! array_key_exists( $property, $style ) ) {
                continue;
            }
            $value = $style[ $property ];
            if ( 'font_size' === $property ) {
                $value .= 'px';
            } elseif ( 'font_family' === $property ) {
                $value = $fonts[ $value ];
            }
            $parts[] = $css_name . ':' . $value;
        }
        return implode( ';', $parts );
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
        foreach ( self::TEXT_PROPERTIES as $property ) {
            $model['types']['text']['properties'][ $property ] = isset( $_POST[ 'enabled_' . $property ] );
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Dynamic allowlisted keys and scalar values are validated below.
            $posted = $_POST[ 'global_' . $property ] ?? null;
            if ( ! is_string( $posted ) ) {
                wp_die( esc_html__( 'Valor general de estilo no válido.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
            }
            $value = self::sanitize_value( $property, sanitize_text_field( wp_unslash( $posted ) ) );
            if ( null === $value ) {
                wp_die( esc_html__( 'Valor general de estilo no válido.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
            }
            $model['globals'][ $property ] = $value;
        }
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
        $properties = self::schema()['text']['properties'];
        echo '<div class="wrap"><h2>' . esc_html__( 'Gestor de estilos · Texto', 'taxocommerce-templates' ) . '</h2>';
        echo '<p>' . esc_html__( 'Elige qué propiedades de Texto estarán disponibles en la tuerca de cada título, subtítulo, teléfono o texto del pie. Cada bloque conserva su ID y sus valores individuales.', 'taxocommerce-templates' ) . '</p>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success message, write protected by nonce.
        if ( isset( $_GET['tct_styles_saved'] ) ) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Modelo de estilos actualizado.', 'taxocommerce-templates' ) . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tct_style_model_save">';
        wp_nonce_field( 'tct_style_model_save' );
        echo '<table class="widefat striped" style="max-width:920px"><thead><tr><th>' . esc_html__( 'Propiedad de Texto', 'taxocommerce-templates' ) . '</th><th>' . esc_html__( 'Permitir editar', 'taxocommerce-templates' ) . '</th><th>' . esc_html__( 'Valor general para heredar', 'taxocommerce-templates' ) . '</th></tr></thead><tbody>';
        foreach ( $properties as $key => $property ) {
            $name = 'enabled_' . $key;
            $value = $model['globals'][ $key ];
            echo '<tr><th scope="row">' . esc_html( $property['label'] ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( ! empty( $model['types']['text']['properties'][ $key ] ), true, false ) . '> ' . esc_html__( 'Habilitar', 'taxocommerce-templates' ) . '</label></td><td>';
            if ( 'select' === $property['type'] ) {
                echo '<select name="' . esc_attr( 'global_' . $key ) . '">';
                foreach ( $property['options'] as $option => $label ) {
                    echo '<option value="' . esc_attr( (string) $option ) . '" ' . selected( (string) $value, (string) $option, false ) . '>' . esc_html( $label ) . '</option>';
                }
                echo '</select>';
            } else {
                echo '<input name="' . esc_attr( 'global_' . $key ) . '" type="' . esc_attr( $property['type'] ) . '" value="' . esc_attr( (string) $value ) . '"';
                foreach ( array( 'min', 'max', 'step' ) as $attribute ) {
                    if ( isset( $property[ $attribute ] ) ) {
                        echo ' ' . esc_attr( $attribute ) . '="' . esc_attr( (string) $property[ $attribute ] ) . '"';
                    }
                }
                echo '>';
                if ( isset( $property['unit'] ) ) {
                    echo ' ' . esc_html( $property['unit'] );
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p class="description">';
        echo esc_html__( 'Los valores generales solo se aplican a los bloques que marquen «Usar valor general» en esa propiedad. Desactivar un control no elimina los valores ya publicados. Los cambios individuales siguen necesitando Publicar Cabecera o Pie.', 'taxocommerce-templates' );
        echo '</p>';
        submit_button( __( 'Guardar modelo y valores generales', 'taxocommerce-templates' ) );
        echo '</form></div>';
    }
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
