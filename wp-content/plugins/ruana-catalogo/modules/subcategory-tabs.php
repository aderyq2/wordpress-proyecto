<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Subcategory_Tabs {
/**
	 * Renderiza "Todo" y las subcategorias directas de la categoria visitada.
	 */
	public static function render_subcategory_tabs(): string {
		if ( ! is_tax( 'product_cat' ) ) {
			return '';
		}

		$current = get_queried_object();
		if ( ! $current instanceof WP_Term || 'product_cat' !== $current->taxonomy ) {
			return '';
		}

		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $current->term_id,
				'hide_empty' => true,
				'orderby'    => 'menu_order',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $children ) || empty( $children ) ) {
			return '';
		}

		$selected_slug = self::selected_child_slug( $current );
		$base_url      = get_term_link( $current );
		if ( is_wp_error( $base_url ) ) {
			return '';
		}

		$items   = array();
		$items[] = sprintf(
			'<a class="ruana-category-tabs__item%1$s" href="%2$s"%3$s>%4$s</a>',
			'' === $selected_slug ? ' is-active' : '',
			esc_url( $base_url ),
			'' === $selected_slug ? ' aria-current="page"' : '',
			esc_html__( 'Todo', 'ruana-catalogo' )
		);

		foreach ( $children as $child ) {
			$is_active = $selected_slug === $child->slug;
			$url       = add_query_arg( self::FILTER_QUERY_KEY, $child->slug, $base_url );
			$items[]   = sprintf(
				'<a class="ruana-category-tabs__item%1$s" href="%2$s"%3$s>%4$s</a>',
				$is_active ? ' is-active' : '',
				esc_url( $url ),
				$is_active ? ' aria-current="page"' : '',
				esc_html( $child->name )
			);
		}

		return '<nav class="ruana-category-tabs" aria-label="Subcategorias de productos">' . implode( '', $items ) . '</nav>';
	}

/**
	 * Solo acepta un termino que sea hijo directo de la categoria actual.
	 */
	private static function selected_child_slug( WP_Term $current ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtro publico y de solo lectura.
		$raw_slug = isset( $_GET[ self::FILTER_QUERY_KEY ] ) ? wp_unslash( $_GET[ self::FILTER_QUERY_KEY ] ) : '';
		$slug     = sanitize_title( $raw_slug );
		if ( '' === $slug ) {
			return '';
		}

		$child = get_term_by( 'slug', $slug, 'product_cat' );
		if ( ! $child instanceof WP_Term || (int) $child->parent !== (int) $current->term_id ) {
			return '';
		}

		return $child->slug;
	}
}
