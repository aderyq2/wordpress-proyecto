<?php

$path = dirname( __DIR__ ) . '/data/ubigeos.json';
$data = json_decode( (string) file_get_contents( $path ), true );

if ( ! is_array( $data ) || ! is_array( $data['departments'] ?? null ) ) {
	fwrite( STDERR, "Catálogo inválido.\n" );
	exit( 1 );
}

$districts = array();
foreach ( $data['departments'] as $department_code => $department ) {
	if ( ! preg_match( '/^\d{2}$/', (string) $department_code ) ) {
		fwrite( STDERR, "Código de departamento inválido.\n" );
		exit( 1 );
	}
	foreach ( $department['provinces'] as $province_code => $province ) {
		if ( substr( (string) $province_code, 0, 2 ) !== (string) $department_code ) {
			fwrite( STDERR, "Provincia fuera de departamento.\n" );
			exit( 1 );
		}
		foreach ( $province['districts'] as $ubigeo => $name ) {
			if ( ! preg_match( '/^\d{6}$/', (string) $ubigeo ) || substr( (string) $ubigeo, 0, 4 ) !== (string) $province_code || isset( $districts[ $ubigeo ] ) || '' === trim( (string) $name ) ) {
				fwrite( STDERR, "Distrito inválido o duplicado.\n" );
				exit( 1 );
			}
			$districts[ $ubigeo ] = true;
		}
	}
}

if ( 25 !== count( $data['departments'] ) || 1891 !== count( $districts ) ) {
	fwrite( STDERR, sprintf( "Conteo inesperado: %d departamentos, %d distritos.\n", count( $data['departments'] ), count( $districts ) ) );
	exit( 1 );
}

define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
define( 'RUANA_ENVIOS_PATH', dirname( __DIR__ ) . '/' );
function __( string $text ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	return $text;
}
function remove_accents( string $text ): string { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	return $text;
}
require_once dirname( __DIR__ ) . '/includes/class-ruana-envios-ubigeo.php';

$huancavelica = Ruana_Envios_Ubigeo::find( '090101' );
if ( null === $huancavelica || 'HUANCAVELICA' !== $huancavelica['district'] || ! Ruana_Envios_Ubigeo::is_valid_location( 'HUV', 'HUANCAVELICA', 'HUANCAVELICA', '090101' ) ) {
	fwrite( STDERR, "Mapeo de Huancavelica inválido.\n" );
	exit( 1 );
}
if ( ! Ruana_Envios_Ubigeo::is_valid_location( 'LMA', 'LIMA', 'LIMA', '150101' ) || Ruana_Envios_Ubigeo::is_valid_location( 'LIM', 'LIMA', 'LIMA', '150101' ) ) {
	fwrite( STDERR, "Separación Lima Metropolitana/Región Lima inválida.\n" );
	exit( 1 );
}

echo "OK: catálogo y mapeos validados; 25 departamentos y 1891 distritos únicos.\n";
