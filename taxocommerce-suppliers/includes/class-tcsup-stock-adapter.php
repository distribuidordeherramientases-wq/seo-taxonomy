<?php
/**
 * Conservative, provider-independent availability extraction.
 *
 * @package TaxoCommerceSuppliers
 */
defined( 'ABSPATH' ) || exit;

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedInterfaceFound -- Existing plugin namespace.
interface TCSUP_Stock_Adapter_Interface {
	public function observe( $html, $row );
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedClassFound -- Existing plugin namespace.
final class TCSUP_Stock_Adapter implements TCSUP_Stock_Adapter_Interface {
	public static function result( $status, $http = 0, $error = '' ) {
		return array(
			'identity' => array( 'matched' => false, 'match_method' => 'none', 'matched_identifier' => '', 'variants_detected_on_page' => 0 ),
			'availability' => array( 'status' => $status, 'quantity' => null, 'restock_date' => null ),
			'preview' => array( 'identity' => 'unverified', 'price' => '', 'currency' => '', 'stock' => '' ),
			'meta' => array( 'http_status' => (int) $http, 'adapter_type' => 'json_ld', 'observed_at' => gmdate( 'Y-m-d H:i:s' ), 'raw_signal' => '', 'error_code' => $error ),
		);
	}

	private static function typed( $node, $type ) {
		$types = (array) ( $node['@type'] ?? array() );
		return in_array( $type, $types, true ) || in_array( 'https://schema.org/' . $type, $types, true ) || in_array( 'http://schema.org/' . $type, $types, true );
	}

	private static function collect( $node, &$products, &$group, &$overflow, &$parents, $depth = 0, $variant = false ) {
		if ( ! is_array( $node ) ) {
			return;
		}
		if ( $depth > 20 || count( $products ) >= 100 ) {
			$overflow = true;
			return;
		}
		if ( self::typed( $node, 'ProductGroup' ) || isset( $node['hasVariant'] ) ) {
			$group = true;
			foreach ( array( 'sku', 'mpn', 'productID' ) as $key ) {
				if ( isset( $node[ $key ] ) && is_scalar( $node[ $key ] ) ) {
					$parents[] = (string) $node[ $key ];
				}
			}
		}
		if ( self::typed( $node, 'Product' ) && ! isset( $node['hasVariant'] ) ) {
			$products[] = array( 'node' => $node, 'variant' => $variant || isset( $node['isVariantOf'] ) );
		}
		foreach ( $node as $key => $value ) {
			if ( is_array( $value ) ) {
				self::collect( $value, $products, $group, $overflow, $parents, $depth + 1, 'hasVariant' === $key || ( $variant && is_int( $key ) ) );
			}
		}
	}

	/** Do not match an external reference against an unrelated identifier type. */
	private static function identity( $product, $row, $group, $variant, $parents ) {
		$matches = array();
		foreach ( array( 'mpn' => 'mpn', 'sku' => 'sku', 'productID' => 'proveedor_id_externo' ) as $key => $field ) {
			$ref = $row[ $field ] ?? '';
			if ( is_scalar( $ref ) && '' !== (string) $ref && isset( $product[ $key ] ) && is_scalar( $product[ $key ] ) && (string) $ref === (string) $product[ $key ] ) {
				if ( ! $group || ( $variant && 'productID' !== $key && ! in_array( (string) $ref, $parents, true ) ) ) {
					$matches[] = array( $field, (string) $ref );
				}
			}
		}
		// In a group, an explicit individual identifier is needed; no URL/parent ID fallback.
		if ( $group && ! isset( $product['isVariantOf'] ) && empty( $product['mpn'] ) && empty( $product['sku'] ) ) {
			return array();
		}
		// A contradictory explicit MPN means the match is unsafe even if the SKU agrees.
		if ( ! empty( $row['mpn'] ) && isset( $product['mpn'] ) && is_scalar( $product['mpn'] ) && (string) $row['mpn'] !== (string) $product['mpn'] ) {
			return array();
		}
		return $matches[0] ?? array();
	}

