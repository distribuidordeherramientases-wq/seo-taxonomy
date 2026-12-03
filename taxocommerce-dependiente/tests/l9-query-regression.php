<?php
/**
 * PHP-only regression for L9 query generation from sealed facts.
 * Run with: php taxocommerce-dependiente/tests/l9-query-regression.php
 *
 * These tests do not require WordPress, live catalog data or an HTTP request.
 */
define( 'ABSPATH', __DIR__ . '/' );
if ( ! function_exists( 'sanitize_title' ) ) {
    function sanitize_title( $value ) {
        $value = mb_strtolower( (string) $value, 'UTF-8' );
        $value = strtr( $value, array(
            'á'=>'a', 'é'=>'e', 'í'=>'i', 'ó'=>'o', 'ú'=>'u', 'ñ'=>'n', 'ü'=>'u'
        ) );
        return trim( preg_replace( '/[^a-z0-9]+/u', '-', $value ), '-' );
    }
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
    function sanitize_text_field( $value ) {
        return trim( strip_tags( (string) $value ) );
    }
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
    function wp_strip_all_tags( $value ) {
        return strip_tags( (string) $value );
    }
}
require_once dirname( __DIR__ ) . '/includes/class-tcd-sources.php';

function tcd_l9_assert( $condition, $name ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAILED: " . $name . PHP_EOL );
        exit( 1 );
    }
}

$archived = array(
    'customer_need'=>'Necesito Kit de herramientas a batería, Equipamiento',
    'categories_detail'=>array(
        array( 'name'=>'Nuevos productos', 'taxonomy'=>'product_cat' ),
        array( 'name'=>'Prensadoras de tuberías', 'taxonomy'=>'product_cat' ),
    ),
    'vocabulary'=>array(
        'subtipo'=>array( array( 'label'=>'Kit de herramientas a batería' ) ),
        'tipo'=>array( array( 'label'=>'Prensadoras de tuberías' ) ),
        'aplicacion'=>array( array( 'label'=>'Tuberías y drenaje' ) ),
    ),
    'features'=>array( 'attribute_labels'=>array(
        'Tensión'=>array( '18 V' ), 'Capacidad'=>array( '2,0 Ah' ),
    ) ),
);
$title = 'Kit para Engarzar Tuberías Eléctricas, 2 Baterías de 18 V 2,0 Ah';
$need = TaxoCommerce_Dependiente_Sources::customer_need_from_facts( $archived, $title );
tcd_l9_assert( 0 === strpos( $need['query'], 'Busco ' ), 'legacy query replaced' );
tcd_l9_assert( false === stripos( $need['query'], 'Nuevos productos' ), 'temporary bucket ignored' );
tcd_l9_assert( false !== stripos( $need['query'], 'Engarzar Tuberías Eléctricas' ), 'source-backed pipe-crimping identity is preserved' );
tcd_l9_assert( false === stripos( $need['query'], 'Kit de herramientas a batería' ), 'generic contradictory subtype not appended' );
tcd_l9_assert( false !== stripos( $need['query'], '18 V' ), 'specific voltage kept' );
tcd_l9_assert( 'product' === $need['scope'], 'specific needs require exact product' );

// A family request must never require a random product ID; red colour alone
// is not a model, dimension, capacity or product-unique discriminator.
$family = TaxoCommerce_Dependiente_Sources::customer_need_from_facts( array(
    'customer_need'=>'Necesito zapatos genéricos para equipamiento',
    'categories_detail'=>array( array( 'name'=>'Calzado de seguridad', 'taxonomy'=>'product_cat' ) ),
    'vocabulary'=>array( 'tipo'=>array( array( 'label'=>'Calzado de seguridad' ) ) ),
    'features'=>array( 'attribute_labels'=>array( 'Color'=>array( 'rojo' ) ) ),
), 'Zapatos de trabajo rojos con puntera' );
tcd_l9_assert( 'family' === $family['scope'], 'colour-only is family-level' );
tcd_l9_assert( 0 === strpos( $family['query'], 'Busco ' ), 'family language rebuilt' );

