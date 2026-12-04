<?php
/**
 * Explicit, single-field bulk editing of native WordPress/WooCommerce content.
 *
 * @package TaxoCommerceCore
 */
defined( 'ABSPATH' ) || exit;

final class TaxoCommerce_Core_Bulk_Editor {
	const ACTION = 'taxocommerce_core_bulk_edit';

	public static function register_hooks() {
		add_action( 'wp_ajax_' . self::ACTION, array( __CLASS__, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	public static function enqueue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen routing.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'taxocommerce-core-content' !== $page ) {
			return;
		}
		wp_enqueue_script( 'taxocommerce-core-bulk', plugin_dir_url( TAXOCOMMERCE_CORE_FILE ) . 'assets/core-bulk-editor.js', array( 'taxocommerce-core-editor' ), TAXOCOMMERCE_CORE_VERSION, true );
		wp_localize_script(
			'taxocommerce-core-bulk',
			'tcCoreBulk',
			array(
				'url' => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( self::ACTION ),
				'action' => self::ACTION,
				'confirm' => __( 'Guardar cambios', 'taxocommerce-core' ),
				'success' => __( 'Contenido actualizado.', 'taxocommerce-core' ),
				'error' => __( 'Errores', 'taxocommerce-core' ),
				'invalid' => __( 'Solicitud de contenido no válida.', 'taxocommerce-core' ),
				'saved' => __( 'Correctas', 'taxocommerce-core' ),
				'pending' => __( 'Hay cambios pendientes de guardar.', 'taxocommerce-core' ),
				// All interface strings use the Core text domain.
				'reload' => __( 'Recargar', 'taxocommerce-core' ),
				'stop' => __( 'Detener', 'taxocommerce-core' ),
			)
		);
	}

	public static function taxonomy( $type ) {
		return array( 'categories' => 'product_cat', 'wp_categories' => 'category' )[ $type ] ?? '';
	}

	private static function post_type( $type ) {
		return array( 'products' => 'product', 'pages' => 'page', 'posts' => 'post' )[ $type ] ?? '';
	}

	public static function operations( $type ) {
		$taxonomy = self::taxonomy( $type );
		if ( ! $taxonomy && ! self::post_type( $type ) ) {
			return array();
		}
		$fields = array(
			'country' => __( 'País', 'taxocommerce-core' ),
			'description' => __( 'Descripción', 'taxocommerce-core' ),
		);
		if ( ! $taxonomy ) {
			$fields = array( 'status' => __( 'Estado', 'taxocommerce-core' ) ) + $fields;
		}
		if ( 'wp_categories' !== $type ) {
			$fields['excerpt'] = __( 'Extracto', 'taxocommerce-core' );
		}
		if ( $taxonomy ) {
			$fields['parent'] = __( 'Superior', 'taxocommerce-core' );
		}
		if ( in_array( $type, array( 'products', 'posts' ), true ) ) {
			$cat = get_taxonomy( 'products' === $type ? 'product_cat' : 'category' );
			$tag = get_taxonomy( 'products' === $type ? 'product_tag' : 'post_tag' );
			foreach ( array( 'category' => $cat, 'tag' => $tag ) as $key => $object ) {
				if ( $object && current_user_can( $object->cap->assign_terms ) ) {
					$fields[ $key . '_add' ] = $object->labels->name . ' — ' . __( 'Añadir', 'taxocommerce-core' );
					$fields[ $key . '_remove' ] = $object->labels->name . ' — ' . __( 'Quitar', 'taxocommerce-core' );
				}
			}
		}
		if ( 'products' === $type && function_exists( 'wc_get_product' ) ) {
			$fields['stock'] = __( 'Stock', 'taxocommerce-core' );
			$fields['regular_price'] = __( 'Precio normal', 'taxocommerce-core' );
			$fields['sale_price'] = __( 'Precio de oferta', 'taxocommerce-core' );
		}
		return $fields;
	}

	private static function error( $code = 'invalid' ) {
		return new WP_Error( 'tc_bulk_' . $code, 'permission' === $code ? __( 'Acceso no autorizado.', 'taxocommerce-core' ) : __( 'Solicitud de contenido no válida.', 'taxocommerce-core' ) );
	}

	/** The type, identity and object capabilities are checked on EVERY request. */
	public static function editable( $type, $id ) {
		if ( ! $id ) {
			return false;
		}
		$taxonomy = self::taxonomy( $type );
		if ( $taxonomy ) {
			$term = get_term( $id, $taxonomy );
			$object = get_taxonomy( $taxonomy );
			return $object && $term && ! is_wp_error( $term ) && current_user_can( $object->cap->edit_terms ) && current_user_can( 'edit_term', $id );
		}
		$post_type = self::post_type( $type );
		$post = $post_type ? get_post( $id ) : null;
		return $post && $post_type === $post->post_type && 'trash' !== $post->post_status && current_user_can( 'edit_post', $id ) && ( 'products' !== $type || function_exists( 'wc_get_product' ) );
	}

	public static function ajax() {
		check_ajax_referer( self::ACTION, 'nonce' );
		if ( ! current_user_can( apply_filters( 'taxocommerce_core_manage_capability', 'manage_options' ) ) ) {
			wp_send_json_error( array( 'message' => self::error( 'permission' )->get_error_message() ), 403 );
		}
		$type = isset( $_POST['type'] ) && is_string( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : '';
		$field = isset( $_POST['field'] ) && is_string( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$raw_id = isset( $_POST['id'] ) && is_string( $_POST['id'] ) ? sanitize_text_field( wp_unslash( $_POST['id'] ) ) : '';
		$id = ctype_digit( $raw_id ) ? absint( $raw_id ) : 0;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- apply() validates and sanitizes according to the allowlisted field, preserving HTML for descriptions.
		$value = isset( $_POST['value'] ) && is_string( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : null;
		try {
			$result = self::apply( $type, $id, $field, $value );
		} catch ( Exception $exception ) {
			$result = new WP_Error( 'tc_bulk_save', sanitize_text_field( $exception->getMessage() ) );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}
		wp_send_json_success( array( 'id' => $id ) );
	}

	/** Apply exactly one selected field; never reuse the full-object edit form. */
	public static function apply( $type, $id, $field, $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > 100000 || ! isset( self::operations( $type )[ $field ] ) ) {
			return self::error();
		}
		if ( ! self::editable( $type, $id ) ) {
			return self::error( 'permission' );
		}
		$taxonomy = self::taxonomy( $type );
		if ( 'country' === $field ) {
			$country = strtoupper( trim( sanitize_text_field( $value ) ) );
			if ( '' !== $country && ! TaxoCommerce_Core_Country::valid( $country ) ) {
				return self::error();
			}
			return $taxonomy ? TaxoCommerce_Core_Country::set_term( $id, $country, $taxonomy ) : TaxoCommerce_Core_Country::set_post( $id, $country );
		}
		if ( $taxonomy ) {
			if ( 'parent' === $field ) {
				if ( ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
					return self::error();
				}
				$parent = absint( $value );
				if ( $parent ) {
					$parent_term = get_term( $parent, $taxonomy );
					if ( ! $parent_term || is_wp_error( $parent_term ) || $parent === $id || term_is_ancestor_of( $id, $parent, $taxonomy ) ) {
						return self::error();
					}
				}
				$result = wp_update_term( $id, $taxonomy, array( 'parent' => $parent ) );
				return is_wp_error( $result ) ? $result : true;
			}
			if ( 'description' === $field ) {
				$result = wp_update_term( $id, $taxonomy, array( 'description' => wp_slash( wp_kses_post( $value ) ) ) );
				return is_wp_error( $result ) ? $result : true;
			}
			if ( 'excerpt' === $field && 'categories' === $type ) {
				$text = wp_kses_post( $value );
				return (string) get_term_meta( $id, 'seo_excerpt', true ) === $text || false !== update_term_meta( $id, 'seo_excerpt', wp_slash( $text ) ) ? true : self::error();
			}
			return self::error();
		}
		if ( 'status' === $field ) {
			if ( ! in_array( $value, array( 'publish', 'draft', 'pending', 'private', 'trash' ), true ) ) {
				return self::error();
			}
			$object = get_post_type_object( self::post_type( $type ) );
			if ( ! $object || ( in_array( $value, array( 'publish', 'private' ), true ) && ! current_user_can( $object->cap->publish_posts ) ) ) {
				return self::error( 'permission' );
			}
			if ( 'trash' === $value ) {
				// Never let an installation with disabled trash permanently delete content.
				if ( ! defined( 'EMPTY_TRASH_DAYS' ) || EMPTY_TRASH_DAYS < 1 || ! current_user_can( 'delete_post', $id ) ) {
					return self::error( 'permission' );
				}
				return wp_trash_post( $id ) ? true : self::error();
			}
			if ( get_post_status( $id ) === $value ) {
				return true;
			}
		}
		if ( in_array( $field, array( 'category_add', 'category_remove', 'tag_add', 'tag_remove' ), true ) ) {
			return self::change_terms( $type, $id, $field, $value );
		}
		if ( 'products' === $type ) {
			$product = wc_get_product( $id );
			if ( ! $product || $product->is_type( 'variation' ) ) {
				return self::error();
			}
			if ( 'status' === $field ) {
				$product->set_status( $value );
			} elseif ( 'description' === $field ) {
				$product->set_description( wp_kses_post( $value ) );
			} elseif ( 'excerpt' === $field ) {
				$product->set_short_description( wp_kses_post( $value ) );
			} elseif ( 'stock' === $field ) {
				// Quantity-managed, external and variable products must derive their own stock.
				if ( ! $product->is_type( 'simple' ) || $product->managing_stock() || ! in_array( $value, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
					return self::error();
				}
				$product->set_stock_status( $value );
			} elseif ( in_array( $field, array( 'regular_price', 'sale_price' ), true ) ) {
				if ( ! $product->is_type( 'simple' ) && ! $product->is_type( 'external' ) ) {
					return self::error();
				}
				if ( strlen( $value ) > 24 || ! preg_match( '/^[0-9]+(?:[.,][0-9]+)?$/D', $value ) ) {
					return self::error();
				}
				$price = wc_format_decimal( str_replace( ',', '.', $value ) );
				if ( 'regular_price' === $field ) {
					$sale = $product->get_sale_price( 'edit' );
					if ( '' !== $sale && (float) $sale >= (float) $price ) {
						return self::error();
					}
					$product->set_regular_price( $price );
				} else {
					$regular = $product->get_regular_price( 'edit' );
					if ( '' === $regular || (float) $price >= (float) $regular ) {
						return self::error();
					}
					$product->set_sale_price( $price );
				}
			} else {
				return self::error();
			}
			return $product->save() ? true : self::error();
		}
		$keys = array( 'status' => 'post_status', 'description' => 'post_content', 'excerpt' => 'post_excerpt' );
		if ( ! isset( $keys[ $field ] ) ) {
			return self::error();
		}
		$result = wp_update_post( wp_slash( array( 'ID' => $id, $keys[ $field ] => 'status' === $field ? $value : wp_kses_post( $value ) ) ), true );
		return is_wp_error( $result ) ? $result : ( $result ? true : self::error() );
	}

	private static function change_terms( $type, $id, $field, $value ) {
		if ( ! in_array( $type, array( 'products', 'posts' ), true ) || ! preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return self::error();
		}
		$category = 0 === strpos( $field, 'category_' );
		$remove = '_remove' === substr( $field, -7 );
		$taxonomy = 'products' === $type ? ( $category ? 'product_cat' : 'product_tag' ) : ( $category ? 'category' : 'post_tag' );
		$object = get_taxonomy( $taxonomy );
		$term_id = absint( $value );
		$term = get_term( $term_id, $taxonomy );
		if ( ! $object || ! current_user_can( $object->cap->assign_terms ) || ! $term || is_wp_error( $term ) ) {
			return self::error();
		}
		$ids = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$ids = array_map( 'intval', $ids );
		if ( ( $remove && ! in_array( $term_id, $ids, true ) ) || ( ! $remove && in_array( $term_id, $ids, true ) ) ) {
			return true;
		}
		// Removing the final category silently reassigns the default in WP/Woo.
		if ( $remove && $category && count( $ids ) <= 1 ) {
			return self::error();
		}
		if ( 'products' === $type ) {
			$product = wc_get_product( $id );
			if ( ! $product || $product->is_type( 'variation' ) ) {
				return self::error();
			}
			$next = $remove ? array_values( array_diff( $ids, array( $term_id ) ) ) : array_merge( $ids, array( $term_id ) );
			if ( $category ) {
				$product->set_category_ids( $next );
			} else {
				$product->set_tag_ids( $next );
			}
			return $product->save() ? true : self::error();
		}
		$result = $remove ? wp_remove_object_terms( $id, $term_id, $taxonomy ) : wp_set_object_terms( $id, array( $term_id ), $taxonomy, true );
		return is_wp_error( $result ) ? $result : ( false !== $result ? true : self::error() );
	}

	public static function open( $type, $statuses ) {
		$operations = self::operations( $type );
		echo '<form method="post" data-tc-bulk="' . esc_attr( $type ) . '"><fieldset data-tc-bulk-controls><legend><strong>' . esc_html( __( 'Edición masiva', 'taxocommerce-core' ) ) . '</strong></legend>';
		echo '<label for="tc-bulk-field">' . esc_html__( 'Acción', 'taxocommerce-core' ) . '</label> <select id="tc-bulk-field" data-tc-bulk-field>';
		foreach ( $operations as $field => $label ) {
			echo '<option value="' . esc_attr( $field ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
		if ( isset( $operations['status'] ) ) {
			self::select_value( 'status', $operations['status'], $statuses );
		}
		echo '<div data-tc-bulk-value="country" hidden><label for="tc-bulk-country">' . esc_html__( 'País', 'taxocommerce-core' ) . '</label> <input id="tc-bulk-country" data-tc-value type="text" maxlength="2" pattern="[A-Za-z]{2}" list="tc-bulk-countries" placeholder="' . esc_attr__( 'Global (sin país)', 'taxocommerce-core' ) . '"><datalist id="tc-bulk-countries">';
		foreach ( TaxoCommerce_Core_Country::countries() as $code => $name ) {
			echo '<option value="' . esc_attr( $code ) . '" label="' . esc_attr( $name ) . '"></option>';
		}
		echo '</datalist> <label><input type="checkbox" data-tc-bulk-global> ' . esc_html__( 'Global (sin país)', 'taxocommerce-core' ) . '</label><p class="description">' . esc_html__( 'Define el mercado de este contenido. No cambia la URL, el idioma ni sus relaciones SEO.', 'taxocommerce-core' ) . '</p></div>';
		foreach ( array( 'description', 'excerpt' ) as $field ) {
			if ( isset( $operations[ $field ] ) ) {
				echo '<div data-tc-bulk-value="' . esc_attr( $field ) . '" hidden><label for="tc-bulk-' . esc_attr( $field ) . '">' . esc_html( $operations[ $field ] ) . '</label><br><textarea id="tc-bulk-' . esc_attr( $field ) . '" data-tc-value rows="4" class="large-text"></textarea></div>';
			}
		}
		if ( isset( $operations['parent'] ) ) {
			echo '<div data-tc-bulk-value="parent" hidden><label><input type="checkbox" data-tc-bulk-root> ' . esc_html__( 'Sin asignar', 'taxocommerce-core' ) . '</label>';
			TaxoCommerce_Core_Vocabulary::render_picker( 'tc_bulk_parent', 'taxonomy', self::taxonomy( $type ), array(), __( 'Buscar categoría…', 'taxocommerce-core' ), true );
			echo '<p class="description">' . esc_html( 'categories' === $type ? __( 'La categoría superior define la posición en la jerarquía WooCommerce.', 'taxocommerce-core' ) : __( 'Superior', 'taxocommerce-core' ) ) . '</p></div>';
		}
		foreach ( array( 'category', 'tag' ) as $kind ) {
			if ( isset( $operations[ $kind . '_add' ] ) ) {
				$tax = 'products' === $type ? ( 'category' === $kind ? 'product_cat' : 'product_tag' ) : ( 'category' === $kind ? 'category' : 'post_tag' );
				echo '<div data-tc-bulk-value="' . esc_attr( $kind . '_add ' . $kind . '_remove' ) . '" hidden>';
				TaxoCommerce_Core_Vocabulary::render_picker( 'tc_bulk_' . $kind, 'taxonomy', $tax, array(), __( 'Buscar categoría…', 'taxocommerce-core' ), true );
				echo '</div>';
			}
		}
		if ( isset( $operations['stock'] ) ) {
			self::select_value( 'stock', $operations['stock'], wc_get_product_stock_status_options() );
			foreach ( array( 'regular_price', 'sale_price' ) as $field ) {
				echo '<div data-tc-bulk-value="' . esc_attr( $field ) . '" hidden><label for="tc-bulk-' . esc_attr( $field ) . '">' . esc_html( $operations[ $field ] ) . '</label> <input id="tc-bulk-' . esc_attr( $field ) . '" data-tc-value type="text" inputmode="decimal"></div>';
			}
		}
		echo '<p><button type="submit" class="button button-primary" data-tc-bulk-apply disabled>' . esc_html__( 'Guardar cambios', 'taxocommerce-core' ) . ' (<span data-tc-bulk-count>0</span>)</button> <button type="button" class="button" data-tc-bulk-stop hidden>' . esc_html( __( 'Detener', 'taxocommerce-core' ) ) . '</button> <button type="button" class="button" data-tc-bulk-reload hidden>' . esc_html( __( 'Recargar', 'taxocommerce-core' ) ) . '</button></p></fieldset>';
		echo '<p role="status" aria-live="polite" data-tc-bulk-progress></p><ul data-tc-bulk-errors></ul>';
	}

	private static function select_value( $field, $label, $options ) {
		echo '<div data-tc-bulk-value="' . esc_attr( $field ) . '" hidden><label for="tc-bulk-' . esc_attr( $field ) . '">' . esc_html( $label ) . '</label> <select id="tc-bulk-' . esc_attr( $field ) . '" data-tc-value>';
		foreach ( $options as $key => $text ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $text ) . '</option>';
		}
		echo '</select></div>';
	}

	public static function header() {
		echo '<th scope="col" class="check-column"><input type="checkbox" data-tc-bulk-all aria-label="' . esc_attr__( 'Seleccionar todo', 'taxocommerce-core' ) . '"></th>';
	}

	public static function cell( $type, $id ) {
		echo '<td class="check-column"><input type="checkbox" data-tc-bulk-item value="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr( __( 'Editar aquí', 'taxocommerce-core' ) . ' #' . $id ) . '"' . ( self::editable( $type, $id ) ? '' : ' disabled' ) . '><span data-tc-bulk-result></span></td>';
	}
}
