<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Price_Manager {
	public const OPTION = 'ruana_price_manager_settings';

	public static function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}

		Ruana_Price_Manager_Pricing::boot();
		Ruana_Price_Manager_Admin::boot();
	}

	/** @return array{enabled:bool,percentage:float} */
	public static function settings(): array {
		$value = get_option( self::OPTION, array() );
		$value = is_array( $value ) ? $value : array();

		return array(
			'enabled'    => ! empty( $value['enabled'] ),
			'percentage' => self::sanitize_percentage( $value['percentage'] ?? 0 ),
		);
	}

	/** @param mixed $value */
	public static function sanitize_percentage( $value ): float {
		$value = is_string( $value ) ? str_replace( ',', '.', trim( $value ) ) : $value;
		if ( ! is_numeric( $value ) ) {
			return 0.0;
		}

		return min( 1000.0, max( 0.0, round( (float) $value, 4 ) ) );
	}

	public static function dependency_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'RUANA Price Manager requiere WooCommerce activo.', 'ruana-price-manager' ) . '</p></div>';
		}
	}
}

