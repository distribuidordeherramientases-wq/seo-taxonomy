<?php
/**
 * Plugin Name: TaxoCommerce System Check
 * Plugin URI: https://asociacionfocazul.com/taxocommerce-system-check/
 * Description: Independent WordPress, server and plugin diagnostics with local checks, reports and optional administrator notifications.
 * Version: 0.2.68
 * Release Date: 2026-12-14
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-system-check
 * Domain Path: /languages
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/admin-branding.php';

define( 'TAXOCOMMERCE_SYSTEM_CHECK_VERSION', '0.2.68' );
define( 'TAXOCOMMERCE_SYSTEM_CHECK_FILE', __FILE__ );
define( 'TAXOCOMMERCE_SYSTEM_CHECK_PATH', plugin_dir_path( __FILE__ ) );
define( 'TAXOCOMMERCE_SYSTEM_CHECK_URL', plugin_dir_url( __FILE__ ) );
require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-queue-health.php';

/**
 * Reuse the legacy engine if TaxoCommerce SEO is active. Its functions are
 * global; loading the original modules twice would cause PHP fatal errors.
 */
function taxocommerce_system_check_boot() {
    $legacy_active = (
        defined( 'SEO_SYSTEM_FILE' )
        && wp_normalize_path( (string) SEO_SYSTEM_FILE ) !== wp_normalize_path( TAXOCOMMERCE_SYSTEM_CHECK_FILE )
    ) || function_exists( 'seo_server_status' );

    // The legacy plugin's presence on disk does not mean it is active.
    // Load our bundled engine when the old plugin is installed but inactive;
    // only an already-loaded runtime can own the historical seo_* namespace.
    if ( ! $legacy_active ) {
        if ( ! defined( 'SEO_SYSTEM_FILE' ) ) {
            define( 'SEO_SYSTEM_FILE', TAXOCOMMERCE_SYSTEM_CHECK_FILE );
        }
        if ( ! defined( 'SEO_SYSTEM_PATH' ) ) {
            define( 'SEO_SYSTEM_PATH', TAXOCOMMERCE_SYSTEM_CHECK_PATH );
        }
        if ( ! defined( 'SEO_SYSTEM_URL' ) ) {
            define( 'SEO_SYSTEM_URL', TAXOCOMMERCE_SYSTEM_CHECK_URL );
        }
        if ( ! defined( 'SEO_SYSTEM_VERSION' ) ) {
            define( 'SEO_SYSTEM_VERSION', TAXOCOMMERCE_SYSTEM_CHECK_VERSION );
        }
        if ( ! defined( 'SEO_SYSTEM_BASENAME' ) ) {
            define( 'SEO_SYSTEM_BASENAME', plugin_basename( TAXOCOMMERCE_SYSTEM_CHECK_FILE ) );
        }
        // Never send a customer's site diagnostics to a developer by default.
        if ( ! defined( 'SEO_SYSTEM_DIAGNOSTICS_RECIPIENT' ) ) {
            define( 'SEO_SYSTEM_DIAGNOSTICS_RECIPIENT', sanitize_email( (string) get_option( 'admin_email', '' ) ) );
        }

        foreach ( array(
            'seo-system-server-status.php',
            'seo-core-validation.php',
            'seo-system-diagnostics-reporting.php',
        ) as $module ) {
            $path = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/system-check/' . $module;
            if ( is_readable( $path ) ) {
                require_once $path;
            }
        }
    }

    // The active SEO monolith may register its global constants and its
    // validation/reporting modules without loading the Server Status module.
    // Restore only the missing server engine from this plugin; loading the
    // other modules again here would redeclare their global seo_* functions.
    if ( $legacy_active && ! function_exists( 'seo_server_status' ) ) {
        $server_module = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/system-check/seo-system-server-status.php';
        if ( is_readable( $server_module ) ) {
            require_once $server_module;
        }
    }

    // Load the existing health inventory schema only when the SEO monolith
    // has not already registered its global functions and REST routes.
    if ( ! function_exists( 'seo_health_scan_tables' ) ) {
        $inventory_module = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/system-check/seo-health-scan.php';
        if ( is_readable( $inventory_module ) ) {
            require_once $inventory_module;
        }
    }
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-family-runner.php';
    // Non-atomic FTPS delivery must not make Plugin Validation fatal if an
    // entrypoint arrives before its optional per-plugin diagnostic module.
    $module_audit_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-module-audit.php';
    if ( is_readable( $module_audit_file ) ) {
        require_once $module_audit_file;
        TaxoCommerce_System_Check_Module_Audit::boot();
    }
    TaxoCommerce_System_Check_Family_Runner::boot();
    // Incremental FTPS updates can expose mixed revisions briefly. Processes
    // keeps its existing controls available even if detail views are not yet installed.
    $process_details_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-process-details.php';
    if ( is_readable( $process_details_file ) ) {
        require_once $process_details_file;
    }
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-processes.php';
    TaxoCommerce_System_Check_Processes::boot();
    // Optional live-job inventory. An incomplete FTPS update keeps the
    // existing Processes screen and stop controls fully operational.
    $active_jobs_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-active-jobs.php';
    if ( is_readable( $active_jobs_file ) ) {
        require_once $active_jobs_file;
        TaxoCommerce_System_Check_Active_Jobs::boot();
    }
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-php.php';
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-auto-test.php';
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-code-rules.php';
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-code-check.php';
    TaxoCommerce_System_Check_Code_Check::boot();
    $unused_code_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-unused-code.php';
    if ( is_readable( $unused_code_file ) ) {
        require_once $unused_code_file;
        TaxoCommerce_System_Check_Unused_Code::boot();
    }
    require_once TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-user-guide.php';
    $storage_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-storage.php';
    if ( is_readable( $storage_file ) ) {
        require_once $storage_file;
        TaxoCommerce_System_Check_Storage::boot();
    }
    $storage_inventory_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-storage-inventory.php';
    if ( is_readable( $storage_inventory_file ) ) {
        require_once $storage_inventory_file;
        TaxoCommerce_System_Check_Storage_Inventory::boot();
    }
    $rotation_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-log-rotation.php';
    if ( is_readable( $rotation_file ) ) {
        require_once $rotation_file;
        TaxoCommerce_System_Check_Log_Rotation::boot();
    }
    $checkout_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-checkout.php';
    if ( is_readable( $checkout_file ) ) {
        require_once $checkout_file;
        TaxoCommerce_System_Check_Checkout::boot();
        $rehearsal_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-checkout-rehearsal.php';
        if ( is_readable( $rehearsal_file ) ) {
            require_once $rehearsal_file;
        }
    }
    $coherence_file = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-coherence.php';
    if ( is_readable( $coherence_file ) ) {
        require_once $coherence_file;
        TaxoCommerce_System_Check_Coherence::boot();
    }
    $url_audit_module = TAXOCOMMERCE_SYSTEM_CHECK_PATH . 'includes/class-taxocommerce-system-check-url-audit.php';
    if ( is_readable( $url_audit_module ) ) {
        require_once $url_audit_module;
        TaxoCommerce_System_Check_URL_Audit::register_hooks();
    }

    // Remove only retired events owned by this plugin; no diagnostic runs here.
    add_action( 'init', 'taxocommerce_system_check_retire_automatic_checks', 5 );
    if ( ! $legacy_active && defined( 'DOING_CRON' ) && DOING_CRON ) {
        add_action( 'wp_loaded', 'taxocommerce_system_check_retire_legacy_cron', PHP_INT_MAX );
        add_action( 'wp_loaded', 'taxocommerce_system_check_retire_scrappers_cron', PHP_INT_MAX );
    }

    // Restore the existing signed endpoint when the standalone engine owns it.
    if ( function_exists( 'seo_server_status_register_external_monitor_route' ) && ! has_action( 'rest_api_init', 'seo_server_status_register_external_monitor_route' ) ) {
        add_action( 'rest_api_init', 'seo_server_status_register_external_monitor_route' );
    }
    add_action( 'taxocommerce_core_register_modules', 'taxocommerce_system_check_register_with_core' );
    // Core registers at plugins_loaded:20; this plugin boots at priority 100.
    // Register immediately if Core has already completed its bootstrap.
    if ( function_exists( 'taxocommerce_core' ) && did_action( 'taxocommerce_core_loaded' ) ) {
        taxocommerce_system_check_register_with_core( taxocommerce_core() );
    }
    add_action( 'admin_post_taxocommerce_system_check_modules_json', 'taxocommerce_system_check_modules_json' );
    add_action( 'admin_menu', 'taxocommerce_system_check_register_menu', 60 );
    add_action( 'admin_enqueue_scripts', 'taxocommerce_system_check_enqueue_assets' );
    add_action( 'admin_enqueue_scripts', 'taxocommerce_system_check_family_styles' );
    add_filter( 'admin_body_class', 'taxocommerce_system_check_body_class' );
    if ( ! $legacy_active ) {
        add_action( 'admin_menu', 'taxocommerce_system_check_register_legacy_routes', 100 );
    }
}
add_action( 'plugins_loaded', 'taxocommerce_system_check_boot', 100 );

