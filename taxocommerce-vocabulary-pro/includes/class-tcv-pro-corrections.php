<?php
/**
 * Administrator-approved, selective corrections from an external AI audit.
 *
 * @package TaxoCommerceVocabularyPro
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Pro_Corrections {
    const FORMAT = 'taxocommerce-product-corrections-v1';
    const ACTION = 'tcvp_product_corrections';
    const MAX_BYTES = 2097152;
    const MAX_PRODUCTS = 50;
    const MAX_CHANGES = 30;

    public static function boot() {
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
        add_action( 'taxocommerce_auditor_render_product_corrections', array( __CLASS__, 'render_audit' ), 10, 1 );
    }

    private static function key( $kind, $origin = 'semantic-ai' ) {
        return 'tcvp_correction_' . ( 'audit' === $origin ? 'audit_' : '' ) . $kind . '_' . get_current_user_id();
    }

    private static function hash( $value ) {
        $json = wp_json_encode( $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        return is_string( $json ) ? hash( 'sha256', $json ) : '';
    }

    private static function error( $detail ) {
        return new WP_Error( 'tcvp_corrections_invalid', __( 'Correcciones no válidas o datos modificados. No se ha aprobado la operación.', 'taxocommerce-vocabulary-pro' ) . ' [' . $detail . ']' );
    }

    private static function keys( $value, $keys ) {
        if ( ! is_array( $value ) ) {
            return false;
        }
        $actual = array_keys( $value );
        sort( $actual );
        sort( $keys );
        return $actual === $keys;
    }

    private static function list_of( $value, $limit ) {
        return is_array( $value ) && count( $value ) <= $limit && array_values( $value ) === $value;
    }

    private static function id( $value ) {
        return is_int( $value ) && $value > 0;
    }

    /** Live, complete source, not the truncated semantic review input. */
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Authoritative own tables; never cache the state for a write.
    public static function snapshot( $id ) {
        global $wpdb;
        $post = get_post( $id );
        if ( ! $post || 'product' !== $post->post_type || 'publish' !== $post->post_status || ! current_user_can( 'edit_post', $id ) ) {
            return self::error( 'product:' . $id );
        }
        $t = TCV_Schema::tables();
        $source = array(
            'product_id' => $id,
            'sku' => (string) get_post_meta( $id, '_sku', true ),
            'modified_gmt' => $post->post_modified_gmt,
            'slug' => $post->post_name,
            'original' => array( 'title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'description' => $post->post_content ),
        );
        foreach ( array( 'category' => 'product_cat', 'tag' => 'product_tag' ) as $key => $taxonomy ) {
            $terms = wp_get_post_terms( $id, $taxonomy, array( 'orderby' => 'term_id', 'order' => 'ASC' ) );
            if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
                return self::error( $taxonomy );
            }
            $source[ $key ] = array();
            foreach ( $terms as $term ) {
                $source[ $key ][] = array( 'id' => (int) $term->term_id, 'name' => $term->name );
            }
        }
        $source['attribute'] = $wpdb->get_results( $wpdb->prepare(
            'SELECT id,atributo_id,termino_id,valor_texto,valor_numero,valor_numero_max,unidad,valor_original,orden FROM %i WHERE product_id=%d ORDER BY id LIMIT 501',
            $t['product_att'], $id
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $source['attribute'] ) || count( $source['attribute'] ) > 500 ) {
            return self::error( 'attributes:' . $id );
        }
        $source['concept'] = $wpdb->get_results( $wpdb->prepare(
            "SELECT o.vocabulary_id,v.semantic_group,v.label,v.active,o.source,o.confidence FROM %i o LEFT JOIN %i v ON v.id=o.vocabulary_id WHERE o.object_type='product' AND o.object_id=%d AND o.status=1 ORDER BY o.vocabulary_id LIMIT 501",
            $t['objects'], $t['vocabulary'], $id
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $source['concept'] ) || count( $source['concept'] ) > 500 ) {
            return self::error( 'concepts:' . $id );
        }
        $source['proposals'] = $wpdb->get_results( $wpdb->prepare(
            'SELECT id,semantic_group,vocabulary_id,state,label,updated_at FROM %i WHERE product_id=%d AND active=1 ORDER BY id LIMIT 501',
            $t['proposals'], $id
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $source['proposals'] ) || count( $source['proposals'] ) > 500 ) {
            return self::error( 'proposals:' . $id );
        }
        $encoded = wp_json_encode( $source );
        return is_string( $encoded ) && strlen( $encoded ) <= 131072 ? $source : self::error( 'source_size:' . $id );
    }

    public static function source_digest( $source ) {
        return self::hash( array( self::FORMAT, home_url( '/' ), $source ) );
    }

    /** Read-only selection from the exact latest completed product audit. */
    private static function audit_context( $run ) {
        if ( '' === $run || ! class_exists( '\\TaxoCommerce\\Auditor\\Runner', false ) ) {
            return array();
        }
        $report = \TaxoCommerce\Auditor\Runner::report( 'products' );
        if ( empty( $report['completed_gmt'] ) || $run !== ( $report['source_run_id'] ?? '' ) ) {
            return array();
        }
        return $report;
    }

    private static function selection( $origin = 'semantic-ai', $run = '', $group = '', $offset = 0 ) {
        if ( 'audit' === $origin ) {
            $report = self::audit_context( $run );
            if ( '' !== $group ) {
                if ( 'all' !== $group && ! isset( $report['rule_counts'][ $group ] ) ) {
                    return array();
                }
                $window = \TaxoCommerce\Auditor\Export_Store::pending_window( $report, $group, $offset );
                $selected = 'all' === $group && ! empty( $window['sample_only'] ) ? array() : $window['ids'];
            } else {
                $selected = $report['review_ids'] ?? array();
            }
        } else {
            $job = TCV_Pro_AI_Review::job();
            $selected = $job['ids'] ?? array();
        }
        $ids = array_values( array_map( 'absint', (array) $selected ) );
        return $ids && count( $ids ) <= self::MAX_PRODUCTS && ! in_array( 0, $ids, true ) && count( array_unique( $ids ) ) === count( $ids ) ? $ids : array();
    }

    /** Exact active master identifiers; never create or change shared masters. */
    private static function masters() {
        global $wpdb;
        $t = TCV_Schema::tables();
        $masters = array();
        $masters['attributes'] = $wpdb->get_results( $wpdb->prepare(
            'SELECT id,nombre,slug,tipo,unidad_base,multiple FROM %i WHERE activo=1 ORDER BY id LIMIT 20001', $t['attributes']
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $masters['attributes'] ) || count( $masters['attributes'] ) > 20000 ) {
            return self::error( 'attribute_master' );
        }
        $masters['terms'] = $wpdb->get_results( $wpdb->prepare(
            'SELECT t.id,t.atributo_id,t.nombre FROM %i t JOIN %i a ON a.id=t.atributo_id AND a.activo=1 WHERE t.activo=1 ORDER BY t.id LIMIT 20001',
            $t['terms'], $t['attributes']
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $masters['terms'] ) || count( $masters['terms'] ) > 20000 ) {
            return self::error( 'term_master' );
        }
        $masters['concepts'] = $wpdb->get_results( $wpdb->prepare(
            'SELECT id,semantic_group,label FROM %i WHERE active=1 ORDER BY id LIMIT 20001', $t['vocabulary']
        ), ARRAY_A );
        if ( ! empty( $wpdb->last_error ) || ! is_array( $masters['concepts'] ) || count( $masters['concepts'] ) > 20000 ) {
            return self::error( 'concept_master' );
        }
        foreach ( array( 'categories' => 'product_cat', 'tags' => 'product_tag' ) as $key => $taxonomy ) {
            $terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 10001, 'orderby' => 'term_id', 'order' => 'ASC' ) );
            if ( is_wp_error( $terms ) || ! is_array( $terms ) ) {
                return self::error( $taxonomy );
            }
            $masters[ $key . '_truncated' ] = count( $terms ) > 10000;
            $masters[ $key ] = array();
            foreach ( array_slice( $terms, 0, 10000 ) as $term ) {
                $masters[ $key ][] = array( 'id' => (int) $term->term_id, 'name' => $term->name, 'parent' => (int) $term->parent );
            }
        }
        return $masters;
    }

    public static function model( $origin = 'semantic-ai', $run = '', $group = '', $offset = 0 ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return self::error( 'permission' );
        }
        $ids = self::selection( $origin, $run, $group, $offset );
        if ( ! $ids ) {
            return self::error( 'selection' );
        }
        $masters = self::masters();
        if ( is_wp_error( $masters ) ) {
            return $masters;
        }
        $sources = array();
        $template = array( 'format' => self::FORMAT, 'products' => array() );
        foreach ( $ids as $id ) {
            $source = self::snapshot( $id );
            if ( is_wp_error( $source ) ) {
                return $source;
            }
            $audit_digest = null;
            if ( 'audit' !== $origin ) {
                $audit = TCV_Pro_AI_Review::prepare( $id );
                if ( is_wp_error( $audit ) ) {
                    return $audit;
                }
                $audit_digest = TCV_Pro_AI_Review::request_digest( $audit );
            }
            $digest = self::source_digest( $source );
            if ( '' === $digest ) {
                return self::error( 'digest' );
            }
            $sources[] = array( 'source_digest' => $digest, 'audit_request_digest' => $audit_digest, 'source' => $source );
            $template['products'][] = array( 'product_id' => $id, 'source_digest' => $digest, 'changes' => array() );
        }
        $report = 'audit' === $origin ? self::audit_context( $run ) : array();
        if ( 'audit' === $origin && ! $report ) {
            return self::error( 'audit_changed' );
        }
        $model = array(
            'format' => 'taxocommerce-corrections-model-v1',
            'instructions' => array(
                'audit' === $origin
                    ? 'Review each product against its real identity, purpose and explicit technical facts. Use the local Auditor diagnostic with the matching source_run_id and product IDs as leads, not proof: distinguish demonstrated errors, missing explicit facts, and uncertainty. Check coherence across title, excerpt, description, categories, tags, canonical concepts and attributes (including magnitude, units and ranges). The supplied sources are current snapshots; if they no longer support a reported finding, do not apply it. Return only response_template with evidence-backed changes filled. No diagnostic import or AI API is required.'
                    : 'Compare each source with the same product and request digest in the semantic audit JSON; if they differ, request fresh evidence. Return only response_template with changes filled. No diagnostic import is necessary.',
                'Only correct evidenced errors or extract explicit useful facts. Do not invent IDs, facts, units, claims or new master definitions. Leave uncertain or missing masters out of changes and explain them separately to the operator. Preserve correct fields, language, HTML, links, compatibility, warnings and commercial data. Never modify price, stock, SKU, slug or unrelated products.',
                'Each change has exactly target, action, id, value, evidence, reason. Evidence must be an exact nonempty quote from the source title, excerpt, description (HTML or visible text), or a current assigned value. Explain why the new value fixes it. One change per field or row; use at most 30 per product.',
                'Targets title/excerpt/description: id=0; add only if empty, replace with complete nonempty text, remove only excerpt/description with value=null. Keep formatting.',
                'Targets category/tag: id is current or new existing taxonomy term ID; add/remove value=null, replace value=new existing integer ID. Never leave a product without a category.',
                'Target concept: id is existing vocabulary ID, not assignment row ID; add/remove value=null, replace value=new active ID in the same semantic group. Do not invent master IDs.',
                'Target attribute: add id=attribute master ID; replace/remove id=current product attribute row ID. Add/replace value is exactly {term_id,text,number,number_max,unit}; use null for unused values, number as a decimal string, unit as master base unit (or unchanged existing unit); range min/max are distinct; remove value=null. Boolean uses text "0" or "1". Do not change attribute master on replace.',
                'Do not send no-op changes. Products with no safe corrections may have empty changes or be omitted. No more than 50 products. Preserve product_id and source_digest exactly.',
            ),
            'example_change_not_an_answer' => array( 'target' => 'attribute', 'action' => 'replace', 'id' => 123, 'value' => array( 'term_id' => null, 'text' => null, 'number' => '100', 'number_max' => '277', 'unit' => 'V' ), 'evidence' => '100-277V', 'reason' => 'Preserve the complete declared voltage range.' ),
            'masters' => $masters,
            'sources' => $sources,
            'response_template' => $template,
        );
        if ( 'audit' === $origin ) {
            $model['local_audit'] = array(
                'source_run_id' => $run,
                'source_workflow' => $report['source_workflow'] ?? 'read_only',
                'completed_gmt' => $report['completed_gmt'],
                'filters' => $report['filters'] ?? array(),
                'processed' => absint( $report['processed'] ?? 0 ),
                'model_product_ids' => $ids,
                'selection_is_partial' => count( $ids ) < absint( $report['processed'] ?? 0 ),
                'external_api_called' => false,
            );
            if ( '' !== $group ) {
                $window = \TaxoCommerce\Auditor\Export_Store::pending_window( $report, $group, $offset );
                if ( $ids !== $window['ids'] ) {
                    return self::error( 'audit_changed' );
                }
                $model['local_audit']['group'] = $group;
                $model['local_audit']['offset'] = $offset;
                $model['local_audit']['more_pending_products'] = $window['more'];
                $model['local_audit']['sample_only'] = $window['sample_only'];
                $model['local_audit']['pending_findings'] = $window['findings'];
                array_unshift( $model['instructions'], 'Only address the supplied pending findings of this audit selection. Do not repeat verified local corrections or change unrelated product data. Use the current sources and evidence; omit unsupported changes.' );
            }
        }
        return $model;
    }

    private static function find_row( $rows, $key, $id ) {
        foreach ( $rows as $row ) {
            if ( $id === absint( $row[ $key ] ?? 0 ) ) {
                return $row;
            }
        }
        return null;
    }

    private static function quote_exists( $quote, $source ) {
        foreach ( $source['original'] as $value ) {
            if ( false !== strpos( $value, $quote ) || false !== strpos( wp_strip_all_tags( $value ), $quote ) ) {
                return true;
            }
        }
        $assigned = wp_json_encode( array( $source['attribute'], $source['concept'], $source['category'], $source['tag'] ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
        return is_string( $assigned ) && false !== strpos( $assigned, $quote );
    }

    private static function decimal( $value ) {
        return is_string( $value ) && 1 === preg_match( '/^-?[0-9]{1,14}(?:\.[0-9]{1,6})?$/D', $value );
    }

    private static function decimal_key( $value ) {
        $parts = explode( '.', ltrim( (string) $value, '-' ), 2 );
        $whole = ltrim( $parts[0], '0' );
        $fraction = rtrim( $parts[1] ?? '', '0' );
        $whole = '' === $whole ? '0' : $whole;
        $negative = '-' === substr( (string) $value, 0, 1 ) && ( '0' !== $whole || '' !== $fraction );
        return ( $negative ? '-' : '' ) . $whole . ( '' !== $fraction ? '.' . $fraction : '' );
    }

    private static function decimal_compare( $left, $right ) {
        $a = self::decimal_key( $left );
        $b = self::decimal_key( $right );
        $an = '-' === substr( $a, 0, 1 );
        $bn = '-' === substr( $b, 0, 1 );
        if ( $an !== $bn ) {
            return $an ? -1 : 1;
        }
        $ap = explode( '.', ltrim( $a, '-' ), 2 );
        $bp = explode( '.', ltrim( $b, '-' ), 2 );
        $cmp = strlen( $ap[0] ) <=> strlen( $bp[0] );
        if ( 0 === $cmp ) {
            $cmp = strcmp( $ap[0], $bp[0] );
        }
        if ( 0 === $cmp ) {
            $cmp = strcmp( str_pad( $ap[1] ?? '', 6, '0' ), str_pad( $bp[1] ?? '', 6, '0' ) );
        }
        return $an ? -$cmp : $cmp;
    }

    private static function same_value( $field, $before, $after ) {
        if ( null === $before || null === $after ) {
            return null === $before && null === $after;
        }
        if ( in_array( $field, array( 'valor_numero', 'valor_numero_max' ), true ) ) {
            return self::decimal_key( $before ) === self::decimal_key( $after );
        }
        return (string) $before === (string) $after;
    }

    private static function attribute_value( $master, $value, $old ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        if ( ! self::keys( $value, array( 'term_id', 'text', 'number', 'number_max', 'unit' ) ) ) {
            throw new RuntimeException( 'attribute_value' );
        }
        $type = $master['tipo'];
        $term = $value['term_id'];
        $text = $value['text'];
        $number = $value['number'];
        $max = $value['number_max'];
        $unit = $value['unit'];
        if ( 'termino' === $type ) {
            if ( ! self::id( $term ) || null !== $text || null !== $number || null !== $max || null !== $unit ) {
                throw new RuntimeException( 'term_value' );
            }
            $valid = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND atributo_id=%d AND activo=1', $t['terms'], $term, $master['id'] ) );
            if ( ! $valid || ! empty( $wpdb->last_error ) ) {
                throw new RuntimeException( 'term_master' );
            }
        } elseif ( in_array( $type, array( 'numero', 'rango' ), true ) ) {
            if ( null !== $term || null !== $text || ! self::decimal( $number ) || ( null !== $max && ( ! self::decimal( $max ) || self::decimal_compare( $max, $number ) < 0 ) ) ||
                ( 'rango' === $type && null === $max ) || ! is_string( $unit ) || strlen( $unit ) > 30 ||
                ( $unit !== (string) $master['unidad_base'] && ( ! $old || $unit !== (string) $old['unidad'] ) ) ) {
                throw new RuntimeException( 'numeric_value_or_unit' );
            }
        } elseif ( in_array( $type, array( 'texto', 'boolean' ), true ) ) {
            if ( null !== $term || null !== $number || null !== $max || null !== $unit || ! is_string( $text ) || '' === trim( $text ) || strlen( $text ) > 2000 ||
                sanitize_textarea_field( $text ) !== $text || ( 'boolean' === $type && ! in_array( $text, array( '0', '1' ), true ) ) ) {
                throw new RuntimeException( 'text_value' );
            }
        } else {
            throw new RuntimeException( 'attribute_type' );
        }
        return array( 'termino_id' => $term, 'valor_texto' => $text, 'valor_numero' => $number, 'valor_numero_max' => $max, 'unidad' => $unit );
    }

    private static function concept_master( $id, $lock = false ) {
        global $wpdb;
        $table = TCV_Schema::tables()['vocabulary'];
        $row = $lock ?
            $wpdb->get_row( $wpdb->prepare( 'SELECT id,semantic_group,label FROM %i WHERE id=%d AND active=1 FOR UPDATE', $table, $id ), ARRAY_A ) :
            $wpdb->get_row( $wpdb->prepare( 'SELECT id,semantic_group,label FROM %i WHERE id=%d AND active=1', $table, $id ), ARRAY_A );
        if ( ! $row || ! empty( $wpdb->last_error ) || ! in_array( $row['semantic_group'], TCV_Classifier::GROUPS, true ) ) {
            throw new RuntimeException( 'concept_master' );
        }
        return $row;
    }

    /** Build an explicit before/after plan, read-only. */
    public static function plan_product( $source, $changes ) {
        global $wpdb;
        $t = TCV_Schema::tables();
        $out = array();
        $seen = array();
        $state = $source;
        foreach ( $changes as $change ) {
            if ( ! self::keys( $change, array( 'target', 'action', 'id', 'value', 'evidence', 'reason' ) ) ||
                ! in_array( $change['target'], array( 'title', 'excerpt', 'description', 'category', 'tag', 'concept', 'attribute' ), true ) ||
                ! in_array( $change['action'], array( 'add', 'replace', 'remove' ), true ) || ! is_int( $change['id'] ) ||
                ! is_string( $change['evidence'] ) || '' === trim( $change['evidence'] ) || strlen( $change['evidence'] ) > 1000 ||
                ! self::quote_exists( $change['evidence'], $source ) || ! is_string( $change['reason'] ) || '' === trim( $change['reason'] ) || strlen( $change['reason'] ) > 1000 ) {
                throw new RuntimeException( 'operation_or_evidence' );
            }
            $target = $change['target'];
            $action = $change['action'];
            $id = $change['id'];
            $value = $change['value'];
            $group = '';
            $key = $target . ':' . $id;
            $master = null;
            if ( isset( $seen[ $key ] ) ) {
                throw new RuntimeException( 'duplicate_operation' );
            }
            $seen[ $key ] = true;
            if ( 'remove' === $action && null !== $value ) {
                throw new RuntimeException( 'remove_value' );
            }
            if ( in_array( $target, array( 'title', 'excerpt', 'description' ), true ) ) {
                $before = $source['original'][ $target ];
                $after = 'remove' === $action ? '' : $value;
                if ( 0 !== $id || ( 'title' === $target && 'remove' === $action ) || ( 'add' === $action && '' !== $before ) ||
                    ! is_string( $after ) || strlen( $after ) > 65536 || ( 'remove' !== $action && '' === trim( $after ) ) ||
                    ( 'title' === $target && ( strlen( $after ) > 2000 || sanitize_text_field( $after ) !== $after ) ) ||
                    ( 'title' !== $target && wp_kses_post( $after ) !== $after ) || $before === $after ) {
                    throw new RuntimeException( 'product_text' );
                }
                $state['original'][ $target ] = $after;
            } elseif ( in_array( $target, array( 'category', 'tag', 'concept' ), true ) ) {
                $is_concept = 'concept' === $target;
                $id_key = $is_concept ? 'vocabulary_id' : 'id';
                if ( ! self::id( $id ) || ( 'add' === $action && null !== $value ) || ( 'replace' === $action && ! self::id( $value ) ) ) {
                    throw new RuntimeException( 'association_id' );
                }
                $before = self::find_row( $state[ $target ], $id_key, $id );
                if ( ( 'add' === $action && $before ) || ( 'add' !== $action && ! $before ) ) {
                    throw new RuntimeException( 'association_current' );
                }
                $after = null;
                if ( 'remove' !== $action ) {
                    $new_id = 'add' === $action ? $id : $value;
                    if ( self::find_row( $state[ $target ], $id_key, $new_id ) ) {
                        throw new RuntimeException( 'association_duplicate' );
                    }
                    if ( $is_concept ) {
                        $master = self::concept_master( $new_id );
                        if ( $before && $before['semantic_group'] !== $master['semantic_group'] ) {
                            throw new RuntimeException( 'concept_group' );
                        }
                        if ( 'add' === $action ) {
                            foreach ( $state['concept'] as $row ) {
                                if ( $row['semantic_group'] === $master['semantic_group'] ) {
                                    throw new RuntimeException( 'concept_group_filled' );
                                }
                            }
                        }
                        $after = array( 'vocabulary_id' => $new_id, 'semantic_group' => $master['semantic_group'], 'label' => $master['label'] );
                    } else {
                        $term = get_term( $new_id, 'category' === $target ? 'product_cat' : 'product_tag' );
                        if ( ! $term || is_wp_error( $term ) ) {
                            throw new RuntimeException( 'taxonomy_master' );
                        }
                        $after = array( 'id' => $new_id, 'name' => $term->name );
                    }
                }
                if ( $is_concept ) {
                    $group = (string) ( $after['semantic_group'] ?? $before['semantic_group'] ?? '' );
                }
                if ( $before ) {
                    $state[ $target ] = array_values( array_filter( $state[ $target ], static function ( $row ) use ( $id_key, $id ) { return absint( $row[ $id_key ] ) !== $id; } ) );
                }
                if ( $after ) {
                    $state[ $target ][] = $after;
                }
            } else {
                if ( ! self::id( $id ) ) {
                    throw new RuntimeException( 'attribute_id' );
                }
                $before = 'add' === $action ? null : self::find_row( $source['attribute'], 'id', $id );
                if ( 'add' !== $action && ! $before ) {
                    throw new RuntimeException( 'attribute_row' );
                }
                $aid = 'add' === $action ? $id : absint( $before['atributo_id'] );
                // Keep one explicit operation per attribute master; do not silently replace other rows.
                if ( isset( $seen[ 'master:' . $aid ] ) ) {
                    throw new RuntimeException( 'attribute_master_duplicate' );
                }
                $seen[ 'master:' . $aid ] = true;
                $group = 'attribute:' . $aid;
                $after = null;
                if ( 'remove' !== $action ) {
                    $master = $wpdb->get_row( $wpdb->prepare( 'SELECT id,nombre,tipo,unidad_base,multiple FROM %i WHERE id=%d AND activo=1', $t['attributes'], $aid ), ARRAY_A );
                    if ( ! $master || ! empty( $wpdb->last_error ) ) {
                        throw new RuntimeException( 'attribute_master' );
                    }
                    $after = array_merge( array( 'atributo_id' => $aid ), self::attribute_value( $master, $value, $before ) );
                    $after['valor_original'] = sanitize_textarea_field( $change['evidence'] );
                    if ( $before ) {
                        $same = true;
                        foreach ( array( 'termino_id', 'valor_texto', 'valor_numero', 'valor_numero_max', 'unidad' ) as $field ) {
                            $same = $same && self::same_value( $field, $before[ $field ], $after[ $field ] );
                        }
                        if ( $same ) {
                            throw new RuntimeException( 'attribute_no_change' );
                        }
                    }
                    if ( 'add' === $action ) {
                        foreach ( $source['attribute'] as $row ) {
                            if ( $aid === absint( $row['atributo_id'] ) ) {
                                if ( empty( $master['multiple'] ) ) {
                                    throw new RuntimeException( 'attribute_exists' );
                                }
                                $same = true;
                                foreach ( array( 'termino_id', 'valor_texto', 'valor_numero', 'valor_numero_max', 'unidad' ) as $field ) {
                                    $same = $same && self::same_value( $field, $row[ $field ], $after[ $field ] );
                                }
                                if ( $same ) {
                                    throw new RuntimeException( 'attribute_duplicate' );
                                }
                            }
                        }
                    }
                }
            }
            $out[] = array( 'target' => $target, 'action' => $action, 'id' => $id, 'before' => $before, 'after' => $after, 'group' => $group, 'master' => $master, 'evidence' => $change['evidence'], 'reason' => $change['reason'] );
        }
        if ( $source['category'] && ! $state['category'] ) {
            throw new RuntimeException( 'empty_category' );
        }
        return array( 'product_id' => $source['product_id'], 'source_digest' => self::source_digest( $source ), 'changes' => $out,
            'category' => array_column( $state['category'], 'id' ), 'tag' => array_column( $state['tag'], 'id' ) );
    }

    public static function plan( $document, $ids ) {
        if ( ! current_user_can( 'manage_options' ) || ! self::keys( $document, array( 'format', 'products' ) ) ||
            self::FORMAT !== $document['format'] || ! self::list_of( $document['products'], self::MAX_PRODUCTS ) || ! $ids ) {
            return self::error( 'document' );
        }
        $seen = array();
        $plan = array();
        foreach ( $document['products'] as $row ) {
            if ( ! self::keys( $row, array( 'product_id', 'source_digest', 'changes' ) ) ||
                ! self::id( $row['product_id'] ) || ! in_array( $row['product_id'], $ids, true ) || isset( $seen[ $row['product_id'] ] ) ||
                ! is_string( $row['source_digest'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $row['source_digest'] ) ||
                ! self::list_of( $row['changes'], self::MAX_CHANGES ) || ! current_user_can( 'edit_post', $row['product_id'] ) ) {
                return self::error( 'product_or_scope' );
            }
            $id = $row['product_id'];
            $seen[ $id ] = true;
            if ( ! $row['changes'] ) {
                continue;
            }
            $source = self::snapshot( $id );
            if ( is_wp_error( $source ) || ! hash_equals( self::source_digest( $source ), $row['source_digest'] ) ) {
                return self::error( 'stale:' . $id );
            }
            try {
                $plan[] = self::plan_product( $source, $row['changes'] );
            } catch ( RuntimeException $e ) {
                return self::error( $id . ':' . $e->getMessage() );
            }
        }
        return $plan;
    }

    private static function checked( $result ) {
        if ( false === $result || is_wp_error( $result ) ) {
            throw new RuntimeException( 'write_failed' );
        }
    }

    /** Require transactional storage before allowing a mixed WP/canonical write. */
    private static function transactional() {
        global $wpdb;
        $t = TCV_Schema::tables();
        foreach ( array( $wpdb->posts, $wpdb->postmeta, $wpdb->terms, $wpdb->term_taxonomy, $wpdb->term_relationships, $wpdb->options, $t['objects'], $t['product_att'], $t['proposals'], $t['enrichment_log'] ) as $table ) {
            $engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
            if ( 'innodb' !== strtolower( (string) $engine ) || ! empty( $wpdb->last_error ) ) {
                return false;
            }
        }
        return true;
    }

    /** Called under the shared classifier write guard; one transaction per product. */
    public static function apply_product( $plan, $run ) {
        global $wpdb;
        $id = $plan['product_id'];
        $t = TCV_Schema::tables();
        $started = false;
        try {
            self::checked( $wpdb->query( 'START TRANSACTION' ) );
            $started = true;
            // Lock current rows before any read of the write snapshot. A concurrent
            // editor cannot change these existing values between validation and write.
            foreach ( array(
                array( $wpdb->posts, 'ID' ), array( $wpdb->postmeta, 'post_id' ),
                array( $wpdb->term_relationships, 'object_id' ), array( $t['product_att'], 'product_id' ),
                array( $t['objects'], 'object_id' ), array( $t['proposals'], 'product_id' ),
            ) as $lock ) {
                $wpdb->get_results( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i=%d FOR UPDATE', $lock[1], $lock[0], $lock[1], $id ) );
                if ( ! empty( $wpdb->last_error ) ) {
                    throw new RuntimeException( 'row_lock' );
                }
            }
            clean_post_cache( $id );
            clean_object_term_cache( $id, 'product' );
            $live = self::snapshot( $id );
            if ( is_wp_error( $live ) || ! hash_equals( $plan['source_digest'], self::source_digest( $live ) ) ) {
                throw new RuntimeException( 'stale' );
            }
            $post = array( 'ID' => $id );
            $taxonomy = array();
            $groups = array();
            $actual = array();
            foreach ( $plan['changes'] as $op ) {
                $target = $op['target'];
                $before = $op['before'];
                $after = $op['after'];
                if ( in_array( $target, array( 'title', 'excerpt', 'description' ), true ) ) {
                    $field = array( 'title' => 'post_title', 'excerpt' => 'post_excerpt', 'description' => 'post_content' )[ $target ];
                    $post[ $field ] = $after;
                } elseif ( in_array( $target, array( 'category', 'tag' ), true ) ) {
                    $taxonomy[ $target ] = 'category' === $target ? 'product_cat' : 'product_tag';
                } elseif ( 'concept' === $target ) {
                    if ( $before ) {
                        $changed = $wpdb->update( $t['objects'], array( 'status' => 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'object_type' => 'product', 'object_id' => $id, 'vocabulary_id' => $op['id'], 'status' => 1 ) );
                        if ( 1 !== $changed ) {
                            throw new RuntimeException( 'concept_changed' );
                        }
                    }
                    if ( $after ) {
                        $master = self::concept_master( $after['vocabulary_id'], true );
                        if ( $master !== $op['master'] ) {
                            throw new RuntimeException( 'concept_master_changed' );
                        }
                        self::checked( $wpdb->query( $wpdb->prepare(
                            "INSERT INTO %i (object_type,object_id,vocabulary_id,source,confidence,status) VALUES ('product',%d,%d,'ai_reviewed',1,1) ON DUPLICATE KEY UPDATE source=VALUES(source),confidence=VALUES(confidence),status=1,updated_at=CURRENT_TIMESTAMP",
                            $t['objects'], $id, $after['vocabulary_id']
                        ) ) );
                    }
                } else {
                    if ( $after ) {
                        $master = $wpdb->get_row( $wpdb->prepare( 'SELECT id,nombre,tipo,unidad_base,multiple FROM %i WHERE id=%d AND activo=1 FOR UPDATE', $t['attributes'], $after['atributo_id'] ), ARRAY_A );
                        if ( $master !== $op['master'] || ! empty( $wpdb->last_error ) ) {
                            throw new RuntimeException( 'attribute_master_changed' );
                        }
                        if ( $after['termino_id'] && ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND atributo_id=%d AND activo=1 FOR UPDATE', $t['terms'], $after['termino_id'], $after['atributo_id'] ) ) ) {
                            throw new RuntimeException( 'term_changed' );
                        }
                        if ( $before ) {
                            self::checked( $wpdb->update( $t['product_att'], $after, array( 'id' => $op['id'], 'product_id' => $id, 'atributo_id' => $after['atributo_id'] ) ) );
                        } else {
                            self::checked( $wpdb->insert( $t['product_att'], array_merge( array( 'product_id' => $id ), $after ) ) );
                            $op['inserted_id'] = (int) $wpdb->insert_id;
                        }
                    } elseif ( 1 !== $wpdb->delete( $t['product_att'], array( 'id' => $op['id'], 'product_id' => $id, 'atributo_id' => $before['atributo_id'] ) ) ) {
                        throw new RuntimeException( 'attribute_changed' );
                    }
                }
                if ( '' !== $op['group'] ) {
                    $groups[ $op['group'] ] = true;
                }
                $actual[] = $op;
            }
            if ( count( $post ) > 1 ) {
                $updated = wp_update_post( wp_slash( $post ), true );
                if ( is_wp_error( $updated ) || $id !== (int) $updated ) {
                    throw new RuntimeException( 'post_write' );
                }
            }
            foreach ( $taxonomy as $target => $name ) {
                self::checked( wp_set_object_terms( $id, array_map( 'intval', $plan[ $target ] ), $name, false ) );
            }
            // Preserve the original proposal evidence but do not leave a wrong applied proposal active.
            foreach ( array_keys( $groups ) as $group ) {
                self::checked( $wpdb->update( $t['proposals'], array( 'active' => 0, 'updated_at' => current_time( 'mysql', true ) ), array( 'product_id' => $id, 'semantic_group' => $group, 'active' => 1 ) ) );
            }
            clean_post_cache( $id );
            clean_object_term_cache( $id, 'product' );
            $verified = self::snapshot( $id );
            if ( is_wp_error( $verified ) || $verified['sku'] !== $live['sku'] || $verified['slug'] !== $live['slug'] ) {
                throw new RuntimeException( 'verification' );
            }
            foreach ( $actual as $op ) {
                $target = $op['target'];
                $after = $op['after'];
                if ( in_array( $target, array( 'title', 'excerpt', 'description' ), true ) && $verified['original'][ $target ] !== $after ) {
                    throw new RuntimeException( 'post_verification' );
                }
                if ( 'attribute' === $target ) {
                    $row = self::find_row( $verified['attribute'], 'id', $op['inserted_id'] ?? $op['id'] );
                    if ( ( null === $after && $row ) || ( null !== $after && ! $row ) ) {
                        throw new RuntimeException( 'attribute_verification' );
                    }
                    if ( $after ) {
                        foreach ( $after as $field => $value ) {
                            $stored = $row[ $field ];
                            if ( in_array( $field, array( 'valor_numero', 'valor_numero_max' ), true ) && null !== $value && null !== $stored ) {
                                if ( self::decimal_key( $stored ) !== self::decimal_key( $value ) ) {
                                    throw new RuntimeException( 'attribute_numeric_verification' );
                                }
                            } elseif ( (string) $stored !== (string) $value || ( null === $stored ) !== ( null === $value ) ) {
                                throw new RuntimeException( 'attribute_verification' );
                            }
                        }
                    }
                }
                if ( 'concept' === $target && ( ( $op['before'] && self::find_row( $verified['concept'], 'vocabulary_id', $op['id'] ) ) ||
                    ( $after && ! self::find_row( $verified['concept'], 'vocabulary_id', $after['vocabulary_id'] ) ) ) ) {
                    throw new RuntimeException( 'concept_verification' );
                }
            }
            foreach ( $taxonomy as $target => $name ) {
                $expected = array_map( 'intval', $plan[ $target ] );
                $got = array_column( $verified[ $target ], 'id' );
                sort( $expected );
                sort( $got );
                if ( $expected !== $got ) {
                    throw new RuntimeException( 'taxonomy_verification' );
                }
            }
            $log = wp_json_encode( array( 'policy' => self::FORMAT, 'product_id' => $id, 'status' => 'applied', 'changes' => $actual, 'source_digest' => $plan['source_digest'], 'result_digest' => self::source_digest( $verified ) ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( ! is_string( $log ) || ! $wpdb->insert( $t['enrichment_log'], array( 'run_id' => $run, 'product_id' => $id, 'payload' => $log ) ) ) {
                throw new RuntimeException( 'log_write' );
            }
            self::checked( $wpdb->query( 'COMMIT' ) );
            $started = false;
        } catch ( Throwable $e ) {
            $rollback = ! $started || false !== $wpdb->query( 'ROLLBACK' );
            clean_post_cache( $id );
            clean_object_term_cache( $id, 'product' );
            return self::error( $id . ':' . ( $e instanceof RuntimeException ? $e->getMessage() : 'unexpected' ) . ( $rollback ? '' : ':ROLLBACK_FAILED' ) );
        }
        clean_post_cache( $id );
        clean_object_term_cache( $id, 'product' );
        delete_post_meta( $id, TCV_Pro_AI_Review::LATEST_SCORE );
        if ( function_exists( 'wc_delete_product_transients' ) ) {
            wc_delete_product_transients( $id );
        }
        return true;
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

    private static function form( $intent, $multipart = false, $origin = 'semantic-ai', $run = '', $group = '', $offset = 0 ) {
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"' . ( $multipart ? ' enctype="multipart/form-data"' : '' ) . '>';
        echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="correction_intent" value="' . esc_attr( $intent ) . '">';
        if ( 'audit' === $origin ) {
            echo '<input type="hidden" name="correction_origin" value="audit"><input type="hidden" name="correction_run" value="' . esc_attr( $run ) . '">';
            echo '<input type="hidden" name="correction_group" value="' . esc_attr( $group ) . '"><input type="hidden" name="correction_offset" value="' . esc_attr( (string) $offset ) . '">';
        }
        wp_nonce_field( self::ACTION );
    }

    public static function render_audit( $report ) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection; writes have their own nonce.
        $group = isset( $_GET['audit_group'] ) && is_string( $_GET['audit_group'] ) ? sanitize_key( wp_unslash( $_GET['audit_group'] ) ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination of pending products.
        $offset = isset( $_GET['audit_review_offset'] ) && is_scalar( $_GET['audit_review_offset'] ) ? absint( wp_unslash( $_GET['audit_review_offset'] ) ) : 0;
        $default_group = '' === $group;
        if ( $default_group ) {
            $group = 'all';
        }
        echo '<div id="tcvp-group-corrections">';
        if ( $default_group ) {
            echo '<details><summary>' . esc_html__( 'Correcciones de productos y Vocabulary', 'taxocommerce-vocabulary-pro' ) . '</summary>';
        }
        self::render( 'audit', (string) ( $report['source_run_id'] ?? '' ), $group, $offset );
        if ( $default_group ) {
            echo '</details>';
        }
        echo '</div>';
    }

    public static function render( $origin = 'semantic-ai', $run = '', $group = '', $offset = 0 ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $ids = self::selection( $origin, $run, $group, $offset );
        if ( ! $ids && 'audit' !== $origin ) {
            return;
        }
        echo '<h3>' . esc_html__( 'Correcciones de productos y Vocabulary', 'taxocommerce-vocabulary-pro' ) . '</h3>';
        if ( 'audit' === $origin ) {
            $report = self::audit_context( $run );
            echo '<p>' . esc_html__( 'Entrega el diagnóstico local y el modelo para preparar las correcciones. Importa únicamente el JSON de soluciones.', 'taxocommerce-vocabulary-pro' ) . '</p>';
            echo '<p>' . esc_html__( 'Productos incluidos en el modelo (máximo 50)', 'taxocommerce-vocabulary-pro' ) . ': ' . esc_html( (string) count( $ids ) . ' / ' . (string) absint( $report['processed'] ?? 0 ) ) . '</p>';
            if ( '' !== $group && 'all' !== $group ) {
                echo '<p><code>' . esc_html( $group ) . '</code> · ' . esc_html__( 'Requiere revisión', 'taxocommerce-vocabulary-pro' ) . '</p>';
            }
            if ( ! $ids ) {
                echo '<p>' . esc_html__( 'No hay correcciones para aplicar.', 'taxocommerce-vocabulary-pro' ) . '</p>';
                return;
            }
        } else {
            echo '<p>' . esc_html__( 'Entrega la consulta de auditoría y el modelo a la IA. Importa únicamente el JSON de soluciones; no es necesario importar el diagnóstico.', 'taxocommerce-vocabulary-pro' ) . '</p>';
        }
        self::form( 'model', false, $origin, $run, $group, $offset );
        submit_button( __( 'Descargar modelo JSON de soluciones', 'taxocommerce-vocabulary-pro' ), 'secondary' );
        echo '</form>';
        self::form( 'preview', true, $origin, $run, $group, $offset );
        echo '<p><label>' . esc_html__( 'Importar JSON de soluciones', 'taxocommerce-vocabulary-pro' ) . ' <input type="file" name="corrections_json" accept=".json,application/json" required></label></p>';
        submit_button( __( 'Validar y previsualizar correcciones', 'taxocommerce-vocabulary-pro' ), 'secondary' );
        echo '</form>';
        if ( 'audit' === $origin && '' !== $group && \TaxoCommerce\Auditor\Export_Store::pending_window( $report, $group, $offset )['more'] ) {
            $url = add_query_arg( array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products', 'audit_group' => $group, 'audit_review_offset' => $offset + self::MAX_PRODUCTS ), admin_url( 'admin.php' ) );
            echo '<p><a class="button" href="' . esc_url( $url . '#tcvp-group-corrections' ) . '">' . esc_html__( 'Siguiente', 'taxocommerce-vocabulary-pro' ) . ' (' . esc_html( (string) ( $offset + self::MAX_PRODUCTS + 1 ) ) . ')</a></p>';
        }
        $notice = get_transient( self::key( 'notice', $origin ) );
        if ( is_string( $notice ) ) {
            echo '<p>' . esc_html( $notice ) . '</p>';
            delete_transient( self::key( 'notice', $origin ) );
        }
        $preview = get_transient( self::key( 'preview', $origin ) );
        if ( is_array( $preview ) && ! empty( $preview['plan'] ) && ( 'audit' !== $origin || ( $run === ( $preview['audit_run'] ?? '' ) && $group === ( $preview['audit_group'] ?? '' ) && $offset === ( $preview['audit_offset'] ?? 0 ) ) ) ) {
            echo '<details open><summary>' . esc_html__( 'Correcciones pendientes de aprobación', 'taxocommerce-vocabulary-pro' ) . ' (' . esc_html( (string) count( $preview['plan'] ) ) . ')</summary>';
            foreach ( $preview['plan'] as $product ) {
                echo '<details><summary>#' . esc_html( (string) $product['product_id'] ) . ' — ' . esc_html( (string) count( $product['changes'] ) ) . '</summary><pre style="white-space:pre-wrap">';
                echo esc_html( (string) wp_json_encode( $product['changes'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
                echo '</pre></details>';
            }
            echo '</details>';
            self::form( 'apply', false, $origin, $run, $group, $offset );
            echo '<input type="hidden" name="correction_fingerprint" value="' . esc_attr( $preview['fingerprint'] ) . '">';
            echo '<p><label><input type="checkbox" name="correction_confirm" value="1" required> ' . esc_html__( 'He revisado las correcciones y autorizo su aplicación al inventario.', 'taxocommerce-vocabulary-pro' ) . '</label></p>';
            submit_button( __( 'Aplicar correcciones aprobadas', 'taxocommerce-vocabulary-pro' ) );
            echo '</form>';
        }
        $result = get_transient( self::key( 'result', $origin ) );
        if ( is_array( $result ) ) {
            echo '<details open><summary>' . esc_html__( 'Resultado de las correcciones', 'taxocommerce-vocabulary-pro' ) . '</summary><pre style="white-space:pre-wrap">' . esc_html( (string) wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) ) . '</pre></details>';
        }
    }

    private static function redirect( $message, $origin = 'semantic-ai', $group = '', $offset = 0 ) {
        set_transient( self::key( 'notice', $origin ), $message, MINUTE_IN_SECONDS );
        $args = 'audit' === $origin ? array( 'page' => 'taxocommerce-auditor', 'auditor_scope' => 'products' ) : array( 'page' => 'taxocommerce-vocabulary-pro', 'tab' => 'semantic-ai' );
        if ( 'audit' === $origin && '' !== $group ) {
            $args['audit_group'] = $group;
            $args['audit_review_offset'] = $offset;
        }
        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Permisos insuficientes.', 'taxocommerce-vocabulary-pro' ) );
        }
        check_admin_referer( self::ACTION );
        $intent = isset( $_POST['correction_intent'] ) && is_string( $_POST['correction_intent'] ) ? sanitize_key( wp_unslash( $_POST['correction_intent'] ) ) : '';
        $origin = isset( $_POST['correction_origin'] ) && is_string( $_POST['correction_origin'] ) && 'audit' === sanitize_key( wp_unslash( $_POST['correction_origin'] ) ) ? 'audit' : 'semantic-ai';
        $run = 'audit' === $origin && isset( $_POST['correction_run'] ) && is_string( $_POST['correction_run'] ) ? sanitize_text_field( wp_unslash( $_POST['correction_run'] ) ) : '';
        $group = 'audit' === $origin && isset( $_POST['correction_group'] ) && is_string( $_POST['correction_group'] ) ? sanitize_key( wp_unslash( $_POST['correction_group'] ) ) : '';
        $offset = 'audit' === $origin && isset( $_POST['correction_offset'] ) && is_scalar( $_POST['correction_offset'] ) ? absint( wp_unslash( $_POST['correction_offset'] ) ) : 0;
        if ( 'audit' === $origin && ! self::selection( $origin, $run, $group, $offset ) ) {
            self::redirect( self::error( 'audit_changed' )->get_error_message(), $origin, $group, $offset );
        }
        if ( 'model' === $intent ) {
            $model = self::model( $origin, $run, $group, $offset );
            if ( is_wp_error( $model ) ) {
                self::redirect( $model->get_error_message(), $origin, $group, $offset );
            }
            $json = wp_json_encode( $model, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
            if ( ! is_string( $json ) || strlen( $json ) > 8388608 ) {
                self::redirect( self::error( 'model_size' )->get_error_message(), $origin, $group, $offset );
            }
            nocache_headers();
            header( 'Content-Type: application/json; charset=utf-8' );
            header( 'Content-Disposition: attachment; filename="taxocommerce-corrections-model-' . count( $model['sources'] ) . '.json"' );
            echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Downloaded JSON, generated by wp_json_encode.
            exit;
        }
        if ( 'preview' === $intent ) {
            delete_transient( self::key( 'preview', $origin ) );
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validate PHP upload origin and size; JSON contents are strictly validated by plan().
            $upload = isset( $_FILES['corrections_json'] ) && is_array( $_FILES['corrections_json'] ) ? $_FILES['corrections_json'] : array();
            $tmp = isset( $upload['tmp_name'] ) && is_string( $upload['tmp_name'] ) ? $upload['tmp_name'] : '';
            if ( UPLOAD_ERR_OK !== ( $upload['error'] ?? null ) || ! is_uploaded_file( $tmp ) || empty( $upload['size'] ) || absint( $upload['size'] ) > self::MAX_BYTES ) {
                self::redirect( self::error( 'upload_max_2MiB' )->get_error_message(), $origin, $group, $offset );
            }
            $raw = file_get_contents( $tmp, false, null, 0, self::MAX_BYTES + 1 );
            $doc = is_string( $raw ) && strlen( $raw ) <= self::MAX_BYTES ? json_decode( $raw, true, 32 ) : null;
            $plan = self::plan( $doc, self::selection( $origin, $run, $group, $offset ) );
            if ( is_wp_error( $plan ) ) {
                self::redirect( $plan->get_error_message(), $origin, $group, $offset );
            }
            if ( ! $plan ) {
                self::redirect( __( 'No hay correcciones para aplicar.', 'taxocommerce-vocabulary-pro' ), $origin, $group, $offset );
            }
            $fingerprint = self::hash( array( $doc, $plan ) );
            if ( '' === $fingerprint || ! set_transient( self::key( 'preview', $origin ), array( 'document' => $doc, 'plan' => $plan, 'fingerprint' => $fingerprint, 'audit_run' => $run, 'audit_group' => $group, 'audit_offset' => $offset ), 30 * MINUTE_IN_SECONDS ) ) {
                self::redirect( self::error( 'preview_storage' )->get_error_message(), $origin, $group, $offset );
            }
            self::redirect( __( 'Simulación terminada: cero consultas y cero créditos utilizados.', 'taxocommerce-vocabulary-pro' ), $origin, $group, $offset );
        }
        if ( 'apply' === $intent ) {
            $fingerprint = isset( $_POST['correction_fingerprint'] ) && is_string( $_POST['correction_fingerprint'] ) ? sanitize_text_field( wp_unslash( $_POST['correction_fingerprint'] ) ) : '';
            $confirm = isset( $_POST['correction_confirm'] ) && is_string( $_POST['correction_confirm'] ) ? sanitize_key( wp_unslash( $_POST['correction_confirm'] ) ) : '';
            $preview = get_transient( self::key( 'preview', $origin ) );
            if ( '1' !== $confirm || ! is_array( $preview ) || ( 'audit' === $origin && ( $run !== ( $preview['audit_run'] ?? '' ) || $group !== ( $preview['audit_group'] ?? '' ) || $offset !== ( $preview['audit_offset'] ?? 0 ) ) ) || '' === $fingerprint || ! hash_equals( $preview['fingerprint'], $fingerprint ) ) {
                self::redirect( self::error( 'approval' )->get_error_message(), $origin, $group, $offset );
            }
            $guard = TCV_Classifier_Batch::acquire_write_guard();
            if ( ! $guard ) {
                self::redirect( self::error( 'write_guard' )->get_error_message(), $origin, $group, $offset );
            }
            $message = '';
            try {
                $plan = self::plan( $preview['document'], self::selection( $origin, $run, $group, $offset ) );
                if ( is_wp_error( $plan ) || ! $plan || ! hash_equals( $fingerprint, self::hash( array( $preview['document'], $plan ) ) ) || ! self::transactional() ) {
                    $message = self::error( 'preview_changed_or_storage_not_transactional' )->get_error_message();
                } else {
                    delete_transient( self::key( 'preview', $origin ) );
                    $result = array( 'run_id' => wp_generate_uuid4(), 'status' => 'processing', 'total' => count( $plan ), 'applied' => array(), 'failed' => null, 'pending' => array_column( $plan, 'product_id' ) );
                    if ( 'audit' === $origin ) {
                        $result['source_run_id'] = $run;
                    }
                    set_transient( self::key( 'result', $origin ), $result, DAY_IN_SECONDS );
                    foreach ( $plan as $product ) {
                        $applied = self::apply_product( $product, $result['run_id'] );
                        if ( is_wp_error( $applied ) ) {
                            $result['failed'] = array( 'product_id' => $product['product_id'], 'message' => $applied->get_error_message() );
                            break;
                        }
                        $result['applied'][] = $product['product_id'];
                        array_shift( $result['pending'] );
                        set_transient( self::key( 'result', $origin ), $result, DAY_IN_SECONDS );
                    }
                    $result['status'] = $result['failed'] ? 'stopped' : 'completed';
                    set_transient( self::key( 'result', $origin ), $result, DAY_IN_SECONDS );
                    $message = __( 'Resultado de las correcciones', 'taxocommerce-vocabulary-pro' ) . ': ' . count( $result['applied'] ) . '/' . $result['total'];
                }
            } finally {
                TCV_Classifier_Batch::release_write_guard( $guard );
            }
            self::redirect( $message, $origin, $group, $offset );
        }
        self::redirect( self::error( 'intent' )->get_error_message(), $origin, $group, $offset );
    }
}
