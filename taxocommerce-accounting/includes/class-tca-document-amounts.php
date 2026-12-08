<?php
/**
 * Sign rules for fiscal documents and their settlement direction.
 *
 * @package TaxoCommerceAccounting
 */
defined( 'ABSPATH' ) || exit;

final class TCA_Document_Amounts {
    public static function allows_credit( $kind, $expense_type = 'current' ) {
        return 'fixed_asset' !== $expense_type && in_array( $kind, array( 'purchase', 'expense', 'intra' ), true );
    }

    /** Amounts are already parsed as decimal values. Never infer a tax rate. */
    public static function valid( $kind, $base, $vat, $expense_type = 'current' ) {
        if ( null === $base || null === $vat ) {
            return false;
        }
        if ( 'refund' === $kind ) {
            return $base <= 0 && $vat <= 0;
        }
        if ( self::allows_credit( $kind, $expense_type ) && $base <= 0 && $vat <= 0 ) {
            return true;
        }
        return $base >= 0 && $vat >= 0;
    }

    public static function is_supplier_credit( $kind, $total ) {
        return self::allows_credit( $kind ) && (float) $total < 0;
    }
}
