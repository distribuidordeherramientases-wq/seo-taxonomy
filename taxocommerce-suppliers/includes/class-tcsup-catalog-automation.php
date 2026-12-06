<?php
/** Opt-in supplier catalogue schedules. The existing worker owns all network and commercial writes. */
defined( 'ABSPATH' ) || exit;

final class TCSUP_Catalog_Automation {
	const OPTION = 'tcsup_catalog_plans';
	const HOOK = 'tcsup_catalog_dispatch';
	const GROUP = 'taxocommerce-suppliers-catalog';

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'dispatch' ) );
		add_action( 'admin_init', array( __CLASS__, 'recover' ) );
		add_action( 'admin_post_tcsup_catalog_plan', array( __CLASS__, 'handle' ) );
		add_action( 'admin_post_tcsup_catalog_report', array( __CLASS__, 'download' ) );
	}

	public static function plans() {
		$plans = get_option( self::OPTION, array() );
		return is_array( $plans ) ? $plans : array();
	}

	private static function save( $plans ) {
		if ( ! TCSUP_Stock_Job::owns_lock() || ( ! update_option( self::OPTION, $plans, false ) && self::plans() !== $plans ) ) {
			throw new RuntimeException( 'catalog_checkpoint' );
		}
	}

	private static function fresh() {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return self::plans();
	}

	/** Use the site's civil time, not UTC or a fixed 24-hour offset, including DST. */
	public static function next_due( $now, $hour, $days, $timezone, $after_run = false ) {
		$local = ( new DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $timezone );
		list( $h, $m ) = array_map( 'intval', explode( ':', $hour ) );
		$target = $local->setTime( $h, $m );
		if ( $after_run || $target->getTimestamp() <= $now ) {
			$target = $target->modify( '+' . max( 1, (int) $days ) . ' days' )->setTime( $h, $m );
		}
		return $target->getTimestamp();
	}

	public static function normalize( $input, $owner ) {
		$supplier = trim( $input['supplier'] ?? '' );
		$raw_host = trim( $input['host'] ?? '' );
		$host = TCSUP_Profiles::scan_host( $raw_host );
		if ( '' !== $raw_host && '' === $host ) {
			return new WP_Error( 'invalid_scan_url' );
		}
		$hour = $input['hour'] ?? '';
		$country = strtoupper( $input['country'] ?? '' );
		$market = $input['market'] ?? '';
		$search = $input['search'] ?? '';
		if ( '' !== $supplier && ( '' === $host || '' === $search ) ) {
			$preferences = TCSUP_Profiles::scan_preferences( $supplier );
			$host = '' === $host ? $preferences['host'] : $host;
			$search = '' === $search ? $preferences['source'] : $search;
		}
		$search = '' === $search ? 'none' : $search;
		$basis = $input['price_basis'] ?? 'none';
		$level = (int) ( $input['level'] ?? 0 );
		$days = (int) ( $input['days'] ?? 0 );
		$keywords = trim( $input['keywords'] ?? '' );
		$woo = '1' === ( $input['woo'] ?? '' );
		if ( '' === $supplier || strlen( $supplier ) > 190 || ! preg_match( '/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D', $hour )
			|| ( '' !== $country && ! preg_match( '/^[A-Z]{2}$/D', $country ) )
			|| ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) || $level < 1 || $level > 5 || $days < 1 || $days > 7
			|| ! in_array( $search, array( 'none', 'google', 'bing', 'both' ), true ) || ! in_array( $basis, array( 'none', 'gross', 'net' ), true )
			|| strlen( $keywords ) > 120
			|| ! user_can( $owner, TCSUP_Admin::capability() ) || ( $woo && ! user_can( $owner, 'manage_woocommerce' ) ) ) {
			return new WP_Error( 'invalid_operation' );
		}
		if ( ( 'none' !== $search || 'none' !== $basis ) && ( '' === $host || ! wp_http_validate_url( 'https://' . $host . '/' ) ) ) {
			return new WP_Error( 'invalid_scan_url' );
		}
		if ( 'none' !== $search && ! TCSUP_Indexed_Stock::catalog_configured() ) {
			return new WP_Error( 'serpapi_missing' );
		}
		return array( 'id' => hash( 'sha256', strtolower( $supplier ) ), 'supplier' => $supplier, 'host' => $host, 'country' => $country, 'market' => $market, 'hour' => $hour, 'days' => $days, 'level' => $level, 'search' => $search, 'keywords' => $keywords, 'price_basis' => $basis, 'woo' => $woo, 'enabled' => '1' === ( $input['enabled'] ?? '' ), 'owner' => (int) $owner );
	}

	private static function ensure_schedule() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'tcsup_stock_five_minutes', self::HOOK );
		}
		if ( function_exists( 'as_schedule_recurring_action' ) && function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 60, 300, self::HOOK, array(), self::GROUP, true );
		}
		return (bool) wp_next_scheduled( self::HOOK ) || ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::HOOK, array(), self::GROUP ) );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	public static function recover() {
		foreach ( self::plans() as $plan ) {
			if ( ! empty( $plan['enabled'] ) || ! empty( $plan['queued'] ) ) {
				self::ensure_schedule();
				break;
			}
		}
	}

	/** Save settings and queue a run without replacing a running or paused job. */
	public static function configure( $input, $owner, $run ) {
		$plan = self::normalize( $input, $owner );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return TCSUP_Stock_Job::locked( static function () use ( $plan, $run ) {
			$plans = self::fresh();
			$id = $plan['id'];
			if ( ! isset( $plans[ $id ] ) && count( $plans ) >= 100 ) {
				return new WP_Error( 'invalid_operation' );
			}
			$old = $plans[ $id ] ?? array();
			$state = TCSUP_Stock_Job::state();
			$busy = $id === ( $state['catalog_plan']['id'] ?? '' ) && in_array( $state['status'] ?? '', array( 'running', 'waiting', 'paused' ), true );
			$plan['queued'] = $run && ! $busy;
			$plan['due'] = self::next_due( time(), $plan['hour'], 1, wp_timezone() );
			if ( ! empty( $old['due'] ) && $plan['hour'] === ( $old['hour'] ?? '' ) && $plan['days'] === ( $old['days'] ?? 0 ) && $plan['enabled'] === ( $old['enabled'] ?? false ) ) {
				$plan['due'] = $old['due'];
			}
			foreach ( array( 'last_token', 'last_started', 'last_error' ) as $field ) {
				$plan[ $field ] = $old[ $field ] ?? '';
			}
			if ( ( $plan['enabled'] || $plan['queued'] ) && ! self::ensure_schedule() ) {
				return new WP_Error( 'scheduler' );
			}
			$plans[ $id ] = $plan;
			self::save( $plans );
			return self::dispatch_locked();
		} );
	}

	public static function dispatch() {
		try {
			TCSUP_Stock_Job::locked( array( __CLASS__, 'dispatch_locked' ) );
		} catch ( Throwable $exception ) {
			// The next scheduled dispatch retries; no active job is discarded.
		}
	}

	public static function dispatch_locked() {
		if ( ! TCSUP_Stock_Job::owns_lock() ) {
			return new WP_Error( 'busy' );
		}
		$state = TCSUP_Stock_Job::state();
		if ( in_array( $state['status'] ?? '', array( 'running', 'waiting', 'paused' ), true ) ) {
			return true;
		}
		$plans = self::fresh();
		uasort( $plans, static function ( $a, $b ) {
			return array( empty( $a['queued'] ), (int) $a['due'], $a['id'] ) <=> array( empty( $b['queued'] ), (int) $b['due'], $b['id'] );
		} );
		$now = time();
		foreach ( $plans as $id => $plan ) {
			if ( empty( $plan['queued'] ) && ( empty( $plan['enabled'] ) || (int) $plan['due'] > $now ) ) {
				continue;
			}
			// Recover a launch whose worker checkpoint was committed before plan bookkeeping.
			$slot = (int) $plan['due'];
			$previous = $state['catalog_plan'] ?? array();
			if ( $id === ( $previous['id'] ?? '' ) && $slot === (int) ( $previous['slot'] ?? 0 ) && ( $plan['last_token'] ?? '' ) !== ( $state['token'] ?? '' ) ) {
				$plan['last_token'] = $state['token'];
				$plan['last_started'] = $state['started'];
				$plan['queued'] = false;
				$plan['due'] = self::next_due( $now, $plan['hour'], $plan['days'], wp_timezone(), true );
				$plans[ $id ] = $plan;
				self::save( $plans );
				continue;
			}
			$config = $plan;
			$config['slot'] = $slot;
			$result = TCSUP_Stock_Job::start_scheduled( array( 'supplier' => $plan['supplier'], 'country' => $plan['country'], 'id' => 0, 'level' => $plan['level'], 'repeat' => false, 'woo' => $plan['woo'], 'catalog_plan' => $config ), (int) $plan['owner'] );
			if ( is_wp_error( $result ) ) {
				$plan['last_error'] = $result->get_error_code();
				if ( in_array( $plan['last_error'], array( 'permission', 'invalid_operation' ), true ) ) {
					$plan['enabled'] = false;
					$plan['queued'] = false;
				}
				$plans[ $id ] = $plan;
				self::save( $plans );
				continue;
			}
			$plan['queued'] = false;
			$plan['last_token'] = $result['token'];
			$plan['last_started'] = $result['started'];
			$plan['last_error'] = '';
			// Preserve the regular appointment for an early manual run.
			if ( $slot <= $now ) {
				$plan['due'] = self::next_due( $now, $plan['hour'], $plan['days'], wp_timezone(), true );
			}
			$plans[ $id ] = $plan;
			self::save( $plans );
			return true;
		}
		return true;
	}

	public static function price_host_matches( $row, $host ) {
		$url = (string) ( ( $row['url_origen'] ?? '' ) ?: ( $row['url_canonica'] ?? '' ) );
		$actual = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '' !== $host && in_array( $actual, array( $host, 'www.' . $host ), true );
	}

	/** Only explicitly selected price basis, same currency and a verified single offer. */
	public static function price_changes( $row, $result, $basis ) {
		$none = array( 'status' => 'unverified', 'changes' => array() );
		$price = $result['preview']['price'] ?? '';
		$currency = $result['preview']['currency'] ?? '';
		if ( ! in_array( $basis, array( 'gross', 'net' ), true ) || 200 !== (int) ( $result['meta']['http_status'] ?? 0 ) || ! TCSUP_Stock_Adapter::confirmed( $result ) || empty( $result['meta']['price_verified'] )
			|| ! is_string( $price ) || ! preg_match( '/^[0-9]{1,10}(?:\.[0-9]{1,6})?$/D', $price ) || (float) $price <= 0
			|| ! preg_match( '/^[A-Z]{3}$/D', $currency ) || $currency !== ( $row['moneda'] ?? '' )
			|| ( isset( $result['meta']['tax_included'] ) && ( 'gross' === $basis ) !== $result['meta']['tax_included'] ) ) {
			return $none;
		}
		$primary = 'gross' === $basis ? 'precio_con_iva' : 'precio_sin_iva';
		$other = 'gross' === $basis ? 'precio_sin_iva' : 'precio_con_iva';
		$values = array( $primary => number_format( (float) $price, 6, '.', '' ) );
		$tax = $row['iva_porcentaje'] ?? null;
		if ( null !== $tax && '' !== $tax && is_numeric( $tax ) && (float) $tax >= 0 && (float) $tax <= 100 ) {
			$factor = 1 + (float) $tax / 100;
			$values[ $other ] = number_format( 'gross' === $basis ? (float) $price / $factor : (float) $price * $factor, 6, '.', '' );
		} elseif ( null !== ( $row[ $other ] ?? null ) && '' !== $row[ $other ] ) {
			// Never leave a previously known companion price inconsistent.
			return array( 'status' => 'unknown_tax', 'changes' => array() );
		}
		$changes = array_filter( $values, static function ( $value, $key ) use ( $row ) {
			return null === ( $row[ $key ] ?? null ) || abs( (float) $row[ $key ] - (float) $value ) >= 0.0000005;
		}, ARRAY_FILTER_USE_BOTH );
		return array( 'status' => $changes ? 'updated' : 'unchanged', 'changes' => $changes );
	}

	public static function known_url( $supplier, $url ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Use the current supplier inventory, including rejected and pending rows.
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE proveedor=%s AND (url_origen=%s OR url_canonica=%s) LIMIT 1', TCSUP_Schema::catalog_table(), $supplier, $url, $url ) );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'inventory_query' );
		}
		return (bool) $id;
	}

	/** Never publish, relink, overwrite or resurrect an existing supplier reference. */
	public static function insert_pending( $plan, $candidate, $result ) {
		global $wpdb;
		if ( ! TCSUP_Stock_Job::owns_lock() || ! TCSUP_Stock_Adapter::confirmed( $result ) || 200 !== (int) $result['meta']['http_status'] || ! user_can( (int) $plan['owner'], TCSUP_Admin::capability() ) ) {
			return 'unverified';
		}
		$currency = $result['preview']['currency'] ?? '';
		if ( ! preg_match( '/^[A-Z]{3}$/D', $currency ) ) {
			return 'unverified';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Check all supplier states and markets before a pending-only insertion.
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE proveedor=%s AND (sku=%s OR proveedor_id_externo=%s OR (%s<>%s AND mpn=%s) OR url_origen=%s OR url_canonica=%s) LIMIT 1', TCSUP_Schema::catalog_table(), $plan['supplier'], $candidate['sku'], $candidate['proveedor_id_externo'], $candidate['mpn'], '', $candidate['mpn'], $candidate['url_origen'], $candidate['url_canonica'] ) );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'inventory_query' );
		}
		if ( $known ) {
			return 'existing';
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		$data = array_merge( $candidate, array( 'proveedor' => $plan['supplier'], 'pais_origen' => $plan['country'] ?: substr( $plan['market'], 3 ), 'moneda' => $currency, 'estado_seleccion' => 'pendiente', 'estado_sincronizacion' => 'nuevo', 'modo_imagenes' => 'external', 'primera_importacion' => $now, 'ultima_importacion' => $now, 'creado' => $now, 'actualizado' => $now ) );
		$stock = TCSUP_Stock_Store::changes( array( 'stock_failure_count' => 0, 'stock_last_known_quantity' => null, 'stock_cantidad' => null ), $result );
		$data = array_merge( $data, $stock, self::price_changes( $data, $result, $plan['price_basis'] )['changes'] );
		$data['hash_producto'] = hash( 'sha256', wp_json_encode( $candidate ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- New pending supplier row; existing records are never overwritten.
		if ( false === $wpdb->insert( TCSUP_Schema::catalog_table(), $data ) ) {
			return 'insert_error';
		}
		return TCSUP_Price_History::capture( (int) $wpdb->insert_id, 'catalog_auto' ) ? 'inserted_pending' : 'inserted_pending_history_error';
	}

	private static function guard() {
		if ( ! current_user_can( TCSUP_Admin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) );
		}
	}

	public static function handle() {
		self::guard();
		check_admin_referer( 'tcsup_catalog_plan' );
		$input = array();
		foreach ( array( 'supplier', 'host', 'country', 'market', 'hour', 'days', 'level', 'search', 'keywords', 'price_basis', 'woo', 'enabled', 'operation' ) as $field ) {
			if ( isset( $_POST[ $field ] ) && is_string( $_POST[ $field ] ) ) {
				$input[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
			}
		}
		try {
			$result = self::configure( $input, get_current_user_id(), 'run' === ( $input['operation'] ?? '' ) );
		} catch ( Throwable $exception ) {
			$result = new WP_Error( 'stock_job_error' );
		}
		wp_safe_redirect( add_query_arg( 'catalog_notice', is_wp_error( $result ) ? $result->get_error_code() : 'ok', admin_url( 'admin.php?page=taxocommerce-suppliers&tab=import' ) ) );
		exit;
	}

	public static function download() {
		self::guard();
		check_admin_referer( 'tcsup_catalog_report' );
		$state = TCSUP_Stock_Job::state();
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="suppliers-catalog-report.json"' );
		wp_send_json( array( 'generated_at_utc' => gmdate( 'c' ), 'plans' => array_values( self::plans() ), 'active' => array_intersect_key( $state, array_flip( array( 'status', 'supplier', 'processed', 'total', 'started', 'due', 'counts', 'woo_counts', 'price_counts', 'discovery', 'last', 'error' ) ) ), 'completed_cycles' => $state['cycles'] ?? array(), 'recent_events' => $state['recent'] ?? array() ) );
	}

	private static function form( $plan ) {
		$is_new = empty( $plan['supplier'] );
		$locale = str_replace( '_', '-', determine_locale() );
		$defaults = array( 'supplier' => '', 'host' => '', 'country' => '', 'market' => preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $locale ) ? $locale : 'en-US', 'hour' => '04:00', 'days' => 1, 'level' => 3, 'search' => '', 'keywords' => '', 'price_basis' => 'none', 'woo' => false, 'enabled' => false );
		$plan = array_merge( $defaults, $plan );
		?>
		<form class="tcsup-catalog-plan" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="tcsup_catalog_plan">
			<?php wp_nonce_field( 'tcsup_catalog_plan' ); ?>
			<p><label><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?> <input name="supplier" required maxlength="190" value="<?php echo esc_attr( $plan['supplier'] ); ?>" <?php if ( $is_new ) : ?>list="tcsup-scan-suppliers" autocomplete="off"<?php else : ?>readonly<?php endif; ?>></label></p>
			<p><label><?php esc_html_e( 'Supplier domain', 'taxocommerce-suppliers' ); ?> <input name="host" maxlength="2048" placeholder="https://example.com/" value="<?php echo esc_attr( $plan['host'] ); ?>"></label>
				<label><?php esc_html_e( 'Market country', 'taxocommerce-suppliers' ); ?> <input name="country" maxlength="2" value="<?php echo esc_attr( $plan['country'] ); ?>"></label></p>
			<p><label><?php esc_html_e( 'Schedule time (site timezone)', 'taxocommerce-suppliers' ); ?> <input name="hour" type="time" required value="<?php echo esc_attr( $plan['hour'] ); ?>"></label>
				<label><?php esc_html_e( 'Interval (days)', 'taxocommerce-suppliers' ); ?> <input name="days" type="number" min="1" max="7" required value="<?php echo esc_attr( (string) $plan['days'] ); ?>"></label>
				<label><?php esc_html_e( 'Processing speed', 'taxocommerce-suppliers' ); ?> <select name="level"><?php foreach ( range( 1, 5 ) as $level ) : ?><option value="<?php echo esc_attr( (string) $level ); ?>" <?php selected( $plan['level'], $level ); ?>><?php echo esc_html( (string) $level ); ?></option><?php endforeach; ?></select></label></p>
			<p><label><?php esc_html_e( 'Discovery source', 'taxocommerce-suppliers' ); ?> <select name="search">
				<option value="" <?php selected( $plan['search'], '' ); ?>><?php esc_html_e( 'Use supplier preferences', 'taxocommerce-suppliers' ); ?></option>
				<option value="none" <?php selected( $plan['search'], 'none' ); ?>><?php esc_html_e( 'Direct HTTP only (existing inventory)', 'taxocommerce-suppliers' ); ?></option>
				<option value="google" <?php selected( $plan['search'], 'google' ); ?>>Google</option>
				<option value="bing" <?php selected( $plan['search'], 'bing' ); ?>>Bing</option>
				<option value="both" <?php selected( $plan['search'], 'both' ); ?>>Google + Bing</option>
			</select></label>
			<label><?php esc_html_e( 'Search market (language-country)', 'taxocommerce-suppliers' ); ?> <input name="market" maxlength="5" required value="<?php echo esc_attr( $plan['market'] ); ?>"></label>
			<label><?php esc_html_e( 'Optional search keywords', 'taxocommerce-suppliers' ); ?> <input name="keywords" maxlength="120" value="<?php echo esc_attr( $plan['keywords'] ); ?>"></label></p>
			<p><button type="button" class="button tcsup-apply-scan-preferences" hidden><?php esc_html_e( 'Use supplier preferences', 'taxocommerce-suppliers' ); ?></button></p>
			<p><label><?php esc_html_e( 'Supplier price basis', 'taxocommerce-suppliers' ); ?> <select name="price_basis">
				<option value="none" <?php selected( $plan['price_basis'], 'none' ); ?>><?php esc_html_e( 'Do not update prices', 'taxocommerce-suppliers' ); ?></option>
				<option value="gross" <?php selected( $plan['price_basis'], 'gross' ); ?>><?php esc_html_e( 'Price incl. tax', 'taxocommerce-suppliers' ); ?></option>
				<option value="net" <?php selected( $plan['price_basis'], 'net' ); ?>><?php esc_html_e( 'Price excl. tax', 'taxocommerce-suppliers' ); ?></option>
			</select></label></p>
			<p><label><input type="checkbox" name="woo" value="1" <?php checked( $plan['woo'] ); ?>> <?php esc_html_e( 'Update WooCommerce stock for the selected supplier', 'taxocommerce-suppliers' ); ?></label></p>
			<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $plan['enabled'] ); ?>> <?php esc_html_e( 'Enable schedule', 'taxocommerce-suppliers' ); ?></label></p>
			<p><button class="button" type="submit" name="operation" value="save"><?php esc_html_e( 'Save', 'taxocommerce-suppliers' ); ?></button>
				<button class="button button-primary" type="submit" name="operation" value="run"><?php esc_html_e( 'Run now', 'taxocommerce-suppliers' ); ?></button></p>
		</form>
		<?php
	}

	private static function notice( $code ) {
		$messages = array(
			'ok' => __( 'Configuration saved.', 'taxocommerce-suppliers' ),
			'invalid_scan_url' => __( 'Invalid supplier URL.', 'taxocommerce-suppliers' ),
			'serpapi_missing' => __( 'SerpApi is not configured.', 'taxocommerce-suppliers' ),
			'invalid_operation' => __( 'Invalid availability job request.', 'taxocommerce-suppliers' ),
		);
		return $messages[ $code ] ?? $code;
	}

	public static function render() {
		$plans = self::plans();
		$state = TCSUP_Stock_Job::state();
		?>
		<section class="tcsup-card">
			<h2><?php esc_html_e( '2. Automatic supplier updates', 'taxocommerce-suppliers' ); ?></h2>
			<datalist id="tcsup-scan-suppliers">
				<?php foreach ( TCSUP_Profiles::scan_directory() as $supplier ) : ?>
					<option value="<?php echo esc_attr( $supplier['proveedor'] ); ?>" data-scan-host="<?php echo esc_attr( TCSUP_Profiles::scan_host( $supplier['scan_url'] ?? '' ) ); ?>" data-scan-source="<?php echo esc_attr( $supplier['scan_source'] ?? '' ); ?>"></option>
				<?php endforeach; ?>
			</datalist>
			<p class="description"><a href="<?php echo esc_url( admin_url( 'admin.php?page=taxocommerce-suppliers&tab=providers' ) ); ?>"><?php esc_html_e( 'Supplier management', 'taxocommerce-suppliers' ); ?></a> · <?php esc_html_e( 'Enter a public domain or full HTTP(S) URL. Only the domain is used for discovery; existing products use their own URLs. These preferences prefill new schedules without changing saved schedules or active scans.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'One worker for all suppliers. Existing inventory uses direct HTTP; optional Google and Bing discovery uses up to one paid search per source and verifies up to 20 candidate URLs. New products are pending, never published. Selling prices are never changed.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Schedules use the WordPress timezone and queue behind running or paused jobs. A legacy repeating job must be stopped before the queue can advance.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Price updates require a verified offer, matching currency and known tax basis; otherwise existing prices are preserved.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Indexed searches are a limited discovery pilot, not a complete catalogue. Configure a public supplier domain and use only public search keywords. A SerpApi key is required; no search runs unless explicitly selected.', 'taxocommerce-suppliers' ); ?></p>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice after authenticated POST.
			$notice = isset( $_GET['catalog_notice'] ) && is_string( $_GET['catalog_notice'] ) ? sanitize_key( wp_unslash( $_GET['catalog_notice'] ) ) : '';
			if ( $notice ) :
				?>
				<p><strong><?php echo esc_html( self::notice( $notice ) ); ?></strong></p>
			<?php endif; ?>
			<?php foreach ( $plans as $plan ) : ?>
				<details class="tcsup-card" open>
					<summary><strong><?php echo esc_html( $plan['supplier'] ); ?></strong> · <?php echo esc_html( ! empty( $plan['queued'] ) ? __( 'Queued', 'taxocommerce-suppliers' ) : ( $plan['enabled'] ? __( 'Enabled', 'taxocommerce-suppliers' ) : __( 'Disabled', 'taxocommerce-suppliers' ) ) ); ?></summary>
					<?php if ( $plan['enabled'] ) : ?><p><?php esc_html_e( 'Next scheduled step', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $plan['due'] ) ); ?></p><?php endif; ?>
					<?php if ( ! empty( $plan['last_started'] ) ) : ?><p><?php esc_html_e( 'Last check', 'taxocommerce-suppliers' ); ?>: <?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $plan['last_started'] ) ); ?></p><?php endif; ?>
					<?php if ( $plan['id'] === ( $state['catalog_plan']['id'] ?? '' ) ) : ?><p><?php echo esc_html( TCSUP_Stock_Admin::label( $state['status'] ) . ' · ' . $state['processed'] . ' / ' . $state['total'] ); ?> · <a href="<?php echo esc_url( admin_url( 'admin.php?page=taxocommerce-suppliers&tab=sync' ) ); ?>"><?php esc_html_e( 'Sincronización', 'taxocommerce-suppliers' ); ?></a></p><?php endif; ?>
					<?php if ( ! empty( $plan['last_error'] ) ) : ?><p><?php echo esc_html( $plan['last_error'] ); ?></p><?php endif; ?>
					<?php
					$active = $plan['id'] === ( $state['catalog_plan']['id'] ?? '' ) ? $state : array();
					$cycles = array_values( array_filter( array_reverse( $state['cycles'] ?? array() ), static function ( $cycle ) use ( $plan ) {
						return $plan['id'] === ( $cycle['catalog_plan'] ?? '' );
					} ) );
					if ( $active ) :
						?>
						<p><strong><?php esc_html_e( 'Supplier price results', 'taxocommerce-suppliers' ); ?>:</strong>
						<?php foreach ( $active['price_counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code> <?php endforeach; ?></p>
						<p><strong><?php esc_html_e( 'Discovery results', 'taxocommerce-suppliers' ); ?>:</strong>
						<?php foreach ( $active['discovery']['counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code> <?php endforeach; ?></p>
					<?php endif; ?>
					<?php if ( $cycles ) : ?>
						<details><summary><?php esc_html_e( 'Completed scan cycles (last 30)', 'taxocommerce-suppliers' ); ?></summary>
						<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Date', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Rows', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Supplier price results', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Discovery results', 'taxocommerce-suppliers' ); ?></th></tr></thead><tbody>
						<?php foreach ( $cycles as $cycle ) : ?>
							<tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $cycle['finished'] ) ); ?></td><td><?php echo esc_html( $cycle['processed'] . ' / ' . $cycle['total'] ); ?></td><td><?php foreach ( $cycle['price_counts'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code><br><?php endforeach; ?></td><td><?php foreach ( $cycle['discovery'] ?? array() as $key => $count ) : ?><code><?php echo esc_html( $key . ': ' . $count ); ?></code><br><?php endforeach; ?></td></tr>
						<?php endforeach; ?>
						</tbody></table></details>
					<?php endif; ?>
					<?php self::form( $plan ); ?>
				</details>
			<?php endforeach; ?>
			<details class="tcsup-card" <?php if ( ! $plans ) : ?>open<?php endif; ?>>
				<summary><?php esc_html_e( 'Add supplier schedule', 'taxocommerce-suppliers' ); ?></summary>
				<?php self::form( array() ); ?>
			</details>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tcsup_catalog_report">
				<?php wp_nonce_field( 'tcsup_catalog_report' ); ?>
				<?php submit_button( __( 'Download JSON', 'taxocommerce-suppliers' ), 'secondary', 'submit', false ); ?>
			</form>
		</section>
		<?php
	}
}
