<?php
/**
 * Bridge for existing WordPress shortcodes in published TaxoCommerce headers.
 *
 * The shortcode implementation always belongs to the registering plugin.
 *
 * @package TaxoCommerceTemplates
 */
defined( 'ABSPATH' ) || exit;

final class TCT_Header_Shortcodes {
    /**
     * Accept one plain, self-contained shortcode (optionally with attributes).
     * Reject markup, PHP, nested/enclosing shortcodes and multi-shortcode input.
     *
     * @param string $value User-configured shortcode.
     * @return string Registered shortcode tag, or empty string.
     */
    public static function registered_tag( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 700 ) {
            return '';
        }
        $value = trim( $value );
        if ( ! preg_match( '/^\\[([A-Za-z][A-Za-z0-9_-]{0,63})(?:[ \\t]+([^\\[\\]<>]{1,512}))?[ \\t]*\\/?\\]$/D', $value, $matches ) ) {
            return '';
        }
        return shortcode_exists( $matches[1] ) ? $matches[1] : '';
    }

    /**
     * Render only the native WordPress shortcode callback if it is registered.
     * A disabled or missing plugin leaves no shortcode text visible to visitors.
     *
     * @param string $value Shortcode configured in the block.
     * @return string
     */
    public static function render( $value ) {
        $tag = self::registered_tag( $value );
        if ( '' === $tag ) {
            return '';
        }
        $output = do_shortcode( trim( $value ) );
        return is_string( $output ) ? $output : '';
    }
}
