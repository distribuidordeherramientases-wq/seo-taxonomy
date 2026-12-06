<?php
/**
 * Availability-only storage and optimistic concurrency guard.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin namespace.
final class TCSUP_Stock_Store {
	public static function provider_queue( $supplier, $country, $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot the accepted inventory boundaries at job start.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT proveedor, MAX(id) AS boundary, COUNT(*) AS total FROM %i WHERE estado_seleccion=%s AND (%s='' OR proveedor=%s) AND (%s='' OR pais_origen=%s) AND (%d=0 OR id=%d) GROUP BY proveedor ORDER BY proveedor",
			TCSUP_Schema::catalog_table(), 'aceptado', $supplier, $supplier, $country, $country, $id, $id
		), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			throw new RuntimeException( 'inventory_query' );
		}
		$queue = array();
		foreach ( $rows as $row ) {
			$queue[] = array( 'supplier' => (string) $row['proveedor'], 'boundary' => (int) $row['boundary'], 'total' => (int) $row['total'], 'cursor' => 0, 'until' => 0, 'errors' => 0, 'done' => false );
		}
		return $queue;
	}

	public static function next_row( $provider, $country, $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read only the fields needed by the worker, using a literal prepared projection.
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id,proveedor,proveedor_id_externo,source_row_key,sku,mpn,pais_origen,url_origen,url_canonica,object_id,estado_seleccion,hash_producto,actualizado,ultima_importacion,stock_estado,stock_cantidad,stock_texto,stock_checked_at,stock_availability_confirmed_at,stock_quantity_confirmed_at,stock_last_known_quantity,stock_confirmed_status,stock_observation_status,stock_observation_http,stock_observation_error,stock_failure_count,stock_job_marker FROM %i WHERE proveedor=%s AND estado_seleccion=%s AND id>%d AND id<=%d AND (%s='' OR pais_origen=%s) AND (%d=0 OR id=%d) ORDER BY id LIMIT 1",
			TCSUP_Schema::catalog_table(), $provider['supplier'], 'aceptado', $provider['cursor'], $provider['boundary'], $country, $country, $id, $id
		), ARRAY_A );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'inventory_query' );
		}
		return $row;
	}

	/** Read at most one diagnostics page, including observations recorded before this release. */
	public static function diagnostics( $filters ) {
		global $wpdb;
		$http = (int) $filters['http'];
		$limit = 101;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only latest observations; bounded keyset pagination.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id,proveedor,pais_origen,sku,object_id,stock_checked_at,stock_observation_status,stock_observation_http,stock_observation_error,stock_failure_count,stock_confirmed_status,stock_availability_confirmed_at,stock_woo_result FROM %i WHERE id>%d AND stock_checked_at IS NOT NULL AND (%s='' OR proveedor=%s) AND (%s='' OR stock_observation_status=%s) AND (%d<0 OR stock_observation_http=%d) AND (%d=0 OR id=%d) AND (%s='' OR stock_checked_at>=%s) ORDER BY id ASC LIMIT %d",
			TCSUP_Schema::catalog_table(), $filters['after'], $filters['supplier'], $filters['supplier'], $filters['status'], $filters['status'], $http, $http, $filters['id'], $filters['id'], $filters['since'], $filters['since'], $limit
		), ARRAY_A );
		if ( ! is_array( $rows ) || $wpdb->last_error ) {
			throw new RuntimeException( 'diagnostics_query' );
		}
		$more = count( $rows ) > 100;
		$rows = array_slice( $rows, 0, 100 );
		$last = end( $rows );
		return array( 'rows' => $rows, 'next_after' => $more ? (int) $last['id'] : null );
	}

	/** A catalogue identifier shared with another reference in this market is not a variant identifier. */
	public static function shared_identity( $row, $result ) {
		global $wpdb;
		$field = $result['identity']['match_method'] ?? '';
		$value = $result['identity']['matched_identifier'] ?? '';
		if ( ! in_array( $field, array( 'sku', 'mpn', 'proveedor_id_externo' ), true ) || '' === $value ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Check identity collisions including non-accepted references.
		$other = $wpdb->get_var( $wpdb->prepare(
			'SELECT id FROM %i WHERE proveedor=%s AND pais_origen=%s AND id<>%d AND %i=%s LIMIT 1',
			TCSUP_Schema::catalog_table(), $row['proveedor'], $row['pais_origen'], $row['id'], $field, $value
		) );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'identity_query' );
		}
		return null !== $other;
	}

	public static function changes( $row, $result ) {
		$status = $result['availability']['status'];
		$date = $result['meta']['observed_at'];
		$data = array(
			'stock_checked_at' => $date,
			'stock_observation_status' => $status,
			'stock_observation_http' => (int) $result['meta']['http_status'],
			'stock_observation_error' => (string) $result['meta']['error_code'],
			'stock_woo_result' => '',
			'stock_failure_count' => 200 === (int) $result['meta']['http_status'] && TCSUP_Stock_Adapter::confirmed( $result ) ? 0 : min( 2147483647, (int) $row['stock_failure_count'] + 1 ),
		);
		if ( 200 !== (int) $result['meta']['http_status'] || ! TCSUP_Stock_Adapter::confirmed( $result ) ) {
			return $data;
		}
		$data['stock_availability_confirmed_at'] = $date;
		$data['stock_confirmed_status'] = $status;
		// Existing explicit accept action recognises outofstock; non-immediate supply must not masquerade as available.
		$data['stock_estado'] = 'confirmed_available' === $status ? 'instock' : 'outofstock';
		$data['stock_texto'] = (string) $result['meta']['raw_signal'];
		$qty = $result['availability']['quantity'];
		if ( is_int( $qty ) && $qty >= 0 ) {
			$data['stock_cantidad'] = $qty;
			$data['stock_last_known_quantity'] = $qty;
			$data['stock_quantity_confirmed_at'] = $date;
		} else {
			// A prior numeric quantity is not a current quantity. Preserve it separately with its original confirmation date.
			if ( null === $row['stock_last_known_quantity'] && null !== $row['stock_cantidad'] ) {
				$data['stock_last_known_quantity'] = $row['stock_cantidad'];
			}
			$data['stock_cantidad'] = null;
		}
		return $data;
	}

	/** Compare the original commercial/identity snapshot in the same SQL statement as the write. */
	public static function apply( $row, $result, $marker ) {
		global $wpdb;
		$where = array();
		foreach ( array( 'id', 'proveedor', 'proveedor_id_externo', 'source_row_key', 'sku', 'mpn', 'pais_origen', 'url_origen', 'url_canonica', 'object_id', 'estado_seleccion', 'hash_producto', 'actualizado', 'ultima_importacion', 'stock_estado', 'stock_cantidad', 'stock_texto', 'stock_checked_at', 'stock_availability_confirmed_at', 'stock_quantity_confirmed_at', 'stock_last_known_quantity', 'stock_confirmed_status', 'stock_observation_status', 'stock_observation_http', 'stock_observation_error', 'stock_failure_count', 'stock_job_marker' ) as $key ) {
			$where[ $key ] = $row[ $key ];
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-set on supplier inventory only.
		$written = $wpdb->update( TCSUP_Schema::catalog_table(), array_merge( self::changes( $row, $result ), array( 'stock_job_marker' => $marker ) ), $where );
		if ( false === $written ) {
			throw new RuntimeException( 'inventory_write' );
		}
		if ( $written > 0 ) {
			return true;
		}
		// If execution stopped after committing the row, recognize the same logical operation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the durable write marker after a failed compare-and-set.
		$applied = $wpdb->get_var( $wpdb->prepare( 'SELECT stock_job_marker FROM %i WHERE id=%d', TCSUP_Schema::catalog_table(), $row['id'] ) );
		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'inventory_query' );
		}
		return $marker === $applied;
	}

	/** Store the latest WooCommerce outcome against the same committed observation. */
	public static function record_woo_result( $row, $result, $marker, $outcome ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A new observation or relinking must not receive the old outcome.
		$written = $wpdb->update( TCSUP_Schema::catalog_table(), array( 'stock_woo_result' => $outcome ), array(
			'id' => $row['id'], 'stock_job_marker' => $marker, 'stock_checked_at' => $result['meta']['observed_at'],
			'object_id' => $row['object_id'], 'hash_producto' => $row['hash_producto'], 'estado_seleccion' => 'aceptado',
		) );
		if ( false === $written ) {
			throw new RuntimeException( 'woo_log_write' );
		}
		if ( 0 === $written ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Idempotent replay of the already recorded outcome.
			$stored = $wpdb->get_var( $wpdb->prepare( 'SELECT stock_woo_result FROM %i WHERE id=%d AND stock_job_marker=%s AND stock_checked_at=%s', TCSUP_Schema::catalog_table(), $row['id'], $marker, $result['meta']['observed_at'] ) );
			if ( $wpdb->last_error ) {
				throw new RuntimeException( 'woo_log_read' );
			}
			return $outcome === $stored;
		}
		return true;
	}

	public static function stale( $confirmed_at, $now = null, $hours = 72 ) {
		$confirmed = $confirmed_at ? strtotime( $confirmed_at . ' UTC' ) : false;
		return false === $confirmed || ( $now ?? time() ) - $confirmed > max( 1, (int) $hours ) * HOUR_IN_SECONDS;
	}
}