function taxocommerce_system_check_register_with_core( $core ) {
    if ( ! is_object( $core ) || ! method_exists( $core, 'register_module' ) ) {
        return;
    }

    // Technical module metadata does not need gettext.
    $core->register_module(
        'system_check',
        array(
            'name'        => 'TaxoCommerce System Check',
            'version'     => TAXOCOMMERCE_SYSTEM_CHECK_VERSION,
            'status'      => 'active',
            'description' => 'System diagnostics, plugin checks and reports.',
            'admin_url'   => admin_url( 'admin.php?page=taxocommerce-system-check' ),
        )
    );
}

function taxocommerce_system_check_register_menu() {
    $in_core = function_exists( 'taxocommerce_core' ) || defined( 'TAXOCOMMERCE_CORE_VERSION' );
    if ( ! $in_core ) {
        add_menu_page( __( 'TaxoCommerce System Check', 'taxocommerce-system-check' ), __( 'System Check', 'taxocommerce-system-check' ), 'manage_options', 'taxocommerce-system-check', 'taxocommerce_system_check_home', 'dashicons-shield-alt', 62 );
    } else {
        add_submenu_page( 'taxocommerce-core', __( 'System Check', 'taxocommerce-system-check' ), __( 'System Check', 'taxocommerce-system-check' ), 'manage_options', 'taxocommerce-system-check', 'taxocommerce_system_check_home' );
    }
    add_submenu_page( null, __( 'PHP independiente', 'taxocommerce-system-check' ), __( 'PHP independiente', 'taxocommerce-system-check' ), 'manage_options', 'tcs-native-php', array( 'TaxoCommerce_System_Check_PHP', 'render' ) );
    // Previously published routes remain available without visible menu entries.
    add_submenu_page( null, __( 'Estado del sistema', 'taxocommerce-system-check' ), __( 'Estado del sistema', 'taxocommerce-system-check' ), 'manage_options', 'tcs-system-status', 'taxocommerce_system_check_server_screen' );
    add_submenu_page( null, __( 'Plugin Validation', 'taxocommerce-system-check' ), __( 'Plugin Validation', 'taxocommerce-system-check' ), 'manage_options', 'tcs-plugin-validation', 'taxocommerce_system_check_validation_screen' );
    add_submenu_page( null, __( 'Chequeos HTTP', 'taxocommerce-system-check' ), __( 'Chequeos HTTP', 'taxocommerce-system-check' ), 'manage_options', 'tcs-url-audit', 'taxocommerce_system_check_url_audit_screen' );
}

