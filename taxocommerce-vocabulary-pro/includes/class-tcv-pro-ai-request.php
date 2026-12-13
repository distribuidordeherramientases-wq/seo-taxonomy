<?php
/**
 * Local AI request preparation and integration availability.
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_AI_Request {
    const AI_PLUGIN = 'taxocommerce-ai/taxocommerce-ai.php';

    public static function boot() {
        add_action( 'admin_post_tcvp_ai_request_download', array( __CLASS__, 'download' ) );
    }

    /** Local availability, not a provider connectivity test. */
    public static function state( $installed, $active, $compatible, $estimate ) {
        if ( ! $installed && ! $active ) {
            return 'missing';
        }
        if ( ! $active ) {
            return 'inactive';
        }
        if ( ! $compatible || ! is_array( $estimate ) ) {
            return 'incompatible';
        }
        if ( empty( $estimate['authorized'] ) ) {
            return 'unauthorized';
        }
        if ( empty( $estimate['ai_allowed'] ) ) {
            return 'wp_disabled';
        }
        if ( empty( $estimate['settings_ready'] ) || empty( $estimate['key_present'] ) ) {
            return 'configuration';
        }
        if ( empty( $estimate['budget_fits'] ) ) {
            return 'budget';
        }
        return ! empty( $estimate['can_send'] ) ? 'ready' : 'incompatible';
    }

    private static function engine_available() {
        return class_exists( 'TCAI_Engine', false ) && is_callable( array( 'TCAI_Engine', 'preview' ) ) &&
            is_callable( array( 'TCAI_Engine', 'settings' ) );
    }

    private static function status( $operation ) {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $installed = get_plugins();
        $active = is_plugin_active( self::AI_PLUGIN ) || class_exists( 'TCAI_Engine', false );
        $compatible = self::engine_available();
        $estimate = $compatible ? TCAI_Engine::preview( TCV_Pro_AI_Review::OWNER, $operation, '{}' ) : null;
        return self::state( isset( $installed[ self::AI_PLUGIN ] ), $active, $compatible, $estimate );
    }

    private static function message( $state ) {
        switch ( $state ) {
            case 'missing':
                return __( 'TaxoCommerce AI no instalado. Instálalo y actívalo para realizar consultas externas.', 'taxocommerce-vocabulary-pro' );
            case 'inactive':
                return __( 'TaxoCommerce AI instalado pero desactivado. Actívalo para realizar consultas externas.', 'taxocommerce-vocabulary-pro' );
            case 'unauthorized':
                return __( 'Vocabulary Pro no está autorizado. Autorízalo desde TaxoCommerce AI.', 'taxocommerce-vocabulary-pro' );
            case 'wp_disabled':
                return __( 'La IA está deshabilitada por la configuración de WordPress.', 'taxocommerce-vocabulary-pro' );
            case 'configuration':
                return __( 'Configuración de IA incompleta: revisa clave, modelo, tarifas y presupuesto.', 'taxocommerce-vocabulary-pro' );
            case 'budget':
                return __( 'Presupuesto de IA insuficiente para la consulta de comprobación.', 'taxocommerce-vocabulary-pro' );
            case 'ready':
                return __( 'IA autorizada y preparada localmente. El coste real se comprueba por producto; no se ha probado la conexión externa.', 'taxocommerce-vocabulary-pro' );
            default:
                return __( 'Integración de IA incompatible o no registrada. Revisa las versiones y la configuración.', 'taxocommerce-vocabulary-pro' );
        }
    }

    public static function render_status() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $operations = array(
            TCV_Pro_AI_Editorial::OPERATION => __( 'Revisión editorial tras Clasificador', 'taxocommerce-vocabulary-pro' ),
            TCV_Pro_AI_Review::OPERATION => __( 'Revisión semántica con IA', 'taxocommerce-vocabulary-pro' ),
        );
        foreach ( $operations as $operation => $label ) {
            $state = self::status( $operation );
            $style = 'ready' === $state ? 'notice-success' : ( in_array( $state, array( 'missing', 'inactive', 'wp_disabled', 'incompatible' ), true ) ? 'notice-error' : 'notice-warning' );
            echo '<div class="notice ' . esc_attr( $style ) . ' inline"><p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( self::message( $state ) ) . '</p></div>';
        }
        echo '<p>' . esc_html__( 'La preparación, visualización y descarga local del JSON no consume créditos ni requiere conexión con IA.', 'taxocommerce-vocabulary-pro' ) . '</p>';
    }

    /** Exact operation instructions, input and schema. The wrapper is not sent to the provider. */
    public static function bundle( $operation, $product_id, $json ) {
        $product_id = absint( $product_id );
        if ( ! is_string( $json ) || '' === $json ) {
            return false;
        }
        $input = json_decode( $json, true );
        if ( ! is_array( $input ) || $product_id !== absint( $input['product_id'] ?? 0 ) ) {
            return false;
        }
        if ( TCV_Pro_AI_Review::OPERATION === $operation ) {
            $instructions = TCV_Pro_AI_Review::instructions();
            $schema = TCV_Pro_AI_Review::schema();
            $version = TCV_Pro_AI_Review::CONTRACT_VERSION;
            $weights = TCV_Pro_AI_Review::SCORE_WEIGHTS;
            $template = array(
                'identity' => array( 'kind' => null, 'function' => null, 'context' => null ),
                'status' => null, 'evidence_sufficiency' => null,
                'scores' => array_fill_keys( array_keys( $weights ), null ),
                'findings' => array(), 'summary' => null,
            );
        } elseif ( TCV_Pro_AI_Editorial::OPERATION === $operation ) {
            $instructions = TCV_Pro_AI_Editorial::instructions();
            $schema = TCV_Pro_AI_Editorial::schema();
            $version = TCV_Pro_AI_Editorial::VERSION;
            $weights = array();
            $template = array( 'status' => null, 'title' => '', 'excerpt' => '', 'description' => '', 'reason' => null );
        } else {
            return false;
        }
        $settings = self::engine_available() ? TCAI_Engine::settings() : array();
        $bundle = array(
            'format' => 'taxocommerce-ai-manual-request-v1',
            'operation' => $operation,
            'contract_version' => $version,
            'product_id' => $product_id,
            'provider_parameters' => array(
                'model' => $settings['model'] ?? null,
                'max_output_tokens' => isset( $settings['max_output_tokens'] ) ? (int) $settings['max_output_tokens'] : null,
            ),
            'instructions' => $instructions,
            'input' => $input,
            'response_schema' => $schema,
            'score_weights' => $weights,
            'response_template_not_an_answer' => $template,
        );
        if ( TCV_Pro_AI_Review::OPERATION === $operation ) {
            $bundle['manual_response_envelope'] = array(
                'format' => 'taxocommerce-semantic-response-v1', 'operation' => $operation,
                'contract_version' => $version, 'product_id' => $product_id,
                'request_digest' => TCV_Pro_AI_Review::request_digest( $input ), 'response' => $template,
            );
        }
        return $bundle;
    }

    public static function fingerprint( $operation, $product_id, $json ) {
        $bundle = self::bundle( $operation, $product_id, $json );
        return is_array( $bundle ) ? hash( 'sha256', (string) wp_json_encode( $bundle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) : '';
    }

    public static function render_bundle( $operation, $product_id, $json ) {
        if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $product_id ) ) {
            return;
        }
        $bundle = self::bundle( $operation, $product_id, $json );
        if ( ! is_array( $bundle ) ) {
            return;
        }
        $encoded = wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        if ( ! is_string( $encoded ) ) {
            return;
        }
        echo '<details><summary>' . esc_html__( 'Previsualizar consulta JSON completa (sin coste)', 'taxocommerce-vocabulary-pro' ) . '</summary>';
        echo '<p>' . esc_html__( 'Incluye instrucciones exactas, datos y esquema de respuesta. La plantilla contiene campos pendientes de rellenar, no una respuesta generada. El envoltorio es para revisión manual, no se envía al proveedor.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        echo '<pre style="white-space:pre-wrap;max-width:950px">' . esc_html( $encoded ) . '</pre></details>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcvp_ai_request_download">';
        echo '<input type="hidden" name="request_operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="request_product" value="' . esc_attr( (string) $product_id ) . '">';
        echo '<input type="hidden" name="request_fingerprint" value="' . esc_attr( self::fingerprint( $operation, $product_id, $json ) ) . '">';
        wp_nonce_field( 'tcvp_ai_request_download' );
        submit_button( __( 'Descargar consulta JSON completa (sin coste)', 'taxocommerce-vocabulary-pro' ), 'secondary' );
        echo '</form>';
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcvp_ai_request_download' );
        $id = isset( $_POST['request_product'] ) && is_scalar( $_POST['request_product'] ) ? absint( wp_unslash( $_POST['request_product'] ) ) : 0;
        $operation = isset( $_POST['request_operation'] ) && is_string( $_POST['request_operation'] ) ? sanitize_key( wp_unslash( $_POST['request_operation'] ) ) : '';
        $expected = isset( $_POST['request_fingerprint'] ) && is_string( $_POST['request_fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['request_fingerprint'] ) ) : '';
        if ( ! $id || ! current_user_can( 'edit_post', $id ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( TCV_Pro_AI_Review::OPERATION === $operation ) {
            $input = TCV_Pro_AI_Review::prepare( $id );
            $json = is_array( $input ) ? wp_json_encode( $input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : false;
        } elseif ( TCV_Pro_AI_Editorial::OPERATION === $operation ) {
            $json = TCV_Pro_AI_Editorial::prepare( $id );
        } else {
            $json = false;
        }
        $bundle = self::bundle( $operation, $id, $json );
        if ( ! is_array( $bundle ) || '' === $expected || ! hash_equals( self::fingerprint( $operation, $id, $json ), $expected ) ) {
            wp_die( esc_html__( 'La consulta ha cambiado o no está disponible. Vuelve a preparar el JSON.', 'taxocommerce-vocabulary-pro' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-ai-' . $operation . '-' . $id . '.json"' );
        echo wp_json_encode( $bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file, generated with wp_json_encode.
        exit;
    }
}
