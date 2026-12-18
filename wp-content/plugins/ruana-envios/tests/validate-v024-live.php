<?php

require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'Ruana_Envios_Alternative_Engine' ) ) {
	fwrite( STDERR, "ERROR: RUANA Envíos v0.2.4 no está cargado.\n" );
	exit( 1 );
}

$ubigeo = '010110';
$weight = 0.555;
$location = Ruana_Envios_Ubigeo::find( $ubigeo );
if ( null === $location ) {
	fwrite( STDERR, "ERROR: UBIGEO prioritario inválido.\n" );
	exit( 1 );
}

$rows = Ruana_Envios_National::commercial();
if ( 1764 !== count( $rows ) ) {
	fwrite( STDERR, 'ERROR: se esperaban 1764 tarifas comerciales y se encontraron ' . count( $rows ) . ".\n" );
	exit( 1 );
}

foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) {
	$decision = Ruana_Envios_Alternative_Engine::decide( $carrier, $ubigeo, $weight );
	if ( 'coordination' !== ( $decision['status'] ?? '' ) || empty( $decision['reference'] ) || ! empty( $decision['chargeable'] ) ) {
		fwrite( STDERR, "ERROR: {$carrier} no devolvió referencia segura para coordinación.\n" );
		exit( 1 );
	}
}

$manual = Ruana_Envios_Tariffs::manual();
if ( 3 !== count( $manual ) ) {
	fwrite( STDERR, 'ERROR: las tarifas manuales locales cambiaron; se esperaban 3 y hay ' . count( $manual ) . ".\n" );
	exit( 1 );
}
foreach ( $manual as $row ) {
	$min = (float) $row['min_weight'];
	$weight_in_range = 0.0 === $min ? min( 0.555, (float) $row['max_weight'] ) : min( $min + 0.001, (float) $row['max_weight'] );
	$decision = Ruana_Envios_Alternative_Engine::decide( (string) $row['carrier'], (string) $row['ubigeo'], $weight_in_range, (string) $row['agency_code'] );
	if ( 'confirmed' !== ( $decision['status'] ?? '' ) || 'manual_exact' !== ( $decision['level'] ?? '' ) ) {
		fwrite( STDERR, 'ERROR: una tarifa manual válida no conservó prioridad.' . "\n" );
		exit( 1 );
	}
}

echo "OK: 1764 tarifas y 3 manuales conservadas; prioridad manual válida; 010110/0.555 kg ofrece coordinación referencial segura para los tres transportistas.\n";
