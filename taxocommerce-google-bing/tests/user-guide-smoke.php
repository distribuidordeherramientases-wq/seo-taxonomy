<?php
/** User Guide contract smoke: no WordPress or network required. */
$root = dirname( __DIR__ );
$main = file_get_contents( $root . '/taxocommerce-google-bing.php' );
$guide = file_get_contents( $root . '/includes/class-taxocommerce-google-bing-user-guide.php' );
$css = file_get_contents( $root . '/assets/user-guide.css' );
$checks = array(
 'main loads guide' => strpos($main,'class-taxocommerce-google-bing-user-guide.php')!==false,
 'registers guide' => strpos($main,'TaxoCommerce_Google_Bing_User_Guide::register()')!==false,
 'allowlisted tab' => strpos($main,"'google_trends', 'user_guide'")!==false,
 'tab navigation' => strpos($main,"'user_guide'       => 'User Guide'")!==false,
 'renders guide' => strpos($main,'TaxoCommerce_Google_Bing_User_Guide::render()')!==false,
 'two manuals' => strpos($guide,'User Manual')!==false && strpos($guide,'Technical Manual')!==false,
 'permission check' => strpos($guide,"current_user_can( 'manage_options' )")!==false,
 'read-only documentation' => strpos($guide,'<form')===false && strpos($guide,'wp_remote_get(')===false && strpos($guide,'update_option(')===false,
 'semantic headings and index' => strpos($guide,'<h2>')!==false && strpos($guide,'<h3>')!==false && strpos($guide,'tgb-guide__index')!==false,
 'active analysis blocks' => strpos($guide,'once informes')!==false,
 'responsive styles' => strpos($css,'@media(max-width:600px)')!==false,
);
foreach ($checks as $label=>$ok) { if (!$ok) {print( 'FAIL: '.$label.PHP_EOL);exit(1);} }
echo "Insights User Guide smoke passed.\n";

/* Render both manuals with a gettext marker to detect literal navigation labels. */
define( 'ABSPATH', __DIR__ );
define( 'TAXOCOMMERCE_GOOGLE_BING_VERSION', '1.1.86' );
function __( $text, $domain ) {
    if ( 'taxocommerce-google-bing' !== $domain ) {
        throw new RuntimeException( 'Unexpected text domain: ' . $domain );
    }
    return 'i18n:' . $text;
}
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $url ) { return esc_attr( $url ); }
function esc_html_e( $text, $domain ) { echo esc_html( __( $text, $domain ) ); }
function esc_attr_e( $text, $domain ) { echo esc_attr( __( $text, $domain ) ); }
function esc_html__( $text, $domain ) { return esc_html( __( $text, $domain ) ); }
function current_user_can( $capability ) { return 'manage_options' === $capability; }
function wp_unslash( $value ) { return $value; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function add_query_arg( $args, $url ) { return $url . '?' . http_build_query( $args ); }
require $root . '/includes/class-taxocommerce-google-bing-user-guide.php';

$navigation = array(
    'user' => array(
        'intro' => '¿Para qué sirve?', 'start' => 'Primeros pasos',
        'connections' => 'Connections', 'search' => 'Google Search',
        'analytics' => 'Google Analytics', 'bing' => 'Bing', 'trends' => 'Google Trends',
        'analysis' => 'Analysis', 'export' => 'Actualización y exportación',
        'autotest' => 'Auto Test: antes y después', 'questions' => 'Preguntas habituales',
    ),
    'technical' => array(
        'scope' => 'Alcance y requisitos', 'architecture' => 'Arquitectura del plugin',
        'connections' => 'Conexiones y OAuth', 'reports' => 'Descarga y persistencia de informes',
        'analysis' => 'Motor Analysis', 'trends' => 'Google Trends',
        'data' => 'Datos, opciones y compatibilidad', 'security' => 'Seguridad y privacidad',
        'performance' => 'Caché y límites de ejecución', 'tests' => 'Pruebas y despliegue',
        'support' => 'Diagnóstico y mantenimiento', 'autotest' => 'Auto Test y despliegues',
    ),
);
foreach ( $navigation as $mode => $labels ) {
    $_GET['tgb_manual'] = $mode;
    ob_start();
    TaxoCommerce_Google_Bing_User_Guide::render();
    $html = ob_get_clean();
    $prefix = 'technical' === $mode ? 'tgb-tech-' : 'tgb-user-';
    foreach ( $labels as $key => $label ) {
        $link = 'href="#' . $prefix . $key . '">i18n:' . esc_html( $label ) . '</a>';
        if ( false === strpos( $html, $link ) || false === strpos( $html, 'id="' . $prefix . $key . '"' ) ) {
            throw new RuntimeException( 'Missing localized manual navigation or section: ' . $mode . '/' . $key );
        }
    }
    if ( 'user' === $mode ) {
        foreach ( array( 'Qué hacer', 'Resumen', 'Search Console', 'Contenido', 'Estructura', 'Catálogo', 'Tendencias', 'Plan de acción', 'Competencia', 'Proveedores', 'Fuentes' ) as $label ) {
            if ( false === strpos( $html, '<li>i18n:' . esc_html( $label ) . '</li>' ) ) {
                throw new RuntimeException( 'Unlocalized report label: ' . $label );
            }
        }
    }
}
unset( $_GET['tgb_manual'] );
echo "Insights localized manual navigation and report names: PASS\n";
