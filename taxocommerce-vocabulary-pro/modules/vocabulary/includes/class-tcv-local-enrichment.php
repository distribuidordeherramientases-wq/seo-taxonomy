<?php
/**
 * Local, evidence-based enrichment. Vocabulary owns all writes; Auditor is
 * an optional read-only consumer of the same diagnostics and administrative UI.
 *
 * @package TaxoCommerceVocabulary
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Local_Enrichment {
    const LAST = 'tcv_local_enrichment_last_job';
    const HISTORY = 'tcv_local_enrichment_recent_jobs';
    const DICTIONARY_VERSION = 'es-tools-1';
    private static $audit_concepts = array();
    private static $audit_relations = array();
    // Only the explicit combined product inspection captures the initial
    // classifier result. No cross-request or catalogue-wide proposal cache.
    private static $capture_product_id = 0;
    private static $captured_analysis = null;

    public static function boot() {
        add_filter( 'taxocommerce_auditor_product_vocabulary_count', array( __CLASS__, 'audit_count' ), 10, 2 );
        add_filter( 'taxocommerce_auditor_product_semantic_findings', array( __CLASS__, 'audit_findings' ), 10, 3 );
        add_action( 'taxocommerce_auditor_render_product_improvement', array( __CLASS__, 'render_dashboard' ), 10, 4 );
        add_filter( 'taxocommerce_auditor_product_improvement_busy', array( __CLASS__, 'improvement_busy' ) );
        add_filter( 'taxocommerce_auditor_unified_product_controls', array( __CLASS__, 'unified_controls' ) );
        add_action( 'taxocommerce_auditor_render_plan_action', array( __CLASS__, 'render_plan_action' ), 10, 2 );
        add_action( 'taxocommerce_auditor_render_local_approval', array( __CLASS__, 'render_local_approval' ), 10, 5 );
        add_action( 'admin_post_tcv_enrichment_export', array( __CLASS__, 'export' ) );
        add_action( 'admin_post_tcv_enrichment_rebuild_report', array( __CLASS__, 'rebuild_report' ) );
        add_filter( 'taxocommerce_vocabulary_linguistic_relations', array( __CLASS__, 'read_relations' ), 10, 2 );
    }

    /**
     * Explicit, reviewed-in-code Spanish dictionary. Exact concept matching
     * only. Related actions and nouns are NOT interchangeable synonyms.
     * Unknown labels deliberately remain unresolved.
     */
    public static function dictionary( $group, $label ) {
        $key = TCV_Extractor::normalize( str_replace( '-', ' ', (string) $label ) );
        $types = array(
            array( array( 'taladro', 'taladros', 'taladro percutor', 'taladros percutores', 'taladro electrico', 'taladradora' ), array( 'taladrar', 'perforar', 'agujerear' ), array( 'perforación', 'taladrado' ), array() ),
            array( array( 'lijadora', 'lijadoras', 'lijadora de banda', 'lijadora orbital', 'lijadora excentrica' ), array( 'lijar' ), array( 'lijado' ), array() ),
            array( array( 'pulidora', 'pulidoras', 'pulidora orbital' ), array( 'pulir' ), array( 'pulido' ), array() ),
            array( array( 'soldador', 'soldadores', 'soldadora', 'soldadoras', 'estacion de soldadura' ), array( 'soldar' ), array( 'soldadura' ), array() ),
            array( array( 'atornillador', 'atornilladores', 'destornillador', 'destornilladores' ), array( 'atornillar', 'desatornillar' ), array( 'atornillado' ), array() ),
            array( array( 'fresadora', 'fresadoras' ), array( 'fresar' ), array( 'fresado' ), array() ),
            array( array( 'sierra', 'sierras', 'sierra circular', 'sierra de calar' ), array( 'serrar', 'cortar' ), array( 'serrado', 'corte' ), array() ),
            array( array( 'polipasto', 'polipastos', 'polipasto electrico', 'polipasto manual' ), array( 'elevar', 'levantar' ), array( 'elevación', 'izado' ), array() ),
            array( array( 'multimetro', 'multimetros' ), array( 'medir', 'comprobar' ), array( 'medición eléctrica' ), array( 'polímetro' ) ),
            array( array( 'hidrolimpiadora', 'hidrolimpiadoras' ), array( 'limpiar', 'lavar' ), array( 'limpieza a presión' ), array() ),
            array( array( 'compresor', 'compresores', 'compresor de aire' ), array( 'comprimir' ), array( 'compresión de aire' ), array() ),
            array( array( 'remachadora', 'remachadoras' ), array( 'remachar' ), array( 'remachado' ), array() ),
            array( array( 'cabrestante', 'cabrestantes', 'cabrestante manual', 'cabrestante electrico' ), array( 'arrastrar', 'remolcar' ), array( 'arrastre', 'tracción' ), array() ),
        );
        $applications = array(
            array( array( 'perforacion', 'taladrado' ), array( 'perforar', 'taladrar', 'agujerear' ), array( 'perforación', 'taladrado' ), array() ),
            array( array( 'perforacion y fijacion' ), array( 'perforar', 'taladrar', 'fijar' ), array( 'perforación', 'fijación' ), array() ),
            array( array( 'lijado' ), array( 'lijar' ), array(), array() ),
            array( array( 'pulido' ), array( 'pulir' ), array(), array() ),
            array( array( 'soldadura' ), array( 'soldar' ), array(), array() ),
            array( array( 'atornillado' ), array( 'atornillar' ), array(), array() ),
            array( array( 'fresado' ), array( 'fresar' ), array(), array() ),
            array( array( 'corte', 'serrado' ), array( 'cortar' ), array(), array() ),
            array( array( 'elevacion', 'izado' ), array( 'elevar', 'levantar', 'izar' ), array(), array() ),
            array( array( 'medicion', 'medicion electrica' ), array( 'medir' ), array(), array() ),
            array( array( 'limpieza', 'limpieza a presion' ), array( 'limpiar' ), array(), array() ),
            array( array( 'compresion de aire' ), array( 'comprimir' ), array(), array() ),
            array( array( 'remachado' ), array( 'remachar' ), array(), array() ),
        );
        $rows = 'aplicacion' === $group ? $applications : ( in_array( $group, array( 'tipo', 'subtipo' ), true ) ? $types : array() );
        $result = array();
        foreach ( $rows as $row ) {
            if ( ! in_array( $key, $row[0], true ) ) {
                continue;
            }
            foreach ( array( 'verb' => $row[1], 'related_noun' => $row[2], 'synonym' => $row[3] ) as $kind => $values ) {
                foreach ( $values as $value ) {
                    if ( $key !== TCV_Extractor::normalize( $value ) ) {
                        $result[] = array( 'kind' => $kind, 'term' => $value, 'source' => self::DICTIONARY_VERSION );
                    }
                }
            }
            break;
        }
        // A broad type synonym is never applied to a more specific subtype.
        if ( 'tipo' === $group && in_array( $key, array( 'taladro', 'taladros' ), true ) ) {
            $result[] = array( 'kind' => 'synonym', 'term' => 'taladradora', 'source' => self::DICTIONARY_VERSION );
        }
        return $result;
    }

    // Shared canonical tables must be read live. Each query is bounded by an
    // object, concept or indexed run; updates are explicit administrator work.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

    public static function concepts( $product_id ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT DISTINCT v.id,v.semantic_group,v.label,v.slug FROM %i ov JOIN %i v ON v.id=ov.vocabulary_id WHERE ov.object_type=%s AND ov.object_id=%d AND ov.status=1 AND v.active=1 ORDER BY v.id",
            $t['objects'], $t['vocabulary'], 'product', absint( $product_id )
        ), ARRAY_A );
        return ! empty( $wpdb->last_error ) || ! is_array( $rows ) ? null : $rows;
    }

    private static function relations( $concept_id ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT kind,term,normalized,source FROM %i WHERE vocabulary_id=%d AND active=1 ORDER BY kind,normalized',
            $t['linguistic'], absint( $concept_id )
        ), ARRAY_A );
        return ! empty( $wpdb->last_error ) || ! is_array( $rows ) ? null : $rows;
    }

    /** Optional public read contract for future linguistic training. */
    public static function read_relations( $fallback, $concept_id ) {
        $rows = self::relations( $concept_id );
        return null === $rows ? $fallback : $rows;
    }

    private static function missing_groups( $concepts ) {
        $present = array_column( $concepts, 'semantic_group' );
        return array_values( array_diff( TCV_Classifier::GROUPS, $present ) );
    }

    public static function audit_count( $fallback, $id ) {
        $concepts = self::concepts( $id );
        self::$audit_concepts[ absint( $id ) ] = $concepts;
        return null === $concepts ? null : count( $concepts );
    }

    /**
     * Distinguish missing local knowledge from a proven product defect.
     * No proposals or assignments are written while Auditor runs.
     */
    public static function audit_findings( $findings, $id, $title ) {
        $id = absint( $id );
        $concepts = array_key_exists( $id, self::$audit_concepts ) ? self::$audit_concepts[ $id ] : self::concepts( $id );
        unset( self::$audit_concepts[ $id ] );
        if ( null === $concepts ) {
            return $findings;
        }
        // Auditor never creates classifier proposals or modifies the master.
        // Re-run the same local analysis with fresh data on an explicit action.
        try {
            $preview = TCV_Classifier::analyze_product( $id, array( 'labels', 'attributes' ), true, false );
        } catch ( Throwable $exception ) {
            $preview = new WP_Error( 'tcv_local_diagnosis_error', __( 'No se pudo completar el diagnóstico local.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( ! is_wp_error( $preview ) ) {
            $preview['attributes'] = self::audit_attribute_candidates( $preview['attributes'], $id, $concepts );
        }
        if ( self::$capture_product_id === $id ) {
            self::$captured_analysis = $preview;
        }
        if ( is_wp_error( $preview ) ) {
            $findings[] = self::finding( 'product_local_diagnosis_unavailable', 'info', $id, $title, $preview->get_error_code(),
                __( 'No se pudo completar el diagnóstico local.', 'taxocommerce-vocabulary-pro' ), 'source_unavailable' );
            $missing = array_intersect( self::missing_groups( $concepts ), array( 'tipo', 'rol', 'aplicacion' ) );
            if ( $missing ) {
                $findings[] = self::finding( 'product_semantic_groups_missing', 'low', $id, $title, implode( ', ', $missing ),
                    __( 'Faltan grupos sin una propuesta local respaldada. Revisar la fuente o solicitar ayuda externa.', 'taxocommerce-vocabulary-pro' ), 'needs_evidence' );
            }
        } else {
            if ( ! empty( $preview['labels'] ) ) {
                $proposals = array();
                foreach ( $preview['labels'] as $candidate ) {
                    $proposals[] = self::label_proposal( $candidate, $concepts );
                }
                $findings[] = self::finding( 'product_local_classification', 'low', $id, $title,
                    self::describe_labels( $proposals ), __( 'Completar grupos semánticos con las propuestas de Vocabulary.', 'taxocommerce-vocabulary-pro' ),
                    'local_available', 'classification', $proposals );
            }
            $missing = array_intersect( self::missing_groups( $concepts ), array( 'tipo', 'rol', 'aplicacion' ) );
            // A doubtful candidate does not fill a required semantic group.
            $backed = array_filter( $proposals ?? array(), static function ( $candidate ) {
                return ! empty( $candidate['approval_eligible'] );
            } );
            $unresolved = array_values( array_diff( $missing, array_column( $backed, 'group' ) ) );
            if ( $unresolved ) {
                $findings[] = self::finding( 'product_semantic_groups_missing', 'low', $id, $title, implode( ', ', $unresolved ),
                    __( 'Faltan grupos sin una propuesta local respaldada. Revisar la fuente o solicitar ayuda externa.', 'taxocommerce-vocabulary-pro' ), 'needs_evidence' );
            }
            if ( ! empty( $preview['conflicts'] ) ) {
                $conflicts = array();
                foreach ( $preview['conflicts'] as $candidate ) {
                    $conflicts[] = array( 'group' => $candidate['group'], 'term' => $candidate['label'], 'confidence' => $candidate['confidence'],
                        'state' => 'review', 'evidence' => $candidate['evidence'] ?? array() );
                }
                $findings[] = self::finding( 'product_local_classification_conflict', 'low', $id, $title, self::describe_labels( $conflicts ),
                    __( 'Contrastar las etiquetas existentes; no se sustituyen automáticamente.', 'taxocommerce-vocabulary-pro' ), 'manual_review', '', $conflicts );
            }
            if ( ! empty( $preview['attributes'] ) ) {
                $names = array();
                foreach ( $preview['attributes'] as $candidate ) {
                    $names[] = $candidate['attribute'] . ': ' . $candidate['value'] . ( empty( $candidate['unit'] ) ? '' : ' ' . $candidate['unit'] ) . ' [' . $candidate['source'] . ']';
                }
                $findings[] = self::finding( 'product_local_attributes', 'low', $id, $title, implode( '; ', $names ),
                    __( 'Extraer los atributos identificados y preparar propuestas para aprobar.', 'taxocommerce-vocabulary-pro' ),
                    'local_available', 'attributes', array_map( array( __CLASS__, 'attribute_proposal' ), $preview['attributes'] ) );
            }
        }

        $proposals = array();
        $descriptions = array();
        $unknown = array();
        $unavailable = array();
        foreach ( $concepts as $concept ) {
            $group = $concept['semantic_group'];
            if ( ! in_array( $group, array( 'tipo', 'aplicacion', 'subtipo' ), true ) ) {
                continue;
            }
            $concept_id = absint( $concept['id'] );
            if ( ! array_key_exists( $concept_id, self::$audit_relations ) ) {
                self::$audit_relations[ $concept_id ] = self::relations( $concept_id );
            }
            $stored = self::$audit_relations[ $concept_id ];
            if ( null === $stored ) {
                $unavailable[] = $concept['label'];
                continue;
            }
            $absent = self::missing_relations( $stored, self::dictionary( $group, $concept['label'] ) );
            if ( $absent ) {
                $terms = array();
                foreach ( $absent as $candidate ) {
                    $proposals[] = self::relation_proposal( $candidate, $concept );
                    $terms[] = self::relation_kind_label( $candidate['kind'] ) . ': ' . $candidate['term'];
                }
                $descriptions[] = strtoupper( $group ) . ' ' . $concept['label'] . ' → ' . implode( ', ', $terms );
            } elseif ( ! in_array( 'verb', array_column( $stored, 'kind' ), true ) ) {
                $unknown[] = $concept['label'];
            }
        }
        if ( $proposals ) {
            $findings[] = self::finding( 'product_linguistic_relations_missing', 'low', $id, $title, implode( '; ', $descriptions ),
                __( 'Incorporar relaciones respaldadas por el diccionario local desde el plan priorizado.', 'taxocommerce-vocabulary-pro' ),
                'local_available', 'relations', $proposals );
        }
        if ( $unknown ) {
            $findings[] = self::finding( 'product_linguistic_coverage_unknown', 'info', $id, $title, implode( '; ', $unknown ),
                __( 'Cobertura desconocida: revisar la pertinencia y buscar evidencia adicional antes de consultar IA.', 'taxocommerce-vocabulary-pro' ), 'needs_evidence' );
        }
        if ( $unavailable ) {
            $findings[] = self::finding( 'product_linguistic_source_unavailable', 'info', $id, $title, implode( '; ', $unavailable ),
                __( 'No se pudo consultar el maestro de relaciones lingüísticas.', 'taxocommerce-vocabulary-pro' ), 'source_unavailable' );
        }
        $units = self::normalize_attributes( $id, false );
        if ( ! empty( $units['context_review'] ) ) {
            $parts = array();
            foreach ( $units['context_review'] as $candidate ) {
                $parts[] = $candidate['attribute'] . ': ' . $candidate['value'] . ' [' . $candidate['reason'] . ']';
            }
            $findings[] = self::finding( 'product_local_attribute_context_review', 'low', $id, $title, implode( '; ', $parts ),
                __( 'Contrastar con la ficha original. Una excepción estadística no demuestra un error.', 'taxocommerce-vocabulary-pro' ),
                'manual_review', '', $units['context_review'] );
        }
        if ( 'source_unavailable' === $units['status'] ) {
            $findings[] = self::finding( 'product_local_units_unavailable', 'info', $id, $title, 'canonical_attributes',
                __( 'No se pudo consultar el maestro de atributos.', 'taxocommerce-vocabulary-pro' ), 'source_unavailable' );
        } elseif ( ! empty( $units['proposals'] ) ) {
            $safe = array();
            $numeric = array();
            $manual = array();
            foreach ( $units['proposals'] as $candidate ) {
                if ( 'pending_approval' === $candidate['status'] ) {
                    $candidate['approval_eligible'] = true;
                    if ( array_key_exists( 'proposed_number', $candidate ) ) {
                        $numeric[] = $candidate;
                    } else {
                        $safe[] = $candidate;
                    }
                } else {
                    $manual[] = $candidate;
                }
            }
            if ( $safe ) {
                $findings[] = self::finding( 'product_local_unit_normalization', 'low', $id, $title, self::describe_units( $safe ),
                    __( 'Normalizar el formato de las unidades sin modificar el valor numérico.', 'taxocommerce-vocabulary-pro' ), 'local_available', 'normalization', $safe );
            }
            if ( $numeric ) {
                $findings[] = self::finding( 'product_local_numeric_normalization', 'low', $id, $title, self::describe_units( $numeric ),
                    __( 'Normalizar el formato de las unidades sin modificar el valor numérico.', 'taxocommerce-vocabulary-pro' ), 'local_available', 'normalization', $numeric );
            }
            if ( $manual ) {
                $findings[] = self::finding( 'product_local_unit_review', 'info', $id, $title, self::describe_units( $manual ),
                    __( 'Verificar unidades y magnitudes antes de convertir valores.', 'taxocommerce-vocabulary-pro' ), 'manual_review', '', $manual );
            }
        }
        // A product with conflicting identity, serious errors or unavailable
        // evidence is not a candidate for local writes, even if a rule matched.
        $block = self::audit_block_reason( array( 'status' => 'inspected', 'findings' => $findings ) );
        if ( '' !== $block ) {
            foreach ( $findings as &$finding ) {
                if ( 'exact_local_v1' === ( $finding['local_enrichment']['approval_policy'] ?? '' ) && 'local_available' === ( $finding['local_enrichment']['state'] ?? '' ) ) {
                    $finding['local_enrichment']['state'] = 'manual_review';
                    $finding['local_enrichment']['approval_block'] = $block;
                    foreach ( $finding['local_enrichment']['proposals'] as &$proposal ) {
                        $proposal['approval_eligible'] = false;
                    }
                    unset( $proposal );
                }
            }
            unset( $finding );
        }
        return $findings;
    }

    /** The same conservative evidence policy as the existing local writer. */
    public static function label_proposal( $candidate, $concepts ) {
        $reason = $candidate['auto_evidence'] ?? '';
        $group = $candidate['group'] ?? '';
        $eligible = ! empty( $candidate['vocabulary_id'] ) && (float) ( $candidate['confidence'] ?? 0 ) >= 0.90;
        if ( 'rol' === $group && 'derived' === ( $candidate['state'] ?? '' ) ) {
            $types = array_values( array_filter( (array) $concepts, static function ( $row ) { return 'tipo' === ( $row['semantic_group'] ?? '' ); } ) );
            $type_id = absint( $candidate['evidence']['type_vocabulary_id'] ?? 0 );
            $eligible = $eligible && $type_id && 1 === count( $types ) && $type_id === absint( $types[0]['id'] );
        } else {
            $eligible = $eligible && 'safe' === ( $candidate['state'] ?? '' ) &&
                in_array( $reason, array( 'exact_named_native_field', 'exact_title_identity_prefix', 'reviewed_type_to_application' ), true );
        }
        return array( 'group' => $group, 'term' => (string) ( $candidate['label'] ?? '' ), 'vocabulary_id' => absint( $candidate['vocabulary_id'] ?? 0 ),
            'confidence' => (float) ( $candidate['confidence'] ?? 0 ), 'state' => $candidate['state'] ?? '', 'evidence' => $candidate['evidence'] ?? array(),
            'auto_evidence' => $reason, 'approval_eligible' => (bool) $eligible );
    }

    public static function attribute_proposal( $candidate ) {
        $candidate['approval_eligible'] = ! empty( $candidate['auto_safe'] ) &&
            'native_named_attribute' === ( $candidate['source'] ?? '' ) &&
            'native_exact_single_v1' === ( $candidate['auto_evidence']['policy'] ?? '' );
        return $candidate;
    }

    private static function relation_proposal( $candidate, $concept ) {
        $candidate['concept_id'] = absint( $concept['id'] );
        $candidate['concept'] = $concept['label'];
        $candidate['group'] = $concept['semantic_group'];
        $candidate['approval_eligible'] = true;
        return $candidate;
    }

    private static function relation_kind_label( $kind ) {
        $labels = array( 'verb' => __( 'Verbo', 'taxocommerce-vocabulary-pro' ), 'related_noun' => __( 'Sustantivo relacionado', 'taxocommerce-vocabulary-pro' ), 'synonym' => __( 'Sinónimo', 'taxocommerce-vocabulary-pro' ) );
        return $labels[ $kind ] ?? $kind;
    }

    private static function describe_labels( $proposals ) {
        $out = array();
        foreach ( $proposals as $candidate ) {
            $out[] = strtoupper( $candidate['group'] ) . ': ' . $candidate['term'] . ' (' . round( 100 * $candidate['confidence'], 1 ) . '%)';
        }
        return implode( '; ', $out );
    }

    private static function describe_units( $proposals ) {
        $out = array();
        foreach ( $proposals as $candidate ) {
            if ( array_key_exists( 'proposed_number', $candidate ) ) {
                $number = null === $candidate['proposed_number'] ? '?' : $candidate['proposed_number'] . ( null === $candidate['proposed_max'] ? '' : '–' . $candidate['proposed_max'] );
                $out[] = $candidate['nombre'] . ': [' . $candidate['valor_texto'] . '] → [' . $number . ' ' . $candidate['proposed_unit'] . ']';
            } else {
                $out[] = $candidate['nombre'] . ': [' . $candidate['unidad'] . '] → [' . $candidate['proposed_unit'] . ']';
            }
        }
        return implode( '; ', $out );
    }

    private static function finding( $code, $severity, $id, $title, $evidence, $recommendation, $state, $action = '', $proposals = array() ) {
        if ( 'local_available' === $state && ! in_array( true, array_column( $proposals, 'approval_eligible' ), true ) ) {
            $state = 'manual_review';
        }
        return array( 'code' => $code, 'severity' => $severity, 'entity_type' => 'product', 'entity_id' => absint( $id ),
            'title' => $title, 'evidence' => $evidence, 'recommendation' => $recommendation,
            'local_enrichment' => array( 'provider' => 'vocabulary', 'state' => $state, 'action' => $action, 'proposals' => $proposals, 'tokens' => 0, 'approval_policy' => 'exact_local_v1' ) );
    }

    public static function missing_relations( $stored, $candidates ) {
        $keys = array();
        foreach ( (array) $stored as $row ) {
            $keys[ $row['kind'] . '|' . TCV_Extractor::normalize( $row['term'] ) ] = true;
        }
        return array_values( array_filter( $candidates, static function ( $row ) use ( $keys ) {
            return ! isset( $keys[ $row['kind'] . '|' . TCV_Extractor::normalize( $row['term'] ) ] );
        } ) );
    }

    private static function enrich_relations( $concepts, $apply, $approved = null, $product_id = 0 ) {
        global $wpdb;
        $table = TCV_Schema::tables()['linguistic'];
        $out = array();
        foreach ( $concepts as $concept ) {
            $group = $concept['semantic_group'];
            if ( ! in_array( $group, array( 'tipo', 'aplicacion', 'subtipo' ), true ) ) {
                continue;
            }
            $stored = self::relations( $concept['id'] );
            $row = array( 'concept' => $concept, 'existing' => $stored, 'proposals' => array() );
            if ( null === $stored ) {
                $row['status'] = 'source_unavailable';
                $out[] = $row;
                continue;
            }
            $known = self::dictionary( $group, $concept['label'] );
            $missing = self::missing_relations( $stored, $known );
            foreach ( $missing as $candidate ) {
                if ( null !== $approved && ! isset( $approved[ self::proposal_key( $product_id, 'relations', self::relation_proposal( $candidate, $concept ) ) ] ) ) {
                    continue;
                }
                $candidate['status'] = 'pending_approval';
                if ( $apply ) {
                    // INSERT IGNORE preserves pre-existing (including disabled)
                    // decisions. No generic morphological guesses are written.
                    $written = $wpdb->query( $wpdb->prepare(
                        'INSERT IGNORE INTO %i (vocabulary_id,kind,term,normalized,source,active) VALUES (%d,%s,%s,%s,%s,1)',
                        $table, absint( $concept['id'] ), $candidate['kind'], $candidate['term'], TCV_Extractor::normalize( $candidate['term'] ), $candidate['source']
                    ) );
                    $candidate['status'] = false === $written ? 'error' : ( $written > 0 ? 'applied' : 'existing_or_disabled' );
                }
                $row['proposals'][] = $candidate;
            }
            $row['status'] = $missing ? 'proposals' : ( in_array( 'verb', array_column( $stored, 'kind' ), true ) ? 'known' : 'unresolved_local' );
            $out[] = $row;
        }
        return $out;
    }

    /** Auditor's own context gate. Native named evidence remains reviewable.
     * A rejected extraction is not evidence that the actual source is wrong.
     */
    public static function context_rejection( $candidate, $raw, $concepts ) {
        if ( 'native_named_attribute' === ( $candidate['source'] ?? '' ) || ! empty( $candidate['auto_safe'] ) ) {
            return '';
        }
        $attribute = TCV_Extractor::normalize( $candidate['attribute'] ?? '' );
        $value = TCV_Extractor::normalize( $candidate['value'] ?? '' );
        if ( '' === $value ) {
            return '';
        }
        $text = TCV_Extractor::normalize( $raw );
        $types = array_values( array_filter( (array) $concepts, static function ( $concept ) {
            return 'tipo' === ( $concept['semantic_group'] ?? '' );
        } ) );
        $drill = 1 === count( $types ) && in_array( TCV_Extractor::normalize( $types[0]['label'] ?? '' ), array( 'taladro', 'taladro percutor', 'taladradora' ), true );
        if ( in_array( $attribute, array( 'talla', 'size' ), true ) && 'm' === $value && $drill &&
            ! preg_match( '/\b(?:talla|size|taille|grosse|maat)\s*(?:de\s+)?m\b/u', $text ) &&
            preg_match( '/(?:\bN\s*[·.×-]?\s*m\b|\b[A-Z]+\d+\s+M\s+\d+\b)/iu', $raw ) ) {
            return 'size_unit_or_model_context';
        }
        if ( in_array( $attribute, array( 'par', 'torque' ), true ) && $drill && is_numeric( $candidate['value'] ?? null ) &&
            0.0 === (float) $candidate['value'] && empty( $candidate['number_max'] ) && empty( $candidate['evidence']['number_max'] ) ) {
            return 'zero_standalone_drill_torque';
        }
        if ( in_array( $attribute, array( 'material', 'materiau', 'werkstoff', 'materiaal' ), true ) ) {
            $term = preg_quote( $value, '/' );
            // Workpiece evidence is not manufacturing evidence. Keep mixed
            // contexts and explicitly identified construction material for review.
            $work = preg_match( '/\b(?:taladr(?:ar|ado|a|an)|perfor(?:ar|acion|ado|a)|atornill(?:ar|ado|a)|cort(?:ar|e|ado)|lij(?:ar|ado|a)|mecaniz(?:ar|ado|a))\s+(?:en|sobre|de)\s+(?:[a-z0-9]+\s+){0,4}' . $term . '\b/u', $text );
            $made = preg_match( '/\b(?:fabricad[oa]s?|hech[oa]s?|construid[oa]s?|carcasa|cuerpo|material(?: de fabricacion)?)\s+(?:[a-z0-9]+\s+){0,3}' . $term . '\b/u', $text );
            if ( $work && ! $made ) {
                return 'workpiece_not_manufacturing_material';
            }
        }
        return '';
    }

    private static function product_text( $id ) {
        $post = get_post( $id );
        return $post ? html_entity_decode( wp_strip_all_tags( $post->post_title . ' ' . $post->post_excerpt . ' ' . $post->post_content ), ENT_QUOTES, 'UTF-8' ) : '';
    }

    public static function audit_attribute_candidates( $candidates, $id, $concepts ) {
        $raw = self::product_text( $id );
        if ( '' === $raw || null === $concepts ) {
            return $candidates;
        }
        return array_values( array_filter( $candidates, static function ( $candidate ) use ( $raw, $concepts ) {
            return '' === self::context_rejection( $candidate, $raw, $concepts );
        } ) );
    }

    /** Parse only a complete declared base-unit value, never a partial match.
     * A range is preserved; ambiguous thousands separators and mixed units
     * remain review-only. No unit guessing or conversion factors.
     */
    public static function numeric_text_value( $text, $unit, $type ) {
        if ( ! in_array( $type, array( 'numero', 'rango' ), true ) || '' === $unit ) {
            return null;
        }
        $decimal = '[+-]?[0-9]{1,14}(?:[.,][0-9]{1,6})?';
        if ( ! preg_match( '/^\s*(' . $decimal . ')(?:\s*(?:–|—|-)\s*(' . $decimal . '))?\s*' . preg_quote( $unit, '/' ) . '\s*$/uD', $text, $matches ) ) {
            return null;
        }
        $lo = ltrim( str_replace( ',', '.', $matches[1] ), '+' );
        $hi = isset( $matches[2] ) && '' !== $matches[2] ? ltrim( str_replace( ',', '.', $matches[2] ), '+' ) : null;
        // A single separator followed by three digits can denote thousands.
        foreach ( array_filter( array( $lo, $hi ), static function ( $v ) { return null !== $v; } ) as $number ) {
            if ( preg_match( '/^[+-]?[1-9][0-9]{0,2}\.[0-9]{3}$/D', $number ) ) {
                return null;
            }
        }
        if ( ( 'rango' === $type && null === $hi ) || ( null !== $hi && self::compare_numbers( $hi, $lo ) < 0 ) ) {
            return null;
        }
        return array( 'number' => $lo, 'number_max' => $hi );
    }

    /** Compare DECIMAL(20,6) values without float rounding. */
    private static function compare_numbers( $left, $right ) {
        $key = static function ( $number ) {
            $number = (string) $number;
            $parts = explode( '.', ltrim( $number, '+-' ), 2 );
            $digits = str_pad( $parts[0], 14, '0', STR_PAD_LEFT ) . str_pad( $parts[1] ?? '', 6, '0' );
            return array( '-' === substr( $number, 0, 1 ) && str_repeat( '0', 20 ) !== $digits, $digits );
        };
        $a = $key( $left );
        $b = $key( $right );
        return $a[0] !== $b[0] ? ( $a[0] ? -1 : 1 ) : strcmp( $a[1], $b[1] ) * ( $a[0] ? -1 : 1 );
    }

    /** Do not create a duplicate numeric assignment or resolve single-value conflicts. */
    private static function numeric_conflict( $row, $parsed, $rows ) {
        foreach ( $rows as $other ) {
            if ( (string) $other['id'] === (string) $row['id'] || (string) $other['atributo_id'] !== (string) $row['atributo_id'] ) {
                continue;
            }
            if ( isset( $row['multiple'] ) && ! (int) $row['multiple'] ) {
                return true;
            }
            $unit = trim( (string) $other['unidad'] );
            if ( '' !== $unit && $unit !== $row['unidad_base'] ) {
                continue;
            }
            $value = null !== $other['valor_numero'] ?
                array( 'number' => $other['valor_numero'], 'number_max' => $other['valor_numero_max'] ?? null ) :
                self::numeric_text_value( (string) ( $other['valor_texto'] ?? '' ), $row['unidad_base'], $row['tipo'] );
            if ( $value && 0 === self::compare_numbers( $parsed['number'], $value['number'] ) &&
                ( null === $parsed['number_max'] && null === $value['number_max'] ||
                  null !== $parsed['number_max'] && null !== $value['number_max'] && 0 === self::compare_numbers( $parsed['number_max'], $value['number_max'] ) ) ) {
                return true;
            }
        }
        return false;
    }

    /** Existing whitespace normalization plus explicit, exact numeric repair. */
    private static function normalize_attributes( $product_id, $apply, $approved = null ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $rows = $wpdb->get_results( $wpdb->prepare(
            'SELECT p.id,p.atributo_id,p.unidad,p.valor_numero,p.valor_numero_max,p.valor_texto,p.termino_id,p.valor_original,a.nombre,a.slug,a.tipo,a.multiple,a.unidad_base,te.nombre AS term_label FROM %i p JOIN %i a ON a.id=p.atributo_id LEFT JOIN %i te ON te.id=p.termino_id AND te.atributo_id=p.atributo_id WHERE p.product_id=%d AND a.activo=1 ORDER BY p.id',
            $t['product_att'], $t['attributes'], $t['terms'], absint( $product_id )
        ), ARRAY_A );
        if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
            return array( 'status' => 'source_unavailable', 'proposals' => array() );
        }
        $out = array();
        $context_review = array();
        $raw = self::product_text( $product_id );
        $concepts = self::concepts( $product_id );
        foreach ( $rows as $row ) {
            $old = (string) $row['unidad'];
            $base = (string) $row['unidad_base'];
            $current_value = $row['term_label'] ?? $row['valor_numero'] ?? $row['valor_texto'] ?? '';
            $reason = '' === $raw ? '' : self::context_rejection( array(
                'attribute' => $row['nombre'], 'value' => $current_value, 'number_max' => $row['valor_numero_max'] ?? null,
            ), $raw, $concepts );
            if ( '' !== $reason ) {
                $context_review[] = array( 'target' => 'attribute', 'action' => 'remove', 'id' => absint( $row['id'] ),
                    'attribute' => $row['nombre'], 'value' => $current_value, 'reason' => $reason, 'evidence' => $row['valor_original'] ?? $current_value,
                    'approval_eligible' => false );
                // Do not propose normalizing a value that itself needs review.
                continue;
            }
            $is_text = null === $row['valor_numero'] && in_array( $row['tipo'] ?? '', array( 'numero', 'rango' ), true ) &&
                '' !== trim( (string) ( $row['valor_texto'] ?? '' ) );
            if ( $is_text ) {
                $parsed = self::numeric_text_value( (string) $row['valor_texto'], $base, $row['tipo'] );
                $safe = null !== $parsed && null === ( $row['termino_id'] ?? null ) && null === ( $row['valor_numero_max'] ?? null ) &&
                    ( '' === $old || trim( $old ) === $base ) && ! self::numeric_conflict( $row, $parsed, $rows ) &&
                    '' === self::context_rejection( array( 'attribute' => $row['nombre'], 'value' => $parsed['number'],
                        'number_max' => $parsed['number_max'] ), $raw, $concepts );
                $row['proposed_number'] = $parsed['number'] ?? null;
                $row['proposed_max'] = $parsed['number_max'] ?? null;
            } else {
                if ( null === $row['valor_numero'] || '' === $base || $old === $base ) {
                    continue;
                }
                $safe = trim( $old ) === $base;
            }
            $row['proposed_unit'] = $base;
            $row['status'] = $safe ? 'pending_approval' : 'manual_verification';
            if ( null !== $approved ) {
                $candidate = $row;
                $candidate['approval_eligible'] = $safe;
                if ( ! isset( $approved[ self::proposal_key( $product_id, 'normalization', $candidate ) ] ) ) {
                    continue;
                }
            }
            // New numeric repairs are never applied by legacy unselected jobs.
            if ( $apply && $safe && ( ! $is_text || null !== $approved ) ) {
                if ( $is_text ) {
                    $updated = $wpdb->update( $t['product_att'], array( 'valor_texto' => null, 'valor_numero' => $row['proposed_number'],
                        'valor_numero_max' => $row['proposed_max'], 'unidad' => $base ),
                        array( 'id' => absint( $row['id'] ), 'product_id' => absint( $product_id ), 'atributo_id' => absint( $row['atributo_id'] ),
                            'valor_texto' => $row['valor_texto'], 'valor_numero' => null, 'valor_numero_max' => null, 'termino_id' => null,
                            'unidad' => $row['unidad'], 'valor_original' => $row['valor_original'] ),
                        array( '%s', '%s', '%s', '%s' ), array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s' ) );
                } else {
                    $updated = $wpdb->update( $t['product_att'], array( 'unidad' => $base ),
                        array( 'id' => absint( $row['id'] ), 'product_id' => absint( $product_id ), 'unidad' => $old ), array( '%s' ), array( '%d', '%d', '%s' ) );
                }
                $row['status'] = false === $updated ? 'error' : ( $updated ? 'applied' : 'changed_since_read' );
            }
            $out[] = $row;
        }
        return array( 'status' => $out ? 'proposals' : 'no_normalization_found', 'proposals' => $out, 'context_review' => $context_review );
    }

    /**
     * Canonical type -> application is a typed functional relation, not a
     * lexical synonym. Only a single matching active master is proposed.
     */
    public static function application_proposal( $product_id, $context ) {
        global $wpdb;
        $concepts = self::concepts( $product_id );
        if ( null === $concepts ) {
            return null;
        }
        $types = array_values( array_filter( $concepts, static function ( $row ) {
            return 'tipo' === $row['semantic_group'];
        } ) );
        if ( 1 !== count( $types ) || in_array( 'aplicacion', array_column( $concepts, 'semantic_group' ), true ) ) {
            return null;
        }
        $type = $types[0];
        $evidence = TCV_Extractor::score( $type['label'], $context );
        if ( $evidence['score'] < 0.65 ) {
            return null;
        }
        $names = array();
        foreach ( self::dictionary( 'tipo', $type['label'] ) as $candidate ) {
            if ( 'related_noun' === $candidate['kind'] ) {
                $names[] = TCV_Extractor::normalize( $candidate['term'] );
            }
        }
        if ( ! $names ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the live, indexed canonical application master; no new term is created.
        $applications = $wpdb->get_results( $wpdb->prepare(
            'SELECT id,label FROM %i WHERE semantic_group=%s AND active=1 ORDER BY id',
            TCV_Schema::tables()['vocabulary'], 'aplicacion'
        ), ARRAY_A );
        if ( ! is_array( $applications ) || ! empty( $wpdb->last_error ) ) {
            return null;
        }
        $matches = array_values( array_filter( $applications, static function ( $row ) use ( $names ) {
            return in_array( TCV_Extractor::normalize( $row['label'] ), $names, true );
        } ) );
        if ( 1 !== count( $matches ) ) {
            return null;
        }
        $strong = $evidence['score'] >= 0.85;
        return array(
            'group' => 'aplicacion', 'vocabulary_id' => absint( $matches[0]['id'] ), 'label' => $matches[0]['label'],
            'confidence' => $strong ? 0.92 : 0.80, 'state' => $strong ? 'safe' : 'review',
            'evidence' => array( 'source' => self::DICTIONARY_VERSION, 'relation' => 'type_to_application', 'type' => $type, 'identity' => $evidence ),
        );
    }

    public static function actions( $selected ) {
        $allowed = array( 'classification', 'attributes', 'relations', 'normalization' );
        return 'all' === $selected ? $allowed : array_values( array_intersect( $allowed, array( $selected ) ) );
    }

    public static function improvement_busy( $busy = false ) {
        $job = TCV_Classifier_Batch::status();
        return $busy || ( ! empty( $job['local_actions'] ) && in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) );
    }

    /** The optional Auditor supplies its own rules, not a second rule engine. */
    private static function audit_product( $id, &$analysis = null, $capture = false ) {
        unset( self::$audit_concepts[ $id ] );
        // A shared concept may have changed earlier in this same block.
        self::$audit_relations = array();
        self::$capture_product_id = $capture ? absint( $id ) : 0;
        self::$captured_analysis = null;
        try {
            $inspection = apply_filters( 'taxocommerce_auditor_inspect_product_for_enrichment', null, $id );
        } catch ( Throwable $exception ) {
            $inspection = null;
        } finally {
            $analysis = self::$captured_analysis;
            self::$capture_product_id = 0;
            self::$captured_analysis = null;
        }
        if ( ! is_array( $inspection ) || 'auditor' !== ( $inspection['provider'] ?? '' ) ||
                ! is_array( $inspection['findings'] ?? null ) ) {
            return array( 'status' => 'unavailable', 'reason' => 'auditor_inspection_unavailable', 'findings' => array(), 'quality' => null );
        }
        return array(
            'status' => is_array( $inspection['quality'] ?? null ) ? 'inspected' : 'unavailable',
            'scope' => 'per_product',
            'findings' => $inspection['findings'],
            'quality' => $inspection['quality'] ?? null,
        );
    }

    /** Never enrich an identity that the preceding local audit cannot trust. */
    public static function audit_block_reason( $inspection ) {
        if ( 'inspected' !== ( $inspection['status'] ?? '' ) ) {
            return 'auditor_inspection_unavailable';
        }
        foreach ( (array) ( $inspection['findings'] ?? array() ) as $finding ) {
            if ( ! is_array( $finding ) ) {
                return 'auditor_inspection_unavailable';
            }
            if ( in_array( $finding['severity'] ?? '', array( 'critical', 'high' ), true ) ) {
                return 'serious_audit_finding';
            }
            if ( 'source_unavailable' === ( $finding['local_enrichment']['state'] ?? '' ) ||
                    'product_vocabulary_unavailable' === ( $finding['code'] ?? '' ) ) {
                return 'audit_source_unavailable';
            }
            if ( 'product_local_classification_conflict' === ( $finding['code'] ?? '' ) ) {
                return 'audit_classification_conflict';
            }
            foreach ( (array) ( $finding['local_enrichment']['proposals'] ?? array() ) as $proposal ) {
                if ( 'contradictory_local_evidence' === ( $proposal['auto_reason'] ?? '' ) ) {
                    return 'audit_attribute_conflict';
                }
            }
        }
        return '';
    }

    /** Select the requested sections of the same freshly inspected product. */
    public static function select_initial_analysis( $id, $sections, $analysis ) {
        // An optional hook can replace the normal inspection. In that case
        // read fresh evidence rather than trust an unrelated or absent result.
        if ( is_wp_error( $analysis ) ) {
            return $analysis;
        }
        if ( ! is_array( $analysis ) || absint( $analysis['product_id'] ?? 0 ) !== absint( $id ) ||
            ! is_array( $analysis['labels'] ?? null ) || ! is_array( $analysis['attributes'] ?? null ) ) {
            $analysis = TCV_Classifier::analyze_product( $id, $sections, true, false );
            if ( ! is_wp_error( $analysis ) ) {
                $analysis['attributes'] = self::audit_attribute_candidates( $analysis['attributes'], $id, self::concepts( $id ) );
            }
            return $analysis;
        }
        if ( ! in_array( 'labels', $sections, true ) ) {
            $analysis['labels'] = array();
            $analysis['conflicts'] = array();
        }
        if ( ! in_array( 'attributes', $sections, true ) ) {
            $analysis['attributes'] = array();
        }
        return $analysis;
    }

    /** Each product has a durable intent before any optional data writes. */
    public static function process( $id, $job ) {
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        $id = absint( $id );
        $run = (string) $job['id'];
        $approved = isset( $job['approved_local'] ) ? (array) ( $job['approved_local'][ $id ] ?? array() ) : null;
        $actions = null === $approved ? (array) $job['local_actions'] : array_keys( $approved );
        $apply = 'safe' === ( $job['mode'] ?? 'review' );
        $combined = 'audit_improve' === ( $job['workflow'] ?? '' );
        $eligible = 'publish' === get_post_status( $id ) && 'product' === get_post_type( $id );
        $before = $eligible ? self::concepts( $id ) : array();
        $started_at = microtime( true );
        $row = array( 'product_id' => $id, 'title' => get_the_title( $id ), 'actions' => $actions, 'policy' => 'local_evidence_v2', 'mode' => $apply ? 'safe' : 'review', 'audit_task_id' => $job['audit_task_id'] ?? '', 'before' => $before, 'status' => 'processing', 'results' => array(), 'applied' => 0, 'proposed' => 0, 'pending' => 0, 'failures' => 0 );
        if ( $combined ) {
            $row['workflow'] = 'audit_improve';
        }
        if ( null !== $approved ) {
            $row['approved_local'] = $approved;
        }
        $intent = wp_json_encode( $row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
        $started = false === $intent ? false : $wpdb->query( $wpdb->prepare(
            'INSERT IGNORE INTO %i (run_id,product_id,payload) VALUES (%s,%d,%s)', $table, $run, $id, $intent
        ) );
        if ( false === $started ) {
            return new WP_Error( 'tcv_local_log_error', __( 'No se pudo guardar el registro; no se ejecutaron acciones.', 'taxocommerce-vocabulary-pro' ) );
        }
        if ( 0 === $started ) {
            $prior = $wpdb->get_var( $wpdb->prepare( 'SELECT payload FROM %i WHERE run_id=%s AND product_id=%d', $table, $run, $id ) );
            $prior = json_decode( (string) $prior, true );
            if ( is_array( $prior ) && 'processing' !== ( $prior['status'] ?? '' ) ) {
                return $prior;
            }
            // An interrupted write is never silently repeated. Preserve the
            // original intent and flag manual verification on the next step.
            $row = is_array( $prior ) ? $prior : $row;
            $row['status'] = 'interrupted_review';
            $row['after'] = self::concepts( $id );
            $row['failures'] = 1;
        } elseif ( ! $eligible ) {
            $row['status'] = 'excluded';
            $row['reason'] = 'product_no_longer_published';
        } else {
            try {
                if ( null === $before ) {
                    throw new RuntimeException( 'canonical_source_unavailable' );
                }
                $block_reason = '';
                $initial_analysis = null;
                if ( $combined ) {
                    $initial = self::audit_product( $id, $initial_analysis, true );
                    $block_reason = self::audit_block_reason( $initial );
                    $row['audit'] = array(
                        'before' => $initial, 'block_reason' => $block_reason,
                        'verification' => 'pending', 'after' => null,
                        'findings_before' => 'inspected' === $initial['status'] ? count( $initial['findings'] ) : null,
                        'findings_after' => null,
                    );
                    // Preserve the actual initial findings before the first
                    // write, including for interrupted PHP requests.
                    $initial_log = wp_json_encode( $row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
                    if ( false === $initial_log || false === $wpdb->update( $table, array( 'payload' => $initial_log ),
                            array( 'run_id' => $run, 'product_id' => $id ), array( '%s' ), array( '%s', '%d' ) ) ) {
                        return new WP_Error( 'tcv_local_log_error', __( 'No se pudo guardar el diagnóstico inicial; no se ejecutaron acciones.', 'taxocommerce-vocabulary-pro' ) );
                    }
                }
                if ( null !== $approved && ( ! $combined || ! $apply || ! self::approval_matches( $id, $approved, $initial['findings'] ?? array() ) ) ) {
                    $block_reason = 'approved_proposal_changed_or_unavailable';
                    if ( isset( $row['audit'] ) ) {
                        $row['audit']['block_reason'] = $block_reason;
                    }
                }
                if ( '' !== $block_reason ) {
                    $row['status'] = 'pending';
                    $row['reason'] = $block_reason;
                    $row['pending'] = 1;
                    $row['after'] = $before;
                } else {
                    $sections = array();
                    if ( in_array( 'classification', $actions, true ) ) {
                        $sections[] = 'labels';
                    }
                    if ( in_array( 'attributes', $actions, true ) ) {
                        $sections[] = 'attributes';
                    }
                    if ( $sections ) {
                        // Automatic improvement does not create speculative rows in
                        // the approval queue. Its findings are retained in this log.
                        // Reuse the read-only classification already computed
                        // inside this product's initial audit. Combined review
                        // mode also records candidates only in the run log.
                        $analysis = $combined ? self::select_initial_analysis( $id, $sections, $initial_analysis ) :
                            TCV_Classifier::analyze_product( $id, $sections, true, ! $apply );
                        if ( is_wp_error( $analysis ) ) {
                            throw new RuntimeException( $analysis->get_error_code() );
                        }
                        if ( null !== $approved ) {
                            $analysis['labels'] = array_values( array_filter( $analysis['labels'], static function ( $candidate ) use ( $id, $approved, $before ) {
                                return isset( $approved['classification'][ self::proposal_key( $id, 'classification', self::label_proposal( $candidate, $before ) ) ] );
                            } ) );
                            $analysis['attributes'] = array_values( array_filter( $analysis['attributes'], static function ( $candidate ) use ( $id, $approved ) {
                                return isset( $approved['attributes'][ self::proposal_key( $id, 'attributes', self::attribute_proposal( $candidate ) ) ] );
                            } ) );
                        }
                        $row['results']['classifier'] = $analysis;
                        $row['proposed'] += count( $analysis['labels'] ) + count( $analysis['attributes'] ) + count( $analysis['conflicts'] ?? array() );
                        $row['pending'] += count( $analysis['conflicts'] ?? array() );
                        foreach ( array( 'labels' => 'apply_local_label', 'attributes' => 'apply_local_attribute' ) as $section => $method ) {
                            foreach ( $row['results']['classifier'][ $section ] as &$proposal ) {
                                $decision = $apply ? TCV_Classifier::$method( $id, $proposal ) : array( 'status' => 'pending_approval', 'reason' => 'review_only' );
                                $proposal['execution_status'] = $decision['status'];
                                $proposal['execution_reason'] = $decision['reason'];
                                if ( 'applied' === $decision['status'] ) {
                                    ++$row['applied'];
                                } elseif ( 'error' === $decision['status'] ) {
                                    ++$row['failures'];
                                }
                            }
                            unset( $proposal );
                        }
                    }
                    $after = self::concepts( $id );
                    if ( null === $after ) {
                        throw new RuntimeException( 'canonical_source_unavailable_after' );
                    }
                    $row['after'] = $after;
                    $row['missing_groups'] = self::missing_groups( $after );
                    $row['optional_groups_absent'] = array_values( array_intersect( $row['missing_groups'], array( 'plataforma', 'subtipo' ) ) );
                    if ( isset( $row['results']['classifier'] ) ) {
                        $assigned_ids = array_map( 'absint', array_column( $after, 'id' ) );
                        foreach ( $row['results']['classifier']['labels'] as &$proposal ) {
                            if ( 'applied' === $proposal['execution_status'] && ! in_array( absint( $proposal['vocabulary_id'] ), $assigned_ids, true ) ) {
                                $proposal['execution_status'] = 'error';
                                $proposal['execution_reason'] = 'assignment_not_verified';
                                --$row['applied'];
                                ++$row['failures'];
                            }
                        }
                        unset( $proposal );
                    }
                    if ( in_array( 'classification', $actions, true ) ) {
                        $row['results']['classification_status'] = ! empty( $analysis['conflicts'] ) ? 'manual_verification' : ( array_intersect( $row['missing_groups'], array( 'tipo', 'rol', 'aplicacion' ) ) ? 'coverage_incomplete' : 'required_groups_present' );
                        $row['pending'] += count( array_intersect( $row['missing_groups'], array( 'tipo', 'rol', 'aplicacion' ) ) );
                        foreach ( $row['results']['classifier']['labels'] as $candidate ) {
                            if ( in_array( $candidate['group'], array( 'plataforma', 'subtipo' ), true ) && 'applied' !== $candidate['execution_status'] ) {
                                ++$row['pending'];
                            }
                        }
                    }
                    if ( in_array( 'attributes', $actions, true ) ) {
                        $pending_attrs = 0;
                        foreach ( $row['results']['classifier']['attributes'] as $candidate ) {
                            if ( 'applied' !== $candidate['execution_status'] ) {
                                ++$pending_attrs;
                            }
                        }
                        $row['results']['attributes_status'] = empty( $analysis['attributes'] ) ? 'no_new_value_with_local_evidence' : ( $pending_attrs ? 'pending_evidence' : 'applied' );
                        $row['pending'] += $pending_attrs;
                    }
                    if ( in_array( 'relations', $actions, true ) ) {
                        $row['results']['relations'] = self::enrich_relations( $after, $apply, null === $approved ? null : ( $approved['relations'] ?? array() ), $id );
                        if ( ! $row['results']['relations'] ) {
                            ++$row['pending'];
                            $row['results']['relations_status'] = 'no_assigned_concept';
                        }
                        foreach ( $row['results']['relations'] as $entry ) {
                            if ( in_array( $entry['status'], array( 'unresolved_local', 'source_unavailable' ), true ) ) {
                                ++$row['pending'];
                            }
                            foreach ( $entry['proposals'] as $proposal ) {
                                ++$row['proposed'];
                                if ( 'applied' === $proposal['status'] ) {
                                    ++$row['applied'];
                                } else {
                                    ++$row['pending'];
                                }
                                if ( 'error' === $proposal['status'] ) {
                                    ++$row['failures'];
                                }
                            }
                        }
                    }
                    if ( in_array( 'normalization', $actions, true ) ) {
                        $row['results']['normalization'] = self::normalize_attributes( $id, $apply, null === $approved ? null : ( $approved['normalization'] ?? array() ) );
                        if ( 'source_unavailable' === $row['results']['normalization']['status'] ) {
                            ++$row['pending'];
                        }
                        foreach ( $row['results']['normalization']['proposals'] as $proposal ) {
                            ++$row['proposed'];
                            if ( 'applied' === $proposal['status'] ) {
                                ++$row['applied'];
                            } else {
                                ++$row['pending'];
                            }
                            if ( 'error' === $proposal['status'] ) {
                                ++$row['failures'];
                            }
                        }
                    }
                    if ( null !== $approved ) {
                        $selected_count = array_sum( array_map( 'count', $approved ) );
                        $row['approved_count'] = $selected_count;
                        if ( $row['applied'] < $selected_count ) {
                            $row['pending'] = max( $row['pending'], $selected_count - $row['applied'] );
                        }
                    }
                    $row['status'] = $row['failures'] ? 'partial_error' : ( $row['pending'] ? 'pending' : 'processed' );
                }
            } catch ( Throwable $exception ) {
                $row['status'] = 'error';
                $row['reason'] = 'local_processing_failed';
                $row['error_code'] = $exception instanceof RuntimeException ? sanitize_key( $exception->getMessage() ) : 'unexpected_exception';
                ++$row['failures'];
            }
        }
        if ( $combined && isset( $row['audit']['before'] ) && 'interrupted_review' !== $row['status'] ) {
            if ( ! empty( $row['applied'] ) || ! empty( $row['failures'] ) ) {
                $checked = self::audit_product( $id );
                $row['audit']['after'] = $checked;
                $row['audit']['verification'] = 'inspected' === $checked['status'] ? 'checked' : 'unavailable';
                $row['audit']['findings_after'] = 'inspected' === $checked['status'] ? count( $checked['findings'] ) : null;
                if ( 'unavailable' === $row['audit']['verification'] ) {
                    ++$row['failures'];
                    $row['status'] = 'partial_error';
                } else {
                    $after_reason = self::audit_block_reason( $checked );
                    if ( '' !== $after_reason ) {
                        $row['audit']['postcheck_reason'] = $after_reason;
                        ++$row['pending'];
                        $row['status'] = $row['failures'] ? 'partial_error' : 'pending';
                    }
                }
            } else {
                // A zero-write outcome needs no duplicate audit. The record
                // is a point-in-time product diagnosis, not a catalogue-wide
                // final snapshot of shared concepts.
                $row['audit']['verification'] = 'not_modified';
                $row['audit']['findings_after'] = $row['audit']['findings_before'];
            }
        }
        $row['elapsed_seconds'] = round( microtime( true ) - $started_at, 4 );
        $encoded = wp_json_encode( $row, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
        $saved = false === $encoded ? false : $wpdb->update( $table, array( 'payload' => $encoded ),
            array( 'run_id' => $run, 'product_id' => $id ), array( '%s' ), array( '%s', '%d' ) );
        // Return the same canonical representation that a resumed worker
        // reads from the durable log, including numeric types.
        return false === $saved ? new WP_Error( 'tcv_local_log_error', __( 'No se pudo cerrar el registro. Revisar antes de reanudar.', 'taxocommerce-vocabulary-pro' ) ) : json_decode( $encoded, true );
    }

    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

    /** Full scope explicitly discards any previous filtered selection. */
    public static function scope_filters( $scope, $search, $category, $rows ) {
        $full = 'full' === $scope;
        return array(
            'mode' => $full ? 'full' : 'filtered',
            'search' => $full ? '' : (string) $search,
            'category_id' => $full ? 0 : absint( $category ),
            'rows' => $full ? 0 : min( 250, max( 1, absint( $rows ) ) ),
        );
    }

    /** Same explicit search and category scope as the completed Auditor run. */
    public static function filtered_ids( $filters ) {
        $search = (string) ( $filters['search'] ?? '' );
        $args = array( 'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids',
            'posts_per_page' => min( 250, max( 1, absint( $filters['rows'] ?? 10 ) ) ),
            'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true );
        if ( '' !== $search ) {
            if ( ctype_digit( $search ) ) {
                $args['p'] = absint( $search );
            } else {
                $args['s'] = $search;
            }
        }
        if ( ! empty( $filters['category_id'] ) ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Explicit bounded product category filter.
            $args['tax_query'] = array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( absint( $filters['category_id'] ) ) ) );
        }
        $query = new WP_Query( $args );
        $ids = array_values( array_unique( array_map( 'absint', (array) $query->posts ) ) );
        sort( $ids, SORT_NUMERIC );
        return $ids;
    }

    public static function save_job( $job ) {
        if ( ! empty( $job['local_actions'] ) ) {
            if ( empty( $job['approved_audit_run'] ) && 'completed' === ( $job['status'] ?? '' ) && 'audit_improve' === ( $job['workflow'] ?? '' ) &&
                class_exists( '\TaxoCommerce\Auditor\Runner', false ) ) {
                try {
                    $job['report_published'] = \TaxoCommerce\Auditor\Runner::publish_combined( $job );
                } catch ( Throwable $exception ) {
                    $job['report_published'] = false;
                }
            }
            // Keep the bounded accumulator only in the active worker option, not in every history record or export.
            unset( $job['combined_report_state'] );
            update_option( self::LAST, $job, false );
            $history = (array) get_option( self::HISTORY, array() );
            unset( $history[ $job['id'] ] );
            $history = array( $job['id'] => $job ) + $history;
            update_option( self::HISTORY, array_slice( $history, 0, 20, true ), false );
        }
    }

    /** Read indexed durable log rows in bounded pages; no product inspection or writes. */
    public static function log_rows( $run ) {
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        $cursor = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read immutable audit log by indexed run/cursor, in bounded pages.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,payload FROM %i WHERE run_id=%s AND id>%d ORDER BY id LIMIT 100', $table, $run, $cursor ), ARRAY_A );
            if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
                throw new RuntimeException( 'audit_log_unavailable' );
            }
            foreach ( $rows as $record ) {
                $cursor = absint( $record['id'] );
                $row = json_decode( (string) $record['payload'], true );
                if ( ! is_array( $row ) || empty( $row['product_id'] ) || 'processing' === ( $row['status'] ?? '' ) ) {
                    throw new RuntimeException( 'audit_log_incomplete' );
                }
                yield $row;
            }
        } while ( count( $rows ) === 100 );
    }

    public static function rebuild_report() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_enrichment_rebuild_report' );
        $last = get_option( self::LAST, array() );
        $active = TCV_Classifier_Batch::status();
        $run = isset( $_POST['run'] ) && is_string( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
        $ok = false;
        if ( $run && $run === ( $last['id'] ?? '' ) && ! self::improvement_busy() && class_exists( '\TaxoCommerce\Auditor\Runner', false ) &&
            ! \TaxoCommerce\Auditor\Runner::product_audit_busy() ) {
            try {
                $job = ( $last['id'] ?? '' ) === ( $active['id'] ?? '' ) ? $active : $last;
                $ok = \TaxoCommerce\Auditor\Runner::publish_combined( $job );
            } catch ( Throwable $exception ) {
                $ok = false;
            }
        }
        if ( ! $ok ) {
            wp_die( esc_html__( 'No se pudo reconstruir el informe. Ejecuta un nuevo bloque de auditoría.', 'taxocommerce-vocabulary-pro' ), '', array( 'response' => 409 ) );
        }
        wp_safe_redirect( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products' ) );
        exit;
    }

    /**
     * A plan row is executable only when the local provider supplied evidence.
     * The POST recomputes live evidence and never trusts proposed data values.
     */
    public static function proposal_key( $product_id, $action, $proposal ) {
        // JSONL may represent an integral float as an integer. The exact
        // value is unchanged; do not make spool round-trips invalidate it.
        $json = wp_json_encode( array( 'exact_local_v1', absint( $product_id ), $action, $proposal ), JSON_UNESCAPED_UNICODE );
        return is_string( $json ) ? hash( 'sha256', $json ) : '';
    }

    public static function approval_entries( $findings ) {
        $entries = array();
        foreach ( (array) $findings as $row ) {
            $local = $row['local_enrichment'] ?? array();
            $id = absint( $row['entity_id'] ?? 0 );
            $action = $local['action'] ?? '';
            if ( ! $id || 'product' !== ( $row['entity_type'] ?? '' ) || 'exact_local_v1' !== ( $local['approval_policy'] ?? '' ) ||
                'local_available' !== ( $local['state'] ?? '' ) || ! in_array( $action, self::actions( 'all' ), true ) ) {
                continue;
            }
            foreach ( (array) ( $local['proposals'] ?? array() ) as $proposal ) {
                if ( true !== ( $proposal['approval_eligible'] ?? false ) ) {
                    continue;
                }
                $key = self::proposal_key( $id, $action, $proposal );
                if ( '' !== $key ) {
                    $entries[ $key ] = array( 'product_id' => $id, 'action' => $action, 'proposal' => $proposal, 'title' => $row['title'] ?? '', 'recommendation' => $row['recommendation'] ?? '' );
                }
            }
        }
        return $entries;
    }

    public static function approval_matches( $id, $approved, $findings ) {
        if ( ! $approved ) {
            return false;
        }
        $entries = self::approval_entries( $findings );
        foreach ( $approved as $action => $keys ) {
            if ( ! $keys ) {
                return false;
            }
            foreach ( $keys as $key => $selected ) {
                if ( true !== $selected || ! isset( $entries[ $key ] ) || absint( $id ) !== $entries[ $key ]['product_id'] || $action !== $entries[ $key ]['action'] ) {
                    return false;
                }
            }
        }
        return true;
    }

    /** A bounded window of the persisted group, in stable spool order. */
    public static function approval_window( $report, $group = '', $offset = 0 ) {
        if ( 'all' === $group ) {
            // Global approval must cover the entire persisted report, never a
            // truncated sample or the first 200 candidates of a rule.
            if ( 0 !== $offset || empty( $report['completed_gmt'] ) || empty( $report['source_run_id'] ) || ! isset( $report['finding_count'] ) ) {
                return array( 'entries' => array(), 'more' => false, 'complete' => false );
            }
            $entries = array();
            $count = 0;
            try {
                foreach ( \TaxoCommerce\Auditor\Export_Store::report_rows( $report ) as $row ) {
                    ++$count;
                    $entries += self::approval_entries( array( $row ) );
                }
            } catch ( Throwable $exception ) {
                return array( 'entries' => array(), 'more' => false, 'complete' => false );
            }
            $complete = $count === absint( $report['finding_count'] );
            return array( 'entries' => $complete ? $entries : array(), 'more' => false, 'complete' => $complete );
        }
        if ( '' === $group ) {
            return array( 'entries' => array_slice( self::approval_entries( $report['findings_sample'] ?? array() ), 0, 200, true ), 'more' => false );
        }
        $entries = array();
        $seen = array();
        $more = false;
        try {
            foreach ( \TaxoCommerce\Auditor\Export_Store::report_rows( $report ) as $row ) {
                if ( $group !== ( $row['code'] ?? '' ) ) {
                    continue;
                }
                foreach ( self::approval_entries( array( $row ) ) as $key => $entry ) {
                    if ( isset( $seen[ $key ] ) ) {
                        continue;
                    }
                    $seen[ $key ] = true;
                    if ( count( $seen ) <= $offset ) {
                        continue;
                    }
                    if ( count( $entries ) >= 200 ) {
                        $more = true;
                        continue;
                    }
                    $entries[ $key ] = $entry;
                }
            }
        } catch ( Throwable $exception ) {
            return array( 'entries' => array(), 'more' => false );
        }
        return array( 'entries' => $entries, 'more' => $more );
    }

    /** Stream unique evidence rows; do not keep all proposal payloads in PHP memory. */
    private static function global_approval_rows( $report ) {
        if ( empty( $report['completed_gmt'] ) || empty( $report['source_run_id'] ) || ! isset( $report['finding_count'] ) ) {
            throw new RuntimeException( 'incomplete_audit' );
        }
        $count = 0;
        $seen = array();
        foreach ( \TaxoCommerce\Auditor\Export_Store::report_rows( $report ) as $row ) {
            ++$count;
            foreach ( self::approval_entries( array( $row ) ) as $key => $entry ) {
                if ( ! isset( $seen[ $key ] ) ) {
                    $seen[ $key ] = true;
                    yield $key => $entry;
                }
            }
        }
        if ( $count !== absint( $report['finding_count'] ) ) {
            throw new RuntimeException( 'incomplete_audit' );
        }
    }

    private static function global_manifest( $report, $authorize = false ) {
        $keys = array();
        $checked = array();
        try {
            foreach ( self::global_approval_rows( $report ) as $key => $entry ) {
                $id = $entry['product_id'];
                if ( $authorize && ! isset( $checked[ $id ] ) ) {
                    if ( ! current_user_can( 'edit_post', $id ) ) {
                        return array( 'run' => '', 'count' => 0 );
                    }
                    $checked[ $id ] = true;
                }
                $keys[ $key ] = true;
            }
        } catch ( Throwable $exception ) {
            return array( 'run' => '', 'count' => 0 );
        }
        return array( 'run' => self::approval_run( $report, 'all', 0, $keys ), 'count' => count( $keys ) );
    }

    public static function approval_run( $report, $group = '', $offset = 0, $entries = null ) {
        if ( empty( $report['completed_gmt'] ) ) {
            return '';
        }
        $entries = null === $entries ? self::approval_window( $report, $group, $offset )['entries'] : $entries;
        return hash( 'sha256', (string) wp_json_encode( array( $report['completed_gmt'], $report['source_run_id'] ?? '', $report['full_findings_file'] ?? '', $report['processed'] ?? 0, $group, $offset, array_keys( $entries ) ) ) );
    }

    /** Resolve only the exact displayed subset from the latest persisted run. */
    public static function approval_selection( $report, $run, $keys, $group = '', $offset = 0, $all = false ) {
        if ( 'all' === $group ) {
            if ( ! $all || 0 !== $offset || '' === $run ) {
                return array();
            }
            $selected = array();
            $keys = array();
            try {
                foreach ( self::global_approval_rows( $report ) as $key => $entry ) {
                    $id = $entry['product_id'];
                    if ( ! isset( $selected[ $id ] ) && ! current_user_can( 'edit_post', $id ) ) {
                        return array();
                    }
                    $selected[ $id ][ $entry['action'] ][ $key ] = true;
                    $keys[ $key ] = true;
                }
            } catch ( Throwable $exception ) {
                return array();
            }
            return hash_equals( self::approval_run( $report, 'all', 0, $keys ), $run ) ? $selected : array();
        }
        $entries = self::approval_window( $report, $group, $offset )['entries'];
        if ( $all ) {
            $keys = array_keys( $entries );
        }
        if ( '' === $run || ! hash_equals( self::approval_run( $report, $group, $offset, $entries ), $run ) || ! $keys || ( 'all' !== $group && count( $keys ) > 200 ) || ( 'all' === $group && ( ! $all || 0 !== $offset ) ) ) {
            return array();
        }
        $selected = array();
        foreach ( $keys as $key ) {
            if ( ! is_string( $key ) || ! isset( $entries[ $key ] ) ) {
                return array();
            }
            $entry = $entries[ $key ];
            $id = $entry['product_id'];
            if ( ! current_user_can( 'edit_post', $id ) ) {
                return array();
            }
            $selected[ $id ][ $entry['action'] ][ $key ] = true;
        }
        return $selected;
    }

    /** One approval for the entire current report; no per-rule forms. */
    public static function render_local_approval( $report, $only = null, $group = '', $offset = 0, $blockers = '' ) {
        if ( ! current_user_can( 'manage_options' ) || null !== $only ) {
            return;
        }
        $manifest = self::global_manifest( $report );
        $run = $manifest['run'];
        $count = $manifest['count'];
        if ( '' === $run ) {
            echo '<p>' . esc_html__( 'No hay informe completo que exportar.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            if ( $blockers ) {
                echo '<a class="button" href="' . esc_url( $blockers ) . '">' . esc_html__( 'JSON de bloqueos', 'taxocommerce-vocabulary-pro' ) . '</a>';
            }
            return;
        }
        $job = TCV_Classifier_Batch::status();
        $busy = in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) || ( class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::approval_busy() );
        $audit_level = class_exists( '\\TaxoCommerce\\Auditor\\Workload', false ) ? \TaxoCommerce\Auditor\Workload::speed( 'products' ) : ( $job['level'] ?? 2 );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tcv_classifier_job', '_wpnonce', false );
        $fields = array( 'action' => 'tcv_classifier_job', 'return_to' => 'auditor_dashboard', 'local_approval_run' => $run, 'local_approval_group' => 'all', 'local_approval_offset' => 0, 'local_scope' => 'filtered', 'local_action' => 'all', 'local_rows' => '250' );
        foreach ( $fields as $key => $value ) {
            echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
        }
        echo '<button class="button" name="operation" value="export_local_proposals" type="submit" formnovalidate>' . esc_html__( 'JSON de propuestas de soluciones', 'taxocommerce-vocabulary-pro' ) . ' (' . esc_html( (string) $count ) . ')</button> ';
        if ( $blockers ) {
            echo '<a class="button" href="' . esc_url( $blockers ) . '">' . esc_html__( 'JSON de bloqueos', 'taxocommerce-vocabulary-pro' ) . '</a>';
        }
        if ( ! $count ) {
            echo '</form>';
            return;
        }
        echo '<p><label><input type="checkbox" name="local_confirm" value="1" required ' . disabled( $busy, true, false ) . '> ' . esc_html__( 'He revisado las correcciones y autorizo su aplicación al inventario.', 'taxocommerce-vocabulary-pro' ) . '</label></p>';
        echo '<p><label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select name="cpu_level"' . disabled( $busy, true, false ) . '>';
        for ( $level = 1; $level <= 5; ++$level ) {
            echo '<option value="' . esc_attr( $level ) . '"' . selected( $audit_level, $level, false ) . '>' . esc_html( $level ) . '</option>';
        }
        echo '</select></label> <button class="button button-primary" name="operation" value="start_local_approved" type="submit" ' . disabled( $busy, true, false ) . '>' . esc_html__( 'Aprobar y aplicar todas las propuestas pendientes', 'taxocommerce-vocabulary-pro' ) . ' (' . esc_html( (string) $count ) . ')</button></p></form>';
    }

    /** Download the exact candidate set shown in the global confirmation. */
    public static function export_local_proposals( $report, $run ) {
        $manifest = self::global_manifest( $report, true );
        if ( '' === $manifest['run'] || '' === $run || ! hash_equals( $manifest['run'], $run ) ) {
            return false;
        }
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-auditor-local-proposals.json"' );
        $meta = array( 'schema' => 'taxocommerce_auditor_local_proposals_v1', 'source_run_id' => $report['source_run_id'], 'completed_gmt' => $report['completed_gmt'], 'filters' => $report['filters'] ?? array(), 'approval_run' => $run, 'count' => $manifest['count'] );
        $encoded = wp_json_encode( $meta, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
        if ( ! is_string( $encoded ) ) {
            return false;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
        echo substr( $encoded, 0, -1 ) . ',"proposals":{';
        $keys = array();
        $complete = true;
        try {
            foreach ( self::global_approval_rows( $report ) as $key => $entry ) {
                $json = wp_json_encode( $entry, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
                if ( ! is_string( $json ) ) {
                    $complete = false;
                    break;
                }
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
                echo ( $keys ? ',' : '' ) . wp_json_encode( $key ) . ':' . $json;
                $keys[ $key ] = true;
            }
        } catch ( Throwable $exception ) {
            $complete = false;
        }
        $complete = $complete && hash_equals( $run, self::approval_run( $report, 'all', 0, $keys ) );
        echo '},"export_complete":' . ( $complete ? 'true' : 'false' ) . '}';
        return true;
    }

    public static function render_plan_action( $row, $report ) {
        if ( ! current_user_can( 'manage_options' ) || 'product' !== ( $row['entity_type'] ?? '' ) ) {
            return;
        }
        $local = $row['local_enrichment'] ?? array();
        if ( 'vocabulary' === ( $local['provider'] ?? '' ) && 'needs_evidence' === ( $local['state'] ?? '' ) ) {
            echo '<p><small>' . esc_html__( 'Pendiente de evidencia adicional; no se ha consultado IA.', 'taxocommerce-vocabulary-pro' ) . '</small></p>';
        }
    }

    /** Independent launcher: previous audit filters are editable defaults. */
    public static function unified_controls( $available = false ) {
        return $available || ( has_filter( 'taxocommerce_auditor_start_product_audit' ) &&
            has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' ) );
    }

    public static function render_dashboard( $state, $report, $audit_busy = false, $audit_speed = 2 ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $filters = (array) ( $state['filters'] ?? ( $report['filters'] ?? array() ) );
        if ( self::unified_controls() ) {
            $last = get_option( self::LAST, array() );
            // Pre-fill the latest actual selection, not an older audit's filters.
            if ( ! $audit_busy && ! empty( $last['filters'] ) &&
                strcmp( (string) ( $last['started_at'] ?? '' ), (string) ( $state['started_gmt'] ?? $report['started_gmt'] ?? '' ) ) > 0 ) {
                $filters = (array) $last['filters'];
                $audit_speed = absint( $last['level'] ?? $audit_speed );
            }
        }
        echo '<div class="taxocommerce-auditor-improvement" id="tcv-local-dashboard">';
        if ( self::unified_controls() && class_exists( 'TCV_Pro_Product_Queue', false ) ) {
            self::render_compact_products( $filters, $audit_busy, $audit_speed );
        } else {
            self::render( $filters, true, $audit_busy, $audit_speed );
        }
        echo '</div>';
    }

    /** The product dashboard has one read-only launcher and one shared CPU selector. */
    private static function render_compact_products( $filters, $audit_busy, $audit_speed ) {
        $job = TCV_Classifier_Batch::status();
        $busy = in_array( $job['status'] ?? '', array( 'running', 'paused' ), true );
        $plan = TCV_Pro_Product_Queue::settings( $filters['plan'] ?? array() );
        $category = absint( $filters['category_id'] ?? 0 );
        $search = (string) ( $filters['search'] ?? '' );
        $level = min( 5, max( 1, absint( $audit_speed ) ) );
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="tcv-panel">';
        wp_nonce_field( 'tcv_classifier_job' );
        echo '<input type="hidden" name="action" value="tcv_classifier_job"><input type="hidden" name="return_to" value="auditor_dashboard">';
        // Bind cancellation to the job displayed, never to a later run.
        echo '<input type="hidden" name="expected_run" value="' . esc_attr( (string) ( $job['id'] ?? '' ) ) . '">';
        echo '<p><label>' . esc_html__( 'Producto o ID', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_search" type="text" value="' . esc_attr( $search ) . '"></label> ';
        $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>name', 'orderby' => 'name', 'order' => 'ASC' ) );
        echo '<label>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' ) . ' ';
        if ( ! is_wp_error( $categories ) && is_array( $categories ) ) {
            echo '<select name="local_category"><option value="0">' . esc_html__( 'Todas', 'taxocommerce-vocabulary-pro' ) . '</option>';
            if ( $category && ! isset( $categories[ $category ] ) ) {
                echo '<option value="' . esc_attr( (string) $category ) . '" selected="selected">' . esc_html( '#' . $category ) . '</option>';
            }
            foreach ( $categories as $term_id => $name ) {
                echo '<option value="' . esc_attr( (string) absint( $term_id ) ) . '"' . selected( $category, absint( $term_id ), false ) . '>' . esc_html( (string) $name ) . '</option>';
            }
            echo '</select>';
        } else {
            echo '<input type="number" min="0" name="local_category" value="' . esc_attr( (string) $category ) . '">';
        }
        echo '</label></p><p><label>' . esc_html__( 'Orden de procesamiento', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_order">';
        $orders = array( 'quality_asc' => __( 'Calidad: de menor a mayor', 'taxocommerce-vocabulary-pro' ), 'quality_desc' => __( 'Calidad: de mayor a menor', 'taxocommerce-vocabulary-pro' ), 'modified_desc' => __( 'Última modificación: más recientes', 'taxocommerce-vocabulary-pro' ), 'modified_asc' => __( 'Última modificación: más antiguos', 'taxocommerce-vocabulary-pro' ), 'audit_asc' => __( 'Último análisis: más antiguos primero', 'taxocommerce-vocabulary-pro' ), 'never' => __( 'Nunca analizados', 'taxocommerce-vocabulary-pro' ), 'id' => __( 'ID ascendente', 'taxocommerce-vocabulary-pro' ) );
        foreach ( $orders as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '"' . selected( $plan['order'], $key, false ) . '>' . esc_html( $label ) . '</option>';
        }
        echo '</select></label> <label>' . esc_html__( 'Ámbito', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_continuity">';
        echo '<option value="continuous" selected="selected">' . esc_html__( 'Todos los productos de la selección', 'taxocommerce-vocabulary-pro' ) . '</option>';
        echo '<option value="single">' . esc_html__( 'Procesar un único bloque', 'taxocommerce-vocabulary-pro' ) . '</option></select></label> ';
        echo '<label>' . esc_html__( 'Productos por bloque de trabajo', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_block" type="number" min="1" max="250" value="' . esc_attr( (string) $plan['block'] ) . '"></label></p>';
        echo '<p><label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select name="cpu_level">';
        for ( $i = 1; $i <= 5; ++$i ) {
            echo '<option value="' . esc_attr( $i ) . '"' . selected( $level, $i, false ) . '>' . esc_html( $i ) . '</option>';
        }
        echo '</select></label> <label><input type="checkbox" name="local_reset" value="1" checked="checked"> ' . esc_html__( 'Reiniciar ciclo de selección', 'taxocommerce-vocabulary-pro' ) . '</label></p>';
        echo '<p><button type="submit" class="button button-primary" name="operation" value="start_audit" ' . disabled( $audit_busy || $busy, true, false ) . '>' . esc_html__( 'Mejorar contenido', 'taxocommerce-vocabulary-pro' ) . '</button>';
        if ( $audit_busy ) {
            echo ' <button class="button" name="operation" value="audit_speed">' . esc_html__( 'Guardar velocidad de auditoría', 'taxocommerce-vocabulary-pro' ) . '</button>';
        }
        $status = $job['status'] ?? '';
        if ( ! empty( $job['local_actions'] ) && in_array( $status, array( 'running', 'paused', 'error' ), true ) ) {
            $controls = 'running' === $status ? array( 'step' => __( 'Procesar siguiente bloque', 'taxocommerce-vocabulary-pro' ), 'pause' => __( 'Pausar', 'taxocommerce-vocabulary-pro' ) ) : array( 'resume' => __( 'Reanudar', 'taxocommerce-vocabulary-pro' ) );
            $controls['speed'] = __( 'Guardar velocidad de mejora', 'taxocommerce-vocabulary-pro' );
            $controls['cancel'] = __( 'Cancelar', 'taxocommerce-vocabulary-pro' );
            foreach ( $controls as $key => $label ) {
                echo ' <button type="submit" class="button" name="operation" value="' . esc_attr( $key ) . '"' . ( 'cancel' === $key ? ' formnovalidate' : '' ) . '>' . esc_html( $label ) . '</button>';
            }
        } elseif ( $busy ) {
            // A shared classifier run can block the launcher even when the
            // read-only Auditor has completed. Offer its existing safe stop.
            echo ' <button type="submit" class="button" name="operation" value="cancel" formnovalidate>' . esc_html__( 'Cancelar', 'taxocommerce-vocabulary-pro' ) . '</button>';
            echo ' <a href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) ) . '">' . esc_html__( 'Clasificador', 'taxocommerce-vocabulary-pro' ) . '</a>';
        }
        echo '</p>';
        if ( $busy || ( ! empty( $job['local_actions'] ) && 'error' === $status ) ) {
            echo '<p role="status">' . esc_html( ( empty( $job['local_actions'] ) ? __( 'Clasificador', 'taxocommerce-vocabulary-pro' ) : __( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) ) . ': ' . (string) $status . ' · ' . absint( $job['processed'] ?? 0 ) . '/' . absint( $job['total'] ?? 0 ) ) . '</p>';
        }
        echo '</form>';
    }

    public static function render( $filters = array(), $dashboard = false, $audit_busy = false, $audit_speed = 2 ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $job = TCV_Classifier_Batch::status();
        $last = get_option( self::LAST, array() );
        $search = (string) ( $filters['search'] ?? '' );
        $category = absint( $filters['category_id'] ?? 0 );
        $rows = min( 250, max( 1, absint( $filters['rows'] ?? 10 ) ?: 25 ) );
        $busy = in_array( $job['status'] ?? '', array( 'running', 'paused' ), true );
        $classifier_review = class_exists( 'TCV_Pro_Classifier_Run', false ) && TCV_Pro_Classifier_Run::is_review( $job );
        $level = min( 5, max( 1, absint( $job['level'] ?? $audit_speed ) ) );
        $combined = $dashboard && has_filter( 'taxocommerce_auditor_inspect_product_for_enrichment' );
        $unified = $combined && self::unified_controls();
        $planned = $unified && class_exists( 'TCV_Pro_Product_Queue', false );
        $plan = $planned ? TCV_Pro_Product_Queue::settings( $filters['plan'] ?? array( 'block' => 50, 'continuity' => 'single' ) ) : array();
        if ( $unified && ! $busy ) {
            $level = min( 5, max( 1, absint( $audit_speed ) ) );
        }
        $launch_label = $combined ? __( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) : __( 'Mejorar productos', 'taxocommerce-vocabulary-pro' );
        echo '<div class="tcv-panel"><h3>' . esc_html( $unified ? __( 'Selección de productos', 'taxocommerce-vocabulary-pro' ) : ( $dashboard ? $launch_label : __( 'Enriquecimiento local', 'taxocommerce-vocabulary-pro' ) ) ) . '</h3>';
        if ( $dashboard && $audit_busy ) {
            echo '<p class="description">' . esc_html__( 'La auditoría de solo lectura está activa. Puede continuar mientras se ejecutan las mejoras; su informe representa lo leído en cada momento.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( $busy && $classifier_review ) {
            echo '<p>' . esc_html__( 'Clasificación en curso. Gestiona este recorrido desde Clasificador.', 'taxocommerce-vocabulary-pro' ) . ' <a href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) ) . '">' . esc_html__( 'Clasificador', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
        } elseif ( $busy && empty( $job['local_actions'] ) ) {
            echo '<p><strong>' . esc_html__( 'Clasificación anterior:', 'taxocommerce-vocabulary-pro' ) . '</strong> ' .
                esc_html( (string) ( $job['status'] ?? '' ) . ' · ' . absint( $job['processed'] ?? 0 ) . '/' . absint( $job['total'] ?? 0 ) ) . '</p>';
            echo '<p class="description">' . esc_html__( 'Cancela el recorrido anterior para iniciar una auditoría y mejora. Se conservan sus datos y resultados.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( $unified && ! $planned ) {
            echo '<p>' . esc_html__( 'Selecciona los productos y la velocidad una sola vez. Solo auditar no modifica datos; Auditar y mejorar aplica únicamente cambios locales seguros y verifica los resultados. No se utiliza IA.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        } elseif ( ! $unified ) {
            echo '<p>' . esc_html__( 'Acciones sin IA: clasificar, extraer atributos y ampliar relaciones canónicas. Sin evidencia suficiente, queda pendiente; no se inventan valores.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
        wp_nonce_field( 'tcv_classifier_job' );
        echo '<input type="hidden" name="action" value="tcv_classifier_job"><input type="hidden" name="return_to" value="' . esc_attr( $dashboard ? 'auditor_dashboard' : 'vocabulary' ) . '">';
        if ( $combined ) {
            echo '<input type="hidden" name="local_workflow" value="audit_improve">';
            if ( ! $unified ) {
                echo '<p class="description">' . esc_html__( 'Un único recorrido: auditoría de cada producto, mejoras seguras y nueva comprobación si hay cambios. Se bloquean las modificaciones ante incidencias graves o fuentes no disponibles. Las comprobaciones globales de duplicidad siguen en la auditoría de solo lectura.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            }
        }
        if ( $dashboard ) {
            echo '<div class="tcv-scope-fields">';
            if ( ! $planned ) {
                echo '<label>' . esc_html__( 'Ámbito', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_scope">';
                $full_scope = $unified && 'full' === ( $filters['mode'] ?? '' );
                echo '<option value="filtered"' . selected( $full_scope, false, false ) . '>' . esc_html__( 'Selección de productos', 'taxocommerce-vocabulary-pro' ) . '</option>';
                echo '<option value="full"' . selected( $full_scope, true, false ) . '>' . esc_html__( 'Todos los productos publicados', 'taxocommerce-vocabulary-pro' ) . '</option></select></label>';
            }
            echo '<label>' . esc_html__( 'Producto o ID', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_search" type="text" value="' . esc_attr( $search ) . '"></label>';
            $categories = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'fields' => 'id=>name', 'orderby' => 'name', 'order' => 'ASC' ) );
            echo '<label>' . esc_html__( 'Categoría', 'taxocommerce-vocabulary-pro' );
            if ( ! is_wp_error( $categories ) && is_array( $categories ) ) {
                echo ' <select name="local_category"><option value="0">' . esc_html__( 'Todas', 'taxocommerce-vocabulary-pro' ) . '</option>';
                if ( $category && ! isset( $categories[ $category ] ) ) {
                    echo '<option value="' . esc_attr( (string) $category ) . '" selected="selected">' . esc_html( '#' . $category ) . '</option>';
                }
                foreach ( $categories as $term_id => $name ) {
                    echo '<option value="' . esc_attr( (string) absint( $term_id ) ) . '"' . selected( $category, absint( $term_id ), false ) . '>' . esc_html( (string) $name ) . '</option>';
                }
                echo '</select>';
            } else {
                echo ' <input type="number" min="0" name="local_category" value="' . esc_attr( (string) $category ) . '">';
            }
            echo '</label>';
            if ( $planned ) {
                echo '<label>' . esc_html__( 'Productos por bloque de trabajo', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_block" type="number" min="1" max="250" value="' . esc_attr( (string) $plan['block'] ) . '"></label></div>';
                echo '<p><label>' . esc_html__( 'Orden de procesamiento', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_order">';
                $orders = array(
                    'quality_asc' => __( 'Calidad: de menor a mayor', 'taxocommerce-vocabulary-pro' ),
                    'quality_desc' => __( 'Calidad: de mayor a menor', 'taxocommerce-vocabulary-pro' ),
                    'modified_desc' => __( 'Última modificación: más recientes', 'taxocommerce-vocabulary-pro' ),
                    'modified_asc' => __( 'Última modificación: más antiguos', 'taxocommerce-vocabulary-pro' ),
                    'audit_asc' => __( 'Último análisis: más antiguos primero', 'taxocommerce-vocabulary-pro' ),
                    'never' => __( 'Nunca analizados', 'taxocommerce-vocabulary-pro' ),
                    'id' => __( 'ID ascendente', 'taxocommerce-vocabulary-pro' ),
                );
                foreach ( $orders as $key => $label ) {
                    echo '<option value="' . esc_attr( $key ) . '"' . selected( $plan['order'], $key, false ) . '>' . esc_html( $label ) . '</option>';
                }
                echo '</select></label></p>';
                echo '<p><button type="submit" class="button button-primary" name="operation" value="start_audit" ' . disabled( $audit_busy && $busy, true, false ) . '>' . esc_html__( 'Auditar', 'taxocommerce-vocabulary-pro' ) . '</button></p>';
                if ( 'continuous' === $plan['continuity'] ) {
                    echo '<p class="description">' . esc_html__( 'Procesar todos los bloques hasta finalizar', 'taxocommerce-vocabulary-pro' ) . '</p>';
                }
                echo '<details class="tcv-audit-advanced"' . ( $busy || $audit_busy ? ' open' : '' ) . '><summary>' . esc_html__( 'Configuración avanzada', 'taxocommerce-vocabulary-pro' ) . '</summary>';
                echo '<p><label>' . esc_html__( 'Modo', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_run_mode">';
                echo '<option value="audit" selected="selected">' . esc_html__( 'Solo auditar', 'taxocommerce-vocabulary-pro' ) . '</option>';
                echo '<option value="improve"' . disabled( $busy, true, false ) . '>' . esc_html__( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) . '</option></select></label></p>';
                echo '<p><label>' . esc_html__( 'Continuidad del procesamiento', 'taxocommerce-vocabulary-pro' ) . ' <select name="local_continuity">';
                echo '<option value="single"' . selected( $plan['continuity'], 'single', false ) . '>' . esc_html__( 'Procesar un único bloque', 'taxocommerce-vocabulary-pro' ) . '</option>';
                echo '<option value="continuous"' . selected( $plan['continuity'], 'continuous', false ) . '>' . esc_html__( 'Procesar todos los bloques hasta finalizar', 'taxocommerce-vocabulary-pro' ) . '</option></select></label></p>';
                echo '<p><label><input type="checkbox" name="local_reset" value="1"> ' . esc_html__( 'Reiniciar ciclo de selección', 'taxocommerce-vocabulary-pro' ) . '</label></p>';
                echo '<p class="description">' . esc_html__( 'Selecciona los productos y la velocidad una sola vez. Solo auditar no modifica datos; Auditar y mejorar aplica únicamente cambios locales seguros y verifica los resultados. No se utiliza IA.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                echo '<p class="description">' . esc_html__( 'Calidad usa la última puntuación local de Auditor; los productos sin puntuación quedan al final. Último análisis prioriza los nunca analizados; Nunca analizados los selecciona exclusivamente.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                foreach ( array( 'audit' => __( 'Ciclo de solo auditoría', 'taxocommerce-vocabulary-pro' ), 'improve' => __( 'Ciclo de auditoría y mejora', 'taxocommerce-vocabulary-pro' ) ) as $kind => $label ) {
                    $progress = TCV_Pro_Product_Queue::progress( $kind );
                    if ( $progress ) {
                        echo '<p><strong>' . esc_html( $label ) . ':</strong> ' . esc_html( (string) $progress['processed'] . ' / ' . (string) $progress['total'] ) . '</p>';
                    }
                }
            } else {
                echo '<label>' . esc_html__( 'Máximo de la selección', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_rows" type="number" min="1" max="250" value="' . esc_attr( (string) $rows ) . '"></label></div>';
                echo '<p class="description">' . esc_html__( 'Al elegir todos los productos se ignoran los filtros y el máximo de la selección.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            }
        } else {
            echo '<label>' . esc_html__( 'Producto o ID', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_search" type="text"></label> ';
            echo '<label>' . esc_html__( 'Máximo', 'taxocommerce-vocabulary-pro' ) . ' <input name="local_rows" type="number" min="1" max="250" value="10"></label> ';
            echo '<label><input name="local_scope" type="checkbox" value="full"> ' . esc_html__( 'Catálogo completo', 'taxocommerce-vocabulary-pro' ) . '</label> ';
        }
        echo '<p><label>' . esc_html( $unified ? __( 'Acciones de mejora (solo al mejorar)', 'taxocommerce-vocabulary-pro' ) : __( 'Acción', 'taxocommerce-vocabulary-pro' ) ) . ' <select name="local_action">';
        foreach ( array( 'all' => __( 'Todas las acciones locales', 'taxocommerce-vocabulary-pro' ), 'classification' => __( 'Completar clasificación semántica', 'taxocommerce-vocabulary-pro' ), 'attributes' => __( 'Completar atributos técnicos', 'taxocommerce-vocabulary-pro' ), 'relations' => __( 'Enriquecer relaciones sustantivo-verbo y sinónimos', 'taxocommerce-vocabulary-pro' ), 'normalization' => __( 'Revisar normalización de unidades', 'taxocommerce-vocabulary-pro' ) ) as $key => $label ) {
            echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
        }
        echo '</select></label> <label>' . esc_html__( 'Velocidad', 'taxocommerce-vocabulary-pro' ) . ' <select name="cpu_level">';
        for ( $i = 1; $i <= 5; ++$i ) {
            echo '<option value="' . esc_attr( $i ) . '" ' . selected( $level, $i, false ) . '>' . esc_html( $i ) . '</option>';
        }
        echo '</select></label></p><p><label><input type="checkbox" name="apply_safe" value="1"' . ( $dashboard && ! $planned ? ' checked="checked"' : '' ) . '> ' . esc_html__( 'Aplicar automáticamente las mejoras respaldadas por evidencia. Lo dudoso queda sin modificar y se registra en JSON.', 'taxocommerce-vocabulary-pro' ) . '</label></p>';
        if ( $dashboard ) {
            echo '<p class="description">' . esc_html__( 'Sin marcar la casilla se registran propuestas en el informe sin modificar el conocimiento. Los atributos automáticos exigen un valor nativo único y explícito, sin contradicciones detectadas.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( $unified ) {
            echo '<p class="description">' . esc_html__( 'Solo auditar conserva las comprobaciones globales de duplicidad. Las acciones de mejora y la casilla de aplicación no afectan a esa modalidad.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            if ( ! $planned ) {
                echo '<button type="submit" class="button" name="operation" value="start_audit" ' . disabled( $audit_busy, true, false ) . '>' . esc_html__( 'Solo auditar', 'taxocommerce-vocabulary-pro' ) . '</button> ';
            }
        }
        if ( ! $planned ) {
            echo '<button type="submit" class="button button-primary" name="operation" value="start_local" ' . disabled( $busy, true, false ) . '>' . esc_html( $dashboard ? $launch_label : __( 'Ejecutar enriquecimiento local', 'taxocommerce-vocabulary-pro' ) ) . '</button>';
        }
        if ( $dashboard ) {
            echo ' <button type="submit" class="button button-secondary" name="operation" value="export_inventory">' . esc_html__( 'Exportar inventario de Vocabulary', 'taxocommerce-vocabulary-pro' ) . '</button>';
            echo '<p class="description">' . esc_html__( 'Inventario de solo lectura: utiliza el ámbito, búsqueda, categoría y orden. Un bloque exporta los primeros productos del orden elegido; el modo continuo exporta toda la selección. No avanza ni reinicia los ciclos de auditoría o mejora. Incluye productos sin atributos o etiquetas. No utiliza IA.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        if ( $planned ) {
            echo '</details>';
        }
        if ( $unified && $audit_busy ) {
            echo ' <button class="button" name="operation" value="audit_speed">' . esc_html__( 'Guardar velocidad de auditoría', 'taxocommerce-vocabulary-pro' ) . '</button>';
        }
        if ( ! $classifier_review && ( ! empty( $job['local_actions'] ) || in_array( $job['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) ) {
            $controls = array();
            $status = $job['status'] ?? '';
            if ( 'running' === $status && 'audit_improve' === ( $job['workflow'] ?? '' ) ) {
                $controls = array( 'step' => __( 'Procesar siguiente bloque', 'taxocommerce-vocabulary-pro' ), 'pause' => __( 'Pausar', 'taxocommerce-vocabulary-pro' ) );
            } elseif ( in_array( $status, array( 'paused', 'error' ), true ) && 'audit_improve' === ( $job['workflow'] ?? '' ) ) {
                $controls = array( 'resume' => __( 'Reanudar', 'taxocommerce-vocabulary-pro' ) );
            }
            if ( in_array( $status, array( 'running', 'paused', 'error' ), true ) ) {
                $controls['speed'] = __( 'Guardar velocidad de mejora', 'taxocommerce-vocabulary-pro' );
                $controls['cancel'] = __( 'Cancelar', 'taxocommerce-vocabulary-pro' );
            }
            foreach ( $controls as $key => $label ) {
                echo ' <button class="button" name="operation" value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</button>';
            }
        }
        echo '</form>';
        if ( ! empty( $last['id'] ) ) {
            if ( $planned ) {
                if ( ! empty( $last['approved_audit_run'] ) ) {
                    echo '<p><strong>' . esc_html__( 'Resultado de las correcciones', 'taxocommerce-vocabulary-pro' ) . ':</strong> ' . esc_html( __( 'Aplicadas', 'taxocommerce-vocabulary-pro' ) . ': ' . absint( $last['applied'] ?? 0 ) . ' · ' . __( 'Pendientes', 'taxocommerce-vocabulary-pro' ) . ': ' . absint( $last['pending'] ?? 0 ) ) . ' ';
                    self::export_links( $last );
                    echo '</p>';
                }
                echo '<details class="tcv-audit-improvement-history"' . ( in_array( $last['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ? ' open' : '' ) . '><summary>' . esc_html__( 'Auditar y mejorar productos', 'taxocommerce-vocabulary-pro' ) . ' · ' . esc_html( (string) ( $last['updated_at'] ?? $last['started_at'] ?? '' ) ) . ' UTC</summary>';
            }
            echo '<p><strong>' . esc_html__( 'Última ejecución local', 'taxocommerce-vocabulary-pro' ) . '</strong> <code>' . esc_html( (string) ( $last['status'] ?? '' ) ) . '</code> · ' . esc_html( (string) ( $last['processed'] ?? 0 ) . '/' . (string) ( $last['total'] ?? 0 ) ) . ' · ' . esc_html__( 'Propuestas', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) ( $last['proposed'] ?? 0 ) ) . ' · ' . esc_html__( 'Aplicadas', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) ( $last['applied'] ?? 0 ) ) . ' · ' . esc_html__( 'Pendientes', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) ( $last['pending'] ?? 0 ) ) . ' · ' . esc_html__( 'Errores', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) ( $last['failures'] ?? 0 ) ) . '</p>';
            if ( $dashboard ) {
                $total = absint( $last['total'] ?? 0 );
                $processed = absint( $last['processed'] ?? 0 );
                if ( $total > 0 ) {
                    echo '<progress max="' . esc_attr( (string) $total ) . '" value="' . esc_attr( (string) min( $processed, $total ) ) . '" aria-label="' . esc_attr__( 'Progreso de enriquecimiento', 'taxocommerce-vocabulary-pro' ) . '"></progress>';
                }
                echo '<p>' . esc_html__( 'Ámbito ejecutado: selección de productos.', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) $processed . ' / ' . (string) $total ) . '</p>';
                if ( ! empty( $last['message'] ) ) {
                    echo '<p class="description">' . esc_html( (string) $last['message'] ) . '</p>';
                }
                if ( in_array( $last['status'] ?? '', array( 'running', 'paused' ), true ) ) {
                    echo '<p class="description">' . esc_html__( 'Los bloques programados dependen de WP-Cron. Actualiza la página para consultar el progreso o procesa el siguiente bloque manualmente.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                    echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-auditor&auditor_scope=products#tcv-local-dashboard' ) ) . '">' . esc_html__( 'Actualizar progreso', 'taxocommerce-vocabulary-pro' ) . '</a></p>';
                }
            }
            if ( 'audit_improve' === ( $last['workflow'] ?? '' ) ) {
                echo '<p>' . esc_html__( 'Auditoría y mejora en el mismo recorrido:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $last['audit_checked'] ?? 0 ) ) . ' ' . esc_html__( 'auditados', 'taxocommerce-vocabulary-pro' ) . ' · ' . esc_html( (string) absint( $last['audit_blocked'] ?? 0 ) ) . ' ' . esc_html__( 'bloqueados por evidencia', 'taxocommerce-vocabulary-pro' ) . ' · ' . esc_html( (string) absint( $last['audit_verified'] ?? 0 ) ) . ' ' . esc_html__( 'verificados tras cambios', 'taxocommerce-vocabulary-pro' ) . '</p>';
                echo '<p>' . esc_html__( 'Hallazgos antes / después, en productos comparables durante su procesamiento:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $last['audit_findings_before'] ?? 0 ) . ' / ' . (string) absint( $last['audit_findings_after'] ?? 0 ) ) . ' (' . esc_html( (string) absint( $last['audit_comparable_products'] ?? 0 ) ) . ')</p>';
                echo '<p>' . esc_html__( 'Lotes y recursos PHP:', 'taxocommerce-vocabulary-pro' ) . ' ' . esc_html( (string) absint( $last['blocks'] ?? 0 ) ) . ' · ' . esc_html( (string) ( $last['total_block_seconds'] ?? 0 ) ) . ' s · CPU: ' . esc_html( null === ( $last['total_php_cpu_seconds'] ?? null ) ? '—' : (string) $last['total_php_cpu_seconds'] . ' s' ) . ' · ' . esc_html( (string) round( absint( $last['peak_php_memory_bytes'] ?? 0 ) / 1048576, 1 ) ) . ' MiB</p>';
                echo '<p class="description">' . esc_html__( 'Descarga las mejoras aplicadas para comprobarlas y las pendientes para revisión posterior. Un producto con resultados mixtos aparece en ambos informes. No se consulta IA. Los KPI y pestañas muestran el último informe finalizado, identificado por fecha y ejecución.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                $latest_report = class_exists( '\TaxoCommerce\Auditor\Runner', false ) ? \TaxoCommerce\Auditor\Runner::report( 'products' ) : array();
                if ( ! empty( $last['approved_audit_run'] ) ) {
                    echo '<p>' . esc_html__( 'El informe de Auditor es una instantánea. Repite el análisis después de aplicar cambios.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                } elseif ( 'completed' === ( $last['status'] ?? '' ) && empty( $last['report_published'] ) &&
                    ( $last['id'] ?? '' ) !== ( $latest_report['source_run_id'] ?? '' ) &&
                    strcmp( (string) ( $last['updated_at'] ?? '' ), (string) ( $latest_report['completed_gmt'] ?? '' ) ) >= 0 ) {
                    echo '<p class="notice notice-warning inline">' . esc_html__( 'El informe inferior todavía no corresponde a esta ejecución.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                    if ( absint( $last['processed'] ?? 0 ) <= 250 ) {
                        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
                        wp_nonce_field( 'tcv_enrichment_rebuild_report', '_wpnonce', false );
                        echo '<input type="hidden" name="action" value="tcv_enrichment_rebuild_report"><input type="hidden" name="run" value="' . esc_attr( (string) $last['id'] ) . '">';
                        echo '<p><button class="button" type="submit">' . esc_html__( 'Reconstruir informe de la última ejecución (sin repetir auditoría)', 'taxocommerce-vocabulary-pro' ) . '</button></p></form>';
                    }
                }
            } else {
                echo '<p>' . esc_html__( 'El informe de Auditor es una instantánea. Repite el análisis después de aplicar cambios.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            }
            echo '<p>';
            self::export_links( $last );
            if ( 'audit_improve' !== ( $last['workflow'] ?? '' ) && ( ! $dashboard || 'review' === ( $last['mode'] ?? 'review' ) ) ) {
                echo ' <a href="' . esc_url( admin_url( 'admin.php?page=taxocommerce-vocabulary&tab=classifier' ) ) . '">' . esc_html__( 'Revisar propuestas de Vocabulary', 'taxocommerce-vocabulary-pro' ) . '</a>';
            }
            echo '</p>';
            $history = (array) get_option( self::HISTORY, array() );
            if ( count( $history ) > 1 ) {
                echo '<details><summary>' . esc_html__( 'Historial de acciones locales', 'taxocommerce-vocabulary-pro' ) . '</summary><ul>';
                foreach ( $history as $previous ) {
                    echo '<li>' . esc_html( (string) ( $previous['started_at'] ?? '' ) . ' · ' . implode( ', ', (array) ( $previous['local_actions'] ?? array() ) ) . ' · ' . (string) ( $previous['status'] ?? '' ) . ' · ' . (string) ( $previous['filters']['search'] ?? '' ) ) . ' ';
                    self::export_links( $previous );
                    echo '</li>';
                }
                echo '</ul></details>';
            }
            if ( $planned ) {
                echo '</details>';
            }
        }
        echo '</div>';
    }

    /** Filter actual decisions, not products: mixed products belong to both reports. */
    public static function export_record( $row, $view ) {
        if ( 'full' === $view ) {
            return $row;
        }
        $applied = array();
        $pending = array();
        $results = (array) ( $row['results'] ?? array() );
        $classifier = (array) ( $results['classifier'] ?? array() );
        $add = static function ( $action, $candidate, $status, $reason, $concept = null ) use ( &$applied, &$pending ) {
            $decision = array(
                'action' => $action, 'scope' => null === $concept ? 'product' : 'concept',
                'status' => $status, 'reason' => $reason, 'evidence' => $candidate,
            );
            if ( null !== $concept ) {
                $decision['concept'] = $concept;
            }
            if ( 'applied' === $status ) {
                $applied[] = $decision;
            } else {
                $pending[] = $decision;
            }
        };
        foreach ( array( 'labels' => 'classification', 'attributes' => 'attributes' ) as $section => $action ) {
            foreach ( (array) ( $classifier[ $section ] ?? array() ) as $candidate ) {
                $status = (string) ( $candidate['execution_status'] ?? 'not_confirmed' );
                $add( $action, $candidate, $status, (string) ( $candidate['execution_reason'] ?? $status ) );
            }
        }
        foreach ( (array) ( $classifier['conflicts'] ?? array() ) as $candidate ) {
            $add( 'classification', $candidate, 'manual_verification', 'classification_conflict' );
        }
        foreach ( (array) ( $results['relations'] ?? array() ) as $entry ) {
            $concept = (array) ( $entry['concept'] ?? array() );
            foreach ( (array) ( $entry['proposals'] ?? array() ) as $candidate ) {
                $status = (string) ( $candidate['status'] ?? 'not_confirmed' );
                $add( 'relations', $candidate, $status, 'applied' === $status ? 'validated_local_dictionary' : $status, $concept );
            }
            if ( in_array( $entry['status'] ?? '', array( 'unresolved_local', 'source_unavailable' ), true ) ) {
                $add( 'relations', array( 'existing' => $entry['existing'] ?? array() ), 'needs_evidence', $entry['status'], $concept );
            }
        }
        if ( 'no_assigned_concept' === ( $results['relations_status'] ?? '' ) ) {
            $add( 'relations', array(), 'needs_evidence', 'no_assigned_concept' );
        }
        foreach ( (array) ( $results['normalization']['proposals'] ?? array() ) as $candidate ) {
            $status = (string) ( $candidate['status'] ?? 'not_confirmed' );
            $add( 'normalization', $candidate, $status, 'applied' === $status ? 'exact_unit_whitespace' : $status );
        }
        if ( 'source_unavailable' === ( $results['normalization']['status'] ?? '' ) ) {
            $add( 'normalization', array(), 'needs_evidence', 'source_unavailable' );
        }
        $audit = (array) ( $row['audit'] ?? array() );
        $status = (string) ( $row['status'] ?? 'unknown' );
        $missing = in_array( 'classification', (array) ( $row['actions'] ?? array() ), true )
            ? array_values( array_intersect( (array) ( $row['missing_groups'] ?? array() ), array( 'tipo', 'rol', 'aplicacion' ) ) )
            : array();
        $issues = array();
        foreach ( array( 'block_reason', 'postcheck_reason' ) as $key ) {
            if ( ! empty( $audit[ $key ] ) ) {
                $issues[] = array( 'stage' => $key, 'reason' => $audit[ $key ] );
            }
        }
        if ( in_array( $status, array( 'processing', 'interrupted_review' ), true ) ) {
            $issues[] = array( 'stage' => 'execution', 'reason' => 'write_outcome_unknown' );
        } elseif ( in_array( $status, array( 'error', 'partial_error', 'excluded', 'invalid_log_payload', 'unknown' ), true ) ) {
            $issues[] = array( 'stage' => 'execution', 'reason' => $row['reason'] ?? $status, 'error_code' => $row['error_code'] ?? '' );
        }
        if ( 'unavailable' === ( $audit['verification'] ?? '' ) ) {
            $issues[] = array( 'stage' => 'verification', 'reason' => 'postcheck_unavailable' );
        }
        if ( absint( $row['applied'] ?? 0 ) !== count( $applied ) ) {
            $issues[] = array( 'stage' => 'execution', 'reason' => 'applied_count_not_reconciled' );
        }
        // Only current point-in-time findings, never resolved initial findings.
        // If the verification failed, the initial evidence is historical.
        $diagnosis = 'checked' === ( $audit['verification'] ?? '' ) ? ( $audit['after'] ?? array() ) : ( $audit['before'] ?? array() );
        $remaining = (array) ( $diagnosis['findings'] ?? array() );
        $historical = ! in_array( $audit['verification'] ?? '', array( 'checked', 'not_modified' ), true );
        if ( ! empty( $row['pending'] ) && ! $pending && ! $missing && ! $issues && ! $remaining ) {
            $issues[] = array( 'stage' => 'execution', 'reason' => 'unclassified_pending_work' );
        }
        $base = array(
            'product_id' => absint( $row['product_id'] ?? 0 ), 'title' => (string) ( $row['title'] ?? '' ),
            'status' => $status, 'policy' => $row['policy'] ?? '', 'mode' => $row['mode'] ?? '',
            'selected_actions' => $row['actions'] ?? array(), 'elapsed_seconds' => $row['elapsed_seconds'] ?? null,
        );
        if ( isset( $row['log_id'] ) ) {
            $base['log_id'] = absint( $row['log_id'] );
        }
        if ( 'applied' === $view ) {
            if ( ! $applied ) {
                return null;
            }
            return $base + array(
                'applied_actions' => $applied, 'applied_count' => count( $applied ),
                'before' => $row['before'] ?? null, 'after' => $row['after'] ?? null,
                'audit' => $audit, 'execution_issues' => $issues,
            );
        }
        if ( ! $pending && ! $missing && ! $issues && ! $remaining ) {
            return null;
        }
        return $base + array(
            'not_applied_actions' => $pending, 'not_applied_count' => count( $pending ),
            'missing_required_groups' => $missing, 'execution_issues' => $issues,
            'concepts' => $row['after'] ?? $row['before'] ?? null,
            'audit_verification' => $audit['verification'] ?? 'not_available',
            'audit_findings_historical' => $historical,
            'audit_findings' => $remaining,
            // A pending record is evidence for review, not authorization to
            // call AI, change a product or repeat an uncertain database write.
            'review_only' => true,
        );
    }

    /** The two views share the same authenticated, immutable run identifier. */
    private static function export_links( $job ) {
        $base = admin_url( 'admin-post.php?action=tcv_enrichment_export' );
        $base = add_query_arg( 'run', $job['id'], $base );
        if ( 'audit_improve' === ( $job['workflow'] ?? '' ) ) {
            $views = array(
                'applied' => __( 'JSON de mejoras aplicadas', 'taxocommerce-vocabulary-pro' ),
                'pending' => __( 'JSON de mejoras pendientes', 'taxocommerce-vocabulary-pro' ),
            );
            foreach ( $views as $view => $label ) {
                $url = wp_nonce_url( add_query_arg( 'view', $view, $base ), 'tcv_enrichment_export' );
                echo '<a class="button" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a> ';
            }
        } else {
            echo '<a class="button" href="' . esc_url( wp_nonce_url( $base, 'tcv_enrichment_export' ) ) . '">' . esc_html__( 'Descargar registro JSON de acciones', 'taxocommerce-vocabulary-pro' ) . '</a>';
        }
    }

    public static function export() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( 'tcv_enrichment_export' );
        $job = get_option( self::LAST, array() );
        // Read-only, authenticated JSON selection.
        $run = isset( $_GET['run'] ) && is_string( $_GET['run'] ) ? sanitize_text_field( wp_unslash( $_GET['run'] ) ) : '';
        if ( '' !== $run ) {
            $history = (array) get_option( self::HISTORY, array() );
            $job = $history[ $run ] ?? array();
        }
        if ( empty( $job['id'] ) ) {
            wp_die( esc_html__( 'No hay registro de enriquecimiento.', 'taxocommerce-vocabulary-pro' ) );
        }
        $view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
        if ( '' === $view ) {
            $view = 'full';
        }
        if ( ! in_array( $view, array( 'full', 'applied', 'pending' ), true ) ||
            ( 'full' !== $view && 'audit_improve' !== ( $job['workflow'] ?? '' ) ) ) {
            wp_die( esc_html__( 'Tipo de informe no disponible para esta ejecución.', 'taxocommerce-vocabulary-pro' ) );
        }
        global $wpdb;
        $table = TCV_Schema::tables()['enrichment_log'];
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-enrichment-' . $view . '-' . sanitize_key( $job['id'] ) . '.json"' );
        // JSON is a machine-readable download; WordPress encodes every value.
        // phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped
        $schema = 'full' === $view ? 'tcv-local-enrichment-v1' : 'tcv-audit-improvement-view-v1';
        echo '{"schema":' . wp_json_encode( $schema ) . ',"view":' . wp_json_encode( $view ) . ',"tokens":0,"job":' . wp_json_encode( $job, JSON_INVALID_UTF8_SUBSTITUTE ) . ',"actions":[';
        $cursor = 0;
        $first = true;
        $complete = true;
        $exported = 0;
        $scanned = 0;
        $decisions = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stream indexed run in bounded pages without retaining all payloads in memory.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,payload FROM %i WHERE run_id=%s AND id>%d ORDER BY id LIMIT 100', $table, $job['id'], $cursor ), ARRAY_A );
            if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
                $complete = false;
                break;
            }
            foreach ( $rows as $row ) {
                $decoded = json_decode( (string) $row['payload'], true );
                if ( ! is_array( $decoded ) ) {
                    $decoded = array( 'status' => 'invalid_log_payload', 'log_id' => absint( $row['id'] ) );
                    $complete = false;
                }
                ++$scanned;
                $cursor = absint( $row['id'] );
                if ( 'processing' === ( $decoded['status'] ?? '' ) ) {
                    $complete = false;
                }
                $record = self::export_record( $decoded, $view );
                if ( null === $record ) {
                    continue;
                }
                echo ( $first ? '' : ',' ) . wp_json_encode( $record, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION );
                $first = false;
                ++$exported;
                $decisions += absint( 'applied' === $view ? ( $record['applied_count'] ?? 0 ) : ( $record['not_applied_count'] ?? 0 ) );
            }
        } while ( count( $rows ) === 100 );
        $run_complete = $complete && 'completed' === ( $job['status'] ?? '' ) &&
            $scanned === absint( $job['processed'] ?? 0 ) && $scanned === absint( $job['total'] ?? 0 );
        echo '],"scanned_products":' . wp_json_encode( $scanned ) . ',"exported_products":' . wp_json_encode( $exported );
        if ( 'full' !== $view ) {
            echo ',"exported_decisions":' . wp_json_encode( $decisions );
        }
        echo ',"run_complete":' . ( $run_complete ? 'true' : 'false' ) . ',"export_complete":' . ( $complete ? 'true' : 'false' ) . '}';
        // phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }
}