/** The original plugin also uses these historic admin route names. */
function taxocommerce_system_check_register_legacy_routes() {
    add_submenu_page( null, __( 'Plugin Validation', 'taxocommerce-system-check' ), __( 'Plugin Validation', 'taxocommerce-system-check' ), 'manage_options', 'seo-core-system-test', 'taxocommerce_system_check_validation_screen' );
    add_submenu_page( null, __( 'Estado del sistema', 'taxocommerce-system-check' ), __( 'Estado del sistema', 'taxocommerce-system-check' ), 'manage_options', 'seo_server_status', 'taxocommerce_system_check_server_screen' );
}

/** Exactly one parent screen owns all feature tabs. */
function taxocommerce_system_check_tab_url( $tab, $args = array() ) {
    return add_query_arg(
        array_merge( array( 'page' => 'taxocommerce-system-check', 'tcs_tab' => $tab ), $args ),
        admin_url( 'admin.php' )
    );
}

function taxocommerce_system_check_active_tab() {
    // GET affects navigation only; all state-changing actions verify nonces separately.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Both selectors are read-only.
    $tab = isset( $_GET['tcs_tab'] ) && is_scalar( $_GET['tcs_tab'] )
        ? sanitize_key( wp_unslash( $_GET['tcs_tab'] ) ) : 'system';
    // Previous Code Check links remain accepted; the visible main tab is Autocheck.
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ( 'code-check' === $tab ) {
        return 'auto-test';
    }
    return in_array( $tab, array( 'system', 'plugin', 'http', 'processes', 'checkout', 'coherence', 'storage', 'auto-test', 'manual' ), true ) ? $tab : 'system';
}

function taxocommerce_system_check_render_tabs( $active ) {
    echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'System Check tabs', 'taxocommerce-system-check' ) . '">';
    foreach ( array( 'system' => __( 'System', 'taxocommerce-system-check' ), 'plugin' => __( 'Plugin Validation', 'taxocommerce-system-check' ), 'http' => 'HTTP', 'processes' => __( 'Procesos', 'taxocommerce-system-check' ), 'checkout' => __( 'Simulador de compra', 'taxocommerce-system-check' ), 'coherence' => __( 'Coherence', 'taxocommerce-system-check' ), 'storage' => __( 'Almacenamiento', 'taxocommerce-system-check' ), 'auto-test' => __( 'Autocheck', 'taxocommerce-system-check' ), 'manual' => __( 'Manual', 'taxocommerce-system-check' ) ) as $tab => $label ) {
        echo '<a class="nav-tab' . ( $active === $tab ? ' nav-tab-active' : '' ) . '" href="'
            . esc_url( taxocommerce_system_check_tab_url( $tab ) ) . '">'
            . esc_html( $label ) . '</a>';
    }
    echo '</nav>';
}

/**
 * Load the shared family design only on System Check's own pages.
 * Never enqueue it inside TaxoCommerce SEO / legacy diagnostics.
 */
