<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Product_Gallery {
/**
	 * Galeria ligera para una tarjeta de producto del Loop de Elementor.
	 */
	public static function render_product_gallery(): string {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product instanceof WC_Product ) {
			return '';
		}
		return self::render_product_gallery_for( $product, true );
	}

	/** Galería reutilizable para cualquier tarjeta, no sólo para el Loop de Elementor. */
	private static function render_product_gallery_for( WC_Product $product, bool $first_eager = false ): string {

		$image_ids = array_filter(
			array_unique(
				array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() )
			)
		);

		if ( empty( $image_ids ) ) {
			$image_ids = array( get_option( 'woocommerce_placeholder_image', 0 ) );
		}

		$product_url = get_permalink( $product->get_id() );
		$label       = sprintf(
			/* translators: %s: product name. */
			esc_html__( 'Ver detalles de %s', 'ruana-catalogo' ),
			$product->get_name()
		);
		$gallery_id  = wp_unique_id( 'ruana-product-gallery-' );
		$slides      = array();

		foreach ( $image_ids as $index => $image_id ) {
			$image = wp_get_attachment_image(
				(int) $image_id,
				'woocommerce_single',
				false,
				array(
					'class'    => 'ruana-product-gallery__image',
					'loading'  => 0 === $index && $first_eager ? 'eager' : 'lazy',
					'decoding' => 'async',
				)
			);

			if ( '' === $image ) {
				continue;
			}

			$slides[] = sprintf(
				'<a class="ruana-product-gallery__slide%1$s" href="%2$s" aria-label="%3$s" aria-hidden="%4$s"%5$s>%6$s</a>',
				0 === $index ? ' is-active' : '',
				esc_url( $product_url ),
				esc_attr( $label ),
				0 === $index ? 'false' : 'true',
				0 === $index ? '' : ' tabindex="-1"',
				$image
			);
		}

		if ( empty( $slides ) ) {
			return '';
		}

		$count    = count( $slides );
		$controls = '';
		if ( $count > 1 ) {
			$dots = array();
			for ( $index = 0; $index < $count; $index++ ) {
				$dots[] = sprintf(
					'<button class="ruana-product-gallery__dot%1$s" type="button" data-ruana-slide="%2$d" aria-label="Ver imagen %3$d"%4$s></button>',
					0 === $index ? ' is-active' : '',
					$index,
					$index + 1,
					0 === $index ? ' aria-current="true"' : ''
				);
			}

			$controls = sprintf(
				'<button class="ruana-product-gallery__arrow is-prev" type="button" data-ruana-gallery-prev aria-label="Imagen anterior">&#8249;</button><button class="ruana-product-gallery__arrow is-next" type="button" data-ruana-gallery-next aria-label="Imagen siguiente">&#8250;</button><div class="ruana-product-gallery__dots">%s</div>',
				implode( '', $dots )
			);
		}

		return sprintf(
			'<div id="%1$s" class="ruana-product-gallery" data-ruana-product-gallery data-slide-count="%2$d">%3$s%4$s</div>',
			esc_attr( $gallery_id ),
			$count,
			implode( '', $slides ),
			$controls
		);
	}
}
