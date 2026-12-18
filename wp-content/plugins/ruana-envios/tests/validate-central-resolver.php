<?php

define( 'ABSPATH', __DIR__ );

$manual_rows = array(
	array( 'id' => 'manual', 'carrier' => 'olva', 'ubigeo' => '090101', 'min_weight' => 0, 'max_weight' => 2, 'price' => 18, 'route_minimum' => 0, 'agency_code' => 'OLVA-HVCA', 'agency_name' => 'Agencia Olva Huancavelica' ),
);
$national_rows = array(
	array( 'id' => 'national-1', 'source' => 'national', 'carrier' => 'olva', 'ubigeo' => '090101', 'min_weight' => 0, 'max_weight' => 2, 'price' => 12, 'route_minimum' => 0, 'agency_code' => 'OLVA-HVCA', 'agency_name' => 'Agencia Olva Huancavelica' ),
	array( 'id' => 'national-2', 'source' => 'national', 'carrier' => 'shalom', 'ubigeo' => '090101', 'min_weight' => 0, 'max_weight' => 2, 'price' => 14, 'route_minimum' => 0, 'agency_code' => 'SHA-HVCA', 'agency_name' => 'Agencia Shalom Huancavelica' ),
);

function get_option( string $key, $default = false ) { global $manual_rows; return 'ruana_envios_manual_tariffs' === $key ? $manual_rows : $default; }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
function sanitize_text_field( string $value ): string { return trim( $value ); }
function apply_filters( string $hook, $value ) { return $value; }

final class Ruana_Envios_Ubigeo {
	public static function find( string $ubigeo ): ?array { return 0 === strpos( $ubigeo, '0901' ) ? array( 'ubigeo' => $ubigeo, 'province_code' => '0901' ) : null; }
}
final class Ruana_Envios_National {
	public static function active(): array { global $national_rows; return $national_rows; }
	public static function reset_cache(): void {}
}

require dirname( __DIR__ ) . '/includes/class-ruana-envios-tariffs.php';
require dirname( __DIR__ ) . '/includes/class-ruana-envios-rate-resolver.php';

$manual = Ruana_Envios_Tariffs::match( 'olva', '090102', 1.0, 'OLVA-HVCA' );
if ( null === $manual || 'manual' !== $manual['source'] || 18.0 !== Ruana_Envios_Tariffs::cost( $manual ) ) {
	fwrite( STDERR, "La excepción manual no tuvo prioridad contextual.\n" );
	exit( 1 );
}
$national = Ruana_Envios_Tariffs::match( 'shalom', '090102', 1.0, 'SHA-HVCA' );
if ( null === $national || 'national' !== $national['source'] || 14.0 !== Ruana_Envios_Tariffs::cost( $national ) ) {
	fwrite( STDERR, "No se aplicó el fallback nacional.\n" );
	exit( 1 );
}
if ( null !== Ruana_Envios_Tariffs::match( 'shalom', '090102', 2.5, 'SHA-HVCA' ) ) {
	fwrite( STDERR, "Se aplicó una tarifa fuera de rango.\n" );
	exit( 1 );
}
$diagnosis = Ruana_Envios_Rate_Resolver::diagnose( 'serpost', '090102', 1.0 );
if ( 'sin tarifas activas del transportista' !== $diagnosis['reason'] ) {
	fwrite( STDERR, "El diagnóstico no indicó la exclusión exacta.\n" );
	exit( 1 );
}
if ( 2 !== count( Ruana_Envios_Tariffs::agencies( 1.0 ) ) ) {
	fwrite( STDERR, "No se unificaron agencias manuales y nacionales.\n" );
	exit( 1 );
}

echo "OK: prioridad manual, fallback nacional, agencia, rango y diagnóstico centralizados.\n";
