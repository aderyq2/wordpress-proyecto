<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Tariffs {
	public const OPTION = 'ruana_envios_manual_tariffs';

	private const CARRIERS = array(
		'shalom'  => 'Shalom',
		'olva'    => 'Olva',
		'serpost' => 'Serpost',
	);

	public static function register(): void {
		add_filter( 'woocommerce_cart_shipping_packages', array( __CLASS__, 'add_package_context' ), 100 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'apply_rates' ), 100, 2 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'invalidate_cache' ), 10, 3 );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'invalidate_cache' ), 10, 2 );
	}

	/** @param array<int,array<string,mixed>> $packages
	 *  @return array<int,array<string,mixed>>
	 */
	public static function add_package_context( array $packages ): array {
		$data    = self::checkout_data();
		$context = array(
			'ubigeo' => self::destination_ubigeo( $data ),
			'agency' => sanitize_text_field( (string) ( $data['billing_ruana_agency'] ?? '' ) ),
		);
		foreach ( $packages as &$package ) {
			$package['ruana_envios_context'] = $context;
		}
		unset( $package );
		return $packages;
	}

	/** @return array<string,string> */
	public static function carriers(): array {
		return self::CARRIERS;
	}

	/** @return array<int,array<string,mixed>> */
	public static function manual(): array {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	public static function all(): array {
		return Ruana_Envios_Rate_Resolver::all();
	}

	/** @return array<int,array<string,mixed>> */
	public static function agencies( ?float $weight_kg = null ): array {
		return Ruana_Envios_Rate_Resolver::agencies( $weight_kg );
	}

	/** @return array<int,array{carrier:string,ubigeo:string,min:float,max:float}> */
	public static function public_ranges(): array {
		return Ruana_Envios_Rate_Resolver::public_ranges();
	}

	/** @return array<string,mixed>|null */
	public static function match( string $carrier, string $ubigeo, float $weight_kg, string $agency_code = '' ): ?array {
		return Ruana_Envios_Rate_Resolver::resolve( $carrier, $ubigeo, $weight_kg, $agency_code );
	}

	public static function cost( array $tariff ): float {
		return max( (float) ( $tariff['price'] ?? 0 ), (float) ( $tariff['route_minimum'] ?? 0 ) );
	}

	public static function covers_destination( string $agency_ubigeo, string $destination_ubigeo ): bool {
		return preg_match( '/^\d{6}$/', $agency_ubigeo )
			&& preg_match( '/^\d{6}$/', $destination_ubigeo )
			&& substr( $agency_ubigeo, 0, 4 ) === substr( $destination_ubigeo, 0, 4 );
	}

	/** @param array<string,WC_Shipping_Rate> $rates
	 *  @param array<string,mixed> $package
	 *  @return array<string,WC_Shipping_Rate>
	 */
	public static function apply_rates( array $rates, array $package ): array {
		foreach ( $rates as $rate_id => $rate ) {
			if ( in_array( $rate->get_method_id(), array( 'local_pickup', 'pickup_location' ), true ) ) {
				$rate->set_cost( 0 );
				$rate->set_taxes( array() );
				continue;
			}
			$carrier = self::carrier_from_label( (string) $rate->get_label(), (string) $rate_id );
			if ( '' === $carrier ) {
				continue;
			}
			if ( ! ( 0 === strpos( $rate->get_method_id(), 'ruana_envios_' ) ) ) {
				unset( $rates[ $rate_id ] );
				continue;
			}
		}
		return $rates;
	}

	/** Invalida los datos normalizados y el hash de paquetes de WooCommerce. */
	public static function invalidate_cache( ...$unused ): void {
		unset( $unused );
		Ruana_Envios_Rate_Resolver::reset_cache();
		Ruana_Envios_National::reset_cache();
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	public static function carrier_from_label( string $label, string $rate_id = '' ): string {
		$method_id = strstr( $rate_id, ':', true );
		$method_id = false === $method_id ? $rate_id : $method_id;
		if ( 0 === strpos( $method_id, 'ruana_envios_' ) ) {
			$carrier = substr( $method_id, strlen( 'ruana_envios_' ) );
			return isset( self::CARRIERS[ $carrier ] ) ? $carrier : '';
		}
		$normalized = strtolower( remove_accents( wp_strip_all_tags( $label ) ) );
		$carrier    = '';
		foreach ( self::CARRIERS as $key => $name ) {
			if ( false !== strpos( $normalized, strtolower( $name ) ) ) {
				$carrier = $key;
				break;
			}
		}
		$carrier = sanitize_key( (string) apply_filters( 'ruana_envios_carrier_for_shipping_rate', $carrier, $rate_id, $label ) );
		return isset( self::CARRIERS[ $carrier ] ) ? $carrier : '';
	}

	/** @param array<string,mixed> $data */
	public static function destination_ubigeo( array $data ): string {
		$prefix  = ! empty( $data['ship_to_different_address'] ) ? 'shipping' : 'billing';
		$ubigeo = sanitize_text_field( (string) ( $data[ $prefix . '_ruana_ubigeo' ] ?? '' ) );
		return null !== Ruana_Envios_Ubigeo::find( $ubigeo ) ? $ubigeo : '';
	}

	/** @return array<string,mixed> */
	public static function checkout_data(): array {
		$data = array();
		if ( isset( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		foreach ( array( 'billing_ruana_ubigeo', 'shipping_ruana_ubigeo', 'billing_ruana_agency', 'ship_to_different_address' ) as $key ) {
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$data[ $key ] = wc_clean( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}
		return is_array( $data ) ? $data : array();
	}

	/** @param array<string,mixed> $package
	 *  @return array{ubigeo:string,agency:string}
	 */
	public static function package_context( array $package ): array {
		$context = is_array( $package['ruana_envios_context'] ?? null ) ? $package['ruana_envios_context'] : array();
		if ( empty( $context ) ) {
			$data    = self::checkout_data();
			$context = array(
				'ubigeo' => self::destination_ubigeo( $data ),
				'agency' => sanitize_text_field( (string) ( $data['billing_ruana_agency'] ?? '' ) ),
			);
		}
		return array(
			'ubigeo' => sanitize_text_field( (string) ( $context['ubigeo'] ?? '' ) ),
			'agency' => sanitize_text_field( (string) ( $context['agency'] ?? '' ) ),
		);
	}

	/** @return array<string,float> */
	private static function shipping_taxes( WC_Shipping_Rate $rate, float $cost ): array {
		$instance = $rate->get_instance_id() ? WC_Shipping_Zones::get_shipping_method( $rate->get_instance_id() ) : false;
		if ( ! $instance || 'taxable' !== $instance->get_option( 'tax_status', 'none' ) ) {
			return array();
		}
		return WC_Tax::calc_shipping_tax( $cost, WC_Tax::get_shipping_tax_rates() );
	}
}
