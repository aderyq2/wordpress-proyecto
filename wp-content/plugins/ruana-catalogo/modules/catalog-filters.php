<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Catalog_Filters {
/**
	 * Panel de filtros ligero. El formulario usa GET y JavaScript solo controla
	 * la interfaz; no se realizan peticiones en segundo plano.
	 */
	public static function render_catalog_filters(): string {
		if ( ! is_shop() && ! is_tax( 'product_cat' ) ) {
			return '';
		}

		$filters      = self::selected_filters();
		$category     = self::filter_category_terms();
		$color_tax    = self::find_product_attribute_taxonomy( array( 'color', 'colour', 'colores' ) );
		$size_tax     = self::find_product_attribute_taxonomy( array( 'size', 'sizes', 'talla', 'tallas' ) );
		$material_tax = self::find_product_attribute_taxonomy( array( 'material', 'materials', 'materiales' ) );
		$colors       = self::filter_attribute_terms( $color_tax );
		$sizes        = self::filter_attribute_terms( $size_tax );
		$materials    = self::filter_attribute_terms( $material_tax );
		$action       = self::current_archive_url();
		$total        = self::current_result_count();
		$active_count = count( $filters['category'] ) + count( $filters['color'] ) + count( $filters['size'] ) + count( $filters['material'] );

		if ( null !== $filters['min_price'] ) {
			$active_count++;
		}
		if ( null !== $filters['max_price'] ) {
			$active_count++;
		}
		$groups = array();
		if ( ! empty( $category ) ) {
			$groups[] = self::render_checkbox_group( 'category', esc_html__( 'Categoría', 'ruana-catalogo' ), $category, $filters['category'] );
		}
		$groups[] = self::render_price_group( $filters['min_price'], $filters['max_price'] );
		if ( ! empty( $colors ) ) {
			$groups[] = self::render_color_group( $colors, $filters['color'] );
		}
		if ( ! empty( $sizes ) ) {
			$groups[] = self::render_checkbox_group( 'size', esc_html__( 'Talla', 'ruana-catalogo' ), $sizes, $filters['size'] );
		}
		if ( ! empty( $materials ) ) {
			$groups[] = self::render_checkbox_group( 'material', esc_html__( 'Material', 'ruana-catalogo' ), $materials, $filters['material'] );
		}

		$badge = $active_count > 0 ? '<span class="ruana-filter-trigger__count" aria-label="' . esc_attr( sprintf( _n( '%d filtro activo', '%d filtros activos', $active_count, 'ruana-catalogo' ), $active_count ) ) . '">' . esc_html( (string) $active_count ) . '</span>' : '';
		$clear = $active_count > 0
			? '<a class="ruana-filters__clear" href="' . esc_url( $action ) . '">' . esc_html__( 'Limpiar filtros', 'ruana-catalogo' ) . '</a>'
			: '<span class="ruana-filters__clear is-disabled" aria-disabled="true">' . esc_html__( 'Limpiar filtros', 'ruana-catalogo' ) . '</span>';

		return sprintf(
			'<div class="ruana-filter-shell" data-ruana-filter-shell><button class="ruana-filter-trigger" type="button" data-ruana-filter-open aria-haspopup="dialog" aria-controls="ruana-catalog-filters"><span>%1$s</span>%2$s<i class="fas fa-sliders-h ruana-filter-trigger__icon" aria-hidden="true"></i></button><div class="ruana-filter-backdrop" data-ruana-filter-close hidden></div><aside id="ruana-catalog-filters" class="ruana-filters" role="dialog" aria-modal="true" aria-labelledby="ruana-filters-title" aria-hidden="true" tabindex="-1"><form class="ruana-filters__form" action="%3$s" method="get"><header class="ruana-filters__header"><h2 id="ruana-filters-title">%4$s</h2><button class="ruana-filters__close" type="button" data-ruana-filter-close aria-label="%5$s">&times;</button></header><div class="ruana-filters__body">%6$s</div><footer class="ruana-filters__footer">%7$s<button class="ruana-filters__submit" type="submit" data-apply-label="%9$s">%8$s</button></footer></form></aside></div>',
			esc_html__( 'Filtros', 'ruana-catalogo' ),
			$badge,
			esc_url( $action ),
			esc_html__( 'Filtros', 'ruana-catalogo' ),
			esc_attr__( 'Cerrar filtros', 'ruana-catalogo' ),
			implode( '', $groups ),
			$clear,
			esc_html( sprintf( _n( 'Mostrar %d producto', 'Mostrar %d productos', $total, 'ruana-catalogo' ), $total ) ),
			esc_attr__( 'Aplicar filtros', 'ruana-catalogo' )
		);
	}

private static function render_checkbox_group( string $key, string $label, array $terms, array $selected ): string {
		$items = array();
		$name  = self::FILTER_KEYS[ $key ] . '[]';
		foreach ( $terms as $term ) {
			$is_selected = in_array( $term->slug, $selected, true );
			$items[]     = sprintf(
				'<label class="ruana-filter-option"><input type="checkbox" name="%1$s" value="%2$s"%3$s><span class="ruana-filter-option__box" aria-hidden="true"></span><span class="ruana-filter-option__label">%4$s</span><span class="ruana-filter-option__count">%5$d</span></label>',
				esc_attr( $name ),
				esc_attr( $term->slug ),
				checked( $is_selected, true, false ),
				esc_html( $term->name ),
				(int) $term->count
			);
		}

		return self::render_filter_group( $key, $label, implode( '', $items ), ! empty( $selected ) );
	}

private static function render_price_group( ?float $min, ?float $max ): string {
		$content = sprintf(
			'<div class="ruana-price-range"><label><span class="screen-reader-text">%1$s</span><span class="ruana-price-range__currency" aria-hidden="true">S/</span><input type="number" inputmode="decimal" min="0" step="1" name="%2$s" value="%3$s" placeholder="0"></label><span class="ruana-price-range__separator" aria-hidden="true"></span><label><span class="screen-reader-text">%4$s</span><span class="ruana-price-range__currency" aria-hidden="true">S/</span><input type="number" inputmode="decimal" min="0" step="1" name="%5$s" value="%6$s" placeholder="500"></label></div>',
			esc_html__( 'Precio mínimo', 'ruana-catalogo' ),
			esc_attr( self::FILTER_KEYS['min_price'] ),
			esc_attr( null === $min ? '' : self::format_price_input( $min ) ),
			esc_html__( 'Precio máximo', 'ruana-catalogo' ),
			esc_attr( self::FILTER_KEYS['max_price'] ),
			esc_attr( null === $max ? '' : self::format_price_input( $max ) )
		);

		return self::render_filter_group( 'price', esc_html__( 'Precio', 'ruana-catalogo' ), $content, null !== $min || null !== $max );
	}

private static function render_color_group( array $terms, array $selected ): string {
		$items = array();
		foreach ( $terms as $term ) {
			$is_selected = in_array( $term->slug, $selected, true );
			$hex         = self::term_color( $term );
			$items[]     = sprintf(
				'<label class="ruana-color-option" title="%1$s"><input type="checkbox" name="%2$s[]" value="%3$s"%4$s><span class="ruana-color-option__swatch" style="--ruana-filter-color:%5$s" aria-hidden="true"></span><span class="screen-reader-text">%1$s (%6$d)</span></label>',
				esc_attr( $term->name ),
				esc_attr( self::FILTER_KEYS['color'] ),
				esc_attr( $term->slug ),
				checked( $is_selected, true, false ),
				esc_attr( $hex ),
				(int) $term->count
			);
		}

		return self::render_filter_group( 'color', esc_html__( 'Color', 'ruana-catalogo' ), '<div class="ruana-color-options">' . implode( '', $items ) . '</div>', ! empty( $selected ) );
	}

private static function render_filter_group( string $key, string $label, string $content, bool $active ): string {
		$id = 'ruana-filter-' . sanitize_html_class( $key );
		return sprintf(
			'<section class="ruana-filter-group%1$s"><button class="ruana-filter-group__toggle" type="button" aria-expanded="%2$s" aria-controls="%3$s"><span>%4$s</span><span class="ruana-filter-group__icon" aria-hidden="true"></span></button><div id="%3$s" class="ruana-filter-group__content"%5$s>%6$s</div></section>',
			$active ? ' is-active' : '',
			$active ? 'true' : 'false',
			esc_attr( $id ),
			$label,
			$active ? '' : ' hidden',
			$content
		);
	}

private static function selected_filters(): array {
		return array(
			'category'  => self::request_slugs( self::FILTER_KEYS['category'] ),
			'color'     => self::request_slugs( self::FILTER_KEYS['color'] ),
			'size'      => self::request_slugs( self::FILTER_KEYS['size'] ),
			'material'  => self::request_slugs( self::FILTER_KEYS['material'] ),
			'orderby'   => self::request_orderby(),
			'min_price' => self::request_price( self::FILTER_KEYS['min_price'] ),
			'max_price' => self::request_price( self::FILTER_KEYS['max_price'] ),
		);
	}

private static function request_orderby(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Orden publico de solo lectura.
		$value = isset( $_GET[ self::FILTER_KEYS['orderby'] ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER_KEYS['orderby'] ] ) ) : 'menu_order';
		return in_array( $value, array( 'menu_order', 'date', 'price', 'price-desc' ), true ) ? $value : 'menu_order';
	}

