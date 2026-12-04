<?php
/**
 * Optional, read-only search engine availability pilot.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin namespace.
final class TCSUP_Indexed_Stock {
	public static function boot() {
		add_action( 'wp_ajax_tcsup_indexed_stock', array( __CLASS__, 'check' ) );
	}

	private static function key() {
		foreach ( array( 'TCSUP_SERPAPI_KEY', 'SEO_OJEADOR_SERPAPI_KEY' ) as $constant ) {
			if ( defined( $constant ) && is_string( constant( $constant ) ) && '' !== trim( constant( $constant ) ) ) {
				return trim( constant( $constant ) );
			}
		}
		// Optional reuse of the existing site connection; no other plugin is required.
		$settings = get_option( 'seo_ojeador_shopping_settings', array() );
		return is_array( $settings ) && is_string( $settings['api_key'] ?? null ) ? trim( $settings['api_key'] ) : '';
	}

	/** Preserve path, query and scheme; never equate different variants. */
	public static function identity( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 1800 || preg_match( '/[\x00-\x20\x7f"<>]/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) || ! preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/iD', $parts['host'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}
		return strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] ) . ( $parts['path'] ?? '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/** Only isolated stock labels, never infer stock from surrounding prose or other offers. */
	public static function marker( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
		$value = preg_replace( '/^(?:availability|disponibilidad|stock|disponibilit[eé]|verf[uü]gbarkeit|beschikbaarheid)\s*:\s*/iu', '', $value );
		if ( preg_match( '~^(?:https?://schema\.org/)?(?:outofstock|out of stock|sold out|agotado|sin existencias|no disponible|en rupture de stock|rupture de stock|[eé]puis[eé]|ausverkauft|nicht verf[uü]gbar|nicht auf lager|uitverkocht|niet op voorraad)$~iuD', $value ) ) {
			return 'unavailable';
		}
		if ( preg_match( '~^(?:https?://schema\.org/)?(?:instock|in stock|available|en stock|disponible|auf lager|verf[uü]gbar|op voorraad|beschikbaar)$~iuD', $value ) ) {
			return 'available';
		}
		return '';
	}

	/** Search evidence is provisional even when the URL matches exactly. */
	public static function observation( $body, $url ) {
		$identity = self::identity( $url );
		$matches = 0;
		$signals = array();
		$evidence = array();
		$items = is_array( $body['organic_results'] ?? null ) ? array_slice( $body['organic_results'], 0, 20 ) : array();
		foreach ( $items as $item ) {
			if ( '' === $identity || ! is_array( $item ) || $identity !== self::identity( $item['link'] ?? '' ) ) {
				continue;
			}
			++$matches;
			$values = array();
			if ( is_string( $item['snippet'] ?? null ) ) {
				$values = preg_split( '/(?:[·•|…]|\r?\n|[.!?](?:\s+|$))/u', $item['snippet'] ) ?: array();
			}
			foreach ( array( 'top', 'bottom' ) as $position ) {
				$part = $item['rich_snippet'][ $position ] ?? array();
				if ( is_array( $part['extensions'] ?? null ) ) {
					$values = array_merge( $values, array_slice( $part['extensions'], 0, 20 ) );
				}
				if ( is_string( $part['detected_extensions']['availability'] ?? null ) ) {
					$values[] = $part['detected_extensions']['availability'];
				}
			}
			foreach ( $values as $value ) {
				$signal = self::marker( $value );
				if ( '' !== $signal ) {
					$signals[ $signal ] = true;
					$evidence[] = sanitize_text_field( $value );
				}
			}
		}
		$status = 0 === $matches ? 'no_match' : ( count( $signals ) > 1 ? 'ambiguous' : ( array_key_first( $signals ) ?? 'unknown' ) );
		return array( 'status' => $status, 'matches' => $matches, 'evidence' => array_slice( array_values( array_unique( $evidence ) ), 0, 10 ) );
	}

	/** Exactly one remote request, no fallback, redirects, provider scraping or commercial writes. */
	public static function search( $url, $engine, $market, $key ) {
		$result = array( 'status' => 'error', 'matches' => 0, 'evidence' => array(), 'http' => 0, 'checked' => gmdate( 'c' ), 'search_date' => '' );
		$identity = self::identity( $url );
		if ( '' === $identity || ! in_array( $engine, array( 'google', 'bing' ), true ) || ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) || '' === $key ) {
			return $result;
		}
		$parts = wp_parse_url( $identity );
		if ( empty( $parts['path'] ) || '/' === $parts['path'] ) {
			return $result;
		}
		// Never send query parameters, supplier credentials, inventory IDs or customer data.
		$params = array( 'engine' => $engine, 'q' => 'site:' . $parts['host'] . $parts['path'], 'api_key' => $key, 'output' => 'json' );
		if ( 'google' === $engine ) {
			$params['hl'] = substr( $market, 0, 2 );
			$params['gl'] = strtolower( substr( $market, 3 ) );
		} else {
			$params['mkt'] = $market;
		}
		$response = wp_safe_remote_get( add_query_arg( $params, 'https://serpapi.com/search.json' ), array( 'timeout' => 15, 'redirection' => 0, 'limit_response_size' => 1048576, 'cookies' => array() ) );
		if ( is_wp_error( $response ) ) {
			return $result; // Do not expose HTTP error messages containing the API key.
		}
		$result['http'] = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $result['http'] ) {
			return $result;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true, 64 );
		if ( ! is_array( $body ) || ! empty( $body['error'] ) || 'Success' !== ( $body['search_metadata']['status'] ?? '' ) ) {
			return $result;
		}
		$date = $body['search_metadata']['created_at'] ?? '';
		if ( is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/D', $date ) ) {
			$result['search_date'] = $date; // Search creation time, NOT stock crawl time.
		}
		return array_merge( $result, self::observation( $body, $identity ) );
	}

	public static function check() {
		check_ajax_referer( 'tcsup_indexed_stock' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) ), 403 );
		}
		$id = isset( $_POST['inventory_id'] ) && is_string( $_POST['inventory_id'] ) ? absint( wp_unslash( $_POST['inventory_id'] ) ) : 0;
		$engine = isset( $_POST['engine'] ) && is_string( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : '';
		$market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
		if ( ! $id || ! in_array( $engine, array( 'google', 'bing' ), true ) || ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$key = self::key();
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'SerpApi is not configured.', 'taxocommerce-suppliers' ) ), 400 );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the selected reference, without modifying inventory.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id,url_origen,url_canonica,pais_origen FROM %i WHERE id=%d LIMIT 1', TCSUP_Schema::catalog_table(), $id ), ARRAY_A );
		if ( ! $row || ( ! empty( $row['pais_origen'] ) && strtoupper( $row['pais_origen'] ) !== substr( $market, 3 ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Reference not found or market does not match.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$url = trim( (string) ( $row['url_origen'] ?? '' ) );
		if ( '' === $url ) {
			$url = trim( (string) ( $row['url_canonica'] ?? '' ) );
		}
		if ( '' === self::identity( $url ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid supplier URL.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$result = TCSUP_Stock_Job::locked( static function () use ( $url, $engine, $market, $key ) {
			// Limit repeat paid requests even if a browser submits more than once.
			$rate_key = 'tcsup_indexed_rate_' . get_current_user_id();
			if ( get_transient( $rate_key ) ) {
				return new WP_Error( 'busy' );
			}
			set_transient( $rate_key, 1, 10 );
			return self::search( $url, $engine, $market, $key );
		} );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => __( 'Another availability operation is active. Try again after the current request.', 'taxocommerce-suppliers' ) ), 409 );
		}
		$labels = array(
			'available' => __( 'Indexed availability: available', 'taxocommerce-suppliers' ),
			'unavailable' => __( 'Indexed availability: unavailable', 'taxocommerce-suppliers' ),
			'ambiguous' => __( 'Conflicting indexed availability', 'taxocommerce-suppliers' ),
			'unknown' => __( 'Not verified', 'taxocommerce-suppliers' ),
			'no_match' => __( 'No exact product URL found.', 'taxocommerce-suppliers' ),
			'error' => __( 'Server request failed.', 'taxocommerce-suppliers' ),
		);
		$result['message'] = $labels[ $result['status'] ] ?? $labels['unknown'];
		wp_send_json_success( $result );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$market = str_replace( '_', '-', get_locale() );
		$market = preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ? $market : '';
		?>
		<section class="tcsup-card">
			<h2><?php esc_html_e( 'Check indexed availability', 'taxocommerce-suppliers' ); ?></h2>
			<p><?php esc_html_e( 'One SerpApi search per click; quota may be consumed. Sends the public product URL path and search market only. No inventory changes.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Search results are provisional. The actual stock observation date is unknown.', 'taxocommerce-suppliers' ); ?></p>
			<?php if ( '' === self::key() ) : ?>
				<p><?php esc_html_e( 'SerpApi is not configured.', 'taxocommerce-suppliers' ); ?></p>
			<?php endif; ?>
			<p><label for="tcsup-indexed-id"><?php esc_html_e( 'ID de inventario (opcional)', 'taxocommerce-suppliers' ); ?> *</label> <input id="tcsup-indexed-id" type="number" min="1" required /></p>
			<p><label for="tcsup-indexed-market"><?php esc_html_e( 'Search market (language-country)', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-indexed-market" type="text" maxlength="5" pattern="[a-z]{2}-[A-Z]{2}" value="<?php echo esc_attr( $market ); ?>" required /></p>
			<div id="tcsup-indexed-actions" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tcsup_indexed_stock' ) ); ?>" data-error="<?php echo esc_attr__( 'Server request failed.', 'taxocommerce-suppliers' ); ?>" data-invalid="<?php echo esc_attr__( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ); ?>" data-busy="<?php echo esc_attr__( 'Running', 'taxocommerce-suppliers' ); ?>">
				<button type="button" class="button" data-engine="google">Google</button>
				<button type="button" class="button" data-engine="bing">Bing</button>
			</div>
			<pre id="tcsup-indexed-result" role="status" aria-live="polite"></pre>
		</section>
		<?php
	}
}
