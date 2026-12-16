<?php
/**
 * Complete Auditor export storage.
 *
 * Full findings are written as JSON Lines under uploads so large catalog audits
 * do not turn a WordPress option into a multi-megabyte queue. The admin report
 * keeps only a bounded UI sample; JSON export streams the complete queue.
 */

namespace TaxoCommerce\Auditor;

defined( 'ABSPATH' ) || exit;

final class Export_Store {
    const DIR = 'taxocommerce-auditor';

    private static function directory() {
        $uploads = wp_upload_dir( null, false );
        if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
            return '';
        }
        $dir = trailingslashit( (string) $uploads['basedir'] ) . self::DIR;
        if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
            return '';
        }
        return $dir;
    }

    public static function begin( $scope ) {
        $dir = self::directory();
        if ( '' === $dir ) {
            return '';
        }
        $scope = sanitize_key( (string) $scope );
        $token = gmdate( 'Ymd-His' ) . '-' . substr( wp_generate_password( 12, false, false ), 0, 8 );
        $file = sanitize_file_name( $scope . '-' . $token . '.jsonl' );
        $path = trailingslashit( $dir ) . $file;
        $written = file_put_contents( $path, '' );
        return false === $written ? '' : $file;
    }

    public static function path( $file ) {
        $file = sanitize_file_name( basename( (string) $file ) );
        if ( '' === $file ) {
            return '';
        }
        $dir = self::directory();
        return '' === $dir ? '' : trailingslashit( $dir ) . $file;
    }

    public static function append( $file, $row ) {
        $path = self::path( $file );
        if ( '' === $path ) {
            return false;
        }
        $json = wp_json_encode(
            (array) $row,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        if ( ! is_string( $json ) ) {
            return false;
        }
        return false !== file_put_contents( $path, $json . "\n", FILE_APPEND | LOCK_EX );
    }

    public static function delete( $file ) {
        $path = self::path( $file );
        if ( '' !== $path && is_file( $path ) ) {
            wp_delete_file( $path );
        }
    }

    public static function exists( $file ) {
        if ( '' === (string) $file ) {
            return false;
        }
        $path = self::path( $file );
        return '' !== $path && is_file( $path ) && is_readable( $path );
    }

    public static function rows( $file ) {
        $path = self::path( $file );
        if ( '' === $path || ! is_readable( $path ) ) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Stream a potentially large bounded JSONL audit without loading the whole file into memory.
        $handle = fopen( $path, 'rb' );
        if ( false === $handle ) {
            return;
        }
        try {
            while ( false !== ( $line = fgets( $handle ) ) ) {
                $line = trim( $line );
                if ( '' === $line ) {
                    continue;
                }
                $row = json_decode( $line, true );
                if ( is_array( $row ) ) {
                    yield $row;
                }
            }
        } finally {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the JSONL generator stream reliably on completion or early exit.
            fclose( $handle );
        }
    }

    private static function encode( $value ) {
        $json = wp_json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
        );
        return is_string( $json ) ? $json : 'null';
    }

    private static function has_rows( $report ) {
        return 'audit_improve' === ( $report['source_workflow'] ?? '' )
            ? ! empty( $report['source_run_id'] ) && class_exists( '\TCV_Local_Enrichment', false )
            : self::exists( (string) ( $report['full_findings_file'] ?? '' ) );
    }

    /** Read persisted findings only; old reports without a spool expose a sample. */
    public static function report_rows( $report ) {
        if ( ! self::has_rows( $report ) ) {
            foreach ( (array) ( $report['findings_sample'] ?? array() ) as $row ) {
                yield $row;
            }
            return;
        }
        $rows = 'audit_improve' === ( $report['source_workflow'] ?? '' )
            ? Runner::combined_rows( $report['source_run_id'], $report['processed'] ?? 0 )
            : self::rows( (string) ( $report['full_findings_file'] ?? '' ) );
        $count = 0;
        foreach ( $rows as $row ) {
            ++$count;
            yield $row;
        }
        if ( $count !== absint( $report['finding_count'] ?? 0 ) ) {
            throw new \RuntimeException( 'audit_findings_incomplete' );
        }
    }

    /** Classify an actual finding, not the name of its rule. */
    public static function disposition( $row ) {
        $local = $row['local_enrichment'] ?? array();
        $state = $local['state'] ?? '';
        if ( 'source_unavailable' === $state || 'SOURCE_UNAVAILABLE' === ( $row['status'] ?? '' ) ) {
            return 'unavailable';
        }
        if ( 'info' === ( $row['severity'] ?? '' ) && ! in_array( $state, array( 'manual_review', 'needs_evidence' ), true ) ) {
            return 'info';
        }
        if ( 'exact_local_v1' === ( $local['approval_policy'] ?? '' ) && 'local_available' === $state ) {
            $flags = array_column( (array) ( $local['proposals'] ?? array() ), 'approval_eligible' );
            if ( in_array( true, $flags, true ) ) {
                return in_array( false, $flags, true ) || count( $flags ) !== count( $local['proposals'] ) ? 'mixed' : 'local';
            }
        }
        return 'review';
    }

    public static function count_group( &$groups, $row ) {
        $code = (string) ( $row['code'] ?? '' );
        if ( '' === $code ) {
            return;
        }
        if ( ! isset( $groups[ $code ] ) ) {
            $groups[ $code ] = array( 'local' => 0, 'mixed' => 0, 'review' => 0, 'unavailable' => 0, 'info' => 0, 'eligible_candidates' => 0, 'recommendation' => (string) ( $row['recommendation'] ?? '' ) );
        }
        $kind = self::disposition( $row );
        ++$groups[ $code ][ $kind ];
        if ( in_array( $kind, array( 'local', 'mixed' ), true ) ) {
            foreach ( (array) ( $row['local_enrichment']['proposals'] ?? array() ) as $proposal ) {
                if ( true === ( $proposal['approval_eligible'] ?? false ) ) {
                    ++$groups[ $code ]['eligible_candidates'];
                }
            }
        }
    }

    /** Counts are complete only if the accumulator covers the entire run. */
    public static function review_groups( $report ) {
        $groups = (array) ( $report['review_group_counts'] ?? array() );
        $total = 0;
        foreach ( $groups as $group ) {
            foreach ( array( 'local', 'mixed', 'review', 'unavailable', 'info' ) as $kind ) {
                $total += absint( $group[ $kind ] ?? 0 );
            }
        }
        $complete = $total === absint( $report['finding_count'] ?? 0 );
        if ( ! $complete ) {
            $groups = array();
            foreach ( (array) ( $report['findings_sample'] ?? array() ) as $row ) {
                self::count_group( $groups, $row );
            }
        }
        return array( 'complete' => $complete, 'groups' => $groups );
    }

    /** Pending rows do not include already approvable local candidates. */
    public static function review_row( $row ) {
        $kind = self::disposition( $row );
        if ( ! in_array( $kind, array( 'review', 'mixed' ), true ) ) {
            return null;
        }
        if ( 'mixed' === $kind ) {
            $row['local_enrichment']['proposals'] = array_values( array_filter( $row['local_enrichment']['proposals'], static function ( $proposal ) {
                return true !== ( $proposal['approval_eligible'] ?? false );
            } ) );
            $row['local_enrichment']['state'] = 'manual_review';
            $row['evidence'] = array( 'pending_proposals' => $row['local_enrichment']['proposals'] );
        }
        return $row;
    }

    /** Complete unresolved findings from the same immutable report, including source failures. */
    public static function stream_blockers( $report ) {
        if ( ! self::has_rows( $report ) ) {
            return false;
        }
        $meta = array( 'schema' => 'taxocommerce_auditor_blockers_v1', 'source_run_id' => $report['source_run_id'] ?? '', 'completed_gmt' => $report['completed_gmt'] ?? '', 'filters' => $report['filters'] ?? array(), 'processed' => absint( $report['processed'] ?? 0 ), 'external_api_called' => false );
        $scanned = 0;
        $included = 0;
        $complete = true;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
        echo substr( self::encode( $meta ), 0, -1 ) . ',"findings":[';
        try {
            foreach ( self::report_rows( $report ) as $row ) {
                ++$scanned;
                $kind = self::disposition( $row );
                $pending = 'unavailable' === $kind ? $row : self::review_row( $row );
                if ( null === $pending ) {
                    continue;
                }
                $pending['disposition'] = $kind;
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
                echo ( $included ? ',' : '' ) . self::encode( $pending );
                ++$included;
            }
        } catch ( \Throwable $exception ) {
            $complete = false;
        }
        $complete = $complete && $scanned === absint( $report['finding_count'] ?? 0 );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON attachment, not HTML.
        echo '],"included":' . self::encode( $included ) . ',"findings_scanned":' . self::encode( $scanned ) . ',"export_complete":' . ( $complete ? 'true' : 'false' ) . '}';
        return true;
    }

    /** A complete group export streams all matching rows and reports coverage. */
    public static function stream_group( $report, $code, $pending = false ) {
        $group_count = 0;
        $included = 0;
        $complete = self::has_rows( $report );
        $meta = array( 'schema' => 'taxocommerce_auditor_group_v1', 'source_run_id' => $report['source_run_id'] ?? '', 'completed_gmt' => $report['completed_gmt'] ?? '', 'filters' => $report['filters'] ?? array(), 'rule' => $code, 'pending_only' => $pending, 'external_api_called' => false );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response, not HTML.
        echo substr( self::encode( $meta ), 0, -1 ) . ',"findings":[';
        try {
            foreach ( self::report_rows( $report ) as $row ) {
                if ( $code !== ( $row['code'] ?? '' ) ) {
                    continue;
                }
                ++$group_count;
                $row = $pending ? self::review_row( $row ) : $row;
                if ( null === $row ) {
                    continue;
                }
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response, not HTML.
                echo ( $included ? ',' : '' ) . self::encode( $row );
                ++$included;
            }
        } catch ( \Throwable $exception ) {
            $complete = false;
        }
        $complete = $complete && isset( $report['rule_counts'][ $code ] ) && $group_count === absint( $report['rule_counts'][ $code ] );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON response, not HTML.
        echo '],"included":' . self::encode( $included ) . ',"group_findings_scanned":' . self::encode( $group_count ) . ',"export_complete":' . ( $complete ? 'true' : 'false' ) . '}';
    }

    /** Pending product windows, bounded by the existing import contract. */
    public static function pending_window( $report, $code, $offset = 0 ) {
        $ids = array();
        $findings = array();
        $seen = array();
        $more = false;
        try {
            foreach ( self::report_rows( $report ) as $row ) {
                if ( ( 'all' !== $code && $code !== ( $row['code'] ?? '' ) ) || 'product' !== ( $row['entity_type'] ?? '' ) || null === ( $row = self::review_row( $row ) ) ) {
                    continue;
                }
                $id = absint( $row['entity_id'] ?? 0 );
                if ( ! $id ) {
                    continue;
                }
                if ( ! isset( $seen[ $id ] ) ) {
                    $seen[ $id ] = true;
                    if ( count( $seen ) <= $offset ) {
                        continue;
                    }
                    if ( count( $ids ) >= 50 ) {
                        $more = true;
                        continue;
                    }
                    $ids[ $id ] = $id;
                }
                if ( isset( $ids[ $id ] ) ) {
                    $findings[] = $row;
                }
            }
        } catch ( \Throwable $exception ) {
            return array( 'ids' => array(), 'findings' => array(), 'more' => false, 'sample_only' => true );
        }
        return array( 'ids' => array_values( $ids ), 'findings' => $findings, 'more' => $more, 'sample_only' => ! self::has_rows( $report ) );
    }

    private static function stream_rows( $report ) {
        $first = true;
        $count = 0;
        $complete = true;
        echo '[';
        $rows = 'audit_improve' === ( $report['source_workflow'] ?? '' )
            ? Runner::combined_rows( $report['source_run_id'], $report['processed'] ?? 0 )
            : self::rows( (string) ( $report['full_findings_file'] ?? '' ) );
        try {
            foreach ( $rows as $row ) {
                if ( 'scope_stopped' === ( $report['audit_status'] ?? '' ) && $count >= absint( $report['finding_count'] ?? 0 ) ) {
                    break;
                }
                if ( ! $first ) {
                    echo ',';
                }
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
                echo "\n" . self::encode( $row );
                $first = false;
                ++$count;
            }
        } catch ( \Throwable $exception ) {
            $complete = false;
        }
        if ( ! $first ) {
            echo "\n";
        }
        echo ']';
        return $complete && $count === absint( $report['finding_count'] ?? 0 );
    }

    /**
     * Group the saved findings by rule. Counts refer to the whole run; examples
     * are explicitly bounded and never imply identical fixes for every entity.
     */
    public static function proposal_groups( $report ) {
        $groups = array();
        foreach ( (array) ( $report['rule_counts'] ?? array() ) as $code => $count ) {
            $groups[ $code ] = array( 'code' => (string) $code, 'finding_count' => absint( $count ), 'sample_count' => 0, 'examples' => array() );
        }
        foreach ( (array) ( $report['findings_sample'] ?? array() ) as $row ) {
            $code = (string) ( $row['code'] ?? '' );
            if ( '' === $code ) {
                continue;
            }
            if ( ! isset( $groups[ $code ] ) ) {
                $groups[ $code ] = array( 'code' => $code, 'finding_count' => null, 'sample_count' => 0, 'examples' => array() );
            }
            ++$groups[ $code ]['sample_count'];
            if ( count( $groups[ $code ]['examples'] ) < 3 ) {
                $groups[ $code ]['examples'][] = $row;
            }
        }
        uasort( $groups, static function ( $a, $b ) {
            $a_priority = (string) ( $a['examples'][0]['priority'] ?? 'P9' );
            $b_priority = (string) ( $b['examples'][0]['priority'] ?? 'P9' );
            return strcmp( $a_priority, $b_priority ) ?: ( ( $b['finding_count'] ?? 0 ) <=> ( $a['finding_count'] ?? 0 ) ) ?: strcmp( $a['code'], $b['code'] );
        } );
        return array_values( $groups );
    }

    /** Review classification of the bounded UI sample, never a whole-run count. */
    public static function local_review( $report ) {
        $rows = (array) ( $report['findings_sample'] ?? array() );
        $eligible = 0;
        $pending = 0;
        $unavailable = 0;
        $legacy = 0;
        foreach ( $rows as $row ) {
            $local = $row['local_enrichment'] ?? array();
            if ( ! $local ) {
                continue;
            }
            if ( 'exact_local_v1' !== ( $local['approval_policy'] ?? '' ) ) {
                ++$legacy;
                continue;
            }
            if ( 'source_unavailable' === ( $local['state'] ?? '' ) ) {
                ++$unavailable;
                continue;
            }
            foreach ( (array) ( $local['proposals'] ?? array() ) as $proposal ) {
                if ( 'local_available' === ( $local['state'] ?? '' ) && true === ( $proposal['approval_eligible'] ?? false ) ) {
                    ++$eligible;
                } else {
                    ++$pending;
                }
            }
        }
        return array( 'policy' => 'exact_local_v1', 'sample_only' => true, 'sample_findings' => count( $rows ),
            'total_findings' => absint( $report['finding_count'] ?? 0 ), 'eligible_candidates_in_sample' => $eligible,
            'review_candidates_in_sample' => $pending, 'unavailable_findings_in_sample' => $unavailable, 'legacy_findings_in_sample' => $legacy );
    }

    /** Export saved view data without rerunning the audit or loading the full queue into RAM. */
    public static function view_data( $scope, $view, $report, $extra = array() ) {
        $data = array(
            'schema' => 'taxocommerce_auditor_view_v1', 'scope' => $scope, 'view' => $view,
            'audit_version' => $report['version'] ?? null, 'completed_gmt' => $report['completed_gmt'] ?? null,
            'processed' => $report['processed'] ?? null, 'filters' => $report['filters'] ?? array(),
            'run_mode' => $report['run_mode'] ?? null, 'finding_count' => $report['finding_count'] ?? null,
            'source_workflow' => $report['source_workflow'] ?? 'read_only', 'source_run_id' => $report['source_run_id'] ?? null,
            'inspection_scope' => $report['inspection_scope'] ?? null, 'audit_unavailable' => $report['audit_unavailable'] ?? 0,
            'global_duplicate_checks' => $report['global_duplicate_checks'] ?? null,
            'peer_comparison_policy' => $report['peer_comparison_policy'] ?? null,
        );
        switch ( $view ) {
            case 'summary':
                foreach ( array( 'inventory', 'severity_counts', 'rule_counts', 'priority_counts', 'scope_kpis', 'notes' ) as $key ) {
                    $data[ $key ] = $report[ $key ] ?? null;
                }
                break;
            case 'quality':
                $data['quality'] = $report['quality'] ?? null;
                $data['sample_only'] = true;
                break;
            case 'plan':
            case 'findings':
                foreach ( array( 'rule_counts', 'priority_counts', 'status_counts', 'action_class_counts' ) as $key ) {
                    $data[ $key ] = $report[ $key ] ?? array();
                }
                break;
            case 'context':
                $data['decision_context'] = $report['decision_context'] ?? null;
                $data['editorial_comparison'] = $report['editorial_comparison'] ?? null;
                $data['source_model'] = $report['source_model'] ?? null;
                break;
            case 'history':
                $data['history'] = $extra;
                break;
            case 'balance':
                $data['category_rebalance'] = $report['category_rebalance'] ?? null;
                break;
            case 'ai':
                $data['recommendations'] = $extra;
                $data['source_sample'] = $report['findings_sample'] ?? array();
                $data['sample_only'] = true;
                $data['external_api_called'] = false;
                break;
            default:
                $data['source_sample'] = $report['findings_sample'] ?? array();
                $data['sample_only'] = true;
                $data['extension_payload_available'] = false;
                break;
        }
        if ( 'products' === $scope && in_array( $view, array( 'summary', 'plan', 'findings' ), true ) ) {
            $data['proposal_groups'] = self::proposal_groups( $report );
            $data['local_review'] = self::local_review( $report );
            $data['review_groups'] = self::review_groups( $report );
        }
        return $data;
    }

    public static function stream_view( $scope, $view, $report, $extra = array() ) {
        $data = self::view_data( $scope, $view, $report, $extra );
        if ( ! in_array( $view, array( 'plan', 'findings' ), true ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/json response.
            echo self::encode( $data );
            return;
        }
        $key = 'plan' === $view ? 'priority_queue' : 'findings';
        $data['sample_only'] = ! self::has_rows( $report );
        if ( $data['sample_only'] ) {
            $data[ $key ] = $report['findings_sample'] ?? array();
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/json response.
            echo self::encode( $data );
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Stream JSON without loading all findings into memory.
        echo rtrim( substr( self::encode( $data ), 0, -1 ) ) . ",\n" . self::encode( $key ) . ': ';
        $complete = self::stream_rows( $report );
        echo ',"export_complete":' . ( $complete ? 'true' : 'false' ) . "\n}\n";
    }

    public static function stream_report( $scope, $report ) {
        $report = is_array( $report ) ? $report : array();
        if ( ! self::has_rows( $report ) ) {
            return false;
        }

        $finding_count = absint( $report['finding_count'] ?? 0 );
        $severity = (array) ( $report['severity_counts'] ?? array() );
        $priority = (array) ( $report['priority_counts'] ?? array() );
        $actions = (array) ( $report['action_class_counts'] ?? array() );
        $statuses = (array) ( $report['status_counts'] ?? array() );
        $sample_count = count( (array) ( $report['findings_sample'] ?? array() ) );
        $entities = absint( $report['entities_to_review'] ?? 0 );

        $priority_summary = array(
            'tasks'                     => $finding_count,
            'ready_now'                 => absint( $report['ready_now_count'] ?? 0 ),
            'needs_source_verification' => absint( $statuses['NEEDS_SOURCE_VERIFICATION'] ?? 0 ),
            'waiting_for_enrichment'    => absint( $statuses['WAITING_FOR_ENRICHMENT'] ?? 0 ),
            'migration_pending'         => absint( $statuses['MIGRATION_PENDING'] ?? 0 ),
            'review_required'           => absint( $statuses['REVIEW_REQUIRED'] ?? 0 ),
            'informational'             => absint( $statuses['NO_ACTION'] ?? 0 ),
            'by_priority'               => $priority,
            'by_action_class'           => $actions,
        );

        $meta = array(
            'schema' => array(
                'name'    => 'taxocommerce_auditor_scope',
                'version' => 3,
            ),
            'auditor_version' => Plugin::VERSION,
            'generated_at'     => (string) ( $report['completed_local'] ?? current_time( 'mysql' ) ),
            'generated_at_gmt' => (string) ( $report['completed_gmt'] ?? current_time( 'mysql', true ) ),
            'execution_seconds'=> absint( $report['duration_seconds'] ?? 0 ),
            'mode'             => (string) ( $report['run_mode'] ?? 'filtered' ),
            'audit_scope'      => sanitize_key( (string) $scope ),
            'audit_status'     => $report['audit_status'] ?? 'scope_completed',
            'scope_complete'   => 'scope_stopped' !== ( $report['audit_status'] ?? '' ),
            'source_workflow'  => $report['source_workflow'] ?? 'read_only',
            'source_run_id'    => $report['source_run_id'] ?? null,
            'inspection_scope' => $report['inspection_scope'] ?? null,
            'audit_unavailable' => $report['audit_unavailable'] ?? 0,
            'global_duplicate_checks' => $report['global_duplicate_checks'] ?? null,
            'filters'          => (array) ( $report['filters'] ?? array() ),
            'processed'        => absint( $report['processed'] ?? 0 ),
            'expected'         => $report['expected'] ?? null,
            'review_ids'       => array_values( (array) ( $report['review_ids'] ?? array() ) ),
            'review_ids_sampled' => 'products' === $scope && count( (array) ( $report['review_ids'] ?? array() ) ) < absint( $report['processed'] ?? 0 ),
            'external_api_called' => false,
            'summary'          => array(
                'findings'          => $finding_count,
                'critical'          => absint( $severity['critical'] ?? 0 ),
                'high'              => absint( $severity['high'] ?? 0 ),
                'medium'            => absint( $severity['medium'] ?? 0 ),
                'low'               => absint( $severity['low'] ?? 0 ),
                'info'              => absint( $severity['info'] ?? 0 ),
                'non_informational' => max( 0, $finding_count - absint( $severity['info'] ?? 0 ) ),
                'entities_to_review'=> $entities,
                'findings_included' => $finding_count,
                'findings_total'    => $finding_count,
                'findings_sampled'  => false,
            ),
            'inventory'         => (array) ( $report['inventory'] ?? array() ),
            'rule_counts'       => (array) ( $report['rule_counts'] ?? array() ),
            'priority_queue_version' => 3,
            'priority_summary'  => $priority_summary,
            'priority_queue_meta' => array(
                'canonical'               => true,
                'sampled'                 => false,
                'total_count'             => $finding_count,
                'included_count'          => $finding_count,
                'truncated'               => false,
                'source_findings_total'   => $finding_count,
                'source_findings_collected'=> $finding_count,
                'ui' => array(
                    'sampled'        => $finding_count > $sample_count,
                    'total_count'    => $finding_count,
                    'included_count' => $sample_count,
                    'truncated'      => $finding_count > $sample_count,
                ),
                'json_export_complete' => 'audit_improve' === ( $report['source_workflow'] ?? '' ) ? null : true,
            ),
        );

        echo "{\n";
        $first = true;
        foreach ( $meta as $key => $value ) {
            if ( ! $first ) {
                echo ",\n";
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
            echo self::encode( (string) $key ) . ': ' . self::encode( $value );
            $first = false;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
        echo ",\n" . self::encode( 'priority_queue' ) . ': ';
        $queue_complete = self::stream_rows( $report );

        $extras = array(
            'quality'              => (array) ( $report['quality'] ?? array() ),
            'peer_comparison_policy' => $report['peer_comparison_policy'] ?? null,
            'category_rebalance'   => $report['category_rebalance'] ?? null,
            'editorial_comparison' => $report['editorial_comparison'] ?? null,
            'decision_context'     => $report['decision_context'] ?? null,
            'scope_kpis'           => (array) ( $report['scope_kpis'] ?? array() ),
            'findings_meta'        => array(
                'sampled'          => false,
                'total_count'      => $finding_count,
                'included_count'   => $finding_count,
                'truncated'        => false,
                'ui_sample_count'  => $sample_count,
                'rule_counts'      => (array) ( $report['rule_counts'] ?? array() ),
            ),
        );
        if ( 'products' === $scope && 'scope_stopped' !== ( $report['audit_status'] ?? '' ) ) {
            $extras['proposal_groups'] = self::proposal_groups( $report );
            $extras['local_review'] = self::local_review( $report );
            $extras['review_groups'] = self::review_groups( $report );
        }
        foreach ( $extras as $key => $value ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-encoded application/json stream; HTML escaping invalidates JSON syntax.
            echo ",\n" . self::encode( (string) $key ) . ': ' . self::encode( $value );
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
        echo ",\n" . self::encode( 'findings' ) . ': ';
        $findings_complete = self::stream_rows( $report );
        echo ',"export_complete":' . ( $queue_complete && $findings_complete ? 'true' : 'false' );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
        echo ",\n" . self::encode( 'notes' ) . ': ' . self::encode( (array) ( $report['notes'] ?? array() ) );
        echo "\n}\n";
        return true;
    }
}
