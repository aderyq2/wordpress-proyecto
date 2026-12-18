<?php

require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'Ruana_Envios_Alternative_Engine' ) ) { fwrite( STDERR, "Plugin no cargado.\n" ); exit( 1 ); }

$weights = array( 0.100, 0.555, 1, 2, 2.001, 3, 5, 5.001, 8, 10, 10.001, 15 );
$carriers = array( 'shalom', 'olva', 'serpost' );
$districts = array();
foreach ( Ruana_Envios_Ubigeo::all()['departments'] as $department ) {
	foreach ( $department['provinces'] as $province ) {
		foreach ( $province['districts'] as $ubigeo => $name ) { $districts[] = (string) $ubigeo; }
	}
}
if ( 1891 !== count( $districts ) ) { fwrite( STDERR, 'Catálogo UBIGEO inesperado: ' . count( $districts ) . "\n" ); exit( 1 ); }

$commercial_before = array_map( static fn ( array $row ): array => array_intersect_key( $row, array_flip( array( 'id', 'carrier', 'min_weight', 'max_weight', 'price', 'route_minimum' ) ) ), Ruana_Envios_National::commercial() );
$commercial_hash = hash( 'sha256', serialize( $commercial_before ) );
$manual_hash = hash( 'sha256', serialize( get_option( Ruana_Envios_Tariffs::OPTION, array() ) ) );
$coverage_hash = hash( 'sha256', serialize( get_option( Ruana_Envios_Coverage::OPTION, array() ) ) );

$matrix = array(); $totals = array( 'tests' => 0, 'exact' => 0, 'alternative' => 0, 'reference' => 0, 'confirmed' => 0, 'coordination' => 0, 'unavailable' => 0, 'errors' => 0 );
foreach ( $carriers as $carrier ) {
	foreach ( $weights as $weight ) {
		$key = $carrier . '|' . number_format( $weight, 3, '.', '' );
		$matrix[ $key ] = array( 'carrier' => $carrier, 'weight' => number_format( $weight, 3, '.', '' ), 'tests' => 0, 'exact' => 0, 'alternative' => 0, 'reference' => 0, 'confirmed' => 0, 'coordination' => 0, 'unavailable' => 0, 'errors' => 0 );
		foreach ( $districts as $ubigeo ) {
			$decision = Ruana_Envios_Alternative_Engine::decide( $carrier, $ubigeo, $weight );
			$matrix[ $key ]['tests']++; $totals['tests']++;
			$status = (string) ( $decision['status'] ?? 'unavailable' ); $level = (string) ( $decision['level'] ?? '' );
			if ( 'confirmed' === $status ) {
				$matrix[ $key ]['confirmed']++; $totals['confirmed']++;
				if ( in_array( $level, array( 'manual_exact', 'national_province' ), true ) ) { $matrix[ $key ]['exact']++; $totals['exact']++; } else { $matrix[ $key ]['alternative']++; $totals['alternative']++; }
			} elseif ( 'coordination' === $status ) {
				$matrix[ $key ]['coordination']++; $totals['coordination']++;
				if ( is_array( $decision['reference'] ?? null ) ) { $matrix[ $key ]['reference']++; $totals['reference']++; }
			} else { $matrix[ $key ]['unavailable']++; $totals['unavailable']++; }

			$price_row = is_array( $decision['tariff'] ?? null ) ? $decision['tariff'] : ( is_array( $decision['reference'] ?? null ) ? $decision['reference'] : null );
			$error = $price_row && sanitize_key( (string) ( $price_row['carrier'] ?? '' ) ) !== $carrier;
			$error = $error || ( is_array( $decision['reference'] ?? null ) && ! empty( $decision['chargeable'] ) );
			$error = $error || ( 'confirmed' === $status && ( empty( $price_row['agency_code'] ) || empty( $price_row['agency_name'] ) ) );
			if ( $error ) { $matrix[ $key ]['errors']++; $totals['errors']++; }
		}
	}
}

$path = dirname( __DIR__ ) . '/MATRIZ-PRUEBAS-0.2.4.csv';
$file = fopen( $path, 'w' ); fputcsv( $file, array_keys( reset( $matrix ) ) ); foreach ( $matrix as $row ) { fputcsv( $file, $row ); } fputcsv( $file, array( 'TOTAL', '', $totals['tests'], $totals['exact'], $totals['alternative'], $totals['reference'], $totals['confirmed'], $totals['coordination'], $totals['unavailable'], $totals['errors'] ) ); fclose( $file );

$commercial_after = array_map( static fn ( array $row ): array => array_intersect_key( $row, array_flip( array( 'id', 'carrier', 'min_weight', 'max_weight', 'price', 'route_minimum' ) ) ), Ruana_Envios_National::commercial() );
$unchanged = hash_equals( $commercial_hash, hash( 'sha256', serialize( $commercial_after ) ) )
	&& hash_equals( $manual_hash, hash( 'sha256', serialize( get_option( Ruana_Envios_Tariffs::OPTION, array() ) ) ) )
	&& hash_equals( $coverage_hash, hash( 'sha256', serialize( get_option( Ruana_Envios_Coverage::OPTION, array() ) ) ) );
if ( ! $unchanged || $totals['errors'] > 0 || 68076 !== $totals['tests'] ) { fwrite( STDERR, wp_json_encode( array( 'totals' => $totals, 'unchanged' => $unchanged ) ) . "\n" ); exit( 1 ); }

echo wp_json_encode( array( 'districts' => count( $districts ), 'weights' => count( $weights ), 'carriers' => count( $carriers ), 'totals' => $totals, 'data_unchanged' => $unchanged, 'matrix' => $path ), JSON_PRETTY_PRINT ) . "\n";
