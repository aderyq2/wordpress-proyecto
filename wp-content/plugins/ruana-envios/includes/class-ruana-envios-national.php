<?php

defined( 'ABSPATH' ) || exit;

/** Repositorio y administración de las tarifas nacionales RUANA. */
final class Ruana_Envios_National {
	public const TABLE = 'ruana_tarifas_nacionales_pendientes';

	private static ?string $table_name = null;
	private static ?bool $ready = null;
	private static ?array $active = null;
	private static ?array $commercial = null;

	public static function register(): void {
		add_action( 'admin_menu', static function (): void {
			add_submenu_page( 'woocommerce', 'Tarifas nacionales RUANA', 'Tarifas nacionales RUANA', 'manage_woocommerce', 'ruana-national', array( self::class, 'page' ) );
		} );
		add_action( 'admin_post_ruana_national_save', array( self::class, 'save' ) );
		add_action( 'admin_post_ruana_national_csv', array( self::class, 'csv' ) );
	}

	/** Admite la tabla histórica sin prefijo y la variante prefijada. No crea tablas. */
	public static function table_name(): string {
		global $wpdb;
		if ( null !== self::$table_name ) {
			return self::$table_name;
		}
		$candidates = array_filter( array_unique( array( (string) apply_filters( 'ruana_envios_national_table', '' ), self::TABLE, $wpdb->prefix . self::TABLE ) ) );
		foreach ( $candidates as $candidate ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $candidate ) ) {
				continue;
			}
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $candidate ) ) );
			if ( $candidate === $found ) {
				return self::$table_name = $candidate;
			}
		}
		return self::$table_name = '';
	}

	public static function is_ready(): bool {
		global $wpdb;
		if ( null !== self::$ready ) {
			return self::$ready;
		}
		$table = self::table_name();
		if ( '' === $table ) {
			return self::$ready = false;
		}
		$columns = $wpdb->get_col( 'SHOW COLUMNS FROM `' . $table . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$required = array( 'id', 'carrier', 'state', 'departamento_codigo', 'departamento', 'provincia_codigo', 'provincia', 'min_weight', 'max_weight', 'price', 'route_minimum', 'ubigeo', 'agency_code', 'agency_name', 'estado' );
		return self::$ready = empty( array_diff( $required, $columns ) );
	}

	/** @return array<int,array<string,mixed>> */
	public static function active(): array {
		global $wpdb;
		if ( null !== self::$active ) {
			return self::$active;
		}
		if ( ! self::is_ready() ) {
			return self::$active = array();
		}
		$table = self::table_name();
		$rows = self::commercial();
		$output = array();
		foreach ( $rows as $row ) {
			$coverages = Ruana_Envios_Coverage::for_route( sanitize_key( (string) $row['carrier'] ), (string) $row['provincia_codigo'] );
			if ( $coverages ) {
				foreach ( $coverages as $coverage ) {
					$expanded = array_merge( $row, array( 'ubigeo' => $coverage['agency_ubigeo'], 'agency_code' => $coverage['agency_code'], 'agency_name' => $coverage['agency_name'] ) );
					if ( self::valid( $expanded ) ) {
						$expanded['id'] = 'national-' . $row['id'] . '-' . $coverage['id'];
						$expanded['source'] = 'national';
						$output[] = $expanded;
					}
				}
				continue;
			}
			// Compatibilidad con filas históricas que ya incluyen agencia verificada.
			if ( 'activo' === ( $row['estado'] ?? '' ) && self::valid( $row ) ) {
				$row['id'] = 'national-' . $row['id'];
				$row['source'] = 'national';
				$output[] = $row;
			}
		}
		return self::$active = $output;
	}

	/** Tarifario comercial completo. Su estado no implica cobertura logística. @return array<int,array<string,mixed>> */
	public static function commercial(): array {
		global $wpdb;
		if ( null !== self::$commercial ) {
			return self::$commercial;
		}
		if ( ! self::is_ready() ) {
			return self::$commercial = array();
		}
		$table = self::table_name();
		$rows = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta = get_option( 'ruana_envios_national_commercial_meta', array() );
		$meta = is_array( $meta ) ? $meta : array();
		$output = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$id = (string) ( $row['id'] ?? '' );
			$extra = is_array( $meta[ $id ] ?? null ) ? $meta[ $id ] : array();
			$row['commercial_status'] = sanitize_key( (string) ( $extra['commercial_status'] ?? 'available' ) );
			$row['start_date'] = sanitize_text_field( (string) ( $extra['start_date'] ?? '' ) );
			$row['end_date'] = sanitize_text_field( (string) ( $extra['end_date'] ?? '' ) );
			$row['updated_at'] = sanitize_text_field( (string) ( $extra['updated_at'] ?? '' ) );
			$row['price_source'] = sanitize_text_field( (string) ( $extra['price_source'] ?? 'tarifario_original' ) );
			if ( self::commercially_valid( $row ) ) {
				$output[] = $row;
			}
		}
		return self::$commercial = $output;
	}

	/** @return array<string,mixed> */
	public static function stats(): array {
		global $wpdb;
		$stats = array( 'ready' => self::is_ready(), 'table' => self::table_name(), 'total' => 0, 'active' => 0, 'pending' => 0, 'valid' => count( self::active() ) );
		if ( ! $stats['ready'] ) {
			return $stats;
		}
		$table = self::table_name();
		$counts = $wpdb->get_results( "SELECT estado,COUNT(*) AS total FROM `{$table}` GROUP BY estado", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		foreach ( is_array( $counts ) ? $counts : array() as $count ) {
			$status = sanitize_key( (string) $count['estado'] );
			$total = absint( $count['total'] );
			$stats['total'] += $total;
			if ( 'activo' === $status ) {
				$stats['active'] = $total;
			} elseif ( 'pendiente' === $status ) {
				$stats['pending'] = $total;
			}
		}
		return $stats;
	}

	public static function reset_cache(): void {
		self::$table_name = null;
		self::$ready = null;
		self::$active = null;
		self::$commercial = null;
	}

	/** @param array<string,mixed> $row */
	private static function commercially_valid( array $row ): bool {
		$today = current_time( 'Y-m-d' );
		return in_array( sanitize_key( (string) ( $row['carrier'] ?? '' ) ), array( 'shalom', 'olva', 'serpost' ), true )
			&& (float) ( $row['price'] ?? 0 ) > 0
			&& (float) ( $row['route_minimum'] ?? -1 ) >= 0
			&& (float) ( $row['min_weight'] ?? -1 ) >= 0
			&& (float) ( $row['max_weight'] ?? 0 ) > (float) ( $row['min_weight'] ?? 0 )
			&& 'unavailable' !== ( $row['commercial_status'] ?? '' )
			&& ( '' === ( $row['start_date'] ?? '' ) || $row['start_date'] <= $today )
			&& ( '' === ( $row['end_date'] ?? '' ) || $row['end_date'] >= $today );
	}

	/** @param array<string,mixed> $row */
	private static function valid( array $row ): bool {
		$location = Ruana_Envios_Ubigeo::find( (string) ( $row['ubigeo'] ?? '' ) );
		return null !== $location
			&& (string) ( $location['province_code'] ?? '' ) === (string) ( $row['provincia_codigo'] ?? '' )
			&& in_array( sanitize_key( (string) ( $row['carrier'] ?? '' ) ), array( 'shalom', 'olva', 'serpost' ), true )
			&& '' !== trim( (string) ( $row['agency_code'] ?? '' ) )
			&& '' !== trim( (string) ( $row['agency_name'] ?? '' ) )
			&& (float) ( $row['price'] ?? 0 ) > 0
			&& (float) ( $row['route_minimum'] ?? -1 ) >= 0
			&& (float) ( $row['min_weight'] ?? -1 ) >= 0
			&& (float) ( $row['max_weight'] ?? 0 ) > (float) ( $row['min_weight'] ?? 0 );
	}

	private static function input( string $key ): string {
		return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	public static function save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso' );
		}
		check_admin_referer( 'ruana_national_save' );
		if ( ! self::is_ready() ) {
			wp_die( 'Tabla no disponible o esquema incompatible.' );
		}
		global $wpdb;
		$table = self::table_name();
		$ids = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['ids'] ?? array() ) ) ) ) );
		if ( ! $ids || count( $ids ) > 50 ) {
			wp_die( 'Seleccione entre 1 y 50 registros.' );
		}
		$mode = self::input( 'mode' );
		$updates = array();
		foreach ( $ids as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id=%d", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( ! $row ) {
				wp_die( 'Registro no encontrado.' );
			}
			$update = array();
			if ( 'price' === $mode ) {
				foreach ( array( 'price', 'route_minimum' ) as $key ) {
					$value = self::input( $key );
					if ( ! preg_match( '/^\d{1,8}(\.\d{1,2})?$/D', $value ) || ( 'price' === $key && (float) $value <= 0 ) ) {
						wp_die( 'Importe inválido.' );
					}
					$update[ $key ] = $value;
				}
				$update['estado'] = 'pendiente';
			}
			if ( 'deactivate' === $mode ) {
				$update['estado'] = 'pendiente';
			} elseif ( 'price' !== $mode ) {
				wp_die( 'Acción inválida.' );
			}
			$updates[ $id ] = $update;
		}
		$wpdb->query( 'START TRANSACTION' );
		foreach ( $updates as $id => $update ) {
			if ( false === $wpdb->update( $table, $update, array( 'id' => $id ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				wp_die( 'Error de escritura.' );
			}
		}
		$wpdb->query( 'COMMIT' );
		self::invalidate_shipping();
		wp_safe_redirect( admin_url( 'admin.php?page=ruana-national&saved=1' ) );
		exit;
	}

	public static function csv(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( 'Sin permiso' );
		}
		check_admin_referer( 'ruana_national_csv' );
		if ( ! self::is_ready() ) {
			wp_die( 'Tabla no disponible.' );
		}
		global $wpdb;
		$table = self::table_name();
		$fields = array( 'id', 'departamento', 'provincia', 'carrier', 'min_weight', 'max_weight', 'price', 'route_minimum' );
		if ( 'export' === self::input( 'operation' ) ) {
			nocache_headers();
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="ruana-tarifas-nacionales.csv"' );
			$file = fopen( 'php://output', 'w' );
			fwrite( $file, "\xEF\xBB\xBF" );
			fputcsv( $file, $fields, ';' );
			foreach ( $wpdb->get_results( 'SELECT ' . implode( ',', $fields ) . " FROM `{$table}` ORDER BY id", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				fputcsv( $file, array_values( $row ), ';' );
			}
			fclose( $file );
			exit;
		}
		if ( 'import' !== self::input( 'operation' ) || empty( $_FILES['tariff_file']['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES['tariff_file']['error'] || (int) $_FILES['tariff_file']['size'] > 2000000 || ! is_uploaded_file( $_FILES['tariff_file']['tmp_name'] ) ) {
			wp_die( 'CSV inválido.' );
		}
		$file = fopen( $_FILES['tariff_file']['tmp_name'], 'r' );
		$header = fgetcsv( $file, 0, ';' );
		if ( ! $header ) {
			wp_die( 'CSV vacío.' );
		}
		$header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] );
		if ( $header !== $fields ) {
			wp_die( 'Use el CSV exportado, separado por punto y coma.' );
		}
		$existing = array();
		foreach ( $wpdb->get_results( 'SELECT ' . implode( ',', $fields ) . " FROM `{$table}`", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$existing[ $row['id'] ] = $row;
		}
		$updates = array();
		$seen = array();
		while ( false !== ( $values = fgetcsv( $file, 0, ';' ) ) ) {
			if ( array( null ) === $values ) {
				continue;
			}
			if ( count( $values ) !== count( $fields ) ) {
				wp_die( 'Fila inválida.' );
			}
			$row = array_combine( $fields, $values );
			$id = $row['id'];
			if ( ! ctype_digit( $id ) || ! isset( $existing[ $id ] ) || isset( $seen[ $id ] ) ) {
				wp_die( 'ID inválido o duplicado.' );
			}
			$seen[ $id ] = true;
			foreach ( array( 'departamento', 'provincia', 'carrier', 'min_weight', 'max_weight' ) as $key ) {
				$changed = in_array( $key, array( 'min_weight', 'max_weight' ), true ) ? ( ! is_numeric( $row[ $key ] ) || (float) $row[ $key ] !== (float) $existing[ $id ][ $key ] ) : $row[ $key ] !== $existing[ $id ][ $key ];
				if ( $changed ) {
					wp_die( 'No modifique la identidad de la ruta.' );
				}
			}
			$update = array();
			foreach ( array( 'price', 'route_minimum' ) as $key ) {
				$value = str_replace( ',', '.', trim( $row[ $key ] ) );
				if ( ! preg_match( '/^\d{1,8}(\.\d{1,2})?$/D', $value ) || ( 'price' === $key && (float) $value <= 0 ) ) {
					wp_die( 'Precio inválido.' );
				}
				$update[ $key ] = $value;
			}
			if ( (float) $update['price'] !== (float) $existing[ $id ]['price'] || (float) $update['route_minimum'] !== (float) $existing[ $id ]['route_minimum'] ) {
				$update['estado'] = 'pendiente';
				$updates[ $id ] = $update;
			}
		}
		fclose( $file );
		$wpdb->query( 'START TRANSACTION' );
		foreach ( $updates as $id => $update ) {
			if ( false === $wpdb->update( $table, $update, array( 'id' => $id ) ) ) {
				$wpdb->query( 'ROLLBACK' );
				wp_die( 'Error de importación.' );
			}
		}
		$wpdb->query( 'COMMIT' );
		self::invalidate_shipping();
		wp_safe_redirect( admin_url( 'admin.php?page=ruana-national&saved=1' ) );
		exit;
	}

	/** Conserva la pantalla existente y añade visibilidad del repositorio utilizado. */
	public static function page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		echo '<div class="wrap"><h1>Tarifas nacionales RUANA</h1>';
		if ( ! self::is_ready() ) {
			echo '<div class="notice notice-error"><p>Tabla nacional ausente o incompatible. No se modificaron las tarifas manuales.</p></div></div>';
			return;
		}
		global $wpdb;
		$table = self::table_name();
		$stats = self::stats();
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success"><p>Cambios guardados.</p></div>';
		}
		if ( isset( $_GET['coverage_saved'] ) ) {
			echo '<div class="notice notice-success"><p>Cobertura verificada guardada. El estado comercial del tarifario no fue modificado.</p></div>';
		} elseif ( isset( $_GET['coverage_deleted'] ) ) {
			echo '<div class="notice notice-success"><p>Cobertura eliminada. La ruta quedó pendiente si no conserva otra agencia.</p></div>';
		}
		echo '<p>Tabla comercial: <code>' . esc_html( $table ) . '</code>. Las filas pueden informar referencias; solo se cobran con cobertura verificada. Las manuales son excepciones prioritarias.</p>';
		$coverages = Ruana_Envios_Coverage::all();
		echo '<p><strong>Total: ' . esc_html( $stats['total'] ) . ' · Activas: ' . esc_html( $stats['active'] ) . ' · Pendientes: ' . esc_html( $stats['pending'] ) . ' · Opciones activas válidas: ' . esc_html( $stats['valid'] ) . ' · Coberturas verificadas: ' . esc_html( count( $coverages ) ) . '</strong></p>';
		self::coverage_panel( $coverages );
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_national_csv">';
		wp_nonce_field( 'ruana_national_csv' );
		echo '<button class="button" name="operation" value="export">Exportar CSV para Excel</button> <input type="file" name="tariff_file" accept=".csv"> <button class="button" name="operation" value="import">Importar precios CSV</button><p>Solo actualiza precios por ID; las modificadas vuelven a pendiente.</p></form>';
		$where = array( '1=1' );
		$args = array();
		echo '<form method="get"><input type="hidden" name="page" value="ruana-national">';
		foreach ( array( 'departamento' => 'Departamento', 'provincia' => 'Provincia', 'carrier' => 'Transportista', 'estado' => 'Estado', 'max_weight' => 'Peso máximo (kg)' ) as $key => $label ) {
			$value = isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) : '';
			echo '<label>' . esc_html( $label ) . ' <select name="' . esc_attr( $key ) . '"><option value="">Todos</option>';
			$options = $wpdb->get_col( "SELECT DISTINCT `{$key}` FROM `{$table}` ORDER BY `{$key}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			foreach ( $options as $option ) {
				echo '<option ' . selected( $value, $option, false ) . ' value="' . esc_attr( $option ) . '">' . esc_html( $option ) . '</option>';
			}
			echo '</select></label> ';
			if ( '' !== $value ) {
				$where[] = "`{$key}`=%s";
				$args[] = $value;
			}
		}
		submit_button( 'Filtrar', 'secondary', '', false );
		echo '</form>';
		$where_sql = implode( ' AND ', $where );
		if ( $args ) {
			$where_sql = $wpdb->prepare( $where_sql, $args );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$current_page = max( 1, min( max( 1, (int) ceil( $total / 50 ) ), absint( $_GET['paged'] ?? 1 ) ) );
		$offset = ( $current_page - 1 ) * 50;
		$rows = $wpdb->get_results( "SELECT * FROM `{$table}` WHERE {$where_sql} ORDER BY departamento,provincia,carrier,min_weight LIMIT 50 OFFSET {$offset}", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_national_save">';
		wp_nonce_field( 'ruana_national_save' );
		echo '<p><select name="mode"><option value="price">Actualizar precios</option><option value="deactivate">Desactivar rangos</option></select> Precio <input name="price" type="number" min="0.01" step="0.01"> Mínimo <input name="route_minimum" type="number" min="0" step="0.01"></p>';
		submit_button( 'Aplicar a seleccionados' );
		echo '<table class="widefat striped"><thead><tr><th><input type="checkbox" id="rn-all"></th><th>Departamento</th><th>Provincia</th><th>Transportista</th><th>kg</th><th>Precio / mínimo</th><th>Estado</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td><input type="checkbox" name="ids[]" value="' . esc_attr( $row['id'] ) . '"></td>';
			foreach ( array( $row['departamento'], $row['provincia'], ucfirst( $row['carrier'] ), $row['min_weight'] . '–' . $row['max_weight'], 'S/ ' . $row['price'] . ' / S/ ' . $row['route_minimum'], $row['estado'] ) as $value ) {
				echo '<td>' . esc_html( $value ) . '</td>';
			}
			echo '<td><button type="button" class="button rn-price" data-row="' . esc_attr( wp_json_encode( $row ) ) . '">Editar precio</button></td></tr>';
		}
		echo '</tbody></table>';
		$geo = Ruana_Envios_Ubigeo::all()['departments'];
		echo '<script type="application/json" id="rn-geo">' . wp_json_encode( $geo, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . '</script><script src="' . esc_url( RUANA_ENVIOS_URL . 'assets/js/national-admin.js?ver=' . RUANA_ENVIOS_VERSION ) . '"></script></form>';
		echo '<p>' . esc_html( "{$total} registros · Página {$current_page}" ) . '</p>';
		echo wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%' ), 'format' => '', 'current' => $current_page, 'total' => max( 1, (int) ceil( $total / 50 ) ) ) ) );
		echo '</div>';
	}

	/** @param array<int,array<string,string>> $coverages */
	private static function coverage_panel( array $coverages ): void {
		global $wpdb;
		$table = self::table_name();
		$routes = $wpdb->get_results( "SELECT DISTINCT carrier,departamento_codigo,departamento,provincia_codigo,provincia FROM `{$table}` ORDER BY departamento,provincia,carrier", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		echo '<hr><h2>Agencias y coberturas verificadas</h2><p>Registre la agencia una sola vez por transportista y provincia. Se aplicará a todos los rangos de peso de esa ruta.</p>';
		echo '<form id="rn-coverage-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_coverage_save">';
		wp_nonce_field( 'ruana_coverage_save' );
		echo '<p><label>Transportista <select name="carrier" id="rn-coverage-carrier" required><option value="">Seleccione</option><option value="shalom">Shalom</option><option value="olva">Olva Courier</option><option value="serpost">Serpost</option></select></label> ';
		echo '<label>Ruta <select name="province_code" id="rn-coverage-route" required><option value="">Seleccione provincia</option>';
		foreach ( $routes as $route ) {
			echo '<option value="' . esc_attr( $route['provincia_codigo'] ) . '" data-carrier="' . esc_attr( $route['carrier'] ) . '" data-department="' . esc_attr( $route['departamento_codigo'] ) . '">' . esc_html( $route['departamento'] . ' — ' . $route['provincia'] ) . '</option>';
		}
		echo '</select></label> <label>Distrito de agencia <select name="agency_ubigeo" id="rn-coverage-ubigeo" required><option value="">Seleccione distrito</option></select></label></p>';
		echo '<p><label>Código de agencia <input name="agency_code" maxlength="100" required></label> <label>Nombre de agencia <input name="agency_name" maxlength="255" required></label> <label>Dirección <input name="address" maxlength="255"></label> <label>Fuente de verificación <input name="verification_source" maxlength="255" required></label> <label><input type="checkbox" name="confirmed" value="yes" required> Confirmo que la agencia y cobertura fueron verificadas.</label> <button class="button button-primary">Guardar cobertura</button></p></form>';
		if ( ! $coverages ) {
			echo '<p><em>No hay coberturas verificadas. Las 1,764 tarifas permanecen pendientes y no se muestran en el checkout.</em></p>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>Transportista</th><th>Ruta</th><th>Agencia</th><th>UBIGEO</th><th></th></tr></thead><tbody>';
		foreach ( $coverages as $coverage ) {
			echo '<tr><td>' . esc_html( ucfirst( $coverage['carrier'] ) ) . '</td><td>' . esc_html( $coverage['department'] . ' — ' . $coverage['province'] ) . '</td><td>' . esc_html( $coverage['agency_name'] . ' (' . $coverage['agency_code'] . ')' ) . '</td><td>' . esc_html( $coverage['agency_ubigeo'] ) . '</td><td><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_coverage_delete"><input type="hidden" name="coverage_id" value="' . esc_attr( $coverage['id'] ) . '">';
			wp_nonce_field( 'ruana_coverage_delete' );
			echo '<button class="button" onclick="return confirm(\'¿Eliminar esta cobertura verificada?\')">Eliminar</button></form></td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function invalidate_shipping(): void {
		self::reset_cache();
		if ( class_exists( 'Ruana_Envios_Rate_Resolver' ) ) {
			Ruana_Envios_Rate_Resolver::reset_cache();
		}
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
	}
}