$size = TaxoCommerce_Dependiente_Sources::customer_need_from_facts( array(
    'vocabulary'=>array( 'tipo'=>array( array( 'label'=>'Cubiertas solares para piscinas' ) ) ),
    'features'=>array(),
), 'Cubierta solar piscina 5,49 m de diámetro' );
tcd_l9_assert( 'product' === $size['scope'], 'dimension makes a specific request' );
tcd_l9_assert( false !== stripos( $size['query'], '5,49 m' ), 'dimension extracted without memorising title' );

$no_product = TaxoCommerce_Dependiente_Sources::customer_need_from_facts( array(
    'customer_need'=>'Necesito Herramienta genérica',
    'vocabulary'=>array( 'tipo'=>array( array( 'label'=>'Candados' ) ) ),
    'features'=>array(),
), 'Candado de cadena integrado para motocicleta' );
tcd_l9_assert( 'family' === $no_product['scope'], 'no identifier means family' );
tcd_l9_assert( false === stripos( $no_product['query'], 'Necesito Herramienta' ), 'obsolete stored need unused' );

// Regression fixtures reproduce source evidence; no expected ID enters the query builder.
$cases = array(
    array( '79206', 'VEVOR Alicates Prensadores de Tuberías 12-28 mm Alicates para Tubos con Cabezal Giratorio de 360° Alicates para Tubería', 'Prensadoras de tuberías PEX y multicapa', 'Tuberías, drenaje y desatasco', array( 'Alicates Prensadores de Tuberías', '12-28 mm' ), array( 'desatasco' ) ),
    array( '79779', 'VEVOR Motosierra de Pértiga a Gasolina, Motosierra Inalámbrica de 52 cc y 2 Tiempos con Barra de Corte de 35,6 cm', 'Motosierras', 'Corte y mantenimiento de vegetación', array( 'Motosierra de Pértiga a Gasolina', '52 cc', '35,6 cm' ), array( 'mantenimiento de vegetación' ) ),
    array( '83058', 'Bote Bolas Estaño Con Plomo 0,25mm 25.000 Ud', 'Bolas de estaño para BGA/reballing', 'Soldadura electrónica y microsoldadura', array( 'Bolas Estaño Con Plomo', '0,25mm' ), array( 'microsoldadura' ) ),
    array( '83651', 'Bote Bolas Estaño Sin Plomo 0,65mm 25.000 Ud', 'Bolas de estaño para BGA/reballing', 'Soldadura electrónica y microsoldadura', array( 'Sin Plomo', '0,65mm', '25.000 Ud' ), array( 'Con Plomo' ) ),
    array( '84789', 'Cable Adaptador Convertidor Nissan Obd1 14 Pines A Obdii 16 Pines', 'Cable/adaptador de diagnosis OBD', 'Diagnóstico y electrónica de vehículos', array( 'Nissan', '14 Pines', '16 Pines' ), array(  ) ),
    array( '107878', 'Mastech MS8910 Pinza Multímetro para medición de componentes SMD, resistencia y capacidad', 'Multímetros digitales', 'Detección y comprobación eléctrica', array( 'MS8910', 'Pinza Multímetro', 'SMD' ), array( 'comprobación eléctrica' ) ),
    array( '109216', 'Goma térmica para procesadores azul con alta conductividad térmica 7W/mK', 'Material térmico para electrónica', 'Soldadura electrónica y microsoldadura', array( 'Goma térmica para procesadores', '7W/mK' ), array( 'microsoldadura' ) ),
    array( '112269', 'Variac transformador de salida variable 1kva 0-250V 4 Amp para laboratorio y pruebas', 'Conectores y terminales', 'Detección y comprobación eléctrica', array( 'Variac transformador', '1kva', '0-250V', '4 Amp' ), array( 'Conectores', 'terminales' ) ),
    array( '121342', 'Soporte de Bomba Manual de Hierro Fundido VEVOR 23,7 × 23,7 × 66 cm', 'Bomba de agua', 'Riego y gestión del agua', array( 'Soporte de Bomba Manual', '23,7 × 23,7 × 66 cm' ), array( 'gestión del agua' ) ),
    array( '122270', 'Bomba Hidráulica de Simple Efecto VEVOR 12 V CC', 'Elevador de vehículo', 'Elevación y manipulación de vehículos', array( 'Bomba Hidráulica de Simple Efecto', '12 V' ), array( 'Elevador de vehículo' ) ),
    array( '124661', 'VEVOR Tornillo de Banco de Alta Resistencia con Yunque Ancho de Mordaza de 165 mm Apertura Máxima de 125 mm Cabezal', 'Tornillo de Banco', '', array( 'Tornillo de Banco', 'Mordaza', '165 mm', 'Apertura Máxima de 125 mm' ), array(  ) ),
    array( '131275', 'VEVOR Abrazadera de Horquillas de Tractor 149 cm Abrazadera en Horquillas de Paletas Carga de 907 kg Barra', 'Carretillas', 'Logística, embalaje y preparación de pedidos', array( 'Abrazadera de Horquillas de Tractor', '149 cm', '907 kg' ), array( 'Carretillas' ) ),
    array( '138856', 'Cortasetos DeWALT DCMHT567P2-SK (2 x 5,0 Ah + DCB1104)', 'Cortasetos', 'Corte y mantenimiento de vegetación', array( 'Cortasetos', 'DCMHT567P2-SK', '2 x 5,0 Ah' ), array( 'mantenimiento de vegetación' ) ),
    array( 'generic-us', 'Li-ion Battery for Electric Bicycle and Scooter 48V 20Ah BMS 30A', 'Power & Lighting', '', array( 'Battery for Electric Bicycle and Scooter', '48V', '20Ah', '30A' ), array( 'Power & Lighting' ) ),
    array( 'generic-de', 'Akku-Bohrschrauber 18 V mit zwei Akkus 5 Ah', 'Elektrowerkzeuge', '', array( 'Akku-Bohrschrauber', '18 V', '5 Ah' ), array( 'Elektrowerkzeuge' ) ),
);

