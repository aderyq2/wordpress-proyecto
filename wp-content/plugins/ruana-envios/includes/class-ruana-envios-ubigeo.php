<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Ubigeo {
	/** @var array<string,mixed>|null */
	private static ?array $data = null;

	/** @var array<string,string> */
	private const WC_STATE_TO_DEPARTMENT = array(
		'AMA' => '01', 'ANC' => '02', 'APU' => '03', 'ARE' => '04', 'AYA' => '05',
		'CAJ' => '06', 'CAL' => '07', 'CUS' => '08', 'HUV' => '09', 'HUC' => '10',
		'ICA' => '11', 'JUN' => '12', 'LAL' => '13', 'LAM' => '14', 'LMA' => '15',
		'LIM' => '15', 'LOR' => '16', 'MDD' => '17', 'MOQ' => '18', 'PAS' => '19',
		'PIU' => '20', 'PUN' => '21', 'SAM' => '22', 'TAC' => '23', 'TUM' => '24',
		'UCA' => '25',
	);

	/** @return array<string,mixed> */
	public static function all(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}

		$path = RUANA_ENVIOS_PATH . 'data/ubigeos.json';
		$json = is_file( $path ) ? file_get_contents( $path ) : false;
		$data = is_string( $json ) ? json_decode( $json, true ) : null;

		self::$data = is_array( $data ) ? $data : array( 'source' => array(), 'departments' => array() );
		return self::$data;
	}

	/** @return array<string,mixed> */
	public static function public_data(): array {
		$data = self::all();
		return array(
			'source'      => $data['source'] ?? array(),
			'departments' => $data['departments'] ?? array(),
			'stateMap'    => self::WC_STATE_TO_DEPARTMENT,
		);
	}

	/** @return array<string,string> */
	public static function province_options( string $state ): array {
		$options = array( '' => __( 'Seleccione una provincia', 'ruana-envios' ) );
		foreach ( self::provinces_for_state( $state ) as $province ) {
			$options[ $province['name'] ] = $province['name'];
		}
		return $options;
	}

	/** @return array<string,string> */
	public static function district_options( string $state, string $province_name ): array {
		$options = array( '' => __( 'Seleccione un distrito', 'ruana-envios' ) );
		foreach ( self::provinces_for_state( $state ) as $province ) {
			if ( self::normalize( $province['name'] ) !== self::normalize( $province_name ) ) {
				continue;
			}
			foreach ( $province['districts'] as $name ) {
				$options[ $name ] = $name;
			}
			break;
		}
		return $options;
	}

	/** @return array<int,array{code:string,name:string,districts:array<string,string>}> */
	private static function provinces_for_state( string $state ): array {
		$department_code = self::WC_STATE_TO_DEPARTMENT[ $state ] ?? '';
		$data            = self::all();
		$provinces       = $data['departments'][ $department_code ]['provinces'] ?? array();
		$result          = array();

		foreach ( $provinces as $code => $province ) {
			$is_lima_province = 'LIMA' === self::normalize( (string) ( $province['name'] ?? '' ) );
			if ( 'LMA' === $state && ! $is_lima_province ) {
				continue;
			}
			if ( 'LIM' === $state && $is_lima_province ) {
				continue;
			}
			$result[] = array(
				'code'      => (string) $code,
				'name'      => (string) ( $province['name'] ?? '' ),
				'districts' => is_array( $province['districts'] ?? null ) ? $province['districts'] : array(),
			);
		}

		return $result;
	}

	/** @return array{ubigeo:string,department_code:string,department:string,province_code:string,province:string,district:string}|null */
	public static function find( string $ubigeo ): ?array {
		if ( ! preg_match( '/^\d{6}$/', $ubigeo ) ) {
			return null;
		}

		$data            = self::all();
		$department_code = substr( $ubigeo, 0, 2 );
		$province_code   = substr( $ubigeo, 0, 4 );
		$department      = $data['departments'][ $department_code ] ?? null;
		$province        = is_array( $department ) ? ( $department['provinces'][ $province_code ] ?? null ) : null;
		$district        = is_array( $province ) ? ( $province['districts'][ $ubigeo ] ?? null ) : null;

		if ( ! is_array( $department ) || ! is_array( $province ) || ! is_string( $district ) ) {
			return null;
		}

		return array(
			'ubigeo'          => $ubigeo,
			'department_code' => $department_code,
			'department'      => (string) $department['name'],
			'province_code'   => $province_code,
			'province'        => (string) $province['name'],
			'district'        => $district,
		);
	}

	public static function is_valid_location( string $state, string $province, string $district, string $ubigeo ): bool {
		$record = self::find( $ubigeo );
		if ( null === $record || ( self::WC_STATE_TO_DEPARTMENT[ $state ] ?? '' ) !== $record['department_code'] ) {
			return false;
		}

		$is_lima_province = 'LIMA' === self::normalize( $record['province'] );
		if ( ( 'LMA' === $state && ! $is_lima_province ) || ( 'LIM' === $state && $is_lima_province ) ) {
			return false;
		}

		return self::normalize( $province ) === self::normalize( $record['province'] )
			&& self::normalize( $district ) === self::normalize( $record['district'] );
	}

	private static function normalize( string $value ): string {
		$value = function_exists( 'remove_accents' ) ? remove_accents( $value ) : $value;
		return strtoupper( trim( $value ) );
	}
}
