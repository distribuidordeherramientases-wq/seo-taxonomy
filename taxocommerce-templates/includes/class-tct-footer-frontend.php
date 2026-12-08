<?php
/**
 * Optional public footer adapters. Reuses the same escaped block renderer as Header.
 *
 * The active theme always owns the page shell; only supported footer content
 * callbacks or a block template-part are replaced after explicit publication.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Footer_Frontend {
    /** @var bool */
    private static $storefront_prepared = false;

    /** Register callbacks without adding data or changing theme options. */
    public static function boot() {
        add_shortcode( 'taxocommerce_footer', array( __CLASS__, 'shortcode' ) );
        if ( ! TaxoCommerce_Templates::policies_enabled() ) {
            return;
        }
        add_action( 'get_footer', array( __CLASS__, 'prepare_theme' ), 100 );
        add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
        add_filter( 'render_block_core/template-part', array( __CLASS__, 'template_part' ), 25, 2 );
    }

    /** Return the published market-specific footer only in public requests. */
    public static function render_current( $market = '', $wrapper = 'footer' ) {
        if ( ! TCT_Header_Frontend::is_frontend() ) {
            return '';
        }
        $market = '' === $market ? TCT_Header_Frontend::current_market() : $market;
        if ( ! is_string( $market ) || ! in_array( $market, TCT_Header_Editor::MARKETS, true ) ) {
            return '';
        }
        $layouts = TCT_Header_Publication::active( $market, 'footer' );
        return is_array( $layouts ) ? TCT_Header_Renderer::render_pair( $layouts, $market, $wrapper, 'footer' ) : '';
    }

    /** Do not load public styles for a site that has no active footer. */
    public static function enqueue() {
        if ( TCT_Header_Frontend::is_frontend() && is_array( TCT_Header_Publication::active( TCT_Header_Frontend::current_market(), 'footer' ) ) ) {
            wp_enqueue_style( 'tct-header-public', TCT_URL . 'assets/header-public.css', array(), TCT_VERSION );
        }
    }

    /** Intercept only supported themes, preserve unrelated footer hooks. */
    public static function prepare_theme() {
        if ( ! TCT_Header_Frontend::is_frontend()
            || ! is_array( TCT_Header_Publication::active( TCT_Header_Frontend::current_market(), 'footer' ) ) ) {
            return;
        }
        if ( 'storefront' === get_template() ) {
            self::prepare_storefront();
            return;
        }
        if ( 'generatepress' !== get_template() ) {
            return;
        }
        $priority = has_action( 'generate_footer', 'generate_construct_footer' );
        $widgets = has_action( 'generate_footer', 'generate_construct_footer_widgets' );
        if ( false === $priority && false === $widgets ) {
            return;
        }
        foreach ( array( 'generate_construct_footer_widgets', 'generate_construct_footer' ) as $callback ) {
            $position = has_action( 'generate_footer', $callback );
            if ( false === $position ) {
                continue;
            }
            remove_action( 'generate_footer', $callback, $position );
            add_action( 'generate_footer', static function () use ( $callback ) {
                if ( ! self::generatepress_active() && function_exists( $callback ) ) {
                    call_user_func( $callback );
                }
            }, $position );
        }
        add_action( 'generate_footer', array( __CLASS__, 'generatepress_footer' ), false === $priority ? 10 : $priority );
    }

    private static function generatepress_active() {
        return 'generatepress' === get_template()
            && TCT_Header_Frontend::is_frontend()
            && is_array( TCT_Header_Publication::active( TCT_Header_Frontend::current_market(), 'footer' ) );
    }

    /** Emit semantic footer when GeneratePress has yielded its native footer content. */
    public static function generatepress_footer() {
        if ( self::generatepress_active() ) {
            $html = self::render_current();
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block renderer escapes dynamic HTML.
        }
    }

    /** Replace Storefront widgets and credits inside its existing footer shell. */
    private static function prepare_storefront() {
        if ( self::$storefront_prepared ) {
            return;
        }
        $widgets = has_action( 'storefront_footer', 'storefront_footer_widgets' );
        $credits = has_action( 'storefront_footer', 'storefront_credit' );
        if ( false === $widgets && false === $credits ) {
            return;
        }
        foreach ( array( 'storefront_footer_widgets', 'storefront_credit' ) as $callback ) {
            $position = has_action( 'storefront_footer', $callback );
            if ( false === $position ) {
                continue;
            }
            remove_action( 'storefront_footer', $callback, $position );
            add_action( 'storefront_footer', static function () use ( $callback ) {
                if ( ! self::storefront_active() && function_exists( $callback ) ) {
                    call_user_func( $callback );
                }
            }, $position );
        }
        self::$storefront_prepared = true;
        add_action( 'storefront_footer', array( __CLASS__, 'storefront_footer' ), false === $widgets ? 20 : $widgets );
        add_filter( 'body_class', array( __CLASS__, 'storefront_body_class' ) );
    }

    private static function storefront_active() {
        return self::$storefront_prepared && 'storefront' === get_template()
            && TCT_Header_Frontend::is_frontend()
            && is_array( TCT_Header_Publication::active( TCT_Header_Frontend::current_market(), 'footer' ) );
    }

    /** Inside Storefront's existing <footer>, use a div, not a nested landmark. */
    public static function storefront_footer() {
        if ( self::storefront_active() ) {
            $html = self::render_current( '', 'div' );
            echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Block renderer escapes dynamic HTML.
        }
    }

    public static function storefront_body_class( $classes ) {
        if ( self::storefront_active() ) {
            $classes[] = 'tct-footer-storefront';
        }
        return $classes;
    }

    /**
     * Replace only block template parts with the footer area.
     * Header template parts and other regions retain their native content.
     */
    public static function template_part( $content, $block ) {
        if ( ! TCT_Header_Frontend::is_frontend() || ! is_array( $block )
            || empty( $block['attrs'] ) || ! is_array( $block['attrs'] ) ) {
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
        if ( 'footer' !== $area && ! ( '' === $area && 'footer' === $slug ) ) {
            return $content;
        }
        $html = self::render_current();
        return '' !== $html ? $html : $content;
    }

    /** For themes that expose an explicit footer widget or template zone. */
    public static function shortcode() {
        return self::render_current();
    }
}
