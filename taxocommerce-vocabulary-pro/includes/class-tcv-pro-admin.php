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
        \TaxoCommerce\Auditor\Admin::render();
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
            array( 'audit', 'products', __( 'Products', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'labels', __( 'Vocabulary', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'attributes', __( 'Attributes', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'categories', __( 'Categories', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'pages', __( 'Pages', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'posts', __( 'Posts', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'faqs', 'FAQs' ),
            array( 'vocabulary', 'classifier', __( 'Review proposals', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'io', __( 'Import / Export', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'control', __( 'Control', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'auto-test', __( 'Vocabulary checks', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'auto-test', __( 'Audit checks', 'taxocommerce-vocabulary-pro' ) ),
            array( 'vocabulary', 'manual', __( 'Vocabulary manual', 'taxocommerce-vocabulary-pro' ) ),
            array( 'audit', 'manual', __( 'Audit manual', 'taxocommerce-vocabulary-pro' ) ),
        );
        echo '<nav class="nav-tab-wrapper tcv-pro-nav" aria-label="' . esc_attr__( 'Vocabulary Pro sections', 'taxocommerce-vocabulary-pro' ) . '">';
        foreach ( $views as $view ) {
            list( $type, $key, $label ) = $view;
            $args = 'audit' === $type ?
                array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => $key ) :
                array( 'page' => 'taxocommerce-vocabulary', 'tab' => $key );
            $selected = $type === $group && $key === $active;
            echo '<a class="nav-tab' . ( $selected ? ' nav-tab-active' : '' ) . '" href="' . esc_url( add_query_arg( $args, admin_url( 'admin.php' ) ) ) . '"' .
                ( $selected ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
        }
        echo '</nav>';
    }
}
