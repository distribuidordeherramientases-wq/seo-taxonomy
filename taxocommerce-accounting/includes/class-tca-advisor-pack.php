<?php
/**
 * Working papers for the merchant's advisor.
 *
 * Territory only changes the tax name, the authority and which informational
 * tabs are shown. Amounts stay the ledger amounts. Nothing is filed.
 *
 * @package TaxoCommerceAccounting
 */

defined( 'ABSPATH' ) || exit;

/**
 * Quarterly advisor pack and territory labels.
 */
final class TCA_Advisor_Pack {
    const NOTICE = 'Este informe es únicamente un cuaderno de trabajo y no constituye una declaración oficial ante la administración tributaria correspondiente.';
    const SENT_OPTION = 'tca_manager_reports_sent';

    /**
     * Real Spanish tax administrations. Common-territory regions use AEAT.
     *
     * @return array<string,array<string,string>>
     */
    public static function profiles() {
        return array(
            'aeat' => array(
                'tax_name' => 'IVA',
                'authority' => 'AEAT',
                'url' => 'https://sede.agenciatributaria.gob.es/',
            ),
            'bizkaia' => array(
                'tax_name' => 'IVA',
                'authority' => 'Hacienda Foral de Bizkaia',
                'url' => 'https://www.bizkaia.eus/es/web/ogasuna',
            ),
            'gipuzkoa' => array(
                'tax_name' => 'IVA',
                'authority' => 'Hacienda Foral de Gipuzkoa',
                'url' => 'https://www.gipuzkoa.eus/es/web/ogasuna',
            ),
            'araba' => array(
                'tax_name' => 'IVA',
                'authority' => 'Hacienda Foral de Araba',
                'url' => 'https://web.araba.eus/es/hacienda',
            ),
            'navarra' => array(
                'tax_name' => 'IVA',
                'authority' => 'Hacienda Foral de Navarra',
                'url' => 'https://hacienda.navarra.es/',
            ),
            'canarias' => array(
                'tax_name' => 'IGIC',
                'authority' => 'Agencia Tributaria Canaria',
                'url' => 'https://www.gobiernodecanarias.org/tributos/',
            ),
            'ceuta-melilla' => array(
                'tax_name' => 'IPSI',
                'authority' => 'Ceuta y Melilla',
                'url' => 'https://www.ceuta.es/',
            ),
        );
    }

    /**
     * @param string $territory Stored key.
     * @return array<string,string>
     */
    public static function profile( $territory ) {
        $profiles = self::profiles();
        $territory = sanitize_key( (string) $territory );
        return isset( $profiles[ $territory ] ) ? $profiles[ $territory ] : $profiles['aeat'];
    }

    /**
     * Hacienda tabs for the selected administration.
     *
     * AEAT keeps the existing books and models. Other administrations only
     * show the four books plus a summary, linked to their own sede. No foral,
     * IGIC or IPSI boxes are calculated.
     *
     * @param string $territory Territory key.
     * @return array<string,array<string,string>>
     */
    public static function sections( $territory ) {
        $all = TCA_Hacienda::sections();
        if ( 'aeat' === sanitize_key( (string) $territory ) || ! isset( self::profiles()[ sanitize_key( (string) $territory ) ] ) ) {
            return $all;
        }
        $profile = self::profile( $territory );
        $books = array( 'issued', 'received', 'assets', 'intra' );
        $out = array();
        foreach ( $books as $id ) {
            if ( ! isset( $all[ $id ] ) ) {
                continue;
            }
            $out[ $id ] = $all[ $id ];
            $out[ $id ]['url'] = $profile['url'];
        }
        $out['summary'] = array(
            'name' => $profile['tax_name'] . ' — ' . $profile['authority'],
            'detail' => self::NOTICE,
            'scope' => 'summary',
            'url' => $profile['url'],
        );
        return $out;
    }

