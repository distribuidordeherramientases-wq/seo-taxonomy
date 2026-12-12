<?php
/**
 * Persistent, explicitly confirmed selling-price updates.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/class-tcsup-acceptance-load.php';

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established TCSUP_ plugin namespace.
final class TCSUP_Price_Preview {
	const MAX_ROWS = 100000;
	const CHUNK = 100;
	const OPTION = 'tcsup_price_update_job';
	const IDS = 'tcsup_price_update_ids';
	const HISTORY = 'tcsup_price_update_history';
	const HOOK = 'tcsup_price_update_tick';
	const GROUP = 'taxocommerce-suppliers-prices';
	const WATCHDOG = 'tcsup_price_update_watchdog';
	const INTERVAL = 'tcsup_price_two_minutes';

	public static function boot() {
		add_action( 'wp_ajax_tcsup_price_preview', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_tcsup_price_update_report', array( __CLASS__, 'download' ) );
		add_action( self::HOOK, array( __CLASS__, 'tick' ), 10, 2 );
		add_action( self::WATCHDOG, array( __CLASS__, 'watchdog' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'interval' ) );
	}

	public static function margins( $sale, $regular ) {
		$sale = max( -99, min( 1000, (float) $sale ) );
		return array( $sale, max( $sale, min( 1000, (float) $regular ) ) );
	}

	/** Use the store's price-entry tax basis, without changing supplier costs. */
	public static function calculate( $row, $sale, $regular, $including_tax, $decimals ) {
		$key = $including_tax ? 'precio_con_iva' : 'precio_sin_iva';
		$base = $row[ $key ] ?? null;
		if ( ! is_numeric( $base ) || ! is_finite( (float) $base ) || (float) $base <= 0 ) {
			return array();
		}
		list( $sale, $regular ) = self::margins( $sale, $regular );
		$offer = round( (float) $base * ( 1 + $sale / 100 ), $decimals );
		$normal = round( (float) $base * ( 1 + $regular / 100 ), $decimals );
		if ( $offer <= 0 || $normal <= 0 ) {
			return array();
		}
		return array( 'regular' => wc_format_decimal( $normal, $decimals ), 'sale' => $offer < $normal ? wc_format_decimal( $offer, $decimals ) : '' );
	}


	private static function allowed() {
		return ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) && current_user_can( 'edit_products' ) && class_exists( 'WooCommerce' );
	}

	private static function fail( $message ) {
		return new WP_Error( 'price_preview', $message );
	}

	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called exclusively after authenticated AJAX or admin report nonce verification.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function lock_name() {
		global $wpdb;
		return 'tcsup_price_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
	}

	private static function locked( $callback ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-local advisory lock, shared by every price request and worker.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ) ) {
			return self::fail( __( 'Another price request is active. Try again.', 'taxocommerce-suppliers' ) );
		}
		try {
			foreach ( array( self::OPTION, self::IDS, self::HISTORY, 'notoptions' ) as $key ) {
				wp_cache_delete( $key, 'options' );
			}
			return $callback();
		} catch ( Throwable $exception ) {
			return self::fail( __( 'Server request failed.', 'taxocommerce-suppliers' ) );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release this connection's lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
		}
	}

	private static function persist( $key, $value ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Never checkpoint after losing the session lock.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)=CONNECTION_ID()', self::lock_name() ) ) || ( ! update_option( $key, $value, false ) && get_option( $key ) !== $value ) ) {
			throw new RuntimeException( 'Price update checkpoint failed.' );
		}
	}

	private static function save( $plan ) {
		$plan['updated'] = time();
		self::persist( self::OPTION, $plan );
		return $plan;
	}

	private static function state() {
		$plan = get_option( self::OPTION, array() );
		return is_array( $plan ) && isset( $plan['token'], $plan['owner'], $plan['phase'] ) ? $plan : array();
	}

	private static function chunk_key( $token, $index ) {
		return 'tcsup_price_rows_' . $token . '_' . (int) $index;
	}

	private static function chunk( $plan, $position ) {
		$key = self::chunk_key( $plan['token'], intdiv( $position, self::CHUNK ) );
		$rows = get_option( $key, array() );
		return is_array( $rows ) ? $rows : array();
	}

	private static function record( $plan, $position, $entry ) {
		$key = self::chunk_key( $plan['token'], intdiv( $position, self::CHUNK ) );
		$rows = self::chunk( $plan, $position );
		$rows[ $position % self::CHUNK ] = $entry;
		self::persist( $key, $rows );
	}

	private static function forget_report( $plan ) {
		for ( $i = 0; $i * self::CHUNK <= (int) $plan['previewed']; ++$i ) {
			delete_option( self::chunk_key( $plan['token'], $i ) );
		}
	}

	private static function history() {
		$history = get_option( self::HISTORY, array() );
		return is_array( $history ) ? $history : array();
	}

	private static function terminal( $plan ) {
		return in_array( $plan['phase'] ?? '', array( 'done', 'stopped' ), true );
	}

	private static function suppliers() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The AJAX handler has checked the price nonce; decode only a bounded string and sanitize each member below.
		$raw = isset( $_POST['suppliers'] ) && is_string( $_POST['suppliers'] ) ? wp_unslash( $_POST['suppliers'] ) : '';
		if ( strlen( $raw ) > 65536 ) {
			return array();
		}
		$values = '' === $raw ? array( self::field( 'supplier' ) ) : json_decode( $raw, true );
		if ( ! is_array( $values ) || count( $values ) > 200 ) {
			return array();
		}
		$suppliers = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || strlen( $value ) > 255 || '' === sanitize_text_field( $value ) ) {
				return array();
			}
			$suppliers[] = sanitize_text_field( $value );
		}
		return array_values( array_unique( $suppliers ) );
	}

	private static function start( $old ) {
		global $wpdb;
		if ( $old && ! self::terminal( $old ) ) {
			return self::fail( __( 'A price update is already active. Stop or complete it first.', 'taxocommerce-suppliers' ) );
		}
		$suppliers = self::suppliers();
		$sale = self::field( 'sale_margin' );
		$regular = self::field( 'regular_margin' );
		if ( ! $suppliers || ! is_numeric( $sale ) || ! is_numeric( $regular ) || ! is_finite( (float) $sale ) || ! is_finite( (float) $regular ) || (float) $sale < -99 || (float) $regular < (float) $sale || (float) $regular > 1000 ) {
			return self::fail( __( 'Select one or more suppliers and enter valid margins.', 'taxocommerce-suppliers' ) );
		}
		$selection = self::field( 'selection' );
		$country = strtoupper( self::field( 'country' ) );
		$search = self::field( 's' );
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		$ids = array();
		foreach ( $suppliers as $supplier ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot only filtered identities, never product contents.
			$matches = $wpdb->get_col( $wpdb->prepare(
				"SELECT id FROM %i WHERE proveedor=%s AND (%s='' OR estado_seleccion=%s) AND (%s='' OR COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s) AND (%s='' OR nombre LIKE %s OR sku LIKE %s OR proveedor_id_externo LIKE %s) ORDER BY id ASC LIMIT %d",
				TCSUP_Schema::catalog_table(), $supplier, $selection, $selection, $country, $country, $search, $like, $like, $like, self::MAX_ROWS - count( $ids ) + 1
			) );
			if ( $wpdb->last_error || ! is_array( $matches ) ) {
				return self::fail( __( 'Server request failed.', 'taxocommerce-suppliers' ) );
			}
			$ids = array_merge( $ids, array_map( 'absint', $matches ) );
			if ( count( $ids ) > self::MAX_ROWS ) {
				return self::fail( __( 'More than 100,000 references. Narrow the filters and try again.', 'taxocommerce-suppliers' ) );
			}
		}
		$ids = array_values( array_unique( $ids ) );
		sort( $ids, SORT_NUMERIC );
		if ( ! $ids ) {
			return self::fail( __( 'No supplier rows match the current filters.', 'taxocommerce-suppliers' ) );
		}
		$token = bin2hex( random_bytes( 16 ) );
		$plan = array(
			'token' => $token, 'owner' => get_current_user_id(), 'suppliers' => $suppliers,
			'filters' => array( 'selection' => $selection, 'country' => $country, 's' => $search ),
			'created' => time(), 'phase' => 'preview', 'paused' => false, 'total' => count( $ids ),
			'position' => 0, 'previewed' => 0, 'ready' => 0, 'unchanged' => 0, 'excluded' => 0,
			'applied' => 0, 'skipped' => 0, 'errors' => 0, 'inflight' => null,
			'sale' => (float) $sale, 'regular' => (float) $regular, 'including_tax' => wc_prices_include_tax(),
			'decimals' => wc_get_price_decimals(), 'currency' => get_woocommerce_currency(),
			'level' => max( 1, min( 5, (int) ( self::field( 'speed' ) ?: 2 ) ) ),
			'load' => array(), 'generation' => 0, 'due' => 0, 'message' => '', 'empty_batches' => 0,
		);
		if ( $old ) {
			$history = self::history();
			$summary = self::summary( $old );
			$history[ $old['token'] ] = $summary;
			self::persist( self::HISTORY, array_slice( $history, -20, null, true ) );
		}
		self::persist( self::IDS, array( 'token' => $token, 'ids' => $ids ) );
		$plan = self::save( $plan );
		if ( $old ) {
			self::forget_report( $old );
		}
		return self::arm( $plan );
	}

	/** Resolve only unambiguous linked direct-sale products; never accept inventory. */
	private static function entry( $id, $plan ) {
		global $wpdb;
		$row = TCSUP_Products::row( $id );
		$entry = array(
			'id' => $id, 'supplier' => (string) ( $row['proveedor'] ?? '' ), 'name' => (string) ( $row['nombre'] ?? '' ), 'sku' => (string) ( $row['sku'] ?? '' ),
			'cost' => (string) ( $row[ $plan['including_tax'] ? 'precio_con_iva' : 'precio_sin_iva' ] ?? '' ),
			'old_regular' => '', 'old_sale' => '', 'old_price' => '', 'regular' => '', 'sale' => '',
			'status' => 'skip', 'reason' => __( 'Not eligible for direct-sale repricing.', 'taxocommerce-suppliers' ),
		);
		if ( ! $row || ! in_array( (string) $row['proveedor'], $plan['suppliers'], true ) ) {
			return $entry;
		}
		if ( ! empty( $row['contexto_comercial'] ) ) {
			$entry['reason'] = __( 'Affiliate or external product; selling price unchanged.', 'taxocommerce-suppliers' );
			return $entry;
		}
		if ( ! in_array( $row['estado_seleccion'], array( 'aceptado', 'publicado', 'actualizar' ), true ) || ( '' !== $plan['filters']['selection'] && $plan['filters']['selection'] !== $row['estado_seleccion'] ) || ( '' !== $plan['filters']['country'] && $plan['filters']['country'] !== strtoupper( (string) ( $row['pais_origen'] ?? '' ) ) ) ) {
			$entry['reason'] = __( 'Supplier reference is not eligible under the applied filters.', 'taxocommerce-suppliers' );
			return $entry;
		}
		if ( $plan['currency'] !== strtoupper( (string) $row['moneda'] ) ) {
			$entry['reason'] = __( 'Supplier and store currencies do not match.', 'taxocommerce-suppliers' );
			return $entry;
		}
		$product_id = absint( $row['object_id'] ?? 0 );
		if ( ! $product_id ) {
			$entry['reason'] = __( 'No linked WooCommerce product.', 'taxocommerce-suppliers' );
			return $entry;
		}
		$product = $product_id && current_user_can( 'edit_post', $product_id ) ? wc_get_product( $product_id ) : false;
		$entry['product_id'] = $product_id;
		if ( ! $product || 'trash' === $product->get_status() ) {
			$entry['reason'] = __( 'No linked WooCommerce product.', 'taxocommerce-suppliers' );
			return $entry;
		}
		if ( $product->is_type( 'external' ) || get_post_meta( $product_id, '_tcsup_commercial_context', true ) ) {
			$entry['reason'] = __( 'Affiliate or external product; selling price unchanged.', 'taxocommerce-suppliers' );
			return $entry;
		}
		if ( ! $product->is_type( 'simple' ) ) {
			return $entry;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not overwrite another supplier's shared product.
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id=%d', TCSUP_Schema::catalog_table(), $product_id ) );
		$linked = absint( get_post_meta( $product_id, '_seo_proveedor_catalogo_id', true ) );
		$provider = (string) get_post_meta( $product_id, '_seo_proveedor', true );
		if ( $wpdb->last_error || 1 !== (int) $count || ( $linked && $linked !== $id ) || ( '' !== $provider && 0 !== strcasecmp( $provider, (string) $row['proveedor'] ) ) ) {
			$entry['reason'] = __( 'Ambiguous supplier link.', 'taxocommerce-suppliers' );
			return $entry;
		}
		$entry['old_regular'] = (string) $product->get_regular_price( 'edit' );
		$entry['old_sale'] = (string) $product->get_sale_price( 'edit' );
		$entry['old_price'] = (string) $product->get_price( 'edit' );
		if ( $product->get_date_on_sale_from( 'edit' ) || $product->get_date_on_sale_to( 'edit' ) ) {
			$entry['reason'] = __( 'Scheduled sale; review manually.', 'taxocommerce-suppliers' );
			return $entry;
		}
		$prices = self::calculate( $row, $plan['sale'], $plan['regular'], $plan['including_tax'], $plan['decimals'] );
		if ( ! $prices ) {
			$entry['reason'] = __( 'Missing or invalid supplier cost.', 'taxocommerce-suppliers' );
			return $entry;
		}
		$entry = array_merge( $entry, $prices );
		$entry['product_id'] = $product_id;
		$entry['fingerprint'] = hash( 'sha256', wp_json_encode( array( $row['proveedor'], $row['object_id'], $row['estado_seleccion'], $row['precio_sin_iva'], $row['precio_con_iva'], $row['iva_porcentaje'], $row['moneda'], $row['contexto_comercial'], $row['pais_origen'] ?? '', $row['sku'] ?? '', $row['nombre'] ?? '', $row['proveedor_id_externo'] ?? '', $row['source_row_key'] ?? '', $entry['old_regular'], $entry['old_sale'], $entry['old_price'] ) ) );
		$expected_price = '' !== $entry['sale'] ? $entry['sale'] : $entry['regular'];
		$entry['status'] = (float) $entry['old_regular'] === (float) $entry['regular'] && (float) $entry['old_price'] === (float) $expected_price && ( '' === $entry['old_sale'] ? '' === $entry['sale'] : '' !== $entry['sale'] && (float) $entry['old_sale'] === (float) $entry['sale'] ) ? 'unchanged' : 'ready';
		$entry['reason'] = '';
		return $entry;
	}

	private static function apply_entry( $entry, $plan ) {
		$fresh = self::entry( $entry['id'], $plan );
		if ( 'ready' !== $fresh['status'] || ! hash_equals( $entry['fingerprint'], $fresh['fingerprint'] ) ) {
			return 'skipped';
		}
		$product = wc_get_product( $fresh['product_id'] );
		if ( ! $product || ! TCSUP_Price_History::capture( $entry['id'], 'baseline', $product ) ) {
			return 'errors';
		}
		try {
			$product->set_regular_price( $entry['regular'] );
			$product->set_sale_price( $entry['sale'] );
			$product->set_price( '' !== $entry['sale'] ? $entry['sale'] : $entry['regular'] );
			if ( ! $product->save() ) {
				return 'errors';
			}
			return TCSUP_Price_History::capture( $entry['id'], 'margin_recalculation', $product ) ? 'applied' : 'errors';
		} catch ( Throwable $exception ) {
			return 'errors';
		}
	}


	public static function interval( $schedules ) {
		$schedules[ self::INTERVAL ] = array( 'interval' => 120, 'display' => __( 'Price update scheduler recovery', 'taxocommerce-suppliers' ) );
		return $schedules;
	}

	private static function ensure_watchdog() {
		$wp = (bool) wp_next_scheduled( self::WATCHDOG ) || true === wp_schedule_event( time() + 120, self::INTERVAL, self::WATCHDOG );
		$as = false;
		if ( function_exists( 'as_schedule_recurring_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			$as = (bool) as_has_scheduled_action( self::WATCHDOG, array(), self::GROUP ) || (bool) as_schedule_recurring_action( time() + 120, 120, self::WATCHDOG, array(), self::GROUP, true );
		}
		return $wp || $as;
	}

	private static function unschedule() {
		wp_unschedule_hook( self::HOOK );
		wp_clear_scheduled_hook( self::WATCHDOG );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
			as_unschedule_all_actions( self::WATCHDOG, array(), self::GROUP );
		}
	}

	public static function watchdog() {
		$plan = self::state();
		if ( ! self::active( $plan ) ) {
			self::locked( static function () {
				if ( ! self::active( self::state() ) ) {
					self::unschedule();
				}
			} );
			return;
		}
		if ( time() >= max( $plan['updated'], $plan['due'] ) + 120 ) {
			self::tick( $plan['token'], $plan['generation'] );
		}
	}

	private static function schedule( $plan ) {
		$args = array( $plan['token'], (int) $plan['generation'] );
		$due = max( time() + 1, (int) $plan['due'] );
		if ( function_exists( 'as_schedule_single_action' ) && as_schedule_single_action( $due, self::HOOK, $args, self::GROUP, true ) ) {
			return true;
		}
		return (bool) wp_next_scheduled( self::HOOK, $args ) || true === wp_schedule_single_event( $due, self::HOOK, $args );
	}

	private static function arm( $plan, $delay = 0 ) {
		++$plan['generation'];
		$plan['due'] = time() + max( 0, (int) $delay );
		$plan['message'] = '';
		$plan = self::save( $plan );
		$watchdog = self::ensure_watchdog();
		if ( ! self::schedule( $plan ) ) {
			$plan['paused'] = ! $watchdog;
			$plan['message'] = $watchdog ? __( 'The background scheduler is delayed. Check scheduled tasks.', 'taxocommerce-suppliers' ) : __( 'The background scheduler is unavailable.', 'taxocommerce-suppliers' );
			$plan = self::save( $plan );
		}
		return $plan;
	}

	private static function active( $plan ) {
		return in_array( $plan['phase'] ?? '', array( 'preview', 'apply' ), true ) && empty( $plan['paused'] );
	}

	private static function interrupted( $plan ) {
		if ( null === $plan['inflight'] ) {
			return $plan;
		}
		$position = (int) $plan['inflight'];
		$rows = self::chunk( $plan, $position );
		$entry = $rows[ $position % self::CHUNK ] ?? array();
		// A persisted completed row is trustworthy; an uncertain write must never be replayed.
		if ( ! in_array( $entry['result'] ?? '', array( 'applied', 'skipped', 'errors' ), true ) ) {
			$entry['result'] = 'errors';
			$entry['reason'] = __( 'Interrupted price write; review actual WooCommerce prices.', 'taxocommerce-suppliers' );
			self::record( $plan, $position, $entry );
		}
		++$plan[ $entry['result'] ];
		$plan['position'] = $position + 1;
		$plan['inflight'] = null;
		return self::save( $plan );
	}

	private static function step( $plan ) {
		if ( null !== $plan['inflight'] ) {
			$plan['paused'] = true;
			$plan['message'] = __( 'Interrupted price write; review actual WooCommerce prices.', 'taxocommerce-suppliers' );
			return self::save( $plan );
		}
		if ( $plan['including_tax'] !== wc_prices_include_tax() || $plan['decimals'] !== wc_get_price_decimals() || $plan['currency'] !== get_woocommerce_currency() ) {
			$plan['paused'] = true;
			$plan['message'] = __( 'Store price settings changed. Recalculate before applying prices.', 'taxocommerce-suppliers' );
			return self::save( $plan );
		}
		$snapshot = get_option( self::IDS, array() );
		if ( ( $snapshot['token'] ?? '' ) !== $plan['token'] || count( $snapshot['ids'] ?? array() ) !== $plan['total'] ) {
			$plan['paused'] = true;
			$plan['message'] = __( 'The price update is unavailable or has changed.', 'taxocommerce-suppliers' );
			return self::save( $plan );
		}
		$window = TCSUP_Acceptance_Load::begin( $plan['level'], $plan['load'] );
		$processed = 0;
		$initial_errors = $plan['errors'];
		$preview_key = '';
		$preview_rows = array();
		while ( $plan['position'] < $plan['total'] && TCSUP_Acceptance_Load::can_continue( $window, $processed ) ) {
			$position = $plan['position'];
			if ( 'preview' === $plan['phase'] ) {
				$key = self::chunk_key( $plan['token'], intdiv( $position, self::CHUNK ) );
				if ( $key !== $preview_key ) {
					if ( '' !== $preview_key ) {
						self::persist( $preview_key, $preview_rows );
						$plan = self::save( $plan );
					}
					$preview_key = $key;
					$preview_rows = self::chunk( $plan, $position );
				}
				$entry = self::entry( $snapshot['ids'][ $position ], $plan );
				$preview_rows[ $position % self::CHUNK ] = $entry;
				++$plan[ 'skip' === $entry['status'] ? 'excluded' : $entry['status'] ];
				++$plan['previewed'];
			} else {
				$rows = self::chunk( $plan, $position );
				$entry = $rows[ $position % self::CHUNK ] ?? array();
				if ( (int) ( $entry['id'] ?? 0 ) !== (int) $snapshot['ids'][ $position ] ) {
					$plan['paused'] = true;
					$plan['message'] = __( 'The price update is unavailable or has changed.', 'taxocommerce-suppliers' );
					return self::save( $plan );
				}
				if ( 'ready' === $entry['status'] ) {
					$plan['inflight'] = $position;
					$plan = self::save( $plan );
					$result = self::apply_entry( $entry, $plan );
					$entry['result'] = $result;
					self::record( $plan, $position, $entry );
					++$plan[ $result ];
					$plan['inflight'] = null;
					++$plan['position'];
					++$processed;
					$plan = self::save( $plan );
					continue;
				}
			}
			++$plan['position'];
			++$processed;
		}
		if ( '' !== $preview_key ) {
			self::persist( $preview_key, $preview_rows );
		}
		$plan['load'] = TCSUP_Acceptance_Load::finish( $window, $processed, $plan['errors'] - $initial_errors );
		$plan['empty_batches'] = $processed ? 0 : $plan['empty_batches'] + 1;
		if ( $plan['position'] >= $plan['total'] ) {
			$plan['phase'] = 'preview' === $plan['phase'] && $plan['ready'] > 0 ? 'confirm' : 'done';
			$plan['message'] = '';
		} elseif ( $plan['empty_batches'] >= 5 ) {
			$plan['paused'] = true;
			$plan['message'] = __( 'Paused due to memory pressure.', 'taxocommerce-suppliers' );
		}
		return self::save( $plan );
	}

	public static function tick( $token, $generation ) {
		self::locked( static function () use ( $token, $generation ) {
			$plan = self::state();
			if ( ! self::active( $plan ) || $plan['token'] !== $token || (int) $plan['generation'] !== (int) $generation || $plan['due'] > time() ) {
				return;
			}
			$previous = get_current_user_id();
			wp_set_current_user( (int) $plan['owner'] );
			try {
				if ( get_current_user_id() !== (int) $plan['owner'] || ! self::allowed() ) {
					$plan['paused'] = true;
					$plan['message'] = __( 'You do not have permission to manage supplier products.', 'taxocommerce-suppliers' );
					self::save( $plan );
					self::unschedule();
					return;
				}
				$plan = self::step( $plan );
				if ( self::active( $plan ) ) {
					self::arm( $plan, $plan['load']['delay'] ?? 0 );
				} else {
					self::unschedule();
				}
			} finally {
				wp_set_current_user( $previous );
			}
		} );
	}

	public static function deactivate() {
		self::locked( static function () {
			$plan = self::state();
			if ( self::active( $plan ) ) {
				$plan['paused'] = true;
				self::save( $plan );
			}
			self::unschedule();
		} );
	}

	private static function summary( $plan ) {
		$keys = array( 'owner', 'suppliers', 'filters', 'created', 'updated', 'phase', 'paused', 'total', 'position', 'previewed', 'ready', 'unchanged', 'excluded', 'applied', 'skipped', 'errors', 'sale', 'regular', 'including_tax', 'currency', 'level', 'message' );
		return array_intersect_key( $plan, array_fill_keys( $keys, true ) );
	}

	private static function view( $plan ) {
		$history = array_values( array_reverse( array_filter( self::history(), static function ( $summary ) {
			return (int) $summary['owner'] === get_current_user_id();
		} ) ) );
		if ( ! $plan || (int) $plan['owner'] !== get_current_user_id() ) {
			return array( 'phase' => $plan && ! self::terminal( $plan ) ? 'busy' : 'idle', 'history' => $history );
		}
		$position = min( $plan['previewed'], $plan['position'] );
		$rows = $position > 0 ? array_slice( array_slice( self::chunk( $plan, $position - 1 ), 0, ( ( $position - 1 ) % self::CHUNK ) + 1 ), -20 ) : array();
		foreach ( $rows as &$row ) {
			unset( $row['fingerprint'] );
		}
		unset( $row );
		return array_merge( self::summary( $plan ), array(
			'token' => $plan['token'], 'rows' => $rows, 'history' => $history,
			'delayed' => self::active( $plan ) && time() > max( $plan['updated'], $plan['due'] ) + 120,
			'report' => $plan['previewed'] > 0 && in_array( $plan['phase'], array( 'confirm', 'done', 'stopped' ), true ),
		) );
	}

	private static function command( $operation ) {
		$plan = self::state();
		if ( 'status' === $operation ) {
			return self::view( $plan );
		}
		if ( 'start' === $operation ) {
			$plan = self::start( $plan );
			return is_wp_error( $plan ) ? $plan : self::view( $plan );
		}
		if ( ! $plan || (int) $plan['owner'] !== get_current_user_id() || ! hash_equals( $plan['token'], self::field( 'token' ) ) || self::terminal( $plan ) ) {
			return self::fail( __( 'The price update is unavailable or has changed.', 'taxocommerce-suppliers' ) );
		}
		if ( 'confirm' === $operation && 'confirm' === $plan['phase'] && $plan['ready'] > 0 ) {
			$plan['phase'] = 'apply';
			$plan['position'] = 0;
			$plan['load'] = array();
			$plan['empty_batches'] = 0;
			$plan = self::arm( $plan );
		} elseif ( 'pause' === $operation && self::active( $plan ) ) {
			$plan['paused'] = true;
			$plan = self::save( $plan );
			self::unschedule();
		} elseif ( 'resume' === $operation && in_array( $plan['phase'], array( 'preview', 'apply' ), true ) ) {
			$plan = self::interrupted( $plan );
			$plan['paused'] = false;
			$plan['empty_batches'] = 0;
			$plan = self::arm( $plan );
		} elseif ( 'speed' === $operation ) {
			$plan['level'] = max( 1, min( 5, (int) self::field( 'speed' ) ) );
			$plan['load'] = array();
			$plan = self::save( $plan );
		} elseif ( 'cancel' === $operation ) {
			$plan = self::interrupted( $plan );
			$plan['phase'] = 'stopped';
			$plan['paused'] = false;
			$plan = self::save( $plan );
			self::unschedule();
		} else {
			return self::fail( __( 'Invalid operation', 'taxocommerce-suppliers' ) );
		}
		return self::view( $plan );
	}

	public static function ajax() {
		if ( ! self::allowed() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage supplier products.', 'taxocommerce-suppliers' ) ), 403 );
		}
		check_ajax_referer( 'tcsup_price_preview' );
		$result = self::locked( static function () {
			return self::command( self::field( 'operation' ) );
		} );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}

	public static function download() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'Access denied.', 'taxocommerce-suppliers' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'tcsup_price_update_report' );
		$token = self::field( 'token' );
		$result = self::locked( static function () use ( $token ) {
			$plan = self::state();
			if ( ! $plan || (int) $plan['owner'] !== get_current_user_id() || ! hash_equals( $plan['token'], $token ) || ! in_array( $plan['phase'], array( 'confirm', 'done', 'stopped' ), true ) ) {
				return false;
			}
			$headers = array( 'id', 'product_id', 'supplier', 'sku', 'name', 'cost', 'old_regular', 'old_sale', 'old_price', 'regular', 'sale', 'status', 'result', 'reason', 'sale_margin', 'regular_margin', 'currency', 'including_tax' );
			$handle = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Authenticated CSV response stream.
			if ( ! $handle ) {
				return false;
			}
			nocache_headers();
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="taxocommerce-price-update-' . gmdate( 'Y-m-d', $plan['created'] ) . '.csv"' );
			fputcsv( $handle, $headers, ',', '"', '' );
			for ( $i = 0; $i < $plan['previewed']; $i += self::CHUNK ) {
				foreach ( self::chunk( $plan, $i ) as $index => $entry ) {
					if ( $i + $index >= $plan['previewed'] ) {
						break;
					}
					$entry['sale_margin'] = $plan['sale'];
					$entry['regular_margin'] = $plan['regular'];
					$entry['currency'] = $plan['currency'];
					$entry['including_tax'] = $plan['including_tax'] ? '1' : '0';
					$line = array();
					foreach ( $headers as $key ) {
						$line[] = TCSUP_Inventory_Export::csv_cell( $entry[ $key ] ?? '' );
					}
					fputcsv( $handle, $line, ',', '"', '' );
				}
				wp_cache_delete( self::chunk_key( $plan['token'], intdiv( $i, self::CHUNK ) ), 'options' );
			}
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- End authenticated CSV response.
			return true;
		} );
		if ( true !== $result ) {
			wp_die( esc_html__( 'Server request failed.', 'taxocommerce-suppliers' ), '', array( 'response' => 400 ) );
		}
		exit;
	}
}
