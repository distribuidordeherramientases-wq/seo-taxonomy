<?php
/**
 * Administrator-only UI. No automatic external calls.
 *
 * @package TaxoCommerceAI
 */
defined( 'ABSPATH' ) || exit;

final class TCAI_Admin {
    const ACTION = 'tcai_admin_action';
    const EXPORT = 'tcai_export';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
        add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
    }

    public static function menu() {
        // Follow the family menu when Core is present, without requiring it.
        if ( function_exists( 'taxocommerce_core' ) ) {
            add_submenu_page( 'taxocommerce-core', __( 'TaxoCommerce AI', 'taxocommerce-ai' ), __( 'TaxoCommerce AI', 'taxocommerce-ai' ), 'manage_options', 'taxocommerce-ai', array( __CLASS__, 'screen' ) );
        } else {
            add_menu_page( __( 'TaxoCommerce AI', 'taxocommerce-ai' ), __( 'TaxoCommerce AI', 'taxocommerce-ai' ), 'manage_options', 'taxocommerce-ai', array( __CLASS__, 'screen' ), 'dashicons-lightbulb', 64 );
        }
    }

    private static function url( $tab ) {
        return add_query_arg( array( 'page' => 'taxocommerce-ai', 'tab' => $tab ), admin_url( 'admin.php' ) );
    }

    private static function form( $op ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
        echo '<input type="hidden" name="operation" value="' . esc_attr( $op ) . '">';
        wp_nonce_field( self::ACTION );
    }

    private static function end_form( $label ) {
        submit_button( $label );
        echo '</form>';
    }

    private static function notice_key() {
        return 'tcai_notice_' . get_current_user_id();
    }

    private static function report_key() {
        return 'tcai_report_' . get_current_user_id();
    }

    /** Read POST fields only after the common capability and nonce checks. */
    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-ai' ) );
        }
        check_admin_referer( self::ACTION );
        $op = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $tab = 'summary';
        $message = __( 'Unknown operation.', 'taxocommerce-ai' );
        $success = false;
        if ( 'settings' === $op ) {
            $tab = 'connection';
            $model = isset( $_POST['model'] ) && is_string( $_POST['model'] ) ? sanitize_text_field( wp_unslash( $_POST['model'] ) ) : '';
            $input = isset( $_POST['input_rate'] ) && is_string( $_POST['input_rate'] ) ? sanitize_text_field( wp_unslash( $_POST['input_rate'] ) ) : '';
            $output = isset( $_POST['output_rate'] ) && is_string( $_POST['output_rate'] ) ? sanitize_text_field( wp_unslash( $_POST['output_rate'] ) ) : '';
            $budget = isset( $_POST['budget'] ) && is_string( $_POST['budget'] ) ? sanitize_text_field( wp_unslash( $_POST['budget'] ) ) : '';
            $max = isset( $_POST['max_output_tokens'] ) && is_scalar( $_POST['max_output_tokens'] ) ? absint( wp_unslash( $_POST['max_output_tokens'] ) ) : 0;
            if ( preg_match( '/^[A-Za-z0-9._:-]{1,100}$/D', $model ) && self::decimal( $input ) && self::decimal( $output ) && self::decimal( $budget ) && $max >= 128 && $max <= 4096 ) {
                $settings = array(
                    'model' => $model, 'input_rate' => (float) $input, 'output_rate' => (float) $output,
                    'budget' => (float) $budget, 'max_output_tokens' => $max,
                );
                $success = update_option( TCAI_Engine::SETTINGS, $settings, false ) || $settings === get_option( TCAI_Engine::SETTINGS );
                $message = $success ? __( 'Settings saved.', 'taxocommerce-ai' ) : __( 'Unable to save settings.', 'taxocommerce-ai' );
            } else {
                $message = __( 'Invalid model, rates, budget or token limit.', 'taxocommerce-ai' );
            }
        } elseif ( 'integration' === $op ) {
            $tab = 'integrations';
            $owner = isset( $_POST['owner'] ) && is_string( $_POST['owner'] ) ? sanitize_text_field( wp_unslash( $_POST['owner'] ) ) : '';
            $enabled = isset( $_POST['enabled'] ) && is_string( $_POST['enabled'] ) ? sanitize_key( wp_unslash( $_POST['enabled'] ) ) : '';
            $inventory = TCAI_Engine::inventory();
            if ( isset( $inventory[ $owner ] ) && in_array( $enabled, array( 'yes', 'no' ), true ) ) {
                $allowed = (array) get_option( TCAI_Engine::ENABLED, array() );
                if ( 'yes' === $enabled ) {
                    $allowed[ $owner ] = true;
                } else {
                    unset( $allowed[ $owner ] );
                }
                $success = update_option( TCAI_Engine::ENABLED, $allowed, false ) || $allowed === get_option( TCAI_Engine::ENABLED, array() );
                $message = $success ? __( 'Integration authorization saved. No request was sent.', 'taxocommerce-ai' ) : __( 'Unable to save settings.', 'taxocommerce-ai' );
            } else {
                $message = __( 'Unknown integration.', 'taxocommerce-ai' );
            }
        } elseif ( 'test' === $op ) {
            $tab = 'connection';
            $result = TCAI_Engine::test_connection();
            $success = ! is_wp_error( $result );
            $message = $success ? __( 'OpenAI connection and structured response validated.', 'taxocommerce-ai' ) : $result->get_error_message();
        } elseif ( 'autocheck' === $op ) {
            $tab = 'checks';
            $report = self::autocheck();
            set_transient( self::report_key(), $report, HOUR_IN_SECONDS );
            $success = true;
            $message = __( 'Local functionality check completed. No API call was made.', 'taxocommerce-ai' );
        }
        set_transient( self::notice_key(), array( 'message' => $message, 'success' => $success ), MINUTE_IN_SECONDS );
        wp_safe_redirect( self::url( $tab ) );
        exit;
    }

    private static function decimal( $value ) {
        return (bool) preg_match( '/^\d{1,5}(?:\.\d{1,6})?$/D', $value ) && (float) $value <= 10000;
    }

    private static function dollars( $micro ) {
        return number_format_i18n( $micro / 1000000, 6 ) . ' USD';
    }

    public static function screen() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-ai' ) );
        }
        $tabs = array(
            'summary' => __( 'Summary', 'taxocommerce-ai' ),
            'connection' => __( 'API connection', 'taxocommerce-ai' ),
            'integrations' => __( 'Integrations', 'taxocommerce-ai' ),
            'usage' => __( 'Usage and costs', 'taxocommerce-ai' ),
            'history' => __( 'History', 'taxocommerce-ai' ),
            'manual' => __( 'Manual', 'taxocommerce-ai' ),
            'checks' => __( 'Checks', 'taxocommerce-ai' ),
        );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'summary';
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'summary';
        }
        echo '<div class="wrap"><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'TaxoCommerce AI', 'taxocommerce-ai' ) . '">';
        foreach ( $tabs as $id => $title ) {
            echo '<a class="nav-tab ' . esc_attr( $id === $tab ? 'nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $id ) ) . '">' . esc_html( $title ) . '</a>';
        }
        echo '</nav>';
        $notice = get_transient( self::notice_key() );
        if ( is_array( $notice ) ) {
            delete_transient( self::notice_key() );
            echo '<div class="notice ' . esc_attr( $notice['success'] ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( $notice['message'] ) . '</p></div>';
        }
        if ( 'connection' === $tab ) {
            self::connection();
        } elseif ( 'integrations' === $tab || 'usage' === $tab ) {
            self::integrations( 'integrations' === $tab );
        } elseif ( 'history' === $tab ) {
            self::history();
        } elseif ( 'manual' === $tab ) {
            self::manual();
        } elseif ( 'checks' === $tab ) {
            self::checks();
        } else {
            self::summary();
        }
        echo '</div>';
    }

    private static function summary() {
        $items = TCAI_Engine::inventory();
        $ledger = TCAI_Engine::ledger();
        $rows = $ledger['periods'][ TCAI_Engine::month() ] ?? array();
        echo '<h2>' . esc_html__( 'Monthly overview (UTC)', 'taxocommerce-ai' ) . '</h2><p>' . esc_html( TCAI_Engine::month() ) . '</p>';
        echo '<p>' . esc_html__( 'Detected plugins', 'taxocommerce-ai' ) . ': <strong>' . esc_html( number_format_i18n( count( $items ) ) ) . '</strong></p>';
        echo '<p>' . esc_html__( 'Requests sent or reserved', 'taxocommerce-ai' ) . ': <strong>' . esc_html( number_format_i18n( array_sum( array_column( $rows, 'calls' ) ) ) ) . '</strong></p>';
        echo '<p>' . esc_html__( 'Estimated cost', 'taxocommerce-ai' ) . ': <strong>' . esc_html( self::dollars( array_sum( array_column( $rows, 'estimated' ) ) ) ) . '</strong></p>';
        echo '<p>' . esc_html__( 'Unconfirmed reserved cost', 'taxocommerce-ai' ) . ': <strong>' . esc_html( self::dollars( array_sum( array_column( $rows, 'uncertain' ) ) ) ) . '</strong></p>';
        echo '<p>' . esc_html__( 'No automatic operations are included in this release.', 'taxocommerce-ai' ) . '</p>';
    }

    private static function connection() {
        $s = TCAI_Engine::settings();
        echo '<h2>' . esc_html__( 'OpenAI API connection', 'taxocommerce-ai' ) . '</h2>';
        echo '<p>' . esc_html__( 'Set the TCAI_OPENAI_API_KEY constant in wp-config.php. Never paste the key into a request or a GitHub file.', 'taxocommerce-ai' ) . '</p>';
        echo '<p><strong>' . esc_html( TCAI_Engine::key() ? __( 'Server key configured', 'taxocommerce-ai' ) : __( 'Server key missing', 'taxocommerce-ai' ) ) . '</strong></p>';
        echo '<p><a href="https://platform.openai.com/api-keys">' . esc_html__( 'OpenAI API keys', 'taxocommerce-ai' ) . '</a> | <a href="https://platform.openai.com/usage">' . esc_html__( 'Provider usage and billing', 'taxocommerce-ai' ) . '</a> | <a href="https://openai.com/api/pricing/">' . esc_html__( 'Current provider prices', 'taxocommerce-ai' ) . '</a></p>';
        self::form( 'settings' );
        $fields = array(
            'model' => __( 'Model ID', 'taxocommerce-ai' ),
            'input_rate' => __( 'Input USD per million tokens', 'taxocommerce-ai' ),
            'output_rate' => __( 'Output USD per million tokens', 'taxocommerce-ai' ),
            'budget' => __( 'Monthly estimated budget (USD)', 'taxocommerce-ai' ),
            'max_output_tokens' => __( 'Maximum output tokens per request', 'taxocommerce-ai' ),
        );
        foreach ( $fields as $id => $label ) {
            echo '<p><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><br><input class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $s[ $id ] ) . '" required></p>';
        }
        echo '<p>' . esc_html__( 'Enter current standard model rates. Zero budget blocks requests. Local estimates are not a provider billing cap.', 'taxocommerce-ai' ) . '</p>';
        self::end_form( __( 'Save settings', 'taxocommerce-ai' ) );
        echo '<hr><p>' . esc_html__( 'Testing sends one small structured request to OpenAI and consumes API credits. No store data is sent.', 'taxocommerce-ai' ) . '</p>';
        self::form( 'test' );
        self::end_form( __( 'Test API connection', 'taxocommerce-ai' ) );
    }

    private static function integrations( $controls ) {
        $inventory = TCAI_Engine::inventory();
        $ledger = TCAI_Engine::ledger();
        $allowed = (array) get_option( TCAI_Engine::ENABLED, array() );
        $rows = $inventory;
        if ( ! $controls ) {
            $rows[ TCAI_Engine::SELF ] = array( 'name' => 'TaxoCommerce AI', 'version' => TCAI_VERSION, 'active' => true );
            foreach ( $ledger['periods'][ TCAI_Engine::month() ] ?? array() as $owner => $value ) {
                if ( ! isset( $rows[ $owner ] ) ) {
                    $rows[ $owner ] = array( 'name' => $owner, 'version' => '', 'active' => false );
                }
            }
        }
        echo '<h2>' . esc_html( $controls ? __( 'Plugin integrations', 'taxocommerce-ai' ) : __( 'Usage by plugin (current UTC month)', 'taxocommerce-ai' ) ) . '</h2>';
        echo '<p>' . esc_html__( 'Authorization does not execute a request. Only registered capabilities can use AI.', 'taxocommerce-ai' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach ( array( __( 'Plugin', 'taxocommerce-ai' ), __( 'Status', 'taxocommerce-ai' ), __( 'Available AI capabilities', 'taxocommerce-ai' ), __( 'Requests', 'taxocommerce-ai' ), __( 'Errors', 'taxocommerce-ai' ), __( 'Input tokens', 'taxocommerce-ai' ), __( 'Output tokens', 'taxocommerce-ai' ), __( 'Estimated cost', 'taxocommerce-ai' ), __( 'Unconfirmed reserved cost', 'taxocommerce-ai' ) ) as $label ) {
            echo '<th scope="col">' . esc_html( $label ) . '</th>';
        }
        if ( $controls ) {
            echo '<th scope="col">' . esc_html__( 'Authorization', 'taxocommerce-ai' ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( $rows as $owner => $info ) {
            $metrics = TCAI_Engine::metrics( $ledger, TCAI_Engine::month(), $owner );
            $operations = TCAI_Engine::capabilities( $owner );
            // Local extensions describe their capabilities without registering billable operations.
            $labels = apply_filters( 'taxocommerce_ai_capability_labels', array_column( $operations, 'label' ), $owner, $info );
            $labels = is_array( $labels ) ? array_filter( $labels, 'is_string' ) : array();
            echo '<tr><td><strong>' . esc_html( $info['name'] ) . '</strong><br>' . esc_html( $info['version'] ) . '</td>';
            echo '<td>' . esc_html( $info['active'] ? __( 'Active', 'taxocommerce-ai' ) : __( 'Inactive or absent', 'taxocommerce-ai' ) ) . '</td>';
            echo '<td>' . esc_html( TCAI_Engine::SELF === $owner ? __( 'Manual connection test', 'taxocommerce-ai' ) : ( $labels ? implode( '; ', $labels ) : __( 'Pending definition', 'taxocommerce-ai' ) ) ) . '</td>';
            foreach ( array( 'calls', 'errors', 'input', 'output' ) as $key ) {
                echo '<td>' . esc_html( number_format_i18n( $metrics[ $key ] ) ) . '</td>';
            }
            echo '<td>' . esc_html( self::dollars( $metrics['estimated'] ) ) . '</td><td>' . esc_html( self::dollars( $metrics['uncertain'] ) ) . '</td>';
            if ( $controls ) {
                $enabled = ! empty( $allowed[ $owner ] );
                echo '<td><p>' . esc_html( $enabled ? __( 'Authorized', 'taxocommerce-ai' ) : __( 'Disabled', 'taxocommerce-ai' ) ) . '</p>';
                self::form( 'integration' );
                echo '<input type="hidden" name="owner" value="' . esc_attr( $owner ) . '"><input type="hidden" name="enabled" value="' . esc_attr( $enabled ? 'no' : 'yes' ) . '">';
                self::end_form( $enabled ? __( 'Disable AI', 'taxocommerce-ai' ) : __( 'Authorize AI', 'taxocommerce-ai' ) );
                echo '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table>';
        if ( ! $rows ) {
            echo '<p>' . esc_html__( 'No family plugins detected.', 'taxocommerce-ai' ) . '</p>';
        }
    }

    private static function history() {
        echo '<h2>' . esc_html__( 'Last 100 technical requests', 'taxocommerce-ai' ) . '</h2>';
        echo '<p>' . esc_html__( 'No prompts, generated content or credentials are kept in the history. Estimates use the configured rates, not actual invoices.', 'taxocommerce-ai' ) . '</p>';
        $ledger = TCAI_Engine::ledger();
        echo '<pre>' . esc_html( (string) wp_json_encode( array_reverse( $ledger['history'] ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ) . '</pre>';
        echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => self::EXPORT, 'kind' => 'usage' ), admin_url( 'admin-post.php' ) ), self::EXPORT ) ) . '">' . esc_html__( 'Download usage JSON', 'taxocommerce-ai' ) . '</a></p>';
    }

    private static function manual() {
        echo '<h2>' . esc_html__( 'User manual', 'taxocommerce-ai' ) . '</h2>';
        echo '<p>' . esc_html__( 'Configure a project API key on the server, enter the model and its current rates, set a small budget and explicitly test the connection. In Integrations, authorize each desired plugin. Inactive plugins never execute requests. Pending definition means there is no AI functionality yet.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'Review the estimated usage and the OpenAI billing dashboard. UTC monthly counters do not match subscription credit renewal dates. Unconfirmed cost remains reserved when usage is unavailable. No automatic retries or external search are enabled.', 'taxocommerce-ai' ) . '</p>';
        echo '<h3>' . esc_html__( 'Recomendaciones IA en Productos', 'taxocommerce-ai' ) . '</h3>';
        echo '<p>' . esc_html__( 'Autoriza Auditor en Integraciones para habilitar Recomendaciones IA en el informe de Productos (Auditor 0.3.29 o posterior). La vista funciona sin clave API, solo con hallazgos locales; no envía peticiones ni modifica contenidos.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'En Productos genera o consulta una auditoría y abre Recomendaciones IA. Revisa las tareas editoriales propuestas para identidad, usos, atributos, clasificación y coherencia. Cada recomendación procede de hallazgos de la muestra guardada y requiere revisión antes de editar el producto. No presupone una recomendación real de un asistente.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'La tabla utiliza una muestra acotada. Un producto sin recomendación no queda certificado como correcto y una recomendación no justifica inventar especificaciones. Conserva el JSON de auditoría para revisar los hallazgos completos.', 'taxocommerce-ai' ) . '</p>';
        echo '<h2>' . esc_html__( 'Technical manual', 'taxocommerce-ai' ) . '</h2>';
        echo '<p>' . esc_html__( 'TaxoCommerce AI incorpora la vista de Auditor mediante los hooks taxocommerce_auditor_report_views y taxocommerce_auditor_render_report_view. El registro y el renderizado verifican la autorización. Las capacidades locales se anuncian mediante taxocommerce_ai_capability_labels, sin registrar operaciones de API.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'Al mantener esta vista, comprueba que las propuestas conservan su evidencia y destino de edición, que no inventan especificaciones y que no disparan una auditoría nueva al abrirla. La validación no demuestra por sí sola el posicionamiento o la visibilidad de un producto en IA.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'Register future operations through taxocommerce_ai_register_operations and TCAI_Engine::register(). Each contract defines a label, version, instructions, strict object schema and local semantic validator. Call TCAI_Engine::execute() only after local capability checks. The engine is administrator-only and returns validated data or WP_Error; it never applies changes.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'The fixed HTTPS endpoint uses the WordPress HTTP API, store=false, no tools, a bounded request and one in-flight request. Technical history holds hashes, model, operation, status, token counts, configured rates and estimated cost. A stale tcai_request_lock must only be removed by an administrator after confirming no request is running. Do not delete the usage ledger to bypass the budget.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'OpenAI processes the explicitly submitted request. Review its terms, privacy and retention policies before sending personal data. This version does not submit store content.', 'taxocommerce-ai' ) . '</p>';
        echo '<p><a href="https://openai.com/policies/privacy-policy/">' . esc_html__( 'OpenAI privacy policy', 'taxocommerce-ai' ) . '</a></p>';
    }

    public static function autocheck() {
        $s = TCAI_Engine::settings();
        $items = TCAI_Engine::inventory();
        return array(
            'plugin' => 'taxocommerce-ai', 'version' => TCAI_VERSION, 'time' => gmdate( 'c' ),
            'local' => array(
                'engine_loaded' => class_exists( 'TCAI_Engine' ),
                'auditor_integration_loaded' => class_exists( 'TCAI_Auditor_Integration' ),
                'auditor_view_hook_registered' => false !== has_filter( 'taxocommerce_auditor_report_views', array( 'TCAI_Auditor_Integration', 'views' ) ),
                'http_api_available' => function_exists( 'wp_remote_post' ),
                'schema_validator_available' => function_exists( 'rest_validate_value_from_schema' ),
                'inventory_available' => is_array( $items ),
                'self_excluded' => ! isset( $items[ TCAI_Engine::SELF ] ),
                'cost_formula' => 5 === TCAI_Engine::cost( 10, 10, array( 'input_rate' => 0.1, 'output_rate' => 0.4 ) ),
            ),
            'configuration' => array(
                'key_configured' => '' !== TCAI_Engine::key(),
                'model_configured' => '' !== $s['model'],
                'positive_budget' => (float) $s['budget'] > 0,
                'positive_rates' => (float) $s['input_rate'] > 0 && (float) $s['output_rate'] > 0,
                'request_lock_present' => false !== get_option( TCAI_Engine::LOCK, false ),
                'detected_plugins' => count( $items ),
            ),
            'external_api' => 'not_executed', 'official_plugin_check' => 'not_executed',
        );
    }

    private static function checks() {
        if ( TaxoCommerce_AI_Autotest_Code::render_subtabs() ) {
            return;
        }
        echo '<h2>' . esc_html__( 'Functionality Check', 'taxocommerce-ai' ) . '</h2>';
        self::form( 'autocheck' );
        self::end_form( __( 'Run local check', 'taxocommerce-ai' ) );
        $report = get_transient( self::report_key() );
        if ( is_array( $report ) ) {
            echo '<pre>' . esc_html( (string) wp_json_encode( $report, JSON_PRETTY_PRINT ) ) . '</pre>';
            echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( array( 'action' => self::EXPORT, 'kind' => 'check' ), admin_url( 'admin-post.php' ) ), self::EXPORT ) ) . '">' . esc_html__( 'Download check JSON', 'taxocommerce-ai' ) . '</a></p>';
        }
    }

    public static function export() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-ai' ) );
        }
        check_admin_referer( self::EXPORT );
        $kind = isset( $_GET['kind'] ) && is_string( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
        if ( 'check' === $kind ) {
            $data = get_transient( self::report_key() );
        } elseif ( 'usage' === $kind ) {
            $data = TCAI_Engine::ledger();
        } else {
            wp_die( esc_html__( 'Unknown operation.', 'taxocommerce-ai' ) );
        }
        if ( ! is_array( $data ) ) {
            wp_die( esc_html__( 'Run the check first.', 'taxocommerce-ai' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-ai-report.json"' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
        echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
        exit;
    }
}
