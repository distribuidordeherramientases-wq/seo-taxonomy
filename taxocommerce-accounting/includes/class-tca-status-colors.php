<?php
/**
 * Read-only traffic-light presentation for the Accounting register.
 * Green means validated and linked to the full recorded payment, NOT
 * independently reconciled with an external bank statement.
 *
 * @package TaxoCommerceAccounting
 */
defined( 'ABSPATH' ) || exit;

final class TCA_Status_Colors {
    public static function paid_by_entry_for_year( $year ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current amounts from owned invoice-to-bank links; one aggregate query instead of one per invoice.
        $results = (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT e.id AS entry_id, COALESCE(SUM(m.amount),0) AS paid FROM %i AS e LEFT JOIN %i AS s ON s.entry_id = e.id LEFT JOIN %i AS m ON m.id = s.movement_id WHERE e.fiscal_date BETWEEN %s AND %s GROUP BY e.id',
            tca_table(), TCA_Settlements::table(), TCA_Treasury::movements_table(),
            sprintf( '%04d-01-01', $year ), sprintf( '%04d-12-31', $year )
        ) );
        $totals = array();
        foreach ( $results as $result ) {
            $totals[ (int) $result->entry_id ] = (float) $result->paid;
        }
        return $totals;
    }

    /**
     * Match an issued Billing cancellation rectification to its exact original sale.
     * The pair offsets fiscal totals; it is not a cash receipt or refund.
     */
    public static function is_fiscal_cancellation_pair( $entry, $counterpart ) {
        if ( ! is_object( $entry ) || ! is_object( $counterpart ) ) {
            return false;
        }
        $original = 'woocommerce' === (string) ( $entry->source ?? '' ) ? $entry : $counterpart;
        $rectification = 'billing_void' === (string) ( $entry->source ?? '' ) ? $entry : $counterpart;
        if ( 'woocommerce' !== (string) ( $original->source ?? '' ) ||
            'sale' !== (string) ( $original->kind ?? '' ) ||
            'billing_void' !== (string) ( $rectification->source ?? '' ) ||
            'refund' !== (string) ( $rectification->kind ?? '' ) ||
            'validated' !== (string) ( $original->status ?? '' ) ||
            'validated' !== (string) ( $rectification->status ?? '' ) ||
            '' === (string) ( $original->document_no ?? '' ) ||
            abs( (float) $original->amount_total + (float) $rectification->amount_total ) > 0.02 ||
            abs( (float) $original->amount_total ) < 0.01 ||
            (string) $original->party !== (string) $rectification->party ||
            (string) $original->currency !== (string) $rectification->currency ||
            (string) $original->treatment !== (string) $rectification->treatment ) {
            return false;
        }
        $link = 'factura original ' . (string) $original->document_no;
        return false !== stripos( (string) ( $rectification->notes ?? '' ), $link );
    }

    /** Find the other validated half using the immutable document-number link. */
    public static function fiscal_cancellation_counterpart( $entry ) {
        global $wpdb;
        $source = (string) ( $entry->source ?? '' );
        $is_original = 'woocommerce' === $source && 'sale' === (string) ( $entry->kind ?? '' );
        $is_rectification = 'billing_void' === $source && 'refund' === (string) ( $entry->kind ?? '' );
        if ( ! $is_original && ! $is_rectification ) {
            return false;
        }
        if ( 'validated' !== (string) ( $entry->status ?? '' ) ||
            abs( (float) ( $entry->amount_total ?? 0 ) ) < 0.01 ) {
            return false;
        }

        if ( $is_original ) {
            $document_no = (string) ( $entry->document_no ?? '' );
            if ( '' === $document_no ) {
                return false;
            }
            $link = '%' . $wpdb->esc_like( 'factura original ' . $document_no ) . '%';
            $sql = $wpdb->prepare(
                'SELECT * FROM %i WHERE source = %s AND kind = %s AND status = %s AND party = %s AND currency = %s AND treatment = %s AND amount_total < 0 AND notes LIKE %s ORDER BY id ASC LIMIT 1',
                tca_table(), 'billing_void', 'refund', 'validated',
                (string) $entry->party, (string) $entry->currency,
                (string) $entry->treatment, $link
            );
        } else {
            if ( ! preg_match( '/factura original\\s+([^\\s,;]+)/iu', (string) ( $entry->notes ?? '' ), $match ) ) {
                return false;
            }
            $sql = $wpdb->prepare(
                'SELECT * FROM %i WHERE source = %s AND kind = %s AND status = %s AND document_no = %s AND party = %s AND currency = %s AND treatment = %s AND amount_total > 0 ORDER BY id ASC LIMIT 1',
                tca_table(), 'woocommerce', 'sale', 'validated', $match[1],
                (string) $entry->party, (string) $entry->currency,
                (string) $entry->treatment
            );
        }
        $counterpart = $wpdb->get_row( $sql );
        return self::is_fiscal_cancellation_pair( $entry, $counterpart ) ? $counterpart : false;
    }

    /** A fiscal cancellation pair is settled by document compensation, never by cash. */
    public static function payment_outstanding( $entry, $paid, $compensated = null ) {
        if ( 'billing_void' === (string) ( $entry->source ?? '' ) ) {
            return false;
        }
        if ( null === $compensated ) {
            $compensated = (bool) self::fiscal_cancellation_counterpart( $entry );
        }
        return ! $compensated && (float) $paid + 0.02 < abs( (float) $entry->amount_total );
    }

    /** Only a proven inconsistency is red; a missing linked payment is pending. */
    public static function entry( $entry, $paid, $inspection = null ) {
        if ( 'cancelled' === (string) $entry->status ) {
            return 'cancelled';
        }
        $inspection = null === $inspection ? TCA_Review_Navigation::inspect( $entry ) : $inspection;
        $total = abs( (float) $entry->amount_total );
        if ( $inspection['error'] || (float) $paid > $total + 0.02 ) {
            return 'error';
        }
        // A Billing cancellation credit note has no cash settlement. It is
        // closed only when its validated original sale is found and offsets it.
        $is_cancellation = 'billing_void' === (string) ( $entry->source ?? '' );
        $compensated = (bool) self::fiscal_cancellation_counterpart( $entry );
        if ( ( $is_cancellation && ! $compensated ) ||
            $inspection['pending'] || $inspection['incident'] ||
            self::payment_outstanding( $entry, $paid, $compensated ) ) {
            return 'pending';
        }
        return 'closed';
    }

    public static function aggregate( $states ) {
        $states = array_values( array_filter( $states, static function ( $state ) { return 'cancelled' !== $state; } ) );
        if ( ! $states ) {
            return 'neutral';
        }
        if ( in_array( 'error', $states, true ) ) {
            return 'error';
        }
        if ( in_array( 'pending', $states, true ) ) {
            return 'pending';
        }
        return 'closed';
    }

    public static function label( $state ) {
        switch ( $state ) {
            case 'error':
                return __( 'Error detected', 'taxocommerce-accounting' );
            case 'pending':
                return __( 'Pending', 'taxocommerce-accounting' );
            case 'closed':
                return __( 'Validated and linked to payment', 'taxocommerce-accounting' );
            case 'cancelled':
                return __( 'Cancelled', 'taxocommerce-accounting' );
            default:
                return __( 'No records', 'taxocommerce-accounting' );
        }
    }

    public static function tabs( $rows, $paid_by_id, $truncated = false ) {
        $groups = array(
            'sales' => array(), 'received' => array(), 'expenses' => array(),
            'assets' => array(), 'intra' => array(),
        );
        foreach ( $rows as $entry ) {
            $tab = TCA_Corrections::tab_for( (string) $entry->kind );
            if ( isset( $groups[ $tab ] ) ) {
                $groups[ $tab ][] = self::entry(
                    $entry, $paid_by_id[ (int) $entry->id ] ?? 0.0
                );
            }
        }
        $result = array();
        foreach ( $groups as $tab => $states ) {
            $result[ $tab ] = self::aggregate( $states );
            // A limited yearly read cannot prove that the entire tab is closed.
            if ( $truncated && 'closed' === $result[ $tab ] ) {
                $result[ $tab ] = 'pending';
            }
        }
        return $result;
    }

    public static function loan( $loan ) {
        $remaining = (float) $loan->remaining;
        $principal = (float) $loan->principal;
        if ( $remaining < -0.02 || $remaining > $principal + 0.02 ) {
            return 'error';
        }
        return $remaining <= 0.02 ? 'closed' : 'pending';
    }

    public static function treasury_for_year( $year, $entries, $paid_by_id, $truncated = false ) {
        global $wpdb;
        // Treasury depends on actual linked money, not unrelated fiscal errors.
        $states = array();
        foreach ( $entries as $entry ) {
            if ( 'cancelled' === (string) $entry->status ) {
                continue;
            }
            $paid = (float) ( $paid_by_id[ (int) $entry->id ] ?? 0.0 );
            $total = abs( (float) $entry->amount_total );
            $states[] = $paid > $total + 0.02
                ? 'error' : ( $paid + 0.02 < $total ? 'pending' : 'closed' );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live outstanding debts determine whether treasury is settled.
        $loans = (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT principal, remaining FROM %i WHERE start_date <= %s',
            $wpdb->prefix . 'tca_treasury_loans', sprintf( '%04d-12-31', $year )
        ) );
        foreach ( $loans as $loan ) {
            $states[] = self::loan( $loan );
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Manual entries not linked to an invoice or loan cannot be marked fully reconciled.
        $cash = $wpdb->get_row( $wpdb->prepare(
            "SELECT COUNT(*) AS total, COALESCE(SUM(CASE WHEN m.direction IN ('in','out') AND s.id IS NULL AND lp.id IS NULL AND l.id IS NULL THEN 1 ELSE 0 END),0) AS unlinked FROM %i AS m LEFT JOIN %i AS s ON s.movement_id = m.id LEFT JOIN %i AS lp ON lp.movement_id = m.id LEFT JOIN %i AS l ON l.funding_movement_id = m.id WHERE m.posted_on BETWEEN %s AND %s",
            TCA_Treasury::movements_table(), TCA_Settlements::table(),
            $wpdb->prefix . 'tca_treasury_loan_payments', $wpdb->prefix . 'tca_treasury_loans',
            sprintf( '%04d-01-01', $year ), sprintf( '%04d-12-31', $year )
        ) );
        if ( $cash && (int) $cash->total > 0 ) {
            $states[] = (int) $cash->unlinked > 0 ? 'pending' : 'closed';
        }
        $status = self::aggregate( $states );
        return $truncated && 'closed' === $status ? 'pending' : $status;
    }
}
