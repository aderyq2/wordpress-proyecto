<?php

defined( 'ABSPATH' ) || exit;

abstract class Ruana_Envios_Shipping_Method extends WC_Shipping_Method {
	abstract protected function carrier(): string;
	abstract protected function carrier_label(): string;

	public function __construct( int $instance_id = 0 ) {
		$this->id                 = 'ruana_envios_' . $this->carrier();
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = $this->carrier_label();
		$this->method_description = __( 'Motor logístico RUANA con tarifa manual prioritaria y tarifario nacional.', 'ruana-envios' );
		$this->title              = $this->carrier_label();
		$this->tax_status         = 'none';
		$this->enabled            = 'yes';
		$this->supports           = array( 'shipping-zones', 'instance-settings' );
		$this->init_instance_form_fields();
		$this->init_settings();
		$this->enabled = (string) $this->get_option( 'enabled', 'yes' );
	}

	public function init_instance_form_fields(): void {
		$this->instance_form_fields = array(
			'enabled' => array(
				'title'   => __( 'Activar', 'ruana-envios' ),
				'type'    => 'checkbox',
				'label'   => __( 'Habilitar este transportista', 'ruana-envios' ),
				'default' => 'yes',
			),
		);
	}

	/** @param array<string,mixed> $package */
	public function calculate_shipping( $package = array() ): void {
		$logistics = Ruana_Envios_Logistics::from_shipping_package( is_array( $package ) ? $package : array() );
		if ( ! empty( $logistics['missing']['weight'] ) ) {
			Ruana_Envios_Diagnostics::calculation( $this->carrier(), 'excluido: producto sin peso' );
			return;
		}

		$context = Ruana_Envios_Tariffs::package_context( is_array( $package ) ? $package : array() );
		$ubigeo  = $context['ubigeo'];
		$agency  = $context['agency'];
		if ( '' === $ubigeo ) {
			Ruana_Envios_Diagnostics::calculation( $this->carrier(), 'excluido: ubigeo vacío' );
			return;
		}

		if ( '' !== $agency && null === Ruana_Envios_Agencies::find( $this->carrier(), $ubigeo, $agency ) ) {
			$agency = '';
		}
		$tariff = Ruana_Envios_Tariffs::match( $this->carrier(), $ubigeo, (float) $logistics['total_weight_kg'], $agency );
		if ( null === $tariff ) {
			Ruana_Envios_Diagnostics::calculation( $this->carrier(), 'excluido: sin tarifa para destino, agencia y peso' );
			return;
		}

		$this->add_rate(
			array(
				'id'        => $this->get_rate_id(),
				'label'     => $this->carrier_label() . ' — ' . (string) $tariff['agency_name'],
				'cost'      => Ruana_Envios_Tariffs::cost( $tariff ),
				'taxes'     => false,
				'package'   => $package,
				'meta_data' => array(
					'ruana_envios_tariff_id' => (string) ( $tariff['id'] ?? '' ),
					'ruana_envios_tariff_source' => (string) ( $tariff['source'] ?? 'manual' ),
					'ruana_envios_weight_kg' => (string) $logistics['total_weight_kg'],
					'ruana_envios_resolution_level' => (string) ( $tariff['resolution_level'] ?? '' ),
					'ruana_envios_resolution_reason' => (string) ( $tariff['resolution_reason'] ?? '' ),
				),
			)
		);
		Ruana_Envios_Diagnostics::calculation( $this->carrier(), 'add_rate ejecutado' );
	}
}

final class Ruana_Envios_Shalom_Method extends Ruana_Envios_Shipping_Method {
	protected function carrier(): string { return 'shalom'; }
	protected function carrier_label(): string { return 'Shalom'; }
}

final class Ruana_Envios_Olva_Method extends Ruana_Envios_Shipping_Method {
	protected function carrier(): string { return 'olva'; }
	protected function carrier_label(): string { return 'Olva Courier'; }
}

final class Ruana_Envios_Serpost_Method extends Ruana_Envios_Shipping_Method {
	protected function carrier(): string { return 'serpost'; }
	protected function carrier_label(): string { return 'Serpost'; }
}

final class Ruana_Envios_Shipping_Methods {
	/** @var array<string,class-string<Ruana_Envios_Shipping_Method>> */
	private const METHODS = array(
		'ruana_envios_shalom'  => Ruana_Envios_Shalom_Method::class,
		'ruana_envios_olva'    => Ruana_Envios_Olva_Method::class,
		'ruana_envios_serpost' => Ruana_Envios_Serpost_Method::class,
	);

	public static function register(): void {
		add_filter( 'woocommerce_shipping_methods', array( __CLASS__, 'methods' ) );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'ensure_rates' ), 90, 2 );
	}

	/** @param array<string,mixed> $methods
	 *  @return array<string,mixed>
	 */
	public static function methods( array $methods ): array {
		return array_merge( $methods, self::METHODS );
	}

	/** @param array<string,WC_Shipping_Rate> $rates
	 *  @param array<string,mixed> $package
	 *  @return array<string,WC_Shipping_Rate>
	 */
	public static function ensure_rates( array $rates, array $package ): array {
		$existing = array();
		foreach ( $rates as $rate ) {
			$existing[] = $rate->get_method_id();
		}
		foreach ( self::METHODS as $method_id => $class_name ) {
			if ( in_array( $method_id, $existing, true ) ) {
				continue;
			}
			$method = new $class_name();
			foreach ( $method->get_rates_for_package( $package ) as $rate_id => $rate ) {
				$rates[ $rate_id ] = $rate;
			}
		}
		return $rates;
	}
}
