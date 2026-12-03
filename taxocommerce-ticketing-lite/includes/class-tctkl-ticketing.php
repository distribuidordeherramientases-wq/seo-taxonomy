<?php
/**
 * Fixed public form, private customer conversation and standalone staff inbox.
 * @package TaxoCommerceTicketingLite
 */
defined( 'ABSPATH' ) || exit;

final class TCTKL_Ticketing {
    const SLUG = 'taxocommerce-ticketing-lite';
    const CAP = 'manage_options';
    const SHORTCODE = 'taxocommerce_ticket_form_lite';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'ensure_schema' ) );
        add_action( 'template_redirect', array( __CLASS__, 'uncache_form' ) );
        add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
        foreach ( array( 'submit', 'view', 'customer_reply' ) as $action ) {
            add_action( 'admin_post_tctkl_' . $action, array( __CLASS__, $action ) );
            add_action( 'admin_post_nopriv_tctkl_' . $action, array( __CLASS__, $action ) );
        }
        add_action( 'admin_post_tctkl_staff_reply', array( __CLASS__, 'staff_reply' ) );
        add_action( 'admin_post_tctkl_status', array( __CLASS__, 'staff_status' ) );
    }

    public static function ensure_schema() {
        if ( current_user_can( self::CAP ) && TCTKL_Store::SCHEMA !== (string) get_option( 'tctkl_schema_version', '' ) ) {
            TCTKL_Store::install();
        }
    }

    public static function menu() {
        add_menu_page( __( 'Tickets Lite', 'taxocommerce-ticketing-lite' ), __( 'Tickets Lite', 'taxocommerce-ticketing-lite' ), self::CAP, self::SLUG, array( __CLASS__, 'admin' ), 'dashicons-tickets-alt', 59 );
    }

    public static function permission() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 403 ) );
        }
    }

    public static function admin_url( $args = array() ) {
        return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
    }

    private static function private_url( $id, $token, $args = array() ) {
        return add_query_arg( array_merge( array( 'action' => 'tctkl_view', 'ticket' => $id, 'key' => $token ), $args ), admin_url( 'admin-post.php' ) );
    }

    public static function tabs() {
        return array( 'tickets' => __( 'Ticket inbox', 'taxocommerce-ticketing-lite' ), 'autocheck' => __( 'Autocheck', 'taxocommerce-ticketing-lite' ), 'manual' => __( 'User Manual', 'taxocommerce-ticketing-lite' ), 'pro' => 'Pro' );
    }

    public static function notice( $code ) {
        $notices = array(
            'created' => __( 'Your request has been registered. Check your email for a private follow-up link.', 'taxocommerce-ticketing-lite' ),
            'saved' => __( 'Changes saved.', 'taxocommerce-ticketing-lite' ),
            'replied' => __( 'Your reply has been recorded.', 'taxocommerce-ticketing-lite' ),
            'mail' => __( 'Request saved, but email notification could not be confirmed. Please contact the site administrator.', 'taxocommerce-ticketing-lite' ),
            'reply_mail' => __( 'Reply saved, but email notification could not be confirmed.', 'taxocommerce-ticketing-lite' ),
            'timestamp' => __( 'Reply saved, but the ticket timestamp could not be updated.', 'taxocommerce-ticketing-lite' ),
            'error' => __( 'Unable to save your request. Check the fields.', 'taxocommerce-ticketing-lite' ),
            'rate' => __( 'Too many requests. Please try again later.', 'taxocommerce-ticketing-lite' ),
        );
        return $notices[ $code ] ?? '';
    }

    private static function form( $action ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
        wp_nonce_field( $action );
    }

    private static function page_link( $id ) {
        $post = $id ? get_post( $id ) : null;
        return $post && 'page' === $post->post_type && 'publish' === $post->post_status && has_shortcode( $post->post_content, self::SHORTCODE ) ? get_permalink( $post ) : false;
    }

    public static function uncache_form() {
        if ( is_singular( 'page' ) && self::page_link( get_queried_object_id() ) ) {
            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared cache-plugin interoperability constant, intentionally not prefixed; prevents caching the nonce-bearing form.
                define( 'DONOTCACHEPAGE', true );
            }
            nocache_headers();
        }
    }

    public static function shortcode() {
        $id = get_queried_object_id();
        if ( ! self::page_link( $id ) ) {
            return '';
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of a fixed notice.
        $notice = isset( $_GET['tctkl_notice'] ) && is_string( $_GET['tctkl_notice'] ) ? sanitize_key( wp_unslash( $_GET['tctkl_notice'] ) ) : '';
        ob_start();
        echo '<section class="tctkl-public"><h2>' . esc_html__( 'Contact us', 'taxocommerce-ticketing-lite' ) . '</h2><p>' . esc_html__( 'Send us your question or report an issue.', 'taxocommerce-ticketing-lite' ) . '</p>';
        if ( self::notice( $notice ) ) {
            echo '<p role="status">' . esc_html( self::notice( $notice ) ) . '</p>';
        }
        self::form( 'tctkl_submit' );
        echo '<input type="hidden" name="return_page" value="' . esc_attr( $id ) . '">';
        echo '<p><label for="tctkl_name">' . esc_html__( 'Your name', 'taxocommerce-ticketing-lite' ) . '</label><br><input id="tctkl_name" name="name" maxlength="190" required></p>';
        echo '<p><label for="tctkl_email">' . esc_html__( 'Email address', 'taxocommerce-ticketing-lite' ) . '</label><br><input id="tctkl_email" type="email" name="email" maxlength="190" required></p>';
        echo '<p><label for="tctkl_subject">' . esc_html__( 'Subject', 'taxocommerce-ticketing-lite' ) . '</label><br><input id="tctkl_subject" name="subject" maxlength="255" required></p>';
        echo '<p><label for="tctkl_body">' . esc_html__( 'How can we help?', 'taxocommerce-ticketing-lite' ) . '</label><br><textarea id="tctkl_body" name="body" rows="7" maxlength="10000" required></textarea></p>';
        echo '<p>' . esc_html__( 'Your details will only be used to manage this request. Do not include passwords or payment card information.', 'taxocommerce-ticketing-lite' ) . '</p>';
        echo '<div aria-hidden="true" style="position:absolute;left:-10000px"><label for="tctkl_website">Website</label><input id="tctkl_website" name="website" tabindex="-1" autocomplete="off"></div>';
        echo '<button type="submit">' . esc_html__( 'Send request', 'taxocommerce-ticketing-lite' ) . '</button></form></section>';
        return ob_get_clean();
    }

    public static function valid_request( $name, $email, $subject, $body ) {
        return '' !== $name && strlen( $name ) <= 190 && is_email( $email ) && strlen( $email ) <= 190 && '' !== $subject && strlen( $subject ) <= 255 && '' !== $body && strlen( $body ) <= 40000;
    }

    private static function rate_limit( $bucket, $identity ) {
        $key = 'tctkl_rate_' . substr( hash_hmac( 'sha256', $bucket . '|' . $identity, wp_salt( 'nonce' ) ), 0, 40 );
        $count = (int) get_transient( $key );
        if ( $count >= 5 ) {
            return false;
        }
        set_transient( $key, $count + 1, HOUR_IN_SECONDS );
        return true;
    }

    private static function ip() {
        return isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    }

    private static function notify_staff( $id ) {
        $email = sanitize_email( (string) get_option( 'admin_email' ) );
        return is_email( $email ) && wp_mail( $email, sprintf( /* translators: %d: ticket number. */ __( 'New activity on ticket #%d', 'taxocommerce-ticketing-lite' ), $id ), self::admin_url( array( 'ticket' => $id ) ) );
    }

    public static function submit() {
        check_admin_referer( 'tctkl_submit' );
        $page = isset( $_POST['return_page'] ) ? absint( $_POST['return_page'] ) : 0;
        $url = self::page_link( $page );
        if ( ! $url ) {
            wp_die( esc_html__( 'Invalid form session.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 400 ) );
        }
        $name = isset( $_POST['name'] ) && is_string( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
        $email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
        $subject = isset( $_POST['subject'] ) && is_string( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
        $body = isset( $_POST['body'] ) && is_string( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
        if ( ! empty( $_POST['website'] ) || ! self::valid_request( $name, $email, $subject, $body ) ) {
            $notice = 'error';
        } elseif ( ! self::rate_limit( 'new_ip', self::ip() ) || ! self::rate_limit( 'new_email', strtolower( $email ) ) ) {
            $notice = 'rate';
        } else {
            $token = bin2hex( random_bytes( 32 ) );
            $id = TCTKL_Store::create( $name, $email, $subject, $body, $token );
            if ( ! $id ) {
                $notice = 'error';
            } else {
                $sent = wp_mail( $email, sprintf( /* translators: %d: ticket number. */ __( 'Ticket #%d received', 'taxocommerce-ticketing-lite' ), $id ), sprintf( /* translators: %s: private ticket link. */ __( "We received your request.\n\nTrack and reply securely here:\n%s\n\nDo not share this private link.", 'taxocommerce-ticketing-lite' ), self::private_url( $id, $token ) ) );
                $staff = self::notify_staff( $id );
                $notice = $sent && $staff ? 'created' : 'mail';
            }
        }
        // Never disclose the new private token to an unauthenticated submitter.
        wp_safe_redirect( add_query_arg( 'tctkl_notice', $notice, $url ) );
        exit;
    }

    private static function no_cache() {
        nocache_headers();
        header( 'Referrer-Policy: no-referrer' );
        header( 'X-Robots-Tag: noindex, nofollow' );
        header( 'X-Content-Type-Options: nosniff' );
    }

    private static function conversation( $ticket, $page, $url ) {
        echo '<article><p><strong>' . esc_html( $ticket->customer_name ) . '</strong> · ' . esc_html( $ticket->created_at ) . ' UTC</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $ticket->body ) . '</p></article>';
        $messages = TCTKL_Store::messages( (int) $ticket->id, $page );
        if ( null === $messages ) {
            echo '<p role="alert">' . esc_html__( 'Unable to read tickets.', 'taxocommerce-ticketing-lite' ) . '</p>';
            return;
        }
        foreach ( array_slice( $messages, 0, TCTKL_Store::PAGE_SIZE ) as $message ) {
            echo '<article style="border-top:1px solid #ccd0d4"><p><strong>' . esc_html( $message->author ) . '</strong> · ' . esc_html( $message->created_at ) . ' UTC</p><p style="white-space:pre-wrap;overflow-wrap:anywhere">' . esc_html( $message->body ) . '</p></article>';
        }
        self::pagination( $page, count( $messages ), $url, 'thread' );
    }

    private static function pagination( $page, $count, $url, $param ) {
        echo '<p>';
        if ( $page > 1 ) {
            echo '<a href="' . esc_url( add_query_arg( $param, $page - 1, $url ) ) . '">' . esc_html__( 'Previous', 'taxocommerce-ticketing-lite' ) . '</a> ';
        }
        if ( $count > TCTKL_Store::PAGE_SIZE ) {
            echo '<a href="' . esc_url( add_query_arg( $param, $page + 1, $url ) ) . '">' . esc_html__( 'Next', 'taxocommerce-ticketing-lite' ) . '</a>';
        }
        echo '</p>';
    }

    public static function view() {
        self::no_cache();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- A private read-only view is authorized by the per-ticket bearer secret.
        $id = isset( $_GET['ticket'] ) ? absint( $_GET['ticket'] ) : 0;
        $token = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
        $page = isset( $_GET['thread'] ) ? max( 1, min( 1000000, absint( $_GET['thread'] ) ) ) : 1;
        $notice = isset( $_GET['notice'] ) && is_string( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $ticket = TCTKL_Store::authorized_ticket( $id, $token );
        if ( ! $ticket ) {
            wp_die( esc_html__( 'This private ticket link is invalid or expired.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 403 ) );
        }
        header( 'Content-Type: text/html; charset=UTF-8' );
        header( "Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'" );
        echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__( 'Ticket inbox', 'taxocommerce-ticketing-lite' ) . '</title></head><body style="font:16px system-ui,sans-serif;max-width:850px;margin:30px auto;padding:15px;color:#152337"><main>';
        echo '<h1>' . esc_html( sprintf( /* translators: 1: ticket number, 2: subject. */ __( 'Ticket #%1$d: %2$s', 'taxocommerce-ticketing-lite' ), $id, $ticket->subject ) ) . '</h1><p>' . esc_html( TCTKL_Store::statuses()[ $ticket->status ] ?? $ticket->status ) . '</p>';
        if ( self::notice( $notice ) ) {
            echo '<p role="status">' . esc_html( self::notice( $notice ) ) . '</p>';
        }
        self::conversation( $ticket, $page, self::private_url( $id, $token ) );
        if ( 'closed' === $ticket->status ) {
            echo '<p>' . esc_html__( 'This ticket is closed. Please open a new request.', 'taxocommerce-ticketing-lite' ) . '</p>';
        } else {
            self::form( 'tctkl_customer_reply' );
            echo '<input type="hidden" name="ticket" value="' . esc_attr( $id ) . '"><input type="hidden" name="key" value="' . esc_attr( $token ) . '">';
            self::reply_field();
            echo '<button type="submit">' . esc_html__( 'Send reply', 'taxocommerce-ticketing-lite' ) . '</button></form>';
        }
        echo '</main></body></html>';
        exit;
    }

    private static function reply_field() {
        echo '<p><label for="tctkl_reply">' . esc_html__( 'Your reply', 'taxocommerce-ticketing-lite' ) . '</label><br><textarea id="tctkl_reply" name="body" rows="6" maxlength="10000" required style="width:100%;max-width:800px"></textarea></p>';
    }

    private static function reply_result( $mid, $mail ) {
        return $mid < 0 ? 'timestamp' : ( $mid ? ( $mail ? 'replied' : 'reply_mail' ) : 'error' );
    }

    public static function customer_reply() {
        self::no_cache();
        check_admin_referer( 'tctkl_customer_reply' );
        $id = isset( $_POST['ticket'] ) ? absint( $_POST['ticket'] ) : 0;
        $token = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
        $ticket = TCTKL_Store::authorized_ticket( $id, $token );
        if ( ! $ticket || 'closed' === $ticket->status ) {
            wp_die( esc_html__( 'Ticket access denied.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 403 ) );
        }
        $body = isset( $_POST['body'] ) && is_string( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
        if ( '' === $body || strlen( $body ) > 40000 ) {
            $notice = 'error';
        } elseif ( ! self::rate_limit( 'reply_' . $id, self::ip() ) ) {
            $notice = 'rate';
        } else {
            $mid = TCTKL_Store::add_message( $id, $ticket->customer_name, $body, false );
            $notice = self::reply_result( $mid, $mid && self::notify_staff( $id ) );
        }
        wp_safe_redirect( self::private_url( $id, $token, array( 'notice' => $notice ) ) );
        exit;
    }

    public static function staff_reply() {
        self::permission();
        check_admin_referer( 'tctkl_staff_reply' );
        $id = isset( $_POST['ticket'] ) ? absint( $_POST['ticket'] ) : 0;
        $ticket = TCTKL_Store::ticket( $id );
        $body = isset( $_POST['body'] ) && is_string( $_POST['body'] ) ? sanitize_textarea_field( wp_unslash( $_POST['body'] ) ) : '';
        if ( ! $ticket || 'closed' === $ticket->status || '' === $body || strlen( $body ) > 40000 ) {
            wp_die( esc_html__( 'Invalid ticket data.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 400 ) );
        }
        $mid = TCTKL_Store::add_message( $id, __( 'Support', 'taxocommerce-ticketing-lite' ), $body, true );
        $sent = $mid && wp_mail( $ticket->customer_email, sprintf( /* translators: %d: ticket number. */ __( 'New activity on ticket #%d', 'taxocommerce-ticketing-lite' ), $id ), __( 'Use the private ticket link from your original confirmation email to reply.', 'taxocommerce-ticketing-lite' ) );
        wp_safe_redirect( self::admin_url( array( 'ticket' => $id, 'notice' => self::reply_result( $mid, $sent ) ) ) );
        exit;
    }

    public static function staff_status() {
        self::permission();
        check_admin_referer( 'tctkl_status' );
        $id = isset( $_POST['ticket'] ) ? absint( $_POST['ticket'] ) : 0;
        $status = isset( $_POST['status'] ) && is_string( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
        if ( ! TCTKL_Store::ticket( $id ) || ! isset( TCTKL_Store::statuses()[ $status ] ) ) {
            wp_die( esc_html__( 'Invalid ticket data.', 'taxocommerce-ticketing-lite' ), '', array( 'response' => 400 ) );
        }
        wp_safe_redirect( self::admin_url( array( 'ticket' => $id, 'notice' => TCTKL_Store::status( $id, $status ) ? 'saved' : 'error' ) ) );
        exit;
    }

    public static function admin() {
        self::permission();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only administrator navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'tickets';
        $id = isset( $_GET['ticket'] ) ? absint( $_GET['ticket'] ) : 0;
        $notice = isset( $_GET['notice'] ) && is_string( $_GET['notice'] ) ? sanitize_key( wp_unslash( $_GET['notice'] ) ) : '';
        $status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
        $page = isset( $_GET['paged'] ) ? max( 1, min( 1000000, absint( $_GET['paged'] ) ) ) : 1;
        $thread = isset( $_GET['thread'] ) ? max( 1, min( 1000000, absint( $_GET['thread'] ) ) ) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $tabs = self::tabs();
        $tab = isset( $tabs[ $tab ] ) ? $tab : 'tickets';
        echo '<div class="wrap"><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Ticketing administration tabs', 'taxocommerce-ticketing-lite' ) . '">';
        foreach ( $tabs as $key => $label ) {
            echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::admin_url( array( 'tab' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        if ( self::notice( $notice ) ) {
            $type = in_array( $notice, array( 'saved', 'created', 'replied' ), true ) ? 'success' : 'warning';
            echo '<div class="notice notice-' . esc_attr( $type ) . '"><p>' . esc_html( self::notice( $notice ) ) . '</p></div>';
        }
        if ( 'autocheck' === $tab ) {
            TCTKL_Check::render();
        } elseif ( 'manual' === $tab ) {
            self::manual();
        } elseif ( 'pro' === $tab ) {
            self::pro();
        } elseif ( $id ) {
            self::one_ticket( $id, $thread );
        } else {
            self::inbox( $status, $page );
        }
        echo '</div>';
    }

    private static function inbox( $status, $page ) {
        $statuses = TCTKL_Store::statuses();
        $status = isset( $statuses[ $status ] ) ? $status : '';
        $rows = TCTKL_Store::inbox( $status, $page );
        echo '<h2>' . esc_html__( 'Ticket inbox', 'taxocommerce-ticketing-lite' ) . '</h2><p>';
        foreach ( array_merge( array( '' => __( 'All', 'taxocommerce-ticketing-lite' ) ), $statuses ) as $key => $label ) {
            echo '<a href="' . esc_url( self::admin_url( array( 'status' => $key ) ) ) . '">' . esc_html( $label ) . '</a> | ';
        }
        echo '</p>';
        if ( null === $rows ) {
            echo '<p role="alert">' . esc_html__( 'Unable to read tickets.', 'taxocommerce-ticketing-lite' ) . '</p>';
            return;
        }
        echo '<table class="widefat striped"><thead><tr><th scope="col">ID</th><th scope="col">' . esc_html__( 'Subject', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">' . esc_html__( 'Requester', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">' . esc_html__( 'Status', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">' . esc_html__( 'Updated', 'taxocommerce-ticketing-lite' ) . ' (UTC)</th></tr></thead><tbody>';
        foreach ( array_slice( $rows, 0, TCTKL_Store::PAGE_SIZE ) as $row ) {
            echo '<tr><td>' . esc_html( $row->id ) . '</td><td><a href="' . esc_url( self::admin_url( array( 'ticket' => $row->id ) ) ) . '">' . esc_html( $row->subject ) . '</a></td><td>' . esc_html( $row->customer_name ) . '<br>' . esc_html( $row->customer_email ) . '</td><td>' . esc_html( $statuses[ $row->status ] ?? $row->status ) . '</td><td>' . esc_html( $row->updated_at ) . '</td></tr>';
        }
        if ( ! $rows ) {
            echo '<tr><td colspan="5">' . esc_html__( 'No tickets found.', 'taxocommerce-ticketing-lite' ) . '</td></tr>';
        }
        echo '</tbody></table>';
        self::pagination( $page, count( $rows ), self::admin_url( array( 'status' => $status ) ), 'paged' );
    }

    private static function one_ticket( $id, $page ) {
        echo '<p><a href="' . esc_url( self::admin_url() ) . '">' . esc_html__( 'Ticket inbox', 'taxocommerce-ticketing-lite' ) . '</a></p>';
        $ticket = TCTKL_Store::ticket( $id );
        if ( ! $ticket ) {
            echo '<p>' . esc_html__( 'Ticket not found.', 'taxocommerce-ticketing-lite' ) . '</p>';
            return;
        }
        echo '<h2>' . esc_html( sprintf( /* translators: 1: ticket number, 2: subject. */ __( 'Ticket #%1$d: %2$s', 'taxocommerce-ticketing-lite' ), $id, $ticket->subject ) ) . '</h2><p>' . esc_html( $ticket->customer_email ) . '</p>';
        self::conversation( $ticket, $page, self::admin_url( array( 'ticket' => $id ) ) );
        self::form( 'tctkl_status' );
        echo '<input type="hidden" name="ticket" value="' . esc_attr( $id ) . '"><label>' . esc_html__( 'Status', 'taxocommerce-ticketing-lite' ) . ' <select name="status">';
        foreach ( TCTKL_Store::statuses() as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '"' . selected( $ticket->status, $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label>';
        submit_button( __( 'Save changes', 'taxocommerce-ticketing-lite' ), 'secondary' );
        echo '</form>';
        if ( 'closed' !== $ticket->status ) {
            self::form( 'tctkl_staff_reply' );
            echo '<input type="hidden" name="ticket" value="' . esc_attr( $id ) . '">';
            self::reply_field();
            submit_button( __( 'Send reply', 'taxocommerce-ticketing-lite' ) );
            echo '</form>';
        }
    }

    private static function manual() {
        echo '<h2>' . esc_html__( 'User Manual', 'taxocommerce-ticketing-lite' ) . '</h2><p>' . esc_html__( 'Publish a WordPress page containing the shortcode below. Use HTTPS and exclude that page and private ticket links from caching.', 'taxocommerce-ticketing-lite' ) . '</p><p><code>[taxocommerce_ticket_form_lite]</code></p>';
        echo '<p>' . esc_html__( 'Open Tickets Lite in the main WordPress menu. Select a ticket, read the conversation, reply or change its status. Customers receive a private link by email to follow and reply to their request.', 'taxocommerce-ticketing-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Notifications use WordPress mail and the site administrator email. A successful mail call does not confirm delivery. Test with a mailbox you control.', 'taxocommerce-ticketing-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Run the functionality check after installation. It uses temporary synthetic records, removes them and sends no email. Download the JSON report if you need support.', 'taxocommerce-ticketing-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Lite and Pro store tickets separately. Deactivation keeps Lite records. Keep private links confidential and manage personal data, retention and backups according to your site privacy policy.', 'taxocommerce-ticketing-lite' ) . '</p>';
    }

    private static function pro() {
        echo '<h2>TaxoCommerce Ticketing Pro</h2><p>' . esc_html__( 'Lite is free, independent and fully functional. Pro is a separate optional plugin for advanced ticket management.', 'taxocommerce-ticketing-lite' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'taxocommerce-ticketing-lite' ) . '</th><th scope="col">Lite</th><th scope="col">Pro</th></tr></thead><tbody>';
        $yes = __( 'Included', 'taxocommerce-ticketing-lite' );
        $no = __( 'Not included', 'taxocommerce-ticketing-lite' );
        $rows = array(
            array( __( 'Ticket inbox, replies and status changes', 'taxocommerce-ticketing-lite' ), $yes, $yes ),
            array( __( 'Public form and private customer links', 'taxocommerce-ticketing-lite' ), $yes, $yes ),
            array( __( 'User manual and functionality check', 'taxocommerce-ticketing-lite' ), $yes, $yes ),
            array( __( 'Custom forms, categories and private attachments', 'taxocommerce-ticketing-lite' ), $no, $yes ),
            array( __( 'Internal tickets, notes, priorities and assignments', 'taxocommerce-ticketing-lite' ), $no, $yes ),
            array( __( 'Activity log', 'taxocommerce-ticketing-lite' ), $no, $yes ),
            array( __( 'Technical manual and code check', 'taxocommerce-ticketing-lite' ), $no, $yes ),
            array( __( 'Optional integration into the TaxoCommerce Core menu', 'taxocommerce-ticketing-lite' ), $no, $yes ),
        );
        foreach ( $rows as $row ) {
            echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
        }
        echo '</tbody></table><p><a href="' . esc_url( 'https://asociacionfocazul.com/taxocommerce-ticketing/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Official plugin page', 'taxocommerce-ticketing-lite' ) . '</a></p>';
    }
}
