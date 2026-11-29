<?php
/**
 * Bing Webmaster adapter for Analista.
 *
 * Bing is a secondary source: it complements Google Search Console with
 * Bing traffic, query/page visibility and crawl/index health. It does not
 * submit URLs itself. The optional IndexNow queue is configured in Insights Connections.
 */

defined('ABSPATH') || exit;

if (!defined('SEO_ANALISTA_BING_OPTION')) {
    define('SEO_ANALISTA_BING_OPTION', 'seo_analista_bing_settings');
}

if (!function_exists('seo_analista_bing_get_settings')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_get_settings() {
        // The current Connections option is authoritative, including an
        // intentional disable or cleared key. No second legacy setting.
        return is_callable(array('TaxoCommerce_Google_Bing_Connections', 'bing_settings'))
            ? TaxoCommerce_Google_Bing_Connections::bing_settings()
            : array('enabled'=>false, 'site_url'=>'', 'api_key'=>'');
    }
}

if (!function_exists('seo_analista_bing_api_key')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Historical public helper delegates to Insights.
    function seo_analista_bing_api_key() {
        return is_callable(array('TaxoCommerce_Google_Bing_Connections', 'bing_api_key_value'))
            ? TaxoCommerce_Google_Bing_Connections::bing_api_key_value()
            : '';
    }
}

if (!function_exists('seo_analista_bing_parse_date')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_parse_date($value) {
        $value = trim((string) $value);
        if ($value === '') return '';
        if (preg_match('#/Date\\((\\d+)(?:[+-]\\d+)?\\)/#', $value, $m)) {
            $seconds = (int) floor(((float) $m[1]) / 1000);
            return gmdate('Y-m-d', $seconds);
        }
        $timestamp = strtotime($value);
        return $timestamp ? gmdate('Y-m-d', $timestamp) : '';
    }
}

if (!function_exists('seo_analista_bing_request')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_request($method, array $params = array(), $ttl = 900) {
        if (!is_callable(array('TaxoCommerce_Google_Bing_Connections', 'bing_report_rows'))) {
            return new WP_Error('bing_not_configured', 'La conexión de Bing no está disponible en Insights.');
        }
        // Keep the historical callable signature, but never let a caller
        // substitute another site or key for the administrator's connection.
        $settings = seo_analista_bing_get_settings();
        if (isset($params['apikey']) || (isset($params['siteUrl']) && (string) $params['siteUrl'] !== (string) $settings['site_url'])) {
            return new WP_Error('bing_connection_mismatch', 'Utiliza la conexión de Bing configurada en Insights.');
        }
        return TaxoCommerce_Google_Bing_Connections::bing_report_rows($method, false, $ttl);
    }
}

if (!function_exists('seo_analista_bing_rows_in_period')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_rows_in_period(array $rows, $days) {
        $days = max(1, absint($days));
        $cutoff = gmdate('Y-m-d', time() - (($days - 1) * DAY_IN_SECONDS));
        $today = gmdate('Y-m-d');
        $out = array();
        foreach ($rows as $row) {
            $row = (array) $row;
            $date = seo_analista_bing_parse_date($row['Date'] ?? '');
            if ($date === '' || $date < $cutoff || $date > $today) continue;
            $row['_date'] = $date;
            $out[] = $row;
        }
        usort($out, static function($a, $b) {
            return strcmp((string) ($a['_date'] ?? ''), (string) ($b['_date'] ?? ''));
        });
        return $out;
    }
}

