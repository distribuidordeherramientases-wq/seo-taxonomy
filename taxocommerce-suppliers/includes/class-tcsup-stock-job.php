<?php
/**
 * Persistent supplier availability worker. One HTTP request per invocation.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Established plugin namespace.
final class TCSUP_Stock_Job {
	const OPTION = 'tcsup_stock_job';
	const HOOK = 'tcsup_stock_tick';
	const WATCHDOG = 'tcsup_stock_watchdog';
	const GROUP = 'taxocommerce-suppliers-stock';

	public static function boot() {
		add_action( self::HOOK, array( __CLASS__, 'tick' ), 10, 2 );
		add_action( self::WATCHDOG, array( __CLASS__, 'watchdog' ) );
		add_action( 'admin_init', array( __CLASS__, 'recover_schedule' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'interval' ) );
	}

	public static function interval( $schedules ) {
		$schedules['tcsup_stock_five_minutes'] = array( 'interval' => 300, 'display' => __( 'Every five minutes', 'taxocommerce-suppliers' ) );
		return $schedules;
	}

	public static function limits( $level ) {
		// Requests per block, minimum spacing, HTTP time budget, block rest, repeated-error rest.
		// These are ceilings, not a target request rate. No PHP worker sleeps.
		$levels = array( 1 => array( 5, 5, 20, 120, 21600 ), 2 => array( 8, 4, 25, 90, 10800 ), 3 => array( 10, 3, 30, 60, 3600 ), 4 => array( 15, 3, 40, 60, 3600 ), 5 => array( 20, 2, 45, 60, 3600 ) );
		return $levels[ max( 1, min( 5, (int) $level ) ) ];
	}

	/** Keep access-denied and rate-limit cooldowns separate from ordinary block rests. */
	private static function cooldown( $code, $consecutive, $level ) {
		$cooldown = in_array( $code, array( 401, 403 ), true ) ? 21600 : ( in_array( $code, array( 202, 429 ), true ) ? 300 : 60 );
		if ( $consecutive >= 3 ) {
			$cooldown = max( $cooldown, self::limits( $level )[4], in_array( $code, array( 202, 401, 403, 429 ), true ) ? 21600 : 0 );
		}
		return $cooldown;
	}

	/**
	 * Adapt only to verified, fast responses from the same host. Increase at a
	 * completed block boundary after 15 consecutive successes, never above the
	 * administrator's ceiling. A missing page or uncertain observation resets
	 * the streak, while throttling or slow transport reduces speed immediately.
	 * The next request always respects a real scheduling delay.
	 */
	private static function pace( &$state, $host, $code, $seconds, $confirmed, $blocked ) {
		$ceiling = max( 1, min( 5, (int) $state['level'] ) );
		$state['effective'] = max( 1, min( $ceiling, (int) $state['effective'] ) );
		$state['healthy_streak'] = max( 0, min( 15, (int) ( $state['healthy_streak'] ?? 0 ) ) );
		if ( $host !== ( $state['pace_host'] ?? '' ) ) {
			if ( ! empty( $state['pace_host'] ) ) {
				$state['effective'] = min( $state['effective'], 2 );
			}
			$state['pace_host'] = $host;
			$state['healthy_streak'] = 0;
		}
		$slow = $seconds >= 6;
		if ( $blocked || $slow ) {
			$state['effective'] = max( 1, min( 3, $state['effective'] - 1 ) );
		}
		if ( ! $blocked && ! $slow && 200 === $code && $confirmed && '' !== $host && $seconds <= 3 ) {
			$state['healthy_streak'] = min( 15, $state['healthy_streak'] + 1 );
		} else {
			$state['healthy_streak'] = 0;
		}

		++$state['batch_items'];
		$state['batch_seconds'] += $seconds;
		$limits = self::limits( $state['effective'] );
		if ( $blocked || $slow || $state['batch_items'] >= $limits[0] || $state['batch_seconds'] >= $limits[2] ) {
			$state['batch_items'] = 0;
			$state['batch_seconds'] = 0.0;
			if ( $state['healthy_streak'] >= 15 && $state['effective'] < $ceiling ) {
				++$state['effective'];
				$state['healthy_streak'] = 0;
			}
			// A promotion applies to the NEXT block, never shortening this rest.
			return $limits[3];
		}
		return $limits[1];
	}

	private static function lock_name() {
		global $wpdb;
		return 'tcsup_stock_' . substr( hash( 'sha256', DB_NAME . '|' . $wpdb->prefix ), 0, 40 );
	}

	public static function owns_lock() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Session-scoped advisory lock; fail closed if the connection changed.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_USED_LOCK(%s)=CONNECTION_ID()', self::lock_name() ) );
	}

	/** Serialize admin commands, worker and watchdog across PHP processes. */
	public static function locked( $callback ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic, nonblocking database lock; releases on connection close.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ) ) {
			return new WP_Error( 'busy' );
		}
		try {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return $callback();
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Release only our session's advisory lock.
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
		}
	}

	public static function state() {
		$state = get_option( self::OPTION, false );
		return is_array( $state ) && isset( $state['token'], $state['step'], $state['status'] ) ? $state : array();
	}

	private static function save( $state ) {
		if ( ! self::owns_lock() ) {
			throw new RuntimeException( 'lost_lock' );
		}
		$state['updated'] = time();
		if ( ! update_option( self::OPTION, $state, false ) && self::state() !== $state ) {
			throw new RuntimeException( 'checkpoint_failed' );
		}
		return $state;
	}

	private static function active( $state ) {
		return in_array( $state['status'] ?? '', array( 'running', 'waiting' ), true );
	}

	private static function ensure_watchdog() {
		if ( ! wp_next_scheduled( self::WATCHDOG ) ) {
			wp_schedule_event( time() + 300, 'tcsup_stock_five_minutes', self::WATCHDOG );
		}
		// AS is an independent recovery route when WP-Cron is delayed.
		if ( function_exists( 'as_schedule_recurring_action' ) && function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::WATCHDOG, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + 300, 300, self::WATCHDOG, array(), self::GROUP, true );
		}
		return (bool) wp_next_scheduled( self::WATCHDOG ) || ( function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( self::WATCHDOG, array(), self::GROUP ) );
	}

	public static function recover_schedule() {
		$state = self::state();
		if ( self::active( $state ) && ! wp_next_scheduled( self::WATCHDOG ) ) {
			self::ensure_watchdog();
		}
	}

	public static function deactivate() {
		wp_unschedule_hook( self::HOOK );
		wp_clear_scheduled_hook( self::WATCHDOG );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
			as_unschedule_all_actions( self::WATCHDOG, array(), self::GROUP );
		}
	}

	private static function schedule( $state ) {
		$args = array( $state['token'], (int) $state['step'] );
		$due = min( time() + DAY_IN_SECONDS, max( time() + 1, (int) $state['due'] ) );
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( as_has_scheduled_action( self::HOOK, $args, self::GROUP ) || as_schedule_single_action( $due, self::HOOK, $args, self::GROUP, true ) ) {
				return true;
			}
		}
		return (bool) wp_next_scheduled( self::HOOK, $args ) || (bool) wp_schedule_single_event( $due, self::HOOK, $args );
	}

	private static function initialise( $state ) {
		$state['scope'] = $state['scope'] ?? array();
		if ( isset( $state['scope']['cluster'] ) ) {
			$scope = $state['scope'];
			$state['scope'] = TCSUP_URL_Sync::scope( $scope['object_id'], $scope['sku'], $scope['cluster'], $scope['primary'], $scope['secondary'], $scope['category'] );
		}
		$state['queue'] = TCSUP_Stock_Store::provider_queue( $state['supplier'], $state['country'], $state['id'], $state['scope'], ! empty( $state['read_only'] ) );
		$state['total'] = array_sum( array_column( $state['queue'], 'total' ) );
		$state['processed'] = 0;
		$state['counts'] = array();
		$state['woo_counts'] = array();
		$state['price_counts'] = array();
		$state['discovery'] = array();
		$state['position'] = 0;
		$state['batch_items'] = 0;
		$state['batch_seconds'] = 0.0;
		$state['effective'] = max( 1, min( 2, (int) $state['level'] ) );
		$state['pace_host'] = '';
		$state['healthy_streak'] = 0;
		$state['pending'] = null;
		$state['status'] = 'running';
		$state['error'] = '';
		$state['started'] = time();
		return $state;
	}

	public static function command( $operation, $filters = array() ) {
		try {
			return self::locked( static function () use ( $operation, $filters ) {
				return self::command_locked( $operation, $filters, get_current_user_id() );
			} );
		} catch ( Throwable $exception ) {
			return new WP_Error( 'stock_job_error' );
		}
	}

	/** The catalogue dispatcher already holds the installation worker lock. */
	public static function start_scheduled( $filters, $owner ) {
		if ( ! self::owns_lock() || ! user_can( $owner, TCSUP_Admin::capability() ) ) {
			return new WP_Error( 'permission' );
		}
		return self::command_locked( 'start', $filters, $owner );
	}

	private static function command_locked( $operation, $filters, $owner ) {
		$state = self::state();
		if ( 'start' === $operation ) {
			if ( empty( $filters['read_only'] ) && ! empty( $filters['woo'] ) && ( '' === $filters['supplier'] || ! user_can( $owner, 'manage_woocommerce' ) ) ) {
				return new WP_Error( 'invalid_operation' );
			}
			if ( self::active( $state ) || 'paused' === ( $state['status'] ?? '' ) ) {
				return new WP_Error( 'busy' );
			}
			if ( ! self::ensure_watchdog() ) {
				return new WP_Error( 'scheduler' );
			}
			$state = self::initialise( array(
				'token' => wp_generate_uuid4(), 'step' => 1, 'supplier' => $filters['supplier'], 'country' => $filters['country'], 'id' => $filters['id'],
				'level' => $filters['level'], 'repeat' => empty( $filters['read_only'] ) && $filters['repeat'], 'woo' => empty( $filters['read_only'] ) && ! empty( $filters['woo'] ), 'read_only' => ! empty( $filters['read_only'] ), 'scope' => $filters['scope'] ?? array(), 'owner' => (int) $owner, 'due' => time() + 1,
				'catalog_plan' => $filters['catalog_plan'] ?? array(),
				'hosts' => array_filter( $state['hosts'] ?? array(), static function ( $until ) { return $until > time(); } ),
				'recent' => array_slice( $state['recent'] ?? array(), -100 ),
				'cycles' => array_slice( $state['cycles'] ?? array(), -30 ),
			) );
		} elseif ( 'pause' === $operation && self::active( $state ) ) {
			$state['paused_from'] = $state['status'];
			$state['status'] = 'paused';
		} elseif ( 'resume' === $operation && 'paused' === ( $state['status'] ?? '' ) ) {
			if ( ! self::ensure_watchdog() ) {
				return new WP_Error( 'scheduler' );
			}
			$state['status'] = $state['paused_from'] ?? 'running';
			$state['owner'] = get_current_user_id();
			$state['due'] = max( time() + 1, (int) $state['due'] );
			$state['error'] = '';
		} elseif ( 'stop' === $operation && ( self::active( $state ) || 'paused' === ( $state['status'] ?? '' ) ) ) {
			$state['status'] = 'stopped';
			$state['repeat'] = false;
			$state['pending'] = null;
		} else {
			return new WP_Error( 'invalid_operation' );
		}
		// Do not change the in-flight marker on pause/resume. Old callbacks are harmless.
		$state = self::save( $state );
		if ( self::active( $state ) ) {
			self::schedule( $state );
		}
		return $state;
	}

	public static function watchdog() {
		try {
			self::locked( static function () {
				$state = self::state();
				if ( self::active( $state ) ) {
					// The same checkpoint/marker is retained if a worker was interrupted.
					if ( time() >= (int) $state['due'] ) {
						self::advance( $state );
					} else {
						self::schedule( $state );
					}
				}
			} );
		} catch ( Throwable $exception ) {
			// A later watchdog can retry the last persisted checkpoint.
		}
	}

	public static function tick( $token, $step ) {
		try {
			self::locked( static function () use ( $token, $step ) {
				$state = self::state();
				if ( ! self::active( $state ) || $token !== $state['token'] || (int) $step !== (int) $state['step'] || time() < (int) $state['due'] ) {
					return;
				}
				self::advance( $state );
			} );
		} catch ( Throwable $exception ) {
			// No cursor is advanced on an unexpected failure.
		}
	}

	private static function next( $state, $delay ) {
		++$state['step'];
		$state['due'] = time() + max( 1, (int) $delay );
		$state = self::save( $state );
		if ( self::active( $state ) ) {
			self::schedule( $state );
		}
	}

	private static function pressure() {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		return $limit > 0 && memory_get_usage( true ) > 0.75 * $limit;
	}

	public static function retry_after( $value, $now ) {
		$value = trim( (string) $value );
		if ( ctype_digit( $value ) ) {
			return (float) $value >= PHP_INT_MAX - $now - 1 ? PHP_INT_MAX - 1 : $now + (int) $value;
		}
		$date = '' !== $value ? strtotime( $value ) : false;
		return false !== $date ? max( $now, $date ) : $now;
	}

	/** Shared direct transport, invoked only under the worker's installation lock. */
	public static function observe( $row, $discover = false ) {
		if ( ! self::owns_lock() ) {
			throw new RuntimeException( 'lost_lock' );
		}
		$started = gmdate( 'Y-m-d H:i:s' );
		$url = trim( (string) ( $row['url_origen'] ?: $row['url_canonica'] ) );
		$result = TCSUP_Stock_Adapter::result( 'error', 0, 'invalid_url' );
		$retry = 0;
		$candidate = array();
		$diagnostic = array( 'bytes' => null, 'content_type' => '', 'transport_code' => '' );
		if ( wp_http_validate_url( $url ) ) {
			$response = wp_safe_remote_get( $url, array( 'timeout' => 8, 'redirection' => 0, 'limit_response_size' => 1048576, 'cookies' => array(), 'user-agent' => 'TaxoCommerce Suppliers/' . TAXOCOMMERCE_SUPPLIERS_VERSION . ' (availability checker)' ) );
			if ( is_wp_error( $response ) ) {
				$result = TCSUP_Stock_Adapter::result( 'error', 0, 'request_error' );
				$diagnostic['transport_code'] = substr( sanitize_key( $response->get_error_code() ), 0, 64 );
			} else {
				$code = (int) wp_remote_retrieve_response_code( $response );
				$retry_header = wp_remote_retrieve_header( $response, 'retry-after' );
				$retry = is_scalar( $retry_header ) && '' !== (string) $retry_header ? self::retry_after( $retry_header, time() ) : 0;
				$body = wp_remote_retrieve_body( $response );
				$diagnostic['bytes'] = strlen( $body );
				$type_header = wp_remote_retrieve_header( $response, 'content-type' );
				$type = is_scalar( $type_header ) ? strtolower( trim( explode( ';', (string) $type_header )[0] ) ) : '';
				if ( strlen( $type ) <= 100 && preg_match( '~^[a-z0-9.+-]+/[a-z0-9.+-]+$~D', $type ) ) {
					$diagnostic['content_type'] = $type;
				}
				if ( 200 === $code && strlen( $body ) < 1048576 ) {
					$adapter = new TCSUP_Stock_Adapter();
					if ( $discover ) {
						$candidate = $adapter->discover( $body, $url );
					}
					$result = $adapter->observe( $body, $discover ? $candidate : $row );
					if ( ! $discover && TCSUP_Stock_Adapter::confirmed( $result ) && TCSUP_Stock_Store::shared_identity( $row, $result ) ) {
						$result['availability']['status'] = 'ambiguous';
						$result['meta']['error_code'] = 'shared_identity';
						$result['preview']['identity'] = 'unverified';
					}
				} else {
					$result = TCSUP_Stock_Adapter::result( 'error', $code, 200 === $code ? 'response_limit' : ( 202 === $code ? 'http_202' : 'http_error' ) );
				}
			}
		}
		$result['meta']['observed_at'] = $started;
		return array( 'result' => $result, 'retry' => $retry, 'diagnostic' => $diagnostic, 'candidate' => $candidate );
	}

	/** One provider/cursor selected per invocation; no unbounded per-row loops. */
	private static function advance( $state ) {
		try {
			if ( ! user_can( (int) $state['owner'], TCSUP_Admin::capability() ) ) {
				throw new RuntimeException( 'permission' );
			}
			if ( 'waiting' === $state['status'] ) {
				$state = self::save( self::initialise( $state ) );
			}
			if ( is_array( $state['pending'] ) ) {
				self::finish_pending( $state );
				return;
			}
			if ( self::pressure() ) {
				$state['effective'] = max( 1, $state['effective'] - 1 );
				$state['healthy_streak'] = 0;
				$state['batch_items'] = 0;
				$state['batch_seconds'] = 0.0;
				// Memory pressure keeps the previous conservative rests, not the new ordinary pacing.
				$rests = array( 1 => 600, 2 => 300, 3 => 180, 4 => 120, 5 => 60 );
				self::next( $state, $rests[ $state['effective'] ] );
				return;
			}
			$now = time();
			$count = count( $state['queue'] );
			$index = null;
			$earliest = PHP_INT_MAX;
			for ( $offset = 0; $offset < $count; ++$offset ) {
				$i = ( $state['position'] + $offset ) % $count;
				$provider = $state['queue'][ $i ];
				if ( $provider['done'] ) {
					continue;
				}
				if ( $provider['until'] <= $now ) {
					$index = $i;
					break;
				}
				$earliest = min( $earliest, $provider['until'] );
			}
			if ( null === $index ) {
				if ( PHP_INT_MAX !== $earliest ) {
					self::next( $state, max( 1, $earliest - $now ) );
				} else {
					if ( ! empty( $state['catalog_plan']['search'] ) && 'none' !== $state['catalog_plan']['search'] && empty( $state['discovery']['done'] ) ) {
						self::advance_discovery( $state );
						return;
					}
					$state['status'] = $state['repeat'] ? 'waiting' : 'completed';
					$state['finished'] = $now;
					$cycles = $state['cycles'] ?? array();
					$cycles[] = array(
						'supplier' => $state['supplier'], 'country' => $state['country'], 'id' => $state['id'], 'scope' => $state['scope'] ?? array(),
						'mode' => ! empty( $state['read_only'] ) ? 'preview' : ( ! empty( $state['woo'] ) ? 'woo' : 'inventory' ),
						'started' => (int) $state['started'], 'finished' => $now, 'total' => (int) $state['total'], 'processed' => (int) $state['processed'],
						'counts' => $state['counts'], 'woo_counts' => $state['woo_counts'] ?? array(),
						'catalog_plan' => $state['catalog_plan']['id'] ?? '', 'token' => $state['token'],
						'price_counts' => $state['price_counts'] ?? array(), 'discovery' => $state['discovery']['counts'] ?? array(),
						'discovery_sources' => $state['discovery']['sources'] ?? array(),
						'discovery_events' => $state['discovery']['events'] ?? array(),
						'next_cycle' => ! empty( $state['repeat'] ) ? $now + DAY_IN_SECONDS : 0,
					);
					$state['cycles'] = array_slice( $cycles, -30 );
					self::next( $state, DAY_IN_SECONDS );
				}
				return;
			}
			$provider = $state['queue'][ $index ];
			$row = TCSUP_Stock_Store::next_row( $provider, $state['country'], $state['id'], $state['scope'] ?? array(), ! empty( $state['read_only'] ) );
			if ( ! $row ) {
				$state['queue'][ $index ]['done'] = true;
				self::next( $state, 1 );
				return;
			}
			$host = strtolower( (string) wp_parse_url( (string) ( $row['url_origen'] ?: $row['url_canonica'] ), PHP_URL_HOST ) );
			if ( '' !== $host && ( $state['hosts'][ $host ] ?? 0 ) > $now ) {
				$state['queue'][ $index ]['until'] = $state['hosts'][ $host ];
				self::next( $state, 1 );
				return;
			}
			$begin = microtime( true );
			$observation = self::observe( $row );
			$state['pending'] = array( 'index' => $index, 'row' => $row, 'result' => $observation['result'], 'retry' => $observation['retry'], 'diagnostic' => $observation['diagnostic'], 'host' => $host, 'seconds' => microtime( true ) - $begin );
			// Persist the result before the commercial write; retry uses the same marker.
			$state = self::save( $state );
			self::finish_pending( $state );
		} catch ( Throwable $exception ) {
			if ( self::owns_lock() ) {
				$current = self::state();
				$current['paused_from'] = $current['status'];
				$current['status'] = 'paused';
				$current['error'] = 'stock_job_error';
				self::save( $current );
			}
		}
	}

	/** Discovery is a phase of this same worker, never a parallel crawler. */
	private static function advance_discovery( $state ) {
		$plan = $state['catalog_plan'];
		$discovery = $state['discovery'];
		$engines = 'both' === $plan['search'] ? array( 'google', 'bing' ) : array( $plan['search'] );
		$discovery += array( 'sources' => array(), 'urls' => array(), 'cursor' => 0, 'counts' => array(), 'done' => false );
		foreach ( $engines as $engine ) {
			if ( isset( $discovery['sources'][ $engine ] ) ) {
				continue;
			}
			// Reserve the paid request before sending it: an interruption cannot silently spend again.
			$discovery['sources'][ $engine ] = array( 'status' => 'reserved', 'http' => 0, 'search_date' => '', 'candidates' => 0 );
			$state['discovery'] = $discovery;
			$state = self::save( $state );
			$source = TCSUP_Indexed_Stock::catalog_discover( $plan['host'], $engine, $plan['market'], $plan['keywords'] );
			$selected_urls = array_slice( $source['urls'], 0, 'both' === $plan['search'] ? 10 : 20 );
			$discovery['urls'] = array_slice( array_values( array_unique( array_merge( $discovery['urls'], $selected_urls ) ) ), 0, 20 );
			$discovery['sources'][ $engine ] = array( 'status' => $source['status'], 'http' => $source['http'], 'search_date' => $source['search_date'], 'candidates' => count( $source['urls'] ) );
			$state['discovery'] = $discovery;
			self::next( $state, 1 );
			return;
		}
		if ( $discovery['cursor'] >= count( $discovery['urls'] ) ) {
			$discovery['done'] = true;
			$state['discovery'] = $discovery;
			self::next( $state, 1 );
			return;
		}
		$url = $discovery['urls'][ $discovery['cursor'] ];
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( ( $state['hosts'][ $host ] ?? 0 ) > time() || ( $state['hosts'][ $plan['host'] ] ?? 0 ) > time() || ( $state['hosts'][ 'www.' . $plan['host'] ] ?? 0 ) > time() ) {
			$discovery['counts']['deferred'] = count( $discovery['urls'] ) - $discovery['cursor'];
			$discovery['done'] = true;
			$state['discovery'] = $discovery;
			self::next( $state, 1 );
			return;
		}
		// A persisted reservation is visible even if the request or insertion is interrupted.
		++$discovery['cursor'];
		$discovery['counts']['reserved'] = (int) ( $discovery['counts']['reserved'] ?? 0 ) + 1;
		$state['discovery'] = $discovery;
		$state = self::save( $state );
		$outcome = 'existing';
		$delay = self::limits( $state['effective'] )[1];
		if ( ! TCSUP_Catalog_Automation::known_url( $plan['supplier'], $url ) ) {
			$begin = microtime( true );
			$observed = self::observe( array( 'url_origen' => $url, 'url_canonica' => $url ), true );
			$seconds = microtime( true ) - $begin;
			$http = (int) $observed['result']['meta']['http_status'];
			$blocked = in_array( $http, array( 202, 401, 403, 429 ), true ) || $http >= 500 || 0 === $http || (int) $observed['retry'] > time();
			$confirmed = ! empty( $observed['candidate'] ) && TCSUP_Stock_Adapter::confirmed( $observed['result'] );
			$delay = self::pace( $state, $host, $http, $seconds, $confirmed, $blocked );
			if ( $blocked ) {
				// Stop this discovery cycle after a blocked/failed direct request, and keep host backoff.
				$until = max( time() + self::cooldown( $http, 1, $state['effective'] ), (int) $observed['retry'] );
				$state['hosts'][ $host ] = $until;
				$discovery['counts']['deferred'] = count( $discovery['urls'] ) - $discovery['cursor'];
				$discovery['done'] = true;
				$outcome = 'blocked';
			} elseif ( 200 !== $http || ! $observed['candidate'] || ! TCSUP_Stock_Adapter::confirmed( $observed['result'] ) ) {
				$outcome = 'unverified';
			} else {
				$outcome = TCSUP_Catalog_Automation::insert_pending( $plan, $observed['candidate'], $observed['result'] );
			}
		}
		--$discovery['counts']['reserved'];
		$discovery['counts'][ $outcome ] = (int) ( $discovery['counts'][ $outcome ] ?? 0 ) + 1;
		$discovery['last'] = array( 'url' => $url, 'outcome' => $outcome, 'checked' => gmdate( 'c' ) );
		$discovery['events'][] = $discovery['last'];
		$state['discovery'] = $discovery;
		self::next( $state, $delay );
	}

	private static function finish_pending( $state ) {
		$pending = $state['pending'];
		$row = $pending['row'];
		$result = $pending['result'];
		$index = $pending['index'];
		$marker = $state['token'] . ':' . $state['step'];
		if ( ! self::owns_lock() ) {
			throw new RuntimeException( 'lost_lock' );
		}
		$read_only = ! empty( $state['read_only'] );
		$prices = array();
		$price_outcome = 'not_requested';
		if ( ! $read_only && ! empty( $state['catalog_plan']['price_basis'] ) && 'none' !== $state['catalog_plan']['price_basis'] ) {
			$pricing = TCSUP_Catalog_Automation::price_host_matches( $row, $state['catalog_plan']['host'] ) ? TCSUP_Catalog_Automation::price_changes( $row, $result, $state['catalog_plan']['price_basis'] ) : array( 'status' => 'unverified_host', 'changes' => array() );
			$prices = $pricing['changes'];
			$price_outcome = $pricing['status'];
			if ( $prices && ! TCSUP_Price_History::capture( (int) $row['id'], 'baseline' ) ) {
				$prices = array();
				$price_outcome = 'history_error';
			}
		}
		$applied = $read_only || TCSUP_Stock_Store::apply( $row, $result, $marker, $prices );
		if ( $prices ) {
			$price_outcome = ! $applied ? 'conflict' : ( TCSUP_Price_History::capture( (int) $row['id'], 'catalog_auto' ) ? 'updated' : 'history_error' );
		}
		if ( 'not_requested' !== $price_outcome ) {
			$state['price_counts'][ $price_outcome ] = (int) ( $state['price_counts'][ $price_outcome ] ?? 0 ) + 1;
		}
		$status = $applied ? $result['availability']['status'] : 'conflict';
		$woo = 'not_requested';
		if ( ! $read_only && ! empty( $state['woo'] ) ) {
			$woo = $applied ? TCSUP_Stock_Woo::sync( $row, $result, $marker, (int) $state['owner'] ) : 'conflict';
			if ( $applied && ! TCSUP_Stock_Store::record_woo_result( $row, $result, $marker, $woo ) ) {
				$woo = 'conflict';
			}
			$state['woo_counts'][ $woo ] = (int) ( $state['woo_counts'][ $woo ] ?? 0 ) + 1;
		}
		$state['counts'][ $status ] = (int) ( $state['counts'][ $status ] ?? 0 ) + 1;
		++$state['processed'];
		$state['queue'][ $index ]['cursor'] = (int) $row['id'];
		$state['position'] = ( $index + 1 ) % count( $state['queue'] );
		$state['hosts'] = array_filter( $state['hosts'], static function ( $until ) { return $until > time(); } );
		$code = (int) $result['meta']['http_status'];
		$blocked = in_array( $code, array( 202, 401, 403, 429 ), true ) || ( $code >= 500 && $code < 600 ) || (int) $pending['retry'] > time() || ( 0 === $code && 'request_error' === $result['meta']['error_code'] );
		$state['queue'][ $index ]['errors'] = $blocked ? $state['queue'][ $index ]['errors'] + 1 : 0;
		$previous_level = $state['effective'];
		$delay = self::pace( $state, $pending['host'], $code, $pending['seconds'], $applied && TCSUP_Stock_Adapter::confirmed( $result ), $blocked );
		if ( $blocked ) {
			$cooldown = max( self::cooldown( $code, $state['queue'][ $index ]['errors'], $previous_level ), self::cooldown( $code, $state['queue'][ $index ]['errors'], $state['effective'] ) );
			$until = max( (int) $pending['retry'], time() + $cooldown );
			$state['queue'][ $index ]['until'] = $until;
			if ( '' !== $pending['host'] ) {
				$state['hosts'][ $pending['host'] ] = $until;
			}
		}
		$state['last'] = array(
			'id' => (int) $row['id'], 'supplier' => $row['proveedor'], 'sku' => $row['sku'], 'market' => $row['pais_origen'],
			'status' => $status, 'http' => $code, 'checked' => $result['meta']['observed_at'], 'woo_result' => $woo, 'object_id' => (int) $row['object_id'],
			'error' => $applied ? $result['meta']['error_code'] : 'conflict',
			'seconds' => round( (float) $pending['seconds'], 3 ),
			'host' => (string) $pending['host'],
			'retry_after' => (int) $pending['retry'],
			'deferred_until' => $blocked ? (int) $state['queue'][ $index ]['until'] : 0,
			'response' => $pending['diagnostic'] ?? array(),
			'mode' => $read_only ? 'preview' : ( ! empty( $state['woo'] ) ? 'woo' : 'inventory' ),
			'product' => (string) ( $row['nombre'] ?? $row['sku'] ),
			'preview' => $result['preview'] ?? array(),
			'price_result' => $price_outcome,
			'effective_level' => $state['effective'],
			'next_delay' => $delay,
		);
		// Checkpoint replay commits the same event at most once. Do not retain response bodies, headers or URLs.
		$recent = $state['recent'] ?? array();
		$recent[] = $state['last'];
		$state['recent'] = array_slice( $recent, -100 );
		$state['pending'] = null;
		self::next( $state, $delay );
	}
}
