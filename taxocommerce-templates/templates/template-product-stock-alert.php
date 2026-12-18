<?php
/**
 * Disponibilidad del proveedor + formulario ligero de aviso de reposicion.
 *
 * Este archivo es autocontenido para poder reutilizar la misma logica en las
 * variantes desktop y mobile de la ficha de producto.
 */

defined('ABSPATH') || exit;

require_once dirname(__DIR__) . '/includes/supplier-stock-state.php';

/** Published product bodies are reusable on any WooCommerce store. */
if (!function_exists('taxocommerce_templates_stock_alert_published_product')) {
    function taxocommerce_templates_stock_alert_published_product()
    {
        return class_exists('TCT_Body_Publication', false)
            && TCT_Body_Publication::product_route($GLOBALS['tct_template_route'] ?? '')
            && basename(TCT_Body_Publication::template_path()) === ($GLOBALS['tct_template_file'] ?? '');
    }
}

if (!function_exists('taxocommerce_templates_stock_alert_consent_text')) {
    function taxocommerce_templates_stock_alert_consent_text()
    {
        if (taxocommerce_templates_stock_alert_published_product()) {
            /* translators: %s: site name. */
            return sprintf(__('Quiero recibir además ofertas, novedades y recomendaciones de productos de %s por email o WhatsApp, según el dato de contacto facilitado. Puedo retirar mi consentimiento en cualquier momento.', 'taxocommerce-templates'), get_bloginfo('name'));
        }
        // Keep the historical notice for unmodified commercial PHP templates.
        return 'Quiero recibir además ofertas, novedades y recomendaciones de productos de Distribuidor de Herramientas por email o WhatsApp, según el dato de contacto facilitado. Puedo retirar mi consentimiento en cualquier momento.';
    }
}

