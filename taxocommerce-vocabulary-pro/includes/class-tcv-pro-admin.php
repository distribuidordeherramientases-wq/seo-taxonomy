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
            self::navigation( 'pro', 'semantic-ai' );
            TCV_Pro_AI_Editorial::render();
            TCV_Pro_AI_Review::render();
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
            array( 'vocabulary', 'classifier', __( 'Revisar propuestas', 'taxocommerce-vocabulary-pro' ) ),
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
