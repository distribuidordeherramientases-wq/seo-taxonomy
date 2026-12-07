<?php
/** Offline checks for unified catalog loading and WordPress language-pack precedence. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'TAXOCOMMERCE_VOCABULARY_PRO_FILE', dirname( __DIR__ ) . '/taxocommerce-vocabulary-pro.php' );
define( 'WP_LANG_DIR', sys_get_temp_dir() . '/tcvp-languages-' . uniqid( '', true ) );
$GLOBALS['tcvp_i18n_hooks'] = array();
$GLOBALS['tcvp_i18n_registered'] = array();
$GLOBALS['tcvp_i18n_loaded'] = array();
$GLOBALS['tcvp_i18n_locale'] = 'es_ES';
$GLOBALS['tcvp_i18n_has_catalog'] = false;

function tcvp_i18n_assert( $ok, $message ) {
    if ( ! $ok ) {
        throw new RuntimeException( 'Unified localization: ' . $message );
    }
}
function register_activation_hook( $file, $callback ) {}
function register_deactivation_hook( $file, $callback ) {}
function add_action( $hook, $callback, $priority = 10 ) {
    $GLOBALS['tcvp_i18n_hooks'][ $hook ][] = array( $callback, $priority );
}
function get_option( $key, $default = false ) {
    return 'active_plugins' === $key ? array( 'taxocommerce-vocabulary/taxocommerce-vocabulary.php' ) : $default;
}
function is_multisite() { return false; }
function plugin_basename( $file ) { return 'taxocommerce-vocabulary-pro/' . basename( $file ); }
function load_plugin_textdomain( $domain, $deprecated, $path ) {
    $GLOBALS['tcvp_i18n_registered'][] = array( $domain, $path );
    return true;
}
function is_textdomain_loaded( $domain ) { return $GLOBALS['tcvp_i18n_has_catalog']; }
function determine_locale() { return $GLOBALS['tcvp_i18n_locale']; }
function sanitize_file_name( $value ) { return preg_replace( '/[^A-Za-z0-9_@.-]/', '', $value ); }
function load_textdomain( $domain, $file ) {
    $GLOBALS['tcvp_i18n_loaded'][] = array( $domain, basename( $file ) );
    return true;
}

require dirname( __DIR__ ) . '/includes/class-tcv-pro.php';
TCV_Pro::register( TAXOCOMMERCE_VOCABULARY_PRO_FILE );
tcvp_i18n_assert( array() === $GLOBALS['tcvp_i18n_registered'] && array() === $GLOBALS['tcvp_i18n_loaded'], 'registration loads no translations before init' );
tcvp_i18n_assert( 1 === count( $GLOBALS['tcvp_i18n_hooks']['init'] ), 'one deferred loader, including when a legacy plugin is active' );
$loader = $GLOBALS['tcvp_i18n_hooks']['init'][0][0];

foreach ( array( 'es_ES' => 'es_ES', 'en_US' => 'en_US', 'fr_FR' => 'fr_FR', 'de_DE' => 'de_DE', 'nl_NL' => 'nl_NL', 'es_MX' => 'es_ES', 'en_GB' => 'en_US', 'fr_CA' => 'fr_FR', 'de_AT' => 'de_DE', 'nl_BE' => 'nl_NL' ) as $locale => $fallback ) {
    $GLOBALS['tcvp_i18n_locale'] = $locale;
    $GLOBALS['tcvp_i18n_loaded'] = array();
    call_user_func( $loader );
    tcvp_i18n_assert( array( array( 'taxocommerce-vocabulary-pro', 'taxocommerce-vocabulary-pro-' . $fallback . '.mo' ) ) === $GLOBALS['tcvp_i18n_loaded'], 'bundled catalog for ' . $locale );
}
tcvp_i18n_assert( array( 'taxocommerce-vocabulary-pro', 'taxocommerce-vocabulary-pro/languages' ) === $GLOBALS['tcvp_i18n_registered'][0], 'one package-wide WordPress translation path' );

$GLOBALS['tcvp_i18n_loaded'] = array();
$GLOBALS['tcvp_i18n_locale'] = 'it_IT';
call_user_func( $loader );
tcvp_i18n_assert( array() === $GLOBALS['tcvp_i18n_loaded'], 'unsupported locale does not load an unrelated language' );
$GLOBALS['tcvp_i18n_locale'] = 'es_ES';
$GLOBALS['tcvp_i18n_has_catalog'] = true;
call_user_func( $loader );
tcvp_i18n_assert( array() === $GLOBALS['tcvp_i18n_loaded'], 'already-loaded translations are preserved' );
$GLOBALS['tcvp_i18n_has_catalog'] = false;

mkdir( WP_LANG_DIR . '/plugins', 0777, true );
try {
    foreach ( array( '.mo', '.l10n.php' ) as $extension ) {
        $pack = WP_LANG_DIR . '/plugins/taxocommerce-vocabulary-pro-es_ES' . $extension;
        file_put_contents( $pack, 'official-pack-fixture' );
        call_user_func( $loader );
        tcvp_i18n_assert( array() === $GLOBALS['tcvp_i18n_loaded'], 'official ' . $extension . ' pack takes precedence' );
        unlink( $pack );
    }
} finally {
    foreach ( glob( WP_LANG_DIR . '/plugins/*' ) as $file ) {
        unlink( $file );
    }
    rmdir( WP_LANG_DIR . '/plugins' );
    rmdir( WP_LANG_DIR );
}
echo "Vocabulary Pro unified localization bootstrap: PASS\n";
