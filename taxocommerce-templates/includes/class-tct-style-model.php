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
    private static $model_cache = null;
    private static $schema_cache = null;
    private static $defaults_cache = null;

    const RELATIVE_PATH = '/taxocommerce-templates/styles/style-model.json';

    /** Categories describe editable properties, not one shared appearance for all IDs. */
    public static function schema() {
        if ( null !== self::$schema_cache ) {
            return self::$schema_cache;
        }
        $catalog = array(
            'text_color' => array( 'label' => __( 'Color del texto', 'taxocommerce-templates' ), 'type' => 'color' ),
            'font_size' => array( 'label' => __( 'Tamaño del texto', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 10, 'max' => 96, 'step' => 1, 'unit' => 'px' ),
            'font_family' => array(
                'label' => __( 'Tipo de letra', 'taxocommerce-templates' ), 'type' => 'select',
                'options' => array(
                    'inherit' => __( 'Heredar del tema', 'taxocommerce-templates' ),
                    'system-ui' => __( 'Fuente del sistema', 'taxocommerce-templates' ),
                    'Arial' => 'Arial', 'Georgia' => 'Georgia', 'Verdana' => 'Verdana',
                ),
            ),
            'font_weight' => array(
                'label' => __( 'Grosor del texto', 'taxocommerce-templates' ), 'type' => 'select',
                'options' => array( '400' => __( 'Normal', 'taxocommerce-templates' ), '500' => '500', '600' => '600', '700' => __( 'Negrita', 'taxocommerce-templates' ) ),
            ),
            'font_style' => array(
                'label' => __( 'Estilo del texto', 'taxocommerce-templates' ), 'type' => 'select',
                'options' => array( 'normal' => __( 'Normal', 'taxocommerce-templates' ), 'italic' => __( 'Cursiva', 'taxocommerce-templates' ) ),
            ),
            'text_decoration' => array(
                'label' => __( 'Subrayado', 'taxocommerce-templates' ), 'type' => 'select',
                'options' => array( 'none' => __( 'Sin subrayado', 'taxocommerce-templates' ), 'underline' => __( 'Subrayado', 'taxocommerce-templates' ) ),
            ),
            'background_color' => array( 'label' => __( 'Color de fondo', 'taxocommerce-templates' ), 'type' => 'color' ),
            'line_height' => array( 'label' => __( 'Interlineado', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 1, 'max' => 3, 'step' => 0.1 ),
            'text_align' => array(
                'label' => __( 'Alineación', 'taxocommerce-templates' ), 'type' => 'select',
                'options' => array(
                    'left' => __( 'Izquierda', 'taxocommerce-templates' ),
                    'center' => __( 'Centro', 'taxocommerce-templates' ),
                    'right' => __( 'Derecha', 'taxocommerce-templates' ),
                ),
            ),
            // An HTML heading is semantic markup: never inherit it globally.
            'text_tag' => array(
                'label' => __( 'Etiqueta HTML (título)', 'taxocommerce-templates' ), 'type' => 'select', 'instance_only' => true,
                'blocks' => array( 'title', 'tagline', 'text' ),
                'options' => array(
                    'default' => __( 'Mantener etiqueta original', 'taxocommerce-templates' ),
                    'h1' => 'H1', 'h2' => 'H2', 'h3' => 'H3', 'p' => 'P', 'span' => 'SPAN',
                ),
            ),
            'border_color' => array( 'label' => __( 'Color del borde', 'taxocommerce-templates' ), 'type' => 'color' ),
            'border_width' => array( 'label' => __( 'Grosor del borde', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 12, 'step' => 1, 'unit' => 'px' ),
            'border_radius' => array( 'label' => __( 'Redondeo de esquinas', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 60, 'step' => 1, 'unit' => 'px' ),
            'padding_x' => array( 'label' => __( 'Espaciado horizontal', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 64, 'step' => 1, 'unit' => 'px' ),
            'padding_y' => array( 'label' => __( 'Espaciado vertical', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 64, 'step' => 1, 'unit' => 'px' ),
            'hover_text_color' => array( 'label' => __( 'Texto al pasar el ratón', 'taxocommerce-templates' ), 'type' => 'color' ),
            'hover_background_color' => array( 'label' => __( 'Fondo al pasar el ratón', 'taxocommerce-templates' ), 'type' => 'color' ),
            'image_width' => array( 'label' => __( 'Anchura de imagen', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 24, 'max' => 1200, 'step' => 1, 'unit' => 'px' ),
            'image_height' => array( 'label' => __( 'Altura de imagen', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 24, 'max' => 800, 'step' => 1, 'unit' => 'px' ),
            'object_fit' => array( 'label' => __( 'Ajuste de imagen', 'taxocommerce-templates' ), 'type' => 'select', 'options' => array(
                'contain' => __( 'Contener', 'taxocommerce-templates' ), 'cover' => __( 'Recortar', 'taxocommerce-templates' ),
            ) ),
            'opacity' => array( 'label' => __( 'Opacidad', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0.1, 'max' => 1, 'step' => 0.1 ),
            'input_background' => array( 'label' => __( 'Fondo de campos', 'taxocommerce-templates' ), 'type' => 'color' ),
            'input_border_color' => array( 'label' => __( 'Borde de campos', 'taxocommerce-templates' ), 'type' => 'color' ),
            'spacer_width' => array( 'label' => __( 'Anchura del espaciador', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 600, 'step' => 1, 'unit' => 'px' ),
            'spacer_height' => array( 'label' => __( 'Altura del espaciador', 'taxocommerce-templates' ), 'type' => 'number', 'min' => 0, 'max' => 200, 'step' => 1, 'unit' => 'px' ),
        );
        $types = array(
            'text' => array(
                'label' => __( 'Texto y enlaces', 'taxocommerce-templates' ),
                'blocks' => array( 'title', 'tagline', 'text', 'phone', 'email', 'copyright', 'links', 'menu' ),
                'fields' => array( 'text_color', 'font_size', 'font_family', 'font_weight', 'font_style', 'text_decoration', 'background_color', 'line_height', 'text_align', 'text_tag' ),
            ),
            'button' => array(
                'label' => __( 'Botones', 'taxocommerce-templates' ),
                'blocks' => array( 'button', 'cart', 'account' ),
                'fields' => array( 'text_color', 'background_color', 'font_size', 'font_family', 'font_weight', 'border_color', 'border_width', 'border_radius', 'padding_x', 'padding_y', 'hover_text_color', 'hover_background_color' ),
            ),
            'image' => array(
                'label' => __( 'Imágenes', 'taxocommerce-templates' ),
                'blocks' => array( 'image', 'logo' ),
                'fields' => array( 'image_width', 'image_height', 'object_fit', 'border_color', 'border_width', 'border_radius', 'opacity' ),
            ),
            'form' => array(
                'label' => __( 'Formularios e integraciones', 'taxocommerce-templates' ),
                'blocks' => array( 'search', 'shortcode' ),
                'fields' => array( 'background_color', 'text_color', 'border_color', 'border_width', 'border_radius', 'padding_x', 'padding_y', 'input_background', 'input_border_color' ),
            ),
            'spacer' => array(
                'label' => __( 'Espaciadores', 'taxocommerce-templates' ),
                'blocks' => array( 'spacer' ),
                'fields' => array( 'spacer_width', 'spacer_height' ),
            ),
        );
        foreach ( $types as $name => &$definition ) {
            $definition['properties'] = array_intersect_key( $catalog, array_fill_keys( $definition['fields'], true ) );
            unset( $definition['fields'] );
        }
        unset( $definition );
        self::$schema_cache = $types;
        return self::$schema_cache;
    }

    /** Old v2 text defaults are retained; all other types start with useful controls enabled. */
    public static function defaults() {
        if ( null !== self::$defaults_cache ) {
            return self::$defaults_cache;
        }
        $types = array();
        foreach ( self::schema() as $name => $definition ) {
            $enabled = array();
            foreach ( $definition['properties'] as $property => $unused ) {
                $enabled[ $property ] = 'text' !== $name && in_array(
                    $property,
                    array( 'text_color', 'background_color', 'border_radius', 'image_width', 'image_height', 'padding_x', 'padding_y', 'input_background', 'spacer_width', 'spacer_height' ),
                    true
                );
            }
            $types[ $name ] = array( 'properties' => $enabled );
        }
        self::$defaults_cache = array(
            'version' => 3,
            'types' => $types,
            'globals' => array(
                'text_color' => '#222222', 'font_size' => 16, 'font_family' => 'inherit', 'font_weight' => '400',
                'font_style' => 'normal', 'text_decoration' => 'none',
                'background_color' => '#ffffff', 'line_height' => 1.5, 'text_align' => 'left',
                'border_color' => '#667085', 'border_width' => 1, 'border_radius' => 5,
                'padding_x' => 12, 'padding_y' => 8,
                'hover_text_color' => '#ffffff', 'hover_background_color' => '#2459a6',
                'image_width' => 180, 'image_height' => 100, 'object_fit' => 'contain', 'opacity' => 1,
                'input_background' => '#ffffff', 'input_border_color' => '#667085',
                'spacer_width' => 32, 'spacer_height' => 8,
            ),
        );
        return self::$defaults_cache;
    }

    /** Semantic content type is a separate concept from its style family. */
    public static function type_for_block( $block_type ) {
        foreach ( self::schema() as $name => $definition ) {
            if ( in_array( $block_type, $definition['blocks'], true ) ) {
                return $name;
            }
        }
        return '';
    }

    /** Read version 1/2 JSON without overwriting existing Text selections or global values. */
    public static function normalize( $raw ) {
        $model = self::defaults();
        if ( ! is_array( $raw ) ) {
            return $model;
        }
        if ( isset( $raw['types'] ) && is_array( $raw['types'] ) ) {
            foreach ( self::schema() as $name => $definition ) {
                if ( ! isset( $raw['types'][ $name ]['properties'] ) || ! is_array( $raw['types'][ $name ]['properties'] ) ) {
                    continue;
                }
                foreach ( $definition['properties'] as $property => $unused ) {
                    if ( array_key_exists( $property, $raw['types'][ $name ]['properties'] ) ) {
                        $model['types'][ $name ]['properties'][ $property ] = true === $raw['types'][ $name ]['properties'][ $property ];
                    }
                }
            }
        } elseif ( isset( $raw['parts'] ) && is_array( $raw['parts'] ) ) {
            $model['types']['text']['properties']['text_color'] =
                ! empty( $raw['parts']['header']['text_color'] ) || ! empty( $raw['parts']['footer']['text_color'] );
        }
        // The global v2 keys already have the same names as the v3 shared defaults.
        if ( isset( $raw['globals'] ) && is_array( $raw['globals'] ) ) {
            foreach ( $model['globals'] as $property => $unused ) {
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

    /** Every public CSS value comes from this server-side validation allowlist. */
    public static function sanitize_value( $property, $value ) {
        if ( ! is_string( $property ) || ! is_scalar( $value ) ) {
            return null;
        }
        $color_fields = array(
            'text_color', 'background_color', 'border_color', 'hover_text_color',
            'hover_background_color', 'input_background', 'input_border_color',
        );
        if ( in_array( $property, $color_fields, true ) ) {
            return is_string( $value ) ? ( sanitize_hex_color( $value ) ?: null ) : null;
        }
        $ranges = array(
            'font_size' => array( 10, 96, true ), 'line_height' => array( 1, 3, false ),
            'border_radius' => array( 0, 60, true ), 'border_width' => array( 0, 12, true ),
            'padding_x' => array( 0, 64, true ), 'padding_y' => array( 0, 64, true ),
            'image_width' => array( 24, 1200, true ), 'image_height' => array( 24, 800, true ),
            'opacity' => array( 0.1, 1, false ), 'spacer_width' => array( 0, 600, true ),
            'spacer_height' => array( 0, 200, true ),
        );
        if ( isset( $ranges[ $property ] ) && is_numeric( $value ) ) {
            $n = (float) $value;
            $range = $ranges[ $property ];
            if ( $n >= $range[0] && $n <= $range[1] && ( ! $range[2] || floor( $n ) === $n ) ) {
                return $range[2] ? (int) $n : round( $n, 2 );
            }
        }
        $selections = array(
            'font_family' => array( 'inherit', 'system-ui', 'Arial', 'Georgia', 'Verdana' ),
            'font_weight' => array( '400', '500', '600', '700' ),
            'font_style' => array( 'normal', 'italic' ),
            'text_decoration' => array( 'none', 'underline' ),
            'text_align' => array( 'left', 'center', 'right' ),
            'text_tag' => array( 'default', 'h1', 'h2', 'h3', 'p', 'span' ),
            'object_fit' => array( 'contain', 'cover' ),
        );
        if ( isset( $selections[ $property ] ) && in_array( (string) $value, $selections[ $property ], true ) ) {
            return (string) $value;
        }
        return null;
    }

    /** Preserve legacy valid values while rejecting unknown attributes and unsafe CSS. */
    public static function sanitize_block_style( $raw, $block_type = '' ) {
        if ( ! is_array( $raw ) ) {
            return array();
        }
        $type = self::type_for_block( $block_type );
        $fields = $type && isset( self::schema()[ $type ] )
            ? array_keys( self::schema()[ $type ]['properties'] )
            : array_keys( self::defaults()['globals'] );
        // Existing v2 allowed a text color on all block types, not only Text.
        $fields[] = 'text_color';
        $fields[] = 'text_tag';
        $clean = array();
        foreach ( array_unique( $fields ) as $property ) {
            if ( ! array_key_exists( $property, $raw ) ) {
                continue;
            }
            // Only compatible text blocks may change their semantic HTML tag.
            if ( 'text_tag' === $property && ! in_array( $block_type, array( 'title', 'tagline', 'text' ), true ) ) {
                continue;
            }
            $value = self::sanitize_value( $property, $raw[ $property ] );
            if ( null !== $value ) {
                $clean[ $property ] = $value;
            }
        }
        if ( isset( $raw['inherit'] ) && is_array( $raw['inherit'] ) ) {
            $requested = array_filter( $raw['inherit'], 'is_string' );
            $allowed = array_keys( self::defaults()['globals'] );
            $clean['inherit'] = array_values( array_unique( array_intersect( $allowed, $requested, $fields ) ) );
        }
        return $clean;
    }

    /** Explicit ID values take precedence. Globals apply only to listed inherited properties. */
    public static function resolve_block_style( $raw, $block_type = '' ) {
        $style = self::sanitize_block_style( $raw, $block_type );
        if ( ! empty( $style['inherit'] ) ) {
            $globals = self::read()['globals'];
            foreach ( $style['inherit'] as $property ) {
                if ( ! array_key_exists( $property, $style ) && isset( $globals[ $property ] ) ) {
                    $style[ $property ] = $globals[ $property ];
                }
            }
        }
        unset( $style['inherit'] );
        return $style;
    }

    /** Generate custom CSS values, never arbitrary selectors or styles from the visitor. */
    public static function css_declarations( $raw, $block_type = '' ) {
        $style = self::resolve_block_style( $raw, $block_type );
        $names = array(
            'text_color' => '--tct-block-color', 'font_size' => '--tct-block-size',
            'font_family' => '--tct-block-family', 'font_weight' => '--tct-block-weight',
            'font_style' => '--tct-block-font-style', 'text_decoration' => '--tct-block-decoration',
            'background_color' => '--tct-block-background', 'line_height' => '--tct-block-line-height',
            'text_align' => '--tct-block-align', 'border_color' => '--tct-block-border-color',
            'border_width' => '--tct-block-border-width', 'border_radius' => '--tct-block-radius',
            'padding_x' => '--tct-block-padding-x', 'padding_y' => '--tct-block-padding-y',
            'hover_text_color' => '--tct-block-hover-color', 'hover_background_color' => '--tct-block-hover-bg',
            'image_width' => '--tct-block-image-width', 'image_height' => '--tct-block-image-height',
            'object_fit' => '--tct-block-fit', 'opacity' => '--tct-block-opacity',
            'input_background' => '--tct-block-input-background',
            'input_border_color' => '--tct-block-input-border',
            'spacer_width' => '--tct-block-spacer-width', 'spacer_height' => '--tct-block-spacer-height',
        );
        $fonts = array(
            'inherit' => 'inherit', 'system-ui' => 'system-ui, sans-serif',
            'Arial' => 'Arial, sans-serif', 'Georgia' => 'Georgia, serif', 'Verdana' => 'Verdana, sans-serif',
        );
        $units = array( 'font_size', 'border_width', 'border_radius', 'padding_x', 'padding_y', 'image_width', 'image_height', 'spacer_width', 'spacer_height' );
        $parts = array();
        foreach ( $names as $property => $css_name ) {
            if ( ! array_key_exists( $property, $style ) ) {
                continue;
            }
            $value = $style[ $property ];
            if ( in_array( $property, $units, true ) ) {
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
        // A public page can render several inherited text blocks on two devices.
        // Read and decode the installation JSON only once per PHP request.
        if ( null !== self::$model_cache ) {
            return self::$model_cache;
        }
        $path = self::file_path();
        if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
            self::$model_cache = self::defaults();
            return self::$model_cache;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a small local configuration file, never a remote URL.
        $json = file_get_contents( $path, false, null, 0, 16384 );
        self::$model_cache = is_string( $json ) ? self::normalize( json_decode( $json, true ) ) : self::defaults();
        return self::$model_cache;
    }

    /** Compatibility helper; the first phase exposes Text properties to all areas. */
    public static function enabled( $part, $property ) {
        $model = self::read();
        return ! empty( $model['types']['text']['properties'][ $property ] );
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
        self::$model_cache = self::normalize( $model );
        return true;
    }

    /** Store the reusable catalog in one protected JSON, independently of page drafts. */
    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-templates' ) );
        }
        check_admin_referer( 'tct_style_model_save' );
        $model = self::read();
        $schema = self::schema();
        foreach ( $schema as $type => $definition ) {
            foreach ( $definition['properties'] as $property => $field ) {
                $model['types'][ $type ]['properties'][ $property ] =
                    isset( $_POST[ 'enabled_' . $type . '_' . $property ] );
            }
        }
        foreach ( $model['globals'] as $property => $unused ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Dynamic keys are from the fixed catalog; unslash and validate below.
            $posted = isset( $_POST[ 'global_' . $property ] )
                ? wp_unslash( $_POST[ 'global_' . $property ] ) : null;
            if ( ! is_string( $posted ) ) {
                wp_die( esc_html__( 'Valor general de estilo no válido.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
            }
            $value = self::sanitize_value( $property, sanitize_text_field( $posted ) );
            if ( null === $value ) {
                wp_die( esc_html__( 'Valor general de estilo no válido.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
            }
            $model['globals'][ $property ] = $value;
        }
        $result = self::write( $model );
        if ( is_wp_error( $result ) ) {
            wp_die( esc_html( $result->get_error_message() ), '', array( 'back_link' => true ) );
        }
        wp_safe_redirect(
            add_query_arg( array( 'page' => 'taxocommerce-templates', 'tab' => 'styles', 'tct_styles_saved' => 1 ), admin_url( 'admin.php' ) )
        );
        exit;
    }

    /** The same master form defines controls for any future Header, Body or Footer designer. */
    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $model = self::read();
        $schema = self::schema();
        echo '<div class="wrap tct-style-manager"><h2>' . esc_html__( 'Gestor de estilos de plantillas', 'taxocommerce-templates' ) . '</h2>';
        echo '<p>' . esc_html__( 'Cada tipo determina qué controles aparecen al pulsar la tuerca de un elemento. Los valores particulares se guardan por identificador en el borrador de Cabecera o Pie.', 'taxocommerce-templates' ) . '</p>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notification.
        if ( isset( $_GET['tct_styles_saved'] ) ) {
            echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Modelo de estilos y valores generales guardados.', 'taxocommerce-templates' ) . '</p></div>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tct_style_model_save">';
        wp_nonce_field( 'tct_style_model_save' );
        echo '<h3>' . esc_html__( '1. Propiedades permitidas por tipo', 'taxocommerce-templates' ) . '</h3>';
        foreach ( $schema as $type => $definition ) {
            echo '<details class="tct-style-type" open><summary><strong>' . esc_html( $definition['label'] ) . '</strong> — ';
            echo esc_html( implode( ', ', $definition['blocks'] ) ) . '</summary>';
            if ( 'form' === $type ) {
                echo '<p class="description">' . esc_html__( 'Los shortcodes reciben estilos en su contenedor; el diseño interno depende del plugin que los genera.', 'taxocommerce-templates' ) . '</p>';
            }
            echo '<div class="tct-style-options">';
            foreach ( $definition['properties'] as $property => $field ) {
                $name = 'enabled_' . $type . '_' . $property;
                echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' .
                    checked( ! empty( $model['types'][ $type ]['properties'][ $property ] ), true, false ) . '> ' .
                    esc_html( $field['label'] ) . '</label>';
            }
            echo '</div></details>';
        }
        echo '<h3>' . esc_html__( '2. Valores generales opcionales', 'taxocommerce-templates' ) . '</h3>';
        echo '<p class="description">' . esc_html__( 'Solo se aplicarán cuando el elemento marque «Usar valor general» en esa propiedad. La etiqueta H1/H2/H3 siempre es individual.', 'taxocommerce-templates' ) . '</p>';
        echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' .
            esc_html__( 'Propiedad', 'taxocommerce-templates' ) . '</th><th>' .
            esc_html__( 'Valor predeterminado', 'taxocommerce-templates' ) . '</th></tr></thead><tbody>';
        $printed = array();
        foreach ( $schema as $definition ) {
            foreach ( $definition['properties'] as $property => $field ) {
                if ( isset( $printed[ $property ] ) || ! array_key_exists( $property, $model['globals'] ) ) {
                    continue;
                }
                $printed[ $property ] = true;
                $value = $model['globals'][ $property ];
                echo '<tr><th scope="row">' . esc_html( $field['label'] ) . '</th><td>';
                if ( 'select' === $field['type'] ) {
                    echo '<select name="' . esc_attr( 'global_' . $property ) . '">';
                    foreach ( $field['options'] as $option => $label ) {
                        echo '<option value="' . esc_attr( (string) $option ) . '" ' .
                            selected( (string) $value, (string) $option, false ) . '>' . esc_html( $label ) . '</option>';
                    }
                    echo '</select>';
                } else {
                    echo '<input name="' . esc_attr( 'global_' . $property ) . '" type="' .
                        esc_attr( $field['type'] ) . '" value="' . esc_attr( (string) $value ) . '"';
                    foreach ( array( 'min', 'max', 'step' ) as $attribute ) {
                        if ( isset( $field[ $attribute ] ) ) {
                            echo ' ' . esc_attr( $attribute ) . '="' . esc_attr( (string) $field[ $attribute ] ) . '"';
                        }
                    }
                    echo '>';
                    if ( isset( $field['unit'] ) ) {
                        echo ' ' . esc_html( $field['unit'] );
                    }
                }
                echo '</td></tr>';
            }
        }
        echo '</tbody></table><p class="description">' .
            esc_html__( 'Desactivar una propiedad solo oculta el control; nunca borra estilos ya guardados. Las publicaciones existentes no cambian al personalizar un borrador.', 'taxocommerce-templates' ) .
            '</p>';
        submit_button( __( 'Guardar modelos y valores generales', 'taxocommerce-templates' ) );
        echo '</form></div>';
    }

}

