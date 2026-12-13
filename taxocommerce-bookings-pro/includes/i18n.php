<?php
/**
 * Load the independent edition's local catalogue for the current WordPress request.
 * WordPress.org language packs keep priority; local ZIP installations work offline.
 *
 * @package TaxoCommerceBookingsPro
 */
defined( 'ABSPATH' ) || exit;

/**
 * Resolve the administrator's locale using WordPress, without changing the site locale.
 *
 * @return void
 */
function tcbp_load_textdomain() {
    $domain = 'taxocommerce-bookings-pro';
    if ( is_textdomain_loaded( $domain ) ) {
        return;
    }
    $locale = sanitize_file_name( determine_locale() );
    if ( '' === $locale ) {
        return;
    }
    $official = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
    if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) {
        return;
    }
    $base = dirname( __DIR__ ) . '/languages/' . $domain . '-';
    $catalog = $base . $locale . '.mo';
    if ( ! is_readable( $catalog ) ) {
        // Use the bundled base language for regional/formality variants.
        $language = strtolower( explode( '_', $locale, 2 )[0] );
        $locales = array( 'es' => 'es_ES', 'en' => 'en_US', 'fr' => 'fr_FR', 'de' => 'de_DE', 'nl' => 'nl_NL' );
        if ( ! isset( $locales[$language] ) ) {
            return;
        }
        $catalog = $base . $locales[$language] . '.mo';
    }
    if ( is_readable( $catalog ) ) {
        // Register the selected catalogue for the actual request locale, not its fallback name.
        load_textdomain( $domain, $catalog, $locale );
    }
}
