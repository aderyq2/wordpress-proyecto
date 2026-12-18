<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Consultas y presentación compartidas para colecciones dinámicas. */
trait Ruana_Product_Collections {
	private static function collection_query_var(): string { return 'ruana_collection'; }

	public static function register_collection_routes(): void {
		add_rewrite_rule( '^coleccion/([^/]+)/page/([0-9]+)/?$', 'index.php?post_type=product&' . self::collection_query_var() . '=$matches[1]&paged=$matches[2]', 'top' );
		add_rewrite_rule( '^coleccion/([^/]+)/?$', 'index.php?post_type=product&' . self::collection_query_var() . '=$matches[1]', 'top' );
		if ( get_option( 'ruana_collection_routes_version' ) !== self::VERSION ) {
			flush_rewrite_rules( false );
			update_option( 'ruana_collection_routes_version', self::VERSION, false );
		}
	}

	public static function register_collection_query_var( array $vars ): array {
		$vars[] = self::collection_query_var();
		return $vars;
	}

	public static function filter_collection_archive( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) { return; }
		$key = sanitize_title( (string) $query->get( self::collection_query_var() ) );
		if ( '' === $key ) { return; }
		$group = self::find_product_subcategory_group( $key );
		$slugs = $group ? $group['slugs'] : array();
		$query->set( 'post_type', 'product' );
		$query->set( 'post_status', 'publish' );
		$query->set( 'tax_query', array( array( 'taxonomy'=>'product_cat', 'field'=>'slug', 'terms'=>array_values(array_unique($slugs)), 'operator'=>'IN' ) ) );
		if ( empty( $slugs ) ) { $query->set( 'post__in', array( 0 ) ); }
	}

	public static function collection_archive_title( string $title ): string {
		$key = sanitize_title( (string) get_query_var( self::collection_query_var() ) );
		if ( '' === $key ) { return $title; }
		$group = self::find_product_subcategory_group( $key );
		return $group ? $group['title'] : $title;
	}

	public static function collection_document_title( string $title ): string {
		$collection = self::collection_archive_title( '' );
		return '' !== $collection ? $collection . ' | ' . get_bloginfo( 'name' ) : $title;
	}

	public static function collection_shop_page_title( string $title, int $post_id = 0 ): string {
		if ( $post_id !== (int) wc_get_page_id( 'shop' ) ) { return $title; }
		$collection = self::collection_archive_title( '' );
		return '' !== $collection ? $collection : $title;
	}

	private static function enqueue_collection_assets(): void {
		self::enqueue_product_components();
		$url = plugin_dir_url( dirname( __DIR__ ) . '/ruana-catalogo-dinamico.php' );
		wp_enqueue_style( 'ruana-product-collections', $url . 'assets/product-collections.css', array( 'ruana-catalogo-dinamico' ), self::VERSION );
		wp_enqueue_script( 'ruana-product-collections', $url . 'assets/product-collections.js', array( 'ruana-catalogo-dinamico' ), self::VERSION, true );
		wp_localize_script( 'ruana-product-collections', 'RuanaCollectionsConfig', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( 'ruana_load_collection' ),
			'action' => 'ruana_load_collection',
			'pageSize' => 6,
		) );
	}

	private static function collection_cache_version(): int {
		return max( 1, (int) get_option( 'ruana_collection_cache_version', 1 ) );
	}

	private static function collection_cache_key( string $suffix ): string {
		return 'ruana_col_' . self::collection_cache_version() . '_' . md5( $suffix );
	}

	public static function invalidate_product_collection_cache( ...$ignored ): void {
		static $invalidated = false;
		if ( $invalidated ) { return; }
		update_option( 'ruana_collection_cache_version', self::collection_cache_version() + 1, false );
		$invalidated = true;
	}

	public static function maybe_invalidate_deleted_product( int $post_id ): void {
		if ( in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true ) ) {
			self::invalidate_product_collection_cache();
		}
	}

	private static function get_product_subcategory_groups(): array {
		$key = self::collection_cache_key( 'subcategory_groups' );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) { return $cached; }
		$terms = get_terms( array( 'taxonomy'=>'product_cat', 'hide_empty'=>false ) );
		if ( is_wp_error( $terms ) ) { return array(); }
		$groups = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term || $term->parent < 1 ) { continue; }
			$group_key = sanitize_title( $term->name );
			if ( '' === $group_key ) { continue; }
			if ( ! isset( $groups[$group_key] ) ) {
				$groups[$group_key] = array( 'key'=>$group_key, 'title'=>$term->name, 'slugs'=>array(), 'url'=>home_url( user_trailingslashit( 'coleccion/' . $group_key ) ) );
			}
			$groups[$group_key]['slugs'][] = $term->slug;
		}
		$result = array_values( $groups );
		set_transient( $key, $result, 6 * HOUR_IN_SECONDS );
		return $result;
	}

	private static function find_product_subcategory_group( string $key ): ?array {
		foreach ( self::get_product_subcategory_groups() as $group ) {
			if ( $group['key'] === $key ) { return $group; }
		}
		return null;
	}

	private static function get_available_product_subcategory_groups(): array {
		$available = array();
		foreach ( self::get_product_subcategory_groups() as $group ) {
			if ( ! empty( self::get_recent_products_for_group( $group, 1, true ) ) ) { $available[] = $group; }
		}
		return $available;
	}

	private static function get_recent_products_for_group( array $group, int $limit = 10, bool $in_stock = true ): array {
		$slugs = array_values( array_unique( (array) $group['slugs'] ) );
		sort( $slugs, SORT_STRING );
		$limit = max( 1, $limit );
		$key = self::collection_cache_key( 'recent_' . implode('|',$slugs) . '|' . $limit . '|' . ( $in_stock ? 'stock' : 'all' ) );
		$ids = get_transient( $key );
		if ( false === $ids ) {
			$query = array( 'limit'=>$limit, 'taxonomy'=>$slugs );
			if ( ! $in_stock ) { $query['stock_status'] = null; }
			$products = self::query_standard_products( $query );
			$ids = array_map( static function ( WC_Product $product ): int { return $product->get_id(); }, $products );
			set_transient( $key, $ids, 30 * MINUTE_IN_SECONDS );
		}
		$products = array_map( 'wc_get_product', (array) $ids );
		return array_values( array_filter( $products, static function ( $product ): bool { return $product instanceof WC_Product; } ) );
	}

	/** Carril único: cada shortcode aporta solamente configuración y consulta. */
	private static function render_product_collection( array $config ): string {
		$config = wp_parse_args( $config, array(
			'title'=>'', 'key'=>'', 'url'=>'', 'limit'=>10, 'taxonomy'=>array(),
			'products'=>null, 'index'=>0, 'initial_limit'=>PHP_INT_MAX, 'context'=>'',
		) );
		$products = is_array( $config['products'] ) ? $config['products'] : self::query_standard_products( array(
			'limit'=>(int)$config['limit'], 'taxonomy'=>(array)$config['taxonomy'],
		) );
		$cards = self::render_standard_product_cards( $products, (string)$config['context'] );
		if ( '' === $cards ) { return ''; }
		$hidden = (int)$config['index'] >= (int)$config['initial_limit'];
		return sprintf(
			'<section class="ruana-collection%1$s" data-ruana-collection="%2$s"%3$s><header class="ruana-collection__header"><h3>%4$s</h3><div class="ruana-collection__controls"><a href="%5$s">Ver todo &rarr;</a><div class="ruana-collection__arrows"><button type="button" data-ruana-prev aria-label="Productos anteriores">&lsaquo;</button><button type="button" data-ruana-next aria-label="Productos siguientes">&rsaquo;</button></div></div></header><div class="ruana-collection__viewport"><div class="ruana-collection__track" data-ruana-track>%6$s</div></div></section>',
			$hidden?' is-overflow':'', esc_attr($config['key']), $hidden?' hidden':'', esc_html($config['title']), esc_url($config['url']), $cards
		);
	}

	private static function render_collection_section( array $group, array $products, int $index, int $initial_limit = 6 ): string {
		return self::render_product_collection( array(
			'title'=>$group['title'], 'key'=>$group['key'], 'url'=>$group['url'],
			'products'=>$products, 'index'=>$index, 'initial_limit'=>$initial_limit,
		) );
	}

	private static function render_collection_placeholder( array $group ): string {
		return '<div data-ruana-collection-placeholder="' . esc_attr( $group['key'] ) . '" hidden></div>';
	}

	public static function ajax_load_collection(): void {
		check_ajax_referer( 'ruana_load_collection', 'nonce' );
		if ( ! function_exists( 'wc_get_products' ) ) { wp_send_json_error( array( 'message'=>'WooCommerce no está disponible.' ), 503 ); }
		$key = sanitize_title( wp_unslash( $_POST['key'] ?? '' ) );
		$group = self::find_product_subcategory_group( $key );
		if ( ! $group ) { wp_send_json_error( array( 'message'=>'Colección no encontrada.' ), 404 ); }
		$products = self::get_recent_products_for_group( $group, 10, true );
		$html = self::render_collection_section( $group, $products, 0, PHP_INT_MAX );
		if ( '' === $html ) { wp_send_json_error( array( 'message'=>'Productos temporalmente agotados.' ), 404 ); }
		wp_send_json_success( array( 'key'=>$key, 'html'=>$html ) );
	}

	private static function render_collections_empty_state( bool $has_published_products ): string {
		$message = $has_published_products ? 'Productos temporalmente agotados.' : 'Aún no hay productos disponibles.';
		return '<div class="ruana-collections-empty" role="status">' . esc_html( $message ) . '</div>';
	}
}
