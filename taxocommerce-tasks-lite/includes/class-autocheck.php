<?php
/** Read-only validation of the Lite installation and data schema. */

namespace TaxoCommerce\TasksLite;

defined( 'ABSPATH' ) || exit;

final class AutoCheck {
    public static function register() {
        add_action( 'admin_post_tctl_autocheck_run', array( __CLASS__, 'handle_run' ) );
        add_action( 'admin_post_tctl_autocheck_export', array( __CLASS__, 'handle_export' ) );
    }

    private static function allow() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to manage tasks.', 'taxocommerce-tasks-lite' ), '', array( 'response' => 403 ) );
        }
    }

    private static function row( $id, $status, $description ) {
        return array( 'id' => $id, 'status' => $status ? 'pass' : 'fail', 'description' => $description );
    }

    public static function report() {
        global $wpdb;
        $table = Storage::table();
        $rows = array();
        $rows[] = self::row( 'capability', current_user_can( 'manage_options' ), __( 'Administrator capability', 'taxocommerce-tasks-lite' ) );
        $rows[] = self::row( 'schema_version', false !== get_option( 'tctl_db_version', false ), __( 'Database schema version', 'taxocommerce-tasks-lite' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only inspection of a plugin-owned table.
        $exists = $table === (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
        $rows[] = self::row( 'table_exists', $exists, __( 'Private task table exists', 'taxocommerce-tasks-lite' ) );
        if ( $exists ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema inspection requested manually by the administrator.
            $columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
            $required = array( 'id', 'title', 'description', 'status', 'priority', 'start_date', 'due_date', 'completed_at', 'created_at', 'updated_at' );
            $rows[] = self::row( 'columns', ! array_diff( $required, $columns ), __( 'Required task columns are present', 'taxocommerce-tasks-lite' ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only reads a count; never changes records.
            $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
            // translators: %d: Number of task records found in the private Lite table.
            $rows[] = self::row( 'read', '' === $wpdb->last_error, sprintf( __( 'Read task count: %d', 'taxocommerce-tasks-lite' ), $count ) );
        }
        $rows[] = self::row( 'file_storage', is_readable( __DIR__ . '/class-storage.php' ), __( 'Storage component is readable', 'taxocommerce-tasks-lite' ) );
        $rows[] = self::row( 'file_admin', is_readable( __DIR__ . '/class-admin.php' ), __( 'Administration component is readable', 'taxocommerce-tasks-lite' ) );
        $totals = array( 'pass' => 0, 'fail' => 0 );
        foreach ( $rows as $row ) {
            ++$totals[ $row['status'] ];
        }
        return array(
            'plugin' => SLUG,
            'version' => VERSION,
            'generated_at' => gmdate( 'c' ),
            'test_type' => 'functionality',
            'rows' => $rows,
            'totals' => $totals,
        );
    }

    public static function handle_run() {
        self::allow();
        check_admin_referer( 'tctl_autocheck_run' );
        update_option( 'tctl_autocheck_last', self::report(), false );
        wp_safe_redirect( Admin::url( array( 'tab' => 'autocheck' ) ) );
        exit;
    }

    public static function handle_export() {
        self::allow();
        check_admin_referer( 'tctl_autocheck_export' );
        $report = get_option( 'tctl_autocheck_last' );
        if ( ! is_array( $report ) ) {
            wp_die( esc_html__( 'No report available.', 'taxocommerce-tasks-lite' ), '', array( 'response' => 404 ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-tasks-lite-autocheck.json"' );
        echo wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Raw JSON download, never rendered as HTML.
        exit;
    }

    public static function render() {
        self::allow();
        $report = get_option( 'tctl_autocheck_last' );
        echo '<section class="tctl-panel"><h2>' . esc_html__( 'Autocheck', 'taxocommerce-tasks-lite' ) . '</h2>';
        echo '<p class="description">' . esc_html__( 'Read-only checks of the Lite database, components and administrator access. No tasks are modified.', 'taxocommerce-tasks-lite' ) . '</p>';
        echo '<p class="description">' . esc_html__( 'Code Check and advanced diagnostics are available in Tasks Pro.', 'taxocommerce-tasks-lite' ) . '</p>';
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        echo '<input type="hidden" name="action" value="tctl_autocheck_run">';
        wp_nonce_field( 'tctl_autocheck_run' );
        submit_button( __( 'Run autocheck', 'taxocommerce-tasks-lite' ), 'primary', 'submit', false );
        echo '</form>';
        if ( is_array( $report ) ) {
            echo '<p><strong>' . esc_html__( 'Last executed', 'taxocommerce-tasks-lite' ) . ':</strong> ' . esc_html( isset( $report['generated_at'] ) ? $report['generated_at'] : '' ) . '</p>';
            echo '<p>' . esc_html( 'PASS ' . (int) $report['totals']['pass'] . ' / FAIL ' . (int) $report['totals']['fail'] ) . '</p>';
            echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Check', 'taxocommerce-tasks-lite' ) . '</th><th scope="col">' . esc_html__( 'Result', 'taxocommerce-tasks-lite' ) . '</th></tr></thead><tbody>';
            foreach ( $report['rows'] as $row ) {
                $label = 'pass' === $row['status'] ? __( 'Pass', 'taxocommerce-tasks-lite' ) : __( 'Fail', 'taxocommerce-tasks-lite' );
                echo '<tr><td>' . esc_html( $row['description'] ) . '</td><td>' . esc_html( $label ) . '</td></tr>';
            }
            echo '</tbody></table>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
            echo '<input type="hidden" name="action" value="tctl_autocheck_export">';
            wp_nonce_field( 'tctl_autocheck_export' );
            submit_button( __( 'Download JSON', 'taxocommerce-tasks-lite' ), 'secondary', 'submit', false );
            echo '</form>';
        }
        echo '</section>';
    }
}
