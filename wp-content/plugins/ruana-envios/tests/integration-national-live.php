<?php

declare(strict_types=1);

require dirname( __DIR__, 4 ) . '/wp-load.php';

if ( ! class_exists( 'WooCommerce' ) || ! Ruana_Envios_National::is_ready() ) {
	fwrite( STDERR, "FAIL: WordPress, WooCommerce o tarifario no disponible.\n" );
	exit( 1 );
}

global $wpdb;
$table = Ruana_Envios_National::table_name();
$wpdb->query( 'START TRANSACTION' );
$manual_had = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name=%s", Ruana_Envios_Tariffs::OPTION ) );
$coverage_had = (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name=%s", Ruana_Envios_Coverage::OPTION ) );
$manual_original = get_option( Ruana_Envios_Tariffs::OPTION, array() );
$coverage_original = get_option( Ruana_Envios_Coverage::OPTION, array() );

$restore_options = static function () use ( $manual_had, $coverage_had, $manual_original, $coverage_original ): void {
	$manual_had ? update_option( Ruana_Envios_Tariffs::OPTION, $manual_original, false ) : delete_option( Ruana_Envios_Tariffs::OPTION );
	$coverage_had ? update_option( Ruana_Envios_Coverage::OPTION, $coverage_original, false ) : delete_option( Ruana_Envios_Coverage::OPTION );
};

$fail = static function ( string $message ) use ( $wpdb, $restore_options ): void {
	$restore_options();
	$wpdb->query( 'ROLLBACK' );
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
};

$manual_rows = Ruana_Envios_Tariffs::manual();
if ( $manual_rows ) {
	$manual = $manual_rows[0];
	$manual_weight = max( 0.001, (float) $manual['min_weight'] + 0.001 );
	$manual_match = Ruana_Envios_Rate_Resolver::resolve( (string) $manual['carrier'], (string) $manual['ubigeo'], $manual_weight, (string) $manual['agency_code'] );
	if ( ! $manual_match || 'manual' !== $manual_match['source'] ) {
		$fail( 'La excepción manual real no tuvo prioridad.' );
	}
}

$route = $wpdb->get_row( "SELECT departamento_codigo,departamento,provincia_codigo,provincia FROM `{$table}` GROUP BY departamento_codigo,departamento,provincia_codigo,provincia HAVING COUNT(DISTINCT carrier)=3 ORDER BY provincia_codigo LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if ( ! $route ) {
	$fail( 'No existe una provincia con los tres transportistas.' );
}

$geo = Ruana_Envios_Ubigeo::all()['departments'][ $route['departamento_codigo'] ]['provinces'][ $route['provincia_codigo'] ]['districts'] ?? array();
$agency_ubigeo = (string) array_key_first( $geo );
if ( '' === $agency_ubigeo ) {
	$fail( 'La provincia de prueba no tiene UBIGEO oficial.' );
}

$coverages = array();
foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) {
	$coverages[] = array(
		'id' => $carrier . '-' . $route['provincia_codigo'] . '-test', 'carrier' => $carrier,
		'department_code' => $route['departamento_codigo'], 'department' => $route['departamento'],
		'province_code' => $route['provincia_codigo'], 'province' => $route['provincia'],
		'agency_ubigeo' => $agency_ubigeo, 'agency_code' => 'test', 'agency_name' => 'Agencia temporal de prueba',
	);
}

update_option( Ruana_Envios_Tariffs::OPTION, array(), false );
update_option( Ruana_Envios_Coverage::OPTION, $coverages, false );
$wpdb->query( $wpdb->prepare( "UPDATE `{$table}` SET estado='activo' WHERE provincia_codigo=%s", $route['provincia_codigo'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
Ruana_Envios_National::reset_cache();
Ruana_Envios_Rate_Resolver::reset_cache();

foreach ( array( 1.0, 2.0, 2.5, 5.0, 10.0 ) as $weight ) {
	foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) {
		$match = Ruana_Envios_Rate_Resolver::resolve( $carrier, $agency_ubigeo, $weight, 'test' );
		if ( ! $match || 'national' !== $match['source'] || Ruana_Envios_Tariffs::cost( $match ) <= 0 ) {
			$fail( "Sin tarifa nacional {$carrier} para {$weight} kg." );
		}
	}
}
foreach ( array( 'shalom', 'olva', 'serpost' ) as $carrier ) {
	if ( null !== Ruana_Envios_Rate_Resolver::resolve( $carrier, $agency_ubigeo, 10.01, 'test' ) ) {
		$fail( "{$carrier} calculó fuera del rango registrado." );
	}
}

$product = new WC_Product_Simple();
$product->set_weight( '2.5' );
$product->set_virtual( false );
$package = array(
	'contents' => array( 'test' => array( 'data' => $product, 'quantity' => 2 ) ),
	'destination' => array( 'country' => 'PE', 'state' => '', 'postcode' => '', 'city' => '', 'address' => '', 'address_1' => '', 'address_2' => '' ),
	'ruana_envios_context' => array( 'ubigeo' => $agency_ubigeo, 'agency' => 'test' ),
);
$classes = array( 'Ruana_Envios_Shalom_Method', 'Ruana_Envios_Olva_Method', 'Ruana_Envios_Serpost_Method' );
foreach ( $classes as $class ) {
	$method = new $class();
	$rates = $method->get_rates_for_package( $package );
	if ( 1 !== count( $rates ) ) {
		$fail( "{$class} no generó exactamente una tarifa WooCommerce." );
	}
	$rate = reset( $rates );
	if ( false === strpos( $rate->get_label(), 'Agencia temporal de prueba' ) || (float) $rate->get_cost() <= 0 ) {
		$fail( "{$class} generó etiqueta o costo inválido." );
	}
}

$logistics = Ruana_Envios_Logistics::from_shipping_package( $package );
if ( 5.0 !== (float) $logistics['total_weight_kg'] ) {
	$fail( 'El peso real producto × cantidad no fue 5 kg.' );
}

$restore_options();
$wpdb->query( 'ROLLBACK' );
echo 'OK: prioridad manual, tarifario original, 3 transportistas, límites 1/2/2.5/5/10 kg, exclusión >10 kg, add_rate y peso real 2.5×2 validados; datos restaurados.' . PHP_EOL;
