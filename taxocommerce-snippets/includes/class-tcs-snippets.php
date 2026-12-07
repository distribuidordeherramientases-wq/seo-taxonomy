<?php
/**
 * Independent snippet storage and public shortcode rendering.
 *
 * @package TaxoCommerceSnippets
 */

defined( 'ABSPATH' ) || exit;

/**
 * Owns the post type and all snippet data. No TaxoCommerce Core dependency.
 */
final class TCS_Snippets {
    const TYPE = 'tcs_snippet';
    const CODE_META = '_tcs_html';
    const ACTIVE_META = '_tcs_enabled';
    const SHORTCODE = 'taxocommerce_snippet';

    /**
     * Register a private administrative content type and its public shortcode.
     *
     * @return void
     */
    public static function register() {
        $labels = array(
            'name'               => __( 'Fragmentos', 'taxocommerce-snippets' ),
            'singular_name'      => __( 'Fragmento', 'taxocommerce-snippets' ),
            'menu_name'          => __( 'TaxoCommerce Snippets', 'taxocommerce-snippets' ),
            'all_items'          => __( 'Todos los fragmentos', 'taxocommerce-snippets' ),
            'add_new'            => __( 'Añadir', 'taxocommerce-snippets' ),
            'add_new_item'       => __( 'Nuevo fragmento', 'taxocommerce-snippets' ),
            'edit_item'          => __( 'Editar fragmento', 'taxocommerce-snippets' ),
            'new_item'           => __( 'Nuevo fragmento', 'taxocommerce-snippets' ),
            'search_items'       => __( 'Buscar fragmentos', 'taxocommerce-snippets' ),
            'not_found'          => __( 'No hay fragmentos.', 'taxocommerce-snippets' ),
            'not_found_in_trash' => __( 'No hay fragmentos en la papelera.', 'taxocommerce-snippets' ),
        );

        // Administrators only; no public query endpoint, permalink or REST exposure.
        $caps = array();
        foreach ( array(
            'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts',
            'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts',
            'edit_published_posts', 'create_posts',
        ) as $cap ) {
            $caps[ $cap ] = 'manage_options';
        }
        register_post_type(
            self::TYPE,
            array(
                'labels'             => $labels,
                'description'        => __( 'Fragmentos HTML seguros, reutilizables mediante shortcode.', 'taxocommerce-snippets' ),
                'public'             => false,
                'publicly_queryable' => false,
                'exclude_from_search'=> true,
                'show_ui'            => true,
                'show_in_menu'       => true,
                'show_in_rest'       => false,
                'menu_icon'          => 'dashicons-editor-code',
                'supports'           => array( 'title' ),
                'map_meta_cap'       => false,
                'capabilities'       => $caps,
                'rewrite'            => false,
                'query_var'          => false,
                'has_archive'        => false,
            )
        );
        add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
    }

    /**
     * Save allowed markup and enabled state, never executable PHP or JavaScript.
     *
     * @param int     $post_id WordPress ID.
     * @param WP_Post $post Post being saved.
     * @return void
     */
    public static function save( $post_id, $post ) {
        if ( self::TYPE !== $post->post_type || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
            return;
        }
        if ( ! isset( $_POST['tcs_snippet_nonce'] ) || ! is_string( $_POST['tcs_snippet_nonce'] ) ) {
            return;
        }
        $nonce = sanitize_text_field( wp_unslash( $_POST['tcs_snippet_nonce'] ) );
        if ( ! wp_verify_nonce( $nonce, 'tcs_snippet_save_' . $post_id ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_kses_post() explicitly sanitizes allowed HTML.
        $raw = isset( $_POST['tcs_snippet_html'] ) && is_string( $_POST['tcs_snippet_html'] ) ? wp_unslash( $_POST['tcs_snippet_html'] ) : '';
        $safe = wp_kses_post( $raw );
        update_post_meta( $post_id, self::CODE_META, $safe );

        $enabled = isset( $_POST['tcs_snippet_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['tcs_snippet_enabled'] ) ) ? '1' : '0';
        update_post_meta( $post_id, self::ACTIVE_META, $enabled );
    }

    /**
     * Render an active, published snippet. WordPress owns content storage and revisions.
     * No user-supplied code is evaluated and no nested shortcode execution is performed.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public static function shortcode( $atts = array() ) {
        $atts = shortcode_atts( array( 'id' => 0 ), (array) $atts, self::SHORTCODE );
        $id = absint( $atts['id'] );
        if ( 0 === $id ) {
            return '';
        }
        $post = get_post( $id );
        if ( ! $post || self::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
            return '';
        }
        if ( '1' !== (string) get_post_meta( $id, self::ACTIVE_META, true ) ) {
            return '';
        }
        return wp_kses_post( (string) get_post_meta( $id, self::CODE_META, true ) );
    }

    /**
     * Copyable native shortcode for a saved snippet.
     *
     * @param int $id Post ID.
     * @return string
     */
    public static function code( $id ) {
        return '[' . self::SHORTCODE . ' id="' . absint( $id ) . '"]';
    }
}
