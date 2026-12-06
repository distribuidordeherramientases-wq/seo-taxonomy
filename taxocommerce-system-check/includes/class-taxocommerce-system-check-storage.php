<?php
/**
 * Bounded, administrator-reviewed storage cleanup.
 *
 * Only known disposable artifacts may be deleted. Extension or age alone is
 * never authorization to delete a file. No cleanup is scheduled.
 *
 * @package TaxoCommerceSystemCheck
 */

defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_System_Check_Storage {
    const SCAN_ACTION = 'taxocommerce_system_check_storage_scan';
    const DELETE_ACTION = 'taxocommerce_system_check_storage_delete';
    const LOCK = 'taxocommerce_system_check_storage_lock';
    const RETENTION = 30 * DAY_IN_SECONDS;
    const TTL = 1800;
    const MAX_ENTRIES = 6000;
    const MAX_CANDIDATES = 150;
    const MAX_SAMPLES = 30;
    const MAX_DEPTH = 6;

    public static function boot() {
        add_action( 'admin_post_' . self::SCAN_ACTION, array( __CLASS__, 'handle_scan' ) );
        add_action( 'admin_post_' . self::DELETE_ACTION, array( __CLASS__, 'handle_delete' ) );
    }

    private static function guard() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ), '', array( 'response' => 403 ) );
        }
    }

    private static function key() {
        return 'tcs_storage_' . get_current_blog_id() . '_' . get_current_user_id();
    }

    private static function roots() {
        $upload = wp_get_upload_dir();
        $paths = array(
            'uploads' => empty( $upload['error'] ) ? (string) ( $upload['basedir'] ?? '' ) : '',
            // Shared wp-content logs are not per-site data in multisite.
            'content' => ! is_multisite() && defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '',
        );
        $roots = array();
        foreach ( $paths as $id => $path ) {
            $real = '' !== $path ? realpath( $path ) : false;
            if ( $real && is_dir( $real ) ) {
                $normalized = rtrim( wp_normalize_path( $real ), '/' );
                if ( '' !== $normalized ) {
                    $roots[ $id ] = $normalized;
                }
            }
        }
        return $roots;
    }

    /**
     * Resolve only an existing, canonical path below an allowed root.
     * Reject every symlink component and path traversal, including hardlink
     * candidates at deletion time. The browser never supplies a file path.
     */
    private static function path( $root, $relative ) {
        if ( ! is_string( $relative ) || '' === $relative || false !== strpos( $relative, '\\' ) ||
            false !== strpos( $relative, "\0" ) ) {
            return false;
        }
        $path = $root;
        foreach ( explode( '/', $relative ) as $part ) {
            if ( '' === $part || '.' === $part || '..' === $part || '.' === $part[0] ) {
                return false;
            }
            $path .= '/' . $part;
            clearstatcache( true, $path );
            if ( is_link( $path ) ) {
                return false;
            }
        }
        $real = realpath( $path );
        return $real && wp_normalize_path( $real ) === $path ? $path : false;
    }

    private static function signature( $path ) {
        clearstatcache( true, $path );
        if ( is_link( $path ) || ! is_file( $path ) ) {
            return false;
        }
        // A disappearing file is a normal race with the owning plugin.
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Treat disappearance or inaccessible metadata as a protected file.
        $stat = @lstat( $path );
        if ( ! is_array( $stat ) || 0100000 !== ( $stat['mode'] & 0170000 ) ) {
            return false;
        }
        return array(
            'bytes' => (int) $stat['size'],
            'mtime' => (int) $stat['mtime'],
            'ctime' => (int) $stat['ctime'],
            'dev' => (int) $stat['dev'],
            'ino' => (int) $stat['ino'],
            'links' => (int) $stat['nlink'],
        );
    }

    private static function relevant( $name ) {
        return (bool) preg_match( '/(?:\.(?:jsonl?|csv|log)(?:\.gz)?|\.log\.[0-9]+(?:\.gz)?)$/iD', $name );
    }

    /** Read the existing Auditor storage contract, even if it is inactive. */
    private static function auditor_references() {
        $protected = array();
        $busy = array();
        $ambiguous = false;
        foreach ( array( 'products', 'categories', 'posts', 'pages', 'faqs' ) as $scope ) {
            $state = get_option( 'taxocommerce_auditor_state_' . $scope, array() );
            $report = get_option( 'taxocommerce_auditor_report_' . $scope, array() );
            $history = get_option( 'taxocommerce_auditor_history_' . $scope, array() );
            if ( ! is_array( $state ) || ! is_array( $report ) || ! is_array( $history ) ) {
                // Unexpected storage schema: do not infer that a file is orphaned.
                $ambiguous = true;
                $busy[ $scope ] = true;
                continue;
            }
            if ( in_array( (string) ( $state['status'] ?? '' ), array( 'queued', 'running', 'paused' ), true ) ||
                get_option( 'taxocommerce_auditor_worker_' . $scope, false ) ||
                get_transient( 'taxocommerce_auditor_lock_' . $scope ) ) {
                $busy[ $scope ] = true;
            }
            foreach ( array_merge( array( $state, $report ), $history ) as $row ) {
                if ( ! is_array( $row ) ) {
                    $ambiguous = true;
                    $busy[ $scope ] = true;
                    continue;
                }
                foreach ( array( 'run_file', 'full_findings_file', 'file' ) as $field ) {
                    if ( ! empty( $row[ $field ] ) && is_string( $row[ $field ] ) ) {
                        $protected[ basename( $row[ $field ] ) ] = true;
                    }
                }
            }
        }
        return array( 'protected' => $protected, 'busy' => $busy, 'ambiguous' => $ambiguous );
    }

    private static function active_log( $path ) {
        $configured = array( ini_get( 'error_log' ) );
        if ( defined( 'WP_DEBUG_LOG' ) && is_string( WP_DEBUG_LOG ) ) {
            $configured[] = WP_DEBUG_LOG;
        }
        foreach ( $configured as $log ) {
            if ( ! is_string( $log ) || '' === $log ) {
                continue;
            }
            $real = realpath( $log );
            if ( ( $real && wp_normalize_path( $real ) === $path ) ||
                ( ! $real && basename( $log ) === basename( $path ) ) ) {
                return true;
            }
        }
        return false;
    }

    /** Stable reason codes; only the three positive rules permit deletion. */
    private static function reason( $root, $relative, $path, $stat, $references, $now ) {
        if ( is_multisite() || 1 !== $stat['links'] || self::active_log( $path ) ) {
            return 'protected';
        }
        if ( $stat['mtime'] <= 0 || $stat['mtime'] > $now - self::RETENTION ) {
            return 'recent';
        }
        if ( 'uploads' === $root && preg_match( '~^taxocommerce-auditor/(products|categories|posts|pages|faqs)-[0-9]{8}-[0-9]{6}-[a-zA-Z0-9]{8}\.jsonl$~D', $relative, $matches ) ) {
            if ( ! empty( $references['ambiguous'] ) || ! empty( $references['busy'][ $matches[1] ] ) || ! empty( $references['protected'][ basename( $relative ) ] ) ) {
                return 'protected';
            }
            return 'orphan_audit';
        }
        // The native batch importer writes these sidecars after finishing a
        // CSV. Failed CSV diagnostics are still used by its retry/review UI.
        if ( 'uploads' === $root && preg_match( '~^taxocommerce-import-export/queue/(imported|failed)/[^/]+\.csv\.log\.json$~iD', $relative, $matches ) ) {
            if ( 'imported' === $matches[1] ) {
                return 'completed_log';
            }
            $csv = substr( $path, 0, -strlen( '.log.json' ) );
            clearstatcache( true, $csv );
            return ! file_exists( $csv ) && ! is_link( $csv ) ? 'completed_log' : 'protected';
        }
        // Only rotated WordPress diagnostic logs, never the active log.
        if ( 'content' === $root && preg_match( '/^debug\.log\.[0-9]{1,6}(?:\.gz)?$/D', $relative ) ) {
            return 'rotated_log';
        }
        return 'protected';
    }

    private static function eligible( $reason ) {
        return in_array( $reason, array( 'orphan_audit', 'completed_log', 'rotated_log' ), true );
    }

    private static function owner( $root, $relative ) {
        if ( 'content' === $root ) {
            return 'WordPress';
        }
        $first = explode( '/', $relative, 2 )[0];
        return 'wc-logs' === $first ? 'WooCommerce' : $first;
    }

    private static function inspect( $root_id, $root, $relative, &$report, $references, $now ) {
        if ( ! self::relevant( basename( $relative ) ) ) {
            return;
        }
        $path = self::path( $root, $relative );
        $stat = $path ? self::signature( $path ) : false;
        if ( ! $stat ) {
            $report['partial'] = true;
            return;
        }
        $reason = self::reason( $root_id, $relative, $path, $stat, $references, $now );
        $owner = self::owner( $root_id, $relative );
        if ( ! isset( $report['owners'][ $owner ] ) ) {
            $report['owners'][ $owner ] = array( 'count' => 0, 'bytes' => 0, 'candidate_bytes' => 0 );
        }
        ++$report['owners'][ $owner ]['count'];
        $report['owners'][ $owner ]['bytes'] += $stat['bytes'];
        ++$report['files'];
        $report['bytes'] += $stat['bytes'];
        $row = array( 'root' => $root_id, 'relative' => $relative, 'reason' => $reason, 'stat' => $stat );
        if ( self::eligible( $reason ) ) {
            if ( count( $report['candidates'] ) < self::MAX_CANDIDATES ) {
                $report['candidates'][] = $row;
                $report['candidate_bytes'] += $stat['bytes'];
                $report['owners'][ $owner ]['candidate_bytes'] += $stat['bytes'];
            } else {
                ++$report['deferred'];
            }
        } else {
            ++$report['protected'];
            $report['protected_bytes'] += $stat['bytes'];
            if ( count( $report['samples'] ) < self::MAX_SAMPLES ) {
                $report['samples'][] = $row;
            }
        }
    }

    private static function walk( $root_id, $root, $relative, $depth, &$report, $references, $now, $deadline, $exclude ) {
        $directory = '' === $relative ? $root : self::path( $root, $relative );
        if ( ! $directory || ! is_dir( $directory ) ) {
            return;
        }
        if ( $depth > self::MAX_DEPTH || ! is_readable( $directory ) ) {
            $report['partial'] = true;
            return;
        }
        try {
            $iterator = new FilesystemIterator( $directory, FilesystemIterator::SKIP_DOTS );
            foreach ( $iterator as $entry ) {
                if ( $report['visited'] >= self::MAX_ENTRIES || microtime( true ) >= $deadline ) {
                    $report['partial'] = true;
                    return;
                }
                ++$report['visited'];
                $name = $entry->getFilename();
                if ( '.' === $name[0] || $entry->isLink() ) {
                    continue;
                }
                $child = '' === $relative ? $name : $relative . '/' . $name;
                if ( in_array( $child, $exclude, true ) ) {
                    continue;
                }
                if ( $entry->isDir() ) {
                    if ( 'content' === $root_id || ( '' === $relative && ! preg_match( '/^(?:taxocommerce-[a-z0-9-]+|wc-logs)$/D', $name ) ) ) {
                        continue;
                    }
                    self::walk( $root_id, $root, $child, $depth + 1, $report, $references, $now, $deadline, $exclude );
                } elseif ( $entry->isFile() && ( 'content' === $root_id || '' !== $relative ) ) {
                    self::inspect( $root_id, $root, $child, $report, $references, $now );
                }
            }
        } catch ( \UnexpectedValueException $error ) {
            $report['partial'] = true;
        } catch ( \RuntimeException $error ) {
            $report['partial'] = true;
        }
    }

    public static function scan() {
        self::guard();
        $roots = self::roots();
        $now = time();
        $deadline = microtime( true ) + 4.0;
        $report = array(
            'id' => wp_generate_uuid4(),
            'created' => $now,
            'roots' => hash( 'sha256', wp_json_encode( $roots ) ),
            'visited' => 0, 'files' => 0, 'bytes' => 0,
            'partial' => ! isset( $roots['uploads'] ) || ( ! is_multisite() && ! isset( $roots['content'] ) ),
            'candidate_bytes' => 0, 'protected' => 0, 'protected_bytes' => 0, 'deferred' => 0,
            'owners' => array(), 'candidates' => array(), 'samples' => array(),
        );
        $references = self::auditor_references();
        // Inspect known cleanup locations first; an unrelated large directory
        // cannot hide all safe candidates behind the bounded scan.
        $priority = array( 'taxocommerce-auditor', 'taxocommerce-import-export/queue/imported', 'taxocommerce-import-export/queue/failed' );
        if ( isset( $roots['content'] ) ) {
            self::walk( 'content', $roots['content'], '', 0, $report, $references, $now, $deadline, array() );
        }
        if ( isset( $roots['uploads'] ) ) {
            foreach ( $priority as $directory ) {
                self::walk( 'uploads', $roots['uploads'], $directory, 1, $report, $references, $now, $deadline, array() );
            }
            self::walk( 'uploads', $roots['uploads'], '', 0, $report, $references, $now, $deadline, $priority );
        }
        uasort( $report['owners'], static function ( $a, $b ) {
            return $b['bytes'] <=> $a['bytes'];
        } );
        return $report;
    }

    /**
     * Apply only the server-side reviewed manifest. Check location, identity,
     * age, references and current policy again in this separate request.
     */
    private static function apply_manifest( $report ) {
        self::guard();
        $roots = self::roots();
        $result = array( 'created' => time(), 'deleted' => 0, 'skipped' => 0, 'errors' => 0, 'bytes' => 0, 'rows' => array() );
        $deadline = microtime( true ) + 4.0;
        $same_roots = isset( $report['roots'] ) && is_string( $report['roots'] ) && hash_equals( $report['roots'], hash( 'sha256', wp_json_encode( $roots ) ) );
        $fresh = ! empty( $report['created'] ) && $report['created'] >= time() - self::TTL;
        // Read a fresh reference snapshot in the cleanup request, not the scan's cached plan.
        $references = self::auditor_references();
        foreach ( array_slice( (array) ( $report['candidates'] ?? array() ), 0, self::MAX_CANDIDATES ) as $row ) {
            $root = $row['root'];
            $relative = $row['relative'];
            $path = $same_roots && $fresh && ! is_multisite() && isset( $roots[ $root ] ) && microtime( true ) < $deadline
                ? self::path( $roots[ $root ], $relative ) : false;
            $stat = $path ? self::signature( $path ) : false;
            $status = 'skipped';
            if ( $stat && $stat === $row['stat'] && self::eligible( self::reason( $root, $relative, $path, $stat, $references, time() ) ) ) {
                // Respect any wp_delete_file veto, but never let a filter redirect
                // this operation to an unreviewed path. WordPress checks containment.
                $exact_file = static function ( $target ) use ( $path ) {
                    return is_string( $target ) && $target === $path ? $target : false;
                };
                add_filter( 'wp_delete_file', $exact_file, PHP_INT_MAX );
                try {
                    // WordPress < 6.7 does not return a deletion result reliably.
                    wp_delete_file_from_directory( $path, $roots[ $root ] );
                } finally {
                    remove_filter( 'wp_delete_file', $exact_file, PHP_INT_MAX );
                }
                clearstatcache( true, $path );
                if ( ! file_exists( $path ) && ! is_link( $path ) ) {
                    $status = 'deleted';
                    $result['bytes'] += $stat['bytes'];
                } else {
                    $status = 'errors';
                }
            }
            ++$result[ $status ];
            $result['rows'][] = array( 'relative' => $root . '/' . $relative, 'status' => $status );
        }
        return $result;
    }

    public static function handle_scan() {
        self::guard();
        check_admin_referer( self::SCAN_ACTION );
        if ( ! isset( $_POST['tcs_storage_scan'] ) ) {
            wp_die( esc_html__( 'Acceso no autorizado.', 'taxocommerce-system-check' ), '', array( 'response' => 400 ) );
        }
        set_transient( self::key(), self::scan(), self::TTL );
        wp_safe_redirect( taxocommerce_system_check_tab_url( 'storage' ) );
        exit;
    }

    public static function handle_delete() {
        self::guard();
        check_admin_referer( self::DELETE_ACTION );
        $confirmed = isset( $_POST['tcs_storage_confirm'] ) && is_string( $_POST['tcs_storage_confirm'] ) ? sanitize_text_field( wp_unslash( $_POST['tcs_storage_confirm'] ) ) : '';
        $id = isset( $_POST['tcs_storage_manifest'] ) && is_string( $_POST['tcs_storage_manifest'] ) ? sanitize_text_field( wp_unslash( $_POST['tcs_storage_manifest'] ) ) : '';
        $report = get_transient( self::key() );
        if ( is_multisite() || '1' !== $confirmed || ! is_array( $report ) || empty( $report['id'] ) || ! is_string( $report['id'] ) || ! hash_equals( $report['id'], $id ) ||
            empty( $report['created'] ) || $report['created'] < time() - self::TTL || empty( $report['candidates'] ) ) {
            wp_die( esc_html__( 'Review a current storage analysis and confirm deletion first.', 'taxocommerce-system-check' ), '', array( 'response' => 400 ) );
        }
        // Serialize cleanup between administrators. Do not retry automatically.
        if ( ! add_option( self::LOCK, time(), '', false ) ) {
            wp_die( esc_html__( 'Storage cleanup is already locked. Check that no cleanup request is running before clearing its lock.', 'taxocommerce-system-check' ), '', array( 'response' => 409 ) );
        }
        try {
            // Consume the reviewed plan before any deletion; refresh is harmless.
            delete_transient( self::key() );
            $result = self::apply_manifest( $report );
            set_transient( self::key() . '_result', $result, self::TTL );
        } finally {
            delete_option( self::LOCK );
        }
        wp_safe_redirect( taxocommerce_system_check_tab_url( 'storage' ) );
        exit;
    }

    private static function label( $reason ) {
        $labels = array(
            'orphan_audit' => __( 'Unreferenced Auditor report', 'taxocommerce-system-check' ),
            'completed_log' => __( 'Historical import diagnostic log', 'taxocommerce-system-check' ),
            'rotated_log' => __( 'Rotated WordPress log', 'taxocommerce-system-check' ),
            'recent' => __( 'Modified within 30 days', 'taxocommerce-system-check' ),
            'protected' => __( 'Protected or unknown purpose', 'taxocommerce-system-check' ),
            'deleted' => __( 'Deleted', 'taxocommerce-system-check' ),
            'skipped' => __( 'Skipped: changed or protected', 'taxocommerce-system-check' ),
            'errors' => __( 'Deletion failed', 'taxocommerce-system-check' ),
        );
        return $labels[ $reason ] ?? $reason;
    }

    private static function table( $rows ) {
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Archivo', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Tamaño', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Modificado', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Estado', 'taxocommerce-system-check' ) . '</th></tr></thead><tbody>';
        foreach ( $rows as $row ) {
            echo '<tr><td><code>' . esc_html( $row['root'] . '/' . $row['relative'] ) . '</code></td><td>' . esc_html( size_format( $row['stat']['bytes'], 2 ) ) . '</td><td>' . esc_html( wp_date( 'Y-m-d H:i', $row['stat']['mtime'] ) ) . '</td><td>' . esc_html( self::label( $row['reason'] ) ) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    public static function render() {
        self::guard();
        echo '<section class="wrap"><h2>' . esc_html__( 'Storage cleanup', 'taxocommerce-system-check' ) . '</h2>';
        if ( class_exists( 'TaxoCommerce_System_Check_Log_Rotation', false ) ) {
            TaxoCommerce_System_Check_Log_Rotation::render();
        }
        echo '<p>' . esc_html__( 'Inspect JSON, JSONL, CSV and logs in TaxoCommerce upload directories, WooCommerce logs and the top level of wp-content. Only known disposable files older than 30 days are eligible. Active reports, original CSVs, feeds, learning data, current logs and unknown files are protected.', 'taxocommerce-system-check' ) . '</p>';
        if ( is_multisite() ) {
            echo '<p class="notice notice-warning">' . esc_html__( 'Multisite: storage analysis is read-only to protect shared files.', 'taxocommerce-system-check' ) . '</p>';
        }
        echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::SCAN_ACTION ) . '"><input type="hidden" name="tcs_storage_scan" value="1">';
        wp_nonce_field( self::SCAN_ACTION );
        submit_button( __( 'Analyze storage', 'taxocommerce-system-check' ), 'primary', 'submit', false );
        echo '</form>';
        $result = get_transient( self::key() . '_result' );
        if ( is_array( $result ) ) {
            echo '<h3>' . esc_html__( 'Cleanup results', 'taxocommerce-system-check' ) . '</h3>';
            /* translators: 1: Number deleted, 2: Number skipped, 3: Number failed, 4: Total size of deleted files. */
            echo '<p>' . esc_html( sprintf( __( 'Deleted: %1$d · Skipped: %2$d · Errors: %3$d · File space recovered: %4$s', 'taxocommerce-system-check' ), $result['deleted'], $result['skipped'], $result['errors'], size_format( $result['bytes'], 2 ) ) ) . '</p>';
            echo '<details><summary>' . esc_html__( 'Results', 'taxocommerce-system-check' ) . '</summary><ul>';
            foreach ( $result['rows'] as $row ) {
                echo '<li><code>' . esc_html( $row['relative'] ) . '</code> — ' . esc_html( self::label( $row['status'] ) ) . '</li>';
            }
            echo '</ul></details>';
        }
        $report = get_transient( self::key() );
        if ( ! is_array( $report ) || empty( $report['created'] ) || $report['created'] < time() - self::TTL ) {
            echo '<p>' . esc_html__( 'No current analysis. Run the check to review files; opening this page never scans or deletes them.', 'taxocommerce-system-check' ) . '</p></section>';
            return;
        }
        /* translators: 1: Number of relevant files, 2: Size of reviewed files, 3: Number of listed candidates, 4: Size of listed candidates. */
        echo '<p><strong>' . esc_html( sprintf( __( 'Files reviewed: %1$d (%2$s) · Listed for deletion: %3$d (%4$s)', 'taxocommerce-system-check' ), $report['files'], size_format( $report['bytes'], 2 ), count( $report['candidates'] ), size_format( $report['candidate_bytes'], 2 ) ) ) . '</strong></p>';
        /* translators: 1: Number of protected files, 2: Size of protected files. */
        echo '<p>' . esc_html( sprintf( __( 'Protected files: %1$d (%2$s)', 'taxocommerce-system-check' ), $report['protected'], size_format( $report['protected_bytes'], 2 ) ) ) . '</p>';
        if ( $report['partial'] || $report['deferred'] ) {
            echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Partial coverage: the analysis is bounded by time, depth, entry and candidate limits. Only listed files can be deleted; repeat the analysis after cleanup.', 'taxocommerce-system-check' ) . '</p></div>';
        }
        echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Plugin', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Archivos revisados', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Tamaño', 'taxocommerce-system-check' ) . '</th><th>' . esc_html__( 'Recoverable in this list', 'taxocommerce-system-check' ) . '</th></tr></thead><tbody>';
        foreach ( $report['owners'] as $owner => $data ) {
            echo '<tr><td>' . esc_html( $owner ) . '</td><td>' . esc_html( (string) $data['count'] ) . '</td><td>' . esc_html( size_format( $data['bytes'], 2 ) ) . '</td><td>' . esc_html( size_format( $data['candidate_bytes'], 2 ) ) . '</td></tr>';
        }
        echo '</tbody></table><h3>' . esc_html__( 'Files proposed for deletion', 'taxocommerce-system-check' ) . '</h3>';
        if ( empty( $report['candidates'] ) ) {
            echo '<p>' . esc_html__( 'No eligible files were found in the reviewed locations.', 'taxocommerce-system-check' ) . '</p>';
        } else {
            self::table( $report['candidates'] );
            echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="' . esc_attr( self::DELETE_ACTION ) . '"><input type="hidden" name="tcs_storage_manifest" value="' . esc_attr( $report['id'] ) . '">';
            wp_nonce_field( self::DELETE_ACTION );
            echo '<p><label><input type="checkbox" name="tcs_storage_confirm" value="1" required> ' . esc_html__( 'I confirm permanent deletion of the listed files only.', 'taxocommerce-system-check' ) . '</label></p>';
            submit_button( __( 'Delete listed files', 'taxocommerce-system-check' ), 'delete', 'submit', false );
            echo '</form>';
        }
        if ( ! empty( $report['samples'] ) ) {
            echo '<details><summary>' . esc_html__( 'Protected file sample', 'taxocommerce-system-check' ) . '</summary>';
            self::table( $report['samples'] );
            echo '</details>';
        }
        echo '</section>';
    }
}
