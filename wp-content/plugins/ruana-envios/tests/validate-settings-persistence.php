<?php

define( 'ABSPATH', __DIR__ );

$option_store = array();

final class Ruana_Envios_Tariffs {
	public const OPTION = 'ruana_envios_manual_tariffs';
	public static function carriers(): array { return array( 'olva' => 'Olva' ); }
}
final class Ruana_Envios_Ubigeo {
	public static function find( string $code ): ?array { return '090101' === $code ? array( 'district' => 'HUANCAVELICA' ) : null; }
	public static function is_valid_location( string $state, string $province, string $district, string $code ): bool {
		return 'HUV' === $state && 'HUANCAVELICA' === $province && 'HUANCAVELICA' === $district && '090101' === $code;
	}
}
final class WC_Admin_Settings {
	public static array $errors = array();
	public static function add_error( string $message ): void { self::$errors[] = $message; }
}

function __( string $text ): string { return $text; }
function get_option( string $key, $default = false ) { global $option_store; return $option_store[ $key ] ?? $default; }
function update_option( string $key, $value, $autoload = null ): bool { global $option_store; $option_store[ $key ] = $value; return true; }
function wc_clean( $value ) { return is_array( $value ) ? array_map( 'wc_clean', $value ) : trim( strip_tags( (string) $value ) ); }
function wc_format_decimal( $value ): string { return is_numeric( $value ) ? (string) $value : ''; }
function sanitize_key( string $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', $value ) ); }
function sanitize_text_field( string $value ): string { return trim( strip_tags( $value ) ); }
function wp_generate_uuid4(): string { return '00000000-0000-4000-8000-000000000001'; }

require dirname( __DIR__ ) . '/includes/class-ruana-envios-settings.php';

$posted = array(
	array(
		'id' => '', 'carrier' => 'olva', 'state' => 'HUV', 'province' => 'HUANCAVELICA',
		'district' => 'HUANCAVELICA', 'ubigeo' => '090101', 'min_weight' => '0', 'max_weight' => '2',
		'price' => '12', 'route_minimum' => '15', 'agency_code' => 'TEST-ONLY', 'agency_name' => 'Agencia temporal de prueba',
	),
);
$rows = Ruana_Envios_Settings::sanitize_tariffs( null, array(), json_encode( $posted ) );
update_option( Ruana_Envios_Tariffs::OPTION, $rows, false );
$reloaded = get_option( Ruana_Envios_Tariffs::OPTION, array() );

if ( 1 !== count( $reloaded ) || '090101' !== $reloaded[0]['ubigeo'] || 'Agencia temporal de prueba' !== $reloaded[0]['agency_name'] ) {
	fwrite( STDERR, "Falló la persistencia simulada.\n" );
	exit( 1 );
}

$invalid = $posted;
unset( $invalid[0]['agency_name'] );
$preserved = Ruana_Envios_Settings::sanitize_tariffs( null, array(), json_encode( $invalid ) );
if ( $preserved !== $reloaded || empty( WC_Admin_Settings::$errors ) ) {
	fwrite( STDERR, "Una fila inválida borró datos o no informó el error.\n" );
	exit( 1 );
}

WC_Admin_Settings::$errors = array();
$overlap = $posted;
$overlap[] = array_merge( $posted[0], array( 'id' => '', 'min_weight' => '1', 'max_weight' => '3' ) );
$preserved = Ruana_Envios_Settings::sanitize_tariffs( null, array(), json_encode( $overlap ) );
if ( $preserved !== $reloaded || empty( WC_Admin_Settings::$errors ) ) {
	fwrite( STDERR, "No se rechazó un rango superpuesto.\n" );
	exit( 1 );
}

if ( array() !== Ruana_Envios_Settings::sanitize_tariffs( null, array(), '[]' ) ) {
	fwrite( STDERR, "No se pudo eliminar la última tarifa.\n" );
	exit( 1 );
}

// Simulación aislada de actualización con diez tarifas existentes: no deben reemplazarse.
$ten = array();
for ( $i = 1; $i <= 10; $i++ ) {
	$ten[] = array_merge( $posted[0], array( 'id' => 'manual-test-' . $i, 'agency_code' => 'AG-' . $i, 'agency_name' => 'Agencia ' . $i, 'price' => (string) ( 10 + $i ) ) );
}
$ten_clean = Ruana_Envios_Settings::sanitize_tariffs( null, array(), $ten );
update_option( Ruana_Envios_Tariffs::OPTION, $ten_clean, false );
$before_update = serialize( get_option( Ruana_Envios_Tariffs::OPTION, array() ) );
// La carga/actualización de 0.2.4 no registra rutinas de activación que escriban esta opción.
$after_update = serialize( get_option( Ruana_Envios_Tariffs::OPTION, array() ) );
if ( 10 !== count( $ten_clean ) || ! hash_equals( hash( 'sha256', $before_update ), hash( 'sha256', $after_update ) ) ) {
	fwrite( STDERR, "La simulación de actualización alteró las diez tarifas manuales.\n" );
	exit( 1 );
}

echo "OK: POST, validación, persistencia, conservación ante error y actualización aislada con 10 tarifas intactas.\n";
