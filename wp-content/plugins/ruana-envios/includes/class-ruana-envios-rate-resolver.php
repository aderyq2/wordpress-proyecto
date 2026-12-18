<?php

defined( 'ABSPATH' ) || exit;

/** Única fuente de resolución de costos para checkout, métodos y validación. */
final class Ruana_Envios_Rate_Resolver {
	private static ?array $sources = null;

	/** @return array<string,array<int,array<string,mixed>>> */
	public static function sources(): array {
		if ( null !== self::$sources ) {
			return self::$sources;
		}
		$manual = array();
		foreach ( Ruana_Envios_Tariffs::manual() as $row ) {
			$row['source'] = 'manual';
			$row = self::normalize( $row );
			if ( self::valid( $row, false ) ) {
				$manual[] = $row;
			}
		}
		$national = array();
		foreach ( Ruana_Envios_National::active() as $row ) {
			$row['source'] = 'national';
			$row = self::normalize( $row );
			if ( self::valid( $row, true ) ) {
				$national[] = $row;
			}
		}
		return self::$sources = array( 'manual' => $manual, 'national' => $national );
	}

	/** @return array<int,array<string,mixed>> */
	public static function all(): array {
		$sources = self::sources();
		return array_merge( $sources['manual'], $sources['national'] );
	}

	/** @return array<string,mixed>|null */
	public static function resolve( string $carrier, string $ubigeo, float $weight_kg, string $agency_code = '' ): ?array {
		if ( ! class_exists( 'Ruana_Envios_Alternative_Engine' ) ) {
			foreach ( array( 'manual', 'national' ) as $source ) {
				$matches = array_values( array_filter( self::sources()[ $source ], static fn ( array $row ): bool => self::matches( $row, $carrier, $ubigeo, $weight_kg, $agency_code ) ) );
				if ( $matches ) { usort( $matches, array( self::class, 'compare' ) ); return $matches[0]; }
			}
			return null;
		}
		$decision = Ruana_Envios_Alternative_Engine::decide( $carrier, $ubigeo, $weight_kg, $agency_code );
		return ! empty( $decision['chargeable'] ) && is_array( $decision['tariff'] ?? null ) ? $decision['tariff'] : null;
	}

	/** @return array<string,mixed> */
	public static function decision( string $carrier, string $ubigeo, float $weight_kg, string $agency_code = '' ): array {
		if ( ! class_exists( 'Ruana_Envios_Alternative_Engine' ) ) { $tariff = self::resolve( $carrier, $ubigeo, $weight_kg, $agency_code ); return array( 'status' => $tariff ? 'confirmed' : 'unavailable', 'chargeable' => (bool) $tariff, 'tariff' => $tariff, 'reason' => $tariff ? 'tarifa_disponible' : 'sin_tarifa' ); }
		return Ruana_Envios_Alternative_Engine::decide( $carrier, $ubigeo, $weight_kg, $agency_code );
	}

	/** @return array<int,array<string,mixed>> */
	public static function agencies( ?float $weight_kg = null ): array {
		$agencies = array();
		foreach ( self::all() as $row ) {
			if ( null !== $weight_kg && ! self::weight_matches( $row, $weight_kg ) ) {
				continue;
			}
			$key = $row['carrier'] . '|' . strtolower( $row['agency_code'] );
			if ( ! isset( $agencies[ $key ] ) ) {
				$agencies[ $key ] = array( 'carrier' => $row['carrier'], 'code' => $row['agency_code'], 'name' => $row['agency_name'], 'ubigeos' => array(), 'sources' => array() );
			}
			$agencies[ $key ]['ubigeos'][] = $row['ubigeo'];
			$agencies[ $key ]['sources'][] = $row['source'];
		}
		foreach ( $agencies as &$agency ) {
			$agency['ubigeos'] = array_values( array_unique( $agency['ubigeos'] ) );
			$agency['sources'] = array_values( array_unique( $agency['sources'] ) );
		}
		unset( $agency );
		return array_values( $agencies );
	}

	/** @return array<int,array{carrier:string,ubigeo:string,min:float,max:float,source:string}> */
	public static function public_ranges(): array {
		$ranges = array();
		foreach ( self::all() as $row ) {
			$ranges[] = array( 'carrier' => $row['carrier'], 'ubigeo' => $row['ubigeo'], 'min' => $row['min_weight'], 'max' => $row['max_weight'], 'source' => $row['source'] );
		}
		foreach ( method_exists( 'Ruana_Envios_National', 'commercial' ) ? Ruana_Envios_National::commercial() : array() as $row ) {
			$ubigeo = str_pad( (string) ( $row['provincia_codigo'] ?? '' ), 4, '0', STR_PAD_LEFT ) . '01';
			$ranges[] = array( 'carrier' => sanitize_key( (string) $row['carrier'] ), 'ubigeo' => $ubigeo, 'min' => (float) $row['min_weight'], 'max' => (float) $row['max_weight'], 'source' => 'national_reference' );
		}
		return $ranges;
	}

