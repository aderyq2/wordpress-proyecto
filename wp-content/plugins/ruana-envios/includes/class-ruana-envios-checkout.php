<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Checkout {
	private const CARRIERS = array(
		'shalom'  => 'Shalom',
		'olva'    => 'Olva',
		'serpost' => 'Serpost',
	);

	private const MODES = array(
		'agency' => 'Recojo en agencia',
	);

	public static function register(): void {
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'fields' ), 2000 );
		add_filter( 'woocommerce_checkout_get_value', array( __CLASS__, 'posted_value' ), 20, 2 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'save_order' ), 20, 2 );
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( __CLASS__, 'admin_order_data' ) );
		add_action( 'woocommerce_review_order_before_shipping', array( __CLASS__, 'logistics_context' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ), 140 );
	}

	/** @param array<string,array<string,array<string,mixed>>> $fields
	 *  @return array<string,array<string,array<string,mixed>>>
	 */
	public static function fields( array $fields ): array {
		$checkout_data = self::posted_checkout_data();
		$store_pickup  = self::is_store_pickup( $checkout_data );

		foreach ( array( 'billing_first_name', 'billing_last_name', 'billing_phone', 'billing_email' ) as $customer_key ) {
			if ( isset( $fields['billing'][ $customer_key ] ) ) {
				$fields['billing'][ $customer_key ]['required'] = true;
			}
		}

		$fields['billing']['billing_ruana_receipt_type'] = array(
			'type'     => 'radio',
			'label'    => __( 'Tipo de comprobante', 'ruana-envios' ),
			'required' => true,
			'class'    => array( 'form-row-wide', 'ruana-receipt-type' ),
			'priority' => 1,
			'default'  => 'boleta',
			'options'  => array(
				'boleta'  => __( 'Boleta', 'ruana-envios' ),
				'factura' => __( 'Factura', 'ruana-envios' ),
			),
		);

		$fiscal_state    = self::current_value( 'billing_ruana_fiscal_state' );
		$fiscal_province = self::current_value( 'billing_ruana_fiscal_province' );
		$peru_states     = WC()->countries ? (array) WC()->countries->get_states( 'PE' ) : array();
		$fields['billing']['billing_ruana_ruc'] = array(
			'type' => 'text', 'label' => __( 'RUC', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 2,
			'custom_attributes' => array( 'inputmode' => 'numeric', 'maxlength' => '11', 'pattern' => '[0-9]{11}' ),
		);
		$fields['billing']['billing_ruana_business_name'] = array(
			'type' => 'text', 'label' => __( 'Razón social', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 3,
		);
		$fields['billing']['billing_ruana_fiscal_address'] = array(
			'type' => 'text', 'label' => __( 'Dirección fiscal', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 4,
		);
		$fields['billing']['billing_ruana_fiscal_state'] = array(
			'type' => 'select', 'label' => __( 'Departamento fiscal', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 5,
			'options' => array( '' => __( 'Seleccione un departamento', 'ruana-envios' ) ) + $peru_states,
		);
		$fields['billing']['billing_ruana_fiscal_province'] = array(
			'type' => 'select', 'label' => __( 'Provincia fiscal', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 6,
			'options' => Ruana_Envios_Ubigeo::province_options( $fiscal_state ),
		);
		$fields['billing']['billing_ruana_fiscal_district'] = array(
			'type' => 'select', 'label' => __( 'Distrito fiscal', 'ruana-envios' ), 'required' => false,
			'class' => array( 'form-row-wide', 'ruana-fiscal-field' ), 'priority' => 7,
			'options' => Ruana_Envios_Ubigeo::district_options( $fiscal_state, $fiscal_province ),
		);
		$fields['billing']['billing_ruana_fiscal_ubigeo'] = array(
			'type' => 'hidden', 'required' => false, 'priority' => 8,
		);

		foreach ( array( 'billing', 'shipping' ) as $group ) {
			$state_key    = $group . '_state';
			$city_key     = $group . '_city';
			$address_key  = $group . '_address_1';
			$reference_key = $group . '_address_2';
			$district_key = $group . '_ruana_district';
			$ubigeo_key   = $group . '_ruana_ubigeo';
			$state        = self::current_value( $state_key );
			$province     = self::current_value( $city_key );

			if ( isset( $fields[ $group ][ $state_key ] ) ) {
				$fields[ $group ][ $state_key ]['label'] = __( 'Departamento', 'ruana-envios' );
				$fields[ $group ][ $state_key ]['class'] = array( 'form-row-wide', 'address-field', 'update_totals_on_change' );
				$fields[ $group ][ $state_key ]['required'] = true;
			}

			$fields[ $group ][ $city_key ] = array_merge(
				$fields[ $group ][ $city_key ] ?? array(),
				array(
					'type'     => 'select',
					'label'    => __( 'Provincia', 'ruana-envios' ),
					'required' => true,
					'class'    => array( 'form-row-wide', 'address-field', 'update_totals_on_change' ),
					'priority' => 65,
					'options'  => Ruana_Envios_Ubigeo::province_options( $state ),
				)
			);

			$fields[ $group ][ $district_key ] = array(
				'type'     => 'select',
				'label'    => __( 'Distrito', 'ruana-envios' ),
				'required' => true,
				'class'    => array( 'form-row-wide', 'address-field', 'update_totals_on_change' ),
				'priority' => 66,
				'options'  => Ruana_Envios_Ubigeo::district_options( $state, $province ),
			);

			$fields[ $group ][ $ubigeo_key ] = array(
				'type'     => 'hidden',
				'required' => false,
				'priority' => 67,
			);

			if ( isset( $fields[ $group ][ $address_key ] ) ) {
				$fields[ $group ][ $address_key ]['priority'] = 90;
				$fields[ $group ][ $address_key ]['required'] = false;
			}
			if ( isset( $fields[ $group ][ $reference_key ] ) ) {
				$fields[ $group ][ $reference_key ]['priority'] = 91;
				$fields[ $group ][ $reference_key ]['required'] = false;
			}
		}

		unset( $fields['billing']['billing_ruana_carrier'] );
		$carrier      = self::carrier_from_shipping_method( $checkout_data );
		$prefix       = self::address_prefix( $checkout_data );
		$ubigeo       = self::current_value( $prefix . '_ruana_ubigeo' );
		$fields['billing']['billing_ruana_mode'] = array(
			'type'     => 'hidden',
			'required' => false,
			'priority' => 120,
			'default'  => $store_pickup ? '' : 'agency',
		);
		$fields['billing']['billing_ruana_agency'] = array(
			'type'     => 'select',
			'label'    => __( 'Agencia', 'ruana-envios' ),
			'required' => false,
			'class'    => array( 'form-row-wide' ),
			'priority' => 121,
			'options'  => Ruana_Envios_Agencies::options( $carrier, $ubigeo ),
		);

		return $fields;
	}

	/** @param mixed $value
	 *  @return mixed
	 */
	public static function posted_value( $value, string $input ) {
		$posted = self::posted( $input );
		return null !== $posted ? $posted : $value;
	}

	/** @param array<string,mixed> $data */
	public static function validate( array $data, WP_Error $errors ): void {
		$receipt_type = sanitize_key( (string) ( $data['billing_ruana_receipt_type'] ?? 'boleta' ) );
		if ( ! in_array( $receipt_type, array( 'boleta', 'factura' ), true ) ) {
			$errors->add( 'ruana_envios_receipt_type', __( 'Seleccione un tipo de comprobante válido.', 'ruana-envios' ) );
		}
		if ( 'factura' === $receipt_type ) {
			self::validate_invoice( $data, $errors );
		}

		if ( ! WC()->cart || ! WC()->cart->needs_shipping() ) {
			return;
		}
		if ( self::is_store_pickup( $data ) ) {
			return;
		}

		$prefix  = self::address_prefix( $data );
		$country = sanitize_text_field( (string) ( $data[ $prefix . '_country' ] ?? '' ) );
		if ( 'PE' !== $country ) {
			return;
		}

		$state    = sanitize_text_field( (string) ( $data[ $prefix . '_state' ] ?? '' ) );
		$province = sanitize_text_field( (string) ( $data[ $prefix . '_city' ] ?? '' ) );
		$district = sanitize_text_field( (string) ( $data[ $prefix . '_ruana_district' ] ?? '' ) );
		$ubigeo   = sanitize_text_field( (string) ( $data[ $prefix . '_ruana_ubigeo' ] ?? '' ) );

		if ( ! Ruana_Envios_Ubigeo::is_valid_location( $state, $province, $district, $ubigeo ) ) {
			$errors->add( 'ruana_envios_ubigeo', __( 'Seleccione un departamento, provincia y distrito válidos.', 'ruana-envios' ) );
		}

		$carrier = self::carrier_from_shipping_method( $data );
		$agency  = sanitize_text_field( (string) ( $data['billing_ruana_agency'] ?? '' ) );

		if ( '' === $carrier ) {
			$errors->add( 'ruana_envios_carrier', __( 'El método de envío seleccionado no identifica un transportista compatible.', 'ruana-envios' ) );
			return;
		}
		$logistics = Ruana_Envios_Logistics::from_cart();
		if ( ! empty( $logistics['missing']['weight'] ) ) {
			$errors->add( 'ruana_envios_weight', __( 'No se puede calcular el envío porque uno o más productos no tienen peso.', 'ruana-envios' ) );
			return;
		}
		$tariff = Ruana_Envios_Tariffs::match( $carrier, $ubigeo, (float) $logistics['total_weight_kg'], $agency );
		if ( null === Ruana_Envios_Agencies::find( $carrier, $ubigeo, $agency ) || null === $tariff ) {
			$errors->add( 'ruana_envios_agency', __( 'No hay una agencia oficial verificada disponible para esta selección.', 'ruana-envios' ) );
		}
	}

	/** @param array<string,mixed> $data */
	public static function save_order( WC_Order $order, array $data ): void {
		$receipt_type = sanitize_key( (string) ( $data['billing_ruana_receipt_type'] ?? 'boleta' ) );
		$receipt_type = in_array( $receipt_type, array( 'boleta', 'factura' ), true ) ? $receipt_type : 'boleta';
		$order->update_meta_data( '_ruana_receipt_type', $receipt_type );
		self::save_invoice( $order, $data, $receipt_type );

		if ( ! $order->needs_shipping_address() && ! $order->needs_shipping() ) {
			return;
		}
		if ( self::is_store_pickup( $data ) ) {
			return;
		}

		$prefix   = self::address_prefix( $data );
		$ubigeo   = sanitize_text_field( (string) ( $data[ $prefix . '_ruana_ubigeo' ] ?? '' ) );
		$location = Ruana_Envios_Ubigeo::find( $ubigeo );
		$carrier  = self::carrier_from_shipping_method( $data );
		$mode     = 'agency';
		$agency   = sanitize_text_field( (string) ( $data['billing_ruana_agency'] ?? '' ) );

		if ( null === $location || ! isset( self::CARRIERS[ $carrier ], self::MODES[ $mode ] ) ) {
			return;
		}

		$order->update_meta_data( '_ruana_envios_ubigeo', $location['ubigeo'] );
		$order->update_meta_data( '_ruana_envios_department', $location['department'] );
		$order->update_meta_data( '_ruana_envios_province', $location['province'] );
		$order->update_meta_data( '_ruana_envios_district', $location['district'] );
		$order->update_meta_data( '_ruana_envios_carrier', $carrier );
		$order->update_meta_data( '_ruana_envios_carrier_label', self::CARRIERS[ $carrier ] );
		$order->update_meta_data( '_ruana_envios_mode', $mode );
		$order->update_meta_data( '_ruana_envios_mode_label', self::MODES[ $mode ] );

		if ( 'agency' === $mode ) {
			$verified_agency = Ruana_Envios_Agencies::find( $carrier, $ubigeo, $agency );
			if ( null !== $verified_agency ) {
				$order->update_meta_data( '_ruana_envios_agency_code', (string) $verified_agency['code'] );
				$order->update_meta_data( '_ruana_envios_agency_name', (string) $verified_agency['name'] );
			}
			$logistics = Ruana_Envios_Logistics::from_cart();
			$tariff = Ruana_Envios_Tariffs::match( $carrier, $ubigeo, (float) $logistics['total_weight_kg'], $agency );
			if ( null !== $tariff ) {
				$order->update_meta_data( '_ruana_envios_tariff_id', (string) $tariff['id'] );
				$order->update_meta_data( '_ruana_envios_tariff_source', (string) ( $tariff['source'] ?? 'manual' ) );
				$order->update_meta_data( '_ruana_envios_weight_kg', (string) $logistics['total_weight_kg'] );
				$order->update_meta_data( '_ruana_envios_shipping_cost', (string) Ruana_Envios_Tariffs::cost( $tariff ) );
				$order->update_meta_data( '_ruana_envios_resolution_level', (string) ( $tariff['resolution_level'] ?? 'manual_exact' ) );
				$order->update_meta_data( '_ruana_envios_resolution_reason', (string) ( $tariff['resolution_reason'] ?? '' ) );
				$agency_location = Ruana_Envios_Ubigeo::find( (string) $tariff['ubigeo'] );
				if ( null !== $agency_location ) {
					$order->update_meta_data( '_ruana_envios_agency_ubigeo', $agency_location['ubigeo'] );
					$order->update_meta_data( '_ruana_envios_agency_department', $agency_location['department'] );
					$order->update_meta_data( '_ruana_envios_agency_province', $agency_location['province'] );
					$order->update_meta_data( '_ruana_envios_agency_district', $agency_location['district'] );
				}
			}
		}
	}

	public static function admin_order_data( WC_Order $order ): void {
		$ubigeo = (string) $order->get_meta( '_ruana_envios_ubigeo' );
		$receipt_type = (string) $order->get_meta( '_ruana_receipt_type' );
		if ( '' !== $receipt_type ) {
			echo '<p><strong>' . esc_html__( 'Comprobante RUANA', 'ruana-envios' ) . '</strong><br>';
			echo esc_html( 'factura' === $receipt_type ? __( 'Factura', 'ruana-envios' ) : __( 'Boleta', 'ruana-envios' ) );
			if ( 'factura' === $receipt_type ) {
				echo '<br>' . esc_html( (string) $order->get_meta( '_ruana_invoice_ruc' ) );
				echo '<br>' . esc_html( (string) $order->get_meta( '_ruana_invoice_business_name' ) );
				echo '<br>' . esc_html( (string) $order->get_meta( '_ruana_invoice_fiscal_address' ) );
			}
			echo '</p>';
		}
		if ( '' === $ubigeo ) {
			return;
		}

		$parts = array_filter(
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'ruana_coordination' ),
				(string) $order->get_meta( '_ruana_envios_department' ),
				(string) $order->get_meta( '_ruana_envios_province' ),
				(string) $order->get_meta( '_ruana_envios_district' ),
			)
		);
		$agency = (string) $order->get_meta( '_ruana_envios_agency_name' );

		echo '<p><strong>' . esc_html__( 'Datos logísticos RUANA', 'ruana-envios' ) . '</strong><br>';
		echo esc_html( implode( ' / ', $parts ) . ' (' . $ubigeo . ')' ) . '<br>';
		echo esc_html( (string) $order->get_meta( '_ruana_envios_carrier_label' ) . ' — ' . (string) $order->get_meta( '_ruana_envios_mode_label' ) );
		if ( '' !== $agency ) {
			echo '<br>' . esc_html( $agency );
		}
		echo '</p>';
	}

	public static function assets(): void {
		if ( ! is_checkout() || is_order_received_page() ) {
			return;
		}

		$handle = 'ruana-envios-checkout';
		$path   = RUANA_ENVIOS_PATH . 'assets/js/checkout-steps.js';
		$style_path = RUANA_ENVIOS_PATH . 'assets/css/checkout-steps.css';
		wp_enqueue_style( $handle, RUANA_ENVIOS_URL . 'assets/css/checkout-steps.css', array(), (string) filemtime( $style_path ) );
		wp_enqueue_script( $handle, RUANA_ENVIOS_URL . 'assets/js/checkout-steps.js', array( 'jquery' ), (string) filemtime( $path ), true );
		$logistics = Ruana_Envios_Logistics::from_cart();
		$agency_weight = empty( $logistics['missing']['weight'] ) ? (float) $logistics['total_weight_kg'] : null;
		wp_localize_script(
			$handle,
			'RuanaEnviosCheckout',
			array(
				'ubigeo'  => Ruana_Envios_Ubigeo::public_data(),
				'agencies' => Ruana_Envios_Agencies::all( $agency_weight ),
				'ranges'   => Ruana_Envios_Tariffs::public_ranges(),
				'alternativeSettings' => Ruana_Envios_Alternative_Settings::all(),
				'diagnostics' => current_user_can( 'manage_woocommerce' ),
				'i18n'     => array(
					'province'       => __( 'Seleccione una provincia', 'ruana-envios' ),
					'district'       => __( 'Seleccione un distrito', 'ruana-envios' ),
					'agency'         => __( 'Seleccione una agencia', 'ruana-envios' ),
					'noAgency'       => __( 'No hay agencias oficiales verificadas', 'ruana-envios' ),
					'noCoverage'     => __( 'Envío sujeto a coordinación. También puede elegir recojo en tienda RUANA.', 'ruana-envios' ),
					'requestQuote'   => __( 'Solicitar cotización de envío', 'ruana-envios' ),
					'overweight'     => __( 'No tenemos una tarifa de envío disponible para el peso de tu pedido. Puedes elegir recojo en tienda RUANA.', 'ruana-envios' ),
					'continue'        => __( 'Continuar', 'ruana-envios' ),
					'edit'            => __( 'Editar', 'ruana-envios' ),
					'required'        => __( 'Complete los campos obligatorios para continuar.', 'ruana-envios' ),
				),
			)
		);
	}

	public static function logistics_context(): void {
		$payload = Ruana_Envios_Logistics::from_cart();
		echo '<tr class="ruana-logistics-context" hidden data-weight="' . esc_attr( (string) ( $payload['total_weight_kg'] ?? 0 ) ) . '"><td colspan="2"></td></tr>';
	}

	/** @param array<string,mixed> $data */
	private static function address_prefix( array $data ): string {
		$shipping_allowed = function_exists( 'wc_ship_to_billing_address_only' ) && ! wc_ship_to_billing_address_only();
		return $shipping_allowed && ! empty( $data['ship_to_different_address'] ) ? 'shipping' : 'billing';
	}

	/** @param array<string,mixed> $data */
	private static function is_store_pickup( array $data ): bool {
		$methods = $data['shipping_method'] ?? array();
		if ( ! is_array( $methods ) ) {
			$methods = array( $methods );
		}
		if ( empty( $methods ) && WC()->session ) {
			$methods = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		}

		foreach ( $methods as $method ) {
			$method_id = strstr( sanitize_text_field( (string) $method ), ':', true );
			$method_id = false === $method_id ? sanitize_text_field( (string) $method ) : $method_id;
			if ( in_array( $method_id, array( 'local_pickup', 'pickup_location' ), true ) ) {
				return true;
			}
		}

		return false;
	}

	/** @param array<string,mixed> $data */
	private static function carrier_from_shipping_method( array $data ): string {
		$rate_id = self::selected_shipping_method( $data );
		if ( '' === $rate_id ) {
			return '';
		}

		$label = '';
		if ( WC()->shipping() ) {
			foreach ( WC()->shipping()->get_packages() as $package ) {
				if ( isset( $package['rates'][ $rate_id ] ) ) {
					$label = (string) $package['rates'][ $rate_id ]->get_label();
					break;
				}
			}
		}

		if ( '' === $label ) {
			$parts       = explode( ':', $rate_id, 2 );
			$instance_id = isset( $parts[1] ) ? absint( $parts[1] ) : 0;
			$method      = $instance_id > 0 ? WC_Shipping_Zones::get_shipping_method( $instance_id ) : false;
			$label       = $method ? (string) $method->get_title() : '';
		}

		return Ruana_Envios_Tariffs::carrier_from_label( $label, $rate_id );
	}

	/** @param array<string,mixed> $data */
	private static function selected_shipping_method( array $data ): string {
		$methods = $data['shipping_method'] ?? array();
		if ( ! is_array( $methods ) ) {
			$methods = array( $methods );
		}
		if ( empty( $methods ) && WC()->session ) {
			$methods = (array) WC()->session->get( 'chosen_shipping_methods', array() );
		}
		return isset( $methods[0] ) ? sanitize_text_field( (string) $methods[0] ) : '';
	}

	/** @return array<string,mixed> */
	private static function posted_checkout_data(): array {
		$data = array();
		if ( isset( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST['shipping_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$data['shipping_method'] = wc_clean( wp_unslash( $_POST['shipping_method'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		return is_array( $data ) ? $data : array();
	}

	private static function current_value( string $key ): string {
		$posted = self::posted( $key );
		if ( null !== $posted ) {
			return $posted;
		}

		if ( WC()->customer ) {
			$getter = 'get_' . $key;
			if ( is_callable( array( WC()->customer, $getter ) ) ) {
				return (string) WC()->customer->{$getter}();
			}
		}

		return '';
	}

	/** @param array<string,mixed> $data */
	private static function validate_invoice( array $data, WP_Error $errors ): void {
		$ruc      = preg_replace( '/\D+/', '', (string) ( $data['billing_ruana_ruc'] ?? '' ) );
		$name     = trim( sanitize_text_field( (string) ( $data['billing_ruana_business_name'] ?? '' ) ) );
		$address  = trim( sanitize_text_field( (string) ( $data['billing_ruana_fiscal_address'] ?? '' ) ) );
		$state    = sanitize_text_field( (string) ( $data['billing_ruana_fiscal_state'] ?? '' ) );
		$province = sanitize_text_field( (string) ( $data['billing_ruana_fiscal_province'] ?? '' ) );
		$district = sanitize_text_field( (string) ( $data['billing_ruana_fiscal_district'] ?? '' ) );
		$ubigeo   = sanitize_text_field( (string) ( $data['billing_ruana_fiscal_ubigeo'] ?? '' ) );

		if ( ! is_string( $ruc ) || ! preg_match( '/^\d{11}$/', $ruc ) ) {
			$errors->add( 'ruana_envios_ruc', __( 'Ingrese un RUC válido de 11 dígitos.', 'ruana-envios' ) );
		}
		if ( '' === $name || '' === $address ) {
			$errors->add( 'ruana_envios_invoice_data', __( 'Complete la razón social y la dirección fiscal.', 'ruana-envios' ) );
		}
		if ( ! Ruana_Envios_Ubigeo::is_valid_location( $state, $province, $district, $ubigeo ) ) {
			$errors->add( 'ruana_envios_invoice_ubigeo', __( 'Seleccione un ubigeo fiscal válido.', 'ruana-envios' ) );
		}
	}

	/** @param array<string,mixed> $data */
	private static function save_invoice( WC_Order $order, array $data, string $receipt_type ): void {
		$keys = array(
			'_ruana_invoice_ruc', '_ruana_invoice_business_name', '_ruana_invoice_fiscal_address',
			'_ruana_invoice_ubigeo', '_ruana_invoice_department', '_ruana_invoice_province', '_ruana_invoice_district',
		);
		if ( 'factura' !== $receipt_type ) {
			foreach ( $keys as $key ) {
				$order->delete_meta_data( $key );
			}
			return;
		}

		$ubigeo  = sanitize_text_field( (string) ( $data['billing_ruana_fiscal_ubigeo'] ?? '' ) );
		$location = Ruana_Envios_Ubigeo::find( $ubigeo );
		if ( null === $location ) {
			return;
		}
		$order->update_meta_data( '_ruana_invoice_ruc', preg_replace( '/\D+/', '', (string) ( $data['billing_ruana_ruc'] ?? '' ) ) );
		$order->update_meta_data( '_ruana_invoice_business_name', sanitize_text_field( (string) ( $data['billing_ruana_business_name'] ?? '' ) ) );
		$order->update_meta_data( '_ruana_invoice_fiscal_address', sanitize_text_field( (string) ( $data['billing_ruana_fiscal_address'] ?? '' ) ) );
		$order->update_meta_data( '_ruana_invoice_ubigeo', $location['ubigeo'] );
		$order->update_meta_data( '_ruana_invoice_department', $location['department'] );
		$order->update_meta_data( '_ruana_invoice_province', $location['province'] );
		$order->update_meta_data( '_ruana_invoice_district', $location['district'] );
	}

	private static function posted( string $key ): ?string {
		if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return wc_clean( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		if ( isset( $_POST['post_data'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			parse_str( wp_unslash( $_POST['post_data'] ), $posted ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( isset( $posted[ $key ] ) ) {
				return wc_clean( $posted[ $key ] );
			}
		}

		return null;
	}
}
