<?php
/**
 * Persistent, browser-independent processing for TaxoCommerce Images.
 *
 * Cleanup runs via signed, bounded internal requests without WP-Cron.
 * Assignment groups also use signed internal requests; other modes retain native scheduling.
 *
 * @package TaxoCommerceImages
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Images_Background {
	const OPTION = 'taxocommerce_images_background_jobs';
	const HOOK   = 'taxocommerce_images_background_tick';
	const CLEANUP_FALLBACK = 'taxocommerce_images_cleanup_recovery';

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( self::CLEANUP_FALLBACK, array( __CLASS__, 'recover_cleanup' ) );
		add_action( 'wp_ajax_taxocommerce_images_background_control', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_taxocommerce_images_cleanup_worker', array( __CLASS__, 'cleanup_worker' ) );
		add_action( 'wp_ajax_nopriv_taxocommerce_images_cleanup_worker', array( __CLASS__, 'cleanup_worker' ) );
		add_action( 'wp_ajax_taxocommerce_images_assignment_worker', array( __CLASS__, 'assignment_worker' ) );
		add_action( 'wp_ajax_nopriv_taxocommerce_images_assignment_worker', array( __CLASS__, 'assignment_worker' ) );
		add_action( 'init', array( __CLASS__, 'watchdog' ), 99 );
	}

	public static function modes() {
		$modes = array( 'audit', 'labels', 'cleanup', 'optimize', 'webp' );
		foreach ( array_keys( TaxoCommerce_Images_Assignment::scopes() ) as $scope ) {
			$modes[] = 'assignment_' . $scope;
		}
		return $modes;
	}

	/**
	 * Keep each process in its own option to avoid lost updates when two jobs
	 * are controlled concurrently from different browser sessions.
	 */
	private static function all() {
		$jobs = array();
		foreach ( self::modes() as $mode ) {
			$raw = get_option( 'taxocommerce_images_bg_' . sanitize_key( $mode ), array() );
			if ( 'running' !== ( $raw['status'] ?? '' ) ) { continue; }
			$job = self::state( $mode );
			if ( $job ) {
				$jobs[ $mode ] = $job;
			}
		}
		return $jobs;
	}

	/** An independent cancellation record cannot be overwritten by a late checkpoint. */
	private static function stop_option( $mode, $run ) {
		return 'taxocommerce_images_stop_' . sanitize_key( $mode ) . '_' . md5( (string) $run );
	}

	public static function is_stopped( $mode, $run ) {
		if ( '' === (string) $run ) { return false; }
		$key = self::stop_option( $mode, $run );
		wp_cache_delete( $key, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return (bool) get_option( $key, false );
	}

	public static function state( $mode ) {
		$job = get_option( 'taxocommerce_images_bg_' . sanitize_key( (string) $mode ), array() );
		$job = is_array( $job ) ? $job : array();
		if ( $job && 'stopped' !== ( $job['status'] ?? '' ) && ( self::is_stopped( $mode, $job['run'] ?? '' )
			|| self::is_stopped( $mode, $job['scan_run'] ?? '' ) ) ) {
			$job['status'] = 'stopped';
		}
		return $job;
	}

	private static function save( $mode, $job ) {
		update_option( 'taxocommerce_images_bg_' . sanitize_key( (string) $mode ), $job, false );
	}

	/** Administrative view: include a persisted scan even without a worker record. */
	public static function process_state( $mode ) {
		$job = self::fresh_job( $mode );
		$scan = self::report_state( $mode );
		$run = (string) ( $scan['run'] ?? '' );
		if ( '' === $run ) { return $job; }
		$same = $job && ( empty( $job['scan_run'] ) || $run === $job['scan_run'] );
		if ( ! $same || ( 'running' === ( $scan['status'] ?? '' ) && ! in_array( $job['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) ) {
			$job = array( 'mode' => $mode, 'status' => $scan['status'] ?? '', 'orphaned' => 'running' === ( $scan['status'] ?? '' ) );
		}
		if ( self::assignment_mode( $mode ) ) {
			$job = self::sync_assignment( $job, $scan );
		} else {
			$job['scan_run'] = $run;
			$job['processed'] = absint( $scan['scanned'] ?? 0 );
			$job['total'] = absint( $scan['total'] ?? 0 );
			if ( isset( $scan['counts'] ) ) { $job['counts'] = $scan['counts']; }
		}
		// The scan UUID, not the replaceable worker UUID, identifies the report in both admin screens.
		$job['run'] = $run;
		if ( in_array( $scan['status'] ?? '', array( 'complete', 'completed', 'stopped' ), true ) ) {
			$job['status'] = 'completed' === $scan['status'] ? 'complete' : $scan['status'];
		}
		$job['last_batch'] = TaxoCommerce_Images_Load::last_sample( $mode );
		if ( 'stopped' === ( $job['status'] ?? '' ) ) { $job['message'] = __( 'Proceso detenido. Se conservan los resultados guardados.', 'taxocommerce-images' ); }
		if ( ! empty( $job['orphaned'] ) ) {
			$job['message'] = __( 'Escaneo guardado sin ejecutor activo. Puedes reanudarlo o detenerlo.', 'taxocommerce-images' );
		}
		return $job;
	}

	/**
	 * Register a job after its existing scan state has been initialized.
	 * Only optimize/webp use their own ID snapshot and results.
	 */
	public static function start( $mode, $actor_id ) {
		$mode = sanitize_key( (string) $mode );
		if ( ! in_array( $mode, self::modes(), true ) ) {
			return new WP_Error( 'tci_background_mode', __( 'Proceso de imágenes no válido.', 'taxocommerce-images' ) );
		}
		$actor_id = absint( $actor_id );
		if ( ! $actor_id || ! user_can( $actor_id, 'manage_options' )
			|| ( in_array( $mode, array( 'optimize', 'webp' ), true ) && ! user_can( $actor_id, 'upload_files' ) ) ) {
			return new WP_Error( 'tci_background_access', __( 'Administrador sin permisos para ejecutar el proceso.', 'taxocommerce-images' ) );
		}
		if ( self::assignment_mode( $mode ) ) {
			return self::start_assignment( $mode, $actor_id );
		}
		$old = self::fresh_job( $mode );
		$scan = self::report_state( $mode );
		$scan_run = (string) ( $scan['run'] ?? '' );
		$is_report = in_array( $mode, array( 'audit', 'labels', 'cleanup' ), true );
		if ( $is_report && ( 'running' !== ( $scan['status'] ?? '' ) || '' === $scan_run ) ) {
			return new WP_Error( 'tci_scan_inactive', __( 'No hay un escaneo activo.', 'taxocommerce-images' ) );
		}
		$same = ! $is_report || empty( $old['scan_run'] ) || $scan_run === $old['scan_run'];
		if ( 'running' === ( $old['status'] ?? '' ) && $same ) {
			if ( $is_report && empty( $old['scan_run'] ) ) {
				$old['scan_run'] = $scan_run;
				self::save( $mode, $old );
			}
			if ( 'cleanup' === $mode ) { self::dispatch_cleanup( $old ); }
			return $old;
		}
		global $wpdb;
		$total = 0;
		$max = 0;
		if ( in_array( $mode, array( 'optimize', 'webp' ), true ) ) {
			$mimes = 'webp' === $mode
				? array( 'image/jpeg', 'image/png' )
				: array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' );
			$marks = implode( ',', array_fill( 0, count( $mimes ), '%s' ) );
			$sql = "SELECT COUNT(*) AS total, COALESCE(MAX(ID),0) AS max_id FROM %i WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ($marks)";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compute a live MIME-filtered count and maximum ID for an independent job snapshot; not a reusable cacheable query. Prepared statements and native cache invalidation verified; $sql is constructed with allowlisted MIME placeholders; all values and table identifiers are prepared.
			$rows = $wpdb->get_row( $wpdb->prepare( $sql, array_merge( array( $wpdb->posts ), $mimes ) ), ARRAY_A );
			$total = absint( $rows['total'] ?? 0 );
			$max = absint( $rows['max_id'] ?? 0 );
		}
		// A paused scan resumes from its saved cursor; completed/stopped
		// mutation jobs require an explicit fresh start.
		$resume = in_array( (string) ( $old['status'] ?? '' ), array( 'paused', 'error' ), true )
			&& $same;
		$job = $resume ? $old : array(
			'mode' => $mode,
			'run' => wp_generate_uuid4(),
			'actor' => $actor_id,
			'status' => 'running',
			'cursor' => 0,
			'total' => $total,
			'max_id' => $max,
			'processed' => 0,
			'changed' => 0,
			'errors' => array(),
			'started_at' => current_time( 'mysql' ),
			'last_tick' => 0,
		);
		$job['actor'] = $actor_id;
		$job['status'] = 'running';
		$job['next_run'] = time() + ( 'cleanup' === $mode ? 2 : 0 );
		if ( $is_report ) {
			$job['scan_run'] = $scan_run;
			$job['processed'] = absint( $scan['scanned'] ?? 0 );
			$job['total'] = absint( $scan['total'] ?? 0 );
		}
		self::save( $mode, $job );
		if ( 'cleanup' === $mode ) {
			self::dispatch_cleanup( $job );
		} else {
			self::schedule( 0 );
		}
		return $job;
	}

	/**
	 * Run only the current read-only cleanup scan. This signed URL cannot
	 * start a scan, delete files, or mutate arbitrary WordPress content.
	 */
	private static function cleanup_signature( $run, $scan, $due ) {
		return hash_hmac( 'sha256', implode( '|', array( 'images-cleanup', $run, $scan, (string) $due ) ), wp_salt( 'auth' ) );
	}

	private static function matches_cleanup( $job, $run, $scan, $due ) {
		return 'running' === ( $job['status'] ?? '' ) && '' !== $run && '' !== $scan
			&& $run === ( $job['run'] ?? '' ) && $scan === ( $job['scan_run'] ?? '' )
			&& $due === absint( $job['next_run'] ?? 0 );
	}

	/** One native recovery event, not a recurrent schedule or a second scanner. */
	private static function arm_cleanup_recovery() {
		if ( ! wp_next_scheduled( self::CLEANUP_FALLBACK ) ) {
			wp_schedule_single_event( time() + 45, self::CLEANUP_FALLBACK );
		}
	}

	public static function recover_cleanup() {
		$job = self::fresh_job( 'cleanup' );
		if ( 'running' !== ( $job['status'] ?? '' ) ) { return; }
		self::tick( 'cleanup' );
		$job = self::fresh_job( 'cleanup' );
		if ( 'running' === ( $job['status'] ?? '' ) ) {
			self::dispatch_cleanup( $job );
			self::arm_cleanup_recovery();
		}
	}

	private static function dispatch_cleanup( $job ) {
		if ( 'running' !== ( $job['status'] ?? '' ) || empty( $job['run'] )
			|| ! TaxoCommerce_Images_Maintenance::lock( 'dispatch_cleanup' ) ) { return; }
		try {
			$live = self::fresh_job( 'cleanup' );
			$scan = TaxoCommerce_Images_Maintenance::fresh_state( 'cleanup' );
			$run = (string) ( $live['run'] ?? '' );
			$scan_run = (string) ( $live['scan_run'] ?? '' );
			$due = absint( $live['next_run'] ?? 0 );
			if ( $run !== $job['run'] || ! self::matches_cleanup( $live, $run, $scan_run, $due )
				|| $scan_run !== ( $scan['run'] ?? '' ) || 'running' !== ( $scan['status'] ?? '' ) ) { return; }
			self::arm_cleanup_recovery();
			$key = self::dispatch_option( 'cleanup' );
			wp_cache_delete( $key, 'options' );
			$last = get_option( $key, array() );
			if ( $run === ( $last['run'] ?? '' ) && $due === (int) ( $last['due'] ?? -1 )
				&& time() - absint( $last['at'] ?? 0 ) < 5 ) { return; }
			$record = array( 'run' => $run, 'due' => $due, 'at' => time(), 'error' => '' );
			update_option( $key, $record, false );
			$response = wp_remote_post(
				admin_url( 'admin-ajax.php' ),
				array(
					'timeout' => 1,
					'blocking' => false,
					'redirection' => 0,
					'body' => array(
						'action' => 'taxocommerce_images_cleanup_worker',
						'run' => $run,
						'scan_run' => $scan_run,
						'due' => $due,
						'signature' => self::cleanup_signature( $run, $scan_run, $due ),
					),
				)
			);
			if ( is_wp_error( $response ) ) {
				$record['error'] = sanitize_text_field( $response->get_error_message() );
				update_option( $key, $record, false );
			}
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( 'dispatch_cleanup' );
		}
	}

	/** Signed, run- and batch-bound read-only continuation. */
	public static function cleanup_worker() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Server-secret HMAC binds the saved run, report UUID and due time before any work.
		$run = isset( $_POST['run'] ) && is_scalar( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
		$scan = isset( $_POST['scan_run'] ) && is_scalar( $_POST['scan_run'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_run'] ) ) : '';
		$due = isset( $_POST['due'] ) && is_scalar( $_POST['due'] ) ? absint( $_POST['due'] ) : 0;
		$signature = isset( $_POST['signature'] ) && is_scalar( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! hash_equals( self::cleanup_signature( $run, $scan, $due ), $signature )
			|| ! self::matches_cleanup( self::fresh_job( 'cleanup' ), $run, $scan, $due )
			|| $scan !== ( TaxoCommerce_Images_Maintenance::fresh_state( 'cleanup' )['run'] ?? '' ) ) {
			status_header( 403 );
			wp_die();
		}
		if ( $due > time() ) { sleep( min( 15, $due - time() ) ); }
		if ( ! self::tick( 'cleanup', $run, $scan, $due ) ) {
			sleep( 5 );
			$live = self::fresh_job( 'cleanup' );
			if ( self::matches_cleanup( $live, $run, $scan, $due ) ) { self::dispatch_cleanup( $live ); }
		}
		wp_die();
	}

	/** Only registered assignment groups are valid loopback targets. */
	private static function assignment_mode( $mode ) {
		return 0 === strpos( (string) $mode, 'assignment_' ) && in_array( $mode, self::modes(), true );
	}

	private static function assignment_scan( $mode ) {
		return TaxoCommerce_Images_Assignment::assignment_state( substr( $mode, strlen( 'assignment_' ) ), true );
	}

	private static function report_state( $mode ) {
		if ( self::assignment_mode( $mode ) ) { return self::assignment_scan( $mode ); }
		if ( in_array( $mode, array( 'labels', 'cleanup' ), true ) ) { return TaxoCommerce_Images_Maintenance::fresh_state( $mode ); }
		if ( 'audit' === $mode ) { return ( new TaxoCommerce_Images_Audit() )->state( true ); }
		return array();
	}

	private static function fresh_job( $mode ) {
		wp_cache_delete( 'taxocommerce_images_bg_' . sanitize_key( $mode ), 'options' );
		return self::state( $mode );
	}

	private static function sync_assignment( $job, $scan ) {
		$job['scan_run'] = (string) ( $scan['run'] ?? '' );
		$job['processed'] = absint( $scan['seen'] ?? 0 );
		$job['total'] = absint( $scan['total'] ?? 0 );
		$job['changed'] = absint( $scan['assigned'] ?? 0 );
		// Older runs have no source breakdown; do not invent one.
		if ( isset( $scan['assigned_media'], $scan['assigned_supplier'] ) ) {
			$job['assigned_media'] = absint( $scan['assigned_media'] );
			$job['assigned_supplier'] = absint( $scan['assigned_supplier'] );
		}
		$job['remaining'] = absint( $scan['remaining'] ?? 0 );
		$job['cursor'] = absint( $scan['cursor'] ?? 0 );
		return $job;
	}

	/** Adopt an active persisted scan, preserving its cursor on resume. */
	private static function start_assignment( $mode, $actor_id ) {
		$scan = self::assignment_scan( $mode );
		if ( 'running' !== ( $scan['status'] ?? '' ) || empty( $scan['run'] ) ) {
			return new WP_Error( 'tci_assignment_inactive', 'No hay una asignación activa.' );
		}
		$old = self::fresh_job( $mode );
		$same = empty( $old['scan_run'] ) || $old['scan_run'] === $scan['run'];
		if ( $same && 'running' === ( $old['status'] ?? '' ) && ! empty( $old['scan_run'] ) ) {
			self::dispatch_assignment( $mode );
			return $old;
		}
		$job = self::sync_assignment( array(
			'mode' => $mode,
			'run' => wp_generate_uuid4(),
			'actor' => $actor_id,
			'status' => 'running',
			'failures' => 0,
			'started_at' => $scan['started_at'] ?? current_time( 'mysql' ),
			'last_tick' => 0,
			'next_run' => time(),
		), $scan );
		self::save( $mode, $job );
		self::dispatch_assignment( $mode );
		return $job;
	}

	private static function assignment_signature( $mode, $run, $scan_run, $due ) {
		return hash_hmac( 'sha256', implode( '|', array( 'images-assignment', $mode, $run, $scan_run, (string) $due ) ), wp_salt( 'auth' ) );
	}

	private static function dispatch_option( $mode ) {
		return 'taxocommerce_images_dispatch_' . sanitize_key( $mode );
	}

	/** Dispatch a bounded continuation of an already authorized run, never a new scan. */
	private static function dispatch_assignment( $mode ) {
		if ( ! self::assignment_mode( $mode ) || ! TaxoCommerce_Images_Maintenance::lock( 'dispatch_' . $mode ) ) {
			return;
		}
		try {
			$job = self::fresh_job( $mode );
			$scan = self::assignment_scan( $mode );
			if ( 'running' !== ( $job['status'] ?? '' ) || 'running' !== ( $scan['status'] ?? '' )
				|| empty( $job['run'] ) || empty( $job['scan_run'] ) || 'running' !== ( $scan['status'] ?? '' ) || $job['scan_run'] !== ( $scan['run'] ?? '' ) ) {
				return;
			}
			$run = (string) $job['run'];
			$scan_run = (string) $job['scan_run'];
			$due = absint( $job['next_run'] ?? 0 );
			$key = self::dispatch_option( $mode );
			wp_cache_delete( $key, 'options' );
			$last = get_option( $key, array() );
			if ( $run === ( $last['run'] ?? '' ) && $due === (int) ( $last['due'] ?? -1 )
				&& time() - absint( $last['at'] ?? 0 ) < 5 ) {
				return;
			}
			$record = array( 'run' => $run, 'due' => $due, 'at' => time(), 'error' => '' );
			update_option( $key, $record, false );
			$response = wp_remote_post(
				admin_url( 'admin-ajax.php' ),
				array(
					'timeout' => 1,
					'blocking' => false,
					'redirection' => 0,
					'body' => array(
						'action' => 'taxocommerce_images_assignment_worker',
						'mode' => $mode,
						'run' => $run,
						'scan_run' => $scan_run,
						'due' => $due,
						'signature' => self::assignment_signature( $mode, $run, $scan_run, $due ),
					),
				)
			);
			if ( is_wp_error( $response ) ) {
				$record['error'] = sanitize_text_field( $response->get_error_message() );
				update_option( $key, $record, false );
			}
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( 'dispatch_' . $mode );
		}
	}

	private static function matches_assignment( $mode, $job, $run, $scan_run, $due ) {
		return self::assignment_mode( $mode ) && 'running' === ( $job['status'] ?? '' )
			&& '' !== $run && '' !== $scan_run && $run === ( $job['run'] ?? '' )
			&& $scan_run === ( $job['scan_run'] ?? '' )
			&& $due === absint( $job['next_run'] ?? 0 );
	}

	/** Signed, run- and batch-bound continuation. No client-supplied actor or content IDs. */
	public static function assignment_worker() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Server continuation authenticated by HMAC and the current saved job/run/due; no browser action.
		$mode = isset( $_POST['mode'] ) && is_scalar( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$run = isset( $_POST['run'] ) && is_scalar( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
		$scan_run = isset( $_POST['scan_run'] ) && is_scalar( $_POST['scan_run'] ) ? sanitize_text_field( wp_unslash( $_POST['scan_run'] ) ) : '';
		$due = isset( $_POST['due'] ) && is_scalar( $_POST['due'] ) ? absint( $_POST['due'] ) : 0;
		$signature = isset( $_POST['signature'] ) && is_scalar( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! self::assignment_mode( $mode )
			|| ! hash_equals( self::assignment_signature( $mode, $run, $scan_run, $due ), $signature )
			|| ! self::matches_assignment( $mode, self::fresh_job( $mode ), $run, $scan_run, $due )
			|| $scan_run !== ( self::assignment_scan( $mode )['run'] ?? '' ) ) {
			status_header( 403 );
			wp_die();
		}
		if ( $due > time() ) {
			sleep( min( 15, $due - time() ) );
		}
		// Recheck after the delay, inside the worker lock. A replay cannot advance a newer batch.
		if ( ! self::tick( $mode, $run, $scan_run, $due ) ) {
			// A concurrent Images job may own the global lock. Back off and re-arm only
			// this same still-active batch; the dispatcher deduplicates retries.
			sleep( 5 );
			if ( self::matches_assignment( $mode, self::fresh_job( $mode ), $run, $scan_run, $due ) ) {
				self::dispatch_assignment( $mode );
			}
		}
		wp_die();
	}

	private static function schedule( $delay ) {
		$at = time() + max( 0, (int) $delay );
		$existing = wp_next_scheduled( self::HOOK );
		if ( $existing && $existing <= $at ) {
			return;
		}
		if ( $existing ) {
			wp_unschedule_event( $existing, self::HOOK );
		}
		wp_schedule_single_event( $at, self::HOOK );
		if ( $at <= time() && function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron( time() );
		}
	}

	/** Re-arm a missing cron event if another WordPress request is available. */
	public static function watchdog() {
		$soonest = null;
		foreach ( self::all() as $job ) {
			if ( 'running' !== ( $job['status'] ?? '' ) ) {
				continue;
			}
			$next = absint( $job['next_run'] ?? 0 );
			$mode = (string) ( $job['mode'] ?? '' );
			if ( self::assignment_mode( $mode ) ) {
				// Migrate old cron-backed running jobs without resetting the scan.
				if ( empty( $job['scan_run'] ) && ! wp_doing_ajax() ) {
					self::start( $mode, absint( $job['actor'] ?? 0 ) );
				} elseif ( ! wp_doing_ajax() && time() >= $next ) {
					$dispatch = get_option( self::dispatch_option( $mode ), array() );
					if ( time() - absint( $dispatch['at'] ?? 0 ) >= 20 ) {
						self::dispatch_assignment( $mode );
					}
				}
				continue;
			}
			if ( 'cleanup' === $mode ) {
				// Upgrade old persisted jobs without discarding their Media cursor.
				if ( empty( $job['scan_run'] ) ) {
					$scan = TaxoCommerce_Images_Maintenance::fresh_state( 'cleanup' );
					if ( 'running' === ( $scan['status'] ?? '' ) && ! empty( $scan['run'] ) ) {
						$job['scan_run'] = (string) $scan['run'];
						$job['processed'] = absint( $scan['scanned'] ?? 0 );
						$job['total'] = absint( $scan['total'] ?? 0 );
						self::save( 'cleanup', $job );
					}
				}
				$dispatch = get_option( self::dispatch_option( 'cleanup' ), array() );
				if ( ! wp_doing_ajax() && time() >= $next
					&& time() - absint( $dispatch['at'] ?? 0 ) >= 20 ) {
					self::dispatch_cleanup( $job );
				}
				continue;
			}
			$soonest = null === $soonest ? $next : min( $soonest, $next );
		}
		if ( null !== $soonest && ! wp_next_scheduled( self::HOOK ) ) {
			self::schedule( max( 0, $soonest - time() ) );
		}
	}

	/**
	 * One bounded chunk per cron tick. The actor is checked again before
	 * executing and the former current user is always restored.
	 */
	public static function tick( $only_mode = '', $expected_run = '', $expected_scan = '', $expected_due = 0 ) {
		if ( '' !== $only_mode && 'cleanup' !== $only_mode && ! self::assignment_mode( $only_mode ) ) {
			return false;
		}
		$assignment = self::assignment_mode( $only_mode );
		$claimed_assignment = false;
		$claimed_cleanup = false;
		if ( ! TaxoCommerce_Images_Maintenance::lock( 'background_worker' ) ) {
			if ( '' === $only_mode ) {
				self::schedule( 15 );
			}
			return false;
		}
		$previous_user = get_current_user_id();
		try {
			$jobs = self::all();
			$selected = '';
			$soonest = null;
			foreach ( $jobs as $mode => $job ) {
				if ( ( '' === $only_mode && ( 'cleanup' === $mode || self::assignment_mode( $mode ) ) )
					|| ( '' !== $only_mode && $only_mode !== $mode ) ) {
					continue;
				}
				if ( 'running' !== ( $job['status'] ?? '' ) ) {
					continue;
				}
				$next = absint( $job['next_run'] ?? 0 );
				if ( $next <= time() && ( '' === $selected || $next < absint( $jobs[ $selected ]['next_run'] ?? 0 ) ) ) {
					$selected = $mode;
				}
				$soonest = null === $soonest ? $next : min( $soonest, $next );
			}
			if ( '' === $selected ) {
				if ( 'cleanup' === $only_mode ) { return false; }
				if ( '' === $only_mode && null !== $soonest ) {
					self::schedule( max( 1, $soonest - time() ) );
				}
				return;
			}
			$job = self::fresh_job( $selected );
			if ( 'running' !== ( $job['status'] ?? '' ) ) { return false; }
			if ( 'cleanup' === $selected ) {
				$scan = TaxoCommerce_Images_Maintenance::fresh_state( 'cleanup' );
				if ( 'running' !== ( $job['status'] ?? '' ) || empty( $job['scan_run'] )
					|| 'running' !== ( $scan['status'] ?? '' ) || $job['scan_run'] !== ( $scan['run'] ?? '' ) || absint( $job['next_run'] ?? 0 ) > time()
					|| ( '' !== $expected_run && ! self::matches_cleanup( $job, $expected_run, $expected_scan, $expected_due ) ) ) { return false; }
				$claimed_cleanup = true;
			}
			if ( $assignment ) {
				$scan = self::assignment_scan( $selected );
				if ( 'running' !== ( $job['status'] ?? '' ) || empty( $job['scan_run'] )
					|| 'running' !== ( $scan['status'] ?? '' ) || $job['scan_run'] !== ( $scan['run'] ?? '' )
					|| absint( $job['next_run'] ?? 0 ) > time()
					|| ( '' !== $expected_run && ! self::matches_assignment( $selected, $job, $expected_run, $expected_scan, $expected_due ) ) ) {
					return false;
				}
				$claimed_assignment = true;
			}
			if ( in_array( $selected, array( 'audit', 'labels' ), true ) ) {
				$scan = self::report_state( $selected );
				if ( 'running' !== ( $scan['status'] ?? '' ) || empty( $scan['run'] )
					|| ( ! empty( $job['scan_run'] ) && $job['scan_run'] !== $scan['run'] ) ) {
					$job['status'] = 'stopped' === ( $scan['status'] ?? '' ) ? 'stopped' : 'complete';
					self::save( $selected, $job );
					return false;
				}
				$job['scan_run'] = $scan['run'];
				self::save( $selected, $job );
			}
			$actor = absint( $job['actor'] ?? 0 );
			if ( ! user_can( $actor, 'manage_options' )
				|| ( in_array( $selected, array( 'optimize', 'webp' ), true ) && ! user_can( $actor, 'upload_files' ) ) ) {
				$job['status'] = 'error';
				$job['message'] = __( 'El administrador ya no dispone de permisos.', 'taxocommerce-images' );
				self::save( $selected, $job );
				return;
			}
			wp_set_current_user( $actor );
			try {
				$result = self::chunk( $selected, $job );
				if ( is_wp_error( $result ) ) {
					if ( in_array( $result->get_error_code(), array( 'tci_audit_background_busy', 'tci_background_assignment_busy', 'tci_mutation_busy', 'tci_busy' ), true ) ) {
						$job['message'] = __( 'Otro lote está activo. Se reintentará.', 'taxocommerce-images' );
					} else {
						throw new RuntimeException( $result->get_error_message() );
					}
				} else {
					$job = $result;
					$job['failures'] = 0;
				}
			} catch ( Throwable $error ) {
				$job['failures'] = absint( $job['failures'] ?? 0 ) + 1;
				$job['message'] = sanitize_text_field( $error->getMessage() );
				if ( $job['failures'] >= 3 ) {
					$job['status'] = 'error';
				}
			}
			// A pause/stop (or new run) can be requested while the chunk runs.
			// Never overwrite a more recent administrator decision.
			$live = self::fresh_job( $selected );
			if ( ! empty( $live['run'] ) && $live['run'] !== ( $job['run'] ?? '' ) ) {
				return;
			}
			if ( in_array( (string) ( $live['status'] ?? '' ), array( 'paused', 'stopped' ), true ) ) {
				$job['status'] = $live['status'];
			}
			$job['last_tick'] = time();
			$delay = max( 1, (int) ceil( TaxoCommerce_Images_Load::delay_ms( $selected ) / 1000 ) );
			$job['next_run'] = time() + $delay;
			self::save( $selected, $job );
			$next = null;
			foreach ( self::all() as $item ) {
				if ( 'cleanup' === (string) ( $item['mode'] ?? '' ) || self::assignment_mode( $item['mode'] ?? '' )
					|| 'running' !== ( $item['status'] ?? '' ) ) {
					continue;
				}
				$when = absint( $item['next_run'] ?? time() );
				$next = null === $next ? $when : min( $next, $when );
			}
			if ( '' === $only_mode && null !== $next ) {
				self::schedule( max( 1, $next - time() ) );
			}
		} finally {
			wp_set_current_user( $previous_user );
			TaxoCommerce_Images_Maintenance::unlock( 'background_worker' );
			if ( 'cleanup' === $only_mode && $claimed_cleanup ) {
				$latest = self::fresh_job( 'cleanup' );
				if ( 'running' === ( $latest['status'] ?? '' ) ) {
					self::dispatch_cleanup( $latest );
				}
			} elseif ( $assignment && $claimed_assignment ) {
				self::dispatch_assignment( $only_mode );
			} elseif ( ! $assignment ) {
				self::watchdog();
			}
		}
		return true;
	}

	private static function chunk( $mode, $job ) {
		if ( 'audit' === $mode ) {
			$audit = new TaxoCommerce_Images_Audit();
			$state = $audit->run_background_batch();
			if ( is_wp_error( $state ) ) {
				return $state;
			}
			$job['processed'] = absint( $state['scanned'] ?? 0 );
			$job['total'] = absint( $state['total'] ?? 0 );
			if ( 'completed' === ( $state['status'] ?? '' ) ) {
				$job['status'] = 'complete';
			}
			return $job;
		}
		if ( in_array( $mode, array( 'labels', 'cleanup' ), true ) ) {
			if ( ! TaxoCommerce_Images_Maintenance::lock( $mode ) ) {
				return new WP_Error( 'tci_busy', 'El proceso ya está ejecutándose.' );
			}
			try {
				$measurement = TaxoCommerce_Images_Load::begin();
				$before = TaxoCommerce_Images_Maintenance::fresh_state( $mode );
				if ( 'cleanup' === $mode && ( $job['scan_run'] ?? '' ) !== ( $before['run'] ?? '' ) ) {
					return new WP_Error( 'tci_cleanup_stale', 'El informe ha cambiado.' );
				}
				$state = TaxoCommerce_Images_Maintenance::scan( $mode );
				if ( is_wp_error( $state ) ) {
					return $state;
				}
				$job['last_batch'] = TaxoCommerce_Images_Load::finish( $mode, $measurement, max( 0, absint( $state['scanned'] ?? 0 ) - absint( $before['scanned'] ?? 0 ) ) );
				$job['processed'] = absint( $state['scanned'] ?? 0 );
				$job['total'] = absint( $state['total'] ?? 0 );
				if ( 'complete' === ( $state['status'] ?? '' ) ) {
					$job['status'] = 'complete';
				}
			} finally {
				TaxoCommerce_Images_Maintenance::unlock( $mode );
			}
			return $job;
		}
		if ( 0 === strpos( $mode, 'assignment_' ) ) {
			$scope = substr( $mode, strlen( 'assignment_' ) );
			$state = TaxoCommerce_Images_Assignment::run_background_batch( $scope, (string) ( $job['scan_run'] ?? '' ) );
			if ( is_wp_error( $state ) ) {
				return $state;
			}
			$job = self::sync_assignment( $job, $state );
			$job['last_batch'] = TaxoCommerce_Images_Load::last_sample( $mode );
			$job['message'] = (string) ( $state['message'] ?? '' );
			if ( 'stopped' === ( $state['status'] ?? '' ) ) {
				$job['status'] = 'stopped';
			} elseif ( 'complete' === ( $state['status'] ?? '' ) ) {
				$job['status'] = 'complete';
			}
			return $job;
		}
		if ( ! in_array( $mode, array( 'optimize', 'webp' ), true ) ) {
			return new WP_Error( 'tci_mode', 'Modo no compatible.' );
		}
		if ( ! TaxoCommerce_Images_Maintenance::lock( 'mutation' ) ) {
			return new WP_Error( 'tci_mutation_busy', 'Otro trabajo está modificando las imágenes.' );
		}
		try {
			global $wpdb;
			$mimes = 'webp' === $mode
				? array( 'image/jpeg', 'image/png' )
				: array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' );
			$marks = implode( ',', array_fill( 0, count( $mimes ), '%s' ) );
			$sql = "SELECT ID FROM %i WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type IN ($marks) AND ID > %d AND ID <= %d ORDER BY ID ASC LIMIT 1";
			$priority = TaxoCommerce_Images_Load::priority( $mode );
			$budget = array( 1 => 3, 2 => 5, 3 => 7, 4 => 10, 5 => 14 )[ $priority ];
			$php_limit = (int) ini_get( 'max_execution_time' );
			if ( $php_limit > 0 ) {
				$budget = min( $budget, max( 1, $php_limit - 8 ) );
			}
			$deadline = microtime( true ) + $budget;
			$maximum = min( 40, TaxoCommerce_Images_Load::batch_size( $mode ) );
			$processed = 0;
			$measure = TaxoCommerce_Images_Load::begin();
			while ( $processed < $maximum ) {
				if ( $processed > 0 && microtime( true ) >= $deadline ) {
					break;
				}
				$memory = TaxoCommerce_Images_Load::memory_percent();
				if ( $processed > 0 && null !== $memory && $memory >= 78 ) {
					break;
				}
				$live = self::fresh_job( $mode );
				if ( ( $live['run'] ?? '' ) !== ( $job['run'] ?? '' ) ) { return $job; }
				if ( in_array( (string) ( $live['status'] ?? '' ), array( 'paused', 'stopped' ), true ) ) {
					$job['status'] = $live['status'];
					break;
				}
				$params = array_merge(
					array( $wpdb->posts ), $mimes,
					array( absint( $job['cursor'] ?? 0 ), absint( $job['max_id'] ?? 0 ) )
				);
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Use a freshly prepared cursor query to claim the next pending attachment; cached IDs risk duplicate or skipped work. Prepared statements and native cache invalidation verified; SQL identifiers and values are prepared; MIME types are a closed allowlist.
				$id = absint( $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) );
				if ( ! $id ) {
					$job['status'] = 'complete';
					break;
				}
				$item = 'webp' === $mode
					? taxocommerce_images_webp_process_attachment( $id )
					: taxocommerce_images_optimizer_process_attachment( $id );
				$job['cursor'] = $id;
				++$job['processed'];
				++$processed;
				$job['changed'] = absint( $job['changed'] ?? 0 )
					+ absint( $item[ 'webp' === $mode ? 'converted' : 'optimized' ] ?? 0 );
				if ( ! empty( $item['errors'] ) ) {
					$job['errors'] = array_slice(
						array_merge( (array) ( $job['errors'] ?? array() ), (array) $item['errors'] ), -30
					);
				}
				// Persist after each image: a failed PHP request must not lose
				// successful file transformations or restart from the first item.
				self::save( $mode, $job );
			}
			TaxoCommerce_Images_Load::finish( $mode, $measure, $processed );
			return $job;
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( 'mutation' );
		}
	}

	/** Cooperative, generation-bound cancellation; never release another worker's lock. */
	public static function stop( $mode, $expected_run = '' ) {
		if ( ! in_array( $mode, self::modes(), true ) ) { return false; }
		$state = self::process_state( $mode );
		$run = (string) ( $state['run'] ?? '' );
		if ( '' === $run || ( '' !== $expected_run && ( ! hash_equals( $run, $expected_run ) || ! in_array( $state['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) ) ) { return false; }
		if ( ! add_option( self::stop_option( $mode, $run ), 1, '', false ) && ! self::is_stopped( $mode, $run ) ) { return false; }
		// For legacy jobs that lack a scan UUID, suppress their exact worker generation too.
		$job = self::fresh_job( $mode );
		if ( ! empty( $job['run'] ) && empty( $job['scan_run'] ) && $run !== $job['run'] && $run === ( self::report_state( $mode )['run'] ?? '' ) ) {
			add_option( self::stop_option( $mode, $job['run'] ), 1, '', false );
		}
		$latest = self::process_state( $mode );
		return $run === ( $latest['run'] ?? '' ) && 'stopped' === ( $latest['status'] ?? '' );
	}

	public static function ajax() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'Sin permisos.' ), 403 );
		}
		check_ajax_referer( 'taxocommerce_images_background', 'nonce' );
		$mode = isset( $_POST['mode'] ) && is_scalar( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$operation = isset( $_POST['operation'] ) && is_scalar( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'status';
		if ( ! in_array( $mode, self::modes(), true ) || ! in_array( $operation, array( 'status', 'start', 'pause', 'resume', 'stop', 'drive' ), true ) ) {
			wp_send_json_error( array( 'message' => 'Operación no válida.' ), 400 );
		}
		$job = self::fresh_job( $mode );
		$effective = self::process_state( $mode );
		$expected = isset( $_POST['run'] ) && is_scalar( $_POST['run'] ) ? sanitize_text_field( wp_unslash( $_POST['run'] ) ) : '';
		if ( 'stop' === $operation ) {
			if ( '' === $expected || ! in_array( $effective['status'] ?? '', array( 'running', 'paused', 'error' ), true ) || ! self::stop( $mode, $expected ) ) {
				wp_send_json_error( array( 'message' => __( 'La ejecución ha cambiado o ya no se puede detener. Actualiza el estado.', 'taxocommerce-images' ) ), 409 );
			}
		} elseif ( in_array( $operation, array( 'pause', 'resume' ), true ) && '' !== $expected && $expected !== ( $effective['run'] ?? '' ) ) {
			wp_send_json_error( array( 'message' => __( 'La ejecución ha cambiado. Actualiza el estado.', 'taxocommerce-images' ) ), 409 );
		} elseif ( 'resume' === $operation && ! empty( $effective['orphaned'] ) ) {
			$job = self::start( $mode, get_current_user_id() );
		} elseif ( 'drive' === $operation ) {
			if ( 'cleanup' !== $mode && ! self::assignment_mode( $mode ) ) {
				wp_send_json_error( array( 'message' => 'Operación no disponible para este proceso.' ), 400 );
			}
			if ( 'running' === ( $job['status'] ?? '' ) && empty( $effective['orphaned'] ) ) {
				if ( self::assignment_mode( $mode ) && empty( $job['scan_run'] ) ) {
					self::start( $mode, absint( $job['actor'] ?? 0 ) );
				}
				self::tick( $mode );
			}
			$job = 'cleanup' === $mode ? self::fresh_job( $mode ) : self::state( $mode );
		} elseif ( 'start' === $operation ) {
			if ( ! in_array( $mode, array( 'optimize', 'webp' ), true ) ) {
				wp_send_json_error( array( 'message' => 'Inicia este análisis desde su botón habitual.' ), 400 );
			}
			$job = self::start( $mode, get_current_user_id() );
		} elseif ( 'resume' === $operation && ! $job && ! in_array( $mode, array( 'optimize', 'webp' ), true ) ) {
			// Adopt a previously started scan rather than restarting its cursor.
			$existing = array();
			if ( 'audit' === $mode ) {
				$existing = ( new TaxoCommerce_Images_Audit() )->state();
			} elseif ( in_array( $mode, array( 'labels', 'cleanup' ), true ) ) {
				$existing = TaxoCommerce_Images_Maintenance::state( $mode );
			} elseif ( 0 === strpos( $mode, 'assignment_' ) ) {
				$existing = TaxoCommerce_Images_Assignment::assignment_state( substr( $mode, strlen( 'assignment_' ) ) );
			}
			if ( 'running' !== ( $existing['status'] ?? '' ) ) {
				wp_send_json_error( array( 'message' => 'No hay un proceso interrumpido que reanudar.' ), 400 );
			}
			$job = self::start( $mode, get_current_user_id() );
		} elseif ( in_array( $operation, array( 'pause', 'resume' ), true ) && $job ) {
			if ( 'resume' === $operation && in_array( $job['status'], array( 'paused', 'error' ), true ) ) {
				$job = self::start( $mode, get_current_user_id() );
			} elseif ( 'pause' === $operation && 'running' === $job['status'] ) {
				$job['status'] = 'paused';
				self::save( $mode, $job );
			}
		}
		if ( is_wp_error( $job ) ) {
			wp_send_json_error( array( 'message' => $job->get_error_message() ), 400 );
		}
		$job = self::process_state( $mode );
		if ( self::assignment_mode( $mode ) && $job ) {
			$dispatch = get_option( self::dispatch_option( $mode ), array() );
			$worker = self::fresh_job( $mode );
			if ( ( $dispatch['run'] ?? '' ) === ( $worker['run'] ?? '' ) && ( $worker['scan_run'] ?? '' ) === ( $job['run'] ?? '' ) ) {
				$job['last_dispatch'] = absint( $dispatch['at'] ?? 0 );
				$job['dispatch_error'] = (string) ( $dispatch['error'] ?? '' );
			}
		}
		if ( 'cleanup' === $mode && $job ) {
			$scan = TaxoCommerce_Images_Maintenance::fresh_state( 'cleanup' );
			if ( ( $job['scan_run'] ?? '' ) === ( $scan['run'] ?? '' ) ) {
				$job['processed'] = absint( $scan['scanned'] ?? 0 );
				$job['total'] = absint( $scan['total'] ?? 0 );
				$job['counts'] = (array) ( $scan['counts'] ?? array() );
				$job['last_batch'] = TaxoCommerce_Images_Load::last_sample( 'cleanup' );
			}
			$dispatch = get_option( self::dispatch_option( 'cleanup' ), array() );
			if ( ( $dispatch['run'] ?? '' ) === ( self::fresh_job( $mode )['run'] ?? '' ) ) {
				$job['last_dispatch'] = absint( $dispatch['at'] ?? 0 );
				$job['dispatch_error'] = (string) ( $dispatch['error'] ?? '' );
			}
		}
		$job['cron_disabled'] = 'cleanup' !== $mode && ! self::assignment_mode( $mode ) && defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$last_activity = max( absint( $job['last_tick'] ?? 0 ), absint( $job['last_dispatch'] ?? 0 ) );
		$job['stalled'] = 'running' === ( $job['status'] ?? '' )
			&& ( 0 === $last_activity || time() - $last_activity > 120 );
		wp_send_json_success( array( 'job' => $job ) );
	}

	public static function render_panel( $mode ) {
		$job = self::process_state( $mode );
		$status = isset( $job['status'] ) ? sanitize_key( $job['status'] ) : 'not-started';
		echo '<div class="tci-background-panel" data-tci-bg-mode="' . esc_attr( $mode ) . '" data-tci-bg-run="' . esc_attr( $job['run'] ?? '' ) . '">';
		echo '<p><strong>' . esc_html__( 'Ejecución en segundo plano:', 'taxocommerce-images' ) . '</strong> <span data-tci-bg-status>' . esc_html( $status ) . '</span></p>';
		echo '<p class="description" data-tci-bg-progress>' . esc_html(
			( 'cleanup' === $mode || self::assignment_mode( $mode ) )
				? __( 'Escaneo en segundo plano mediante peticiones internas. El servidor reintenta los lotes pendientes.', 'taxocommerce-images' )
				: __( 'Este trabajo continuará en el servidor sin mantener esta pestaña abierta, siempre que WordPress Cron esté operativo.', 'taxocommerce-images' )
		) . '</p>';
		echo '<button type="button" class="button" data-tci-bg-control="pause" ' . disabled( 'running' !== $status || ! empty( $job['orphaned'] ), true, false ) . '>' . esc_html__( 'Pausar servidor', 'taxocommerce-images' ) . '</button> ';
		echo '<button type="button" class="button" data-tci-bg-control="resume" ' . disabled( ! in_array( $status, array( 'paused', 'error' ), true ) && empty( $job['orphaned'] ), true, false ) . '>' . esc_html__( 'Reanudar', 'taxocommerce-images' ) . '</button> ';
		echo '<button type="button" class="button" data-tci-bg-control="stop" ' . disabled( ! in_array( $status, array( 'running', 'paused', 'error' ), true ), true, false ) . '>' . esc_html__( 'Detener', 'taxocommerce-images' ) . '</button>';
		echo '</div>';
	}
}
