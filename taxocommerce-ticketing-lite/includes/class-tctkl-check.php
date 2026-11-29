<?php
/**
 * Functional diagnostics, never sends mail or reads customer ticket contents.
 * @package TaxoCommerceTicketingLite
 */
defined( 'ABSPATH' ) || exit;

final class TCTKL_Check {
    const KEY = '_tctkl_functional_report';

    public static function boot() {
        add_action( 'admin_post_tctkl_check', array( __CLASS__, 'run' ) );
        add_action( 'admin_post_tctkl_json', array( __CLASS__, 'export' ) );
    }

    public static function report() {
        $rows = array();
        $add = static function ( $key, $status, $details ) use ( &$rows ) {
            $rows[] = array( 'check' => $key, 'status' => $status, 'details' => $details );
        };
        $ready = true;
        foreach ( TCTKL_Store::tables() as $key => $name ) {
            $ok = TCTKL_Store::table_exists( $name );
            $ready = $ready && $ok;
            $add( 'table_' . $key, $ok ? 'ok' : 'error', $ok ? __( 'Table available', 'taxocommerce-ticketing-lite' ) : __( 'Table missing', 'taxocommerce-ticketing-lite' ) );
        }
        $routes = shortcode_exists( TCTKL_Ticketing::SHORTCODE ) && has_action( 'admin_post_nopriv_tctkl_submit' ) && has_action( 'admin_post_nopriv_tctkl_view' ) && has_action( 'admin_post_nopriv_tctkl_customer_reply' ) && has_action( 'admin_post_tctkl_staff_reply' ) && has_action( 'admin_post_tctkl_status' );
        $add( 'routes', $routes ? 'ok' : 'error', $routes ? __( 'Ticket form and handlers are registered.', 'taxocommerce-ticketing-lite' ) : __( 'A handler is missing.', 'taxocommerce-ticketing-lite' ) );
        $email_ok = is_email( (string) get_option( 'admin_email' ) );
        $add( 'staff_email', $email_ok ? 'ok' : 'error', __( 'Checks notification email syntax only; does not send mail.', 'taxocommerce-ticketing-lite' ) );
        $add( 'mail_delivery', 'warning', __( 'Mail delivery is not tested. No email was sent.', 'taxocommerce-ticketing-lite' ) );
        if ( $ready ) {
            $subject = 'TCTKL_CHECK_' . wp_generate_uuid4();
            $id = 0;
            try {
                $token = bin2hex( random_bytes( 32 ) );
                $id = TCTKL_Store::create( 'Diagnostic', '', $subject, $subject, $token, true );
                $ticket = $id ? TCTKL_Store::ticket( $id, true ) : null;
                $created = $ticket && $ticket->body === $subject;
                $add( 'ticket_insert_read', $created ? 'ok' : 'error', $created ? __( 'A new synthetic ticket can be inserted and read.', 'taxocommerce-ticketing-lite' ) : __( 'Could not insert a synthetic ticket.', 'taxocommerce-ticketing-lite' ) );
                if ( $created ) {
                    $mid = TCTKL_Store::add_message( $id, 'Diagnostic', $subject, true, true );
                    $messages = TCTKL_Store::messages( $id, 1 );
                    $reply_ok = $mid > 0 && isset( $messages[0] ) && (int) $messages[0]->id === $mid && $messages[0]->body === $subject;
                    $add( 'message_insert_read', $reply_ok ? 'ok' : 'error', $reply_ok ? __( 'A message can be inserted and read.', 'taxocommerce-ticketing-lite' ) : __( 'Could not insert a synthetic message.', 'taxocommerce-ticketing-lite' ) );
                    $changed = TCTKL_Store::status( $id, 'resolved', true ) && 'resolved' === ( TCTKL_Store::ticket( $id, true )->status ?? '' );
                    $add( 'status_update', $changed ? 'ok' : 'error', $changed ? __( 'Ticket status can be updated.', 'taxocommerce-ticketing-lite' ) : __( 'Unable to update the ticket.', 'taxocommerce-ticketing-lite' ) );
                    $private = ! TCTKL_Store::authorized_ticket( $id, $token ) && ! TCTKL_Store::ticket( $id );
                    $add( 'probe_private', $private ? 'ok' : 'error', $private ? __( 'Synthetic ticket is excluded from public and staff views.', 'taxocommerce-ticketing-lite' ) : __( 'The functional probe failed.', 'taxocommerce-ticketing-lite' ) );
                }
            } catch ( Throwable $error ) {
                $add( 'probe', 'error', __( 'The functional probe failed.', 'taxocommerce-ticketing-lite' ) );
            } finally {
                if ( $id ) {
                    $removed = TCTKL_Store::remove_probe( $id, $subject );
                    $add( 'probe_cleanup', $removed ? 'ok' : 'error', $removed ? __( 'Temporary diagnostic data was deleted.', 'taxocommerce-ticketing-lite' ) : __( 'Diagnostic cleanup failed. Review the Lite tables.', 'taxocommerce-ticketing-lite' ) );
                }
            }
        }
        $totals = array( 'ok' => 0, 'warning' => 0, 'error' => 0 );
        foreach ( $rows as $row ) {
            ++$totals[ $row['status'] ];
        }
        return array( 'plugin' => TCTKL_Ticketing::SLUG, 'version' => TCTKL_VERSION, 'executed_at' => gmdate( 'c' ), 'emails_sent' => false, 'totals' => $totals, 'rows' => $rows );
    }