private static function request_slugs( string $key ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtros pÃºblicos de solo lectura.
		$raw = isset( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : array();
		$raw = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
		return array_values( array_unique( array_filter( array_map( 'sanitize_title', $raw ) ) ) );
	}

private static function request_price( string $key ): ?float {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Filtros pÃºblicos de solo lectura.
		$raw = isset( $_GET[ $key ] ) ? wp_unslash( $_GET[ $key ] ) : '';
		if ( '' === trim( (string) $raw ) ) {
			return null;
		}

		$value = function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $raw ) : (float) $raw;
		return max( 0, (float) $value );
	}

private static function filter_category_terms(): array {
		$parent = 0;
		if ( is_tax( 'product_cat' ) ) {
			$current = get_queried_object();
			if ( $current instanceof WP_Term ) {
				$parent = (int) $current->term_id;
			}
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $parent,
				'hide_empty' => true,
				'orderby'    => 'menu_order',
				'order'      => 'ASC',
			)
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

private static function find_product_attribute_taxonomy( array $aliases ): string {
		if ( ! function_exists( 'wc_get_attribute_taxonomies' ) ) {
			return '';
		}

		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$name  = sanitize_title( (string) $attribute->attribute_name );
			$label = sanitize_title( (string) $attribute->attribute_label );
			foreach ( $aliases as $alias ) {
				$needle = sanitize_title( $alias );
				if ( $needle === $name || $needle === $label ) {
					return wc_attribute_taxonomy_name( $attribute->attribute_name );
				}
			}
		}

		return '';
	}