function taxocommerce_system_check_family_styles( $hook ) {
    if ( defined( 'TAXOCOMMERCE_CORE_VERSION' ) ) {
        return;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    $screen_id = $screen ? (string) $screen->id : '';
    $is_own_page = false !== strpos( (string) $hook, 'taxocommerce-system-check' )
        || false !== strpos( $screen_id, 'taxocommerce-system-check' )
        || false !== strpos( (string) $hook, 'tcs-' )
        || false !== strpos( $screen_id, 'tcs-' );
    if ( ! $is_own_page ) {
        return;
    }
    wp_enqueue_style(
        'taxocommerce-family-admin',
        TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/admin.css',
        array(),
        TAXOCOMMERCE_SYSTEM_CHECK_VERSION
    );
}

/**
 * Add family scope only to standalone System Check screens.
 */
function taxocommerce_system_check_body_class( $classes ) {
    if ( defined( 'TAXOCOMMERCE_CORE_VERSION' ) ) {
        return $classes;
    }
    $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
    $id = $screen ? (string) $screen->id : '';
    return ( false !== strpos( $id, 'taxocommerce-system-check' ) || false !== strpos( $id, 'tcs-' ) )
        ? $classes . ' tcc-family-admin'
        : $classes;
}

function taxocommerce_system_check_enqueue_assets() {
    // Read-only admin tab selectors affect only which local assets are loaded.
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- GET is used solely to select admin assets, not to change data.
    $page = isset( $_GET['page'] ) && is_scalar( $_GET['page'] )
        ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    if ( class_exists( 'TaxoCommerce_System_Check_Unused_Code', false ) && function_exists( 'seo_server_status_get_active_tab' )
        && ( ( 'taxocommerce-system-check' === $page && 'system' === taxocommerce_system_check_active_tab() ) || in_array( $page, array( 'tcs-system-status', 'seo_server_status' ), true ) )
        && 'unused_code' === seo_server_status_get_active_tab() ) {
        wp_enqueue_script( 'taxocommerce-system-check-unused-code', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/unused-code.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
    }
    if ( 'taxocommerce-system-check' === $page && 'storage' === taxocommerce_system_check_active_tab() && class_exists( 'TaxoCommerce_System_Check_Storage_Inventory', false ) ) {
        TaxoCommerce_System_Check_Storage_Inventory::enqueue();
    }
    if ( 'taxocommerce-system-check' === $page && 'coherence' === taxocommerce_system_check_active_tab() && class_exists( 'TaxoCommerce_System_Check_Coherence', false ) ) {
        TaxoCommerce_System_Check_Coherence::enqueue();
    }
    if ( 'taxocommerce-system-check' === $page
        && 'auto-test' === taxocommerce_system_check_active_tab() ) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only tab selectors; mutations require independent nonce checks.
        $section = isset( $_GET['tcs_subtab'] ) && is_scalar( $_GET['tcs_subtab'] )
            ? sanitize_key( wp_unslash( $_GET['tcs_subtab'] ) ) : '';
        $legacy_tab = isset( $_GET['tcs_tab'] ) && is_scalar( $_GET['tcs_tab'] )
            ? sanitize_key( wp_unslash( $_GET['tcs_tab'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( 'code' === $section || 'code-check' === $legacy_tab ) {
        wp_enqueue_script(
            'taxocommerce-system-check-code-check',
            TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/code-check.js',
            array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true
        );
        }
    }
    if ( 'taxocommerce-system-check' === $page && 'plugin' === taxocommerce_system_check_active_tab() ) {
        wp_enqueue_script( 'taxocommerce-system-check-family-runner', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/family-runner.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
        wp_enqueue_script( 'taxocommerce-system-check-module-audit', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/module-audit.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
    }
    if ( in_array( $page, array( 'tcs-plugin-validation', 'seo-core-system-test' ), true ) || ( 'taxocommerce-system-check' === $page && 'plugin' === taxocommerce_system_check_active_tab() ) ) {
        wp_enqueue_style(
            'taxocommerce-system-check-validation',
            TAXOCOMMERCE_SYSTEM_CHECK_URL . 'includes/system-check/assets/seo-core-validation.css',
            array(),
            TAXOCOMMERCE_SYSTEM_CHECK_VERSION
        );
    }
}

add_action( 'admin_head', 'taxocommerce_system_check_audit_styles' );
function taxocommerce_system_check_audit_styles() {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selector.
    $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
    if ( 'tcs-url-audit' !== $page && !( 'taxocommerce-system-check' === $page && 'http' === taxocommerce_system_check_active_tab() ) ) {
        return;
    }
    echo '<style>
    .tcs-url-audit .tcs-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:10px;margin:20px 0;}
    .tcs-url-audit .tcs-stat{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px;}
    .tcs-url-audit .tcs-stat strong{display:block;font-size:25px;line-height:1.2}
    .tcs-url-audit .tcs-stat span{color:#50575e;font-size:12px}
    .tcs-url-audit .tcs-actions,.tcs-url-audit .tcs-filter{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin:15px 0;}
    .tcs-url-audit .tcs-actions form{margin:0}
    .tcs-url-audit .tcs-last{background:#fff;border:1px solid #dcdcde;padding:12px;margin:12px 0}
    .tcs-url-audit table td{max-width:420px;overflow-wrap:anywhere}
    </style>';
}

function taxocommerce_system_check_home() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
    }
    $tab = taxocommerce_system_check_active_tab();
    echo '<div class="wrap tcc-family-screen">';
    // The shared family hero is rendered once by includes/admin-branding.php
    // on admin_notices. Do not print another page banner inside this screen.
    taxocommerce_system_check_render_tabs( $tab );
    // Each tab downloads its stored results. No scan is started here.
    $exports = array(
        'system' => array( 'seo_system_diagnostics_download_server_json', __( 'Download system JSON', 'taxocommerce-system-check' ) ),
        'plugin' => array( 'taxocommerce_system_check_modules_json', __( 'Download basic checks JSON', 'taxocommerce-system-check' ) ),
        'http'   => array( 'taxocommerce_system_check_http_json', __( 'Download HTTP JSON', 'taxocommerce-system-check' ) ),
    );
    if ( isset( $exports[ $tab ] ) ) {
        $action = $exports[ $tab ][0];
        $args = array( 'action' => $action );
        if ( 'http' === $tab ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only scope used in export link.
            $requested = isset( $_GET['tcs_scope'] ) ? sanitize_key( wp_unslash( $_GET['tcs_scope'] ) ) : 'page';
            $args['tcs_scope'] = in_array( $requested, array( 'page', 'post', 'image', 'product' ), true ) ? $requested : 'page';
        }
        $url = wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), $action );
        echo '<p><a class="button button-secondary" href="' . esc_url( $url ) . '">'
            . esc_html( $exports[ $tab ][1] ) . '</a></p>';
        if ( 'plugin' === $tab ) {
            $history_url = wp_nonce_url( add_query_arg( array( 'action' => 'seo_system_diagnostics_download_validation_json' ), admin_url( 'admin-post.php' ) ), 'seo_system_diagnostics_download_validation_json' );
            echo '<p><a class="button button-secondary" href="' . esc_url( $history_url ) . '">' . esc_html__( 'Download previous checks JSON (history)', 'taxocommerce-system-check' ) . '</a></p>';
        }
        if ( 'system' === $tab ) {
            $complete_url = wp_nonce_url( add_query_arg( array( 'action' => 'seo_system_diagnostics_download_json' ), admin_url( 'admin-post.php' ) ), 'seo_system_diagnostics_download_json' );
            echo '<p><a class="button button-secondary" href="' . esc_url( $complete_url ) . '">' . esc_html__( 'Download complete JSON', 'taxocommerce-system-check' ) . '</a></p>';
        }
    }
    echo '</div>';
    if ( 'plugin' === $tab ) {
        taxocommerce_system_check_validation_screen();
    } elseif ( 'http' === $tab ) {
        taxocommerce_system_check_url_audit_screen();
    } elseif ( 'processes' === $tab ) {
        TaxoCommerce_System_Check_Processes::render();
    } elseif ( 'checkout' === $tab ) {
        if ( class_exists( 'TaxoCommerce_System_Check_Checkout', false ) ) {
            TaxoCommerce_System_Check_Checkout::render();
        } else {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'El módulo de diagnóstico de compra no está disponible.', 'taxocommerce-system-check' ) . '</p></div>';
        }
    } elseif ( 'coherence' === $tab ) {
        if ( class_exists( 'TaxoCommerce_System_Check_Coherence', false ) ) {
            TaxoCommerce_System_Check_Coherence::render();
        } else {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Coherence module is unavailable.', 'taxocommerce-system-check' ) . '</p></div>';
        }
    } elseif ( 'storage' === $tab ) {
        if ( class_exists( 'TaxoCommerce_System_Check_Storage_Inventory', false ) ) {
            TaxoCommerce_System_Check_Storage_Inventory::render();
        }
        if ( class_exists( 'TaxoCommerce_System_Check_Storage', false ) ) {
            TaxoCommerce_System_Check_Storage::render();
        } else {
            echo '<div class="notice notice-warning"><p>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</p></div>';
        }
    } elseif ( 'auto-test' === $tab ) {
        TaxoCommerce_System_Check_Auto_Test::render();
    } elseif ( 'manual' === $tab ) {
        TaxoCommerce_System_Check_User_Guide::render();
    } else {
        taxocommerce_system_check_server_screen();
    }
}

function taxocommerce_system_check_server_screen() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
    }
    echo '<div class="notice notice-info inline"><p><a href="' . esc_url( admin_url( 'admin.php?page=tcs-native-php' ) ) . '">' . esc_html__( 'Open independent PHP diagnostics', 'taxocommerce-system-check' ) . '</a> · ' . esc_html__( 'Independent implementation.', 'taxocommerce-system-check' ) . '</p></div>';
    if ( function_exists( 'seo_server_status' ) ) {
        seo_server_status();
        return;
    }
    echo '<div class="wrap">' . '<h1>' . esc_html__( 'Estado del sistema', 'taxocommerce-system-check' ) . '</h1>' . '<div class="notice notice-error">' . '<p>' . esc_html__( 'Motor original no disponible.', 'taxocommerce-system-check' ) . '</p>' . '</div>' . '</div>';
}

