<?php

defined( 'ABSPATH' ) || exit;

/** Coberturas verificadas reutilizables por todos los rangos de una ruta nacional. */
final class Ruana_Envios_Coverage {
	public const OPTION = 'ruana_envios_national_coverages';

	public static function register(): void {
		add_action( 'admin_post_ruana_coverage_save', array( self::class, 'save' ) );
		add_action( 'admin_post_ruana_coverage_delete', array( self::class, 'delete' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'changed' ), 10, 0 );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'changed' ), 10, 0 );
	}

	/** @return array<int,array<string,string>> */
	public static function all(): array {
		$rows = get_option( self::OPTION, array() );
		return is_array( $rows ) ? array_values( array_filter( $rows, 'is_array' ) ) : array();
	}

	/** @return array<int,array<string,string>> */
	public static function for_route( string $carrier, string $province_code ): array {
		return array_values( array_filter( self::all(), static fn ( array $row ): bool => ( $row['carrier'] ?? '' ) === $carrier && ( $row['province_code'] ?? '' ) === $province_code && in_array( (string) ( $row['coverage_status'] ?? 'confirmed' ), array( 'confirmed', 'verified' ), true ) ) );
	}

	public static function save(): void {
		self::authorize( 'ruana_coverage_save' );
		if ( ! Ruana_Envios_National::is_ready() ) {
			wp_die( 'El tarifario nacional no está disponible.' );
		}
		$carrier = self::input( 'carrier' );
		$province_code = preg_replace( '/\D/', '', self::input( 'province_code' ) );
		$agency_ubigeo = preg_replace( '/\D/', '', self::input( 'agency_ubigeo' ) );
		$agency_code = self::input( 'agency_code' );
		$agency_name = self::input( 'agency_name' );
		$location = Ruana_Envios_Ubigeo::find( $agency_ubigeo );
		if ( ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) ) {
			wp_die( 'Transportista inválido.' );
		}
		if ( null === $location || $location['province_code'] !== $province_code ) {
			wp_die( 'El UBIGEO de la agencia debe pertenecer a la provincia seleccionada.' );
		}
		if ( '' === $agency_code || '' === $agency_name || '' === self::input( 'verification_source' ) || 'yes' !== self::input( 'confirmed' ) ) {
			wp_die( 'Código, nombre, fuente y confirmación de cobertura son obligatorios.' );
		}
		global $wpdb;
		$table = Ruana_Envios_National::table_name();
		$route = $wpdb->get_row( $wpdb->prepare( "SELECT departamento_codigo,departamento,provincia FROM `{$table}` WHERE carrier=%s AND provincia_codigo=%s LIMIT 1", $carrier, $province_code ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $route ) {
			wp_die( 'No existe una ruta nacional para ese transportista y provincia.' );
		}
		$key = $carrier . '-' . $province_code . '-' . substr( hash( 'sha256', strtolower( $agency_code ) ), 0, 16 );
		$coverages = self::all();
		$row = array(
			'id' => $key, 'carrier' => $carrier,
			'department_code' => (string) $route['departamento_codigo'], 'department' => (string) $route['departamento'],
			'province_code' => $province_code, 'province' => (string) $route['provincia'],
			'agency_ubigeo' => $agency_ubigeo, 'agency_code' => $agency_code, 'agency_name' => $agency_name,
			'address' => self::input( 'address' ), 'latitude' => '', 'longitude' => '', 'modalities' => array( 'agency' ),
			'coverage_status' => 'confirmed', 'verification_source' => self::input( 'verification_source' ),
			'verified_at' => current_time( 'Y-m-d' ),
		);
		$replaced = false;
		foreach ( $coverages as $index => $existing ) {
			if ( ( $existing['id'] ?? '' ) === $key ) {
				$coverages[ $index ] = $row;
				$replaced = true;
			}
		}
		if ( ! $replaced ) {
			$coverages[] = $row;
		}
		$previous = self::all();
		if ( ! update_option( self::OPTION, $coverages, false ) && $coverages !== $previous ) {
			wp_die( 'No se pudo guardar la cobertura.' );
		}
		self::changed();
		self::redirect( 'coverage_saved' );
	}

	public static function delete(): void {
		self::authorize( 'ruana_coverage_delete' );
		$id = self::input( 'coverage_id' );
		$all = self::all();
		$removed = null;
		$remaining = array();
		foreach ( $all as $row ) {
			if ( ( $row['id'] ?? '' ) === $id ) {
				$removed = $row;
			} else {
				$remaining[] = $row;
			}
		}
		if ( ! $removed ) {
			wp_die( 'Cobertura no encontrada.' );
		}
		update_option( self::OPTION, $remaining, false );
		self::changed();
		self::redirect( 'coverage_deleted' );
	}

	public static function changed(): void {
		if ( class_exists( 'Ruana_Envios_National' ) ) {
			Ruana_Envios_National::invalidate_shipping();
		}
	}

	private static function authorize( string $nonce ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso.' );
		}
		check_admin_referer( $nonce );
	}

	private static function input( string $key ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	/** @param array<int,array<string,string>> $rows */
	private static function for_route_in( array $rows, string $carrier, string $province ): bool {
		return (bool) array_filter( $rows, static fn ( array $row ): bool => ( $row['carrier'] ?? '' ) === $carrier && ( $row['province_code'] ?? '' ) === $province );
	}

	private static function redirect( string $flag ): void {
		wp_safe_redirect( add_query_arg( $flag, '1', admin_url( 'admin.php?page=ruana-national' ) ) );
		exit;
	}
}
