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
    const ALIAS_META = '_tcs_shortcode_name';

    /** @var array<string,int> Custom tags registered during this request. */
    private static $aliases = array();

    /** @var array<int,bool> Guards against circular or excessive nested references. */
    private static $rendering = array();

    /** @var string One of collision/invalid, used only in the save redirect. */
    private static $save_error = '';


    /**
     * Register a private administrative content type and its public shortcode.
     *
     * @return void
     */
    public static function register() {
        // The private CPT is needed for shortcode lookup on the storefront, but its labels are administrative.
        $admin = is_admin();
        $labels = array();
        if ( $admin ) {
            $labels = array(
                'name'               => __( 'Fragmentos', 'taxocommerce-snippets' ),
                'singular_name'      => __( 'Fragmento', 'taxocommerce-snippets' ),
                'menu_name'          => __( 'TaxoCommerce Snippets', 'taxocommerce-snippets' ),
                'all_items'          => __( 'Snippets', 'taxocommerce-snippets' ),
                'add_new'            => __( 'Añadir', 'taxocommerce-snippets' ),
                'add_new_item'       => __( 'Nuevo fragmento', 'taxocommerce-snippets' ),
                'edit_item'          => __( 'Editar fragmento', 'taxocommerce-snippets' ),
                'new_item'           => __( 'Nuevo fragmento', 'taxocommerce-snippets' ),
                'search_items'       => __( 'Buscar fragmentos', 'taxocommerce-snippets' ),
                'not_found'          => __( 'No hay fragmentos.', 'taxocommerce-snippets' ),
                'not_found_in_trash' => __( 'No hay fragmentos en la papelera.', 'taxocommerce-snippets' ),
            );
        }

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
                'description'        => $admin ? __( 'Fragmentos de HTML seguro y shortcodes registrados, reutilizables con nombres propios.', 'taxocommerce-snippets' ) : '',
                'public'             => false,
                'publicly_queryable' => false,
                'exclude_from_search'=> true,
                'show_ui'            => true,
                // Join the existing TaxoCommerce family menu when Core is present.
                // On an independent installation, keep the native standalone menu.
                'show_in_menu'       => function_exists( 'taxocommerce_core' ) ? 'taxocommerce-core' : true,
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
     * Validate a human-readable shortcode name without introducing arbitrary code.
     * Accept names with or without surrounding square brackets.
     *
     * @param mixed $value Raw administrative field.
     * @return string Lowercase tag or empty string.
     */
    public static function normalize_alias( $value ) {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = trim( $value );
        if ( preg_match( '/^\\[([^\\[\\]]+)\\]$/D', $value, $match ) ) {
            $value = $match[1];
        }
        $value = strtolower( $value );
        return preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $value ) ? $value : '';
    }

    /**
     * Prevent overwriting a native/plugin shortcode or claiming another snippet's tag.
     *
     * @param string $alias Validated tag.
     * @param int    $post_id Current snippet ID.
     * @return bool
     */
    public static function alias_conflicts( $alias, $post_id ) {
        if ( '' === $alias || self::SHORTCODE === $alias ) {
            return true;
        }
        if ( shortcode_exists( $alias ) && ( ! isset( self::$aliases[ $alias ] ) || (int) self::$aliases[ $alias ] !== (int) $post_id ) ) {
            return true;
        }
        $page = 1;
        do {
            // Bounded ID-only scans avoid unindexed postmeta queries.
            $ids = get_posts(
                array(
                    'post_type'      => self::TYPE,
                    'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ),
                    'fields'         => 'ids',
                    'posts_per_page' => 100,
                    'paged'          => $page,
                    'no_found_rows'  => true,
                )
            );
            foreach ( $ids as $id ) {
                if ( (int) $id !== (int) $post_id && $alias === get_post_meta( $id, self::ALIAS_META, true ) ) {
                    return true;
                }
            }
            ++$page;
        } while ( count( $ids ) === 100 );
        return false;
    }

    /**
     * Register admin-created names after native and third-party shortcode handlers.
     * Never replace an already-registered shortcode owned by another plugin.
     *
     * @return void
     */
    public static function register_aliases() {
        $page = 1;
        do {
            $ids = get_posts(
                array(
                    'post_type'      => self::TYPE,
                    'post_status'    => 'publish',
                    'fields'         => 'ids',
                    'posts_per_page' => 100,
                    'paged'          => $page,
                    'no_found_rows'  => true,
                )
            );
            foreach ( $ids as $post_id ) {
                if ( '1' !== (string) get_post_meta( $post_id, self::ACTIVE_META, true ) ) {
                    continue;
                }
                $alias = get_post_meta( $post_id, self::ALIAS_META, true );
                if ( ! is_string( $alias ) || $alias !== self::normalize_alias( $alias ) || '' === $alias || self::SHORTCODE === $alias || shortcode_exists( $alias ) ) {
                    continue;
                }
                self::$aliases[ $alias ] = (int) $post_id;
                add_shortcode( $alias, array( __CLASS__, 'shortcode_alias' ) );
            }
            ++$page;
        } while ( count( $ids ) === 100 );
    }

    /**
     * Resolve a registered custom name to its associated snippet.
     * Attributes are intentionally not interpreted as PHP or template code.
     *
     * @param array|string $atts Shortcode attributes (unused).
     * @param string|null  $content Enclosed content (unused).
     * @param string       $tag Registered shortcode name.
     * @return string
     */
    public static function shortcode_alias( $atts = array(), $content = null, $tag = '' ) {
        return isset( self::$aliases[ $tag ] ) ? self::render_id( self::$aliases[ $tag ] ) : '';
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
        self::$save_error = '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_kses_post() explicitly sanitizes allowed HTML.
        $raw = isset( $_POST['tcs_snippet_html'] ) && is_string( $_POST['tcs_snippet_html'] ) ? wp_unslash( $_POST['tcs_snippet_html'] ) : '';
        $safe = wp_kses_post( $raw );
        update_post_meta( $post_id, self::CODE_META, $safe );

        $enabled = isset( $_POST['tcs_snippet_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['tcs_snippet_enabled'] ) ) ? '1' : '0';
        update_post_meta( $post_id, self::ACTIVE_META, $enabled );

        if ( isset( $_POST['tcs_snippet_alias'] ) && is_string( $_POST['tcs_snippet_alias'] ) ) {
            $raw_alias = trim( sanitize_text_field( wp_unslash( $_POST['tcs_snippet_alias'] ) ) );
            $alias = self::normalize_alias( $raw_alias );
            if ( '' !== $raw_alias && '' === $alias ) {
                self::$save_error = 'invalid';
            } elseif ( '' !== $alias && self::alias_conflicts( $alias, $post_id ) ) {
                self::$save_error = 'collision';
            } else {
                update_post_meta( $post_id, self::ALIAS_META, $alias );
            }
        }
    }

    /**
     * Report alias validation errors after WordPress redirects from a post save.
     *
     * @param string $location WordPress redirect.
     * @return string
     */
    public static function save_redirect( $location ) {
        return self::$save_error ? add_query_arg( 'tcs_snippet_error', self::$save_error, $location ) : $location;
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
        return self::render_id( absint( $atts['id'] ) );
    }

    /**
     * Resolve stored markup and existing shortcodes, avoiding circular references.
     *
     * @param int $id Snippet ID.
     * @return string
     */
    private static function render_id( $id ) {
        $id = absint( $id );
        if ( 0 === $id || isset( self::$rendering[ $id ] ) || count( self::$rendering ) >= 8 ) {
            return '';
        }
        $post = get_post( $id );
        if ( ! $post || self::TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
            return '';
        }
        if ( '1' !== (string) get_post_meta( $id, self::ACTIVE_META, true ) ) {
            return '';
        }
        self::$rendering[ $id ] = true;
        try {
            $safe = wp_kses_post( (string) get_post_meta( $id, self::CODE_META, true ) );
            // The input is filtered HTML; any dynamic output comes from existing WordPress shortcode callbacks.
            return false === strpos( $safe, '[' ) ? $safe : do_shortcode( $safe );
        } finally {
            unset( self::$rendering[ $id ] );
        }
    }

    /**
     * Copyable native shortcode for a saved snippet.
     *
     * @param int $id Post ID.
     * @return string
     */
    public static function code( $id ) {
        $alias = get_post_meta( absint( $id ), self::ALIAS_META, true );
        if ( is_string( $alias ) && '' !== $alias && $alias === self::normalize_alias( $alias ) && self::SHORTCODE !== $alias && ( ! shortcode_exists( $alias ) || ( isset( self::$aliases[ $alias ] ) && (int) self::$aliases[ $alias ] === absint( $id ) ) ) ) {
            return '[' . $alias . ']';
        }
        return self::legacy_code( $id );
    }

    /** Preserve old shortcodes so existing templates and pages do not break. */
    public static function legacy_code( $id ) {
        return '[' . self::SHORTCODE . ' id="' . absint( $id ) . '"]';
    }
}