function taxocommerce_system_check_registered_modules() {
    $modules = array(
        'system_check' => array(
            'name' => 'TaxoCommerce System Check',
            'version' => TAXOCOMMERCE_SYSTEM_CHECK_VERSION,
            'status' => 'active',
        ),
    );
    if ( function_exists( 'taxocommerce_core' ) ) {
        $core = taxocommerce_core();
        if ( is_object( $core ) && method_exists( $core, 'get_registered_modules' ) ) {
            foreach ( (array) $core->get_registered_modules() as $id => $module ) {
                if ( is_array( $module ) && 'active' === ( $module['status'] ?? '' ) ) {
                    $modules[ sanitize_key( $id ) ] = $module;
                }
            }
        }
    }
    return $modules;
}

/** Basic checks available for every active module without static module lists. */
function taxocommerce_system_check_module_checks( $id, $module ) {
    $checks = array(
        'registered' => array( 'ok' => true, 'label' => __( 'Loaded and registered', 'taxocommerce-system-check' ) ),
        'version'    => array(
            'ok'    => ! empty( $module['version'] ),
            'label' => __( 'Version declared', 'taxocommerce-system-check' ),
        ),
    );
    if ( 'system_check' === $id ) {
        $checks['server'] = array(
            'ok'    => function_exists( 'seo_server_status' ),
            'label' => __( 'System diagnostics engine available', 'taxocommerce-system-check' ),
        );
        $checks['http'] = array(
            'ok'    => class_exists( 'TaxoCommerce_System_Check_URL_Audit' ),
            'label' => __( 'HTTP auditor available', 'taxocommerce-system-check' ),
        );
    }
    return $checks;
}

