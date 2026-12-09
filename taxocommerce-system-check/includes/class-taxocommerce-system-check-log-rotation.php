<?php
/**
 * Optional, local WordPress debug-log rotation.
 *
 * No change to WP_DEBUG, WP_DEBUG_LOG, PHP settings or third-party logs.
 * Move only the known site log to private same-device storage. PHP creates
 * the next active log when it next writes. Never copy a large log into memory.
 *
 * @package TaxoCommerceSystemCheck
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Log_Rotation {
    const OPTION = 'tcs_debug_rotation_settings';
    const RESULT = 'tcs_debug_rotation_result';
    const LOCK = 'tcs_debug_rotation_lock';
    const ACTION = 'taxocommerce_system_check_log_rotation';
    const HOOK = 'taxocommerce_system_check_rotate_debug_log';
    const SIZES = array( 5, 10, 25, 50 );
    const COPIES = array( 0, 1, 3, 5, 10 );

    public static function boot() {
        add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
        add_action( self::HOOK, array( __CLASS__, 'run' ) );
    }

    private static function settings() {
        $raw = get_option( self::OPTION, array() );
        $raw = is_array( $raw ) ? $raw : array();
        return array(
            'enabled' => ! empty( $raw['enabled'] ),
            'size' => in_array( $raw['size'] ?? null, self::SIZES, true ) ? $raw['size'] : 10,
            'copies' => in_array( $raw['copies'] ?? null, self::COPIES, true ) ? $raw['copies'] : 3,
            'webroot' => is_string( $raw['webroot'] ?? null ) ? $raw['webroot'] : '',
            'archive' => is_string( $raw['archive'] ?? null ) ? $raw['archive'] : '',
            'target' => is_string( $raw['target'] ?? null ) ? $raw['target'] : '',
        );
    }

    /** Existing canonical directory, with no symlink components below its root. */
    private static function directory( $path ) {
        if ( ! is_string( $path ) || '' === $path ) {
            return false;
        }
        $normalized = rtrim( wp_normalize_path( $path ), '/' );
        $real = realpath( $path );
        return $real && is_dir( $real ) && $normalized === rtrim( wp_normalize_path( $real ), '/' ) && ! is_link( $path )
            ? $normalized : false;
    }

    private static function inside( $path, $root ) {
        return $path === $root || 0 === strpos( $path, $root . '/' );
    }

    /**
     * Only the WordPress debug log, default or explicitly configured within
     * this site's wp-content. No arbitrary request paths or shared PHP logs.
     */
    private static function target() {
        if ( is_multisite() || ! defined( 'WP_CONTENT_DIR' ) ) {
            return false;
        }
        $content = self::directory( WP_CONTENT_DIR );
        if ( ! $content ) {
            return false;
        }
        $configured = defined( 'WP_DEBUG_LOG' ) ? WP_DEBUG_LOG : false;
        $path = $content . '/debug.log';
        if ( is_string( $configured ) && '' !== $configured && ! in_array( strtolower( $configured ), array( 'true', '1', 'false', '0' ), true ) ) {
            $path = wp_normalize_path( $configured );
        }
        $parent = self::directory( dirname( $path ) );
        if ( ! $parent || ! self::inside( $parent, $content ) ||
            ! preg_match( '/^[a-zA-Z0-9][a-zA-Z0-9._-]*\.log$/D', basename( $path ) ) ||
            $path !== $parent . '/' . basename( $path ) || is_link( $path ) ) {
            return false;
        }
        clearstatcache( true, $path );
        if ( file_exists( $path ) && realpath( $path ) !== $path ) {
            return false;
        }
        return $path;
    }

    private static function signature( $path ) {
        clearstatcache( true, $path );
        if ( is_link( $path ) || ! is_file( $path ) ) {
            return false;
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A concurrently rotated log can disappear; treat it as unavailable.
        $stat = @lstat( $path );
        return is_array( $stat ) && 0100000 === ( $stat['mode'] & 0170000 ) && 1 === (int) $stat['nlink'] ? $stat : false;
    }

    private static function webroot() {
        // Only a server-provided directory, never a request parameter.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only server environment metadata.
        $raw = isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) ) : '';
        return self::directory( $raw );
    }

    private static function archive_name( $target ) {
        return 'tcs-debug-rotation-' . substr( hash( 'sha256', wp_normalize_path( ABSPATH ) . '|' . get_current_blog_id() . '|' . $target ), 0, 32 );
    }

    private static function private_path( $path, $target, $webroot ) {
        $public = array( $webroot, self::directory( ABSPATH ), self::directory( WP_CONTENT_DIR ) );
        $live_webroot = self::webroot();
        if ( $live_webroot ) {
            $public[] = $live_webroot;
        }
        foreach ( $public as $root ) {
            if ( ! $root || self::inside( $path, $root ) ) {
                return false;
            }
        }
        if ( basename( $path ) !== self::archive_name( $target ) ) {
            return false;
        }
        $base = self::directory( dirname( $path ) );
        if ( ! $base || $path !== $base . '/' . basename( $path ) || is_link( $path ) ) {
            return false;
        }
        // Avoid WordPress's wp-content fallback and arbitrary sibling sites.
        // Permit the OS temp tree or a server-configured private WP_TEMP_DIR.
        $allowed = array( self::directory( sys_get_temp_dir() ) );
        if ( defined( 'WP_TEMP_DIR' ) ) {
            $allowed[] = self::directory( WP_TEMP_DIR );
        }
        foreach ( $allowed as $root ) {
            if ( $root && self::inside( $base, $root ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Create only a dedicated private directory under an OS/WordPress temp
     * root, never under the known public roots. Use same-device rename only.
     */
    private static function archive_directory( $path, $target, $webroot, $create = false ) {
        if ( ! self::private_path( $path, $target, $webroot ) ) {
            return false;
        }
        if ( ! is_dir( $path ) ) {
            if ( ! $create || file_exists( $path ) ) {
                return false;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.PHP.NoSilencedErrors.Discouraged -- Atomic local creation with mode 0700, before any sensitive data is moved.
            if ( ! @mkdir( $path, 0700 ) ) {
                return false;
            }
        }
        if ( self::directory( $path ) !== $path || ! is_readable( $path ) || ! wp_is_writable( $path ) ) {
            return false;
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Permissions may be unavailable on restricted hosting; fail closed.
        $stat = @stat( $path );
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Require the log parent on the same filesystem; never copy a huge file.
        $source = @stat( dirname( $target ) );
        if ( ! is_array( $stat ) || ! is_array( $source ) || 0700 !== ( $stat['mode'] & 0777 ) ||
            $stat['dev'] !== $source['dev'] || ! wp_is_writable( dirname( $target ) ) ) {
            return false;
        }
        return $path;
    }

    private static function find_archive( $target, $webroot ) {
        foreach ( array_unique( array( get_temp_dir(), sys_get_temp_dir() ) ) as $candidate ) {
            $base = self::directory( $candidate );
            if ( ! $base ) {
                continue;
            }
            $path = $base . '/' . self::archive_name( $target );
            $ready = self::archive_directory( $path, $target, $webroot, true );
            if ( $ready ) {
                return $ready;
            }
        }
        return false;
    }

    /** List only archives created by this feature; reject an ambiguous spool. */
    private static function archives( $dir ) {
        $files = array();
        $seen = 0;
        try {
            foreach ( new FilesystemIterator( $dir, FilesystemIterator::SKIP_DOTS ) as $entry ) {
                if ( ++$seen > 100 ) {
                    return false;
                }
                $name = $entry->getFilename();
                if ( ! preg_match( '/^debug-[0-9]{10}-[0-9]{6}-[a-f0-9]{12}\.log$/D', $name ) ) {
                    continue;
                }
                $path = $dir . '/' . $name;
                if ( ! self::signature( $path ) || realpath( $path ) !== $path ) {
                    return false;
                }
                $files[] = $name;
            }
        } catch ( \RuntimeException $error ) {
            return false;
        }
        rsort( $files, SORT_STRING );
        return $files;
    }

    private static function prune( $dir, $copies, $target, $webroot ) {
        $files = self::archives( $dir );
        if ( false === $files ) {
            return array( 'bytes' => 0, 'errors' => 1 );
        }
        $result = array( 'bytes' => 0, 'errors' => 0 );
        foreach ( array_slice( $files, $copies ) as $name ) {
            $path = $dir . '/' . $name;
            $stat = self::signature( $path );
            if ( ! $stat || realpath( $path ) !== $path || ! self::archive_directory( $dir, $target, $webroot ) ) {
                ++$result['errors'];
                continue;
            }
            // Do not allow another plugin's deletion filter to redirect this
            // operation to a file outside the selected archive.
            $exact = static function ( $file ) use ( $path ) {
                return $file === $path ? $file : false;
            };
            add_filter( 'wp_delete_file', $exact, PHP_INT_MAX );
            try {
                wp_delete_file_from_directory( $path, $dir );
            } finally {
                remove_filter( 'wp_delete_file', $exact, PHP_INT_MAX );
            }
            clearstatcache( true, $path );
            if ( ! file_exists( $path ) && ! is_link( $path ) ) {
                $result['bytes'] += (int) $stat['size'];
            } else {
                ++$result['errors'];
            }
        }
        return $result;
    }

    private static function record( $status, $rotated = 0, $removed = 0, $errors = 0 ) {
        update_option( self::RESULT, array( 'at' => time(), 'status' => $status, 'rotated' => $rotated, 'removed' => $removed, 'errors' => $errors ), false );
    }

    /** Cron and manual requests share the same opt-in, target and lock. */
    public static function run() {
        $settings = self::settings();
        if ( ! $settings['enabled'] || is_multisite() ) {
            return;
        }
        if ( ! add_option( self::LOCK, time(), '', false ) ) {
            return;
        }
        try {
            // Re-read policy once the lock is held, and never follow a changed log.
            $settings = self::settings();
            $target = self::target();
            if ( ! $settings['enabled'] ) {
                return;
            }
            if ( ! $target || $target !== $settings['target'] ||
                ! self::directory( $settings['webroot'] ) ||
                ! self::archive_directory( $settings['archive'], $target, $settings['webroot'] ) ) {
                self::record( 'blocked' );
                return;
            }
            $dir = $settings['archive'];
            if ( false === self::archives( $dir ) ) {
                self::record( 'blocked' );
                return;
            }
            $rotated = 0;
            $status = 'below';
            clearstatcache( true, $target );
            if ( file_exists( $target ) || is_link( $target ) ) {
                $stat = self::signature( $target );
                if ( ! $stat || ! wp_is_writable( $target ) ) {
                    self::record( 'blocked' );
                    return;
                }
                if ( $stat['size'] >= $settings['size'] * 1048576 ) {
                    $parts = explode( ' ', microtime() );
                    $destination = $dir . '/debug-' . sprintf( '%010d', (int) $parts[1] ) . '-' . substr( $parts[0], 2, 6 ) . '-' . substr( str_replace( '-', '', wp_generate_uuid4() ), 0, 12 ) . '.log';
                    $current = self::signature( $target );
                    // A writer can append, but a replaced inode or hardlink is never moved.
                    // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Device metadata is required for a same-device move.
                    $archive_stat = @stat( $dir );
                    if ( ! $current || ! is_array( $archive_stat ) || $current['dev'] !== $archive_stat['dev'] ||
                        $current['ino'] !== $stat['ino'] || $current['dev'] !== $stat['dev'] ||
                        $target !== self::target() || file_exists( $destination ) || is_link( $destination ) ||
                        ! self::archive_directory( $dir, $target, $settings['webroot'] ) ) {
                        self::record( 'blocked' );
                        return;
                    }
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.PHP.NoSilencedErrors.Discouraged -- Verified local same-device atomic rename is required; WP_Filesystem move can fall back to copy/delete, which is unsafe for an active log.
                    if ( ! @rename( $target, $destination ) ) {
                        self::record( 'blocked' );
                        return;
                    }
                    // PHP's file logger opens the configured path again on its
                    // next write. Do not truncate or overwrite a recreated log.
                    $rotated = (int) $current['size'];
                    $status = 'rotated';
                }
            } else {
                $status = 'missing';
            }
            $pruned = self::prune( $dir, $settings['copies'], $target, $settings['webroot'] );
            self::record( $status, $rotated, $pruned['bytes'], $pruned['errors'] );
        } finally {
            delete_option( self::LOCK );
        }
    }

    public static function deactivate() {
        wp_clear_scheduled_hook( self::HOOK );
        $settings = self::settings();
        if ( $settings['enabled'] ) {
            $settings['enabled'] = false;
            update_option( self::OPTION, $settings, false );
        }
    }

    public static function handle() {
        if ( ! current_user_can( 'manage_options' ) || is_multisite() ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ), '', array( 'response' => 403 ) );
        }
        check_admin_referer( self::ACTION );
        if ( isset( $_POST['tcs_rotation_run'] ) ) {
            self::run();
        } elseif ( isset( $_POST['tcs_rotation_save'] ) ) {
            $size = isset( $_POST['tcs_rotation_size'] ) && is_string( $_POST['tcs_rotation_size'] ) ? absint( wp_unslash( $_POST['tcs_rotation_size'] ) ) : 0;
            $copies = isset( $_POST['tcs_rotation_copies'] ) && is_string( $_POST['tcs_rotation_copies'] ) ? sanitize_text_field( wp_unslash( $_POST['tcs_rotation_copies'] ) ) : '';
            $enabled = isset( $_POST['tcs_rotation_enabled'] ) && is_string( $_POST['tcs_rotation_enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['tcs_rotation_enabled'] ) );
            if ( ! in_array( $size, self::SIZES, true ) || ! in_array( $copies, array_map( 'strval', self::COPIES ), true ) ) {
                wp_die( esc_html__( 'Invalid rotation settings.', 'taxocommerce-system-check' ), '', array( 'response' => 400 ) );
            }
            if ( ! add_option( self::LOCK, time(), '', false ) ) {
                wp_die( esc_html__( 'Log rotation is locked by another request.', 'taxocommerce-system-check' ), '', array( 'response' => 409 ) );
            }
            try {
                $settings = self::settings();
                $settings['enabled'] = false;
                $settings['size'] = $size;
                $settings['copies'] = (int) $copies;
                if ( $enabled ) {
                    $target = self::target();
                    $webroot = self::webroot();
                    $archive = $target && $webroot ? self::find_archive( $target, $webroot ) : false;
                    if ( $archive ) {
                        $settings['target'] = $target;
                        $settings['webroot'] = $webroot;
                        $settings['archive'] = $archive;
                        $settings['enabled'] = true;
                        if ( ! wp_next_scheduled( self::HOOK ) && ! wp_schedule_event( time() + 60, 'hourly', self::HOOK ) ) {
                            // Keep manual operation available if the cron event
                            // cannot be scheduled; the UI reports that state.
                            self::record( 'no_schedule' );
                        } else {
                            self::record( 'saved' );
                        }
                    } else {
                        self::record( 'blocked' );
                    }
                } else {
                    self::record( 'disabled' );
                }
                if ( ! $settings['enabled'] ) {
                    wp_clear_scheduled_hook( self::HOOK );
                }
                update_option( self::OPTION, $settings, false );
            } finally {
                delete_option( self::LOCK );
            }
        }
        wp_safe_redirect( taxocommerce_system_check_tab_url( 'storage' ) );
        exit;
    }

    private static function label( $status ) {
        $labels = array(
            'saved' => __( 'Settings saved', 'taxocommerce-system-check' ),
            'disabled' => __( 'Rotation disabled', 'taxocommerce-system-check' ),
            'rotated' => __( 'Log rotated', 'taxocommerce-system-check' ),
            'below' => __( 'Log below the size threshold', 'taxocommerce-system-check' ),
            'missing' => __( 'No current log file', 'taxocommerce-system-check' ),
            'blocked' => __( 'Rotation blocked: log or private same-filesystem storage could not be verified.', 'taxocommerce-system-check' ),
            'no_schedule' => __( 'Automatic check not scheduled; manual check available.', 'taxocommerce-system-check' ),
        );
        return $labels[ $status ] ?? '';
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $settings = self::settings();
        $target = self::target();
        $stat = $target ? self::signature( $target ) : false;
        echo '<div class="card" style="max-width:none"><h3>' . esc_html__( 'Debug log rotation', 'taxocommerce-system-check' ) . '</h3>';
        echo '<p>' . esc_html__( 'Rotate only the identified WordPress debug log. Check hourly and move an oversized log into private same-filesystem storage. PHP starts a new log on its next write. No change to debug settings. Retained copies still occupy disk space; zero copies discards the old log. The host may clear temporary storage.', 'taxocommerce-system-check' ) . '</p>';
        if ( is_multisite() ) {
            echo '<p>' . esc_html__( 'Multisite: storage analysis is read-only to protect shared files.', 'taxocommerce-system-check' ) . '</p></div>';
            return;
        }
        if ( $target ) {
            echo '<p><code>' . esc_html( $target ) . '</code> — ' . esc_html( $stat ? size_format( $stat['size'], 2 ) : self::label( 'missing' ) ) . '</p>';
        } else {
            echo '<p>' . esc_html( self::label( 'blocked' ) ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
        wp_nonce_field( self::ACTION );
        echo '<p><label><input type="checkbox" name="tcs_rotation_enabled" value="1" ' . checked( $settings['enabled'], true, false ) . '> ' . esc_html__( 'Enable automatic log rotation', 'taxocommerce-system-check' ) . '</label></p>';
        echo '<p><label for="tcs_rotation_size">' . esc_html__( 'Maximum log size', 'taxocommerce-system-check' ) . '</label> <select id="tcs_rotation_size" name="tcs_rotation_size">';
        foreach ( self::SIZES as $size ) {
            echo '<option value="' . esc_attr( (string) $size ) . '" ' . selected( $settings['size'], $size, false ) . '>' . esc_html( $size . ' MiB' ) . '</option>';
        }
        echo '</select></p><p><label for="tcs_rotation_copies">' . esc_html__( 'Historical copies to keep', 'taxocommerce-system-check' ) . '</label> <select id="tcs_rotation_copies" name="tcs_rotation_copies">';
        foreach ( self::COPIES as $copies ) {
            echo '<option value="' . esc_attr( (string) $copies ) . '" ' . selected( $settings['copies'], $copies, false ) . '>' . esc_html( (string) $copies ) . '</option>';
        }
        echo '</select></p>';
        submit_button( __( 'Save rotation settings', 'taxocommerce-system-check' ), 'primary', 'tcs_rotation_save', false );
        echo '</form>';
        if ( $settings['enabled'] ) {
            $next = wp_next_scheduled( self::HOOK );
            echo '<p>' . esc_html( $next ? wp_date( 'Y-m-d H:i', $next ) : self::label( 'no_schedule' ) ) . '</p>';
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
            wp_nonce_field( self::ACTION );
            submit_button( __( 'Check and rotate now', 'taxocommerce-system-check' ), 'secondary', 'tcs_rotation_run', false );
            echo '</form>';
        }
        $last = get_option( self::RESULT, array() );
        if ( is_array( $last ) && ! empty( $last['at'] ) ) {
            echo '<p>' . esc_html( wp_date( 'Y-m-d H:i', (int) $last['at'] ) . ' — ' . self::label( $last['status'] ?? '' ) ) . '</p>';
            /* translators: 1: Rotated log size, 2: Removed archives size, 3: Deletion errors. */
            echo '<p>' . esc_html( sprintf( __( 'Rotated: %1$s · Archive space recovered: %2$s · Errors: %3$d', 'taxocommerce-system-check' ), size_format( (int) ( $last['rotated'] ?? 0 ), 2 ), size_format( (int) ( $last['removed'] ?? 0 ), 2 ), (int) ( $last['errors'] ?? 0 ) ) ) . '</p>';
        }
        echo '</div>';
    }
}
