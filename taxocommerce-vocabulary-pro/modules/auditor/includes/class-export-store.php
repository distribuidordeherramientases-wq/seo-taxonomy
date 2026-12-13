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

    private static function stream_rows( $file ) {
        $first = true;
        echo '[';
        foreach ( self::rows( $file ) as $row ) {
            if ( ! $first ) {
                echo ',';
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
            echo "\n" . self::encode( $row );
            $first = false;
        }
        if ( ! $first ) {
            echo "\n";
        }
        echo ']';
    }

    /** Export saved view data without rerunning the audit or loading the full queue into RAM. */
    public static function view_data( $scope, $view, $report, $extra = array() ) {
        $data = array(
            'schema' => 'taxocommerce_auditor_view_v1', 'scope' => $scope, 'view' => $view,
            'audit_version' => $report['version'] ?? null, 'completed_gmt' => $report['completed_gmt'] ?? null,
            'processed' => $report['processed'] ?? null, 'filters' => $report['filters'] ?? array(),
            'run_mode' => $report['run_mode'] ?? null, 'finding_count' => $report['finding_count'] ?? null,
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
        return $data;
    }

    public static function stream_view( $scope, $view, $report, $extra = array() ) {
        $data = self::view_data( $scope, $view, $report, $extra );
        if ( ! in_array( $view, array( 'plan', 'findings' ), true ) ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/json response.
            echo self::encode( $data );
            return;
        }
        $file = (string) ( $report['full_findings_file'] ?? '' );
        $key = 'plan' === $view ? 'priority_queue' : 'findings';
        $data['sample_only'] = ! self::exists( $file );
        if ( $data['sample_only'] ) {
            $data[ $key ] = $report['findings_sample'] ?? array();
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- application/json response.
            echo self::encode( $data );
            return;
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Stream JSON without loading all findings into memory.
        echo rtrim( substr( self::encode( $data ), 0, -1 ) ) . ",\n" . self::encode( $key ) . ': ';
        self::stream_rows( $file );
        echo "\n}\n";
    }

    public static function stream_report( $scope, $report ) {
        $report = is_array( $report ) ? $report : array();
        $file = (string) ( $report['full_findings_file'] ?? '' );
        if ( ! self::exists( $file ) ) {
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
            'audit_status'     => 'scope_completed',
            'summary'          => array(
                'findings'          => $finding_count,
                'critical'          => absint( $severity['critical'] ?? 0 ),
                'high'              => absint( $severity['high'] ?? 0 ),
                'medium'            => absint( $severity['medium'] ?? 0 ),
                'low'               => absint( $severity['low'] ?? 0 ),
                'info'              => absint( $severity['info'] ?? 0 ),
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
                'json_export_complete' => true,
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
        self::stream_rows( $file );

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
        foreach ( $extras as $key => $value ) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pre-encoded application/json stream; HTML escaping invalidates JSON syntax.
            echo ",\n" . self::encode( (string) $key ) . ': ' . self::encode( $value );
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
        echo ",\n" . self::encode( 'findings' ) . ': ';
        self::stream_rows( $file );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON stream uses wp_json_encode under application/json; HTML escaping corrupts the payload.
        echo ",\n" . self::encode( 'notes' ) . ': ' . self::encode( (array) ( $report['notes'] ?? array() ) );
        echo "\n}\n";
        return true;
    }
}
