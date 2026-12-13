<?php
/** One administration surface; legacy page slugs remain registered aliases. */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_Admin {
    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ), 70 );
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
    }

    public static function menu() {
        $core = function_exists( 'taxocommerce_core' ) || defined( 'TAXOCOMMERCE_CORE_VERSION' );
        $parent = $core ? 'taxocommerce-core' : TCV_Pro::SLUG;
        if ( $core ) {
            add_submenu_page( $parent, 'TaxoCommerce Vocabulary Pro', 'Vocabulary Pro', 'manage_options', TCV_Pro::SLUG, array( __CLASS__, 'render' ) );
        } else {
            add_menu_page( 'TaxoCommerce Vocabulary Pro', 'Vocabulary Pro', 'manage_options', TCV_Pro::SLUG, array( __CLASS__, 'render' ), 'dashicons-tag', 56 );
        }
        // Do not remove the legacy registrations: WordPress and Core use
        // their parent mappings for permission checks and existing links.
        add_submenu_page( $parent, 'Vocabulary Pro', 'Vocabulary', 'manage_options', 'taxocommerce-vocabulary', array( 'TCV_Admin', 'render' ) );
        add_submenu_page( $parent, 'Vocabulary Pro', 'Auditor', 'manage_options', 'taxocommerce-auditor', array( '\\TaxoCommerce\\Auditor\\Admin', 'render' ) );
    }

    public static function render() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
        $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
        if ( 'semantic-ai' === $tab ) {
            echo '<div class="wrap">';
            self::header();
            self::navigation( 'pro', 'semantic-ai' );
            TCV_Pro_AI_Request::render_status();
            TCV_Pro_AI_Editorial::render();
            TCV_Pro_AI_Review::render();
            echo '</div>';
        } else {
            \TaxoCommerce\Auditor\Admin::render();
        }
    }

    public static function assets( $hook ) {
        // Hide only the two compatibility sidebar entries. Leave their pages
        // registered and their original content/form URLs functional.
        wp_register_style( 'tcv-pro-navigation', false, array(), TAXOCOMMERCE_VOCABULARY_PRO_VERSION );
        wp_enqueue_style( 'tcv-pro-navigation' );
        wp_add_inline_style( 'tcv-pro-navigation', '#adminmenu a[href="admin.php?page=taxocommerce-vocabulary"],#adminmenu a[href="admin.php?page=taxocommerce-auditor"]{display:none}' );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page selection.
        $page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
        if ( in_array( $page, array( TCV_Pro::SLUG, 'taxocommerce-vocabulary', 'taxocommerce-auditor' ), true ) || false !== strpos( (string) $hook, 'taxocommerce-vocabulary' ) || false !== strpos( (string) $hook, 'taxocommerce-auditor' ) ) {
            wp_enqueue_style( 'tcv-pro-family-header', plugin_dir_url( TAXOCOMMERCE_VOCABULARY_PRO_FILE ) . 'assets/family-header.css', array(), TAXOCOMMERCE_VOCABULARY_PRO_VERSION );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
            $tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
            if ( TCV_Pro::SLUG === $page && 'semantic-ai' === $tab ) {
                wp_enqueue_script( 'tcvp-ai-response', plugin_dir_url( TAXOCOMMERCE_VOCABULARY_PRO_FILE ) . 'assets/ai-response.js', array(), TAXOCOMMERCE_VOCABULARY_PRO_VERSION, true );
            }
        }
    }

    /** One self-contained family header for all registered and legacy routes. */
    public static function header() {
        $plugin = get_file_data( TAXOCOMMERCE_VOCABULARY_PRO_FILE, array( 'released' => 'Release Date' ) );
        $released = (string) ( $plugin['released'] ?? '' );
        $history_file = dirname( __DIR__ ) . '/CHANGELOG.md';
        $history = is_readable( $history_file ) ? file_get_contents( $history_file ) : '';
        echo '<header class="tc-family-hero"><span class="tc-family-hero__emblem" aria-hidden="true"><span class="dashicons dashicons-tag"></span></span>';
        echo '<div class="tc-family-hero__copy"><p class="tc-family-hero__eyebrow">TaxoCommerce</p><h1>Vocabulary Pro</h1><p class="tc-family-hero__desc">' . esc_html__( 'Vocabulario canónico y atributos técnicos compartidos. Clasificador propone; Vocabulary conserva el dato canónico.', 'taxocommerce-vocabulary-pro' ) . '</p></div>';
        echo '<div class="tc-family-hero__history-zone">';
        if ( is_string( $history ) && '' !== trim( $history ) ) {
            echo '<details class="tc-family-history"><summary>' . esc_html__( 'Historial', 'taxocommerce-vocabulary-pro' ) . '</summary><div class="tc-family-history__content">' . esc_html( $history ) . '</div></details>';
        }
        echo '</div><div class="tc-family-hero__meta"><span class="tc-family-hero__version">v' . esc_html( TAXOCOMMERCE_VOCABULARY_PRO_VERSION ) . '</span>';
        if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $released ) ) {
            echo '<span class="tc-family-hero__updated">' . esc_html( $released ) . '</span>';
        }
        echo '</div><span class="tc-family-hero__art" aria-hidden="true"><i></i><i></i><i></i></span></header>';
    }

    public static function navigation( $group, $active ) {
        $views = array(
            array( 'audit', 'products', __( 'Productos', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'labels', __( 'Vocabulario', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'attributes', __( 'Atributos', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'categories', __( 'Categorías', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'pages', __( 'Páginas', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'posts', __( 'Posts', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'faqs', 'FAQs' ),
            array( 'vocabulary', 'classifier', __( 'Clasificador', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'io', __( 'Importar / Exportar', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'control', __( 'Control', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'auto-test', __( 'Autocheck de Vocabulary', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'auto-test', __( 'Autocheck de Auditor', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'manual', __( 'Manual de Vocabulary', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'manual', __( 'Manual de Auditor', 'taxocommerce-vocabulary-pro' ) ),
        );
        $views[] = array( 'pro', 'semantic-ai', __( 'Revisión semántica con IA', 'taxocommerce-vocabulary-pro' ) );
        echo '<nav class="nav-tab-wrapper tcv-pro-nav" aria-label="' . esc_attr__( 'Secciones de Vocabulary Pro', 'taxocommerce-vocabulary-pro' ) . '">';
        foreach ( $views as $view ) {
            list( $type, $key, $label ) = $view;
            $args = 'pro' === $type ? array( 'page' => 'taxocommerce-vocabulary-pro', 'tab' => $key ) : ( 'audit' === $type ?
                array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => $key ) :
                array( 'page' => 'taxocommerce-vocabulary', 'tab' => $key ) );
            $selected = $type === $group && $key === $active;
            echo '<a class="nav-tab' . ( $selected ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( $args, admin_url( 'admin.php' ) ) ) . '"' .
                ( $selected ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
    }
}