function taxocommerce_system_check_module_results() {
    $results = array();
    foreach ( taxocommerce_system_check_registered_modules() as $id => $module ) {
        $checks = taxocommerce_system_check_module_checks( $id, $module );
        $failures = count( array_filter( $checks, static function ( $check ) { return ! $check['ok']; } ) );
        $results[ $id ] = array(
            'name'    => $module['name'] ?? $id,
            'version' => $module['version'] ?? '',
            'status'  => $failures ? 'warning' : 'ok',
            'checks'  => $checks,
        );
    }
    return $results;
}

function taxocommerce_system_check_modules_json() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
    }
    check_admin_referer( 'taxocommerce_system_check_modules_json' );
    nocache_headers();
    header( 'Content-Type: application/json; charset=UTF-8' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Disposition: attachment; filename="taxocommerce-active-modules.json"' );
    echo wp_json_encode( array(
        'generated_at' => gmdate( 'c' ),
        'source' => function_exists( 'taxocommerce_core' ) ? 'core_runtime_registry' : 'standalone',
        'modules' => taxocommerce_system_check_module_results(),
        'note' => __( 'Basic availability checks; not a full functional validation.', 'taxocommerce-system-check' ),
    ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
    exit;
}

function taxocommerce_system_check_validation_screen() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ) );
    }
    $modules = taxocommerce_system_check_module_results();

    echo '<div class="wrap">' . '<h2>' . esc_html__( 'Plugin Validation · módulos activos', 'taxocommerce-system-check' ) . '</h2>';
    echo '<p>' . esc_html__( 'Sin Core solo se comprueba System Check. Con Core se usan sus módulos activos; no hay una lista duplicada.', 'taxocommerce-system-check' ) . '</p>';
    if ( class_exists( 'TaxoCommerce_System_Check_Module_Audit', false ) ) {
        TaxoCommerce_System_Check_Module_Audit::render();
    } else {
        echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</p></div>';
    }
    echo '<details style="margin:8px 0 16px"><summary>' . esc_html__( 'Core pilot (previous validation mode)', 'taxocommerce-system-check' ) . '</summary>';
    TaxoCommerce_System_Check_Family_Runner::render();
    echo '</details>';
    echo '<table class="widefat striped">' . '<thead>' . '<tr>' . '<th>' . esc_html__( 'Plugin', 'taxocommerce-system-check' ) . '</th>' . '<th>' . esc_html__( 'Versión', 'taxocommerce-system-check' ) . '</th>' . '<th>' . esc_html__( 'Comprobación básica', 'taxocommerce-system-check' ) . '</th>' . '<th>' . esc_html__( 'Funcionalidades', 'taxocommerce-system-check' ) . '</th>' . '<th>' . esc_html__( 'Código', 'taxocommerce-system-check' ) . '</th>' . '<th>' . esc_html__( 'Acciones', 'taxocommerce-system-check' ) . '</th>' . '</tr>' . '</thead>' . '<tbody>';
    foreach ( $modules as $id => $module ) {
        $messages = array();
        foreach ( $module['checks'] as $check ) {
            $messages[] = ( $check['ok'] ? 'OK: ' : __( 'Warning: ', 'taxocommerce-system-check' ) ) . $check['label'];
        }
        echo '<tr><th scope="row">' . esc_html( (string) $module['name'] ) . '</th>';
        echo '<td>' . esc_html( (string) $module['version'] ) . '</td>';
        echo '<td>' . esc_html( implode( ' · ', $messages ) ) . '</td>';
        if ( class_exists( 'TaxoCommerce_System_Check_Module_Audit', false ) ) {
            TaxoCommerce_System_Check_Module_Audit::row( $id );
        } else {
            echo '<td>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</td><td>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</td><td></td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table>';
    echo '<p class="description">' . esc_html__( 'Native functional checks are used when available. Basic checks never imply a full integration check; local source reviews are not official WordPress Plugin Check.', 'taxocommerce-system-check' ) . '</p>';
    echo '</div>';
}

function taxocommerce_system_check_url_audit_screen() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No autorizado.', 'taxocommerce-system-check' ) );
    }
    if ( class_exists( 'TaxoCommerce_System_Check_URL_Audit' ) ) {
        TaxoCommerce_System_Check_URL_Audit::render();
        return;
    }
    echo '<div class="wrap">' . '<h1>' . esc_html__( 'Chequeos HTTP', 'taxocommerce-system-check' ) . '</h1>' . '<div class="notice notice-error">' . '<p>' . esc_html__( 'El módulo de auditoría HTTP no se ha cargado.', 'taxocommerce-system-check' ) . '</p>' . '</div>' . '</div>';
}

