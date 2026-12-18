<?php

define( 'ABSPATH', __DIR__ );

function __( string $text ): string { return $text; }
function absint( $value ): int { return abs( (int) $value ); }
function sanitize_text_field( string $value ): string { return trim( $value ); }

class WC_Shipping_Rate {
	public function __construct( public string $id, public string $label, public float $cost, public string $method_id ) {}
	public function get_method_id(): string { return $this->method_id; }
}
abstract class WC_Shipping_Method {
	public string $id = '';
	public int $instance_id = 0;
	public string $method_title = '';
	public string $method_description = '';
	public string $title = '';
	public string $tax_status = '';
	public string $enabled = 'yes';
	public array $supports = array();
	public array $instance_form_fields = array();
	protected array $rates = array();
	public function init_settings(): void {}
	public function get_option( string $key, $default = null ) { return $default; }
	public function is_available( $package ): bool { return 'yes' === $this->enabled; }
	public function get_rate_id(): string { return $this->id . ( $this->instance_id ? ':' . $this->instance_id : '' ); }
	public function add_rate( array $args ): void { $this->rates[ $args['id'] ] = new WC_Shipping_Rate( $args['id'], $args['label'], (float) $args['cost'], $this->id ); }
	public function get_rates_for_package( array $package ): array { $this->rates = array(); if ( $this->is_available( $package ) ) { $this->calculate_shipping( $package ); } return $this->rates; }
}
final class Ruana_Envios_Logistics {
	public static function from_shipping_package( array $package ): array { return array( 'missing' => array( 'weight' => array() ), 'total_weight_kg' => 1.2 ); }
}
final class Ruana_Envios_Agencies {
	public static function find( string $carrier, string $ubigeo, string $agency ): ?array { return array( 'code' => $agency ); }
}
final class Ruana_Envios_Diagnostics {
	public static function calculation( string $carrier, string $status ): void {}
}
final class Ruana_Envios_Tariffs {
	public static function checkout_data(): array { return array( 'billing_ruana_agency' => 'TEST' ); }
	public static function destination_ubigeo( array $data ): string { return '090101'; }
	public static function package_context( array $package ): array { return array( 'ubigeo' => '090101', 'agency' => 'TEST' ); }
	public static function match( string $carrier, string $ubigeo, float $weight, string $agency ): array { return array( 'id' => $carrier, 'agency_name' => 'Agencia temporal', 'price' => 15, 'route_minimum' => 0 ); }
	public static function cost( array $tariff ): float { return 15; }
}

require dirname( __DIR__ ) . '/includes/class-ruana-envios-shipping-method.php';

$rates = Ruana_Envios_Shipping_Methods::ensure_rates( array(), array() );
if ( 3 !== count( $rates ) || 15.0 !== array_values( $rates )[0]->cost ) {
	fwrite( STDERR, "No se generaron los tres métodos RUANA.\n" );
	exit( 1 );
}
if ( 3 !== count( Ruana_Envios_Shipping_Methods::ensure_rates( $rates, array() ) ) ) {
	fwrite( STDERR, "Se duplicaron métodos ya existentes.\n" );
	exit( 1 );
}

echo "OK: Shalom, Olva y Serpost generan métodos independientes sin duplicados.\n";
