<?php
/**
 * Explicit, browser-driven acceptance of a fixed filtered inventory selection.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Existing TCSUP_ plugin namespace.
final class TCSUP_Inventory_Acceptance {
	const OPTION = 'tcsup_filtered_acceptance_job';
	const SNAPSHOT = 'tcsup_filtered_acceptance_snapshot';
	const MAX_ROWS = 100000;
	const BATCH = 5;
	const SECONDS = 6;

	public static function boot() {
		add_action( 'wp_ajax_tcsup_filtered_acceptance', array( __CLASS__, 'ajax' ) );
	}

	private static function allowed() {
		return ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) && current_user_can( 'edit_products' ) && class_exists( 'WooCommerce' );
	}

	private static function lock_name() {
		global $wpdb;
		return 'tcsup_accept_job_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
	}

	private static function owns_lock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-local advisory lock, not cacheable.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)=CONNECTION_ID()', self::lock_name() ) );
	}

	private static function locked( $callback ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Nonblocking site-wide lock for the acceptance job.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ) ) {
			return new WP_Error( 'busy', __( 'A filtered acceptance job is already active.', 'taxocommerce-suppliers' ) );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( self::SNAPSHOT, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return $callback();
		} catch ( Throwable $exception ) {
			return new WP_Error( 'acceptance_error', __( 'Server request failed.', 'taxocommerce-suppliers' ) );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release only this session's lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
		}
	}

	private static function state() {
		$state = get_option( self::OPTION, array() );
		return is_array( $state ) && isset( $state['token'], $state['status'], $state['owner'], $state['position'] ) ? $state : array();
	}

	private static function persist( $key, $value ) {
		if ( ! self::owns_lock() || ( ! update_option( $key, $value, false ) && get_option( $key ) !== $value ) ) {
			throw new RuntimeException( 'Acceptance checkpoint could not be saved.' );
		}
	}

	private static function save( $state ) {
		$state['updated'] = time();
		self::persist( self::OPTION, $state );
		return $state;
	}

	private static function active( $state ) {
		return in_array( $state['status'] ?? '', array( 'running', 'paused' ), true );
	}

	/** Same four filter predicates as the inventory list, independent of pagination. */
	public static function snapshot( $filters, $expected ) {
		global $wpdb;
		$country = strtoupper( $filters['country'] );
		$search = $filters['s'];
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		if ( ! array_filter( $filters, static function ( $value ) { return '' !== $value; } ) ) {
			return new WP_Error( 'filter_required', __( 'Apply at least one filter before accepting all matching products.', 'taxocommerce-suppliers' ) );
		}
		if ( $expected > self::MAX_ROWS ) {
			return new WP_Error( 'too_many', __( 'The filter matches more than 100,000 references. Narrow it before starting; no products have been accepted.', 'taxocommerce-suppliers' ) );
		}
		if ( $expected < 1 ) {
			return new WP_Error( 'empty', __( 'No supplier rows match the current filters.', 'taxocommerce-suppliers' ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read only the identity and revision of every confirmed match. No product content or images loaded.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id,proveedor,proveedor_id_externo,source_row_key,pais_origen,contexto_comercial,estado_seleccion,object_id,hash_producto,actualizado FROM %i
			 WHERE (%s='' OR proveedor=%s)
			 AND (%s='' OR estado_seleccion=%s)
			 AND (%s='' OR COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s)
			 AND (%s='' OR nombre LIKE %s OR sku LIKE %s OR proveedor_id_externo LIKE %s)
			 ORDER BY id ASC LIMIT %d",
			TCSUP_Schema::catalog_table(), $filters['supplier'], $filters['supplier'], $filters['selection'], $filters['selection'], $country, $country, $search, $like, $like, $like, $expected + 1
		), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			return new WP_Error( 'snapshot_failed', __( 'Server request failed.', 'taxocommerce-suppliers' ) );
		}
		if ( count( $rows ) !== $expected ) {
			return new WP_Error( 'filter_changed', __( 'The filter results changed. Reload the inventory and confirm again.', 'taxocommerce-suppliers' ) );
		}
		$entries = array();
		foreach ( $rows as $row ) {
			$entries[] = array( (int) $row['id'], TCSUP_Products::acceptance_fingerprint( $row ) );
		}
		return $entries;
	}

	private static function start( $state, $owner, $filters, $expected ) {
		if ( self::active( $state ) ) {
			return new WP_Error( 'busy', __( 'A filtered acceptance job is already active.', 'taxocommerce-suppliers' ) );
		}
		$entries = self::snapshot( $filters, $expected );
		if ( is_wp_error( $entries ) ) {
			return $entries;
		}
		$token = bin2hex( random_bytes( 16 ) );
		self::persist( self::SNAPSHOT, array( 'token' => $token, 'entries' => $entries ) );
		return self::save( array(
			'token' => $token, 'owner' => $owner, 'status' => 'running',
			'filters' => $filters, 'total' => count( $entries ), 'position' => 0,
			'created' => 0, 'linked' => 0, 'errors' => 0, 'skipped' => 0,
			'inflight' => 0, 'issues' => array(), 'message' => '',
		) );
	}

	private static function issue( &$state, $id, $message, $skipped = false ) {
		++$state[ $skipped ? 'skipped' : 'errors' ];
		$state['issues'][] = array( 'id' => (int) $id, 'message' => (string) $message );
		$state['issues'] = array_slice( $state['issues'], -100 );
	}

	private static function finish( $state ) {
		if ( $state['position'] >= $state['total'] ) {
			$state['status'] = 'done';
			$state['message'] = '';
			$state = self::save( $state );
			delete_option( self::SNAPSHOT );
		}
		return $state;
	}

	private static function step( $state, $position ) {
		if ( 'running' !== $state['status'] || $position !== $state['position'] ) {
			return $state;
		}
		if ( $state['inflight'] ) {
			$state['status'] = 'paused';
			$state['message'] = __( 'Interrupted reference: review its WooCommerce link before retrying. It will be recorded as an error when you resume.', 'taxocommerce-suppliers' );
			return self::save( $state );
		}
		$snapshot = get_option( self::SNAPSHOT, array() );
		if ( ! is_array( $snapshot ) || ( $snapshot['token'] ?? '' ) !== $state['token'] || count( $snapshot['entries'] ?? array() ) !== $state['total'] ) {
			$state['status'] = 'paused';
			$state['message'] = __( 'The acceptance job is unavailable or has changed.', 'taxocommerce-suppliers' );
			return self::save( $state );
		}
		$started = microtime( true );
		$memory_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		for ( $n = 0; $n < self::BATCH && $state['position'] < $state['total']; ++$n ) {
			if ( microtime( true ) - $started >= self::SECONDS ) {
				break;
			}
			if ( $memory_limit > 0 && memory_get_usage( true ) >= 0.75 * $memory_limit ) {
				$state['status'] = 'paused';
				$state['message'] = __( 'Paused due to memory pressure.', 'taxocommerce-suppliers' );
				return self::save( $state );
			}
			list( $id, $fingerprint ) = $snapshot['entries'][ $state['position'] ];
			$state['inflight'] = $id;
			$state = self::save( $state );
			// Native acceptance owns its per-row lock and rechecks the confirmed revision.
			$result = TCSUP_Products::accept( $id, $fingerprint );
			if ( is_wp_error( $result ) ) {
				self::issue( $state, $id, $result->get_error_message(), 'tcsup_accept_changed' === $result->get_error_code() );
			} elseif ( is_array( $result ) && ! empty( $result['product_id'] ) ) {
				++$state[ ! empty( $result['created'] ) ? 'created' : 'linked' ];
			} else {
				self::issue( $state, $id, __( 'Server request failed.', 'taxocommerce-suppliers' ) );
			}
			++$state['position'];
			$state['inflight'] = 0;
			$state = self::save( $state );
		}
		return self::finish( $state );
	}

	private static function view( $state, $owner ) {
		if ( ! $state ) {
			return array( 'status' => 'idle' );
		}
		if ( (int) $state['owner'] !== $owner ) {
			$can_stop = self::active( $state ) && current_user_can( 'manage_options' );
			return array( 'status' => self::active( $state ) ? 'busy' : 'idle', 'can_stop' => $can_stop, 'token' => $can_stop ? $state['token'] : '' );
		}
		return $state;
	}

	/** All mutating commands originate in an authenticated administrator request. */
	public static function command( $operation, $token = '', $position = 0, $filters = array(), $expected = 0 ) {
		if ( ! self::allowed() ) {
			return new WP_Error( 'forbidden', __( 'You do not have permission to manage supplier products.', 'taxocommerce-suppliers' ) );
		}
		$owner = get_current_user_id();
		if ( 'status' === $operation ) {
			return self::view( self::state(), $owner );
		}
		return self::locked( static function () use ( $operation, $token, $position, $filters, $expected, $owner ) {
			$state = self::state();
			if ( 'start' === $operation ) {
				return self::start( $state, $owner, $filters, $expected );
			}
			if ( ! $state || ! self::active( $state ) ) {
				return self::view( $state, $owner );
			}
			$owns = (int) $state['owner'] === $owner;
			if ( ! $owns ) {
				if ( 'stop' !== $operation || ! current_user_can( 'manage_options' ) || ! hash_equals( $state['token'], $token ) ) {
					return new WP_Error( 'owner', __( 'Another administrator owns this acceptance job.', 'taxocommerce-suppliers' ) );
				}
			} elseif ( ! hash_equals( $state['token'], $token ) ) {
				return new WP_Error( 'stale', __( 'The acceptance job is unavailable or has changed.', 'taxocommerce-suppliers' ) );
			}
			if ( 'step' === $operation ) {
				return self::step( $state, $position );
			}
			if ( 'pause' === $operation ) {
				$state['status'] = 'paused';
			} elseif ( 'resume' === $operation && 'paused' === $state['status'] ) {
				// Do not replay a possibly committed WooCommerce write after an interrupted request.
				if ( $state['inflight'] ) {
					self::issue( $state, $state['inflight'], __( 'Interrupted reference: review its WooCommerce link before retrying. It will be recorded as an error when you resume.', 'taxocommerce-suppliers' ) );
					++$state['position'];
					$state['inflight'] = 0;
				}
				$state['status'] = 'running';
				$state['message'] = '';
			} elseif ( 'stop' === $operation ) {
				if ( $state['inflight'] ) {
					self::issue( $state, $state['inflight'], __( 'Interrupted reference: review its WooCommerce link before retrying. It will be recorded as an error when you resume.', 'taxocommerce-suppliers' ) );
					++$state['position'];
					$state['inflight'] = 0;
				}
				$state['status'] = 'cancelled';
				$state['message'] = '';
				$state = self::save( $state );
				delete_option( self::SNAPSHOT );
				return self::view( $state, $owner );
			} else {
				return new WP_Error( 'command', __( 'The acceptance job is unavailable or has changed.', 'taxocommerce-suppliers' ) );
			}
			return self::finish( self::save( $state ) );
		} );
	}

	public static function ajax() {
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage supplier products.', 'taxocommerce-suppliers' ) ), 403 );
		}
		check_ajax_referer( 'tcsup_filtered_acceptance' );
		$input = array();
		foreach ( array( 'operation', 'token', 'position', 'expected', 'confirmed', 'supplier', 'selection', 'country', 's' ) as $key ) {
			$input[ $key ] = isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		$operation = sanitize_key( $input['operation'] );
		if ( ! in_array( $operation, array( 'start', 'status', 'step', 'pause', 'resume', 'stop' ), true ) || ( 'start' === $operation && '1' !== $input['confirmed'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The acceptance job is unavailable or has changed.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$filters = array_intersect_key( $input, array_flip( array( 'supplier', 'selection', 'country', 's' ) ) );
		if ( ! in_array( $filters['selection'], array( '', 'pendiente', 'revisar', 'aceptado', 'descartado', 'publicado', 'actualizar', 'duplicado' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'The filter results changed. Reload the inventory and confirm again.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$result = self::command( $operation, sanitize_key( $input['token'] ), absint( $input['position'] ), $filters, absint( $input['expected'] ) );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 'busy' === $result->get_error_code() ? 409 : 400 );
		}
		wp_send_json_success( $result );
	}

	public static function labels() {
		return array(
			'confirm' => __( 'This operation can link and update existing WooCommerce products (including prices and stock). New products are created as drafts. Continue with all filtered references?', 'taxocommerce-suppliers' ),
			'resume_confirm' => __( 'Interrupted reference: review its WooCommerce link before retrying. It will be recorded as an error when you resume.', 'taxocommerce-suppliers' ),
			'error' => __( 'Server request failed.', 'taxocommerce-suppliers' ),
			'running' => __( 'Running', 'taxocommerce-suppliers' ),
			'paused' => __( 'Paused', 'taxocommerce-suppliers' ),
			'done' => __( 'Completed', 'taxocommerce-suppliers' ),
			'cancelled' => __( 'Stopped', 'taxocommerce-suppliers' ),
			'busy' => __( 'Another administrator owns this acceptance job.', 'taxocommerce-suppliers' ),
			'filter_labels' => array(
				'supplier' => __( 'Supplier', 'taxocommerce-suppliers' ),
				'selection' => __( 'Decision', 'taxocommerce-suppliers' ),
				'country' => __( 'Market', 'taxocommerce-suppliers' ),
				's' => __( 'Name, SKU or external ID', 'taxocommerce-suppliers' ),
			),
		);
	}

	public static function render( $filters, $total ) {
		$filtered = (bool) array_filter( $filters, static function ( $value ) { return '' !== $value; } );
		?>
		<p><strong><?php esc_html_e( 'Matching references', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( number_format_i18n( $total ) ); ?></strong></p>
		<?php if ( ! self::allowed() ) : return; endif; ?>
		<div id="tcsup-filtered-acceptance" data-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tcsup_filtered_acceptance' ) ); ?>" data-total="<?php echo esc_attr( $total ); ?>" data-can-start="<?php echo esc_attr( $filtered && $total > 0 && $total <= self::MAX_ROWS ? '1' : '0' ); ?>">
			<?php foreach ( $filters as $key => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<p class="description"><?php esc_html_e( 'Keep this tab open while batches run. You can pause, close it and resume later without selecting the products again.', 'taxocommerce-suppliers' ); ?></p>
			<?php if ( ! $filtered ) : ?><p><?php esc_html_e( 'Apply at least one filter before accepting all matching products.', 'taxocommerce-suppliers' ); ?></p><?php endif; ?>
			<?php if ( $total > self::MAX_ROWS ) : ?><p><?php esc_html_e( 'The filter matches more than 100,000 references. Narrow it before starting; no products have been accepted.', 'taxocommerce-suppliers' ); ?></p><?php endif; ?>
			<p>
				<button type="button" class="button button-primary" data-command="start" disabled><?php esc_html_e( 'Accept all filtered products', 'taxocommerce-suppliers' ); ?></button>
				<button type="button" class="button" data-command="pause" hidden><?php esc_html_e( 'Pause', 'taxocommerce-suppliers' ); ?></button>
				<button type="button" class="button" data-command="resume" hidden><?php esc_html_e( 'Resume', 'taxocommerce-suppliers' ); ?></button>
				<button type="button" class="button" data-command="stop" hidden><?php esc_html_e( 'Stop', 'taxocommerce-suppliers' ); ?></button>
				<button type="button" class="button" data-command="refresh" hidden><?php esc_html_e( 'Refresh inventory results', 'taxocommerce-suppliers' ); ?></button>
			</p>
			<p data-job-message role="status" aria-live="polite"></p>
			<div data-job-progress hidden>
				<p><strong><?php esc_html_e( 'Applied job filters', 'taxocommerce-suppliers' ); ?>:</strong> <span data-job-filters></span></p>
				<p><progress max="1" value="0" aria-label="<?php esc_attr_e( 'Progress', 'taxocommerce-suppliers' ); ?>"></progress> <span data-count="position">0</span> / <span data-count="total">0</span></p>
				<p><?php esc_html_e( 'New drafts', 'taxocommerce-suppliers' ); ?>: <strong data-count="created">0</strong> · <?php esc_html_e( 'Existing products linked or updated', 'taxocommerce-suppliers' ); ?>: <strong data-count="linked">0</strong> · <?php esc_html_e( 'Error', 'taxocommerce-suppliers' ); ?>: <strong data-count="errors">0</strong> · <?php esc_html_e( 'Skipped', 'taxocommerce-suppliers' ); ?>: <strong data-count="skipped">0</strong></p>
				<details data-job-issues hidden><summary><?php esc_html_e( 'Recent errors or skipped references (up to 100)', 'taxocommerce-suppliers' ); ?></summary><ul></ul></details>
			</div>
		</div>
		<?php
	}
}