/**
 * One-time, per-site migration of the retired schedules. No saved reports,
 * manually requested HTTP batches, other plugins' events or log rotation change.
 */
function taxocommerce_system_check_retire_automatic_checks() {
    $key = 'taxocommerce_system_check_manual_checks_migration';
    $stored = get_option( $key, array() );
    $state = is_array( $stored ) ? $stored : array();
    $previous = $state;
    $groups = array( 'http' => array( 'taxocommerce_system_check_url_watchdog' ) );
    if ( defined( 'SEO_SYSTEM_FILE' ) && wp_normalize_path( (string) SEO_SYSTEM_FILE ) === wp_normalize_path( TAXOCOMMERCE_SYSTEM_CHECK_FILE ) ) {
        $groups['diagnostics'] = array(
            'seo_core_service_health_after_release',
            'seo_system_diagnostics_scheduled_report',
            'seo_system_diagnostics_after_update_report',
        );
    }
    foreach ( $groups as $group => $hooks ) {
        if ( ! empty( $state[ $group ] ) ) {
            continue;
        }
        $complete = true;
        foreach ( $hooks as $hook ) {
            // A different active plugin can still own a historical shared hook.
            if ( has_action( $hook ) ) {
                $complete = false;
                continue;
            }
            $result = wp_clear_scheduled_hook( $hook, array(), true );
            if ( false === $result || is_wp_error( $result ) ) {
                $complete = false;
            }
        }
        if ( $complete ) {
            $state[ $group ] = true;
        }
    }
    if ( $previous !== $state ) {
        update_option( $key, $state, true );
    }
}

/**
 * Retire only known orphaned WP-Cron events from the discontinued monolith.
 *
 * Run once per site in the actual Cron bootstrap, after plugin callbacks have
 * registered. Never schedule a migration job, remove other arguments, touch
 * Action Scheduler or inspect/cancel jobs owned by an active runtime.
 */
function taxocommerce_system_check_retire_legacy_cron() {
    // Exact historic hook/argument pairs; do not infer ownership by prefix.
    $events = array(
        array( 'seo_comentarista_source_healthcheck', array() ),
        array( 'seo_editorial_opportunities_sync_v1', array() ),
        array( 'seo_editorial_opportunities_sync_v1', array( 'snapshot_update' ) ),
        array( 'seo_solucionador_auto_refresh', array() ),
        array( 'seo_solucionador_auto_refresh_step', array() ),
        array( 'seo_comparador_auto_refresh', array() ),
        array( 'seo_comparador_auto_refresh_step', array() ),
        array( 'seo_ie_batch_cleanup_old_files_daily', array() ),
        array( 'seo_process_supervisor_backup_watchdog', array() ),
        array( 'seo_process_supervisor_backup_watchdog_old', array() ),
    );
    taxocommerce_system_check_retire_cron_events( 'taxocommerce_system_check_legacy_cron_migration_1', $events );
}

/**
 * Clean up schedules left by older versions of a disabled research engine.
 * Keep all research data and never interfere with a loaded or active owner.
 */
