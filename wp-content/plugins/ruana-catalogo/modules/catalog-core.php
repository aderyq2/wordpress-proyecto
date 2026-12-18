<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Catalog_Core {
	/** Carga una sola vez el estándar visual e interactivo de productos. */
	private static function enqueue_product_components(): void {
		$plugin_url = plugin_dir_url( dirname( __DIR__ ) . '/ruana-catalogo-dinamico.php' );
		wp_enqueue_style( 'ruana-catalogo-dinamico', $plugin_url . 'assets/catalogo.css', array(), self::VERSION );
		wp_enqueue_script( 'ruana-catalogo-dinamico', $plugin_url . 'assets/catalogo.js', array(), self::VERSION, true );
	}

	/** Consulta única para todos los módulos de tarjetas. */
	private static function query_standard_products( array $query = array() ): array {
		$defaults = array(
			'status'=>'publish', 'limit'=>10, 'orderby'=>'date', 'order'=>'DESC',
			'stock_status'=>'instock', 'return'=>'objects',
		);
		$include_all_stock = array_key_exists( 'stock_status', $query ) && null === $query['stock_status'];
		$args = wp_parse_args( $query, $defaults );
		if ( $include_all_stock ) { unset( $args['stock_status'] ); }
		if ( isset( $args['taxonomy'] ) ) {
			$args['category'] = array_values( array_unique( (array) $args['taxonomy'] ) );
			unset( $args['taxonomy'] );
		}
		$products = wc_get_products( $args );
		return is_array( $products ) ? array_values( array_filter( $products, static function ( $product ): bool { return $product instanceof WC_Product; } ) ) : array();
	}

	/** Genera todas las tarjetas con un único componente visual. */
	private static function render_standard_product_cards( array $products, string $context = '' ): string {
		$cards = array();
		foreach ( $products as $product ) {
			if ( $product instanceof WC_Product ) { $cards[] = self::render_standard_product_card( $product, '', $context ); }
		}
		return implode( '', $cards );
	}

	/** Tarjeta estándar compartida por todos los shortcodes de colecciones. */
	private static function render_standard_product_card( WC_Product $product, string $attributes = '', string $context = '' ): string {
		$terms    = get_the_terms( $product->get_id(), 'product_cat' );
		$category = is_array( $terms ) && ! empty( $terms ) ? $terms[0]->name : '';
		$created  = $product->get_date_created();
		$badge    = $created && $created->getTimestamp() >= strtotime( '-30 days' ) ? '<span class="ruana-product-card__badge">NUEVO</span>' : '';

		return sprintf(
			'<article class="ruana-product-card%1$s"%2$s><div class="ruana-product-card__media">%3$s%4$s</div><h3 class="ruana-product-card__title"><a href="%5$s">%6$s</a></h3><p class="ruana-product-card__meta">%7$s</p><div class="ruana-product-card__price">%8$s</div><a class="ruana-product-card__cta" href="%5$s">Ver producto</a></article>',
			$context ? ' ' . esc_attr( $context ) : '',
			$attributes,
			self::render_product_gallery_for( $product ),
			$badge,
			esc_url( $product->get_permalink() ),
			esc_html( $product->get_name() ),
			esc_html( $category ),
			wp_kses_post( $product->get_price_html() )
		);
	}
/**
	 * Contador dinamico para el pie del Loop Grid.
	 */
	public static function render_catalog_progress( array $atts = array() ): string {
		$atts = shortcode_atts(
			array( 'per_page' => 30 ),
			$atts,
			'ruana_catalog_progress'
		);

		$per_page = max( 1, absint( $atts['per_page'] ) );
		$total    = 0;
		global $wp_query;
		if ( $wp_query instanceof WP_Query ) {
			$total = (int) $wp_query->found_posts;
		}

		if ( $total < 1 ) {
			return '';
		}

		$visible = min( $per_page, $total );
		return sprintf(
			'<p class="ruana-catalog-progress" data-ruana-catalog-progress data-total="%1$d" data-per-page="%2$d"><span data-ruana-progress-visible>%3$d</span>&ndash;<span data-ruana-progress-total>%1$d</span> de %1$d productos</p>',
			$total,
			$per_page,
			$visible
		);
	}

/**
	 * Texto editorial dinamico para cada archivo de categoria.
	 */
	public static function render_archive_intro(): string {
		if ( ! is_tax( 'product_cat' ) && ! is_shop() ) {
			return '';
		}

		$name        = is_shop() ? esc_html__( 'Ruana', 'ruana-catalogo' ) : single_term_title( '', false );
		$description = is_tax( 'product_cat' ) ? term_description() : '';

		if ( '' === trim( wp_strip_all_tags( $description ) ) ) {
			$description = sprintf(
				/* translators: %s: product category name. */
				esc_html__( 'La coleccion %s de Ruana reune prendas y accesorios creados con fibras naturales, sensibilidad contemporanea y tradicion artesanal andina. Descubre piezas versatiles, cuidadas en cada detalle y pensadas para acompanar un estilo autentico y consciente.', 'ruana-catalogo' ),
				esc_html( $name )
			);
		}

		return '<div class="ruana-archive-intro" data-ruana-archive-intro>' . wp_kses_post( wpautop( $description ) ) . '</div>';
	}

public static function enable_swatches_in_catalog( bool $enabled ): bool {
		return is_product_taxonomy() || is_shop() ? true : $enabled;
	}

public static function enqueue_assets(): void {
		$is_elementor_preview = isset( $_GET['elementor-preview'] ) || isset( $_GET['elementor_library'] );

		if ( ! is_shop() && ! is_product_taxonomy() && ! is_admin() && ! $is_elementor_preview ) {
			return;
		}

		self::enqueue_product_components();
	}
}
