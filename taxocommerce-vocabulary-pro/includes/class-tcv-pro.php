<?php
/**
 * Integrated entry point. Keep the existing canonical schema and report
 * identifiers. Do not activate, deactivate, migrate or delete another plugin.
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro {
    const SLUG = 'taxocommerce-vocabulary-pro';
    const LEGACY = array(
        'taxocommerce-vocabulary/taxocommerce-vocabulary.php',
        'taxocommerce-auditor/taxocommerce-auditor.php',
    );
    const AUDIT_SCOPES = array( 'products', 'categories', 'posts', 'pages', 'faqs' );
    private static $loaded = false;

    /** Pure detection also covers a legacy plugin activated network-wide. */
    public static function conflicting_plugins( $site, $network ) {
        $site = array_map( 'strval', (array) $site );
        $network = array_keys( (array) $network );
        return array_values( array_intersect( self::LEGACY, array_merge( $site, $network ) ) );
    }

    private static function conflicts() {
        return self::conflicting_plugins(
            get_option( 'active_plugins', array() ),
            is_multisite() ? get_site_option( 'active_sitewide_plugins', array() ) : array()
        );
    }

    private static function services_loaded() {
        return class_exists( 'TCV_Schema', false ) ||
            class_exists( 'TaxoCommerce\\Auditor\\Plugin', false );
    }

    /** Active jobs must be finished or paused before a change of package. */
    public static function transition_blockers() {
        $blocked = array();
        $job = (array) get_option( 'tcv_classifier_catalogue_job', array() );
        if ( 'running' === ( $job['status'] ?? '' ) ) {
            $blocked[] = 'vocabulary';
        }
        $lock = (array) get_option( 'tcv_classifier_catalogue_lock', array() );
        if ( ! empty( $lock['at'] ) && time() - absint( $lock['at'] ) < 300 ) {
            $blocked[] = 'vocabulary_worker';
        }
        foreach ( self::AUDIT_SCOPES as $scope ) {
            $state = (array) get_option( 'taxocommerce_auditor_state_' . $scope, array() );
            $worker = absint( get_option( 'taxocommerce_auditor_worker_' . $scope, 0 ) );
            if ( in_array( $state['status'] ?? '', array( 'queued', 'running' ), true ) ||
                ( $worker > 0 && time() - $worker < 180 ) ||
                get_transient( 'taxocommerce_auditor_lock_' . $scope ) ) {
                $blocked[] = $scope;
            }
        }
        return $blocked;
    }

    public static function register( $file ) {
        register_activation_hook( $file, array( __CLASS__, 'activate' ) );
        register_deactivation_hook( $file, array( __CLASS__, 'deactivate' ) );
        // A conflict during activation or a later accidental coexistence must
        // never redeclare classes or register a second worker on the same tables.
        if ( self::conflicts() || self::services_loaded() ) {
            add_action( 'admin_notices', array( __CLASS__, 'conflict_notice' ) );
            return;
        }
        require_once dirname( __DIR__ ) . '/modules/vocabulary/taxocommerce-vocabulary.php';
        require_once dirname( __DIR__ ) . '/modules/auditor/taxocommerce-auditor.php';
        require_once __DIR__ . '/class-tcv-pro-admin.php';
        self::$loaded = true;
        TCV_Pro_Admin::boot();
        add_action( 'taxocommerce_core_register_modules', array( __CLASS__, 'register_core' ) );
        if ( function_exists( 'taxocommerce_core' ) && did_action( 'taxocommerce_core_loaded' ) ) {
            self::register_core( taxocommerce_core() );
        }
    }

    public static function activate( $network_wide = false ) {
        if ( $network_wide ) {
            wp_die( esc_html__( 'Activate Vocabulary Pro individually on each site, not network-wide.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( self::conflicts() || ! self::$loaded ) {
            wp_die( esc_html__( 'Deactivate Vocabulary and Auditor before activating Vocabulary Pro. Their data will be preserved.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( self::transition_blockers() ) {
            wp_die( esc_html__( 'Finish or pause the existing jobs and allow their current blocks to complete before switching packages.', 'taxocommerce-vocabulary-pro' ) );
        }
        // Existing tables are reused. The schema version is unchanged.
        TCV_Schema::maybe_upgrade();
    }

    public static function deactivate() {
        if ( ! self::$loaded ) {
            return;
        }
        // Never delete canonical data, proposals, report files, or job history.
        // Paused jobs remain available to a compatible package after rollback.
        TCV_Classifier_Batch::pause_for_transition();
        foreach ( self::AUDIT_SCOPES as $scope ) {
            $state = \TaxoCommerce\Auditor\Runner::state( $scope );
            if ( in_array( $state['status'] ?? '', array( 'queued', 'running' ), true ) ) {
                \TaxoCommerce\Auditor\Runner::pause( $scope );
            }
        }
        \TaxoCommerce\Auditor\Runner::deactivate();
    }

    public static function conflict_notice() {
        if ( current_user_can( 'manage_options' ) ) {
            echo '<div class="notice notice-error"><p>' .
                esc_html__( 'Vocabulary Pro is not running: Vocabulary or Auditor is also active. Keep only the integrated plugin or the two original plugins active.', 'taxocommerce-vocabulary-pro' ) .
                '</p></div>';
        }
    }

    public static function register_core( $core ) {
        if ( ! is_object( $core ) || ! method_exists( $core, 'register_module' ) ) {
            return;
        }
        if ( ! did_action( 'init' ) ) {
            add_action( 'init', static function () use ( $core ) {
                self::register_core( $core );
            }, 11 );
            return;
        }
        $core->register_module( 'vocabulary-pro', array(
            'name' => 'TaxoCommerce Vocabulary Pro',
            'version' => TAXOCOMMERCE_VOCABULARY_PRO_VERSION,
            'status' => 'active',
            'description' => __( 'Canonical knowledge, content quality and safe local improvement.', 'taxocommerce-vocabulary-pro' ),
            'admin_url' => admin_url( 'admin.php?page=taxocommerce-vocabulary-pro' ),
        ) );
    }
}
