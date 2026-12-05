<?php
/**
 * Optional product interest form, verified contact registration and privacy.
 *
 * @package TaxoCommerceCustomers
 */
defined( 'ABSPATH' ) || exit;

final class TCCUST_Product_Form {
	const OPTION = 'tccust_product_form';
	const CLEANUP = 'tccust_product_form_cleanup';

	public static function boot() {
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'native_form' ), 35 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_placement' ) );
		add_action( 'wp_footer', array( __CLASS__, 'footer_form' ), 5 );
		add_action( 'taxocommerce_product_after_purchase', array( __CLASS__, 'render' ), 10, 2 );
		add_filter( 'taxocommerce_product_interest_form_active', array( __CLASS__, 'active_filter' ), 10, 3 );
		foreach ( array( 'admin_post_', 'admin_post_nopriv_' ) as $prefix ) {
			add_action( $prefix . 'tccust_product_request', array( __CLASS__, 'submit' ) );
			add_action( $prefix . 'tccust_product_confirm', array( __CLASS__, 'confirm' ) );
		}
		add_action( 'admin_post_tccust_form_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_tccust_request_delete', array( __CLASS__, 'delete_request' ) );
		add_action( 'init', array( __CLASS__, 'schedule_cleanup' ), 30 );
		add_action( self::CLEANUP, array( __CLASS__, 'purge_expired' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
	}

	public static function settings() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( array(
			'enabled'   => false,
			'scope'     => 'all',
			'title'     => __( 'Receive updates about this product', 'taxocommerce-customers' ),
			'button'    => __( 'Request information', 'taxocommerce-customers' ),
			'privacy'   => '',
			'marketing' => '',
			'placement' => '',
			'stock_marker' => '',
		), is_array( $saved ) ? array_intersect_key( $saved, array_flip( array( 'enabled', 'scope', 'title', 'button', 'privacy', 'marketing', 'placement', 'stock_marker' ) ) ) : array() );
	}

	private static function purpose() {
		return __( 'I request information about this product and have read the privacy notice.', 'taxocommerce-customers' );
	}

	private static function version( $settings, $purpose ) {
		return hash( 'sha256', wp_json_encode( array( $settings, $purpose, get_privacy_policy_url() ) ) );
	}

	private static function product( $id ) {
		if ( ! function_exists( 'wc_get_product' ) || ! $id ) {
			return false;
		}
		$product = wc_get_product( $id );
		return $product && 'product' === get_post_type( $id ) && 'publish' === $product->get_status() && ! post_password_required( $id ) ? $product : false;
	}

	public static function active_filter( $active, $id, $supplier_out = false ) {
		$settings = self::settings();
		if ( ! $settings['enabled'] || '' === trim( $settings['privacy'] ) ) {
			return $active;
		}
		$product = self::product( absint( $id ) );
		return $active || ( $product && ( 'all' === $settings['scope'] || $supplier_out || ! $product->is_in_stock() ) );
	}

	public static function native_form() {
		self::render( get_queried_object_id() );
	}

	/** Optional configurable placement for themes without a classic summary hook. */
	public static function enqueue_placement() {
		$settings = self::settings();
		if ( $settings['enabled'] && '' !== $settings['placement'] && function_exists( 'is_product' ) && is_product() ) {
			wp_enqueue_script( 'tccust-product-placement', TCCUST_URL . 'assets/product-placement.js', array(), TCCUST_VERSION, true );
		}
	}

