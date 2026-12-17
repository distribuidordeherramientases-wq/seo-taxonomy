<?php
/**
 * Sends the quarterly working pack. No administration link and no bank data.
 *
 * @package TaxoCommerceAccounting
 */

defined( 'ABSPATH' ) || exit;

/**
 * Daily check. Sends at most one pack per quarter.
 *
 * @return void
 */
function tca_advisor_pack_cron() {
    $settings = tca_settings();
    if ( empty( $settings['manager_enabled'] ) || ! is_email( (string) $settings['manager_email'] ) ) {
        return;
    }
    $quarter = TCA_Advisor_Pack::due_quarter( current_time( 'Y-m-d' ), (int) $settings['manager_send_day'] );
    if ( '' === $quarter ) {
        return;
    }
    $sent = get_option( TCA_Advisor_Pack::SENT_OPTION, array() );
    $sent = is_array( $sent ) ? $sent : array();
    if ( TCA_Advisor_Pack::already_sent( $quarter, $sent ) ) {
        return;
    }
    $bounds = TCA_Advisor_Pack::quarter_bounds( $quarter );
    if ( count( $bounds ) !== 2 ) {
        return;
    }
    $built = tca_advisor_pack_zip( $quarter, $bounds[0], $bounds[1], $settings );
    if ( is_wp_error( $built ) ) {
        return;
    }
    $profile = TCA_Advisor_Pack::profile( (string) $settings['territory'] );
    $body = $built['summary'] . "\n" . __( 'This message has no link to the shop administration.', 'taxocommerce-accounting' ) . "\n";
    $mailed = wp_mail(
        $settings['manager_email'],
        sprintf( 'TaxoCommerce %s %s', $profile['authority'], $quarter ),
        $body,
        array( 'Content-Type: text/plain; charset=UTF-8' ),
        array( $built['path'] )
    );
    if ( is_string( $built['path'] ) && file_exists( $built['path'] ) ) {
        wp_delete_file( $built['path'] );
    }
    if ( $mailed ) {
        $sent[] = $quarter;
        update_option( TCA_Advisor_Pack::SENT_OPTION, $sent, false );
    }
}
add_action( 'tca_advisor_pack_daily', 'tca_advisor_pack_cron' );
add_action( 'init', static function () {
    if ( ! wp_next_scheduled( 'tca_advisor_pack_daily' ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tca_advisor_pack_daily' );
    }
} );

/**
 * Build the quarterly ZIP in a private temp file.
 *
 * @param string              $quarter  Quarter key.
 * @param string              $start    Inclusive date.
 * @param string              $end      Inclusive date.
 * @param array<string,mixed> $settings Plugin settings.
 * @return array{path:string,summary:string}|WP_Error
 */
function tca_advisor_pack_zip( $quarter, $start, $end, $settings ) {
    global $wpdb;
    if ( ! class_exists( 'ZipArchive' ) ) {
        return new WP_Error( 'tca_zip', 'ZipArchive missing' );
    }
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One bounded read of our ledger.
    $rows = $wpdb->get_results( $wpdb->prepare(
        'SELECT * FROM %i WHERE fiscal_date BETWEEN %s AND %s AND status = %s ORDER BY fiscal_date ASC, id ASC',
        tca_table(), $start, $end, 'validated'
    ) );
    $rows = is_array( $rows ) ? $rows : array();
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Count unfinished rows for the advisor warning.
    $open = $wpdb->get_results( $wpdb->prepare(
        "SELECT status, COUNT(*) AS n FROM %i WHERE fiscal_date BETWEEN %s AND %s AND status IN ('draft','pending') GROUP BY status",
        tca_table(), $start, $end
    ) );
    $drafts = 0;
    $pending = 0;
    foreach ( (array) $open as $bucket ) {
        if ( 'draft' === $bucket->status ) {
            $drafts = (int) $bucket->n;
        }
        if ( 'pending' === $bucket->status ) {
            $pending = (int) $bucket->n;
        }
    }
    $sales_base = 0.0;
    $sales_tax = 0.0;
    $expense_base = 0.0;
    $expense_tax = 0.0;
    $sales = array();
    $expenses = array();
    foreach ( $rows as $row ) {
        if ( in_array( $row->kind, array( 'sale', 'refund' ), true ) ) {
            $sales[] = $row;
            $sales_base += (float) $row->amount_base;
            $sales_tax += (float) $row->amount_tax;
        }
        if ( in_array( $row->kind, array( 'purchase', 'expense' ), true ) ) {
            $expenses[] = $row;
            $expense_base += (float) $row->amount_base;
            $expense_tax += (float) $row->amount_tax * (float) $row->deductible_pct / 100;
        }
    }
    $profile = TCA_Advisor_Pack::profile( (string) ( $settings['territory'] ?? 'aeat' ) );
    $summary = sprintf(
        "%s\n%s: %s\nVentas validadas (base): %.2f\nCuota repercutida: %.2f\nGastos validados (base): %.2f\nCuota deducible: %.2f\nSaldo: %.2f\nBorradores: %d\nPendientes: %d\n%s\n",
        $profile['authority'],
        $profile['tax_name'],
        $quarter,
        $sales_base,
        $sales_tax,
        $expense_base,
        $expense_tax,
        $sales_tax - $expense_tax,
        $drafts,
        $pending,
        TCA_Advisor_Pack::NOTICE
    );
    $path = get_temp_dir() . 'tca-quarterly-report-' . $quarter . '.zip';
    $zip = new ZipArchive();
    if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
        return new WP_Error( 'tca_zip', 'Could not open zip' );
    }
    $zip->addFromString( 'resumen-' . $quarter . '.txt', $summary );
    $zip->addFromString( 'ventas-' . $quarter . '.csv', tca_advisor_csv( $sales ) );
    $zip->addFromString( 'gastos-' . $quarter . '.csv', tca_advisor_csv( $expenses ) );
    tca_advisor_add_documents( $zip, $expenses );
    $zip->close();
    return array( 'path' => $path, 'summary' => $summary );
}

