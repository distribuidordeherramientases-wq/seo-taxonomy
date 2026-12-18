<?php
/**
 * Standalone local semantic extractor, adapted from the former classifier.
 *
 * @package TaxoCommerce_Vocabulary
 */
defined( 'ABSPATH' ) || exit;

final class TCV_Extractor {
    public static function normalize( $text ) {
        $text = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' );
        $text = remove_accents( $text );
        $text = mb_strtolower( $text, 'UTF-8' );
        $text = preg_replace( '/[^a-z0-9º°+\/._-]+/u', ' ', $text );
        return trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
    }

    /** Source-specific normalized text and original text for numeric extraction. */
    public static function context( $values ) {
        $raw = array();
        $segments = array();
        foreach ( array( 'title', 'excerpt', 'content', 'categories', 'tags', 'brands', 'sku', 'supplier', 'attributes' ) as $field ) {
            $value = isset( $values[ $field ] ) ? (string) $values[ $field ] : '';
            $raw[ $field ] = mb_substr( $value, 0, 18000, 'UTF-8' );
            $segments[ $field ] = self::normalize( $raw[ $field ] );
        }
        $parts = preg_split( '/\s+[\x{2013}\x{2014}|-]\s+|:\s+/u', $raw['title'], 2 );
        $segments['identity'] = self::normalize( isset( $parts[0] ) ? $parts[0] : $raw['title'] );
        return array( 'raw' => $raw, 'segments' => $segments, 'concept_sets' => self::concept_sets( $segments ) );
    }

