<?php
/**
 * Browser-owned visitor memory and bounded, non-identifying session totals.
 * @package TaxoCommerceCustomers
 */
defined( 'ABSPATH' ) || exit;

final class TCCUST_Visitors {
	const OPTION = 'tccust_visitor_settings';
	const COOKIE = 'tccust_visit';
	const CHOICE = 'tccust_visitor_choice';
	const DAYS = 90;
	const IDLE = 1800;

	public static function boot() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'wp_footer', array( __CLASS__, 'controls' ), 35 );
		add_action( 'wp_ajax_tccust_visitor_count', array( __CLASS__, 'count_session' ) );
		add_action( 'wp_ajax_nopriv_tccust_visitor_count', array( __CLASS__, 'count_session' ) );
		add_action( 'admin_post_tccust_visitor_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_tccust_visitor_reset', array( __CLASS__, 'reset' ) );
	}

	public static function settings() {
		return wp_parse_args( (array) get_option( self::OPTION, array() ), array(
			'enabled' => false, 'ever_enabled' => false, 'revision' => 1,
			'insights_revision' => 0, 'policy' => '',
		) );
	}

	/** Optional adapter only; no required TaxoCommerce plugin. */
	public static function insights_revision() {
		if ( class_exists( 'TaxoCommerce_Insights_Consent', false )
			&& is_callable( array( 'TaxoCommerce_Insights_Consent', 'active' ) )
			&& is_callable( array( 'TaxoCommerce_Insights_Consent', 'settings' ) )
			&& TaxoCommerce_Insights_Consent::active()
			&& function_exists( 'taxocommerce_insights_has_consent' ) ) {
			$settings = TaxoCommerce_Insights_Consent::settings();
			return max( 1, (int) ( $settings['revision'] ?? 0 ) );
		}
		return 0;
	}

	public static function mode( $settings = null ) {
		$settings = null === $settings ? self::settings() : $settings;
		if ( empty( $settings['enabled'] ) || empty( $settings['policy'] ) ) {
			return 'off';
		}
		$revision = self::insights_revision();
		if ( $revision > 0 ) {
			return $revision === (int) $settings['insights_revision'] ? 'insights' : 'paused';
		}
		// Do not bypass an unknown consent manager. The CRM remains usable.
		if ( function_exists( 'wp_has_consent' ) || ! empty( $settings['insights_revision'] ) ) {
			return 'paused';
		}
		return 'standalone';
	}

	private static function scope( $settings, $mode ) {
		return ( 'insights' === $mode ? 'i-' : 's-' ) . (int) $settings['revision']
			. ( 'insights' === $mode ? '-' . (int) $settings['insights_revision'] : '' );
	}

	private static function cookie( $name ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Exact bounded grammar is checked by the callers; sanitizing could change an invalid choice into a grant.
		return isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ? rawurldecode( wp_unslash( $_COOKIE[ $name ] ) ) : '';
	}

	private static function permissions( $settings, $mode ) {
		$deny = array( 'memory' => false, 'statistics' => false );
		if ( 'insights' === $mode ) {
			$memory = ! isset( $_COOKIE['tci_consent_pending'] ) && (bool) taxocommerce_insights_has_consent( 'preferences' );
			return array( 'memory' => $memory, 'statistics' => $memory && (bool) taxocommerce_insights_has_consent( 'statistics' ) );
		}
		if ( 'standalone' !== $mode ) {
			return $deny;
		}
		$value = self::cookie( self::CHOICE );
		$parts = explode( '|', $value );
		if ( strlen( $value ) > 80 || 4 !== count( $parts ) || '1' !== $parts[0]
			|| self::scope( $settings, $mode ) !== $parts[1] || ! in_array( $parts[2], array( '0', '1' ), true )
			|| ! in_array( $parts[3], array( '0', '1' ), true ) ) {
			return $deny;
		}
		return array( 'memory' => '1' === $parts[2], 'statistics' => '1' === $parts[2] && '1' === $parts[3] );
	}

	/** Read-only current-browser summary; never a customer lookup or authentication token. */
	public static function snapshot() {
		$settings = self::settings();
		$mode = self::mode( $settings );
		if ( ! self::permissions( $settings, $mode )['memory'] ) {
			return null;
		}
		$value = self::cookie( self::COOKIE );
		$parts = explode( '|', $value );
		if ( strlen( $value ) > 120 || 6 !== count( $parts ) || '1' !== $parts[0]
			|| self::scope( $settings, $mode ) !== $parts[1]
			|| ! preg_match( '/\A[0-9]{1,10}\z/D', $parts[2] )
			|| ! preg_match( '/\A[0-9]{1,10}\z/D', $parts[3] )
			|| ! preg_match( '/\A[0-9]{1,7}\z/D', $parts[4] )
			|| ! in_array( $parts[5], array( '0', '1' ), true ) ) {
			return null;
		}
		$first = (int) $parts[2];
		$last = (int) $parts[3];
		$visits = (int) $parts[4];
		$now = time();
		if ( $first <= 0 || $first > $last || $last > $now + 120 || $last < $now - self::DAYS * DAY_IN_SECONDS
			|| $visits < 1 || $visits > 1000000 ) {
			return null;
		}
		return array( 'first_seen' => $first, 'last_seen' => $last, 'sessions' => $visits,
			'returning' => $visits > 1, 'reported' => '1' === $parts[5] );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'taxocommerce_visitor_daily';
	}

	public static function table_exists() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check only in admin.
		return self::table() === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::table() ) ) );
	}

	private static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE {$table} (
			slot tinyint unsigned NOT NULL,
			visit_day date NOT NULL,
			new_sessions bigint unsigned NOT NULL DEFAULT 0,
			return_sessions bigint unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (slot)
		) {$charset};" );
		return self::table_exists();
	}

	public static function assets() {
		$settings = self::settings();
		if ( is_admin() || is_feed() || ( empty( $settings['enabled'] ) && empty( $settings['ever_enabled'] ) ) ) {
			return;
		}
		$mode = self::mode( $settings );
		wp_enqueue_script( 'tccust-visitors', TCCUST_URL . 'assets/visitors.js', array(), TCCUST_VERSION, true );
		wp_add_inline_script( 'tccust-visitors', 'window.tccustVisitorConfig=' . wp_json_encode( array(
			'mode' => $mode,
			'scope' => self::scope( $settings, $mode ),
			'insightsRevision' => (int) $settings['insights_revision'],
			'cookie' => self::COOKIE,
			'choice' => self::CHOICE,
			'days' => self::DAYS,
			'idle' => self::IDLE,
			'product' => is_singular( 'product' ) ? absint( get_queried_object_id() ) : 0,
			'category' => is_tax( 'product_cat' ) ? absint( get_queried_object_id() ) : 0,
			'endpoint' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'tccust_visitor_count' ),
			'savedText' => __( 'Visitor settings saved.', 'taxocommerce-customers' ),
			'clearedText' => __( 'Browsing memory cleared.', 'taxocommerce-customers' ),
			'errorText' => __( 'The browser could not save your choices.', 'taxocommerce-customers' ),
		), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	public static function controls() {
		$settings = self::settings();
		$mode = self::mode( $settings );
		if ( ! in_array( $mode, array( 'insights', 'standalone' ), true ) ) {
			return;
		}
		// Site-wide markup only: never render one visitor's state into a shared cache.
		echo '<details id="tccust-visitor-controls" hidden><summary>' . esc_html__( 'Browsing memory', 'taxocommerce-customers' ) . '</summary>';
		echo '<p>' . esc_html__( 'Remember recent products and categories in this browser for up to 90 days. The browser visit counter expires after 90 days of inactivity. No individual browsing history is stored on our server.', 'taxocommerce-customers' ) . '</p>';
		if ( 'standalone' === $mode ) {
			echo '<label><input id="tccust-visitor-memory" type="checkbox"> ' . esc_html__( 'Remember my browsing', 'taxocommerce-customers' ) . '</label><br>';
			echo '<label><input id="tccust-visitor-statistics" type="checkbox"> ' . esc_html__( 'Share aggregate return-visit statistics', 'taxocommerce-customers' ) . '</label><br>';
			echo '<button id="tccust-visitor-save" type="button">' . esc_html__( 'Save choices', 'taxocommerce-customers' ) . '</button> ';
		} else {
			echo '<p>' . esc_html__( 'Manage permissions in the site cookie preferences. Return-visit statistics require both preferences and statistics consent.', 'taxocommerce-customers' ) . '</p>';
		}
		echo '<button id="tccust-visitor-clear" type="button">' . esc_html__( 'Clear browsing memory', 'taxocommerce-customers' ) . '</button>';
		echo '<p id="tccust-visitor-status" role="status" aria-live="polite"></p>';
		echo '<p><a href="' . esc_url( $settings['policy'] ) . '">' . esc_html__( 'Privacy policy', 'taxocommerce-customers' ) . '</a></p></details>';
	}

	/** One best-effort report per opted-in browser session; no server visitor identifier. */
	public static function count_session() {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			wp_send_json_error( array( 'reason' => 'method' ), 405 );
		}
		check_ajax_referer( 'tccust_visitor_count', 'nonce' );
		$settings = self::settings();
		$mode = self::mode( $settings );
		if ( ! self::permissions( $settings, $mode )['statistics'] ) {
			wp_send_json_error( array( 'reason' => 'consent' ), 403 );
		}
		$snapshot = self::snapshot();
		if ( ! $snapshot || ! $snapshot['reported'] || abs( time() - $snapshot['last_seen'] ) > 300 ) {
			wp_send_json_error( array( 'reason' => 'session' ), 400 );
		}
		$now = time();
		$day = gmdate( 'Y-m-d', $now );
		$slot = (int) floor( $now / DAY_IN_SECONDS ) % self::DAYS;
		$new = $snapshot['returning'] ? 0 : 1;
		$returning = 1 - $new;
		global $wpdb;
		// Exactly 90 rotating UTC-day slots, no raw events, no cron. One atomic increment.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Private bounded aggregate table.
		$result = $wpdb->query( $wpdb->prepare(
			'INSERT INTO %i (slot,visit_day,new_sessions,return_sessions) VALUES (%d,%s,%d,%d)
			ON DUPLICATE KEY UPDATE new_sessions=IF(visit_day=VALUES(visit_day),LEAST(new_sessions+VALUES(new_sessions),1000000),VALUES(new_sessions)),
			return_sessions=IF(visit_day=VALUES(visit_day),LEAST(return_sessions+VALUES(return_sessions),1000000),VALUES(return_sessions)),visit_day=VALUES(visit_day)',
			self::table(), $slot, $day, $new, $returning
		) );
		if ( false === $result ) {
			wp_send_json_error( array( 'reason' => 'database' ), 503 );
		}
		wp_send_json_success();
	}

	public static function totals() {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- On-demand aggregate report, maximum 90 rows.
		$row = $wpdb->get_row( $wpdb->prepare(
			'SELECT COALESCE(SUM(new_sessions),0) AS new_sessions,COALESCE(SUM(return_sessions),0) AS return_sessions FROM %i WHERE visit_day BETWEEN %s AND %s',
			self::table(), gmdate( 'Y-m-d', time() - 29 * DAY_IN_SECONDS ), gmdate( 'Y-m-d' )
		), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return null;
		}
		$new = (int) $row['new_sessions'];
		$returning = (int) $row['return_sessions'];
		return array( 'new' => $new, 'returning' => $returning, 'total' => $new + $returning );
	}

	private static function admin_guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change visitor settings.', 'taxocommerce-customers' ) );
		}
		check_admin_referer( $action );
	}

	private static function redirect( $status ) {
		wp_safe_redirect( add_query_arg( 'visitor_notice', $status, admin_url( 'admin.php?page=taxocommerce-customers&tab=visitors' ) ) );
		exit;
	}

	public static function save() {
		self::admin_guard( 'tccust_visitor_save' );
		$old = self::settings();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Capability and action nonce checked above.
		$enabled = ! empty( $_POST['enabled'] );
		$reviewed = ! empty( $_POST['reviewed'] );
		$policy = isset( $_POST['policy'] ) && is_string( $_POST['policy'] ) ? esc_url_raw( wp_unslash( $_POST['policy'] ), array( 'https' ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( $enabled && ( ! $reviewed || ! $policy || 'https' !== wp_parse_url( $policy, PHP_URL_SCHEME ) || ! wp_parse_url( $policy, PHP_URL_HOST ) ) ) {
			self::redirect( 'review' );
		}
		if ( $enabled && ! self::install() ) {
			self::redirect( 'database' );
		}
		$next = array( 'enabled' => $enabled, 'ever_enabled' => $enabled || ! empty( $old['ever_enabled'] ),
			'revision' => (int) $old['revision'], 'insights_revision' => $enabled ? self::insights_revision() : 0, 'policy' => $policy );
		if ( (bool) $old['enabled'] !== $enabled || $old['policy'] !== $policy || (int) $old['insights_revision'] !== $next['insights_revision'] ) {
			$next['revision']++;
		}
		update_option( self::OPTION, $next, true );
		self::redirect( 'saved' );
	}

	public static function reset() {
		self::admin_guard( 'tccust_visitor_reset' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by admin_guard above.
		if ( empty( $_POST['confirm_reset'] ) ) { self::redirect( 'review' ); }
		global $wpdb;
		if ( self::table_exists() ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit administrator reset of aggregate counters only.
			$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE slot BETWEEN %d AND %d', self::table(), 0, self::DAYS - 1 ) );
			if ( false === $result ) { self::redirect( 'database' ); }
		}
		self::redirect( 'reset' );
	}

	public static function admin() {
		TCCUST_Admin::guard();
		$settings = self::settings();
		$mode = self::mode( $settings );
		$totals = self::totals();
		$statuses = array(
			'off' => __( 'Disabled', 'taxocommerce-customers' ),
			'paused' => __( 'Paused: consent provider or legal revision requires review.', 'taxocommerce-customers' ),
			'insights' => __( 'Insights consent (optional integration)', 'taxocommerce-customers' ),
			'standalone' => __( 'Independent visitor preferences', 'taxocommerce-customers' ),
		);
		echo '<section class="tccust-panel"><h2>' . esc_html__( 'Visitors', 'taxocommerce-customers' ) . '</h2>';
		echo '<p>' . esc_html( $statuses[ $mode ] ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status message.
		$notice = isset( $_GET['visitor_notice'] ) && is_string( $_GET['visitor_notice'] ) ? sanitize_key( wp_unslash( $_GET['visitor_notice'] ) ) : '';
		$messages = array( 'review' => __( 'Review the purposes and enter a valid HTTPS privacy policy before enabling.', 'taxocommerce-customers' ),
			'database' => __( 'Aggregate storage is unavailable.', 'taxocommerce-customers' ),
			'saved' => __( 'Visitor settings saved.', 'taxocommerce-customers' ),
			'reset' => __( 'Aggregate counters cleared.', 'taxocommerce-customers' ) );
		if ( isset( $messages[ $notice ] ) ) {
			echo '<p><strong>' . esc_html( $messages[ $notice ] ) . '</strong></p>';
		}
		echo '<h3>' . esc_html__( 'Last 30 UTC days', 'taxocommerce-customers' ) . '</h3>';
		if ( null === $totals ) {
			echo '<p>' . esc_html__( 'No aggregate data available.', 'taxocommerce-customers' ) . '</p>';
		} else {
			$rate = $totals['total'] ? 100 * $totals['returning'] / $totals['total'] : null;
			echo '<table class="widefat striped"><tbody>';
			foreach ( array(
				__( 'Measured sessions', 'taxocommerce-customers' ) => number_format_i18n( $totals['total'] ),
				__( 'First sessions', 'taxocommerce-customers' ) => number_format_i18n( $totals['new'] ),
				__( 'Returning sessions', 'taxocommerce-customers' ) => number_format_i18n( $totals['returning'] ),
				__( 'Returning session share', 'taxocommerce-customers' ) => null === $rate ? '—' : number_format_i18n( $rate, 1 ) . '%',
			) as $label => $value ) {
				echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $value ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '<p>' . esc_html__( 'Approximate browser sessions with both permissions; not unique people or total site traffic. Failed reports are not retried. No individual visitor directory.', 'taxocommerce-customers' ) . '</p>';
		if ( current_user_can( 'manage_options' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tccust_visitor_save">';
			wp_nonce_field( 'tccust_visitor_save' );
			echo '<p><label><input type="checkbox" name="enabled" value="1" ' . checked( ! empty( $settings['enabled'] ), true, false ) . '> ' . esc_html__( 'Enable browsing memory', 'taxocommerce-customers' ) . '</label></p>';
			echo '<p><label>' . esc_html__( 'Privacy policy', 'taxocommerce-customers' ) . ' <input class="regular-text" type="url" name="policy" value="' . esc_attr( $settings['policy'] ?: get_privacy_policy_url() ) . '"></label></p>';
			echo '<p><label><input type="checkbox" name="reviewed" value="1"> ' . esc_html__( 'I have reviewed the local browsing purpose and aggregate statistics, updated the policy, and renewed existing consent if required.', 'taxocommerce-customers' ) . '</label></p>';
			echo '<p>' . esc_html__( 'With Insights, update its legal texts and consent revision before enabling. When no consent manager is active, independent choices appear in the footer. An unknown provider pauses collection. Clear any shared page cache after saving.', 'taxocommerce-customers' ) . '</p>';
			submit_button( __( 'Save choices', 'taxocommerce-customers' ) );
			echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="tccust_visitor_reset">';
			wp_nonce_field( 'tccust_visitor_reset' );
			echo '<p><label><input type="checkbox" name="confirm_reset" value="1" required> ' . esc_html__( 'Confirm clearing all aggregate counters', 'taxocommerce-customers' ) . '</label></p>';
			submit_button( __( 'Clear aggregate counters', 'taxocommerce-customers' ), 'secondary' );
			echo '</form>';
		}
		echo '</section>';
	}
}

/** Optional PHP API: current browser summary only; do not put it into shared HTML caches. */
function tccust_visitor_snapshot() {
	return TCCUST_Visitors::snapshot();
}
