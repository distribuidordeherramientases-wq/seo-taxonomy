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

	private static function key( $engine = 'google' ) {
		$scraper = 'scraper_google' === $engine;
		$constants = $scraper ? array( 'TCSUP_SCRAPERAPI_KEY', 'SEO_OJEADOR_SCRAPERAPI_KEY' ) : array( 'TCSUP_SERPAPI_KEY', 'SEO_OJEADOR_SERPAPI_KEY' );
		foreach ( $constants as $constant ) {
			if ( defined( $constant ) && is_string( constant( $constant ) ) && '' !== trim( constant( $constant ) ) ) {
				return trim( constant( $constant ) );
			}
		}
		// Optional reuse of the existing site connection; no other plugin is required.
		$settings = get_option( 'seo_ojeador_shopping_settings', array() );
		$field = $scraper ? 'scraperapi_key' : 'api_key';
		return is_array( $settings ) && is_string( $settings[ $field ] ?? null ) ? trim( $settings[ $field ] ) : '';
	}

	/** Ignore only explicit attribution parameters; preserve all variant and market parameters. */
	public static function identity( $url ) {
		if ( ! is_string( $url ) || strlen( $url ) > 1800 || preg_match( '/[\x00-\x20\x7f"<>]/', $url ) ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'https', 'http' ), true ) || ! preg_match( '/^[a-z0-9.-]+\.[a-z]{2,}$/iD', $parts['host'] ?? '' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || isset( $parts['fragment'] ) ) {
			return '';
		}
		$query = array();
		foreach ( explode( '&', $parts['query'] ?? '' ) as $parameter ) {
			$name = rawurldecode( explode( '=', $parameter, 2 )[0] );
			if ( '' !== $parameter && ! preg_match( '/^(?:utm_(?:source|medium|campaign|term|content|id)|gclid|dclid|srsltid|fbclid|msclkid|gbraid|wbraid)$/iD', $name ) ) {
				$query[] = $parameter;
			}
		}
		return strtolower( $parts['scheme'] ) . '://' . strtolower( $parts['host'] ) . ( $parts['path'] ?? '/' ) . ( $query ? '?' . implode( '&', $query ) : '' );
	}

	/** Only isolated stock labels, never infer stock from surrounding prose or other offers. */
	public static function marker( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = trim( html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES, 'UTF-8' ) );
		$value = preg_replace( '/^(?:availability|disponibilidad|stock|disponibilit[eé]|verf[uü]gbarkeit|beschikbaarheid)\s*:\s*/iu', '', $value );
		if ( preg_match( '~^(?:https?://schema\.org/)?(?:outofstock|out of stock(?: online)?|sold out|agotado(?: en l[ií]nea)?|sin existencias|no disponible|en rupture de stock|rupture de stock|[eé]puis[eé]|ausverkauft|nicht verf[uü]gbar|nicht auf lager|uitverkocht|niet op voorraad)$~iuD', $value ) ) {
			return 'unavailable';
		}
		if ( preg_match( '~^(?:https?://schema\.org/)?(?:instock|in stock(?: online(?: and nearby)?)?|available(?: online)?|en stock(?: online| en l[ií]nea| [-–] env[ií]o inmediato)?|disponible(?: en l[ií]nea)?|auf lager|verf[uü]gbar|op voorraad|beschikbaar)$~iuD', $value ) ) {
			return 'available';
		}
		return '';
	}

	/** Search by a public reference or product title, not a long path when alternatives exist. */
	public static function query( $url, $name, $engine ) {
		$parts = wp_parse_url( self::identity( $url ) );
		if ( empty( $parts['host'] ) || empty( $parts['path'] ) || '/' === $parts['path'] ) {
			return '';
		}
		$name = trim( preg_replace( '/[\x00-\x1f"<>]+/u', ' ', sanitize_text_field( $name ) ) ?? '' );
		preg_match( '/^.{0,180}/us', $name, $short );
		$name = trim( $short[0] ?? '' );
		$reference = preg_match( '/(?:^|[-_\/])([0-9]{7,24})\/?$/D', $parts['path'], $match ) ? $match[1] : '';
		if ( 'google_shopping' === $engine ) {
			return '' !== $name ? $name . ' ' . $parts['host'] : ( '' !== $reference ? $reference . ' ' . $parts['host'] : '' );
		}
		if ( '' !== $reference && 'google' === $engine ) {
			return 'site:' . $parts['host'] . ' "' . $reference . '"';
		}
		if ( '' !== $name ) {
			return 'site:' . $parts['host'] . ' ' . $name;
		}
		return 'site:' . $parts['host'] . $parts['path'];
	}

	private static function rows( $body ) {
		$items = array();
		foreach ( array( 'organic_results', 'shopping_results', 'inline_shopping_results' ) as $field ) {
			if ( is_array( $body[ $field ] ?? null ) ) {
				$items = array_merge( $items, array_slice( $body[ $field ], 0, 60 ) );
			}
		}
		foreach ( array_slice( is_array( $body['categorized_shopping_results'] ?? null ) ? $body['categorized_shopping_results'] : array(), 0, 10 ) as $group ) {
			if ( is_array( $group['shopping_results'] ?? null ) ) {
				$items = array_merge( $items, array_slice( $group['shopping_results'], 0, 30 ) );
			}
		}
		if ( is_array( $body['product_results']['stores'] ?? null ) ) {
			$items = array_merge( $items, array_slice( $body['product_results']['stores'], 0, 30 ) );
		}
		return array_slice( $items, 0, 240 );
	}

	/** Search evidence is provisional even when the URL matches exactly. */
	public static function observation( $body, $url ) {
		$identity = self::identity( $url );
		$matches = 0;
		$signals = array();
		$evidence = array();
		$items = self::rows( $body );
		foreach ( $items as $item ) {
			if ( '' === $identity || ! is_array( $item ) || $identity !== self::identity( $item['link'] ?? $item['url'] ?? $item['product_link'] ?? '' ) ) {
				continue;
			}
			++$matches;
			$values = array();
			if ( is_string( $item['snippet'] ?? null ) ) {
				$values = preg_split( '/(?:[·•|…]|\r?\n|[.!?](?:\s+|$))/u', $item['snippet'] ) ?: array();
			}
			foreach ( array( 'availability', 'stock_status', 'stock', 'tag' ) as $field ) {
				if ( is_string( $item[ $field ] ?? null ) ) {
					$values[] = $item[ $field ];
				}
			}
			foreach ( array( 'extensions', 'details_and_offers' ) as $field ) {
				if ( is_array( $item[ $field ] ?? null ) ) {
					$values = array_merge( $values, array_slice( $item[ $field ], 0, 30 ) );
				}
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
		return array( 'status' => $status, 'matches' => $matches, 'results' => count( $items ), 'evidence' => array_slice( array_values( array_unique( $evidence ) ), 0, 10 ) );
	}

	/** Choose a candidate only for seller-detail inspection, not stock confirmation. */
	public static function detail_token( $body, $url, $name, $supplier ) {
		$best = '';
		$score = 0;
		$identity = self::identity( $url );
		$words = static function ( $text ) {
			return array_unique( array_filter( preg_split( '/[^\p{L}\p{N}]+/u', strtolower( $text ) ) ?: array(), static function ( $word ) {
				return strlen( $word ) >= 3;
			} ) );
		};
		$target = $words( $name );
		$supplier = strtolower( trim( $supplier ) );
		foreach ( self::rows( $body ) as $item ) {
			$token = $item['immersive_product_page_token'] ?? '';
			if ( ! is_string( $token ) || strlen( $token ) > 8192 || ! preg_match( '/^[A-Za-z0-9_+\/=-]+$/D', $token ) ) {
				continue;
			}
			$link = $item['link'] ?? $item['url'] ?? '';
			$source = is_string( $item['source'] ?? null ) ? strtolower( $item['source'] ) : '';
			$title = $words( is_string( $item['title'] ?? null ) ? $item['title'] : '' );
			$overlap = count( array_intersect( $title, $target ) );
			$points = 0;
			if ( '' !== $identity && $identity === self::identity( $link ) ) {
				$points += 20;
			}
			if ( '' !== $supplier && '' !== $source && false !== strpos( $source, $supplier ) ) {
				$points += 4;
			}
			if ( $overlap >= 3 && $overlap / max( 1, count( $title ) ) >= 0.55 ) {
				$points += 5 + $overlap / max( 1, count( $target ) );
			}
			if ( $points >= 5 && $points > $score ) {
				$score = $points;
				$best = $token;
			}
		}
		return $best;
	}

	private static function request( $endpoint, $params, $key, $engine ) {
		$result = array( 'http' => 0, 'search_date' => '', 'body' => null );
		$params['api_key'] = $key;
		$response = wp_safe_remote_get( add_query_arg( $params, $endpoint ), array( 'timeout' => 12, 'redirection' => 0, 'limit_response_size' => 2097152, 'cookies' => array() ) );
		if ( is_wp_error( $response ) ) {
			return $result;
		}
		$result['http'] = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $result['http'] ) {
			return $result;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true, 64 );
		if ( ! is_array( $body ) || ! empty( $body['error'] ) || ( 'scraper_google' !== $engine && 'Success' !== ( $body['search_metadata']['status'] ?? '' ) ) ) {
			return $result;
		}
		$date = $body['search_metadata']['created_at'] ?? '';
		if ( is_string( $date ) && preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} UTC$/D', $date ) ) {
			$result['search_date'] = $date;
		}
		$result['body'] = $body;
		return $result;
	}

	/** Configuration is shared with the existing explicit indexed diagnostics. Never expose the key. */
	public static function catalog_configured() {
		return '' !== self::key();
	}

	/** One bounded public-domain search; these links alone cannot update a product. */
	public static function catalog_discover( $host, $engine, $market, $keywords = '' ) {
		$result = array( 'http' => 0, 'search_date' => '', 'status' => 'error', 'urls' => array() );
		if ( ! TCSUP_Stock_Job::owns_lock() || ! in_array( $engine, array( 'google', 'bing' ), true ) || ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) || ! preg_match( '/^[a-z0-9.-]+\.[a-z]{2,63}$/D', $host ) || ! self::catalog_configured() ) {
			return $result;
		}
		$params = array( 'engine' => $engine, 'q' => 'site:' . $host . ( '' !== $keywords ? ' ' . $keywords : '' ), 'output' => 'json' );
		if ( 'bing' === $engine ) {
			$params['mkt'] = $market;
		} else {
			$params['hl'] = substr( $market, 0, 2 );
			$params['gl'] = strtolower( substr( $market, 3 ) );
		}
		$response = self::request( 'https://serpapi.com/search.json', $params, self::key( $engine ), $engine );
		$result['http'] = $response['http'];
		$result['search_date'] = $response['search_date'];
		if ( ! is_array( $response['body'] ) ) {
			return $result;
		}
		$result['status'] = 'observed';
		foreach ( array_slice( is_array( $response['body']['organic_results'] ?? null ) ? $response['body']['organic_results'] : array(), 0, 60 ) as $item ) {
			$url = self::identity( $item['link'] ?? '' );
			if ( '' === $url ) {
				continue;
			}
			$parts = wp_parse_url( $url );
			// Limit the initial pilot to explicit HTTPS product paths on the configured host.
			if ( 'https' !== $parts['scheme'] || ! in_array( $parts['host'], array( $host, 'www.' . $host ), true ) || empty( $parts['path'] ) || '/' === $parts['path'] || isset( $parts['query'] ) ) {
				continue;
			}
			$result['urls'][] = $url;
		}
		$result['urls'] = array_slice( array_values( array_unique( $result['urls'] ) ), 0, 20 );
		return $result;
	}

	/** One request per source, plus at most one documented Shopping seller-detail request. */
	public static function search( $url, $engine, $market, $key, $name = '', $supplier = '' ) {
		$result = array( 'status' => 'error', 'matches' => 0, 'results' => 0, 'evidence' => array(), 'http' => 0, 'checked' => gmdate( 'c' ), 'search_date' => '', 'attempts' => array() );
		$identity = self::identity( $url );
		if ( '' === $identity || ! in_array( $engine, array( 'google', 'bing', 'google_shopping', 'scraper_google' ), true ) || ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) || '' === $key ) {
			return $result;
		}
		$query = self::query( $identity, $name, $engine );
		if ( '' === $query ) {
			return $result;
		}
		$endpoint = 'https://serpapi.com/search.json';
		$params = array( 'engine' => $engine, 'q' => $query, 'output' => 'json' );
		if ( 'scraper_google' === $engine ) {
			$endpoint = 'https://api.scraperapi.com/structured/google/search';
			$params = array( 'query' => $query, 'country' => strtolower( substr( $market, 3 ) ) );
		} elseif ( 'bing' === $engine ) {
			$params['mkt'] = $market;
		} else {
			$params['hl'] = substr( $market, 0, 2 );
			$params['gl'] = strtolower( substr( $market, 3 ) );
		}
		$response = self::request( $endpoint, $params, $key, $engine );
		$result['http'] = $response['http'];
		$result['search_date'] = $response['search_date'];
		$result['attempts'][] = array( 'source' => $engine, 'http' => $response['http'], 'search_date' => $response['search_date'] );
		if ( ! is_array( $response['body'] ) ) {
			return $result;
		}
		$result = array_merge( $result, self::observation( $response['body'], $identity ) );
		$result['attempts'][0]['results'] = $result['results'];
		$result['attempts'][0]['matches'] = $result['matches'];
		if ( 'google_shopping' !== $engine || ! in_array( $result['status'], array( 'unknown', 'no_match' ), true ) ) {
			return $result;
		}
		$token = self::detail_token( $response['body'], $identity, $name, $supplier );
		if ( '' === $token ) {
			return $result;
		}
		$details = self::request( $endpoint, array( 'engine' => 'google_immersive_product', 'page_token' => $token, 'more_stores' => '1', 'output' => 'json' ), $key, 'google_immersive_product' );
		$attempt = array( 'source' => 'google_immersive_product', 'http' => $details['http'], 'search_date' => $details['search_date'] );
		if ( is_array( $details['body'] ) ) {
			$observed = self::observation( $details['body'], $identity );
			$attempt['results'] = $observed['results'];
			$attempt['matches'] = $observed['matches'];
			$result['results'] += $observed['results'];
			$result['matches'] += $observed['matches'];
			if ( $observed['matches'] > 0 ) {
				$result['status'] = $observed['status'];
				$result['evidence'] = $observed['evidence'];
				$result['search_date'] = $details['search_date'];
			}
		}
		$result['attempts'][] = $attempt;
		return $result;
	}

	public static function check() {
		check_ajax_referer( 'tcsup_indexed_stock' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) ), 403 );
		}
		$id = isset( $_POST['inventory_id'] ) && is_string( $_POST['inventory_id'] ) ? absint( wp_unslash( $_POST['inventory_id'] ) ) : 0;
		$engine = isset( $_POST['engine'] ) && is_string( $_POST['engine'] ) ? sanitize_key( wp_unslash( $_POST['engine'] ) ) : '';
		$market = isset( $_POST['market'] ) && is_string( $_POST['market'] ) ? sanitize_text_field( wp_unslash( $_POST['market'] ) ) : '';
		if ( ! $id || ! in_array( $engine, array( 'google', 'bing', 'google_shopping', 'scraper_google' ), true ) || ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ) ), 400 );
		}
		$key = self::key( $engine );
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => __( 'Search service is not configured.', 'taxocommerce-suppliers' ) ), 400 );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the selected reference, without modifying inventory.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id,url_origen,url_canonica,pais_origen,nombre,proveedor FROM %i WHERE id=%d LIMIT 1', TCSUP_Schema::catalog_table(), $id ), ARRAY_A );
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
		$name = (string) ( $row['nombre'] ?? '' );
		$supplier = (string) ( $row['proveedor'] ?? '' );
		$result = TCSUP_Stock_Job::locked( static function () use ( $url, $engine, $market, $key, $name, $supplier ) {
			// Limit repeat paid requests even if a browser submits more than once.
			$rate_key = 'tcsup_indexed_rate_' . get_current_user_id() . '_' . $engine;
			if ( get_transient( $rate_key ) ) {
				return new WP_Error( 'busy' );
			}
			set_transient( $rate_key, 1, 10 );
			return self::search( $url, $engine, $market, $key, $name, $supplier );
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

	/** Use the row's country, never another market's offer for a matching SKU. */
	public static function market_for_row( $country, $market ) {
		if ( ! preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ) {
			return '';
		}
		$country = strtoupper( trim( $country ) );
		if ( '' === $country || $country === substr( $market, 3 ) ) {
			return $market;
		}
		if ( ! preg_match( '/^[A-Z]{2}$/D', $country ) ) {
			return '';
		}
		$languages = array( 'ES' => 'es', 'FR' => 'fr', 'DE' => 'de', 'NL' => 'nl', 'US' => 'en', 'GB' => 'en', 'IE' => 'en', 'IT' => 'it', 'PT' => 'pt', 'AT' => 'de', 'PL' => 'pl' );
		return ( $languages[ $country ] ?? substr( $market, 0, 2 ) ) . '-' . $country;
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			echo '<p>' . esc_html__( 'You do not have permission to manage TaxoCommerce Suppliers.', 'taxocommerce-suppliers' ) . ' (Google / Bing)</p>';
			return;
		}
		$market = str_replace( '_', '-', get_locale() );
		$market = preg_match( '/^[a-z]{2}-[A-Z]{2}$/D', $market ) ? $market : '';
		$serp = '' !== self::key();
		$scraper = '' !== self::key( 'scraper_google' );
		?>
		<details class="tcsup-card">
			<summary><?php esc_html_e( 'Check indexed availability', 'taxocommerce-suppliers' ); ?></summary>
			<p><?php esc_html_e( 'Indexed searches use the filters above. Up to five references per run and up to five API requests per reference. Narrow the filters before starting.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Searches may consume API credits. Google Shopping uses up to two requests; each other source uses one. Only the public product title, URL path and market are sent. No inventory changes.', 'taxocommerce-suppliers' ); ?></p>
			<p><?php esc_html_e( 'Search results are provisional. The actual stock observation date is unknown.', 'taxocommerce-suppliers' ); ?></p>
			<?php if ( ! $serp && ! $scraper ) : ?>
				<p><?php esc_html_e( 'Search service is not configured.', 'taxocommerce-suppliers' ); ?></p>
			<?php endif; ?>
			<p><label for="tcsup-indexed-market"><?php esc_html_e( 'Search market (language-country)', 'taxocommerce-suppliers' ); ?></label> <input id="tcsup-indexed-market" type="text" maxlength="5" pattern="[a-z]{2}-[A-Z]{2}" value="<?php echo esc_attr( $market ); ?>" required /></p>
			<div id="tcsup-indexed-actions" data-limit="<?php echo esc_attr__( 'Indexed searches use the filters above. Up to five references per run and up to five API requests per reference. Narrow the filters before starting.', 'taxocommerce-suppliers' ); ?>" data-empty="<?php echo esc_attr__( 'No supplier rows match the current filters.', 'taxocommerce-suppliers' ); ?>" data-results="<?php echo esc_attr__( 'Rows', 'taxocommerce-suppliers' ); ?>" data-matches="<?php echo esc_attr__( 'Matching references', 'taxocommerce-suppliers' ); ?>" data-conflict="<?php echo esc_attr__( 'Conflicting indexed availability', 'taxocommerce-suppliers' ); ?>" data-unknown="<?php echo esc_attr__( 'Not verified', 'taxocommerce-suppliers' ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tcsup_indexed_stock' ) ); ?>" data-error="<?php echo esc_attr__( 'Server request failed.', 'taxocommerce-suppliers' ); ?>" data-invalid="<?php echo esc_attr__( 'Enter a valid inventory ID and search market.', 'taxocommerce-suppliers' ); ?>" data-busy="<?php echo esc_attr__( 'Running', 'taxocommerce-suppliers' ); ?>">
				<button type="button" class="button button-primary" data-engine="all" <?php disabled( ! $serp && ! $scraper ); ?>><?php esc_html_e( 'All configured sources', 'taxocommerce-suppliers' ); ?></button>
				<button type="button" class="button" data-engine="google" <?php disabled( ! $serp ); ?>>Google</button>
				<button type="button" class="button" data-engine="bing" <?php disabled( ! $serp ); ?>>Bing</button>
				<button type="button" class="button" data-engine="google_shopping" <?php disabled( ! $serp ); ?>>Google Shopping</button>
				<button type="button" class="button" data-engine="scraper_google" <?php disabled( ! $scraper ); ?>>ScraperAPI (Google)</button>
			</div>
			<button type="button" class="button" id="tcsup-sync-stop"><?php esc_html_e( 'Stop', 'taxocommerce-suppliers' ); ?></button>
			<pre id="tcsup-indexed-result" role="status" aria-live="polite"></pre>
		</details>
		<?php
	}
}
