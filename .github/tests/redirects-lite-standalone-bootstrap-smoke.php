<?php
/**
 * Offline gettext, locale and import-boundary regression for Redirects Lite.
 *
 * Run from a fresh PHP CLI process; excluded from the distribution package.
 */
if ( 'cli' !== PHP_SAPI || defined( 'ABSPATH' ) ) {
    exit;
}

// Resolve the plugin root from the repository-level test location.
$plugin_dir = dirname( __DIR__, 2 ) . '/taxocommerce-redirects-lite';

// Define the WordPress shims only after the CLI guard has run.
class WP_Error {
    private $code;
    public function __construct( $code, $message = '' ) { $this->code = $code; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_parse_url( $url ) { return parse_url( $url ); }
function home_url( $path = '/' ) { return 'https://example.test' . $path; }
function wp_check_invalid_utf8( $value ) { return is_string( $value ) && preg_match( '//u', $value ) ? $value : ''; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return trim( preg_replace( '/[\\x00-\\x1f\\x7f]/', '', strip_tags( $value ) ) ); }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- CLI-only WordPress API shims must retain their original names.
( static function () {
    /** Report the failing invariant in the CLI log without printing raw control characters. */
    function tcrl_assert( $condition, $message ) {
        if ( ! $condition ) {
            throw new RuntimeException( htmlspecialchars( $message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) );
        }
    }

    define( 'ABSPATH', __DIR__ . '/' );
    $fixture = sys_get_temp_dir() . '/tcrl-i18n-' . bin2hex( random_bytes( 8 ) );
    define( 'WP_LANG_DIR', $fixture );
    $GLOBALS['tcrl_locale'] = 'es_ES';
    $GLOBALS['tcrl_loaded'] = false;
    $GLOBALS['tcrl_calls'] = array();
    $GLOBALS['tcrl_hooks'] = array();
    $GLOBALS['tcrl_filters'] = array();

    function add_action( $hook, $callback, $priority = 10 ) {
        $GLOBALS['tcrl_hooks'][ $hook ][] = array( $callback, $priority );
    }
    /** Record filter registration without running admin callbacks. */
    function add_filter( $hook, $callback, $priority = 10 ) {
        $GLOBALS['tcrl_filters'][ $hook ][] = array( $callback, $priority );
        return true;
    }
    function register_activation_hook( $file, $callback ) {}
    function determine_locale() {
        return $GLOBALS['tcrl_locale'];
    }
    function sanitize_file_name( $name ) {
        return preg_replace( '/[^A-Za-z0-9_-]/', '', $name );
    }
    function is_textdomain_loaded( $domain ) {
        return $GLOBALS['tcrl_loaded'];
    }
    function load_textdomain( $domain, $path, $locale = null ) {
        $GLOBALS['tcrl_calls'][] = array( $domain, $path, $locale );
        return true;
    }

    /** Remove a temporary file without loading WordPress in the CLI test. */
    function wp_delete_file( $file ) {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- CLI shim for wp_delete_file(), scoped to temporary fixtures.
        return unlink( $file );
    }

    /** Parse gettext source entries and keep their ordering deterministic. */
    function tcrl_po( $path ) {
        $entries = array();
        $id = null;
        $value = '';
        $part = '';
        $flush = static function () use ( &$entries, &$id, &$value, &$part ) {
            if ( null !== $id ) {
                tcrl_assert( ! array_key_exists( $id, $entries ), 'Duplicate gettext key.' );
                $entries[ $id ] = $value;
            }
            $id = null;
            $value = '';
            $part = '';
        };
        foreach ( file( $path, FILE_IGNORE_NEW_LINES ) as $line ) {
            if ( 0 === strpos( $line, 'msgid ' ) ) {
                $flush();
                $id = json_decode( substr( $line, 6 ), true );
                $part = 'id';
            } elseif ( 0 === strpos( $line, 'msgstr ' ) ) {
                $value = json_decode( substr( $line, 7 ), true );
                $part = 'value';
            } elseif ( isset( $line[0] ) && '"' === $line[0] ) {
                $fragment = json_decode( $line, true );
                if ( 'id' === $part ) {
                    $id .= $fragment;
                } elseif ( 'value' === $part ) {
                    $value .= $fragment;
                }
            } elseif ( '' === trim( $line ) ) {
                $flush();
            }
        }
        $flush();
        ksort( $entries );
        return $entries;
    }

    /** Read the compiled MO catalog so the regression checks what WordPress loads. */
    function tcrl_mo( $path ) {
        $bytes = file_get_contents( $path );
        tcrl_assert( strlen( $bytes ) >= 28, 'MO header exists.' );
        $header = unpack( 'Vmagic/Vrevision/Vcount/Voriginal/Vtranslation/Vhash_size/Vhash_offset', substr( $bytes, 0, 28 ) );
        tcrl_assert( 0x950412de === $header['magic'] && 0 === $header['revision'], 'Valid GNU MO.' );
        $entries = array();
        for ( $i = 0; $i < $header['count']; ++$i ) {
            $key = unpack( 'Vlength/Voffset', substr( $bytes, $header['original'] + 8 * $i, 8 ) );
            $value = unpack( 'Vlength/Voffset', substr( $bytes, $header['translation'] + 8 * $i, 8 ) );
            tcrl_assert( $key['offset'] + $key['length'] < strlen( $bytes ) && $value['offset'] + $value['length'] < strlen( $bytes ), 'MO entry bounds.' );
            $id = substr( $bytes, $key['offset'], $key['length'] );
            tcrl_assert( ! array_key_exists( $id, $entries ), 'Unique MO entry.' );
            $entries[ $id ] = substr( $bytes, $value['offset'], $value['length'] );
        }
        ksort( $entries );
        return $entries;
    }

    require $plugin_dir . '/taxocommerce-redirects-lite.php';
    $plugin = '\TaxoCommerce\Redirects_Lite\Plugin';
    tcrl_assert( is_callable( $GLOBALS['tcrl_filters']['admin_body_class'][0][0] ?? null ), 'Admin branding registers its body-class filter.' );
    tcrl_assert( isset( $GLOBALS['tcrl_hooks']['init'] ), 'Load catalogs on init.' );
    tcrl_assert( array( array( 'TaxoCommerce\Redirects_Lite\Plugin', 'load_translations' ), 1 ) === $GLOBALS['tcrl_hooks']['init'][0], 'Translations load before admin rendering.' );
    tcrl_assert( empty( $GLOBALS['tcrl_calls'] ), 'No premature gettext loading.' );

    // Compare every bundled source/compiled pair and check locale selection.
    $stem = $plugin_dir . '/languages/taxocommerce-redirects-lite';
    $pot = tcrl_po( $stem . '.pot' );
    tcrl_assert( count( $pot ) >= 48, 'Administrative gettext inventory.' );
    $save_labels = array( 'es_ES' => 'Guardar', 'en_US' => 'Save', 'fr_FR' => 'Enregistrer', 'de_DE' => 'Speichern', 'nl_NL' => 'Opslaan' );
    foreach ( $save_labels as $locale => $label ) {
        $po = tcrl_po( $stem . '-' . $locale . '.po' );
        $mo = tcrl_mo( $stem . '-' . $locale . '.mo' );
        tcrl_assert( array_keys( $po ) === array_keys( $pot ) && $mo === $po, 'POT/PO/MO agreement: ' . $locale );
        foreach ( $po as $key => $value ) {
            tcrl_assert( '' === $key || '' !== $value, 'No empty translations.' );
            preg_match_all( '/%(?:\d+\$)?[sdif]/', $key, $source_formats );
            preg_match_all( '/%(?:\d+\$)?[sdif]/', $value, $target_formats );
            sort( $source_formats[0] );
            sort( $target_formats[0] );
            tcrl_assert( $source_formats[0] === $target_formats[0], 'Preserve printf placeholders.' );
        }
        tcrl_assert( $label === $mo['Guardar'], 'Localize a representative button.' );
        $GLOBALS['tcrl_locale'] = $locale;
        $GLOBALS['tcrl_calls'] = array();
        $plugin::load_translations();
        tcrl_assert( array( array( 'taxocommerce-redirects-lite', $stem . '-' . $locale . '.mo', $locale ) ) === $GLOBALS['tcrl_calls'], 'Exact request locale: ' . $locale );
    }
    foreach ( array( 'es_MX' => 'es_ES', 'en_GB' => 'en_US', 'fr_CA' => 'fr_FR', 'de_DE_formal' => 'de_DE', 'nl_BE' => 'nl_NL' ) as $locale => $fallback ) {
        $GLOBALS['tcrl_locale'] = $locale;
        $GLOBALS['tcrl_calls'] = array();
        $plugin::load_translations();
        tcrl_assert( array( array( 'taxocommerce-redirects-lite', $stem . '-' . $fallback . '.mo', $locale ) ) === $GLOBALS['tcrl_calls'], 'Fallback uses actual locale: ' . $locale );
    }
    $GLOBALS['tcrl_locale'] = 'it_IT';
    $GLOBALS['tcrl_calls'] = array();
    $plugin::load_translations();
    tcrl_assert( empty( $GLOBALS['tcrl_calls'] ), 'Unsupported locale uses source strings.' );
    $GLOBALS['tcrl_locale'] = 'fr_FR';
    $GLOBALS['tcrl_loaded'] = true;
    $plugin::load_translations();
    tcrl_assert( empty( $GLOBALS['tcrl_calls'] ), 'Do not replace an already loaded domain.' );
    $GLOBALS['tcrl_loaded'] = false;

    // Temporary files exercise official-catalog precedence without modifying the plugin tree.
    $official = $fixture . '/plugins/taxocommerce-redirects-lite-fr_FR.mo';
    $official_php = substr( $official, 0, -3 ) . '.l10n.php';
    try {
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Isolated CLI fixture, outside the WordPress installation.
        tcrl_assert( mkdir( dirname( $official ), 0700, true ), 'Create isolated fixture.' );
        tcrl_assert( false !== file_put_contents( $official, 'fixture' ), 'Create official catalog fixture.' );
        $plugin::load_translations();
        tcrl_assert( empty( $GLOBALS['tcrl_calls'] ), 'Official MO takes precedence.' );
        tcrl_assert( wp_delete_file( $official ), 'Remove the MO fixture before checking PHP catalog precedence.' );
        tcrl_assert( false !== file_put_contents( $official_php, '<?php return array();' ), 'Create official PHP catalog fixture.' );
        $plugin::load_translations();
        tcrl_assert( empty( $GLOBALS['tcrl_calls'] ), 'Official PHP catalog takes precedence.' );
    } finally {
        foreach ( array( $official, $official_php ) as $file ) {
            if ( is_file( $file ) ) {
                wp_delete_file( $file );
            }
        }
        foreach ( array( dirname( $official ), $fixture ) as $directory ) {
            if ( is_dir( $directory ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only directories created for this isolated CLI test.
                rmdir( $directory );
            }
        }
    }

    $GLOBALS['tcrl_can_manage'] = false;
    $GLOBALS['tcrl_nonce_valid'] = false;
    $GLOBALS['tcrl_nonce_checks'] = 0;
    function current_user_can( $capability ) {
        return 'manage_options' === $capability && $GLOBALS['tcrl_can_manage'];
    }
    function esc_html__( $message, $domain ) {
        return htmlspecialchars( $message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
    }
    function __( $message, $domain ) {
        return $message;
    }
    function wp_die( $message ) {
        throw new RuntimeException( 'Standalone WordPress die shim invoked.' );
    }
    function check_admin_referer( $action ) {
        ++$GLOBALS['tcrl_nonce_checks'];
        if ( 'tcrl_manage' !== $action || ! $GLOBALS['tcrl_nonce_valid'] ) {
            throw new RuntimeException( 'Invalid nonce' );
        }
    }

    // Shared normalizers reject markup and dangerous path forms for both entry points.
    foreach ( array( '/categoria/herramienta-123', '/producto/cafe%20molido', '/producto/%C3%A1rbol' ) as $valid_path ) {
        tcrl_assert( $valid_path === $plugin::normalize_target( $valid_path ), 'Preserve legitimate local paths: ' . $valid_path );
    }
    foreach ( array( '/<script>alert(1)</script>', '/%3Cscript%3Ealert(1)%3C/script%3E', '/%253Csvg%253E',
        '/&#x3c;script&#x3e;', '/ruta\\\\maliciosa', '/ruta?x=1', '/ruta#fragmento', '/ruta/../admin', '//evil.example/ruta',
        'javascript:alert(1)', array( 'unexpected' ) ) as $unsafe_path ) {
        tcrl_assert( is_wp_error( $plugin::normalize_target( $unsafe_path ) ), 'Reject unsafe target input.' );
    }
    foreach ( array( '/<img src=x onerror=alert(1)>', '/%3Csvg%3E', '/wp-json/%2e%2e' ) as $unsafe_origin ) {
        tcrl_assert( is_wp_error( $plugin::normalize_origin( $unsafe_origin ) ), 'Reject unsafe origin input.' );
    }
    tcrl_assert( '/categoria' === $plugin::normalize_origin( 'https://example.test/categoria' ), 'Preserve same-site absolute origin compatibility.' );
    tcrl_assert( is_wp_error( $plugin::normalize_target( 'https://evil.example/ruta' ) ), 'Reject external absolute targets.' );

    // The import boundary must reject malformed JSON and non-string path fields.
    $source = file_get_contents( $plugin_dir . '/taxocommerce-redirects-lite.php' );
    tcrl_assert( false !== strpos( $source, 'JSON_ERROR_NONE !== json_last_error()' ), 'Malformed JSON is rejected.' );
    tcrl_assert( false !== strpos( $source, "! is_string( $row['origin_url'] ) || ! is_string( $row['target_url'] )" ), 'Imported path values must be strings.' );
    tcrl_assert( false !== strpos( $source, 'sanitize_text_field( $decoded ) !== $decoded' ), 'Shared path validator applies WordPress text sanitization.' );
    tcrl_assert( false === strpos( $source, 'Domain Path:' ), 'Custom translation loading does not declare an unused Domain Path.' );
    tcrl_assert( false !== strpos( $source, 'WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload metadata is not request text' ), 'The upload superglobal exception is narrow and documented.' );
    tcrl_assert( false !== strpos( $source, '$valid_error = is_int( $error ) || ( is_string( $error ) && ctype_digit( $error ) )' ), 'Upload error metadata must be an integer or digit string.' );
    tcrl_assert( false !== strpos( $source, '$valid_size  = is_int( $size ) || ( is_string( $size ) && ctype_digit( $size ) )' ), 'Upload size metadata must be an integer or digit string.' );
    tcrl_assert( false !== strpos( $source, '! is_uploaded_file( $file[\'tmp_name\'] )' ), 'Only genuine HTTP uploads are read.' );
    tcrl_assert( false !== strpos( $source, 'wp_unslash( $_POST[\'origin_url\'] )' ) && false !== strpos( $source, 'normalize_path_input() in save() before storage' ), 'Manual form input is passed to the same validator without lossy pre-sanitization.' );

    // Exercise the import guard before any access to an uploaded file.
    $_FILES = array();
    try {
        $plugin::import();
        throw new LogicException( 'Unauthorized import was accepted.' );
    } catch ( RuntimeException $error ) {
        tcrl_assert( 'Standalone WordPress die shim invoked.' === $error->getMessage(), 'Reject unauthorized imports.' );
    }
    tcrl_assert( 0 === $GLOBALS['tcrl_nonce_checks'], 'Reject unauthorized users before nonce verification.' );
    $GLOBALS['tcrl_can_manage'] = true;
    try {
        $plugin::import();
        throw new LogicException( 'Import without a valid nonce was accepted.' );
    } catch ( RuntimeException $error ) {
        tcrl_assert( 'Invalid nonce' === $error->getMessage(), 'Reject import requests without a valid nonce.' );
    }
    $GLOBALS['tcrl_nonce_valid'] = true;
    tcrl_assert( 'No se recibió el archivo.' === $plugin::import(), 'Valid administrator request preserves missing-file response.' );
    $_FILES['redirects_json'] = array(
        'error' => UPLOAD_ERR_OK,
        'size' => '1e3',
        'tmp_name' => '/tmp/not-an-upload',
        'name' => 'redirects.json',
    );
    tcrl_assert( 'Archivo JSON inválido o demasiado grande.' === $plugin::import(), 'Reject non-integer upload size metadata before reading a file.' );
    $_FILES['redirects_json'] = array(
        'error' => array( UPLOAD_ERR_OK ),
        'size' => 100,
        'tmp_name' => '/tmp/not-an-upload',
        'name' => 'redirects.json',
    );
    tcrl_assert( 'Archivo JSON inválido o demasiado grande.' === $plugin::import(), 'Reject non-scalar upload error metadata.' );
    tcrl_assert( 4 === $GLOBALS['tcrl_nonce_checks'], 'Every administrator import attempt verifies the nonce.' );
    echo "OK: Redirects Lite native gettext and administrator locale regression\n";
} )();
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
