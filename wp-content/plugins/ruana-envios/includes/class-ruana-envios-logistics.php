<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Logistics {
	public const PACKAGING_WEIGHT_OPTION = 'ruana_envios_packaging_weight_kg';

	/** @return array<string,mixed> */
	public static function from_cart( ?WC_Cart $cart = null ): array {
		$cart = $cart ?? WC()->cart;
		return self::from_contents( $cart ? $cart->get_cart() : array() );
	}

	/** @param array<string,mixed> $package
	 *  @return array<string,mixed>
	 */
	public static function from_shipping_package( array $package ): array {
		$contents = is_array( $package['contents'] ?? null ) ? $package['contents'] : array();
		return self::from_contents( $contents );
	}

	/** @param array<int|string,mixed> $contents
	 *  @return array<string,mixed>
	 */
	public static function from_contents( array $contents ): array {
		$items                  = array();
		$product_weight_kg      = 0.0;
		$missing_weight         = array();
		$missing_dimensions     = array();

		foreach ( $contents as $key => $cart_item ) {
			if ( ! is_array( $cart_item ) ) {
				continue;
			}

			$product = $cart_item['data'] ?? null;
			if ( ! $product instanceof WC_Product ) {
				$variation_id = absint( $cart_item['variation_id'] ?? 0 );
				$product_id   = $variation_id > 0 ? $variation_id : absint( $cart_item['product_id'] ?? 0 );
				$product    = $product_id > 0 ? wc_get_product( $product_id ) : false;
			}
			if ( ! $product instanceof WC_Product || ! $product->needs_shipping() ) {
				continue;
			}

			$quantity      = max( 0.0, (float) ( $cart_item['quantity'] ?? 0 ) );
			$weight_kg     = self::weight_in_kg( $product->get_weight( 'view' ) );
			$dimensions_cm = array(
				'length' => self::dimension_in_cm( $product->get_length( 'view' ) ),
				'width'  => self::dimension_in_cm( $product->get_width( 'view' ) ),
				'height' => self::dimension_in_cm( $product->get_height( 'view' ) ),
			);
			$line_weight_kg = null === $weight_kg ? null : $weight_kg * $quantity;
			$item_key       = (string) $key;
			$item_missing   = array();

			if ( null === $weight_kg ) {
				$item_missing[]  = 'weight';
				$missing_weight[] = $item_key;
			} else {
				$product_weight_kg += $line_weight_kg;
			}
			foreach ( $dimensions_cm as $dimension => $value ) {
				if ( null === $value ) {
					$item_missing[] = $dimension;
				}
			}
			if ( array_intersect( array( 'length', 'width', 'height' ), $item_missing ) ) {
				$missing_dimensions[] = $item_key;
			}

			$items[] = array(
				'cart_item_key'  => $item_key,
				'product_id'     => $product->get_parent_id() ?: $product->get_id(),
				'variation_id'   => $product->is_type( 'variation' ) ? $product->get_id() : 0,
				'quantity'       => $quantity,
				'weight_kg'      => $weight_kg,
				'line_weight_kg' => null === $line_weight_kg ? null : self::rounded( $line_weight_kg ),
				'dimensions_cm'  => $dimensions_cm,
				'missing'        => $item_missing,
			);
		}

		$packaging_weight_kg = self::packaging_weight_kg();
		$payload             = array(
			'units'               => array( 'weight' => 'kg', 'dimensions' => 'cm' ),
			'product_weight_kg'   => self::rounded( $product_weight_kg ),
			'packaging_weight_kg' => $packaging_weight_kg,
			// Regla comercial RUANA: solo peso real de productos por cantidad.
			'total_weight_kg'     => self::rounded( $product_weight_kg ),
			'items'               => $items,
			'missing'             => array(
				'weight'     => array_values( array_unique( $missing_weight ) ),
				'dimensions' => array_values( array_unique( $missing_dimensions ) ),
			),
			'complete'            => empty( $missing_weight ),
			'volumetric'          => array(
				'status'   => 'pending_official_rules',
				'weight_kg' => null,
				'rules'    => array( 'shalom' => null, 'olva' => null, 'serpost' => null ),
			),
		);

		/**
		 * Expone el paquete normalizado a futuros adaptadores sin modificar tarifas.
		 *
		 * @param array<string,mixed> $payload Datos logísticos normalizados.
		 * @param array<int|string,mixed> $contents Contenido original de WooCommerce.
		 */
		return apply_filters( 'ruana_envios_logistics_payload', $payload, $contents );
	}

	public static function packaging_weight_kg(): float {
		return self::rounded( max( 0.0, (float) wc_format_decimal( get_option( self::PACKAGING_WEIGHT_OPTION, '0' ) ) ) );
	}

	/** @param mixed $value */
	private static function weight_in_kg( $value ): ?float {
		if ( '' === $value || null === $value || (float) $value <= 0 ) {
			return null;
		}
		return self::rounded( (float) wc_get_weight( (float) $value, 'kg' ) );
	}

	/** @param mixed $value */
	private static function dimension_in_cm( $value ): ?float {
		if ( '' === $value || null === $value || (float) $value <= 0 ) {
			return null;
		}
		return self::rounded( (float) wc_get_dimension( (float) $value, 'cm' ) );
	}

	private static function rounded( float $value ): float {
		return round( $value, 6 );
	}
}
