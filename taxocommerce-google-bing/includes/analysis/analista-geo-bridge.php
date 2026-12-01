<?php
/**
 * Insights-owned Analysis endpoint. Legacy renderers remain unchanged and are
 * reused for evidence and presentation, without calling the old AJAX action.
 */
defined( 'ABSPATH' ) || exit;

require_once dirname( __DIR__ ) . '/class-taxocommerce-insights-data-quality.php';
require_once __DIR__ . '/analista-mercado-ejecutivo.php';
require_once __DIR__ . '/analista-direccion.php';
require_once __DIR__ . '/analista-contenido.php';
require_once __DIR__ . '/analista-estructura.php';
require_once __DIR__ . '/analista-search-console.php';
require_once __DIR__ . '/analista-catalogo.php';
require_once __DIR__ . '/analista-tendencias.php';
require_once __DIR__ . '/analista-proveedores.php';
require_once __DIR__ . '/analista-source-quality.php';
require_once __DIR__ . '/analista-navegacion.php';
if ( ! function_exists( 'taxocommerce_insights_indicators_build' ) ) {
    require_once __DIR__ . '/analista-indicadores.php';
}

/**
 * Insights owns its report catalog, including when the historical lazy
 * renderer is unavailable. Keep the old public registry for its consumers.
 * Every callback is validated only when its report is requested.
 *
 * @return array
 */
