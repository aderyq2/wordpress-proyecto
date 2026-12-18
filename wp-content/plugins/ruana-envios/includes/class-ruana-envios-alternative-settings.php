<?php

defined( 'ABSPATH' ) || exit;

/** Configuración independiente por transportista para el motor alternativo. */
final class Ruana_Envios_Alternative_Settings {
	public const OPTION = 'ruana_envios_alternative_settings';
	public const RELATIONS_OPTION = 'ruana_envios_territorial_relations';
	public const BACKUPS_OPTION = 'ruana_envios_reference_backups';

	public static function register(): void {
		foreach ( array( self::OPTION, self::RELATIONS_OPTION, self::BACKUPS_OPTION ) as $option ) {
			add_action( 'update_option_' . $option, array( self::class, 'changed' ), 10, 0 );
			add_action( 'add_option_' . $option, array( self::class, 'changed' ), 10, 0 );
		}
	}

	/** @return array<string,array<string,bool>> */
	public static function all(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$output = array();
		foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) {
			$row = is_array( $stored[ $carrier ] ?? null ) ? $stored[ $carrier ] : array();
			$output[ $carrier ] = array(
				'province' => self::boolean( $row, 'province', true ),
				'department' => self::boolean( $row, 'department', false ),
				'interdepartment' => self::boolean( $row, 'interdepartment', false ),
				'regional_backup' => self::boolean( $row, 'regional_backup', false ),
				'national_backup' => self::boolean( $row, 'national_backup', false ),
				'show_reference' => self::boolean( $row, 'show_reference', true ),
				'coordination' => self::boolean( $row, 'coordination', true ),
				'diagnostics' => self::boolean( $row, 'diagnostics', true ),
			);
		}
		return $output;
	}

	/** @return array<string,bool> */
	public static function carrier( string $carrier ): array {
		$all = self::all();
		return $all[ $carrier ] ?? array();
	}

	/** @return array<int,array<string,mixed>> */
	public static function relations(): array {
		$rows = get_option( self::RELATIONS_OPTION, array() );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	/** @return array<int,array<string,mixed>> */
	public static function backups(): array {
		$rows = get_option( self::BACKUPS_OPTION, array() );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	public static function changed(): void {
		if ( class_exists( 'Ruana_Envios_Rate_Resolver' ) ) {
			Ruana_Envios_Rate_Resolver::reset_cache();
		}
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}

	/** @param array<string,mixed> $row */
	private static function boolean( array $row, string $key, bool $default ): bool {
		return array_key_exists( $key, $row ) ? wc_string_to_bool( $row[ $key ] ) : $default;
	}
}
