<?php
/**
 * Administrator-only independent mailbox UI and form handlers.
 *
 * @package TaxoCommerceMail
 */
defined( 'ABSPATH' ) || exit;
final class TCMAIL_Admin {
    const CAP = 'manage_options';

    public static function activate() {
        // No schema or inbox tables: mail stays at its original provider.
        if ( false === get_option( TCMAIL_Accounts::OPTION, false ) ) {
            update_option( TCMAIL_Accounts::OPTION, array(), false );
        }
    }

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 50 );
        add_action( 'admin_post_tcmail_save', array( __CLASS__, 'save' ) );
        add_action( 'admin_post_tcmail_delete', array( __CLASS__, 'delete' ) );
        add_action( 'admin_post_tcmail_send', array( __CLASS__, 'send' ) );
        add_action( 'admin_post_tcmail_test', array( __CLASS__, 'test' ) );
        add_filter( 'plugin_action_links_' . plugin_basename( TCMAIL_PATH . 'taxocommerce-mail-lite.php' ), array( __CLASS__, 'links' ) );
    }

    public static function links( $links ) {
        array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-mail&tab=accounts' ) ) . '">' . esc_html__( 'Settings', 'taxocommerce-mail-lite' ) . '</a>' );
        return $links;
    }

    public static function menu() {
        $menu_label = __( 'Mail', 'taxocommerce-mail-lite' ) . ' Lite';
        add_menu_page( $menu_label, $menu_label, self::CAP, 'taxocommerce-mail', array( __CLASS__, 'render' ), 'dashicons-email-alt', 55 );
    }

    private static function require_admin( $nonce ) {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-mail-lite' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( $nonce );
    }

    /** Build an authenticated navigation URL (raw, escape only at output). */
    public static function read_url( $args ) {
        $args['_wpnonce'] = wp_create_nonce( 'tcmail_read' );
        return add_query_arg( $args, admin_url( 'admin.php' ) );
    }

    /** Verify permission and the GET nonce before accessing private mailbox data. */
    public static function require_read() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-mail-lite' ), '', array( 'response' => 403 ) );
        }
        if ( ! isset( $_GET['_wpnonce'] ) || ! is_string( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'tcmail_read' ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-mail-lite' ), '', array( 'response' => 403 ) );
        }
    }

    private static function location( $tab = 'accounts', $notice = '' ) {
        $args = array( 'page' => 'taxocommerce-mail', 'tab' => $tab );
        if ( $notice ) {
            $args['tcmail_notice'] = $notice;
        }
        wp_safe_redirect( self::read_url( $args ) );
        exit;
    }

    public static function save() {
        self::require_admin( 'tcmail_save' );
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
        $input = isset( $_POST['account'] ) && is_array( $_POST['account'] )
            ? map_deep( wp_unslash( $_POST['account'] ), 'sanitize_text_field' ) : array();
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Opaque password is never output or logged and is encrypted immediately; sanitizing could change its actual bytes.
        $password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : '';
        $id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $input = TCMAIL_Accounts::basic_defaults( $input );
        self::location( 'accounts', TCMAIL_Accounts::save( $input, $password, $id ) ? 'saved' : 'invalid' );
    }

    public static function delete() {
        self::require_admin( 'tcmail_delete' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
        $id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        self::location( 'accounts', TCMAIL_Accounts::remove( $id ) ? 'removed' : 'invalid' );
    }

    public static function test() {
        self::require_admin( 'tcmail_test' );
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above.
        $id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $account = TCMAIL_Accounts::credentials( $id );
        if ( ! $account ) {
            self::location( 'accounts', 'invalid' );
        }
        $imap = new TCMAIL_IMAP();
        try {
            $imap->connect( $account );
            $notice = 'connected';
        } catch ( RuntimeException $error ) {
            $notice = 'connection_failed';
        } finally {
            $imap->disconnect();
        }
        self::location( 'accounts', $notice );
    }

    public static function send() {
        self::require_admin( 'tcmail_send' );
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified above.
        $id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $to = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_email( wp_unslash( $_POST['to'] ) ) : '';
        $subject = isset( $_POST['subject'] ) && is_string( $_POST['subject'] ) ? sanitize_text_field( wp_unslash( $_POST['subject'] ) ) : '';
        $body = isset( $_POST['message'] ) && is_string( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        $account = TCMAIL_Accounts::credentials( $id );
        if ( ! $account ) {
            self::location( 'compose', 'invalid' );
        }
        $success = TCMAIL_SMTP::send( $account, $to, $subject, $body );
        self::location( 'compose', $success ? 'sent' : 'send_failed' );
    }

    private static function account_selector( $tab, $selected ) {
        $accounts = TCMAIL_Accounts::public_list();
        echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '">';
        echo '<input type="hidden" name="page" value="taxocommerce-mail"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
        wp_nonce_field( 'tcmail_read', '_wpnonce', false );
        echo '<label for="tcmail_active">' . esc_html__( 'Mailbox', 'taxocommerce-mail-lite' ) . '</label> ';
        echo '<select id="tcmail_active" name="account">';
        foreach ( $accounts as $account ) {
            echo '<option value="' . esc_attr( $account['id'] ) . '" ' . selected( $selected, $account['id'], false ) . '>' . esc_html( $account['name'] . ' (' . $account['email'] . ')' ) . '</option>';
        }
        echo '</select> ';
        submit_button( __( 'Open', 'taxocommerce-mail-lite' ), 'secondary', 'submit', false );
        echo '</form>';
    }

    private static function selected_account() {
        self::require_read();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET nonce and capability verified immediately above.
        $id = isset( $_GET['account'] ) && is_string( $_GET['account'] ) ? sanitize_text_field( wp_unslash( $_GET['account'] ) ) : '';
        $list = TCMAIL_Accounts::public_list();
        if ( ! $id && $list ) {
            $id = $list[0]['id'];
        }
        return $id ? TCMAIL_Accounts::credentials( $id ) : false;
    }

    private static function list_accounts() {
        echo '<h2>' . esc_html__( 'Mail accounts', 'taxocommerce-mail-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Add existing hosting mailboxes. Mailbox creation and passwords are managed by your provider, not WordPress. Enter the exact secure hosts from your provider settings.', 'taxocommerce-mail-lite' ) . '</p>';
        $accounts = TCMAIL_Accounts::public_list();
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'Address', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'IMAP server', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'SMTP server', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'Actions', 'taxocommerce-mail-lite' ) . '</th></tr></thead><tbody>';
        foreach ( $accounts as $item ) {
            echo '<tr><td>' . esc_html( $item['name'] ) . '</td><td>' . esc_html( $item['email'] ) . '</td><td>' . esc_html( $item['imap_host'] ) . ':993</td><td>' . esc_html( $item['smtp_host'] ) . ':' . esc_html( (string) $item['smtp_port'] ) . '</td><td>';
            echo '<a class="button button-small" href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'accounts', 'edit' => $item['id'] ) ) ) . '">' . esc_html__( 'Edit', 'taxocommerce-mail-lite' ) . '</a> ';
            echo '<a class="button button-small" href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'inbox', 'account' => $item['id'] ) ) ) . '">' . esc_html__( 'Inbox', 'taxocommerce-mail-lite' ) . '</a> ';
            echo '<form method="post" style="display:inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcmail_test"><input type="hidden" name="id" value="' . esc_attr( $item['id'] ) . '">';
            wp_nonce_field( 'tcmail_test' );
            echo '<button class="button button-small" type="submit">' . esc_html__( 'Test IMAP', 'taxocommerce-mail-lite' ) . '</button></form> ';
            echo '<form method="post" style="display:inline" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcmail_delete"><input type="hidden" name="id" value="' . esc_attr( $item['id'] ) . '">';
            wp_nonce_field( 'tcmail_delete' );
            echo '<button class="button button-small" type="submit" onclick="return confirm(' . esc_attr( wp_json_encode( __( 'Remove this account from WordPress? Messages remain on the mail server.', 'taxocommerce-mail-lite' ) ) ) . ')">' . esc_html__( 'Remove', 'taxocommerce-mail-lite' ) . '</button></form>';
            echo '</td></tr>';
        }
        if ( ! $accounts ) {
            echo '<tr><td colspan="5">' . esc_html__( 'No mailboxes configured.', 'taxocommerce-mail-lite' ) . '</td></tr>';
        }
        echo '</tbody></table>';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Presence check only; the edit request is verified before reading its value.
        if ( isset( $_GET['edit'] ) ) {
            self::require_read();
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Edit request nonce verified when supplied.
        $edit = isset( $_GET['edit'] ) && is_string( $_GET['edit'] ) ? sanitize_text_field( wp_unslash( $_GET['edit'] ) ) : '';
        $selected = array();
        foreach ( $accounts as $item ) {
            if ( $edit === $item['id'] ) {
                $selected = $item;
                break;
            }
        }
        echo '<h3>' . esc_html( $selected ? __( 'Edit mailbox', 'taxocommerce-mail-lite' ) : __( 'Add mailbox', 'taxocommerce-mail-lite' ) ) . '</h3>';
        if ( ! TCMAIL_Accounts::ready() ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'OpenSSL AES-256-GCM is required for encrypted credential storage. No account can be saved.', 'taxocommerce-mail-lite' ) . '</p></div>';
            return;
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcmail_save"><input type="hidden" name="id" value="' . esc_attr( $selected ? $selected['id'] : '' ) . '">';
        wp_nonce_field( 'tcmail_save' );
        echo '<p>' . esc_html__( 'Quick setup: enter your full mailbox email address, password and the secure IMAP server from your hosting provider.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="tcmail_username">' . esc_html__( 'Email / username', 'taxocommerce-mail-lite' ) . '</label></th><td><input id="tcmail_username" class="regular-text" type="email" name="account[username]" maxlength="190" autocomplete="username" value="' . esc_attr( $selected ? $selected['username'] : '' ) . '" required></td></tr>';
        echo '<tr><th scope="row"><label for="tcmail_pass">' . esc_html__( 'Mailbox password', 'taxocommerce-mail-lite' ) . '</label></th><td><input id="tcmail_pass" type="password" name="password" autocomplete="new-password" class="regular-text" ' . ( $selected ? '' : 'required' ) . '>';
        echo '<p class="description">' . esc_html__( 'The password remains hidden. Leave blank when editing to keep the saved encrypted password.', 'taxocommerce-mail-lite' ) . '</p></td></tr>';
        echo '<tr><th scope="row"><label for="tcmail_imap_host">' . esc_html__( 'Incoming mail server (IMAP SSL 993)', 'taxocommerce-mail-lite' ) . '</label></th><td><input id="tcmail_imap_host" class="regular-text" type="text" name="account[imap_host]" maxlength="253" value="' . esc_attr( $selected ? $selected['imap_host'] : '' ) . '" required>';
        echo '<p class="description">' . esc_html__( 'Copy the SSL/TLS host name exactly as shown by your mail hosting provider. Do not include https:// or a port.', 'taxocommerce-mail-lite' ) . '</p></td></tr>';
        echo '</tbody></table>';
        echo '<details><summary>' . esc_html__( 'Advanced details (optional)', 'taxocommerce-mail-lite' ) . '</summary>';
        echo '<p>' . esc_html__( 'These values are optional for receiving messages. SMTP defaults to the same server, port 465. Change them only if your provider gives different settings.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<table class="form-table"><tbody>';
        foreach ( array(
            'name' => __( 'Display name', 'taxocommerce-mail-lite' ),
            'email' => __( 'Sender email (defaults to username)', 'taxocommerce-mail-lite' ),
            'smtp_host' => __( 'Outgoing mail server (SMTP)', 'taxocommerce-mail-lite' ),
        ) as $key => $label ) {
            echo '<tr><th scope="row"><label for="tcmail_' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input id="tcmail_' . esc_attr( $key ) . '" class="regular-text" type="' . ( 'email' === $key ? 'email' : 'text' ) . '" name="account[' . esc_attr( $key ) . ']" maxlength="253" value="' . esc_attr( $selected && isset( $selected[ $key ] ) ? $selected[ $key ] : '' ) . '"></td></tr>';
        }
        echo '<tr><th scope="row"><label for="tcmail_port">' . esc_html__( 'SMTP encrypted port', 'taxocommerce-mail-lite' ) . '</label></th><td><select name="account[smtp_port]" id="tcmail_port">';
        foreach ( array( 465 => '465 — SSL/TLS', 587 => '587 — STARTTLS' ) as $port => $label ) {
            echo '<option value="' . esc_attr( (string) $port ) . '" ' . selected( $selected ? (int) $selected['smtp_port'] : 465, $port, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></td></tr></tbody></table></details>';
        submit_button( $selected ? __( 'Update mailbox', 'taxocommerce-mail-lite' ) : __( 'Add mailbox', 'taxocommerce-mail-lite' ) );
        echo '</form>';
    }

    private static function inbox() {
        self::require_read();
        $account = self::selected_account();
        if ( ! $account ) {
            echo '<p>' . esc_html__( 'Add and select a mailbox first.', 'taxocommerce-mail-lite' ) . '</p>';
            return;
        }
        self::account_selector( 'inbox', $account['id'] );
        echo '<h2>' . esc_html__( 'Inbox', 'taxocommerce-mail-lite' ) . ' — ' . esc_html( $account['email'] ) . '</h2>';
        echo '<p>' . esc_html__( 'Read inbox messages without changing their read status. Emails remain on your provider server.', 'taxocommerce-mail-lite' ) . '</p>';
        $imap = new TCMAIL_IMAP();
        try {
            $imap->connect( $account );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET nonce and capability verified at the start of inbox().
            $uid = isset( $_GET['uid'] ) && is_string( $_GET['uid'] ) ? absint( wp_unslash( $_GET['uid'] ) ) : 0;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- GET nonce and capability verified at the start of inbox().
            $page = isset( $_GET['mail_page'] ) && is_string( $_GET['mail_page'] ) ? max( 1, absint( wp_unslash( $_GET['mail_page'] ) ) ) : 1;
            $pages = $imap->inbox_page_count();
            $page = min( $page, $pages );
            if ( $uid ) {
                $message = $imap->message( $uid );
                echo '<p><a href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'inbox', 'account' => $account['id'], 'mail_page' => $page ) ) ) . '">' . esc_html__( 'Back to inbox', 'taxocommerce-mail-lite' ) . '</a></p>';
                echo '<h3>' . esc_html( $message['subject'] ) . '</h3>';
                echo '<p><strong>' . esc_html__( 'From', 'taxocommerce-mail-lite' ) . ':</strong> ' . esc_html( $message['from'] ) . ' · ' . esc_html( $message['date'] ) . '</p>';
                echo '<div style="max-width:900px;white-space:pre-wrap;word-wrap:break-word;background:white;padding:18px;border:1px solid #ccc">' . esc_html( $message['body'] ) . '</div>';
                $reply = self::address_from_header( $message['reply_to'] );
                if ( $reply ) {
                    echo '<p><a class="button button-primary" href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'compose', 'account' => $account['id'], 'to' => $reply, 're' => $message['subject'] ) ) ) . '">' . esc_html__( 'Reply', 'taxocommerce-mail-lite' ) . '</a></p>';
                }
            } else {
                $messages = $imap->inbox( $page );
                echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'From', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'Subject', 'taxocommerce-mail-lite' ) . '</th><th>' . esc_html__( 'Date', 'taxocommerce-mail-lite' ) . '</th></tr></thead><tbody>';
                foreach ( $messages as $row ) {
                    $link = self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'inbox', 'account' => $account['id'], 'uid' => $row['uid'], 'mail_page' => $page ) );
                    echo '<tr><td>' . esc_html( $row['from'] ) . '</td><td><a href="' . esc_url( $link ) . '">' . esc_html( $row['subject'] ) . '</a></td><td>' . esc_html( $row['date'] ) . '</td></tr>';
                }
                if ( ! $messages ) {
                    echo '<tr><td colspan="3">' . esc_html__( 'No messages found.', 'taxocommerce-mail-lite' ) . '</td></tr>';
                }
                echo '</tbody></table>';
                if ( $pages > 1 ) {
                    $base = self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'inbox', 'account' => $account['id'], 'mail_page' => 999999999 ) );
                    $links = paginate_links( array(
                        'base' => str_replace( '999999999', '%#%', $base ),
                        'format' => '',
                        'current' => $page,
                        'total' => $pages,
                        'type' => 'list',
                    ) );
                    echo '<div class="tablenav-pages">' . wp_kses_post( $links ?? '' ) . '</div>';
                }
            }
        } catch ( RuntimeException $error ) {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'Unable to read this inbox. Check the server, credentials and TLS certificate using Test IMAP. Message details are not stored.', 'taxocommerce-mail-lite' ) . '</p></div>';
        } finally {
            $imap->disconnect();
        }
    }

    private static function address_from_header( $header ) {
        if ( preg_match( '/<([^<>]+)>/', $header, $matches ) ) {
            $header = $matches[1];
        }
        $email = sanitize_email( trim( $header ) );
        return is_email( $email ) ? $email : '';
    }

    private static function compose() {
        self::require_read();
        $account = self::selected_account();
        if ( ! $account ) {
            echo '<p>' . esc_html__( 'Add and select a mailbox first.', 'taxocommerce-mail-lite' ) . '</p>';
            return;
        }
        self::account_selector( 'compose', $account['id'] );
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET nonce and capability verified at the start of compose().
        $to = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? sanitize_email( wp_unslash( $_GET['to'] ) ) : '';
        $subject = isset( $_GET['re'] ) && is_string( $_GET['re'] ) ? sanitize_text_field( wp_unslash( $_GET['re'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( $subject && 0 !== stripos( $subject, 'Re:' ) ) {
            $subject = 'Re: ' . $subject;
        }
        echo '<h2>' . esc_html__( 'Compose email', 'taxocommerce-mail-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Sending from:', 'taxocommerce-mail-lite' ) . ' <strong>' . esc_html( $account['email'] ) . '</strong></p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tcmail_send"><input type="hidden" name="id" value="' . esc_attr( $account['id'] ) . '">';
        wp_nonce_field( 'tcmail_send' );
        echo '<table class="form-table"><tr><th scope="row"><label for="tcmail_to">' . esc_html__( 'To', 'taxocommerce-mail-lite' ) . '</label></th><td><input id="tcmail_to" name="to" type="email" class="regular-text" maxlength="190" required value="' . esc_attr( $to ) . '"></td></tr>';
        echo '<tr><th scope="row"><label for="tcmail_subject">' . esc_html__( 'Subject', 'taxocommerce-mail-lite' ) . '</label></th><td><input id="tcmail_subject" name="subject" class="large-text" maxlength="250" required value="' . esc_attr( $subject ) . '"></td></tr>';
        echo '<tr><th scope="row"><label for="tcmail_body">' . esc_html__( 'Message (plain text)', 'taxocommerce-mail-lite' ) . '</label></th><td><textarea id="tcmail_body" name="message" rows="12" maxlength="40000" class="large-text" required></textarea></td></tr></table>';
        submit_button( __( 'Send email', 'taxocommerce-mail-lite' ) );
        echo '</form>';
    }

    /**
     * Informational comparison only; Pro is a separate future add-on, not
     * functionality hidden or remotely activated in the free Lite package.
     */
    private static function pro_information() {
        echo '<div style="max-width:920px"><h2>TaxoCommerce Mail Pro</h2>';
        echo '<p><strong>' . esc_html__( 'Manage your professional email without leaving WordPress.', 'taxocommerce-mail-lite' ) . '</strong></p>';
        echo '<p>' . esc_html__( 'Find conversations, organize messages by project or customer, and keep track of sent email. Mail Pro adds advanced tools to the basic mail client.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<h3 id="tcmail-edition-comparison">' . esc_html__( 'Compare editions', 'taxocommerce-mail-lite' ) . '</h3>';
        echo '<table class="widefat striped" aria-labelledby="tcmail-edition-comparison"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'taxocommerce-mail-lite' ) . '</th><th scope="col">Lite</th><th scope="col">Pro</th></tr></thead><tbody>';
        $included = __( 'Included', 'taxocommerce-mail-lite' );
        $not_included = __( 'Not included', 'taxocommerce-mail-lite' );
        $rows = array(
            array( __( 'Mail accounts', 'taxocommerce-mail-lite' ), $included, $included ),
            array( __( 'Inbox navigation', 'taxocommerce-mail-lite' ), __( '20 messages per page', 'taxocommerce-mail-lite' ), __( '20 messages per page', 'taxocommerce-mail-lite' ) ),
            array( __( 'Sent messages and server-side folders', 'taxocommerce-mail-lite' ), $not_included, $included ),
            array( __( 'Search messages on the mail server', 'taxocommerce-mail-lite' ), $not_included, $included ),
            array( __( 'Create and rename personal folders', 'taxocommerce-mail-lite' ), $not_included, $included ),
            array( __( 'Move up to 20 selected messages, trash and restore', 'taxocommerce-mail-lite' ), $not_included, $included ),
            array( __( 'User manual and functionality check with JSON report', 'taxocommerce-mail-lite' ), $included, $included ),
            array( __( 'Technical manual and code check', 'taxocommerce-mail-lite' ), $not_included, $included ),
            array( __( 'Optional integration into the TaxoCommerce Core menu', 'taxocommerce-mail-lite' ), $not_included, $included ),
        );
        foreach ( $rows as $row ) {
            echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<h3>' . esc_html__( 'Installation and compatibility', 'taxocommerce-mail-lite' ) . '</h3>';
        echo '<p>' . esc_html__( 'Pro is a separate plugin and does not require Lite, Core or WooCommerce. Configure its mailboxes separately. WordPress 6.7 or later and PHP 7.4 or later are required.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Messages remain on the mail server. Moving messages requires IMAP MOVE support; saving sent copies requires an available Sent folder. Validate your mailbox before regular use. No permanent deletion or background synchronization is provided.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Lite remains free and fully functional. No purchase or upgrade is required. Pro is currently a test release; live mailbox validation and commercial availability are not yet confirmed.', 'taxocommerce-mail-lite' ) . '</p>';
        echo '<p><a href="' . esc_url( 'https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-mail-pro' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Explore Mail Pro documentation', 'taxocommerce-mail-lite' ) . '</a></p>';
        echo '</div>';
    }

    public static function render() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Permission denied.', 'taxocommerce-mail-lite' ), '', array( 'response' => 403 ) );
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only navigation and display of notices.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'inbox';
        $notice = isset( $_GET['tcmail_notice'] ) && is_string( $_GET['tcmail_notice'] ) ? sanitize_key( wp_unslash( $_GET['tcmail_notice'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        // A bare menu visit must not retrieve private mail. Offer a signed link;
        // never mint a fresh nonce for caller-supplied mailbox parameters.
        $private_tab = ! in_array( $tab, array( 'accounts', 'autocheck', 'manual', 'technical', 'pro' ), true ) || 'compose' === $tab;
        if ( $private_tab ) {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Presence checks only; no private data is accessed here.
            if ( ! isset( $_GET['_wpnonce'] ) && ! isset( $_GET['account'] ) && ! isset( $_GET['uid'] ) && ! isset( $_GET['mail_page'] ) && ! isset( $_GET['folder'] ) && ! isset( $_GET['search'] ) && ! isset( $_GET['to'] ) && ! isset( $_GET['re'] ) ) {
                echo '<div class="wrap"><p><a class="button button-primary" href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => $tab ) ) ) . '">' . esc_html__( 'Open', 'taxocommerce-mail-lite' ) . '</a></p><p><a href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => 'accounts' ) ) ) . '">' . esc_html__( 'Accounts', 'taxocommerce-mail-lite' ) . '</a></p></div>';
                return;
            }
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            self::require_read();
        }
        // The standalone three-zone family header already renders the full Lite name.
        echo '<div class="wrap">';
        $tabs = array( 'inbox' => __( 'Inbox', 'taxocommerce-mail-lite' ), 'compose' => __( 'Compose', 'taxocommerce-mail-lite' ), 'accounts' => __( 'Accounts', 'taxocommerce-mail-lite' ), 'autocheck' => __( 'Autocheck', 'taxocommerce-mail-lite' ), 'manual' => __( 'User manual', 'taxocommerce-mail-lite' ), 'pro' => 'Pro' );
        echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Mail sections', 'taxocommerce-mail-lite' ) . '">';
        foreach ( $tabs as $key => $label ) {
            echo '<a href="' . esc_url( self::read_url( array( 'page' => 'taxocommerce-mail', 'tab' => $key ) ) ) . '" class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '">' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        $notices = array(
            'saved' => __( 'Mailbox settings saved.', 'taxocommerce-mail-lite' ),
            'removed' => __( 'Mailbox disconnected from WordPress. Server messages were not deleted.', 'taxocommerce-mail-lite' ),
            'invalid' => __( 'Invalid data, missing password or encryption unavailable. Account was not saved.', 'taxocommerce-mail-lite' ),
            'connected' => __( 'IMAP connection succeeded. SMTP delivery has not been tested.', 'taxocommerce-mail-lite' ),
            'connection_failed' => __( 'IMAP connection failed. Check your host, credentials, certificate and server access.', 'taxocommerce-mail-lite' ),
            'sent' => __( 'SMTP server accepted the message. Delivery to the recipient cannot be guaranteed.', 'taxocommerce-mail-lite' ),
            'send_failed' => __( 'SMTP send failed. Check account settings and SMTP restrictions.', 'taxocommerce-mail-lite' ),
        );
        if ( isset( $notices[ $notice ] ) ) {
            echo '<div class="notice notice-' . ( in_array( $notice, array( 'saved', 'removed', 'connected', 'sent' ), true ) ? 'success' : 'error' ) . '"><p>' . esc_html( $notices[ $notice ] ) . '</p></div>';
        }
        if ( 'accounts' === $tab ) {
            self::list_accounts();
        } elseif ( 'compose' === $tab ) {
            self::compose();
        } elseif ( 'autocheck' === $tab ) {
            TCMAIL_Autocheck::render();
        } elseif ( 'manual' === $tab || 'technical' === $tab ) {
            TCMAIL_Autocheck::manual();
        } elseif ( 'pro' === $tab ) {
            self::pro_information();
        } else {
            self::inbox();
        }
        echo '</div>';
    }
}
