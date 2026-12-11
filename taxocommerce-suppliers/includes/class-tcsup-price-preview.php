<?php
/**
 * Explicit price-only preview and application of supplier margins.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Existing plugin namespace.
final class TCSUP_Price_Preview {
	const MAX_ROWS = 2000;
	const BATCH = 15;

	public static function boot() {
		add_action( 'wp_ajax_tcsup_price_preview', array( __CLASS__, 'ajax' ) );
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

	private static function key() {
		return 'tcsup_price_preview_' . get_current_user_id();
	}

	private static function fail( $message ) {
		return new WP_Error( 'price_preview', $message );
	}

	private static function field( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called exclusively by the authenticated AJAX handler after nonce verification.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function start() {
		global $wpdb;
		$supplier = self::field( 'supplier' );
		$sale = self::field( 'sale_margin' );
		$regular = self::field( 'regular_margin' );
		if ( '' === $supplier || ! is_numeric( $sale ) || ! is_numeric( $regular ) || ! is_finite( (float) $sale ) || ! is_finite( (float) $regular ) || (float) $sale < -99 || (float) $regular < (float) $sale || (float) $regular > 1000 ) {
			return self::fail( __( 'Select one supplier and enter valid margins.', 'taxocommerce-suppliers' ) );
		}
		$selection = self::field( 'selection' );
		$country = strtoupper( self::field( 'country' ) );
		$search = self::field( 's' );
		$like = '%' . $wpdb->esc_like( $search ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot the current filtered identities, never product content.
		$ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT id FROM %i WHERE proveedor=%s AND (%s='' OR estado_seleccion=%s) AND (%s='' OR COALESCE(NULLIF(contexto_comercial,''),pais_origen)=%s) AND (%s='' OR nombre LIKE %s OR sku LIKE %s OR proveedor_id_externo LIKE %s) ORDER BY id ASC LIMIT %d",
			TCSUP_Schema::catalog_table(), $supplier, $selection, $selection, $country, $country, $search, $like, $like, $like, self::MAX_ROWS + 1
		) );
		if ( $wpdb->last_error || ! is_array( $ids ) || ! $ids || count( $ids ) > self::MAX_ROWS ) {
			return self::fail( __( 'No matching references, or more than 2,000 references. Narrow the filters and try again.', 'taxocommerce-suppliers' ) );
		}
		return array(
			'token' => wp_generate_uuid4(), 'supplier' => $supplier, 'ids' => array_map( 'absint', $ids ),
			'entries' => array(), 'position' => 0, 'applied' => 0, 'skipped' => 0, 'errors' => 0, 'phase' => 'preview',
			'sale' => (float) $sale, 'regular' => (float) $regular, 'including_tax' => wc_prices_include_tax(),
			'decimals' => wc_get_price_decimals(), 'currency' => get_woocommerce_currency(),
		);
	}

	/** Resolve only unambiguous linked direct-sale products; never accept inventory. */
	private static function entry( $id, $plan ) {
		global $wpdb;
		$row = TCSUP_Products::row( $id );
		$entry = array(
			'id' => $id, 'name' => (string) ( $row['nombre'] ?? '' ), 'sku' => (string) ( $row['sku'] ?? '' ),
			'cost' => (string) ( $row[ $plan['including_tax'] ? 'precio_con_iva' : 'precio_sin_iva' ] ?? '' ),
			'old_regular' => '', 'old_sale' => '', 'old_price' => '', 'regular' => '', 'sale' => '',
			'status' => 'skip', 'reason' => __( 'Not eligible for direct-sale repricing.', 'taxocommerce-suppliers' ),
		);
		if ( ! $row || $plan['supplier'] !== (string) $row['proveedor'] || ! empty( $row['contexto_comercial'] ) || ! in_array( $row['estado_seleccion'], array( 'aceptado', 'publicado', 'actualizar' ), true ) || $plan['currency'] !== strtoupper( (string) $row['moneda'] ) ) {
			return $entry;
		}
		$product_id = absint( $row['object_id'] ?? 0 );
		$product = $product_id && current_user_can( 'edit_post', $product_id ) ? wc_get_product( $product_id ) : false;
		if ( ! $product || ! $product->is_type( 'simple' ) || 'trash' === $product->get_status() || get_post_meta( $product_id, '_tcsup_commercial_context', true ) ) {
			return $entry;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not overwrite another supplier's shared product.
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE object_id=%d', TCSUP_Schema::catalog_table(), $product_id ) );
		$linked = absint( get_post_meta( $product_id, '_seo_proveedor_catalogo_id', true ) );
		$provider = (string) get_post_meta( $product_id, '_seo_proveedor', true );
		if ( $wpdb->last_error || 1 !== (int) $count || ( $linked && $linked !== $id ) || ( '' !== $provider && 0 !== strcasecmp( $provider, $plan['supplier'] ) ) ) {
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
		$entry['fingerprint'] = hash( 'sha256', wp_json_encode( array( $row['proveedor'], $row['object_id'], $row['estado_seleccion'], $row['precio_sin_iva'], $row['precio_con_iva'], $row['iva_porcentaje'], $row['moneda'], $row['contexto_comercial'], $entry['old_regular'], $entry['old_sale'], $entry['old_price'] ) ) );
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

	private static function command( $operation ) {
		if ( 'start' === $operation ) {
			$plan = self::start();
			if ( is_wp_error( $plan ) ) {
				return $plan;
			}
		} else {
			$plan = get_transient( self::key() );
			if ( ! is_array( $plan ) || ! hash_equals( $plan['token'], self::field( 'token' ) ) ) {
				return self::fail( __( 'Preview expired. Recalculate before applying prices.', 'taxocommerce-suppliers' ) );
			}
		}
		$batch = array();
		if ( 'cancel' === $operation ) {
			delete_transient( self::key() );
			return array( 'phase' => 'cancelled' );
		}
		if ( 'preview' === $operation && 'preview' === $plan['phase'] ) {
			foreach ( array_slice( $plan['ids'], $plan['position'], self::BATCH ) as $id ) {
				$entry = self::entry( $id, $plan );
				$batch[] = $entry;
				if ( 'ready' === $entry['status'] ) {
					$plan['entries'][] = $entry;
				}
				++$plan['position'];
			}
			if ( $plan['position'] >= count( $plan['ids'] ) ) {
				$plan['phase'] = 'confirm';
			}
		} elseif ( 'confirm' === $operation && 'confirm' === $plan['phase'] ) {
			$plan['phase'] = 'apply';
			$plan['position'] = 0;
		} elseif ( 'apply' === $operation && 'apply' === $plan['phase'] ) {
			if ( $plan['including_tax'] !== wc_prices_include_tax() || $plan['decimals'] !== wc_get_price_decimals() || $plan['currency'] !== get_woocommerce_currency() ) {
				return self::fail( __( 'Store price settings changed. Recalculate before applying prices.', 'taxocommerce-suppliers' ) );
			}
			foreach ( array_slice( $plan['entries'], $plan['position'], self::BATCH ) as $entry ) {
				$result = self::apply_entry( $entry, $plan );
				++$plan[ $result ];
				$batch[] = array( 'id' => $entry['id'], 'status' => $result );
				++$plan['position'];
			}
			if ( $plan['position'] >= count( $plan['entries'] ) ) {
				$plan['phase'] = 'done';
			}
		} elseif ( 'start' !== $operation ) {
			return self::fail( __( 'Invalid operation', 'taxocommerce-suppliers' ) );
		}
		if ( ! set_transient( self::key(), $plan, HOUR_IN_SECONDS ) && get_transient( self::key() ) !== $plan ) {
			return self::fail( __( 'Server request failed.', 'taxocommerce-suppliers' ) );
		}
		return array(
			'token' => $plan['token'], 'phase' => $plan['phase'], 'position' => $plan['position'],
			'total' => in_array( $plan['phase'], array( 'preview', 'confirm' ), true ) ? count( $plan['ids'] ) : count( $plan['entries'] ),
			'ready' => count( $plan['entries'] ), 'applied' => $plan['applied'], 'skipped' => $plan['skipped'], 'errors' => $plan['errors'],
			'rows' => $batch, 'including_tax' => $plan['including_tax'], 'supplier' => $plan['supplier'], 'sale_margin' => $plan['sale'], 'regular_margin' => $plan['regular'],
		);
	}

	public static function ajax() {
		if ( ! ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) || ! current_user_can( 'edit_products' ) || ! class_exists( 'WooCommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage supplier products.', 'taxocommerce-suppliers' ) ), 403 );
		}
		check_ajax_referer( 'tcsup_price_preview' );
		global $wpdb;
		$lock = 'tcsup_price_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Serialize price preview requests and batch writes on this site.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Another price request is active. Try again.', 'taxocommerce-suppliers' ) ), 409 );
		}
		try {
			$result = self::command( self::field( 'operation' ) );
		} catch ( Throwable $exception ) {
			$result = self::fail( __( 'Server request failed.', 'taxocommerce-suppliers' ) );
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the session lock before sending JSON.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}
		wp_send_json_success( $result );
	}
}
