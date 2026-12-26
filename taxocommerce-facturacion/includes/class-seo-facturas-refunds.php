<?php
/**
 * Refund rectifying invoices linked to immutable WooCommerce refunds.
 *
 * @package TaxoCommerce_Facturacion
 */
defined( 'ABSPATH' ) || exit;

final class SEO_Facturas_Refunds {
    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . 'seo_factura_refund_rectifications';
    }

    public static function install_schema() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = esc_sql( self::table_name() );
        $collate = $wpdb->get_charset_collate();
        dbDelta( "CREATE TABLE {$table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            refund_id bigint(20) unsigned NOT NULL,
            original_id bigint(20) unsigned NOT NULL,
            order_id bigint(20) unsigned NOT NULL,
            document_number varchar(64) NULL,
            issued_at datetime NULL,
            status varchar(20) NOT NULL DEFAULT 'rendering',
            reason text NOT NULL,
            snapshot longtext NOT NULL,
            rendered_html longtext NULL,
            pdf_path text NULL,
            file_hash char(64) NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY refund_id (refund_id),
            UNIQUE KEY document_number (document_number),
            KEY original_id (original_id),
            KEY order_id (order_id)
        ) {$collate};" );
    }

    public static function get( $id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the immutable refund document.
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', self::table_name(), absint( $id ) ) );
    }

    public static function for_refund( $refund_id ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Unique WooCommerce refund lookup.
        return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE refund_id = %d LIMIT 1', self::table_name(), absint( $refund_id ) ) );
    }

    public static function all_recent( $limit = 100 ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded fiscal register.
        return (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT * FROM %i ORDER BY id DESC LIMIT %d', self::table_name(), min( 100, max( 1, absint( $limit ) ) )
        ) );
    }

    /**
     * A total cancellation already reverses the whole original invoice, so no
     * refund rectification may be added on top of it.
     */
    private static function is_cancelled( $original_id ) {
        return class_exists( 'SEO_Facturas_Cancellations', false ) &&
            (bool) SEO_Facturas_Cancellations::for_original( absint( $original_id ) );
    }

    private static function cancelled_error() {
        return new WP_Error( 'sf_refund_cancelled_invoice', __( 'This invoice already has a total cancellation rectification. The refund cannot be rectified again.', 'taxocommerce-facturacion' ) );
    }

    /**
     * Undo a failed issue, including the sequence increment made by reserve_number().
     */
    private static function rollback_issue_transaction() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the reserved fiscal number.
        $wpdb->query( 'ROLLBACK' );
        // The first number of a series is an INSERT through add_option(): drop its
        // cached value so a persistent object cache does not outlive the rollback.
        $type = SEO_Facturas_Documents::TYPE_RECTIFICATION;
        $series = SEO_Facturas_Settings::series_for_type( $type );
        wp_cache_delete( 'seo_facturas_seq_' . md5( $type . '|' . $series . '|' . wp_date( 'Y' ) ), 'options' );
    }

    private static function capable() {
        return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
    }

    public static function init() {
        add_action( 'admin_post_seo_facturas_refund_rectify', array( __CLASS__, 'handle_issue' ) );
        add_action( 'admin_post_seo_facturas_refund_validate', array( __CLASS__, 'handle_validate' ) );
        add_action( 'admin_post_seo_facturas_refund_download', array( __CLASS__, 'handle_pdf' ) );
        add_action( 'admin_post_seo_facturas_refund_retry', array( __CLASS__, 'handle_retry' ) );
        add_action( 'woocommerce_order_refunded', array( __CLASS__, 'on_order_refunded' ), 20, 2 );
    }

    /**
     * Show each WooCommerce refund independently; never create a refund here.
     */
    public static function render_action( $original ) {
        if ( ! $original || 'issued' !== (string) $original->status ||
            SEO_Facturas_Documents::TYPE_INVOICE !== (string) $original->document_type ||
            ! function_exists( 'wc_get_order' ) ) {
            return '';
        }
        if ( self::is_cancelled( $original->id ) ) {
            return '';
        }
        $order = wc_get_order( absint( $original->order_id ) );
        if ( ! $order || ! method_exists( $order, 'get_refunds' ) ) {
            return '';
        }
        // WooCommerce versions/storage engines may expose refund IDs or refund objects.
        // Resolve both forms through the CRUD API and verify the parent order.
        $refunds = $order->get_refunds();
        $refunds = is_array( $refunds ) ? $refunds : (array) $refunds;
        $available = array();
        $refund_count = 0;
        $processed_count = 0;
        foreach ( $refunds as $refund_entry ) {
            $refund = $refund_entry;
            if ( ! $refund instanceof WC_Order_Refund ) {
                $refund_id = is_object( $refund_entry ) && method_exists( $refund_entry, 'get_id' )
                    ? absint( $refund_entry->get_id() ) : absint( $refund_entry );
                $refund = $refund_id ? wc_get_order( $refund_id ) : false;
            }
            if ( ! $refund instanceof WC_Order_Refund ||
                absint( $refund->get_parent_id() ) !== absint( $order->get_id() ) ) {
                continue;
            }
            $refund_count++;
            if ( self::for_refund( $refund->get_id() ) ) {
                $processed_count++;
                continue;
            }
            $amount = round( abs( (float) $refund->get_amount() ), 2 );
            if ( $amount > 0 ) {
                $available[] = array( 'refund' => $refund, 'amount' => $amount );
            }
        }
        $total_refunded = method_exists( $order, 'get_total_refunded' )
            ? round( abs( (float) $order->get_total_refunded() ), 2 ) : 0.0;
        $html = '<details class="sf-refund-rectification-form"><summary>' .
            esc_html__( 'Returns and WooCommerce refunds', 'taxocommerce-facturacion' ) . '</summary>';
        $html .= '<p class="description">' .
            esc_html__( 'Each verified WooCommerce refund automatically creates a negative rectifying invoice draft. Review and validate the draft before fiscal issue; partial and successive refunds are supported.', 'taxocommerce-facturacion' ) .
            '</p>';
        if ( ! $available ) {
            if ( $total_refunded > 0 && 0 === $refund_count ) {
                $html .= '<div class="notice notice-warning inline"><p>' .
                    esc_html( sprintf(
                        /* translators: %s: total refunded amount reported by WooCommerce. */
                        __( 'WooCommerce reports %s refunded, but no individual refund record was found for this order. No negative invoice can be issued until the refund record is available and verified.', 'taxocommerce-facturacion' ),
                        function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $total_refunded, array( 'currency' => $order->get_currency() ) ) ) : number_format_i18n( $total_refunded, 2 )
                    ) ) . '</p></div>';
            } elseif ( $refund_count > 0 ) {
                $html .= '<p class="description">' . esc_html( sprintf(
                    /* translators: %d: number of refund records already processed. */
                    __( 'All %d WooCommerce refund record(s) for this order have already been processed.', 'taxocommerce-facturacion' ),
                    $processed_count
                ) ) . '</p>';
            } else {
                $html .= '<p class="description">' . esc_html__( 'WooCommerce has no individual refund records available for this order yet.', 'taxocommerce-facturacion' ) . '</p>';
            }
            return $html . '</details>';
        }
        foreach ( $available as $item ) {
            $refund = $item['refund'];
            $refund_id = absint( $refund->get_id() );
            $refund_date = $refund->get_date_created();
            $label = sprintf(
                /* translators: 1: refund ID, 2: amount, 3: refund date. */
                __( 'Refund #%1$d — %2$s — %3$s', 'taxocommerce-facturacion' ),
                $refund_id,
                function_exists( 'wc_price' ) ? wp_strip_all_tags( wc_price( $item['amount'], array( 'currency' => $order->get_currency() ) ) ) : number_format_i18n( $item['amount'], 2 ),
                $refund_date ? $refund_date->date( 'Y-m-d H:i' ) : ''
            );
            $html .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:10px 0;padding:10px;border:1px solid #ddd">';
            $html .= '<input type="hidden" name="action" value="seo_facturas_refund_rectify">';
            $html .= '<input type="hidden" name="original_id" value="' . esc_attr( (string) absint( $original->id ) ) . '">';
            $html .= '<input type="hidden" name="refund_id" value="' . esc_attr( (string) $refund_id ) . '">';
            $html .= wp_nonce_field( 'sf_refund_rectify_' . $original->id . '_' . $refund_id, '_wpnonce', true, false );
            $html .= '<p><strong>' . esc_html( $label ) . '</strong></p>';
            $html .= '<p><label>' . esc_html__( 'Reason', 'taxocommerce-facturacion' ) .
                ' <textarea name="reason" rows="2" minlength="10" maxlength="1000" required>' .
                esc_textarea( (string) $refund->get_reason() ) . '</textarea></label></p>';
            $html .= '<p><label><input type="checkbox" name="confirmed" value="1" required> ' .
                esc_html__( 'I confirm this is a real WooCommerce refund. The rectifying invoice will remain a draft until reviewed.', 'taxocommerce-facturacion' ) .
                '</label></p>';
            $html .= '<button type="submit" class="button button-secondary">' .
                esc_html__( 'Create rectifying invoice draft', 'taxocommerce-facturacion' ) . '</button></form>';
        }
        return $html . '</details>';
    }

    public static function issue( $original_id, $refund_id, $reason ) {
        global $wpdb;
        if ( ! function_exists( 'wc_get_order' ) ) {
            return new WP_Error( 'sf_refund_woocommerce', __( 'WooCommerce is unavailable.', 'taxocommerce-facturacion' ) );
        }
        $original = SEO_Facturas_Documents::get( absint( $original_id ) );
        $reason = trim( sanitize_textarea_field( (string) $reason ) );
        if ( ! $original || 'issued' !== (string) $original->status ||
            SEO_Facturas_Documents::TYPE_INVOICE !== (string) $original->document_type ||
            strlen( $reason ) < 10 || strlen( $reason ) > 1000 ) {
            return new WP_Error( 'sf_refund_original', __( 'An issued original invoice and a detailed reason are required.', 'taxocommerce-facturacion' ) );
        }
        $existing = self::for_refund( $refund_id );
        if ( $existing ) {
            if ( absint( $existing->original_id ) !== absint( $original->id ) ) {
                return new WP_Error( 'sf_refund_already_linked', __( 'This WooCommerce refund is already linked to a different original invoice.', 'taxocommerce-facturacion' ) );
            }
            return $existing;
        }
        if ( self::is_cancelled( $original->id ) ) {
            return self::cancelled_error();
        }
        // A previous substitution changes the fiscal baseline. Do not guess
        // how to combine it with a later commercial return.
        if ( class_exists( 'SEO_Facturas_Rectifications', false ) &&
            SEO_Facturas_Rectifications::for_original( $original->id ) ) {
            return new WP_Error( 'sf_refund_prior_rectification', __( 'This invoice already has a substitution rectification. The return needs a manual fiscal review before issuing another rectifying document.', 'taxocommerce-facturacion' ) );
        }
        $order = wc_get_order( absint( $original->order_id ) );
        $refund = wc_get_order( absint( $refund_id ) );
        if ( ! $order || ! $refund instanceof WC_Order_Refund ||
            absint( $refund->get_parent_id() ) !== absint( $order->get_id() ) ) {
            return new WP_Error( 'sf_refund_mismatch', __( 'The selected WooCommerce refund does not belong to the invoiced order.', 'taxocommerce-facturacion' ) );
        }
        $amount = round( abs( (float) $refund->get_amount() ), 2 );
        $tax = round( abs( (float) $refund->get_total_tax() ), 2 );
        $base = round( $amount - $tax, 2 );
        if ( ! is_finite( $amount ) || ! is_finite( $tax ) || $amount <= 0 || $tax < 0 ||
            $base < 0 || abs( $base + $tax - $amount ) > 0.02 ) {
            return new WP_Error( 'sf_refund_amount', __( 'The refund has no verifiable positive amount and tax breakdown.', 'taxocommerce-facturacion' ) );
        }
        $original_snapshot = SEO_Facturas_Documents::decode_snapshot( $original );
        if ( ! is_array( $original_snapshot ) || ! isset( $original_snapshot['totals'], $original_snapshot['order'], $original_snapshot['seller'], $original_snapshot['billing'] ) ||
            absint( $original_snapshot['order']['id'] ?? 0 ) !== absint( $original->order_id ) ||
            (string) ( $original_snapshot['document']['number'] ?? '' ) !== (string) $original->document_number ) {
            return new WP_Error( 'sf_refund_snapshot', __( 'The original invoice snapshot cannot be verified.', 'taxocommerce-facturacion' ) );
        }
        if ( (string) ( $original_snapshot['order']['currency'] ?? '' ) !== (string) $order->get_currency() ) {
            return new WP_Error( 'sf_refund_currency', __( 'The WooCommerce order currency does not match the original invoice.', 'taxocommerce-facturacion' ) );
        }
        $original_total = round( (float) ( $original_snapshot['totals']['total'] ?? 0 ), 2 );
        $original_tax = round( (float) ( $original_snapshot['totals']['total_tax'] ?? 0 ), 2 );
        $original_base = round( (float) ( $original_snapshot['totals']['base_total'] ?? 0 ), 2 );
        $original_tax_lines = (array) ( $original_snapshot['tax_lines'] ?? array() );
        $rate = isset( $original_tax_lines[0]['rate_percent'] ) && is_numeric( $original_tax_lines[0]['rate_percent'] )
            ? (float) $original_tax_lines[0]['rate_percent'] : null;
        $expected_tax = null === $rate ? null : round( $base * $rate / 100, 2 );
        if ( count( $original_tax_lines ) > 1 || $amount > $original_total + 0.02 ||
            $base > $original_base + 0.02 || $tax > $original_tax + 0.02 ||
            ( $original_tax > 0.02 && ( 1 !== count( $original_tax_lines ) || null === $rate || $tax <= 0.001 ) ) ||
            ( null !== $expected_tax && abs( $expected_tax - $tax ) > 0.05 ) ) {
            return new WP_Error( 'sf_refund_tax_review', __( 'The refund exceeds the original invoice or has no usable VAT breakdown. Review it manually; no document was issued.', 'taxocommerce-facturacion' ) );
        }
        $refund_items = self::refund_line_items( $refund );
        if ( is_wp_error( $refund_items ) ) {
            return $refund_items;
        }
        if ( ! $refund_items['lines'] ||
            abs( $refund_items['base'] - $base ) > 0.02 ||
            abs( $refund_items['tax'] - $tax ) > 0.02 ) {
            return new WP_Error( 'sf_refund_lines_mismatch', __( 'The WooCommerce refund line items do not reconcile with its total and VAT. No rectifying invoice was issued; review the refund manually.', 'taxocommerce-facturacion' ) );
        }
        foreach ( $refund_items['lines'] as &$refund_line ) {
            $refund_line['base'] = -$refund_line['base'];
            $refund_line['tax'] = -$refund_line['tax'];
            $refund_line['gross'] = -$refund_line['gross'];
            $refund_line['unit_net'] = -$refund_line['unit_net'];
        }
        unset( $refund_line );

        // Serialise cumulative refund checks against the immutable original invoice.
        // This prevents two administrators from concurrently rectifying more
        // than the original gross amount through different partial refunds.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock original invoice while reserving the refund amount.
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'sf_refund_transaction', __( 'Could not start the refund rectification transaction.', 'taxocommerce-facturacion' ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock one original invoice row as the serialization point.
        $locked_original = $wpdb->get_var( $wpdb->prepare(
            'SELECT id FROM %i WHERE id = %d FOR UPDATE',
            SEO_Facturas_Documents::table_name(), absint( $original->id )
        ) );
        if ( ! $locked_original ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release failed lock.
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error( 'sf_refund_original_lock', __( 'The original invoice could not be locked for rectification.', 'taxocommerce-facturacion' ) );
        }
        // Recheck under the lock: a cancellation may have been issued meanwhile.
        if ( self::is_cancelled( $original->id ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the lock.
            $wpdb->query( 'ROLLBACK' );
            return self::cancelled_error();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Include issued and rendering documents so a PDF retry still reserves its fiscal amount.
        $already = (float) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(ABS(CAST(JSON_UNQUOTE(JSON_EXTRACT(snapshot, '$.totals.total')) AS DECIMAL(20,2)))),0) FROM %i WHERE original_id = %d AND status IN ('draft','issued','rendering')",
            self::table_name(), absint( $original->id )
        ) );
        if ( $already + $amount > $original_total + 0.02 ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not reserve excess refunds.
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error( 'sf_refund_excess', __( 'The cumulative WooCommerce refunds exceed the original invoice balance.', 'taxocommerce-facturacion' ) );
        }
        // A refund event creates a reviewable draft only. Fiscal numbering and PDF
        // generation are deliberately deferred until an administrator validates it.
        $snapshot = $original_snapshot;
        $snapshot['document']['type'] = SEO_Facturas_Documents::TYPE_RECTIFICATION;
        $snapshot['document']['title'] = __( 'RECTIFYING INVOICE — CUSTOMER RETURN', 'taxocommerce-facturacion' );
        $snapshot['document']['number'] = '';
        $snapshot['document']['issued_at'] = '';
        $snapshot['rectification'] = array(
            'method' => 'refund',
            'original_number' => (string) $original->document_number,
            'original_issued_at' => (string) $original->issued_at,
            'refund_id' => absint( $refund_id ),
            'reason' => $reason,
            'old_base' => 0,
            'old_tax' => 0,
            'old_total' => 0,
            'rate' => null === $rate ? 0 : $rate,
        );
        $snapshot['refund'] = array(
            'id' => absint( $refund_id ),
            'date' => $refund->get_date_created() ? $refund->get_date_created()->date( 'Y-m-d H:i:s' ) : current_time( 'mysql' ),
            'reason' => $reason,
        );
        $snapshot['totals']['base_total'] = -$base;
        $snapshot['totals']['total_tax'] = -$tax;
        $snapshot['totals']['total'] = -$amount;
        $snapshot['rectification_items'] = $refund_items['lines'];
        $html = SEO_Facturas_PDF::render_html( $snapshot );
        if ( is_wp_error( $html ) ) {
            $wpdb->query( 'ROLLBACK' );
            return $html;
        }
        $saved = $wpdb->insert( self::table_name(), array(
            'refund_id' => absint( $refund_id ), 'original_id' => absint( $original->id ),
            'order_id' => absint( $original->order_id ), 'document_number' => null,
            'issued_at' => null, 'status' => 'draft', 'reason' => $reason,
            'snapshot' => wp_json_encode( $snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            'rendered_html' => $html, 'created_at' => current_time( 'mysql' ),
        ), array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ) );
        if ( ! $saved ) {
            $wpdb->query( 'ROLLBACK' );
            $existing = self::for_refund( $refund_id );
            return $existing ? $existing : new WP_Error( 'sf_refund_save', __( 'The rectifying invoice draft could not be saved.', 'taxocommerce-facturacion' ) );
        }
        $document_id = (int) $wpdb->insert_id;
        if ( false === $wpdb->query( 'COMMIT' ) ) {
            $wpdb->query( 'ROLLBACK' );
            return new WP_Error( 'sf_refund_commit', __( 'The rectifying invoice draft could not be committed.', 'taxocommerce-facturacion' ) );
        }
        return self::get( $document_id );
    }

    /**
     * Extract the actual product, shipping and fee lines of one WooCommerce refund.
     * Refuse to invent an allocation when the itemised refund does not reconcile.
     *
     * @return array|WP_Error Signed-source line data and totals.
     */
    private static function refund_line_items( $refund ) {
        $lines = array();
        $base_sum = 0.0;
        $tax_sum = 0.0;
        foreach ( array( 'line_item', 'shipping', 'fee' ) as $type ) {
            foreach ( (array) $refund->get_items( $type ) as $item ) {
                if ( ! is_object( $item ) || ! method_exists( $item, 'get_total' ) || ! method_exists( $item, 'get_taxes' ) ) {
                    return new WP_Error( 'sf_refund_line_invalid', __( 'A WooCommerce refund line cannot be verified.', 'taxocommerce-facturacion' ) );
                }
                $line_base = round( abs( (float) $item->get_total() ), 2 );
                $taxes = (array) $item->get_taxes();
                $line_tax = round( abs( array_sum( array_map( 'floatval', (array) ( $taxes['total'] ?? array() ) ) ) ), 2 );
                if ( $line_base <= 0.001 && $line_tax <= 0.001 ) {
                    continue;
                }
                $quantity = 'line_item' === $type && method_exists( $item, 'get_quantity' )
                    ? abs( (float) $item->get_quantity() ) : 1.0;
                if ( $quantity <= 0 ) {
                    return new WP_Error( 'sf_refund_line_quantity', __( 'A refunded product has an invalid quantity.', 'taxocommerce-facturacion' ) );
                }
                $sku = '';
                if ( method_exists( $item, 'get_product' ) ) {
                    $product = $item->get_product();
                    if ( $product && method_exists( $product, 'get_sku' ) ) {
                        $sku = (string) $product->get_sku();
                    }
                }
                $lines[] = array(
                    'name' => (string) ( method_exists( $item, 'get_name' ) ? $item->get_name() : __( 'Refunded item', 'taxocommerce-facturacion' ) ),
                    'sku' => $sku,
                    'quantity' => $quantity,
                    'base' => $line_base,
                    'tax' => $line_tax,
                    'gross' => round( $line_base + $line_tax, 2 ),
                    'unit_net' => round( $line_base / $quantity, 4 ),
                );
                $base_sum += $line_base;
                $tax_sum += $line_tax;
            }
        }
        return array( 'lines' => $lines, 'base' => round( $base_sum, 2 ), 'tax' => round( $tax_sum, 2 ) );
    }

    /**
     * Convert a reviewed draft into an issued fiscal document.
     * This is the only point where the definitive number and PDF are created.
     */
    public static function issue_draft( $id ) {
        global $wpdb;
        $draft = self::get( absint( $id ) );
        if ( ! $draft || 'draft' !== (string) $draft->status ) {
            return new WP_Error( 'sf_refund_not_draft', __( 'The rectifying invoice is not awaiting validation.', 'taxocommerce-facturacion' ) );
        }
        $snapshot = json_decode( (string) $draft->snapshot, true );
        if ( ! is_array( $snapshot ) || empty( $snapshot['rectification']['refund_id'] ) ) {
            return new WP_Error( 'sf_refund_draft_snapshot', __( 'The rectifying invoice draft cannot be verified.', 'taxocommerce-facturacion' ) );
        }
        // Numbering, rendering and the state change share one transaction, so a
        // failure before COMMIT does not consume a fiscal number. The original
        // invoice row is the same serialisation point used by cancellations.
        // The counter is locked first, so simultaneous issues wait for it.
        SEO_Facturas_Documents::ensure_sequence( SEO_Facturas_Documents::TYPE_RECTIFICATION );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic fiscal issue.
        if ( false === $wpdb->query( 'START TRANSACTION' ) ) {
            return new WP_Error( 'sf_refund_transaction', __( 'Could not start the refund rectification transaction.', 'taxocommerce-facturacion' ) );
        }
        if ( ! SEO_Facturas_Documents::lock_sequence( SEO_Facturas_Documents::TYPE_RECTIFICATION ) ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_refund_transaction', __( 'Could not start the refund rectification transaction.', 'taxocommerce-facturacion' ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lock one original invoice row as the serialization point.
        $locked_original = $wpdb->get_var( $wpdb->prepare(
            'SELECT id FROM %i WHERE id = %d FOR UPDATE',
            SEO_Facturas_Documents::table_name(), absint( $draft->original_id )
        ) );
        if ( ! $locked_original ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_refund_original_lock', __( 'The original invoice could not be locked for rectification.', 'taxocommerce-facturacion' ) );
        }
        if ( self::is_cancelled( $draft->original_id ) ) {
            self::rollback_issue_transaction();
            return self::cancelled_error();
        }
        $current = self::get( $draft->id );
        if ( ! $current || 'draft' !== (string) $current->status ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_refund_draft_race', __( 'The draft was already validated or changed. Reload the register.', 'taxocommerce-facturacion' ) );
        }
        $reserved = SEO_Facturas_Documents::reserve_number( SEO_Facturas_Documents::TYPE_RECTIFICATION );
        if ( is_wp_error( $reserved ) ) {
            self::rollback_issue_transaction();
            return $reserved;
        }
        $snapshot['document']['number'] = $reserved['number'];
        $snapshot['document']['issued_at'] = $reserved['issued_at'];
        $html = SEO_Facturas_PDF::render_html( $snapshot );
        if ( is_wp_error( $html ) ) {
            self::rollback_issue_transaction();
            return $html;
        }
        // Atomic state transition prevents two administrators issuing the same draft.
        $updated = $wpdb->update( self::table_name(), array(
            'document_number' => $reserved['number'],
            'issued_at' => $reserved['issued_at'],
            'snapshot' => wp_json_encode( $snapshot, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
            'rendered_html' => $html,
            'status' => 'rendering',
        ), array( 'id' => absint( $draft->id ), 'status' => 'draft' ), array( '%s', '%s', '%s', '%s', '%s' ), array( '%d', '%s' ) );
        if ( 1 !== $updated ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_refund_draft_race', __( 'The draft was already validated or changed. Reload the register.', 'taxocommerce-facturacion' ) );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Persist number and document together.
        if ( false === $wpdb->query( 'COMMIT' ) ) {
            self::rollback_issue_transaction();
            return new WP_Error( 'sf_refund_commit', __( 'The rectifying invoice could not be committed.', 'taxocommerce-facturacion' ) );
        }
        return self::retry_pdf( self::get( $draft->id ) );
    }

    /**
     * Create drafts for every existing refund on an order. Safe to run repeatedly.
     */
    public static function sync_order_refunds( $order_id ) {
        if ( ! function_exists( 'wc_get_order' ) ) {
            return;
        }
        $order = wc_get_order( absint( $order_id ) );
        if ( ! $order || ! method_exists( $order, 'get_refunds' ) ) {
            return;
        }
        $original = SEO_Facturas_Documents::get_for_order( absint( $order_id ), SEO_Facturas_Documents::TYPE_INVOICE );
        if ( ! $original || 'issued' !== (string) $original->status || self::is_cancelled( $original->id ) ) {
            return;
        }
        foreach ( (array) $order->get_refunds() as $entry ) {
            $refund = $entry instanceof WC_Order_Refund ? $entry : wc_get_order( is_object( $entry ) && method_exists( $entry, 'get_id' ) ? absint( $entry->get_id() ) : absint( $entry ) );
            if ( ! $refund instanceof WC_Order_Refund || absint( $refund->get_parent_id() ) !== absint( $order_id ) || self::for_refund( $refund->get_id() ) ) {
                continue;
            }
            $reason = trim( (string) $refund->get_reason() );
            if ( strlen( $reason ) < 10 ) {
                $reason = sprintf( __( 'WooCommerce refund #%d recorded for order #%d.', 'taxocommerce-facturacion' ), absint( $refund->get_id() ), absint( $order_id ) );
            }
            $draft = self::issue( $original->id, $refund->get_id(), $reason );
            if ( is_wp_error( $draft ) && function_exists( 'wc_get_logger' ) ) {
                wc_get_logger()->error( $draft->get_error_message(), array( 'source' => 'seo-facturas-refunds', 'order_id' => absint( $order_id ), 'refund_id' => absint( $refund->get_id() ) ) );
            }
        }
    }

    public static function on_order_refunded( $order_id, $refund_id ) {
        $refund = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $refund_id ) ) : false;
        if ( ! $refund instanceof WC_Order_Refund || absint( $refund->get_parent_id() ) !== absint( $order_id ) ) {
            return;
        }
        self::sync_order_refunds( $order_id );
    }

    public static function retry_pdf( $document ) {
        global $wpdb;
        if ( ! $document || ! in_array( (string) $document->status, array( 'rendering', 'issued' ), true ) ) {
            return new WP_Error( 'sf_refund_state', __( 'Invalid refund rectifying invoice.', 'taxocommerce-facturacion' ) );
        }
        if ( 'issued' === (string) $document->status ) {
            return $document;
        }
        $pdf = SEO_Facturas_PDF::create_pdf( $document->id, $document->document_number, $document->issued_at, $document->rendered_html );
        if ( is_wp_error( $pdf ) ) {
            return $pdf;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Finalise only after PDF storage.
        $updated = $wpdb->update( self::table_name(), array(
            'status' => 'issued', 'pdf_path' => $pdf['path'], 'file_hash' => $pdf['hash'],
        ), array( 'id' => absint( $document->id ), 'status' => 'rendering' ), array( '%s', '%s', '%s' ), array( '%d', '%s' ) );
        if ( 1 !== $updated ) {
            return new WP_Error( 'sf_refund_pdf_update', __( 'The refund rectification PDF was generated but could not be finalised.', 'taxocommerce-facturacion' ) );
        }
        $issued = self::get( $document->id );
        do_action( 'taxocommerce_billing_refund_rectification_issued', absint( $issued->order_id ), $issued );
        return $issued;
    }

    private static function sync_order_refunds_from_issued_invoices() {
        foreach ( SEO_Facturas_Documents::list_recent( 150 ) as $document ) {
            if ( SEO_Facturas_Documents::TYPE_INVOICE === (string) $document->document_type && 'issued' === (string) $document->status ) {
                self::sync_order_refunds( $document->order_id );
            }
        }
    }

    public static function render_register() {
        self::sync_order_refunds_from_issued_invoices();
        $rows = self::all_recent();
        echo '<h2>' . esc_html__( 'Customer return rectifying invoices', 'taxocommerce-facturacion' ) . '</h2>';
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Rectifying invoice', 'taxocommerce-facturacion' ) .
            '</th><th>' . esc_html__( 'Original invoice', 'taxocommerce-facturacion' ) . '</th><th>' .
            esc_html__( 'WooCommerce refund', 'taxocommerce-facturacion' ) . '</th><th>' .
            esc_html__( 'Date', 'taxocommerce-facturacion' ) . '</th><th>' .
            esc_html__( 'Amount', 'taxocommerce-facturacion' ) . '</th><th>' .
            esc_html__( 'Actions', 'taxocommerce-facturacion' ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            $original = SEO_Facturas_Documents::get( $row->original_id );
            $snapshot = json_decode( (string) $row->snapshot, true );
            $total = (float) ( $snapshot['totals']['total'] ?? 0 );
            echo '<tr><td>' . esc_html( $row->document_number ? $row->document_number : __( 'Draft — not numbered', 'taxocommerce-facturacion' ) ) . '</td><td>' .
                esc_html( $original ? $original->document_number : '' ) . '</td><td>#' .
                esc_html( (string) $row->refund_id ) . '</td><td>' . esc_html( $row->issued_at ? $row->issued_at : $row->created_at ) .
                '</td><td>' . esc_html( number_format_i18n( $total, 2 ) ) . '</td><td>';
            if ( 'draft' === $row->status ) {
                $url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_facturas_refund_validate&refund_document_id=' . absint( $row->id ) ), 'sf_refund_validate_' . $row->id );
                echo '<a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Review and issue', 'taxocommerce-facturacion' ) . '</a>';
            } elseif ( 'issued' === $row->status ) {
                $url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_facturas_refund_download&refund_document_id=' . absint( $row->id ) ), 'sf_refund_download_' . $row->id );
                echo '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'PDF', 'taxocommerce-facturacion' ) . '</a>';
            } else {
                $url = wp_nonce_url( admin_url( 'admin-post.php?action=seo_facturas_refund_retry&refund_document_id=' . absint( $row->id ) ), 'sf_refund_retry_' . $row->id );
                echo '<a class="button button-small" href="' . esc_url( $url ) . '">' . esc_html__( 'Retry PDF', 'taxocommerce-facturacion' ) . '</a>';
            }
            echo '</td></tr>';
        }
        if ( ! $rows ) {
            echo '<tr><td colspan="6">' . esc_html__( 'No customer return rectifying invoices or drafts have been created.', 'taxocommerce-facturacion' ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    public static function handle_issue() {
        if ( ! self::capable() ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-facturacion' ) );
        }
        $original_id = isset( $_POST['original_id'] ) ? absint( wp_unslash( $_POST['original_id'] ) ) : 0;
        $refund_id = isset( $_POST['refund_id'] ) ? absint( wp_unslash( $_POST['refund_id'] ) ) : 0;
        check_admin_referer( 'sf_refund_rectify_' . $original_id . '_' . $refund_id );
        $reason = isset( $_POST['reason'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reason'] ) ) : '';
        $confirmed = isset( $_POST['confirmed'] ) && '1' === sanitize_key( wp_unslash( $_POST['confirmed'] ) );
        if ( ! $confirmed ) {
            self::redirect( array( 'sf_error' => __( 'Confirm the real customer return before issuing the rectifying invoice.', 'taxocommerce-facturacion' ) ) );
        }
        $issued = self::issue( $original_id, $refund_id, $reason );
        if ( is_wp_error( $issued ) ) {
            self::redirect( array( 'sf_error' => $issued->get_error_message() ) );
        }
        self::redirect( array( 'sf_notice' => 'refund_rectification_issued' ) );
    }

    public static function handle_validate() {
        if ( ! self::capable() ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-facturacion' ) );
        }
        $id = isset( $_GET['refund_document_id'] ) ? absint( wp_unslash( $_GET['refund_document_id'] ) ) : 0;
        check_admin_referer( 'sf_refund_validate_' . $id );
        $result = self::issue_draft( $id );
        self::redirect( is_wp_error( $result ) ? array( 'sf_error' => $result->get_error_message() ) : array( 'sf_notice' => 'refund_rectification_issued' ) );
    }

    public static function handle_pdf() {
        if ( ! self::capable() ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-facturacion' ) );
        }
        $id = isset( $_GET['refund_document_id'] ) ? absint( wp_unslash( $_GET['refund_document_id'] ) ) : 0;
        check_admin_referer( 'sf_refund_download_' . $id );
        $doc = self::get( $id );
        if ( ! $doc || 'issued' !== (string) $doc->status || empty( $doc->pdf_path ) || ! is_readable( $doc->pdf_path ) ||
            ! hash_equals( (string) $doc->file_hash, (string) hash_file( 'sha256', $doc->pdf_path ) ) ) {
            wp_die( esc_html__( 'The refund rectifying invoice PDF is unavailable or invalid.', 'taxocommerce-facturacion' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/pdf' );
        header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $doc->document_number ) . '.pdf"' );
        readfile( $doc->pdf_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_readfile -- Stream a verified private PDF.
        exit;
    }

    public static function handle_retry() {
        if ( ! self::capable() ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-facturacion' ) );
        }
        $id = isset( $_GET['refund_document_id'] ) ? absint( wp_unslash( $_GET['refund_document_id'] ) ) : 0;
        check_admin_referer( 'sf_refund_retry_' . $id );
        $result = self::retry_pdf( self::get( $id ) );
        self::redirect( is_wp_error( $result ) ? array( 'sf_error' => $result->get_error_message() ) : array( 'sf_notice' => 'refund_rectification_issued' ) );
    }

    private static function redirect( $args ) {
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php?page=taxocommerce-facturacion&tab=documents' ) ) );
        exit;
    }
}
SEO_Facturas_Refunds::init();
