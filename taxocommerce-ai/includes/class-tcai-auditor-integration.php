<?php
/**
 * Evidence-based product recommendations for AI-assisted product discovery.
 *
 * This is a read-only presentation of existing Auditor findings, not a claim
 * that a particular assistant will recommend or rank a product.
 *
 * @package TaxoCommerceAI
 */

defined( 'ABSPATH' ) || exit;

final class TCAI_Auditor_Integration {
    const OWNER = 'taxocommerce-auditor/taxocommerce-auditor.php';
    const OWNER_PRO = 'taxocommerce-vocabulary-pro/taxocommerce-vocabulary-pro.php';
    const MIN_VERSION = '0.3.29';

    public static function register() {
        add_filter( 'taxocommerce_auditor_report_views', array( __CLASS__, 'views' ), 10, 2 );
        add_action( 'taxocommerce_auditor_render_report_view', array( __CLASS__, 'render_view' ), 10, 3 );
        add_filter( 'taxocommerce_ai_capability_labels', array( __CLASS__, 'labels' ), 10, 3 );
    }

    private static function supported( $info ) {
        return version_compare( (string) ( $info['version'] ?? '0' ), self::MIN_VERSION, '>=' );
    }

    private static function authorized() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }
        $items = TCAI_Engine::inventory();
        return ( self::supported( $items[ self::OWNER ] ?? array() ) && TCAI_Engine::enabled( self::OWNER ) ) ||
            ( isset( $items[ self::OWNER_PRO ] ) && $items[ self::OWNER_PRO ]['active'] && TCAI_Engine::enabled( self::OWNER_PRO ) );
    }

    /** Describe the local capability even before authorization; it is not an API operation. */
    public static function labels( $labels, $owner, $info ) {
        if ( is_array( $labels ) && in_array( $owner, array( self::OWNER, self::OWNER_PRO ), true ) ) {
            $labels[] = ( self::OWNER_PRO === $owner || self::supported( $info ) )
                ? __( 'Recomendaciones IA (reglas locales, sin coste de API)', 'taxocommerce-ai' )
                : __( 'Recomendaciones IA (requiere Auditor 0.3.29 o posterior)', 'taxocommerce-ai' );
        }
        return $labels;
    }

    /** Supply a report view only while the host and permission are available. */
    public static function views( $views, $scope ) {
        if ( is_array( $views ) && 'products' === $scope && self::authorized() ) {
            $views['ai'] = __( 'Recomendaciones IA', 'taxocommerce-ai' );
        }
        return $views;
    }

    /** Recheck server-side authorization even if the render hook is called directly. */
    public static function render_view( $view, $scope, $report ) {
        if ( 'ai' !== $view || 'products' !== $scope || ! is_array( $report ) || ! self::authorized() ) {
            return;
        }
        self::render( $report );
    }

    /**
     * Map verified product findings to concrete editorial review tasks.
     *
     * @param array $report Latest product audit report.
     * @return array Recommendations from the retained report sample.
     */
    public static function from_report( $report ) {
        $guidance = array(
            'product_missing_title' => array( 'identity', __( 'Identificar el producto con un título preciso y verificable.', 'taxocommerce-ai' ) ),
            'product_missing_excerpt' => array( 'use_case', __( 'Redactar un resumen que indique qué es el producto y para qué sirve, usando solo datos confirmados.', 'taxocommerce-ai' ) ),
            'product_missing_description' => array( 'use_case', __( 'Documentar aplicaciones, límites, contenido y especificaciones respaldadas por la ficha del fabricante.', 'taxocommerce-ai' ) ),
            'product_without_category' => array( 'architecture', __( 'Asignar una categoría WooCommerce existente que corresponda a la función real del producto.', 'taxocommerce-ai' ) ),
            'product_attribute_title_conflict' => array( 'specifications', __( 'Contrastar el atributo y el título con la referencia del fabricante antes de corregir la especificación.', 'taxocommerce-ai' ) ),
            'product_tag_numeric_conflict' => array( 'specifications', __( 'Verificar la unidad y el valor técnico frente a la fuente original; no cambiar etiquetas automáticamente.', 'taxocommerce-ai' ) ),
            'product_title_excerpt_drift' => array( 'consistency', __( 'Comprobar que título y resumen describen el mismo artículo; la diferencia de palabras no prueba un error.', 'taxocommerce-ai' ) ),
            'product_no_stable_sku' => array( 'identity', __( 'Comprobar si existe una referencia o SKU estable del fabricante y documentarla si está verificada.', 'taxocommerce-ai' ) ),
            'product_unreadable' => array( 'technical', __( 'Reparar la lectura del producto antes de evaluar su información para asistentes.', 'taxocommerce-ai' ) ),
        );
        $rows = array();
        foreach ( (array) ( $report['findings_sample'] ?? array() ) as $finding ) {
            if ( ! is_array( $finding ) || 'product' !== (string) ( $finding['entity_type'] ?? '' ) ) {
                continue;
            }
            $code = (string) ( $finding['code'] ?? '' );
            if ( ! isset( $guidance[ $code ] ) ) {
                continue;
            }
            $rows[] = array(
                'entity_id' => absint( $finding['entity_id'] ?? 0 ),
                'title' => (string) ( $finding['title'] ?? '' ),
                'code' => $code,
                'area' => $guidance[ $code ][0],
                'evidence' => (string) ( $finding['evidence'] ?? '' ),
                'recommendation' => $guidance[ $code ][1],
                'priority' => (string) ( $finding['priority'] ?? 'P5' ),
                'status' => __( 'Revisión humana necesaria', 'taxocommerce-ai' ),
            );
        }
        return $rows;
    }

    /**
     * Render recommendations without fetching remote data or editing products.
     *
     * @param array $report Last persisted audit.
     */
    private static function render( $report ) {
        $rows = self::from_report( $report );
        // Localize labels at render time; keep stable area identifiers in the report contract.
        $areas = array(
            'identity' => __( 'Identidad', 'taxocommerce-ai' ),
            'use_case' => __( 'Usos', 'taxocommerce-ai' ),
            'architecture' => __( 'Arquitectura', 'taxocommerce-ai' ),
            'specifications' => __( 'Especificaciones', 'taxocommerce-ai' ),
            'consistency' => __( 'Coherencia', 'taxocommerce-ai' ),
            'technical' => __( 'Técnica', 'taxocommerce-ai' ),
        );
        echo '<h3>' . esc_html__( 'Recomendaciones para búsquedas con IA', 'taxocommerce-ai' ) . '</h3>';
        echo '<p>' . esc_html__( 'Propuestas basadas en hallazgos verificables del último análisis de productos. No son puntuaciones de ChatGPT, Copilot ni Gemini, ni garantizan recomendaciones. Ningún contenido se modifica automáticamente.', 'taxocommerce-ai' ) . '</p>';
        echo '<p>' . esc_html__( 'Cobertura: solo hallazgos incluidos en la muestra guardada del informe. Para revisar todo el catálogo, ejecuta la auditoría completa y consulta el JSON completo; esta vista no representa necesariamente todas las incidencias.', 'taxocommerce-ai' ) . '</p>';
        if ( empty( $rows ) ) {
            echo '<p>' . esc_html__( 'No hay recomendaciones sustentadas en los hallazgos conservados. Esto no certifica que los productos estén optimizados para IA.', 'taxocommerce-ai' ) . '</p>';
            return;
        }
        echo '<div class="taxocommerce-auditor-table"><table class="widefat striped"><thead><tr>';
        foreach ( array( __( 'Prioridad', 'taxocommerce-ai' ), __( 'Producto', 'taxocommerce-ai' ), __( 'Área', 'taxocommerce-ai' ), __( 'Evidencia', 'taxocommerce-ai' ), __( 'Propuesta', 'taxocommerce-ai' ), __( 'Estado', 'taxocommerce-ai' ) ) as $heading ) {
            echo '<th scope="col">' . esc_html( $heading ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( array_slice( $rows, 0, 200 ) as $row ) {
            $url = get_edit_post_link( $row['entity_id'], '' );
            echo '<tr><td>' . esc_html( $row['priority'] ) . '</td><td>';
            if ( $url ) {
                echo '<a href="' . esc_url( $url ) . '">' . esc_html( $row['title'] ) . '</a>';
            } else {
                echo esc_html( $row['title'] );
            }
            echo '<br><code>#' . esc_html( (string) $row['entity_id'] ) . '</code></td>';
            echo '<td>' . esc_html( $areas[ $row['area'] ] ?? $row['area'] ) . '</td><td>' . esc_html( $row['evidence'] ) . '</td>';
            echo '<td>' . esc_html( $row['recommendation'] ) . '</td><td>' . esc_html( $row['status'] ) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
}