    public static function run() {
        TCTKL_Ticketing::permission();
        check_admin_referer( 'tctkl_check' );
        update_user_meta( get_current_user_id(), self::KEY, self::report() );
        wp_safe_redirect( TCTKL_Ticketing::admin_url( array( 'tab' => 'autocheck' ) ) );
        exit;
    }

    public static function render() {
        echo '<h2>' . esc_html__( 'Functionality Check', 'taxocommerce-ticketing-lite' ) . '</h2><p>' . esc_html__( 'Checks storage, replies, status changes and registered handlers using temporary records. No customer data or outgoing email is used.', 'taxocommerce-ticketing-lite' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tctkl_check">';
        wp_nonce_field( 'tctkl_check' );
        submit_button( __( 'Run functionality check', 'taxocommerce-ticketing-lite' ) );
        echo '</form>';
        $report = get_user_meta( get_current_user_id(), self::KEY, true );
        if ( ! is_array( $report ) ) {
            return;
        }
        echo '<p>' . esc_html( $report['executed_at'] ) . '</p><p>OK ' . esc_html( $report['totals']['ok'] ) . ' / WARN ' . esc_html( $report['totals']['warning'] ) . ' / ERROR ' . esc_html( $report['totals']['error'] ) . '</p><table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Check', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">' . esc_html__( 'Status', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">' . esc_html__( 'Details', 'taxocommerce-ticketing-lite' ) . '</th></tr></thead><tbody>';
        foreach ( $report['rows'] as $row ) {
            echo '<tr><th scope="row">' . esc_html( $row['check'] ) . '</th><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( $row['details'] ) . '</td></tr>';
        }
        echo '</tbody></table><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tctkl_json">';
        wp_nonce_field( 'tctkl_json' );
        submit_button( __( 'Download JSON report', 'taxocommerce-ticketing-lite' ), 'secondary' );
        echo '</form>';
    }

    public static function export() {
        TCTKL_Ticketing::permission();
        check_admin_referer( 'tctkl_json' );
        $report = get_user_meta( get_current_user_id(), self::KEY, true );
        if ( ! is_array( $report ) ) {
            wp_die( esc_html__( 'Run the functionality check first.', 'taxocommerce-ticketing-lite' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-ticketing-lite-autocheck-' . gmdate( 'Ymd-His' ) . '.json"' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment encoded by WordPress.
        echo wp_json_encode( $report, JSON_PRETTY_PRINT );
        exit;
    }
}
