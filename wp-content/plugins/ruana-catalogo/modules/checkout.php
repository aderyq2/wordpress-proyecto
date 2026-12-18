<?php
/**
 * RUANA — Checkout visual.
 *
 * Carga estilos y aplica ajustes finales de presentación
 * sobre campos del checkout.
 *
 * No modifica cálculos, envíos, pagos, pedidos,
 * validaciones ni almacenamiento de datos.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ruana_enqueue_checkout_styles() {

	if ( is_admin() ) {
		return;
	}

	$plugin_file = dirname( __DIR__ ) . '/ruana-catalogo-dinamico.php';
	$css_file    = dirname( __DIR__ ) . '/assets/checkout.css';

	if ( ! file_exists( $css_file ) ) {
		return;
	}

	wp_enqueue_style(
		'ruana-checkout',
		plugins_url( 'assets/checkout.css', $plugin_file ),
		array(),
		(string) filemtime( $css_file )
	);
}

add_action(
	'wp_enqueue_scripts',
	'ruana_enqueue_checkout_styles',
	100
);


/**
 * RUANA — Corrección final de presentación de billing_address_2.
 *
 * CartFlows continúa controlando:
 * - campo
 * - valor
 * - ancho
 * - obligatoriedad
 * - validación
 * - guardado
 *
 * Solo corregimos label y placeholder después de que
 * CartFlows termine sus propias personalizaciones.
 */
function ruana_checkout_finalize_address_2( $fields ) {

	if ( isset( $fields['billing']['billing_address_2'] ) ) {

		$fields['billing']['billing_address_2']['label'] =
			'Referencia o Dirección de Entrega.';

		$fields['billing']['billing_address_2']['placeholder'] =
			'Referencia o Dirección de Entrega: Ej. Frente al parque, piso 2, etc';
	}

	return $fields;
}

add_filter(
	'woocommerce_checkout_fields',
	'ruana_checkout_finalize_address_2',
	1100
);