	/** Informational offer fields never participate in a commercial write. */
	private static function preview( $product, $verified ) {
		$offer = $product['offers'] ?? array();
		if ( isset( $offer[0] ) ) {
			$offer = 1 === count( $offer ) ? $offer[0] : array();
		}
		$price = is_array( $offer ) ? ( $offer['price'] ?? null ) : null;
		$currency = is_array( $offer ) ? ( $offer['priceCurrency'] ?? '' ) : '';
		$availability = is_array( $offer ) ? ( $offer['availability'] ?? '' ) : '';
		$stock = '';
		if ( is_string( $availability ) && preg_match( '~^(?:https?://schema\.org/)?(InStock|OutOfStock|PreOrder|BackOrder|Discontinued|LimitedAvailability|OnlineOnly|SoldOut|PreSale)$~D', $availability, $match ) ) {
			$stock = $match[1];
		}
		return array(
			'identity' => $verified ? 'matched' : 'unverified',
			'price' => is_numeric( $price ) && is_finite( (float) $price ) && (float) $price >= 0 ? (string) $price : '',
			'currency' => is_string( $currency ) && preg_match( '/^[A-Z]{3}$/D', $currency ) ? $currency : '',
			'stock' => $stock,
		);
	}

	public function observe( $html, $row ) {
		$result = self::result( 'unknown', 200 );
		$products = array();
		$group = false;
		$overflow = false;
		$parents = array();
		if ( preg_match_all( '~<script\b[^>]*\btype\s*=\s*["\x27]application/ld\+json["\x27][^>]*>(.*?)</script\s*>~is', $html, $matches ) ) {
			foreach ( $matches[1] as $json ) {
				self::collect( json_decode( trim( $json ), true ), $products, $group, $overflow, $parents );
			}
		}
		$result['identity']['variants_detected_on_page'] = count( $products );
		$matched = array();
		foreach ( $products as $entry ) {
			$product = $entry['node'];
			$identity = self::identity( $product, $row, $group, $entry['variant'], $parents );
			if ( $identity ) {
				$matched[] = array( $product, $identity );
			}
		}
		if ( $overflow || ( ! $group && count( $products ) > 1 ) || count( $matched ) > 1 || ( ( $group || count( $products ) > 1 ) && 1 !== count( $matched ) ) ) {
			$result['availability']['status'] = 'ambiguous';
			return $result;
		}
		if ( 1 !== count( $matched ) ) {
			if ( ! $group && 1 === count( $products ) ) {
				$result['preview'] = self::preview( $products[0]['node'], false );
			}
			return $result;
		}
		list( $product, $identity ) = $matched[0];
		$result['preview'] = self::preview( $product, true );
		// A variant-bearing ProductGroup without individual Product evidence is not a match.
		$result['identity']['matched'] = true;
		$result['identity']['individual_variant'] = $group;
		$result['identity']['match_method'] = $identity[0];
		$result['identity']['matched_identifier'] = $identity[1];
		$offer = $product['offers'] ?? array();
		if ( isset( $offer[0] ) ) {
			if ( 1 !== count( $offer ) ) {
				$result['availability']['status'] = 'ambiguous';
				return $result;
			}
			$offer = $offer[0];
		}
		if ( ! is_array( $offer ) || ! self::typed( $offer, 'Offer' ) || self::typed( $offer, 'AggregateOffer' ) ) {
			return $result;
		}
		$signal = $offer['availability'] ?? '';
		if ( ! is_string( $signal ) || ! preg_match( '~^(?:https?://schema\.org/)?(InStock|LimitedAvailability|OnlineOnly|OutOfStock|SoldOut|BackOrder|PreOrder|PreSale|Discontinued)$~D', $signal, $match ) ) {
			return $result;
		}
		$map = array( 'InStock' => 'confirmed_available', 'LimitedAvailability' => 'confirmed_available', 'OnlineOnly' => 'confirmed_available', 'OutOfStock' => 'confirmed_unavailable', 'SoldOut' => 'confirmed_unavailable', 'BackOrder' => 'backorder', 'PreOrder' => 'preorder', 'PreSale' => 'preorder', 'Discontinued' => 'discontinued' );
		$result['availability']['status'] = $map[ $match[1] ];
		$result['meta']['raw_signal'] = $match[1];
		$level = $offer['inventoryLevel'] ?? null;
		$qty = is_array( $level ) && self::typed( $level, 'QuantitativeValue' ) ? ( $level['value'] ?? null ) : null;
		if ( is_scalar( $qty ) && ctype_digit( (string) $qty ) && (float) $qty <= 2147483647 ) {
			$qty = (int) $qty;
			if ( ( 'confirmed_available' === $map[ $match[1] ] && $qty < 1 ) || ( 'confirmed_available' !== $map[ $match[1] ] && $qty > 0 ) ) {
				$result['availability']['status'] = 'ambiguous';
				return $result;
			}
			$result['availability']['quantity'] = $qty;
		}
		return $result;
	}

	public static function confirmed( $result ) {
		return ! empty( $result['identity']['matched'] ) && in_array( $result['availability']['status'] ?? '', array( 'confirmed_available', 'confirmed_unavailable', 'backorder', 'preorder', 'discontinued' ), true );
	}
}
