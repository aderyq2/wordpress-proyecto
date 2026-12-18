<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

trait Ruana_Women_Sweaters {
	/** Este shortcode solo define título, límite y taxonomía; el componente común hace el resto. */
	public static function render_sweaters(): string {
		if ( ! function_exists( 'wc_get_products' ) ) { return ''; }
		$terms = get_terms( array( 'taxonomy'=>'product_cat', 'hide_empty'=>false ) );
		if ( is_wp_error( $terms ) ) { return ''; }

		$slugs = array();
		$url = wc_get_page_permalink( 'shop' );
		foreach ( $terms as $term ) {
			if ( false === strpos( sanitize_title( $term->name . '-' . $term->slug ), 'chompa' ) ) { continue; }
			$slugs[] = $term->slug;
			if ( 1 === count( $slugs ) ) {
				$term_url = get_term_link( $term );
				if ( ! is_wp_error( $term_url ) ) { $url = $term_url; }
			}
		}
		if ( empty( $slugs ) ) { return ''; }

		self::enqueue_collection_assets();
		return self::render_product_collection( array(
			'title'=>'Chompas', 'key'=>'chompas', 'url'=>$url,
			'limit'=>10, 'taxonomy'=>$slugs, 'context'=>'ruana-sweaters__card',
		) );
	}

	public static function render_women_sweaters(): string { return self::render_sweaters(); }
}
