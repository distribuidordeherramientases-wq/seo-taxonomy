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
        add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
        // A conflict during activation or a later accidental coexistence must
        // never redeclare classes or register a second worker on the same tables.
        if ( self::conflicts() || self::services_loaded() ) {
            add_action( 'admin_notices', array( __CLASS__, 'conflict_notice' ) );
            return;
        }
        require_once __DIR__ . '/class-tcv-pro-product-queue.php';
        require_once __DIR__ . '/class-tcv-pro-classifier-run.php';
        require_once dirname( __DIR__ ) . '/modules/vocabulary/taxocommerce-vocabulary.php';
        require_once dirname( __DIR__ ) . '/modules/auditor/taxocommerce-auditor.php';
        require_once __DIR__ . '/class-tcv-pro-admin.php';
        require_once __DIR__ . '/class-tcv-pro-ai-review.php';
        require_once __DIR__ . '/class-tcv-pro-ai-editorial.php';
        require_once __DIR__ . '/class-tcv-pro-ai-request.php';
        require_once __DIR__ . '/class-tcv-pro-corrections.php';
        self::$loaded = true;
        TCV_Pro_Admin::boot();
        TCV_Pro_AI_Review::boot();
        TCV_Pro_AI_Editorial::boot();
        TCV_Pro_AI_Request::boot();
        TCV_Pro_Corrections::boot();
        TCV_Pro_Classifier_Run::boot();
        require_once __DIR__ . '/class-tcv-pro-peer-audit.php';
        TCV_Pro_Peer_Audit::boot();
        add_action( 'taxocommerce_core_register_modules', array( __CLASS__, 'register_core' ) );
        if ( function_exists( 'taxocommerce_core' ) && did_action( 'taxocommerce_core_loaded' ) ) {
            self::register_core( taxocommerce_core() );
        }
    }

    /** One catalog for both internal services, loaded only after WordPress init. */
    public static function load_textdomain() {
        $domain = 'taxocommerce-vocabulary-pro';
        if ( is_textdomain_loaded( $domain ) ) {
            return;
        }
        $locale = sanitize_file_name( determine_locale() );
        // WordPress language packs take precedence over the bundled fallback.
        $official_pack = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
        if ( is_readable( $official_pack . '.mo' ) || is_readable( $official_pack . '.l10n.php' ) ) {
            return;
        }
        $catalog = dirname( __DIR__ ) . '/languages/' . $domain . '-' . $locale . '.mo';
        if ( ! is_readable( $catalog ) ) {
            $fallback_locales = array(
                'es' => 'es_ES',
                'en' => 'en_US',
                'fr' => 'fr_FR',
                'de' => 'de_DE',
                'nl' => 'nl_NL',
            );
            $language = strtolower( substr( $locale, 0, 2 ) );
            if ( isset( $fallback_locales[ $language ] ) ) {
                $catalog = dirname( __DIR__ ) . '/languages/' . $domain . '-' . $fallback_locales[ $language ] . '.mo';
            }
        }
        if ( is_readable( $catalog ) ) {
            load_textdomain( $domain, $catalog );
        }
    }

    public static function activate( $network_wide = false ) {
        if ( $network_wide ) {
            wp_die( esc_html__( 'Activa Vocabulary Pro individualmente en cada sitio, no en toda la red.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( self::conflicts() || ! self::$loaded ) {
            wp_die( esc_html__( 'Desactiva Vocabulary y Auditor antes de activar Vocabulary Pro. Sus datos se conservarán.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( self::transition_blockers() ) {
            wp_die( esc_html__( 'Finaliza o pausa los procesos existentes y deja que termine su bloque actual antes de cambiar de plugin.', 'taxocommerce-vocabulary-pro' ) );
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
        TCV_Pro_Classifier_Run::pause_approval();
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
                esc_html__( 'Vocabulary Pro no está operativo: Vocabulary o Auditor también está activo. Mantén activo solo el plugin integrado o los dos originales.', 'taxocommerce-vocabulary-pro' ) .
                '</p></div>';
        }
    }

    public static function register_core( $core ) {
        if ( ! is_object( $core ) || ! method_exists( $core, 'register_module' ) ) {
            return;
        }
        // Technical module metadata does not need gettext.
        $core->register_module( 'vocabulary-pro', array(
            'name' => 'TaxoCommerce Vocabulary Pro',
            'version' => TAXOCOMMERCE_VOCABULARY_PRO_VERSION,
            'status' => 'active',
            'description' => 'Conocimiento canónico, calidad del contenido y mejora local segura.',
            'admin_url' => admin_url( 'admin.php?page=taxocommerce-vocabulary-pro' ),
        ) );
    }
}
