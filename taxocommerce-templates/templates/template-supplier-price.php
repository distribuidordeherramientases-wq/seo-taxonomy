<?php
/**
 * Read an external product's supplier price without altering WooCommerce prices.
 *
 * The catalogue is optional: this template also works when Suppliers is absent.
 * Never infer a supplier's price by reversing an unknown merchant margin.
 *
 * @package TaxoCommerceTemplates
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'taxocommerce_templates_supplier_price' ) ) {
	/**
	 * @return array|null Null for unrelated external products; otherwise price
	 *                    (float|null) and its three-letter supplier currency.
	 */
	function taxocommerce_templates_supplier_price( $product ) {
		if ( ! $product instanceof WC_Product || ! $product->is_type( 'external' ) ) {
			return null;
		}

		static $results = array();
		static $table_found = array();
		$id = absint( $product->get_id() );
		if ( ! $id ) {
			return null;
		}
		if ( array_key_exists( $id, $results ) ) {
			return $results[ $id ];
		}

		$linked_id = absint( get_post_meta( $id, '_seo_proveedor_catalogo_id', true ) );
		$provider = trim( (string) get_post_meta( $id, '_seo_proveedor', true ) );
		$market = strtoupper( trim( (string) get_post_meta( $id, '_seo_pais_origen', true ) ) );
		$url_host = taxocommerce_templates_supplier_price_host( $product->get_product_url() );
		$sku = (string) $product->get_sku();
		$is_supplier_product = $linked_id > 0 || '' !== $provider
			|| 1 === preg_match( '/^vevor-[a-z]{2}-(?:row-|p_)/i', $sku )
			|| 1 === preg_match( '/^vevor\.(?:es|fr|de|nl|com)$/D', $url_host );

		$rows = array();
		global $wpdb;
		if ( isset( $wpdb ) && class_exists( 'TCT_DB', false ) ) {
			$table = $wpdb->prefix . 'seo_proveedores_productos';
			if ( ! array_key_exists( $table, $table_found ) ) {
				$found = TCT_DB::get_var(
					$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) )
				);
				$table_found[ $table ] = $table === $found;
			}
			if ( $table_found[ $table ] ) {
				// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders -- %i binds the existing optional supplier table.
				$rows = TCT_DB::get_results(
					$wpdb->prepare(
						'SELECT id, proveedor, pais_origen, precio_con_iva, moneda, url_origen, url_canonica FROM %i WHERE object_id = %d ORDER BY id DESC LIMIT 12',
						$table,
						$id
					),
					ARRAY_A
				);
				if ( ! is_array( $rows ) ) {
					$rows = array();
				}
			}
		}
		$is_supplier_product = $is_supplier_product || ! empty( $rows );
		$matches = array();
		foreach ( $rows as $row ) {
			if ( '' !== $provider && 0 !== strcasecmp( $provider, (string) ( $row['proveedor'] ?? '' ) ) ) {
				continue;
			}
			if ( '' !== $market && $market !== strtoupper( (string) ( $row['pais_origen'] ?? '' ) ) ) {
				continue;
			}
			$row_hosts = array_filter(
				array(
					taxocommerce_templates_supplier_price_host( $row['url_origen'] ?? '' ),
					taxocommerce_templates_supplier_price_host( $row['url_canonica'] ?? '' ),
				)
			);
			if ( '' !== $url_host && $row_hosts && ! in_array( $url_host, $row_hosts, true ) ) {
				continue;
			}
			$matches[] = $row;
		}

		$selected = null;
		if ( $linked_id ) {
			foreach ( $matches as $row ) {
				if ( $linked_id === absint( $row['id'] ?? 0 ) ) {
					$selected = $row;
					break;
				}
			}
		}
		if ( null === $selected && 1 === count( $matches ) ) {
			$selected = $matches[0];
		}

		$price = null;
		$currency = '';
		if ( null !== $selected ) {
			$price = $selected['precio_con_iva'] ?? null;
			$currency = strtoupper( trim( (string) ( $selected['moneda'] ?? '' ) ) );
		} elseif ( ! $rows && $is_supplier_product ) {
			// A saved supplier snapshot is safe only when no catalogue row exists.
			$price = get_post_meta( $id, '_seo_proveedor_precio_con_iva', true );
			$currency = strtoupper( trim( (string) get_post_meta( $id, '_seo_proveedor_moneda', true ) ) );
		}
		// If linked rows are ambiguous, never substitute a marked-up WooCommerce price.
		if ( ! $is_supplier_product ) {
			$results[ $id ] = null;
			return null;
		}
		if ( ! is_numeric( $price ) || ! is_finite( (float) $price ) || (float) $price <= 0 ) {
			$results[ $id ] = array( 'price' => null, 'currency' => '' );
			return $results[ $id ];
		}
		if ( ! preg_match( '/^[A-Z]{3}$/D', $currency ) ) {
			$results[ $id ] = array( 'price' => null, 'currency' => '' );
			return $results[ $id ];
		}
		$results[ $id ] = array( 'price' => (float) $price, 'currency' => $currency );
		return $results[ $id ];
	}
}

if ( ! function_exists( 'taxocommerce_templates_supplier_price_host' ) ) {
	/** Compare hosts rather than variable affiliate query parameters. */
	function taxocommerce_templates_supplier_price_host( $url ) {
		$host = wp_parse_url( trim( (string) $url ), PHP_URL_HOST );
		return is_string( $host ) ? preg_replace( '/^www\./', '', strtolower( $host ) ) : '';
	}
}