    /**
     * Classify a WooCommerce sale without changing the tax Woo already charged.
     *
     * @param string $billing_country  Billing country.
     * @param string $postcode         Billing postcode. 35/38 Canarias, 51 Ceuta, 52 Melilla.
     * @param string $regime           Existing billing regime meta.
     * @param string $vat_validated    Existing VAT validation meta.
     * @return string
     */
    public static function sale_operation( $billing_country, $postcode, $regime, $vat_validated ) {
        $country = strtoupper( (string) $billing_country );
        $prefix = substr( preg_replace( '/\D/', '', (string) $postcode ), 0, 2 );
        if ( 'ES' === $country && in_array( $prefix, array( '35', '38' ), true ) ) {
            return 'CANARIAS';
        }
        if ( 'ES' === $country && '51' === $prefix ) {
            return 'CEUTA';
        }
        if ( 'ES' === $country && '52' === $prefix ) {
            return 'MELILLA';
        }
        if ( 'intra_eu_reverse_charge' === $regime || 'valid' === $vat_validated ) {
            return 'EU_B2B';
        }
        $eu = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK' );
        if ( 'ES' === $country ) {
            return 'ES_STANDARD';
        }
        if ( in_array( $country, $eu, true ) ) {
            return 'EU_B2C';
        }
        if ( '' === $country ) {
            return 'REVIEW';
        }
        return 'EXPORT';
    }

    /**
     * Ledger treatment that keeps domestic VAT maths unchanged.
     *
     * Canarias, Ceuta, Melilla, exports and EU consumers must not be counted as Spanish domestic VAT.
     *
     * @param string $operation Result of sale_operation().
     * @param string $current   Existing treatment.
     * @return string
     */
    public static function ledger_treatment( $operation, $current ) {
        if ( in_array( $operation, array( 'CANARIAS', 'CEUTA', 'MELILLA', 'EXPORT', 'EU_B2C' ), true ) ) {
            return 'review';
        }
        if ( 'EU_B2B' === $operation ) {
            return 'intra';
        }
        return (string) $current;
    }

    /**
     * Reasons that block validating a supplier expense. Empty means it can be validated.
     *
     * @param object $entry          Ledger row.
     * @param bool   $has_attachment Whether an original file is stored.
     * @return string[]
     */
    public static function expense_blockers( $entry, $has_attachment ) {
        if ( ! in_array( (string) $entry->kind, array( 'purchase', 'expense' ), true ) ) {
            return array();
        }
        $blockers = array();
        if ( ! $has_attachment ) {
            $blockers[] = 'attachment';
        }
        if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $entry->fiscal_date ) ) {
            $blockers[] = 'date';
        }
        if ( '' === trim( (string) $entry->party ) ) {
            $blockers[] = 'party';
        }
        $base = round( (float) $entry->amount_base, 2 );
        $tax = round( (float) $entry->amount_tax, 2 );
        $total = round( (float) $entry->amount_total, 2 );
        if ( abs( ( $base + $tax ) - $total ) > 0.01 ) {
            $blockers[] = 'totals';
        }
        return $blockers;
    }

    /**
     * Quarter key of the previous quarter when today is a configured send day.
     *
     * @param string $date     Y-m-d.
     * @param int    $send_day Day of month, 1–28.
     * @return string
     */
    public static function due_quarter( $date, $send_day ) {
        if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $m ) ) {
            return '';
        }
        $send_day = (int) $send_day;
        if ( $send_day < 1 || $send_day > 28 || (int) $m[3] !== $send_day ) {
            return '';
        }
        $month = (int) $m[2];
        $year = (int) $m[1];
        $map = array( 4 => 1, 7 => 2, 10 => 3, 1 => 4 );
        if ( ! isset( $map[ $month ] ) ) {
            return '';
        }
        if ( 1 === $month ) {
            $year--;
        }
        return $year . '-Q' . $map[ $month ];
    }

    /**
     * @param string $quarter Key such as 2026-Q1.
     * @return array{0:string,1:string}|array{}
     */
    public static function quarter_bounds( $quarter ) {
        if ( ! preg_match( '/^(\d{4})-Q([1-4])$/', (string) $quarter, $m ) ) {
            return array();
        }
        $year = (int) $m[1];
        $q = (int) $m[2];
        $start_month = ( ( $q - 1 ) * 3 ) + 1;
        $end_month = $start_month + 2;
        $last = (int) gmdate( 't', gmmktime( 0, 0, 0, $end_month, 1, $year ) );
        return array(
            sprintf( '%04d-%02d-01', $year, $start_month ),
            sprintf( '%04d-%02d-%02d', $year, $end_month, $last ),
        );
    }

    /**
     * @param string   $quarter Quarter key.
     * @param string[] $sent    Already sent keys.
     * @return bool
     */
    public static function already_sent( $quarter, $sent ) {
        return in_array( (string) $quarter, (array) $sent, true );
    }
}
