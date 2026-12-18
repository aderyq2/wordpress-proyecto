<?php

define( 'ABSPATH', __DIR__ );
define( 'RUANA_PM_VERSION', 'test' );

$GLOBALS['rpm_settings'] = array( 'enabled' => true, 'percentage' => 20 );
$GLOBALS['rpm_filters']  = array();

function get_option( string $name, $default = false ) {
	return 'ruana_price_manager_settings' === $name ? $GLOBALS['rpm_settings'] : $default;
}

function add_filter( string $hook, $callback, int $priority = 10, int $accepted_args = 1 ): void {
	unset( $callback );
	$GLOBALS['rpm_filters'][ $hook ] = array( $priority, $accepted_args );
}

function is_admin(): bool {
	return false;
}

function wp_doing_ajax(): bool {
	return false;
}

require_once dirname( __DIR__ ) . '/includes/class-ruana-price-manager.php';
require_once dirname( __DIR__ ) . '/includes/class-ruana-price-manager-pricing.php';

function rpm_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

rpm_assert( '120.00' === Ruana_Price_Manager_Pricing::calculate( 100, 20 ), '100 + 20% debe ser 120.' );
rpm_assert( '130.00' === Ruana_Price_Manager_Pricing::calculate( 100, 30 ), '100 + 30% debe ser 130.' );
rpm_assert( '110.00' === Ruana_Price_Manager_Pricing::calculate( 100, 10 ), 'El cambio debe recalcular desde 100, no desde 130.' );
rpm_assert( '96.00' === Ruana_Price_Manager_Pricing::calculate( 80, 20 ), 'La oferta de 80 + 20% debe ser 96.' );
rpm_assert( '23.46' === Ruana_Price_Manager_Pricing::calculate( 19.55, 20 ), 'El redondeo a dos decimales es incorrecto.' );
rpm_assert( '0.00' === Ruana_Price_Manager_Pricing::calculate( 0, 20 ), 'El precio cero debe mantenerse.' );

Ruana_Price_Manager_Pricing::reset_runtime_cache();
rpm_assert( '120.00' === Ruana_Price_Manager_Pricing::adjust( '100.00' ), 'El filtro activo no aplicó 20%.' );
$GLOBALS['rpm_settings'] = array( 'enabled' => true, 'percentage' => 30 );
Ruana_Price_Manager_Pricing::reset_runtime_cache();
rpm_assert( '130.00' === Ruana_Price_Manager_Pricing::adjust( '100.00' ), 'El cambio porcentual se acumuló o no se actualizó.' );
$GLOBALS['rpm_settings'] = array( 'enabled' => false, 'percentage' => 30 );
Ruana_Price_Manager_Pricing::reset_runtime_cache();
rpm_assert( '100.00' === Ruana_Price_Manager_Pricing::adjust( '100.00' ), 'La desactivación no devolvió el precio original.' );

$variation_prices = array( 50.0, 75.0, 100.0 );
$adjusted = array_map( static fn ( float $price ): string => Ruana_Price_Manager_Pricing::calculate( $price, 20 ), $variation_prices );
rpm_assert( array( '60.00', '90.00', '120.00' ) === $adjusted, 'Las variaciones no se calcularon individualmente.' );

Ruana_Price_Manager_Pricing::boot();
foreach ( array( 'price', 'regular_price', 'sale_price' ) as $property ) {
	rpm_assert( isset( $GLOBALS['rpm_filters'][ 'woocommerce_product_get_' . $property ] ), 'Falta el hook de producto para ' . $property . '.' );
	rpm_assert( isset( $GLOBALS['rpm_filters'][ 'woocommerce_product_variation_get_' . $property ] ), 'Falta el hook de variación para ' . $property . '.' );
	rpm_assert( isset( $GLOBALS['rpm_filters'][ 'woocommerce_variation_prices_' . $property ] ), 'Falta el hook de caché de variaciones para ' . $property . '.' );
}
rpm_assert( isset( $GLOBALS['rpm_filters']['woocommerce_get_variation_prices_hash'] ), 'Falta invalidación por hash de variaciones.' );

echo "OK: cálculo, activación, cambio no acumulativo, oferta, variaciones, redondeo y hooks WooCommerce.\n";