	public static function footer_form() {
		$settings = self::settings();
		if ( '' === $settings['placement'] || ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$id = get_queried_object_id();
		$product = self::product( $id );
		if ( ! $product ) {
			return;
		}
		$needs_marker = 'outofstock' === $settings['scope'] && $product->is_in_stock();
		if ( $needs_marker && '' === $settings['stock_marker'] ) {
			return;
		}
		self::render( $id, $needs_marker, true, $needs_marker );
	}

	public static function render( $id, $supplier_out = false, $hidden = false, $needs_marker = false ) {
		static $rendered = array();
		$id = absint( $id );
		$settings = self::settings();
		if ( ( ! $hidden && '' !== $settings['placement'] ) || isset( $rendered[ $id ] ) || ! self::active_filter( false, $id, $supplier_out ) ) {
			return;
		}
		$rendered[ $id ] = true;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only generic confirmation feedback.
		$notice = isset( $_GET['tccust_request'] ) && is_string( $_GET['tccust_request'] ) ? sanitize_key( wp_unslash( $_GET['tccust_request'] ) ) : '';
		$messages = array(
			'requested' => __( 'If your request can be registered, check your email to confirm it.', 'taxocommerce-customers' ),
			'confirmed' => __( 'Your product request has been registered.', 'taxocommerce-customers' ),
			'failed'    => __( 'Unable to register the request. Please try again later.', 'taxocommerce-customers' ),
		);
		?>
		<section class="tccust-product-form" id="tccust-product-form" aria-label="<?php echo esc_attr( $settings['title'] ); ?>" <?php if ( $hidden ) : ?>hidden data-placement="<?php echo esc_attr( $settings['placement'] ); ?>" data-stock-marker="<?php echo esc_attr( $needs_marker ? $settings['stock_marker'] : '' ); ?>"<?php endif; ?>>
			<h3><?php echo esc_html( $settings['title'] ); ?></h3>
			<?php if ( isset( $messages[ $notice ] ) ) : ?><p role="status"><?php echo esc_html( $messages[ $notice ] ); ?></p><?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tccust_product_request" />
				<input type="hidden" name="product_id" value="<?php echo esc_attr( $id ); ?>" />
				<input type="hidden" name="purpose" value="<?php echo esc_attr( self::purpose() ); ?>" />
				<?php wp_nonce_field( 'tccust_product_request_' . $id . '_' . self::version( $settings, self::purpose() ) ); ?>
				<p><label><?php esc_html_e( 'First name', 'taxocommerce-customers' ); ?> <input name="contact_name" type="text" maxlength="150" autocomplete="given-name" /></label></p>
				<p><label><?php esc_html_e( 'Email', 'taxocommerce-customers' ); ?> <input name="email" type="email" maxlength="190" autocomplete="email" required /></label></p>
				<p hidden aria-hidden="true"><label><?php esc_html_e( 'Website', 'taxocommerce-customers' ); ?> <input name="website" type="text" tabindex="-1" autocomplete="off" /></label></p>
				<p><?php echo esc_html( $settings['privacy'] ); ?> <?php if ( get_privacy_policy_url() ) : ?><a href="<?php echo esc_url( get_privacy_policy_url() ); ?>"><?php esc_html_e( 'Privacy policy', 'taxocommerce-customers' ); ?></a><?php endif; ?></p>
				<p><label><input type="checkbox" name="accept" value="1" required /> <?php echo esc_html( self::purpose() ); ?></label></p>
				<?php if ( '' !== trim( $settings['marketing'] ) ) : ?><p><label><input type="checkbox" name="marketing" value="1" /> <?php echo esc_html( $settings['marketing'] ); ?></label></p><?php endif; ?>
				<p><button class="button" type="submit"><?php echo esc_html( $settings['button'] ); ?></button></p>
			</form>
		</section>
		<?php
	}

	private static function post( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers validate the action nonce before accepting data.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function go( $product_id, $notice ) {
		$url = get_permalink( $product_id );
		wp_safe_redirect( $url ? add_query_arg( 'tccust_request', $notice, $url ) . '#tccust-product-form' : home_url( '/' ) );
		exit;
	}

	/** Short-lived keyed counters; do not retain raw IP addresses or send unlimited confirmation mail. */
	private static function allow_request( $email ) {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$keys = array(
			'tccust_form_global' => 100,
			'tccust_form_ip_' . hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) ) => 10,
			'tccust_form_email_' . hash_hmac( 'sha256', $email, wp_salt( 'auth' ) ) => 3,
		);
		foreach ( $keys as $key => $limit ) {
			if ( (int) get_transient( $key ) >= $limit ) {
				return false;
			}
		}
		foreach ( $keys as $key => $limit ) {
			set_transient( $key, 1 + (int) get_transient( $key ), HOUR_IN_SECONDS );
		}
		return true;
	}

