<?php
/** Total cancellation rectifying invoices for cancelled WooCommerce orders. */
defined( 'ABSPATH' ) || exit;
final class SEO_Facturas_Cancellations {
    public static function table_name() { global $wpdb; return $wpdb->prefix . 'seo_factura_cancellation_rectifications'; }
    public static function install_schema() {
        global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $table = esc_sql( self::table_name() ); $collate = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT, original_id bigint(20) unsigned NOT NULL,
            order_id bigint(20) unsigned NOT NULL, document_number varchar(64) NOT NULL,
            issued_at datetime NOT NULL, status varchar(20) NOT NULL DEFAULT 'rendering', reason text NOT NULL,
            snapshot longtext NOT NULL, rendered_html longtext NULL, pdf_path text NULL,
            file_hash char(64) NULL, created_at datetime NOT NULL, PRIMARY KEY  (id),
            UNIQUE KEY original_id (original_id), UNIQUE KEY document_number (document_number), KEY order_id (order_id)
        ) {$collate};" );
    }
    public static function get( $id ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', self::table_name(), absint( $id ) ) ); }
    public static function for_original( $id ) { global $wpdb; return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE original_id = %d LIMIT 1', self::table_name(), absint( $id ) ) ); }
    private static function rollback_issue_transaction() {
        global $wpdb;
        $wpdb->query( 'ROLLBACK' );
        // reserve_number() may create the first sequence option. Invalidate its
        // per-option cache when that INSERT is rolled back, especially with a
        // persistent object cache, so the next attempt can reserve it cleanly.
        $type = SEO_Facturas_Documents::TYPE_RECTIFICATION;
        $series = SEO_Facturas_Settings::series_for_type( $type );
        $option_name = 'seo_facturas_seq_' . md5( $type . '|' . $series . '|' . wp_date( 'Y' ) );
        if ( function_exists( 'wp_cache_delete' ) ) {
            wp_cache_delete( $option_name, 'options' );
        }
    }
    private static function capable() { return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ); }
    public static function init() {
        add_action( 'admin_post_seo_facturas_cancel_invoice', array( __CLASS__, 'handle_issue' ) );
        add_action( 'admin_post_seo_facturas_cancel_download', array( __CLASS__, 'handle_pdf' ) );
        add_action( 'admin_post_seo_facturas_cancel_retry', array( __CLASS__, 'handle_retry' ) );
    }
    public static function render_action( $original ) {
        if ( ! $original || 'issued' !== (string) $original->status || SEO_Facturas_Documents::TYPE_INVOICE !== (string) $original->document_type || ! function_exists( 'wc_get_order' ) ) return '';
        $order = wc_get_order( absint( $original->order_id ) );
        if ( ! $order || ! in_array( (string) $order->get_status(), array( 'cancelled', 'trash' ), true ) ) return '';
        $html = '<details class="sf-cancellation-rectification"><summary>' . esc_html__( 'Anulación total por pedido cancelado', 'taxocommerce-facturacion' ) . '</summary>';
        $existing = self::for_original( $original->id );
        if ( $existing ) {
            $html .= '<p>' . esc_html( sprintf( __( 'Ya existe la rectificativa %s para esta factura.', 'taxocommerce-facturacion' ), $existing->document_number ) ) . '</p>';
            if ( 'issued' === (string) $existing->status ) {
                $url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_facturas_cancel_download&cancellation_document_id=' . absint( $existing->id ) ), 'sf_cancel_download_' . $existing->id );
                $html .= '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'PDF rectificativa', 'taxocommerce-facturacion' ) . '</a>';
            } else {
                $url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_facturas_cancel_retry&cancellation_document_id=' . absint( $existing->id ) ), 'sf_cancel_retry_' . $existing->id );
                $html .= '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Reintentar PDF', 'taxocommerce-facturacion' ) . '</a>';
            }
            return $html . '</details>';
        }
        $html .= '<p class="description">' . esc_html__( 'Emite un documento negativo independiente por el importe íntegro de la factura. No modifica la factura original ni crea reembolsos, cobros o movimientos de tesorería.', 'taxocommerce-facturacion' ) . '</p>';
        $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="seo_facturas_cancel_invoice"><input type="hidden" name="original_id" value="' . absint( $original->id ) . '">' . wp_nonce_field( 'sf_cancel_invoice_' . $original->id, '_wpnonce', true, false );
        $html .= '<p><label>' . esc_html__( 'Motivo', 'taxocommerce-facturacion' ) . '<textarea name="reason" rows="2" minlength="10" maxlength="1000" required>' . esc_textarea( 'Anulación total por cancelación del pedido WooCommerce #' . absint( $original->order_id ) ) . '</textarea></label></p>';
        $html .= '<p><label><input type="checkbox" name="confirmed" value="1" required> ' . esc_html__( 'Confirmo que procede la anulación fiscal total y que no existe una devolución ya rectificada.', 'taxocommerce-facturacion' ) . '</label></p><button class="button button-secondary" type="submit">' . esc_html__( 'Emitir rectificativa negativa total', 'taxocommerce-facturacion' ) . '</button></form>';
        return $html . '</details>';
    }
    public static function issue( $original_id, $reason ) {
        global $wpdb;
        if ( ! function_exists( 'wc_get_order' ) ) return new WP_Error( 'sf_cancel_wc', __( 'WooCommerce no está disponible.', 'taxocommerce-facturacion' ) );
        $original = SEO_Facturas_Documents::get( absint( $original_id ) ); $reason = trim( sanitize_textarea_field( (string) $reason ) );
        if ( ! $original || 'issued' !== (string) $original->status || SEO_Facturas_Documents::TYPE_INVOICE !== (string) $original->document_type || strlen( $reason ) < 10 || strlen( $reason ) > 1000 ) return new WP_Error( 'sf_cancel_original', __( 'Se requiere una factura emitida y un motivo detallado.', 'taxocommerce-facturacion' ) );
        $existing = self::for_original( $original->id ); if ( $existing ) return 'issued' === $existing->status ? $existing : self::retry_pdf( $existing );
        if ( SEO_Facturas_Rectifications::for_original( $original->id ) ) return new WP_Error( 'sf_cancel_substitution', __( 'La factura ya tiene una rectificación por sustitución; requiere revisión fiscal.', 'taxocommerce-facturacion' ) );
        $refund_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE original_id = %d AND status IN (%s,%s)', SEO_Facturas_Refunds::table_name(), absint( $original->id ), 'issued', 'rendering' ) );
        if ( $refund_count ) return new WP_Error( 'sf_cancel_refunds', __( 'La factura ya tiene rectificativas por devolución; no se puede anular también por esta vía.', 'taxocommerce-facturacion' ) );
        $order = wc_get_order( absint( $original->order_id ) );
        if ( ! $order || ! in_array( (string) $order->get_status(), array( 'cancelled', 'trash' ), true ) ) return new WP_Error( 'sf_cancel_status', __( 'El pedido debe estar cancelado para emitir esta rectificativa.', 'taxocommerce-facturacion' ) );

        $source = SEO_Facturas_Documents::decode_snapshot( $original );
        if ( ! is_array( $source ) || absint( $source['order']['id'] ?? 0 ) !== absint( $original->order_id ) || (string) ( $source['document']['number'] ?? '' ) !== (string) $original->document_number || ! isset( $source['totals']['base_total'], $source['totals']['total_tax'], $source['totals']['total'] ) ) return new WP_Error( 'sf_cancel_snapshot', __( 'No se puede verificar la instantánea fiscal original.', 'taxocommerce-facturacion' ) );
        $base = round( (float) $source['totals']['base_total'], 2 ); $tax = round( (float) $source['totals']['total_tax'], 2 ); $total = round( (float) $source['totals']['total'], 2 );
        if ( $base <= 0 || $tax < 0 || $total <= 0 || abs( $base + $tax - $total ) > 0.02 ) return new WP_Error( 'sf_cancel_amounts', __( 'Los importes originales no son coherentes.', 'taxocommerce-facturacion' ) );
        // Un reembolso económico preexistente puede coexistir con la anulación fiscal,
        // pero solo si WooCommerce acredita que fue devuelto el total de la factura.
        $refunded = method_exists( $order, 'get_total_refunded' ) ? round( abs( (float) $order->get_total_refunded() ), 2 ) : 0.0;
        if ( $refunded > 0 && abs( $refunded - $total ) > 0.02 ) {
            return new WP_Error( 'sf_cancel_partial_refund', __( 'El pedido tiene un reembolso parcial. No se puede anular fiscalmente el total de la factura hasta resolver las devoluciones parciales.', 'taxocommerce-facturacion' ) );
        }
        // Reconstruir el reverso con todas las líneas congeladas en la factura:
        // productos, transporte y cargos. Los descuentos ya están reflejados en
        // los importes netos de producto del snapshot y no se vuelven a restar.
        $lines = array(); $line_base_total = 0.0; $line_tax_total = 0.0;
        $append_line = static function ( $name, $sku, $quantity, $line_base, $line_tax ) use ( &$lines, &$line_base_total, &$line_tax_total ) {
            $line_base = round( (float) $line_base, 2 ); $line_tax = round( (float) $line_tax, 2 );
            $quantity = max( 0.0001, (float) $quantity );
            $line_base_total += $line_base; $line_tax_total += $line_tax;
            $lines[] = array( 'name' => (string) $name, 'sku' => (string) $sku, 'quantity' => $quantity, 'base' => -$line_base, 'tax' => -$line_tax, 'gross' => -round( $line_base + $line_tax, 2 ), 'unit_net' => -round( $line_base / $quantity, 4 ) );
        };
        foreach ( (array) ( $source['items'] ?? array() ) as $item ) {
            $append_line( (string) ( $item['name'] ?? '' ), (string) ( $item['sku'] ?? '' ), (float) ( $item['quantity'] ?? 1 ), (float) ( $item['total'] ?? 0 ), (float) ( $item['total_tax'] ?? 0 ) );
        }
        $shipping_lines = (array) ( $source['shipping_lines'] ?? array() );
        if ( $shipping_lines ) {
            foreach ( $shipping_lines as $shipping_line ) {
                $append_line( __( 'Transport', 'taxocommerce-facturacion' ) . ': ' . (string) ( $shipping_line['name'] ?? '' ), '', 1, (float) ( $shipping_line['total'] ?? 0 ), (float) ( $shipping_line['total_tax'] ?? 0 ) );
            }
        } elseif ( abs( (float) ( $source['totals']['shipping_total'] ?? 0 ) ) > 0.0001 ) {
            $shipping_tax = 0.0;
            foreach ( (array) ( $source['tax_lines'] ?? array() ) as $tax_line ) {
                $shipping_tax += (float) ( $tax_line['shipping_tax_total'] ?? 0 );
            }
            $append_line( __( 'Transport', 'taxocommerce-facturacion' ), '', 1, (float) $source['totals']['shipping_total'], $shipping_tax );
        }
        $fee_lines = (array) ( $source['fee_lines'] ?? array() );
        if ( $fee_lines ) {
            foreach ( $fee_lines as $fee_line ) {
                $append_line( (string) ( $fee_line['name'] ?? __( 'Additional charge', 'taxocommerce-facturacion' ) ), '', 1, (float) ( $fee_line['total'] ?? 0 ), (float) ( $fee_line['total_tax'] ?? 0 ) );
            }
        } elseif ( abs( (float) ( $source['totals']['fee_total'] ?? 0 ) ) > 0.0001 ) {
            $append_line( __( 'Additional charges', 'taxocommerce-facturacion' ), '', 1, (float) $source['totals']['fee_total'], 0 );
        }
        // Los snapshots históricos pueden no contener todas las líneas auxiliares.
        // Se conserva siempre la cifra fiscal emitida y se hace visible cualquier diferencia.
        $base_adjustment = round( $base - $line_base_total, 2 );
        $tax_adjustment = round( $tax - $line_tax_total, 2 );
        if ( abs( $base_adjustment ) >= 0.01 || abs( $tax_adjustment ) >= 0.01 ) {
            $append_line( __( 'Original invoice breakdown reconciliation', 'taxocommerce-facturacion' ), '', 1, $base_adjustment, $tax_adjustment );
        }
        if ( ! $lines || abs( round( $line_base_total, 2 ) - $base ) > 0.001 || abs( round( $line_tax_total, 2 ) - $tax ) > 0.001 ) {
            return new WP_Error( 'sf_cancel_item_totals', __( 'No se ha podido reconstruir el desglose negativo de base e IVA de la factura original.', 'taxocommerce-facturacion' ) );
        }
        // Serializar anulaciones concurrentes sobre la factura original. La reserva de
        // numeración, la inserción del documento y los cambios de secuencia quedan en
        // la misma transacción: un fallo previo al COMMIT no consume un número.
        // El contador se bloquea primero para que las emisiones simultáneas esperen.
        SEO_Facturas_Documents::ensure_sequence( SEO_Facturas_Documents::TYPE_RECTIFICATION );
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'sf_cancel_transaction', __( 'No se pudo iniciar la emisión de la rectificativa.', 'taxocommerce-facturacion' ) );
        }
        if ( ! SEO_Facturas_Documents::lock_sequence( SEO_Facturas_Documents::TYPE_RECTIFICATION ) ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_cancel_transaction', __( 'No se pudo iniciar la emisión de la rectificativa.', 'taxocommerce-facturacion' ) );
        }
        $locked = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', SEO_Facturas_Documents::table_name(), absint( $original->id ) ) );
        $existing = self::for_original( $original->id );
        $substitution = SEO_Facturas_Rectifications::for_original( $original->id );
        $refund_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE original_id = %d AND status IN (%s,%s,%s)', SEO_Facturas_Refunds::table_name(), absint( $original->id ), 'draft', 'issued', 'rendering' ) );
        if ( ! $locked || $existing || $substitution || $refund_count ) {
            self::rollback_issue_transaction();
            if ( $existing ) {
                return 'issued' === (string) $existing->status ? $existing : self::retry_pdf( $existing );
            }
            if ( $substitution ) {
                return new WP_Error( 'sf_cancel_substitution', __( 'La factura ya tiene una rectificación por sustitución; requiere revisión fiscal.', 'taxocommerce-facturacion' ) );
            }
            if ( $refund_count ) {
                return new WP_Error( 'sf_cancel_refunds', __( 'La factura ya tiene rectificativas por devolución; no se puede anular también por esta vía.', 'taxocommerce-facturacion' ) );
            }
            return new WP_Error( 'sf_cancel_lock', __( 'No se pudo bloquear la factura original para emitir la rectificativa.', 'taxocommerce-facturacion' ) );
        }
        $reserved = SEO_Facturas_Documents::reserve_number( SEO_Facturas_Documents::TYPE_RECTIFICATION );
        if ( is_wp_error( $reserved ) ) {
            self::rollback_issue_transaction();
            return $reserved;
        }
        $snapshot = $source;
        $snapshot['document']['type'] = SEO_Facturas_Documents::TYPE_RECTIFICATION;
        $snapshot['document']['title'] = __( 'RECTIFYING INVOICE — TOTAL CANCELLATION', 'taxocommerce-facturacion' );
        $snapshot['document']['number'] = $reserved['number'];
        $snapshot['document']['issued_at'] = $reserved['issued_at'];
        $snapshot['rectification'] = array( 'method' => 'cancellation', 'original_number' => (string) $original->document_number, 'original_issued_at' => (string) $original->issued_at, 'reason' => $reason, 'order_id' => absint( $original->order_id ), 'old_base' => $base, 'old_tax' => $tax, 'old_total' => $total, 'delta_total' => -$total );
        $snapshot['totals']['base_total'] = -$base;
        $snapshot['totals']['total_tax'] = -$tax;
        $snapshot['totals']['total'] = -$total;
        $snapshot['rectification_items'] = $lines;
        $html = SEO_Facturas_PDF::render_html( $snapshot );
        if ( is_wp_error( $html ) ) {
            self::rollback_issue_transaction();
            return $html;
        }
        $saved = $wpdb->insert( self::table_name(), array( 'original_id' => absint( $original->id ), 'order_id' => absint( $original->order_id ), 'document_number' => $reserved['number'], 'issued_at' => $reserved['issued_at'], 'status' => 'rendering', 'reason' => $reason, 'snapshot' => wp_json_encode( $snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'rendered_html' => $html, 'created_at' => current_time( 'mysql' ) ), array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
        if ( ! $saved ) {
            self::rollback_issue_transaction();
            $existing = self::for_original( $original->id );
            return $existing ? $existing : new WP_Error( 'sf_cancel_save', __( 'No se pudo guardar la rectificativa.', 'taxocommerce-facturacion' ) );
        }
        $document_id = (int) $wpdb->insert_id;
        if ( false === $wpdb->query( 'COMMIT' ) ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_cancel_commit', __( 'No se pudo confirmar la emisión de la rectificativa.', 'taxocommerce-facturacion' ) );
        }
        return self::retry_pdf( self::get( $document_id ) );
    }
    public static function retry_pdf( $doc ) {
        global $wpdb; if ( ! $doc || ! in_array( (string) $doc->status, array( 'rendering', 'issued' ), true ) ) return new WP_Error( 'sf_cancel_state', __( 'Documento de anulación no válido.', 'taxocommerce-facturacion' ) );
        if ( 'issued' === (string) $doc->status ) return $doc;
        $pdf = SEO_Facturas_PDF::create_pdf( $doc->id, $doc->document_number, $doc->issued_at, $doc->rendered_html ); if ( is_wp_error( $pdf ) ) return $pdf;
        $ok = $wpdb->update( self::table_name(), array( 'status' => 'issued', 'pdf_path' => $pdf['path'], 'file_hash' => $pdf['hash'] ), array( 'id' => absint( $doc->id ), 'status' => 'rendering' ), array( '%s', '%s', '%s' ), array( '%d', '%s' ) );
        if ( 1 !== $ok ) return new WP_Error( 'sf_cancel_pdf', __( 'No se pudo finalizar el PDF de anulación.', 'taxocommerce-facturacion' ) );
        $issued = self::get( $doc->id ); do_action( 'taxocommerce_billing_cancellation_rectification_issued', absint( $issued->order_id ), $issued ); return $issued;
    }
    public static function handle_issue() {
        if ( ! self::capable() ) wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-facturacion' ) );
        $id = isset( $_POST['original_id'] ) ? absint( wp_unslash( $_POST['original_id'] ) ) : 0; check_admin_referer( 'sf_cancel_invoice_' . $id );
        $reason = isset( $_POST['reason'] ) ? wp_unslash( $_POST['reason'] ) : '';
        if ( empty( $_POST['confirmed'] ) ) self::redirect( array( 'sf_error' => __( 'Debes confirmar la anulación total.', 'taxocommerce-facturacion' ) ) );
        $result = self::issue( $id, $reason ); self::redirect( is_wp_error( $result ) ? array( 'sf_error' => $result->get_error_message() ) : array( 'sf_notice' => 'cancellation_rectification_issued' ) );
    }
    public static function handle_pdf() {
        if ( ! self::capable() ) wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-facturacion' ) );
        $id = isset( $_GET['cancellation_document_id'] ) ? absint( wp_unslash( $_GET['cancellation_document_id'] ) ) : 0; check_admin_referer( 'sf_cancel_download_' . $id ); $doc = self::get( $id );
        if ( ! $doc || 'issued' !== (string) $doc->status || empty( $doc->pdf_path ) || ! is_readable( $doc->pdf_path ) || ! hash_equals( (string) $doc->file_hash, (string) hash_file( 'sha256', $doc->pdf_path ) ) ) wp_die( esc_html__( 'El PDF no está disponible o no es válido.', 'taxocommerce-facturacion' ) );
        nocache_headers(); header( 'Content-Type: application/pdf' ); header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $doc->document_number ) . '.pdf"' ); readfile( $doc->pdf_path ); exit;
    }
    public static function handle_retry() {
        if ( ! self::capable() ) wp_die( esc_html__( 'Acceso denegado.', 'taxocommerce-facturacion' ) );
        $id = isset( $_GET['cancellation_document_id'] ) ? absint( wp_unslash( $_GET['cancellation_document_id'] ) ) : 0; check_admin_referer( 'sf_cancel_retry_' . $id );
        $result = self::retry_pdf( self::get( $id ) ); self::redirect( is_wp_error( $result ) ? array( 'sf_error' => $result->get_error_message() ) : array( 'sf_notice' => 'cancellation_rectification_issued' ) );
    }
    private static function redirect( $args ) { wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=taxocommerce-facturacion&tab=documents' ) ) ); exit; }
}
SEO_Facturas_Cancellations::init();
