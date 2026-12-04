<?php
/**
 * Mail Pro must not trigger gettext before init.
 *
 * Regression for the REST JSON response contamination reported in #3245.
 * Run: php taxocommerce-mail-pro/tests/early-i18n-smoke.php
 *
 * @package TaxoCommerceMailPro
 */
if ( 'cli' !== PHP_SAPI ) {
    exit( 1 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'TCMAILPRO_VERSION', '0.1.5' );
$GLOBALS['tcmailpro_test_action_counts'] = array();
$GLOBALS['tcmailpro_test_hooks'] = array();
$GLOBALS['tcmailpro_test_translated'] = array();

function did_action( $hook ) {
    return (int) ( $GLOBALS['tcmailpro_test_action_counts'][ $hook ] ?? 0 );
}
function add_action( $hook, $callback, $priority = 10 ) {
    $GLOBALS['tcmailpro_test_hooks'][ $hook ][ (int) $priority ][] = $callback;
}
function __( $message, $domain ) {
    if ( 'taxocommerce-mail-pro' !== $domain ) {
        throw new RuntimeException( 'Unexpected text domain.' );
    }
    if ( ! did_action( 'init' ) ) {
        // Simulates WordPress _load_textdomain_just_in_time notice without output.
        throw new RuntimeException( 'Gettext invoked before init.' );
    }
    $GLOBALS['tcmailpro_test_translated'][] = $message;
    return 'localized:' . $message;
}
function admin_url( $path ) {
    return 'https://example.test/wp-admin/' . $path;
}
function tcmailpro_expect( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . PHP_EOL );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/includes/i18n.php';

class TCMAILPRO_Early_Core_Probe {
    public $modules = array();
    public function register_module( $id, $metadata ) {
        $this->modules[ $id ] = $metadata;
        return true;
    }
}

$source = file_get_contents( dirname( __DIR__ ) . '/taxocommerce-mail-pro.php' );
tcmailpro_expect( is_string( $source ), 'Plugin main file readable.' );
tcmailpro_expect(
    false !== strpos( $source, "add_action( 'taxocommerce_core_register_modules', 'tcmailpro_register_core_module' );" ),
    'Optional Core module uses deferred callback.'
);
tcmailpro_expect(
    false !== strpos( $source, "'description' => tcmailpro_translate_after_init(" ),
    'Family extension metadata uses guarded translator.'
);

$core = new TCMAILPRO_Early_Core_Probe();
$english = 'Manage several hosting email accounts inside WordPress through secure IMAP and SMTP.';
ob_start();
tcmailpro_expect(
    $english === tcmailpro_translate_after_init( $english ),
    'Early family catalog uses original description without triggering gettext.'
);
tcmailpro_register_core_module( $core );
tcmailpro_expect( array() === $core->modules, 'Core registration waits until init.' );
tcmailpro_expect(
    1 === count( $GLOBALS['tcmailpro_test_hooks']['init'][5] ?? array() ),
    'Exactly one late module registration is scheduled.'
);
tcmailpro_expect( '' === ob_get_clean(), 'No early HTML output can corrupt a REST JSON response.' );
tcmailpro_expect( array() === $GLOBALS['tcmailpro_test_translated'], 'No gettext invoked before init.' );

$GLOBALS['tcmailpro_test_action_counts']['init'] = 1;
foreach ( $GLOBALS['tcmailpro_test_hooks']['init'][5] as $callback ) {
    $callback();
}
tcmailpro_expect(
    'localized:Private hosting email client.' === $core->modules['mail_pro']['description'],
    'Core module receives translated description after init.'
);
tcmailpro_expect( 'TaxoCommerce Mail Pro' === $core->modules['mail_pro']['name'], 'Module identity is preserved.' );
tcmailpro_expect( TCMAILPRO_VERSION === $core->modules['mail_pro']['version'], 'Module version preserved.' );
tcmailpro_expect(
    'localized:' . $english === tcmailpro_translate_after_init( $english ),
    'Family extension receives translated description after init.'
);
$already_initialized = new TCMAILPRO_Early_Core_Probe();
tcmailpro_register_core_module( $already_initialized );
tcmailpro_expect( isset( $already_initialized->modules['mail_pro'] ), 'Late registration also works immediately.' );
tcmailpro_expect( count( $GLOBALS['tcmailpro_test_translated'] ) === 3, 'Only late descriptions load gettext.' );

echo 'Mail Pro early-i18n and REST JSON cleanliness smoke OK.' . PHP_EOL;
