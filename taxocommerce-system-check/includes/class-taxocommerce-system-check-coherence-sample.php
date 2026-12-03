<?php
/**
 * Independent automatic sample builder. Optional read-only Core integration.
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Coherence_Sample {
    const LIMIT = 42;
    const PER_MARKET = 7;
    const MARKET_LIMIT = 6;

    private static function core() {
        return is_callable( array( 'TaxoCommerce_Core_Menu', 'managed_menu_id' ) )
            && defined( 'TaxoCommerce_Core_Country::META' );
    }

    private static function code( $value ) {
        $value = strtoupper( trim( (string) $value ) );
        return preg_match( '/^[A-Z]{2}$/D', $value ) ? $value : '';
    }

    private static function language( $value ) {
        $value = str_replace( '_', '-', trim( (string) $value ) );
        return preg_match( '/^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/iD', $value ) ? $value : '';
    }

    private static function path( $url ) {
        if ( ! is_string( $url ) || ! $url ) {
            return '';
        }
        $parts = wp_parse_url( $url );
        $home = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $parts ) || ! is_array( $home ) || empty( $parts['host'] ) || empty( $home['host'] ) || 0 !== strcasecmp( $parts['host'], $home['host'] )
            || ( $parts['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' )
            || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) || isset( $parts['query'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return '';
        }
        return TaxoCommerce_System_Check_Coherence::path( $parts['path'] ?? '/' );
    }

    private static function native_menu_id() {
        $locations = array_filter( array_map( 'absint', (array) get_nav_menu_locations() ) );
        foreach ( array( 'primary', 'primary-menu', 'main', 'main-menu' ) as $location ) {
            if ( ! empty( $locations[ $location ] ) ) {
                return $locations[ $location ];
            }
        }
        $ids = array_values( array_unique( $locations ) );
        return 1 === count( $ids ) ? $ids[0] : 0;
    }

    private static function menu_items( $id ) {
        $result = array();
        if ( ! $id ) {
            return $result;
        }
        $items = wp_get_nav_menu_items( $id );
        if ( ! is_array( $items ) ) {
            return $result;
        }
        // Only public items with an actual native ID. No raw custom URL exported.
        $target_budget = 40;
        foreach ( array_slice( $items, 0, 150 ) as $item ) {
            if ( empty( $item->ID ) ) {
                continue;
            }
            $object = sanitize_key( $item->object ?? '' );
            $object_id = absint( $item->object_id ?? 0 );
            $target = '';
            if ( $target_budget > 0 && $object_id && self::core() && in_array( $object, array( 'page', 'post', 'product_cat', 'product' ), true ) ) {
                --$target_budget;
                if ( 'product_cat' === $object ) {
                    $target = self::term_market( $object_id );
                } elseif ( 'product' === $object ) {
                    $target = self::product_market( $object_id );
                } else {
                    $target = self::post_market( $object_id );
                }
            }
            $result[] = array(
                'id' => (int) $item->ID,
                'path' => self::path( $item->url ?? '' ),
                'text' => substr( sanitize_text_field( wp_strip_all_tags( $item->title ?? '' ) ), 0, 180 ),
                'object' => $object,
                'object_id' => $object_id,
                'target_market' => self::code( $target ),
                'parent' => absint( $item->menu_item_parent ?? 0 ),
            );
        }
        return $result;
    }

    private static function post_market( $id ) {
        if ( ! self::core() ) {
            return '';
        }
        $declared = trim( (string) get_post_meta( $id, TaxoCommerce_Core_Country::META, true ) );
        if ( '' !== $declared ) {
            // Non-standard routing values (e.g. affiliate-only) must not become Global.
            return self::code( $declared ) ?: 'excluded';
        }
        $pilot = trim( (string) get_post_meta( $id, 'dht_pilot_market', true ) );
        if ( '' !== $pilot ) {
            return self::code( $pilot ) ?: 'excluded';
        }
        return '';
    }

    private static function term_market( $term_id ) {
        if ( ! self::core() ) {
            return '';
        }
        foreach ( array_merge( array( $term_id ), (array) get_ancestors( $term_id, 'product_cat', 'taxonomy' ) ) as $id ) {
            $value = trim( (string) get_term_meta( $id, TaxoCommerce_Core_Country::META, true ) );
            if ( '' !== $value ) {
                return self::code( $value ) ?: 'excluded';
            }
        }
        // Optional installed router's public read-only term resolver, no provider names here.
        if ( is_callable( array( 'TCT_Pilot_Router', 'market_for_term' ) ) ) {
            return self::code( TCT_Pilot_Router::market_for_term( get_term( $term_id, 'product_cat' ) ) );
        }
        return '';
    }

    private static function product_market( $id ) {
        $explicit = self::post_market( $id );
        $markets = array();
        if ( self::core() && taxonomy_exists( 'product_cat' ) ) {
            $terms = get_the_terms( $id, 'product_cat' );
            foreach ( is_array( $terms ) ? $terms : array() as $term ) {
                $code = self::term_market( $term->term_id );
                if ( $code ) {
                    $markets[ $code ] = true;
                }
            }
        }
        if ( 'excluded' === $explicit || isset( $markets['excluded'] ) ) {
            return 'excluded';
        }
        if ( $explicit ) {
            // Keep the explicit assignment; record conflicting category evidence separately.
            return $explicit;
        }
        return count( $markets ) > 1 ? 'excluded' : ( $markets ? (string) key( $markets ) : '' );
    }

    private static function product_allowed( $id ) {
        if ( function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $id );
            return $product && ! $product->is_type( 'external' );
        }
        return ! taxonomy_exists( 'product_type' ) || ! has_term( 'external', 'product_type', $id );
    }

    /** Explicit market metadata or installed template locale contract, never observed HTML. */
    private static function expected_language( $market, $default, $id = 0, $type = '' ) {
        if ( self::core() && $id ) {
            $locale = 'product_cat' === $type ? get_term_meta( $id, '_seo_locale', true ) : get_post_meta( $id, '_seo_locale', true );
            $locale = self::language( $locale );
            if ( $locale ) {
                return array( 'value' => $locale, 'source' => 'content_locale' );
            }
        }
        if ( $market === $default && ( '' === $market || ! defined( 'TCT_VERSION' ) ) ) {
            return array( 'value' => self::language( get_locale() ), 'source' => 'site_locale' );
        }
        // These are the explicit language contracts of the optional existing Templates pilot,
        // not an assumption that all stores or all countries have a single language.
        $contract = defined( 'TCT_VERSION' ) && self::core()
            ? array( 'ES' => 'es-ES', 'US' => 'en-US', 'FR' => 'fr-FR', 'DE' => 'de-DE', 'NL' => 'nl-NL' )
            : array();
        $fallback = $contract[ $market ] ?? ( $market === $default ? self::language( get_locale() ) : '' );
        $value = apply_filters( 'taxocommerce_system_check_market_language', $fallback, $market, $id, $type );
        return array( 'value' => self::language( $value ), 'source' => 'optional_market_contract' );
    }

    /** Native public content, bounded independently for each type/market. */
    private static function candidates( $type, $market, $default, $roots ) {
        $args = array(
            'post_type' => $type, 'post_status' => 'publish', 'has_password' => false,
            'posts_per_page' => 20, 'fields' => 'ids', 'no_found_rows' => true,
            'orderby' => 'date', 'order' => 'DESC', 'ignore_sticky_posts' => true,
        );
        if ( 'product' === $type && taxonomy_exists( 'product_type' ) ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Exclude external products before the bounded sample limit.
            $args['tax_query'] = array( array( 'taxonomy' => 'product_type', 'field' => 'slug', 'terms' => array( 'external' ), 'operator' => 'NOT IN' ) );
        }
        $queries = array();
        if ( self::core() && $market ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded per-market sample; explicit indexed country metadata, no full catalogue scan.
            $market_args = array( 'meta_query' => array( 'relation' => 'OR', array( 'key' => TaxoCommerce_Core_Country::META, 'value' => $market ), array( 'key' => 'dht_pilot_market', 'value' => $market ) ) );
            $queries[] = array_merge( $args, $market_args );
        }
        if ( 'product' === $type && $roots && taxonomy_exists( 'product_cat' ) ) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- At most twenty products under selected market categories.
            $tax_query = $args['tax_query'] ?? array();
            $tax_query[] = array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array_slice( $roots, 0, 12 ), 'include_children' => true );
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Explicit, bounded diagnostic sample: at most 12 category roots, 20 IDs and no pagination count; taxonomy filtering is required before sampling.
            $queries[] = array_merge( $args, array( 'tax_query' => $tax_query ) );
        }
        if ( $market === $default ) {
            $queries[] = $args;
        }
        $ids = array();
        foreach ( $queries as $query ) {
            foreach ( get_posts( $query ) as $id ) {
                $assigned = 'product' === $type ? self::product_market( $id ) : self::post_market( $id );
                if ( 'excluded' === $assigned || ( $assigned ?: $default ) !== $market ) {
                    continue;
                }
                if ( 'product' === $type && ! self::product_allowed( $id ) ) {
                    continue;
                }
                $ids[ (int) $id ] = true;
            }
        }
        return array_keys( $ids );
    }

    private static function sample( $path, $market, $type, $id, $default ) {
        $lang = self::expected_language( $market, $default, $id, $type );
        return array(
            'path' => $path, 'repeat' => false, 'type' => $type,
            'profile' => array(
                'market' => $market ?: 'Global', 'language' => $lang['value'],
                'language_source' => $lang['source'], 'auto' => true,
            ),
        );
    }

    public static function build() {
        $native_id = self::native_menu_id();
        $menus = array();
        $codes = array();
        if ( self::core() ) {
            // Only actual configured menus or explicitly assigned published content introduce markets.
            $native_menus = wp_get_nav_menus();
            foreach ( array_slice( is_array( $native_menus ) ? $native_menus : array(), 0, 100 ) as $menu ) {
                if ( preg_match( '/^TaxoCommerce - ([A-Z]{2})$/D', $menu->name, $match ) ) {
                    $codes[ $match[1] ] = true;
                } elseif ( 'TaxoCommerce' === $menu->name ) {
                    $codes['ES'] = true; // Existing Core legacy menu identity.
                }
            }
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Bounded discovery of explicitly assigned public pages.
            $assigned = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'fields' => 'ids', 'posts_per_page' => 100, 'meta_key' => TaxoCommerce_Core_Country::META, 'no_found_rows' => true ) );
            foreach ( $assigned as $id ) {
                $code = self::post_market( $id );
                if ( self::code( $code ) ) {
                    $codes[ $code ] = true;
                }
            }
            foreach ( array_keys( $codes ) as $code ) {
                $id = TaxoCommerce_Core_Menu::managed_menu_id( $code, false );
                $menus[ $code ] = is_numeric( $id ) ? (int) $id : 0;
            }
        }
        $front = 'page' === get_option( 'show_on_front' ) ? absint( get_option( 'page_on_front' ) ) : 0;
        $default = $front ? self::post_market( $front ) : '';
        if ( ! self::code( $default ) || ! isset( $menus[ $default ] ) ) {
            $matches = $native_id ? array_keys( array_filter( $menus, static function ( $id ) use ( $native_id ) { return $id === $native_id; } ) ) : array();
            $default = 1 === count( $matches ) ? $matches[0] : '';
        }
        if ( ! isset( $menus[ $default ] ) ) {
            $menus[ $default ] = $native_id;
        }
        $ordered = array_unique( array_merge( array( $default ), array_keys( $menus ) ) );
        $all_markets = count( $ordered );
        $ordered = array_slice( $ordered, 0, self::MARKET_LIMIT );
        $items = array();
        foreach ( $ordered as $market ) {
            $items[ $market ] = self::menu_items( $menus[ $market ] );
        }
        $samples = array();
        $coverage = array();
        $rules = array();
        $seen = array();
        foreach ( $ordered as $market ) {
            $expected = $items[ $market ];
            $others = array();
            foreach ( $items as $other => $list ) {
                if ( $other !== $market && $menus[ $other ] !== $menus[ $market ] ) {
                    foreach ( $list as $item ) {
                        $others[ $item['id'] ] = $other ?: 'Global';
                    }
                }
            }
            $rules[ $market ?: 'Global' ] = array( 'expected_menu' => $expected, 'other_menus' => $others );
            $selected = array();
            $roots = array();
            $paths = array();
            if ( $market === $default && ( ! $front || 'excluded' !== self::post_market( $front ) ) ) {
                $paths[] = array( self::path( home_url( '/' ) ), 'home', $front );
            }
            foreach ( $expected as $item ) {
                if ( 'product_cat' === $item['object'] && $item['object_id'] && taxonomy_exists( 'product_cat' ) && ( self::term_market( $item['object_id'] ) ?: $default ) === $market ) {
                    $roots[] = $item['object_id'];
                }
            }
            if ( taxonomy_exists( 'product_cat' ) && self::core() && $market ) {
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded category sample by explicit country.
                $terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 10, 'meta_query' => array( array( 'key' => TaxoCommerce_Core_Country::META, 'value' => $market ) ) ) );
                foreach ( is_array( $terms ) ? $terms : array() as $term ) {
                    if ( self::term_market( $term->term_id ) === $market ) {
                        $roots[] = (int) $term->term_id;
                    }
                }
            }
            if ( taxonomy_exists( 'product_cat' ) && $market === $default && ! $roots ) {
                $terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 10 ) );
                foreach ( is_array( $terms ) ? $terms : array() as $term ) {
                    if ( ( self::term_market( $term->term_id ) ?: $default ) === $market ) {
                        $roots[] = (int) $term->term_id;
                    }
                }
            }
            $roots = array_values( array_unique( $roots ) );
            foreach ( array( 'page' => 2, 'post' => 1, 'product_cat' => 1, 'product' => 2 ) as $type => $limit ) {
                if ( 'product_cat' === $type ) {
                    $ids = $roots;
                } elseif ( post_type_exists( $type ) ) {
                    $ids = self::candidates( $type, $market, $default, $roots );
                } else {
                    $ids = array();
                }
                $count = 0;
                foreach ( $ids as $id ) {
                    if ( 'page' === $type && $id === $front ) {
                        continue;
                    }
                    $link = 'product_cat' === $type ? get_term_link( $id, 'product_cat' ) : get_permalink( $id );
                    $path = self::path( $link );
                    if ( $path && ! isset( $seen[ $path ] ) && $count < $limit ) {
                        $paths[] = array( $path, $type, $id );
                        ++$count;
                    }
                }
            }
            // Round-robin priorities: cover each type before a second page/product.
            $ordered_paths = array();
            foreach ( array( 'home', 'page', 'post', 'product_cat', 'product' ) as $type ) {
                $first = true;
                foreach ( $paths as $index => $path ) {
                    if ( $type === $path[1] && $first && $path[0] ) {
                        $ordered_paths[] = $path;
                        unset( $paths[ $index ] );
                        $first = false;
                    }
                }
            }
            $ordered_paths = array_merge( $ordered_paths, array_values( $paths ) );
            foreach ( $ordered_paths as $path ) {
                if ( ! $path[0] || isset( $seen[ $path[0] ] ) || count( $selected ) >= self::PER_MARKET || count( $samples ) >= self::LIMIT ) {
                    continue;
                }
                $seen[ $path[0] ] = true;
                $selected[] = $path[1];
                $samples[] = self::sample( $path[0], $market, $path[1], $path[2], $default );
            }
            $menu_obj = $menus[ $market ] ? wp_get_nav_menu_object( $menus[ $market ] ) : false;
            $types = array( 'page' => 0, 'post' => 0 );
            if ( $market === $default ) {
                $types['home'] = 0;
            }
            if ( taxonomy_exists( 'product_cat' ) ) {
                $types['product_cat'] = 0;
            }
            if ( post_type_exists( 'product' ) ) {
                $types['product'] = 0;
            }
            $coverage[] = array( 'market' => $market ?: 'Global', 'menu' => $menu_obj && ! is_wp_error( $menu_obj ) ? sanitize_text_field( $menu_obj->name ) : '',
                'types' => array_replace( $types, array_count_values( $selected ) ), 'sampled' => count( $selected ), 'menu_items' => count( $expected ) );
        }
        if ( count( array_unique( array_column( $coverage, 'market' ) ) ) > 1 && count( $samples ) > 1 ) {
            $repeat = $samples[0];
            $repeat['repeat'] = true;
            $samples[] = $repeat;
        }
        return array( 'samples' => $samples, 'coverage' => $coverage, 'rules' => $rules, 'discovered_markets' => $all_markets, 'default_market' => $default ?: 'Global' );
    }
}