	/** @return array<string,mixed> */
	public static function diagnose( string $carrier, string $ubigeo, float $weight_kg, string $agency_code = '' ): array {
		$decision = self::decision( $carrier, $ubigeo, $weight_kg, $agency_code );
		$sources = self::sources();
		$result = array( 'carrier' => $carrier, 'manual' => count( $sources['manual'] ), 'national' => count( $sources['national'] ), 'commercial_national' => method_exists( 'Ruana_Envios_National', 'commercial' ) ? count( Ruana_Envios_National::commercial() ) : count( $sources['national'] ), 'reason' => (string) ( $decision['reason'] ?? '' ), 'match' => $decision['tariff'] ?? null, 'status' => $decision['status'] ?? 'unavailable', 'level' => $decision['level'] ?? '' );
		if ( 'unavailable' !== $result['status'] ) { return $result; }
		if ( null === Ruana_Envios_Ubigeo::find( $ubigeo ) ) {
			$result['reason'] = 'UBIGEO vacío o inválido';
			return $result;
		}
		if ( $weight_kg <= 0 ) {
			$result['reason'] = 'peso total vacío o inválido';
			return $result;
		}
		$carrier_rows = array_values( array_filter( self::all(), static fn ( array $row ): bool => $row['carrier'] === $carrier ) );
		if ( ! $carrier_rows ) {
			$result['reason'] = 'sin tarifas activas del transportista';
			return $result;
		}
		$route_rows = array_values( array_filter( $carrier_rows, static fn ( array $row ): bool => Ruana_Envios_Tariffs::covers_destination( $row['ubigeo'], $ubigeo ) ) );
		if ( ! $route_rows ) {
			$result['reason'] = 'sin cobertura activa para la provincia';
			return $result;
		}
		$weight_rows = array_values( array_filter( $route_rows, static fn ( array $row ): bool => self::weight_matches( $row, $weight_kg ) ) );
		if ( ! $weight_rows ) {
			$result['reason'] = 'peso fuera de los rangos activos';
			return $result;
		}
		if ( '' !== $agency_code && ! array_filter( $weight_rows, static fn ( array $row ): bool => hash_equals( $row['agency_code'], $agency_code ) ) ) {
			$result['reason'] = 'agencia no coincide con una tarifa activa';
			return $result;
		}
		$result['match'] = self::resolve( $carrier, $ubigeo, $weight_kg, $agency_code );
		$result['reason'] = $result['match'] ? 'tarifa disponible (' . $result['match']['source'] . ')' : 'sin coincidencia válida';
		return $result;
	}

	public static function reset_cache(): void {
		self::$sources = null;
		if ( class_exists( 'Ruana_Envios_Alternative_Engine' ) ) { Ruana_Envios_Alternative_Engine::reset_cache(); }
	}

	/** @param array<string,mixed> $row
	 *  @return array<string,mixed>
	 */
	private static function normalize( array $row ): array {
		return array_merge(
			$row,
			array(
				'id'            => sanitize_text_field( (string) ( $row['id'] ?? '' ) ),
				'carrier'       => sanitize_key( (string) ( $row['carrier'] ?? '' ) ),
				'ubigeo'        => preg_replace( '/\D/', '', (string) ( $row['ubigeo'] ?? '' ) ),
				'min_weight'    => (float) ( $row['min_weight'] ?? 0 ),
				'max_weight'    => (float) ( $row['max_weight'] ?? 0 ),
				'price'         => (float) ( $row['price'] ?? 0 ),
				'route_minimum' => (float) ( $row['route_minimum'] ?? 0 ),
				'agency_code'   => sanitize_text_field( (string) ( $row['agency_code'] ?? '' ) ),
				'agency_name'   => sanitize_text_field( (string) ( $row['agency_name'] ?? '' ) ),
				'source'        => 'national' === ( $row['source'] ?? '' ) ? 'national' : 'manual',
			)
		);
	}

	/** @param array<string,mixed> $row */
	private static function valid( array $row, bool $national ): bool {
		return isset( Ruana_Envios_Tariffs::carriers()[ $row['carrier'] ] )
			&& null !== Ruana_Envios_Ubigeo::find( $row['ubigeo'] )
			&& '' !== $row['agency_code']
			&& '' !== $row['agency_name']
			&& $row['min_weight'] >= 0
			&& $row['max_weight'] > $row['min_weight']
			&& ( $national ? $row['price'] > 0 : $row['price'] >= 0 )
			&& $row['route_minimum'] >= 0;
	}

	/** @param array<string,mixed> $row */
	private static function matches( array $row, string $carrier, string $ubigeo, float $weight_kg, string $agency_code ): bool {
		return $row['carrier'] === $carrier
			&& Ruana_Envios_Tariffs::covers_destination( $row['ubigeo'], $ubigeo )
			&& ( '' === $agency_code || hash_equals( $row['agency_code'], $agency_code ) )
			&& self::weight_matches( $row, $weight_kg );
	}

	/** @param array<string,mixed> $row */
	private static function weight_matches( array $row, float $weight_kg ): bool {
		$minimum = (float) $row['min_weight'];
		return ( 0.0 === $minimum ? $weight_kg >= 0 : $weight_kg > $minimum ) && $weight_kg <= (float) $row['max_weight'];
	}

	/** @param array<string,mixed> $a
	 *  @param array<string,mixed> $b
	 */
	private static function compare( array $a, array $b ): int {
		$cost = Ruana_Envios_Tariffs::cost( $a ) <=> Ruana_Envios_Tariffs::cost( $b );
		return 0 !== $cost ? $cost : strcmp( (string) $a['id'], (string) $b['id'] );
	}
}
