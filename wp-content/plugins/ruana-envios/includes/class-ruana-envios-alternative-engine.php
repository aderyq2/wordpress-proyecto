<?php

defined( 'ABSPATH' ) || exit;

/** Motor único: separa precio comercial de cobertura confirmada. */
final class Ruana_Envios_Alternative_Engine {
	private static ?array $manual_index = null;
	private static ?array $national_index = null;

	public static function reset_cache(): void { self::$manual_index = null; self::$national_index = null; }
	/** @return array<string,mixed> */
	public static function decide( string $carrier, string $ubigeo, float $weight_kg, string $agency_code = '' ): array {
		$carrier = sanitize_key( $carrier );
		$location = Ruana_Envios_Ubigeo::find( $ubigeo );
		$base = array( 'carrier' => $carrier, 'status' => 'unavailable', 'chargeable' => false, 'level' => '', 'reason' => '', 'tariff' => null, 'reference' => null );
		if ( ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) || null === $location || $weight_kg <= 0 ) {
			$base['reason'] = null === $location ? 'destino_invalido' : 'peso_invalido';
			return $base;
		}

		$manual = self::matching_manual( $carrier, $ubigeo, $weight_kg, $agency_code );
		if ( $manual ) {
			return self::confirmed( $base, $manual, 'manual_exact', 'Tarifa manual exacta con agencia verificada.' );
		}

		$national = self::matching_national( $carrier, (string) $location['province_code'], $weight_kg );
		$coverage = self::coverage_for( $carrier, (string) $location['province_code'], $agency_code );
		if ( $national && $coverage ) {
			return self::confirmed( $base, self::merge( $national, $coverage ), 'national_province', 'Tarifa nacional y cobertura verificadas para la provincia.' );
		}

		$config = Ruana_Envios_Alternative_Settings::carrier( $carrier );
		if ( ! empty( $config['department'] ) ) {
			$alternative = self::department_alternative( $carrier, $location, $weight_kg, $agency_code );
			if ( $alternative ) {
				return self::confirmed( $base, $alternative, 'department', 'Agencia alternativa verificada dentro del departamento.' );
			}
		}
		if ( ! empty( $config['interdepartment'] ) ) {
			$alternative = self::relation_alternative( $carrier, $location, $weight_kg, $agency_code );
			if ( $alternative ) {
				return self::confirmed( $base, $alternative, 'interdepartment', 'Alternativa basada en una relación territorial verificada.' );
			}
		}

