<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Product_Variations {
/**
	 * Muestra color y talla como enlaces informativos hacia el detalle.
	 * La compra y la eleccion definitiva de la variacion ocurren en el producto.
	 */
	public static function render_product_variations(): string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product_id = get_the_ID();
		$product    = wc_get_product( $product_id );

		if ( ! $product instanceof WC_Product ) {
			return '';
		}

		$attributes = $product->is_type( 'variable' ) ? $product->get_variation_attributes() : array();
		$color      = self::find_variation_attribute( $attributes, array( 'color', 'colour' ) );
		$size       = self::find_variation_attribute( $attributes, array( 'size', 'talla' ) );
		$url        = get_permalink( $product_id );
		$groups = array();

		if ( count( array_unique( $color['values'] ?? array() ) ) > 1 ) {
			$groups[] = '<div class="ruana-card-option is-color"><span class="ruana-card-option__title">Color</span><div class="ruana-card-option__values">' . self::render_card_attribute_values( $color, $url, 'color' ) . '</div></div>';
		}

		if ( count( array_unique( $size['values'] ?? array() ) ) > 1 ) {
			$groups[] = '<div class="ruana-card-option is-size"><span class="ruana-card-option__title">Talla</span><div class="ruana-card-option__values">' . self::render_card_attribute_values( $size, $url, 'size' ) . '</div></div>';
		}

		if ( empty( $groups ) ) {
			return '';
		}

		$separator = '<span class="ruana-card-options__separator" aria-hidden="true"></span>';
		return '<div class="ruana-card-options" data-product-id="' . esc_attr( (string) $product_id ) . '">' . implode( $separator, $groups ) . '</div>';
	}

	public static function ensure_loop_short_description( $description, $product ) {
		if ( is_product() || trim( wp_strip_all_tags( (string) $description ) ) !== '' || ! $product instanceof WC_Product ) {
			return $description;
		}
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		return is_array( $terms ) && ! empty( $terms ) ? $terms[0]->name : $description;
	}

	public static function ensure_loop_excerpt( $excerpt, $post ) {
		if ( is_product() || trim( wp_strip_all_tags( (string) $excerpt ) ) !== '' || ! $post instanceof WP_Post || 'product' !== $post->post_type ) {
			return $excerpt;
		}
		$terms = get_the_terms( $post->ID, 'product_cat' );
		return is_array( $terms ) && ! empty( $terms ) ? $terms[0]->name : $excerpt;
	}

private static function find_variation_attribute( array $attributes, array $needles ): array {
		foreach ( $attributes as $taxonomy => $values ) {
			foreach ( $needles as $needle ) {
				if ( false !== strpos( (string) $taxonomy, $needle ) ) {
					return array( 'taxonomy' => (string) $taxonomy, 'values' => (array) $values );
				}
			}
		}
		return array();
	}

private static function render_card_attribute_values( array $attribute, string $url, string $type ): string {
		$items    = array();
		$taxonomy = (string) $attribute['taxonomy'];
		foreach ( $attribute['values'] as $value ) {
			$term  = taxonomy_exists( $taxonomy ) ? get_term_by( 'slug', (string) $value, $taxonomy ) : false;
			$label = $term instanceof WP_Term ? $term->name : (string) $value;

			if ( 'color' === $type ) {
				$hex = '';
				if ( $term instanceof WP_Term ) {
					foreach ( array( 'cfvsw_color', 'color', 'product_attribute_color' ) as $meta_key ) {
						$hex = (string) get_term_meta( $term->term_id, $meta_key, true );
						if ( '' !== $hex ) { break; }
					}
				}
				$style   = sanitize_hex_color( $hex ) ? ' style="--ruana-swatch:' . esc_attr( $hex ) . '"' : '';
				$items[] = '<a class="ruana-card-option__color" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"' . $style . '><span class="screen-reader-text">' . esc_html( $label ) . '</span></a>';
			} else {
				$items[] = '<a class="ruana-card-option__size" href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
			}
		}

		return implode( '', $items );
	}
}
