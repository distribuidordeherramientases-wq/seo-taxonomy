<?php

defined('ABSPATH') || exit;

/**
 * Memoria lingüística persistente del Intérprete.
 *
 * seo_vocabulary describe QUÉ existe en el catálogo.
 * seo_interprete_lexicon describe CÓMO puede expresarlo un cliente.
 * seo_interprete_lexicon_evidence conserva la procedencia que justificó cada
 * relación para que Lingüista pueda reentrenar sin inflar evidencias ni borrar
 * aprendizaje válido por defecto.
 */
final class TaxoCommerce_Dependiente_Original_Interprete_DB {
    const SCHEMA_VERSION = '0.4.0';
    const SCHEMA_OPTION  = 'seo_dependiente_interprete_schema_version';

    private static $rows_cache = null;
    private static $fuzzy_index = null;
    private static $exact_index = null;
    private static $action_index = null;
    private static $table_exists = null;
    private static $evidence_table_exists = null;
    private static $usage_columns_ready = null;

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'seo_interprete_lexicon';
    }

    public static function evidence_table() {
        global $wpdb;
        return $wpdb->prefix . 'seo_interprete_lexicon_evidence';
    }

    public static function table_exists() {
        global $wpdb;
        if (null !== self::$table_exists) {
            return self::$table_exists;
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        self::$table_exists = (string) $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))
        ) === $table;
        return self::$table_exists;
    }

    public static function evidence_table_exists() {
        global $wpdb;
        if (null !== self::$evidence_table_exists) {
            return self::$evidence_table_exists;
        }
        $table = esc_sql( self::evidence_table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        self::$evidence_table_exists = (string) $wpdb->get_var(
            $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))
        ) === $table;
        return self::$evidence_table_exists;
    }

    /**
     * Reconcilia las tablas. Nunca inicia una formación.
     */
    public static function install() {
        global $wpdb;

        $table = esc_sql( self::table() );
        $evidence = esc_sql( self::evidence_table() );
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            expression VARCHAR(191) NOT NULL,
            normalized_expression VARCHAR(191) NOT NULL,
            canonical_term VARCHAR(191) NOT NULL,
            target_search VARCHAR(255) NOT NULL,
            relation_type VARCHAR(40) NOT NULL DEFAULT 'synonym',
            semantic_group VARCHAR(100) NULL,
            vocabulary_id BIGINT UNSIGNED NULL,
            context_terms LONGTEXT NULL,
            context_required TINYINT(1) NOT NULL DEFAULT 0,
            confidence DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
            priority TINYINT UNSIGNED NOT NULL DEFAULT 5,
            language VARCHAR(10) NOT NULL DEFAULT 'es',
            source VARCHAR(80) NOT NULL DEFAULT 'interpreter',
            lesson_key VARCHAR(80) NOT NULL DEFAULT '',
            evidence_count INT UNSIGNED NOT NULL DEFAULT 1,
            usage_count INT UNSIGNED NOT NULL DEFAULT 0,
            contradiction_count INT UNSIGNED NOT NULL DEFAULT 0,
            last_used_at DATETIME NULL,
            validated TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY expression_target (normalized_expression, canonical_term, relation_type),
            KEY canonical_term (canonical_term),
            KEY vocabulary_id (vocabulary_id),
            KEY lesson_active (lesson_key, active),
            KEY language_active (language, active),
            KEY priority_active (priority, active),
            KEY evidence_active (evidence_count, active),
            KEY usage_active (usage_count, active)
        ) {$charset_collate};";

        $sql_evidence = "CREATE TABLE {$evidence} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            lexicon_id BIGINT UNSIGNED NOT NULL,
            source_type VARCHAR(50) NOT NULL,
            source_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            source_hash CHAR(64) NOT NULL DEFAULT '',
            lesson_key VARCHAR(80) NOT NULL DEFAULT '',
            confidence DECIMAL(5,4) NOT NULL DEFAULT 1.0000,
            context_terms LONGTEXT NULL,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            UNIQUE KEY lexicon_source (lexicon_id, source_type, source_id),
            KEY source_ref (source_type, source_id),
            KEY lesson_active (lesson_key, active),
            KEY lexicon_active (lexicon_id, active)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);
        dbDelta($sql_evidence);
        self::$table_exists = true;
        self::$evidence_table_exists = true;
        self::$usage_columns_ready = true;

        // Installation reconciles the schema only. Product language and synonyms
        // are learned later from this WordPress site's own catalogue.
        self::resolve_vocabulary_ids();
        update_option(self::SCHEMA_OPTION, self::SCHEMA_VERSION, false);
        self::clear_cache();
    }

    /**
     * Crea o actualiza una relación. Una repetición de formación no desactiva
     * una regla ya activa salvo que se indique force_active explícitamente.
     *
     * @return int ID del léxico o 0.
     */
    public static function upsert_row($row) {
        global $wpdb;

        if (!self::table_exists()) {
            return 0;
        }

        $expression = self::clean_text($row['expression'] ?? '');
        $normalized = self::normalize($expression);
        $canonical = self::clean_text($row['canonical_term'] ?? '');
        $target = self::clean_text($row['target_search'] ?? $canonical);
        $relation = sanitize_key((string) ($row['relation_type'] ?? 'synonym'));

        if ('' === $normalized || '' === $canonical || '' === $target || '' === $relation) {
            return 0;
        }

        $context_terms = self::normalize_terms((array) ($row['context_terms'] ?? array()));
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $existing = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE normalized_expression=%s AND canonical_term=%s AND relation_type=%s LIMIT 1",
            $table, $normalized,
            $canonical,
            $relation
        ), ARRAY_A);

        $active = array_key_exists('active', $row) ? (empty($row['active']) ? 0 : 1) : 1;
        $validated = array_key_exists('validated', $row) ? (empty($row['validated']) ? 0 : 1) : 0;
        $evidence_count = max(1, absint($row['evidence_count'] ?? 1));
        $confidence = min(1, max(0, (float) ($row['confidence'] ?? 1)));
        $priority = min(255, max(1, absint($row['priority'] ?? 5)));

        if (is_array($existing)) {
            $existing_context = json_decode((string) ($existing['context_terms'] ?? ''), true);
            $context_terms = array_values(array_unique(array_merge(
                is_array($existing_context) ? self::normalize_terms($existing_context) : array(),
                $context_terms
            )));
            if (empty($row['force_active']) && !empty($existing['active'])) {
                $active = 1;
            }
            if (!empty($existing['validated'])) {
                $validated = 1;
            }
            $evidence_count = max(absint($existing['evidence_count'] ?? 1), $evidence_count);
            $confidence = max((float) ($existing['confidence'] ?? 0), $confidence);
            $priority = min(absint($existing['priority'] ?? 255), $priority);
        }

        $data = array(
            'expression'            => $expression,
            'normalized_expression' => $normalized,
            'canonical_term'        => $canonical,
            'target_search'         => $target,
            'relation_type'         => $relation,
            'semantic_group'        => sanitize_key((string) ($row['semantic_group'] ?? ($existing['semantic_group'] ?? ''))),
            'vocabulary_id'         => !empty($row['vocabulary_id']) ? absint($row['vocabulary_id']) : (!empty($existing['vocabulary_id']) ? absint($existing['vocabulary_id']) : null),
            'context_terms'         => wp_json_encode($context_terms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'context_required'      => !empty($row['context_required']) || !empty($existing['context_required']) ? 1 : 0,
            'confidence'            => $confidence,
            'priority'              => $priority,
            'language'              => sanitize_key((string) ($row['language'] ?? ($existing['language'] ?? 'es'))) ?: 'es',
            'source'                => sanitize_key((string) ($row['source'] ?? ($existing['source'] ?? 'interpreter'))) ?: 'interpreter',
            'lesson_key'            => sanitize_key((string) ($row['lesson_key'] ?? ($existing['lesson_key'] ?? ''))),
            'evidence_count'        => $evidence_count,
            'validated'             => $validated,
            'active'                => $active,
        );

        if (is_array($existing) && !empty($existing['id'])) {
            $id = absint($existing['id']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $wpdb->update($table, $data, array('id' => $id));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $wpdb->insert($table, $data);
            $id = absint($wpdb->insert_id);
        }

        self::clear_cache();
        return $id;
    }

    public static function add_evidence($lexicon_id, $source_type, $source_id, $source_hash, $lesson_key, $confidence = 1.0, $context_terms = array()) {
        global $wpdb;

        $lexicon_id = absint($lexicon_id);
        $source_type = sanitize_key((string) $source_type);
        $source_id = absint($source_id);
        if (!$lexicon_id || '' === $source_type || !self::evidence_table_exists()) {
            return false;
        }

        $source_hash = preg_replace('/[^a-f0-9]/', '', strtolower((string) $source_hash));
        if (64 !== strlen($source_hash)) {
            $source_hash = hash('sha256', (string) $source_hash);
        }
        $context_terms = self::normalize_terms((array) $context_terms);
        $table = esc_sql( self::evidence_table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $existing_id = absint($wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i WHERE lexicon_id=%d AND source_type=%s AND source_id=%d LIMIT 1",
            $table, $lexicon_id,
            $source_type,
            $source_id
        )));

        $data = array(
            'lexicon_id'   => $lexicon_id,
            'source_type'  => $source_type,
            'source_id'    => $source_id,
            'source_hash'  => $source_hash,
            'lesson_key'   => sanitize_key((string) $lesson_key),
            'confidence'   => min(1, max(0, (float) $confidence)),
            'context_terms'=> wp_json_encode($context_terms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'active'       => 1,
        );

        if ($existing_id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $wpdb->update($table, $data, array('id' => $existing_id));
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $wpdb->insert($table, $data);
        }

        self::refresh_evidence_summary($lexicon_id);
        return true;
    }

    public static function refresh_evidence_summary($lexicon_id) {
        global $wpdb;
        $lexicon_id = absint($lexicon_id);
        if (!$lexicon_id || !self::evidence_table_exists() || !self::table_exists()) {
            return;
        }
        $evidence = esc_sql( self::evidence_table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $summary = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) evidence_count, MAX(confidence) max_confidence FROM %i WHERE lexicon_id=%d AND active=1",
            $evidence, $lexicon_id
        ), ARRAY_A);
        $count = max(1, absint($summary['evidence_count'] ?? 0));
        $evidence_confidence = min(1, max(0, (float) ($summary['max_confidence'] ?? 0)));
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $current_confidence = (float) $wpdb->get_var($wpdb->prepare(
            "SELECT confidence FROM %i WHERE id=%d",
            $table, $lexicon_id
        ));
        $confidence = max($current_confidence, $evidence_confidence > 0 ? $evidence_confidence : 0.5);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $wpdb->update(
            self::table(),
            array('evidence_count' => $count, 'confidence' => min(1, $confidence)),
            array('id' => $lexicon_id)
        );
        self::clear_cache();
    }

    /**
     * Refuerza de forma suave una relacion cuando el runtime V3 la usa de
     * manera coherente. El uso NO se mezcla con evidence_count: la evidencia
     * sigue significando fuentes independientes; usage_count mide experiencia
     * operativa. Si una misma expresion tiene varios destinos activos y no hay
     * contexto suficiente, la confianza baja y la relacion pasa a requerir
     * contexto en lugar de consolidarse por simple repeticion.
     */
    public static function reinforce_usage($row_ids, $normalized_query = '') {
        global $wpdb;

        $ids = array_values(array_unique(array_filter(array_map('absint', (array) $row_ids))));
        if (!$ids || !self::table_exists() || !self::usage_columns_ready()) {
            return 0;
        }
        $ids = array_slice($ids, 0, 20);
        $table = esc_sql( self::table() );
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN list contains only generated %d/%s placeholders and all identifiers/values are bound through $wpdb->prepare().
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $rows = (array) $wpdb->get_results(
            $wpdb->prepare(
                "SELECT id,normalized_expression,canonical_term,confidence,usage_count,contradiction_count,context_terms,context_required,active,source,lesson_key
                   FROM %i
                  WHERE active=1 AND language='es' AND id IN ({$placeholders})",
                array_merge( array( $table ), $ids )
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        if (!$rows) {
            return 0;
        }

        $query = self::normalize($normalized_query);
        $updated = 0;
        foreach ($rows as $row) {
            $id = absint($row['id'] ?? 0);
            $expression = self::normalize((string) ($row['normalized_expression'] ?? ''));
            if (!$id || '' === $expression) {
                continue;
            }

            $contexts = json_decode((string) ($row['context_terms'] ?? ''), true);
            $contexts = is_array($contexts) ? self::normalize_terms($contexts) : array();
            $context_hit = false;
            foreach ($contexts as $context) {
                if ($context && false !== strpos(' ' . $query . ' ', ' ' . $context . ' ')) {
                    $context_hit = true;
                    break;
                }
            }

            $active_destinations = self::active_canonical_count_for_expression($expression);
            $confidence = min(1, max(0, (float) ($row['confidence'] ?? 0)));
            $usage = absint($row['usage_count'] ?? 0);
            $contradictions = absint($row['contradiction_count'] ?? 0);
            $changes = array('last_used_at' => current_time('mysql'));

            if ($active_destinations > 1 && !$context_hit) {
                $contradictions++;
                $penalty = min(0.03, 0.006 + ($contradictions * 0.001));
                $changes['confidence'] = max(0.55, $confidence - $penalty);
                $changes['contradiction_count'] = $contradictions;
                $changes['context_required'] = 1;
            } else {
                $usage++;
                $is_provisional = 'linguista_l8_auto' === sanitize_key((string) ($row['source'] ?? ''))
                    || 'ling_l8_exam' === sanitize_key((string) ($row['lesson_key'] ?? ''));
                $cap = $is_provisional ? 0.95 : 0.99;
                $gain = max(0.001, min(0.012, ($cap - $confidence) * 0.08));
                $changes['confidence'] = min($cap, $confidence + max(0, $gain));
                $changes['usage_count'] = $usage;
            }

            $format = array();
            foreach ($changes as $key => $value) {
                if (in_array($key, array('usage_count','contradiction_count','context_required'), true)) {
                    $format[] = '%d';
                } elseif ('confidence' === $key) {
                    $format[] = '%f';
                } else {
                    $format[] = '%s';
                }
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            if (false !== $wpdb->update(self::table(), $changes, array('id' => $id), $format, array('%d'))) {
                $updated++;
            }
        }

        if ($updated) {
            self::clear_cache();
        }
        return $updated;
    }

    public static function active_canonical_count_for_expression($normalized_expression) {
        global $wpdb;
        $normalized_expression = self::normalize($normalized_expression);
        if ('' === $normalized_expression || !self::table_exists()) {
            return 0;
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        return absint($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT canonical_term) FROM %i WHERE normalized_expression=%s AND language='es' AND active=1",
            $table, $normalized_expression
        )));
    }

    private static function usage_columns_ready() {
        global $wpdb;
        if (null !== self::$usage_columns_ready) {
            return self::$usage_columns_ready;
        }
        if (!self::table_exists()) {
            self::$usage_columns_ready = false;
            return false;
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $column = $wpdb->get_var($wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'usage_count' ));
        self::$usage_columns_ready = 'usage_count' === (string) $column;
        return self::$usage_columns_ready;
    }

    public static function update_row($id, $changes) {
        global $wpdb;
        $id = absint($id);
        if (!$id || !self::table_exists() || !is_array($changes)) {
            return false;
        }
        $allowed = array();
        foreach ($changes as $key => $value) {
            if ('context_terms' === $key) {
                $allowed[$key] = wp_json_encode(self::normalize_terms((array) $value), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            } elseif (in_array($key, array('context_required','validated','active'), true)) {
                $allowed[$key] = empty($value) ? 0 : 1;
            } elseif ('confidence' === $key) {
                $allowed[$key] = min(1, max(0, (float) $value));
            } elseif ('priority' === $key) {
                $allowed[$key] = min(255, max(1, absint($value)));
            } elseif ('evidence_count' === $key) {
                $allowed[$key] = max(1, absint($value));
            } elseif (in_array($key, array('usage_count','contradiction_count'), true)) {
                $allowed[$key] = max(0, absint($value));
            } elseif ('last_used_at' === $key) {
                $allowed[$key] = sanitize_text_field((string) $value);
            } elseif (in_array($key, array('target_search','canonical_term','expression'), true)) {
                $allowed[$key] = self::clean_text($value);
            } elseif (in_array($key, array('semantic_group','source','lesson_key','relation_type'), true)) {
                $allowed[$key] = sanitize_key((string) $value);
            }
        }
        if (!$allowed) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $ok = false !== $wpdb->update(self::table(), $allowed, array('id' => $id));
        self::clear_cache();
        return $ok;
    }

    public static function row($id) {
        global $wpdb;
        $id = absint($id);
        if (!$id || !self::table_exists()) {
            return array();
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", $table, $id), ARRAY_A);
        return is_array($row) ? $row : array();
    }

    public static function canonical_count_for_expression($normalized_expression) {
        global $wpdb;
        $normalized_expression = self::normalize($normalized_expression);
        if ('' === $normalized_expression || !self::table_exists()) {
            return 0;
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        return absint($wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT canonical_term) FROM %i WHERE normalized_expression=%s AND language='es'",
            $table, $normalized_expression
        )));
    }

    public static function find_target_for_expression($expression) {
        global $wpdb;
        $normalized = self::normalize($expression);
        if ('' === $normalized || !self::table_exists()) {
            return array();
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT id,canonical_term,target_search,semantic_group,vocabulary_id,confidence FROM %i WHERE normalized_expression=%s AND active=1 ORDER BY priority ASC,confidence DESC,id ASC LIMIT 1",
            $table, $normalized
        ), ARRAY_A);
        return is_array($row) ? $row : array();
    }

    public static function evidence_product_ids($lexicon_id, $limit = 250) {
        global $wpdb;
        $lexicon_id = absint($lexicon_id);
        $limit = max(1, min(1000, absint($limit)));
        if (!$lexicon_id || !self::evidence_table_exists()) {
            return array();
        }
        $evidence_table = esc_sql( self::evidence_table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        return array_values(array_unique(array_filter(array_map('absint', (array) $wpdb->get_col($wpdb->prepare(
            "SELECT source_id FROM %i WHERE lexicon_id=%d AND source_type='product' AND active=1 ORDER BY source_id ASC LIMIT %d",
            $evidence_table, $lexicon_id,
            $limit
        ))))));
    }

    public static function resolve_vocabulary_ids() {
        global $wpdb;
        if (!self::table_exists()) {
            return;
        }
        $vocabulary = esc_sql( $wpdb->prefix . 'seo_vocabulary' );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $exists = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($vocabulary))) === $vocabulary;
        if (!$exists) {
            return;
        }

        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT id,canonical_term FROM %i WHERE active=1 AND (vocabulary_id IS NULL OR vocabulary_id=0) LIMIT 5000", $table ),
            ARRAY_A
        );
        foreach ((array) $rows as $row) {
            $canonical = self::clean_text($row['canonical_term'] ?? '');
            if ('' === $canonical) {
                continue;
            }
            $slug = sanitize_title($canonical);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $match = $wpdb->get_row($wpdb->prepare(
                "SELECT id,semantic_group FROM %i WHERE active=1 AND (slug=%s OR LOWER(label)=LOWER(%s)) ORDER BY id ASC LIMIT 1",
                $vocabulary, $slug,
                $canonical
            ), ARRAY_A);
            if ($match) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
                $wpdb->update($table, array(
                    'vocabulary_id' => absint($match['id']),
                    'semantic_group' => sanitize_key((string) ($match['semantic_group'] ?? '')),
                ), array('id' => absint($row['id'])));
            }
        }
        self::clear_cache();
    }

    /**
     * Coincidencias literales activas, priorizando contexto específico.
     */
    /**
     * Build lightweight request-local lookup indexes. Store offsets into the
     * authoritative row cache rather than duplicating every lexicon record.
     * Invalidated by clear_cache() whenever training writes an expression.
     */
    private static function build_exact_index() {
        if (is_array(self::$exact_index) && is_array(self::$action_index)) {
            return;
        }
        self::$exact_index = array();
        self::$action_index = array();
        foreach (self::active_rows() as $position => $row) {
            $expression = (string) ($row['normalized_expression'] ?? '');
            if ('' !== $expression) {
                $words = explode(' ', $expression);
                $first = (string) ($words[0] ?? '');
                if ('' !== $first) {
                    self::$exact_index[$first][] = $position;
                }
            }
            $relation = (string) ($row['relation_type'] ?? '');
            if (!in_array($relation, array('verb_to_tool', 'phrase_to_tool'), true)) {
                continue;
            }
            foreach (array('canonical_term', 'target_search') as $field) {
                $concept = self::normalize((string) ($row[$field] ?? ''));
                if ('' !== $concept) {
                    self::$action_index[$concept][$position] = $position;
                }
            }
        }
    }

    /**
     * Find expressions literally contained in a normalized query, including
     * multi-word phrases, without comparing every active row per request.
     */
    public static function matching_rows($normalized_query) {
        $normalized_query = self::normalize($normalized_query);
        if ('' === $normalized_query || !self::table_exists()) {
            return array();
        }
        self::build_exact_index();
        $rows = self::active_rows();
        $matches = array();
        $seen = array();
        foreach (array_unique(array_filter(explode(' ', $normalized_query))) as $token) {
            foreach ((array) (self::$exact_index[$token] ?? array()) as $position) {
                if (isset($seen[$position])) {
                    continue;
                }
                $seen[$position] = true;
                $row = $rows[$position] ?? array();
                $expression = (string) ($row['normalized_expression'] ?? '');
                if ('' === $expression || false === strpos(' ' . $normalized_query . ' ', ' ' . $expression . ' ')) {
                    continue;
                }
                $row = self::apply_context_match($row, $normalized_query);
                if ($row) {
                    $matches[] = $row;
                }
            }
        }
        self::sort_matches($matches);
        return $matches;
    }

    /**
     * Find action relations for a target concept; returns the same order as
     * the active lexicon and preserves the interpreter's candidate ranking.
     *
     * @param string $concept Normalized canonical or target term.
     * @return array
     */
    public static function action_rows_for_concept($concept) {
        $concept = self::normalize($concept);
        if ('' === $concept || !self::table_exists()) {
            return array();
        }
        self::build_exact_index();
        $rows = self::active_rows();
        $matches = array();
        foreach ((array) (self::$action_index[$concept] ?? array()) as $position) {
            if (isset($rows[$position])) {
                $matches[] = $rows[$position];
            }
        }
        return $matches;
    }

    /**
     * Fallback muy acotado para pequeños errores ortográficos. Solo compara
     * palabras de al menos cinco caracteres con expresiones de una palabra.
     */
    public static function fuzzy_matching_rows($normalized_query, $max_distance = 1) {
        $normalized_query = self::normalize($normalized_query);
        if ('' === $normalized_query || !self::table_exists()) {
            return array();
        }
        $max_distance = max(1, min(2, absint($max_distance)));
        self::build_fuzzy_index();
        $tokens = array_values(array_unique(array_filter(explode(' ', $normalized_query))));
        $matches = array();
        foreach ($tokens as $token) {
            $len = strlen($token);
            if ($len < 5) {
                continue;
            }
            // Dos ediciones solo en palabras largas; en las cortas sería fácil
            // convertir una errata en otro concepto válido del catálogo.
            $token_distance = ($len >= 8) ? $max_distance : min(1, $max_distance);
            $first = substr($token, 0, 1);
            for ($candidate_len = max(5, $len - $token_distance); $candidate_len <= $len + $token_distance; $candidate_len++) {
                $bucket = self::$fuzzy_index[$first][$candidate_len] ?? array();
                foreach ($bucket as $row) {
                    $expr = (string) ($row['normalized_expression'] ?? '');
                    if (false !== strpos($expr, ' ')) {
                        continue;
                    }
                    $distance = levenshtein($token, $expr);
                    if ($distance > $token_distance) {
                        continue;
                    }
                    $checked = self::apply_context_match($row, $normalized_query);
                    if (!$checked) {
                        continue;
                    }
                    $checked['fuzzy_distance'] = $distance;
                    $matches[$checked['id']] = $checked;
                }
            }
        }
        $matches = array_values($matches);
        usort($matches, static function ($a, $b) {
            $distance = absint($a['fuzzy_distance'] ?? 99) <=> absint($b['fuzzy_distance'] ?? 99);
            if (0 !== $distance) {
                return $distance;
            }
            $context = count((array) ($b['matched_context'] ?? array())) <=> count((array) ($a['matched_context'] ?? array()));
            if (0 !== $context) {
                return $context;
            }
            $priority = absint($a['priority'] ?? 5) <=> absint($b['priority'] ?? 5);
            if (0 !== $priority) {
                return $priority;
            }
            return (float) ($b['confidence'] ?? 0) <=> (float) ($a['confidence'] ?? 0);
        });
        return $matches;
    }

    public static function active_rows() {
        global $wpdb;
        if (is_array(self::$rows_cache)) {
            return self::$rows_cache;
        }
        if (!self::table_exists()) {
            self::$rows_cache = array();
            return self::$rows_cache;
        }
        $table = esc_sql( self::table() );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
        self::$rows_cache = (array) $wpdb->get_results(
            $wpdb->prepare( "SELECT * FROM %i WHERE active=1 AND language='es' ORDER BY priority ASC,id ASC", $table ),
            ARRAY_A
        );
        return self::$rows_cache;
    }

    public static function stats() {
        global $wpdb;
        $stats = array(
            'ready' => self::table_exists(),
            'evidence_ready' => self::evidence_table_exists(),
            'active' => 0,
            'staged' => 0,
            'validated' => 0,
            'evidence' => 0,
            'linked_vocabulary' => 0,
            'lesson_i1' => 0,
            'usage_total' => 0,
            'provisional' => 0,
        );
        if (!$stats['ready']) {
            return $stats;
        }
        $table = esc_sql( self::table() );
        // Count the mutable lexicon states in one scan, retaining the original conditions.
        // Direct access is required for the plugin-owned table; avoid caching live learning counters.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One read of live plugin-managed lexicon statistics; a cache would mask recent learning.
        $counts = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    SUM(CASE WHEN active=1 THEN 1 ELSE 0 END) AS active,
                    SUM(CASE WHEN active=0 AND source LIKE %s THEN 1 ELSE 0 END) AS staged,
                    SUM(CASE WHEN validated=1 THEN 1 ELSE 0 END) AS validated,
                    SUM(CASE WHEN active=1 AND vocabulary_id IS NOT NULL AND vocabulary_id>0 THEN 1 ELSE 0 END) AS linked_vocabulary,
                    SUM(CASE WHEN active=1 AND lesson_key='i1_subject_action' THEN 1 ELSE 0 END) AS lesson_i1,
                    SUM(CASE WHEN active=1 AND source='linguista_l8_auto' THEN 1 ELSE 0 END) AS provisional
                 FROM %i",
                $wpdb->esc_like( 'linguista' ) . '%',
                $table
            ),
            ARRAY_A
        );
        if (is_array($counts)) {
            foreach (array('active', 'staged', 'validated', 'linked_vocabulary', 'lesson_i1', 'provisional') as $key) {
                $stats[$key] = (int) ($counts[$key] ?? 0);
            }
        }
        if (self::usage_columns_ready()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $stats['usage_total'] = (int) $wpdb->get_var($wpdb->prepare( "SELECT COALESCE(SUM(usage_count),0) FROM %i WHERE active=1", $table ));
        }
        if ($stats['evidence_ready']) {
            $evidence_table = esc_sql( self::evidence_table() );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lexicon uses plugin-specific mutable evidence tables; live learning reads/writes cannot safely use a stale cache.
            $stats['evidence'] = (int) $wpdb->get_var($wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE active=1", $evidence_table ));
        }
        return $stats;
    }

    public static function normalize($value) {
        if (class_exists('SEO_Dependiente_Index')) {
            return SEO_Dependiente_Index::normalize((string) $value);
        }
        $value = function_exists('remove_accents') ? remove_accents((string) $value) : (string) $value;
        $value = function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value);
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private static function clean_text($value) {
        $value = sanitize_text_field((string) $value);
        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    private static function normalize_terms($terms) {
        return array_values(array_unique(array_filter(array_map(array(__CLASS__, 'normalize'), (array) $terms))));
    }

    private static function apply_context_match($row, $normalized_query) {
        $context_terms = json_decode((string) ($row['context_terms'] ?? ''), true);
        $context_terms = is_array($context_terms) ? self::normalize_terms($context_terms) : array();
        $matched_context = array();
        foreach ($context_terms as $context_term) {
            if (false !== strpos(' ' . $normalized_query . ' ', ' ' . $context_term . ' ')) {
                $matched_context[] = $context_term;
            }
        }
        if (!empty($row['context_required']) && !$matched_context) {
            return array();
        }
        $row['matched_context'] = $matched_context;
        return $row;
    }

    private static function sort_matches(&$matches) {
        usort($matches, static function ($a, $b) {
            $context_cmp = count((array) ($b['matched_context'] ?? array())) <=> count((array) ($a['matched_context'] ?? array()));
            if (0 !== $context_cmp) {
                return $context_cmp;
            }
            $len_cmp = strlen((string) ($b['normalized_expression'] ?? '')) <=> strlen((string) ($a['normalized_expression'] ?? ''));
            if (0 !== $len_cmp) {
                return $len_cmp;
            }
            $priority_cmp = (int) ($a['priority'] ?? 5) <=> (int) ($b['priority'] ?? 5);
            if (0 !== $priority_cmp) {
                return $priority_cmp;
            }
            return (float) ($b['confidence'] ?? 0) <=> (float) ($a['confidence'] ?? 0);
        });
    }

    private static function build_fuzzy_index() {
        if (is_array(self::$fuzzy_index)) {
            return;
        }
        self::$fuzzy_index = array();
        foreach (self::active_rows() as $row) {
            $expr = (string) ($row['normalized_expression'] ?? '');
            if ('' === $expr || false !== strpos($expr, ' ') || strlen($expr) < 5) {
                continue;
            }
            $first = substr($expr, 0, 1);
            $len = strlen($expr);
            if (!isset(self::$fuzzy_index[$first])) {
                self::$fuzzy_index[$first] = array();
            }
            if (!isset(self::$fuzzy_index[$first][$len])) {
                self::$fuzzy_index[$first][$len] = array();
            }
            self::$fuzzy_index[$first][$len][] = $row;
        }
    }

    private static function clear_cache() {
        self::$rows_cache = null;
        self::$fuzzy_index = null;
        self::$exact_index = null;
        self::$action_index = null;
    }
}