function taxocommerce_google_bing_analysis_reports() {
    $reports = array(
        'directrices' => array(
            'label' => __( 'Indicadores para la acción', 'taxocommerce-google-bing' ),
            'description' => __( 'Semanas o meses completos, comparativas de GSC y GA4 y patrones medibles. No prescribe decisiones.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_indicators_build',
            'renderer' => 'taxocommerce_insights_indicators_render',
            'period_kind' => 'calendar',
            'layer' => 'consolidation',
            'payload_field' => '',
        ),
        'resumen' => array(
            'label' => __( 'Resumen', 'taxocommerce-google-bing' ),
            'description' => __( 'Visibilidad, evolución, GA4, búsqueda interna y arquitectura general.', 'taxocommerce-google-bing' ),
            'renderer' => 'seo_analista_lazy_render_summary',
            'layer' => 'consolidation',
        ),
        'search_console' => array(
            'label' => __( 'Search Console', 'taxocommerce-google-bing' ),
            'description' => __( 'Consultas, páginas, posiciones, distribución y movimiento orgánico.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_search_build',
            'renderer' => 'taxocommerce_insights_search_render',
            'payload_field' => 'search_console_data',
            'requires' => array( 'seo_analista_get_data' ),
        ),
        'contenido' => array(
            'label' => __( 'Contenido', 'taxocommerce-google-bing' ),
            'description' => __( 'Mediciones de contenido, visibilidad y señales editoriales de entradas, páginas y productos.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_content_build',
            'renderer' => 'taxocommerce_insights_content_render',
            'payload_field' => 'content_data',
            'requires' => array( 'seo_analista_content_work' ),
        ),
        'estructura' => array(
            'label' => __( 'Estructura', 'taxocommerce-google-bing' ),
            'description' => __( 'Categorías, hubs y clusters: relaciones, contenido y visibilidad observada.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_structure_build',
            'renderer' => 'taxocommerce_insights_structure_render',
            'payload_field' => 'structure_data',
            'requires' => array( 'seo_analista_content_work' ),
        ),
        'catalogo' => array(
            'label' => __( 'Catálogo', 'taxocommerce-google-bing' ),
            'description' => __( 'Demanda observada, categorías, surtido publicado y consultas sin relación verificada.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_catalog_build',
            'renderer' => 'taxocommerce_insights_catalog_render',
            'payload_field' => 'catalog_data',
        ),
        'tendencias' => array(
            'label' => __( 'Tendencias', 'taxocommerce-google-bing' ),
            'description' => __( 'Google Trends y aceleraciones de Search Console, solo cuando lo solicitas.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_trends_build',
            'renderer' => 'taxocommerce_insights_trends_render',
            'payload_field' => 'trends_data',
        ),
        'competencia' => array(
            'label' => __( 'Competencia', 'taxocommerce-google-bing' ),
            'description' => __( 'Seguimiento propio y comparación externa cuando exista fuente conectada.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_competitive_build_report',
            'renderer' => 'taxocommerce_insights_competitive_render_panel',
            'save' => 'taxocommerce_insights_competitive_save_report',
            'render_with_days' => true,
            'payload_field' => 'competitive_data',
        ),
        'navegacion' => array(
            'label' => __( 'Navegación y salidas', 'taxocommerce-google-bing' ),
            'description' => __( 'Clics salientes, dominios de destino, páginas de origen y recorridos internos observados en GA4.', 'taxocommerce-google-bing' ),
            'builder' => 'TaxoCommerce_Insights_Navigation::build',
            'renderer' => 'TaxoCommerce_Insights_Navigation::render',
            'payload_field' => 'navigation_data',
        ),
        'proveedores' => array(
            'label' => __( 'Proveedores', 'taxocommerce-google-bing' ),
            'description' => __( 'Inventario local, vínculos, fechas de importación y sincronización, y avisos observados.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_supplier_build',
            'renderer' => 'taxocommerce_insights_supplier_render',
            'payload_field' => 'suppliers_data',
            'period_kind' => 'snapshot',
        ),
        'fuentes' => array(
            'label' => __( 'Fuentes', 'taxocommerce-google-bing' ),
            'description' => __( 'Diagnóstico de disponibilidad y calidad de las fuentes de datos.', 'taxocommerce-google-bing' ),
            'builder' => 'taxocommerce_insights_sources_build',
            'renderer' => 'taxocommerce_insights_sources_render',
            'payload_field' => 'sources_data',
            'layer' => 'quality',
        ),
        'calidad_datos' => array(
            'label' => __( 'Calidad y coherencia de datos', 'taxocommerce-google-bing' ),
            'description' => __( 'Comprueba fechas, cobertura y concordancia de métricas sin valorar los resultados comerciales.', 'taxocommerce-google-bing' ),
            'builder' => 'TaxoCommerce_Insights_Data_Quality::build',
            'renderer' => 'TaxoCommerce_Insights_Data_Quality::render',
            'payload_field' => 'data_quality',
            'layer' => 'quality',
        ),
    );
    foreach ( $reports as &$definition ) {
        $definition += array( 'layer' => 'analysis', 'period_kind' => 'rolling', 'payload_field' => null, 'requires' => array() );
        $definition['requires'] = array_values( array_unique( array_merge(
            array_filter( array( $definition['builder'] ?? null, $definition['renderer'], $definition['save'] ?? null ) ),
            $definition['requires']
        ) ) );
    }
    unset( $definition );
    return $reports;
}

/**
 * Versioned metadata referencing the existing payload, without duplicating it.
 * Generation time is not observation time. Unknown evidence stays unknown.
 *
 * @param string     $report       Registered identifier.
 * @param array      $definition   Registered callbacks and metadata.
 * @param array|null $payload      Already computed data, if any.
 * @param int        $days         Requested rolling period.
 * @param string     $period_mode  Requested calendar mode.
 * @param string     $generated_at Snapshot timestamp.
 * @return array
 */
function taxocommerce_insights_report_contract( $report, array $definition, $payload, $days, $period_mode, $generated_at ) {
    $structured = is_array( $payload );
    $calendar = 'calendar' === $definition['period_kind'];
    $contract = array(
        'schema_version' => 1,
        'report' => $report,
        'layer' => $definition['layer'],
        'format' => $structured ? 'structured' : 'presentation_only',
        'data_path' => $structured ? ( '' === $definition['payload_field'] ? '' : '/' . $definition['payload_field'] ) : null,
        'generated_at' => $generated_at,
        'period' => array(
            'kind' => $definition['period_kind'],
            'requested_days' => $calendar ? null : (int) $days,
            'requested_mode' => $calendar ? $period_mode : null,
            'effective_days' => null,
            'effective_mode' => null,
            'windows' => array(),
        ),
        'sources' => array(),
        'reuse' => array(
            'eligible' => false,
            'reason' => $structured ? 'source_identity_and_freshness_unverified' : 'presentation_only',
        ),
    );
    if ( ! $structured ) {
        return $contract;
    }
    if ( in_array( $report, array( 'catalogo', 'tendencias', 'competencia', 'proveedores' ), true ) ) {
        $contract['context_identity'] = array( 'site' => taxocommerce_insights_context_site() );
        if ( 'competencia' === $report ) {
            $contract['context_identity']['merchant_scope'] = taxocommerce_insights_context_merchant( (array) ( $payload['configuration'] ?? array() ) );
        }
    }

    if ( in_array( $report, array( 'contenido', 'estructura', 'search_console', 'catalogo', 'tendencias' ), true ) ) {
        $path = '/' . $definition['payload_field'];
        $period = (array) ( $payload['period'] ?? array() );
        $coverage = (array) ( $payload['gsc_property_coverage'] ?? array() );
        foreach ( array( 'current' => '', 'previous' => 'previous_' ) as $name => $prefix ) {
            $window = TaxoCommerce_Insights_Data_Quality::window( array(
                'start' => $period[$prefix . 'date_from'] ?? '',
                'end' => $period[$prefix . 'date_to'] ?? '',
            ) );
            if ( $window ) {
                $contract['period']['windows']['gsc_' . $name] = $window;
                if ( 'current' === $name ) {
                    $contract['period']['effective_days'] = ( new DateTimeImmutable( $window['start'] ) )->diff( new DateTimeImmutable( $window['end'] ) )->days + 1;
                }
            }
        }
        $contract['sources']['gsc'] = array(
            'state' => empty( $payload['gsc_ready'] ) ? 'unavailable' : ( empty( $coverage['current']['complete'] ) ? 'incomplete' : 'observed' ),
            'coverage' => $coverage,
            'evidence_path' => $path . '/gsc_property_coverage',
        );
        if ( in_array( $report, array( 'search_console', 'catalogo', 'tendencias' ), true ) ) {
            $contract['sources']['gsc']['property_fingerprint'] = $payload['property_fingerprint'] ?? null;
            $contract['sources']['gsc']['sample_scope_path'] = $path . '/scope';
        } else {
            $contract['sources']['wordpress'] = array( 'state' => 'observed', 'evidence_path' => $path . '/items' );
            $contract['sources']['vocabulary'] = array( 'state' => empty( $payload['vocabulary_available'] ) ? 'unavailable' : 'observed', 'optional' => true );
        }
        if ( 'tendencias' === $report ) {
            $contract['sources']['trends'] = array( 'state' => $payload['market']['state'] ?? 'unavailable', 'evidence_path' => $path . '/market', 'freshness_verified' => false, 'period_scope' => 'per_source_observation' );
        }
        if ( 'catalogo' === $report ) {
            $contract['sources']['gsc']['sample_state'] = $payload['scope']['current_state'] ?? 'unavailable';
            $contract['sources']['woocommerce_categories'] = array( 'state' => $payload['catalog']['category_state'] ?? 'unavailable', 'evidence_path' => $path . '/catalog' );
            $contract['sources']['published_products'] = array( 'state' => $payload['catalog']['product_count_state'] ?? 'unavailable', 'evidence_path' => $path . '/catalog' );
        }
        if ( 'estructura' === $report ) {
            $contract['sources']['woocommerce_categories'] = array( 'state' => $payload['architecture']['category_state'] ?? 'unavailable', 'evidence_path' => $path . '/items' );
            $contract['sources']['advanced_relations'] = array( 'state' => empty( $payload['architecture']['optional_relations_available'] ) ? 'unavailable' : 'observed', 'optional' => true, 'evidence_path' => $path . '/architecture' );
        }
    } elseif ( 'navegacion' === $report ) {
        foreach ( array( 'current' => 'period', 'previous' => 'previous_period' ) as $key => $field ) {
            $window = TaxoCommerce_Insights_Data_Quality::window( $payload[$field] ?? array() );
            if ( $window ) {
                $contract['period']['windows']['ga4_' . $key] = $window;
                if ( 'current' === $key ) {
                    $contract['period']['effective_days'] = ( new DateTimeImmutable( $window['start'] ) )->diff( new DateTimeImmutable( $window['end'] ) )->days + 1;
                }
            }
        }
        $contract['sources']['ga4'] = array(
            'state' => $payload['state'] ?? 'unavailable',
            'host' => $payload['host'] ?? '',
            'connection_fingerprint' => $payload['connection_fingerprint'] ?? '',
            'evidence_path' => '/navigation_data/sections',
            'complete' => 'observed' === ( $payload['state'] ?? '' ),
        );
    } elseif ( 'proveedores' === $report ) {
        $contract['period']['requested_period_applies'] = false;
        $contract['sources']['supplier_catalog'] = array(
            'state' => $payload['state'] ?? 'unavailable',
            'optional' => true,
            'complete' => $payload['scope']['detail_complete'] ?? null,
            'read_at' => $payload['read_at'] ?? null,
            'evidence_path' => '/suppliers_data',
            'scope_path' => '/suppliers_data/scope',
            'freshness_verified' => false,
        );
    } elseif ( 'competencia' === $report ) {
        // A requested 60 days can be normalized to 28 by Competition.
        // Its providers do not share a proven exact date interval.
        $effective = $payload['period_days'] ?? null;
        $contract['period']['effective_days'] = in_array( $effective, array( 28, 90 ), true ) ? $effective : null;
        foreach ( (array) ( $payload['sources'] ?? array() ) as $key => $source ) {
            if ( ! is_array( $source ) ) {
                continue;
            }
            $contract['sources'][$key] = array(
                'state' => (string) ( $source['status'] ?? 'unavailable' ),
                'complete' => isset( $source['complete'] ) ? (bool) $source['complete'] : null,
                'evidence_path' => '/competitive_data/sources/' . $key,
            );
            if ( isset( $source['observed_at'] ) ) {
                $contract['sources'][$key]['observed_at'] = $source['observed_at'];
            }
            $window = TaxoCommerce_Insights_Data_Quality::window( $source['period'] ?? array() );
            if ( $window ) {
                $contract['period']['windows'][$key] = $window;
            }
        }
        $gsc = (array) ( $payload['evidence_scope']['gsc_period'] ?? array() );
        foreach ( array( 'current' => '', 'previous' => 'previous_' ) as $name => $prefix ) {
            $window = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $gsc[$prefix . 'date_from'] ?? '', 'end' => $gsc[$prefix . 'date_to'] ?? '' ) );
            if ( $window ) {
                $contract['period']['windows']['gsc_' . $name] = $window;
            }
        }
        if ( isset( $payload['evidence_scope']['gsc_property_fingerprint'] ) ) {
            $contract['sources']['search_console']['property_fingerprint'] = $payload['evidence_scope']['gsc_property_fingerprint'];
        }
    } elseif ( 'fuentes' === $report ) {
        $contract['period']['scope'] = 'per_source';
        foreach ( (array) ( $payload['sources'] ?? array() ) as $source => $row ) {
            $contract['sources'][$source] = array(
                'state' => $row['state'] ?? 'unverified',
                'freshness' => $row['freshness'] ?? 'unknown',
                'complete' => $row['complete'] ?? null,
                'observed_at' => $row['observed_at'] ?? null,
                'evidence_path' => '/sources_data/sources/' . $source,
            );
            $window = TaxoCommerce_Insights_Data_Quality::window( $row['period'] ?? array() );
            if ( $window ) {
                $contract['period']['windows'][$source] = $window;
            }
        }
    } elseif ( 'calidad_datos' === $report ) {
        foreach ( array( 'gsc' => $payload['gsc_period'] ?? array(), 'ga4' => $payload['ga4']['period'] ?? array() ) as $source => $period ) {
            $window = TaxoCommerce_Insights_Data_Quality::window( $period );
            if ( $window ) {
                $contract['period']['windows'][$source] = $window;
            }
        }
        foreach ( (array) ( $payload['capture'] ?? array() ) as $source => $capture ) {
            $contract['sources'][$source] = array(
                'state' => (string) ( $capture['status'] ?? 'unavailable' ),
                'observation_state' => $payload['capture_details'][$source]['state'] ?? 'unverified',
                'freshness' => $payload['capture_details'][$source]['freshness'] ?? 'unknown',
                'evidence_path' => '/data_quality/capture/' . $source,
                'metadata_path' => '/data_quality/capture_details/' . $source,
            );
        }
    } elseif ( $calendar ) {
        $mode = $payload['period_mode'] ?? '';
        $contract['period']['effective_mode'] = in_array( $mode, array( 'week', 'month' ), true ) ? $mode : null;
        foreach ( (array) ( $payload['periods'] ?? array() ) as $index => $period ) {
            $window = TaxoCommerce_Insights_Data_Quality::window( array( 'start' => $period['date_from'] ?? '', 'end' => $period['date_to'] ?? '' ) );
            if ( $window ) {
                $contract['period']['windows'][$index] = $window;
            }
            foreach ( array( 'gsc', 'ga4' ) as $source ) {
                $contract['sources'][$source]['period_states'][$index] = (string) ( $period[$source]['state'] ?? 'unavailable' );
                $contract['sources'][$source]['evidence_path'] = '/periods';
            }
        }
    }
    return $contract;
}

/**
 * Preserve the original roadmap, validations, supplier indicators and search
 * gaps. $plan is computed once per combined AJAX request.
 *
 * @param int   $days Reporting period.
 * @param array $plan Already computed, validated decision plan.
 * @return void
 */
function taxocommerce_google_bing_analysis_render_work( $days, array $plan ) {
    echo '<section class="seo-analista-section">' . '<h2>' . esc_html__( 'Plan de acción', 'taxocommerce-google-bing' ) . '</h2>' . '<p>' . esc_html__( 'Cola validada: hacer ahora, hacer después e investigar cuando falta evidencia.', 'taxocommerce-google-bing' ) . '</p>' . '</section>';
    $consistency = function_exists( 'seo_analista_plan_consistency_report' )
        ? seo_analista_plan_consistency_report( $plan )
        : array( 'ok' => true, 'issues' => array() );
    if ( empty( $consistency['ok'] ) ) {
        echo '<div class="notice notice-error inline"><p><strong>Plan de acción incoherente:</strong> '
            . esc_html( number_format_i18n( count( (array) ( $consistency['issues'] ?? array() ) ) ) )
            . ' discrepancias entre bucket, decisión o acción ejecutable. No debe darse por válido hasta resolverlas.</p></div>';
    }
    seo_analista_render_roadmap(
        $plan,
        seo_analista_plan_summary( $plan ),
        seo_analista_supplier_snapshot( 40 ),
        seo_analista_internal_search_snapshot( $days, 40 )
    );
}


/**
 * JSON for the action plan already computed by the combined AJAX report.
 * No second decision-plan call, provider download or complete Insights export.
 *
 * @param array $plan The same validated plan rendered on screen.
 * @param int   $days Reporting window.
 * @return array
 */
function taxocommerce_insights_action_plan_export( array $plan, $days ) {
    $actions = array();
    foreach ( $plan as $row ) {
        if ( ! is_array( $row ) ) {
            continue;
        }
        // Market opportunities are evidence, not legacy editorial validation tasks.
        $contract = ! empty( $row['market_signal'] )
            ? $row
            : ( function_exists( 'seo_analista_task_contract' )
                ? (array) seo_analista_task_contract( $row )
                : array(
                    'work_bucket'   => (string) ( $row['work_bucket'] ?? '' ),
                    'primary_action'=> (array) ( $row['primary_action'] ?? array() ),
                ) );
        $actions[] = array_merge(
            array(
                'topic'               => (string) ( $row['topic'] ?? '' ),
                'reason'              => (string) ( $row['reason'] ?? '' ),
                'issues'              => (array) ( $row['issues'] ?? array() ),
                'source'              => (string) ( $row['source'] ?? '' ),
                'sources'             => (array) ( $row['sources'] ?? array() ),
                'recommended_changes' => (array) ( $row['recommended_changes'] ?? array() ),
            ),
            $contract
        );
    }

    $export = array(
        'schema'       => array( 'name' => 'taxocommerce-insights-plan-accion', 'version' => 1 ),
        'generated_at' => gmdate( 'c' ),
        'period_days'  => absint( $days ),
        'total'        => count( $actions ),
        'summary'      => ( ! empty( $plan ) && ! empty( $plan[0]['market_signal'] ) )
            ? array(
                'total'         => count( $plan ),
                'hacer_ahora'   => 0,
                'hacer_despues' => count( array_filter( $plan, static function ( $row ) { return 'HACER_DESPUES' === ( $row['final_bucket'] ?? '' ); } ) ),
                'investigar'    => count( array_filter( $plan, static function ( $row ) { return 'INVESTIGAR' === ( $row['final_bucket'] ?? '' ); } ) ),
            )
            : ( function_exists( 'seo_analista_plan_summary' ) ? seo_analista_plan_summary( $plan ) : array() ),
        'plan_accion'  => $actions,
    );

    // Existing sanitized JSON contract also protects the lightweight export.
    return function_exists( 'seo_analista_json_clean_value' )
        ? seo_analista_json_clean_value( $export )
        : $export;
}


/**
 * Latest completed, site-local action plan. Never regenerate reports on read.
 *
 * @return array Stored, validated plan or an empty array.
 */
function taxocommerce_insights_last_plan_export() {
    $export = get_option( 'taxocommerce_insights_last_plan_json', array() );
    if ( ! is_array( $export ) ) {
        return array();
    }
    $schema = (string) ( $export['schema']['name'] ?? '' );
    $is_indicators = 'taxocommerce-insights-indicadores' === $schema
        && isset( $export['periods'] ) && is_array( $export['periods'] );
    $is_legacy = 'taxocommerce-insights-plan-accion' === $schema
        && isset( $export['plan_accion'] ) && is_array( $export['plan_accion'] );
    if ( ! is_array( $export )
        || ( ! $is_indicators && ! $is_legacy )
        || empty( $export['generated_at'] )
        || false === strtotime( (string) $export['generated_at'] ) ) {
        return array();
    }
    return $export;
}

/**
 * Protected download URL, independent of the report-execution AJAX call.
 *
 * @return string
 */
function taxocommerce_insights_plan_json_download_url() {
    // This URL is also returned through JSON and assigned via JS .attr().
    // wp_nonce_url() HTML-escapes ampersands, making the nonce parameter
    // unreadable after direct assignment to href. Escape at HTML output only.
    return add_query_arg(
        array(
            'action'   => 'taxocommerce_insights_plan_json_download',
            '_wpnonce' => wp_create_nonce( 'taxocommerce_insights_plan_json_download' ),
        ),
        admin_url( 'admin-post.php' )
    );
}

/**
 * Download the last saved plan without running any SEO analysis.
 *
 * @return void
 */
function taxocommerce_insights_plan_json_download() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No tienes permisos suficientes.', 'taxocommerce-google-bing' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'taxocommerce_insights_plan_json_download' );

    $export = taxocommerce_insights_last_plan_export();
    if ( empty( $export ) ) {
        wp_die( esc_html__( 'Ningún informe cargado.', 'taxocommerce-google-bing' ), '', array( 'response' => 404 ) );
    }

    $json = wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    if ( ! is_string( $json ) ) {
        wp_die( esc_html__( 'No se pudo preparar el JSON del plan de acción.', 'taxocommerce-google-bing' ), '', array( 'response' => 500 ) );
    }

    $stamp = gmdate( 'YmdHis', strtotime( (string) $export['generated_at'] ) );
    $filename_prefix = 'taxocommerce-insights-indicadores' === ( $export['schema']['name'] ?? '' )
        ? 'taxocommerce-indicadores-accion-' : 'taxocommerce-plan-de-accion-';
    nocache_headers();
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Disposition: attachment; filename="' . $filename_prefix . $stamp . '.json"' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This is a JSON attachment, not HTML. All values use the existing sanitized export contract.
    echo $json;
    exit;
}
add_action( 'admin_post_taxocommerce_insights_plan_json_download', 'taxocommerce_insights_plan_json_download' );

/**
 * Read the last generated JSON snapshot of a single specialist report.
 * This is a cached presentation snapshot, not a fresh provider query.
 *
 * @param string $report Specialist report key.
 * @param int    $days   Reporting period.
 * @return array
 */
function taxocommerce_insights_last_report_export( $report, $days ) {
    $report = sanitize_key( $report );
    $days   = absint( $days );
    if ( 'directrices' === $report || ! in_array( $days, array( 28, 60, 90 ), true )
        || ! array_key_exists( $report, taxocommerce_google_bing_analysis_reports() ) ) {
        return array();
    }
    $stored = get_option( 'taxocommerce_insights_report_' . $report . '_' . $days, array() );
    if ( ! is_array( $stored )
        || 'taxocommerce-insights-report' !== ( $stored['schema']['name'] ?? '' )
        || $report !== ( $stored['report'] ?? '' )
        || $days !== ( $stored['period_days'] ?? 0 )
        || empty( $stored['generated_at'] ) || ! isset( $stored['html'] ) ) {
        return array();
    }
    return $stored;
}

/**
 * Download link for a previously generated specialist report.
 *
 * @param string $report Report key.
 * @param int    $days   Reporting period.
 * @return string
 */
function taxocommerce_insights_report_json_download_url( $report, $days ) {
    // Return an unescaped URL for both AJAX JSON and the initial page.
    // Callers writing HTML attributes must continue to use esc_url().
    return add_query_arg(
        array(
            'action'   => 'taxocommerce_insights_report_json_download',
            'report'   => sanitize_key( $report ),
            'days'     => absint( $days ),
            '_wpnonce' => wp_create_nonce( 'taxocommerce_insights_report_json_download' ),
        ),
        admin_url( 'admin-post.php' )
    );
}

/**
 * Return only the saved report. The JSON preserves the generated HTML and its
 * plain-text reading for clients which cannot render WordPress markup.
 *
 * @return void
 */
function taxocommerce_insights_report_json_download() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'No tienes permisos suficientes.', 'taxocommerce-google-bing' ), '', array( 'response' => 403 ) );
    }
    check_admin_referer( 'taxocommerce_insights_report_json_download' );
    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified above.
    $report = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
    $days   = isset( $_GET['days'] ) ? absint( wp_unslash( $_GET['days'] ) ) : 28;
    // phpcs:enable WordPress.Security.NonceVerification.Recommended
    $export = taxocommerce_insights_last_report_export( $report, $days );
    if ( ! $export ) {
        wp_die( esc_html__( 'Ningún informe cargado.', 'taxocommerce-google-bing' ), '', array( 'response' => 404 ) );
    }
    $json = wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
    if ( ! is_string( $json ) ) {
        wp_die( esc_html__( 'No se pudo preparar el JSON.', 'taxocommerce-google-bing' ), '', array( 'response' => 500 ) );
    }
    nocache_headers();
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'X-Content-Type-Options: nosniff' );
    header( 'Content-Disposition: attachment; filename="taxocommerce-' . $report . '-' . $days . 'd-' . gmdate( 'YmdHis', strtotime( $export['generated_at'] ) ) . '.json"' );
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Encoded JSON attachment, not HTML.
    echo $json;
    exit;
}
add_action( 'admin_post_taxocommerce_insights_report_json_download', 'taxocommerce_insights_report_json_download' );

