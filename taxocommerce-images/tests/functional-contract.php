<?php
/** Isolated CI fixtures only. Never run against a live WordPress installation. */
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '1' !== getenv( 'IMAGES_CONTRACT_TEST' ) || ! defined( 'DB_NAME' ) || 'images_test' !== DB_NAME || 'http://images.test' !== untrailingslashit( home_url() ) ) {
	return;
}

function taxocommerce_images_test_assert( $value, $message ) {
	if ( ! $value ) { WP_CLI::error( 'FAILED: ' . $message ); }
	WP_CLI::log( 'PASS: ' . $message );
}
function taxocommerce_images_test_image( $name, $seed, $bytes = null, $mime = 'image/png' ) {
	require_once ABSPATH . 'wp-admin/includes/image.php';
	if ( null === $bytes ) {
		$image = imagecreatetruecolor( 400, 300 );
		for ( $y = 0; $y < 300; ++$y ) {
			$color = imagecolorallocate( $image, ( $y + $seed ) % 256, ( $y * 3 + $seed * 5 ) % 256, ( $y * 7 + $seed ) % 256 );
			imageline( $image, 0, $y, 399, $y, $color );
		}
		ob_start();
		if ( 'image/jpeg' === $mime ) { imagejpeg( $image, null, 97 ); } else { imagepng( $image ); }
		$bytes = ob_get_clean(); imagedestroy( $image );
	}
	$upload = wp_upload_bits( $name, null, $bytes );
	taxocommerce_images_test_assert( ! $upload['error'], 'real uploaded image file: ' . $name );
	$id = wp_insert_attachment( array( 'post_title' => 'Fotografía descriptiva ' . $seed, 'post_mime_type' => $mime, 'post_status' => 'inherit' ), $upload['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	return $id;
}

$admin = get_user_by( 'login', 'imagesadmin' );
wp_set_current_user( $admin->ID );

// WordPress.org prefix corrections must preserve the real conversion API and
// existing extension hooks, including sites upgrading from the standalone plugin.
taxocommerce_images_test_assert(
	function_exists( 'taxocommerce_images_webp_process_attachment' )
		&& function_exists( 'taxocommerce_images_optimizer_process_attachment' )
		&& function_exists( 'taxocommerce_images_refs_build_usage_report' ),
	'prefixed legacy conversion and reference helpers are all available'
);
$legacy_webp_quality = static function ( $quality ) { return 67; };
add_filter( 'tci_webp_quality', $legacy_webp_quality );
taxocommerce_images_test_assert( 67 === taxocommerce_images_webp_quality(), 'legacy WebP quality filter remains functional' );
remove_filter( 'tci_webp_quality', $legacy_webp_quality );

$modern_webp_quality = static function ( $quality ) { return 77; };
add_filter( 'taxocommerce_images_webp_quality', $modern_webp_quality );
taxocommerce_images_test_assert( 77 === taxocommerce_images_webp_quality(), 'new prefixed WebP quality filter is functional' );
remove_filter( 'taxocommerce_images_webp_quality', $modern_webp_quality );

$legacy_webp_mimes = static function ( $mimes ) { return array( 'image/png' ); };
add_filter( 'tci_webp_source_mimes', $legacy_webp_mimes );
taxocommerce_images_test_assert( array( 'image/png' ) === taxocommerce_images_webp_source_mimes(), 'legacy WebP source MIME filter remains functional' );
remove_filter( 'tci_webp_source_mimes', $legacy_webp_mimes );

$legacy_optimizer_mimes = static function ( $mimes ) { return array( 'image/jpeg' ); };
add_filter( 'tci_optimizer_supported_mimes', $legacy_optimizer_mimes );
taxocommerce_images_test_assert( array( 'image/jpeg' ) === taxocommerce_images_optimizer_supported_mimes(), 'legacy optimizer MIME filter remains functional' );
remove_filter( 'tci_optimizer_supported_mimes', $legacy_optimizer_mimes );

$legacy_optimizer_quality = static function ( $quality, $mime ) { return 'image/jpeg' === $mime ? 74 : $quality; };
add_filter( 'tci_optimizer_quality', $legacy_optimizer_quality, 10, 2 );
taxocommerce_images_test_assert( 74 === taxocommerce_images_optimizer_quality( 'image/jpeg' ), 'legacy optimizer quality filter remains functional' );
remove_filter( 'tci_optimizer_quality', $legacy_optimizer_quality );

update_option( 'tcd_work_priority', 5, false );
$priority_result = TaxoCommerce_Images_Load::set_priority( 1, 'cleanup' );
TaxoCommerce_Images_Load::set_priority( 4, 'labels' );
TaxoCommerce_Images_Load::set_priority( 2, 'assignment_page' );
taxocommerce_images_test_assert( 1 === $priority_result && 1 === TaxoCommerce_Images_Load::priority( 'cleanup' ), 'cleanup stores its own workload priority' );
taxocommerce_images_test_assert( 4 === TaxoCommerce_Images_Load::priority( 'labels' ), 'labels has an independent workload priority' );
taxocommerce_images_test_assert( 2 === TaxoCommerce_Images_Load::priority( 'assignment_page' ), 'page assignment has an independent workload priority' );
taxocommerce_images_test_assert( 5 === (int) get_option( 'tcd_work_priority' ), 'Images priorities do not alter Dependiente settings' );
taxocommerce_images_test_assert( TaxoCommerce_Images_Load::batch_size( 'cleanup' ) < TaxoCommerce_Images_Load::batch_size( 'labels' ), 'file hashing uses a smaller batch than metadata inspection' );
TaxoCommerce_Images_Load::set_priority( 3, 'cleanup' );
TaxoCommerce_Images_Load::set_priority( 3, 'labels' );
TaxoCommerce_Images_Load::set_priority( 3, 'assignment_page' );


register_post_type( 'product', array( 'public' => true, 'supports' => array( 'title', 'thumbnail' ) ) );
register_taxonomy( 'product_cat', array( 'product', 'page', 'post' ), array( 'hierarchical' => true, 'public' => true ) );
add_theme_support( 'post-thumbnails' );
$cat = wp_insert_term( 'Taladros de prueba', 'product_cat' )['term_id'];
$cat_image = taxocommerce_images_test_image( 'category-image.png', 4 );
$other_image = taxocommerce_images_test_image( 'other-product.png', 9 );
$own_image = taxocommerce_images_test_image( 'own-product.png', 19 );
update_term_meta( $cat, 'thumbnail_id', $cat_image );
$other = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Producto distinto', 'post_status' => 'publish' ) );
wp_set_object_terms( $other, array( (int) $cat ), 'product_cat' ); set_post_thumbnail( $other, $other_image );
$product = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Producto sin imagen', 'post_status' => 'publish' ) );
wp_set_object_terms( $product, array( (int) $cat ), 'product_cat' );

// Exercise the optional supplier registry in this isolated WordPress test only.
// External-only products must remain pending until a local featured image exists.
global $wpdb;
$supplier_test_table = $wpdb->prefix . 'seo_supplier_images';
$supplier_table_created = $wpdb->query( $wpdb->prepare(
	'CREATE TABLE %i (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, product_id BIGINT UNSIGNED NULL, object_id BIGINT UNSIGNED NULL, status VARCHAR(20) NOT NULL, image_url TEXT NOT NULL, is_primary TINYINT NOT NULL DEFAULT 0, position INT NOT NULL DEFAULT 0)',
	$supplier_test_table
) );
taxocommerce_images_test_assert( false !== $supplier_table_created, 'isolated optional supplier image table created' );
$supplier_product = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Producto con imagen de proveedor', 'post_status' => 'publish' ) );
$supplier_object = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Producto con imagen externa por object_id', 'post_status' => 'publish' ) );
$primary_url = 'https://93.184.216.34/primary.png';
$legacy_url = 'https://93.184.216.34/legacy.png';
$wpdb->insert( $supplier_test_table, array( 'product_id' => $supplier_product, 'status' => 'active', 'image_url' => 'https://93.184.216.34/extra.png', 'position' => 1 ) );
$wpdb->insert( $supplier_test_table, array( 'product_id' => $supplier_product, 'status' => 'active', 'image_url' => $primary_url, 'is_primary' => 1 ) );
$wpdb->insert( $supplier_test_table, array( 'product_id' => $supplier_product, 'status' => 'inactive', 'image_url' => 'https://93.184.216.34/inactive.png', 'is_primary' => 1 ) );
$wpdb->insert( $supplier_test_table, array( 'object_id' => $supplier_object, 'product_id' => $other, 'status' => 'active', 'image_url' => 'https://93.184.216.34/wrong.png', 'is_primary' => 1 ) );
$wpdb->insert( $supplier_test_table, array( 'object_id' => $supplier_object, 'status' => 'active', 'image_url' => $legacy_url ) );
$supplier_missing = TaxoCommerce_Images_Assignment::missing( 'product' );
$supplier_missing_ids = wp_list_pluck( $supplier_missing['items'], 'id' );
taxocommerce_images_test_assert(
	in_array( $product, $supplier_missing_ids, true )
	&& in_array( $supplier_product, $supplier_missing_ids, true )
	&& in_array( $supplier_object, $supplier_missing_ids, true )
	&& ! TaxoCommerce_Images_Assignment::has_image( 'product', $product )
	&& ! TaxoCommerce_Images_Assignment::has_image( 'product', $supplier_product )
	&& ! TaxoCommerce_Images_Assignment::has_image( 'product', $supplier_object ),
	'external-only products are included in the missing local featured image report'
);
taxocommerce_images_test_assert( array() === TaxoCommerce_Images_Assignment::candidates( 'product', $product ), 'a product cannot use a category or another product photograph' );
update_post_meta( $product, '_product_image_gallery', (string) $own_image );
$choices = wp_list_pluck( TaxoCommerce_Images_Assignment::candidates( 'product', $product ), 'id' );
taxocommerce_images_test_assert( array( $own_image ) === $choices, 'a product can reuse its own gallery only' );
taxocommerce_images_test_assert( ! TaxoCommerce_Images_Assignment::has_image( 'product', $product ), 'missing featured product image stays reported' );
$manual_image = taxocommerce_images_test_image( 'manual-media-choice.png', 27 );
$manual_result = TaxoCommerce_Images_Assignment::assign_from_media( 'product', $product, $manual_image );
taxocommerce_images_test_assert( true === $manual_result && $manual_image === (int) get_post_thumbnail_id( $product ), 'administrator can explicitly assign any valid existing Media image' );
$manual_second = TaxoCommerce_Images_Assignment::assign_from_media( 'product', $product, $cat_image );
taxocommerce_images_test_assert( is_wp_error( $manual_second ) && $manual_image === (int) get_post_thumbnail_id( $product ), 'manual Media assignment never overwrites an existing image' );

// No live provider calls: use a real PNG fixture with a mocked HTTP response.
taxocommerce_images_test_assert( array( $primary_url, 'https://93.184.216.34/extra.png' ) === TaxoCommerce_Images_Assignment::supplier_urls( $supplier_product ), 'first active primary URL precedes bounded registry alternatives' );
taxocommerce_images_test_assert( array( $legacy_url ) === TaxoCommerce_Images_Assignment::supplier_urls( $supplier_object ), 'legacy ID fallback cannot borrow a conflicting product_id' );
$local_product = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Galería propia', 'post_status' => 'publish' ) );
update_post_meta( $local_product, '_product_image_gallery', (string) $own_image );
$wpdb->insert( $supplier_test_table, array( 'product_id' => $local_product, 'status' => 'active', 'image_url' => 'https://93.184.216.34/not-needed.png' ) );
$no_source = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Sin fuente', 'post_status' => 'publish' ) );
wp_set_object_terms( $no_source, array( (int) $cat ), 'product_cat' );
$broken_source = wp_insert_post( array( 'post_type' => 'product', 'post_title' => 'Fuente no válida', 'post_status' => 'publish' ) );
$wpdb->insert( $supplier_test_table, array( 'product_id' => $broken_source, 'status' => 'active', 'image_url' => 'https://93.184.216.34/broken.png' ) );
$fixture = imagecreatetruecolor( 400, 300 );
imagefill( $fixture, 0, 0, imagecolorallocate( $fixture, 23, 117, 184 ) );
ob_start();
imagepng( $fixture );
$fixture_bytes = ob_get_clean();
imagedestroy( $fixture );
$calls = array();
$mock = static function ( $preempt, $args, $url ) use ( &$calls, $fixture_bytes, $primary_url, $legacy_url ) {
	$calls[] = $url;
	if ( ! in_array( $url, array( $primary_url, $legacy_url ), true ) ) {
		return new WP_Error( 'fixture_http', 'No fixture available' );
	}
	file_put_contents( $args['filename'], $fixture_bytes );
	return array( 'headers' => array(), 'body' => '', 'response' => array( 'code' => 200, 'message' => 'OK' ), 'cookies' => array(), 'filename' => $args['filename'] );
};
add_filter( 'pre_http_request', $mock, 10, 3 );
$cursor = 0;
$assigned_by_origin = array( 'media' => 0, 'supplier' => 0 );
for ( $i = 0; $i < 25; ++$i ) {
	$batch = TaxoCommerce_Images_Assignment::process_assignment_batch( 'product', $cursor );
	taxocommerce_images_test_assert( ! is_wp_error( $batch ), 'product batch completes without a worker error' );
	$cursor = $batch['cursor'];
	$assigned_by_origin['media'] += absint( $batch['assigned_media'] ?? 0 );
	$assigned_by_origin['supplier'] += absint( $batch['assigned_supplier'] ?? 0 );
	taxocommerce_images_test_assert( (int) $batch['assigned'] === (int) $batch['assigned_media'] + (int) $batch['assigned_supplier'], 'successful assignments have exactly one source' );
	if ( $batch['done'] ) { break; }
}
remove_filter( 'pre_http_request', $mock, 10 );
taxocommerce_images_test_assert( 1 === $assigned_by_origin['media'] && 2 === $assigned_by_origin['supplier'], 'one gallery reuse and two supplier-image assignments are reported separately' );
$imported = (int) get_post_thumbnail_id( $supplier_product );
taxocommerce_images_test_assert( $imported > 0 && wp_attachment_is_image( $imported ) && is_file( get_attached_file( $imported ) ), 'supplier image is a real local Media attachment' );
taxocommerce_images_test_assert( $imported === (int) get_post_thumbnail_id( $supplier_object ), 'identical indexed downloaded bytes reuse the same Media attachment' );
taxocommerce_images_test_assert( $own_image === (int) get_post_thumbnail_id( $local_product ), 'own gallery is preferred over provider downloads' );
taxocommerce_images_test_assert( ! get_post_thumbnail_id( $no_source ) && ! get_post_thumbnail_id( $broken_source ), 'no source or HTTP failure stays pending rather than borrowing a category image' );
taxocommerce_images_test_assert( array( $primary_url, $legacy_url, 'https://93.184.216.34/broken.png' ) === $calls, 'only eligible supplier images are downloaded and no whole gallery is copied' );
taxocommerce_images_test_assert( $manual_image === (int) get_post_thumbnail_id( $product ) && $other_image === (int) get_post_thumbnail_id( $other ), 'existing images remain unchanged' );
taxocommerce_images_test_assert( 3 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE product_id = %d', $supplier_test_table, $supplier_product ) ), 'external gallery is preserved' );
taxocommerce_images_test_assert( 'pending' === get_post_meta( $no_source, '_taxocommerce_images_supplier_assignment', true )['status'], 'manual fallback has a persisted result' );

$baseline = TaxoCommerce_Images_Assignment::missing( 'page', 1, 1 )['total'];
$pages = array();
for ( $i = 0; $i < 100; ++$i ) {
	$id = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Página de prueba ' . $i, 'post_status' => 'publish' ) );
	$pages[] = $id;
	if ( $i >= 60 ) { wp_set_object_terms( $id, array( (int) $cat ), 'product_cat' ); }
}
$report = TaxoCommerce_Images_Assignment::missing( 'page' );
taxocommerce_images_test_assert( 25 === count( $report['items'] ), 'report displays 25 rows' );
taxocommerce_images_test_assert( $baseline + 100 === $report['total'], 'KPI counts all pages, not just the visible 25' );
$expected_assignment_batch = TaxoCommerce_Images_Load::batch_size( 'assignment_page' );
$first = TaxoCommerce_Images_Assignment::process_assignment_batch( 'page', 0 );
taxocommerce_images_test_assert( $expected_assignment_batch === $first['seen'] && 0 === $first['assigned'] && $first['cursor'] > 0, 'unresolvable adaptive assignment batch advances its cursor' );
$result = $first; $rounds = 0; $assigned = 0;
while ( ! $result['done'] && ++$rounds < 100 ) {
	$result = TaxoCommerce_Images_Assignment::process_assignment_batch( 'page', $result['cursor'] );
	$assigned += $result['assigned'];
}
taxocommerce_images_test_assert( $result['done'] && 40 === $assigned, 'later solvable pages are reached despite earlier unresolved pages' );
taxocommerce_images_test_assert( $baseline + 60 === $result['remaining'], 'KPI still includes every unresolved page' );
taxocommerce_images_test_assert( $cat_image === (int) get_post_thumbnail_id( $pages[99] ), 'page receives its linked category image' );
taxocommerce_images_test_assert( $other_image === (int) get_post_thumbnail_id( $other ), 'existing product image is never overwritten' );

$labels_image = taxocommerce_images_test_image( 'metadata-check.png', 33 );
$flags = TaxoCommerce_Images_Maintenance::label_flags( $labels_image );
taxocommerce_images_test_assert( in_array( 'missing_alt', $flags, true ), 'missing informative ALT is reported' );
update_post_meta( $labels_image, '_wp_attachment_image_alt', 'Taladro con batería de prueba' );
taxocommerce_images_test_assert( ! in_array( 'missing_alt', TaxoCommerce_Images_Maintenance::label_flags( $labels_image ), true ), 'an entered ALT resolves the missing attribute' );
update_post_meta( $labels_image, '_wp_attachment_image_alt', '' );
update_post_meta( $labels_image, '_taxocommerce_images_decorative', 1 );
taxocommerce_images_test_assert( ! in_array( 'missing_alt', TaxoCommerce_Images_Maintenance::label_flags( $labels_image ), true ), 'administrator-marked decorative image accepts empty ALT' );
taxocommerce_images_test_assert( ! in_array( 'missing_caption', $flags, true ) && ! in_array( 'missing_description', $flags, true ), 'caption and description are not mandatory errors' );
taxocommerce_images_test_assert( false === has_action( 'admin_post_taxocommerce_images_http_scan' ), 'HTTP scanner hook is removed' );
taxocommerce_images_test_assert( ! file_exists( TAXOCOMMERCE_IMAGES_PATH . 'includes/class-taxocommerce-images-http.php' ), 'HTTP scanner source is removed from Images' );

$unused = taxocommerce_images_test_image( 'unused-unique.png', 80 );
$duplicate = taxocommerce_images_test_image( 'same-bytes-copy.png', 81, file_get_contents( get_attached_file( $unused ) ) );
TaxoCommerce_Images_Maintenance::begin( 'cleanup' );
for ( $i = 0; $i < 30; ++$i ) { $scan = TaxoCommerce_Images_Maintenance::scan( 'cleanup' ); if ( 'complete' === $scan['status'] ) { break; } }
taxocommerce_images_test_assert( 'complete' === $scan['status'] && $scan['scanned'] === $scan['total'], 'cleanup inspection covers the entire snapshot' );
$row = get_post_meta( $duplicate, '_taxocommerce_images_cleanup_result', true );
taxocommerce_images_test_assert( 'duplicate' === $row['status'] && $unused === (int) $row['duplicate'], 'exact full-file duplicate is detected' );
taxocommerce_images_test_assert( absint( $scan['counts']['duplicate'] ?? 0 ) >= 1, 'cleanup report counts exact duplicate copies' );
taxocommerce_images_test_assert( absint( $scan['counts']['keeper'] ?? 0 ) >= 1, 'cleanup report keeps one canonical original for duplicate groups' );
taxocommerce_images_test_assert( false !== strpos( (string) ( $scan['message'] ?? '' ), 'Escaneo completo' ), 'cleanup state exposes a full-library completion summary' );
taxocommerce_images_test_assert( is_file( get_attached_file( $unused ) ) && is_file( get_attached_file( $duplicate ) ), 'inspection performs no unconfirmed deletion' );

TaxoCommerce_Images_Maintenance::begin( 'labels' );
for ( $i = 0; $i < 30; ++$i ) { $scan = TaxoCommerce_Images_Maintenance::scan( 'labels' ); if ( 'complete' === $scan['status'] ) { break; } }
taxocommerce_images_test_assert( 'complete' === $scan['status'] && $scan['scanned'] === $scan['total'], 'attribute inspection covers the entire library without HTTP' );
taxocommerce_images_test_assert( false !== strpos( (string) ( $scan['message'] ?? '' ), 'Escaneo completo de etiquetas' ), 'labels state exposes a full-library completion summary' );
$subscriber = wp_create_user( 'limiteduser', 'local-test-password', 'limited@example.test' );
wp_set_current_user( $subscriber );
taxocommerce_images_test_assert( is_wp_error( TaxoCommerce_Images_Assignment::process_assignment_batch( 'page' ) ), 'non-administrator cannot run assignment' );
taxocommerce_images_test_assert( is_wp_error( TaxoCommerce_Images_Maintenance::begin( 'cleanup' ) ), 'non-administrator cannot start maintenance' );
wp_set_current_user( $admin->ID );

$jpeg = taxocommerce_images_test_image( 'conversion-original.jpg', 109, null, 'image/jpeg' );
$old_file = get_attached_file( $jpeg );
if ( taxocommerce_images_webp_supported() ) {
	$converted = taxocommerce_images_webp_process_attachment( $jpeg );
	taxocommerce_images_test_assert( 1 === (int) $converted['converted'], 'real JPEG converts to WebP' );
	taxocommerce_images_test_assert( 'image/webp' === get_post_mime_type( $jpeg ) && is_file( get_attached_file( $jpeg ) ), 'converted attachment remains valid' );
	taxocommerce_images_test_assert( ! is_file( $old_file ) && ! get_post_meta( $jpeg, '_tci_webp_leftover_backups', true ), 'successful conversion leaves no permanent JPEG backup' );
} else { WP_CLI::warning( 'WebP editor unavailable: conversion acceptance not verified.' ); }
// Verify the real Media audit (not just the pure regulator) resumes at
// exactly the existing ID cursor after changing speed on a running report.
for ( $i = 0; $i < 42; ++$i ) {
	wp_insert_post( array(
		'post_type' => 'attachment',
		'post_status' => 'inherit',
		'post_mime_type' => 'image/png',
		'post_title' => 'Auditoría velocidad imagen ' . $i,
	) );
}
TaxoCommerce_Images_Load::set_priority( 1, 'audit' );
$audit = new TaxoCommerce_Images_Audit();
$audit_begin = new ReflectionMethod( 'TaxoCommerce_Images_Audit', 'new_state' );
$audit_step = new ReflectionMethod( 'TaxoCommerce_Images_Audit', 'process_batch' );
update_option( TaxoCommerce_Images_Audit::STATE_OPTION, $audit_begin->invoke( $audit ), false );
$first_audit = $audit_step->invoke( $audit );
taxocommerce_images_test_assert(
	25 === (int) $first_audit['scanned']
		&& 'running' === $first_audit['status']
		&& (int) $first_audit['last_id'] > 0,
	'audit speed 1 processes exactly one bounded 25-ID batch and persists its cursor'
);
$cursor_before_change = (int) $first_audit['last_id'];
$summary_before_change = $first_audit['summary'];
TaxoCommerce_Images_Load::set_priority( 5, 'audit' );
$audit_state_unchanged = get_option( TaxoCommerce_Images_Audit::STATE_OPTION );
taxocommerce_images_test_assert(
	$cursor_before_change === (int) $audit_state_unchanged['last_id']
		&& 25 === (int) $audit_state_unchanged['scanned']
		&& $summary_before_change === $audit_state_unchanged['summary'],
	'changing Media audit speed to 5 retains the 25 images and all existing findings'
);
$next_audit = $audit_step->invoke( $audit );
taxocommerce_images_test_assert(
	'completed' === $next_audit['status']
		&& (int) $next_audit['scanned'] === (int) $next_audit['total']
		&& (int) $next_audit['last_id'] > $cursor_before_change,
	'audit resumes without skipping or repeating IDs after changing speed'
);
$audit_load = TaxoCommerce_Images_Load::last_sample( 'audit' );
taxocommerce_images_test_assert(
	5 === (int) $audit_load['priority'] && 200 === (int) $audit_load['batch']
		&& isset( $audit_load['reason'], $audit_load['items_per_second'] ),
	'audit exposes a five-speed adaptive batch with real time and throughput metrics'
);
taxocommerce_images_test_assert(
	false !== has_action( 'wp_ajax_taxocommerce_images_audit_step' ),
	'authenticated Media audit continuation remains registered'
);

WP_CLI::success( 'Images functional contract passed in isolated WordPress. Automatic deletion/consolidation is not enabled.' );
