<?php
/**
 * Read-only compatibility adapter for the historical process monitor.
 *
 * @package SEOSystem
 * @subpackage Ojeador
 * @since 0.6.0
 */

defined('ABSPATH') || exit;

final class SEO_Ojeador_Process {
    public static function init() {
        add_filter('seo_processes_monitor_items', array(__CLASS__, 'filter_monitor_items'));
    }

    public static function filter_monitor_items($items) {
        $run = SEO_Ojeador_DB::active_run();
        if (!$run) {
            $run = SEO_Ojeador_DB::latest_run();
        }
        $status = sanitize_key((string) ($run['status'] ?? 'stopped'));
        if (in_array($status, array('running','pending'), true)) {
            $state = function_exists('seo_processes_state') ? seo_processes_state('running', 'En ejecución', 'running') : array('tone'=>'running','label'=>'En ejecución');
        } elseif ($status === 'completed') {
            $state = function_exists('seo_processes_state') ? seo_processes_state('completed', 'Completado', 'completed') : array('tone'=>'completed','label'=>'Completado');
        } elseif ($status === 'failed') {
            $state = function_exists('seo_processes_state') ? seo_processes_state('error', 'Fallido', 'failed') : array('tone'=>'error','label'=>'Fallido');
        } else {
            $state = function_exists('seo_processes_state') ? seo_processes_state('stopped', 'Parado', 'stopped') : array('tone'=>'stopped','label'=>'Parado');
        }

        $processed = absint($run['processed_categories'] ?? 0);
        $total = absint($run['total_candidates'] ?? 0);
        $results = absint($run['results_seen'] ?? 0);
        $queries = absint($run['api_queries'] ?? 0);
        $errors = absint($run['errors_count'] ?? 0);
        $progress = $total > 0 ? min(100, round(($processed / $total) * 100, 1)) : null;

        $items[] = array(
            'id' => 'ojeador_market',
            'name' => 'Ojeador',
            'kind' => 'Google Shopping · mercado por categorías',
            'state' => $state,
            'speed' => 'automático por categorías',
            'response' => number_format_i18n($processed) . ' categorías consultadas',
            'load' => 'API Google Shopping',
            'activity' => !empty($run['heartbeat_at']) ? (string) $run['heartbeat_at'] : 'Sin actividad',
            'activity_age' => null,
            'progress' => $progress,
            'progress_text' => number_format_i18n($processed) . ($total ? ' / ' . number_format_i18n($total) : '') . ' categorías',
            'detail' => number_format_i18n($queries) . ' peticiones HTTP · ' . number_format_i18n($results) . ' resultados guardados · ' . number_format_i18n($errors) . ' errores.',
            'url' => add_query_arg(array('page'=>'seo-ojeador'), admin_url('admin.php')),
            'can_start' => false,
        );
        return $items;
    }
}