if (!function_exists('seo_analista_bing_aggregate_stats')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_aggregate_stats(array $rows, $key_name, $limit = 50) {
        $groups = array();
        $key_names = is_array($key_name) ? $key_name : array($key_name);
        foreach ($rows as $row) {
            $key = '';
            foreach ($key_names as $candidate_key) {
                $candidate_key = (string) $candidate_key;
                if ($candidate_key !== '' && isset($row[$candidate_key]) && trim((string) $row[$candidate_key]) !== '') {
                    $key = trim((string) $row[$candidate_key]);
                    break;
                }
            }
            if ($key === '') continue;
            if (!isset($groups[$key])) {
                $groups[$key] = array(
                    'value' => $key,
                    'clicks' => 0.0,
                    'impressions' => 0.0,
                    'weighted_position' => 0.0,
                    'position_weight' => 0.0,
                    'latest_date' => '',
                );
            }
            $clicks = (float) ($row['Clicks'] ?? 0);
            $impressions = (float) ($row['Impressions'] ?? 0);
            $position = (float) ($row['AvgImpressionPosition'] ?? 0);
            $groups[$key]['clicks'] += $clicks;
            $groups[$key]['impressions'] += $impressions;
            if ($position > 0 && $impressions > 0) {
                $groups[$key]['weighted_position'] += $position * $impressions;
                $groups[$key]['position_weight'] += $impressions;
            }
            $date = (string) ($row['_date'] ?? seo_analista_bing_parse_date($row['Date'] ?? ''));
            if ($date > $groups[$key]['latest_date']) $groups[$key]['latest_date'] = $date;
        }

        $out = array();
        foreach ($groups as $group) {
            $impressions = (float) $group['impressions'];
            $out[] = array(
                'value' => (string) $group['value'],
                'clicks' => (float) $group['clicks'],
                'impressions' => $impressions,
                'ctr' => $impressions > 0 ? ((float) $group['clicks'] / $impressions) : 0.0,
                'position' => $group['position_weight'] > 0 ? ($group['weighted_position'] / $group['position_weight']) : 0.0,
                'latest_date' => (string) $group['latest_date'],
            );
        }
        usort($out, static function($a, $b) {
            $cmp = (float) ($b['impressions'] ?? 0) <=> (float) ($a['impressions'] ?? 0);
            if ($cmp !== 0) return $cmp;
            return (float) ($b['clicks'] ?? 0) <=> (float) ($a['clicks'] ?? 0);
        });
        return array_slice($out, 0, max(5, min(200, absint($limit))));
    }
}