	public static function submit() {
		$id = absint( self::post( 'product_id' ) );
		$settings = self::settings();
		$purpose = self::post( 'purpose' );
		check_admin_referer( 'tccust_product_request_' . $id . '_' . self::version( $settings, $purpose ) );
		$email = TCCUST_DB::email_key( self::post( 'email' ) );
		$name = self::post( 'contact_name' );
		if ( ! $settings['enabled'] || '' === trim( $settings['privacy'] ) || ! self::product( $id ) || '' === $purpose || strlen( $purpose ) > 1000 || '1' !== self::post( 'accept' ) || null === $email || strlen( $email ) > 190 || strlen( $name ) > 150 ) {
			self::go( $id, 'failed' );
		}
		if ( '' !== self::post( 'website' ) || ! self::allow_request( $email ) || TCCUST_DB::find_erased_email( $email ) ) {
			self::go( $id, 'requested' );
		}
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only expired pending duplicate for this verified product scope.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_key=%s AND product_id=%d AND customer_id=0 AND expires_at<%s', TCCUST_DB::requests_table(), $email, $id, $now ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Do not resend to a pending or confirmed contact.
		$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email_key=%s AND product_id=%d LIMIT 1', TCCUST_DB::requests_table(), $email, $id ) );
		if ( $existing ) {
			self::go( $id, 'requested' );
		}
		$token = wp_generate_password( 48, false, false );
		$hash = hash( 'sha256', $token );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Pending request with unique email/product and token; not a CRM contact yet.
		$inserted = $wpdb->insert( TCCUST_DB::requests_table(), array(
			'product_id'   => $id,
			'email_key'    => $email,
			'contact_name' => $name,
			'privacy_text' => $settings['privacy'],
			'privacy_url'  => get_privacy_policy_url(),
			'purpose_text' => $purpose,
			'marketing_text' => '1' === self::post( 'marketing' ) ? $settings['marketing'] : '',
			'requested_at' => $now,
			'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ),
			'token_hash'   => $hash,
		) );
		if ( ! $inserted ) {
			self::go( $id, 'requested' );
		}
		$link = add_query_arg( array( 'action' => 'tccust_product_confirm', 'token' => $token ), admin_url( 'admin-post.php' ) );
		/* translators: %1$s: product title; %2$s: confirmation URL. */
		$message = sprintf( __( "Confirm your request about %1\$s:\n%2\$s\nThis link expires in 24 hours. If you did not request this, ignore this email.", 'taxocommerce-customers' ), wp_strip_all_tags( get_the_title( $id ) ), $link );
		if ( ! wp_mail( $email, __( 'Confirm your product request', 'taxocommerce-customers' ), $message ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Failed email cannot be confirmed.
			$wpdb->delete( TCCUST_DB::requests_table(), array( 'token_hash' => $hash, 'customer_id' => 0 ) );
		}
		self::go( $id, 'requested' );
	}

	/** Public confirmation is a GET preview followed by a nonce-protected POST, never a GET mutation. */
	public static function confirm() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'post' === $method ) {
			$token = self::post( 'token' );
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only high-entropy confirmation link.
			$token = isset( $_GET['token'] ) && is_string( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		}
		if ( ! preg_match( '/^[A-Za-z0-9]{48}$/D', $token ) ) {
			wp_die( esc_html__( 'Invalid or expired confirmation link.', 'taxocommerce-customers' ), '', array( 'response' => 400 ) );
		}
		$hash = hash( 'sha256', $token );
		if ( 'post' === $method ) {
			check_admin_referer( 'tccust_confirm_' . $hash );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time confirmation token, with UTC expiry.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE token_hash=%s AND customer_id=0 AND expires_at>=%s LIMIT 1', TCCUST_DB::requests_table(), $hash, gmdate( 'Y-m-d H:i:s' ) ), ARRAY_A );
		if ( ! $row || ! self::settings()['enabled'] || ! self::product( (int) $row['product_id'] ) ) {
			wp_die( esc_html__( 'Invalid or expired confirmation link.', 'taxocommerce-customers' ), '', array( 'response' => 400 ) );
		}
		if ( 'post' !== $method ) {
			nocache_headers();
			header( 'Referrer-Policy: no-referrer' );
			?>
			<!doctype html><html <?php language_attributes(); ?>><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title><?php esc_html_e( 'Confirm your product request', 'taxocommerce-customers' ); ?></title></head>
			<body><main><h1><?php esc_html_e( 'Confirm your product request', 'taxocommerce-customers' ); ?></h1>
			<p><?php echo esc_html( get_the_title( (int) $row['product_id'] ) ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tccust_product_confirm" />
				<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>" />
				<?php wp_nonce_field( 'tccust_confirm_' . $hash ); ?>
				<button type="submit"><?php esc_html_e( 'Confirm your product request', 'taxocommerce-customers' ); ?></button>
			</form></main></body></html>
			<?php
			exit;
		}
		self::go( (int) $row['product_id'], self::confirm_record( $row, $hash ) ? 'confirmed' : 'failed' );
	}

	/** Consume a verified pending request; never rewrite an existing CRM identity. */
	public static function confirm_record( $row, $hash ) {
		if ( ! is_array( $row ) || empty( $row['id'] ) || ! empty( $row['customer_id'] ) || empty( $row['token_hash'] ) || ! hash_equals( $row['token_hash'], $hash ) || empty( $row['expires_at'] ) || $row['expires_at'] < gmdate( 'Y-m-d H:i:s' ) ) {
			return false;
		}
		$customer_id = self::register_contact( $row['email_key'], $row['contact_name'] );
		if ( ! $customer_id ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Consume one token; do not overwrite a concurrent confirmation.
		$changed = $wpdb->update( TCCUST_DB::requests_table(), array( 'customer_id' => $customer_id, 'contact_name' => '', 'confirmed_at' => gmdate( 'Y-m-d H:i:s' ), 'token_hash' => null, 'expires_at' => null ), array( 'id' => (int) $row['id'], 'customer_id' => 0, 'token_hash' => $hash ) );
		return 1 === $changed;
	}

	/** Verified emails reuse a private CRM identity without changing its existing fields or order links. */
	public static function register_contact( $email, $name ) {
		$email = TCCUST_DB::email_key( $email );
		if ( null === $email || TCCUST_DB::find_erased_email( $email ) ) {
			return 0;
		}
		$existing = TCCUST_DB::find_email( $email );
		if ( $existing ) {
			return empty( $existing['erased_at'] ) ? absint( $existing['id'] ) : 0;
		}
		$id = TCCUST_DB::save( array( 'source' => 'manual', 'woo_user_id' => null, 'email' => $email, 'email_key' => $email, 'nombre' => sanitize_text_field( $name ), 'canal_preferido' => 'email' ) );
		if ( ! $id ) {
			// The unique email constraint may have been satisfied by a concurrent checkout.
			$existing = TCCUST_DB::find_email( $email );
			return $existing && empty( $existing['erased_at'] ) ? absint( $existing['id'] ) : 0;
		}
		return $id;
	}

	public static function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CLEANUP );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CLEANUP );
	}

