<?php
/**
 * Explicit, resumable removal of Media candidates approved by a complete scan.
 * No background endpoint, scan or page view is allowed to authorize deletion.
 *
 * @package TaxoCommerceImages
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Images_Delete {
	const OPTION = 'taxocommerce_images_cleanup_delete_job';
	const RESULT = '_taxocommerce_images_delete_result';
	const ACTION = 'taxocommerce_images_delete_candidates';

	public static function boot() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
	}

	public static function state() {
		$job = get_option( self::OPTION, array() );
		return is_array( $job ) ? $job : array();
	}

	private static function save( $job ) {
		update_option( self::OPTION, $job, false );
	}

	private static function allowed() {
		return current_user_can( 'manage_options' ) && current_user_can( 'delete_posts' );
	}

	private static function report() {
		wp_cache_delete( 'taxocommerce_images_cleanup_report_v2', 'options' );
		return TaxoCommerce_Images_Maintenance::state( 'cleanup' );
	}

	/** Read only IDs from the complete, selected report. Never accept IDs from the client. */
	private static function candidates( $run, $cursor, $limit, $count = false ) {
		global $wpdb;
		if ( $count ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live candidate count tied to one completed report.
			$result = $wpdb->get_var( $wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID) FROM %i p INNER JOIN %i r ON r.post_id=p.ID AND r.meta_key=%s AND r.meta_value=%s INNER JOIN %i s ON s.post_id=p.ID AND s.meta_key=%s AND s.meta_value IN ('unused','duplicate') WHERE p.post_type='attachment' AND p.post_status='inherit' AND p.post_mime_type LIKE %s",
				$wpdb->posts, $wpdb->postmeta, '_taxocommerce_images_cleanup_run', $run, $wpdb->postmeta, '_taxocommerce_images_cleanup_status', 'image/%'
			) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Persistent ID cursor must see current candidate rows after deletion.
			$result = $wpdb->get_col( $wpdb->prepare(
				"SELECT DISTINCT p.ID FROM %i p INNER JOIN %i r ON r.post_id=p.ID AND r.meta_key=%s AND r.meta_value=%s INNER JOIN %i s ON s.post_id=p.ID AND s.meta_key=%s AND s.meta_value IN ('unused','duplicate') WHERE p.post_type='attachment' AND p.post_status='inherit' AND p.post_mime_type LIKE %s AND p.ID>%d ORDER BY p.ID ASC LIMIT %d",
				$wpdb->posts, $wpdb->postmeta, '_taxocommerce_images_cleanup_run', $run, $wpdb->postmeta, '_taxocommerce_images_cleanup_status', 'image/%', absint( $cursor ), absint( $limit )
			) );
		}
		if ( ! empty( $wpdb->last_error ) || null === $result ) {
			return new WP_Error( 'tci_delete_query', 'No se pudo leer el informe de limpieza.' );
		}
		return $count ? absint( $result ) : array_map( 'absint', (array) $result );
	}

	/** Lock the scan, all assignment groups and physical-file mutations for this batch. */
	private static function locks() {
		$names = array( 'background_worker', 'cleanup', 'mutation' );
		foreach ( array_keys( TaxoCommerce_Images_Assignment::scopes() ) as $scope ) {
			$names[] = 'assignment_' . $scope;
		}
		$held = array();
		foreach ( $names as $name ) {
			if ( ! TaxoCommerce_Images_Maintenance::lock( $name ) ) {
				foreach ( array_reverse( $held ) as $item ) { TaxoCommerce_Images_Maintenance::unlock( $item ); }
				return new WP_Error( 'tci_delete_busy', 'Hay otro lote de imágenes activo. Reintenta cuando termine.' );
			}
			$held[] = $name;
		}
		return $held;
	}

	private static function current_files( $id ) {
		$file = get_attached_file( $id, true );
		if ( ! TaxoCommerce_Images_Maintenance::local_file( $file ) ) { return array(); }
		$files = array();
		foreach ( taxocommerce_images_refs_get_attachment_files( $id ) as $path ) {
			if ( ! TaxoCommerce_Images_Maintenance::local_file( $path ) ) { return array(); }
			$real = realpath( $path );
			if ( ! $real ) { return array(); }
			$size = filesize( $real );
			if ( false === $size ) { return array(); }
			$files[ wp_normalize_path( $real ) ] = (int) $size;
		}
		return $files;
	}

	/** Other attachments can point to the same physical original or generated sizes. */
	private static function shared_files( $id, $files ) {
		global $wpdb;
		$names = array_unique( array_map( 'wp_basename', array_keys( $files ) ) );
		if ( ! $names || count( $names ) > 100 ) { return true; }
		$parts = array();
		$args = array( $wpdb->postmeta, $wpdb->posts, $id );
		foreach ( $names as $name ) {
			$parts[] = 'pm.meta_value LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $name ) . '%';
		}
		$sql = "SELECT DISTINCT pm.post_id FROM %i pm INNER JOIN %i p ON p.ID=pm.post_id WHERE p.post_type='attachment' AND pm.post_id<>%d AND pm.meta_key IN ('_wp_attached_file','_wp_attachment_metadata','_wp_attachment_backup_sizes') AND (" . implode( ' OR ', $parts ) . ') LIMIT 101';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed SQL and LIKE placeholders; no client-supplied SQL. A fresh check prevents deletion of shared files.
		$others = $wpdb->get_col( $wpdb->prepare( $sql, $args ) );
		if ( ! is_array( $others ) || ! empty( $wpdb->last_error ) || count( $others ) > 100 ) { return true; }
		foreach ( $others as $other ) {
			// Check paths, not just filenames; equal names in separate folders are common.
			$other_files = self::current_files( absint( $other ) );
			if ( ! $other_files || array_intersect_key( $files, $other_files ) ) { return true; }
		}
		return false;
	}

	/** Suppliers may store a local Media URL in their optional tables. */
	private static function supplier_reference( $files ) {
		global $wpdb;
		static $tables = null;
		if ( null === $tables ) {
			$tables = array();
			foreach ( array( 'seo_supplier_images' => 'image_url', 'seo_proveedores_productos' => 'imagenes' ) as $suffix => $column ) {
				$table = $wpdb->prefix . $suffix;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional integration schema inspection, no writes.
				$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
				if ( ! empty( $wpdb->last_error ) ) { $tables = null; return true; }
				if ( $exists !== $table ) { continue; }
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional table shape is checked before querying it.
				$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
				if ( ! is_array( $columns ) || ! empty( $wpdb->last_error ) || ! in_array( $column, $columns, true ) ) { $tables = null; return true; }
				$tables[ $table ] = $column;
			}
		}
		foreach ( $tables as $table => $column ) {
			$parts = array();
			$args = array( $table );
			foreach ( array_unique( array_map( 'wp_basename', array_keys( $files ) ) ) as $name ) {
				$parts[] = '%i LIKE %s';
				$args[] = $column;
				$args[] = '%' . $wpdb->esc_like( $name ) . '%';
			}
			if ( ! $parts ) { return true; }
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Identifiers and patterns prepared; conservative supplier reference protection.
			$found = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE (' . implode( ' OR ', $parts ) . ') LIMIT 1', $args ) );
			if ( ! empty( $wpdb->last_error ) || null !== $found ) { return true; }
		}
		return false;
	}

	/** Exact native reference inspection performed during the cleanup scan. */
	private static function native_reference( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact live reference guard; deliberately includes trash and revisions.
		$ref = $wpdb->get_var( $wpdb->prepare(
			"SELECT 1 FROM %i WHERE (meta_key='_thumbnail_id' AND meta_value=%s) OR (meta_key='_product_image_gallery' AND FIND_IN_SET(%s, REPLACE(meta_value,' ',''))>0) LIMIT 1",
			$wpdb->postmeta, (string) $id, (string) $id
		) );
		if ( ! empty( $wpdb->last_error ) || null !== $ref ) { return true; }
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact live category image reference guard.
		$ref = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE meta_key='thumbnail_id' AND meta_value=%s LIMIT 1", $wpdb->termmeta, (string) $id ) );
		return ! empty( $wpdb->last_error ) || null !== $ref;
	}

	/** Return a scan protection reason; never repeat this audit during deletion. */
	private static function protection( $id, $run, $usage, $files ) {
		$row = get_post_meta( $id, '_taxocommerce_images_cleanup_result', true );
		if ( ! is_array( $row ) || $run !== ( $row['run'] ?? '' ) || ! in_array( $row['status'] ?? '', array( 'unused', 'duplicate' ), true ) || ! wp_attachment_is_image( $id ) || 'inherit' !== get_post_status( $id ) ) {
			return 'report_or_permissions';
		}
		if ( ! array_key_exists( $id, $usage ) || ! empty( $usage[ $id ] ) || self::native_reference( $id ) || apply_filters( 'taxocommerce_images_is_attachment_used', false, $id ) ) { return 'referenced'; }
		$parent = absint( get_post_field( 'post_parent', $id ) );
		if ( $parent && get_post_status( $parent ) && ! in_array( get_post_status( $parent ), array( 'trash', 'auto-draft' ), true ) ) { return 'active_parent'; }
		if ( ! $files ) { return 'file_unavailable'; }
		$file = get_attached_file( $id, true );
		$digest = hash_file( 'sha256', $file );
		if ( ! $digest || $digest !== get_post_meta( $id, '_taxocommerce_images_digest', true ) ) { return 'file_changed'; }
		if ( 'duplicate' === $row['status'] ) {
			$keeper = absint( $row['duplicate'] ?? 0 );
			$original = get_post_meta( $keeper, '_taxocommerce_images_cleanup_result', true );
			$original_file = get_attached_file( $keeper, true );
			if ( ! $keeper || $keeper === $id || ! wp_attachment_is_image( $keeper ) || 'inherit' !== get_post_status( $keeper )
				|| ! is_array( $original ) || $run !== ( $original['run'] ?? '' ) || ! in_array( $original['status'] ?? '', array( 'used', 'keeper' ), true )
				|| ! TaxoCommerce_Images_Maintenance::local_file( $original_file ) || hash_file( 'sha256', $original_file ) !== $digest ) {
				return 'keeper_not_verified';
			}
		}
		if ( self::shared_files( $id, $files ) ) { return 'shared_files'; }
		if ( self::supplier_reference( $files ) ) { return 'supplier_reference'; }
		// Recheck direct references after the slower filesystem and supplier checks.
		return self::native_reference( $id ) ? 'referenced' : '';
	}

	private static function log( $job, $id, $status, $reason = '' ) {
		$job['recent'][] = array( 'id' => $id, 'status' => $status, 'reason' => $reason, 'at' => current_time( 'mysql' ) );
		$job['recent'] = array_slice( $job['recent'], -30 );
		return $job;
	}

	/**
	 * Inspect an image during the analysis phase, before it is shown as deletable.
	 * This performs the expensive reference, duplicate keeper and file checks once.
	 *
	 * @param int    $id    Attachment ID.
	 * @param string $run   Completed scan's UUID.
	 * @param array  $usage Known references for the current scan window.
	 * @return string Empty when eligible; otherwise a reason for review.
	 */
	public static function scan_protection( $id, $run, $usage ) {
		return self::protection( $id, $run, $usage, self::current_files( $id ) );
	}

	/** Called only by the authenticated, explicitly confirmed browser job. */
	public static function batch( $job ) {
		if ( ! self::allowed() || 'running' !== ( $job['status'] ?? '' ) || get_current_user_id() !== (int) ( $job['actor'] ?? 0 ) ) {
			return new WP_Error( 'tci_delete_access', 'El borrado no está autorizado.' );
		}
		$held = self::locks();
		if ( is_wp_error( $held ) ) { return $held; }
		try {
			$report = self::report();
			if ( 'complete' !== ( $report['status'] ?? '' ) || ( $report['run'] ?? '' ) !== ( $job['report_run'] ?? '' ) || 2 !== (int) ( $report['delete_policy'] ?? 0 ) ) {
				return new WP_Error( 'tci_delete_stale', 'El informe ha cambiado. Inicia un borrado nuevo desde el informe completo.' );
			}
			$limit = min( 25, max( 1, TaxoCommerce_Images_Load::batch_size( 'cleanup' ) ) );
			$measure = TaxoCommerce_Images_Load::begin();
			$ids = self::candidates( $job['report_run'], $job['cursor'], $limit );
			if ( is_wp_error( $ids ) ) { return $ids; }
			if ( ! $ids ) {
				$job['status'] = 'complete';
				self::save( $job );
				return $job;
			}
			$priority = TaxoCommerce_Images_Load::priority( 'cleanup' );
			$deadline = microtime( true ) + array( 1 => 3, 2 => 5, 3 => 6, 4 => 8, 5 => 11 )[ $priority ];
			$processed = 0;
			foreach ( $ids as $id ) {
				if ( $processed && ( microtime( true ) >= $deadline || ( null !== TaxoCommerce_Images_Load::memory_percent() && TaxoCommerce_Images_Load::memory_percent() >= 75 ) ) ) { break; }
				// The scan already performed reference, keeper and filesystem checks.
				// Only enforce the selected report identity and current WordPress permissions.
				$row = get_post_meta( $id, '_taxocommerce_images_cleanup_result', true );
				$reason = '';
				if ( ! is_array( $row ) || $job['report_run'] !== ( $row['run'] ?? '' ) || ! in_array( $row['status'] ?? '', array( 'unused', 'duplicate' ), true ) || ! wp_attachment_is_image( $id ) || 'inherit' !== get_post_status( $id ) ) {
					$reason = 'report_changed';
				} elseif ( ! current_user_can( 'delete_post', $id ) ) {
					$reason = 'permission_denied';
				}
				$files = '' === $reason ? self::current_files( $id ) : array();
				if ( '' !== $reason ) {
					++$job['protected'];
					update_post_meta( $id, self::RESULT, array( 'report_run' => $job['report_run'], 'reason' => $reason, 'at' => current_time( 'mysql' ) ) );
					$job = self::log( $job, $id, 'protected', $reason );
				} else {
					$deleted = wp_delete_attachment( $id, true );
					if ( ! $deleted || is_wp_error( $deleted ) || get_post( $id ) ) {
						++$job['errors'];
						$job = self::log( $job, $id, 'error', 'delete_failed' );
					} else {
						$bytes = 0;
						$left = 0;
						foreach ( $files as $path => $size ) {
							clearstatcache( true, $path );
							if ( ! file_exists( $path ) ) { $bytes += $size; } else { ++$left; }
						}
						++$job['removed'];
						$job['saved_bytes'] += $bytes;
						TaxoCommerce_Images_Maintenance::record_cleanup_removal( $job['report_run'], $bytes );
						if ( $left ) { ++$job['errors']; }
						$job = self::log( $job, $id, 'deleted', $left ? 'some_files_remain' : '' );
					}
				}
				$job['cursor'] = $id;
				++$job['reviewed'];
				++$processed;
				$job['updated_at'] = current_time( 'mysql' );
				self::save( $job );
			}
			$job['load'] = TaxoCommerce_Images_Load::finish( 'cleanup', $measure, $processed );
			if ( $processed === count( $ids ) && count( $ids ) < $limit ) { $job['status'] = 'complete'; }
			self::save( $job );
			return $job;
		} finally {
			foreach ( array_reverse( $held ) as $name ) { TaxoCommerce_Images_Maintenance::unlock( $name ); }
		}
	}

	public static function ajax() {
		if ( ! self::allowed() ) { wp_send_json_error( array( 'message' => 'Sin permisos de borrado.' ), 403 ); }
		check_ajax_referer( self::ACTION, 'nonce' );
		$operation = isset( $_POST['operation'] ) && is_scalar( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$run = isset( $_POST['run'] ) && is_scalar( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
		$token = isset( $_POST['token'] ) && is_scalar( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$confirmed = isset( $_POST['confirmed'] ) && '1' === $_POST['confirmed'];
		if ( ! in_array( $operation, array( 'start', 'resume', 'batch', 'pause' ), true ) ) { wp_send_json_error( array( 'message' => 'Operación no válida.' ), 400 ); }
		if ( ! TaxoCommerce_Images_Maintenance::lock( 'cleanup_delete' ) ) { wp_send_json_error( array( 'message' => 'Ya hay un lote de borrado activo.' ), 409 ); }
		try {
			wp_cache_delete( self::OPTION, 'options' );
			$job = self::state();
			$report = self::report();
			if ( '' === $run || 'complete' !== ( $report['status'] ?? '' ) || $run !== ( $report['run'] ?? '' ) || 2 !== (int) ( $report['delete_policy'] ?? 0 ) ) {
				throw new RuntimeException( 'Se requiere un escaneo completo nuevo con la política de borrado actual.' );
			}
			if ( 'start' === $operation ) {
				if ( ! $confirmed ) { throw new RuntimeException( 'Confirma la copia de seguridad y el borrado definitivo.' ); }
				if ( $run === ( $job['report_run'] ?? '' ) && in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) ) { throw new RuntimeException( 'Ya existe un borrado para este informe. Utiliza Continuar.' ); }
				$total = self::candidates( $run, 0, 1, true );
				if ( is_wp_error( $total ) ) { throw new RuntimeException( $total->get_error_message() ); }
				$job = array( 'token' => wp_generate_uuid4(), 'report_run' => $run, 'actor' => get_current_user_id(), 'status' => $total ? 'running' : 'complete', 'total' => $total, 'cursor' => 0, 'reviewed' => 0, 'removed' => 0, 'protected' => 0, 'errors' => 0, 'saved_bytes' => 0, 'recent' => array(), 'started_at' => current_time( 'mysql' ) );
				self::save( $job );
			} else {
				if ( '' === $token || ! hash_equals( (string) ( $job['token'] ?? '' ), $token ) || $run !== ( $job['report_run'] ?? '' ) ) { throw new RuntimeException( 'La sesión de borrado no coincide.' ); }
				if ( 'resume' === $operation ) {
					if ( ! $confirmed || ! in_array( $job['status'] ?? '', array( 'running', 'paused' ), true ) ) { throw new RuntimeException( 'Confirma la continuación del borrado.' ); }
					$job['actor'] = get_current_user_id();
					$job['status'] = 'running';
					self::save( $job );
				} elseif ( get_current_user_id() !== (int) ( $job['actor'] ?? 0 ) ) {
					throw new RuntimeException( 'Este borrado pertenece a otro administrador.' );
				} elseif ( 'pause' === $operation ) {
					if ( 'running' === $job['status'] ) { $job['status'] = 'paused'; self::save( $job ); }
				} elseif ( 'batch' === $operation && 'running' === $job['status'] ) {
					$result = self::batch( $job );
					if ( is_wp_error( $result ) ) {
						if ( 'tci_delete_busy' === $result->get_error_code() ) { $job['busy'] = true; }
						else { throw new RuntimeException( $result->get_error_message() ); }
					} else { $job = $result; }
				}
			}
			$error = '';
		} catch ( Throwable $exception ) {
			$error = sanitize_text_field( $exception->getMessage() );
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( 'cleanup_delete' );
		}
		if ( '' !== $error ) { wp_send_json_error( array( 'message' => $error ), 400 ); }
		wp_send_json_success( array( 'job' => $job, 'delay' => TaxoCommerce_Images_Load::delay_ms( 'cleanup' ) ) );
	}

	public static function render( $report ) {
		if ( ! self::allowed() || 'complete' !== ( $report['status'] ?? '' ) || empty( $report['run'] ) ) { return; }
		if ( 2 !== (int) ( $report['delete_policy'] ?? 0 ) ) {
			echo '<p class="notice notice-warning inline">' . esc_html__( 'Para borrar imágenes, ejecuta un nuevo escaneo completo. Los informes anteriores no incluyen las verificaciones de seguridad previas al borrado.', 'taxocommerce-images' ) . '</p>';
			return;
		}
		$job = self::state();
		if ( ( $job['report_run'] ?? '' ) !== $report['run'] ) { $job = array(); }
		$resumable = in_array( $job['status'] ?? '', array( 'running', 'paused' ), true );
		?>
		<div class="notice notice-warning inline" data-tci-delete-run="<?php echo esc_attr( $report['run'] ); ?>" data-tci-delete-token="<?php echo esc_attr( $job['token'] ?? '' ); ?>">
			<p><strong><?php esc_html_e( 'Borrado definitivo de candidatos', 'taxocommerce-images' ); ?></strong></p>
			<p><?php esc_html_e( 'Solo se eliminan imágenes aprobadas en el último escaneo completo. El borrado no vuelve a analizar referencias: si has modificado imágenes, productos o contenidos desde el análisis, realiza otro escaneo antes de borrar. Se conservan los originales de duplicados y los archivos protegidos por el análisis. Mantén esta pestaña abierta; podrás continuar desde el último lote. Realiza una copia de seguridad de Media y de la base de datos.', 'taxocommerce-images' ); ?></p>
			<p><label><input type="checkbox" data-tci-delete-confirm> <?php esc_html_e( 'Tengo una copia de seguridad y autorizo el borrado definitivo.', 'taxocommerce-images' ); ?></label></p>
			<p>
				<button type="button" class="button button-secondary" data-tci-delete-operation="start" <?php disabled( $resumable ); ?>><?php esc_html_e( 'Eliminar imágenes sin uso y duplicadas', 'taxocommerce-images' ); ?></button>
				<button type="button" class="button" data-tci-delete-operation="resume" <?php disabled( ! $resumable ); ?>><?php esc_html_e( 'Continuar borrado', 'taxocommerce-images' ); ?></button>
				<button type="button" class="button" data-tci-delete-pause <?php disabled( ! $resumable ); ?>><?php esc_html_e( 'Pausar borrado', 'taxocommerce-images' ); ?></button>
			</p>
			<p data-tci-delete-progress role="status" aria-live="polite"><?php
				echo esc_html( $job ? sprintf( '%s: %d / %d · eliminadas %d · protegidas %d · errores %d · archivos retirados %s', $job['status'], $job['reviewed'], $job['total'], $job['removed'], $job['protected'], $job['errors'], size_format( $job['saved_bytes'] ) ) : __( 'No se ha iniciado el borrado.', 'taxocommerce-images' ) );
			?></p>
		</div>
		<?php
	}
}
