<?php
/**
 * Conservative, source-backed technical facts shared by L4, L9 and runtime.
 * No catalog writes, optional plugin dependency or external service.
 *
 * @package TaxoCommerceDependiente
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Dependiente_Technical {
    const REVISION = 'technical-evidence-v1';
    const MAX_FEATURES = 20;
    const MAX_TEXT_BYTES = 262144;

    private static function plain( $text ) {
        $text = html_entity_decode( substr( (string) $text, 0, self::MAX_TEXT_BYTES ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        // Preserve boundaries of adjacent table cells and block elements.
        $text = preg_replace( '/<[^>]+>/u', ' ', $text );
        $text = wp_strip_all_tags( (string) $text );
        return trim( preg_replace( '/\s+/u', ' ', remove_accents( $text ) ) );
    }

    private static function fields() {
        return array(
            'voltage'=>'voltaje|tension(?: nominal)?|voltage|spannung|spanning',
            'power'=>'potencia(?: nominal)?|power|leistung|puissance|vermogen',
            'battery_capacity'=>'amperaje|capacidad de (?:la )?bateria|battery capacity|akkukapazitat|capacite de batterie|accucapaciteit',
            'current'=>'intensidad|corriente(?: nominal)?|current|stromstarke|amperage',
            'torque'=>'par(?: de apriete| maximo)?|torque|drehmoment|couple|koppel',
            'pressure'=>'presion(?: maxima| nominal)?|pressure|druck|pression|druk',
            'speed'=>'velocidad(?: de rotacion| maxima)?|revoluciones|rotation speed|drehzahl|vitesse de rotation|toerental',
            'frequency'=>'frecuencia|frequency|frequenz|frequence|frequentie',
            'weight'=>'peso|weight|gewicht|poids',
            'diameter'=>'diametro|diameter|durchmesser|diametre',
            'length'=>'longitud|length|lange|longueur|lengte',
            'width'=>'anchura|ancho|width|breite|largeur|breedte',
            'height'=>'altura|height|hohe|hauteur|hoogte',
        );
    }

    private static function quantity_pattern() {
        return '(\d{1,8}(?:[.,]\d{1,6})?)\s*(mAh|Ah|kW|W|kV|mV|V|mA|A|N\s*[·.]?\s*m|MPa|kPa|bar|psi|r\/?min|rpm|Hz|kg|g|mm|cm|m)(?![\p{L}\d])';
    }

    private static function quantity( $number, $unit, $field = '' ) {
        $unit = strtolower( preg_replace( '/[\s·.]+/u', '', $unit ) );
        $number = (float) str_replace( ',', '.', $number );
        $map = array(
            'v'=>array('voltage','V',1), 'kv'=>array('voltage','V',1000), 'mv'=>array('voltage','V',0.001),
            'w'=>array('power','W',1), 'kw'=>array('power','W',1000),
            'ah'=>array('battery_capacity','Ah',1), 'mah'=>array('battery_capacity','Ah',0.001),
            'a'=>array('current','A',1), 'ma'=>array('current','A',0.001),
            'nm'=>array('torque','Nm',1), 'bar'=>array('pressure','bar',1),
            'kpa'=>array('pressure','bar',0.01), 'mpa'=>array('pressure','bar',10), 'psi'=>array('pressure','psi',1),
            'rpm'=>array('speed','rpm',1), 'r/min'=>array('speed','rpm',1), 'rmin'=>array('speed','rpm',1),
            'hz'=>array('frequency','Hz',1), 'kg'=>array('weight','kg',1), 'g'=>array('weight','kg',0.001),
            'mm'=>array('dimension','mm',1), 'cm'=>array('dimension','mm',10), 'm'=>array('dimension','mm',1000),
        );
        if ( ! isset( $map[$unit] ) ) return null;
        list( $kind, $canonical, $factor ) = $map[$unit];
        if ( 'dimension' === $kind ) {
            // Bare 13 mm can be chuck size, drill diameter, length or width.
            if ( ! in_array( $field, array('diameter','length','width','height'), true ) ) return null;
            $kind = $field;
        }
        if ( $field && $field !== $kind ) return null;
        $value = rtrim( rtrim( number_format( $number * $factor, 6, '.', '' ), '0' ), '.' );
        return array( 'field'=>$kind, 'value'=>$value . ' ' . $canonical );
    }

    private static function add( &$found, $fact, $source ) {
        if ( ! $fact ) return;
        $field = $fact['field'];
        $value = $fact['value'];
        $found[$field][$value][] = $source;
    }

    private static function labelled( &$found, $text, $source ) {
        foreach ( self::fields() as $field=>$labels ) {
            if ( ! preg_match_all( '/(?<![\p{L}\d])(?:' . $labels . ')\s*(?:[:=]\s*)?' . self::quantity_pattern() . '/iu', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) continue;
            foreach ( $matches as $match ) {
                $tail = substr( $text, $match[0][1] + strlen( $match[0][0] ), 28 );
                if ( preg_match( '/^\s*(?:[-–—\/]|a\b|to\b|o\b|or\b)\s*\d/u', $tail ) ) continue;
                self::add( $found, self::quantity( $match[1][0], $match[2][0], $field ), $source . ':label' );
            }
        }
        if ( preg_match_all( '/(?:^|[\s;|])(?:percusion|percussion|schlagfunktion)\s*[:=]\s*(si|yes|oui|ja|no|non|nein|nee)(?![\p{L}])/iu', $text, $m, PREG_SET_ORDER ) ) {
            foreach ( $m as $match ) self::add( $found, array('field'=>'percussion','value'=>preg_match('/^(?:si|yes|oui|ja)$/i',$match[1])?'yes':'no'), $source . ':label' );
        }
        if ( preg_match_all( '/(?:fuente de alimentacion|alimentacion|power source|stromversorgung|alimentation|voeding)\s*[:=]?\s*(bateria|battery|akku|batterie|accu|red electrica|cable|mains|corded|netzbetrieb|secteur|netstroom)(?![\p{L}])/iu', $text, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) self::add( $found, array('field'=>'power_source','value'=>self::power_value($match[1])), $source . ':label' );
        }
    }

    private static function power_value( $value ) {
        return preg_match( '/^(?:bateria|battery|akku|batterie|accu)$/i', $value ) ? 'battery' : 'mains';
    }

    private static function title_quantities( &$found, $text, $source ) {
        // Only title/query quantities, not arbitrary mentions in body text.
        if ( ! preg_match_all( '/(?<![\p{L}\d.,])' . self::quantity_pattern() . '/iu', $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) return;
        foreach ( $matches as $match ) {
            $before = substr( $text, 0, $match[0][1] );
            $after = substr( $text, $match[0][1] + strlen($match[0][0]), 24 );
            if ( preg_match( '/\b(?:para|for|compatible(?: con| with)?|repuesto|replacement|adapter|adaptador|sans|sin|without|ohne|zonder)\b/i', $before )
                || preg_match( '/\d\s*[-–—\/]\s*$/u', $before )
                || preg_match( '/^\s*(?:[-–—\/]\s*\d+(?:[.,]\d+)?\s*[a-zA-Z]|\b(?:a|to|o|or)\s*\d)/u', $after ) ) continue;
            self::add( $found, self::quantity( $match[1][0], $match[2][0] ), $source );
        }
    }

    private static function explicit_modes( &$found, $text, $source ) {
        if ( preg_match( '/\b(?:sin|without|sans|ohne|zonder)\s+(?:percusion|percussion|hammer action|schlag)\b/i', $text ) ) {
            self::add( $found, array('field'=>'percussion','value'=>'no'), $source );
        } elseif ( preg_match( '/\b(?:taladro(?:s)?\s+percutor(?:es)?|con percusion|with percussion|hammer drill|schlagbohrmaschine|perceuse a percussion|klopboormachine)\b/i', $text ) ) {
            self::add( $found, array('field'=>'percussion','value'=>'yes'), $source );
        }
        if ( preg_match( '/\b(?:a bateria|inalambric[oa]s?|cordless|sans fil|akku[- ]?betrieben|snoerloos)\b/i', $text ) ) {
            self::add( $found, array('field'=>'power_source','value'=>'battery'), $source );
        }
        if ( preg_match( '/\b(?:con cable|corded|mains powered|filaire|netzgebunden)\b/i', $text ) ) {
            self::add( $found, array('field'=>'power_source','value'=>'mains'), $source );
        }
    }

    private static function consolidate( $found ) {
        $specs = array();
        $conflicts = array();
        foreach ( $found as $field=>$values ) {
            if ( 1 !== count( $values ) ) {
                $conflicts[$field] = array_keys($values);
                continue;
            }
            $value = (string) key( $values );
            $specs[$field] = array('field'=>$field,'value'=>$value,'sources'=>array_values(array_unique(current($values))));
        }
        ksort($specs);
        ksort($conflicts);
        return array('specs'=>$specs,'conflicts'=>$conflicts,'revision'=>self::REVISION);
    }

    /** Freeze explicit source evidence before the legacy body preview is truncated. */
    public static function extract( $title, $excerpt, $description, $attributes = array(), $tags = array() ) {
        $found = array();
        foreach ( array('title'=>$title,'excerpt'=>$excerpt,'description'=>$description) as $source=>$raw ) {
            $text = self::plain($raw);
            if ( '' === $text ) continue;
            self::labelled($found,$text,$source);
            if ( 'title' === $source ) {
                self::title_quantities($found,$text,$source);
                if ( ! preg_match('/\b(?:para|for|compatible|replacement|repuesto)\b/i',$text) ) self::explicit_modes($found,$text,$source);
            }
        }
        foreach ( (array) $attributes as $label=>$values ) {
            $label = self::plain($label);
            foreach ( array_slice((array)$values,0,30) as $value ) {
                if ( ! is_scalar($value) ) continue;
                $value = self::plain($value);
                foreach ( self::fields() as $field=>$labels ) {
                    if ( ! preg_match('/^(?:'.$labels.')(?:\s*\(([^)]+)\))?$/iu',$label,$named) ) continue;
                    $text = $value;
                    if ( ! empty($named[1]) && preg_match('/^\d+(?:[.,]\d+)?$/D',$value) ) $text .= ' ' . $named[1];
                    if ( preg_match('/^'.self::quantity_pattern().'$/iu',$text,$match) ) self::add($found,self::quantity($match[1],$match[2],$field),'attribute:'.$label);
                }
                self::labelled($found,$label.' '.$value,'attribute');
            }
        }
        foreach ( array_slice((array)$tags,0,40) as $tag ) {
            $label = is_array($tag) ? ($tag['name']??'') : $tag;
            if ( is_scalar($label) ) self::labelled($found,self::plain($label),'tag');
        }
        return self::consolidate($found);
    }

    /** Exact, unambiguous requirements only. Preferences, ranges and alternatives
     * are not silently interpreted as equality. */
    public static function requirements( $query ) {
        $text = self::plain($query);
        if ( preg_match('/\b(?:aprox(?:imadamente)?|al menos|como minimo|hasta|entre|about|around|at least|up to|between|minimum|maximum|menos de|mas de|less than|more than|or|o)\b|[<>≤≥~]/iu',$text) ) return array();
        $found = array();
        self::labelled($found,$text,'query');
        // In a request, compatibility may be the actual condition. Do not
        // change its meaning into an exact equipment specification.
        if ( ! preg_match('/\b(?:compatible|adaptador|adapter|repuesto|replacement)\b/i',$text) ) {
            self::title_quantities($found,$text,'query');
            self::explicit_modes($found,$text,'query');
        }
        $result = self::consolidate($found);
        return $result['specs'];
    }

    public static function label( $field, $value ) {
        if ( 'percussion' === $field ) return 'yes' === $value ? 'con percusión' : 'sin percusión';
        if ( 'power_source' === $field ) return 'battery' === $value ? 'a batería' : 'con cable';
        $labels = array('voltage'=>'voltaje','power'=>'potencia','battery_capacity'=>'capacidad de batería','current'=>'intensidad','torque'=>'par','pressure'=>'presión','speed'=>'velocidad','frequency'=>'frecuencia','weight'=>'peso','diameter'=>'diámetro','length'=>'longitud','width'=>'anchura','height'=>'altura');
        return isset($labels[$field]) ? $labels[$field].' '.$value : $value;
    }

    public static function matches( $requirements, $technical ) {
        foreach ( (array)$requirements as $field=>$expected ) {
            if ( isset($technical['conflicts'][$field]) || ! isset($technical['specs'][$field]) || (string)$technical['specs'][$field]['value'] !== (string)$expected['value'] ) return false;
        }
        return true;
    }

    /** L4 learns product-specific features, never the answer to an exam query. */
    public static function learning_features( $facts ) {
        $out = array();
        foreach ( (array)($facts['technical']['specs']??array()) as $field=>$spec ) {
            if ( ! is_array($spec) || empty($spec['value']) ) continue;
            $out[] = array('type'=>'technical_'.$field,'text'=>self::label($field,$spec['value']),'value'=>$spec['value'],'group'=>'technical_'.$field);
        }
        foreach ( (array)($facts['features']['attribute_labels']??array()) as $name=>$values ) {
            if ( ! is_scalar($name) || preg_match('/^(?:sku|id|ean|gtin|upc|url|slug)$/i',$name) ) continue;
            foreach ( array_slice((array)$values,0,3) as $value ) {
                if ( ! is_scalar($value) || ''===trim((string)$value) ) continue;
                $text=trim($name.' '.$value);
                if ( mb_strlen($text)<=160 ) $out[]=array('type'=>'feature_attribute','text'=>$text,'value'=>$text,'group'=>'attribute');
                if ( count($out)>=self::MAX_FEATURES ) break 2;
            }
        }
        foreach ( array('tipo','subtipo','aplicacion','plataforma') as $group ) {
            foreach ( array_slice((array)($facts['vocabulary'][$group]??array()),0,3) as $row ) {
                if ( ! is_array($row) ) continue;
                $text=trim((string)($row['label']??$row['name']??''));
                if ( ! $text || preg_match('/^(?:clasificacion parcial|partial classification|sin clasificar|unclassified)$/i',self::plain($text)) ) continue;
                $out[]=array('type'=>'feature_vocab','text'=>$text,'value'=>$text,'group'=>$group);
                if ( count($out)>=self::MAX_FEATURES ) break 2;
            }
        }
        return array_slice($out,0,self::MAX_FEATURES);
    }
}
