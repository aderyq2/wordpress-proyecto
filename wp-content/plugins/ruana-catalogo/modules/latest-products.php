<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Orquesta la vista; las colecciones posteriores se cargan únicamente al solicitarlas. */
trait Ruana_Latest_Products {
	public static function render_latest_products(): string {
		if ( ! function_exists( 'wc_get_products' ) ) { return ''; }

		$available = self::get_available_product_subcategory_groups();
		$has_published_products = ! empty( wc_get_products( array( 'status'=>'publish', 'limit'=>1, 'return'=>'ids' ) ) );
		self::enqueue_collection_assets();
		if ( empty( $available ) ) { return self::render_collections_empty_state( $has_published_products ); }

		$initial_limit = 6;
		$tabs = array( '<button class="ruana-collections__tab is-active" type="button" data-ruana-collections-filter="all" aria-pressed="true">Todo</button>' );
		$sections = array();
		foreach ( $available as $index => $group ) {
			$tabs[] = sprintf( '<button class="ruana-collections__tab" type="button" data-ruana-collections-filter="%1$s" aria-pressed="false">%2$s</button>', esc_attr($group['key']), esc_html($group['title']) );
			if ( $index < $initial_limit ) {
				$products = self::get_recent_products_for_group( $group, 10, true );
				$sections[] = self::render_collection_section( $group, $products, $index, $initial_limit );
			} else {
				$sections[] = self::render_collection_placeholder( $group );
			}
		}

		$more = count( $available ) > $initial_limit ? '<button class="ruana-collections__more" type="button" data-ruana-collections-more>Ver más subcategorías</button>' : '';
		return sprintf(
			'<section class="ruana-collections" data-ruana-collections><header class="ruana-collections__heading"><h2>Lo más nuevo</h2></header><nav class="ruana-collections__tabs" aria-label="Filtrar subcategorías">%1$s</nav><div class="ruana-collections__list">%2$s</div>%3$s</section>',
			implode('', $tabs), implode('', $sections), $more
		);
	}
}
