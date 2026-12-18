<?php

define( 'WP_USE_THEMES', false );
require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'Ruana_Envios_Logistics' ) ) {
	require dirname( __DIR__ ) . '/ruana-envios.php';
	Ruana_Envios_Plugin::boot();
}

add_filter(
	'pre_option_' . Ruana_Envios_Logistics::PACKAGING_WEIGHT_OPTION,
	static fn (): string => '0.1'
);

$simple = new WC_Product_Simple();
$simple->set_weight( '0.5' );
$simple->set_length( '10' );
$simple->set_width( '20' );
$simple->set_height( '3' );

$variation = new WC_Product_Variation();
$variation->set_weight( '0.25' );
$variation->set_length( '8' );
$variation->set_width( '9' );
$variation->set_height( '2' );

$missing = new WC_Product_Simple();

$payload = Ruana_Envios_Logistics::from_contents(
	array(
		'simple'    => array( 'data' => $simple, 'quantity' => 2 ),
		'variation' => array( 'data' => $variation, 'quantity' => 3 ),
		'missing'   => array( 'data' => $missing, 'quantity' => 1 ),
	)
);

if ( 1.75 !== $payload['product_weight_kg'] || 0.1 !== $payload['packaging_weight_kg'] || 1.75 !== $payload['total_weight_kg'] ) {
	fwrite( STDERR, "Suma de pesos incorrecta.\n" );
	exit( 1 );
}
if ( array( 'missing' ) !== $payload['missing']['weight'] || array( 'missing' ) !== $payload['missing']['dimensions'] || true === $payload['complete'] ) {
	fwrite( STDERR, "Detección de datos faltantes incorrecta.\n" );
	exit( 1 );
}
if ( null !== $payload['volumetric']['weight_kg'] || 'pending_official_rules' !== $payload['volumetric']['status'] ) {
	fwrite( STDERR, "El peso volumétrico no debe calcularse todavía.\n" );
	exit( 1 );
}

$sections = apply_filters( 'woocommerce_get_sections_shipping', array() );
$settings = apply_filters( 'woocommerce_get_settings_shipping', array(), 'ruana-envios-logistics' );
$setting_ids = array_column( $settings, 'id' );
if ( ! isset( $sections['ruana-envios-logistics'] ) || ! in_array( Ruana_Envios_Logistics::PACKAGING_WEIGHT_OPTION, $setting_ids, true ) ) {
	fwrite( STDERR, "Configuración administrativa no registrada.\n" );
	exit( 1 );
}

echo "OK: peso real por cantidad sin embalaje/volumen, faltantes y estructura logística.\n";
