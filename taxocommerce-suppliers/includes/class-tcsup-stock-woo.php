<?php
/**
 * Optional availability-only propagation to explicitly linked WooCommerce products.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin namespace.
final class TCSUP_Stock_Woo {
	/** Map only explicit, verified availability; backorder/preorder are not immediate stock. */
	private static function target( $status ) {
		if ( 'confirmed_available' === $status ) {
			return 'instock';
		}
		return in_array( $status, array( 'confirmed_unavailable', 'backorder', 'preorder', 'discontinued' ), true ) ? 'outofstock' : '';
	}

	/** Do not mark a multi-source product unavailable while another source is available or uncertain. */
	public static function other_sources_clear( $current, $sources ) {
		if ( ! is_array( $sources ) || ! $sources ) {
			return false;
		}
		$found = false;
		foreach ( $sources as $source ) {
			if ( (int) $source['id'] === (int) $current['id'] ) {
				$found = true;
				continue;
			}
			if ( (string) $source['pais_origen'] !== (string) $current['pais_origen']
				|| (string) ( $source['contexto_comercial'] ?? '' ) !== (string) ( $current['contexto_comercial'] ?? '' )
				|| 'outofstock' !== self::target( $source['stock_confirmed_status'] ?? '' )
				|| 'outofstock' !== ( $source['stock_estado'] ?? '' )
				|| 200 !== (int) ( $source['stock_observation_http'] ?? 0 )
				|| ( $source['stock_confirmed_status'] ?? '' ) !== ( $source['stock_observation_status'] ?? '' )
				|| ( $source['stock_availability_confirmed_at'] ?? null ) !== ( $source['stock_checked_at'] ?? null )
				|| TCSUP_Stock_Store::stale( $source['stock_availability_confirmed_at'] ?? null ) ) {
				return false;
			}
		}
		return $found;
	}

	/** Confirm the persisted observation is still the same identity and catalogue revision. */
	public static function same_observation( $row, $current, $result, $marker ) {
		if ( ! is_array( $current ) || $marker !== ( $current['stock_job_marker'] ?? '' ) || $result['meta']['observed_at'] !== ( $current['stock_checked_at'] ?? null )
			|| $result['meta']['observed_at'] !== ( $current['stock_availability_confirmed_at'] ?? null )
			|| $result['availability']['status'] !== ( $current['stock_confirmed_status'] ?? '' )
			|| $result['availability']['status'] !== ( $current['stock_observation_status'] ?? '' )
			|| 200 !== (int) ( $current['stock_observation_http'] ?? 0 )
			|| self::target( $result['availability']['status'] ) !== ( $current['stock_estado'] ?? '' )
			|| TCSUP_Stock_Store::stale( $result['meta']['observed_at'] ) ) {
			return false;
		}
		foreach ( array( 'id', 'proveedor', 'proveedor_id_externo', 'source_row_key', 'sku', 'mpn', 'pais_origen', 'url_origen', 'url_canonica', 'object_id', 'estado_seleccion', 'hash_producto', 'actualizado', 'ultima_importacion' ) as $field ) {
			if ( (string) ( $current[ $field ] ?? '' ) !== (string) ( $row[ $field ] ?? '' ) ) {
				return false;
			}
		}
		return 'aceptado' === $current['estado_seleccion'];
	}

	/** Called after the guarded intermediate write, under the stock worker lock. */
	public static function sync( $row, $result, $marker, $owner ) {
		if ( 200 !== (int) $result['meta']['http_status'] ) {
			return 'skipped_http';
		}
		if ( ! TCSUP_Stock_Adapter::confirmed( $result ) ) {
			return 'unverified';
		}
		if ( ! user_can( $owner, 'manage_woocommerce' ) || ! function_exists( 'wc_get_product' ) ) {
			return 'permission';
		}
		global $wpdb;
		$current = TCSUP_Products::row( (int) $row['id'] );
		if ( $wpdb->last_error || ! self::same_observation( $row, $current, $result, $marker ) ) {
			return 'conflict';
		}
		// On checkpoint replay, never repeat a completed WooCommerce decision.
		if ( ! empty( $current['stock_woo_result'] ) ) {
			return (string) $current['stock_woo_result'];
		}
		$id = absint( $current['object_id'] ?? 0 );
		if ( ! $id || $id !== TCSUP_Source_Safety::product_for_row( $current ) ) {
			return 'unlinked';
		}
		if ( ! user_can( $owner, 'edit_post', $id ) ) {
			return 'permission';
		}
		if ( ! empty( $current['contexto_comercial'] ) ) {
			return 'unsupported';
		}
		$product = wc_get_product( $id );
		if ( ! $product || ! $product->is_type( 'simple' ) || 'publish' !== $product->get_status( 'edit' ) ) {
			return 'unsupported';
		}
		$target = self::target( $result['availability']['status'] );
		if ( '' === $target ) {
			return 'unverified';
		}
		$sources = TCSUP_Products::sources_for_product( $id );
		if ( $wpdb->last_error || ! $sources || ! in_array( (int) $current['id'], array_map( 'intval', array_column( $sources, 'id' ) ), true ) ) {
			return 'conflict';
		}
		if ( 'outofstock' === $target && ! self::other_sources_clear( $current, $sources ) ) {
			return 'other_source';
		}
		if ( $target === $product->get_stock_status( 'edit' ) ) {
			return 'unchanged_' . $target;
		}
		// WooCommerce derives status from quantities for quantity-managed products.
		// Never destroy local quantities, backorder settings or order reservations.
		if ( $product->get_manage_stock( 'edit' ) || $product->managing_stock() ) {
			return 'managed_stock';
		}
		// A save must not overwrite stock-mode options through WooCommerce validation.
		if ( ! in_array( $product->get_stock_quantity( 'edit' ), array( null, '' ), true ) || 'no' !== $product->get_backorders( 'edit' ) || ! in_array( $product->get_low_stock_amount( 'edit' ), array( '', null ), true ) ) {
			return 'managed_stock';
		}
		// Recheck before saving in case an import or administrator changed the link.
		$latest = TCSUP_Products::row( (int) $row['id'] );
		if ( $wpdb->last_error || ! self::same_observation( $row, $latest, $result, $marker ) || $id !== TCSUP_Source_Safety::product_for_row( $latest ) ) {
			return 'conflict';
		}
		if ( 'outofstock' === $target ) {
			$latest_sources = TCSUP_Products::sources_for_product( $id );
			if ( $wpdb->last_error || ! self::other_sources_clear( $latest, $latest_sources ) ) {
				return 'other_source';
			}
		}
		try {
			$product->set_stock_status( $target );
			if ( $id !== (int) $product->save() ) {
				return 'woo_error';
			}
			$verified = wc_get_product( $id );
			return $verified && $target === $verified->get_stock_status( 'edit' ) ? 'updated_' . $target : 'woo_error';
		} catch ( Throwable $exception ) {
			return 'woo_error';
		}
	}
}
