<?php
/**
 * Administration for the supplier availability worker.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin namespace.
final class TCSUP_Stock_Admin {
	public static function boot() {
		add_action( 'admin_post_tcsup_stock_job', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_tcsup_stock_diagnostics', array( __CLASS__, 'download_diagnostics' ) );
	}

	/** Shared, read-only help for both forms and both manuals. */
	public static function render_pacing_help() {
		?>
		<details class="tcsup-card">
			<summary><?php esc_html_e( 'Speed levels and safety pauses', 'taxocommerce-suppliers' ); ?></summary>
			<p><?php esc_html_e( 'Choose level 3 initially. The selected level is a ceiling, not a guaranteed rate. New scans start at level 2 or lower; after 15 consecutive verified HTTP 200 responses within 3 seconds from the same host, speed may increase one level at the end of a block. Slow or blocked responses reduce speed. Unverified results reset the success streak.', 'taxocommerce-suppliers' ); ?></p>
			<table class="widefat striped">
				<thead><tr><th scope="col"><?php esc_html_e( 'Processing speed', 'taxocommerce-suppliers' ); ?></th><th scope="col"><?php esc_html_e( 'Requests per block (maximum)', 'taxocommerce-suppliers' ); ?></th><th scope="col"><?php esc_html_e( 'Minimum spacing (seconds)', 'taxocommerce-suppliers' ); ?></th><th scope="col"><?php esc_html_e( 'Block rest (seconds)', 'taxocommerce-suppliers' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( range( 1, 5 ) as $level ) : ?>
					<?php $limits = TCSUP_Stock_Job::limits( $level ); ?>
					<tr><th scope="row"><?php echo esc_html( (string) $level ); ?></th><td><?php echo esc_html( (string) $limits[0] ); ?></td><td><?php echo esc_html( (string) $limits[1] ); ?></td><td><?php echo esc_html( (string) $limits[3] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p><?php esc_html_e( 'HTTP 202 and 429 defer the affected host for at least 5 minutes; HTTP 401 and 403 for at least 6 hours. Repeated restrictions or a longer Retry-After can extend the wait. HTTP 404 does not change stock. No access restriction is bypassed.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Only one synchronization runs at a time. Other schedules wait. These are minimum waits for direct HTTP checks, not completion-time estimates; scheduler delays, memory pressure and provider restrictions can extend them. Google and Bing discovery has separate search limits and direct verification still follows this pacing.', 'taxocommerce-suppliers' ); ?></p>
		</details>
		<?php
	}

	private static function url() {
		return admin_url( 'admin.php?page=taxocommerce-suppliers&tab=sync' );
	}

	public static function handle() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) );
		}
		check_admin_referer( 'tcsup_stock_job' );
		$operation = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		$filters = array();
		if ( in_array( $operation, array( 'start', 'preview' ), true ) ) {
			$read_only = 'preview' === $operation;
			$operation = 'start';
			foreach ( array( 'supplier', 'country', 'inventory_id', 'level', 'repeat', 'woo', 'object_id', 'sku', 'cluster', 'primary', 'secondary', 'category' ) as $key ) {
				if ( isset( $_POST[ $key ] ) && ! is_string( $_POST[ $key ] ) ) {
					wp_safe_redirect( add_query_arg( 'stock_notice', 'invalid_operation', self::url() ) . '#tcsup-stock-progress' );
					exit;
				}
			}
			$supplier = isset( $_POST['supplier'] ) && is_string( $_POST['supplier'] ) ? sanitize_text_field( wp_unslash( $_POST['supplier'] ) ) : '';
			$country = isset( $_POST['country'] ) && is_string( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
			$id = isset( $_POST['inventory_id'] ) && is_string( $_POST['inventory_id'] ) ? sanitize_text_field( wp_unslash( $_POST['inventory_id'] ) ) : '';
			$level = isset( $_POST['level'] ) && is_string( $_POST['level'] ) ? absint( $_POST['level'] ) : 0;
			if ( ( '' !== $country && ! preg_match( '/^[A-Z]{2}$/D', $country ) ) || ( '' !== $id && ( ! ctype_digit( $id ) || absint( $id ) < 1 ) ) || $level < 1 || $level > 5 || strlen( $supplier ) > 760 ) {
				wp_safe_redirect( add_query_arg( 'stock_notice', 'invalid_operation', self::url() ) . '#tcsup-stock-progress' );
				exit;
			}
			$woo = ! $read_only && isset( $_POST['woo'] ) && '1' === sanitize_key( wp_unslash( $_POST['woo'] ) );
			if ( $woo && ( '' === $supplier || ! current_user_can( 'manage_woocommerce' ) ) ) {
				wp_safe_redirect( add_query_arg( 'stock_notice', 'woo_supplier_required', self::url() ) . '#tcsup-stock-progress' );
				exit;
			}
			$numeric = array();
			foreach ( array( 'object_id', 'cluster', 'primary', 'secondary', 'category' ) as $key ) {
				$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
				if ( '' !== $value && ! ctype_digit( $value ) ) {
					wp_safe_redirect( add_query_arg( 'stock_notice', 'invalid_operation', self::url() ) . '#tcsup-stock-progress' );
					exit;
				}
				$numeric[ $key ] = absint( $value );
			}
			$sku = isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '';
			if ( strlen( $sku ) > 190 ) {
				wp_safe_redirect( add_query_arg( 'stock_notice', 'invalid_operation', self::url() ) . '#tcsup-stock-progress' );
				exit;
			}
			$scope = TCSUP_URL_Sync::scope( $numeric['object_id'], $sku, $numeric['cluster'], $numeric['primary'], $numeric['secondary'], $numeric['category'] );
			$filters = array( 'supplier' => $supplier, 'country' => $country, 'id' => absint( $id ), 'level' => $level, 'repeat' => ! $read_only && isset( $_POST['repeat'] ) && '1' === sanitize_key( wp_unslash( $_POST['repeat'] ) ), 'woo' => $woo, 'read_only' => $read_only, 'scope' => $scope );
		}
		$result = TCSUP_Stock_Job::command( $operation, $filters );
		wp_safe_redirect( add_query_arg( 'stock_notice', is_wp_error( $result ) ? $result->get_error_code() : 'ok', self::url() ) . '#tcsup-stock-progress' );
		exit;
	}

	public static function label( $status ) {
		$labels = array(
			'running' => __( 'Running', 'taxocommerce-suppliers' ),
			'waiting' => __( 'Waiting for next cycle', 'taxocommerce-suppliers' ),
			'paused' => __( 'Paused', 'taxocommerce-suppliers' ),
			'stopped' => __( 'Stopped', 'taxocommerce-suppliers' ),
			'completed' => __( 'Completed', 'taxocommerce-suppliers' ),
			'confirmed_available' => __( 'Confirmed available', 'taxocommerce-suppliers' ),
			'confirmed_unavailable' => __( 'Confirmed unavailable', 'taxocommerce-suppliers' ),
			'backorder' => __( 'Backorder', 'taxocommerce-suppliers' ),
			'preorder' => __( 'Preorder', 'taxocommerce-suppliers' ),
			'discontinued' => __( 'Discontinued', 'taxocommerce-suppliers' ),
			'ambiguous' => __( 'Ambiguous identity or availability', 'taxocommerce-suppliers' ),
			'unknown' => __( 'Not verified', 'taxocommerce-suppliers' ),
			'error' => __( 'Error', 'taxocommerce-suppliers' ),
			'conflict' => __( 'Changed during the check', 'taxocommerce-suppliers' ),
			'stale' => __( 'Stale availability', 'taxocommerce-suppliers' ),
		);
		return $labels[ $status ] ?? __( 'Not verified', 'taxocommerce-suppliers' );
	}

	/** Read-only filters; all values are sanitized and constrained before preparing SQL. */
	private static function diagnostic_filters( $default_supplier = '' ) {
		$values = array();
		foreach ( array( 'supplier', 'status', 'http', 'id', 'since', 'after' ) as $key ) {
			$name = 'stock_diag_' . $key;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only report; download separately checks capability and nonce.
			$values[ $key ] = isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? sanitize_text_field( wp_unslash( $_GET[ $name ] ) ) : ( 'supplier' === $key ? $default_supplier : '' );
		}
		$values['supplier'] = substr( $values['supplier'], 0, 760 );
		$values['status'] = in_array( $values['status'], self::observation_statuses(), true ) ? $values['status'] : '';
		$values['http'] = ctype_digit( $values['http'] ) && (int) $values['http'] <= 599 ? (int) $values['http'] : -1;
		$values['id'] = absint( $values['id'] );
		$values['after'] = absint( $values['after'] );
		$parts = explode( '-', $values['since'] );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $values['since'] ) || ! checkdate( (int) $parts[1], (int) $parts[2], (int) $parts[0] ) ) {
			$values['since'] = '';
		}
		return $values;
	}

	private static function observation_statuses() {
		return array( 'confirmed_available', 'confirmed_unavailable', 'backorder', 'preorder', 'discontinued', 'ambiguous', 'unknown', 'error', 'conflict' );
	}

	private static function diagnostic_args( $filters ) {
		$args = array();
		foreach ( $filters as $key => $value ) {
			$args[ 'stock_diag_' . $key ] = 'http' === $key && $value < 0 ? '' : (string) $value;
		}
		return $args;
	}

	public static function recent_events( $state, $filters ) {
		$events = array_slice( $state['recent'] ?? array(), -100 );
		return array_values( array_filter( array_reverse( $events ), static function ( $event ) use ( $filters ) {
			return ( '' === $filters['supplier'] || $filters['supplier'] === $event['supplier'] )
				&& ( '' === $filters['status'] || $filters['status'] === $event['status'] )
				&& ( $filters['http'] < 0 || $filters['http'] === (int) $event['http'] )
				&& ( ! $filters['id'] || $filters['id'] === (int) $event['id'] )
				&& ( '' === $filters['since'] || strcmp( $event['checked'], $filters['since'] ) >= 0 );
		} ) );
	}

	public static function download_diagnostics() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) );
		}
		check_admin_referer( 'tcsup_stock_diagnostics' );
		$filters = self::diagnostic_filters();
		try {
			$page = TCSUP_Stock_Store::diagnostics( $filters );
		} catch ( RuntimeException $exception ) {
			wp_die( esc_html__( 'Unable to read availability diagnostics.', 'taxocommerce-suppliers' ) );
		}
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="suppliers-stock-diagnostics.json"' );
		wp_send_json( array(
			'generated_at_utc' => gmdate( 'c' ),
			'filters' => $filters,
			'latest_observations' => $page['rows'],
			'next_after' => $page['next_after'],
			'recent_events' => self::recent_events( TCSUP_Stock_Job::state(), $filters ),
			'completed_cycles' => array_slice( TCSUP_Stock_Job::state()['cycles'] ?? array(), -30 ),
		) );
	}

	private static function render_diagnostics( $state ) {
		$filters = self::diagnostic_filters( $state['supplier'] ?? '' );
		try {
			$page = TCSUP_Stock_Store::diagnostics( $filters );
		} catch ( RuntimeException $exception ) {
			echo '<p role="status">' . esc_html__( 'Unable to read availability diagnostics.', 'taxocommerce-suppliers' ) . '</p>';
			return;
		}
		$recent = self::recent_events( $state, $filters );
		$args = self::diagnostic_args( $filters );
		$download = wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'tcsup_stock_diagnostics' ), $args ), admin_url( 'admin-post.php' ) ), 'tcsup_stock_diagnostics' );
		?>
		<section class="tcsup-card">
			<h2><?php esc_html_e( 'Availability diagnostics', 'taxocommerce-suppliers' ); ?></h2>
			<p><?php esc_html_e( 'Latest observation per reference, including earlier scans. This is not a complete scan history.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'HTTP 202 does not confirm availability. Requests to that supplier are deferred; its previous stock is preserved.', 'taxocommerce-suppliers' ); ?></p>
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
				<input type="hidden" name="page" value="taxocommerce-suppliers" />
				<input type="hidden" name="tab" value="sync" />
				<label><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?> <input name="stock_diag_supplier" type="text" value="<?php echo esc_attr( $filters['supplier'] ); ?>" /></label>
				<label><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?>
					<select name="stock_diag_status">
						<option value=""><?php esc_html_e( 'All', 'taxocommerce-suppliers' ); ?></option>
						<?php foreach ( self::observation_statuses() as $key ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['status'], $key ); ?>><?php echo esc_html( self::label( $key ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label>HTTP <input name="stock_diag_http" type="number" min="0" max="599" value="<?php echo esc_attr( $filters['http'] < 0 ? '' : (string) $filters['http'] ); ?>" /></label>
				<label><?php esc_html_e( 'ID de inventario (opcional)', 'taxocommerce-suppliers' ); ?> <input name="stock_diag_id" type="number" min="1" value="<?php echo esc_attr( $filters['id'] ? (string) $filters['id'] : '' ); ?>" /></label>
				<label><?php esc_html_e( 'From date', 'taxocommerce-suppliers' ); ?> (UTC) <input name="stock_diag_since" type="date" value="<?php echo esc_attr( $filters['since'] ); ?>" /></label>
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'taxocommerce-suppliers' ); ?></button>
			</form>
			<p><a class="button" href="<?php echo esc_url( $download ); ?>"><?php esc_html_e( 'Download filtered availability diagnostics (JSON)', 'taxocommerce-suppliers' ); ?></a> <?php esc_html_e( 'Up to 100 references per page and the last 100 matching recent events.', 'taxocommerce-suppliers' ); ?></p>
			<table class="widefat striped"><thead><tr>
				<th>ID</th><th><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></th><th>SKU</th><th><?php esc_html_e( 'Market', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Last check', 'taxocommerce-suppliers' ); ?> (UTC)</th><th><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?></th><th>HTTP</th><th><?php esc_html_e( 'Error', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Consecutive failures', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'WooCommerce stock result', 'taxocommerce-suppliers' ); ?></th>
			</tr></thead><tbody>
			<?php foreach ( $page['rows'] as $row ) : ?>
				<tr><td><?php echo esc_html( (string) $row['id'] ); ?></td><td><?php echo esc_html( $row['proveedor'] ); ?></td><td><?php echo esc_html( $row['sku'] ); ?></td><td><?php echo esc_html( $row['pais_origen'] ); ?></td><td><?php echo esc_html( $row['stock_checked_at'] ); ?></td><td><?php echo esc_html( self::label( $row['stock_observation_status'] ) ); ?></td><td><?php echo esc_html( (string) $row['stock_observation_http'] ); ?></td><td><code><?php echo esc_html( $row['stock_observation_error'] ); ?></code></td><td><?php echo esc_html( (string) $row['stock_failure_count'] ); ?></td><td><code><?php echo esc_html( $row['stock_woo_result'] ?? '' ); ?></code></td></tr>
			<?php endforeach; ?>
			<?php if ( ! $page['rows'] ) : ?><tr><td colspan="10"><?php esc_html_e( 'No scan results match these filters.', 'taxocommerce-suppliers' ); ?></td></tr><?php endif; ?>
			</tbody></table>
			<p>
			<?php if ( $filters['after'] ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $args, array( 'stock_diag_after' => 0 ) ), self::url() ) ); ?>"><?php esc_html_e( 'First page', 'taxocommerce-suppliers' ); ?></a><?php endif; ?>
			<?php if ( null !== $page['next_after'] ) : ?><a class="button" href="<?php echo esc_url( add_query_arg( array_merge( $args, array( 'stock_diag_after' => $page['next_after'] ) ), self::url() ) ); ?>"><?php esc_html_e( 'Next page', 'taxocommerce-suppliers' ); ?></a><?php endif; ?>
			</p>
			<details>
				<summary><?php esc_html_e( 'Recent scan events (last 100)', 'taxocommerce-suppliers' ); ?></summary>
				<table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Last check', 'taxocommerce-suppliers' ); ?> (UTC)</th><th><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?></th><th>HTTP</th><th><?php esc_html_e( 'Error', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Duration', 'taxocommerce-suppliers' ); ?> (s)</th><th><?php esc_html_e( 'Response', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Product', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Sync', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Price', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Stock', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Supplier deferred until', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'WooCommerce stock result', 'taxocommerce-suppliers' ); ?></th></tr></thead><tbody>
				<?php foreach ( $recent as $event ) : ?>
					<tr><td><?php echo esc_html( (string) $event['id'] ); ?></td><td><?php echo esc_html( $event['supplier'] ); ?></td><td><?php echo esc_html( $event['checked'] ); ?></td><td><?php echo esc_html( self::label( $event['status'] ) ); ?></td><td><?php echo esc_html( (string) $event['http'] ); ?></td><td><code><?php echo esc_html( $event['error'] . ' ' . ( $event['response']['transport_code'] ?? '' ) ); ?></code></td><td><?php echo esc_html( (string) $event['seconds'] ); ?></td><td><?php echo esc_html( ( $event['response']['content_type'] ?? '' ) . ' ' . ( isset( $event['response']['bytes'] ) ? $event['response']['bytes'] . ' B' : '' ) ); ?></td><td><?php echo esc_html( $event['product'] ?? $event['sku'] ?? '' ); ?></td><td><?php echo esc_html( 'preview' === ( $event['mode'] ?? '' ) ? __( 'Comprobar enlaces', 'taxocommerce-suppliers' ) : __( 'Update supplier availability', 'taxocommerce-suppliers' ) ); ?></td><td><?php echo esc_html( trim( ( $event['preview']['price'] ?? '' ) . ' ' . ( $event['preview']['currency'] ?? '' ) ) ); ?></td><td><?php echo esc_html( trim( ( $event['preview']['stock'] ?? '' ) . ' / ' . ( $event['preview']['identity'] ?? '' ), ' /' ) ); ?></td><td><?php echo esc_html( $event['deferred_until'] ? wp_date( 'Y-m-d H:i:s', $event['deferred_until'] ) : '—' ); ?></td><td><code><?php echo esc_html( $event['woo_result'] ?? '' ); ?></code></td></tr>
				<?php endforeach; ?>
				<?php if ( ! $recent ) : ?><tr><td colspan="14"><?php esc_html_e( 'No scan results match these filters.', 'taxocommerce-suppliers' ); ?></td></tr><?php endif; ?>
				</tbody></table>
			</details>
		</section>
		<?php
	}

	public static function render() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			return;
		}
		$state = TCSUP_Stock_Job::state();
		$status = $state['status'] ?? '';
		$active = in_array( $status, array( 'running', 'waiting' ), true );
		$paused = 'paused' === $status;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only message after authenticated POST.
		$notice = isset( $_GET['stock_notice'] ) && is_string( $_GET['stock_notice'] ) ? sanitize_key( wp_unslash( $_GET['stock_notice'] ) ) : '';
		$messages = array(
			'ok' => __( 'Job settings saved.', 'taxocommerce-suppliers' ),
			'busy' => __( 'Another availability operation is active. Try again after the current request.', 'taxocommerce-suppliers' ),
			'scheduler' => __( 'The background scheduler is unavailable.', 'taxocommerce-suppliers' ),
			'invalid_operation' => __( 'Invalid availability job request.', 'taxocommerce-suppliers' ),
			'woo_supplier_required' => __( 'Select a supplier before enabling WooCommerce stock updates.', 'taxocommerce-suppliers' ),
			'stock_job_error' => __( 'Availability job interrupted. Review the scheduler and resume.', 'taxocommerce-suppliers' ),
		);
		?>
		<section class="tcsup-card" id="tcsup-stock-progress">
			<h2><?php esc_html_e( 'Current or last synchronization', 'taxocommerce-suppliers' ); ?></h2>
			<?php if ( isset( $messages[ $notice ] ) ) : ?>
				<p role="status"><?php echo esc_html( $messages[ $notice ] ); ?></p>
			<?php endif; ?>
			<?php if ( $state ) : ?>
				<p><strong><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?>:</strong> <?php echo esc_html( self::label( $status ) ); ?> · <?php echo esc_html( number_format_i18n( (int) $state['processed'] ) . ' / ' . number_format_i18n( (int) $state['total'] ) ); ?> · <?php esc_html_e( 'Processing speed', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( (string) $state['effective'] . ' / ' . (string) $state['level'] ); ?></p>
				<p><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( $state['supplier'] ?: __( 'All suppliers', 'taxocommerce-suppliers' ) ); ?> · <?php esc_html_e( 'Market', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( $state['country'] ?: '—' ); ?> · <?php esc_html_e( 'Last updated', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $state['updated'] ) ); ?></p>
				<p><?php esc_html_e( 'Sync', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( ! empty( $state['catalog_plan']['id'] ) ? __( 'Supplier synchronization and schedules', 'taxocommerce-suppliers' ) : ( ! empty( $state['read_only'] ) ? __( 'Comprobar enlaces', 'taxocommerce-suppliers' ) : ( ! empty( $state['woo'] ) ? __( 'Update WooCommerce stock for the selected supplier', 'taxocommerce-suppliers' ) : __( 'Update supplier availability', 'taxocommerce-suppliers' ) ) ) ); ?><?php if ( ! empty( $state['repeat'] ) ) : ?> · <?php esc_html_e( 'Repeat 24 hours after each completed cycle', 'taxocommerce-suppliers' ); ?><?php endif; ?><?php if ( ! empty( $state['id'] ) ) : ?> · ID <?php echo esc_html( (string) $state['id'] ); ?><?php endif; ?></p>
				<?php if ( $active ) : ?>
					<p><?php esc_html_e( 'Next scheduled step', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $state['due'] ) ); ?></p>
					<?php if ( time() > (int) $state['due'] + 300 ) : ?>
						<p role="status"><?php esc_html_e( 'The background scheduler is delayed. Check scheduled tasks.', 'taxocommerce-suppliers' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>
				<?php if ( ! empty( $state['error'] ) ) : ?><p role="status"><?php echo esc_html( $messages['stock_job_error'] ); ?></p><?php endif; ?>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Rows', 'taxocommerce-suppliers' ); ?></th></tr></thead><tbody>
				<?php foreach ( array( 'confirmed_available', 'confirmed_unavailable', 'backorder', 'preorder', 'discontinued', 'ambiguous', 'unknown', 'error', 'conflict' ) as $key ) : ?>
					<tr><td><?php echo esc_html( self::label( $key ) ); ?></td><td><?php echo esc_html( number_format_i18n( (int) ( $state['counts'][ $key ] ?? 0 ) ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<?php if ( ! empty( $state['woo'] ) ) : ?>
					<h3><?php esc_html_e( 'WooCommerce stock result', 'taxocommerce-suppliers' ); ?></h3>
					<table class="widefat striped"><tbody><?php foreach ( $state['woo_counts'] ?? array() as $key => $count ) : ?><tr><td><code><?php echo esc_html( $key ); ?></code></td><td><?php echo esc_html( number_format_i18n( (int) $count ) ); ?></td></tr><?php endforeach; ?></tbody></table>
				<?php endif; ?>
				<?php if ( ! empty( $state['catalog_plan']['id'] ) ) : ?>
					<h3><?php esc_html_e( 'Supplier price results', 'taxocommerce-suppliers' ); ?></h3>
					<p><?php foreach ( $state['price_counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code> <?php endforeach; ?></p>
					<h3><?php esc_html_e( 'Discovery results', 'taxocommerce-suppliers' ); ?></h3>
					<p><?php foreach ( $state['discovery']['counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code> <?php endforeach; ?></p>
				<?php endif; ?>
				<?php if ( ! empty( $state['last'] ) ) : $last = $state['last']; ?>
					<p><strong><?php esc_html_e( 'Last check', 'taxocommerce-suppliers' ); ?>:</strong> #<?php echo esc_html( (string) $last['id'] ); ?> · <?php echo esc_html( $last['supplier'] ); ?> · <?php echo esc_html( self::label( $last['status'] ) ); ?> · HTTP <?php echo esc_html( (string) $last['http'] ); ?> · <?php echo esc_html( $last['checked'] ); ?> UTC</p>
				<?php endif; ?>
				<?php foreach ( $state['queue'] as $provider ) : ?>
					<?php if ( ! $provider['done'] && $provider['until'] > time() ) : ?>
						<p><?php esc_html_e( 'Supplier deferred until', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( $provider['supplier'] . ' — ' . wp_date( 'Y-m-d H:i:s', (int) $provider['until'] ) ); ?></p>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php endif; ?>
			<form id="tcsup-sync-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tcsup_url_sync' ) ); ?>">
				<input type="hidden" name="action" value="tcsup_stock_job" />
				<?php wp_nonce_field( 'tcsup_stock_job' ); ?>
				<details class="tcsup-card" <?php if ( ! $state || ( ! empty( $notice ) && ! $active && ! $paused ) ) : ?>open<?php endif; ?>>
					<summary><?php esc_html_e( 'Targeted checks and stock-only updates', 'taxocommerce-suppliers' ); ?></summary>
					<p><?php esc_html_e( 'Updates accepted supplier inventory only when the exact reference is verified. WooCommerce stock is optional. Prices are never updated.', 'taxocommerce-suppliers' ); ?></p>
					<p><?php esc_html_e( 'Comprobar enlaces', 'taxocommerce-suppliers' ); ?>: <?php esc_html_e( 'Consulta de solo lectura: no modifica precios, stock ni contenidos.', 'taxocommerce-suppliers' ); ?></p>
				<?php TCSUP_URL_Sync::render_filters( $state ); ?>
				<?php if ( ! $active && ! $paused ) : ?>
					<p><label for="tcsup-stock-level"><?php esc_html_e( 'Processing speed', 'taxocommerce-suppliers' ); ?></label>
						<select id="tcsup-stock-level" name="level">
							<?php for ( $level = 1; $level <= 5; ++$level ) : ?>
								<option value="<?php echo esc_attr( (string) $level ); ?>" <?php selected( 2, $level ); ?>><?php echo esc_html( (string) $level ); ?></option>
							<?php endfor; ?>
						</select>
					</p>
					<?php self::render_pacing_help(); ?>
					<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
						<p><label><input type="checkbox" name="woo" value="1" /> <?php esc_html_e( 'Update WooCommerce stock for the selected supplier', 'taxocommerce-suppliers' ); ?></label></p>
						<p class="description"><?php esc_html_e( 'Only HTTP 200 with a verified product and explicit availability can change linked WooCommerce stock. Errors preserve stock. Simple published products with status-only stock are supported; quantity-managed products, unverified links and uncertain alternative suppliers are logged without changes.', 'taxocommerce-suppliers' ); ?></p>
					<?php endif; ?>
					<p><label><input type="checkbox" name="repeat" value="1" /> <?php esc_html_e( 'Repeat 24 hours after each completed cycle', 'taxocommerce-suppliers' ); ?></label></p>
					<p class="description"><?php esc_html_e( 'Repetition and WooCommerce updates apply only to availability updates, never to read-only checks.', 'taxocommerce-suppliers' ); ?></p>
					<button type="submit" class="button" data-sync-start name="operation" value="preview"><?php esc_html_e( 'Comprobar enlaces', 'taxocommerce-suppliers' ); ?></button>
					<button type="submit" class="button button-primary" data-sync-start name="operation" value="start"><?php esc_html_e( 'Update supplier availability', 'taxocommerce-suppliers' ); ?></button>
				<?php endif; ?>
				</details>
				<?php if ( $active ) : ?>
					<button type="submit" class="button" name="operation" value="pause" formnovalidate><?php esc_html_e( 'Pause', 'taxocommerce-suppliers' ); ?></button>
				<?php elseif ( $paused ) : ?>
					<button type="submit" class="button button-primary" name="operation" value="resume" formnovalidate><?php esc_html_e( 'Resume', 'taxocommerce-suppliers' ); ?></button>
				<?php endif; ?>
				<?php if ( $active || $paused ) : ?>
					<button type="submit" class="button" name="operation" value="stop" formnovalidate><?php esc_html_e( 'Stop', 'taxocommerce-suppliers' ); ?></button>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( self::url() . '#tcsup-stock-progress' ); ?>"><?php esc_html_e( 'Refresh status', 'taxocommerce-suppliers' ); ?></a>
			</form>
			<p class="description"><?php esc_html_e( 'Start with one reference. You can leave this screen while the scheduler runs. Missing or ambiguous evidence does not overwrite availability.', 'taxocommerce-suppliers' ); ?></p>
			<?php TCSUP_Indexed_Stock::render(); ?>
			<?php if ( ! empty( $state['cycles'] ) ) : ?>
				<details class="tcsup-card">
					<summary><?php esc_html_e( 'Completed scan cycles (last 30)', 'taxocommerce-suppliers' ); ?></summary>
					<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Market', 'taxocommerce-suppliers' ); ?></th><th>ID</th><th><?php esc_html_e( 'Sync', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Date', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Rows', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'WooCommerce stock result', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Supplier price results', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Discovery results', 'taxocommerce-suppliers' ); ?></th></tr></thead><tbody>
					<?php foreach ( array_reverse( $state['cycles'] ) as $cycle ) : ?>
						<tr><td><?php echo esc_html( $cycle['supplier'] ?: __( 'All suppliers', 'taxocommerce-suppliers' ) ); ?></td><td><?php echo esc_html( $cycle['country'] ); ?></td><td><?php echo esc_html( (string) $cycle['id'] ); ?></td><td><?php echo esc_html( ! empty( $cycle['catalog_plan'] ) ? __( 'Supplier synchronization and schedules', 'taxocommerce-suppliers' ) : ( 'preview' === $cycle['mode'] ? __( 'Comprobar enlaces', 'taxocommerce-suppliers' ) : ( 'woo' === $cycle['mode'] ? __( 'Update WooCommerce stock for the selected supplier', 'taxocommerce-suppliers' ) : __( 'Update supplier availability', 'taxocommerce-suppliers' ) ) ) ); ?></td><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', $cycle['started'] ) . ' — ' . wp_date( 'Y-m-d H:i:s', $cycle['finished'] ) ); ?></td><td><?php echo esc_html( $cycle['processed'] . ' / ' . $cycle['total'] ); ?><?php foreach ( $cycle['counts'] as $key => $count ) : ?><br><?php echo esc_html( self::label( $key ) . ': ' . $count ); ?><?php endforeach; ?></td><td><?php foreach ( $cycle['woo_counts'] as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code><br><?php endforeach; ?></td><td><?php foreach ( $cycle['price_counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code><br><?php endforeach; ?></td><td><?php foreach ( $cycle['discovery'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code><br><?php endforeach; ?></td></tr>
					<?php endforeach; ?>
					</tbody></table>
				</details>
			<?php endif; ?>
		</section>
		<?php
		self::render_diagnostics( $state );
	}
}