if (!function_exists('dht_stock_alert_feedback')) {
    function dht_stock_alert_feedback($type = '', $message = '')
    {
        static $feedback = null;

        if ($type !== '' || $message !== '') {
            $feedback = array(
                'type' => (string) $type,
                'message' => (string) $message,
            );
        }

        if ($feedback !== null) {
            return $feedback;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation/filter parameter; writes use separate nonce-protected handlers.
        if (isset($_GET['stock_alert']) && is_string($_GET['stock_alert']) && sanitize_key(wp_unslash($_GET['stock_alert'])) === 'sent') {
            return array(
                'type' => 'success',
                'message' => 'Solicitud recibida. Te contactaremos cuando tengamos novedades sobre este producto.',
            );
        }

        return null;
    }
}

if (!function_exists('dht_handle_stock_alert_request')) {
    function dht_handle_stock_alert_request()
    {
        $request_method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ('POST' !== $request_method || empty($_POST['dht_stock_alert_submit'])) {
            return;
        }

        $product_id = isset($_POST['dht_stock_alert_product_id'])
            ? absint($_POST['dht_stock_alert_product_id'])
            : 0;

        $current_product_id = absint(get_queried_object_id());
        $nonce = isset($_POST['dht_stock_alert_nonce'])
            ? sanitize_text_field(wp_unslash($_POST['dht_stock_alert_nonce']))
            : '';

        if ($product_id < 1 || $product_id !== $current_product_id || !wp_verify_nonce($nonce, 'dht_stock_alert_' . $product_id)) {
            dht_stock_alert_feedback('error', 'No hemos podido validar la solicitud. Recarga la página e inténtalo de nuevo.');
            return;
        }

        $supplier_stock = dht_supplier_product_stock_state($product_id);
        if (empty($supplier_stock['is_out_of_stock'])) {
            dht_stock_alert_feedback('error', 'Este producto ya no figura como fuera de stock. Recarga la página para ver su disponibilidad actual.');
            return;
        }

        // Honeypot: un valor o tipo inesperado se rechaza sin convertir arrays a texto.
        if (isset($_POST['dht_stock_alert_website']) && !is_scalar($_POST['dht_stock_alert_website'])) {
            return;
        }
        $website = isset($_POST['dht_stock_alert_website'])
            ? trim(sanitize_text_field(wp_unslash((string) $_POST['dht_stock_alert_website'])))
            : '';
        if ($website !== '') {
            return;
        }

        $contact = isset($_POST['dht_stock_alert_contact'])
            ? sanitize_text_field(wp_unslash($_POST['dht_stock_alert_contact']))
            : '';

        $email = is_email($contact);
        $phone_digits = preg_replace('/\D+/', '', $contact);
        $is_phone = !$email && strlen($phone_digits) >= 9 && strlen($phone_digits) <= 15;

        if (!$email && !$is_phone) {
            dht_stock_alert_feedback('error', 'Introduce un correo electrónico válido o un teléfono válido para poder avisarte.');
            return;
        }

        $marketing_consent = !empty($_POST['dht_marketing_consent']);
        $product_name = get_the_title($product_id);
        $product_url = get_permalink($product_id);
        $channel = $email ? 'Correo electrónico' : 'Teléfono / WhatsApp';
        $requested_at = current_time('mysql');

        $marketing_text = taxocommerce_templates_stock_alert_consent_text();

        $subject = sprintf('[Aviso de stock] %s', $product_name ?: ('Producto #' . $product_id));
        $body = implode("\n", array(
            'Nueva solicitud de aviso de disponibilidad.',
            '',
            'Producto: ' . ($product_name ?: ('#' . $product_id)),
            'ID producto: ' . $product_id,
            'URL: ' . $product_url,
            'Contacto: ' . $contact,
            'Canal: ' . $channel,
            'Fecha: ' . $requested_at,
            '',
            'Consentimiento comercial adicional: ' . ($marketing_consent ? 'SI' : 'NO'),
            'Texto mostrado: ' . $marketing_text,
        ));

        $headers = array('Content-Type: text/plain; charset=UTF-8');
        if ($email) {
            $headers[] = 'Reply-To: ' . $email;
        }

        $recipient = taxocommerce_templates_stock_alert_published_product()
            ? apply_filters('taxocommerce_templates_stock_alert_recipient', get_option('admin_email'), $product_id)
            : 'servicioacliente@distribuidordeherramientas.es';
        $sent = is_string($recipient) && is_email($recipient) && wp_mail($recipient, $subject, $body, $headers);

        /**
         * Permite conectar posteriormente CRM/newsletter sin cambiar la plantilla.
         */
        do_action('dht_stock_alert_submitted', array(
            'product_id' => $product_id,
            'product_name' => $product_name,
            'product_url' => $product_url,
            'contact' => $contact,
            'channel' => $channel,
            'marketing_consent' => $marketing_consent,
            'marketing_consent_text' => $marketing_text,
            'requested_at' => $requested_at,
            'mail_sent' => (bool) $sent,
        ));

        if (!$sent) {
            dht_stock_alert_feedback('error', 'No hemos podido enviar la solicitud. Puedes contactarnos directamente por teléfono o correo.');
            return;
        }

        $redirect_url = add_query_arg('stock_alert', 'sent', $product_url);
        $redirect_url .= '#dh-product-purchase';
        wp_safe_redirect($redirect_url);
        exit;
    }
}

if (!function_exists('dht_render_stock_alert_form')) {
    function dht_render_stock_alert_form($product_id)
    {
        $product_id = absint($product_id);
        $feedback = dht_stock_alert_feedback();
        $privacy_url = function_exists('get_privacy_policy_url') ? get_privacy_policy_url() : '';
        ?>
        <div class="dh-supplier-stock-alert">
          <p class="stock out-of-stock dh-supplier-out-of-stock">Fuera de stock</p>
          <p class="dh-stock-alert-intro">¿Quieres que te avisemos cuando vuelva a estar disponible?</p>

          <?php if (is_array($feedback) && !empty($feedback['message'])) : ?>
            <div class="dh-stock-alert-feedback dh-stock-alert-feedback--<?php echo esc_attr($feedback['type']); ?>" role="status">
              <?php echo esc_html($feedback['message']); ?>
            </div>
          <?php endif; ?>

          <form class="dh-stock-alert-form" method="post" action="<?php echo esc_url(get_permalink($product_id)); ?>">
            <?php wp_nonce_field('dht_stock_alert_' . $product_id, 'dht_stock_alert_nonce'); ?>
            <input type="hidden" name="dht_stock_alert_product_id" value="<?php echo esc_attr($product_id); ?>">

            <div class="dh-stock-alert-honeypot" aria-hidden="true">
              <label>Web <input type="text" name="dht_stock_alert_website" value="" tabindex="-1" autocomplete="off"></label>
            </div>

            <label class="dh-stock-alert-field">
              <span>Correo electrónico o teléfono (WhatsApp)</span>
              <input
                type="text"
                name="dht_stock_alert_contact"
                value=""
                placeholder="tu@email.com o 600 000 000"
                required
                autocomplete="off"
              >
            </label>

            <p class="dh-stock-alert-privacy">
              Usaremos el dato facilitado para avisarte sobre la disponibilidad de este producto o proponerte una alternativa similar relacionada con tu solicitud.
              <?php if ($privacy_url) : ?>
                <a href="<?php echo esc_url($privacy_url); ?>" target="_blank" rel="noopener">Política de privacidad</a>.
              <?php endif; ?>
            </p>

            <label class="dh-stock-alert-consent">
              <input type="checkbox" name="dht_marketing_consent" value="1">
              <span><?php echo esc_html(taxocommerce_templates_stock_alert_consent_text()); ?></span>
            </label>
            <p class="dh-stock-alert-optional">Esta casilla es opcional y no es necesaria para recibir el aviso de stock.</p>

            <button type="submit" name="dht_stock_alert_submit" value="1" class="button alt dh-stock-alert-submit">
              Infórmame cuando haya stock
            </button>
          </form>
        </div>
        <?php
    }
}

dht_handle_stock_alert_request();

