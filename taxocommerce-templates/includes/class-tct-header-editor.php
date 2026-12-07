<?php
/**
 * Visual block editor for header drafts. Does not alter public template routing.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Header_Editor {
    const OPTION = 'tct_header_drafts_v1';
    const TYPES = array( 'logo', 'title', 'tagline', 'menu', 'search', 'image', 'button', 'links', 'cart', 'account', 'spacer', 'text', 'phone', 'email' );
    const MARKETS = array( 'ES', 'US', 'DE', 'NL', 'FR' );

    public static function defaults() {
        return array(
            'palette' => 'blue',
            'columns' => array( 25, 50, 25 ),
            'second_row' => false,
            'second_columns' => array( 100 ),
            'separator_enabled' => false,
            'separator_color' => '#ffffff',
            'blocks' => array(
                array( 'id' => 'logo-1', 'type' => 'logo', 'column' => 0, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
                array( 'id' => 'search-1', 'type' => 'search', 'column' => 1, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
                array( 'id' => 'cart-1', 'type' => 'cart', 'column' => 2, 'text' => '', 'url' => '', 'image_id' => 0, 'enabled' => true ),
            ),
        );
    }

    public static function normalize( $raw ) {
        $base = self::defaults();
        if ( ! is_array( $raw ) ) {
            return $base;
        }
        $palette = isset( $raw['palette'] ) && is_string( $raw['palette'] ) ? sanitize_key( $raw['palette'] ) : 'blue';
        $base['palette'] = in_array( $palette, array( 'blue', 'red', 'green', 'brown', 'neutral', 'violet', 'white' ), true ) ? $palette : 'blue';
        $input_columns = isset( $raw['columns'] ) && is_array( $raw['columns'] ) ? array_values( $raw['columns'] ) : $base['columns'];
        if ( count( $input_columns ) >= 1 && count( $input_columns ) <= 4 ) {
            $columns = array_map( 'absint', $input_columns );
            $total = array_sum( $columns );
            if ( $total === 100 && min( $columns ) >= 10 ) {
                $base['columns'] = $columns;
            }
        }
        // Existing drafts have no row property: preserve all their blocks in row one.
        $base['second_row'] = ! empty( $raw['second_row'] );
        $base['separator_enabled'] = $base['second_row'] && ! empty( $raw['separator_enabled'] );
        $separator_color = isset( $raw['separator_color'] ) && is_string( $raw['separator_color'] )
            ? sanitize_hex_color( $raw['separator_color'] ) : false;
        $base['separator_color'] = $separator_color ? $separator_color : '#ffffff';
        if ( $base['second_row'] && isset( $raw['second_columns'] ) && is_array( $raw['second_columns'] ) ) {
            $secondary = array_map( 'absint', array_values( $raw['second_columns'] ) );
            if ( count( $secondary ) >= 1 && count( $secondary ) <= 4 && 100 === array_sum( $secondary ) && min( $secondary ) >= 10 ) {
                $base['second_columns'] = $secondary;
            }
        }
        $base['blocks'] = array();
        $seen = array();
        $rows = isset( $raw['blocks'] ) && is_array( $raw['blocks'] ) ? array_slice( $raw['blocks'], 0, 40 ) : array();
        foreach ( $rows as $block ) {
            if ( ! is_array( $block ) ) {
                continue;
            }
            $type = isset( $block['type'] ) && is_string( $block['type'] ) ? sanitize_key( $block['type'] ) : '';
            $id = isset( $block['id'] ) && is_string( $block['id'] ) ? sanitize_key( $block['id'] ) : '';
            if ( ! in_array( $type, self::TYPES, true ) || '' === $id || isset( $seen[ $id ] ) ) {
                continue;
            }
            $seen[ $id ] = true;
            $row = $base['second_row'] && ! empty( $block['row'] ) ? 1 : 0;
            $row_columns = 1 === $row ? $base['second_columns'] : $base['columns'];
            $base['blocks'][] = array(
                'id' => substr( $id, 0, 50 ),
                'type' => $type,
                'row' => $row,
                'column' => min( count( $row_columns ) - 1, absint( $block['column'] ?? 0 ) ),
                'text' => isset( $block['text'] ) && is_string( $block['text'] ) ? ( 'text' === $type ? mb_substr( sanitize_textarea_field( $block['text'] ), 0, 500 ) : mb_substr( sanitize_text_field( $block['text'] ), 0, 160 ) ) : '',
                'url' => isset( $block['url'] ) && is_string( $block['url'] ) ? esc_url_raw( $block['url'] ) : '',
                'image_id' => absint( $block['image_id'] ?? 0 ),
                'button_style' => isset( $block['button_style'] ) && is_string( $block['button_style'] ) && in_array( sanitize_key( $block['button_style'] ), array( 'text', 'icon', 'image', 'icon_text', 'image_text' ), true ) ? sanitize_key( $block['button_style'] ) : 'text',
                'icon' => isset( $block['icon'] ) && is_string( $block['icon'] ) && in_array( sanitize_key( $block['icon'] ), array( 'phone', 'email', 'whatsapp', 'globe', 'flag_es', 'flag_fr', 'flag_de', 'flag_nl', 'flag_us' ), true ) ? sanitize_key( $block['icon'] ) : 'phone',
                'enabled' => ! empty( $block['enabled'] ),
            );
        }
        return $base;
    }

    public static function market( $value ) {
        return is_string( $value ) && in_array( strtoupper( $value ), self::MARKETS, true ) ? strtoupper( $value ) : 'ES';
    }

    public static function config( $market, $device ) {
        $stored = get_option( self::OPTION, array() );
        $market = self::market( $market );
        $device = 'mobile' === $device ? 'mobile' : 'desktop';
        return is_array( $stored ) && isset( $stored[ $market ][ $device ] )
            ? self::normalize( $stored[ $market ][ $device ] ) : self::defaults();
    }

    public static function save() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-templates' ) );
        }
        check_admin_referer( 'tct_header_save' );
        $market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? self::market( sanitize_text_field( wp_unslash( $_POST['market'] ) ) ) : 'ES';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every property is validated in normalize().
        $json = isset( $_POST['header_json'] ) && is_string( $_POST['header_json'] ) ? wp_unslash( $_POST['header_json'] ) : '';
        $decoded = strlen( $json ) <= 30000 ? json_decode( $json, true ) : null;
        if ( ! is_array( $decoded ) || JSON_ERROR_NONE !== json_last_error() || ! isset( $decoded['desktop'], $decoded['mobile'] ) ) {
            wp_die( esc_html__( 'Configuración de cabecera inválida.', 'taxocommerce-templates' ), '', array( 'response' => 400 ) );
        }
        $all = get_option( self::OPTION, array() );
        $all = is_array( $all ) ? $all : array();
        $all[ $market ] = array(
            'desktop' => self::normalize( $decoded['desktop'] ),
            'mobile' => self::normalize( $decoded['mobile'] ),
        );
        update_option( self::OPTION, $all, false );
        wp_safe_redirect( add_query_arg( array( 'page' => 'taxocommerce-templates', 'tab' => 'header', 'market' => $market, 'tct_saved' => 1 ), admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function enqueue() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        if ( 'taxocommerce-templates' !== $page || 'header' !== $tab ) {
            return;
        }
        wp_enqueue_media();
        wp_enqueue_style( 'tct-header-editor', TCT_URL . 'assets/header-editor.css', array(), TCT_VERSION );
        wp_enqueue_script( 'tct-header-editor', TCT_URL . 'assets/header-editor.js', array(), TCT_VERSION, true );
        $configs = array();
        foreach ( self::MARKETS as $market ) {
            $configs[ $market ] = array( 'desktop' => self::config( $market, 'desktop' ), 'mobile' => self::config( $market, 'mobile' ) );
        }
        // Only resolve image attachments already referenced by header drafts.
        $images = array();
        foreach ( $configs as $market_config ) {
            foreach ( $market_config as $device_config ) {
                foreach ( $device_config['blocks'] as $block ) {
                    if ( ! in_array( $block['type'], array( 'image', 'logo', 'button' ), true ) || empty( $block['image_id'] ) ) {
                        continue;
                    }
                    $image_id = absint( $block['image_id'] );
                    if ( 'attachment' !== get_post_type( $image_id ) || ! wp_attachment_is_image( $image_id ) ) {
                        continue;
                    }
                    $url = wp_get_attachment_image_url( $image_id, 'medium' );
                    if ( $url ) {
                        $images[ $image_id ] = $url;
                    }
                }
            }
        }
        wp_add_inline_script( 'tct-header-editor', 'window.TCTHeaderEditor = ' . wp_json_encode( array(
            'images' => $images,
            'configs' => $configs,
            'siteName' => get_bloginfo( 'name' ),
            'siteDescription' => get_bloginfo( 'description' ),
            'logoUrl' => (int) get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' ) : get_site_icon_url( 96 ),
            'menus' => array_map( static function ( $menu ) {
                return array( 'id' => $menu->term_id, 'name' => $menu->name );
            }, wp_get_nav_menus() ),
        ) ) . ';', 'before' );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-templates' ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin view choice.
        $market = isset( $_GET['market'] ) && is_string( $_GET['market'] ) ? self::market( sanitize_text_field( wp_unslash( $_GET['market'] ) ) ) : 'ES';
        ?>
        <div class="tct-header-editor wrap">
            <h2><?php esc_html_e( 'Diseñador de cabecera', 'taxocommerce-templates' ); ?></h2>
            <p><?php esc_html_e( 'Editor por bloques. Los cambios se guardan como borrador y no alteran la cabecera pública actual.', 'taxocommerce-templates' ); ?></p>
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Saved flag is display-only, not a mutation. ?>
            <?php if ( isset( $_GET['tct_saved'] ) ) : ?><div class="notice notice-success inline"><p><?php esc_html_e( 'Borrador de cabecera guardado.', 'taxocommerce-templates' ); ?></p></div><?php endif; ?>
            <form id="tct-header-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tct_header_save' ); ?>
                <input type="hidden" name="action" value="tct_header_save">
                <input type="hidden" name="header_json" id="tct-header-json">
                <div class="tct-header-toolbar">
                    <label><?php esc_html_e( 'Mercado', 'taxocommerce-templates' ); ?>
                        <select id="tct-header-market" name="market">
                            <?php foreach ( array( 'ES' => 'España', 'US' => 'Estados Unidos', 'DE' => 'Alemania', 'NL' => 'Países Bajos', 'FR' => 'Francia' ) as $code => $name ) : ?>
                                <option value="<?php echo esc_attr( $code ); ?>" <?php selected( $market, $code ); ?>><?php echo esc_html( $name ); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="tct-header-devices" role="group" aria-label="<?php esc_attr_e( 'Dispositivo', 'taxocommerce-templates' ); ?>">
                        <button class="button button-primary" type="button" data-device="desktop"><?php esc_html_e( 'Ordenador', 'taxocommerce-templates' ); ?></button>
                        <button class="button" type="button" data-device="mobile"><?php esc_html_e( 'Móvil', 'taxocommerce-templates' ); ?></button>
                    </div>
                </div>
                <div class="tct-header-workspace">
                    <section class="tct-header-controls" aria-label="<?php esc_attr_e( 'Elementos y configuración', 'taxocommerce-templates' ); ?>">
                        <h3><?php esc_html_e( 'Estructura y colores', 'taxocommerce-templates' ); ?></h3>
                        <label><?php esc_html_e( 'Número de columnas', 'taxocommerce-templates' ); ?>
                            <select id="tct-header-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select>
                        </label>
                        <div id="tct-header-widths"></div>
                        <h3><?php esc_html_e( 'Segunda fila', 'taxocommerce-templates' ); ?></h3>
                        <label class="tct-header-check"><input id="tct-header-second-row" type="checkbox"><?php esc_html_e( 'Mostrar una segunda fila bajo la cabecera', 'taxocommerce-templates' ); ?></label>
                        <div id="tct-header-second-settings">
                            <label><?php esc_html_e( 'Columnas de la segunda fila', 'taxocommerce-templates' ); ?>
                                <select id="tct-header-second-columns"><option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option></select>
                            </label>
                            <div id="tct-header-second-widths"></div>
                            <label class="tct-header-check"><input id="tct-header-separator" type="checkbox"><?php esc_html_e( 'Mostrar separador horizontal entre filas', 'taxocommerce-templates' ); ?></label>
                            <label><?php esc_html_e( 'Color del separador', 'taxocommerce-templates' ); ?>
                                <input id="tct-header-separator-color" type="color" value="#ffffff">
                            </label>
                        </div>
                        <label><?php esc_html_e( 'Paleta', 'taxocommerce-templates' ); ?>
                            <select id="tct-header-palette">
                                <option value="blue">Azul profesional</option><option value="red">Rojo comercial</option>
                                <option value="green">Verde natural</option><option value="brown">Marrón cálido</option>
                                <option value="neutral">Gris elegante</option><option value="violet">Violeta moderno</option><option value="white">Blanco limpio</option>
                            </select>
                        </label>
                        <h3><?php esc_html_e( 'Añadir bloques', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-library" class="tct-header-library"></div>
                        <h3><?php esc_html_e( 'Editar bloque', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-inspector"><p><?php esc_html_e( 'Selecciona un bloque para configurarlo.', 'taxocommerce-templates' ); ?></p></div>
                    </section>
                    <section class="tct-header-canvas">
                        <h3><?php esc_html_e( 'Composición', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-blocks"></div>
                        <h3><?php esc_html_e( 'Vista previa del borrador', 'taxocommerce-templates' ); ?></h3>
                        <div id="tct-header-preview"></div>
                    </section>
                </div>
                <p class="tct-front-notice"><?php esc_html_e( 'La vista previa representa el borrador. Publicar una cabecera requerirá una activación posterior y una validación independiente; la actual permanece intacta.', 'taxocommerce-templates' ); ?></p>
                <?php submit_button( __( 'Guardar borrador de cabecera', 'taxocommerce-templates' ) ); ?>
            </form>
        </div>
        <?php
    }
}
