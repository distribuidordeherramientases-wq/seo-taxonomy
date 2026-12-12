<?php
/**
 * Persistent, private, read-only supplier inventory export.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Existing TCSUP_ plugin namespace.
final class TCSUP_Inventory_Export {
	const HOOK = 'tcsup_inventory_export_tick';
	const CLEANUP = 'tcsup_inventory_export_cleanup';
	const GROUP = 'taxocommerce-suppliers-export';
	const MAX_BYTES = 536870912;
	const TTL = 172800;

	public static function boot() {
		add_action( 'wp_ajax_tcsup_inventory_job', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_tcsup_inventory_download', array( __CLASS__, 'download' ) );
		add_action( self::HOOK, array( __CLASS__, 'tick' ), 10, 3 );
		add_action( self::CLEANUP, array( __CLASS__, 'cleanup' ), 10, 2 );
	}

	private static function key( $owner ) {
		return 'tcsup_inventory_export_' . (int) $owner;
	}

	private static function valid_token( $token ) {
		return is_string( $token ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $token );
	}

	private static function state( $owner ) {
		$state = get_option( self::key( $owner ), false );
		return is_array( $state ) && (int) ( $state['owner'] ?? 0 ) === (int) $owner && self::valid_token( $state['token'] ?? '' ) ? $state : false;
	}

	private static function save( $state ) {
		$state['updated'] = time();
		if ( ! update_option( self::key( $state['owner'] ), $state, false ) && get_option( self::key( $state['owner'] ) ) !== $state ) {
			throw new RuntimeException( 'Export checkpoint could not be saved.' );
		}
		return $state;
	}

	/** Never store commercially sensitive CSV files inside a public web directory. */
	private static function root() {
		$roots = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Canonical containment check only, not used as a write path.
		$document_root = isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ? wp_unslash( $_SERVER['DOCUMENT_ROOT'] ) : '';
		$suffix = 'tcsup-export-' . hash_hmac( 'sha256', ABSPATH . '|' . get_current_blog_id(), wp_salt( 'auth' ) );
		foreach ( array( sys_get_temp_dir(), get_temp_dir(), ini_get( 'upload_tmp_dir' ) ) as $candidate ) {
			$dir = is_string( $candidate ) && '' !== $candidate ? realpath( $candidate ) : false;
			if ( ! $dir || ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
				continue;
			}
			$normalized = trailingslashit( strtolower( wp_normalize_path( $dir ) ) );
			foreach ( array( ABSPATH, defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ABSPATH, $document_root ) as $public ) {
				$resolved = '' !== $public ? realpath( $public ) : false;
				if ( $resolved && 0 === strpos( $normalized, trailingslashit( strtolower( wp_normalize_path( $resolved ) ) ) ) ) {
					continue 2;
				}
			}
			$roots[] = $dir . DIRECTORY_SEPARATOR . $suffix;
		}
		$roots = array_values( array_unique( $roots ) );
		$existing = array_values( array_filter( $roots, 'file_exists' ) );
		if ( count( $existing ) > 1 ) {
			return false;
		}
		$root = $existing[0] ?? ( $roots[0] ?? false );
		if ( ! $root || is_link( $root ) || ( ! is_dir( $root ) && ! wp_mkdir_p( $root ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Local owner-only private spool outside public directories.
		return chmod( $root, 0700 ) && wp_is_writable( $root ) ? $root : false;
	}

	private static function path( $root, $token ) {
		return $root . DIRECTORY_SEPARATOR . 'export-' . $token . '.csv';
	}

	/** Serialize start, stop, resume, cleanup and worker checkpoints for each owner. */
	private static function locked( $owner, $callback ) {
		$root = self::root();
		if ( ! $root || $owner < 1 || is_link( $root . '/owner-' . (int) $owner . '.lock' ) ) {
			return new WP_Error( 'storage' );
		}
		$lock = fopen( $root . '/owner-' . (int) $owner . '.lock', 'c' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Local advisory lock for atomic export checkpoints.
		if ( ! $lock ) {
			return new WP_Error( 'storage' );
		}
		if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) {
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close local lock.
			return new WP_Error( 'busy' );
		}
		try {
			return $callback( $root );
		} catch ( Throwable $exception ) {
			return new WP_Error( 'export_error' );
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release local lock.
		}
	}

	/** Queue the next bounded chunk, not the browser request. */
	private static function schedule( $state, $delay = 0 ) {
		$args = array( (int) $state['owner'], $state['token'], (int) $state['step'] );
		if ( ! $delay && function_exists( 'as_enqueue_async_action' ) && as_enqueue_async_action( self::HOOK, $args, self::GROUP, false ) ) {
			return true;
		}
		if ( function_exists( 'as_schedule_single_action' ) && as_schedule_single_action( time() + max( 1, $delay ), self::HOOK, $args, self::GROUP, false ) ) {
			return true;
		}
		return (bool) wp_next_scheduled( self::HOOK, $args ) || true === wp_schedule_single_event( time() + max( 1, $delay ), self::HOOK, $args );
	}

	private static function schedule_cleanup( $owner, $token, $delay = self::TTL ) {
		$args = array( (int) $owner, $token );
		if ( function_exists( 'as_schedule_single_action' ) && as_schedule_single_action( time() + $delay, self::CLEANUP, $args, self::GROUP, false ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CLEANUP, $args ) ) {
			wp_schedule_single_event( time() + $delay, self::CLEANUP, $args );
		}
	}

	private static function remove_file( $root, $token ) {
		if ( self::valid_token( $token ) ) {
			$path = self::path( $root, $token );
			if ( is_file( $path ) && ! is_link( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/** Save the initial job before dispatch; never replace an active export. */
	private static function start( $owner, $root, $old, $filters, $linked, $limit, $format ) {
		if ( $old && 'running' === $old['status'] ) {
			return $old;
		}
		$token = bin2hex( random_bytes( 16 ) );
		$path = self::path( $root, $token );
		$handle = fopen( $path, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- New private CSV, exclusive creation.
		if ( ! $handle ) {
			return new WP_Error( 'storage' );
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close empty private CSV.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Owner-only export file.
		if ( ! chmod( $path, 0600 ) ) {
			self::remove_file( $root, $token );
			return new WP_Error( 'storage' );
		}
		try {
			$state = self::save( array(
				'owner' => (int) $owner, 'token' => $token, 'filters' => $filters, 'linked' => $linked, 'format' => $format,
				'limit' => max( 1, min( 200, $limit ) ), 'step' => 0, 'cursor' => 0,
				'offset' => 0, 'rows' => 0, 'status' => 'running',
			) );
		} catch ( Throwable $exception ) {
			self::remove_file( $root, $token );
			throw $exception;
		}
		if ( $old ) {
			self::remove_file( $root, $old['token'] );
		}
		self::schedule_cleanup( $owner, $token );
		if ( ! self::schedule( $state ) ) {
			$state['status'] = 'failed';
			$state = self::save( $state );
		}
		return $state;
	}

	public static function csv_cell( $value ) {
		$value = (string) $value;
		return preg_match( '/^[\s\x{FEFF}]*[=+\-@]|^[\t\r\n]/u', $value ) ? "'" . $value : $value;
	}

	/** Roll back an uncommitted tail before writing; the saved offset is authoritative. */
	private static function append( $root, $state, $data ) {
		$path = self::path( $root, $state['token'] );
		$handle = ! is_link( $path ) && is_file( $path ) ? fopen( $path, 'r+b' ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Checkpointed append to private local CSV.
		if ( ! $handle ) {
			throw new RuntimeException( 'Private export file unavailable.' );
		}
		try {
			$stat = fstat( $handle );
			if ( ! $stat || $stat['size'] < $state['offset'] || ! ftruncate( $handle, $state['offset'] ) || 0 !== fseek( $handle, $state['offset'] ) ) {
				throw new RuntimeException( 'Invalid export checkpoint.' );
			}
			if ( 0 === $state['offset'] ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write UTF-8 BOM to private CSV.
				if ( 3 !== fwrite( $handle, "\xEF\xBB\xBF" ) || false === fputcsv( $handle, $data['headers'], ',', '"', '' ) ) {
					throw new RuntimeException( 'CSV header write failed.' );
				}
			}
			foreach ( $data['rows'] as $row ) {
				if ( count( $row ) !== count( $data['headers'] ) || false === fputcsv( $handle, array_map( array( __CLASS__, 'csv_cell' ), $row ), ',', '"', '' ) ) {
					throw new RuntimeException( 'CSV row write failed.' );
				}
				$offset = ftell( $handle );
				if ( false === $offset || $offset > self::MAX_BYTES ) {
					throw new RuntimeException( 'Private export size limit exceeded.' );
				}
			}
			$offset = ftell( $handle );
			if ( false === $offset || ! fflush( $handle ) ) {
				throw new RuntimeException( 'Export flush failed.' );
			}
			return $offset;
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the checkpoint stream.
		}
	}

	public static function tick( $owner, $token, $step ) {
		$owner = absint( $owner );
		$step = absint( $step );
		if ( ! $owner || ! self::valid_token( $token ) ) {
			return;
		}
		$result = self::locked( $owner, static function ( $root ) use ( $owner, $token, $step ) {
			$state = self::state( $owner );
			if ( ! $state || ! hash_equals( $state['token'], $token ) || 'running' !== $state['status'] || $step !== (int) $state['step'] ) {
				return false;
			}
			if ( ! user_can( $owner, TCSUP_Admin::capability() ) ) {
				$state['status'] = 'failed';
				return self::save( $state );
			}
			try {
				$data = TCSUP_Admin::inventory_export_data( $state['filters'], $state['cursor'], $state['linked'], $state['limit'], $state['format'] ?? 'inventory' );
				if ( false === $data || ( ! $data['done'] && (int) $data['cursor'] <= $state['cursor'] ) ) {
					throw new RuntimeException( 'Inventory query failed.' );
				}
				$offset = self::append( $root, $state, $data );
				$next = $state;
				$next['offset'] = $offset;
				$next['rows'] += count( $data['rows'] );
				$next['cursor'] = (int) $data['cursor'];
				++$next['step'];
				$next['status'] = $data['done'] ? 'done' : 'running';
				$state = self::save( $next );
			} catch ( Throwable $exception ) {
				$state['status'] = 'failed';
				return self::save( $state );
			}
			if ( 'running' === $state['status'] && ! self::schedule( $state ) ) {
				$state['status'] = 'failed';
				$state = self::save( $state );
			}
			return $state;
		} );
		if ( is_wp_error( $result ) && 'busy' === $result->get_error_code() ) {
			self::schedule( array( 'owner' => $owner, 'token' => $token, 'step' => $step ), 10 );
		}
	}

	private static function view( $state ) {
		if ( ! $state ) {
			return array( 'status' => 'idle', 'rows' => 0, 'stale' => false, 'token' => '' );
		}
		return array(
			'status' => $state['status'], 'rows' => (int) $state['rows'], 'token' => $state['token'], 'format' => $state['format'] ?? 'inventory',
			'stale' => 'running' === $state['status'] && time() - (int) $state['updated'] > 90,
		);
	}

	public static function ajax() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			wp_send_json_error( array(), 403 );
		}
		check_ajax_referer( 'tcsup_inventory_export' );
		foreach ( array( 'operation', 'token', 'supplier', 'selection', 'country', 's', 'linked', 'batch_size', 'format' ) as $key ) {
			if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) {
				wp_send_json_error( array(), 400 );
			}
		}
		$owner = get_current_user_id();
		$operation = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'status';
		if ( 'status' === $operation ) {
			wp_send_json_success( self::view( self::state( $owner ) ) );
		}
		if ( ! in_array( $operation, array( 'start', 'stop', 'resume' ), true ) ) {
			wp_send_json_error( array(), 400 );
		}
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$filters = TCSUP_Admin::inventory_export_filters();
		$linked = empty( $_POST['linked'] ) ? 0 : 1;
		$limit = isset( $_POST['batch_size'] ) ? absint( $_POST['batch_size'] ) : 100;
		$format = isset( $_POST['format'] ) ? sanitize_key( wp_unslash( $_POST['format'] ) ) : 'inventory';
		if ( ! in_array( $format, array( 'inventory', 'prices' ), true ) ) {
			wp_send_json_error( array(), 400 );
		}
		$result = self::locked( $owner, static function ( $root ) use ( $owner, $operation, $token, $filters, $linked, $limit, $format ) {
			$state = self::state( $owner );
			if ( 'start' === $operation ) {
				return self::start( $owner, $root, $state, $filters, $linked, $limit, $format );
			}
			if ( ! $state || ! self::valid_token( $token ) || ! hash_equals( $state['token'], $token ) ) {
				return new WP_Error( 'job_changed' );
			}
			if ( 'stop' === $operation && in_array( $state['status'], array( 'running', 'failed' ), true ) ) {
				$state['status'] = 'cancelled';
				$state = self::save( $state );
				self::remove_file( $root, $state['token'] );
			} elseif ( 'resume' === $operation && ( 'failed' === $state['status'] || ( 'running' === $state['status'] && time() - (int) $state['updated'] > 90 ) ) ) {
				++$state['step']; // Invalidate any delayed action for the old checkpoint generation.
				$state['status'] = 'running';
				$state = self::save( $state );
				if ( ! self::schedule( $state ) ) {
					$state['status'] = 'failed';
					$state = self::save( $state );
				}
			}
			return $state;
		} );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'code' => $result->get_error_code() ), 'busy' === $result->get_error_code() ? 409 : 500 );
		}
		wp_send_json_success( self::view( $result ) );
	}

	public static function cleanup( $owner, $token ) {
		$owner = absint( $owner );
		if ( ! $owner || ! self::valid_token( $token ) ) {
			return;
		}
		$result = self::locked( $owner, static function ( $root ) use ( $owner, $token ) {
			$state = self::state( $owner );
			if ( ! $state || ! hash_equals( $state['token'], $token ) ) {
				self::remove_file( $root, $token );
				return false;
			}
			$remaining = self::TTL - ( time() - (int) $state['updated'] );
			if ( $remaining > 0 ) {
				self::schedule_cleanup( $owner, $token, $remaining + 1 );
				return false;
			}
			self::remove_file( $root, $token );
			delete_option( self::key( $owner ) );
			return true;
		} );
		if ( is_wp_error( $result ) ) {
			self::schedule_cleanup( $owner, $token, 300 );
		}
	}

	public static function download() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			wp_die( esc_html__( 'Access denied.', 'taxocommerce-suppliers' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tcsup_inventory_download' );
		$token = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		$owner = get_current_user_id();
		$result = self::locked( $owner, static function ( $root ) use ( $owner, $token ) {
			$state = self::state( $owner );
			if ( ! $state || 'done' !== $state['status'] || ! self::valid_token( $token ) || ! hash_equals( $state['token'], $token ) ) {
				return false;
			}
			$path = self::path( $root, $token );
			clearstatcache( true, $path );
			if ( is_link( $path ) || ! is_file( $path ) || filesize( $path ) !== $state['offset'] ) {
				return false;
			}
			$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Authenticated private CSV download.
			return is_resource( $handle ) ? array( 'handle' => $handle, 'format' => $state['format'] ?? 'inventory' ) : false;
		} );
		if ( ! is_array( $result ) || ! is_resource( $result['handle'] ) ) {
			wp_die( esc_html__( 'Server request failed.', 'taxocommerce-suppliers' ), '', array( 'response' => 404 ) );
		}
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		$filename = 'prices' === $result['format'] ? 'taxocommerce-supplier-prices-' : 'taxocommerce-supplier-inventory-';
		header( 'Content-Disposition: attachment; filename="' . $filename . gmdate( 'Y-m-d' ) . '.csv"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authorized CSV stream, not HTML.
		fpassthru( $result['handle'] );
		fclose( $result['handle'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- End download stream.
		exit;
	}
}