if (!function_exists('seo_analista_bing_snapshot')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_snapshot($days = 28, $limit = 50) {
        $days = function_exists('seo_analista_days') ? seo_analista_days($days) : max(1, absint($days));
        $settings = seo_analista_bing_get_settings();
        $base = array(
            'available' => false,
            'connected' => false,
            'configured' => seo_analista_bing_api_key() !== '',
            'enabled' => !empty($settings['enabled']),
            'days' => $days,
            'period' => array('start'=>gmdate('Y-m-d', time() - (($days - 1) * DAY_IN_SECONDS)), 'end'=>gmdate('Y-m-d')),
            'latest_date' => '',
            'traffic' => array('clicks'=>null,'impressions'=>null,'ctr'=>null),
            'crawl' => array('crawled_pages'=>null,'code2xx'=>null,'code4xx'=>null,'code5xx'=>null,'blocked_robots'=>null,'crawl_errors'=>null,'in_index'=>null,'in_links'=>null),
            'top_queries' => array(),
            'top_pages' => array(),
            'errors' => array(),
        );
        $capture = static function(array $snapshot) {
            if (class_exists('TaxoCommerce_Insights_Data_Quality', false)) {
                TaxoCommerce_Insights_Data_Quality::record_bing($snapshot);
            }
            return $snapshot;
        };
        if (empty($base['enabled']) || empty($base['configured'])) return $capture($base);

        $traffic_raw = seo_analista_bing_request('GetRankAndTrafficStats', array(), 15 * MINUTE_IN_SECONDS);
        $crawl_raw = seo_analista_bing_request('GetCrawlStats', array(), 15 * MINUTE_IN_SECONDS);
        $queries_raw = seo_analista_bing_request('GetQueryStats', array(), 30 * MINUTE_IN_SECONDS);
        $pages_raw = seo_analista_bing_request('GetPageStats', array(), 30 * MINUTE_IN_SECONDS);

        $results = array('traffic'=>$traffic_raw,'crawl'=>$crawl_raw,'queries'=>$queries_raw,'pages'=>$pages_raw);
        foreach ($results as $name => $result) {
            if (is_wp_error($result)) $base['errors'][$name] = $result->get_error_message();
        }
        if (count($base['errors']) === count($results)) return $capture($base);
        $base['connected'] = true;

        $traffic = is_wp_error($traffic_raw) ? array() : seo_analista_bing_rows_in_period((array) $traffic_raw, $days);
        if ($traffic) {
            $base['traffic']['clicks'] = 0.0;
            $base['traffic']['impressions'] = 0.0;
        }
        foreach ($traffic as $row) {
            $base['traffic']['clicks'] += (float) ($row['Clicks'] ?? 0);
            $base['traffic']['impressions'] += (float) ($row['Impressions'] ?? 0);
            if (($row['_date'] ?? '') > $base['latest_date']) $base['latest_date'] = (string) $row['_date'];
        }
        if ($base['traffic']['impressions'] > 0) {
            $base['traffic']['ctr'] = $base['traffic']['clicks'] / $base['traffic']['impressions'];
        }

        $crawl = is_wp_error($crawl_raw) ? array() : seo_analista_bing_rows_in_period((array) $crawl_raw, $days);
        $latest_crawl = array();
        if ($crawl) {
            $base['crawl'] = array_fill_keys(array_keys($base['crawl']), 0);
        }
        foreach ($crawl as $row) {
            $base['crawl']['crawled_pages'] += (int) ($row['CrawledPages'] ?? 0);
            $base['crawl']['code2xx'] += (int) ($row['Code2xx'] ?? 0);
            $base['crawl']['code4xx'] += (int) ($row['Code4xx'] ?? 0);
            $base['crawl']['code5xx'] += (int) ($row['Code5xx'] ?? 0);
            $base['crawl']['blocked_robots'] += (int) ($row['BlockedByRobotsTxt'] ?? 0);
            $base['crawl']['crawl_errors'] += (int) ($row['CrawlErrors'] ?? 0);
            $latest_crawl = $row;
            if (($row['_date'] ?? '') > $base['latest_date']) $base['latest_date'] = (string) $row['_date'];
        }
        if ($latest_crawl) {
            $base['crawl']['in_index'] = (int) ($latest_crawl['InIndex'] ?? 0);
            $base['crawl']['in_links'] = (int) ($latest_crawl['InLinks'] ?? 0);
        }

        $queries = is_wp_error($queries_raw) ? array() : seo_analista_bing_rows_in_period((array) $queries_raw, $days);
        $pages = is_wp_error($pages_raw) ? array() : seo_analista_bing_rows_in_period((array) $pages_raw, $days);
        $base['top_queries'] = seo_analista_bing_aggregate_stats($queries, 'Query', $limit);
        $base['top_pages'] = seo_analista_bing_aggregate_stats($pages, array('Url','URL','Page','PageUrl','Query'), $limit);

        foreach ($base['top_queries'] as &$row) $row['query'] = $row['value'];
        unset($row);
        foreach ($base['top_pages'] as &$row) $row['url'] = esc_url_raw($row['value']);
        unset($row);

        $base['available'] = !empty($traffic) || !empty($crawl) || !empty($base['top_queries']) || !empty($base['top_pages']);
        return $capture($base);
    }
}

if (!function_exists('seo_analista_bing_source_health')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_source_health($days = 28) {
        $snapshot = seo_analista_bing_snapshot($days, 20);
        if (empty($snapshot['enabled'])) {
            return array('label'=>'Bing Webmaster','state'=>'pending','connected'=>false,'detail'=>'Fuente desactivada.');
        }
        if (empty($snapshot['configured'])) {
            return array('label'=>'Bing Webmaster','state'=>'pending','connected'=>false,'detail'=>'Falta configurar Bing en Conexiones de Insights.');
        }
        if (empty($snapshot['connected'])) {
            return array('label'=>'Bing Webmaster','state'=>'partial','connected'=>false,'detail'=>'No se pudo conectar con Bing Webmaster.');
        }
        $crawl = (array) ($snapshot['crawl'] ?? array());
        $detail = isset($crawl['in_index'], $crawl['crawled_pages'])
            ? number_format_i18n((int) $crawl['in_index']) . ' URLs en indice Bing; ' . number_format_i18n((int) $crawl['crawled_pages']) . ' rastreadas en el periodo.'
            : __('Datos de rastreo de Bing no disponibles.', 'taxocommerce-google-bing');
        if (!empty($snapshot['errors'])) $detail .= ' Bloques no recibidos: ' . implode(', ', array_keys($snapshot['errors'])) . '.';
        if (empty($snapshot['available'])) $detail .= ' Sin filas utilizables en el periodo seleccionado.';
        return array(
            'label' => 'Bing Webmaster',
            'state' => !empty($snapshot['errors']) || empty($snapshot['available']) ? 'partial' : 'ok',
            'connected' => true,
            'detail' => $detail,
        );
    }
}

