<?php
/**
 * Published header integration through theme and block hooks.
 *
 * The document shell belongs to the active theme or Templates page template.
 * Only the header region is replaced; drafts are never rendered here.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Header_Frontend {
    /** @var bool Whether native Storefront callbacks were adapted for this request. */
    private static $storefront_prepared = false;

    /** Register integrations without changing any saved theme setting. */
    public static function boot() {
        // Keep existing shortcode content inert when policies are suspended.
        add_shortcode( 'taxocommerce_header', array( __CLASS__, 'shortcode' ) );
        if ( ! TaxoCommerce_Templates::policies_enabled() ) {
            return;
        }
        // The route and its market are resolved before the theme loads its header.
        add_action( 'get_header', array( __CLASS__, 'prepare_theme' ), 100 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_filter( 'render_block_core/template-part', array( __CLASS__, 'template_part' ), 20, 2 );
    }

    /**
     * Whether this request can display a published site header.
     *
     * @return bool
     */
    public static function is_frontend() {
        if ( is_admin() || ! TaxoCommerce_Templates::policies_enabled()
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST )
            || ( defined( 'WP_CLI' ) && WP_CLI )
            || ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() )
            || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() )
            || ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() )
            || is_feed() || is_embed()
            || doing_action( 'woocommerce_email_header' )
            || doing_action( 'woocommerce_email_footer' ) ) {
            return false;
        }
        return true;
    }

    /**
     * Reuse the country already resolved for this request, without requiring Core.
     *
     * @return string Supported market code.
     */
    public static function current_market() {
        $market = '';
        foreach ( array( 'tct_template_country', 'dht_pilot_market', 'dht_cookie_policy_market' ) as $key ) {
            if ( isset( $GLOBALS[ $key ] ) && is_string( $GLOBALS[ $key ] )
                && in_array( strtoupper( $GLOBALS[ $key ] ), TCT_Header_Editor::MARKETS, true ) ) {
                $market = strtoupper( $GLOBALS[ $key ] );
                break;
            }
        }
        if ( '' === $market ) {
            $market = TCT_Designs::market_for_request();
        }
        /** Allow an independent multilingual integration to resolve its market. */
        $market = apply_filters( 'taxocommerce_templates_header_market', $market );
        return is_string( $market ) && in_array( strtoupper( $market ), TCT_Header_Editor::MARKETS, true )
            ? strtoupper( $market ) : 'ES';
    }

    /**
     * Return the active responsive header, or an empty string for normal fallback.
     *
     * @param string $market Optional explicit market supplied by a page template.
     * @param string $wrapper Header element, or div inside a theme's existing header.
     * @return string Escaped HTML produced by the shared renderer.
     */
    public static function render_current( $market = '', $wrapper = 'header' ) {
        if ( ! self::is_frontend() ) {
            return '';
        }
        $market = '' === $market ? self::current_market() : $market;
        if ( ! is_string( $market ) || ! in_array( $market, TCT_Header_Editor::MARKETS, true ) ) {
            return '';
        }
        $layouts = TCT_Header_Publication::active( $market );
        return is_array( $layouts ) ? TCT_Header_Renderer::render_pair( $layouts, $market, $wrapper ) : '';
    }

    /** Enqueue only when this request has a published header and policies are on. */
    public static function enqueue() {
        if ( self::is_frontend() && is_array( TCT_Header_Publication::active( self::current_market() ) ) ) {
            wp_enqueue_style( 'tct-header-public', TCT_URL . 'assets/header-public.css', array(), TCT_VERSION );
        }
    }

    /**
     * Describe automatic integration; other classic themes can use the shortcode.
     *
     * Built-in Templates page shells always support the published header region.
     * No unsupported theme header is removed or hidden with CSS.
     *
     * @return array
     */
    public static function integration_status( $part = 'header' ) {
        $mode = 'template';
        if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
            $mode = 'block_theme';
        } elseif ( 'generatepress' === get_template() ) {
            $mode = 'generatepress';
        } elseif ( 'storefront' === get_template() ) {
            $mode = 'storefront';
        }
        return array(
            'mode' => $mode,
            'automatic_theme_header' => 'template' !== $mode,
            'shortcode' => 'footer' === $part ? '[taxocommerce_footer]' : '[taxocommerce_header]',
        );
    }

    /** Adapt supported native headers while preserving each theme's document shell. */
    public static function prepare_theme() {
        if ( ! self::is_frontend()
            || ! is_array( TCT_Header_Publication::active( self::current_market() ) ) ) {
            return;
        }
        if ( 'storefront' === get_template() ) {
            self::prepare_storefront();
            return;
        }
        if ( 'generatepress' !== get_template() ) {
            return;
        }
        $priority = has_action( 'generate_header', 'generate_construct_header' );
        if ( false === $priority ) {
            // A page builder or a page-level layout may deliberately own this area.
            return;
        }
        remove_action( 'generate_header', 'generate_construct_header', $priority );
        add_action( 'generate_header', array( __CLASS__, 'generatepress_header' ), $priority );
        add_filter( 'generate_navigation_location', array( __CLASS__, 'navigation_location' ), 100 );
        add_filter( 'option_generate_menu_plus_settings', array( __CLASS__, 'menu_plus_settings' ), 100 );
    }

    /** Keep Storefront containers, skip links and third-party callbacks in place. */
    private static function prepare_storefront() {
        if ( self::$storefront_prepared ) {
            return;
        }
        $position = has_action( 'storefront_header', 'storefront_site_branding' );
        if ( false === $position && false === has_action( 'storefront_header', 'storefront_primary_navigation' ) ) {
            // A builder has already replaced the native header content.
            return;
        }
        foreach ( array( 'storefront_site_branding', 'storefront_secondary_navigation', 'storefront_product_search', 'storefront_primary_navigation', 'storefront_header_cart' ) as $callback ) {
            $priority = has_action( 'storefront_header', $callback );
            if ( false === $priority ) {
                continue;
            }
            remove_action( 'storefront_header', $callback, $priority );
            // Restore only callbacks actually present, at their original priority.
            add_action( 'storefront_header', static function () use ( $callback ) {
                if ( ! self::storefront_active() ) {
                    call_user_func( $callback );
                }
            }, $priority );
        }
        self::$storefront_prepared = true;
        add_action( 'storefront_header', array( __CLASS__, 'storefront_header' ), false === $position ? 20 : $position );
        add_filter( 'body_class', array( __CLASS__, 'storefront_body_class' ) );
    }

    /** Whether this request still has the Storefront publication used by the adapter. */
    private static function storefront_active() {
        return self::$storefront_prepared && 'storefront' === get_template() && self::is_frontend()
            && is_array( TCT_Header_Publication::active( self::current_market() ) );
    }

    /** Render inside Storefront's existing masthead without nesting header landmarks. */
    public static function storefront_header() {
        if ( ! self::storefront_active() ) {
            return;
        }
        $html = self::render_current( '', 'div' );
        if ( '' !== $html ) {
            // Preserve the native skip-link target without exposing search buttons
            // to Storefront navigation.js, which treats its first button as a toggle.
            echo '<span id="site-navigation" tabindex="-1"></span>';
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes every dynamic attribute and text fragment.
        }
    }

    /** Scope the masthead spacing adjustment to an active Storefront adapter. */
    public static function storefront_body_class( $classes ) {
        if ( self::storefront_active() ) {
            $classes[] = 'tct-header-storefront';
        }
        return $classes;
    }

    /** Output only the published region; retain the native callback on fallback. */
    public static function generatepress_header() {
        $html = self::render_current();
        if ( '' !== $html ) {
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared renderer escapes every dynamic attribute and text fragment.
        } elseif ( function_exists( 'generate_construct_header' ) ) {
            generate_construct_header();
        }
    }

    /**
     * Suppress a second primary navigation only while a published header is active.
     *
     * @param string $location Native navigation location.
     * @return string
     */
    public static function navigation_location( $location ) {
        return self::is_frontend() && is_array( TCT_Header_Publication::active( self::current_market() ) ) ? '' : $location;
    }

    /**
     * Prevent the optional GeneratePress mobile header from duplicating the pair.
     *
     * @param mixed $settings Native Menu Plus settings; never written back.
     * @return mixed
     */
    public static function menu_plus_settings( $settings ) {
        if ( is_array( $settings ) && self::is_frontend()
            && is_array( TCT_Header_Publication::active( self::current_market() ) ) ) {
            $settings['mobile_header'] = 'disable';
            $settings['mobile_header_sticky'] = 'disable';
        }
        return $settings;
    }

    /**
     * Replace only a block template part explicitly identified as the header area.
     *
     * @param string $content Original template-part HTML.
     * @param array  $block Parsed core/template-part block.
     * @return string
     */
    public static function template_part( $content, $block ) {
        if ( ! self::is_frontend() || ! is_array( $block ) || empty( $block['attrs'] )
            || ! is_array( $block['attrs'] ) ) {
            return $content;
        }
        $attrs = $block['attrs'];
        $area = isset( $attrs['area'] ) && is_string( $attrs['area'] ) ? $attrs['area'] : '';
        $slug = isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) ? $attrs['slug'] : '';
        if ( '' === $area && '' !== $slug && function_exists( 'get_block_template' ) ) {
            $theme = isset( $attrs['theme'] ) && is_string( $attrs['theme'] ) ? $attrs['theme'] : get_stylesheet();
            $part = get_block_template( $theme . '//' . $slug, 'wp_template_part' );
            if ( is_object( $part ) && isset( $part->area ) ) {
                $area = (string) $part->area;
            }
        }
        if ( 'header' !== $area && ! ( '' === $area && 'header' === $slug ) ) {
            return $content;
        }
        $html = self::render_current();
        return '' !== $html ? $html : $content;
    }

    /**
     * Explicit integration for a header location in another classic theme.
     *
     * The theme owner replaces its header region with this shortcode; inserting
     * the shortcode into page content does not remove a theme's existing header.
     *
     * @return string
     */
    public static function shortcode() {
        return self::render_current();
    }
}
