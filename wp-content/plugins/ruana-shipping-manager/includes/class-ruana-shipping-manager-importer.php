<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Shipping_Manager_Importer {
	/** @var array<string,string> */
	private const COLUMNS = array(
		'carrier'       => 'transportista',
		'department'    => 'departamento',
		'province'      => 'provincia',
		'district'      => 'distrito',
		'min_weight'    => 'peso_min_kg',
		'max_weight'    => 'peso_max_kg',
		'price'         => 'precio_soles',
		'route_minimum' => 'tarifa_minima_ruta',
		'agency_code'   => 'codigo_agencia',
		'agency_name'   => 'agencia_destino',
	);

	/** @return array<int,string> */
	public static function headers(): array {
		return array_values( self::COLUMNS );
	}

	/** @return array<int,array<int,string>> */
	public static function read_file( string $path, string $filename ): array {
		$extension = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( 'xlsx' === $extension ) {
			return Ruana_Shipping_Manager_XLSX::read( $path );
		}
		if ( 'csv' === $extension ) {
			return self::read_csv( $path );
		}
		throw new RuntimeException( 'Formato no admitido. Use un archivo XLSX o CSV.' );
	}

	/** @param array<int,array<int,string>> $sheet_rows
	 *  @return array<int,array<string,mixed>>
	 */
	public static function map_sheet_rows( array $sheet_rows ): array {
		if ( empty( $sheet_rows ) ) {
			throw new RuntimeException( 'El archivo está vacío.' );
		}

		$header_row = array_shift( $sheet_rows );
		$aliases    = self::header_aliases();
		$positions  = array();
		foreach ( $header_row as $position => $header ) {
			$normalized = self::normalize_header( (string) $header );
			if ( '' === $normalized ) {
				continue;
			}
			$field = $aliases[ $normalized ] ?? '';
			if ( '' === $field ) {
				throw new RuntimeException( sprintf( 'Columna desconocida: %s.', (string) $header ) );
			}
			if ( isset( $positions[ $field ] ) ) {
				throw new RuntimeException( sprintf( 'La columna %s está duplicada.', (string) $header ) );
			}
			$positions[ $field ] = (int) $position;
		}

		$missing = array_diff( array_keys( self::COLUMNS ), array_keys( $positions ) );
		if ( ! empty( $missing ) || count( $positions ) !== 10 ) {
			throw new RuntimeException( 'La hoja debe contener exactamente los 10 encabezados de la plantilla.' );
		}

		$rows = array();
		foreach ( $sheet_rows as $offset => $sheet_row ) {
			$mapped = array( '__row' => $offset + 2 );
			$filled = false;
			foreach ( $positions as $field => $position ) {
				$mapped[ $field ] = trim( (string) ( $sheet_row[ $position ] ?? '' ) );
				$filled = $filled || '' !== $mapped[ $field ];
			}
			if ( $filled ) {
				$rows[] = $mapped;
			}
		}

		if ( count( $rows ) > 5000 ) {
			throw new RuntimeException( 'El archivo supera el límite de 5000 tarifas.' );
		}
		return $rows;
	}

	/** @param array<int,array<string,mixed>> $input_rows
	 *  @param array<int,array<string,mixed>> $existing
	 *  @param array<string,mixed> $context
	 *  @return array{rows:array<int,array<string,mixed>>,merged:array<int,array<string,mixed>>,errors:array<int,string>,created:int,updated:int}
	 */
	public static function prepare( array $input_rows, array $existing, array $context ): array {
		$errors       = array();
		$prepared     = array();
		$import_keys  = array();
		$carriers     = is_array( $context['carriers'] ?? null ) ? $context['carriers'] : array();
		$agencies     = is_array( $context['agencies'] ?? null ) ? $context['agencies'] : array();
		$ubigeo_data  = is_array( $context['ubigeo'] ?? null ) ? $context['ubigeo'] : array();
		$existing_by_key = array();

		foreach ( $existing as $row ) {
			if ( is_array( $row ) ) {
				$existing_by_key[ self::row_key( $row ) ] = $row;
			}
		}

		foreach ( $input_rows as $raw ) {
			$row_number = (int) ( $raw['__row'] ?? 0 );
			$required   = array_keys( self::COLUMNS );
			foreach ( $required as $field ) {
				if ( ! isset( $raw[ $field ] ) || '' === trim( (string) $raw[ $field ] ) ) {
					$errors[] = sprintf( 'Fila %1$d: falta %2$s.', $row_number, self::COLUMNS[ $field ] );
					continue 2;
				}
			}

			$carrier = self::resolve_carrier( (string) $raw['carrier'], $carriers );
			if ( '' === $carrier ) {
				$errors[] = sprintf( 'Fila %d: transportista no válido.', $row_number );
				continue;
			}

			$location = self::resolve_location( (string) $raw['department'], (string) $raw['province'], (string) $raw['district'], $ubigeo_data );
			if ( null === $location ) {
				$errors[] = sprintf( 'Fila %d: departamento, provincia o distrito no coincide con el ubigeo oficial.', $row_number );
				continue;
			}

			$minimum = self::decimal( (string) $raw['min_weight'] );
			$maximum = self::decimal( (string) $raw['max_weight'] );
			$price   = self::decimal( (string) $raw['price'] );
			$route   = self::decimal( (string) $raw['route_minimum'] );
			if ( null === $minimum || null === $maximum || null === $price || null === $route || $minimum < 0 || $maximum <= $minimum || $price < 0 || $route < 0 ) {
				$errors[] = sprintf( 'Fila %d: pesos o importes no válidos.', $row_number );
				continue;
			}

			$agency = self::verified_agency( $carrier, (string) $raw['agency_code'], (string) $raw['agency_name'], $location['ubigeo'], $agencies );
			if ( null === $agency ) {
				$errors[] = sprintf( 'Fila %d: la agencia o su cobertura no está verificada.', $row_number );
				continue;
			}

			$row = array(
				'id'            => '',
				'carrier'       => $carrier,
				'state'         => $location['state'],
				'province'      => $location['province'],
				'district'      => $location['district'],
				'ubigeo'        => $location['ubigeo'],
				'min_weight'    => $minimum,
				'max_weight'    => $maximum,
				'price'         => $price,
				'route_minimum' => $route,
				'agency_code'   => (string) $agency['code'],
				'agency_name'   => (string) $agency['name'],
			);
			$key = self::row_key( $row );
			if ( isset( $import_keys[ $key ] ) ) {
				$errors[] = sprintf( 'Fila %1$d: duplica la fila %2$d dentro del archivo.', $row_number, $import_keys[ $key ] );
				continue;
			}
			$import_keys[ $key ] = $row_number;
			if ( isset( $existing_by_key[ $key ] ) ) {
				$row['id'] = (string) ( $existing_by_key[ $key ]['id'] ?? '' );
				$status = 'updated';
			} else {
				$row['id'] = 'rsm-' . substr( hash( 'sha256', $key . '|' . $row_number ), 0, 24 );
				$status = 'created';
			}
			$prepared[] = array( 'row' => $row, 'status' => $status, 'source_row' => $row_number );
		}

		$merged_by_key = $existing_by_key;
		foreach ( $prepared as $item ) {
			$merged_by_key[ self::row_key( $item['row'] ) ] = $item['row'];
		}
		$merged = array_values( $merged_by_key );

		for ( $left = 0, $count = count( $merged ); $left < $count; ++$left ) {
			for ( $right = $left + 1; $right < $count; ++$right ) {
				$a = $merged[ $left ];
				$b = $merged[ $right ];
				$same_route = ( $a['carrier'] ?? '' ) === ( $b['carrier'] ?? '' )
					&& ( $a['agency_code'] ?? '' ) === ( $b['agency_code'] ?? '' )
					&& ( $a['ubigeo'] ?? '' ) === ( $b['ubigeo'] ?? '' );
				$overlap = max( (float) ( $a['min_weight'] ?? 0 ), (float) ( $b['min_weight'] ?? 0 ) ) < min( (float) ( $a['max_weight'] ?? 0 ), (float) ( $b['max_weight'] ?? 0 ) );
				if ( $same_route && $overlap ) {
					$key_a = self::row_key( $a );
					$key_b = self::row_key( $b );
					if ( isset( $import_keys[ $key_a ] ) || isset( $import_keys[ $key_b ] ) ) {
						$source = $import_keys[ $key_a ] ?? $import_keys[ $key_b ];
						$errors[] = sprintf( 'Fila %d: el rango se superpone con otra tarifa del mismo transportista y agencia.', $source );
					}
				}
			}
		}

		$preview = array();
		$created = 0;
		$updated = 0;
		foreach ( $prepared as $item ) {
			$row = $item['row'];
			$preview[] = array(
				'status'        => $item['status'],
				'carrier'       => (string) ( $carriers[ $row['carrier'] ] ?? $row['carrier'] ),
				'department'    => (string) ( self::location_name( $row['ubigeo'], $ubigeo_data )['department'] ?? '' ),
				'province'      => $row['province'],
				'district'      => $row['district'],
				'min_weight'    => $row['min_weight'],
				'max_weight'    => $row['max_weight'],
				'price'         => $row['price'],
				'route_minimum' => $row['route_minimum'],
				'agency_code'   => $row['agency_code'],
				'agency_name'   => $row['agency_name'],
			);
			'created' === $item['status'] ? ++$created : ++$updated;
		}

		return array( 'rows' => $preview, 'merged' => $merged, 'errors' => array_values( array_unique( $errors ) ), 'created' => $created, 'updated' => $updated );
	}

	/** @param array<int,array<string,mixed>> $rows
	 *  @param array<string,string> $carriers
	 *  @param array<string,mixed> $ubigeo_data
	 *  @return array<int,array<int|string,mixed>>
	 */
	public static function export_rows( array $rows, array $carriers, array $ubigeo_data ): array {
		$output = array();
		foreach ( $rows as $row ) {
			$location = self::location_name( (string) ( $row['ubigeo'] ?? '' ), $ubigeo_data );
			$output[] = array(
				(string) ( $carriers[ $row['carrier'] ?? '' ] ?? ( $row['carrier'] ?? '' ) ),
				(string) ( $location['department'] ?? ( $row['state'] ?? '' ) ),
				(string) ( $row['province'] ?? '' ),
				(string) ( $row['district'] ?? '' ),
				(float) ( $row['min_weight'] ?? 0 ),
				(float) ( $row['max_weight'] ?? 0 ),
				(float) ( $row['price'] ?? 0 ),
				(float) ( $row['route_minimum'] ?? 0 ),
				(string) ( $row['agency_code'] ?? '' ),
				(string) ( $row['agency_name'] ?? '' ),
			);
		}
		return $output;
	}

	/** @return array<int,array<int,string>> */
	private static function read_csv( string $path ): array {
		$handle = fopen( $path, 'rb' );
		if ( false === $handle ) {
			throw new RuntimeException( 'No se pudo leer el archivo CSV.' );
		}
		$first_line = (string) fgets( $handle );
		$delimiter  = substr_count( $first_line, ';' ) > substr_count( $first_line, ',' ) ? ';' : ',';
		rewind( $handle );
		$rows = array();
		while ( false !== ( $row = fgetcsv( $handle, 0, $delimiter, '"', '\\' ) ) ) {
			if ( empty( $rows ) && isset( $row[0] ) ) {
				$row[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $row[0] );
			}
			$rows[] = array_map( static fn ( $value ): string => trim( (string) $value ), $row );
			if ( count( $rows ) > 5001 ) {
				fclose( $handle );
				throw new RuntimeException( 'El archivo supera el límite de 5000 tarifas.' );
			}
		}
		fclose( $handle );
		return $rows;
	}

	/** @return array<string,string> */
	private static function header_aliases(): array {
		$aliases = array();
		foreach ( self::COLUMNS as $field => $header ) {
			$aliases[ self::normalize_header( $header ) ] = $field;
		}
		$extra = array(
			'kg-min' => 'min_weight', 'kg-minimo' => 'min_weight', 'kg-max' => 'max_weight', 'kg-maximo' => 'max_weight',
			'precio' => 'price', 'precio-s' => 'price', 'minimo-ruta-s' => 'route_minimum', 'tarifa-minima' => 'route_minimum',
			'agencia-verificada' => 'agency_name', 'nombre-agencia' => 'agency_name',
		);
		return array_merge( $aliases, $extra );
	}

	private static function normalize_header( string $value ): string {
		return trim( preg_replace( '/[^a-z0-9]+/', '-', strtolower( self::without_accents( $value ) ) ), '-' );
	}

	private static function normalize( string $value ): string {
		return strtoupper( trim( preg_replace( '/\s+/', ' ', self::without_accents( $value ) ) ) );
	}

	private static function without_accents( string $value ): string {
		return function_exists( 'remove_accents' ) ? remove_accents( $value ) : strtr( $value, array( 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N', 'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n' ) );
	}

	/** @param array<string,string> $carriers */
	private static function resolve_carrier( string $value, array $carriers ): string {
		$needle = self::normalize( $value );
		foreach ( $carriers as $code => $label ) {
			if ( $needle === self::normalize( (string) $code ) || $needle === self::normalize( (string) $label ) ) {
				return (string) $code;
			}
		}
		return '';
	}

	/** @param array<string,mixed> $data
	 *  @return array{state:string,province:string,district:string,ubigeo:string}|null
	 */
	private static function resolve_location( string $department, string $province, string $district, array $data ): ?array {
		$departments = is_array( $data['departments'] ?? null ) ? $data['departments'] : array();
		$state_map   = is_array( $data['stateMap'] ?? null ) ? $data['stateMap'] : array();
		$department_code = '';
		$department_input = self::normalize( $department );
		if ( isset( $state_map[ strtoupper( trim( $department ) ) ] ) ) {
			$department_code = (string) $state_map[ strtoupper( trim( $department ) ) ];
		} elseif ( isset( $departments[ str_pad( trim( $department ), 2, '0', STR_PAD_LEFT ) ] ) ) {
			$department_code = str_pad( trim( $department ), 2, '0', STR_PAD_LEFT );
		} else {
			foreach ( $departments as $code => $record ) {
				if ( $department_input === self::normalize( (string) ( $record['name'] ?? '' ) ) ) {
					$department_code = (string) $code;
					break;
				}
			}
		}
		if ( '' === $department_code || ! isset( $departments[ $department_code ]['provinces'] ) ) {
			return null;
		}

		$province_record = null;
		foreach ( $departments[ $department_code ]['provinces'] as $record ) {
			if ( self::normalize( (string) ( $record['name'] ?? '' ) ) === self::normalize( $province ) ) {
				$province_record = $record;
				break;
			}
		}
		if ( ! is_array( $province_record ) ) {
			return null;
		}

		$ubigeo = '';
		$district_name = '';
		foreach ( (array) ( $province_record['districts'] ?? array() ) as $code => $name ) {
			if ( self::normalize( (string) $name ) === self::normalize( $district ) ) {
				$ubigeo       = (string) $code;
				$district_name = (string) $name;
				break;
			}
		}
		if ( '' === $ubigeo ) {
			return null;
		}

		$province_name = (string) $province_record['name'];
		$state = '';
		$provided_state = strtoupper( trim( $department ) );
		if ( isset( $state_map[ $provided_state ] ) && (string) $state_map[ $provided_state ] === $department_code ) {
			$state = $provided_state;
		} elseif ( '15' === $department_code ) {
			$state = 'LIMA' === self::normalize( $province_name ) ? 'LMA' : 'LIM';
		} else {
			$state = (string) array_search( $department_code, $state_map, true );
		}
		if ( '' === $state || ( 'LMA' === $state && 'LIMA' !== self::normalize( $province_name ) ) || ( 'LIM' === $state && 'LIMA' === self::normalize( $province_name ) ) ) {
			return null;
		}

		return array( 'state' => $state, 'province' => $province_name, 'district' => $district_name, 'ubigeo' => $ubigeo );
	}

	private static function decimal( string $value ): ?float {
		$value = preg_replace( '/[^0-9,\.\-]/', '', trim( $value ) );
		if ( '' === $value || '-' === $value ) {
			return null;
		}
		$comma = strrpos( $value, ',' );
		$dot   = strrpos( $value, '.' );
		if ( false !== $comma && false !== $dot ) {
			$value = $comma > $dot ? str_replace( array( '.', ',' ), array( '', '.' ), $value ) : str_replace( ',', '', $value );
		} elseif ( false !== $comma ) {
			$value = str_replace( ',', '.', $value );
		}
		return is_numeric( $value ) ? (float) $value : null;
	}

	/** @param array<int,array<string,mixed>> $agencies
	 *  @return array<string,mixed>|null
	 */
	private static function verified_agency( string $carrier, string $code, string $name, string $ubigeo, array $agencies ): ?array {
		foreach ( $agencies as $agency ) {
			if ( ( $agency['carrier'] ?? '' ) !== $carrier || strtolower( trim( (string) ( $agency['code'] ?? '' ) ) ) !== strtolower( trim( $code ) ) || self::normalize( (string) ( $agency['name'] ?? '' ) ) !== self::normalize( $name ) ) {
				continue;
			}
			foreach ( (array) ( $agency['ubigeos'] ?? array() ) as $agency_ubigeo ) {
				if ( preg_match( '/^\d{6}$/', (string) $agency_ubigeo ) && substr( (string) $agency_ubigeo, 0, 4 ) === substr( $ubigeo, 0, 4 ) ) {
					return $agency;
				}
			}
		}
		return null;
	}

	/** @param array<string,mixed> $row */
	private static function row_key( array $row ): string {
		return implode( '|', array(
			(string) ( $row['carrier'] ?? '' ),
			(string) ( $row['ubigeo'] ?? '' ),
			strtolower( trim( (string) ( $row['agency_code'] ?? '' ) ) ),
			number_format( (float) ( $row['min_weight'] ?? 0 ), 6, '.', '' ),
			number_format( (float) ( $row['max_weight'] ?? 0 ), 6, '.', '' ),
		) );
	}

	/** @param array<string,mixed> $data
	 *  @return array{department:string}|array{}
	 */
	private static function location_name( string $ubigeo, array $data ): array {
		$department = $data['departments'][ substr( $ubigeo, 0, 2 ) ] ?? null;
		return is_array( $department ) ? array( 'department' => (string) ( $department['name'] ?? '' ) ) : array();
	}
}