		$reference = $national ?: self::reference_backup( $carrier, $location, $weight_kg, $config );
		if ( $reference && ! empty( $config['coordination'] ) ) {
			$base['status'] = 'coordination';
			$base['level'] = $national ? 'national_reference' : 'reference_backup';
			$base['reference'] = self::normalize( $reference, 'national' );
			$base['reason'] = $national ? 'Precio provincial disponible; falta cobertura o agencia verificada.' : 'Precio de referencia disponible; requiere confirmación logística.';
			return $base;
		}
		if ( ! empty( $config['coordination'] ) ) {
			$base['status'] = 'coordination';
			$base['level'] = 'coordination';
			$base['reason'] = 'Destino sin precio y cobertura confirmados; requiere coordinación.';
			return $base;
		}
		$base['reason'] = 'sin_alternativa_configurada';
		return $base;
	}

	/** @return array<string,array<string,mixed>> */
	public static function decisions( string $ubigeo, float $weight_kg ): array {
		$output = array();
		foreach ( array_keys( Ruana_Envios_Tariffs::carriers() ) as $carrier ) {
			$output[ $carrier ] = self::decide( $carrier, $ubigeo, $weight_kg );
		}
		return $output;
	}

	/** @return array<int,array<string,mixed>> */
	private static function matching_rows( array $rows, string $carrier, float $weight ): array {
		return array_values( array_filter( $rows, static function ( array $row ) use ( $carrier, $weight ): bool {
			$min = (float) ( $row['min_weight'] ?? 0 );
			return sanitize_key( (string) ( $row['carrier'] ?? '' ) ) === $carrier && ( 0.0 === $min ? $weight >= 0 : $weight > $min ) && $weight <= (float) ( $row['max_weight'] ?? 0 );
		} ) );
	}

	/** @return array<string,mixed>|null */
	private static function matching_manual( string $carrier, string $ubigeo, float $weight, string $agency ): ?array {
		if ( null === self::$manual_index ) { self::$manual_index = array(); foreach ( Ruana_Envios_Tariffs::manual() as $row ) { self::$manual_index[ sanitize_key( (string) ( $row['carrier'] ?? '' ) ) . '|' . substr( (string) ( $row['ubigeo'] ?? '' ), 0, 4 ) ][] = $row; } }
		$rows = self::matching_rows( self::$manual_index[ $carrier . '|' . substr( $ubigeo, 0, 4 ) ] ?? array(), $carrier, $weight );
		$rows = array_values( array_filter( $rows, static function ( array $row ) use ( $ubigeo, $agency ): bool {
			return Ruana_Envios_Tariffs::covers_destination( (string) ( $row['ubigeo'] ?? '' ), $ubigeo )
				&& '' !== trim( (string) ( $row['agency_code'] ?? '' ) ) && '' !== trim( (string) ( $row['agency_name'] ?? '' ) )
				&& ( '' === $agency || hash_equals( (string) $row['agency_code'], $agency ) );
		} ) );
		return self::lowest( $rows, 'manual' );
	}

	/** @return array<string,mixed>|null */
	private static function matching_national( string $carrier, string $province_code, float $weight ): ?array {
		if ( null === self::$national_index ) { self::$national_index = array(); foreach ( Ruana_Envios_National::commercial() as $row ) { self::$national_index[ sanitize_key( (string) ( $row['carrier'] ?? '' ) ) . '|' . (string) ( $row['provincia_codigo'] ?? '' ) ][] = $row; } }
		$rows = self::matching_rows( self::$national_index[ $carrier . '|' . $province_code ] ?? array(), $carrier, $weight );
		return self::lowest( $rows, 'national' );
	}

	/** @return array<string,mixed>|null */
	private static function coverage_for( string $carrier, string $province_code, string $agency ): ?array {
		foreach ( Ruana_Envios_Coverage::for_route( $carrier, $province_code ) as $row ) {
			if ( '' === $agency || hash_equals( (string) ( $row['agency_code'] ?? '' ), $agency ) ) { return $row; }
		}
		return null;
	}

	/** @param array<string,mixed> $location @return array<string,mixed>|null */
	private static function department_alternative( string $carrier, array $location, float $weight, string $agency ): ?array {
		foreach ( Ruana_Envios_Coverage::all() as $coverage ) {
			if ( ( $coverage['carrier'] ?? '' ) !== $carrier || ( $coverage['department_code'] ?? '' ) !== ( $location['department_code'] ?? '' ) ) { continue; }
			if ( ! in_array( (string) ( $coverage['coverage_status'] ?? 'confirmed' ), array( 'confirmed', 'verified' ), true ) ) { continue; }
			if ( '' !== $agency && ! hash_equals( (string) ( $coverage['agency_code'] ?? '' ), $agency ) ) { continue; }
			$tariff = self::matching_national( $carrier, (string) $coverage['province_code'], $weight );
			if ( $tariff ) { return self::merge( $tariff, $coverage ); }
		}
		return null;
	}

	/** @param array<string,mixed> $location @return array<string,mixed>|null */
	private static function relation_alternative( string $carrier, array $location, float $weight, string $agency ): ?array {
		foreach ( Ruana_Envios_Alternative_Settings::relations() as $relation ) {
			if ( empty( $relation['verified'] ) || ( $relation['carrier'] ?? '' ) !== $carrier || ( $relation['origin_province_code'] ?? '' ) !== ( $location['province_code'] ?? '' ) ) { continue; }
			$coverage = self::coverage_for( $carrier, (string) ( $relation['alternative_province_code'] ?? '' ), $agency );
			$tariff = self::matching_national( $carrier, (string) ( $relation['alternative_province_code'] ?? '' ), $weight );
			if ( $coverage && $tariff ) { return self::merge( $tariff, $coverage ); }
		}
		return null;
	}

	/** @param array<string,mixed> $location @param array<string,bool> $config @return array<string,mixed>|null */
	private static function reference_backup( string $carrier, array $location, float $weight, array $config ): ?array {
		foreach ( Ruana_Envios_Alternative_Settings::backups() as $row ) {
			$scope = sanitize_key( (string) ( $row['scope'] ?? '' ) );
			if ( ( $row['carrier'] ?? '' ) !== $carrier || ( 'regional' === $scope && empty( $config['regional_backup'] ) ) || ( 'national' === $scope && empty( $config['national_backup'] ) ) ) { continue; }
			if ( 'regional' === $scope && ( $row['department_code'] ?? '' ) !== ( $location['department_code'] ?? '' ) ) { continue; }
			$matches = self::matching_rows( array( $row ), $carrier, $weight );
			if ( $matches && (float) ( $row['price'] ?? 0 ) > 0 ) { return $row; }
		}
		return null;
	}

	/** @param array<string,mixed> $base @param array<string,mixed> $tariff @return array<string,mixed> */
	private static function confirmed( array $base, array $tariff, string $level, string $reason ): array {
		$tariff['resolution_level'] = $level;
		$tariff['resolution_reason'] = $reason;
		$base['status'] = 'confirmed'; $base['chargeable'] = true; $base['level'] = $level; $base['reason'] = $reason; $base['tariff'] = $tariff;
		return $base;
	}

	/** @return array<string,mixed> */
	private static function merge( array $tariff, array $coverage ): array {
		$tariff['ubigeo'] = (string) ( $coverage['agency_ubigeo'] ?? '' );
		$tariff['agency_code'] = (string) ( $coverage['agency_code'] ?? '' );
		$tariff['agency_name'] = (string) ( $coverage['agency_name'] ?? '' );
		$tariff['coverage_id'] = (string) ( $coverage['id'] ?? '' );
		return self::normalize( $tariff, 'national' );
	}

	/** @return array<string,mixed>|null */
	private static function lowest( array $rows, string $source ): ?array {
		if ( ! $rows ) { return null; }
		usort( $rows, static fn ( array $a, array $b ): int => max( (float) ( $a['price'] ?? 0 ), (float) ( $a['route_minimum'] ?? 0 ) ) <=> max( (float) ( $b['price'] ?? 0 ), (float) ( $b['route_minimum'] ?? 0 ) ) );
		return self::normalize( $rows[0], $source );
	}

	/** @return array<string,mixed> */
	private static function normalize( array $row, string $source ): array {
		$row['id'] = (string) ( $row['id'] ?? '' ); $row['carrier'] = sanitize_key( (string) ( $row['carrier'] ?? '' ) ); $row['source'] = $source;
		$row['min_weight'] = (float) ( $row['min_weight'] ?? 0 ); $row['max_weight'] = (float) ( $row['max_weight'] ?? 0 ); $row['price'] = (float) ( $row['price'] ?? 0 ); $row['route_minimum'] = (float) ( $row['route_minimum'] ?? 0 );
		return $row;
	}
}
