<?php
/**
 * Bounded supplier URL observations and manual source linking.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin prefix.
final class TCSUP_URL_Sync {
	public static function boot() {
		add_action( 'wp_ajax_tcsup_url_check', array( __CLASS__, 'check' ) );
		add_action( 'admin_post_tcsup_url_link', array( __CLASS__, 'link' ) );
	}

	private static function permitted() {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	private static function url() {
		return admin_url( 'admin.php?page=taxocommerce-suppliers&tab=sync' );
	}

	private static function providers() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current supplier directory.
		return (array) $wpdb->get_col( $wpdb->prepare( "SELECT proveedor FROM %i WHERE proveedor<>'' UNION SELECT proveedor FROM %i WHERE proveedor<>'' ORDER BY proveedor", TCSUP_Schema::catalog_table(), TCSUP_Schema::profiles_table() ) );
	}

	public static function provider_select( $id, $name = '', $required = false, $selected = '' ) {
		printf( '<select id="%s" name="%s" %s>', esc_attr( $id ), esc_attr( $name ), $required ? 'required' : '' );
		printf( '<option value="">%s</option>', esc_html( $required ? __( 'Select supplier', 'taxocommerce-suppliers' ) : __( 'All suppliers', 'taxocommerce-suppliers' ) ) );
		foreach ( self::providers() as $provider ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $provider ), selected( $selected, $provider, false ), esc_html( $provider ) );
		}
		echo '</select>';
	}

	private static function relations() {
		static $rows = null;
		if ( null !== $rows ) {
			return $rows;
		}
		global $wpdb;
		$table = $wpdb->prefix . 'seo_relations';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional existing hierarchy, no installation dependency.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return $rows = array();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read canonical hierarchy edges only.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT source_id,target_id,relation_type FROM %i WHERE relation_type IN (%s,%s,%s,%s,%s) AND source_id>0 AND target_id>0', $table, 'cluster_to_primary', 'cluster_to_hub_primary', 'hub_primary_to_hub_secondary', 'hub_primary_to_secondary', 'hub_secondary_to_category' ), ARRAY_A );
		return $rows;
	}

	public static function category_ids( $rows, $cluster, $primary, $secondary, $category ) {
		$sets = array();
		foreach ( array( 'cluster' => $cluster, 'primary' => $primary, 'secondary' => $secondary ) as $level => $id ) {
			if ( ! $id ) {
				continue;
			}
			$ids = array( (int) $id );
			$steps = array(
				'cluster' => array( 'cluster_to_primary', 'cluster_to_hub_primary' ),
				'primary' => array( 'hub_primary_to_hub_secondary', 'hub_primary_to_secondary' ),
				'secondary' => array( 'hub_secondary_to_category' ),
			);
			$started = false;
			foreach ( $steps as $step => $types ) {
				$started = $started || $step === $level;
				if ( ! $started ) {
					continue;
				}
				$next = array();
				foreach ( $rows as $edge ) {
					if ( in_array( $edge['relation_type'], $types, true ) && in_array( (int) $edge['source_id'], $ids, true ) ) {
						$next[] = (int) $edge['target_id'];
					}
				}
				$ids = array_values( array_unique( $next ) );
			}
			$sets[] = $ids;
		}
		if ( $category ) {
			$sets[] = array( (int) $category );
		}
		if ( ! $sets ) {
			return null;
		}
		$ids = array_shift( $sets );
		foreach ( $sets as $set ) {
			$ids = array_values( array_intersect( $ids, $set ) );
		}
		return $ids;
	}

	private static function hierarchy_select( $id, $label, $types, $selected = 0 ) {
		$ids = array();
		foreach ( self::relations() as $edge ) {
			if ( in_array( $edge['relation_type'], $types, true ) ) {
				$ids[] = (int) $edge['source_id'];
			}
		}
		if ( ! $ids ) {
			return;
		}
		$posts = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'private' ), 'post__in' => array_unique( $ids ), 'numberposts' => -1, 'orderby' => 'title', 'order' => 'ASC' ) );
		printf( '<p><label for="%s">%s</label> <select id="%s" name="%s"><option value="0">%s</option>', esc_attr( $id ), esc_html( $label ), esc_attr( $id ), esc_attr( substr( $id, strlen( 'tcsup-sync-' ) ) ), esc_html__( 'All', 'taxocommerce-suppliers' ) );
		foreach ( $posts as $post ) {
			printf( '<option value="%d" %s>%s</option>', absint( $post->ID ), selected( $selected, $post->ID, false ), esc_html( $post->post_title ) );
		}
		echo '</select></p>';
	}

	/** One identity and category scope for preview, stock writes and indexed diagnostics. */
	public static function scope( $object_id, $sku, $cluster, $primary, $secondary, $category ) {
		$categories = self::category_ids( ( $cluster || $primary || $secondary ) ? self::relations() : array(), $cluster, $primary, $secondary, $category );
		return array(
			'object_id' => (int) $object_id, 'sku' => (string) $sku,
			'woo_id' => '' !== $sku && function_exists( 'wc_get_product_id_by_sku' ) ? absint( wc_get_product_id_by_sku( $sku ) ) : 0,
			'categories' => $categories, 'cluster' => (int) $cluster, 'primary' => (int) $primary, 'secondary' => (int) $secondary, 'category' => (int) $category,
		);
	}

	/** Compatibility projection of the shared adapter; no second JSON-LD parser. */
	public static function observation( $html, $row ) {
		$result = ( new TCSUP_Stock_Adapter() )->observe( $html, $row );
		return $result['preview'];
	}

	/** One direct request per invocation, or resolve an indexed-search reference locally. */
	public static function check() {
		check_ajax_referer( 'tcsup_url_sync' );
		if ( ! self::permitted() ) {
			wp_send_json_error( array(), 403 );
		}
		$resolve = isset( $_POST['mode'] ) && is_string( $_POST['mode'] ) && 'resolve' === sanitize_key( wp_unslash( $_POST['mode'] ) );
		$market = '';
		if ( $resolve ) {
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) ), 403 );
			}
			$market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
			if ( ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ) {
				wp_send_json_error( array( 'message' => __( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ) ), 400 );
			}
		}
		$id = isset( $_POST['row_id'] ) ? absint( $_POST['row_id'] ) : 0;
		$cursor = isset( $_POST['cursor'] ) ? absint( $_POST['cursor'] ) : 0;
		$provider = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';
		$object_id = isset( $_POST['object_id'] ) ? absint( $_POST['object_id'] ) : 0;
		$sku = isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '';
		$cluster = isset( $_POST['cluster'] ) ? absint( $_POST['cluster'] ) : 0;
		$primary = isset( $_POST['primary'] ) ? absint( $_POST['primary'] ) : 0;
		$secondary = isset( $_POST['secondary'] ) ? absint( $_POST['secondary'] ) : 0;
		$category = isset( $_POST['category'] ) ? absint( $_POST['category'] ) : 0;
		$country = isset( $_POST['country'] ) && is_string( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		if ( '' !== $country && ! preg_match( '/^[A-Z]{2}$/D', $country ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$scope = self::scope( $object_id, $sku, $cluster, $primary, $secondary, $category );
		try {
			$row = TCSUP_Stock_Store::next_row( array( 'supplier' => $provider, 'any_supplier' => '' === $provider, 'cursor' => $cursor, 'boundary' => PHP_INT_MAX ), $country, $id, $scope, true );
		} catch ( RuntimeException $exception ) {
			wp_send_json_error( array( 'message' => __( 'Unable to read availability diagnostics.', 'taxocommerce-suppliers' ) ), 500 );
		}
		if ( ! $row ) {
			wp_send_json_success( array( 'done' => true ) );
		}
		// The same inventory filters are used for both methods. No supplier/API request in resolve mode.
		if ( $resolve ) {
			wp_send_json_success( array(
				'id'       => absint( $row['id'] ),
				'provider' => (string) $row['proveedor'],
				'name'     => (string) $row['nombre'],
				'market'   => TCSUP_Indexed_Stock::market_for_row( (string) ( $row['pais_origen'] ?? '' ), $market ),
			) );
		}
		// Older admin tabs may still call this read-only endpoint. Use the same transport and adapter.
		try {
			$observation = TCSUP_Stock_Job::locked( static function () use ( $row ) {
				return TCSUP_Stock_Job::observe( $row );
			} );
		} catch ( RuntimeException $exception ) {
			wp_send_json_error( array( 'message' => __( 'Server request failed.', 'taxocommerce-suppliers' ) ), 500 );
		}
		if ( is_wp_error( $observation ) ) {
			wp_send_json_error( array( 'code' => 'busy' ), 409 );
		}
		$observed = $observation['result'];
		$result = array_merge( array( 'id' => absint( $row['id'] ), 'name' => (string) $row['nombre'], 'provider' => (string) $row['proveedor'], 'http' => (int) $observed['meta']['http_status'], 'checked' => gmdate( 'c' ) ), $observed['preview'] );
		$result['status'] = 200 === $result['http'] ? ( '' === $result['price'] && '' === $result['stock'] ? 'no_data' : 'observed' ) : ( $observed['meta']['error_code'] ?: 'http_error' );
		// Per-user bounded recent log; do not overwrite inventory or WooCommerce values.
		$key = 'tcsup_url_log_' . get_current_user_id();
		$log = get_transient( $key );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, $result );
		set_transient( $key, array_slice( $log, 0, 100 ), DAY_IN_SECONDS );
		wp_send_json_success( $result );
	}

	public static function link() {
		check_admin_referer( 'tcsup_url_link' );
		if ( ! self::permitted() ) {
			wp_die( esc_html__( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) );
		}
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$provider = isset( $_POST['provider'] ) ? TCSUP_Profiles::supplier_in_directory( sanitize_text_field( wp_unslash( $_POST['provider'] ) ) ) : '';
		$url = isset( $_POST['supplier_url'] ) ? esc_url_raw( wp_unslash( $_POST['supplier_url'] ), array( 'http', 'https' ) ) : '';
		$reference = isset( $_POST['reference'] ) ? sanitize_text_field( wp_unslash( $_POST['reference'] ) ) : '';
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : false;
		global $wpdb;
		$status = 'invalid';
		if ( $product && 'product' === get_post_type( $product_id ) && 'trash' !== get_post_status( $product_id ) && current_user_can( 'edit_post', $product_id ) && $provider && wp_http_validate_url( $url ) && strlen( $reference ) <= 190 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Never replace an existing relationship.
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE object_id=%d OR (proveedor=%s AND (url_origen=%s OR url_canonica=%s OR proveedor_id_externo=%s)) LIMIT 1', TCSUP_Schema::catalog_table(), $product_id, $provider, $url, $url, $reference ) );
			if ( $existing || get_post_meta( $product_id, '_seo_proveedor_catalogo_id', true ) || get_post_meta( $product_id, '_seo_proveedor', true ) ) {
				$status = 'conflict';
			} else {
				$external = '' !== $reference ? $reference : 'url:' . hash( 'sha256', $url );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit administrator-approved source registration.
				$inserted = $wpdb->insert( TCSUP_Schema::catalog_table(), array(
					'proveedor' => $provider, 'proveedor_id_externo' => $external, 'sku' => $reference,
					'url_origen' => $url, 'url_canonica' => $url, 'nombre' => sanitize_text_field( $product->get_name() ),
					'object_id' => $product_id, 'moneda' => get_woocommerce_currency(),
					'estado_seleccion' => 'aceptado', 'estado_sincronizacion' => 'pendiente',
					'primera_importacion' => current_time( 'mysql' ), 'ultima_importacion' => current_time( 'mysql' ),
				) );
				if ( $inserted ) {
					$catalog_id = (int) $wpdb->insert_id;
					update_post_meta( $product_id, '_seo_proveedor_catalogo_id', $catalog_id );
					update_post_meta( $product_id, '_seo_proveedor', $provider );
					update_post_meta( $product_id, '_seo_proveedor_id_externo', $external );
					update_post_meta( $product_id, '_seo_proveedor_sku', $reference );
					update_post_meta( $product_id, '_seo_proveedor_url_origen', $url );
					update_post_meta( $product_id, '_seo_proveedor_url_canonica', $url );
					$status = 'linked';
				} else {
					$status = 'conflict';
				}
			}
		}
		wp_safe_redirect( add_query_arg( 'link_status', $status, self::url() ) );
		exit;
	}

	/** Shared action filters. Changing these never changes a running job. */
	public static function render_filters( $state = array() ) {
		$scope = $state['scope'] ?? array();
		?>
		<p class="description"><?php esc_html_e( 'Filters apply to new scans and indexed checks; they never change a running scan.', 'taxocommerce-suppliers' ); ?></p>
		<p><label for="tcsup-sync-provider"><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></label> <?php self::provider_select( 'tcsup-sync-provider', 'supplier', false, $state['supplier'] ?? '' ); ?></p>
		<p><label for="tcsup-sync-country"><?php esc_html_e( 'Market country', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-sync-country" name="country" type="text" maxlength="2" pattern="[A-Za-z]{2}" value="<?php echo esc_attr( $state['country'] ?? '' ); ?>" /></p>
		<p><label for="tcsup-sync-id"><?php esc_html_e( 'ID de inventario (opcional)', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-sync-id" name="inventory_id" type="number" min="1" value="<?php echo esc_attr( empty( $state['id'] ) ? '' : (string) $state['id'] ); ?>" /></p>
		<p><label for="tcsup-sync-object"><?php esc_html_e( 'WooCommerce product ID', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-sync-object" name="object_id" type="number" min="1" value="<?php echo esc_attr( empty( $scope['object_id'] ) ? '' : (string) $scope['object_id'] ); ?>" /></p>
		<p><label for="tcsup-sync-sku"><?php esc_html_e( 'SKU', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-sync-sku" name="sku" type="text" maxlength="190" value="<?php echo esc_attr( $scope['sku'] ?? '' ); ?>" /></p>
		<?php
		self::hierarchy_select( 'tcsup-sync-cluster', __( 'Clúster', 'taxocommerce-suppliers' ), array( 'cluster_to_primary', 'cluster_to_hub_primary' ), $scope['cluster'] ?? 0 );
		self::hierarchy_select( 'tcsup-sync-primary', __( 'Hub primario', 'taxocommerce-suppliers' ), array( 'hub_primary_to_hub_secondary', 'hub_primary_to_secondary' ), $scope['primary'] ?? 0 );
		self::hierarchy_select( 'tcsup-sync-secondary', __( 'Hub secundario', 'taxocommerce-suppliers' ), array( 'hub_secondary_to_category' ), $scope['secondary'] ?? 0 );
		?>
		<p><label for="tcsup-sync-category"><?php esc_html_e( 'Category', 'taxocommerce-suppliers' ); ?></label>
		<?php wp_dropdown_categories( array( 'taxonomy' => 'product_cat', 'id' => 'tcsup-sync-category', 'name' => 'category', 'show_option_all' => __( 'All', 'taxocommerce-suppliers' ), 'hide_empty' => false, 'hierarchical' => true, 'selected' => $scope['category'] ?? 0 ) ); ?></p>
		<?php
	}

	public static function render() {
		if ( ! self::permitted() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice.
		$status = isset( $_GET['link_status'] ) ? sanitize_key( wp_unslash( $_GET['link_status'] ) ) : '';
		$log = get_transient( 'tcsup_url_log_' . get_current_user_id() );
		TCSUP_Stock_Admin::render();
		?>
		<?php if ( is_array( $log ) && $log ) : ?>
		<details class="tcsup-card">
			<summary><?php esc_html_e( 'Previous link checks (read-only)', 'taxocommerce-suppliers' ); ?></summary>
			<table class="widefat striped"><thead><tr><th>ID</th><th><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Product', 'taxocommerce-suppliers' ); ?></th><th>HTTP</th><th><?php esc_html_e( 'Status', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Price', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Stock', 'taxocommerce-suppliers' ); ?></th><th><?php esc_html_e( 'Date', 'taxocommerce-suppliers' ); ?></th></tr></thead><tbody id="tcsup-sync-results">
			<?php foreach ( is_array( $log ) ? $log : array() as $entry ) : ?>
				<tr><?php foreach ( array( 'id', 'provider', 'name', 'http', 'status', 'price', 'stock', 'checked' ) as $key ) : ?><td><?php echo esc_html( (string) ( $entry[ $key ] ?? '' ) . ( 'status' === $key ? ' / ' . ( $entry['identity'] ?? '' ) : ( 'price' === $key ? ' ' . ( $entry['currency'] ?? '' ) : '' ) ) ); ?></td><?php endforeach; ?></tr>
			<?php endforeach; ?>
			</tbody></table>
		</details>
		<?php endif; ?>
		<section class="tcsup-card">
			<h2><?php esc_html_e( 'Vincular producto manual', 'taxocommerce-suppliers' ); ?></h2>
			<?php if ( $status ) : ?><p role="status"><?php echo esc_html( $status ); ?></p><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tcsup_url_link" />
				<?php wp_nonce_field( 'tcsup_url_link' ); ?>
				<p><label for="tcsup-link-product"><?php esc_html_e( 'WooCommerce product ID', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-link-product" name="product_id" type="number" min="1" required /></p>
				<p><label for="tcsup-link-provider"><?php esc_html_e( 'Supplier', 'taxocommerce-suppliers' ); ?></label> <?php self::provider_select( 'tcsup-link-provider', 'provider', true ); ?></p>
				<p><label for="tcsup-link-url"><?php esc_html_e( 'Supplier URL', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-link-url" name="supplier_url" type="url" required /></p>
				<p><label for="tcsup-link-ref"><?php esc_html_e( 'Supplier SKU', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-link-ref" name="reference" type="text" maxlength="190" /></p>
				<?php submit_button( __( 'Vincular producto manual', 'taxocommerce-suppliers' ) ); ?>
			</form>
		</section>
		<?php
	}
}