if (!function_exists('seo_analista_bing_google_query_compare')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy callable name is used by existing modules; changing it requires a coordinated migration.
    function seo_analista_bing_google_query_compare(array $google_rows, array $bing_rows, $limit = 30) {
        $map = array();
        foreach ($google_rows as $row) {
            $query = trim((string) ($row['query_text'] ?? $row['query'] ?? ''));
            if ($query === '') continue;
            $key = function_exists('seo_analista_normalize_text') ? seo_analista_normalize_text($query) : strtolower($query);
            if ($key === '') continue;
            $map[$key] = array(
                'query' => $query,
                'google_impressions' => (float) ($row['impressions'] ?? 0),
                'google_clicks' => (float) ($row['clicks'] ?? 0),
                'google_position' => (float) ($row['position'] ?? 0),
                'bing_impressions' => 0.0,
                'bing_clicks' => 0.0,
                'bing_position' => 0.0,
            );
        }
        foreach ($bing_rows as $row) {
            $query = trim((string) ($row['query'] ?? $row['value'] ?? ''));
            if ($query === '') continue;
            $key = function_exists('seo_analista_normalize_text') ? seo_analista_normalize_text($query) : strtolower($query);
            if ($key === '') continue;
            if (!isset($map[$key])) {
                $map[$key] = array(
                    'query'=>$query,'google_impressions'=>0.0,'google_clicks'=>0.0,'google_position'=>0.0,
                    'bing_impressions'=>0.0,'bing_clicks'=>0.0,'bing_position'=>0.0,
                );
            }
            $map[$key]['bing_impressions'] = (float) ($row['impressions'] ?? 0);
            $map[$key]['bing_clicks'] = (float) ($row['clicks'] ?? 0);
            $map[$key]['bing_position'] = (float) ($row['position'] ?? 0);
        }
        $out = array_values($map);
        foreach ($out as &$row) {
            $g = (float) $row['google_impressions'];
            $b = (float) $row['bing_impressions'];
            $row['state'] = $g > 0 && $b > 0 ? 'ambos' : ($b > 0 ? 'solo_bing' : 'solo_google');
            $row['combined_impressions'] = $g + $b;
        }
        unset($row);
        usort($out, static function($a, $b) {
            return (float) ($b['combined_impressions'] ?? 0) <=> (float) ($a['combined_impressions'] ?? 0);
        });
        return array_slice($out, 0, max(5, min(100, absint($limit))));
    }
}

if (!function_exists('seo_analista_bing_save_settings_handler')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Keep old POST routes safe for previously opened forms.
    function seo_analista_bing_save_settings_handler() {
        if (!current_user_can('manage_options')) wp_die(esc_html__('No tienes permisos para configurar Bing.', 'taxocommerce-google-bing'));
        check_admin_referer('seo_analista_save_bing_settings', 'seo_analista_bing_nonce');
        // Never update a second option or overwrite the current connection
        // from an obsolete form. The administrator edits it in Connections.
        wp_safe_redirect(admin_url('admin.php?page=taxocommerce-google-bing&tgb_tab=connections'));
        exit;
    }
}

if (!function_exists('seo_analista_render_bing_settings_form')) {
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Historical presentation hook.
    function seo_analista_render_bing_settings_form() {
        if (!current_user_can('manage_options')) return;
        echo '<details class="seo-analista-sources"><summary><strong>' . esc_html__('Bing Webmaster', 'taxocommerce-google-bing') . '</strong></summary>';
        echo '<p>' . esc_html__('Analista utiliza la misma conexión Bing que el informe individual. La activación, el sitio y la API key se gestionan únicamente en Conexiones.', 'taxocommerce-google-bing') . '</p>';
        echo '<p><a class="button" href="' . esc_url(admin_url('admin.php?page=taxocommerce-google-bing&tgb_tab=connections')) . '">' . esc_html__('Configurar Bing en Conexiones', 'taxocommerce-google-bing') . '</a></p></details>';
    }
}
