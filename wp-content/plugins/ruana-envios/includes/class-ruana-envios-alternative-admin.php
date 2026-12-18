<?php

defined( 'ABSPATH' ) || exit;

/** Administración del motor alternativo, coberturas y solicitudes de coordinación. */
final class Ruana_Envios_Alternative_Admin {
	private const REQUEST_POST_TYPE = 'ruana_log_request';
	private const CSV_FIELDS = array( 'transportista', 'departamento', 'provincia', 'distrito', 'ubigeo', 'codigo_agencia', 'nombre_agencia', 'direccion', 'latitud', 'longitud', 'modalidad', 'estado_cobertura', 'fuente_verificacion', 'fecha_verificacion' );

	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		foreach ( array( 'settings', 'coverage_preview', 'coverage_import', 'coverage_export', 'commercial', 'references' ) as $action ) {
			add_action( 'admin_post_ruana_alternative_' . $action, array( self::class, $action ) );
		}
		add_action( 'init', array( self::class, 'register_requests' ) );
		add_action( 'wp_ajax_ruana_coordination_options', array( self::class, 'coordination_options' ) );
		add_action( 'wp_ajax_nopriv_ruana_coordination_options', array( self::class, 'coordination_options' ) );
		add_action( 'wp_ajax_ruana_coordination_request', array( self::class, 'coordination_request' ) );
		add_action( 'wp_ajax_nopriv_ruana_coordination_request', array( self::class, 'coordination_request' ) );
		add_filter( 'manage_' . self::REQUEST_POST_TYPE . '_posts_columns', array( self::class, 'request_columns' ) );
		add_action( 'manage_' . self::REQUEST_POST_TYPE . '_posts_custom_column', array( self::class, 'request_column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . self::REQUEST_POST_TYPE, array( self::class, 'request_meta_box' ) );
	}

	public static function menu(): void {
		add_submenu_page( 'woocommerce', 'Motor de tarifas alternativas', 'Motor de tarifas alternativas', 'manage_woocommerce', 'ruana-alternative-engine', array( self::class, 'page' ) );
	}

	public static function register_requests(): void {
		register_post_type( self::REQUEST_POST_TYPE, array(
			'label' => 'Coordinaciones RUANA', 'public' => false, 'show_ui' => true, 'show_in_menu' => 'woocommerce', 'supports' => array( 'title' ),
			'capabilities' => array( 'edit_post' => 'manage_woocommerce', 'read_post' => 'manage_woocommerce', 'delete_post' => 'manage_woocommerce', 'edit_posts' => 'manage_woocommerce', 'edit_others_posts' => 'manage_woocommerce', 'publish_posts' => 'manage_woocommerce', 'read_private_posts' => 'manage_woocommerce', 'delete_posts' => 'manage_woocommerce' ),
			'map_meta_cap' => false,
		) );
	}

	/** @param array<string,string> $columns @return array<string,string> */
	public static function request_columns( array $columns ): array {
		return array( 'cb' => $columns['cb'] ?? '', 'title' => 'Solicitud', 'ruana_destination' => 'Destino', 'ruana_carrier' => 'Transportista', 'ruana_weight' => 'Peso', 'ruana_reference' => 'Referencia', 'ruana_status' => 'Estado', 'date' => $columns['date'] ?? 'Fecha' );
	}

	public static function request_column( string $column, int $post_id ): void {
		$map = array( 'ruana_destination' => '_ruana_ubigeo', 'ruana_carrier' => '_ruana_carrier', 'ruana_weight' => '_ruana_weight_kg', 'ruana_reference' => '_ruana_reference_price', 'ruana_status' => '_ruana_confirmation_status' );
		if ( isset( $map[ $column ] ) ) { echo esc_html( (string) get_post_meta( $post_id, $map[ $column ], true ) ); }
	}

	public static function request_meta_box(): void {
		add_meta_box( 'ruana-coordination-data', 'Datos logísticos RUANA', static function ( WP_Post $post ): void {
			$labels = array( 'ubigeo' => 'Destino UBIGEO', 'carrier' => 'Transportista', 'weight_kg' => 'Peso real (kg)', 'reference_price' => 'Precio referencial', 'reference_source' => 'Fuente', 'reason' => 'Motivo', 'confirmation_status' => 'Estado' );
			echo '<table class="widefat striped">'; foreach ( $labels as $key => $label ) { echo '<tr><th>' . esc_html( $label ) . '</th><td>' . esc_html( (string) get_post_meta( $post->ID, '_ruana_' . $key, true ) ) . '</td></tr>'; } echo '</table><p>La solicitud no crea pedidos ni cargos. Registre una cobertura verificada para habilitar el envío y pago normales.</p>';
		}, self::REQUEST_POST_TYPE, 'normal', 'high' );
	}

	public static function page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) { return; }
		$config = Ruana_Envios_Alternative_Settings::all();
		echo '<div class="wrap"><h1>Motor de tarifas alternativas</h1>';
		if ( isset( $_GET['saved'] ) ) { echo '<div class="notice notice-success"><p>Configuración guardada e invalidación de tarifas ejecutada.</p></div>'; }
		if ( isset( $_GET['imported'] ) ) { echo '<div class="notice notice-success"><p>Coberturas importadas: ' . esc_html( absint( $_GET['imported'] ) ) . '.</p></div>'; }
		echo '<p>Los precios de referencia nunca se cobran sin una agencia y cobertura confirmadas.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_settings">'; wp_nonce_field( 'ruana_alternative_settings' );
		echo '<table class="widefat striped"><thead><tr><th>Regla</th><th>Shalom</th><th>Olva</th><th>Serpost</th></tr></thead><tbody>';
		$labels = array( 'province' => 'Fallback provincial', 'department' => 'Fallback departamental', 'interdepartment' => 'Fallback interdepartamental verificado', 'regional_backup' => 'Respaldo regional', 'national_backup' => 'Respaldo nacional', 'show_reference' => 'Mostrar precio referencial', 'coordination' => 'Coordinación logística', 'diagnostics' => 'Diagnóstico administrativo' );
		foreach ( $labels as $key => $label ) {
			echo '<tr><th>' . esc_html( $label ) . '</th>';
			foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) { echo '<td><input type="checkbox" name="engine[' . esc_attr( $carrier ) . '][' . esc_attr( $key ) . ']" value="yes" ' . checked( ! empty( $config[ $carrier ][ $key ] ), true, false ) . '></td>'; }
			echo '</tr>';
		}
		echo '</tbody></table>'; submit_button( 'Guardar configuración' ); echo '</form>';
		self::coverage_panel(); self::reference_panel(); self::commercial_panel();
		echo '</div>';
	}

	private static function coverage_panel(): void {
		$token = isset( $_GET['preview'] ) ? sanitize_key( (string) $_GET['preview'] ) : '';
		echo '<hr><h2>Agencias y coberturas</h2><p>Registros confirmados: <strong>' . esc_html( count( Ruana_Envios_Coverage::all() ) ) . '</strong></p>';
		echo '<form style="display:inline-block" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_coverage_export">'; wp_nonce_field( 'ruana_alternative_coverage_export' ); echo '<button class="button">Exportar CSV</button></form> ';
		echo '<form style="display:inline-block" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_coverage_preview">'; wp_nonce_field( 'ruana_alternative_coverage_preview' ); echo '<input type="file" name="coverage_file" accept=".csv" required> <button class="button">Vista previa CSV</button></form>';
		if ( '' === $token ) { return; }
		$data = get_transient( 'ruana_coverage_preview_' . get_current_user_id() . '_' . $token );
		if ( ! is_array( $data ) ) { echo '<div class="notice notice-error"><p>La vista previa expiró.</p></div>'; return; }
		echo '<h3>Vista previa</h3><p>Válidos: ' . esc_html( count( $data['valid'] ) ) . ' · Rechazados: ' . esc_html( count( $data['errors'] ) ) . '</p>';
		if ( $data['errors'] ) { echo '<ul>'; foreach ( array_slice( $data['errors'], 0, 30 ) as $error ) { echo '<li>' . esc_html( $error ) . '</li>'; } echo '</ul>'; }
		if ( $data['valid'] ) { echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_coverage_import"><input type="hidden" name="preview" value="' . esc_attr( $token ) . '">'; wp_nonce_field( 'ruana_alternative_coverage_import' ); submit_button( 'Confirmar importación', 'primary', 'submit', false ); echo '</form>'; }
	}

	private static function reference_panel(): void {
		echo '<hr><h2>Relaciones y respaldos verificados</h2><p>Formato JSON. Las relaciones requieren <code>verified:true</code>; los respaldos son solo referencia hasta asociar cobertura.</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_references">'; wp_nonce_field( 'ruana_alternative_references' );
		echo '<p><label>Relaciones territoriales<br><textarea name="relations" rows="5" class="large-text code">' . esc_textarea( wp_json_encode( Ruana_Envios_Alternative_Settings::relations(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</textarea></label></p>';
		echo '<p><label>Tarifas de respaldo<br><textarea name="backups" rows="5" class="large-text code">' . esc_textarea( wp_json_encode( Ruana_Envios_Alternative_Settings::backups(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ) . '</textarea></label></p>'; submit_button( 'Guardar relaciones y respaldos' ); echo '</form>';
	}

	private static function commercial_panel(): void {
		echo '<hr><h2>Vigencia comercial</h2><p>Asigna metadatos sin alterar precios ni filas del tarifario.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="ruana_alternative_commercial">'; wp_nonce_field( 'ruana_alternative_commercial' );
		echo '<p><label>IDs nacionales (coma) <input name="ids" required></label> <label>Inicio <input type="date" name="start_date"></label> <label>Vencimiento <input type="date" name="end_date"></label> <label>Estado <select name="commercial_status"><option value="available">Disponible</option><option value="unavailable">No disponible</option></select></label> <label>Fuente <input name="price_source" maxlength="100" required value="tarifario_original"></label></p>'; submit_button( 'Guardar vigencia' ); echo '</form>';
	}

	public static function settings(): void {
		self::authorize( 'ruana_alternative_settings' ); $posted = is_array( $_POST['engine'] ?? null ) ? wp_unslash( $_POST['engine'] ) : array(); $clean = array();
		foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) { foreach ( array_keys( Ruana_Envios_Alternative_Settings::all()[ $carrier ] ) as $key ) { $clean[ $carrier ][ $key ] = isset( $posted[ $carrier ][ $key ] ); } }
		update_option( Ruana_Envios_Alternative_Settings::OPTION, $clean, false ); self::redirect();
	}

	public static function references(): void {
		self::authorize( 'ruana_alternative_references' );
		$relations = array_map( array( self::class, 'sanitize_relation' ), self::json_rows( 'relations' ) );
		$backups = array_map( array( self::class, 'sanitize_backup' ), self::json_rows( 'backups' ) );
		update_option( Ruana_Envios_Alternative_Settings::RELATIONS_OPTION, $relations, false ); update_option( Ruana_Envios_Alternative_Settings::BACKUPS_OPTION, $backups, false ); self::redirect();
	}

	public static function commercial(): void {
		self::authorize( 'ruana_alternative_commercial' ); $ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', self::input( 'ids' ) ) ) ) ) ); if ( ! $ids || count( $ids ) > 200 ) { wp_die( 'IDs inválidos (máximo 200).' ); }
		$start = self::date( self::input( 'start_date' ) ); $end = self::date( self::input( 'end_date' ) ); if ( $start && $end && $end < $start ) { wp_die( 'La fecha de vencimiento no puede ser anterior al inicio.' ); }
		$status = self::input( 'commercial_status' ); if ( ! in_array( $status, array( 'available', 'unavailable' ), true ) ) { wp_die( 'Estado comercial inválido.' ); }
		$source = self::input( 'price_source' ); if ( '' === $source ) { wp_die( 'La fuente del precio es obligatoria.' ); }
		if ( ! Ruana_Envios_National::is_ready() ) { wp_die( 'Tarifario nacional no disponible.' ); }
		global $wpdb; $table = Ruana_Envios_National::table_name();
		foreach ( $ids as $id ) { if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` WHERE id=%d", $id ) ) !== 1 ) { wp_die( 'Uno o más IDs nacionales no existen.' ); } } // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$meta = get_option( 'ruana_envios_national_commercial_meta', array() ); $meta = is_array( $meta ) ? $meta : array();
		foreach ( $ids as $id ) { $meta[ (string) $id ] = array( 'start_date' => $start, 'end_date' => $end, 'commercial_status' => $status, 'updated_at' => current_time( 'mysql' ), 'price_source' => $source ); }
		update_option( 'ruana_envios_national_commercial_meta', $meta, false ); Ruana_Envios_National::invalidate_shipping(); self::redirect();
	}

	public static function coverage_preview(): void {
		self::authorize( 'ruana_alternative_coverage_preview' );
		if ( empty( $_FILES['coverage_file']['tmp_name'] ) || UPLOAD_ERR_OK !== (int) $_FILES['coverage_file']['error'] || (int) $_FILES['coverage_file']['size'] > 3000000 || ! is_uploaded_file( $_FILES['coverage_file']['tmp_name'] ) ) { wp_die( 'Archivo CSV inválido.' ); }
		$file = fopen( $_FILES['coverage_file']['tmp_name'], 'r' ); $first = fgets( $file ); rewind( $file ); $delimiter = substr_count( (string) $first, ';' ) >= substr_count( (string) $first, ',' ) ? ';' : ','; $header = fgetcsv( $file, 0, $delimiter );
		if ( ! $header ) { wp_die( 'CSV vacío.' ); } $header[0] = preg_replace( '/^\xEF\xBB\xBF/', '', $header[0] ); if ( $header !== self::CSV_FIELDS ) { wp_die( 'Encabezados CSV incompatibles.' ); }
		$valid = array(); $errors = array(); $seen = array(); $line = 1;
		while ( false !== ( $values = fgetcsv( $file, 0, $delimiter ) ) ) { $line++; if ( array( null ) === $values ) { continue; } if ( count( $values ) !== count( self::CSV_FIELDS ) ) { $errors[] = "Fila {$line}: cantidad de columnas inválida."; continue; } $row = array_combine( self::CSV_FIELDS, $values ); $result = self::validate_coverage( $row, $seen ); if ( is_string( $result ) ) { $errors[] = "Fila {$line}: {$result}"; } else { $valid[] = $result; $seen[ $result['carrier'] . '|' . strtolower( $result['agency_code'] ) ] = true; } }
		fclose( $file ); $token = wp_generate_password( 12, false, false ); set_transient( 'ruana_coverage_preview_' . get_current_user_id() . '_' . $token, array( 'valid' => $valid, 'errors' => $errors ), 30 * MINUTE_IN_SECONDS ); self::redirect( array( 'preview' => $token ) );
	}

	public static function coverage_import(): void {
		self::authorize( 'ruana_alternative_coverage_import' ); $token = sanitize_key( self::input( 'preview' ) ); $key = 'ruana_coverage_preview_' . get_current_user_id() . '_' . $token; $data = get_transient( $key ); if ( ! is_array( $data ) || empty( $data['valid'] ) ) { wp_die( 'Vista previa ausente o vencida.' ); }
		$all = Ruana_Envios_Coverage::all(); $by_key = array(); foreach ( $all as $index => $row ) { $by_key[ ( $row['carrier'] ?? '' ) . '|' . strtolower( (string) ( $row['agency_code'] ?? '' ) ) ] = $index; }
		foreach ( $data['valid'] as $row ) { $identity = $row['carrier'] . '|' . strtolower( $row['agency_code'] ); $row['id'] = $row['carrier'] . '-' . $row['province_code'] . '-' . substr( hash( 'sha256', strtolower( $row['agency_code'] ) ), 0, 16 ); if ( isset( $by_key[ $identity ] ) ) { $all[ $by_key[ $identity ] ] = $row; } else { $by_key[ $identity ] = count( $all ); $all[] = $row; } }
		update_option( Ruana_Envios_Coverage::OPTION, array_values( $all ), false ); delete_transient( $key ); Ruana_Envios_Coverage::changed(); self::redirect( array( 'imported' => count( $data['valid'] ) ) );
	}

	public static function coverage_export(): void {
		self::authorize( 'ruana_alternative_coverage_export' ); nocache_headers(); header( 'Content-Type: text/csv; charset=UTF-8' ); header( 'Content-Disposition: attachment; filename="ruana-coberturas.csv"' ); $file = fopen( 'php://output', 'w' ); fwrite( $file, "\xEF\xBB\xBF" ); fputcsv( $file, self::CSV_FIELDS, ';' );
		foreach ( Ruana_Envios_Coverage::all() as $row ) { fputcsv( $file, array( $row['carrier'] ?? '', $row['department'] ?? '', $row['province'] ?? '', $row['district'] ?? '', $row['agency_ubigeo'] ?? '', $row['agency_code'] ?? '', $row['agency_name'] ?? '', $row['address'] ?? '', $row['latitude'] ?? '', $row['longitude'] ?? '', implode( '|', (array) ( $row['modalities'] ?? array( 'agency' ) ) ), $row['coverage_status'] ?? '', $row['verification_source'] ?? '', $row['verified_at'] ?? '' ), ';' ); } fclose( $file ); exit;
	}

	public static function coordination_options(): void {
		check_ajax_referer( 'ruana_coordination', 'nonce' ); self::load_cart(); $ubigeo = preg_replace( '/\D/', '', self::input( 'ubigeo' ) ); $logistics = Ruana_Envios_Logistics::from_cart(); if ( ! empty( $logistics['missing']['weight'] ) || (float) $logistics['total_weight_kg'] <= 0 ) { wp_send_json_error( array( 'message' => 'No se puede solicitar coordinación porque falta el peso real de uno o más productos.' ), 422 ); }
		$decisions = Ruana_Envios_Alternative_Engine::decisions( $ubigeo, (float) $logistics['total_weight_kg'] ); $public = array(); foreach ( $decisions as $carrier => $decision ) { if ( 'coordination' !== ( $decision['status'] ?? '' ) ) { continue; } $reference = is_array( $decision['reference'] ?? null ) ? $decision['reference'] : array(); $public[] = array( 'carrier' => $carrier, 'label' => Ruana_Envios_Tariffs::carriers()[ $carrier ], 'weight' => (float) $logistics['total_weight_kg'], 'reference' => isset( $reference['price'] ) ? Ruana_Envios_Tariffs::cost( $reference ) : null, 'source' => (string) ( $reference['price_source'] ?? $reference['source'] ?? '' ), 'reason' => (string) $decision['reason'] ); }
		wp_send_json_success( array( 'options' => $public ) );
	}

	public static function coordination_request(): void {
		check_ajax_referer( 'ruana_coordination', 'nonce' ); self::load_cart(); $carrier = sanitize_key( self::input( 'carrier' ) ); $ubigeo = preg_replace( '/\D/', '', self::input( 'ubigeo' ) ); $logistics = Ruana_Envios_Logistics::from_cart(); if ( ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) || ! empty( $logistics['missing']['weight'] ) || (float) $logistics['total_weight_kg'] <= 0 ) { wp_send_json_error( array( 'message' => 'Solicitud logística inválida.' ), 422 ); }
		$decision = Ruana_Envios_Alternative_Engine::decide( $carrier, $ubigeo, (float) $logistics['total_weight_kg'] ); if ( 'coordination' !== ( $decision['status'] ?? '' ) ) { wp_send_json_error( array( 'message' => 'La opción ya no requiere coordinación.' ), 409 ); } $reference = is_array( $decision['reference'] ?? null ) ? $decision['reference'] : array();
		$session_id = WC()->session ? (string) WC()->session->get_customer_id() : '';
		$cart_hash = WC()->cart ? (string) WC()->cart->get_cart_hash() : '';
		$request_key = hash( 'sha256', implode( '|', array( $session_id, $cart_hash, $carrier, $ubigeo, (string) $logistics['total_weight_kg'] ) ) );
		$existing = get_posts( array( 'post_type' => self::REQUEST_POST_TYPE, 'post_status' => 'private', 'posts_per_page' => 1, 'fields' => 'ids', 'meta_key' => '_ruana_request_key', 'meta_value' => $request_key, 'date_query' => array( array( 'after' => '30 minutes ago' ) ), 'no_found_rows' => true ) );
		if ( $existing ) { wp_send_json_success( array( 'message' => 'La solicitud ya estaba registrada. RUANA confirmará cobertura y precio antes de habilitar el pago del envío.', 'request' => (int) $existing[0], 'duplicate' => true ) ); }
		$post_id = wp_insert_post( array( 'post_type' => self::REQUEST_POST_TYPE, 'post_status' => 'private', 'post_title' => sprintf( 'Coordinación %s %s', strtoupper( $carrier ), current_time( 'Y-m-d H:i' ) ) ), true ); if ( is_wp_error( $post_id ) ) { wp_send_json_error( array( 'message' => 'No se pudo registrar la solicitud.' ), 500 ); }
		foreach ( array( 'request_key' => $request_key, 'ubigeo' => $ubigeo, 'carrier' => $carrier, 'weight_kg' => (string) $logistics['total_weight_kg'], 'reference_price' => isset( $reference['price'] ) ? (string) Ruana_Envios_Tariffs::cost( $reference ) : '', 'reference_source' => (string) ( $reference['price_source'] ?? $reference['source'] ?? '' ), 'reason' => (string) $decision['reason'], 'confirmation_status' => 'pending' ) as $key => $value ) { update_post_meta( $post_id, '_ruana_' . $key, $value ); }
		wp_send_json_success( array( 'message' => 'Solicitud de coordinación registrada. RUANA confirmará cobertura y precio antes de habilitar el pago del envío.', 'request' => (int) $post_id ) );
	}

	/** @param array<string,string> $row @param array<string,bool> $seen @return array<string,mixed>|string */
	private static function validate_coverage( array $row, array $seen ) {
		$carrier = sanitize_key( $row['transportista'] ); $ubigeo = preg_replace( '/\D/', '', $row['ubigeo'] ); $location = Ruana_Envios_Ubigeo::find( $ubigeo ); $code = sanitize_text_field( $row['codigo_agencia'] );
		if ( ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) ) { return 'transportista inválido'; } if ( null === $location ) { return 'UBIGEO inválido'; } if ( '' === $code || '' === trim( $row['nombre_agencia'] ) ) { return 'código y nombre de agencia obligatorios'; } if ( isset( $seen[ $carrier . '|' . strtolower( $code ) ] ) ) { return 'agencia duplicada en el archivo'; }
		if ( self::normalized( $row['departamento'] ) !== self::normalized( $location['department'] ) || self::normalized( $row['provincia'] ) !== self::normalized( $location['province'] ) || self::normalized( $row['distrito'] ) !== self::normalized( $location['district'] ) ) { return 'ubicación no coincide con UBIGEO'; }
		$status = sanitize_key( $row['estado_cobertura'] ); if ( ! in_array( $status, array( 'confirmed', 'verified', 'pending', 'inactive' ), true ) ) { return 'estado de cobertura inválido'; } $date = self::date( $row['fecha_verificacion'] ); if ( in_array( $status, array( 'confirmed', 'verified' ), true ) && ( '' === trim( $row['fuente_verificacion'] ) || '' === $date ) ) { return 'fuente y fecha obligatorias para cobertura confirmada'; }
		$modalities = array_values( array_unique( array_filter( array_map( 'sanitize_key', explode( '|', $row['modalidad'] ) ) ) ) ); if ( ! $modalities || array_diff( $modalities, array( 'agency' ) ) ) { return 'modalidad inválida; use agency'; }
		foreach ( array( 'latitud' => array( -90, 90 ), 'longitud' => array( -180, 180 ) ) as $field => $limits ) { if ( '' !== trim( $row[ $field ] ) && ( ! is_numeric( $row[ $field ] ) || (float) $row[ $field ] < $limits[0] || (float) $row[ $field ] > $limits[1] ) ) { return $field . ' inválida'; } }
		return array( 'carrier' => $carrier, 'department_code' => $location['department_code'], 'department' => $location['department'], 'province_code' => $location['province_code'], 'province' => $location['province'], 'district' => $location['district'], 'agency_ubigeo' => $ubigeo, 'agency_code' => $code, 'agency_name' => sanitize_text_field( $row['nombre_agencia'] ), 'address' => sanitize_text_field( $row['direccion'] ), 'latitude' => sanitize_text_field( $row['latitud'] ), 'longitude' => sanitize_text_field( $row['longitud'] ), 'modalities' => $modalities, 'coverage_status' => $status, 'verification_source' => sanitize_text_field( $row['fuente_verificacion'] ), 'verified_at' => $date );
	}

	private static function authorize( string $nonce ): void { if ( ! current_user_can( 'manage_woocommerce' ) ) { wp_die( 'Sin permiso.' ); } check_admin_referer( $nonce ); }
	private static function input( string $key ): string { return isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : ''; }
	private static function date( string $value ): string { return preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $value ) && $value === gmdate( 'Y-m-d', strtotime( $value ) ) ? $value : ''; }
	private static function normalized( string $value ): string { return strtolower( remove_accents( trim( $value ) ) ); }
	private static function load_cart(): void { if ( function_exists( 'WC' ) && ( ! WC()->session || ! WC()->cart ) && function_exists( 'wc_load_cart' ) ) { wc_load_cart(); } }
	/** @param array<string,mixed> $row @return array<string,mixed> */
	private static function sanitize_relation( array $row ): array {
		$carrier = sanitize_key( (string) ( $row['carrier'] ?? '' ) ); $origin = preg_replace( '/\D/', '', (string) ( $row['origin_province_code'] ?? '' ) ); $alternative = preg_replace( '/\D/', '', (string) ( $row['alternative_province_code'] ?? '' ) );
		if ( empty( $row['verified'] ) || ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) || 4 !== strlen( $origin ) || 4 !== strlen( $alternative ) ) { wp_die( 'Relación territorial inválida o no verificada.' ); }
		return array( 'carrier' => $carrier, 'origin_province_code' => $origin, 'alternative_province_code' => $alternative, 'verified' => true, 'source' => sanitize_text_field( (string) ( $row['source'] ?? '' ) ), 'verified_at' => self::date( (string) ( $row['verified_at'] ?? '' ) ) );
	}
	/** @param array<string,mixed> $row @return array<string,mixed> */
	private static function sanitize_backup( array $row ): array {
		$carrier = sanitize_key( (string) ( $row['carrier'] ?? '' ) ); $scope = sanitize_key( (string) ( $row['scope'] ?? '' ) ); $min = (float) ( $row['min_weight'] ?? -1 ); $max = (float) ( $row['max_weight'] ?? 0 ); $price = (float) ( $row['price'] ?? 0 );
		if ( ! isset( Ruana_Envios_Tariffs::carriers()[ $carrier ] ) || ! in_array( $scope, array( 'regional', 'national' ), true ) || $min < 0 || $max <= $min || $price <= 0 ) { wp_die( 'Tarifa de respaldo inválida.' ); }
		return array( 'carrier' => $carrier, 'scope' => $scope, 'department_code' => preg_replace( '/\D/', '', (string) ( $row['department_code'] ?? '' ) ), 'min_weight' => $min, 'max_weight' => $max, 'price' => round( $price, 2 ), 'route_minimum' => round( max( 0, (float) ( $row['route_minimum'] ?? 0 ) ), 2 ), 'price_source' => sanitize_text_field( (string) ( $row['price_source'] ?? '' ) ) );
	}
	/** @return array<int,array<string,mixed>> */ private static function json_rows( string $key ): array { $raw = isset( $_POST[ $key ] ) ? wp_unslash( (string) $_POST[ $key ] ) : '[]'; $rows = json_decode( $raw, true ); if ( ! is_array( $rows ) ) { wp_die( 'JSON inválido.' ); } return array_values( array_filter( $rows, 'is_array' ) ); }
	/** @param array<string,mixed> $args */ private static function redirect( array $args = array() ): void { wp_safe_redirect( add_query_arg( array_merge( array( 'page' => 'ruana-alternative-engine', 'saved' => 1 ), $args ), admin_url( 'admin.php' ) ) ); exit; }
}