	public static function purge_expired() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded removal of expired, unconfirmed personal data only.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE customer_id=0 AND expires_at<%s LIMIT 500', TCCUST_DB::requests_table(), gmdate( 'Y-m-d H:i:s' ) ) );
	}

	private static function admin_url() {
		return add_query_arg( array( 'page' => 'taxocommerce-customers', 'tab' => 'product_form' ), admin_url( 'admin.php' ) );
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-customers' ) );
		}
		check_admin_referer( 'tccust_form_settings' );
		$privacy = self::post( 'privacy' );
		$marketing = self::post( 'marketing' );
		$title = self::post( 'title' );
		$button = self::post( 'button' );
		$enabled = '1' === self::post( 'enabled' );
		$placement = self::post( 'placement' );
		$stock_marker = self::post( 'stock_marker' );
		if ( strlen( $placement ) > 250 || strlen( $stock_marker ) > 250 || strlen( $privacy ) > 8000 || strlen( $marketing ) > 4000 || strlen( $title ) > 150 || strlen( $button ) > 100 || '' === $title || '' === $button || ( $enabled && '' === $privacy ) ) {
			wp_safe_redirect( add_query_arg( 'form_notice', 'failed', self::admin_url() ) );
			exit;
		}
		$new = array( 'enabled' => $enabled, 'scope' => 'outofstock' === self::post( 'scope' ) ? 'outofstock' : 'all', 'title' => $title, 'button' => $button, 'privacy' => $privacy, 'marketing' => $marketing, 'placement' => $placement, 'stock_marker' => $stock_marker );
		update_option( self::OPTION, $new, false );
		wp_safe_redirect( add_query_arg( 'form_notice', get_option( self::OPTION ) === $new ? 'saved' : 'failed', self::admin_url() ) );
		exit;
	}

	public static function delete_request() {
		TCCUST_Admin::guard();
		if ( ! current_user_can( 'erase_taxocommerce_customer_data' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'taxocommerce-customers' ) );
		}
		check_admin_referer( 'tccust_request_delete' );
		$id = absint( self::post( 'request_id' ) );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Authorized deletion of one request and its consent; no order/account change.
		$removed = $id ? $wpdb->delete( TCCUST_DB::requests_table(), array( 'id' => $id ), array( '%d' ) ) : false;
		wp_safe_redirect( add_query_arg( 'form_notice', false === $removed ? 'failed' : 'deleted', self::admin_url() ) );
		exit;
	}

	public static function admin() {
		TCCUST_Admin::guard();
		$settings = self::settings();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only pagination and feedback.
		$page = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$notice = isset( $_GET['form_notice'] ) && is_string( $_GET['form_notice'] ) ? sanitize_key( wp_unslash( $_GET['form_notice'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended.
		$messages = array( 'saved' => __( 'Customer record saved.', 'taxocommerce-customers' ), 'deleted' => __( 'Product request deleted.', 'taxocommerce-customers' ), 'failed' => __( 'Unable to save. Check the form fields and privacy notice.', 'taxocommerce-customers' ) );
		?>
		<section class="tccust-panel">
			<h2><?php esc_html_e( 'Product form', 'taxocommerce-customers' ); ?></h2>
			<?php if ( isset( $messages[ $notice ] ) ) : ?><p role="status"><?php echo esc_html( $messages[ $notice ] ); ?></p><?php endif; ?>
			<p><?php esc_html_e( 'Verified email requests create or reuse private CRM contacts. Marketing consent is optional and separate. No marketing or restock messages are sent automatically.', 'taxocommerce-customers' ); ?></p>
			<?php if ( current_user_can( 'manage_options' ) ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="tccust_form_settings" />
					<?php wp_nonce_field( 'tccust_form_settings' ); ?>
					<p><label><input type="checkbox" name="enabled" value="1" <?php checked( $settings['enabled'] ); ?> /> <?php esc_html_e( 'Enable product form', 'taxocommerce-customers' ); ?></label></p>
					<p><label><?php esc_html_e( 'Show form on', 'taxocommerce-customers' ); ?> <select name="scope"><option value="all" <?php selected( $settings['scope'], 'all' ); ?>><?php esc_html_e( 'All products', 'taxocommerce-customers' ); ?></option><option value="outofstock" <?php selected( $settings['scope'], 'outofstock' ); ?>><?php esc_html_e( 'Out-of-stock products only', 'taxocommerce-customers' ); ?></option></select></label></p>
					<p><label><?php esc_html_e( 'Custom placement CSS selector (optional)', 'taxocommerce-customers' ); ?> <input name="placement" type="text" class="regular-text" maxlength="250" value="<?php echo esc_attr( $settings['placement'] ); ?>" /></label></p>
					<p class="description"><?php esc_html_e( 'Leave placement empty for classic WooCommerce themes. For custom templates, enter a CSS selector for the element immediately after the purchase options. The form is inserted before that element using JavaScript; if the element is missing, the form stays hidden.', 'taxocommerce-customers' ); ?></p>
					<p><label><?php esc_html_e( 'Custom out-of-stock marker CSS selector (optional)', 'taxocommerce-customers' ); ?> <input name="stock_marker" type="text" class="regular-text" maxlength="250" value="<?php echo esc_attr( $settings['stock_marker'] ); ?>" /></label></p>
					<p class="description"><?php esc_html_e( 'The optional stock marker is used only in out-of-stock mode with custom placement.', 'taxocommerce-customers' ); ?></p>
					<p><label><?php esc_html_e( 'Form title', 'taxocommerce-customers' ); ?> <input name="title" type="text" class="regular-text" maxlength="150" required value="<?php echo esc_attr( $settings['title'] ); ?>" /></label></p>
					<p><label><?php esc_html_e( 'Button text', 'taxocommerce-customers' ); ?> <input name="button" type="text" class="regular-text" maxlength="100" required value="<?php echo esc_attr( $settings['button'] ); ?>" /></label></p>
					<p><label><?php esc_html_e( 'Privacy notice', 'taxocommerce-customers' ); ?><textarea name="privacy" class="large-text" rows="5" maxlength="2000"><?php echo esc_textarea( $settings['privacy'] ); ?></textarea></label></p>
					<p><label><?php esc_html_e( 'Optional marketing consent text (leave blank to hide)', 'taxocommerce-customers' ); ?><textarea name="marketing" class="large-text" rows="3" maxlength="1000"><?php echo esc_textarea( $settings['marketing'] ); ?></textarea></label></p>
					<?php submit_button( __( 'Save record', 'taxocommerce-customers' ) ); ?>
				</form>
			<?php endif; ?>
		</section>
		<?php
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Private, paginated list.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', TCCUST_DB::requests_table() ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded private requests and snapshots.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,customer_id,product_id,email_key,requested_at,confirmed_at,privacy_text,privacy_url,purpose_text,marketing_text FROM %i ORDER BY id DESC LIMIT 30 OFFSET %d', TCCUST_DB::requests_table(), ( $page - 1 ) * 30 ), ARRAY_A );
		?>
		<section class="tccust-panel"><h2><?php esc_html_e( 'Product requests', 'taxocommerce-customers' ); ?></h2>
		<p><?php esc_html_e( 'Deleting a request removes its consent. Deleting a CRM contact also removes its linked requests. WooCommerce orders remain unchanged.', 'taxocommerce-customers' ); ?></p>
		<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Email', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Product', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Customer', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Requested at (UTC)', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Confirmed at (UTC)', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Consent details', 'taxocommerce-customers' ); ?></th><th><?php esc_html_e( 'Action', 'taxocommerce-customers' ); ?></th></tr></thead><tbody>
		<?php foreach ( (array) $rows as $row ) : ?>
			<tr><td><?php echo esc_html( $row['email_key'] ); ?></td><td><?php echo esc_html( '#' . $row['product_id'] . ' ' . get_the_title( (int) $row['product_id'] ) ); ?></td><td>
				<?php if ( $row['customer_id'] ) : ?><a href="<?php echo esc_url( add_query_arg( array( 'page' => 'taxocommerce-customers', 'customer_id' => $row['customer_id'] ), admin_url( 'admin.php' ) ) . '#tccust-record' ); ?>"><?php echo esc_html( '#' . $row['customer_id'] ); ?></a><?php else : esc_html_e( 'Pending confirmation', 'taxocommerce-customers' ); endif; ?></td>
			<td><?php echo esc_html( $row['requested_at'] ); ?></td><td><?php echo esc_html( $row['confirmed_at'] ?? '' ); ?></td><td><details><summary><?php esc_html_e( 'Consent details', 'taxocommerce-customers' ); ?></summary><p><?php echo esc_html( $row['privacy_text'] ); ?></p><p><?php echo esc_html( $row['privacy_url'] ); ?></p><p><?php echo esc_html( $row['purpose_text'] ); ?></p><p><?php echo esc_html( $row['marketing_text'] ); ?></p></details></td><td>
				<?php if ( current_user_can( 'erase_taxocommerce_customer_data' ) ) : ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="tccust_request_delete" /><input type="hidden" name="request_id" value="<?php echo esc_attr( $row['id'] ); ?>" /><?php wp_nonce_field( 'tccust_request_delete' ); ?><button class="button" type="submit"><?php esc_html_e( 'Delete request', 'taxocommerce-customers' ); ?></button></form><?php endif; ?>
			</td></tr>
		<?php endforeach; ?>
		</tbody></table>
		<?php if ( $count > 30 ) : echo wp_kses_post( paginate_links( array( 'base' => str_replace( '999999999', '%#%', add_query_arg( 'paged', 999999999, self::admin_url() ) ), 'current' => $page, 'total' => (int) ceil( $count / 30 ) ) ) ); endif; ?>
		</section>
		<?php
	}

	public static function exporters( $exporters ) {
		$exporters['tccust-product-requests'] = array( 'exporter_friendly_name' => __( 'Product requests', 'taxocommerce-customers' ), 'callback' => array( __CLASS__, 'exporter' ) );
		return $exporters;
	}

	public static function erasers( $erasers ) {
		$erasers['tccust-product-requests'] = array( 'eraser_friendly_name' => __( 'Product requests', 'taxocommerce-customers' ), 'callback' => array( __CLASS__, 'eraser' ) );
		return $erasers;
	}

	public static function exporter( $email, $page = 1 ) {
		$key = TCCUST_DB::email_key( $email );
		if ( null === $key ) {
			return array( 'data' => array(), 'done' => true );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress verified privacy export, never expose confirmation secrets.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,product_id,email_key,contact_name,privacy_text,privacy_url,purpose_text,marketing_text,requested_at,confirmed_at FROM %i WHERE email_key=%s ORDER BY id LIMIT 50 OFFSET %d', TCCUST_DB::requests_table(), $key, ( max( 1, absint( $page ) ) - 1 ) * 50 ), ARRAY_A );
		$data = array();
		$fields = array( 'product_id' => __( 'Product', 'taxocommerce-customers' ), 'email_key' => __( 'Email', 'taxocommerce-customers' ), 'contact_name' => __( 'First name', 'taxocommerce-customers' ), 'privacy_text' => __( 'Privacy notice', 'taxocommerce-customers' ), 'privacy_url' => __( 'Privacy policy', 'taxocommerce-customers' ), 'purpose_text' => __( 'Consent details', 'taxocommerce-customers' ), 'marketing_text' => __( 'Optional marketing consent text (leave blank to hide)', 'taxocommerce-customers' ), 'requested_at' => __( 'Requested at (UTC)', 'taxocommerce-customers' ), 'confirmed_at' => __( 'Confirmed at (UTC)', 'taxocommerce-customers' ) );
		foreach ( (array) $rows as $row ) {
			$values = array();
			foreach ( $fields as $field => $label ) {
				$values[] = array( 'name' => $label, 'value' => (string) ( $row[ $field ] ?? '' ) );
			}
			$data[] = array( 'group_id' => 'tccust-product-requests', 'group_label' => __( 'Product requests', 'taxocommerce-customers' ), 'item_id' => 'tccust-request-' . $row['id'], 'data' => $values );
		}
		return array( 'data' => $data, 'done' => count( (array) $rows ) < 50 );
	}

	public static function eraser( $email, $page = 1 ) {
		$key = TCCUST_DB::email_key( $email );
		if ( null === $key ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Erase verified email's requests including unconfirmed ones, bounded.
		$removed = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE email_key=%s LIMIT 100', TCCUST_DB::requests_table(), $key ) );
		return array( 'items_removed' => $removed > 0, 'items_retained' => false === $removed, 'messages' => false === $removed ? array( __( 'Unable to erase the CRM record. Please retry.', 'taxocommerce-customers' ) ) : array(), 'done' => false === $removed || $removed < 100 );
	}
}
