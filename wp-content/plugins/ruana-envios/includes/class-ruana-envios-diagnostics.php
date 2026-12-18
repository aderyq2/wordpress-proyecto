<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Diagnostics {
	private static array $calculations = array();
	private static array $before_rates = array();
	private static array $after_rates = array();

	public static function register(): void {
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'capture_before' ), 1, 2 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'capture_after' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_review_order_after_shipping', array( __CLASS__, 'render' ) );
	}

	public static function capture_before( array $rates, array $package ): array {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			self::$before_rates = self::summarize_rates( $rates );
		}
		return $rates;
	}

	public static function capture_after( array $rates, array $package ): array {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			self::$after_rates = self::summarize_rates( $rates );
		}
		return $rates;
	}

	public static function calculation( string $carrier, string $status ): void {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			self::$calculations[ $carrier ] = $status;
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! WC()->shipping() ) {
			return;
		}
		$packages = WC()->shipping()->get_packages();
		$package  = is_array( $packages[0] ?? null ) ? $packages[0] : array();
		$context  = Ruana_Envios_Tariffs::package_context( $package );
		$payload  = Ruana_Envios_Logistics::from_shipping_package( $package );
		$weight   = (float) ( $payload['total_weight_kg'] ?? 0 );
		$national = Ruana_Envios_National::stats();
		$sources  = Ruana_Envios_Rate_Resolver::sources();
		$zone     = ! empty( $package ) ? WC_Shipping_Zones::get_zone_matching_package( $package ) : null;
		$rates    = self::summarize_rates( is_array( $package['rates'] ?? null ) ? $package['rates'] : array() );
		$stored   = WC()->session ? WC()->session->get( 'shipping_for_package_0', array() ) : array();
		$session_rates = self::summarize_rates( is_array( $stored['rates'] ?? null ) ? $stored['rates'] : array() );
		$registered = array();
		foreach ( WC()->shipping()->get_shipping_methods() as $id => $method ) {
			$registered[] = (string) $id . ':' . ( is_object( $method ) && is_callable( array( $method, 'is_enabled' ) ) && $method->is_enabled() ? 'on' : 'off' );
		}
		?>
		<tr class="ruana-checkout-diagnostics"><td colspan="2"><details>
			<summary><?php esc_html_e( 'Diagnóstico temporal RUANA (solo administradores)', 'ruana-envios' ); ?></summary>
			<p><?php echo esc_html( 'Ubigeo: ' . ( $context['ubigeo'] ?: 'vacío' ) . ' | Peso: ' . $weight . ' kg | Zona: ' . ( $zone ? $zone->get_zone_name() . ' #' . $zone->get_id() : 'sin resolver' ) ); ?></p>
			<p><strong><?php esc_html_e( 'Fuentes:', 'ruana-envios' ); ?></strong> <?php echo esc_html( 'manuales válidas: ' . count( $sources['manual'] ) . ' | nacionales activas válidas: ' . count( $sources['national'] ) . ' | tabla: ' . ( $national['table'] ?: 'ausente' ) . ' | nacionales total/activas/pendientes: ' . $national['total'] . '/' . $national['active'] . '/' . $national['pending'] ); ?></p>
			<p><strong><?php esc_html_e( 'Métodos registrados:', 'ruana-envios' ); ?></strong> <?php echo esc_html( implode( ', ', $registered ) ?: 'ninguno' ); ?></p>
			<p><strong><?php esc_html_e( 'Antes del filtro:', 'ruana-envios' ); ?></strong> <?php echo esc_html( self::format_rates( self::$before_rates ) ); ?></p>
			<p><strong><?php esc_html_e( 'Después del filtro:', 'ruana-envios' ); ?></strong> <?php echo esc_html( self::format_rates( self::$after_rates ) ); ?></p>
			<p><strong><?php esc_html_e( 'Paquete WooCommerce/CartFlows:', 'ruana-envios' ); ?></strong> <?php echo esc_html( self::format_rates( $rates ) ); ?></p>
			<p><strong><?php esc_html_e( 'Sesión shipping_for_package_0:', 'ruana-envios' ); ?></strong> <?php echo esc_html( self::format_rates( $session_rates ) ); ?></p>
			<p><strong><?php esc_html_e( 'Visibles en el DOM:', 'ruana-envios' ); ?></strong> <span class="ruana-diagnostic-dom">pendiente</span></p>
			<ul><?php foreach ( Ruana_Envios_Tariffs::carriers() as $carrier => $label ) :
				$diagnosis = Ruana_Envios_Rate_Resolver::diagnose( $carrier, $context['ubigeo'], $weight, $context['agency'] );
				$reason = null === $diagnosis['match'] ? $diagnosis['reason'] : ( self::$calculations[ $carrier ] ?? $diagnosis['reason'] . '; calculate_shipping no ejecutado (caché o método no cargado)' );
				?><li><?php echo esc_html( $label . ': ' . $reason ); ?></li><?php endforeach; ?></ul>
		</details></td></tr>
		<?php
	}

	private static function summarize_rates( array $rates ): array {
		$result = array();
		foreach ( $rates as $id => $rate ) {
			if ( $rate instanceof WC_Shipping_Rate ) {
				$result[ (string) $id ] = array( 'method' => $rate->get_method_id(), 'cost' => $rate->get_cost() );
			}
		}
		return $result;
	}

	private static function format_rates( array $rates ): string {
		$parts = array();
		foreach ( $rates as $id => $rate ) {
			$parts[] = $id . ' [' . ( $rate['method'] ?? '' ) . '] S/' . ( $rate['cost'] ?? '' );
		}
		return empty( $parts ) ? 'ninguna' : implode( ', ', $parts );
	}
}
