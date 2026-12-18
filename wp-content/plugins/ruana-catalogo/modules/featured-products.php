<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Featured_Products {
	/** Mosaico editorial de cinco productos marcados como destacados. */
	public static function render_featured_products(): string {
		if ( ! function_exists( 'wc_get_products' ) ) { return ''; }

		wp_enqueue_style(
			'ruana-home-destacados',
			plugin_dir_url( dirname( __DIR__ ) . '/ruana-catalogo-dinamico.php' ) . 'assets/home-destacados.css',
			array(),
			self::VERSION . '.containers.3'
		);

		$products = self::query_standard_products( array(
			'status'       => 'publish',
			'featured'     => true,
			'limit'        => 5,
			'orderby'      => 'menu_order',
			'order'        => 'ASC',
			'stock_status' => 'instock',
			'return'       => 'objects',
		) );

		if ( empty( $products ) ) {
			return current_user_can( 'edit_products' )
				? '<p class="ruana-featured-empty">Marca al menos un producto con la estrella de Destacado en WooCommerce.</p>'
				: '';
		}

		$cards = array();
		foreach ( $products as $index => $product ) {
			if ( $product instanceof WC_Product ) {
				$cards[] = self::render_featured_product_card( $product, 0 === $index );
			}
		}

		return '<section class="ruana-featured-products" aria-label="' . esc_attr__( 'Productos destacados', 'ruana-catalogo' ) . '"><div class="ruana-featured-products__container"><div class="ruana-featured-products__grid">' . implode( '', $cards ) . '</div></div></section>';
	}

	private static function render_featured_product_card( WC_Product $product, bool $is_main ): string {
		$product_id = $product->get_id();
		$url        = get_permalink( $product_id );
		$image_id   = $product->get_image_id();
		$image      = $image_id
			? wp_get_attachment_image( $image_id, 'woocommerce_single', false, array(
				'class'    => 'ruana-featured-card__image',
				'loading'  => $is_main ? 'eager' : 'lazy',
				'decoding' => 'async',
				'sizes'    => $is_main ? '(max-width: 767px) 100vw, 50vw' : '(max-width: 767px) 100vw, 25vw',
			) )
			: wc_placeholder_img( 'woocommerce_single', array( 'class' => 'ruana-featured-card__image' ) );

		$label = $is_main ? esc_html__( 'Pieza de la temporada', 'ruana-catalogo' ) : esc_html__( 'Destacado', 'ruana-catalogo' );

		return sprintf(
			'<article class="ruana-featured-card%1$s"><a class="ruana-featured-card__link" href="%2$s" aria-label="%3$s">%4$s<span class="ruana-featured-card__shade" aria-hidden="true"></span><span class="ruana-featured-card__content"><span class="ruana-featured-card__badge">%5$s</span><span class="ruana-featured-card__title">%6$s</span><span class="ruana-featured-card__price">%7$s</span><span class="ruana-featured-card__cta">Ver producto</span></span></a></article>',
			$is_main ? ' is-main' : '',
			esc_url( $url ),
			esc_attr( sprintf( esc_html__( 'Ver %s', 'ruana-catalogo' ), $product->get_name() ) ),
			$image,
			$label,
			esc_html( $product->get_name() ),
			wp_kses_post( $product->get_price_html() )
		);
	}
}