/**
 * This AJAX handler renders the merged Insights view only on click. All other
 * specialist reports retain their original renderer. Never create work when
 * the legacy plan has no tasks with executable/validated destinations.
 *
 * @return void
 */
function taxocommerce_insights_analysis_ajax() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => 'No tienes permisos suficientes.' ), 403 );
        return;
    }
    check_ajax_referer( 'taxocommerce_insights_analysis', 'nonce' );
    $report = isset( $_POST['report'] ) && is_scalar( $_POST['report'] ) ? sanitize_key( wp_unslash( (string) $_POST['report'] ) ) : '';
    $days = isset( $_POST['days'] ) && is_scalar( $_POST['days'] ) ? absint( wp_unslash( $_POST['days'] ) ) : 28;
    $days = in_array( $days, array( 28, 60, 90 ), true ) ? $days : 28;
    $reports = taxocommerce_google_bing_analysis_reports();
    if ( ! isset( $reports[ $report ] ) ) {
        wp_send_json_error( array( 'message' => __( 'Informe no disponible.', 'taxocommerce-google-bing' ), 'code' => 'report_unknown' ), 400 );
        return;
    }
    $definition = $reports[ $report ];
    foreach ( $definition['requires'] as $callback ) {
        if ( ! is_callable( $callback ) ) {
            wp_send_json_error( array(
                /* translators: %s: missing report callback name. */
                'message' => sprintf( __( 'Informe no disponible: falta el componente %s.', 'taxocommerce-google-bing' ), $callback ),
                'code' => 'report_dependency_missing',
                'report' => $report,
            ), 503 );
            return;
        }
    }
    $started = microtime( true );
    $period_mode = isset( $_POST['period_mode'] ) && is_scalar( $_POST['period_mode'] )
        ? sanitize_key( wp_unslash( (string) $_POST['period_mode'] ) ) : 'week';
    $payload = null;
    ob_start();
    try {
        // The selected callbacks come exclusively from the internal registry.
        if ( isset( $definition['builder'] ) ) {
            $argument = 'calendar' === $definition['period_kind'] ? $period_mode : $days;
            $payload = call_user_func( $definition['builder'], $argument );
            if ( ! is_array( $payload ) ) {
                throw new RuntimeException( __( 'El informe no ha devuelto datos válidos.', 'taxocommerce-google-bing' ) );
            }
            if ( ! empty( $definition['save'] ) ) {
                if ( false === call_user_func( $definition['save'], $payload ) ) {
                    throw new RuntimeException( __( 'No se pudo guardar el informe.', 'taxocommerce-google-bing' ) );
                }
            }
            if ( ! empty( $definition['render_with_days'] ) ) {
                call_user_func( $definition['renderer'], $days, $payload );
            } else {
                call_user_func( $definition['renderer'], $payload );
            }
        } else {
            call_user_func( $definition['renderer'], $days );
            if ( 'resumen' === $report && function_exists( 'wp_timezone' ) ) {
                $navigation = TaxoCommerce_Insights_Navigation::saved_context( $days, TaxoCommerce_Insights_Navigation::period( $days ) );
                if ( $navigation ) {
                    TaxoCommerce_Insights_Navigation::render_context( $navigation );
                }
            }
        }
        $html = ob_get_clean();
    } catch ( Throwable $error ) {
        ob_end_clean();
        wp_send_json_error( array(
            'message' => 'No se pudo generar el informe: ' . sanitize_text_field( $error->getMessage() ),
        ), 500 );
        return;
    }
    $response = array(
        'report' => $report,
        'html' => $html,
        'seconds' => round( microtime( true ) - $started, 2 ),
        'version' => defined( 'SEO_ANALISTA_VERSION' ) ? SEO_ANALISTA_VERSION : '',
    );
    if ( 'directrices' !== $report ) {
        $saved_report = array(
            'schema'       => array( 'name' => 'taxocommerce-insights-report', 'version' => 1 ),
            'report'       => $report,
            'title'        => (string) ( $definition['label'] ?? '' ),
            'description'  => (string) ( $definition['description'] ?? '' ),
            'generated_at' => gmdate( 'c' ),
            'period_days'  => $days,
            'html'         => $html,
            'text'         => trim( wp_strip_all_tags( $html ) ),
        );
        if ( is_array( $payload ) && ! empty( $definition['payload_field'] ) ) {
            $saved_report[$definition['payload_field']] = $payload;
        }
        $saved_report['report_contract'] = taxocommerce_insights_report_contract( $report, $definition, $payload, $days, $period_mode, $saved_report['generated_at'] );
        update_option( 'taxocommerce_insights_report_' . $report . '_' . $days, $saved_report, false );
        if ( taxocommerce_insights_last_report_export( $report, $days ) === $saved_report ) {
            $response['report_saved_at_display'] = wp_date( 'd/m/Y H:i', strtotime( $saved_report['generated_at'] ) );
            $response['report_download_url'] = taxocommerce_insights_report_json_download_url( $report, $days );
        }
    }
    if ( 'directrices' === $report && is_array( $payload ) ) {
        $plan_export = $payload;
        $plan_export['report_contract'] = taxocommerce_insights_report_contract( $report, $definition, $payload, $days, $period_mode, (string) ( $payload['generated_at'] ?? '' ) );
        $response['plan_export'] = $plan_export;

        // One per-site snapshot, excluded from autoload. The full analysis
        // stays on demand and this export is not mixed with other reports.
        update_option( 'taxocommerce_insights_last_plan_json', $plan_export, false );
        $stored = taxocommerce_insights_last_plan_export();
        if ( $stored === $plan_export ) {
            $response['plan_saved_at_display'] = wp_date(
                'd/m/Y H:i',
                strtotime( (string) $stored['generated_at'] )
            );
        }
    }
    wp_send_json_success( $response );
}
add_action( 'wp_ajax_taxocommerce_insights_analysis', 'taxocommerce_insights_analysis_ajax' );
