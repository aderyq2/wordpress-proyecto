<?php

defined( 'ABSPATH' ) || exit;

final class Ruana_Envios_Plugin {
	public static function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		Ruana_Envios_Checkout::register();
		Ruana_Envios_Settings::register();
		Ruana_Envios_Alternative_Settings::register();
		Ruana_Envios_Coverage::register();
		Ruana_Envios_National::register();
		Ruana_Envios_Alternative_Admin::register();
		Ruana_Envios_Tariffs::register();
		Ruana_Envios_Diagnostics::register();
		if ( class_exists( 'WC_Shipping_Method' ) ) {
			require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-shipping-method.php';
			Ruana_Envios_Shipping_Methods::register();
		}
	}
}
