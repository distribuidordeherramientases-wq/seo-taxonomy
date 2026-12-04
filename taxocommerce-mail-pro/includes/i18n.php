<?php
/**
 * Load the independent edition's local catalogue for the current WordPress request.
 * WordPress.org language packs keep priority; local ZIP installations work offline.
 *
 * @package TaxoCommerceMailPro
 */
defined( 'ABSPATH' ) || exit;

/**
 * Resolve the administrator's locale using WordPress, without changing the site locale.
 *
 * @return void
 */
function tcmailpro_load_textdomain() {
    $domain = 'taxocommerce-mail-pro';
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


/**
 * Do not trigger WordPress just-in-time translations before init.
 *
 * Core may query extension metadata at plugins_loaded, when this text domain
 * has not yet been loaded. The translated label is resolved for later readers.
 *
 * @return string
 */
function tcmailpro_family_extension_description() {
    // WordPress Plugin Check requires literal gettext strings, not variables.
    if ( ! did_action( 'init' ) ) {
        return 'Manage several hosting email accounts inside WordPress through secure IMAP and SMTP.';
    }
    return __( 'Manage several hosting email accounts inside WordPress through secure IMAP and SMTP.', 'taxocommerce-mail-pro' );
}

/**
 * Register the optional Core module only after WordPress has initialised.
 *
 * Core emits its module-registration hook during plugins_loaded. Deferring the
 * actual registration avoids JIT translation notices in public REST responses,
 * while preserving translated descriptions in the admin module catalog.
 *
 * @param object $core Optional TaxoCommerce Core instance.
 * @return void
 */
function tcmailpro_register_core_module( $core ) {
    if ( ! is_object( $core ) || ! method_exists( $core, 'register_module' ) ) {
        return;
    }

    $register = static function () use ( $core ) {
        $core->register_module(
            'mail_pro',
            array(
                'name'        => 'TaxoCommerce Mail Pro',
                'version'     => TCMAILPRO_VERSION,
                'status'      => 'active',
                'description' => __( 'Private hosting email client.', 'taxocommerce-mail-pro' ),
                'admin_url'   => admin_url( 'admin.php?page=taxocommerce-mail-pro' ),
            )
        );
    };

    if ( did_action( 'init' ) ) {
        $register();
    } else {
        add_action( 'init', $register, 5 );
    }
}
