<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Settings {
	public static function register(): void {
		add_filter( 'woocommerce_get_sections_shipping', array( __CLASS__, 'section' ) );
		add_filter( 'woocommerce_get_settings_shipping', array( __CLASS__, 'settings' ), 20, 2 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_ruana_envios_packaging_weight_kg', array( __CLASS__, 'sanitize_weight' ), 10, 3 );
		add_filter( 'woocommerce_admin_settings_sanitize_option_' . Ruana_Envios_Tariffs::OPTION, array( __CLASS__, 'sanitize_tariffs' ), 10, 3 );
		add_action( 'woocommerce_admin_field_ruana_envios_tariffs', array( __CLASS__, 'render_tariffs' ) );
		add_action( 'woocommerce_admin_field_ruana_envios_diagnostics', array( __CLASS__, 'render_diagnostics' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/** @param array<string,string> $sections
	 *  @return array<string,string>
	 */
	public static function section( array $sections ): array {
		$sections['ruana-envios-logistics'] = __( 'Logística RUANA', 'ruana-envios' );
		return $sections;
	}

	/** @param array<int,array<string,mixed>> $settings
	 *  @return array<int,array<string,mixed>>
	 */
	public static function settings( array $settings, string $section ): array {
		if ( 'ruana-envios-logistics' !== $section ) {
			return $settings;
		}

		return array(
			array(
				'title' => __( 'Cálculo logístico', 'ruana-envios' ),
				'type'  => 'title',
				'desc'  => __( 'Tarifas manuales desde Huancavelica. No se consultan APIs ni se usan precios fijos como respaldo.', 'ruana-envios' ) . ' <a class="button button-secondary" href="' . esc_url( admin_url( 'admin.php?page=ruana-national' ) ) . '">Tarifas nacionales RUANA</a>',
				'id'    => 'ruana_envios_logistics',
			),
			array(
				'title'             => __( 'Peso del embalaje', 'ruana-envios' ),
				'desc'              => __( 'Valor histórico conservado por compatibilidad. No interviene en el cálculo: RUANA usa únicamente el peso real de productos por cantidad.', 'ruana-envios' ),
				'id'                => Ruana_Envios_Logistics::PACKAGING_WEIGHT_OPTION,
				'type'              => 'number',
				'default'           => '0',
				'css'               => 'width:100px;',
				'custom_attributes' => array( 'min' => '0', 'step' => '0.001' ),
				'desc_tip'          => true,
			),
			array(
				'title' => __( 'Tarifas por ruta y peso', 'ruana-envios' ),
				'type'  => 'ruana_envios_tariffs',
				'id'    => Ruana_Envios_Tariffs::OPTION,
			),
			array(
				'title'     => __( 'Diagnóstico temporal', 'ruana-envios' ),
				'type'      => 'ruana_envios_diagnostics',
				'id'        => 'ruana_envios_diagnostics',
				'is_option' => false,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'ruana_envios_logistics',
			),
		);
	}

	/** @param mixed $value
	 *  @param array<string,mixed> $option
	 *  @param mixed $raw_value
	 *  @return string
	 */
	public static function sanitize_weight( $value, array $option, $raw_value ): string {
		unset( $value, $option );
		$weight = (float) wc_format_decimal( $raw_value );
		return (string) max( 0.0, $weight );
	}

	public static function assets(): void {
		$page    = sanitize_key( (string) ( $_GET['page'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = sanitize_key( (string) ( $_GET['tab'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$section = sanitize_key( (string) ( $_GET['section'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'wc-settings' !== $page || 'shipping' !== $tab || 'ruana-envios-logistics' !== $section ) {
			return;
		}
		$script = RUANA_ENVIOS_PATH . 'assets/js/admin-tariffs.js';
		$style  = RUANA_ENVIOS_PATH . 'assets/css/admin-tariffs.css';
		wp_enqueue_script( 'ruana-envios-admin', RUANA_ENVIOS_URL . 'assets/js/admin-tariffs.js', array( 'jquery' ), (string) filemtime( $script ), true );
		wp_enqueue_style( 'ruana-envios-admin', RUANA_ENVIOS_URL . 'assets/css/admin-tariffs.css', array(), (string) filemtime( $style ) );
		wp_localize_script( 'ruana-envios-admin', 'RuanaEnviosAdmin', array( 'ubigeo' => Ruana_Envios_Ubigeo::public_data() ) );
	}

	/** @param array<string,mixed> $value */
	public static function render_tariffs( array $value ): void {
		unset( $value );
		$rows   = Ruana_Envios_Tariffs::manual();
		$states = WC()->countries ? (array) WC()->countries->get_states( 'PE' ) : array();
		?>
		<tr valign="top" class="ruana-tariffs-setting">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Tarifas manuales', 'ruana-envios' ); ?></th>
			<td class="forminp">
				<p class="description"><?php esc_html_e( 'Cada fila requiere una agencia cuya información haya sido verificada por RUANA.', 'ruana-envios' ); ?></p>
				<input type="hidden" id="ruana-envios-tariffs-payload" name="<?php echo esc_attr( Ruana_Envios_Tariffs::OPTION ); ?>" value="[]" form="mainform">
				<div class="ruana-tariffs-table-wrap"><table class="widefat striped" id="ruana-tariffs-table">
					<thead><tr>
						<th><?php esc_html_e( 'Transportista', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Departamento', 'ruana-envios' ); ?></th>
						<th><?php esc_html_e( 'Provincia', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Distrito', 'ruana-envios' ); ?></th>
						<th><?php esc_html_e( 'Kg mín.', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Kg máx.', 'ruana-envios' ); ?></th>
						<th><?php esc_html_e( 'Precio S/', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Mínimo ruta S/', 'ruana-envios' ); ?></th>
						<th><?php esc_html_e( 'Código agencia', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Agencia verificada', 'ruana-envios' ); ?></th><th></th>
					</tr></thead>
					<tbody>
					<?php foreach ( $rows as $index => $row ) : self::tariff_row( (int) $index, $row, $states ); endforeach; ?>
					</tbody>
				</table></div>
				<p><button type="button" class="button" id="ruana-add-tariff"><?php esc_html_e( 'Agregar tarifa', 'ruana-envios' ); ?></button></p>
				<script type="text/html" id="tmpl-ruana-tariff-row"><?php self::tariff_row( -1, array(), $states ); ?></script>
			</td>
		</tr>
		<?php
	}

	/** @param array<string,mixed> $value */
	public static function render_diagnostics( array $value ): void {
		unset( $value );
		$tariffs = Ruana_Envios_Tariffs::all();
		$agencies = Ruana_Envios_Agencies::all();
		$sources = Ruana_Envios_Rate_Resolver::sources();
		$national = Ruana_Envios_National::stats();
		$method_counts = array_fill_keys( array_keys( Ruana_Envios_Tariffs::carriers() ), 0 );
		$zones = WC_Shipping_Zones::get_zones();
		$zones[] = array( 'shipping_methods' => ( new WC_Shipping_Zone( 0 ) )->get_shipping_methods( true ) );
		foreach ( $zones as $zone ) {
			foreach ( (array) ( $zone['shipping_methods'] ?? array() ) as $method ) {
				if ( ! is_object( $method ) || ! is_callable( array( $method, 'is_enabled' ) ) || ! $method->is_enabled() ) {
					continue;
				}
				$title = is_callable( array( $method, 'get_title' ) ) ? (string) $method->get_title() : '';
				$carrier = Ruana_Envios_Tariffs::carrier_from_label( $title );
				if ( isset( $method_counts[ $carrier ] ) ) {
					++$method_counts[ $carrier ];
				}
			}
		}
		if ( WC()->shipping() ) {
			foreach ( array_keys( WC()->shipping()->get_shipping_methods() ) as $method_id ) {
				if ( 0 === strpos( (string) $method_id, 'ruana_envios_' ) ) {
					$carrier = substr( (string) $method_id, strlen( 'ruana_envios_' ) );
					if ( isset( $method_counts[ $carrier ] ) ) {
						$method_counts[ $carrier ] = max( 1, $method_counts[ $carrier ] );
					}
				}
			}
		}
		?>
		<tr valign="top" class="ruana-diagnostics-setting">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Diagnóstico temporal', 'ruana-envios' ); ?></th>
			<td class="forminp">
				<p><strong><?php echo esc_html( sprintf( __( 'Tarifas guardadas: %1$d · Agencias verificadas: %2$d', 'ruana-envios' ), count( $tariffs ), count( $agencies ) ) ); ?></strong></p>
				<p><?php echo esc_html( 'Manuales válidas: ' . count( $sources['manual'] ) . ' · Nacionales activas válidas: ' . count( $sources['national'] ) . ' · Tabla nacional: ' . ( $national['table'] ?: 'ausente' ) . ' · Total/activas/pendientes: ' . $national['total'] . '/' . $national['active'] . '/' . $national['pending'] ); ?></p>
				<table class="widefat striped" style="max-width:760px"><thead><tr><th><?php esc_html_e( 'Transportista', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Tarifas válidas', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Métodos WooCommerce', 'ruana-envios' ); ?></th><th><?php esc_html_e( 'Resultado', 'ruana-envios' ); ?></th></tr></thead><tbody>
				<?php foreach ( Ruana_Envios_Tariffs::carriers() as $carrier => $label ) :
					$valid = array_filter(
						$tariffs,
						static function ( array $row ) use ( $carrier ): bool {
							return ( $row['carrier'] ?? '' ) === $carrier
								&& null !== Ruana_Envios_Ubigeo::find( (string) ( $row['ubigeo'] ?? '' ) )
								&& '' !== (string) ( $row['agency_code'] ?? '' )
								&& '' !== (string) ( $row['agency_name'] ?? '' )
								&& null !== Ruana_Envios_Agencies::find( $carrier, (string) $row['ubigeo'], (string) $row['agency_code'] )
								&& (float) ( $row['max_weight'] ?? 0 ) > (float) ( $row['min_weight'] ?? 0 );
						}
					);
					if ( empty( $valid ) ) {
						$result = __( 'Descartado: no tiene tarifa válida con agencia.', 'ruana-envios' );
					} elseif ( empty( $method_counts[ $carrier ] ) ) {
						$result = __( 'Descartado: no existe un método habilitado cuyo título identifique al transportista.', 'ruana-envios' );
					} else {
						$result = __( 'Configurado; la coincidencia final depende de destino y peso del carrito.', 'ruana-envios' );
					}
					?>
					<tr><td><?php echo esc_html( $label ); ?></td><td><?php echo esc_html( (string) count( $valid ) ); ?></td><td><?php echo esc_html( (string) $method_counts[ $carrier ] ); ?></td><td><?php echo esc_html( $result ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
				<p class="description"><?php esc_html_e( 'No muestra datos de clientes ni credenciales. Puede retirarse sin afectar tarifas o pedidos.', 'ruana-envios' ); ?></p>
			</td>
		</tr>
		<?php
	}

	/** @param array<string,mixed> $row
	 *  @param array<string,string> $states
	 */
	private static function tariff_row( int $index, array $row, array $states ): void {
		$key  = -1 === $index ? '{{index}}' : (string) $index;
		$name = 'ruana_envios_tariff_rows[' . $key . ']';
		?>
		<tr class="ruana-tariff-row" data-state="<?php echo esc_attr( (string) ( $row['state'] ?? '' ) ); ?>" data-province="<?php echo esc_attr( (string) ( $row['province'] ?? '' ) ); ?>" data-district="<?php echo esc_attr( (string) ( $row['district'] ?? '' ) ); ?>">
			<td><input type="hidden" name="<?php echo esc_attr( $name ); ?>[id]" value="<?php echo esc_attr( (string) ( $row['id'] ?? '' ) ); ?>"><select name="<?php echo esc_attr( $name ); ?>[carrier]" required><option value=""><?php esc_html_e( 'Elegir', 'ruana-envios' ); ?></option><?php foreach ( Ruana_Envios_Tariffs::carriers() as $code => $label ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $row['carrier'] ?? '', $code ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td>
			<td><select class="ruana-state" name="<?php echo esc_attr( $name ); ?>[state]" required><option value=""><?php esc_html_e( 'Elegir', 'ruana-envios' ); ?></option><?php foreach ( $states as $code => $label ) : ?><option value="<?php echo esc_attr( $code ); ?>" <?php selected( $row['state'] ?? '', $code ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select></td>
			<td><select class="ruana-province" name="<?php echo esc_attr( $name ); ?>[province]" required></select></td>
			<td><select class="ruana-district" name="<?php echo esc_attr( $name ); ?>[district]" required></select><input class="ruana-ubigeo" type="hidden" name="<?php echo esc_attr( $name ); ?>[ubigeo]" value="<?php echo esc_attr( (string) ( $row['ubigeo'] ?? '' ) ); ?>"></td>
			<?php foreach ( array( 'min_weight', 'max_weight', 'price', 'route_minimum' ) as $field ) : ?><td><input type="number" min="0" step="0.001" name="<?php echo esc_attr( $name . '[' . $field . ']' ); ?>" value="<?php echo esc_attr( (string) ( $row[ $field ] ?? '' ) ); ?>" required></td><?php endforeach; ?>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[agency_code]" value="<?php echo esc_attr( (string) ( $row['agency_code'] ?? '' ) ); ?>" required></td>
			<td><input type="text" name="<?php echo esc_attr( $name ); ?>[agency_name]" value="<?php echo esc_attr( (string) ( $row['agency_name'] ?? '' ) ); ?>" required></td>
			<td><button type="button" class="button-link-delete ruana-remove-tariff"><?php esc_html_e( 'Eliminar', 'ruana-envios' ); ?></button></td>
		</tr>
		<?php
	}

	/** @param mixed $value
	 *  @param array<string,mixed> $option
	 *  @param mixed $raw_value
	 *  @return array<int,array<string,mixed>>
	 */
	public static function sanitize_tariffs( $value, array $option, $raw_value ): array {
		unset( $value, $option );
		$existing = get_option( Ruana_Envios_Tariffs::OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();
		if ( is_string( $raw_value ) ) {
			$decoded = json_decode( $raw_value, true );
			$posted  = is_array( $decoded ) ? $decoded : null;
		} elseif ( is_array( $raw_value ) ) {
			$posted = $raw_value;
			unset( $posted['__present'] );
		} else {
			$posted = null;
		}
		if ( ! is_array( $posted ) ) {
			WC_Admin_Settings::add_error( __( 'No se recibieron las tarifas del formulario. Se conservaron los registros existentes.', 'ruana-envios' ) );
			return $existing;
		}

		$posted = wc_clean( $posted );
		$rows = array();
		foreach ( array_values( $posted ) as $index => $raw ) {
			if ( ! is_array( $raw ) ) {
				WC_Admin_Settings::add_error( sprintf( __( 'Tarifa %d inválida: los datos recibidos no tienen el formato esperado.', 'ruana-envios' ), (int) $index + 1 ) );
				return $existing;
			}
			$required = array( 'carrier', 'state', 'province', 'district', 'ubigeo', 'min_weight', 'max_weight', 'price', 'route_minimum', 'agency_code', 'agency_name' );
			foreach ( $required as $field ) {
				if ( ! array_key_exists( $field, $raw ) || '' === trim( (string) $raw[ $field ] ) ) {
					WC_Admin_Settings::add_error( sprintf( __( 'Tarifa %1$d inválida: falta el campo obligatorio %2$s.', 'ruana-envios' ), (int) $index + 1, $field ) );
					return $existing;
				}
			}
			$ubigeo  = preg_replace( '/\D/', '', (string) $raw['ubigeo'] );
			$location = Ruana_Envios_Ubigeo::find( $ubigeo );
			$district = sanitize_text_field( (string) $raw['district'] );
			if ( null !== $location && $district === $ubigeo ) {
				$district = (string) $location['district'];
			}
			$row = array(
				'id'            => preg_match( '/^[a-zA-Z0-9-]{8,}$/', (string) ( $raw['id'] ?? '' ) ) ? sanitize_text_field( (string) $raw['id'] ) : wp_generate_uuid4(),
				'carrier'       => sanitize_key( (string) ( $raw['carrier'] ?? '' ) ),
				'state'         => sanitize_text_field( (string) ( $raw['state'] ?? '' ) ),
				'province'      => sanitize_text_field( (string) ( $raw['province'] ?? '' ) ),
				'district'      => $district,
				'ubigeo'        => $ubigeo,
				'min_weight'    => (float) wc_format_decimal( $raw['min_weight'] ?? '' ),
				'max_weight'    => (float) wc_format_decimal( $raw['max_weight'] ?? '' ),
				'price'         => (float) wc_format_decimal( $raw['price'] ?? '' ),
				'route_minimum' => (float) wc_format_decimal( $raw['route_minimum'] ?? '' ),
				'agency_code'   => sanitize_text_field( (string) ( $raw['agency_code'] ?? '' ) ),
				'agency_name'   => sanitize_text_field( (string) ( $raw['agency_name'] ?? '' ) ),
			);
			$valid = isset( Ruana_Envios_Tariffs::carriers()[ $row['carrier'] ] )
				&& Ruana_Envios_Ubigeo::is_valid_location( $row['state'], $row['province'], $row['district'], $row['ubigeo'] )
				&& $row['min_weight'] >= 0 && $row['max_weight'] > $row['min_weight']
				&& $row['price'] >= 0 && $row['route_minimum'] >= 0
				&& '' !== $row['agency_code'] && '' !== $row['agency_name'];
			if ( ! $valid ) {
				WC_Admin_Settings::add_error( sprintf( __( 'Tarifa %d inválida: revise destino, rango de peso, importes y agencia verificada. No se modificaron las tarifas guardadas.', 'ruana-envios' ), (int) $index + 1 ) );
				return $existing;
			}
			$rows[] = $row;
		}
		for ( $left = 0, $count = count( $rows ); $left < $count; ++$left ) {
			for ( $right = $left + 1; $right < $count; ++$right ) {
				$a = $rows[ $left ];
				$b = $rows[ $right ];
				$same_route = $a['carrier'] === $b['carrier'] && $a['agency_code'] === $b['agency_code'] && $a['ubigeo'] === $b['ubigeo'];
				$overlap = max( $a['min_weight'], $b['min_weight'] ) < min( $a['max_weight'], $b['max_weight'] );
				if ( $same_route && $overlap ) {
					WC_Admin_Settings::add_error( sprintf( __( 'Las tarifas %1$d y %2$d se superponen para el mismo transportista y agencia. Se conservaron los registros anteriores.', 'ruana-envios' ), $left + 1, $right + 1 ) );
					return $existing;
				}
			}
		}

		return $rows;
	}
}
