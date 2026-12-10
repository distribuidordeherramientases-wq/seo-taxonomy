<?php
/**
 * Read-only diagnostics for existing and future M12 checkpoints.
 *
 * @package TaxoCommerceDependiente
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Dependiente_M12_Diagnostics {
    const ACTION = 'taxocommerce_dependiente_m12_diagnostics';

    public static function boot() {
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
    }

    /** Source observations are not proof that the observation caused an exam failure. */
    private static function findings( $items ) {
        $out = array();
        foreach ( $items as $item ) {
            if ( ! is_array( $item ) || ! isset( $item['lesson'], $item['source_type'], $item['source_id'], $item['title'], $item['facts'] ) || ! is_array( $item['facts'] ) ) continue;
            $facts = $item['facts'];
            foreach ( TaxoCommerce_Dependiente_Intelligence::continuous_source_issues( $item ) as $issue ) {
                $code = (string) $issue['code'];
                // Optional integrations and sector-specific legacy observations are
                // not grounds for asking an editor to change a WooCommerce source.
                $editor = in_array( $code, array(
                    'titulo_vacio', 'titulo_demasiado_corto', 'sin_categoria_producto',
                    'sin_resumen', 'sin_caracteristicas_producto', 'sin_senales_diferenciadoras',
                    'atributos_sin_etiqueta_legible', 'categoria_sin_slug', 'faq_sin_respuesta',
                    'faq_sin_propietario', 'vocabulary_sin_grupo', 'vocabulary_sin_slug',
                    'relacion_cruzada_sin_grupo', 'relacion_cruzada_sin_slug',
                    'relacion_cruzada_sin_producto', 'relacion_cruzada_sin_editorial',
                ), true );
                if ( 'editorial_sin_vocabulary' === $code && empty( $facts['tags'] ) && empty( $facts['vocabulary'] ) ) $editor = true;
                if ( in_array( $code, array( 'sin_tipo', 'sin_rol', 'categoria_sin_tipo_aplicacion' ), true ) && ! empty( $facts['vocabulary'] ) ) $editor = true;
                // Do not import the old store/brand-specific diagnostic or demand
                // optional Vocabulary, SKU or a short description as a hard gate.
                if ( ! $editor && ! in_array( $code, array( 'sin_necesidad_cliente', 'sku_invalido_o_vacio', 'sku_generico_sospechoso' ), true ) ) continue;
                if ( ! isset( $out[ $code ] ) ) {
                    $out[ $code ] = array(
                        'code' => $code, 'field' => (string) $issue['field'],
                        'current' => (string) $issue['current'], 'editor_review' => $editor,
                        'lessons' => array(),
                    );
                }
                $out[ $code ]['lessons'][] = absint( $item['lesson'] );
            }
        }
        foreach ( $out as &$finding ) {
            $finding['lessons'] = array_values( array_unique( $finding['lessons'] ) );
            // Keep stable machine-readable fields and translate the human action.
            $finding['message'] = self::finding_message( $finding['code'] );
        }
        unset( $finding );
        return array_values( $out );
    }

    private static function finding_message( $code ) {
        switch ( $code ) {
            case 'titulo_vacio':
            case 'titulo_demasiado_corto':
                return __( 'Check whether the title identifies the source clearly.', 'taxocommerce-dependiente' );
            case 'sin_categoria_producto':
                return __( 'No product category was recorded. Verify the correct category.', 'taxocommerce-dependiente' );
            case 'sin_resumen':
                return __( 'No short description was recorded. Check whether a useful summary is needed.', 'taxocommerce-dependiente' );
            case 'sin_caracteristicas_producto':
            case 'sin_senales_diferenciadoras':
                return __( 'Check supported applications, compatibility and distinguishing specifications against the original source.', 'taxocommerce-dependiente' );
            case 'atributos_sin_etiqueta_legible':
                return __( 'Stored attributes have no readable labels. Check attribute names and terms.', 'taxocommerce-dependiente' );
            case 'sin_necesidad_cliente':
                return __( 'The engine did not generate a customer need. Review its query builder.', 'taxocommerce-dependiente' );
            case 'sku_invalido_o_vacio':
            case 'sku_generico_sospechoso':
                return __( 'Check the reference only if a real SKU is applicable.', 'taxocommerce-dependiente' );
            case 'faq_sin_respuesta':
                return __( 'Verify and complete the FAQ answer.', 'taxocommerce-dependiente' );
            case 'faq_sin_propietario':
                return __( 'Verify the FAQ owner or context.', 'taxocommerce-dependiente' );
            default:
                return __( 'Verify the recorded field or relationship; correct it only if the source is inaccurate or insufficient.', 'taxocommerce-dependiente' );
        }
    }

    /** Build the report from stored exam evidence, never from a new search. */
    public static function describe( $row ) {
        $payload = json_decode( (string) ( $row['payload_json'] ?? '' ), true );
        $payload = is_array( $payload ) ? $payload : array();
        $report = (array) ( $payload['report'] ?? array() );
        $status = (string) ( $row['status'] ?? '' );
        $reason = (string) ( $row['reason'] ?? '' );
        $findings = 'failed' === $status ? self::findings( (array) ( $payload['items'] ?? array() ) ) : array();
        $editor = false;
        foreach ( $findings as $finding ) {
            if ( $finding['editor_review'] ) $editor = true;
        }
        $phases = array();
        $ranking = false;
        $specific = false;
        foreach ( (array) ( $report['phases'] ?? array() ) as $lesson => $phase ) {
            if ( ! is_array( $phase ) || ! empty( $phase['passed'] ) ) continue;
            $cases = array();
            foreach ( (array) ( $phase['cases'] ?? array() ) as $case ) {
                if ( ! is_array( $case ) || ! empty( $case['top8'] ) ) continue;
                $cases[] = $case;
                if ( ! array_key_exists( 'evaluable', $case ) || $case['evaluable'] ) $ranking = true;
                if ( in_array( (string) ( $case['need_scope'] ?? '' ), array( 'product', 'identity' ), true ) ) $specific = true;
            }
            $phases[] = array(
                'lesson' => absint( $lesson ), 'threshold' => $phase['threshold'] ?? null,
                'ratio' => $phase['ratio'] ?? null, 'evaluated' => absint( $phase['evaluated'] ?? 0 ),
                'reason' => (string) ( $phase['reason'] ?? '' ), 'cases' => $cases,
            );
        }
        $route = 'technical_review';
        if ( 'deferred' === $status ) {
            $route = 'deferred';
            if ( 'question_invalid' === $reason ) {
                $route = 'trainer_review';
                $message = __( 'The question could not be verified against source evidence; this is not a failed exam.', 'taxocommerce-dependiente' );
            } elseif ( 'source_invalid' === $reason ) {
                $route = 'editor_review';
                $editor = true;
                $message = __( 'Source evidence is invalid; this is not a failed exam.', 'taxocommerce-dependiente' );
            } elseif ( 'evaluation_unverifiable' === $reason ) {
                $route = 'examiner_review';
                $message = __( 'The returned products could not be conclusively verified; this is not a failed exam.', 'taxocommerce-dependiente' );
            } else {
                $message = __( 'The source changed during this run. Recheck it in the next M12 run; this is not a failed exam.', 'taxocommerce-dependiente' );
            }
        } elseif ( $ranking ) {
            $route = $editor ? 'editor_and_technical_review' : 'technical_review';
            $message = $specific
                ? __( 'The expected product was not accepted in the Top 8. Verify whether the query really identifies a unique product or admits equivalent alternatives.', 'taxocommerce-dependiente' )
                : __( 'The recorded exam failed. Review the returned results, interpretation and ranking; missing source data has not been proven to be the cause.', 'taxocommerce-dependiente' );
        } elseif ( $editor ) {
            $route = 'editor_and_technical_review';
            $message = __( 'Source observations require editorial review. The causal link to the failure is not established; verify the stored validation evidence.', 'taxocommerce-dependiente' );
        } else {
            $message = __( 'The cause is not established from the stored evidence. Investigate the recorded validation or processing reason before changing content.', 'taxocommerce-dependiente' );
        }
        return array(
            'item_id' => absint( $row['id'] ?? 0 ),
            'object_id' => absint( $row['source_id'] ?? 0 ),
            'source_type' => (string) ( $row['source_type'] ?? '' ),
            'title' => (string) ( $row['title'] ?? '' ),
            'status' => $status, 'reason_code' => $reason, 'responsibility' => $route,
            'editor_review' => $editor, 'diagnosis' => $message,
            'observations' => $findings, 'failed_phases' => $phases,
            'recorded_at' => (string) ( $row['learned_at'] ?? '' ),
        );
    }

    /** Only the requested run's failed/deferred sources; bounded keyset reads. */
    private static function rows( $snapshot, $after, $limit ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only diagnostic of mutable plugin-owned M12 checkpoints; no stale cache.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id,source_type,source_id,title,status,reason,payload_json,learned_at FROM %i WHERE snapshot_id=%d AND status IN ('failed','deferred') AND id>%d ORDER BY id ASC LIMIT %d",
            TaxoCommerce_Dependiente_Academy::items_table(), $snapshot, $after, $limit
        ), ARRAY_A );
        return $wpdb->last_error || ! is_array( $rows ) ? null : $rows;
    }

    private static function export_url( $snapshot, $format ) {
        return wp_nonce_url( add_query_arg( array(
            'action' => self::ACTION, 'snapshot' => $snapshot, 'format' => $format,
        ), admin_url( 'admin-post.php' ) ), self::ACTION . '_' . $snapshot );
    }

    public static function render( $state ) {
        $snapshot = absint( $state['id'] ?? 0 );
        if ( ! $snapshot ) return;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cursor for an authorized administration screen.
        $after = isset( $_GET['tcd_m12_issue_after'] ) && is_scalar( $_GET['tcd_m12_issue_after'] ) ? absint( $_GET['tcd_m12_issue_after'] ) : 0;
        echo '<section id="tcd-m12-diagnostics"><h4>' . esc_html__( 'M12 learning diagnostics', 'taxocommerce-dependiente' ) . '</h4>';
        echo '<p>' . esc_html__( 'Read-only evidence from this run. Source observations are review suggestions, not proof of the cause. Reports downloaded during learning contain the results recorded at export time.', 'taxocommerce-dependiente' ) . '</p>';
        echo '<p><a class="button" href="' . esc_url( self::export_url( $snapshot, 'editors' ) ) . '">' . esc_html__( 'Download editor review (CSV)', 'taxocommerce-dependiente' ) . '</a> ';
        echo '<a class="button" href="' . esc_url( self::export_url( $snapshot, 'technical' ) ) . '">' . esc_html__( 'Download technical incidents (JSON)', 'taxocommerce-dependiente' ) . '</a></p>';
        $rows = self::rows( $snapshot, $after, 26 );
        if ( null === $rows ) {
            echo '<p>' . esc_html__( 'Unable to read M12 incidents.', 'taxocommerce-dependiente' ) . '</p></section>';
            return;
        }
        if ( ! $rows ) {
            echo '<p>' . esc_html__( 'No incidents on this page.', 'taxocommerce-dependiente' ) . '</p>';
        } else {
            echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Source', 'taxocommerce-dependiente' ) . '</th><th>' . esc_html__( 'Status:', 'taxocommerce-dependiente' ) . '</th><th>' . esc_html__( 'Diagnosis and evidence', 'taxocommerce-dependiente' ) . '</th></tr></thead><tbody>';
            foreach ( array_slice( $rows, 0, 25 ) as $row ) {
                $item = self::describe( $row );
                $after = $item['item_id'];
                $label = 'deferred' === $item['status'] ? __( 'Deferred', 'taxocommerce-dependiente' ) : __( 'Failed', 'taxocommerce-dependiente' );
                echo '<tr><td><strong>' . esc_html( $item['title'] ) . '</strong><br><code>' . esc_html( $item['source_type'] . ' #' . $item['object_id'] ) . '</code></td><td>' . esc_html( $label ) . '</td><td>';
                echo '<p>' . esc_html( $item['diagnosis'] ) . '</p>';
                if ( $item['reason_code'] ) echo '<p><code>' . esc_html( $item['reason_code'] ) . '</code></p>';
                foreach ( $item['observations'] as $finding ) {
                    echo '<p><code>' . esc_html( $finding['field'] ) . '</code> — ' . esc_html( $finding['message'] ) . '</p>';
                }
                foreach ( $item['failed_phases'] as $phase ) {
                    echo '<details><summary>L' . esc_html( (string) $phase['lesson'] ) . ' · ' . esc_html( null === $phase['ratio'] ? '—' : (string) round( (float) $phase['ratio'], 2 ) . '%' ) . ' / ' . esc_html( null === $phase['threshold'] ? '—' : (string) $phase['threshold'] . '%' ) . '</summary>';
                    if ( $phase['reason'] ) echo '<p>' . esc_html( $phase['reason'] ) . '</p>';
                    foreach ( $phase['cases'] as $case ) {
                        echo '<p>' . esc_html( (string) ( $case['query'] ?? '' ) ) . ' <code>' . esc_html( (string) ( $case['need_scope'] ?? '' ) ) . '</code></p>';
                        if ( ! empty( $case['exam_status'] ) ) echo '<p><code>' . esc_html( (string) $case['exam_status'] ) . '</code> · ' . esc_html( (string) ( $case['exam_contract']['reason'] ?? '' ) ) . '</p>';
                        if ( ! empty( $case['exam_contract']['requirements'] ) ) echo '<p><code>' . esc_html( wp_json_encode( $case['exam_contract']['requirements'] ) ) . '</code></p>';
                        if ( isset( $case['rank'] ) ) echo '<p>' . esc_html__( 'Recorded rank (0 = not found)', 'taxocommerce-dependiente' ) . ': ' . esc_html( (string) $case['rank'] ) . '</p>';
                        foreach ( (array) ( $case['observed'] ?? array() ) as $match ) {
                            if ( is_array( $match ) ) echo '<div>#' . esc_html( (string) ( $match['id'] ?? '' ) ) . ' ' . esc_html( (string) ( $match['title'] ?? '' ) ) . '</div>';
                        }
                    }
                    echo '</details>';
                }
                echo '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        $base = admin_url( 'admin.php?page=taxocommerce-dependiente' );
        echo '<p><a class="button" href="' . esc_url( $base . '#tcd-m12-diagnostics' ) . '">' . esc_html__( 'First page', 'taxocommerce-dependiente' ) . '</a> ';
        if ( count( $rows ) > 25 ) echo '<a class="button" href="' . esc_url( add_query_arg( 'tcd_m12_issue_after', $after, $base ) . '#tcd-m12-diagnostics' ) . '">' . esc_html__( 'Next page', 'taxocommerce-dependiente' ) . '</a>';
        echo '</p></section>';
    }

    /** RFC 4180 fields; neutralize spreadsheet formulas in all exported cells. */
    public static function csv_line( $values ) {
        $cells = array();
        foreach ( $values as $value ) {
            $value = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value, JSON_INVALID_UTF8_SUBSTITUTE );
            if ( preg_match( '/^(?:[\x00-\x20]*[=+\-@]|[\t\r\n])/', $value ) ) $value = "'" . $value;
            $cells[] = '"' . str_replace( '"', '""', $value ) . '"';
        }
        return implode( ',', $cells ) . "\r\n";
    }

    public static function download() {
        if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-dependiente' ), '', array( 'response' => 403 ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Snapshot is part of the nonce action, validated immediately below.
        $snapshot = isset( $_GET['snapshot'] ) && is_scalar( $_GET['snapshot'] ) ? absint( $_GET['snapshot'] ) : 0;
        check_admin_referer( self::ACTION . '_' . $snapshot );
        $format = isset( $_GET['format'] ) && is_string( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : '';
        if ( ! in_array( $format, array( 'editors', 'technical' ), true ) ) wp_die( esc_html__( 'Unable to read M12 incidents.', 'taxocommerce-dependiente' ) );
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the requested ID belongs to an M12 run, including historical runs.
        $run = $wpdb->get_row( $wpdb->prepare( 'SELECT id,status,created_at FROM %i WHERE lesson=12 AND id=%d LIMIT 1', TaxoCommerce_Dependiente_Academy::snapshots_table(), $snapshot ), ARRAY_A );
        if ( $wpdb->last_error || ! is_array( $run ) ) wp_die( esc_html__( 'Unable to read M12 incidents.', 'taxocommerce-dependiente' ) );
        $csv = 'editors' === $format;
        nocache_headers();
        header( $csv ? 'Content-Type: text/csv; charset=utf-8' : 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="dependiente-m12-' . $snapshot . ( $csv ? '-editors.csv"' : '-technical.json"' ) );
        if ( $csv ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV serialized and formula-neutralized, never HTML.
            echo self::csv_line( array( 'snapshot_id', 'snapshot_status', 'object_id', 'source_type', 'title', 'responsibility', 'diagnosis', 'observations', 'failed_phases', 'reason_code', 'recorded_at' ) );
        } else {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated JSON attachment encoded with WordPress.
            echo '{"schema":"tcd_m12_diagnostics_v1","snapshot":' . wp_json_encode( $run, JSON_INVALID_UTF8_SUBSTITUTE ) . ',"live":' . ( in_array( $run['status'], array( 'building', 'learning' ), true ) ? 'true' : 'false' ) . ',"items":[';
        }
        $cursor = 0;
        $first = true;
        $complete = true;
        do {
            $rows = self::rows( $snapshot, $cursor, 100 );
            if ( null === $rows ) {
                $complete = false;
                break;
            }
            foreach ( $rows as $row ) {
                $cursor = absint( $row['id'] );
                $item = self::describe( $row );
                if ( $csv ) {
                    if ( ! $item['editor_review'] ) continue;
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Safe CSV serialization, not HTML.
                    echo self::csv_line( array( $snapshot, $run['status'], $item['object_id'], $item['source_type'], $item['title'], $item['responsibility'], $item['diagnosis'], array_values( array_filter( $item['observations'], static function ( $finding ) { return $finding['editor_review']; } ) ), $item['failed_phases'], $item['reason_code'], $item['recorded_at'] ) );
                } else {
                    if ( ! $first ) echo ',';
                    $first = false;
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authenticated JSON attachment.
                    echo wp_json_encode( $item, JSON_INVALID_UTF8_SUBSTITUTE );
                }
            }
        } while ( $rows );
        if ( $csv ) {
            if ( ! $complete ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV error sentinel; partial export must not be mistaken for success.
                echo self::csv_line( array( $snapshot, 'export_incomplete', '', '', '', '', __( 'Unable to read M12 incidents.', 'taxocommerce-dependiente' ), '', '', '', '' ) );
            }
        } else {
            echo $complete ? '],"complete":true}' : '],"complete":false}';
        }
        exit;
    }
}