$legacy_builder = new ReflectionMethod( TaxoCommerce_Dependiente_Sources::class, 'snapshot_customer_need_v2' );
$legacy_builder->setAccessible( true );
foreach ( $cases as $case ) {
    list( $id, $title, $type, $application, $required, $forbidden ) = $case;
    $facts = array(
        'customer_need_category' => $type,
        'vocabulary' => array( 'tipo' => array( array( 'label' => $type ) ), 'aplicacion' => array( array( 'label' => $application ) ) ),
        'features' => array(),
    );
    $need = TaxoCommerce_Dependiente_Sources::customer_need_from_facts( $facts, $title );
    $legacy = $legacy_builder->invoke( null, $type, $facts['vocabulary'], $facts['features'], $title );
    foreach ( $required as $fragment ) tcd_l9_assert( false !== stripos( $need['query'], $fragment ), $id . ' preserves ' . $fragment . ': ' . $need['query'] );
    foreach ( $forbidden as $fragment ) tcd_l9_assert( false === stripos( $need['query'], $fragment ), $id . ' rejects ' . $fragment );
    tcd_l9_assert( mb_strlen( $need['query'] ) <= 180, $id . ' public query length' );
    tcd_l9_assert( $need['scope'] === $legacy['scope'], $id . ' existing grading scope' );
    tcd_l9_assert( $legacy === TaxoCommerce_Dependiente_Sources::customer_need_from_facts( $facts, $title, true ), $id . ' M11 linguistic questions unchanged' );
    tcd_l9_assert( $need === TaxoCommerce_Dependiente_Sources::customer_need_from_facts( $facts, $title ), $id . ' deterministic frozen evidence' );
    echo $id . ' | ' . $legacy['query'] . ' => ' . $need['query'] . PHP_EOL;
}
$standalone = TaxoCommerce_Dependiente_Sources::customer_need_from_facts(
    array( 'features' => array( 'attribute_labels' => array( 'Tensión' => array( '18 V' ), 'Modelo' => array( 'AB1234' ), 'SKU' => array( 'SECRET-ID' ), 'Color' => array( 'rojo', 'azul' ) ) ) ),
    'Taladro percutor'
);
tcd_l9_assert( false !== stripos( $standalone['query'], 'Taladro percutor' ), 'native title without Vocabulary' );
tcd_l9_assert( false !== stripos( $standalone['query'], 'AB1234' ), 'source-backed model attribute' );
tcd_l9_assert( false === stripos( $standalone['query'], 'SECRET-ID' ), 'SKU not injected' );
tcd_l9_assert( false === stripos( $standalone['query'], 'rojo' ) && false === stripos( $standalone['query'], 'azul' ), 'no arbitrary variation value' );
echo "L9 expanded source-evidence regression passed.\n";