function taxocommerce_system_check_retire_scrappers_cron() {
    if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON
        || ! defined( 'SEO_SYSTEM_FILE' )
        || wp_normalize_path( (string) SEO_SYSTEM_FILE ) !== wp_normalize_path( TAXOCOMMERCE_SYSTEM_CHECK_FILE ) ) {
        return;
    }

    $key = 'taxocommerce_system_check_scrappers_cron_migration_1';
    $stored = get_option( $key, array() );
    if ( is_array( $stored ) && isset( $stored['completed_at'] ) ) {
        return;
    }

    $owners = array( 'taxocommerce-scrappers/taxocommerce-scrappers.php', 'seo-taxonomy/seo-taxonomy.php' );
    $active = (array) get_option( 'active_plugins', array() );
    $network_active = is_multisite() ? array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) : array();
    $owner_active = (bool) array_intersect( $owners, $active )
        || (bool) array_intersect( $owners, $network_active )
        || defined( 'TAXOCOMMERCE_SCRAPPERS_VERSION' )
        || class_exists( 'SEO_Ingeniero', false )
        || class_exists( 'SEO_Ingeniero_Process', false )
        || class_exists( 'SEO_Ingeniero_Radar', false )
        || class_exists( 'SEO_Ojeador_Admin', false );

    // Same exact empty-argument WP-Cron pairs as Scrappers' deactivation.
    $events = array(
        array( 'seo_ojeador_market_tick', array() ),
        array( 'seo_ingeniero_worker_tick', array() ),
        array( 'seo_ingeniero_editorial_refresh', array() ),
        array( 'seo_ingeniero_editorial_refresh_step', array() ),
        array( 'seo_ingeniero_external_radar_tick', array() ),
    );
    taxocommerce_system_check_retire_cron_events( $key, $events, $owner_active );
}

/** Perform a bounded, one-time migration of explicit WP-Cron pairs only. */
function taxocommerce_system_check_retire_cron_events( $key, $events, $owner_active = false ) {
    if ( ! defined( 'DOING_CRON' ) || ! DOING_CRON
        || ! defined( 'SEO_SYSTEM_FILE' )
        || wp_normalize_path( (string) SEO_SYSTEM_FILE ) !== wp_normalize_path( TAXOCOMMERCE_SYSTEM_CHECK_FILE ) ) {
        return;
    }

    $stored = get_option( $key, array() );
    if ( is_array( $stored ) && isset( $stored['completed_at'] ) ) {
        return;
    }

    $results = array();
    foreach ( $events as $event ) {
        list( $hook, $args ) = $event;
        $entry = array( 'hook' => $hook, 'args' => $args, 'status' => 'absent', 'removed' => 0 );
        if ( $owner_active || has_action( $hook ) ) {
            $entry['status'] = 'preserved';
        } elseif ( wp_get_scheduled_event( $hook, $args ) ) {
            $removed = wp_clear_scheduled_hook( $hook, $args, true );
            if ( false === $removed || is_wp_error( $removed ) || wp_get_scheduled_event( $hook, $args ) ) {
                $entry['status'] = 'failed';
            } else {
                $entry['status'] = $removed > 0 ? 'removed' : 'absent';
                $entry['removed'] = (int) $removed;
            }
        }
        $results[] = $entry;
    }

    // Store bounded evidence of this attempt, including failures and protected
    // callbacks. Do not retry failed cancellations indefinitely.
    update_option( $key, array( 'completed_at' => time(), 'results' => $results ), false );
}

function taxocommerce_system_check_deactivate() {
    if ( class_exists( 'TaxoCommerce_System_Check_Log_Rotation', false ) ) {
        TaxoCommerce_System_Check_Log_Rotation::deactivate();
    } else {
        wp_clear_scheduled_hook( 'taxocommerce_system_check_rotate_debug_log' );
    }
    if ( class_exists( 'TaxoCommerce_System_Check_URL_Audit' ) ) {
        TaxoCommerce_System_Check_URL_Audit::deactivate();
    }
    if ( defined( 'SEO_SYSTEM_FILE' ) && wp_normalize_path( (string) SEO_SYSTEM_FILE ) !== wp_normalize_path( TAXOCOMMERCE_SYSTEM_CHECK_FILE ) ) {
        return;
    }
    wp_clear_scheduled_hook( 'seo_system_diagnostics_scheduled_report' );
    wp_clear_scheduled_hook( 'seo_system_diagnostics_after_update_report' );
    wp_clear_scheduled_hook( 'seo_core_service_health_after_release' );
}
register_deactivation_hook( __FILE__, 'taxocommerce_system_check_deactivate' );

/* Native local gettext catalog fallback (#2062). */
add_action( 'init', static function () {
    $domain = 'taxocommerce-system-check';
    if ( is_textdomain_loaded( $domain ) ) {
        return;
    }
    $locale = sanitize_file_name( determine_locale() );
    // Prefer official WordPress language packs when installed.
    $official_pack = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
    if ( is_readable( $official_pack . '.mo' ) || is_readable( $official_pack . '.l10n.php' ) ) {
        return;
    }
    $catalog = __DIR__ . '/languages/' . $domain . '-' . $locale . '.mo';
    if ( ! is_readable( $catalog ) ) {
        // Use a bundled base-language catalog for WordPress locale variants.
        $language = strtolower( substr( $locale, 0, 2 ) );
        $fallback_locales = array(
            'es' => 'es_ES',
            'en' => 'en_US',
            'fr' => 'fr_FR',
            'de' => 'de_DE',
            'nl' => 'nl_NL',
        );
        if ( isset( $fallback_locales[ $language ] ) ) {
            $catalog = __DIR__ . '/languages/' . $domain . '-' . $fallback_locales[ $language ] . '.mo';
        }
    }
    if ( is_readable( $catalog ) ) {
        load_textdomain( $domain, $catalog );
    }
}, 1 );
