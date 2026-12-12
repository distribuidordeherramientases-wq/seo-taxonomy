<?php
/**
 * Browser-driven, read-only cross-plugin reference inventory.
 *
 * @package TaxoCommerceSystemCheck
 */

defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Unused_Code {
    const ACTION = 'tcs_unused_code';
    const EXPORT = 'tcs_unused_code_json';
    const MAX_FILES = 18000;
    const MAX_SYMBOLS = 20000;
    const MAX_FILE_BYTES = 1048576;
    const MAX_STATE_BYTES = 16777216;
    const CHUNK_BYTES = 262144;
    const MAX_DIRS = 20000;
    const TTL = 86400;
    const SCHEMA = 2;

    public static function boot() {
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
        add_action( 'admin_post_' . self::EXPORT, array( __CLASS__, 'export' ) );
        add_filter( 'taxocommerce_system_check_process_workers', array( __CLASS__, 'process_rows' ) );
        add_filter( 'taxocommerce_system_check_stop_worker', array( __CLASS__, 'process_stop' ), 10, 2 );
    }

    private static function key() {
        return 'tcs_unused_' . get_current_blog_id() . '_' . get_current_user_id();
    }

    private static function monitor_key() {
        return 'tcs_unused_monitor_' . get_current_blog_id() . '_' . get_current_user_id();
    }

    /** Light progress metadata: never load the large JSON analysis on Processes. */
    public static function process_rows( $rows ) {
        if ( ! self::allowed() ) {
            return $rows;
        }
        $info = get_transient( self::monitor_key() );
        if ( is_array( $info ) && in_array( (string) ( $info['status'] ?? '' ), array( 'running', 'paused' ), true ) ) {
            $rows[] = array(
                'id' => 'unused-code',
                'label' => __( 'Auditoría de código sin uso', 'taxocommerce-system-check' ),
                'status' => sanitize_key( $info['status'] ),
                'detail' => sprintf(
                    // translators: 1: phase, 2: last activity UTC.
                    __( 'Fase: %1$s · Último bloque: %2$s UTC. Depende de la pestaña del navegador.', 'taxocommerce-system-check' ),
                    sanitize_key( (string) ( $info['phase'] ?? '' ) ),
                    gmdate( 'Y-m-d H:i:s', absint( $info['updated'] ?? 0 ) )
                ),
                'can_stop' => 'running' === $info['status'],
            );
        }
        return $rows;
    }

    /** Fences the next checkpoint of this administrator's current scan only. */
    public static function process_stop( $stopped, $id ) {
        if ( $stopped || 'unused-code' !== $id || ! self::allowed() ) {
            return $stopped;
        }
        $info = get_transient( self::monitor_key() );
        if ( ! is_array( $info ) || 'running' !== ( $info['status'] ?? '' ) || empty( $info['started_at'] ) ) {
            return false;
        }
        set_transient( self::monitor_key() . '_stop', (string) $info['started_at'], self::TTL );
        $info['status'] = 'paused';
        set_transient( self::monitor_key(), $info, self::TTL );
        return true;
    }

    private static function allowed() {
        return current_user_can( 'manage_options' ) && ( ! is_multisite() || current_user_can( 'manage_network_plugins' ) );
    }

    private static function manifest_valid( $manifest ) {
        return is_array( $manifest ) && isset( $manifest['generation'], $manifest['parts'], $manifest['encoding'] )
            && is_string( $manifest['generation'] ) && preg_match( '/^[a-f0-9-]{36}$/D', $manifest['generation'] )
            && is_int( $manifest['parts'] ) && $manifest['parts'] >= 1 && $manifest['parts'] <= 64
            && in_array( $manifest['encoding'], array( 'json', 'zlib64' ), true );
    }

    private static function chunk_key( $manifest, $index ) {
        return self::key() . '_' . $manifest['generation'] . '_' . $index;
    }

    private static function discard_chunks( $manifest ) {
        if ( self::manifest_valid( $manifest ) ) {
            for ( $i = 0; $i < $manifest['parts']; ++$i ) {
                delete_transient( self::chunk_key( $manifest, $i ) );
            }
        }
    }

    /**
     * Private expiring snapshot, split to avoid object-cache item limits.
     * Publish the manifest only after every chunk is stored.
     */
    public static function state() {
        $manifest = get_transient( self::key() );
        if ( ! self::manifest_valid( $manifest ) ) {
            return false;
        }
        $payload = '';
        for ( $i = 0; $i < $manifest['parts']; ++$i ) {
            $chunk = get_transient( self::chunk_key( $manifest, $i ) );
            if ( ! is_string( $chunk ) || strlen( $chunk ) > self::CHUNK_BYTES ) {
                return false;
            }
            $payload .= $chunk;
        }
        if ( 'zlib64' === $manifest['encoding'] ) {
            if ( ! function_exists( 'gzuncompress' ) ) {
                return false;
            }
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only our compressed, private JSON snapshot; never execute decoded content.
            $compressed = base64_decode( $payload, true );
            $payload = is_string( $compressed ) ? gzuncompress( $compressed, self::MAX_STATE_BYTES ) : false;
        }
        if ( ! is_string( $payload ) || strlen( $payload ) > self::MAX_STATE_BYTES ) {
            return false;
        }
        $state = json_decode( $payload, true );
        return is_array( $state ) && self::SCHEMA === ( $state['schema'] ?? 0 ) ? $state : false;
    }

    public static function save( &$state ) {
        $json = wp_json_encode( $state, JSON_INVALID_UTF8_SUBSTITUTE );
        if ( ! is_string( $json ) || strlen( $json ) > self::MAX_STATE_BYTES ) {
            if ( 'running' === $state['status'] ) {
                self::omit( $state, 'state_budget' );
                self::finish( $state, true );
                $json = wp_json_encode( $state, JSON_INVALID_UTF8_SUBSTITUTE );
            }
        }
        if ( ! is_string( $json ) || strlen( $json ) > self::MAX_STATE_BYTES ) {
            return false;
        }
        $encoding = 'json';
        $payload = $json;
        if ( function_exists( 'gzcompress' ) && function_exists( 'gzuncompress' ) ) {
            $compressed = gzcompress( $json, 1 );
            if ( is_string( $compressed ) && strlen( $compressed ) * 1.34 < strlen( $json ) ) {
                // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Transport compressed JSON in UTF-8-safe WordPress transient values.
                $payload = base64_encode( $compressed );
                $encoding = 'zlib64';
            }
        }
        unset( $json, $compressed );
        $parts = str_split( $payload, self::CHUNK_BYTES );
        unset( $payload );
        if ( count( $parts ) > 64 ) {
            return false;
        }
        $old = get_transient( self::key() );
        $manifest = array( 'generation' => wp_generate_uuid4(), 'parts' => count( $parts ), 'encoding' => $encoding );
        foreach ( $parts as $index => $part ) {
            if ( ! set_transient( self::chunk_key( $manifest, $index ), $part, self::TTL ) ) {
                self::discard_chunks( $manifest );
                return false;
            }
        }
        if ( ! set_transient( self::key(), $manifest, self::TTL ) ) {
            self::discard_chunks( $manifest );
            return false;
        }
        // Keep only the current report. Abandoned writes also expire by TTL.
        self::discard_chunks( $old );
        return true;
    }

    public static function speeds() {
        return array( 1 => array( 2, 5000 ), 2 => array( 4, 3000 ), 3 => array( 8, 2000 ), 4 => array( 12, 1200 ), 5 => array( 20, 800 ) );
    }

    private static function omit( &$state, $reason, $relative = '' ) {
        $state['omitted'][ $reason ] = ( $state['omitted'][ $reason ] ?? 0 ) + 1;
        if ( count( $state['omitted_examples'] ) < 60 ) {
            $state['omitted_examples'][] = array( 'reason' => $reason, 'file' => $relative );
        }
    }

    private static function path( $root, $relative ) {
        $path = $root['path'] . ( '' === $relative ? '' : '/' . $relative );
        $real = realpath( $path );
        if ( false === $real || is_link( $path ) ) {
            return false;
        }
        $real = wp_normalize_path( $real );
        return $real === $root['path'] || 0 === strpos( $real, $root['path'] . '/' ) ? $real : false;
    }

    private static function label( $root, $relative ) {
        return $root['label'] . ( '' === $relative ? '' : '/' . $relative );
    }

    private static function test_path( $relative ) {
        return (bool) preg_match( '~(^|/)(tests?|fixtures|specs?|__tests__)(/|$)|-smoke\.php$~i', $relative );
    }

    private static function record_file( &$state, $root_id, $relative ) {
        $root = $state['roots'][ $root_id ];
        $label = self::label( $root, $relative );
        if ( count( $state['files'] ) >= self::MAX_FILES ) {
            self::omit( $state, 'file_limit', $label );
            return;
        }
        $path = self::path( $root, $relative );
        if ( ! $path || ! is_file( $path ) || ! is_readable( $path ) ) {
            self::omit( $state, 'unreadable_or_link', $label );
            return;
        }
        $size = filesize( $path );
        $time = filemtime( $path );
        if ( false === $size || false === $time || $size > self::MAX_FILE_BYTES ) {
            self::omit( $state, 'file_size_or_metadata', $label );
            return;
        }
        $test = self::test_path( $relative );
        $target = $root['family'] && ! $test && ! preg_match( '~(^|/)vendor(/|$)~i', $relative );
        if ( $target ) {
            $state['target_files'][] = count( $state['files'] );
        }
        $state['files'][] = array( $root_id, $relative, $size, $time, $test );
    }

    private static function add_root( &$state, $path, $label, $family, $active, $only = array() ) {
        $real = realpath( $path );
        if ( false === $real || ! is_dir( $real ) || ! is_readable( $real ) ) {
            self::omit( $state, 'root_unavailable', $label );
            return;
        }
        $real = untrailingslashit( wp_normalize_path( $real ) );
        foreach ( $state['roots'] as $id => $root ) {
            if ( $root['path'] === $real && $root['only'] === $only ) {
                $state['roots'][ $id ]['family'] = $root['family'] || $family;
                $state['roots'][ $id ]['active'] = $root['active'] || $active;
                return;
            }
        }
        $id = count( $state['roots'] );
        $state['roots'][] = array( 'path' => $real, 'label' => $label, 'family' => $family, 'active' => $active, 'only' => $only );
        if ( $only ) {
            foreach ( $only as $file ) {
                if ( is_file( $real . '/' . $file ) ) {
                    self::record_file( $state, $id, $file );
                }
            }
        } else {
            $state['dirs'][] = array( $id, '' );
        }
    }

    /** Target the active family and search only active plugin roots for consumers. */
    public static function begin( $speed ) {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $state = array(
            'schema' => self::SCHEMA, 'scope' => 'active_plugins_only', 'status' => 'running', 'phase' => 'inventory',
            'speed' => max( 1, min( 5, (int) $speed ) ), 'started_at' => gmdate( 'c' ),
            'roots' => array(), 'plugins' => array(), 'dirs' => array(), 'files' => array(), 'target_files' => array(),
            'symbols' => array(), 'short' => array(), 'omitted' => array(), 'omitted_examples' => array(),
            'excluded_dirs' => 0, 'inactive_plugins_excluded' => 0, 'dir_count' => 0, 'cursor' => 0, 'definitions_read' => 0, 'references_read' => 0,
            'file_total' => 0, 'target_total' => 0, 'runtime_callbacks' => 0,
        );
        $groups = array();
        foreach ( get_plugins() as $entry => $data ) {
            if ( ! is_plugin_active( $entry ) ) {
                ++$state['inactive_plugins_excluded'];
                continue;
            }
            $folder = dirname( $entry );
            $slug = '.' === $folder ? basename( $entry, '.php' ) : $folder;
            $name = (string) ( $data['Name'] ?? '' );
            $family = (bool) preg_match( '/^taxocommerce(?:[\s_-]|$)/i', $name ) || (bool) preg_match( '/^taxocommerce(?:[_-]|$)/i', $slug );
            $active = true;
            $state['plugins'][] = array( 'entry' => $entry, 'name' => $name, 'version' => (string) ( $data['Version'] ?? '' ), 'family' => $family, 'active' => $active );
            $key = '.' === $folder ? $entry : $folder;
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = array( 'path' => WP_PLUGIN_DIR . ( '.' === $folder ? '' : '/' . $folder ), 'label' => 'plugins/' . $slug, 'family' => $family, 'active' => $active, 'only' => '.' === $folder ? array( basename( $entry ) ) : array() );
            } else {
                $groups[ $key ]['family'] = $groups[ $key ]['family'] || $family;
                $groups[ $key ]['active'] = $groups[ $key ]['active'] || $active;
            }
        }
        self::add_root( $state, ABSPATH . 'wp-includes', 'wordpress/wp-includes', false, true );
        self::add_root( $state, ABSPATH . 'wp-admin', 'wordpress/wp-admin', false, true );
        self::add_root( $state, ABSPATH, 'wordpress', false, true, array( 'index.php', 'wp-settings.php', 'wp-load.php', 'wp-blog-header.php', 'wp-cron.php', 'wp-login.php', 'wp-comments-post.php', 'wp-signup.php', 'wp-activate.php', 'wp-mail.php', 'wp-trackback.php', 'wp-links-opml.php', 'xmlrpc.php' ) );
        if ( defined( 'WPMU_PLUGIN_DIR' ) && is_dir( WPMU_PLUGIN_DIR ) ) {
            self::add_root( $state, WPMU_PLUGIN_DIR, 'mu-plugins', false, true );
        }
        self::add_root( $state, get_template_directory(), 'themes/parent', false, true );
        self::add_root( $state, get_stylesheet_directory(), 'themes/active', false, true );
        // Stack order: visit family directories first if a hosting limit is reached.
        uasort( $groups, static function ( $a, $b ) { return (int) $a['family'] <=> (int) $b['family']; } );
        foreach ( $groups as $group ) {
            self::add_root( $state, $group['path'], $group['label'], $group['family'], $group['active'], $group['only'] );
        }
        return $state;
    }

    private static function inventory_step( &$state ) {
        if ( ! $state['dirs'] || $state['dir_count'] >= self::MAX_DIRS || count( $state['files'] ) >= self::MAX_FILES ) {
            if ( $state['dirs'] ) {
                self::omit( $state, 'inventory_limit' );
            }
            $state['dirs'] = array();
            $state['file_total'] = count( $state['files'] );
            $state['target_total'] = count( $state['target_files'] );
            $state['phase'] = 'declarations';
            $state['cursor'] = 0;
            return;
        }
        list( $id, $relative ) = array_pop( $state['dirs'] );
        ++$state['dir_count'];
        $root = $state['roots'][ $id ];
        $path = self::path( $root, $relative );
        $label = self::label( $root, $relative );
        if ( ! $path || ! is_dir( $path ) || ! is_readable( $path ) ) {
            self::omit( $state, 'directory_unavailable', $label );
            return;
        }
        try {
            $entries = new FilesystemIterator( $path, FilesystemIterator::SKIP_DOTS );
            $count = 0;
            $started = microtime( true );
            foreach ( $entries as $entry ) {
                if ( ++$count > 4000 || microtime( true ) - $started > 1.2 || count( $state['files'] ) >= self::MAX_FILES ) {
                    self::omit( $state, 'directory_or_file_limit', $label );
                    break;
                }
                $name = $entry->getFilename();
                $child = ( '' === $relative ? '' : $relative . '/' ) . $name;
                if ( $entry->isLink() ) {
                    self::omit( $state, 'symlink', self::label( $root, $child ) );
                } elseif ( $entry->isDir() ) {
                    if ( in_array( strtolower( $name ), array( '.git', '.github', '.svn', 'node_modules', 'cache', 'logs', 'tmp', 'backups', 'uploads' ), true ) ) {
                        ++$state['excluded_dirs'];
                    } elseif ( count( $state['dirs'] ) < self::MAX_DIRS ) {
                        $state['dirs'][] = array( $id, $child );
                    } else {
                        self::omit( $state, 'directory_limit', self::label( $root, $child ) );
                    }
                } elseif ( $entry->isFile() && in_array( strtolower( $entry->getExtension() ), array( 'php', 'inc', 'phtml' ), true ) ) {
                    self::record_file( $state, $id, $child );
                }
            }
        } catch ( Throwable $error ) {
            self::omit( $state, 'directory_read_error', $label );
        }
    }

    private static function source( &$state, $file ) {
        $root = $state['roots'][ $file[0] ];
        $label = self::label( $root, $file[1] );
        $path = self::path( $root, $file[1] );
        if ( ! $path || ! is_readable( $path ) || ! is_file( $path ) ) {
            self::omit( $state, 'source_unavailable', $label );
            return false;
        }
        clearstatcache( true, $path );
        if ( filesize( $path ) !== $file[2] || filemtime( $path ) !== $file[3] ) {
            self::omit( $state, 'source_changed', $label );
            return false;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded local PHP source, never a URL or executed include. Validated root and metadata.
        $source = file_get_contents( $path, false, null, 0, self::MAX_FILE_BYTES + 1 );
        if ( ! is_string( $source ) || strlen( $source ) !== $file[2] ) {
            self::omit( $state, 'source_read_error', $label );
            return false;
        }
        return $source;
    }

    private static function short_name( $name ) {
        $name = str_replace( '::', '\\', $name );
        $parts = explode( '\\', $name );
        return strtolower( (string) end( $parts ) );
    }

    /** Reuse the historical PHP token parser instead of another declaration parser. */
    public static function index_source( &$state, $source, $file ) {
        $parsed = seo_core_system_test_parse_php_tokens( token_get_all( $source ), $file );
        foreach ( array( 'functions' => 'f:', 'methods' => 'm:' ) as $group => $prefix ) {
            foreach ( $parsed[ $group ] as $definition ) {
                $key = $prefix . strtolower( ltrim( $definition['key'], '\\' ) );
                if ( ! isset( $state['symbols'][ $key ] ) ) {
                    if ( count( $state['symbols'] ) >= self::MAX_SYMBOLS ) {
                        self::omit( $state, 'symbol_limit', $file );
                        break 2;
                    }
                    $state['symbols'][ $key ] = array(
                        'name' => $definition['name'], 'type' => $definition['type'], 'locations' => array(),
                        'counts' => array_fill_keys( array( 'direct', 'callback', 'possible', 'guard', 'self', 'test', 'inactive', 'runtime' ), 0 ),
                        'evidence' => array(),
                    );
                }
                if ( count( $state['symbols'][ $key ]['locations'] ) < 12 ) {
                    $state['symbols'][ $key ]['locations'][] = array( 'file' => $file, 'line' => (int) $definition['line'] );
                } else {
                    self::omit( $state, 'duplicate_location_limit', $file );
                }
            }
        }
    }

    public static function index_short( &$state ) {
        $state['short'] = array();
        foreach ( $state['symbols'] as $key => $symbol ) {
            $short = substr( $key, 0, 2 ) . self::short_name( $symbol['name'] );
            $state['short'][ $short ][] = $key;
        }
    }

    /** A location is counted once per symbol. Exact calls beat ambiguous literals. */
    private static function hit( $state, &$hits, $name, $prefix, $kind, $line, $caller = '' ) {
        $normalized = strtolower( ltrim( trim( $name ), '\\' ) );
        if ( '' === $normalized || strlen( $normalized ) > 250 ) {
            return;
        }
        $key = $prefix . $normalized;
        $exact = isset( $state['symbols'][ $key ] );
        $keys = $exact ? array( $key ) : ( $state['short'][ $prefix . self::short_name( $normalized ) ] ?? array() );
        if ( ! $exact && in_array( $kind, array( 'direct', 'callback' ), true ) ) {
            $kind = 'possible';
        }
        $priority = array( 'self' => 1, 'guard' => 2, 'possible' => 3, 'callback' => 4, 'direct' => 5, 'runtime' => 6 );
        foreach ( $keys as $candidate ) {
            $actual = 'direct' === $kind && $exact && strtolower( $caller ) === $normalized ? 'self' : $kind;
            $previous = $hits[ $candidate ][ $line ] ?? '';
            if ( '' === $previous || $priority[ $actual ] > $priority[ $previous ] ) {
                $hits[ $candidate ][ $line ] = $actual;
            }
        }
    }

    private static function significant( $tokens, $offset, $direction ) {
        for ( $i = $offset + $direction; $i >= 0 && $i < count( $tokens ); $i += $direction ) {
            $token = $tokens[ $i ];
            if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
                return $i;
            }
        }
        return -1;
    }

    /** Ambiguous method receivers/literal callables are review evidence, not proven calls. */
    public static function reference_source( &$state, $source, $file, $test = false, $active = true ) {
        $tokens = token_get_all( $source );
        $parsed = seo_core_system_test_parse_php_tokens( $tokens, $file );
        $hits = array();
        foreach ( $parsed['function_calls'] as $call ) {
            self::hit( $state, $hits, $call['key'], 'f:', 'direct', (int) $call['line'], $call['caller_key'] ?? '' );
        }
        foreach ( array_merge( $parsed['hooks'], $parsed['callable_references'] ) as $ref ) {
            $callback = (string) ( $ref['callback'] ?? '' );
            if ( '' !== $callback ) {
                self::hit( $state, $hits, $callback, false === strpos( $callback, '::' ) ? 'f:' : 'm:', 'callback', (int) $ref['line'] );
            }
        }
        foreach ( $tokens as $i => $token ) {
            if ( ! is_array( $token ) ) {
                continue;
            }
            if ( T_CONSTANT_ENCAPSED_STRING === $token[0] ) {
                $literal = str_replace( '\\\\', '\\', substr( $token[1], 1, -1 ) );
                $line = (int) $token[2];
                // A function_exists guard is not an invocation.
                $before = self::significant( $tokens, $i, -1 );
                $owner = $before >= 0 && '(' === $tokens[ $before ] ? self::significant( $tokens, $before, -1 ) : -1;
                $guard = $owner >= 0 && is_array( $tokens[ $owner ] ) && 'function_exists' === strtolower( ltrim( $tokens[ $owner ][1], '\\' ) );
                if ( false !== strpos( $literal, '::' ) ) {
                    self::hit( $state, $hits, $literal, 'm:', 'possible', $line );
                } else {
                    self::hit( $state, $hits, $literal, 'f:', $guard ? 'guard' : 'possible', $line );
                    if ( ! $guard ) {
                        self::hit( $state, $hits, $literal, 'm:', 'possible', $line );
                    }
                }
            } elseif ( T_STRING === $token[0] ) {
                $previous = self::significant( $tokens, $i, -1 );
                $next = self::significant( $tokens, $i, 1 );
                if ( $previous >= 0 && $next >= 0 && '(' === $tokens[ $next ] && is_array( $tokens[ $previous ] ) ) {
                    $operator = $tokens[ $previous ][0];
                    if ( T_DOUBLE_COLON === $operator ) {
                        $receiver = self::significant( $tokens, $previous, -1 );
                        $class = $receiver >= 0 && is_array( $tokens[ $receiver ] ) ? $tokens[ $receiver ][1] : '';
                        self::hit( $state, $hits, $class . '::' . $token[1], 'm:', 'possible', (int) $token[2] );
                    } elseif ( T_OBJECT_OPERATOR === $operator || ( defined( 'T_NULLSAFE_OBJECT_OPERATOR' ) && T_NULLSAFE_OBJECT_OPERATOR === $operator ) ) {
                        self::hit( $state, $hits, $token[1], 'm:', 'possible', (int) $token[2] );
                    }
                }
                // PHP 7.4 tokenizes qualified names as multiple tokens.
                if ( $previous >= 0 && is_array( $tokens[ $previous ] ) && T_NS_SEPARATOR === $tokens[ $previous ][0] ) {
                    self::hit( $state, $hits, $token[1], 'f:', 'possible', (int) $token[2] );
                }
            } elseif ( defined( 'T_NAME_QUALIFIED' ) && in_array( $token[0], array( T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE ), true ) ) {
                // Imported names/aliases may be referenced without their declaration name.
                self::hit( $state, $hits, $token[1], 'f:', 'possible', (int) $token[2] );
            }
        }
        foreach ( $hits as $key => $lines ) {
            foreach ( $lines as $line => $kind ) {
                $kind = $test ? 'test' : ( ! $active && 'self' !== $kind ? 'inactive' : $kind );
                ++$state['symbols'][ $key ]['counts'][ $kind ];
                if ( ! isset( $state['symbols'][ $key ]['evidence'][ $kind ] ) ) {
                    $state['symbols'][ $key ]['evidence'][ $kind ] = array( 'file' => $file, 'line' => $line );
                }
            }
        }
    }

    private static function runtime_callback( &$state, $callback ) {
        if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) && is_string( $callback[1] ) ) {
            $class = is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0];
            $callback = is_string( $class ) ? $class . '::' . $callback[1] : '';
        } elseif ( is_object( $callback ) && ! ( $callback instanceof Closure ) ) {
            $callback = get_class( $callback ) . '::__invoke';
        }
        if ( ! is_string( $callback ) ) {
            return;
        }
        $prefix = false === strpos( $callback, '::' ) ? 'f:' : 'm:';
        $key = $prefix . strtolower( ltrim( $callback, '\\' ) );
        if ( isset( $state['symbols'][ $key ] ) ) {
            ++$state['symbols'][ $key ]['counts']['runtime'];
        } elseif ( 'm:' === $prefix ) {
            foreach ( $state['short'][ 'm:' . self::short_name( $callback ) ] ?? array() as $candidate ) {
                ++$state['symbols'][ $candidate ]['counts']['possible'];
            }
        }
    }

    /** Only observe callbacks registered in this admin/AJAX request; never run them. */
    private static function runtime( &$state ) {
        global $wp_filter, $shortcode_tags;
        foreach ( (array) $wp_filter as $hook ) {
            if ( ! ( $hook instanceof WP_Hook ) ) {
                continue;
            }
            foreach ( $hook->callbacks as $priority ) {
                foreach ( $priority as $entry ) {
                    if ( ++$state['runtime_callbacks'] > 20000 ) {
                        self::omit( $state, 'runtime_callback_limit' );
                        return;
                    }
                    self::runtime_callback( $state, $entry['function'] ?? null );
                }
            }
        }
        foreach ( (array) $shortcode_tags as $callback ) {
            if ( ++$state['runtime_callbacks'] > 20000 ) {
                self::omit( $state, 'runtime_callback_limit' );
                return;
            }
            self::runtime_callback( $state, $callback );
        }
    }

    private static function finish( &$state, $partial = false ) {
        $state['file_total'] = count( $state['files'] );
        $state['target_total'] = count( $state['target_files'] );
        $state['status'] = 'completed';
        $state['phase'] = 'done';
        $state['completed_at'] = gmdate( 'c' );
        $state['partial'] = $partial || ! empty( $state['omitted'] );
        unset( $state['dirs'], $state['files'], $state['target_files'], $state['short'] );
        foreach ( $state['roots'] as &$root ) {
            unset( $root['path'], $root['only'] );
        }
        unset( $root );
    }

    public static function advance( $state ) {
        if ( 'running' !== $state['status'] ) {
            return $state;
        }
        $started = microtime( true );
        $budget = self::speeds()[ $state['speed'] ][0];
        for ( $i = 0; $i < $budget && microtime( true ) - $started < 1.3; ++$i ) {
            if ( 'inventory' === $state['phase'] ) {
                self::inventory_step( $state );
                continue;
            }
            $definitions = 'declarations' === $state['phase'];
            $total = $definitions ? count( $state['target_files'] ) : count( $state['files'] );
            if ( $state['cursor'] >= $total ) {
                if ( $definitions ) {
                    self::index_short( $state );
                    $state['phase'] = 'references';
                    $state['cursor'] = 0;
                    continue;
                }
                self::runtime( $state );
                self::finish( $state );
                break;
            }
            $id = $definitions ? $state['target_files'][ $state['cursor'] ] : $state['cursor'];
            $file = $state['files'][ $id ];
            $root = $state['roots'][ $file[0] ];
            $label = self::label( $root, $file[1] );
            $source = self::source( $state, $file );
            if ( false !== $source ) {
                try {
                    if ( $definitions ) {
                        self::index_source( $state, $source, $label );
                        ++$state['definitions_read'];
                    } else {
                        self::reference_source( $state, $source, $label, $file[4], $root['active'] );
                        ++$state['references_read'];
                    }
                } catch ( Throwable $error ) {
                    self::omit( $state, 'parser_error', $label );
                }
            }
            ++$state['cursor'];
            unset( $source );
            $limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
            if ( $limit > 0 && memory_get_usage( true ) > 0.70 * $limit ) {
                self::omit( $state, 'memory_budget' );
                self::finish( $state, true );
                break;
            }
        }
        $state['updated_at'] = microtime( true );
        return $state;
    }

    public static function classification( $row ) {
        $counts = $row['counts'];
        if ( $counts['direct'] || $counts['callback'] || $counts['runtime'] ) {
            return 'referenced';
        }
        // Constructors, destructors and other language callbacks can be invoked implicitly.
        if ( $counts['possible'] || $counts['inactive'] || count( $row['locations'] ) > 1 || ( 'method' === $row['type'] && 0 === strpos( self::short_name( $row['name'] ), '__' ) ) ) {
            return 'review';
        }
        if ( $counts['test'] ) {
            return 'test_only';
        }
        if ( $counts['guard'] ) {
            return 'guard_only';
        }
        return 'no_reference';
    }

    private static function labels() {
        return array(
            'referenced' => __( 'Referenced', 'taxocommerce-system-check' ),
            'review' => __( 'Possible references', 'taxocommerce-system-check' ),
            'test_only' => __( 'Tests only', 'taxocommerce-system-check' ),
            'guard_only' => __( 'Existence checks only', 'taxocommerce-system-check' ),
            'no_reference' => __( 'No references found', 'taxocommerce-system-check' ),
        );
    }

    public static function report( $state ) {
        $rows = array();
        $summary = array_fill_keys( array( 'referenced', 'review', 'test_only', 'guard_only', 'no_reference' ), 0 );
        foreach ( $state['symbols'] as $row ) {
            $row['status'] = self::classification( $row );
            ++$summary[ $row['status'] ];
            $rows[] = $row;
        }
        usort( $rows, static function ( $a, $b ) {
            return strcasecmp( $a['locations'][0]['file'] . ':' . $a['name'], $b['locations'][0]['file'] . ':' . $b['name'] );
        } );
        return array(
            'schema' => self::SCHEMA, 'scope' => $state['scope'], 'started_at' => $state['started_at'], 'completed_at' => $state['completed_at'],
            'partial' => $state['partial'], 'plugins' => $state['plugins'], 'roots' => $state['roots'],
            'coverage' => array( 'files_discovered' => $state['file_total'], 'reference_files_read' => $state['references_read'], 'target_files' => $state['target_total'], 'declaration_files_read' => $state['definitions_read'], 'excluded_directories' => $state['excluded_dirs'], 'inactive_plugins_excluded' => $state['inactive_plugins_excluded'], 'omitted' => $state['omitted'], 'omitted_examples' => $state['omitted_examples'], 'runtime_callbacks_observed' => $state['runtime_callbacks'] ),
            'limits' => array( 'files' => self::MAX_FILES, 'symbols' => self::MAX_SYMBOLS, 'file_bytes' => self::MAX_FILE_BYTES, 'directories' => self::MAX_DIRS, 'state_bytes' => self::MAX_STATE_BYTES, 'excluded_directory_names' => array( '.git', '.github', '.svn', 'node_modules', 'cache', 'logs', 'tmp', 'backups', 'uploads' ) ),
            'limitations' => array( 'static_php_reference_sites_not_execution', 'dynamic_names_database_snippets_and_external_consumers_not_resolved', 'method_receivers_and_literal_names_may_be_ambiguous', 'runtime_callbacks_admin_ajax_context_only', 'test_references_reported_separately', 'inactive_plugins_not_scanned', 'vendor_definitions_excluded', 'active_and_parent_themes_only', 'no_reachability_or_dead_cycle_proof', 'magic_methods_are_review_candidates', 'multisite_requires_network_plugin_management' ),
            'summary' => $summary, 'symbols' => $rows,
        );
    }

    private static function progress( $state ) {
        if ( ! $state ) {
            return array( 'status' => 'idle', 'delay' => 2000, 'message' => __( 'No analysis has been run.', 'taxocommerce-system-check' ) );
        }
        $phase = $state['phase'];
        $labels = array( 'inventory' => __( 'Inventory', 'taxocommerce-system-check' ), 'declarations' => __( 'Declarations', 'taxocommerce-system-check' ), 'references' => __( 'References', 'taxocommerce-system-check' ), 'done' => __( 'Completed', 'taxocommerce-system-check' ) );
        $done = 'inventory' === $phase ? $state['dir_count'] : ( 'done' === $phase ? $state['references_read'] : $state['cursor'] );
        $total = 'inventory' === $phase ? $done + count( $state['dirs'] ) : ( 'declarations' === $phase ? $state['target_total'] : $state['file_total'] );
        $files = 'inventory' === $phase ? count( $state['files'] ) : $state['file_total'];
        /* translators: 1: phase, 2: processed, 3: total, 4: files, 5: symbols, 6: omitted items. */
        $message = sprintf( __( '%1$s: %2$d / %3$d. Files: %4$d. Symbols: %5$d. Omissions: %6$d.', 'taxocommerce-system-check' ), $labels[ $phase ], $done, $total, $files, count( $state['symbols'] ), array_sum( $state['omitted'] ) );
        if ( 'paused' === $state['status'] ) {
            $message = __( 'Paused', 'taxocommerce-system-check' ) . ' — ' . $message;
        }
        return array( 'status' => $state['status'], 'delay' => self::speeds()[ $state['speed'] ][1], 'message' => $message );
    }

    /** Serialize requests across administrators; only the report owner reads their transient. */
    public static function ajax() {
        if ( ! self::allowed() ) {
            wp_send_json_error( array( 'message' => __( 'Unavailable', 'taxocommerce-system-check' ) ), 403 );
        }
        check_ajax_referer( self::ACTION, 'nonce' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $speed = isset( $_POST['speed'] ) && is_scalar( $_POST['speed'] ) ? absint( wp_unslash( $_POST['speed'] ) ) : 3;
        if ( ! in_array( $operation, array( 'start', 'step', 'pause', 'resume' ), true ) || ! function_exists( 'seo_core_system_test_parse_php_tokens' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unavailable', 'taxocommerce-system-check' ) ), 400 );
        }
        $lock = 'tcs_unused_code_request_lock';
        $owner = time() . ':' . wp_generate_uuid4();
        $old = get_option( $lock, '' );
        if ( is_string( $old ) && '' !== $old && (int) $old < time() - 120 && $old === get_option( $lock, '' ) ) {
            delete_option( $lock );
        }
        if ( ! add_option( $lock, $owner, '', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Another analysis request is running. Reload to continue.', 'taxocommerce-system-check' ) ), 409 );
        }
        $error = false;
        $state = false;
        try {
            $state = self::state();
            if ( 'start' === $operation && ( ! $state || 'running' !== $state['status'] ) ) {
                delete_transient( self::monitor_key() . '_stop' );
                $state = self::begin( $speed );
            } elseif ( $state && 'pause' === $operation && 'running' === $state['status'] ) {
                $state['status'] = 'paused';
            } elseif ( $state && 'resume' === $operation && 'paused' === $state['status'] ) {
                delete_transient( self::monitor_key() . '_stop' );
                $state['status'] = 'running';
                $state['speed'] = max( 1, min( 5, $speed ) );
            } elseif ( $state && 'step' === $operation ) {
                $state = self::advance( $state );
            }
            if ( $state ) {
                // A concurrent stop from Processes must survive an in-flight batch.
                $stop = get_transient( self::monitor_key() . '_stop' );
                if ( 'running' === ( $state['status'] ?? '' ) && is_string( $stop )
                    && hash_equals( $stop, (string) ( $state['started_at'] ?? '' ) ) ) {
                    $state['status'] = 'paused';
                }
                $state['updated_at'] = microtime( true );
                if ( ! self::save( $state ) ) {
                    $error = true;
                } else {
                    set_transient( self::monitor_key(), array(
                        'status' => $state['status'],
                        'phase' => $state['phase'],
                        'started_at' => $state['started_at'],
                        'updated' => time(),
                    ), self::TTL );
                }
            }
        } catch ( Throwable $exception ) {
            $error = true;
        } finally {
            if ( $owner === get_option( $lock, '' ) ) {
                delete_option( $lock );
            }
        }
        if ( $error ) {
            wp_send_json_error( array( 'message' => __( 'Unable to save or complete the analysis. Reload to review the last saved state.', 'taxocommerce-system-check' ) ), 500 );
        }
        wp_send_json_success( self::progress( $state ) );
    }

    public static function export() {
        if ( ! self::allowed() ) {
            wp_die( esc_html__( 'Unavailable', 'taxocommerce-system-check' ) );
        }
        check_admin_referer( self::EXPORT );
        $state = self::state();
        if ( ! $state || 'completed' !== $state['status'] ) {
            wp_die( esc_html__( 'No analysis has been run.', 'taxocommerce-system-check' ) );
        }
        nocache_headers();
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-unused-code-' . gmdate( 'Ymd-His' ) . '.json"' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response, not HTML; generated metadata only.
        echo wp_json_encode( self::report( $state ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE );
        exit;
    }

    public static function render() {
        if ( ! self::allowed() ) {
            echo '<p>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</p>';
            return;
        }
        if ( ! function_exists( 'seo_core_system_test_parse_php_tokens' ) ) {
            echo '<p>' . esc_html__( 'Unavailable', 'taxocommerce-system-check' ) . '</p>';
            return;
        }
        $state = self::state();
        $progress = self::progress( $state );
        $speed = $state ? $state['speed'] : 3;
        echo '<section id="tcs-unused-code" data-url="' . esc_url( admin_url( 'admin-ajax.php' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::ACTION ) ) . '" data-status="' . esc_attr( $progress['status'] ) . '" data-delay="' . esc_attr( (string) $progress['delay'] ) . '" data-error="' . esc_attr__( 'Unable to save or complete the analysis. Reload to review the last saved state.', 'taxocommerce-system-check' ) . '">';
        echo '<h2>' . esc_html__( 'Unused code', 'taxocommerce-system-check' ) . '</h2><p>' . esc_html__( 'Find functions and methods of active TaxoCommerce plugins. Search references in WordPress core, active plugins, must-use plugins and the active and parent themes. Inactive plugins are not scanned. Core is not required.', 'taxocommerce-system-check' ) . '</p>';
        echo '<p class="description">' . esc_html__( 'Read-only, manual analysis in browser-driven batches. No cron, no code execution or deletion. Keep this tab open; reopen it to continue a saved running analysis.', 'taxocommerce-system-check' ) . '</p>';
        echo '<p><label for="tcs-unused-speed">' . esc_html__( 'Speed', 'taxocommerce-system-check' ) . '</label> <select id="tcs-unused-speed">';
        foreach ( self::speeds() as $level => $config ) {
            echo '<option value="' . esc_attr( (string) $level ) . '"' . selected( $speed, $level, false ) . '>' . esc_html( (string) $level ) . '/5</option>';
        }
        echo '</select> ';
        echo '<button type="button" class="button button-primary" data-operation="start"' . disabled( 'running' === $progress['status'], true, false ) . '>' . esc_html__( 'Start analysis', 'taxocommerce-system-check' ) . '</button> ';
        echo '<button type="button" class="button" data-operation="pause"' . disabled( 'running' !== $progress['status'], true, false ) . '>' . esc_html__( 'Pause', 'taxocommerce-system-check' ) . '</button> ';
        echo '<button type="button" class="button" data-operation="resume"' . disabled( 'paused' !== $progress['status'], true, false ) . '>' . esc_html__( 'Resume', 'taxocommerce-system-check' ) . '</button></p>';
        echo '<p id="tcs-unused-progress" role="status" aria-live="polite">' . esc_html( $progress['message'] ) . '</p>';
        echo '<p id="tcs-unused-error" role="alert"></p>';
        echo '<noscript><p>' . esc_html__( 'JavaScript is required for the manual batch analysis.', 'taxocommerce-system-check' ) . '</p></noscript>';
        if ( $state && 'completed' === $state['status'] ) {
            echo '<div id="tcs-unused-report">';
            self::render_report( self::report( $state ) );
            echo '</div>';
        }
        echo '</section>';
    }

    private static function render_report( $report ) {
        $labels = self::labels();
        echo '<p>' . esc_html__( 'No detected reference is not proof of dead code. Dynamic calls, public APIs, snippets stored in the database, unscanned files and external consumers require manual verification. Counts are static reference locations, not executions.', 'taxocommerce-system-check' ) . '</p>';
        if ( $report['partial'] ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Partial coverage: some files or symbols were omitted. Do not remove code on the basis of this report alone.', 'taxocommerce-system-check' ) . '</p></div>';
        }
        echo '<p>';
        foreach ( $report['summary'] as $status => $count ) {
            echo '<strong>' . esc_html( $labels[ $status ] . ': ' . number_format_i18n( $count ) ) . '</strong> &nbsp; ';
        }
        echo '</p><p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( 'action', self::EXPORT, admin_url( 'admin-post.php' ) ), self::EXPORT ) ) . '">' . esc_html__( 'Download JSON', 'taxocommerce-system-check' ) . '</a></p>';
        echo '<details><summary>' . esc_html__( 'Analysis coverage', 'taxocommerce-system-check' ) . '</summary><p>';
        /* translators: 1: declarations read, 2: target files, 3: references read, 4: discovered files. */
        echo esc_html( sprintf( __( 'Declaration files: %1$d / %2$d. Reference files: %3$d / %4$d.', 'taxocommerce-system-check' ), $report['coverage']['declaration_files_read'], $report['coverage']['target_files'], $report['coverage']['reference_files_read'], $report['coverage']['files_discovered'] ) );
        echo '</p><p>';
        /* translators: %1$d: number of inactive plugins excluded from the scan. */
        echo esc_html( sprintf( __( 'Inactive plugins excluded: %1$d.', 'taxocommerce-system-check' ), $report['coverage']['inactive_plugins_excluded'] ) );
        echo '</p><ul>';
        foreach ( $report['plugins'] as $plugin ) {
            if ( $plugin['family'] ) {
                echo '<li>' . esc_html( $plugin['name'] . ' ' . $plugin['version'] . ' — ' . ( $plugin['active'] ? __( 'Active', 'taxocommerce-system-check' ) : __( 'Inactive', 'taxocommerce-system-check' ) ) ) . '</li>';
            }
        }
        foreach ( $report['coverage']['omitted'] as $reason => $count ) {
            echo '<li><code>' . esc_html( $reason ) . '</code>: ' . esc_html( (string) $count ) . '</li>';
        }
        echo '</ul></details>';
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only pagination and report filters.
        $filter = isset( $_GET['tcs_unused_filter'] ) && is_string( $_GET['tcs_unused_filter'] ) ? sanitize_key( wp_unslash( $_GET['tcs_unused_filter'] ) ) : 'candidates';
        $page = isset( $_GET['tcs_unused_page'] ) && is_scalar( $_GET['tcs_unused_page'] ) ? max( 1, absint( wp_unslash( $_GET['tcs_unused_page'] ) ) ) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $filters = array( 'candidates' => __( 'Candidates for review', 'taxocommerce-system-check' ), 'all' => __( 'All symbols', 'taxocommerce-system-check' ) ) + $labels;
        if ( ! isset( $filters[ $filter ] ) ) {
            $filter = 'candidates';
        }
        $rows = array_values( array_filter( $report['symbols'], static function ( $row ) use ( $filter ) {
            return 'all' === $filter || ( 'candidates' === $filter ? in_array( $row['status'], array( 'no_reference', 'guard_only', 'test_only' ), true ) : $row['status'] === $filter );
        } ) );
        echo '<p>';
        foreach ( $filters as $key => $label ) {
            echo '<a class="button' . ( $key === $filter ? ' button-primary' : '' ) . '" href="' . esc_url( add_query_arg( array( 'tcs_unused_filter' => $key, 'tcs_unused_page' => 1 ) ) ) . '">' . esc_html( $label ) . '</a> ';
        }
        echo '</p>';
        $pages = max( 1, (int) ceil( count( $rows ) / 100 ) );
        $page = min( $pages, $page );
        echo '<p>' . esc_html( number_format_i18n( count( $rows ) ) . ' · ' . $page . '/' . $pages ) . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        foreach ( array( __( 'Symbol', 'taxocommerce-system-check' ), __( 'File', 'taxocommerce-system-check' ), __( 'Line', 'taxocommerce-system-check' ), __( 'Status', 'taxocommerce-system-check' ), __( 'References', 'taxocommerce-system-check' ) ) as $column ) {
            echo '<th scope="col">' . esc_html( $column ) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ( array_slice( $rows, ( $page - 1 ) * 100, 100 ) as $row ) {
            echo '<tr><td><code>' . esc_html( $row['name'] ) . '</code></td><td>' . esc_html( $row['locations'][0]['file'] ) . ( count( $row['locations'] ) > 1 ? ' (+' . esc_html( (string) ( count( $row['locations'] ) - 1 ) ) . ')' : '' ) . '</td><td>' . esc_html( (string) $row['locations'][0]['line'] ) . '</td><td>' . esc_html( $labels[ $row['status'] ] ) . '</td><td>';
            foreach ( $row['counts'] as $kind => $count ) {
                if ( $count ) {
                    echo '<div><code>' . esc_html( $kind . ': ' . $count ) . '</code>';
                    if ( isset( $row['evidence'][ $kind ] ) ) {
                        echo ' ' . esc_html( $row['evidence'][ $kind ]['file'] . ':' . $row['evidence'][ $kind ]['line'] );
                    }
                    echo '</div>';
                }
            }
            echo '</td></tr>';
        }
        echo '</tbody></table><p>';
        if ( $page > 1 ) {
            echo '<a class="button" href="' . esc_url( add_query_arg( 'tcs_unused_page', $page - 1 ) ) . '">' . esc_html__( 'Previous', 'taxocommerce-system-check' ) . '</a> ';
        }
        if ( $page < $pages ) {
            echo '<a class="button" href="' . esc_url( add_query_arg( 'tcs_unused_page', $page + 1 ) ) . '">' . esc_html__( 'Next', 'taxocommerce-system-check' ) . '</a>';
        }
        echo '</p>';
    }
}
