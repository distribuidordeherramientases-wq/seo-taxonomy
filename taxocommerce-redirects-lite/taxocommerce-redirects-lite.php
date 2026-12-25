<?php
/**
 * Plugin Name: TaxoCommerce Redirects Lite
 * Plugin URI: https://github.com/distribuidordeherramientases-wq/seo-taxonomy/tree/staging/taxocommerce-redirects-lite
 * Description: Independent WordPress redirect manager with 301/302 rules, import/export and structural validation. No traffic statistics.
 * Version: 0.1.7
 * Release Date: 2026-12-25
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: David Perez
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: taxocommerce-redirects-lite
 */

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedNamespaceFound -- The vendor-style namespace is the established public namespace for this standalone plugin.
namespace TaxoCommerce\Redirects_Lite;

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/includes/admin-branding.php';

/**
 * Independent redirect engine. No dependency on Core or Redirects Pro.
 * Own table, option, hooks and admin routes permit safe parallel installation.
 */
final class Plugin {
    const VERSION = '0.1.7';
    const SLUG = 'taxocommerce-redirects-lite';
    const TABLE_SUFFIX = 'taxocommerce_redirects_lite';
    const MAX_ROWS = 50000;
    const MAX_UPLOAD = 26214400;

    /**
     * Load bundled gettext catalogs for the current WordPress request.
     * Official language packs take precedence over bundled fallback catalogs.
     *
     * @return void
     */
    public static function load_translations() {
        $domain = 'taxocommerce-redirects-lite';
        if ( is_textdomain_loaded( $domain ) ) {
            return;
        }
        $locale = sanitize_file_name( determine_locale() );
        if ( '' === $locale ) {
            return;
        }
        $official = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale;
        if ( is_readable( $official . '.mo' ) || is_readable( $official . '.l10n.php' ) ) {
            return;
        }
        $base = __DIR__ . '/languages/' . $domain . '-';
        $catalog = $base . $locale . '.mo';
        if ( ! is_readable( $catalog ) ) {
            $language = strtolower( explode( '_', $locale, 2 )[0] );
            $locales = array(
                'es' => 'es_ES',
                'en' => 'en_US',
                'fr' => 'fr_FR',
                'de' => 'de_DE',
                'nl' => 'nl_NL',
            );
            if ( ! isset( $locales[ $language ] ) ) {
                return;
            }
            $catalog = $base . $locales[ $language ] . '.mo';
        }
        if ( is_readable( $catalog ) ) {
            load_textdomain( $domain, $catalog, $locale );
        }
    }

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE_SUFFIX;
    }

    public static function table_exists() {
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema probe for independent plugin table.
        return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            origin_url VARCHAR(255) NOT NULL,
            target_url VARCHAR(255) NOT NULL,
            status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY origin_url (origin_url)
        ) {$wpdb->get_charset_collate()};";
        dbDelta( $sql );
        if ( ! self::table_exists() ) {
            self::load_translations();
            wp_die( esc_html__( 'No se pudo crear la tabla de Redirects Lite.', 'taxocommerce-redirects-lite' ) );
        }
    }

    public static function active_engine() {
        // Pro has priority when both editions are enabled: never serve two redirects.
        if ( class_exists( '\\TaxoCommerce\\Redirects\\Plugin', false )
            && class_exists( '\\TaxoCommerce\\Redirects\\Engine', false )
            && \TaxoCommerce\Redirects\Engine::enabled()
            && \TaxoCommerce\Redirects\Store::table_exists() ) {
            return false;
        }
        return 'no' !== get_option( 'tcrl_redirects_enabled', 'yes' );
    }

    /**
     * Validate and sanitize a path before it can enter the redirect table.
     * Inspect decoded layers to prevent encoded markup bypasses while keeping
     * legitimate percent-encoded URL paths intact.
     *
     * @param mixed  $input Raw path or same-site URL.
     * @param string $kind  Origin or target.
     * @return string|\WP_Error
     */
    private static function normalize_path_input( $input, $kind ) {
        if ( ! is_string( $input ) ) {
            return new \WP_Error( 'tcrl_' . $kind, __( 'Destino no válido.', 'taxocommerce-redirects-lite' ) );
        }
        $raw = trim( wp_check_invalid_utf8( $input ) );
        if ( '' === $raw || strlen( $raw ) > 255 || 0 !== strpos( $raw, '/' )
            || 0 === strpos( $raw, '//' ) || false !== strpos( $raw, '?' )
            || false !== strpos( $raw, '#' ) || false !== strpos( $raw, '\\' )
            || preg_match( '/[\x00-\x1f\x7f]/', $raw )
            || preg_match( '/%(?![0-9a-f]{2})/i', $raw ) ) {
            return new \WP_Error( 'tcrl_' . $kind, __( 'Destino no válido.', 'taxocommerce-redirects-lite' ) );
        }

        $decoded = $raw;
        for ( $i = 0; $i < 3; $i++ ) {
            $decoded = html_entity_decode( rawurldecode( $decoded ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
            if ( preg_match( '/[<>\x00-\x1f\x7f]/', $decoded )
                || false !== strpos( $decoded, '\\' )
                || false !== strpos( $decoded, '?' )
                || false !== strpos( $decoded, '#' )
                || preg_match( '#(?:^|/)\\.{1,2}(?:/|$)#', $decoded )
                || wp_strip_all_tags( $decoded ) !== $decoded
                || sanitize_text_field( $decoded ) !== $decoded ) {
                return new \WP_Error( 'tcrl_' . $kind, __( 'Destino no válido.', 'taxocommerce-redirects-lite' ) );
            }
        }
        return $raw;
    }

    public static function normalize_origin( $input ) {
        if ( ! is_string( $input ) ) {
            return new \WP_Error( 'tcrl_origin', __( 'Origen no válido.', 'taxocommerce-redirects-lite' ) );
        }
        $raw = trim( wp_check_invalid_utf8( $input ) );
        if ( preg_match( '#^https?://#i', $raw ) ) {
            $parts = wp_parse_url( $raw );
            $site  = wp_parse_url( home_url( '/' ) );
            if ( ! is_array( $parts ) || ! is_array( $site )
                || strtolower( $parts['host'] ?? '' ) !== strtolower( $site['host'] ?? '' )
                || (int) ( $parts['port'] ?? 0 ) !== (int) ( $site['port'] ?? 0 )
                || isset( $parts['user'] ) || isset( $parts['pass'] )
                || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
                return new \WP_Error( 'tcrl_origin_host', __( 'El origen debe pertenecer a esta web.', 'taxocommerce-redirects-lite' ) );
            }
            $raw = (string) ( $parts['path'] ?? '/' );
        }
        $path = self::normalize_path_input( $raw, 'origin' );
        if ( is_wp_error( $path ) || '/' === $path
            || preg_match( '#^/(?:wp-admin|wp-login\.php|wp-json)(?:/|$)#i', rawurldecode( $path ) ) ) {
            return new \WP_Error( 'tcrl_origin_path', __( 'No se permite redirigir esa ruta.', 'taxocommerce-redirects-lite' ) );
        }
        return '/' . trim( $path, '/' );
    }

    public static function normalize_target( $input ) {
        if ( ! is_string( $input ) ) {
            return new \WP_Error( 'tcrl_target', __( 'Destino no válido.', 'taxocommerce-redirects-lite' ) );
        }
        $raw = trim( wp_check_invalid_utf8( $input ) );
        if ( preg_match( '#^https?://#i', $raw ) ) {
            $parts = wp_parse_url( $raw );
            $site  = wp_parse_url( home_url( '/' ) );
            if ( ! is_array( $parts ) || ! is_array( $site )
                || strtolower( $parts['host'] ?? '' ) !== strtolower( $site['host'] ?? '' )
                || (int) ( $parts['port'] ?? 0 ) !== (int) ( $site['port'] ?? 0 )
                || isset( $parts['user'] ) || isset( $parts['pass'] )
                || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) {
                return new \WP_Error( 'tcrl_target_host', __( 'El destino debe pertenecer a esta web.', 'taxocommerce-redirects-lite' ) );
            }
            $raw = (string) ( $parts['path'] ?? '/' );
        }
        $path = self::normalize_path_input( $raw, 'target' );
        if ( is_wp_error( $path ) ) {
            return $path;
        }
        return '/' . trim( $path, '/' );
    }

    public static function rows() {
        global $wpdb;
        if ( ! self::table_exists() ) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rule manager needs current canonical plugin rules.
        return (array) $wpdb->get_results( $wpdb->prepare(
            'SELECT id, origin_url, target_url, status_code FROM %i ORDER BY id DESC LIMIT %d',
            self::table(), self::MAX_ROWS
        ) );
    }

    public static function find( $origin ) {
        global $wpdb;
        if ( ! self::table_exists() ) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live HTTP resolution.
        return $wpdb->get_row( $wpdb->prepare(
            'SELECT id, origin_url, target_url, status_code FROM %i WHERE origin_url = %s LIMIT 1',
            self::table(), $origin
        ) );
    }

    public static function cycle( $origin, $target, $excluding = 0 ) {
        $map = array();
        foreach ( self::rows() as $row ) {
            if ( (int) $row->id !== (int) $excluding ) {
                $map[ (string) $row->origin_url ] = (string) $row->target_url;
            }
        }
        $seen = array( $origin => true );
        $cursor = $target;
        for ( $i = 0; $i <= count( $map ); $i++ ) {
            if ( isset( $seen[ $cursor ] ) ) {
                return true;
            }
            if ( ! isset( $map[ $cursor ] ) ) {
                return false;
            }
            $seen[ $cursor ] = true;
            $cursor = $map[ $cursor ];
        }
        return true;
    }

    public static function save( $from, $to, $code = 301, $id = 0 ) {
        global $wpdb;
        $from = self::normalize_origin( $from );
        $to = self::normalize_target( $to );
        if ( is_wp_error( $from ) ) { return $from; }
        if ( is_wp_error( $to ) ) { return $to; }
        if ( $from === $to || self::cycle( $from, $to, $id ) ) {
            return new \WP_Error( 'tcrl_cycle', __( 'La regla crea una autorredirección o un ciclo.', 'taxocommerce-redirects-lite' ) );
        }
        $code = absint( $code );
        if ( ! in_array( $code, array( 301, 302 ), true ) ) {
            return new \WP_Error( 'tcrl_status', __( 'Solo se admiten 301 y 302.', 'taxocommerce-redirects-lite' ) );
        }
        $existing = self::find( $from );
        if ( $existing && (int) $existing->id !== absint( $id ) ) {
            return new \WP_Error( 'tcrl_duplicate', __( 'Ya existe una regla para este origen.', 'taxocommerce-redirects-lite' ) );
        }
        if ( ! self::table_exists() ) {
            return new \WP_Error( 'tcrl_table', __( 'No existe la tabla de Redirects Lite.', 'taxocommerce-redirects-lite' ) );
        }
        $fields = array( 'origin_url' => $from, 'target_url' => $to, 'status_code' => $code, 'updated_at' => current_time( 'mysql', true ) );
        if ( $id ) {
            $found = false;
            foreach ( self::rows() as $row ) {
                if ( absint( $row->id ) === $id ) { $found = true; break; }
            }
            if ( ! $found ) {
                return new \WP_Error( 'tcrl_missing', __( 'La regla que intentas editar no existe.', 'taxocommerce-redirects-lite' ) );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write a validated plugin-owned rule; reads use current canonical rules without a cache.
            $ok = $wpdb->update( self::table(), $fields, array( 'id' => absint( $id ) ), array( '%s', '%s', '%d', '%s' ), array( '%d' ) );
            return false === $ok ? new \WP_Error( 'tcrl_update', __( 'No se pudo actualizar.', 'taxocommerce-redirects-lite' ) ) : $id;
        }
        $fields['created_at'] = current_time( 'mysql', true );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert validated rule into independent table.
        $ok = $wpdb->insert( self::table(), $fields, array( '%s', '%s', '%d', '%s', '%s' ) );
        return false === $ok ? new \WP_Error( 'tcrl_insert', __( 'No se pudo crear.', 'taxocommerce-redirects-lite' ) ) : (int) $wpdb->insert_id;
    }

    public static function redirect_request() {
        if ( ! self::active_engine() || ! self::table_exists() || is_admin() || wp_doing_ajax() || wp_doing_cron()
            || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'get';
        if ( ! in_array( $method, array( 'get', 'head' ), true ) ) { return; }
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path = wp_parse_url( $uri, PHP_URL_PATH );
        if ( ! is_string( $path ) || '' === $path || preg_match( '#\\.(?:jpg|jpeg|png|gif|ico|css|js|webp|svg|pdf|xml|txt|woff2?)$#i', $path ) ) {
            return;
        }
        $path = '/' . trim( $path, '/' );
        $rule = self::find( $path );
        if ( ! $rule ) { return; }
        $visited = array( $path => true );
        $cursor = (string) $rule->target_url;
        for ( $hops = 0; $hops < 20; $hops++ ) {
            if ( isset( $visited[ $cursor ] ) ) { return; }
            $visited[ $cursor ] = true;
            $next = self::find( $cursor );
            if ( ! $next ) { break; }
            $cursor = (string) $next->target_url;
        }
        if ( self::find( $cursor ) ) { return; }
        $target = wp_validate_redirect( home_url( $cursor ), '' );
        if ( '' !== $target && wp_safe_redirect( $target, (int) $rule->status_code, 'TaxoCommerce Redirects Lite' ) ) {
            // Lite intentionally does not collect usage metrics.
            exit;
        }
    }

    public static function menu() {
        add_menu_page(
            __( 'TaxoCommerce Redirects Lite', 'taxocommerce-redirects-lite' ),
            __( 'Redirects Lite', 'taxocommerce-redirects-lite' ),
            'manage_options', self::SLUG, array( __CLASS__, 'render' ), 'dashicons-randomize', 63
        );
    }

    private static function url( $args = array() ) {
        return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
    }

    public static function manage() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sin permisos.', 'taxocommerce-redirects-lite' ) );
        }
        check_admin_referer( 'tcrl_manage' );
        $task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( $_POST['task'] ) ) : '';
        $message = __( 'Acción desconocida.', 'taxocommerce-redirects-lite' );
        if ( 'toggle' === $task ) {
            $enabled = isset( $_POST['enabled'] ) && '1' === sanitize_key( wp_unslash( $_POST['enabled'] ) );
            update_option( 'tcrl_redirects_enabled', $enabled ? 'yes' : 'no', false );
            $message = __( 'Motor de redirecciones actualizado.', 'taxocommerce-redirects-lite' );
        } elseif ( 'save' === $task ) {
            $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Both values pass through normalize_path_input() in save() before storage.
            $origin = isset( $_POST['origin_url'] ) && is_string( $_POST['origin_url'] ) ? wp_unslash( $_POST['origin_url'] ) : '';
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Both values pass through normalize_path_input() in save() before storage.
            $target = isset( $_POST['target_url'] ) && is_string( $_POST['target_url'] ) ? wp_unslash( $_POST['target_url'] ) : '';
            $status = isset( $_POST['status_code'] ) ? absint( $_POST['status_code'] ) : 301;
            $result = self::save( $origin, $target, $status, $id );
            $message = is_wp_error( $result ) ? $result->get_error_message() : __( 'Redirección guardada.', 'taxocommerce-redirects-lite' );
        } elseif ( 'delete' === $task ) {
            global $wpdb;
            $id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Delete an explicitly selected plugin-owned rule; reads use current canonical rules without a cache.
            $deleted = $id && self::table_exists() ? $wpdb->delete( self::table(), array( 'id' => $id ), array( '%d' ) ) : false;
            $message = $deleted ? __( 'Regla eliminada.', 'taxocommerce-redirects-lite' ) : __( 'No se eliminó la regla.', 'taxocommerce-redirects-lite' );
        } elseif ( 'import' === $task ) {
            $message = self::import();
        }
        wp_safe_redirect( add_query_arg( 'tcrl_notice', rawurlencode( $message ), self::url() ) );
        exit;
    }

    public static function import() {
        // Validate this request at the upload boundary, including direct callers.
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sin permisos.', 'taxocommerce-redirects-lite' ) );
        }
        check_admin_referer( 'tcrl_manage' );
        if ( ! isset( $_FILES['redirects_json'] ) || ! is_array( $_FILES['redirects_json'] ) ) {
            return __( 'No se recibió el archivo.', 'taxocommerce-redirects-lite' );
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Upload metadata is not request text; each field is type-checked and validated immediately below.
        $file = $_FILES['redirects_json'];
        $error = $file['error'] ?? null;
        $size  = $file['size'] ?? null;
        $valid_error = is_int( $error ) || ( is_string( $error ) && ctype_digit( $error ) );
        $valid_size  = is_int( $size ) || ( is_string( $size ) && ctype_digit( $size ) );
        if ( ! isset( $file['tmp_name'], $file['name'] )
            || ! is_string( $file['tmp_name'] ) || ! is_string( $file['name'] )
            || ! $valid_error || ! $valid_size
            || UPLOAD_ERR_OK !== (int) $error
            || (int) $size < 1 || (int) $size > self::MAX_UPLOAD
            || '' === $file['tmp_name'] || ! is_uploaded_file( $file['tmp_name'] )
            || '' === sanitize_file_name( $file['name'] )
            || 'json' !== strtolower( (string) pathinfo( sanitize_file_name( $file['name'] ), PATHINFO_EXTENSION ) ) ) {
            return __( 'Archivo JSON inválido o demasiado grande.', 'taxocommerce-redirects-lite' );
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( ! WP_Filesystem() ) {
            return __( 'Archivo JSON inválido o demasiado grande.', 'taxocommerce-redirects-lite' );
        }
        global $wp_filesystem;
        $raw = ( $wp_filesystem && is_callable( array( $wp_filesystem, 'get_contents' ) ) )
            ? $wp_filesystem->get_contents( $file['tmp_name'] )
            : false;
        if ( ! is_string( $raw ) || strlen( $raw ) > self::MAX_UPLOAD ) {
            return __( 'Archivo JSON inválido o demasiado grande.', 'taxocommerce-redirects-lite' );
        }
        $json = json_decode( $raw, true, 64 );
        if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $json )
            || ! isset( $json['redirects'] ) || ! is_array( $json['redirects'] )
            || count( $json['redirects'] ) > self::MAX_ROWS ) {
            return __( 'El archivo no contiene reglas válidas.', 'taxocommerce-redirects-lite' );
        }
        $added = 0;
        $skipped = 0;
        foreach ( $json['redirects'] as $row ) {
            if ( ! is_array( $row ) || ! isset( $row['origin_url'], $row['target_url'] )
                || ! is_string( $row['origin_url'] ) || ! is_string( $row['target_url'] ) ) {
                $skipped++;
                continue;
            }
            $status = $row['status_code'] ?? 301;
            if ( ! is_int( $status ) && ! ( is_string( $status ) && preg_match( '/^(?:301|302)$/', $status ) ) ) {
                $skipped++;
                continue;
            }
            $result = self::save( $row['origin_url'], $row['target_url'], (int) $status );
            is_wp_error( $result ) ? $skipped++ : $added++;
        }
        return sprintf(
            /* translators: 1: number of created rules, 2: skipped rules. */
            __( '%1$d reglas creadas; %2$d omitidas.', 'taxocommerce-redirects-lite' ), $added, $skipped
        );
    }

    public static function export() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sin permisos.', 'taxocommerce-redirects-lite' ) );
        }
        check_admin_referer( 'tcrl_export' );
        $rules = array();
        foreach ( self::rows() as $row ) {
            $rules[] = array( 'origin_url' => $row->origin_url, 'target_url' => $row->target_url, 'status_code' => (int) $row->status_code );
        }
        nocache_headers();
        header( 'X-Content-Type-Options: nosniff' );
        header( 'Content-Type: application/json; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="taxocommerce-redirects-lite-' . gmdate( 'Ymd-His' ) . '.json"' );
        echo wp_json_encode( array( 'schema' => 'taxocommerce-redirects-v1', 'redirects' => $rules ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
        exit;
    }

    public static function render() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Sin permisos.', 'taxocommerce-redirects-lite' ) );
        }
        $rules = self::rows();
        $id = isset( $_GET['edit'] ) ? absint( $_GET['edit'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only edit selector.
        $edit = null;
        foreach ( $rules as $rule ) { if ( (int) $rule->id === $id ) { $edit = $rule; break; } }
        $query = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search.
        ?>
        <div class="wrap">
            <?php if ( ! self::active_engine() ) : ?>
                <div class="notice notice-info inline"><p><?php esc_html_e( 'El motor Lite no atiende solicitudes: está desactivado o Redirects Pro está activo.', 'taxocommerce-redirects-lite' ); ?></p></div>
            <?php endif; ?>
            <?php if ( ! self::table_exists() ) : ?>
                <div class="notice notice-error inline"><p><?php esc_html_e( 'No existe la tabla de Lite. Activa de nuevo este plugin.', 'taxocommerce-redirects-lite' ); ?></p></div>
            <?php endif; ?>
            <?php if ( isset( $_GET['tcrl_notice'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice. ?>
                <div class="notice notice-info inline"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['tcrl_notice'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tcrl_manage' ); ?>
                <input type="hidden" name="action" value="tcrl_manage">
                <input type="hidden" name="task" value="toggle">
                <label><input type="checkbox" name="enabled" value="1" <?php checked( 'no' !== get_option( 'tcrl_redirects_enabled', 'yes' ) ); ?>>
                <?php esc_html_e( 'Motor Lite habilitado', 'taxocommerce-redirects-lite' ); ?></label>
                <?php submit_button( __( 'Guardar', 'taxocommerce-redirects-lite' ), 'secondary', 'submit', false ); ?>
            </form>
            <hr>
            <h2><?php echo $edit ? esc_html__( 'Editar redirección', 'taxocommerce-redirects-lite' ) : esc_html__( 'Nueva redirección', 'taxocommerce-redirects-lite' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tcrl_manage' ); ?>
                <input type="hidden" name="action" value="tcrl_manage">
                <input type="hidden" name="task" value="save">
                <input type="hidden" name="id" value="<?php echo esc_attr( (string) $id ); ?>">
                <p><label><?php esc_html_e( 'Origen', 'taxocommerce-redirects-lite' ); ?>
                    <input class="regular-text" name="origin_url" required maxlength="255" value="<?php echo esc_attr( $edit ? $edit->origin_url : '' ); ?>" placeholder="/origen"></label></p>
                <p><label><?php esc_html_e( 'Destino', 'taxocommerce-redirects-lite' ); ?>
                    <input class="regular-text" name="target_url" required maxlength="255" value="<?php echo esc_attr( $edit ? $edit->target_url : '' ); ?>" placeholder="/destino"></label></p>
                <p><label><?php esc_html_e( 'Código', 'taxocommerce-redirects-lite' ); ?>
                    <select name="status_code">
                        <option value="301" <?php selected( $edit ? $edit->status_code : 301, 301 ); ?>>301</option>
                        <option value="302" <?php selected( $edit ? $edit->status_code : 301, 302 ); ?>>302</option>
                    </select></label></p>
                <?php submit_button( __( 'Guardar redirección', 'taxocommerce-redirects-lite' ) ); ?>
            </form>
            <h2><?php esc_html_e( 'Importar y exportar reglas', 'taxocommerce-redirects-lite' ); ?></h2>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tcrl_export' ); ?>
                <input type="hidden" name="action" value="tcrl_export">
                <?php submit_button( __( 'Descargar JSON', 'taxocommerce-redirects-lite' ), 'secondary', 'submit', false ); ?>
            </form>
            <form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                <?php wp_nonce_field( 'tcrl_manage' ); ?>
                <input type="hidden" name="action" value="tcrl_manage">
                <input type="hidden" name="task" value="import">
                <input type="file" name="redirects_json" accept=".json,application/json" required>
                <?php submit_button( __( 'Importar reglas sin sobrescribir existentes', 'taxocommerce-redirects-lite' ), 'secondary', 'submit', false ); ?>
            </form>
            <h2><?php esc_html_e( 'Reglas', 'taxocommerce-redirects-lite' ); ?> (<?php echo esc_html( number_format_i18n( count( $rules ) ) ); ?>)</h2>
            <form method="get">
                <input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
                <input type="search" name="s" value="<?php echo esc_attr( $query ); ?>" placeholder="<?php esc_attr_e( 'Buscar origen o destino', 'taxocommerce-redirects-lite' ); ?>">
                <?php submit_button( __( 'Buscar', 'taxocommerce-redirects-lite' ), 'secondary', '', false ); ?>
            </form>
            <table class="widefat striped"><thead><tr>
                <th><?php esc_html_e( 'Origen', 'taxocommerce-redirects-lite' ); ?></th>
                <th><?php esc_html_e( 'Destino', 'taxocommerce-redirects-lite' ); ?></th>
                <th><?php esc_html_e( 'Código', 'taxocommerce-redirects-lite' ); ?></th>
                <th><?php esc_html_e( 'Acciones', 'taxocommerce-redirects-lite' ); ?></th>
            </tr></thead><tbody>
            <?php foreach ( $rules as $rule ) :
                if ( '' !== $query && false === stripos( $rule->origin_url . ' ' . $rule->target_url, $query ) ) { continue; } ?>
                <tr>
                    <td><code><?php echo esc_html( $rule->origin_url ); ?></code></td>
                    <td><code><?php echo esc_html( $rule->target_url ); ?></code></td>
                    <td><?php echo esc_html( (string) $rule->status_code ); ?></td>
                    <td>
                        <a href="<?php echo esc_url( self::url( array( 'edit' => (int) $rule->id ) ) ); ?>"><?php esc_html_e( 'Editar', 'taxocommerce-redirects-lite' ); ?></a>
                        <form method="post" style="display:inline" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                            <?php wp_nonce_field( 'tcrl_manage' ); ?>
                            <input type="hidden" name="action" value="tcrl_manage">
                            <input type="hidden" name="task" value="delete">
                            <input type="hidden" name="id" value="<?php echo esc_attr( (string) $rule->id ); ?>">
                            <button type="submit" class="button-link-delete"><?php esc_html_e( 'Borrar', 'taxocommerce-redirects-lite' ); ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody></table>
        </div>
        <?php
    }

    public static function boot() {
        add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
        add_action( 'admin_post_tcrl_manage', array( __CLASS__, 'manage' ) );
        add_action( 'admin_post_tcrl_export', array( __CLASS__, 'export' ) );
        add_action( 'template_redirect', array( __CLASS__, 'redirect_request' ), 0 );
    }
}

register_activation_hook( __FILE__, array( __NAMESPACE__ . '\\Plugin', 'activate' ) );
add_action( 'init', array( __NAMESPACE__ . '\\Plugin', 'load_translations' ), 1 );
add_action( 'plugins_loaded', array( __NAMESPACE__ . '\\Plugin', 'boot' ), 30 );
