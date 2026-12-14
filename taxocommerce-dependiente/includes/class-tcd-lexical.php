<?php
/**
 * L2: native catalogue as the lexical corpus; no copied product descriptions.
 * The snapshot keeps a small per-field receipt and independent exam probes.
 *
 * @package TaxoCommerceDependiente
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Dependiente_Lexical {
    const REVISION = 'l2-native-text-v1';
    const LESSON_KEY = 'v3_l2_lexical';
    const CANDIDATE_LIMIT = 80;
    const VERIFY_LIMIT = 160;

    /** Keep model codes and compact/spaced technical quantities searchable. */
    public static function normalize( $text ) {
        $text = html_entity_decode( (string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = preg_replace( '/<[^>]*>/u', ' ', $text );
        $text = wp_strip_all_tags( (string) $text );
        $text = mb_strtolower( remove_accents( $text ), 'UTF-8' );
        $text = preg_replace( '/(?<![\p{L}\d])(\d+(?:[.,]\d+)?)\s*(kv|mv|v|kw|w|mah|ah|ma|a|nm|mpa|kpa|bar|psi|rpm|hz|kg|mm|cm|m|g|l)(?![\p{L}\d])/iu', '$1$2', $text );
        $text = preg_replace( '/(?<=\d),(?=\d)/u', '.', (string) $text );
        preg_match_all( '/[\p{L}\p{N}]+(?:\.[0-9]+[\p{L}\p{N}]*)?/u', (string) $text, $matches );
        return implode( ' ', $matches[0] ?? array() );
    }

    private static function meaningful( $normalized ) {
        $stop = array_fill_keys( array('a','al','con','de','del','el','en','es','la','las','lo','los','o','para','por','que','se','su','un','una','unos','unas','y','busco','buscar','quiero','necesito','dame','muestra','mostrar','me','please','show','find','looking','for','a','the','of','with','and'), true );
        return array_values( array_unique( array_filter( explode( ' ', (string) $normalized ), static function( $word ) use ( $stop ) {
            return '' !== $word && ! isset( $stop[ $word ] );
        } ) ) );
    }

    private static function names( $id, $taxonomies ) {
        if ( ! function_exists( 'get_the_terms' ) ) return array();
        $names=array();
        foreach (array_filter($taxonomies,'taxonomy_exists') as $taxonomy) {
            // WP_Query primes the standard post/term caches for its candidates.
            $terms=get_the_terms($id,$taxonomy);
            if(is_wp_error($terms))throw new RuntimeException('l2_source_terms_error');
            foreach((array)$terms as $term)if($term instanceof WP_Term)$names[]=(string)$term->name;
        }
        $names=array_values(array_unique($names));
        sort($names,SORT_STRING);
        return $names;
    }

    /** Read the original Woo product without the 1,700-character lesson preview. */
    public static function fields( $product ) {
        $id = $product->get_id();
        $attributes = array();
        foreach ( (array) ( method_exists($product,'get_attributes') ? $product->get_attributes('edit') : array() ) as $attribute ) {
            if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_name' ) ) continue;
            $name = (string) $attribute->get_name();
            $label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name ) : $name;
            $values = method_exists( $attribute, 'get_options' ) ? (array) $attribute->get_options() : array();
            if ( taxonomy_exists( $name ) ) {
                $values = self::names( $id, array( $name ) );
            }
            $attributes[] = trim( (string) $label . ' ' . implode( ' ', array_filter( $values, 'is_scalar' ) ) );
        }
        $get = static function( $method ) use ( $product ) {
            return method_exists( $product, $method ) ? (string) $product->$method('edit') : '';
        };
        $description = $get( 'get_description' );
        $excerpt = $get( 'get_short_description' );
        if ( function_exists( 'strip_shortcodes' ) ) {
            $description = strip_shortcodes( $description );
            $excerpt = strip_shortcodes( $excerpt );
        }
        return array(
            'title'=>$get('get_name'),
            'excerpt'=>$excerpt,
            'description'=>$description,
            'sku'=>$get('get_sku'),
            'tags'=>implode( ' ', self::names($id,array('product_tag')) ),
            'attributes'=>implode( ' ', $attributes ),
            'categories'=>implode( ' ', self::names($id,array('product_cat')) ),
            'brands'=>implode( ' ', self::names($id,array('product_brand','pa_marca')) ),
        );
    }

    /** A probe is derived from source text, never written into retrieval signals.
     * Prefer technical quantities and text absent from the title, even at the
     * end of a description; include a title anchor to reduce generic ambiguity.
     */
    public static function snapshot( $fields, $with_probes = true ) {
        $out = array( 'revision'=>self::REVISION, 'fields'=>array(), 'probes'=>array() );
        $title = self::normalize( $fields['title'] ?? '' );
        $title_words = self::meaningful( $title );
        $anchor = implode( ' ', array_slice( array_filter( $title_words, static function($word){ return mb_strlen($word)>=3; } ), 0, 2 ) );
        $title_set = array_fill_keys( $title_words, true );
        foreach ( (array) $fields as $field=>$text ) {
            $normalized = self::normalize( $text );
            $words = self::meaningful( $normalized );
            if ( '' === $normalized ) continue;
            $out['fields'][$field] = array( 'hash'=>hash('sha256',$normalized), 'bytes'=>strlen((string)$text), 'terms'=>count($words) );
            if ( ! $with_probes || ! $words ) continue;
            $probe = '';
            if ( 'sku' === $field ) {
                // Invalid imported placeholders do not become exam questions.
                if ( ! preg_match('/^(?:valor|error|n a|none|null|sin sku|0)$/i',$normalized) ) $probe = trim( (string) $text );
            } elseif ( 'title' === $field ) {
                $identity_words=$words;
                usort($identity_words,static function($a,$b){$n=(int)preg_match('/[a-z]\d|\d[a-z]/i',$b)<=>(int)preg_match('/[a-z]\d|\d[a-z]/i',$a);return $n?:mb_strlen($b)<=>mb_strlen($a);});
                $probe = implode(' ',array_unique(array_merge(array_slice($words,0,2),array_slice($identity_words,0,2))));
            } else {
                $distinct = array_values( array_filter( $words, static function($word)use($title_set){
                    return !isset($title_set[$word]) && (mb_strlen($word)>=4 || preg_match('/^\d+[a-z]+$/i',$word));
                } ) );
                // Voltage is a particularly useful independent probe when it is absent from identity.
                foreach ( $distinct as $word ) {
                    if ( preg_match( '/^\d+(?:\.\d+)?(?:v|kv|mv)$/i', $word ) ) { $probe=$word; break; }
                }
                foreach ( $distinct as $word ) {
                    if ( $probe ) break;
                    if ( preg_match( '/^\d+(?:\.\d+)?(?:v|kv|w|kw|ah|mah|a|nm|bar|psi|rpm|hz|mm|cm|kg|l)$/i', $word ) ) {
                        $probe=$word;
                        break;
                    }
                }
                if ( ! $probe && $distinct ) {
                    // A distinct term rather than the whole title; favour a
                    // later term so a 1,700-character preview is insufficient.
                    $probe=$distinct[(int)floor((count($distinct)-1)*0.75)];
                }
                if ( ! $probe && $words ) $probe=implode(' ',array_slice($words,0,2));
            }
            if ( $probe ) {
                $query = in_array($field,array('title','sku'),true) ? $probe : trim($anchor.' '.$probe);
                $out['probes'][$field]=array('query'=>$query,'term'=>$probe,'distinct'=>!in_array($field,array('title','sku'),true)&&false===strpos(' '.$title.' ',' '.$probe.' '));
            }
        }
        return $out;
    }

    public static function digest( $snapshot ) {
        $fields = (array) ( $snapshot['fields'] ?? array() );
        ksort( $fields );
        return hash('sha256', wp_json_encode(array(self::REVISION,$fields)));
    }

    /** Three bounded tests per sampled product, alternating the secondary fields.
     * All present fields are read and fingerprinted for every learned product.
     */
    public static function probes( $snapshot, $product_id ) {
        $probes = (array) ( $snapshot['probes'] ?? array() );
        $selected=array();
        if ( isset($probes['description']) ) $selected['description']=$probes['description'];
        elseif (isset($probes['excerpt'])) $selected['excerpt']=$probes['excerpt'];
        $others=array_intersect_key($probes,array_flip(array('excerpt','attributes','tags','categories','brands')));
        $others=array_diff_key($others,$selected);
        if ( $others ) {
            $keys=array_keys($others);
            $field=$keys[absint($product_id)%count($keys)];
            $selected[$field]=$others[$field];
        }
        $identity=isset($probes['sku'])&&absint($product_id)%2 ? 'sku' : 'title';
        if(isset($probes[$identity]))$selected[$identity]=$probes[$identity];
        return $selected ?: $probes;
    }

    /** Check tokens across *all* native fields, with boundary-aware units. */
    public static function match( $query, $fields ) {
        $terms=self::meaningful(self::normalize($query));
        if(!$terms || count($terms)>10) return array();
        $matched=array();
        $seen=array();
        $score=0;
        $weights=array('title'=>12,'sku'=>14,'attributes'=>9,'tags'=>7,'categories'=>6,'brands'=>6,'excerpt'=>5,'description'=>3);
        foreach($fields as $field=>$value){
            $tokens=array_fill_keys(explode(' ',self::normalize($value)),true);
            foreach($terms as $term){
                if(isset($tokens[$term])){
                    $matched[$field][]=$term;
                    $seen[$term]=true;
                    $score+=$weights[$field]??1;
                }
            }
        }
        if(count($seen)!==count($terms)) return array();
        return array('fields'=>$matched,'terms'=>$terms,'score'=>$score);
    }

    public static function field_matches( $probe, $field, $hit ) {
        $terms=self::meaningful(self::normalize($probe));
        return $terms && !array_diff($terms,(array)($hit['fields'][$field]??array()));
    }

    private static function spaced( $text ) {
        return preg_replace('/(?<![\p{L}\d])(\d+(?:\.\d+)?)(kv|mv|v|kw|w|mah|ah|ma|a|nm|mpa|kpa|bar|psi|rpm|hz|kg|mm|cm|m|g|l)(?![\p{L}\d])/iu','$1 $2',$text);
    }

    private static function add_posts( &$ids, $args, $limit ) {
        $base=array('post_type'=>'product','post_status'=>'publish','has_password'=>false,
            'posts_per_page'=>$limit,'no_found_rows'=>true,'ignore_sticky_posts'=>true,'suppress_filters'=>false,
            'update_post_meta_cache'=>true,'update_post_term_cache'=>true);
        foreach((array)get_posts(array_merge($base,$args)) as $post){
            $id=absint(is_object($post)?($post->ID??0):$post);
            if($id&&!isset($ids[$id]))$ids[$id]=count($ids);
        }
    }

    /** Separate bounded pools so text, SKU and structured evidence cannot
     * starve each other when the catalogue contains many similar products. */
    private static function pool( &$pools, $args, $limit ) {
        $ids = array();
        self::add_posts( $ids, $args, $limit );
        if ( $ids ) {
            $pools[] = array_keys( $ids );
        }
    }

    private static function variants( $text ) {
        $spaced = self::spaced( $text );
        $comma = preg_replace( '/(?<=\d)\.(?=\d)/u', ',', $text );
        $comma_spaced = preg_replace( '/(?<=\d)\.(?=\d)/u', ',', $spaced );
        return array_values( array_unique( array_filter( array( $text, $spaced, $comma, $comma_spaced ) ) ) );
    }

    /**
     * Native WP queries retrieve candidates; verification always checks all
     * query words against live fields. No product ID from the exam is used.
     */
    public static function search( $query, $limit = self::CANDIDATE_LIMIT ) {
        if ( ! function_exists( 'get_posts' ) || ! function_exists( 'wc_get_product' ) ) {
            return array();
        }
        $terms = self::meaningful( self::normalize( $query ) );
        if ( ! $terms || count( $terms ) > 10 ) {
            return array();
        }
        $limit = min( self::CANDIDATE_LIMIT, max( 1, absint( $limit ) ) );
        $compact = implode( ' ', $terms );
        $raw = trim( preg_replace( '/^(?:busco|buscar|necesito|quiero|dame|muestra|show me|find me)\s+/iu', '', sanitize_text_field( (string) $query ) ) );
        $pools = array();
        $ids = array();

        // Exact WooCommerce identity first, including numeric and punctuated SKUs.
        if ( function_exists( 'wc_get_product_id_by_sku' ) && '' !== $raw && mb_strlen( $raw ) <= 255 ) {
            $exact_id = absint( wc_get_product_id_by_sku( $raw ) );
            if ( $exact_id ) {
                $ids[ $exact_id ] = 0;
            }
        }
        // Old sealed L2 snapshots contain tokenized SKU probes. Intersect all
        // tokens in the SAME SKU rather than an OR over common supplier prefixes.
        if ( preg_match( '/\d|[-_]/u', $raw ) ) {
            $sku = array( 'relation' => 'AND' );
            foreach ( $terms as $term ) {
                $sku[] = array( 'key' => '_sku', 'value' => $term, 'compare' => 'LIKE' );
            }
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded native SKU recovery for historic normalized references.
            self::pool( $pools, array( 'meta_query' => $sku ), min( 30, $limit ) );
        }
        $columns = array( 'post_title', 'post_excerpt', 'post_content' );
        $variants = array_values( array_unique( array_merge( array( $raw ), self::variants( $compact ) ) ) );
        foreach ( array_filter( $variants ) as $variant ) {
            self::pool( $pools, array( 's' => $variant, 'search_columns' => $columns, 'orderby' => 'relevance' ), min( 50, $limit ) );
        }

        $selective = array_values( array_filter( $terms, static function ( $word ) {
            return mb_strlen( $word ) >= 3;
        } ) );
        usort( $selective, static function ( $a, $b ) {
            $numeric = (int) preg_match( '/\d/', $b ) <=> (int) preg_match( '/\d/', $a );
            return $numeric ?: mb_strlen( $b ) <=> mb_strlen( $a );
        } );
        $selective = array_slice( $selective, 0, 2 );
        if ( $selective && function_exists( 'get_terms' ) && function_exists( 'get_object_taxonomies' ) ) {
            $taxonomies = array_values( array_filter( (array) get_object_taxonomies( 'product' ), static function ( $taxonomy ) {
                return in_array( $taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true ) || 0 === strpos( $taxonomy, 'pa_' );
            } ) );
            $all_term_ids = array();
            if ( $taxonomies ) {
                foreach ( $selective as $term ) {
                    $lookup = preg_match( '/^(\d+(?:\.\d+)?)[a-z]+$/i', $term, $numeric ) ? $numeric[1] : $term;
                    $found = get_terms( array( 'taxonomy' => $taxonomies, 'name__like' => $lookup, 'hide_empty' => true, 'number' => 40, 'fields' => 'tt_ids' ) );
                    if ( is_wp_error( $found ) || ! $found ) {
                        continue;
                    }
                    $term_ids = array_values( array_unique( array_map( 'absint', (array) $found ) ) );
                    $all_term_ids = array_merge( $all_term_ids, $term_ids );
                    $tax = array( array( 'field' => 'term_taxonomy_id', 'terms' => $term_ids, 'include_children' => false ) );
                    $remaining = implode( ' ', array_diff( $terms, array( $term ) ) );
                    if ( '' !== $remaining ) {
                        // Require the taxonomy term AND the other words in native text.
                        // A category containing a word need not repeat it in the title.
                        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded intersection of native taxonomy and text.
                        self::pool( $pools, array( 's' => self::spaced( $remaining ), 'search_columns' => $columns, 'orderby' => 'relevance', 'tax_query' => $tax ), min( 40, $limit ) );
                    }
                }
            }
            if ( $all_term_ids ) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Bounded fallback for queries spanning structured fields.
                self::pool( $pools, array( 'tax_query' => array( array( 'field' => 'term_taxonomy_id', 'terms' => array_values( array_unique( $all_term_ids ) ), 'include_children' => false ) ) ), min( 30, $limit ) );
            }
        }
        if ( $selective ) {
            $meta = array( 'relation' => 'OR' );
            foreach ( $selective as $term ) {
                foreach ( self::variants( $term ) as $variant ) {
                    foreach ( array( '_sku', '_product_attributes' ) as $key ) {
                        $meta[] = array( 'key' => $key, 'value' => $variant, 'compare' => 'LIKE' );
                    }
                }
            }
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded native custom attribute fallback.
            self::pool( $pools, array( 'meta_query' => $meta ), min( 30, $limit ) );
        }
        // Interleave distinct pools rather than truncating later evidence channels.
        for ( $offset = 0; $offset < 50 && count( $ids ) < self::VERIFY_LIMIT; ++$offset ) {
            foreach ( $pools as $pool ) {
                if ( isset( $pool[ $offset ] ) && ! isset( $ids[ $pool[ $offset ] ] ) ) {
                    $ids[ $pool[ $offset ] ] = count( $ids );
                    if ( count( $ids ) >= self::VERIFY_LIMIT ) {
                        break;
                    }
                }
            }
        }

        $out = array();
        foreach ( $ids as $id => $order ) {
            $product = wc_get_product( $id );
            if ( ! $product || 'publish' !== get_post_status( $id ) || ( function_exists( 'get_post_type' ) && 'product' !== get_post_type( $id ) ) || ( function_exists( 'get_post_field' ) && '' !== (string) get_post_field( 'post_password', $id ) ) ) {
                continue;
            }
            if ( method_exists( $product, 'get_catalog_visibility' ) && in_array( $product->get_catalog_visibility(), array( 'hidden', 'catalog' ), true ) ) {
                continue;
            }
            $fields = self::fields( $product );
            $match = self::match( $compact, $fields );
            if ( ! $match ) {
                continue;
            }
            // A verified full SKU must outrank partial matches in descriptions,
            // tags or common supplier prefixes. Do not privilege exam IDs.
            if ( self::normalize( $fields['sku'] ) === self::normalize( $raw ) ) {
                $match['score'] += 1000;
            }
            $match['id'] = $id;
            $match['order'] = $order;
            $out[ $id ] = $match;
        }
        uasort( $out, static function ( $a, $b ) {
            return $b['score'] <=> $a['score'] ?: $a['order'] <=> $b['order'];
        } );
        return array_slice( $out, 0, $limit, true );
    }
}
