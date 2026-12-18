<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Agencies {
	/** @return array<int,array<string,mixed>> */
	public static function all( ?float $weight_kg = null ): array {
		$path = RUANA_ENVIOS_PATH . 'data/agencies.json';
		$json = is_file( $path ) ? file_get_contents( $path ) : false;
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		$rows = is_array( $data['agencies'] ?? null ) ? $data['agencies'] : array();
		foreach ( Ruana_Envios_Coverage::all() as $coverage ) {
			if ( ! in_array( (string) ( $coverage['coverage_status'] ?? 'confirmed' ), array( 'confirmed', 'verified' ), true ) ) {
				continue;
			}
			$rows[] = array(
				'carrier' => (string) ( $coverage['carrier'] ?? '' ), 'code' => (string) ( $coverage['agency_code'] ?? '' ),
				'name' => (string) ( $coverage['agency_name'] ?? '' ), 'ubigeos' => array( (string) ( $coverage['agency_ubigeo'] ?? '' ) ),
				'address' => (string) ( $coverage['address'] ?? '' ), 'coverage_status' => (string) ( $coverage['coverage_status'] ?? 'confirmed' ),
			);
		}
		foreach ( Ruana_Envios_Tariffs::manual() as $tariff ) {
			if ( null !== $weight_kg && ! self::weight_matches( $tariff, $weight_kg ) ) { continue; }
			if ( empty( $tariff['agency_code'] ) || empty( $tariff['agency_name'] ) || empty( $tariff['ubigeo'] ) ) { continue; }
			$rows[] = array( 'carrier' => sanitize_key( (string) $tariff['carrier'] ), 'code' => (string) $tariff['agency_code'], 'name' => (string) $tariff['agency_name'], 'ubigeos' => array( (string) $tariff['ubigeo'] ), 'coverage_status' => 'confirmed' );
		}
		$unique = array();
		foreach ( $rows as $row ) {
			$key = sanitize_key( (string) ( $row['carrier'] ?? '' ) ) . '|' . strtolower( (string) ( $row['code'] ?? '' ) );
			if ( '|' !== $key ) { $unique[ $key ] = isset( $unique[ $key ] ) ? array_merge( $unique[ $key ], $row ) : $row; }
		}
		$rows = array_values( $unique );

		/**
		 * Permite incorporar agencias solo después de verificar su fuente oficial.
		 *
		 * @param array<int,array<string,mixed>> $rows Agencias verificadas.
		 */
		return apply_filters( 'ruana_envios_verified_agencies', $rows );
	}

	/** @param array<string,mixed> $row */
	private static function weight_matches( array $row, float $weight ): bool {
		$min = (float) ( $row['min_weight'] ?? 0 );
		return ( 0.0 === $min ? $weight >= 0 : $weight > $min ) && $weight <= (float) ( $row['max_weight'] ?? 0 );
	}

	/** @return array<string,string> */
	public static function options( string $carrier, string $ubigeo ): array {
		$options = array( '' => __( 'Seleccione una agencia', 'ruana-envios' ) );
		foreach ( self::matching( $carrier, $ubigeo ) as $agency ) {
			$options[ (string) $agency['code'] ] = (string) $agency['name'];
		}
		return $options;
	}

	/** @return array<string,mixed>|null */
	public static function find( string $carrier, string $ubigeo, string $code ): ?array {
		foreach ( self::matching( $carrier, $ubigeo ) as $agency ) {
			if ( hash_equals( (string) $agency['code'], $code ) ) {
				return $agency;
			}
		}
		return null;
	}

	/** @return array<int,array<string,mixed>> */
	private static function matching( string $carrier, string $ubigeo ): array {
		return array_values(
			array_filter(
				self::all(),
				static function ( array $agency ) use ( $carrier, $ubigeo ): bool {
					$ubigeos = is_array( $agency['ubigeos'] ?? null ) ? array_map( 'strval', $agency['ubigeos'] ) : array();
					if ( ( $agency['carrier'] ?? '' ) !== $carrier ) {
						return false;
					}
					foreach ( $ubigeos as $agency_ubigeo ) {
						$config = Ruana_Envios_Alternative_Settings::carrier( $carrier );
						$same_department = ! empty( $config['department'] ) && substr( $agency_ubigeo, 0, 2 ) === substr( $ubigeo, 0, 2 );
						if ( Ruana_Envios_Tariffs::covers_destination( $agency_ubigeo, $ubigeo ) || $same_department ) {
							return true;
						}
					}
					return false;
				}
			)
		);
	}
}
