<?php

define( 'ABSPATH', __DIR__ );

$test_rows = array(
	array(
		'id' => 'test', 'carrier' => 'olva', 'state' => 'HUV', 'province' => 'HUANCAVELICA',
		'district' => 'HUANCAVELICA', 'ubigeo' => '090101', 'min_weight' => 0,
		'max_weight' => 2, 'price' => 12, 'route_minimum' => 15,
		'agency_code' => 'TEST-HVCA', 'agency_name' => 'Agencia de prueba verificada',
	),
	array(
		'id' => 'test-2', 'carrier' => 'olva', 'state' => 'HUV', 'province' => 'HUANCAVELICA',
		'district' => 'HUANCAVELICA', 'ubigeo' => '090101', 'min_weight' => 2,
		'max_weight' => 5, 'price' => 25, 'route_minimum' => 0,
		'agency_code' => 'TEST-HVCA', 'agency_name' => 'Agencia de prueba verificada',
	),
	array(
		'id' => 'test-3', 'carrier' => 'olva', 'state' => 'HUV', 'province' => 'HUANCAVELICA',
		'district' => 'HUANCAVELICA', 'ubigeo' => '090101', 'min_weight' => 5,
		'max_weight' => 10, 'price' => 35, 'route_minimum' => 0,
		'agency_code' => 'TEST-HVCA', 'agency_name' => 'Agencia de prueba verificada',
	),
);

function get_option( string $key, $default = false ) {
	global $test_rows;
	return Ruana_Envios_Tariffs::OPTION === $key ? $test_rows : $default;
}
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
function sanitize_text_field( string $value ): string { return trim( $value ); }
function wc_clean( $value ) { return is_array( $value ) ? array_map( 'wc_clean', $value ) : trim( (string) $value ); }
function wp_unslash( $value ) { return $value; }
function remove_accents( string $value ): string { return $value; }
function wp_strip_all_tags( string $value ): string { return strip_tags( $value ); }
function apply_filters( string $hook, $value ) { return $value; }

final class Ruana_Envios_Ubigeo {
	public static function find( string $ubigeo ): ?array {
		return '090101' === $ubigeo ? array( 'ubigeo' => $ubigeo ) : null;
	}
}

final class Ruana_Envios_National {
	public static function active(): array { return array(); }
	public static function reset_cache(): void {}
}

require dirname( __DIR__ ) . '/includes/class-ruana-envios-tariffs.php';
require dirname( __DIR__ ) . '/includes/class-ruana-envios-rate-resolver.php';

$match = Ruana_Envios_Tariffs::match( 'olva', '090101', 1.1, 'TEST-HVCA' );
if ( null === $match || 15.0 !== Ruana_Envios_Tariffs::cost( $match ) ) {
	fwrite( STDERR, "No se aplicó el mínimo de ruta.\n" );
	exit( 1 );
}
foreach ( array( 1, 2, 2.5, 5, 10 ) as $weight ) {
	if ( null === Ruana_Envios_Tariffs::match( 'olva', '090101', $weight, 'TEST-HVCA' ) ) {
		fwrite( STDERR, "No se encontró tarifa para {$weight} kg.\n" );
		exit( 1 );
	}
}
if ( null !== Ruana_Envios_Tariffs::match( 'olva', '090101', 10.1, 'TEST-HVCA' ) ) {
	fwrite( STDERR, "Se calculó una tarifa fuera del máximo configurado.\n" );
	exit( 1 );
}
if ( null === Ruana_Envios_Tariffs::match( 'olva', '090102', 1.1, 'TEST-HVCA' ) ) {
	fwrite( STDERR, "No se permitió una agencia de otro distrito de la misma provincia.\n" );
	exit( 1 );
}
if ( 1 !== count( Ruana_Envios_Tariffs::agencies( 1.1 ) ) ) {
	fwrite( STDERR, "La agencia configurada no quedó disponible.\n" );
	exit( 1 );
}

$_POST['post_data'] = 'billing_ruana_ubigeo=090101&billing_ruana_agency=TEST-HVCA';
$packages = Ruana_Envios_Tariffs::add_package_context( array( array( 'contents' => array() ) ) );
if ( '090101' !== $packages[0]['ruana_envios_context']['ubigeo'] || 'TEST-HVCA' !== $packages[0]['ruana_envios_context']['agency'] ) {
	fwrite( STDERR, "Ubigeo y agencia no participan en la caché del paquete.\n" );
	exit( 1 );
}

echo "OK: coincidencia exacta, rango de peso, mínimo de ruta y agencia.\n";