/**
 * Advisor columns, formula-guarded. Includes the not-official notice.
 *
 * @param object[] $rows Validated rows.
 * @return string
 */
function tca_advisor_csv( $rows ) {
    $fields = array( 'id', 'fiscal_date', 'document_no', 'party', 'amount_base', 'amount_tax', 'amount_total', 'currency', 'kind' );
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- php://temp is a PHP memory stream for fputcsv(), not a filesystem path; WP_Filesystem cannot open streams.
    $handle = fopen( 'php://temp', 'w+' );
    if ( false === $handle ) {
        return '';
    }
    fputcsv( $handle, array( TCA_Advisor_Pack::NOTICE ) );
    fputcsv( $handle, $fields );
    foreach ( $rows as $row ) {
        $values = array();
        foreach ( $fields as $field ) {
            $raw = isset( $row->$field ) ? (string) $row->$field : '';
            $values[] = in_array( $field, array( 'id', 'amount_base', 'amount_tax', 'amount_total' ), true ) ? $raw : tca_csv_guard( $raw );
        }
        fputcsv( $handle, $values );
    }
    rewind( $handle );
    $csv = stream_get_contents( $handle );
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the php://temp memory stream opened above; no filesystem file is involved.
    fclose( $handle );
    return is_string( $csv ) ? $csv : '';
}

/**
 * Decrypt supplier originals into the ZIP. Ciphertext and salts stay on the server.
 *
 * @param ZipArchive $zip      Open archive.
 * @param object[]   $expenses Validated purchase and expense rows.
 * @return void
 */
function tca_advisor_add_documents( $zip, $expenses ) {
    global $wpdb;
    if ( ! $expenses ) {
        return;
    }
    $ids = array();
    foreach ( $expenses as $row ) {
        $ids[] = (int) $row->id;
    }
    $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholder string is generated from integer IDs.
    $sql = "SELECT entry_id, stored_file, original_name FROM %i WHERE entry_id IN ($placeholders)";
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Bound integers only.
    $docs = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( array( TCA_Provider_Invoices::table() ), $ids ) ) );
    $uploads = wp_upload_dir();
    $base = trailingslashit( (string) $uploads['basedir'] ) . 'taxocommerce-accounting/encrypted-invoices/';
    $used = 0;
    $max_bytes = 20 * 1024 * 1024;
    foreach ( (array) $docs as $doc ) {
        if ( $used >= $max_bytes ) {
            $zip->addFromString( 'AVISO-PDF.txt', 'Some originals were left out because the pack reached 20 MB.' );
            break;
        }
        $file = $base . basename( (string) $doc->stored_file );
        if ( ! is_readable( $file ) ) {
            continue;
        }
        $stored = file_get_contents( $file );
        if ( ! is_string( $stored ) ) {
            continue;
        }
        $plain = TCA_Provider_Invoices::decrypt( $stored );
        if ( is_wp_error( $plain ) ) {
            continue;
        }
        $name = 'facturas/' . (int) $doc->entry_id . '-' . sanitize_file_name( (string) $doc->original_name );
        $zip->addFromString( $name, $plain );
        $used += strlen( $plain );
    }
}
