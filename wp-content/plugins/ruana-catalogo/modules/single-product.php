<?php
/**
 * Presentacion editorial para la ficha individual de WooCommerce.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Single_Product {
	public static function register_single_product_hooks(): void {
		add_action( 'wp', array( __CLASS__, 'configure_single_product_layout' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_single_product_assets' ), 30 );
		add_filter( 'body_class', array( __CLASS__, 'single_product_body_class' ) );
		add_filter( 'woocommerce_product_related_products_heading', array( __CLASS__, 'related_products_heading' ) );
	}

	public static function configure_single_product_layout(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }

		remove_action( 'woocommerce_single_product_summary', 'woocommerce_template_single_excerpt', 20 );
		remove_action( 'woocommerce_after_single_product_summary', 'woocommerce_output_product_data_tabs', 10 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_single_product_details' ), 35 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_single_product_trust' ), 45 );
	}

	public static function enqueue_single_product_assets(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) { return; }

		$url = plugin_dir_url( dirname( __DIR__ ) . '/ruana-catalogo-dinamico.php' );
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'ruana-single-product', $url . 'assets/single-product.css', array(), self::VERSION );
		wp_enqueue_script( 'ruana-single-product', $url . 'assets/single-product.js', array(), self::VERSION, true );
	}

	public static function single_product_body_class( array $classes ): array {
		if ( function_exists( 'is_product' ) && is_product() ) {
			$classes[] = 'ruana-single-product';
		}
		return $classes;
	}

	public static function related_products_heading(): string {
		return esc_html__( 'Tambien te puede gustar', 'ruana-catalogo' );
	}

	public static function render_single_product_details(): void {
		global $product;
		if ( ! $product instanceof WC_Product ) { return; }

		$description = trim( (string) $product->get_description() );
		$short       = trim( (string) $product->get_short_description() );
		if ( '' === $description ) { $description = $short; }

		$attributes = self::capture_product_attributes( $product );
		$items      = array();
		if ( '' !== $description ) {
			$items[] = array(
				'id'      => 'description',
				'label'   => esc_html__( 'Descripcion', 'ruana-catalogo' ),
				'content' => apply_filters( 'the_content', $description ),
				'open'    => true,
			);
		}
		if ( '' !== $attributes ) {
			$items[] = array(
				'id'      => 'composition',
				'label'   => esc_html__( 'Composicion y cuidado', 'ruana-catalogo' ),
				'content' => $attributes,
				'open'    => false,
			);
		}

		$items[] = array(
			'id'      => 'shipping',
			'label'   => esc_html__( 'Envios y devoluciones', 'ruana-catalogo' ),
			'content' => '<p>' . esc_html__( 'Realizamos envios a todo el Peru. Los cambios y devoluciones pueden solicitarse dentro de los 30 dias posteriores a la entrega.', 'ruana-catalogo' ) . '</p>',
			'open'    => false,
		);

		if ( empty( $items ) ) { return; }

		echo '<section class="ruana-product-details" aria-label="' . esc_attr__( 'Informacion del producto', 'ruana-catalogo' ) . '">';
		foreach ( $items as $item ) {
			$button_id = 'ruana-product-detail-button-' . $item['id'];
			$panel_id  = 'ruana-product-detail-panel-' . $item['id'];
			printf(
				'<div class="ruana-product-details__item%1$s"><h2 class="ruana-product-details__heading"><button id="%2$s" type="button" aria-expanded="%3$s" aria-controls="%4$s" data-ruana-detail-toggle><span>%5$s</span><span class="dashicons %6$s" aria-hidden="true"></span></button></h2><div id="%4$s" class="ruana-product-details__panel" role="region" aria-labelledby="%2$s"%7$s>%8$s</div></div>',
				$item['open'] ? ' is-open' : '',
				esc_attr( $button_id ),
				$item['open'] ? 'true' : 'false',
				esc_attr( $panel_id ),
				esc_html( $item['label'] ),
				$item['open'] ? 'dashicons-minus' : 'dashicons-plus-alt2',
				$item['open'] ? '' : ' hidden',
				wp_kses_post( $item['content'] )
			);
		}
		echo '</section>';
	}

	private static function capture_product_attributes( WC_Product $product ): string {
		if ( ! $product->has_attributes() && ! $product->has_dimensions() && ! $product->has_weight() ) {
			return '';
		}
		ob_start();
		wc_display_product_attributes( $product );
		return trim( (string) ob_get_clean() );
	}

	public static function render_single_product_trust(): void {
		$items = array(
			array( 'dashicons-update', 'Cambio gratis', '30 dias' ),
			array( 'dashicons-shield-alt', 'Pago seguro', 'Protegido' ),
			array( 'dashicons-awards', 'Artesania', 'Certificada' ),
		);
		echo '<aside class="ruana-product-trust" aria-label="' . esc_attr__( 'Beneficios de compra', 'ruana-catalogo' ) . '">';
		foreach ( $items as $item ) {
			printf(
				'<div class="ruana-product-trust__item"><span class="dashicons %1$s" aria-hidden="true"></span><strong>%2$s</strong><small>%3$s</small></div>',
				esc_attr( $item[0] ), esc_html( $item[1] ), esc_html( $item[2] )
			);
		}
		echo '</aside>';
	}
}
