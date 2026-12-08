<?php
/**
 * Bounded, administrator-initiated checks of anonymous public HTML.
 * No inferred country from locale, external requests or catalogue mutation.
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Coherence {
    const OPTION = 'taxocommerce_system_check_coherence_profiles';
    const LOCK = 'taxocommerce_system_check_coherence_lock';
    const MAX_PAGES = 20;
    const MAX_BYTES = 1048576;

    public static function boot() {
        $sample_file = __DIR__ . '/class-taxocommerce-system-check-coherence-sample.php';
        if ( is_readable( $sample_file ) ) {
            require_once $sample_file;
        }
        add_action( 'wp_ajax_taxocommerce_system_check_coherence', array( __CLASS__, 'ajax' ) );
        add_action( 'admin_post_taxocommerce_system_check_coherence_json', array( __CLASS__, 'download' ) );
    }

    private static function transient_key() {
        return 'tcs_coherence_' . get_current_user_id();
    }

    /** Root-relative public paths only; no query, fragment, credentials or traversal. */
    public static function path( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 500 ) {
            return '';
        }
        $value = trim( $value );
        $decoded = rawurldecode( $value );
        if ( ! preg_match( '~^/(?!/)[^\s?#\\\\]*$~u', $value )
            || preg_match( '~[[:cntrl:]?#\\\\]|(?:^|/)\.{1,2}(?:/|$)~u', $decoded )
            || preg_match( '/%(?:2f|5c|25)/i', $value )
            || preg_match( '~^/(?:wp-admin|wp-login\.php|wp-json)(?:/|$)~i', $decoded ) ) {
            return '';
        }
        return $value;
    }

    private static function site_origin() {
        $parts = wp_parse_url( home_url( '/' ) );
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( $parts['scheme'] ?? '', array( 'http', 'https' ), true ) ) {
            return '';
        }
        return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
    }

    private static function site_path( $path ) {
        $path = self::path( $path );
        $root = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( '' === $path || ( '' !== $root && $path !== $root && 0 !== strpos( $path, $root . '/' ) ) ) {
            return '';
        }
        $relative = substr( $path, strlen( $root ) );
        if ( preg_match( '~^/(?:wp-admin|wp-login\.php|wp-json)(?:/|$)~i', rawurldecode( $relative ) ) ) {
            return '';
        }
        return $path;
    }

    private static function selector( $value ) {
        $value = trim( $value );
        // Deliberately limited CSS grammar, translated into XPath below.
        return '' === $value || preg_match( '/^(?:[a-z][a-z0-9-]*)?[.#][a-zA-Z0-9_-]+$/D', $value ) || preg_match( '/^[a-z][a-z0-9-]*$/D', $value );
    }

    private static function xpath( $selector ) {
        if ( ! self::selector( $selector ) || '' === $selector ) {
            return '';
        }
        if ( preg_match( '/^([a-z][a-z0-9-]*)?([.#])([a-zA-Z0-9_-]+)$/D', $selector, $matches ) ) {
            $tag = $matches[1] ?: '*';
            return '#' === $matches[2]
                ? '//' . $tag . '[@id="' . $matches[3] . '"]'
                : '//' . $tag . '[contains(concat(" ", normalize-space(@class), " "), " ' . $matches[3] . ' ")]';
        }
        return '//' . $selector;
    }

    private static function paths( $value ) {
        if ( ! is_string( $value ) || strlen( $value ) > 6000 ) {
            return null;
        }
        $paths = array();
        foreach ( preg_split( '/[\r\n,]+/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY ) as $line ) {
            $path = self::site_path( trim( $line ) );
            if ( ! $path ) {
                return null;
            }
            $paths[] = $path;
        }
        return count( $paths ) <= self::MAX_PAGES ? array_values( array_unique( $paths ) ) : null;
    }

    /** Explicit rules: label, declared language, menu links, optional marker and switch. */
    public static function validate( $profiles ) {
        if ( ! is_array( $profiles ) || ! $profiles || count( $profiles ) > 5 ) {
            return null;
        }
        $clean = array();
        $seen = array();
        foreach ( $profiles as $profile ) {
            if ( ! is_array( $profile ) ) {
                return null;
            }
            $item = array();
            foreach ( array( 'market', 'language', 'menu', 'menu_text', 'marker', 'market_text', 'switch' ) as $key ) {
                $value = $profile[ $key ] ?? '';
                if ( ! is_string( $value ) || strlen( $value ) > 200 ) {
                    return null;
                }
                $item[ $key ] = sanitize_text_field( $value );
            }
            if ( '' === $item['market'] || ( $item['language'] && ! preg_match( '/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8})*$/iD', $item['language'] ) ) ) {
                return null;
            }
            foreach ( array( 'menu', 'marker', 'switch' ) as $key ) {
                if ( ! self::selector( $item[ $key ] ) ) {
                    return null;
                }
            }
            foreach ( array( 'pages', 'required', 'forbidden', 'targets' ) as $key ) {
                $paths = self::paths( $profile[ $key ] ?? '' );
                if ( null === $paths ) {
                    return null;
                }
                $item[ $key ] = implode( "\n", $paths );
                if ( 'pages' === $key ) {
                    if ( ! $paths ) {
                        return null;
                    }
                    foreach ( $paths as $path ) {
                        $identity = rtrim( $path, '/' );
                        if ( isset( $seen[ $identity ] ) ) {
                            return null;
                        }
                        $seen[ $identity ] = true;
                    }
                }
            }
            $clean[] = $item;
        }
        return count( $seen ) <= self::MAX_PAGES ? $clean : null;
    }

    private static function rule_paths( $value ) {
        return '' === $value ? array() : explode( "\n", $value );
    }

    private static function link_path( $href, $url ) {
        if ( ! is_string( $href ) || '' === $href || '#' === $href[0] || '?' === $href[0] || preg_match( '~^(?!https?://)[a-z][a-z0-9+.-]*:~i', $href ) ) {
            return '';
        }
        $absolute = WP_Http::make_absolute_url( $href, $url );
        $parts = wp_parse_url( $absolute );
        $origin = self::site_origin();
        if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
            return '';
        }
        $link_origin = ( $parts['scheme'] ?? '' ) . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
        return 0 === strcasecmp( $origin, $link_origin ) ? self::site_path( $parts['path'] ?? '/' ) : '';
    }

    private static function links( $xpath, $nodes, $url, $exclude ) {
        $paths = array();
        foreach ( $nodes as $node ) {
            foreach ( $xpath->query( './/a[@href]', $node ) as $anchor ) {
                // Market selector is allowed to link across markets, even within a menu.
                $skip = false;
                for ( $parent = $anchor; $parent; $parent = $parent->parentNode ) {
                    foreach ( $exclude as $other ) {
                        if ( $parent->isSameNode( $other ) ) {
                            $skip = true;
                            break 2;
                        }
                    }
                    if ( $parent->isSameNode( $node ) ) {
                        break;
                    }
                }
                if ( ! $skip ) {
                    $path = self::link_path( $anchor->getAttribute( 'href' ), $url );
                    if ( $path ) {
                        $paths[ $path ] = true;
                    }
                }
            }
        }
        $paths = array_keys( $paths );
        sort( $paths, SORT_STRING );
        return $paths;
    }

    /** Exact link or a descendant of a configured path; "/" is exact only. */
    public static function matches( array $links, $expected ) {
        $target = rtrim( $expected, '/' );
        foreach ( $links as $link ) {
            $path = rtrim( $link, '/' );
            if ( $path === $target || ( '' !== $target && 0 === strpos( $path, $target . '/' ) ) ) {
                return true;
            }
        }
        return false;
    }

    private static function check( $state, $reason, $evidence = array() ) {
        return array( 'state' => $state, 'reason' => $reason, 'evidence' => $evidence );
    }

    public static function language_matches( $expected, $actual ) {
        $expected = strtolower( str_replace( '_', '-', $expected ) );
        $actual = strtolower( str_replace( '_', '-', $actual ) );
        return $expected === $actual || ( false === strpos( $expected, '-' ) && 0 === strpos( $actual, $expected . '-' ) );
    }

    private static function contains_text( $nodes, $expected ) {
        foreach ( $nodes as $node ) {
            $text = preg_replace( '/\s+/u', ' ', $node->textContent );
            if ( ! is_string( $text ) ) {
                continue;
            }
            $position = function_exists( 'mb_stripos' ) ? mb_stripos( $text, $expected, 0, 'UTF-8' ) : stripos( $text, $expected );
            if ( false !== $position ) {
                return true;
            }
        }
        return false;
    }

    /** Evidence to help configure a selector without assuming an expected menu. */
    private static function candidates( $xp ) {
        $selectors = array();
        foreach ( $xp->query( '//nav | //*[@role="navigation"]' ) as $nav ) {
            $id = $nav->getAttribute( 'id' );
            if ( $id && self::selector( '#' . $id ) ) {
                $selectors[] = '#' . $id;
            }
            foreach ( preg_split( '/\s+/', trim( $nav->getAttribute( 'class' ) ), -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
                $selector = strtolower( $nav->nodeName ) . '.' . $class;
                if ( self::selector( $selector ) ) {
                    $selectors[] = $selector;
                }
            }
        }
        return array_slice( array_values( array_unique( $selectors ) ), 0, 30 );
    }

    /** Pure HTML evaluation, no network or data writes. */
    public static function inspect( $html, $url, array $profile ) {
        if ( ! class_exists( 'DOMDocument' ) ) {
            return array( 'html' => self::check( 'unavailable', 'dom_missing' ) );
        }
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors( true );
        try {
            // No external entity substitution, network access or browser scripting.
            $loaded = $dom->loadHTML( $html, LIBXML_NONET );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors( $previous );
        }
        if ( ! $loaded || ! $dom->getElementsByTagName( 'html' )->length || ! $dom->getElementsByTagName( 'body' )->length ) {
            return array( 'html' => self::check( 'unavailable', 'invalid_html' ) );
        }
        $xp = new DOMXPath( $dom );
        $root = $dom->getElementsByTagName( 'html' )->item( 0 );
        $lang = $root ? substr( $root->getAttribute( 'lang' ), 0, 40 ) : '';
        $out = array(
            'language' => self::check( ! $profile['language'] || ! $lang ? 'unavailable' : ( self::language_matches( $profile['language'], $lang ) ? 'ok' : 'error' ), 'declared_language', array( 'expected' => $profile['language'], 'observed' => $lang ) ),
        );
        if ( ! empty( $profile['auto'] ) ) {
            $out['language']['evidence']['source'] = $profile['language_source'] ?? '';
            return array_merge( $out, self::inspect_native_menu( $xp, $url, $profile, $lang ) );
        }
        $switch = $profile['switch'] ? $xp->query( self::xpath( $profile['switch'] ) ) : array();
        $switch_links = self::links( $xp, $switch, $url, array() );
        $menus = $profile['menu'] ? $xp->query( self::xpath( $profile['menu'] ) ) : array();
        $menu_links = self::links( $xp, $menus, $url, $switch );
        $missing = array();
        $forbidden = array();
        foreach ( self::rule_paths( $profile['required'] ) as $path ) {
            if ( ! self::matches( $menu_links, $path ) ) {
                $missing[] = $path;
            }
        }
        foreach ( self::rule_paths( $profile['forbidden'] ) as $path ) {
            if ( self::matches( $menu_links, $path ) ) {
                $forbidden[] = $path;
            }
        }
        $label_match = $profile['menu_text'] && count( $menus ) ? self::contains_text( $menus, $profile['menu_text'] ) : null;
        $menu_state = ! $profile['menu'] ? 'unavailable' : ( ! count( $menus ) || $missing || $forbidden || false === $label_match ? 'error' : ( $profile['required'] || $profile['forbidden'] || $profile['menu_text'] ? 'ok' : 'warning' ) );
        if ( 'ok' === $menu_state && count( $menus ) > 1 ) {
            // A broad selector cannot certify that each matching menu is correct.
            $menu_state = 'warning';
        }
        $out['menu'] = self::check( $menu_state, 'menu_rules', array(
            'selector' => $profile['menu'], 'containers' => count( $menus ),
            'missing' => $missing, 'forbidden' => $forbidden,
            'expected_text' => $profile['menu_text'], 'text_found' => $label_match,
            'links' => array_slice( $menu_links, 0, 60 ), 'link_count' => count( $menu_links ), 'candidate_selectors' => self::candidates( $xp ),
        ) );
        $markers = $profile['marker'] ? $xp->query( self::xpath( $profile['marker'] ) ) : array();
        $marker = count( $markers );
        $marker_text = $profile['market_text'] ?? '';
        $marker_match = $marker_text && $marker ? self::contains_text( $markers, $marker_text ) : null;
        $out['market'] = self::check( ! $profile['marker'] ? 'unavailable' : ( $marker && false !== $marker_match ? 'ok' : 'error' ), 'market_marker', array( 'market' => $profile['market'], 'selector' => $profile['marker'], 'matches' => $marker, 'expected_text' => $marker_text, 'text_found' => $marker_match ) );
        $missing_targets = array();
        foreach ( self::rule_paths( $profile['targets'] ) as $target ) {
            // Switch destinations must be exact, not descendants.
            $normalized = array_map( static function ( $path ) { return rtrim( $path, '/' ); }, $switch_links );
            if ( ! in_array( rtrim( $target, '/' ), $normalized, true ) ) {
                $missing_targets[] = $target;
            }
        }
        $out['switch'] = self::check( ! $profile['switch'] ? 'unavailable' : ( ! count( $switch ) || $missing_targets ? 'error' : ( $profile['targets'] ? 'ok' : 'warning' ) ), 'switch_links', array(
            'selector' => $profile['switch'], 'containers' => count( $switch ), 'missing' => $missing_targets, 'links' => array_slice( $switch_links, 0, 60 ),
        ) );
        // Signature from normalized navigation evidence, not from volatile page HTML.
        $out['signature'] = hash( 'sha256', wp_json_encode( array( $lang, $menu_links, $switch_links, $marker, $marker_match, $label_match, $menu_state ) ) );
        return $out;
    }

    /** Match actual native item identifiers, not a guessed CSS selector or a country flag. */
    private static function inspect_native_menu( $xp, $url, array $profile, $lang ) {
        $expected = array();
        foreach ( $profile['expected_menu'] ?? array() as $item ) {
            $expected[ (int) $item['id'] ] = $item;
        }
        $other = $profile['other_menus'] ?? array();
        $observed = array();
        $links = array();
        $containers = $xp->query( '//nav[not(ancestor::footer)] | //*[@role="navigation" and not(ancestor::footer)]' );
        foreach ( $containers as $nav ) {
            foreach ( $xp->query( './/a[@href]', $nav ) as $anchor ) {
                $path = self::link_path( $anchor->getAttribute( 'href' ), $url );
                if ( $path ) {
                    $links[ $path ] = true;
                }
                // Classic WordPress menu IDs can appear in the li ID or class.
                for ( $node = $anchor; $node && ! $node->isSameNode( $nav ); $node = $node->parentNode ) {
                    if ( ! $node instanceof DOMElement ) {
                        continue;
                    }
                    $identity = $node->getAttribute( 'id' ) . ' ' . $node->getAttribute( 'class' );
                    if ( preg_match( '/(?:^|\s)menu-item-(\d+)(?:\s|$)/', $identity, $match ) ) {
                        $id = (int) $match[1];
                        $observed[ $id ] = array(
                            'path' => $path,
                            'text' => sanitize_text_field( substr( $anchor->textContent, 0, 180 ) ),
                        );
                        break;
                    }
                }
            }
        }
        $matched = array_intersect_key( $observed, $expected );
        $wrong = array_diff_key( array_intersect_key( $observed, $other ), $expected );
        $missing = array_diff_key( $expected, $observed );
        $changed = array();
        $cross_market = array();
        foreach ( $matched as $id => $item ) {
            $rule = $expected[ $id ];
            $target = $rule['target_market'] ?? '';
            if ( $target && 'Global' !== $profile['market'] && $target !== $profile['market'] ) {
                $cross_market[] = array( 'id' => $id, 'target_market' => $target, 'observed' => $item );
            }
            $text = trim( preg_replace( '/\s+/u', ' ', $rule['text'] ) ?? '' );
            $seen = trim( preg_replace( '/\s+/u', ' ', $item['text'] ) ?? '' );
            if ( ( $rule['path'] && rtrim( $rule['path'], '/' ) !== rtrim( $item['path'], '/' ) )
                || ( $text && $text !== $seen ) ) {
                $changed[] = array( 'id' => $id, 'expected' => array( 'path' => $rule['path'], 'text' => $rule['text'] ), 'observed' => $item );
            }
        }
        $state = 'unavailable';
        if ( $expected ) {
            if ( $wrong && ! $matched ) {
                $state = 'error';
            } elseif ( $wrong || $changed || $cross_market || count( $expected ) >= 150 || ( $matched && $missing ) ) {
                $state = 'warning';
            } elseif ( $matched ) {
                $state = 'ok';
            }
        }
        $foreign = array();
        foreach ( array_keys( $wrong ) as $id ) {
            $foreign[] = array( 'id' => $id, 'market' => $other[ $id ], 'observed' => $observed[ $id ] );
        }
        $paths = array_keys( $links );
        sort( $paths, SORT_STRING );
        $ids = array_keys( $observed );
        sort( $ids, SORT_NUMERIC );
        return array(
            'menu' => self::check( $state, 'native_menu_identity', array(
                'expected_items' => count( $expected ), 'matched_items' => count( $matched ),
                'foreign_items' => array_slice( $foreign, 0, 30 ), 'foreign_count' => count( $foreign ),
                'missing_count' => count( $missing ), 'changed_count' => count( $changed ),
                'cross_market_count' => count( $cross_market ), 'cross_market_items' => array_slice( $cross_market, 0, 20 ),
                'menu_item_limit_reached' => count( $expected ) >= 150,
                'changed_items' => array_slice( $changed, 0, 20 ), 'observed_items' => array_slice( $ids, 0, 80 ),
                'candidate_selectors' => self::candidates( $xp ), 'links' => array_slice( $paths, 0, 40 ),
            ) ),
            // The assignment comes from configuration, not the visitor's language.
            // Country switches have no native menu item identity and are not classified as foreign.
            'market' => self::check( ! $expected || ! $matched ? ( $wrong && $expected ? 'error' : 'unavailable' ) : ( $wrong || $cross_market ? 'warning' : 'ok' ), 'native_market_menu', array(
                'expected' => $profile['market'], 'foreign_count' => count( $foreign ), 'cross_market_count' => count( $cross_market ),
            ) ),
            'signature' => hash( 'sha256', wp_json_encode( array( $lang, $ids, $paths, $changed ) ) ),
        );
    }

    private static function probe( array $sample ) {
        $path = self::site_path( $sample['path'] );
        $url = self::site_origin() . $path;
        $result = array( 'path' => $sample['path'], 'market' => $sample['profile']['market'], 'repeat' => $sample['repeat'], 'type' => $sample['type'] ?? 'manual', 'observed_at' => gmdate( 'c' ), 'checks' => array() );
        if ( ! $path || ! self::site_origin() ) {
            $result['checks']['http'] = self::check( 'unavailable', 'invalid_site_url' );
            return $result;
        }
        $response = wp_safe_remote_get( $url, array( 'timeout' => 6, 'redirection' => 0, 'limit_response_size' => self::MAX_BYTES, 'headers' => array( 'Accept' => 'text/html,application/xhtml+xml' ), 'cookies' => array() ) );
        if ( is_wp_error( $response ) ) {
            $result['checks']['http'] = self::check( 'unavailable', 'http_failed', array( 'code' => sanitize_key( $response->get_error_code() ) ) );
            return $result;
        }
        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = wp_remote_retrieve_body( $response );
        $type = (string) wp_remote_retrieve_header( $response, 'content-type' );
        $state = 200 === $code ? 'ok' : ( 404 === $code || 410 === $code ? 'error' : 'warning' );
        $result['checks']['http'] = self::check( $state, 'http_status', array( 'status' => $code ) );
        if ( 200 !== $code ) {
            return $result;
        }
        if ( strlen( $body ) >= self::MAX_BYTES || ! $body || ! preg_match( '~^(text/html|application/xhtml\+xml)(?:;|$)~i', $type ) ) {
            $result['checks']['html'] = self::check( 'unavailable', 'html_incomplete' );
            return $result;
        }
        $inspection = self::inspect( $body, $url, $sample['profile'] );
        if ( isset( $inspection['signature'] ) ) {
            $result['signature'] = $inspection['signature'];
            unset( $inspection['signature'] );
        }
        $result['checks'] += $inspection;
        return $result;
    }

    private static function samples( array $profiles ) {
        $samples = array();
        foreach ( $profiles as $profile ) {
            foreach ( self::rule_paths( $profile['pages'] ) as $path ) {
                $samples[] = array( 'path' => $path, 'profile' => $profile, 'repeat' => false );
            }
        }
        if ( count( array_unique( array_column( $profiles, 'market' ) ) ) > 1 ) {
            $repeat = $samples[0];
            $repeat['repeat'] = true;
            $samples[] = $repeat;
        }
        return $samples;
    }

    private static function public_report( array $run ) {
        $last = $run['results'][ count( $run['results'] ) - 1 ] ?? array();
        return array( 'schema' => 1, 'updated_at' => $run['updated_at'] ?? ( $last['observed_at'] ?? $run['started_at'] ), 'mode' => $run['mode'] ?? 'manual', 'coverage' => $run['coverage'] ?? array(),
            'discovered_markets' => $run['discovered_markets'] ?? null, 'default_market' => $run['default_market'] ?? null, 'source' => 'anonymous_same_site_html', 'site' => home_url( '/' ), 'started_at' => $run['started_at'], 'status' => $run['status'],
            'total' => count( $run['samples'] ), 'processed' => count( $run['results'] ), 'profiles' => $run['profiles'], 'results' => $run['results'] );
    }

    private static function store( array &$run ) {
        $run['updated_at'] = gmdate( 'c' );
        set_transient( self::transient_key(), $run, HOUR_IN_SECONDS );
    }

    public static function ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Access denied.', 'taxocommerce-system-check' ) ), 403 );
        }
        check_ajax_referer( 'taxocommerce_system_check_coherence', 'nonce' );
        $command = isset( $_POST['command'] ) && is_string( $_POST['command'] ) ? sanitize_key( wp_unslash( $_POST['command'] ) ) : '';
        if ( ! in_array( $command, array( 'start', 'start_auto', 'status', 'pause', 'resume', 'stop', 'step' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Invalid operation.', 'taxocommerce-system-check' ) ), 400 );
        }
        // Decode and sanitize all request inputs in this nonce-verified handler.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and every field validated by validate() before use.
        $json = isset( $_POST['profiles'] ) && is_string( $_POST['profiles'] ) ? wp_unslash( $_POST['profiles'] ) : '';
        $token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
        $index = isset( $_POST['index'] ) && is_scalar( $_POST['index'] ) ? absint( wp_unslash( $_POST['index'] ) ) : -1;
        // Serialize every mutation, including start/stop, across administrators.
        // Lock expires only after a conservative window, well beyond HTTP timeout.
        $now = time();
        $held = get_option( self::LOCK, 0 );
        if ( $held && (int) $held < $now - 60 ) {
            delete_option( self::LOCK );
        }
        if ( ! add_option( self::LOCK, $now, '', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Another check is active. Retry later.', 'taxocommerce-system-check' ) ), 429 );
        }
        try {
            $response = self::command( $command, $json, $token, $index );
        } finally {
            delete_option( self::LOCK );
        }
        if ( 200 !== $response['status'] ) {
            wp_send_json_error( $response['data'], $response['status'] );
        }
        wp_send_json_success( $response['data'] );
    }

    private static function outcome( $status, array $data ) {
        return array( 'status' => $status, 'data' => $data );
    }

    private static function command( $command, $json, $token, $index ) {
        $run = get_transient( self::transient_key() );
        // Status is scoped to the authenticated administrator. A supplied token
        // must still match, so an old tab cannot take over a replacement run.
        if ( 'status' === $command ) {
            if ( '' !== $token && ( ! is_array( $run ) || ! hash_equals( $run['token'], $token ) ) ) {
                return self::outcome( 409, array( 'message' => __( 'Sample changed. Start a new check.', 'taxocommerce-system-check' ) ) );
            }
            return self::outcome( 200, array( 'token' => is_array( $run ) ? $run['token'] : '',
                'report' => is_array( $run ) ? self::public_report( $run ) : null ) );
        }
        if ( in_array( $command, array( 'start', 'start_auto' ), true ) && is_array( $run ) && in_array( $run['status'], array( 'running', 'paused' ), true ) ) {
            return self::outcome( 409, array( 'message' => __( 'Another check is active. Retry later.', 'taxocommerce-system-check' ) ) );
        }
        if ( 'start_auto' === $command ) {
            if ( ! class_exists( 'TaxoCommerce_System_Check_Coherence_Sample', false ) ) {
                return self::outcome( 503, array( 'message' => __( 'Coherence module is unavailable.', 'taxocommerce-system-check' ) ) );
            }
            $plan = TaxoCommerce_System_Check_Coherence_Sample::build();
            if ( empty( $plan['samples'] ) ) {
                return self::outcome( 400, array( 'message' => __( 'No public sample available.', 'taxocommerce-system-check' ) ) );
            }
            $run = array( 'token' => wp_generate_uuid4(), 'started_at' => gmdate( 'c' ), 'status' => 'running',
                'mode' => 'automatic', 'coverage' => $plan['coverage'], 'discovered_markets' => $plan['discovered_markets'],
                'default_market' => $plan['default_market'], 'rules' => $plan['rules'],
                'profiles' => array(), 'samples' => $plan['samples'], 'results' => array(), 'next_at' => 0 );
            self::store( $run );
            return self::outcome( 200, array( 'token' => $run['token'], 'report' => self::public_report( $run ) ) );
        }
        if ( 'start' === $command ) {
            $profiles = strlen( $json ) <= 24000 ? self::validate( json_decode( $json, true, 16 ) ) : null;
            if ( ! $profiles ) {
                return self::outcome( 400, array( 'message' => __( 'Invalid rules or sample. Check the paths, selectors and limits.', 'taxocommerce-system-check' ) ) );
            }
            $run = array( 'token' => wp_generate_uuid4(), 'started_at' => gmdate( 'c' ), 'status' => 'running', 'profiles' => $profiles, 'samples' => self::samples( $profiles ), 'results' => array(), 'next_at' => 0 );
            update_option( self::OPTION, $profiles, false );
            self::store( $run );
            return self::outcome( 200, array( 'token' => $run['token'], 'report' => self::public_report( $run ) ) );
        }
        if ( ! is_array( $run ) || ! hash_equals( $run['token'], $token ) ) {
            return self::outcome( 409, array( 'message' => __( 'No active sample. Start a new check.', 'taxocommerce-system-check' ) ) );
        }
        // Terminal reports are immutable, and repeated control commands are
        // harmless if the previous response was lost on the network.
        if ( in_array( $run['status'], array( 'stopped', 'complete' ), true ) ) {
            return self::outcome( 200, array( 'report' => self::public_report( $run ) ) );
        }
        if ( in_array( $command, array( 'pause', 'resume', 'stop' ), true ) ) {
            $status = array( 'pause' => 'paused', 'resume' => 'running', 'stop' => 'stopped' )[ $command ];
            if ( $run['status'] !== $status ) {
                $run['status'] = $status;
                self::store( $run );
            }
            return self::outcome( 200, array( 'report' => self::public_report( $run ) ) );
        }
        // A paused run cannot be advanced by a stale tab. A step whose
        // response was lost returns the checkpoint instead of probing again.
        if ( 'running' !== $run['status'] || ( $index >= 0 && $index < count( $run['results'] ) ) ) {
            return self::outcome( 200, array( 'report' => self::public_report( $run ) ) );
        }
        $cooldown = (float) get_transient( 'tcs_coherence_next_probe' );
        if ( $run['next_at'] > microtime( true ) || $cooldown > microtime( true ) ) {
            return self::outcome( 429, array( 'message' => __( 'Another check is active. Retry later.', 'taxocommerce-system-check' ) ) );
        }
        if ( $index !== count( $run['results'] ) || ! isset( $run['samples'][ $index ] ) ) {
            return self::outcome( 409, array( 'message' => __( 'Sample changed. Start a new check.', 'taxocommerce-system-check' ) ) );
        }
        $sample = $run['samples'][ $index ];
        if ( ! empty( $sample['profile']['auto'] ) ) {
            $sample['profile'] += $run['rules'][ $sample['profile']['market'] ] ?? array();
        }
        $result = self::probe( $sample );
        if ( $result['repeat'] ) {
            $first = $run['results'][0]['signature'] ?? '';
            $last = $result['signature'] ?? '';
            $result['checks']['repeat'] = self::check( ! $first || ! $last ? 'unavailable' : ( hash_equals( $first, $last ) ? 'ok' : 'warning' ), 'repeat_observation' );
        }
        $run['results'][] = $result;
        $run['next_at'] = microtime( true ) + 1;
        set_transient( 'tcs_coherence_next_probe', $run['next_at'], 5 );
        if ( count( $run['results'] ) === count( $run['samples'] ) ) {
            $run['status'] = 'complete';
        } else {
            // Persist the existing protective pause even if the browser
            // disconnects before it receives this response.
            $http = $result['checks']['http'] ?? array();
            $code = $http['evidence']['status'] ?? 0;
            if ( in_array( $code, array( 423, 429, 500, 502, 503, 504 ), true ) || 'http_failed' === ( $http['reason'] ?? '' ) ) {
                $run['status'] = 'paused';
            }
        }
        self::store( $run );
        return self::outcome( 200, array( 'report' => self::public_report( $run ) ) );
    }

    public static function download() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Access denied.', 'taxocommerce-system-check' ) );
        }
        check_admin_referer( 'taxocommerce_system_check_coherence_json' );
        $run = get_transient( self::transient_key() );
        if ( ! is_array( $run ) ) {
            wp_die( esc_html__( 'No saved sample.', 'taxocommerce-system-check' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=UTF-8' );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-coherence.json"' );
        echo wp_json_encode( self::public_report( $run ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
        exit;
    }

    /** Suggestions only: never assign a market based on post type or language. */
    private static function suggestions() {
        $paths = array( wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ?: '/' );
        foreach ( array( 'page', 'post', 'product' ) as $type ) {
            if ( post_type_exists( $type ) ) {
                foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'numberposts' => 2, 'fields' => 'ids', 'has_password' => false ) ) as $id ) {
                    $path = self::site_path( wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) );
                    if ( $path ) {
                        $paths[] = $path;
                    }
                }
            }
        }
        if ( taxonomy_exists( 'product_cat' ) ) {
            $terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'number' => 2 ) );
            if ( is_array( $terms ) ) {
                foreach ( $terms as $term ) {
                    $link = get_term_link( $term );
                    if ( ! is_wp_error( $link ) ) {
                        $path = self::site_path( wp_parse_url( $link, PHP_URL_PATH ) );
                        if ( $path ) {
                            $paths[] = $path;
                        }
                    }
                }
            }
        }
        return array_values( array_unique( $paths ) );
    }

    public static function enqueue() {
        wp_enqueue_script( 'taxocommerce-system-check-coherence', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/coherence.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
        $run = get_transient( self::transient_key() );
        $fields = array(
            'market' => __( 'Market name', 'taxocommerce-system-check' ),
            'pages' => __( 'Sample paths (one per line)', 'taxocommerce-system-check' ),
            'language' => __( 'Expected HTML language (e.g. es or es-ES)', 'taxocommerce-system-check' ),
            'menu' => __( 'Menu selector (e.g. #primary-menu or nav.main-nav)', 'taxocommerce-system-check' ),
            'required' => __( 'Required menu paths (one per line)', 'taxocommerce-system-check' ),
            'forbidden' => __( 'Forbidden menu paths (one per line)', 'taxocommerce-system-check' ),
            'menu_text' => __( 'Expected menu text (optional)', 'taxocommerce-system-check' ),
            'marker' => __( 'Expected market marker selector (optional)', 'taxocommerce-system-check' ),
            'market_text' => __( 'Expected market label text (optional)', 'taxocommerce-system-check' ),
            'switch' => __( 'Market switcher selector (optional)', 'taxocommerce-system-check' ),
            'targets' => __( 'Expected switcher target paths (one per line)', 'taxocommerce-system-check' ),
        );
        wp_localize_script( 'taxocommerce-system-check-coherence', 'tcsCoherence', array(
            'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'taxocommerce_system_check_coherence' ),
            'profiles' => get_option( self::OPTION, array() ), 'fields' => $fields, 'suggestions' => self::suggestions(),
            'report' => is_array( $run ) ? self::public_report( $run ) : null,
            'token' => is_array( $run ) ? $run['token'] : '',
            'labels' => array(
                'remove' => __( 'Remove market', 'taxocommerce-system-check' ), 'market' => __( 'Market', 'taxocommerce-system-check' ),
                'page' => __( 'Page', 'taxocommerce-system-check' ), 'check' => __( 'Check', 'taxocommerce-system-check' ),
                'state' => __( 'State', 'taxocommerce-system-check' ), 'evidence' => __( 'Evidence', 'taxocommerce-system-check' ),
                'ok' => __( 'Correct', 'taxocommerce-system-check' ), 'warning' => __( 'Warning', 'taxocommerce-system-check' ),
                'error' => __( 'Error', 'taxocommerce-system-check' ), 'unavailable' => __( 'Not evaluable', 'taxocommerce-system-check' ),
                'http' => __( 'HTTP', 'taxocommerce-system-check' ), 'html' => __( 'HTML', 'taxocommerce-system-check' ),
                'language' => __( 'Language', 'taxocommerce-system-check' ), 'menu' => __( 'Menu', 'taxocommerce-system-check' ),
                'switch' => __( 'Market selector', 'taxocommerce-system-check' ), 'repeat' => __( 'Repeated observation (not a cache proof)', 'taxocommerce-system-check' ),
                'running' => __( 'Running', 'taxocommerce-system-check' ), 'stopped' => __( 'Stopped', 'taxocommerce-system-check' ),
                'complete' => __( 'Complete', 'taxocommerce-system-check' ), 'paused' => __( 'Paused', 'taxocommerce-system-check' ),
                'failed' => __( 'Check interrupted. Saved results are retained.', 'taxocommerce-system-check' ),
                'browser_idle' => __( 'The browser is not processing batches; press Resume to continue.', 'taxocommerce-system-check' ),
                'last_updated' => __( 'Last updated', 'taxocommerce-system-check' ),
                'limit' => __( 'Maximum 5 markets and 20 pages in total.', 'taxocommerce-system-check' ),
                'declared_language' => __( 'Declared HTML language', 'taxocommerce-system-check' ),
                'menu_rules' => __( 'Configured menu rules', 'taxocommerce-system-check' ),
                'market_marker' => __( 'Configured market marker', 'taxocommerce-system-check' ),
                'switch_links' => __( 'Switcher destinations in HTML', 'taxocommerce-system-check' ),
                'repeat_observation' => __( 'Navigation signature comparison', 'taxocommerce-system-check' ),
                'http_status' => __( 'HTTP response status', 'taxocommerce-system-check' ),
                'http_failed' => __( 'Public HTTP request failed', 'taxocommerce-system-check' ),
                'html_incomplete' => __( 'HTML missing, truncated or unsupported', 'taxocommerce-system-check' ),
                'invalid_html' => __( 'HTML could not be parsed', 'taxocommerce-system-check' ),
                'dom_missing' => __( 'PHP DOM extension is unavailable', 'taxocommerce-system-check' ),
                'invalid_site_url' => __( 'Invalid site URL', 'taxocommerce-system-check' ),
                'type' => __( 'Content type', 'taxocommerce-system-check' ),
                'home' => __( 'Homepage', 'taxocommerce-system-check' ),
                'post' => __( 'Post', 'taxocommerce-system-check' ),
                'product_cat' => __( 'Product category', 'taxocommerce-system-check' ),
                'product' => __( 'Product', 'taxocommerce-system-check' ),
                'manual' => __( 'Manual', 'taxocommerce-system-check' ),
                'sampled' => __( 'Sampled', 'taxocommerce-system-check' ),
                'coverage' => __( 'Sample coverage by market', 'taxocommerce-system-check' ),
                'menu_missing' => __( 'No identifiable configured menu', 'taxocommerce-system-check' ),
                'native_menu_identity' => __( 'Native menu identity and labels', 'taxocommerce-system-check' ),
                'native_market_menu' => __( 'Expected market menu', 'taxocommerce-system-check' ),
                'not_sampled' => __( 'Not sampled', 'taxocommerce-system-check' ),
                'markets_found' => __( 'Discovered markets', 'taxocommerce-system-check' ),
                'menu_items' => __( 'Configured menu items', 'taxocommerce-system-check' ),
            ),
        ) );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        ?>
        <div class="wrap" id="tcs-coherence">
            <h2><?php esc_html_e( 'Market, language and menu coherence', 'taxocommerce-system-check' ); ?></h2>
            <p><?php esc_html_e( 'Run an automatic sample of published content by configured market. No manual selectors or URLs are required. External products are excluded.', 'taxocommerce-system-check' ); ?></p>
            <p><button class="button button-primary" type="button" id="tcs-coherence-auto"><?php esc_html_e( 'Run automatic sample', 'taxocommerce-system-check' ); ?></button></p>
            <p><?php esc_html_e( 'Up to 42 pages across six markets. The report shows the sampled types and gaps, the declared language, the expected menu and actual navigation evidence.', 'taxocommerce-system-check' ); ?></p>
            <p><?php esc_html_e( 'Checks compare public anonymous HTML with configured data, not a translation of the full text or visual browser rendering.', 'taxocommerce-system-check' ); ?></p>
            <form id="tcs-coherence-form">
            <details id="tcs-coherence-advanced"><summary><?php esc_html_e( 'Advanced manual checks', 'taxocommerce-system-check' ); ?></summary>
            <p><?php esc_html_e( 'Define the expected rules for each market and select representative public paths. No market is inferred from language. Opening this tab does not request public pages.', 'taxocommerce-system-check' ); ?></p>
            <p><?php esc_html_e( 'Use site-relative paths starting with /, without query strings. Menu paths match exactly or by descendant; switcher targets match exactly. Selectors accept a tag, #id, .class or tag.class. Missing expectations are not evaluable.', 'taxocommerce-system-check' ); ?></p>
            <p><?php esc_html_e( 'The sample checks server-rendered anonymous HTML, not JavaScript, visual layout or the entire catalogue. A repeated first page after other markets is only a consistency observation, not proof of cache isolation.', 'taxocommerce-system-check' ); ?></p>
            <details><summary><?php esc_html_e( 'Suggested sample paths (not assigned to a market)', 'taxocommerce-system-check' ); ?></summary><pre id="tcs-coherence-suggestions"></pre></details>
                <div id="tcs-coherence-profiles"></div>
                <p><button type="button" class="button" id="tcs-coherence-add"><?php esc_html_e( 'Add market', 'taxocommerce-system-check' ); ?></button></p>
                <p><?php esc_html_e( 'Maximum 20 pages, 5 markets, one request at a time, at least one second between requests. Results are saved for one hour per administrator.', 'taxocommerce-system-check' ); ?></p>
                <p>
                    <button class="button" type="submit"><?php esc_html_e( 'Run sample', 'taxocommerce-system-check' ); ?></button>
                </p>
            </details>
                <p>
                    <button class="button" type="button" id="tcs-coherence-pause" disabled><?php esc_html_e( 'Pause / resume', 'taxocommerce-system-check' ); ?></button>
                    <button class="button" type="button" id="tcs-coherence-stop" disabled><?php esc_html_e( 'Stop', 'taxocommerce-system-check' ); ?></button>
                    <a class="button" href="<?php echo esc_url( wp_nonce_url( add_query_arg( 'action', 'taxocommerce_system_check_coherence_json', admin_url( 'admin-post.php' ) ), 'taxocommerce_system_check_coherence_json' ) ); ?>"><?php esc_html_e( 'Download JSON', 'taxocommerce-system-check' ); ?></a>
                </p>
            </form>
            <p id="tcs-coherence-status" role="status" aria-live="polite"></p>
            <div id="tcs-coherence-results"></div>
        </div>
        <?php
    }
}
