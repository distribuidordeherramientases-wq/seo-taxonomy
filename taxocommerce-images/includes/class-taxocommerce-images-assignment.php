<?php
/**
 * Assign category-related WordPress Media to content missing a representative image.
 *
 * Uses WordPress terms, thumbnails and optional existing SEO relations. Automatic
 * suggestions stay category-related; administrators may also choose an existing
 * local image explicitly from WordPress Media. Explicit product and product-category assignment passes may import registered supplier images.
 *
 * @package TaxoCommerceImages
 */

defined( 'ABSPATH' ) || exit;

/**
 * Local image assignment by genuine category relationship.
 */
final class TaxoCommerce_Images_Assignment {

	const PAGE_SIZE  = 25;
	const BULK_LIMIT = 25;
	const PRODUCT_ASSIGNMENT_POLICY = 4;

	/**
	 * Register explicit, authenticated administrator actions.
	 *
	 * @return void
	 */
	public static function boot() {
		add_action( 'admin_post_taxocommerce_images_assign_one', array( __CLASS__, 'handle_assign_one' ) );
		add_action( 'admin_post_taxocommerce_images_assign_auto', array( __CLASS__, 'handle_assign_auto' ) );
		add_action( 'admin_post_taxocommerce_images_assign_upload', array( __CLASS__, 'handle_assign_upload' ) );
		add_action( 'admin_post_taxocommerce_images_assign_supplier', array( __CLASS__, 'handle_assign_supplier' ) );
		add_action( 'admin_post_taxocommerce_images_assign_media', array( __CLASS__, 'handle_assign_media' ) );
		add_action( 'wp_ajax_taxocommerce_images_assign_auto_batch', array( __CLASS__, 'ajax_assign_auto_batch' ) );
	}

	/**
	 * Four independent reports. With WooCommerce inactive, native WP categories
	 * replace WooCommerce categories; products are then not available.
	 *
	 * @return array<string,string>
	 */
	public static function scopes() {
		return array(
			'page'                             => __( 'Páginas', 'taxocommerce-images' ),
			'post'                             => __( 'Entradas', 'taxocommerce-images' ),
			( taxonomy_exists( 'product_cat' ) ? 'product_cat' : 'category' ) => __( 'Categorías', 'taxocommerce-images' ),
			'product'                          => __( 'Productos', 'taxocommerce-images' ),
		);
	}

	/**
	 * Test scope independently from caller input.
	 *
	 * @param string $scope Object type.
	 * @return bool
	 */
	private static function valid_scope( $scope ) {
		return isset( self::scopes()[ $scope ] );
	}


