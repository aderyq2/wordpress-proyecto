<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Featured_Description {
	private const REST_NAMESPACE = 'ruana-featured-description/v1';
	private const REST_ROUTE     = '/descriptions';
	private const CACHE_PREFIX   = 'ruana_fd_description_';
	private const MAX_PRODUCTS   = 20;

	public static function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest_route' ) );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'clear_product_cache' ) );
		add_action( 'save_post_product', array( __CLASS__, 'clear_product_cache' ) );
	}

	public static function enqueue_assets(): void {
		if ( ! is_front_page() ) {
			return;
		}

		wp_enqueue_style(
			'ruana-featured-description',
			RUANA_FD_URL . 'assets/css/featured-description.css',
			array(),
			RUANA_FD_VERSION
		);
		wp_enqueue_script(
			'ruana-featured-description',
			RUANA_FD_URL . 'assets/js/featured-description.js',
			array(),
			RUANA_FD_VERSION,
			true
		);
		wp_localize_script(
			'ruana-featured-description',
			'RuanaFeaturedDescription',
			array(
				'endpoint' => esc_url_raw( rest_url( self::REST_NAMESPACE . self::REST_ROUTE ) ),
				'limit'    => self::MAX_PRODUCTS,
			)
		);
	}

	public static function register_rest_route(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			self::REST_ROUTE,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'rest_descriptions' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'items' => array(
						'required' => true,
						'type'     => 'array',
					),
				),
			)
		);
	}

	public static function rest_descriptions( WP_REST_Request $request ) {
		$items = $request->get_param( 'items' );
		if ( ! is_array( $items ) || empty( $items ) || count( $items ) > self::MAX_PRODUCTS ) {
			return new WP_Error(
				'ruana_fd_invalid_items',
				__( 'La solicitud de productos no es válida.', 'ruana-featured-description' ),
				array( 'status' => 400 )
			);
		}

		$result = array();
		$seen   = array();
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$key = sanitize_key( (string) ( $item['key'] ?? '' ) );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;

			$product_id = self::resolve_product_id( $item );
			if ( $product_id <= 0 ) {
				continue;
			}

			$product = wc_get_product( $product_id );
			if ( ! $product instanceof WC_Product || 'publish' !== $product->get_status() ) {
				continue;
			}

			$description = self::get_cached_description( $product );
			if ( '' !== $description ) {
				$result[ $key ] = $description;
			}
		}

		return rest_ensure_response( array( 'descriptions' => $result ) );
	}

	/** @param array<string,mixed> $item */
	private static function resolve_product_id( array $item ): int {
		$product_id = absint( $item['id'] ?? 0 );
		if ( $product_id > 0 && 'product' === get_post_type( $product_id ) ) {
			return $product_id;
		}

		$url = esc_url_raw( (string) ( $item['url'] ?? '' ) );
		if ( '' === $url || ! self::is_local_url( $url ) ) {
			return 0;
		}

		$product_id = url_to_postid( $url );
		return $product_id > 0 && 'product' === get_post_type( $product_id ) ? $product_id : 0;
	}

	private static function is_local_url( string $url ): bool {
		$site_host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		$url_host  = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return '' !== $site_host && hash_equals( $site_host, $url_host );
	}

	private static function get_cached_description( WC_Product $product ): string {
		$cache_key = self::CACHE_PREFIX . $product->get_id();
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && array_key_exists( 'description', $cached ) ) {
			return (string) $cached['description'];
		}

		$description = self::clean_description( $product->get_short_description() );
		set_transient( $cache_key, array( 'description' => $description ), 12 * HOUR_IN_SECONDS );
		return $description;
	}

	public static function clean_description( string $description ): string {
		$description = wp_strip_all_tags( strip_shortcodes( $description ), true );
		$description = html_entity_decode( $description, ENT_QUOTES | ENT_HTML5, get_bloginfo( 'charset' ) ?: 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $description ) ?? '' );
	}

	public static function clear_product_cache( int $product_id ): void {
		delete_transient( self::CACHE_PREFIX . $product_id );
	}

	public static function dependency_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'RUANA Featured Description requiere WooCommerce activo.', 'ruana-featured-description' ) . '</p></div>';
		}
	}
}

