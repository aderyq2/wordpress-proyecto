<?php
/**
 * Plugin Name: Ruana Envios
 * Description: Datos logisticos y ubigeo peruano para el checkout de RUANA.
 * Version: 0.2.4
 * Author: Ruana
 * Text Domain: ruana-envios
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_ENVIOS_VERSION', '0.2.4' );
define( 'RUANA_ENVIOS_FILE', __FILE__ );
define( 'RUANA_ENVIOS_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_ENVIOS_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-ubigeo.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-logistics.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-alternative-settings.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-coverage.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-national.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-alternative-engine.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-rate-resolver.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-tariffs.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-agencies.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-diagnostics.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-settings.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-alternative-admin.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-checkout.php';
require_once RUANA_ENVIOS_PATH . 'includes/class-ruana-envios-plugin.php';

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', array( 'Ruana_Envios_Plugin', 'boot' ), 20 );