	/**
	 * Read the optional supplier image registry without depending on Suppliers.
	 * This is a request-local schema snapshot, not a cached image classification.
	 *
	 * @return array|null Table and supported product ID columns.
	 */
	private static function supplier_image_schema() {
		static $schema = false;
		if ( false !== $schema ) {
			return $schema;
		}
		global $wpdb;
		$schema = null;
		$table = $wpdb->prefix . 'seo_supplier_images';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live optional table-existence check; no database writes or migrations.
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		if ( $exists !== $table ) {
			return null;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Runtime schema compatibility for optional historical supplier tables.
		$columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), 0 );
		if ( ! in_array( 'image_url', $columns, true ) || ! in_array( 'status', $columns, true ) ) {
			return null;
		}
		$keys = array_values( array_intersect( array( 'product_id', 'object_id' ), $columns ) );
		if ( ! $keys ) {
			return null;
		}
		$schema = array( 'table' => $table, 'keys' => $keys, 'columns' => $columns );
		return $schema;
	}

	/**
	 * Product with a registered active HTTP(S) supplier image.
	 *
	 * An external URL is only registration evidence, not an HTTP health check.
	 * Re-query on each call: assigning an image may occur after inventory changed.
	 *
	 * @param int $product_id WooCommerce product ID.
	 * @return bool
	 */
	public static function has_active_supplier_image( $product_id ) {
		$product_id = absint( $product_id );
		$schema = self::supplier_image_schema();
		if ( ! $product_id || ! $schema ) {
			return false;
		}
		global $wpdb;
		foreach ( $schema['keys'] as $key ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Live supplier image presence guard; stale caches could overwrite a product's external image.
			$found = $wpdb->get_var( $wpdb->prepare(
				'SELECT 1 FROM %i WHERE %i = %d AND status = %s AND image_url REGEXP %s LIMIT 1',
				$schema['table'],
				$key,
				$product_id,
				'active',
				'^[[:space:]]*https?://'
			) );
			if ( null !== $found ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Only objects with no featured/term image *assigned* are listed.
	 * Broken non-zero references remain an Anomalías responsibility.
	 *
	 * @param string $scope Native post type or taxonomy.
	 * @param int    $id Object ID.
	 * @return bool
	 */
	public static function has_image( $scope, $id ) {
		$id = absint( $id );
		if ( in_array( $scope, array( 'product_cat', 'category' ), true ) ) {
			return absint( get_term_meta( $id, 'thumbnail_id', true ) ) > 0;
		}
		return absint( get_post_thumbnail_id( $id ) ) > 0;
	}

	/**
	 * Bounded, independently paged WordPress query for each section.
	 *
	 * @param string $scope Scope.
	 * @param int    $page Report page.
	 * @param int    $limit Max objects.
	 * @return array{items:array,total:int,pages:int}
	 */
	public static function missing( $scope, $page = 1, $limit = self::PAGE_SIZE ) {
		$page  = max( 1, absint( $page ) );
		$limit = max( 1, min( self::BULK_LIMIT, absint( $limit ) ) );

		if ( ! self::valid_scope( $scope ) ) {
			return array( 'items' => array(), 'total' => 0, 'pages' => 0 );
		}
		if ( in_array( $scope, array( 'product_cat', 'category' ), true ) ) {
			if ( ! taxonomy_exists( $scope ) ) {
				return array( 'items' => array(), 'total' => 0, 'pages' => 0 );
			}
			$args = array(
				'taxonomy' => $scope,
				'hide_empty' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required native termmeta test, paginated output.
				'meta_query' => array(
					'relation' => 'OR',
					array( 'key' => 'thumbnail_id', 'compare' => 'NOT EXISTS' ),
					array( 'key' => 'thumbnail_id', 'value' => '0', 'compare' => '=' ),
					array( 'key' => 'thumbnail_id', 'value' => '', 'compare' => '=' ),
				),
			);
			$total = get_terms( array_merge( $args, array( 'fields' => 'count' ) ) );
			$total = is_wp_error( $total ) ? 0 : absint( $total );
			$terms = get_terms( array_merge(
				$args,
				array( 'number' => $limit, 'offset' => ( $page - 1 ) * $limit, 'orderby' => 'name', 'order' => 'ASC' )
			) );
			$items = array();
			foreach ( is_wp_error( $terms ) ? array() : (array) $terms as $term ) {
				$items[] = array( 'id' => absint( $term->term_id ), 'title' => (string) $term->name );
			}
			return array( 'items' => $items, 'total' => $total, 'pages' => (int) ceil( $total / $limit ) );
		}

		if ( ! post_type_exists( $scope ) ) {
			return array( 'items' => array(), 'total' => 0, 'pages' => 0 );
		}
		$query = new WP_Query(
			array(
				'post_type' => $scope,
				'post_status' => array( 'publish', 'future', 'private', 'draft', 'pending' ),
				'posts_per_page' => $limit,
				'paged' => $page,
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'ASC',
				'ignore_sticky_posts' => true,
				'no_found_rows' => false,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Native thumbnail metadata, bounded result set.
				'meta_query' => array(
					'relation' => 'OR',
					array( 'key' => '_thumbnail_id', 'compare' => 'NOT EXISTS' ),
					array( 'key' => '_thumbnail_id', 'value' => '0', 'compare' => '=' ),
					array( 'key' => '_thumbnail_id', 'value' => '', 'compare' => '=' ),
				),
			)
		);
		$items = array();
		foreach ( (array) $query->posts as $id ) {
			$items[] = array( 'id' => absint( $id ), 'title' => get_the_title( $id ) );
		}
		return array(
			'items' => $items,
			'total' => absint( $query->found_posts ),
			'pages' => absint( $query->max_num_pages ),
		);
	}

	/**
	 * A read-only look-up of existing category relations. The old SEO relations
	 * table is optional; no old plugin PHP function or custom table is required
	 * to activate this plugin. Native Core parent metadata works independently.
	 *
	 * @param string $scope Source kind.
	 * @param int    $id Source ID.
	 * @return array<string,int[]> Term IDs keyed by taxonomy.
	 */
	public static function related_terms( $scope, $id ) {
		static $cache = array();
		$id = absint( $id );
		$cache_key = sanitize_key( $scope ) . ':' . $id;
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}
		$terms = array( 'product_cat' => array(), 'category' => array() );
		if ( ! $id ) {
			return $terms;
		}
		if ( 'product_cat' === $scope || 'category' === $scope ) {
			$terms[ $scope ][] = $id;
		} elseif ( 'product' === $scope ) {
			$terms['product_cat'] = self::native_terms( $id, 'product_cat' );
		} elseif ( in_array( $scope, array( 'page', 'post' ), true ) ) {
			$terms['product_cat'] = self::native_terms( $id, 'product_cat' );
			$terms['category'] = self::native_terms( $id, 'category' );
			$terms['product_cat'] = array_merge( $terms['product_cat'], self::relation_categories( $scope, $id ) );

			// Current Core uses native parent meta for the SEO hierarchy.
			if ( 'page' === $scope ) {
				$terms['product_cat'] = array_merge( $terms['product_cat'], self::core_categories( $id ) );
			}

			// Canonical product categories outrank ordinary blog categories, including
			// generic "Uncategorized". Never propose that unrelated blog image when
			// the editorial content is linked to a definite WooCommerce category.
			if ( array_filter( $terms['product_cat'] ) ) {
				$terms['category'] = array();
			}
		}

		$terms = apply_filters( 'taxocommerce_images_assignment_related_terms', $terms, $scope, $id );
		if ( ! is_array( $terms ) ) {
			return array( 'product_cat' => array(), 'category' => array() );
		}
		$validated = array( 'product_cat' => array(), 'category' => array() );
		foreach ( array_keys( $validated ) as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			foreach ( array_slice( array_unique( array_filter( array_map( 'absint', (array) ( $terms[ $taxonomy ] ?? array() ) ) ) ), 0, 20 ) as $term_id ) {
				if ( term_exists( $term_id, $taxonomy ) ) {
					$validated[ $taxonomy ][] = $term_id;
				}
			}
		}
		$cache[ $cache_key ] = $validated;
		return $validated;
	}

	/**
	 * Native taxonomy relations only (no title/keyword guesses).
	 *
	 * @param int $id Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function native_terms( $id, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
		return is_wp_error( $ids ) ? array() : array_map( 'absint', (array) $ids );
	}

	/**
	 * Existing SEO relations, when its table is present. This is read-only and
	 * optional; Images neither creates nor depends upon that table.
	 *
	 * @param string $scope Post or page.
	 * @param int $id WordPress post ID.
	 * @return int[]
	 */
	private static function relation_categories( $scope, $id ) {
		global $wpdb;
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$table = self::relation_table();
		if ( ! $table ) {
			return array();
		}
		if ( 'post' === $scope ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared lookup max 20 IDs, related_terms memoized.
			$ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT target_id FROM %i
					WHERE source_type = 'post' AND source_id = %d
					AND target_type = 'product_cat' AND relation_type = 'post_to_category'
					LIMIT 20",
					$table,
					$id
				)
			);
			return array_values( array_unique( array_filter( array_map( 'absint', (array) $ids ) ) ) );
		}

		// Legacy canonical direct mappings, including editorial landing pages.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared lookup max 20, memoized for this request.
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT target_id FROM %i
				WHERE source_id = %d AND source_type IN ('page','landing','hub_secondary','hub_primary','cluster')
				AND target_type = 'product_cat'
				AND relation_type IN ('landing_to_category','hub_secondary_to_category','page_to_category')
				LIMIT 20",
				$table,
				$id
			)
		);

		// Primary hub -> secondary hub -> product category.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL, prepared identifiers and ID, max 20.
		$primary_ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT c.target_id FROM %i h
				JOIN %i c ON c.source_type = 'hub_secondary' AND c.source_id = h.target_id
					AND c.target_type = 'product_cat' AND c.relation_type = 'hub_secondary_to_category'
				WHERE h.source_type = 'hub_primary' AND h.source_id = %d
					AND h.target_type = 'hub_secondary' AND h.relation_type = 'hub_primary_to_hub_secondary'
				LIMIT 20",
				$table,
				$table,
				$id
			)
		);

		// Cluster -> primary hub -> secondary hub -> product category.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixed SQL, prepared identifiers and ID, max 20.
		$cluster_ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT c.target_id FROM %i cp
				JOIN %i hs ON hs.source_type = 'hub_primary' AND hs.source_id = cp.target_id
					AND hs.target_type = 'hub_secondary' AND hs.relation_type = 'hub_primary_to_hub_secondary'
				JOIN %i c ON c.source_type = 'hub_secondary' AND c.source_id = hs.target_id
					AND c.target_type = 'product_cat' AND c.relation_type = 'hub_secondary_to_category'
				WHERE cp.source_type = 'cluster' AND cp.source_id = %d
					AND cp.target_type = 'hub_primary' AND cp.relation_type = 'cluster_to_primary'
				LIMIT 20",
				$table,
				$table,
				$table,
				$id
			)
		);
		return array_values( array_unique( array_filter( array_map( 'absint', array_merge( $ids, $primary_ids, $cluster_ids ) ) ) ) );
	}

	/**
	 * Optional legacy relation table, cached per request.
	 *
	 * @return string
	 */
	private static function relation_table() {
		global $wpdb;
		static $table = null;
		if ( null === $table ) {
			$name = $wpdb->prefix . 'seo_relations';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only presence lookup, cached per request.
			$table = $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $name ) ) ) ? $name : '';
		}
		return $table;
	}

	/**
	 * Direct SEO children, not a flattened list of descendant categories.
	 * Native metadata and optional legacy relations are both supported.
	 *
	 * @param int $id Page ID.
	 * @return array
	 */
	private static function hierarchy_children( $id ) {
		global $wpdb;
		$role = sanitize_key( (string) get_post_meta( $id, '_taxocommerce_core_seo_role', true ) );
		$pages = array();
		$terms = array();
		$keys = array(
			'cluster' => '_taxocommerce_core_parent_cluster',
			'hub_primary' => '_taxocommerce_core_parent_hub_primary',
		);
		if ( isset( $keys[ $role ] ) ) {
			$pages = get_posts( array(
				'post_type' => 'page',
				'post_status' => array( 'publish', 'future', 'private' ),
				'posts_per_page' => -1,
				'fields' => 'ids',
				'orderby' => 'ID',
				'order' => 'ASC',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Direct hierarchy children only; no arbitrary cutoff.
				'meta_query' => array( array( 'key' => $keys[ $role ], 'value' => (string) $id ) ),
			) );
		}
		if ( 'hub_secondary' === $role && taxonomy_exists( 'product_cat' ) ) {
			$result = get_terms( array(
				'taxonomy' => 'product_cat',
				'hide_empty' => false,
				'fields' => 'ids',
				'orderby' => 'term_id',
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Direct hierarchy children only.
				'meta_query' => array( array( 'key' => '_taxocommerce_core_parent_hub_secondary', 'value' => (string) $id ) ),
			) );
			$terms = is_wp_error( $result ) ? array() : $result;
		}
		$table = self::relation_table();
		if ( $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional legacy direct edges, prepared IDs and identifier.
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT DISTINCT target_id, target_type FROM %i WHERE source_id = %d AND (
					(source_type = 'cluster' AND target_type = 'hub_primary' AND relation_type = 'cluster_to_primary')
					OR (source_type = 'hub_primary' AND target_type = 'hub_secondary' AND relation_type = 'hub_primary_to_hub_secondary')
					OR (source_type = 'hub_secondary' AND target_type = 'product_cat' AND relation_type = 'hub_secondary_to_category')
				) ORDER BY target_id ASC",
				$table, $id
			) );
			foreach ( (array) $rows as $row ) {
				if ( 'product_cat' === $row->target_type ) {
					if ( '' === $role || 'hub_secondary' === $role ) { $terms[] = $row->target_id; }
				} elseif ( '' === $role || ( 'cluster' === $role && 'hub_primary' === $row->target_type ) || ( 'hub_primary' === $role && 'hub_secondary' === $row->target_type ) ) {
					$pages[] = $row->target_id;
				}
			}
		}
		$children = array();
		foreach ( array_unique( array_map( 'absint', $pages ) ) as $child ) {
			if ( $child !== $id && 'page' === get_post_type( $child ) && in_array( get_post_status( $child ), array( 'publish', 'future', 'private' ), true ) ) {
				$children[] = array( 'scope' => 'page', 'id' => $child );
			}
		}
		foreach ( array_unique( array_map( 'absint', $terms ) ) as $child ) {
			if ( taxonomy_exists( 'product_cat' ) && term_exists( $child, 'product_cat' ) ) {
				$children[] = array( 'scope' => 'product_cat', 'id' => $child );
			}
		}
		return $children;
	}

	/**
	 * Native Core parent metadata, without requiring TaxoCommerce Core classes.
	 *
	 * @param int $page_id Page.
	 * @return int[]
	 */
	private static function core_categories( $page_id ) {
		if ( ! taxonomy_exists( 'product_cat' ) ) {
			return array();
		}
		$role = sanitize_key( (string) get_post_meta( $page_id, '_taxocommerce_core_seo_role', true ) );
		if ( 'hub_secondary' === $role ) {
			$secondaries = array( $page_id );
		} elseif ( 'hub_primary' === $role ) {
			$secondaries = self::linked_pages( '_taxocommerce_core_parent_hub_primary', array( $page_id ) );
		} elseif ( 'cluster' === $role ) {
			$primaries = self::linked_pages( '_taxocommerce_core_parent_cluster', array( $page_id ) );
			$secondaries = self::linked_pages( '_taxocommerce_core_parent_hub_primary', $primaries );
		} else {
			$secondaries = array();
		}

		$ids = array();
		foreach ( array_slice( $secondaries, 0, 15 ) as $secondary_id ) {
			$children = get_terms(
				array(
					'taxonomy' => 'product_cat',
					'hide_empty' => false,
					'number' => 20,
					'fields' => 'ids',
					// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Native Core term relation, limited to 20 IDs.
					'meta_query' => array(
						array(
							'key' => '_taxocommerce_core_parent_hub_secondary',
							'value' => (string) $secondary_id,
						),
					),
				)
			);
			if ( ! is_wp_error( $children ) ) {
				$ids = array_merge( $ids, array_map( 'absint', (array) $children ) );
			}
			if ( count( $ids ) >= 20 ) {
				break;
			}
		}
		return array_slice( array_unique( $ids ), 0, 20 );
	}

	/**
	 * Find pages linked through Core parent metadata.
	 *
	 * @param string $key Native meta key.
	 * @param int[] $parents Parent IDs.
	 * @return int[]
	 */
	private static function linked_pages( $key, $parents ) {
		$parents = array_slice( array_filter( array_map( 'absint', (array) $parents ) ), 0, 15 );
		if ( ! $parents ) {
			return array();
		}
		return array_map( 'absint', get_posts(
			array(
				'post_type' => 'page',
				'post_status' => array( 'publish', 'future', 'private' ),
				'posts_per_page' => 20,
				'fields' => 'ids',
				'no_found_rows' => true,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Core parent relation, bounded to 20 pages.
				'meta_query' => array(
					array( 'key' => $key, 'value' => array_map( 'strval', $parents ), 'compare' => 'IN' ),
				),
			)
		) );
	}

	/**
	 * Attachment is a real, locally readable image in WordPress Media.
	 *
	 * @param int $attachment_id Media ID.
	 * @return bool
	 */
	private static function valid_media( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}
		$file = get_attached_file( $attachment_id );
		return is_string( $file ) && '' !== $file && is_file( $file ) && is_readable( $file );
	}

	/**
	 * Deterministic, category-specific Media candidates.
	 *
	 * 1. Direct SEO child thumbnail or a verified descendant; otherwise related category.
	 * 2. Featured images from products in that same WooCommerce category.
	 * 3. Product gallery entries from that same category.
	 * On native WordPress post categories, use posts within the category.
	 * Never search Media globally or access supplier images.
	 *
	 * @param string $scope Object type.
	 * @param int $id Object ID.
	 * @param int $limit Maximum candidate images.
	 * @return array
	 */
	public static function candidates( $scope, $id, $limit = 4 ) {
		return self::resolve_candidates( $scope, $id, $limit, array() );
	}

	/**
	 * Resolve candidates along verified children, guarding malformed cycles.
	 *
	 * @param string $scope Object type.
	 * @param int    $id Object ID.
	 * @param int    $limit Maximum candidates.
	 * @param array  $visited Ancestor keys.
	 * @return array
	 */
	private static function resolve_candidates( $scope, $id, $limit, $visited ) {
		$key = $scope . ':' . absint( $id );
		if ( isset( $visited[ $key ] ) || count( $visited ) >= 5 || ! self::valid_scope( $scope ) ) {
			return array();
		}
		$visited[ $key ] = true;
		$limit = max( 1, min( 8, absint( $limit ) ) );
		// A product never borrows the image of another product or a category.
		if ( 'product' === $scope ) {
			$own = array();
			foreach ( array_unique( array_map( 'absint', explode( ',', (string) get_post_meta( $id, '_product_image_gallery', true ) ) ) ) as $image ) {
				if ( self::valid_media( $image ) ) {
					$own[] = array( 'id' => $image, 'label' => __( 'Imagen de este mismo producto', 'taxocommerce-images' ), 'term_id' => 0 );
					if ( count( $own ) >= $limit ) { break; }
				}
			}
			if ( count( $own ) < $limit ) {
				$attached = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => absint( $id ), 'post_mime_type' => 'image', 'fields' => 'ids', 'posts_per_page' => 12, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true ) );
				foreach ( $attached as $image ) {
					if ( ! in_array( (int) $image, array_column( $own, 'id' ), true ) && self::valid_media( $image ) ) {
						$own[] = array( 'id' => (int) $image, 'label' => __( 'Imagen de este mismo producto', 'taxocommerce-images' ), 'term_id' => 0 );
						if ( count( $own ) >= $limit ) { break; }
					}
				}
			}
			return $own;
		}
		$found = array();

		$add = static function ( $attachment_id, $label, $term_id ) use ( &$found, $limit ) {
			$attachment_id = absint( $attachment_id );
			if ( count( $found ) >= $limit || isset( $found[ $attachment_id ] ) || ! self::valid_media( $attachment_id ) ) {
				return;
			}
			$found[ $attachment_id ] = array(
				'id' => $attachment_id,
				'label' => sanitize_text_field( $label ),
				'term_id' => absint( $term_id ),
			);
		};

		// A parent's immediate children outrank flattened category/product fallbacks.
		if ( 'page' === $scope ) {
			$children = self::hierarchy_children( $id );
			foreach ( $children as $child ) {
				$child_id = $child['id'];
				if ( isset( $visited[ $child['scope'] . ':' . $child_id ] ) ) { continue; }
				if ( 'page' === $child['scope'] ) {
					$add( get_post_thumbnail_id( $child_id ), get_the_title( $child_id ), 0 );
				} else {
					$term = get_term( $child_id, 'product_cat' );
					if ( $term && ! is_wp_error( $term ) ) {
						$add( get_term_meta( $child_id, 'thumbnail_id', true ), $term->name, $child_id );
					}
				}
				if ( count( $found ) >= $limit ) { return array_values( $found ); }
			}
			// Resolve missing children without writing to other objects. This makes
			// assignment independent of the order in which the groups are run.
			foreach ( $children as $child ) {
				foreach ( self::resolve_candidates( $child['scope'], $child['id'], $limit, $visited ) as $candidate ) {
					$add( $candidate['id'], $candidate['label'], $candidate['term_id'] );
					if ( count( $found ) >= $limit ) { return array_values( $found ); }
				}
			}
			if ( $found ) { return array_values( $found ); }
		}

		$terms = self::related_terms( $scope, $id );
		// Prioritize *all* explicitly related category thumbnails first.
		foreach ( $terms as $taxonomy => $term_ids ) {
			foreach ( $term_ids as $term_id ) {
				$term = get_term( $term_id, $taxonomy );
				if ( ! $term || is_wp_error( $term ) ) {
					continue;
				}
				$add( get_term_meta( $term_id, 'thumbnail_id', true ), sprintf( 'Categoría: %s', $term->name ), $term_id );
			}
		}
		if ( count( $found ) >= $limit ) {
			return array_values( $found );
		}

		// Then take media from items in those very same categories.
		foreach ( $terms as $taxonomy => $term_ids ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			foreach ( $term_ids as $term_id ) {
				$kind = 'product_cat' === $taxonomy ? 'product' : 'post';
				if ( ! post_type_exists( $kind ) ) {
					continue;
				}
				$page = 1;
				do {
					$ids = get_posts(
						array(
							'post_type' => $kind,
							'post_status' => 'publish',
							'posts_per_page' => 150,
							'paged' => $page,
							'fields' => 'ids',
							'orderby' => 'ID',
							'order' => 'DESC',
							'no_found_rows' => true,
							'update_post_meta_cache' => true,
							'update_post_term_cache' => false,
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Fetch only items with local image references.
							'meta_query' => array(
								'relation' => 'OR',
								array( 'key' => '_thumbnail_id', 'value' => 0, 'compare' => '>', 'type' => 'NUMERIC' ),
								array( 'key' => '_product_image_gallery', 'value' => '', 'compare' => '!=' ),
							),
							// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Only verified related product categories, max 150 IDs.
							'tax_query' => array(
								array(
									'taxonomy' => $taxonomy,
									'field' => 'term_id',
									'terms' => array( $term_id ),
									'include_children' => true,
								),
							),
						)
					);
					// Prefer featured images to gallery images.
					foreach ( (array) $ids as $post_id ) {
						$add( get_post_thumbnail_id( $post_id ), sprintf( 'Producto de la categoría: %s', get_the_title( $post_id ) ), $term_id );
						if ( count( $found ) >= $limit ) {
							return array_values( $found );
						}
					}
					if ( 'product' === $kind ) {
						foreach ( (array) $ids as $post_id ) {
							$gallery = explode( ',', (string) get_post_meta( $post_id, '_product_image_gallery', true ) );
							foreach ( $gallery as $gallery_id ) {
								$add( absint( $gallery_id ), sprintf( 'Galería del producto: %s', get_the_title( $post_id ) ), $term_id );
								if ( count( $found ) >= $limit ) {
									return array_values( $found );
								}
							}
						}
					}
					++$page;
				} while ( count( $ids ) === 150 );
			}
		}
		return array_values( $found );
	}

	/**
	 * Verify that the target exists and is editable by the current user.
	 *
	 * @param string $scope Object kind.
	 * @param int $id Object ID.
	 * @return bool
	 */
	private static function editable_target( $scope, $id ) {
		$id = absint( $id );
		if ( ! $id || ! self::valid_scope( $scope ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( in_array( $scope, array( 'product_cat', 'category' ), true ) ) {
			$term = get_term( $id, $scope );
			return $term instanceof WP_Term && current_user_can( 'edit_term', $id );
		}
		return $scope === get_post_type( $id ) && current_user_can( 'edit_post', $id );
	}

	/**
	 * Apply a chosen local attachment only when the target is still unassigned.
	 * No provider URLs, auto-imports or new image indexes.
	 *
	 * @param string $scope Object kind.
	 * @param int $id Object ID.
	 * @param int $attachment_id WP Media ID.
	 * @return bool
	 */
	private static function apply( $scope, $id, $attachment_id ) {
		if ( ! self::editable_target( $scope, $id ) || self::has_image( $scope, $id ) || ! self::valid_media( $attachment_id ) ) {
			return false;
		}
		if ( in_array( $scope, array( 'product_cat', 'category' ), true ) ) {
			return false !== update_term_meta( $id, 'thumbnail_id', $attachment_id );
		}
		return (bool) set_post_thumbnail( $id, $attachment_id );
	}

	/**
	 * Assign an explicitly chosen existing WordPress Media image.
	 *
	 * Manual selection may choose any valid local image because the administrator
	 * is making the decision explicitly. Existing assignments are never replaced.
	 *
	 * @param string $scope Object kind.
	 * @param int    $id Object ID.
	 * @param int    $attachment_id Existing Media attachment ID.
	 * @return true|WP_Error
	 */
	public static function assign_from_media( $scope, $id, $attachment_id ) {
		$scope = sanitize_key( (string) $scope );
		$id = absint( $id );
		$attachment_id = absint( $attachment_id );

		if ( ! self::editable_target( $scope, $id ) ) {
			return new WP_Error( 'taxocommerce_images_media_target', __( 'El elemento no existe o no se puede editar.', 'taxocommerce-images' ) );
		}
		if ( self::has_image( $scope, $id ) ) {
			return new WP_Error( 'taxocommerce_images_media_existing', __( 'El elemento ya tiene una imagen asignada.', 'taxocommerce-images' ) );
		}
		if ( ! self::valid_media( $attachment_id ) ) {
			return new WP_Error( 'taxocommerce_images_media_invalid', __( 'La imagen seleccionada ya no está disponible en Media o su archivo local no existe.', 'taxocommerce-images' ) );
		}
		if ( ! self::apply( $scope, $id, $attachment_id ) ) {
			return new WP_Error( 'taxocommerce_images_media_assign', __( 'No se pudo asignar la imagen seleccionada.', 'taxocommerce-images' ) );
		}
		return true;
	}

	/**
	 * Save navigation and operation results without leaking filesystem paths.
	 *
	 * @param string $scope Group.
	 * @param string $kind Notice status.
	 * @param string $message Short message.
	 * @return void
	 */
	private static function redirect( $scope, $kind, $message ) {
		wp_safe_redirect( add_query_arg(
			array(
				'page' => 'taxocommerce-images',
				'tab' => 'assignment',
				'tc_result' => sanitize_key( $kind ),
				'tc_message' => sanitize_text_field( $message ),
			),
			admin_url( 'admin.php' )
		) );
		exit;
	}

	/**
	 * Validate the submitted scope and target before any write action.
	 *
	 * @param string $action Nonce action.
	 * @return array{scope:string,id:int}
	 */
	private static function guard( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos para asignar imágenes.', 'taxocommerce-images' ) );
		}
		check_admin_referer( $action, 'taxocommerce_images_nonce' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- check_admin_referer() already completed at start of guard().
		$scope = isset( $_POST['scope'] ) && is_string( $_POST['scope'] )
			? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard() before POST access.
		$id = isset( $_POST['object_id'] ) && is_scalar( $_POST['object_id'] )
			? absint( $_POST['object_id'] ) : 0;
		if ( ! self::valid_scope( $scope ) ) {
			wp_die( esc_html__( 'Tipo de contenido no válido.', 'taxocommerce-images' ) );
		}
		return array( 'scope' => $scope, 'id' => $id );
	}

	/**
	 * Assign a selected candidate already in the related category.
	 *
	 * @return void
	 */
	public static function handle_assign_one() {
		// Explicit verification is repeated in guard(); both are intentionally kept.
		check_admin_referer( 'taxocommerce_images_assign_one', 'taxocommerce_images_nonce' );
		$data = self::guard( 'taxocommerce_images_assign_one' );
		$scope = $data['scope'];
		$id = $data['id'];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard() before POST access.
		$attachment_id = isset( $_POST['attachment_id'] ) && is_scalar( $_POST['attachment_id'] )
			? absint( $_POST['attachment_id'] ) : 0;
		$allowed = wp_list_pluck( self::candidates( $scope, $id, 8 ), 'id' );
		if ( ! in_array( $attachment_id, $allowed, true ) ) {
			self::redirect( $scope, 'error', __( 'La imagen no pertenece a las categorías relacionadas o ya no está disponible.', 'taxocommerce-images' ) );
		}
		if ( self::apply( $scope, $id, $attachment_id ) ) {
			self::redirect( $scope, 'ok', __( 'Imagen relacionada asignada correctamente.', 'taxocommerce-images' ) );
		}
		self::redirect( $scope, 'error', __( 'No se pudo asignar la imagen o el contenido ya tenía una imagen.', 'taxocommerce-images' ) );
	}

	/**
	 * Assign an image explicitly selected from the native WordPress Media modal.
	 *
	 * @return void
	 */
	public static function handle_assign_media() {
		check_admin_referer( 'taxocommerce_images_assign_media', 'taxocommerce_images_nonce' );
		$data = self::guard( 'taxocommerce_images_assign_media' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by guard() before POST access.
		$attachment_id = isset( $_POST['attachment_id'] ) && is_scalar( $_POST['attachment_id'] )
			? absint( $_POST['attachment_id'] ) : 0;
		$result = self::assign_from_media( $data['scope'], $data['id'], $attachment_id );
		if ( is_wp_error( $result ) ) {
			self::redirect( $data['scope'], 'error', $result->get_error_message() );
		}
		self::redirect( $data['scope'], 'ok', __( 'Imagen existente de Media asignada correctamente.', 'taxocommerce-images' ) );
	}

	/**
	 * Import only a current, explicitly selected candidate of this product.
	 *
	 * @param int    $id Product ID.
	 * @param string $selection SHA-256 of the current registered URL.
	 * @return true|WP_Error
	 */
	public static function assign_from_supplier( $id, $selection ) {
		$id = absint( $id );
		if ( ! self::editable_target( 'product', $id ) || ! current_user_can( 'upload_files' ) || self::has_image( 'product', $id ) ) {
			return new WP_Error( 'tci_supplier_permission', __( 'No se puede importar la imagen de este producto.', 'taxocommerce-images' ) );
		}
		if ( ! is_string( $selection ) || ! preg_match( '/^[a-f0-9]{64}$/D', $selection ) ) {
			return new WP_Error( 'tci_supplier_selection', __( 'Selecciona una imagen válida del proveedor.', 'taxocommerce-images' ) );
		}
		$attachment = self::import_supplier_image( $id, $selection );
		if ( is_wp_error( $attachment ) ) {
			$error = $attachment->get_error_data();
			$error = is_array( $error ) ? $error : array();
			// Preserve the automatic resume cursor; a manual attempt is separate.
			update_post_meta( $id, '_taxocommerce_images_supplier_manual_result', array(
				'code' => $attachment->get_error_code(),
				'http_status' => absint( $error['http_status'] ?? 0 ),
				'transport_code' => sanitize_key( $error['transport_code'] ?? '' ),
				'at' => current_time( 'mysql' ),
			) );
			return $attachment;
		}
		if ( ! self::apply( 'product', $id, $attachment ) ) {
			return new WP_Error( 'tci_supplier_assign_failed', __( 'La imagen está en Media, pero no se ha podido asignar.', 'taxocommerce-images' ) );
		}
		update_post_meta( $id, '_taxocommerce_images_supplier_assignment', array( 'status' => 'assigned', 'attachment_id' => $attachment, 'source' => 'supplier', 'at' => current_time( 'mysql' ) ) );
		return true;
	}

	/** Handle an explicit, nonce-protected supplier image selection. */
	public static function handle_assign_supplier() {
		check_admin_referer( 'taxocommerce_images_assign_supplier', 'taxocommerce_images_nonce' );
		$data = self::guard( 'taxocommerce_images_assign_supplier' );
		if ( 'product' !== $data['scope'] || ! self::editable_target( 'product', $data['id'] ) || ! current_user_can( 'upload_files' ) ) {
			self::redirect( 'product', 'error', __( 'No tienes permisos para importar esta imagen.', 'taxocommerce-images' ) );
		}
		$selection = isset( $_POST['supplier_selection'] ) && is_string( $_POST['supplier_selection'] ) ? sanitize_text_field( wp_unslash( $_POST['supplier_selection'] ) ) : '';
		$authorized = isset( $_POST['supplier_authorized'] ) && is_string( $_POST['supplier_authorized'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['supplier_authorized'] ) );
		if ( ! $authorized ) {
			self::redirect( 'product', 'error', __( 'Confirma que puedes utilizar la imagen del proveedor.', 'taxocommerce-images' ) );
		}
		$result = self::assign_from_supplier( $data['id'], $selection );
		if ( is_wp_error( $result ) ) {
			$error = $result->get_error_data();
			$http = is_array( $error ) ? absint( $error['http_status'] ?? 0 ) : 0;
			$transport = is_array( $error ) ? sanitize_key( $error['transport_code'] ?? '' ) : '';
			$detail = $http ? ' (HTTP ' . $http . ')' : ( $transport ? ' (' . $transport . ')' : '' );
			self::redirect( 'product', 'error', $result->get_error_message() . $detail );
		}
		self::redirect( 'product', 'ok', __( 'Imagen del proveedor importada y asignada correctamente.', 'taxocommerce-images' ) );
	}

	/**
	 * Assign at most 25 items per request, first eligible category candidate.
	 *
	 * @return void
	 */
	public static function process_assignment_batch( $scope, $after_id = 0, $run = '' ) {
		if ( ! current_user_can( 'manage_options' ) || ! self::valid_scope( $scope ) ) { return new WP_Error( 'permission', 'Sin permisos o tipo no válido.' ); }
		$after_id = absint( $after_id );
		$process = self::process_key( $scope );
		$limit = max( 1, min( self::BULK_LIMIT, TaxoCommerce_Images_Load::batch_size( $process ) ) );
		$post_filter = static function ( $where, $query ) use ( $scope, $after_id ) {
			global $wpdb;
			if ( $scope === $query->get( 'post_type' ) && $query->get( 'meta_query' ) ) { $where .= $wpdb->prepare( " AND {$wpdb->posts}.ID > %d", $after_id ); }
			return $where;
		};
		$term_args = static function ( $args, $taxonomies ) use ( $scope ) {
			if ( in_array( $scope, (array) $taxonomies, true ) && ! empty( $args['meta_query'] ) ) { $args['orderby'] = 'term_id'; $args['order'] = 'ASC'; }
			return $args;
		};
		$term_filter = static function ( $clauses, $taxonomies, $args ) use ( $scope, $after_id ) {
			global $wpdb;
			if ( in_array( $scope, (array) $taxonomies, true ) && ! empty( $args['meta_query'] ) ) { $clauses['where'] .= $wpdb->prepare( ' AND t.term_id > %d', $after_id ); }
			return $clauses;
		};
		add_filter( 'posts_where', $post_filter, 10, 2 );
		add_filter( 'get_terms_args', $term_args, 10, 2 );
		add_filter( 'terms_clauses', $term_filter, 10, 3 );
		try { $report = self::missing( $scope, 1, $limit ); }
		finally {
			remove_filter( 'posts_where', $post_filter, 10 );
			remove_filter( 'get_terms_args', $term_args, 10 );
			remove_filter( 'terms_clauses', $term_filter, 10 );
		}
		$assigned = 0;
		$assigned_media = 0;
		$assigned_supplier = 0;
		$seen = 0;
		$priority = TaxoCommerce_Images_Load::priority( $process );
		$budget = array( 1 => 3, 2 => 5, 3 => 6, 4 => 8, 5 => 11 )[ $priority ];
		$deadline = microtime( true ) + $budget;
		foreach ( $report['items'] as $item ) {
			if ( '' !== $run && TaxoCommerce_Images_Background::is_stopped( $process, $run ) ) { break; }
			if ( $seen && ( microtime( true ) >= $deadline || ( null !== TaxoCommerce_Images_Load::memory_percent() && TaxoCommerce_Images_Load::memory_percent() >= 75 ) ) ) { break; }
			$id = absint( $item['id'] );
			$candidates = self::candidates( $scope, $id, 1 );
			$attachment = $candidates ? $candidates[0]['id'] : 0;
			if ( ! $attachment && 'product' === $scope && self::editable_target( $scope, $id ) && ! self::has_image( $scope, $id ) ) {
				$attachment = self::import_supplier_image( $id );
				if ( is_wp_error( $attachment ) ) {
					$error_data = $attachment->get_error_data();
					$error_data = is_array( $error_data ) ? $error_data : array();
					$more = 'tci_supplier_more' === $attachment->get_error_code();
					update_post_meta( $id, '_taxocommerce_images_supplier_assignment', array(
						'status' => $more ? 'searching' : 'pending',
						'code' => $attachment->get_error_code(),
						'attempts' => absint( $error_data['attempts'] ?? 0 ),
						'candidates' => absint( $error_data['candidates'] ?? 0 ),
						'http_status' => absint( $error_data['http_status'] ?? 0 ),
						'transport_code' => sanitize_key( $error_data['transport_code'] ?? '' ),
						'next_offset' => absint( $error_data['next_offset'] ?? 0 ),
						'fingerprint' => (string) ( $error_data['fingerprint'] ?? '' ),
						'policy' => self::PRODUCT_ASSIGNMENT_POLICY,
						'at' => current_time( 'mysql' ),
					) );
					// Do not advance the product cursor before exhausting its gallery.
					if ( $more ) { break; }
					$attachment = 0;
				}
			}
			if ( ! $attachment && 'product_cat' === $scope ) {
				$attachment = self::category_supplier_image( $id, $run, $deadline );
				if ( is_wp_error( $attachment ) ) { break; }
			}
			if ( $attachment && self::apply( $scope, $id, $attachment ) ) {
				++$assigned;
				if ( $candidates ) { ++$assigned_media; } else { ++$assigned_supplier; }
				if ( 'product' === $scope ) { update_post_meta( $id, '_taxocommerce_images_supplier_assignment', array( 'status' => 'assigned', 'attachment_id' => $attachment, 'source' => $candidates ? 'media' : 'supplier', 'at' => current_time( 'mysql' ) ) ); }
			} elseif ( $attachment && 'product' === $scope && ! self::has_image( $scope, $id ) ) {
				update_post_meta( $id, '_taxocommerce_images_supplier_assignment', array( 'status' => 'pending', 'code' => 'tci_supplier_assign_failed', 'at' => current_time( 'mysql' ) ) );
			}
			++$seen;
			$after_id = max( $after_id, $id );
		}
		$all = self::missing( $scope, 1, 1 );
		return array( 'seen' => $seen, 'assigned' => $assigned, 'assigned_media' => $assigned_media, 'assigned_supplier' => $assigned_supplier, 'cursor' => $after_id, 'remaining' => $all['total'], 'done' => ( $seen === count( $report['items'] ) && $seen < $limit ) || 0 === $all['total'], 'batch' => $limit );
	}


	/**
	 * Prefer this product's active supplier registry, with bounded alternatives
	 * from its own accepted inventory. Never guess by title, SKU or category.
	 *
	 * @param int $id WooCommerce product ID.
	 * @return string[] Candidate URLs, ordered and deduplicated for the exact product.
	 */
	public static function supplier_urls( $id ) {
		return self::resolve_supplier_urls( $id, false, false );
	}

	/**
	 * Assignment only: read the exact linked catalogue independently of its
	 * commercial state. Explicit manual review can also show inactive registry
	 * URLs; automatic imports retain the active-registry policy.
	 *
	 * @param int  $id Product ID.
	 * @param bool $manual Include inactive registered URLs for manual selection.
	 * @return string[]
	 */
	public static function assignment_supplier_urls( $id, $manual = false ) {
		return self::resolve_supplier_urls( $id, true, (bool) $manual );
	}

	private static function resolve_supplier_urls( $id, $all_catalog_states, $include_inactive ) {
		$id = absint( $id );
		if ( ! $id ) { return array(); }
		$schema = self::supplier_image_schema();
		$registered = array();
		$catalog_rows = self::catalog_image_rows( $id, $all_catalog_states );
		if ( $schema ) {
			global $wpdb;
			$order = array();
			foreach ( array( 'is_primary', 'position', 'id' ) as $column ) {
				if ( in_array( $column, $schema['columns'], true ) ) {
					$order[] = $column . ( 'is_primary' === $column ? ' DESC' : ' ASC' );
				}
			}
			$order_sql = esc_sql( $order ? ' ORDER BY ' . implode( ', ', $order ) : ' ORDER BY image_url ASC' );
			foreach ( $schema['keys'] as $key ) {
				if ( 'object_id' === $key && in_array( 'product_id', $schema['keys'], true ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed optional predicate and allowlisted SQL ordering; all input values are prepared.
					$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT image_url FROM %i WHERE %i = %d AND (status = %s OR %d = 1) AND image_url REGEXP %s AND (product_id IS NULL OR product_id = 0)' . $order_sql, $schema['table'], $key, $id, 'active', (int) $include_inactive, '^[[:space:]]*https?://' ) );
				} else {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed schema-key identifier and allowlisted SQL ordering; all input values are prepared.
					$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT image_url FROM %i WHERE %i = %d AND (status = %s OR %d = 1) AND image_url REGEXP %s' . $order_sql, $schema['table'], $key, $id, 'active', (int) $include_inactive, '^[[:space:]]*https?://' ) );
				}
				foreach ( (array) $rows as $url ) {
					$url = trim( (string) $url );
					if ( preg_match( '#^https?://#i', $url ) && ! in_array( $url, $registered, true ) ) { $registered[] = $url; }
				}
			}
			// A verified inventory row can own images before product_id is populated.
			if ( in_array( 'catalog_row_id', $schema['columns'], true ) && in_array( 'product_id', $schema['keys'], true ) ) {
				foreach ( $catalog_rows as $row ) {
					if ( in_array( 'object_id', $schema['keys'], true ) ) {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed predicates and allowlisted SQL ordering; all values are prepared.
						$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT image_url FROM %i WHERE catalog_row_id = %d AND (product_id IS NULL OR product_id = 0 OR product_id = %d) AND (object_id IS NULL OR object_id = 0 OR object_id = %d) AND (status = %s OR %d = 1) AND image_url REGEXP %s' . $order_sql, $schema['table'], absint( $row['id'] ), $id, $id, 'active', (int) $include_inactive, '^[[:space:]]*https?://' ) );
					} else {
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Fixed predicates and allowlisted SQL ordering; all values are prepared.
						$rows = $wpdb->get_col( $wpdb->prepare( 'SELECT image_url FROM %i WHERE catalog_row_id = %d AND (product_id IS NULL OR product_id = 0 OR product_id = %d) AND (status = %s OR %d = 1) AND image_url REGEXP %s' . $order_sql, $schema['table'], absint( $row['id'] ), $id, 'active', (int) $include_inactive, '^[[:space:]]*https?://' ) );
					}
					foreach ( (array) $rows as $url ) {
						$url = trim( (string) $url );
						if ( preg_match( '#^https?://#i', $url ) ) { $registered[] = $url; }
					}
				}
			}
		}
		$registered = array_values( array_unique( $registered ) );
		$catalog = self::catalog_image_urls( $catalog_rows );
		// Try the primary registry image first, then inventory variants, then
		// the remaining registry images. A registry failure must not mask
		// valid images already linked to this exact WooCommerce product.
		$urls = array_unique( array_merge(
			array_slice( $registered, 0, 1 ),
			array_slice( $catalog, 0, 2 ),
			array_slice( $registered, 1 ),
			array_slice( $catalog, 2 )
		) );
		return array_values( $urls );
	}

	/**
	 * Read accepted inventory rows linked by either direction of the exact ID.
	 * An explicit forward link must not override another product's ownership.
	 */
	private static function catalog_image_rows( $id, $all_states = false ) {
		global $wpdb;
		static $available = null;
		$table = $wpdb->prefix . 'seo_proveedores_productos';
		if ( null === $available ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Optional inventory table; no dependency on another plugin.
			$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
			$available = false;
			if ( $exists === $table ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only compatibility check for the optional inventory table.
				$columns = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
				$available = ! $wpdb->last_error && ! array_diff( array( 'id', 'object_id', 'estado_seleccion', 'imagenes' ), $columns );
			}
		}
		if ( ! $available ) { return array(); }
		$selected = absint( get_post_meta( $id, '_seo_proveedor_catalogo_id', true ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact indexed product/catalog relationship, never another product's row.
		$rows = $wpdb->get_results( $wpdb->prepare(
			"SELECT id, imagenes FROM %i WHERE (object_id = %d OR (id = %d AND (object_id IS NULL OR object_id = 0))) AND (estado_seleccion IN ('aceptado','publicado','actualizar') OR %d = 1) ORDER BY (id = %d) DESC, id DESC",
			$table, absint( $id ), $selected, (int) $all_states, $selected
		), ARRAY_A );
		return is_array( $rows ) && ! $wpdb->last_error ? $rows : array();
	}

	/** Read every URL in the exact product's imported gallery, preserving order. */
	private static function catalog_image_urls( $rows ) {
		$urls = array();
		$add = static function ( $item ) use ( &$urls ) {
			if ( ! is_string( $item ) ) { return; }
			$url = trim( $item );
			if ( preg_match( '#^https?://#i', $url ) ) { $urls[ $url ] = $url; }
		};
		foreach ( $rows as $row ) {
			$value = trim( (string) ( $row['imagenes'] ?? '' ) );
			$decoded = json_decode( $value, true );
			if ( is_array( $decoded ) ) {
				array_walk_recursive( $decoded, $add );
			} elseif ( is_string( $decoded ) ) {
				$add( $decoded );
			} else {
				foreach ( preg_split( '#(?:[\r\n|]+|[,;]\s*(?=https?://))#i', $value ) as $item ) {
					$add( $item );
				}
			}
		}
		return array_values( $urls );
	}


	/** Reuse an indexed exact duplicate only after checking its actual bytes. */
	private static function matching_media( $digest ) {
		$ids = get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image',
			'fields' => 'ids', 'posts_per_page' => 20, 'orderby' => 'ID', 'order' => 'ASC', 'no_found_rows' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact SHA-256 lookup for bounded image reuse; no additional tables.
			'meta_query' => array( array( 'key' => '_taxocommerce_images_digest', 'value' => $digest ) ),
		) );
		foreach ( $ids as $id ) {
			if ( self::valid_media( $id ) && hash_file( 'sha256', get_attached_file( $id ) ) === $digest ) { return absint( $id ); }
		}
		return 0;
	}


	/**
	 * Download at most ONE local image for the product. Three URL attempts
	 * per batch, continuing until the exact product's sources are exhausted.
	 */
	private static function import_supplier_image( $id, $selection = '', $term_id = 0, $url_offset = 0 ) {
		if ( ! self::editable_target( 'product', $id ) || ! current_user_can( 'upload_files' ) || ( $term_id ? ( ! self::editable_target( 'product_cat', $term_id ) || self::has_image( 'product_cat', $term_id ) ) : self::has_image( 'product', $id ) ) ) {
			return new WP_Error( 'tci_supplier_permission', 'No se puede importar la imagen de este producto.' );
		}
		$urls = self::assignment_supplier_urls( $id, '' !== $selection );
		if ( ! $urls ) { return new WP_Error( 'tci_supplier_missing', 'Sin imagen activa del proveedor.' ); }
		if ( '' !== $selection ) {
			$urls = array_values( array_filter( $urls, static function ( $url ) use ( $selection ) {
				return hash_equals( hash( 'sha256', $url ), $selection );
			} ) );
			if ( ! $urls ) { return new WP_Error( 'tci_supplier_selection', __( 'La imagen ya no está asociada a este producto.', 'taxocommerce-images' ) ); }
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$max = min( 8 * 1024 * 1024, wp_max_upload_size() );
		if ( $max < 1 ) { return new WP_Error( 'tci_supplier_upload_limit', 'No hay espacio de subida disponible.' ); }
		$extensions = array( 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp' );
		// Resume the same gallery after each bounded slice.
		$fingerprint = hash( 'sha256', implode( "\n", $urls ) );
		$previous = get_post_meta( $id, '_taxocommerce_images_supplier_assignment', true );
		$resume = ! $term_id && '' === $selection && is_array( $previous ) && 'searching' === ( $previous['status'] ?? '' ) && self::PRODUCT_ASSIGNMENT_POLICY === (int) ( $previous['policy'] ?? 0 ) && $fingerprint === ( $previous['fingerprint'] ?? '' );
		$offset = $term_id ? absint( $url_offset ) : ( $resume ? min( count( $urls ) - 1, absint( $previous['next_offset'] ?? 0 ) ) : 0 );
		$attempt_limit = $term_id ? 1 : 3;
		$attempts = $resume ? absint( $previous['attempts'] ?? 0 ) : 0;
		$last_error = new WP_Error( 'tci_supplier_url', 'URL del proveedor no válida.' );
		foreach ( array_slice( $urls, $offset, $attempt_limit ) as $url ) {
			if ( ! wp_http_validate_url( $url ) ) { continue; }
			++$attempts;
			$tmp = wp_tempnam( 'tci-product-image' );
			if ( ! $tmp ) { return new WP_Error( 'tci_supplier_temp', 'No se pudo crear el archivo temporal.' ); }
			try {
				// Each failed download is isolated; WordPress deletes the temporary
				// file before attempting the next candidate from the same product.
				$response = wp_safe_remote_get( $url, array( 'timeout' => 6, 'redirection' => 2, 'stream' => true, 'filename' => $tmp, 'limit_response_size' => $max + 1 ) );
				if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
					$last_error = new WP_Error( 'tci_supplier_http', __( 'No se pudo descargar la imagen del proveedor.', 'taxocommerce-images' ), array(
						'http_status' => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ),
						'transport_code' => is_wp_error( $response ) ? sanitize_key( $response->get_error_code() ) : '',
					) );
					continue;
				}
				clearstatcache( true, $tmp );
				$size = filesize( $tmp );
				$info = $size && $size <= $max ? wp_getimagesize( $tmp ) : false;
				$mime = is_array( $info ) ? ( $info['mime'] ?? '' ) : '';
				if ( ! $size || $size > $max || ! is_array( $info ) || ! isset( $extensions[ $mime ] ) || empty( $info[0] ) || empty( $info[1] ) || $info[0] * $info[1] > 16000000 ) {
					$last_error = new WP_Error( 'tci_supplier_invalid', 'Imagen no válida o superior al límite permitido.' );
					continue;
				}
				$digest = hash_file( 'sha256', $tmp );
				if ( ! $digest ) {
					$last_error = new WP_Error( 'tci_supplier_hash', 'No se pudo calcular la huella de la imagen.' );
					continue;
				}
				if ( ! TaxoCommerce_Images_Maintenance::lock( 'supplier_media_import' ) ) {
					return new WP_Error( 'tci_supplier_busy', 'Otra importación de imagen está activa.' );
				}
				try {
					if ( $term_id ? self::has_image( 'product_cat', $term_id ) : self::has_image( 'product', $id ) ) { return new WP_Error( 'tci_supplier_existing', 'El producto ya tiene imagen destacada.' ); }
					$existing = self::matching_media( $digest );
					if ( $existing ) { return $existing; }
					$attachment = media_handle_sideload( array( 'name' => 'product-' . absint( $id ) . '-' . substr( $digest, 0, 12 ) . '.' . $extensions[ $mime ], 'tmp_name' => $tmp ), $id, get_the_title( $id ) );
					if ( is_wp_error( $attachment ) ) { return $attachment; }
					$file = get_attached_file( $attachment );
					if ( $file && is_file( $file ) ) { update_post_meta( $attachment, '_taxocommerce_images_digest', hash_file( 'sha256', $file ) ); }
					update_post_meta( $attachment, '_taxocommerce_images_supplier_source_digest', $digest );
					if ( ! self::valid_media( $attachment ) ) { return new WP_Error( 'tci_supplier_media_invalid', 'La imagen importada no está disponible en Media.' ); }
					return absint( $attachment );
				} finally {
					TaxoCommerce_Images_Maintenance::unlock( 'supplier_media_import' );
				}
			} finally {
				if ( is_file( $tmp ) ) { wp_delete_file( $tmp ); }
			}
		}
		// Return a stable error code plus attempts, without exposing supplier
		// URLs or changing the product's external gallery.
		$next_offset = $offset + $attempt_limit;
		$details = array_merge( (array) $last_error->get_error_data(), array( 'attempts' => $attempts, 'candidates' => count( $urls ) ) );
		if ( $next_offset < count( $urls ) ) {
			return new WP_Error( 'tci_supplier_more', $last_error->get_error_message(), array_merge( $details, array( 'next_offset' => $next_offset, 'fingerprint' => $fingerprint ) ) );
		}
		return new WP_Error( $last_error->get_error_code(), $last_error->get_error_message(), $details );
	}

	/**
	 * Scan published products in bounded slices, keeping category progress separate
	 * from product assignment. One HTTP attempt per slice.
	 */
	private static function category_supplier_image( $term_id, $run, $deadline ) {
		if ( ! self::editable_target( 'product_cat', $term_id ) || ! current_user_can( 'upload_files' ) || self::has_image( 'product_cat', $term_id ) ) {
			return 0;
		}
		$key = '_taxocommerce_images_category_supplier';
		$state = get_term_meta( $term_id, $key, true );
		if ( ! is_array( $state ) || ( $state['run'] ?? '' ) !== $run || 'searching' !== ( $state['status'] ?? '' ) ) {
			$state = array( 'run' => $run, 'status' => 'searching', 'page' => 1, 'index' => 0, 'offset' => 0, 'phase' => 0, 'found' => false, 'has_urls' => false );
		}
		$products = get_posts( array(
			'post_type' => 'product', 'post_status' => 'publish', 'fields' => 'ids',
			'posts_per_page' => 25, 'paged' => absint( $state['page'] ),
			'orderby' => 'ID', 'order' => 'ASC',
			'tax_query' => array( array( 'taxonomy' => 'product_cat', 'field' => 'term_id', 'terms' => array( $term_id ), 'include_children' => (bool) $state['phase'] ) ),
		) );
		while ( isset( $products[ $state['index'] ] ) && microtime( true ) < $deadline ) {
			if ( '' !== $run && TaxoCommerce_Images_Background::is_stopped( self::process_key( 'product_cat' ), $run ) ) { break; }
			$product = absint( $products[ $state['index'] ] );
			$state['found'] = true;
			$urls = self::assignment_supplier_urls( $product );
			if ( isset( $urls[ $state['offset'] ] ) ) {
				$state['has_urls'] = true;
				$result = self::import_supplier_image( $product, '', $term_id, $state['offset'] );
				if ( ! is_wp_error( $result ) ) {
					delete_term_meta( $term_id, $key );
					return $result;
				}
				$state['code'] = $result->get_error_code();
				if ( 'tci_supplier_busy' !== $state['code'] ) { ++$state['offset']; }
				update_term_meta( $term_id, $key, $state );
				return new WP_Error( 'tci_category_more', __( 'Buscando imágenes de proveedor de la categoría.', 'taxocommerce-images' ) );
			}
			++$state['index'];
			$state['offset'] = 0;
		}
		if ( $state['index'] >= count( $products ) ) {
			if ( count( $products ) === 25 ) {
				++$state['page'];
				$state['index'] = 0;
			} elseif ( ! $state['phase'] ) {
				$state['phase'] = 1;
				$state['page'] = 1;
				$state['index'] = 0;
			} else {
				$state['status'] = 'pending';
				$state['code'] = ! $state['found'] ? 'tci_category_empty' : ( ! $state['has_urls'] ? 'tci_supplier_missing' : ( $state['code'] ?? 'tci_supplier_http' ) );
				update_term_meta( $term_id, $key, $state );
				return 0;
			}
		}
		update_term_meta( $term_id, $key, $state );
		return new WP_Error( 'tci_category_more', __( 'Buscando imágenes de proveedor de la categoría.', 'taxocommerce-images' ) );
	}

	private static function process_key( $scope ) {
		return 'assignment_' . sanitize_key( (string) $scope );
	}

	private static function state_option( $scope ) {
		return 'taxocommerce_images_assignment_state_' . sanitize_key( (string) $scope );
	}

	public static function assignment_state( $scope, $fresh = false ) {
		if ( ! self::valid_scope( $scope ) ) {
			return array();
		}
		if ( $fresh ) { wp_cache_delete( self::state_option( $scope ), 'options' ); }
		$state = get_option( self::state_option( $scope ), array() );
		$state = is_array( $state ) ? $state : array();
		if ( $state && ( 'product' === $scope ? self::PRODUCT_ASSIGNMENT_POLICY : ( 'product_cat' === $scope ? 2 : 1 ) ) !== (int) ( $state['policy'] ?? 0 ) ) {
			// A legacy pass excluded supplier-only products. Do not silently resume it
			// under the broader, downloading policy or skip previously excluded IDs.
			$state['status'] = 'stopped';
		}
		if ( $state && TaxoCommerce_Images_Background::is_stopped( self::process_key( $scope ), $state['run'] ?? '' ) ) {
			$state['status'] = 'stopped';
			$state['message'] = __( 'Asignación detenida. Se conservan las imágenes ya asignadas.', 'taxocommerce-images' );
		}
		return $state;
	}

	private static function save_assignment_state( $scope, $state ) {
		update_option( self::state_option( $scope ), is_array( $state ) ? $state : array(), false );
	}

	public static function ajax_assign_auto_batch() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sin permisos.', 'taxocommerce-images' ) ), 403 );
		}
		check_ajax_referer( 'taxocommerce_images_assignment', 'nonce' );

		$scope = isset( $_POST['scope'] ) && is_scalar( $_POST['scope'] )
			? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
		$operation = isset( $_POST['operation'] ) && is_scalar( $_POST['operation'] )
			? sanitize_key( wp_unslash( $_POST['operation'] ) ) : 'scan';

		if ( ! self::valid_scope( $scope ) || ! in_array( $operation, array( 'start', 'scan' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Proceso de asignación no válido.', 'taxocommerce-images' ) ), 400 );
		}

		$process = self::process_key( $scope );
		if ( ! TaxoCommerce_Images_Maintenance::lock( $process ) ) {
			wp_send_json_error( array( 'message' => __( 'Este mismo grupo de asignación ya tiene un lote en curso.', 'taxocommerce-images' ) ), 409 );
		}

		try {
			$state = self::assignment_state( $scope, true );
			$effective = TaxoCommerce_Images_Background::process_state( $process );
			if ( 'start' === $operation && ! in_array( $effective['status'] ?? '', array( 'running', 'paused', 'error' ), true ) ) {
				$initial = self::missing( $scope, 1, 1 );
				$state = array(
					'run'          => wp_generate_uuid4(),
					'scope'        => $scope,
					'policy'       => 'product' === $scope ? self::PRODUCT_ASSIGNMENT_POLICY : ( 'product_cat' === $scope ? 2 : 1 ),
					'status'       => 'running',
					'cursor'       => 0,
					'total'        => absint( $initial['total'] ?? 0 ),
					'seen'         => 0,
					'assigned'     => 0,
					'assigned_media' => 0,
					'assigned_supplier' => 0,
					'remaining'    => absint( $initial['total'] ?? 0 ),
					'started_at'   => current_time( 'mysql' ),
					'completed_at' => '',
					'message'      => __( 'Asignación automática completa iniciada.', 'taxocommerce-images' ),
				);
				self::save_assignment_state( $scope, $state );
				$effective = TaxoCommerce_Images_Background::process_state( $process );
			}
			// A browser continuation may adopt an existing active scan, never create a new one.
			if ( 'running' === ( $state['status'] ?? '' ) && 'running' === ( $effective['status'] ?? '' ) ) {
				$background = TaxoCommerce_Images_Background::start( $process, get_current_user_id() );
				if ( is_wp_error( $background ) && 'stopped' !== ( self::assignment_state( $scope, true )['status'] ?? '' ) ) {
					throw new RuntimeException( $background->get_error_message() );
				}
			}
			$state = self::assignment_state( $scope, true );
			$response = array(
				'done'  => 'complete' === ( $state['status'] ?? '' ),
				'state' => $state,
				'load'  => TaxoCommerce_Images_Load::last_sample( $process ),
				'delay' => TaxoCommerce_Images_Load::delay_ms( $process ),
			);
			$error_message = '';
		} catch ( Throwable $error ) {
			$response = array();
			$error_message = sanitize_text_field( $error->getMessage() );
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( $process );
		}

		if ( '' !== $error_message ) {
			wp_send_json_error( array( 'message' => $error_message ), 400 );
		}
		wp_send_json_success( $response );
	}

	/**
	 * One authenticated, server-side continuation of an existing assignment run.
	 * The cron worker temporarily restores the administrator who started it.
	 *
	 * @param string $scope Assignment object scope.
	 * @return array|WP_Error
	 */
	public static function run_background_batch( $scope, $expected_run = '' ) {
		$scope = sanitize_key( (string) $scope );
		if ( ! self::valid_scope( $scope ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'tci_background_assignment_permission', 'Proceso o permisos no válidos.' );
		}
		$process = self::process_key( $scope );
		if ( ! TaxoCommerce_Images_Maintenance::lock( $process ) ) {
			return new WP_Error( 'tci_background_assignment_busy', 'Otro lote de asignación está activo.' );
		}
		try {
			$state = self::assignment_state( $scope, true );
			if ( 'running' !== ( $state['status'] ?? '' ) || ( '' !== $expected_run && $expected_run !== ( $state['run'] ?? '' ) ) ) {
				return new WP_Error( 'tci_background_assignment_state', 'No hay una asignación activa.' );
			}
			$measure = TaxoCommerce_Images_Load::begin();
			$result = self::process_assignment_batch( $scope, absint( $state['cursor'] ?? 0 ), (string) $state['run'] );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			$state['cursor'] = absint( $result['cursor'] ?? 0 );
			$state['seen'] = absint( $state['seen'] ?? 0 ) + absint( $result['seen'] ?? 0 );
			$state['assigned'] = absint( $state['assigned'] ?? 0 ) + absint( $result['assigned'] ?? 0 );
			$state['assigned_media'] = absint( $state['assigned_media'] ?? 0 ) + absint( $result['assigned_media'] ?? 0 );
			$state['assigned_supplier'] = absint( $state['assigned_supplier'] ?? 0 ) + absint( $result['assigned_supplier'] ?? 0 );
			$state['remaining'] = absint( $result['remaining'] ?? 0 );
			$state['status'] = ! empty( $result['done'] ) ? 'complete' : 'running';
			if ( 'complete' === $state['status'] ) {
				$state['completed_at'] = current_time( 'mysql' );
				/* translators: 1: reviewed items, 2: assigned images, 3: items without a valid image. */
				$state['message'] = sprintf( __( 'Pasada completa: %1$d elementos revisados, %2$d imágenes asignadas y %3$d elementos permanecen sin candidato válido.', 'taxocommerce-images' ), $state['seen'], $state['assigned'], $state['remaining'] );
			}
			self::save_assignment_state( $scope, $state );
			TaxoCommerce_Images_Load::finish( $process, $measure, absint( $result['seen'] ?? 0 ) );
			return self::assignment_state( $scope, true );
		} finally {
			TaxoCommerce_Images_Maintenance::unlock( $process );
		}
	}

	public static function handle_assign_auto() {
		$data = self::guard( 'taxocommerce_images_assign_auto' );
		$process = self::process_key( $data['scope'] );
		$key = 'taxocommerce_images_assign_cursor_' . get_current_user_id() . '_' . $data['scope'];
		$measurement = TaxoCommerce_Images_Load::begin();
		$result = self::process_assignment_batch( $data['scope'], absint( get_transient( $key ) ) );
		if ( is_wp_error( $result ) ) { self::redirect( $data['scope'], 'error', $result->get_error_message() ); }
		$sample = TaxoCommerce_Images_Load::finish( $process, $measurement, absint( $result['seen'] ?? 0 ) );
		if ( $result['done'] ) { delete_transient( $key ); } else { set_transient( $key, $result['cursor'], DAY_IN_SECONDS ); }
		$message = sprintf(
			/* translators: 1: reviewed objects, 2: assigned images, 3: all remaining objects, 4: next batch. */
			__( 'Revisados: %1$d. Asignados: %2$d. Pendientes totales: %3$d. Siguiente lote regulado: %4$d.', 'taxocommerce-images' ),
			$result['seen'], $result['assigned'], $result['remaining'], absint( $sample['next_batch'] ?? 0 )
		);
		$message .= $result['done'] ? ' Pasada terminada; los casos sin imagen propia siguen pendientes.' : ' El siguiente clic continúa con el siguiente lote regulado.';
		self::redirect( $data['scope'], 'ok', $message );
	}

	/**
	 * Upload one explicitly chosen local file, then attach it to that target.
	 * This is the one path where a new Media image is created.
	 *
	 * @return void
	 */
	public static function handle_assign_upload() {
		$data = self::guard( 'taxocommerce_images_assign_upload' );
		$scope = $data['scope'];
		$id = $data['id'];
		if ( ! current_user_can( 'upload_files' ) || ! self::editable_target( $scope, $id ) || self::has_image( $scope, $id ) ) {
			self::redirect( $scope, 'error', __( 'No tienes permisos o el contenido ya tiene imagen.', 'taxocommerce-images' ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce checked by guard(); raw upload metadata is validated and passed to native Media API.
		$file = isset( $_FILES['manual_image'] ) && is_array( $_FILES['manual_image'] ) ? $_FILES['manual_image'] : array();
		$limit = wp_max_upload_size();
		if ( ! isset( $file['error'], $file['size'], $file['name'] ) ||
			UPLOAD_ERR_OK !== (int) $file['error'] || (int) $file['size'] < 1 ||
			( $limit > 0 && (int) $file['size'] > $limit ) || ! is_string( $file['name'] ) ) {
			self::redirect( $scope, 'error', __( 'El archivo no es válido o supera el límite de subida de WordPress.', 'taxocommerce-images' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$allowed_mimes = array_filter(
			get_allowed_mime_types(),
			static function ( $mime ) {
				return 0 === strpos( (string) $mime, 'image/' ) && 'image/svg+xml' !== $mime;
			}
		);
		$attachment_id = media_handle_upload(
			'manual_image',
			0,
			array( 'post_title' => sanitize_text_field( pathinfo( wp_basename( $file['name'] ), PATHINFO_FILENAME ) ) ),
			array( 'test_form' => false, 'mimes' => $allowed_mimes )
		);
		if ( is_wp_error( $attachment_id ) ) {
			self::redirect( $scope, 'error', __( 'WordPress no ha podido incorporar el archivo a Media.', 'taxocommerce-images' ) );
		}
		if ( self::apply( $scope, $id, absint( $attachment_id ) ) ) {
			self::redirect( $scope, 'ok', __( 'Archivo subido a Media y asignado correctamente.', 'taxocommerce-images' ) );
		}
		// Keep the user's uploaded Media file for manual recovery; never delete it silently.
		self::redirect( $scope, 'error', __( 'La imagen está en Media, pero no ha podido asociarse. Revisa el contenido.', 'taxocommerce-images' ) );
	}
}

