<?php
/**
 * Server-side, optional OpenAI transport and request contract.
 *
 * @package TaxoCommerceAI
 */
defined( 'ABSPATH' ) || exit;

final class TCAI_Engine {
    const SELF = 'taxocommerce-ai/taxocommerce-ai.php';
    const SETTINGS = 'tcai_settings';
    const ENABLED = 'tcai_enabled';
    const LEDGER = 'tcai_ledger';
    const LOCK = 'tcai_request_lock';
    // phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Intentional OpenAI Responses transport for WP 6.7+ compatibility and exact provider usage/response contracts; respects the WordPress AI opt-out. See readme.
    const ENDPOINT = 'https://api.openai.com/v1/responses';
    private static $operations = array();

    public static function settings() {
        return wp_parse_args( get_option( self::SETTINGS, array() ), array(
            'model' => '',
            'input_rate' => 0,
            'output_rate' => 0,
            'budget' => 0,
            'max_output_tokens' => 512,
        ) );
    }

    /** Credentials are never stored in options or exposed to the browser. */
    public static function key() {
        return defined( 'TCAI_OPENAI_API_KEY' ) && is_string( TCAI_OPENAI_API_KEY )
            ? trim( TCAI_OPENAI_API_KEY ) : '';
    }

    public static function inventory() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $items = array();
        foreach ( get_plugins() as $file => $info ) {
            if ( self::SELF === $file || ! preg_match( '~^taxocommerce-[a-z0-9-]+/[^/]+\.php$~D', $file ) ) {
                continue;
            }
            $items[ $file ] = array(
                'name' => (string) $info['Name'],
                'version' => (string) $info['Version'],
                'active' => is_plugin_active( $file ),
            );
        }
        ksort( $items );
        return $items;
    }

    public static function enabled( $owner ) {
        $items = self::inventory();
        $allowed = (array) get_option( self::ENABLED, array() );
        return isset( $items[ $owner ] ) && $items[ $owner ]['active'] && ! empty( $allowed[ $owner ] );
    }

    /**
     * Register a future operation from trusted installed plugin PHP, not HTTP.
     * The schema is a strict, top-level JSON object. The validator must return
     * true only for semantically acceptable data, never perform writes.
     */
    public static function register( $owner, $id, array $contract ) {
        $items = self::inventory();
        if ( ! isset( $items[ $owner ] ) || ! $items[ $owner ]['active'] ||
            ! is_string( $id ) || ! preg_match( '/^[a-z0-9_-]{1,48}$/D', $id ) ||
            ! isset( $contract['label'], $contract['version'], $contract['instructions'], $contract['schema'], $contract['validator'] ) ||
            ! is_string( $contract['label'] ) || ! is_string( $contract['version'] ) ||
            ! is_string( $contract['instructions'] ) || ! is_array( $contract['schema'] ) ||
            ! is_callable( $contract['validator'] ) ||
            ! self::valid_schema( $contract['schema'] ) ||
            strlen( $contract['instructions'] ) > 8000 || strlen( (string) wp_json_encode( $contract['schema'] ) ) > 8000 ||
            isset( self::$operations[ $owner ][ $id ] ) ) {
            return false;
        }
        self::$operations[ $owner ][ $id ] = $contract;
        return true;
    }

    public static function capabilities( $owner ) {
        return isset( self::$operations[ $owner ] ) ? self::$operations[ $owner ] : array();
    }

    private static function valid_schema( $schema ) {
        return isset( $schema['type'], $schema['properties'], $schema['required'], $schema['additionalProperties'] ) &&
            'object' === $schema['type'] && is_array( $schema['properties'] ) && is_array( $schema['required'] ) &&
            false === $schema['additionalProperties'] &&
            array_keys( $schema['properties'] ) === array_values( $schema['required'] );
    }

    private static function test_contract() {
        return array(
            'label' => 'Connection test',
            'version' => '1',
            'instructions' => 'Return exactly the JSON object with status ok. Do not add other content.',
            'schema' => array(
                'type' => 'object',
                'properties' => array( 'status' => array( 'type' => 'string', 'enum' => array( 'ok' ) ) ),
                'required' => array( 'status' ),
                'additionalProperties' => false,
            ),
            'validator' => static function ( $value ) { return array( 'status' => 'ok' ) === $value; },
        );
    }

    public static function test_connection() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return new WP_Error( 'tcai_permission', __( 'Access denied.', 'taxocommerce-ai' ) );
        }
        return self::send( self::SELF, 'connection_test', self::test_contract(), 'Connection test.' );
    }

    /**
     * Admin-only foundation. No REST/AJAX public endpoint or storefront calls.
     * Future integrations must authorize their own data access and writes.
     */
    public static function execute( $owner, $operation, $input ) {
        if ( ! current_user_can( 'manage_options' ) || ! self::enabled( $owner ) ||
            ! isset( self::$operations[ $owner ][ $operation ] ) ) {
            return new WP_Error( 'tcai_disabled', __( 'Integration or operation is not authorized.', 'taxocommerce-ai' ) );
        }
        return self::send( $owner, $operation, self::$operations[ $owner ][ $operation ], $input );
    }

    public static function month() {
        return gmdate( 'Y-m' );
    }

    public static function ledger() {
        return wp_parse_args( get_option( self::LEDGER, array() ), array( 'periods' => array(), 'history' => array() ) );
    }

    public static function metrics( $ledger, $month, $owner ) {
        return isset( $ledger['periods'][ $month ][ $owner ] ) ? $ledger['periods'][ $month ][ $owner ] :
            array( 'calls' => 0, 'errors' => 0, 'input' => 0, 'output' => 0, 'estimated' => 0, 'uncertain' => 0 );
    }

    public static function total( $ledger, $month ) {
        $sum = 0;
        foreach ( isset( $ledger['periods'][ $month ] ) ? $ledger['periods'][ $month ] : array() as $row ) {
            $sum += $row['estimated'] + $row['uncertain'];
        }
        return $sum;
    }

    /** Integer micro-USD; full input rate (no speculative cache discounts). */
    public static function cost( $input, $output, $settings ) {
        return (int) ceil( $input * (float) $settings['input_rate'] + $output * (float) $settings['output_rate'] );
    }

    /** One canonical payload for the actual request and the free, read-only simulation. */
    private static function request_body( $settings, $contract, $input ) {
        return wp_json_encode( array(
            'model' => $settings['model'],
            'instructions' => $contract['instructions'],
            'input' => $input,
            'store' => false,
            'max_output_tokens' => (int) $settings['max_output_tokens'],
            'text' => array( 'format' => array(
                'type' => 'json_schema',
                'name' => 'taxocommerce_response',
                'strict' => true,
                'schema' => $contract['schema'],
            ) ),
        ) );
    }

    /**
     * Preflight only: no HTTP, credit reservation, lock or option writes.
     * Token estimate uses a rough byte ratio; budget reservation mirrors send().
     */
    public static function preview( $owner, $operation, $input ) {
        if ( ! current_user_can( 'manage_options' ) ||
            ! isset( self::$operations[ $owner ][ $operation ] ) ) {
            return new WP_Error( 'tcai_disabled', __( 'Integration or operation is not authorized.', 'taxocommerce-ai' ) );
        }
        if ( ! is_string( $input ) || '' === trim( $input ) || strlen( $input ) > 16000 ) {
            return new WP_Error( 'tcai_input', __( 'Request is empty or too large.', 'taxocommerce-ai' ) );
        }
        $settings = self::settings();
        $body = self::request_body( $settings, self::$operations[ $owner ][ $operation ], $input );
        if ( ! is_string( $body ) ) {
            return new WP_Error( 'tcai_input', __( 'Request is empty or too large.', 'taxocommerce-ai' ) );
        }
        $configured = (bool) preg_match( '/^[A-Za-z0-9._:-]{1,100}$/D', (string) $settings['model'] ) &&
            (float) $settings['input_rate'] > 0 && (float) $settings['output_rate'] > 0 &&
            (float) $settings['budget'] > 0 && (int) $settings['max_output_tokens'] >= 128 &&
            (int) $settings['max_output_tokens'] <= 4096;
        $reserve = $configured ? self::cost(
            strlen( $body ) + 4096, (int) $settings['max_output_tokens'], $settings
        ) : 0;
        $spent = self::total( self::ledger(), self::month() );
        $budget = max( 0, (float) $settings['budget'] * 1000000 );
        $available = max( 0, (int) floor( $budget - $spent ) );
        $authorized = self::enabled( $owner );
        $key_present = '' !== self::key();
        $ai_allowed = ! ( defined( 'WP_AI_SUPPORT' ) && ! WP_AI_SUPPORT ) &&
            ( ! function_exists( 'wp_supports_ai' ) || wp_supports_ai() );
        return array(
            'product_json_bytes' => strlen( $input ),
            'request_bytes' => strlen( $body ),
            'input_tokens_approx' => (int) ceil( strlen( $body ) / 3 ),
            'output_token_cap' => (int) $settings['max_output_tokens'],
            'reserve_micro_usd' => $reserve,
            'available_micro_usd' => $available,
            'budget_fits' => $configured && $spent + $reserve <= $budget,
            'model' => (string) $settings['model'],
            'settings_ready' => $configured,
            'key_present' => $key_present,
            'authorized' => $authorized,
            'ai_allowed' => $ai_allowed,
            'can_send' => $configured && $key_present && $authorized && $ai_allowed &&
                $spent + $reserve <= $budget,
        );
    }

    public static function parse_response( $data, $contract ) {
        if ( ! is_array( $data ) || 'completed' !== ( $data['status'] ?? '' ) || ! is_array( $data['output'] ?? null ) ) {
            return new WP_Error( 'tcai_incomplete', __( 'Incomplete or invalid AI response.', 'taxocommerce-ai' ) );
        }
        $texts = array();
        foreach ( $data['output'] as $item ) {
            if ( ! is_array( $item ) ) {
                return new WP_Error( 'tcai_output', __( 'Unexpected AI output.', 'taxocommerce-ai' ) );
            }
            // Reasoning metadata is not content or a tool call.
            if ( 'reasoning' === ( $item['type'] ?? '' ) ) {
                continue;
            }
            if ( 'message' !== ( $item['type'] ?? '' ) || 'assistant' !== ( $item['role'] ?? '' ) || ! is_array( $item['content'] ?? null ) ) {
                return new WP_Error( 'tcai_output', __( 'Unexpected AI output.', 'taxocommerce-ai' ) );
            }
            foreach ( $item['content'] as $part ) {
                if ( ! is_array( $part ) || 'output_text' !== ( $part['type'] ?? '' ) || ! is_string( $part['text'] ?? null ) ) {
                    return new WP_Error( 'tcai_output', __( 'Unexpected AI output.', 'taxocommerce-ai' ) );
                }
                $texts[] = $part['text'];
            }
        }
        if ( 1 !== count( $texts ) ) {
            return new WP_Error( 'tcai_output', __( 'Unexpected AI output.', 'taxocommerce-ai' ) );
        }
        $value = json_decode( $texts[0], true, 32 );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $value ) ||
            is_wp_error( rest_validate_value_from_schema( $value, $contract['schema'], 'response' ) ) ||
            true !== call_user_func( $contract['validator'], $value ) ) {
            return new WP_Error( 'tcai_schema', __( 'AI response failed local validation.', 'taxocommerce-ai' ) );
        }
        return $value;
    }

    private static function send( $owner, $operation, $contract, $input ) {
        // Honor the site's native AI opt-out before reserving or sending anything.
        if ( ( defined( 'WP_AI_SUPPORT' ) && ! WP_AI_SUPPORT ) || ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) ) {
            return new WP_Error( 'tcai_disabled', __( 'Integration or operation is not authorized.', 'taxocommerce-ai' ) );
        }
        $settings = self::settings();
        $key = self::key();
        if ( '' === $key || ! preg_match( '/^[A-Za-z0-9._:-]{1,100}$/D', (string) $settings['model'] ) ||
            (float) $settings['input_rate'] <= 0 || (float) $settings['output_rate'] <= 0 || (float) $settings['budget'] <= 0 ||
            (int) $settings['max_output_tokens'] < 128 || (int) $settings['max_output_tokens'] > 4096 ) {
            return new WP_Error( 'tcai_config', __( 'Configure the API key, model, rates and budget first.', 'taxocommerce-ai' ) );
        }
        if ( ! is_string( $input ) || '' === trim( $input ) || strlen( $input ) > 16000 ) {
            return new WP_Error( 'tcai_input', __( 'Request is empty or too large.', 'taxocommerce-ai' ) );
        }
        $body = self::request_body( $settings, $contract, $input );
        if ( ! is_string( $body ) ) {
            return new WP_Error( 'tcai_input', __( 'Request is empty or too large.', 'taxocommerce-ai' ) );
        }
        // One in-flight request. Do not auto-retry or clear a stale lock.
        // Use the SAME value and autoload flag in every contender: a duplicate
        // insert with identical data affects zero rows, including on WP versions
        // whose add_option implementation uses ON DUPLICATE KEY UPDATE.
        if ( ! add_option( self::LOCK, 'locked', '', false ) ) {
            return new WP_Error( 'tcai_busy', __( 'Another request is running or needs review.', 'taxocommerce-ai' ) );
        }
        try {
            $ledger = self::ledger();
            $month = self::month();
            $reserve = self::cost( strlen( $body ) + 4096, (int) $settings['max_output_tokens'], $settings );
            if ( self::total( $ledger, $month ) + $reserve > (float) $settings['budget'] * 1000000 ) {
                return new WP_Error( 'tcai_budget', __( 'Estimated monthly budget would be exceeded.', 'taxocommerce-ai' ) );
            }
            $row = self::metrics( $ledger, $month, $owner );
            ++$row['calls'];
            $row['uncertain'] += $reserve;
            $entry = array(
                'time' => gmdate( 'c' ), 'plugin' => $owner, 'operation' => $operation,
                'contract_version' => (string) $contract['version'],
                'contract_hash' => hash( 'sha256', $contract['instructions'] . wp_json_encode( $contract['schema'] ) ),
                'input_fingerprint' => hash_hmac( 'sha256', $input, wp_salt( 'auth' ) ),
                'model' => $settings['model'], 'response_model' => '',
                'input_rate' => (float) $settings['input_rate'], 'output_rate' => (float) $settings['output_rate'],
                'status' => 'reserved', 'input' => null, 'output' => null, 'estimated' => null,
                'reserved' => $reserve, 'response_id' => '', 'duration_ms' => null,
            );
            $ledger['periods'][ $month ][ $owner ] = $row;
            ksort( $ledger['periods'] );
            $ledger['periods'] = array_slice( $ledger['periods'], -12, null, true );
            $ledger['history'][] = $entry;
            $ledger['history'] = array_slice( $ledger['history'], -100 );
            $index = count( $ledger['history'] ) - 1;
            if ( ! update_option( self::LEDGER, $ledger, false ) ) {
                return new WP_Error( 'tcai_storage', __( 'Cannot record request; no API call was made.', 'taxocommerce-ai' ) );
            }
            $start = microtime( true );
            $response = wp_remote_post( self::ENDPOINT, array(
                'timeout' => 30, 'redirection' => 0, 'sslverify' => true,
                'limit_response_size' => 262144,
                'headers' => array( 'Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json' ),
                'body' => $body,
            ) );
            $entry['duration_ms'] = (int) round( ( microtime( true ) - $start ) * 1000 );
            $result = new WP_Error( 'tcai_http', __( 'API request failed; check the connection and provider usage.', 'taxocommerce-ai' ) );
            if ( ! is_wp_error( $response ) ) {
                $code = (int) wp_remote_retrieve_response_code( $response );
                $entry['http_status'] = $code;
                $data = json_decode( wp_remote_retrieve_body( $response ), true, 64 );
                if ( $code >= 200 && $code < 300 && is_array( $data ) ) {
                    $entry['response_id'] = sanitize_text_field( is_string( $data['id'] ?? null ) ? $data['id'] : '' );
                    $entry['response_model'] = sanitize_text_field( is_string( $data['model'] ?? null ) ? $data['model'] : '' );
                    $usage = $data['usage'] ?? array();
                    if ( isset( $usage['input_tokens'], $usage['output_tokens'] ) &&
                        is_int( $usage['input_tokens'] ) && is_int( $usage['output_tokens'] ) &&
                        $usage['input_tokens'] >= 0 && $usage['output_tokens'] >= 0 ) {
                        $entry['input'] = $usage['input_tokens'];
                        $entry['output'] = $usage['output_tokens'];
                        $entry['estimated'] = self::cost( $entry['input'], $entry['output'], $settings );
                        $row['input'] += $entry['input'];
                        $row['output'] += $entry['output'];
                        $row['estimated'] += $entry['estimated'];
                        $row['uncertain'] -= $reserve;
                    }
                    try {
                        $result = self::parse_response( $data, $contract );
                    } catch ( Throwable $exception ) {
                        $result = new WP_Error( 'tcai_schema', __( 'AI response failed local validation.', 'taxocommerce-ai' ) );
                    }
                    if ( null === $entry['estimated'] ) {
                        $result = new WP_Error( 'tcai_usage', __( 'API usage is missing; reserved cost retained.', 'taxocommerce-ai' ) );
                    }
                }
            }
            if ( is_wp_error( $result ) ) {
                ++$row['errors'];
                $entry['status'] = $result->get_error_code();
            } else {
                $entry['status'] = 'success';
            }
            $ledger['periods'][ $month ][ $owner ] = $row;
            $ledger['history'][ $index ] = $entry;
            if ( ! update_option( self::LEDGER, $ledger, false ) ) {
                return new WP_Error( 'tcai_storage', __( 'Unable to save the final usage report.', 'taxocommerce-ai' ) );
            }
            return $result;
        } finally {
            delete_option( self::LOCK );
        }
    }
}
