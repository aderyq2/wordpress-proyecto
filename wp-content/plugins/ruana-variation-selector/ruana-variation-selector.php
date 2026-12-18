<?php
/**
 * Plugin Name: RUANA Variation Selector
 * Description: Selectores accesibles de color, talla y atributos para productos variables WooCommerce.
 * Version: 1.2.0
 * Author: RUANA
 * Text Domain: ruana-variation-selector
 * Requires PHP: 8.0
 * Requires Plugins: woocommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'RUANA_VS_VERSION', '1.2.0' );
define( 'RUANA_VS_FILE', __FILE__ );
define( 'RUANA_VS_PATH', plugin_dir_path( __FILE__ ) );
define( 'RUANA_VS_URL', plugin_dir_url( __FILE__ ) );

require_once RUANA_VS_PATH . 'includes/class-ruana-variation-selector.php';

add_action(
	'plugins_loaded',
	static function () {
		if ( class_exists( 'WooCommerce' ) ) {
			Ruana_Variation_Selector::instance();
		}
	}
);
