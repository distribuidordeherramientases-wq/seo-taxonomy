<?php
/**
 * Administrator-initiated, resumable filesystem size inventory.
 *
 * Measures metadata only. Independent of the reviewed storage cleanup.
 *
 * @package TaxoCommerceSystemCheck
 */

defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Storage_Inventory {
    const ACTION = 'taxocommerce_system_check_storage_inventory';
    const TTL = 86400;
    const MAX_ENTRIES = 500000;
    const MAX_DEPTH = 32;
    const MAX_GROUPS = 160;

    public static function boot() {
        add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
        add_filter( 'taxocommerce_system_check_process_workers', array( __CLASS__, 'process_rows' ) );
        add_filter( 'taxocommerce_system_check_stop_worker', array( __CLASS__, 'process_stop' ), 10, 2 );
    }

    private static function key() {
        return 'tcs_storage_inventory_' . get_current_blog_id() . '_' . get_current_user_id();
    }

    private static function speeds() {
        return array( 1 => array( 100, 800 ), 2 => array( 300, 500 ), 3 => array( 700, 300 ), 4 => array( 1200, 200 ), 5 => array( 2000, 120 ) );
    }

    private static function speed( $value ) {
        return max( 1, min( 5, (int) $value ) );
    }

    /**
     * Only configured WordPress roots, never a path submitted by a browser.
     * Nested roots are explicitly skipped in their parent traversal.
     * Multisite measures only the site's uploads, not shared code or other sites.
     */
    private static function roots() {
        $upload = wp_get_upload_dir();
        $paths = array( 'uploads' => empty( $upload['error'] ) ? (string) ( $upload['basedir'] ?? '' ) : '' );
        if ( ! is_multisite() ) {
            $paths += array(
                'plugins' => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '',
                'mu-plugins' => defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : '',
                'themes' => get_theme_root(),
                'content' => defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '',
            );
        }
        $roots = array();
        foreach ( $paths as $id => $path ) {
            $real = '' !== $path ? realpath( $path ) : false;
            if ( $real && is_dir( $real ) ) {
                $real = rtrim( wp_normalize_path( $real ), '/' );
                // Never traverse a filesystem root or duplicate configured alias.
                if ( '' !== $real && ! preg_match( '/^[a-zA-Z]:$/D', $real ) && ! in_array( $real, $roots, true ) ) {
                    $roots[ $id ] = $real;
                }
            }
        }
        return $roots;
    }

    private static function empty_metrics() {
        return array( 'bytes' => 0, 'files' => 0, 'directories' => 0, 'links' => 0, 'hardlinks' => 0, 'images' => 0, 'image_bytes' => 0 );
    }

    private static function accumulate( &$metrics, $delta ) {
        foreach ( $delta as $field => $value ) {
            $metrics[ $field ] += $value;
        }
    }

    private static function begin( $speed ) {
        $roots = self::roots();
        $state = array(
            'schema' => 1,
            'id' => wp_generate_uuid4(),
            'sequence' => 0,
            'status' => 'running',
            'speed' => self::speed( $speed ),
            'started' => time(),
            'updated' => time(),
            'root_hash' => hash( 'sha256', wp_json_encode( $roots ) ),
            'root_ids' => array_keys( $roots ),
            'next_root' => 0,
            'stack' => array(),
            'visited' => 0,
            'omitted' => empty( $roots ) ? 1 : 0,
            'groups_limited' => false,
            'totals' => array(),
            'groups' => array(),
        );
        foreach ( $roots as $id => $unused ) {
            $state['totals'][ $id ] = self::empty_metrics();
            $state['groups'][ $id ] = array();
        }
        return $state;
    }

    private static function state() {
        $state = get_transient( self::key() );
        if ( ! is_array( $state ) || 1 !== ( $state['schema'] ?? 0 ) ) {
            return null;
        }
        // The separate generation fence survives a late batch saving its cursor.
        if ( 'running' === $state['status'] && self::stopped( $state ) ) {
            $state['status'] = 'stopped';
        }
        return $state;
    }

    private static function stop_key( $state ) {
        return self::key() . '_stop_' . hash( 'sha256', (string) $state['id'] );
    }

    private static function stopped( $state ) {
        return ! empty( $state['id'] ) && '1' === (string) get_transient( self::stop_key( $state ) );
    }

    private static function request_stop( $id ) {
        $state = self::state();
        if ( ! $state || ! hash_equals( (string) $state['id'], (string) $id ) ) {
            return false;
        }
        if ( 'stopped' === $state['status'] ) {
            return true;
        }
        if ( 'running' !== $state['status'] ) {
            return false;
        }
        // Do not wait on, delete or steal the active batch lock.
        set_transient( self::stop_key( $state ), '1', self::TTL );
        return self::stopped( $state );
    }

    public static function process_rows( $rows ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return $rows;
        }
        $state = self::state();
        if ( $state && in_array( $state['status'], array( 'running', 'stopped' ), true ) ) {
            $rows[] = array(
                'id' => 'storage-inventory:' . $state['id'],
                'label' => __( 'Storage inventory', 'taxocommerce-system-check' ),
                'status' => $state['status'],
                'detail' => sprintf(
                    /* translators: 1: entries examined, 2: last activity in UTC. */
                    __( 'Entries examined: %1$d · Last activity: %2$s UTC.', 'taxocommerce-system-check' ),
                    absint( $state['visited'] ),
                    gmdate( 'Y-m-d H:i:s', absint( $state['updated'] ) )
                ),
                'can_stop' => 'running' === $state['status'],
            );
        }
        return $rows;
    }

    public static function process_stop( $stopped, $id ) {
        if ( $stopped || ! current_user_can( 'manage_options' ) || ! is_string( $id ) || 0 !== strpos( $id, 'storage-inventory:' ) ) {
            return $stopped;
        }
        return self::request_stop( substr( $id, strlen( 'storage-inventory:' ) ) );
    }

    private static function frame( $root, $relative ) {
        return array( 'root' => $root, 'relative' => $relative, 'offset' => 0, 'signature' => null );
    }

    /** Physical directory must still match its original canonical path. */
    private static function directory( $root, $relative ) {
        $path = '' === $relative ? $root : $root . '/' . $relative;
        clearstatcache( true, $path );
        $real = realpath( $path );
        if ( ! $real || wp_normalize_path( $real ) !== $path || is_link( $path ) || ! is_dir( $path ) || ! is_readable( $path ) ) {
            return false;
        }
        return $path;
    }

    private static function metadata( $path ) {
        clearstatcache( true, $path );
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- File can disappear during a metadata-only inventory; report an omission.
        $stat = @lstat( $path );
        return is_array( $stat ) ? $stat : false;
    }

    private static function signature( $path ) {
        $stat = self::metadata( $path );
        return $stat && 0040000 === ( $stat['mode'] & 0170000 )
            ? array( (int) $stat['dev'], (int) $stat['ino'], (int) $stat['mtime'], (int) $stat['ctime'] )
            : false;
    }

    private static function is_image( $relative ) {
        // This is a physical file-extension inventory, not attachment metadata.
        return (bool) preg_match( '/\.(?:jpe?g|png|gif|webp|avif|svg|bmp|tiff?|ico|heic|heif|jxl)$/iD', $relative );
    }

    private static function record( &$state, $root, $relative, $kind, $bytes = 0, $hard = false ) {
        $delta = self::empty_metrics();
        if ( 'file' === $kind ) {
            $delta['files'] = 1;
            $delta['bytes'] = max( 0, $bytes );
            $delta['hardlinks'] = $hard ? 1 : 0;
            if ( 'uploads' === $root && self::is_image( $relative ) ) {
                $delta['images'] = 1;
                $delta['image_bytes'] = $delta['bytes'];
            }
        } elseif ( 'directory' === $kind ) {
            $delta['directories'] = 1;
        } else {
            $delta['links'] = 1;
        }
        self::accumulate( $state['totals'][ $root ], $delta );
        if ( '' === $relative ) {
            return;
        }
        // Inclusive first/second-level directory totals. Bound stored groups,
        // never the overall size or count of otherwise scanned entries.
        $parts = explode( '/', $relative );
        if ( 'directory' !== $kind ) {
            array_pop( $parts );
        }
        $groups = empty( $parts ) ? array( '.' ) : array( $parts[0] );
        if ( count( $parts ) > 1 ) {
            $groups[] = $parts[0] . '/' . $parts[1];
        }
        foreach ( $groups as $group ) {
            $key = 'dir:' . $group;
            if ( ! isset( $state['groups'][ $root ][ $key ] ) ) {
                if ( count( $state['groups'][ $root ] ) >= self::MAX_GROUPS ) {
                    $state['groups_limited'] = true;
                    continue;
                }
                $state['groups'][ $root ][ $key ] = self::empty_metrics();
            }
            self::accumulate( $state['groups'][ $root ][ $key ], $delta );
        }
    }

    private static function finish( &$state ) {
        $state['status'] = $state['omitted'] ? 'partial' : 'completed';
        $state['stack'] = array();
    }

    /**
     * Advance a saved DFS cursor. No file contents, shell, database catalogue
     * queries, symlink traversal, or writes to measured directories.
     *
     * DirectoryIterator's index includes dot entries. A cursor at EOF is
     * normal; an altered directory identity is an explicit coverage omission.
     */
    private static function advance( $state, $speed ) {
        if ( 'running' !== $state['status'] ) {
            return $state;
        }
        $state['speed'] = self::speed( $speed );
        $roots = self::roots();
        if ( ! hash_equals( $state['root_hash'], hash( 'sha256', wp_json_encode( $roots ) ) ) ) {
            ++$state['omitted'];
            self::finish( $state );
            return $state;
        }
        $budget = self::speeds()[ $state['speed'] ][0];
        $deadline = microtime( true ) + 1.0;
        $iterators = array();
        $work = 0;
        while ( $work < $budget && microtime( true ) < $deadline ) {
            if ( empty( $state['stack'] ) ) {
                if ( $state['next_root'] >= count( $state['root_ids'] ) ) {
                    self::finish( $state );
                    break;
                }
                $root_id = $state['root_ids'][ $state['next_root']++ ];
                self::record( $state, $root_id, '', 'directory' );
                $state['stack'][] = self::frame( $root_id, '' );
                ++$work;
                continue;
            }
            $level = count( $state['stack'] ) - 1;
            $frame = $state['stack'][ $level ];
            $root_id = $frame['root'];
            $root = $roots[ $root_id ];
            $directory = '' === $frame['relative'] ? $root : $root . '/' . $frame['relative'];
            if ( ! isset( $iterators[ $level ] ) ) {
                ++$work;
                $path = self::directory( $root, $frame['relative'] );
                $signature = $path ? self::signature( $path ) : false;
                if ( ! $signature || ( null !== $frame['signature'] && $signature !== $frame['signature'] ) ) {
                    ++$state['omitted'];
                    array_pop( $state['stack'] );
                    continue;
                }
                $state['stack'][ $level ]['signature'] = $signature;
                try {
                    $iterator = new DirectoryIterator( $path );
                    if ( $frame['offset'] ) {
                        $iterator->seek( $frame['offset'] );
                    }
                    $iterators[ $level ] = $iterator;
                } catch ( OutOfBoundsException $error ) {
                    // Saved offset points just after the final entry.
                    array_pop( $state['stack'] );
                    continue;
                } catch ( RuntimeException $error ) {
                    ++$state['omitted'];
                    array_pop( $state['stack'] );
                    continue;
                }
            }
            $iterator = $iterators[ $level ];
            if ( ! $iterator->valid() ) {
                if ( self::signature( $directory ) !== $state['stack'][ $level ]['signature'] ) {
                    ++$state['omitted'];
                }
                unset( $iterators[ $level ] );
                array_pop( $state['stack'] );
                ++$work;
                continue;
            }
            $name = $iterator->getFilename();
            $iterator->next();
            ++$state['stack'][ $level ]['offset'];
            ++$work;
            if ( '.' === $name || '..' === $name ) {
                continue;
            }
            if ( $state['visited'] >= self::MAX_ENTRIES ) {
                ++$state['omitted'];
                self::finish( $state );
                break;
            }
            ++$state['visited'];
            if ( false !== strpos( $name, '\\' ) || false !== strpos( $name, "\0" ) ) {
                ++$state['omitted'];
                continue;
            }
            $relative = '' === $frame['relative'] ? $name : $frame['relative'] . '/' . $name;
            $path = $directory . '/' . $name;
            if ( in_array( $path, $roots, true ) || ( is_multisite() && 'uploads' === $root_id && 'sites' === $relative ) ) {
                continue;
            }
            $stat = self::metadata( $path );
            if ( ! $stat ) {
                ++$state['omitted'];
                continue;
            }
            $mode = $stat['mode'] & 0170000;
            if ( 0120000 === $mode ) {
                self::record( $state, $root_id, $relative, 'link' );
                continue;
            }
            $real = realpath( $path );
            if ( ! $real || wp_normalize_path( $real ) !== $path ) {
                ++$state['omitted'];
                continue;
            }
            if ( 0040000 === $mode ) {
                self::record( $state, $root_id, $relative, 'directory' );
                if ( $level >= self::MAX_DEPTH ) {
                    ++$state['omitted'];
                    continue;
                }
                $state['stack'][] = self::frame( $root_id, $relative );
            } elseif ( 0100000 === $mode ) {
                self::record( $state, $root_id, $relative, 'file', (int) $stat['size'], $stat['nlink'] > 1 );
            } else {
                ++$state['omitted'];
            }
        }
        ++$state['sequence'];
        $state['updated'] = time();
        return $state;
    }

    private static function row( $name, $metrics ) {
        return array(
            'values' => array(
                $name,
                size_format( $metrics['bytes'], 2 ),
                number_format_i18n( $metrics['files'] ),
                number_format_i18n( $metrics['directories'] ),
                number_format_i18n( $metrics['links'] ),
                number_format_i18n( $metrics['files'] + $metrics['directories'] + $metrics['links'] ),
            ),
            'bytes' => $metrics['bytes'],
        );
    }

    /** Read the existing image total without scanning any directories. */
    private static function media_size( $state ) {
        if ( ! isset( $state['totals']['uploads']['image_bytes'], $state['root_ids'], $state['next_root'] ) ) {
            return null;
        }
        $index = array_search( 'uploads', $state['root_ids'], true );
        if ( false === $index || $state['next_root'] <= $index ) {
            return null;
        }
        return size_format( $state['totals']['uploads']['image_bytes'], 2 );
    }

    /** Expose aggregates and relative folder labels, never the saved cursor. */
    private static function summary( $state, $details = false ) {
        $result = array(
            'id' => '', 'sequence' => 0, 'status' => 'idle', 'speed' => 3, 'delay' => 300,
            'message' => __( 'No analysis has been run.', 'taxocommerce-system-check' ),
            'rows' => array(), 'media' => array(), 'media_size' => self::media_size( $state ), 'total' => null, 'groups_limited' => false,
        );
        if ( ! $state ) {
            return $result;
        }
        $status = array(
            'running' => __( 'Running', 'taxocommerce-system-check' ),
            'completed' => __( 'Completed', 'taxocommerce-system-check' ),
            'partial' => __( 'Partial analysis', 'taxocommerce-system-check' ),
            'stopped' => __( 'Stopped', 'taxocommerce-system-check' ),
        );
        $total = self::empty_metrics();
        foreach ( $state['totals'] as $root => $metrics ) {
            self::accumulate( $total, $metrics );
            $label = 'content' === $root ? __( 'Other wp-content files', 'taxocommerce-system-check' ) : $root;
            $row = self::row( $label, $metrics );
            $row['children'] = array();
            if ( $details || 'running' !== $state['status'] ) {
                $groups = $state['groups'][ $root ];
                uasort( $groups, static function ( $a, $b ) { return $b['bytes'] <=> $a['bytes']; } );
                foreach ( $groups as $key => $group ) {
                    $path = substr( $key, 4 );
                    $row['children'][] = self::row( '.' === $path ? __( 'Files in folder root', 'taxocommerce-system-check' ) : $path, $group );
                }
            }
            $result['rows'][] = $row;
        }
        usort( $result['rows'], static function ( $a, $b ) { return $b['bytes'] <=> $a['bytes']; } );
        if ( isset( $state['totals']['uploads'] ) ) {
            $uploads = $state['totals']['uploads'];
            $result['media'] = array(
                array( __( 'Images in uploads', 'taxocommerce-system-check' ), size_format( $uploads['image_bytes'], 2 ), number_format_i18n( $uploads['images'] ) ),
                array( __( 'Other files in uploads', 'taxocommerce-system-check' ), size_format( $uploads['bytes'] - $uploads['image_bytes'], 2 ), number_format_i18n( $uploads['files'] - $uploads['images'] ) ),
            );
        }
        foreach ( array( 'id', 'sequence', 'status', 'speed', 'groups_limited' ) as $key ) {
            $result[ $key ] = $state[ $key ];
        }
        $result['delay'] = self::speeds()[ $state['speed'] ][1];
        $result['total'] = self::row( __( 'Total scanned', 'taxocommerce-system-check' ), $total );
        /* translators: 1: scan status, 2: visited entries, 3: coverage omissions, 4: hard-linked file paths. */
        $result['message'] = sprintf( __( '%1$s. Entries examined: %2$s. Omissions: %3$s. Hard-linked file paths: %4$s.', 'taxocommerce-system-check' ), $status[ $state['status'] ], number_format_i18n( $state['visited'] ), number_format_i18n( $state['omitted'] ), number_format_i18n( $total['hardlinks'] ) );
        return $result;
    }

    public static function ajax() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Unavailable', 'taxocommerce-system-check' ) ), 403 );
        }
        check_ajax_referer( self::ACTION, 'nonce' );
        $operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $speed = isset( $_POST['speed'] ) && is_scalar( $_POST['speed'] ) ? self::speed( absint( wp_unslash( $_POST['speed'] ) ) ) : 3;
        $id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
        $sequence = isset( $_POST['sequence'] ) && is_scalar( $_POST['sequence'] ) ? absint( wp_unslash( $_POST['sequence'] ) ) : 0;
        if ( 'stop' === $operation ) {
            if ( ! self::request_stop( $id ) ) {
                wp_send_json_error( array( 'message' => __( 'Unable to stop this analysis. Reload to review its current state.', 'taxocommerce-system-check' ) ), 409 );
            }
            wp_send_json_success( self::summary( self::state(), true ) );
        }
        if ( ! in_array( $operation, array( 'start', 'step' ), true ) ) {
            wp_send_json_error( array( 'message' => __( 'Unavailable', 'taxocommerce-system-check' ) ), 400 );
        }
        // One batch at a time per site; identical retry cursors are harmless.
        $lock = 'tcs_storage_inventory_request_lock';
        $owner = time() . ':' . wp_generate_uuid4();
        $old = get_option( $lock, '' );
        if ( is_string( $old ) && '' !== $old && (int) $old < time() - 120 && $old === get_option( $lock, '' ) ) {
            delete_option( $lock );
        }
        if ( ! add_option( $lock, $owner, '', false ) ) {
            wp_send_json_error( array( 'message' => __( 'Another analysis request is running. Reload to continue.', 'taxocommerce-system-check' ) ), 409 );
        }
        $error = false;
        $state = null;
        try {
            $state = self::state();
            $changed = false;
            if ( 'start' === $operation ) {
                if ( ! $state || 'running' !== $state['status'] ) {
                    $state = self::begin( $speed );
                    $changed = true;
                }
            } elseif ( ! $state || ! hash_equals( $state['id'], $id ) ) {
                $error = true;
            } elseif ( 'running' === $state['status'] && $sequence === $state['sequence'] ) {
                $state = self::advance( $state, $speed );
                $changed = true;
            }
            if ( $changed && ! set_transient( self::key(), $state, self::TTL ) ) {
                $error = true;
            }
        } catch ( Throwable $exception ) {
            $error = true;
        } finally {
            if ( $owner === get_option( $lock, '' ) ) {
                delete_option( $lock );
            }
        }
        if ( $error ) {
            wp_send_json_error( array( 'message' => __( 'Unable to save or complete the analysis. Reload to review the last saved state.', 'taxocommerce-system-check' ) ), 409 );
        }
        wp_send_json_success( self::summary( self::state() ) );
    }

    public static function enqueue() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        wp_enqueue_script( 'taxocommerce-system-check-storage-inventory', TAXOCOMMERCE_SYSTEM_CHECK_URL . 'assets/storage-inventory.js', array(), TAXOCOMMERCE_SYSTEM_CHECK_VERSION, true );
        wp_localize_script( 'taxocommerce-system-check-storage-inventory', 'tcsStorageInventory', array(
            'url' => admin_url( 'admin-ajax.php' ),
            'action' => self::ACTION,
            'nonce' => wp_create_nonce( self::ACTION ),
            'initial' => self::summary( self::state(), true ),
            'subdirectories' => __( 'Subdirectories', 'taxocommerce-system-check' ),
            'headings' => self::headings(),
            'paused' => __( 'Paused', 'taxocommerce-system-check' ),
            'error' => __( 'Unable to save or complete the analysis. Reload to review the last saved state.', 'taxocommerce-system-check' ),
            'limited' => __( 'Directory breakdown limit reached. Overall scanned totals are retained.', 'taxocommerce-system-check' ),
        ) );
    }

    private static function headings() {
        return array(
            __( 'Folder', 'taxocommerce-system-check' ),
            __( 'Size', 'taxocommerce-system-check' ),
            __( 'Files', 'taxocommerce-system-check' ),
            __( 'Directories', 'taxocommerce-system-check' ),
            __( 'Symbolic links', 'taxocommerce-system-check' ),
            __( 'Estimated inodes', 'taxocommerce-system-check' ),
        );
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        echo '<section class="wrap" id="tcs-storage-inventory"><h2>' . esc_html__( 'Storage inventory', 'taxocommerce-system-check' ) . '</h2>';
        echo '<p><strong title="' . esc_attr__( 'Images in uploads', 'taxocommerce-system-check' ) . '">' . esc_html__( 'Media', 'taxocommerce-system-check' ) . ': <span id="tcs-storage-inventory-media-size">' . esc_html( self::media_size( self::state() ) ?? '—' ) . '</span></strong></p>';
        echo '<p>' . esc_html__( 'Measure logical file sizes and count files, folders and symbolic links in WordPress uploads, plugins, themes and other wp-content directories. Image totals use file extensions and include thumbnails. This is not the hosting quota: databases, other installations, symlink targets and filesystem overhead are excluded. Hard links may overstate bytes and inode estimates.', 'taxocommerce-system-check' ) . '</p>';
        echo '<p class="description">' . esc_html__( 'Scan on demand in bounded browser-driven batches. Pause or close this tab to stop requesting more batches; resume explicitly within 24 hours. Results are private to the administrator and site. Changing files or limits can make the report partial; nested folder rows are inclusive, not additional totals. No files are deleted.', 'taxocommerce-system-check' ) . '</p>';
        if ( is_multisite() ) {
            echo '<p>' . esc_html__( 'Multisite: only the current site uploads are measured; shared directories and other sites are excluded.', 'taxocommerce-system-check' ) . '</p>';
        }
        echo '<p><label for="tcs-storage-inventory-speed">' . esc_html__( 'Speed', 'taxocommerce-system-check' ) . '</label> <select id="tcs-storage-inventory-speed" disabled>';
        foreach ( self::speeds() as $level => $config ) {
            echo '<option value="' . esc_attr( (string) $level ) . '"' . selected( 3, $level, false ) . '>' . esc_html( (string) $level ) . '/5</option>';
        }
        echo '</select> <button type="button" class="button button-primary" id="tcs-storage-inventory-start" disabled>' . esc_html__( 'Analyze Media and folders', 'taxocommerce-system-check' ) . '</button> ';
        echo '<button type="button" class="button" id="tcs-storage-inventory-pause" disabled>' . esc_html__( 'Pause', 'taxocommerce-system-check' ) . '</button> ';
        echo '<button type="button" class="button" id="tcs-storage-inventory-stop" disabled>' . esc_html__( 'Stop', 'taxocommerce-system-check' ) . '</button> ';
        echo '<button type="button" class="button" id="tcs-storage-inventory-resume" disabled>' . esc_html__( 'Resume', 'taxocommerce-system-check' ) . '</button></p>';
        echo '<p id="tcs-storage-inventory-status" role="status" aria-live="polite"></p><p id="tcs-storage-inventory-limited" hidden></p>';
        echo '<table class="widefat striped" id="tcs-storage-inventory-media" hidden><thead><tr><th>' . esc_html__( 'Folder', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Size', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Files', 'taxocommerce-system-check' ) . '</th></tr></thead><tbody></tbody></table>';
        echo '<table class="widefat striped" id="tcs-storage-inventory-table" hidden><thead><tr>';
        foreach ( self::headings() as $label ) {
            echo '<th scope="col">' . esc_html( $label ) . '</th>';
        }
        echo '</tr></thead><tbody></tbody><tfoot></tfoot></table>';
        echo '<noscript><p>' . esc_html__( 'JavaScript is required for the manual batch analysis.', 'taxocommerce-system-check' ) . '</p></noscript></section>';
    }
}
