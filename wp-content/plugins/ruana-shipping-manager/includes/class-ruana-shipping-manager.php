<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Shipping_Manager {
	private const PREVIEW_PREFIX = 'ruana_sm_preview_';
	private const NONCE_ACTION   = 'ruana_shipping_manager';

	public static function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'Ruana_Envios_Tariffs' ) || ! class_exists( 'Ruana_Envios_Settings' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'dependency_notice' ) );
			return;
		}

		add_action( 'woocommerce_admin_field_ruana_envios_tariffs', array( __CLASS__, 'render_tools' ), 5 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_ruana_sm_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_ruana_sm_template', array( __CLASS__, 'template' ) );
		add_action( 'wp_ajax_ruana_sm_preview', array( __CLASS__, 'preview' ) );
		add_action( 'wp_ajax_ruana_sm_confirm', array( __CLASS__, 'confirm' ) );
	}

	public static function dependency_notice(): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'RUANA Shipping Manager requiere WooCommerce y Ruana Envios activos.', 'ruana-shipping-manager' ) . '</p></div>';
		}
	}

	public static function assets(): void {
		if ( ! self::is_settings_page() ) {
			return;
		}

		wp_enqueue_style( 'ruana-shipping-manager', RUANA_SM_URL . 'assets/css/admin.css', array(), RUANA_SM_VERSION );
		wp_enqueue_script( 'ruana-shipping-manager', RUANA_SM_URL . 'assets/js/admin.js', array( 'jquery' ), RUANA_SM_VERSION, true );
		wp_localize_script(
			'ruana-shipping-manager',
			'RuanaShippingManager',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE_ACTION ),
				'headers' => Ruana_Shipping_Manager_Importer::headers(),
				'i18n'    => array(
					'uploading'  => __( 'Validando archivo…', 'ruana-shipping-manager' ),
					'confirming' => __( 'Importando tarifas…', 'ruana-shipping-manager' ),
					'error'      => __( 'No se pudo procesar el archivo.', 'ruana-shipping-manager' ),
					'created'    => __( 'Nueva', 'ruana-shipping-manager' ),
					'updated'    => __( 'Actualiza', 'ruana-shipping-manager' ),
				),
			)
		);
	}

	/** @param mixed $value */
	public static function render_tools( $value = null ): void {
		unset( $value );
		$export_url   = wp_nonce_url( admin_url( 'admin-post.php?action=ruana_sm_export' ), self::NONCE_ACTION );
		$template_url = wp_nonce_url( admin_url( 'admin-post.php?action=ruana_sm_template' ), self::NONCE_ACTION );
		?>
		<tr class="ruana-sm-tools-row">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Importar / exportar', 'ruana-shipping-manager' ); ?></th>
			<td class="forminp">
				<div class="ruana-sm-toolbar">
					<button type="button" class="button button-primary" id="ruana-sm-import"><?php esc_html_e( 'Importar Excel', 'ruana-shipping-manager' ); ?></button>
					<a class="button" href="<?php echo esc_url( $export_url ); ?>"><?php esc_html_e( 'Exportar Excel', 'ruana-shipping-manager' ); ?></a>
					<a class="button" href="<?php echo esc_url( $template_url ); ?>"><?php esc_html_e( 'Descargar plantilla', 'ruana-shipping-manager' ); ?></a>
					<input type="file" id="ruana-sm-file" accept=".xlsx,.csv" hidden>
				</div>
				<p class="description"><?php esc_html_e( 'Admite XLSX y CSV. La importación no modifica el checkout ni el peso del embalaje.', 'ruana-shipping-manager' ); ?></p>
				<div id="ruana-sm-modal" class="ruana-sm-modal" hidden>
					<div class="ruana-sm-dialog" role="dialog" aria-modal="true" aria-labelledby="ruana-sm-title">
						<h2 id="ruana-sm-title"><?php esc_html_e( 'Vista previa de importación', 'ruana-shipping-manager' ); ?></h2>
						<div id="ruana-sm-summary"></div>
						<div id="ruana-sm-errors" class="ruana-sm-errors" aria-live="polite"></div>
						<div class="ruana-sm-preview-wrap"><table class="widefat striped"><thead></thead><tbody></tbody></table></div>
						<p class="ruana-sm-actions"><button type="button" class="button" id="ruana-sm-cancel"><?php esc_html_e( 'Cancelar', 'ruana-shipping-manager' ); ?></button> <button type="button" class="button button-primary" id="ruana-sm-confirm"><?php esc_html_e( 'Confirmar importación', 'ruana-shipping-manager' ); ?></button></p>
					</div>
				</div>
			</td>
		</tr>
		<?php
	}

	public static function export(): void {
		self::authorize_download();
		$rows = Ruana_Shipping_Manager_Importer::export_rows( Ruana_Envios_Tariffs::all(), Ruana_Envios_Tariffs::carriers(), Ruana_Envios_Ubigeo::public_data() );
		self::download_xlsx( 'tarifas-ruana-' . gmdate( 'Y-m-d' ) . '.xlsx', $rows );
	}

	public static function template(): void {
		self::authorize_download();
		self::download_xlsx( 'plantilla-tarifas-ruana.xlsx', array() );
	}

	public static function preview(): void {
		self::authorize_ajax();
		if ( empty( $_FILES['file'] ) || ! is_array( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Seleccione un archivo XLSX o CSV.', 'ruana-shipping-manager' ) ), 400 );
		}
		$file = $_FILES['file']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || (int) ( $file['size'] ?? 0 ) > 5 * MB_IN_BYTES ) {
			wp_send_json_error( array( 'message' => __( 'La carga falló o el archivo supera 5 MB.', 'ruana-shipping-manager' ) ), 400 );
		}

		try {
			$sheet_rows = Ruana_Shipping_Manager_Importer::read_file( (string) $file['tmp_name'], sanitize_file_name( (string) $file['name'] ) );
			$input_rows = Ruana_Shipping_Manager_Importer::map_sheet_rows( $sheet_rows );
			$existing   = Ruana_Envios_Tariffs::all();
			$result     = Ruana_Shipping_Manager_Importer::prepare( $input_rows, $existing, self::context() );
			if ( empty( $input_rows ) ) {
				$result['errors'][] = __( 'El archivo no contiene tarifas.', 'ruana-shipping-manager' );
			}
			$token = wp_generate_password( 32, false, false );
			set_transient(
				self::transient_key( $token ),
				array(
					'fingerprint' => hash( 'sha256', wp_json_encode( $existing ) ),
					'merged'      => $result['merged'],
					'errors'      => $result['errors'],
				),
				30 * MINUTE_IN_SECONDS
			);
			wp_send_json_success(
				array(
					'token'     => $token,
					'rows'      => array_slice( $result['rows'], 0, 100 ),
					'total'     => count( $result['rows'] ),
					'created'   => $result['created'],
					'updated'   => $result['updated'],
					'errors'    => $result['errors'],
					'truncated' => count( $result['rows'] ) > 100,
				)
			);
		} catch ( Throwable $error ) {
			wp_send_json_error( array( 'message' => $error->getMessage() ), 400 );
		}
	}

	public static function confirm(): void {
		self::authorize_ajax();
		$token   = sanitize_text_field( (string) ( $_POST['token'] ?? '' ) );
		$payload = get_transient( self::transient_key( $token ) );
		if ( ! is_array( $payload ) || ! is_array( $payload['merged'] ?? null ) ) {
			wp_send_json_error( array( 'message' => __( 'La vista previa venció. Cargue nuevamente el archivo.', 'ruana-shipping-manager' ) ), 400 );
		}
		if ( ! empty( $payload['errors'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Corrija los errores del archivo antes de importar.', 'ruana-shipping-manager' ) ), 400 );
		}

		$current = Ruana_Envios_Tariffs::all();
		if ( ! hash_equals( (string) $payload['fingerprint'], hash( 'sha256', wp_json_encode( $current ) ) ) ) {
			wp_send_json_error( array( 'message' => __( 'Las tarifas cambiaron después de la vista previa. Vuelva a validar el archivo.', 'ruana-shipping-manager' ) ), 409 );
		}

		$sanitized = Ruana_Envios_Settings::sanitize_tariffs( null, array(), $payload['merged'] );
		if ( count( $sanitized ) !== count( $payload['merged'] ) ) {
			wp_send_json_error( array( 'message' => __( 'La validación final rechazó la importación. No se modificaron las tarifas.', 'ruana-shipping-manager' ) ), 400 );
		}

		$backup_key = 'ruana_envios_manual_tariffs_backup_' . gmdate( 'Ymd_His' ) . '_' . get_current_user_id() . '_' . wp_generate_password( 6, false, false );
		if ( ! add_option( $backup_key, array( 'created_at' => current_time( 'mysql' ), 'user_id' => get_current_user_id(), 'tariffs' => $current ), '', false ) ) {
			wp_send_json_error( array( 'message' => __( 'No se pudo crear la copia de seguridad. La importación fue cancelada.', 'ruana-shipping-manager' ) ), 500 );
		}
		if ( ! update_option( Ruana_Envios_Tariffs::OPTION, $sanitized, false ) && $sanitized !== $current ) {
			wp_send_json_error( array( 'message' => __( 'No se pudieron guardar las tarifas. La copia de seguridad se conserva.', 'ruana-shipping-manager' ) ), 500 );
		}

		delete_transient( self::transient_key( $token ) );
		if ( class_exists( 'WC_Cache_Helper' ) ) {
			WC_Cache_Helper::get_transient_version( 'shipping', true );
		}
		wp_send_json_success( array( 'message' => __( 'Tarifas importadas correctamente. Se creó una copia de seguridad.', 'ruana-shipping-manager' ) ) );
	}

	private static function is_settings_page(): bool {
		return 'wc-settings' === sanitize_key( (string) ( $_GET['page'] ?? '' ) )
			&& 'shipping' === sanitize_key( (string) ( $_GET['tab'] ?? '' ) )
			&& 'ruana-envios-logistics' === sanitize_key( (string) ( $_GET['section'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private static function authorize_download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'No tiene permisos para gestionar tarifas.', 'ruana-shipping-manager' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
	}

	private static function authorize_ajax(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'No tiene permisos para gestionar tarifas.', 'ruana-shipping-manager' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
	}

	/** @return array<string,mixed> */
	private static function context(): array {
		return array(
			'carriers' => Ruana_Envios_Tariffs::carriers(),
			'agencies' => Ruana_Envios_Agencies::all(),
			'ubigeo'   => Ruana_Envios_Ubigeo::public_data(),
		);
	}

	/** @param array<int,array<int|string,mixed>> $rows */
	private static function download_xlsx( string $filename, array $rows ): void {
		$temp = wp_tempnam( $filename );
		if ( ! $temp ) {
			wp_die( esc_html__( 'No se pudo crear el archivo temporal.', 'ruana-shipping-manager' ) );
		}
		try {
			Ruana_Shipping_Manager_XLSX::write( $temp, Ruana_Shipping_Manager_Importer::headers(), $rows );
			nocache_headers();
			header( 'Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
			header( 'Content-Length: ' . (string) filesize( $temp ) );
			readfile( $temp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		} finally {
			wp_delete_file( $temp );
		}
		exit;
	}

	private static function transient_key( string $token ): string {
		return self::PREVIEW_PREFIX . get_current_user_id() . '_' . preg_replace( '/[^a-zA-Z0-9]/', '', $token );
	}
}