    private static function concepts( $text ) {
        $stop = array_fill_keys( array( 'de', 'del', 'la', 'el', 'las', 'los', 'para',
            'por', 'con', 'sin', 'y', 'o', 'un', 'una', 'en', 'tipo', 'modelo',
            'producto', 'productos', 'profesional', 'nuevo', 'universal' ), true );
        $aliases = array(
            'coche' => 'vehiculo', 'coches' => 'vehiculo', 'automovil' => 'vehiculo',
            'vehiculos' => 'vehiculo', 'autos' => 'vehiculo', 'diagnosis' => 'diagnostico',
            'brocas' => 'broca', 'taladrado' => 'perforacion', 'taladrar' => 'perforacion',
            'perforar' => 'perforacion', 'concreto' => 'hormigon',
            'cristal' => 'vidrio', 'glass' => 'vidrio', 'radial' => 'amoladora',
            'esmeriladora' => 'amoladora', 'azulejos' => 'ceramica',
            'sds+' => 'sdsplus', 'sds-plus' => 'sdsplus', 'obd2' => 'obd',
            'obdii' => 'obd', 'voltaje' => 'tension', 'inóx' => 'inoxidable',
        );
        $text = str_replace( array( '/', '+', '.', '_' ), ' ', self::normalize( $text ) );
        $tokens = preg_split( '/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
        $out = array();
        foreach ( (array) $tokens as $token ) {
            if ( strlen( $token ) < 2 || isset( $stop[ $token ] ) ) {
                continue;
            }
            if ( isset( $aliases[ $token ] ) ) {
                $token = $aliases[ $token ];
            } elseif ( strlen( $token ) > 4 && preg_match( '/[aeiou]s$/', $token ) ) {
                $token = substr( $token, 0, -1 );
            }
            $out[] = $token;
        }
        return array_values( array_unique( $out ) );
    }

    /** Prepare the source token sets once per product, not once per label. */
    private static function concept_sets( $segments ) {
        $sets = array();
        foreach ( (array) $segments as $source => $text ) {
            $sets[ $source ] = array_fill_keys( self::concepts( $text ), true );
        }
        return $sets;
    }

    /** Rank a canonical label; never create or assign a WordPress term. */
    public static function score( $label, $context ) {
        $needle = self::concepts( $label );
        if ( ! $needle ) {
            return array( 'score' => 0.0, 'evidence' => array() );
        }
        $weights = array( 'identity' => 1.0, 'title' => 1.0, 'brands' => 0.94,
            'supplier' => 0.9, 'tags' => 0.88, 'attributes' => 0.92, 'excerpt' => 0.8,
            'categories' => 0.76, 'content' => 0.64 );
        $segments = isset( $context['segments'] ) ? $context['segments'] : array();
        $sets = isset( $context['concept_sets'] ) ? $context['concept_sets'] : self::concept_sets( $segments );
        $hits = 0;
        $sum = 0.0;
        $evidence = array();
        foreach ( $needle as $token ) {
            $best = 0.0;
            $source_name = '';
            foreach ( $weights as $source => $weight ) {
                if ( isset( $sets[ $source ][ $token ] ) && $weight > $best ) {
                    $best = $weight;
                    $source_name = $source;
                }
            }
            if ( $best > 0 ) {
                ++$hits;
                $sum += $best;
                $evidence[] = array( 'source' => $source_name, 'matched' => $token );
            }
        }
        if ( ! $hits ) {
            return array( 'score' => 0.0, 'evidence' => array() );
        }
        $exact = false;
        $phrase = self::normalize( $label );
        foreach ( $segments as $source => $text ) {
            if ( '' !== $phrase && false !== strpos( ' ' . $text . ' ', ' ' . $phrase . ' ' ) ) {
                $exact = true;
                $evidence[] = array( 'source' => $source, 'matched' => $phrase );
                break;
            }
        }
        $coverage = $sum / count( $needle );
        $title_hits = count( array_intersect( $needle, array_keys( $sets['title'] ?? array() ) ) );
        $score = 0.08 + 0.68 * $coverage + 0.14 * ( $title_hits / count( $needle ) ) + ( $exact ? 0.10 : 0.0 );
        if ( $hits < count( $needle ) ) {
            $score *= $hits / count( $needle );
        }
        return array( 'score' => round( min( 1.0, $score ), 4 ), 'evidence' => $evidence );
    }

    /**
     * Rank live canonical candidates deterministically. Keep source evidence
     * and omit unrelated labels. The prepared product context is reused.
     */
    public static function rank( $rows, $context, $limit = 4 ) {
        if ( ! isset( $context['concept_sets'] ) ) {
            $context['concept_sets'] = self::concept_sets( $context['segments'] ?? array() );
        }
        $out = array();
        foreach ( (array) $rows as $row ) {
            if ( empty( $row['id'] ) || empty( $row['label'] ) ) {
                continue;
            }
            $match = self::score( $row['label'], $context );
            if ( $match['score'] <= 0 ) {
                continue;
            }
            $out[] = array_merge( $row, $match );
        }
        usort( $out, static function ( $a, $b ) {
            $order = $b['score'] <=> $a['score'];
            return $order ?: ( absint( $a['id'] ) <=> absint( $b['id'] ) );
        } );
        return array_slice( $out, 0, min( 100, max( 1, absint( $limit ) ) ) );
    }

    /**
     * A native WooCommerce field is eligible only when its own name is an
     * exact match for the canonical field and it has one non-variation value.
     * Text mentioning an accessory, material or battery is NOT such evidence.
     */
    public static function native_field( $names, $context ) {
        $names = array_map( array( __CLASS__, 'normalize' ), $names );
        $matches = array();
        foreach ( (array) ( $context['native_pairs'] ?? array() ) as $pair ) {
            if ( ! in_array( self::normalize( $pair['name'] ?? '' ), $names, true ) ) {
                continue;
            }
            if ( empty( $pair['single'] ) || 1 !== count( $pair['values'] ?? array() ) ) {
                return array( 'reason' => 'multiple_or_variable_native_values' );
            }
            $value = trim( (string) $pair['values'][0] );
            if ( '' === $value ) {
                return array( 'reason' => 'empty_native_value' );
            }
            $matches[] = array( 'name' => (string) $pair['name'], 'value' => $value );
        }
        if ( ! $matches ) {
            return array( 'reason' => 'no_exact_native_field' );
        }
        if ( 1 !== count( array_unique( array_column( $matches, 'value' ) ) ) ) {
            return array( 'reason' => 'conflicting_native_values', 'fields' => $matches );
        }
        return array( 'value' => $matches[0]['value'], 'fields' => $matches );
    }

    /** Evidence of identity, not merely the occurrence of a word in text. */
    public static function identity_support( $label, $group, $context ) {
        $needle = self::normalize( $label );
        if ( '' === $needle ) {
            return '';
        }
        $field = self::native_field( array( $group ), $context );
        if ( isset( $field['value'] ) && self::normalize( $field['value'] ) === $needle ) {
            return 'exact_named_native_field';
        }
        if ( ! in_array( $group, array( 'tipo', 'subtipo' ), true ) ) {
            return '';
        }
        $title = self::normalize( $context['raw']['title'] ?? '' );
        foreach ( (array) ( $context['brand_names'] ?? array() ) as $brand ) {
            $brand = self::normalize( $brand );
            if ( '' !== $brand && 0 === strpos( $title, $brand . ' ' ) ) {
                $title = trim( substr( $title, strlen( $brand ) ) );
                break;
            }
        }
        // "Soporte para taladro" is not a taladro. Negated/compatibility
        // text elsewhere in a title cannot establish the primary identity.
        return $title === $needle || 0 === strpos( $title, $needle . ' ' ) ? 'exact_title_identity_prefix' : '';
    }

    /**
     * Strict initial automatic attribute policy. Only copy a single explicit
     * native field to the existing canonical master; no unit conversion, range
     * interpretation, fuzzy label or free-text inference is authorized.
     */
    public static function native_attribute( $attribute, $terms, $context ) {
        $field = self::native_field( array( $attribute['nombre'], str_replace( array( '_', '-' ), ' ', $attribute['slug'] ) ), $context );
        if ( ! isset( $field['value'] ) ) {
            return array( 'reason' => $field['reason'], 'fields' => $field['fields'] ?? array() );
        }
        $raw = $field['value'];
        $candidate = array(
            'attribute_id' => absint( $attribute['id'] ), 'attribute' => (string) $attribute['nombre'],
            'confidence' => 0.99, 'source' => 'native_named_attribute',
            'auto_evidence' => array( 'policy' => 'native_exact_single_v1', 'fields' => $field['fields'] ),
        );
        if ( 'termino' === $attribute['tipo'] ) {
            $matches = array_values( array_filter( (array) $terms, static function ( $term ) use ( $raw ) {
                return self::normalize( $term['label'] ) === self::normalize( $raw );
            } ) );
            if ( 1 !== count( $matches ) ) {
                return array( 'reason' => 'no_unique_canonical_value', 'fields' => $field['fields'] );
            }
            $candidate['term_id'] = absint( $matches[0]['id'] );
            $candidate['value'] = (string) $matches[0]['label'];
        } elseif ( 'numero' === $attribute['tipo'] ) {
            $base = trim( (string) ( $attribute['unidad_base'] ?? '' ) );
            // DECIMAL(20,6): at most 14 integer and six fractional digits.
            if ( '' === $base || ! preg_match( '/^([0-9]{1,14}(?:[.,][0-9]{1,6})?)\s*' . preg_quote( $base, '/' ) . '$/uD', $raw, $m ) ) {
                return array( 'reason' => 'native_value_not_exact_base_unit', 'fields' => $field['fields'] );
            }
            $candidate['value'] = str_replace( ',', '.', $m[1] );
            $candidate['unit'] = $base;
        } else {
            return array( 'reason' => 'unsupported_automatic_attribute_type', 'fields' => $field['fields'] );
        }
        return array( 'candidate' => $candidate );
    }

    /** Any disagreement with the independent local extraction blocks writing. */
    public static function same_attribute_value( $a, $b ) {
        if ( isset( $a['term_id'] ) || isset( $b['term_id'] ) ) {
            return ! empty( $a['term_id'] ) && absint( $a['term_id'] ) === absint( $b['term_id'] ?? 0 );
        }
        return isset( $a['value'], $b['value'], $a['unit'], $b['unit'] ) &&
            is_numeric( $a['value'] ) && is_numeric( $b['value'] ) &&
            abs( (float) $a['value'] - (float) $b['value'] ) < 0.0000001 &&
            trim( (string) $a['unit'] ) === trim( (string) $b['unit'] );
    }

    /**
     * Controlled technical attributes: existing active terms and aliases only.
     * Keeps the matched source as auditable evidence.
     */
    public static function controlled( $attribute, $terms, $aliases, $context ) {
        $best = null;
        foreach ( (array) $terms as $term ) {
            $id = absint( $term['id'] );
            $variants = array_merge(
                array( $term['label'] ),
                isset( $aliases[ $id ] ) ? $aliases[ $id ] : array()
            );
            foreach ( $variants as $variant ) {
                $phrase = self::normalize( $variant );
                if ( '' === $phrase ) {
                    continue;
                }
                foreach ( array( 'title' => 0.98, 'brands' => 0.96, 'supplier' => 0.94,
                    'tags' => 0.92, 'attributes' => 0.96, 'excerpt' => 0.88, 'content' => 0.80,
                    'categories' => 0.76 ) as $source => $confidence ) {
                    $text = isset( $context['segments'][ $source ] ) ? $context['segments'][ $source ] : '';
                    if ( false === strpos( ' ' . $text . ' ', ' ' . $phrase . ' ' ) ) {
                        continue;
                    }
                    if ( null === $best || $confidence > $best['confidence'] ) {
                        $best = array(
                            'attribute_id' => absint( $attribute['id'] ),
                            'attribute' => (string) $attribute['nombre'],
                            'term_id' => $id,
                            'value' => (string) $term['label'],
                            'confidence' => $confidence,
                            'source' => $source,
                            'matched' => (string) $variant,
                        );
                    }
                }
            }
        }
        return $best;
    }

    /**
     * Explicit technical quantities, as defined by the original classifier.
     * Generic units such as kg/mm require an attribute name to avoid confusing
     * a weight, a load limit or an unrelated dimension.
     */
    public static function numeric( $attribute, $context ) {
        $slug = sanitize_key( (string) $attribute['slug'] );
        $rules = array(
            'tension' => array( array( 'voltaje', 'tensión', 'voltage' ), array( 'v' ) ),
            'potencia' => array( array( 'power' ), array( 'kw', 'w' ) ),
            'capacidad_bateria' => array( array( 'capacidad de batería', 'battery capacity' ), array( 'mah', 'ah' ) ),
            'par' => array( array( 'par máximo', 'torque' ), array( 'n·m', 'n-m', 'nm' ) ),
            'presion' => array( array( 'presión', 'pressure' ), array( 'mpa', 'bar', 'psi' ) ),
            'diametro' => array( array( 'diámetro', 'diametro' ), array( 'mm', 'cm', 'm' ) ),
            'longitud' => array( array( 'largo', 'length' ), array( 'mm', 'cm', 'm' ) ),
            'anchura' => array( array( 'ancho', 'width' ), array( 'mm', 'cm', 'm' ) ),
            'altura' => array( array( 'alto', 'height' ), array( 'mm', 'cm', 'm' ) ),
            'peso' => array( array( 'weight' ), array( 'kg', 'g', 'lb' ) ),
            'carga_maxima' => array( array( 'carga máxima', 'capacidad de carga' ), array( 'kg', 'g', 'lb', 't' ) ),
            'numero_piezas' => array( array( 'piezas', 'kit de', 'set de' ), array( 'piezas', 'ud', 'uds' ) ),
            'frecuencia' => array( array( 'frequency' ), array( 'ghz', 'mhz', 'khz', 'hz' ) ),
            'caudal' => array( array( 'flujo' ), array( 'l/min', 'cfm' ) ),
            'nivel_sonoro' => array( array( 'ruido' ), array( 'db' ) ),
        );
        $rule = isset( $rules[ $slug ] ) ? $rules[ $slug ] : array( array(), array() );
        $labels = array_merge( array( $attribute['nombre'], str_replace( '_', ' ', $slug ) ), $rule[0] );
        $unit_names = array_unique( array_filter( array_merge( $rule[1], array( $attribute['unidad_base'] ) ) ) );
        $unit_parts = array();
        foreach ( $unit_names as $unit ) {
            $unit_parts[] = preg_quote( (string) $unit, '/' );
        }
        usort( $unit_parts, static function ( $a, $b ) { return strlen( $b ) - strlen( $a ); } );
        $units = implode( '|', $unit_parts );
        if ( '' === $units ) {
            return null;
        }
        foreach ( array( 'title' => 0.99, 'attributes' => 0.98, 'supplier' => 0.95, 'excerpt' => 0.91,
            'content' => 0.84 ) as $source => $confidence ) {
            $text = isset( $context['raw'][ $source ] ) ? $context['raw'][ $source ] : '';
            if ( '' === $text ) {
                continue;
            }
            if ( 'diametro' === $slug &&
                preg_match( '/(?:Ø|ø|⌀|di[aá]metro)\s*[:=]?\s*(\d+(?:[.,]\d+)?)\s*(mm|cm|m)\b/iu', $text, $m ) ) {
                return self::quantity( $attribute, $m[1], $m[2], $source, $confidence );
            }
            if ( 'numero_piezas' === $slug &&
                preg_match( '/\b(?:set|juego|kit|pack)\s+(?:de\s+)?(\d{1,4})\b/iu', $text, $m ) ) {
                return self::quantity( $attribute, $m[1], 'ud', $source, $confidence );
            }
            foreach ( $labels as $label ) {
                $name = trim( (string) $label );
                if ( '' === $name ) {
                    continue;
                }
                if ( preg_match( '/(?:^|[^\p{L}])' . preg_quote( $name, '/' ) .
                    '\s*[:=]?\s*(\d+(?:[.,]\d+)?)\s*(' . $units . ')\b/iu', $text, $m ) ) {
                    return self::quantity( $attribute, $m[1], $m[2], $source, $confidence );
                }
            }
            $distinct = array( 'tension', 'potencia', 'capacidad_bateria', 'par',
                'presion', 'frecuencia', 'caudal', 'nivel_sonoro' );
            if ( in_array( $slug, $distinct, true ) &&
                preg_match( '/\b(\d+(?:[.,]\d+)?)\s*(' . $units . ')\b/iu', $text, $m ) ) {
                return self::quantity( $attribute, $m[1], $m[2], $source, max( 0.76, $confidence - 0.06 ) );
            }
        }
        return null;
    }

    private static function quantity( $attribute, $number, $unit, $source, $confidence ) {
        $number = str_replace( ',', '.', (string) $number );
        $unit = trim( (string) $unit );
        $display = array( 'v' => 'V', 'w' => 'W', 'kw' => 'kW', 'ah' => 'Ah',
            'mah' => 'mAh', 'nm' => 'N·m', 'db' => 'dB', 'hz' => 'Hz' );
        $key = strtolower( str_replace( array( ' ', '·', '-' ), '', $unit ) );
        if ( isset( $display[ $key ] ) ) {
            $unit = $display[ $key ];
        }
        return array(
            'attribute_id' => absint( $attribute['id'] ),
            'attribute' => (string) $attribute['nombre'],
            'value' => $number,
            'unit' => $unit,
            'confidence' => $confidence,
            'source' => $source,
            'evidence' => array( 'number' => $number, 'unit' => $unit, 'source' => $source ),
        );
    }



    /**
     * Independent review-only discovery. Named fields are evidence, not
     * master records. Do not copy variable or contradictory values.
     */
    public static function review_fields( $context, $attributes = array() ) {
        $definitions = array(
            'tension' => array( 'Voltage', 'voltaje', 'tension', 'spannung', 'tension electrique', 'spanning', 'voltage' ),
            'potencia' => array( 'Power', 'potencia', 'power', 'rated power', 'puissance', 'leistung', 'vermogen' ),
            'capacidad' => array( 'Capacity', 'capacidad', 'capacity', 'capacite', 'kapazitat', 'inhoud' ),
            'frecuencia' => array( 'Frequency', 'frecuencia', 'frequency', 'frequence', 'frequenz', 'frequentie' ),
            'peso' => array( 'Weight', 'peso', 'weight', 'net weight', 'poids', 'gewicht' ),
            'longitud' => array( 'Length', 'longitud', 'largo', 'length', 'longueur', 'lange', 'lengte' ),
            'anchura' => array( 'Width', 'anchura', 'ancho', 'width', 'largeur', 'breite', 'breedte' ),
            'altura' => array( 'Height', 'altura', 'alto', 'height', 'hauteur', 'hohe', 'hoogte' ),
            'material' => array( 'Material', 'material', 'materiau', 'werkstoff', 'materiaal' ),
            'capacidad_bateria' => array( 'Battery capacity', 'capacidad de bateria', 'battery capacity', 'capacite batterie', 'akkukapazitat', 'accucapaciteit' ),
            'temperatura' => array( 'Temperature', 'temperatura', 'temperature', 'temperatur' ),
            'presion' => array( 'Pressure', 'presion', 'pressure', 'pression', 'druck', 'druk' ),
        );
        $by_name = array();
        foreach ( $definitions as $key => $names ) {
            foreach ( $names as $name ) {
                $by_name[ self::normalize( $name ) ] = $key;
            }
        }
        $master_types = array();
        foreach ( $attributes as $attribute ) {
            $key = str_replace( '-', '_', (string) $attribute['slug'] );
            $master_types[ $key ] = $attribute['tipo'];
            foreach ( array( $attribute['nombre'], str_replace( array( '-', '_' ), ' ', $attribute['slug'] ) ) as $name ) {
                $by_name[ self::normalize( $name ) ] = $key;
            }
        }
        $fields = array();
        $blocked = array();
        $add = static function ( $name, $value, $source ) use ( &$fields, &$blocked, $by_name, $definitions, $master_types ) {
            $name = trim( sanitize_text_field( $name ) );
            $value = trim( sanitize_text_field( $value ) );
            $normalized = self::normalize( $name );
            if ( ! preg_match( '/^[\p{L}][\p{L}\p{N} ()\/_-]{1,59}$/uD', $name ) ||
                '' === $value || mb_strlen( $value, 'UTF-8' ) > 100 ||
                preg_match( '/^(?:sku|model|modelo|brand|marca|manufacturer|supplier|price|precio|stock|shipping|description|title|type|tipo|product type|item model number|ean|upc|url|warranty|garantia|package contents)$/iD', $normalized ) ||
                preg_match( '/https?:|[<>]|\b(?:or|oder|ou|o)\b/i', $value ) ) {
                return;
            }
            $key = $by_name[ $normalized ] ?? str_replace( '-', '_', sanitize_title( $name ) );
            if ( '' === $key || strlen( $key ) > 80 || isset( $blocked[ $key ] ) ) {
                return;
            }
            $field = array( 'slug' => $key, 'name' => $definitions[ $key ][0] ?? $name, 'value' => $value,
                'type' => 'texto', 'unit' => '', 'source' => $source, 'field' => $name, 'raw' => $value );
            if ( preg_match( '/^([0-9]{1,14}(?:[.,][0-9]{1,6})?)\s*(V|W|kW|Hz|kHz|mAh|Ah|mL|L|gal|qt|kg|g|lb|oz|mm|cm|m|in|ft|psi|bar|MPa|°C|°F|rpm|N·m|dB)$/iuD', $value, $match ) ) {
                $field['type'] = 'numero';
                $field['value'] = str_replace( ',', '.', $match[1] );
                $field['unit'] = $match[2];
            }
            if ( 'numero' === ( $master_types[ $key ] ?? '' ) && preg_match( '/^\d+(?:[.,]\d+)?$/D', $value ) ) {
                $field['type'] = 'numero';
                $field['value'] = str_replace( ',', '.', $value );
            }
            if ( isset( $fields[ $key ] ) && ( self::normalize( $fields[ $key ]['value'] ) !== self::normalize( $field['value'] ) ||
                self::normalize( $fields[ $key ]['unit'] ) !== self::normalize( $field['unit'] ) ) ) {
                unset( $fields[ $key ] );
                $blocked[ $key ] = true;
                return;
            }
            if ( ! isset( $fields[ $key ] ) ) {
                $fields[ $key ] = $field;
            }
        };
        foreach ( (array) ( $context['native_pairs'] ?? array() ) as $pair ) {
            $name = (string) ( $pair['name'] ?? '' );
            $key = $by_name[ self::normalize( $name ) ] ?? str_replace( '-', '_', sanitize_title( $name ) );
            if ( empty( $pair['single'] ) || 1 !== count( $pair['values'] ?? array() ) ) {
                $blocked[ $key ] = true;
                unset( $fields[ $key ] );
                continue;
            }
            $add( $name, (string) $pair['values'][0], 'native_named_attribute' );
        }
        foreach ( array( 'excerpt', 'content' ) as $source ) {
            $raw = $context['raw'][ $source ] ?? '';
            // Respect explicit specification boundaries, including table cells.
            $raw = preg_replace( '~</(?:td|th)>\s*<(?:td|th)\b[^>]*>~i', ': ', $raw );
            $raw = preg_replace( '~</(?:li|p|tr|div)>|<br\s*/?>~i', "\n", $raw );
            $raw = html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' );
            foreach ( preg_split( '/[\r\n;]+/u', $raw ) as $line ) {
                if ( preg_match( '/^\s*([\p{L}][\p{L}\p{N} ()\/_-]{1,59})\s*[:=]\s*([^:\r\n]{1,100})\s*$/uD', $line, $match ) ) {
                    $name = self::normalize( $match[1] );
                    // Arbitrary specification names are supported when the
                    // value is a quantity; free text needs a known field name.
                    if ( isset( $by_name[ $name ] ) || preg_match( '/^\s*\d+(?:[.,]\d+)?\s*[\p{L}°·]+\s*$/uD', $match[2] ) ) {
                        $add( $match[1], $match[2], $source );
                    }
                }
            }
        }
        // Unambiguous units in the identity itself can stand without a name.
        $title = $context['raw']['title'] ?? '';
        foreach ( array( 'Voltage' => 'V', 'Power' => 'kW|W', 'Frequency' => 'Hz|kHz', 'Battery capacity' => 'mAh|Ah' ) as $name => $units ) {
            if ( preg_match_all( '/(?<![\d.,-])(\d+(?:[.,]\d+)?)\s*(' . $units . ')\b/iu', $title, $matches, PREG_SET_ORDER ) ) {
                foreach ( $matches as $match ) {
                    $add( $name, $match[1] . ' ' . $match[2], 'title' );
                }
            }
        }
        return $fields;
    }

    /** Explicit identity candidates, independent of the canonical table. */
    public static function review_identity( $group, $context ) {
        $names = array(
            'tipo' => array( 'tipo', 'type', 'product type', 'type de produit', 'produkttyp', 'producttype' ),
            'subtipo' => array( 'subtipo', 'subtype', 'sous type', 'untertyp' ),
            'aplicacion' => array( 'aplicacion', 'application', 'intended use', 'anwendung', 'toepassing' ),
            'rol' => array( 'rol', 'role', 'function', 'funktion' ),
            'plataforma' => array( 'plataforma', 'platform', 'plateforme', 'plattform' ),
        );
        $field = self::native_field( $names[ $group ] ?? array(), $context );
        $label = $field['value'] ?? '';
        $source = 'native_named_attribute';
        if ( '' === $label && 'tipo' === $group ) {
            $title = wp_strip_all_tags( $context['raw']['title'] ?? '' );
            $parts = preg_split( '/\s+(?:for|with|compatible with|para|con|pour|avec|fur|mit|voor|met)\s+|[,;|]/iu', $title, 2 );
            $identity = trim( $parts[0] ?? '' );
            // Generic product identity phrases; do not infer a type from a
            // compatible accessory or from individual overlapping tokens.
            $patterns = array(
                'Ice maker' => 'ice maker(?: machine)?|ice machine',
                'Deep fryer' => 'deep fryer',
                'Food warmer' => 'food warmer',
                'Immersion blender' => 'immersion blender',
                'Electric griddle' => 'electric griddle',
                'Electric cooktop' => 'electric cooktop',
                'Rotisserie grill' => 'rotisserie grill',
                'Meat grinder' => 'meat grinder',
                'Vacuum sealer bags' => 'vacuum sealer bags',
                'Vacuum sealer' => 'vacuum sealer',
                'Coffee percolator' => 'percolator coffee pot|coffee percolator',
                'Refrigerator' => 'refrigerator',
                'Food mixer' => 'food mixer',
            );
            foreach ( $patterns as $concept => $pattern ) {
                if ( preg_match( '/\b(?:' . $pattern . ')\b/iu', $identity ) &&
                    ! preg_match( '/\b(?:replacement|spare|accessor(?:y|ies)|parts?|cover|filter|soporte|repuesto)\b/iu', $identity ) ) {
                    $label = $concept;
                    $source = 'title';
                    break;
                }
            }
        }
        if ( ! preg_match( '/^[\p{L}][\p{L}\p{N} \/+_-]{1,79}$/uD', $label ) ) {
            return null;
        }
        return array( 'group' => $group, 'vocabulary_id' => 0, 'label' => $label, 'confidence' => 0.9,
            'state' => 'review', 'new_term' => true,
            'evidence' => array( 'source' => $source, 'reason' => 'missing_canonical_term', 'discovery_policy' => 'explicit_identity_v1' ) );
    }

    /**
     * Detect a missing canonical concept, following the old novelty guard:
     * only one review proposal, never create a vocabulary term automatically.
     */
    public static function discover( $group, $context, $existing = array() ) {
        $raw = isset( $context['raw'] ) ? $context['raw'] : array();
        $title = isset( $raw['title'] ) ? trim( $raw['title'] ) : '';
        $candidate = '';
        $source = 'title';
        if ( 'tipo' === $group ) {
            $candidate = $title;
            $brand = isset( $raw['brands'] ) ? trim( $raw['brands'] ) : '';
            if ( '' !== $brand ) {
                foreach ( preg_split( '/\s*,\s*/u', $brand ) as $name ) {
                    $candidate = preg_replace( '/^' . preg_quote( $name, '/' ) . '\b[\s:–—-]*/iu', '', $candidate );
                }
            }
            $candidate = preg_replace( '/^(?:set|juego|pack|lote)\s+de\s+\d+\s+/iu', '', $candidate );
            $candidate = preg_replace( '/^(?:kit|set|juego|pack)\s+/iu', '', $candidate );
            $parts = preg_split( '/\s*[;,|]\s*|\s+[–—]\s+|\s+(?:con|para|hasta|incluye|with|for|up to|includes|pour|avec|mit|für|voor|met)\s+/iu', $candidate, 2 );
            $candidate = isset( $parts[0] ) ? $parts[0] : '';
            $candidate = preg_replace( '/\s+\d+(?:[.,]\d+)?\s*(?:mm|cm|kg|v|w|kw|ah|nm|rpm)\b.*$/iu', '', $candidate );
        } elseif ( 'plataforma' === $group ) {
            $source = 'technical_platform';
            $text = implode( ' ', array( $title, isset( $raw['supplier'] ) ? $raw['supplier'] : '' ) );
            if ( preg_match( '/\b(?:SDS\s*Plus|SDS\s*Max|Starlock(?:\s*Plus|\s*Max)?|X-?LOCK|AMPShare|FLEXVOLT|M12|M18|XGT|LXT)\b/iu', $text, $match ) ) {
                $candidate = $match[0];
            }
        } elseif ( 'aplicacion' === $group ) {
            $source = 'category';
            $category = isset( $raw['categories'] ) ? $raw['categories'] : '';
            if ( preg_match( '/\b(?:perforaci[oó]n|corte|soldadura|mantenimiento|carpinter[ií]a|pintura|limpieza|jardiner[ií]a|medici[oó]n|electricidad)\b/iu', $category, $match ) ) {
                $candidate = $match[0];
            }
        }
        $candidate = trim( preg_replace( '/\s+/u', ' ', (string) $candidate ), " \t\n\r\0\x0B,.;:|–—-_" );
        if ( '' === $candidate ) {
            return null;
        }
        $tokens = preg_split( '/\s+/u', $candidate, -1, PREG_SPLIT_NO_EMPTY );
        if ( 'tipo' === $group && ( count( $tokens ) < 2 || count( $tokens ) > 7 ) ) {
            return null;
        }
        if ( strlen( $candidate ) < 3 || strlen( $candidate ) > 90 ) {
            return null;
        }
        $concepts = self::concepts( $candidate );
        foreach ( (array) $existing as $term ) {
            $other = self::concepts( isset( $term['label'] ) ? $term['label'] : '' );
            $union = count( array_unique( array_merge( $concepts, $other ) ) );
            $similarity = $union ? count( array_intersect( $concepts, $other ) ) / $union : 0;
            if ( $similarity >= 0.72 ) {
                return null;
            }
        }
        return array(
            'group' => $group,
            'vocabulary_id' => 0,
            'label' => sanitize_text_field( $candidate ),
            'confidence' => 'plataforma' === $group ? 0.88 : ( 'tipo' === $group ? 0.82 : 0.78 ),
            'state' => 'review',
            'new_term' => true,
            'evidence' => array( 'source' => $source, 'reason' => 'missing_canonical_term' ),
        );
    }

}
