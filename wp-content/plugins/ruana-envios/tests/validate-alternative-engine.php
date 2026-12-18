<?php

define( 'ABSPATH', __DIR__ );
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }

final class Ruana_Envios_Ubigeo {
	public static function find( string $ubigeo ): ?array { $map = array( '010110' => array( 'department_code' => '01', 'province_code' => '0101' ), '010201' => array( 'department_code' => '01', 'province_code' => '0102' ), '090101' => array( 'department_code' => '09', 'province_code' => '0901' ) ); return isset( $map[ $ubigeo ] ) ? array_merge( array( 'ubigeo' => $ubigeo ), $map[ $ubigeo ] ) : null; }
}
final class Ruana_Envios_Tariffs {
	public static array $manual = array();
	public static function carriers(): array { return array( 'shalom' => 'Shalom', 'olva' => 'Olva', 'serpost' => 'Serpost' ); }
	public static function manual(): array { return self::$manual; }
	public static function covers_destination( string $a, string $b ): bool { return substr( $a, 0, 4 ) === substr( $b, 0, 4 ); }
}
final class Ruana_Envios_National {
	public static array $rows = array();
	public static function commercial(): array { return self::$rows; }
}
final class Ruana_Envios_Coverage {
	public static array $rows = array();
	public static function all(): array { return self::$rows; }
	public static function for_route( string $carrier, string $province ): array { return array_values( array_filter( self::$rows, static fn ( array $row ): bool => $row['carrier'] === $carrier && $row['province_code'] === $province ) ); }
}
final class Ruana_Envios_Alternative_Settings {
	public static function carrier( string $carrier ): array { return array( 'department' => true, 'interdepartment' => false, 'regional_backup' => false, 'national_backup' => false, 'coordination' => true ); }
	public static function relations(): array { return array(); }
	public static function backups(): array { return array(); }
}

require dirname( __DIR__ ) . '/includes/class-ruana-envios-alternative-engine.php';

$base = array( 'id' => 'n1', 'carrier' => 'shalom', 'provincia_codigo' => '0101', 'min_weight' => 0, 'max_weight' => 2, 'price' => 12, 'route_minimum' => 0, 'price_source' => 'test' );
Ruana_Envios_National::$rows = array( $base, array_merge( $base, array( 'id' => 'n2', 'provincia_codigo' => '0102', 'price' => 14 ) ) );

$decision = Ruana_Envios_Alternative_Engine::decide( 'shalom', '010110', 0.555 );
if ( 'coordination' !== $decision['status'] || empty( $decision['reference'] ) || $decision['chargeable'] ) { exit( "ERROR referencia sin cobertura\n" ); }

Ruana_Envios_Coverage::$rows = array( array( 'id' => 'c1', 'carrier' => 'shalom', 'department_code' => '01', 'province_code' => '0101', 'agency_ubigeo' => '010110', 'agency_code' => 'A1', 'agency_name' => 'Agencia verificada', 'coverage_status' => 'confirmed' ) );
$decision = Ruana_Envios_Alternative_Engine::decide( 'shalom', '010110', 2.0, 'A1' );
if ( 'confirmed' !== $decision['status'] || 'national_province' !== $decision['level'] || ! $decision['chargeable'] ) { exit( "ERROR cobertura provincial\n" ); }

Ruana_Envios_Coverage::$rows = array( array( 'id' => 'c2', 'carrier' => 'shalom', 'department_code' => '01', 'province_code' => '0102', 'agency_ubigeo' => '010201', 'agency_code' => 'A2', 'agency_name' => 'Agencia departamental', 'coverage_status' => 'confirmed' ) );
$decision = Ruana_Envios_Alternative_Engine::decide( 'shalom', '010110', 0.555, 'A2' );
if ( 'confirmed' !== $decision['status'] || 'department' !== $decision['level'] ) { exit( "ERROR fallback departamental\n" ); }

Ruana_Envios_Tariffs::$manual = array( array( 'id' => 'm1', 'carrier' => 'shalom', 'ubigeo' => '010110', 'min_weight' => 0, 'max_weight' => 2, 'price' => 10, 'route_minimum' => 0, 'agency_code' => 'M1', 'agency_name' => 'Manual' ) );
Ruana_Envios_Alternative_Engine::reset_cache();
$decision = Ruana_Envios_Alternative_Engine::decide( 'shalom', '010110', 0.555, 'M1' );
if ( 'manual_exact' !== $decision['level'] || 10.0 !== (float) $decision['tariff']['price'] ) { exit( "ERROR prioridad manual\n" ); }

echo "OK: referencia no cobrable, cobertura provincial, fallback departamental, límites y prioridad manual.\n";