private static function filter_attribute_terms( string $taxonomy ): array {
		if ( '' === $taxonomy || ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		return is_wp_error( $terms ) ? array() : $terms;
	}

private static function current_archive_url(): string {
		if ( is_shop() ) {
			return (string) get_permalink( wc_get_page_id( 'shop' ) );
		}

		$current = get_queried_object();
		$url     = $current instanceof WP_Term ? get_term_link( $current ) : home_url( '/' );
		return is_wp_error( $url ) ? home_url( '/' ) : (string) $url;
	}

private static function current_result_count(): int {
		global $wp_query;
		return $wp_query instanceof WP_Query ? max( 0, (int) $wp_query->found_posts ) : 0;
	}

private static function format_price_input( float $price ): string {
		return 0.0 === fmod( $price, 1.0 ) ? (string) (int) $price : number_format( $price, 2, '.', '' );
	}

private static function term_color( WP_Term $term ): string {
		foreach ( array( 'cfvsw_color', 'color', 'product_attribute_color' ) as $meta_key ) {
			$hex = sanitize_hex_color( (string) get_term_meta( $term->term_id, $meta_key, true ) );
			if ( $hex ) {
				return $hex;
			}
		}

		$palette = array(
			'negro' => '#171717', 'black' => '#171717', 'blanco' => '#f8f7f3', 'white' => '#f8f7f3',
			'beige' => '#dfc8a7', 'crema' => '#e9dfcf', 'cream' => '#e9dfcf', 'marron' => '#6c5b4d',
			'brown' => '#6c5b4d', 'gris' => '#88837d', 'grey' => '#88837d', 'gray' => '#88837d',
			'azul' => '#24364a', 'blue' => '#24364a', 'rojo' => '#823a35', 'red' => '#823a35',
			'verde' => '#5d6753', 'green' => '#5d6753', 'dorado' => '#b99a63', 'gold' => '#b99a63',
		);

		return $palette[ sanitize_title( $term->name ) ] ?? '#dedbd5';
	}

/**
	 * Aplica filtros validados a la consulta principal del catÃ¡logo.
	 * Los grupos diferentes usan AND y las opciones de un mismo grupo usan IN.
	 */
	public static function filter_product_archive( WP_Query $query ): void {
		$is_catalog = $query->is_post_type_archive( 'product' ) || $query->is_tax( 'product_cat' );
		if ( is_admin() || ! $query->is_main_query() || ! $is_catalog ) {
			return;
		}

		$filters   = self::selected_filters();
		$tax_query = (array) $query->get( 'tax_query' );

		if ( $query->is_tax( 'product_cat' ) ) {
			$current       = get_queried_object();
			$selected_slug = $current instanceof WP_Term ? self::selected_child_slug( $current ) : '';
			if ( '' !== $selected_slug && empty( $filters['category'] ) ) {
				$filters['category'] = array( $selected_slug );
			}
		}

		self::append_tax_filter( $tax_query, 'product_cat', $filters['category'] );
		self::append_tax_filter( $tax_query, self::find_product_attribute_taxonomy( array( 'color', 'colour', 'colores' ) ), $filters['color'] );
		self::append_tax_filter( $tax_query, self::find_product_attribute_taxonomy( array( 'size', 'sizes', 'talla', 'tallas' ) ), $filters['size'] );
		self::append_tax_filter( $tax_query, self::find_product_attribute_taxonomy( array( 'material', 'materials', 'materiales' ) ), $filters['material'] );

		$query->set( 'tax_query', $tax_query );
		self::apply_catalog_ordering( $query, $filters['orderby'] );

	}

private static function apply_catalog_ordering( WP_Query $query, string $orderby ): void {
		if ( function_exists( 'WC' ) && WC()->query ) {
			$args = WC()->query->get_catalog_ordering_args( $orderby, '' );
			foreach ( array( 'orderby', 'order', 'meta_key' ) as $key ) {
				if ( isset( $args[ $key ] ) && '' !== $args[ $key ] ) {
					$query->set( $key, $args[ $key ] );
				}
			}
		}
	}

private static function append_tax_filter( array &$tax_query, string $taxonomy, array $slugs ): void {
		if ( '' === $taxonomy || empty( $slugs ) || ! taxonomy_exists( $taxonomy ) ) {
			return;
		}

		$valid_terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'slug'       => $slugs,
				'hide_empty' => false,
				'fields'     => 'slugs',
			)
		);
		if ( is_wp_error( $valid_terms ) || empty( $valid_terms ) ) {
			return;
		}

		$tax_query[] = array(
			'taxonomy'         => $taxonomy,
			'field'            => 'slug',
			'terms'            => $valid_terms,
			'include_children' => 'product_cat' === $taxonomy,
			'operator'         => 'IN',
		);
	}
}
