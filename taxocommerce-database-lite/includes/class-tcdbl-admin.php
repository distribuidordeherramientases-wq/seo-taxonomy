<?php
/**
 * Standalone administration, user documentation and read-only functional checks.
 *
 * @package TaxoCommerceDatabaseLite
 */
defined( 'ABSPATH' ) || exit;

final class TCDBL_Admin {
    const SLUG = 'taxocommerce-database-lite';
    const CAP = 'manage_options';

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
        add_action( 'admin_post_tcdbl_clean', array( __CLASS__, 'clean' ) );
        add_action( 'admin_post_tcdbl_export', array( 'TCDBL_Export', 'download' ) );
        add_action( 'admin_post_tcdbl_check', array( __CLASS__, 'check' ) );
        add_action( 'admin_post_tcdbl_json', array( __CLASS__, 'json' ) );
    }

    public static function menu() {
        $title = __( 'Database Lite', 'taxocommerce-database-lite' );
        add_menu_page( $title, $title, self::CAP, self::SLUG, array( __CLASS__, 'render' ), 'dashicons-database', 58 );
    }

    public static function assets( $hook ) {
        if ( 'toplevel_page_' . self::SLUG === $hook ) {
            wp_enqueue_style( 'tcdbl-admin', plugins_url( 'assets/admin.css', dirname( __DIR__ ) . '/taxocommerce-database-lite.php' ), array(), TCDBL_VERSION );
        }
    }

    private static function permission() {
        if ( ! current_user_can( self::CAP ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-database-lite' ), '', array( 'response' => 403 ) );
        }
    }

    private static function url( $tab ) {
        return add_query_arg( array( 'page' => self::SLUG, 'tab' => $tab ), admin_url( 'admin.php' ) );
    }

    public static function tabs() {
        return array(
            'cleanup' => __( 'Database cleanup', 'taxocommerce-database-lite' ),
            'export' => __( 'Export database', 'taxocommerce-database-lite' ),
            'autocheck' => __( 'Autocheck', 'taxocommerce-database-lite' ),
            'manual' => __( 'User manual', 'taxocommerce-database-lite' ),
            'pro' => 'Pro',
        );
    }

    public static function render() {
        self::permission();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'cleanup';
        $tabs = self::tabs();
        if ( ! isset( $tabs[ $tab ] ) ) {
            $tab = 'cleanup';
        }
        echo '<div class="wrap tcdbl-wrap"><nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Database Lite', 'taxocommerce-database-lite' ) . '">';
        foreach ( $tabs as $key => $label ) {
            echo '<a class="nav-tab' . ( $key === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $key ) ) . '"' . ( $key === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
        switch ( $tab ) {
            case 'export':
                self::render_export();
                break;
            case 'autocheck':
                self::render_check();
                break;
            case 'manual':
                self::manual();
                break;
            case 'pro':
                self::pro();
                break;
            default:
                self::render_cleanup();
        }
        echo '</div>';
    }

    private static function form( $action ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
        wp_nonce_field( $action );
    }

    private static function render_cleanup() {
        echo '<h2>' . esc_html__( 'Database cleanup', 'taxocommerce-database-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Check the indicators before cleaning. Make a complete backup with your hosting provider before deleting data. The five-table export is not a complete backup.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Each confirmed request processes up to 100 candidates. Repeat as needed until the count is zero. There is no total usage limit and no automatic cleanup.', 'taxocommerce-database-lite' ) . '</p>';
        $result = get_user_meta( get_current_user_id(), '_tcdbl_last_cleanup', true );
        if ( is_array( $result ) ) {
            delete_user_meta( get_current_user_id(), '_tcdbl_last_cleanup' );
            if ( ! empty( $result['error'] ) ) {
                echo '<div class="notice notice-error"><p>' . esc_html__( 'Cleanup failed or was interrupted. Refresh the indicators before trying again.', 'taxocommerce-database-lite' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-' . ( $result['removed'] === $result['checked'] ? 'success' : 'warning' ) . '"><p>';
                echo esc_html__( 'Checked:', 'taxocommerce-database-lite' ) . ' ' . esc_html( number_format_i18n( $result['checked'] ) ) . ' · ';
                echo esc_html__( 'Removed:', 'taxocommerce-database-lite' ) . ' ' . esc_html( number_format_i18n( $result['removed'] ) ) . ' · ';
                echo esc_html__( 'Remaining:', 'taxocommerce-database-lite' ) . ' ' . esc_html( number_format_i18n( $result['remaining'] ) );
                echo '</p></div>';
            }
        }
        $labels = TCDBL_Data::labels();
        $metrics = TCDBL_Data::metrics();
        echo '<div class="tcdbl-kpis">';
        foreach ( $labels as $key => $label ) {
            $item = $metrics[ $key ];
            echo '<div class="tcdbl-kpi"><strong>' . esc_html( self::metric_text( $item ) ) . '</strong><span>' . esc_html( $label ) . '</span></div>';
        }
        echo '</div><h2>' . esc_html__( 'Cleanup actions', 'taxocommerce-database-lite' ) . '</h2>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Data', 'taxocommerce-database-lite' ) . '</th><th scope="col">' . esc_html__( 'Found', 'taxocommerce-database-lite' ) . '</th><th scope="col">' . esc_html__( 'Action', 'taxocommerce-database-lite' ) . '</th></tr></thead><tbody>';
        foreach ( TCDBL_Data::actions() as $key ) {
            $metric = $metrics[ $key ];
            echo '<tr><th scope="row">' . esc_html( $labels[ $key ] ) . '</th><td>' . esc_html( self::metric_text( $metric ) ) . '</td><td>';
            if ( 'ok' === $metric['status'] && $metric['value'] > 0 ) {
                self::form( 'tcdbl_clean' );
                echo '<input type="hidden" name="cleanup" value="' . esc_attr( $key ) . '"><label><input type="checkbox" name="confirm" value="1" required> ' . esc_html__( 'Confirm permanent deletion', 'taxocommerce-database-lite' ) . '</label> ';
                submit_button( __( 'Clean next batch', 'taxocommerce-database-lite' ), 'secondary', 'submit', false );
                echo '</form>';
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>' . esc_html__( 'The other seven indicators are informational. Optional WooCommerce and Action Scheduler tables are not required. A network administrator is required for global user metadata on multisite.', 'taxocommerce-database-lite' ) . '</p>';
    }

    private static function metric_text( $item ) {
        if ( 'ok' === $item['status'] ) {
            return number_format_i18n( $item['value'] );
        }
        return 'skip' === $item['status'] ? __( 'Not applicable', 'taxocommerce-database-lite' ) : __( 'Read error', 'taxocommerce-database-lite' );
    }

    public static function clean() {
        self::permission();
        check_admin_referer( 'tcdbl_clean' );
        $key = isset( $_POST['cleanup'] ) && is_string( $_POST['cleanup'] ) ? sanitize_key( wp_unslash( $_POST['cleanup'] ) ) : '';
        $confirm = isset( $_POST['confirm'] ) && is_string( $_POST['confirm'] ) ? sanitize_key( wp_unslash( $_POST['confirm'] ) ) : '';
        if ( '1' !== $confirm || ! in_array( $key, TCDBL_Data::actions(), true ) ) {
            wp_die( esc_html__( 'Invalid cleanup or missing confirmation.', 'taxocommerce-database-lite' ), '', array( 'response' => 400 ) );
        }
        try {
            $result = TCDBL_Data::clean( $key );
        } catch ( Throwable $error ) {
            $result = array( 'error' => true );
        }
        update_user_meta( get_current_user_id(), '_tcdbl_last_cleanup', $result );
        wp_safe_redirect( self::url( 'cleanup' ) );
        exit;
    }

    private static function render_export() {
        echo '<h2>' . esc_html__( 'Export database', 'taxocommerce-database-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Download SQL structure and data for the five WordPress content and taxonomy tables, individually or together. No usage quota. The actual site prefix is used.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<p>' . esc_html__( 'Exports may contain private content and metadata. Store them securely. This is not a complete backup or a consistent snapshot of a changing database. No restore or import is included.', 'taxocommerce-database-lite' ) . '</p>';
        self::form( 'tcdbl_export' );
        echo '<label for="tcdbl-table">' . esc_html__( 'Tables to export', 'taxocommerce-database-lite' ) . '</label> <select id="tcdbl-table" name="table"><option value="all">' . esc_html__( 'All five content and taxonomy tables', 'taxocommerce-database-lite' ) . '</option>';
        foreach ( TCDBL_Export::tables() as $key => $definition ) {
            echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $definition[0] ) . '</option>';
        }
        echo '</select>';
        submit_button( __( 'Download SQL', 'taxocommerce-database-lite' ) );
        echo '</form>';
        echo '<p>' . esc_html__( 'Use only files ending with EXPORT COMPLETE. For a reliable backup of the entire site, use your hosting backup tool.', 'taxocommerce-database-lite' ) . '</p>';
    }

    public static function report() {
        $rows = array();
        $labels = TCDBL_Data::labels();
        foreach ( TCDBL_Data::metrics() as $key => $metric ) {
            $rows[] = array( 'check' => $key, 'label' => $labels[ $key ], 'status' => $metric['status'], 'details' => self::metric_text( $metric ) );
        }
        foreach ( TCDBL_Export::tables() as $key => $definition ) {
            try {
                TCDBL_Export::schema( $definition[0] );
                $status = 'ok';
            } catch ( Throwable $error ) {
                $status = 'error';
            }
            $rows[] = array( 'check' => 'export_' . $key, 'label' => $definition[0], 'status' => $status, 'details' => 'ok' === $status ? __( 'Table schema can be read.', 'taxocommerce-database-lite' ) : __( 'Table schema cannot be read.', 'taxocommerce-database-lite' ) );
        }
        $registered = has_action( 'admin_post_tcdbl_clean' ) && has_action( 'admin_post_tcdbl_export' ) && has_action( 'admin_post_tcdbl_json' );
        $rows[] = array( 'check' => 'registered_actions', 'label' => __( 'Registered actions', 'taxocommerce-database-lite' ), 'status' => $registered ? 'ok' : 'error', 'details' => $registered ? __( 'Cleanup and export handlers are registered.', 'taxocommerce-database-lite' ) : __( 'A handler is missing.', 'taxocommerce-database-lite' ) );
        $totals = array( 'ok' => 0, 'error' => 0, 'skip' => 0 );
        foreach ( $rows as $row ) {
            ++$totals[ $row['status'] ];
        }
        return array( 'plugin' => self::SLUG, 'version' => TCDBL_VERSION, 'executed_at' => gmdate( 'c' ), 'read_only' => true, 'totals' => $totals, 'rows' => $rows );
    }

    public static function check() {
        self::permission();
        check_admin_referer( 'tcdbl_check' );
        update_user_meta( get_current_user_id(), '_tcdbl_functional_report', self::report() );
        wp_safe_redirect( self::url( 'autocheck' ) );
        exit;
    }

    private static function render_check() {
        echo '<h2>' . esc_html__( 'Functionality check', 'taxocommerce-database-lite' ) . '</h2><p>' . esc_html__( 'Read-only check of the 17 indicators, five table schemas and registered handlers. No data is deleted or exported by this check.', 'taxocommerce-database-lite' ) . '</p>';
        self::form( 'tcdbl_check' );
        submit_button( __( 'Run functionality check', 'taxocommerce-database-lite' ) );
        echo '</form>';
        $report = get_user_meta( get_current_user_id(), '_tcdbl_functional_report', true );
        if ( ! is_array( $report ) ) {
            return;
        }
        echo '<p>' . esc_html__( 'Last execution (UTC):', 'taxocommerce-database-lite' ) . ' ' . esc_html( $report['executed_at'] ) . '</p><p>OK ' . esc_html( $report['totals']['ok'] ) . ' / ERROR ' . esc_html( $report['totals']['error'] ) . ' / SKIP ' . esc_html( $report['totals']['skip'] ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Check', 'taxocommerce-database-lite' ) . '</th><th scope="col">' . esc_html__( 'Status', 'taxocommerce-database-lite' ) . '</th><th scope="col">' . esc_html__( 'Details', 'taxocommerce-database-lite' ) . '</th></tr></thead><tbody>';
        foreach ( $report['rows'] as $row ) {
            echo '<tr><th scope="row">' . esc_html( $row['label'] ) . '</th><td>' . esc_html( $row['status'] ) . '</td><td>' . esc_html( $row['details'] ) . '</td></tr>';
        }
        echo '</tbody></table>';
        self::form( 'tcdbl_json' );
        submit_button( __( 'Download JSON report', 'taxocommerce-database-lite' ), 'secondary' );
        echo '</form>';
    }

    public static function json() {
        self::permission();
        check_admin_referer( 'tcdbl_json' );
        $report = get_user_meta( get_current_user_id(), '_tcdbl_functional_report', true );
        if ( ! is_array( $report ) ) {
            wp_die( esc_html__( 'Run the functionality check first.', 'taxocommerce-database-lite' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-database-lite-autocheck-' . gmdate( 'Ymd-His' ) . '.json"' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, encoded with the WordPress JSON API.
        echo wp_json_encode( $report, JSON_PRETTY_PRINT );
        exit;
    }

    private static function manual() {
        echo '<h2>' . esc_html__( 'User manual', 'taxocommerce-database-lite' ) . '</h2>';
        echo '<p>' . esc_html__( 'Install and activate Database Lite from the WordPress plugin screen. Open Database Lite in the main menu. No other plugin or WooCommerce is required.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<h3>' . esc_html__( 'Database cleanup', 'taxocommerce-database-lite' ) . '</h3><p>' . esc_html__( 'Review the 17 counts. Back up your site, select the confirmation for a cleanup action and process batches until no candidates remain. Deletion is permanent. Media, orders and recent auto-drafts are excluded from content deletion.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<h3>' . esc_html__( 'Export database', 'taxocommerce-database-lite' ) . '</h3><p>' . esc_html__( 'Choose an individual table or all five tables and download the SQL file. Check the completion marker and keep the file private. The file does not include all database tables, users, options or media files.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<h3>' . esc_html__( 'Functionality check', 'taxocommerce-database-lite' ) . '</h3><p>' . esc_html__( 'Run the read-only check after installation. Review failures and download the JSON report for support. Skipped checks indicate optional tables or network permissions, not a plugin failure.', 'taxocommerce-database-lite' ) . '</p>';
    }

    private static function pro() {
        echo '<h2>TaxoCommerce Database Pro</h2><p>' . esc_html__( 'Lite is free, independent and fully functional. Pro is a separate optional plugin for advanced database administration.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'taxocommerce-database-lite' ) . '</th><th scope="col">Lite</th><th scope="col">Pro</th></tr></thead><tbody>';
        $included = __( 'Included', 'taxocommerce-database-lite' );
        $not = __( 'Not included', 'taxocommerce-database-lite' );
        $rows = array(
            array( __( 'Cleanup indicators', 'taxocommerce-database-lite' ), '17', '17' ),
            array( __( 'Cleanup actions', 'taxocommerce-database-lite' ), '10', '17' ),
            array( __( 'Content and taxonomy export', 'taxocommerce-database-lite' ), $included, $included ),
            array( __( 'Full database export, SEO integrity checks and table explorer', 'taxocommerce-database-lite' ), $not, $included ),
            array( __( 'User manual and functionality check', 'taxocommerce-database-lite' ), $included, $included ),
            array( __( 'Technical manual and code check', 'taxocommerce-database-lite' ), $not, $included ),
        );
        foreach ( $rows as $row ) {
            echo '<tr><th scope="row">' . esc_html( $row[0] ) . '</th><td>' . esc_html( $row[1] ) . '</td><td>' . esc_html( $row[2] ) . '</td></tr>';
        }
        echo '</tbody></table><p>' . esc_html__( 'Pro adds advanced maintenance tools, a table inventory and exploration, and optional integration in the TaxoCommerce Core menu. No purchase is required to use Lite.', 'taxocommerce-database-lite' ) . '</p>';
        echo '<p><a href="' . esc_url( 'https://github.com/distribuidordeherramientases-wq/seo-taxonomy' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Explore the project documentation', 'taxocommerce-database-lite' ) . '</a></p>';
    }
}
