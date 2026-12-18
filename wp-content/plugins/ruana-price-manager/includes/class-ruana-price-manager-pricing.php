<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Price_Manager_Pricing {
	/** @var array{enabled:bool,percentage:float}|null */
	private static ?array $settings = null;

	public static function boot(): void {
		foreach ( array( 'price', 'regular_price', 'sale_price' ) as $property ) {
			add_filter( 'woocommerce_product_get_' . $property, array( __CLASS__, 'filter_product_price' ), 20, 2 );
			add_filter( 'woocommerce_product_variation_get_' . $property, array( __CLASS__, 'filter_product_price' ), 20, 2 );
			add_filter( 'woocommerce_variation_prices_' . $property, array( __CLASS__, 'filter_variation_price' ), 20, 3 );
		}

		add_filter( 'woocommerce_get_variation_prices_hash', array( __CLASS__, 'variation_prices_hash' ), 20, 3 );
	}

	/** @param mixed $price
	 *  @param mixed $product
	 *  @return mixed
	 */
	public static function filter_product_price( $price, $product ) {
		unset( $product );
		if ( self::skip_request() ) {
			return $price;
		}

		return self::adjust( $price );
	}

	/** @param mixed $price
	 *  @param mixed $variation
	 *  @param mixed $product
	 *  @return mixed
	 */
	public static function filter_variation_price( $price, $variation, $product ) {
		unset( $variation, $product );
		if ( self::skip_request() ) {
			return $price;
		}

		return self::adjust( $price );
	}

	/** @param array<int|string,mixed> $hash
	 *  @param mixed $product
	 *  @return array<int|string,mixed>
	 */
	public static function variation_prices_hash( array $hash, $product, bool $for_display ): array {
		unset( $product, $for_display );
		$settings = self::get_settings();
		$hash['ruana_price_manager'] = array(
			'enabled'    => $settings['enabled'],
			'percentage' => $settings['percentage'],
			'version'    => RUANA_PM_VERSION,
		);

		return $hash;
	}

	/** @param mixed $price
	 *  @return mixed
	 */
	public static function adjust( $price ) {
		$settings = self::get_settings();
		if ( ! $settings['enabled'] || $settings['percentage'] <= 0 || '' === $price || null === $price || ! is_numeric( $price ) ) {
			return $price;
		}

		return self::calculate( (float) $price, $settings['percentage'] );
	}

	public static function calculate( float $base_price, float $percentage ): string {
		$percentage = max( 0.0, $percentage );
		return number_format( round( $base_price * ( 1 + $percentage / 100 ), 2 ), 2, '.', '' );
	}

	public static function reset_runtime_cache(): void {
		self::$settings = null;
	}

	/** @return array{enabled:bool,percentage:float} */
	private static function get_settings(): array {
		if ( null === self::$settings ) {
			self::$settings = Ruana_Price_Manager::settings();
		}

		return self::$settings;
	}

	private static function skip_request(): bool {
		return is_admin() && ! wp_doing_ajax();
	}
}

